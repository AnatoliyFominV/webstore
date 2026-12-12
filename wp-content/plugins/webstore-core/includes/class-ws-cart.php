<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Signed-cookie + SQLite persistent shopping cart.
 */
final class WS_Cart
{
    public const COOKIE_NAME = 'ws_cart_token';
    private const TTL_SECONDS = 60 * 60 * 24 * 14; // 14 days

    /**
     * Sign a cart ID using HMAC-SHA256.
     */
    public static function sign_token(string $cart_id): string
    {
        $secret = function_exists('wp_salt') ? wp_salt('auth') : 'webstore-cart-secret';
        $sig    = hash_hmac('sha256', $cart_id, $secret);
        return $cart_id . '.' . $sig;
    }

    /**
     * Verify a signed cart token and return the raw cart ID, or null if invalid.
     */
    public static function verify_token(string $token): ?string
    {
        $parts = explode('.', trim($token), 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$cart_id, $sig] = $parts;
        if (!preg_match('/^[a-f0-9]{32}$/', $cart_id)) {
            return null;
        }

        $expected = explode('.', self::sign_token($cart_id), 2)[1];
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        return $cart_id;
    }

    /**
     * Resolve cart token from X-WS-Cart-Token header or ws_cart_token cookie.
     */
    public static function resolve_cart_id(?WP_REST_Request $request = null, bool $create_if_missing = false): ?string
    {
        $raw_token = '';

        if ($request instanceof WP_REST_Request) {
            $header = (string) $request->get_header('X-WS-Cart-Token');
            if ($header !== '') {
                $raw_token = $header;
            }
        }

        if ($raw_token === '' && !empty($_SERVER['HTTP_X_WS_CART_TOKEN'])) {
            $raw_token = (string) $_SERVER['HTTP_X_WS_CART_TOKEN'];
        }

        if ($raw_token === '' && !empty($_COOKIE[self::COOKIE_NAME])) {
            $raw_token = (string) $_COOKIE[self::COOKIE_NAME];
        }

        $cart_id = $raw_token !== '' ? self::verify_token($raw_token) : null;

        if ($cart_id !== null && self::cart_exists($cart_id)) {
            return $cart_id;
        }

        if (!$create_if_missing) {
            return null;
        }

        return self::create_cart();
    }

    /**
     * Create a new SQLite cart row and set the signed cookie.
     */
    public static function create_cart(): string
    {
        global $wpdb;
        $table = WS_Schema::table('carts');

        $cart_id = bin2hex(random_bytes(16));
        $now     = gmdate('Y-m-d H:i:s');
        $expires = gmdate('Y-m-d H:i:s', time() + self::TTL_SECONDS);
        $user_id = function_exists('get_current_user_id') ? (get_current_user_id() ?: null) : null;

        $wpdb->insert($table, [
            'id'         => $cart_id,
            'user_id'    => $user_id,
            'currency'   => 'RUB',
            'promo_code' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'expires_at' => $expires,
        ]);

        self::set_cart_cookie($cart_id);
        return $cart_id;
    }

