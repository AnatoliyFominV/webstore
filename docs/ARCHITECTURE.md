# Webstore Architecture — WordPress + SQLite (LightSQL) + Modular Addons + Tochka Bank

## 1. Executive Summary

This webstore is built on a deliberately lean, single-server-capable stack designed for high visual craft (inspired by editorial minimalist clothing boutiques such as Makie Clothier), zero database-daemon overhead, and native Russian e-commerce payments via **Tochka Bank Open API (Acquiring & SBP)**:

- **CMS & Application Kernel:** WordPress 6.x (PHP 8.3+)
- **Database Engine ("LightSQL"):** SQLite 3 via the official WordPress **`sqlite-database-integration`** drop-in (`wp-content/db.php`) backed by a single ACID-compliant database file (`wp-content/database/.ht.sqlite`) configured in WAL mode.
- **Custom Theme:** `wp-content/themes/webstore-atelier` — minimalist editorial storefront theme with design tokens derived from `analysis/`.
- **Modular Addons (WordPress Plugins):**
  1. `webstore-core` — Lightweight SQLite-native e-commerce engine (products, variants/SKUs, inventory reservations, sessions/carts, orders, promo codes, REST API).
  2. `webstore-tochka-pay` — Tochka Bank Internet Acquiring & SBP payment gateway addon (54-FZ fiscal receipts via `payments_with_receipt`, RS256 JWT webhook verification for `acquiringInternetPayment`, idempotent order reconciliation, and built-in sandbox/mock mode for local & CI testing).
  3. `mu-plugins/webstore-sqlite-tune.php` — Must-use plugin enforcing SQLite WAL pragmas (`busy_timeout`, `synchronous=NORMAL`, `foreign_keys=ON`), security headers, and `/wp-json/webstore/v1/health` readiness probe.
  4. **Optional Addon Compatibility:** Designed so standard WordPress addons (SEO/sitemap, media WebP optimization, caching, multilingual/Polylang, or WooCommerce bridge if ever needed) plug in cleanly without requiring MySQL.

---

## 2. System Context & Component Diagram

```mermaid
flowchart TB
    User["Customer Browser / Mobile"]
    Admin["Store Admin (WP-Admin)"]
    Tochka["Tochka Bank Open API<br/>(Acquiring v1.0 / SBP / 54-FZ)"]

    subgraph Server["Webstore Runtime (PHP 8.3 + Nginx/PHP-FPM or built-in server)"]
        WP["WordPress Core 6.x"]
        Theme["Theme: webstore-atelier<br/>(Editorial Storefront UI)"]
        CoreAddon["Addon: webstore-core<br/>(Catalog, Variants, Cart, Orders, REST)"]
        PayAddon["Addon: webstore-tochka-pay<br/>(Payment Links, 54-FZ Receipts, JWT Webhooks)"]
        MU["MU-Plugin: webstore-sqlite-tune<br/>(WAL, Health Check, Security Headers)"]
        DropIn["SQLite Drop-In<br/>(sqlite-database-integration/db.php)"]
        DB[("SQLite File<br/>wp-content/database/.ht.sqlite")]
    end

    User -->|HTTPS Storefront & Cart| Theme
    Admin -->|WP-Admin Catalog & Orders| WP
    Theme --> CoreAddon
    CoreAddon --> PayAddon
    WP --> DropIn
    CoreAddon --> DropIn
    PayAddon --> DropIn
    MU --> DropIn
    DropIn --> DB
    PayAddon -->|"POST /uapi/acquiring/v1.0/payments_with_receipt"| Tochka
    User -->|Redirect to Payment Page / SBP QR| Tochka
    Tochka -->|"POST RS256 JWT Webhook (acquiringInternetPayment)"| PayAddon
```

---

## 3. Why WordPress + SQLite ("LightSQL") + Modular Addons?

