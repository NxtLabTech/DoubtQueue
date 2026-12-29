<?php

declare(strict_types=1);

namespace DoubtQueue\Tests\Service;

use DoubtQueue\Database;
use DoubtQueue\DatabaseSetup;
use DoubtQueue\Exception\NotFoundException;
use DoubtQueue\Exception\SessionClosedException;
use DoubtQueue\Exception\ValidationException;
use DoubtQueue\Repository\DoubtRepository;
use DoubtQueue\Repository\SessionRepository;
use DoubtQueue\Service\DoubtService;
use DoubtQueue\Service\SessionService;
use PHPUnit\Framework\TestCase;

class DoubtServiceTest extends TestCase
{
    private DoubtService $doubts;
    private SessionService $sessions;

    protected function setUp(): void
    {
        $pdo = Database::memory();
        (new DatabaseSetup($pdo))->createTables();

        $sessionRepository = new SessionRepository($pdo);
        $this->sessions = new SessionService($sessionRepository);
        $this->doubts = new DoubtService(new DoubtRepository($pdo), $sessionRepository);
    }

    public function testJoiningOpenSessionWorks(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);

        $doubt = $this->doubts->join($session['id'], $this->validData());

        $this->assertSame('WAITING', $doubt['status']);
        $this->assertSame(1, $doubt['position']);
        $this->assertSame('Asha', $doubt['student_name']);
    }

    public function testJoiningClosedSessionThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->sessions->close($session['id']);

        $this->expectException(SessionClosedException::class);

        $this->doubts->join($session['id'], $this->validData());
    }

    public function testMissingQuestionThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $data = $this->validData();
        unset($data['question']);

        $this->expectException(ValidationException::class);

        $this->doubts->join($session['id'], $data);
    }

    public function testInvalidEmailThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);

        $this->expectException(ValidationException::class);

        $this->doubts->join($session['id'], ['student_email' => 'not-an-email'] + $this->validData());
    }

    public function testNextTakesOldestWaitingDoubt(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $first = $this->doubts->join($session['id'], $this->validData());
        $second = $this->doubts->join($session['id'], ['student_name' => 'Ben'] + $this->validData());

        $taken = $this->doubts->next($session['id']);

        $this->assertSame($first['id'], $taken['id']);
        $this->assertSame('IN_PROGRESS', $taken['status']);
        $this->assertNotNull($taken['started_at']);
        $this->assertNull($taken['position']);
        $this->assertSame(1, $this->doubts->get($second['id'])['position']);
    }

    public function testQueueReturnsOnlyWaitingDoubtsInOrder(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $solved = $this->doubts->join($session['id'], ['student_name' => 'Solved'] + $this->validData());
        $skipped = $this->doubts->join($session['id'], ['student_name' => 'Skipped'] + $this->validData());
        $inProgress = $this->doubts->join($session['id'], ['student_name' => 'In progress'] + $this->validData());
        $waitingFirst = $this->doubts->join($session['id'], ['student_name' => 'Waiting first'] + $this->validData());
        $waitingSecond = $this->doubts->join($session['id'], ['student_name' => 'Waiting second'] + $this->validData());

        $this->doubts->markSolved($this->doubts->next($session['id'])['id']);
        $this->doubts->markSkipped($this->doubts->next($session['id'])['id']);
        $this->doubts->next($session['id']);

        $queue = $this->doubts->queue($session['id']);

        $this->assertSame([$waitingFirst['id'], $waitingSecond['id']], array_column($queue, 'id'));
        $this->assertSame('WAITING', $queue[0]['status']);
        $this->assertSame('WAITING', $queue[1]['status']);
        $this->assertNotContains($solved['id'], array_column($queue, 'id'));
        $this->assertNotContains($skipped['id'], array_column($queue, 'id'));
        $this->assertNotContains($inProgress['id'], array_column($queue, 'id'));
    }

    public function testQueueForMissingSessionThrows(): void
    {
        $this->expectException(NotFoundException::class);

        $this->doubts->queue(999);
    }

    public function testStatsIncludesZeroCountsForEveryStatus(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);

        $this->assertSame(
            ['WAITING' => 0, 'IN_PROGRESS' => 0, 'SOLVED' => 0, 'SKIPPED' => 0],
            $this->doubts->stats($session['id'])
        );
    }

    public function testStatsForMissingSessionThrows(): void
    {
        $this->expectException(NotFoundException::class);

        $this->doubts->stats(999);
    }

    public function testNextWithEmptyQueueThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);

        $this->expectException(NotFoundException::class);

        $this->doubts->next($session['id']);
    }

    public function testNextForMissingSessionThrows(): void
    {
        $this->expectException(NotFoundException::class);

        $this->doubts->next(999);
    }

    public function testJoiningTrimsWhitespaceFromTextFields(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $data = [
            'student_name' => '  Asha  ',
            'student_email' => '  asha@example.com  ',
            'topic' => '  Arrays  ',
            'question' => '  How do I loop over an array?  ',
        ];

        $doubt = $this->doubts->join($session['id'], $data);

        $this->assertSame('Asha', $doubt['student_name']);
        $this->assertSame('asha@example.com', $doubt['student_email']);
        $this->assertSame('Arrays', $doubt['topic']);
        $this->assertSame('How do I loop over an array?', $doubt['question']);
    }

    public function testQuestionLongerThanLimitThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);

        $this->expectException(ValidationException::class);

        $this->doubts->join($session['id'], ['question' => str_repeat('x', 2001)] + $this->validData());
    }

    public function testStudentNameLongerThanLimitThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);

        $this->expectException(ValidationException::class);

        $this->doubts->join($session['id'], ['student_name' => str_repeat('A', 256)] + $this->validData());
    }

    public function testNonWaitingDoubtHasNoQueuePosition(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $doubt = $this->doubts->join($session['id'], $this->validData());
        $this->doubts->next($session['id']);

        $this->assertNull($this->doubts->get($doubt['id'])['position']);
    }

    public function testSolvedAndSkippedSetFinishedAt(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());
        $this->doubts->join($session['id'], $this->validData());

        $solved = $this->doubts->markSolved($this->doubts->next($session['id'])['id']);
        $skipped = $this->doubts->markSkipped($this->doubts->next($session['id'])['id']);

        $this->assertSame('SOLVED', $solved['status']);
        $this->assertNotNull($solved['finished_at']);
        $this->assertSame('SKIPPED', $skipped['status']);
        $this->assertSame(1, $this->doubts->stats($session['id'])['SOLVED']);
    }

    public function testFinishingDoubtThatIsNotInProgressThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $doubt = $this->doubts->join($session['id'], $this->validData());

        $this->expectException(ValidationException::class);

        $this->doubts->markSolved($doubt['id']);
    }

    public function testMissingDoubtThrows(): void
    {
        $this->expectException(NotFoundException::class);

        $this->doubts->get(999);
    }

    private function validData(): array
    {
        return [
            'student_name' => 'Asha',
            'student_email' => 'asha@example.com',
            'topic' => 'Arrays',
            'question' => 'How do I loop over an array?',
        ];
    }
}
