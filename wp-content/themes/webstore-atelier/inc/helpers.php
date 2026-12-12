<?php
/**
 * Theme helper functions for catalog rendering, currency formatting, and safe fallbacks.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Format minor units (kopecks) to Russian Ruble display string.
 *
 * @param int $kopecks Amount in kopecks.
 * @return string
 */
function ws_atelier_format_rub(int $kopecks): string {
    if (function_exists('ws_format_price')) {
        return (string) ws_format_price($kopecks);
    }
    $rubles = $kopecks / 100;
    $has_decimals = ($kopecks % 100) !== 0;
    $formatted = number_format($rubles, $has_decimals ? 2 : 0, '.', ' ');
    return $formatted . ' ₽';
}

/**
 * Get URL for a standard storefront page by slug.
 *
 * @param string $slug Page slug.
 * @return string
 */
function ws_atelier_page_url(string $slug): string {
    $page = get_page_by_path($slug);
    if ($page instanceof WP_Post) {
        return (string) get_permalink($page);
    }
    return home_url('/' . ltrim($slug, '/') . '/');
}

/**
 * Fetch active variants for a product from wp_ws_variants.
 *
 * @param int $product_id WP Post ID of ws_product.
 * @return array<int, array<string, mixed>>
 */
function ws_atelier_get_product_variants(int $product_id): array {
    global $wpdb;

    if (function_exists('ws_get_product_by_id')) {
        $prod = ws_get_product_by_id($product_id);
        if (is_array($prod) && isset($prod['variants']) && is_array($prod['variants'])) {
            return $prod['variants'];
        }
    }

    $table = $wpdb->prefix . 'ws_variants';
    // Check if table exists safely before querying.
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, product_id, sku, size, color_name, color_hex, price_kopecks, compare_at_kopecks, stock_qty, reserved_qty, is_active, sort_order
             FROM {$table}
             WHERE product_id = %d AND is_active = 1
             ORDER BY sort_order ASC, id ASC",
            $product_id
        ),
        ARRAY_A
    );

    if (!is_array($rows)) {
        return [];
    }

    return array_map(static function (array $row): array {
        $stock = (int) ($row['stock_qty'] ?? 0);
        $reserved = (int) ($row['reserved_qty'] ?? 0);
        return [
            'id' => (int) ($row['id'] ?? 0),
            'product_id' => (int) ($row['product_id'] ?? 0),
            'sku' => (string) ($row['sku'] ?? ''),
            'size' => (string) ($row['size'] ?? ''),
            'color_name' => (string) ($row['color_name'] ?? ''),
            'color_hex' => (string) ($row['color_hex'] ?? '#D8D2C8'),
            'price_kopecks' => (int) ($row['price_kopecks'] ?? 0),
            'compare_at_kopecks' => isset($row['compare_at_kopecks']) && $row['compare_at_kopecks'] !== null
                ? (int) $row['compare_at_kopecks']
                : null,
            'stock_qty' => $stock,
            'reserved_qty' => $reserved,
            'available_qty' => max(0, $stock - $reserved),
        ];
    }, $rows);
}

/**
 * Compute summary pricing & swatches for a product card.
 *
 * @param int $product_id WP Post ID.
 * @return array<string, mixed>
 */
function ws_atelier_get_product_summary(int $product_id): array {
    $variants = ws_atelier_get_product_variants($product_id);
    $min_price = 0;
    $compare_at = null;
    $total_available = 0;
    $colors = [];
    $sizes = [];

    foreach ($variants as $v) {
        $price = (int) ($v['price_kopecks'] ?? 0);
        if ($min_price === 0 || ($price > 0 && $price < $min_price)) {
            $min_price = $price;
            $compare_at = $v['compare_at_kopecks'] ?? null;
        }
        $avail = isset($v['available_qty'])
            ? (int) $v['available_qty']
            : max(0, (int) ($v['stock_qty'] ?? 0) - (int) ($v['reserved_qty'] ?? 0));
        $total_available += $avail;

        $color_name = (string) ($v['color_name'] ?? '');
        if ($color_name !== '' && !isset($colors[$color_name])) {
            $colors[$color_name] = (string) ($v['color_hex'] ?? '#D8D2C8');
        }
        $size = (string) ($v['size'] ?? '');
        if ($size !== '' && !in_array($size, $sizes, true)) {
            $sizes[] = $size;
        }
    }

    return [
        'variants' => $variants,
        'min_price_kopecks' => $min_price,
        'compare_at_kopecks' => $compare_at,
        'in_stock' => $total_available > 0,
        'total_available' => $total_available,
        'colors' => $colors,
        'sizes' => $sizes,
    ];
}

