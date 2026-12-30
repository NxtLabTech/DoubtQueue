<?php

declare(strict_types=1);

namespace DoubtQueue\Tests\Service;

use DoubtQueue\Database;
use DoubtQueue\DatabaseSetup;
use DoubtQueue\Exception\ValidationException;
use DoubtQueue\Repository\DoubtRepository;
use DoubtQueue\Repository\SessionRepository;
use DoubtQueue\Service\SessionService;
use PHPUnit\Framework\TestCase;

class SessionServiceTest extends TestCase
{
    private SessionService $sessions;
    private DoubtRepository $doubts;
    private \PDO $pdo;

    protected function setUp(): void
    {
        $pdo = Database::memory();
        $this->pdo = $pdo;
        (new DatabaseSetup($pdo))->createTables();

        $this->sessions = new SessionService(new SessionRepository($pdo));
        $this->doubts = new DoubtRepository($pdo);
    }

    private function createSession(string $title = 'PHP Basics'): array
    {
        return $this->sessions->create([
            'title' => $title,
            'mentor_name' => 'Priya',
        ]);
    }

    private function createDoubt(
        int $sessionId,
        string $studentName = 'Rahul'
    ): array {
        return $this->doubts->save(
            $sessionId,
            $studentName,
            strtolower($studentName) . '@example.com',
            'PHP',
            'How do transactions work?',
            gmdate('Y-m-d H:i:s')
        );
    }

    public function testCreatingSessionWorks(): void
    {
        $session = $this->sessions->create(['title' => 'PHP Basics', 'mentor_name' => 'Priya']);

        $this->assertSame('PHP Basics', $session['title']);
        $this->assertSame('Priya', $session['mentor_name']);
        $this->assertSame('OPEN', $session['status']);
        $this->assertSame(0, $session['waiting_count']);
        $this->assertNull($session['closed_at']);
    }

    public function testCreatingSessionWithoutTitleThrows(): void
    {
        $this->expectException(ValidationException::class);

        $this->sessions->create(['mentor_name' => 'Priya']);
    }

    public function testClosingSessionSetsClosedAt(): void
    {
        $session = $this->sessions->create(['title' => 'PHP Basics', 'mentor_name' => 'Priya']);

        $closed = $this->sessions->close($session['id']);

        $this->assertSame('CLOSED', $closed['status']);
        $this->assertNotNull($closed['closed_at']);
    }

    public function testListFiltersByStatus(): void
    {
        $open = $this->sessions->create(['title' => 'Open one', 'mentor_name' => 'Priya']);
        $closed = $this->sessions->create(['title' => 'Closed one', 'mentor_name' => 'Arjun']);
        $this->sessions->close($closed['id']);

        $ids = array_column($this->sessions->list('OPEN'), 'id');

        $this->assertSame([$open['id']], $ids);
    }

    public function testClosingSessionSkipsWaitingDoubts(): void
    {
        $session = $this->createSession();
        $doubt = $this->createDoubt($session['id']);

        $this->assertSame('WAITING', $doubt['status']);

        $closed = $this->sessions->close($session['id']);
        $updated = $this->doubts->find($doubt['id']);

        $this->assertSame('SKIPPED', $updated['status']);
        $this->assertSame($closed['closed_at'], $updated['finished_at']);
        $this->assertSame(0, $closed['waiting_count']);
    }

    public function testClosingSessionSkipsAllWaitingDoubts(): void
    {
        $session = $this->createSession();

        $first = $this->createDoubt($session['id'], 'Rahul');
        $second = $this->createDoubt($session['id'], 'Arjun');

        $closed = $this->sessions->close($session['id']);

        foreach ([$first, $second] as $doubt) {
            $updated = $this->doubts->find($doubt['id']);

            $this->assertSame('SKIPPED', $updated['status']);
            $this->assertSame($closed['closed_at'], $updated['finished_at']);
        }

        $this->assertSame(0, $closed['waiting_count']);
    }

