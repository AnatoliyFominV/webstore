<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP-Admin UI: Product Variants metabox and Orders management screen.
 */
final class WS_Admin
{
    public static function register(): void
    {
        add_action('add_meta_boxes', [self::class, 'add_variant_metabox']);
        add_action('save_post_ws_product', [self::class, 'save_variant_metabox'], 10, 2);
        add_action('admin_menu', [self::class, 'register_admin_menus']);
        add_action('admin_post_ws_update_order_status', [self::class, 'handle_update_order_status']);
        add_action('admin_post_ws_refund_order', [self::class, 'handle_refund_order']);
    }

    public static function add_variant_metabox(): void
    {
        add_meta_box(
            'ws_product_variants',
            'Product Variants (SKUs, Sizes, Colors, Stock)',
            [self::class, 'render_variant_metabox'],
            'ws_product',
            'normal',
            'high'
        );
    }

    public static function render_variant_metabox(WP_Post $post): void
    {
        wp_nonce_field('ws_save_variants', 'ws_variants_nonce');

        $variants_map = WS_Catalog::get_variants_for_products([(int) $post->ID], false);
        $variants     = $variants_map[(int) $post->ID] ?? [];

        echo '<p class="description">Manage sizes, colors, prices (in RUB), and inventory stored in SQLite <code>wp_ws_variants</code>.</p>';
        echo '<table class="widefat striped" style="margin-top:8px;">';
        echo '<thead><tr>';
        echo '<th>SKU</th><th>Size</th><th>Color Name</th><th>Hex</th><th>Price (RUB)</th><th>Stock</th><th>Reserved</th><th>Active</th>';
        echo '</tr></thead><tbody>';

        foreach ($variants as $idx => $v) {
            $price_rub = number_format(((int) $v['price_kopecks']) / 100, 2, '.', '');
            echo '<tr>';
            echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $idx) . '][sku]" value="' . esc_attr($v['sku']) . '" class="regular-text" style="width:140px;" /></td>';
            echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $idx) . '][size]" value="' . esc_attr($v['size']) . '" style="width:65px;" /></td>';
            echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $idx) . '][color_name]" value="' . esc_attr($v['color_name']) . '" style="width:100px;" /></td>';
            echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $idx) . '][color_hex]" value="' . esc_attr($v['color_hex']) . '" style="width:80px;" /></td>';
            echo '<td><input type="number" step="0.01" min="0" name="ws_variants[' . esc_attr((string) $idx) . '][price_rub]" value="' . esc_attr($price_rub) . '" style="width:95px;" /></td>';
            echo '<td><input type="number" min="0" name="ws_variants[' . esc_attr((string) $idx) . '][stock_qty]" value="' . esc_attr((string) $v['stock_qty']) . '" style="width:70px;" /></td>';
            echo '<td>' . esc_html((string) $v['reserved_qty']) . '</td>';
            echo '<td><input type="checkbox" name="ws_variants[' . esc_attr((string) $idx) . '][is_active]" value="1" ' . checked($v['is_active'], true, false) . ' /></td>';
            echo '</tr>';
        }

        // Blank row for adding a new variant
        $new_idx = count($variants);
        echo '<tr>';
        echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $new_idx) . '][sku]" value="" placeholder="NEW-SKU" style="width:140px;" /></td>';
        echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $new_idx) . '][size]" value="" placeholder="M" style="width:65px;" /></td>';
        echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $new_idx) . '][color_name]" value="" placeholder="Oat" style="width:100px;" /></td>';
        echo '<td><input type="text" name="ws_variants[' . esc_attr((string) $new_idx) . '][color_hex]" value="" placeholder="#DDD3C4" style="width:80px;" /></td>';
        echo '<td><input type="number" step="0.01" min="0" name="ws_variants[' . esc_attr((string) $new_idx) . '][price_rub]" value="" placeholder="14900" style="width:95px;" /></td>';
        echo '<td><input type="number" min="0" name="ws_variants[' . esc_attr((string) $new_idx) . '][stock_qty]" value="0" style="width:70px;" /></td>';
        echo '<td>0</td>';
        echo '<td><input type="checkbox" name="ws_variants[' . esc_attr((string) $new_idx) . '][is_active]" value="1" checked /></td>';
        echo '</tr>';

        echo '</tbody></table>';
    }

    public static function save_variant_metabox(int $post_id, WP_Post $post): void
    {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!isset($_POST['ws_variants_nonce']) || !wp_verify_nonce((string) $_POST['ws_variants_nonce'], 'ws_save_variants')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (empty($_POST['ws_variants']) || !is_array($_POST['ws_variants'])) {
            return;
        }

        $order = 0;
        foreach ($_POST['ws_variants'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $sku = trim(sanitize_text_field((string) ($row['sku'] ?? '')));
            if ($sku === '') {
                continue;
            }
            $price_rub     = (float) ($row['price_rub'] ?? 0);
            $price_kopecks = (int) round($price_rub * 100);

            WS_Catalog::upsert_variant([
                'product_id'    => $post_id,
                'sku'           => $sku,
                'size'          => (string) ($row['size'] ?? ''),
                'color_name'    => (string) ($row['color_name'] ?? ''),
                'color_hex'     => (string) ($row['color_hex'] ?? ''),
                'price_kopecks' => $price_kopecks,
                'stock_qty'     => (int) ($row['stock_qty'] ?? 0),
                'is_active'     => !empty($row['is_active']),
                'sort_order'    => $order++,
            ]);
        }
    }

    public static function register_admin_menus(): void
    {
        add_menu_page(
            'Webstore Orders',
            'Orders',
            'manage_options',
            'ws-orders',
            [self::class, 'render_orders_page'],
            'dashicons-cart',
            26
        );
    }

    public static function handle_update_order_status(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        check_admin_referer('ws_update_order_status');

        $order_id   = (int) ($_POST['order_id'] ?? 0);
        $new_status = sanitize_key((string) ($_POST['status'] ?? ''));

        if ($order_id > 0 && in_array($new_status, WS_Orders::VALID_STATUSES, true)) {
            WS_Orders::update_status($order_id, $new_status);
        }

        wp_safe_redirect(admin_url('admin.php?page=ws-orders&updated=1'));
        exit;
    }

    public static function handle_refund_order(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        check_admin_referer('ws_refund_order');

        $order_id = (int) ($_POST['order_id'] ?? 0);
        if ($order_id > 0) {
            $res = WS_Orders::refund_order($order_id);
            if (is_wp_error($res)) {
                wp_safe_redirect(add_query_arg([
                    'page'         => 'ws-orders',
                    'refund_error' => rawurlencode($res->get_error_message()),
                ], admin_url('admin.php')));
                exit;
            }
        }

        wp_safe_redirect(admin_url('admin.php?page=ws-orders&refunded=1'));
        exit;
    }

    public static function render_orders_page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }

        global $wpdb;
        $table  = WS_Schema::table('orders');
        $filter = isset($_GET['status']) ? sanitize_key((string) $_GET['status']) : '';

        if ($filter !== '' && in_array($filter, WS_Orders::VALID_STATUSES, true)) {
            $rows = $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT 100", $filter),
                ARRAY_A
            );
        } else {
            $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A);
        }

        echo '<div class="wrap">';
        echo '<h1>Webstore Orders</h1>';

        echo '<ul class="subsubsub">';
        echo '<li><a href="' . esc_url(admin_url('admin.php?page=ws-orders')) . '"' . ($filter === '' ? ' class="current"' : '') . '>All</a> | </li>';
        foreach (WS_Orders::VALID_STATUSES as $st) {
            $url = add_query_arg(['page' => 'ws-orders', 'status' => $st], admin_url('admin.php'));
            echo '<li><a href="' . esc_url($url) . '"' . ($filter === $st ? ' class="current"' : '') . '>' . esc_html(ucfirst(str_replace('_', ' ', $st))) . '</a> | </li>';
        }
        echo '</ul><br class="clear" />';

        echo '<table class="widefat striped" style="margin-top:12px;">';
        echo '<thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Status</th><th>Payment</th><th>Total</th><th>Update</th></tr></thead>';
        echo '<tbody>';

        if (!is_array($rows) || empty($rows)) {
            echo '<tr><td colspan="7">No orders found.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $total = WS_Catalog::format_price((int) $r['total_kopecks'], (string) $r['currency']);
                echo '<tr>';
                echo '<td><strong>' . esc_html((string) $r['order_number']) . '</strong><br /><small>' . esc_html((string) ($r['tochka_operation_id'] ?? '')) . '</small></td>';
                echo '<td>' . esc_html((string) $r['created_at']) . '</td>';
                echo '<td>' . esc_html((string) $r['customer_name']) . '<br /><small>' . esc_html((string) $r['customer_email']) . ' · ' . esc_html((string) $r['customer_phone']) . '</small></td>';
                echo '<td><code>' . esc_html((string) $r['status']) . '</code></td>';
                echo '<td>' . esc_html((string) ($r['payment_mode'] ?? 'tochka')) . '</td>';
                echo '<td>' . esc_html($total) . '</td>';
                echo '<td>';
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:flex;gap:6px;align-items:center;">';
                echo '<input type="hidden" name="action" value="ws_update_order_status" />';
                echo '<input type="hidden" name="order_id" value="' . esc_attr((string) $r['id']) . '" />';
                wp_nonce_field('ws_update_order_status');
                echo '<select name="status">';
                foreach (WS_Orders::VALID_STATUSES as $st) {
                    echo '<option value="' . esc_attr($st) . '" ' . selected((string) $r['status'], $st, false) . '>' . esc_html($st) . '</option>';
                }
                echo '</select>';
                echo '<button type="submit" class="button button-small">Save</button>';
                echo '</form>';
                if (in_array((string) $r['status'], ['paid', 'processing', 'shipped'], true) && !empty($r['tochka_operation_id'])) {
                    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:6px;">';
                    echo '<input type="hidden" name="action" value="ws_refund_order" />';
                    echo '<input type="hidden" name="order_id" value="' . esc_attr((string) $r['id']) . '" />';
                    wp_nonce_field('ws_refund_order');
                    echo '<button type="submit" class="button button-small button-link-delete">Refund via Tochka Bank</button>';
                    echo '</form>';
                }
                echo '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
        echo '</div>';
    }
}
