# PL-6X.2 review: portal Home, Files and Team, Stage 1 (backend)

Date: 2026-12-06. Branch `pl`. **Stage 2 (the screens) is NOT built.** This stage builds no screen. Read with `pl-6x-2-inventory.md` and `pl-6x-2-plan.md` (its top lists Pedram's rulings 1 to 13 of 2026-12-06). Strings in the 24 locales are **machine-written** and need a native reading. Break-reverts: `pl-6x-2-break-reverts.md`.

## Steps (one line each, in the order built)

- **0 Plan** updated for rulings 1 to 13 (`8b241992`), including the corrected PL-6X.1 plan sentence for ruling 13.
- **1 Tables** (`3df65f08`): five new tables, no existing table changed: `client_person_inviters`, `file_requests`, `brand_client_files`, `client_file_uploads`, `brand_client_activity_marks`. Schema-only, one transaction, `SET LOCAL lock_timeout '5s'` first, listed in `tests/Support/pl_migrations.txt`. Erasure rules for all five.
- **2 Team** (`21fc328d`): a client person invites a colleague (name and address; same invitation and sign-in as today); the 25-person cap; day limits per person, per brand, per agency and per address across all brands, all counted under the brand row lock (person and brand from rows; agency and address from cache counters, hit last); the agency list shows an "Added by client" mark and who invited (only for client-added people). The team list shows name, address and state to people of that brand only.
- **3 Files** (`3e6e2f41`): the Files page shows only files uploaded by the brand's own client people (ruling 1); resumable upload straight to storage (300 MB, the questionnaire's types and byte checks), download by a short link, remove by the uploader, caps (200 files, 20 GB, 3 open uploads), sweep of abandoned uploads (the existing `onboarding:sweep-uploads` was extended).
- **4 File requests** (`19353f8e`): admin and manager ask for a file with a short title (10 open, 10 new a day); the client sees open requests; an upload can answer one; the agency withdraws; a request never reopens (ruling 11); a withdraw racing a completion has exactly one winner.
- **5 Home** (`ed843d00`): `GET portal/home`: questionnaire state, the waves with what awaits an answer, the open requests, the kick-off link (https only).
- **6 News and mail** (`ce22b6b5`): three new in-app bell types for the agency (a person added by a client; client files uploaded, batched per 30 minutes; a request fulfilled); no agency mail, no push (ruling 8); the "file requested" mail with fixed text (ruling 10); the invitation mail in the new design when the flag is on; strings in 24 locales.
- **7 Proofs and gates** (`f7cb05c6` and the fix commit after it): real two-connection PostgreSQL proofs and the flag-off and brand gates (below).
- **8 Checks and records**: this file and the break-revert log.

## Races proved with two real PostgreSQL connections (`Pl6x2LockProofsTest`, PostgreSQL 16, 18 tests)

Each has a control (the same setup without the one thing that makes the race matter). Break-reverts on PostgreSQL turned each red (`BR-7.1` to `BR-7.8`, `7.5b`, `7.7b`).

1. Two people invite the same address: one lands, the other gets `team_cannot_add`; one person row, one inviter row.
2. The 25-person cap under two invitations: at 24 people one lands, one gets `team_full`; at 23 both land.
3. Removing a person while their upload completes: with the removal held, the completion waits and keeps nothing (no file row, object gone); a race gives "file exists exactly when the completion said ok"; a removal landing between the size check and the keeping keeps nothing.
4. Withdrawing a request while a file is uploaded against it: the completion waits on the request row and keeps the file unlinked with `request_closed`; in the other direction a withdraw waits for a held fulfilment and is told `request_not_open`; a race is fulfilled XOR withdrawn, the file linked exactly when fulfilled.
5. The file caps under two uploads and the bytes cap: with room for one, one lands and one gets `file_limit_reached`.
6. The invitation day limits under two requests: per brand (two different people) and per person (the same person); the limit is per person, not per brand (control).
7. A probe: the brand row is locked while an invitation is written.

