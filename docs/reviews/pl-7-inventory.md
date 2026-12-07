# PL-7 inventory: video editing

Date: 2026-12-07. Branch `pl`, tip `bdfe21a2` (equal to `origin/pl` after `git fetch origin`; working tree clean).
Documents only: no code, no migration, no test run, no push. Read with `pl-7-plan.md`.

## 0. What was read

**The design: read from the design data.** Figma file `lYy90qzKk029vjoVCPExs2`, page "VIDEO EDITING" (`196:94`), through the Figma connection:

- `get_metadata` of the page: every frame id and name, and the text of every text layer of frames 01 to 07 (extracted from the layer
  names, which carry the text). Frame ids: 01 `209:6824`, 02 `209:7208`, 03 `209:7721`, 04 `209:7969`, 05 `209:8287`,
  06 `209:8644`, 07 `209:9858`. Also the section notes (`209:6805`, `209:11121`) and the eight "Flow step" labels.
- `get_design_context` of **frame 01 only** (code and screenshot, read in full). For frames 02 to 07 I did not call
  `get_design_context` (each returns about 25k tokens of generated code); I read their text layers from the metadata and looked at
  the PNG exports of 02, 03, 05 and 06 in `/Users/pedram/Desktop/screenshots/Video Editing/` (read-only, nothing copied). **Frames
  04 and 07 were read as text layers only, not as pictures.** The `get_design_context` calls for 02 to 07 are a screens-stage task
  (WORKING-PROCESS §4.2): every screen with a frame gets its difference table then.
- Frames 08 to 17 (PL-8): titles only, as asked.
- **There are no 390 px frames** for any editor screen. There is **no frame** for the agency side of: inviting an editor, assigning
  a job, the wave's editing spec, the brand kit, or the agency's review player (frame 06 is the editor's view of client feedback;
  the client player 15/15b/15c is PL-8).

**Documents read in full:** `CLAUDE.md`; `docs/reviews/pl-6-3-review.md`; `docs/reviews/pl-6x-1-a1-design.md`;
`docs/reviews/production-line-sprints.md` lines 1 to 64 (sprint table, flags, missing designs, design rulings), 553 to 640 (PL-6 input,
PL-6 rulings, PL-6X), 1412 to 1543 (PL-6.3 close-out to PL-6X close-out); `docs/ACTIVE-PHASE.md`; `docs/runbooks/deploy-log.md`
"WHERE WE ARE" and "RULES FOR STAGING"; `docs/WORKING-PROCESS.md` §5; `docs/tech-debt.md` rows 100 to 134 (their first lines; 113,
118, 123, 130 in full).

**Skimmed:** `docs/reviews/pl-6-3-plan.md` §3, §4, §6, §7 (state machines, upload protocol, locks, routes); `docs/feature-flags.md`
lines 1 to 75; `docs/security/tenancy.md` headings; headings of `WORKING-PROCESS.md` and `CURSOR-INSTRUCTIONS.md`;
`commitlint.config.cjs`.

**Not read in this session:** `docs/CURSOR-INSTRUCTIONS.md` and `docs/PROJECT-WORKFLOW.md` in full; `docs/reviews/RESUMPTION-TEMPLATE.md`;
the rest of `production-line-sprints.md`; `docs/tech-debt.md` before row 100; `docs/02-CONVENTIONS.md`, `07-TESTING.md`,
`08-DATABASE-EVOLUTION.md`; `docs/00` to `10` beyond their titles; `pl-6-3-inventory.md`. Never read: any `.env` file, `~/secrets`,
the databases `catalyst` and `catalyst_demo`.

**How the code was read.** Two read-only search helpers mapped (a) footage, scripts, waves, board, erasure and files, and (b) roles,
guards, flags, notifications, rate limits and the portal identity, each with `path:line`. I checked by hand: `BoardDefaults.php:115-127`,
`FootageReviewService.php:43,188`, `ErasureRegistry.php:405-417`, `WaveStepKey.php:27-37`, `SetTenancyFromAgencyRoute.php:60-82`,
`AgencyRole.php:17-22`, `AgencyLayout.vue:75-86`, `Agency.php:114-127`, `BrandPolicy.php:76-93`, `FootageSubmissions.php:144-162`,
the `waves` migration, and that `notifications`, `audit_logs` and `agency_users` have no CHECK on their type or role column. Every
other `path:line` below is from the helpers' reports and was **not re-opened by me**; the route counts in §3 were counted by hand by
a helper, not by a script (the plan pins them with an architecture test).

