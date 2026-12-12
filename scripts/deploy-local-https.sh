#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.local/bin:$PATH"

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOCAL_WP_DIR="$ROOT_DIR/.local-wp"
WP_DIR="$LOCAL_WP_DIR/wordpress"
RUN_DIR="$LOCAL_WP_DIR/run"
TLS_DIR="$LOCAL_WP_DIR/tls"
COMPOSE_FILE="$ROOT_DIR/docker-compose.local.yml"

MODE="auto"
HTTPS_PORT="${LOCAL_HTTPS_PORT:-8443}"
BACKEND_PORT="${LOCAL_BACKEND_PORT:-8444}"
BACKEND_PORT_EXPLICIT=0
DAEMON=0
ACTION="start"
RESEED=0

usage() {
  cat <<'EOF'
Usage: ./scripts/deploy-local-https.sh [options]

Options:
  --mode auto|docker|native   Deployment mode (default: auto)
  --port <PORT>               Local HTTPS port (default: 8443)
  --backend-port <PORT>       Internal PHP backend port (default: 8444)
  --daemon                    Start in background, wait for healthcheck, and return
  --stop                      Stop running local HTTPS stack (preserves .ht.sqlite & uploads)
  --status                    Check stack status and HTTPS health endpoint
  --reseed                    Reseed WordPress catalog & studio artwork
  -h, --help                  Show this help message
EOF
}

require_option_value() {
  local opt="$1"
  if [[ $# -lt 2 || -z "$2" || "$2" == --* ]]; then
    echo "ERROR: Option '${opt}' requires a value." >&2
    usage >&2
    exit 2
  fi
}

validate_port() {
  local name="$1"
  local value="$2"
  if [[ ! "$value" =~ ^[0-9]+$ ]]; then
    echo "ERROR: Invalid ${name} '${value}' (must match ^[0-9]+$ in range 1024..65535)." >&2
    exit 2
  fi
  if (( 10#$value < 1024 || 10#$value > 65535 )); then
    echo "ERROR: Invalid ${name} '${value}' (must be in range 1024..65535)." >&2
    exit 2
  fi
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --mode)
      require_option_value "$1" "${2:-}"
      MODE="$2"
      shift 2
      ;;
    --port)
      require_option_value "$1" "${2:-}"
      HTTPS_PORT="$2"
      shift 2
      ;;
    --backend-port)
      require_option_value "$1" "${2:-}"
      BACKEND_PORT="$2"
      BACKEND_PORT_EXPLICIT=1
      shift 2
      ;;
    --daemon)
      DAEMON=1
      shift
      ;;
    --stop)
      ACTION="stop"
      shift
      ;;
    --status)
      ACTION="status"
      shift
      ;;
    --reseed)
      RESEED=1
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown option: $1" >&2
      usage >&2
      exit 2
      ;;
  esac
done

case "$MODE" in
  auto|docker|native) ;;
  *)
    echo "Invalid --mode '$MODE' (expected auto, docker, or native)" >&2
    exit 2
    ;;
esac

