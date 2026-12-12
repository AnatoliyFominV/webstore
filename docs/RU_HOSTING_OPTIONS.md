# Russian Hosting & VPS Options for Atelier Webstore (2025–2026)

> **Target Stack:** WordPress 6.7.2 + SQLite WAL (`wp-content/database/.ht.sqlite`, zero MySQL daemon) + PHP 8.3-FPM + Nginx + Tochka Bank Acquiring v1.0 webhooks (HTTPS/443, RS256 JWT) + GitHub Actions SSH/`rsync` CD (`VACUUM INTO` pre-deploy hot backup).
>
> **Minimum Hardware Envelope:** 1 vCPU, 1–2 GB RAM, 15–30 GB **NVMe SSD** (critical for fast SQLite WAL `fsync`), 1 static public IPv4, Ubuntu 24.04 LTS / Debian 12.

---

## 1. Provider Comparison Table (2025–2026 Pricing, RUB/mo)

> **Pricing Note:** Several Russian cloud providers bill the public IPv4 address **separately** (+150–200 ₽/mo). The table below shows both base compute and **effective all-in monthly cost with 1 static IPv4** (required for Tochka Bank webhooks and Let's Encrypt). Prices reflect 2025–2026 RUB rates (including VAT where applicable).

| Provider | Recommended Plan | vCPU / RAM / NVMe | Price (RUB/mo, incl. 1 IPv4) | Datacenter & 152-FZ | Business Billing & Docs (ИП/ООО) | GitHub Actions SSH Reachability | Verdict |
|---|---|---|---|---|---|---|---|
| **Timeweb Cloud** | `Cloud-15` / `Cloud-30` (NVMe VDS) | 1 vCPU (3.3 GHz) / 1–2 GB / 15–30 GB NVMe | **~500–700 ₽/mo**<br>*(350–550 ₽ + 150 ₽ IPv4; hourly)* | SPb, Moscow, Novosibirsk (Tier III). 152-FZ localization + attested UZ-1/UZ-2 cloud available. | RU cards, IP/OOO invoices, monthly acts/УПД, full **ЭДО (Диадок / Saby)**. | Good; move SSH to non-standard port (e.g. `2222`) to avoid RKN/TSPU port-22 throttling. | **Best Overall** — cleanest UX, fast NVMe, free snapshots, easy vertical scale, great ЭДО. |
| **Beget (VPS)** | `VPS 1 GB` / `VPS 2 GB` (KVM NVMe) | 1 vCPU (3+ GHz) / 1–2 GB / 10–30 GB NVMe | **~630–810 ₽/mo**<br>*(480–660 ₽ + 150 ₽ IPv4; daily/hourly)* | SPb & Moscow (Tier III). 152-FZ RU localization OK (no FSTEC UZ-1/2 cloud). | RU cards, IP/OOO invoices, closing docs + **ЭДО (Диадок)**. | Good; same TSPU port-22 mitigation recommended. | **Best Simple VPS** — **free automatic off-site backups** included on every VPS. |
| **Beget (Shared)** | `Blog` (Managed PHP/WP Hosting) | Shared CPU / RAM / 12 GB NVMe (up to 5 sites) | **~420 ₽/mo** *(annual)*<br>*(IPv4 & SSL included)* | SPb (Tier III). 152-FZ RU localization OK. | RU cards, IP/OOO invoices, closing docs + **ЭДО**. | Good — SSH/SFTP, PHP 8.3 & `sqlite3` CLI included on all plans. | **Best Zero-Ops Budget** — no Linux admin, daily backups & SSL auto-managed; relies on `.htaccess` instead of custom Nginx rules. |
| **Selectel** | Cloud Platform (`Shared Line` / `Standard`) | 1 vCPU (shared 20% or 100%) / 1–2 GB / 15–20 GB NVMe | **~550–750 ₽/mo** *(Shared)*<br>**~1,190–1,460 ₽/mo** *(Standard)*<br>*(incl. ~190 ₽ IPv4; hourly)* | Own Tier III DCs in Moscow, SPb, Novosibirsk. **Gold-standard FSTEC 152-FZ (UZ-1/UZ-2)**, PCI DSS, 3 TB free egress. | Enterprise B2B billing, contracts, automatic **ЭДО (Диадок / СБИС)**. | Very good international peering + Terraform/API; still use custom SSH port. | **Best Enterprise & Compliance** — unbeatable SLA, triple-replicated storage, seamless scale-out. |
| **FirstVDS** | `Прогрев NVMe` / `Старт NVMe` (KVM) | 1 vCPU / 1–2 GB / 15–25 GB NVMe | **~339–750 ₽/mo**<br>*(1 IPv4 **included**)* | Moscow (Tier III). 152-FZ RU localization OK (standard VDS not FSTEC-attested). | RU cards, IP/OOO invoices, closing docs + **ЭДО** via billing cabinet. | Good; standard KVM networking. | **Best Fixed-Price Budget** — no hidden IPv4 surcharge; backups are paid (~6–8 ₽/GB/mo). |
| **REG.RU (Рег.облако)** | Cloud VPS (`Start` / Configurator) | 1 vCPU / 1–2 GB / 10–20 GB NVMe | **~300–700 ₽/mo**<br>*(1 IPv4 **included**; ~700 ₽ min cloud deposit)* | Moscow (Tier III). 152-FZ localization + attested 152-FZ cloud segment available. | Mature B2B accounting, free **ЭДО (Диадок)**. | Generally good; verify L3–L7 DDoS filter doesn't rate-limit CI runners. | **Good All-in-One** if `.ru`/`.рф` domain + DNS are already at REG.RU. |
| **VDSina** | Standard NVMe (AMD EPYC) | 1 vCPU / 1–2 GB / 10–30 GB NVMe | **~220–450 ₽/mo**<br>*(billed in USD: ~$2.10–$4.08; 1 IPv4 **included**)* | Moscow Tier III (DataPro). 152-FZ localization OK (no FSTEC attestation). | RU cards & IP/OOO invoices (ООО «Хостинг-технологии»); ЭДО less automated than Tier-1 peers. | Good; fast EPYC NVMe nodes. | **Fastest Ultra-Budget**, but USD-pegged pricing and lighter B2B/ЭДО tooling. |
| **RUVDS** | `Старт` / Custom VPS | 1 vCPU / 1 GB / 10–15 GB SSD/NVMe | **~150–350 ₽/mo**<br>*(1 IPv4 **included**; up to 30% off annual)* | Moscow, SPb, Kazan, Novosibirsk (Tier III). 152-FZ localization OK. | RU cards, IP/OOO invoices, auto-generated acts in panel; limited ЭДО ergonomics. | Fair — built-in DDoS filtering can occasionally drop automated SSH bursts. | **Cheapest Entry** — fine for staging/dev, less polished UX for production e-commerce. |
| **Yandex Cloud** | Compute Cloud (Intel Ice Lake, 20% vCPU) | 2 vCPU (20% frac.) / 1–2 GB / 15 GB network-SSD | **~450–650 ₽/mo**<br>*(incl. ~195 ₽ static IPv4; +5–10% 2026 indexation; 100 GB egress free)* | Multi-AZ RU DCs (Moscow/Vladimir/Kaluga/Ryazan). **Full 152-FZ (UZ-1/UZ-2)**, PCI DSS. | Enterprise B2B, full **ЭДО (Диадок / СБИС)**, trial grants for new accounts. | Very good once VPC Security Groups allow SSH port & 443. | **Enterprise Peer to Selectel** — overkill for a single SQLite site unless using Yandex S3/Lockbox/CDN. |

---

## 2. Top 3 Recommendations

### 1) Best Overall for This Stack: **Timeweb Cloud (`Cloud-30` — 1 vCPU / 2 GB RAM / 30 GB NVMe)**
- **Effective Cost:** **~645–700 ₽/mo** (~495–550 ₽ compute + 150 ₽ static IPv4), or **~500–630 ₽/mo** on `Cloud-15` (1 GB RAM / 15 GB NVMe).
- **Why it wins:**
  - **SQLite WAL performance:** Dedicated NVMe disks and 3.3 GHz vCPU give sub-millisecond SQLite reads/writes without paying for MySQL RAM overhead.
  - **Cheap safety net:** Instant disk snapshots are **free**, and scheduled off-server backups bill strictly by used disk (~6 ₽/GB/mo — typically **<30 ₽/mo** for this lightweight store).
  - **Zero friction for RU business:** Clean panel, hourly billing, seamless vertical scaling (click to bump RAM/CPU without migrating), and automated **Диадок / Saby ЭДО** closing documents for IP/OOO.
  - **Compliance path:** Hosted in SPb/Moscow Tier III DCs (152-FZ compliant localization) with a direct upgrade path to an FSTEC-attested 152-FZ cloud segment if ever required.

### 2) Best Budget / Simple: **Beget (`VPS 1 GB` or Managed Hosting `Blog`)**
- **Effective Cost:**
  - **Beget VPS `1 GB`** (1 vCPU / 1 GB RAM / 10 GB NVMe + floating IPv4): **~630 ₽/mo** (with **free automatic off-site backups** in a second DC — saves ~100–200 ₽/mo compared to paid backup add-ons).
  - **Beget Shared Hosting `Blog`** (12 GB NVMe, PHP 8.3, SSH, `sqlite3`, auto-SSL, daily free backups): **~420 ₽/mo** (annual) — best if you want **zero Linux/Nginx maintenance**. *(Note: FirstVDS `Прогрев NVMe` at **~339 ₽/mo** all-in with IPv4 is the lowest-cost pure VPS if you want root Nginx control and handle backups via `VACUUM INTO` + external S3/object storage.)*
- **Why it wins:** Reliable SPb/Moscow infrastructure, responsive Russian support, IP/OOO invoices + ЭДО, and zero surprise backup bills.

### 3) Best Enterprise / Scale: **Selectel Cloud Platform (`Shared Line` → `Standard`)**
- **Effective Cost:** **~550–750 ₽/mo** on `Shared Line` (great for launch), scaling smoothly to **~1,190–1,460 ₽/mo** on `Standard` (1 dedicated vCPU / 2 GB RAM / NVMe + static IPv4).
- **Why it wins:**
  - Own Tier III datacenters with **triple-replicated NVMe network storage**, 3 TB/mo free external traffic, and rock-solid peering for both Russian shoppers and `enter.tochka.com` webhooks.
  - Industry-standard **FSTEC 152-FZ (UZ-1/UZ-2)** and PCI DSS attested cloud options, native Terraform/OpenStack API, and polished B2B accounting/ЭДО.

---

## 3. Russian-Market Gotchas & Operational Checklist

1. **GitHub Actions (`ubuntu-latest`) → RU VPS SSH Reachability:**
   - GitHub-hosted runners execute from Microsoft Azure US/EU IP ranges. In 2025–2026, Roskomnadzor **TSPU (DPI)** filters periodically throttle or drop cross-border connections on default **TCP port 22** (`Connection timed out` / `Connection reset by peer`).
   - **Fix 1 (Do this on day 1):** Move `sshd` to a non-standard high port (e.g., `2222` or `49222`) and set the GitHub Actions secret `DEPLOY_PORT=2222`. Our workflow (`ci/workflows/deploy.yml`) already supports `DEPLOY_PORT`.
   - **Fix 2 (Zero-flake fallback if cross-border SSH degrades):** Install a lightweight **GitHub Self-Hosted Runner** directly on the RU VPS (outbound HTTPS polling to `github.com` avoids inbound cross-border SSH completely), or route via a cheap neutral jump host (e.g., KZ/NL) using `ProxyJump`.
2. **Hidden IPv4 Surcharges:**
   - Cloud providers (**Timeweb Cloud, Beget VPS, Selectel, Yandex Cloud**) unbundle public IPv4 (+150–200 ₽/mo). Always enable IPv4 at VM creation — Tochka Bank webhooks and Let's Encrypt HTTP-01 validation require a stable public IPv4.
3. **152-FZ Personal Data Compliance (Customer Orders: Name, Email, Phone, Address):**
   - Hosting the SQLite database in a **Russian datacenter** fulfills mandatory primary localization (152-FZ Art. 18(5)).
   - **Do not forget legal steps outside the VPS:**
     - Submit the Personal Data Operator notification to **Roskomnadzor** (`pd.rkn.gov.ru`) before launching live sales.
     - Publish a Privacy Policy (Политика обработки ПДн) and explicit consent checkbox at checkout.
     - Store `backups/*.sqlite` **only inside Russia** (never sync production customer DB dumps to US/EU S3 buckets or GitHub Artifacts).
     - Standard e-commerce contact/delivery data typically requires standard RU localization + organizational/technical safeguards (УЗ-3/УЗ-4), not an expensive FSTEC УЗ-1 enclave.
4. **IP / OOO Business Billing Trap:**
   - Paying on a provider's website with a **corporate bank card** is often classified as a personal payment (физлицо) without closing documents. Register the account as **ИП/ООО**, generate an invoice (**счёт**), pay strictly from your business settlement account (**расчётный счёт**), and link **ЭДО (Диадок / СБИС)** to receive monthly УПД/акты automatically.
5. **Tochka Bank Webhook Requirements (`enter.tochka.com`):**
   - Strict **HTTPS on port 443** only (no self-signed certs, no non-443 ports, no HTTP→HTTPS 301 redirect on the webhook URL).
   - **Let's Encrypt** (`certbot` serving `fullchain.pem`) is fully trusted by Tochka Bank.
   - When registering `https://<your-domain>/wp-json/webstore-tochka/v1/webhook` in Tochka Bank, Tochka immediately sends a test `POST` and rejects registration unless the endpoint returns **HTTP 200**.

---

## 4. Minimal 10-Minute Production Server Setup Checklist

Target OS: **Ubuntu 24.04 LTS** on a fresh 1 vCPU / 1–2 GB RAM / NVMe VPS.

### Step 1 — Create Deploy User, Harden SSH & Firewall (~2 min)
```bash
# As root: create non-root deploy user and copy SSH public key
adduser --disabled-password --gecos "" deploy
usermod -aG www-data deploy
mkdir -p /home/deploy/.ssh && chmod 700 /home/deploy/.ssh
# Paste your admin + GitHub Actions deploy PUBLIC keys into authorized_keys:
nano /home/deploy/.ssh/authorized_keys
chmod 600 /home/deploy/.ssh/authorized_keys
chown -R deploy:deploy /home/deploy/.ssh

# Move SSH off port 22 (reduces brute-force & TSPU port-22 throttling)
sed -i 's/^#\?Port .*/Port 2222/' /etc/ssh/sshd_config
sed -i 's/^#\?PermitRootLogin .*/PermitRootLogin no/' /etc/ssh/sshd_config
sed -i 's/^#\?PasswordAuthentication .*/PasswordAuthentication no/' /etc/ssh/sshd_config
systemctl restart ssh

# Firewall: allow custom SSH port + HTTP/HTTPS
ufw allow 2222/tcp
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
```

### Step 2 — Install Nginx, PHP 8.3-FPM, SQLite3 & Certbot (~2 min)
```bash
apt update && apt upgrade -y
apt install -y nginx php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-curl \
  php8.3-mbstring php8.3-xml php8.3-gd php8.3-zip php8.3-intl \
  sqlite3 rsync unzip certbot python3-certbot-nginx

# Verify PHP 8.3 + SQLite3 extension
php -v && php -m | grep -i sqlite

# Prepare webroot & backup directory
mkdir -p /var/www/webstore/wp-content/database /var/www/webstore/wp-content/uploads /var/www/webstore/backups
chown -R deploy:www-data /var/www/webstore
chmod -R 775 /var/www/webstore/wp-content/database /var/www/webstore/wp-content/uploads /var/www/webstore/backups
```

### Step 3 — Configure Nginx with SQLite `.ht.sqlite` Hardening (~2 min)
Create `/etc/nginx/sites-available/webstore`:
```nginx
server {
    listen 80;
    listen [::]:80;
    server_name store.example.ru www.store.example.ru;

    root /var/www/webstore;
    index index.php index.html;
    client_max_body_size 32M;

    # CRITICAL: Block all HTTP access to SQLite database files, WAL/SHM, backups, and env files
    location ~* ^/(wp-content/database|backups)/ {
        deny all;
        return 404;
    }
    location ~* \.(sqlite|sqlite3|db|db-wal|db-shm|sql|bak|env|log)$ {
        deny all;
        return 404;
    }
    location ~ /\. {
        deny all;
        return 404;
    }
    location = /wp-config.php {
        deny all;
        return 404;
    }
    location = /xmlrpc.php {
        deny all;
        return 403;
    }

    # WordPress front controller (supports /wp-json/webstore-tochka/v1/webhook)
    location / {
        try_files $uri $uri/ /index.php?$args;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~* \.(css|js|jpg|jpeg|png|gif|ico|svg|webp|woff2)$ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }
}
```
Enable site and issue Let's Encrypt TLS certificate (port 443 for Tochka Bank):
```bash
ln -s /etc/nginx/sites-available/webstore /etc/nginx/sites-enabled/
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

# Point DNS A-record of store.example.ru to VPS IPv4 first, then run:
certbot --nginx -d store.example.ru -d www.store.example.ru --redirect --non-interactive --agree-tos -m ops@example.ru
systemctl status certbot.timer --no-pager
```

### Step 4 — Create Persistent `wp-config.php` with Tochka Bank Production Vars (~2 min)
`ci/workflows/deploy.yml` explicitly excludes `wp-config.php` during `rsync`, so production secrets stay safely on the server (read via `WTP_Client::get_config()`).

Create `/var/www/webstore/wp-config.php` (`chmod 640`, `chown deploy:www-data`):
```php
<?php
define('WP_HOME', 'https://store.example.ru');
define('WP_SITEURL', 'https://store.example.ru');
define('WP_DEBUG', false);
define('DISABLE_WP_CRON', true); // Driven by real system cron below

// SQLite ("LightSQL") — MySQL constants unused by db.php drop-in
define('DB_NAME', 'webstore');
define('DB_USER', '');
define('DB_PASSWORD', '');
define('DB_HOST', 'localhost');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$table_prefix = 'wp_';

// Generate unique salts from https://api.wordpress.org/secret-key/1.1/salt/
define('AUTH_KEY',         'replace-with-64-char-random-string');
define('SECURE_AUTH_KEY',  'replace-with-64-char-random-string');
define('LOGGED_IN_KEY',    'replace-with-64-char-random-string');
define('NONCE_KEY',        'replace-with-64-char-random-string');
define('AUTH_SALT',        'replace-with-64-char-random-string');
define('SECURE_AUTH_SALT', 'replace-with-64-char-random-string');
define('LOGGED_IN_SALT',   'replace-with-64-char-random-string');
define('NONCE_SALT',       'replace-with-64-char-random-string');

// Tochka Bank Acquiring v1.0 (Production)
define('WEBSTORE_TOCHKA_MODE', 'production');
define('TOCHKA_API_BASE_URL',  'https://enter.tochka.com/uapi/acquiring/v1.0');
define('TOCHKA_JWT_TOKEN',     'replace-with-live-tochka-bearer-token');
define('TOCHKA_CUSTOMER_CODE', 'replace-with-9-char-customer-code');
define('TOCHKA_MERCHANT_ID',   'replace-with-live-merchant-id');
define('TOCHKA_WEBHOOK_PUBLIC_KEY', <<<'PEM'
-----BEGIN PUBLIC KEY-----
replace-with-tochka-rs256-public-key
-----END PUBLIC KEY-----
PEM);
define('TOCHKA_TAX_SYSTEM',    'usn_income');
define('TOCHKA_VAT_TYPE',      'none');
define('TOCHKA_SUPPLIER_NAME', 'IP / OOO Atelier Webstore');
define('TOCHKA_SUPPLIER_PHONE','+79990000000');

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';
```

### Step 5 — Schedule Cron (WP-Cron Reconciliation + Daily SQLite `VACUUM INTO` Backup) (~1 min)
Run `crontab -u deploy -e`:
```cron
# Run WP-Cron every 5 min (triggers Tochka Bank payment status reconciliation)
*/5 * * * * /usr/bin/php /var/www/webstore/wp-cron.php >/dev/null 2>&1

# Daily 03:30 hot consistent SQLite backup (WAL-safe) + 14-day retention
30 3 * * * /usr/bin/php -r '$db = new SQLite3("/var/www/webstore/wp-content/database/.ht.sqlite"); $db->exec("VACUUM INTO \"/var/www/webstore/backups/daily-" . date("Ymd-His") . ".sqlite\"");' && find /var/www/webstore/backups -name "*.sqlite" -mtime +14 -delete
```

### Step 6 — Configure GitHub Actions Secrets & Verify Deploy (~1 min)
In GitHub Repository → **Settings → Secrets and variables → Actions** (or `production` Environment), add the exact secrets expected by [`ci/workflows/deploy.yml`](../ci/workflows/deploy.yml):

| GitHub Secret | Example Value |
|---|---|
| `DEPLOY_HOST` | `<VPS static IPv4 or store.example.ru>` |
| `DEPLOY_PORT` | `2222` *(matches `sshd_config` above)* |
| `DEPLOY_USER` | `deploy` |
| `DEPLOY_SSH_KEY` | Private Ed25519 key whose `.pub` is in `/home/deploy/.ssh/authorized_keys` |
| `DEPLOY_PATH` | `/var/www/webstore` |
| `SITE_URL` | `https://store.example.ru` |

**Post-Deploy Smoke Verification:**
1. Trigger `CD — Build & Deploy Webstore` (`workflow_dispatch` → `production`).
2. Confirm health check returns `200 OK`: `curl -fsS https://store.example.ru/wp-json/webstore/v1/health`
3. Confirm SQLite file is **blocked** over HTTP (`404`): `curl -I https://store.example.ru/wp-content/database/.ht.sqlite`
4. Register webhook URL `https://store.example.ru/wp-json/webstore-tochka/v1/webhook` in Tochka Bank Open API (`acquiringInternetPayment`) and verify a `10 ₽` live SBP/card test payment end-to-end.
