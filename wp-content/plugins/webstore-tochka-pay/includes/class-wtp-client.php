<?php
declare(strict_types=1);

if (!defined('ABSPATH') && !defined('WEBSTORE_STANDALONE_TEST')) {
    exit;
}

/**
 * Tochka Bank Open API (Acquiring v1.0) client & 54-FZ receipt payload builder.
 */
final class WTP_Client
{
    /**
     * Read Tochka Bank configuration from constants / environment variables.
     *
     * @return array<string, string>
     */
    public static function get_config(): array
    {
        $env = static function (string $key, string $default = ''): string {
            if (defined($key)) {
                return (string) constant($key);
            }
            $val = getenv($key);
            if ($val !== false && $val !== '') {
                return (string) $val;
            }
            return $default;
        };

        $mode = strtolower($env('WEBSTORE_TOCHKA_MODE', 'sandbox'));
        if ($mode !== 'production') {
            $mode = 'sandbox';
        }

        return [
            'mode'           => $mode,
            'api_base_url'   => rtrim($env('TOCHKA_API_BASE_URL', 'https://enter.tochka.com/uapi/acquiring/v1.0'), '/'),
            'jwt_token'      => $env('TOCHKA_JWT_TOKEN', ''),
            'customer_code'  => $env('TOCHKA_CUSTOMER_CODE', '300000092'),
            'merchant_id'    => $env('TOCHKA_MERCHANT_ID', ''),
            'public_key_pem' => $env('TOCHKA_WEBHOOK_PUBLIC_KEY', ''),
            'tax_system'     => $env('TOCHKA_TAX_SYSTEM', 'usn_income'),
            'vat_type'       => $env('TOCHKA_VAT_TYPE', 'none'),
            'supplier_name'  => $env('TOCHKA_SUPPLIER_NAME', 'Atelier Webstore'),
            'supplier_phone' => $env('TOCHKA_SUPPLIER_PHONE', '+79990000000'),
        ];
    }

    /**
     * Convert integer kopecks to rubles float (2 decimal places) strictly at the API boundary.
     */
    public static function kopecks_to_rubles(int $kopecks): float
    {
        return round($kopecks / 100, 2);
    }

