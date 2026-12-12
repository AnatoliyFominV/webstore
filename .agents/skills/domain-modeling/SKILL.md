---
name: domain-modeling
description: "Maintain GLOSSARY.md and record Architecture Decision Records in docs/adr/NNNN-slug.md. Use when architect designs features, introduces schema/API/SEO/payment changes, or resolves codebase terminology."
---

# Domain Modeling & Architecture Decisions

Keep the project's domain vocabulary (`GLOSSARY.md`) and architectural decisions (`docs/adr/`) authoritative before implementation tickets are cut.

## Layout

```text
/
├── GLOSSARY.md                 # Pure domain terms (zero implementation details)
└── docs/
    └── adr/
        └── NNNN-kebab-title.md # Numbered Architecture Decision Records
```

## Rules

1. **GLOSSARY.md**: Format per [GLOSSARY-FORMAT.md](./GLOSSARY-FORMAT.md). Define ubiquitous storefront & Russian e-commerce concepts (e.g., *Variant*, *Reservation*, *54-FZ Fiscal Receipt*, *Colorway Plate*, *Saved Pieces*) whenever new domain concepts enter a sprint. Keep implementation out of `GLOSSARY.md`.
2. **Mandatory ADR Gate (`docs/adr/NNNN-*.md`)**: Format per [ADR-FORMAT.md](./ADR-FORMAT.md). Commit a new ADR (or update/supersede an existing one) **without waiting to ask** whenever a sprint introduces or alters:
   - SQLite tables, indexes, WAL pragmas, or `DB_VERSION` migrations (`docs/DATABASE_SQLITE.md`)
   - REST API contracts under `/wp-json/webstore/v1/` or `/wp-json/webstore-tochka/v1/`
   - Tochka Bank acquiring, SBP, RS256 webhook security, or 54-FZ receipt kopeck math
   - Storefront URL structure, bilingual `RU`/`EN` routing/state, or SEO structured data architecture
   - CI/CD packaging, SQLite backup/restore, or VPS deployment topology
3. **Completion criterion**: Every non-trivial architectural trade-off in the sprint is committed in `docs/adr/NNNN-*.md` and ready to be referenced by path in child GitHub tickets.
