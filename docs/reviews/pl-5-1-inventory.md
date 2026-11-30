# PL-5.1 inventory: client approvals and comments (documents only)

Branch `pl`, start point `9ff43ffc`. Nothing in this file is code. Nothing was run, no database was touched, no flag was
written. "Not read" is written wherever I did not open the thing. Pedram's email is not used anywhere.

How to read the line numbers: they are from the files as they are on `pl` today (`apps/api/app/Modules/...`).

---

## A1. The five frames, read with `get_design_context` (file `lYy90qzKk029vjoVCPExs2`)

All five were read in full in this session (ruling 10). Values below are the ones that matter for PL-5.1. The raw outputs
are in the agent tools folder; nothing was taken from memory.

### 13:5062 Client, concepts (the main approval screen)

| Element                                      | Value read                                                                                                                                                                                                                                                                     |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Top bar                                      | 72 px high, bell with badge "2", breadcrumb "Strategy & scripts / Wave 7 / Concepts"                                                                                                                                                                                           |
| Tab strip                                    | bg `#1b1b1d`, border `#2e2e33`, radius 10, padding 6. Tab states: green check circle `#3ecf9e` + "Approved by you" (11 px, `#34c77b`); amber number badge `#f5a524` + "1 of 3 approved"; locked tab "After concepts" at opacity 70                                             |
| Heading                                      | "Review concepts" 22 px semibold. Sub line: "Approve each concept or request changes. Catalyst starts creator selection and scripts once all concepts are approved." (13 px `#a0a0a8`)                                                                                         |
| Concept card                                 | 558 px wide, radius 12, head wash `rgba(139,108,255,0.06)`, tag "CONCEPT n" 10.5 px, title 19 px, chip "For: persona", USP chips, rows with a 120 px label column, Hook and CTA in amber boxes, reference thumbnails (with file names: ruled out), link row                    |
| Footer, approved                             | bg `rgba(52,199,123,0.05)`, check icon, "Approved by you · Sep 15" (`#34c77b`, 13 px medium), "Undo" (`#a0a0a8`)                                                                                                                                                               |
| Footer, awaiting                             | bg `rgba(245,165,36,0.05)`, comment icon + "Comment", button "Request changes" (outline amber, edit icon), button "Approve concept" (bg `#3ecf9e`, text `#0b0b0c`, radius 8). Card border `rgba(245,165,36,0.6)`                                                               |
| Footer, changes requested                    | bg `rgba(240,80,110,0.05)`, "You requested changes · Sep 16" (`#f0506e`), "Catalyst is revising, you'll be notified when it's ready" (12 px `#6e6e76`, refresh icon). **No Undo is drawn**                                                                                     |
| Right column (340 px), panel "Your approval" | 3-segment bar (green `#34c77b`, grey `#3a3a40`, red `#f0506e`, 6 px), "1 of 3 concepts approved", one row per concept with pill "Approved" / "Awaiting you" / "Being revised", amber note with lock icon "Creator selection and scripts start once every concept is approved." |
| Right column, panel "Comments"               | items bg `#232326`, radius 8: avatar initials, "You" + blue badge "Bolt Food", "Jess" + green badge "Catalyst", date line "Sep 16 · Concept 3", input "Comment on a concept...". **No Reply, no Resolve, no open/resolved counts**                                             |

### 13:4096 Client, creators and scripts

