<?php
/**
 * Template Name: Track Order
 * Warm-stone post-purchase guest order lookup (/track-order/).
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="ws-track" data-ws-track-order>
    <div class="ws-container ws-container--narrow">
        <div class="ws-track__sheet">
            <header class="ws-track__header">
                <p class="ws-eyebrow"><?php echo esc_html(ws_t('Client Service', 'Клиентский сервис')); ?></p>
                <h1 class="ws-track__title"><?php echo esc_html(ws_t('Track Your Order', 'Отследить заказ')); ?></h1>
                <p class="ws-track__desc">
                    <?php echo esc_html(ws_t(
                        'Enter your order number and the email address used at checkout to view live order status, itemized receipt, or retry an awaiting payment.',
                        'Введите номер заказа и email, указанный при оформлении, чтобы проверить статус, квитанцию или завершить оплату.'
                    )); ?>
                </p>
            </header>

            <form class="ws-track__form" data-ws-track-form novalidate>
                <div class="ws-field-row">
                    <div class="ws-field">
                        <label for="ws-track-number"><?php echo esc_html(ws_t('Order Number', 'Номер заказа')); ?> *</label>
                        <input
                            id="ws-track-number"
                            name="order_number"
                            type="text"
                            required
                            placeholder="WS-2026-00001"
                        >
                    </div>
                    <div class="ws-field">
                        <label for="ws-track-email"><?php echo esc_html(ws_t('Email Address', 'Email')); ?> *</label>
                        <input
                            id="ws-track-email"
                            name="email"
                            type="email"
                            required
                            autocomplete="email"
                            placeholder="anna@example.com"
                        >
                    </div>
                </div>

                <div class="ws-alert ws-alert--error" data-ws-track-error hidden role="alert"></div>

                <button type="submit" class="ws-btn ws-btn--primary" data-ws-track-submit>
                    <?php echo esc_html(ws_t('Find Order', 'Найти заказ')); ?>
                </button>
            </form>

            <div class="ws-track__result" data-ws-track-result hidden></div>
        </div>
    </div>
</section>
<?php
get_footer();
