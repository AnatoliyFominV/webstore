#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.local/bin:$PATH"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOCAL_WP_DIR="$ROOT_DIR/.local-wp"
WP_DIR="$LOCAL_WP_DIR/wordpress"
CACHE_DIR="$LOCAL_WP_DIR/cache"

WP_VERSION="6.7.2"
WP_TARBALL_URL="https://wordpress.org/wordpress-${WP_VERSION}.tar.gz"
SQLITE_PLUGIN_URL="https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip"

PORT="${PORT:-8080}"
HOST="${HOST:-127.0.0.1}"
START_SERVER=1
RESEED_FLAG=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --no-server)
      START_SERVER=0
      shift
      ;;
    --reseed)
      RESEED_FLAG="--reseed"
      shift
      ;;
    --port)
      PORT="$2"
      shift 2
      ;;
    --host)
      HOST="$2"
      shift 2
      ;;
    *)
      echo "Unknown option: $1" >&2
      exit 1
      ;;
  esac
done

EXPLICIT_SITE_URL="${SITE_URL:-}"
EXPLICIT_TOCHKA_MODE="${WEBSTORE_TOCHKA_MODE:-}"
EXPLICIT_WP_DEBUG="${WP_DEBUG:-}"

# Load .env if present (without overriding explicitly exported env vars)
if [[ -f "$ROOT_DIR/.env" ]]; then
  set -a
  # shellcheck disable=SC1091
  source "$ROOT_DIR/.env"
  set +a
fi

if [[ -n "$EXPLICIT_SITE_URL" ]]; then
  SITE_URL="$EXPLICIT_SITE_URL"
fi
if [[ -n "$EXPLICIT_TOCHKA_MODE" ]]; then
  WEBSTORE_TOCHKA_MODE="$EXPLICIT_TOCHKA_MODE"
fi
if [[ -n "$EXPLICIT_WP_DEBUG" ]]; then
  WP_DEBUG="$EXPLICIT_WP_DEBUG"
fi

export SITE_URL="${SITE_URL:-http://${HOST}:${PORT}}"
export WEBSTORE_TOCHKA_MODE="${WEBSTORE_TOCHKA_MODE:-sandbox}"
export WP_DEBUG="${WP_DEBUG:-true}"

mkdir -p "$LOCAL_WP_DIR" "$CACHE_DIR"

# 1. Download WordPress 6.7.2 if not present
if [[ ! -f "$WP_DIR/wp-load.php" ]]; then
  echo "==> Downloading WordPress ${WP_VERSION}..."
  if [[ ! -f "$CACHE_DIR/wordpress-${WP_VERSION}.tar.gz" ]]; then
    curl -fsSL "$WP_TARBALL_URL" -o "$CACHE_DIR/wordpress-${WP_VERSION}.tar.gz"
  fi
  tar -xzf "$CACHE_DIR/wordpress-${WP_VERSION}.tar.gz" -C "$LOCAL_WP_DIR"
fi

# 2. Download & install official sqlite-database-integration drop-in
SQLITE_PLUGIN_DIR="$WP_DIR/wp-content/plugins/sqlite-database-integration"
if [[ ! -d "$SQLITE_PLUGIN_DIR" ]]; then
  echo "==> Downloading official sqlite-database-integration plugin..."
  if [[ ! -f "$CACHE_DIR/sqlite-database-integration.zip" ]]; then
    curl -fsSL "$SQLITE_PLUGIN_URL" -o "$CACHE_DIR/sqlite-database-integration.zip"
  fi
  php -r '
    $zip = new ZipArchive();
    if ($zip->open($argv[1]) !== true) { fwrite(STDERR, "Failed to open zip\n"); exit(1); }
    $zip->extractTo($argv[2]);
    $zip->close();
  ' "$CACHE_DIR/sqlite-database-integration.zip" "$WP_DIR/wp-content/plugins"
fi

if [[ ! -f "$WP_DIR/wp-content/db.php" ]]; then
  echo "==> Installing SQLite db.php drop-in..."
  php -r '
    $tpl = file_get_contents($argv[1]);
    $tpl = str_replace("{SQLITE_IMPLEMENTATION_FOLDER_PATH}", $argv[2], $tpl);
    $tpl = str_replace("{SQLITE_PLUGIN}", "sqlite-database-integration/load.php", $tpl);
    file_put_contents($argv[3], $tpl);
  ' "$SQLITE_PLUGIN_DIR/db.copy" "$SQLITE_PLUGIN_DIR" "$WP_DIR/wp-content/db.php"
fi

# 3. Prepare SQLite database directory with HTTP deny rule
mkdir -p "$WP_DIR/wp-content/database" "$WP_DIR/wp-content/uploads"
cat > "$WP_DIR/wp-content/database/.htaccess" <<'EOF'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
EOF

# 4. Symlink our repo wp-content addons & theme into .local-wp/wordpress/wp-content/
echo "==> Symlinking webstore mu-plugins, plugins, and theme..."
rm -rf "$WP_DIR/wp-content/mu-plugins"
ln -s "$ROOT_DIR/wp-content/mu-plugins" "$WP_DIR/wp-content/mu-plugins"

for plugin in webstore-core webstore-tochka-pay; do
  rm -rf "$WP_DIR/wp-content/plugins/$plugin"
  ln -s "$ROOT_DIR/wp-content/plugins/$plugin" "$WP_DIR/wp-content/plugins/$plugin"
done

if [[ -d "$ROOT_DIR/wp-content/themes/webstore-atelier" ]]; then
  rm -rf "$WP_DIR/wp-content/themes/webstore-atelier"
  ln -s "$ROOT_DIR/wp-content/themes/webstore-atelier" "$WP_DIR/wp-content/themes/webstore-atelier"
fi

