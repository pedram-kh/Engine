# PL-3.3 inventory: script review and approval, connecting up, copy from a previous wave

Status: **inventory only.** No code, no migration, no push. Branch `pl`, from tip `be4d61fe` (PL-3.2b closed; `main` is `09169b5a`). Read with `pl-3-3-plan.md` (the plan answers every "must be decided" below) and `production-line-sprints.md`.

**Date:** 2026-11-28. **Figma file** `lYy90qzKk029vjoVCPExs2`, page "STRATEGY & SCRIPT WRITING".

## 0. How this was read (so a reader can weigh each claim)

- **Frames:** read with `get_design_context` (Ruling 10), never from memory: `13:3108`, `13:1953`, `172:2`, `13:2`, `13:4000`, `13:4096`, `13:5062`.
  - `13:4000` (New wave), `13:2` (Brand page) and `13:4096` (client script review) came back with **style values** (colours, sizes, radii).
  - `13:3108` (script editor), `13:1953` (Creators step), `172:2` (tracker) and `13:5062` (client concepts) came back as **structure only** (positions, sizes, text; no colours, no fonts). **Colours and fonts of those four are "not read".** For `13:1953` the PL-3.1 inventory has them from an earlier read; they are not repeated here.
- **Code:** read in three parallel passes (stepper, tracker, Brand bar, board; decisions, notes, audit, erasure, policies, tenancy; wave-owned tables, storage, jobs). Every claim that carries weight for a plan item was **opened by me** (marked "opened") or comes from a pass with `path:line` (marked "pass"). Where a pass said "not read" it is repeated in section 9.
- **Part A (the three clean-up checks) is answered in section 10**, at the end, with the evidence.

---

## 1. The frames (B1)

### 1.1 `13:3108` "Script editor" (workflow bar and the blocks around it)

Structure only; sizes are from `get_design_context`, colours "not read".

| Element                    | Value                                                                                                                                                                                                                                                                                                      | In our build?                                                                                                                                                                      |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Header row                 | 686 wide. Left text "Last edited by Jess · 20 min ago · **v4**" (208 x 15). Right group (302 x 31): button "**Regenerate**" (118 x 28, spark icon) and a language switch "EN / SK / Side by side" (176 x 31, three segments 37 / 36 / 91 wide)                                                             | The language switch exists (PL-3.2b). **"Regenerate" is AI: out (PL-9).** **"v4" in the header text is the "each save is a version" idea: the ruling rejects it** (section 2).     |
| **Workflow bar** `13:3379` | 686 x 52 at y 59. Four pills in one group (418 x 25 at x 11): "Draft" (60 wide, check icon), chevron, "Internal review" (115, check icon), chevron, "Client review" (102, dot), chevron, "Approved" (81, dot). Pills before the current one carry a check, the rest a dot                                  | **New (PL-3.3).** No "Changes requested" pill; no version list.                                                                                                                    |
| Right of the bar           | text "Waiting on client" (94 x 15) and button "**Mark approved**" (120 x 30) in a 222 x 30 group at x 453                                                                                                                                                                                                  | **New.** In the frame one click marks it approved. Under the ruling the agency **records** the client's decision (with the client's name): the button opens a dialog, see plan C3. |
| Brief (auto-filled)        | 686 x 199 at y 127; "Brief — pulled from persona + messaging matrix"; link "Edit in step 3"                                                                                                                                                                                                                | Exists (`ScriptBriefReader`, PL-3.2a).                                                                                                                                             |
| Angle, Duration            | "Angle" text; "Duration" with "~20 seconds" and "Estimated from lines: ~19s"                                                                                                                                                                                                                               | Exist.                                                                                                                                                                             |
| Hooks A, B, C              | per hook: "Audio hook" EN and SK ("Auto-translated · review" = AI, out), "Visual hook" with a shot type chip ("Close-up", "Medium shot", "POV"), "Overlay (opt.)", "Reference" images (file names, "Add", "Upload reference image", "Drag & drop or browse · JPG, PNG, GIF up to 10MB · multiple allowed") | Exist (PL-3.2a/b). The frame says 10 MB per image; the build limit is its own (`StrategyLimits`, 300 MB per script): not a PL-3.3 matter.                                          |
| Script lines               | "Line 2", "Line 3", "Line 4 · 4 shots", "Line 5 · CTA"; per line: "Script" EN and SK, "B-roll" rows with codes (1_1, 1_2 ... 2_3), shot type chips, descriptions, "Add shot", "Reference" images                                                                                                           | Exist. B-roll codes are generated (`ScriptCodes`).                                                                                                                                 |
| Line 3 chip                | "**1 client comment**"                                                                                                                                                                                                                                                                                     | **PL-5** (client comments). Not built now.                                                                                                                                         |
| **Notes** `13:...`         | column with "Notes", pill "Internal", a note ("Lucia prefers filming Tue/Wed. Keep office scenes neutral...") **inside the script's page**                                                                                                                                                                 | Exists per market today; **per script is new** (C4).                                                                                                                               |
| **Comments (2)**           | "Anna K. · Bolt Food · 35m ago · Line 3" with the client's words, "Jess · Catalyst" reply, "Reply", "Resolve"                                                                                                                                                                                              | **PL-5.** Replies are deferred (ruling).                                                                                                                                           |

**No frame for:** the status bar at 390 px and below 1100 px (the frame is one width); "Changes requested" (a fifth status); "Send new version"; the version list; viewing a past version; comparing a version with the current script; the decision dialog (client name, note, comment); an "edited since v2 was approved" marker; any empty or error state of these.

### 1.2 `13:1953` "06 · Step 5 – Creators (per market)" (read for the stepper and the approval wording only)

