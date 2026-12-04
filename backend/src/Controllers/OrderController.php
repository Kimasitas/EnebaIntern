<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database;
use App\Http\Http;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class OrderController
{
    /** GET /api/orders - the signed-in user's order history, newest first. */
    public function list(Request $request, Response $response): Response
    {
        $stmt = Database::pdo()->prepare(
            'SELECT o.id, o.total_cents, o.created_at, COUNT(oi.id) AS item_count
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             WHERE o.user_id = :user
             GROUP BY o.id, o.total_cents, o.created_at
             ORDER BY o.created_at DESC, o.id DESC'
        );
        $stmt->execute([':user' => $request->getAttribute('userId')]);

        $orders = array_map(static fn (array $r) => [
            'id'         => (int) $r['id'],
            'totalCents' => (int) $r['total_cents'],
            'createdAt'  => self::iso($r['created_at']),
            'itemCount'  => (int) $r['item_count'],
        ], $stmt->fetchAll());

        return Http::json($response, ['orders' => $orders]);
    }

    /** GET /api/orders/{id} - one order with its keys. */
    public function show(Request $request, Response $response, array $args): Response
    {
        $order = self::find(Database::pdo(), (int) $args['id'], (int) $request->getAttribute('userId'));

        // Someone else's order gets the same 404 as one that doesn't exist, so ids can't be probed.
        if ($order === null) {
            return Http::json($response, ['error' => 'Order not found'], 404);
        }
        return Http::json($response, ['order' => $order]);
    }

    /** '2026-12-03 23:31:26' (UTC, as stored) -> '2026-12-03T23:31:26Z', which JavaScript parses unambiguously. */
    private static function iso(string $dbTime): string
    {
        return str_replace(' ', 'T', $dbTime) . 'Z';
    }

    /** Loads an order only if it belongs to $userId. Also used by checkout to build its response. */
    public static function find(PDO $pdo, int $orderId, int $userId): ?array
    {
        $stmt = $pdo->prepare('SELECT id, total_cents, created_at FROM orders WHERE id = :id AND user_id = :user');
        $stmt->execute([':id' => $orderId, ':user' => $userId]);
        $order = $stmt->fetch();
        if (!$order) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT oi.price_cents, k.key_value,
                    p.slug, p.name, p.platform, p.region, s.name AS seller_name
             FROM order_items oi
             JOIN `keys` k    ON k.id   = oi.key_id
             JOIN offers ofr  ON ofr.id = oi.offer_id
             JOIN products p  ON p.id   = ofr.product_id
             JOIN sellers s   ON s.id   = ofr.seller_id
             WHERE oi.order_id = :order
             ORDER BY oi.id'
        );
        $stmt->execute([':order' => $orderId]);

        return [
            'id'         => (int) $order['id'],
            'totalCents' => (int) $order['total_cents'],
            'createdAt'  => self::iso($order['created_at']),
            'items'      => array_map(static fn (array $r) => [
                'productSlug' => $r['slug'],
                'productName' => $r['name'],
                'platform'    => $r['platform'],
                'region'      => $r['region'],
                'sellerName'  => $r['seller_name'],
                'priceCents'  => (int) $r['price_cents'],
                'key'         => $r['key_value'],
            ], $stmt->fetchAll()),
        ];
    }
}
