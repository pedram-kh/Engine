# PL-7.1 — member removal (Pedram's ruling 2026-12-08)

The section "How a soft-deleted `agency_users` row is treated today" was written before any removal code, as the Stage 2 prompt asks
(read-only; every line cites the code as it was then). Paths under `apps/api/` unless
they start with `apps/admin/`. That section was read from the code, not run against a database.

## STATUS: BUILT, not pushed (2026-12-08), after Pedram's ruling 1 (option B)

The first pass STOPPED before building (the text kept below, "The stop"): rule R-4 as first written needed a change to an existing
table. Pedram ruled option B the same day; Part R was then built to the rules below. Nothing in this file was run against a database
Pedram uses; every test ran in a throwaway database (SQLite in memory; `pl71_test` on the containers `pl71-pg16` and `pl71-pg18`).

**PROD-DATA RISK for Part R: ⚠ runtime row changes in existing tables, behind a flag that is off; no migration, no data command.**
With `member_removal_enabled` **on**, a removal by a platform admin writes: `agency_users` (the member's row gets `deleted_at`, the
existing soft delete), `editing_jobs` (each unfinished job of a removed editor: `editor_user_id`, `assigned_by_user_id`,
`assignment_source`, `assigned_at` set to NULL, `editing` → `ready`, `revision` + 1), `audit_logs` (one `agency.member_removed` row
with the reason; one `editing.job_unassigned` row per job returned) and one queued mail. With the flag **off** the endpoint answers 404
before anything is read and nothing is written. **Whatever the flag**, accepting a new invitation by a person whose row was removed now
updates that row (`deleted_at` NULL, new `role`, `invited_by_user_id`, `invited_at`, `accepted_at`) and writes one
`agency.member_returned` audit row (ruling 1). Before Part R that case answered 500 and wrote nothing; no such row exists in production
today, because no removal path existed (no `delete()` on `AgencyMembership` anywhere in `app/` before Part R).

### The rules as built (Pedram's R-1 to R-7, R-4 updated by ruling 1)

- **R-1** Platform admin only, in `apps/admin`, with a required plain-text reason (10 to 2000 characters, trimmed).
  `POST /api/v1/admin/agencies/{agency}/members/{user}/remove` (`AdminAgencyMemberController::remove`), policy
  `AgencyPolicy::removeMember` (platform admin), behind the admin stack (`auth:web_admin`, 2FA). The agency's own Team page gains nothing.
- **R-2** The last live, accepted admin of an agency can never be removed: 409 `member.last_admin`, shown in plain words in the dialog.
  Removals of one agency run one at a time (the agency row is locked), so two admins cannot remove each other at once.
- **R-3** Removal is the existing soft delete (`MemberRemoval::remove`). Every agency route reads the membership again on every
  request (`tenancy.agency`), so the member is refused from their next request. Proven over all 297 agency routes for a removed admin,
  manager, staff and editor, with the active admin passing every route (`tests/Feature/Tenancy/MemberRemoval/MemberRemovalSweepTest.php`).
  Finding 4 below is settled: no route carries `tenancy` without `tenancy.agency` (pinned by the same file), so a removed member never
  meets the fail-closed 500.
- **R-4 (updated by ruling 1)** Everything they did stays with their name. An editor's unfinished jobs (every job of theirs not
  approved) go back to the pool in the same transaction, exactly as "give back" does (one `editing.job_unassigned` entry per job, actor =
  the platform admin). The account is not deleted. **Rejoining:** a new invitation, once accepted, re-activates the SAME `agency_users`
  row with the new role, the new inviter and new invited/accepted times (`AgencyInvitationService::accept`). Old access never returns by
  itself: the old, accepted invitation answers 409 `invitation.already_accepted`, and the member stays refused everywhere until a new
  invitation is accepted. Two acceptances at the same moment end with one live row and a plain 409 (`invitation.already_member` or
  `invitation.already_accepted`), never a 500. **Option A** (one row per membership period, a partial unique index on a live table) was
  considered and left for later: tech-debt row 139.
- **R-5** One mail, "Your access to <agency> has ended.", queued after the commit in the member's mail language, without the reason
  (`AccessEndedMail`, `lang/*/membership.php`, 24 locales, machine-written except English).
- **R-6** One audit entry `agency.member_removed` (reason required by the enum): actor = the platform admin, subject = the member, the
  reason in the entry's own `reason` column only, payload `agency_id` (ulid), `membership_id`, `role`, `jobs_returned`. The return writes
  `agency.member_returned` (payload `agency_id`, `membership_id`, `role`). Ids and codes only; no name or e-mail address.
- **R-7** Own flag `member_removal_enabled`, off by default, independent of `editing_enabled`. Off: the members index does not announce
  the action, so the admin panel draws no Remove item, and the route answers 404 before anything is read or validated.

### Races (two real PostgreSQL connections, PG16 and PG18)

