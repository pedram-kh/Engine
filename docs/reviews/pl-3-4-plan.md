# PL-3.4 Plan: release a creator from a wave

> **NOT BUILT — input for PL-6.** Pedram's rulings of 2026-11-29 moved this chunk out of PL-3. Nothing below was built. The rulings overturn these recommendations of this plan:
>
> - **Ruling 2 overturns "Remove and Replace refuse live creators"** (B1 rows 4 to 9 for Remove, B2, reading R1 and R2, Open question Q1). Remove and Replace in a wave stay silent **as built** (PL-3.1): they never notify the creator and never end the creator's place in the campaign as a side effect, for invited and accepted creators too.
> - **Ruling 4 overturns the wording "released"** everywhere (the action name, the notice, the banner, the chip, the audit verb `assignment.released`, the notification type). The wording is "not selected for this campaign".
> - **Ruling 3 overturns "the notification is part of Release"** (B3 step 14, B4). Telling a creator they are out is a separate, deliberate act, at a moment the agency chooses (typically once the brand has approved the final creators), and it can go to all remaining candidates together. No wave action sends it.
> - **Rulings 1 and 5 add what this plan did not have:** until the brand says yes, an invited or accepted creator is only a candidate, and the invite and the accept must read "you are a candidate, subject to the brand's approval", not "you are booked".
>
> What stays useful for PL-6: B2 (a new end transition is better than reusing erasure's `cancel()`, which cannot be reused), the re-invite edge after "not selected", B3's "notify after commit" rule, the fixed reason codes versus no free text in audit, B7 (one additive table), the residual race (now tech-debt row 74), and the list of what hangs on an assignment in the inventory (A2). The full list of open items carried to PL-6 is in `production-line-sprints.md`.

**Date:** 2026-11-29. **Branch:** `pl` at `b59da79f`. Companion to `docs/reviews/pl-3-4-inventory.md` (cited as **Inv. A1** to **A8**). **Documents only: no code written, nothing pushed, no database touched.**

**PROD-DATA RISK for this prompt: none** (two markdown files). **For the chunk when built: low**, see B12. Nothing from `pl` is merged or deployed; `main` is at `09169b5a`.

## Plan in plain words

An agency admin or manager can **release** a creator who has been invited to, or has accepted, a place in a wave. The creator's invitation or assignment ends, the creator's calendar is freed, any unsigned contract is closed, the card goes to Dropped and says Released, the creator gets a plain message in their own language (with an optional note from the agency), and the slot is freed. Nothing is deleted from the record: the assignment, the drafts and the history stay. The agency can invite the same creator again later. Scripts are archived by default, deleted only if the agency says so. A creator with a **signed contract**, or work already **posted, verified or paid**, cannot be released (that is money and legal ground, PL-6). Work in progress gives a clear warning that must be acknowledged. **Remove** stays, but only for creators who were never invited (shortlisted) or whose assignment is already over.

It adds **one new table**, **one new endpoint**, **two new methods** on the assignment state machine, **one new notification type** in 24 languages, and small additive changes in the agency and creator screens. It adds **no new assignment status**, alters **no existing table**, and leaves erasure's `cancel()` exactly as it is.

---

## B1. State table

"Creator state" is the assignment's status (Inv. A1.1) as the wave screen derives it (`WaveCreatorStatus`, Inv. A5). Role column: who may act. Message is the plain text the agency sees; the code is the API error.

| #   | Creator state                                                                                               | Release                                                                                                        | Remove                                                      | Message when refused (code)                                                                                                  |
| --- | ----------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| 1   | Shortlisted: no assignment (pending application or none)                                                    | n/a                                                                                                            | allowed, all roles                                          | Release: "This creator has not been invited yet. Use Remove." (`wave_creator.release_nothing_to_release`)                    |
| 2   | Application rejected, no assignment                                                                         | n/a                                                                                                            | allowed, all roles                                          | same as 1                                                                                                                    |
| 3   | Assignment over without delivery: `declined`, `rejected`, `cancelled` (erased or already released)          | n/a                                                                                                            | allowed, all roles (as today, subject to `assertRemovable`) | Release: "This creator is already out of the campaign. Use Remove." (`release_nothing_to_release`)                           |
| 4   | `invited`, `countered`                                                                                      | **allowed**, admin and manager                                                                                 | **refused**                                                 | Remove: "This creator has been invited. Use Release, or ask an admin or manager." (`wave_creator.remove_use_release`)        |
| 5   | `accepted`, with or without a sent (unsigned) contract                                                      | **allowed** (sent contract is closed)                                                                          | refused (as 4)                                              | as 4                                                                                                                         |
| 6   | `contracted` with **no signed contract** (campaign needs none), card Selected                               | **allowed**                                                                                                    | refused                                                     | as 4                                                                                                                         |
| 7   | `producing`, `draft_submitted`, `revision_requested`, `approved`, with **no signed contract**               | **allowed after acknowledging** a warning ("work has started; drafts stay on the record; the creator is told") | refused                                                     | Release without acknowledgement: 409 `wave_creator.release_needs_acknowledgement` with the list of warnings. Remove: as 4    |
| 8   | **Any** state with a signed contract (`contract_id` set, or a `signed` contract on the assignment)          | **refused**                                                                                                    | refused                                                     | "A contract is signed with this creator. Contracts are handled in a later release." (`wave_creator.release_contract_signed`) |
| 9   | `posted`, `live_verified`, `manually_verified`, `completed_on_approval`, `payment_held`, `payment_released` | **refused**                                                                                                    | refused                                                     | "This creator has delivered work or has a payment. It cannot be released here." (`wave_creator.release_delivered_or_paid`)   |
| 10  | Any state, user is **staff**                                                                                | refused, 403                                                                                                   | as the row above                                            | "Only an admin or a manager can release a creator." Remove stays open to staff on rows 1 to 3                                |

Order the checks run in, so the message is deterministic: flags and tenancy (404), role (403), row 9, row 8, rows 1 to 3, then the acknowledgement (409), then scripts choice (422), then the write. Row 7's "work started" means: status is one of the four, **or** the card is in Filming or a later column.

**What changes for Remove** (flagged in R1): today Remove works in any status (Inv. A5, gate B22 in PL-3.1) and leaves the assignment dangling. After PL-3.4 it refuses on rows 4 to 9. `assertRemovable` (Filming and later) stays as the second guard.

**No undo window.** PL-3.1 left "undo window to be ruled" (`pl-3-1-plan.md` lines 186 to 206). The ruling "re-invite possible" is the recovery; there is no timer and no one-click undo.

---

## B2. The assignment side

### The choice

| Option                                                                                         | What it is                                                                                                                  | Verdict                                                                                                                                                                                                                                                                                           |
| ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A. Call the existing `cancel()` with a new reason                                              | one line, verb `assignment.cancelled`, same audit row                                                                       | No. The audit row cannot be told apart by verb, the erased-creator listener and the board automation key on that verb, and the five side effects below still have to be written somewhere. It also makes `cancel()` have two meanings                                                             |
| B. A new end status `Released`                                                                 | new enum case                                                                                                               | No. Edits eight exhaustive places (Inv. A8 preamble), two TypeScript unions, the walk baselines, and every normal-campaign screen that lists statuses. Highest production surface, no gain                                                                                                        |
| **C. A new transition `release()` that ends in the existing `Cancelled` status (recommended)** | new method on the machine, fixed `cancelled_reason = 'released_by_agency'`, actor set, new audit verb `assignment.released` | **Chosen.** Every exhaustive match keeps working unchanged: exclusivity ends (`endsExclusivityImmediately`), the thread blocks human sends (`MessageThread.php:63`), `JobLifecycleState` gives `Ended`, the wave status gives Declined with detail `cancelled` (to be made `released`, see below) |

### What `release()` is and writes

- Class `CampaignAssignmentStateMachine`, new method `release(CampaignAssignment $a, string $reasonCode, User $actor): CampaignAssignment`, built on the unchanged `commit()` (`:642`).
- Allowed sources (`assertSource`): invited, countered, accepted, contracted, producing, draft_submitted, revision_requested, approved. Everything else throws (`ConflictHttpException`, as the other edges). A new `AssignmentStatus::releasable()` helper is an exhaustive `match` so a future case cannot be forgotten.
- Writes: `status = cancelled`, `cancelled_at = now()`, `cancelled_reason = 'released_by_agency'` (new constant `CampaignAssignment::CANCELLED_REASON_RELEASED_BY_AGENCY`, next to `CANCELLED_REASON_CREATOR_ERASED` at `Campaigns/Models/CampaignAssignment.php:96`), `cancelled_by_user_id = actor`.
- Audit: verb `assignment.released` (new `AuditAction` case, in `requiresReason()` list at `AuditAction.php:676`); `reason` field = the agency's fixed reason code; metadata `{from, to}` plus context keys, **all counts, ids or booleans**: `wave`, `market`, `slot`, `calendar_blocks_removed`, `contract_closed`, `warnings_acknowledged`. Each new key is registered in `Erasure/Registry/AuditPayloadKeys.php`. No free text, ever.
- Event: the machine dispatches `AssignmentTransitioned` with action `assignment.released`. The eight listeners (Inv. A1.2): rows 1, 2, 4, 5, 6 do nothing (verb not handled); row 3 `SendAssignmentNotifications` has `default => null` for the verb (no behaviour change: the creator notice comes from the new notifier, after commit, not from a listener inside the transaction); row 7 `BoardAutomationListener` finds no automation for the verb and returns (`BoardAutomationService.php:57`), so the card is moved explicitly (B3); row 8 reconciles the tracker and is idempotent.
- Everything else the release does (calendar, contract, card, scripts, slot, notification) is done by the **wave service**, not by the machine, so the machine stays free of cross-module calls.

### How it differs from erasure's cancel

|                  | Erasure `cancel()`                                           | `release()`                          |
| ---------------- | ------------------------------------------------------------ | ------------------------------------ |
| Caller           | `CancelOpenAssignments.php:62`                               | `WaveCreatorService::release` only   |
| Reason           | `creator_account_erased`                                     | `released_by_agency`                 |
| Actor            | none                                                         | an admin or manager                  |
| Audit verb       | `assignment.cancelled`                                       | `assignment.released`                |
| Notifies         | the agency (listener, `SendAssignmentNotifications.php:124`) | the creator (notifier, after commit) |
| Calendar block   | left                                                         | removed                              |
| Pending contract | left `sent`                                                  | closed                               |
| Re-invite        | impossible                                                   | possible (below)                     |

**Proof erasure is unchanged:** (1) `cancel()`, `CancelOpenAssignments`, `Selections`, `SendAssignmentNotifications` and the erasure registry rows for `campaign_assignments` are not edited (a `git diff --stat` line in the report names them as untouched); (2) the existing erasure and `cancel()` tests run unchanged and stay green; (3) a new test cancels via erasure and asserts the exact audit verb, columns, listener notice and card column as before; (4) a source-guard test asserts `->cancel(` has exactly one caller in `app/` and `release()` does not call it (break-revert: make `release()` call `cancel()`).

### How re-invite and re-apply become possible

**Re-invite.**

- New machine edge `reofferAfterRelease` (source: `cancelled` **and** `cancelled_reason === released_by_agency`; modelled on `reofferAfterDecline`, `:174`). It reuses the verb `assignment.re_invited` with context `re_offered_after_release: true`. It overwrites the offer like the declined path, and also clears `cancelled_at`, `cancelled_reason`, `cancelled_by_user_id`, `accepted_at`, `responded_at`, `submitted_draft_at`, and **both overdue flag columns**, and writes the new due dates (without this the overdue sweep, Inv. A2, would flag it at once).
- In `CampaignAssignmentController::store` (`:199` to `:227`) one more branch: when `$existing->status === Cancelled` and the reason is the release code, **and** `WavesEnabled`, `StrategyEnabled`, `CreatorsScriptsEnabled` are all active (checked last), call it, same gates as the declined branch (copied exactly, including availability and blacklist). Any other cancelled row, and the flags-off case, fall through to today's no-op (`:224` to `:227`). Erasure-cancelled rows therefore still cannot be re-invited.
- The card returns from Dropped to Invited. A new default automation would not help existing wave boards (automations are rows copied when a board is created; **I believe this from `BoardDefaults`, not confirmed by reading board creation, so Stage 1 confirms it**), so instead a small step is added to the existing Strategy listener (`ReconcileWaveTrackerOnAssignmentChange`): before its flag reads, `if (($event->context['re_offered_after_release'] ?? false) !== true) skip`; when true it calls `WaveCreatorBoardRules::reinstate` (new, moves Dropped to Invited by rule, event key `wave_creator.card_moved`). Cost for every other event: one array key lookup.
- On the wave: the creator is eligible again (`WaveCreatorSource::base`, Inv. A1.4: any assignment counts). Agency adds them with the picker; archived scripts for the same market are restored (`ScriptArchive::restore`). The wave screen shows the slot as Declined with detail `released` (additive detail value in `WaveCreatorStatus`) until the new invite goes out.
- Draft history on the same assignment is kept; contract: any `sent` contract was closed at release, so the new attach works (`contract.already_attached` no longer triggers).

**Re-apply.** The creator may not re-apply: the retained accepted application keeps the unique pair (Inv. A1.3) and the creator-side message stays `job.already_applied`. The agency re-invites instead. See Q3.

---

## B3. Order of operations

All inside `WaveCreatorGuard::transaction($wave, ...)` (wave row lock first, step 5 and 6 recompute at the end), in `WaveCreatorService::release(...)`:

1. Flags and tenancy (404). Role: new policy ability `releaseCreators` (B8).
2. Lock the slot (`lockedSlot`, `WaveCreatorService.php:251`), then **load the assignment `FOR UPDATE`** (campaign of the wave's link, creator of the slot; `withoutGlobalScope(BelongsToAgencyScope)` by name, agency checked explicitly).
3. Evaluate the B1 matrix from the **locked** row. Compute the warnings. If any warning and `acknowledged !== true`: abort with 409 (nothing written).
4. Scripts choice: `archive` default, `delete` needs `canManage` (it already is for release, so simply allowed), same `scriptsChoiceRequired` rule as Remove when live scripts exist and the field is missing.
5. Close a `sent` contract: set `superseded` (the enum case that has no writer today, Inv. A2). A `draft` contract on the assignment is left.
6. `machine->release()`: status, columns, audit row, event. Source is re-checked on the locked row.
7. Delete this assignment's `assignment_auto` availability blocks (by `assignment_id`; a count goes to audit).
8. Move the card to Dropped: new `WaveCreatorBoardRules::drop` using `BoardCardMoveService::moveByRule`, event key `wave_creator.released`. Works from any column.
9. Archive (default) or delete live scripts (`ScriptArchive`), and delete the slot's `wave_creator_decisions`, as Remove does.
10. Delete the slot row (number and code free again).
11. Insert the `campaign_assignment_releases` row (B7): ids, `reason_code`, optional `message`, actor, time.
12. Write the `wave_creator.released` audit row (literal keys only).
13. The guard recomputes steps 5 and 6 and the tracker rows (rule F1), as every creator write does.
14. **After the transaction commits** (`config/queue.php` has `after_commit => false`, Inv. A3): `AssignmentReleaseNotifier::released($release)`: in-app and push through `NotificationService::notify`, mail queued; silent when `isUnavailableToAgencies()`. A failure here is logged, never undoes the release (stated in the dialog's success text: "Released. The creator was notified." only when the call returned without error).

Why one transaction: a half release (assignment ended, slot still there, or the reverse) is worse than a refusal. Steps 5 to 12 either all happen or none; the notice is the one thing outside it, and it comes last.

**Residual race (documented, tech-debt, not fixed here).** The creator's own accept and decline endpoints take no row lock and the machine checks the source in memory (`assertSource :631`, `commit :642`). If a creator accepts in the same instant as the release, their save can overwrite `status` back to `accepted`. The release holds the row lock, so release-vs-release and release-vs-agency-edit are safe; only creator-accept-vs-release is exposed, as every transition already is today. A proper fix (compare-and-set in `commit`) changes every production transition, so it is out of scope; the Postgres test (B9, G10) pins the safe orders and a tech-debt line records the exposed one.

---

## B4. The notification

**Type:** new `NotificationType::AssignmentReleased = 'assignment.released'` (value equals the audit verb, as `NotificationTypeEnumTest` requires).

**Channels.** In-app, push, email. Push eligibility: one more entry in `PushEligibility::TOGGLEABLE` (Inv. A3), so the creator can switch push off; in-app and email follow the creator's existing per-type preferences (absence means on). **No new feature flag for the mail leg** (R6); the whole path is already behind the three wave flags because release is only reachable through the wave screen.

**Plain wording, English (to be translated into all 24):**

| Where                          | Text                                                                                                                                                                                                  |
| ------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| In-app title                   | "You were released from {campaign}"                                                                                                                                                                   |
| In-app body (was confirmed)    | "{agency} has released you from {campaign}. Work you already did stays on record."                                                                                                                    |
| In-app body (was only invited) | "{agency} has withdrawn the invitation to {campaign}."                                                                                                                                                |
| Push title / body              | "Campaign update" / "{agency} released you from {campaign}" (or "withdrew the invitation", same variant)                                                                                              |
| Mail subject                   | "Update on {campaign}"                                                                                                                                                                                |
| Mail body                      | "{agency} has released you from {campaign}. You do not need to do anything. Any work you started stays on record. If {agency} left you a note, you can read it in the app." Button: "Open in the app" |
| Thread system line             | "{agency} released this creator from the campaign." (allowlist entry in `WriteSystemMessage::SYSTEM_MESSAGE_TRANSITIONS`, `:36`)                                                                      |

The notice never states a reason code (Q2), and push and mail **never carry the note** (push privacy header, `lang/en/push.php`; mail follows). `data` on the in-app row holds ids and booleans only: `assignment_ulid`, `campaign_name`, `agency_name` (the existing allowlisted placeholders), `was_confirmed`.

**The optional message to the creator.**

- Field `message`, plain text, trimmed, 0 to 500 characters (counted in characters, not bytes), no markup rendered anywhere (shown with line breaks only, at most 8 lines), control characters rejected (422 `validation`).
- Stored in `campaign_assignment_releases.message` (B7), nowhere else: **not** in audit rows (the audit row has `has_message` as a boolean, a key to be registered), not in `data`, not in push, not in mail, not in logs.
- Shown to the creator **only on their assignment detail page** (inside the released banner).
- Erasure: a creator erasure sets `message` to null (registry rule with `AnonValue::Null`, as `wave_creator_decisions` does, Inv. A7); the row itself stays as the agency's record. The agency's own copy of the text is therefore removed on creator erasure by design.

**Fixed list of reasons** (`reason_code`, an enum, required): `schedule_changed`, `creator_unavailable`, `not_the_right_fit`, `campaign_changed`, `other`. They are the agency's internal record (audit `reason`, the release row, the agency's own Creators tab). **The creator does not see them.** Labels exist only in the agency app (24 locale files, English values for non-English agency strings per the PL precedent, R5).

**24 locales.** Creator-facing keys, each in all 24: push (2), mail (about 6 plus the view), in-app template (3), creator page chip, banner (4), thread system line (1): roughly 17 per locale. Drafted in all 24, **a native read before merge** (Q5). The parity checks (B9 G5) fail on a missing key, not on a poor translation. **The "creator's language"** is picked as today (Inv. A3): mail `User::mailLocale()`, push `PushMessageFactory` from `preferred_language`, in-app by the app's locale.

**Sent after commit** (B3 step 14). Silent for an erased or deletion-pending creator.

---

## B5. The creator side: web app and phone app

One Vue app serves both (Inv. A4); a change here is a change in both.

- **Assignments list** (`CreatorAssignmentsPage.vue`): a released row keeps `status: "cancelled"` in the payload and gets an additive `released: true`; the chip shows **"Released"** instead of "Cancelled" and takes a neutral tone; no buttons; sorting and counts unchanged. The row is not hidden (the creator should see what happened).
- **Assignment detail** (`CreatorAssignmentDetailPage.vue`): a banner at the top (`role="status"`): "You were released from this campaign", the date, the agency name, "Work you already did stays on record." and, when present, a quoted block "Message from {agency}" with the note as plain text. All actions stay hidden. The thread below keeps its existing closed composer. _How the page renders a cancelled assignment today is not read (Inv. not-read list); Stage 2 starts by reading it and the plan assumes there is nothing to hide, to be confirmed._
- **Notifications:** the new template; tapping opens the assignment detail. Push opens the same route (deep-link wiring for the existing assignment types was not read; Stage 2 copies it).
- **Calendar:** the block disappears (server side); no UI change.
- **Payload additions:** `released` (list and detail) and `release_message` (detail only), present **only when true or non-null**.
- **Why the 146-target baseline stays identical with flags off:** the baseline runs against the mock API with no released row; the new strings sit under new keys; the new banner and chip render only on `released: true`. The proof is the full creator walk run before the change and after, diffed against `ah-115-creator-baseline/baseline.json` (zero changed targets, 146 of 146), plus the i18n parity spec. New released states are shown in the PL-3.4 walk (B10), **not** added to the baseline.

---

## B6. Agency web

**Creators step card** (`WaveCreatorCard.vue`, `CreatorsStep.vue`; frame `13:1953` has Profile, Replace, Remove and no Release, Inv. A6):

| Card state          | Actions shown                                                                                                                                         |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Rows 1 to 3         | Profile, Replace, Remove (unchanged)                                                                                                                  |
| Rows 4 to 7 (live)  | Profile, **Release** (Replace and Remove hidden, with a one-line hint "Release this creator to change the line-up")                                   |
| Rows 8 and 9        | Profile only, and the line from `release_blocked_reason` under the status                                                                             |
| Staff, live creator | Profile, Release shown **disabled** with the hint "Only an admin or a manager can release a creator" (focusable, `aria-disabled`, `aria-describedby`) |

**Dialog** (no frame; built on the existing confirm dialog with body slot that the Remove dialog uses, `CreatorsStep.vue` about `:218` and `:545`, so it inherits the skin and the focus trap): title "Release {name} from {wave}?"; one sentence of consequences from GET (`release.consequences`: a sent contract will be closed, the calendar block removed, n live scripts archived); required **Reason** select (the five); optional **Message to the creator** textarea with a live counter (500) and the caption "The creator will see this message. Do not include private details."; scripts radio (archive default, delete) only when live scripts exist; warnings list and a required "I understand" checkbox only after the 409; primary button "Release creator", secondary "Keep creator".

- **Wide and narrow:** same component at 1440 and 390 px, as the walk takes them; the dialog uses the existing dialog's responsive behaviour (not read; Stage 2 checks and fixes in the walk). Textarea full width, buttons stacked on narrow.
- **Focus:** opens on the Reason select; focus is trapped; Escape and "Keep creator" close unless a request is in flight; a 409 keeps the dialog open, moves focus to the warnings region (`aria-live="polite"`) and then the checkbox; a failed request shows `role="alert"` text inline and keeps all input; on success the dialog closes, a toast says "Released {name}. The creator was notified." and focus returns to the market's heading (the card is gone, so returning to the trigger is impossible).
- **Board card:** read-only. `BoardCard.vue` shows a neutral label **"Released"** (from the additive `released` key in `BoardCardResource`, in place of no label today). A Release action on the board card is **not** in v1 (R4): the card carries no slot ulid and the action belongs next to the wave's other creator writes.
- **Campaign Creators tab** (`CampaignDetailPage.vue`): a released row shows "Released" instead of "Cancelled" and a "Re-invite" button reusing `ReinviteDialog` (the declined re-offer pattern, `:148` to `:153`).
- **Agency baseline (126 targets):** `Strategy` is not in it; `campaign-detail` and `brand-detail` change only for payloads with the new keys. Proof as in B5: run before and after, diff, zero changed.

---

## B7. Migrations

**One migration, additive, schema-only:** `create_campaign_assignment_releases_table`.

```
campaign_assignment_releases
  id               bigserial primary key
  ulid             char(26) unique
  agency_id        FK agencies
  campaign_id      FK campaigns
  assignment_id    FK campaign_assignments
  wave_id          FK waves, nullable (set null on wave delete)
  reason_code      varchar(32) not null
  message          text null            -- <= 500 chars, plain text; scrubbed on creator erasure
  released_by_user_id  FK users, nullable (set null)
  released_at      timestamp not null
  created_at, updated_at
  index (assignment_id, released_at)
  index (agency_id, released_at)
```

- First statement in `up()` on Postgres: `SET LOCAL lock_timeout = '5s'` (pattern as the PL migrations).
- **Expected locks:** `CREATE TABLE` takes no lock on existing data; each foreign key briefly takes `SHARE ROW EXCLUSIVE` on the referenced table (`agencies`, `campaigns`, `campaign_assignments`, `users`, `waves`). The new table is empty, so the validation scan is instant. `lock_timeout` means a stuck lock fails the migration (and rolls it back) instead of queueing writes behind it.
- **Existing production tables altered: none.** `campaign_assignments`, `campaigns`, `users`, `agencies`, `notifications`, `contracts` and `creator_availability_blocks` are only referenced or written to by code. `waves` is a PL-only table. (This is why the message lives in a new table: a column on `campaign_assignments` would be an ALTER on a hot production table and would also need an erasure-registry change to that table's explicit column list, Inv. A7.)
- FK delete rules (cascade or restrict) follow `message_threads` and `board_cards`; **those migrations were not read**, Stage 1 copies them.
- `down()` drops the table. Erasure registry gets one TableRule (message to null).

---

## B8. Endpoints, policy, tenancy, flags

| Endpoint                                                                                      | Purpose                                                                                                                                                                                                                                |
| --------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `POST /api/v1/agencies/{agency}/brands/{brand}/waves/{wave}/strategy/creators/{slot}/release` | the release. Body `{reason (enum, required), message (string, optional), scripts ('archive'\|'delete', required when live scripts exist), acknowledged (bool, optional)}`. 200 returns the release summary (counts), never the message |
| `GET .../strategy/creators` (existing)                                                        | adds per slot `release: {can_release, can_remove, blocked_reason, warnings[], consequences{...}}`, computed from one batched read of assignments, signed contracts and block counts for the wave's slots (bounded by the per-wave cap) |

- **Policy:** new `WaveStrategyPolicy::releaseCreators` = `CurrentAgencyRole::canManage` (admin, manager). `manageCreators` is unchanged (all three roles, `WaveStrategyPolicy.php:51`). Staff: 403 on release; Remove on rows 4 to 9 is refused by the matrix, not by role.
- **Tenancy:** wave, brand and agency come from the route and are checked by the existing `lockedSlot` and brand-wave resolution; **a slot, wave or brand of another agency is 404**, not 403. The assignment is loaded with the agency scope dropped by name and filtered by `agency_id` explicitly. The notifier names the agency explicitly.
- **Flags:** any of the three off is 404 for this endpoint and for the new `release` block (the block is not emitted). With a flag off the new branch in `store()` is skipped (B2).
- **Repeat:** a second release of the same slot is a 404 (the slot is gone), not an error that leaks state.
- **Rate limit and body size:** the existing group throttle; `message` max 500 enforced server side.

---

## B9. Tests and break-reverts

**Where each runs.** Backend Pest feature and unit tests: **local first** on the throwaway SQLite, then **Postgres on a throwaway database `pl34_test` before any push** (print the database name before every database command; never `catalyst`; no flag write outside a throwaway database), then **CI** on push. Frontend unit and type-check: local, then CI. Both walks (146 and 126 target baselines, and the PL-3.4 walk): **local only**. Nothing is pushed in this prompt.

| Gate                          | What it proves                                                                                                                                                                                                                                                                                                     | Break-revert (a deliberate change that must fail it)                                          |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------- |
| G1 Matrix                     | every `AssignmentStatus` case x role gives the B1 result (data provider iterates the enum, so a new case fails until classified)                                                                                                                                                                                   | allow `posted` in `releasable()`: row 9 test fails                                            |
| G2 Machine                    | sources, columns, one audit row, one event, constant reason                                                                                                                                                                                                                                                        | change `cancelled_reason` constant: test fails                                                |
| G3 Erasure unchanged          | existing erasure tests unchanged; new test as in B2; `->cancel(` has one caller                                                                                                                                                                                                                                    | make `release()` call `cancel()`: source-guard fails                                          |
| G4 Side effects               | calendar block of this assignment only; sent contract superseded, signed refused; scripts archived or deleted; decisions deleted; card in Dropped; slot gone; tracker rows (steps 5, 6, F1); audit keys all in the allowlist; **the message string appears in no audit row, notification row, queued mail or log** | drop the block deletion: test fails; put the message in audit metadata: test fails            |
| G5 Notification               | in-app row, push via fake, mail queued **after commit** (a forced failure at step 12 queues nothing); silent for erased creators; renders in every one of the 24 locales; creator's `preferred_language` used; key parity across 24 push, mail and `app.json` files; `templates.spec.ts`                           | queue the mail inside the transaction: rollback test fails; delete one `lt` key: parity fails |
| G6 Re-invite                  | the new `store()` branch; every other status unchanged (existing test); erased-cancelled still a no-op; flags off still a no-op; overdue flags reset; card back to Invited; exclusivity freed; blacklist and availability gates                                                                                    | remove the reason check: erased row becomes re-invitable, test fails                          |
| G7 Tenancy, flags, roles      | second agency 404 (release and GET), foreign wave 404, each of three flags off 404, staff 403, repeat 404                                                                                                                                                                                                          | scope the lookup by id only: second-agency test fails                                         |
| G8 Catalogues                 | `AuditActionEnumTest`, `AuditPayloadKeysGuardTest`, `NotificationTypeEnumTest`, erasure registry verifier, `WaveCreatorStatus` enum test                                                                                                                                                                           | add a key without registering: guard fails                                                    |
| G9 Normal campaigns unchanged | query count of `store()` on an existing non-cancelled row, of the assignment list and board list endpoints, and of a full invite to accept to contract run, equal to counts captured at `b59da79f`; the resource JSON for a normal assignment byte-identical (key absent)                                          | emit `released: false` always: JSON-identity test fails                                       |
| G10 Postgres `pl34_test`      | migration up, down, up with `lock_timeout`; two-connection tests: release vs release, release vs decision, release vs remove, release vs agency invite; the exposed creator-accept order is recorded as known                                                                                                      | drop `lockForUpdate`: concurrency test fails                                                  |
| G11 Frontend                  | dialog states (idle, warnings, 409, error, success), focus rules, counter, i18n parity, type-check, lint, native specs                                                                                                                                                                                             | remove the focus return: spec fails                                                           |
| G12 Walks                     | creator 146 and agency 126 baselines diff to zero; PL-3.4 walk (B10)                                                                                                                                                                                                                                               | n/a (walk)                                                                                    |

---

## B10. Walk seed and draft walk table

**Seed** (a new `Pl34WalkSeeder` and a `Pl34WalkCleanupSeeder`, run only against a throwaway database, printing its name first): one wave with the three flags on in the throwaway database only; two agencies (second for the 404 check); users admin, manager and staff; creators with sign-in (known throwaway password) in different `preferred_language` values (`en`, `de`, `sk`, `ja`) each in one situation: **Astrid** invited, **Boris** accepted with a sent contract and a calendar block, **Carla** producing with a submitted draft and scripts, **Dario** contracted with a signed contract, **Elin** posted, **Farid** shortlisted (no assignment), **Greta** declined. Plus a normal (non-wave) campaign with an invited creator for the "unchanged" check.

**Draft walk table** (one walk; Stage 2 is walked by Pedram):

| #   | Signed in as                         | Step                                                                                     | Expect                                                                                                                                                |
| --- | ------------------------------------ | ---------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | manager                              | open the wave, Creators step, market with all seven                                      | action rows as the B6 table: Farid and Greta Profile, Replace, Remove; Astrid, Boris, Carla Release; Dario and Elin no actions with their reason line |
| 2   | staff                                | same page                                                                                | Release disabled with the hint; Remove on Astrid not offered                                                                                          |
| 3   | manager                              | Remove Astrid by API / URL                                                               | refused, "Use Release"                                                                                                                                |
| 4   | manager                              | Release Astrid, leave reason empty                                                       | confirm button disabled / reason error                                                                                                                |
| 5   | manager                              | Release Astrid with reason, a 520-character note                                         | counter stops at 500; submit; card gone; toast                                                                                                        |
| 6   | manager                              | board                                                                                    | Astrid's card in Dropped, label "Released"                                                                                                            |
| 7   | **Astrid (creator, `de`)**           | notifications                                                                            | German in-app row; push log shows German; mail queued in German with no note text                                                                     |
| 8   | **Astrid**                           | assignments list, detail                                                                 | chip "Released"; banner; the note as plain text; thread closed; no buttons                                                                            |
| 9   | Astrid                               | job board, try to apply to the campaign                                                  | blocked with the existing message                                                                                                                     |
| 10  | manager                              | Release Boris                                                                            | consequence line mentions the sent contract; after: contract closed, calendar block removed (Boris's availability shows free)                         |
| 11  | manager                              | Release Carla without acknowledging                                                      | dialog shows warnings; checkbox required; focus on the warnings; then acknowledge and choose archive; scripts archived                                |
| 12  | manager                              | Dario, Elin                                                                              | no release; messages as B1 rows 8 and 9; API returns the codes                                                                                        |
| 13  | admin / manager                      | add Astrid back with the picker (same market)                                            | archived scripts restored (when she had them); status Declined (released)                                                                             |
| 14  | manager                              | Re-invite Astrid from the campaign Creators tab                                          | 200; card back in Invited; Astrid sees a fresh invitation; overdue flags clear                                                                        |
| 15  | manager                              | invite a creator after Boris's release who is exclusive-blocked only by Boris's campaign | now allowed                                                                                                                                           |
| 16  | second agency's manager              | release URL for Carla's slot                                                             | 404                                                                                                                                                   |
| 17  | manager                              | turn a flag off (throwaway DB) and retry                                                 | 404; re-invite becomes today's no-op                                                                                                                  |
| 18  | manager                              | normal campaign with an invited creator                                                  | everything as before, no new keys in the network payloads                                                                                             |
| 19  | admin                                | audit log                                                                                | `assignment.released` and `wave_creator.released` rows, reason code, no note text                                                                     |
| 20  | both at 1440 and 390, light and dark | dialog and banner                                                                        | no overflow, focus ring visible, contrast                                                                                                             |

---

## B11. Stage split

**Stage 1: backend, pushed.** Migration and model; machine `release` and `reofferAfterRelease`; `WaveCreatorService::release`, `WaveCreatorBoardRules::drop` and `reinstate`, Strategy listener step; `WaveCreatorService` refusal of Remove and Replace on live creators; endpoint, policy, GET `release` block; additive payload keys; audit and notification enums, notifier, mail, push, in-app type, **all 24 locales server side**; erasure registry; seeder; tests G1 to G10. Run local, then Postgres `pl34_test`, then push and cite the green CI run. PL-3.1 gate B22 and any Remove tests are rewritten on purpose and listed in the stage report.

**Stage 2: web, local, walked.** Agency: card actions, dialog, board label, Creators tab. Creator: list chip, detail banner, notification template, 24 `app.json` locales. Types in `packages/api-client`. G11 and G12, then **one walk** (B10) by Pedram. Push of Stage 2 only after the walk, per the standing rule.

---

## B12. PROD-DATA RISK and the must-confirm list

**PROD-DATA RISK (chunk, when built): low.** One new table, no existing table altered, no new assignment status, all new behaviour unreachable with any of three flags off, which is the production state. The only places a **normal** campaign passes through changed code are the three listed in Inv. A8 rows 4 to 6 (one constant list entry, one extra branch in `store()` that only runs for a cancelled row, one conditional key in two resources), each pinned by G9. Erasure's `cancel()` is untouched (B2).

**Additions to "must confirm before `pl` is merged":**

1. New table `campaign_assignment_releases`: migration reviewed, `lock_timeout`, expected FK locks on five tables, runs after the PL-3.1 to 3.3 migrations.
2. New notification type `assignment.released`: **24 locales of creator-facing copy native-read** (push, mail, in-app, banner, thread line); production push is separately gated by `push_notifications_enabled`.
3. One more entry in `PushEligibility::TOGGLEABLE`, `NotificationType`, `AuditAction` (2 cases), `WriteSystemMessage` allowlist.
4. The Strategy listener step for `re_offered_after_release` and the new branch in `CampaignAssignmentController::store`: confirmed no-ops for normal campaigns by G9.
5. Queue: the notice uses the default queue and the existing mail and push paths; no new job, no new scheduler entry, no new environment variable.
6. Remove now refuses live creators (changed PL-3.1 behaviour): confirm the wording in B1 with the agency owner.
7. The documented race with a creator's in-flight accept (tech-debt line).
8. The `released_by_agency` rows are re-invitable only with all three flags on; flags are off in production.

---

## Readings of the rulings (please correct any)

- **R1.** "Remove stays for shortlisted only" is read as: Remove refuses creators who have an invitation or an assignment in rows 4 to 9, and stays for rows 1 to 3. This changes PL-3.1's Remove and its gate B22.
- **R2.** Replace of a creator with a live assignment is refused the same way ("Release first, then add someone"); Replace stays for rows 1 to 3. (Q1.)
- **R3.** "Warnings only" is read as: work in progress (row 7) asks for an acknowledgement; it is not a hard block. Signed contracts and delivered or paid work remain hard refusals because the rulings put money and contracts out of scope.
- **R4.** Release is available on the Creators step card; the board card only shows the label.
- **R5.** Agency-only strings (reason labels, dialog text) follow the PL precedent (English values in the 24 files); creator-facing strings are translated (Q5).
- **R6.** No new feature flag for the notification mail.
- **R7.** The audit row for a release stores the reason **code** in `reason`; `has_message` is a boolean; the message text is stored only in the new table.

---

## OPEN QUESTIONS

**Q1. What should happen to Remove and Replace for a creator who has been invited?**

- (a) Refuse both and point to Release. _(recommended)_
- (b) Keep allowing them, which leaves the invitation alive with no slot.
- (c) Make Replace do a release and a swap in one step.
- Recommendation (a): it is the only choice that cannot leave a live invitation with nobody tracking it. Cost to change later: (b) is a deletion of the matrix rows (small); (c) is a new endpoint and a rewrite of the Replace flow (medium).

**Q2. Should the creator see the reason the agency chose?**

- (a) No, only the optional message. _(recommended)_
- (b) Yes, a translated label of the reason.
- Recommendation (a): a list such as "not the right fit" is blunt when read by the person it is about, and the message already lets the agency say it kindly. Cost later: low for (b): the code is already stored; add a label key in 24 locales and one field.

**Q3. May a released creator apply again on their own?**

- (a) No, the agency re-invites. _(recommended)_
- (b) Yes, the old application is reopened.
- Recommendation (a): (b) needs a new application state and rules on what a re-application means for a creator the agency just released. Cost later: medium (new status in `CampaignApplicationStatus`, a new edge, and its reapply code).

**Q4. What happens to the message thread after a release?**

- (a) It stays readable, human sending is closed for both sides (as every ended assignment today), and one system line says the creator was released. _(recommended)_
- (b) Same, but without the system line.
- (c) Keep it open for a wrap-up window (for example 7 days).
- Recommendation (a). Cost later: (c) needs a timer and a change to `MessageThread::HUMAN_SEND_BLOCKED_STATUSES` logic, which production uses (medium to high).

**Q5. How should the creator-facing copy be translated?**

- (a) Draft all 24 locales properly now and have native speakers read them before merge. _(recommended)_
- (b) English values in the 24 files (the PL precedent for agency strings) and translate later.
- Recommendation (a): this message reaches a creator who is losing a job in their own language; English-in-a-German-inbox would feel careless. Note that several locale files already mix English words into local text (`lt` "Mokėjimas was released", Inv. A3), so a review has value beyond this chunk. Cost later: low to fix, but the wrong text may already have been sent.

---

## Not read (see also the inventory)

The detail page's rendering of a cancelled assignment; creator dashboard counts and job-board visibility for released creators; board creation seeding of automations; the wave board card menu; the FK style of `board_cards` and `message_threads`; the FCM sender and push queue; the confirm dialog's narrow-width behaviour; the admin app. Frames: `133:3` structure only; no board frame found. No test, database or flag was touched.
