<?php
/**
 * Template Name: Lookbook
 * Editorial seasonal lookbook gallery.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();

$shop_url = ws_atelier_page_url('shop');
?>
<section class="ws-lookbook">
    <div class="ws-container">
        <header class="ws-lookbook__header">
            <p class="ws-eyebrow"><?php esc_html_e('Lookbook No. 04 · FW26', 'webstore-atelier'); ?></p>
            <h1 class="ws-lookbook__title"><?php esc_html_e('Quiet Form, Natural Weight', 'webstore-atelier'); ?></h1>
            <p class="ws-lookbook__lead">
                <?php esc_html_e('A study in unbleached linen, brushed merino, and generous proportion—photographed in morning light.', 'webstore-atelier'); ?>
            </p>
        </header>

        <div class="ws-lookbook__grid">
            <figure class="ws-lookbook__plate ws-lookbook__plate--wide">
                <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/hero-autumn-linen.svg'); ?>" alt="<?php esc_attr_e('Look 01 — Overcoat in oat linen', 'webstore-atelier'); ?>" loading="lazy">
                <figcaption>
                    <span><?php esc_html_e('Look 01 — Unlined Linen Overcoat & Wide Wool Trouser', 'webstore-atelier'); ?></span>
                    <a class="ws-text-link" href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>"><?php esc_html_e('Shop Women', 'webstore-atelier'); ?></a>
                </figcaption>
            </figure>

            <figure class="ws-lookbook__plate">
                <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/editorial-drape.svg'); ?>" alt="<?php esc_attr_e('Look 02 — Ecru Atelier Shirt', 'webstore-atelier'); ?>" loading="lazy">
                <figcaption>
                    <span><?php esc_html_e('Look 02 — Washed Cotton Poplin & Hand-Spun Knit', 'webstore-atelier'); ?></span>
                    <a class="ws-text-link" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Explore Pieces', 'webstore-atelier'); ?></a>
                </figcaption>
            </figure>

            <figure class="ws-lookbook__plate">
                <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/editorial-wool.svg'); ?>" alt="<?php esc_attr_e('Look 03 — Brushed Charcoal Coat', 'webstore-atelier'); ?>" loading="lazy">
                <figcaption>
                    <span><?php esc_html_e('Look 03 — Brushed Wool Chore Jacket in Charcoal', 'webstore-atelier'); ?></span>
                    <a class="ws-text-link" href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>"><?php esc_html_e('Shop Men', 'webstore-atelier'); ?></a>
                </figcaption>
            </figure>
        </div>
    </div>
</section>
<?php
get_footer();
