<?php

declare(strict_types=1);

namespace DoubtQueue\Tests;

use DoubtQueue\Database;
use DoubtQueue\DatabaseSetup;
use PHPUnit\Framework\TestCase;

class DatabaseSetupTest extends TestCase
{
    public function testRunIsIdempotent(): void
    {
        $pdo = Database::memory();
        $setup = new DatabaseSetup($pdo);

        $setup->run();
        $setup->run();

        $count = (int) $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn();
        $this->assertSame(2, $count);
    }

    public function testTablesExistIsFalseBeforeSetup(): void
    {
        $pdo = Database::memory();

        $this->assertFalse((new DatabaseSetup($pdo))->tablesExist());
    }

    public function testExistingEmptyDatabaseIsNotSeeded(): void
    {
        $pdo = Database::memory();
        $setup = new DatabaseSetup($pdo);
        $setup->createTables();

        $setup->run();

        $count = (int) $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn();
        $this->assertSame(0, $count);
    }

    public function testFreshDatabaseCanSkipSampleData(): void
    {
        $pdo = Database::memory();

        (new DatabaseSetup($pdo, false))->run();

        $count = (int) $pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn();
        $this->assertSame(0, $count);
    }
}
