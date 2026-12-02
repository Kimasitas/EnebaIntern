<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Jwt;
use App\Database;
use App\Http\Http;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AuthController
{
    /**
     * A real bcrypt hash of a random string nobody knows. When the email doesn't exist we still
     * run password_verify() against this, so a wrong email and a wrong password take the same
     * time and can't be told apart by timing (user enumeration).
     */
    private const DUMMY_HASH = '$2y$10$g9vbw5SgulXwWfbwFbHOf.kA2AkyIYgRFWfVufCkcfCHz30xpkfh2';

    /** POST /api/auth/register  {email, password} */
    public function register(Request $request, Response $response): Response
    {
        [$email, $password] = $this->credentials($request);

        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $errors['email'] = 'Enter a valid email address';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Use at least 8 characters';
        } elseif (strlen($password) > 72) {
            // bcrypt silently ignores everything after 72 bytes, so refuse instead of truncating.
            $errors['password'] = 'Use at most 72 characters';
        }
        if ($errors) {
            return Http::json($response, ['error' => 'Validation failed', 'fields' => $errors], 422);
        }

        $pdo = Database::pdo();
        try {
            $pdo->prepare('INSERT INTO users (email, password_hash) VALUES (:email, :hash)')
                ->execute([':email' => $email, ':hash' => password_hash($password, PASSWORD_DEFAULT)]);
        } catch (PDOException $e) {
            // 1062 = duplicate key. Relying on the UNIQUE index (instead of SELECT-then-INSERT)
            // means two simultaneous sign-ups for the same email can't both succeed.
            if (($e->errorInfo[1] ?? 0) === 1062) {
                return Http::json($response, ['error' => 'Validation failed',
                    'fields' => ['email' => 'An account with this email already exists']], 409);
            }
            throw $e;
        }

        $id = (int) $pdo->lastInsertId();
        return Http::json($response, ['token' => Jwt::issue($id), 'user' => ['id' => $id, 'email' => $email]], 201);
    }

    /** POST /api/auth/login  {email, password} */
    public function login(Request $request, Response $response): Response
    {
        [$email, $password] = $this->credentials($request);

        $stmt = Database::pdo()->prepare('SELECT id, email, password_hash FROM users WHERE email = :email');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        $valid = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH) && $user;

        if (!$valid) {
            // Same message for "no such email" and "wrong password".
            return Http::json($response, ['error' => 'Incorrect email or password'], 401);
        }

        $id = (int) $user['id'];
        return Http::json($response, ['token' => Jwt::issue($id), 'user' => ['id' => $id, 'email' => $user['email']]]);
    }

    /** GET /api/auth/me  (requires JwtMiddleware) - lets the frontend restore a session on page load. */
    public function me(Request $request, Response $response): Response
    {
        $stmt = Database::pdo()->prepare('SELECT id, email FROM users WHERE id = :id');
        $stmt->execute([':id' => $request->getAttribute('userId')]);
        $user = $stmt->fetch();

        if (!$user) {
            // Valid token, but the account no longer exists.
            return Http::json($response, ['error' => 'Sign in required'], 401);
        }

        return Http::json($response, ['user' => ['id' => (int) $user['id'], 'email' => $user['email']]]);
    }

    /** @return array{0: string, 1: string} normalised email and the raw password */
    private function credentials(Request $request): array
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        return [
            strtolower(trim((string) ($body['email'] ?? ''))),
            (string) ($body['password'] ?? ''),
        ];
    }
}
