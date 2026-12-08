# PL-7.1 — member removal (Pedram's ruling 2026-12-08): what a removed membership does TODAY

Written before any removal code, as the Stage 2 prompt asks. Read-only; every line cites the code. Paths under `apps/api/` unless
they start with `apps/admin/`. Nothing in this file was run against a database.

## STATUS: STOPPED before building (2026-12-08)

The ruling R-4 says a removed member can be invited again and gets a **new** membership. Today that cannot be done without changing an
existing table: `agency_users` has a plain unique index on `(agency_id, user_id)` that a soft-deleted row still holds. The prompt says
"If any EXISTING table must change shape, STOP and report." No removal code, migration, flag or screen was written. The decision is
Pedram's (options at the end).

PROD-DATA RISK for what WAS done in Stage 2 (Parts 1 and 2, web screens only): NONE — no migration, no data command, no backend
change.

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

## The decision for Pedram (R-4 as ruled needs a schema change)

- **A. Change the index** (recommended if R-4 stands as written): one migration on `agency_users` that drops the full unique index
  and creates `UNIQUE (agency_id, user_id) WHERE deleted_at IS NULL` (PostgreSQL; the repository already does this for blacklists and
  waves). Schema only, no data write, `SET LOCAL lock_timeout`, rehearsed up/down/up on PG16, 17 and 18. The down step fails if a
  user has been re-invited after removal (two rows for one pair); that must be written into the rollback note. This changes an
  existing production table, so it needs Pedram's word.
- **B. No schema change: re-invite restores the old row** with the new invitation's role and a fresh `accepted_at`. Works today, but
  it is not a "new membership" (same row id), so it departs from R-4's wording.
- **C. No schema change: refuse re-inviting a removed member** in plain words for now, and decide A or B later. R-4's "re-invite
  works" would not hold in PL-7.1.
