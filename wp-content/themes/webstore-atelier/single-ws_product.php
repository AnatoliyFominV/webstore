<?php
/**
 * Product Detail Page (PDP) — Editorial gallery + sticky purchase column.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();

while (have_posts()) :
    the_post();
    $product_id = (int) get_the_ID();
    $title = get_the_title();
    $shop_url = ws_atelier_page_url('shop');

    $product_data = function_exists('ws_get_product_by_id') ? ws_get_product_by_id($product_id) : null;
    $variants = (is_array($product_data) && is_array($product_data['variants'] ?? null))
        ? $product_data['variants']
        : ws_atelier_get_product_variants($product_id);

    $gallery = (is_array($product_data) && !empty($product_data['gallery']) && is_array($product_data['gallery']))
        ? $product_data['gallery']
        : ws_atelier_get_product_gallery($product_id);
    if (empty($gallery)) {
        $gallery = [ws_atelier_get_product_image_url($product_id, 'ws-product-detail')];
    }

    $categories = ws_atelier_get_terms($product_id, 'ws_category');
    $materials = ws_atelier_get_terms($product_id, 'ws_material');
    $seasons = ws_atelier_get_terms($product_id, 'ws_season');

    $care_instructions = (string) (
        (is_array($product_data) && !empty($product_data['care_instructions']))
            ? $product_data['care_instructions']
            : get_post_meta($product_id, '_ws_care_instructions', true)
    );
    if ($care_instructions === '') {
        $care_instructions = __('Cold gentle hand wash or dry clean. Reshape and dry flat in shade. Cool steam iron.', 'webstore-atelier');
    }

    $fit_notes = (string) (
        (is_array($product_data) && !empty($product_data['fit_notes']))
            ? $product_data['fit_notes']
            : get_post_meta($product_id, '_ws_fit_notes', true)
    );
    if ($fit_notes === '') {
        $fit_notes = __('Relaxed atelier silhouette. Take your usual size for an effortless drape.', 'webstore-atelier');
    }

    // Group distinct colors and sizes
    $colors = [];
    $sizes = [];
    $default_variant = null;
    foreach ($variants as $v) {
        $avail = isset($v['available_qty'])
            ? (int) $v['available_qty']
            : max(0, (int) ($v['stock_qty'] ?? 0) - (int) ($v['reserved_qty'] ?? 0));
        if ($default_variant === null && $avail > 0) {
            $default_variant = $v;
        }
        $cn = (string) ($v['color_name'] ?? '');
        if ($cn !== '' && !isset($colors[$cn])) {
            $colors[$cn] = (string) ($v['color_hex'] ?? '#D8D2C8');
        }
        $sz = (string) ($v['size'] ?? '');
        if ($sz !== '' && !in_array($sz, $sizes, true)) {
            $sizes[] = $sz;
        }
    }
    if ($default_variant === null && !empty($variants)) {
        $default_variant = $variants[0];
    }

    $initial_price = $default_variant ? (int) ($default_variant['price_kopecks'] ?? 0) : 0;
    $initial_compare = ($default_variant && !empty($default_variant['compare_at_kopecks']))
        ? (int) $default_variant['compare_at_kopecks']
        : null;
    $initial_color = $default_variant ? (string) ($default_variant['color_name'] ?? '') : '';
    $initial_size = $default_variant ? (string) ($default_variant['size'] ?? '') : '';
    $initial_avail = $default_variant
        ? (isset($default_variant['available_qty'])
            ? (int) $default_variant['available_qty']
            : max(0, (int) ($default_variant['stock_qty'] ?? 0) - (int) ($default_variant['reserved_qty'] ?? 0)))
        : 0;

    $related_args = [
        'posts_per_page' => 4,
        'post__not_in' => [$product_id],
    ];
    if (!empty($categories)) {
        $related_args['tax_query'] = [[
            'taxonomy' => 'ws_category',
            'field' => 'term_id',
            'terms' => [$categories[0]->term_id],
        ]];
    }
    $related_products = ws_atelier_query_products($related_args);
    if (count($related_products) < 4) {
        $exclude_ids = [$product_id];
        foreach ($related_products as $rp) {
            if ($rp instanceof WP_Post) {
                $exclude_ids[] = (int) $rp->ID;
            }
        }
        $backfill = ws_atelier_query_products([
            'posts_per_page' => 4 - count($related_products),
            'post__not_in' => $exclude_ids,
        ]);
        $related_products = array_merge($related_products, $backfill);
    }
    ?>
    <article
        class="ws-pdp"
        data-ws-pdp
        data-ws-variants="<?php echo esc_attr((string) wp_json_encode($variants)); ?>"
    >
        <div class="ws-container">
            <nav class="ws-breadcrumb" aria-label="<?php esc_attr_e('Breadcrumb', 'webstore-atelier'); ?>">
                <a href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Shop', 'webstore-atelier'); ?></a>
                <?php if (!empty($categories)) : ?>
                    <span aria-hidden="true">/</span>
                    <a href="<?php echo esc_url(add_query_arg('category', $categories[0]->slug, $shop_url)); ?>">
                        <?php echo esc_html($categories[0]->name); ?>
                    </a>
                <?php endif; ?>
                <span aria-hidden="true">/</span>
                <span aria-current="page"><?php echo esc_html($title); ?></span>
            </nav>

            <div class="ws-pdp__layout">
                <div class="ws-pdp__gallery" data-ws-pdp-gallery>
                    <?php foreach ($gallery as $idx => $img_url) : ?>
                        <figure class="ws-pdp__figure">
                            <button
                                type="button"
                                class="ws-pdp__zoom-btn"
                                data-ws-lightbox-open
                                data-ws-lightbox-index="<?php echo esc_attr((string) $idx); ?>"
                                aria-label="<?php echo esc_attr(ws_t('Zoom garment photo', 'Увеличить фото изделия')); ?>"
                            >
                                <img
                                    src="<?php echo esc_url((string) $img_url); ?>"
                                    alt="<?php echo esc_attr(sprintf('%s — %d', $title, $idx + 1)); ?>"
                                    data-ws-pdp-gallery-img="<?php echo esc_attr((string) $idx); ?>"
                                    <?php echo $idx === 0 ? 'data-ws-pdp-primary-img fetchpriority="high"' : 'loading="lazy"'; ?>
                                >
                            </button>
                        </figure>
                    <?php endforeach; ?>
                </div>

                <div class="ws-pdp__details">
                    <div class="ws-pdp__sticky">
                        <?php if (!empty($seasons) || !empty($materials)) : ?>
                            <p class="ws-pdp__kicker">
                                <?php
                                $meta_parts = [];
                                if (!empty($seasons)) {
                                    $meta_parts[] = $seasons[0]->name;
                                }
                                if (!empty($materials)) {
                                    $meta_parts[] = $materials[0]->name;
                                }
                                echo esc_html(implode(' · ', $meta_parts));
                                ?>
                            </p>
                        <?php endif; ?>

                        <h1 class="ws-pdp__title"><?php echo esc_html($title); ?></h1>

                        <div class="ws-pdp__price-row">
                            <span class="ws-pdp__price" data-ws-pdp-price>
                                <?php echo esc_html($initial_price > 0 ? ws_atelier_format_rub($initial_price) : __('Upon request', 'webstore-atelier')); ?>
                            </span>
                            <s class="ws-pdp__compare" data-ws-pdp-compare <?php echo (is_int($initial_compare) && $initial_compare > $initial_price) ? '' : 'hidden'; ?>>
                                <?php echo (is_int($initial_compare) && $initial_compare > $initial_price) ? esc_html(ws_atelier_format_rub($initial_compare)) : ''; ?>
                            </s>
                        </div>

                        <div class="ws-pdp__excerpt">
                            <?php
                            $content = get_the_content();
                            if ($content !== '') {
                                echo wp_kses_post(wpautop($content));
                            } else {
                                echo wp_kses_post(wpautop(get_the_excerpt()));
                            }
                            ?>
                        </div>

                        <?php if (!empty($colors)) : ?>
                            <div class="ws-pdp__option">
                                <div class="ws-pdp__option-head">
                                    <span><?php esc_html_e('Color', 'webstore-atelier'); ?></span>
                                    <span class="ws-pdp__option-val" data-ws-selected-color><?php echo esc_html($initial_color); ?></span>
                                </div>
                                <div class="ws-color-list" role="radiogroup" aria-label="<?php esc_attr_e('Color', 'webstore-atelier'); ?>">
                                    <?php foreach ($colors as $cname => $chex) : ?>
                                        <button
                                            type="button"
                                            class="ws-color-swatch<?php echo $cname === $initial_color ? ' is-selected' : ''; ?>"
                                            data-ws-color-btn="<?php echo esc_attr((string) $cname); ?>"
                                            aria-pressed="<?php echo $cname === $initial_color ? 'true' : 'false'; ?>"
                                            title="<?php echo esc_attr((string) $cname); ?>"
                                        >
                                            <span class="ws-color-swatch__fill" style="background-color: <?php echo esc_attr((string) $chex); ?>;"></span>
                                            <span class="ws-sr-only"><?php echo esc_html((string) $cname); ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($sizes)) : ?>
                            <div class="ws-pdp__option">
                                <div class="ws-pdp__option-head">
                                    <span><?php esc_html_e('Size', 'webstore-atelier'); ?></span>
                                    <button type="button" class="ws-text-link ws-pdp__size-guide-btn" data-ws-modal-open="ws-size-guide-modal">
                                        <?php esc_html_e('Size Guide', 'webstore-atelier'); ?>
                                    </button>
                                </div>
                                <div class="ws-size-list" role="radiogroup" aria-label="<?php esc_attr_e('Size', 'webstore-atelier'); ?>">
                                    <?php foreach ($sizes as $sz) : ?>
                                        <button
                                            type="button"
                                            class="ws-size-pill<?php echo $sz === $initial_size ? ' is-selected' : ''; ?>"
                                            data-ws-size-btn="<?php echo esc_attr((string) $sz); ?>"
                                            aria-pressed="<?php echo $sz === $initial_size ? 'true' : 'false'; ?>"
                                        >
                                            <?php echo esc_html((string) $sz); ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <p class="ws-pdp__stock" data-ws-pdp-stock>
                            <?php
                            if ($initial_avail <= 0) {
                                esc_html_e('Out of stock', 'webstore-atelier');
                            } elseif ($initial_avail <= 3) {
                                echo esc_html(sprintf(__('Limited availability — %d left', 'webstore-atelier'), $initial_avail));
                            } else {
                                esc_html_e('In stock — ships within 1–2 business days', 'webstore-atelier');
                            }
                            ?>
                        </p>

                        <div class="ws-pdp__actions">
                            <button
                                type="button"
                                class="ws-btn ws-btn--primary ws-btn--full"
                                data-ws-add-to-bag
                                data-ws-variant-id="<?php echo esc_attr($default_variant ? (string) $default_variant['id'] : ''); ?>"
                                <?php echo ($default_variant === null || $initial_avail <= 0) ? 'disabled' : ''; ?>
                            >
                                <?php echo ($default_variant === null || $initial_avail <= 0) ? esc_html(ws_t('Sold Out', 'Нет в наличии')) : esc_html(ws_t('Add to Bag', 'В корзину')); ?>
                            </button>
                            <p class="ws-pdp__feedback" data-ws-pdp-feedback role="status" aria-live="polite"></p>

                            <form class="ws-restock-box" data-ws-restock-form <?php echo ($default_variant !== null && $initial_avail > 0) ? 'hidden' : ''; ?> novalidate>
                                <p class="ws-restock-box__label"><?php esc_html_e('Notify When Restocked', 'webstore-atelier'); ?></p>
                                <div class="ws-restock-box__row">
                                    <label class="ws-sr-only" for="ws-restock-email"><?php esc_html_e('Email address', 'webstore-atelier'); ?></label>
                                    <input
                                        id="ws-restock-email"
                                        type="email"
                                        class="ws-restock-box__input"
                                        placeholder="you@example.com"
                                        required
                                        data-ws-restock-email
                                    >
                                    <button type="submit" class="ws-btn ws-btn--outline" data-ws-restock-submit>
                                        <?php esc_html_e('Notify Me', 'webstore-atelier'); ?>
                                    </button>
                                </div>
                                <p class="ws-restock-box__feedback" data-ws-restock-feedback role="status" aria-live="polite"></p>
                            </form>
                        </div>

                        <div class="ws-accordions">
                            <details class="ws-accordion" open>
                                <summary><?php esc_html_e('Fit & Silhouette', 'webstore-atelier'); ?></summary>
                                <div class="ws-accordion__body">
                                    <p><?php echo esc_html($fit_notes); ?></p>
                                    <?php if ($default_variant && !empty($default_variant['sku'])) : ?>
                                        <p class="ws-sku-line">
                                            <?php esc_html_e('SKU:', 'webstore-atelier'); ?>
                                            <span data-ws-pdp-sku><?php echo esc_html((string) $default_variant['sku']); ?></span>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </details>

                            <details class="ws-accordion">
                                <summary><?php esc_html_e('Fabric & Care', 'webstore-atelier'); ?></summary>
                                <div class="ws-accordion__body">
                                    <p><?php echo esc_html($care_instructions); ?></p>
                                </div>
                            </details>

                            <details class="ws-accordion">
                                <summary><?php esc_html_e('Delivery & Payment', 'webstore-atelier'); ?></summary>
                                <div class="ws-accordion__body">
                                    <p><?php esc_html_e('Courier delivery across Moscow & St. Petersburg, Russian Post nationwide, or complimentary studio pickup. Secure payment via Tochka Bank (Mir, Visa, Mastercard, SBP QR, T-Pay, Dolyame).', 'webstore-atelier'); ?></p>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($related_products)) : ?>
                <section class="ws-related">
                    <div class="ws-section__head">
                        <h2 class="ws-section__title"><?php esc_html_e('You May Also Like', 'webstore-atelier'); ?></h2>
                        <a class="ws-text-link" href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('View All', 'webstore-atelier'); ?></a>
                    </div>
                    <div class="ws-product-grid">
                        <?php foreach ($related_products as $rel) : ?>
                            <?php get_template_part('template-parts/product-card', null, ['product' => $rel]); ?>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </article>
    <?php
endwhile;

get_footer();
