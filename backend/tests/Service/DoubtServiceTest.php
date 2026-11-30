<?php

declare(strict_types=1);

namespace DoubtQueue\Tests\Service;

use DoubtQueue\Database;
use DoubtQueue\DatabaseSetup;
use DoubtQueue\Exception\DuplicateActiveDoubtException;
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
        $second = $this->doubts->join(
            $session['id'],
            ['student_name' => 'Ben', 'student_email' => 'ben@example.com'] + $this->validData()
        );

        $taken = $this->doubts->next($session['id']);

        $this->assertSame($first['id'], $taken['id']);
        $this->assertSame('IN_PROGRESS', $taken['status']);
        $this->assertNotNull($taken['started_at']);
        $this->assertNull($taken['position']);
        $this->assertSame(1, $this->doubts->get($second['id'])['position']);
    }

    public function testSolvedAndSkippedSetFinishedAt(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());
        $this->doubts->join($session['id'], ['student_email' => 'ben@example.com'] + $this->validData());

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

    public function testSecondActiveDoubtFromSameEmailInSameSessionThrows(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());

        $this->expectException(DuplicateActiveDoubtException::class);
        $this->expectExceptionMessage('You are already in the queue for this session');

        $this->doubts->join($session['id'], $this->validData());
    }

    public function testRejectedDuplicateDoesNotSaveAnotherDoubt(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());

        try {
            $this->doubts->join($session['id'], $this->validData());
            $this->fail('Expected DuplicateActiveDoubtException was not thrown');
        } catch (DuplicateActiveDoubtException) {
        }

        $this->assertCount(1, $this->doubts->queue($session['id']));
        $this->assertSame(1, $this->doubts->stats($session['id'])['WAITING']);
    }

    public function testDuplicateCheckIsCaseInsensitive(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], ['student_email' => 'Asha@Example.com'] + $this->validData());

        $this->expectException(DuplicateActiveDoubtException::class);

        $this->doubts->join($session['id'], ['student_email' => 'asha@example.com'] + $this->validData());
    }

    public function testInProgressDoubtStillBlocksAnotherJoin(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());
        $this->doubts->next($session['id']);

        $this->expectException(DuplicateActiveDoubtException::class);

        $this->doubts->join($session['id'], $this->validData());
    }

    public function testSameEmailCanJoinDifferentSession(): void
    {
        $first = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $second = $this->sessions->create(['title' => 'JavaScript', 'mentor_name' => 'Priya']);
        $this->doubts->join($first['id'], $this->validData());

        $doubt = $this->doubts->join($second['id'], $this->validData());

        $this->assertSame('WAITING', $doubt['status']);
        $this->assertSame($second['id'], $doubt['session_id']);
    }

    public function testSameEmailCanJoinAgainAfterDoubtIsSolved(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());
        $this->doubts->markSolved($this->doubts->next($session['id'])['id']);

        $doubt = $this->doubts->join($session['id'], $this->validData());

        $this->assertSame('WAITING', $doubt['status']);
    }

    public function testSameEmailCanJoinAgainAfterDoubtIsSkipped(): void
    {
        $session = $this->sessions->create(['title' => 'PHP', 'mentor_name' => 'Priya']);
        $this->doubts->join($session['id'], $this->validData());
        $this->doubts->markSkipped($this->doubts->next($session['id'])['id']);

        $doubt = $this->doubts->join($session['id'], $this->validData());

        $this->assertSame('WAITING', $doubt['status']);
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
