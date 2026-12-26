<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs for Admin StudentModel.
// AdminModel is already defined by AdminLessonModelHoursTest.php (loads
// first alphabetically, 'H' < 'St'). We only add stubs that are genuinely
// absent from the process when this file loads.
// ---------------------------------------------------------------------------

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

            // No `: bool` return type — StudentsTable::store() omits it.
            public function store($updateNulls = false)
            {
                return true;
            }
        }
    }
}

namespace Joomla\CMS\Helper {
    if (!class_exists('Joomla\\CMS\\Helper\\ContentHelper')) {
        class ContentHelper
        {
            public static function getActions(string $extension): object
            {
                return new \stdClass();
            }
        }
    }
}

namespace Jooma\CMS {
    if (!interface_exists('Jooma\\CMS\\CMSApplicationInterface')) {
        interface CMSApplicationInterface
        {
        }
    }
}

namespace SpomkyLabs\Pki\ASN1\Type\Primitive {
    if (!class_exists('SpomkyLabs\\Pki\\ASN1\\Type\\Primitive\\Boolean')) {
        class Boolean
        {
        }
    }
}

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

namespace CoCoCo\Component\Balancirk\Tests\Unit\Admin\Model {

    use CoCoCo\Component\Balancirk\Administrator\Model\StudentModel as AdminStudentModel;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for AdminStudentModel::getParents(), publish(), and isPrimairyParent().
     *
     * @since  1.3.27
     */
    class AdminStudentModelParentsTest extends TestCase
    {
        // -------------------------------------------------------------------------
        // getParents() — explicit pk
        // -------------------------------------------------------------------------

        /**
         * getParents() with an explicit pk must query the DB for parents of that
         * student and return the result of loadObjectList().
         *
         * @return void
         */
        public function testGetParentsWithExplicitPkReturnsRows(): void
        {
            $expected = [
                (object) ['id' => 3, 'name' => 'Peeters', 'firstname' => 'Els', 'phone' => '0477000000'],
            ];
            $capturedWhere = '';
            $db = $this->makeJoinDb(loadRows: $expected, capturedWhere: $capturedWhere);
            $model = $this->makeModelWithDb($db);

            $result = $model->getParents(5);

            $this->assertSame($expected, $result);
            $this->assertStringContainsString('5', $capturedWhere);
        }

        /**
         * getParents() with no pk must fall back to getState('student.id') and
         * use that id in the WHERE clause.
         *
         * @return void
         */
        public function testGetParentsWithNullPkUsesStateId(): void
        {
            $capturedWhere = '';
            $db = $this->makeJoinDb(loadRows: [], capturedWhere: $capturedWhere);
            $model = $this->makeModelWithDbAndState($db, 9);

            $model->getParents(null);

            $this->assertStringContainsString('9', $capturedWhere);
        }

        /**
         * getParents() must return empty array when the DB returns no rows.
         *
         * @return void
         */
        public function testGetParentsReturnsEmptyArrayWhenNoParentsFound(): void
        {
            $db = $this->makeJoinDb(loadRows: []);
            $model = $this->makeModelWithDb($db);

            $this->assertSame([], $model->getParents(7));
        }

        // -------------------------------------------------------------------------
        // publish() — state changes
        // -------------------------------------------------------------------------

        /**
         * publish() with state=1 must execute an UPDATE that sets state=1.
         *
         * @return void
         */
        public function testPublishWithStateOneExecutesUpdateWithStateOne(): void
        {
            $executedSet = '';
            $executedWhere = '';
            $db = $this->makeUpdateDb(capturedSet: $executedSet, capturedWhere: $executedWhere);
            $model = $this->makeModelWithDb($db);

            $pks = [1, 2, 3];
            $model->publish($pks, 1);

            $this->assertStringContainsString('state = 1', $executedSet);
        }

        /**
         * publish() with state=0 must execute an UPDATE that sets state=0.
         *
         * @return void
         */
        public function testPublishWithStateZeroExecutesUpdateWithStateZero(): void
        {
            $executedSet = '';
            $executedWhere = '';
            $db = $this->makeUpdateDb(capturedSet: $executedSet, capturedWhere: $executedWhere);
            $model = $this->makeModelWithDb($db);

            $pks = [5];
            $model->publish($pks, 0);

            $this->assertStringContainsString('state = 0', $executedSet);
        }

        /**
         * publish() must include all given ids in the WHERE IN clause.
         *
         * @return void
         */
        public function testPublishIncludesAllIdsInWhereClause(): void
        {
            $executedSet = '';
            $executedWhere = '';
            $db = $this->makeUpdateDb(capturedSet: $executedSet, capturedWhere: $executedWhere);
            $model = $this->makeModelWithDb($db);

            $pks = [10, 20, 30];
            $model->publish($pks, 1);

            $this->assertStringContainsString('10', $executedWhere);
            $this->assertStringContainsString('20', $executedWhere);
            $this->assertStringContainsString('30', $executedWhere);
        }

        // -------------------------------------------------------------------------
        // isPrimairyParent() — parent lookup
        // -------------------------------------------------------------------------

        /**
         * isPrimairyParent() must return true when the DB reports at least one
         * matching primary-parent row.
         *
         * @return void
         */
        public function testIsPrimairyParentReturnsTrueWhenRowFound(): void
        {
            $db = $this->makePrimaryParentDb(numRows: 1, executeResult: true);
            $model = $this->makeModelWithDb($db);

            $this->assertTrue($model->isPrimairyParent(parent: 3, student: 7));
        }

