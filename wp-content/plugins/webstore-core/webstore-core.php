<?php
/**
 * Plugin Name: Webstore Core (LightSQL E-Commerce Engine)
 * Description: SQLite-native catalog, variants, signed-cookie carts, atomic orders, REST API, and WP-Admin management.
 * Version: 1.0.0
 * Author: Webstore Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('WEBSTORE_CORE_VERSION', '1.0.0');
define('WEBSTORE_CORE_DIR', plugin_dir_path(__FILE__));

require_once WEBSTORE_CORE_DIR . 'includes/class-ws-schema.php';
require_once WEBSTORE_CORE_DIR . 'includes/class-ws-catalog.php';
require_once WEBSTORE_CORE_DIR . 'includes/class-ws-cart.php';
require_once WEBSTORE_CORE_DIR . 'includes/class-ws-orders.php';
require_once WEBSTORE_CORE_DIR . 'includes/class-ws-rest.php';
require_once WEBSTORE_CORE_DIR . 'includes/class-ws-admin.php';

register_activation_hook(__FILE__, static function (): void {
    WS_Schema::migrate();
    WS_Catalog::register_post_type_and_taxonomies();
    flush_rewrite_rules();
});

add_action('plugins_loaded', static function (): void {
    WS_Schema::maybe_migrate();
}, 5);

WS_Catalog::register();
WS_Rest::register();
if (is_admin()) {
    WS_Admin::register();
}

// -----------------------------------------------------------------------------
// WP-Cron Maintenance: Expire Stale Reservations & Reconcile Pending Payments
// -----------------------------------------------------------------------------

add_filter('cron_schedules', static function (array $schedules): array {
    if (!isset($schedules['ws_every_5_min'])) {
        $schedules['ws_every_5_min'] = [
            'interval' => 300,
            'display'  => 'Every 5 Minutes (Webstore Maintenance)',
        ];
    }
    return $schedules;
});

add_action('init', static function (): void {
    if (function_exists('wp_next_scheduled') && !wp_next_scheduled('webstore_cron_maintenance')) {
        wp_schedule_event(time() + 300, 'ws_every_5_min', 'webstore_cron_maintenance');
    }
});

add_action('webstore_cron_maintenance', static function (): void {
    WS_Orders::expire_stale_reservations(30);
    do_action('webstore_reconcile_payments');
});

// -----------------------------------------------------------------------------
// Theme & Template SSR Helper Functions
// -----------------------------------------------------------------------------

if (!function_exists('ws_get_products')) {
    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    function ws_get_products(array $args = []): array
    {
        return WS_Catalog::query_products($args);
    }
}

if (!function_exists('ws_get_product_by_slug')) {
    function ws_get_product_by_slug(string $slug): ?array
    {
        return WS_Catalog::get_product_by_slug($slug);
    }
}

if (!function_exists('ws_get_product_by_id')) {
    function ws_get_product_by_id(int $post_id): ?array
    {
        return WS_Catalog::get_product_by_id($post_id);
    }
}

if (!function_exists('ws_format_price')) {
    function ws_format_price(int $kopecks, string $currency = 'RUB'): string
    {
        return WS_Catalog::format_price($kopecks, $currency);
    }
}

if (!function_exists('ws_get_current_cart')) {
    /**
     * @return array<string, mixed>
     */
    function ws_get_current_cart(): array
    {
        $cart_id = WS_Cart::resolve_cart_id(null, false);
        return WS_Cart::get_cart_data($cart_id);
    }
}

if (!function_exists('ws_get_order_by_number')) {
    function ws_get_order_by_number(string $order_number, ?string $token = null): ?array
    {
        $is_admin = function_exists('current_user_can') && current_user_can('manage_options');
        return WS_Orders::get_order_by_number($order_number, $token, $is_admin);
    }
}
