<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Site
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

namespace CoCoCo\Component\Balancirk\Tests\Unit\Site\Helper;

use CoCoCo\Component\Balancirk\Site\Helper\HolidayHelper;
use PHPUnit\Framework\TestCase;

/**
 * Tests for HolidayHelper::loadOverlappingRanges().
 *
 * loadOverlappingRanges() queries #__balancirk_holidays for ranges that
 * overlap with the given [from, to] window.  The returned array contains
 * {'start': 'Y-m-d', 'end': 'Y-m-d'} pairs extracted from the loaded rows.
 *
 * Key regression risks:
 *  - Empty from/to must short-circuit and return [] without touching the DB.
 *  - Rows with valid start/end ISO dates are included; rows with invalid or
 *    missing date values are silently dropped.
 *  - Any DB exception must be caught and return [].
 *
 * @since  1.3.24
 */
final class HolidayHelperLoadOverlappingRangesTest extends TestCase
{
    // -------------------------------------------------------------------------
    // Guard clauses — empty input
    // -------------------------------------------------------------------------

    /**
     * Empty $fromIso must return [] without touching the DB.
     *
     * @return void
     */
    public function testLoadOverlappingRangesReturnsEmptyForEmptyFromIso(): void
    {
        $db = $this->makeDb([]);

        $result = HolidayHelper::loadOverlappingRanges($db, '', '2026-12-31');

        $this->assertSame([], $result);
        $this->assertFalse($db->queried, 'DB must not be queried when fromIso is empty');
    }

    /**
     * Empty $toIso must return [] without touching the DB.
     *
     * @return void
     */
    public function testLoadOverlappingRangesReturnsEmptyForEmptyToIso(): void
    {
        $db = $this->makeDb([]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '');

        $this->assertSame([], $result);
        $this->assertFalse($db->queried, 'DB must not be queried when toIso is empty');
    }

    // -------------------------------------------------------------------------
    // DB query — valid rows
    // -------------------------------------------------------------------------

    /**
     * When the DB returns a row with valid ISO start/end, it must be included
     * in the result.
     *
     * @return void
     */
    public function testLoadOverlappingRangesReturnsValidDateRanges(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-12-21', 'end' => '2027-01-03'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-10-01', '2027-06-30');

