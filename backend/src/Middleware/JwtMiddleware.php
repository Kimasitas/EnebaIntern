<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Auth\Jwt;
use App\Http\Http;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

/**
 * Guards a route: requires "Authorization: Bearer <token>". On success the user id is put on the
 * request as the `userId` attribute, so controllers never trust an id sent by the client.
 */
final class JwtMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!preg_match('/^Bearer\s+(\S+)$/i', $request->getHeaderLine('Authorization'), $m)) {
            return $this->unauthorized();
        }

        try {
            $userId = Jwt::verify($m[1]);
        } catch (\Throwable) {
            // Bad signature, expired, malformed: the client doesn't need to know which.
            return $this->unauthorized();
        }

        return $handler->handle($request->withAttribute('userId', $userId));
    }

    private function unauthorized(): ResponseInterface
    {
        return Http::json(new Response(), ['error' => 'Sign in required'], 401);
    }
}
