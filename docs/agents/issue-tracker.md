# Issue Tracker: GitHub (`AnatoliyFominV/webstore`)

All sprint specs, tickets, dependencies, and reviews live in **GitHub Issues & Pull Requests** via `gh`. No code branch or PR may exist without an originating GitHub Issue.

## Labels

- `needs:arch` — Sprint/feature spec published by `seo`, awaiting `architect` ADR & ticket breakdown.
- `ready-for-agent` — Scoped ticket ready to spawn a fresh per-ticket coder agent.
- `role:seo` | `role:architect` | `role:designer` | `role:front` | `role:back` — Role ownership.
- `needs:design-review` — Ticket touches storefront UI/templates; PR requires `designer` review in addition to `architect`.

## Commands & Conventions

- **Verify target repo**: `gh repo view --json nameWithOwner --jq .nameWithOwner` (must be `AnatoliyFominV/webstore`).
- **Create spec or ticket**: `gh issue create --title "..." --label "..." --body-file - <<'EOF' ... EOF`
- **Read issue**: `gh issue view <N> --json number,title,body,labels,state,comments`
- **Sub-issues**: `gh issue create --parent <spec_N> ...` or `gh issue edit <spec_N> --add-sub-issue <ticket_N>` (fallback if unsupported by `gh` version: put `Part of #<spec_N>` on line 1 of child body).
- **Blocking edges**: `gh issue edit <child_N> --add-blocked-by <blocker_N>` (or `gh api --method POST repos/AnatoliyFominV/webstore/issues/<child_N>/dependencies/blocked_by -F issue_id=<blocker_db_id>`; always mirror `Blocked by: #<blocker_N>` in the ticket body for readability).
- **Check open blockers**: `gh api repos/AnatoliyFominV/webstore/issues/<N> --jq '.issue_dependencies_summary.blocked_by // 0'` (`0` = unblocked frontier).
- **Claim ticket**: `gh issue edit <N> --add-assignee @me`
- **Branch naming**: `issue-<N>-<kebab-slug>` branched from up-to-date `origin/main`.
- **Open PR**: `gh pr create --base main --head issue-<N>-<slug> --title "..." --body-file -` (body must include `Closes #<N>` and follow the `pr` skill template).
- **Review PR**: `gh pr diff <PR>` and `gh pr review <PR> --approve --body "..."` or `--request-changes --body "..."` (if same GitHub user owns the PR, post verdict via `gh pr comment <PR> --body "REVIEW VERDICT: APPROVED / CHANGES_REQUESTED ..."`).
