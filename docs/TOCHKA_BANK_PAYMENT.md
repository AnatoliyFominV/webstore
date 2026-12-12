# Tochka Bank Payment Integration Specification (`webstore-tochka-pay`)

## 1. Overview

All online payments in the webstore are processed through **Tochka Bank Open API (UAPI) — Internet Acquiring v1.0**.
The integration supports:
- Bank cards (Mir, Visa, Mastercard) — `card`
- Faster Payments System (СБП / SBP QR) — `sbp`
- T-Pay — `tinkoff`
- Dolyame (BNPL) — `dolyame`
- Automatic 54-FZ fiscal receipts via the `payments_with_receipt` endpoint.

---

## 2. Payment Flow Sequence

```mermaid
sequenceDiagram
    actor Buyer
    participant Store as Webstore (webstore-core + webstore-tochka-pay)
    participant DB as SQLite (.ht.sqlite)
    participant Tochka as Tochka Bank UAPI (enter.tochka.com)

    Buyer->>Store: POST /wp-json/webstore/v1/checkout (cart, shipping, email/phone, paymentMode)
    Store->>DB: Create order (status = pending), reserve stock
    Store->>Tochka: POST /uapi/acquiring/v1.0/payments_with_receipt (Bearer Token)
    Tochka-->>Store: 200 OK { operationId, paymentLink, status: "CREATED" }
    Store->>DB: Save operationId & paymentLink (status = awaiting_payment)
    Store-->>Buyer: Return paymentLink URL
    Buyer->>Tochka: Complete payment (Card / SBP QR)
    Tochka-->>Buyer: Redirect to redirectUrl (/order-received/?order=...)
    Tochka->>Store: POST /wp-json/webstore-tochka/v1/webhook (Content-Type: text/plain, RS256 JWT)
    Store->>Store: Verify RS256 JWT signature with Tochka public key
    Store->>DB: Idempotently record event, mark order = paid, finalize stock
    Store-->>Tochka: HTTP 200 OK
```

---

## 3. API Endpoints & Contracts

### 3.1 Base URLs
- **Production:** `https://enter.tochka.com/uapi/acquiring/v1.0`
- **Sandbox (Tochka):** `https://enter.tochka.com/sandbox/v2/acquiring/v1.0`
- **Local Dev / CI Mock:** Built-in WordPress endpoint `/wp-json/webstore-tochka/v1/sandbox-pay/{operationId}` (active ONLY when `WEBSTORE_TOCHKA_MODE=sandbox`).

### 3.2 Create Payment Link with 54-FZ Receipt
- **Method & Path:** `POST /payments_with_receipt`
- **Headers:**
  - `Authorization: Bearer <TOCHKA_JWT_TOKEN>`
  - `Content-Type: application/json`
- **Request Payload:**
```json
{
  "Data": {
    "customerCode": "300000092",
    "amount": 14900.00,
    "purpose": "Order #WS-2026-00042 — Atelier Webstore",
    "redirectUrl": "https://store.example.com/order-confirmation/?order=WS-2026-00042&token=...",
    "failRedirectUrl": "https://store.example.com/checkout/?payment_failed=1&order=WS-2026-00042",
    "paymentMode": ["card", "sbp", "tinkoff", "dolyame"],
    "paymentLinkId": "WS-2026-00042",
    "Client": {
      "name": "Anna Ivanova",
      "email": "anna@example.com",
      "phone": "+79991234567"
    },
    "Items": [
      {
        "vatType": "none",
        "name": "Linen Coat — Oat / M",
        "amount": 14900.00,
        "quantity": 1,
        "paymentMethod": "full_payment",
        "paymentObject": "goods",
        "measure": "шт."
      }
    ],
    "Supplier": {
      "taxCode": "usn_income",
      "phone": "+79990000000",
      "name": "IP Store Owner"
    }
  }
}
```
> **Note:** Amounts are stored in **kopecks** (`INTEGER`) in SQLite and converted to `round($kopecks / 100, 2)` exclusively at the Tochka API serialization boundary to eliminate floating-point drift.

