<?php

declare(strict_types=1);

// Run from backend/:  php tests/sql_splitter_test.php

require __DIR__ . '/../src/Db/SqlSplitter.php';

use App\Db\SqlSplitter;

$failures = 0;

function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}

$split = [SqlSplitter::class, 'split'];

check('two statements', $split('SELECT 1; SELECT 2;') === ['SELECT 1', 'SELECT 2']);
check('last statement without a semicolon', $split('SELECT 1; SELECT 2') === ['SELECT 1', 'SELECT 2']);
check('empty input and stray semicolons give nothing', $split(" ;; \n ; ") === []);
check('semicolon inside a string', $split("INSERT INTO t VALUES ('a;b'); SELECT 1;") === ["INSERT INTO t VALUES ('a;b')", 'SELECT 1']);
check("escaped quote '' inside a string", $split("INSERT INTO t VALUES ('Baldur''s Gate; 3'); SELECT 1;") === ["INSERT INTO t VALUES ('Baldur''s Gate; 3')", 'SELECT 1']);
check('backslash escape inside a string', $split("INSERT INTO t VALUES ('a\\'; b'); SELECT 1;") === ["INSERT INTO t VALUES ('a\\'; b')", 'SELECT 1']);
check('comment lines are dropped', $split("-- hello; world\nSELECT 1; -- done\nSELECT 2;") === ['SELECT 1', 'SELECT 2']);
check('quote and semicolon inside a comment', $split("a INT, -- e.g. 'PC'; 'Xbox'\nb INT;") === ["a INT, \nb INT"]);
check('-- inside a string is not a comment', $split("INSERT INTO t VALUES ('a -- b'); SELECT 1;") === ["INSERT INTO t VALUES ('a -- b')", 'SELECT 1']);
check('backtick identifier', $split('CREATE TABLE `keys` (id INT); SELECT 1;') === ['CREATE TABLE `keys` (id INT)', 'SELECT 1']);

// The real files: counts are known (schema = 9 tables; seed = SET NAMES + 6 INSERTs).
$schema = SqlSplitter::split(file_get_contents(__DIR__ . '/../db/schema.sql'));
$seed   = SqlSplitter::split(file_get_contents(__DIR__ . '/../db/seed.sql'));
check('schema.sql has 9 statements, all CREATE TABLE', count($schema) === 9 && count(array_filter($schema, fn ($s) => str_starts_with($s, 'CREATE TABLE'))) === 9);
check('seed.sql has 7 statements', count($seed) === 7);
check('every seed INSERT is whole (ends with a closing bracket)', count(array_filter($seed, fn ($s) => str_starts_with($s, 'INSERT') && !str_ends_with($s, ')'))) === 0);

echo PHP_EOL . ($failures === 0 ? 'All tests passed.' : "$failures test(s) failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
