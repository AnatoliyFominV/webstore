#!/usr/bin/env bash
set -euo pipefail

export LD_LIBRARY_PATH="$HOME/.local/sysroot/usr/lib/x86_64-linux-gnu:$HOME/.local/sysroot/lib/x86_64-linux-gnu:${LD_LIBRARY_PATH:-}"
PW_PY="$HOME/.local/share/webstore-playwright/.venv/bin/python"
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ ! -x "$PW_PY" ]; then
  echo "Playwright venv not found at $PW_PY" >&2
  exit 1
fi

exec "$PW_PY" "$ROOT_DIR/scripts/screenshot.py" "$@"
