# Webstore Continuous Sprint Board

> **Owner:** CEO (`ceo`)
> **Operating Rule:** The store is a living product — we NEVER stop at "done". Every sprint ends with a live visual + common-sense audit of the running site, followed immediately by planning and kicking off Sprint N+1.

---

## Sprint 4 — Bilingual RU/EN Storefront, Self-Service Order Lookup, SEO JSON-LD & OpenGraph, Newsletter DB, 3-Plate Colorway Sync & Lightbox/Receipt Polish (Active)

### Goal
Elevate Atelier Webstore from a polished English boutique MVP into a flagship Russian/English luxury storefront ready for organic search, social sharing, and post-purchase customer self-service: ship a whisper-quiet `RU / EN` language switcher (leveraging Cyrillic `Cormorant SC` & `Cormorant Garamond`), add a self-service `/track-order/` lookup page + SQLite newsletter subscribers endpoint, surface gift-wrap & quiet-confirmation preferences on `/order-confirmation/`, emit complete `Product`/`Offer`/`BreadcrumbList`/`WebSite` JSON-LD + OpenGraph meta tags, sync all 3 PDP plates per colorway, and fix the empty lightbox `src=""` + add `‹`/`›` multi-plate lightbox navigation & WCAG AA modal focus management.

### Tickets
- **S4-1 (`back-dev` — P0 Order Lookup API, Newsletter Subscribers SQLite Table & 3-Plate Per-Colorway Gallery):**
  - **Self-Service Order Lookup (`POST /wp-json/webstore/v1/orders/lookup`):** Accepts `{order_number, email}`, performs case-insensitive email match + timing-safe validation against `wp_ws_orders`, and returns full sanitized order status payload (including `order_url` with token and `tochka_payment_link` / retry capability if `awaiting_payment`), or `404` (`order_not_found`) without leaking whether the order number exists. Seed `/track-order` WordPress page in `scripts/bootstrap-wp.php`.
  - **Real SQLite Mailing List (`wp_ws_subscribers` + `POST /wp-json/webstore/v1/newsletter`):** Bump `WS_Schema::DB_VERSION` to `1.2.0`, create `wp_ws_subscribers` (`id`, `email UNIQUE`, `locale`, `created_at`), and handle idempotent email subscriptions (`201 {ok: true, already_subscribed: bool, message}`) replacing the dummy inline `onsubmit` stub.
  - **Full 3-Plate Per-Colorway SVGs (`colors[].gallery`):** Generate per-colorway macro weave (`-detail`) and tailoring/collar (`-tailoring`) SVGs alongside `-front` in `scripts/bootstrap-wp.php` and expose `gallery: [front, detail, tailoring]` on every `colors[]` entry so switching `Ecru -> Charcoal` or `Bone -> Sage` updates ALL 3 PDP plates harmoniously.
- **S4-2 (`front-dev` — P0 Receipt Gift-Note Display, `/track-order/` Page, Real Footer Newsletter & Empty Lightbox `src` Fix):**
  - **Order Confirmation Preferences Row:** Render `customer_note` (Gift Wrapping, Gift Card Message, Quiet Confirmation, and delivery instructions) cleanly on `/order-confirmation/` (both SSR and JS hydration) so shoppers see written confirmation of their gift ribbon & no-call request.
  - **Self-Service `/track-order/` (`page-track-order.php`):** Warm-stone `#F4F4F2` lookup sheet (`Order Number` e.g. `WS-2026-00040` + `Email`) displaying live order status badge, itemized summary, delivery address, notes, and 1-click **`Pay Now via Tochka Bank`** if `awaiting_payment`. Link `Track Order` in Footer, `/client-service/`, `/order-confirmation/`, and Mobile Menu Drawer (also add `Client Service` to Mobile Menu Drawer).
  - **Wire Footer Newsletter to `POST /wp-json/webstore/v1/newsletter`** with clean accessible inline confirmation/error feedback.
  - **Fix Empty `<img class="ws-lightbox__img" src="">` (`footer.php`):** Do NOT render empty `src=""` on initial page load (use `data:image/gif;base64,R0lGODlhAQABAAAAACw=` or set `src` dynamically on open) + add **`‹` / `›` Prev/Next buttons, `1 / 3` plate counter, and `ArrowLeft`/`ArrowRight` keyboard navigation** inside the Fabric Zoom Lightbox + update all 3 PDP plates when switching color swatches (`colors[].gallery`) + mute Restock email placeholder to `#9A9994`.
- **S4-3 (`front-dev` — P1 Bilingual `RU / EN` Boutique Language Switcher, SEO JSON-LD/OpenGraph & WCAG AA Focus Polish):**
  - **Whisper-Quiet `RU | EN` Toggle:** Add a subtle `RU / EN` toggle in Header & Mobile Menu Drawer (`?lang=ru|en` persisted in `ws_lang` cookie) translating storefront UI chrome, nav (`МАГАЗИН`, `ЖЕНСКОЕ`, `МУЖСКОЕ`, `АКСЕССУАРЫ`, `ЛУКБУК`, `О БРЕНДЕ`, `ПОИСК`, `КОРЗИНА`), Shop filters, PDP (`ДОБАВИТЬ В КОРЗИНУ`, `ТАБЛИЦА РАЗМЕРОВ`, `В НАЛИЧИИ`), Cart Drawer, Checkout (`ОФОРМЛЕНИЕ ЗАКАЗА`, `ОПЛАТИТЬ ЧЕРЕЗ ТОЧКА БАНК`), Order Confirmation, and Track Order into refined literary Russian using our Cyrillic `Cormorant SC` + `Cormorant Garamond` typography.
  - **SEO & Social Sharing Metadata (`inc/seo.php` hooked to `wp_head`):** Output clean `<meta name="description">`, canonical URL, OpenGraph (`og:type`, `og:title`, `og:description`, `og:url`, `og:image`, plus `product:price:amount` & `product:price:currency` = `RUB` on PDPs), and valid `application/ld+json` (`WebSite` + `Organization` on Home; `Product` with `AggregateOffer`/`Offer` in `RUB` + `InStock`/`OutOfStock` availability + `BreadcrumbList` on PDPs).
  - **WCAG 2.1 AA Focus & Modal Hygiene:** Ensure crisp `:focus-visible` `1px solid #4D4D4D` keyboard outlines across all buttons/swatches/links and return focus cleanly when closing modals/drawers.