| Element                 | Value read                                                                                                                                                                                                                                                                                                                                       |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Strip                   | "Creators 3 of 4 approved", "Scripts 3 of 5 to review", line "Showing English + Slovak"                                                                                                                                                                                                                                                          |
| Creator card            | label "CREATOR", amber border, photo 120x150, tag "SK1", name 20 px, verified mark, region/age/language, category chips, matched persona chip, 3 example thumbnails 44x56, "View profile"                                                                                                                                                        |
| Creator answer          | pill "Awaiting your approval" (amber), button "Approve creator" (green), button "Suggest another" (grey outline, swap icon), note "Approving the creator and the script are separate, both are needed before filming." (11 px, 190 px wide). **No reason field drawn for Suggest another. No Undo drawn**                                        |
| Script block            | label "SCRIPT", title "Lucia Horvathova, Script 1" 22 px, persona line "... ~20s", buttons "Request changes" (amber outline) and "Approve script" (green)                                                                                                                                                                                        |
| Script body             | "Hook A" with Audio hook, Visual, Reference and the hint "Click an image to view full size · comment on it like any line". "Line 3" block with an amber border and an amber banner `Anna K.: "Can we show the live tracker here?" · Jess replied`. Dashed bar "Highlight any line to leave a comment, your Catalyst team is notified instantly." |
| Comments panel (340 px) | title with pill "Open 1" (amber) and pill "Resolved 4" (grey). Items "You" / "Bolt Food" (35m ago · Line 3) and "Jess" / "Catalyst" (20m ago · Line 3). A reply composer (border `#3ecf9e`, bg `#0b0b0c`) "Replying on Line 3" with a "Send" button. List "Other scripts to review". **No Resolve button for the client**                        |

### 13:4412 Agency, concepts

| Element                | Value read                                                                                                                                                                                                                                                                                                    |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Header                 | pill "Concepts in client review", buttons "Preview as client", "Share with client"                                                                                                                                                                                                                            |
| Stepper                | "4. Concepts, Client review · 1 of 3"                                                                                                                                                                                                                                                                         |
| Banner "Approval gate" | bg `rgba(245,165,36,0.08)`, border `rgba(245,165,36,0.4)`, lock icon, title "Creator selection and scripts unlock when the client approves all concepts", line "Sent to Anna K. (Bolt Food) Sep 15 · 1 approved · 1 awaiting · 1 changes requested", buttons "Send reminder" and "Approve on client's behalf" |
| Cards                  | 444 px; pills "Approved by client" (green), "Awaiting client" (amber), "Changes requested" (red, red-bordered card); comment-count badges "1" and "2"; "..." menu; an inline client comment box on concept 3 ("Anna K. · Bolt Food · Sep 16")                                                                 |
| Right column (300 px)  | amber panel "Notes" with a lock badge "Internal"; panel "Comments (3)" with "Anna K." (Bolt Food badge) and "Jess" (Catalyst badge), "Sep 16 · on Concept 3". **No Reply or Resolve drawn here**                                                                                                              |

### 13:1953 Agency, creators

Header pill "Scripts in client review"; stepper "5. Creators 4 confirmed"; "Notes (1)" button; a dropdown "Approval · Approved"
beside "Add creators"; cards SK1 to SK5 with persona and status dropdowns. **No client answer and no client comment is drawn
on the creator cards.**

### 13:3108 Agency, script editor (the only frame with Reply and Resolve)

Rail with per-script statuses (Client review, Approved, Draft, Internal review). Title "Lucia Horvathova, Script 1", "Last
edited by Jess · 20 min ago · v4". Workflow bar Draft, Internal review, Client review (amber, active), Approved, with
"Waiting on client" and a "Mark approved" button. "Line 3" block with an amber border and an amber badge "1 client comment".
Right column 270 px: amber "Notes" (Internal), "Comments (2)" with "Reply" (green `#3ecf9e`) and "Resolve" (grey) under each
comment, a highlighted amber item for the open client comment, input "Comment on this script...".

### What has NO frame (I will say "built from the look, no frame" for each, as in PL-4.2)

1. Approve / Request changes for **USPs, personas, matrix** on the client side. (Only the tab strip of 13:5062 shows "Approved by you"
   under a section tab, which proves the idea but not the control.)
2. The **Home** page and any **phone layout** (all five frames are desktop).
3. A **reason field** for "Request changes" (concept, script) and for "Suggest another" (creator).
4. **Undo** for creators and scripts, and **Undo in the changes-requested state** (the frame draws Undo only for an approved concept).
5. **Edit and delete** of a comment; **Reply and Resolve on the client side**; open/resolved counts on the concepts page.
6. **Section-level** comments (USPs, personas, matrix) and **creator-card** comments.
7. The **"Record on the client's behalf" dialog with a required reason**.
8. The **"changed since approval"** mark (agency and client).
9. **Replies to internal notes** (the Notes panel in 13:4412 and 13:3108 draws no reply).
10. Client answers on the **agency creators step** (13:1953 draws none). The "Approval · Approved" dropdown in 13:1953 has no ruling
    behind it (see plan, section "Frame against ruling").
