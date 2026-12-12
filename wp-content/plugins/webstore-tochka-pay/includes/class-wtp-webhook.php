<?php
declare(strict_types=1);

if (!defined('ABSPATH') && !defined('WEBSTORE_STANDALONE_TEST')) {
    exit;
}

/**
 * Tochka Bank acquiringInternetPayment RS256 JWT webhook processor.
 */
final class WTP_Webhook
{
    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route('webstore-tochka/v1', '/webhook', [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'permission_callback' => '__return_true',
                    'callback'            => [self::class, 'handle_rest_request'],
                ],
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'permission_callback' => '__return_true',
                    'callback'            => [self::class, 'handle_readiness_request'],
                ],
            ]);
        });
    }

    /**
     * Pure, testable readiness probe payload for Tochka webhook URL verification (GET/HEAD).
     *
     * @return array{http_status: int, body: array<string, mixed>}
     */
    public static function build_readiness_response(?bool $is_https = null): array
    {
        if ($is_https === null) {
            if (function_exists('webstore_is_https_request')) {
                $is_https = webstore_is_https_request();
            } elseif (function_exists('is_ssl') && is_ssl()) {
                $is_https = true;
            } elseif (function_exists('webstore_detect_https_from_server')) {
                $is_https = webstore_detect_https_from_server($_SERVER);
            } else {
                $proto = isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
                    ? strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]))
                    : '';
                $ssl = isset($_SERVER['HTTP_X_FORWARDED_SSL'])
                    ? strtolower(trim((string) $_SERVER['HTTP_X_FORWARDED_SSL']))
                    : '';
                $https = isset($_SERVER['HTTPS'])
                    ? strtolower(trim((string) $_SERVER['HTTPS']))
                    : '';
                $is_https = (
                    $https === 'on'
                    || $https === '1'
                    || (isset($_SERVER['SERVER_PORT']) && trim((string) $_SERVER['SERVER_PORT']) === '443')
                    || $proto === 'https'
                    || $ssl === 'on'
                    || $ssl === '1'
                );
            }
        }

        return [
            'http_status' => 200,
            'body'        => [
                'ok'           => true,
                'status'       => 'ready',
                'provider'     => 'tochka',
                'webhook_type' => 'acquiringInternetPayment',
                'https'        => $is_https,
            ],
        ];
    }

    public static function handle_readiness_request(): WP_REST_Response
    {
        $result = self::build_readiness_response();
        return new WP_REST_Response($result['body'], (int) $result['http_status']);
    }

    public static function handle_rest_request(WP_REST_Request $request): WP_REST_Response
    {
        $raw_jwt = (string) $request->get_body();
        $cfg     = WTP_Client::get_config();
        $pub_key = WTP_Client::get_webhook_public_key_pem();

        $result = self::process_raw_jwt(
            $raw_jwt,
            $pub_key,
            $cfg['customer_code'],
            static function (string $payment_link_id, string $operation_id): ?array {
                if (!class_exists('WS_Orders')) {
                    return null;
                }
                if ($payment_link_id !== '') {
                    $order = WS_Orders::get_order_by_number($payment_link_id, null, true);
                    if ($order !== null) {
                        return $order;
                    }
                }
                if ($operation_id !== '') {
                    return WS_Orders::get_order_by_operation_id($operation_id);
                }
                return null;
            },
            static function (array $event): bool {
                return class_exists('WS_Orders') ? WS_Orders::record_payment_event($event) : true;
            },
            static function (int $order_id, string $status, ?string $payment_type): bool {
                if (!class_exists('WS_Orders')) {
                    return true;
                }
                if ($status === 'APPROVED') {
                    return WS_Orders::mark_order_paid($order_id, $payment_type);
                }
                if ($status === 'AUTHORIZED') {
                    return WS_Orders::update_status($order_id, 'authorized');
                }
                return true;
            }
        );

        return new WP_REST_Response($result['body'], (int) $result['http_status']);
    }

    /**
     * Pure, testable Tochka webhook verification and state-transition pipeline.
     *
     * @param callable(string, string): ?array $find_order
     * @param callable(array): bool            $record_event  Returns false on duplicate (idempotent).
     * @param callable(int, string, ?string): bool $transition_order
     * @return array{http_status: int, body: array<string, mixed>}
     */
    public static function process_raw_jwt(
        string $raw_jwt,
        string $public_key_pem,
        string $expected_customer_code,
        callable $find_order,
        callable $record_event,
        callable $transition_order
    ): array {
        // 1-3: Strict RS256 JWT verification
        $verified = WTP_JWT::verify_rs256($raw_jwt, $public_key_pem);
        if (empty($verified['ok'])) {
            return [
                'http_status' => (int) ($verified['status'] ?? 401),
                'body'        => [
                    'code'    => (string) ($verified['code'] ?? 'unauthorized'),
                    'message' => (string) ($verified['message'] ?? 'Invalid webhook JWT.'),
                ],
            ];
        }

        $payload = (array) $verified['payload'];

        // 4a: webhookType check
        $webhook_type = (string) ($payload['webhookType'] ?? '');
        if ($webhook_type !== 'acquiringInternetPayment') {
            return [
                'http_status' => 400,
                'body'        => [
                    'code'    => 'invalid_webhook_type',
                    'message' => 'Expected webhookType acquiringInternetPayment.',
                ],
            ];
        }

        // 4b: customerCode check
        $customer_code = (string) ($payload['customerCode'] ?? '');
        if ($expected_customer_code !== '' && !hash_equals($expected_customer_code, $customer_code)) {
            return [
                'http_status' => 403,
                'body'        => [
                    'code'    => 'customer_code_mismatch',
                    'message' => 'Webhook customerCode does not match configured merchant.',
                ],
            ];
        }

        $operation_id    = (string) ($payload['operationId'] ?? '');
        $payment_link_id = (string) ($payload['paymentLinkId'] ?? '');
        $status          = strtoupper((string) ($payload['status'] ?? ''));
        $payment_type    = isset($payload['paymentType']) ? strtolower((string) $payload['paymentType']) : null;

        if ($operation_id === '' || $status === '') {
            return [
                'http_status' => 400,
                'body'        => [
                    'code'    => 'missing_fields',
                    'message' => 'Webhook payload missing operationId or status.',
                ],
            ];
        }

        // 4c: Order lookup
        $order = $find_order($payment_link_id, $operation_id);
        if (!is_array($order)) {
            return [
                'http_status' => 404,
                'body'        => [
                    'code'    => 'order_not_found',
                    'message' => 'Matching order not found.',
                ],
            ];
        }

        // 4d: Amount check (converted to integer kopecks)
        if (!isset($payload['amount']) || !is_numeric($payload['amount'])) {
            return [
                'http_status' => 400,
                'body'        => [
                    'code'    => 'missing_amount',
                    'message' => 'Webhook payload missing numeric amount.',
                ],
            ];
        }

        $webhook_kopecks = (int) round(((float) $payload['amount']) * 100);
        $order_kopecks   = (int) ($order['total_kopecks'] ?? -1);

        if ($webhook_kopecks !== $order_kopecks) {
            error_log(sprintf(
                '[webstore-tochka-pay] ALERT: Amount mismatch for order %s (webhook=%d kopecks, order=%d kopecks)',
                (string) ($order['order_number'] ?? $order['id']),
                $webhook_kopecks,
                $order_kopecks
            ));
            return [
                'http_status' => 422,
                'body'        => [
                    'code'    => 'amount_mismatch',
                    'message' => 'Payment amount does not match order total.',
                ],
            ];
        }

        // 5: Idempotency check via wp_ws_payment_events
        $event_key = $operation_id . ':' . $status;
        $is_new = $record_event([
            'order_id'           => (int) $order['id'],
            'provider'           => 'tochka',
            'provider_event_key' => $event_key,
            'operation_id'       => $operation_id,
            'event_type'         => $webhook_type,
            'status'             => $status,
            'payment_type'       => $payment_type,
            'amount_kopecks'     => $webhook_kopecks,
            'payload_json'       => $payload,
        ]);

        if (!$is_new) {
            return [
                'http_status' => 200,
                'body'        => [
                    'ok'           => true,
                    'idempotent'   => true,
                    'order_number' => (string) ($order['order_number'] ?? ''),
                    'status'       => (string) ($order['status'] ?? ''),
                ],
            ];
        }

        // 6: State transition
        if ($status === 'APPROVED' || $status === 'AUTHORIZED') {
            $transition_order((int) $order['id'], $status, $payment_type);
        }

        return [
            'http_status' => 200,
            'body'        => [
                'ok'           => true,
                'idempotent'   => false,
                'order_number' => (string) ($order['order_number'] ?? ''),
                'new_status'   => $status === 'APPROVED' ? 'paid' : ($status === 'AUTHORIZED' ? 'authorized' : (string) ($order['status'] ?? '')),
            ],
        ];
    }
}
