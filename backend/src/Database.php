<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    /** One shared PDO connection per request. */
    public static function pdo(): PDO
    {
        return self::$pdo ??= self::newConnection();
    }

    /** A brand-new, separate connection (used by tests that need two buyers at once). */
    public static function newConnection(): PDO
    {
        return new PDO(
            self::dsnFromEnv(),
            self::envUser(),
            self::envPass(),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }

    // Managed MySQL providers hand out one URL:
    // mysql://user:pass@host:3306/dbname
    private static function parts(): array
    {
        $url = $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL');
        if (!$url) {
            throw new \RuntimeException('DATABASE_URL is not set');
        }
        return parse_url($url);
    }

    private static function dsnFromEnv(): string
    {
        $p = self::parts();
        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $p['host'],
            $p['port'] ?? 3306,
            ltrim($p['path'] ?? '', '/')
        );
    }

    private static function envUser(): string
    {
        return urldecode(self::parts()['user'] ?? '');
    }

    private static function envPass(): string
    {
        return urldecode(self::parts()['pass'] ?? '');
    }
}
