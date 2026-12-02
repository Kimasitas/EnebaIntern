<?php

declare(strict_types=1);

// Run from backend/:  php tests/scorer_test.php
// (optional) php tests/scorer_test.php path/to/other/Scorer.php

require $argv[1] ?? __DIR__ . '/../src/Search/Scorer.php';

use App\Search\Scorer;

$failures = 0;
$threw = false;   // set by safe() when Scorer::score() throws, so the check that used it fails

function check(string $label, bool $ok): void
{
    global $failures, $threw;
    $ok = $ok && !$threw;
    $threw = false;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$ok) {
        $failures++;
    }
}

function safe(string $q, string $name): ?int
{
    global $threw;
    try {
        return Scorer::score($q, $name);
    } catch (\Throwable $e) {
        $threw = true;
        echo '      (' . $e->getMessage() . ')' . PHP_EOL;
        return null;
    }
}

// --- should match ---
check('exact name matches with score 0',            safe('elden ring', 'Elden Ring') === 0);
check('typo "elden rnig" still matches',            safe('elden rnig', 'Elden Ring') !== null);
check('typo scores worse than the exact match',     safe('elden rnig', 'Elden Ring') > safe('elden ring', 'Elden Ring'));
check('word order does not matter',                 safe('ring elden', 'Elden Ring') === safe('elden ring', 'Elden Ring'));
check('single word is a prefix match, score 0',     safe('elden', 'Elden Ring') === 0);
check('partial word "eld" matches, score 0',        safe('eld', 'Elden Ring') === 0);
check('typo in one word: "eldn"',                   safe('eldn', 'Elden Ring') !== null);
check('word from the middle of a long name',        safe('zelda', 'The Legend of Zelda: Tears of the Kingdom') === 0);
check('digits are words: "witcher 3"',              safe('witcher 3', 'The Witcher 3: Wild Hunt') !== null);
check('upper case query',                           safe('ELDEN RING', 'Elden Ring') === 0);

// --- should NOT match ---
check('unrelated word does not match',              safe('cyberpunk', 'Elden Ring') === null);
check('every query word must match: "elden mario"', safe('elden mario', 'Elden Ring') === null);
check('tolerance is not too loose: "zelda"',        safe('zelda', 'Elden Ring') === null);
check('tolerance is not too loose: "dark"',         safe('dark', 'Dead Space') === null);
check('tolerance is not too loose: "halo"',         safe('halo', 'Hades') === null);
check('query with no letters or digits matches nothing', safe('!!', 'Elden Ring') === null);

echo PHP_EOL . ($failures === 0 ? 'All tests passed.' : "$failures test(s) failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
