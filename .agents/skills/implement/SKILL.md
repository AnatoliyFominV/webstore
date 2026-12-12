---
name: implement
description: "Implement a single GitHub Issue ticket on a dedicated git branch (issue-<N>-<slug>) in a fresh coder context, verify with TDD, and open a PR. Use when front or back executes an assigned GitHub ticket."
---

# Implement Single Ticket (Scoped Fresh-Context Coder)

One coder agent = **one GitHub Issue** = **one branch** = **one Pull Request**. Never carry context from previous tickets, never edit outside the ticket's Allowed Scope, and never self-merge.

## Steps

1. **Load sparse context only**:
   - Fetch the ticket: `gh issue view <N> --json number,title,body,labels,state`
   - Confirm open blockers equal `0` (`docs/agents/issue-tracker.md`). If blocked, stop and report the open blocker `#ID`.
   - Read **only** the context pointers listed in the ticket (`GLOSSARY.md`, linked `docs/adr/NNNN-*.md`, and target files in **Allowed Scope**).
2. **Claim & create dedicated issue branch**:
   - Claim on GitHub: `gh issue edit <N> --add-assignee @me`
   - Sync and branch cleanly from `origin/main`:
     ```bash
     git fetch origin main
     git checkout -B issue-<N>-<kebab-slug> origin/main
     ```
3. **Build with `tdd` inside Allowed Scope**:
   - Read and follow the `tdd` skill at the ticket's **Pre-Agreed Test Seams**.
   - Respect **Allowed Scope** and **Out of Scope** paths strictly so parallel ticket branches merge cleanly.
4. **Verify locally before pushing**:
   - Always pass `./scripts/run-tests.sh`.
   - If the ticket touches `wp-content/themes/`, storefront routes, or public REST responses, boot or reseed an isolated local instance (`./scripts/setup-local.sh --port <PORT> --reseed`) and pass `./scripts/run-tests.sh --e2e --url http://127.0.0.1:<PORT> --screenshots-dir tmp/issue-<N>-shots`.
5. **Commit, push, and open PR**:
   - Stage only files within scope (verify `git status` has zero `.sqlite`, `.env`, or `tmp/` artifacts).
   - Commit referencing `#<N>` and push: `git push -u origin issue-<N>-<kebab-slug>`.
   - Read and follow the `pr` skill to open the Pull Request against `main` with `Closes #<N>` in the body.
6. **Hand off (Completion Criterion)**:
   - Report the PR number/URL and test evidence to `architect` (and `designer` if `needs:design-review` is present).
   - **Stop here**: do NOT run `code-review` in your coder context and do NOT merge your own PR.
