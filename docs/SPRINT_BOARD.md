# Webstore Continuous Sprint Board

> **Owner:** CEO (`ceo`)
> **Operating Rule:** The store is a living product — we NEVER stop at "done". Every sprint ends with a live visual + common-sense audit of the running site, followed immediately by planning and kicking off Sprint N+1.

## Sprint 1 — Foundation, MVP Storefront & Tochka Sandbox Checkout (Active)

### Goal
Stand up the live local WordPress + SQLite webstore with editorial Makie-inspired visual foundation, working catalog/variants/cart, and end-to-end Tochka Bank sandbox checkout + RS256 JWT webhook verification.

### Tickets
- **S1-1 (`back-dev`):** Bootstrap `scripts/setup-local.sh`, `mu-plugins/webstore-sqlite-tune.php`, `webstore-core` addon (SQLite tables, CPT `ws_product`, sample catalog seeder, cart & checkout REST APIs).
- **S1-2 (`back-dev`):** Build `webstore-tochka-pay` addon (Tochka `payments_with_receipt` client, RS256 JWT webhook verifier, order state machine, local sandbox checkout simulator).
- **S1-3 (`front-dev`):** Build `webstore-atelier` WordPress theme using `analysis/tokens.css`, `analysis/design.md`, and `analysis/colors.md` (Editorial Homepage, Shop/Category grid, Product Detail Page with variant selector, Slide-over Cart Drawer, Checkout with Card/SBP Tochka selection, Order Confirmation).
- **S1-4 (`designer`):** Capture reference screenshots & inspect interactive behaviors on `https://www.makieclothier.com/` + compare visually against our running local storefront; deliver prioritized visual polish feedback.
- **S1-5 (`tester`):** Build & run automated PHP + SQLite + Tochka webhook tests and Playwright E2E storefront flow tests (`tests/`), verifying every PR and full checkout journey.
- **S1-6 (`pr-reviewer`):** Review and merge all feature branches/PRs (`back-dev`, `front-dev`, `tester`) into `main`, enforcing code quality, WordPress security escaping/nonces, SQLite safety, and CI green status.
- **S1-7 (`ceo`):** Once Sprint 1 lands on `main`, capture and visually inspect the live site across desktop & mobile, test user flows with common sense, grade Sprint 1, update this board, and immediately launch **Sprint 2**!

---

## Backlog Seeds for Upcoming Sprints (CEO to Prioritize & Expand)
- Sprint 2: Visual fidelity refinement vs Makie reference (typography, hover states, editorial lookbook, size guide modal, mobile drawer polish).
- Sprint 3: Search, faceted filtering (size/color/material/price), promo codes, stock reservation expiry cron, Tochka reconciliation cron & refund admin action.
- Sprint 4: Performance (LCP, WebP, caching headers), SEO structured data (Product JSON-LD, OpenGraph, sitemap), accessibility audit (WCAG AA), Russian localization polish.
- Sprint 5+: Customer accounts & order history, wishlist, editorial journal/stories, email notifications, production deployment hardening.
