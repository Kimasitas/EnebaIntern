<?php

declare(strict_types=1);

// Loads one or more .sql files into the database in backend/.env, using PHP instead of the
// mysql command-line client (which isn't on PATH on many Windows setups).
//
// Run from backend/:
//     php db/import.php db/schema.sql db/seed.sql
//
// It stops at the first failing statement and says which one. Re-running on a database that
// already has the tables fails at "CREATE TABLE ... already exists", by design: it never
// silently overwrites data.

if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}

require __DIR__ . '/../vendor/autoload.php';

use App\Database;
use App\Db\SqlSplitter;

Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->load();

$files = array_slice($argv, 1);
if ($files === []) {
    fwrite(STDERR, "Usage: php db/import.php db/schema.sql [db/seed.sql ...]\n");
    exit(2);
}

try {
    $pdo = Database::newConnection();
} catch (Throwable $e) {
    fwrite(STDERR, 'Could not connect: ' . $e->getMessage() . "\n");
    exit(1);
}

foreach ($files as $file) {
    $sql = is_file($file) ? file_get_contents($file) : false;
    if ($sql === false) {
        fwrite(STDERR, "Cannot read $file\n");
        exit(2);
    }

    $statements = SqlSplitter::split($sql);
    echo basename($file) . ': ' . count($statements) . " statements\n";

    foreach ($statements as $n => $statement) {
        try {
            $pdo->exec($statement);
        } catch (Throwable $e) {
            $preview = preg_replace('/\s+/', ' ', substr($statement, 0, 120));
            fwrite(STDERR, "\nFAILED on statement " . ($n + 1) . " of " . basename($file) . ":\n  $preview ...\n");
            fwrite(STDERR, '  ' . $e->getMessage() . "\n");
            exit(1);
        }
    }
    echo "  done\n";
}

echo "\nAll files imported.\n";
