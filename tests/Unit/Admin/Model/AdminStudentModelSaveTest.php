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
// AdminModel is already defined by AdminLessonModelCancellationPreviewTest (C < St).
// The save() method and $capturedSaveData are defined in that stub so they
// are available here without re-declaring them.
// ---------------------------------------------------------------------------

namespace Joomla\CMS\MVC\Model {
    if (!class_exists('Joomla\\CMS\\MVC\\Model\\AdminModel')) {
        abstract class AdminModel
        {
            public static ?array $capturedSaveData = null;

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
    use CoCoCo\Component\Balancirk\Administrator\Model\StudentModel as AdminStudentModel;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for AdminStudentModel::save() increased_benefit normalisation.
     *
     * Unchecked checkboxes are submitted as absent (null or missing key) but must
     * always be persisted as explicit 0.  Checked checkboxes arrive as 1 and
     * must pass through unchanged.
     *
     * @since  1.3.27
     */
    class AdminStudentModelSaveTest extends TestCase
    {
        protected function setUp(): void
        {
            \Joomla\CMS\MVC\Model\AdminModel::$capturedSaveData = null;
        }

        /**
         * null increased_benefit must become 0 before parent::save() is called.
         *
         * @return void
         */
        public function testSaveNormalisesNullIncreasedBenefitToZero(): void
        {
            $model = $this->makeModel();

            $model->save(['increased_benefit' => null]);

            $this->assertSame(
                0,
                \Joomla\CMS\MVC\Model\AdminModel::$capturedSaveData['increased_benefit'] ?? -1
            );
        }

        /**
         * Empty-string increased_benefit must become 0.
         *
         * @return void
         */
        public function testSaveNormalisesEmptyStringIncreasedBenefitToZero(): void
        {
            $model = $this->makeModel();

            $model->save(['increased_benefit' => '']);

            $this->assertSame(
                0,
                \Joomla\CMS\MVC\Model\AdminModel::$capturedSaveData['increased_benefit'] ?? -1
            );
        }

        /**
         * Integer 0 must stay 0.
         *
         * @return void
         */
        public function testSaveKeepsIntZeroAsZero(): void
        {
            $model = $this->makeModel();

            $model->save(['increased_benefit' => 0]);

            $this->assertSame(
                0,
                \Joomla\CMS\MVC\Model\AdminModel::$capturedSaveData['increased_benefit'] ?? -1
            );
        }

        /**
         * Integer 1 must stay 1.
         *
         * @return void
         */
        public function testSaveKeepsIntOneAsOne(): void
        {
            $model = $this->makeModel();

            $model->save(['increased_benefit' => 1]);

            $this->assertSame(
                1,
                \Joomla\CMS\MVC\Model\AdminModel::$capturedSaveData['increased_benefit'] ?? -1
            );
        }

        /**
         * A missing increased_benefit key (simulates an unchecked checkbox absent
         * from the POST payload) must default to 0.
         *
         * @return void
         */
        public function testSaveDefaultsMissingIncreasedBenefitKeyToZero(): void
        {
            $model = $this->makeModel();

            $model->save(['other_field' => 'value']);

            $this->assertSame(
                0,
                \Joomla\CMS\MVC\Model\AdminModel::$capturedSaveData['increased_benefit'] ?? -1
            );
        }

        // -----------------------------------------------------------------------
        // Helper
        // -----------------------------------------------------------------------

        /**
         * Return an AdminStudentModel instance that bypasses the constructor.
         *
         * @return AdminStudentModel
         */
        private function makeModel(): AdminStudentModel
        {
            return new class extends AdminStudentModel {
                public function __construct()
                {
                }
            };
        }
    }
}
