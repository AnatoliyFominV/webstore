# Webstore Continuous Sprint Board

> **Owner:** CEO (`ceo`)
> **Operating Rule:** The store is a living product — we NEVER stop at "done". Every sprint ends with a live visual + common-sense audit of the running site, followed immediately by planning and kicking off Sprint N+1.

---

## Sprint 3 — Payment Failure Recovery, Reservation Expiry & Refunds, Color-Synced 3-Plate PDP, Restock Alerts & Mobile `/client-service/` Fix (Active)

### Goal
Close the remaining real-world operational & visual gaps surfaced in the Sprint 2 live audit: fix the stranded empty-bag state after a cancelled/failed Tochka payment (`1-click Retry Payment` + `Restore Bag`), add stock reservation expiry WP-Cron + WP-Admin Tochka Refund, fix the broken `390x844` mobile layout on `/client-service/`, upgrade PDP to a symmetric 3-plate gallery with click-to-zoom lightbox + live color-swatch studio plate swapping + sold-out Back-in-Stock alerts, and polish Quick View swatches, search input chrome, and boutique gift-wrap checkout options.

### Tickets
- **S3-1 (`back-dev` — P0 Failed-Payment Recovery, Reservation Expiry Cron & Tochka Refund):**
  - Append `&token={access_token}` to Tochka `failRedirectUrl` and expose:
    1. `POST /wp-json/webstore/v1/orders/{order_number}/retry-payment` (`{token, payment_mode?}`) -> returns/creates active Tochka `payment_link` for `awaiting_payment` orders.
    2. `POST /wp-json/webstore/v1/orders/{order_number}/restore-cart` (`{token}`) -> cancels the unpaid order (releasing `reserved_qty` atomically) and restores all items + `promo_code` back into the shopper's active cart.
  - Implement `WS_Orders::expire_stale_reservations(int $ttl_minutes = 30)` wired to WP-Cron (`webstore_cron_maintenance`) so abandoned unpaid orders release `reserved_qty` automatically.
  - Add Tochka fallback status check (`GET /payments/{operationId}` + sandbox equivalent) and **WP-Admin Order detail 1-click "Refund via Tochka Bank"** action (nonce + `manage_options` guarded; calls `POST /payments/{operationId}/refund` / sandbox refund, records `api_refund` in `wp_ws_payment_events`, marks order `refunded`, and restores `stock_qty`).
- **S3-2 (`back-dev` — P1 Per-Colorway Studio SVGs, 3rd Tailoring Detail Plate & Back-in-Stock Alerts):**
  - Generate per-colorway wooden-hanger SVGs for multi-color products (`Brushed Cashmere Scarf` Charcoal/Oat, `Cashmere Crewneck Sweater` Oat/Charcoal, `Raw Silk Slip Dress` Bone/Sage) and expose `image` per variant/color in REST & SSR helpers so selecting a color swatch swaps the studio plate live.
  - Generate a **3rd gallery plate** per product (atelier construction / collar & hem tailoring detail) so the 2-up secondary PDP row is completely symmetric with zero blank half-row hole.
  - Seed 1–2 realistic sold-out size variants (`stock_qty = 0`, e.g. `Oat Linen Trench Coat` `L` or `XL`, `Raw Silk Slip Dress` `Sage / M`) while keeping default variants stocked, and create `wp_ws_restock_alerts` + `POST /wp-json/webstore/v1/restock-alerts` (`{variant_id, email}`, idempotent `UNIQUE(variant_id, email)`).
- **S3-3 (`front-dev` — P0 Mobile `/client-service/` Responsive Fix, Warm-Stone `/about/` & Failed-Payment Recovery UX):**
  - **P0 Mobile Fix:** Collapse `/client-service/` 2-column grid to `1fr` at `<= 900px` with compact top section jump links and `24px 20px` sheet padding so `390x844` has zero horizontal overflow (`scrollWidth === innerWidth`) and zero clipped words. Frame `/about/` inside the matching `#F4F4F2` warm-stone sheet for 1:1 two-surface harmony.
  - **Failed-Payment Recovery UI:** On `/checkout/?payment_failed=1&order=...&token=...`, render a calm recovery card showing the unpaid order summary with **`RETRY PAYMENT VIA TOCHKA BANK`** (`/retry-payment`) and **`RESTORE BAG & EDIT DETAILS`** (`/restore-cart` -> re-renders populated checkout form immediately).
  - Add Makie-inspired tactile checkout option cards: `Complimentary Linen Gift Wrapping` (reveals optional handwritten gift note input) and `Quiet Confirmation (No Phone Call — Email/SMS Only)`, surfaced cleanly in order notes & confirmation receipt.