    /**
     * Build Tochka Bank Acquiring v1.0 payments_with_receipt payload with 54-FZ receipt items.
     *
     * @param array<string, mixed> $order
     * @param array<int, array<string, mixed>> $items
     * @param string[] $payment_modes
     * @param array<string, string>|null $config_override
     * @return array<string, mixed>
     */
    public static function build_receipt_payload(
        array $order,
        array $items,
        array $payment_modes = ['card', 'sbp'],
        ?array $config_override = null
    ): array {
        $cfg = $config_override ?? self::get_config();

        $allowed_modes = ['card', 'sbp', 'tinkoff', 'dolyame'];
        $modes = array_values(array_unique(array_intersect(
            array_map('strtolower', $payment_modes),
            $allowed_modes
        )));
        if (empty($modes)) {
            $modes = ['card', 'sbp'];
        }

        $order_number = (string) ($order['order_number'] ?? '');
        $access_token = (string) ($order['access_token'] ?? '');

        $base_url = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : 'http://127.0.0.1:8080';
        $redirect_url = $base_url . '/order-confirmation/?order=' . rawurlencode($order_number) . '&token=' . rawurlencode($access_token);
        $fail_url     = $base_url . '/checkout/?payment_failed=1&order=' . rawurlencode($order_number) . '&token=' . rawurlencode($access_token);

        $discount_kopecks = max(0, (int) ($order['discount_kopecks'] ?? 0));
        $shipping_kopecks = max(0, (int) ($order['shipping_kopecks'] ?? 0));

        // Compute goods line totals in integer kopecks and distribute any discount
        // proportionally so sum(item.amount * item.quantity) === Data.amount to the exact kopeck.
        $goods_lines = [];
        $goods_subtotal = 0;
        foreach ($items as $item) {
            $title   = (string) ($item['title_snapshot'] ?? 'Item');
            $variant = (string) ($item['variant_snapshot'] ?? '');
            $label   = $variant !== '' ? ($title . ' — ' . $variant) : $title;
            $qty     = max(1, (int) ($item['quantity'] ?? 1));
            $unit    = max(0, (int) ($item['unit_price_kopecks'] ?? 0));
            $line    = isset($item['line_total_kopecks']) ? max(0, (int) $item['line_total_kopecks']) : ($unit * $qty);

            $goods_subtotal += $line;
            $goods_lines[] = [
                'label' => mb_substr($label, 0, 128),
                'qty'   => $qty,
                'line'  => $line,
            ];
        }

        $target_goods_kopecks = max(0, $goods_subtotal - min($discount_kopecks, $goods_subtotal));
        $receipt_items = [];
        $allocated_goods = 0;
        $line_count = count($goods_lines);

        foreach ($goods_lines as $idx => $gl) {
            if ($discount_kopecks > 0 && $goods_subtotal > 0) {
                if ($idx === $line_count - 1) {
                    $discounted_line = max(0, $target_goods_kopecks - $allocated_goods);
                } else {
                    $discounted_line = (int) round(($gl['line'] / $goods_subtotal) * $target_goods_kopecks);
                    $discounted_line = min($discounted_line, max(0, $target_goods_kopecks - $allocated_goods));
                }
                $allocated_goods += $discounted_line;
            } else {
                $discounted_line = $gl['line'];
            }

            $qty = $gl['qty'];
            if ($qty > 1 && ($discounted_line % $qty) !== 0) {
                // Split cleanly so every 54-FZ item has an exact integer-kopeck unit price
                $base_unit = intdiv($discounted_line, $qty);
                $last_unit = $discounted_line - ($base_unit * ($qty - 1));
                $receipt_items[] = [
                    'vatType'       => $cfg['vat_type'] ?? 'none',
                    'name'          => $gl['label'],
                    'amount'        => self::kopecks_to_rubles($base_unit),
                    'quantity'      => $qty - 1,
                    'paymentMethod' => 'full_payment',
                    'paymentObject' => 'goods',
                    'measure'       => 'шт.',
                ];
                $receipt_items[] = [
                    'vatType'       => $cfg['vat_type'] ?? 'none',
                    'name'          => $gl['label'],
                    'amount'        => self::kopecks_to_rubles($last_unit),
                    'quantity'      => 1,
                    'paymentMethod' => 'full_payment',
                    'paymentObject' => 'goods',
                    'measure'       => 'шт.',
                ];
            } else {
                $unit_kopecks = $qty > 0 ? intdiv($discounted_line, $qty) : 0;
                $receipt_items[] = [
                    'vatType'       => $cfg['vat_type'] ?? 'none',
                    'name'          => $gl['label'],
                    'amount'        => self::kopecks_to_rubles($unit_kopecks),
                    'quantity'      => $qty,
                    'paymentMethod' => 'full_payment',
                    'paymentObject' => 'goods',
                    'measure'       => 'шт.',
                ];
            }
        }

        if ($shipping_kopecks > 0) {
            $receipt_items[] = [
                'vatType'       => $cfg['vat_type'] ?? 'none',
                'name'          => 'Delivery (' . (string) ($order['shipping_method'] ?? 'courier') . ')',
                'amount'        => self::kopecks_to_rubles($shipping_kopecks),
                'quantity'      => 1,
                'paymentMethod' => 'full_payment',
                'paymentObject' => 'service',
                'measure'       => 'шт.',
            ];
        }

        return [
            'Data' => [
                'customerCode'    => (string) ($cfg['customer_code'] ?? '300000092'),
                'amount'          => self::kopecks_to_rubles((int) ($order['total_kopecks'] ?? 0)),
                'purpose'         => sprintf('Order #%s — %s', $order_number, $cfg['supplier_name'] ?? 'Atelier Webstore'),
                'redirectUrl'     => $redirect_url,
                'failRedirectUrl' => $fail_url,
                'paymentMode'     => $modes,
                'paymentLinkId'   => $order_number,
                'Client'          => [
                    'name'  => (string) ($order['customer_name'] ?? ''),
                    'email' => (string) ($order['customer_email'] ?? ''),
                    'phone' => (string) ($order['customer_phone'] ?? ''),
                ],
                'Items'           => $receipt_items,
                'Supplier'        => [
                    'taxCode' => (string) ($cfg['tax_system'] ?? 'usn_income'),
                    'phone'   => (string) ($cfg['supplier_phone'] ?? '+79990000000'),
                    'name'    => (string) ($cfg['supplier_name'] ?? 'Atelier Webstore'),
                ],
            ],
        ];
    }

