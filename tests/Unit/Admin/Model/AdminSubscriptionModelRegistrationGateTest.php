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
// AdminModel is already defined by AdminLessonModelCancellationPreviewTest.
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
        }
    }
}

// ---------------------------------------------------------------------------
// Test class
// ---------------------------------------------------------------------------

namespace CoCoCo\Component\Balancirk\Tests\Unit\Admin\Model {
    use CoCoCo\Component\Balancirk\Administrator\Model\SubscriptionModel as AdminSubscriptionModel;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for admin SubscriptionModel::add() — canCreate() registration gate.
     *
     * add() contains the guard:
     *   if (!$this->canCreate() && !$this->isLessonOpenForRegistration($lesson))
     *       → reject with REGISTRATION_CLOSED
     *
     * Key regression risks:
     *  - When canCreate() is true, a closed registration must NOT block the enrolment.
     *  - When canCreate() is false, a closed registration MUST block the enrolment.
     *  - When canCreate() is false but registration is open, the enrolment proceeds.
     *
     * @since  1.3.26
     */
    class AdminSubscriptionModelRegistrationGateTest extends TestCase
    {
        /**
         * Staff with canCreate() = true can enrol into a registration-closed lesson.
         *
         * @return void
         */
        #[RunInSeparateProcess]
        #[PreserveGlobalState(false)]
        public function testAddAllowsStaffToEnrolInClosedLesson(): void
        {
            $this->defineStubs();

            $lesson = $this->makeClosedLesson();
            $db = $this->makeDatabase($lesson, $this->makeEligibleStudent(), [null, 5]);
            $model = $this->makeModel($db, canCreate: true);

            $result = $model->add(['student' => 7, 'lesson' => 5]);

            $this->assertTrue($result, 'Staff must bypass the registration-closed gate');
        }

        /**
         * A non-staff user cannot enrol when registration is closed.
         *
         * @return void
         */
        #[RunInSeparateProcess]
        #[PreserveGlobalState(false)]
        public function testAddBlocksNonStaffWhenRegistrationClosed(): void
        {
            $this->defineStubs();

            $lesson = $this->makeClosedLesson();
            $db = $this->makeDatabase($lesson, $this->makeEligibleStudent());
            $model = $this->makeModel($db, canCreate: false);

            $result = $model->add(['student' => 7, 'lesson' => 5]);

            $this->assertFalse($result);
            $this->assertStringContainsString(
                'COM_BALANCIRK_SUBSCRIPTION_REGISTRATION_CLOSED',
                $model->getError()
            );
        }

        /**
         * A non-staff user can enrol when registration is open.
         *
         * @return void
         */
        #[RunInSeparateProcess]
        #[PreserveGlobalState(false)]
        public function testAddAllowsNonStaffWhenRegistrationIsOpen(): void
        {
            $this->defineStubs();

            $lesson = $this->makeOpenLesson();
            $db = $this->makeDatabase($lesson, $this->makeEligibleStudent(), [null, 5]);
            $model = $this->makeModel($db, canCreate: false);

            $result = $model->add(['student' => 7, 'lesson' => 5]);

            $this->assertTrue($result, 'Non-staff may enrol when registration is open');
        }

        // -----------------------------------------------------------------------
        // Helpers — stubs
        // -----------------------------------------------------------------------

        private function defineStubs(): void
        {
            if (!class_exists(\Joomla\CMS\Language\Text::class)) {
                // phpcs:ignore Squiz.PHP.Eval.Discouraged
                eval(
                    'namespace Joomla\\CMS\\Language;'
                    . ' class Text {'
                    . ' public static function _(string $k): string { return $k; }'
                    . ' public static function sprintf(string $k, mixed ...$a): string { return $k; }'
                    . ' }'
                );
            }

            if (!class_exists(\Joomla\CMS\Component\ComponentHelper::class)) {
                // phpcs:ignore Squiz.PHP.Eval.Discouraged
                eval(
                    'namespace Joomla\\CMS\\Component;'
                    . ' class ComponentHelper {'
                    . ' public static function getParams(string $e): object {'
                    . '   return new class { public function get(string $k, mixed $d = null): mixed { return $d; } };'
                    . ' } }'
                );
            }
        }

        // -----------------------------------------------------------------------
        // Helpers — fixtures
        // -----------------------------------------------------------------------

