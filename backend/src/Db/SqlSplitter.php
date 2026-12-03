<?php

declare(strict_types=1);

namespace App\Db;

/**
 * Splits a .sql file into single statements, so a script can run them one by one through PDO
 * (PDO has no "run this whole file" call, and the mysql command-line client isn't always installed).
 *
 * It is a small scanner, not a regex, because a naive split on ";" breaks when a semicolon sits
 * inside a quoted string or a "-- comment". It understands: 'strings' (with '' and \ escapes),
 * `identifiers`, and -- line comments. That covers every file in db/; it is not a full SQL parser.
 */
final class SqlSplitter
{
    /** @return list<string> statements without the trailing semicolon, comments removed */
    public static function split(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $c = $sql[$i];

            if ($c === '-' && ($sql[$i + 1] ?? '') === '-') {      // -- comment: skip to end of line
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end - 1;
                continue;
            }

            if ($c === "'") {                                      // 'string'
                $current .= $c;
                for ($i++; $i < $length; $i++) {
                    $current .= $sql[$i];
                    if ($sql[$i] === '\\') {                       // backslash escape: copy next char too
                        $current .= $sql[++$i] ?? '';
                    } elseif ($sql[$i] === "'") {
                        if (($sql[$i + 1] ?? '') === "'") {        // '' is an escaped quote
                            $current .= $sql[++$i];
                        } else {
                            break;                                 // closing quote
                        }
                    }
                }
                continue;
            }

            if ($c === '`') {                                      // `identifier`
                $end = strpos($sql, '`', $i + 1);
                $end = $end === false ? $length - 1 : $end;
                $current .= substr($sql, $i, $end - $i + 1);
                $i = $end;
                continue;
            }

            if ($c === ';') {
                self::push($statements, $current);
                $current = '';
                continue;
            }

            $current .= $c;
        }

        self::push($statements, $current);   // a last statement with no closing semicolon
        return $statements;
    }

    private static function push(array &$statements, string $statement): void
    {
        $statement = trim($statement);
        if ($statement !== '') {
            $statements[] = $statement;
        }
    }
}
