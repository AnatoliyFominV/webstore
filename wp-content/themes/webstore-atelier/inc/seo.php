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

// Prevent WordPress core from emitting a duplicate <link rel="canonical"> on singular routes.
if (function_exists('remove_action')) {
    remove_action('wp_head', 'rel_canonical');
}

/**
 * Upgrade same-host storefront URLs from http:// to https:// when SSL is active,
 * and resolve root-relative storefront paths against home_url().
 *
 * External http:// URLs, already-https URLs, and non-HTTP schemes (e.g., data:)
 * are returned untouched.
 *
 * @param string    $url    Input URL or root-relative path.
 * @param bool|null $is_ssl Optional SSL override for deterministic testing.
 * @return string
 */
function ws_atelier_canonicalize_url(string $url, ?bool $is_ssl = null): string {
    $trimmed = trim($url);
    if ($trimmed === '') {
        return '';
    }

    if ($trimmed[0] === '/' && !str_starts_with($trimmed, '//')) {
        if (function_exists('home_url')) {
            $trimmed = (string) home_url($trimmed);
        }
    }

    $ssl = $is_ssl ?? (function_exists('is_ssl') && is_ssl());
    if (!$ssl) {
        return $trimmed;
    }

    $parsed = function_exists('wp_parse_url') ? wp_parse_url($trimmed) : parse_url($trimmed);
    if (!is_array($parsed)) {
        return $trimmed;
    }

    $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
    $host = isset($parsed['host']) ? strtolower((string) $parsed['host']) : '';
    if ($scheme !== 'http' || $host === '') {
        return $trimmed;
    }

    $allowed_hosts = [];
    if (function_exists('home_url')) {
        $home_host = function_exists('wp_parse_url')
            ? wp_parse_url((string) home_url('/'), PHP_URL_HOST)
            : parse_url((string) home_url('/'), PHP_URL_HOST);
        if (is_string($home_host) && $home_host !== '') {
            $allowed_hosts[] = strtolower($home_host);
        }
    }
    if (function_exists('site_url')) {
        $site_host = function_exists('wp_parse_url')
            ? wp_parse_url((string) site_url('/'), PHP_URL_HOST)
            : parse_url((string) site_url('/'), PHP_URL_HOST);
        if (is_string($site_host) && $site_host !== '') {
            $allowed_hosts[] = strtolower($site_host);
        }
    }
    if ($allowed_hosts === [] && !empty($_SERVER['HTTP_HOST'])) {
        $raw_host = 'http://' . (string) $_SERVER['HTTP_HOST'];
        $req_host = function_exists('wp_parse_url')
            ? wp_parse_url($raw_host, PHP_URL_HOST)
            : parse_url($raw_host, PHP_URL_HOST);
        if (is_string($req_host) && $req_host !== '') {
            $allowed_hosts[] = strtolower($req_host);
        }
    }

    if (!in_array($host, $allowed_hosts, true)) {
        return $trimmed;
    }

    return (string) preg_replace('#^http://#i', 'https://', $trimmed, 1);
}

/**
 * Emit meta description, canonical URL, OpenGraph/Twitter tags, and JSON-LD in wp_head.
 */
