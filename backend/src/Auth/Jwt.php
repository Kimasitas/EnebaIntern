<?php

declare(strict_types=1);

namespace App\Auth;

use Firebase\JWT\JWT as FirebaseJwt;
use Firebase\JWT\Key;

/**
 * Stateless login tokens. The token is signed (HS256) with JWT_SECRET, so the server can trust
 * the user id inside it without a session table. It expires after 7 days.
 * Trade-off to know: a stateless token cannot be revoked before it expires.
 */
final class Jwt
{
    private const ALGORITHM = 'HS256';
    private const TTL_SECONDS = 7 * 24 * 3600;

    public static function issue(int $userId): string
    {
        $now = time();
        return FirebaseJwt::encode(
            ['iat' => $now, 'exp' => $now + self::TTL_SECONDS, 'sub' => (string) $userId],
            self::secret(),
            self::ALGORITHM
        );
    }

    /** Returns the user id, or throws if the token is forged, malformed or expired. */
    public static function verify(string $token): int
    {
        $payload = FirebaseJwt::decode($token, new Key(self::secret(), self::ALGORITHM));
        return (int) $payload->sub;
    }

    private static function secret(): string
    {
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?: '';
        if (strlen($secret) < 32) {
            // Fail loudly: a short or missing secret would make every token forgeable.
            throw new \RuntimeException('JWT_SECRET must be set and at least 32 characters long');
        }
        return $secret;
    }
}
