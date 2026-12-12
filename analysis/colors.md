# Makie Clothier — Color Palette, Usage Mapping & Contrast Audit

All colors below were extracted directly from Makie Clothier's live theme stylesheets (`css/style.css` and `css/responsive.css`, plus `css/reset.css`).

> **Key Takeaway:** Makie Clothier uses an extraordinarily disciplined **monochromatic warm-stone + gallery-charcoal** palette. There is **zero brand accent color** (no gold, navy, sage, or blush UI chrome) — all visual warmth comes from natural-light product photography and the signature unbleached linen surface `#f4f4f2`. Pure crimson (`#ed1c24`) is reserved strictly for markdowns and checkout errors. The theme currently defines **no CSS custom properties (`:root` variables)**; every value is hardcoded.

---

## 1. Complete Extracted Color Inventory

Normalized HEX and RGBA values sorted by occurrence across `css/style.css` and `css/responsive.css`:

| Color | Swatch Role | Occurrences | Primary CSS Usage |
| :--- | :--- | :---: | :--- |
| **`#4d4d4d`** | Primary Ink & CTA Fill | 36 | `body` text, `.button` / `.btn-add-to-cart` background, select borders, active sidebar nav, active Swiper bullet, custom radio/checkbox borders & fills, accordion `+`/`−` icons |
| **`#ffffff`** | Primary Canvas & Inverted Text | 32 | Page background (`body`), `#header`, `.button` text, checkout white form inputs & shipping option cards, inactive Swiper bullets, toast background |
| **`#d2d2d2`** | Primary Hairline Border | 15 | Underline inputs (quantity, coupon, mailing list, account edit), checkout text/select/textarea borders, FAQ section & question dividers |
| **`#f4f4f2`** | Signature Warm Stone Surface | 13 | `.bg-gray` (`#trunk.col-2` editorial/utility frame), desktop `#g-nav .main-menu:hover` backdrop, `.quick-view` modal surface, `.select2-dropdown`, order-received summary card, autofill inset shadow |
| **`#0000` (transparent)** | Utility Transparent | 12 | `mark`, `.bx-wrapper`, sale `<ins>`, icon buttons, mailing list submit button |
| **`#afafaf`** | Muted Text & Placeholders | 8 | `:placeholder-shown` / vendor placeholders, inactive `.col-2.has-nav #sidebar` links, `#my-account-page .login-cols` labels/links, `#header .search-box .search-field` bottom border |
| **`#555555`** | Default Link & Receipt Divider | 5 | `a:link, a:visited`, `#checkout-page.order-received table th/td` borders |
| **`#000000`** | Pure Black (Modals & Close `×`) | 5 | `#modal-base-layer`, `.quick-view .icon-close` and toast `.close-button` 1px diagonal strokes |
| **`#666666`** | Active Payment Input Border | 4 | Authorize.Net `.identified` credit card input focus/detected border |
| **`#d7d7d7`** | Section & Search Divider | 3 | `#product-page .related-products` / `.up-sells` top hairline, mobile `.search-field` border |
| **`#a6a6a6`** | Subtle UI Icon Bars | 3 | Mobile `.btn-nav .bar` 1px hamburger lines, `.search-box .clear-btn` `×` |
| **`#e9e9e9`** | Pagination Active Underline | 2 | `.woocommerce-pagination .current`, `.wp-pagenavi .current` (`border-bottom: 2px`) |
| **`#aaaaaa`** | Out-of-Stock & Dropdown Border | 2 | `.product-size .out-of-stock` (with `line-through`), `.select2-dropdown` border |
| **`#ed1c24`** | Sale Price & Error Crimson | 2 | `.product .price ins` / `.product-price ins`, `.woocommerce-error` |
| **`#cacac9`** | Warm Account Input Underline | 2 | `#my-account-page .input-text` bottom border |
| **`#e5e5e3`** | Mobile Submenu Deep Stone | 1 | Mobile `#g-nav .main-menu li ul` expanded accordion surface |
| **`rgba(244,244,242,0.9)`** | Mobile Drawer Translucent Stone | 1 | `#header #g-nav .main-menu-wrap` slide-out drawer backdrop |
| **`#ffffffb3`** (`rgba(255,255,255,0.7)`) | Product Meta Frosted Bar | 1 | `.products .product .product-image .product-meta` hover overlay |
| **`#0000001a`** (`rgba(0,0,0,0.1)`) | Toast Elevation Shadow | 1 | `#product-page .woocommerce-notices-wrapper` (`0 4px 10px -3px`) |
| **`#dddddd`** | Mobile Cart Row Divider | 1 | `#cart-page .container .cart tr` bottom border (`<=767px`) |
| **`#cc0000`** | Sample Product Alert | 1 | `.product-title-sample` |
| **`#0073c2`** | Legacy Preloader Bar (Unused) | 1 | `#progress` (legacy preloader artifact, not visibly active) |