## 1. The frames, one by one

The section note (`209:6805`) says: editors log in to a separate workspace with no strategy or creator tools; jobs come from approved
footage and the final script, assigned by a strategist or claimed from the open pool; editors download, edit in Adobe, upload; the
agent checks subtitles; when every ad of the month is complete the batch goes to the client on a Frame.io-style link; the client's
feedback opens a revision round. The eight flow steps: footage approved and final script, job created, editor downloads and edits,
upload final ads, agent checks subtitles, all monthly ads complete, client reviews batch, revision round to V2.

### Frame 01 · Editor – My jobs dashboard (`209:6824`)

**Shows.** A shell with the logo and an "EDITOR" badge; side menu: My jobs, Open pool (count), Monthly deliverables, Revisions (count),
Files, Messages, Settings; bell; the editor's name. "Good morning, Marco" with a summary line. Four counters: Assigned to me (with
"2 due this week"), Ready to edit ("Footage approved"), Agent flags to review, Client revisions ("Round 1 · Wolt Oct"). "Assigned to me"
table: brand tile, "Creator — Script n", "Brand · Wave n · Oct deliverables", market (SK, RO, CZ), deliverables ("3 ads · 9:16",
"9:16 + 4:5"), stage chip (Ready to edit, Editing, Agent flags · 3, Client changes · 2, Submitted), due date with "Assigned by Jess",
"Claimed from pool", "Revision round 1", "Waiting on batch"; search and a Stage filter. "Open pool" card with Claim buttons
("Brand · Wave · 3 ads · SK · Due Fri 24"). "Monthly deliverables" card: per brand and month, "12/18" and a bar.

**Exists today.** Nothing of the editor shell. The agency shell is `AgencyLayout.vue` with a static menu (`AgencyLayout.vue:75-86`).
The bell exists (`AgencyNotificationBell.vue`). Board columns In edits, Client review, Approved exist on wave boards
(`BoardDefaults.php:115-127`) and nothing moves a card into them except walk seeders. Wave step keys for editing exist with no code
behind them (`WaveStepKey.php:27-37`).

**Missing.** The Editor role, the editor shell and menu, jobs, the pool, claim, due dates, the counters, the list and filter.

**Left out.** "Agent flags to review" counter and "Agent flags" stage (R2, PL-9). "Client revisions" and "Client changes" as client
events (R3, PL-8): in PL-7 the same places show the agency's "Changes requested" (P12). "Monthly deliverables" by month: PL-7 groups
by wave (plan Q21; the month object is PL-8). "Files" and "Messages" in the menu (P1, P10; plan Q1). "Due" needs a rule no ruling
covers (plan Q7).

### Frame 02 · Job brief – Script & footage (`209:7208`)

**Shows.** Breadcrumb My jobs › Brand › Wave › "Creator — Script 1"; state chip; "Download footage" and "Upload final ads". A
five-step bar: Brief received (from Jess, date), Footage approved (19 clips · Wave 7), Edit (3 ads to deliver), Upload & agent check,
Client review (monthly batch). "Deliverable spec · From the brief": ads to deliver (3 — Hook A, B, C + shared body), format
(9:16 · 1080×1920 · MP4 H.264), length (15–25 s each), subtitles (burned-in · Slovak · brand font), placement (Meta Reels & Stories —
keep safe zones), end card (logo + "Order now" · 2 s). "Editing notes from the strategist" (Jess · date, free text). "Script & approved
footage" with a language switch ("SK · Showing Slovak + English"): one card per hook ("Hook A · Ad 1") and per body line ("Line 3 · body
· All ads"), each with Audio (local text and English), Visual, On-screen, and the approved clips beside it (thumbnail, length, file name,
shot type), "Download 1 clip", "Download 4 clips"; the rest collapsed ("Hook C · Line 2 · Line 4 · Line 5 – CTA · 4 more sections · 11
clips"). Right rail: "Files for this job" (Approved footage 19 clips · 2.1 GB; Music – office pack · 3 tracks · licensed; Brand kit:
logo, fonts, end card .prproj; Brief & script PDF · SK + EN), "Open in Adobe", "Download everything · 2.4 GB", "Includes a Premiere Pro
project with clips pre-sorted by section". "Creator" card: name, "Bratislava · SK1 · The Office Lunch Organiser", "Filmed 23 Oct ·
iPhone 15 · 4K 30fps · natural light". "Questions?" card: the strategist's name and role, "Message".

