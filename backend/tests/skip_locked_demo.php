<?php

declare(strict_types=1);

// Proves the key-claim behaviour checkout relies on, against your real MySQL.
// Run from backend/:   php tests/skip_locked_demo.php [offerId]
//
// Two separate connections ("buyer A" and "buyer B") each open a transaction and try to claim
// 2 keys from the same offer AT THE SAME TIME. Nothing is committed: both roll back at the end,
// so your data is unchanged.

require __DIR__ . '/../vendor/autoload.php';

use App\Database;

Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->load();

$offerId = (int) ($argv[1] ?? 1);
$sql = "SELECT id FROM `keys` WHERE offer_id = :offer AND status = 'available'
        ORDER BY id LIMIT 2 FOR UPDATE SKIP LOCKED";

function claim(PDO $pdo, string $sql, int $offerId): array
{
    $pdo->beginTransaction();
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':offer' => $offerId]);
    return array_map('intval', array_column($stmt->fetchAll(), 'id'));
}

$buyerA = Database::newConnection();
$buyerB = Database::newConnection();

$a = claim($buyerA, $sql, $offerId);   // A locks its keys and keeps the transaction OPEN
$b = claim($buyerB, $sql, $offerId);   // B runs while A still holds its locks

echo 'Buyer A claimed key ids: ' . json_encode($a) . PHP_EOL;
echo 'Buyer B claimed key ids: ' . json_encode($b) . PHP_EOL;

$overlap = array_intersect($a, $b);
echo PHP_EOL . (count($a) > 0 && count($overlap) === 0
    ? 'PASS: the two buyers got different keys, and B did not wait for A.'
    : 'FAIL: keys overlapped or nothing was claimed (is offer ' . $offerId . ' in stock?).') . PHP_EOL;

$buyerA->rollBack();
$buyerB->rollBack();
exit(count($a) > 0 && count($overlap) === 0 ? 0 : 1);
