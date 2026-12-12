<?php
declare(strict_types=1);

/**
 * SQLite ("LightSQL") Core Test Suite
 *
 * Verifies:
 *  1. SQLite extensions, WAL mode, foreign_keys, busy_timeout, synchronous pragmas
 *  2. Canonical schema creation & idempotent re-runs (`wp_ws_*` tables & indexes)
 *  3. Variant CRUD, unique SKU, stock availability, reservation & oversell prevention
 *  4. Exact integer kopecks arithmetic & boundary ruble conversion (zero float drift)
 *  5. Cart lifecycle (add, upsert, update, delete, CHECK(quantity > 0), CASCADE delete)
 *  6. Order creation, immutable item snapshots, status transitions & CASCADE delete
 *  7. Hot online backup via VACUUM INTO under active WAL mode
 *  8. Optional live REST API integration checks when WEBSTORE_TEST_URL is set
 */

require_once __DIR__ . '/bootstrap.php';

if (!defined('WEBSTORE_STANDALONE_TEST')) {
    define('WEBSTORE_STANDALONE_TEST', true);
}

$muPluginPath = dirname(__DIR__) . '/wp-content/mu-plugins/webstore-sqlite-tune.php';
if (is_file($muPluginPath)) {
    require_once $muPluginPath;
}

$runner = new WsTestRunner('SQLite Core Suite');
$dbPath = ws_create_temp_sqlite_path('ws_sqlite_core_');

$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// ---------------------------------------------------------------------------
// 1. Engine & Pragmas
// ---------------------------------------------------------------------------
$runner->test('SQLite3 and PDO_SQLite extensions are loaded', static function (): void {
    ws_assert_true(extension_loaded('pdo_sqlite'), 'pdo_sqlite must be loaded');
    ws_assert_true(extension_loaded('sqlite3'), 'sqlite3 must be loaded');
});

$runner->test('Schema creation applies WAL mode, foreign_keys=ON, busy_timeout=5000', static function () use ($pdo): void {
    ws_apply_canonical_schema($pdo);

    $journalMode = strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn());
    ws_assert_same('wal', $journalMode, 'journal_mode');

    $foreignKeys = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
    ws_assert_same(1, $foreignKeys, 'foreign_keys');

    $busyTimeout = (int) $pdo->query('PRAGMA busy_timeout')->fetchColumn();
    ws_assert_same(5000, $busyTimeout, 'busy_timeout');

    $synchronous = (int) $pdo->query('PRAGMA synchronous')->fetchColumn();
    ws_assert_same(1, $synchronous, 'synchronous (1 = NORMAL)');
});

$runner->test('All 8 custom tables and 3 indexes exist and migration is idempotent', static function () use ($pdo): void {
    // Re-running schema must succeed without error
    ws_apply_canonical_schema($pdo);

    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'wp_ws_%'")
        ->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);

    $expectedTables = [
        'wp_ws_cart_items',
        'wp_ws_carts',
        'wp_ws_order_items',
        'wp_ws_orders',
        'wp_ws_payment_events',
        'wp_ws_restock_alerts',
        'wp_ws_subscribers',
        'wp_ws_variants',
    ];
    ws_assert_same($expectedTables, $tables, 'Expected custom LightSQL tables');

    $indexes = $pdo->query("SELECT name FROM sqlite_master WHERE type='index' AND name LIKE 'idx_ws_%'")
        ->fetchAll(PDO::FETCH_COLUMN);
    sort($indexes);

    ws_assert_same(
        ['idx_ws_orders_op', 'idx_ws_orders_status', 'idx_ws_variants_product'],
        $indexes,
        'Expected custom LightSQL indexes'
    );
});

// ---------------------------------------------------------------------------
// 2. Variants & Stock Checks
// ---------------------------------------------------------------------------
$runner->test('Variant insert, unique SKU constraint, and available stock calculation', static function () use ($pdo): void {
    $stmt = $pdo->prepare(
        'INSERT INTO wp_ws_variants (product_id, sku, size, color_name, color_hex, price_kopecks, compare_at_kopecks, stock_qty, reserved_qty, is_active, sort_order)
         VALUES (:product_id, :sku, :size, :color_name, :color_hex, :price, :compare_at, :stock, :reserved, 1, :sort)'
    );
    $stmt->execute([
        ':product_id' => 101,
        ':sku' => 'ATELIER-COAT-OAT-M',
        ':size' => 'M',
        ':color_name' => 'Oat',
        ':color_hex' => '#DDD6CC',
        ':price' => 1490000, // 14,900.00 RUB
        ':compare_at' => 1850000,
        ':stock' => 5,
        ':reserved' => 0,
        ':sort' => 1,
    ]);
    $stmt->execute([
        ':product_id' => 102,
        ':sku' => 'ATELIER-KNIT-BLK-S',
        ':size' => 'S',
        ':color_name' => 'Charcoal',
        ':color_hex' => '#262422',
        ':price' => 895050, // 8,950.50 RUB
        ':compare_at' => null,
        ':stock' => 2,
        ':reserved' => 1,
        ':sort' => 2,
    ]);

    // Duplicate SKU must fail UNIQUE constraint
    ws_assert_throws(static function () use ($stmt): void {
        $stmt->execute([
            ':product_id' => 101,
            ':sku' => 'ATELIER-COAT-OAT-M',
            ':size' => 'L',
            ':color_name' => 'Oat',
            ':color_hex' => '#DDD6CC',
            ':price' => 1490000,
            ':compare_at' => null,
            ':stock' => 3,
            ':reserved' => 0,
            ':sort' => 3,
        ]);
    }, PDOException::class, 'Duplicate SKU must violate UNIQUE constraint');

    $row = $pdo->query("SELECT stock_qty, reserved_qty, (stock_qty - reserved_qty) AS available_qty FROM wp_ws_variants WHERE sku = 'ATELIER-KNIT-BLK-S'")
        ->fetch();
    ws_assert_same(2, (int) $row['stock_qty']);
    ws_assert_same(1, (int) $row['reserved_qty']);
    ws_assert_same(1, (int) $row['available_qty']);
});

$runner->test('Atomic stock reservation prevents overselling and finalizes cleanly', static function () use ($pdo): void {
    $reserve = static function (PDO $pdo, string $sku, int $qty): bool {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE wp_ws_variants
                 SET reserved_qty = reserved_qty + :qty, updated_at = datetime(\'now\')
                 WHERE sku = :sku AND is_active = 1 AND (stock_qty - reserved_qty) >= :qty_check'
            );
            $stmt->bindValue(':qty', $qty, PDO::PARAM_INT);
            $stmt->bindValue(':sku', $sku, PDO::PARAM_STR);
            $stmt->bindValue(':qty_check', $qty, PDO::PARAM_INT);
            $stmt->execute();
            $updated = $stmt->rowCount();
            if ($updated !== 1) {
                $pdo->rollBack();
                return false;
            }
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    };

    // SKU ATELIER-COAT-OAT-M has stock_qty=5, reserved_qty=0
    ws_assert_true($reserve($pdo, 'ATELIER-COAT-OAT-M', 3), 'Reserving 3 of 5 should succeed');
    ws_assert_false($reserve($pdo, 'ATELIER-COAT-OAT-M', 3), 'Reserving 3 more when only 2 available must fail');
    ws_assert_true($reserve($pdo, 'ATELIER-COAT-OAT-M', 2), 'Reserving remaining 2 should succeed');
    ws_assert_false($reserve($pdo, 'ATELIER-COAT-OAT-M', 1), 'Reserving when 0 available must fail');

    // Finalize 3 units on payment (deduct both stock_qty and reserved_qty)
    $finalize = $pdo->prepare(
        'UPDATE wp_ws_variants
         SET stock_qty = stock_qty - :qty, reserved_qty = MAX(0, reserved_qty - :qty2)
         WHERE sku = :sku AND stock_qty >= :qty3'
    );
    $finalize->bindValue(':qty', 3, PDO::PARAM_INT);
    $finalize->bindValue(':qty2', 3, PDO::PARAM_INT);
    $finalize->bindValue(':qty3', 3, PDO::PARAM_INT);
    $finalize->bindValue(':sku', 'ATELIER-COAT-OAT-M', PDO::PARAM_STR);
    $finalize->execute();
    ws_assert_same(1, $finalize->rowCount());

    $row = $pdo->query("SELECT stock_qty, reserved_qty FROM wp_ws_variants WHERE sku = 'ATELIER-COAT-OAT-M'")->fetch();
    ws_assert_same(2, (int) $row['stock_qty'], 'Remaining physical stock after 3 paid');
    ws_assert_same(2, (int) $row['reserved_qty'], 'Remaining reserved stock');

    // Release remaining 2 reserved units (e.g. cancelled checkout)
    $pdo->exec("UPDATE wp_ws_variants SET reserved_qty = MAX(0, reserved_qty - 2) WHERE sku = 'ATELIER-COAT-OAT-M'");
    $row = $pdo->query("SELECT stock_qty, reserved_qty FROM wp_ws_variants WHERE sku = 'ATELIER-COAT-OAT-M'")->fetch();
    ws_assert_same(2, (int) $row['stock_qty']);
    ws_assert_same(0, (int) $row['reserved_qty']);
});