11. The **bell** on the portal (a badge "2" is drawn; nothing says what it lists).
12. The portal **wave tracker** (P06 in the sprint table): not part of this prompt; not planned here.

Not enumerated: the other pages of the Figma file (the page list was not read; only the cover page was listed this session).
I rely on the repo records (`docs/reviews/pl-4-2-design-differences.md`, `production-line-sprints.md`) for "no frame exists".

---

## A2. The developer brief against Pedram's rulings

The brief as relayed, and where it differs. The rulings win in every row.

| #   | Brief says                                                                                                                                    | Pedram's ruling                                                                                                 | How it is resolved in the plan                                                                                                                                                                                                                      |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Approval states Draft, Internal review, Client review, Approved for sections, concepts, creators, scripts                                     | Only scripts have these five states today (`ScriptStatus`). Concepts have Awaiting, Approved, Changes requested | Nothing is added. The per-kind states stay as built; sections get answers only (approved, changes requested).                                                                                                                                       |
| 2   | "Changes requested" sends the item back to **Draft**                                                                                          | Nothing is forced; no block on editing                                                                          | `changes_requested` is a recorded answer. No status is moved to Draft by a client answer. A script keeps its present rule (a changes-requested answer on the latest version sets `ChangesRequested`, which is the PL-3.3 behaviour and not a lock). |
| 3   | Hard locks: Creators and Scripts "unlock when the client approves all concepts" (banner in 13:4412; tab "After concepts" and note in 13:5062) | No hard locks anywhere; warnings only                                                                           | The lock wording becomes a plain sentence. No step is disabled by an answer. The agency banner stays as a count-and-reminder banner, the lock icon and the word "unlock" go. Client tab "After concepts" is not shown as locked.                    |
| 4   | Editing an approved concept sets it back to "Awaiting client"; otherwise "Changed since approval"                                             | "Changed since approval", locks nothing                                                                         | **The built behaviour is the opposite of the ruling** (`ConceptService::resetIfApproved`, section A3). It is removed.                                                                                                                               |
| 5   | "Approve on client's behalf": leads only                                                                                                      | Agency keeps it for admin and manager, with a required reason                                                   | Built rule (admin, manager) kept; reason becomes required. "Leads" = admin and manager.                                                                                                                                                             |
| 6   | Notifications include "all concepts approved"                                                                                                 | In-app and email for "a client answers or comments"                                                             | "All concepts approved" is a line inside the answer notification, not a third type (plan B8).                                                                                                                                                       |
| 7   | Frame wording "Approved by you"                                                                                                               | Several client people may answer; the latest answer stands                                                      | "you" is shown only to the person who gave the answer; everyone else sees their name (plan B10).                                                                                                                                                    |
| 8   | Comments anchored to "a section, card, field, line or reference image"                                                                        | Anchored to a specific thing                                                                                    | Field-level is not built (no frame shows it); see plan B6 for the anchors that are.                                                                                                                                                                 |
| 9   | Lead does internal approval and sends to the client                                                                                           | No ruling in this sprint                                                                                        | Unchanged: "tick = put forward" (PL-4.2) is the sending step; "internal review" is not built for concepts or sections.                                                                                                                              |

---

## A3. Decisions as they exist today

### A3.1 Three append-only tables, written only "on the client's behalf"

