<?php

declare(strict_types=1);

namespace DoubtQueue\Http;

use JsonException;
use RuntimeException;
use DoubtQueue\Exception\PayloadTooLargeException;
use DoubtQueue\Exception\ValidationException;

class Request
{
    private const MAX_BODY_BYTES = 65536;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        private readonly string $rawBody = '',
        private readonly array $headers = []
    ) {
    }

    public static function fromGlobals(): self
    {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $stream = fopen('php://input', 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to read request body');
        }
        $rawBody = stream_get_contents($stream, self::MAX_BODY_BYTES + 1);
        fclose($stream);
        if ($rawBody === false) {
            throw new RuntimeException('Unable to read request body');
        }

        $headers = function_exists('getallheaders') ? getallheaders() : [];
        if (!is_array($headers)) {
            $headers = [];
        }
        $authorization = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? null;
        if (is_string($authorization)) {
            $headers['Authorization'] = $authorization;
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path === '/' ? $path : rtrim($path, '/'),
            $_GET,
            $rawBody,
            $headers
        );
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0 && is_string($value)) {
                return $value;
            }
        }

        return null;
    }

    public function body(): array
    {
        if (strlen($this->rawBody) > self::MAX_BODY_BYTES) {
            throw new PayloadTooLargeException(
                'Request body exceeds the 65536-byte limit'
            );
        }
        if (trim($this->rawBody) === '') {
            return [];
        }

        try {
            $data = json_decode($this->rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ValidationException('Request body must be valid JSON');
        }
        if (!is_array($data) || !str_starts_with(ltrim($this->rawBody), '{')) {
            throw new ValidationException('Request body must be a JSON object');
        }

        return $data;
    }
}
