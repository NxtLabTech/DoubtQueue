<?php

declare(strict_types=1);

namespace DoubtQueue\Exception;

use RuntimeException;

final class UnauthorizedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A valid mentor bearer token is required');
    }
}
