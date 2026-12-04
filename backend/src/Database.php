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
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        // Hosted databases (TiDB Cloud, Aiven...) refuse unencrypted connections. Setting
        // DB_SSL_CA to a CA bundle file turns on TLS and verifies the server's certificate.
        // Local MySQL leaves it unset and connects as before.
        $ca = $_ENV['DB_SSL_CA'] ?? getenv('DB_SSL_CA') ?: '';
        if ($ca !== '') {
            // A relative path (e.g. certs/isrgrootx1.pem) means "inside backend/", wherever PHP was started.
            if (!preg_match('~^([A-Za-z]:[\\\\/]|[\\\\/])~', $ca)) {
                $ca = dirname(__DIR__) . DIRECTORY_SEPARATOR . $ca;
            }
            // PHP 8.4+ moved the constant to Pdo\Mysql; the old name is deprecated from 8.5.
            $sslCa = defined('Pdo\Mysql::ATTR_SSL_CA') ? constant('Pdo\Mysql::ATTR_SSL_CA') : PDO::MYSQL_ATTR_SSL_CA;
            $options[$sslCa] = $ca;
        }

        $pdo = new PDO(self::dsnFromEnv(), self::envUser(), self::envPass(), $options);

        // Every host has its own default time zone (local MySQL stored Vilnius time, TiDB Cloud stores UTC),
        // so timestamps would silently disagree between environments. Pin the session to UTC; the API
        // sends ISO-8601 times ending in Z, and the browser shows them in the visitor's own zone.
        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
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
