<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Local Tochka Bank Sandbox Simulator (active ONLY when WEBSTORE_TOCHKA_MODE=sandbox).
 * Renders an interactive payment page that signs a REAL RS256 JWT and posts it to the webhook handler.
 */
final class WTP_Sandbox
{
    public static function register(): void
    {
        $cfg = WTP_Client::get_config();
        if ($cfg['mode'] !== 'sandbox') {
            return;
        }

        add_action('rest_api_init', static function (): void {
            register_rest_route('webstore-tochka/v1', '/sandbox-pay/(?P<operation_id>[A-Za-z0-9_\-]+)', [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'permission_callback' => '__return_true',
                    'callback'            => [self::class, 'render_page'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'permission_callback' => '__return_true',
                    'callback'            => [self::class, 'handle_submit'],
                ],
            ]);
        });
    }

    public static function render_page(WP_REST_Request $request)
    {
        $op_id = sanitize_text_field((string) $request->get_param('operation_id'));
        $order = class_exists('WS_Orders') ? WS_Orders::get_order_by_operation_id($op_id) : null;

        if ($order === null) {
            return new WP_REST_Response(['code' => 'operation_not_found', 'message' => 'Sandbox payment operation not found.'], 404);
        }

        $total_formatted = class_exists('WS_Catalog')
            ? WS_Catalog::format_price((int) $order['total_kopecks'], (string) $order['currency'])
            : number_format(((int) $order['total_kopecks']) / 100, 2, '.', ' ') . ' ₽';

        $post_url = rest_url('webstore-tochka/v1/sandbox-pay/' . rawurlencode($op_id));
        $nonce    = hash_hmac('sha256', 'sandbox|' . $op_id, wp_salt('nonce'));

        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Tochka Bank Sandbox — <?php echo esc_html((string) $order['order_number']); ?></title>
  <style>
    :root { --bg: #f6f5f2; --card: #ffffff; --ink: #161616; --muted: #6b6b6b; --line: #e6e2da; --accent: #5e3aee; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", sans-serif; background: var(--bg); color: var(--ink); display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; }
    .card { width: 100%; max-width: 480px; background: var(--card); border: 1px solid var(--line); padding: 36px 32px; }
    .badge { display: inline-block; font-size: 11px; letter-spacing: 0.12em; text-transform: uppercase; padding: 4px 10px; background: #ede9fe; color: #4c1d95; margin-bottom: 16px; }
    h1 { margin: 0 0 8px; font-size: 22px; font-weight: 500; letter-spacing: -0.01em; }
    .sub { margin: 0 0 24px; font-size: 14px; color: var(--muted); }
    .summary { border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); padding: 16px 0; margin-bottom: 24px; }
    .row { display: flex; justify-content: space-between; font-size: 14px; margin: 6px 0; }
    .total { font-size: 20px; font-weight: 600; margin-top: 12px; padding-top: 12px; border-top: 1px dashed var(--line); }
    .actions { display: flex; flex-direction: column; gap: 12px; }
    button { cursor: pointer; width: 100%; padding: 14px 18px; font-size: 14px; font-weight: 500; border: 1px solid var(--ink); transition: opacity 0.15s; }
    button:hover { opacity: 0.88; }
    .btn-card { background: var(--ink); color: #fff; }
    .btn-sbp { background: var(--accent); border-color: var(--accent); color: #fff; }
    .btn-fail { background: transparent; color: var(--muted); border-color: var(--line); }
    .meta { margin-top: 20px; font-size: 12px; color: var(--muted); line-height: 1.5; }
  </style>
</head>
<body>
  <main class="card">
    <span class="badge">Tochka Bank · Local Sandbox</span>
    <h1>Complete Payment</h1>
    <p class="sub">Order <?php echo esc_html((string) $order['order_number']); ?> · <?php echo esc_html((string) $order['customer_email']); ?></p>

    <section class="summary">
      <?php foreach ($order['items'] as $item) : ?>
        <div class="row">
          <span><?php echo esc_html((string) $item['title_snapshot']); ?> × <?php echo esc_html((string) $item['quantity']); ?></span>
          <span><?php echo esc_html(WS_Catalog::format_price((int) $item['line_total_kopecks'], (string) $order['currency'])); ?></span>
        </div>
      <?php endforeach; ?>
      <?php if ((int) ($order['discount_kopecks'] ?? 0) > 0) : ?>
        <div class="row">
          <span>Discount</span>
          <span>−<?php echo esc_html(WS_Catalog::format_price((int) $order['discount_kopecks'], (string) $order['currency'])); ?></span>
        </div>
      <?php endif; ?>
      <?php if ((int) $order['shipping_kopecks'] > 0) : ?>
        <div class="row">
          <span>Delivery</span>
          <span><?php echo esc_html(WS_Catalog::format_price((int) $order['shipping_kopecks'], (string) $order['currency'])); ?></span>
        </div>
      <?php endif; ?>
      <div class="row total">
        <span>Total</span>
        <span><?php echo esc_html($total_formatted); ?></span>
      </div>
    </section>

    <form method="post" action="<?php echo esc_url($post_url); ?>" class="actions">
      <input type="hidden" name="sandbox_sig" value="<?php echo esc_attr($nonce); ?>" />
      <button type="submit" name="sandbox_action" value="approve_card" class="btn-card" data-testid="tochka-pay-card">
        Pay with Bank Card (APPROVED)
      </button>
      <button type="submit" name="sandbox_action" value="approve_sbp" class="btn-sbp" data-testid="tochka-pay-sbp">
        Pay with SBP QR (APPROVED)
      </button>
      <button type="submit" name="sandbox_action" value="fail" class="btn-fail" data-testid="tochka-pay-fail">
        Simulate Payment Failure / Cancel
      </button>
    </form>

    <p class="meta">
      Operation ID: <code><?php echo esc_html($op_id); ?></code><br />
      Clicking Pay signs a real RS256 JWT and dispatches it to <code>/wp-json/webstore-tochka/v1/webhook</code> before redirecting.
    </p>
  </main>
</body>
</html>
        <?php
        exit;
    }

    public static function handle_submit(WP_REST_Request $request)
    {
        $op_id = sanitize_text_field((string) $request->get_param('operation_id'));
        $order = class_exists('WS_Orders') ? WS_Orders::get_order_by_operation_id($op_id) : null;

        if ($order === null) {
            return new WP_REST_Response(['code' => 'operation_not_found', 'message' => 'Sandbox operation not found.'], 404);
        }

        $sig      = (string) $request->get_param('sandbox_sig');
        $expected = hash_hmac('sha256', 'sandbox|' . $op_id, wp_salt('nonce'));
        if ($sig === '' || !hash_equals($expected, $sig)) {
            return new WP_REST_Response(['code' => 'invalid_signature', 'message' => 'Invalid sandbox form token.'], 403);
        }

        $action = sanitize_key((string) $request->get_param('sandbox_action'));

        $fail_url = add_query_arg([
            'payment_failed' => '1',
            'order'          => $order['order_number'],
            'token'          => $order['access_token'],
        ], home_url('/checkout/'));

        if ($action === 'fail') {
            wp_safe_redirect($fail_url, 303);
            exit;
        }

        $payment_type = ($action === 'approve_sbp') ? 'sbp' : 'card';
        $cfg          = WTP_Client::get_config();
        $keypair      = WTP_Client::get_or_create_sandbox_keypair();

        $jwt_payload = [
            'webhookType'   => 'acquiringInternetPayment',
            'customerCode'  => $cfg['customer_code'],
            'operationId'   => $op_id,
            'paymentLinkId' => (string) $order['order_number'],
            'amount'        => WTP_Client::kopecks_to_rubles((int) $order['total_kopecks']),
            'status'        => 'APPROVED',
            'paymentType'   => $payment_type,
            'maskedPan'     => $payment_type === 'card' ? '220070******1234' : null,
            'cardType'      => $payment_type === 'card' ? 'MIR' : null,
            'iat'           => time(),
        ];

        $signed_jwt = WTP_JWT::sign_rs256($jwt_payload, $keypair['private']);

        // Dispatch through WordPress REST server so the exact webhook endpoint & RS256 verification runs
        $webhook_req = new WP_REST_Request('POST', '/webstore-tochka/v1/webhook');
        $webhook_req->set_header('Content-Type', 'text/plain');
        $webhook_req->set_body($signed_jwt);

        $webhook_res = rest_do_request($webhook_req);
        if ($webhook_res->get_status() !== 200) {
            return new WP_REST_Response([
                'code'           => 'sandbox_webhook_failed',
                'webhook_status' => $webhook_res->get_status(),
                'webhook_data'   => $webhook_res->get_data(),
            ], 500);
        }

        $redirect_url = add_query_arg([
            'order' => $order['order_number'],
            'token' => $order['access_token'],
        ], home_url('/order-confirmation/'));

        wp_safe_redirect($redirect_url, 303);
        exit;
    }
}
