<?php
/**
 * Theme Header — Makie-inspired borderless gallery header.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$shop_url = ws_atelier_page_url('shop');
$lookbook_url = ws_atelier_page_url('lookbook');
$about_url = ws_atelier_page_url('about');
$site_name = get_bloginfo('name') ?: 'ATELIER';

$initial_cart_count = 0;
if (function_exists('ws_get_current_cart')) {
    $cart = ws_get_current_cart();
    if (is_array($cart) && isset($cart['item_count'])) {
        $initial_cart_count = (int) $cart['item_count'];
    }
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>

<a class="ws-skip-link" href="#ws-main-content"><?php esc_html_e('Skip to content', 'webstore-atelier'); ?></a>

<header class="ws-header" data-ws-header>
    <div class="ws-header__inner">
        <div class="ws-header__left">
            <a class="ws-brand" href="<?php echo esc_url(home_url('/')); ?>">
                <?php echo esc_html($site_name); ?>
            </a>

            <nav class="ws-nav" aria-label="<?php esc_attr_e('Primary navigation', 'webstore-atelier'); ?>">
                <a class="ws-nav__link<?php echo (is_page('shop') || is_post_type_archive('ws_product')) ? ' is-active' : ''; ?>" href="<?php echo esc_url($shop_url); ?>">
                    <?php esc_html_e('Shop', 'webstore-atelier'); ?>
                </a>
                <a class="ws-nav__link" href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>">
                    <?php esc_html_e('Women', 'webstore-atelier'); ?>
                </a>
                <a class="ws-nav__link" href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>">
                    <?php esc_html_e('Men', 'webstore-atelier'); ?>
                </a>
                <a class="ws-nav__link" href="<?php echo esc_url(add_query_arg('category', 'accessories', $shop_url)); ?>">
                    <?php esc_html_e('Accessories', 'webstore-atelier'); ?>
                </a>
                <a class="ws-nav__link<?php echo is_page('lookbook') ? ' is-active' : ''; ?>" href="<?php echo esc_url($lookbook_url); ?>">
                    <?php esc_html_e('Lookbook', 'webstore-atelier'); ?>
                </a>
                <a class="ws-nav__link<?php echo is_page('about') ? ' is-active' : ''; ?>" href="<?php echo esc_url($about_url); ?>">
                    <?php esc_html_e('About', 'webstore-atelier'); ?>
                </a>
            </nav>
        </div>

        <div class="ws-header__right">
            <button
                type="button"
                class="ws-search-trigger"
                aria-label="<?php esc_attr_e('Search catalog', 'webstore-atelier'); ?>"
                aria-controls="ws-search-drawer"
                aria-expanded="false"
                data-ws-search-toggle
            >
                <span class="ws-search-trigger__label"><?php esc_html_e('SEARCH', 'webstore-atelier'); ?></span>
                <svg class="ws-search-trigger__icon" width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true">
                    <circle cx="7" cy="7" r="5"></circle>
                    <line x1="10.8" y1="10.8" x2="14.5" y2="14.5"></line>
                </svg>
            </button>

            <button
                type="button"
                class="ws-icon-btn ws-header__menu-toggle"
                aria-label="<?php esc_attr_e('Open menu', 'webstore-atelier'); ?>"
                aria-expanded="false"
                aria-controls="ws-mobile-nav"
                data-ws-mobile-nav-open
            >
                <span class="ws-hamburger" aria-hidden="true"><span></span><span></span><span></span></span>
            </button>

            <button
                type="button"
                class="ws-bag-trigger"
                aria-label="<?php esc_attr_e('Open shopping bag', 'webstore-atelier'); ?>"
                aria-controls="ws-cart-drawer"
                aria-expanded="false"
                data-ws-cart-open
            >
                <span><?php esc_html_e('CART', 'webstore-atelier'); ?> (<span data-ws-cart-count><?php echo esc_html((string) $initial_cart_count); ?></span>)</span>
            </button>
        </div>
    </div>
</header>

<div class="ws-search-drawer" id="ws-search-drawer" hidden aria-hidden="true">
    <div class="ws-search-drawer__inner">
        <form class="ws-search-drawer__form" role="search" data-ws-search-form>
            <label class="ws-sr-only" for="ws-search-input"><?php esc_html_e('Search products', 'webstore-atelier'); ?></label>
            <input
                id="ws-search-input"
                class="ws-search-drawer__input"
                type="search"
                name="search"
                autocomplete="off"
                placeholder="<?php esc_attr_e('Search pieces, fabrics, colors…', 'webstore-atelier'); ?>"
                data-ws-search-input
            >
            <button type="button" class="ws-close-btn" aria-label="<?php esc_attr_e('Close search', 'webstore-atelier'); ?>" data-ws-search-close>&times;</button>
        </form>
        <div class="ws-search-drawer__results" data-ws-search-results></div>
    </div>
</div>

<div class="ws-mobile-nav" id="ws-mobile-nav" hidden aria-hidden="true">
    <div class="ws-mobile-nav__backdrop" data-ws-mobile-nav-close></div>
    <div class="ws-mobile-nav__panel" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Navigation menu', 'webstore-atelier'); ?>">
        <div class="ws-mobile-nav__head">
            <span class="ws-mobile-nav__title"><?php esc_html_e('Menu', 'webstore-atelier'); ?></span>
            <button type="button" class="ws-close-btn" aria-label="<?php esc_attr_e('Close menu', 'webstore-atelier'); ?>" data-ws-mobile-nav-close>&times;</button>
        </div>
        <nav class="ws-mobile-nav__links">
            <a href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('Shop All', 'webstore-atelier'); ?></a>
            <a href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>"><?php esc_html_e('Women', 'webstore-atelier'); ?></a>
            <a href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>"><?php esc_html_e('Men', 'webstore-atelier'); ?></a>
            <a href="<?php echo esc_url(add_query_arg('category', 'accessories', $shop_url)); ?>"><?php esc_html_e('Accessories', 'webstore-atelier'); ?></a>
            <a href="<?php echo esc_url($lookbook_url); ?>"><?php esc_html_e('Lookbook', 'webstore-atelier'); ?></a>
            <a href="<?php echo esc_url($about_url); ?>"><?php esc_html_e('About', 'webstore-atelier'); ?></a>
        </nav>
    </div>
</div>

<main id="ws-main-content" class="ws-main">
