<?php
/**
 * Theme Footer — Whisper-quiet Makie-inspired white footer + Cart Drawer + Size Guide Modal.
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
$site_name = get_bloginfo('name') ?: 'ATELIER';
?>
</main>

<footer class="ws-footer">
    <div class="ws-footer__inner">
        <div class="ws-footer__left">
            <nav class="ws-footer__nav" aria-label="<?php esc_attr_e('Footer navigation', 'webstore-atelier'); ?>">
                <a href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Shop', 'webstore-atelier'); ?></a>
                <a href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>"><?php esc_html_e('Women', 'webstore-atelier'); ?></a>
                <a href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>"><?php esc_html_e('Men', 'webstore-atelier'); ?></a>
                <a href="<?php echo esc_url($lookbook_url); ?>"><?php esc_html_e('Lookbook', 'webstore-atelier'); ?></a>
                <a href="<?php echo esc_url($about_url); ?>"><?php esc_html_e('About', 'webstore-atelier'); ?></a>
                <a href="<?php echo esc_url($client_service_url); ?>"><?php esc_html_e('Client Service', 'webstore-atelier'); ?></a>
            </nav>

            <form class="ws-newsletter" action="#" method="post" onsubmit="event.preventDefault(); this.querySelector('[data-ws-nl-note]').hidden = false;">
                <label class="ws-sr-only" for="ws-newsletter-email"><?php esc_html_e('Join our mailing list', 'webstore-atelier'); ?></label>
                <input
                    id="ws-newsletter-email"
                    class="ws-newsletter__input"
                    type="email"
                    placeholder="<?php esc_attr_e('JOIN OUR MAILING LIST', 'webstore-atelier'); ?>"
                    required
                >
                <button type="submit" class="ws-newsletter__submit"><?php esc_html_e('SIGN UP', 'webstore-atelier'); ?></button>
                <span class="ws-newsletter__note" data-ws-nl-note hidden><?php esc_html_e('Thank you.', 'webstore-atelier'); ?></span>
            </form>
        </div>

        <div class="ws-footer__right">
            <p class="ws-footer__payments"><?php esc_html_e('TOCHKA BANK · MIR · VISA · SBP · 54-FZ', 'webstore-atelier'); ?></p>
            <p class="ws-footer__contact">
                <a href="mailto:care@atelier-store.ru">care@atelier-store.ru</a>
            </p>
            <p class="ws-footer__copy">
                &copy; <?php echo esc_html((string) gmdate('Y')); ?> <?php echo esc_html($site_name); ?>. <?php esc_html_e('All Rights Reserved.', 'webstore-atelier'); ?>
            </p>
        </div>
    </div>
</footer>

<?php get_template_part('template-parts/cart-drawer'); ?>
<?php get_template_part('template-parts/size-guide-modal'); ?>
<?php get_template_part('template-parts/quick-view-modal'); ?>

<div class="ws-modal ws-lightbox" id="ws-lightbox-modal" hidden aria-hidden="true">
    <div class="ws-modal__backdrop" data-ws-modal-close></div>
    <div class="ws-modal__panel ws-lightbox__panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Zoomed garment view', 'webstore-atelier'); ?>">
        <button type="button" class="ws-close-btn ws-lightbox__close" aria-label="<?php esc_attr_e('Close zoom view', 'webstore-atelier'); ?>" data-ws-modal-close>&times;</button>
        <img class="ws-lightbox__img" src="" alt="" data-ws-lightbox-img>
    </div>
</div>

<?php wp_footer(); ?>
</body>
</html>
