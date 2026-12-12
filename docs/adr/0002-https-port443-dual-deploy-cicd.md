# ADR-0002: Port-443 HTTPS Termination (TLS-ALPN-01 + Proxy-Aware WordPress), Hardened CI/CD & Dual Deployment

- **Status:** Accepted
- **Date:** 2026-12-12
- **Sprint Spec:** #14

## Context

Atelier Webstore previously ran only over plain `http://127.0.0.1:8080` in local/CI environments with no live HTTPS target and no GitHub Actions deployment secrets configured. Moving to production-ready HTTPS across both **Local PC** and the **RU VPS (`95.170.96.151`, Ubuntu 24.04.4 LTS, 1.9 GiB RAM)** introduces three hard infrastructure constraints:

1. **Port 80 & SSH 22 Lock-In on RU VPS**: An active CCTV reverse SSH tunnel (`/etc/ssh/sshd_config.d/99-cctv-tunnel.conf`, `sshd: root`) permanently occupies `0.0.0.0:80` and depends on SSH port `22`. Standard HTTP-01 ACME (`certbot --nginx` / `:80` redirects) is impossible without breaking the tunnel. Port `443` is completely free.
2. **Containerized Local Environment Without Docker CLI**: Host PCs support Docker Compose, but agent/CI containers on this machine have `php 8.3`, `python3`, `uv`, `openssl`, and Playwright Chromium with no `docker` binary. Local HTTPS staging must run identically and pass full `post-deploy-check` in both environments.
3. **Tochka Bank & SEO HTTPS Integrity**: Tochka Bank Acquiring v1.0 webhooks require an HTTPS endpoint on port `443` (`/wp-json/webstore-tochka/v1/webhook`) returning `200 OK` on readiness probes while enforcing strict RS256 JWT validation on `POST`; search crawlers require consistent single `https://` canonical tags, OpenGraph, Schema.org JSON-LD (`RUB`), `/wp-sitemap.xml`, and `/robots.txt` with zero mixed content.

## Decision

### 1. RU VPS Reverse Proxy: Caddy 2 on Port 443 Only + PHP 8.3-FPM
- Terminate TLS exclusively on port `443` using **Caddy 2** (`auto_https disable_redirects`, `disable_http_challenge`, no `:80` site blocks) forwarding PHP to `unix//run/php/php8.3-fpm.sock`.
- **TLS Certificate Strategy**:
  - Primary (`TLS_MODE=auto` / `acme-alpn`): Obtain a browser-trusted Let's Encrypt certificate via **ACME TLS-ALPN-01** strictly on port `443` for `95-170-96-151.sslip.io` (or `95-170-96-151.nip.io` / any future custom domain pointed at the VPS).
  - Fallback (`TLS_MODE=selfsigned` or automatic fallback if ACME is rate-limited/unavailable): Serve an OpenSSL multi-SAN certificate (`IP:95.170.96.151`, `DNS:95-170-96-151.sslip.io`, `DNS:95-170-96-151.nip.io`) on port `443`, and always keep an IP-SAN SNI block for direct `https://95.170.96.151` requests.
- **Security & Firewall**:
  - Caddy explicitly returns `403` for `/wp-content/database/*`, `*.sqlite*`, `/.ht*`, and `/wp-config.php`.
  - UFW allows `22/tcp`, `80/tcp`, and `443/tcp` (never disrupting the CCTV tunnel or SSH `22`). Provisioning and CD workflows accept configurable `DEPLOY_PORT` (default `22`) so future non-standard SSH ports work without workflow rewrites.

### 2. Reverse-Proxy HTTPS Awareness, Cookies & Tochka Webhook Readiness
- **Early Proxy Normalization (`wp-config.php` & `wp-content/mu-plugins/webstore-sqlite-tune.php`)**:
  - Introduce a pure, unit-testable helper `webstore_detect_https_from_server(array $server): bool` and apply `$_SERVER['HTTPS'] = 'on'` / `$_SERVER['SERVER_PORT'] = 443` early (in `wp-config.php` before `wp-settings.php`, and verified in the MU-plugin) whenever `HTTP_X_FORWARDED_PROTO` begins with `https` (handling comma-separated proxy chains like `https, http`) or `HTTP_X_FORWARDED_SSL === 'on'`.
  - Emit `Strict-Transport-Security: max-age=31536000; includeSubDomains` whenever `is_ssl()` is true (alongside `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`).
  - Extend `GET /wp-json/webstore/v1/health` to return `https` (bool), `site_url`, and `home_url` alongside `status`, `engine`, and SQLite WAL pragmas.
