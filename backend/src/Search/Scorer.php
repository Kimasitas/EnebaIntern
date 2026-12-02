<?php

declare(strict_types=1);

namespace App\Search;

final class Scorer
{
    
    private static function isAdjacentSwap(string $a, string $b): bool
    {
        if (mb_strlen($a) !== mb_strlen($b)) {
            return false;
            }
            
            $length = mb_strlen($a);
            
            for ($i = 0; $i < $length; $i++) {
                if (mb_substr($a, $i, 1) !== mb_substr($b, $i, 1)) {
                    break;
                    }
                    }
                    
                    if ($i >= $length - 1) {
                        return false;
                        }
                        
                        if (mb_substr($a, $i, 1) !== mb_substr($b, $i + 1, 1) || mb_substr($a, $i + 1, 1) !== mb_substr($b, $i, 1)) {
                            return false;
                            }
                            
                            if (mb_substr($a, $i + 2) !== mb_substr($b, $i + 2)) {
                                return false;
                                }
                                
                                return true;
                                }
                                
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
        $querylower = mb_strtolower($query);
        $namelower = mb_strtolower($name);

        $queries = preg_split('/[^\p{L}\p{N}]/u', $querylower, -1, PREG_SPLIT_NO_EMPTY);
        $names = preg_split('/[^\p{L}\p{N}]/u', $namelower, -1, PREG_SPLIT_NO_EMPTY);

        if (empty($queries)) {
            return null;
        }

        $score = 0;

        foreach ($queries as $queryWord) {
            $bestScore = null;
            $queryLength = mb_strlen($queryWord);
            switch ($queryLength) {
                case 1:
                case 2:
                case 3:
                    $tolerance = 0;
                    break;
                case 4:
                case 5:
                    $tolerance = 1;
                    break;
                default:
                    $tolerance = 2;
                    break;
            }

            foreach ($names as $nameWord) {
                if ($queryWord === $nameWord || str_starts_with($nameWord, $queryWord)) {
                    $bestScore = 0;
                    break;
                } else {
                    if (self::isAdjacentSwap($queryWord, $nameWord)) {
                        $distance = 1;
                    } else {
                        $distance = levenshtein($queryWord, $nameWord);
                    }
                    if ($distance <= $tolerance && ($bestScore === null || $distance < $bestScore)) {
                        $bestScore = $distance;
                    }
                }
            }

            if ($bestScore === null) {
                return null;
            } else {
                $score += $bestScore;
            }
        }
        return $score;
    }
}