/**
 * Return primary image URL for a product with clean editorial SVG fallback.
 *
 * @param int    $product_id WP Post ID.
 * @param string $size       Image size.
 * @return string
 */
function ws_atelier_get_product_image_url(int $product_id, string $size = 'ws-product-card'): string {
    $thumb_url = get_the_post_thumbnail_url($product_id, $size);
    if (is_string($thumb_url) && $thumb_url !== '') {
        return $thumb_url;
    }

    $meta_image = get_post_meta($product_id, '_ws_image_url', true);
    if (is_string($meta_image) && $meta_image !== '') {
        return $meta_image;
    }

    return ws_atelier_placeholder_svg_data_uri(get_the_title($product_id));
}

/**
 * Return gallery image URLs for a product detail page.
 *
 * @param int $product_id WP Post ID.
 * @return array<int, string>
 */
function ws_atelier_get_product_gallery(int $product_id): array {
    $images = [];

    $primary = ws_atelier_get_product_image_url($product_id, 'ws-product-detail');
    if ($primary !== '') {
        $images[] = $primary;
    }

    $gallery_meta = get_post_meta($product_id, '_ws_gallery_urls', true);
    if (is_array($gallery_meta)) {
        foreach ($gallery_meta as $url) {
            if (is_string($url) && $url !== '' && !in_array($url, $images, true)) {
                $images[] = $url;
            }
        }
    } elseif (is_string($gallery_meta) && $gallery_meta !== '') {
        $decoded = json_decode($gallery_meta, true);
        if (is_array($decoded)) {
            foreach ($decoded as $url) {
                if (is_string($url) && $url !== '' && !in_array($url, $images, true)) {
                    $images[] = $url;
                }
            }
        }
    }

    $attachment_ids = get_post_meta($product_id, '_ws_gallery_ids', true);
    if (is_array($attachment_ids)) {
        foreach ($attachment_ids as $att_id) {
            $url = wp_get_attachment_image_url((int) $att_id, 'ws-product-detail');
            if (is_string($url) && $url !== '' && !in_array($url, $images, true)) {
                $images[] = $url;
            }
        }
    }

    return $images;
}

/**
 * Minimalist warm-stone SVG data URI fallback when a product lacks media.
 *
 * @param string $label Optional subtle label.
 * @return string
 */
function ws_atelier_placeholder_svg_data_uri(string $label = 'ATELIER'): string {
    $clean = preg_replace('/[^A-Za-z0-9\s\-]/', '', $label);
    $clean = trim((string) $clean);
    if ($clean === '') {
        $clean = 'ATELIER';
    }
    $clean = strtoupper(substr($clean, 0, 24));
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 800" width="600" height="800">'
        . '<rect width="600" height="800" fill="#EFECE6"/>'
        . '<rect x="36" y="36" width="528" height="728" fill="none" stroke="#DCD6CC" stroke-width="1"/>'
        . '<text x="300" y="405" text-anchor="middle" font-family="Georgia, serif" font-size="18" letter-spacing="4" fill="#8C857B">'
        . htmlspecialchars($clean, ENT_QUOTES, 'UTF-8')
        . '</text></svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/**
 * Get product taxonomy term names safely.
 *
 * @param int    $product_id WP Post ID.
 * @param string $taxonomy   Taxonomy slug.
 * @return array<int, WP_Term>
 */
function ws_atelier_get_terms(int $product_id, string $taxonomy): array {
    if (!taxonomy_exists($taxonomy)) {
        return [];
    }
    $terms = get_the_terms($product_id, $taxonomy);
    if (!is_array($terms)) {
        return [];
    }
    return $terms;
}

/**
 * Query ws_product posts with graceful fallback if CPT not yet registered.
 *
 * @param array<string, mixed> $args WP_Query args.
 * @return array<int, WP_Post>
 */
function ws_atelier_query_products(array $args = []): array {
    if (!post_type_exists('ws_product')) {
        return [];
    }

    $defaults = [
        'post_type' => 'ws_product',
        'post_status' => 'publish',
        'posts_per_page' => 12,
        'orderby' => 'date',
        'order' => 'DESC',
    ];

    $query = new WP_Query(array_merge($defaults, $args));
    return is_array($query->posts) ? $query->posts : [];
}
