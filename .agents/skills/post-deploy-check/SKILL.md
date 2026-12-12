---
name: post-deploy-check
description: "Verify the live VPS (or reseeded staging URL) after merge/deploy: health endpoint, Playwright E2E customer journey, technical SEO (JSON-LD, OpenGraph, canonical, robots/sitemap), and bilingual RU/EN visual integrity. Use when seo or ceo performs post-merge verification."
---

# Post-Deploy Live SEO & Customer Journey Check

No sprint or release is complete until the deployed store passes live technical SEO, visual, and checkout verification.

## Process

### 1. Resolve Target Environment
- **Production / Staging VPS**: Use `SITE_URL` when `deploy.yml` deployed to a remote host.
- **Local Staging Fallback** *(when VPS secrets are not yet configured)*: Pull latest `main`, reseed cleanly (`./scripts/setup-local.sh --port 8081 --reseed`), and audit `http://127.0.0.1:8081`.

### 2. Automated Health & E2E Smoke Check
1. Probe readiness:
   ```bash
   curl -fsS "<TARGET_URL>/wp-json/webstore/v1/health"
   ```
2. Run E2E customer journey & screenshot capture *(Note: run `--e2e` against sandbox/staging only, never submit synthetic sandbox webhooks against live production Tochka credentials; on live production, use read-only Playwright navigation + `scripts/screenshot.py`)*:
   ```bash
   ./scripts/run-tests.sh --e2e --url "<STAGING_URL>" --screenshots-dir tmp/post-deploy-audit
   ```

### 3. Technical SEO & Bilingual Storefront Audit (`seo` + `ceo`)
Inspect live HTML & captured screenshots (`1440x900` desktop + `390x844` mobile) across `/`, `/shop/`, `/product/<slug>/`, `/lookbook/`, `/client-service/`, `/track-order/`:
- **Indexability & Meta**: Unique `<title>`, `<meta name="description">`, `<link rel="canonical">`, OpenGraph (`og:title`, `og:image`, `og:type`), reachable `robots.txt` & XML sitemap.
- **Structured Data**: Valid JSON-LD (`WebSite`, `BreadcrumbList`, `Product` + `Offer` with `priceCurrency: "RUB"` and accurate availability).
- **Visual & Localization Integrity**: Zero `img[src=""]`, zero mobile horizontal overflow (`scrollWidth === clientWidth` at `390px`), complete `RU` and `EN` copy without mixed-language regressions.

### 4. Sign-Off or Regression Issue
- **All checks green**:
  1. Comment the audit summary & metrics on the parent Sprint Spec GitHub Issue and close it (`gh issue close <spec_N>`).
  2. Record the grade & audit notes in `docs/SPRINT_BOARD.md`.
  3. Trigger `seo` to draft the next sprint's ideas (`to-spec`).
- **Any regression found**:
  1. Keep the Sprint Spec Issue **OPEN**.
  2. File a `bug,needs:arch` GitHub Issue with reproduction steps, URL, and screenshot/HTML evidence, and route immediately to `architect`.
