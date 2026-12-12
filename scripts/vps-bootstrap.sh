#!/usr/bin/env bash
# Atelier Webstore — Idempotent RU VPS Port-443 Bootstrap Script (Ubuntu 24.04)
#
# Terminates TLS strictly on port 443 via Caddy 2 (ACME TLS-ALPN-01 with automatic
# OpenSSL IP+DNS SAN fallback) + PHP 8.3-FPM + SQLite WAL while strictly preserving
# the active CCTV reverse SSH tunnel on 0.0.0.0:80 and SSH port 22 (ADR-0002).
set -euo pipefail

export PATH="$HOME/.local/bin:/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:$PATH"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CADDY_TMPL="$ROOT_DIR/deploy/vps/Caddyfile.tmpl"
WP_CONFIG_TMPL="$ROOT_DIR/deploy/vps/wp-config.vps.php.tmpl"

SITE_DOMAIN="${SITE_DOMAIN:-95-170-96-151.sslip.io}"
VPS_IP="${VPS_IP:-95.170.96.151}"
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/webstore}"
DEPLOY_PORT="${DEPLOY_PORT:-22}"
TLS_MODE="${TLS_MODE:-auto}"
DRY_RUN="${DRY_RUN:-0}"
DRY_RUN_OUT_DIR="${DRY_RUN_OUT_DIR:-}"
ACME_WAIT_SECONDS="${ACME_WAIT_SECONDS:-25}"

TLS_DIR="${TLS_DIR:-/etc/webstore/tls}"
TLS_CERT_PATH="${TLS_DIR}/fullchain.pem"
TLS_KEY_PATH="${TLS_DIR}/privkey.pem"
TLS_IP_CERT_PATH="${TLS_DIR}/ip-only.pem"
TLS_IP_KEY_PATH="${TLS_DIR}/ip-only.key"
CCTV_TUNNEL_CONF="/etc/ssh/sshd_config.d/99-cctv-tunnel.conf"
POLICY_RCD="/usr/sbin/policy-rc.d"
CREATED_POLICY_RCD=0

usage() {
  cat <<'EOF'
Usage: scripts/vps-bootstrap.sh [options]

Options:
  --site-domain <domain>   Primary HTTPS hostname (default: 95-170-96-151.sslip.io)
  --vps-ip <ip>            VPS IPv4/IPv6 for IP-SAN fallback (default: 95.170.96.151)
  --deploy-path <path>     WordPress webroot path (default: /var/www/webstore)
  --deploy-port <port>     SSH deploy port for UFW (default: 22; port 22 is always preserved)
  --tls-mode <mode>        auto | acme-alpn | selfsigned (default: auto)
  --dry-run                Render configs and UFW plan to a temp dir without modifying host
  --output-dir <dir>       Output directory for --dry-run (default: mktemp -d)
  -h, --help               Show this help message

Environment variables:
  SITE_DOMAIN, VPS_IP, DEPLOY_PATH, DEPLOY_PORT, TLS_MODE, DRY_RUN, DRY_RUN_OUT_DIR
EOF
}

cleanup() {
  if [[ "$CREATED_POLICY_RCD" -eq 1 && -f "$POLICY_RCD" ]]; then
    rm -f "$POLICY_RCD"
    CREATED_POLICY_RCD=0
  fi
}
trap cleanup EXIT

parse_args() {
  while [[ $# -gt 0 ]]; do
    case "$1" in
      --site-domain)
        [[ $# -ge 2 ]] || { echo "ERROR: --site-domain requires a value" >&2; exit 2; }
        SITE_DOMAIN="$2"
        shift 2
        ;;
      --site-domain=*)
        SITE_DOMAIN="${1#*=}"
        shift
        ;;
      --vps-ip)
        [[ $# -ge 2 ]] || { echo "ERROR: --vps-ip requires a value" >&2; exit 2; }
        VPS_IP="$2"
        shift 2
        ;;
      --vps-ip=*)
        VPS_IP="${1#*=}"
        shift
        ;;
      --deploy-path)
        [[ $# -ge 2 ]] || { echo "ERROR: --deploy-path requires a value" >&2; exit 2; }
        DEPLOY_PATH="$2"
        shift 2
        ;;
      --deploy-path=*)
        DEPLOY_PATH="${1#*=}"
        shift
        ;;
      --deploy-port)
        [[ $# -ge 2 ]] || { echo "ERROR: --deploy-port requires a value" >&2; exit 2; }
        DEPLOY_PORT="$2"
        shift 2
        ;;
      --deploy-port=*)
        DEPLOY_PORT="${1#*=}"
        shift
        ;;
      --tls-mode)
        [[ $# -ge 2 ]] || { echo "ERROR: --tls-mode requires a value" >&2; exit 2; }
        TLS_MODE="$2"
        shift 2
        ;;
      --tls-mode=*)
        TLS_MODE="${1#*=}"
        shift
        ;;
      --dry-run)
        DRY_RUN=1
        shift
        ;;
      --output-dir)
        [[ $# -ge 2 ]] || { echo "ERROR: --output-dir requires a value" >&2; exit 2; }
        DRY_RUN_OUT_DIR="$2"
        shift 2
        ;;
      --output-dir=*)
        DRY_RUN_OUT_DIR="${1#*=}"
        shift
        ;;
      -h|--help)
        usage
        exit 0
        ;;
      *)
        echo "ERROR: Unknown option: $1" >&2
        usage >&2
        exit 2
        ;;
    esac
  done
}

