#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.local/bin:$PATH"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

RUN_E2E="${RUN_E2E:-0}"
WEBSTORE_URL="${WEBSTORE_URL:-http://127.0.0.1:8080}"
SCREENSHOTS_DIR=""
INSECURE="${WEBSTORE_INSECURE:-0}"
TMP_CA_BUNDLE=""

cleanup() {
  if [ -n "$TMP_CA_BUNDLE" ] && [ -f "$TMP_CA_BUNDLE" ]; then
    rm -f "$TMP_CA_BUNDLE"
  fi
}
trap cleanup EXIT

usage() {
  echo "Usage: $0 [--e2e] [--url http://127.0.0.1:8080] [--screenshots-dir /path] [--insecure]" >&2
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --e2e)
      RUN_E2E=1
      shift
      ;;
    --url)
      if [[ $# -lt 2 || -z "${2:-}" ]]; then
        echo "ERROR: --url requires a value" >&2
        usage
        exit 2
      fi
      WEBSTORE_URL="$2"
      shift 2
      ;;
    --screenshots-dir)
      if [[ $# -lt 2 || -z "${2:-}" ]]; then
        echo "ERROR: --screenshots-dir requires a value" >&2
        usage
        exit 2
      fi
      SCREENSHOTS_DIR="$2"
      shift 2
      ;;
    --insecure)
      INSECURE=1
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown argument: $1" >&2
      usage
      exit 2
      ;;
  esac
done

echo "==> [1/5] PHP Syntax Lint"
shopt -s globstar nullglob
php_files=(wp-content/**/*.php tests/**/*.php)
if [ "${#php_files[@]}" -gt 0 ]; then
  for f in "${php_files[@]}"; do
    php -l "$f" >/dev/null
  done
  echo "    Linted ${#php_files[@]} PHP file(s) successfully."
else
  echo "    No PHP files present yet."
fi

echo "==> [2/5] PHP Unit / Integration Tests"
test_scripts=(tests/test_*.php tests/*Test.php)
if [ "${#test_scripts[@]}" -gt 0 ]; then
  php_failures=0
  php_live_mode="$RUN_E2E"
  php_extra_args=()

  if [ "$RUN_E2E" = "1" ] && [ "$INSECURE" = "1" ] && [[ "$WEBSTORE_URL" == https://* ]]; then
    TMP_CA_BUNDLE="$(mktemp)"
    read -r target_host target_port < <(python3 - "$WEBSTORE_URL" <<'PY'
import sys, urllib.parse
u = urllib.parse.urlsplit(sys.argv[1])
print(u.hostname or "", u.port or 443)
PY
)
    if [[ "$target_host" == "127.0.0.1" || "$target_host" == "localhost" ]] && [ -f "$ROOT_DIR/.local-wp/tls/localhost.crt" ]; then
      cat "$ROOT_DIR/.local-wp/tls/localhost.crt" >> "$TMP_CA_BUNDLE"
      printf "\n" >> "$TMP_CA_BUNDLE"
    fi
    if [ -n "$target_host" ] && command -v openssl >/dev/null 2>&1; then
      openssl s_client -showcerts -servername "$target_host" -connect "${target_host}:${target_port}" </dev/null 2>/dev/null \
        | awk '/BEGIN CERTIFICATE/,/END CERTIFICATE/{print}' >> "$TMP_CA_BUNDLE" || true
    fi
    if [ -s "$TMP_CA_BUNDLE" ] && curl -fsS --cacert "$TMP_CA_BUNDLE" --max-time 5 "${WEBSTORE_URL%/}/wp-json/webstore/v1/health" >/dev/null 2>&1; then
      php_extra_args=(-d "curl.cainfo=$TMP_CA_BUNDLE")
    else
      echo "    Note: --insecure target uses an untrusted intermediate/root CA for PHP libcurl; running PHP unit tests offline (live HTTPS checks run in Playwright E2E)."
      php_live_mode="0"
    fi
  fi

  for t in "${test_scripts[@]}"; do
    echo "    Running $t"
    if [ "$php_live_mode" = "1" ]; then
      if ! WEBSTORE_TEST_URL="$WEBSTORE_URL" php "${php_extra_args[@]}" "$t"; then
        php_failures=$((php_failures + 1))
      fi
    else
      if ! php "$t"; then
        php_failures=$((php_failures + 1))
      fi
    fi
  done
  if [ "$php_failures" -gt 0 ]; then
    echo "ERROR: ${php_failures} PHP test suite(s) failed." >&2
    exit 1
  fi
else
  echo "    No PHP test scripts present yet."
fi

echo "==> [3/5] Local HTTPS Proxy & RU VPS Bootstrap Tests"
if [ -f "tests/test_local_https_proxy.py" ]; then
  echo "    Running tests/test_local_https_proxy.py"
  env -u SITE_URL -u WP_DEBUG -u TOCHKA_MERCHANT_ID -u WEBSTORE_TOCHKA_MODE python3 tests/test_local_https_proxy.py
else
  echo "ERROR: Missing tests/test_local_https_proxy.py" >&2
  exit 1
fi
if [ -f "tests/test_vps_bootstrap.sh" ]; then
  echo "    Running tests/test_vps_bootstrap.sh"
  env -u SITE_URL -u WP_DEBUG -u TOCHKA_MERCHANT_ID -u WEBSTORE_TOCHKA_MODE bash tests/test_vps_bootstrap.sh
else
  echo "ERROR: Missing tests/test_vps_bootstrap.sh" >&2
  exit 1
fi

echo "==> [4/5] Architecture & Static Hygiene Checks"
for doc in docs/ARCHITECTURE.md docs/DATABASE_SQLITE.md docs/TOCHKA_BANK_PAYMENT.md; do
  test -f "$doc" || { echo "Missing required doc: $doc" >&2; exit 1; }
done
if find . -maxdepth 4 \( -name "*.sqlite" -o -name "*.sqlite-wal" \) -not -path "./.local-wp/*" | grep -q .; then
  echo "ERROR: Stray SQLite database file detected inside repository!" >&2
  exit 1
fi
echo "    Docs and repository hygiene OK."

echo "==> [5/5] Playwright E2E Storefront Suite"
if [ "$RUN_E2E" = "1" ]; then
  export LD_LIBRARY_PATH="$HOME/.local/sysroot/usr/lib/x86_64-linux-gnu:$HOME/.local/sysroot/lib/x86_64-linux-gnu:${LD_LIBRARY_PATH:-}"
  PW_PY="${PW_PY:-$HOME/.local/share/webstore-playwright/.venv/bin/python}"
  if [ ! -x "$PW_PY" ] && command -v python3 >/dev/null 2>&1; then
    PW_PY="$(command -v python3)"
  fi
  if [ ! -x "$PW_PY" ]; then
    echo "ERROR: Python/Playwright runtime not found (checked PW_PY and python3)" >&2
    exit 1
  fi
  e2e_args=(--url "$WEBSTORE_URL")
  if [ -n "$SCREENSHOTS_DIR" ]; then
    e2e_args+=(--screenshots-dir "$SCREENSHOTS_DIR")
  fi
  if [ "$INSECURE" = "1" ]; then
    e2e_args+=(--insecure)
  fi
  "$PW_PY" tests/e2e_storefront.py "${e2e_args[@]}"
else
  echo "    Skipped (pass --e2e or RUN_E2E=1 when local store is running at $WEBSTORE_URL)."
fi

echo "All checks passed."
