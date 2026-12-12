# Swarm Delivery Pipeline & Context Isolation Protocol

End-to-end delivery pipeline for **Atelier Webstore** (`AnatoliyFominV/webstore`). Every change flows through GitHub Issues, ADRs, isolated issue branches, fresh per-ticket coders, multi-axis PR review, CI/CD to VPS, and live post-deploy verification.

## 1. Pipeline Flow

```mermaid
flowchart LR
    SEO["1. seo<br/>(research, to-spec)"] -->|"GitHub Spec Issue<br/>(needs:arch)"| ARCH["2. architect<br/>(domain-modeling, to-tickets)"]
    ARCH -->|"Commits ADR +<br/>Sub-Issues (ready-for-agent)"| CODERS["3. Fresh Ticket Agents<br/>front-N / back-N<br/>(implement, tdd, pr)"]
    CODERS -->|"Branch issue-N-slug<br/>+ Pull Request"| REV["4. Review + CI Gate<br/>designer + architect<br/>(code-review, ci-cd-vps)"]
    REV -->|"Changes Requested"| FIX["Fresh Fixer Agent<br/>on issue-N-slug"]
    FIX --> REV
    REV -->|"Approved + CI/E2E Green"| MERGE["5. Merge & VPS CD<br/>architect<br/>(ci-cd-vps, deploy.yml)"]
    MERGE -->|"Live Health OK"| CHECK["6. Post-Deploy Check<br/>seo + ceo<br/>(post-deploy-check)"]
    CHECK -->|"Pass: Close Spec"| SEO
    CHECK -->|"Fail: Bug Issue"| ARCH
```

## 2. Context Management & `/swarm` Lifecycle Rules

To eliminate context rot, hallucinated file states, and self-grading bias:

1. **Standing Orchestrators & Auditors** (`workspace: "inherit"` or `"share"`):
   - `seo` -> [roles/seo.md](roles/seo.md)
   - `architect` -> [roles/architect.md](roles/architect.md)
   - `designer` -> [roles/designer.md](roles/designer.md)
   - `ceo` -> [roles/ceo.md](roles/ceo.md)
2. **Ephemeral Per-Ticket Coders** (`workspace: "share"` — **1 ticket = 1 fresh worker**):
   - Never reuse a coder agent across multiple tickets.
   - For each unblocked GitHub Issue `#<N>` (`blocked_by == 0`, label `ready-for-agent`), spawn a dedicated worker named `back-<N>` ([roles/back.md](roles/back.md)) or `front-<N>` ([roles/front.md](roles/front.md)).
   - **Sparse Pointer Brief**: Pass only pointers, never paste long specs into the brief:
     > `"Read docs/agents/roles/back.md and implement GitHub Issue #42."`
   - Once PR for `#<N>` merges, **kill (`swarm kill`) `back-<N>` / `front-<N>` immediately** so its workspace and context are reclaimed.
3. **Fresh Reviewer Contexts**:
   - Coders never review or merge their own PRs.
   - `architect` runs `code-review` Axes A & B (`Standards` + `Spec/ADR`) in fresh review subagents; `designer` runs Axis C (`Design, Bilingual UX & SEO`) on every `needs:design-review` PR.

## 3. Role -> Skill Matrix

| Stage | Role File | Skills Invoked | Hard Gate / Artifact Produced |
| :--- | :--- | :--- | :--- |
| **1. Ideate & Spec** | [roles/seo.md](roles/seo.md) | `research`, `to-spec` | Parent GitHub Issue labelled `needs:arch,role:seo` |
| **2. ADR & Tickets** | [roles/architect.md](roles/architect.md) | `domain-modeling`, `codebase-design`, `to-tickets` | `GLOSSARY.md` + `docs/adr/NNNN-*.md` + Sub-Issues (`role:back`/`role:front`, `ready-for-agent`, `--blocked-by`) |
| **3a. Backend Build** | [roles/back.md](roles/back.md) | `implement`, `tdd`, `pr`, `prototype` | Branch `issue-<N>-<slug>`, green `./scripts/run-tests.sh`, PR (`Closes #<N>`) |
| **3b. Frontend Build** | [roles/front.md](roles/front.md) | `implement`, `tdd`, `pr`, `prototype` | Branch `issue-<N>-<slug>`, green `./scripts/run-tests.sh --e2e` + screenshots, PR (`Closes #<N>`) |
| **4. Dual Review** | [roles/designer.md](roles/designer.md), [roles/architect.md](roles/architect.md) | `code-review` | `REVIEW VERDICT: APPROVED` on PR from `architect` (+ `designer` if UI touched) & green GitHub CI |
| **5. Merge & Deploy** | [roles/architect.md](roles/architect.md) | `ci-cd-vps` | `gh pr merge --squash --delete-branch`, coder killed, green `deploy.yml` run & VPS `/health` OK |
| **6. Live Check** | [roles/seo.md](roles/seo.md), [roles/ceo.md](roles/ceo.md) | `post-deploy-check` | Live SEO + customer journey verified -> Spec Issue closed & `docs/SPRINT_BOARD.md` updated (or `bug` Issue filed) |
