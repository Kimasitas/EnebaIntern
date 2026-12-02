<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Http\Http;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * The homepage is assembled from blocks. This class has two kinds of endpoint:
 *
 *   GET /api/home                 the LAYOUT: which blocks exist, their type, title and where each
 *                                 one loads its content from (rows of the home_blocks table)
 *   GET /api/home/{block}         the CONTENT of one block, each with its own query
 *
 * The frontend knows none of this up front: it asks for the layout, then asks each block's
 * endpoint for its content. Reordering, adding or removing a block is a database change.
 * Each content endpoint is independent, so any of them could be moved to its own service later
 * without the frontend changing, because it only follows the `endpoint` URL it was given.
 */
final class HomeController
{
    private const DEFAULT_LIMIT = 10;
    private const MAX_LIMIT = 24;

    /** GET /api/home */
    public function layout(Request $request, Response $response): Response
    {
        $rows = Database::pdo()->query(
            'SELECT id, type, title, endpoint FROM home_blocks WHERE active = 1 ORDER BY position, id'
        )->fetchAll();

        return $this->cached(Http::json($response, ['blocks' => array_map(static fn (array $r) => [
            'id'       => (int) $r['id'],
            'type'     => $r['type'],
            'title'    => $r['title'],
            'endpoint' => $r['endpoint'],
        ], $rows)]));
    }

    /** GET /api/home/banners - hand-authored promo banners. */
    public function banners(Request $request, Response $response): Response
    {
        $rows = Database::pdo()->query(
            'SELECT id, title, subtitle, image_url, link_url FROM banners WHERE active = 1 ORDER BY position, id'
        )->fetchAll();

        return $this->cached(Http::json($response, ['items' => array_map(static fn (array $r) => [
            'id'       => (int) $r['id'],
            'title'    => $r['title'],
            'subtitle' => $r['subtitle'],
            'imageUrl' => $r['image_url'],
            'linkUrl'  => $r['link_url'],
        ], $rows)]));
    }

    /** GET /api/home/best-sellers - most sold products (sales_count is bumped by every checkout). */
    public function bestSellers(Request $request, Response $response): Response
    {
        return $this->productBlock($request, $response, 'p.sales_count DESC, p.id ASC');
    }

    /** GET /api/home/deals - products whose cheapest offer is discounted, biggest discount first. */
    public function deals(Request $request, Response $response): Response
    {
        return $this->productBlock(
            $request,
            $response,
            '(m.original_price - m.min_price) / m.original_price DESC, p.id ASC',
            'WHERE m.original_price IS NOT NULL AND m.original_price > m.min_price'
        );
    }

    /** GET /api/home/new-releases - most recently added products. */
    public function newReleases(Request $request, Response $response): Response
    {
        return $this->productBlock($request, $response, 'p.created_at DESC, p.id DESC');
    }

    /**
     * Shared by the three product rows. $orderBy and $where are fixed strings written in this
     * file, never request input; only the limit comes from the client, and it is bound as an int.
     */
    private function productBlock(Request $request, Response $response, string $orderBy, string $where = ''): Response
    {
        $limit = (int) ($request->getQueryParams()['limit'] ?? self::DEFAULT_LIMIT);
        $limit = min(self::MAX_LIMIT, max(1, $limit));

        $stmt = Database::pdo()->prepare(
            'SELECT p.id, p.slug, p.name, p.platform, p.region, p.cover_url,
                    m.min_price, m.offer_count, m.original_price
             FROM products p JOIN (' . ProductController::PRICE_SUBQUERY . ') m ON m.product_id = p.id ' .
            $where . ' ORDER BY ' . $orderBy . ' LIMIT :limit'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $this->cached(Http::json($response, ['items' => array_map([ProductController::class, 'toCard'], $stmt->fetchAll())]));
    }

    /** Homepage content changes slowly: let browsers and CDNs reuse it for a minute. */
    private function cached(Response $response): Response
    {
        return $response->withHeader('Cache-Control', 'public, max-age=60');
    }
}
