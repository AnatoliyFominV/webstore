# ADR-0001: WordPress 6.x + SQLite WAL ("LightSQL") + Modular Addons + Tochka Bank Acquiring

- **Status:** Accepted
- **Date:** 2026-12-12

## Context

Atelier Webstore requires an editorial minimalist storefront (Makie Clothier aesthetic) serving Russian shoppers with native RUB card & SBP checkout, statutory 54-FZ itemized fiscal receipts, bilingual `RU`/`EN` UX, fast single-VPS deployment in a 152-FZ Russian datacenter (1–2 GB RAM NVMe), and deterministic `<2s` local/CI E2E bootstrap without external database daemons or heavy WooCommerce MySQL lock-in.

## Decision

1. **Runtime & Database**: Run WordPress `6.7.2` on PHP `8.3` backed by a single SQLite 3 database (`wp-content/database/.ht.sqlite`) via `sqlite-database-integration` in WAL mode (`webstore-sqlite-tune.php` MU-plugin). All custom SQL must use ANSI/SQLite-compatible queries through `$wpdb->prepare()`.
2. **Modular Domain Separation**:
   - `wp-content/plugins/webstore-core`: Owns catalog CPTs, custom SQLite tables (`wp_ws_*`), integer-kopeck pricing/promos, atomic stock reservations, and `/wp-json/webstore/v1/*` REST seams.
   - `wp-content/plugins/webstore-tochka-pay`: Owns Tochka Bank Acquiring v1.0 `payments_with_receipt`, RS256 JWT webhook verification (`/wp-json/webstore-tochka/v1/webhook`), and deterministic `sandbox` mode for CI/E2E.
   - `wp-content/themes/webstore-atelier`: Owns editorial vanilla CSS/JS templates (`#F4F4F2` palette, `0px` radii), bilingual `ws_t()` + `WebstoreConfig.i18n` rendering, and Schema.org JSON-LD / OpenGraph metadata.
3. **Zero-Data-Loss VPS CI/CD**: GitHub Actions runs PHP + Playwright Chromium E2E tests on every PR and before packaging releases, takes a remote hot SQLite `VACUUM INTO` backup + code snapshot prior to `rsync` (excluding `.ht.sqlite`, `wp-config.php`, and `uploads/`), probes `/wp-json/webstore/v1/health`, and auto-rolls back code if the healthcheck fails.

## Consequences

- **Positive**: Zero MySQL memory overhead on a 500–700 ₽/mo NVMe RU VPS; atomic single-file backups; sub-second test environment spin-up enabling full Playwright checkout + RS256 webhook E2E on every PR; clean `role:back` vs `role:front` directory seam for parallel swarm agents.
- **Negative / Constraints**: Third-party plugins issuing MySQL-specific DDL/DML are incompatible and avoided; write concurrency relies on SQLite WAL + fast NVMe `fsync` (`busy_timeout` tuned in MU-plugin).
