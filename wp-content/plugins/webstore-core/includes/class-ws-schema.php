<?php
declare(strict_types=1);

if (!defined('ABSPATH') && !defined('WEBSTORE_STANDALONE_TEST')) {
    exit;
}

/**
 * Manages SQLite custom tables for webstore-core.
 * Supports both WordPress runtime ($wpdb / sqlite-database-integration PDO) and standalone PDO testing.
 */
final class WS_Schema
{
    public const DB_VERSION = '1.2.0';

    /**
     * Return the SQLite-native DDL statements for all webstore tables.
     *
     * @return string[]
     */
    public static function get_ddl_statements(string $prefix = 'wp_'): array
    {
        $p = preg_replace('/[^a-zA-Z0-9_]/', '', $prefix) ?: 'wp_';

        return [
            "CREATE TABLE IF NOT EXISTS {$p}ws_variants (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                sku TEXT NOT NULL UNIQUE,
                size TEXT NOT NULL DEFAULT '',
                color_name TEXT NOT NULL DEFAULT '',
                color_hex TEXT NOT NULL DEFAULT '',
                price_kopecks INTEGER NOT NULL,
                compare_at_kopecks INTEGER DEFAULT NULL,
                stock_qty INTEGER NOT NULL DEFAULT 0,
                reserved_qty INTEGER NOT NULL DEFAULT 0,
                is_active INTEGER NOT NULL DEFAULT 1,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            )",
            "CREATE INDEX IF NOT EXISTS idx_ws_variants_product ON {$p}ws_variants(product_id, is_active)",

            "CREATE TABLE IF NOT EXISTS {$p}ws_carts (
                id TEXT PRIMARY KEY,
                user_id INTEGER DEFAULT NULL,
                currency TEXT NOT NULL DEFAULT 'RUB',
                promo_code TEXT DEFAULT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now')),
                expires_at TEXT NOT NULL
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_cart_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                cart_id TEXT NOT NULL,
                variant_id INTEGER NOT NULL,
                quantity INTEGER NOT NULL CHECK(quantity > 0),
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now')),
                UNIQUE(cart_id, variant_id),
                FOREIGN KEY (cart_id) REFERENCES {$p}ws_carts(id) ON DELETE CASCADE
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_number TEXT NOT NULL UNIQUE,
                access_token TEXT NOT NULL,
                user_id INTEGER DEFAULT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                currency TEXT NOT NULL DEFAULT 'RUB',
                subtotal_kopecks INTEGER NOT NULL,
                shipping_kopecks INTEGER NOT NULL DEFAULT 0,
                discount_kopecks INTEGER NOT NULL DEFAULT 0,
                total_kopecks INTEGER NOT NULL,
                customer_name TEXT NOT NULL,
                customer_email TEXT NOT NULL,
                customer_phone TEXT NOT NULL,
                shipping_method TEXT NOT NULL DEFAULT 'courier',
                shipping_address_json TEXT NOT NULL,
                customer_note TEXT DEFAULT '',
                payment_provider TEXT NOT NULL DEFAULT 'tochka',
                payment_mode TEXT DEFAULT 'card,sbp',
                tochka_operation_id TEXT DEFAULT NULL,
                tochka_payment_link TEXT DEFAULT NULL,
                paid_at TEXT DEFAULT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            )",
            "CREATE INDEX IF NOT EXISTS idx_ws_orders_status ON {$p}ws_orders(status, created_at)",
            "CREATE INDEX IF NOT EXISTS idx_ws_orders_op ON {$p}ws_orders(tochka_operation_id)",

