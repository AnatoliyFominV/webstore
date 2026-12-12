<?php
declare(strict_types=1);

/**
 * Tochka Bank Payment & RS256 Webhook Security Test Suite
 *
 * Verifies:
 *  1. `payments_with_receipt` 54-FZ payload generation (kopecks -> rubles, receipt item sum integrity,
 *     card/sbp/tinkoff/dolyame modes, Client/Items/Supplier contract)
 *  2. Strict RS256 JWT webhook verification order (docs/TOCHKA_BANK_PAYMENT.md §4):
 *     - Empty / malformed JWT -> 400
 *     - Tampered algorithm `alg: "none"` -> rejected (401)
 *     - Algorithm confusion `alg: "HS256"` (HMAC signed with public PEM) -> rejected (401)
 *     - Invalid RSA signature (rogue keypair) -> 401
 *     - Tampered payload after valid RS256 signing -> 401
 *     - Wrong `webhookType` -> rejected (400)
 *     - Wrong `customerCode` -> rejected (403)
 *     - Unknown order (`paymentLinkId`/`operationId`) -> rejected (404)
 *     - Wrong amount (e.g. underpayment or 1-kopeck mismatch) -> rejected (422), no state change
 *     - Valid RS256 JWT (`APPROVED`, `card`) -> 200, order -> `paid`, stock deducted once
 *     - Duplicate webhook replay -> idempotent 200, NO double stock deduction, single audit event
 *     - `AUTHORIZED` -> `authorized` status, then `APPROVED` -> `paid`
 *     - `SBP` (`paymentType: "sbp"`) payment -> 200, `paid`, `payment_type = "sbp"`
 *  3. Optional live-server HTTP security checks against `/wp-json/webstore-tochka/v1/webhook`
 *     when WEBSTORE_TEST_URL is set.
 */

require_once __DIR__ . '/bootstrap.php';

if (!defined('WEBSTORE_STANDALONE_TEST')) {
    define('WEBSTORE_STANDALONE_TEST', true);
}

$pluginTochkaDir = dirname(__DIR__) . '/wp-content/plugins/webstore-tochka-pay/includes';
if (is_file($pluginTochkaDir . '/class-wtp-jwt.php')) {
    require_once $pluginTochkaDir . '/class-wtp-jwt.php';
}
if (is_file($pluginTochkaDir . '/class-wtp-client.php')) {
    require_once $pluginTochkaDir . '/class-wtp-client.php';
}
if (is_file($pluginTochkaDir . '/class-wtp-webhook.php')) {
    require_once $pluginTochkaDir . '/class-wtp-webhook.php';
}

/**
 * Reference Tochka 54-FZ `payments_with_receipt` payload builder following docs/TOCHKA_BANK_PAYMENT.md §3.2.
 *
 * @param array<string, mixed> $order
 * @param array<int, array<string, mixed>> $items
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function ws_build_tochka_receipt_payload(array $order, array $items, array $config): array
{
    $toRubles = static fn (int $kopecks): float => round($kopecks / 100, 2);
    $allowedModes = ['card', 'sbp', 'tinkoff', 'dolyame'];

    $requestedModes = $order['payment_modes'] ?? ['card', 'sbp'];
    $modes = array_values(array_intersect($allowedModes, $requestedModes));
    if ($modes === []) {
        $modes = ['card', 'sbp'];
    }

    $receiptItems = [];
    $receiptSumKopecks = 0;
    foreach ($items as $item) {
        $unitKopecks = (int) $item['unit_price_kopecks'];
        $qty = (int) $item['quantity'];
        $receiptSumKopecks += $unitKopecks * $qty;

        $receiptItems[] = [
            'vatType' => $config['vat_type'] ?? 'none',
            'name' => trim($item['title_snapshot'] . ($item['variant_snapshot'] !== '' ? ' — ' . $item['variant_snapshot'] : '')),
            'amount' => $toRubles($unitKopecks),
            'quantity' => $qty,
            'paymentMethod' => 'full_payment',
            'paymentObject' => 'goods',
            'measure' => 'шт.',
        ];
    }

    $shippingKopecks = (int) ($order['shipping_kopecks'] ?? 0);
    if ($shippingKopecks > 0) {
        $receiptSumKopecks += $shippingKopecks;
        $receiptItems[] = [
            'vatType' => $config['vat_type'] ?? 'none',
            'name' => 'Доставка',
            'amount' => $toRubles($shippingKopecks),
            'quantity' => 1,
            'paymentMethod' => 'full_payment',
            'paymentObject' => 'service',
            'measure' => 'усл.',
        ];
    }

    $totalKopecks = (int) $order['total_kopecks'];
    if ($receiptSumKopecks !== $totalKopecks) {
        throw new InvalidArgumentException(
            "54-FZ receipt sum mismatch: items+shipping={$receiptSumKopecks} vs order total={$totalKopecks}"
        );
    }

    return [
        'Data' => [
            'customerCode' => (string) $config['customer_code'],
            'amount' => $toRubles($totalKopecks),
            'purpose' => sprintf('Order #%s — %s', $order['order_number'], $config['store_name'] ?? 'Atelier Webstore'),
            'redirectUrl' => (string) $order['redirect_url'],
            'failRedirectUrl' => (string) $order['fail_redirect_url'],
            'paymentMode' => $modes,
            'paymentLinkId' => (string) $order['order_number'],
            'Client' => [
                'name' => (string) $order['customer_name'],
                'email' => (string) $order['customer_email'],
                'phone' => (string) $order['customer_phone'],
            ],
            'Items' => $receiptItems,
            'Supplier' => [
                'taxCode' => (string) ($config['tax_system'] ?? 'usn_income'),
                'phone' => (string) ($config['supplier_phone'] ?? '+79990000000'),
                'name' => (string) ($config['supplier_name'] ?? 'IP Store Owner'),
            ],
        ],
    ];
}

/**
 * Reference RS256 JWT verifier & idempotent SQLite webhook handler implementing docs/TOCHKA_BANK_PAYMENT.md §4.
 *
 * @return array{status: int, code: string, message: string, idempotent?: bool}
 */
