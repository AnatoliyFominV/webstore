---
name: ci-cd-vps
description: "Gate PR merges on GitHub Actions CI + Playwright E2E, merge approved PRs, and deploy/rollback the WordPress + SQLite bundle on the VPS. Use when merging reviewed PRs, editing .github/workflows/, or troubleshooting VPS deployment."
---

# CI/CD & VPS Deployment Gate

Enforce tested merges to `main` and zero-data-loss deployments to the VPS.

## 1. Pre-Merge Gate (`architect`)

Before merging any Pull Request `<PR>`:
1. **Review Verdict**: Confirm `REVIEW VERDICT: APPROVED` from `architect` (and from `designer` whenever `needs:design-review` or `wp-content/themes/` is touched).
2. **GitHub Actions CI**: Wait until all checks pass on the PR:
   ```bash
   gh pr checks <PR> --watch
   ```
   (`CI — Lint, SQLite & Payment Tests` runs PHP 8.3 syntax lint, SQLite & Tochka RS256 unit/integration tests, Playwright E2E storefront tests, and secret/SQLite hygiene checks.)
3. **Merge & Clean Branch**:
   ```bash
   gh pr merge <PR> --squash --delete-branch
   ```
   Confirm the linked GitHub Issue `#<N>` auto-closed (`Closes #<N>`), and terminate the ticket's ephemeral coder worker so its context is discarded.

## 2. Automated CD to VPS (`.github/workflows/deploy.yml`)

Every push/merge to `main` (or `gh workflow run deploy.yml`) executes two stages:
1. **`build-bundle`**: Runs `./scripts/run-tests.sh`, packages WordPress `6.7.2` + `sqlite-database-integration` (`db.php`) + custom `wp-content/{themes,plugins,mu-plugins}` + `.htaccess` DB deny rules into `webstore-release.tar.gz`.
2. **`deploy-ssh`** *(active when repo secrets `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_PATH` are set; use non-standard `DEPLOY_PORT` e.g. `2222` on RU VPS hosts per `docs/RU_HOSTING_OPTIONS.md`)*:
   - Takes an atomic hot SQLite backup on the VPS via `SQLite3::exec("VACUUM INTO '$DEPLOY_PATH/backups/pre-deploy-<timestamp>.sqlite'")` and snapshots current code to `$DEPLOY_PATH/backups/prev-code/`.
   - Syncs release via `rsync -az --delete` while **strictly excluding** `wp-config.php`, `.env`, `wp-content/database/`, `wp-content/uploads/`, and `backups/`.
   - Verifies `${SITE_URL}/wp-json/webstore/v1/health` returns `"status":"ok"`.
   - **Auto-Rollback**: If the post-deploy healthcheck fails, restores `$DEPLOY_PATH/backups/prev-code/` immediately and fails the workflow run loudly.

## 3. Monitoring & Manual Rollback Commands

- **Watch live deploy**:
  ```bash
  RUN_ID=$(gh run list --workflow=deploy.yml --branch main --limit 1 --json databaseId --jq '.[0].databaseId')
  gh run watch "$RUN_ID" --exit-status
  ```
- **Sync workflow mirrors**: Whenever `.github/workflows/*.yml` changes, keep `ci/workflows/*.yml` identical (`cp .github/workflows/*.yml ci/workflows/`).
- **Hand off**: Once `deploy.yml` finishes green, notify `seo` / `ceo` to run `post-deploy-check` against `SITE_URL` (or reseeded local staging `http://127.0.0.1:8081` if `DEPLOY_HOST` is not yet configured).
