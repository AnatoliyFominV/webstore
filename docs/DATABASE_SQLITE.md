# SQLite ("LightSQL") Database Architecture

## 1. Core Engine

- **Engine:** SQLite 3 (bundled in PHP 8.3 `pdo_sqlite` / `sqlite3` extensions).
- **WordPress Adapter:** Official `WordPress/sqlite-database-integration` plugin (`wp-content/db.php` drop-in).
- **Database File:** `wp-content/database/.ht.sqlite` (protected from HTTP download via `.htaccess` and Nginx rules).

### Recommended Runtime Pragmas (`wp-content/mu-plugins/webstore-sqlite-tune.php`)
Executed on connection bootstrap:
```sql
PRAGMA journal_mode = WAL;
PRAGMA synchronous = NORMAL;
PRAGMA busy_timeout = 5000;
PRAGMA foreign_keys = ON;
PRAGMA temp_store = MEMORY;
PRAGMA cache_size = -16000; -- ~16MB page cache
```
Why WAL mode? Allows concurrent storefront readers alongside checkout/admin writes with zero reader blocking and sub-millisecond read latency.

---

## 2. Schema Design (WordPress Core + Store Custom Tables)

WordPress manages editorial content, users, media attachments, navigation menus, and product posts (`ws_product` CPT) in its standard tables (`wp_posts`, `wp_postmeta`, `wp_terms`, `wp_term_taxonomy`, `wp_term_relationships`, `wp_options`).

Transactional and high-frequency store data lives in clean, indexed SQLite custom tables managed by `webstore-core` migrations (`wp_ws_*`):

### 2.1 `wp_ws_variants` (Product SKUs, Sizes, Colors, Stock)
```sql
CREATE TABLE IF NOT EXISTS wp_ws_variants (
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
);
CREATE INDEX IF NOT EXISTS idx_ws_variants_product ON wp_ws_variants(product_id, is_active);
```

### 2.2 `wp_ws_carts` & `wp_ws_cart_items`
```sql
CREATE TABLE IF NOT EXISTS wp_ws_carts (
    id TEXT PRIMARY KEY, -- 32-byte hex token
    user_id INTEGER DEFAULT NULL,
    currency TEXT NOT NULL DEFAULT 'RUB',
    promo_code TEXT DEFAULT NULL,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    expires_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS wp_ws_cart_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    cart_id TEXT NOT NULL,
    variant_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL CHECK(quantity > 0),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    UNIQUE(cart_id, variant_id),
    FOREIGN KEY (cart_id) REFERENCES wp_ws_carts(id) ON DELETE CASCADE
);
```

### 2.3 `wp_ws_orders` & `wp_ws_order_items`
```sql
CREATE TABLE IF NOT EXISTS wp_ws_orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number TEXT NOT NULL UNIQUE,       -- e.g. WS-2026-00001
    access_token TEXT NOT NULL,              -- secret view token for guest status page
    user_id INTEGER DEFAULT NULL,
    status TEXT NOT NULL DEFAULT 'pending',  -- pending|awaiting_payment|authorized|paid|processing|shipped|cancelled|refunded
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
);
CREATE INDEX IF NOT EXISTS idx_ws_orders_status ON wp_ws_orders(status, created_at);
CREATE INDEX IF NOT EXISTS idx_ws_orders_op ON wp_ws_orders(tochka_operation_id);

CREATE TABLE IF NOT EXISTS wp_ws_order_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    variant_id INTEGER NOT NULL,
    sku TEXT NOT NULL,
    title_snapshot TEXT NOT NULL,
    variant_snapshot TEXT NOT NULL, -- e.g. "Oat / M"
    unit_price_kopecks INTEGER NOT NULL,
    quantity INTEGER NOT NULL,
    line_total_kopecks INTEGER NOT NULL,
    FOREIGN KEY (order_id) REFERENCES wp_ws_orders(id) ON DELETE CASCADE
);
```

### 2.4 `wp_ws_payment_events` (Immutable Tochka Webhook & API Audit Log)
```sql
CREATE TABLE IF NOT EXISTS wp_ws_payment_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER DEFAULT NULL,
    provider TEXT NOT NULL DEFAULT 'tochka',
    provider_event_key TEXT NOT NULL UNIQUE, -- e.g. operationId + ':' + status
    operation_id TEXT NOT NULL,
    event_type TEXT NOT NULL,                -- acquiringInternetPayment | api_create | api_refund
    status TEXT NOT NULL,
    payment_type TEXT DEFAULT NULL,          -- card | sbp | tinkoff | dolyame
    amount_kopecks INTEGER DEFAULT NULL,
    payload_json TEXT NOT NULL,
    received_at TEXT NOT NULL DEFAULT (datetime('now'))
);
```

---

## 3. Migrations & Backups

- **Migrations:** Versioned via WordPress option `webstore_core_db_version`. Idempotent `CREATE TABLE IF NOT EXISTS` migrations run automatically on plugin activation and upgrade.
- **Hot Backups (Zero Downtime):** Deploy & cron jobs run:
  ```bash
  php -r '$db = new SQLite3("wp-content/database/.ht.sqlite"); $db->exec("VACUUM INTO \"backups/store-" . date("Ymd-His") . ".sqlite\"");'
  ```
  `VACUUM INTO` produces a clean, compacted, transactionally consistent snapshot even under active WAL traffic.