| Concern | Traditional WP + MySQL + Heavy WooCommerce | Our LightSQL WP + Modular Addons |
|---|---|---|
| **Infrastructure** | Requires MySQL/MariaDB daemon, tuning, backups | Single file `.ht.sqlite` + PHP 8.3 (zero DB daemon) |
| **Backups & Portability** | `mysqldump` cron, charset/collation drift | Atomic SQLite online backup (`VACUUM INTO`) or snapshot |
| **Local Dev & CI** | Docker Compose stack needed | Boots in < 2 seconds with `php -S` + SQLite |
| **SQLite Compatibility** | Heavy WooCommerce extensions often run MySQL-specific SQL (`LOCK TABLES`, `ON DUPLICATE KEY` quirks) | `webstore-core` writes clean ANSI/SQLite-friendly SQL through `$wpdb` + WordPress CPTs |
| **Editorial Flexibility** | Strong (Gutenberg/pages/media) | Full WordPress CMS for Lookbooks, Journal, About, Size Guides, Media |
| **Payments** | Generic third-party gateways | First-class Tochka Bank Acquiring + SBP + 54-FZ receipt support |

---

## 4. Repository & Runtime Layout

```text
webstore/
├── .github/workflows/
│   ├── ci.yml                       # Lint, SQLite smoke tests, Tochka webhook tests, Playwright E2E
│   └── deploy.yml                   # Bundle WP + SQLite drop-in + wp-content -> SSH/rsync deploy
├── analysis/                        # Reference audit of makieclothier.com (design, colors, db, ideas)
├── docs/
│   ├── ARCHITECTURE.md              # This document
│   ├── DATABASE_SQLITE.md           # SQLite tables, WAL tuning, migrations, backup strategy
│   ├── TOCHKA_BANK_PAYMENT.md       # Tochka Bank Open API v1.0 integration & security spec
│   └── SPRINT_BOARD.md              # Continuous sprint roadmap managed by CEO
├── wp-content/
│   ├── mu-plugins/
│   │   └── webstore-sqlite-tune.php # SQLite pragmas, security headers, health endpoint
│   ├── plugins/
│   │   ├── webstore-core/           # Store engine addon (CPTs, custom SQLite tables, REST API, admin)
│   │   └── webstore-tochka-pay/     # Tochka Bank payment gateway addon + sandbox simulator
│   └── themes/
│       └── webstore-atelier/        # Editorial minimalist theme
├── scripts/
│   ├── setup-local.sh               # Bootstraps local WordPress + SQLite + seed catalog
│   ├── screenshot.py                # Headless Chromium screenshot runner for vision QA
│   └── run-tests.sh                 # Unified test suite runner
└── tests/                           # PHP unit/integration tests + E2E tests
```

---

## 5. Modular Addon Breakdown

### 5.1 `webstore-core` (Store Engine Addon)
- **Catalog Management:**
  - Custom Post Type `ws_product` (integrates with WP Media Library, block editor descriptions, SEO permalinks `/product/{slug}/`).
  - Taxonomies: `ws_category` (Collections/Categories: Women, Men, Kids, Home, Accessories), `ws_season` (FW26, SS27), `ws_material` (Linen, Cashmere, Wool, Organic Cotton).
  - Normalized custom SQLite table `wp_ws_variants` for SKU, size, color swatch, price (minor units — kopecks), compare-at price, stock quantity, and active flag.
- **Cart & Checkout:**
  - Stateless signed cookie + server-side `wp_ws_carts` SQLite table (supports guest & logged-in shoppers).
  - Atomic stock reservation during checkout initiation (`wp_ws_orders` + `wp_ws_order_items`).
  - Clean REST API under `/wp-json/webstore/v1/`:
    - `GET /products`, `GET /products/{slug}`
    - `GET /cart`, `POST /cart/items`, `PATCH /cart/items/{id}`, `DELETE /cart/items/{id}`
    - `POST /checkout` (validates stock & customer details, creates order, calls registered payment gateway hook `webstore_initiate_payment`)
    - `GET /orders/{order_number}?token=...` (order status page)
