<?php
/**
 * Template Name: Client Service
 * Two-column warm-stone editorial Client Service & FAQ page.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="ws-service">
    <div class="ws-container">
        <div class="ws-service__grid">
            <aside class="ws-service__sidebar" aria-label="<?php esc_attr_e('Client service sections', 'webstore-atelier'); ?>">
                <p class="ws-eyebrow"><?php esc_html_e('Client Service', 'webstore-atelier'); ?></p>
                <h1 class="ws-service__title"><?php esc_html_e('Assistance & Policies', 'webstore-atelier'); ?></h1>
                <nav class="ws-service__nav">
                    <a href="#shipping"><?php esc_html_e('Shipping & Delivery', 'webstore-atelier'); ?></a>
                    <a href="#returns"><?php esc_html_e('Returns & Exchanges', 'webstore-atelier'); ?></a>
                    <a href="#payment"><?php esc_html_e('Payment & 54-FZ Receipts', 'webstore-atelier'); ?></a>
                    <a href="#care"><?php echo esc_html(ws_t('Garment Care & Mending', 'Уход за изделиями')); ?></a>
                    <a href="#contact"><?php echo esc_html(ws_t('Contact & Showroom', 'Контакты и шоурум')); ?></a>
                    <a href="<?php echo esc_url(ws_atelier_page_url('track-order')); ?>"><?php echo esc_html(ws_t('Track Your Order', 'Отследить заказ')); ?></a>
                </nav>
            </aside>

            <div class="ws-service__content">
                <section id="shipping" class="ws-service__section">
                    <h2 class="ws-service__heading"><?php esc_html_e('Shipping & Delivery', 'webstore-atelier'); ?></h2>
                    <details class="ws-accordion" open>
                        <summary><?php esc_html_e('Courier Delivery (Moscow & St. Petersburg)', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Delivered within 1–2 business days in protective garment tissue. Flat rate 500 ₽, complimentary on orders of 15 000 ₽ or more.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Express Parcel Post (Nationwide)', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Tracked nationwide delivery in 3–6 business days. Flat rate 390 ₽, complimentary on orders of 15 000 ₽ or more.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Atelier Showroom Pickup', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Complimentary collection at our Moscow showroom (ul. Petrovka, 18) Tuesday through Sunday, 11:00–20:00. We notify you by email when your order is pressed and ready.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                </section>

                <section id="returns" class="ws-service__section">
                    <h2 class="ws-service__heading"><?php esc_html_e('Returns & Exchanges', 'webstore-atelier'); ?></h2>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('14-Day Return Window', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Unworn garments with original atelier tags attached may be returned or exchanged within 14 days of delivery. Refunds are issued directly back to your original Tochka Bank payment method within 3–5 business days.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Size Exchanges', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Write to care@atelier-store.ru with your order number and preferred size. We will reserve the replacement size immediately while your parcel returns.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                </section>

                <section id="payment" class="ws-service__section">
                    <h2 class="ws-service__heading"><?php esc_html_e('Payment & 54-FZ Receipts', 'webstore-atelier'); ?></h2>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Accepted Payment Methods (Tochka Bank)', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('All online payments are processed securely through Tochka Bank Acquiring: Mir, Visa, and Mastercard bank cards, SBP QR (Faster Payments System), T-Pay, and Dolyame (4 equal payments).', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Electronic 54-FZ Fiscal Receipts', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('An itemized 54-FZ fiscal receipt matching your exact order total is emailed automatically as soon as payment is confirmed.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Promo Codes', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Enter an eligible promo code (such as ATELIER10 or WELCOME1500) directly inside the Checkout Order Summary before proceeding to payment.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                </section>

                <section id="care" class="ws-service__section">
                    <h2 class="ws-service__heading"><?php esc_html_e('Garment Care & Mending', 'webstore-atelier'); ?></h2>
                    <details class="ws-accordion">
                        <summary><?php esc_html_e('Linen, Wool & Cashmere Care', 'webstore-atelier'); ?></summary>
                        <div class="ws-accordion__body">
                            <p><?php esc_html_e('Wash Belgian linen in cold water on a gentle cycle and line dry in shade. Air merino wool and cashmere between wears; hand wash cold or dry clean sparingly. Complimentary button replacement and seam mending are available at our atelier.', 'webstore-atelier'); ?></p>
                        </div>
                    </details>
                </section>

                <section id="contact" class="ws-service__section">
                    <h2 class="ws-service__heading"><?php esc_html_e('Contact & Showroom', 'webstore-atelier'); ?></h2>
                    <p class="ws-service__contact-line">
                        <?php esc_html_e('Email:', 'webstore-atelier'); ?>
                        <a href="mailto:care@atelier-store.ru">care@atelier-store.ru</a>
                    </p>
                    <p class="ws-service__contact-line">
                        <?php esc_html_e('Showroom: ul. Petrovka, 18, Moscow · Tue–Sun, 11:00–20:00', 'webstore-atelier'); ?>
                    </p>
                </section>
            </div>
        </div>
    </div>
</section>
<?php
get_footer();
