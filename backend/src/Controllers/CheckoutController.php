<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Checkout\CheckoutException;
use App\Checkout\KeyClaimer;
use App\Checkout\PaymentGateway;
use App\Database;
use App\Http\Http;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class CheckoutController
{
    private const MAX_QTY_PER_OFFER = 10;
    private const MAX_DISTINCT_OFFERS = 20;

    /**
     * POST /api/checkout  (signed in)
     * { "items": [{"offerId": 12, "quantity": 2}], "cardNumber": "4242 4242 4242 4242",
     *   "expectedTotalCents": 4574 }      <- optional: the total the buyer saw
     *
     * Sequence, all inside ONE database transaction:
     *   1. claim the keys  (one atomic UPDATE marks them sold - see KeyClaimer)
     *   2. charge the card (simulated)
     *   3. write the order
     *   4. COMMIT  <- only now do the keys become the buyer's; any failure before this ROLLS BACK,
     *                 which un-sells every key claimed so far. No manual cleanup needed.
     */
    public function checkout(Request $request, Response $response): Response
    {
        $userId = (int) $request->getAttribute('userId');   // from the verified token, never the body
        $body   = $request->getParsedBody();
        $body   = is_array($body) ? $body : [];

        try {
            $items         = $this->parseItems($body['items'] ?? null);
            $cardNumber    = (string) ($body['cardNumber'] ?? '');
            $expectedTotal = isset($body['expectedTotalCents']) && is_int($body['expectedTotalCents'])
                ? $body['expectedTotalCents'] : null;
        } catch (CheckoutException $e) {
            return Http::json($response, $e->payload(), $e->status);
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $lines = [];   // one entry per key bought
            $total = 0;
            $token = bin2hex(random_bytes(16));   // stamps every key this checkout claims

            // $items is sorted by offer id, so every concurrent checkout locks in the same order.
            foreach ($items as $offerId => $quantity) {
                // The price comes from the database at purchase time - never from the client.
                $stmt = $pdo->prepare('SELECT price_cents FROM offers WHERE id = :id');
                $stmt->execute([':id' => $offerId]);
                $price = $stmt->fetchColumn();
                if ($price === false) {
                    throw new CheckoutException('offer_not_found', 'An offer in your cart no longer exists', 409, ['offerId' => $offerId]);
                }
                $price = (int) $price;

                // The claim: one atomic UPDATE (see KeyClaimer). Fewer keys than asked for means
                // there isn't enough stock, and the rollback below un-sells whatever was claimed.
                $keys = KeyClaimer::claim($pdo, $offerId, $quantity, $token);

                if (count($keys) < $quantity) {
                    throw new CheckoutException('out_of_stock', 'Not enough keys left for one of your items', 409,
                        ['offerId' => $offerId, 'requested' => $quantity, 'available' => count($keys)]);
                }

                foreach ($keys as $key) {
                    $lines[] = ['offerId' => $offerId, 'keyId' => $key['id'], 'price' => $price];
                }
                $total += $price * $quantity;
            }

            // The buyer must be charged exactly what they were shown.
            if ($expectedTotal !== null && $expectedTotal !== $total) {
                throw new CheckoutException('price_changed', 'Prices changed since you added these items', 409,
                    ['totalCents' => $total]);
            }

            // Simulated charge. Declined -> exception -> rollback -> the keys are released.
            $payment = PaymentGateway::charge($total, $cardNumber);
            if (!$payment['ok']) {
                throw new CheckoutException('payment_failed', $payment['reason'] ?? 'Payment failed', 402);
            }

            $pdo->prepare('INSERT INTO orders (user_id, total_cents) VALUES (:u, :t)')
                ->execute([':u' => $userId, ':t' => $total]);
            $orderId = (int) $pdo->lastInsertId();

            $insert = $pdo->prepare(
                'INSERT INTO order_items (order_id, offer_id, key_id, price_cents) VALUES (:o, :offer, :key, :price)'
            );
            foreach ($lines as $l) {
                // key_id is UNIQUE: even a bug above could not deliver one key twice.
                $insert->execute([':o' => $orderId, ':offer' => $l['offerId'], ':key' => $l['keyId'], ':price' => $l['price']]);
            }

            // Feeds the "best sellers" block.
            $bump = $pdo->prepare(
                'UPDATE products p JOIN offers o ON o.product_id = p.id
                 SET p.sales_count = p.sales_count + :qty WHERE o.id = :offer'
            );
            foreach ($items as $offerId => $quantity) {
                $bump->execute([':qty' => $quantity, ':offer' => $offerId]);
            }

            $pdo->commit();
        } catch (CheckoutException $e) {
            $pdo->rollBack();
            return Http::json($response, $e->payload(), $e->status);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Two buyers racing for the same keys can make the database abort one of them
            // (deadlock, lock timeout, or TiDB's write conflict). Nothing was sold to that buyer,
            // so tell them to retry instead of showing a server error.
            // Known limit of the simulated payment: a real gateway would need an idempotency key
            // here, because a failure after the charge but before the commit must not double-charge.
            if ($e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213, 9007, 8022, 8028], true)) {
                return Http::json($response, [
                    'error' => 'Many people are buying right now. Please try again.',
                    'code'  => 'busy',
                ], 409);
            }
            throw $e;
        }

        // Committed. Only now is the order read back, with its keys, and sent to the buyer.
        return Http::json($response, ['order' => OrderController::find($pdo, $orderId, $userId)], 201);
    }

    /**
     * Validates the cart and merges duplicates. Returns [offerId => quantity] sorted by offerId.
     * @return array<int, int>
     */
    private function parseItems(mixed $raw): array
    {
        if (!is_array($raw) || $raw === []) {
            throw new CheckoutException('invalid_cart', 'Your cart is empty', 422);
        }

        $merged = [];
        foreach ($raw as $item) {
            $offerId  = is_array($item) ? ($item['offerId'] ?? null) : null;
            $quantity = is_array($item) ? ($item['quantity'] ?? null) : null;

            if (!is_int($offerId) || $offerId < 1 || !is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QTY_PER_OFFER) {
                throw new CheckoutException('invalid_cart', 'Each item needs an offerId and a quantity from 1 to ' . self::MAX_QTY_PER_OFFER, 422);
            }
            $merged[$offerId] = ($merged[$offerId] ?? 0) + $quantity;
        }

        if (count($merged) > self::MAX_DISTINCT_OFFERS || max($merged) > self::MAX_QTY_PER_OFFER) {
            throw new CheckoutException('invalid_cart', 'Too many items in one order', 422);
        }

        ksort($merged);
        return $merged;
    }
}
