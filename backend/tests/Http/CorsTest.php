<?php

declare(strict_types=1);

namespace DoubtQueue\Tests\Http;

use PHPUnit\Framework\TestCase;

/**
 * Runs the real public/index.php with PHP's built-in web server, because
 * the file runs from top to bottom and cannot be called from a test.
 */
class CorsTest extends TestCase
{
    private const HOST = '127.0.0.1';

    /** @var resource|null */
    private static $server = null;
    private static int $port;
    private static string $dbPath;
    private static string $logPath;

    public static function setUpBeforeClass(): void
    {
        self::$dbPath = (string) tempnam(sys_get_temp_dir(), 'dq-db');
        self::$logPath = (string) tempnam(sys_get_temp_dir(), 'dq-log');
        self::$port = self::findFreePort();

        $public = dirname(__DIR__, 2) . '/public';
        $pipes = [];
        $server = proc_open(
            [PHP_BINARY, '-S', self::HOST . ':' . self::$port, '-t', $public, $public . '/index.php'],
            [1 => ['file', self::$logPath, 'a'], 2 => ['file', self::$logPath, 'a']],
            $pipes,
            null,
            array_merge(getenv(), ['DB_DRIVER' => 'sqlite', 'DB_PATH' => self::$dbPath])
        );
        self::$server = $server === false ? null : $server;

        if (!self::waitForServer()) {
            $log = trim((string) file_get_contents(self::$logPath));
            self::tearDownAfterClass();
            self::markTestSkipped('Could not start the PHP built-in server. ' . $log);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }

        foreach ([self::$dbPath, self::$logPath] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testOptionsRequestReturns204WithEmptyBody(): void
    {
        $response = $this->request('OPTIONS', '/api/sessions');

        $this->assertSame(204, $response['status']);
        $this->assertSame('', $response['body']);
        $this->assertCorsHeaders($response['headers']);
    }

    public function testGetRequestHasCorsHeaders(): void
    {
        $response = $this->request('GET', '/api/sessions');

        $this->assertSame(200, $response['status']);
        $this->assertCorsHeaders($response['headers']);
        // The server wrote to the temporary database, not the real one.
        clearstatcache();
        $this->assertGreaterThan(0, filesize(self::$dbPath));
    }

    public function testNotFoundResponseHasCorsHeaders(): void
    {
        $response = $this->request('GET', '/api/unknown');

        $this->assertSame(404, $response['status']);
        $this->assertCorsHeaders($response['headers']);
    }

    public function testValidationErrorHasCorsHeaders(): void
    {
        $response = $this->request('POST', '/api/sessions', '{}');

        $this->assertSame(400, $response['status']);
        $this->assertCorsHeaders($response['headers']);
    }

    private function assertCorsHeaders(array $headers): void
    {
        $this->assertSame('*', $headers['access-control-allow-origin'] ?? null);
        $this->assertSame('GET, POST, PATCH, OPTIONS', $headers['access-control-allow-methods'] ?? null);
        $this->assertSame('Content-Type', $headers['access-control-allow-headers'] ?? null);
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function request(string $method, string $path, string $body = ''): array
    {
        // ignore_errors keeps the headers and body of 4xx responses.
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => 'Content-Type: application/json',
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);
        $stream = fopen('http://' . self::HOST . ':' . self::$port . $path, 'r', false, $context);
        $this->assertNotFalse($stream, "Request failed: $method $path");

        $lines = stream_get_meta_data($stream)['wrapper_data'];
        $responseBody = (string) stream_get_contents($stream);
        fclose($stream);

        $status = (int) explode(' ', array_shift($lines))[1];
        $headers = [];

        foreach ($lines as $line) {
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower($name)] = trim($value);
        }

        return ['status' => $status, 'headers' => $headers, 'body' => $responseBody];
    }

    private static function findFreePort(): int
    {
        // Port 0 asks the operating system for any unused port.
        $socket = stream_socket_server('tcp://' . self::HOST . ':0');
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) strrchr($name, ':'), 1);
    }

    private static function waitForServer(): bool
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            if (self::$server === null || !proc_get_status(self::$server)['running']) {
                return false;
            }

            $connection = @fsockopen(self::HOST, self::$port, $code, $message, 0.1);

            if ($connection !== false) {
                fclose($connection);

                return true;
            }

            usleep(50000);
        }

        return false;
    }
}