- **WP-Admin Interface:**
  - Product variant matrix metabox (sizes, colors, prices, stock).
  - Orders dashboard with status filtering (`pending`, `awaiting_payment`, `paid`, `processing`, `shipped`, `cancelled`, `refunded`), manual fulfillment notes, and Tochka transaction audit trail.

### 5.2 `webstore-tochka-pay` (Tochka Bank Payment Addon)
- Hooks into `webstore-core` checkout flow (`webstore_initiate_payment`).
- Creates Tochka Bank payment links with 54-FZ fiscal receipts via `POST /uapi/acquiring/v1.0/payments_with_receipt` (supporting `card`, `sbp`, `tinkoff`, `dolyame`).
- Exposes webhook endpoint `POST /wp-json/webstore-tochka/v1/webhook`:
  - Validates RS256 JWT signature against Tochka Bank's public JWK/PEM key.
  - Processes `acquiringInternetPayment` events (`APPROVED`, `AUTHORIZED`) idempotently using `operationId` + `paymentLinkId`.
  - Updates order status, deducts stock, logs immutable audit entry in `wp_ws_payment_events`, and responds `200 OK`.
- Includes a **Local Sandbox Simulator** (`WEBSTORE_TOCHKA_MODE=sandbox`) so QA, CI, and the CEO can complete full checkout -> payment page -> signed JWT webhook -> paid order flows locally without live bank credentials.
- Full specification in [`docs/TOCHKA_BANK_PAYMENT.md`](TOCHKA_BANK_PAYMENT.md).

### 5.3 `webstore-atelier` (Editorial Storefront Theme)
- Minimalist, photography-forward clothing boutique theme inspired by `analysis/design.md` and `analysis/colors.md`.
- Templates: Homepage (editorial hero + curated collections + lookbook grid + journal teaser), Category/Shop archive with instant size/color filters, Product Detail Page (sticky info column + stacked editorial imagery + size guide modal + variant selector), Slide-over Cart Drawer, Clean Single-Page Checkout (Card / SBP via Tochka Bank), Order Confirmation, Lookbook & About pages.
- Zero heavy JS framework lock-in: clean semantic HTML, CSS custom properties (`tokens.css`), and lightweight vanilla JS modules.

### 5.4 Recommended Ecosystem Addons (Plug-and-Play)
- **SQLite Integration:** `sqlite-database-integration` (mandatory drop-in, bundled in CI/deploy).
- **SEO & OpenGraph:** Lightweight metadata built into `webstore-atelier` (or The SEO Framework).
- **Media Optimization:** Native WordPress WebP/AVIF sub-sizes + lazy loading (`loading="lazy"`, `fetchpriority="high"` on LCP hero).
- **Security:** `wp-content/database/.ht.sqlite` blocked from HTTP access via `.htaccess` / Nginx deny rule + WP REST nonce protection.

---

## 6. Security & Operational Considerations

1. **Secrets Management:** Tochka JWT/OAuth tokens, `customerCode`, `merchantId`, and webhook public keys live strictly in environment variables (`wp-config.php` reads `getenv(...)`) — never committed to git.
2. **SQLite Protection:** `.ht.sqlite` is denied via web server rules (`location ~ /\.ht { deny all; }` and `location ^~ /wp-content/database/ { deny all; }`).
3. **Parameterized Queries:** All custom SQL uses `$wpdb->prepare()` exclusively; all template outputs use `esc_html()`, `esc_attr()`, `esc_url()`, `wp_kses_post()`.
4. **CI/CD Zero-Data-Loss Deploys:** GitHub Actions bundles WordPress core + drop-in + `wp-content/themes` + `wp-content/plugins` + `wp-content/mu-plugins`, excluding `wp-content/database/` and `wp-content/uploads/` during rsync so live orders and media are never overwritten, and runs an automatic pre-deploy SQLite snapshot backup on the target host.
