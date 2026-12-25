<?php

declare(strict_types=1);

namespace DoubtQueue\Tests;

use DoubtQueue\Database;
use DoubtQueue\DatabaseSetup;
use DoubtQueue\Model\DoubtStatus;
use DoubtQueue\Model\SessionStatus;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

class DatabaseSchemaTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Database::memory();
        (new DatabaseSetup($this->pdo))->createTables();
    }

    public function testInvalidSessionStatusIsRejected(): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sessions (title, mentor_name, status, created_at) VALUES (?, ?, ?, ?)'
        );

        $this->expectException(PDOException::class);
        $stmt->execute(['PHP Basics', 'Priya', 'PENDING', '2026-01-01 10:00:00']);
    }

    public function testInvalidDoubtStatusIsRejected(): void
    {
        $sessionId = $this->createSession('OPEN');
        $stmt = $this->pdo->prepare(
            'INSERT INTO doubts (session_id, student_name, student_email, topic, question, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        $this->expectException(PDOException::class);
        $stmt->execute([
            $sessionId,
            'Asha',
            'asha@example.com',
            'Arrays',
            'How do loops work?',
            'INVALID',
            '2026-01-01 10:01:00',
        ]);
    }

    public function testAllModelStatusesAreAccepted(): void
    {
        $sessionId = $this->createSession(SessionStatus::Open->value);
        $this->createSession(SessionStatus::Closed->value);

        $stmt = $this->pdo->prepare(
            'INSERT INTO doubts (session_id, student_name, student_email, topic, question, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        foreach (DoubtStatus::cases() as $status) {
            $stmt->execute([
                $sessionId,
                'Asha',
                'asha@example.com',
                'Arrays',
                'Question for ' . $status->value,
                $status->value,
                '2026-01-01 10:01:00',
            ]);
        }

        $this->assertSame(count(SessionStatus::cases()), (int) $this->pdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn());
        $this->assertSame(count(DoubtStatus::cases()), (int) $this->pdo->query('SELECT COUNT(*) FROM doubts')->fetchColumn());
    }

    public function testFreshSetupWithSampleDataSucceeds(): void
    {
        $freshPdo = Database::memory();
        (new DatabaseSetup($freshPdo))->run();

        $this->assertSame(2, (int) $freshPdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn());
        $this->assertSame(9, (int) $freshPdo->query('SELECT COUNT(*) FROM doubts')->fetchColumn());
    }

    private function createSession(string $status): int
    {
        $this->pdo->prepare(
            'INSERT INTO sessions (title, mentor_name, status, created_at) VALUES (?, ?, ?, ?)'
        )->execute(['PHP Basics', 'Priya', $status, '2026-01-01 10:00:00']);

        return (int) $this->pdo->lastInsertId();
    }
}
