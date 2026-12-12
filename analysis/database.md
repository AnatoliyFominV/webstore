# Makie Clothier — Data Model Audit & Recommended WordPress + SQLite Schema

This document audits the real catalog, taxonomy, editorial, and order data model exposed by Makie Clothier's WordPress/WooCommerce REST API (`/wp-json/wp/v2/*`, `/wp-json/wc/store/v1/*`) and sitemaps, identifies real-world modeling pitfalls we observed, and proposes a clean, lightweight **WordPress + SQLite** schema for our store.

---

## 1. Observed Makie Clothier Data Model

### 1.1 Content & Commerce Entities (Verified via `/wp-json/wp/v2/types` & Sitemaps)

| Entity | WP Post Type / Table | Observed Count | Key Characteristics |
| :--- | :--- | :---: | :--- |
| **Products** | `product` (`wp_posts`) | **1,403** | Mix of `variable` apparel/goods (most items) and `simple` $0 Coordinate lookbooks |
| **Product Variations** | `product_variation` | ~3,500+ (est. 2–5/prod) | Per-variation `display_price`, `max_qty`, `is_in_stock`, `sku`, `attributes` (`attribute_size`, `attribute_color`) |
| **Categories / Collections** | `product_cat` taxonomy | **169** terms | Hierarchical tree covering Departments (`kids`, `babies`, `women`, `housewares`, `accessories`), Price-tier `gifts`, Seasonal `coordinates` (2017–2026), `designers` (81 children), `holiday-gift-guide-2026`, `japanese-crafts`, `fleece-hidden` |
| **Product Tags** | `product_tag` taxonomy | **558** terms | Unstructured mix of fabrics (`100-cotton`, `alpaca`), garment types (`coat`, `kids-jacket`), brands (`album-di-famiglia`), and redundant sizes (`0-6m`, `3m`, `4y`) |
| **Brands** | `product_brand` taxonomy | 0 (unused) | Registered by WooCommerce 9.8 core, but Makie still models designers under `product_cat` |
| **Media / Galleries** | `attachment` (`wp_posts`) | ~6,000+ | Disciplined naming convention: `*_top.jpg` (`1200×1800`, 2:3 featured cover) + `*_dl01.jpg`..`*_dl10.jpg` (`2400×1800`, 4:3 detail gallery, 4–11 images per product) |
| **Editorial News** | `news` (custom CPT, `show_in_rest: false`) | **349** | Workshop announcements, seasonal drops, Tokyo/NY trunk shows |
| **Sketchbook Archive** | `sketchbook` (custom CPT) | **2** | Legacy 2019 visual archive |
| **Static Pages** | `page` | **17** | Home, Designers, Policies, FAQs, Locations, Client Services, Stockists, Sale, Cart, Checkout, My Account, Shop, Privacy, Accessibility |
| **Orders & Payments** | WooCommerce Orders + Authorize.Net CIM + Table Rate Shipping + AST | Private | Billing/shipping addresses, line items, shipping method, custom meta (`_gift`, `_delivery_without_signature`, shipment tracking) |

### 1.2 Real-World Data Modeling Anti-Patterns Observed on Makie (Avoid These!)

1. **Per-Product Custom Attributes Instead of Global Taxonomies:**
   - `/wp-json/wc/store/v1/products/attributes` returned **`[]` (empty)**! Every product defines free-text local attributes (`Size: Newborn | 3m | 6m`, `Color: Navy`, `Color: AB-06 | AB-07 | AB-08`).
   - *Consequence:* Impossible to build fast global faceted filters ("Show all in-stock Size 4y Navy items") without slow `wp_postmeta` LIKE scans — which directly explains why Makie has **no category filters** and why staff manually duplicated sizes into `product_tag` (`3m`, `6m`, `4Y`, `12/18m`)!
2. **Duplicated-Product SKU Corruption:**
   - Real SKUs extracted from Store API include `25971-1-1-1-1-1-1-1-1-1-1-1-2-1-1-1-1-...` (90+ characters!) because admins clone products using WooCommerce's "Duplicate" button, which appends `-1` every time.
   - Makie literally installed the `woocommerce-remove-sku` plugin to hide these broken SKUs from customers.
