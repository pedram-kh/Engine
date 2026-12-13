# PL-8X inventory: the wave Progress view

**Date:** 2026-12-13. **Branch:** `pl`, tip `b6a936ec`, equal to `origin/pl`, clean folder at the start.
**Kind:** read only. No code, no test and no migration was written; no test was run; no application and no browser was opened; Figma was not opened.
**Design:** "sketch E", agreed by Pedram on 2026-12-12, saved as `docs/design/wave-progress-sketch.html`. The attached file was named `wave-progress-view-sketch.html`, not `wave-progress-sketch-curves.html`; its content matches the description (its own subtitle says "sketch E, vertical with growing curves"), so it is taken as the reference. **No design frame covers this screen**, so there is no difference table to make; the wave page itself has no frame either (`WaveDetailPage.vue:6`).

Paths below are short: `Strategy/…`, `Waves/…`, `Editing/…` mean `apps/api/app/Modules/…`; `web:` means `apps/main/src/modules/`.

---

## 1. The five findings that shape the plan

1. **Rounds are stored per creator's job, not per wave.** The sketch draws "Agency round 2" of the wave. With several creators each job has its own round 1, 2, 3, and the client's rounds belong to a batch. A wave round has to be put together from them (§5).
2. **"The amber step is the earliest step that still has work" does not fit the sketch.** In the sketch one ad is back in Editing, yet Editing is green and Client review is amber. The two fit only if work sent back by a review belongs to the review that sent it back (§5.3).
3. **The existing "Scripts" state never becomes done when a creator dropped out.** `WaveScriptStepState` counts every creator slot, and a creator who is "not selected" keeps the slot while the scripts are archived (`Strategy/Services/WaveScriptStepState.php:78,111-112`; `NotSelectedService.php`, the archive step). The Progress view cannot reuse that state as it is, or such a wave would stay amber at Scripts for good.
4. **The wave page has no Deliverables button.** It has Strategy & Scripts, Editing and Edit (`web:waves/pages/WaveDetailPage.vue:130-160`). Deliverables is reached from the Editing page (`web:editing/pages/WaveEditingPage.vue:138-146`).
5. **Tech-debt 189 is wider than its row says.** Besides the thumbnails, four players on the same pages put the signed play link in the markup (§8).

---

## 2. The existing wave page

| Part                                           | What it shows today                                                                                                                                                                                                              | Who can change it                                                                                                                           | What it reads                                                                                                                          |
| ---------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `WaveDetailPage.vue`                           | Name, status pill, health pill (113-129), buttons (130-160), the fields card with the progress segments (207-210), then the tracker                                                                                              | Edit: admin and manager (54-56, 153)                                                                                                        | `GET …/waves/{wave}`; leaves for the brand with Waves off (88-93)                                                                      |
| `WaveProgressSegments.vue`                     | Six small bars and a label. They are the six **strategy** steps only (USPs, personas, matrix, concepts, creators, scripts), not the whole wave. The other 18 steps never count (`Waves/Steps/WaveTrackerCalculator.php:146-152`) | Nobody directly                                                                                                                             | `progress` of the wave or of the tracker. **Also drawn on the Brand page's waves table** (`web:brands/components/BrandWavesPanel.vue`) |
| The health pill ("On track" / "At risk · N")   | "At risk" when a stream has an open step whose **due date** passed (`WaveTrackerCalculator.php:103-107, 139-144`). It knows nothing about rounds, footage or the client                                                          | Through the due dates                                                                                                                       | `wave_steps`                                                                                                                           |
| `WaveTrackerSection.vue`, `WaveStepsPanel.vue` | Stream cards and the "Deliverable steps" table: 24 default steps in three streams (UGC 13, Statics 5, Stills 6; `Waves/Steps/WaveStepDefaults.php:51-75` on), each with an owner, dates and a status                             | Status, owner, dates: admin, manager and staff. Add, remove, rename, streams: admin and manager (`Waves/Policies/WaveStepPolicy.php:15-20`) | `GET …/tracker` (writes nothing); `POST …/tracker/sync` writes missing rows (`Waves/Http/Controllers/WaveTrackerController.php`)       |

