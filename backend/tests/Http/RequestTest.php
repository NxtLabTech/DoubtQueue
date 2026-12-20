<?php

declare(strict_types=1);

namespace DoubtQueue\Tests\Http;

use DoubtQueue\Exception\ValidationException;
use DoubtQueue\Exception\PayloadTooLargeException;
use DoubtQueue\Http\Request;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    public function testBodyParsesJsonObjects(): void
    {
        $request = new Request('POST', '/api/sessions', [], '{"title":"PHP"}');

        $this->assertSame(['title' => 'PHP'], $request->body());
    }

    public function testBodyRejectsMalformedJsonAndNonObjects(): void
    {
        foreach (['{', '[]', '"text"', 'null'] as $body) {
            try {
                (new Request('POST', '/api/sessions', [], $body))->body();
                $this->fail('Expected invalid JSON body to be rejected');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testBodyAcceptsTheMaximumSizeAndRejectsOneByteOver(): void
    {
        $atLimit = '{"x":"' . str_repeat('a', 65528) . '"}';
        $overLimit = '{"x":"' . str_repeat('a', 65529) . '"}';

        $this->assertSame(65536, strlen($atLimit));
        $this->assertSame(65528, strlen((new Request('POST', '/', [], $atLimit))->body()['x']));

        $this->expectException(PayloadTooLargeException::class);
        (new Request('POST', '/', [], $overLimit))->body();
    }

    public function testHeaderLookupIsCaseInsensitive(): void
    {
        $request = new Request(
            'GET',
            '/',
            [],
            '',
            ['aUtHoRiZaTiOn' => 'Bearer secret']
        );

        $this->assertSame('Bearer secret', $request->header('Authorization'));
    }

    public function testAuthorizationHeaderUsesApacheRedirectFallback(): void
    {
        $originalServer = $_SERVER;
        $originalQuery = $_GET;

        try {
            $_SERVER = [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/api/mentor/verify',
                'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer apache-secret',
            ];
            $_GET = [];

            $request = Request::fromGlobals();

            $this->assertSame(
                'Bearer apache-secret',
                $request->header('Authorization')
            );
        } finally {
            $_SERVER = $originalServer;
            $_GET = $originalQuery;
        }
    }
}