// ---------------------------------------------------------------------------
// 3. Kopecks Arithmetic (Zero Float Drift)
// ---------------------------------------------------------------------------
$runner->test('Integer kopecks arithmetic avoids floating-point drift and serializes cleanly to RUB', static function (): void {
    $toRubles = static fn (int $kopecks): float => round($kopecks / 100, 2);
    $fromRubles = static fn (float|int|string $rubles): int => (int) round(((float) $rubles) * 100);

    // Classic IEEE 754 float trap: 19.99 * 3 + 0.10 + 0.20
    $line1 = 1999 * 3;      // 5997 kopecks = 59.97 RUB
    $line2 = 10 + 20;       // 30 kopecks = 0.30 RUB
    $shipping = 50000;      // 500.00 RUB
    $discount = 10000;      // 100.00 RUB
    $subtotal = $line1 + $line2; // 6027 kopecks = 60.27 RUB
    $total = max(0, $subtotal + $shipping - $discount); // 46027 kopecks = 460.27 RUB

    ws_assert_same(6027, $subtotal, 'Subtotal in kopecks');
    ws_assert_same(46027, $total, 'Total in kopecks');
    ws_assert_same(460.27, $toRubles($total), 'Total in RUB');
    ws_assert_same(46027, $fromRubles('460.27'), 'Round-trip RUB -> kopecks');

    // Edge case: 14900.00 RUB + 8950.50 RUB * 2 = 32801.00 RUB
    $coatSubtotal = 1490000 + (895050 * 2);
    ws_assert_same(3280100, $coatSubtotal);
    ws_assert_same(32801.0, $toRubles($coatSubtotal));
    ws_assert_same(3280100, $fromRubles(32801.00));

    // Over-discount clamps at 0 kopecks
    $clamped = max(0, 10000 - 25000);
    ws_assert_same(0, $clamped);
});

$runner->test('Unified shipping rules and promo codes (ATELIER10, WELCOME1500) preserve kopeck parity', static function (): void {
    $threshold = 1500000; // 15 000 ₽
    $calcShipping = static function (int $subtotalKopecks, string $method) use ($threshold): int {
        if ($subtotalKopecks <= 0) {
            return 0;
        }
        return match ($method) {
            'pickup' => 0,
            'post' => $subtotalKopecks >= $threshold ? 0 : 39000,
            default => $subtotalKopecks >= $threshold ? 0 : 50000,
        };
    };
    $calcPromo = static function (int $subtotalKopecks, ?string $code): array {
        if ($code === null || $code === '') {
            return ['ok' => true, 'discount' => 0];
        }
        $norm = strtoupper(trim($code));
        if ($norm === 'ATELIER10') {
            return ['ok' => true, 'discount' => (int) round($subtotalKopecks * 0.10)];
        }
        if ($norm === 'WELCOME1500') {
            if ($subtotalKopecks < 1000000) {
                return ['ok' => false, 'code' => 'promo_min_not_met'];
            }
            return ['ok' => true, 'discount' => 150000];
        }
        return ['ok' => false, 'code' => 'invalid_promo'];
    };

    // < 15 000 ₽: courier = 500 ₽, post = 390 ₽, pickup = 0 ₽
    ws_assert_same(50000, $calcShipping(1499900, 'courier'), 'Courier below 15 000 ₽');
    ws_assert_same(39000, $calcShipping(1499900, 'post'), 'Post below 15 000 ₽');
    ws_assert_same(0, $calcShipping(1499900, 'pickup'), 'Pickup always free');

    // >= 15 000 ₽: courier = 0 ₽, post = 0 ₽, pickup = 0 ₽
    ws_assert_same(0, $calcShipping(1500000, 'courier'), 'Courier at 15 000 ₽ threshold');
    ws_assert_same(0, $calcShipping(1740000, 'courier'), 'Courier at 17 400 ₽ (Sprint 1 regression case)');
    ws_assert_same(0, $calcShipping(1500000, 'post'), 'Post at 15 000 ₽ threshold');

    // ATELIER10: 10% off 17 400 ₽ = 1 740 ₽ -> net 15 660 ₽ + 0 ₽ courier = 15 660 ₽
    $p1 = $calcPromo(1740000, 'atelier10');
    ws_assert_true($p1['ok']);
    ws_assert_same(174000, $p1['discount']);
    ws_assert_same(1566000, max(0, 1740000 - $p1['discount'] + $calcShipping(1740000, 'courier')));

    // WELCOME1500: rejected below 10 000 ₽, accepted at/above 10 000 ₽
    $p2 = $calcPromo(890000, 'WELCOME1500');
    ws_assert_false($p2['ok']);
    ws_assert_same('promo_min_not_met', $p2['code']);

    $p3 = $calcPromo(1200000, 'WELCOME1500');
    ws_assert_true($p3['ok']);
    ws_assert_same(150000, $p3['discount']);
    ws_assert_same(1100000, max(0, 1200000 - $p3['discount'] + $calcShipping(1200000, 'courier')));

    // Invalid code rejected
    $p4 = $calcPromo(1500000, 'NOTACODE');
    ws_assert_false($p4['ok']);
    ws_assert_same('invalid_promo', $p4['code']);
});