**Not every step is ticked by hand.** With Strategy on, the six strategy rows are written by the system (`Strategy/Services/StrategyTrackerSync.php`, `Waves/Services/WaveStrategyRowService.php`; `status_source` says which). The other 18 are ticked by hand only: kick-off call, footage received, editing, internal review, 1st and 2nd editing feedback, client approval, and all Statics and Stills. Searched in `apps/api/app`: the keys `ugc.footage_received` to `ugc.client_approval` appear only where they are defined, so nothing built in PL-6 to PL-8 ticks them. On a wave whose ads the client has approved, "Client approval" can still read "to do".

**What lives only there:** owners, due dates, the two streams Statics and Stills, and steps the agency added itself. Nothing else in the product stores them.

---

## 3. The eight steps: where each one's truth is

**"Counting creators"** below means: the wave's creator slots, without those who dropped out. Out = the derived status is `declined` (`Strategy/Services/WaveCreatorStatus.php:34-60`: declined, rejected, cancelled, "not selected", or no source), or the brief has `declined_at`. A creator cannot decline after submitting footage (`Strategy/Handoff/HandoffCreatorService.php:175-180`), so a creator who is out never has editing jobs.

### 3.1 Strategy

- **Read:** `StrategyStepState::read()` (`Strategy/Services/StrategyStepState.php:113-189`) gives `not_started` / `in_progress` / `done` for USPs (per wave) and personas, matrix and concepts (per market). `WaveCreatorStepState` (`:30-50, 80-103`) does the same for the creators step: done when every creator who is still in is confirmed **and** approved by the client.
- **"Approved by the client" is not one fact.** USPs, personas and matrix are done when **the agency** marks them complete (`wave_strategy_completions`, `:119-123, 163-166`). Only concepts (`wave_concepts.status = approved`, `:160-162`) and creators carry a client approval. The sketch's words "approved by the client" would be untrue for three of the five parts.
- **The creators step has no place in the eight steps** of the sketch. It belongs here (plan Q3).
- **Count:** parts done of 5. **Cost:** cheap; 6 queries for the four parts, 5 for creators, the same for any number of creators.

### 3.2 Scripts

- **Read:** `wave_scripts.status` (`draft`, `internal_review`, `client_review`, `changes_requested`, `approved`; `Strategy/Enums/ScriptStatus.php`), live scripts only (`archived_at` null).
- **Done:** every live script of every counting creator is `approved`, and every counting creator has one. **In progress:** any live script. **Count:** approved of live, plus "N creators have no script yet".
- **Hard spot:** finding 3 of §1. The rule must leave dropped-out creators out.
- A script edited after its approval stays `approved`; the Scripts screen marks it "edited since" from a revision number (`WaveScriptStepState.php:80-105`). **Cost:** one query; two more for "edited since".

### 3.3 Filming

- **Read:** `handoff_briefs`: one row per slot (unique, `2026_12_03_100001…:35`). There is no status column; the state is worked out from dates (`sent_at`, `viewed_at`, `acknowledged_at`, `declined_at`; `Strategy/Handoff/HandoffPresenter.php:84-93`). "Uploaded" is the footage submission in `submitted`, `refilm_asked` or `approved` (`Strategy/Models/FootageSubmission.php:38-49`).
- **Not started:** no brief sent. **In progress:** a brief sent. **Done:** every counting creator has submitted. **Count:** creators uploaded of counting creators.
- "Ready for a brief" comes from `HandoffReadiness::forWave()` (`:61-78`). **Cost:** two queries.

### 3.4 Footage

- **Read:** `footage_submissions.state`; `approved` when every clip is (`Strategy/Footage/FootageSubmissions.php:145-165`). `refilm_asked` is a loop back to the **creator**, not to the editor; the sketch has no curve for it.
- **Not started:** nothing submitted. **Done:** every counting creator's submission is `approved`. **Count:** creators approved of counting creators. **Cost:** the same row as 3.3. Clip counts cost one more query (`FootagePresenter::summaries()`, `:131-150`).

