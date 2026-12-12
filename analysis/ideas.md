# Actionable Product, UX, Editorial, Performance & Payment Ideas

Inspired by what makes **Makie Clothier** feel unmistakably elevated — and designed to solve every UX, accessibility, performance, and localized commerce gap uncovered during the audit.

---

## 1. Visual & Editorial Differentiation (Keep the Quiet-Luxury Soul)

1. **Responsive Diptych Gallery (Makie's Signature Move, Modernized with CSS Grid):**
   - Preserve Makie's flush-aligned **2:3 portrait cover (`30.65%`) + 4:3 detail gallery (`59.46%`) + vertical thumbnail rail (`9.83%`)** on desktop using native CSS Grid (`grid-template-columns: 31fr 59fr 10fr; gap: 12px`) with zero JS height-sync hacks.
   - Add an optional **high-res fabric texture zoom** (click-to-magnify weave/stitching) — critical for selling natural fibers (linen, organic cotton, cashmere, wool) online where touch is absent.
2. **"Shop the Look" Interactive Coordinates with Subtle Pins:**
   - Replace Makie's `$0` fake product hack with a first-class **Lookbook / Coordinates** entity (`wp_ws_lookbooks`).
   - On desktop, keep Makie's genius contextual floating Quick Shop panel *next to the lookbook photo*, plus add subtle numbered linen dots on the outfit image that highlight the corresponding garment and let shoppers add **all available items or individual pieces** with one click.
3. **Calm Editorial Storytelling Blocks on Product Pages:**
   - Below the gallery, pair the 60% narrative description with a structured, ultra-clean hairline spec table: **Material & Composition**, **Origin / Atelier**, **Care Guide** (minimal 1px line icons), and **Fit Note** (e.g., *"Relaxed fit — model is 110cm wearing size 4y"*).
4. **Cyrillic-First Classical Typography:**
   - Because Makie's `Cinzel` + `Crimson Text` lack Cyrillic glyphs, adopt **Cormorant SC** (navigation, wordmark, footer) + **Cormorant Garamond** or **Lora** (editorial body & descriptions) + **Inter** (`font-variant-numeric: tabular-nums`) for prices, SKU codes, and checkout forms so digits align cleanly in cart totals and SBP payment summaries.

---

## 2. Merchandising & Discovery UX (Fix Makie's Biggest Shopping Friction)

5. **Non-Intrusive Top Filter Bar (No Bulky Sidebar):**
   - Makie avoids sidebars on archives to protect the 5-column gallery feel — keep that purity, and place a **single 1px-underlined quiet filter bar** right above the grid: `SIZE ▾` `COLOR ▾` `MATERIAL ▾` `IN STOCK ONLY` and `SORT ▾` (`Newest`, `Price: Low–High`, `Price: High–Low`).
   - Clicking a facet opens a clean `#f4f4f2` warm-stone popover with pill/checkbox chips and live item counts powered by indexed SQLite variation queries.
6. **Touch-Friendly Always-Visible Price & Size Availability:**
   - On Makie, mobile shoppers cannot hover to see prices or available sizes.
   - *Fix:* Show price cleanly beneath the title on all viewports (muted `#6e6e6a`, `12px`), keep desktop hover for size matrix + `| Quick Shop |`, and on touch devices (`@media (hover: none)`), show compact muted size availability tags (`2y · 4y · 6y` with sold-out sizes struck through) directly below the price.
7. **Instant Live Search Drawer (SQLite FTS5):**
   - Keep Makie's full-width underline search drop-down below the fixed header, but enhance it with **debounced 150ms live results** backed by SQLite FTS5 (`wp_ws_products_fts`): instant thumbnail + title + price + in-stock sizes + matching collections/designers, without a full page reload.
8. **Size Guide Drawer + Back-in-Stock Quiet Alerts:**
   - Add a hairline `"Size Guide"` trigger beside the `Size` dropdown opening a warm-stone slide-over drawer with cm/age measurements (essential for baby/kids & boutique apparel to cut return rates).
   - When a selected size is sold out, swap `"Add to Cart"` into `"Notify When Restocked"` (single email/Telegram input) instead of hiding the button completely (Makie sets `.woocommerce-variation-add-to-cart-disabled { display: none }`, leaving a confusing blank space).
9. **Slide-Over Mini-Cart Drawer (Replacing Full-Page Cart Detour):**
   - Clicking `Add to Cart` or `CART (2)` slides out a calm `#f4f4f2` right-hand cart drawer showing thumbnails, inline `− / 1 / +` quantity steppers, free-shipping progress hairline bar, gift-wrap toggle, and direct `"Proceed to Checkout"` button — eliminating an entire page reload from the funnel.

---

## 3. Checkout, Russian Localization & Tochka Bank / SBP Payment UX

Makie's warm-stone checkout (`#f4f4f2`) with **white rounded tactile cards** (`border-radius: 8px; border: 2px solid #fff -> #4d4d4d`) is already an ideal foundation for a serene, high-trust Russian boutique checkout. Here is how to make **Tochka Bank & SBP (Система быстрых платежей)** feel effortless and luxury-grade:

10. **True 1-Page Calm Warm-Stone Checkout (70% / 30% Desktop, Sticky Summary):**
    - Streamline fields to the strict minimum: **Phone** (with `+7 (___) ___-__-__` mask), **Email** (for 54-FZ fiscal receipt), **Full Name**, and **Delivery**.
    - Keep Makie's thoughtful boutique extras as tactile white checkbox cards:
      - `Gift Wrapping` (reveals optional handwritten card note input — great for baby/kids gifts!)
      - `Leave at Door / No Signature` or `Do Not Call to Confirm` (huge UX favorite in Russia!)
11. **Delivery Integration (CDEK / Boxberry / Yandex Delivery / Studio Pickup):**
    - Use Makie's white radio cards for shipping options (`Pickup Point (ПВЗ) — from 290 ₽`, `Courier — 490 ₽`, `Boutique Pickup — Free`).
    - Selecting ПВЗ opens an inline interactive map/search picker that writes structured `pvz_code` + address directly into `shipping_address_json` and dynamically calculates shipping cost from variant `weight_grams`.
12. **First-Class Tochka Bank + SBP Payment Experience (Conversion Multiplier):**
    - **Make SBP the Primary Highlighted Option (Lower Acquiring Fee ~0.4–0.7% vs. ~2% Card):**
      - Display two clean white payment cards matching Makie's border style:
        1. **СБП (Система быстрых платежей)** — instant, zero-card-entry, optional subtle badge `"Без ввода карты · Мгновенно"` (or small loyalty bonus / priority dispatch).
        2. **Банковская карта (Мир / Visa / Mastercard — Точка Банк)** — hosted/embedded Tochka Acquiring payment form.
    - **Device-Aware Seamless SBP Flow (No Ugly Generic Bank Redirect Screen):**
      - **On Desktop:** After clicking `Оплатить через СБП`, render a serene **inline warm-stone payment modal / confirmation view** on our own domain displaying:
        - High-contrast crisp **SBP QR code** (`svg`) generated via Tochka Bank SBP API (`create-qr-code` / `create-payment-operation`), framed cleanly on a white card with exact order amount (`13 800 ₽`) and expiration countdown timer (e.g., `15:00`).
        - 3-line instruction (*"Откройте приложение вашего банка → Сканируйте QR-код → Подтвердите оплату"*).
      - **On Mobile:** Detect mobile viewport and surface a primary charcoal CTA button **`Открыть приложение банка`** (`href` to the official `https://qr.nspk.ru/...` universal deep-link) plus quick-launch bank selector (T-Bank, Sber, Alfa, VTB, Tochka, etc.) — saving mobile users from ever having to screenshot a QR code!
    - **Real-Time Automatic Payment Confirmation (Zero Manual Refresh):**
      - Poll a lightweight REST endpoint (`/wp-json/ws/v1/orders/<id>/payment-status`) every 2.5 seconds (or SSE) while our backend listens for the **signed Tochka Bank JWT webhook** and updates `wp_ws_payments.status = 'paid'` atomically.
      - The moment Tochka confirms payment, the QR view smoothly crossfades (500ms Makie ease) directly into the calm **Order Confirmed receipt** with order number, delivery ETA, and 54-FZ fiscal receipt notice!
    - **Resilient Failure & Retry Handling:**
      - If the user closes the bank app or the QR expires, preserve the cart & order as `pending_payment`, offer a 1-click **"Сформировать новый QR-код"** or **"Оплатить картой"** switch using a fresh `idempotency_key` — never losing their filled address or forcing re-entry.
    - **Atomic Stock Reservation:**
      - Reserve `stock_qty` for 15 minutes inside a `BEGIN IMMEDIATE` SQLite transaction when initiating Tochka/SBP payment, releasing automatically via WP-Cron if expired — preventing overselling of one-of-a-kind artisan pieces!

---

## 4. Performance, SEO & Engineering Quick Wins

13. **Fix Makie's 43-Slide Hero Anti-Pattern:**
    - Limit homepage hero to **4–6 curated editorial slides**, serve modern **AVIF/WebP** via `<picture>` with responsive `srcset` (`800w`, `1440w`, `2000w`), set `fetchpriority="high"` on slide #1 ONLY, and `loading="lazy"` on slides #2–6. Target `< 1.2s` LCP on 4G.
14. **Zero-jQuery Modern Frontend:**
    - Replace Makie's jQuery 3.7 + `jquery-migrate` + `jquery.easing` + unused `bxslider.css` + float layouts with pure **CSS Grid / Flexbox** + `< 12 KB` gzipped vanilla TypeScript/JS (using native `<dialog>` for Quick View / Size Guide, `IntersectionObserver` for scrollspy & sticky header, CSS `scroll-snap-type` for mobile carousels or lightweight Swiper core only where needed).
15. **SEO & Accessibility Hygiene:**
    - Render a real semantic `<h1>` on every page (Homepage visually-hidden or subtle editorial tagline, Category title above filter bar, PDP product title).
    - Emit clean **JSON-LD `Product` / `Offer` / `BreadcrumbList`** schema for every item (including `availability`, `priceCurrency: "RUB"`, `brand`, and `image` array).
    - Replace accessiBe-style overlays with **native WCAG 2.1 AA compliance**: accessible muted ink (`#6e6e6a`), refined crimson (`#b81d24`), visible `:focus-visible` outlines, keyboard-navigable dropdowns/drawers, and `aria-live="polite"` cart/payment status announcements.
16. **SQLite Speed Optimizations:**
    - Enable `WAL` mode, keep `wp_ws_*` product queries free of EAV joins, serve anonymous catalog/PDP HTML from full-page Nginx FastCGI cache (bypassed cleanly only when a cart cookie is present), and keep dynamic cart count via a tiny cached JSON/localStorage fragment.