            "CREATE TABLE IF NOT EXISTS {$p}ws_order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                variant_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                title_snapshot TEXT NOT NULL,
                variant_snapshot TEXT NOT NULL,
                unit_price_kopecks INTEGER NOT NULL,
                quantity INTEGER NOT NULL,
                line_total_kopecks INTEGER NOT NULL,
                FOREIGN KEY (order_id) REFERENCES {$p}ws_orders(id) ON DELETE CASCADE
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_payment_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER DEFAULT NULL,
                provider TEXT NOT NULL DEFAULT 'tochka',
                provider_event_key TEXT NOT NULL UNIQUE,
                operation_id TEXT NOT NULL,
                event_type TEXT NOT NULL,
                status TEXT NOT NULL,
                payment_type TEXT DEFAULT NULL,
                amount_kopecks INTEGER DEFAULT NULL,
                payload_json TEXT NOT NULL,
                received_at TEXT NOT NULL DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_restock_alerts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                variant_id INTEGER NOT NULL,
                email TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                notified_at TEXT DEFAULT NULL,
                UNIQUE(variant_id, email)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_subscribers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                locale TEXT NOT NULL DEFAULT 'en',
                created_at TEXT NOT NULL DEFAULT (datetime('now'))
            )",
        ];
    }

    /**
     * Create all custom tables directly on a PDO SQLite connection.
     */
    public static function create_tables_on_pdo(PDO $pdo, string $prefix = 'wp_'): void
    {
        $pdo->exec('PRAGMA foreign_keys = ON');
        foreach (self::get_ddl_statements($prefix) as $sql) {
            $pdo->exec($sql);
        }
    }

    /**
     * Return MySQL-translator-safe DDL statements for WordPress sqlite-database-integration ($wpdb).
     * Executing via $wpdb registers all tables & columns in WP_MySQL_On_SQLite's information_schema.
     *
     * @return string[]
     */
    public static function get_wpdb_ddl_statements(string $prefix = 'wp_'): array
    {
        $p = preg_replace('/[^a-zA-Z0-9_]/', '', $prefix) ?: 'wp_';

        return [
            "CREATE TABLE IF NOT EXISTS {$p}ws_variants (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                product_id BIGINT UNSIGNED NOT NULL,
                sku VARCHAR(128) NOT NULL,
                size VARCHAR(64) NOT NULL DEFAULT '',
                color_name VARCHAR(64) NOT NULL DEFAULT '',
                color_hex VARCHAR(32) NOT NULL DEFAULT '',
                price_kopecks BIGINT NOT NULL,
                compare_at_kopecks BIGINT DEFAULT NULL,
                stock_qty INT NOT NULL DEFAULT 0,
                reserved_qty INT NOT NULL DEFAULT 0,
                is_active TINYINT NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at VARCHAR(32) NOT NULL DEFAULT '',
                updated_at VARCHAR(32) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                UNIQUE KEY uq_ws_variants_sku (sku),
                KEY idx_ws_variants_product (product_id, is_active)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_carts (
                id VARCHAR(64) NOT NULL,
                user_id BIGINT UNSIGNED DEFAULT NULL,
                currency VARCHAR(8) NOT NULL DEFAULT 'RUB',
                promo_code VARCHAR(64) DEFAULT NULL,
                created_at VARCHAR(32) NOT NULL DEFAULT '',
                updated_at VARCHAR(32) NOT NULL DEFAULT '',
                expires_at VARCHAR(32) NOT NULL DEFAULT '',
                PRIMARY KEY (id)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_cart_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                cart_id VARCHAR(64) NOT NULL,
                variant_id BIGINT UNSIGNED NOT NULL,
                quantity INT NOT NULL,
                created_at VARCHAR(32) NOT NULL DEFAULT '',
                updated_at VARCHAR(32) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                UNIQUE KEY uq_ws_cart_variant (cart_id, variant_id)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_orders (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_number VARCHAR(64) NOT NULL,
                access_token VARCHAR(128) NOT NULL,
                user_id BIGINT UNSIGNED DEFAULT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'pending',
                currency VARCHAR(8) NOT NULL DEFAULT 'RUB',
                subtotal_kopecks BIGINT NOT NULL,
                shipping_kopecks BIGINT NOT NULL DEFAULT 0,
                discount_kopecks BIGINT NOT NULL DEFAULT 0,
                total_kopecks BIGINT NOT NULL,
                customer_name VARCHAR(255) NOT NULL,
                customer_email VARCHAR(255) NOT NULL,
                customer_phone VARCHAR(64) NOT NULL,
                shipping_method VARCHAR(32) NOT NULL DEFAULT 'courier',
                shipping_address_json TEXT NOT NULL,
                customer_note TEXT,
                payment_provider VARCHAR(32) NOT NULL DEFAULT 'tochka',
                payment_mode VARCHAR(64) DEFAULT 'card,sbp',
                tochka_operation_id VARCHAR(128) DEFAULT NULL,
                tochka_payment_link TEXT DEFAULT NULL,
                paid_at VARCHAR(32) DEFAULT NULL,
                created_at VARCHAR(32) NOT NULL DEFAULT '',
                updated_at VARCHAR(32) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                UNIQUE KEY uq_ws_orders_number (order_number),
                KEY idx_ws_orders_status (status, created_at),
                KEY idx_ws_orders_op (tochka_operation_id)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_order_items (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                product_id BIGINT UNSIGNED NOT NULL,
                variant_id BIGINT UNSIGNED NOT NULL,
                sku VARCHAR(128) NOT NULL,
                title_snapshot VARCHAR(255) NOT NULL,
                variant_snapshot VARCHAR(255) NOT NULL,
                unit_price_kopecks BIGINT NOT NULL,
                quantity INT NOT NULL,
                line_total_kopecks BIGINT NOT NULL,
                PRIMARY KEY (id),
                KEY idx_ws_order_items_order (order_id)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_payment_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED DEFAULT NULL,
                provider VARCHAR(32) NOT NULL DEFAULT 'tochka',
                provider_event_key VARCHAR(191) NOT NULL,
                operation_id VARCHAR(128) NOT NULL,
                event_type VARCHAR(64) NOT NULL,
                status VARCHAR(32) NOT NULL,
                payment_type VARCHAR(32) DEFAULT NULL,
                amount_kopecks BIGINT DEFAULT NULL,
                payload_json LONGTEXT NOT NULL,
                received_at VARCHAR(32) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                UNIQUE KEY uq_ws_payment_event_key (provider_event_key)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_restock_alerts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                variant_id BIGINT UNSIGNED NOT NULL,
                email VARCHAR(255) NOT NULL,
                created_at VARCHAR(32) NOT NULL DEFAULT '',
                notified_at VARCHAR(32) DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_ws_restock_variant_email (variant_id, email)
            )",

            "CREATE TABLE IF NOT EXISTS {$p}ws_subscribers (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                email VARCHAR(255) NOT NULL,
                locale VARCHAR(8) NOT NULL DEFAULT 'en',
                created_at VARCHAR(32) NOT NULL DEFAULT '',
                PRIMARY KEY (id),
                UNIQUE KEY uq_ws_subscribers_email (email)
            )",
        ];
    }

    /**
     * Run WordPress-integrated migration.
     */
    public static function migrate(): void
    {
        global $wpdb;

        $prefix = isset($wpdb) ? (string) $wpdb->prefix : 'wp_';

        if (isset($wpdb)) {
            foreach (self::get_wpdb_ddl_statements($prefix) as $sql) {
                $wpdb->query($sql);
            }
        } else {
            $pdo = function_exists('webstore_get_sqlite_pdo') ? webstore_get_sqlite_pdo() : null;
            if ($pdo instanceof PDO) {
                self::create_tables_on_pdo($pdo, $prefix);
            }
        }

        if (function_exists('update_option')) {
            update_option('webstore_core_db_version', self::DB_VERSION, true);
        }
    }

    /**
     * Ensure migrations are applied when plugin version advances.
     */
    public static function maybe_migrate(): void
    {
        if (!function_exists('get_option')) {
            return;
        }

        $installed = (string) get_option('webstore_core_db_version', '');
        if ($installed !== self::DB_VERSION) {
            self::migrate();
        }
    }

    /**
     * Helper to get a table name with the active WordPress prefix.
     */
    public static function table(string $suffix): string
    {
        global $wpdb;
        $prefix = isset($wpdb) ? (string) $wpdb->prefix : 'wp_';
        return $prefix . 'ws_' . $suffix;
    }
}
