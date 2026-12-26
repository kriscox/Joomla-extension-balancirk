<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs required to load HolidaysTable without a real CMS installation.
// Bracketed namespace syntax is required when mixing multiple namespace blocks.
// ---------------------------------------------------------------------------

namespace Joomla\CMS\Table {
    if (!class_exists('Joomla\\CMS\\Table\\Table')) {
        // AllowDynamicProperties prevents PHP 8.3 deprecation notices when
        // HolidaysTable::check() writes directly to public dynamic properties
        // (year, startDate, endDate).
        #[\AllowDynamicProperties]
        class Table
        {
            /** @var string[] */
            protected array $errors = [];

            public function __construct(string $table, string $key, mixed $db)
            {
            }

            public function setError(string $error): void
            {
                $this->errors[] = $error;
            }

            public function getError(): string
            {
                return $this->errors[0] ?? '';
            }

            // No `: bool` return type — subclass check()/store() omit it and
            // PHP requires the child signature to be compatible.
            public function check()
            {
                return true;
            }

            // No `: bool` return type — StudentsTable::store() omits it,
            // and PHP requires the child signature to be compatible.
            public function store($updateNulls = false)
            {
                return true;
            }
        }
    }
}

namespace Joomla\Database {
    if (!class_exists('Joomla\\Database\\DatabaseDriver')) {
        class DatabaseDriver
        {
        }
    }
}

namespace Joomla\CMS\Language {
    if (!class_exists('Joomla\\CMS\\Language\\Text')) {
        class Text
        {
            public static function _(string $string): string
            {
                return $string;
            }

            public static function sprintf(string $string, mixed ...$args): string
            {
                return $string;
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

namespace CoCoCo\Component\Balancirk\Tests\Unit\Admin\Table {
    use CoCoCo\Component\Balancirk\Administrator\Table\HolidaysTable;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for HolidaysTable::check() — holiday date and year validation.
     *
     * Covers all guard clauses that protect the holiday row before store():
     *  - Year must be a positive integer (affects every attendance check).
     *  - Start and end dates must be resolvable (at least start date must exist).
     *  - Start must not come after end.
     *  - Datetime column values are normalised to date-only before storage.
     *
     * These rules gate the data that feeds HolidayHelper::containsIsoDate(),
     * which prevents students from saving attendance on school holidays.
     * Storing an invalid or inverted range would silently grey out wrong days.
     *
     * @since  1.3.24
     */
    class HolidaysTableCheckTest extends TestCase
    {
        // -----------------------------------------------------------------------
        // Helper
        // -----------------------------------------------------------------------

        /**
         * Return a HolidaysTable instance that bypasses the real constructor
         * (which requires a live DatabaseDriver).
         *
         * @return HolidaysTable
         */
        private function makeTable(): HolidaysTable
        {
            return new class extends HolidaysTable {
                public function __construct()
                {
                }
            };
        }

        // -----------------------------------------------------------------------
        // Year guard
        // -----------------------------------------------------------------------

        /**
         * Year = 0 must be rejected with the YEAR_REQUIRED error key.
         *
         * @return void
         */
        public function testCheckReturnsFalseWhenYearIsZero(): void
        {
            $t = $this->makeTable();
            $t->year = 0;

            $this->assertFalse($t->check());
            $this->assertSame('COM_BALANCIRK_HOLIDAY_YEAR_REQUIRED', $t->getError());
        }

        /**
         * A negative year (e.g. -1) must also be rejected.
         *
         * @return void
         */
        public function testCheckReturnsFalseWhenYearIsNegative(): void
        {
            $t = $this->makeTable();
            $t->year = -5;

            $this->assertFalse($t->check());
            $this->assertSame('COM_BALANCIRK_HOLIDAY_YEAR_REQUIRED', $t->getError());
        }

        // -----------------------------------------------------------------------
        // Date presence guard
        // -----------------------------------------------------------------------

        /**
         * When both startDate and endDate are empty, check() must reject with
         * DATES_REQUIRED because there is nothing to store.
         *
         * @return void
         */
        public function testCheckReturnsFalseWhenBothDatesAreEmpty(): void
        {
            $t = $this->makeTable();
            $t->year = 2026;
            $t->startDate = '';
            $t->endDate = '';

            $this->assertFalse($t->check());
            $this->assertSame('COM_BALANCIRK_HOLIDAY_DATES_REQUIRED', $t->getError());
        }

        /**
         * A single-day holiday is valid: when only startDate is provided,
         * check() copies it onto endDate so the range covers exactly one day.
         *
         * @return void
         */
        public function testCheckCopiesToEndDateWhenOnlyStartDateIsSet(): void
        {
            $t = $this->makeTable();
            $t->year = 2026;
            $t->startDate = '2026-12-25';
            $t->endDate = '';

            $this->assertTrue($t->check());
            $this->assertSame('2026-12-25', $t->startDate);
            $this->assertSame('2026-12-25', $t->endDate);
        }

        // -----------------------------------------------------------------------
        // Date order guard
        // -----------------------------------------------------------------------

        /**
         * A valid start-before-end range must pass check().
         *
         * @return void
         */
        public function testCheckReturnsTrueForValidDateRange(): void
        {
            $t = $this->makeTable();
            $t->year = 2026;
            $t->startDate = '2026-12-25';
            $t->endDate = '2027-01-03';

            $this->assertTrue($t->check());
            $this->assertSame('2026-12-25', $t->startDate);
            $this->assertSame('2027-01-03', $t->endDate);
        }

        /**
         * When startDate is strictly after endDate, check() must reject
         * with DATES_INVALID to prevent an inverted range from ever being stored.
         *
         * An inverted holiday range would cause HolidayHelper::containsIsoDate()
         * to never match, silently allowing attendance saves on those days.
         *
         * @return void
         */
        public function testCheckReturnsFalseWhenStartAfterEnd(): void
        {
            $t = $this->makeTable();
            $t->year = 2026;
            $t->startDate = '2027-01-03';
            $t->endDate = '2026-12-25';

            $this->assertFalse($t->check());
            $this->assertSame('COM_BALANCIRK_HOLIDAY_DATES_INVALID', $t->getError());
        }

        // -----------------------------------------------------------------------
        // Datetime normalisation
        // -----------------------------------------------------------------------

        /**
         * When the database stores timestamps (e.g. '2026-12-25 00:00:00'),
         * check() must strip the time component so that date-only comparisons
         * in HolidayHelper::containsIsoDate() work correctly.
         *
         * @return void
         */
        public function testCheckNormalizesDatetimeToDateOnly(): void
        {
            $t = $this->makeTable();
            $t->year = 2026;
            $t->startDate = '2026-12-25 00:00:00';
            $t->endDate = '';

            $this->assertTrue($t->check());
            $this->assertSame('2026-12-25', $t->startDate);
            $this->assertSame('2026-12-25', $t->endDate);
        }

        /**
         * Both start and end datetime values should be normalised when present.
         *
         * @return void
         */
        public function testCheckNormalizesBothDatesWhenDatetimeColumnsUsed(): void
        {
            $t = $this->makeTable();
            $t->year = 2026;
            $t->startDate = '2026-12-21 00:00:00';
            $t->endDate = '2027-01-03 00:00:00';

            $this->assertTrue($t->check());
            $this->assertSame('2026-12-21', $t->startDate);
            $this->assertSame('2027-01-03', $t->endDate);
        }
    }
}
