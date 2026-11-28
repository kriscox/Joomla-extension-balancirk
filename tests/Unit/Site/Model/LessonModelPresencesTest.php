<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Site
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

namespace CoCoCo\Component\Balancirk\Tests\Unit\Site\Model;

use CoCoCo\Component\Balancirk\Site\Model\LessonModel;
use PHPUnit\Framework\TestCase;

if (!class_exists(\Joomla\CMS\MVC\Model\AdminModel::class)) {
    // phpcs:ignore Generic.Files.SideEffects
    class_alias(\stdClass::class, \Joomla\CMS\MVC\Model\AdminModel::class);
}

/**
 * Tests for LessonModel::getPresences().
 *
 * getPresences() groups presence records by date to build the attendance
 * summary.  Key regression risks:
 *  - The WHERE clause must include the lesson id from getState('lesson.id').
 *  - The query must include a GROUP BY date clause.
 *  - The method must return whatever loadObjectList() provides.
 *
 * @since  1.3.27
 */
class LessonModelPresencesTest extends TestCase
{
    /**
     * getPresences() must return whatever loadObjectList() provides.
     *
     * @return void
     */
    public function testGetPresencesReturnsLoadObjectListResult(): void
    {
        $expected = [
            (object) ['date' => '2026-10-01', 'count' => 3],
            (object) ['date' => '2026-10-08', 'count' => 5],
        ];

        [$model] = $this->makeModelAndCapture($expected, lessonStateId: 11);

        $this->assertSame($expected, $model->getPresences());
    }

    /**
     * The WHERE clause must contain the lesson id from getState('lesson.id').
     *
     * @return void
     */
    public function testGetPresencesUsesStateLessonId(): void
    {
        [$model, $capture] = $this->makeModelAndCapture([], lessonStateId: 42);

        $model->getPresences();

        $this->assertStringContainsString('42', $capture->where[0] ?? '');
    }

    /**
     * getPresences() must add a GROUP BY clause for the 'date' column.
     *
     * @return void
     */
    public function testGetPresencesAddsGroupByDate(): void
    {
        [$model, $capture] = $this->makeModelAndCapture([], lessonStateId: 1);

        $model->getPresences();

        $this->assertNotEmpty($capture->group, 'GROUP BY must be set');
        $this->assertStringContainsString('date', (string) ($capture->group[0] ?? ''));
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * @return array{0: LessonModel, 1: object}
     */
    private function makeModelAndCapture(array $rows, int $lessonStateId): array
    {
        $capture = new class {
            /** @var string[] */
            public array $where = [];
            /** @var string[] */
            public array $group = [];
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

            public function where(mixed $c): static
            {
                $this->capture->where[] = (string) $c;

                return $this;
            }

            public function group(mixed $g): static
            {
                $this->capture->group[] = (string) $g;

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

            public function quote(mixed $v): string
            {
                return "'" . $v . "'";
            }

            public function setQuery(mixed $q): static
            {
                return $this;
            }

            public function loadObjectList(): array
            {
                return $this->rows;
            }
        };

        $model = new class ($db, $lessonStateId) extends LessonModel {
            public function __construct(
                private readonly object $db,
                private readonly int $lessonStateId
            ) {
            }

            public function getState($property = null, $default = null): mixed
            {
                return $property === 'lesson.id' ? $this->lessonStateId : $default;
            }

            public function getDatabase(): object
            {
                return $this->db;
            }
        };

        return [$model, $capture];
    }
}