        $this->assertCount(1, $result);
        $this->assertSame('2026-12-21', $result[0]['start']);
        $this->assertSame('2027-01-03', $result[0]['end']);
    }

    /**
     * Multiple rows must all be returned.
     *
     * @return void
     */
    public function testLoadOverlappingRangesReturnsAllRows(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-10-26', 'end' => '2026-11-02'],
            ['start' => '2026-12-21', 'end' => '2027-01-03'],
            ['start' => '2027-02-14', 'end' => '2027-02-21'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertCount(3, $result);
    }

    /**
     * When the DB returns no rows the result must be [].
     *
     * @return void
     */
    public function testLoadOverlappingRangesReturnsEmptyWhenNoRows(): void
    {
        $db = $this->makeDb([]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertSame([], $result);
    }

    // -------------------------------------------------------------------------
    // Row filtering — invalid dates are silently dropped
    // -------------------------------------------------------------------------

    /**
     * Rows with a missing 'start' key must be silently skipped.
     *
     * @return void
     */
    public function testLoadOverlappingRangesSkipsRowsWithMissingStart(): void
    {
        $db = $this->makeDb([
            ['end' => '2026-12-31'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertSame([], $result, 'Row without start key must be dropped');
    }

    /**
     * Rows with a missing 'end' key must be silently skipped.
     *
     * @return void
     */
    public function testLoadOverlappingRangesSkipsRowsWithMissingEnd(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-12-21'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertSame([], $result, 'Row without end key must be dropped');
    }

    /**
     * Rows with datetime-formatted values ('Y-m-d H:i:s') are still accepted:
     * the ISO date prefix is extracted correctly.
     *
     * @return void
     */
    public function testLoadOverlappingRangesAcceptsDatetimeFormattedValues(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-12-21 00:00:00', 'end' => '2027-01-03 00:00:00'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertCount(1, $result);
        $this->assertSame('2026-12-21', $result[0]['start']);
        $this->assertSame('2027-01-03', $result[0]['end']);
    }

    /**
     * Rows with completely non-date values must be silently dropped.
     *
     * @return void
     */
    public function testLoadOverlappingRangesSkipsRowsWithInvalidDateStrings(): void
    {
        $db = $this->makeDb([
            ['start' => 'not-a-date', 'end' => '2026-12-31'],
            ['start' => '2026-12-21', 'end' => 'also-invalid'],
            ['start' => '2026-12-25', 'end' => '2027-01-01'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertCount(1, $result, 'Only the row with valid start and end must be returned');
        $this->assertSame('2026-12-25', $result[0]['start']);
    }

    // -------------------------------------------------------------------------
    // DB exception — fault tolerance
    // -------------------------------------------------------------------------

    /**
     * Any exception thrown by the DB must be caught and [] returned.
     *
     * @return void
     */
    public function testLoadOverlappingRangesReturnsEmptyOnDbException(): void
    {
        $db = new class {
            public bool $queried = false;

            public function createQuery(): object
            {
                throw new \RuntimeException('DB unavailable');
            }

            public function quoteName(mixed $name): string
            {
                return '`' . $name . '`';
            }

            public function quote(mixed $value): string
            {
                return "'" . $value . "'";
            }
        };

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $this->assertSame([], $result);
    }

    // -------------------------------------------------------------------------
    // DB query — WHERE clause contents
    // -------------------------------------------------------------------------

    /**
     * The DB query must include the toIso bound in a startDate WHERE clause
     * and the fromIso bound in an endDate WHERE clause (overlap logic).
     *
     * @return void
     */
    public function testLoadOverlappingRangesBuildsOverlapWhereClause(): void
    {
        $capturedWheres = [];
        $db = $this->makeCapturingDb(capturedWheres: $capturedWheres);

        HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2027-06-30');

        $combined = implode(' ', $capturedWheres);
        // The overlap condition checks startDate <= toIso AND endDate >= fromIso
        $this->assertStringContainsString('2027-06-30', $combined, 'toIso must appear in WHERE');
        $this->assertStringContainsString('2026-09-01', $combined, 'fromIso must appear in WHERE');
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build a minimal fake DB that returns preset rows from loadAssocList().
     *
     * @param   array  $rows  Rows to return from loadAssocList().
     *
     * @return  object{queried: bool}
     */
    private function makeDb(array $rows): object
    {
        $qb = new class {
            public function select(mixed $columns): static
            {
                return $this;
            }

            public function from(mixed $table): static
            {
                return $this;
            }

            public function where(mixed $cond): static
            {
                return $this;
            }
        };

        return new class ($qb, $rows) {
            public bool $queried = false;

            public function __construct(
                private readonly object $qb,
                private readonly array $rows
            ) {
            }

            public function createQuery(): object
            {
                $this->queried = true;

                return $this->qb;
            }

            public function getQuery(bool $new = true): object
            {
                return $this->qb;
            }

            public function quoteName(mixed $name, mixed $as = null): mixed
            {
                if (is_array($name)) {
                    return array_map(static fn($x) => '`' . $x . '`', $name);
                }

                $n = '`' . $name . '`';

                return $as !== null ? $n . ' AS `' . $as . '`' : $n;
            }

            public function quote(mixed $value): string
            {
                return "'" . $value . "'";
            }

            public function setQuery(mixed $query): static
            {
                return $this;
            }

            public function loadAssocList(): array
            {
                return $this->rows;
            }
        };
    }

    /**
     * Build a fake DB that captures WHERE clause strings.
     *
     * @param   array  &$capturedWheres  Receives WHERE clause strings.
     *
     * @return  object
     */
    private function makeCapturingDb(array &$capturedWheres): object
    {
        $qb = new class ($capturedWheres) {
            public function __construct(private array &$capturedWheres)
            {
            }

            public function select(mixed $columns): static
            {
                return $this;
            }

            public function from(mixed $table): static
            {
                return $this;
            }

            public function where(mixed $cond): static
            {
                $this->capturedWheres[] = (string) $cond;

                return $this;
            }
        };

        return new class ($qb) {
            public function __construct(private readonly object $qb)
            {
            }

            public function createQuery(): object
            {
                return $this->qb;
            }

            public function getQuery(bool $new = true): object
            {
                return $this->qb;
            }

            public function quoteName(mixed $name, mixed $as = null): mixed
            {
                if (is_array($name)) {
                    return array_map(static fn($x) => '`' . $x . '`', $name);
                }

                $n = '`' . $name . '`';

                return $as !== null ? $n . ' AS `' . $as . '`' : $n;
            }

            public function quote(mixed $value): string
            {
                return "'" . $value . "'";
            }

            public function setQuery(mixed $query): static
            {
                return $this;
            }

            public function loadAssocList(): array
            {
                return [];
            }
        };
    }
}
