<?php
/**
 * Theme Header — Makie-inspired borderless gallery header with RU | EN switcher.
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
$client_service_url = ws_atelier_page_url('client-service');
$track_order_url = ws_atelier_page_url('track-order');
$site_name = get_bloginfo('name') ?: 'ATELIER';
$cur_lang = ws_atelier_lang();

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

<a class="ws-skip-link" href="#ws-main-content"><?php echo esc_html(ws_t('Skip to content', 'Перейти к содержимому')); ?></a>

<header class="ws-header" data-ws-header>
    <div class="ws-header__inner">
        <div class="ws-header__left">
            <a class="ws-brand" href="<?php echo esc_url(home_url('/')); ?>">
                <?php echo esc_html($site_name); ?>
            </a>

            <nav class="ws-nav" aria-label="<?php echo esc_attr(ws_t('Primary navigation', 'Основная навигация')); ?>">
                <a class="ws-nav__link<?php echo (is_page('shop') || is_post_type_archive('ws_product')) ? ' is-active' : ''; ?>" href="<?php echo esc_url($shop_url); ?>">
                    <?php echo esc_html(ws_t('Shop', 'Магазин')); ?>
                </a>
                <a class="ws-nav__link" href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>">
                    <?php echo esc_html(ws_t('Women', 'Женское')); ?>
                </a>
                <a class="ws-nav__link" href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>">
                    <?php echo esc_html(ws_t('Men', 'Мужское')); ?>
                </a>
                <a class="ws-nav__link" href="<?php echo esc_url(add_query_arg('category', 'accessories', $shop_url)); ?>">
                    <?php echo esc_html(ws_t('Accessories', 'Аксессуары')); ?>
                </a>
                <a class="ws-nav__link<?php echo is_page('lookbook') ? ' is-active' : ''; ?>" href="<?php echo esc_url($lookbook_url); ?>">
                    <?php echo esc_html(ws_t('Lookbook', 'Лукбук')); ?>
                </a>
                <a class="ws-nav__link<?php echo is_page('about') ? ' is-active' : ''; ?>" href="<?php echo esc_url($about_url); ?>">
                    <?php echo esc_html(ws_t('About', 'О бренде')); ?>
                </a>
            </nav>
        </div>

        <div class="ws-header__right">
            <span class="ws-lang-switch ws-lang-switch--desktop" aria-label="<?php echo esc_attr(ws_t('Language switcher', 'Выбор языка')); ?>">
                <a
                    href="<?php echo esc_url(ws_atelier_lang_url('ru')); ?>"
                    class="ws-lang-switch__link<?php echo $cur_lang === 'ru' ? ' is-active' : ''; ?>"
                    data-ws-lang="ru"
                    <?php echo $cur_lang === 'ru' ? 'aria-current="true"' : ''; ?>
                >RU</a>
                <span class="ws-lang-switch__sep" aria-hidden="true">|</span>
                <a
                    href="<?php echo esc_url(ws_atelier_lang_url('en')); ?>"
                    class="ws-lang-switch__link<?php echo $cur_lang === 'en' ? ' is-active' : ''; ?>"
                    data-ws-lang="en"
                    <?php echo $cur_lang === 'en' ? 'aria-current="true"' : ''; ?>
                >EN</a>
            </span>

            <button
                type="button"
                class="ws-search-trigger"
                aria-label="<?php echo esc_attr(ws_t('Search catalog', 'Поиск по каталогу')); ?>"
                aria-controls="ws-search-drawer"
                aria-expanded="false"
                data-ws-search-toggle
            >
                <span class="ws-search-trigger__label"><?php echo esc_html(ws_t('SEARCH', 'ПОИСК')); ?></span>
                <svg class="ws-search-trigger__icon" width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.2" aria-hidden="true">
                    <circle cx="7" cy="7" r="5"></circle>
                    <line x1="10.8" y1="10.8" x2="14.5" y2="14.5"></line>
                </svg>
            </button>

            <button
                type="button"
                class="ws-icon-btn ws-header__menu-toggle"
                aria-label="<?php echo esc_attr(ws_t('Open menu', 'Открыть меню')); ?>"
                aria-expanded="false"
                aria-controls="ws-mobile-nav"
                data-ws-mobile-nav-open
            >
                <span class="ws-hamburger" aria-hidden="true"><span></span><span></span><span></span></span>
            </button>

            <button
                type="button"
                class="ws-bag-trigger"
                aria-label="<?php echo esc_attr(ws_t('Open shopping bag', 'Открыть корзину')); ?>"
                aria-controls="ws-cart-drawer"
                aria-expanded="false"
                data-ws-cart-open
            >
                <span><?php echo esc_html(ws_t('CART', 'КОРЗИНА')); ?> (<span data-ws-cart-count><?php echo esc_html((string) $initial_cart_count); ?></span>)</span>
            </button>
        </div>
    </div>
</header>

<div class="ws-search-drawer" id="ws-search-drawer" hidden aria-hidden="true">
    <div class="ws-search-drawer__inner">
        <form class="ws-search-drawer__form" role="search" data-ws-search-form>
            <label class="ws-sr-only" for="ws-search-input"><?php echo esc_html(ws_t('Search products', 'Поиск товаров')); ?></label>
            <input
                id="ws-search-input"
                class="ws-search-drawer__input"
                type="search"
                name="search"
                autocomplete="off"
                placeholder="<?php echo esc_attr(ws_t('Search pieces, fabrics, colors…', 'Поиск изделий, тканей, оттенков…')); ?>"
                data-ws-search-input
            >
            <button type="button" class="ws-close-btn" aria-label="<?php echo esc_attr(ws_t('Close search', 'Закрыть поиск')); ?>" data-ws-search-close>&times;</button>
        </form>
        <div class="ws-search-drawer__results" data-ws-search-results></div>
    </div>
</div>

<div class="ws-mobile-nav" id="ws-mobile-nav" hidden aria-hidden="true">
    <div class="ws-mobile-nav__backdrop" data-ws-mobile-nav-close></div>
    <div class="ws-mobile-nav__panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr(ws_t('Navigation menu', 'Меню навигации')); ?>">
        <div class="ws-mobile-nav__head">
            <span class="ws-mobile-nav__title"><?php echo esc_html(ws_t('Menu', 'Меню')); ?></span>
            <button type="button" class="ws-close-btn" aria-label="<?php echo esc_attr(ws_t('Close menu', 'Закрыть меню')); ?>" data-ws-mobile-nav-close>&times;</button>
        </div>
        <nav class="ws-mobile-nav__links">
            <a href="<?php echo esc_url($shop_url); ?>"><?php echo esc_html(ws_t('Shop All', 'Все изделия')); ?></a>
            <a href="<?php echo esc_url(add_query_arg('category', 'women', $shop_url)); ?>"><?php echo esc_html(ws_t('Women', 'Женское')); ?></a>
            <a href="<?php echo esc_url(add_query_arg('category', 'men', $shop_url)); ?>"><?php echo esc_html(ws_t('Men', 'Мужское')); ?></a>
            <a href="<?php echo esc_url(add_query_arg('category', 'accessories', $shop_url)); ?>"><?php echo esc_html(ws_t('Accessories', 'Аксессуары')); ?></a>
            <a href="<?php echo esc_url($lookbook_url); ?>"><?php echo esc_html(ws_t('Lookbook', 'Лукбук')); ?></a>
            <a href="<?php echo esc_url($about_url); ?>"><?php echo esc_html(ws_t('About', 'О бренде')); ?></a>
            <a href="<?php echo esc_url($client_service_url); ?>"><?php echo esc_html(ws_t('Client Service', 'Клиентский сервис')); ?></a>
            <a href="<?php echo esc_url($track_order_url); ?>"><?php echo esc_html(ws_t('Track Order', 'Отследить заказ')); ?></a>
        </nav>
        <div class="ws-mobile-nav__lang">
            <span class="ws-lang-switch" aria-label="<?php echo esc_attr(ws_t('Language switcher', 'Выбор языка')); ?>">
                <a href="<?php echo esc_url(ws_atelier_lang_url('ru')); ?>" class="ws-lang-switch__link<?php echo $cur_lang === 'ru' ? ' is-active' : ''; ?>" data-ws-lang="ru">RU</a>
                <span class="ws-lang-switch__sep" aria-hidden="true">|</span>
                <a href="<?php echo esc_url(ws_atelier_lang_url('en')); ?>" class="ws-lang-switch__link<?php echo $cur_lang === 'en' ? ' is-active' : ''; ?>" data-ws-lang="en">EN</a>
            </span>
        </div>
    </div>
</div>

<main id="ws-main-content" class="ws-main">
