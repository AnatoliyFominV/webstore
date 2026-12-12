#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.local/bin:$PATH"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CADDY_TMPL="$ROOT_DIR/deploy/vps/Caddyfile.tmpl"
WP_CONFIG_TMPL="$ROOT_DIR/deploy/vps/wp-config.vps.php.tmpl"
BOOTSTRAP_SCRIPT="$ROOT_DIR/scripts/vps-bootstrap.sh"

TMP_TEST_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_TEST_DIR"' EXIT

PASS_COUNT=0
FAIL_COUNT=0

pass() {
  PASS_COUNT=$((PASS_COUNT + 1))
  echo "  [PASS] $1"
}

fail() {
  FAIL_COUNT=$((FAIL_COUNT + 1))
  echo "  [FAIL] $1" >&2
}

assert_file_exists() {
  local path="$1"
  local label="$2"
  if [[ -f "$path" ]]; then
    pass "$label"
  else
    fail "$label (missing: $path)"
  fi
}

assert_contains() {
  local file="$1"
  local pattern="$2"
  local label="$3"
  if [[ -f "$file" ]] && grep -Fq -- "$pattern" "$file"; then
    pass "$label"
  else
    fail "$label (pattern '$pattern' not found in $file)"
  fi
}

assert_not_contains() {
  local file="$1"
  local pattern="$2"
  local label="$3"
  if [[ -f "$file" ]] && ! grep -Fq -- "$pattern" "$file"; then
    pass "$label"
  else
    fail "$label (forbidden pattern '$pattern' found in $file)"
  fi
}

echo "==> [1/6] Caddyfile.tmpl Port-443 & Security Invariants"
assert_file_exists "$CADDY_TMPL" "deploy/vps/Caddyfile.tmpl exists"
assert_contains "$CADDY_TMPL" "auto_https disable_redirects" "Caddyfile disables automatic HTTP redirects"
assert_contains "$CADDY_TMPL" "admin off" "Caddyfile disables admin API listener"
assert_contains "$CADDY_TMPL" "disable_http_challenge" "Caddyfile disables ACME HTTP-01 challenge (TLS-ALPN-01 only)"
assert_contains "$CADDY_TMPL" "https://__SITE_DOMAIN__:443" "Caddyfile defines primary HTTPS :443 site block"
assert_contains "$CADDY_TMPL" "https://__VPS_IP__:443" "Caddyfile defines secondary IP-SAN HTTPS :443 fallback block"
assert_contains "$CADDY_TMPL" "/etc/webstore/tls/ip-only.pem" "Caddyfile references IP-only cert on secondary IP block"
assert_contains "$CADDY_TMPL" "/etc/webstore/tls/ip-only.key" "Caddyfile references IP-only private key on secondary IP block"
assert_not_contains "$CADDY_TMPL" "/etc/webstore/tls/fullchain.pem" "Caddyfile template omits DNS-SAN fullchain.pem so ACME TLS-ALPN-01 is never skipped"
assert_not_contains "$CADDY_TMPL" "/etc/webstore/tls/privkey.pem" "Caddyfile template omits DNS-SAN privkey.pem in ACME mode"
assert_contains "$CADDY_TMPL" "php_fastcgi unix//run/php/php8.3-fpm.sock" "Caddyfile proxies PHP to php8.3-fpm.sock"
assert_contains "$CADDY_TMPL" "HTTPS on" "Caddyfile passes HTTPS=on to PHP-FPM"
assert_contains "$CADDY_TMPL" "HTTP_X_FORWARDED_PROTO https" "Caddyfile passes X-Forwarded-Proto=https to PHP-FPM"
assert_contains "$CADDY_TMPL" "HTTP_X_FORWARDED_HOST {host}" "Caddyfile passes X-Forwarded-Host={host} to PHP-FPM"
assert_contains "$CADDY_TMPL" "/wp-content/database" "Caddyfile denies /wp-content/database"
assert_contains "$CADDY_TMPL" ".sqlite" "Caddyfile denies .sqlite files"
assert_contains "$CADDY_TMPL" "/.ht" "Caddyfile denies /.ht* files"
assert_contains "$CADDY_TMPL" "/wp-config.php" "Caddyfile denies /wp-config.php"
assert_contains "$CADDY_TMPL" "/backups" "Caddyfile denies /backups"
assert_contains "$CADDY_TMPL" "403" "Caddyfile responds 403 for forbidden paths"
assert_contains "$CADDY_TMPL" "Strict-Transport-Security" "Caddyfile sets Strict-Transport-Security header"
assert_contains "$CADDY_TMPL" "X-Content-Type-Options" "Caddyfile sets X-Content-Type-Options header"
assert_contains "$CADDY_TMPL" "X-Frame-Options" "Caddyfile sets X-Frame-Options header"
assert_contains "$CADDY_TMPL" "Referrer-Policy" "Caddyfile sets Referrer-Policy header"
assert_contains "$CADDY_TMPL" "encode gzip" "Caddyfile enables gzip compression"
assert_contains "$CADDY_TMPL" "file_server" "Caddyfile enables static file server"
assert_not_contains "$CADDY_TMPL" ":80" "Caddyfile NEVER binds :80"
assert_not_contains "$CADDY_TMPL" "http://" "Caddyfile NEVER binds http://"

