<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Admin
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

// ---------------------------------------------------------------------------
// Joomla stubs required for loading the Admin SubscriptionModel class.
// Bracketed namespace syntax is required when mixing multiple namespace blocks.
//
// This file (AdminSubscriptionModelMissing*) loads after
// AdminSubscriptionModelDeleteTest.php (D < M alphabetically) in the shared
// process, so these stubs are normally skipped by class_exists() checks.
// They are still included here so the file works correctly when run in
// isolation (e.g. phpunit tests/Unit/Admin/Model/AdminSubscriptionModelMissingLessonTest.php).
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

            public function validate($form, $data, $group = null)
            {
                return $data;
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

    use CoCoCo\Component\Balancirk\Administrator\Model\SubscriptionModel as AdminSubscriptionModel;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for admin SubscriptionModel::add() guard clauses not covered
     * by AdminSubscriptionModelAddGuardsTest.
     *
     * Covers:
     *  - Rejection when studentId is zero (pre-DB guard).
     *  - Rejection when lessonId is zero (pre-DB guard).
     *  - Rejection when the lesson is not found in the database (loadLesson
     *    returns null for a non-zero lessonId).
     *
     * These guards prevent malformed or orphaned data from ever reaching the
     * INSERT path.  A regression here would silently enrol a student into a
     * non-existent lesson.
     *
     * @since  1.3.28
     */
    class AdminSubscriptionModelMissingLessonTest extends TestCase
    {
        /**
         * add() must return false with a SAVE_FAILED error when studentId is zero.
         *
         * @return void
         */
        public function testAddRejectsZeroStudentId(): void
        {
            $model = $this->makeModel($this->makeNullLessonDb());

            $result = $model->add(['student' => 0, 'lesson' => 5]);

            $this->assertFalse($result);
            $this->assertStringContainsString('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError());
        }

        /**
         * add() must return false with a SAVE_FAILED error when lessonId is zero.
         *
         * @return void
         */
        public function testAddRejectsZeroLessonId(): void
        {
            $model = $this->makeModel($this->makeNullLessonDb());

            $result = $model->add(['student' => 7, 'lesson' => 0]);

            $this->assertFalse($result);
            $this->assertStringContainsString('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError());
        }

        /**
         * add() must return false with a REGISTRATION_CLOSED error when the
         * lesson row cannot be found in the database (loadLesson returns null).
         *
         * @return void
         */
        public function testAddRejectsWhenLessonNotFoundInDatabase(): void
        {
            $model = $this->makeModel($this->makeNullLessonDb());

            $result = $model->add(['student' => 7, 'lesson' => 99]);

            $this->assertFalse($result);
            $this->assertStringContainsString(
                'COM_BALANCIRK_SUBSCRIPTION_REGISTRATION_CLOSED',
                $model->getError()
            );
        }

        // -------------------------------------------------------------------------
        // Helpers — model factory
        // -------------------------------------------------------------------------

        /**
         * Create an AdminSubscriptionModel subclass that captures errors and
         * returns the supplied fake database from getDatabase().
         *
         * canCreate() returns false so the registration-window check applies;
         * for the missing-lesson test we return before that check anyway.
         *
         * @param   object  $db  Fake database.
         *
         * @return  AdminSubscriptionModel
         */
        private function makeModel(object $db): AdminSubscriptionModel
        {
            return new class ($db) extends AdminSubscriptionModel {
                /** @var list<string> */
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

                public function canCreate(): bool
                {
                    return false;
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };
        }

        // -------------------------------------------------------------------------
        // Helpers — database stub
        // -------------------------------------------------------------------------

        /**
         * Build a minimal database stub whose loadObject() always returns null
         * (simulating a lesson that does not exist in the database).
         *
         * @return  object
         */
        private function makeNullLessonDb(): object
        {
            return new class {
                public function createQuery(): object
                {
                    return new class {
                        public function select(mixed $x): static
                        {
                            return $this;
                        }

                        public function from(mixed $t): static
                        {
                            return $this;
                        }

                        public function where(mixed $c): static
                        {
                            return $this;
                        }
                    };
                }

                public function quoteName(mixed $n, mixed $a = null): mixed
                {
                    if (is_array($n)) {
                        return array_map(static fn($part) => '`' . $part . '`', $n);
                    }

                    return '`' . $n . '`';
                }

                public function setQuery(mixed $q): static
                {
                    return $this;
                }

                public function loadObject(): ?object
                {
                    return null;
                }
            };
        }
    }
}