### 3.5 Editing

- **Read:** `editing_jobs.state` (`ready`, `on_hold`, `editing`, `in_review`, `changes_requested`, `approved`; `Editing/Models/EditingJob.php:48-58`). One job per creator and script, made when the footage is approved. A job with `script_removed_at` is on hold for good and does not count (`Editing/Services/EditingJobs.php:90-92`).
- **Done the first time:** every counting creator has jobs and every job has been sent for review at least once (`EditingJobs::CUT_STATES`, `:54`). **Back here:** ads `changes_requested`, `uploaded` or `empty` in a job with an open round.
- **Count:** ads. **Hard spot:** the ad rows are made when the editor first opens the job, so before that the number of ads comes from the frozen script's hooks. `EditingAds::view()` does this without writing, but with **one query per job** (`Editing/Services/EditingAds.php:38-40, 216-219`). It needs one read of all the script versions at once.
- A creator whose footage is not approved has no job, so their number of ads is not known yet.

### 3.6 Agency review

- **Read:** `editing_ads.state = approved` for ads, `editing_jobs.state = approved` for jobs; `editing_ad_decisions` (append only) and `editing_rounds` for the story (§5). `retired` ads never count.
- **Count:** ads approved of ads. **Cost:** two queries for the rounds and the decisions, whatever their number.
- When the hook words of an approved ad change, the ad goes back to `in_review` with no round (ruling of 2026-12-09). It is agency work again, without a curve.

### 3.7 Client review

- **Read:** `client_ad_batches` (`sent` / `withdrawn`, `send_count`), `client_ad_batch_items` (the version sent, `send_number`, `superseded_at`), `client_ad_submissions` (`submitted_at`, counts, `forwarded_at`), client decisions in `editing_ad_decisions`.
- The state of one batch already exists in one word that names the next action: `ClientAdBatchProgress::forAgency()` (`Editing/Services/ClientAdBatchProgress.php:51-75`): `with_client`, `feedback`, `with_editor`, `new_version`, `send_again`, `approved`, `withdrawn`. Reusing it keeps this view and the batch page saying the same thing.
- **Small gap:** the date of a second sending is not stored on the batch (`sent_at` is the first; tech-debt 191). It can be read from the `created_at` of the items with that `send_number` (`ClientAdBatches.php:250-253`).
- **Cost:** four queries, plus the five of `forAgency()`, whatever the number of batches and rounds.

### 3.8 Approved

- **Read:** the ads the client approved in a batch that is out: `ClientAdApprovals::decisions()` (`:31-57`), the rule the ad library uses (`:93-112`). **Count:** ads approved by the client of all the wave's ads that count. **Cost:** nothing more than 3.7.
- It is the same fact as "Client review is done", so this step is grey or green, never amber.

---

## 4. The awkward waves: what each step should read

| Case                                       | What the rows say                                                                                                                                                                                       | What the view should do                                                                                                                       |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| Creators at different steps                | Each creator's brief, footage and jobs are separate rows                                                                                                                                                | Count per step; amber is the earliest unfinished one; later steps keep their own counts                                                       |
| Several batches at different points        | One live batch per job; each batch has its own sendings                                                                                                                                                 | Client review counts ads over all live batches; each pop-up has one line group per batch, with the batch's name                               |
| A withdrawn batch                          | Refused once the brand submitted (R.5.9), so it never holds a client round                                                                                                                              | It does not count; its ads are free to send again; no curve                                                                                   |
| A retired ad (its hook left the script)    | `editing_ads.state = retired`; `ClientAdWall::retiredAds()` (`:53`) leaves it out everywhere (R.5.14)                                                                                                   | Not counted in any step. An ad the client approved before it retired stays in the library, so the library can hold more than this view counts |
| A removed creator                          | Refused from Filming on (`WaveCreatorBoardRules.php:309-316`), and the database refuses while a brief exists (`restrictOnDelete`). Earlier, the slot row is deleted and the scripts archived or deleted | Nothing to read: the creator is gone from every count                                                                                         |
| A creator who declined or was not selected | The slot stays, with status `declined`                                                                                                                                                                  | Left out of every count (finding 3)                                                                                                           |
| A wave with no linked campaign             | It can have no creators (`creator_campaign_required`)                                                                                                                                                   | Filming onward read "not started"                                                                                                             |
| A new creator added late                   | New rows at the start of the loop                                                                                                                                                                       | Amber goes back to the earliest step. True, but it can surprise (plan Q2)                                                                     |