// ---------------------------------------------------------------------------
// 4. Cart Operations & Constraints
// ---------------------------------------------------------------------------
$runner->test('Cart CRUD, UNIQUE(cart_id, variant_id), CHECK(quantity > 0), and CASCADE delete', static function () use ($pdo): void {
    $cartId = bin2hex(random_bytes(16));
    $variant1Id = (int) $pdo->query("SELECT id FROM wp_ws_variants WHERE sku = 'ATELIER-COAT-OAT-M'")->fetchColumn();
    $variant2Id = (int) $pdo->query("SELECT id FROM wp_ws_variants WHERE sku = 'ATELIER-KNIT-BLK-S'")->fetchColumn();

    $pdo->prepare("INSERT INTO wp_ws_carts (id, currency, expires_at) VALUES (:id, 'RUB', datetime('now', '+7 days'))")
        ->execute([':id' => $cartId]);

    // Add item 1
    $upsert = $pdo->prepare(
        "INSERT INTO wp_ws_cart_items (cart_id, variant_id, quantity)
         VALUES (:cart_id, :variant_id, :qty)
         ON CONFLICT(cart_id, variant_id) DO UPDATE SET quantity = quantity + excluded.quantity, updated_at = datetime('now')"
    );
    $upsert->execute([':cart_id' => $cartId, ':variant_id' => $variant1Id, ':qty' => 1]);
    // Upsert same variant increments quantity
    $upsert->execute([':cart_id' => $cartId, ':variant_id' => $variant1Id, ':qty' => 1]);
    // Add item 2
    $upsert->execute([':cart_id' => $cartId, ':variant_id' => $variant2Id, ':qty' => 1]);

    $qty1 = (int) $pdo->query("SELECT quantity FROM wp_ws_cart_items WHERE cart_id = '{$cartId}' AND variant_id = {$variant1Id}")->fetchColumn();
    ws_assert_same(2, $qty1, 'Upsert must increment quantity to 2');

    // CHECK(quantity > 0) must reject 0 and negative values
    ws_assert_throws(static function () use ($pdo, $cartId, $variant1Id): void {
        $pdo->prepare('UPDATE wp_ws_cart_items SET quantity = 0 WHERE cart_id = :c AND variant_id = :v')
            ->execute([':c' => $cartId, ':v' => $variant1Id]);
    }, PDOException::class, 'quantity=0 must violate CHECK(quantity > 0)');

    ws_assert_throws(static function () use ($pdo, $cartId, $variant2Id): void {
        $pdo->prepare('INSERT INTO wp_ws_cart_items (cart_id, variant_id, quantity) VALUES (:c, :v, -2)')
            ->execute([':c' => $cartId, ':v' => 9999]);
    }, PDOException::class, 'negative quantity must violate CHECK(quantity > 0)');

    // Compute cart subtotal via SQL JOIN
    $subtotal = (int) $pdo->query(
        "SELECT SUM(ci.quantity * v.price_kopecks)
         FROM wp_ws_cart_items ci
         JOIN wp_ws_variants v ON v.id = ci.variant_id
         WHERE ci.cart_id = '{$cartId}'"
    )->fetchColumn();
    ws_assert_same(1490000 * 2 + 895050, $subtotal, 'Cart SQL subtotal in kopecks');

    // Delete cart -> items must CASCADE delete
    $pdo->prepare('DELETE FROM wp_ws_carts WHERE id = :id')->execute([':id' => $cartId]);
    $remaining = (int) $pdo->query("SELECT COUNT(*) FROM wp_ws_cart_items WHERE cart_id = '{$cartId}'")->fetchColumn();
    ws_assert_same(0, $remaining, 'ON DELETE CASCADE must remove cart items');
});

// ---------------------------------------------------------------------------
// 5. Order Creation, Immutable Snapshots & Lifecycle
// ---------------------------------------------------------------------------
$runner->test('Order creation stores immutable snapshots, unique order_number, and transitions status', static function () use ($pdo): void {
    $variantId = (int) $pdo->query("SELECT id FROM wp_ws_variants WHERE sku = 'ATELIER-COAT-OAT-M'")->fetchColumn();
    $orderNum = 'WS-2026-00001';
    $token = bin2hex(random_bytes(16));

    $pdo->beginTransaction();
    $pdo->prepare(
        "INSERT INTO wp_ws_orders (
            order_number, access_token, status, currency,
            subtotal_kopecks, shipping_kopecks, discount_kopecks, total_kopecks,
            customer_name, customer_email, customer_phone,
            shipping_method, shipping_address_json, payment_provider, payment_mode
        ) VALUES (
            :order_number, :token, 'pending', 'RUB',
            :subtotal, :shipping, 0, :total,
            'Anna Ivanova', 'anna@example.com', '+79991234567',
            'courier', :addr, 'tochka', 'card,sbp'
        )"
    )->execute([
        ':order_number' => $orderNum,
        ':token' => $token,
        ':subtotal' => 1490000,
        ':shipping' => 50000,
        ':total' => 1540000,
        ':addr' => json_encode(['city' => 'Moscow', 'street' => 'Patriarshie 12', 'postal_code' => '123001'], JSON_THROW_ON_ERROR),
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO wp_ws_order_items (
            order_id, product_id, variant_id, sku, title_snapshot, variant_snapshot,
            unit_price_kopecks, quantity, line_total_kopecks
        ) VALUES (
            :order_id, 101, :variant_id, 'ATELIER-COAT-OAT-M', 'Linen Trench Coat', 'Oat / M',
            1490000, 1, 1490000
        )"
    )->execute([':order_id' => $orderId, ':variant_id' => $variantId]);
    $pdo->commit();

    // Duplicate order_number must fail UNIQUE constraint
    ws_assert_throws(static function () use ($pdo, $orderNum): void {
        $pdo->prepare(
            "INSERT INTO wp_ws_orders (
                order_number, access_token, status, currency,
                subtotal_kopecks, shipping_kopecks, discount_kopecks, total_kopecks,
                customer_name, customer_email, customer_phone,
                shipping_method, shipping_address_json
            ) VALUES (:num, 'tok2', 'pending', 'RUB', 100, 0, 0, 100, 'X', 'x@y.z', '+7000', 'courier', '{}')"
        )->execute([':num' => $orderNum]);
    }, PDOException::class, 'Duplicate order_number must fail UNIQUE constraint');

    // Mutate catalog variant price after order creation -> order item snapshot must stay unchanged
    $pdo->exec("UPDATE wp_ws_variants SET price_kopecks = 1990000 WHERE id = {$variantId}");
    $snapPrice = (int) $pdo->query("SELECT unit_price_kopecks FROM wp_ws_order_items WHERE order_id = {$orderId}")->fetchColumn();
    ws_assert_same(1490000, $snapPrice, 'Order item snapshot price must remain immutable');

    // Status transitions: pending -> awaiting_payment -> paid
    $pdo->prepare("UPDATE wp_ws_orders SET status = 'awaiting_payment', tochka_operation_id = :op, tochka_payment_link = :link WHERE id = :id")
        ->execute([':op' => 'op-uuid-0001', ':link' => 'http://127.0.0.1:8080/wp-json/webstore-tochka/v1/sandbox-pay/op-uuid-0001', ':id' => $orderId]);
    $pdo->prepare("UPDATE wp_ws_orders SET status = 'paid', paid_at = datetime('now') WHERE id = :id")
        ->execute([':id' => $orderId]);

    $order = $pdo->query("SELECT status, paid_at, total_kopecks FROM wp_ws_orders WHERE id = {$orderId}")->fetch();
    ws_assert_same('paid', $order['status']);
    ws_assert_true($order['paid_at'] !== null && $order['paid_at'] !== '', 'paid_at must be populated');
    ws_assert_same(1540000, (int) $order['total_kopecks']);
});

// ---------------------------------------------------------------------------
// 6. Hot Backup via VACUUM INTO under WAL Mode
// ---------------------------------------------------------------------------
$runner->test('VACUUM INTO creates a consistent readable snapshot under WAL mode', static function () use ($dbPath): void {
    $backupPath = $dbPath . '.backup.sqlite';
    $sqlite = new SQLite3($dbPath);
    $ok = $sqlite->exec("VACUUM INTO '" . SQLite3::escapeString($backupPath) . "'");
    $sqlite->close();

    ws_assert_true($ok, 'VACUUM INTO must succeed');
    ws_assert_true(file_exists($backupPath) && filesize($backupPath) > 0, 'Backup file must exist and be non-empty');

    $verifyPdo = new PDO('sqlite:' . $backupPath);
    $orderCount = (int) $verifyPdo->query('SELECT COUNT(*) FROM wp_ws_orders')->fetchColumn();
    ws_assert_same(1, $orderCount, 'Backup snapshot must contain committed order');
});

