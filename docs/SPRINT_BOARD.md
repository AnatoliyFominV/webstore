# Webstore Continuous Sprint Board

> **Owner:** CEO (`ceo`)
> **Operating Rule:** The store is a living product — we NEVER stop at "done". Every sprint ends with a live visual + common-sense audit of the running site, followed immediately by planning and kicking off Sprint N+1.

---

## Sprint 2 — Pricing & Trust Integrity, Studio Hanger Artwork, Discovery UX & Mobile Polish (Active)

### Goal
Eliminate every customer-trust & visual-craft gap uncovered in the Sprint 1 live vision audit: unify Checkout <-> Tochka Bank shipping/promo kopeck math (`15 000 ₽` complimentary threshold + promo codes), fix `/client-service/` navigation & empty/failed checkout states, upgrade CAD-outlined product SVGs to borderless Makie studio hanger plates + macro weave detail frames, fix PDP `2:3` above-the-fold framing, add Header Live Search + Shop Quick View + interactive Shop-the-Look Lookbook, and polish every `390x844` mobile layout detail.

### Tickets
- **S2-1 (`back-dev` — P0 Shipping/Promo Kopeck Parity & Hardening):**
  - Unify shipping rules in `webstore-core` (`courier`: `500 ₽` / `0 ₽` when net subtotal >= `15 000 ₽`; `pickup`: `0 ₽`; `post`: `390 ₽` / `0 ₽` >= `15 000 ₽`) and expose `shipping_method` preview + `free_shipping_threshold_kopecks` on `GET /wp-json/webstore/v1/cart` so Checkout UI, Tochka 54-FZ `payments_with_receipt`, and Order Confirmation ALWAYS match to the exact kopeck.
  - Add promo code endpoints (`POST /wp-json/webstore/v1/cart/promo`, `DELETE /wp-json/webstore/v1/cart/promo`) supporting `ATELIER10` (10% off) and `WELCOME1500` (`1 500 ₽` off >= `10 000 ₽`), distributing discount cleanly across 54-FZ fiscal receipt `Items` so item sum strictly equals `Data.amount`.
  - Fail closed (`return ''`) in `WTP_Client::get_webhook_public_key_pem()` when `mode === 'production'` and `TOCHKA_WEBHOOK_PUBLIC_KEY` is unset; support clean payment retry metadata when Tochka sandbox fail/cancel returns to checkout.
- **S2-2 (`back-dev` — P0 Gallery-Grade Studio Hanger SVGs, `/client-service/` Seeding & Apparel-First Sort):**
  - Replace stiff CAD-outlined / graph-paper product SVGs in `scripts/bootstrap-wp.php` with borderless, graph-free Makie-style tonal garment silhouettes suspended from a warm wooden hanger on `#F4F4F2` linen backdrop + generate a distinct **2nd macro textile-weave / stitching detail plate** per product so PDP gallery frame #2 shows real fabric craft instead of a cropped duplicate. Ensure `--reseed` / setup refreshes existing local media cleanly.
  - Auto-create `/client-service` WordPress page in `scripts/bootstrap-wp.php` and order seeded products so flagship apparel silhouettes (`Oat Linen Trench Coat`, `Raw Silk Slip Dress`, `Atelier Chore Jacket`, `Pleated Merino Trousers`) lead row 1 on `/shop/` and `New Arrivals`.
- **S2-3 (`front-dev` — P0 Checkout & Receipt Trust Fixes + `/client-service/` Warm-Stone Page):**
  - Sync Checkout Order Summary live with delivery method radios (`Courier 500 ₽ / Complimentary >= 15 000 ₽`, `Atelier Pickup Complimentary`, `Express Parcel Post 390 ₽ / Complimentary >= 15 000 ₽`) + Promo Code apply/remove UI (`ATELIER10`, `WELCOME1500`).
  - Upgrade `/order-confirmation/` receipt to display full breakdown (`Subtotal`, `Shipping + method`, `Discount`, `Total`, `Shipping Address`, payment mode, and retry CTA if `awaiting_payment`).
  - Hide the checkout form/summary grid when bag is empty (render a calm centered empty-bag sheet inside `#F4F4F2`), handle `?payment_failed=1` gracefully with a retry banner, wire footer `CLIENT SERVICE` to `/client-service/` (never `/checkout/`), build 2-column warm-stone `page-client-service.php` (sticky left nav + shipping/returns/54-FZ/care/FAQ `+`/`−` accordions) & refine `page-about.php`, and rename 6th header link `ATELIER` -> `ABOUT`.