    public function testClosingSessionPreservesNonWaitingDoubts(): void
    {
        $session = $this->createSession();

        $inProgress = $this->createDoubt($session['id'], 'Rahul');
        $solved = $this->createDoubt($session['id'], 'Arjun');
        $skipped = $this->createDoubt($session['id'], 'Karthik');

        $startedAt = gmdate('Y-m-d H:i:s');
        $finishedAt = gmdate('Y-m-d H:i:s');

        $this->doubts->markStarted($inProgress['id'], $startedAt);
        $this->doubts->markStarted($solved['id'], $startedAt);
        $this->doubts->markFinished($solved['id'], 'SOLVED', $finishedAt);
        $this->doubts->markFinished($skipped['id'], 'SKIPPED', $finishedAt);

        $before = [
            $this->doubts->find($inProgress['id']),
            $this->doubts->find($solved['id']),
            $this->doubts->find($skipped['id']),
        ];

        $this->sessions->close($session['id']);

        foreach ($before as $doubt) {
            $this->assertSame(
                $doubt,
                $this->doubts->find($doubt['id'])
            );
        }
    }

    public function testClosingSessionDoesNotAffectOtherSessions(): void
    {
        $firstSession = $this->createSession('PHP Basics');
        $secondSession = $this->createSession('SQL Fundamentals');

        $firstDoubt = $this->createDoubt($firstSession['id'], 'Rahul');
        $secondDoubt = $this->createDoubt($secondSession['id'], 'Karthik');

        $this->sessions->close($firstSession['id']);

        $updatedFirst = $this->doubts->find($firstDoubt['id']);
        $updatedSecond = $this->doubts->find($secondDoubt['id']);

        $this->assertSame('SKIPPED', $updatedFirst['status']);
        $this->assertSame($secondDoubt, $updatedSecond);

        $otherSession = $this->sessions->get($secondSession['id']);

        $this->assertSame('OPEN', $otherSession['status']);
        $this->assertSame(1, $otherSession['waiting_count']);
    }

    public function testClosingAlreadyClosedSessionChangesNothing(): void
    {
        $session = $this->createSession();
        $doubt = $this->createDoubt($session['id']);

        $firstClosure = $this->sessions->close($session['id']);
        $firstDoubt = $this->doubts->find($doubt['id']);

        $this->assertSame('CLOSED', $firstClosure['status']);
        $this->assertSame('SKIPPED', $firstDoubt['status']);

        $changesBefore = $this->pdo
            ->query('SELECT total_changes()')
            ->fetchColumn();

        $secondClosure = $this->sessions->close($session['id']);
        $secondDoubt = $this->doubts->find($doubt['id']);

        $changesAfter = $this->pdo
            ->query('SELECT total_changes()')
            ->fetchColumn();

        $this->assertSame($firstClosure, $secondClosure);
        $this->assertSame($firstDoubt, $secondDoubt);
        $this->assertSame($changesBefore, $changesAfter);
    }

    public function testClosingSessionRollsBackWhenDoubtUpdateFails(): void
    {
        $session = $this->createSession();
        $doubt = $this->createDoubt($session['id']);

        $before = $this->sessions->get($session['id']);

        $this->pdo->exec(
            "CREATE TRIGGER simulate_doubt_update_failure
             BEFORE UPDATE OF status ON doubts
             WHEN NEW.status = 'SKIPPED'
             BEGIN
                 SELECT RAISE(ABORT, 'Simulated doubt update failure');
             END"
        );

        try {
            $this->sessions->close($session['id']);

            $this->fail('Expected the doubt update to fail.');
        } catch (\PDOException $exception) {
            $this->assertStringContainsString(
                'Simulated doubt update failure',
                $exception->getMessage()
            );
        }

        $this->assertFalse($this->pdo->inTransaction());

        $this->assertSame(
            $before,
            $this->sessions->get($session['id'])
        );

        $this->assertSame(
            $doubt,
            $this->doubts->find($doubt['id'])
        );
    }
}
