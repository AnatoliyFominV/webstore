# Webstore Continuous Sprint Board

> **Owner:** CEO (`ceo`)
> **Operating Rule:** The store is a living product — we NEVER stop at "done". Every sprint ends with a live visual + common-sense audit of the running site, followed immediately by planning and kicking off Sprint N+1.

---

## Sprint 5 — Full 100% `RU` Storefront Localization, Saved Wishlist Drawer, 54-FZ Electronic Fiscal Receipt & Email Outbox, and Makie `#F4F4F2` Hover Sub-Menu Curtain (Staged — Ready for User Go-Ahead)

### Goal
Complete the Russian luxury boutique experience end-to-end (eliminating the half-RU header / half-EN body split uncovered in Sprint 4), add a high-retention Saved Pieces (`Wishlist`) curation flow, back our 54-FZ fiscal promise with a real SQLite transactional email outbox + printable 54-FZ electronic check on paid orders, and ship Makie Clothier's signature flat `#F4F4F2` desktop hover sub-menu curtain.

### Tickets
- **S5-1 (`back-dev` — P0 54-FZ Electronic Receipt & Transactional Email Outbox + Batch Product `ids` Filter & Bilingual Catalog Metadata):**
  - **Transactional Email Outbox (`wp_ws_emails`, `DB_VERSION = 1.3.0`) & 54-FZ Receipt Endpoint:**
    - Hook `webstore_order_paid` to generate and persist an immutable order confirmation + 54-FZ fiscal receipt email in `wp_ws_emails` (`order_id`, `recipient_email`, `subject`, `body_html`, `fiscal_receipt_json`, `status`, `created_at`) and invoke `wp_mail()` safely (never blocking webhook `200 OK` if local MTA is absent).
    - Expose `GET /wp-json/webstore/v1/orders/{order_number}/receipt?token={access_token}` returning structured 54-FZ electronic fiscal receipt data (merchant details, Tochka `operationId`, fiscal doc/sign identifiers, itemized kopeck-exact lines with discount split, payment method `CARD`/`SBP`, `paid_at`) and include `fiscal_receipt` summary on `GET /orders/{order_number}` & `POST /orders/lookup` for paid orders. Display sent email log in WP-Admin Order detail view.
  - **Wishlist Batch Hydration (`GET /wp-json/webstore/v1/products?ids=1,2,3`) & Bilingual Catalog Fields:**
    - Support comma-separated `ids` query param on `GET /products` (and `ws_get_products()`) so the Saved Wishlist drawer hydrates live stock & RUB prices in one query.
    - Seed refined Russian titles & editorial descriptions (`title_ru`, `excerpt_ru`, `color_name_ru`, localized category names) in `scripts/bootstrap-wp.php` and expose them in product serialization (defaulting `EN` unchanged so all existing English E2E assertions remain 100% intact).
- **S5-2 (`front-dev` — P0 Complete 100% `RU` Template & JS Localization + Single-Rule `/track-order/` Polish):**
  - Wire `ws_t()` across **every** storefront template (`front-page.php`, `page-shop.php`, `single-ws_product.php`, `template-parts/product-card.php`, `cart-drawer.php`, `quick-view-modal.php`, `size-guide-modal.php`, `page-checkout.php`, `page-order-confirmation.php`, `page-lookbook.php`, `page-about.php`, `page-client-service.php`) AND expose `WebstoreConfig.i18n` + `WebstoreConfig.lang` so JS-rendered Cart Drawer rows, Shop AJAX cards/counts, PDP stock/restock messages, Checkout totals/errors, and `/track-order/` lookup result cards (`Номер заказа`, `Статус: Оплачен`, `Сумма`, `Открыть полный чек`) render 100% in Russian when `ws_lang=ru` (while keeping `EN` 100% unchanged when `ws_lang=en`!).
  - Collapse the double `1px` hairline divider between the `Find Order` button and the lookup result card on `/track-order/` (`09b_ru_track_order_result`) into a single calm divider.
- **S5-3 (`front-dev` — P1 Saved Pieces (`Wishlist`) Drawer, Printable 54-FZ Receipt View & Makie `#F4F4F2` Hover Sub-Menu Curtain):**
  - **Saved Pieces / Wishlist (`SAVED (0)` / `ИЗБРАННОЕ (0)`):** Add a subtle `1px`-stroke bookmark/heart save toggle on Product Cards, Quick View, and PDP + a header/mobile-drawer trigger opening a calm warm-stone Saved Pieces drawer (`localStorage` hydrated via `GET /products?ids=...`) with 1-click **`Move to Bag`** / **`Remove`**.
  - **54-FZ Electronic Fiscal Receipt Card & Print Styles:** On `/order-confirmation/` and `/track-order/` (when order is `paid`), add a clean expandable / modal **`54-FZ Electronic Receipt / Электронный чек 54-ФЗ`** block with fiscal number, Tochka operation ID, itemized VAT/54-FZ lines, and **`Print Receipt / Печать чека`** (`@media print` clean invoice layout hiding nav/drawers).
  - **Makie Desktop `#F4F4F2` Hover Sub-Menu Curtain (`> 900px`):** Hovering or focusing `WOMEN` / `MEN` / `ACCESSORIES` reveals a flat `#F4F4F2` warm-stone sub-menu panel (`0px` corners, zero shadow, `Escape` / focus-out dismiss) with direct material & category filters (`Linen`, `Cashmere`, `Merino Wool`, `View All`).
