<?php

declare(strict_types=1);

namespace DoubtQueue\Tests\Http;

use DoubtQueue\Http\Response;
use PHPUnit\Framework\TestCase;

class ResponseTest extends TestCase
{
    public function testInvalidUtf8ReturnsJsonError(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'dq-response-');
        $previousLog = ini_set('error_log', $log);
        try {
            ob_start();
            (new Response(200, ['value' => "\xB1\x31"]))->send();
            $body = ob_get_clean();
        } finally {
            if ($previousLog !== false) {
                ini_set('error_log', $previousLog);
            }
            unlink($log);
        }

        $this->assertSame(
            '{"status":500,"message":"Something went wrong"}',
            $body
        );
    }

    public function testValidResponseReturnsJson(): void
    {
        ob_start();
        (new Response(200, ['ok' => true]))->send();
        $body = ob_get_clean();

        $this->assertSame('{"ok":true}', $body);
    }

    public function testNullResponseReturnsJsonNull(): void
    {
        ob_start();
        (new Response(200, null))->send();
        $body = ob_get_clean();

        $this->assertSame('null', $body);
    }
}
