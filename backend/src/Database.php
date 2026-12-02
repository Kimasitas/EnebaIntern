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
        if (self::$pdo === null) {
            self::$pdo = new PDO(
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
        return self::$pdo;
    }

    // Managed Postgres (Neon, Render) hands out one URL:
    // postgres://user:pass@host/dbname?sslmode=require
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
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s',
            $p['host'],
            $p['port'] ?? 5432,
            ltrim($p['path'] ?? '', '/')
        );
        if (!empty($p['query'])) {
            parse_str($p['query'], $q);
            if (!empty($q['sslmode'])) {
                $dsn .= ';sslmode=' . $q['sslmode'];
            }
        }
        return $dsn;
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
