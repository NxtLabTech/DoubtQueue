<?php

declare(strict_types=1);

namespace DoubtQueue\Exception;

use RuntimeException;

final class MethodNotAllowedException extends RuntimeException
{
    /** @param list<string> $allowedMethods */
    public function __construct(
        private readonly array $allowedMethods,
        string $message = 'Method not allowed'
    ) {
        parent::__construct($message);
    }

    /** @return list<string> */
    public function allowedMethods(): array
    {
        return $this->allowedMethods;
    }
}