function ws_process_tochka_webhook(PDO $pdo, string $rawBody, string $publicKeyPem, string $expectedCustomerCode): array
{
    $rawBody = trim($rawBody);
    if ($rawBody === '') {
        return ['status' => 400, 'code' => 'empty_body', 'message' => 'Empty webhook body'];
    }

    $parts = explode('.', $rawBody);
    if (count($parts) !== 3) {
        return ['status' => 400, 'code' => 'malformed_jwt', 'message' => 'JWT must have 3 dot-separated segments'];
    }

    [$headerB64, $payloadB64, $sigB64] = $parts;
    $headerRaw = ws_base64url_decode($headerB64);
    $payloadRaw = ws_base64url_decode($payloadB64);
    $sigRaw = ws_base64url_decode($sigB64);

    if ($headerRaw === false || $payloadRaw === false || $sigRaw === false) {
        return ['status' => 400, 'code' => 'invalid_base64url', 'message' => 'Invalid base64url encoding'];
    }

    $header = json_decode($headerRaw, true);
    $payload = json_decode($payloadRaw, true);
    if (!is_array($header) || !is_array($payload)) {
        return ['status' => 400, 'code' => 'invalid_json', 'message' => 'Invalid JWT JSON'];
    }

    // Strict RS256-only enforcement (reject none, HS256, or missing alg)
    if (($header['alg'] ?? null) !== 'RS256') {
        return ['status' => 401, 'code' => 'invalid_alg', 'message' => 'Only RS256 algorithm is permitted'];
    }

    if ($sigRaw === '') {
        return ['status' => 401, 'code' => 'empty_signature', 'message' => 'Empty JWT signature'];
    }

    $signingInput = "{$headerB64}.{$payloadB64}";
    $verified = openssl_verify($signingInput, $sigRaw, $publicKeyPem, OPENSSL_ALGO_SHA256);
    if ($verified !== 1) {
        return ['status' => 401, 'code' => 'invalid_signature', 'message' => 'RS256 signature verification failed'];
    }

    // Verify webhookType
    if (($payload['webhookType'] ?? null) !== 'acquiringInternetPayment') {
        return ['status' => 400, 'code' => 'invalid_webhook_type', 'message' => 'Unexpected webhookType'];
    }

    // Verify customerCode
    if ((string) ($payload['customerCode'] ?? '') !== $expectedCustomerCode) {
        return ['status' => 403, 'code' => 'customer_code_mismatch', 'message' => 'customerCode mismatch'];
    }

    $operationId = (string) ($payload['operationId'] ?? '');
    $paymentLinkId = (string) ($payload['paymentLinkId'] ?? '');
    $eventStatus = strtoupper((string) ($payload['status'] ?? ''));
    $paymentType = strtolower((string) ($payload['paymentType'] ?? 'card'));

    if ($operationId === '' || $eventStatus === '') {
        return ['status' => 400, 'code' => 'missing_fields', 'message' => 'Missing operationId or status'];
    }

    // Lookup order by paymentLinkId (order_number) or tochka_operation_id
    $stmt = $pdo->prepare(
        'SELECT * FROM wp_ws_orders WHERE order_number = :link_id OR tochka_operation_id = :op_id LIMIT 1'
    );
    $stmt->execute([':link_id' => $paymentLinkId, ':op_id' => $operationId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($order)) {
        return ['status' => 404, 'code' => 'order_not_found', 'message' => 'Order not found'];
    }

    // Verify exact kopeck amount match
    if (!isset($payload['amount']) || !is_numeric($payload['amount'])) {
        return ['status' => 422, 'code' => 'invalid_amount', 'message' => 'Missing numeric amount'];
    }
    $receivedKopecks = (int) round(((float) $payload['amount']) * 100);
    $expectedKopecks = (int) $order['total_kopecks'];
    if ($receivedKopecks !== $expectedKopecks) {
        return [
            'status' => 422,
            'code' => 'amount_mismatch',
            'message' => "Amount mismatch: expected {$expectedKopecks} kopecks, got {$receivedKopecks}",
        ];
    }

    // Idempotency key: operationId + ':' + status
    $eventKey = "{$operationId}:{$eventStatus}";

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            "INSERT OR IGNORE INTO wp_ws_payment_events (
                order_id, provider, provider_event_key, operation_id, event_type, status, payment_type, amount_kopecks, payload_json
            ) VALUES (
                :order_id, 'tochka', :event_key, :op_id, 'acquiringInternetPayment', :status, :payment_type, :amount_kopecks, :payload_json
            )"
        );
        $ins->execute([
            ':order_id' => (int) $order['id'],
            ':event_key' => $eventKey,
            ':op_id' => $operationId,
            ':status' => $eventStatus,
            ':payment_type' => $paymentType,
            ':amount_kopecks' => $receivedKopecks,
            ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);

        if ($ins->rowCount() === 0) {
            $pdo->commit();
            return ['status' => 200, 'code' => 'duplicate_ignored', 'message' => 'Event already processed', 'idempotent' => true];
        }

        if ($eventStatus === 'APPROVED') {
            $wasAlreadyPaid = ($order['status'] === 'paid');
            $pdo->prepare(
                "UPDATE wp_ws_orders
                 SET status = 'paid', tochka_operation_id = :op_id, payment_mode = :pmode, paid_at = COALESCE(paid_at, datetime('now')), updated_at = datetime('now')
                 WHERE id = :id"
            )->execute([
                ':op_id' => $operationId,
                ':pmode' => $paymentType,
                ':id' => (int) $order['id'],
            ]);

            if (!$wasAlreadyPaid) {
                $itemsStmt = $pdo->prepare('SELECT variant_id, quantity FROM wp_ws_order_items WHERE order_id = :id');
                $itemsStmt->execute([':id' => (int) $order['id']]);
                $deduct = $pdo->prepare(
                    'UPDATE wp_ws_variants
                     SET stock_qty = MAX(0, stock_qty - :qty1), reserved_qty = MAX(0, reserved_qty - :qty2), updated_at = datetime(\'now\')
                     WHERE id = :vid'
                );
                foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
                    $qty = (int) $item['quantity'];
                    $deduct->execute([':qty1' => $qty, ':qty2' => $qty, ':vid' => (int) $item['variant_id']]);
                }
            }
        } elseif ($eventStatus === 'AUTHORIZED' && $order['status'] !== 'paid') {
            $pdo->prepare(
                "UPDATE wp_ws_orders
                 SET status = 'authorized', tochka_operation_id = :op_id, updated_at = datetime('now')
                 WHERE id = :id"
            )->execute([':op_id' => $operationId, ':id' => (int) $order['id']]);
        }

        $pdo->commit();
        return ['status' => 200, 'code' => 'ok', 'message' => 'Webhook processed', 'idempotent' => false];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// ---------------------------------------------------------------------------
// Test Fixture Setup
// ---------------------------------------------------------------------------
$runner = new WsTestRunner('Tochka Bank Payment & RS256 Webhook Suite');
$dbPath = ws_create_temp_sqlite_path('ws_tochka_');
$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
ws_apply_canonical_schema($pdo);

$tochkaKeys = ws_generate_rsa_keypair();
$rogueKeys = ws_generate_rsa_keypair();
$customerCode = '300000092';

// Seed variant + awaiting_payment orders
$pdo->exec(
    "INSERT INTO wp_ws_variants (product_id, sku, size, color_name, color_hex, price_kopecks, stock_qty, reserved_qty)
     VALUES (101, 'COAT-OAT-M', 'M', 'Oat', '#DDD6CC', 1490000, 10, 4)"
);
$variantId = (int) $pdo->lastInsertId();

$seedOrder = static function (PDO $pdo, int $variantId, string $orderNum, string $opId, int $qty, int $unitKopecks, int $shippingKopecks = 0): int {
    $subtotal = $unitKopecks * $qty;
    $total = $subtotal + $shippingKopecks;
    $pdo->prepare(
        "INSERT INTO wp_ws_orders (
            order_number, access_token, status, currency,
            subtotal_kopecks, shipping_kopecks, discount_kopecks, total_kopecks,
            customer_name, customer_email, customer_phone,
            shipping_method, shipping_address_json, payment_provider, payment_mode,
            tochka_operation_id
        ) VALUES (
            :num, :tok, 'awaiting_payment', 'RUB',
            :sub, :ship, 0, :tot,
            'Anna Ivanova', 'anna@example.com', '+79991234567',
            'courier', '{\"city\":\"Moscow\"}', 'tochka', 'card,sbp', :op
        )"
    )->execute([
        ':num' => $orderNum,
        ':tok' => bin2hex(random_bytes(16)),
        ':sub' => $subtotal,
        ':ship' => $shippingKopecks,
        ':tot' => $total,
        ':op' => $opId,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO wp_ws_order_items (
            order_id, product_id, variant_id, sku, title_snapshot, variant_snapshot,
            unit_price_kopecks, quantity, line_total_kopecks
        ) VALUES (:oid, 101, :vid, 'COAT-OAT-M', 'Linen Coat', 'Oat / M', :unit, :qty, :line)"
    )->execute([
        ':oid' => $orderId,
        ':vid' => $variantId,
        ':unit' => $unitKopecks,
        ':qty' => $qty,
        ':line' => $subtotal,
    ]);
    return $orderId;
};

$order1Id = $seedOrder($pdo, $variantId, 'WS-2026-00042', 'op-card-00042', 2, 1490000, 50000); // 30,300.00 RUB
$order2Id = $seedOrder($pdo, $variantId, 'WS-2026-00043', 'op-auth-00043', 1, 1490000, 0);     // 14,900.00 RUB
$order3Id = $seedOrder($pdo, $variantId, 'WS-2026-00044', 'op-sbp-00044', 1, 1490000, 0);      // 14,900.00 RUB

// ---------------------------------------------------------------------------
// 1. Tochka `payments_with_receipt` 54-FZ Payload Tests
// ---------------------------------------------------------------------------
$runner->test('Tochka payments_with_receipt generates valid 54-FZ payload with exact kopecks->RUB conversion', static function () use ($customerCode): void {
    $payload = ws_build_tochka_receipt_payload(
        [
            'order_number' => 'WS-2026-00042',
            'total_kopecks' => 3030000,
            'shipping_kopecks' => 50000,
            'redirect_url' => 'http://127.0.0.1:8080/order-confirmation/?order=WS-2026-00042&token=abc',
            'fail_redirect_url' => 'http://127.0.0.1:8080/checkout/?payment_failed=1&order=WS-2026-00042',
            'payment_modes' => ['card', 'sbp', 'tinkoff', 'dolyame'],
            'customer_name' => 'Anna Ivanova',
            'customer_email' => 'anna@example.com',
            'customer_phone' => '+79991234567',
        ],
        [
            [
                'title_snapshot' => 'Linen Coat',
                'variant_snapshot' => 'Oat / M',
                'unit_price_kopecks' => 1490000,
                'quantity' => 2,
            ],
        ],
        [
            'customer_code' => $customerCode,
            'vat_type' => 'none',
            'tax_system' => 'usn_income',
            'supplier_phone' => '+79990000000',
            'supplier_name' => 'IP Atelier',
            'store_name' => 'Atelier Webstore',
        ]
    );

    ws_assert_true(isset($payload['Data']), 'Payload must have root Data object');
    $data = $payload['Data'];
    ws_assert_same($customerCode, $data['customerCode']);
    ws_assert_same(30300.0, $data['amount']);
    ws_assert_same('WS-2026-00042', $data['paymentLinkId']);
    ws_assert_same(['card', 'sbp', 'tinkoff', 'dolyame'], $data['paymentMode']);
    ws_assert_same('Anna Ivanova', $data['Client']['name']);
    ws_assert_same('usn_income', $data['Supplier']['taxCode']);
    ws_assert_same(2, count($data['Items']), 'Should include 1 product item + 1 shipping item');

    // Verify 54-FZ fiscal sum equals Data.amount
    $itemsSum = 0.0;
    foreach ($data['Items'] as $item) {
        ws_assert_same('full_payment', $item['paymentMethod']);
        ws_assert_same('none', $item['vatType']);
        $itemsSum += $item['amount'] * $item['quantity'];
    }
    ws_assert_same($data['amount'], round($itemsSum, 2), '54-FZ receipt item sum must match Data.amount');
});

$runner->test('Tochka payload builder rejects mismatched 54-FZ receipt totals', static function () use ($customerCode): void {
    ws_assert_throws(static function () use ($customerCode): void {
        ws_build_tochka_receipt_payload(
            [
                'order_number' => 'WS-BAD',
                'total_kopecks' => 1500000,
                'shipping_kopecks' => 0,
                'redirect_url' => 'http://127.0.0.1:8080/order-confirmation/',
                'fail_redirect_url' => 'http://127.0.0.1:8080/checkout/',
                'customer_name' => 'Bad Total',
                'customer_email' => 'bad@example.com',
                'customer_phone' => '+79990000000',
            ],
            [
                [
                    'title_snapshot' => 'Linen Coat',
                    'variant_snapshot' => 'Oat / M',
                    'unit_price_kopecks' => 1490000,
                    'quantity' => 1,
                ],
            ],
            ['customer_code' => $customerCode]
        );
    }, InvalidArgumentException::class);
});

// ---------------------------------------------------------------------------
// 2. RS256 JWT Verification Security Tests
// ---------------------------------------------------------------------------
$validCardPayload = [
    'webhookType' => 'acquiringInternetPayment',
    'customerCode' => $customerCode,
    'operationId' => 'op-card-00042',
    'paymentLinkId' => 'WS-2026-00042',
    'status' => 'APPROVED',
    'paymentType' => 'card',
    'amount' => 30300.00,
    'maskedPan' => '4276********1234',
    'cardType' => 'MIR',
];

$runner->test('Rejects empty and malformed JWT bodies with 400', static function () use ($pdo, $tochkaKeys, $customerCode): void {
    $r1 = ws_process_tochka_webhook($pdo, '', $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(400, $r1['status']);

    $r2 = ws_process_tochka_webhook($pdo, 'not-a-jwt', $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(400, $r2['status']);

    $r3 = ws_process_tochka_webhook($pdo, 'a.b.c.d', $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(400, $r3['status']);
});

$runner->test('Rejects tampered algorithm alg=none with 401', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload): void {
    $jwtNone = ws_sign_jwt_none($validCardPayload);
    $res = ws_process_tochka_webhook($pdo, $jwtNone, $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(401, $res['status'], 'alg=none must be rejected with 401');
    ws_assert_same('invalid_alg', $res['code']);
});

$runner->test('Rejects algorithm confusion attack alg=HS256 (signed with RSA public key) with 401', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload): void {
    $jwtHs256 = ws_sign_jwt_hs256($validCardPayload, $tochkaKeys['public_pem']);
    $res = ws_process_tochka_webhook($pdo, $jwtHs256, $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(401, $res['status'], 'alg=HS256 must be rejected with 401');
    ws_assert_same('invalid_alg', $res['code']);
});

$runner->test('Rejects invalid RS256 signature (rogue keypair) with 401', static function () use ($pdo, $tochkaKeys, $rogueKeys, $customerCode, $validCardPayload): void {
    $rogueJwt = ws_sign_jwt_rs256($validCardPayload, $rogueKeys['private_pem']);
    $res = ws_process_tochka_webhook($pdo, $rogueJwt, $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(401, $res['status'], 'Rogue RS256 key signature must return 401');
    ws_assert_same('invalid_signature', $res['code']);
});

$runner->test('Rejects tampered payload after valid RS256 signature with 401', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload): void {
    $validJwt = ws_sign_jwt_rs256($validCardPayload, $tochkaKeys['private_pem']);
    [$h, $p, $s] = explode('.', $validJwt);
    $tamperedPayload = $validCardPayload;
    $tamperedPayload['amount'] = 1.00;
    $tamperedJwt = $h . '.' . ws_base64url_encode(json_encode($tamperedPayload, JSON_THROW_ON_ERROR)) . '.' . $s;

    $res = ws_process_tochka_webhook($pdo, $tamperedJwt, $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(401, $res['status'], 'Tampered payload must fail RS256 signature check');
});

$runner->test('Rejects wrong webhookType, wrong customerCode, and unknown order', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload): void {
    $wrongType = $validCardPayload;
    $wrongType['webhookType'] = 'incomingPayment';
    $r1 = ws_process_tochka_webhook($pdo, ws_sign_jwt_rs256($wrongType, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(400, $r1['status']);

    $wrongCust = $validCardPayload;
    $wrongCust['customerCode'] = '999999999';
    $r2 = ws_process_tochka_webhook($pdo, ws_sign_jwt_rs256($wrongCust, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(403, $r2['status']);

    $unknownOrder = $validCardPayload;
    $unknownOrder['paymentLinkId'] = 'WS-UNKNOWN-999';
    $unknownOrder['operationId'] = 'op-unknown-999';
    $r3 = ws_process_tochka_webhook($pdo, ws_sign_jwt_rs256($unknownOrder, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(404, $r3['status']);
});

$runner->test('Rejects wrong payment amount (including 1-kopeck mismatch) without changing order or stock', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload, $order1Id, $variantId): void {
    foreach ([100.00, 30299.99, 30300.01] as $badAmount) {
        $badPayload = $validCardPayload;
        $badPayload['amount'] = $badAmount;
        $jwt = ws_sign_jwt_rs256($badPayload, $tochkaKeys['private_pem']);
        $res = ws_process_tochka_webhook($pdo, $jwt, $tochkaKeys['public_pem'], $customerCode);
        ws_assert_same(422, $res['status'], "Amount {$badAmount} must be rejected");
        ws_assert_same('amount_mismatch', $res['code']);
    }

    // Order must still be awaiting_payment and stock unchanged
    $status = (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$order1Id}")->fetchColumn();
    ws_assert_same('awaiting_payment', $status);
    $v = $pdo->query("SELECT stock_qty, reserved_qty FROM wp_ws_variants WHERE id = {$variantId}")->fetch();
    ws_assert_same(10, (int) $v['stock_qty']);
    ws_assert_same(4, (int) $v['reserved_qty']);
});

// ---------------------------------------------------------------------------
// 3. Valid Webhook Processing & Strict Idempotency
// ---------------------------------------------------------------------------
$runner->test('Valid RS256 APPROVED webhook marks order paid, logs event, and deducts stock once', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload, $order1Id, $variantId): void {
    $jwt = ws_sign_jwt_rs256($validCardPayload, $tochkaKeys['private_pem']);
    $res = ws_process_tochka_webhook($pdo, $jwt, $tochkaKeys['public_pem'], $customerCode);

    ws_assert_same(200, $res['status']);
    ws_assert_false((bool) ($res['idempotent'] ?? true), 'First delivery must not be marked duplicate');

    $order = $pdo->query("SELECT status, paid_at FROM wp_ws_orders WHERE id = {$order1Id}")->fetch();
    ws_assert_same('paid', $order['status']);
    ws_assert_true($order['paid_at'] !== null && $order['paid_at'] !== '', 'paid_at must be set');

    // Order 1 had qty=2 -> stock_qty: 10 -> 8, reserved_qty: 4 -> 2
    $v = $pdo->query("SELECT stock_qty, reserved_qty FROM wp_ws_variants WHERE id = {$variantId}")->fetch();
    ws_assert_same(8, (int) $v['stock_qty'], 'stock_qty deducted by 2');
    ws_assert_same(2, (int) $v['reserved_qty'], 'reserved_qty released by 2');

    $eventCount = (int) $pdo->query("SELECT COUNT(*) FROM wp_ws_payment_events WHERE operation_id = 'op-card-00042'")->fetchColumn();
    ws_assert_same(1, $eventCount);
});

$runner->test('Duplicate webhook replay returns idempotent 200 without double stock deduction', static function () use ($pdo, $tochkaKeys, $customerCode, $validCardPayload, $order1Id, $variantId): void {
    $jwt = ws_sign_jwt_rs256($validCardPayload, $tochkaKeys['private_pem']);
    // Replay 3 times
    for ($i = 0; $i < 3; $i++) {
        $res = ws_process_tochka_webhook($pdo, $jwt, $tochkaKeys['public_pem'], $customerCode);
        ws_assert_same(200, $res['status'], 'Duplicate webhook must return HTTP 200');
        ws_assert_true((bool) ($res['idempotent'] ?? false), 'Duplicate must be flagged idempotent');
    }

    $v = $pdo->query("SELECT stock_qty, reserved_qty FROM wp_ws_variants WHERE id = {$variantId}")->fetch();
    ws_assert_same(8, (int) $v['stock_qty'], 'stock_qty must NOT be double-deducted');
    ws_assert_same(2, (int) $v['reserved_qty'], 'reserved_qty must NOT be double-decremented');

    $eventCount = (int) $pdo->query("SELECT COUNT(*) FROM wp_ws_payment_events WHERE operation_id = 'op-card-00042'")->fetchColumn();
    ws_assert_same(1, $eventCount, 'Audit log must remain at 1 event for duplicate retries');
});

$runner->test('AUTHORIZED -> APPROVED two-stage flow and SBP paymentType flow work cleanly', static function () use ($pdo, $tochkaKeys, $customerCode, $order2Id, $order3Id, $variantId): void {
    // Stage 1: AUTHORIZED on order 2 (qty=1) -> does not deduct stock yet
    $authPayload = [
        'webhookType' => 'acquiringInternetPayment',
        'customerCode' => $customerCode,
        'operationId' => 'op-auth-00043',
        'paymentLinkId' => 'WS-2026-00043',
        'status' => 'AUTHORIZED',
        'paymentType' => 'card',
        'amount' => 14900.00,
    ];
    $rAuth = ws_process_tochka_webhook($pdo, ws_sign_jwt_rs256($authPayload, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(200, $rAuth['status']);
    ws_assert_same('authorized', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$order2Id}")->fetchColumn());
    ws_assert_same(8, (int) $pdo->query("SELECT stock_qty FROM wp_ws_variants WHERE id = {$variantId}")->fetchColumn());

    // Stage 2: APPROVED on order 2 -> transitions to paid and deducts 1 unit (8 -> 7)
    $authPayload['status'] = 'APPROVED';
    $rApp = ws_process_tochka_webhook($pdo, ws_sign_jwt_rs256($authPayload, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(200, $rApp['status']);
    ws_assert_same('paid', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$order2Id}")->fetchColumn());
    ws_assert_same(7, (int) $pdo->query("SELECT stock_qty FROM wp_ws_variants WHERE id = {$variantId}")->fetchColumn());

    // SBP APPROVED on order 3 (qty=1) -> paid, payment_type=sbp, stock 7 -> 6
    $sbpPayload = [
        'webhookType' => 'acquiringInternetPayment',
        'customerCode' => $customerCode,
        'operationId' => 'op-sbp-00044',
        'paymentLinkId' => 'WS-2026-00044',
        'status' => 'APPROVED',
        'paymentType' => 'sbp',
        'amount' => 14900.00,
    ];
    $rSbp = ws_process_tochka_webhook($pdo, ws_sign_jwt_rs256($sbpPayload, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode);
    ws_assert_same(200, $rSbp['status']);
    ws_assert_same('paid', (string) $pdo->query("SELECT status FROM wp_ws_orders WHERE id = {$order3Id}")->fetchColumn());
    ws_assert_same('sbp', (string) $pdo->query("SELECT payment_type FROM wp_ws_payment_events WHERE operation_id = 'op-sbp-00044'")->fetchColumn());
    ws_assert_same(6, (int) $pdo->query("SELECT stock_qty FROM wp_ws_variants WHERE id = {$variantId}")->fetchColumn());
});

// ---------------------------------------------------------------------------
// 3b. Direct Production Plugin Tests (WTP_JWT, WTP_Client, WTP_Webhook)
// ---------------------------------------------------------------------------
if (class_exists('WTP_JWT') && class_exists('WTP_Webhook') && class_exists('WTP_Client')) {
    $runner->test('Production WTP_JWT & WTP_Webhook enforce RS256, customerCode, amount, and idempotency', static function () use ($tochkaKeys, $rogueKeys, $customerCode): void {
        $orderStub = [
            'id' => 77,
            'order_number' => 'WS-2026-00777',
            'status' => 'awaiting_payment',
            'total_kopecks' => 1566000, // 15 660.00 RUB (e.g. 17 400 - 10% ATELIER10, free shipping)
        ];
        $recorded = [];
        $transitions = 0;

        $findOrder = static fn (string $linkId, string $opId): ?array => ($linkId === 'WS-2026-00777' || $opId === 'op-prod-777') ? $orderStub : null;
        $recordEvent = static function (array $event) use (&$recorded): bool {
            $k = (string) $event['provider_event_key'];
            if (isset($recorded[$k])) {
                return false;
            }
            $recorded[$k] = $event;
            return true;
        };
        $transition = static function (int $orderId, string $status, ?string $paymentType) use (&$transitions): bool {
            $transitions++;
            return true;
        };

        $payload = [
            'webhookType' => 'acquiringInternetPayment',
            'customerCode' => $customerCode,
            'operationId' => 'op-prod-777',
            'paymentLinkId' => 'WS-2026-00777',
            'status' => 'APPROVED',
            'paymentType' => 'sbp',
            'amount' => 15660.00,
        ];

        // Reject alg=none, alg=HS256, rogue RS256
        ws_assert_same(401, WTP_Webhook::process_raw_jwt(ws_sign_jwt_none($payload), $tochkaKeys['public_pem'], $customerCode, $findOrder, $recordEvent, $transition)['http_status']);
        ws_assert_same(401, WTP_Webhook::process_raw_jwt(ws_sign_jwt_hs256($payload, $tochkaKeys['public_pem']), $tochkaKeys['public_pem'], $customerCode, $findOrder, $recordEvent, $transition)['http_status']);
        ws_assert_same(401, WTP_Webhook::process_raw_jwt(ws_sign_jwt_rs256($payload, $rogueKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode, $findOrder, $recordEvent, $transition)['http_status']);

        // Reject wrong amount (17 400 instead of discounted 15 660)
        $badAmt = $payload;
        $badAmt['amount'] = 17400.00;
        ws_assert_same(422, WTP_Webhook::process_raw_jwt(WTP_JWT::sign_rs256($badAmt, $tochkaKeys['private_pem']), $tochkaKeys['public_pem'], $customerCode, $findOrder, $recordEvent, $transition)['http_status']);
        ws_assert_same(0, $transitions, 'No transition on amount mismatch');

        // Valid RS256 -> 200 & single transition
        $validJwt = WTP_JWT::sign_rs256($payload, $tochkaKeys['private_pem']);
        $ok1 = WTP_Webhook::process_raw_jwt($validJwt, $tochkaKeys['public_pem'], $customerCode, $findOrder, $recordEvent, $transition);
        ws_assert_same(200, $ok1['http_status']);
        ws_assert_false((bool) ($ok1['body']['idempotent'] ?? true));
        ws_assert_same(1, $transitions);

        // Duplicate replay -> idempotent 200, zero extra transitions
        $ok2 = WTP_Webhook::process_raw_jwt($validJwt, $tochkaKeys['public_pem'], $customerCode, $findOrder, $recordEvent, $transition);
        ws_assert_same(200, $ok2['http_status']);
        ws_assert_true((bool) ($ok2['body']['idempotent'] ?? false));
        ws_assert_same(1, $transitions, 'Duplicate replay must not double-transition');
    });

    $runner->test('Production WTP_Client::build_receipt_payload maintains exact 54-FZ item sum parity', static function () use ($customerCode): void {
        $cfg = [
            'mode' => 'sandbox',
            'customer_code' => $customerCode,
            'vat_type' => 'none',
            'tax_system' => 'usn_income',
            'supplier_name' => 'Atelier Webstore',
            'supplier_phone' => '+79990000000',
        ];
        // Case A: Standard order < 15 000 ₽ with 500 ₽ courier shipping
        $orderA = [
            'order_number' => 'WS-2026-00801',
            'access_token' => 'tok801',
            'subtotal_kopecks' => 890000,
            'shipping_kopecks' => 50000,
            'discount_kopecks' => 0,
            'total_kopecks' => 940000,
            'shipping_method' => 'courier',
            'customer_name' => 'Elena Petrova',
            'customer_email' => 'elena@example.com',
            'customer_phone' => '+79990001122',
        ];
        $itemsA = [[
            'title_snapshot' => 'Brushed Cashmere Scarf',
            'variant_snapshot' => 'Stone / One Size',
            'unit_price_kopecks' => 890000,
            'quantity' => 1,
        ]];
        $payloadA = WTP_Client::build_receipt_payload($orderA, $itemsA, ['card', 'sbp'], $cfg);
        $sumA = 0.0;
        foreach ($payloadA['Data']['Items'] as $it) {
            $sumA += ((float) $it['amount']) * ((int) $it['quantity']);
        }
        ws_assert_same(9400.0, (float) $payloadA['Data']['amount']);
        ws_assert_same((float) $payloadA['Data']['amount'], round($sumA, 2), '54-FZ sum with shipping must match Data.amount');

        // Case B: Order >= 15 000 ₽ with complimentary shipping (0 ₽)
        $orderB = $orderA;
        $orderB['order_number'] = 'WS-2026-00802';
        $orderB['subtotal_kopecks'] = 1740000;
        $orderB['shipping_kopecks'] = 0;
        $orderB['total_kopecks'] = 1740000;
        $itemsB = [[
            'title_snapshot' => 'Oat Linen Trench Coat',
            'variant_snapshot' => 'Oat / M',
            'unit_price_kopecks' => 1740000,
            'quantity' => 1,
        ]];
        $payloadB = WTP_Client::build_receipt_payload($orderB, $itemsB, ['card'], $cfg);
        $sumB = 0.0;
        foreach ($payloadB['Data']['Items'] as $it) {
            $sumB += ((float) $it['amount']) * ((int) $it['quantity']);
        }
        ws_assert_same(17400.0, (float) $payloadB['Data']['amount']);
        ws_assert_same((float) $payloadB['Data']['amount'], round($sumB, 2), '54-FZ sum with free shipping must match Data.amount');
        ws_assert_same(1, count($payloadB['Data']['Items']), 'Free shipping must not add a 0-ruble delivery row');

        // Case C: Discounted multi-qty order with odd-kopeck remainder (ATELIER10 / WELCOME1500)
        $orderC = $orderA;
        $orderC['order_number'] = 'WS-2026-00803';
        $orderC['subtotal_kopecks'] = 999999;  // 3 * 3333.33 RUB
        $orderC['discount_kopecks'] = 100000;  // 1000.00 RUB off -> 899999 kopecks (not evenly divisible by 3!)
        $orderC['shipping_kopecks'] = 50000;   // +500.00 RUB courier
        $orderC['total_kopecks'] = 949999;     // 9499.99 RUB
        $itemsC = [[
            'title_snapshot' => 'Cashmere Crewneck Sweater',
            'variant_snapshot' => 'Oat / M',
            'unit_price_kopecks' => 333333,
            'quantity' => 3,
        ]];
        $payloadC = WTP_Client::build_receipt_payload($orderC, $itemsC, ['card', 'sbp'], $cfg);
        $sumC = 0;
        foreach ($payloadC['Data']['Items'] as $it) {
            $sumC += (int) round(((float) $it['amount']) * 100) * ((int) $it['quantity']);
        }
        ws_assert_same(9499.99, (float) $payloadC['Data']['amount']);
        ws_assert_same(949999, $sumC, '54-FZ discounted odd-kopeck split sum must match total_kopecks to exact kopeck');
        ws_assert_contains('token=tok801', (string) ($payloadC['Data']['failRedirectUrl'] ?? ''), 'failRedirectUrl must include access_token for Sprint 3 payment recovery');
    });

    $runner->test('Production WTP_Client::get_webhook_public_key_pem fails closed when key unset in production', static function (): void {
        $prevMode = getenv('WEBSTORE_TOCHKA_MODE');
        $prevKey = getenv('TOCHKA_WEBHOOK_PUBLIC_KEY');
        try {
            putenv('WEBSTORE_TOCHKA_MODE=production');
            putenv('TOCHKA_WEBHOOK_PUBLIC_KEY=');
            ws_assert_same('', WTP_Client::get_webhook_public_key_pem(), 'Production mode without public key must fail closed (empty string)');
        } finally {
            putenv($prevMode === false ? 'WEBSTORE_TOCHKA_MODE' : "WEBSTORE_TOCHKA_MODE={$prevMode}");
            putenv($prevKey === false ? 'TOCHKA_WEBHOOK_PUBLIC_KEY' : "TOCHKA_WEBHOOK_PUBLIC_KEY={$prevKey}");
        }
    });

    $runner->test('Production WTP_Webhook::build_readiness_response returns 200 readiness contract', static function (): void {
        ws_assert_true(method_exists('WTP_Webhook', 'build_readiness_response'), 'WTP_Webhook::build_readiness_response must exist');
        ws_assert_true(method_exists('WTP_Webhook', 'handle_readiness_request'), 'WTP_Webhook::handle_readiness_request must exist');

        $httpsReady = WTP_Webhook::build_readiness_response(true);
        ws_assert_same(200, $httpsReady['http_status'], 'Readiness HTTP status');
        ws_assert_same(true, $httpsReady['body']['ok'] ?? null, 'readiness ok');
        ws_assert_same('ready', $httpsReady['body']['status'] ?? null, 'readiness status');
        ws_assert_same('tochka', $httpsReady['body']['provider'] ?? null, 'readiness provider');
        ws_assert_same('acquiringInternetPayment', $httpsReady['body']['webhook_type'] ?? null, 'readiness webhook_type');
        ws_assert_same(true, $httpsReady['body']['https'] ?? null, 'readiness https=true');

        $httpReady = WTP_Webhook::build_readiness_response(false);
        ws_assert_same(200, $httpReady['http_status']);
        ws_assert_same(false, $httpReady['body']['https'] ?? null, 'readiness https=false');

        // Auto-detection from reverse-proxy header
        $prevProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
        try {
            $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https, http';
            $autoReady = WTP_Webhook::build_readiness_response();
            ws_assert_same(200, $autoReady['http_status']);
            ws_assert_same(true, $autoReady['body']['https'] ?? null, 'Auto-detected forwarded HTTPS');
        } finally {
            if ($prevProto === null) {
                unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
            } else {
                $_SERVER['HTTP_X_FORWARDED_PROTO'] = $prevProto;
            }
        }
    });
}

// ---------------------------------------------------------------------------
// 4. Optional Live Server Webhook Security Checks
// ---------------------------------------------------------------------------
$liveUrl = getenv('WEBSTORE_TEST_URL');
if (is_string($liveUrl) && $liveUrl !== '') {
    $webhookUrl = rtrim($liveUrl, '/') . '/wp-json/webstore-tochka/v1/webhook';

    $runner->test('Live Webhook: GET and HEAD readiness probes return 200 OK JSON', static function () use ($webhookUrl): void {
        $getResp = ws_http_request('GET', $webhookUrl);
        ws_assert_same(200, $getResp['status'], "GET {$webhookUrl} HTTP status");
        $data = json_decode($getResp['body'], true, 512, JSON_THROW_ON_ERROR);
        ws_assert_same(true, $data['ok'] ?? null, 'webhook readiness ok');
        ws_assert_same('ready', $data['status'] ?? null, 'webhook readiness status');
        ws_assert_same('tochka', $data['provider'] ?? null, 'webhook readiness provider');
        ws_assert_same('acquiringInternetPayment', $data['webhook_type'] ?? null, 'webhook readiness webhook_type');
        ws_assert_true(is_bool($data['https'] ?? null), 'webhook readiness https must be bool');

        $headResp = ws_http_request('HEAD', $webhookUrl, null, ['Connection' => 'close']);
        ws_assert_same(200, $headResp['status'], "HEAD {$webhookUrl} HTTP status");
    });

    $runner->test('Live Webhook: rejects empty, malformed, alg=none, alg=HS256, and rogue RS256', static function () use ($webhookUrl, $rogueKeys, $tochkaKeys, $validCardPayload): void {
        $cases = [
            'empty' => ['', [400, 401]],
            'malformed' => ['not-a-valid-jwt', [400, 401]],
            'alg=none' => [ws_sign_jwt_none($validCardPayload), [400, 401]],
            'alg=HS256' => [ws_sign_jwt_hs256($validCardPayload, $tochkaKeys['public_pem']), [400, 401]],
            'rogue-RS256' => [ws_sign_jwt_rs256($validCardPayload, $rogueKeys['private_pem']), [401]],
        ];
        foreach ($cases as $label => [$body, $allowedStatuses]) {
            $resp = ws_http_request('POST', $webhookUrl, $body, ['Content-Type' => 'text/plain']);
            ws_assert_true(
                in_array($resp['status'], $allowedStatuses, true),
                "Live webhook case '{$label}' returned HTTP {$resp['status']} (expected " . implode('/', $allowedStatuses) . "): {$resp['body']}"
            );
        }
    });
}

exit($runner->finish());
