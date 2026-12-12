<?php
/**
 * Plugin Name: Webstore SQLite Tune & Health
 * Description: Applies SQLite WAL/performance pragmas, security headers, and exposes /wp-json/webstore/v1/health.
 * Version: 1.0.0
 */

declare(strict_types=1);

if (!defined('ABSPATH') && !defined('WEBSTORE_STANDALONE_TEST')) {
    exit;
}

/**
 * Detect whether a request arrived over HTTPS (direct TLS or trusted reverse proxy headers).
 *
 * Recognizes HTTPS=on/1, SERVER_PORT=443, HTTP_X_FORWARDED_PROTO starting with https
 * (including comma-separated proxy chains like "https, http"), and HTTP_X_FORWARDED_SSL=on/1.
 *
 * @param array<string, mixed> $server
 */
function webstore_detect_https_from_server(array $server): bool
{
    if (isset($server['HTTPS'])) {
        $https = strtolower(trim((string) $server['HTTPS']));
        if ($https === 'on' || $https === '1') {
            return true;
        }
    }

    if (isset($server['SERVER_PORT']) && trim((string) $server['SERVER_PORT']) === '443') {
        return true;
    }

    if (isset($server['HTTP_X_FORWARDED_PROTO'])) {
        $forwarded_proto = trim((string) $server['HTTP_X_FORWARDED_PROTO']);
        if ($forwarded_proto !== '') {
            $first_proto = strtolower(trim(explode(',', $forwarded_proto)[0]));
            if ($first_proto === 'https') {
                return true;
            }
        }
    }

    if (isset($server['HTTP_X_FORWARDED_SSL'])) {
        $forwarded_ssl = strtolower(trim((string) $server['HTTP_X_FORWARDED_SSL']));
        if ($forwarded_ssl === 'on' || $forwarded_ssl === '1') {
            return true;
        }
    }

    return false;
}

/**
 * Normalize $_SERVER (or a provided server array) for reverse-proxy HTTPS termination.
 *
 * @param array<string, mixed>|null $server
 */
function webstore_apply_forwarded_https(?array &$server = null): bool
{
    if ($server === null) {
        $target = &$_SERVER;
    } else {
        $target = &$server;
    }

    if (!webstore_detect_https_from_server($target)) {
        return false;
    }

    $target['HTTPS'] = 'on';
    if (
        !isset($target['SERVER_PORT'])
        || $target['SERVER_PORT'] === ''
        || isset($target['HTTP_X_FORWARDED_PROTO'])
        || isset($target['HTTP_X_FORWARDED_SSL'])
    ) {
        $target['SERVER_PORT'] = 443;
    }

    return true;
}

/**
 * Check whether the current request is HTTPS via WordPress is_ssl() or server headers.
 *
 * @param array<string, mixed>|null $server
 */
function webstore_is_https_request(?array $server = null): bool
{
    if ($server !== null) {
        return webstore_detect_https_from_server($server);
    }

    if (function_exists('is_ssl') && is_ssl()) {
        return true;
    }

    return webstore_detect_https_from_server($_SERVER);
}

/**
 * Build baseline security headers, adding HSTS strictly on HTTPS requests.
 *
 * @return array<string, string>
 */
function webstore_build_security_headers(bool $is_https): array
{
    $headers = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options'        => 'SAMEORIGIN',
        'Referrer-Policy'        => 'strict-origin-when-cross-origin',
        'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=()',
    ];

    if ($is_https) {
        $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
    }

    return $headers;
}

if (defined('ABSPATH')) {
    webstore_apply_forwarded_https();
}

/**
 * Retrieve a native SQLite PDO connection to the active WordPress SQLite database file.
 * Avoids returning WP_MySQL_On_SQLite (which intercepts PDO::exec/query for MySQL translation).
 */
function webstore_get_sqlite_pdo(): ?PDO
{
    static $native_pdo = null;
    if ($native_pdo instanceof PDO) {
        return $native_pdo;
    }

    // Resolve SQLite file path from sqlite-database-integration constants
    $db_path = null;
    if (defined('FQDB') && is_string(FQDB) && FQDB !== '') {
        $db_path = FQDB;
    } elseif (defined('DB_DIR') && defined('DB_FILE')) {
        $db_path = rtrim((string) DB_DIR, '/') . '/' . ltrim((string) DB_FILE, '/');
    } elseif (defined('WP_CONTENT_DIR') && is_file(WP_CONTENT_DIR . '/database/.ht.sqlite')) {
        $db_path = WP_CONTENT_DIR . '/database/.ht.sqlite';
    }

    if ($db_path === null || !class_exists('PDO')) {
        return null;
    }

    $dir = dirname($db_path);
    if (!is_dir($dir)) {
        return null;
    }

    try {
        $pdo = new PDO('sqlite:' . $db_path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $native_pdo = $pdo;
        return $native_pdo;
    } catch (Throwable $e) {
        error_log('[webstore-sqlite-tune] Failed to open native SQLite PDO: ' . $e->getMessage());
        return null;
    }
}

/**
 * Execute a raw SQLite statement directly on the underlying PDO connection when available.
 */
function webstore_sqlite_exec(string $sql): bool
{
    $pdo = webstore_get_sqlite_pdo();
    if ($pdo instanceof PDO) {
        try {
            $pdo->exec($sql);
            return true;
        } catch (Throwable $e) {
            error_log('[webstore-sqlite-tune] PRAGMA/SQL error: ' . $e->getMessage());
            return false;
        }
    }

    return false;
}

/**
 * Query a single scalar value directly from SQLite PDO.
 */
function webstore_sqlite_scalar(string $sql)
{
    $pdo = webstore_get_sqlite_pdo();
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->query($sql);
            if ($stmt !== false) {
                return $stmt->fetchColumn();
            }
        } catch (Throwable $e) {
            error_log('[webstore-sqlite-tune] Scalar query error: ' . $e->getMessage());
        }
    }

    return null;
}