validate_inputs() {
  case "$TLS_MODE" in
    auto|acme-alpn|selfsigned) ;;
    *)
      echo "ERROR: Invalid --tls-mode '$TLS_MODE' (expected: auto, acme-alpn, or selfsigned)" >&2
      exit 2
      ;;
  esac

  if ! [[ "$DEPLOY_PORT" =~ ^[0-9]+$ ]] || (( DEPLOY_PORT < 1 || DEPLOY_PORT > 65535 )); then
    echo "ERROR: Invalid --deploy-port '$DEPLOY_PORT' (expected integer 1..65535)" >&2
    exit 2
  fi

  if ! [[ "$SITE_DOMAIN" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "ERROR: Invalid --site-domain '$SITE_DOMAIN'" >&2
    exit 2
  fi

  if ! [[ "$VPS_IP" =~ ^[0-9a-fA-F.:]+$ ]]; then
    echo "ERROR: Invalid --vps-ip '$VPS_IP'" >&2
    exit 2
  fi

  if [[ "$DEPLOY_PATH" != /* ]] || [[ "$DEPLOY_PATH" =~ [[:space:]\|] ]]; then
    echo "ERROR: Invalid --deploy-path '$DEPLOY_PATH' (must be an absolute path without spaces)" >&2
    exit 2
  fi

  [[ -f "$CADDY_TMPL" ]] || { echo "ERROR: Missing template: $CADDY_TMPL" >&2; exit 1; }
  [[ -f "$WP_CONFIG_TMPL" ]] || { echo "ERROR: Missing template: $WP_CONFIG_TMPL" >&2; exit 1; }
}

is_ip_literal() {
  local val="$1"
  [[ "$val" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]] || [[ "$val" == *:* ]]
}

assert_caddyfile_port443_only() {
  local target="$1"
  if grep -Eq '(:80([^0-9]|$)|http://)' "$target"; then
    echo "ERROR: Safety guard failed — rendered Caddyfile references port 80 or http:// ($target)" >&2
    exit 1
  fi
  if ! grep -Fq 'auto_https disable_redirects' "$target"; then
    echo "ERROR: Safety guard failed — rendered Caddyfile missing 'auto_https disable_redirects' ($target)" >&2
    exit 1
  fi
  if ! grep -Fq ':443' "$target"; then
    echo "ERROR: Safety guard failed — rendered Caddyfile missing ':443' binding ($target)" >&2
    exit 1
  fi
}

render_caddyfile() {
  local effective_mode="$1"
  local dest="$2"
  local tmp_out
  tmp_out="$(mktemp)"

  local include_ip_fallback="1"
  if [[ "$SITE_DOMAIN" == "$VPS_IP" ]]; then
    include_ip_fallback="0"
    effective_mode="selfsigned"
  fi

  awk \
    -v mode="$effective_mode" \
    -v include_ip="$include_ip_fallback" \
    -v cert_path="$TLS_CERT_PATH" \
    -v key_path="$TLS_KEY_PATH" \
    '
    BEGIN { in_tls = 0; in_ip = 0; }
    /# __PRIMARY_TLS_BEGIN__/ {
      in_tls = 1
      if (mode == "selfsigned") {
        printf "    tls %s %s\n", cert_path, key_path
      }
      next
    }
    /# __PRIMARY_TLS_END__/ {
      in_tls = 0
      next
    }
    /# __IP_FALLBACK_BEGIN__/ {
      in_ip = 1
      next
    }
    /# __IP_FALLBACK_END__/ {
      in_ip = 0
      next
    }
    {
      if (in_tls && mode == "selfsigned") next
      if (in_ip && include_ip == "0") next
      print
    }
    ' "$CADDY_TMPL" \
    | sed \
        -e "s|__SITE_DOMAIN__|${SITE_DOMAIN}|g" \
        -e "s|__VPS_IP__|${VPS_IP}|g" \
        -e "s|__DEPLOY_PATH__|${DEPLOY_PATH}|g" \
    > "$tmp_out"

  assert_caddyfile_port443_only "$tmp_out"
  chmod 0644 "$tmp_out"
  mv "$tmp_out" "$dest"
}

generate_hex_salt() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex 32
  elif command -v php >/dev/null 2>&1; then
    php -r 'echo bin2hex(random_bytes(32));'
  else
    od -An -tx1 -N32 /dev/urandom | tr -d ' \n'
  fi
}

render_wp_config() {
  local dest="$1"
  if [[ -f "$dest" ]]; then
    echo "==> Preserving existing wp-config.php at ${dest} (idempotent; salts untouched)"
    return 0
  fi

  local site_url="https://${SITE_DOMAIN}"
  local tmp_out
  tmp_out="$(mktemp)"

  sed \
    -e "s|__SITE_URL__|${site_url}|g" \
    -e "s|__AUTH_KEY__|$(generate_hex_salt)|g" \
    -e "s|__SECURE_AUTH_KEY__|$(generate_hex_salt)|g" \
    -e "s|__LOGGED_IN_KEY__|$(generate_hex_salt)|g" \
    -e "s|__NONCE_KEY__|$(generate_hex_salt)|g" \
    -e "s|__AUTH_SALT__|$(generate_hex_salt)|g" \
    -e "s|__SECURE_AUTH_SALT__|$(generate_hex_salt)|g" \
    -e "s|__LOGGED_IN_SALT__|$(generate_hex_salt)|g" \
    -e "s|__NONCE_SALT__|$(generate_hex_salt)|g" \
    "$WP_CONFIG_TMPL" > "$tmp_out"

  if command -v php >/dev/null 2>&1; then
    php -l "$tmp_out" >/dev/null
  fi

  mv "$tmp_out" "$dest"
}

emit_ufw_plan() {
  echo "ufw allow 22/tcp comment 'SSH and CCTV reverse tunnel'"
  if [[ "$DEPLOY_PORT" != "22" ]]; then
    echo "ufw allow ${DEPLOY_PORT}/tcp comment 'Webstore deploy SSH'"
  fi
  echo "ufw allow 80/tcp comment 'CCTV reverse tunnel'"
  echo "ufw allow 443/tcp comment 'Webstore HTTPS'"
  echo "ufw default deny incoming"
  echo "ufw default allow outgoing"
  echo "ufw --force enable"
}

check_cctv_guard() {
  if [[ -f "$CCTV_TUNNEL_CONF" ]]; then
    echo "==> CCTV tunnel detected (${CCTV_TUNNEL_CONF}); port 80 tunnel and SSH 22 will NOT be touched."
  else
    echo "==> CCTV safety guard active: SSH port 22 and port 80 remain untouched regardless of deploy port (${DEPLOY_PORT})."
  fi
}

run_dry_run() {
  local out_dir="$DRY_RUN_OUT_DIR"
  if [[ -n "$out_dir" ]]; then
    mkdir -p "$out_dir"
  else
    out_dir="$(mktemp -d)"
  fi

  check_cctv_guard

  local initial_mode="$TLS_MODE"
  if [[ "$TLS_MODE" == "auto" ]]; then
    if [[ "$SITE_DOMAIN" == "$VPS_IP" ]]; then
      initial_mode="selfsigned"
    else
      initial_mode="acme-alpn"
    fi
  fi

  render_caddyfile "$initial_mode" "${out_dir}/Caddyfile"
  if [[ "$TLS_MODE" == "auto" && "$SITE_DOMAIN" != "$VPS_IP" ]]; then
    render_caddyfile "selfsigned" "${out_dir}/Caddyfile.selfsigned"
  fi
  render_wp_config "${out_dir}/wp-config.php"
  emit_ufw_plan > "${out_dir}/ufw-plan.txt"

  echo "DRY_RUN_DIR=${out_dir}"
  echo "SITE_DOMAIN=${SITE_DOMAIN}"
  echo "VPS_IP=${VPS_IP}"
  echo "DEPLOY_PATH=${DEPLOY_PATH}"
  echo "DEPLOY_PORT=${DEPLOY_PORT}"
  echo "TLS_MODE=${TLS_MODE}"
  echo "==> Rendered files:"
  echo "    - ${out_dir}/Caddyfile"
  if [[ -f "${out_dir}/Caddyfile.selfsigned" ]]; then
    echo "    - ${out_dir}/Caddyfile.selfsigned"
  fi
  echo "    - ${out_dir}/wp-config.php"
  echo "    - ${out_dir}/ufw-plan.txt"
  echo "==> Planned UFW rules:"
  sed 's/^/    /' "${out_dir}/ufw-plan.txt"
  echo "==> Dry-run complete (no host files modified)."
}

ensure_selfsigned_san_cert() {
  mkdir -p "$TLS_DIR"

  local need_multi_san=1
  if [[ -f "$TLS_CERT_PATH" && -f "$TLS_KEY_PATH" ]]; then
    if openssl x509 -checkend 2592000 -noout -in "$TLS_CERT_PATH" >/dev/null 2>&1; then
      echo "==> Existing multi-SAN TLS certificate at ${TLS_CERT_PATH} is valid for >30 days; preserving."
      need_multi_san=0
    fi
  fi

  if [[ "$need_multi_san" -eq 1 ]]; then
    local dash_ip="${VPS_IP//./-}"
    local san_entries=("IP:${VPS_IP}")
    if ! is_ip_literal "$SITE_DOMAIN"; then
      san_entries+=("DNS:${SITE_DOMAIN}")
    fi
    local sslip_host="${dash_ip}.sslip.io"
    local nip_host="${dash_ip}.nip.io"
    if [[ "$SITE_DOMAIN" != "$sslip_host" ]]; then
      san_entries+=("DNS:${sslip_host}")
    fi
    if [[ "$SITE_DOMAIN" != "$nip_host" ]]; then
      san_entries+=("DNS:${nip_host}")
    fi

    local san_csv
    san_csv="$(IFS=,; echo "${san_entries[*]}")"
    echo "==> Generating OpenSSL multi-SAN fallback certificate (${san_csv})..."
    openssl req -x509 -nodes -newkey rsa:2048 -days 365 \
      -keyout "$TLS_KEY_PATH" \
      -out "$TLS_CERT_PATH" \
      -subj "/CN=${SITE_DOMAIN}" \
      -addext "subjectAltName=${san_csv}" >/dev/null 2>&1
  fi

  local need_ip_only=1
  if [[ -f "$TLS_IP_CERT_PATH" && -f "$TLS_IP_KEY_PATH" ]]; then
    if openssl x509 -checkend 2592000 -noout -in "$TLS_IP_CERT_PATH" >/dev/null 2>&1; then
      local ip_cert_meta
      ip_cert_meta="$(openssl x509 -in "$TLS_IP_CERT_PATH" -noout -subject -ext subjectAltName 2>/dev/null || true)"
      if grep -Fq "IP Address:${VPS_IP}" <<<"$ip_cert_meta" && ! grep -Fq "DNS:" <<<"$ip_cert_meta"; then
        echo "==> Existing IP-only TLS certificate at ${TLS_IP_CERT_PATH} is valid for >30 days; preserving."
        need_ip_only=0
      fi
    fi
  fi

  if [[ "$need_ip_only" -eq 1 ]]; then
    echo "==> Generating OpenSSL IP-only certificate (IP:${VPS_IP}) for secondary IP block..."
    openssl req -x509 -nodes -newkey rsa:2048 -days 365 \
      -keyout "$TLS_IP_KEY_PATH" \
      -out "$TLS_IP_CERT_PATH" \
      -subj "/CN=${VPS_IP}" \
      -addext "subjectAltName=IP:${VPS_IP}" >/dev/null 2>&1
  fi

  chmod 0750 "$TLS_DIR"
  chmod 0644 "$TLS_CERT_PATH" "$TLS_IP_CERT_PATH"
  chmod 0640 "$TLS_KEY_PATH" "$TLS_IP_KEY_PATH"
  if [[ "${EUID:-$(id -u)}" -eq 0 ]] && getent group caddy >/dev/null 2>&1; then
    chown -R root:caddy "$TLS_DIR"
  fi
}

install_packages() {
  echo "==> Installing PHP 8.3, SQLite, UFW, and utility packages..."
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq
  apt-get install -y -qq \
    php8.3-fpm \
    php8.3-cli \
    php8.3-sqlite3 \
    php8.3-curl \
    php8.3-mbstring \
    php8.3-gd \
    php8.3-xml \
    php8.3-zip \
    sqlite3 \
    rsync \
    openssl \
    ufw \
    curl \
    unzip
}

ensure_caddy_runtime_permissions() {
  if [[ -f /etc/caddy/Caddyfile ]]; then
    chmod 0644 /etc/caddy/Caddyfile
  fi

  if id -u caddy >/dev/null 2>&1 && getent group www-data >/dev/null 2>&1; then
    usermod -aG www-data caddy
  fi

  if [[ -d "$TLS_DIR" ]] && getent group caddy >/dev/null 2>&1; then
    chown -R root:caddy "$TLS_DIR"
    chmod 0750 "$TLS_DIR"
    [[ -f "$TLS_CERT_PATH" ]] && chmod 0644 "$TLS_CERT_PATH"
    [[ -f "$TLS_IP_CERT_PATH" ]] && chmod 0644 "$TLS_IP_CERT_PATH"
    [[ -f "$TLS_KEY_PATH" ]] && chmod 0640 "$TLS_KEY_PATH"
    [[ -f "$TLS_IP_KEY_PATH" ]] && chmod 0640 "$TLS_IP_KEY_PATH"
  fi
}

install_caddy_port80_safe() {
  echo "==> Pre-configuring port-443-only /etc/caddy/Caddyfile before installing Caddy..."
  mkdir -p /etc/caddy
  render_caddyfile "selfsigned" /etc/caddy/Caddyfile

  # Block dpkg from starting Caddy with stock defaults during apt-get install
  if [[ ! -e "$POLICY_RCD" ]]; then
    printf '#!/bin/sh\nexit 101\n' > "$POLICY_RCD"
    chmod +x "$POLICY_RCD"
    CREATED_POLICY_RCD=1
  fi

  export DEBIAN_FRONTEND=noninteractive
  apt-get install -y -qq -o Dpkg::Options::="--force-confold" caddy

  cleanup
  ensure_caddy_runtime_permissions
}

configure_ufw() {
  echo "==> Configuring UFW (preserving SSH 22, deploy port ${DEPLOY_PORT}, CCTV 80, and HTTPS 443)..."
  ufw allow 22/tcp comment 'SSH and CCTV reverse tunnel'
  if [[ "$DEPLOY_PORT" != "22" ]]; then
    ufw allow "${DEPLOY_PORT}/tcp" comment 'Webstore deploy SSH'
  fi
  ufw allow 80/tcp comment 'CCTV reverse tunnel'
  ufw allow 443/tcp comment 'Webstore HTTPS'
  ufw default deny incoming
  ufw default allow outgoing
  ufw --force enable
}

prepare_webroot() {
  echo "==> Preparing persistent WordPress + SQLite directories under ${DEPLOY_PATH}..."
  mkdir -p \
    "${DEPLOY_PATH}" \
    "${DEPLOY_PATH}/wp-content/database" \
    "${DEPLOY_PATH}/wp-content/uploads" \
    "${DEPLOY_PATH}/backups"

  if [[ ! -f "${DEPLOY_PATH}/wp-content/database/.htaccess" ]]; then
    cat > "${DEPLOY_PATH}/wp-content/database/.htaccess" <<'EOF'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
EOF
  fi

  render_wp_config "${DEPLOY_PATH}/wp-config.php"
  chown root:www-data "${DEPLOY_PATH}/wp-config.php"
  chmod 0640 "${DEPLOY_PATH}/wp-config.php"

  chown -R www-data:www-data \
    "${DEPLOY_PATH}/wp-content/database" \
    "${DEPLOY_PATH}/wp-content/uploads" \
    "${DEPLOY_PATH}/backups"
  chmod 0750 "${DEPLOY_PATH}/wp-content/database"
}

wait_for_tls_443() {
  local sni="$1"
  local require_trusted="$2"
  local timeout_sec="$3"
  local elapsed=0
  local probe_out=""

  while (( elapsed < timeout_sec )); do
    if [[ "$require_trusted" == "1" ]]; then
      if probe_out="$(openssl s_client -connect 127.0.0.1:443 -servername "$sni" -verify_return_error </dev/null 2>&1)" \
        && grep -Fq "BEGIN CERTIFICATE" <<<"$probe_out"; then
        return 0
      fi
    else
      probe_out="$(openssl s_client -connect 127.0.0.1:443 -servername "$sni" </dev/null 2>/dev/null || true)"
      if grep -Fq "BEGIN CERTIFICATE" <<<"$probe_out"; then
        return 0
      fi
    fi
    sleep 2
    elapsed=$((elapsed + 2))
  done
  return 1
}

activate_caddy_tls() {
  local requested_mode="$TLS_MODE"
  if [[ "$SITE_DOMAIN" == "$VPS_IP" ]]; then
    requested_mode="selfsigned"
  fi

  if [[ "$requested_mode" == "selfsigned" ]]; then
    echo "==> Activating Caddy on :443 in selfsigned SAN mode..."
    render_caddyfile "selfsigned" /etc/caddy/Caddyfile
    ensure_caddy_runtime_permissions
    caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
    systemctl enable caddy
    systemctl restart caddy
    wait_for_tls_443 "$SITE_DOMAIN" 0 15 || {
      echo "ERROR: Caddy did not answer TLS on :443 in selfsigned mode" >&2
      exit 1
    }
    return 0
  fi

  echo "==> Activating Caddy on :443 with ACME TLS-ALPN-01 for ${SITE_DOMAIN} (waiting up to ${ACME_WAIT_SECONDS}s)..."
  render_caddyfile "acme-alpn" /etc/caddy/Caddyfile
  ensure_caddy_runtime_permissions
  caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
  systemctl enable caddy
  systemctl restart caddy

  if wait_for_tls_443 "$SITE_DOMAIN" 1 "$ACME_WAIT_SECONDS"; then
    echo "==> Trusted ACME TLS-ALPN-01 certificate is active on :443 for ${SITE_DOMAIN}."
    return 0
  fi

  if [[ "$requested_mode" == "acme-alpn" ]]; then
    echo "ERROR: ACME TLS-ALPN-01 handshake did not succeed within ${ACME_WAIT_SECONDS}s (strict acme-alpn mode)." >&2
    exit 1
  fi

  echo "==> ACME TLS-ALPN-01 did not complete within ${ACME_WAIT_SECONDS}s; switching to selfsigned SAN fallback..."
  render_caddyfile "selfsigned" /etc/caddy/Caddyfile
  ensure_caddy_runtime_permissions
  caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
  systemctl reload caddy || systemctl restart caddy
  wait_for_tls_443 "$SITE_DOMAIN" 0 15 || {
    echo "ERROR: Fallback selfsigned TLS handshake failed on :443" >&2
    exit 1
  }
  echo "==> Self-signed IP+DNS SAN TLS fallback is active on :443."
}

verify_sockets() {
  echo "==> Verifying listening TCP sockets (ss -tlnp)..."
  local sockets
  sockets="$(ss -tlnp)"
  echo "$sockets"

  if ! grep -Eq '[:.]443[[:space:]]' <<<"$sockets"; then
    echo "ERROR: Expected port 443 to be listening after bootstrap!" >&2
    exit 1
  fi
  local port80_sockets
  port80_sockets="$(grep -E '[:.]80[[:space:]]' <<<"$sockets" || true)"
  if grep -qi 'caddy' <<<"$port80_sockets"; then
    echo "ERROR: Safety violation — Caddy is listening on port 80!" >&2
    exit 1
  fi
  if ! grep -Eq "[:.]22[[:space:]]" <<<"$sockets"; then
    echo "WARNING: Port 22 not observed in ss -tlnp (check SSH daemon status)." >&2
  fi
  echo "==> Socket verification OK: :443 active, Caddy NOT bound to :80, SSH/CCTV preserved."
}

main() {
  parse_args "$@"
  validate_inputs

  if [[ "$DRY_RUN" -eq 1 ]]; then
    run_dry_run
    exit 0
  fi

  if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
    echo "ERROR: Run scripts/vps-bootstrap.sh as root (or pass --dry-run to preview configs without root)." >&2
    exit 1
  fi

  check_cctv_guard
  install_packages
  ensure_selfsigned_san_cert
  install_caddy_port80_safe
  prepare_webroot
  systemctl enable --now php8.3-fpm
  configure_ufw
  activate_caddy_tls
  verify_sockets

  echo "==> VPS bootstrap complete for https://${SITE_DOMAIN} (IP fallback: https://${VPS_IP})."
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
  main "$@"
fi