| Table                    | Migration | Columns that matter                                                                                                                                         | Checks                                                                                               |
| ------------------------ | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `wave_concept_decisions` | PL-2.3    | `status` approved or changes_requested, `client_name` (80), `note` (500), `comment` (1000), `source` default 'agency', `recorded_by_user_id`, `recorded_at` | PG CHECKs on status; comment required only for changes_requested; comment only for changes_requested |
| `wave_creator_decisions` | PL-3.1    | `status` approved or suggest_another, `client_name`, `note` (only approved), `comment` (only suggest_another). **No `source` column**                       | as above                                                                                             |
| `wave_script_decisions`  | PL-3.3    | `status` approved or changes_requested, `version_id`, `client_name`, `note`, `comment`, `source`                                                            | as above                                                                                             |

All three: `restrictOnDelete` foreign keys, `recorded_by_user_id` nulled when the user goes, **no client-person column**.

### A3.2 Writers

| Service                                     | Entry                                                                | Wrapper (lock)                                                            | Audit action                |
| ------------------------------------------- | -------------------------------------------------------------------- | ------------------------------------------------------------------------- | --------------------------- |
| `ConceptDecisionService::record` (l.30)     | `POST concepts/{concept}/decision` (`Strategy/Routes/api.php` l.133) | `StrategyTrackerSync::transaction($wave, $actor, [CONCEPTS], ...)` (l.54) | `WaveConceptDecided` (l.75) |
| `WaveCreatorDecisionService::record` (l.34) | `POST creators/{slot}/decisions` (l.63)                              | `WaveCreatorGuard::transaction` (l.58)                                    | `WaveCreatorDecided` (l.74) |
| `ScriptDecisionService::record` (l.28)      | `POST scripts/{script}/versions/{number}/decision` (l.76)            | `ScriptGuard::transaction` (l.52)                                         | `WaveScriptDecided` (l.76)  |

Who may record: concept `WaveConceptPolicy::recordDecision` and `WaveStrategyPolicy::decideCreators` are **admin and manager only**
(`CurrentAgencyRole::canManage`). Script decide: policy not read (route l.76 only; the controller `ScriptReviewController` is not read).
Deleting a concept the client decided on is also admin and manager only (`deleteDecided`).

The "client name" is **required free text** typed by the agency user (`StrategyLimits::CLIENT_NAME = 80`, `DECISION_NOTE = 500`,
`DECISION_COMMENT = 1000`). Tech-debt row 48 says it holds a real third party's name and needs a privacy sentence, and that PL-4
should link it to a real client user. PL-5 does the link: new answers carry `client_person_id`; old rows keep the typed name.

### A3.3 Current-state caches (what every reader looks at)

| Reader                                       | Source                                                                                                                                                                                                                                                                                   | Where                                                                   |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| Stepper, concepts count and done             | `wave_concepts.status` (`ConceptStatus` Awaiting, Approved, ChangesRequested); done = every concept in the market Approved                                                                                                                                                               | `StrategyStepState::countsByMarket` (l.268, the Approved test at l.285) |
| Stepper, creators                            | **latest** `WaveCreatorDecision` row per creator, through `WaveCreatorStepState::readMarkets` (done = at least one Confirmed and Approved, and every slot Declined or Confirmed+Approved)                                                                                                | `WaveCreatorStepState.php:92`                                           |
| Stepper, scripts                             | `WaveScriptStepState::readMarkets`: done = every creator has a live script and every live script is Approved; it reads the approved decision's version `script_revision` for `edited_since_approval`                                                                                     | `WaveScriptStepState.php:86`                                            |
| Script status                                | `wave_scripts.status` (`ScriptStatus` Draft, InternalReview, ClientReview, ChangesRequested, Approved), written **only** by `ScriptStatusService::apply`                                                                                                                                 | `ScriptStatusService`                                                   |
| Board card "n of m scripts approved"         | `wave_scripts.status` in SQL                                                                                                                                                                                                                                                             | `WaveScriptProgress`                                                    |
| Tracker rows under F1 and the Brand page bar | stored `wave_steps` rows, kept in step by `StrategyTrackerSync::transaction` (it takes the wave row lock first, reads step state before and after, applies the F1 row rules)                                                                                                             | `StrategyTrackerSync`, `WaveStrategyRowService`, `WaveTrackerPresenter` |
| Card "Selected" rule                         | `WaveCreatorBoardRules::reconcile` (l.55-62): card moves Invited to Selected when the latest decision is Approved AND the assignment `countsAsSelected()` (`AssignmentStatus.php:120`). A suggest-another decision moves Selected back to Invited; a card beyond Selected is never moved | `WaveCreatorBoardRules.php`                                             |
| Reconcile callers                            | `WaveCreatorDecisionService` (l.97), creator Remove and Replace, the accept listener `ReconcileWaveTrackerOnAssignmentChange` and the queued job `ReconcileWaveTrackerJob`                                                                                                               |                                                                         |

