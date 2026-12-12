<?php
/**
 * Shared Shop / Category Archive layout with instant REST filtering.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$active_category = isset($_GET['category']) ? sanitize_title((string) wp_unslash($_GET['category'])) : '';
if ($active_category === '' && is_tax('ws_category')) {
    $queried = get_queried_object();
    if ($queried instanceof WP_Term) {
        $active_category = $queried->slug;
    }
}

$active_size = isset($_GET['size']) ? sanitize_text_field((string) wp_unslash($_GET['size'])) : '';
$active_color = isset($_GET['color']) ? sanitize_text_field((string) wp_unslash($_GET['color'])) : '';
$active_sort = isset($_GET['sort']) ? sanitize_key((string) wp_unslash($_GET['sort'])) : 'newest';

$page_title = __('Collection', 'webstore-atelier');
if ($active_category !== '' && taxonomy_exists('ws_category')) {
    $term = get_term_by('slug', $active_category, 'ws_category');
    if ($term instanceof WP_Term) {
        $page_title = $term->name;
    }
}

$categories = [];
if (taxonomy_exists('ws_category')) {
    $terms = get_terms([
        'taxonomy' => 'ws_category',
        'hide_empty' => false,
    ]);
    if (is_array($terms)) {
        $categories = $terms;
    }
}

$initial_products = [];
$facets_sizes = ['XS', 'S', 'M', 'L', 'XL', 'ONE SIZE'];
$facets_colors = [];

if (function_exists('ws_get_products')) {
    $res = ws_get_products([
        'category' => $active_category,
        'size' => $active_size,
        'color' => $active_color,
        'sort' => $active_sort,
        'per_page' => 24,
    ]);
    if (is_array($res)) {
        $initial_products = is_array($res['items'] ?? null) ? $res['items'] : [];
        if (!empty($res['facets']['sizes']) && is_array($res['facets']['sizes'])) {
            $facets_sizes = $res['facets']['sizes'];
        }
        if (!empty($res['facets']['colors']) && is_array($res['facets']['colors'])) {
            $facets_colors = $res['facets']['colors'];
        }
    }
} else {
    $query_args = ['posts_per_page' => 24];
    if ($active_category !== '' && taxonomy_exists('ws_category')) {
        $query_args['tax_query'] = [[
            'taxonomy' => 'ws_category',
            'field' => 'slug',
            'terms' => $active_category,
        ]];
    }
    $initial_products = ws_atelier_query_products($query_args);
}
?>
<section class="ws-shop" data-ws-shop>
    <div class="ws-container">
        <header class="ws-shop__header">
            <p class="ws-eyebrow"><?php esc_html_e('Archive', 'webstore-atelier'); ?></p>
            <h1 class="ws-shop__title" data-ws-shop-title><?php echo esc_html($page_title); ?></h1>
            <p class="ws-shop__count" data-ws-shop-count>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %d: number of pieces */
                        _n('%d piece', '%d pieces', count($initial_products), 'webstore-atelier'),
                        count($initial_products)
                    )
                );
                ?>
            </p>
        </header>

        <div class="ws-filter-bar" role="region" aria-label="<?php esc_attr_e('Filter products', 'webstore-atelier'); ?>">
            <div class="ws-filter-bar__cats" role="tablist" aria-label="<?php esc_attr_e('Categories', 'webstore-atelier'); ?>">
                <button
                    type="button"
                    class="ws-filter-pill<?php echo $active_category === '' ? ' is-active' : ''; ?>"
                    data-ws-filter-category=""
                >
                    <?php esc_html_e('All', 'webstore-atelier'); ?>
                </button>
                <?php foreach ($categories as $cat) : ?>
                    <button
                        type="button"
                        class="ws-filter-pill<?php echo $active_category === $cat->slug ? ' is-active' : ''; ?>"
                        data-ws-filter-category="<?php echo esc_attr($cat->slug); ?>"
                    >
                        <?php echo esc_html($cat->name); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="ws-filter-bar__controls">
                <label class="ws-select-wrap">
                    <span class="ws-sr-only"><?php esc_html_e('Filter by size', 'webstore-atelier'); ?></span>
                    <select class="ws-select" data-ws-filter-size>
                        <option value=""><?php esc_html_e('All Sizes', 'webstore-atelier'); ?></option>
                        <?php foreach ($facets_sizes as $sz) : ?>
                            <option value="<?php echo esc_attr((string) $sz); ?>" <?php selected($active_size, (string) $sz); ?>>
                                <?php echo esc_html((string) $sz); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="ws-select-wrap">
                    <span class="ws-sr-only"><?php esc_html_e('Filter by color', 'webstore-atelier'); ?></span>
                    <select class="ws-select" data-ws-filter-color>
                        <option value=""><?php esc_html_e('All Colors', 'webstore-atelier'); ?></option>
                        <?php foreach ($facets_colors as $c) : ?>
                            <?php
                            $cname = is_array($c) ? (string) ($c['name'] ?? '') : (string) $c;
                            if ($cname === '') {
                                continue;
                            }
                            ?>
                            <option value="<?php echo esc_attr($cname); ?>" <?php selected($active_color, $cname); ?>>
                                <?php echo esc_html($cname); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="ws-select-wrap">
                    <span class="ws-sr-only"><?php esc_html_e('Sort products', 'webstore-atelier'); ?></span>
                    <select class="ws-select" data-ws-filter-sort>
                        <option value="newest" <?php selected($active_sort, 'newest'); ?>><?php esc_html_e('Newest', 'webstore-atelier'); ?></option>
                        <option value="price_asc" <?php selected($active_sort, 'price_asc'); ?>><?php esc_html_e('Price: Low to High', 'webstore-atelier'); ?></option>
                        <option value="price_desc" <?php selected($active_sort, 'price_desc'); ?>><?php esc_html_e('Price: High to Low', 'webstore-atelier'); ?></option>
                        <option value="title_asc" <?php selected($active_sort, 'title_asc'); ?>><?php esc_html_e('Title: A–Z', 'webstore-atelier'); ?></option>
                    </select>
                </label>

                <button type="button" class="ws-link-btn" data-ws-filter-reset hidden>
                    <?php esc_html_e('Reset', 'webstore-atelier'); ?>
                </button>
            </div>
        </div>

        <div class="ws-product-grid" data-ws-product-grid>
            <?php if (!empty($initial_products)) : ?>
                <?php foreach ($initial_products as $prod) : ?>
                    <?php get_template_part('template-parts/product-card', null, ['product' => $prod]); ?>
                <?php endforeach; ?>
            <?php else : ?>
                <div class="ws-empty-state">
                    <p><?php esc_html_e('No pieces match your current selection.', 'webstore-atelier'); ?></p>
                    <button type="button" class="ws-btn ws-btn--outline" data-ws-filter-reset>
                        <?php esc_html_e('View All Pieces', 'webstore-atelier'); ?>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
