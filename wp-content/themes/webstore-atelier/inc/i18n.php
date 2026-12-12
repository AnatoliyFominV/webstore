<?php
/**
 * Whisper-quiet bilingual RU | EN locale helper (?lang=ru|en + ws_lang cookie).
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Determine active storefront locale ('en' or 'ru').
 *
 * @return string
 */
function ws_atelier_lang(): string {
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }

    if (isset($_GET['lang'])) {
        $q = strtolower(sanitize_key((string) wp_unslash($_GET['lang'])));
        if ($q === 'ru' || $q === 'en') {
            $resolved = $q;
            return $resolved;
        }
    }

    if (isset($_COOKIE['ws_lang'])) {
        $c = strtolower(sanitize_key((string) wp_unslash($_COOKIE['ws_lang'])));
        if ($c === 'ru' || $c === 'en') {
            $resolved = $c;
            return $resolved;
        }
    }

    $resolved = 'en';
    return $resolved;
}

/**
 * Build cookie options for ws_lang persistence.
 *
 * @return array{expires: int, path: string, secure: bool, httponly: bool, samesite: string}
 */
function ws_atelier_lang_cookie_options(): array {
    return [
        'expires' => time() + (30 * DAY_IN_SECONDS),
        'path' => '/',
        'secure' => function_exists('is_ssl') && is_ssl(),
        'httponly' => false,
        'samesite' => 'Lax',
    ];
}

/**
 * Persist explicit ?lang=ru|en query parameter to ws_lang cookie.
 */
function ws_atelier_persist_lang_cookie(): void {
    if (!isset($_GET['lang']) || headers_sent()) {
        return;
    }
    $q = strtolower(sanitize_key((string) wp_unslash($_GET['lang'])));
    if ($q !== 'ru' && $q !== 'en') {
        return;
    }
    setcookie('ws_lang', $q, ws_atelier_lang_cookie_options());
    $_COOKIE['ws_lang'] = $q;
}
if (function_exists('add_action')) {
    add_action('init', 'ws_atelier_persist_lang_cookie', 1);
}

/**
 * Update <html lang="..."> when Russian locale is active.
 *
 * @param string $output Existing language attributes.
 * @return string
 */
function ws_atelier_language_attributes(string $output): string {
    if (ws_atelier_lang() === 'ru') {
        return 'lang="ru-RU"';
    }
    return $output;
}
add_filter('language_attributes', 'ws_atelier_language_attributes');

/**
 * Translate a UI string pair between English and Russian.
 *
 * @param string $en English string.
 * @param string $ru Russian string.
 * @return string
 */
function ws_t(string $en, string $ru): string {
    return ws_atelier_lang() === 'ru' ? $ru : $en;
}

/**
 * Build URL for switching current page to target locale.
 *
 * @param string $target 'ru' or 'en'.
 * @return string
 */
function ws_atelier_lang_url(string $target): string {
    $req_uri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/';
    $req_uri = '/' . ltrim($req_uri, '/');
    $current = (string) home_url($req_uri);
    $clean = (string) remove_query_arg('lang', $current);
    $url = (string) add_query_arg('lang', $target === 'ru' ? 'ru' : 'en', $clean);

    if (function_exists('ws_atelier_canonicalize_url')) {
        return ws_atelier_canonicalize_url($url);
    }
    if (function_exists('is_ssl') && is_ssl() && function_exists('set_url_scheme')) {
        return (string) set_url_scheme($url, 'https');
    }
    return $url;
}