3. **Lookbooks Hacked as `$0` Simple Products:**
   - `26fw coordinate001`..`011` are stored as `product` posts with `price = 0` and linked to constituent products (likely via ACF relationship or WooCommerce linked products), polluting product sitemaps and requiring custom CSS overrides to hide add-to-cart boxes and prices.
4. **Designers Conflated with Product Categories + Typos in Tags:**
   - 81 designers sit under `product_cat/designers/*` (and some are duplicated inside `accessories` and `women` — even with typos like `"album fi famiglia"` in both a menu label and a tag `album-fi-famiglia-kids`!).
5. **EAV `wp_postmeta` Query Bloat on SQLite:**
   - Standard WooCommerce scatters price, stock, SKU, attributes, shipping, and order metadata across millions of `wp_postmeta` rows. On SQLite, multi-join EAV queries degrade rapidly without normalized indexed tables or WooCommerce HPOS (`wc_orders` + `wc_product_meta_lookup`).

---

## 2. Recommended Clean Architecture for WordPress + SQLite

For a lightweight WordPress + SQLite webstore (using the official **SQLite Database Integration** drop-in with WAL mode enabled), we should **separate concerns cleanly**:
- **Editorial Content (`page`, `news` / journal, media attachments)** stays in standard WordPress core tables (`wp_posts`, `wp_postmeta`, `wp_terms`) so the Gutenberg editor, Yoast/SEO, and Media Library work natively.
- **Commerce Core** should either:
  - **Option A (WooCommerce HPOS + Lookup Tables on SQLite):** Enable WooCommerce **High-Performance Order Storage (HPOS)** (`wp_wc_orders`, `wp_wc_order_addresses`, `wp_wc_order_operational_data`), use `wp_wc_product_meta_lookup` and `wp_wc_product_attributes_lookup`, enforce **global `pa_size`, `pa_color`, `pa_material` attribute taxonomies** + **`product_brand`**, and model Lookbooks as a dedicated CPT (`lookbook`) with a clean join table.
  - **Option B (Ultra-Lightweight Custom SQLite Commerce Tables inside WordPress):** Skip WooCommerce's heavy ~45-table footprint altogether and back a lean custom WP plugin with **11 normalized SQLite tables** (strict types, foreign keys, minor-unit integer prices in kopecks, FTS5 search, native Tochka Bank / SBP payment records).