---

## 2. Semantic Categorization

### Surfaces
- **Gallery Canvas (Default):** `#ffffff` — Header, homepage, product archives, product detail pages, checkout input wells, shipping radio cards.
- **Editorial / Utility Warm Stone:** `#f4f4f2` — All non-grid pages (`#trunk.bg-gray`: Cart, Checkout, My Account, Designers, News, Policies, Locations, FAQs, Stockists), Quick View modal, and Desktop Nav hover strip.
- **Nested Surface (1 step darker):** `#e5e5e3` — Mobile accordion submenu background inside the `#f4f4f2` drawer.
- **Translucent Overlays:**
  - `rgba(244, 244, 242, 0.9)` — Mobile slide-out navigation drawer.
  - `rgba(255, 255, 255, 0.7)` (`#ffffffb3`) — Archive card hover bar showing sizes and price.
  - `#000000` (animated opacity) — Modal backdrop layer.

### Ink & Typography
- **Primary Ink:** `#4d4d4d` (charcoal, ~30% lightness — noticeably softer than pure `#000`, echoing graphite on cotton paper).
- **Link Ink:** `#555555` (near-identical to body ink; hover uses `opacity: 0.7` instead of color shift).
- **Muted / Inactive Ink:** `#afafaf` (placeholders, inactive sidebar anchors, secondary account prompts) and `#aaaaaa` (strikethrough out-of-stock sizes).
- **Inverted Ink:** `#ffffff` (on `#4d4d4d` buttons).

### Borders & Hairlines
- **Strong Interactive Border:** `#4d4d4d` (PDP `<select>` boxes, checked shipping cards, custom checkbox/radio rings).
- **Standard Hairline:** `#d2d2d2` (1px input underlines, checkout inputs, FAQ rows).
- **Warm Hairline:** `#cacac9` (account input underlines on `#f4f4f2`).
- **Structural Divider:** `#d7d7d7` (related products top border) and `#dddddd` (mobile cart row separator).
- **Subtle Active Indicator:** `#e9e9e9` (2px underline under current page number).
- **Order Receipt Rule:** `#555555` (1px top/bottom borders on thank-you invoice table).

### Accents & States
- **Markdown / Error:** `#ed1c24` (sale `<ins>` price and `.woocommerce-error`).
- **Sample/Warning Flag:** `#cc0000` (`.product-title-sample`).
- **Hover Feedback:** Almost universally achieved via **`opacity: 0.7`** (links) or **`opacity: 0.8`** (buttons) rather than introducing new colors.

---

## 3. WCAG 2.1 Contrast Audit

Computed exact relative luminance contrast ratios for Makie Clothier's actual pairings vs. recommended accessible refinements for our store:

| Foreground | Background | Ratio | WCAG 2.1 Status | Usage / Audit Note |
| :--- | :--- | :---: | :--- | :--- |
| `#4d4d4d` | `#ffffff` | **8.45:1** | **AAA** (Pass) | Primary body text on white canvas — excellent |
| `#4d4d4d` | `#f4f4f2` | **7.68:1** | **AAA** (Pass) | Primary text on warm stone — excellent |
| `#ffffff` | `#4d4d4d` | **8.45:1** | **AAA** (Pass) | Primary CTA buttons — excellent |
| `#555555` | `#ffffff` | **7.46:1** | **AAA** (Pass) | Links on white — excellent |
| `#555555` | `#f4f4f2` | **6.77:1** | **AA** (Pass) | Links on warm stone — strong |
| `#666666` | `#ffffff` | **5.74:1** | **AA** (Pass) | Secondary ink / identified card field border |
| `#ed1c24` | `#ffffff` | **4.38:1** | **AA Large Only** (Fail normal text) | Sale price `<ins>` & errors — slightly below 4.5:1 at 11–14px |
| `#ed1c24` | `#f4f4f2` | **3.98:1** | **AA Large Only** (Fail normal text) | Checkout `.woocommerce-error` on `#f4f4f2` — fails AA normal |
| `#afafaf` | `#ffffff` | **2.19:1** | **FAIL** | Placeholders, secondary account links — too faint |
| `#afafaf` | `#f4f4f2` | **1.99:1** | **FAIL** | Inactive sidebar nav links on warm stone — very hard to read |
| `#aaaaaa` | `#ffffff` | **2.32:1** | **FAIL** | Out-of-stock strikethrough sizes on card hover |
| `#a6a6a6` | `#ffffff` | **2.43:1** | **FAIL** | 1px mobile hamburger icon & search clear `×` (fails UI 3:1) |
| `#d2d2d2` | `#ffffff` | **1.51:1** | **FAIL** (for UI control boundary) | Fine for decorative hairlines, too faint for form input boundaries (3:1 required) |

