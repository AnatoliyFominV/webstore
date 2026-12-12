<?php
/**
 * Template Name: Lookbook
 * Editorial seasonal lookbook gallery with interactive Shop the Look links.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();

$shop_url = ws_atelier_page_url('shop');
$look_products = [];
if (function_exists('ws_get_products')) {
    $res = ws_get_products(['per_page' => 6, 'sort' => 'newest']);
    if (is_array($res) && !empty($res['items']) && is_array($res['items'])) {
        $look_products = $res['items'];
    }
}

$look_01_items = array_slice($look_products, 0, 2);
$look_02_items = array_slice($look_products, 2, 2);
$look_03_items = array_slice($look_products, 4, 2);

/**
 * Render Shop the Look list for a lookbook plate.
 *
 * @param array<int, array<string, mixed>> $items Product items.
 */
$render_shop_look = static function (array $items): void {
    if (empty($items)) {
        return;
    }
    echo '<div class="ws-look-shop">';
    echo '<p class="ws-look-shop__label">' . esc_html__('Shop the Look', 'webstore-atelier') . '</p>';
    echo '<ul class="ws-look-shop__list">';
    foreach ($items as $item) {
        $title = (string) ($item['title'] ?? '');
        $slug = (string) ($item['slug'] ?? '');
        $url = (string) ($item['permalink'] ?? '#');
        $price = (int) ($item['min_price_kopecks'] ?? 0);
        echo '<li class="ws-look-shop__item">';
        echo '<a href="' . esc_url($url) . '">' . esc_html($title) . '</a>';
        echo '<span class="ws-look-shop__right">';
        if ($price > 0) {
            echo '<span class="ws-look-shop__price">' . esc_html(ws_atelier_format_rub($price)) . '</span>';
        }
        if ($slug !== '') {
            echo '<button type="button" class="ws-link-btn" data-ws-quick-view="' . esc_attr($slug) . '">' . esc_html__('Quick View', 'webstore-atelier') . '</button>';
        }
        echo '</span>';
        echo '</li>';
    }
    echo '</ul>';
    echo '</div>';
};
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
                <?php $render_shop_look($look_01_items); ?>
            </figure>

            <figure class="ws-lookbook__plate">
                <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/editorial-drape.svg'); ?>" alt="<?php esc_attr_e('Look 02 — Ecru Atelier Shirt', 'webstore-atelier'); ?>" loading="lazy">
                <figcaption>
                    <span><?php esc_html_e('Look 02 — Washed Cotton Poplin & Hand-Spun Knit', 'webstore-atelier'); ?></span>
                    <a class="ws-text-link" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Explore Pieces', 'webstore-atelier'); ?></a>
                </figcaption>
                <?php $render_shop_look($look_02_items); ?>
            </figure>

            <figure class="ws-lookbook__plate">
                <img src="<?php echo esc_url(WEBSTORE_ATELIER_URI . '/assets/img/editorial-wool.svg'); ?>" alt="<?php esc_attr_e('Look 03 — Brushed Charcoal Coat', 'webstore-atelier'); ?>" loading="lazy">
                <figcaption>
                    <span><?php esc_html_e('Look 03 — Brushed Wool Chore Jacket in Charcoal', 'webstore-atelier'); ?></span>
                    <a class="ws-text-link" href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>"><?php esc_html_e('Shop Men', 'webstore-atelier'); ?></a>
                </figcaption>
                <?php $render_shop_look($look_03_items); ?>
            </figure>
        </div>
    </div>
</section>
<?php
get_footer();
