<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Order lifecycle, atomic SQLite stock reservation, and payment event logging.
 */
final class WS_Orders
{
    public const VALID_STATUSES = [
        'pending',
        'awaiting_payment',
        'authorized',
        'paid',
        'processing',
        'shipped',
        'cancelled',
        'refunded',
    ];

    public const VALID_SHIPPING_METHODS        = ['courier', 'pickup', 'post'];
    public const VALID_PAYMENT_MODES           = ['card', 'sbp', 'tinkoff', 'dolyame'];
    public const FREE_SHIPPING_THRESHOLD_KOPECKS = 1500000; // 15 000 RUB

    /**
     * Unified shipping fee calculation in integer kopecks.
     * - pickup: 0 RUB
     * - courier: 500 RUB (< 15 000 RUB), 0 RUB (>= 15 000 RUB)
     * - post: 390 RUB (< 15 000 RUB), 0 RUB (>= 15 000 RUB)
     */
    public static function calculate_shipping_kopecks(string $method, int $subtotal_kopecks): int
    {
        if ($subtotal_kopecks <= 0) {
            return 0;
        }
        if ($method === 'pickup') {
            return 0;
        }
        if ($method === 'post') {
            return $subtotal_kopecks >= self::FREE_SHIPPING_THRESHOLD_KOPECKS ? 0 : 39000;
        }
        // courier
        return $subtotal_kopecks >= self::FREE_SHIPPING_THRESHOLD_KOPECKS ? 0 : 50000;
    }

    /**
     * Evaluate a promo code against a cart/order subtotal in integer kopecks.
     *
     * @return array{valid: bool, code: string, label: string, discount_kopecks: int, error_code: string, message: string}
     */
    public static function evaluate_promo(string $raw_code, int $subtotal_kopecks): array
    {
        $code = strtoupper(trim($raw_code));
        if ($code === '') {
            return [
                'valid'            => false,
                'code'             => '',
                'label'            => '',
                'discount_kopecks' => 0,
                'error_code'       => 'empty_promo',
                'message'          => 'Please enter a promo code.',
            ];
        }

        if ($code === 'ATELIER10') {
            $discount = (int) round($subtotal_kopecks * 0.10);
            $discount = min($discount, $subtotal_kopecks);
            return [
                'valid'            => true,
                'code'             => 'ATELIER10',
                'label'            => '10% off',
                'discount_kopecks' => $discount,
                'error_code'       => '',
                'message'          => 'Promo code ATELIER10 applied (10% off).',
            ];
        }

        if ($code === 'WELCOME1500') {
            if ($subtotal_kopecks < 1000000) {
                return [
                    'valid'            => false,
                    'code'             => 'WELCOME1500',
                    'label'            => '',
                    'discount_kopecks' => 0,
                    'error_code'       => 'promo_min_not_met',
                    'message'          => 'WELCOME1500 requires a minimum subtotal of 10 000 ₽.',
                ];
            }
            $discount = min(150000, $subtotal_kopecks);
            return [
                'valid'            => true,
                'code'             => 'WELCOME1500',
                'label'            => '1 500 ₽ off',
                'discount_kopecks' => $discount,
                'error_code'       => '',
                'message'          => 'Promo code WELCOME1500 applied (1 500 ₽ off).',
            ];
        }

        return [
            'valid'            => false,
            'code'             => $code,
            'label'            => '',
            'discount_kopecks' => 0,
            'error_code'       => 'invalid_promo',
            'message'          => 'Promo code not recognized.',
        ];
    }

