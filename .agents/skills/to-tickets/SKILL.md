---
name: to-tickets
description: "Break a Spec GitHub Issue into scoped, dependency-ordered GitHub sub-issues with ADR links, role labels (role:front, role:back), allowed file scopes, and test seams. Use when architect decomposes a spec into developer tickets."
---

# To Tickets (Scoped Per-Agent GitHub Issues)

Decompose a Spec Issue into **ephemeral-agent-sized GitHub tickets**, each executable in a single fresh context window on its own git branch.

## Process

1. **Read inputs**: Fetch the parent Spec Issue via `gh issue view <spec_N>`, read `GLOSSARY.md`, `docs/adr/`, and `docs/agents/issue-tracker.md`.
2. **Enforce ADR first**: Read `domain-modeling`. If the spec touches SQLite schema, REST contracts, payment/54-FZ, SEO routing, or CI/CD, commit `docs/adr/NNNN-*.md` on `main` (or an arch-docs PR) first so every ticket can link an authoritative ADR file.
3. **Slice for fresh per-ticket coders**:
   - **One role per ticket**: Separate `role:back` (`wp-content/plugins/`, `wp-content/mu-plugins/`, `scripts/bootstrap-wp.php`, `tests/test_*.php`) from `role:front` (`wp-content/themes/webstore-atelier/`, `tests/e2e_storefront.py`) whenever parallel coders would otherwise touch the same files, declaring blocking edges (`front` blocked by `back` API ticket when coupled).
   - Add label `needs:design-review` to every ticket that alters storefront templates, CSS, or visual states.
   - Add label `ready-for-agent` to every executable ticket.
   - Size each ticket so one fresh agent can finish TDD + PR in a single turn sequence without context bloat.
4. **Publish tickets in dependency order (blockers first)** using `gh issue create` (see `docs/agents/issue-tracker.md` for sub-issue and `--add-blocked-by` commands):

```markdown
Part of #<spec_number>

## What to Build
<End-to-end behaviour delivered by this ticket>

## Architecture & Context Pointers
- **ADR(s):** `docs/adr/NNNN-slug.md` (or `docs/ARCHITECTURE.md`)
- **Glossary:** `GLOSSARY.md`
- **Allowed Scope (edit only here):** `<explicit directories/files>`
- **Out of Scope (do not touch):** `<sibling role directories/unrelated modules>`

## Pre-Agreed Test Seams (for `tdd`)
- <Exact PHP test file or REST/Playwright seam to write RED test against first>

## Acceptance Criteria
- [ ] Criterion 1
- [ ] Criterion 2
- [ ] `./scripts/run-tests.sh` passes (`--e2e` required for UI/HTTP changes)

## Blocked By
- None (can start immediately)  <!-- or: #<blocker_number> -->
```

5. **Remove `needs:arch` from parent spec** (`gh issue edit <spec_N> --remove-label "needs:arch"`) once all child tickets and blocking edges are published.
