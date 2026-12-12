# Makie Clothier — Design, Typography, Layout & UX Teardown

This teardown is derived directly from inspecting Makie Clothier's live DOM (`home`, `category`, `coordinates`, `product`, `cart`, `designers`, `news`, `locations`, `policies`, `faq`), full theme CSS (`reset.css`, `fonts.css`, `css/style.css`, `css/responsive.css`), frontend JS (`js/makie.js`), and Playwright-captured desktop/mobile renders in [screenshots/](./screenshots/).

---

## 1. Visual Philosophy & Spatial Rhythm

Makie Clothier rejects conventional e-commerce conversion chrome (no announcement bars, no pop-up discount wheels, no trust badge strips, no star ratings, no "Trending Now" carousels). Its entire aesthetic relies on **five structural rules**:

1. **Two-Surface Hierarchy:** Catalog/product browsing lives on pure gallery white (`#ffffff`); every editorial, brand, cart, checkout, and account view sits inside an inset warm unbleached-linen panel (`#f4f4f2`, `.bg-gray`) framed by `40px` white margins (`margin: 0 40px 40px; padding: 70px 40px`).
2. **Sharp Architectural Geometry:** `border-radius: 0` across every photograph, card, CTA button, dropdown, and Quick View modal. Soft corners (`4px`–`8px`) appear *only* inside Checkout form inputs and shipping/gift option cards to make transactional UI feel approachable.
3. **Generous Asymmetric Whitespace:** The homepage occupies **78% of viewport width** (`margin: 0 11%`); PDP descriptions and buy-boxes leave a **20% central breathing column** (`60%` left, `20%` right).
4. **Quiet Micro-Typography:** Wide-tracked (`0.075em`–`0.1em`), petite serifs (`11px`–`15px`) where hierarchy comes from uppercase vs. sentence case, letter-spacing, and whitespace rather than oversized bold headlines.
5. **Opacity-Based Micro-Feedback:** Links (`a:hover`) and buttons (`.button:hover`) subtly shift opacity (`0.7` / `0.8`) using a smooth `cubic-bezier(0.215, 0.61, 0.355, 1)` ease (`500ms`) rather than loud color swaps or drop shadows.

---

## 2. Breakpoints & Container Grid System

| Breakpoint | Rule | Behavior Changes |
| :--- | :--- | :--- |
| **Desktop (`> 900px`)** | Default `css/style.css` | `120px` fixed header (`80px` minimized), horizontal hover mega-menu, `1200px` max container, 5-column product archive (`20%`), 3-column Coordinates (`33.33%`), 3-column PDP diptych gallery, 2-column `.col-2` (`49.47%` / `50.53%`) |
| **Tablet / Nav Collapse (`<= 900px`)** | `responsive.css` + inline `@media` | Header collapses to `64px` (no scroll shrink), horizontal nav replaced by `74%`-wide left slide-out drawer (`rgba(244,244,242,0.9)`) + 3-bar hamburger `.btn-nav`; PDP `.product-images` switches from `flex` to stacked `block` |
| **Mobile (`<= 767px`)** | `responsive.css` | Archive grid shifts from **5 columns -> 2 columns (`50%`)**; Homepage `.local-nav` shifts from **5 columns -> 3 columns (`33.33%`)**; PDP vertical thumbnails switch to **6-across horizontal strip**; `.col-2 #sidebar` hides (`display: none`); footer stacks left-aligned; cart table converts to block rows |
| **Small Mobile (`<= 600px`)** | `css/style.css` | Toast notice (`.woocommerce-notices-wrapper`) docks full-width at bottom (`translateY(100%) -> 0`); checkout CTA becomes `width: 100%`; FAQ padding tightens to `5.8vw` |

---

## 3. Header, Mega-Menu, Search & Mobile Drawer

