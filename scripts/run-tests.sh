#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.local/bin:$PATH"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

echo "==> [1/3] PHP Syntax Lint"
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

echo "==> [2/3] PHP Unit / Integration Tests"
test_scripts=(tests/test_*.php tests/*Test.php)
if [ "${#test_scripts[@]}" -gt 0 ]; then
  for t in "${test_scripts[@]}"; do
    echo "    Running $t"
    php "$t"
  done
else
  echo "    No PHP test scripts present yet."
fi

echo "==> [3/3] Checking Architecture & Required Config"
for doc in docs/ARCHITECTURE.md docs/DATABASE_SQLITE.md docs/TOCHKA_BANK_PAYMENT.md; do
  test -f "$doc" || { echo "Missing required doc: $doc"; exit 1; }
done
echo "All checks passed."
