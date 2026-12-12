<?php
/**
 * PHP built-in server router for WordPress pretty permalinks & SQLite security.
 */

declare(strict_types=1);

$uri  = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$root = $_SERVER['DOCUMENT_ROOT'] ?? getcwd();

// Block direct HTTP access to SQLite database files and dotfiles (.ht.sqlite, .htaccess, etc.)
if (
    preg_match('#(^|/)(\.ht|.*\.sqlite(\-wal|\-shm)?$)#i', $uri) ||
    preg_match('#^/wp-content/database(/|$)#i', $uri)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden';
    return true;
}

$full_path = $root . $uri;

// Serve existing static files directly
if ($uri !== '/' && is_file($full_path)) {
    // Let PHP built-in server serve static assets, or execute .php files directly
    $ext = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile($full_path);
        return true;
    }
    return false;
}

// Redirect /wp-admin without trailing slash
if ($uri === '/wp-admin') {
    header('Location: /wp-admin/', true, 301);
    return true;
}

// Serve directory index.php if present (e.g., /wp-admin/)
if (is_dir($full_path) && is_file(rtrim($full_path, '/') . '/index.php')) {
    $_SERVER['SCRIPT_FILENAME'] = rtrim($full_path, '/') . '/index.php';
    require $_SERVER['SCRIPT_FILENAME'];
    return true;
}

// Route everything else through WordPress front controller for pretty permalinks & REST API
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
require $root . '/index.php';
return true;
