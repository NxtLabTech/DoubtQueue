<?php

declare(strict_types=1);

namespace DoubtQueue\Service;

use DoubtQueue\Exception\ValidationException;

final class TextValidator
{
    public static function required(array $data, string $field, int $maxLength): string
    {
        $value = $data[$field] ?? null;
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            throw new ValidationException("$field is required");
        }
        if (mb_strlen($value) > $maxLength) {
            throw new ValidationException("$field must be $maxLength characters or fewer");
        }

        return $value;
    }
}