**Exists today.** The frozen script content per brief (`handoff_brief_version_scripts`, `2026_12_03_100002...:41-56`, read through
`Handoff/ApprovedScriptSet.php`): hooks with audio and overlay texts per language (`wave_script_hook_texts`, unique
`(hook_id, field, language)`), lines with texts per language, B-roll with computed codes, shot type and visual description
(`ScriptVersionContent.php:31-108`). Approved clips per hook, line and B-roll with lanes video and voice (`footage_slots`, `footage_clips`,
`lane`), the creator's extra files per script (`footage_extras`). Signed play and download links for the agency
(`FootageReviewService.php:75-105`, 15 and 5 minutes, downloads audited). The wave's market and the creator's persona (PL-2, PL-3).

**Missing.** The job page; an editor route to footage (today footage links sit only behind `reviewFootage` under the strategy routes,
`Strategy/Routes/api.php:95-101`); the editing spec (P6); the editing notes (P4); the brand kit (P7); the thread (P10); clip
thumbnails and lengths (none exist: tech-debt row 118, no conversion ruled).

**Left out.** "Open in Adobe" and the Premiere project (P5). The zip of "Download everything" (P5: one file after another). "Brief &
script PDF" (no PDF is built anywhere; the script is on the page; plan Q8). "Filmed 23 Oct · iPhone 15 · 4K 30fps" (needs a server
probe of the file, ruled out by R5). The creator's city "Bratislava" (P4: name and market only; plan Q8). Clip thumbnails (R5; a play
button and the file name instead). The five-step bar's "agent check" step (R2) and "Client review" step (R3): the bar keeps its steps
with PL-7's names (plan §6).

### Frame 03 · Upload final ads (`209:7721`)

**Shows.** "Upload final ads · 3 ads expected for this job · 1 of 3 uploaded"; "Save & finish later"; "Run agent check" (disabled).
One card per ad ("Ad 1 · Hook A + body"): the player with burned-in subtitles, length, file name, "1080×1920 · 0:19 · 84 MB", "Uploaded ·
Agent check queued"; "Uploading… 64% · 58 / 91 MB" with a bar; an empty card "Drop final export here · MP4 / MOV · 9:16 · up to 2 GB ·
No file yet · Name as CREATOR_MARKET_HOOK_V1 · Waiting for upload". Right: "Automatic checks · Run by Catalyst Agent on every upload"
(resolution, duration within range, audio peaks below -1 dB, burned-in subtitles detected, subtitles match approved script) and "Naming ·
CREATOR_MARKET_HOOK_V#.mp4 — versions are tracked automatically".

**Exists today.** The resumable multipart upload straight to the bucket: storage seam `FootageStorage` / `S3FootageStorage`
(`Footage/FootageStorage.php:13-45`, `Footage/S3FootageStorage.php:17-150`), three-phase completion with no lock across a store call
(`Footage/FootageCompleter.php:18-29`, `verify` `:135-195`), the MP4 and MOV sniffer that accepts HEVC (`Footage/FootageSniffer.php:25-91`),
limits 2 GiB and 16 MiB parts (`Footage/FootageLimits.php:14-35`), the browser uploader with 3 parts in flight and retries
(`packages/api-client/src/footageUpload.ts:69-80,134-139`), the sweeper (`handoff:footage-sweep`, `bootstrap/app.php:90`).

**Missing.** Ads, ad versions, the upload routes for editors, the browser reading of length and pixel size (P8).

