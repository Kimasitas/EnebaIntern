<?php

declare(strict_types=1);

namespace App\Search;

final class Scorer
{
    /**
     * Scores how well a product name matches a search query.
     *
     * Return null if the name does NOT match, otherwise a number where LOWER IS BETTER
     * (0 = perfect match).
     *
     * Rules to implement (your part):
     *  - Compare WORD against WORD, not whole string against whole string.
     *  - Case-insensitive, ignore punctuation ("Witcher 3: Wild Hunt" -> witcher, 3, wild, hunt).
     *  - EVERY word in the query must match some word in the name, in any order.
     *  - A query word matches a name word if it is equal to it or is a PREFIX of it (typing
     *    "eld" for "Elden" is not a typo) -> costs 0.
     *  - Otherwise it matches if levenshtein() is within a tolerance you choose. Short words
     *    should tolerate fewer edits than long ones. Decide the numbers and be ready to justify
     *    them - run the tests to find out where a naive choice breaks.
     *  - The total score is the sum of each query word's best (cheapest) match.
     *
     * Hints: preg_split with /u and \p{L}\p{N}, mb_strtolower, levenshtein(), str_starts_with().
     */
    public static function score(string $query, string $name): ?int
    {
        throw new \RuntimeException('TODO: implement Scorer::score()');
    }
}
