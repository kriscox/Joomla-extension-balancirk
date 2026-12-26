<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs required to load StudentsTable without a real CMS installation.
// Bracketed namespace syntax is required when mixing multiple namespace blocks.
// ---------------------------------------------------------------------------

namespace Joomla\CMS\Table {
    if (!class_exists('Joomla\\CMS\\Table\\Table')) {
        // AllowDynamicProperties prevents PHP 8.3 deprecation notices when
        // StudentsTable::store() writes directly to public dynamic properties.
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

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

namespace CoCoCo\Component\Balancirk\Tests\Unit\Admin\Table {
    use CoCoCo\Component\Balancirk\Administrator\Table\StudentsTable;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for StudentsTable::store() boolean-column normalisation.
     *
     * Both `increased_benefit` and `allow_photo` must always be stored as an
     * explicit 0 or 1; unchecked checkboxes are submitted as absent/null.
     *
     * @since  1.3.27
     */
    class StudentsTableStoreTest extends TestCase
    {
        // -----------------------------------------------------------------------
        // Helper
        // -----------------------------------------------------------------------

        /**
         * Return a StudentsTable instance that bypasses the real constructor
         * (which requires a live DatabaseDriver).
         *
         * @return StudentsTable
         */
        private function makeTable(): StudentsTable
        {
            return new class extends StudentsTable {
                public function __construct()
                {
                }
            };
        }

        // -----------------------------------------------------------------------
        // increased_benefit normalisation
        // -----------------------------------------------------------------------

        public function testIncreasedBenefitNullBecomesZero(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = null;
            $t->allow_photo = 1;
            $t->store();
            $this->assertSame(0, $t->increased_benefit);
        }

        public function testIncreasedBenefitEmptyStringBecomesZero(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = '';
            $t->allow_photo = 1;
            $t->store();
            $this->assertSame(0, $t->increased_benefit);
        }

        public function testIncreasedBenefitIntZeroBecomesZero(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = 0;
            $t->allow_photo = 1;
            $t->store();
            $this->assertSame(0, $t->increased_benefit);
        }

        public function testIncreasedBenefitOneStaysOne(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = 1;
            $t->allow_photo = 0;
            $t->store();
            $this->assertSame(1, $t->increased_benefit);
        }

        public function testIncreasedBenefitStringOneBecomeOne(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = '1';
            $t->allow_photo = 0;
            $t->store();
            $this->assertSame(1, $t->increased_benefit);
        }

        // -----------------------------------------------------------------------
        // allow_photo normalisation
        // -----------------------------------------------------------------------

        public function testAllowPhotoNullBecomesZero(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = 0;
            $t->allow_photo = null;
            $t->store();
            $this->assertSame(0, $t->allow_photo);
        }

        public function testAllowPhotoOneStaysOne(): void
        {
            $t = $this->makeTable();
            $t->increased_benefit = 0;
            $t->allow_photo = 1;
            $t->store();
            $this->assertSame(1, $t->allow_photo);
        }
    }
}