### Desktop Header (`#header`)
- **Fixed Positioning:** `position: fixed; top: 0; left: 0; width: 100%; height: 120px; background: #fff; z-index: 9000;`
- **Scroll Minimization:** At `scrollTop > 100` (`makie.js`), `#header.minimized` shifts `top: -30px; height: 110px` (effective `80px` visible height) with `transition: all 500ms cubic-bezier(0.215, 0.61, 0.355, 1)`.
- **Wordmark (`.logo`):** Left-anchored (`margin: 48px 0 0 40px`), `75px`-wide SVG/image logo inside a `2.4rem` Cinzel wrapper.
- **Primary Navigation (`#g-nav .main-menu`):** Positioned at `left: 145px; top: 45px; padding: 15px;`, Cinzel `1.1rem` (`11px`), uppercase, `30px` horizontal gap between top-level links (`KIDS`, `BABIES`, `WOMEN`, `HOUSEWARES`, `ACCESSORIES`, `GIFTS`, `COORDINATES`, `DESIGNERS`, `SALE`).
- **Signature Hover Curtain Behavior:**
  - Hovering anywhere over `.main-menu` turns the **entire navigation block's background to `#f4f4f2`** (`#header #g-nav .main-menu:hover`), instantly creating a unified dropdown canvas!
  - Hovering a parent `<li>` fades its nested `<ul>` (`text-transform: uppercase`, `margin-top: 20px`) to `opacity: 1`.
  - On `mouseenter`, `makie.js` dynamically measures the widest child `scrollWidth` and locks uniform column width across all `<li>` items.
  - The final `VIEW ALL` link is visually separated via `li:last-of-type { margin-top: 30px }`.
- **Right Utility Cluster (`.account-menu`):** Anchored `right: 40px; top: 60px;`, Cinzel `1.1rem`, `30px` spacing: `SIGN IN` | `12×12px` magnifying glass icon (`.toggle-search-btn`) | `CART (0)` (updated dynamically via WooCommerce cart fragments).
- **Full-Width Underline Search Bar (`.search-box`):** Clicking the search icon reveals a `100%`-wide white drawer directly below the header (`top: 120px`, or `110px` when minimized) containing a single full-width bottom-bordered input (`border-bottom: 1px solid #afafaf`, Crimson Text `1.6rem`, `letter-spacing: 0.1em`, placeholder `"Search products…"`) submitting `/?s=...&post_type=product`. Clicking outside closes it.

### Mobile Navigation (`<= 900px`)
- **Hamburger Trigger (`.btn-nav`):** Positioned `right: calc(4vw + 94px)` (left of Search + Cart), composed of three ultra-thin `22px × 1px` `#a6a6a6` bars that animate into a crisp `×` (`rotate(-45deg)` / `rotate(-135deg)`) when `#header.opened`.
- **Slide-Out Drawer (`.main-menu-wrap`):** Fixed left drawer `width: 74%; height: 100vh; left: -74% -> 0; background: rgba(244,244,242,0.9); transition: 500ms cubic-bezier(0.215, 0.61, 0.355, 1)`.
- **Accordion Submenus:** Tapping a top-level category with children intercepts navigation and calls `.slideToggle()` to reveal children on a deeper warm stone tint (`#e5e5e3`). Mobile account links (`.sp-account-menu`) sit at the bottom of the drawer (`margin-top: 40px`).

---

## 4. Page-by-Page Layout & Component Teardown

### 4.1 Homepage (`#home-page`)
*Reference captures: [home-desktop.png](./screenshots/home-desktop.png), [home-mobile.png](./screenshots/home-mobile.png)*

- **Extreme Minimalism:** Only **two content blocks** exist between the header and footer inside `#home-page #trunk` (`margin: 0 11%; padding-bottom: 140px`):
  1. **Crossfading Ultrawide Editorial Hero (`.swiper`):** `data-effect="fade" data-autoplay="true" data-loop="true"`, `4000ms` interval, `500ms` fade. Zero HTML overlaid text, zero arrows, zero dots — every slide is a clickable `2560×1205` (or `1600×753`, exact **`2.125:1`** aspect ratio) editorial photograph linking directly to a designer or collection. Any slide caption (e.g., *"Antonia Rossi, Venetian Beads Bracelets"*) is rasterized directly into the JPG, which looks serene on desktop but shrinks to sub-8px legibility on mobile.
  2. **5-Tile Department Strip (`.local-nav`):** `margin-top: 52px`, 5 equal `20%`-wide tiles desktop (`33.33%` 3-col wrapped 3+2 mobile) for **KIDS**, **BABIES**, **WOMEN**, **HOUSEWARES**, **ACCESSORIES** — each featuring an **isolated cutout studio vignette on pure white** (folded garments, basket, hanging lamp) above a single centered Crimson Text uppercase label (`1.4rem`, `letter-spacing: 0.075em`).

