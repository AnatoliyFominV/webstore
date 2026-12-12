<?php
/**
 * Template Name: Order Confirmation
 * Displays order status & receipt for /order-confirmation/?order=...&token=...
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();

$order_number = isset($_GET['order']) ? sanitize_text_field((string) wp_unslash($_GET['order'])) : '';
$access_token = isset($_GET['token']) ? sanitize_text_field((string) wp_unslash($_GET['token'])) : '';
$shop_url = ws_atelier_page_url('shop');

$ssr_order = null;
if ($order_number !== '' && $access_token !== '' && function_exists('ws_get_order_by_number')) {
    $found = ws_get_order_by_number($order_number, $access_token);
    if (is_array($found)) {
        $ssr_order = $found;
    }
}
?>
<section
    class="ws-confirmation"
    data-ws-order-confirmation
    data-ws-order-number="<?php echo esc_attr($order_number); ?>"
    data-ws-order-token="<?php echo esc_attr($access_token); ?>"
>
    <div class="ws-container ws-container--narrow">
        <?php if ($order_number === '' || $access_token === '') : ?>
            <div class="ws-confirmation__card">
                <p class="ws-eyebrow"><?php esc_html_e('Order Status', 'webstore-atelier'); ?></p>
                <h1 class="ws-confirmation__title"><?php esc_html_e('Order Reference Missing', 'webstore-atelier'); ?></h1>
                <p class="ws-muted"><?php esc_html_e('Please open this page using the confirmation link sent after checkout.', 'webstore-atelier'); ?></p>
                <a class="ws-btn ws-btn--outline" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Return to Shop', 'webstore-atelier'); ?></a>
            </div>
        <?php else : ?>
            <div class="ws-confirmation__card" data-ws-order-container>
                <?php if ($ssr_order !== null) : ?>
                    <?php
                    $status = (string) ($ssr_order['status'] ?? 'pending');
                    $status_label = strtoupper(str_replace('_', ' ', $status));
                    $is_paid = in_array($status, ['paid', 'authorized', 'processing', 'shipped'], true);
                    ?>
                    <p class="ws-eyebrow"><?php esc_html_e('Order Confirmation', 'webstore-atelier'); ?></p>
                    <h1 class="ws-confirmation__title">
                        <?php echo $is_paid ? esc_html__('Thank you for your order', 'webstore-atelier') : esc_html__('Order Received', 'webstore-atelier'); ?>
                    </h1>

                    <div class="ws-confirmation__meta">
                        <div>
                            <span class="ws-meta-label"><?php esc_html_e('Order Number', 'webstore-atelier'); ?></span>
                            <strong data-ws-order-num-display><?php echo esc_html((string) ($ssr_order['order_number'] ?? $order_number)); ?></strong>
                        </div>
                        <div>
                            <span class="ws-meta-label"><?php esc_html_e('Status', 'webstore-atelier'); ?></span>
                            <span class="ws-status-badge ws-status-badge--<?php echo esc_attr($status); ?>" data-ws-order-status>
                                <?php echo esc_html($status_label); ?>
                            </span>
                        </div>
                        <div>
                            <span class="ws-meta-label"><?php esc_html_e('Total', 'webstore-atelier'); ?></span>
                            <strong><?php echo esc_html(ws_atelier_format_rub((int) ($ssr_order['total_kopecks'] ?? 0))); ?></strong>
                        </div>
                    </div>

                    <?php if (!empty($ssr_order['items']) && is_array($ssr_order['items'])) : ?>
                        <ul class="ws-order-items">
                            <?php foreach ($ssr_order['items'] as $item) : ?>
                                <li class="ws-order-item">
                                    <div>
                                        <span class="ws-order-item__title"><?php echo esc_html((string) ($item['title_snapshot'] ?? $item['title'] ?? '')); ?></span>
                                        <span class="ws-order-item__meta">
                                            <?php echo esc_html((string) ($item['variant_snapshot'] ?? '')); ?>
                                            &times; <?php echo esc_html((string) ($item['quantity'] ?? 1)); ?>
                                        </span>
                                    </div>
                                    <span class="ws-order-item__price">
                                        <?php echo esc_html(ws_atelier_format_rub((int) ($item['line_total_kopecks'] ?? 0))); ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php
                    $sub_k = (int) ($ssr_order['subtotal_kopecks'] ?? 0);
                    $disc_k = (int) ($ssr_order['discount_kopecks'] ?? 0);
                    $ship_k = (int) ($ssr_order['shipping_kopecks'] ?? 0);
                    $tot_k = (int) ($ssr_order['total_kopecks'] ?? 0);
                    $ship_method = (string) ($ssr_order['shipping_method'] ?? 'courier');
                    $addr = is_array($ssr_order['shipping_address'] ?? null) ? $ssr_order['shipping_address'] : [];
                    $addr_parts = array_filter([
                        (string) ($addr['city'] ?? ''),
                        (string) ($addr['street'] ?? ''),
                        !empty($addr['apartment']) ? 'apt. ' . (string) $addr['apartment'] : '',
                        (string) ($addr['postal_code'] ?? ''),
                    ]);
                    ?>
                    <dl class="ws-summary-totals ws-confirmation__totals">
                        <div>
                            <dt><?php esc_html_e('Subtotal', 'webstore-atelier'); ?></dt>
                            <dd><?php echo esc_html(ws_atelier_format_rub($sub_k)); ?></dd>
                        </div>
                        <?php if ($disc_k > 0) : ?>
                            <div class="ws-summary-totals__discount">
                                <dt><?php esc_html_e('Discount', 'webstore-atelier'); ?></dt>
                                <dd>&minus;<?php echo esc_html(ws_atelier_format_rub($disc_k)); ?></dd>
                            </div>
                        <?php endif; ?>
                        <div>
                            <dt><?php echo esc_html(sprintf(__('Shipping (%s)', 'webstore-atelier'), ucfirst($ship_method))); ?></dt>
                            <dd><?php echo $ship_k > 0 ? esc_html(ws_atelier_format_rub($ship_k)) : esc_html__('Complimentary', 'webstore-atelier'); ?></dd>
                        </div>
                        <div class="ws-summary-totals__total">
                            <dt><?php esc_html_e('Total', 'webstore-atelier'); ?></dt>
                            <dd><?php echo esc_html(ws_atelier_format_rub($tot_k)); ?></dd>
                        </div>
                    </dl>

                    <div class="ws-confirmation__details">
                        <p>
                            <strong><?php esc_html_e('Client:', 'webstore-atelier'); ?></strong>
                            <?php echo esc_html((string) ($ssr_order['customer_name'] ?? '')); ?>
                            (<?php echo esc_html((string) ($ssr_order['customer_email'] ?? '')); ?>)
                        </p>
                        <?php if (!empty($addr_parts)) : ?>
                            <p>
                                <strong><?php echo esc_html(ws_t('Delivery:', 'Доставка:')); ?></strong>
                                <?php echo esc_html(implode(', ', $addr_parts)); ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($ssr_order['customer_note'])) : ?>
                            <p data-ws-order-note>
                                <strong><?php echo esc_html(ws_t('Preferences / Note:', 'Пожелания к заказу:')); ?></strong>
                                <?php echo esc_html((string) $ssr_order['customer_note']); ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!$is_paid && !empty($ssr_order['tochka_payment_link'])) : ?>
                            <p class="ws-confirmation__retry">
                                <a class="ws-btn ws-btn--primary" href="<?php echo esc_url((string) $ssr_order['tochka_payment_link']); ?>">
                                    <?php esc_html_e('Complete Payment via Tochka Bank', 'webstore-atelier'); ?>
                                </a>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php else : ?>
                    <p class="ws-eyebrow"><?php esc_html_e('Order Confirmation', 'webstore-atelier'); ?></p>
                    <h1 class="ws-confirmation__title"><?php esc_html_e('Loading your order…', 'webstore-atelier'); ?></h1>
                    <p class="ws-muted"><?php echo esc_html($order_number); ?></p>
                <?php endif; ?>

                <div class="ws-confirmation__actions">
                    <a class="ws-btn ws-btn--outline" href="<?php echo esc_url($shop_url); ?>">
                        <?php echo esc_html(ws_t('Continue Shopping', 'Продолжить покупки')); ?>
                    </a>
                    <a class="ws-text-link" href="<?php echo esc_url(ws_atelier_page_url('track-order')); ?>">
                        <?php echo esc_html(ws_t('Track Another Order', 'Отследить другой заказ')); ?>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
