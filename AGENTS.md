# Atelier Webstore — Agent Pointers

Keep context lean: read **only** your assigned role file and the context pointers referenced by your current GitHub Issue.

## Universal Pipeline Rules
1. **GitHub Issues First**: No code branch or PR without a GitHub Issue (`docs/agents/issue-tracker.md`).
2. **ADRs First**: Record schema, API, payment/54-FZ, SEO routing, or CI/CD decisions in `docs/adr/` before cutting tickets (`docs/agents/domain.md`, `GLOSSARY.md`).
3. **One Ticket = One Fresh Agent & Branch**: Implement on `issue-<N>-<slug>` inside the ticket's Allowed Scope using `implement` + `tdd`; open a PR (`Closes #<N>`) and never self-review or self-merge.
4. **Dual Review & CI Gate**: Merge only after fresh-context `code-review` (`architect` + `designer` on UI) AND green GitHub Actions CI + Playwright E2E (`ci-cd-vps`).
5. **Live Verification**: Every merge/deploy ends with `post-deploy-check` on the VPS (`SITE_URL`) or reseeded staging (`:8081`).

## Navigation Pointers
- **Swarm Pipeline & Spawn Protocol**: `docs/agents/PIPELINE.md`
- **GitHub Issue & PR Commands**: `docs/agents/issue-tracker.md`
- **Domain Glossary & ADR Rules**: `docs/agents/domain.md` (`GLOSSARY.md`, `docs/adr/`)
- **Role Briefs (load ONLY your own role)**:
  - `seo` -> `docs/agents/roles/seo.md`
  - `architect` -> `docs/agents/roles/architect.md`
  - `designer` -> `docs/agents/roles/designer.md`
  - `front` (`front-<issue>`) -> `docs/agents/roles/front.md`
  - `back` (`back-<issue>`) -> `docs/agents/roles/back.md`
  - `ceo` -> `docs/agents/roles/ceo.md`
