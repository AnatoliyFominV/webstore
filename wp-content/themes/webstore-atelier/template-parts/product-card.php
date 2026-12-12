<?php
/**
 * Reusable Editorial Product Card (2:3 portrait, frosted hover size/price strip).
 *
 * Expects $args['product'] as either WP_Post or structured array from ws_get_products().
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$product = $args['product'] ?? null;
if (!$product) {
    return;
}

if ($product instanceof WP_Post) {
    $product_id = (int) $product->ID;
    $slug = (string) $product->post_name;
    $title = get_the_title($product_id);
    $permalink = (string) get_permalink($product_id);
    $image = ws_atelier_get_product_image_url($product_id, 'ws-product-card');
    $summary = ws_atelier_get_product_summary($product_id);
    $min_price = (int) $summary['min_price_kopecks'];
    $compare_at = $summary['compare_at_kopecks'];
    $in_stock = (bool) $summary['in_stock'];
    $colors = $summary['colors'];
    $sizes = $summary['sizes'];
} elseif (is_array($product)) {
    $product_id = (int) ($product['id'] ?? 0);
    $slug = (string) ($product['slug'] ?? '');
    $title = (string) ($product['title'] ?? '');
    $permalink = (string) ($product['permalink'] ?? '#');
    $image = (string) ($product['image'] ?? '');
    if ($image === '') {
        $image = ws_atelier_placeholder_svg_data_uri($title);
    }
    $min_price = (int) ($product['min_price_kopecks'] ?? 0);
    $compare_at = null;
    if (!empty($product['variants'][0]['compare_at_kopecks'])) {
        $compare_at = (int) $product['variants'][0]['compare_at_kopecks'];
    }
    $in_stock = (bool) ($product['in_stock'] ?? true);
    $colors = [];
    if (is_array($product['colors'] ?? null)) {
        foreach ($product['colors'] as $c) {
            if (is_array($c) && !empty($c['name'])) {
                $colors[(string) $c['name']] = (string) ($c['hex'] ?? '#D8D2C8');
            }
        }
    }
    $sizes = is_array($product['sizes'] ?? null) ? $product['sizes'] : [];
} else {
    return;
}

$price_label = $min_price > 0 ? ws_atelier_format_rub($min_price) : __('Upon request', 'webstore-atelier');
?>
<article class="ws-card<?php echo !$in_stock ? ' is-sold-out' : ''; ?>" data-ws-product-id="<?php echo esc_attr((string) $product_id); ?>">
    <a class="ws-card__link" href="<?php echo esc_url($permalink); ?>">
        <div class="ws-card__media">
            <img
                class="ws-card__img ws-card__img--primary"
                src="<?php echo esc_url($image); ?>"
                alt="<?php echo esc_attr($title); ?>"
                loading="lazy"
                decoding="async"
            >
            <?php if (!$in_stock) : ?>
                <span class="ws-card__badge"><?php esc_html_e('Sold Out', 'webstore-atelier'); ?></span>
            <?php endif; ?>
            <div class="ws-card__hover-bar">
                <?php if (!empty($sizes)) : ?>
                    <span class="ws-card__hover-sizes">
                        <?php foreach ($sizes as $sz) : ?>
                            <span><?php echo esc_html((string) $sz); ?></span>
                        <?php endforeach; ?>
                    </span>
                <?php endif; ?>
                <?php if ($slug !== '') : ?>
                    <button type="button" class="ws-card__qv-btn" data-ws-quick-view="<?php echo esc_attr($slug); ?>">
                        <?php esc_html_e('Quick View', 'webstore-atelier'); ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="ws-card__meta">
            <div class="ws-card__header-row">
                <h3 class="ws-card__title"><?php echo esc_html($title); ?></h3>
                <span class="ws-card__price">
                    <?php echo esc_html($price_label); ?>
                    <?php if (is_int($compare_at) && $compare_at > $min_price) : ?>
                        <s class="ws-card__compare"><?php echo esc_html(ws_atelier_format_rub($compare_at)); ?></s>
                    <?php endif; ?>
                </span>
            </div>

            <?php if (!empty($colors)) : ?>
                <div class="ws-card__sub-row">
                    <span class="ws-card__swatches" aria-label="<?php esc_attr_e('Available colors', 'webstore-atelier'); ?>">
                        <?php foreach ($colors as $color_name => $color_hex) : ?>
                            <span
                                class="ws-swatch-dot"
                                title="<?php echo esc_attr((string) $color_name); ?>"
                                style="background-color: <?php echo esc_attr((string) $color_hex); ?>;"
                            ></span>
                        <?php endforeach; ?>
                    </span>
                </div>
            <?php endif; ?>
        </div>
    </a>
</article>
