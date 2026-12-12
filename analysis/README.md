# Makie Clothier — Comprehensive Site & Architecture Analysis

Reference site analyzed: [https://www.makieclothier.com/](https://www.makieclothier.com/)  
Analysis date: December 2026  
Purpose: Extract real-world design, typography, color, UX, data modeling, and e-commerce architecture patterns from Makie Clothier to inform our lightweight WordPress + SQLite webstore.

---

## Index of Deliverables

| File | Description |
| :--- | :--- |
| [README.md](./README.md) | Executive overview, complete sitemap & information architecture, detected WordPress/plugin stack, and index |
| [design.md](./design.md) | Deep teardown of layout grids, header/mega-menu, hero, product archive, diptych PDP, lookbooks, typography, interactions & UX critique |
| [colors.md](./colors.md) | Exact HEX/RGBA palette extracted from theme CSS, usage frequency mapping, WCAG 2.1 contrast audit, and evolved `:root` tokens |
| [database.md](./database.md) | Real WP/WooCommerce entity & taxonomy audit, observed data-modeling pitfalls, and recommended lightweight WordPress + SQLite schema |
| [ideas.md](./ideas.md) | Concrete product, UX, visual, editorial, performance, conversion, and Tochka Bank / SBP checkout UX ideas |
| [tokens.css](./tokens.css) | Production-ready CSS custom properties (surfaces, inks, borders, states, typography, spacing, layout, motion) derived from the analysis |
| [screenshots/](./screenshots/) | Playwright headless Chromium reference captures (`home-desktop.png`, `home-mobile.png`, `category-kids-desktop.png`, `pdp-desktop.png`) |

---

## 1. Brand & Positioning Overview

**MAKIE** (Makie Marketing Inc., est. 1999) is a luxury minimalist baby, children's, women's clothing, accessories, and housewares boutique with physical flagships in **SoHo, New York** (109 Thompson Street) and **Minami-Aoyama, Tokyo** (appointment-only showroom).

- **Site Title:** `Timeless Baby & Children’s Clothing | MAKIE New York`
- **Tagline (from WP API):** *Minimalist & Delicate Children & Baby Clothes | Housewares, Accessories & Women's Clothes*
- **Visual Direction:** Gallery-like Japanese-meets-SoHo editorial restraint — generous pure-white (`#ffffff`) and warm unbleached linen (`#f4f4f2`) surfaces, soft charcoal ink (`#4d4d4d`), zero rounded corners on product photography/CTAs, classical serif typography (**Cinzel** + **Crimson Text**), and photography-first merchandising with minimal promotional noise.
- **Catalog Scale (verified via Yoast XML Sitemaps & WooCommerce Store API):**
  - **1,403** published WooCommerce products (including shoppable lookbook "Coordinates")
  - **169** hierarchical product categories across departments, price-tiered gifts, seasonal lookbooks, and **81** curated independent designers
  - **558** product tags
  - **349** editorial News / Journal articles (`news` custom post type)
  - **17** WordPress pages
  - **2** legacy Sketchbook archive entries (`sketchbook` custom post type, last updated 2019)

---

## 2. Detected Technical Stack

Inspected from live HTTP response headers, HTML `<head>`/`<footer>` assets, `style.css` header, XML sitemaps, and `/wp-json/` REST API namespaces.

### Core Platform & Infrastructure
| Layer | Detected Technology / Version | Evidence |
| :--- | :--- | :--- |
| Web Server | **Nginx 1.31.9** (HTTP/2, `x-proxy-cache`) | HTTP response headers |
| CMS | **WordPress 6.8.13** (`America/New_York`, UTC-5) | `<meta name="generator">`, `/wp-json/` |
| E-Commerce | **WooCommerce 9.8.8** (Classic templates + Store API v1 + WC Blocks CSS) | `<meta name="generator">`, `/wp-json/wc/store/v1/` |
| Theme | Custom **`makieclothier` v1.0** (Japanese-developed custom classic theme) | `/wp-content/themes/makieclothier/`, Japanese HTML comments (`合計金額を表示`) |
| Page Caching | **W3 Total Cache** | HTML/XML footer comments |
| Anti-Bot / Security | **Cloudflare Turnstile** (`.cf-turnstile`), **Advanced Access Manager** (`aam/v2`), **Really Simple SSL** (`data-rsssl="1"`) | CSS, `/wp-json/` namespaces, `<body>` attributes |

### Frontend Libraries & Fonts
| Asset | Source / Version | Role |
| :--- | :--- | :--- |
| **Cinzel** (`400, 700`) | Google Fonts | Navigation chrome, wordmark, footer |
| **Crimson Text** (`400, 600, 700`) | Google Fonts | Primary body, headings, buttons, forms, editorial |
| **Swiper 11** (`swiper-bundle.min.js/css`) | jsDelivr CDN | Homepage hero fade slider, PDP gallery + vertical thumbnails, Quick View carousel |
| **jQuery 3.7.1** + `jquery-migrate 3.4.1` + `jquery.easing.js` | WP core + theme | Scrollspy, sticky header, mobile drawer, AJAX Quick View modal |
| **bxSlider** (`jquery.bxslider.css`) | Theme `/js/libs/` (legacy leftover) | Stylesheet still enqueued though Swiper 11 replaced JS usage |

### WordPress Plugins & Third-Party Integrations
| Plugin / Service | Evidence | Function |
| :--- | :--- | :--- |
| **WooCommerce Authorize.Net CIM** (`3.10.10`, SkyVerge `5.15.2`) | Enqueued CSS/JS | Credit Card & eCheck tokenization / checkout |
| **WooCommerce Table Rate Shipping** (`3.5.0`) | Enqueued JS | Weight/subtotal/zone domestic & international shipping |
| **Advanced Shipment Tracking (AST)** | `wc-ast/v3`, `wc-shipment-tracking/v3` | Order tracking info in My Account & emails |
| **WooCommerce Remove SKU** (`1.0.0`) | `wrs-style.css` | Hides malformed duplicated SKUs on PDP |
| **Yoast SEO** | `yoast/v1`, XML sitemaps | Sitemaps, OpenGraph, meta descriptions |
| **Klaviyo** (`3.7.0`) | `klaviyo/v1`, `klaviyo.js`, footer embed `klaviyo-form-LXinzs` | Email capture, browser identification, checkout newsletter opt-in |
| **Google Site Kit** (`1.159.0`) + **GA4 / GTM** (`GT-WBKDN79`, legacy `UA-38744219-1`) | `<meta>`, enqueued scripts | Analytics & WooCommerce event tracking |
| **Jetpack** + Jetpack Boost | `jetpack/v4`, `jetpack-boost/v1`, inline sharing CSS | Stats, sharing buttons, performance utilities |
| **PublishPress Future** | `publishpress-future/v1` | Scheduled post/product expiration or status transitions |
| **accessiBe** (`.acsb-trigger`) | Theme CSS overrides | Floating accessibility overlay widget (bottom-left) |
| **LiveChat** (`.livechat_button`) | Theme CSS overrides | Floating customer service chat trigger (bottom-right) |

---

## 3. Sitemap & Information Architecture

### Primary Top Navigation (`#g-nav .main-menu`)
1. **KIDS** (`/products/category/kids/` — 245 items, 20 subcategories: *outerwear, vest, sweaters/cardigans, dresses, shirts/tops/camisole, pants, skirts, bloomers/shorts, tank tops/t-shirts, innerwears, pajamas, socks/tights/leggings, onesies/overalls/jumpsuits, bonnets/caps, booties, gloves/mittens, swim, shoes/sandals, accessories, album di famiglia kid's* + `VIEW ALL`)
2. **BABIES** (`/products/category/babies/` — 261 items, 17 subcategories: *Gift Sets, hadagi, onesie/jumpsuits, buntings/blankets, bonnets/caps, booties, gloves/mittens, outerwear, vest, sweaters/cardigans, dresses, shirts/tops/camisole, pants, bloomers/shorts, socks/tights/leggings, shoes/sandals, accessories* + `VIEW ALL`)
3. **WOMEN** (`/products/category/women/` — 18 subcategories: *outerwear, sweaters/cardigans, dresses, shirts/tops, pants, shorts, skirts, leggings/socks, tank tops/t-shirts, sleepwears, innerwears/camisole, body cares, leather bracelets/necklaces, shoes/boots/sandals, scarves/shawls, hats/gloves, album di famiglia women's, others* + `VIEW ALL`)
4. **HOUSEWARES** (`/products/category/housewares/` — 271 items, 14 subcategories: *bath/body, blankets/throws, cushions/rugs/pillows, furnitures, kitchenwares/tablewares, housekeeping, organizers/bags, art objects, stationeries, towels, vintages, books, pet, others* + `VIEW ALL`)
5. **ACCESSORIES** (`/products/category/accessories/` — 302 items, 10 subcategories: *bags/wallets, belts, hat, jewelry, card cases/keychains, atem/meta, antonia rossi, henri, sophie digard, others* + `VIEW ALL`)
6. **GIFTS** (`/products/category/gifts/` — 5 price brackets: *under $50, $51-100, $101-200, $201-300, over $301* + `VIEW ALL`; plus seasonal `Holiday Gift Guide 2026` with 240 items)
7. **COORDINATES** (`/products/category/coordinates/` — 159 shoppable lookbook outfits spanning `2017 ss` through `2026 fw` — 19 seasonal archives)
8. **DESIGNERS** (`/designers/` — A–Z directory of 81 curated brands linking to `/products/category/designers/<slug>/`, 790 tagged products)
9. **SALE** (`/sale/` — sub-routes: *SELECTED, OVERSTOCK, KIDS, BABIES, WOMEN, HOUSEWARES, ACCESSORIES, VIEW ALL*)

### Utility Navigation (Top-Right `.account-menu`)
- **SIGN IN** (`/my-account/`)
- **SEARCH** (icon toggle opening full-width underline search bar `/?s=...&post_type=product`)
- **CART (0)** (`/cart/`)

### Footer Navigation (`#f-nav`)
- **Editorial & Utility Links:** `POLICIES` (`/policies/`), `FAQs` (`/faq/`), `CLIENT SERVICE` (`/services/`), `LOCATIONS` (`/locations/`), `NEWS` (`/news/` — 349 posts), `CREATIVE SPACE` (`makiecreativespace.com`), `STOCKISTS` (`/stockists/`)
- **Social (`FIND US ON`):** `INSTAGRAM`, `FACEBOOK`, `PINTEREST`
- **Newsletter:** Klaviyo inline underline signup form
- **Legal:** `© 1999-2025 makie marketing inc. — privacy policy` (`/privacy/`), plus `/accessibility/`

### WordPress Page Templates Inventory
| Page Slug | Custom PHP Template | Layout Archetype |
| :--- | :--- | :--- |
| `/` (`home`) | `page-home.php` | 78%-width hero fade slider + 5-tile visual category nav |
| `/designers/` | `page-designers.php` | `#trunk.bg-gray.col-2.has-nav` (warm stone 2-col directory) |
| `/policies/` | `page-policies.php` | `#trunk.bg-gray.col-2.has-nav` (sticky scrollspy anchor nav + `<dl>` sections) |
| `/locations/` | `page-locations.php` | `#trunk.bg-gray.col-2.has-nav` (NY & Tokyo addresses, hours, photos) |
| `/services/` | `page-services.php` | `#trunk.bg-gray.col-2.has-nav` |
| `/stockists/` | `page-stockists.php` | `#trunk.bg-gray.col-2.has-nav` |
| `/faq/` | `page-faq.php` | `#trunk.bg-gray` centered 800px hairline accordion |
| `/privacy/`, `/accessibility/` | `page-privacy.php`, `page-accessibility.php` | `#trunk.bg-gray.col-2` |
| `/news/` (CPT archive) | `archive-news.php` | `#trunk.bg-gray.col-2.has-nav` (chronological editorial feed) |
| `/sketchbook/` (CPT archive) | `archive-sketchbook.php` | `#trunk.bg-gray` 800px editorial archive |
| `/cart/`, `/checkout/`, `/my-account/` | WooCommerce templates | `#trunk.bg-gray.col-2.has-nav` |
| `/products/category/...` | WooCommerce taxonomy archive | Full-width 1200px container, 5-col grid (3-col for Coordinates) |
| `/product/<slug>/` | WooCommerce single product | Full-width 1200px container, 3-col diptych gallery + 60/20/20 detail row |