### 4.2 Collection / Category Archive (`#categories-page`)
- **Container:** `.container { max-width: 1200px; padding: 0 32px; }`
- **Grid:** Flex-wrap 5-column grid (`.products .product { width: 20%; padding: 0 8px; margin-bottom: 15px; }`), **40 products per page**, collapsing to 2 columns (`50%`) at `<= 767px`.
- **Card Aspect Ratio:** Every featured product image (`*_top.jpg`) is shot at **`1200 × 1800` (2:3 portrait)** on a clean white wall or natural surface (often garments on a wooden hanger).
- **Signature Hover Reveal (Desktop):**
  - Default resting state shows ONLY the 2:3 photo + product title (`1.1rem`, `letter-spacing: 0.075em`) below — **price and sizes are hidden at rest** to keep the grid looking like an art catalog!
  - On `:hover`, `.product-meta` slides smoothly up (`translateY(100%) -> translateY(0)`, `500ms`) across the bottom of the photo on frosted translucent white (`#ffffffb3`), revealing:
    - Available sizes inline (`Size 2y, 4y, 6y, 8y`) with sold-out sizes muted + struck through (`.out-of-stock { color: #aaa; text-decoration: line-through }`)
    - Price or price range (`$380.00 – $390.00`, with sale `<ins>` in `#ed1c24`)
  - Simultaneously, `| Quick Shop |` (`.quick-view-button-wrap`) fades in directly below the title.
- **Desktop AJAX Quick View Modal:** Clicking `| Quick Shop |` on non-smartphone viewports fetches the full PDP HTML via jQuery AJAX, extracts `.container`, mounts it inside `#modal-contents-layer` on a `#f4f4f2` card (`max-width: 1200px; padding: 30px`), hides thumbnails/related products, shows `75.84%` diptych gallery (`34.05%` cover + `65.95%` Swiper) beside a `23%` right buy-box, and initializes WooCommerce variations + Swiper 11 on the fly.
- **Pagination:** Right-aligned numeric pagination (`.woocommerce-pagination`, `1.2rem`) with a subtle `2px solid #e9e9e9` underline under the active page and `NEXT` link. No sort dropdown or sidebar facet filters exist.

### 4.3 Shop-the-Look "Coordinates" (`#categories-page.cat-coordinates` & PDP)
- **Archive Grid:** 3 columns desktop (`width: 33.33%`) of `2:3` full-outfit lookbook photos (`26fw_co002.jpg`), hiding `.product-meta` and displaying underlined inline links to every garment pictured below the caption `"Click/Tap image to shop the items pictured."`
- **Contextual Floating Quick View:** On desktop, clicking a Coordinate card opens a `520px`-wide `#f4f4f2` Quick View panel dynamically positioned **directly to the left or right of the clicked lookbook photo** (`box.offset().left + box.outerWidth() + 8`), stacking each individual outfit garment inside with its own photo, variation selects, and Add to Cart button.
- **Dedicated Coordinate Page:** Lists each constituent `.coordinate-product` vertically (`34%` photo left, `50%` details + inline buy-box right) so shoppers can add multiple pieces of the look without leaving the page.

### 4.4 Product Detail Page (`#product-page`)
- **Container:** `.container { max-width: 1200px; padding: 0 40px; }`
- **H1 Title:** `.product-name` (`font-size: 1.6rem; font-weight: 700; margin-bottom: 12px;`) sits cleanly above the gallery.
- **Exact-Height-Matched 3-Column Diptych Gallery (`.product-images`, `display: flex`):**
  1. **`.cover-image` (`30.65%`, `padding-right: 0.84%`):** Static WooCommerce featured photo (`*_top.jpg`, **2:3 portrait**, `1200×1800`).
  2. **`.main-images` (`59.46%`):** Interactive Swiper 11 carousel of detail/lifestyle shots (`*_dl01.jpg`..`dlNN`, **4:3 landscape**, `2400×1800`) with full-height `64px`-wide left/right click zones (`icon_left_arrow.svg` / `icon_right_arrow.svg`) and tiny `5px × 5px` pagination dots (`#fff` inactive, `#4d4d4d` active).
  3. **`.thumbnails` (`9.83%`, `padding-left: 0.84%`):** Vertical Swiper pager (`slidesPerView: 6`, `spaceBetween: 10`, mousewheel-enabled, top/bottom arrow buttons) whose pixel height is synced via `resizeHandler()` to match `.main-images` height!
  - *Geometry Craft Detail:* `(30.65% - 0.84%) / (2/3) = 44.7%` and `59.46% / (4/3) = 44.6%` — the left portrait and center landscape frame align **flush top-and-bottom to within 1px**!