- **S4-4 (`tester` — Sprint 4 SEO, Localization, Order Lookup, Newsletter & Lightbox E2E Suite):**
  - Expand PHP + Playwright tests to verify: `POST /orders/lookup` (valid match -> 200, wrong email -> 404), `POST /newsletter` SQLite persistence & idempotency, `colors[].gallery` 3-plate colorway swap, `/order-confirmation/` displays Gift Wrap / `customer_note`, `/track-order/` E2E lookup flow, `RU / EN` language switch rendering Cyrillic UI cleanly with zero overflow (`1440x900` & `390x844`), valid JSON-LD `Product`/`Offer` + OpenGraph tags on PDP, and zero `img[src=""]` across DOM.
- **S4-5 (`pr-reviewer`, `designer`, `ceo` — Merge, `--reseed`, Vision Re-Audit & Sprint 5 Launch):**
  - `pr-reviewer`: Commit Sprint 4 board update, merge PR #10 & Sprint 4 PRs, re-run `./scripts/setup-local.sh --no-server --port 8081 --reseed`.
  - `designer`: Side-by-side vision audit of Cyrillic `RU` typography proportion/tracking, `/track-order/` warm-stone sheet, multi-plate lightbox controls, and 3-plate colorway harmony.
  - `ceo`: Full desktop + mobile vision & customer-journey audit (in both `RU` and `EN`!) -> grade Sprint 4 & launch **Sprint 5**.

---

## Sprint 3 — Payment Failure Recovery, Reservation Expiry & Refunds, Color-Synced 3-Plate PDP, Restock Alerts & Mobile `/client-service/` Fix (Completed — CEO Grade: A)

### CEO Audit Summary (`http://127.0.0.1:8081`, commit `97e1de7`)
- **Major Wins:** 32/32 PHP tests + 11/11 Playwright E2E tests ALL GREEN; failed Tochka payment recovery card (`Retry Payment` + `Restore Bag & Edit Details` releasing `reserved_qty` & restoring `ATELIER10` promo) verified live end-to-end; `expire_stale_reservations(30)` cron + WP-Admin Tochka Refund landed; mobile `390x844` overflow fixed across all 7 routes (`scrollWidth === 390` everywhere including `/client-service/`); symmetric 3-plate PDP gallery (hanger + weave + collar tailoring) + Fabric Zoom Lightbox + live colorway hanger swap + sold-out Back-in-Stock alert (`wp_ws_restock_alerts`) + Quick View square swatches + monochrome search chrome.
- **Gaps Promoted to Sprint 4:** Gift-wrap & quiet-confirmation notes aren't displayed on `/order-confirmation/` receipt yet; zero JSON-LD structured data / OpenGraph meta tags (`jsonLdCount: 0`, `ogTitle: null`); hidden lightbox `<img src="">` on every page + secondary PDP plates don't swap color on swatch change + lightbox lacks `‹`/`›` navigation; footer mailing list is a client-only stub; shoppers need self-service `/track-order/` lookup and bilingual `RU / EN` storefront toggle.

---

## Sprint 2 — Pricing & Trust Integrity, Studio Hanger Artwork, Discovery UX & Mobile Polish (Completed — CEO Grade: A-)
- Unified Checkout <-> Tochka <-> 54-FZ <-> Confirmation kopeck math (`ATELIER10`/`WELCOME1500` + `15 000 ₽` threshold), borderless wooden-hanger studio SVGs, uncropped `2:3` PDP, Header Live Search, Shop Quick View, Cart free-shipping bar, Shop-the-Look `/lookbook/`, and 2-col `/client-service/`.

## Sprint 1 — Foundation, MVP Storefront & Tochka Sandbox Checkout (Completed — CEO Grade: B+)
- WordPress 6.7 + SQLite WAL engine, `webstore-core`, `webstore-tochka-pay` RS256 JWT webhook & sandbox simulator, and `webstore-atelier` theme MVP.

---

## Backlog Seeds for Upcoming Sprints (CEO to Prioritize & Expand)
- **Sprint 5:** Saved Wishlist (`heart` / `Save Piece` drawer persisted via cookie/localStorage + REST batch hydration), Editorial Journal / Atelier Stories (`/journal/` CMS stories linking featured garments), Makie-style desktop `#F4F4F2` hover sub-menu curtain (`Women` / `Men` / `Accessories` category & material shortcuts), and transactional order confirmation email outbox preview (`/wp-json/webstore/v1/orders/{num}/receipt-preview` / printable 54-FZ receipt view).
- **Sprint 6+:** SQLite FTS5 instant search index, customer account magic-link order history, automated hot-backup health reporting, and production deployment bundle rehearsal.
