<?php
declare(strict_types=1);

/**
 * Shared lightweight test harness & JWT/crypto helpers for Webstore PHP test suites.
 * Standalone CLI-compatible (requires only PHP 8.3+ with sqlite3, pdo_sqlite, openssl, json).
 */

final class WsTestFailure extends RuntimeException {}

final class WsTestRunner
{
    /** @var array<int, array{name: string, status: string, error?: string, duration_ms: float}> */
    private array $results = [];
    private string $suiteName;

    public function __construct(string $suiteName)
    {
        $this->suiteName = $suiteName;
    }

    public function test(string $name, callable $fn): void
    {
        $start = microtime(true);
        try {
            $fn();
            $this->results[] = [
                'name' => $name,
                'status' => 'PASS',
                'duration_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
            echo "  [PASS] {$name}\n";
        } catch (Throwable $e) {
            $this->results[] = [
                'name' => $name,
                'status' => 'FAIL',
                'error' => $e->getMessage(),
                'duration_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
            echo "  [FAIL] {$name}\n";
            echo "         " . $e->getMessage() . "\n";
        }
    }

    public function finish(): int
    {
        $passed = 0;
        $failed = 0;
        foreach ($this->results as $r) {
            if ($r['status'] === 'PASS') {
                $passed++;
            } else {
                $failed++;
            }
        }
        $total = $passed + $failed;
        echo "\n==> {$this->suiteName}: {$passed}/{$total} passed";
        if ($failed > 0) {
            echo " ({$failed} failed)";
        }
        echo "\n";
        return $failed === 0 ? 0 : 1;
    }
}

function ws_assert_true(bool $condition, string $message = 'Expected true'): void
{
    if (!$condition) {
        throw new WsTestFailure($message);
    }
}

function ws_assert_false(bool $condition, string $message = 'Expected false'): void
{
    if ($condition) {
        throw new WsTestFailure($message);
    }
}

function ws_assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? "{$message}: " : '';
        throw new WsTestFailure(
            $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function ws_assert_not_same(mixed $unexpected, mixed $actual, string $message = ''): void
{
    if ($unexpected === $actual) {
        $prefix = $message !== '' ? "{$message}: " : '';
        throw new WsTestFailure(
            $prefix . 'Did not expect ' . var_export($unexpected, true)
        );
    }
}

function ws_assert_contains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        $prefix = $message !== '' ? "{$message}: " : '';
        throw new WsTestFailure("{$prefix}Expected string to contain '{$needle}', got '{$haystack}'");
    }
}

function ws_assert_throws(callable $fn, string $expectedExceptionClass = Throwable::class, string $message = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $expectedExceptionClass) {
            return $e;
        }
        throw new WsTestFailure(
            ($message !== '' ? "{$message}: " : '') .
            "Expected exception {$expectedExceptionClass}, got " . get_class($e) . ": {$e->getMessage()}"
        );
    }
    throw new WsTestFailure(
        ($message !== '' ? "{$message}: " : '') . "Expected exception {$expectedExceptionClass}, but none was thrown"
    );
}

