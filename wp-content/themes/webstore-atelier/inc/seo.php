<?php
/**
 * SEO Metadata, OpenGraph / Social Cards, and JSON-LD Structured Data.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Emit meta description, canonical URL, OpenGraph tags, and JSON-LD in wp_head.
 */
function ws_atelier_output_seo_head(): void {
    $site_name = get_bloginfo('name') ?: 'ATELIER';
    $default_desc = ws_t(
        'Minimalist editorial clothing atelier crafted in Belgian linen, brushed merino wool, and organic cotton. Secure payment via Tochka Bank & SBP.',
        'Минималистичное ателье одежды из бельгийского льна, шерсти мериноса и органического хлопка. Оплата картой и через СБП (Точка Банк).'
    );
    $default_image = WEBSTORE_ATELIER_URI . '/assets/img/hero-autumn-linen.svg';

    $title = wp_get_document_title();
    $description = $default_desc;
    $og_type = 'website';
    $og_image = $default_image;
    $canonical = home_url('/');
    $json_ld_nodes = [];

    // WebSite schema with SearchAction
    $json_ld_nodes[] = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => $site_name,
        'url' => home_url('/'),
        'potentialAction' => [
            '@type' => 'SearchAction',
            'target' => add_query_arg('search', '{search_term_string}', ws_atelier_page_url('shop')),
            'query-input' => 'required name=search_term_string',
        ],
    ];

    if (is_singular('ws_product')) {
        $product_id = (int) get_queried_object_id();
        $canonical = (string) get_permalink($product_id);
        $og_type = 'product';
        $prod_title = get_the_title($product_id);
        $raw_excerpt = trim(wp_strip_all_tags((string) get_the_excerpt($product_id)));
        if ($raw_excerpt !== '') {
            $description = mb_substr($raw_excerpt, 0, 160);
        }

        $product_data = function_exists('ws_get_product_by_id') ? ws_get_product_by_id($product_id) : null;
        $summary = ws_atelier_get_product_summary($product_id);
        $min_price_k = (int) ($product_data['min_price_kopecks'] ?? $summary['min_price_kopecks'] ?? 0);
        $in_stock = (bool) ($product_data['in_stock'] ?? $summary['in_stock'] ?? true);
        $og_image = (string) ($product_data['image'] ?? ws_atelier_get_product_image_url($product_id, 'ws-product-detail'));
        $sku = '';
        if (!empty($summary['variants'][0]['sku'])) {
            $sku = (string) $summary['variants'][0]['sku'];
        }

        $price_rub = number_format($min_price_k / 100, 2, '.', '');

        $json_ld_nodes[] = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $prod_title,
            'description' => $description,
            'image' => [$og_image],
            'sku' => $sku !== '' ? $sku : ('WS-' . $product_id),
            'brand' => [
                '@type' => 'Brand',
                'name' => $site_name,
            ],
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonical,
                'priceCurrency' => 'RUB',
                'price' => $price_rub,
                'availability' => $in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            ],
        ];

        $breadcrumbs = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $site_name,
                'item' => home_url('/'),
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => ws_t('Shop', 'Магазин'),
                'item' => ws_atelier_page_url('shop'),
            ],
            [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $prod_title,
                'item' => $canonical,
            ],
        ];
        $json_ld_nodes[] = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $breadcrumbs,
        ];

        echo '<meta property="product:price:amount" content="' . esc_attr($price_rub) . '">' . "\n";
        echo '<meta property="product:price:currency" content="RUB">' . "\n";
    } elseif (is_singular()) {
        $canonical = (string) get_permalink((int) get_queried_object_id());
        $raw_excerpt = trim(wp_strip_all_tags((string) get_the_excerpt((int) get_queried_object_id())));
        if ($raw_excerpt !== '') {
            $description = mb_substr($raw_excerpt, 0, 160);
        }
    } elseif (is_post_type_archive('ws_product') || is_tax('ws_category')) {
        $canonical = ws_atelier_page_url('shop');
    }

    echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
    echo '<meta property="og:type" content="' . esc_attr($og_type) . '">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta property="og:description" content="' . esc_attr($description) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url($canonical) . '">' . "\n";
    echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";

    foreach ($json_ld_nodes as $node) {
        $encoded = wp_json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($encoded) && $encoded !== '') {
            echo '<script type="application/ld+json">' . $encoded . '</script>' . "\n";
        }
    }
}
add_action('wp_head', 'ws_atelier_output_seo_head', 5);