### A3.4 Every direct read of a decision table (these are the sites a new answer store must reach)

`ConceptService.php:80`, `ConceptService.php:552` (purge on concept delete), `ConceptDecisionService.php:96,101`,
`SharedWaveView.php:212,490,519`, `WaveCreatorService.php:192,241` (delete on remove and replace), `ScriptVersionRules.php:68,81`,
`WaveScriptStepState.php:86`, `ScriptImages.php:155` (purge), `WaveCreatorBoardRules.php:55`, `WaveCreatorStepState.php:92`,
`WaveCreatorDecisionService.php:97`, `ScriptVersionPresenter.php:31,46`, `WaveCreatorPresenter.php:50`. Thirteen files.

### A3.5 Script versions, banner and badges

`ScriptVersionService::send` is the only place a version is made. `wave_script_versions.content` is jsonb (`v:1`; hooks, lines,
B-roll codes as sent, brief) built by `ScriptVersionContent::build`. `wave_script_version_images` point at the **same** storage keys
(nothing copied). Unique `(script_id, number)`. Images are deleted only when no live image row and no version-image row holds the
key (`ScriptImages.php` l.78 `$held`, `releaseUnreferenced`). A decision on the **latest** version moves script status; an older
version's decision is recorded but does not move status; `expected_latest_number` gives a 409 when it is stale.
The agency web has `ScriptDecisionBanner.vue`, `ScriptDecisionBadge.vue`, `ScriptDecisionDialog.vue`, `ScriptStatusBar.vue`
(names listed; **contents not read**).

### A3.6 The built behaviour that contradicts the ruling

`ConceptService::resetIfApproved` (l.246): an edit of an approved concept sets it to Awaiting. Callers: `ConceptService` l.221,
`ConceptImageService` l.140 and l.177, `ConceptLinkService` l.48, 89, 112, `UspService` l.218. It writes `reset_to_awaiting` into the
audit metadata and the responses (`ConceptPresenter`, the link and image controllers). This is PL-2.3 ruling Q6 and is pinned by
`ConceptLockTest` and friends. PL-5 must replace it (plan B2/B5). Scripts already do the ruled thing (`edited_since_version`).

### A3.7 Audit actions, payloads, Erasure

- Audit actions today: `wave_concept.decided` (`AuditAction.php:574`), `wave_creator.decided` (:599), `wave_script.decided` (:641),
  `wave_script_version.sent` (:638), `wave_script.status_changed` (:637), `wave_client_concept.put_forward` / `.withdrawn` (:675-676),
  `client.notified` (:677), 8 `client_person.*`, 4 more `wave_client_*`. Flags in payloads: `has_note`, `has_comment` (never the text).
- Payload keys are decided in `Erasure/Registry/AuditPayloadKeys.php` (guard `AuditPayloadKeysGuardTest`: literal arrays, literal
  keys, ids, words and counts only). `AuditActionEnumTest` is a tripwire on the enum. `NotificationType` values must equal an
  `AuditAction` value (`NotificationTypeEnumTest`).
