<?php
/**
 * Webstore Atelier theme setup and asset loading.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('WEBSTORE_ATELIER_VERSION', '1.0.0');
define('WEBSTORE_ATELIER_DIR', get_template_directory());
define('WEBSTORE_ATELIER_URI', get_template_directory_uri());

require_once WEBSTORE_ATELIER_DIR . '/inc/helpers.php';
require_once WEBSTORE_ATELIER_DIR . '/inc/i18n.php';
require_once WEBSTORE_ATELIER_DIR . '/inc/seo.php';

/**
 * Theme supports & navigation menus.
 */
function ws_atelier_setup(): void {
    remove_action('wp_head', 'rel_canonical');

    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', [
        'search-form',
        'gallery',
        'caption',
        'style',
        'script',
    ]);
    add_theme_support('responsive-embeds');

    add_image_size('ws-product-card', 720, 960, true);
    add_image_size('ws-product-detail', 1200, 1600, false);
    add_image_size('ws-editorial-hero', 1920, 1280, true);

    register_nav_menus([
        'primary' => __('Primary Navigation', 'webstore-atelier'),
        'footer_shop' => __('Footer Shop', 'webstore-atelier'),
        'footer_info' => __('Footer Information', 'webstore-atelier'),
    ]);
}
add_action('after_setup_theme', 'ws_atelier_setup');

/**
 * Enqueue editorial fonts, design tokens, styles, and vanilla JS modules.
 */
function ws_atelier_enqueue_assets(): void {
    $ver = WEBSTORE_ATELIER_VERSION;

    // Cyrillic-ready Makie-inspired serif pairing (Cormorant SC + Cormorant Garamond) + tabular Inter
    wp_enqueue_style(
        'ws-atelier-fonts',
        'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=Cormorant+SC:wght@400;500;600&family=Inter:wght@400;500&display=swap',
        [],
        null
    );

    wp_enqueue_style(
        'ws-atelier-tokens',
        WEBSTORE_ATELIER_URI . '/assets/css/tokens.css',
        [],
        $ver
    );

    wp_enqueue_style(
        'ws-atelier-main',
        WEBSTORE_ATELIER_URI . '/assets/css/main.css',
        ['ws-atelier-tokens'],
        $ver
    );

    wp_enqueue_script(
        'ws-atelier-api',
        WEBSTORE_ATELIER_URI . '/assets/js/api.js',
        [],
        $ver,
        true
    );

    wp_enqueue_script(
        'ws-atelier-cart',
        WEBSTORE_ATELIER_URI . '/assets/js/cart.js',
        ['ws-atelier-api'],
        $ver,
        true
    );

    wp_enqueue_script(
        'ws-atelier-main',
        WEBSTORE_ATELIER_URI . '/assets/js/main.js',
        ['ws-atelier-cart'],
        $ver,
        true
    );

    if (is_page('shop') || is_post_type_archive('ws_product') || is_tax('ws_category') || is_tax('ws_season') || is_tax('ws_material')) {
        wp_enqueue_script(
            'ws-atelier-shop',
            WEBSTORE_ATELIER_URI . '/assets/js/shop.js',
            ['ws-atelier-api', 'ws-atelier-cart'],
            $ver,
            true
        );
    }

    if (is_singular('ws_product')) {
        wp_enqueue_script(
            'ws-atelier-pdp',
            WEBSTORE_ATELIER_URI . '/assets/js/pdp.js',
            ['ws-atelier-api', 'ws-atelier-cart'],
            $ver,
            true
        );
    }

    if (is_page('checkout') || is_page('order-confirmation') || is_page('track-order')) {
        wp_enqueue_script(
            'ws-atelier-checkout',
            WEBSTORE_ATELIER_URI . '/assets/js/checkout.js',
            ['ws-atelier-api', 'ws-atelier-cart'],
            $ver,
            true
        );
    }

    wp_localize_script('ws-atelier-api', 'WebstoreConfig', [
        'restUrl' => esc_url_raw(ws_atelier_canonicalize_url((string) rest_url('webstore/v1'))),
        'nonce' => wp_create_nonce('wp_rest'),
        'homeUrl' => esc_url_raw(ws_atelier_canonicalize_url((string) home_url('/'))),
        'shopUrl' => esc_url_raw(ws_atelier_canonicalize_url(ws_atelier_page_url('shop'))),
        'checkoutUrl' => esc_url_raw(ws_atelier_canonicalize_url(ws_atelier_page_url('checkout'))),
        'orderConfirmationUrl' => esc_url_raw(ws_atelier_canonicalize_url(ws_atelier_page_url('order-confirmation'))),
        'clientServiceUrl' => esc_url_raw(ws_atelier_canonicalize_url(ws_atelier_page_url('client-service'))),
        'trackOrderUrl' => esc_url_raw(ws_atelier_canonicalize_url(ws_atelier_page_url('track-order'))),
        'lang' => ws_atelier_lang(),
        'freeShippingThresholdKopecks' => 1500000,
        'currency' => 'RUB',
        'currencySymbol' => '₽',
    ]);
}
add_action('wp_enqueue_scripts', 'ws_atelier_enqueue_assets');

/**
 * Add semantic body classes.
 *
 * @param array<int, string> $classes Existing classes.
 * @return array<int, string>
 */
function ws_atelier_body_classes(array $classes): array {
    if (is_front_page()) {
        $classes[] = 'ws-is-home';
    }
    if (is_singular('ws_product')) {
        $classes[] = 'ws-is-pdp';
    }
    if (is_page('checkout')) {
        $classes[] = 'ws-is-checkout';
    }
    return $classes;
}
add_filter('body_class', 'ws_atelier_body_classes');

/**
 * Resolve page templates for standard slugs even if page template meta is unset.
 *
 * @param string $template Resolved template path.
 * @return string
 */
function ws_atelier_template_include(string $template): string {
    if (is_page('shop')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-shop.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    if (is_page('checkout')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-checkout.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    if (is_page('order-confirmation')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-order-confirmation.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    if (is_page('lookbook')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-lookbook.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    if (is_page('about')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-about.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    if (is_page('client-service')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-client-service.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    if (is_page('track-order')) {
        $custom = WEBSTORE_ATELIER_DIR . '/page-track-order.php';
        if (file_exists($custom)) {
            return $custom;
        }
    }
    return $template;
}
add_filter('template_include', 'ws_atelier_template_include', 20);
