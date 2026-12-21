# One build from Pedram's staging walk (20 and 21 December 2026): plan

**Status: PLAN, APPROVED 2026-12-21** by the reviewer, relayed by Pedram, with the rulings below. Written 2026-12-21 by the implementing agent (Claude Code) on branch `pl`. Where a ruling differs from the text further down, the ruling wins.

## Rulings (2026-12-21, the reviewer, relayed by Pedram)

- **Q1.** B1 is the script-to-concept link, which is Part 2. Part 1 has 12 faults.
- **Q2.** As recommended: `WORKING-PROCESS.md` §4.1 stands, no full suite locally.
- **Q3.** Phone build 8 is prepared as a separate step after the staging deploy. **Nothing is uploaded to TestFlight without Pedram's word.** He walks the web version first.
- **Q4.** Empty. **Q5.** As recommended (shared player and portal now, a tech-debt row for the five other places).
- **Q6.** The first concept may be chosen in any status; changing it only in Draft.
- **Q7.** Deletion rule as proposed. **The title for the client: CHANGED.** The client sees "Concept: <title>" only when the client has a sent copy of that concept, and then that copy's title. With no copy, no concept line at all, never the agency's working title. When the agency sends a script whose concept the client was not sent, the send step warns ("The client has not seen this concept yet"); it does not block. Tests: with an unsent concept, the client's answer holds neither its title nor its id.
- **Q8.** Yes, the small table. **Q9.** As recommended. **Q10.** The "most of this month's budget" line stays. **Q11.** As recommended.
- **Q12.** As recommended. The kept clip goes in the erasure registry, and the report says how a kept clip is removed when the creator's account is erased meanwhile.
- **Q13.** As recommended. **Q14.** "Release all" with one confirm, no bell.
- **B8.** Fixing it where the entry is read is accepted. The Part 1 report lists every other reader of those rows (for example the availability filters in Discover) and says whether the one-hour overhang changes any answer there.
- **B5.** The test request and the security-rule event never put a signed address into a log, a notice or Sentry. A test proves it.
- **C4.** The button on the script says what it does, since it sends all of that creator's approved scripts: "Send brief to <name>".
- The six unread documents are read before Part 1. Part 1 starts only after CI run 50760916379 has ended green.

## 1. State of `pl`