validate_port "--port" "$HTTPS_PORT"
HTTPS_PORT=$((10#$HTTPS_PORT))
validate_port "--backend-port" "$BACKEND_PORT"
BACKEND_PORT=$((10#$BACKEND_PORT))

if [[ "$BACKEND_PORT_EXPLICIT" -eq 0 && "$HTTPS_PORT" == "$BACKEND_PORT" ]]; then
  if (( HTTPS_PORT < 65535 )); then
    BACKEND_PORT=$((HTTPS_PORT + 1))
  else
    BACKEND_PORT=$((HTTPS_PORT - 1))
  fi
fi

if [[ "$HTTPS_PORT" == "$BACKEND_PORT" ]]; then
  echo "ERROR: --port and --backend-port must differ (both are ${HTTPS_PORT})." >&2
  exit 2
fi

docker_available() {
  command -v docker >/dev/null 2>&1 \
    && docker compose version >/dev/null 2>&1 \
    && docker info >/dev/null 2>&1
}

pid_alive() {
  local pid_file="$1"
  if [[ -f "$pid_file" ]]; then
    local pid
    pid="$(cat "$pid_file" 2>/dev/null || true)"
    if [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null; then
      return 0
    fi
  fi
  return 1
}

native_has_running_pids() {
  pid_alive "$RUN_DIR/proxy.pid" || pid_alive "$RUN_DIR/php.pid"
}

resolve_mode() {
  if [[ "$MODE" != "auto" ]]; then
    if [[ "$MODE" == "docker" ]] && ! docker_available; then
      echo "ERROR: Docker + docker compose daemon is not reachable. Re-run with --mode native or --mode auto." >&2
      exit 1
    fi
    echo "$MODE"
    return
  fi

  if [[ "$ACTION" == "stop" || "$ACTION" == "status" ]]; then
    if native_has_running_pids || [[ -f "$RUN_DIR/state.env" ]]; then
      echo "native"
      return
    fi
  fi

  if docker_available; then
    echo "docker"
  else
    echo "native"
  fi
}

stop_pid_file() {
  local label="$1"
  local pid_file="$2"
  if [[ ! -f "$pid_file" ]]; then
    return 0
  fi
  local pid
  pid="$(cat "$pid_file" 2>/dev/null || true)"
  if [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null; then
    echo "==> Stopping ${label} (PID ${pid})..."
    kill "$pid" 2>/dev/null || true
    for _ in $(seq 1 30); do
      if ! kill -0 "$pid" 2>/dev/null; then
        break
      fi
      sleep 0.1
    done
    if kill -0 "$pid" 2>/dev/null; then
      kill -9 "$pid" 2>/dev/null || true
    fi
  fi
  rm -f "$pid_file"
}

wait_for_https_health() {
  local url="https://127.0.0.1:${HTTPS_PORT}/wp-json/webstore/v1/health"
  local check_native_pids="${1:-0}"
  local attempts=60
  local body=""

  for _ in $(seq 1 "$attempts"); do
    if [[ "$check_native_pids" == "1" ]]; then
      if ! pid_alive "$RUN_DIR/php.pid" || ! pid_alive "$RUN_DIR/proxy.pid"; then
        echo "ERROR: Native HTTPS stack process exited unexpectedly." >&2
        echo "--- php.log ---" >&2
        tail -n 40 "$RUN_DIR/php.log" >&2 || true
        echo "--- proxy.log ---" >&2
        tail -n 40 "$RUN_DIR/proxy.log" >&2 || true
        return 1
      fi
    fi

    if body="$(curl -kfsS --max-time 2 "$url" 2>/dev/null)"; then
      if echo "$body" | grep -q '"status":"ok"'; then
        return 0
      fi
    fi
    sleep 0.5
  done

  echo "ERROR: Timed out waiting for HTTPS healthcheck at ${url}" >&2
  if [[ "$check_native_pids" == "1" ]]; then
    echo "--- php.log ---" >&2
    tail -n 40 "$RUN_DIR/php.log" >&2 || true
    echo "--- proxy.log ---" >&2
    tail -n 40 "$RUN_DIR/proxy.log" >&2 || true
  fi
  return 1
}

stop_native() {
  stop_pid_file "HTTPS proxy" "$RUN_DIR/proxy.pid"
  stop_pid_file "PHP backend" "$RUN_DIR/php.pid"
  rm -f "$RUN_DIR/state.env"
  echo "==> Native local HTTPS stack stopped (.ht.sqlite and uploads preserved)."
}

status_native() {
  local port="$HTTPS_PORT"
  if [[ -f "$RUN_DIR/state.env" ]]; then
    local saved_port
    saved_port="$(awk -F= '$1=="HTTPS_PORT"{print $2; exit}' "$RUN_DIR/state.env" 2>/dev/null || true)"
    if [[ "$saved_port" =~ ^[0-9]+$ ]] && (( 10#$saved_port >= 1024 && 10#$saved_port <= 65535 )); then
      port=$((10#$saved_port))
    fi
  fi
  local php_up="stopped"
  local proxy_up="stopped"
  pid_alive "$RUN_DIR/php.pid" && php_up="running (PID $(cat "$RUN_DIR/php.pid"))"
  pid_alive "$RUN_DIR/proxy.pid" && proxy_up="running (PID $(cat "$RUN_DIR/proxy.pid"))"

  echo "Mode:        native"
  echo "PHP backend: ${php_up}"
  echo "HTTPS proxy: ${proxy_up}"
  echo "URL:         https://127.0.0.1:${port}"

  if pid_alive "$RUN_DIR/php.pid" && pid_alive "$RUN_DIR/proxy.pid"; then
    if curl -kfsS --max-time 3 "https://127.0.0.1:${port}/wp-json/webstore/v1/health" | grep -q '"status":"ok"'; then
      echo "Health:      ok"
      return 0
    fi
    echo "Health:      unhealthy"
    return 1
  fi
  echo "Health:      stopped"
  return 1
}

launch_bg() {
  local log_file="$1"
  local pid_file="$2"
  shift 2
  if command -v setsid >/dev/null 2>&1; then
    setsid "$@" </dev/null >>"$log_file" 2>&1 &
  else
    nohup "$@" </dev/null >>"$log_file" 2>&1 &
  fi
  echo "$!" > "$pid_file"
}

start_native() {
  for bin in php python3 openssl curl; do
    if ! command -v "$bin" >/dev/null 2>&1; then
      echo "ERROR: Required tool '$bin' not found in PATH." >&2
      exit 1
    fi
  done

  mkdir -p "$RUN_DIR" "$TLS_DIR"

  # Cleanly stop any previous managed instance to avoid port conflicts
  if native_has_running_pids; then
    stop_native
  fi

  local site_url="https://127.0.0.1:${HTTPS_PORT}"
  export SITE_URL="$site_url"
  export WEBSTORE_TOCHKA_MODE="${WEBSTORE_TOCHKA_MODE:-sandbox}"
  export WP_DEBUG="${WP_DEBUG:-true}"

  local setup_args=(--no-server --port "$BACKEND_PORT")
  if [[ "$RESEED" -eq 1 ]]; then
    setup_args+=(--reseed)
  fi

  echo "==> Preparing local WordPress + SQLite runtime (SITE_URL=${SITE_URL})..."
  "$ROOT_DIR/scripts/setup-local.sh" "${setup_args[@]}"

  : > "$RUN_DIR/php.log"
  : > "$RUN_DIR/proxy.log"

  echo "==> Starting PHP 8.3 backend on http://127.0.0.1:${BACKEND_PORT}..."
  launch_bg "$RUN_DIR/php.log" "$RUN_DIR/php.pid" \
    env SITE_URL="$site_url" WEBSTORE_TOCHKA_MODE="$WEBSTORE_TOCHKA_MODE" WP_DEBUG="$WP_DEBUG" \
    php -S "127.0.0.1:${BACKEND_PORT}" -t "$WP_DIR" "$ROOT_DIR/scripts/wp-router.php"

  echo "==> Starting Python TLS reverse proxy on https://127.0.0.1:${HTTPS_PORT}..."
  launch_bg "$RUN_DIR/proxy.log" "$RUN_DIR/proxy.pid" \
    python3 "$ROOT_DIR/scripts/https-proxy.py" \
    --host 127.0.0.1 \
    --port "$HTTPS_PORT" \
    --backend-host 127.0.0.1 \
    --backend-port "$BACKEND_PORT" \
    --tls-dir "$TLS_DIR"

  cat > "$RUN_DIR/state.env" <<EOF
MODE=native
HTTPS_PORT=${HTTPS_PORT}
BACKEND_PORT=${BACKEND_PORT}
SITE_URL=${site_url}
EOF

  if ! wait_for_https_health 1; then
    stop_native
    exit 1
  fi

  echo "==> Local HTTPS stack is LIVE (mode=native):"
  echo "    URL:    ${site_url}"
  echo "    Health: ${site_url}/wp-json/webstore/v1/health"
  echo "    Logs:   ${RUN_DIR}/php.log, ${RUN_DIR}/proxy.log"

  if [[ "$DAEMON" -eq 1 ]]; then
    echo "    Stop:   ./scripts/deploy-local-https.sh --mode native --stop"
    return 0
  fi

  echo "    Press Ctrl+C to stop."
  trap 'stop_native; exit 0' INT TERM
  while pid_alive "$RUN_DIR/php.pid" && pid_alive "$RUN_DIR/proxy.pid"; do
    sleep 1
  done
  stop_native
}

start_docker() {
  local site_url="https://127.0.0.1:${HTTPS_PORT}"
  echo "==> Starting Docker Compose HTTPS stack at ${site_url}..."
  LOCAL_HTTPS_PORT="$HTTPS_PORT" \
    LOCAL_BACKEND_PORT="$BACKEND_PORT" \
    SITE_URL="$site_url" \
    docker compose -f "$COMPOSE_FILE" up --build -d

  if [[ "$RESEED" -eq 1 ]]; then
    echo "==> Reseeding catalog inside Docker app container..."
    docker compose -f "$COMPOSE_FILE" exec -T app \
      php /app/scripts/bootstrap-wp.php /app/.local-wp/wordpress --reseed
  fi

  if ! wait_for_https_health 0; then
    docker compose -f "$COMPOSE_FILE" logs --tail=50 >&2 || true
    exit 1
  fi

  echo "==> Local HTTPS stack is LIVE (mode=docker):"
  echo "    URL:    ${site_url}"
  echo "    Health: ${site_url}/wp-json/webstore/v1/health"

  if [[ "$DAEMON" -eq 1 ]]; then
    echo "    Stop:   ./scripts/deploy-local-https.sh --mode docker --stop"
    return 0
  fi

  echo "    Streaming logs (Ctrl+C stops streaming; use --stop to bring stack down)."
  exec docker compose -f "$COMPOSE_FILE" logs -f
}

stop_docker() {
  echo "==> Stopping Docker Compose HTTPS stack (preserving persistent volumes)..."
  docker compose -f "$COMPOSE_FILE" down
}

status_docker() {
  echo "Mode: docker"
  docker compose -f "$COMPOSE_FILE" ps
  if curl -kfsS --max-time 3 "https://127.0.0.1:${HTTPS_PORT}/wp-json/webstore/v1/health" | grep -q '"status":"ok"'; then
    echo "Health: ok (https://127.0.0.1:${HTTPS_PORT})"
    return 0
  fi
  echo "Health: unhealthy or stopped"
  return 1
}

EFFECTIVE_MODE="$(resolve_mode)"
if [[ "$MODE" == "auto" && "$ACTION" == "start" ]]; then
  echo "==> Auto-detected deployment mode: ${EFFECTIVE_MODE}"
fi

case "${EFFECTIVE_MODE}:${ACTION}" in
  native:start)  start_native ;;
  native:stop)   stop_native ;;
  native:status) status_native ;;
  docker:start)  start_docker ;;
  docker:stop)   stop_docker ;;
  docker:status) status_docker ;;
  *)
    echo "Unsupported combination: ${EFFECTIVE_MODE}:${ACTION}" >&2
    exit 2
    ;;
esac
