<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Search\Scorer;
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
        'relevance'  => 'p.sales_count DESC, p.id ASC',   // SQL order for ties; PHP then orders by match score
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

    private const CARD_COLUMNS =
        'SELECT p.id, p.slug, p.name, p.platform, p.region, p.cover_url,
                m.min_price, m.offer_count, m.original_price ';

    /**
     * GET /api/products?q=elden rnig&platform=PC,Xbox&region=Europe&min_price=10&max_price=40
     *                  &deals=1&sort=price_asc&page=1&per_page=24
     *
     * `q` is a typo-tolerant text search, combinable with every filter. With `q` the default
     * sort is `relevance`; without it, `popular`.
     */
    public function list(Request $request, Response $response): Response
    {
        $q = $request->getQueryParams();

        [$where, $params] = $this->buildFilters($q);

        // One character is ignored, same minimum as /api/search.
        $text    = trim((string) ($q['q'] ?? ''));
        $hasText = mb_strlen($text) >= 2;

        $sortKey = (string) ($q['sort'] ?? ($hasText ? 'relevance' : 'popular'));
        $orderBy = self::SORTS[$sortKey] ?? self::SORTS['popular'];

        $page    = max(1, (int) ($q['page'] ?? 1));
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) ($q['per_page'] ?? 24)));

        $from = 'FROM products p JOIN (' . self::PRICE_SUBQUERY . ') m ON m.product_id = p.id ' . $where;
        $pdo  = Database::pdo();

        if ($hasText) {
            return $this->listMatching($response, $pdo, $from, $params, $orderBy, $sortKey === 'relevance', $text, $page, $perPage);
        }

        $count = $pdo->prepare('SELECT COUNT(*) ' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $pdo->prepare(self::CARD_COLUMNS . $from . ' ORDER BY ' . $orderBy . ' LIMIT :limit OFFSET :offset');
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();

        return $this->json($response, $this->pageOf(array_map([self::class, 'toCard'], $stmt->fetchAll()), $total, $page, $perPage));
    }

    /**
     * The `q` case. SQL applies the filters and the chosen sort; the typo-tolerant Scorer (PHP)
     * decides which names match, so pagination happens here, after matching, not in SQL.
     * Same scale trade-off as SearchController: fine for thousands of products; beyond that this
     * moves to a search engine.
     */
    private function listMatching(
        Response $response, PDO $pdo, string $from, array $params, string $orderBy,
        bool $byRelevance, string $text, int $page, int $perPage
    ): Response {
        $stmt = $pdo->prepare(self::CARD_COLUMNS . $from . ' ORDER BY ' . $orderBy);
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->execute();

        $matches = [];
        foreach ($stmt->fetchAll() as $row) {
            $score = Scorer::score($text, $row['name']);
            if ($score !== null) {
                $matches[] = ['score' => $score, 'row' => $row];
            }
        }

        if ($byRelevance) {
            // usort is stable (PHP 8+): equal scores keep SQL's order, which for `relevance` is popularity.
            usort($matches, static fn (array $a, array $b) => $a['score'] <=> $b['score']);
        }

        $total = count($matches);
        $slice = array_slice($matches, ($page - 1) * $perPage, $perPage);

        return $this->json($response, $this->pageOf(
            array_map(static fn (array $m) => self::toCard($m['row']), $slice), $total, $page, $perPage
        ));
    }

    private function pageOf(array $items, int $total, int $page, int $perPage): array
    {
        return [
            'items'      => $items,
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $perPage,
            'totalPages' => (int) ceil($total / $perPage),
        ];
    }

    /** The in-stock offers of one product, cheapest first (an offer with 0 unsold keys drops out of the join). */
    private const OFFERS_SQL = <<<SQL
        SELECT o.id, o.price_cents, o.original_price_cents,
               s.name AS seller_name, s.rating AS seller_rating,
               COUNT(k.id) AS keys_left
        FROM offers o
        JOIN sellers s ON s.id = o.seller_id
        JOIN `keys` k  ON k.offer_id = o.id AND k.status = 'available'
        WHERE o.product_id = :product_id
        GROUP BY
            o.id,
            o.price_cents,
            o.original_price_cents,
            s.name,
            s.rating
        ORDER BY o.price_cents ASC
    SQL;

    /** GET /api/products/{slug} - the product page: details + every in-stock seller offer. */
    public function show(Request $request, Response $response, array $args): Response
    {
        $pdo = Database::pdo();

        // Query 1: the product itself. Its fields are the same for every offer, so fetch them once.
        $stmt = $pdo->prepare(
            'SELECT id, slug, name, description, platform, region, cover_url
             FROM products WHERE slug = :slug'
        );
        $stmt->execute([':slug' => $args['slug']]);
        $p = $stmt->fetch();

        if (!$p) {
            return $this->json($response->withStatus(404), ['error' => 'Product not found']);
        }

        // Query 2: the offers. Zero in-stock offers is fine - the page shows "no offers".
        $stmt = $pdo->prepare(self::OFFERS_SQL);
        $stmt->execute([':product_id' => $p['id']]);

        $offers = array_map(static fn (array $o) => [
            'id'           => (int) $o['id'],
            'sellerName'   => $o['seller_name'],
            'sellerRating' => (float) $o['seller_rating'],
            'priceCents'   => (int) $o['price_cents'],
            'originalCents' => $o['original_price_cents'] !== null ? (int) $o['original_price_cents'] : null,
            'keysLeft'     => (int) $o['keys_left'],
        ], $stmt->fetchAll());

        return $this->json($response, [
            'product' => [
                'id'          => (int) $p['id'],
                'slug'        => $p['slug'],
                'name'        => $p['name'],
                'description' => $p['description'],
                'platform'    => $p['platform'],
                'region'      => $p['region'],
                'coverUrl'    => $p['cover_url'],
            ],
            'offers' => $offers,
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