### Key Accessibility Fixes Proposed for Our Store
1. **Darken Muted Text** from `#afafaf` to **`#6e6e6a`** (on `#ffffff`: **5.05:1 AA**, on `#f4f4f2`: **4.59:1 AA**) — preserves the warm muted graphite feel while passing WCAG AA on *both* white and warm-stone surfaces.
2. **Deepen Crimson Accent** from `#ed1c24` to **`#b81d24`** (on `#ffffff`: **6.48:1 AA**, on `#f4f4f2`: **5.89:1 AA**) — looks more refined/editorial than harsh RGB red and passes AA everywhere.
3. **Add Subtle Focus & Input Border Contrast**: keep `#d2d2d2` for decorative dividers, use `#8a8a85` (`3.3:1`) for active/hover input borders, and `#4d4d4d` (`8.45:1`) for `:focus-visible` outlines (Makie strips `outline: none` everywhere without a keyboard focus replacement!).
4. **Add Semantic Commerce Tokens** missing from Makie: muted botanical sage (`#3f6347`) for in-stock/paid confirmations, warm ochre (`#9a6718`) for low-stock warnings, and clean neutral framing for SBP / Tochka Bank payment badges.

---

## 4. Proposed `:root` Design Token System

Full ready-to-import stylesheet is saved in [tokens.css](./tokens.css). Core color tokens summary:

```css
:root {
  /* Surfaces (Makie Gallery DNA) */
  --color-bg-canvas: #ffffff;
  --color-bg-stone: #f4f4f2;
  --color-bg-stone-deep: #e5e5e3;
  --color-bg-overlay-stone: rgba(244, 244, 242, 0.92);
  --color-bg-overlay-frost: rgba(255, 255, 255, 0.78);
  --color-bg-backdrop: rgba(26, 26, 24, 0.45);

  /* Ink & Typography */
  --color-ink-primary: #4d4d4d;      /* 8.45:1 on white, 7.68:1 on stone */
  --color-ink-strong: #2f2f2d;       /* 13.42:1 — headings & high-emphasis */
  --color-ink-link: #555555;         /* 7.46:1 */
  --color-ink-muted: #6e6e6a;        /* 5.05:1 on white, 4.59:1 on stone (AA fix for #afafaf) */
  --color-ink-disabled: #94948e;     /* Out-of-stock strikethrough */
  --color-ink-inverse: #ffffff;

  /* Borders & Hairlines */
  --color-border-hairline: #d2d2d2;  /* Decorative dividers */
  --color-border-subtle: #e5e5e3;    /* Table rows, subtle separators */
  --color-border-control: #8c8c87;   /* Accessible form input boundary (>=3:1) */
  --color-border-strong: #4d4d4d;    /* Active selects, checked cards, focus ring */

  /* Interactive & Semantic States */
  --color-cta-bg: #4d4d4d;
  --color-cta-bg-hover: #363634;
  --color-cta-text: #ffffff;
  --color-accent-sale: #b81d24;      /* 6.48:1 AA editorial crimson (refines #ed1c24) */
  --color-state-error: #b81d24;
  --color-state-error-bg: #fbf2f2;
  --color-state-success: #365c42;    /* 7.65:1 muted botanical green */
  --color-state-success-bg: #f1f6f2;
  --color-state-warning: #8f5c14;    /* 5.45:1 warm ochre */
  --color-state-warning-bg: #faf5ec;
}
```
