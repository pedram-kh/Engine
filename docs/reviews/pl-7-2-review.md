# PL-7.2 — review (Stage 1: backend for final ads and deliverables)

Branch `pl`. Implementing agent: Claude Code. Prompt: "PL-7.2 STAGE 1: BACKEND FOR FINAL ADS AND DELIVERABLES. ONE PUSH AT THE END."
Start tip `60f4a0aee6c6710a6b3f3caf798bc40add4f3431` (= `origin/pl`, `0 0`, clean). CI at the start tip: run **48059888833**, all ten
jobs green (Portal, Backend hermetic + SQLite, Walks creator 146, Backend quick, Walks agency 126, Backend PostgreSQL whole suite,
Frontend, E2E portal, E2E admin, E2E main).

## PROD-DATA RISK for PL-7.2

**⚠ rows in existing tables, no schema change to an existing table.**

- **New tables, empty at deploy:** `editing_ads`, `editing_ad_versions`. The migrations are schema only, additive, with
  `SET LOCAL lock_timeout = '5s'` first. No command writes production data.
- **Existing tables that gain rows or values, only with `editing_enabled` on** (off at deploy; only Pedram flips it):
  - `editing_jobs` (a PL-7.1 table, not yet run outside local and CI): a job's `state` becomes `in_review` on "Submit for review",
    and its `revision` grows. No new column.
  - `notifications`: one bell row per admin and manager (and the staff member who assigned the job) when a job is submitted
    (`editing.job_submitted`). No mail.
  - `audit_logs`: new actions with ids and codes only (no file name).
- **Not touched:** `board_cards` and `board_card_movements` (the card stays In edits through PL-7, plan Q23); the footage tables
  (frozen: staging runs them); every other table.
- **Erasure:** when a creator is erased, `editing_ad_versions.original_filename` and `file_last_modified` of her jobs' ads are set to
  NULL (new rows only; ruling R2). The ads and their objects stay.
- **With the flag off:** no row and no query in either new table (proved in step i).

No existing table changes its shape. The STOP condition of the prompt does not apply.

## What was read

- In full: `CLAUDE.md`; `docs/reviews/pl-7-plan.md` (the rulings at its top, §1.2, §1.4, §1.6, §2, §4, §5, §7, §8, §9 and the rest);
  `docs/reviews/pl-7-1-review.md`; `docs/WORKING-PROCESS.md` §4, §4.0, §4.1; `apps/api/tests/Support/LockProof.php`.
- Read as the work needed it: the editing module (`apps/api/app/Modules/Editing`), the footage completer, limits, sniffer, storage seam
  and slots, the erasure registry, selections and steps, `tests/Support/lockproof_child.php`, `ErasureGraph.php`,
  `GetsNeverWriteTest.php`, the PL-7.1 lock proofs, the deploy log's "WHERE WE ARE".
- Not read: the rest of the reading order in `CLAUDE.md` §3 (the prompt limited the reading).

## Step a — tables, models, erasure entries

Two new tables (`2026_12_08_100300_create_editing_ads_table`, `2026_12_08_100301_create_editing_ad_versions_table`):

- **`editing_ads`**, as plan §1.2 (`job_id`, `hook_key`, `position`, `state` with its CHECK, `current_version_id` → versions restrict,
  `retired_at`, unique `(job_id, hook_key)`), plus:
  - `code` (the hook's letter, "Ad A"): for the screens and the download names;
  - `spec_hash` and `changed_since_upload`: plan §1.4 says a changed hook keeps its ad and is marked; this is the footage slots' own
    way to know that a hook changed (a hash of its words);
  - a CHECK that `state = retired` exactly when `retired_at` is set.
- **`editing_ad_versions`**, as plan §1.2, plus:
  - `job_id`: the ad's job repeated, so the deliverables and the rule "a cut exists" read one table;
  - `number` is NULL until complete; a CHECK ties `status = uploaded` to a number; unique `(ad_id, number)`;
  - the partial unique index `uq_editing_ad_versions_one_open`: one `uploading|completing` row per ad, as footage;
  - CHECKs on the reported numbers (width and height 1 to 16384, length 1 ms to 24 h): information only, but never nonsense;
  - **the thumbnail** (ruling R3), stored beside the version: `thumb_status` (`uploading`, `ready`), `thumb_object_key` (unique),
    `thumb_s3_upload_id`, `thumb_declared_bytes` (CHECK 1 to 262144), `thumb_bytes`, `thumb_width`, `thumb_height`,
    `thumb_completed_at`. Why columns and not a table: one frame per version, never replaced once ready, and it goes when the version
    goes.
- Models `EditingAd`, `EditingAdVersion` (`BelongsToAgency`, `HasUlid`).
- Erasure: both tables in `ErasureRegistry`; a new selection `editing_ad_versions.file_name` (the creator's jobs' versions holding a
  file name or a modified time) and its step (anonymise to NULL). `ErasureGraph` seeds one job, one ad and two versions for the subject
  (one with a file name, counted; one without, not counted). `WaveSelectionsNoWaveTest` removes the new rows with the others.
- Also: `tests/Support/pl_migrations.txt`, the `StrategySchemaTest` rollback list, and `Pl71WalkCleanupSeeder` (deletes the new rows
  before the jobs) know the two migrations.

### Migration rehearsals (R7)

Throwaway containers made in this session: `pl72-pg16` (PostgreSQL 16.15, 127.0.0.1:55526), `pl72-pg17` (17.12, :55527),
`pl72-pg18` (18.7, :55528), trust login bound to 127.0.0.1 (no password exists). Database `pl72_mig_test` on each, made for the
rehearsal and dropped after it. Tool: `tests/Support/pl_migration_rehearsal.php` with `tests/Support/pl_migrations.txt`.

| Server | Result                                                                                                     |
| ------ | ---------------------------------------------------------------------------------------------------------- |
| PG 16  | every migration up; the PL ones down, then up; fingerprint before = after `5f222efd…` (3199 facts); exit 0 |
| PG 17  | same; `5f222efd…` (3199 facts)                                                                             |
| PG 18  | same; `a1a4a5e4…` (4162 facts; PG18's catalogue lists more facts)                                          |

Each of the two migrations ran in one transaction, 7 to 21 ms. Locks on the way up: ShareRowExclusive (and weaker) on `agencies`,
`editing_jobs` and `users` while the foreign keys are made; AccessExclusive only on the two new tables. On the way down they take
AccessExclusive on the referenced tables (a dropped table with foreign keys), as every earlier PL migration.

The first rehearsal used a named foreign key for `editing_ads.current_version_id`. SQLite cannot drop a key by name, so
`StrategySchemaTest` (the rollback) went red; the key now has Laravel's default name, and the rehearsal above was run again on all three
servers with the final file.
