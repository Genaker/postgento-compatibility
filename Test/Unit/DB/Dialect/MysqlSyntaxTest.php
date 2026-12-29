<?php

declare(strict_types=1);

// phpcs:disable Generic.Files.LineLength -- SQL is easier to compare in one line

namespace Morozov\PgCompat\Test\Unit\DB\Dialect;

use Morozov\PgCompat\DB\Dialect\MysqlSyntax;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MysqlSyntaxTest extends TestCase
{
    #[DataProvider('statements')]
    public function testToPostgres(string $mysql, string $postgres): void
    {
        $this->assertSame($postgres, (new MysqlSyntax())->toPostgres($mysql));
    }

    public static function statements(): array
    {
        $quotedOnly = "SELECT 'a `b` LIKE ''x'' REGEXP INTERVAL 1 DAY', \"LIKE\" FROM t";
        return [
            'quoted text is not changed' => [$quotedOnly, $quotedOnly],
            'identifiers' => ["SELECT `a`.`b` FROM `t` WHERE c = '`'", "SELECT \"a\".\"b\" FROM \"t\" WHERE c = '`'"],
            'like' => ["a LIKE 'x%' OR b NOT LIKE ?", "a::text ILIKE 'x%' OR b::text NOT ILIKE ?"],
            'empty text in double quotes' => ['a != ""', "a != ''"],
            'blank text in double quotes' => ['CONCAT_WS(" ", a, "b")', "CONCAT_WS(' ', a, \"b\")"],
            'find in set as a condition' => [
                "SELECT a FROM t WHERE (is_active = 1) AND (FIND_IN_SET('3', ids)) ORDER BY a",
                "SELECT a FROM t WHERE (is_active = 1) AND (FIND_IN_SET('3', ids) > 0) ORDER BY a",
            ],
            'several find in set' => [
                "WHERE (a IS NULL OR (FIND_IN_SET('x', `b`) AND NOT FIND_IN_SET(LOWER('y'), `b`)))",
                "WHERE (a IS NULL OR (FIND_IN_SET('x', \"b\") > 0 AND NOT FIND_IN_SET(LOWER('y'), \"b\") > 0))",
            ],
            'find in set as a number' => [
                "SELECT FIND_IN_SET('x', b) FROM t WHERE FIND_IN_SET('x', b) > 1 AND IF(FIND_IN_SET('x', b), 1, 0) = 1",
                "SELECT FIND_IN_SET('x', b) FROM t WHERE FIND_IN_SET('x', b) > 1 AND IF(FIND_IN_SET('x', b), 1, 0) = 1",
            ],
            'date in double quotes' => ['a < "2025-12-23 01:44:05"', "a < '2025-12-23 01:44:05'"],
            'zero date' => [
                "a > '0000-00-00 00:00:00' OR b = '0000-00-00' OR c = 'since 0000-00-00'",
                "a > '1970-01-01 00:00:00' OR b = '1970-01-01 00:00:00' OR c = 'since 0000-00-00'",
            ],
            'zero date after PHP has read it' => ["VALUES ('-0001-11-30 00:00:00')", "VALUES ('1970-01-01 00:00:00')"],
            'distinct count of several columns' => [
                'SELECT COUNT(DISTINCT a.id, COALESCE(b.x, 1)), COUNT(DISTINCT a.id) FROM a',
                'SELECT COUNT(DISTINCT (a.id, COALESCE(b.x, 1))) FILTER (WHERE (a.id, COALESCE(b.x, 1)) IS NOT NULL),'
                . ' COUNT(DISTINCT a.id) FROM a',
            ],
            'distinct count of one expression' => ['COUNT(DISTINCT COALESCE(a, b)), `c`', 'COUNT(DISTINCT COALESCE(a, b)), "c"'],
            'distinct count that starts with an expression' => [
                'COUNT(DISTINCT COALESCE(a, 1), b)',
                'COUNT(DISTINCT (COALESCE(a, 1), b)) FILTER (WHERE (COALESCE(a, 1), b) IS NOT NULL)',
            ],
            'character set of the connection' => [
                'SELECT @@character_set_connection AS charset, @@collation_connection AS collation',
                "SELECT 'utf8mb4' AS charset, 'utf8mb4_general_ci' AS collation",
            ],
            'update with a join' => [
                'UPDATE `a` INNER JOIN `b` AS `x` ON x.id = `a`.`id` SET `a`.`v` = COALESCE(x.v, x.w = 1), a.w = 2',
                'UPDATE "a" SET "v" = COALESCE(x.v, x.w = 1), w = 2 FROM "b" AS "x" WHERE (x.id = "a"."id")',
            ],
            'update with a joined select' => [
                "update a t join (select max(v) as v from b where id in (1, 2)) s on s.id = t.id set t.v = s.v where t.id > 5",
                'UPDATE a AS t SET v = s.v FROM (select max(v) as v from b where id in (1, 2)) s WHERE (s.id = t.id) AND (t.id > 5)',
            ],
            'update without a join' => ["UPDATE a SET b = 'x JOIN y ON z SET'", "UPDATE a SET b = 'x JOIN y ON z SET'"],
            'update with a left join' => ['UPDATE a LEFT JOIN b ON c = d SET a.c = 1', 'UPDATE a LEFT JOIN b ON c = d SET a.c = 1'],
            'like binary' => ["a LIKE BINARY 'x%'", "a LIKE 'x%'"],
            'create table like' => ['CREATE TABLE "a" (LIKE "b" INCLUDING ALL)', 'CREATE TABLE "a" (LIKE "b" INCLUDING ALL)'],
            'regexp' => ["a REGEXP 'x' AND b NOT REGEXP 'y'", "a ~* 'x' AND b !~* 'y'"],
            'binary regexp' => ["(BINARY path REGEXP '^a')", "(path ~ '^a')"],
            'interval' => ['UTC_TIMESTAMP() - INTERVAL 1 DAY', "UTC_TIMESTAMP() - INTERVAL '1 DAY'"],
            'delete limit' => [
                'DELETE FROM `t_cl` WHERE version_id < 3 LIMIT 100',
                'DELETE FROM "t_cl" WHERE ctid = ANY (ARRAY(SELECT ctid FROM "t_cl" WHERE version_id < 3 LIMIT 100))',
            ],
            'view with the rights of its reader' => [
                "CREATE\n SQL SECURITY INVOKER\n VIEW v\n AS SELECT 1",
                "CREATE VIEW v WITH (security_invoker = true)\n AS SELECT 1",
            ],
            'view of a dump' => [
                'CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY INVOKER VIEW `v` AS SELECT 1',
                'CREATE VIEW "v" WITH (security_invoker = true) AS SELECT 1',
            ],
            'group_concat' => [
                "SELECT GROUP_CONCAT(id), GROUP_CONCAT(DISTINCT t.a), GROUP_CONCAT(CONCAT(a,'(') ORDER BY b DESC SEPARATOR '; ')",
                "SELECT string_agg((id)::text, ','), string_agg(DISTINCT (t.a)::text, ','), string_agg((CONCAT(a,'('))::text, '; ' ORDER BY b DESC)",
            ],
            'group_concat of sorted distinct values' => [
                'SELECT GROUP_CONCAT(DISTINCT qty ORDER BY qty DESC)',
                "SELECT array_to_string(array_agg(DISTINCT qty ORDER BY qty DESC), ',')",
            ],
            'total as a whole condition' => [
                'SELECT 1 WHERE (a > 0 AND SUM(IF(b = 0, 0, 1))) OR COUNT(*) OR SUM(a) > 1 AND a BETWEEN 1 AND SUM(b) OR IF(a = 1 AND COUNT(*), 1, 0) = 1',
                'SELECT 1 WHERE (a > 0 AND (SUM(IF(b = 0, 0, 1)) <> 0)) OR (COUNT(*) <> 0) OR SUM(a) > 1 AND a BETWEEN 1 AND SUM(b) OR IF(a = 1 AND (COUNT(*) <> 0), 1, 0) = 1',
            ],
            'reserved word as the name of a table' => [
                'SELECT is.code FROM `source` AS `is` WHERE is.enabled = 1 AND this.is.a IS NULL OR 1 IN (order.id)',
                'SELECT "is".code FROM "source" AS "is" WHERE "is".enabled = 1 AND this.is.a IS NULL OR 1 IN ("order".id)',
            ],
            'cast to char' => ["SELECT CAST(f(a, '$.x') AS CHAR), 'as char)'", "SELECT CAST(f(a, '$.x') AS text), 'as char)'"],
            'cast to binary' => ['GROUP BY CAST(images.value AS BINARY)', 'GROUP BY CAST(images.value AS text)'],
            'binary comparison' => ['WHERE (BINARY s.code <> BINARY `i`.`code`)', 'WHERE (s.code::text <> "i"."code"::text)'],
            'insert ignore' => ['INSERT IGNORE INTO t (a) VALUES (?)', 'INSERT INTO t (a) VALUES (?) ON CONFLICT DO NOTHING'],
            'match with a mode' => [
                "MATCH (title, content) AGAINST ('a b' IN BOOLEAN MODE)",
                "(to_tsvector('simple', concat_ws(' ', title, content)) @@ CAST(replace(CAST("
                    . "plainto_tsquery('simple', 'a b') AS text), '&', '|') AS tsquery))",
            ],
        ];
    }

    #[DataProvider('searches')]
    public function testSearchFindsPartOfAValue(string $text, string $condition): void
    {
        $this->assertSame(
            'SELECT * FROM t WHERE (' . $condition . ')',
            (new MysqlSyntax())->toPostgres("SELECT * FROM t WHERE (MATCH(`m`.a,`m`.b) AGAINST($text))")
        );
    }

    public static function searches(): array
    {
        $word = static fn (string $pattern) => "(\"m\".a::text ILIKE $pattern OR \"m\".b::text ILIKE $pattern)";
        return [
            'email as core sends it' => ["'gmail\\_com'", '(' . $word("'%gmail_com%'") . ')'],
            'all words' => ["'John  Smith'", '(' . $word("'%John%'") . ' AND ' . $word("'%Smith%'") . ')'],
            'wildcards are searched as they are' => ["'5%_\\'", '(' . $word("'%5\\%\\_\\\\%'") . ')'],
            'quotes stay quoted' => ["'O''Neil'", '(' . $word("'%O''Neil%'") . ')'],
            'placeholders in the text are not replaced' => ["'\x010\x01'", '(' . $word("'%\x010\x01%'") . ')'],
            'nothing to search' => ["' '", '(FALSE)'],
        ];
    }

    public function testAddressIsSearchedByTheBeginningOfAWord(): void
    {
        $this->assertSame(
            "SELECT 1 FROM t WHERE ((name::text ILIKE '%O''N\\\\%'"
                . " OR to_tsvector('simple', billing_address::text) @@ to_tsquery('simple', '''O''''N\\\\'':*')))",
            (new MysqlSyntax())->toPostgres("SELECT 1 FROM t WHERE MATCH(name,billing_address) AGAINST('O''N\\')")
        );
    }

    public function testLongValuesAreRead(): void
    {
        $value = str_repeat("''\\x", 300000);
        $this->assertSame("SELECT \"a\", '$value'", (new MysqlSyntax())->toPostgres("SELECT `a`, '$value'"));
    }
}
