<?php

declare(strict_types=1);

namespace DoubtQueue\Service;

use DoubtQueue\Exception\NotFoundException;
use DoubtQueue\Exception\ValidationException;
use DoubtQueue\Model\SessionStatus;
use DoubtQueue\Repository\DoubtRepository;
use DoubtQueue\Repository\SessionRepository;

class SessionService
{
    public function __construct(
        private SessionRepository $sessions,
        private DoubtRepository $doubts
    ) {
    }

    public function create(array $data): array
    {
        $title = TextValidator::required($data, 'title', 255);
        $mentorName = TextValidator::required($data, 'mentor_name', 255);

        return $this->sessions->create($title, $mentorName, SessionStatus::Open->value, gmdate('Y-m-d H:i:s'));
    }

    public function list(?string $status): array
    {
        if ($status !== null && SessionStatus::tryFrom($status) === null) {
            throw new ValidationException('status must be OPEN or CLOSED');
        }

        return $this->sessions->findAll($status);
    }

    public function get(int $id): array
    {
        $session = $this->sessions->find($id);

        if ($session === null) {
            throw new NotFoundException("Session with id $id not found");
        }

        return $session;
    }

    public function close(int $id): array
    {
        $this->sessions->transaction(function () use ($id): void {
            $session = $this->sessions->lock($id);
            if ($session === null) {
                throw new NotFoundException("Session with id $id not found");
            }
            if ($session['status'] !== SessionStatus::Open->value) {
                return;
            }

            $now = gmdate('Y-m-d H:i:s');
            $this->sessions->close($id, $now);
            $this->doubts->markUnfinishedAsSkipped($id, $now);
        });
        return $this->get($id);
    }

}