Lock order: removal takes agency → membership → each wave of the member's open jobs (id order) → those jobs. Claim and assign now take
the editor's live membership FOR SHARE first, then wave → job (`EditingAssignments`). Both start at the membership row, so they run one
after the other. `tests/Feature/Modules/LockProofs/Pl71RemovalLockProofsTest.php`, 8 passed on PG16 and 8 on PG18:

| Id  | What                                                           | Result                                                                                     |
| --- | -------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| E9a | removal of the editor held; their claim                        | the claim waits, then is refused (`not_found`); the job stays in the pool                  |
| E9b | a claim held; the removal of that editor                       | the removal waits, then returns the claimed job to the pool (one `editing.job_unassigned`) |
| E9c | removal of the editor held; an assignment to them              | the assignment waits, then is refused (`editing.not_an_editor`); nobody is on the job      |
| E9d | removal of a manager held; that manager's kit upload finishing | no wait, no error: the upload is kept (what they did stays); their next one is refused     |
| R1a | two invitations of a removed member accepted at once           | one live row, the old one; the other 409 `invitation.already_member`; one return entry     |
| R1b | two invitations of a new person accepted at once               | one row; the other 409 `invitation.already_member` (the unique index caught, not a 500)    |
| R1c | one invitation accepted twice at once                          | one acceptance; the other 409 `invitation.already_accepted`                                |

**E9's upload leg:** PL-7.1 has no editor uploads (final ads are PL-7.2), so the upload-complete race is proven with the brand-kit
upload of a removed manager. The editor-upload leg comes with PL-7.2's ad versions.

### Ruling 2, checked against the code (reported, not changed)

When a job goes back to the pool (given back, or its editor removed), the ruling expects the card to return to where it was and re-film
to be possible again. **The code does not do this:** the card stays In edits and "Ask to re-film" stays refused
(`footage.editing_started`), because the card is moved once when an editor first takes the job and the re-film check reads the card's
stage. Pinned as built by `MemberRemovalTest` ("ruling 2, AS BUILT"); tech-debt row 140 says what a fix would be. Pedram to rule.

**Addendum 2026-12-08 (walk fix A7): ruling 2 is now built.**

- **When the card goes back.** After a give-back and after a removal, under the wave lock already held, the creator's card returns
  from In edits to the column its own "editing started" move came from. This happens only when none of the creator's jobs in that
  wave is in work: no editor, no cut uploaded.
- **What keeps it in place.** A card moved on by hand stays where it was put. One job still in work keeps the card.
- **Re-film** works again once the card is back. The job check refuses it while a job is in work, a cut included. That is the
  "unless a final ad has been uploaded" rule PL-7.2 keeps.
- **Where it is built:** `EditingJobs::cardBackIfIdle`, `WaveCreatorBoardRules::backFromEdits`, and the call in
  `MemberRemoval::returnJobs`.
- **The test**, now "ruling 2 (walk fix A7)", pins the new behaviour. The full cases are in `EditingBackToPoolTest`, and the
  two-connection proofs B1 to B6 are in `Pl71BackToPoolLockProofsTest`.
- **Records:** tech-debt 140 is closed. The review has the A7 section.

## The stop (2026-12-08, resolved by ruling 1): the text as first written

## How a soft-deleted `agency_users` row is treated today

1. **The model.** `AgencyMembership` uses `SoftDeletes` (`app/Modules/Agencies/Models/AgencyMembership.php:35,40`), table
   `agency_users` (`:44`). Columns from the one create migration (`database/migrations/2026_05_07_010100_create_agency_users_table.php:30-58`):
   id, agency_id, user_id, role, invited_by_user_id, invited_at, accepted_at, timestamps, deleted_at. No later migration alters it.
2. **The unique index (the blocker).** `unique(['agency_id', 'user_id'], 'unique_agency_users_agency_user')` (`:56`): a full index,
   no `WHERE deleted_at IS NULL`. Accepting a new invitation for a removed user passes the controller's pre-check (it ignores deleted
   rows, `app/Modules/Agencies/Http/Controllers/InvitationController.php:208-224`) and then `AgencyInvitationService::accept` always
   inserts a new row (`app/Modules/Agencies/Services/AgencyInvitationService.php:121-136`): the insert breaks the index, `accept()`
   does not catch it, the transaction rolls back and the request answers 500. The repository's existing pattern for this is a partial
   unique index (`2026_06_04_100000_create_brand_creator_blacklists_table.php:81-85`, `2026_11_17_100000_create_waves_table.php:73`).
3. **Every agency route refuses a removed member on the next request.** `tenancy.agency`
   (`app/Core/Tenancy/SetTenancyFromAgencyRoute.php:72-81`) reads the membership with `whereNotNull('accepted_at')->whereNull('deleted_at')`
   and answers 404 otherwise. `CurrentAgencyRole::rawRole` (`app/Core/Tenancy/CurrentAgencyRole.php:50-55`) and the policies' own
   membership reads (for example `app/Modules/Brands/Policies/BrandPolicy.php:78-86`) do the same. No `withTrashed`, `onlyTrashed` or
   `restore()` on `AgencyMembership` anywhere in `app/`.