- Erasure (`ErasureRegistry.php`): `wave_concept_decisions` NotApplicable (l.381); `wave_creator_decisions` and `wave_script_decisions`
  keep status, dates and `client_name`, and null `note` and `comment` when the **creator** is erased (l.389, l.419);
  `client_people` (l.425): "Delete person" (`ClientPeopleService::delete`, admin only) ends sessions, runs `ClientPersonAuditScrub::run`
  (clears IP and user agent on that person's audit rows) and deletes the row; `client_section_views` cascades on person delete;
  `wave_strategy_notes` (l.448-449): body scrubbed for notes on a script of an erased creator.
  **Today nothing links an answer to a client person, so "Delete person" has nothing to scrub in answers. PL-5 creates that need.**

### A3.8 Who looks at the result today

| Surface                          | Reads                                                                  |
| -------------------------------- | ---------------------------------------------------------------------- |
| Concepts step header and stepper | `wave_concepts.status` counts                                          |
| Creators step                    | latest creator decision                                                |
| Scripts step and rail            | `wave_scripts.status`, `ScriptVersionPresenter`                        |
| Wave board card                  | `WaveScriptProgress`                                                   |
| Brand page bar and tracker rows  | stored `wave_steps` rows (F1)                                          |
| Client portal and Preview        | `SharedWaveView` l.212 (concepts), l.490 and l.519 (creators, scripts) |

---

## A4. The portal as built

- Eight client JSON routes (plus sign-in and sign-out) under `api/v1/portal` (`Portal/Routes/api.php`): 18 portal routes and 14
  preview, share and notify routes in total. **The only POSTs are `code/request`, `code/verify` (signed out) and `sign-out`.**
  There is no client write route today.
- Session: guard `web_portal`, model `ClientPerson`, cookie `catalyst_portal_session`, table `portal_sessions`, 30 days, host-only;
  `UsePortalSession` swaps the session config by path prefix `api/v1/portal`; Sanctum `statefulApi()` gives session and CSRF.
- `EnsurePortalAccess` checks person, live device, brand not archived, agency not suspended and the flag, on every request.
  `SetPortalTenancy` sets the agency context; portal queries also filter by `agency_id` and `brand_id` explicitly.
- Payloads are allow-lists: `SharedWaveView` is the builder; Preview reuses it (parity test). Tests: `PortalWallTest` (8 tests: every
  route classified, pinned portal table, A and B directions), `WavePortalTest` (exact fields per route, the marker canary, the
  same-404 rule), `PortalGatesTest` (G3: no agency presenter or notes class imported in portal code; G6, G8, G10, G11, G14, G17),
  `PortalThreatGatesTest` (CSRF 419 without a token; a canary over queue tables and audit).
- The wall test's parameter rule (read from the test names, bodies partly read): every id on a portal route must be a ulid scoped to
  the signed-in brand; an id that is unshared, unticked, of another brand, or absent answers the same 404.
- Seen record: `client_section_views` (person, section, first and last seen; written by the recorder; agency read; 12-month prune. The recorder's
  throttle and whether a last-seen time is kept per section are NOT verified in this session; the plan marks where it depends on this).
- Client side: `apps/portal/src/api/portalApi.ts` `send()` supports only `'GET' | 'POST'` and sets `X-XSRF-TOKEN` **only on POST**
  (l.45-80). A PUT, PATCH or DELETE would need that file extended; POST-only needs nothing.

### How a WRITE route is added safely (the pattern the plan uses)

1. Same group as the reads: `web_portal` guard, `EnsurePortalAccess`, `SetPortalTenancy`, the portal session, CSRF through Sanctum
   (a POST without `X-XSRF-TOKEN` is 419, already tested for sign-out).
2. Resolve every id **inside** the brand, the shared set and the signed-in person's tenant, then answer one 404 for everything else.
3. A named rate limiter per person (and per brand per day), a request id for idempotency, the wave lock through
   `StrategyTrackerSync::transaction`, audit with ids only, and a presenter that returns the allow-listed shape.
4. Extend `PortalWallTest` so every write is classified, and every write has the five refusals (signed out 401, no token 419,
   agency session 401, foreign or unshared id 404, flag off 404).

---

## A5. Notes as built, and what "reply" needs

- Table `wave_strategy_notes` (flat): `step` (usps, personas, matrix, concepts, creators, scripts), `market_id`, `script_id`,
  `author_user_id`, `body` text, `edited_at`. Routes `waves.strategy.notes.index/store/update/destroy` (`NoteController`,
  `NoteService`, `NotePresenter`). Body max 2000 (`NoteService::BODY_MAX`), 100 notes per thread. Edit is author only; delete is the
  author or admin or manager. Audit carries `length`, never text.
- **Only classes under `App\Modules\Strategy\Notes` (plus the model, factory, service provider and `StrategyWaveMarketGuard`) may touch
  the table** (`Pl25GatesTest` B16, l.82). `NotePresenter` is the only presenter that serialises a note body. Client and creator
  users are refused on every note route (`Pl25GatesTest` l.116).
- Web: `NotesPanel.vue`, `NotesSheet.vue`, `NotesThread.vue` exist (**contents not read**). PL-2.5 carry-over: build replies once with
  the client comments and apply the same component to notes.
- What a reply needs: a `parent_note_id` column (depth 1), a thread cap, the same author-only edit rules, the audit action for a
  reply, a canary that note text never leaves the agency.
- **Notes can never appear in a portal payload today** because: the portal code may not import `Strategy\Notes` or a notes presenter
  (G3), `SharedWaveView` does not select the table, the marker canary in `WavePortalTest` puts a marker in a note and asserts it is
  absent from every portal and Preview response. I read the test names; the canary body I did not read line by line.

---

## A6. Notifications today

- `NotificationService::notify(User $recipient, NotificationType, ?Model $subject, ?User $actor, array $data, bool $suppressPush)`
  writes the in-app row honouring preferences (`isChannelEnabled`, email through `isEmailEnabled`). **Recipients are `User` only.**
- The body text is not stored: the web renders from `type` and `data` through `apps/main/src/modules/notifications/templates.ts`
  (`LIVE_TYPES`, pinned by `templates.spec.ts` against the backend union; preference groups; `NotificationPreferencesPage.vue`).
  File bodies **not read** beyond headers.
- Precedent for a Strategy-like notifier: `CampaignApplicationNotifier` (called after commit because `after_commit` is false; recipients
  `Agency::notifiableMembers()` = admins and managers, staff excluded; in-app plus queued localised mail). Precedent for batching:
  `Messaging\Services\DebouncedMessageMailer` (30-minute window, atomic conditional UPDATE).
- Mail text: language folders for 24 locales under `apps/api/lang/*`.
- Client side: `ClientWorkReadyMail` is not queued (sent after commit through `PortalMailer::send`) so addresses never rest in
  `jobs` or `failed_jobs`. `ClientNotifyService` limits 1 per wave per 10 minutes and 12 per brand per day; goes to people with
  status Invited or Active.
- **"Responsible for a brand or wave": nobody is.** There is no brand owner column. `waves.created_by_user_id` is NOT NULL.
  Script versions have `sent_by_user_id`; ticks have `put_forward_by_user_id`.

---

## A7. What a concept "frozen copy as sent" needs (by analogy with script versions)

| Script version (built)                                                                     | Concept equivalent needed                                                                                                            |
| ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| `wave_script_versions` (number, `content` jsonb v:1, `script_revision`, `sent_by_user_id`) | `wave_concept_versions` (number per concept, `content` jsonb, `content_hash`, made-by, made-at)                                      |
| `wave_script_version_images` pointing at the same storage keys                             | the same for concept reference images                                                                                                |
| `ScriptVersionContent::build`                                                              | a `ConceptVersionContent::build` that copies **only what the client may see**                                                        |
| "held" rule in `ScriptImages`                                                              | `ConceptImageStorage::deleteAll` is **unconditional today** and must learn the same rule (`ConceptService` purge on delete :552 too) |
| `edited_since_version` through `revision`                                                  | no revision column on concepts: compare a hash of the live client-visible content with the stored copy's hash                        |
| `expected_latest_number` 409                                                               | the client names the version it saw; a newer one answers 409                                                                         |

Content fields the client sees today (from `pl-4-2-review.md`, the Concepts page): title, funnel stage, persona chip, USP chips, angle,
primary message, hook, format and visual, key points, CTA, reference images (no file names), links. The agency-only fields (product,
hypothesis, payoff, origin, notes) are not part of the copy. Row 87 (PostgreSQL returns JSON object keys sorted, SQLite does not)
applies: the hash must be computed from an explicitly ordered array.

PL-4.2 tech-debt row 84 says the same ("a concept approval will need a frozen copy"). No concept copy exists. Pre-PL-5 databases that
ran PL-4.2 have ticks without a copy; production has none (nothing from PL is merged).

---

## A8. Audit, Erasure, Tenancy for client actions and comments

- **Audit:** `Audit::log(action:, actor:, actorType: 'client_person', subject:, agencyId:, after: or metadata:)` is already used for
  `ClientPersonSignedIn` and the like. New actions must be in `AuditAction`, their payload keys in `AuditPayloadKeys`, with no
  names, emails or text in the payload (ids, words, counts, lengths only).
- **Erasure:** a comment body and an answer reason are free text typed by a client person (or an agency user). Rules today scrub text
  only for an erased **creator**. "Delete person" must scrub what Erasure requires for a **client person**: see plan B11 and open
  question 1. `client_people` is the only registry entry for the person; answer and comment tables need entries (RegistryVerifier
  fails the build on an unnamed table or column).
- **Tenancy:** every new table carries `agency_id` and `brand_id`; the agency scope applies on the agency side; the portal filters
  explicitly (the same double filter as PL-4.2). `docs/security/tenancy.md` was **not read**; I relied on the PL-4.2 records
  (D4 evidence in `production-line-sprints.md`).

---

## A9. Abuse and safety for client-written text

Facts from the code: strategy text is cleaned by `StrategyText::clean` (CRLF to LF, control characters removed except tab and
newline, trim, empty to null) and is **rendered escaped everywhere, no `v-html`**. Notes are stored as plain text and a test
(`Pl25NotesTest`, l.97) stores and returns a hostile string unchanged. The decision comment limit is 1000 characters.

What is new with client text: it is written by someone outside the agency, it is shown to **other client people** and to **agency
users**, and it is the first client write. The plan (B6, B12) therefore adds: a length ceiling, removal of bidirectional-override
and zero-width characters, no auto-linking, rate limits per person and per brand, a cap per thread, a no-HTML rule pinned by test,
and a moderation path (agency admin or manager can remove a client comment).

---

## Read and not read

**Read:** the five frames; `production-line-sprints.md` (990 lines; lines about 150 to 740 only by search); `WORKING-PROCESS.md` §4.1,
§4.2, §6; `pl-4-2-review.md`; `pl-4-2-design-differences.md`; the three decision services and models; the three decision migrations;
the step-state classes, `WaveCreatorBoardRules`, `ScriptVersionService`, `ScriptStatusService`, `ScriptVersionContent`,
`WaveScriptProgress`, `StrategyTrackerSync`; the portal route file, middleware, `PortalWaveController`, `PortalAuthController`;
`NoteService` (constants and the length lines), `NotePresenter` (head), `WaveConceptPolicy`, `WaveStrategyPolicy`; the Erasure registry
lines named above; `NotificationService`, `CampaignApplicationNotifier` and `DebouncedMessageMailer` headers; `ClientNotifyService`;
`portalApi.ts` l.45-80; `ci.yml` `e2e-portal`; tech-debt rows 48, 75, 82-88 (as lines); the PL-4.2 git history for sizes.

**Not read:** `docs/tech-debt.md` beyond the rows above; `docs/security/tenancy.md`; `docs/reviews/pl-3-3-plan.md` in full;
all of `apps/main/src/modules/strategy/components/*` (concept card, decision dialogs, banners, notes components) and
`packages/client-view/src/components/*`; the portal pages and stores; `templates.ts` body and the preference page; `ConceptPresenter`;
`ScriptReviewController`, `ConceptController`, `WaveCreatorController` bodies; script-decision policy; `WaveCreatorService` internals;
`Pl42WalkSeeder`; `SharedWaveView` bodies (only the decision lines and the function list); the "R-rulings", PL-2.x and PL-3
sections of the sprints file in full; Figma pages other than the five frames and the cover.
