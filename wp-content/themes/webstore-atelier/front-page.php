<?php
/**
 * Editorial Homepage — Makie-inspired SoHo gallery restraint.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();

$shop_url = ws_atelier_page_url('shop');
$lookbook_url = ws_atelier_page_url('lookbook');
$about_url = ws_atelier_page_url('about');

$featured_products = [];
if (function_exists('ws_get_products')) {
    $res = ws_get_products(['per_page' => 8, 'sort' => 'newest']);
    if (is_array($res) && !empty($res['items']) && is_array($res['items'])) {
        $featured_products = $res['items'];
    }
}
if (empty($featured_products)) {
    $featured_products = ws_atelier_query_products(['posts_per_page' => 8]);
}

$hero_artwork_uri = WEBSTORE_ATELIER_URI . '/assets/img/hero-autumn-linen.svg';
$lookbook_left_uri = WEBSTORE_ATELIER_URI . '/assets/img/editorial-drape.svg';
$lookbook_right_uri = WEBSTORE_ATELIER_URI . '/assets/img/editorial-wool.svg';
?>

<section class="ws-hero" aria-label="<?php esc_attr_e('Seasonal editorial', 'webstore-atelier'); ?>">
    <div class="ws-hero__frame">
        <a class="ws-hero__media-link" href="<?php echo esc_url($shop_url); ?>">
            <img
                class="ws-hero__img"
                src="<?php echo esc_url($hero_artwork_uri); ?>"
                alt="<?php esc_attr_e('Autumn / Winter 2026 natural linen and brushed wool silhouettes', 'webstore-atelier'); ?>"
                fetchpriority="high"
            >
            <div class="ws-hero__caption">
                <p class="ws-hero__eyebrow"><?php esc_html_e('Autumn / Winter 2026', 'webstore-atelier'); ?></p>
                <h1 class="ws-hero__title"><?php esc_html_e('Quiet Form, Natural Weight', 'webstore-atelier'); ?></h1>
                <span class="ws-hero__cta"><?php esc_html_e('Explore the Collection', 'webstore-atelier'); ?></span>
            </div>
        </a>
    </div>
</section>

<section class="ws-section ws-collections">
    <div class="ws-container">
        <div class="ws-section__head">
            <h2 class="ws-section__title"><?php esc_html_e('Curated Editions', 'webstore-atelier'); ?></h2>
            <a class="ws-text-link" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('View All', 'webstore-atelier'); ?></a>
        </div>

        <div class="ws-collection-grid">
            <a class="ws-collection-tile" href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>">
                <div class="ws-collection-tile__media">
                    <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/cat-women.svg'); ?>" alt="<?php esc_attr_e('Women collection', 'webstore-atelier'); ?>" loading="lazy">
                </div>
                <div class="ws-collection-tile__caption">
                    <span class="ws-collection-tile__name"><?php esc_html_e('Women', 'webstore-atelier'); ?></span>
                    <span class="ws-collection-tile__sub"><?php esc_html_e('Linen coats, fluid shirts & knitwear', 'webstore-atelier'); ?></span>
                </div>
            </a>

            <a class="ws-collection-tile" href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>">
                <div class="ws-collection-tile__media">
                    <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/cat-men.svg'); ?>" alt="<?php esc_attr_e('Men collection', 'webstore-atelier'); ?>" loading="lazy">
                </div>
                <div class="ws-collection-tile__caption">
                    <span class="ws-collection-tile__name"><?php esc_html_e('Men', 'webstore-atelier'); ?></span>
                    <span class="ws-collection-tile__sub"><?php esc_html_e('Work jackets, pleated wool trousers', 'webstore-atelier'); ?></span>
                </div>
            </a>

            <a class="ws-collection-tile" href="<?php echo esc_url(add_query_arg('category', 'accessories', $shop_url)); ?>">
                <div class="ws-collection-tile__media">
                    <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/cat-objects.svg'); ?>" alt="<?php esc_attr_e('Objects and accessories', 'webstore-atelier'); ?>" loading="lazy">
                </div>
                <div class="ws-collection-tile__caption">
                    <span class="ws-collection-tile__name"><?php esc_html_e('Accessories & Home', 'webstore-atelier'); ?></span>
                    <span class="ws-collection-tile__sub"><?php esc_html_e('Cashmere scarves, woven totes, stoneware', 'webstore-atelier'); ?></span>
                </div>
            </a>
        </div>
    </div>
</section>

<section class="ws-section ws-featured">
    <div class="ws-container">
        <div class="ws-section__head">
            <h2 class="ws-section__title"><?php esc_html_e('New Arrivals', 'webstore-atelier'); ?></h2>
            <a class="ws-text-link" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Shop All Pieces', 'webstore-atelier'); ?></a>
        </div>

        <div class="ws-product-grid">
            <?php if (!empty($featured_products)) : ?>
                <?php foreach ($featured_products as $prod) : ?>
                    <?php get_template_part('template-parts/product-card', null, ['product' => $prod]); ?>
                <?php endforeach; ?>
            <?php else : ?>
                <p class="ws-muted"><?php esc_html_e('New seasonal pieces are arriving shortly.', 'webstore-atelier'); ?></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="ws-section ws-editorial-band">
    <div class="ws-container">
        <div class="ws-editorial-split">
            <div class="ws-editorial-split__media">
                <img src="<?php echo esc_url($lookbook_left_uri); ?>" alt="<?php esc_attr_e('Lookbook study in unbleached linen', 'webstore-atelier'); ?>" loading="lazy">
            </div>
            <div class="ws-editorial-split__copy">
                <p class="ws-eyebrow"><?php esc_html_e('Lookbook No. 04', 'webstore-atelier'); ?></p>
                <h2 class="ws-editorial-split__title"><?php esc_html_e('Dressing for Stillness and Season', 'webstore-atelier'); ?></h2>
                <p class="ws-editorial-split__text">
                    <?php esc_html_e('Cut from washed Belgian linen, double-faced merino, and unbleached organic cotton. Each silhouette is drafted to soften with years of wear.', 'webstore-atelier'); ?>
                </p>
                <div class="ws-editorial-split__actions">
                    <a class="ws-text-link" href="<?php echo esc_url($lookbook_url); ?>"><?php esc_html_e('View Lookbook', 'webstore-atelier'); ?></a>
                    <a class="ws-text-link" href="<?php echo esc_url($about_url); ?>"><?php esc_html_e('Our Materials', 'webstore-atelier'); ?></a>
                </div>
            </div>
            <div class="ws-editorial-split__inset">
                <img src="<?php echo esc_url($lookbook_right_uri); ?>" alt="<?php esc_attr_e('Brushed wool detail', 'webstore-atelier'); ?>" loading="lazy">
            </div>
        </div>
    </div>
</section>

<?php
get_footer();
