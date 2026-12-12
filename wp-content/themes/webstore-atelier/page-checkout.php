<?php
/**
 * Template Name: Checkout
 * Single-page checkout with Tochka Bank acquiring & SBP mode selection.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();

$payment_failed = isset($_GET['payment_failed']) && (string) wp_unslash($_GET['payment_failed']) === '1';
$failed_order = isset($_GET['order']) ? sanitize_text_field((string) wp_unslash($_GET['order'])) : '';
$failed_token = isset($_GET['token']) ? sanitize_text_field((string) wp_unslash($_GET['token'])) : '';
$shop_url = ws_atelier_page_url('shop');
?>
<section
    class="ws-checkout"
    data-ws-checkout
    data-ws-failed-order="<?php echo esc_attr($payment_failed ? $failed_order : ''); ?>"
    data-ws-failed-token="<?php echo esc_attr($payment_failed ? $failed_token : ''); ?>"
>
    <div class="ws-container ws-container--narrow">
        <header class="ws-checkout__header">
            <p class="ws-eyebrow"><?php esc_html_e('Atelier Checkout', 'webstore-atelier'); ?></p>
            <h1 class="ws-checkout__title"><?php esc_html_e('Complete Your Order', 'webstore-atelier'); ?></h1>
        </header>

        <?php if ($payment_failed) : ?>
            <div class="ws-recovery-card" data-ws-recovery-card role="alert">
                <p class="ws-eyebrow"><?php esc_html_e('Payment Not Completed', 'webstore-atelier'); ?></p>
                <h2 class="ws-recovery-card__title">
                    <?php
                    if ($failed_order !== '') {
                        echo esc_html(sprintf(__('Order %s is still awaiting payment', 'webstore-atelier'), $failed_order));
                    } else {
                        esc_html_e('Your payment was cancelled or declined', 'webstore-atelier');
                    }
                    ?>
                </h2>
                <p class="ws-recovery-card__desc">
                    <?php esc_html_e('Your pieces are temporarily reserved. You may retry payment immediately via Tochka Bank, or restore your bag to edit items and delivery details.', 'webstore-atelier'); ?>
                </p>
                <?php if ($failed_order !== '' && $failed_token !== '') : ?>
                    <div class="ws-recovery-card__actions">
                        <button type="button" class="ws-btn ws-btn--primary" data-ws-retry-payment>
                            <?php esc_html_e('Retry Payment via Tochka Bank', 'webstore-atelier'); ?>
                        </button>
                        <button type="button" class="ws-btn ws-btn--outline" data-ws-restore-cart>
                            <?php esc_html_e('Restore Bag & Edit Details', 'webstore-atelier'); ?>
                        </button>
                    </div>
                    <p class="ws-recovery-card__feedback" data-ws-recovery-feedback role="status" aria-live="polite"></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="ws-checkout__empty" data-ws-checkout-empty hidden>
            <p><?php esc_html_e('Your shopping bag is empty.', 'webstore-atelier'); ?></p>
            <a class="ws-btn ws-btn--outline" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Return to Shop', 'webstore-atelier'); ?></a>
        </div>

        <div class="ws-checkout__grid" data-ws-checkout-grid>
            <form class="ws-checkout__form" id="ws-checkout-form" data-ws-checkout-form novalidate>
                <fieldset class="ws-fieldset">
                    <legend class="ws-fieldset__legend"><?php esc_html_e('1. Contact Information', 'webstore-atelier'); ?></legend>

                    <div class="ws-field">
                        <label for="ws-customer-name"><?php esc_html_e('Full Name', 'webstore-atelier'); ?> *</label>
                        <input id="ws-customer-name" name="customer_name" type="text" required autocomplete="name" placeholder="Anna Ivanova">
                    </div>

                    <div class="ws-field-row">
                        <div class="ws-field">
                            <label for="ws-customer-email"><?php esc_html_e('Email (for 54-FZ receipt)', 'webstore-atelier'); ?> *</label>
                            <input id="ws-customer-email" name="customer_email" type="email" required autocomplete="email" placeholder="anna@example.com">
                        </div>
                        <div class="ws-field">
                            <label for="ws-customer-phone"><?php esc_html_e('Phone', 'webstore-atelier'); ?> *</label>
                            <input id="ws-customer-phone" name="customer_phone" type="tel" required autocomplete="tel" placeholder="+7 999 123-45-67">
                        </div>
                    </div>
                </fieldset>

                <fieldset class="ws-fieldset">
                    <legend class="ws-fieldset__legend"><?php esc_html_e('2. Delivery Method', 'webstore-atelier'); ?></legend>

                    <div class="ws-radio-cards" role="radiogroup" aria-label="<?php esc_attr_e('Delivery method', 'webstore-atelier'); ?>">
                        <label class="ws-radio-card is-selected">
                            <input type="radio" name="shipping_method" value="courier" checked data-ws-shipping-method>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('Courier Delivery', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('1–2 business days · Moscow & St. Petersburg', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta"><?php esc_html_e('500 ₽ · Free ≥ 15 000 ₽', 'webstore-atelier'); ?></span>
                        </label>

                        <label class="ws-radio-card">
                            <input type="radio" name="shipping_method" value="pickup" data-ws-shipping-method>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('Atelier Pickup', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('Collect in person at our Moscow showroom', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta"><?php esc_html_e('Complimentary', 'webstore-atelier'); ?></span>
                        </label>

                        <label class="ws-radio-card">
                            <input type="radio" name="shipping_method" value="post" data-ws-shipping-method>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('Express Parcel Post', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('3–6 business days across Russia', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta"><?php esc_html_e('390 ₽ · Free ≥ 15 000 ₽', 'webstore-atelier'); ?></span>
                        </label>
                    </div>

                    <div class="ws-address-fields" data-ws-address-fields>
                        <div class="ws-field-row">
                            <div class="ws-field">
                                <label for="ws-city"><?php esc_html_e('City', 'webstore-atelier'); ?> *</label>
                                <input id="ws-city" name="city" type="text" required autocomplete="address-level2" placeholder="Moscow">
                            </div>
                            <div class="ws-field">
                                <label for="ws-postal"><?php esc_html_e('Postal Code', 'webstore-atelier'); ?></label>
                                <input id="ws-postal" name="postal_code" type="text" autocomplete="postal-code" placeholder="101000">
                            </div>
                        </div>

                        <div class="ws-field-row">
                            <div class="ws-field ws-field--wide">
                                <label for="ws-street"><?php esc_html_e('Street & House', 'webstore-atelier'); ?> *</label>
                                <input id="ws-street" name="street" type="text" required autocomplete="street-address" placeholder="ul. Petrovka, 18">
                            </div>
                            <div class="ws-field">
                                <label for="ws-apartment"><?php esc_html_e('Apt / Office', 'webstore-atelier'); ?></label>
                                <input id="ws-apartment" name="apartment" type="text" placeholder="12">
                            </div>
                        </div>
                    </div>

                    <div class="ws-boutique-options">
                        <label class="ws-check-card">
                            <input type="checkbox" name="gift_wrapping" value="1" data-ws-gift-wrap>
                            <span class="ws-check-card__body">
                                <span class="ws-check-card__title"><?php esc_html_e('Complimentary Linen Gift Wrapping', 'webstore-atelier'); ?></span>
                                <span class="ws-check-card__desc"><?php esc_html_e('Wrapped in unbleached linen ribbon with a blank cotton card', 'webstore-atelier'); ?></span>
                            </span>
                        </label>

                        <div class="ws-field ws-gift-note" data-ws-gift-note-wrap hidden>
                            <label for="ws-gift-note"><?php esc_html_e('Gift Card Message (optional)', 'webstore-atelier'); ?></label>
                            <input id="ws-gift-note" name="gift_note" type="text" maxlength="180" placeholder="<?php esc_attr_e('A short handwritten note…', 'webstore-atelier'); ?>">
                        </div>

                        <label class="ws-check-card">
                            <input type="checkbox" name="quiet_confirmation" value="1" checked>
                            <span class="ws-check-card__body">
                                <span class="ws-check-card__title"><?php esc_html_e('Quiet Confirmation — Email / SMS Only', 'webstore-atelier'); ?></span>
                                <span class="ws-check-card__desc"><?php esc_html_e('No confirmation phone call unless courier assistance is needed', 'webstore-atelier'); ?></span>
                            </span>
                        </label>
                    </div>

                    <div class="ws-field">
                        <label for="ws-note"><?php esc_html_e('Order Note (optional)', 'webstore-atelier'); ?></label>
                        <textarea id="ws-note" name="customer_note" rows="2" placeholder="<?php esc_attr_e('Delivery timing or special instructions', 'webstore-atelier'); ?>"></textarea>
                    </div>
                </fieldset>

                <fieldset class="ws-fieldset">
                    <legend class="ws-fieldset__legend"><?php esc_html_e('3. Payment via Tochka Bank', 'webstore-atelier'); ?></legend>
                    <p class="ws-fieldset__hint">
                        <?php esc_html_e('You will be redirected to Tochka Bank’s secure payment page. A 54-FZ fiscal receipt is sent automatically to your email.', 'webstore-atelier'); ?>
                    </p>

                    <div class="ws-radio-cards" role="radiogroup" aria-label="<?php esc_attr_e('Payment method', 'webstore-atelier'); ?>">
                        <label class="ws-radio-card is-selected">
                            <input type="radio" name="payment_mode" value="card" checked data-ws-payment-mode>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('Bank Card', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('Mir, Visa, Mastercard via Tochka Acquiring', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta">CARD</span>
                        </label>

                        <label class="ws-radio-card">
                            <input type="radio" name="payment_mode" value="sbp" data-ws-payment-mode>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('SBP QR (Faster Payments)', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('Instant bank app QR payment (СБП)', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta">СБП</span>
                        </label>

                        <label class="ws-radio-card">
                            <input type="radio" name="payment_mode" value="tinkoff" data-ws-payment-mode>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('T-Pay', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('One-tap payment via T-Bank', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta">T-PAY</span>
                        </label>

                        <label class="ws-radio-card">
                            <input type="radio" name="payment_mode" value="dolyame" data-ws-payment-mode>
                            <span class="ws-radio-card__body">
                                <span class="ws-radio-card__title"><?php esc_html_e('Dolyame', 'webstore-atelier'); ?></span>
                                <span class="ws-radio-card__desc"><?php esc_html_e('Split into 4 equal payments', 'webstore-atelier'); ?></span>
                            </span>
                            <span class="ws-radio-card__meta">4×</span>
                        </label>
                    </div>
                </fieldset>

                <div class="ws-alert ws-alert--error" data-ws-checkout-error hidden role="alert"></div>

                <button type="submit" class="ws-btn ws-btn--primary ws-btn--full" data-ws-checkout-submit>
                    <?php esc_html_e('Pay with Tochka Bank', 'webstore-atelier'); ?>
                </button>
            </form>

            <aside class="ws-checkout__summary" aria-label="<?php esc_attr_e('Order summary', 'webstore-atelier'); ?>">
                <div class="ws-summary-card">
                    <h2 class="ws-summary-card__title"><?php esc_html_e('Order Summary', 'webstore-atelier'); ?></h2>
                    <ul class="ws-summary-items" data-ws-summary-items></ul>

                    <div class="ws-promo-box" data-ws-promo-box>
                        <div class="ws-promo-box__row">
                            <label class="ws-sr-only" for="ws-promo-code"><?php esc_html_e('Promo code', 'webstore-atelier'); ?></label>
                            <input
                                id="ws-promo-code"
                                type="text"
                                class="ws-promo-box__input"
                                placeholder="<?php esc_attr_e('Promo code (e.g. ATELIER10)', 'webstore-atelier'); ?>"
                                autocomplete="off"
                                data-ws-promo-input
                            >
                            <button type="button" class="ws-promo-box__btn" data-ws-promo-apply>
                                <?php esc_html_e('Apply', 'webstore-atelier'); ?>
                            </button>
                            <button type="button" class="ws-promo-box__btn ws-promo-box__btn--remove" data-ws-promo-remove hidden>
                                <?php esc_html_e('Remove', 'webstore-atelier'); ?>
                            </button>
                        </div>
                        <p class="ws-promo-box__feedback" data-ws-promo-feedback role="status" aria-live="polite"></p>
                    </div>

                    <dl class="ws-summary-totals">
                        <div>
                            <dt><?php esc_html_e('Subtotal', 'webstore-atelier'); ?></dt>
                            <dd data-ws-summary-subtotal>0 ₽</dd>
                        </div>
                        <div class="ws-summary-totals__discount" data-ws-summary-discount-row hidden>
                            <dt data-ws-summary-discount-label><?php esc_html_e('Discount', 'webstore-atelier'); ?></dt>
                            <dd data-ws-summary-discount>0 ₽</dd>
                        </div>
                        <div>
                            <dt><?php esc_html_e('Shipping', 'webstore-atelier'); ?></dt>
                            <dd data-ws-summary-shipping>0 ₽</dd>
                        </div>
                        <div class="ws-summary-totals__total">
                            <dt><?php esc_html_e('Total', 'webstore-atelier'); ?></dt>
                            <dd data-ws-summary-total>0 ₽</dd>
                        </div>
                    </dl>
                </div>
            </aside>
        </div>
    </div>
</section>
<?php
get_footer();
