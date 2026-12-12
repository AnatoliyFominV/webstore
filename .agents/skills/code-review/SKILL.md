---
name: code-review
description: "Review a Pull Request or issue branch in fresh reviewer subagents across Standards, Spec/ADR (Architect), and Design/UX/SEO (Designer), then post the verdict to GitHub. Use when architect or designer reviews a PR before merge."
---

# Multi-Axis PR Review (Fresh Context Per Axis)

Review a PR (`gh pr view <PR>` / `git diff origin/main...HEAD`) without coder bias. Every review axis runs in a **fresh context window** (via parallel subagents or dedicated swarm reviewers `architect` + `designer`) and posts its verdict directly on the GitHub PR.

## Process

### 1. Pin PR, Issue, and Diff
- Resolve PR diff (`gh pr diff <PR>` or `git diff --merge-base origin/main`) and commit list.
- Fetch the linked GitHub Issue (`Closes #<N>`) via `gh issue view <N> --json number,title,body,labels` and extract its **Linked ADR(s)**, **Allowed Scope**, and **Acceptance Criteria**.
- Check whether `needs:design-review` is on the issue or `wp-content/themes/` is in the diff.

### 2. Run Review Axes in Fresh Contexts

#### Axis A — Standards & Security (`architect`)
Check the diff against `docs/ARCHITECTURE.md`, `docs/DATABASE_SQLITE.md`, `docs/TOCHKA_BANK_PAYMENT.md`, and the Fowler smell baseline (Mysterious Name, Duplicated Code, Feature Envy, Data Clumps, Primitive Obsession, Shotgun Surgery, Divergent Change, Speculative Generality):
- Parameterized SQL (`$wpdb->prepare()`), SQLite compatibility (no MySQL-only `LOCK TABLES` / `ON DUPLICATE KEY`), WordPress output escaping (`esc_html`, `esc_attr`, `esc_url`), RS256/kopeck integrity, and zero leaked secrets/SQLite files.
- Report hard violations vs judgement calls under 350 words.

#### Axis B — Spec, Scope & ADR Fidelity (`architect`)
Compare the diff against Issue `#<N>` and its linked `docs/adr/NNNN-*.md`:
- Missing or partial acceptance criteria.
- Scope creep or edits outside **Allowed Scope**.
- ADR contradictions or untested seams.
- Quote the issue/ADR line for every finding under 350 words.

#### Axis C — Design, Bilingual UX & Technical SEO (`designer`, required when UI/theme touched)
Check the diff + visual screenshots (`scripts/screenshot.py` / PR evidence) against `analysis/design.md`, `analysis/colors.md`, and `analysis/tokens.css`:
- Editorial calm: `#F4F4F2` warm-stone palette, `0px` corners, `1px` single hairlines (no double dividers), zero visual clutter or broken `img[src=""]`.
- Complete `RU` / `EN` parity (`ws_t()` & `WebstoreConfig.i18n`, no half-translated views).
- Mobile `390x844` zero horizontal overflow (`scrollWidth === clientWidth`) and keyboard/Escape accessibility.
- Semantic HTML (`<h1>`, landmarks), canonical/OpenGraph meta, and valid `RUB` JSON-LD (`Product`, `BreadcrumbList`, `WebSite`).

### 3. Publish Verdict to GitHub PR
Aggregate the axis reports without merging or hiding failures across axes:
- Post to the PR via `gh pr review <PR> --approve/--request-changes` (or `gh pr comment <PR>` if authored by the same GitHub account) starting with `REVIEW VERDICT: APPROVED` or `REVIEW VERDICT: CHANGES_REQUESTED`.
- If `CHANGES_REQUESTED`, list concrete file/requirement fixes and dispatch a **fresh** fixer coder agent on the PR branch. Merge is permitted **only** when every active axis passes AND GitHub CI checks are green.
