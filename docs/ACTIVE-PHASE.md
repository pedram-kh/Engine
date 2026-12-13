# Active Phase

**Active phase: 1**

**Spec file:** `docs/20-PHASE-1-SPEC.md`

**Started:** TBD (set when development begins)

---

## Current scope

The implementing agent (Claude Code from 2026-12-07) implements only features defined in `docs/20-PHASE-1-SPEC.md`. (ruled 2026-12-07, replaces the earlier text) The earlier text said "Cursor implements".

Phase 2, 3, and 4 specs (`21-PHASE-2-SPEC.md`, `22-PHASE-3-SPEC.md`, `23-PHASE-4-SPEC.md`) are **REFERENCE ONLY**. They exist so Phase 1 architectural decisions account for what's coming. The implementing agent does not implement features from these documents under any circumstance.

**Exception, ruled by Pedram on 2026-12-13:** AI drafts (Production Line sprint PL-9) are built now, on branch `pl`, behind `ai_enabled`, although the specs planned AI for later phases. The rulings are in
`docs/reviews/pl-9-plan.md` §0. AI-driven creator matching stays in Phase 3.

---

## When Phase 1 is complete

This file will be updated to:

```
Active phase: 2
Spec file: docs/21-PHASE-2-SPEC.md
Started: YYYY-MM-DD
```

At that point, Phase 1 features are considered locked (changes follow expand/migrate/contract per `08-DATABASE-EVOLUTION.md`), and Phase 2 features become the new active build scope.