## Gates (`Pl6x2GatesTest`, SQLite and PostgreSQL 16)

- **g1** Found from the router, not a hand list: every route that reaches a new controller (11 portal, 3 agency) refuses with the flag off (portal: one fixed body); nothing written; with the flag on the index routes answer.
- **g2** A brand that uses none of this: `me`, `questionnaire`, `questionnaire/comments`, `waves` and the agency Client access list are byte-identical with the flag on and off. **This found a real difference:** with the flag on, every row of the Client access list carried `added_by_client: false`. Fixed: only a client-added person carries `added_by_client` and `invited_by`; absence means not client-added (Stage 2 must read it that way).
- **g3** A brand archived: its client people are refused (401 or 404) on every new route, no row is lost, restoring loses nothing, and a hard delete is stopped by the database (`restrict`, like every brand table).
- Walk baselines: not touched (no screen was built; no baseline file changed).

## Erasure (Delete person, and a brand)

Inviter deleted: the "Added by client" mark stays, no inviter. Invitee deleted: the mark goes with them. Uploader deleted: the file and its **name** stay; the uploader is removed ("a former client contact"; ruling 13). A brand is archived, never removed: the new tables keep their rows (g3).

## Plan changes while building, and why

- No `note` column on `file_requests` (ruling 10: the mail carries no wording).
- `GET portal/me` is **unchanged** (the plan added `features.client_onboarding`); Home carries what the shell needs. No factories were added.
- Audit action values were named `client_team.person_added` and `client_file.uploaded` (the plan's names differed); the three new notification types are in-app only.
- `added_by_client` appears only on client-added rows (see g2), not as `false` elsewhere.
- Test support `FileFootageStorage` is no longer `final` (a proof subclasses it to land a removal at an exact moment).

## Checks run (this stage)

- Pest, SQLite, one folder at a time: Portal 344 passed (2 skipped), Brands 93, Agencies 335 (1 skipped), Notifications 378, Strategy 847 (44 skipped), Waves 205 (3 skipped), Audit 50, Erasure 341 (1 skipped), Console 94, TestHelpers 146, Unit 223, LockProofs 54 skipped (PostgreSQL only by design). The Pl6x2 folder was re-run after the last fixes: 64 passed on SQLite and on PostgreSQL 16.
- Pest, PostgreSQL 16 (`pl6x2a_test`), the same folders: Portal 345 passed after fixing one PostgreSQL-only defect in `g3` (a failed statement aborts the surrounding transaction on PostgreSQL; the proof now wraps it in a savepoint), Brands 93, Agencies 336, Notifications 378, Strategy 889 (2 skipped), Console 94, Waves 208, TestHelpers 146, Audit 50, Erasure 342, LockProofs 54, Unit 223.
- Vitest (2 workers): `apps/main` composables, architecture and i18n: 1374 passed; `apps/admin`: 754; `packages/api-client`: 249. `vue-tsc` and `tsc` clean.
- Pint clean; Larastan clean (it first reported 30 errors, all mine, fixed at the cause).

## Not run / not read / not proven

- **Not run:** PostgreSQL 17 for the PL-6X.2 tables and proofs (PG16 only); the Playwright and walk suites (no screen exists); the full backend suite in one run (by rule, folders only).
- **Not proven across processes:** the agency-per-day and address-per-day invitation counters live in the cache; the two child processes of a proof do not share a cache, so only the limits counted from rows under the brand lock are proven.
- **The 200-file and 20 GB caps** are proven with lowered values through the same code path (two rows instead of two hundred; 1500 bytes instead of 20 GB), not at full size.
- **Known and untouched:** `QuestionnaireFiles` has the same "discard inside the transaction" pattern that `ClientFiles` avoids (not changed in this chunk).
- Machine-written strings need a native reading. The mail and bell strings were not read by a person.

## For the privacy text

- The team list shows colleagues' names **and e-mail addresses** to each other (ruling 5).
- File names of client uploads are kept on erasure (ruling 13).
