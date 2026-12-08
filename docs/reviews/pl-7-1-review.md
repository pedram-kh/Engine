# PL-7.1 — review (Stage 1: rulings and backend)

Branch `pl`. Implementing agent: Claude Code. Prompt: "PL-7.1 STAGE 1: RULINGS AND BACKEND, IN TWO PUSHES".
Rulings R1–R7 of 2026-12-07 are recorded at the top of `docs/reviews/pl-7-plan.md` (commit `b0d14181`).

## What was read

- In full: `CLAUDE.md`; `docs/reviews/pl-7-plan.md`; `docs/reviews/pl-7-inventory.md`; `docs/WORKING-PROCESS.md` §4.0 and §4.1;
  `apps/api/tests/Support/LockProof.php` (the prompt's "read only" list).
- Read in part, as the work needed it: the code files changed below and their neighbours (tenancy middleware, policies,
  invitation controller and requests, user resource, factories, `tests/Support/*` fixtures).
- Not read this session: the rest of the reading order in `CLAUDE.md` §3 (the prompt limited the reading).

## Step A — the role, the flag and the editor wall

Commits (all on `pl`):

- `5b3c3b8a` feat(agencies): add the agency_editor role, the editing flag and the editor wall
- `4f8e150c` test(agencies): cover the editor wall's second layer in three more policies
- `fea30342` test(agencies): prove the editor exclusion in creatorpolicy and the step owner check
- this file and `pl-7-1-break-reverts.md` (docs commit)

### What was built

- **Role** `agency_editor` (`AgencyRole::AgencyEditor`, `isWorkspaceRole()` false only for it).
- **Flag** `editing_enabled` (`EditingEnabled::active()` = the flag and `HandoffEnabled::active()`), defined off, listed in
  the admin flag screen and in `docs/feature-flags.md`. `/me` carries `features.editing` (agency side only).
- **The wall**, deny by default. In `SetTenancyFromAgencyRoute`, after the membership check, an editor is refused with
  `EditorRouteRefused` (a 404, same body as a non-member's) on every agency route whose name is not on
  `EditorWall::ALLOWED`. The list is empty in step A; step B adds editing routes one by one. The wall does not read the
  flag. Nothing changes for admin, manager or staff (byte-identical proof below).
- **Second layer**: an editor's membership counts for nothing in BrandPolicy, CampaignPolicy, TalentPoolPolicy,
  AgencyFilePolicy, AgencyCreatorRelationPolicy, CreatorPolicy (`activeAgencyIds`), and `CurrentAgencyRole::for()` returns
  null for an editor. An editor reads only tracked jobs they started (GetJobController), and can never be a relationship
  owner or a wave step owner.
- **Invitations**: only an admin invites (existing check). The editor role is refused while the flag is off (422
  `invitation.role_not_available`) — at invite, at create-account and at accept. An address already known as a creator
  or as a live member of any agency is refused for the editor role (422/409 `invitation.editor_must_be_new`, one sentence
  that does not say where the address is known). An editor's account cannot join a second agency in any role.
  `admin:create` refuses the editor role (test in `CreateAdminUserCommandTest`, 9 passed on SQLite and on PG16).

### Route counts (from the classification test, printed `[pl71-route-counts]`)

561 routes in all, every one classified in `tests/Feature/Tenancy/EditorWall/route-classes.php`:

| Class                 | Count                                                                   |
| --------------------- | ----------------------------------------------------------------------- |
| agency_editor_refused | 275 (274 behind the wall + the bulk-invite route, admin-checked inline) |
| agency_editor_allowed | 0                                                                       |
| creator               | 85                                                                      |
| admin_panel           | 76                                                                      |
| client_portal         | 58                                                                      |
| public                | 47                                                                      |
| personal              | 20                                                                      |

What the wall tests prove:

- **Classification**: a new route with no line, a line for a gone route, an agency class on a route not behind the wall
  (other than the one named exception), or "allowed" disagreeing with `EditorWall::ALLOWED`, each turns the test red.
  Proven by adding a throwaway route (break-revert 9).
- **Sweep**: on all 274 routes behind the wall, with real rows for every bound parameter, an editor is stopped by the
  wall itself and an admin of the same agency passes it (positive control), flag on and flag off: 0 wrong.
- **Requests**: an editor is refused on one route of each of nine modules (same 404 body as a non-member, staff 200);
  a write is refused and nothing written; an editor of A reaches nothing of B; admin, manager and staff get byte-identical
  answers with the flag on and off; with the flag off an editor is still refused but can read and update their own
  account, read notifications and sign out; the editor's session payload holds their role and agency only.

### Runs (step A, at the committed tip unless said)

SQLite (in memory), by folder:

| Folder                                                                                                                                                                   | Result                                                           |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------- |
| tests/Feature/Tenancy                                                                                                                                                    | 39 passed                                                        |
| tests/Feature/Modules/Editing                                                                                                                                            | 3 passed                                                         |
| tests/Feature/Modules/Agencies                                                                                                                                           | 357 passed, 1 skipped                                            |
| tests/Feature/Modules/Audit                                                                                                                                              | 50 passed                                                        |
| tests/Feature/Modules/Erasure                                                                                                                                            | 341 passed, 1 skipped                                            |
| tests/Unit                                                                                                                                                               | 223 passed                                                       |
| Brands 93, Campaigns 816 (4 skipped), TalentPools 64, Creators 874, Waves 205 (3 skipped), TrackedJobs 6, Identity 464, Admin 357, Console 118, TestHelpers 146, Core 56 | all passed (run before the two test-only commits, same app code) |

PostgreSQL 16.15, throwaway container `pl71-pg16`, database `pl71_test`, one file at a time:

| Set                                                                     | Result                                                                                                                                                             |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Tenancy, Editing, Agencies, Audit, Erasure (70 files), at the tip       | 792 passed, 0 failed                                                                                                                                               |
| Unit, Brands, TalentPools, TrackedJobs, Waves, Core, Console (73 files) | 732 passed; 36 failed, all in `TalentPoolMembershipTest` run alone (pre-existing: it uses a helper defined in a sibling file); the TalentPools folder passes 64/64 |
| Identity, Admin, TestHelpers (80 files)                                 | 967 passed                                                                                                                                                         |
| Campaigns (52 files)                                                    | 820 passed                                                                                                                                                         |
| Creators (72 files)                                                     | 874 passed                                                                                                                                                         |

The last four sets ran minutes before commit `5b3c3b8a`; the app code did not change after them (the two later commits
touch one test file only).

Other checks: Pint `--test` passed; Larastan, whole project: no errors; `packages/api-client` 249 passed and typecheck
clean; `apps/main` architecture 992 passed, composables 49 passed.

Break-reverts: `docs/reviews/pl-7-1-break-reverts.md`, step A, 23 breaks (rows 1 to 10, with lettered parts), each restored, `git status` 0 changed.

### Changes from the plan, and things to know

1. Brand kit backend moves into PL-7.1 (the prompt's step B(e)), using the resumable upload with its own finishing step;
   the plan had it in PL-7.2 with a presigned PUT. Flagged in the plan's rulings block.
2. An editor invitation is also refused at accept and create-account time while the flag is off (not only at invite).
3. A platform-admin address is not refused for the editor role: the ruling names creators and agency members only.
4. `features.editing: false` is a new key on `/me` even with the flag off (as every earlier flag did).
5. The inventory said tracked jobs were already per user; they were not (any member could read a colleague's job by id).
   Fixed for editors only; nothing changes for the other roles.
6. The members list and the dashboard have no policy; only the wall guards them for an editor.
7. The web role unions in `packages/api-client` are left for the screens stage (only `features.editing` was added).

### Not run, not read, not proven

- Not run: the full suite locally (CI is the full run); PG17 and PG18 for step A (no migration in step A).
- Not proven on PostgreSQL alone: `TalentPoolMembershipTest` by file (pre-existing quirk above).
- Not read: the documents outside the prompt's reading list (see "What was read").

### Throwaway databases and containers

- `pl71-pg16` (`postgres:16-alpine`, 127.0.0.1:55416, database `pl71_test`): created this session; still exists.
- Docker Desktop was started this session (`open -a Docker`); it auto-started containers that already existed
  (`catalyst-*`, `redis`, `global_postgres`). None of them was used or touched.

## Step A — CI, and the chunk reopened

Push A (tip `468ab092`) ran CI as run **47946895194**. Eight jobs were green: the two walks, the frontend, the portal, the quick backend job and the three E2E jobs. **Both backend suites were red** on one test each, the same one: `Pl61AgencySignalsTest` pins the keys of `/me`'s feature list, and step A added `editing` to it. The PostgreSQL job reported 6513 passed, 1 failed and 2 skipped; the SQLite job reported 61 passed and 1 failed.

Step A's local checks did not include the Strategy folder, where that pin lives. That was the gap. Under PROJECT-WORKFLOW §5.41 the red CI reopened the chunk. The fix is commit `c48e1d4a` (the pin gains `editing`). It goes out in push B, and push B's CI is cited below.

## Step B

PROD-DATA RISK: **NONE.** Four new tables, all empty at deploy. The migrations are schema-only, and no command writes a row of production data. Every new write path is behind `editing_enabled`, which is off at deploy. With the flag off, no editing job is born; the job-birth test proves this with a positive control.

Commits, all on `pl`, oldest first:

- `c48e1d4a` test(strategy): pin the editing key in the /me feature list (the step A CI fix)
- `29fb2db5` (a) the four tables, their models and erasure entries
- `1195a20e` (b)(g) jobs are made when a creator's whole footage is approved; the card moves to "In edits"; a re-film is blocked after that
- `6e847720` (c) claim, assign, give back, due dates and notes
- `049d6c79` (d) the editor's job page and short download links
- `9a796617` (e) the wave editing spec and the brand kit uploads
- `3d994f8a` (f) the questions thread of a job
- `7db6881c` (h) bells, and the job-assigned mail in 24 locales
- `689ded71` (i) audit actions and erasure decisions
- `75dcf41f` (j) the 23 editing routes behind the flag and the editor wall
- `10c89538` (j) the races on PostgreSQL
- `9a390628` (k) the editing spec GET joins the no-write map; the waves pin leaves out `editing.*`
- `badb001d` (k) the four editing migrations join the strategy schema rollback list
- this file, the break-reverts file, the sprint record, tech-debt rows 135 and 136, and the deploy log (docs commit)

The intermediate commits were tested as a whole at the tip, not one by one.

### Each lettered part

| Part                               | Result                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ---------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| a. Migrations and models           | 4 tables: `wave_editing_settings`, `editing_jobs` (one per brief and script, unique), `editing_job_messages`, `brand_editing_kit_files`. Each has `SET LOCAL lock_timeout = '5s'` first and is schema only. Rehearsed up, down, up on PG 16, 17 and 18 (below). The CHECK constraints are proven on PG16 by name; that test is skipped on SQLite.                                                                                                                                                                                                                                                                                                                       |
| b. Job birth and races             | A job is made once, when the whole footage of a brief is approved, one per script. It does nothing with the flag off. A re-film asked before anyone edits puts the job on hold. "Send update" moves a job with no editor to the new version. Under an editor, the job keeps its editor and is marked `script_changed`. A script that left the brief holds its job for good. Races E1, E2, E7, E8 and E10 are proven with two real connections on PG16 and PG18.                                                                                                                                                                                                         |
| c. Assignment and the pool         | Only an editor claims. Admin and manager assign and reassign, checking the revision they saw (409 `editing.stale`). The target must be an editor of the agency. The editor gives back their own job only. The lists: an editor sees "mine" and "pool"; the team sees all.                                                                                                                                                                                                                                                                                                                                                                                               |
| d. The editor's payload            | The script is the frozen version the brief carries. The clips are the current approved ones, with the creator's "what I said" text and her extra files. Of the creator, only the name and the market. Links: at most 5 per batch, 5 minutes, as attachments, named from codes. They go only to the job's editor and the team; a pool preview gets no kit, no download right and no link. A replaced clip, another agency's clip or a made-up id is 404.                                                                                                                                                                                                                 |
| e. Editing spec and brand kit      | Admin and manager write the spec, with a revision. The team reads it, and so does an editor who holds a job of the wave. Kit files are any type up to 500 MB, uploaded in resumable parts with a finishing step (start, parts, complete; abort; remove). Download only. The audit row holds ids, the kind and the size, never the file name.                                                                                                                                                                                                                                                                                                                            |
| f. The thread                      | The editor asks and the team answers; a pool editor and another agency's editor get 404. A double post is one row (`request_id`). Only the author edits or removes; a removed message keeps its place with no text. Plain text, 1 to 2000 characters; at most 500 messages per job; the 31st message in a minute is 429. The audit row holds the length, never the text.                                                                                                                                                                                                                                                                                                |
| g. "In edits", and re-film blocked | A claim moves the card to "In edits" (event key `wave_creator.editing_started`). After that, a re-film is refused, by the board and by the job itself (break B-b3).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| h. Bells and mail                  | 7 bell types: `editing.job_assigned`, `job_unassigned`, `job_claimed`, `question_posted`, `answer_posted`, `pool_grew` and `script_changed`. Who they ring: an assignment rings the editor (bell and mail, in their language); a reassignment rings the old editor (bell only). A claim rings admins and managers (not staff, not the editor). A question also rings the staff member recorded as the one who assigned the job. New pool jobs ring every editor of the agency, once per wave per day. Only "job assigned" sends mail, and it follows the editor's e-mail preference (the bell still rings). All 24 locales are **machine-written** (tech-debt row 136). |
| i. Audit and erasure               | 19 new audit actions. Their payloads hold ids and codes only; the key guard has a PL-7.1 group of 17 non-personal keys. A creator's erasure keeps the job, its thread, its notes and the approved clips (R2). Her name and her own "what I said" text disappear from the editor's page, and the editor can still download the clips. Editors and agency people are refused by the erasure engine, and no editing row changes (see change 6). Ad file names (R2) arrive with the ads in PL-7.2; nothing in PL-7.1 stores one.                                                                                                                                            |
| j. Proofs and gates                | Every route is classified (counts below). With the flag off, all 23 editing routes answer 404 `not_found` for admin, manager, staff and editor. They read the body of no request, run no query on an editing table and write nothing. The control: the same calls go through with the flag on. The footage review, the board and the wave's creators answer **byte-identically** with the flag on and off while a job exists. The race proofs are in `Pl71LockProofsTest`. Break-reverts are listed in the break-reverts file.                                                                                                                                          |
| k. Checks                          | Below.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |

### Route counts (printed `[pl71-route-counts]` by the classification test)

584 routes in all, 23 more than step A's 561. All 23 new routes are editing routes, and every one is on `EditorWall::ALLOWED`.

| Class                 | Count                                                                            |
| --------------------- | -------------------------------------------------------------------------------- |
| agency_editor_refused | 275 (unchanged)                                                                  |
| agency_editor_allowed | 23 (the `editing.*` routes; inside each one the service decides who may do what) |
| creator               | 85                                                                               |
| admin_panel           | 76                                                                               |
| client_portal         | 58                                                                               |
| public                | 47                                                                               |
| personal              | 20                                                                               |

What the wall tests prove now:

- **Sweep:** on all 274 routes behind the wall (the 275th refused route, bulk invite, is admin-checked inline), an editor is stopped by the wall and an admin of the same agency passes, with the flag on and off.
- **Classification:** "allowed" in the class file must agree with `EditorWall::ALLOWED`.
- **Allowed routes:** on the 23 allowed routes the wall lets the editor through. What the editor may then do is decided by the editing services and proven in the Editing tests (for example, claim but not assign; read a job of the pool but not download from it).
- **Break B-j2:** dropping the claim route from the allow-list turned the sweep red, and 6 assignment tests too.

### Migration rehearsals (R7)

| Server                                       | Database        | Result                                                                                                                                                                                     |
| -------------------------------------------- | --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PostgreSQL 16 (`pl71-pg16`, 127.0.0.1:55416) | `pl71_mig_test` | All PL migrations up; down to 0 PL tables; up again. Schema fingerprint before = after (`3b7afa98…`, 3114 facts). The four editing migrations each ran in one transaction, in under 20 ms. |
| PostgreSQL 17 (`pl71-pg17`, 127.0.0.1:55417) | `pl71_mig_test` | Same; fingerprint before = after (`3b7afa98…`, 3114 facts).                                                                                                                                |
| PostgreSQL 18 (`pl71-pg18`, 127.0.0.1:55418) | `pl71_mig_test` | Same; fingerprint before = after (`5fea91cc…`, 4056 facts; PG18's catalogue lists more facts, e.g. NOT NULL constraints).                                                                  |

The locks each migration takes are logged per migration. The editing tables take ShareRowExclusive on their parent tables while the foreign keys are made: agencies, users, waves, brands, creators, handoff_briefs, wave_scripts, wave_script_versions and editing_jobs. They never take AccessExclusive on a table that already exists.

### Runs (step B, at tip `badb001d` unless said)

SQLite (in memory), by folder:

| Folder                                                                                                                                                                                                                 | Result                                                                                                                                                        |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Editing                                                                                                                                                                                                                | 48 passed, 1 skipped (the PG-only CHECK test)                                                                                                                 |
| Agencies                                                                                                                                                                                                               | 357 passed, 1 skipped                                                                                                                                         |
| Tenancy                                                                                                                                                                                                                | 39 passed                                                                                                                                                     |
| Audit                                                                                                                                                                                                                  | 50 passed                                                                                                                                                     |
| Erasure                                                                                                                                                                                                                | 341 passed, 1 skipped                                                                                                                                         |
| Unit                                                                                                                                                                                                                   | 223 passed                                                                                                                                                    |
| Strategy                                                                                                                                                                                                               | **first run: 1 failed** (`GetsNeverWriteTest`: the new editing GET had a parameter the test could not fill). Fixed in `9a390628`; then 848 passed, 44 skipped |
| Waves                                                                                                                                                                                                                  | **first run: 1 failed** (`WaveApiTest` B1: the route pin counted the two editing-spec routes). Fixed in `9a390628`; then 205 passed, 3 skipped                |
| Notifications                                                                                                                                                                                                          | 378 passed                                                                                                                                                    |
| Console                                                                                                                                                                                                                | 119 passed                                                                                                                                                    |
| LockProofs                                                                                                                                                                                                             | 64 skipped (PostgreSQL only)                                                                                                                                  |
| TestHelpers                                                                                                                                                                                                            | 146 passed                                                                                                                                                    |
| Database                                                                                                                                                                                                               | 35 passed                                                                                                                                                     |
| The 10 other files that read the route table (Portal gates, wall and tenancy; Questionnaire gates; PL-6X.2 gates; Identity sign-up rate limit, account deletion and guard swap; Creators invariants and verified gate) | 101 passed                                                                                                                                                    |

PostgreSQL 16.15, container `pl71-pg16`, database `pl71_test`, one file at a time (292 files, 293 runs: one file ran twice, red and then green):

| Folder        | Files | Result                                                                                                                                                                                                                                        |
| ------------- | ----- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Editing       | 8     | 49 passed                                                                                                                                                                                                                                     |
| Agencies      | 27    | 358 passed                                                                                                                                                                                                                                    |
| Tenancy       | 5     | 39 passed                                                                                                                                                                                                                                     |
| Audit         | 8     | 50 passed                                                                                                                                                                                                                                     |
| Erasure       | 29    | 342 passed                                                                                                                                                                                                                                    |
| Unit          | 28    | 223 passed                                                                                                                                                                                                                                    |
| Strategy      | 105   | **first run: 1 failed** (`StrategySchemaTest`: the rollback could not drop `handoff_briefs`, because `editing_jobs` points at it; SQLite did not show this). Fixed in `badb001d`; that file then passed 10 of 10. All the other files passed. |
| Waves         | 18    | 208 passed                                                                                                                                                                                                                                    |
| Notifications | 18    | 378 passed                                                                                                                                                                                                                                    |
| Console       | 13    | 119 passed                                                                                                                                                                                                                                    |
| LockProofs    | 8     | 64 passed (PL-7.1: 6)                                                                                                                                                                                                                         |
| TestHelpers   | 17    | 146 passed                                                                                                                                                                                                                                    |
| Database      | 8     | 35 passed                                                                                                                                                                                                                                     |

PostgreSQL 18, container `pl71-pg18`, database `pl71_test`: all 8 LockProofs files, 64 passed (PL-7.1: 6; PL-6.3: 10).

Other checks:

- Pint `--test` passed on the whole API.
- Larastan on the whole project: no errors (39 typing errors in the new tests were fixed before this).
- Main SPA: notification, board and architecture specs, 1690 passed (targeted, not the full suite).
- Typecheck clean for `packages/api-client`, `apps/main`, `apps/admin` and `apps/portal`.
- ESLint clean on the changed main files.

Walk baselines: no page changed in this stage. The frontend change is limited to:

- notification registry entries;
- bell icons;
- one history line;
- locale strings, which appear only when an editing bell or event exists, and none can exist with the flag off.

The walk baselines were **not run locally**. CI's two walk jobs on push B are the proof, cited in the deploy log.

Break-reverts: see `docs/reviews/pl-7-1-break-reverts.md`, step B. There are 30 gates in 32 runs, each restored byte-identical. Two first runs stayed green and the tests were fixed; both are named there.

### Changes from the plan, and why

1. **The brand kit is in PL-7.1** (the prompt's B(e)). The plan had it in PL-7.2, uploaded with a single presigned PUT. It uses the resumable upload instead, because a 500 MB file needs parts.
2. **E9 (an editor removed while holding a job) does not apply.** There is no member-removal path in the product today. When one is built, it must release the editor's jobs.
3. **"Give back only before the first upload"** comes in PL-7.2, which is where uploads are built. Today an editor can give back their own job at any time.
4. **Bell texts and registry entries were added now**, although the screens come later. CI's registry and parity specs require every notification type to have a template, an icon, a destination and 24 locale strings. They are registered with destination `list`, no preference row and recipient `agency`. The registry spec has a narrow, named exemption, `PL71_EDITING_NO_SCREEN_YET`, which allows `list` for these 7 types until the editor screens exist.
5. **The board event key was renamed** from the plan's wording to `wave_creator.editing_started`. The board history translates only keys of the form `wave_creator.*`; any other key would have shown raw.
6. **Erasure covers creators only.** `ErasureEngine` and `SubjectSet` resolve creator accounts only: an agency user, editors included, throws `SubjectNotErasable`. An agency user's row also cannot be deleted, because its foreign keys restrict it. So "a former team member" (R2) is shown only when an author's account row is gone and the foreign key is set to null. **No product path does that today.** The read side is built and tested by nulling the column directly.
7. **No normal-campaign test.** Editing jobs are born from footage, and footage needs a hand-off brief, so a campaign without a brief has no path to a job.
8. **A job's due date is always set.** `go_live_on` is NOT NULL on the wave, so the "no due date" branch the plan described cannot be reached. It was dropped, not tested.
9. **Two proofs were dropped as impossible in a test.** A LogicException ("called outside a transaction") cannot be reached under `RefreshDatabase`, which always holds a transaction. It is **not proven**.
10. **PL-6.3's lock-proof helper ignores a user override.** Found while building `lp71Job`; recorded as tech-debt row 135. Not changed in the closed PL-6.3 test.
11. **Two existing pins gained the editing routes** (`9a390628`). `GetsNeverWriteTest` now fills `waveUlid` and runs with every flag on. Its new control proves the editing GET answered 200 on both waves, so the "no write" check is real for it. `WaveApiTest` B1 leaves out `editing.*` routes, which have their own pin. A third pin, `StrategySchemaTest`, gained the four editing migrations in `badb001d`.

### Not run, not read, not proven

- **Not run:** the full suite locally (CI is the full run). The walks locally. The main SPA full vitest suite (targeted specs only). PG17 test runs (R7 asks PG17 for rehearsals only).
- **Not proven:**
  - "A former team member" through a real product path (none exists; see change 6).
  - The LogicException guard (change 9).
  - The PL-6.3 lock proofs as the admin (tech-debt row 135).
  - The 24 locales' wording (machine-written, row 136).
  - Each intermediate commit on its own (only the tip was tested).
- **Not built:** a sweep for abandoned brand-kit uploads (tech-debt row 137).
- **Know before the flag goes on:** the "job assigned" mail links to `/editor/jobs/<job>` in the agency app, and that page is built in Stage 2. The flag must stay off until the editor screens exist.
- **Not read:** the documents outside the prompt's reading list (as step A).
- **Machine-written:** every new string in the 24 locales.

### Throwaway databases and containers (state at the end of step B)

| Container   | Server                         | Databases                                            | State                                                              |
| ----------- | ------------------------------ | ---------------------------------------------------- | ------------------------------------------------------------------ |
| `pl71-pg16` | PostgreSQL 16, 127.0.0.1:55416 | `pl71_test` (test runs), `pl71_mig_test` (rehearsal) | see the deploy log entry and the final report for what was dropped |
| `pl71-pg17` | PostgreSQL 17, 127.0.0.1:55417 | `pl71_mig_test`                                      | as above                                                           |
| `pl71-pg18` | PostgreSQL 18, 127.0.0.1:55418 | `pl71_test` (lock proofs), `pl71_mig_test`           | as above                                                           |

All three containers were created in this session. `catalyst`, `catalyst_demo` and the `catalyst-*` containers were not touched.

## Addendum, 2026-12-08: push B's CI, the memory limit and push C

### What happened

- **Push A** (tip `468ab092`, CI run 47946895194) was red on one test: `Pl61AgencySignalsTest` pins the keys of `/me`'s feature list, and step A added `editing`. Its folder, `tests/Feature/Modules/Strategy`, was **not run locally** before push A, because step A's checks did not include it. The fix, `c48e1d4a`, went out in push B.
- **Push B** (tip `cff5c045`, CI run 47962765672):
  - 9 of 10 jobs were green.
  - The PostgreSQL Pest job was red with **no test failing**: 599 files passed and none failed. Then PHP hit `memory_limit=1G` while Pest wrote its result cache, and the process stopped with exit code 255 before printing a summary.
  - The whole-suite PostgreSQL run is therefore **not proven complete** for push B.

### Pedram's word (2026-12-08) and what was done

Pedram gave his word for a third push, under five conditions:

1. **Memory to 2G for the PostgreSQL Pest run only.** The run's limit lives in `apps/api/composer.json` (`test:pg`), now `-d memory_limit=2G`. `.github/workflows/ci.yml` was **not changed**: its PostgreSQL step only calls `composer test:pg`, and the one `1G` in that file (line 139) belongs to the SQLite hermeticity run, which stays as it was. **Difference from the word:** the word named both files; only `composer.json` holds the PostgreSQL limit. No test was skipped, split or weakened.
2. **Peak memory printed at the end.** `test:pg` now loads `apps/api/tests/Support/peak_memory.php` (`-d auto_prepend_file=`). When the process ends it prints `[peak-memory] <MB> peak of memory_limit <limit>`, including after a fatal error.
   - Checked locally on PG16, `pl71_test`, with `EditingFlagOffTest.php`. At 2G it printed `78.5 MB peak` and the file passed (2 tests).
   - At a forced `40M` the process died on the memory limit, as CI did, and the line still printed (`38.5 MB peak`).
   - Pint and Larastan are clean on the new file.
3. **Tech-debt row 138:** the editing tests use about 0.88 MB per test against 0.36 MB for the Waves folder. The row says how this was measured. A leak is neither shown nor ruled out.
4. **The rule:** `docs/WORKING-PROCESS.md` §4.1 gains item 10, and `CLAUDE.md` §4 gains one line pointing to it. A chunk that adds a feature flag, or a `/me` feature key, also runs `tests/Feature/Modules/Strategy` before the push.
5. **Push C:** pushed without waiting for CI, as ruled.

**Push C CI: started, result not yet known.** The tip and the run id are in the final report of this session. The next session checks the result first thing. If it is green, it cites the `[peak-memory]` line from the PostgreSQL job and closes the chunk.

### Containers and databases (state at push C)

`pl71-pg16`, `pl71-pg17` and `pl71-pg18`, each holding `pl71_test`, are **kept** for the screens stage, as ruled. `pl71_mig_test` was dropped on all three after the rehearsals.

## Stage 2 (2026-12-08): editor screens, agency editing screens, member removal

Prompt: "PL-7.1 STAGE 2: EDITOR SCREENS, AGENCY EDITING SCREENS, AND MEMBER REMOVAL. NO PUSH." Start tip `85394685` (= origin/pl,
`0 0`, clean).

### Part 0 — CI at the start tip

Run 47973139255 on `85394685`: all ten jobs green (Walks agency 126, Walks creator 146, Backend hermetic + SQLite, Backend quick,
Backend PostgreSQL whole suite, Frontend, Portal, E2E main, E2E portal, E2E admin). The PostgreSQL job printed
`[peak-memory] 994.0 MB peak of memory_limit 2G`. The job was still running at the start; it was read again after Part 1.

### What was read for Stage 2

In full: `docs/reviews/pl-7-plan.md`, this file, `docs/WORKING-PROCESS.md` §4.0 to §4.2. Figma file `lYy90qzKk029vjoVCPExs2`: frame 01
read with `get_design_context` in full; frame 02's code came back cut off after the "Files for this job" rail, so its Creator and
Questions cards were read from the frame's screenshot only (recorded in `pl-7-1-design-differences.md`).

### Part 1 — the editor's side (commit `1fadf4f4`)

- The web wall: `requireNotEditor` on all 35 agency-shell routes (after `requireAgencyUser`, before any MFA gate); `requireEditor` on the
  seven editor routes; an editor at "/" lands on My jobs, at any other agency address on a plain "not available" page. The
  architecture tests pin both sets (the route parser was taught that a wrapped guard list ends with an indented `]`).
- `EditorLayout` (its own shell, not the agency shell with items hidden): My jobs, Open pool (with the open count), Settings. With
  `editing_enabled` off it shows one sentence and keeps only Settings and sign-out, with no `editing/*` request. It lives in
  `modules/agency/layouts/` because only that module may import the agency theme; pinned on purpose in `agency-frozen.spec.ts`.
  `App.vue` gains the `editor` layout branch and is re-pinned on purpose in `shared-tokens-frozen.spec.ts` (no token or style change).
- My jobs (frame 01), Open pool (Claim; "Another editor took this job a moment ago." when someone was faster), the job page (frame 02:
  spec, notes, script in the local language with English, the approved clips beside each block with play in page and the footage
  rule's sentence when the browser cannot play, "what I actually said", extras, brand kit, one link per file asked for at that
  moment, "Download everything" one after another, script-changed banner, on hold, Start and Give back, questions thread), personal
  Settings (language, look, notification preferences, two-step sign-in).
- Strings: 148 keys under `app.editing`, in `en` and the 23 other locales (machine-written, not checked by a native speaker).

### Part 2 — the agency side (commit `488d9b22`)

- Team page: the invite dialog offers Editor only with `features.editing` on; the two editor refusals are plain sentences
  (`invitation.editor_must_be_new` under the address, the same words whatever the address is; `invitation.role_not_available` under
  the role). The accept page shows one plain card for either. The Team filter gains Editor with the flag on.
- The wave's Editing tab (no frame, ruling R4): `waves.editing`, reached from an "Editing" button on the wave page. Jobs with stage,
  editor (or "In the open pool"), due day; a job panel with Assign / Reassign (active editors from the members list), due day, notes and
  the questions thread; the wave's editing settings (the fixed fields and "edits due N days before go-live"). What a viewer may do
  comes from each job's `can`; staff read only.
- The brand page's Editing kit: list, download (a link at that moment), upload with the existing footage uploader (adapter
  `kitUpload.ts`, the uploader itself unchanged), the 500 MB cap refused before any request, remove after a confirm.
- The board: nothing new was needed. The card moves to In edits when an editor is on the job (step B, `EditingAssignments::putOn`),
  the move's history line reads "an editor started work on the footage", and the agency's re-film is refused with "Editing has started
  on this footage, so a re-film can no longer be asked here." (PL-6.3 `FootageReviewDialog`). Proven by the existing step-B Pest tests
  and `footageLogic.spec.ts`; not walked yet.
- Flag off: no Editing button, no kit card, no Editor in the invite or the filter, no node and no `editing/*` request (specs for each,
  break-reverted F-1 to F-4).
- A defect found and fixed before commit: the first build of the Editing page drew its settings card, and so asked for the settings,
  in the moment before the flag-off redirect. The page now draws nothing with the flag off (break-revert F-4).
- Strings: 42 more keys (`app.editing.kit`, `app.editing.agency`, the Editor role, the invite and accept refusals), all 24 locales,
  machine-written.

### Questions for Pedram from Parts 1 and 2

1. "Start" in the prompt: the backend has no separate start. The card moves to In edits when an editor is on the job (claimed or
   assigned, plan Q4). On the job page "Start editing" on a pool job is the claim. An assigned job is already "started" in that sense,
   so the walk world's "one assigned, one started" are the same state on the board. Recorded, not changed.
2. The plan's line "the card drawer shows In edits · <editor>" needs the editor's name in the board payload, which it does not carry.
   Not built in Stage 2; the Editing tab shows the editor.

### Part R — stopped before building

The read the prompt asks for first is in `pl-7-1-member-removal.md`. R-4 (re-invite gives a new membership) cannot be built without
changing the existing `agency_users` unique index, so Part R stopped there, as the prompt says. No removal code, flag, migration, mail
or admin screen was written. Parts 3 and 4 were not started: the walk world, the admin E2E spec and the merge checklist all include
removal, and building them before the ruling would mean doing them twice.

### Runs in Stage 2 (Parts 1 and 2)

- Vitest by folder, `VITEST_MAX_WORKERS=2`, apps/main: `src/modules/editing`, `src/modules/agency-users`, `src/modules/brands`,
  `src/modules/waves`, `src/core/i18n`, `tests/unit/architecture`, `tests/unit/modules/agency`, `tests/unit/core/router`: 155 files,
  2135 tests, all passed (after Part 2, before its commit).
- `packages/api-client`: `tsc --noEmit` clean; Vitest 11 files, 249 tests passed.
- vue-tsc: apps/main, apps/admin, apps/portal clean (admin and portal after Part 1, since `AgencyRole` widened; main after each part).
- ESLint: apps/main whole project exit 0 after Part 1 (14 warnings, none in touched files); touched folders exit 0 after Part 2.
- Prettier: every touched file written; the locale files checked clean.
- Break-reverts: W-1 to W-3, C-1, C-2 (Part 1); E-1 to E-3, F-1 to F-4, C-3 (Part 2). See `pl-7-1-break-reverts.md`.

### Not run, not read, not proven

- No Pest run: Stage 2 changed no backend file. Not run: `src/composables`, apps/admin unit tests (admin source unchanged; its type
  check was run), the walk baselines, any Playwright spec, any real-browser check, the frame comparison in a browser.
- The board's In edits and re-film refusal: proven by the earlier tests only, not walked.
- The 23 non-English translations: machine-written, checked for keys and placeholders only.
- Not proven in a browser: playing a clip in the page, the one-after-another downloads, the kit upload against a real object store.

### Throwaway databases, containers and files (Stage 2)

None created: no database, no container, no server started. Scratch files only, in the session scratchpad (translations and copies
used for the break-reverts).

## Stage 2, continued (2026-12-08): Part R built (with ruling 1), Part 3, Part 4

The section "Part R — stopped before building" above is kept as written. Pedram's rulings of 2026-12-08 (1: option B, re-activate the
old row; 2: "Start" is taking the job; 3: no editor name on the board card) are in `pl-7-plan.md`, and Part R was built with them.

### Part R — member removal (commit `ea0213f5`)

What was built, the rules as built, the races and the ruling-2 finding are in `pl-7-1-member-removal.md` (STATUS BUILT). In short:
the platform admin's "Remove from agency" in the admin app (reason required, 10 to 2000 characters, kept only in the audit log); the
last admin refused; the existing soft delete; an editor's unfinished jobs back in the pool in the same transaction; one mail; audit
`agency.member_removed` (with the reason) and `agency.member_returned`; flag `member_removal_enabled`, off by default. Lock proofs
E9a to E9d, R1a to R1c and a control: 8 passed on PostgreSQL 16 and on 18. Break-reverts R-1 to R-7 and U-1.

Ruling 2 (as built, reported, not changed): when a job goes back to the pool the board card stays In edits and re-film stays refused
(tech-debt 140; the test "ruling 2, AS BUILT" pins today's behaviour).

### Part 3 — the walk world, the browser pass, the specs

- **Walk seeder** `Pl71WalkSeeder` on top of the PL-6X.2 walk:
  - two editors in agency A (Edna, Eli) and one in agency B (Erik), on reserved example domains (`@pl71-walk.example.test`,
    `@pl71-walk-b.example.test`);
  - Filip's job in the pool, Hana's assigned to Edna, Dana's started (claimed) by Eli with the script changed after;
  - Nora's two jobs on hold; the wave's editing spec; the brand kit with two files;
  - agency B with exactly one admin.
  - Command `walk:seed-pl71 {password} {--addresses=}`; the password is the argument for that run only and is in no file.
  - `Pl71WalkCleanupSeeder` removes its own rows and objects only.
  - Test `Pl71WalkSeederTest` (5 tests).
- **Fixed in this part** (each with a test and a break-revert, P-1 to P-6):
  - the editor's menu covered the page at 390;
  - the admin member count left editors out, and the admin Members filter had no Editor choice;
  - the editors were not on a reserved domain;
  - the clean-up failed on the board history line an editor's start wrote.
- **Walk stack** `/Users/pedram/pl71-walk`:
  - database `pl71_walk` on `pl71-pg18`; object store `pl71-minio`; mail catcher `pl71-mail` (web 8125);
  - API 8000, main 5173, admin `localhost:5174`, portal 5175;
  - started by `start.sh` with the pids in `logs/pids.txt`, stopped only by `stop.sh` (those pids);
  - `media:check-store` printed "The object store takes uploads.";
  - `addresses.txt` has no password.
  - The PL-6X.2 stack's recorded pids were not running, so nothing was stopped there.
- **Browser pass and frames:** `pl-7-1-design-differences.md` (what was read, what was not, the two difference tables).
- **Playwright** (`apps/main/playwright.pl71.config.ts`, specs in `apps/main/playwright/pl71/`, database `pl71_e2e`, each run alone):
  - `pl71-editor.spec.ts`, 3 passed:
    - sign-in lands on My jobs;
    - every agency address from the router file shows "not available" (the root opens My jobs), with a staff control;
    - claim and a file link made at that moment, and the second editor told the job was taken.
  - `pl71-admin.spec.ts`, 2 passed:
    - removal with a reason;
    - the editor refused at once (200 before, 404 after);
    - the job back in the pool;
    - the last admin refused.
  - Both run in CI's `e2e-main` job (new MinIO service and two steps).
- **The walk database's state:** the browser pass removed Edna in `pl71_walk` and enrolled the platform admin's two-step sign-in. The
  walk is therefore rebuilt from fresh before Pedram's walk (see the report).

### Part 4 — runs

Pest (serial, `-d memory_limit=1G`), each folder alone:

| Folder                                | SQLite (memory)                                                     | PostgreSQL 16 (`pl71_test`) |
| ------------------------------------- | ------------------------------------------------------------------- | --------------------------- |
| `tests/Feature/Modules/Editing`       | 48 passed, 1 skipped (before the walk test); the walk test 5 passed | 54 passed                   |
| `tests/Feature/Modules/Agencies`      | 378 passed, 1 skipped                                               | 379 passed                  |
| `tests/Feature/Tenancy`               | 41 passed                                                           | 41 passed                   |
| `tests/Feature/Modules/Admin`         | 358 passed                                                          | 358 passed                  |
| `tests/Feature/Modules/Notifications` | 378 passed                                                          | 378 passed                  |
| `tests/Feature/Modules/Strategy`      | 848 passed, 44 skipped (after the fix below)                        | 890 passed, 2 skipped       |
| `tests/Feature/Modules/Audit`         | 50 passed                                                           | 50 passed                   |
| `tests/Feature/Modules/Erasure`       | 341 passed, 1 skipped                                               | 342 passed                  |
| `tests/Feature/Modules/LockProofs`    | 72 skipped (PostgreSQL only)                                        | 72 passed                   |
| `tests/Feature/Console`               | 119 passed                                                          | 119 passed                  |
| `tests/Unit`                          | 223 passed (after the fix below)                                    | 223 passed                  |

- PostgreSQL 18: `Pl71LockProofsTest` 6 passed (the claim path changed in Part R), `Pl71RemovalLockProofsTest` 8 passed.
- Two failures found and fixed:
  - `tests/Unit` failed once: the access-ended mail was not on the mail-guard allowlist. It is now listed as an account notice
    (P-4).
  - `Strategy` failed once: the PL-7.1 clean-up was not named in the walk clean-up rule. It is now named as own-rows-only (P-5).
- Vitest by folder:
  - apps/main: `src/modules/editing` 67, `src/modules/agency` 72, `src/modules/agency-users` 34, `src/modules/brands` 140,
    `src/modules/waves` 131, `src/modules/auth` 516, `tests/unit/modules/agency` 295, `src/core/i18n` 402, `src/composables` 54,
    `tests/unit/architecture` 996;
  - apps/admin: `src` 478, `tests/unit` 284;
  - `packages/api-client` 249.
  - All passed.
- Pint: passed.
- Larastan, whole project: 0 errors. It found 9 in `MemberRemovalTest` (nullable lookups, committed in `ea0213f5`), now fixed.
- vue-tsc: main, admin and portal exit 0.
- ESLint:
  - whole project for apps/main, apps/admin, apps/portal and the four packages: exit 0 each;
  - the PL-7.1 Playwright files: exit 0, and `tsc --noEmit --strict` clean.
- Prettier: every touched file.

### Not run, not read, not proven (Parts R, 3 and 4)

- **Not run:**
  - the full suites (CI runs them);
  - PostgreSQL 17 for anything in Stage 2;
  - the agency and creator walk baselines;
  - the e2e-main job's new steps in CI (CI has not run them; they ran locally only, against the walk's MinIO).
- **Not break-reverted:** the two Playwright specs (their gates were broken at unit level).
- **Not read:** the pictures named in `pl-7-1-design-differences.md` as not read.
- **Not reached in a browser:** the Team page's Editor invite (Ada was sent to two-step set-up first), and the board card In edits.
- **Not proven:**
  - the 23 machine-written translations;
  - that the mail arrives in a real inbox (seen in the local catcher only: "Your access to PL-3.2 Walk Agency A has ended.");
  - what a removed person with no agency should see (tech-debt 142; seen in the browser: the empty agency shell).
- `npx --yes prettier@3 --version` was run once by mistake earlier in Part R. It may have fetched the package into the npx cache; the
  repository's own Prettier was used for every check.

### Throwaway databases, containers and files (end of Stage 2)

- **Containers:**
  - `pl71-pg16`, `pl71-pg17`, `pl71-pg18` (from Stage 1);
  - `pl71-minio` (127.0.0.1:9211, bucket `pl71-media`) and `pl71-mail` (SMTP 1126, web 8125), new in Part 3.
- **Databases:**
  - `pl71_test` on pg16, pg17 and pg18 (tests);
  - `pl71_walk` and `pl71_e2e` on pg18.
- **Files:**
  - `/Users/pedram/pl71-walk` (env.sh and `.minio.env` mode 600, scripts, logs, shots, `addresses.txt`);
  - `/tmp/pl71/` (ids for the specs);
  - `apps/main/test-results/` (Playwright output, not committed);
  - scratch files in the session scratchpad.
- The walk password and the platform admin's two-step secret for the browser pass were kept only in mode-600 files in the session
  scratchpad, never printed, and are deleted at the end of the session.

## Walk fixes (2026-12-08): after Pedram's walk

Pedram's walk findings, his rulings, the causes of A1 and A2 and the full runs are written in Part C of this close-out. Each item's
own record is added here as it is committed.

**Pedram's walk (2026-12-07 to 08) and his rulings, in short:**

- **A1 (serious):** after Pat removed Edna, her open tab showed the agency layout with its whole menu; Settings loaded for ever;
  Team asked for two-step sign-in. Ruling: a signed-in person with no active agency membership and no creator profile gets one
  plain page, "You no longer have access to a workspace", with Sign out, on every address. No agency layout, no editor layout, no
  menu item, no agency request. The agency pages need an active membership whose role is not editor; the editor pages an active
  editor membership.
- **A2:** the removal mail and the new invitation did not appear in the catcher at `http://127.0.0.1:8125`. Find the cause, fix it,
  prove both arrive through the real screens.
- **A3:** purely visual: make My jobs (frame 01) and the job page (frame 02) match their frames. No change to behaviour.
- **A4:** questions in the shared comments panel of the strategy and script steps.
- **A5:** one "Download everything", top right, with its hint; "Download clips" only for 2 or more clips.
- **A6:** the wave's editing settings in rows, the texts full width.
- **A7 (ruling 2):** a job back in the pool returns the creator's card from In edits; re-film possible again (tech-debt 140).

### A1 — no workspace, no agency shell (commit `e0b794e5`)

- **The cause, on the web side:** the agency pages' guard let through anyone who was not an editor. A removed member has no role,
  which is "not an editor", so the agency layout and its menu were drawn, and each page then asked the API, which refused.
  Settings waited for an answer that never came; Team's own guard asked for two-step set-up before any role check.
- **The fix** (`apps/main/src/core/router/guards.ts`):
  - a signed-in person with no workspace (no live agency membership, not a creator) goes to `/no-workspace` before any other
    guard runs, on every address that needs a sign-in. So no layout, no menu, no request and no two-step prompt can come first;
  - the agency guard needs an active membership whose role is not editor; the editor guard an active editor membership;
  - while a page is open, a 404 under the current agency asks `/me` once, and the tab moves to the no-workspace page
    (`apps/main/src/core/api/membershipLossPolicy.ts`).
  - The page: `NoWorkspacePage.vue`, the sentence and Sign out; new strings in 24 locales, machine-written except English.
  - Tech-debt row 142 closed.
- **What `/me` returns for such a person:** the user with no agency membership and no role. In the browser run below, no API
  answer after the removal named agency A (`/me` included). No server change was needed.
- **The open tab, in a real browser on the walk stack** (`/Users/pedram/pl71-walk/a1-a2.mjs`, log
  `/Users/pedram/pl71-walk/logs/a1-a2-1600.log`), for Edna (editor), the manager and Sam (staff), each removed by Pat while their
  tab was open:
  - before the removal: their own layout, no no-workspace page;
  - the next click (the next navigation and request): `/no-workspace`, no menu, no two-step prompt; the same after a reload;
  - every address (44): the no-workspace page, no menu, no two-step prompt;
  - **every agency request the tab made after the removal was refused:** Edna 1 (`GET …/editing/jobs` → 404), the manager 3
    and Sam 3 (`GET …/brands` → 404). The other API requests were `GET /api/v1/me` (200) and
    `GET /api/v1/auth/impersonation/status` (200, then 429 from its own limit as the run opened 44 addresses in a row).
  - **No answer after the removal named agency A: 0.** Nothing leaked.
  - Each 404 body was 22,779 bytes: the walk stack runs with debug on, so the error carries its trace. Its text did not name agency
    A. In production debug is off and the body is the short `not_found`.
- **A removed admin:** not run in a browser. Agency A has one admin, and the only admin cannot be removed (that refusal is
  `pl71-admin.spec.ts`). The guards look only at whether a live role exists, so the role removed does not matter. The unit tests
  cover a person with no membership at the agency pages, the editor pages and the Team page.
- **Tests:**
  - `guards.spec.ts`, `no-workspace-every-address.spec.ts` (every route that needs a sign-in, read from the router),
    `membershipLossPolicy.spec.ts`, `NoWorkspacePage.spec.ts`;
  - `MemberRemovalTest` (`/me` after a removal);
  - the browser checks in Part B (`pl71-noworkspace.spec.ts`).
- **Break-reverts:** A1-1 to A1-3 in `pl-7-1-break-reverts.md`, one of them in the browser.

### A2 — the two mails (the walk stack; product part in commit `e0b794e5`)

- **The cause:** the walk stack's queue worker died during `migrate:fresh` in `reseed.sh` (its database went away under it) and
  was not started again. Both mails are queued, so they waited in the jobs table and never reached the catcher. The catcher
  address in the walk notes was right (`http://127.0.0.1:8125`, SMTP 1126), and the product sent nothing wrong.
- **The fix, outside the repository** (`/Users/pedram/pl71-walk/`): `reseed.sh` stops the worker before the rebuild and starts it
  after; `worker.sh` starts the worker again if it ever stops.
- **Found on the way, a product bug, fixed with a test:** a signed-in person who opened the invitation link (for example a
  removed member on the no-workspace page, invited again) was sent home and the invitation never opened. Such a person now goes
  on to the invitation page with the token and agency forwarded unchanged (`requireGuest`, `guards.spec.ts`; break-revert A2-1).
- **Proved:**
  - on the walk stack (same log as A1): "Your access to PL-3.2 Walk Agency A has ended." reached the catcher for Edna, the manager
    and Sam; Ada's new invitation to Edna reached it as "You've been invited to join PL-3.2 Walk Agency A on Catalyst Engine".
    The script stopped after that, at reading the link out of the mail (a fault in the script, not the product); the accept step
    was done by `a2-accept.mjs`. Its pictures, both read: `a2-edna-accept-1600` (the invitation page, "You're being invited to
    join PL-3.2 Walk Agency A as Editor") and `a2-edna-back-1600` (after accepting, Edna on My jobs with the editor menu).
    Not read: `a1-*-after-click-1600`, `a1-*-reload-1600`, `a1-editor-no-workspace-1600`, `a2-ada-team-1600`,
    `a2-ada-invite-1600` (their state is in the log).
  - in Playwright, `pl71-mails.spec.ts` (Part B): both messages arrive in that catcher through the real screens; in CI the job
    has its own Mailpit.

### A3 — the design pass (commit `9d8b2d56`)

- Purely visual, on My jobs and the job page: quiet card borders on the surface colour, the frames' type sizes, the table head
  band, the step bar, the spec labels, file rows with a kind tile, and 104 by 150 clip tiles that close the empty band in the
  hook cards. No change to behaviour, routes, requests or data.
- What changed and what still differs is in `pl-7-1-design-differences.md` (the dated addenda for A3 and A5).
- No gate of its own. The colour gate it tripped is fixed under A4.

### A4 — questions in the comments panel

- **The component:** `CommentsBox` from `@catalyst/client-view` (`packages/client-view/src/components/CommentsBox.vue`, with its
  `CommentThread.vue` and `createCommentStore`). It is the panel the strategy sections (`SectionClientStrip`) and the script step
  (`ScriptClientPanel`) use for their comments: one button with a count that opens and closes the panel, which grows with the thread.
- **Where:** the editor's job page (`EditorJobPage.vue`, the questions card) and the agency's Editing page (`EditingJobPanel.vue`),
  through one wrapper, `apps/main/src/modules/editing/components/EditingQuestions.vue`. `EditingThread.vue` and its spec are removed.
- **What the panel needed, all opt-in, so every existing use is unchanged** (pinned by
  `packages/client-view/tests/unit/commentsBoxOptions.spec.ts`):
  - `variant="team"`: the agency's look without the "Visible to the client" label;
  - `flat`: one count instead of the Open and Resolved pills, no group heading, no Reply;
  - `readOnly`: no composer (staff);
  - `max`: the limit (the questions' API allows 2000; the comments' 4000 stays the default);
  - `texts`: the host's words ("Questions", "No questions yet.", "Message removed").
  - In `write.ts` the anchor gains a `host` kind, used only by the editing adapter. The portal's query builder narrows it out
    (`apps/portal/src/api/portalApi.ts`); the portal never makes one.
- **The calls are the job's own** (`apps/main/src/modules/editing/questionsApi.ts`):
  - `messages`, `postMessage` with its request id, and `removeMessage`;
  - each message becomes a thread of one comment;
  - a request id is kept on a network failure, a 429 or a 5xx, so a retry cannot make a second message;
  - a 403 (the job is no longer this person's) asks the page to read the job again;
  - answer, reply, edit, resolve and reopen are not offered.
- **No new behaviour:** the same messages, order, "A former team member", removed messages kept without text, delete only on one's
  own live message, read-only for staff.
- **Differences from the old thread, said plainly:**
  - the time shows as the panel shows it for comments;
  - a refused send shows the panel's own error sentence, not the editing module's wording.
- **Tests:**
  - `EditingQuestions.spec.ts` (11);
  - `WaveEditingPage.spec.ts` (staff: no composer, with the manager as the positive control);
  - `EditorJobPage.spec.ts` (the panel is on my own job; no questions on a pool preview);
  - `commentsBoxOptions.spec.ts` (6).
- **Break-reverts** (each restored, `git diff` checked):
  - `flat` no longer hiding Reply → red in `commentsBoxOptions.spec.ts`. The first run stayed green because the actions row hides
    itself when nothing can be resolved, so a resolvable thread case was added; with it, red.
  - `readOnly` no longer hiding the composer → red in `commentsBoxOptions.spec.ts`, `EditingQuestions.spec.ts` and
    `WaveEditingPage.spec.ts`.
- **Found while checking:** the architecture gate `no-hard-coded-colors` was red from A3 (`9d8b2d56`): the clip tile's play disc used
  a literal colour. It now uses the theme's background at 55 % and the surface's text colour. The gate is green again.
- **Not yet done for A4:** the browser check on the walk stack. It is in Part B.

### A5 — downloads

- **What changed** (`EditorJobPage.vue`):
  - one "Download everything", top right, with the queue's hint under it;
  - the files card's own "Download everything" and its hint are removed;
  - the progress line no longer repeats the hint;
  - on a hook or line, "Download clips: n" shows only for 2 or more files; one file has only its tile's Download.
- **Behaviour unchanged:** the same queue, one link per file, made at that moment.
- **Tests** (`EditorJobPage.spec.ts`):
  - one button, in the header, with the hint, and none in the files card (positive control: the card's own kit download);
  - one file: only the tile's Download;
  - two files: "Download clips: 2", fetching both in turn.
- **The Playwright claim test** now clicks a clip's own Download (`pl71-editor.spec.ts`). A block's button may no longer be there
  when each block has one clip.
- **Break-revert:** the block button's condition put back to "1 or more" → red in "a hook with one file …"; restored, `git diff`
  checked.
- **Not yet done:** the browser check (Part B).

### A6 — editing settings on the wave's Editing page

- **What changed** (`WaveEditingSpecCard.vue`). The form reads in rows:
  1. the formats;
  2. the three numbers (shortest, longest, days before go-live), compact and side by side (two to a row at 390);
  3. Subtitles, Placement and End card, each full width, multi-line, growing with its text, with a counter "n / 300".
- **The limit is the stored one:** `wave_editing_settings` stores each as varchar 300, and the API checks `max:300`.
- **Behaviour unchanged:** the same fields, the same save with the revision, the same read-only for staff.
- **Tests** (`WaveEditingPage.spec.ts`):
  - the numbers are number inputs in one row, each without a text area;
  - each text is a text area, outside that row, with maxlength 300 and its counter ("0 / 300", "10 / 300");
  - the save test now types into the text area.
- **Break-revert:** the limit set to 299 → red; restored, `git diff` checked.
- **Not yet done:** the browser check (Part B).

### A7 — a job back in the pool (ruling 2, tech-debt 140)

- **The rule** (`EditingJobs::cardBackIfIdle`, `WaveCreatorBoardRules::backFromEdits`). After a give-back (by the editor or the
  agency) or a removal of the editor, the creator's card goes back from In edits when:
  - none of the creator's jobs in that wave is in work. In work means an editor is on it, or a cut is uploaded: the states in
    review, changes requested and approved, which only PL-7.2 reaches;
  - the card is still In edits. A card moved on by hand stays.
- **Where it goes:** the column its own "editing started" move came from, read from `board_card_movements.from_column_id`. That
  is Submitted in the normal flow, and Filming when it was there.
- **History and audit:**
  - one history line, `wave_creator.editing_returned` ("the footage went back to the editing pool", new in all 24 locales,
    machine-written);
  - one `wave_creator.card_moved` audit entry with trigger `editing_returned` (ids only).
- **Re-film works again** once the card is back. The job check (`EditingJobs::follow`) now refuses a re-film while any job of the
  brief is in work, a cut included, so "unless a final ad has been uploaded" holds in PL-7.2 without a change.
- **A new claim** moves the card to In edits again (the existing rule), and re-film is refused again.
- **Locks:** nothing new is locked.
  - The card moves under the wave lock that give-back and removal already hold.
  - Every write that puts an editor on a job (claim, assign) takes that wave lock first, so the "no job in work" read cannot change
    before the commit.
- **Tests on SQLite:**
  - `EditingBackToPoolTest` (6): give-back, take-off and removal; the column it came from; a new claim after the return; another
    job in work; a cut uploaded; a card moved by hand. Each "stays" has its "moves" control.
  - `MemberRemovalTest` "ruling 2 (walk fix A7)" replaces the AS BUILT test.
- **Two-connection proofs** (`Pl71BackToPoolLockProofsTest`, PostgreSQL 16 and 18, 6 of 6 on each):
  - B1, B2: a give-back or a removal against a re-film;
  - B3, B4: a give-back or a removal against a new claim of the same job;
  - B5: a held give-back makes a claim wait, then it wins;
  - B6: a held give-back; the re-film reads the committed card and is refused at once, and after the commit it goes through.
  - Which outcome each race took was not recorded. The assertions accept either outcome and check that the board and the job
    agree.
- **The existing PL-7.1 proofs still pass on PostgreSQL 16:** `Pl71LockProofsTest` 6 of 6, `Pl71RemovalLockProofsTest` 8 of 8.
- **Break-reverts:** A7-1 to A7-5 in `pl-7-1-break-reverts.md`.
- **Not yet done:**
  - the browser check of the board card after a give-back (Part B);
  - the Playwright case (Part B);
  - PG17 for the new proofs (Part C).

### Part B — the walk world and the browser pass

- **The walk world** (`pl71_walk` on `pl71-pg18`) was rebuilt with the seeders, then pictures were taken with a headless Chromium
  (`/Users/pedram/pl71-walk/shoot.mjs`) at 1600 and 390, signed in as Edna (editor), Eli (editor) and Ada (agency admin).
- **One fix came from it** (commit `5fae536f`): at 390 the wave's jobs table pushed the whole page sideways (its Manage column).
  The table now scrolls inside its card (`WaveEditingPage.vue`). Test in `WaveEditingPage.spec.ts`; break-revert B-1.
- **A7 on real screens, with Filip's job:** Eli claimed it; the board history read Submitted → In edits ("editing started"). Eli
  gave it back; the card read In edits → Submitted ("editing returned"), and the job was ready with no editor. The board's In edits
  columns are off-screen to the right at 1600, so the card's column was read with a read-only database query (ids and keys only).
- **Hana's card stays In edits after her job is given back.** That is the rule working: the PL-6X.1 walk seeder put her card in
  In edits by hand (a direct column update, no "editing started" move), and a card put there by hand stays.
- **At 390 the agency shell's side menu is fixed open** (`AgencyLayout.vue`); it is not new, it is tech-debt 143, and it is not
  changed here (the agency walk baselines stay unchanged). With the menu closed, A6 reads in rows at 390.
- **Pictures read:** `pb-edna-job-1600`, `pb-edna-jobq-1600`, `pb-edna-jobq-390`, `pb-ada-editing-390`,
  `pb-ada-closed-editing-390`, `pb-ada-panelq-1600`, `pb-ada-after-board-1600`, `pb-ada-after-boardtab-1600`.
- **Pictures taken and not read:**
  - Edna: `pb-edna-jobs-1600`, `pb-edna-jobs-390`, `pb-edna-job-390`, `pb-edna-pool-1600`, `pb-edna-pool-390`,
    `pb-edna-giveback-given-1600`;
  - Ada: `pb-ada-editing-1600`, `pb-ada-panel-1600`, `pb-ada-panel-390`, `pb-ada-panelq-390`, `pb-ada-board-1600`,
    `pb-ada-board-390`, `pb-ada-after-board-390`, `pb-ada-closed2-editing-390`;
  - Eli: `pb-eli-claimed-1600`, `pb-eli-givenback-1600`.
- The picture actions changed the walk world (two give-backs, one claim), so it is reseeded before Pedram's re-check.

### Part B — the Playwright checks (commit `d128fa6f`)

Database `pl71_e2e` on `pl71-pg18`, a fresh seed per run, each spec run alone with the walk stack stopped (its pids, by
`stop.sh`). The object store is the walk's MinIO.

- **`pl71-noworkspace.spec.ts` (A1), 3 of 3.** An editor (Eli), the manager and a staff member, each removed from agency A by
  the platform admin.
  - The control: before the removal each opens their own workspace, and the request recorder sees the agency's requests.
  - After the removal, signed in again: the root, every agency address and every editor address (44 in all) show the
    no-workspace page at `/no-workspace`, with neither shell. Sign out works.
  - **The request list, the same for all three roles:** `POST /api/v1/auth/login`, `GET /sanctum/csrf-cookie`, `GET /api/v1/me`,
    `GET /api/v1/auth/impersonation/status`. **Nothing leaked:** no request reached an agency's or the editing module's
    addresses.
- **`pl71-walkfixes.spec.ts` (A4, A5, A7), 3 of 3.**
  - A4: Edna asks a question on her job; the manager and a staff member read it in the wave's Editing job panel, and both
    have the box to answer. On a pool preview the card says "claim first" and has no questions panel (the control).
  - A5: one "Download everything" with its hint; none in the files card; on each block, "Download clips: n" exactly when
    it has 2 or more clips. **Not proven in the browser:** the seeded job has one clip per hook (hooks A, B and C, 1 each), so
    only the "one clip, no button" side ran here. The two-clip side is proven by `EditorJobPage.spec.ts`.
  - A7: the manager's board shows Filip in "Submitted / in review"; Edna claims his job and the card is in "In edits"; she
    gives it back and it is in "Submitted / in review" again.
- **`pl71-mails.spec.ts` (A2), 1 of 1**, run with `PL71_MAIL_SMTP_PORT=1126` and `PL71_MAIL_API` = the walk's catcher
  (`http://127.0.0.1:8125`). The platform admin removes Edna; Ada (agency admin, two-step set up on the way) invites her again
  as an editor. Both messages arrived for Edna in that catcher: "Your access to PL-3.2 Walk Agency A has ended." and "You've
  been invited to join PL-3.2 Walk Agency A on Catalyst Engine". Only messages made during the run count; the catcher is read,
  never emptied. In CI the job has its own Mailpit (same image).
- **`pl71-admin.spec.ts` 2 of 2 and `pl71-editor.spec.ts` 3 of 3** again after the shared sign-in helpers moved to `kit.ts`.
- **Break-revert E2E-A7:** the card return taken out of give-back → A7 red at the last check (Filip not in "Submitted / in
  review"), A4 and A5 green; restored, `git status` clean.
- **A difference between the records and the product, found here, not changed:** the Stage 2 records say staff only read
  on the wave's Editing page. The product lets staff answer questions (`can.message` is true for every team member,
  `EditingJobReader::show`) and write notes (`EditingAssignmentsTest`), which matches ruling f, "the editor asks and the team
  answers". The browser check follows the product and ruling f. `WaveEditingPage.spec.ts` "staff: no composer" is a test of a
  job whose `can.message` is false, not of staff as a role. **For Pedram:** confirm that staff may answer questions; if not, it
  is a server change and a new ruling.

### Part C — the runs at the close-out (tip `a9737fbc` and the records after it; each run alone, one at a time)

- **Vitest, by folder**
  - main: `src/core` 732, `src/composables` 54, `src/modules/agency-users` 34, `src/modules/agency` 72, `src/modules/auth` 518,
    `src/modules/boards` 185, `src/modules/brands` 140, `src/modules/editing` 79, `src/modules/waves` 131,
    `tests/unit/architecture` 1006, `tests/unit/core` 311;
  - `apps/admin` 762, `apps/portal` 200, `packages/api-client` 253, `packages/client-view` 78.
  - All passed.
- **Pest on SQLite** (in memory):
  - Editing 59 (1 skipped: a PostgreSQL-only CHECK test), Agencies 382 (1 skipped), Tenancy 41, Admin 358, Notifications 378;
  - Strategy 848 (44 skipped), Audit 50, Erasure 341 (1 skipped), Console 119, `tests/Unit` 223;
  - LockProofs 78 skipped (PostgreSQL only).
  - All passed.
- **Pest on PostgreSQL 16** (`pl71-pg16`, `pl71_test`, `memory_limit=2G`):
  - Editing 60, Agencies 383, Tenancy 41, Admin 358, Notifications 378;
  - Strategy 890 (2 skipped), Audit 50, Erasure 342, Console 119, `tests/Unit` 223;
  - LockProofs 78 (363 s).
  - All passed.
- **The PL-7.1 lock proofs on PostgreSQL 17 and 18** (`pl71_test`): `Pl71LockProofsTest` 6, `Pl71RemovalLockProofsTest` 8,
  `Pl71BackToPoolLockProofsTest` 6, on each. All passed.
- **Static checks:**
  - Pint `--test` passed; Larastan, whole project, no errors;
  - vue-tsc main, admin and portal exit 0;
  - ESLint exit 0: the root `lint:frontend` (main, admin, packages; 14 warnings, all in files this work did not touch), and the
    portal on its own;
  - Prettier `--check .` clean.
- **Playwright PL-7.1** (Part B): editor 3, member removal 2, no workspace 3, walk fixes 3, mails 1. All passed, each alone.

### Not run, not read, not proven (walk fixes and close-out)

- **Not run here:**
  - the agency and creator walk baselines: they are recorded and compared on Linux only; CI at the push;
  - the full suites (CI is the full run).
- **Not read:** the pictures listed in Part B and under A2.
- **Not proven:**
  - a removed agency admin in the browser (agency A's only admin cannot be removed; the guards do not look at the old role);
  - "Download clips: n" for 2 or more clips in the browser (tech-debt 146; proven in the unit test);
  - which outcome each two-connection race took (the proofs accept either and check that the board and the job agree).
- **Throwaway databases kept for the next session:** `pl71_test` on `pl71-pg16`, `pl71-pg17`, `pl71-pg18`, and `pl71_e2e` on
  `pl71-pg18`, all created in this sprint. `pl71_walk` stays for Pedram's re-check.

## Addendum, 2026-12-08: staff answer questions and write job notes (Pedram's ruling)

**Ruling:** staff may answer an editor's questions and write job notes; the team answers.

**What it corrects in this file:** three lines say staff only read, and are wrong for questions and notes:

- Stage 2, Part 2: "What a viewer may do comes from each job's `can`; staff read only."
- A4: "`readOnly`: no composer (staff)"
- A4: "…read-only for staff."

**As built and ruled:** on the wave's Editing page staff read and answer the questions and write the notes. Only admins and managers
assign, reassign, set the due day and change the wave's editing settings. The A6 line "the same read-only for staff" is about those
settings and stays true. Nothing in the product changes: it already behaves this way (`EditingJobReader::show`, `can.message` and
`can.edit_notes` for every team member). `pl71-walkfixes.spec.ts` (A4) checks it in the browser. `WaveEditingPage.spec.ts` and
`EditingQuestions.spec.ts` hide the box only when a job's `can.message` is false; they do not test staff as a role.

## Addendum, 2026-12-08: a removed admin in the browser, and the no-workspace pictures (Pedram's rulings)

**A removed admin (ruling 3).** The walk seeder now adds Ava, a second admin of agency A (`ava@pl71-walk.example.test`, a reserved
example domain). The earlier line "Not proven: a removed agency admin in the browser" is now proven. `pl71-noworkspace.spec.ts`
runs a removed admin the same way as the editor, the manager and the staff member:

- before the removal, Ava opens the agency's pages (the control);
- after it, all 44 addresses show the no-workspace page;
- no request goes to an agency's or the editing module's addresses.

Run alone: 4 passed. The other PL-7.1 specs that share this world ran after it, each alone: admin 2, editor 3, walk fixes 3 and
mails 1, all passed. `Pl71WalkSeederTest`: 5 passed on SQLite and on PostgreSQL 16 (not run on 17 or 18). Break-reverts AVA-1 and
E-AVA are in the break-reverts file.

**The no-workspace pictures (ruling 1): STOPPED, not recorded.** The ruling says to record pictures for that page only, and to stop
if the record workflow cannot add one page without re-recording others. It cannot:

- `.github/workflows/walk-record.yml` runs `walk.mjs --set agency` and `walk.mjs --set creator`, which are whole sets;
- it has no option for a single page;
- it starts only when a change to that file arrives on `pl`.

Nothing was recorded, and the 146 recorded targets are unchanged. The seven editor pages are on the "new since the recorded
pictures" list (`bfff31cd`). `workspace.none` is not on that list and has no pictures, so the creator walk in CI stays red on its
four comparisons (dark and light, desktop and mobile) until it is recorded.

**Local note.** The Mac restarted during this work. The PL-7.1 databases live in memory, so they were empty afterwards and were made
again: `pl71_walk` and `pl71_e2e` on `pl71-pg18`, and `pl71_e2e` migrated once. With an empty database, Playwright's API start
check fails, because the API starts before the global setup has made any tables.

## Addendum, 2026-12-08: the no-workspace page on the walk list (Pedram's ruling)

**Ruling:** no single-page record option. A page on the "new since the recorded pictures" list needs either its flag-off proof
or, for a page with no flag, a proof that no person the recorded walks use can reach it.

**Where the rule is written:** the header of `apps/main/tools/walk/new-routes.mjs`, dated, as Pedram's ruling. That header is the
only place the list's rule was written down. WORKING-PROCESS does not describe the list.

**What was built:**

- `workspace.none` is on the list with the "no reach" proof, `tests/unit/architecture/walk-no-reach.spec.ts`.
- The proof reads the walk tool and checks that it opens pages only as an agency admin, a creator or nobody signed in. The admin and
  the creator are built the way the walk harness builds them.
- For each of the three, the real guard chain sends them away from `/no-workspace`: the admin to the dashboard, the creator to their
  own home, the signed-out visitor to sign-in.
- The positive control: a person with no workspace is shown the page.
- `walk-new-routes.spec.ts` now requires exactly one proof per entry, and refuses an entry with both or with none.

**Tests:** both files and the guard tests, 141 passed. Break-revert NR-1 is in the break-reverts file. Tech-debt row 147 records
that the page has no picture. The recorded pictures are unchanged.

## Addendum, 2026-12-08: Pedram's re-check of the PL-7.1 walk fixes (made during the PL-7.2 walk)

Pedram re-checked the PL-7.1 walk fixes on the PL-7.2 walk stack. **6 of the 8 re-checks passed.** The other two were not right and
were fixed in PL-7.2 as walk fixes (record: `pl-7-2-review.md`, "PL-7.2 walk fixes B1 to B5"):

- **A4, the job's questions panel** → **B1**: it did not look or behave like the strategy steps' amber Notes panel. The questions now
  use that panel (title, chip, list, input, expand control, tall side panel), on the editor's job page and on the agency side; the
  chip says who shares the thread, never "Internal".
- **A7, the card back from In edits after a give-back** → **B2**: Hana's card did not move back. The cause was the PL-6X.1 walk
  seeder, which put her card into In edits by writing its column directly, so there was no move to undo; the product rule was right.
  A7's own check passed because it used Filip, whose card reached In edits by a real claim, and it reloaded the board. The seeder now
  uses the product's own move. A hand-dragged card has the same gap (tech-debt 155, not ruled).

This section corrects nothing above; it records the re-check's outcome.
