# PL-5.1 plan: client approvals and comments (documents only)

Companion to `docs/reviews/pl-5-1-inventory.md` (section numbers A1 to A9 are there). Nothing here is code. Branch `pl`; `main`
(`09169b5a`) is never touched. One chunk, one backend push, one walk. No new flag: everything is behind `portal_enabled` together
with `waves_enabled`, `strategy_enabled`, `creators_scripts_enabled`.

**Finding that changes the cost of "no data migration":** `main` has **no** `wave_*` or `client_*` migration at all
(checked with `git ls-tree` on `main`). Production has never had a decision row. The three old decision tables hold only dev and walk
data. So "no data migration" is free, and the old tables can be read in place through one seam without risk.

---

## B1. Decision model

### B1.1 One new append-only table, three old ones kept

`wave_client_answers` (name proposed). One row per answer. Never updated, never deleted by the app.

| Column                                                                                                   | Meaning                                                                                                                                                                                                          |
| -------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`, `ulid`                                                                                             | ulid on the wire                                                                                                                                                                                                 |
| `agency_id`, `brand_id`, `wave_id`, `market_id` (null for USPs)                                          | tenancy and scope, all indexed                                                                                                                                                                                   |
| `subject_kind`                                                                                           | `concept`, `creator`, `script`, `section`                                                                                                                                                                        |
| `concept_id` / `wave_creator_id` / `script_id` (one set) or `section_key` (`usps`, `personas`, `matrix`) | what was answered                                                                                                                                                                                                |
| `version_id`                                                                                             | concept version or script version the answer belongs to (null for creator and section)                                                                                                                           |
| `content_hash`                                                                                           | sections only: fingerprint of what the client saw (B5)                                                                                                                                                           |
| `status`                                                                                                 | `approved`, `changes_requested`, `suggest_another`, `withdrawn` (CHECK per kind: concept and script and section take approved, changes_requested, withdrawn; creator takes approved, suggest_another, withdrawn) |
| `by_kind`                                                                                                | `client` or `agency_on_behalf`                                                                                                                                                                                   |
| `client_person_id`                                                                                       | the person who answered, `nullOnDelete`, required when `by_kind` = client                                                                                                                                        |
| `recorded_by_user_id`                                                                                    | the agency user, required when on behalf, `nullOnDelete`                                                                                                                                                         |
| `behalf_reason`                                                                                          | text (500), required when on behalf, CHECK null for client answers                                                                                                                                               |
| `behalf_client_name`                                                                                     | optional typed name ("who at the client said so", 80), on behalf only                                                                                                                                            |
| `reason_comment_id`                                                                                      | the client's reason lives in the comments table (B6), not copied here                                                                                                                                            |
| `request_id`                                                                                             | uuid sent by the page; unique with `client_person_id` (idempotency)                                                                                                                                              |
| `answered_at`                                                                                            |                                                                                                                                                                                                                  |

PostgreSQL CHECKs mirror the PL-2.3 style (status per kind, reason only where the kind allows it, `by_kind` pairs with the right
person column). Indexes: `(wave_id, subject_kind, subject_id, id desc)` for "latest per subject".

### B1.2 The read seam (no data migration)

One class, `ClientAnswers`, is the only reader. For a subject it returns the **current answer**: the newest row in
`wave_client_answers` if there is one, otherwise the newest row of the old table of that kind (shown as `by_kind = legacy`, name
from `client_name`). The 13 files in inventory A3.4 stop reading the old tables and call the seam. The old endpoints
(`concepts/{c}/decision`, `creators/{slot}/decisions`, `scripts/{s}/versions/{n}/decision`) keep their URLs and their roles (admin,
manager) but now write **`wave_client_answers` as on-behalf** (reason required) and never the old tables. Old tables are never
written again. The old history lists read both, newest first.

A `withdrawn` row means "no current answer": concept Awaiting, script ClientReview, creator "waiting".

### B1.3 The caches keep working

`wave_concepts.status` and `wave_scripts.status` stay as the denormalised current state and stay written **only** by the answer
service (concepts) and `ScriptStatusService::apply` (scripts), **inside `StrategyTrackerSync::transaction`** (wave lock first). So the
stepper, the tracker rows under F1, the Brand page bar and the board card progress read what they read today. Creators stay derived
(seam). `StrategyChokePointTest` keeps passing because the new service is a registered step-changing writer.

### B1.4 The "done" rules, as sentences Pedram can check

| #   | Sentence                                                                                                                                                                                                                                                                                                                                                          |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| D1  | A concept counts as approved when its **newest answer** is "approved" (given by a client person or recorded on the client's behalf). A later "withdrawn" or "changes requested" makes it not approved.                                                                                                                                                            |
| D2  | The Concepts step of a market is done when the market has at least one concept and every concept in it counts as approved (D1). It does not matter who answered.                                                                                                                                                                                                  |
| D3  | A creator counts as approved when the newest answer is "approved". "Suggest another" and "withdrawn" mean not approved. The Creators step is done by the rule that is built today (at least one confirmed and approved; every other slot declined, or confirmed and approved).                                                                                    |
| D4  | A script counts as approved when the newest answer **on its latest sent version** is "approved". An answer on an older version never counts. The Scripts step is done by the built rule (every creator has a live script and every live script is approved).                                                                                                      |
| D5  | Editing something after it was approved never changes D1 to D4. It only shows "Changed since approval".                                                                                                                                                                                                                                                           |
| D6  | A client's answer on a USPs, personas or matrix section is **shown**; it does not make the step done and it does not change the tracker (open question 1).                                                                                                                                                                                                        |
| D7  | The Brand page bar, the board card "n of m scripts approved" and the tracker rows show the same numbers as the stepper after any answer, including an undo.                                                                                                                                                                                                       |
| D8  | When two client people answer the same item, the one recorded last stands, and both answers are in the history with the person who gave each.                                                                                                                                                                                                                     |
| D9  | A client answer never moves a step or a card by itself except the two rules that exist: concept and script status caches (above) and the creator card Invited to Selected when approved and the creator accepted (and back when the approval is undone or "suggest another" is chosen). A card beyond Selected is never moved; the agency sees a warning instead. |
| D10 | The agency can always record an answer on the client's behalf (admin, manager) with a required reason; it is shown as "Recorded by Jess on the client's behalf" and never as the client's own.                                                                                                                                                                    |

---

## B2. Concept frozen copy

- Tables `wave_concept_versions` (per concept: `number`, `content` jsonb `v:1`, `content_hash`, `made_by_user_id`, `made_reason`
  `tick | send_new | on_behalf`, `created_at`; unique `(concept_id, number)`) and `wave_concept_version_images` (storage key
  pointers, nothing copied, same as script versions).
- Content = only what the client sees: title, funnel stage and note, persona (code, title as sent), USP chips (title as sent),
  angle, primary message, hook, format and visual, key points, CTA, links, reference images (position and ulid, **never file name**).
  Product, hypothesis, payoff, notes and origin are not copied, so the copy cannot leak them. Built from an explicitly ordered array
  (tech-debt row 87).
- When a copy is made: when the agency **ticks** a concept (the tick is the sending step, PL-4.2); when the agency presses
  **"Send new version"** on a ticked concept whose live content differs; when the agency **records on behalf** for a concept that has
  no copy of its current content. Re-ticking with unchanged content reuses the newest copy (no new number).
- The portal and Preview show **the newest copy**, not the live concept. This replaces PL-4.2 ruling 5 ("a ticked concept is shown as
  it currently is") as that ruling itself says.
- A client answer names the version it saw. If a newer copy exists the answer is refused with 409 `stale_version` and the page
  reloads (same idea as `expected_latest_number`). A new copy starts with no answer: the concept goes to Awaiting and the client sees
  "Updated. You approved version 1" with their earlier answer as a history line.
- **Images:** `ConceptImageStorage::deleteAll` and the delete paths (`ConceptService` l.552, image delete) get the "held by a copy"
  rule of `ScriptImages` l.78: a key is deleted only when no live image row and no version-image row holds it. Tests and a break-revert.
- **"Changed since approval"** = hash of the live client-visible content differs from the hash of the copy the approval belongs to.
  No revision column is needed. Shown to the agency on the card and in the banner; to the client **only when the agency has sent the
  new version** (the client otherwise still sees what they approved).
- **`resetIfApproved` is removed** (callers: `ConceptService` l.221, `ConceptImageService` l.140 and l.177, `ConceptLinkService`
  l.48, 89, 112, `UspService` l.218) and `reset_to_awaiting` leaves the audit metadata, the presenters and the link and image
  responses. PL-2.3 tests that pin the reset (`ConceptLockTest` and others, **not read**) are rewritten to pin the new rule. This is a
  deliberate change of closed behaviour; it is listed in the review and the merge checklist.
- Copying a wave copies no versions, ticks or answers (as G8 already says for sharing).

## B3. Portal write routes

All under `api/v1/portal`, **POST only** (no change to `portalApi.ts` `send()`; open question 6 if Pedram prefers PATCH and DELETE).

| Route                                                                           | Body                                                                                                                   | Does                       |
| ------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | -------------------------- |
| `waves/{wave}/concepts/{concept}/answer`                                        | `version`, `status` approved, changes_requested or withdrawn, `comment` (required for changes_requested), `request_id` | answer on a concept copy   |
| `waves/{wave}/creators/{creator}/answer`                                        | `status` approved, suggest_another or withdrawn, `reason` (required for suggest_another), `request_id`                 | answer on a creator        |
| `waves/{wave}/scripts/{script}/answer`                                          | `version`, same as concept                                                                                             | answer on a script version |
| `waves/{wave}/sections/{section}/answer` (+ `market` where the section has one) | `status`, `comment` (required for changes_requested), `content_hash` as seen                                           | answer on a section        |
| `waves/{wave}/comments`                                                         | `anchor`, `parent` (optional), `body`, `request_id`                                                                    | new comment or reply       |
| `comments/{comment}/edit`, `comments/{comment}/delete`                          | `body`                                                                                                                 | author only                |

The answer returns the allow-listed item block (`answer`, counts) so the page updates without a second read.

- **Auth:** same stack as the reads (session, `EnsurePortalAccess`, `SetPortalTenancy`). **CSRF:** the Sanctum token as for sign-out; a
  POST without it is 419.
- **Any one person answers for the brand**: any person with status Active or Invited who is live (`EnsurePortalAccess`). No role.
- **Idempotency:** `request_id` is unique per person; a repeat returns the stored answer (200) and writes nothing. An answer equal to
  the newest one (same status, same version) is a no-op that writes nothing and notifies nobody.
- **Rate limits (proposed, named limiters):** answers 30 per 10 minutes per person; comments 20 per 10 minutes and 150 per day per
  person; 600 write calls a day per brand. Over the limit is 429 with a plain message.
- **Same-404 rule:** an id that is not shared, not ticked, of another brand, of an archived wave, or missing, gives one identical 404
  body. A write on something that has just been unshared is also 404 (not 409).
- **Wall test for writes:** every write route classified in `PortalWallTest`; for each: signed out 401, no token 419, agency session
  401, foreign brand id 404, unshared id 404, flag off 404, and an assertion that nothing was written in each refusal.
- **Write allow-list:** a presenter test pins the exact keys of each write response, like `WavePortalTest` pins reads; ids are ulids.
- **Agency side routes** (web guard, existing policies): comment on any item, reply, resolve and reopen (any agency role), edit and
  delete own, admin or manager can remove a client comment; "Send new version"; the three existing decision routes (B1.2).

## B4. Undo and change

- The client can answer again at any time: the new answer is a new row (D8). **Undo** = a `withdrawn` row. Concept Approved to Awaiting
  and changes-requested to Awaiting; script to ClientReview; creator to waiting.
- Changes-requested also gets **Undo** (the frame draws none; functional addition, listed in the difference table).
- After Undo the two buttons come back. Changing from approved to "request changes" is Undo then request, or the request button shown
  beside Undo (open design call listed in the walk, no frame).
- Every change is audited (ids only) and **notifies the agency** (B8), including Undo.
- Creator Undo after the card moved to Selected: the card goes back to Invited by the same rule as "suggest another"; beyond Selected
  nothing moves and the agency notification carries "card not moved". Open question 3.
- **No lock anywhere.** The agency can edit, replace, remove, record on behalf at any time.

## B5. Section approvals and "changed since approval"

- Sections: USPs (per wave), personas and matrix (per market). Approve or request changes **as a whole**; request needs a comment.
- Stored `content_hash` is a fingerprint of what the client sees: sha256 of the canonical, key-sorted JSON the allow-list builder
  returns for that section **before** the answer and comment blocks are added. No copy of the content is stored (recommended); a stored
  copy of the same JSON is possible later at a cost of one jsonb column per answer.
- "Changed since approval" = hash of what the client sees now differs from the hash on the current approved answer. Shown on the agency
  section header and to the client on the strip ("Changed since you approved"); the client can approve again; nothing locks.
- The client strip shows "Approved by you / Awaiting you / Changes requested" under USPs, personas and matrix (seen in 13:5062; the
  control has no frame).
- D6: section answers do not change step done or the tracker (open question 1).

## B6. Comments

Table `wave_client_comments` (name proposed; not `wave_strategy_notes`).

- **Anchors** (what frames show): `section` (usps, personas, matrix; no frame), `concept` (the card, 13:5062 and 13:4412),
  `creator` (the card; no frame), `script` (whole script), `script_block` (a hook or a line, by its block ulid in the sent version,
  13:4096 and 13:3108), `image` (a reference image of a concept or a script block, 13:4096 hint "comment on it like any line").
  Not built: field-level, B-roll row, single matrix cell (no frame; later).
- **Versions:** a comment on a concept or script block stores the `version_id` it was written on. A newer version shows still-open
  comments whose block still exists, marked "from version 1"; open comments on removed blocks go to a list "On earlier versions".
- **Author:** `author_kind` client or agency; `client_person_id` or `author_user_id`, both `nullOnDelete`.
- **Reply:** depth 1 (`parent_id`), 50 replies per thread. A client reply on a resolved thread reopens it.
- **Resolve:** the agency (any role) resolves and reopens; the client has no Resolve button (13:4096). Counts "Open n / Resolved n" per
  anchor and per page, computed in one grouped query.
- **Edit and delete by the author:** edit while the comment has no reply, shown "edited"; delete while it has no reply, else the body
  is removed and the row stays as "Comment removed". Admin or manager can remove any client comment (moderation, audited).
- **Limits (proposed):** body 1 to 1000 characters after trim, 100 threads per anchor, 20 comments per 10 minutes per person.
- **Text:** plain text. `StrategyText::clean` plus removal of bidirectional-override and zero-width characters (U+200B to U+200F,
  U+202A to U+202E, U+2066 to U+2069); links are shown as text, never clickable, never fetched; escaped everywhere, no `v-html` (a
  test pins this).
- **Request-changes and suggest-another reasons are comments** anchored to the item (`reason_comment_id` on the answer), so they
  appear in the one thread and in the agency's card box (13:4412, "Anna K. · Bolt Food · Sep 16").
- A comment on something that becomes unshared is kept for the agency and hidden from the client.

## B7. Replies to internal notes (agency only)

- Add `parent_note_id` (depth 1, same cap rules as the 100-note thread) to `wave_strategy_notes`; everything stays inside
  `Strategy\Notes` (the `Pl25GatesTest` B16 rule). A new `NoteReply` path; same audit style (length only).
- Reuse only pure helpers (limit constants, `StrategyText`) and the Vue thread components `NotesThread.vue` and `NotesPanel.vue`
  (contents not read; their reuse for comments is checked at Stage 2 start). **No shared database store and no shared serializer**
  between notes and client comments.
- Canary extended: a marker typed as a note **reply** must be absent from every portal and Preview payload, every client write
  response, every notification row and every email. G3 stays (no portal code imports a notes class).
- The comment tables never receive a note id; the note table never receives a client id.

## B8. Notifications

**To the agency (in-app and email).** Two new `NotificationType` values, each equal to a new `AuditAction` value
(`NotificationTypeEnumTest`): `wave_client_answer.recorded` (client answered, undid or changed; carries a "this finished Concepts for
market X" line when D2 just became true, the brief's "all concepts approved") and `wave_client_comment.posted` (a comment or reply).
On-behalf answers by an agency user notify nobody.

- **Recipients (no brand owner exists):** the wave's creator, whoever put the item forward or sent the version (still an active
  member), and any agency user who already took part in that thread. If that set is empty, all admins and managers
  (`Agency::notifiableMembers()`). The actor is never a recipient. Open question 2.
- **Channels and preferences:** in-app through `NotificationService::notify` with the user's preferences; email through the existing
  email opt-in. Two new rows in the preference page group and in `templates.ts` (`LIVE_TYPES`), pinned by `templates.spec.ts`; texts in
  the 24 locales (`apps/main`) and two mails in the 24 `apps/api/lang` folders. Locale content follows the state of the other
  languages as built (not re-checked here).
- **After commit only** (`after_commit` is false; `CampaignApplicationNotifier` pattern): nothing is sent for a rolled-back answer.
- **Content:** ids and words only. **No comment text in the notification row, in the email, or in the audit.** The row links to the
  item. (Erasure then has nothing to scrub in notifications.)
- **Batching:** in-app: an answer is its own row; comments on the same wave to the same recipient within 10 minutes update one unread
  row's count. Email: the first event for a recipient and wave is mailed at once; further events inside 30 minutes are not mailed; the
  next event after that mails "n new answers and comments in Wave 7 (Brand)" (state table `agency_activity_mail_marks`, atomic
  conditional update, like `DebouncedMessageMailer`). Cost: events inside a window with no later event are in the bell only.

**To the client (proposal, default as asked):** no automatic email. The agency's existing manual **Notify client** button stays; the
agency's "Send reminder" (13:4412) is the **same** button, endpoint, fixed mail and limits (1 per wave per 10 minutes, 12 per brand
per day), shown in the banner. In the portal: a "New" mark on comments written by the agency after the person's last visit to that
page, and a count on Home ("2 replies from Catalyst"). Depends on the seen record keeping a last-seen time per section (not verified
this session; if not, one small column is added). Open question 4 (optional "email this reply" tick).

## B9. Agency web

- **Concepts** (13:4412): per-card pill (Awaiting client, Approved by client, Changes requested), the line "Approved by Anna K. · Sep
  15" or "Recorded by Jess on the client's behalf, reason shown", comment-count badge, the client's reason box on the card, "Changed
  since approval" mark with "Send new version"; banner "Approval gate" **without the lock wording** (title proposal: "Waiting for the
  client", line as in the frame with the counts), "Send reminder" (Notify client), "Approve on client's behalf" (the existing dialog,
  reason now required).
- **Creators** (13:1953): the client's answer shown on each card (approved, suggest another with the reason), history list, the
  existing manage-only record dialog gets the required reason. The frame's "Approval" dropdown has no ruling: not built as a control;
  a read-only summary "Client approved 3 of 4" in its place (listed in the difference table).
- **Scripts** (13:3108): comment chip on the line ("1 client comment"), the right column "Comments" with Reply and Resolve, "Waiting on
  client" and "Mark approved" renamed "Record on the client's behalf" with the reason.
- **Strategy sections** (USPs, personas, matrix): a small status line "Client: Approved Sep 15" or "Changes requested" and the section
  comment list; no frame.
- **Right column:** Notes (amber, Internal) and Comments side by side as in 13:4412 and 13:3108. Notes get Reply (B7).
- Bell and preferences: B8. All behind the four flags; with any flag off the pages are identical to today (the PL-3 and PL-4.2 identity
  checks are re-run).

## B10. Portal web

- **Footers** exactly as 13:5062 for concepts (Awaiting, Approved with Undo, Changes requested with the revising line). The revising
  line is plain: "Catalyst is revising. You'll be notified when it's ready" is **not** promised unless the agency presses Notify; the
  wording becomes "Catalyst is revising." (difference table).
- **"Your approval" panel:** bar, a row per concept, no lock note; the note becomes plain: "Creator selection and scripts start once
  every concept is approved." is **kept as information** but the tab "After concepts" is not disabled.
- **Who is named:** the person who answered sees "Approved by you"; everyone else sees "Approved by Anna K.". Client people are shown
  "first name + initial of the last word" (`client_people.name`, 160). Agency users are shown to the client by **first word of their
  name** plus the agency name as the badge ("Jess" and "Catalyst"); never an email, never a role, never a surname; a user who left
  shows as "Catalyst team".
- **Comments panel:** items as in the frames, Reply, "Open n / Resolved n", the input "Comment on a concept...", composer "Replying on
  Line 3", edit and delete on own comments.
- **Phone layout (no frame):** the right column goes below the cards; the footer buttons wrap to a full-width stack; the comment
  composer is a bottom sheet. Checked in a real browser at 390 px.
- **Preview as client:** same builder, same screens, every action disabled with the text "Preview: nothing is saved". No portal write
  route is reachable from Preview (agency session gets 401 on them).
- Sections: Approve and Request changes at the right of the section title (position of the script buttons), strip text "Approved by
  you".

## B11. Migrations

All additive, schema only, nothing touches an existing row. Every file starts with `SET LOCAL lock_timeout = '5s'` on PostgreSQL.

| Migration                                     | Lock taken                                                          | Note                                                                              |
| --------------------------------------------- | ------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| create `wave_concept_versions`                | ShareRowExclusive on the referenced tables (new-table foreign keys) | brief                                                                             |
| create `wave_concept_version_images`          | same                                                                |                                                                                   |
| create `wave_client_answers`                  | same, plus the CHECKs                                               |                                                                                   |
| create `wave_client_comments`                 | same                                                                |                                                                                   |
| create `agency_activity_mail_marks`           | none worth stating                                                  |                                                                                   |
| add `parent_note_id` to `wave_strategy_notes` | **AccessExclusive** on that table (ADD COLUMN, FK, index)           | table is PL-only and empty in production at merge; 5 s timeout makes it fail fast |

**Erasure registry** (`RegistryVerifier` fails the build otherwise): `wave_client_answers`: `behalf_reason` and `behalf_client_name`
are agency-typed text about a third party, not linked to a person: kept like today's `client_name` (tech-debt row 48 and the privacy
sentence cover them), scrubbed by the creator rule only where the answer is about an erased creator. `client_person_id` is set null
when the person is deleted and the answer reads "a client colleague (removed)". `wave_client_comments`: when a client person is deleted, **body is scrubbed to "removed"
and the person link nulled** (recommended; open question 1); an agency author deleted keeps the body, the link is nulled. Concept
versions: no personal data. Audit: no text, ids only; `ClientPersonAuditScrub` still clears IP and agent. Creator erased: the comment on
that creator's card is scrubbed like `wave_creator_decisions.comment`. New actions and their payload keys are added to `AuditAction` and
`AuditPayloadKeys` (literal arrays).

Proposed new audit actions: `wave_client_answer.recorded`, `.withdrawn`, `.recorded_on_behalf`; `wave_client_comment.posted`, `.edited`,
`.deleted`, `.resolved`, `.reopened`, `.removed_by_agency`; `wave_concept_version.made`; `wave_strategy_note.replied`. All `actor_type`
`client_person` or `user`.

## B12. Threat table

| #   | Threat                                                                                                                 | Defence                                                                                                          | Gate                  |
| --- | ---------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | --------------------- |
| T1  | Answer or comment on something not shared, not ticked, another brand, another wave                                     | one identical 404, both brand and agency filters                                                                 | P5-G1 wall for writes |
| T2  | Cross-brand answer through a guessed ulid                                                                              | explicit `brand_id` and `agency_id` filter plus tenancy context                                                  | P5-G1, tenancy folder |
| T3  | CSRF                                                                                                                   | Sanctum token on every POST                                                                                      | P5-G2                 |
| T4  | Double click, replay, retry                                                                                            | `request_id` unique per person; identical newest answer is a no-op                                               | P5-G3                 |
| T5  | Approval of an old copy after a new one was sent                                                                       | version named in the request, 409 when stale                                                                     | P5-G4                 |
| T6  | Two answers at once corrupt a step                                                                                     | wave lock first through `StrategyTrackerSync::transaction`; one-after-the-other test as in `Pl25GatesTest` l.176 | P5-G5                 |
| T7  | Stored script or HTML in a comment, reason or note reply                                                               | plain text, escaped, no `v-html`, hostile-string test on every field                                             | P5-G6                 |
| T8  | Look-alike text (bidirectional override, zero width)                                                                   | stripped on write; pinned by test                                                                                | P5-G6                 |
| T9  | Flooding, long text, huge thread                                                                                       | limits and named rate limiters (B3, B6), 429                                                                     | P5-G7                 |
| T10 | A note, a note reply, a draft, an unticked item, a file name, money, another brand, an agency email reaches the client | allow-list presenters, extended marker canary, G3 import ban, response key pins                                  | P5-G8                 |
| T11 | Client people see each other's email                                                                                   | only the display name (B10) is sent                                                                              | P5-G8                 |
| T12 | Agency user's email or surname reaches the client                                                                      | display rule: first word only                                                                                    | P5-G8                 |
| T13 | Signed-out, removed person, archived brand, suspended agency, flag off can still write                                 | `EnsurePortalAccess` on every write; tested per case                                                             | P5-G1                 |
| T14 | Agency session reaches a portal write, or a client session reaches an agency route                                     | A and B directions of the wall                                                                                   | P5-G1                 |
| T15 | Comment or answer text in audit, notification row, email, queue tables, logs, Sentry                                   | ids and words only; canary over `jobs`, `failed_jobs`, audit, notifications; mail test                           | P5-G9                 |
| T16 | Deleted client person leaves text and a name                                                                           | scrub on "Delete person" (B11)                                                                                   | P5-G10                |
| T17 | Image of a sent concept copy deleted while a copy holds it, or a deleted image still served                            | "held by a copy" rule; image route re-checks the chain each request (as PL-4.2 S5)                               | P5-G11                |
| T18 | Notification spam to the agency                                                                                        | batching (B8)                                                                                                    | P5-G12                |
| T19 | An approval on behalf passes as a client's own                                                                         | `by_kind`, reason required, shown distinctly, audited as a different action                                      | P5-G13                |
| T20 | Sending on rollback                                                                                                    | notifications and mail after commit; forced-rollback test                                                        | P5-G12                |
| T21 | Old reset behaviour comes back                                                                                         | test that editing an approved concept leaves it approved and marks "changed since approval"                      | P5-G14                |

## B13. Tests and break-reverts

Local-run rule §4.1 is followed: only the files for this chunk plus the Audit, Erasure and Tenancy folders, one run at a time, Pest
serial with `-d memory_limit=1G`, PostgreSQL only on a throwaway `pl51_test` database, database name printed first, never the full
suites, never a flag written outside a throwaway database.

New or changed Pest files (names proposed): `Pl51AnswerModelTest` (D1 to D10, seam, caches, legacy fallback), `Pl51ConceptVersionTest`
(copy, hash, images held, stale 409, `resetIfApproved` gone), `Pl51PortalWriteTest` (allow-lists, rate limits, idempotency),
`Pl51PortalWallWriteTest` (extends `PortalWallTest`), `Pl51CommentsTest`, `Pl51NoteRepliesTest`, `Pl51NotifyTest`, `Pl51SectionAnswerTest`,
`Pl51GatesTest`. Changed: `PortalWallTest`, `WavePortalTest` (marker canary), `PortalGatesTest` (G3), `PortalThreatGatesTest`, the
PL-2.3 concept tests that pin the reset, `StrategyChokePointTest`, the Erasure registry and audit tripwire tests,
`NotificationTypeEnumTest`. Vitest: client-view, portal and main by file with `VITEST_MAX_WORKERS=2`; `templates.spec.ts`.

**Break-reverts** (each gate is shown red by undoing the line it protects, then green again): the 404 filter on one write route; the
CSRF requirement; the idempotency unique key; the stale-version check; the wave lock call; the text cleaner; each rate limiter; one
presenter key added (a note marker); the "held by a copy" test; the Erasure scrub; the after-commit call; the on-behalf `by_kind`;
the removal of `resetIfApproved`. Results are logged in the review file like PL-4.2.

**PostgreSQL:** the whole chunk's Pest files run once on `pl51_test` (PostgreSQL JSON key order, CHECK constraints, partial
indexes behave differently from SQLite, row 87).

**CI for the portal Playwright suites:** only `e2e-portal` (the 11 sign-in tests of `apps/portal/playwright/specs`) runs in CI today. The
PL-4.2 and PL-5.1 suites run only locally. Plan: a new job `e2e-pl` in `.github/workflows/ci.yml` (Postgres 16, Redis, MailHog as in
`e2e-portal`) that creates `pl42_e2e`, starts the API (8000), `apps/main` (5173) and `apps/portal` (5175), runs `playwright.pl42.config.ts`
(`migrate:fresh` plus `Pl42WalkSeeder` in `global-setup`, `MEDIA_DISK_DRIVER=local`) and the new PL-5.1 specs, timeout 25 minutes,
needs only `backend-quick`. Risk: runtime and slow-runner flakiness (tech-debt row 77); if it is flaky it runs as a non-required job
and the local result stays the record.

## B14. Walk seed and draft walk table

Seed `Pl51WalkSeeder` on top of the PL-4.2 world (`Pl42WalkSeeder`): brand Bolt Food, three client people (Anna K., Ben, Dora; two
Active, one Invited), wave 7 with two markets, 3 concepts (one already sent twice), 4 creators, 5 scripts, USPs, personas, matrix,
one agency admin, one manager, one staff.

**The walk BEGINS with Pedram's check of the eight PL-4.2 design fixes (fix 1 to 8 in `pl-4-2-design-differences.md`) and the share
panel at phone width.** Then:

| #   | As             | Do                                                 | Expect                                                            |
| --- | -------------- | -------------------------------------------------- | ----------------------------------------------------------------- |
| 0a  | Pedram         | the eight PL-4.2 fixes, share panel at 390 px      | each fix confirmed or listed                                      |
| 1   | Anna           | open Concepts; approve concept 1                   | footer "Approved by you · date"; panel "1 of 3"; agency bell +1   |
| 2   | Anna           | request changes on concept 2 without a reason      | refused, reason required                                          |
| 3   | Anna           | request changes with a reason                      | red footer, "Catalyst is revising."; reason in the thread         |
| 4   | Ben            | open the same page                                 | concept 1 shows "Approved by Anna K."                             |
| 5   | Ben            | undo concept 1, approve concept 1 again            | history shows two more rows; agency notified each time            |
| 6   | Jess (manager) | open Concepts                                      | pills, banner counts, reason box, count badges                    |
| 7   | Jess           | reply to Anna's comment, resolve it                | client sees "New" reply; thread shows resolved                    |
| 8   | Jess           | edit concept 1 (approved)                          | stays approved; "Changed since approval"                          |
| 9   | Jess           | Send new version                                   | concept 1 Awaiting; client sees "Updated. You approved version 1" |
| 10  | Anna           | answer on the old page with the old version        | refused, page reloads, no row written                             |
| 11  | Anna           | approve a creator, then Suggest another (reason)   | card back to Invited, agency notified                             |
| 12  | Anna           | undo creator approval after the card is Selected   | card back to Invited; beyond Selected: warning only               |
| 13  | Anna           | approve a script, comment on Line 3, reply         | script Approved; Open 1                                           |
| 14  | Anna           | comment on a reference image                       | thread anchored to the image                                      |
| 15  | Anna           | approve USPs; request changes on Personas (reason) | strip text changes; stepper unchanged                             |
| 16  | Jess (staff)   | try Record on the client's behalf                  | not allowed                                                       |
| 17  | Jess (manager) | Record on behalf with no reason, then with one     | refused, then "Recorded by Jess on the client's behalf"           |
| 18  | Jess           | add a note, reply to the note                      | reply works; nothing of it in Preview or portal                   |
| 19  | Jess           | Preview as client                                  | same screens, buttons disabled, nothing saved                     |
| 20  | Jess           | Send reminder twice                                | second refused by the 10-minute limit                             |
| 21  | Pedram         | admin: Delete person Dora                          | her comments read "removed"; answers keep status and date         |
| 22  | Anna           | 21 comments in 10 minutes                          | 429 on the 21st                                                   |
| 23  | Anna           | paste `<b>x</b>` and a link                        | shown as text, link not clickable                                 |
| 24  | Jess           | wave with a flag off                               | pages as they were                                                |
| 25  | Anna           | phone, 390 px                                      | footer stack, comment sheet, no sideways scroll                   |

## B15. Stage split and size

**Stage 1 backend** (pushed, CI green cited): migrations, answer table and seam (13 files rerouted), concept copy, `resetIfApproved`
removal, the portal write routes, comments, note replies, notifications and mails, registry and audit entries, Pest gates and
break-reverts, the walk seeder, the CI job. **Stage 2 web** (local, walked): client-view and portal screens, agency screens, locales,
Vitest, Playwright, the real-browser pass and difference table (§4.2), the walk, the close-out.

**Size against PL-4.2** (measured from git, `51402d02` to `5ff60e5d`): 233 files, 18,633 lines added, 40 commits, one day; backend
Stage 1 about 4,250 lines in 81 files (api app 2.1k, tests 1.5k, migrations 0.3k to 0.6k); web about 14k lines (client-view 7.6k with locales
and tests, main 3.5k, portal 2.4k). **My estimate for PL-5.1: about 1.5 times PL-4.2 in total**: backend Stage 1 about 2 times (nine
touched writers and readers, two new write surfaces, notifications and 24-locale mail, more gates), web Stage 2 about 1.2 times (every
client view gains controls, plus the agency side, plus 24 locales). Range 25k to 30k lines and 60 or more commits. The risk is not
size but the 13-file reroute and the removal of closed PL-2.3 behaviour.

**Where to cut first, in order:** (1) comment edit and delete (keep post, reply, resolve); (2) section-level comments and
section answers on the agency side beyond a status line; (3) "from version 1" carry-over of open comments (show only on the version
written); (4) email batching state (send every event, rate-limited per recipient); (5) the optional history dialog polish. **Never cut:**
the seam, the idempotency, the write wall, the canary, the Erasure scrub, `resetIfApproved` removal.

## B16. Sprint PL-5 close-out (last step)

After the walk: CI run ids and timings recorded, `production-line-sprints.md` closed for PL-5, tech-debt rows (84 closed, 88 F-rows
updated, new rows for what was cut, comment links, section content copy), the merge checklist (B17) updated, the PL-5 review file with the
design difference table (VISUAL and FUNCTIONAL), local-checks line, break-revert log, migration rehearsal on a throwaway database, and
the sprint summary. Still nothing merged or deployed.

## B17. PROD-DATA RISK and merge checklist additions

**PROD-DATA RISK: NONE for PL-5.1.** Nothing is merged or deployed; `main` has no wave tables; every migration is schema-only and
touches no existing row; no backfill, no data migration, no flag write outside a throwaway database. At merge time the whole PL
migration set runs on production for the first time, all create-table or additive on empty tables, each with `lock_timeout = '5s'`.

Merge checklist additions:

1. **Privacy text** for client comments and typed reasons: who sees them (the brand's client people and the agency), how long they are
   kept, what "Delete person" does (open question 1); tech-debt row 48 closed by the person link.
2. **Agency users' names shown to clients** (first word plus the agency name): confirmed by Pedram, and written in the privacy text.
3. **Notification emails** to the agency: the two mails read in at least English and one other language; no comment text in the mail.
4. **Client email** stays the single fixed "new work" mail; no new client mail type.
5. The removal of the concept reset: PL-2.3 behaviour changed on purpose; the stepper and tracker rows checked on a copy of a wave.
6. `e2e-pl` job state (required or not).
7. Image deletion "held by a copy" rule proven on PostgreSQL.
8. The old decision tables: kept unused, or dropped before merge (they hold only dev data); decision by Pedram at merge.

---

## Frame against ruling (differences listed for the review)

| Frame says                                                                  | Built as                                                                | Kind                |
| --------------------------------------------------------------------------- | ----------------------------------------------------------------------- | ------------------- |
| Lock on Creators and Scripts, "unlock when all approved" (13:4412, 13:5062) | no lock; plain sentence; tab not disabled                               | FUNCTIONAL (ruling) |
| Changes-requested footer has no Undo                                        | Undo added                                                              | FUNCTIONAL          |
| "Catalyst is revising. You'll be notified when it's ready"                  | "Catalyst is revising." (no automatic notice to the client)             | FUNCTIONAL          |
| Agency "Approval" dropdown on creators (13:1953)                            | read-only summary                                                       | FUNCTIONAL          |
| Reply and Resolve only on the agency script frame                           | same on every agency anchor; client has Reply and "Open n / Resolved n" | FUNCTIONAL          |
| "Approved by you"                                                           | "you" only for the person who answered                                  | FUNCTIONAL          |
| Reason fields, section approve buttons, phone layout, Home                  | built from the look, no frame                                           | no frame            |

## Open questions

1. **Delete person: what happens to what the person wrote and to the section answers?** Options: (a) scrub comment text to "removed",
   keep status, dates and the answer rows, null the person link (recommended); (b) keep text, null the link and name; (c) delete their
   comments and answers entirely. Cost to change later: (a) to (b) cannot be undone once text is scrubbed; (b) to (a) is one migration
   job.
2. **Who gets the agency notification, since no one owns a brand?** Options: (a) the wave's creator, whoever sent the item, anyone in
   the thread, else all admins and managers (recommended); (b) all admins and managers always; (c) a new "brand owner" field. Cost:
   (a) to (b) is a rule change; (c) is a column and a screen.
3. **Undoing a creator's approval after the card reached Selected:** (a) move the card back to Invited like "suggest another", warn if
   beyond Selected (recommended); (b) never move the card, only warn. Cost: one rule in `WaveCreatorBoardRules`.
4. **Should an agency reply email the client?** (a) no, the manual Notify client plus the in-portal "New" mark (recommended, as in the
   prompt); (b) a tick "email this reply" on the reply box. Cost: a new client mail type and its limits.
5. **Does the client's approval of USPs, personas or matrix make the step done?** (a) no, shown only (recommended: keeps the tracker and
   "Mark as complete" as built, honours "no lock"); (b) yes, done needs both. Cost: (b) touches F1 and the tracker rules.
6. **Portal writes as POST only (recommended) or PATCH and DELETE?** Cost of changing: extend `portalApi.ts` and the wall; small.
7. **"Record on the client's behalf" keeps an optional typed client name?** (a) yes, optional (recommended, the agency often knows who
   said it); (b) no. Cost: one nullable column.

## Not read (plan level)

The frontend components named in the inventory, `ConceptPresenter`, the PL-2.3 concept lock tests, `SharedWaveView` bodies,
the seen recorder's throttle, `docs/security/tenancy.md`, the full tech-debt file, and Figma pages other than the five frames. The
size and the "13 files" count come from the inventory searches and `git diff --numstat`, not from reading each file.

## Changes made by the rulings (record, Stage 1 close-out)

- **Ruling 5** (B5, D6): section approvals are shown only; they never mark a step done.
- **Ruling 6** (B2, D1, D4, D5): approvals belong to an exact copy; "changed since approval" is computed from the content hash; `resetIfApproved` is removed. Concepts follow the script rule, so D1 reads "newest answer on the newest copy".
- **Ruling 10** (B6): the reason with "Request changes" or "Suggest another" is the first comment of its thread; the old approval text is also served in `note` and `comment` until Stage 2.
- **Ruling 11** (B17 item 1): comments and decisions are kept after a client person is deleted; only the identity and the sign-in trail are removed; an admin can remove one comment's text.
- **Ruling 14** (B8): recipients are the wave's creator, the sender and anyone in the thread, falling back to all admins and managers; one email per 30 minutes per recipient and wave; sent after commit (built with `DB::afterCommit`, so it is dropped on rollback).
