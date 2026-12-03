<?php

declare(strict_types=1);

namespace App\Checkout;

use PDO;

/**
 * Hands unsold keys to ONE buyer, even when many buyers ask at the same moment.
 *
 * How it stays safe without SELECT ... FOR UPDATE SKIP LOCKED (which some hosts, TiDB among them,
 * do not implement - the first version of checkout used it and a test showed two buyers receiving
 * the same keys there):
 *
 *   1. One UPDATE flips up to $quantity rows from 'available' to 'sold' and stamps them with a
 *      token unique to this checkout. The database locks the rows it changes, so a second buyer's
 *      UPDATE waits, then re-checks `status = 'available'` against the committed result and moves
 *      on to different rows. A row can only be flipped once.
 *   2. We then SELECT the rows carrying our token. That is the truth about what we got,
 *      however the UPDATE was scheduled; it never depends on guessing which rows were free.
 *
 * Must run inside the caller's transaction: if checkout fails later (card declined, another item out
 * of stock) the rollback un-sells everything claimed here.
 */
final class KeyClaimer
{
    /**
     * @return list<array{id: int, key_value: string}> fewer than $quantity means "not enough stock"
     */
    public static function claim(PDO $pdo, int $offerId, int $quantity, string $token): array
    {
        $update = $pdo->prepare(
            "UPDATE `keys` SET status = 'sold', sold_at = NOW(), claim_token = :token
             WHERE offer_id = :offer AND status = 'available'
             ORDER BY id LIMIT :qty"
        );
        $update->bindValue(':token', $token);
        $update->bindValue(':offer', $offerId, PDO::PARAM_INT);
        $update->bindValue(':qty', $quantity, PDO::PARAM_INT);
        $update->execute();

        $select = $pdo->prepare(
            'SELECT id, key_value FROM `keys` WHERE claim_token = :token AND offer_id = :offer ORDER BY id'
        );
        $select->execute([':token' => $token, ':offer' => $offerId]);

        return array_map(
            static fn (array $r) => ['id' => (int) $r['id'], 'key_value' => $r['key_value']],
            $select->fetchAll()
        );
    }
}