/**
 * Apply recommended SQLite ("LightSQL") runtime pragmas once per request.
 */
function webstore_apply_sqlite_pragmas(): void
{
    static $applied = false;
    if ($applied) {
        return;
    }

    $pdo = webstore_get_sqlite_pdo();
    if (!$pdo instanceof PDO) {
        return;
    }

    $applied = true;

    $pragmas = [
        'PRAGMA journal_mode = WAL',
        'PRAGMA synchronous = NORMAL',
        'PRAGMA busy_timeout = 5000',
        'PRAGMA foreign_keys = ON',
        'PRAGMA temp_store = MEMORY',
        'PRAGMA cache_size = -16000',
    ];

    foreach ($pragmas as $pragma) {
        try {
            $pdo->exec($pragma);
        } catch (Throwable $e) {
            error_log('[webstore-sqlite-tune] Failed pragma "' . $pragma . '": ' . $e->getMessage());
        }
    }
}

if (function_exists('add_action')) {
    add_action('muplugins_loaded', 'webstore_apply_sqlite_pragmas', 1);
    add_action('init', 'webstore_apply_sqlite_pragmas', 1);
}

/**
 * Emit baseline security headers (plus HSTS over HTTPS) on frontend and REST responses.
 */
function webstore_send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }

    foreach (webstore_build_security_headers(webstore_is_https_request()) as $name => $value) {
        header($name . ': ' . $value);
    }
}

if (function_exists('add_action')) {
    add_action('send_headers', 'webstore_send_security_headers', 1);
}

if (function_exists('add_filter')) {
    add_filter('rest_post_dispatch', static function ($response) {
        if ($response instanceof WP_REST_Response) {
            foreach (webstore_build_security_headers(webstore_is_https_request()) as $name => $value) {
                $response->header($name, $value);
            }
        }
        return $response;
    });
}

/**
 * Register GET /wp-json/webstore/v1/health readiness probe.
 */
if (function_exists('add_action')) {
    add_action('rest_api_init', static function (): void {
        register_rest_route('webstore/v1', '/health', [
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback'            => static function (): WP_REST_Response {
                webstore_apply_sqlite_pragmas();

                global $wp_version;

                $pdo          = webstore_get_sqlite_pdo();
                $engine       = $pdo instanceof PDO ? 'sqlite' : 'mysql';
                $journal_mode = $pdo instanceof PDO ? strtolower((string) webstore_sqlite_scalar('PRAGMA journal_mode')) : null;
                $foreign_keys = $pdo instanceof PDO ? (int) webstore_sqlite_scalar('PRAGMA foreign_keys') : null;
                $busy_timeout = $pdo instanceof PDO ? (int) webstore_sqlite_scalar('PRAGMA busy_timeout') : null;
                $sqlite_ver   = $pdo instanceof PDO ? (string) webstore_sqlite_scalar('SELECT sqlite_version()') : null;

                $tochka_mode = defined('WEBSTORE_TOCHKA_MODE')
                    ? (string) WEBSTORE_TOCHKA_MODE
                    : ((string) getenv('WEBSTORE_TOCHKA_MODE') ?: 'sandbox');

                $db_ok = false;
                if ($pdo instanceof PDO) {
                    $db_ok = ((int) webstore_sqlite_scalar('SELECT 1')) === 1;
                } else {
                    global $wpdb;
                    $db_ok = isset($wpdb) && ((int) $wpdb->get_var('SELECT 1')) === 1;
                }

                $status_code = $db_ok ? 200 : 503;

                return new WP_REST_Response([
                    'status'         => $db_ok ? 'ok' : 'degraded',
                    'engine'         => $engine,
                    'sqlite_version' => $sqlite_ver,
                    'journal_mode'   => $journal_mode,
                    'foreign_keys'   => $foreign_keys,
                    'busy_timeout'   => $busy_timeout,
                    'php_version'    => PHP_VERSION,
                    'wp_version'     => $wp_version ?? 'unknown',
                    'tochka_mode'    => $tochka_mode,
                    'https'          => webstore_is_https_request(),
                    'site_url'       => function_exists('site_url') ? (string) site_url() : '',
                    'home_url'       => function_exists('home_url') ? (string) home_url() : '',
                    'timestamp'      => gmdate('c'),
                ], $status_code);
            },
        ]);
    });
}
