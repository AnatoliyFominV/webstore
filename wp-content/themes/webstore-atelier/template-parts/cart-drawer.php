<?php
/**
 * Slide-Over Cart Drawer.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$checkout_url = ws_atelier_page_url('checkout');
$shop_url = ws_atelier_page_url('shop');
?>
<div class="ws-drawer" id="ws-cart-drawer" hidden aria-hidden="true">
    <div class="ws-drawer__backdrop" data-ws-cart-close></div>
    <aside class="ws-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="ws-cart-drawer-title">
        <div class="ws-drawer__header">
            <h2 class="ws-drawer__title" id="ws-cart-drawer-title">
                <?php echo esc_html(ws_t('Shopping Bag', 'Корзина')); ?>
                <span class="ws-drawer__count" data-ws-cart-count-inline>(0)</span>
            </h2>
            <button type="button" class="ws-close-btn" aria-label="<?php esc_attr_e('Close bag', 'webstore-atelier'); ?>" data-ws-cart-close>&times;</button>
        </div>

        <div class="ws-drawer__shipping-bar" data-ws-shipping-progress hidden>
            <p class="ws-drawer__shipping-text" data-ws-shipping-progress-text></p>
            <div class="ws-progress-track" aria-hidden="true">
                <div class="ws-progress-fill" data-ws-shipping-progress-fill style="width: 0%;"></div>
            </div>
        </div>

        <div class="ws-drawer__body" data-ws-cart-body>
            <div class="ws-cart-empty" data-ws-cart-empty>
                <p><?php esc_html_e('Your bag is currently empty.', 'webstore-atelier'); ?></p>
                <a class="ws-btn ws-btn--outline" href="<?php echo esc_url($shop_url); ?>" data-ws-cart-close>
                    <?php esc_html_e('Explore Collection', 'webstore-atelier'); ?>
                </a>
            </div>
            <ul class="ws-cart-items" data-ws-cart-items></ul>
        </div>

        <div class="ws-drawer__footer" data-ws-cart-footer hidden>
            <div class="ws-drawer__subtotal">
                <span><?php esc_html_e('Subtotal', 'webstore-atelier'); ?></span>
                <strong data-ws-cart-subtotal>0 ₽</strong>
            </div>
            <p class="ws-drawer__note">
                <?php esc_html_e('Shipping calculated at checkout. Bank Card & SBP QR via Tochka Bank.', 'webstore-atelier'); ?>
            </p>
            <a class="ws-btn ws-btn--primary ws-btn--full" href="<?php echo esc_url($checkout_url); ?>" data-ws-cart-checkout>
                <?php echo esc_html(ws_t('Proceed to Checkout', 'Оформить заказ')); ?>
            </a>
        </div>
    </aside>
</div>
