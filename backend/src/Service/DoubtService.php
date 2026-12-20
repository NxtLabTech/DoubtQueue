<?php

declare(strict_types=1);

namespace DoubtQueue\Service;

use DoubtQueue\Exception\NotFoundException;
use DoubtQueue\Exception\SessionClosedException;
use DoubtQueue\Exception\ValidationException;
use DoubtQueue\Model\DoubtStatus;
use DoubtQueue\Model\SessionStatus;
use DoubtQueue\Repository\DoubtRepository;
use DoubtQueue\Repository\SessionRepository;

class DoubtService
{
    public function __construct(private DoubtRepository $doubts, private SessionRepository $sessions)
    {
    }

    public function join(int $sessionId, array $data): array
    {
        $email = TextValidator::required($data, 'student_email', 255);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('student_email must be a valid email address');
        }

        $doubt = $this->sessions->transaction(function () use ($sessionId, $data, $email): array {
            $session = $this->sessions->lock($sessionId);
            if ($session === null) {
                throw new NotFoundException("Session with id $sessionId not found");
            }
            if ($session['status'] !== SessionStatus::Open->value) {
                throw new SessionClosedException("Session with id $sessionId is closed");
            }

            return $this->doubts->save(
                $sessionId,
                TextValidator::required($data, 'student_name', 255),
                $email,
                TextValidator::required($data, 'topic', 255),
                TextValidator::required($data, 'question', 2000),
                gmdate('Y-m-d H:i:s')
            );
        });

        return $this->withPosition($doubt);
    }

    public function get(int $id): array
    {
        $doubt = $this->withPosition($this->findDoubt($id));
        unset($doubt['student_email']);

        return $doubt;
    }

    public function queue(int $sessionId): array
    {
        $this->findSession($sessionId);

        return $this->doubts->findWaitingWithPositions($sessionId);
    }

    public function current(int $sessionId): ?array
    {
        $this->findSession($sessionId);
        $doubt = $this->doubts->findInProgress($sessionId);

        return $doubt === null ? null : $this->withPosition($doubt);
    }

    public function next(int $sessionId): array
    {
        return $this->sessions->transaction(function () use ($sessionId): array {
            $session = $this->sessions->lock($sessionId);
            if ($session === null) {
                throw new NotFoundException("Session with id $sessionId not found");
            }
            if ($session['status'] !== SessionStatus::Open->value) {
                throw new SessionClosedException("Session with id $sessionId is closed");
            }
            if ($this->doubts->findInProgress($sessionId) !== null) {
                throw new ValidationException(
                    "Session with id $sessionId already has a doubt in progress"
                );
            }

            $doubt = $this->doubts->findOldestWaiting($sessionId);
            if ($doubt === null) {
                throw new NotFoundException("Session with id $sessionId has no waiting doubts");
            }
            if (!$this->doubts->markStarted($doubt['id'], gmdate('Y-m-d H:i:s'))) {
                throw new ValidationException('The waiting queue changed. Please try again');
            }

            return $this->withPosition($this->findDoubt($doubt['id']));
        });
    }

    public function markSolved(int $id): array
    {
        return $this->finish($id, DoubtStatus::Solved);
    }

    public function markSkipped(int $id): array
    {
        return $this->finish($id, DoubtStatus::Skipped);
    }

    public function stats(int $sessionId): array
    {
        $this->findSession($sessionId);
        $counts = $this->doubts->countByStatus($sessionId);
        $stats = [];

        foreach (DoubtStatus::cases() as $status) {
            $stats[$status->value] = $counts[$status->value] ?? 0;
        }

        return $stats;
    }

    private function finish(int $id, DoubtStatus $status): array
    {
        $doubt = $this->findDoubt($id);

        return $this->sessions->transaction(function () use ($id, $status, $doubt): array {
            $sessionId = $doubt['session_id'];
            if ($this->sessions->lock($sessionId) === null) {
                throw new NotFoundException("Session with id $sessionId not found");
            }
            $current = $this->findDoubt($id);
            if ($current['status'] !== DoubtStatus::InProgress->value) {
                throw new ValidationException('Only a doubt that is in progress can be finished');
            }
            if (!$this->doubts->markFinished($id, $status->value, gmdate('Y-m-d H:i:s'))) {
                throw new ValidationException('This doubt has already been finished');
            }

            return $this->findDoubt($id);
        });
    }

    private function findSession(int $id): array
    {
        $session = $this->sessions->find($id);

        if ($session === null) {
            throw new NotFoundException("Session with id $id not found");
        }

        return $session;
    }

    private function findDoubt(int $id): array
    {
        $doubt = $this->doubts->find($id);

        if ($doubt === null) {
            throw new NotFoundException("Doubt with id $id not found");
        }

        return $doubt;
    }

    private function withPosition(array $doubt): array
    {
        $isWaiting = $doubt['status'] === DoubtStatus::Waiting->value;
        $doubt['position'] = $isWaiting ? $this->doubts->position($doubt) : null;

        return $doubt;
    }

}