- **S3-4 (`front-dev` — P1 Balanced 3-Plate PDP + Zoom Lightbox, Color-Swatch Image Swap, Restock UI & Micro-Polish):**
  - Render symmetric 3-plate PDP gallery (full-width `2:3` hero hanger plate + balanced 2-up macro weave & tailoring detail plates; never leave an orphan half-row void even on 2-image items) + click-to-open full-screen **Fabric Zoom Lightbox**.
  - Dynamically swap PDP & Quick View studio plate when switching color swatches; style sold-out sizes with muted strikethrough and swap `ADD TO BAG` into an inline **`NOTIFY WHEN RESTOCKED`** email capture (`POST /restock-alerts`) when a sold-out variant is chosen.
  - Micro-polish: hide Chromium's bright blue native search clear `✕` (`::-webkit-search-cancel-button`), use a `15px` `1px`-stroke magnifying glass SVG icon for mobile header Search (`<= 767px`), and replace Quick View's `<select>` with square color swatches + size tiles matching PDP.
- **S3-5 (`tester` — Sprint 3 Lifecycle, Recovery, Refund, Restock & Mobile Overflow Suite):**
  - Add PHP + Playwright tests for `retry-payment`, `restore-cart` (`reserved_qty` release + cart restoration), `expire_stale_reservations`, Tochka refund flow, `restock-alerts` idempotency, PDP color-swatch image swap, and `scrollWidth <= innerWidth` across ALL pages (including `/client-service/` & `/about/`) at `390x844`.
- **S3-6 (`pr-reviewer`, `designer`, `ceo` — Merge, `--reseed`, Vision Re-Audit & Sprint 4 Launch):**
  - `pr-reviewer`: Commit Sprint 3 board update, merge Sprint 2/3 PRs, re-run `./scripts/setup-local.sh --no-server --port 8081 --reseed`.
  - `designer`: Side-by-side vision re-audit verifying mobile `/client-service/`, symmetric 3-plate PDP + lightbox, color-swatch swaps, Quick View swatches, and clean monochrome search bar.
  - `ceo`: Full desktop + mobile vision & customer-journey audit of Sprint 3 -> grade & launch **Sprint 4**.

---

## Sprint 2 — Pricing & Trust Integrity, Studio Hanger Artwork, Discovery UX & Mobile Polish (Completed — CEO Grade: A-)

### CEO Audit Summary (`http://127.0.0.1:8081`, commit `2670cff`)
- **Major Wins:** Kopeck-exact parity verified live across Checkout (`8 510 ₽` & `14 310 ₽` with `ATELIER10`) <-> Tochka Sandbox <-> 54-FZ receipt <-> itemized Order Confirmation; borderless Makie wooden-hanger studio garment plates + macro textile-weave plates; uncropped above-the-fold `2:3` PDP + 4-card related backfill; Header Live Search, Shop Quick View modal, Cart Drawer free-shipping progress bar, interactive Shop-the-Look `/lookbook/`, desktop 2-col warm-stone `/client-service/`, and mobile home/drawer/shop fixes.
- **Gaps Promoted to Sprint 3:** Cancelled/failed Tochka payment returns to `/checkout/?payment_failed=1` with an empty bag (`WS_Cart::clear_cart` ran on order creation without retry/restore-cart actions or reservation TTL expiry); `/client-service/` 2-col grid overflows horizontally on `390x844` mobile; PDP 2nd gallery plate leaves a half-row blank hole & color swatches don't swap studio plate color yet; native blue `✕` in Chromium search input.

---

## Sprint 1 — Foundation, MVP Storefront & Tochka Sandbox Checkout (Completed — CEO Grade: B+)

### CEO Audit Summary (`http://127.0.0.1:8081`, commit `0fbcf0b`)
- **Wins:** Pure `#FFFFFF` + `#F4F4F2` warm-stone palette, Cormorant/Inter typography, SQLite WAL engine (`11/11` core tests), Tochka RS256 JWT webhook & sandbox (`13/13` webhook tests), Playwright E2E Card + SBP + Mobile (`7/7` pass), zero JS console/page errors.
- **Key Gaps Resolved in Sprint 2:** Checkout vs Tochka `500 ₽` shipping mismatch, footer `CLIENT SERVICE` link, empty checkout collision, CAD/graph-paper SVGs, PDP `3:4` hem cropping, and mobile home/drawer layout bugs.

---

## Backlog Seeds for Upcoming Sprints (CEO to Prioritize & Expand)
- **Sprint 4:** SEO & Discoverability (`Product` / `Offer` / `BreadcrumbList` JSON-LD, OpenGraph/Twitter meta, `/wp-sitemap.xml` / custom sitemap), WCAG 2.1 AA accessibility hardening (`:focus-visible` keyboard rings, modal focus trap, screen-reader `aria-live`), performance (`<1.2s` LCP, caching headers), and bilingual **RU / EN** boutique language switcher (Cyrillic interface + Russian ruble merchandising polish).
- **Sprint 5+:** Customer order lookup page (`/track-order/` by order number + email/phone), saved Wishlist drawer, Editorial Journal / Stories CPT, transactional HTML/plain-text order confirmation emails (logged & previewable locally), and production backup/deploy verification.
