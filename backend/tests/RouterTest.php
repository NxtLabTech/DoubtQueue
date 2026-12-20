<?php

declare(strict_types=1);

namespace DoubtQueue\Tests;

use DoubtQueue\Exception\MethodNotAllowedException;
use DoubtQueue\Exception\NotFoundException;
use DoubtQueue\Exception\UnauthorizedException;
use DoubtQueue\Http\Request;
use DoubtQueue\Http\Response;
use DoubtQueue\Router;
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    public function testWrongMethodThrowsMethodNotAllowed(): void
    {
        $router = new Router();
        $router->add('GET', '/api/sessions', fn() => new Response(200, []));

        try {
            $router->dispatch(new Request('POST', '/api/sessions'));
            $this->fail('Expected MethodNotAllowedException');
        } catch (MethodNotAllowedException $e) {
            $this->assertSame(['GET'], $e->allowedMethods());
        }
    }

    public function testMissingPathThrowsNotFound(): void
    {
        $router = new Router();

        $this->expectException(NotFoundException::class);
        $router->dispatch(new Request('GET', '/missing'));
    }

    public function testMentorRouteRejectsMissingToken(): void
    {
        $router = new Router('secret', true);
        $router->add('POST', '/api/sessions', fn() => new Response(200, []), true);

        $this->expectException(UnauthorizedException::class);
        $router->dispatch(new Request('POST', '/api/sessions'));
    }

    public function testMentorRouteAcceptsConfiguredBearerToken(): void
    {
        $router = new Router('secret', true);
        $router->add('POST', '/api/sessions', fn() => new Response(200, []), true);

        $response = $router->dispatch(new Request(
            'POST',
            '/api/sessions',
            [],
            '',
            ['Authorization' => 'Bearer secret']
        ));

        $this->assertSame(200, $response->status);
    }

    public function testOverflowingRouteIdIsNotFound(): void
    {
        $router = new Router();
        $router->add('GET', '/api/sessions/{id}', fn() => new Response(200, []));

        $this->expectException(NotFoundException::class);
        $router->dispatch(new Request('GET', '/api/sessions/999999999999999999999999999999'));
    }
}