        /**
         * A lesson whose registration window is closed (past end_registration).
         *
         * @return object
         */
        private function makeClosedLesson(): object
        {
            return (object) [
                'id' => 5,
                'year' => 2099,
                'state' => '2',
                'start' => '2099-09-01',
                'end' => '2100-06-30',
                'start_registration' => '2099-01-01',
                'end_registration' => '2099-01-02',
                'min_age' => null,
                'max_age' => null,
                'max_students' => 20,
                'name' => 'Closed',
            ];
        }

        /**
         * A lesson whose registration window is currently open.
         *
         * @return object
         */
        private function makeOpenLesson(): object
        {
            return (object) [
                'id' => 5,
                'year' => 2099,
                'state' => '1',
                'start' => '2099-09-01',
                'end' => '2100-06-30',
                'start_registration' => '2000-01-01',
                'end_registration' => '2099-12-31',
                'min_age' => null,
                'max_age' => null,
                'max_students' => 20,
                'name' => 'Open',
            ];
        }

        private function makeEligibleStudent(): object
        {
            return (object) [
                'id' => 7,
                'birthdate' => '2015-06-01',
                'firstname' => 'Jan',
                'name' => 'Peeters',
            ];
        }

        // -----------------------------------------------------------------------
        // Helpers — model factory
        // -----------------------------------------------------------------------

        private function makeModel(object $db, bool $canCreate): AdminSubscriptionModel
        {
            return new class ($db, $canCreate) extends AdminSubscriptionModel {
                private array $errors = [];

                public function __construct(
                    private readonly object $db,
                    private readonly bool $canCreateValue
                ) {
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
                    return $this->canCreateValue;
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };
        }

        // -----------------------------------------------------------------------
        // Helpers — database stub
        // -----------------------------------------------------------------------

        /**
         * @param   array<int, mixed>  $loadResultSequence  Ordered results for loadResult().
         */
        private function makeDatabase(
            object $lesson,
            object $student,
            array $loadResultSequence = []
        ): object {
            $qb = new class {
                public string $from = '';
                public string $mode = 'select';
                public string $insertedValues = '';

                public function select(mixed $x): static { $this->mode = 'select'; return $this; }
                public function insert(mixed $t): static { $this->mode = 'insert'; $this->from = (string) $t; return $this; }
                public function columns(mixed $c): static { return $this; }
                public function values(mixed $v): static { $this->insertedValues = (string) $v; return $this; }
                public function from(mixed $t): static { $this->from = (string) $t; return $this; }
                public function join(mixed ...$a): static { return $this; }
                public function where(mixed $c): static { return $this; }
            };

            return new class ($qb, $lesson, $student, $loadResultSequence) {
                public bool $insertCalled = false;
                private object $activeQuery;
                private int $loadResultIndex = 0;

                public function __construct(
                    private readonly object $qb,
                    private readonly object $lesson,
                    private readonly object $student,
                    private readonly array $loadResultSequence
                ) {
                    $this->activeQuery = $qb;
                }

                public function getQuery(bool $new = true): object
                {
                    if ($new) {
                        $this->qb->from = '';
                        $this->qb->mode = 'select';
                        $this->qb->insertedValues = '';
                    }

                    $this->activeQuery = $this->qb;

                    return $this->qb;
                }

                public function createQuery(): object
                {
                    return $this->getQuery(true);
                }

                public function quoteName(mixed $n, mixed $a = null): mixed
                {
                    if (is_array($n)) {
                        return array_map(static fn($p) => '`' . $p . '`', $n);
                    }

                    $name = '`' . $n . '`';

                    return $a !== null ? $name . ' AS `' . $a . '`' : $name;
                }

                public function quote(mixed $value): string
                {
                    return "'" . $value . "'";
                }

                public function setQuery(mixed $q): static
                {
                    $this->activeQuery = $q;

                    return $this;
                }

                public function loadObject(): ?object
                {
                    $from = (string) ($this->activeQuery->from ?? '');

                    if (str_contains($from, 'lessons')) {
                        return $this->lesson;
                    }

                    if (str_contains($from, 'students')) {
                        return $this->student;
                    }

                    return null;
                }

                public function loadResult(): mixed
                {
                    return $this->loadResultSequence[$this->loadResultIndex++] ?? null;
                }

                public function loadObjectList(): array
                {
                    return [];
                }

                public function execute(): bool
                {
                    if (($this->activeQuery->mode ?? '') === 'insert') {
                        $this->insertCalled = true;
                    }

                    return true;
                }

                public function insertid(): int
                {
                    return 99;
                }
            };
        }
    }
}