    /**
     * Create a payment link (in sandbox mode: local simulator URL; in production: Tochka UAPI call).
     *
     * @param array<string, mixed> $order
     * @param array<int, array<string, mixed>> $items
     * @param string[] $payment_modes
     * @return array<string, string>|WP_Error
     */
    public static function create_payment_link(array $order, array $items, array $payment_modes = ['card', 'sbp'])
    {
        $cfg     = self::get_config();
        $payload = self::build_receipt_payload($order, $items, $payment_modes, $cfg);

        if ($cfg['mode'] === 'sandbox') {
            $operation_id = 'sbx_' . bin2hex(random_bytes(12));
            $payment_link = rest_url('webstore-tochka/v1/sandbox-pay/' . $operation_id);

            if (class_exists('WS_Orders')) {
                WS_Orders::record_payment_event([
                    'order_id'           => (int) ($order['id'] ?? 0),
                    'provider'           => 'tochka',
                    'provider_event_key' => $operation_id . ':CREATED',
                    'operation_id'       => $operation_id,
                    'event_type'         => 'api_create',
                    'status'             => 'CREATED',
                    'payment_type'       => implode(',', $payment_modes),
                    'amount_kopecks'     => (int) ($order['total_kopecks'] ?? 0),
                    'payload_json'       => $payload,
                ]);
            }

            return [
                'operation_id' => $operation_id,
                'payment_link' => $payment_link,
                'status'       => 'CREATED',
            ];
        }

        // Production Tochka Bank Open API call
        if ($cfg['jwt_token'] === '') {
            return new WP_Error('tochka_config_error', 'TOCHKA_JWT_TOKEN is not configured.', ['status' => 500]);
        }

        $url = $cfg['api_base_url'] . '/payments_with_receipt';
        $response = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $cfg['jwt_token'],
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('tochka_http_error', 'Tochka Bank API request failed: ' . $response->get_error_message(), ['status' => 502]);
        }

        $http_code = (int) wp_remote_retrieve_response_code($response);
        $body      = json_decode((string) wp_remote_retrieve_body($response), true);
        $data      = is_array($body) ? ($body['Data'] ?? $body) : null;

        if ($http_code < 200 || $http_code >= 300 || !is_array($data) || empty($data['operationId']) || empty($data['paymentLink'])) {
            error_log('[webstore-tochka-pay] Create payment error HTTP ' . $http_code . ': ' . wp_remote_retrieve_body($response));
            return new WP_Error('tochka_api_error', 'Tochka Bank declined payment link creation.', ['status' => 502]);
        }

        $operation_id = (string) $data['operationId'];
        $payment_link = (string) $data['paymentLink'];

        if (class_exists('WS_Orders')) {
            WS_Orders::record_payment_event([
                'order_id'           => (int) ($order['id'] ?? 0),
                'provider'           => 'tochka',
                'provider_event_key' => $operation_id . ':CREATED',
                'operation_id'       => $operation_id,
                'event_type'         => 'api_create',
                'status'             => (string) ($data['status'] ?? 'CREATED'),
                'payment_type'       => implode(',', $payment_modes),
                'amount_kopecks'     => (int) ($order['total_kopecks'] ?? 0),
                'payload_json'       => $body,
            ]);
        }

