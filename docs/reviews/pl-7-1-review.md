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

## Step B

Recorded below when step B runs.