echo ""
echo "==> [2/6] wp-config.vps.php.tmpl Syntax & Proxy/SQLite/Tochka Invariants"
assert_file_exists "$WP_CONFIG_TMPL" "deploy/vps/wp-config.vps.php.tmpl exists"
assert_contains "$WP_CONFIG_TMPL" "DB_DIR" "wp-config defines DB_DIR"
assert_contains "$WP_CONFIG_TMPL" ".ht.sqlite" "wp-config defines .ht.sqlite DB_FILE"
assert_contains "$WP_CONFIG_TMPL" "HTTP_X_FORWARDED_PROTO" "wp-config inspects HTTP_X_FORWARDED_PROTO"
assert_contains "$WP_CONFIG_TMPL" "\$_SERVER['HTTPS'] = 'on'" "wp-config normalizes \$_SERVER['HTTPS'] = 'on'"
assert_contains "$WP_CONFIG_TMPL" "\$_SERVER['SERVER_PORT'] = 443" "wp-config normalizes \$_SERVER['SERVER_PORT'] = 443"
assert_contains "$WP_CONFIG_TMPL" "WP_SITEURL" "wp-config defines WP_SITEURL"
assert_contains "$WP_CONFIG_TMPL" "WP_HOME" "wp-config defines WP_HOME"
assert_contains "$WP_CONFIG_TMPL" "FORCE_SSL_ADMIN" "wp-config enables FORCE_SSL_ADMIN for HTTPS"
assert_contains "$WP_CONFIG_TMPL" "DISABLE_WP_CRON" "wp-config sets DISABLE_WP_CRON"
assert_contains "$WP_CONFIG_TMPL" "WEBSTORE_TOCHKA_MODE" "wp-config configures WEBSTORE_TOCHKA_MODE"
assert_contains "$WP_CONFIG_TMPL" "TOCHKA_WEBHOOK_PUBLIC_KEY" "wp-config configures TOCHKA_WEBHOOK_PUBLIC_KEY"

if [[ -f "$WP_CONFIG_TMPL" ]]; then
  WP_TEST_APP="$TMP_TEST_DIR/wp-app"
  mkdir -p "$WP_TEST_APP"
  sed \
    -e "s|__SITE_URL__|https://95-170-96-151.sslip.io|g" \
    -e "s|__AUTH_KEY__|test_auth_key_0123456789abcdef|g" \
    -e "s|__SECURE_AUTH_KEY__|test_secure_auth_key_0123456789|g" \
    -e "s|__LOGGED_IN_KEY__|test_logged_in_key_0123456789ab|g" \
    -e "s|__NONCE_KEY__|test_nonce_key_0123456789abcdef|g" \
    -e "s|__AUTH_SALT__|test_auth_salt_0123456789abcdef|g" \
    -e "s|__SECURE_AUTH_SALT__|test_secure_auth_salt_01234567|g" \
    -e "s|__LOGGED_IN_SALT__|test_logged_in_salt_0123456789a|g" \
    -e "s|__NONCE_SALT__|test_nonce_salt_0123456789abcde|g" \
    "$WP_CONFIG_TMPL" > "$WP_TEST_APP/wp-config.php"

  if php -l "$WP_TEST_APP/wp-config.php" >/dev/null 2>&1; then
    pass "Rendered wp-config.vps.php.tmpl passes php -l"
  else
    fail "Rendered wp-config.vps.php.tmpl failed php -l"
  fi

  cat > "$WP_TEST_APP/wp-settings.php" <<'PHP'
