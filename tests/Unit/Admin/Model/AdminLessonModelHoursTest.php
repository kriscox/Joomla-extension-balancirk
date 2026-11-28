<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs (bracketed namespaces for compatibility with other stub blocks).
// AdminModel is already defined by AdminLessonModelCancellationPreviewTest (C < H).
// ---------------------------------------------------------------------------

namespace Joomla\CMS\MVC\Model {
    if (!class_exists('Joomla\\CMS\\MVC\\Model\\AdminModel')) {
        abstract class AdminModel
        {
            public function setError(string $error): void
            {
            }

            public function getError(): string
            {
                return '';
            }

            public function getState($property = null, $default = null): mixed
            {
                return $default;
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
     * getHours() selects id and day from #__balancirk_hours for a given lesson.
     * Key regression risks:
     *  - A null argument must fall back to getState('lesson.id').
     *  - The method must return whatever loadRowList() provides.
     *  - An explicit non-zero id must be passed through to the WHERE clause.
     *
     * @since  1.3.26
     */
    class AdminLessonModelHoursTest extends TestCase
    {
        /**
         * getHours() with an explicit lesson id must return the row list from the DB.
         *
         * @return void
         */
        public function testGetHoursReturnsDbRowsForExplicitLessonId(): void
        {
            $expected = [[1, 2], [2, 4]];
            [$model] = $this->makeModelAndCapture($expected, stateId: 0);

            $result = $model->getHours(5);

            $this->assertSame($expected, $result);
        }

        /**
         * When no lesson id is passed, getHours() falls back to getState('lesson.id').
         *
         * @return void
         */
        public function testGetHoursFallsBackToStateId(): void
        {
            $expected = [[3, 1]];
            [$model, $capture] = $this->makeModelAndCapture($expected, stateId: 8);

            $model->getHours(null);

            $this->assertStringContainsString('8', $capture->where[0] ?? '');
        }

        /**
         * An explicit non-zero id takes priority over the state id.
         *
         * @return void
         */
        public function testGetHoursExplicitIdOverridesState(): void
        {
            [$model, $capture] = $this->makeModelAndCapture([], stateId: 99);

            $model->getHours(42);

            $this->assertStringContainsString('42', $capture->where[0] ?? '');
            $this->assertStringNotContainsString('99', $capture->where[0] ?? '');
        }

        /**
         * getHours() must return an empty array when the DB returns no rows.
         *
         * @return void
         */
        public function testGetHoursReturnsEmptyArrayWhenNoHours(): void
        {
            [$model] = $this->makeModelAndCapture([], stateId: 0);

            $this->assertSame([], $model->getHours(5));
        }

        // -----------------------------------------------------------------------
        // Helpers
        // -----------------------------------------------------------------------

        /**
         * Build an AdminLessonModel stub with a fake DB that:
         *  - Captures WHERE clauses via a shared capture object.
         *  - Returns $rows from loadRowList().
         *
         * @param   array  $rows     Rows returned by loadRowList().
         * @param   int    $stateId  Value returned by getState('lesson.id').
         *
         * @return  array{0: AdminLessonModel, 1: object}  Model and capture object.
         */
        private function makeModelAndCapture(array $rows, int $stateId): array
        {
            $capture = new class {
                /** @var string[] */
                public array $where = [];
            };

            $qb = new class ($capture) {
                public function __construct(private readonly object $capture)
                {
                }

                public function select(mixed $x): static
                {
                    return $this;
                }

                public function from(mixed $t): static
                {
                    return $this;
                }

                public function where(mixed $cond): static
                {
                    $this->capture->where[] = (string) $cond;

                    return $this;
                }
            };

            $db = new class ($qb, $rows) {
                public function __construct(
                    private readonly object $qb,
                    private readonly array $rows
                ) {
                }

                public function getQuery(bool $new = true): object
                {
                    return $this->qb;
                }

                public function createQuery(): object
                {
                    return $this->getQuery(true);
                }

                public function quoteName(mixed $n, mixed $a = null): mixed
                {
                    if (is_array($n)) {
                        return array_map(static fn($x) => '`' . $x . '`', $n);
                    }

                    return '`' . $n . '`';
                }

                public function setQuery(mixed $q): static
                {
                    return $this;
                }

                public function loadRowList(): array
                {
                    return $this->rows;
                }
            };

            $model = new class ($db, $stateId) extends AdminLessonModel {
                public function __construct(
                    private readonly object $db,
                    private readonly int $stateId
                ) {
                }

                public function getState($property = null, $default = null): mixed
                {
                    return $property === 'lesson.id' ? $this->stateId : $default;
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };

            return [$model, $capture];
        }
    }
}