4. **`tenancy.set`** (`app/Core/Tenancy/SetTenancyContext.php:58-61`) takes the user's first membership through the soft-delete scope
   (deleted rows excluded) but does not check `accepted_at`. A user whose ONLY membership was removed gets no context; routes that also
   carry `tenancy` then throw `MissingTenancyContextException` (`app/Core/Tenancy/EnsureTenancyContext.php:40-41`), a fail-closed 500,
   not a plain refusal. To be handled by the removal chunk.
5. **`/me`** lists memberships with `whereNotNull('accepted_at')->whereNull('deleted_at')`
   (`app/Modules/Identity/Http/Resources/UserResource.php:135-161`): a removed membership disappears from the SPA on its next `/me`.
6. **Two relations would still see a removed membership**: `User::agencies()` (`app/Modules/Identity/Models/User.php:193-204`) and
   `Agency::members()` (`app/Modules/Agencies/Models/Agency.php:78-89`) are `belongsToMany` through the pivot with no
   `wherePivotNull('deleted_at')`. Neither is called anywhere in `app/` or `routes/` today.
7. **Sessions.** Driver from `config/session.php:21` (database by default; the sessions migration notes production runs Redis,
   `database/migrations/0001_01_01_000020_create_sessions_table.php:14-16`). No per-membership session state: the agency is worked out
   again on every request (`SetTenancyContext` docblock `:17-23`). So a removed member's web session keeps the user signed in, but every
   route of that agency refuses them from the next request (item 3). Deleting their sessions by `user_id` (`CredentialRevoker`,
   `app/Modules/Identity/Services/CredentialRevoker.php:44-56`) works only with the database driver, and would also end their access to
   any other agency; it is not needed for R-3.
8. **Phone tokens.** Sanctum `personal_access_tokens` belong to the user, not a membership, and the app guard accepts creators only
   (`app/Modules/Identity/Guards/CreatorTokenGuard.php:74`). An agency member holds no usable app token today; nothing to revoke per
   membership.
9. **"Tenancy checkpoint".** No such code concept exists (searched `app`, `routes`, `config`, `apps/admin/src`, `docs`). Read as the
   tenancy middleware of items 3 and 4.
10. **Login** does not refuse an agency user with no live membership (`app/Modules/Identity/Services/AuthService.php:555-565` reads
    the primary agency through the scope). Not changed by R; noted.
11. **Audit.** `audit_logs` has a first-class `reason` text column (`database/migrations/2026_05_07_020000_create_audit_logs_table.php:55`)
    and `metadata` json; `AuditLogger::log` refuses a missing reason for actions that require one
    (`app/Modules/Audit/Services/AuditLogger.php:83-85`). R-6 (the reason stored once, in the audit entry) fits without a schema change.
12. **Platform admin.** Routes under `admin/` with `auth:web_admin` and `EnsureMfaForAdmins` (`app/Modules/Admin/Routes/api.php:53-56`);
    member actions authorised by `AgencyPolicy` (`app/Modules/Agencies/Policies/AgencyPolicy.php:64-79`). The admin SPA's agency page
    has a members card (`apps/admin/src/modules/agencies/components/AgencyMembersCard.vue`) with 2FA actions; no removal exists.
13. **Flags** are Pennant (`config/pennant.php`); the admin toggle allow-list is `AdminFeatureFlagController::FLAGS`
    (`app/Modules/Admin/Http/Controllers/AdminFeatureFlagController.php:74-183`).
14. **Mail** pattern to copy: `MfaResetByAdminMail` (`app/Modules/Identity/Mail/MfaResetByAdminMail.php:35-61`), queued in the user's
    `mailLocale()`, strings in `lang/<24 locales>/auth.php`.

## The decision that was put to Pedram (ruled: B)

- **A. Change the index** (recommended if R-4 stands as written): one migration on `agency_users` that drops the full unique index
  and creates `UNIQUE (agency_id, user_id) WHERE deleted_at IS NULL` (PostgreSQL; the repository already does this for blacklists and
  waves). Schema only, no data write, `SET LOCAL lock_timeout`, rehearsed up/down/up on PG16, 17 and 18. The down step fails if a
  user has been re-invited after removal (two rows for one pair); that must be written into the rollback note. This changes an
  existing production table, so it needs Pedram's word.
- **B. No schema change: re-invite restores the old row** with the new invitation's role and a fresh `accepted_at`. Works today, but
  it is not a "new membership" (same row id), so it departs from R-4's wording.
- **C. No schema change: refuse re-inviting a removed member** in plain words for now, and decide A or B later. R-4's "re-invite
  works" would not hold in PL-7.1.
