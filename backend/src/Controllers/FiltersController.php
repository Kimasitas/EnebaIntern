<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Http\Http;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class FiltersController
{
    /**
     * GET /api/filters - what the store's filter panel can offer, computed from the products that
     * can actually be bought right now, so a filter never leads to an empty page by construction.
     */
    public function index(Request $request, Response $response): Response
    {
        $pdo  = Database::pdo();
        $join = 'FROM products p JOIN (' . ProductController::PRICE_SUBQUERY . ') m ON m.product_id = p.id';

        $facet = static fn (string $col) => array_map(
            static fn (array $r) => ['name' => $r['name'], 'count' => (int) $r['n']],
            $pdo->query("SELECT p.$col AS name, COUNT(*) AS n $join GROUP BY p.$col ORDER BY n DESC, name ASC")->fetchAll()
        );   // $col is one of two literals below, never request input

        $range = $pdo->query("SELECT MIN(m.min_price) AS lo, MAX(m.min_price) AS hi $join")->fetch();

        return Http::json($response, [
            'platforms'     => $facet('platform'),
            'regions'       => $facet('region'),
            'minPriceCents' => (int) ($range['lo'] ?? 0),
            'maxPriceCents' => (int) ($range['hi'] ?? 0),
        ]);
    }
}
