# Atelier Webstore — WordPress + SQLite (LightSQL) + Tochka Bank

Minimalist editorial clothing webstore built on **WordPress 6.x + SQLite 3 (`sqlite-database-integration`) + modular store addons + Tochka Bank Internet Acquiring & SBP payments**.

## Architecture & Documentation
- [Architecture Overview](docs/ARCHITECTURE.md)
- [SQLite ("LightSQL") Schema & Operations](docs/DATABASE_SQLITE.md)
- [Tochka Bank Payment Integration (Acquiring v1.0, 54-FZ, RS256 Webhooks)](docs/TOCHKA_BANK_PAYMENT.md)
- [Makie Clothier Reference Analysis](analysis/README.md)
- [Continuous Sprint Board](docs/SPRINT_BOARD.md)

## Quick Start (Local Development)
```bash
# 1. Bootstrap local WordPress + SQLite + seed catalog
./scripts/setup-local.sh

# 2. Run test suite
./scripts/run-tests.sh
```

## CI/CD (GitHub Actions)
- **CI (`ci/workflows/ci.yml`):** Runs on every PR and push to `main` — PHP 8.3 lint, SQLite & Tochka payment tests, and secret hygiene checks.
- **CD (`ci/workflows/deploy.yml`):** Builds a self-contained WordPress + SQLite + custom `wp-content` release artifact on `main` pushes and deploys via SSH/rsync (preserving live `.ht.sqlite` & `uploads/` after taking an automatic `VACUUM INTO` hot SQLite backup).
  - Because the current OAuth token lacks the `workflow` scope, activate GitHub Actions on the host with:
    ```bash
    gh auth refresh -s workflow
    ./scripts/install-workflows.sh
    git add .github/workflows && git commit -m "Enable GitHub Actions CI/CD" && git push origin main
    ```
  - Configure repository secrets `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_PATH`, and optionally `DEPLOY_PORT` and `SITE_URL` to enable live SSH deploys.