- **S2-4 (`front-dev` — P1 PDP `2:3` Gallery, Header Live Search, Shop Quick View & Shop-the-Look):**
  - Fix PDP `3:4` vertical cropping: render uncropped `2:3` studio frames (`max-height: ~680px` desktop) above the `900px` fold with interactive thumbnail/detail switching, color-swatch visual sync, and always backfill `You May Also Like` to 4 cards.
  - Add Header `SEARCH` trigger + Makie-style full-width hairline underline live search drawer (`debounced` REST search results with thumbnails, prices, sizes).
  - Remove duplicate price on Shop card hover (`06_shop_card_hover`); reveal sizes + `Quick View` in frosted hover bar opening a `#F4F4F2` Quick View modal (variant picker + Add to Bag). Add complimentary-shipping progress bar (`15 000 ₽`) in Slide-over Cart Drawer.
  - Upgrade `/lookbook/` into interactive **Shop the Look** ensembles linking constituent seeded garments with inline prices & quick-shop triggers.
- **S2-5 (`front-dev` — P1 Mobile `390x844` Layout Polish):**
  - Eliminate the ~350px blank grey void in Mobile Homepage Lookbook teaser (`ws-editorial-split`), fix Mobile Hero right-edge coat cutoff, fix Mobile Menu Drawer double `ATELIER` wordmark ghosting, make Mobile Shop category tabs horizontally scrollable on 1 row with compact `Size / Color / Sort` controls, and soften checkout placeholders (`#9A9994`).
- **S2-6 (`tester` — Sprint 2 Financial Parity & UX E2E Suite):**
  - Expand PHP + Playwright tests to verify kopeck-exact parity across Checkout UI <-> Tochka Sandbox <-> 54-FZ receipt <-> Order Confirmation (`< 15 000 ₽` paid courier, `>= 15 000 ₽` free courier, `pickup`, `ATELIER10` promo), `/client-service/` route & footer link, empty/failed checkout states, Header Live Search, Shop Quick View, and mobile `390x844` layout.
- **S2-7 (`pr-reviewer`, `designer`, `ceo` — Review, Re-Seed, Vision Re-Audit & Sprint 3 Launch):**
  - `pr-reviewer`: Commit Sprint Board update, merge PR #4 & Sprint 2 PRs, refresh live server (`./scripts/setup-local.sh --port 8081`) with reseeded studio artwork & `/client-service/`.
  - `designer`: Side-by-side vision re-audit of all Sprint 2 visual fixes vs Makie reference.
  - `ceo`: Full desktop + mobile vision & customer-journey audit of Sprint 2 -> grade & launch **Sprint 3**.

---

## Sprint 1 — Foundation, MVP Storefront & Tochka Sandbox Checkout (Completed — CEO Grade: B+)

### CEO Audit Summary (`http://127.0.0.1:8081`, commit `0fbcf0b`)
- **Wins:** Pure `#FFFFFF` + `#F4F4F2` warm-stone palette, Cormorant/Inter typography, SQLite WAL engine (`11/11` core tests), Tochka RS256 JWT webhook & sandbox (`13/13` webhook tests), Playwright E2E Card + SBP + Mobile (`7/7` pass), zero JS console/page errors across 24 desktop & mobile views.
- **Key Gaps Promoted to Sprint 2:** Checkout `17 400 ₽` ("Complimentary" over `15 000 ₽`) vs Tochka `17 900 ₽` (`+500 ₽` courier) mismatch; footer `CLIENT SERVICE` linking to `/checkout/`; empty checkout form collision; CAD/graph-paper product SVGs & `3:4` PDP hem cropping; mobile lookbook teaser blank void, hero right-edge crop & drawer double-wordmark ghosting; missing header search & Quick View.

---

## Backlog Seeds for Upcoming Sprints (CEO to Prioritize & Expand)
- **Sprint 3:** Bilingual RU/EN storefront toggle or full Russian boutique localization polish, stock reservation expiry WP-Cron + Tochka fallback status reconciliation cron & WP-Admin 1-click Tochka Refund flow, Back-in-Stock quiet alerts, gift-wrapping / "Do not call to confirm" boutique checkout cards.
- **Sprint 4:** Performance (`<1.2s` LCP, responsive image `srcset`, caching headers), SEO structured data (`Product` / `Offer` / `BreadcrumbList` JSON-LD, OpenGraph, XML sitemap), WCAG 2.1 AA keyboard focus & screen-reader audit, SQLite FTS5 instant search index.
- **Sprint 5+:** Customer accounts & order history, saved wishlist, editorial journal/stories CMS blocks, transactional order confirmation emails, production deploy & backup automation verification.