    public static function set_cart_cookie(string $cart_id): void
    {
        $token = self::sign_token($cart_id);
        $_COOKIE[self::COOKIE_NAME] = $token;

        if (!headers_sent()) {
            $is_https = function_exists('is_ssl') && is_ssl();
            setcookie(self::COOKIE_NAME, $token, [
                'expires'  => time() + self::TTL_SECONDS,
                'path'     => '/',
                'secure'   => $is_https,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    public static function cart_exists(string $cart_id): bool
    {
        global $wpdb;
        $table = WS_Schema::table('carts');
        $found = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE id = %s LIMIT 1", $cart_id)
        );
        return is_string($found) && $found === $cart_id;
    }

    /**
     * Build full serialized cart payload with unified shipping & promo totals.
     *
     * @return array<string, mixed>
     */
    public static function get_cart_data(?string $cart_id, string $shipping_method = 'courier'): array
    {
        $shipping_method = sanitize_key($shipping_method);
        if (!in_array($shipping_method, WS_Orders::VALID_SHIPPING_METHODS, true)) {
            $shipping_method = 'courier';
        }

        $threshold = WS_Orders::FREE_SHIPPING_THRESHOLD_KOPECKS;

        if ($cart_id === null || !self::cart_exists($cart_id)) {
            return [
                'cart_id'                         => null,
                'cart_token'                      => null,
                'currency'                        => 'RUB',
                'item_count'                      => 0,
                'subtotal_kopecks'                => 0,
                'shipping_method'                 => $shipping_method,
                'shipping_kopecks'                => 0,
                'free_shipping_threshold_kopecks' => $threshold,
                'free_shipping_remaining_kopecks' => $threshold,
                'promo_code'                      => null,
                'promo_label'                     => null,
                'discount_kopecks'                => 0,
                'total_kopecks'                   => 0,
                'items'                           => [],
            ];
        }

        global $wpdb;
        $carts_table    = WS_Schema::table('carts');
        $items_table    = WS_Schema::table('cart_items');
        $variants_table = WS_Schema::table('variants');

        $cart_row = $wpdb->get_row(
            $wpdb->prepare("SELECT promo_code FROM {$carts_table} WHERE id = %s LIMIT 1", $cart_id),
            ARRAY_A
        );
        $stored_promo = is_array($cart_row) && !empty($cart_row['promo_code']) ? (string) $cart_row['promo_code'] : null;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ci.id, ci.variant_id, ci.quantity,
                        v.product_id, v.sku, v.size, v.color_name, v.color_hex,
                        v.price_kopecks, v.stock_qty, v.reserved_qty, v.is_active
                 FROM {$items_table} ci
                 INNER JOIN {$variants_table} v ON v.id = ci.variant_id
                 WHERE ci.cart_id = %s
                 ORDER BY ci.id ASC",
                $cart_id
            ),
            ARRAY_A
        );

        $items            = [];
        $item_count       = 0;
        $subtotal_kopecks = 0;

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $product_id = (int) $row['product_id'];
                $post       = get_post($product_id);
                if (!$post instanceof WP_Post) {
                    continue;
                }

                $qty         = (int) $row['quantity'];
                $unit_price  = (int) $row['price_kopecks'];
                $line_total  = $unit_price * $qty;
                $available   = max(0, (int) $row['stock_qty'] - (int) $row['reserved_qty']);
                $image       = get_the_post_thumbnail_url($product_id, 'medium')
                    ?: (string) get_post_meta($product_id, '_ws_image_url', true);

                $item_count       += $qty;
                $subtotal_kopecks += $line_total;

                $items[] = [
                    'id'                 => (int) $row['id'],
                    'variant_id'         => (int) $row['variant_id'],
                    'product_id'         => $product_id,
                    'product_slug'       => (string) $post->post_name,
                    'title'              => (string) $post->post_title,
                    'permalink'          => (string) get_permalink($product_id),
                    'sku'                => (string) $row['sku'],
                    'size'               => (string) $row['size'],
                    'color_name'         => (string) $row['color_name'],
                    'color_hex'          => (string) $row['color_hex'],
                    'image'              => $image ?: '',
                    'unit_price_kopecks' => $unit_price,
                    'quantity'           => $qty,
                    'line_total_kopecks' => $line_total,
                    'available_qty'      => $available,
                ];
            }
        }

        $promo_code       = null;
        $promo_label      = null;
        $discount_kopecks = 0;
        if ($stored_promo !== null && $subtotal_kopecks > 0) {
            $eval = WS_Orders::evaluate_promo($stored_promo, $subtotal_kopecks);
            if ($eval['valid']) {
                $promo_code       = $eval['code'];
                $promo_label      = $eval['label'];
                $discount_kopecks = $eval['discount_kopecks'];
            }
        }

        $shipping_kopecks = WS_Orders::calculate_shipping_kopecks($shipping_method, $subtotal_kopecks);
        $total_kopecks    = max(0, $subtotal_kopecks - $discount_kopecks + $shipping_kopecks);
        $remaining        = max(0, $threshold - $subtotal_kopecks);

