#!/usr/bin/env bash
# Usage: ./scripts/docker-sprints.sh {build|up|down|status}
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
C="docker compose -f docker-compose.sprints.yml"
case "${1:-up}" in
  build|up)
    for n in 1 2 3 4; do
      d=".docker-sprints/sprint-$n"; rm -rf "$d"; mkdir -p "$d"
      git archive "sprint-$n" | tar -x -C "$d"
      cp docker/Dockerfile "$d/Dockerfile"
    done
    if [ "$1" = build ]; then $C build; else $C up -d --build; fi
    echo "Sprint 1..4 -> http://127.0.0.1:8101 .. 8104  (SSH: ssh -L 8101:127.0.0.1:8101 -L 8102:127.0.0.1:8102 -L 8103:127.0.0.1:8103 -L 8104:127.0.0.1:8104 <host>)" ;;
  down) $C down ;;
  status) $C ps ;;
  *) echo "usage: $0 {build|up|down|status}"; exit 1 ;;
esac
