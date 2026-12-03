<?php

declare(strict_types=1);

// Proves no key is ever sold twice when many buyers claim at the same moment.
// Run from backend/:   php tests/concurrent_claim.php [offerId]
//
// It starts several separate PHP processes ("buyers"), each with its own database connection. At a
// shared starting time they all try to claim ONE key from the same offer, using the real
// App\Checkout\KeyClaimer that checkout uses. There are more buyers than keys, so some must be
// told "out of stock". Afterwards the claimed keys are put back, so your stock is unchanged.

require __DIR__ . '/../vendor/autoload.php';

use App\Checkout\KeyClaimer;
use App\Database;

Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();

// ---------------------------------------------------------------- one buyer (child process)
if (($argv[1] ?? '') === '--worker') {
    $offerId = (int) $argv[2];
    $startAt = (float) $argv[3];

    $pdo = Database::newConnection();   // connect BEFORE the starting gun, so connect time doesn't spread buyers out
    while (microtime(true) < $startAt) {
        usleep(500);
    }

    try {
        $pdo->beginTransaction();
        $keys = KeyClaimer::claim($pdo, $offerId, 1, bin2hex(random_bytes(16)));
        usleep(250_000);                // hold the claim open to make the race window wide
        $pdo->commit();
        echo json_encode(['result' => $keys ? 'claimed' : 'out_of_stock', 'keyId' => $keys[0]['id'] ?? null]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable) {
            }
        }
        echo json_encode(['result' => 'error', 'message' => $e->getMessage()]);
    }
    exit(0);
}

// ---------------------------------------------------------------- the test (parent process)
$offerId = (int) ($argv[1] ?? 1);
$pdo = Database::pdo();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM `keys` WHERE offer_id = :o AND status = 'available'");
$stmt->execute([':o' => $offerId]);
$available = (int) $stmt->fetchColumn();

if ($available === 0) {
    echo "Offer $offerId has no available keys. Pick another offer id: php tests/concurrent_claim.php <offerId>\n";
    exit(1);
}

$buyers  = min(12, $available + 3);
$startAt = microtime(true) + 4.0;   // time for every process to boot and connect

echo 'Database: ' . $pdo->query('SELECT VERSION()')->fetchColumn() . "\n";
echo "Offer $offerId has $available keys. Starting $buyers buyers, all claiming 1 key at the same instant...\n\n";

$procs = [];
for ($i = 0; $i < $buyers; $i++) {
    $proc = proc_open(
        [PHP_BINARY, __FILE__, '--worker', (string) $offerId, (string) $startAt],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    $procs[] = [$proc, $pipes];
}

$results = [];
foreach ($procs as [$proc, $pipes]) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $results[] = json_decode(trim($out), true)
        ?? ['result' => 'error', 'message' => substr(trim($out . ' ' . $err), 0, 200) ?: 'buyer produced no output'];
}

$claimed    = array_values(array_filter($results, fn ($r) => $r['result'] === 'claimed'));
$outOfStock = array_filter($results, fn ($r) => $r['result'] === 'out_of_stock');
$errors     = array_values(array_filter($results, fn ($r) => $r['result'] === 'error'));
$keyIds     = array_column($claimed, 'keyId');
$duplicates = count($keyIds) - count(array_unique($keyIds));
$expected   = min($buyers, $available);

echo 'Claimed a key:   ' . count($claimed) . ' (key ids: ' . implode(', ', $keyIds) . ")\n";
echo 'Out of stock:    ' . count($outOfStock) . "\n";
echo 'Database errors: ' . count($errors) . "\n";
foreach (array_slice($errors, 0, 3) as $e) {
    echo '   - ' . $e['message'] . "\n";
}

// Put the stock back exactly as it was, whatever the outcome.
if ($keyIds) {
    $marks = implode(',', array_fill(0, count($keyIds), '?'));
    $pdo->prepare("UPDATE `keys` SET status = 'available', sold_at = NULL, claim_token = NULL WHERE id IN ($marks)")
        ->execute(array_map('intval', $keyIds));
    echo "\n(claimed keys were put back; your stock is unchanged)\n";
}

echo "\n";
if ($duplicates > 0 || count($claimed) > $available) {
    echo "FAIL: the same key was handed to more than one buyer ($duplicates duplicates). Do not deploy this.\n";
    exit(1);
}
if (!$errors && count($claimed) !== $expected) {
    echo 'FAIL: expected ' . $expected . ' buyers to get a key but ' . count($claimed) . " did, with no errors. Keys went missing.\n";
    exit(1);
}
if ($errors) {
    echo "PASS (safety): no key was sold twice. But " . count($errors) . " buyer(s) hit a database error under contention;\n"
       . "checkout turns these into a 'busy, try again' response. Paste the messages above to me.\n";
    exit(0);
}
echo "PASS: every key went to exactly one buyer, the extra buyers were told out of stock, and nothing was lost.\n";
exit(0);