# 5. Generate/refresh wp-config.php reading environment variables (preserving existing auth salts)
echo "==> Generating wp-config.php (SQLite + reverse-proxy HTTPS + env-driven Tochka config)..."
AUTH_SALTS="$(php -r '
  $keys = ["AUTH_KEY","SECURE_AUTH_KEY","LOGGED_IN_KEY","NONCE_KEY","AUTH_SALT","SECURE_AUTH_SALT","LOGGED_IN_SALT","NONCE_SALT"];
  $existing = (isset($argv[1]) && is_file($argv[1])) ? (string) file_get_contents($argv[1]) : "";
  foreach ($keys as $k) {
    if ($existing !== "" && preg_match("/define\(\x27" . preg_quote($k, "/") . "\x27,\s*\x27([^\x27]+)\x27\);/", $existing, $m)) {
      echo "define(\x27" . $k . "\x27, \x27" . $m[1] . "\x27);\n";
    } else {
      echo "define(\x27" . $k . "\x27, \x27" . bin2hex(random_bytes(32)) . "\x27);\n";
    }
  }
' "$WP_DIR/wp-config.php")"

DEFAULT_SITE_URL_PHP="$(php -r 'echo var_export(rtrim($argv[1], "/"), true);' "$SITE_URL")"

cat > "$WP_DIR/wp-config.php" <<EOF
<?php
define('DB_NAME', 'webstore_sqlite');
define('DB_USER', 'sqlite');
define('DB_PASSWORD', '');
define('DB_HOST', 'localhost');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

define('DB_DIR', __DIR__ . '/wp-content/database/');
define('DB_FILE', '.ht.sqlite');

\$table_prefix = 'wp_';

// Reverse-proxy HTTPS normalization (Caddy / Python TLS proxy / Nginx) before wp-settings.php loads
\$ws_forwarded_proto = isset(\$_SERVER['HTTP_X_FORWARDED_PROTO'])
    ? strtolower(trim(explode(',', (string) \$_SERVER['HTTP_X_FORWARDED_PROTO'])[0]))
    : '';
\$ws_forwarded_ssl = isset(\$_SERVER['HTTP_X_FORWARDED_SSL'])
    ? strtolower(trim((string) \$_SERVER['HTTP_X_FORWARDED_SSL']))
    : '';
if (\$ws_forwarded_proto === 'https' || \$ws_forwarded_ssl === 'on' || \$ws_forwarded_ssl === '1') {
    \$_SERVER['HTTPS'] = 'on';
    \$_SERVER['SERVER_PORT'] = 443;
}

\$ws_env = static function (string \$key, string \$default = ''): string {
    \$v = getenv(\$key);
    return (\$v !== false && \$v !== '') ? (string) \$v : \$default;
};

\$ws_site_url = rtrim(\$ws_env('SITE_URL', ${DEFAULT_SITE_URL_PHP}), '/');
define('WP_SITEURL', \$ws_site_url);
define('WP_HOME', \$ws_site_url);
if (stripos(\$ws_site_url, 'https://') === 0) {
    define('FORCE_SSL_ADMIN', true);
}
define('WP_DEBUG', filter_var(\$ws_env('WP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN));
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('WP_AUTO_UPDATE_CORE', false);
define('DISABLE_WP_CRON', true);

// Tochka Bank Acquiring v1.0 configuration (defaults to local sandbox mode)
define('WEBSTORE_TOCHKA_MODE', \$ws_env('WEBSTORE_TOCHKA_MODE', 'sandbox'));
define('TOCHKA_API_BASE_URL', \$ws_env('TOCHKA_API_BASE_URL', 'https://enter.tochka.com/uapi/acquiring/v1.0'));
define('TOCHKA_JWT_TOKEN', \$ws_env('TOCHKA_JWT_TOKEN', ''));
define('TOCHKA_CUSTOMER_CODE', \$ws_env('TOCHKA_CUSTOMER_CODE', '300000092'));
define('TOCHKA_MERCHANT_ID', \$ws_env('TOCHKA_MERCHANT_ID', ''));
define('TOCHKA_WEBHOOK_PUBLIC_KEY', \$ws_env('TOCHKA_WEBHOOK_PUBLIC_KEY', ''));
define('TOCHKA_TAX_SYSTEM', \$ws_env('TOCHKA_TAX_SYSTEM', 'usn_income'));
define('TOCHKA_VAT_TYPE', \$ws_env('TOCHKA_VAT_TYPE', 'none'));
define('TOCHKA_SUPPLIER_NAME', \$ws_env('TOCHKA_SUPPLIER_NAME', 'Atelier Webstore'));
define('TOCHKA_SUPPLIER_PHONE', \$ws_env('TOCHKA_SUPPLIER_PHONE', '+79990000000'));

${AUTH_SALTS}

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}
require_once ABSPATH . 'wp-settings.php';
EOF

# 6. Auto-initialize WordPress, activate plugins/theme, create pages, and seed catalog
echo "==> Bootstrapping WordPress + SQLite schema + editorial catalog..."
if [[ -n "$RESEED_FLAG" ]]; then
  php "$ROOT_DIR/scripts/bootstrap-wp.php" "$WP_DIR" --reseed
else
  php "$ROOT_DIR/scripts/bootstrap-wp.php" "$WP_DIR"
fi

if [[ "$START_SERVER" -eq 0 ]]; then
  echo "==> Setup complete (--no-server). Run ./scripts/setup-local.sh to start the server."
  exit 0
fi

echo "==> Starting local WordPress + SQLite server at ${SITE_URL} (mode=${WEBSTORE_TOCHKA_MODE})"
echo "    Press Ctrl+C to stop."
exec php -S "${HOST}:${PORT}" -t "$WP_DIR" "$ROOT_DIR/scripts/wp-router.php"