        return [
            'operation_id' => $operation_id,
            'payment_link' => $payment_link,
            'status'       => (string) ($data['status'] ?? 'CREATED'),
        ];
    }

    /**
     * Get the active public key PEM for webhook verification.
     * In production mode, fails closed (returns '') if TOCHKA_WEBHOOK_PUBLIC_KEY is unset.
     */
    public static function get_webhook_public_key_pem(): string
    {
        $cfg = self::get_config();
        if ($cfg['mode'] === 'production') {
            if ($cfg['public_key_pem'] === '') {
                error_log('[webstore-tochka-pay] SECURITY: TOCHKA_WEBHOOK_PUBLIC_KEY is unset in production mode; failing closed.');
                return '';
            }
            return str_replace('\n', "\n", $cfg['public_key_pem']);
        }

        if ($cfg['public_key_pem'] !== '') {
            return str_replace('\n', "\n", $cfg['public_key_pem']);
        }

        $pair = self::get_or_create_sandbox_keypair();
        return $pair['public'];
    }

    /**
     * Get or generate the local sandbox RSA-2048 keypair (stored in wp_options, never in git).
     *
     * @return array{private: string, public: string}
     */
    public static function get_or_create_sandbox_keypair(): array
    {
        if (function_exists('get_option')) {
            $priv = (string) get_option('webstore_tochka_sandbox_privkey', '');
            $pub  = (string) get_option('webstore_tochka_sandbox_pubkey', '');
            if ($priv !== '' && $pub !== '') {
                return ['private' => $priv, 'public' => $pub];
            }

            $pair = WTP_JWT::generate_rsa_keypair();
            update_option('webstore_tochka_sandbox_privkey', $pair['private'], false);
            update_option('webstore_tochka_sandbox_pubkey', $pair['public'], false);
            return $pair;
        }

        return WTP_JWT::generate_rsa_keypair();
    }

    /**
     * Check payment status via Tochka Bank UAPI (GET /payments/{operationId}).
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function get_payment_status(string $operation_id)
    {
        $cfg = self::get_config();
        if ($cfg['mode'] === 'sandbox') {
            $order = class_exists('WS_Orders') ? WS_Orders::get_order_by_operation_id($operation_id) : null;
            $status = ($order && $order['status'] === 'paid') ? 'APPROVED' : 'CREATED';
            return ['operationId' => $operation_id, 'status' => $status];
        }

        if ($cfg['jwt_token'] === '') {
            return new WP_Error('tochka_config_error', 'TOCHKA_JWT_TOKEN is not configured.', ['status' => 500]);
        }

        $url = $cfg['api_base_url'] . '/payments/' . rawurlencode($operation_id);
        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $cfg['jwt_token'],
                'Accept'        => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        return is_array($body) ? ($body['Data'] ?? $body) : [];
    }

    /**
     * Refund a paid order via Tochka Bank (POST /payments/{operationId}/refund) or local sandbox.
     *
     * @param array<string, mixed> $order
     * @return array<string, mixed>|WP_Error
     */
    public static function refund_payment(array $order)
    {
        $cfg          = self::get_config();
        $operation_id = (string) ($order['tochka_operation_id'] ?? '');
        $amount_kop   = (int) ($order['total_kopecks'] ?? 0);
        $amount_rub   = self::kopecks_to_rubles($amount_kop);

        if ($operation_id === '') {
            return new WP_Error('missing_operation_id', 'Order has no Tochka operationId to refund.', ['status' => 400]);
        }

        if ($cfg['mode'] === 'sandbox') {
            $refund_data = [
                'operationId' => $operation_id,
                'status'      => 'REFUNDED',
                'amount'      => $amount_rub,
                'mode'        => 'sandbox',
            ];

            if (class_exists('WS_Orders')) {
                WS_Orders::record_payment_event([
                    'order_id'           => (int) ($order['id'] ?? 0),
                    'provider'           => 'tochka',
                    'provider_event_key' => $operation_id . ':REFUNDED',
                    'operation_id'       => $operation_id,
                    'event_type'         => 'api_refund',
                    'status'             => 'REFUNDED',
                    'payment_type'       => (string) ($order['payment_mode'] ?? 'card'),
                    'amount_kopecks'     => $amount_kop,
                    'payload_json'       => $refund_data,
                ]);
            }

            return $refund_data;
        }

        if ($cfg['jwt_token'] === '') {
            return new WP_Error('tochka_config_error', 'TOCHKA_JWT_TOKEN is not configured.', ['status' => 500]);
        }

        $url = $cfg['api_base_url'] . '/payments/' . rawurlencode($operation_id) . '/refund';
        $response = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $cfg['jwt_token'],
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => wp_json_encode(['Data' => ['amount' => $amount_rub]]),
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('tochka_refund_failed', 'Tochka refund request failed: ' . $response->get_error_message(), ['status' => 502]);
        }

        $http_code = (int) wp_remote_retrieve_response_code($response);
        $body      = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($http_code < 200 || $http_code >= 300) {
            return new WP_Error('tochka_refund_declined', 'Tochka Bank declined refund (HTTP ' . $http_code . ').', ['status' => 502]);
        }

        if (class_exists('WS_Orders')) {
            WS_Orders::record_payment_event([
                'order_id'           => (int) ($order['id'] ?? 0),
                'provider'           => 'tochka',
                'provider_event_key' => $operation_id . ':REFUNDED',
                'operation_id'       => $operation_id,
                'event_type'         => 'api_refund',
                'status'             => 'REFUNDED',
                'payment_type'       => (string) ($order['payment_mode'] ?? 'card'),
                'amount_kopecks'     => $amount_kop,
                'payload_json'       => is_array($body) ? $body : [],
            ]);
        }

        return is_array($body) ? ($body['Data'] ?? $body) : ['status' => 'REFUNDED'];
    }

    /**
     * Fallback reconciliation for orders stuck in awaiting_payment > 2 minutes.
     */
    public static function reconcile_pending_orders(): int
    {
        if (!class_exists('WS_Orders') || !class_exists('WS_Schema')) {
            return 0;
        }
        $cfg = self::get_config();
        if ($cfg['mode'] === 'sandbox') {
            return 0;
        }

        global $wpdb;
        $table  = WS_Schema::table('orders');
        $cutoff = gmdate('Y-m-d H:i:s', time() - 120);
        $rows   = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, tochka_operation_id FROM {$table} WHERE status = 'awaiting_payment' AND tochka_operation_id IS NOT NULL AND created_at < %s LIMIT 25",
                $cutoff
            ),
            ARRAY_A
        );

        $reconciled = 0;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $op_id = (string) ($row['tochka_operation_id'] ?? '');
                if ($op_id === '') {
                    continue;
                }
                $info = self::get_payment_status($op_id);
                if (is_array($info) && strtoupper((string) ($info['status'] ?? '')) === 'APPROVED') {
                    WS_Orders::mark_order_paid((int) $row['id'], isset($info['paymentType']) ? (string) $info['paymentType'] : null);
                    $reconciled++;
                }
            }
        }
        return $reconciled;
    }
}
