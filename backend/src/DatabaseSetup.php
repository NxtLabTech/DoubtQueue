<?php

declare(strict_types=1);

namespace DoubtQueue;

use PDO;

class DatabaseSetup
{
    public function __construct(
        private PDO $pdo,
        private bool $seedSampleData = true
    ) {
    }

    public function run(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $lock = $this->pdo->prepare('SELECT GET_LOCK(?, 10)');
            $lock->execute(['doubtqueue_schema_setup']);
            if ((int) $lock->fetchColumn() !== 1) {
                throw new \RuntimeException('Unable to acquire the database setup lock');
            }
            try {
                $this->setupIfNeeded();
            } finally {
                $this->pdo->query("SELECT RELEASE_LOCK('doubtqueue_schema_setup')");
            }
            return;
        }

        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $this->setupIfNeeded();
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function setupIfNeeded(): void
    {
        if ($this->tablesExist()) {
            return;
        }

        $this->createTables();
        if ($this->seedSampleData) {
            $this->insertSampleData();
        }
    }

    public function tablesExist(): bool
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        try {
            if ($driver === 'mysql') {
                $this->pdo->query("SELECT 1 FROM sessions LIMIT 1");
                return true;
            }

            $stmt = $this->pdo->query(
                "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'sessions'"
            );
            return $stmt->fetchColumn() !== false;
        } catch (\PDOException) {
            return false;
        }
    }

    public function createTables(): void
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $file = $driver === 'mysql' ? 'schema-mysql.sql' : 'schema-sqlite.sql';
        $sql = (string) file_get_contents(dirname(__DIR__) . '/database/' . $file);

        foreach ($this->splitStatements($sql) as $statement) {
            $this->pdo->exec($statement);
        }
    }

    private function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($lineComment) {
                if ($char === "\n") {
                    $lineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') {
                    $blockComment = false;
                    $i++;
                }
                continue;
            }
            if ($quote !== null) {
                $buffer .= $char;
                if ($char === $quote) {
                    if ($next === $quote) {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                } elseif ($char === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                }
                continue;
            }
            if (($char === '-' && $next === '-') || $char === '#') {
                $lineComment = true;
                $buffer .= ' ';
                if ($char === '-') $i++;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $blockComment = true;
                $buffer .= ' ';
                $i++;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') $statements[] = $statement;
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }

        $statement = trim($buffer);
        if ($statement !== '') $statements[] = $statement;
        return $statements;
    }

    private function insertSampleData(): void
    {
        $now = time();
        $openId = $this->insertSession('PHP Basics Doubt Session', 'Priya', 'OPEN', $now - 3600);
        $closedId = $this->insertSession('Flutter Doubt Session', 'Arjun', 'CLOSED', $now - 86400);

        $waiting = [
            ['Asha Rao', 'asha@example.com', 'Arrays', 'How do I loop over an associative array?'],
            ['Ben Thomas', 'ben@example.com', 'Functions', 'What is the difference between return and echo?'],
            ['Chitra Nair', 'chitra@example.com', 'PDO', 'Why should I use prepared statements?'],
            ['Dev Patel', 'dev@example.com', 'Sessions', 'How do I keep a user logged in?'],
            ['Esha Iyer', 'esha@example.com', 'Composer', 'What does the autoload section do?'],
        ];

        foreach ($waiting as $i => [$name, $email, $topic, $question]) {
            $this->insertDoubt($openId, $name, $email, $topic, $question, 'WAITING', $now - 1800 + $i * 60);
        }

        $finished = [
            ['Farah Khan', 'farah@example.com', 'Widgets', 'When do I use StatefulWidget?', 'SOLVED'],
            ['Gita Menon', 'gita@example.com', 'Layouts', 'How does Expanded work in a Row?', 'SOLVED'],
            ['Hari Om', 'hari@example.com', 'Async', 'What does await do?', 'SOLVED'],
            ['Isha Roy', 'isha@example.com', 'Packages', 'How do I add a package?', 'SKIPPED'],
        ];

        foreach ($finished as $i => [$name, $email, $topic, $question, $status]) {
            $created = $now - 86400 + $i * 300;
            $this->insertDoubt(
                $closedId,
                $name,
                $email,
                $topic,
                $question,
                $status,
                $created,
                $created + 60,
                $created + 240
            );
        }

        $this->pdo->prepare('UPDATE sessions SET closed_at = ? WHERE id = ?')
            ->execute([gmdate('Y-m-d H:i:s', $now - 82800), $closedId]);
    }

    private function insertSession(string $title, string $mentor, string $status, int $createdAt): int
    {
        $this->pdo->prepare(
            'INSERT INTO sessions (title, mentor_name, status, created_at) VALUES (?, ?, ?, ?)'
        )->execute([$title, $mentor, $status, gmdate('Y-m-d H:i:s', $createdAt)]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertDoubt(
        int $sessionId,
        string $name,
        string $email,
        string $topic,
        string $question,
        string $status,
        int $createdAt,
        ?int $startedAt = null,
        ?int $finishedAt = null
    ): void {
        $this->pdo->prepare(
            'INSERT INTO doubts
                (session_id, student_name, student_email, topic, question, status, created_at, started_at, finished_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $sessionId,
            $name,
            $email,
            $topic,
            $question,
            $status,
            gmdate('Y-m-d H:i:s', $createdAt),
            $startedAt === null ? null : gmdate('Y-m-d H:i:s', $startedAt),
            $finishedAt === null ? null : gmdate('Y-m-d H:i:s', $finishedAt),
        ]);
    }
}
