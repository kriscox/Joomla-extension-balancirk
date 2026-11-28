<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs required for loading the Admin LessonModel class.
// Bracketed namespace syntax is required when mixing multiple namespace blocks.
//
// NOTE: This file is FIRST alphabetically in Admin/Model/ (C < H < S …).
// It therefore OWNS the AdminModel stub for the entire Admin/Model test run.
// The stub MUST include every method needed by any later Admin/Model test
// file, including:
//   - validate()          — AdminLessonModelValidateTest
//   - getState()          — AdminLessonModelStudentsTest, LessonModelSaveDispatchTest
//   - save() / capturedSaveData — AdminStudentModelSaveTest
// ---------------------------------------------------------------------------

namespace Joomla\CMS\MVC\Model {
    if (!class_exists('Joomla\\CMS\\MVC\\Model\\AdminModel')) {
        abstract class AdminModel
        {
            // No typed property declarations — subclasses freely redeclare them.

            /** Captured data from the last parent::save() call; reset in setUp(). */
            public static ?array $capturedSaveData = null;

            public function setError(string $error): void
            {
            }

            public function getError(): string
            {
                return '';
            }

            /**
             * Default stub for AdminLessonModel::validate() — returns $data unchanged.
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
             * Capture the data array so AdminStudentModelSaveTest can inspect
             * what increased_benefit value was forwarded to the parent.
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

namespace Joomla\CMS\Component {
    if (!class_exists('Joomla\\CMS\\Component\\ComponentHelper')) {
        class ComponentHelper
        {
            public static function getParams(string $extension): object
            {
                return new class {
                    public function get(string $key, mixed $default = null): mixed
                    {
                        return $default;
                    }
                };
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
     * Tests for AdminLessonModel::getCancellationPreview().
     *
     * Key regression risks:
     *  - When the lesson row cannot be found, the method must return false and
     *    record an error rather than attempting to build a preview.
     *  - When the lesson is found but no subscriptions exist, the preview
     *    structure must be returned with empty enrolled and waiting lists.
     *
     * @since  1.3.25
     */
    class AdminLessonModelCancellationPreviewTest extends TestCase
    {
        // -----------------------------------------------------------------------
        // Guard — lesson not found
        // -----------------------------------------------------------------------

        /**
         * When loadLessonRow() finds no row (DB returns null), getCancellationPreview()
         * must return false and register an error.
         *
         * @return void
         */
        public function testGetCancellationPreviewReturnsFalseWhenLessonNotFound(): void
        {
            $model = $this->makeModelWithLoadObject(null);

            $result = $model->getCancellationPreview(99);

            $this->assertFalse($result);
            $this->assertStringContainsString(
                'JLIB_APPLICATION_ERROR_SAVE_FAILED',
                $model->getError()
            );
        }

        /**
         * A lesson id of 0 is treated as "not found" by loadLessonRow() and must
         * also produce false.
         *
         * @return void
         */
        public function testGetCancellationPreviewReturnsFalseForZeroLessonId(): void
        {
            $model = $this->makeModelWithLoadObject(null);

            $result = $model->getCancellationPreview(0);

            $this->assertFalse($result);
        }

        // -----------------------------------------------------------------------
        // Success — empty subscription lists
        // -----------------------------------------------------------------------

        /**
         * When the lesson is found and there are no enrolled or waiting students,
         * getCancellationPreview() must return an array with 'lesson', empty
         * 'enrolled', and empty 'waiting'.
         *
         * @return void
         */
        public function testGetCancellationPreviewReturnsStructureWithEmptyLists(): void
        {
            $lesson = (object) [
                'id' => 7,
                'name' => 'Acro',
                'year' => 2026,
                'start' => '2026-09-01',
                'end' => '2027-06-30',
            ];

            $model = $this->makeModelWithLoadObject($lesson);

            $result = $model->getCancellationPreview(7);

            $this->assertIsArray($result);
            $this->assertSame($lesson, $result['lesson']);
            $this->assertSame([], $result['enrolled']);
            $this->assertSame([], $result['waiting']);
        }

        /**
         * The 'lesson' key in the preview must be the row returned by the DB,
         * not a copy, so callers can rely on object identity.
         *
         * @return void
         */
        public function testGetCancellationPreviewLessonKeyIsDbRow(): void
        {
            $lesson = (object) ['id' => 3, 'name' => 'Jongleer', 'year' => 2026];
            $model = $this->makeModelWithLoadObject($lesson);

            $result = $model->getCancellationPreview(3);

            $this->assertSame($lesson, $result['lesson'] ?? null);
        }

        // -----------------------------------------------------------------------
        // Helpers
        // -----------------------------------------------------------------------

        /**
         * Build an AdminLessonModel stub whose database:
         *  - Returns $loadObjectResult from loadObject() (used by loadLessonRow).
         *  - Returns [] from loadObjectList() (no enrolled/waiting students).
         *
         * @param   object|null  $loadObjectResult  Lesson row or null.
         *
         * @return  AdminLessonModel
         */
        private function makeModelWithLoadObject(?object $loadObjectResult): AdminLessonModel
        {
            $qb = new class {
                public function select(mixed $x): static
                {
                    return $this;
                }

                public function from(mixed $t): static
                {
                    return $this;
                }

                public function join(mixed ...$a): static
                {
                    return $this;
                }

                public function where(mixed $c): static
                {
                    return $this;
                }

                public function order(mixed $o): static
                {
                    return $this;
                }
            };

            $db = new class ($qb, $loadObjectResult) {
                private array $errors = [];

                public function __construct(
                    private readonly object $qb,
                    private readonly ?object $loadObjectResult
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

                public function quote(mixed $value): string
                {
                    return "'" . $value . "'";
                }

                public function setQuery(mixed $q): static
                {
                    return $this;
                }

                public function loadObject(): ?object
                {
                    return $this->loadObjectResult;
                }

                public function loadObjectList(): array
                {
                    return [];
                }

                public function loadAssocList(): array
                {
                    return [];
                }
            };

            return new class ($db) extends AdminLessonModel {
                private array $errors = [];

                public function __construct(private readonly object $db)
                {
                }

                public function setError($error): void
                {
                    $this->errors[] = (string) $error;
                }

                public function getError($i = null, $toString = true): string
                {
                    return $this->errors[0] ?? '';
                }

                public function getState($property = null, $default = null): mixed
                {
                    return $default;
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };
        }
    }
}