<?php
// Stub wp-settings.php to assert state established BEFORE wp-settings.php runs
$checks = [
    'https_on'        => ($_SERVER['HTTPS'] ?? '') === 'on',
    'port_443'        => (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443,
    'site_url'        => WP_SITEURL === 'https://95-170-96-151.sslip.io',
    'home_url'        => WP_HOME === 'https://95-170-96-151.sslip.io',
    'force_ssl_admin' => defined('FORCE_SSL_ADMIN') && FORCE_SSL_ADMIN === true,
    'wp_debug_false'  => WP_DEBUG === false,
    'cron_disabled'   => DISABLE_WP_CRON === true,
    'sqlite_file'     => DB_FILE === '.ht.sqlite',
    'tochka_sandbox'  => WEBSTORE_TOCHKA_MODE === 'sandbox',
    'dotenv_loaded'   => TOCHKA_MERCHANT_ID === 'dotenv-merchant-99',
    'env_precedence'  => TOCHKA_SUPPLIER_NAME === 'Env Override Atelier',
];
$failed = array_keys(array_filter($checks, static fn($v) => !$v));
if (!empty($failed)) {
    fwrite(STDERR, "Failed wp-config runtime checks: " . implode(', ', $failed) . "\n");
    exit(1);
}
PHP

  cat > "$WP_TEST_APP/.env" <<'ENV'
# Production dotenv override test
TOCHKA_MERCHANT_ID="dotenv-merchant-99"
TOCHKA_SUPPLIER_NAME="Dotenv Should Be Overridden"
ENV

  if TOCHKA_SUPPLIER_NAME="Env Override Atelier" php -r '
    $_SERVER["HTTP_X_FORWARDED_PROTO"] = "https, http";
    $_SERVER["HTTP_X_FORWARDED_HOST"] = "95-170-96-151.sslip.io";
    $_SERVER["SERVER_PORT"] = 80;
    require $argv[1];
  ' "$WP_TEST_APP/wp-config.php"; then
    pass "Rendered wp-config.php sets HTTPS/443, FORCE_SSL_ADMIN, SQLite, Tochka & .env before wp-settings.php"
  else
    fail "Rendered wp-config.php runtime assertions failed"
  fi
fi

echo ""
echo "==> [3/6] vps-bootstrap.sh Syntax & Port-80 / SSH-22 Safety Guards"
assert_file_exists "$BOOTSTRAP_SCRIPT" "scripts/vps-bootstrap.sh exists"
if [[ -x "$BOOTSTRAP_SCRIPT" ]]; then
  pass "scripts/vps-bootstrap.sh is executable"
else
  fail "scripts/vps-bootstrap.sh is not executable"
fi

if [[ -f "$BOOTSTRAP_SCRIPT" ]] && bash -n "$BOOTSTRAP_SCRIPT"; then
  pass "bash -n scripts/vps-bootstrap.sh passes"
else
  fail "bash -n scripts/vps-bootstrap.sh failed"
fi

assert_contains "$BOOTSTRAP_SCRIPT" "policy-rc.d" "Bootstrap uses policy-rc.d guard before apt-get install caddy"
assert_contains "$BOOTSTRAP_SCRIPT" "99-cctv-tunnel.conf" "Bootstrap detects CCTV tunnel config without altering it"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-fpm" "Bootstrap installs php8.3-fpm"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-sqlite3" "Bootstrap installs php8.3-sqlite3"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-curl" "Bootstrap installs php8.3-curl"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-mbstring" "Bootstrap installs php8.3-mbstring"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-gd" "Bootstrap installs php8.3-gd"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-xml" "Bootstrap installs php8.3-xml"
assert_contains "$BOOTSTRAP_SCRIPT" "php8.3-zip" "Bootstrap installs php8.3-zip"
assert_contains "$BOOTSTRAP_SCRIPT" "www-data:www-data" "Bootstrap sets www-data:www-data on writable dirs"
assert_contains "$BOOTSTRAP_SCRIPT" "usermod -aG www-data caddy" "Bootstrap grants caddy access to php8.3-fpm.sock via www-data group"
assert_contains "$BOOTSTRAP_SCRIPT" "chmod 0644 /etc/caddy/Caddyfile" "Bootstrap enforces 0644 permissions on /etc/caddy/Caddyfile"
assert_contains "$BOOTSTRAP_SCRIPT" "ss -tlnp" "Bootstrap verifies listening sockets with ss -tlnp"
assert_not_contains "$BOOTSTRAP_SCRIPT" "systemctl restart ssh" "Bootstrap never restarts ssh/sshd"
assert_not_contains "$BOOTSTRAP_SCRIPT" "systemctl reload ssh" "Bootstrap never reloads ssh/sshd"

echo ""
echo "==> [4/6] vps-bootstrap.sh --dry-run Rendering, DEPLOY_PORT & UFW Verification"
if [[ -f "$BOOTSTRAP_SCRIPT" ]]; then
  DRY_DEFAULT="$TMP_TEST_DIR/dry-default"
  if DRY_OUT="$(bash "$BOOTSTRAP_SCRIPT" --dry-run --output-dir "$DRY_DEFAULT" 2>&1)"; then
    pass "--dry-run default invocation succeeds"
  else
    fail "--dry-run default invocation failed: $DRY_OUT"
  fi

  assert_file_exists "$DRY_DEFAULT/Caddyfile" "Default --dry-run renders Caddyfile"
  assert_file_exists "$DRY_DEFAULT/Caddyfile.selfsigned" "Default --dry-run (auto) renders selfsigned fallback Caddyfile"
  if [[ -f "$DRY_DEFAULT/Caddyfile" ]]; then
    CADDY_MODE="$(stat -c '%a' "$DRY_DEFAULT/Caddyfile")"
    if [[ "$CADDY_MODE" == "644" ]]; then
      pass "Rendered Caddyfile has mode 0644 (readable by caddy user, not mktemp 0600)"
    else
      fail "Rendered Caddyfile has mode $CADDY_MODE (expected 644)"
    fi
  fi
  if [[ -f "$DRY_DEFAULT/Caddyfile.selfsigned" ]]; then
    CADDY_SS_MODE="$(stat -c '%a' "$DRY_DEFAULT/Caddyfile.selfsigned")"
    if [[ "$CADDY_SS_MODE" == "644" ]]; then
      pass "Rendered Caddyfile.selfsigned has mode 0644"
    else
      fail "Rendered Caddyfile.selfsigned has mode $CADDY_SS_MODE (expected 644)"
    fi
  fi
  assert_file_exists "$DRY_DEFAULT/wp-config.php" "Default --dry-run renders wp-config.php"
  assert_file_exists "$DRY_DEFAULT/ufw-plan.txt" "Default --dry-run writes ufw-plan.txt"

  assert_contains "$DRY_DEFAULT/Caddyfile" "https://95-170-96-151.sslip.io:443" "Rendered default Caddyfile has primary sslip.io :443 block"
  assert_contains "$DRY_DEFAULT/Caddyfile" "https://95.170.96.151:443" "Rendered default Caddyfile has secondary IP-SAN :443 block"
  assert_contains "$DRY_DEFAULT/Caddyfile" "root * /var/www/webstore" "Rendered default Caddyfile sets /var/www/webstore root"
  assert_contains "$DRY_DEFAULT/Caddyfile" "disable_http_challenge" "Rendered auto Caddyfile enables TLS-ALPN-01"
  assert_contains "$DRY_DEFAULT/Caddyfile" "tls /etc/webstore/tls/ip-only.pem /etc/webstore/tls/ip-only.key" "Rendered auto Caddyfile uses ip-only cert on secondary IP block"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" "fullchain.pem" "Rendered auto Caddyfile does not load DNS-SAN fullchain.pem (ACME not skipped)"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" "privkey.pem" "Rendered auto Caddyfile does not load DNS-SAN privkey.pem"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" "__SITE_DOMAIN__" "Rendered Caddyfile has no unresolved __SITE_DOMAIN__"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" "__VPS_IP__" "Rendered Caddyfile has no unresolved __VPS_IP__"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" "__DEPLOY_PATH__" "Rendered Caddyfile has no unresolved __DEPLOY_PATH__"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" ":80" "Rendered default Caddyfile NEVER binds :80"
  assert_not_contains "$DRY_DEFAULT/Caddyfile" "http://" "Rendered default Caddyfile NEVER binds http://"

  assert_contains "$DRY_DEFAULT/Caddyfile.selfsigned" "tls /etc/webstore/tls/fullchain.pem /etc/webstore/tls/privkey.pem" "Rendered selfsigned fallback uses multi-SAN fullchain.pem on primary block"
  assert_contains "$DRY_DEFAULT/Caddyfile.selfsigned" "tls /etc/webstore/tls/ip-only.pem /etc/webstore/tls/ip-only.key" "Rendered selfsigned fallback uses ip-only.pem on secondary IP block"
  assert_not_contains "$DRY_DEFAULT/Caddyfile.selfsigned" "disable_http_challenge" "Rendered selfsigned fallback omits ACME block"
  assert_not_contains "$DRY_DEFAULT/Caddyfile.selfsigned" ":80" "Rendered selfsigned fallback NEVER binds :80"

  if [[ -f "$DRY_DEFAULT/wp-config.php" ]] && php -l "$DRY_DEFAULT/wp-config.php" >/dev/null 2>&1; then
    pass "Rendered default wp-config.php passes php -l"
  else
    fail "Rendered default wp-config.php failed php -l"
  fi
  assert_contains "$DRY_DEFAULT/wp-config.php" "https://95-170-96-151.sslip.io" "Rendered wp-config.php sets default HTTPS SITE_URL"
  assert_not_contains "$DRY_DEFAULT/wp-config.php" "__AUTH_KEY__" "Rendered wp-config.php replaces salt placeholders"
  assert_not_contains "$DRY_DEFAULT/wp-config.php" "__SITE_URL__" "Rendered wp-config.php replaces __SITE_URL__"

  assert_contains "$DRY_DEFAULT/ufw-plan.txt" "ufw allow 22/tcp" "Default UFW plan allows 22/tcp"
  assert_contains "$DRY_DEFAULT/ufw-plan.txt" "ufw allow 80/tcp" "Default UFW plan allows 80/tcp (CCTV tunnel)"
  assert_contains "$DRY_DEFAULT/ufw-plan.txt" "ufw allow 443/tcp" "Default UFW plan allows 443/tcp (HTTPS)"

  # Idempotency check: re-running --dry-run must preserve existing wp-config.php untouched
  if [[ -f "$DRY_DEFAULT/wp-config.php" ]]; then
    WP_HASH_BEFORE="$(sha256sum "$DRY_DEFAULT/wp-config.php" | awk '{print $1}')"
    bash "$BOOTSTRAP_SCRIPT" --dry-run --output-dir "$DRY_DEFAULT" >/dev/null 2>&1
    WP_HASH_AFTER="$(sha256sum "$DRY_DEFAULT/wp-config.php" | awk '{print $1}')"
    if [[ "$WP_HASH_BEFORE" == "$WP_HASH_AFTER" ]]; then
      pass "Re-running bootstrap preserves existing wp-config.php salts (idempotent)"
    else
      fail "Re-running bootstrap overwrote existing wp-config.php"
    fi
  fi

  # Custom DEPLOY_PORT, custom domain, selfsigned mode
  DRY_CUSTOM="$TMP_TEST_DIR/dry-custom"
  if DRY_CUSTOM_OUT="$(bash "$BOOTSTRAP_SCRIPT" \
      --dry-run \
      --output-dir "$DRY_CUSTOM" \
      --site-domain atelier.example.ru \
      --vps-ip 95.170.96.151 \
      --deploy-path /srv/atelier \
      --deploy-port 2222 \
      --tls-mode selfsigned 2>&1)"; then
    pass "--dry-run custom domain/port/selfsigned succeeds"
  else
    fail "--dry-run custom domain/port/selfsigned failed: $DRY_CUSTOM_OUT"
  fi

  assert_contains "$DRY_CUSTOM/Caddyfile" "https://atelier.example.ru:443" "Custom Caddyfile renders custom domain"
  assert_contains "$DRY_CUSTOM/Caddyfile" "https://95.170.96.151:443" "Custom Caddyfile keeps IP-SAN fallback"
  assert_contains "$DRY_CUSTOM/Caddyfile" "root * /srv/atelier" "Custom Caddyfile renders custom deploy path"
  assert_not_contains "$DRY_CUSTOM/Caddyfile" "disable_http_challenge" "Custom selfsigned Caddyfile omits ACME issuer"
  assert_contains "$DRY_CUSTOM/wp-config.php" "https://atelier.example.ru" "Custom wp-config.php sets custom HTTPS SITE_URL"
  assert_contains "$DRY_CUSTOM/ufw-plan.txt" "ufw allow 22/tcp" "Custom DEPLOY_PORT UFW plan STILL allows 22/tcp (CCTV safety)"
  assert_contains "$DRY_CUSTOM/ufw-plan.txt" "ufw allow 2222/tcp" "Custom DEPLOY_PORT UFW plan allows 2222/tcp"
  assert_contains "$DRY_CUSTOM/ufw-plan.txt" "ufw allow 80/tcp" "Custom DEPLOY_PORT UFW plan allows 80/tcp"
  assert_contains "$DRY_CUSTOM/ufw-plan.txt" "ufw allow 443/tcp" "Custom DEPLOY_PORT UFW plan allows 443/tcp"

  # Same-IP edge case: --site-domain equals --vps-ip must not duplicate site block
  DRY_IP="$TMP_TEST_DIR/dry-ip"
  if bash "$BOOTSTRAP_SCRIPT" --dry-run --output-dir "$DRY_IP" --site-domain 95.170.96.151 --vps-ip 95.170.96.151 --tls-mode auto >/dev/null 2>&1; then
    IP_BLOCK_COUNT="$(grep -c 'https://95.170.96.151:443' "$DRY_IP/Caddyfile" || true)"
    if [[ "$IP_BLOCK_COUNT" -eq 1 ]]; then
      pass "Same-IP domain/VPS avoids duplicate Caddy site blocks"
    else
      fail "Same-IP domain/VPS produced $IP_BLOCK_COUNT site blocks (expected 1)"
    fi
  else
    fail "Same-IP --dry-run failed"
  fi

  # Invalid argument rejection
  if ! bash "$BOOTSTRAP_SCRIPT" --dry-run --tls-mode invalid-mode >/dev/null 2>&1; then
    pass "Invalid --tls-mode is rejected with non-zero exit"
  else
    fail "Invalid --tls-mode was accepted"
  fi

  if ! bash "$BOOTSTRAP_SCRIPT" --dry-run --deploy-port 99999 >/dev/null 2>&1; then
    pass "Out-of-range --deploy-port is rejected with non-zero exit"
  else
    fail "Out-of-range --deploy-port was accepted"
  fi
fi

echo ""
echo "==> [5/6] Dual TLS Certificate Generation (ip-only vs multi-SAN) & Permissions"
if [[ -f "$BOOTSTRAP_SCRIPT" ]]; then
  TLS_TEST_DIR="$TMP_TEST_DIR/tls-certs"
  if (
    set -euo pipefail
    TLS_DIR="$TLS_TEST_DIR"
    source "$BOOTSTRAP_SCRIPT"
    ensure_selfsigned_san_cert >/dev/null 2>&1
  ); then
    pass "ensure_selfsigned_san_cert runs cleanly into isolated TLS_DIR"
  else
    fail "ensure_selfsigned_san_cert failed"
  fi

  assert_file_exists "$TLS_TEST_DIR/ip-only.pem" "Generates IP-only TLS certificate (ip-only.pem)"
  assert_file_exists "$TLS_TEST_DIR/ip-only.key" "Generates IP-only TLS private key (ip-only.key)"
  assert_file_exists "$TLS_TEST_DIR/fullchain.pem" "Generates multi-SAN fallback certificate (fullchain.pem)"
  assert_file_exists "$TLS_TEST_DIR/privkey.pem" "Generates multi-SAN fallback private key (privkey.pem)"

  if [[ -d "$TLS_TEST_DIR" && "$(stat -c '%a' "$TLS_TEST_DIR")" == "750" ]]; then
    pass "TLS_DIR has mode 0750"
  else
    fail "TLS_DIR mode mismatch (expected 750)"
  fi

  if [[ -f "$TLS_TEST_DIR/ip-only.pem" && "$(stat -c '%a' "$TLS_TEST_DIR/ip-only.pem")" == "644" \
     && -f "$TLS_TEST_DIR/fullchain.pem" && "$(stat -c '%a' "$TLS_TEST_DIR/fullchain.pem")" == "644" ]]; then
    pass "Both TLS certificates have mode 0644"
  else
    fail "TLS certificate permissions mismatch (expected 644)"
  fi

  if [[ -f "$TLS_TEST_DIR/ip-only.key" && "$(stat -c '%a' "$TLS_TEST_DIR/ip-only.key")" == "640" \
     && -f "$TLS_TEST_DIR/privkey.pem" && "$(stat -c '%a' "$TLS_TEST_DIR/privkey.pem")" == "640" ]]; then
    pass "Both TLS private keys have mode 0640"
  else
    fail "TLS private key permissions mismatch (expected 640)"
  fi

  if [[ -f "$TLS_TEST_DIR/ip-only.pem" ]]; then
    IP_CERT_INFO="$(openssl x509 -in "$TLS_TEST_DIR/ip-only.pem" -noout -subject -ext subjectAltName 2>&1 || true)"
    if grep -Fq "IP Address:95.170.96.151" <<<"$IP_CERT_INFO" \
       && ! grep -Fq "DNS:" <<<"$IP_CERT_INFO" \
       && ! grep -Fq "sslip.io" <<<"$IP_CERT_INFO" \
       && ! grep -Fq "nip.io" <<<"$IP_CERT_INFO"; then
      pass "ip-only.pem contains ONLY IP:95.170.96.151 (zero DNS SANs or sslip/nip domains)"
    else
      fail "ip-only.pem subject/SAN leaked DNS entries: $IP_CERT_INFO"
    fi
  fi

  if [[ -f "$TLS_TEST_DIR/fullchain.pem" ]]; then
    SAN_CERT_INFO="$(openssl x509 -in "$TLS_TEST_DIR/fullchain.pem" -noout -ext subjectAltName 2>&1 || true)"
    if grep -Fq "IP Address:95.170.96.151" <<<"$SAN_CERT_INFO" \
       && grep -Fq "DNS:95-170-96-151.sslip.io" <<<"$SAN_CERT_INFO" \
       && grep -Fq "DNS:95-170-96-151.nip.io" <<<"$SAN_CERT_INFO"; then
      pass "fullchain.pem contains IP + sslip.io + nip.io SANs for selfsigned fallback"
    else
      fail "fullchain.pem missing expected SAN entries: $SAN_CERT_INFO"
    fi
  fi

  # Upgrade idempotency: existing valid fullchain.pem must be preserved while missing ip-only cert is generated
  if [[ -f "$TLS_TEST_DIR/fullchain.pem" ]]; then
    FULLCHAIN_HASH_BEFORE="$(sha256sum "$TLS_TEST_DIR/fullchain.pem" | awk '{print $1}')"
    rm -f "$TLS_TEST_DIR/ip-only.pem" "$TLS_TEST_DIR/ip-only.key"
    (
      set -euo pipefail
      TLS_DIR="$TLS_TEST_DIR"
      source "$BOOTSTRAP_SCRIPT"
      ensure_selfsigned_san_cert >/dev/null 2>&1
    )
    FULLCHAIN_HASH_AFTER="$(sha256sum "$TLS_TEST_DIR/fullchain.pem" | awk '{print $1}')"
    if [[ "$FULLCHAIN_HASH_BEFORE" == "$FULLCHAIN_HASH_AFTER" \
       && -f "$TLS_TEST_DIR/ip-only.pem" && -f "$TLS_TEST_DIR/ip-only.key" ]]; then
      pass "Upgrade idempotency preserves valid fullchain.pem while generating missing ip-only cert"
    else
      fail "Upgrade idempotency failed (fullchain changed or ip-only not generated)"
    fi
  fi
fi

echo ""
echo "==> [6/6] pipefail-Safe openssl s_client ACME / Self-Signed Probe"
if [[ -f "$BOOTSTRAP_SCRIPT" ]]; then
  if grep -Eq 'openssl s_client.*\|[[:space:]]*grep[[:space:]]+-[a-zA-Z]*q' "$BOOTSTRAP_SCRIPT"; then
    fail "wait_for_tls_443 pipes openssl s_client into grep -q (unsafe under set -o pipefail)"
  else
    pass "Bootstrap never pipes openssl s_client directly into grep -q"
  fi

  # Functional SIGPIPE regression test (>256KB output triggers SIGPIPE if piped to grep -q)
  if (
    set -euo pipefail
    source "$BOOTSTRAP_SCRIPT"
    sleep() { :; }
    openssl() {
      echo "-----BEGIN CERTIFICATE-----"
      awk 'BEGIN { for (i = 0; i < 4096; i++) print "0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef" }'
      echo "-----END CERTIFICATE-----"
    }
    wait_for_tls_443 "95-170-96-151.sslip.io" 0 2
  ); then
    pass "wait_for_tls_443 selfsigned probe succeeds under pipefail without SIGPIPE false-failure"
  else
    fail "wait_for_tls_443 selfsigned probe failed under pipefail (SIGPIPE regression)"
  fi

  if (
    set -euo pipefail
    source "$BOOTSTRAP_SCRIPT"
    sleep() { :; }
    openssl() {
      echo "-----BEGIN CERTIFICATE-----"
      awk 'BEGIN { for (i = 0; i < 4096; i++) print "0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef" }'
      echo "-----END CERTIFICATE-----"
    }
    wait_for_tls_443 "95-170-96-151.sslip.io" 1 2
  ); then
    pass "wait_for_tls_443 trusted ACME probe succeeds under pipefail when openssl verifies cert"
  else
    fail "wait_for_tls_443 trusted ACME probe failed unexpectedly"
  fi

  if ! (
    set -euo pipefail
    source "$BOOTSTRAP_SCRIPT"
    sleep() { :; }
    openssl() {
      echo "Verify return code: 18 (self-signed certificate)"
      return 1
    }
    wait_for_tls_443 "95-170-96-151.sslip.io" 1 2
  ); then
    pass "wait_for_tls_443 trusted ACME probe returns non-zero when cert is untrusted"
  else
    fail "wait_for_tls_443 trusted ACME probe falsely accepted untrusted cert"
  fi
fi

echo ""
echo "Summary: ${PASS_COUNT} passed, ${FAIL_COUNT} failed"
if [[ "$FAIL_COUNT" -gt 0 ]]; then
  exit 1
fi
