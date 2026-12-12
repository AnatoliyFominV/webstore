#!/usr/bin/env bash
set -euo pipefail

# Activates GitHub Actions CI/CD workflows once your GitHub token has the `workflow` scope.
# Run on host: gh auth refresh -s workflow && ./scripts/install-workflows.sh
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
mkdir -p "$ROOT_DIR/.github/workflows"
cp "$ROOT_DIR/ci/workflows/ci.yml" "$ROOT_DIR/.github/workflows/ci.yml"
cp "$ROOT_DIR/ci/workflows/deploy.yml" "$ROOT_DIR/.github/workflows/deploy.yml"
echo "Copied CI/CD workflows to .github/workflows/."
echo "Next: git add .github/workflows && git commit -m 'Enable GitHub Actions CI/CD workflows' && git push origin main"
