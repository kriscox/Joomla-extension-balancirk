<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs required for loading Admin Model classes.
// Bracketed namespace syntax is required when mixing multiple namespace blocks.
//
// ORDERING: This file (AdminLessonModelHoursTest — 'H') loads BEFORE
// AdminLessonModelStudentsTest ('S') and AdminLessonModelValidateTest ('V').
// Therefore this file OWNS the AdminModel stub for the entire Admin/Model
// test suite.
//
// The stub includes save() + capturedSaveData so AdminStudentModelSaveTest
// (which loads after 'S') can capture what parent::save() receives.
// ---------------------------------------------------------------------------

namespace Joomla\CMS\MVC\Model {
    if (!class_exists('Joomla\\CMS\\MVC\\Model\\AdminModel')) {
        abstract class AdminModel
        {
            // No typed property declarations — subclasses freely redeclare them.
            public static ?array $capturedSaveData = null;

            public function setError(string $error): void
            {
            }

            public function getError(): string
            {
                return '';
            }

            /**
             * Default stub: return $data unchanged so validate() callers work
             * without the full Joomla form-validation stack.
             */
            public function validate($form, $data, $group = null)
            {
                return $data;
            }

            public function getState($property = null, $default = null): mixed
            {
                return $default;
            }

            /**
             * Capture the data passed to parent::save() for normalisation tests.
             */
            public function save($data)
            {
                static::$capturedSaveData = is_array($data) ? $data : null;

                return true;
            }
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

namespace CoCoCo\Component\Balancirk\Tests\Unit\Admin\Model {

    use CoCoCo\Component\Balancirk\Administrator\Model\LessonModel as AdminLessonModel;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for AdminLessonModel::getHours().
     *
     * getHours() loads lesson day/time rows from #__balancirk_hours.
     * It accepts an explicit lesson id or falls back to getState('lesson.id').
     *
     * @since  0.0.1
     */
    class AdminLessonModelHoursTest extends TestCase
    {
        // -------------------------------------------------------------------------
        // getHours() — lesson id resolution
        // -------------------------------------------------------------------------

        /**
         * getHours() with an explicit lesson id must pass that id to the WHERE
         * clause and return the rows from loadRowList().
         *
         * @return void
         */
        public function testGetHoursWithExplicitLessonIdReturnsRows(): void
        {
            $expected = [[1, 'Monday'], [2, 'Wednesday']];
            $capturedWhere = '';
            $db = $this->makeHoursDb(rows: $expected, capturedWhere: $capturedWhere);
            $model = $this->makeModelWithDb($db);

            $result = $model->getHours(5);

            $this->assertSame($expected, $result);
            $this->assertStringContainsString('5', $capturedWhere);
        }

        /**
         * getHours() with no argument must fall back to getState('lesson.id') and
         * use that id in the WHERE clause.
         *
         * @return void
         */
        public function testGetHoursWithNoArgumentUsesStateId(): void
        {
            $capturedWhere = '';
            $db = $this->makeHoursDb(rows: [], capturedWhere: $capturedWhere);
            $model = $this->makeModelWithDbAndState($db, stateId: 8);

            $model->getHours(null);

            $this->assertStringContainsString('8', $capturedWhere);
        }

        /**
         * getHours() must return an empty array when no hour rows exist.
         *
         * @return void
         */
        public function testGetHoursReturnsEmptyArrayWhenNoRowsExist(): void
        {
            $db = $this->makeHoursDb(rows: []);
            $model = $this->makeModelWithDb($db);

            $this->assertSame([], $model->getHours(3));
        }

        /**
         * getHours() with lesson id 0 must still execute the DB query (the method
         * does not guard against zero ids) and return whatever the DB yields.
         *
         * @return void
         */
        public function testGetHoursWithZeroLessonIdQueriesDb(): void
        {
            $expected = [];
            $capturedWhere = '';
            $db = $this->makeHoursDb(rows: $expected, capturedWhere: $capturedWhere);
            $model = $this->makeModelWithDb($db);

            $result = $model->getHours(0);

            $this->assertSame($expected, $result);
            $this->assertStringContainsString('0', $capturedWhere);
        }

        // -------------------------------------------------------------------------
        // Helpers
        // -------------------------------------------------------------------------

        /**
         * Create an AdminLessonModel stub that delegates getDatabase() to $db.
         *
         * @param   object  $db  Fake database.
         *
         * @return  AdminLessonModel
         */
        private function makeModelWithDb(object $db): AdminLessonModel
        {
            return new class ($db) extends AdminLessonModel {
                public function __construct(private readonly object $db)
                {
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };
        }

        /**
         * Create an AdminLessonModel stub with a fixed getState() lesson id.
         *
         * @param   object  $db       Fake database.
         * @param   int     $stateId  Value returned for getState('lesson.id').
         *
         * @return  AdminLessonModel
         */
        private function makeModelWithDbAndState(object $db, int $stateId): AdminLessonModel
        {
            return new class ($db, $stateId) extends AdminLessonModel {
                public function __construct(
                    private readonly object $db,
                    private readonly int $stateId
                ) {
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }

                public function getState($property = null, $default = null): mixed
                {
                    return $property === 'lesson.id' ? $this->stateId : $default;
                }
            };
        }

        /**
         * Build a fake database for getHours() tests.
         *
         * @param   array   $rows           Rows returned by loadRowList().
         * @param   string  &$capturedWhere Last WHERE clause appended by the QB.
         *
         * @return  object
         */
        private function makeHoursDb(array $rows = [], string &$capturedWhere = ''): object
        {
            $qb = new class ($capturedWhere) {
                public function __construct(private string &$capturedWhere)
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
                    $this->capturedWhere = (string) $cond;

                    return $this;
                }
            };

            return new class ($qb, $rows) {
                public function __construct(
                    private readonly object $qb,
                    private readonly array $rows
                ) {
                }

                public function createQuery(): object
                {
                    return $this->qb;
                }

                public function getQuery(bool $new = true): object
                {
                    return $this->qb;
                }

                public function quoteName(mixed $name): mixed
                {
                    if (is_array($name)) {
                        return array_map(static fn($x) => '`' . $x . '`', $name);
                    }

                    return '`' . $name . '`';
                }

                public function setQuery(mixed $query): static
                {
                    return $this;
                }

                public function loadRowList(): array
                {
                    return $this->rows;
                }
            };
        }
    }
}