Below is the clean Entity-Relationship model and exact SQLite DDL (works directly for **Option B** and maps 1:1 to **Option A**'s conceptual entities).

### 2.1 Entity-Relationship Diagram

```mermaid
erDiagram
    BRANDS ||--o{ PRODUCTS : "designs"
    PRODUCTS ||--o{ PRODUCT_VARIATIONS : "has variants"
    PRODUCTS ||--o{ PRODUCT_MEDIA : "gallery (cover 2:3 + detail 4:3)"
    PRODUCTS }o--o{ COLLECTIONS : "belongs to"
    PRODUCTS }o--o{ TAGS : "tagged with"
    LOOKBOOKS ||--o{ LOOKBOOK_ITEMS : "features"
    PRODUCTS ||--o{ LOOKBOOK_ITEMS : "shoppable in"
    CARTS ||--o{ CART_ITEMS : "contains"
    PRODUCT_VARIATIONS ||--o{ CART_ITEMS : "selected"
    ORDERS ||--o{ ORDER_ITEMS : "line items"
    ORDERS ||--o{ PAYMENTS : "paid via Tochka/SBP"
    PRODUCT_VARIATIONS ||--o{ ORDER_ITEMS : "purchased"
```

### 2.2 Clean SQLite Schema (WordPress Plugin Prefix `wp_ws_`)

```sql
PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;
PRAGMA synchronous = NORMAL;

-- 1. Designers / Brands (replaces Makie's overloaded product_cat/designers)
CREATE TABLE wp_ws_brands (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    slug            TEXT NOT NULL UNIQUE,
    name            TEXT NOT NULL,
    country         TEXT,
    bio             TEXT,
    logo_media_id   INTEGER,
    sort_order      INTEGER NOT NULL DEFAULT 0,
    created_at      TEXT NOT NULL DEFAULT (datetime('now'))
);

-- 2. Hierarchical Collections / Categories (Departments, Gift Tiers, Seasonal Edits)
CREATE TABLE wp_ws_collections (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_id       INTEGER REFERENCES wp_ws_collections(id) ON DELETE SET NULL,
    slug            TEXT NOT NULL UNIQUE,
    name            TEXT NOT NULL,
    kind            TEXT NOT NULL CHECK (kind IN ('department','category','gift_tier','seasonal','sale')),
    description     TEXT,
    cover_media_id  INTEGER,
    sort_order      INTEGER NOT NULL DEFAULT 0,
    is_visible      INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX idx_ws_collections_parent ON wp_ws_collections(parent_id, sort_order);

-- 3. Products (Parent Catalog Items)
CREATE TABLE wp_ws_products (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    wp_post_id          INTEGER UNIQUE, -- Optional 1:1 link to wp_posts for WP Admin/SEO
    brand_id            INTEGER REFERENCES wp_ws_brands(id) ON DELETE SET NULL,
    slug                TEXT NOT NULL UNIQUE,
    title               TEXT NOT NULL,
    subtitle            TEXT,
    description_html    TEXT NOT NULL DEFAULT '',
    care_notes          TEXT,           -- Washing / handling instructions
    material_summary    TEXT,           -- e.g., "100% Organic Cotton Fleece"
    origin_country      TEXT,           -- e.g., "Japan", "Italy", "Russia"
    status              TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published','archived')),
    currency            TEXT NOT NULL DEFAULT 'RUB',
    min_price_minor     INTEGER NOT NULL DEFAULT 0, -- Cached min variant price in kopecks/cents
    max_price_minor     INTEGER NOT NULL DEFAULT 0,
    is_on_sale          INTEGER NOT NULL DEFAULT 0,
    total_stock         INTEGER NOT NULL DEFAULT 0, -- Cached sum for fast in-stock filtering
    created_at          TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at          TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_ws_products_status_price ON wp_ws_products(status, total_stock, min_price_minor);
CREATE INDEX idx_ws_products_brand ON wp_ws_products(brand_id);

-- 4. Product Variations (Clean SKU + Normalized Size/Color/Material Attributes)
CREATE TABLE wp_ws_product_variations (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id          INTEGER NOT NULL REFERENCES wp_ws_products(id) ON DELETE CASCADE,
    sku                 TEXT NOT NULL UNIQUE, -- Clean enforced SKU, never auto-suffixed "-1-1-1"
    size_code           TEXT,                 -- Normalized: "NB", "3m", "6m", "2y", "4y", "OS", "S", "M"
    size_sort           INTEGER NOT NULL DEFAULT 0,
    color_name          TEXT,                 -- e.g., "Navy", "Oatmeal", "Forest"
    color_hex           TEXT,                 -- Optional swatch hex for subtle UI dot
    material_variant    TEXT,                 -- Optional if material differs by variant
    regular_price_minor INTEGER NOT NULL,     -- Integer minor units (e.g. 1380000 = 13,800.00 RUB)
    sale_price_minor    INTEGER,              -- NULL if not on sale
    stock_qty           INTEGER NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
    weight_grams        INTEGER,              -- For CDEK / Russian Post / Table-rate shipping
    is_active           INTEGER NOT NULL DEFAULT 1,
    UNIQUE(product_id, size_code, color_name)
);
CREATE INDEX idx_ws_var_product ON wp_ws_product_variations(product_id, is_active, size_sort);
CREATE INDEX idx_ws_var_facets ON wp_ws_product_variations(size_code, color_name, stock_qty);

-- 5. Product Media & Diptych Roles (Enforces Makie's 2:3 Cover + 4:3 Detail Spec)
CREATE TABLE wp_ws_product_media (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id      INTEGER NOT NULL REFERENCES wp_ws_products(id) ON DELETE CASCADE,
    variation_id    INTEGER REFERENCES wp_ws_product_variations(id) ON DELETE SET NULL,
    wp_attachment_id INTEGER NOT NULL,
    role            TEXT NOT NULL CHECK (role IN ('cover_portrait','detail_landscape','hover_alt','size_chart')),
    alt_text        TEXT NOT NULL DEFAULT '',
    width           INTEGER,
    height          INTEGER,
    sort_order      INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX idx_ws_media_product ON wp_ws_product_media(product_id, role, sort_order);

-- 6. Product <-> Collection & Tag Join Tables
CREATE TABLE wp_ws_product_collections (
    product_id      INTEGER NOT NULL REFERENCES wp_ws_products(id) ON DELETE CASCADE,
    collection_id   INTEGER NOT NULL REFERENCES wp_ws_collections(id) ON DELETE CASCADE,
    sort_order      INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (product_id, collection_id)
);
CREATE INDEX idx_ws_pc_collection ON wp_ws_product_collections(collection_id, sort_order);

CREATE TABLE wp_ws_tags (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    slug            TEXT NOT NULL UNIQUE,
    name            TEXT NOT NULL,
    facet_group     TEXT NOT NULL DEFAULT 'general' CHECK (facet_group IN ('material','occasion','season','general'))
);

CREATE TABLE wp_ws_product_tags (
    product_id      INTEGER NOT NULL REFERENCES wp_ws_products(id) ON DELETE CASCADE,
    tag_id          INTEGER NOT NULL REFERENCES wp_ws_tags(id) ON DELETE CASCADE,
    PRIMARY KEY (product_id, tag_id)
);

-- 7. Editorial Lookbooks / "Coordinates" (Dedicated Entity, NOT $0 Fake Products!)
CREATE TABLE wp_ws_lookbooks (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    slug            TEXT NOT NULL UNIQUE,
    season_code     TEXT NOT NULL, -- e.g., "2026-fw", "2026-ss"
    title           TEXT NOT NULL,
    story_html      TEXT,
    cover_media_id  INTEGER NOT NULL,
    status          TEXT NOT NULL DEFAULT 'published' CHECK (status IN ('draft','published')),
    sort_order      INTEGER NOT NULL DEFAULT 0,
    created_at      TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE wp_ws_lookbook_items (
    lookbook_id     INTEGER NOT NULL REFERENCES wp_ws_lookbooks(id) ON DELETE CASCADE,
    product_id      INTEGER NOT NULL REFERENCES wp_ws_products(id) ON DELETE CASCADE,
    hotspot_x_pct   REAL, -- Optional 0..100 pin coordinate on lookbook photo
    hotspot_y_pct   REAL,
    sort_order      INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (lookbook_id, product_id)
);

-- 8. Persistent Carts (Anonymous Cookie Token or Logged-In WP User)
CREATE TABLE wp_ws_carts (
    id              TEXT PRIMARY KEY, -- UUIDv4 / HMAC session token
    wp_user_id      INTEGER,
    coupon_code     TEXT,
    currency        TEXT NOT NULL DEFAULT 'RUB',
    expires_at      TEXT NOT NULL,
    updated_at      TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE wp_ws_cart_items (
    cart_id         TEXT NOT NULL REFERENCES wp_ws_carts(id) ON DELETE CASCADE,
    variation_id    INTEGER NOT NULL REFERENCES wp_ws_product_variations(id) ON DELETE CASCADE,
    qty             INTEGER NOT NULL CHECK (qty > 0),
    added_at        TEXT NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (cart_id, variation_id)
);

-- 9. Orders, Line Items & Payments (Tochka Bank / SBP Native Ready)
CREATE TABLE wp_ws_orders (
    id                      INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number            TEXT NOT NULL UNIQUE, -- Human-friendly e.g. "WS-2026-00142"
    wp_user_id              INTEGER,
    status                  TEXT NOT NULL DEFAULT 'pending_payment'
                            CHECK (status IN ('pending_payment','paid','processing','shipped','delivered','cancelled','refunded')),
    currency                TEXT NOT NULL DEFAULT 'RUB',
    subtotal_minor          INTEGER NOT NULL,
    discount_minor          INTEGER NOT NULL DEFAULT 0,
    shipping_minor          INTEGER NOT NULL DEFAULT 0,
    total_minor             INTEGER NOT NULL,
    customer_email          TEXT NOT NULL,
    customer_phone          TEXT NOT NULL,
    customer_name           TEXT NOT NULL,
    shipping_method         TEXT NOT NULL,        -- e.g., "cdek_pvz", "cdek_courier", "pickup_studio"
    shipping_address_json   TEXT NOT NULL,        -- Structured JSON (city, street, postal_code, pvz_code)
    billing_address_json    TEXT,
    is_gift                 INTEGER NOT NULL DEFAULT 0,
    gift_note               TEXT,
    delivery_no_signature   INTEGER NOT NULL DEFAULT 0,
    tracking_number         TEXT,
    tracking_carrier        TEXT,
    created_at              TEXT NOT NULL DEFAULT (datetime('now')),
    paid_at                 TEXT
);
CREATE INDEX idx_ws_orders_status ON wp_ws_orders(status, created_at);
CREATE INDEX idx_ws_orders_user ON wp_ws_orders(wp_user_id, created_at);

CREATE TABLE wp_ws_order_items (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id            INTEGER NOT NULL REFERENCES wp_ws_orders(id) ON DELETE CASCADE,
    product_id          INTEGER REFERENCES wp_ws_products(id) ON DELETE SET NULL,
    variation_id        INTEGER REFERENCES wp_ws_product_variations(id) ON DELETE SET NULL,
    sku_snapshot        TEXT NOT NULL,
    title_snapshot      TEXT NOT NULL,
    variant_snapshot    TEXT NOT NULL, -- e.g. "Size: 4y / Color: Navy"
    unit_price_minor    INTEGER NOT NULL,
    qty                 INTEGER NOT NULL CHECK (qty > 0),
    line_total_minor    INTEGER NOT NULL
);
CREATE INDEX idx_ws_order_items_order ON wp_ws_order_items(order_id);

-- 10. Payment Transactions (Supports Tochka Bank Acquiring, SBP QR, Refunds & Webhooks)
CREATE TABLE wp_ws_payments (
    id                      INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id                INTEGER NOT NULL REFERENCES wp_ws_orders(id) ON DELETE CASCADE,
    provider                TEXT NOT NULL CHECK (provider IN ('tochka_sbp','tochka_card','manual')),
    external_operation_id   TEXT UNIQUE,          -- Tochka operationId / qrcId
    payment_url             TEXT,                 -- SBP QR payload URL or acquiring link
    amount_minor            INTEGER NOT NULL,
    currency                TEXT NOT NULL DEFAULT 'RUB',
    status                  TEXT NOT NULL DEFAULT 'created'
                            CHECK (status IN ('created','pending','authorized','paid','failed','expired','refunded')),
    idempotency_key         TEXT NOT NULL UNIQUE,
    webhook_payload_json    TEXT,                 -- Raw verified Tochka webhook audit trail
    receipt_fiscal_id       TEXT,                 -- 54-FZ fiscal receipt reference
    created_at              TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at              TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_ws_payments_order ON wp_ws_payments(order_id, status);

-- 11. Instant Full-Text Search via SQLite FTS5 (Replaces slow WP LIKE '%s%' queries)
CREATE VIRTUAL TABLE wp_ws_products_fts USING fts5(
    title,
    subtitle,
    brand_name,
    material_summary,
    tags_text,
    content='',
    tokenize='unicode61 remove_diacritics 2'
);
```

---

## 3. Mapping Guide: If Using WooCommerce + SQLite vs. Custom Tables

| Concept | WooCommerce + SQLite (Option A) | Lightweight Custom Tables (Option B) |
| :--- | :--- | :--- |
| **Products & Variations** | `wp_posts` (`product`, `product_variation`) + `wp_wc_product_meta_lookup` | `wp_ws_products` + `wp_ws_product_variations` |
| **Sizes / Colors / Materials** | Global `pa_size`, `pa_color`, `pa_material` + `wp_wc_product_attributes_lookup` | Indexed columns `size_code`, `color_name`, `material_summary` |
| **Designers / Brands** | Native `product_brand` taxonomy (WooCommerce 9.6+) | `wp_ws_brands` |
| **Lookbooks ("Coordinates")** | Custom Post Type `lookbook` + `wp_ws_lookbook_items` join table | `wp_ws_lookbooks` + `wp_ws_lookbook_items` |
| **Orders & Payments** | Enable **HPOS** (`wp_wc_orders`, `wp_wc_order_addresses`, `wp_wc_order_meta`) + custom Tochka/SBP gateway plugin | `wp_ws_orders` + `wp_ws_order_items` + `wp_ws_payments` |
| **Search** | Augment WP search with a tiny SQLite FTS5 index table synced on `save_post_product` | Native `wp_ws_products_fts` |
| **SQLite Best Practices** | Set `PRAGMA journal_mode=WAL; busy_timeout=5000; cache_size=-20000;`, avoid concurrent write-heavy analytics plugins in SQLite | Same PRAGMAs + atomic `BEGIN IMMEDIATE` stock decrement during order placement |
