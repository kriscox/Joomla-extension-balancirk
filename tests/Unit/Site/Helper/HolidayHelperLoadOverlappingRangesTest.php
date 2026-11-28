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
 * loadOverlappingRanges() queries the holiday table for ranges that overlap
 * [fromIso, toIso], converts each row to {start, end}, and skips rows with
 * invalid dates.
 *
 * Key regression risks:
 *  - Empty fromIso or toIso must return [] without touching the DB.
 *  - Rows returned by loadAssocList() must be parsed to {start, end} arrays.
 *  - Rows with invalid or empty date values must be silently dropped.
 *  - A database exception must be caught and return [].
 *  - The WHERE clause must correctly encode the overlap condition.
 *
 * @since  1.3.24
 */
class HolidayHelperLoadOverlappingRangesTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Guard — empty arguments
    // -----------------------------------------------------------------------

    public function testReturnsEmptyWhenFromIsoIsEmpty(): void
    {
        $db = $this->makeDb([]);

        $this->assertSame([], HolidayHelper::loadOverlappingRanges($db, '', '2026-09-30'));
    }

    public function testReturnsEmptyWhenToIsoIsEmpty(): void
    {
        $db = $this->makeDb([]);

        $this->assertSame([], HolidayHelper::loadOverlappingRanges($db, '2026-09-01', ''));
    }

    public function testReturnsEmptyWhenBothArgsAreEmpty(): void
    {
        $db = $this->makeDb([]);

        $this->assertSame([], HolidayHelper::loadOverlappingRanges($db, '', ''));
    }

    // -----------------------------------------------------------------------
    // Successful DB query
    // -----------------------------------------------------------------------

    public function testReturnsParsedRangesFromDb(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-10-26', 'end' => '2026-10-30'],
            ['start' => '2026-12-21', 'end' => '2027-01-03'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-10-01', '2026-10-31');

        $this->assertCount(2, $result);
        $this->assertSame('2026-10-26', $result[0]['start']);
        $this->assertSame('2026-10-30', $result[0]['end']);
        $this->assertSame('2026-12-21', $result[1]['start']);
        $this->assertSame('2027-01-03', $result[1]['end']);
    }

    public function testParsesDatetimeColumnValues(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-12-21 00:00:00', 'end' => '2027-01-03 00:00:00'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-12-01', '2027-01-31');

        $this->assertSame('2026-12-21', $result[0]['start'] ?? '');
        $this->assertSame('2027-01-03', $result[0]['end'] ?? '');
    }

    public function testEmptyDbResultReturnsEmptyArray(): void
    {
        $db = $this->makeDb([]);

        $this->assertSame(
            [],
            HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2026-09-30')
        );
    }

    // -----------------------------------------------------------------------
    // Filtering invalid rows
    // -----------------------------------------------------------------------

    public function testRowsWithInvalidStartDateAreDropped(): void
    {
        $db = $this->makeDb([
            ['start' => 'not-a-date', 'end' => '2026-10-30'],
            ['start' => '2026-10-26', 'end' => '2026-10-30'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-10-01', '2026-10-31');

        $this->assertCount(1, $result);
        $this->assertSame('2026-10-26', $result[0]['start']);
    }

    public function testRowsWithMissingEndDateAreDropped(): void
    {
        $db = $this->makeDb([
            ['start' => '2026-10-26', 'end' => null],
            ['start' => '2026-11-01', 'end' => '2026-11-05'],
        ]);

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-10-01', '2026-11-30');

        $this->assertCount(1, $result);
        $this->assertSame('2026-11-01', $result[0]['start']);
    }

    // -----------------------------------------------------------------------
    // Exception handling
    // -----------------------------------------------------------------------

    public function testDbExceptionReturnsEmptyArray(): void
    {
        $db = $this->makeThrowingDb();

        $result = HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2026-09-30');

        $this->assertSame([], $result);
    }

    // -----------------------------------------------------------------------
    // WHERE clause correctness
    // -----------------------------------------------------------------------

    public function testWhereClauseContainsFromAndToValues(): void
    {
        $capturedWhere = [];
        $db = $this->makeCapturingDb($capturedWhere, []);

        HolidayHelper::loadOverlappingRanges($db, '2026-09-01', '2026-09-30');

        $allWhere = implode(' ', $capturedWhere);
        $this->assertStringContainsString('2026-09-30', $allWhere, 'toIso must appear in WHERE');
        $this->assertStringContainsString('2026-09-01', $allWhere, 'fromIso must appear in WHERE');
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Build a fake DB that returns $assocRows from loadAssocList().
     *
     * @param   array<int, array<string, mixed>>  $assocRows
     */
    private function makeDb(array $assocRows): object
    {
        $qb = new class {
            public function select(mixed $x): static { return $this; }
            public function from(mixed $t): static { return $this; }
            public function where(mixed $c): static { return $this; }
        };

        return new class ($qb, $assocRows) {
            public function __construct(
                private readonly object $qb,
                private readonly array $assocRows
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

                return $a !== null ? '`' . $n . '` AS `' . $a . '`' : '`' . $n . '`';
            }

            public function quote(mixed $v): string
            {
                return "'" . $v . "'";
            }

            public function setQuery(mixed $q): static
            {
                return $this;
            }

            public function loadAssocList(): array
            {
                return $this->assocRows;
            }
        };
    }

    /**
     * Build a fake DB whose createQuery() throws a RuntimeException.
     */
    private function makeThrowingDb(): object
    {
        return new class {
            public function getQuery(bool $new = true): never
            {
                throw new \RuntimeException('DB error');
            }

            public function createQuery(): never
            {
                throw new \RuntimeException('DB error');
            }
        };
    }

    /**
     * Build a fake DB that records WHERE clauses in $capturedWhere.
     *
     * @param   array<int, string>                $capturedWhere
     * @param   array<int, array<string, mixed>>  $assocRows
     */
    private function makeCapturingDb(array &$capturedWhere, array $assocRows): object
    {
        $qb = new class ($capturedWhere) {
            public function __construct(private array &$captured)
            {
            }

            public function select(mixed $x): static { return $this; }
            public function from(mixed $t): static { return $this; }
            public function where(mixed $c): static
            {
                $this->captured[] = (string) $c;

                return $this;
            }
        };

        return new class ($qb, $assocRows) {
            public function __construct(
                private readonly object $qb,
                private readonly array $assocRows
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
                return $a !== null ? '`' . $n . '` AS `' . $a . '`' : '`' . $n . '`';
            }

            public function quote(mixed $v): string
            {
                return "'" . $v . "'";
            }

            public function setQuery(mixed $q): static
            {
                return $this;
            }

            public function loadAssocList(): array
            {
                return $this->assocRows;
            }
        };
    }
}
