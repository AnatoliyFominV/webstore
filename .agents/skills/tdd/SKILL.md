---
name: tdd
description: "Test-driven development (red-green vertical slices at pre-agreed seams). Use whenever front or back builds features or fixes bugs on a ticket."
---

# Test-Driven Development

Work in tight **red -> green** vertical slices at the ticket's pre-agreed seams. Consult [tests.md](tests.md) and [mocking.md](mocking.md) when designing assertions or fakes.

## Seams

1. Read `GLOSSARY.md` and the ticket's **Pre-Agreed Test Seams** & linked **ADR(s)** before writing code. The seams listed in the GitHub Issue by `architect` are pre-approved—start directly without pausing to ask a human.
2. Test through public interfaces, never private internals:
   - **Backend (`role:back`)**: REST endpoints (`/wp-json/webstore/v1/*`, `/wp-json/webstore-tochka/v1/*`), public `ws_*` functions, and SQLite state invariants in `tests/test_*.php`.
   - **Frontend (`role:front`)**: User-observable DOM, RU/EN copy, `390x844` zero horizontal overflow, JSON-LD/meta, and checkout journeys in `tests/e2e_storefront.py`.

## Anti-Patterns to Avoid

- **Implementation-coupled**: Asserting internal helpers instead of public REST/DOM behavior.
- **Tautological**: Recomputing expected kopecks/discounts with the same formula under test instead of asserting concrete known-good literals from the spec.
- **Horizontal bulk tests**: Writing 15 failing tests up front. Write **one failing test -> minimal code to pass -> repeat**.

## Verification Loop

- Run fast PHP checks on every slice: `./scripts/run-tests.sh`
- Run full storefront E2E when UI, templates, JS, or REST endpoints change: `./scripts/run-tests.sh --e2e --url http://127.0.0.1:8080`
- Keep structural refactoring separate from red -> green feature commits.