        return [
            'cart_id'                         => $cart_id,
            'cart_token'                      => self::sign_token($cart_id),
            'currency'                        => 'RUB',
            'item_count'                      => $item_count,
            'subtotal_kopecks'                => $subtotal_kopecks,
            'shipping_method'                 => $shipping_method,
            'shipping_kopecks'                => $shipping_kopecks,
            'free_shipping_threshold_kopecks' => $threshold,
            'free_shipping_remaining_kopecks' => $remaining,
            'promo_code'                      => $promo_code,
            'promo_label'                     => $promo_label,
            'discount_kopecks'                => $discount_kopecks,
            'total_kopecks'                   => $total_kopecks,
            'items'                           => $items,
        ];
    }

    /**
     * Validate and persist a promo code on the active cart.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function apply_promo(string $cart_id, string $code, string $shipping_method = 'courier')
    {
        $cart = self::get_cart_data($cart_id, $shipping_method);
        if (empty($cart['items'])) {
            return new WP_Error('empty_cart', 'Add items to your bag before applying a promo code.', ['status' => 400]);
        }

        $eval = WS_Orders::evaluate_promo($code, (int) $cart['subtotal_kopecks']);
        if (!$eval['valid']) {
            return new WP_Error($eval['error_code'], $eval['message'], ['status' => 400]);
        }

        global $wpdb;
        $carts_table = WS_Schema::table('carts');
        $wpdb->update(
            $carts_table,
            ['promo_code' => $eval['code'], 'updated_at' => gmdate('Y-m-d H:i:s')],
            ['id' => $cart_id]
        );

        return self::get_cart_data($cart_id, $shipping_method);
    }

    /**
     * Remove any active promo code from the cart.
     *
     * @return array<string, mixed>
     */
    public static function remove_promo(string $cart_id, string $shipping_method = 'courier'): array
    {
        global $wpdb;
        $carts_table = WS_Schema::table('carts');
        $wpdb->update(
            $carts_table,
            ['promo_code' => null, 'updated_at' => gmdate('Y-m-d H:i:s')],
            ['id' => $cart_id]
        );

        return self::get_cart_data($cart_id, $shipping_method);
    }

    /**
     * Add a variant to cart (incrementing quantity if already present).
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function add_item(string $cart_id, int $variant_id, int $quantity)
    {
        if ($quantity <= 0) {
            return new WP_Error('invalid_quantity', 'Quantity must be at least 1.', ['status' => 400]);
        }

        $variant = WS_Catalog::get_variant_by_id($variant_id);
        if ($variant === null || !$variant['is_active']) {
            return new WP_Error('variant_not_found', 'Selected product variant is unavailable.', ['status' => 404]);
        }

        global $wpdb;
        $items_table = WS_Schema::table('cart_items');
        $carts_table = WS_Schema::table('carts');

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, quantity FROM {$items_table} WHERE cart_id = %s AND variant_id = %d LIMIT 1",
                $cart_id,
                $variant_id
            ),
            ARRAY_A
        );

        $new_qty = $quantity + (is_array($existing) ? (int) $existing['quantity'] : 0);
        if ($new_qty > $variant['available_qty']) {
            return new WP_Error(
                'insufficient_stock',
                sprintf('Only %d piece(s) left in stock for %s.', $variant['available_qty'], $variant['sku']),
                ['status' => 409, 'available_qty' => $variant['available_qty']]
            );
        }

        $now = gmdate('Y-m-d H:i:s');
        if (is_array($existing)) {
            $wpdb->update(
                $items_table,
                ['quantity' => $new_qty, 'updated_at' => $now],
                ['id' => (int) $existing['id']]
            );
        } else {
            $wpdb->insert($items_table, [
                'cart_id'    => $cart_id,
                'variant_id' => $variant_id,
                'quantity'   => $new_qty,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $wpdb->update($carts_table, ['updated_at' => $now], ['id' => $cart_id]);
        self::set_cart_cookie($cart_id);

        return self::get_cart_data($cart_id);
    }

    /**
     * Update quantity of a specific cart item (quantity <= 0 deletes it).
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function update_item(string $cart_id, int $item_id, int $quantity)
    {
        global $wpdb;
        $items_table = WS_Schema::table('cart_items');
        $carts_table = WS_Schema::table('carts');

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, variant_id FROM {$items_table} WHERE id = %d AND cart_id = %s LIMIT 1",
                $item_id,
                $cart_id
            ),
            ARRAY_A
        );

        if (!is_array($row)) {
            return new WP_Error('cart_item_not_found', 'Cart item not found.', ['status' => 404]);
        }

        if ($quantity <= 0) {
            return self::remove_item($cart_id, $item_id);
        }

        $variant = WS_Catalog::get_variant_by_id((int) $row['variant_id']);
        if ($variant === null || $quantity > $variant['available_qty']) {
            $avail = $variant ? $variant['available_qty'] : 0;
            return new WP_Error(
                'insufficient_stock',
                sprintf('Only %d piece(s) left in stock.', $avail),
                ['status' => 409, 'available_qty' => $avail]
            );
        }

        $now = gmdate('Y-m-d H:i:s');
        $wpdb->update(
            $items_table,
            ['quantity' => $quantity, 'updated_at' => $now],
            ['id' => $item_id, 'cart_id' => $cart_id]
        );
        $wpdb->update($carts_table, ['updated_at' => $now], ['id' => $cart_id]);

        return self::get_cart_data($cart_id);
    }

    /**
     * Remove a specific item from cart.
     *
     * @return array<string, mixed>
     */
    public static function remove_item(string $cart_id, int $item_id): array
    {
        global $wpdb;
        $items_table = WS_Schema::table('cart_items');
        $carts_table = WS_Schema::table('carts');

        $wpdb->delete($items_table, ['id' => $item_id, 'cart_id' => $cart_id]);
        $wpdb->update($carts_table, ['updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $cart_id]);

        return self::get_cart_data($cart_id);
    }

    /**
     * Clear all items and active promo from cart (called after checkout creates order).
     */
    public static function clear_cart(string $cart_id): void
    {
        global $wpdb;
        $items_table = WS_Schema::table('cart_items');
        $carts_table = WS_Schema::table('carts');
        $wpdb->delete($items_table, ['cart_id' => $cart_id]);
        $wpdb->update($carts_table, ['promo_code' => null, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $cart_id]);
    }
}
