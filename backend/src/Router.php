<?php

declare(strict_types=1);

namespace DoubtQueue;

use DoubtQueue\Exception\NotFoundException;
use DoubtQueue\Exception\MethodNotAllowedException;
use DoubtQueue\Exception\UnauthorizedException;
use DoubtQueue\Http\Request;
use DoubtQueue\Http\Response;
use LogicException;

class Router
{
    private array $routes = [];

    public function __construct(
        private readonly ?string $mentorToken = null,
        private readonly bool $requireMentorToken = false
    ) {
        if ($requireMentorToken && ($mentorToken === null || $mentorToken === '')) {
            throw new LogicException('MENTOR_API_TOKEN must be configured outside development');
        }
    }

    public function add(
        string $method,
        string $pattern,
        callable $handler,
        bool $mentorOnly = false
    ): void
    {
        $regex = preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern);
        $this->routes[] = [$method, '#^' . $regex . '$#', $handler, $mentorOnly];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as [$method, $regex, $handler, $mentorOnly]) {
            if ($method === $request->method && preg_match($regex, $request->path, $matches)) {
                $params = [];
                foreach ($matches as $key => $value) {
                    if (!is_string($key)) {
                        continue;
                    }
                    $normalized = ltrim($value, '0') ?: '0';
                    $id = filter_var($normalized, FILTER_VALIDATE_INT);
                    if ($id === false) {
                        throw new NotFoundException('Route not found');
                    }
                    $params[$key] = $id;
                }

                if ($mentorOnly && $this->requireMentorToken) {
                    $provided = $request->header('Authorization') ?? '';
                    $expected = 'Bearer ' . $this->mentorToken;
                    if (!hash_equals($expected, $provided)) {
                        throw new UnauthorizedException();
                    }
                }

                return $handler($request, $params);
            }
        }

        $allowed = [];
        foreach ($this->routes as [$method, $regex]) {
            if (preg_match($regex, $request->path)) {
                $allowed[] = $method;
            }
        }
        if ($allowed !== []) {
            throw new MethodNotAllowedException(array_values(array_unique($allowed)));
        }

        throw new NotFoundException('Route not found');
    }
}
