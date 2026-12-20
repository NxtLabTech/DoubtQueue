<?php

declare(strict_types=1);

namespace DoubtQueue;

use PDO;

class Database
{
    public static function connect(): PDO
    {
        if (Config::get('DB_DRIVER', 'sqlite') === 'mysql') {
            return self::connectMysql();
        }

        return self::connectSqlite();
    }

    public static function memory(): PDO
    {
        return self::sqlite('sqlite::memory:');
    }

    private static function connectSqlite(): PDO
    {
        $path = Config::get('DB_PATH', 'data/doubtqueue.sqlite');

        if (!self::isAbsolute($path)) {
            $path = dirname(__DIR__) . '/' . $path;
        }

        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException("Unable to create SQLite directory: $directory");
        }

        return self::sqlite('sqlite:' . $path);
    }

    private static function connectMysql(): PDO
    {
        $username = getenv('DB_USERNAME');
        $password = getenv('DB_PASSWORD');
        if ($username === false || $username === '' || $password === false) {
            throw new \RuntimeException(
                'DB_USERNAME and DB_PASSWORD must be configured when DB_DRIVER=mysql'
            );
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            Config::get('DB_HOST', '127.0.0.1'),
            Config::get('DB_PORT', '3306'),
            Config::get('DB_NAME', 'doubtqueue')
        );

        return self::configure(new PDO(
            $dsn,
            $username,
            $password
        ));
    }

    private static function sqlite(string $dsn): PDO
    {
        $pdo = self::configure(new PDO($dsn));
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        if ($dsn !== 'sqlite::memory:') {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }

        return $pdo;
    }

    private static function configure(PDO $pdo): PDO
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        return $pdo;
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }
}