function ws_atelier_output_seo_head(): void {
    $site_name = get_bloginfo('name') ?: 'ATELIER';
    $site_url = ws_atelier_canonicalize_url((string) home_url('/'));
    $shop_url = ws_atelier_canonicalize_url(ws_atelier_page_url('shop'));
    $default_desc = ws_t(
        'Minimalist editorial clothing atelier crafted in Belgian linen, brushed merino wool, and organic cotton. Secure payment via Tochka Bank & SBP.',
        'Минималистичное ателье одежды из бельгийского льна, шерсти мериноса и органического хлопка. Оплата картой и через СБП (Точка Банк).'
    );
    $default_image = ws_atelier_canonicalize_url(WEBSTORE_ATELIER_URI . '/assets/img/hero-autumn-linen.svg');

    $title = wp_get_document_title();
    $description = $default_desc;
    $og_type = 'website';
    $og_image = $default_image;
    $og_locale = (function_exists('ws_atelier_lang') && ws_atelier_lang() === 'ru') ? 'ru_RU' : 'en_US';
    $canonical = $site_url;
    $json_ld_nodes = [];

    // WebSite schema with SearchAction
    $json_ld_nodes[] = [
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => $site_name,
        'url' => $site_url,
        'potentialAction' => [
            '@type' => 'SearchAction',
            'target' => ws_atelier_canonicalize_url((string) add_query_arg('search', '{search_term_string}', $shop_url)),
            'query-input' => 'required name=search_term_string',
        ],
    ];

    if (is_singular('ws_product')) {
        $product_id = (int) get_queried_object_id();
        $canonical = ws_atelier_canonicalize_url((string) get_permalink($product_id));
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
        $raw_image = (string) ($product_data['image'] ?? ws_atelier_get_product_image_url($product_id, 'ws-product-detail'));
        if ($raw_image === '' || stripos($raw_image, 'data:') === 0) {
            $og_image = $default_image;
        } else {
            $og_image = ws_atelier_canonicalize_url($raw_image);
        }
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
                'item' => $site_url,
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => ws_t('Shop', 'Магазин'),
                'item' => $shop_url,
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
    } elseif (is_front_page()) {
        $canonical = $site_url;
    } elseif (is_singular()) {
        $canonical = ws_atelier_canonicalize_url((string) get_permalink((int) get_queried_object_id()));
        $raw_excerpt = trim(wp_strip_all_tags((string) get_the_excerpt((int) get_queried_object_id())));
        if ($raw_excerpt !== '') {
            $description = mb_substr($raw_excerpt, 0, 160);
        }
    } elseif (is_post_type_archive('ws_product') || is_tax('ws_category') || is_tax('ws_season') || is_tax('ws_material')) {
        $canonical = $shop_url;
    }

    $canonical = ws_atelier_canonicalize_url($canonical);
    $og_image = ws_atelier_canonicalize_url($og_image);

    echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
    echo '<meta property="og:type" content="' . esc_attr($og_type) . '">' . "\n";
    echo '<meta property="og:locale" content="' . esc_attr($og_locale) . '">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta property="og:description" content="' . esc_attr($description) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url($canonical) . '">' . "\n";
    echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta name="twitter:description" content="' . esc_attr($description) . '">' . "\n";
    echo '<meta name="twitter:image" content="' . esc_url($og_image) . '">' . "\n";

    foreach ($json_ld_nodes as $node) {
        $encoded = wp_json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        if (is_string($encoded) && $encoded !== '') {
            echo '<script type="application/ld+json">' . $encoded . '</script>' . "\n";
        }
    }
}
if (function_exists('add_action')) {
    add_action('wp_head', 'ws_atelier_output_seo_head', 5);
}

/**
 * Advertise the canonical WordPress XML sitemap in /robots.txt when indexing is enabled.
 *
 * Replaces any non-canonical or duplicate wp-sitemap.xml lines emitted earlier in the filter chain.
 *
 * @param string $output Existing robots.txt content.
 * @param mixed  $public Whether the site is public (blog_public option: '1'/'0', 1/0, or bool).
 * @return string
 */
function ws_atelier_robots_txt(string $output, mixed $public): string {
    if (!filter_var($public, FILTER_VALIDATE_BOOLEAN)) {
        return $output;
    }

    $sitemap_url = ws_atelier_canonicalize_url((string) home_url('/wp-sitemap.xml'));
    $cleaned = (string) preg_replace('/^[ \t]*Sitemap:\s*[^\r\n]*\/wp-sitemap\.xml[ \t]*\r?\n?/mi', '', $output);
    $cleaned = rtrim($cleaned);

    if ($cleaned !== '') {
        return $cleaned . "\n\nSitemap: " . $sitemap_url . "\n";
    }

    return "Sitemap: " . $sitemap_url . "\n";
}
if (function_exists('add_filter')) {
    add_filter('robots_txt', 'ws_atelier_robots_txt', 20, 2);
}
