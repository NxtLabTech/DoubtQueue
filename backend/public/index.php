<?php

declare(strict_types=1);

use DoubtQueue\Controller\DoubtController;
use DoubtQueue\Controller\SessionController;
use DoubtQueue\Config;
use DoubtQueue\Database;
use DoubtQueue\DatabaseSetup;
use DoubtQueue\Exception\NotFoundException;
use DoubtQueue\Exception\MethodNotAllowedException;
use DoubtQueue\Exception\PayloadTooLargeException;
use DoubtQueue\Exception\SessionClosedException;
use DoubtQueue\Exception\UnauthorizedException;
use DoubtQueue\Exception\ValidationException;
use DoubtQueue\Http\Request;
use DoubtQueue\Http\Response;
use DoubtQueue\Repository\DoubtRepository;
use DoubtQueue\Repository\SessionRepository;
use DoubtQueue\Router;
use DoubtQueue\Service\DoubtService;
use DoubtQueue\Service\SessionService;

require __DIR__ . '/../vendor/autoload.php';

try {
    $allowedOrigins = array_filter(array_map(
        'trim',
        explode(',', Config::get(
            'CORS_ORIGINS',
            'http://localhost:5000,http://127.0.0.1:5000'
        ))
    ));
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        header('Vary: Origin');
        if (!in_array($origin, $allowedOrigins, true)) {
            Response::error(403, 'Origin is not allowed')->send();
            return;
        }
        header('Access-Control-Allow-Origin: ' . $origin);
    }
    header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');

    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        return;
    }

    $environment = strtolower(Config::get('APP_ENV', 'development'));
    if (!in_array($environment, ['development', 'production'], true)) {
        throw new RuntimeException('APP_ENV must be development or production');
    }
    $production = $environment === 'production';
    $mentorToken = Config::get('MENTOR_API_TOKEN', '');
    if ($production && $mentorToken === '') {
        throw new RuntimeException('MENTOR_API_TOKEN must be configured in production');
    }

    $pdo = Database::connect();
    (new DatabaseSetup($pdo, !$production))->run();

    $sessionRepository = new SessionRepository($pdo);
    $doubtRepository = new DoubtRepository($pdo);
    $sessionService = new SessionService($sessionRepository, $doubtRepository);
    $doubtService = new DoubtService($doubtRepository, $sessionRepository);
    $sessions = new SessionController($sessionService);
    $doubts = new DoubtController($doubtService);

    $router = new Router(
        $mentorToken === '' ? null : $mentorToken,
        $production || $mentorToken !== ''
    );
    $router->add('POST', '/api/sessions', [$sessions, 'create'], true);
    $router->add('GET', '/api/sessions', [$sessions, 'list']);
    $router->add('GET', '/api/sessions/{id}', [$sessions, 'get']);
    $router->add('PATCH', '/api/sessions/{id}/close', [$sessions, 'close'], true);
    $router->add('POST', '/api/sessions/{id}/doubts', [$doubts, 'join']);
    $router->add('GET', '/api/sessions/{id}/queue', [$doubts, 'queue'], true);
    $router->add('POST', '/api/sessions/{id}/next', [$doubts, 'next'], true);
    $router->add('GET', '/api/sessions/{id}/current', [$doubts, 'current'], true);
    $router->add('GET', '/api/sessions/{id}/stats', [$doubts, 'stats'], true);
    $router->add('GET', '/api/mentor/verify', [$sessions, 'verifyMentorAccess'], true);
    $router->add('GET', '/api/doubts/{id}', [$doubts, 'get']);
    $router->add('PATCH', '/api/doubts/{id}/solved', [$doubts, 'solved'], true);
    $router->add('PATCH', '/api/doubts/{id}/skipped', [$doubts, 'skipped'], true);

    $response = $router->dispatch(Request::fromGlobals());
} catch (NotFoundException $e) {
    $response = Response::error(404, $e->getMessage());
} catch (PayloadTooLargeException $e) {
    $response = Response::error(413, $e->getMessage());
} catch (ValidationException $e) {
    $response = Response::error(400, $e->getMessage());
} catch (SessionClosedException $e) {
    $response = Response::error(409, $e->getMessage());
} catch (UnauthorizedException $e) {
    header('WWW-Authenticate: Bearer');
    $response = Response::error(401, $e->getMessage());
} catch (MethodNotAllowedException $e) {
    header('Allow: ' . implode(', ', $e->allowedMethods()));
    $response = Response::error(405, $e->getMessage());
} catch (Throwable $e) {
    error_log((string) $e);
    $response = Response::error(500, 'Something went wrong');
}

$response->send();