// ---------------------------------------------------------------------------
// 6b. Sprint 3: Restock Alerts, Stale Reservation Expiry, Restore Cart & Refund
// ---------------------------------------------------------------------------
$runner->test('Restock alerts enforce UNIQUE(variant_id, email) idempotently', static function () use ($pdo): void {
    $variantId = (int) $pdo->query("SELECT id FROM wp_ws_variants WHERE sku = 'ATELIER-KNIT-BLK-S'")->fetchColumn();
    $ins = $pdo->prepare('INSERT OR IGNORE INTO wp_ws_restock_alerts (variant_id, email) VALUES (:vid, :email)');

    $ins->execute([':vid' => $variantId, ':email' => 'restock@example.com']);
    ws_assert_same(1, $ins->rowCount(), 'First restock alert insert must create 1 row');

    // Duplicate subscription is idempotently ignored
    $ins->execute([':vid' => $variantId, ':email' => 'restock@example.com']);
    ws_assert_same(0, $ins->rowCount(), 'Duplicate restock alert must be ignored');

    $cnt = (int) $pdo->query("SELECT COUNT(*) FROM wp_ws_restock_alerts WHERE variant_id = {$variantId}")->fetchColumn();
    ws_assert_same(1, $cnt);
});

$runner->test('Stale reservation expiry cancels only old unpaid orders and releases reserved_qty', static function () use ($pdo): void {
    // Insert a dedicated variant with stock=10, reserved=3 (2 stale + 1 fresh)
    $pdo->exec(
        "INSERT INTO wp_ws_variants (product_id, sku, size, color_name, color_hex, price_kopecks, stock_qty, reserved_qty)
         VALUES (201, 'ATELIER-EXP-M', 'M', 'Bone', '#EDEAE2', 1200000, 10, 3)"
    );
    $vid = (int) $pdo->lastInsertId();

    $mkOrder = static function (PDO $pdo, string $num, string $status, string $createdSql, int $vid, int $qty): int {
        $pdo->prepare(
            "INSERT INTO wp_ws_orders (
                order_number, access_token, status, currency,
                subtotal_kopecks, shipping_kopecks, discount_kopecks, total_kopecks,
                customer_name, customer_email, customer_phone,
                shipping_method, shipping_address_json, created_at, updated_at
            ) VALUES (
                :num, :tok, :status, 'RUB', 1200000, 0, 0, 1200000,
                'Expiry Test', 'exp@example.com', '+79990000000',
                'pickup', '{}', {$createdSql}, {$createdSql}
            )"
        )->execute([':num' => $num, ':tok' => bin2hex(random_bytes(8)), ':status' => $status]);
        $oid = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO wp_ws_order_items (
                order_id, product_id, variant_id, sku, title_snapshot, variant_snapshot,
                unit_price_kopecks, quantity, line_total_kopecks
            ) VALUES (:oid, 201, :vid, 'ATELIER-EXP-M', 'Test Piece', 'Bone / M', 1200000, :qty, :line)"
        )->execute([':oid' => $oid, ':vid' => $vid, ':qty' => $qty, ':line' => 1200000 * $qty]);
        return $oid;
    };

    $staleId = $mkOrder($pdo, 'WS-EXP-STALE', 'awaiting_payment', "datetime('now', '-45 minutes')", $vid, 2);
    $freshId = $mkOrder($pdo, 'WS-EXP-FRESH', 'awaiting_payment', "datetime('now', '-5 minutes')", $vid, 1);
    $paidId  = $mkOrder($pdo, 'WS-EXP-PAID', 'paid', "datetime('now', '-60 minutes')", $vid, 1);

    // Run 30-min TTL expiry pipeline
    $pdo->beginTransaction();
    $staleOrders = $pdo->query(
        "SELECT id FROM wp_ws_orders
         WHERE status IN ('pending', 'awaiting_payment')
           AND created_at <= datetime('now', '-30 minutes')"
    )->fetchAll(PDO::FETCH_COLUMN);

    foreach ($staleOrders as $oid) {
        $items = $pdo->query("SELECT variant_id, quantity FROM wp_ws_order_items WHERE order_id = " . (int) $oid)->fetchAll();
        foreach ($items as $it) {
            $rel = $pdo->prepare('UPDATE wp_ws_variants SET reserved_qty = MAX(0, reserved_qty - :q) WHERE id = :vid');
            $rel->bindValue(':q', (int) $it['quantity'], PDO::PARAM_INT);
            $rel->bindValue(':vid', (int) $it['variant_id'], PDO::PARAM_INT);
            $rel->execute();
        }
        $pdo->prepare("UPDATE wp_ws_orders SET status = 'cancelled', updated_at = datetime('now') WHERE id = :id")
            ->execute([':id' => (int) $oid]);
    }
    $pdo->commit();

    ws_assert_same('cancelled', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$staleId}")->fetchColumn());
    ws_assert_same('awaiting_payment', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$freshId}")->fetchColumn());
    ws_assert_same('paid', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$paidId}")->fetchColumn());
    ws_assert_same(1, (int) $pdo->query("SELECT reserved_qty FROM wp_ws_variants WHERE id = {$vid}")->fetchColumn(), 'Only stale order reserved_qty released (3 -> 1)');

    // Refund paid order -> status=refunded, stock_qty restored (+1: 10 -> 11), api_refund logged
    $pdo->beginTransaction();
    $pdo->exec("UPDATE wp_ws_orders SET status = 'refunded', updated_at = datetime('now') WHERE id = {$paidId}");
    $pdo->exec("UPDATE wp_ws_variants SET stock_qty = stock_qty + 1 WHERE id = {$vid}");
    $pdo->prepare(
        "INSERT INTO wp_ws_payment_events (order_id, provider, provider_event_key, operation_id, event_type, status, amount_kopecks, payload_json)
         VALUES (:oid, 'tochka', 'op-ref-1:REFUNDED', 'op-ref-1', 'api_refund', 'REFUNDED', 1200000, '{\"refund\":true}')"
    )->execute([':oid' => $paidId]);
    $pdo->commit();

    ws_assert_same('refunded', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$paidId}")->fetchColumn());
    ws_assert_same(11, (int) $pdo->query("SELECT stock_qty FROM wp_ws_variants WHERE id = {$vid}")->fetchColumn(), 'Refund restores physical stock_qty');
});

$runner->test('Newsletter subscribers (UNIQUE email, locale) & case-insensitive guest order lookup', static function () use ($pdo): void {
    $ins = $pdo->prepare('INSERT OR IGNORE INTO wp_ws_subscribers (email, locale) VALUES (:email, :locale)');
    $ins->execute([':email' => 'guest@atelier.ru', ':locale' => 'ru']);
    ws_assert_same(1, $ins->rowCount(), 'First newsletter signup must insert 1 row');

    // Duplicate email must be ignored idempotently
    $ins->execute([':email' => 'guest@atelier.ru', ':locale' => 'en']);
    ws_assert_same(0, $ins->rowCount(), 'Duplicate newsletter email must be ignored');

    $sub = $pdo->query("SELECT email, locale FROM wp_ws_subscribers WHERE email = 'guest@atelier.ru'")->fetch();
    ws_assert_same('ru', $sub['locale']);

    // Case-insensitive guest order lookup (matches order WS-2026-00001 / anna@example.com)
    $lookup = $pdo->prepare(
        'SELECT order_number, status FROM wp_ws_orders WHERE order_number = :num AND LOWER(customer_email) = LOWER(:email) LIMIT 1'
    );
    $lookup->execute([':num' => 'WS-2026-00001', ':email' => 'ANNA@EXAMPLE.COM']);
    $found = $lookup->fetch();
    ws_assert_true(is_array($found) && $found['order_number'] === 'WS-2026-00001', 'Case-insensitive email lookup must find order');

    // Wrong email on valid order_number must return nothing (no existence leakage)
    $lookup->execute([':num' => 'WS-2026-00001', ':email' => 'wrong@example.com']);
    ws_assert_false($lookup->fetch(), 'Wrong email must not return order');
});