**Left out.** "Run agent check" and the whole "Automatic checks" panel (R2, PL-9), except that the length and pixel size against the
spec are shown as information (P8). "Audio peaks" (needs a server probe, R5). "Save & finish later" is not needed (every finished upload
is kept). The naming rule is shown as advice only (we name downloads ourselves; nothing checks the editor's name).

### Frame 04 · Agent subtitle check – flags & override (`209:7969`)

**Shows** (text layers only): "Agent subtitle check · 2 flags open", "Download flag list (.csv)", "Submit all ads", per ad "All clear",
"3 flags", "Checking…", a player with time code "00:00:04:02 / 00:00:21:00", "24 lines checked · 21 match · 3 flagged", flags with
time, kind (Spelling, Wording, Timing), "Approved script" against "On screen", "Upload fixed version", "Mark as intentional",
"Overridden by you", "Why is this OK? (shared with strategist)", "Submit Ad 2 anyway".

**Left out entirely (R2, PL-9).** Nothing of it is built. The one thing PL-7 keeps in mind: the player and time codes of PL-7.3 are the
ones PL-9 will reuse for flags.

### Frame 05 · Monthly deliverables – batch progress (`209:8287`)

**Shows.** In the editor app: "Bolt Food — October deliverables · Wave 7 · SK + RO · 18 ads from 6 creators · client review due 24 Oct";
"Download all"; a banner "The batch goes to the client once all 18 ads are complete · 2 left · …" with "Go to open items". One block
per creator ("Lucia Horváthová · SK1 · Edited by Marco Silva · 1/3 complete") with one tile per hook (file name, state chip Complete,
Agent flags, Editing; "Agent: …"). "3 more creators" collapsed. Right: "October batch · 16 of 18 ads complete", counts per state, "Send
batch to client · Unlocks when all 18 ads are complete", "Client review link … Preview as client".

**Exists today.** Nothing. There is no month or batch object (`waves` has `go_live_on` and no month, `2026_11_17_100000...:43-66`); the
design ruling of 2026-11-13 says a month can hold two waves and the monthly batch is its own object (`production-line-sprints.md:62`), and
"the strategist picks the month when sending a batch" (`:57`).

**Missing.** The deliverables page (P11).

**Left out.** "Send batch to client", "Client review link", "Preview as client", "client review due" (R3, PL-8). "Agent: …" lines and
"Agent flags" state (R2). Grouping by month (plan Q21: PL-7 groups by wave; the month object is made in PL-8). "Download all" of a whole
wave (plan Q9: not in PL-7).

### Frame 06 · Revision round – client feedback to fix (`209:8644`)

**Shows.** Breadcrumb Revisions › Bolt Food — October › Round 1; "Revision round 1 — Bolt Food October · Due Wed 22 Oct"; "Download
comments (.xml for Premiere)"; "Resubmit batch · 0/5 fixed" (disabled). Left: "Client submitted feedback on the whole batch · 20 Oct",
"13 approved · 5 need changes", a list of ads with "3 comments · Changes" or "Approved". Centre: the player with a red ellipse drawn on
the frame, time code "00:00:17:12", version switch "V1 › V2 · upload". Right: "Client feedback · LUCIA_SK_HOOK-B_V1 · Changes requested ·
3 comments · 1 done", each comment with a tick box, time ("00:02"), author ("Anna K. · Client"), a "Drawing" mark, the text (struck through
when done); "Note from Jess" (the strategist's note on top of the client's comments); "Upload V2 · agent re-checks subtitles automatically".

**Exists today.** No time-coded comment or drawing anywhere (searched `timecode|time_code|at_ms|annotation|currentTime` in the API, the
migrations, `apps/main/src` and `packages/api-client/src`). Reusable shapes: threaded anchored comments with client or agency author
(`wave_client_comments`, `2026_12_02_100001...:32-102`; `WaveClientComment.php:33-35`; `ClientActor.php:15-46`), idempotent `request_id`,
edit and delete tracking; footage re-film notes with a round counter (`footage_submissions.refilm_round`, notes cleared on resubmit,
`FootageSubmitService.php:85-94`).

**Missing.** Comments at a time, drawings, versions of an ad, rounds, ticks, resubmit, the compare switch.