- **Below-Gallery Split (`.detail-section`):**
  - Left column (`width: 60%`): `"Product Details"` (`1.5rem`, regular weight) + editorial story, care, fabric, and sizing notes (`line-height: 1.6em`).
  - Center breathing space (`20%` open whitespace).
  - Right `.shop-box` (`width: 20%`):
    - Stacked `<select>` dropdowns (`Size`, `Color`): custom downward arrow SVG, `1px solid #4d4d4d`, `border-radius: 0`, `font-size: 1.5rem`, `padding: 8px 32px 8px 12px`, `margin-bottom: 24px`.
    - Variation price (`Price $138.00`) + stock status.
    - Quantity: inline `"Quantity"` label + centered `50px` underline input (`border-bottom: 1px solid #d2d2d2`).
    - Full-width solid CTA (`.btn-add-to-cart` / `.button`): `#4d4d4d` background, `#fff` text, `1.6rem` Crimson Text uppercase, `padding: 8px 16px`, `border-radius: 0`.
- **Add-to-Cart Toast (`.woocommerce-notices-wrapper`):** Fixed bottom-right (`right: 24px; bottom: 24px; width: 320px; background: #fff; box-shadow: 0 4px 10px -3px #0000001a`), slides in from right, includes custom `12px` CSS `×` close button and full-width `"VIEW CART"` CTA, auto-dismisses after `7000ms`.
- **Related Products & Up-Sells:** Separated by `1px solid #d7d7d7` top rule, reusing the 5-column `.products` grid (hiding Quick View buttons; last item hidden on mobile to keep even 2-column rows).

### 4.5 Warm Stone 2-Column Editorial, Cart, Checkout & FAQ Pages
- **Standard Warm Stone Frame (`#trunk.bg-gray.col-2.has-nav`):**
  - Used for **Designers, News, Policies, Locations, Client Service, Stockists, Cart, Checkout, My Account**.
  - `#sidebar` (`49.47%`, `max-width: 470px`) holds a sticky uppercase section nav (`#afafaf` inactive -> `#4d4d4d` active, updated by `makie.js` scrollspy on `<dl><dt id="...">` with `1500ms easeOutQuint` smooth scroll).
  - `#main` (`50.53%`) holds clean editorial `<dl>/<dt>/<dd>` definitions or transactional WooCommerce views.
- **FAQ Page (`#faq-page`):** Centered `800px` column inside `#f4f4f2`, grouped under uppercase `h2` headings with `1px solid #d2d2d2` hairlines and crisp `13px × 13px` 1px CSS `+` icons whose vertical bar fades to `opacity: 0` (becoming `−`) when opened.
- **Cart & Checkout (`#cart-page`, `#checkout-page`):**
  - Checkout uses a **`70%` left form / `30%` right sticky-style order review** split inside `#f4f4f2`.
  - Inputs switch from bare underlines to clean white bordered wells (`#fff`, `1px solid #d2d2d2`, `border-radius: 4px`, `1.6rem`, `max-width: 320px`).
  - **Standout UX pattern:** Shipping methods (`.woocommerce-shipping-methods label`) and special options (`#gift_field`, `#delivery_without_signature_field`) are styled as generous **white tactile cards** (`border-radius: 8px; padding: 16px 16px 16px 46px; border: 2px solid #fff -> #4d4d4d` when checked) with custom CSS radio/checkbox indicators!

### 4.6 Footer (`#footer`)
- Cinzel serif (`1.3rem` base), generous `margin-top: 80px; padding-bottom: 80px;` on white canvas.
- **Left Stack (`left: 40px`):** Single horizontal row of 7 uppercase links (`POLICIES`, `FAQs`, `CLIENT SERVICE`, `LOCATIONS`, `NEWS`, `CREATIVE SPACE`, `STOCKISTS`, `1.1rem`, `25px` gap) stacked above the Klaviyo underline newsletter field (`width: 310px`, `border-bottom: 1px solid #d2d2d2`, Crimson Text `1.2rem`, transparent submit button).
- **Right Stack (`margin-right: 40px`, right-aligned):** `FIND US ON` (`1.1rem`) above vertical `INSTAGRAM`, `FACEBOOK`, `PINTEREST` (`1rem`), followed by single-line copyright + privacy policy (`1rem`).

