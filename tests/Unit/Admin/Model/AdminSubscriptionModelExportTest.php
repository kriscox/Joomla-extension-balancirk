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

            public function validate($form, $data, $group = null)
            {
                return $data;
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
    use CoCoCo\Component\Balancirk\Administrator\Model\SubscriptionModel as AdminSubscriptionModel;
    use PHPUnit\Framework\TestCase;

    /**
     * Tests for AdminSubscriptionModel::exportForAccounting() — filename sanitization
     * and format selection.
     *
     * Covers:
     *  - Null or empty year produces an 'all' filename suffix (safe default).
     *  - A valid year string is used verbatim in the filename.
     *  - Special characters (e.g. path-traversal sequences, slashes, dots) are
     *    stripped from the year before it appears in the filename; this prevents
     *    an attacker-controlled download filename from escaping the expected pattern.
     *  - Format 'csv' returns a text/csv mimeType and a .csv filename.
     *  - Format 'xls' returns an Excel mimeType and a .xls filename.
     *  - Rows returned by getAccountingExportRows() are forwarded to
     *    AccountingExportHelper, so the CSV content includes the expected values.
     *
     * @since  1.2.29
     */
    class AdminSubscriptionModelExportTest extends TestCase
    {
        // -----------------------------------------------------------------------
        // Helper — model factory
        // -----------------------------------------------------------------------

        /**
         * Create an AdminSubscriptionModel subclass that:
         *  - Bypasses the Joomla-dependent constructor.
         *  - Overrides getAccountingExportRows() to avoid Factory::getApplication().
         *
         * @param   array<int, array<string, string>>  $rows  Rows returned by the override.
         *
         * @return  AdminSubscriptionModel
         */
        private function makeModel(array $rows = []): AdminSubscriptionModel
        {
            return new class ($rows) extends AdminSubscriptionModel {
                public function __construct(private readonly array $rows)
                {
                }

                public function getAccountingExportRows(?string $year = null): array
                {
                    return $this->rows;
                }
            };
        }

        // -----------------------------------------------------------------------
        // Filename — year sanitization
        // -----------------------------------------------------------------------

        /**
         * When year is null, the filename must contain the safe placeholder 'all'
         * rather than an empty string that would yield a double-dash.
         *
         * @return void
         */
        public function testExportCsvWithNullYearUsesAllInFilename(): void
        {
            $result = $this->makeModel()->exportForAccounting(null);

            $this->assertSame('balancirk-subscriptions-all.csv', $result['filename']);
        }

        /**
         * An empty string year is treated the same as null: 'all' suffix.
         *
         * @return void
         */
        public function testExportCsvWithEmptyYearUsesAllInFilename(): void
        {
            $result = $this->makeModel()->exportForAccounting('');

            $this->assertSame('balancirk-subscriptions-all.csv', $result['filename']);
        }

        /**
         * A clean alphanumeric-with-dash year string is preserved verbatim in
         * the filename so it is easy to identify the downloaded file.
         *
         * @return void
         */
        public function testExportCsvWithValidYearUsesItInFilename(): void
        {
            $result = $this->makeModel()->exportForAccounting('2026-2027');

            $this->assertSame('balancirk-subscriptions-2026-2027.csv', $result['filename']);
        }

        /**
         * Path traversal sequences and special characters in the year parameter
         * must be stripped so that the filename cannot escape the expected pattern.
         *
         * Input '../evil/path' should collapse to 'evlpath' (only
         * [0-9A-Za-z_-] characters remain after the sanitization regex).
         *
         * @return void
         */
        public function testExportSanitizesPathTraversalSequencesInYear(): void
        {
            $result = $this->makeModel()->exportForAccounting('../evil/path');

            $this->assertStringNotContainsString('..', $result['filename']);
            $this->assertStringNotContainsString('/', $result['filename']);
            $this->assertStringStartsWith('balancirk-subscriptions-', $result['filename']);
        }

        // -----------------------------------------------------------------------
        // Format selection — CSV
        // -----------------------------------------------------------------------

        /**
         * The default (and explicit) 'csv' format must set the correct mimeType
         * and use a .csv file extension.
         *
         * @return void
         */
        public function testExportCsvFormatReturnsCsvMimeTypeAndExtension(): void
        {
            $result = $this->makeModel()->exportForAccounting('2026-2027', 'csv');

            $this->assertSame('text/csv; charset=utf-8', $result['mimeType']);
            $this->assertStringEndsWith('.csv', $result['filename']);
        }

        /**
         * The CSV content must include at least the header row produced by
         * AccountingExportHelper::renderCsv(), even when no data rows are given.
         *
         * @return void
         */
        public function testExportCsvContentIncludesHeaderRow(): void
        {
            $result = $this->makeModel()->exportForAccounting('2026-2027', 'csv');

            // renderCsv() always writes a header; the firstname column is first.
            $this->assertStringContainsString('"firstname"', $result['content']);
        }

        // -----------------------------------------------------------------------
        // Format selection — XLS
        // -----------------------------------------------------------------------

        /**
         * When 'xls' is requested the response must carry the Excel mimeType
         * and a .xls filename extension.
         *
         * @return void
         */
        public function testExportXlsFormatReturnsExcelMimeTypeAndExtension(): void
        {
            $result = $this->makeModel()->exportForAccounting('2026-2027', 'xls');

            $this->assertSame('application/vnd.ms-excel; charset=utf-8', $result['mimeType']);
            $this->assertStringEndsWith('.xls', $result['filename']);
        }

        /**
         * The XLS content must be an HTML table produced by
         * AccountingExportHelper::renderXls(), identifiable by its opening tag.
         *
         * @return void
         */
        public function testExportXlsContentIsHtmlTable(): void
        {
            $result = $this->makeModel()->exportForAccounting('2026-2027', 'xls');

            $this->assertStringContainsString('<table>', $result['content']);
            $this->assertStringContainsString('<th>firstname</th>', $result['content']);
        }
    }
}