**Left out.** The client as the source of the round (R3: in PL-7 the round comes from the agency's review; PL-8 feeds the same page from
the client). "Download comments (.xml for Premiere)" (P9). "agent re-checks subtitles" (R2). "Resubmit batch" becomes "Resubmit" for one
job (plan Q19). The frame's frame-accurate time code "00:00:17:12" (plan Q16).

### Frame 07 · Strategist – Send batch to client (`209:9858`)

**Shows** (text layers only): the agency shell (Dashboard, My creators, Discover, Talent pools, Brands, Campaigns, Files, Messages,
Settings; "Jess Taylor"); the same deliverables page as frame 05 ("All 18 ads complete — ready to send to Bolt Food"); a dialog "Send
October batch to Bolt Food · 18 ads · all complete · agent checks passed" with reviewers (name, e-mail, "Brand lead", "Can approve"),
message, link settings (remember reviewers 90 days, anyone with the brand's domain, allow downloads, link expires 30 days), the link,
"Send to 2 reviewers".

**PL-7 takes** the agency's deliverables page (P11) with a "Ready for the client" state where the frame has "ready to send". **Left out:**
the whole Send dialog and link (R3, PL-8). Note on the frame itself: it shows "Edited by Jess Taylor" where frame 05 shows "Edited by
Marco Silva" for the same creator, and "1/3 complete" under "18 of 18 complete": copy left from frame 05, not a requirement.

## 2. The code this sprint reuses, and what it must not disturb

| Piece                  | Where                                                                                                                                                                                                                        | How PL-7 uses it                                                                            | Must not disturb                                                                                                                                                                  |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Hand-off flag          | `Strategy/Features/HandoffEnabled.php:26-48` (`active()` ANDs with `PortalEnabled`)                                                                                                                                          | `editing_enabled` needs it, the same way                                                    | its prerequisites chain                                                                                                                                                           |
| Footage tables         | `footage_submissions` (`2026_12_04_100000`), `footage_slots` (`..._100001`, `lane` `2026_12_06_100100`), `footage_clips` (`..._100002`), `footage_extras` (`2026_12_05_100007`)                                              | read only: the approved current clip per slot and the extras of a script                    | **frozen**: staging ran branch `pl` at `eb58f889` (deploy log "WHERE WE ARE"); no edit in place, any change is a new migration (WORKING-PROCESS §5). PL-7 plans no change to them |
| "Footage approved"     | `FootageSubmissions::settle` (`Footage/FootageSubmissions.php:144-162`), `allApproved` (`:123-128`)                                                                                                                          | the moment jobs are made (plan §1.3)                                                        | the settle rule, its audit row, the creator's notice                                                                                                                              |
| Re-film after approval | `FootageReviewService::refilm` (`:174-207`), refused once the card is in `in_edits`, `client_review`, `approved` (`EDITING_STAGES` `:43`, `:188-190`)                                                                        | PL-7 moves the card to In edits when an editor starts (plan Q4), so this rule starts biting | the rule and its code `footage.editing_started`                                                                                                                                   |
| Brief versions         | `handoff_brief_versions` and `handoff_brief_version_scripts` (`2026_12_03_100002`), `ApprovedScriptSet` (`Handoff/ApprovedScriptSet.php:26-65`), Send update (`Handoff/HandoffSendService.php:231-257,382-394`)              | the job pins the script version of the brief                                                | Send update and its reconcile                                                                                                                                                     |
| Script content         | `ScriptVersionContent::build` (`Services/ScriptVersionContent.php:31-108`); tables `wave_script_hooks`, `_hook_texts`, `_lines`, `_line_texts`, `_broll`, `wave_market_script_languages`                                     | the job page renders the frozen content; one ad per hook                                    | the content JSON shape                                                                                                                                                            |
| Storage                | `FootageStorage` and `S3FootageStorage` (bound `StrategyServiceProvider.php:58-59`), `media` disk                                                                                                                            | ad versions use the same seam and disk, a different key prefix                              | the footage key pattern `.../footage/{brief}/{clip}` (`FootageCreatorService.php:362-373`)                                                                                        |
| Sniffer and limits     | `FootageSniffer.php:25-91`, `FootageLimits.php:14-35,61-74,97-106`                                                                                                                                                           | same checks for ad files (MP4, MOV, 2 GiB)                                                  | —                                                                                                                                                                                 |
| Browser uploader       | `packages/api-client/src/footageUpload.ts` (`FootageUploadApi` `:19-32`, `createFootageUploader` `:134`)                                                                                                                     | the same uploader with an ad-version API object (R5)                                        | its behaviour for creators and the app                                                                                                                                            |
| Player                 | `FootageReviewDialog.vue` (`<video>` `:445-456`, `noPicture()` `:161-165`, "cannot play" `:469-476`)                                                                                                                         | the HEVC lesson and the "cannot play, download instead" fallback                            | the dialog                                                                                                                                                                        |
| Board                  | `BoardCardMoveService::moveByRule` (`:106-134`, asserts the wave lock), `WaveCreatorBoardRules` (`:107-145,194-217`)                                                                                                         | a new rule `toInEdits`                                                                      | manual moves (`:36-95`), the Submitted rule                                                                                                                                       |
| Comments precedent     | `wave_client_comments` (`2026_12_02_100001`), `ClientActor`                                                                                                                                                                  | the author model (agency user or client person) for ad comments                             | —                                                                                                                                                                                 |
| Notifications          | `NotificationService::notify()` (`Services/NotificationService.php:56-79`), `NotificationType` (`Enums/NotificationType.php`), mail pattern `ClientActivityNotifier.php:110-128` + `User::mailLocale()` (`User.php:157-162`) | new types for editors and the agency                                                        | `Agency::notifiableMembers()` (admins and managers, `Agency.php:114-127`)                                                                                                         |
| Audit                  | `Audit::log` (`Audit/Services/AuditLogger.php:64-110`), `AuditAction` enum, `AuditPayloadKeys.php:68-81` allow-list                                                                                                          | new actions, ids and codes only                                                             | —                                                                                                                                                                                 |
| Erasure                | `ErasureRegistry.php` (`tables()` `:42-45`, footage `:405-417`), `RegistryVerifier.php` (CI fails on an unlisted table or column)                                                                                            | every new table and column listed                                                           | the footage rules                                                                                                                                                                 |
| Rate limits            | `StrategyServiceProvider.php:92-95` (`footage-*`, `agency-comments` 60/min)                                                                                                                                                  | new named limiters                                                                          | —                                                                                                                                                                                 |
| Walk baselines         | `walk.mjs`, `docs/reviews/walk-linux-baselines/`                                                                                                                                                                             | agency and creator baselines unchanged with the flag off                                    | —                                                                                                                                                                                 |

## 3. Roles and route guards today, and what a new role must be kept from

### 3.1 Roles and membership

- Three roles, a PHP enum: `AgencyRole::AgencyAdmin|AgencyManager|AgencyStaff` (`Agencies/Enums/AgencyRole.php:17-22`). The column is
  `string(32)` with no CHECK (`2026_05_07_010100_create_agency_users_table.php:43`): **a new value needs no migration**.
- Membership: `agency_users` (`agency_id`, `user_id`, `role`, `invited_by_user_id`, `invited_at`, `accepted_at`, soft deletes), unique
  `(agency_id, user_id)` (`:56`). The schema allows several agencies per user; `SetTenancyContext` takes the first
  (`Core/Tenancy/SetTenancyContext.php:17-23,53-69`).
- Invitation: `CreateInvitationRequest.php:20` validates `new Enum(AgencyRole::class)`, so **a new enum case is invitable at once**.
  Only an admin invites (`InvitationController.php:318-336`). Accept (`AgencyInvitationService.php:117-129`) does not change
  `users.type`: a creator who accepts stays a creator (`apps/main/src/core/router/guards.ts:278-285`). The role options on the web are
  hard-coded (`InviteUserModal.vue:49`, `AgencyUsersPage.vue:81`); the admin app lists the three roles (`AdminAgencyController.php:249-251`);
  the client types too (`packages/api-client/src/types/user.ts:166`, `types/agency.ts:858`).

### 3.2 The API side

- **There is no role middleware.** `tenancy.agency` (`SetTenancyFromAgencyRoute.php:60-82`) checks an accepted, non-deleted membership
  and answers 404 otherwise; **it never reads the role**. Roles are checked inside controllers and policies, four ways: `CurrentAgencyRole::for()`
  (`Core/Tenancy/CurrentAgencyRole.php:19-41`) compared with `!== null` (any member); private `hasAnyRole` lists; explicit three-role
  lists in `CampaignPolicy` (`invite` `:60-66`, `review` `:76-82`, `message` `:91-97`, `attachContract` `:105-111`; a new role is
  **denied** there); inline admin checks.
- **What a new role gets by default** (helper's hand count): **176 of 274** agency-scoped routes check membership only.

| Module              | Group                                           | Routes | Member-only (a new role gets them)                                                                                                                                         |
| ------------------- | ----------------------------------------------- | ------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Agencies            | `Agencies/Routes/api.php:38-174`                | 22     | 13: settings show, members, dashboard ×2, creators index and show, discover ×2, availability, files index, init, complete, show                                            |
| Strategy            | `Strategy/Routes/api.php:40-187`                | 115    | 101: USPs, personas, angles, matrix, concepts, scripts, notes, client comments, copy, footage review, creator add, edit, replace, remove, hand-off settings, brief preview |
| Waves               | `Waves/Routes/api.php:24-49`                    | 16     | 7                                                                                                                                                                          |
| Boards              | `Boards/Routes/api.php:31-64`                   | 10     | 3 (board show, automations, card movements)                                                                                                                                |
| Brands              | `Brands/Routes/api.php:24-65`                   | 13     | 4                                                                                                                                                                          |
| TalentPools         | `TalentPools/Routes/api.php:25-54`              | 10     | 4                                                                                                                                                                          |
| Campaigns           | `Campaigns/Routes/api.php:33-153`               | 30     | 6                                                                                                                                                                          |
| Messaging           | `Messaging/Routes/api.php:37-61,90-110,159-173` | 19     | 14 (including the relationship message **store**)                                                                                                                          |
| Portal, agency side | `Portal/Routes/api.php:131-183`                 | 39     | 24 (client access, questionnaire, client preview ×13)                                                                                                                      |

- Controllers with no gate at all: `DashboardSummaryController`, `DashboardActivityController`, `MembershipController::index`,
  `AgencySettingsController::show` (`:29`), `AgencyRelationshipMessageController` `inbox`, `index`, `markRead`, `GetJobController`.
- Outside the tenancy stack, any signed-in user reaches: `GET/PATCH me` (`Identity/Routes/api.php:61-71`), `me/notifications` and
  preferences (`Notifications/Routes/api.php:32-51`), `GET jobs/{job}` (`TrackedJobs/Routes/api.php:25`), `creators/me/*`
  (`Creators/Routes/api.php:85-87`, Messaging `:63-144`, needs `verified`; an agency user has no creator row so these answer empty or 404 —
  **not proven for an editor; the plan tests it**), bulk creator invite (`Creators/Routes/api.php:313-316`, admin check inline).
- **Pre-existing, found while reading:** `BrandPolicy`, `CampaignPolicy`, `TalentPoolPolicy`, `AgencyFilePolicy`,
  `AgencyCreatorRelationPolicy` take the user's **first** accepted membership with **no agency filter** (`BrandPolicy.php:78-86`). A
  user in two agencies would be judged by the role in whichever comes first. Today every account has one agency in practice; the plan
  keeps editors to one agency (P1) so the wall does not depend on this. Not a PL-7 change; worth a tech-debt row (plan §10).

### 3.3 The web side (`apps/main`)

- One `beforeEach` runs the names in `meta.guards` (`core/router/index.ts:41-59,122-125`). `RouteMeta` has `guards`, `layout`, `wide`
  only: **no roles meta** (`modules/auth/routes.ts:38-70`). Guards (`core/router/guards.ts`): `requireAuth` `:57-84`, `requireGuest`
  `:98-106`, `requireMfaEnrolled` `:121-136`, `requireMfaUnlessExempt` `:165-183`, `requireAgencyAdmin` `:196-202`,
  `requireOnboardingAccess` `:232-262`, `requireAgencyUser` `:306-327`, `requireAccountDeletionEnabled` `:340-352`.
- Every agency page uses `['requireAuth','requireAgencyUser']` (dashboard `:217-220`, waves `:333-336`, strategy `:341-393`, campaigns
  `:402-417`, files `:456-459`, settings `:509-512`, notifications `:523-538`, and roster, messages, discover, brands, pools); only
  `/agency-users` (`:481-486`) and bulk invite (`:497-502`) add `requireAgencyAdmin`. An architecture test pins the agency-user guard
  (`tests/unit/architecture/agency-routes-agency-user-guard.spec.ts`).
- The side menu is a static list with no role hiding (`AgencyLayout.vue:75-86`, rendered `:132-142`).
- The role reaches the client in `/me` (`UserResource.php:107-157`), seeded into `useAgencyStore` (`currentRole` `:95`, `isAdmin` `:97`).
- Landing: everyone who is not a creator goes to `app.dashboard` (`SignInPage.vue:244-273`, `guards.ts:102,243`).

### 3.4 What an Editor must be kept from (complete list)

API: every route of the nine groups above except the new editing routes; the no-gate controllers; `GET jobs/{job}` of another user's job
(already per user); the agency settings, members, invitations and dashboard; every portal agency-side route; every Messaging route;
every board route (the editor's card moves are side effects of the job, never a call); every footage-review route (the editor gets its
own download route, plan §2). Web: every route under the agency shell except the editor's own pages and the personal account pages; the
agency menu and the agency layout as a whole; the agency bell's links into agency pages.

The editor keeps: sign-in, 2FA, `GET/PATCH me` (with the role), personal settings (profile, password, 2FA, language, notification
preferences: plan Q1), `me/notifications`, and the editing routes of their own agency.

## 4. Personal data: every place it would be stored or shown

| Data                             | Stored where (new or existing)                                                       | Shown to                                                            | Note                                                                                                                      |
| -------------------------------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Editor's name and e-mail         | `users`, `agency_users`, `agency_user_invitations` (existing)                        | agency members list; the editor's own name on jobs and deliverables | e-mail never on job pages                                                                                                 |
| Creator's name, market, persona  | existing (`creators`, `wave_creators`, personas)                                     | the editor on the job page                                          | **no contact details, no city** (P4; the frame's "Bratislava" is `creators.region`, `2026_05_14_100000...:48`, not shown) |
| Creator's voice and face         | footage objects (existing, kept on erasure) and the ads made from them (new objects) | editor and agency                                                   | ads belong to the brand (P13)                                                                                             |
| Creator's "what I actually said" | `footage_slots.said_text` (existing, scrubbed on erasure)                            | editor sees it beside the line (useful for subtitles)               | plan Q8                                                                                                                   |
| Ad file names                    | `editing_ad_versions.original_filename` (new)                                        | editor and agency                                                   | the naming rule puts the **creator's name** in them: scrubbed on creator erasure; downloads named from ids and codes      |
| Editing notes (strategist)       | `editing_jobs.notes` (new, free text)                                                | editor and agency                                                   | free text by the agency; never in audit, mail, bell or log                                                                |
| Questions thread                 | `editing_job_messages.body` (new, free text)                                         | editor and agency                                                   | same                                                                                                                      |
| Review comments                  | `editing_comments.body` (new, free text)                                             | editor and agency (PL-8: the client)                                | same                                                                                                                      |
| Drawings                         | `editing_comments.drawing` (new, shapes and positions)                               | same                                                                | shapes only, no picture                                                                                                   |
| Change note on a decision        | `editing_ad_decisions.note` (new)                                                    | editor and agency                                                   | same                                                                                                                      |
| Kit file names                   | `brand_editing_kit_files.original_filename` (new)                                    | editor and agency                                                   | agency's own files                                                                                                        |
| Reported length and size         | `editing_ad_versions.reported_*` (new)                                               | editor and agency                                                   | not personal                                                                                                              |
| Audit rows                       | `audit_logs` (existing)                                                              | admin                                                               | ids and codes only                                                                                                        |