---

## 5. The rounds

### 5.1 What is stored

- `editing_rounds`: one row per job and number; `open` or `resubmitted`; a reason: `changes_requested` (the agency sent ads back), `script_changed` (a new hook needs an ad), `client_feedback` (the brand's changes, with `client_submission_id`); `opened_at`, `resubmitted_at` (`Editing/Models/EditingRound.php:42-51`, `Editing/Services/EditingRounds.php:47-69`).
- The **first** review has no round row. A round opens only when something is sent back.
- `editing_ad_decisions`: every decision of the agency and the brand, with the ad, the version and the round.

### 5.2 Can each line of a pop-up be read?

| Line in the sketch                          | Source                                                                                              | Sure?                                                                            |
| ------------------------------------------- | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| Agency sent back 4 ads                      | Agency decisions `changes_requested` with that `round_id`, counted by ad                            | Yes. **Not** for a `script_changed` round: no decision rows, so no number of ads |
| Editor uploaded new versions                | `editing_rounds.resubmitted_at`                                                                     | Yes                                                                              |
| Agency approved them                        | The next agency decision on each of those ads                                                       | Yes; it can also be "approved 3, sent 1 back again", which is the next round     |
| Sending 1 reviewed · 15 approved, 3 changes | `client_ad_submissions` (`send_number`, `approved_count`, `changes_count`)                          | Yes                                                                              |
| Sent to the editor · 3 ads · date           | `forwarded_at`, and the agency decisions written by `ClientAdFeedback::sendToEditor()` (`:182-230`) | Yes                                                                              |
| Agency approved the fixes                   | Agency approvals whose `round_id` is the `client_feedback` round                                    | Yes                                                                              |
| Sent again to the client · sending 2 · date | Items with `send_number` 2 and their `created_at`                                                   | Yes, worked out (§3.7)                                                           |

### 5.3 From jobs and batches to the rounds of a wave

There is no "round of a wave" in the database. The nth agency round of every job can be drawn as one curve, and the nth client round of every batch as another. A wave with six creators then has as many curves as its busiest creator, not six times as many. The price: a curve that was closed can open again when a second creator reaches their own first round. The other way, one curve per creator and round, fills the five places at once. Plan Q1.

When the agency corrects the fix of a client round, the database opens an agency round inside the client round (reason `changes_requested`, next number). Both are then open, and it is true that both are.

---

## 6. Flags

Each flag needs the one before it: `waves_enabled` → `strategy_enabled` → `creators_scripts_enabled` → `portal_enabled` → `handoff_enabled` → `editing_enabled` → `client_ad_review_enabled` (`docs/feature-flags.md:68-75`). The web reads them as `features.*` on `/me` (`Identity/Http/Resources/UserResource.php:92-111`).

| Last flag that is on       | Steps with data            |
| -------------------------- | -------------------------- |
| `waves_enabled`            | none                       |
| `strategy_enabled`         | Strategy, without creators |
| `creators_scripts_enabled` | Strategy, Scripts          |
| `handoff_enabled`          | and Filming, Footage       |
| `editing_enabled`          | and Editing, Agency review |
| `client_ad_review_enabled` | all eight                  |

A step whose flag is off has no data that means anything; a "not started" there would be a false statement.

---

## 7. Who may see it

- Admin, manager and staff may open the wave and read every fact above today (`WavePolicy` and `WaveStepPolicy::view`; `EditingAccess::assertTeam`, `:46`). Only admin and manager may press "Send to editor", "Send again", "Send to client" and "Send the brief"; all three roles review ads and footage.
- **The editor is behind the wall:** a route not named in `App\Core\Tenancy\EditorWall::ALLOWED` answers 404, and every route must stand in `tests/Feature/Tenancy/EditorWall/route-classes.php`. A new route here is `agency_editor_refused`.
- **Names on agency pages today:** creators, batch names, and the client person who submitted are shown on the batch page. The editor's name is on the Editing page but not on the board card (ruling 3 of 2026-12-08). An erased person reads as "former".

---

## 8. Tech-debt 189: signed links in the markup

- `web:editing/components/AdThumb.vue:33-42` draws `<img :src="url">` with the signed link. Used by `DeliverablesView`, `AdCard` (three places), `EditorUploadPage`, `EditorJobsPage` and `WaveEditingPage`.
- The portal's way: the picture is loaded off the page and drawn on a canvas (`drawSignedImage`), and a video's link is set by script and its attribute removed (`setMediaSrc`); both are exported from `packages/client-view/src/player/index.ts:16-17`.
- **Not in the row:** four players write the signed **play** link too, once opened: `DeliverablesView.vue:382`, `AdCard.vue:287`, `EditingClipTile.vue:54`, and `ReviewPlayer.vue:327` when `scriptedSrc` is not set.
- Three specs read the `<img>` address and will have to change: `WaveDeliverablesPage.spec.ts:59`, `EditorJobsPage.spec.ts:195`, `WaveEditingPage.spec.ts:124`.
- The browser check exists and can be widened: `noSignedLink()` in `apps/main/playwright/pl8/pl8-agency.spec.ts:47-49`.

---

## 9. Other facts the plan needs

- **The waves module does not import Strategy or Editing** (searched: no such `use` line); it asks through the contract `Waves/Contracts/WaveStrategyState.php`. Editing already reads Strategy. A reader that needs all three belongs in Editing.
- **The agency walk baseline (126 targets)** opens `/brands/:ulid` but no wave page (`apps/main/tools/walk/agency-routes.mjs`). A new page must be listed in `new-routes.mjs` with its flag-off proof, or `walk-new-routes.spec.ts` fails.
- **`ci.yml` runs no PL-8 browser spec** (searched for "pl8" in the file: none; PL-7.1 to 7.3 are there). A green CI says nothing about the PL-8 screens in a browser; those specs run only locally.
- **The agency shell keeps its side menu open at every width** (`AgencyLayout.vue:116`, `permanent`), so at 390 px about 110 px are left for any page (recorded in PL-8).
- **An existing info pop-up** (`web:waves/components/WaveMarketsInfo.vue`) opens on click and by keyboard, not on pointing. No pop-up in the main app opens on pointing.
- **The re-check in `~/pl8-walk/WALK.txt` has 17 lines** (F1 to F17), not 24. Three of them move the data on: F2 (batch b goes to the editor), F5 (batch d is sent again), F8 (Klara and Lars, if sent).
- **Every batch of the walk seed holds one creator.** The seeded waves cover the client loop from "sent" to "approved"; plan §9 lists what is missing.

---

## 10. What was read

- **In full:** `CLAUDE.md`, `docs/WORKING-PROCESS.md`, `pl-8-fixes-review.md`, `WALK.txt`, the sketch, and the code named above at the lines given.
- **In part:** `pl-8-plan.md` (§3.5, §R, §10, §11), `pl-7-plan.md` (§1, the role wall, §6), the sprint file's rows for PL-1, PL-6 and PL-8, `tech-debt.md` (titles of 160 to 192, row 189 in full), `feature-flags.md` (the Production Line rows, cut short).
- **Not read:** `pl-8-inventory.md`, the rest of `pl-8-plan.md`, `CURSOR-INSTRUCTIONS.md`, `PROJECT-WORKFLOW.md`, `deploy-log.md`, `RESUMPTION-TEMPLATE.md`, `ACTIVE-PHASE.md`, `tenancy.md`, any `.env` file, the walk folder's settings and password files.
- **Not proven:** every query number here is counted from the code, not measured.