function ws_base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function ws_base64url_decode(string $data): string|false
{
    $remainder = strlen($data) % 4;
    if ($remainder !== 0) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

/**
 * Generates an ephemeral RSA-2048 keypair in memory for RS256 JWT tests.
 * Never persists private keys to the repository.
 *
 * @return array{private_pem: string, public_pem: string}
 */
function ws_generate_rsa_keypair(): array
{
    $cfg = [
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ];
    $opensslConf = getenv('OPENSSL_CONF') ?: '/etc/ssl/openssl.cnf';
    if (is_readable($opensslConf)) {
        $cfg['config'] = $opensslConf;
    }

    $res = openssl_pkey_new($cfg);
    if ($res === false) {
        throw new RuntimeException('Failed to generate ephemeral RSA keypair: ' . openssl_error_string());
    }
    $privatePem = '';
    if (!openssl_pkey_export($res, $privatePem, null, $cfg)) {
        throw new RuntimeException('Failed to export ephemeral RSA private key: ' . openssl_error_string());
    }
    $details = openssl_pkey_get_details($res);
    if (!is_array($details) || empty($details['key'])) {
        throw new RuntimeException('Failed to extract RSA public key details');
    }
    return [
        'private_pem' => $privatePem,
        'public_pem' => $details['key'],
    ];
}

/**
 * @param array<string, mixed> $payload
 * @param array<string, mixed> $extraHeader
 */
function ws_sign_jwt_rs256(array $payload, string $privateKeyPem, array $extraHeader = []): string
{
    $header = array_merge(['alg' => 'RS256', 'typ' => 'JWT'], $extraHeader);
    $headerB64 = ws_base64url_encode(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $payloadB64 = ws_base64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $signingInput = "{$headerB64}.{$payloadB64}";

    $signature = '';
    $ok = openssl_sign($signingInput, $signature, $privateKeyPem, OPENSSL_ALGO_SHA256);
    if (!$ok) {
        throw new RuntimeException('openssl_sign failed: ' . openssl_error_string());
    }
    return $signingInput . '.' . ws_base64url_encode($signature);
}

/**
 * @param array<string, mixed> $payload
 */
function ws_sign_jwt_hs256(array $payload, string $secret): string
{
    $header = ['alg' => 'HS256', 'typ' => 'JWT'];
    $headerB64 = ws_base64url_encode(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $payloadB64 = ws_base64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $signingInput = "{$headerB64}.{$payloadB64}";
    $sig = hash_hmac('sha256', $signingInput, $secret, true);
    return $signingInput . '.' . ws_base64url_encode($sig);
}

/**
 * @param array<string, mixed> $payload
 */
function ws_sign_jwt_none(array $payload): string
{
    $header = ['alg' => 'none', 'typ' => 'JWT'];
    $headerB64 = ws_base64url_encode(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $payloadB64 = ws_base64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    return "{$headerB64}.{$payloadB64}.";
}

/**
 * Creates a temporary SQLite file path outside the repository and registers cleanup on shutdown.
 */
function ws_create_temp_sqlite_path(string $prefix = 'ws_test_'): string
{
    $dir = sys_get_temp_dir();
    $path = $dir . '/' . $prefix . bin2hex(random_bytes(8)) . '.sqlite';
    register_shutdown_function(static function () use ($path): void {
        foreach ([$path, $path . '-wal', $path . '-shm', $path . '.backup.sqlite'] as $f) {
            if (file_exists($f)) {
                @unlink($f);
            }
        }
    });
    return $path;
}

/**
 * Applies the canonical LightSQL schema from docs/DATABASE_SQLITE.md to a PDO SQLite connection.
 */
function ws_apply_canonical_schema(PDO $pdo, string $prefix = 'wp_'): void
{
    $statements = [
        "PRAGMA journal_mode = WAL",
        "PRAGMA synchronous = NORMAL",
        "PRAGMA busy_timeout = 5000",
        "PRAGMA foreign_keys = ON",
        "PRAGMA temp_store = MEMORY",
        "PRAGMA cache_size = -16000",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_variants (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            sku TEXT NOT NULL UNIQUE,
            size TEXT NOT NULL DEFAULT '',
            color_name TEXT NOT NULL DEFAULT '',
            color_hex TEXT NOT NULL DEFAULT '',
            price_kopecks INTEGER NOT NULL,
            compare_at_kopecks INTEGER DEFAULT NULL,
            stock_qty INTEGER NOT NULL DEFAULT 0,
            reserved_qty INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE INDEX IF NOT EXISTS idx_ws_variants_product ON {$prefix}ws_variants(product_id, is_active)",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_carts (
            id TEXT PRIMARY KEY,
            user_id INTEGER DEFAULT NULL,
            currency TEXT NOT NULL DEFAULT 'RUB',
            promo_code TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now')),
            expires_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_cart_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cart_id TEXT NOT NULL,
            variant_id INTEGER NOT NULL,
            quantity INTEGER NOT NULL CHECK(quantity > 0),
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now')),
            UNIQUE(cart_id, variant_id),
            FOREIGN KEY (cart_id) REFERENCES {$prefix}ws_carts(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_number TEXT NOT NULL UNIQUE,
            access_token TEXT NOT NULL,
            user_id INTEGER DEFAULT NULL,
            status TEXT NOT NULL DEFAULT 'pending',
            currency TEXT NOT NULL DEFAULT 'RUB',
            subtotal_kopecks INTEGER NOT NULL,
            shipping_kopecks INTEGER NOT NULL DEFAULT 0,
            discount_kopecks INTEGER NOT NULL DEFAULT 0,
            total_kopecks INTEGER NOT NULL,
            customer_name TEXT NOT NULL,
            customer_email TEXT NOT NULL,
            customer_phone TEXT NOT NULL,
            shipping_method TEXT NOT NULL DEFAULT 'courier',
            shipping_address_json TEXT NOT NULL,
            customer_note TEXT DEFAULT '',
            payment_provider TEXT NOT NULL DEFAULT 'tochka',
            payment_mode TEXT DEFAULT 'card,sbp',
            tochka_operation_id TEXT DEFAULT NULL,
            tochka_payment_link TEXT DEFAULT NULL,
            paid_at TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE INDEX IF NOT EXISTS idx_ws_orders_status ON {$prefix}ws_orders(status, created_at)",
        "CREATE INDEX IF NOT EXISTS idx_ws_orders_op ON {$prefix}ws_orders(tochka_operation_id)",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            product_id INTEGER NOT NULL,
            variant_id INTEGER NOT NULL,
            sku TEXT NOT NULL,
            title_snapshot TEXT NOT NULL,
            variant_snapshot TEXT NOT NULL,
            unit_price_kopecks INTEGER NOT NULL,
            quantity INTEGER NOT NULL,
            line_total_kopecks INTEGER NOT NULL,
            FOREIGN KEY (order_id) REFERENCES {$prefix}ws_orders(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_payment_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER DEFAULT NULL,
            provider TEXT NOT NULL DEFAULT 'tochka',
            provider_event_key TEXT NOT NULL UNIQUE,
            operation_id TEXT NOT NULL,
            event_type TEXT NOT NULL,
            status TEXT NOT NULL,
            payment_type TEXT DEFAULT NULL,
            amount_kopecks INTEGER DEFAULT NULL,
            payload_json TEXT NOT NULL,
            received_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_restock_alerts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            variant_id INTEGER NOT NULL,
            email TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'pending',
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            notified_at TEXT DEFAULT NULL,
            UNIQUE(variant_id, email)
        )",
        "CREATE TABLE IF NOT EXISTS {$prefix}ws_subscribers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            locale TEXT NOT NULL DEFAULT 'en',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        )",
    ];

    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }
}

/**
 * Simple HTTP helper using curl for optional live-server integration checks.
 *
 * @param array<string, string> $headers
 * @return array{status: int, body: string, headers: array<string, string>}
 */
function ws_http_request(string $method, string $url, ?string $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException("curl_init failed for {$url}");
    }
    $responseHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$responseHeaders): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ]);
    $formattedHeaders = [];
    foreach ($headers as $k => $v) {
        $formattedHeaders[] = "{$k}: {$v}";
    }
    if ($formattedHeaders !== []) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $respBody = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($respBody === false) {
        throw new RuntimeException("HTTP {$method} {$url} failed: {$err}");
    }

    return [
        'status' => $status,
        'body' => (string) $respBody,
        'headers' => $responseHeaders,
    ];
}