| Element            | Value                                                                                                                                                                                                                                                                                        |
| ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Stepper, six steps | "1. USPs / Approved", "2. Personas / Approved", "3. Messaging matrix / Approved", "4. Concepts / Client approved", "**5. Creators / 4 confirmed**" (check icon), "**6. Scripts / Client review**" (numbered circle). The build shows "Creators: N" and "Scripts: N" (pass), not these words. |
| Creator cards      | 291 wide, 463 high, status pills, "Approve creator" and "Suggest another" (built in PL-3.1)                                                                                                                                                                                                  |

No frame shows the stepper with step 6 done, or with a count of scripts approved.

### 1.3 `172:2` "Tracker" (Strategy & Scripts section)

Rows named "UGC video" "9 of 13 steps", "Strategy & Scripts" ... "1 of 5 steps", "3 of 6 steps", "9 of 13 done", "5 of 12 videos reviewed". **The frame does not name `ugc.creators` or `ugc.scripts` rows**: the two rows come from the PL-1 default steps (`WaveStepDefaults`, pass: positions 60 and 70 in the UGC video stream). Colours "not read".

### 1.4 `13:2` Brand page (Waves table)

Full values read. Row "Wave 7 / Go-live Oct 3": markets chips "SK" "RO" (padding 8 x 3, radius 6, border #2e2e33); **progress** = six bars, each **17 x 6, radius 3, gap 4**, filled `#3ecf9e`, empty `#2e2e33`, then a 13 px `#a0a0a8` label ("Scripts" or "Complete"); status pill 130 wide column, "Client review" = fill `rgba(245,165,36,.15)`, text `#f5a524`, radius 999, padding 10 x 4. Footer text "Click a wave to open its Strategy & Scripts workspace" (12 px, `#6e6e76`).

Two things the frame shows that the build does not: the pill is a **status of the wave** ("Client review", "Draft", "Approved"), and the label is the **name of the step in progress**. The build draws the label from the first not-done strategy row (pass), which matches the label. The wave pill comes from `waves.status` (draft today, set only at create): **nothing moves a wave to "Client review"**; connecting that is not asked for in this chunk (open question 6, plan section 15).

Detail to note: in the frame Wave 8 shows **one** filled bar with the label "USPs", Wave 7 shows five filled and "Scripts". The frame is a mock; the build's rule (a bar is filled only when its row is `done`) stays.

### 1.5 `13:4000` "New wave" (full values)

- Modal 640 wide, fill `#151516`, border 1 `#2e2e33`, radius 14, shadow `0 24 64 rgba(0,0,0,.6)`, at x 480, y 90 on a 1600 x 1000 frame with a `rgba(0,0,0,.7)` scrim. Title "New wave" 20 / 600. Fields: "Wave name" (value "Wave 8"), "Go-live date" ("Nov 7, 2026"), "Markets" with chips "SK Slovakia", "RO Romania" and "Add market".
- "**Start from**": option card selected = fill `rgba(62,207,158,.05)`, border 1.5 `#3ecf9e`, radius 10, padding 16. Title "**Copy from a previous wave**" (14 / 600), subtitle "Bring across what still applies, then edit" (12 / 400 `#a0a0a8`), a picker button "Wave 7" (14 icon, 13 / 500, border `#2e2e33`, radius 8, padding 10 x 7).
- Check list (indent 30; checkbox 18 wide, radius 4, `#3ecf9e`): "**USPs** / 6 USPs", "**Personas** / SK: 2 · RO: 2", "**Messaging matrix** / Agent regenerates from copied USPs + personas" (**AI: out; the build copies the cells by hand rule**), "**Creators** / 5 SK · 4 RO — statuses reset to Shortlisted".
- Second option "**Start fresh**" / "Blank USPs and personas — e.g. new client brief". Footer: "Cancel" (border), "Create wave" (fill `#3ecf9e`, text `#0b0b0c`, radius 8, 16 x 10), footer fill `#1b1b1d`, top border.

**No frame for:** copying Concepts or Scripts (the list is USPs, Personas, Matrix, Creators); progress while a copy runs; a failed or half-finished copy; what happens when a market of the new wave is not in the source wave; the picker's list of waves; the dialog at 390 px.

### 1.6 `13:4096` client script review and `13:5062` client concepts (read only to see what a sent version must carry)

`13:4096` (full values). Client portal top bar (72 high), tabs Home, Strategy & scripts, Ads, Files, Team. Stepper reads "USPs / Approved by you ... Concepts / Approved by you", "5 Creators / **3 of 4 approved**", "6 Scripts / **3 of 5 to review**". Market tabs "SK Slovakia", "RO Romania"; line "**Showing English + Slovak**". Creator card: slot code "SK1", name, city, age, language, tags, "Matched persona SK1 The Office Lunch Organiser", example content, "**Awaiting your approval**", buttons "**Approve creator**" and "**Suggest another**", with the note "**Approving the creator and the script are separate — both are needed before filming.**" Script block: "Lucia Horváthová — Script 1", buttons "**Request changes**" and "**Approve script**", "Hook A" with "Audio hook" EN and SK, "Visual · Close-up" with its description, "Reference" with file names and "Click an image to view full size", "Line 3" with "Script" EN and SK and "B-roll", "Highlight any line to leave a comment", a Comments thread ("Open 1", "Resolved 4", "Replying on Line 3", "Send"), and "**Other scripts to review**" (Katarína Nagy — Script 1, Martin Kováč — Script 2).

`13:5062`: same top bar; stepper "4 Concepts / 1 of 3 approved", **"5 Creators / After concepts", "6 Scripts / After concepts"**; "Review concepts"; concept cards with "Approved by you · Sep 15" and "Undo". Colours "not read" on this frame.

**What a sent version must therefore contain** (so nothing built now blocks PL-5):

1. The script number and the creator (id; the name and slot code are read live), the **angle**, the **setting** (not shown in the frame, but a script field), the **duration**.
2. Every hook with its **position, shot type, visual description**, audio text and overlay text **in every language the market shows** (frame: English + Slovak) and its reference images (file name, the picture, a thumbnail).
3. Every line with **CTA flag, position, shot type, visual description**, text per language, **B-roll rows with their codes as sent** (`1_1` ... ), and line reference images.
4. The **languages shown** at the moment of sending (a later change of the market's languages must not change what the client was shown).
5. A **number** (v1, v2 ...), who sent it and when, so "Approve script" can attach to it and a later client comment can say "on v2".
6. Approval is **per script** and **separate from creator approval** (the frame says so in words).
7. Not part of a version: comments and notes (live, PL-5 and internal), the brief block (it is the agency's working view, not shown to the client), the tracker.

---

## 2. The developer brief against the rulings (B2)

Quotes relayed by Pedram's reviewer.

| Brief                                                                                                                                                                                                           | Pedram's ruling                                                                                                                                                                                                                                             | Where they differ and what is done                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| "each save creates a new version, and sending to Client review takes a snapshot (including references). The client always sees the snapshot they were sent. The approved snapshot is what goes to the creator." | "The script is always editable. Sending makes a numbered frozen copy (v1, v2 ...) including reference images. An approval or a change request attaches to a version. After changes the action is 'Send new version'. **Saving does NOT create a version.**" | **They differ on "each save creates a new version": the ruling wins.** Saving moves the script's `revision` (it already does, `ScriptGuard::touch`) and nothing else. Versions exist only when sent. The three other sentences of the brief agree with the ruling and are kept: the client sees the snapshot sent; the approved snapshot is what goes to the creator (PL-3.4 / PL-6 read it, plan C2). The frame's "v4" in "Last edited by Jess · 20 min ago · v4" is the same idea and is **not built**: the header shows who edited and when, and a version chip only for sent versions. |
| "the strategist can 'move items to Internal or Client review'."                                                                                                                                                 | Not ruled. Recording the client's decision is admin or manager only.                                                                                                                                                                                        | Agrees. The brief's "strategist" is read as **any agency role** (admin, manager, staff), the same as `manageScripts`. See open question 3.                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| "Copies are independent, so editing Wave 8 never changes Wave 7. Store createdFrom for reference."                                                                                                              | Copy from a previous wave is in scope; images copied as independent objects; versions, decisions, notes, completions never copied.                                                                                                                          | Agrees. `createdFrom` is stored (plan C7/C8). The brief does not say what is copied; the frame's list is USPs, Personas, Matrix, Creators.                                                                                                                                                                                                                                                                                                                                                                                                                                                 |

No other contradiction between the brief, the frames and the rulings needs a ruling. Items the frames show that the rulings put out: Regenerate, Auto-translated, "Agent regenerates" (PL-9), comments and replies (PL-5), client login (PL-5).

---

## 3. What exists (B3)

### 3.1 Scripts and their blocks (PL-3.2a, PL-3.2b)

Tables (details in section 5): `wave_scripts` (angle, setting, duration, number 1 to 3, `revision`, `brief_revision`, `archived_at`; **no status column, no approval**), `wave_script_hooks` (+ `_hook_texts`), `wave_script_lines` (+ `_line_texts`), `wave_script_broll`, `wave_script_images`, `wave_market_script_languages`.

- **Revision design (opened):** `ScriptGuard::touch` (`ScriptGuard.php:63`) does `$script->revision++` and records `updated_by_user_id`. It is called from 16 call sites (8 in `ScriptLineService`, 5 in `ScriptHookService`, 3 in `ScriptImageService`; counted by grep, each site not individually opened), so **`wave_scripts.revision` moves on every change of the script or of any block of it.** Each hook and line also has its own `revision` for per-block autosave. This is what lets PL-3.3 say "edited since v2" without a new counter (plan C1).
- **Locking (opened):** every script write runs `ScriptGuard::transaction`: the wave row first, then the script `FOR UPDATE`. A live script only (`lockedScript` is a 404 for an archived one).
- **Number (pass):** `ScriptArchive::numberFor`, lowest free 1 to 3 among the creator's live scripts in the wave (one cap of 3 per creator per wave, across markets).
- **ScriptArchive (pass, opened header):** `archive` sets `wave_creator_id = null`, `archived_at = now()`, `revision + 1`; children and images untouched. `restore` brings the creator's archived scripts back to the slot (number kept if free); `restoreOne` needs the creator to hold a slot in that market. **Carry-over is not in `ScriptArchive`**: it is `WaveCreatorService::replace` (slot's `creator_id` updated in place; the 4-column composite key moves the scripts; scripts are archived only when the strategist chose "archive"). **Permanent delete** (`deleteOne`): image objects first (`ScriptImages::purgeScript`, a failure throws before any row is touched), then rows children first, then an audit row with counts. Tech-debt row 60 describes the order.

### 3.2 ConceptDecisionService (the pattern to follow; pass, spot-checked)

- Table `wave_concept_decisions`: `status` (`approved` / `changes_requested`), `client_name` (80), `note` (500), `comment` (1000), `source` (default `agency`), `recorded_by_user_id`, `recorded_at`; composite FK `(wave_id, market_id, concept_id)`; Postgres CHECKs: status in the two values; a comment is required with changes requested and absent with an approval.
- Rules (`ConceptDecisionService.php:30-52`): a name is required; an approval carries a **note**, changes requested carries a **comment** (and the note is forced null).
- Who: `recordDecision` = `CurrentAgencyRole::canManage` (admin, manager). Staff, creators, platform admin refused.
- Append-only: a new decision is a new row and replaces the status; every decision is kept; no undo. An edit of what the client saw sends an APPROVED concept back to Awaiting (`ConceptService.php:243-251`).
- Runs inside `StrategyTrackerSync::transaction` (wave lock first, then the concept lock).
- Audit `wave_concept.decided`, literal keys `wave, concept, market, status, has_note, has_comment`; the code comment: "Never the client's name, note or comment".
- Erasure: **not scrubbed** (`wave_concept_decisions` is NotApplicable; tech-debt 48).

### 3.3 The wave-creator decision (PL-3.1; pass)

`wave_creator_decisions`: same shape (`approved` / `suggest_another`), no `source`, no `market_id`. Policy `decideCreators` = `canManage`. Audit `wave_creator.decided` with keys `wave, market, slot, creator_id, status, has_note, has_comment`. **Erasure scrubs it**: `ErasureRegistry.php:389` `anon('note,comment', AnonValue::Null)`, selection `wave_creator_decisions.free_text` (`Selections.php:159-164`, step `Steps.php:65`), found by the slot's `creator_id`. After the insert, `WaveCreatorBoardRules::reconcile` may move the board card. The creator's "approved" flag is the latest decision. `WaveCreatorGuard::transaction` takes only the wave lock: its docblock says PL-3.3 changes its body to `StrategyTrackerSync::transaction`.

### 3.4 Notes (pass)

- Model `WaveStrategyNote`, table `wave_strategy_notes`: `step` string(16), `market_id` nullable, `author_user_id`, `body` text, `edited_at`. **One thread per step per market (USPs: one per wave).** CHECK on `step` now `IN ('usps','personas','matrix','concepts','creators','scripts')` (re-created by `2026_11_23_100002` and `2026_11_24_100001`); CHECK `(step = 'usps') = (market_id IS NULL)`. Thread index `(wave_id, step, market_id, created_at, id)`. No unique key. Composite FK `(wave_id, market_id)`.
- Limits: `BODY_MAX` 2000, `THREAD_MAX` 100. Policy: any agency role may view and create; **edit is author only; delete is the author or admin/manager** (enforced in `NoteService`). `scripts` and `creators` steps are valid only while `CreatorsScriptsEnabled::active()` (`NoteService.php:248-267`).
- Audit `wave_strategy_note.created / .updated / .deleted` with `wave, step, market, length` (length, never text).
- Erasure: `NotApplicable` (not scanned).
- Counts: `NoteService::counts`, `creatorCounts`, `countForMarketStep` (the scripts rail). Web label "Notes ({count})".
- Web: `NotesPanel.vue` (amber sticky 300 px column, "Internal" pill; under 1100 px static with a capped height), `NotesSheet.vue` (right drawer 360, 720 wide), `NotesThread.vue`. `ScriptsStep.vue` shows the Notes button and sheet below 1100 px and the panel above.
- **"Per script" needs** (the build has market-level notes on the scripts step only): a nullable `script_id` on `wave_strategy_notes` with a composite FK `(wave_id, market_id, script_id)` to `wave_scripts` (its unique `(wave_id, market_id, id)` exists); a CHECK `script_id IS NULL OR step = 'scripts'`; the thread index gaining `script_id`; `NoteService` `scope / query / thread / create / countForMarketStep` taking a script; controller validation; `NotePresenter`; the web type, API call and `NotesThread` props. A permanently deleted script would leave notes behind unless the FK cascades.

### 3.5 StrategyTrackerSync and rule F1 (opened)

- `StrategyTrackerSync::transaction` (opened, lines 45-67): wave row lock first; with strategy OFF it only runs the write; otherwise reads the real state of the steps passed, runs the write, drops an emptied completion mark (rule E), reads again and calls `WaveStrategyRowService::apply`.
- `WaveStrategyRowRules::decide` (opened, a pure function): a **system row** follows the real state; a **hand-set row** is left alone unless the real state has reached or passed the hand-set status, when it is **taken back** (`system_took_back`); on an event with no change in the real state a hand-set row is left alone. `beyond()` is the "hand set beyond the real state" warning.
- `WaveStrategyRowService::apply` (opened): provisions default rows if missing, locks the matching rows, applies `decide`, sets `completed_on` on becoming done, audits `wave_step.updated` with `reason` `system` or `system_took_back`.
- **Only four rows are F1 rows today**: `StrategyStepState::STEPS` = `usps, personas, matrix, concepts` (pass); `stepOfRow` returns null for creators and scripts. `WaveStepKey::STRATEGY` has six keys (the six Brand-page segments) so `ugc.creators` and `ugc.scripts` are strategy rows but **hand-set only**. `WaveCreatorStepState` says: "the tracker row `ugc.creators` stays hand-set in PL-3.1 (PL-3.3 connects it)."
- `StrategyTrackerSync::catchUp` and **its callers** are a write on a read: see section 10 (A1).

### 3.6 WaveScriptStepState and the stepper counts (pass)

- `WaveScriptStepState`: market = in progress if any live script, else not started; wave = in progress if any market started; **`done` is never reached** ("There is no 'mark complete' for scripts (the workflow stages are PL-3.3)"). Wave result carries `markets_started`, not `markets_done`.
- `WaveCreatorStepState`: market done when at least one creator is Confirmed **and** client-Approved and every creator is Declined or (Confirmed and Approved); a market of only Declined creators is in progress. Wave: done when done in every market.
- Creator **status is derived, never stored** (`WaveCreatorStatus::derive`, opened): the assignment wins, else the application; **a slot with neither is `declined` / `no_source`.** Confirmed comes from the campaign's assignment status (`accepted`, `contracted`, `producing` ...).
- `StrategyStepper.vue` (pass): steps 1 to 4 use `statusLine`; step 5 `creatorsLine` ("No creators yet" / "Creators: N" / "Complete · Creators: N" / "Creators: N · d of t markets"); step 6 `scriptsLine` ("No scripts yet" / "Scripts: N" / "Scripts: N · s of t markets"; the "Complete" branch is unreachable). Steps 5 and 6 render "Not available yet" when the sprint flag is off. Concepts warning shown on live steps 5 and 6. The words in frame `13:1953` ("4 confirmed", "Client review") are **not** in the English locale.

### 3.7 The Brand page bar (pass)

`WaveResource` sends `progress` from `WaveTrackerCalculator::progressForWaves`, **one grouped read of the persisted `wave_steps` rows** (the six `STRATEGY` keys): segment n = the stored status of the nth key; label = the current name of the first not-done row, or "Complete", or "not started". "It never writes: an unprovisioned wave reads 'not started'." So the bar follows what is stored; with creators and scripts hand-set today, the last two segments are what a person set. Web: `BrandWavesPanel.vue` and `WaveProgressSegments.vue` (six spans, "the web holds no copy of the rule").

### 3.8 The campaign board card (pass)

`BoardCardResource` adds `in_wave` only when `WaveCreatorMarker::creatorIdsFor($request) !== null` (a wave board with all flags on), and `invite_state` / `invite_origin` on wave columns. Wave board columns: Invited, Selected, Filming, "Submitted / in review", "In edits", "Client review", Approved, Dropped (stage keys `invited ... dropped`). `BoardCard.vue` has a `slim` face on a wave board, an "In wave" chip, and a `scripts` slot described as "PL-1.3's seam: empty today". **Nothing on the card shows scripts.** The accept listener `ReconcileWaveCreatorOnAccept` (registered `StrategyServiceProvider.php:61`): returns unless the event is `assignment.accepted`; returns if `CreatorsScriptsEnabled::active()` is false; defers with `DB::afterCommit`; one indexed read of `waves` by `campaign_id` (a normal campaign has none: return); then the slot lookup under the wave lock; wrapped in try/catch, errors go to Sentry, never change the accept. This is the **production accept-listener rule** (no effect with flags off or on a normal campaign).

### 3.9 NewWaveDialog and wave creation (pass; `WaveService::create` partly opened)

- Dialog fields: name, go-live date, markets (1 to `MAX_MARKETS`, each name, optional code, countries), campaign (none / existing / new). **No copy field.** Edit adds `markets_version`.
- `WaveController::store`: flag (`WavesEnabled` only), brand ownership, `Gate create Wave`, validation (no FormRequest), `WaveService::create` / `createWithNewCampaign`. `insertWave` in one transaction: the wave row (status Draft), the markets, **`provisioner->ensure($wave)` (the ready-made steps are written at creation, `WaveService.php:382`)**. Audit `wave.created` (keys `name, go_live_on, markets, market_countries, campaign_id, status`; market names not logged).
- **Copy:** nothing wave-to-wave exists: no `created_from`, `copied_from`, `source_wave` anywhere in `app`, `database`, `config`, `routes` (searched). Precedents: `PersonaService::copy` (market to market inside one wave, max 8), `ConceptService` duplicate (one concept, images copied as `pending` rows then objects after commit, sweeper cleans failures), `ScriptImages::copyBlock` (READY rows only, rolls back its copies on a failure, checks the 300 MB cap), `ConceptImageStorage::copy` (server-side object copy).

---

## 4. The stepper rows and tracker keys (reference)

`WaveStepDefaults` (pass): UGC video stream, positions 10 to 130: `ugc.kick_off_call`, `ugc.usps` (20), `ugc.personas` (30), `ugc.matrix` (40), `ugc.concepts` (50), **`ugc.creators` (60)**, **`ugc.scripts` (70)**, `ugc.footage_received`, `ugc.editing`, `ugc.internal_review`, `ugc.editing_feedback_1`, `ugc.editing_feedback_2`, `ugc.client_approval` (owner_client). Names are stored in English and can be renamed; the six strategy rows cannot be removed or moved.

---

## 5. Everything a wave owns, and copy rules (B4)

Common to every table: `agency_id` (FK, restrict, `BelongsToAgency`) and `wave_id` (FK, restrict). "Remap" = ids that point inside the wave and must be rewritten to the new wave's ids.

### 5.1 PL-1 / PL-2.4 (the wave and its markets)

| Table                          | Can be copied?                                                | Points at              | Must NOT be copied / notes                                                                                                                                                                                        |
| ------------------------------ | ------------------------------------------------------------- | ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `waves`                        | **No** (the new wave is created by the dialog)                | brand, campaign, user  | `campaign_id` (partial unique per live wave), `status`, `created_by`, `steps_provisioned_at`. **Copy carries only `usp_audience_title`** (free text of the USP step, 80). New: `created_from_wave_id`.            |
| `wave_steps` (tracker)         | **No**                                                        | wave                   | A new wave gets its own ready-made rows and F1 sets the strategy rows from the copied data. Hand-set status, owner, dates never travel.                                                                           |
| `wave_markets`                 | **No (typed in the dialog)**; used for **matching**           | wave                   | The new wave's markets are what the user typed. **Match by market `code`** (unique per wave, built uppercase 2 to 6). A source market whose code is not in the new wave is **not copied** and the dialog says so. |
| `wave_market_countries`        | No (typed)                                                    | `(wave_id, market_id)` | Countries are the new wave's own.                                                                                                                                                                                 |
| `wave_market_script_languages` | **Yes, for matched markets** (a market setting, no free text) | `(wave_id, market_id)` | Max 3 per market, `en` not stored. A user can still edit after. Unique `(market_id, language)`.                                                                                                                   |

### 5.2 PL-2 (strategy)

| Table                       | Can be copied?                                                  | What points at what (remap)                                                                                                                                   | Must NOT be copied                                                                     |
| --------------------------- | --------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `wave_usps`                 | **Yes**                                                         | none inside; `color_key` unique per wave (keep)                                                                                                               | nothing; `ulid` new                                                                    |
| `wave_personas`             | **Yes, per matched market**                                     | `(wave_id, market_id)`; `code` is built from the market code and unique per (wave, market) (keep; the new market has the same code); `slot` unique per market | nothing                                                                                |
| `wave_persona_angles`       | **Yes**                                                         | `persona_id` and `usp_id` (both remapped)                                                                                                                     | `origin` kept as is                                                                    |
| `wave_matrix_cells`         | **Yes** (by hand rule; the frame's "Agent regenerates" is PL-9) | `market_id`, `persona_id`, `usp_id` remapped                                                                                                                  | `edited_at` reset                                                                      |
| `wave_concepts`             | **Yes, optional** (not in the frame)                            | `market_id`, `persona_id` remapped; max 30 per market                                                                                                         | **`status` reset to `awaiting`** (an approved concept is not approved in the new wave) |
| `wave_concept_usps`         | Yes (with concepts)                                             | `concept_id`, `usp_id` remapped                                                                                                                               |                                                                                        |
| `wave_concept_links`        | Yes (with concepts)                                             | `concept_id`                                                                                                                                                  |                                                                                        |
| `wave_concept_images`       | **Yes, as new independent objects**                             | `concept_id`; **`storage_key` and `thumb_key` embed the wave and concept ulids**, so every copy needs a new key under the new prefix                          | pending rows (never copied)                                                            |
| `wave_concept_decisions`    | **Never**                                                       | concept                                                                                                                                                       | the client's decisions about the old wave                                              |
| `wave_strategy_completions` | **Never**                                                       | `(wave_id, market_id)`                                                                                                                                        | "marked complete" is a person's act in this wave                                       |
| `wave_strategy_notes`       | **Never**                                                       | `(wave_id, market_id)` (+ `script_id` after PL-3.3)                                                                                                           | internal conversation about the old wave                                               |

### 5.3 PL-3 (creators and scripts)

| Table                                                                       | Can be copied?                                                                                                                                    | What points at what (remap)                                                                                                 | Must NOT be copied                                                                                                                                                                                |
| --------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `wave_creators` (slot)                                                      | **Yes, optional** (frame: checked)                                                                                                                | `market_id`, `persona_id` (remapped); `creator_id` is a **global** row (kept); `slot`, `slot_code` unique per market (keep) | **Status is derived from the new wave's campaign, so a copied slot reads Declined (`no_source`)** unless the rule is changed: plan C7 and open question 2. `added_by_user_id` becomes the copier. |
| `wave_creator_decisions`                                                    | **Never**                                                                                                                                         | slot                                                                                                                        | the client's approval of the creator for the old wave (the frame: "statuses reset")                                                                                                               |
| `wave_scripts`                                                              | **Yes, optional, only with their slot** (a live script requires `wave_creator_id`; CHECK `(archived_at IS NULL) = (wave_creator_id IS NOT NULL)`) | `market_id`, `wave_creator_id` + `creator_id` (the 4-column key), `ulid` new                                                | archived scripts (not copied); `status` (new column) starts **Draft**; `revision` restarts at 1                                                                                                   |
| `wave_script_hooks`, `wave_script_hook_texts`                               | Yes (with the script)                                                                                                                             | `script_id`, `hook_id` remapped; texts keyed `(hook_id, field, language)`                                                   |                                                                                                                                                                                                   |
| `wave_script_lines`, `wave_script_line_texts`, `wave_script_broll`          | Yes (with the script)                                                                                                                             | `script_id`, `line_id` remapped; **B-roll `code` is derived** (`ScriptCodes`): copy keeps positions and the codes follow    |                                                                                                                                                                                                   |
| `wave_script_images`                                                        | **Yes, as new independent objects**                                                                                                               | `script_id`, exactly one of `hook_id` / `line_id` remapped; keys embed wave and script ulids                                | pending rows                                                                                                                                                                                      |
| **New:** `wave_script_versions`, `_version_images`, `wave_script_decisions` | **Never**                                                                                                                                         | script                                                                                                                      | versions and decisions are the history of the old wave                                                                                                                                            |

### 5.4 Limits that decide how a copy runs (pass)

Concepts: 30 per market, 10 images each (300 MB total per concept set as `StrategyLimits`); scripts: 3 per creator, hooks up to 6, lines up to 30, 10 images per block and 300 MB per script. A full wave can hold several hundred image objects, so **object copies cannot be inline in the request** (plan C7).

---

## 6. Storage, jobs, queue and scheduler (pass)

- Disk `media` (`config/filesystems.php:127-152`): S3 by default, or the local `e2e-media` disk when `MEDIA_DISK_DRIVER=local`.
- Keys: `agencies/{agency}/brands/{brand}/waves/{wave}/concepts/{concept}/images/{image}.{ext}` and `.../scripts/{script}/images/...`, thumbnails under `thumbs/{image}.jpg`. **An object is never overwritten** (a new image is a new ulid and a new key), which is what makes sharing one object between a live row and a version row safe.
- `ConceptImageStorage::copy($from, $to)` is a server-side copy; `deleteAll(keys)` returns true only if every delete is confirmed (a missing object counts as success).
- Jobs: `GenerateConceptImageThumbnail`, `GenerateScriptImageThumbnail` (default queue, `tries=1`, `timeout=120`, 768M floor). No other jobs in Strategy.
- Queue: `config/queue.php` default `database`; `.env.example` and `.env` say `redis`; `phpunit.xml` and `phpunit.pgsql.xml` say `sync`; CI sets nothing (sync from phpunit). Workers: `composer.json` and `package.json` scripts. **Production worker not read** (runbook `production-queue-worker.md` was not opened).
- Scheduler (`bootstrap/app.php`, `withSchedule`): five daily jobs, plus `SweepPendingConceptImages` and `SweepPendingScriptImages` every 15 minutes without overlap. The script sweeper deletes `pending` rows whose `expires_at` is more than an hour old, up to 500 per run, objects first.

---

## 7. Audit, Erasure, Tenancy (B5)

### 7.1 Audit (pass; `AuditAction.php:521-632`)

Existing actions that apply: `wave_script.created / updated / deleted / archived / restored`, `wave_script_hook.*`, `wave_script_line.*`, `wave_script_broll.*`, `wave_script_image.added / removed / reordered`, `wave_strategy_note.created / updated / deleted`, `wave_creator.*`, `wave_concept.decided`, `wave.created`, `wave_step.updated`, `wave_steps.provisioned`, `wave_market_script_languages.updated`.

The guard: `AuditPayloadKeysGuardTest` runs `tools/enumerate-audit-actions.php --json` over every audit call under `app/` and requires `AuditPayloadKeys::violations(...)` to be `[]`: **every literal payload key must be in `scrubKeys()`, `keptKeys()` or `notPersonalKeys()`** in `Erasure/Registry/AuditPayloadKeys.php`; a payload the parser cannot read must be listed in `dynamicPayloadFiles()` with a reason. Only ids, counts, booleans and lengths ever go in a payload.

**What PL-3.3 adds** (plan C9 has the literal keys): status moves, version sent, script decision recorded, tracker sync, wave copied, copy finished or failed, plus a `script` key on the note actions and a `versions` count on the permanent-delete audit. No free text in any of them: no comment, note, client name, script text, file name, wave or market name.

### 7.2 Erasure (pass; `ErasureRegistry.php:360-414`)

Today only `wave_creator_decisions.note/comment` is scrubbed when a creator is erased. `wave_scripts` ("angle is free text that may name a person ... not scanned"), hooks, lines, texts, B-roll, `wave_script_images` (**kept as agency work: ruling 5**; "a reference image may show the erased creator", tech-debt row 40), `wave_strategy_notes` and `wave_concept_decisions` are `NotApplicable`. `wave_creators` keeps `creator_id` and the row is anonymised in place ("Deleted creator").

**What PL-3.3 adds** (ruling: "Erasure scrubs a decision comment or note about an erased creator; scripts and images are kept"):

- `wave_script_decisions.note, comment` -> scrub (selection by the script's `creator_id`), `client_name` and the status kept (a third party's name typed by an agency user, tech-debt 48; it is not about the creator).
- `wave_strategy_notes.body` of a note attached to a **script of the erased creator** -> scrub to the sentinel `[erased]` (`AnonValue::Erased`; the column is NOT NULL, so `Null` is not legal).
- `wave_script_versions` (a snapshot of script text) and `wave_script_version_images`: **kept, like the scripts they freeze** (ruling 5). The residual risk of a creator's name inside script text is **doubled by versions**: stated, not new in kind.
- The copy tables hold no free text: `NotApplicable`.
- Not scrubbed: market-level and other notes, concept decisions (existing class, tech-debt 48).

### 7.3 Tenancy and route pinning (pass)

- Policies: `WaveStrategyPolicy` (any agency role: view, create, update, delete, `manageCreators`, `manageScripts`; `canManage` (admin, manager): `decideCreators`, `deleteInUse`, `deleteScriptsInUse`) and `WaveConceptPolicy` (`recordDecision`, `deleteDecided` = `canManage`). A user with no role in the route's agency is refused everywhere (creators, platform admin, another agency).
- Pins: `StrategyFlagGatesTest` (routes under `/waves/{wave}/strategy`, excluding creators, scripts, languages, equals `count(S::routeTable())`; every route 404 with strategy or waves off, nothing written); **`ScriptsGatesTest` T1 asserts exactly 29 routes named `waves.strategy.scripts.*` / `waves.strategy.markets.script-languages.*`** and that each is 404 with the sprint flag off, with either prerequisite off, and for another agency, writing nothing; `StrategyAccessTest` R6 (creators and platform admin 403/404 on every route) and R3; `Pl25GatesTest` pins notes and completions routes. **Every new route must be added to these tables or the test fails.**
- `CreatorsFlagTest` B1: `CreatorsScriptsEnabled::active()` needs all three flags.

---

## 8. Things the brief or the prompt names that are not as named

1. "Mark approved" in the frame is one click; the build records a decision with the client's name (the concept pattern).
2. The stepper words "4 confirmed", "Client approved", "Client review" are not in the build; the build says "Creators: N" and "Scripts: N".
3. `WaveScriptStepState` has `markets_started`, not `markets_done` (it can never be done).
4. A wave pill "Client review" exists in the frame; `waves.status` is only ever Draft from creation (not changed by anything in PL-2 or PL-3).
5. "Carry-over" lives in `WaveCreatorService::replace`, not in `ScriptArchive`.
6. The brief says the client sees "the snapshot they were sent"; no client login exists until PL-5, so for now "sees" means "the agency reads it back" (view and compare).
7. `StrategyNoteIsolationTest` and `StrategyChokePointTest` are named in source comments; the pass could not find files with those names (see section 9). The build must locate or recreate the guard they describe.

## 9. Not read

- **Colours and fonts** of frames `13:3108`, `13:1953`, `172:2`, `13:5062` (structure-only responses).
- **Frame `13:3108` lower sections** beyond hooks, lines, Notes and Comments (the right-hand column below Comments, "Other scripts" list if any) and every state other than the one drawn.
- Code: `StepsPresenter`, `StrategyPresenter`, `BoardCardDrawer.vue`, `BoardColumn.vue`, `BoardView.vue`, `WaveTrackerSection` / `WaveDetailPage` web code, `WaveStepService` (grepped only), the `WavePolicy` (who may create a wave), `ScriptImageService` beyond the quoted lines, the full web `ScriptsStep.vue` template, the Campaign-module code that raises `AssignmentTransitioned` and the application-status writes (needed for plan C5 and listed there), `docs/runbooks/production-queue-worker.md`, the production environment's `QUEUE_CONNECTION` and scheduler, any web architecture test that pins routes, the second-agency fixtures.
- `StrategyChokePointTest` and `StrategyNoteIsolationTest`: referenced in comments, **no file found by name** by the pass; I did not search further.

---

## 10. Part A results

### A1. Tech-debt row 67: the statement that makes a tracker read write

**Opened.** `GET .../waves/{wave}/tracker` is `WaveTrackerController::show` (`app/Modules/Waves/Http/Controllers/WaveTrackerController.php`). It does two things that can write:

1. **Line 41: `$this->provisioner->ensure($model);`** (it runs even with strategy off). `WaveStepProvisioner::ensure` (`app/Modules/Waves/Services/WaveStepProvisioner.php`) locks the wave and, if `steps_provisioned_at` is empty, inserts the ready-made rows (line 62) and then runs **line 64: `$locked->forceFill(['steps_provisioned_at' => $now])->saveQuietly();`**. `saveQuietly` only silences events; it still saves the model, and Eloquent sets `updated_at` on any save that changes a column. **That is the statement that moves the wave's `updated_at`.** It also writes an audit row (`wave_steps.provisioned`).
2. **Line 44: `$this->strategy->catchUp($model, $viewer);`** (strategy on). `StrategyTrackerSync::catchUp` runs `WaveStrategyRowService::apply(... catchUp: true)`, which **saves tracker rows** (`$row->save()`, line 63) and writes `wave_step.updated` audit rows when a row is out of line with the real step. `StrategyController::show` (the strategy summary) does the same at line 54. These writes do **not** touch the wave's `updated_at` (no `$touches` anywhere in the modules; `lockWave` is a lock only), but they are writes on a read too.

**Why a read writes, in plain words.** The ready-made tracker rows are created **lazily, the first time anyone opens the tracker**, for a wave that has none; and the strategy rows are brought in line with the real steps **when a tracker or a strategy page is opened**, because nothing else sees a change made while strategy was off, or a market edit made while it was off (tech-debt row 53, ruled Q6 in PL-2.5). Both were "do it on open" shortcuts.

**Why K1 was flaky (and why real waves mostly were not hit).** A wave created through the app is provisioned **at creation** (`WaveService.php:382`), so for it line 64 does not run on a read. The tests build waves with factories that are **not** provisioned, so the first tracker read provisioned them and moved `updated_at`; that is the probe behind row 67. The same statement is hit in production only by a wave that has no ready-made rows (created before PL-1.3's provisioning, or by a script). The catch-up writes (item 2) are the broader case.

**The Brand-page list is affected by this**: `WaveController` lists waves `orderByDesc('updated_at')` (line 62) and shows the updated date, so a read that moves `updated_at` reorders the list.

**Fix, planned as the first item of Stage 1 ("a GET must not write")**: plan section 2. **What else could be affected** (each has a pin in the plan): the "set by hand" marker (the GET would show the stored marker, not a caught-up one); the system taking a row back (it would happen at the sync, not on first view, and its audit row moves with it); revision checks (the tracker rows have no revision column; the markets check uses `markets_version`, derived from the markets, not from `updated_at`; the wave list ordering uses `updated_at`).

### A2. The leftover throwaway database `pl32_walk`

Printed `DB: pl32_walk` before the command. Databases **before**: `catalyst catalyst_e2e catalyst_rehearsal catalyst_test pl32_walk postgres template0 template1`. Ran `drop database pl32_walk` (result `DROP DATABASE`) in the `catalyst-postgres` container. Databases **after**: `catalyst catalyst_e2e catalyst_rehearsal catalyst_test postgres template0 template1`. `catalyst`, `catalyst_e2e`, `catalyst_rehearsal` and `catalyst_test` were not touched.

What the two are (read from the repo, not guessed):

- **`catalyst_e2e`** is the **Playwright database**: `apps/main/playwright.config.ts:49` and `playwright/global-setup.ts:47` hard-set `DB_DATABASE` to it (`process.env.DB_DATABASE ?? 'catalyst_e2e'`), `global-setup.ts` runs `migrate:fresh` on it, and an architecture test (`e2e-db-isolation.spec.ts`) pins that. Used by **whoever runs the Playwright suites on this machine** (the two SPAs share it, so they must run one after the other). CI uses its own Postgres service.
- **`catalyst_rehearsal`** is the **migration rehearsal database** ("migration rehearsal (PL-2.4)", `pl-3-2b-inventory.md:60`); PL-2.3's break-reverts also used it as a throwaway Postgres on port 5435 (`pl-2-3-break-reverts.md:112`). Used by **the person running a chunk's migration rehearsal or Postgres break-revert** (the PL chunks, run by this workflow). No application, test run or CI job points at it.

### A3. Audit, Erasure and Tenancy on Postgres in CI run `45954899505`

**Confirmed.** Job **"Backend (Pint + Larastan + Pest)"** (job id `140358995892`, success) has these steps: **"Pest (tests)"** (the SQLite leg) and **"Pest on PostgreSQL (whole suite)"** (`composer test:pg`, success). The whole suite runs on PostgreSQL 16 (`.github/workflows/ci.yml`, the comment above that step). In the log of that job each of the three files below appears three times (the hermeticity subset, the SQLite leg, and the PostgreSQL leg); the third occurrence, after the SQLite totals line, is **PASS**:

- `Tests\Feature\Modules\Erasure\AuditPayloadKeysGuardTest` (Audit): lines 4046 (hermeticity run, WARN-skipped file reads), 10610 (SQLite, PASS), **17104 (PostgreSQL, PASS)**.
- `...\WaveScriptErasureTest` (Erasure): 4436, 11000 (SQLite PASS), **17494 (PostgreSQL PASS)**.
- `...\Scripts\ScriptsGatesTest` (Tenancy of the script routes): 6370, 12934, **19428 (PostgreSQL PASS)**; `StrategyAccessTest` (R3, tenancy scope): 6419, 12983, **19477 (PostgreSQL PASS)**.

Totals in that job: hermeticity run (no `.env`, step 8: whole suite, files warn-skipped) 5501 warnings, 51 passed; SQLite 5473 passed, 79 skipped; **PostgreSQL 5552 passed, 0 skipped** (33362 assertions).