- Last pushed commit: `e2a44d960c63c8fbeaaf1eb65b09236d5bf71e34`. After `git fetch`, `git rev-list --left-right --count origin/pl...HEAD` was `0 0`: no local unpushed commit. The working folder was clean before this document.
- CI on `e2a44d96`: run **50760916379**, started 2026-12-21 08:32 UTC. Read last at 08:47 UTC: **still running, nothing red**. Six of the ten jobs passed (Backend quick, Frontend, Portal, E2E admin, both walks); four were running (Backend on PostgreSQL, Backend hermetic and SQLite, E2E main, E2E portal). It is read again before part 1; if it is red, that is fixed first.
- **Later the same day:** run 50760916379 ended green, all ten jobs. Part 1 started after that. `pl` also held one local commit that is not of this build and not pushed: `d0b5e79f`, a note of the green run.
- Staging runs `d21b27a7` (web apps) with the API last reported at `f6bed6ca`. The three small fixes in `e2a44d96` need the API too (the board's card order is server code).
- The storage address change on staging is recorded in `docs/runbooks/deploy-log.md`, STAGING, as relayed by Pedram.

## 2. Where the brief and the code differ

These change what gets built, so they come first.

1. **B7: there are two picture viewers, not one.** The broken one is the shared client viewer (`packages/client-view/src/components/ImageViewer.vue`: portal, the agency's client preview, creator photo). `ConceptImageViewer.vue` in the agency app already limits the picture to the window.
2. **B4 is wider than USPs.** Personas and Matrix have no approval number either, and the approval is a decision on the section, which the step bar never receives.
3. **B11: the notice was never built.** It did not get lost.
4. **C3: Settings shows no AI figure today.** The ask box is the only place. "Keep it in Settings" means building it there.
5. **C9: the earlier clip is deleted, on purpose, the moment the re-filmed one is complete,** and the agency's note is wiped when the creator submits again. Showing both means keeping both: a storage and privacy decision (Q12).
6. **C1 and C14 need a new small table.** Nothing records whether a client person has read a reply.
7. **The creator's phone app carries its own copy of the pages.** Deploying the web apps does not change it. B10, C7 and "The idea" reach the phone only with a new phone build (Q3).
8. **"Run the full suite locally" is against `docs/WORKING-PROCESS.md` §4.1** (Q2).
9. **The list has 12 faults, B2 to B13; the brief says 13.** There is no B1 (Q1).

## 3. Part 1: faults

**PROD-DATA RISK: NONE.** No migration, no row rewritten by a deploy. Two things write differently from now on: the first save of "Dates for creators" no longer stores a past rule date (B3), and an acknowledgement makes one notification row (B11).

### B2. The creator's code beside "Persona"

- **Cause (confirmed):** `apps/main/src/modules/strategy/components/ScriptBrief.vue:152` reads `slotCode ?? persona.code`.
- **Change:** `persona.code`. The `slotCode` property goes from this component, its caller and its test.
- **Test:** `ScriptBrief.spec.ts`: with a slot code and a different persona code, the chip shows the persona's and not the slot's.

### B3. Past dates in "Dates for creators"

- **Cause:** the agency's date rule, not stored junk. `HandoffSettings::of()` (`apps/api/app/Modules/Strategy/Handoff/HandoffSettings.php:36`) fills an empty wave from go-live minus 18 days (film) and minus 16 (upload), and never compares with today. Go-live 1 January gives 14 and 16 December.
- **Also found:** `lockedRow()` (`:53`) stores those past dates on the first save, even when only the notes were changed, and on a send.
- **Change:** a rule date that has passed comes back empty, with a line: "Your usual dates have passed for this go-live. Choose new ones." Past rule dates are never stored. A past date that is already stored is shown and marked at once, not only on Save (`WaveHandoffPanel.vue:64`, using the check that `handoffLogic.ts:144` already has). The Send dialog gets the same treatment. No migration: the three columns already allow empty.
- **Tests:** API: today before, on and after the rule date; notes-only save stores no past date. Unit: the mark shows without touching a field. Browser: the panel at 1440 and 390.
- **Question:** Q4.

### B4. No tick on USPs, Personas and Messaging matrix

- **Cause (confirmed, wider):** `apps/api/app/Modules/Portal/Services/SharedWaveView.php:166` sends no approval for USPs, and `counts()` (`:561`) leaves it empty for Personas and Matrix. `packages/client-view/src/components/SectionStrip.vue:42` ticks only on a number.
- **Change:** the header answer gains one field per section, the client's current decision on that section (approved, changes requested, none), from the same source as the section page. An undone decision counts as none. The bar shows the tick and "Approved" for it; Home and the wave page share the component. The wave page re-reads the header after an answer.
- **Unchanged:** a section approval is only shown; it opens or locks nothing (PL-5.1 ruling 5). Home shows the first market only, as today.
- **Tests:** API per section: approved, undone, changes requested, other market, other brand. Unit for the bar. Browser: approve, tick; Undo, no tick; on Home and the wave page.

### B5. "This browser can't play this clip", and blocked uploads

- **Cause (confirmed):** `packages/client-view/src/player/ReviewPlayer.vue:321` sends every error to one text. The browser gives the same error code for "blocked" and "format not supported", so the code alone cannot tell them apart. Uploads: `apps/portal/src/questionnaire/upload.ts:127` and `:279` turn every network failure into "Check your connection".
- **Change, player:** the format text only when the clip did load and has no picture, or when a small test request for the same address succeeds. Everything else says "The clip could not be loaded. Try again. If it keeps happening, tell your agency." The browser's own "blocked by a security rule" event is caught as well.
- **Change, uploads:** the same event tells a blocked upload apart: "The file could not be sent to our storage. This is not your connection. Tell your agency." The connection text stays for a real network failure.
- **Change, deploy check:** a read-only command, `portal:check-storage-origin`. It works out the storage origin the API signs for, reads the live portal's headers, and compares it with the three rules (send, pictures, video). It prints origins and OK or NOT OK, never a signed address. It is added to the staging deploy list.
- **Tests:** unit for each failure kind; browser with a real blocking header; the command in both address styles, matching and not, and with a header missing.
- **Limit:** if the test request itself fails, the cause stays unknown, and the text is the "could not be loaded" one.
- **Question:** Q5.

### B6. Unreadable Send in the reply box

- **Cause (confirmed):** the buttons (`QuestionThread.vue:156`, `CommentThread.vue:160` and `:306`) take their colour from variables that exist only inside the client pages. On `apps/main/src/modules/brands/pages/BrandQuestionnairePage.vue:327` they do not exist, so the background is empty and the text dark.
- **Change:** the question thread carries the standard primary colours itself, light and dark.
- **Test:** browser: measured contrast of both Send buttons on the agency page, both themes; the portal's look unchanged.

### B7. Portrait pictures far too large

- **Cause (proven, 2026-12-21):** measured in headless Chromium with the real stylesheet and the viewer's markup; no server, no database. The picture's grid row grows with the picture (`packages/client-view/src/styles.css:980`), so "fill the height" means its natural height.

  | Window     | Picture     | Drawn       | Room       |
  | ---------- | ----------- | ----------- | ---------- |
  | 1440 × 900 | 1080 × 1920 | 1392 × 2475 | 1392 × 780 |
  | 1440 × 900 | 800 × 4000  | 1392 × 6960 | 1392 × 780 |
  | 1440 × 900 | 1920 × 1080 | 1392 × 783  | 1392 × 780 |
  | 390 × 844  | 800 × 4000  | 366 × 1830  | one screen |

  The scrollbar on screen belongs to the page behind, so it moves nothing in the viewer.

- **Change:** the row gets a fixed height, the picture is held inside it, and the page behind stops scrolling while the viewer is open. On a phone with the comments panel, the picture stays whole on top and only the comments scroll.
- **Tests:** browser: portrait, landscape and very tall at 390 and 1440, with and without the comments panel, in both viewers: the picture's box lies inside the window. This is the first real check of the agency viewer; if it fails there, it is fixed too.

### B8. Calendar blocked one day too long

- **Cause (confirmed):** `CampaignWorkEntry.php:31` and `:43` store the end of the upload-by day in UTC, which is 00:59 the next day in Madrid.
- **Change:** the stored rows stay. When a campaign-work entry is read (creator's calendar, agency's calendar), the server answers with the plain first and last day and with start and end placed in the creator's own zone. This covers new entries, moved ends and every existing row, with no data rewrite.
- **Bonus:** the phone app on creators' phones today reads the same answer, so it is right without a new build. **Not proven** until seen on a phone.
- **Tests:** Madrid, London, a zone west of UTC, no zone stored; summer and winter; a moved end; a row in the old form. A creator's own holiday entry is unchanged.

### B9. "Send to client" enabled too early

- **What pressing it does today:** it opens the dialog. With no fully approved job, nothing can be ticked and the dialog's Send is off; the server refuses too. **Nothing wrong can be sent.** The banner speaks of all ads of the wave, the button of one fully approved job, so both can be right at once.
- **Cause:** `SendToClientDialog.vue:135` is off only when every approved job is already with the client.
- **Change:** off unless at least one fully approved job is free, with the reason beside it: "No script has all its ads approved yet." or today's "already with the client" line.
- **Tests:** unit for none approved, one free, all held, staff; browser on the "2 of 3" case.

### B10. The creator's footage page does not refresh

- **Cause:** `CreatorBriefPage.vue` and `useCreatorFootage.ts` load once and after the creator's own actions. The app already announces "back in the foreground" and "a notice arrived"; this page does not listen.
- **Change:** listen to both, and add pull to refresh on this page (it exists nowhere in the app today).
- **Risk to hold:** today's load blanks the page, which would stop a running upload and lose typed text. The refresh is silent: it swaps data in place, never touches a running upload or an unsaved "what was said" text, and pull to refresh is off while a file is uploading.
- **Tests:** unit for each trigger; an upload in progress and a typed text survive; browser: the agency approves, the open page changes.
- **Reaches the phone only with a new build** (Q3).

### B11. No bell when the creator acknowledged

- **Answer:** that notice does not exist. `HandoffCreatorService::acknowledge()` (`:115`) writes an audit row only; `HandoffNotifier::agencyAlert()` (`:74`) knows overdue, declined, footage submitted, footage sent again and upload-by passed.
- **Change:** a sixth kind, bell only, no mail, once per brief: to the person who sent the brief, or the agency's admins if that person has left. Text: "<Name> has read the brief", opening the creator's card. Today all five kinds share "A brief needs your attention"; the new one gets its own words because nothing is needed.
- **Tests:** one bell on the first acknowledge, none on a second; no mail; nobody at another agency.

### B12. List items cut long text

- **Cause (confirmed):** `ListField.vue:52` is a one-line field.
- **Change:** a field that grows with its text. Enter does not break the line and pasted line breaks become spaces, so an item stays one item. Every list that uses this field gains it.
- **Tests:** unit; browser: a 200-character item is fully visible at 390 and 1440.

### B13. Doubled quote marks

- **Cause (confirmed):** the marks are typed into the pages, whatever the text holds.
- **Change:** one shared helper adds marks only when the text has none at its ends (straight, curly, low and angle marks). Used for hooks and lines in `AdCard.vue:270`, `EditorJobPage.vue:629`, `:667`, `ReviewDetailsTab.vue:127`, `ScriptHookCard.vue:297`, `ScriptLineCard.vue:336`, `MatrixCell.vue:66`, portal `AdItemPage.vue:398` and client-view `ConceptCard.vue:113`; and for notes, which have the same fault, in `EditorJobPage.vue:715`, `ReviewDetailsTab.vue:171`, `DecisionPanel.vue:153`, `DraftBy.vue:26`.
- **Tests:** unit per kind of mark, marks on one side only, marks inside the text, empty text; one per page.

## 4. Part 2: a script names one concept

**⚠️ PROD-DATA RISK: one new empty column on `wave_scripts`.** No row is changed and nothing is backfilled: existing scripts keep "no concept". Production has none of these tables. Staging has live scripts, all of which will ask for a concept before their next send.

**Migration** `2026_12_21_101100_add_concept_to_wave_scripts_table`: `concept_id`, may be empty, with an index and a foreign key over wave, market and concept together (the unique key it needs exists), so the database itself refuses a concept of another market or wave. Schema only, with a lock timeout. Rehearsed up, down, up on PostgreSQL 16 and 17 and run on SQLite; registered in the migration list and the erasure registry.

**Server**

- Adding a script needs a concept of the same market (`ScriptService::create`, `:28`), else "Choose a concept first." The AI draft's accept uses the same door and passes the concept it was drafted from.
- The concept is changed like the rest of the Brief (`updateBrief`, `:80`), with the same protection against two people saving at once.
- Sending to the client without a concept is refused (`ScriptVersionService::send`, `:27`), and the button says why.
- A sent version stores its own copy of the concept.
- A new translation or gap draft uses the script's concept and no longer asks for one.

**A leak the obvious way would cause.** The creator is sent the whole stored "brief" of a script (`HandoffCreatorService.php:323`). A concept placed there would reach the creator with everything in it. So the copy is stored beside the brief, holds only the concept's id, title, angle and format/visual, and each reader picks its fields by name: the client the title (and a link), the creator title, angle and format/visual. A test asserts the exact fields, and one test per forbidden item (hypothesis, funnel stage, comments, reference pictures) plants a value and looks for it in the creator's answer.

**Which title the client sees.** The client reads the last concept copy that was sent, never the agency's working text. A script sent after an unsent title change would show a title the client has never seen. Proposed: use the title of the copy the client has, else the working title.

**Screens**

- Rail (`ScriptsRail.vue`) and AI draft: "Add script" opens a picker with the market's concepts, the creator's persona first, each with its status. One concept: still shown, one click.
- No concept in the market: "Add a concept first", with a link to step 4. The step opens, **no step is locked, no gate** (rulings of 2026-11-21, `production-line-sprints.md`, "PL-2.3 rulings", stand).
- Brief: title, status, angle, hook and primary message, with the link; for an old script an open "Choose a concept".
- Client: "Concept: <title>", a link when that concept is shared. Creator: "The idea", under the brief's flag. A version from before has no concept and shows neither.

**Deleting a concept: my proposal.** As with personas: a concept used by a script cannot be deleted, by anyone, with the number of scripts in the message. Archived scripts count, because they can come back. The check runs before the pictures are removed (today they go first, `ConceptService::delete`, `:249`). Concepts have no archive in this product, so there is no archived case. An older sent version does not hold a concept back: it has its copy and only loses its link.

**Tests:** create, change, send with and without a concept; another market's, wave's and agency's concept refused; two people saving at once; delete refused; the copy survives a later change; AI accept; the exact fields per reader; browser: the whole path at 1440 and 390. About 73 API test and seeder files create scripts through shared helpers; the helpers and the walk seeders follow. The guide's seeder is code that CI runs, so it follows too; nothing under `docs/user-guide` is touched.

**Deploy order:** API and web in one deploy. Between the two, "Add script" on the old page is refused with a message.

**Questions:** Q6, Q7.

## 5. Part 3: clearer screens

**⚠️ PROD-DATA RISK: one new table and two new empty columns; no existing row changed by the deploy.** From then on, a clip replaced after a re-film request is kept for a while instead of deleted at once (Q12).

Migrations: `2026_12_21_101200_create_client_reply_reads_table` (person, what was read, when; deleted with the person) and `2026_12_21_101300_add_refilm_note_to_footage_clips_table` (note and time).

| Item                                       | Today, as read                                                                                                        | Change                                                                                                                                                                                                                                           |
| ------------------------------------------ | --------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **C1** Home card for a questionnaire reply | Home gets four numbers of the questionnaire, nothing on replies.                                                      | Home answers which questions have an agency reply this person has not opened. One card, "<Agency> replied to your comment", opening that question; a mark on the questionnaire card. Opening it clears it for that person only.                  |
| **C2** Concept sent again                  | The client reads the newest sent copy; earlier copies are kept. Nothing says it changed.                              | "Updated by <agency> on <date>" and a mark on each changed field, comparing with the copy before (Q9). The agency's name, never a person's. Stays until the client answers. No new data.                                                         |
| **C3** AI ask box                          | `AiAskDialog.vue:189` shows the figure to admins **and managers**.                                                    | Line removed. The figure moves to Settings, admins only; the server stops sending it with the ask box (Q10).                                                                                                                                     |
| **C4** Scripts step                        | The Scripts page does not know the brief's state.                                                                     | It receives the same state as the creator card. "Ready to send to the creator" with **Send brief** (same dialog), then the brief's state. The brief is per creator, so it sends **all** their approved scripts; the dialog lists them, as today. |
| **C5** Untold applicant                    | Two sentences in `HandoffSendDialog.vue:246` repeat each other.                                                       | Your one sentence, 24 languages, the name once per text (it broke CI before).                                                                                                                                                                    |
| **C6** Board card, brief                   | The card gets only "brief sent" (`BoardCardResource.php`).                                                            | One more field and a chip: "Brief sent" or "Brief acknowledged".                                                                                                                                                                                 |
| **C7** Submit footage                      | **Submits at once.** A confirm box appears only when B-roll is missing. Afterwards a small notice; no success screen. | Confirm first with the count; missing B-roll goes in the same box, not a second one. Then a success screen with what happens next. After a re-film round the words say "send again".                                                             |
| **C8** Script page                         | No way to the footage from there.                                                                                     | "Review footage" once submitted, opening the existing review (state from C4).                                                                                                                                                                    |
| **C9** Re-filmed clip                      | Earlier file deleted at once (`FootageCompleter.php:243`), note wiped on submit (`FootageSubmitService.php:85`).      | "Re-filmed", the agency's note, and the earlier clip under it (Q12). Clips re-filmed before this deploy cannot show theirs: the files are gone.                                                                                                  |
| **C10** After approval                     | Card and script stop at "Footage approved".                                                                           | "Waiting for release", "In the open pool", "With <editor>", linked to Editing. The first word is finished with part 4.                                                                                                                           |
| **C11** One word for claiming              | Four: "Claim", "Claim a job to start editing it", "Start editing", "Claimed from the pool".                           | "Claim job" on the list, the job page and the preview line. Hidden tiles say "Claim the job to see the clips".                                                                                                                                   |
| **C12** Board detail                       | One list of lines.                                                                                                    | Four labelled groups: Brief (three dates), Footage, Ads from the editor, Ads with the client. On the card: "Creator: approved by client" and "Ads: approved by agency".                                                                          |
| **C13** Deliverables                       | One page with a side column "client".                                                                                 | "1. From the editor", "2. To the client", two colours of the existing palette plus the titles, never colour alone. Pages titled "Editor review" and "Client review". The editor's own read-only page gets **no** part 2.                         |
| **C14** Portal ad card                     | A comment count only, for the client's own comments.                                                                  | "1 comment · <agency> replied" in colour, a dot while unread, a Home card for new replies (table from C1).                                                                                                                                       |
| **C15** Final approval                     | Each batch knows it is approved; the wave does not.                                                                   | A green line on Deliverables and the wave page, and on Home with the existing download button (Q11). With downloads off for a batch, the line without the button.                                                                                |
| Cut-off label                              | "Edits due (days before go-live)" is cut in a narrow field (`WaveEditingSpecCard.vue:163`).                           | The label moves above the field and wraps.                                                                                                                                                                                                       |

**Tests:** unit and API for each; browser for each at 1440 and 390, creator screens at phone size. Every item sits behind its part's flag; with it off, no new node and no new request (the two walk baselines prove it). For new fields, one exact-fields test per answer, and a test that the client never receives a staff member's name through C1, C2 or C14.

**Questions:** Q8 to Q12.

## 6. Part 4: editing jobs wait for the agency

**⚠️ PROD-DATA RISK: three new empty columns on `editing_jobs`; no row changed.** Existing jobs keep an empty mark, which means "not held": they stay in the pool or with their editor.

- **Today:** `EditingJobs::follow()` makes the job "ready", which **is** being in the pool, and tells the editors (`:161`).
- **Migration** `2026_12_21_101400_add_hold_to_editing_jobs_table`: held since, released at, released by. The existing "on hold" state is not reused: it means "waiting for footage" and has other rules.
- **Rule in one place:** the pool rule (`EditingJobs.php:210` and `:216`) gains "and not held". The editors' list, counts, job page, claim and file links follow from it.
- **A second leak closed:** an editor's Deliverables page counts **all** jobs of the wave (`EditingAdReader.php:230`). Held jobs are left out for an editor.
- **Release to the pool:** admin and manager; staff see it disabled, like Send to client. The editors' notice goes out then, not when the job is made. Assigning an editor also ends the hold. Both are audited.
- **Editing page:** held jobs first, with Release and Assign. With empty editing settings, a warning before release that can be passed. "Empty" means nothing filled in for the wave; a due-days number alone counts as empty.
- **Progress list:** its "assign an editor" step becomes "release or assign".
- **Tests:** a new job is invisible to an editor on every route, one test per route, each with an agency positive control; release, assign, release twice, release against assign at once (two connections on PostgreSQL); staff, creator, client and another agency refused; old jobs untouched by the migration; browser: the whole path with two people.

**Questions:** Q13, Q14.

## 7. Questions

Each has my recommendation. "As recommended" for all is a complete answer.

| #       | Question                                                                                                                                                       | Recommendation                                                                                                                                     |
| ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Q1**  | The brief says 13 faults and lists 12. Is there a B1?                                                                                                          | If it was lost, send it; else 12.                                                                                                                  |
| **Q2**  | "Run the full suite locally" is against `WORKING-PROCESS.md` §4.1: never locally, CI is the full run.                                                          | Keep the rule: targeted files, the pre-push folders, every browser spec of this build one by one; CI's ten jobs after the push.                    |
| **Q3**  | B10, C7 and "The idea" reach creators' phones only with a new phone build. In this build?                                                                      | Yes, as phone build 8, a separate step after the staging deploy. Until then creators see them in the browser.                                      |
| **Q4**  | B3: open empty, or worked out from today?                                                                                                                      | Empty. Invented dates look like the agency's choice.                                                                                               |
| **Q5**  | B5: the same "can't play" text is in five agency and editor places too. Fix them now?                                                                          | Fix the shared player and the portal now; a tech-debt row for the five.                                                                            |
| **Q6**  | "Changed while the script is Draft" would lock out old scripts that are already in review or approved.                                                         | Choosing the **first** concept is allowed in any status; **changing** it only in Draft.                                                            |
| **Q7**  | Part 2: the deletion rule, and the title the client sees (§4).                                                                                                 | As proposed in §4.                                                                                                                                 |
| **Q8**  | C1 and C14 need a small table of what each client person has read.                                                                                             | Yes. Without it the mark cannot go away by reading.                                                                                                |
| **Q9**  | C2 "since the copy they last saw": the system knows the last visit per section, not per concept, and a mark tied to the visit would vanish on the next reload. | Compare with the copy before the current one, and show it until the client answers.                                                                |
| **Q10** | C3: does "Most of this month's AI budget is used" stay in the ask box?                                                                                         | Yes: it carries no amount and explains a coming refusal.                                                                                           |
| **Q11** | C15: what is "all N ads", and which date?                                                                                                                      | Every ad of the wave is made and approved by the client; the date is the last approval sent. A job still open or held: no line.                    |
| **Q12** | C9: keep the earlier clip, and how long?                                                                                                                       | Keep it until the new clip is approved, then delete it. Only clips the agency asked to re-film; one the creator replaced is still deleted at once. |
| **Q13** | A released job that is given back, unassigned, or re-filmed: held again?                                                                                       | No. Once released it stays released. A job that was assigned directly and is given back goes to the pool, as today.                                |
| **Q14** | A "Release all" for a wave, and a bell for held jobs?                                                                                                          | "Release all" yes, one confirm. No bell: the person who approves the footage is the agency; the Editing page and the progress list show it.        |

## 8. Order, checks and records

1. Read CI on `e2a44d96` to its end; red is fixed first.
2. Parts 1, 2, 3, 4 in that order, each ending with a stop, a report and Pedram's "continue". C10's first word needs part 4 and is finished there.
3. Each part: tests by file, one run at a time, on a throwaway database created for it; a break-revert for each fix with a test, in `staging-walk-break-reverts.md`; screens checked in a real browser at 1440 and 390.
4. New texts in 24 languages, 23 machine-written and not read by a native speaker; the whole i18n folder of each app touched.
5. Records: rulings dated 2026-12-21 in `production-line-sprints.md` (no concept gate; concept required per script; editing jobs held until released; user guide paused); tech-debt rows from 230; one line per changed screen in `staging-walk-guide-changes.md`. No guide file, picture or script is touched.
6. No design frames were named for these items. Where a changed screen has a frame, it is read and the review carries the difference table; the rest follows existing components.
7. Before the push: Audit, Erasure and Tenancy on SQLite and PostgreSQL by file; the Waves folder (route count); every browser spec of the build, each alone. No new feature flag is planned.
8. End: the message for Mohammad (API and all web apps, four migrations, the storage check command, no new setting expected), the walk list for Pedram, and the question whether to push.

## 9. What was read

- **In full:** `CLAUDE.md`, `docs/WORKING-PROCESS.md`, `docs/CURSOR-INSTRUCTIONS.md`, `docs/ACTIVE-PHASE.md`.
- **In part:** `docs/PROJECT-WORKFLOW.md`, `docs/runbooks/deploy-log.md` (top and STAGING), `docs/reviews/production-line-sprints.md` (PL-2.3 rulings, PL-6 to the three small fixes), `docs/tech-debt.md` (titles from row 100; rows 122 and 223 to 229 in part). The code named above: the passages named, not every file in full.
- **Read before Part 1 (2026-12-21):** `docs/02-CONVENTIONS.md`, `docs/07-TESTING.md` and `docs/08-DATABASE-EVOLUTION.md` in full; `RESUMPTION-TEMPLATE.md`, `docs/security/tenancy.md` and `docs/feature-flags.md` in part (not read: the history in the first, the route table in the second, the flags outside the Production Line in the third). None of them changes the plan.
- **Not read:** the full text of the tech-debt rows, `docs/user-guide`.
- **Not run:** any test, build, server or database. The only thing run was the measurement in B7.
- **Not proven:** every cause above is read in the code, except B7, which is measured. What Pedram saw on staging was not reproduced here.
