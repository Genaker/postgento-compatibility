<?php
declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- patterns and SQL are easier to read in one line

namespace Morozov\PgCompat\DB\Connection;

use Morozov\PgCompat\DB\Dialect\PgIdentifier;

/**
 * Things Postgres rejects and MySQL allows: comparing a number column with a text column, writing a text value
 * in double quotes, and using a column as a condition.
 */
class RejectedSyntax
{
    /** No such operator, no such column, and a condition that is not a boolean */
    public const SQLSTATES = ['42883', '42703', '42804'];

    private const OPERAND = '(?:"?\w+"?\.)?"?\w+"?';

    /**
     * Correct a statement that Postgres rejected, or return null
     *
     * @param string $sql
     * @param string $error
     * @return string|null
     */
    public function repair(string $sql, string $error): ?string
    {
        if (preg_match('/operator does not exist: (.+?) (=|<>) (.+)$/m', $error, $m)) {
            return $this->compareAsText($sql, $m[2], $error);
        }
        if (preg_match('/argument of (?:WHERE|AND|OR|NOT|HAVING|CASE\/WHEN|JOIN\/ON) must be type boolean, not type (.+)$/m', $error, $m)) {
            return $this->compareWithZero($sql, trim($m[1]), $error);
        }
        if (preg_match('/column "([^"\n]+)" does not exist/', $error, $m)) {
            $value = PgIdentifier::quoteValue($m[1]);
            return $this->changed(
                $sql,
                '/((?:=|<>|!=)\s*)"' . preg_quote($m[1], '/') . '"(?!\s*\.)/',
                '${1}' . addcslashes($value, '\\$')
            );
        }
        return null;
    }

    /**
     * Compare a number with zero where MySQL takes it as a condition
     *
     * @param string $sql
     * @param string $type
     * @param string $error
     * @return string|null
     */
    private function compareWithZero(string $sql, string $type, string $error): ?string
    {
        if (!preg_match('/\n(LINE \d+: )([^\n]*)\n( *)\^/', $error, $m)
            || !preg_match('/^' . self::OPERAND . '/', mb_substr($m[2], strlen($m[3]) - strlen($m[1])), $column)
        ) {
            return null;
        }
        $isText = str_starts_with($type, 'character') || in_array($type, ['text', 'citext'], true);
        $name = preg_quote($column[0], '/');
        if (str_ends_with($m[2], $column[0] . '...')) {
            // Postgres shortens a long line, so only the start of the name is known.
            $name .= '[\w".]*';
        }
        // MySQL reads a text as the number it starts with.
        $number = $isText ? "COALESCE(substring(\\1 from '^\s*([-+]?\d+\.?\d*)')::numeric, 0)" : '\\1';
        // The column is a whole condition: alone in brackets that do not belong to a function, or after a word.
        $before = '(?:(?<![\w"])|(?<=\bWHEN)|(?<=\bWHERE)|(?<=\bAND)|(?<=\bOR)|(?<=\bNOT)|(?<=\bON))\(\s*'
            . '|\b(?:WHEN|WHERE|HAVING|AND|OR|NOT|ON)\s+|\(\s*(?=' . $name . '\s+(?:AND|OR)\b)';
        return $this->changed(
            $sql,
            '/\bBETWEEN\s+\S+\s+AND\b(*SKIP)(*FAIL)|(' . $before . ')(' . $name . ')'
                . '(?=\s*(?:\)|$|(?:AND|OR|THEN|GROUP|ORDER|LIMIT)\b))/i',
            '${1}(' . str_replace('\\1', '${2}', $number) . ' <> 0)'
        );
    }

    /**
     * Only the comparison the error points at is changed.
     *
     * @param string $sql
     * @param string $operator
     * @param string $error
     * @return string|null
     */
    private function compareAsText(string $sql, string $operator, string $error): ?string
    {
        if (!preg_match('/\n(LINE \d+: )([^\n]*)\n( *)\^/', $error, $m)) {
            return null;
        }
        $position = strlen($m[3]) - strlen($m[1]);
        $before = mb_substr($m[2], 0, $position);
        if (!preg_match('/' . self::OPERAND . '\s*$/', $before, $left)) {
            return null;
        }
        return $this->changed(
            $sql,
            '/(?<![\w".])(' . preg_quote(rtrim($left[0]), '/') . ')\s*' . $operator . '\s*(' . self::OPERAND . ')(?![\w"(.:])/',
            '${1}::text ' . $operator . ' ${2}::text'
        );
    }

    /**
     * Replace a pattern and return null if nothing changed
     *
     * @param string $sql
     * @param string $pattern
     * @param string $replacement
     * @return string|null
     */
    private function changed(string $sql, string $pattern, string $replacement): ?string
    {
        $changed = preg_replace($pattern, $replacement, $sql);
        return $changed === $sql ? null : $changed;
    }
}