    /**
     * Create an order from the current cart atomically, reserving stock and invoking payment gateway.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|WP_Error
     */
    public static function create_from_cart(string $cart_id, array $payload)
    {
        $cart = WS_Cart::get_cart_data($cart_id);
        if (empty($cart['items'])) {
            return new WP_Error('empty_cart', 'Your shopping bag is empty.', ['status' => 400]);
        }

        $customer_name  = sanitize_text_field((string) ($payload['customer_name'] ?? ''));
        $customer_email = sanitize_email((string) ($payload['customer_email'] ?? ''));
        $customer_phone = preg_replace('/[^0-9+\-\s()]/', '', (string) ($payload['customer_phone'] ?? '')) ?: '';
        $customer_note  = sanitize_textarea_field((string) ($payload['customer_note'] ?? ''));

        if ($customer_name === '' || !is_email($customer_email) || strlen(preg_replace('/\D/', '', $customer_phone) ?: '') < 10) {
            return new WP_Error(
                'invalid_customer',
                'Please provide your full name, a valid email address, and phone number.',
                ['status' => 400]
            );
        }

        $shipping_method = sanitize_key((string) ($payload['shipping_method'] ?? 'courier'));
        if (!in_array($shipping_method, self::VALID_SHIPPING_METHODS, true)) {
            $shipping_method = 'courier';
        }

        $address_raw = $payload['shipping_address'] ?? [];
        if (is_string($address_raw)) {
            $decoded = json_decode($address_raw, true);
            $address_raw = is_array($decoded) ? $decoded : ['street' => $address_raw];
        }
        if (!is_array($address_raw)) {
            $address_raw = [];
        }

        $shipping_address = [
            'city'        => sanitize_text_field((string) ($address_raw['city'] ?? '')),
            'street'      => sanitize_text_field((string) ($address_raw['street'] ?? '')),
            'postal_code' => sanitize_text_field((string) ($address_raw['postal_code'] ?? '')),
            'apartment'   => sanitize_text_field((string) ($address_raw['apartment'] ?? '')),
        ];

        if ($shipping_method !== 'pickup' && ($shipping_address['city'] === '' || $shipping_address['street'] === '')) {
            return new WP_Error(
                'invalid_address',
                'Please provide delivery city and street address.',
                ['status' => 400]
            );
        }

        // Normalize payment_modes (accepts payment_modes array or payment_mode string/array)
        $raw_modes = $payload['payment_modes'] ?? ($payload['payment_mode'] ?? ['card', 'sbp']);
        if (is_string($raw_modes)) {
            $raw_modes = array_map('trim', explode(',', $raw_modes));
        }
        if (!is_array($raw_modes)) {
            $raw_modes = ['card', 'sbp'];
        }
        $payment_modes = array_values(array_unique(array_intersect(
            array_map('strtolower', array_map('strval', $raw_modes)),
            self::VALID_PAYMENT_MODES
        )));
        if (empty($payment_modes)) {
            $payment_modes = ['card', 'sbp'];
        }

        global $wpdb;
        $variants_table    = WS_Schema::table('variants');
        $orders_table      = WS_Schema::table('orders');
        $order_items_table = WS_Schema::table('order_items');

        $in_tx = false;

        try {
            $wpdb->query('START TRANSACTION');
            $in_tx = true;

            // Re-verify live stock inside the write transaction and compute authoritative totals
            $subtotal_kopecks = 0;
            $prepared_items   = [];

            foreach ($cart['items'] as $ci) {
                $vid = (int) $ci['variant_id'];
                $qty = (int) $ci['quantity'];

                $vrow = $wpdb->get_row(
                    $wpdb->prepare("SELECT * FROM {$variants_table} WHERE id = %d LIMIT 1", $vid),
                    ARRAY_A
                );

                if (!is_array($vrow) || ((int) $vrow['is_active']) !== 1) {
                    throw new RuntimeException('Product variant is no longer available.', 409);
                }

                $available = (int) $vrow['stock_qty'] - (int) $vrow['reserved_qty'];
                if ($available < $qty) {
                    throw new RuntimeException(
                        sprintf('Insufficient stock for %s (requested %d, available %d).', $ci['title'], $qty, max(0, $available)),
                        409
                    );
                }

                $unit_price = (int) $vrow['price_kopecks'];
                $line_total = $unit_price * $qty;
                $subtotal_kopecks += $line_total;

                $variant_label = trim(implode(' / ', array_filter([
                    (string) $vrow['color_name'],
                    (string) $vrow['size'],
                ])));

                $prepared_items[] = [
                    'product_id'         => (int) $vrow['product_id'],
                    'variant_id'         => $vid,
                    'sku'                => (string) $vrow['sku'],
                    'title_snapshot'     => (string) $ci['title'],
                    'variant_snapshot'   => $variant_label,
                    'unit_price_kopecks' => $unit_price,
                    'quantity'           => $qty,
                    'line_total_kopecks' => $line_total,
                ];

                // Reserve stock
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$variants_table} SET reserved_qty = reserved_qty + %d, updated_at = %s WHERE id = %d",
                        $qty,
                        gmdate('Y-m-d H:i:s'),
                        $vid
                    )
                );
            }

            $shipping_kopecks = self::calculate_shipping_kopecks($shipping_method, $subtotal_kopecks);
            $discount_kopecks = 0;

            $active_promo = isset($payload['promo_code']) && trim((string) $payload['promo_code']) !== ''
                ? (string) $payload['promo_code']
                : (string) ($cart['promo_code'] ?? '');
            if ($active_promo !== '') {
                $promo_eval = self::evaluate_promo($active_promo, $subtotal_kopecks);
                if ($promo_eval['valid']) {
                    $discount_kopecks = $promo_eval['discount_kopecks'];
                }
            }

            $total_kopecks = max(0, $subtotal_kopecks - $discount_kopecks + $shipping_kopecks);

            $order_number = self::generate_order_number();
            $access_token = bin2hex(random_bytes(24));
            $now          = gmdate('Y-m-d H:i:s');
            $user_id      = function_exists('get_current_user_id') ? (get_current_user_id() ?: null) : null;

            $wpdb->insert($orders_table, [
                'order_number'          => $order_number,
                'access_token'          => $access_token,
                'user_id'               => $user_id,
                'status'                => 'pending',
                'currency'              => 'RUB',
                'subtotal_kopecks'      => $subtotal_kopecks,
                'shipping_kopecks'      => $shipping_kopecks,
                'discount_kopecks'      => $discount_kopecks,
                'total_kopecks'         => $total_kopecks,
                'customer_name'         => $customer_name,
                'customer_email'        => $customer_email,
                'customer_phone'        => $customer_phone,
                'shipping_method'       => $shipping_method,
                'shipping_address_json' => wp_json_encode($shipping_address, JSON_UNESCAPED_UNICODE),
                'customer_note'         => $customer_note,
                'payment_provider'      => 'tochka',
                'payment_mode'          => implode(',', $payment_modes),
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);

            $order_id = (int) $wpdb->insert_id;
            if ($order_id <= 0) {
                throw new RuntimeException('Failed to create order record.', 500);
            }

            foreach ($prepared_items as $item) {
                $item['order_id'] = $order_id;
                $wpdb->insert($order_items_table, $item);
            }

            if ($in_tx) {
                $wpdb->query('COMMIT');
                $in_tx = false;
            }

            if ($discount_kopecks > 0 && $active_promo !== '' && function_exists('update_option')) {
                update_option('ws_order_promo_' . $order_id, strtoupper(trim($active_promo)), false);
            }
        } catch (Throwable $e) {
            if ($in_tx) {
                $wpdb->query('ROLLBACK');
            }
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? (int) $e->getCode() : 500;
            return new WP_Error('checkout_failed', $e->getMessage(), ['status' => $code]);
        }

        // Clear shopper's cart after order is safely persisted
        WS_Cart::clear_cart($cart_id);

        $order = self::get_order_by_id($order_id);
        if ($order === null) {
            return new WP_Error('order_load_failed', 'Order created but could not be loaded.', ['status' => 500]);
        }

        // Invoke payment gateway addon (webstore-tochka-pay)
        $payment_result = apply_filters(
            'webstore_initiate_payment',
            null,
            $order,
            $order['items'],
            $payment_modes
        );

        if (is_wp_error($payment_result)) {
            return $payment_result;
        }

        $operation_id = is_array($payment_result) ? (string) ($payment_result['operation_id'] ?? '') : '';
        $payment_link = is_array($payment_result) ? (string) ($payment_result['payment_link'] ?? '') : '';

        if ($operation_id !== '' || $payment_link !== '') {
            $wpdb->update(
                $orders_table,
                [
                    'status'              => 'awaiting_payment',
                    'tochka_operation_id' => $operation_id ?: null,
                    'tochka_payment_link' => $payment_link ?: null,
                    'updated_at'          => gmdate('Y-m-d H:i:s'),
                ],
                ['id' => $order_id]
            );
            $order['status']              = 'awaiting_payment';
            $order['tochka_operation_id'] = $operation_id;
            $order['tochka_payment_link'] = $payment_link;
        }

        $order_url = add_query_arg([
            'order' => $order['order_number'],
            'token' => $order['access_token'],
        ], home_url('/order-confirmation/'));

        return [
            'order_id'      => $order['id'],
            'order_number'  => $order['order_number'],
            'access_token'  => $order['access_token'],
            'status'        => $order['status'],
            'total_kopecks' => $order['total_kopecks'],
            'currency'      => $order['currency'],
            'operation_id'  => $operation_id,
            'payment_link'  => $payment_link ?: $order_url,
            'order_url'     => $order_url,
        ];
    }

    /**
     * Generate sequential human-readable order number: WS-YYYY-NNNNN.
     */
    private static function generate_order_number(): string
    {
        global $wpdb;
        $table  = WS_Schema::table('orders');
        $year   = gmdate('Y');
        $prefix = 'WS-' . $year . '-';

        $last = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT order_number FROM {$table} WHERE order_number LIKE %s ORDER BY id DESC LIMIT 1",
                $prefix . '%'
            )
        );

        $next_seq = 1;
        if (is_string($last) && preg_match('/^WS-\d{4}-(\d+)$/', $last, $m)) {
            $next_seq = ((int) $m[1]) + 1;
        }

        return sprintf('%s%05d', $prefix, $next_seq);
    }

    public static function get_order_by_id(int $order_id): ?array
    {
        global $wpdb;
        $table = WS_Schema::table('orders');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $order_id),
            ARRAY_A
        );
        return is_array($row) ? self::hydrate_order($row) : null;
    }

    public static function get_order_by_number(string $order_number, ?string $token = null, bool $bypass_token = false): ?array
    {
        global $wpdb;
        $table = WS_Schema::table('orders');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE order_number = %s LIMIT 1", $order_number),
            ARRAY_A
        );

        if (!is_array($row)) {
            return null;
        }

        if (!$bypass_token) {
            if ($token === null || $token === '' || !hash_equals((string) $row['access_token'], $token)) {
                return null;
            }
        }

        return self::hydrate_order($row);
    }

    /**
     * Guest self-service lookup by order_number + case-insensitive customer_email.
     * Never leaks whether an order number exists if the email does not match.
     *
     * @return array<string, mixed>|null
     */
    public static function lookup_by_number_and_email(string $order_number, string $email): ?array
    {
        $clean_num   = strtoupper(trim(sanitize_text_field($order_number)));
        $clean_email = strtolower(trim(sanitize_email($email)));

        if ($clean_num === '' || !is_email($clean_email)) {
            return null;
        }

        global $wpdb;
        $table = WS_Schema::table('orders');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE UPPER(order_number) = %s LIMIT 1", $clean_num),
            ARRAY_A
        );

        if (!is_array($row)) {
            return null;
        }

        $stored_email = strtolower(trim((string) ($row['customer_email'] ?? '')));
        if ($stored_email === '' || !hash_equals($stored_email, $clean_email)) {
            return null;
        }

        $order = self::hydrate_order($row);

        $order_url = add_query_arg([
            'order' => $order['order_number'],
            'token' => $order['access_token'],
        ], home_url('/order-confirmation/'));

        $is_payable = in_array($order['status'], ['pending', 'awaiting_payment'], true);

        $safe = $order;
        unset($safe['access_token']);
        $safe['order_url']       = $order_url;
        $safe['retry_available'] = $is_payable;
        if ($is_payable && !empty($order['tochka_payment_link'])) {
            $safe['payment_link'] = $order['tochka_payment_link'];
        } else {
            $safe['payment_link'] = null;
        }

        return $safe;
    }

    public static function get_order_by_operation_id(string $operation_id): ?array
    {
        global $wpdb;
        $table = WS_Schema::table('orders');
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table} WHERE tochka_operation_id = %s LIMIT 1", $operation_id),
            ARRAY_A
        );
        return is_array($row) ? self::hydrate_order($row) : null;
    }

    /**
     * Mark an order as paid and finalize inventory deduction atomically.
     */
    public static function mark_order_paid(int $order_id, ?string $payment_type = null): bool
    {
        global $wpdb;
        $orders_table      = WS_Schema::table('orders');
        $items_table       = WS_Schema::table('order_items');
        $variants_table    = WS_Schema::table('variants');

        $order = self::get_order_by_id($order_id);
        if ($order === null) {
            return false;
        }

        // Prevent double stock deduction if already paid
        if ($order['status'] === 'paid' || $order['status'] === 'processing' || $order['status'] === 'shipped') {
            return true;
        }

        $in_tx = false;

        try {
            $wpdb->query('START TRANSACTION');
            $in_tx = true;

            $now = gmdate('Y-m-d H:i:s');
            $update_fields = [
                'status'     => 'paid',
                'paid_at'    => $now,
                'updated_at' => $now,
            ];
            if ($payment_type !== null && $payment_type !== '') {
                $update_fields['payment_mode'] = sanitize_text_field($payment_type);
            }

            $wpdb->update($orders_table, $update_fields, ['id' => $order_id]);

            $items = $wpdb->get_results(
                $wpdb->prepare("SELECT variant_id, quantity FROM {$items_table} WHERE order_id = %d", $order_id),
                ARRAY_A
            );

            if (is_array($items)) {
                foreach ($items as $item) {
                    $qty = (int) $item['quantity'];
                    $vid = (int) $item['variant_id'];
                    $wpdb->query(
                        $wpdb->prepare(
                            "UPDATE {$variants_table}
                             SET stock_qty = CASE WHEN stock_qty >= %d THEN stock_qty - %d ELSE 0 END,
                                 reserved_qty = CASE WHEN reserved_qty >= %d THEN reserved_qty - %d ELSE 0 END,
                                 updated_at = %s
                             WHERE id = %d",
                            $qty,
                            $qty,
                            $qty,
                            $qty,
                            $now,
                            $vid
                        )
                    );
                }
            }

            if ($in_tx) {
                $wpdb->query('COMMIT');
                $in_tx = false;
            }
        } catch (Throwable $e) {
            if ($in_tx) {
                $wpdb->query('ROLLBACK');
            }
            error_log('[webstore-core] Failed to mark order paid: ' . $e->getMessage());
            return false;
        }

        do_action('webstore_order_paid', $order_id, $payment_type);
        return true;
    }

    /**
     * Transition order status (e.g. authorized, processing, shipped, cancelled, refunded).
     */
    public static function update_status(int $order_id, string $new_status): bool
    {
        if (!in_array($new_status, self::VALID_STATUSES, true)) {
            return false;
        }

        global $wpdb;
        $orders_table   = WS_Schema::table('orders');
        $items_table    = WS_Schema::table('order_items');
        $variants_table = WS_Schema::table('variants');

        $order = self::get_order_by_id($order_id);
        if ($order === null) {
            return false;
        }

        $now = gmdate('Y-m-d H:i:s');

        // Release reserved stock if cancelling an unpaid order
        if ($new_status === 'cancelled' && in_array($order['status'], ['pending', 'awaiting_payment', 'authorized'], true)) {
            $items = $wpdb->get_results(
                $wpdb->prepare("SELECT variant_id, quantity FROM {$items_table} WHERE order_id = %d", $order_id),
                ARRAY_A
            );
            if (is_array($items)) {
                foreach ($items as $item) {
                    $qty = (int) $item['quantity'];
                    $vid = (int) $item['variant_id'];
                    $wpdb->query(
                        $wpdb->prepare(
                            "UPDATE {$variants_table}
                             SET reserved_qty = CASE WHEN reserved_qty >= %d THEN reserved_qty - %d ELSE 0 END,
                                 updated_at = %s
                             WHERE id = %d",
                            $qty,
                            $qty,
                            $now,
                            $vid
                        )
                    );
                }
            }
        }

        $wpdb->update(
            $orders_table,
            ['status' => $new_status, 'updated_at' => $now],
            ['id' => $order_id]
        );

        return true;
    }

    /**
     * Retry payment for an unpaid order (reuses active link or creates a fresh Tochka link if mode changed).
     *
     * @param string[]|null $payment_modes
     * @return array<string, mixed>|WP_Error
     */
    public static function retry_payment(string $order_number, string $token, ?array $payment_modes = null)
    {
        $order = self::get_order_by_number($order_number, $token, false);
        if ($order === null) {
            return new WP_Error('order_not_found', 'Order not found or invalid access token.', ['status' => 404]);
        }

        if (!in_array($order['status'], ['pending', 'awaiting_payment'], true)) {
            return new WP_Error(
                'order_not_payable',
                sprintf('Order %s cannot be retried (current status: %s).', $order['order_number'], $order['status']),
                ['status' => 409]
            );
        }

        $order_url = add_query_arg([
            'order' => $order['order_number'],
            'token' => $order['access_token'],
        ], home_url('/order-confirmation/'));

        $requested_modes = null;
        if (is_array($payment_modes) && !empty($payment_modes)) {
            $requested_modes = array_values(array_unique(array_intersect(
                array_map('strtolower', array_map('strval', $payment_modes)),
                self::VALID_PAYMENT_MODES
            )));
        }

        $current_modes = array_values(array_filter(array_map('trim', explode(',', (string) $order['payment_mode']))));
        $modes_changed = !empty($requested_modes) && ($requested_modes !== $current_modes);

        if (!$modes_changed && !empty($order['tochka_payment_link']) && !empty($order['tochka_operation_id'])) {
            return [
                'order_id'      => $order['id'],
                'order_number'  => $order['order_number'],
                'status'        => 'awaiting_payment',
                'total_kopecks' => $order['total_kopecks'],
                'currency'      => $order['currency'],
                'operation_id'  => $order['tochka_operation_id'],
                'payment_link'  => $order['tochka_payment_link'],
                'order_url'     => $order_url,
            ];
        }

        $modes = !empty($requested_modes) ? $requested_modes : (!empty($current_modes) ? $current_modes : ['card', 'sbp']);
        $payment_result = apply_filters('webstore_initiate_payment', null, $order, $order['items'], $modes);
        if (is_wp_error($payment_result)) {
            return $payment_result;
        }

        $operation_id = is_array($payment_result) ? (string) ($payment_result['operation_id'] ?? '') : '';
        $payment_link = is_array($payment_result) ? (string) ($payment_result['payment_link'] ?? '') : '';

        global $wpdb;
        $orders_table = WS_Schema::table('orders');
        $wpdb->update(
            $orders_table,
            [
                'status'              => 'awaiting_payment',
                'payment_mode'        => implode(',', $modes),
                'tochka_operation_id' => $operation_id ?: $order['tochka_operation_id'],
                'tochka_payment_link' => $payment_link ?: $order['tochka_payment_link'],
                'updated_at'          => gmdate('Y-m-d H:i:s'),
            ],
            ['id' => (int) $order['id']]
        );

        return [
            'order_id'      => $order['id'],
            'order_number'  => $order['order_number'],
            'status'        => 'awaiting_payment',
            'total_kopecks' => $order['total_kopecks'],
            'currency'      => $order['currency'],
            'operation_id'  => $operation_id ?: (string) $order['tochka_operation_id'],
            'payment_link'  => $payment_link ?: (string) $order['tochka_payment_link'],
            'order_url'     => $order_url,
        ];
    }

    /**
     * Cancel an unpaid order, release reserved_qty atomically, and restore its items + promo into the shopper's cart.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function restore_cart_from_order(string $order_number, string $token, ?string $existing_cart_id = null)
    {
        $order = self::get_order_by_number($order_number, $token, false);
        if ($order === null) {
            return new WP_Error('order_not_found', 'Order not found or invalid access token.', ['status' => 404]);
        }

        if (!in_array($order['status'], ['pending', 'awaiting_payment'], true)) {
            return new WP_Error(
                'order_cannot_restore',
                sprintf('Order %s cannot be restored to bag (current status: %s).', $order['order_number'], $order['status']),
                ['status' => 409]
            );
        }

        // Cancel unpaid order -> atomically releases reserved_qty
        self::update_status((int) $order['id'], 'cancelled');

        $cart_id = ($existing_cart_id !== null && WS_Cart::cart_exists($existing_cart_id))
            ? $existing_cart_id
            : WS_Cart::create_cart();

        foreach ($order['items'] as $item) {
            $vid = (int) $item['variant_id'];
            $qty = max(1, (int) $item['quantity']);
            $variant = WS_Catalog::get_variant_by_id($vid);
            if ($variant === null || !$variant['is_active'] || $variant['available_qty'] <= 0) {
                continue;
            }
            $clamped_qty = min($qty, $variant['available_qty']);
            WS_Cart::add_item($cart_id, $vid, $clamped_qty);
        }

        $saved_promo = function_exists('get_option') ? (string) get_option('ws_order_promo_' . (int) $order['id'], '') : '';
        if ($saved_promo !== '') {
            WS_Cart::apply_promo($cart_id, $saved_promo, (string) $order['shipping_method']);
        }

        WS_Cart::set_cart_cookie($cart_id);
        $cart_data = WS_Cart::get_cart_data($cart_id, (string) $order['shipping_method']);
        $cart_data['restored_order_number'] = $order['order_number'];

        return $cart_data;
    }

    /**
     * Expire unpaid orders older than $ttl_minutes, cancelling them and releasing reserved_qty.
     */
    public static function expire_stale_reservations(int $ttl_minutes = 30): int
    {
        global $wpdb;
        $orders_table = WS_Schema::table('orders');
        $cutoff       = gmdate('Y-m-d H:i:s', time() - max(1, $ttl_minutes) * 60);

        $stale_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT id FROM {$orders_table} WHERE status IN ('pending', 'awaiting_payment') AND created_at < %s ORDER BY id ASC LIMIT 100",
                $cutoff
            )
        );

        if (!is_array($stale_ids) || empty($stale_ids)) {
            return 0;
        }

        $expired = 0;
        foreach ($stale_ids as $oid) {
            if (self::update_status((int) $oid, 'cancelled')) {
                $expired++;
            }
        }

        return $expired;
    }

    /**
     * Refund a paid order via the active payment gateway, log api_refund, mark refunded, and restore stock_qty.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function refund_order(int $order_id)
    {
        $order = self::get_order_by_id($order_id);
        if ($order === null) {
            return new WP_Error('order_not_found', 'Order not found.', ['status' => 404]);
        }

        if (!in_array($order['status'], ['paid', 'processing', 'shipped'], true)) {
            return new WP_Error(
                'order_not_refundable',
                sprintf('Order %s cannot be refunded from status "%s".', $order['order_number'], $order['status']),
                ['status' => 409]
            );
        }

        $refund_result = apply_filters('webstore_refund_payment', null, $order);
        if (is_wp_error($refund_result)) {
            return $refund_result;
        }

        global $wpdb;
        $orders_table   = WS_Schema::table('orders');
        $items_table    = WS_Schema::table('order_items');
        $variants_table = WS_Schema::table('variants');
        $now            = gmdate('Y-m-d H:i:s');

        $wpdb->update(
            $orders_table,
            ['status' => 'refunded', 'updated_at' => $now],
            ['id' => $order_id]
        );

        // Restore stock_qty for refunded items
        $items = $wpdb->get_results(
            $wpdb->prepare("SELECT variant_id, quantity FROM {$items_table} WHERE order_id = %d", $order_id),
            ARRAY_A
        );
        if (is_array($items)) {
            foreach ($items as $item) {
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$variants_table} SET stock_qty = stock_qty + %d, updated_at = %s WHERE id = %d",
                        (int) $item['quantity'],
                        $now,
                        (int) $item['variant_id']
                    )
                );
            }
        }

        return [
            'ok'           => true,
            'order_id'     => $order_id,
            'order_number' => $order['order_number'],
            'status'       => 'refunded',
            'gateway'      => $refund_result,
        ];
    }

    /**
     * Idempotently record a payment event in wp_ws_payment_events.
     * Returns true if newly inserted, false if duplicate (already processed).
     */
    public static function record_payment_event(array $event): bool
    {
        global $wpdb;
        $table = WS_Schema::table('payment_events');

        $event_key = (string) ($event['provider_event_key'] ?? '');
        if ($event_key === '') {
            return false;
        }

        $exists = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$table} WHERE provider_event_key = %s LIMIT 1", $event_key)
        );
        if ($exists) {
            return false;
        }

        $inserted = $wpdb->insert($table, [
            'order_id'           => isset($event['order_id']) ? (int) $event['order_id'] : null,
            'provider'           => (string) ($event['provider'] ?? 'tochka'),
            'provider_event_key' => $event_key,
            'operation_id'       => (string) ($event['operation_id'] ?? ''),
            'event_type'         => (string) ($event['event_type'] ?? 'acquiringInternetPayment'),
            'status'             => (string) ($event['status'] ?? ''),
            'payment_type'       => isset($event['payment_type']) ? (string) $event['payment_type'] : null,
            'amount_kopecks'     => isset($event['amount_kopecks']) ? (int) $event['amount_kopecks'] : null,
            'payload_json'       => is_string($event['payload_json'] ?? null)
                ? $event['payload_json']
                : (wp_json_encode($event['payload_json'] ?? [], JSON_UNESCAPED_UNICODE) ?: '{}'),
            'received_at'        => gmdate('Y-m-d H:i:s'),
        ]);

        return $inserted !== false;
    }

    /**
     * Hydrate order row with items and decoded shipping address.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function hydrate_order(array $row): array
    {
        global $wpdb;
        $items_table  = WS_Schema::table('order_items');
        $events_table = WS_Schema::table('payment_events');
        $order_id     = (int) $row['id'];

        $item_rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$items_table} WHERE order_id = %d ORDER BY id ASC", $order_id),
            ARRAY_A
        );

        $items = [];
        if (is_array($item_rows)) {
            foreach ($item_rows as $ir) {
                $items[] = [
                    'id'                 => (int) $ir['id'],
                    'product_id'         => (int) $ir['product_id'],
                    'variant_id'         => (int) $ir['variant_id'],
                    'sku'                => (string) $ir['sku'],
                    'title_snapshot'     => (string) $ir['title_snapshot'],
                    'variant_snapshot'   => (string) $ir['variant_snapshot'],
                    'unit_price_kopecks' => (int) $ir['unit_price_kopecks'],
                    'quantity'           => (int) $ir['quantity'],
                    'line_total_kopecks' => (int) $ir['line_total_kopecks'],
                ];
            }
        }

        $event_rows = $wpdb->get_results(
            $wpdb->prepare("SELECT id, event_type, status, payment_type, amount_kopecks, received_at FROM {$events_table} WHERE order_id = %d ORDER BY id DESC", $order_id),
            ARRAY_A
        );

        $address = json_decode((string) ($row['shipping_address_json'] ?? '{}'), true);
        if (!is_array($address)) {
            $address = [];
        }

        return [
            'id'                  => $order_id,
            'order_number'        => (string) $row['order_number'],
            'access_token'        => (string) $row['access_token'],
            'status'              => (string) $row['status'],
            'currency'            => (string) $row['currency'],
            'subtotal_kopecks'    => (int) $row['subtotal_kopecks'],
            'shipping_kopecks'    => (int) $row['shipping_kopecks'],
            'discount_kopecks'    => (int) $row['discount_kopecks'],
            'total_kopecks'       => (int) $row['total_kopecks'],
            'customer_name'       => (string) $row['customer_name'],
            'customer_email'      => (string) $row['customer_email'],
            'customer_phone'      => (string) $row['customer_phone'],
            'shipping_method'     => (string) $row['shipping_method'],
            'shipping_address'    => $address,
            'customer_note'       => (string) ($row['customer_note'] ?? ''),
            'payment_provider'    => (string) $row['payment_provider'],
            'payment_mode'        => (string) ($row['payment_mode'] ?? ''),
            'tochka_operation_id' => $row['tochka_operation_id'] !== null ? (string) $row['tochka_operation_id'] : null,
            'tochka_payment_link' => $row['tochka_payment_link'] !== null ? (string) $row['tochka_payment_link'] : null,
            'paid_at'             => $row['paid_at'] !== null ? (string) $row['paid_at'] : null,
            'created_at'          => (string) $row['created_at'],
            'updated_at'          => (string) $row['updated_at'],
            'items'               => $items,
            'payment_events'      => is_array($event_rows) ? $event_rows : [],
        ];
    }
}
