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
     * Tests for AdminLessonModel::settleWaitlist() guards and getWaitlistOrdered()
     * routing.
     *
     * Key regression risks:
     *  - lessonId ≤ 0 must reject immediately with an error.
     *  - Overlapping promote and dismiss id sets must be rejected.
     *  - A non-FIFO promote selection without confirmFifoOverride must be rejected.
     *  - A missing lesson row must be rejected after ordering checks pass.
     *  - getWaitlistOrdered() must delegate to WaitlistSettlementHelper and return
     *    its result unchanged.
     *
     * @since  1.3.26
     */
    class LessonModelSettleWaitlistTest extends TestCase
    {
        // -----------------------------------------------------------------------
        // Guard — invalid lesson id
        // -----------------------------------------------------------------------

        /**
         * lessonId ≤ 0 must return false and set an error immediately without
         * touching the database.
         *
         * @return void
         */
        public function testSettleWaitlistReturnsFalseForZeroLessonId(): void
        {
            $model = $this->makeModelThatMustNotQueryDb();

            $result = $model->settleWaitlist(0, [], []);

            $this->assertFalse($result);
            $this->assertStringContainsString('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError());
        }

        /**
         * A negative lesson id must also be rejected.
         *
         * @return void
         */
        public function testSettleWaitlistReturnsFalseForNegativeLessonId(): void
        {
            $model = $this->makeModelThatMustNotQueryDb();

            $this->assertFalse($model->settleWaitlist(-1, [], []));
        }

        // -----------------------------------------------------------------------
        // Guard — overlapping promote / dismiss id sets
        // -----------------------------------------------------------------------

        /**
         * When a subscription id appears in both promoteIds and dismissIds,
         * settleWaitlist() must reject with OVERLAP error without modifying data.
         *
         * @return void
         */
        public function testSettleWaitlistReturnsFalseWhenPromoteAndDismissOverlap(): void
        {
            $db = $this->makeEmptyWaitlistDb();
            $model = $this->makeModelWithDb($db);

            $result = $model->settleWaitlist(5, [1, 2, 3], [3, 4]);

            $this->assertFalse($result);
            $this->assertStringContainsString('COM_BALANCIRK_WAITLIST_SETTLE_OVERLAP', $model->getError());
        }

        // -----------------------------------------------------------------------
        // Guard — non-FIFO selection without override
        // -----------------------------------------------------------------------

        /**
         * When promote ids do not form a FIFO prefix of the ordered waiting list
         * and confirmFifoOverride is false, settleWaitlist() must reject.
         *
         * @return void
         */
        public function testSettleWaitlistReturnsFalseForNonFifoWithoutOverride(): void
        {
            // Waiting list ordered by signup: id 10 first, then 20, then 30.
            $db = $this->makeWaitlistDb([
                (object) ['id' => 10, 'student' => 1, 'subscribed' => 1, 'lesson' => 5, 'fifo_rank' => 1],
                (object) ['id' => 20, 'student' => 2, 'subscribed' => 1, 'lesson' => 5, 'fifo_rank' => 2],
                (object) ['id' => 30, 'student' => 3, 'subscribed' => 1, 'lesson' => 5, 'fifo_rank' => 3],
            ]);
            $model = $this->makeModelWithDb($db);

            // Trying to promote id 20 without id 10 — not a FIFO prefix.
            $result = $model->settleWaitlist(5, [20], [], false);

            $this->assertFalse($result);
            $this->assertStringContainsString('COM_BALANCIRK_WAITLIST_SETTLE_FIFO_REQUIRED', $model->getError());
        }

        /**
         * With confirmFifoOverride = true, a non-FIFO selection must proceed past
         * the FIFO guard (may still fail on loadLessonRow if DB returns null).
         *
         * @return void
         */
        public function testSettleWaitlistBypassesFifoCheckWhenOverrideIsTrue(): void
        {
            $db = $this->makeWaitlistDb([
                (object) ['id' => 10, 'student' => 1, 'subscribed' => 1, 'lesson' => 5, 'fifo_rank' => 1],
                (object) ['id' => 20, 'student' => 2, 'subscribed' => 1, 'lesson' => 5, 'fifo_rank' => 2],
            ]);
            $model = $this->makeModelWithDb($db);

            // Non-FIFO but override = true → error must be SAVE_FAILED (lesson not found),
            // not FIFO_REQUIRED.
            $result = $model->settleWaitlist(5, [20], [], true);

            $this->assertFalse($result);
            $this->assertStringNotContainsString('FIFO_REQUIRED', $model->getError());
            $this->assertStringContainsString('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError());
        }

        // -----------------------------------------------------------------------
        // Guard — lesson not found
        // -----------------------------------------------------------------------

        /**
         * When the lesson row cannot be loaded after all ordering checks pass,
         * settleWaitlist() must return false with SAVE_FAILED.
         *
         * @return void
         */
        public function testSettleWaitlistReturnsFalseWhenLessonNotFound(): void
        {
            $db = $this->makeEmptyWaitlistDb();
            $model = $this->makeModelWithDb($db);

            // Empty promoteIds / dismissIds pass the overlap and FIFO checks,
            // but loadLessonRow() returns null (DB loadObject returns null).
            $result = $model->settleWaitlist(5, [], []);

            $this->assertFalse($result);
            $this->assertStringContainsString('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->getError());
        }

        // -----------------------------------------------------------------------
        // getWaitlistOrdered() — id resolution
        // -----------------------------------------------------------------------

        /**
         * getWaitlistOrdered() must return [] when no lesson id can be resolved
         * (explicit 0, state 0, item id 0).
         *
         * WaitlistSettlementHelper::listWaitingOrdered() guards against lessonId ≤ 0
         * and returns [] without issuing any SQL — but getWaitlistOrdered() still
         * calls getDatabase() before delegating.  The test therefore provides a
         * minimal DB stub to satisfy that call.
         *
         * @return void
         */
        public function testGetWaitlistOrderedReturnsEmptyWhenNoLessonId(): void
        {
            $db = $this->makeEmptyWaitlistDb();

            $model = new class ($db) extends AdminLessonModel {
                public function __construct(private readonly object $db)
                {
                }

                public function getState($property = null, $default = null): mixed
                {
                    return 0;
                }

                public function getItem($pk = null): object
                {
                    return (object) ['id' => 0];
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };

            $this->assertSame([], $model->getWaitlistOrdered());
        }

        /**
         * getWaitlistOrdered() must return whatever WaitlistSettlementHelper
         * provides when a valid lesson id is resolved.
         *
         * @return void
         */
        public function testGetWaitlistOrderedReturnsRowsFromHelper(): void
        {
            $expected = [
                (object) ['id' => 11, 'student' => 2, 'fifo_rank' => 1],
            ];

            $db = $this->makeWaitlistDb($expected);

            $model = new class ($db) extends AdminLessonModel {
                public function __construct(private readonly object $db)
                {
                }

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };

            $this->assertSame($expected, $model->getWaitlistOrdered(7));
        }

        // -----------------------------------------------------------------------
        // Helpers
        // -----------------------------------------------------------------------

        /**
         * Build an AdminLessonModel stub that throws if getDatabase() is called.
         *
         * @return AdminLessonModel
         */
        private function makeModelThatMustNotQueryDb(): AdminLessonModel
        {
            return new class extends AdminLessonModel {
                private array $errors = [];

                public function __construct()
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

                public function getDatabase(): never
                {
                    throw new \LogicException('Must not query DB');
                }
            };
        }

        /**
         * Build an AdminLessonModel with an injected fake DB.
         *
         * @param   object  $db  Fake database.
         *
         * @return  AdminLessonModel
         */
        private function makeModelWithDb(object $db): AdminLessonModel
        {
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

                public function getDatabase(): object
                {
                    return $this->db;
                }
            };
        }

        /**
         * Build a fake DB where loadObjectList() returns $rows and
         * loadObject() returns null (lesson not found).
         *
         * @param   array  $rows  Waiting-list rows.
         *
         * @return  object
         */
        private function makeWaitlistDb(array $rows): object
        {
            $qb = new class {
                public function select(mixed $x): static { return $this; }
                public function from(mixed $t): static { return $this; }
                public function join(mixed ...$a): static { return $this; }
                public function where(mixed $c): static { return $this; }
                public function order(mixed $o): static { return $this; }
                public function update(mixed $t): static { return $this; }
                public function set(mixed $s): static { return $this; }
            };

            return new class ($qb, $rows) {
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

                public function quote(mixed $v): string
                {
                    return "'" . $v . "'";
                }

                public function setQuery(mixed $q): static
                {
                    return $this;
                }

                public function loadObject(): ?object
                {
                    return null;
                }

                public function loadObjectList(): array
                {
                    return $this->rows;
                }

                public function execute(): bool
                {
                    return true;
                }
            };
        }

        /**
         * Build a fake DB with an empty waiting list and no lesson row.
         *
         * @return object
         */
        private function makeEmptyWaitlistDb(): object
        {
            return $this->makeWaitlistDb([]);
        }
    }
}
