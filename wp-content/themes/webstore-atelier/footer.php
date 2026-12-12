<?php
/**
 * Theme Footer — Whisper-quiet Makie-inspired white footer + Cart Drawer + Modals + Lightbox.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$shop_url = ws_atelier_page_url('shop');
$lookbook_url = ws_atelier_page_url('lookbook');
$about_url = ws_atelier_page_url('about');
$client_service_url = ws_atelier_page_url('client-service');
$track_order_url = ws_atelier_page_url('track-order');
$site_name = get_bloginfo('name') ?: 'ATELIER';
$blank_gif = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
?>
</main>

<footer class="ws-footer">
    <div class="ws-footer__inner">
        <div class="ws-footer__left">
            <nav class="ws-footer__nav" aria-label="<?php echo esc_attr(ws_t('Footer navigation', 'Навигация в подвале')); ?>">
                <a href="<?php echo esc_url($shop_url); ?>"><?php echo esc_html(ws_t('Shop', 'Магазин')); ?></a>
                <a href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>"><?php echo esc_html(ws_t('Women', 'Женское')); ?></a>
                <a href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>"><?php echo esc_html(ws_t('Men', 'Мужское')); ?></a>
                <a href="<?php echo esc_url($lookbook_url); ?>"><?php echo esc_html(ws_t('Lookbook', 'Лукбук')); ?></a>
                <a href="<?php echo esc_url($about_url); ?>"><?php echo esc_html(ws_t('About', 'О бренде')); ?></a>
                <a href="<?php echo esc_url($client_service_url); ?>"><?php echo esc_html(ws_t('Client Service', 'Клиентский сервис')); ?></a>
                <a href="<?php echo esc_url($track_order_url); ?>"><?php echo esc_html(ws_t('Track Order', 'Отследить заказ')); ?></a>
            </nav>

            <form class="ws-newsletter" data-ws-newsletter-form novalidate>
                <label class="ws-sr-only" for="ws-newsletter-email"><?php echo esc_html(ws_t('Join our mailing list', 'Подписаться на рассылку')); ?></label>
                <input
                    id="ws-newsletter-email"
                    class="ws-newsletter__input"
                    type="email"
                    name="email"
                    placeholder="<?php echo esc_attr(ws_t('JOIN OUR MAILING LIST', 'ПОДПИСАТЬСЯ НА НОВОСТИ')); ?>"
                    required
                    data-ws-newsletter-input
                >
                <button type="submit" class="ws-newsletter__submit" data-ws-newsletter-submit>
                    <?php echo esc_html(ws_t('SIGN UP', 'ПОДПИСАТЬСЯ')); ?>
                </button>
            </form>
            <p class="ws-newsletter__note" data-ws-nl-note role="status" aria-live="polite"></p>
        </div>

        <div class="ws-footer__right">
            <p class="ws-footer__payments"><?php echo esc_html(ws_t('TOCHKA BANK · MIR · VISA · SBP · 54-FZ', 'ТОЧКА БАНК · МИР · VISA · СБП · 54-ФЗ')); ?></p>
            <p class="ws-footer__contact">
                <a href="mailto:care@atelier-store.ru">care@atelier-store.ru</a>
            </p>
            <p class="ws-footer__copy">
                &copy; <?php echo esc_html((string) gmdate('Y')); ?> <?php echo esc_html($site_name); ?>. <?php echo esc_html(ws_t('All Rights Reserved.', 'Все права защищены.')); ?>
            </p>
        </div>
    </div>
</footer>

<?php get_template_part('template-parts/cart-drawer'); ?>
<?php get_template_part('template-parts/size-guide-modal'); ?>
<?php get_template_part('template-parts/quick-view-modal'); ?>

<div class="ws-modal ws-lightbox" id="ws-lightbox-modal" hidden aria-hidden="true">
    <div class="ws-modal__backdrop" data-ws-modal-close></div>
    <div class="ws-modal__panel ws-lightbox__panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr(ws_t('Zoomed garment view', 'Увеличенный просмотр изделия')); ?>">
        <button type="button" class="ws-close-btn ws-lightbox__close" aria-label="<?php echo esc_attr(ws_t('Close zoom view', 'Закрыть просмотр')); ?>" data-ws-modal-close>&times;</button>
        <button type="button" class="ws-lightbox__nav ws-lightbox__nav--prev" aria-label="<?php echo esc_attr(ws_t('Previous image', 'Предыдущее фото')); ?>" data-ws-lightbox-prev>&#8249;</button>
        <img class="ws-lightbox__img" src="<?php echo esc_attr($blank_gif); ?>" alt="" data-ws-lightbox-img>
        <button type="button" class="ws-lightbox__nav ws-lightbox__nav--next" aria-label="<?php echo esc_attr(ws_t('Next image', 'Следующее фото')); ?>" data-ws-lightbox-next>&#8250;</button>
        <span class="ws-lightbox__counter" data-ws-lightbox-counter></span>
    </div>
</div>

<?php wp_footer(); ?>
</body>
</html>
