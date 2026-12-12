#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.local/bin:$PATH"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

RUN_E2E="${RUN_E2E:-0}"
WEBSTORE_URL="${WEBSTORE_URL:-http://127.0.0.1:8080}"
SCREENSHOTS_DIR=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --e2e)
      RUN_E2E=1
      shift
      ;;
    --url)
      WEBSTORE_URL="$2"
      shift 2
      ;;
    --screenshots-dir)
      SCREENSHOTS_DIR="$2"
      shift 2
      ;;
    *)
      echo "Unknown argument: $1" >&2
      echo "Usage: $0 [--e2e] [--url http://127.0.0.1:8080] [--screenshots-dir /path]" >&2
      exit 2
      ;;
  esac
done

echo "==> [1/4] PHP Syntax Lint"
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

echo "==> [2/4] PHP Unit / Integration Tests"
test_scripts=(tests/test_*.php tests/*Test.php)
if [ "${#test_scripts[@]}" -gt 0 ]; then
  php_failures=0
  for t in "${test_scripts[@]}"; do
    echo "    Running $t"
    if [ "$RUN_E2E" = "1" ]; then
      if ! WEBSTORE_TEST_URL="$WEBSTORE_URL" php "$t"; then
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

echo "==> [3/4] Architecture & Static Hygiene Checks"
for doc in docs/ARCHITECTURE.md docs/DATABASE_SQLITE.md docs/TOCHKA_BANK_PAYMENT.md; do
  test -f "$doc" || { echo "Missing required doc: $doc" >&2; exit 1; }
done
if find . -maxdepth 4 \( -name "*.sqlite" -o -name "*.sqlite-wal" \) -not -path "./.local-wp/*" | grep -q .; then
  echo "ERROR: Stray SQLite database file detected inside repository!" >&2
  exit 1
fi
echo "    Docs and repository hygiene OK."

echo "==> [4/4] Playwright E2E Storefront Suite"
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
  "$PW_PY" tests/e2e_storefront.py "${e2e_args[@]}"
else
  echo "    Skipped (pass --e2e or RUN_E2E=1 when local store is running at $WEBSTORE_URL)."
fi

echo "All checks passed."