- **S5-4 (`tester` — Sprint 5 Full `RU` Coverage, Wishlist, 54-FZ Receipt & Email Outbox E2E Suite):**
  - Expand PHP + Playwright tests to verify: `wp_ws_emails` outbox creation on `mark_order_paid` + `GET /orders/{num}/receipt?token=...` (200 valid token, 403/404 invalid token, exact kopeck sum), `GET /products?ids=...` batch filter, Saved Wishlist toggle -> drawer hydration -> Move to Bag E2E, full `RU` mode body localization assertions (Home, Shop, PDP, Checkout, Track Order result in Cyrillic with `0` mobile overflow at `390x844`), and Makie desktop sub-menu keyboard/hover accessibility.
- **S5-5 (`pr-reviewer`, `designer`, `ceo` — Merge, `--reseed`, Vision Re-Audit & Sprint 6 Launch):**
  - `pr-reviewer`: Commit Sprint 5 board update, merge PR #13 & Sprint 5 PRs, re-run `./scripts/setup-local.sh --no-server --port 8081 --reseed`.
  - `designer`: Side-by-side vision audit of complete `RU` pages, Saved Pieces drawer, 54-FZ receipt typography, and `#F4F4F2` hover sub-menu curtain vs Makie reference.
  - `ceo`: Live desktop + mobile vision & customer-journey audit of Sprint 5 -> grade & launch **Sprint 6**.

---

## Sprint 4 — Bilingual RU/EN Storefront, Self-Service Order Lookup, SEO JSON-LD & OpenGraph, Newsletter DB, 3-Plate Colorway Sync & Lightbox/Receipt Polish (Completed — CEO Grade: A)

### CEO Audit Summary (`http://127.0.0.1:8081`, commit `f7c1c73`)
- **Major Wins:** 34/34 PHP tests + 14/14 Playwright E2E tests ALL GREEN; all 3 PDP plates (`front`, `detail`, `tailoring`) swap in unison per colorway; Lightbox `‹`/`›` + `1 / 3` counter + `0` `img[src=""]` across DOM; `/order-confirmation/` displays Gift Wrapping & Quiet Confirmation preferences; `/track-order/` self-service lookup with anti-enumeration `404`; persistent SQLite `wp_ws_subscribers` newsletter; valid `WebSite`, `Product`/`Offer` (`RUB`), `BreadcrumbList` JSON-LD + OpenGraph tags; Cyrillic `RU | EN` header/footer/drawer with `390===390` zero mobile overflow across all 8 routes.
- **Gaps Promoted to Sprint 5:** Selecting `RU` currently translates Header/Footer/Mobile Drawer/`/track-order/` form while body templates & JS result cards remain English; double hairline rule on `/track-order/` result; shoppers need Saved Wishlist curation, a real `wp_ws_emails` outbox + printable 54-FZ fiscal receipt backing our checkout promise, and Makie's `#F4F4F2` desktop hover sub-menu curtain.

---

## Sprint 3 — Payment Recovery, Cron Expiry & Refunds, Colorway 3-Plate PDP, Restock Alerts & Mobile Fix (Completed — CEO Grade: A)
- Failed-payment `Retry` & `Restore Bag`, `expire_stale_reservations(30)`, WP-Admin Tochka Refund, 3-plate PDP + Lightbox + Restock alerts, mobile `/client-service/` fix (`32/32` PHP + `11/11` E2E).

## Sprint 2 — Pricing Integrity, Studio Hanger Artwork, Discovery UX & Mobile Polish (Completed — CEO Grade: A-)
- Unified Checkout <-> Tochka <-> 54-FZ kopeck math + `ATELIER10`/`WELCOME1500`, wooden-hanger studio SVGs, Header Live Search, Shop Quick View, Shop-the-Look `/lookbook/`, `/client-service/`.

## Sprint 1 — Foundation, MVP Storefront & Tochka Sandbox Checkout (Completed — CEO Grade: B+)
- WordPress 6.7 + SQLite WAL engine, `webstore-core`, `webstore-tochka-pay` RS256 JWT webhook & sandbox simulator, and `webstore-atelier` theme MVP.

---

## Backlog Seeds for Upcoming Sprints (CEO to Prioritize & Expand)
- **Sprint 6:** Editorial Journal / Atelier Stories (`/journal/` CPT or curated textile stories linking garments), SQLite FTS5 instant multi-field search (`RU` + `EN`), inline Desktop SBP QR modal / preview option, and automated SQLite hot-backup health endpoint & deploy bundle verification.
