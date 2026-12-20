<?php

declare(strict_types=1);

namespace DoubtQueue\Http;

use JsonException;

class Response
{
    public function __construct(public readonly int $status, public readonly ?array $body)
    {
    }

    public static function error(int $status, string $message): self
    {
        return new self($status, ['status' => $status, 'message' => $message]);
    }

    public function send(): void
    {
        try {
            $json = json_encode(
                $this->body,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
            http_response_code($this->status);
            $this->sendHeaders();
            echo $json;
        } catch (JsonException $e) {
            error_log((string) $e);
            http_response_code(500);
            $this->sendHeaders();
            echo '{"status":500,"message":"Something went wrong"}';
        }
    }

    private function sendHeaders(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
}