---

## 5. Typography System

Makie sets `html { font-size: 62.5%; }` (`1rem = 10px`) and pairs exactly **two classical Google Font serifs** — zero sans-serifs anywhere in the theme:

| Role | Font Family | Weights Loaded | Scale (`rem` -> `px`) | Letter-Spacing | Case & Usage |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Chrome & Brand** | **Cinzel** | `400`, `700` | `2.4rem` (`24px`) logo<br>`1.3rem` (`13px`) header/footer base<br>`1.1rem` (`11px`) nav, account, footer links<br>`1.0rem` (`10px`) social & copyright | `0.075em`–`0.1em` | Uppercase Roman capitals; gives a timeless NYC/atelier gallery plaque feeling |
| **Body, UI & Editorial** | **Crimson Text** | `400`, `600`, `700` | `1.6rem` (`16px`) PDP H1, related H2, inputs, add-to-cart<br>`1.5rem` (`15px`) buttons, selects, PDP copy<br>`1.4rem` (`14px`) global body & homepage tile captions<br>`1.2rem` (`12px`) pagination, quick-view copy, newsletter<br>`1.1rem` (`11px`) archive card names<br>`1.0rem` (`10px`) card meta & sizes | `0.05em` (CTAs)<br>`0.075em` (body/grid)<br>`0.1em` (inputs) | Literary Garalde serif; readable even at small sizes, warm and unhurried |

> **Critical Localization Note for Cyrillic Stores:** Neither **Cinzel** nor **Crimson Text** includes Cyrillic glyphs! To preserve Makie's exact classical engraved-capitals + literary-serif voice in Russian without falling back to system Times New Roman, pair **Cormorant SC** (or **Forum**) for Cinzel chrome with **Cormorant Garamond** / **EB Garamond** / **Lora** for Crimson Text body copy, plus tabular-numeral **Inter** optionally for checkout/price clarity (pre-configured in [tokens.css](./tokens.css)).

---

## 6. Strengths & Technical / UX Critique

### What Works Exceptionally Well (Keep & Adapt)
- **Flush 2:3 + 4:3 PDP Diptych Gallery:** Creates an unforgettable editorial showcase that communicates silhouette + texture simultaneously.
- **Two-Surface Discipline (`#ffffff` vs `#f4f4f2`):** Immediately separates browsing from reading/transacting without heavy borders or cards.
- **Shop-the-Look Coordinates:** Inline multi-product quick-shop turns lookbook photography directly into multi-item carts.
- **Card-Styled Checkout Radios & Gift/Signature Checkboxes:** Elevates standard WooCommerce checkout into a calm, legible boutique experience.
- **Auto-Dismissing Toast with View Cart CTA:** Non-blocking feedback that respects the editorial layout.

### Friction Points & Legacy Debt (Fix in Our Store)
1. **43 Eager Full-Resolution Hero Slides (`2560×1205`):** The homepage DOM currently embeds 43 un-lazy-loaded high-res slides going back to 2021, bloating initial payload and hurting LCP.
2. **Missing Semantic `<h1>` on Homepage & Category Archives:** `home.html` and `cat_kids.html` have zero `<h1>` elements (bad for SEO and screen readers).
3. **Price & Size Availability Hidden Until Hover:** On touch devices (`<= 767px`), `.product-meta` never triggers on hover, forcing shoppers to tap into every PDP just to learn the price or whether their size is in stock!
4. **Zero Faceted Filtering or Sorting:** Categories with 245–302 items have no filter by Size, Color, Material, Price, or In-Stock status, nor Sort by Newest / Price.
5. **Accessibility Gaps:** `outline: none` on all links/buttons/inputs with no `:focus-visible`, `#afafaf` text failing WCAG AA (`1.99:1`), baked-in hero caption text becoming tiny on mobile (`390px`), and reliance on third-party accessiBe overlay (whose fixed circular badge visually overlaps the `"CREATIVE SPACE"` footer link on mobile, verified in [home-mobile.png](./screenshots/home-mobile.png)) instead of native semantic accessibility.
6. **Legacy CSS/JS Stack:** Float-based `.col` / `.col-2` layouts, jQuery + `jquery-migrate` + `jquery.easing`, dead `bxslider.css` still enqueued alongside Swiper 11, and inline `<script>` injection of `add-to-cart-variation.js` inside `makie.js`.