### 3.3 Check Payment Status (Fallback Reconciliation)
- **Method & Path:** `GET /payments/{operationId}`
- Used by WP-Cron reconciliation job (every 5 minutes for orders stuck in `awaiting_payment` > 2 minutes) and on the Order Confirmation page if the customer returns before the 5–10s webhook arrives.

### 3.4 Refund Payment
- **Method & Path:** `POST /payments/{operationId}/refund`
- Triggered from WP-Admin Order detail page (`Refund via Tochka`), records refund event and transitions order to `refunded`.

---

## 4. Webhook Handling (`acquiringInternetPayment`)

- **Endpoint:** `POST /wp-json/webstore-tochka/v1/webhook`
- **Transport:** HTTPS (port 443 in production), `Content-Type: text/plain`
- **Body:** Raw RS256-signed JWT string.

### Verification Steps (Strict Security Order)
1. Read raw HTTP body (`$request->get_body()`), reject empty or malformed 3-part JWT with `400`.
2. Verify JWT header `alg === "RS256"` (never accept `none` or `HS256`).
3. Verify RSA-SHA256 signature using `openssl_verify()` with Tochka Bank's configured public key (`TOCHKA_WEBHOOK_PUBLIC_KEY_PEM` or JWK). Reject invalid signatures with `401`.
4. Decode payload and verify:
   - `webhookType === "acquiringInternetPayment"`
   - `customerCode` matches configured merchant `TOCHKA_CUSTOMER_CODE`
   - `paymentLinkId` (or `operationId`) matches an existing order in `wp_ws_orders`.
   - `amount` matches the order total (converted to kopecks) — reject mismatch with alert log.
5. **Idempotency:** Insert `(operation_id, event_type, status)` into `wp_ws_payment_events` with `UNIQUE(provider_event_key)`. If already processed, return `200 OK` immediately without double-processing.
6. **State Transition:**
   - `status === "APPROVED"` -> mark order `paid`, store `paymentType`, `maskedPan`, `cardType`, `paid_at`, finalize inventory deduction, trigger confirmation email.
   - `status === "AUTHORIZED"` -> mark order `authorized` (for 2-stage capture if enabled).
7. Always return HTTP `200 OK` on valid handled/duplicate events (Tochka retries up to 30 times every 10s on non-200).

---

## 5. Configuration & Environment Variables

| Variable | Required | Description |
|---|---|---|
| `WEBSTORE_TOCHKA_MODE` | Yes | `sandbox` (local/CI simulator) or `production` |
| `TOCHKA_API_BASE_URL` | No | Defaults to `https://enter.tochka.com/uapi/acquiring/v1.0` |
| `TOCHKA_JWT_TOKEN` | Prod | Bearer JWT / OAuth2 token with acquiring & webhook permissions |
| `TOCHKA_CUSTOMER_CODE` | Prod | 9-character Tochka customer code (not INN) |
| `TOCHKA_MERCHANT_ID` | Prod | Merchant terminal ID |
| `TOCHKA_WEBHOOK_PUBLIC_KEY` | Prod | Tochka Bank RS256 public key (PEM) for webhook verification |
| `TOCHKA_TAX_SYSTEM` | Prod | 54-FZ taxation code (e.g., `usn_income`, `osn`, `patent`) |
| `TOCHKA_VAT_TYPE` | Prod | Default item VAT (`none`, `vat0`, `vat5`, `vat7`, `vat10`, `vat20`) |

---

## 6. Local Sandbox Mode

When `WEBSTORE_TOCHKA_MODE=sandbox`:
- Creating a payment returns a local URL: `/wp-json/webstore-tochka/v1/sandbox-pay/{operationId}`.
- Opening that URL renders a clean simulated Tochka Bank checkout page where a human, QA script, or CEO can click:
  - **Pay with Card (APPROVED)**
  - **Pay with SBP QR (APPROVED)**
  - **Simulate Payment Failure / Cancel**
- Clicking Pay generates a real RS256-signed JWT using a locally generated ephemeral RSA keypair, posts it to `/wp-json/webstore-tochka/v1/webhook`, verifies the full webhook code path, and redirects the browser to `redirectUrl`!