        /**
         * isPrimairyParent() must return false when the DB reports zero rows.
         *
         * @return void
         */
        public function testIsPrimairyParentReturnsFalseWhenNoRowFound(): void
        {
            $db = $this->makePrimaryParentDb(numRows: 0, executeResult: true);
            $model = $this->makeModelWithDb($db);

            $this->assertFalse($model->isPrimairyParent(parent: 3, student: 7));
        }

        /**
         * isPrimairyParent() must return false when execute() fails.
         *
         * @return void
         */
        public function testIsPrimairyParentReturnsFalseWhenExecuteFails(): void
        {
            $db = $this->makePrimaryParentDb(numRows: 1, executeResult: false);
            $model = $this->makeModelWithDb($db);

            $this->assertFalse($model->isPrimairyParent(parent: 3, student: 7));
        }

        /**
         * isPrimairyParent() must include the parent and student ids in WHERE clauses.
         *
         * @return void
         */
        public function testIsPrimairyParentQueriesWithCorrectIds(): void
        {
            $capturedWheres = [];
            $db = $this->makePrimaryParentDb(numRows: 1, executeResult: true, capturedWheres: $capturedWheres);
            $model = $this->makeModelWithDb($db);

            $model->isPrimairyParent(parent: 11, student: 22);

            $combined = implode(' ', $capturedWheres);
            $this->assertStringContainsString('11', $combined);
            $this->assertStringContainsString('22', $combined);
        }

        // -------------------------------------------------------------------------
        // Helpers
        // -------------------------------------------------------------------------

        /**
         * Build a model that injects a fake database.
         *
         * @param   object  $db  Fake database.
         *
         * @return  AdminStudentModel
         */
        private function makeModelWithDb(object $db): AdminStudentModel
        {
            return new class ($db) extends AdminStudentModel {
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
         * Build a model with an injected DB and a fixed getState value.
         *
         * @param   object  $db       Fake database.
         * @param   int     $stateId  Value returned by getState('student.id').
         *
         * @return  AdminStudentModel
         */
        private function makeModelWithDbAndState(object $db, int $stateId): AdminStudentModel
        {
            return new class ($db, $stateId) extends AdminStudentModel {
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
                    return $property === 'student.id' ? $this->stateId : $default;
                }
            };
        }

        /**
         * Build a fake DB that tracks JOIN conditions and returns loadObjectList rows.
         *
         * @param   array   $loadRows       Rows returned by loadObjectList().
         * @param   string  &$capturedWhere Last WHERE clause captured from the QB.
         *
         * @return  object
         */
        private function makeJoinDb(array $loadRows = [], string &$capturedWhere = ''): object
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

                public function join(mixed $type, mixed $cond): static
                {
                    return $this;
                }

                public function where(mixed $cond): static
                {
                    $this->capturedWhere = (string) $cond;

                    return $this;
                }
            };

            return new class ($qb, $loadRows) {
                public function __construct(
                    private readonly object $qb,
                    private readonly array $loadRows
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

                public function loadObjectList(): array
                {
                    return $this->loadRows;
                }
            };
        }

        /**
         * Build a fake DB that captures the UPDATE set and where strings.
         *
         * @param   string  &$capturedSet    Receives the SET clause string.
         * @param   string  &$capturedWhere  Receives the WHERE clause string.
         *
         * @return  object
         */
        private function makeUpdateDb(string &$capturedSet = '', string &$capturedWhere = ''): object
        {
            $qb = new class ($capturedSet, $capturedWhere) {
                public function __construct(
                    private string &$capturedSet,
                    private string &$capturedWhere
                ) {
                }

                public function update(mixed $table): static
                {
                    return $this;
                }

                public function set(mixed $conditions): static
                {
                    $this->capturedSet = (string) $conditions;

                    return $this;
                }

                public function where(mixed $conditions): static
                {
                    $this->capturedWhere = (string) $conditions;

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

                public function quoteName(mixed $name): string
                {
                    return '`' . $name . '`';
                }

                public function setQuery(mixed $query): static
                {
                    return $this;
                }

                public function execute(): void
                {
                }
            };
        }

        /**
         * Build a fake DB for isPrimairyParent() tests.
         *
         * @param   int    $numRows         Value returned by getNumRows().
         * @param   bool   $executeResult   Return value of execute().
         * @param   array  &$capturedWheres Receives WHERE clause strings.
         *
         * @return  object
         */
        private function makePrimaryParentDb(
            int $numRows,
            bool $executeResult,
            array &$capturedWheres = []
        ): object {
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

            return new class ($qb, $numRows, $executeResult) {
                public function __construct(
                    private readonly object $qb,
                    private readonly int $numRows,
                    private readonly bool $executeResult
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

                public function quoteName(mixed $name): string
                {
                    return '`' . $name . '`';
                }

                public function quote(mixed $value): string
                {
                    return "'" . $value . "'";
                }

                public function setQuery(mixed $query): static
                {
                    return $this;
                }

                public function execute(): bool
                {
                    return $this->executeResult;
                }

                public function getNumRows(): int
                {
                    return $this->numRows;
                }
            };
        }
    }
}