- **Secure Cookies**: Both `ws_cart_token` (`webstore-core`) and `ws_lang` (`webstore-atelier/inc/i18n.php`) set `'secure' => function_exists('is_ssl') && is_ssl()` and `'samesite' => 'Lax'`. Generated `wp-config.php` enables `FORCE_SSL_ADMIN` when `WP_SITEURL` starts with `https://`.
- **Tochka Bank Webhook Readiness (`webstore-tochka-pay`)**:
  - Register `GET` and `HEAD` (`WP_REST_Server::READABLE`) on `/wp-json/webstore-tochka/v1/webhook` returning `200 OK` JSON (`{"ok":true,"status":"ready","provider":"tochka","webhook_type":"acquiringInternetPayment","https":<bool>}`).
  - Preserve strict RS256 JWT validation on `POST` (`400`/`401` on malformed, `alg:none`, `alg:HS256`, or invalid signature).

### 3. Canonical HTTPS Technical SEO (`webstore-atelier`)
- Remove WordPress core's duplicate `rel_canonical` action (`remove_action('wp_head', 'rel_canonical')`) so `ws_atelier_output_seo_head()` outputs **exactly one** `<link rel="canonical">` per page.
- Normalize canonical, `og:url`, `og:image`, and JSON-LD URLs (`WebSite`, `Product` + `Offer` in `RUB`, `BreadcrumbList`) to `https://` whenever `is_ssl()` is true, eliminating mixed-content leaks.
- Filter `robots_txt` to advertise the canonical `Sitemap: <home_url('/wp-sitemap.xml')>`.

### 4. Dual Local PC Stack & CI/CD E2E Hardening
- **Local PC Reproducible HTTPS Stack**:
  - Provide `docker-compose.local.yml` (+ `docker/Dockerfile.local`, `docker/Caddyfile.local`) binding non-conflicting host port `127.0.0.1:8443` with Caddy TLS termination and persistent volumes for `wp-content/database/` (`.ht.sqlite`) and `wp-content/uploads/`.
  - Provide `scripts/deploy-local-https.sh` + `scripts/https-proxy.py` (stdlib Python 3 `ThreadingHTTPServer` + `ssl.SSLContext` + OpenSSL SAN cert stored in gitignored `.local-wp/tls/`) as an automatic zero-Docker fallback (`--mode auto|docker|native`) that preserves `.ht.sqlite` and `uploads/` across restarts.
- **CI/CD & Test Harness**:
  - Add opt-in `--insecure` flag to `scripts/run-tests.sh` and `tests/e2e_storefront.py` for self-signed local/IP-SAN HTTPS staging (strict TLS verification remains the default).
  - Run HTTPS proxy, canonical SEO, mixed-content, Tochka `GET 200` + `POST 400/401`, and `.ht.sqlite` `403` assertions in CI (`ci.yml`) and pre-deploy (`deploy.yml`), upload E2E screenshots/logs on failure in both workflows, and keep `ci/workflows/*.yml` synced with `.github/workflows/*.yml`.
  - Keep `deploy.yml`'s `VACUUM INTO` hot SQLite backup, `prev-code` snapshot, `rsync` exclusions (`wp-config.php`, `.env`, `wp-content/database/`, `wp-content/uploads/`, `backups/`), configurable `DEPLOY_PORT`, and automatic rollback on healthcheck failure.

## Considered Options

- **Nginx + Certbot on RU VPS**: Rejected as primary proxy because Certbot HTTP-01 requires binding port `80` (blocked by the CCTV tunnel) and DNS-01 requires external registrar API credentials we do not have. Caddy's native ACME TLS-ALPN-01 solves port-443-only trusted TLS cleanly without disturbing port `80`.
- **Docker-only Local HTTPS**: Rejected because container environments without a Docker daemon (including this verification host) could not execute or live-verify Local PC HTTPS staging. The stdlib Python TLS proxy fallback guarantees parity everywhere.

## Consequences

- **Positive**: Trusted or IP-SAN HTTPS works immediately on RU VPS port `443` without ever touching port `80` or SSH `22`; Local PC HTTPS works identically with or without Docker; CI catches HTTPS/canonical/mixed-content/webhook regressions before merge.
- **Trade-offs**: Self-signed fallback URLs (Local PC `https://127.0.0.1:8443` or IP-SAN fallback if ACME is rate-limited) require explicit `--insecure` in automated test runners (`curl -k` / Playwright `ignore_https_errors=True`), while ACME TLS-ALPN-01 domains verify strictly with default CA trust.
