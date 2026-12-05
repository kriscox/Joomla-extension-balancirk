<?php

/**
 * @package     Balancirk.UnitTest
 * @subpackage  Library
 *
 * @copyright   Copyright (C) 2022 CoCoCo. All rights reserved.
 * @license     GNU General Public License version 3.
 */

namespace CoCoCo\Component\Balancirk\Tests\Unit\Library;

use PHPUnit\Framework\TestCase;
use Joomlaology\Traits\ApiTools;

/**
 * Tests for ApiTools::checkIfJUserExists() — the Joomla user lookup helper.
 *
 * The method issues a SELECT against #__users keyed by e-mail address and
 * returns a stdClass with userExists = true/false plus optional user fields.
 *
 * Risk covered:
 *  - PHP undefined-array-key access when no matching row is returned from DB
 *    (the assoc list is empty so $results[$email] is undefined).
 *  - Correct field mapping when a matching row IS returned.
 *  - The method still uses the legacy getQuery(true) API; the fake DB stubs
 *    only that path so the test acts as a regression guard if the code is
 *    ever migrated to createQuery().
 *
 * @since  1.3.28
 */
class ApiToolsCheckIfJUserExistsTest extends TestCase
{
    // -------------------------------------------------------------------------
    // Tests
    // -------------------------------------------------------------------------

    /**
     * When the DB returns a matching row for the e-mail address, userExists
     * must be true and all user fields must be mapped correctly.
     *
     * @return void
     */
    public function testUserFoundReturnsUserExistsTrueWithFields(): void
    {
        $db = $this->makeFakeDb([
            'alice@example.com' => [
                'usrId'          => '42',
                'usrDisplayName' => 'Alice Dupont',
                'usrName'        => 'alice@example.com',
                'usrEmail'       => 'alice@example.com',
            ],
        ]);

        $result = $this->makeSubject($db)->callCheckIfJUserExists('alice@example.com');

        $this->assertTrue($result->userExists);
        $this->assertSame('42', $result->userId);
        $this->assertSame('Alice Dupont', $result->userDisplayName);
        $this->assertSame('alice@example.com', $result->userName);
        $this->assertSame('alice@example.com', $result->userEmail);
    }

    /**
     * When the DB returns an empty assoc list (no matching user), userExists
     * must be false and the method must not throw or crash on the undefined
     * array key.
     *
     * @return void
     */
    public function testUserNotFoundReturnsUserExistsFalse(): void
    {
        $db = $this->makeFakeDb([]);

        $result = $this->makeSubject($db)->callCheckIfJUserExists('ghost@example.com');

        $this->assertFalse($result->userExists);
    }

    /**
     * userExists is false when usrId is falsy (zero or empty string), even
     * if the row key exists in the assoc list.
     *
     * @return void
     */
    public function testUserWithFalsyIdReturnsUserExistsFalse(): void
    {
        $db = $this->makeFakeDb([
            'nobody@example.com' => [
                'usrId'          => '0',
                'usrDisplayName' => 'Ghost',
                'usrName'        => '',
                'usrEmail'       => 'nobody@example.com',
            ],
        ]);

        $result = $this->makeSubject($db)->callCheckIfJUserExists('nobody@example.com');

        $this->assertFalse($result->userExists);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Build a subject that uses the ApiTools trait and exposes the protected
     * checkIfJUserExists() method via a public wrapper.
     *
     * getDbo() is overridden to return the supplied fake database.
     *
     * @param   object  $db  Fake database.
     *
     * @return  object
     */
    private function makeSubject(object $db): object
    {
        return new class ($db) {
            use ApiTools;

            public function __construct(private readonly object $db)
            {
            }

            protected function getDbo(): object
            {
                return $this->db;
            }

            /**
             * Public wrapper so the test can reach the protected method.
             *
             * @param   string  $email  E-mail address to look up.
             *
             * @return  object
             */
            public function callCheckIfJUserExists(string $email): object
            {
                return $this->checkIfJUserExists($email);
            }
        };
    }

    /**
     * Build a fake database that returns a fixed assoc list from loadAssocList().
     *
     * The query builder stub handles the fluent chain used by checkIfJUserExists():
     * select() → from() → where() → setLimit() → bind().
     *
     * @param   array<string, array<string, string>>  $rows  Keyed by e-mail.
     *
     * @return  object
     */
    private function makeFakeDb(array $rows): object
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

            public function where(mixed $c): static
            {
                return $this;
            }

            public function setLimit(mixed $l): static
            {
                return $this;
            }

            public function bind(mixed $key, mixed &$value): static
            {
                return $this;
            }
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

            public function loadAssocList(string $key = ''): array
            {
                return $this->rows;
            }
        };
    }
}
