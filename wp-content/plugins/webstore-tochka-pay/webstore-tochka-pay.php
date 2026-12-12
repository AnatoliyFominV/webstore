<?php
/**
 * Plugin Name: Webstore Tochka Bank Payments
 * Description: Tochka Bank Open API (Acquiring v1.0 & SBP) payment gateway with 54-FZ receipts, RS256 JWT webhook verification, and local sandbox simulator.
 * Version: 1.0.0
 * Author: Webstore Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('WEBSTORE_TOCHKA_VERSION', '1.0.0');
define('WEBSTORE_TOCHKA_DIR', plugin_dir_path(__FILE__));

require_once WEBSTORE_TOCHKA_DIR . 'includes/class-wtp-jwt.php';
require_once WEBSTORE_TOCHKA_DIR . 'includes/class-wtp-client.php';
require_once WEBSTORE_TOCHKA_DIR . 'includes/class-wtp-webhook.php';
require_once WEBSTORE_TOCHKA_DIR . 'includes/class-wtp-sandbox.php';

WTP_Webhook::register();
WTP_Sandbox::register();

/**
 * Hook into webstore-core checkout flow to create a Tochka Bank payment link.
 */
add_filter('webstore_initiate_payment', static function ($result, array $order, array $items, array $payment_modes) {
    if ($result !== null) {
        return $result;
    }

    return WTP_Client::create_payment_link($order, $items, $payment_modes);
}, 10, 4);

/**
 * Hook into webstore-core admin refund action.
 */
add_filter('webstore_refund_payment', static function ($result, array $order) {
    if ($result !== null) {
        return $result;
    }

    return WTP_Client::refund_payment($order);
}, 10, 2);

/**
 * Hook into webstore-core periodic maintenance cron to reconcile stuck Tochka payments.
 */
add_action('webstore_reconcile_payments', static function (): void {
    WTP_Client::reconcile_pending_orders();
});