// ---------------------------------------------------------------------------
// 6c. Reverse-Proxy HTTPS Detection & HSTS Security Header Helpers
// ---------------------------------------------------------------------------
$runner->test('webstore_detect_https_from_server recognizes direct TLS and reverse-proxy headers', static function (): void {
    ws_assert_true(function_exists('webstore_detect_https_from_server'), 'webstore_detect_https_from_server must be defined');

    // Direct HTTPS signals
    ws_assert_true(webstore_detect_https_from_server(['HTTPS' => 'on']), 'HTTPS=on');
    ws_assert_true(webstore_detect_https_from_server(['HTTPS' => 'ON']), 'HTTPS=ON (case-insensitive)');
    ws_assert_true(webstore_detect_https_from_server(['HTTPS' => '1']), 'HTTPS=1');
    ws_assert_true(webstore_detect_https_from_server(['SERVER_PORT' => '443']), 'SERVER_PORT="443"');
    ws_assert_true(webstore_detect_https_from_server(['SERVER_PORT' => 443]), 'SERVER_PORT=443');

    // Reverse-proxy X-Forwarded-Proto & X-Forwarded-SSL signals
    ws_assert_true(webstore_detect_https_from_server(['HTTP_X_FORWARDED_PROTO' => 'https']), 'X-Forwarded-Proto=https');
    ws_assert_true(webstore_detect_https_from_server(['HTTP_X_FORWARDED_PROTO' => 'HTTPS']), 'X-Forwarded-Proto=HTTPS');
    ws_assert_true(webstore_detect_https_from_server(['HTTP_X_FORWARDED_PROTO' => 'https, http']), 'X-Forwarded-Proto="https, http"');
    ws_assert_true(webstore_detect_https_from_server(['HTTP_X_FORWARDED_SSL' => 'on']), 'X-Forwarded-SSL=on');
    ws_assert_true(webstore_detect_https_from_server(['HTTP_X_FORWARDED_SSL' => 'ON']), 'X-Forwarded-SSL=ON');

    // Plain HTTP / negative cases
    ws_assert_false(webstore_detect_https_from_server([]), 'Empty $_SERVER must be false');
    ws_assert_false(webstore_detect_https_from_server(['HTTPS' => 'off', 'SERVER_PORT' => '80']), 'HTTPS=off on port 80');
    ws_assert_false(webstore_detect_https_from_server(['HTTP_X_FORWARDED_PROTO' => 'http']), 'X-Forwarded-Proto=http');
    ws_assert_false(webstore_detect_https_from_server(['HTTP_X_FORWARDED_PROTO' => 'http, https']), 'Client-facing http before internal https');
    ws_assert_false(webstore_detect_https_from_server(['HTTP_X_FORWARDED_SSL' => 'off']), 'X-Forwarded-SSL=off');
    ws_assert_false(webstore_detect_https_from_server(['SERVER_PORT' => '8080']), 'Plain HTTP port 8080');
});

$runner->test('webstore_apply_forwarded_https normalizes $_SERVER for proxy HTTPS and leaves HTTP untouched', static function (): void {
    ws_assert_true(function_exists('webstore_apply_forwarded_https'), 'webstore_apply_forwarded_https must be defined');

    $proxyServer = [
        'HTTP_X_FORWARDED_PROTO' => 'https, http',
        'SERVER_PORT'            => '8080',
    ];
    ws_assert_true(webstore_apply_forwarded_https($proxyServer), 'Forwarded HTTPS must return true');
    ws_assert_same('on', $proxyServer['HTTPS'] ?? null, 'Forwarded HTTPS must set HTTPS=on');
    ws_assert_same(443, (int) ($proxyServer['SERVER_PORT'] ?? 0), 'Forwarded HTTPS must set SERVER_PORT=443');

    $plainServer = [
        'HTTP_X_FORWARDED_PROTO' => 'http',
        'SERVER_PORT'            => '8080',
    ];
    ws_assert_false(webstore_apply_forwarded_https($plainServer), 'Plain HTTP must return false');
    ws_assert_false(isset($plainServer['HTTPS']), 'Plain HTTP must not set HTTPS');
    ws_assert_same('8080', $plainServer['SERVER_PORT'], 'Plain HTTP must preserve SERVER_PORT');
});

$runner->test('webstore_build_security_headers emits HSTS strictly on HTTPS and omits it on HTTP', static function (): void {
    ws_assert_true(function_exists('webstore_build_security_headers'), 'webstore_build_security_headers must be defined');

    $httpsHeaders = webstore_build_security_headers(true);
    ws_assert_same('nosniff', $httpsHeaders['X-Content-Type-Options'] ?? null);
    ws_assert_same('SAMEORIGIN', $httpsHeaders['X-Frame-Options'] ?? null);
    ws_assert_same('strict-origin-when-cross-origin', $httpsHeaders['Referrer-Policy'] ?? null);
    ws_assert_same('camera=(), microphone=(), geolocation=()', $httpsHeaders['Permissions-Policy'] ?? null);
    ws_assert_same(
        'max-age=31536000; includeSubDomains',
        $httpsHeaders['Strict-Transport-Security'] ?? null,
        'HTTPS must emit Strict-Transport-Security'
    );

    $httpHeaders = webstore_build_security_headers(false);
    ws_assert_same('nosniff', $httpHeaders['X-Content-Type-Options'] ?? null);
    ws_assert_same('SAMEORIGIN', $httpHeaders['X-Frame-Options'] ?? null);
    ws_assert_same('strict-origin-when-cross-origin', $httpHeaders['Referrer-Policy'] ?? null);
    ws_assert_same('camera=(), microphone=(), geolocation=()', $httpHeaders['Permissions-Policy'] ?? null);
    ws_assert_false(array_key_exists('Strict-Transport-Security', $httpHeaders), 'Plain HTTP must omit Strict-Transport-Security');
});

