# PL-7.3 — review (Stage 1: backend for the review player and revision rounds)

Branch `pl`. Implementing agent: Claude Code. Prompt: "PL-7.3 STAGE 1: BACKEND FOR THE REVIEW PLAYER AND REVISION ROUNDS. ONE PUSH AT
THE END." Start tip `62f7faae606a72544a73b39da216b92b9bae296d` (= `origin/pl`, `0 0`, clean). No earlier session of this prompt left
commits or uncommitted work.

## PROD-DATA RISK for PL-7.3

**⚠ rows in existing tables, no schema change to an existing table.**

- **New tables, empty at deploy:** `editing_rounds`, `editing_ad_decisions`, `editing_comments`. The migrations are schema only,
  additive, with `SET LOCAL lock_timeout = '5s'` first. No command writes production data.
- **Existing tables that gain rows or values, only with `editing_enabled` on** (off at deploy; only Pedram flips it):
  - `editing_jobs` (PL-7.1 table; staging runs `eb58f889`, so no environment but local and CI has run it): a job's `state` becomes
    `changes_requested`, `in_review` again or `approved` (values its CHECK already allows), its `round` counts up, its `revision` grows.
    No new column.
  - `editing_ads` (PL-7.2 table, same status): an ad's `state` becomes `changes_requested`, `approved`, `uploaded` or `in_review` (values
    its CHECK already allows). No new column.
  - `notifications`: bell rows to the editor (changes requested, job approved) and to the agency's admins and managers (job resubmitted,
    job approved). One queued mail to the editor when changes are requested (the existing mail queue).
  - `audit_logs`: new actions with ids and codes only (no comment text, no note text, no file name).
- **Not touched:** `board_cards` and `board_card_movements` (the card stays In edits through PL-7; step f says why and proves it); the
  footage tables (frozen: staging runs them); every other table.
- **Erasure:** comments and decisions by an erased or deleted person are kept, the author shown as "a former team member" (ruling R2);
  the user columns are `nullOnDelete`. Nothing is scrubbed in the new tables when a creator is erased (agency's work about the ad).
- **With the flag off:** no row and no query in any of the three new tables (proved in step i).

No existing table changes its shape. The STOP condition of the prompt does not apply.
