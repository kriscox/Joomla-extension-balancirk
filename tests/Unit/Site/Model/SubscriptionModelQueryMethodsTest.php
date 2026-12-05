<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Site
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

namespace CoCoCo\Component\Balancirk\Tests\Unit\Site\Model;

use CoCoCo\Component\Balancirk\Site\Model\SubscriptionModel;
use PHPUnit\Framework\TestCase;

if (!class_exists(\Joomla\CMS\MVC\Model\AdminModel::class)) {
    // phpcs:ignore -- simple alias sufficient for isolating these methods
    class_alias(\stdClass::class, \Joomla\CMS\MVC\Model\AdminModel::class);
}

/**
 * Tests for SubscriptionModel::countPresences() and getSubscriptionRecord()
 * DB-backed paths.
 *
 * Guard clauses (zero/negative IDs) are covered in SubscriptionModelDeleteTest.
 * This file focuses on the paths that execute a database query so that regressions
 * in the SELECT logic or result handling are caught:
 *
 *  - countPresences() must return the integer DB count for valid IDs.
 *  - countPresences() must cast a string DB result to int.
 *  - getSubscriptionRecord() must return the loaded row for a valid ID.
 *  - getSubscriptionRecord() must return null when no row is found (null/false).
 *
 * @since  1.3.28
 */
class SubscriptionModelQueryMethodsTest extends TestCase
{
    // -------------------------------------------------------------------------
    // countPresences() — DB-backed path
    // -------------------------------------------------------------------------

    /**
     * When both IDs are valid, countPresences() must return the integer count
     * returned by the database query.
     *
     * @return void
     */
    public function testCountPresencesReturnsDbCountForValidIds(): void
    {
        $model = $this->makeModelWithLoadResult(7);

        $this->assertSame(7, $model->countPresences(3, 5));
    }

    /**
     * countPresences() must cast the DB result to int (a string "3" from the
     * DB layer must be returned as integer 3).
     *
     * @return void
     */
    public function testCountPresencesCastsResultToInt(): void
    {
        $model = $this->makeModelWithLoadResult('3');

        $this->assertSame(3, $model->countPresences(1, 2));
    }

    // -------------------------------------------------------------------------
    // getSubscriptionRecord() — DB-backed paths
    // -------------------------------------------------------------------------

    /**
     * When the database returns a row, getSubscriptionRecord() must return
     * that row object unchanged.
     *
     * @return void
     */
    public function testGetSubscriptionRecordReturnsRowWhenFound(): void
    {
        $expected = (object) ['id' => 42, 'student' => 7, 'lesson' => 5, 'subscribed' => 0];
        $model    = $this->makeModelWithLoadObject($expected);

        $result = $model->getSubscriptionRecord(42);

        $this->assertSame($expected, $result);
    }

    /**
     * When the database returns null (no matching row), getSubscriptionRecord()
     * must return null.
     *
     * @return void
     */
    public function testGetSubscriptionRecordReturnsNullWhenNotFound(): void
    {
        $model = $this->makeModelWithLoadObject(null);

        $this->assertNull($model->getSubscriptionRecord(99));
    }

    /**
     * When the database returns false (some drivers return false for no row),
     * getSubscriptionRecord() must coerce the result to null rather than
     * propagating false to the caller.
     *
     * @return void
     */
    public function testGetSubscriptionRecordReturnsNullWhenDbReturnsFalse(): void
    {
        $model = $this->makeModelWithLoadObject(false);

        $this->assertNull($model->getSubscriptionRecord(99));
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Create a SubscriptionModel subclass whose fake DB returns a fixed value
     * from loadResult() (used by countPresences()).
     *
     * @param   mixed  $loadResultValue  Value returned by the fake DB.
     *
     * @return  SubscriptionModel
     */
    private function makeModelWithLoadResult(mixed $loadResultValue): SubscriptionModel
    {
        $db = $this->makeDb(null, $loadResultValue);

        return new class ($db) extends SubscriptionModel {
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
     * Create a SubscriptionModel subclass whose fake DB returns a fixed value
     * from loadObject() (used by getSubscriptionRecord()).
     *
     * @param   object|false|null  $loadObjectValue  Value returned by the fake DB.
     *
     * @return  SubscriptionModel
     */
    private function makeModelWithLoadObject(mixed $loadObjectValue): SubscriptionModel
    {
        $db = $this->makeDb($loadObjectValue, null);

        return new class ($db) extends SubscriptionModel {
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
     * Build a minimal database stub.
     *
     * @param   mixed  $loadObjectValue  Returned by loadObject().
     * @param   mixed  $loadResultValue  Returned by loadResult().
     *
     * @return  object
     */
    private function makeDb(mixed $loadObjectValue, mixed $loadResultValue): object
    {
        return new class ($loadObjectValue, $loadResultValue) {
            public function __construct(
                private readonly mixed $loadObjectValue,
                private readonly mixed $loadResultValue
            ) {
            }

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

            public function loadResult(): mixed
            {
                return $this->loadResultValue;
            }

            public function loadObject(): mixed
            {
                return $this->loadObjectValue;
            }
        };
    }
}
