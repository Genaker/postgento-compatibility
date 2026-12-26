<?php

declare(strict_types=1);

// phpcs:disable Magento2.Functions.StaticFunction -- functions without state

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Columns people look records up by. MySQL ignores case there, so they are stored as citext.
 *
 * citext has no length, so the declared type is kept in the column comment for the schema comparison.
 *
 * TODO: other text columns stay case-sensitive in "=" comparisons, unlike on MySQL.
 */
class CaseInsensitiveColumns
{
    private const COLUMNS = [
        'admin_user' => ['email', 'username'],
        'catalog_product_entity' => ['sku'],
        'cms_block' => ['identifier'],
        'cms_page' => ['identifier'],
        'customer_entity' => ['email'],
        'customer_group' => ['customer_group_code'],
        'directory_country_region' => ['code', 'default_name'],
        'directory_country_region_name' => ['name'],
        'inventory_low_stock_notification_configuration' => ['source_code', 'sku'],
        'inventory_reservation' => ['sku', 'source_code'],
        'inventory_shipment_source' => ['source_code'],
        'inventory_source' => ['source_code'],
        'inventory_source_carrier_link' => ['source_code'],
        'inventory_source_item' => ['sku', 'source_code'],
        'inventory_source_stock_link' => ['source_code'],
        'newsletter_subscriber' => ['subscriber_email'],
        'quote' => ['customer_email'],
        'sales_order' => ['customer_email'],
        'salesrule_coupon' => ['code'],
        'url_rewrite' => ['request_path'],
    ];

    /** The indexer of the warehouses creates a table for every stock */
    private const STOCK_INDEX = '/(?:^|_)inventory_stock_\d+(?:_[a-z]+)?$/';

    private const DEFAULT_TYPE = 'varchar(64)';

    /**
     * Whether a column is compared without regard to case
     *
     * @param string $table
     * @param string $column
     * @return bool
     */
    public static function has(string $table, string $column): bool
    {
        return in_array($column, self::COLUMNS[$table] ?? [], true)
            || ($column === 'sku' && preg_match(self::STOCK_INDEX, $table) === 1);
    }

    /**
     * Finds the listed columns that still have to be converted.
     *
     * @return string
     */
    public static function pendingQuery(): string
    {
        return 'SELECT c.relname, a.attname, format_type(a.atttypid, a.atttypmod)'
            . ' FROM pg_attribute a JOIN pg_class c ON c.oid = a.attrelid'
            . " WHERE c.relnamespace = to_regnamespace('public') AND c.relkind = 'r'"
            . " AND a.atttypid = to_regtype('varchar') AND (c.relname, a.attname) IN (" . self::names() . ')';
    }

    /**
     * Whether any listed column still has to be converted, as a part of a SELECT. Runs for every request.
     *
     * @return string
     */
    public static function anyPendingExpression(): string
    {
        return '(EXISTS (SELECT 1 FROM (VALUES ' . self::names() . ') AS listed(table_name, column_name)'
            . " JOIN pg_attribute a ON a.attrelid = to_regclass('public.' || quote_ident(listed.table_name))"
            . ' AND a.attname = listed.column_name::name'
            . " WHERE a.atttypid = to_regtype('varchar') AND NOT a.attisdropped))::integer";
    }

    /**
     * Get the names of the listed columns for SQL
     *
     * @return string
     */
    private static function names(): string
    {
        $names = [];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $names[] = sprintf("('%s', '%s')", $table, $column);
            }
        }
        return implode(', ', $names);
    }

    /**
     * Finds the foreign keys of the listed columns. Both sides of a key need the same type, so for each side there is
     * a row: the statement that drops the key, the one that creates it again, the table, the column, its type and
     * whether it has to be converted.
     *
     * @return string
     */
    public static function foreignKeysQuery(): string
    {
        return "SELECT format('ALTER TABLE %s DROP CONSTRAINT %I', k.conrelid::regclass, k.conname),"
            . " format('ALTER TABLE %s ADD CONSTRAINT %I %s', k.conrelid::regclass, k.conname,"
            . ' pg_get_constraintdef(k.oid)),'
            . ' c.relname, a.attname, format_type(a.atttypid, a.atttypmod),'
            . " (a.atttypid = to_regtype('varchar'))::integer"
            . ' FROM pg_constraint k CROSS JOIN LATERAL unnest(k.conkey, k.confkey) AS pair(own, other)'
            . ' CROSS JOIN LATERAL (VALUES (k.conrelid, pair.own), (k.confrelid, pair.other)) AS side(relation, number)'
            . ' JOIN pg_attribute a ON a.attrelid = side.relation AND a.attnum = side.number'
            . ' JOIN pg_class c ON c.oid = side.relation'
            . " WHERE k.contype = 'f' AND k.connamespace = to_regnamespace('public') AND EXISTS ("
            . 'SELECT 1 FROM (VALUES (k.conrelid, pair.own), (k.confrelid, pair.other)) AS listed(relation, number)'
            . ' JOIN pg_attribute b ON b.attrelid = listed.relation AND b.attnum = listed.number'
            . ' JOIN pg_class t ON t.oid = listed.relation WHERE (t.relname, b.attname) IN (' . self::names() . '))';
    }

    /**
     * Finds the views that read a column: the statement that drops each one and the statement that creates it again.
     *
     * @param string $table
     * @param string $column
     * @return string
     */
    public static function viewsQuery(string $table, string $column): string
    {
        return "SELECT DISTINCT format('DROP VIEW %s', v.oid::regclass), format('CREATE VIEW %s%s AS %s', v.oid::regclass,"
            . " ' WITH (' || array_to_string(v.reloptions, ', ') || ')', rtrim(pg_get_viewdef(v.oid), ';'))"
            . ' FROM pg_depend d JOIN pg_rewrite r ON r.oid = d.objid JOIN pg_class v ON v.oid = r.ev_class'
            . ' JOIN pg_attribute a ON a.attrelid = d.refobjid AND a.attnum = d.refobjsubid'
            . " WHERE d.classid = 'pg_rewrite'::regclass AND v.relkind = 'v'"
            . ' AND d.refobjid = to_regclass(' . PgIdentifier::quoteValue(PgIdentifier::quote($table)) . ')'
            . ' AND a.attname = ' . PgIdentifier::quoteValue($column);
    }

    /**
     * Get the statements that convert a column
     *
     * @param string $table
     * @param string $column
     * @param string $type
     * @return string[]
     */
    public static function convertStatements(string $table, string $column, string $type): array
    {
        $type = str_replace('character varying', 'varchar', $type);
        return [
            sprintf(
                'ALTER TABLE %s ALTER COLUMN %s TYPE citext',
                PgIdentifier::quote($table),
                PgIdentifier::quote($column)
            ),
            sprintf(
                'COMMENT ON COLUMN %s.%s IS %s',
                PgIdentifier::quote($table),
                PgIdentifier::quote($column),
                PgIdentifier::quoteValue($type)
            ),
        ];
    }

    /**
     * The type the column was declared with.
     *
     * @param string|null $comment
     * @return string
     */
    public static function declaredType(?string $comment): string
    {
        return preg_match('/^varchar\(\d+\)$/', (string) $comment) ? $comment : self::DEFAULT_TYPE;
    }
}