// ---------------------------------------------------------------------------
// 7. Optional Live Server REST API Integration Checks
// ---------------------------------------------------------------------------
$liveUrl = getenv('WEBSTORE_TEST_URL');
if (is_string($liveUrl) && $liveUrl !== '') {
    $baseUrl = rtrim($liveUrl, '/');

    $runner->test("Live API: GET /wp-json/webstore/v1/health reports SQLite WAL mode, HTTPS & URLs", static function () use ($baseUrl): void {
        $resp = ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/health");
        ws_assert_same(200, $resp['status'], 'Health endpoint HTTP status');
        $data = json_decode($resp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same('ok', $data['status'] ?? null, 'health.status');
        ws_assert_same('sqlite', strtolower((string) ($data['engine'] ?? '')), 'health.engine');
        ws_assert_same('wal', strtolower((string) ($data['journal_mode'] ?? '')), 'health.journal_mode');
        ws_assert_true(is_bool($data['https'] ?? null), 'health.https must be boolean');
        ws_assert_true(is_string($data['site_url'] ?? null) && $data['site_url'] !== '', 'health.site_url must be non-empty string');
        ws_assert_true(is_string($data['home_url'] ?? null) && $data['home_url'] !== '', 'health.home_url must be non-empty string');

        if (str_starts_with($baseUrl, 'https://')) {
            ws_assert_same(true, $data['https'], 'health.https must be true on HTTPS');
            ws_assert_contains(
                'max-age=31536000',
                (string) ($resp['headers']['strict-transport-security'] ?? ''),
                'HTTPS health response must emit HSTS header'
            );
        } else {
            ws_assert_false(
                isset($resp['headers']['strict-transport-security']),
                'Plain HTTP health response must omit HSTS header'
            );
            // Reverse-proxy X-Forwarded-Proto: https simulation
            $proxyResp = ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/health", null, ['X-Forwarded-Proto' => 'https']);
            ws_assert_same(200, $proxyResp['status'], 'Proxied HTTPS health HTTP status');
            $proxyData = json_decode($proxyResp['body'], true, 512, JSON_THROW_ON_ERROR);
            ws_assert_same(true, $proxyData['https'] ?? null, 'health.https must be true behind X-Forwarded-Proto: https');
            ws_assert_contains(
                'max-age=31536000',
                (string) ($proxyResp['headers']['strict-transport-security'] ?? ''),
                'Proxied HTTPS health response must emit HSTS header'
            );
        }
    });

    $runner->test("Live API: Catalog -> Cart -> Checkout -> Order lookup flow", static function () use ($baseUrl): void {
        $prodResp = ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/products");
        ws_assert_same(200, $prodResp['status'], 'GET /products HTTP status');
        $catalog = json_decode($prodResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($catalog['items']), 'Catalog must contain seeded products');

        $chosenVariant = null;
        foreach ($catalog['items'] as $item) {
            foreach (($item['variants'] ?? []) as $v) {
                $avail = (int) ($v['available_qty'] ?? ((int) ($v['stock_qty'] ?? 0) - (int) ($v['reserved_qty'] ?? 0)));
                if ($avail >= 2) {
                    $chosenVariant = $v;
                    break 2;
                }
            }
        }
        ws_assert_true($chosenVariant !== null, 'At least one variant with available_qty >= 2 must exist in catalog');

        // Add to cart
        $addResp = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/items",
            json_encode(['variant_id' => (int) $chosenVariant['id'], 'quantity' => 1], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true($addResp['status'] >= 200 && $addResp['status'] < 300, "POST /cart/items returned HTTP {$addResp['status']}: {$addResp['body']}");
        $cart = json_decode($addResp['body'], true, 512, JSON_THROW_ON_ERROR);
        $cartToken = (string) ($cart['cart_token'] ?? $cart['cart_id'] ?? '');
        ws_assert_true($cartToken !== '', 'Cart response must include cart_token');
        ws_assert_same(1, (int) ($cart['item_count'] ?? 0), 'Cart item_count must be 1');

        // Update item quantity to 2 and back to 1
        $itemId = (int) ($cart['items'][0]['id'] ?? 0);
        ws_assert_true($itemId > 0, 'Cart item must have positive id');
        $patchResp = ws_http_request(
            'PATCH',
            "{$baseUrl}/wp-json/webstore/v1/cart/items/{$itemId}",
            json_encode(['quantity' => 2], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $cartToken]
        );
        ws_assert_same(200, $patchResp['status'], 'PATCH /cart/items/{id} status');
        $cartAfterPatch = json_decode($patchResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same(2, (int) ($cartAfterPatch['item_count'] ?? 0), 'Cart item_count after PATCH=2');

        // Checkout
        $checkoutPayload = [
            'customer_name' => 'QA Test Shopper',
            'customer_email' => 'qa@webstore.local',
            'customer_phone' => '+79991112233',
            'shipping_method' => 'courier',
            'shipping_address' => [
                'city' => 'Moscow',
                'street' => 'Tverskaya 1',
                'postal_code' => '125009',
                'apartment' => '4',
            ],
            'payment_modes' => ['card', 'sbp'],
        ];
        $chkResp = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/checkout",
            json_encode($checkoutPayload, JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $cartToken]
        );
        ws_assert_true(in_array($chkResp['status'], [200, 201], true), "POST /checkout returned HTTP {$chkResp['status']}: {$chkResp['body']}");
        $order = json_decode($chkResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($order['order_number']), 'Checkout must return order_number');
        ws_assert_true(!empty($order['access_token']), 'Checkout must return access_token');
        ws_assert_true(!empty($order['payment_link']), 'Checkout must return payment_link');

        // Order lookup with access token
        $lookupUrl = "{$baseUrl}/wp-json/webstore/v1/orders/" . rawurlencode((string) $order['order_number'])
            . '?token=' . rawurlencode((string) $order['access_token']);
        $ordResp = ws_http_request('GET', $lookupUrl);
        ws_assert_same(200, $ordResp['status'], 'GET /orders/{order_number}?token=... status');
        $ordData = json_decode($ordResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same($order['order_number'], $ordData['order_number'] ?? null);

        // Release reserved test stock via restore-cart so repeated test runs stay idempotent
        ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/" . rawurlencode((string) $order['order_number']) . '/restore-cart',
            json_encode(['token' => (string) $order['access_token']], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $cartToken]
        );
    });

    $runner->test("Live API: Shipping threshold (<15k vs >=15k, pickup) & Promo (ATELIER10) exact kopeck parity", static function () use ($baseUrl): void {
        $prodResp = ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/products?per_page=50");
        ws_assert_same(200, $prodResp['status'], 'GET /products HTTP status');
        $catalog = json_decode($prodResp['body'], true, 512, JSON_THROW_ON_ERROR);

        $under15k = null;
        $over15k = null;
        foreach (($catalog['items'] ?? []) as $item) {
            foreach (($item['variants'] ?? []) as $v) {
                $avail = (int) ($v['available_qty'] ?? ((int) ($v['stock_qty'] ?? 0) - (int) ($v['reserved_qty'] ?? 0)));
                $price = (int) ($v['price_kopecks'] ?? 0);
                if ($avail >= 2 && $price > 0 && $price < 1500000 && $under15k === null) {
                    $under15k = $v;
                }
                if ($avail >= 1 && $price >= 1500000 && $over15k === null) {
                    $over15k = $v;
                }
            }
        }
        ws_assert_true($under15k !== null, 'Catalog must contain an in-stock variant priced < 15 000 ₽');
        ws_assert_true($over15k !== null, 'Catalog must contain an in-stock variant priced >= 15 000 ₽');

        // 1) Cart below 15 000 ₽: courier = 50000, post = 39000, pickup = 0
        $addLow = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/items",
            json_encode(['variant_id' => (int) $under15k['id'], 'quantity' => 1], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true($addLow['status'] >= 200 && $addLow['status'] < 300, 'Add low-price item');
        $lowCart = json_decode($addLow['body'], true, 512, JSON_THROW_ON_ERROR);
        $lowToken = (string) ($lowCart['cart_token'] ?? '');
        ws_assert_true($lowToken !== '', 'Low cart token');

        $cCourier = json_decode(ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/cart?shipping_method=courier", null, ['X-WS-Cart-Token' => $lowToken])['body'], true, 512, JSON_THROW_ON_ERROR);
        $cPost    = json_decode(ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/cart?shipping_method=post", null, ['X-WS-Cart-Token' => $lowToken])['body'], true, 512, JSON_THROW_ON_ERROR);
        $cPickup  = json_decode(ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/cart?shipping_method=pickup", null, ['X-WS-Cart-Token' => $lowToken])['body'], true, 512, JSON_THROW_ON_ERROR);

        ws_assert_same(50000, (int) ($cCourier['shipping_kopecks'] ?? -1), 'Courier shipping < 15k must be 50000 kopecks');
        ws_assert_same(39000, (int) ($cPost['shipping_kopecks'] ?? -1), 'Post shipping < 15k must be 39000 kopecks');
        ws_assert_same(0, (int) ($cPickup['shipping_kopecks'] ?? -1), 'Pickup shipping must be 0 kopecks');
        ws_assert_same(1500000, (int) ($cCourier['free_shipping_threshold_kopecks'] ?? -1), 'Free shipping threshold must be 1500000');

        // 2) Cart >= 15 000 ₽: courier = 0, invalid promo -> 400, ATELIER10 -> exact 10%, checkout parity
        $addHigh = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/items",
            json_encode(['variant_id' => (int) $over15k['id'], 'quantity' => 1], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        $highCart = json_decode($addHigh['body'], true, 512, JSON_THROW_ON_ERROR);
        $highToken = (string) ($highCart['cart_token'] ?? '');

        $hCourier = json_decode(ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/cart?shipping_method=courier", null, ['X-WS-Cart-Token' => $highToken])['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same(0, (int) ($hCourier['shipping_kopecks'] ?? -1), 'Courier shipping >= 15k must be 0 kopecks');

        // Invalid promo must return 400
        $badPromo = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/promo",
            json_encode(['code' => 'INVALID999', 'shipping_method' => 'courier'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $highToken]
        );
        ws_assert_same(400, $badPromo['status'], 'Invalid promo must return HTTP 400');

        // Apply ATELIER10
        $okPromo = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/promo",
            json_encode(['code' => 'ATELIER10', 'shipping_method' => 'courier'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $highToken]
        );
        ws_assert_same(200, $okPromo['status'], "POST /cart/promo ATELIER10 returned HTTP {$okPromo['status']}: {$okPromo['body']}");
        $promoCart = json_decode($okPromo['body'], true, 512, JSON_THROW_ON_ERROR);
        $expectedDiscount = (int) round(((int) $promoCart['subtotal_kopecks']) * 0.10);
        ws_assert_same('ATELIER10', $promoCart['promo_code'] ?? null, 'Cart promo_code');
        ws_assert_same($expectedDiscount, (int) ($promoCart['discount_kopecks'] ?? -1), 'ATELIER10 discount_kopecks');

        // Checkout with promo applied -> exact kopeck parity with cart preview
        $chkPromoResp = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/checkout",
            json_encode([
                'customer_name' => 'Promo Parity QA',
                'customer_email' => 'promo@webstore.local',
                'customer_phone' => '+79991112244',
                'shipping_method' => 'courier',
                'shipping_address' => ['city' => 'Moscow', 'street' => 'Petrovka 18', 'postal_code' => '107031'],
                'payment_modes' => ['card'],
            ], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $highToken]
        );
        ws_assert_true(in_array($chkPromoResp['status'], [200, 201], true), "Promo checkout HTTP {$chkPromoResp['status']}: {$chkPromoResp['body']}");
        $promoOrder = json_decode($chkPromoResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same((int) $promoCart['total_kopecks'], (int) ($promoOrder['total_kopecks'] ?? -1), 'Checkout total_kopecks must equal Cart total_kopecks');

        $ordLookup = ws_http_request(
            'GET',
            "{$baseUrl}/wp-json/webstore/v1/orders/" . rawurlencode((string) $promoOrder['order_number'])
                . '?token=' . rawurlencode((string) $promoOrder['access_token'])
        );
        ws_assert_same(200, $ordLookup['status']);
        $ordFull = json_decode($ordLookup['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same((int) $promoCart['subtotal_kopecks'], (int) ($ordFull['subtotal_kopecks'] ?? -1), 'Order subtotal parity');
        ws_assert_same((int) $promoCart['discount_kopecks'], (int) ($ordFull['discount_kopecks'] ?? -1), 'Order discount parity');
        ws_assert_same((int) $promoCart['shipping_kopecks'], (int) ($ordFull['shipping_kopecks'] ?? -1), 'Order shipping parity');
        ws_assert_same((int) $promoCart['total_kopecks'], (int) ($ordFull['total_kopecks'] ?? -1), 'Order total parity');

        // Release reserved test stock via restore-cart so repeated test runs stay idempotent
        ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/" . rawurlencode((string) $promoOrder['order_number']) . '/restore-cart',
            json_encode(['token' => (string) $promoOrder['access_token']], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $highToken]
        );
    });

    $runner->test("Live API: Sprint 3 retry-payment, restore-cart (stock release + promo), restock-alerts & 3-plate colorways", static function () use ($baseUrl): void {
        $prodResp = ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/products?per_page=50");
        ws_assert_same(200, $prodResp['status']);
        $catalog = json_decode($prodResp['body'], true, 512, JSON_THROW_ON_ERROR);
        $items = $catalog['items'] ?? [];
        ws_assert_true(count($items) > 0, 'Catalog must not be empty');

        // 1) Verify 3-plate gallery, per-colorway image, variant image, and realistic sold-out variant
        $inStockVariant = null;
        $soldOutVariant = null;
        foreach ($items as $prod) {
            ws_assert_true(count($prod['gallery'] ?? []) >= 3, "Product {$prod['slug']} must have >= 3 gallery plates");
            foreach (($prod['colors'] ?? []) as $c) {
                ws_assert_true(!empty($c['image']), "Product {$prod['slug']} color {$c['name']} must have colorway image");
            }
            foreach (($prod['variants'] ?? []) as $v) {
                ws_assert_true(!empty($v['image']), "Variant {$v['sku']} must have colorway image");
                $avail = (int) ($v['available_qty'] ?? ((int) ($v['stock_qty'] ?? 0) - (int) ($v['reserved_qty'] ?? 0)));
                if ($avail >= 2 && (int) ($v['price_kopecks'] ?? 0) >= 1500000 && $inStockVariant === null) {
                    $inStockVariant = $v;
                }
                if ((int) ($v['stock_qty'] ?? 0) === 0 && $soldOutVariant === null) {
                    $soldOutVariant = $v;
                }
            }
        }
        ws_assert_true($inStockVariant !== null, 'Need an in-stock variant >= 15k for recovery test');
        ws_assert_true($soldOutVariant !== null, 'Catalog must seed at least 1 realistic sold-out variant (stock_qty=0)');

        // 2) Restock alerts endpoint: 201 new, idempotent repeat, 400 invalid email
        $alertEmail = 'qa-restock-' . bin2hex(random_bytes(4)) . '@example.com';
        $r1 = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/restock-alerts",
            json_encode(['variant_id' => (int) $soldOutVariant['id'], 'email' => $alertEmail], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true(in_array($r1['status'], [200, 201], true), "POST /restock-alerts returned HTTP {$r1['status']}: {$r1['body']}");
        $d1 = json_decode($r1['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($d1['ok']), 'restock alert ok=true');

        $r2 = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/restock-alerts",
            json_encode(['variant_id' => (int) $soldOutVariant['id'], 'email' => $alertEmail], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true(in_array($r2['status'], [200, 201], true), "Repeat POST /restock-alerts returned HTTP {$r2['status']}");
        $d2 = json_decode($r2['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($d2['already_subscribed']), 'Repeat restock alert must report already_subscribed=true');

        $rBad = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/restock-alerts",
            json_encode(['variant_id' => (int) $soldOutVariant['id'], 'email' => 'not-an-email'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_same(400, $rBad['status'], 'Invalid restock email must return HTTP 400');

        // 3) Checkout -> retry-payment -> restore-cart (verifies reserved_qty released & promo restored)
        $origAvail = (int) ($inStockVariant['available_qty'] ?? ((int) $inStockVariant['stock_qty'] - (int) $inStockVariant['reserved_qty']));

        $addResp = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/items",
            json_encode(['variant_id' => (int) $inStockVariant['id'], 'quantity' => 1], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        $cart = json_decode($addResp['body'], true, 512, JSON_THROW_ON_ERROR);
        $cartToken = (string) ($cart['cart_token'] ?? '');

        ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/cart/promo",
            json_encode(['code' => 'ATELIER10', 'shipping_method' => 'courier'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $cartToken]
        );

        $chkResp = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/checkout",
            json_encode([
                'customer_name' => 'Recovery QA',
                'customer_email' => 'recovery@webstore.local',
                'customer_phone' => '+79991112255',
                'shipping_method' => 'courier',
                'shipping_address' => ['city' => 'Moscow', 'street' => 'Arbat 5'],
                'payment_modes' => ['card'],
            ], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $cartToken]
        );
        ws_assert_true(in_array($chkResp['status'], [200, 201], true), "Recovery checkout HTTP {$chkResp['status']}");
        $ord = json_decode($chkResp['body'], true, 512, JSON_THROW_ON_ERROR);
        $ordNum = rawurlencode((string) $ord['order_number']);
        $ordTok = (string) $ord['access_token'];

        // Bad token on retry-payment must be rejected (403/404)
        $badRetry = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/{$ordNum}/retry-payment",
            json_encode(['token' => 'wrong-token'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true(in_array($badRetry['status'], [403, 404], true), "Bad token retry-payment HTTP {$badRetry['status']}");

        // Valid retry-payment returns active payment_link
        $okRetry = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/{$ordNum}/retry-payment",
            json_encode(['token' => $ordTok, 'payment_modes' => ['sbp']], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_same(200, $okRetry['status'], "Valid retry-payment returned HTTP {$okRetry['status']}: {$okRetry['body']}");
        $retryData = json_decode($okRetry['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($retryData['payment_link']), 'retry-payment must return payment_link');

        // Restore cart cancels unpaid order, releases reserved_qty, restores item + ATELIER10 promo
        $restoreResp = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/{$ordNum}/restore-cart",
            json_encode(['token' => $ordTok], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $cartToken]
        );
        ws_assert_same(200, $restoreResp['status'], "restore-cart returned HTTP {$restoreResp['status']}: {$restoreResp['body']}");
        $restoredCart = json_decode($restoreResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same(1, (int) ($restoredCart['item_count'] ?? 0), 'Restored cart must contain 1 item');
        ws_assert_same('ATELIER10', $restoredCart['promo_code'] ?? null, 'Restored cart must preserve ATELIER10 promo_code');

        // Verify unpaid order is now cancelled
        $afterOrd = json_decode(
            ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/orders/{$ordNum}?token=" . rawurlencode($ordTok))['body'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        ws_assert_same('cancelled', $afterOrd['status'] ?? null, 'Restored unpaid order must transition to cancelled');

        // Verify reserved_qty was released back to original available_qty
        $afterProd = json_decode(ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/products?per_page=50")['body'], true, 512, JSON_THROW_ON_ERROR);
        $afterAvail = null;
        foreach (($afterProd['items'] ?? []) as $prod) {
            foreach (($prod['variants'] ?? []) as $v) {
                if ((int) $v['id'] === (int) $inStockVariant['id']) {
                    $afterAvail = (int) ($v['available_qty'] ?? ((int) $v['stock_qty'] - (int) $v['reserved_qty']));
                    break 2;
                }
            }
        }
        ws_assert_same($origAvail, $afterAvail, 'restore-cart must release reserved_qty back to original available_qty');
    });

    $runner->test("Live API: Sprint 4 /newsletter, /orders/lookup (200 & 404 non-leaking) & per-colorway 3-plate gallery", static function () use ($baseUrl): void {
        // 1) Per-colorway 3-plate gallery on /products
        $prodResp = ws_http_request('GET', "{$baseUrl}/wp-json/webstore/v1/products?per_page=50");
        ws_assert_same(200, $prodResp['status']);
        $catalog = json_decode($prodResp['body'], true, 512, JSON_THROW_ON_ERROR);
        $checkedMultiColor = false;
        $inStockVariant = null;

        foreach (($catalog['items'] ?? []) as $prod) {
            $colors = $prod['colors'] ?? [];
            foreach ($colors as $c) {
                ws_assert_true(
                    is_array($c['gallery'] ?? null) && count($c['gallery']) >= 3,
                    "Product {$prod['slug']} color {$c['name']} must expose 3-plate gallery"
                );
            }
            if (count($colors) >= 2) {
                $checkedMultiColor = true;
                ws_assert_not_same(
                    $colors[0]['gallery'][1] ?? '',
                    $colors[1]['gallery'][1] ?? '',
                    "Product {$prod['slug']} colorways must have distinct detail plate SVGs"
                );
            }
            if ($inStockVariant === null) {
                foreach (($prod['variants'] ?? []) as $v) {
                    if ((int) ($v['available_qty'] ?? 0) >= 1) {
                        $inStockVariant = $v;
                        break;
                    }
                }
            }
        }
        ws_assert_true($checkedMultiColor, 'Catalog must contain multi-color products with distinct colorway galleries');
        ws_assert_true($inStockVariant !== null, 'Need in-stock variant for /orders/lookup live test');

        // 2) POST /newsletter: 201 new -> idempotent repeat -> 400 invalid
        $nlEmail = 'qa-nl-' . bin2hex(random_bytes(4)) . '@atelier.ru';
        $nl1 = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/newsletter",
            json_encode(['email' => $nlEmail, 'locale' => 'ru'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true(in_array($nl1['status'], [200, 201], true), "POST /newsletter returned HTTP {$nl1['status']}: {$nl1['body']}");
        $nlData1 = json_decode($nl1['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($nlData1['ok']), 'Newsletter ok=true');

        $nl2 = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/newsletter",
            json_encode(['email' => strtoupper($nlEmail), 'locale' => 'en'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_true(in_array($nl2['status'], [200, 201], true), "Repeat POST /newsletter HTTP {$nl2['status']}");
        $nlData2 = json_decode($nl2['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_true(!empty($nlData2['already_subscribed']), 'Duplicate newsletter signup must be idempotent');

        $nlBad = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/newsletter",
            json_encode(['email' => 'invalid-email'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_same(400, $nlBad['status'], 'Invalid newsletter email must return 400');

        // 3) Create an order with customer_note and verify POST /orders/lookup
        $add = json_decode(
            ws_http_request(
                'POST',
                "{$baseUrl}/wp-json/webstore/v1/cart/items",
                json_encode(['variant_id' => (int) $inStockVariant['id'], 'quantity' => 1], JSON_THROW_ON_ERROR),
                ['Content-Type' => 'application/json']
            )['body'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $tok = (string) ($add['cart_token'] ?? '');
        $lookupEmail = 'lookup-qa-' . bin2hex(random_bytes(3)) . '@example.com';
        $chk = json_decode(
            ws_http_request(
                'POST',
                "{$baseUrl}/wp-json/webstore/v1/checkout",
                json_encode([
                    'customer_name' => 'Lookup QA',
                    'customer_email' => $lookupEmail,
                    'customer_phone' => '+79991112266',
                    'shipping_method' => 'pickup',
                    'shipping_address' => ['city' => 'Moscow'],
                    'customer_note' => 'Complimentary Linen Gift Wrapping: For Elena | Quiet Confirmation',
                    'payment_modes' => ['card'],
                ], JSON_THROW_ON_ERROR),
                ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $tok]
            )['body'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $ordNum = (string) ($chk['order_number'] ?? '');
        ws_assert_true($ordNum !== '', 'Created order_number for lookup test');

        // Valid case-insensitive lookup -> 200 with order details & order_url
        $lkOk = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/lookup",
            json_encode(['order_number' => $ordNum, 'email' => strtoupper($lookupEmail)], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_same(200, $lkOk['status'], "POST /orders/lookup returned HTTP {$lkOk['status']}: {$lkOk['body']}");
        $lkData = json_decode($lkOk['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same($ordNum, $lkData['order_number'] ?? null, 'Lookup order_number');
        ws_assert_true(!empty($lkData['order_url']), 'Lookup must include order_url');
        ws_assert_contains('Linen Gift Wrapping', (string) ($lkData['customer_note'] ?? ''), 'Lookup must include customer_note');

        // Wrong email on existing order -> 404 (same code as non-existent order, no leakage)
        $lkWrongEmail = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/lookup",
            json_encode(['order_number' => $ordNum, 'email' => 'stranger@example.com'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        $lkMissingOrd = ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/lookup",
            json_encode(['order_number' => 'WS-9999-99999', 'email' => 'stranger@example.com'], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json']
        );
        ws_assert_same(404, $lkWrongEmail['status'], 'Wrong email lookup must return 404');
        ws_assert_same(404, $lkMissingOrd['status'], 'Unknown order lookup must return 404');

        // Clean up reserved stock via restore-cart so live DB stays tidy
        ws_http_request(
            'POST',
            "{$baseUrl}/wp-json/webstore/v1/orders/" . rawurlencode($ordNum) . '/restore-cart',
            json_encode(['token' => (string) ($chk['access_token'] ?? '')], JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json', 'X-WS-Cart-Token' => $tok]
        );
    });
}

exit($runner->finish());
