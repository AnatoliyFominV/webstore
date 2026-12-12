---
name: to-spec
description: "Synthesize SEO sprint ideas, audit gaps, or feature research into a structured Sprint/Feature Spec and publish it as a GitHub Issue labelled needs:arch. Use when seo turns sprint ideas into a spec for architect."
---

# To Spec (Autonomous GitHub Spec Publisher)

Synthesize research findings, live audit gaps, and `docs/SPRINT_BOARD.md` priorities into a complete Spec GitHub Issue for `architect`. Do not pause to interview a human unless blocked on missing business credentials.

## Process

1. **Ground in repo context**: Read `GLOSSARY.md` (if present), relevant `docs/adr/` files, and `docs/agents/issue-tracker.md`. Use canonical domain vocabulary throughout.
2. **Propose high-level verification seams**: Prefer existing HTTP/REST/Playwright seams (`/wp-json/webstore/v1/*`, storefront routes in `tests/e2e_storefront.py`) over internal unit seams.
3. **Publish to GitHub Issues**: Create a GitHub Issue using the template below with labels `needs:arch,role:seo`:

```markdown
## Problem Statement
<Shopper, conversion, or SEO problem from the customer's perspective>

## Solution & SEO / Conversion Targets
<End-to-end outcome, target routes, structured data (JSON-LD/OpenGraph/sitemap), and RU/EN localization scope>

## User Stories
1. As a <shopper/admin/crawler>, I want <capability>, so that <outcome>.
...

## Candidate Test Seams
- <HTTP/REST/Playwright seam 1 and what regression it catches>
- <Seam 2>

## Out of Scope
- <Explicit exclusions to keep the sprint tight>
```

4. **Completion criterion**: GitHub Issue URL/number exists with label `needs:arch`, ready to hand off as a single `#<spec_number>` pointer to `architect`.
