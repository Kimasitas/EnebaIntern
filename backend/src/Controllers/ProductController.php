<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class ProductController
{
    /**
     * ORDER BY cannot be a bound parameter, so the client's `sort` value is only ever
     * used as a KEY into this whitelist. Never put request input into ORDER BY directly.
     */
    private const SORTS = [
        'popular'    => 'p.sales_count DESC, p.id ASC',
        'price_asc'  => 'm.min_price ASC, p.id ASC',
        'price_desc' => 'm.min_price DESC, p.id ASC',
        'newest'     => 'p.created_at DESC, p.id DESC',
        'name'       => 'p.name ASC, p.id ASC',
    ];

    private const MAX_PER_PAGE = 48;

    /**
     * Per product: the cheapest offer that can actually be bought (has an unsold key).
     * Products with no purchasable offer don't appear (inner join) - the store only lists
     * things you can buy.
     */
    public const PRICE_SUBQUERY = <<<SQL
        SELECT t.product_id,
               t.price_cents          AS min_price,
               t.original_price_cents AS original_price,
               t.offer_count
        FROM (
            SELECT o.product_id,
                   o.price_cents,
                   o.original_price_cents,
                   COUNT(*)     OVER (PARTITION BY o.product_id)                          AS offer_count,
                   ROW_NUMBER() OVER (PARTITION BY o.product_id ORDER BY o.price_cents, o.id) AS rn
            FROM offers o
            WHERE EXISTS (
                SELECT 1 FROM `keys` k WHERE k.offer_id = o.id AND k.status = 'available'
            )
        ) t
        WHERE t.rn = 1
    SQL;

    /** GET /api/products?platform=PC,Xbox&region=Europe&min_price=10&max_price=40&sort=price_asc&page=1 */
    public function list(Request $request, Response $response): Response
    {
        $q = $request->getQueryParams();

        [$where, $params] = $this->buildFilters($q);

        $sortKey = (string) ($q['sort'] ?? 'popular');
        $orderBy = self::SORTS[$sortKey] ?? self::SORTS['popular'];

        $page    = max(1, (int) ($q['page'] ?? 1));
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) ($q['per_page'] ?? 24)));

        $from = 'FROM products p JOIN (' . self::PRICE_SUBQUERY . ') m ON m.product_id = p.id ' . $where;
        $pdo  = Database::pdo();

        $count = $pdo->prepare('SELECT COUNT(*) ' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $pdo->prepare(
            'SELECT p.id, p.slug, p.name, p.platform, p.region, p.cover_url,
                    m.min_price, m.offer_count, m.original_price ' .
            $from . ' ORDER BY ' . $orderBy . ' LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map([self::class, 'toCard'], $stmt->fetchAll());

        return $this->json($response, [
            'items'      => $items,
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => (int) ceil($total / $perPage),
        ]);
    }

    /** One DB row -> the JSON shape of a product card. Shared with search. */
    public static function toCard(array $r): array
    {
        return [
            'id'            => (int) $r['id'],
            'slug'          => $r['slug'],
            'name'          => $r['name'],
            'platform'      => $r['platform'],
            'region'        => $r['region'],
            'coverUrl'      => $r['cover_url'],
            'priceCents'    => (int) $r['min_price'],
            'originalCents' => $r['original_price'] !== null ? (int) $r['original_price'] : null,
            'offerCount'    => (int) $r['offer_count'],
        ];
    }

    /** Builds the WHERE clause. Values are always bound as parameters, never concatenated. */
    private function buildFilters(array $q): array
    {
        $conds  = [];
        $params = [];

        foreach (['platform', 'region'] as $field) {
            $values = $this->csv($q[$field] ?? '');
            if ($values) {
                $names = [];
                foreach ($values as $i => $v) {
                    $names[] = ":{$field}{$i}";
                    $params[":{$field}{$i}"] = $v;
                }
                $conds[] = "p.{$field} IN (" . implode(',', $names) . ')';
            }
        }

        // Prices arrive in euros from the URL, are stored in cents.
        if (isset($q['min_price']) && is_numeric($q['min_price'])) {
            $conds[] = 'm.min_price >= :minp';
            $params[':minp'] = (int) round((float) $q['min_price'] * 100);
        }
        if (isset($q['max_price']) && is_numeric($q['max_price'])) {
            $conds[] = 'm.min_price <= :maxp';
            $params[':maxp'] = (int) round((float) $q['max_price'] * 100);
        }

        if (!empty($q['deals'])) {
            $conds[] = 'm.original_price IS NOT NULL';
        }

        return [$conds ? 'WHERE ' . implode(' AND ', $conds) : '', $params];
    }

    /** "PC, Xbox" -> ['PC', 'Xbox'] */
    private function csv(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
    }

    private function json(Response $response, array $data): Response
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
