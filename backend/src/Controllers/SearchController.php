<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Search\Scorer;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class SearchController
{
    private const MAX_LIMIT = 48;

    /**
     * GET /api/search?q=elden rnig&limit=12
     *
     * Scale decision: no SQL prefilter. A prefilter like LIKE '%query%' would throw away the
     * typo'd query before it could be scored. Instead we load every purchasable product name
     * (cheap at this size) and score each one in PHP. Past roughly 10-50k products this moves
     * to a search engine (Meilisearch / Elasticsearch / n-gram index).
     */
    public function search(Request $request, Response $response): Response
    {
        $params = $request->getQueryParams();
        $q      = trim((string) ($params['q'] ?? ''));
        $limit  = min(self::MAX_LIMIT, max(1, (int) ($params['limit'] ?? 12)));

        if (mb_strlen($q) < 2) {
            return $this->json($response, ['query' => $q, 'total' => 0, 'items' => []]);
        }

        $pdo  = Database::pdo();
        $join = 'FROM products p JOIN (' . ProductController::PRICE_SUBQUERY . ') m ON m.product_id = p.id';

        // 1. Score every purchasable product name.
        $scored = [];
        foreach ($pdo->query('SELECT p.id, p.name ' . $join)->fetchAll() as $row) {
            $score = Scorer::score($q, $row['name']);
            if ($score !== null) {
                $scored[] = ['id' => (int) $row['id'], 'name' => $row['name'], 'score' => $score];
            }
        }

        // 2. Best score first; alphabetical as a stable tie-break.
        usort($scored, static fn (array $a, array $b) => [$a['score'], $a['name']] <=> [$b['score'], $b['name']]);
        $top = array_slice($scored, 0, $limit);

        // 3. Fetch full cards only for the winners, then restore the ranking order.
        $items = [];
        if ($top) {
            $ids  = array_column($top, 'id');
            $stmt = $pdo->prepare(
                'SELECT p.id, p.slug, p.name, p.platform, p.region, p.cover_url,
                        m.min_price, m.offer_count, m.original_price ' .
                $join . ' WHERE p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
            );
            $stmt->execute($ids);

            $byId = [];
            foreach ($stmt->fetchAll() as $row) {
                $byId[(int) $row['id']] = ProductController::toCard($row);
            }
            foreach ($ids as $id) {
                if (isset($byId[$id])) {
                    $items[] = $byId[$id];
                }
            }
        }

        return $this->json($response, ['query' => $q, 'total' => count($scored), 'items' => $items]);
    }

    private function json(Response $response, array $data): Response
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json');
    }
}
