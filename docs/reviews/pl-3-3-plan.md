# PL-3.3 plan: script review and approval, connecting up, copy from a previous wave

Status: **plan only.** No code, no migration, no push. Branch `pl`, from tip `be4d61fe`. Read with `pl-3-3-inventory.md` (every fact below is in it, with where it was read) and `production-line-sprints.md`.

**PROD-DATA RISK (C14, stated first):** for this prompt **none**. For the build: **none for existing data.** Everything is additive and schema-only (seven small migrations, no existing table rewritten, no backfill, nothing moved); nothing from `pl` is merged or deployed and `main` stays at `09169b5a`. At merge time the risk is **low and listed** (section C14): a queue worker must run a new job, one new event listener must be confirmed to be a no-op with flags off, and copying a wave doubles that wave's image storage. All go into the "must confirm before `pl` is merged" table when the chunk closes.

**Rulings used and not reopened:** by hand, no AI (PL-9); client decisions recorded by the agency (admin or manager) until PL-5; the script is always editable; sending makes a numbered frozen copy including reference images; a decision attaches to a version; after changes the action is "Send new version"; **saving does NOT create a version**; no hard locks, warnings only; tracker and progress follow rule F1; replies deferred to PL-5; notes internal; erasure scrubs a decision comment or note about an erased creator, scripts and images are kept (PL-3.2b ruling 5); limits shown only near the limit, no shot limit; release a creator is PL-3.4, the creator's view is PL-6.

**Contradictions found:** only the one already named by the prompt (the brief's "each save creates a new version"; the ruling wins). The frame's "v4" header text, one-click "Mark approved", the "4 confirmed" and "Client review" stepper words and the Matrix "Agent regenerates" line differ from the rulings or from the build; each is listed in inventory sections 1 and 8 and handled below. No ruling needs reopening.

---

## 1. Summary in plain words

1. **First, a bug fix (Stage 1, item 1): a GET must not write.** Opening a tracker or a strategy page today creates missing tracker rows and fixes out-of-line rows. They move to an explicit `POST .../tracker/sync` that the screen calls when the read says it is needed.
2. **A script gets a status** (Draft, Internal review, Client review, Changes requested, Approved) and moves by explicit actions. Editing never changes the status and never locks.
3. **"Send to client review" makes a frozen copy**: v1, v2 ... It stores the texts in every language shown, the hooks, lines, B-roll with its codes as sent, the setting and visual fields, and the reference images. Saving makes nothing. The screen can open any version read-only and compare it with the current script. If the script changed after the latest version, the screen says "Edited since v2 was approved" in amber and the main button becomes "Send new version".
4. **The agency records the client's decision** against a version (the concept-decision pattern: client's name, a note on approval, a comment on changes requested). Admin or manager only. The decision words never go in audit; erasure scrubs them if the script's creator is erased.
5. **Notes become per script** (the same notes table and panel; the thread is picked by the open script).
6. **Steps 5 and 6 connect to the tracker** by rule F1. Creators keeps its rule; Scripts gets a real "done" (every live script in the market is Approved). Warnings only for "approved script edited since" and "creator has no script".
7. **The campaign board** shows each for-a-wave creator's script progress (for example "2 of 3 approved") from one grouped read; a normal campaign or flag-off board is byte-for-byte what it is today.
8. **Copy from a previous wave** in the New wave dialog: USPs, Personas, Messaging matrix, Concepts, Creators, Scripts. Database rows are copied in the same transaction as the wave; image objects are copied afterwards by a queued job with progress and retry. Versions, decisions, notes and "marked complete" never travel. The copy is independent (every id remapped, every image a new object); `createdFrom` is stored.
9. **Size:** too big for one walk. Recommend **two walks**: PL-3.3a (items 1 to 7) and PL-3.3b (item 8). Section C13.

---

## 2. Stage 1, item 1: "a GET must not write" (tech-debt row 67; Part A1)

**The statements** (inventory section 10): `WaveStepProvisioner::ensure` line 64 (`$locked->forceFill(['steps_provisioned_at' => $now])->saveQuietly()`, called from `WaveTrackerController::show` line 41 and from `WaveStrategyRowService::apply` line 38) moves the wave's `updated_at`; `StrategyTrackerSync::catchUp` (called from `WaveTrackerController::show` line 44 and `StrategyController::show` line 54) saves tracker rows and writes `wave_step.updated` audit rows.

**The fix**

1. **Both GET controllers write nothing.** Remove the `ensure` and `catchUp` calls from `WaveTrackerController::show` and `StrategyController::show` (and from any presenter they use; the presenters are checked for hidden writes, `StepsPresenter` and `StrategyPresenter` are not read yet).
2. **The read says whether a sync is needed.** `GET .../tracker` and `GET .../strategy` return the **stored** rows plus `sync: { needed: bool }`. `needed` is true when the wave has no ready-made rows (`steps_provisioned_at` empty) or when `WaveStrategyRowRules::decide(..., catchUp: true)` would change any F1 row. It is a pure comparison of what is already read for the `strategy` block of each step (no extra table read).
3. **One explicit write: `POST /agencies/{agency}/brands/{brand}/waves/{wave}/tracker/sync`.** It does `ensure` + `catchUp` in one transaction under the wave lock and returns the tracker. Flags: waves; the catch-up half only when strategy is on. Policy: the same as viewing the tracker (any agency role); it is a system write, not a person's edit, and is audited as today (`wave_steps.provisioned`, `wave_step.updated` with `reason` `system` or `system_took_back`). Another agency's wave is a 404.
4. **The web calls it** when a read returns `sync.needed`, once per load, then reloads. The page does not wait on it to draw (the stored rows are shown at once).
5. **Provisioning no longer reorders the Brand-page list.** `ensure` saves the marker without touching `updated_at` (`timestamps` off for that save). The Brand-page list orders by `updated_at` (`WaveController.php:62`) and a read must not reorder it.
6. **Waves created through the app are not affected** (they are provisioned at creation, `WaveService.php:382`); the factory-built waves in tests are, which is the K1 flakiness.

**What else could be affected, and the pin for each**

| Concern                      | What changes                                                                                                                                                                                                        | Pin                                                                                                                                                                                                                                                          |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| "Set by hand" marker         | The GET shows the **stored** marker. A row that should be taken back shows its old status until the sync (a moment later). `hand_set_beyond` is unchanged (computed from stored row and real state).                | Pest: a hand-set row whose real step reached its status: GET leaves it hand-set and returns `sync.needed = true`; after `POST sync` it is `system` with audit `system_took_back`.                                                                            |
| The system taking a row back | Happens at the sync (or the next strategy write), not on first view. The audit row moves with it.                                                                                                                   | Same test; plus a test that a strategy write still does it in its own transaction (unchanged).                                                                                                                                                               |
| Revision checks              | The tracker rows have no revision column. The markets check uses `markets_version`, derived from the markets, not from `updated_at`. The only `updated_at` reader found is the list order and the "Updated" column. | Pest: after N reads of tracker, strategy summary, wave detail and list, `waves.updated_at`, `waves.steps_provisioned_at`, `wave_steps` rows and audit row count are identical (also for an unprovisioned wave and for a wave whose F1 rows are out of line). |
| Brand page and wave list     | Still read stored rows. With strategy turned OFF then ON the bar still shows stored rows until that wave is opened and synced (tech-debt row 53, accepted, unchanged).                                              | Unchanged; row 53 text gets one sentence about the sync.                                                                                                                                                                                                     |
| K1 (`StrategyFlagGatesTest`) | The clock freeze can stay; the test now also proves the read writes nothing.                                                                                                                                        | Existing K1 plus the new G1.                                                                                                                                                                                                                                 |

**Break-revert for item 1:** put `ensure` back on the GET: G1 must fail on `updated_at` (unprovisioned wave) and on the row count. Put `catchUp` back: G1 must fail on the out-of-line wave.

On close: tech-debt row 67 gets the statement (file and line), the fix and the date; its "Which statement ... was not read" sentence is replaced.

---

## C1. Statuses, who can do what, and what editing does

**Stored:** `wave_scripts.status` (new column, default `draft`, CHECK on the five values). Written only by one service (an architecture test pins that nothing else writes it). Status writes do **not** move `revision` (a status move is not a content change; `revision` is what "edited since" reads).

| From                                                               | To                                    | How                                                                   | Who                               | Notes                                                                                                                                                                 |
| ------------------------------------------------------------------ | ------------------------------------- | --------------------------------------------------------------------- | --------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Draft                                                              | Internal review                       | `POST .../status {to: internal_review, expected_from}`                | any agency role                   |                                                                                                                                                                       |
| Draft, Internal review, Changes requested, Approved, Client review | **Client review**                     | **Send** (`POST .../versions`): creates the next version              | any agency role (open question 3) | Allowed from Client review too (a second version before the client answered: v2 supersedes v1 as "latest"). Allowed from Approved ("Send new version" after an edit). |
| Internal review, Client review, Changes requested, Approved        | Draft                                 | `POST .../status {to: draft}` ("Back to draft", "Withdraw", "Reopen") | any agency role                   | Versions and decisions are kept.                                                                                                                                      |
| Changes requested                                                  | Internal review                       | `POST .../status {to: internal_review}`                               | any agency role                   |                                                                                                                                                                       |
| Client review, Approved, Changes requested                         | **Approved** or **Changes requested** | **Record decision** (C3)                                              | admin, manager                    | Only a decision moves a script to Approved or Changes requested.                                                                                                      |
| Draft, Internal review                                             | Approved                              | not allowed                                                           |                                   | Needs a sent version and a decision.                                                                                                                                  |

Every move carries `expected_from`; a different current status is a 409 `script.status_changed` ("This script was moved by someone else. Reload."). Every move runs under the wave lock, then the script lock (the existing `ScriptGuard` order).

**What editing does.** Nothing to the status, in any status. The script, hooks, lines, B-roll, texts and images stay editable (ruling). The screen derives one flag from data it already has: **`edited_since_version`** is true when `wave_scripts.revision` differs from `script_revision` stored on the latest version (`ScriptGuard::touch` moves `revision` on every change of the script or any block: 16 call sites, and `ScriptService::updateBrief` lines 119-120 for angle, setting and duration). Archive and restore also move it (`ScriptArchive`), which is correct: they change the script.

How the screen shows it, **without a lock** (no frame; proposed):

- Status bar keeps the stored status pill. Next to it an amber chip: **"Approved v2 · edited since"** (or "Client review v1 · edited since", "Changes requested on v1 · edited since").
- The bar's main button becomes **"Send new version"** (it was "Waiting on client" or "Approved ✓"). A text link "See what changed" opens the compare view (C2).
- A script that is Approved and not edited since shows "Approved · v2" and no button but a quiet "Reopen".
- The rail row shows a small amber dot for "edited since". The stepper warning counts them (C5).
- Because editing an approved script is allowed, the status never silently reverts and nothing is blocked.
- Undoing an edit does not clear the chip (the revision moved): stated, accepted. The compare view shows "no differences" when the content is identical to the version, so the person can see it is the same.

**Archive, Restore, Remove, Replace**

| Action                                                               | Status                                                                                                                                                      | Versions, decisions, notes                                                                                                                                                  |
| -------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Archive (a script, or a slot's scripts)                              | unchanged (stored)                                                                                                                                          | kept; the script leaves every count, the board number and the step state                                                                                                    |
| Restore                                                              | returns as it was (a script archived in Client review returns in Client review)                                                                             | kept                                                                                                                                                                        |
| Remove a creator (slot): scripts archived or deleted as chosen today | as Archive, or deleted                                                                                                                                      | on **delete**: versions, version images, decisions and script notes go with the script (C2)                                                                                 |
| Replace a creator, carry-over                                        | **unchanged** (the frame says "Approving the creator and the script are separate"; the creator's approval is dropped on replace today, the script's is not) | kept; each version row remembers the creator it was sent for (`creator_id`) and the screen says "Sent for Lucia" on a version whose creator is not the script's current one |
| Replace, archive the scripts                                         | as Archive                                                                                                                                                  | kept                                                                                                                                                                        |
| Remove a market (wave edit with `confirm_scripts_deleted`)           | scripts deleted                                                                                                                                             | everything of the script deleted in the same transaction, children first (a new table missed here fails on a restrict FK, so a test per table)                              |

---

## C2. Versions: data, images, delete, viewing, comparing

**Tables (new)**

`wave_script_versions`: `ulid`, `agency_id`, `wave_id`, `market_id`, `script_id`, `number` (1, 2, 3 ... unique per script), `script_revision` (the `revision` at the moment of sending), `creator_id` (as sent), `content` (jsonb snapshot, below), `sent_by_user_id` (nullable, set null on user delete), `sent_at`. Composite FK `(wave_id, market_id, script_id)` to `wave_scripts` (its unique `(wave_id, market_id, id)` exists), restrict. Unique `(script_id, number)` and `(script_id, id)`. No limit on the number of versions is proposed; a "Sent 25 versions" line appears only past 20 (ruling: limits near the limit; no hard cap).

`wave_script_version_images`: `ulid`, `agency_id`, `wave_id`, `script_id`, `version_id`, `owner_kind` (`hook` or `line`), `owner_ref` (the hook or line ulid as sent), `position`, `storage_key`, `thumb_key`, `original_filename`, `mime_type`, `size_bytes`, `source_image_id` (nullable, informational). **No unique on `storage_key`** (it shares the live row's object). Composite FK `(script_id, version_id)`.

**`content` (jsonb, `v: 1`)** carries, as sent:

```
script:    { number, angle, setting, duration_seconds }
languages: ["en", "sk"]                      the market's languages at that moment
hooks:     [ { ref, position, shot_type, visual_description,
               texts: { audio: {en, sk, ...}, overlay: {en, sk, ...} },
               images: [ version image ulids ] } ]
lines:     [ { ref, position, cta, shot_type, visual_description,
               texts: {en, sk, ...},
               broll: [ { code, shot_type, description } ],       code AS SENT
               images: [ version image ulids ] } ]
```

`ref` is the live hook or line ulid at send time (so compare can pair blocks; a block deleted later simply has no live partner). Texts are stored **for every language the market shows**, including empty ones as absent keys. B-roll codes are stored as sent: the live codes are derived (`ScriptCodes`), and a later reorder must not change what the client saw. The brief block (persona, matrix) is **not** stored (agency working view, not shown to the client, inventory 1.6). Comments and notes are not part of a version.

**Why jsonb and not copies of the six block tables:** one row per send, atomic, nothing to remap, and the snapshot is read whole. The price is that the text is not individually queryable and the erasure registry must say so (C9). Size is bounded (up to 6 hooks and 30 lines with their texts): well under 100 KB.

**Images: frozen without doubling.** A version image row **points at the same stored object** as the live image row. Safe because an object is never overwritten (a new image is a new ulid and key). Sending therefore copies **no objects**: it is database-only, atomic, and cannot half-fail. The rule that replaces "delete the object when the row goes":

> **An object is deleted only when no row in `wave_script_images` and no row in `wave_script_version_images` points at its key** (checked under the wave lock, thumbnail the same).

One method (`ScriptImageStorage::releaseUnreferenced(keys)`) carries it, and every existing delete path calls it: removing an image (`wave_script_image.removed`), `ScriptImages::purgeScript`, the market-removal purge. The sweeper only touches `pending` rows, which versions never reference (send copies READY rows only). **Send refuses while a block of the script has an upload still pending** (422 `script.images_pending`: "1 image is still uploading. Wait a moment and send again."): a half-uploaded picture must not be frozen as missing. Every other problem is a warning, never a refusal (empty hook, a language with no text): the send dialog lists them.

**Cost of the alternative** (copy every object per version): storage grows with every send by the script's whole image set (a 300 MB script sent 4 times is 1.2 GB), sending needs object copies that can fail half-way, and a failed send needs cleanup. Open question 1.

**Permanent delete of a script.** Today (`deleteOne`): objects, then rows children first. New order: version images' rows and decisions and script notes and versions are deleted with the rest, **then** `releaseUnreferenced` runs on **all keys the script ever held** (live and in versions), deleting each object whose last reference just went. The existing hazard (tech-debt row 60: objects deleted before rows, a later failure rolls rows back with objects gone) is **not made worse and not fixed here**; the plan keeps the existing order (objects first, throw before any row if a delete is unconfirmed) with the release rule inside it. The audit row for `wave_script.deleted` gains the counts `versions` and `decisions`.

**What a version looks like read-only.** `GET .../versions/{number}` returns the snapshot in the **same shape the live script screen reads** (so one renderer can draw both): the web has a `ScriptSnapshot` component (no inputs, no autosave, no drag handles) opened in a right-hand sheet at wide widths and a full-width page at narrow. It shows the version chip ("v2 · sent 27 Nov by Jess"), the decisions recorded on it (name, status, note or comment, who recorded, when), and the images through two new routes that stream the **same object** (`.../versions/{number}/images/{image}/file` and `/thumbnail`), authorised for the script's wave.

**Compare with current.** The web diffs the two payloads (version snapshot and `GET script`) by `ref`: per hook and line, "changed / added / removed", per text and field both values side by side, images by position and file name. It is a pure function in the web (`scriptDiff`), unit-tested; **no extra endpoint**. "No differences" is shown when equal.

**Approved snapshot for later chunks.** `ScriptVersionRules::approvedVersion($script)`: while the script's status is Approved, the version that carries the newest approved decision; otherwise none. PL-3.4 (release) and PL-6 (creator's view) read it; nothing in PL-3.3 sends it anywhere.

---

## C3. Recording the client's decision

**Table (new)** `wave_script_decisions` (the concept pattern): `ulid`, `agency_id`, `wave_id`, `market_id`, `script_id`, `version_id`, `status` (`approved` | `changes_requested`), `client_name` (80), `note` (500, approval only), `comment` (1000, changes requested only), `source` (`agency`, default; PL-5 adds `client`), `recorded_by_user_id`, `recorded_at`. Composite FK `(script_id, version_id)` to `wave_script_versions`. CHECKs on Postgres as in `wave_concept_decisions`: status in the two values; a comment is required with changes requested and absent with an approval. (The wave-creator table left "comment required" to the service because erasure nulls the column; this table does the same: **the service enforces "comment required", the CHECK does not**, so the erasure scrub can never violate it.) Append-only: no undo; a later decision is a new row.

**Rules (service, as `ConceptDecisionService`)**: a client name is required; an approval carries an optional note, changes requested a required non-empty comment (and the note is forced null); input cleaned by `StrategyText::cleanInput`.

**Who:** `Gate decideScripts` = `CurrentAgencyRole::canManage` (admin, manager). Staff, creators, platform admin are refused (403/404 as the pins do today). **The frame's one-click "Mark approved" becomes a dialog** (name, optional note) because the ruling needs the client's name.

**Which version.** The dialog defaults to the **latest** version. It can target an older one (a late reply): it shows "v3 has been sent since" and the decision is recorded and shown on that version, but it **does not change the script's status** (only a decision on the latest version moves the status). The request carries `expected_latest_number`; if a newer version appeared, 409 `script.version_changed`.

**Effect on status, in the same transaction and through the F1 choke point:** a decision on the latest version sets Approved or Changes requested. A decision is accepted while the script is in Client review, Approved or Changes requested and has at least one version; in Draft or Internal review with a sent version (after a Withdraw) it is also accepted and sets the status (the client answered anyway). No hard lock.

**Free text.** Lives only in `wave_script_decisions.client_name / note / comment`. **Never in audit** (audit: `has_note`, `has_comment`, status, version number; the code comment says why, like the concept one). **Erasure** (C9): `note` and `comment` are scrubbed when the script's creator is erased; `client_name` and the status are kept. The decision list in the UI shows a scrubbed row as "Comment removed".

---

## C4. Notes per script

- **Reuse** `wave_strategy_notes`, `NoteService`, `NotePresenter`, `NotesThread`, `NotesPanel`, `NotesSheet`. Add a nullable **`script_id`** with the composite FK `(wave_id, market_id, script_id)` to `wave_scripts` (cascade on delete of the script), a CHECK `script_id IS NULL OR (step = 'scripts' AND market_id IS NOT NULL)`, and a thread index including `script_id`. The `step` CHECK already allows `scripts`.
- **A thread** is `(wave, 'scripts', market, script)`. The existing **market-level** scripts thread (`script_id` null) stays as it is and is shown when no script is open (the Scripts overview), so nothing already written is lost or migrated. The frame shows only the per-script column; the market thread has no frame and keeps today's panel.
- **Rules unchanged:** 2000 characters, 100 per thread, any agency role writes, edit by the author only, delete by the author or admin/manager, "Former member", audit with length only, `script` ulid added to the payload.
- **Counts in the rail:** `NoteService::countsForScripts($wave, $market)` returns `{script_ulid: n}` in one grouped query; the rail shows "Notes (n)" per script row only when n > 0, and the editor's Notes button shows the open script's count. The stepper's note count for step 6 stays the market-level count.
- **Archive keeps** the notes; **permanent delete** removes them (FK cascade, counted in the audit row). **Erasure** scrubs the body of a note attached to a script of an erased creator to `[erased]` (C9).
- **Narrow:** under 1100 px the existing sheet carries the per-script thread (same rule as today). Tech-debt row 63 (the three columns at about 1100 px) is not fixed here; the new status bar sits **above** the editor and does not take width from the columns.

---

## C5. Connecting up: the exact rules

Each rule is a sentence to check at the walk.

**Step 5, Creators (rule unchanged, now written to the tracker).**

1. A creator is **agreed** when their status is Confirmed **and** the client has approved them.
2. A market's creators step is **not started** with no creators; **done** when at least one creator is agreed and every creator is Declined or agreed; otherwise **in progress** (a market of only Declined creators is in progress).
3. The wave is **done** when every market is done, **not started** when no market has started, otherwise **in progress**.
4. Persona coverage is a warning, never a condition (as built).

**Step 6, Scripts (new "done").**

5. A market's scripts are **not started** when it has no live script.
6. **In progress** when it has at least one live script and at least one live script is not Approved.
7. **Done** when it has at least one live script and **every live script in it is Approved**.
8. The wave is **done** when every market is done, **not started** when no market has started, otherwise **in progress** (the same shape as concepts and the USP/persona/matrix steps; `markets_done` replaces `markets_started`).
9. **Archived scripts count for nothing.** A script that is Approved and then **edited** stays Approved and the step stays done; the warning says "N approved scripts edited since approval".
10. A creator with **no script** does not stop "done" (warning: "N creators have no script").
11. Approving the creator and approving the script are separate: step 6 never reads the creator's approval; step 5 never reads script statuses.

**The tracker rows.** `StrategyStepState::STEPS` grows from 4 to 6 (`creators`, `scripts`), so `ugc.creators` and `ugc.scripts` become F1 rows exactly like the other four:

12. A **system** row always shows the real state. A **hand-set** row is allowed with the "set by hand" marker and, when it is beyond the real state, the existing warning that needs the person's confirmation.
13. When the real state **reaches or passes** a hand-set row's status, the system **takes the row back** (audit `system_took_back`).
14. The row is written **in the same transaction** as the change that moved the state, through `StrategyTrackerSync::transaction` (rule E and the audit as today). With strategy OFF or the sprint flag OFF nothing runs.

**What moves the state, and the hooks needed** (this is the part the prompt asked to be exact about, and the part with the most risk):

| Moves the state                                                                                                                                                                                                         | Hook                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Script created, archived, restored, deleted, status moved, decision recorded, version sent (no state effect; only the status and decision paths move it)                                                                | the script services, now inside `StrategyTrackerSync::transaction($wave, $actor, [scripts], ...)`                                                                                                                                                                                                                                                                                                                                                                               |
| Slot added, removed, replaced; creator decision recorded                                                                                                                                                                | `WaveCreatorGuard::transaction` body becomes `StrategyTrackerSync::transaction` (its docblock already says this is PL-3.3's change)                                                                                                                                                                                                                                                                                                                                             |
| Market added or removed in the wave dialog                                                                                                                                                                              | the wave service's existing `WaveStrategyState::around`; **how the dialog's market edit calls it with strategy ON was not read; checked first thing in Stage 1**                                                                                                                                                                                                                                                                                                                |
| **A creator's status changes in the campaign** (invited, accepted, declined, contracted ...): the creators step reads **derived** status from the campaign's assignment and application, so no Strategy service sees it | **A new listener**, `ReconcileWaveTrackerOnAssignmentChange`, on `AssignmentTransitioned` for **every** event key (today's listener handles only `assignment.accepted`), with the same guards as the accept listener: sprint flag off returns first; `DB::afterCommit`; one indexed read of `waves` by `campaign_id` (a normal campaign has none: return); wave lock; try/catch to Sentry; never changes the campaign action. It recomputes the `creators` step and applies F1. |
| An application accepted or rejected                                                                                                                                                                                     | **not read** (the Campaign-side events were not opened). If no event exists, the sync (section 2) covers it: the page shows stored rows with `sync.needed = true` and corrects on open. A Pest test enumerates every `AssignmentStatus` and `CampaignApplicationStatus` case against the hook list so a new case forces a decision.                                                                                                                                             |

The Brand-page bar needs **no code change**: it reads the six stored rows, and rows 5 and 6 now follow F1 (label rule unchanged: the first not-done row's current name).

**Stepper texts** (English; the other 23 locales get the same keys). The frame's words ("4 confirmed", "Client review") are not used (the build's wording since PL-3.1 differs; a frame/ build difference, listed).

| State                           | Step 5 (unchanged)                                    | Step 6 (new)                                                                                                                     |
| ------------------------------- | ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| None                            | "No creators yet"                                     | "No scripts yet"                                                                                                                 |
| In progress                     | "Creators: 5" (+ " · 1 of 2 markets" with 2+ markets) | "Scripts: 5 · 3 approved" (+ " · 1 of 2 markets") and, when any is out with the client, a second small line "2 in client review" |
| Done                            | "Complete · Creators: 5"                              | "Complete · Scripts: 5"                                                                                                          |
| Warnings (amber, on live steps) | existing concepts warning                             | "2 approved scripts edited since approval"; "1 creator has no script"                                                            |

---

## C6. The campaign board

**What a for-a-wave creator's card shows about scripts:** one chip in the existing (empty) `scripts` slot of the slim card: **"Scripts 2 of 3 approved"**; amber "1 changes requested" when any script is in Changes requested; "1 in client review" when any is out; nothing when the creator has no live script. No fee, no status colour of its own.

**Where the number comes from:** `BoardCardResource` already knows `WaveCreatorMarker::creatorIdsFor($request)` (non-null only on a wave board with all flags on). In the same place, **one grouped read per board request** (not per card): `wave_scripts` of that wave, live (`archived_at` null), grouped by `creator_id`, returning total, approved, client review, changes requested. The card gets `scripts_progress: { total, approved, client_review, changes_requested }` **only when the marker is non-null and the creator has at least one script.**

**Unchanged:** a normal campaign, a wave board with a flag off, and a wave card without scripts return the same resource keys as today (a Pest test compares the key set of the resource with each flag off and with a normal campaign: no new key, no extra query). The accept listener rule (flags off return first; normal campaign stops after one indexed read) is the model for the new listener and is pinned the same way. **No board movement** comes from script statuses in PL-3.3 (a column move on "Approved" is release, PL-3.4).

---

## C7. Copy from a previous wave

**Where it starts.** The New wave dialog's "Start from" block (frame `13:4000`): "Copy from a previous wave" or "Start fresh". The block shows only when the strategy flag is on (the sprint flag adds the Creators and Scripts rows). With a flag off the dialog is what it is today (no new nodes) and the request is read exactly as today (the `copy_from` key is not looked at).

**What can be chosen.** A source wave picker (waves of the **same brand and agency**, not deleted, any status, newest first) and these checkboxes, with the dependency rules shown as disabled boxes with a reason:

| Part             | Frame?                                                                        | Needs             | Count line (from the summary read) |
| ---------------- | ----------------------------------------------------------------------------- | ----------------- | ---------------------------------- |
| USPs             | yes                                                                           |                   | "6 USPs"                           |
| Personas         | yes                                                                           |                   | "SK: 2 · RO: 2"                    |
| Messaging matrix | yes (frame says "Agent regenerates": **AI, out**; the build copies the cells) | USPs and Personas | "SK: 8 cells · RO: 8 cells"        |
| Concepts         | **no frame**                                                                  | Personas, USPs    | "SK: 5 · RO: 4"                    |
| Creators         | yes ("statuses reset to Shortlisted")                                         |                   | "5 SK · 4 RO"                      |
| Scripts          | **no frame**                                                                  | Creators          | "12 scripts" (copied as Draft)     |

Defaults: USPs, Personas, Matrix, Creators checked (as the frame); Concepts and Scripts unchecked. **Markets are matched by code**: a typed market whose code equals a source market's code receives that market's data; a source market with no match is listed ("DE is not in this wave: not copied"); a typed market with no match starts empty. A typed market with **no code cannot match** and says so ("add a market code to carry data"; whether a blank code is allowed on create was not read).

**What is copied** (inventory section 5), **remapped** to new ids: USPs (+ audience title), personas, angles, matrix cells, concepts with their USP links and links, creators (slot and persona, same slot codes), scripts with hooks, lines, texts, B-roll, market script languages for matched markets. **Images** (concept and script) are copied as **new independent objects** under the new wave's prefix, with their thumbnails and file names.

**What is never copied:** decisions (concept, creator, script), versions and version images, notes, "marked complete" marks, tracker rows and statuses, archived scripts, pending image rows, concept `status` (reset to Awaiting), script `status` (Draft), `revision` (restarts at 1), the campaign link, creator assignments and applications (so **a copied creator's status is derived from the new wave's campaign: with neither, it reads Declined (`no_source`)**). To honour the frame's "statuses reset to Shortlisted" a copied slot carries `copied_from_wave_creator_id` and `WaveCreatorStatus::derive` returns Shortlisted for a copied slot with no application and no assignment (a small pure-function change, the enum-coverage test keeps its rule). Without this a copied creator would look declined. Open question 2.

**`createdFrom`.** `waves.created_from_wave_id` (nullable FK, set null if the source row is ever removed), exposed in the wave resource as `created_from: {id, name}` and shown as one muted text line under the wave title ("Copied from Wave 7", no frame, no new component). The brief's "store createdFrom for reference" and nothing reads it for logic.

**How it runs.**

1. **Phase 1, in the create request, in the same transaction as the wave** (so a failure leaves **no wave**): the wave and markets as today, then `WaveCopyService` under the wave lock via `StrategyTrackerSync::transaction` (all six steps, so the tracker rows follow F1 and `StrategyChokePointTest`'s rule holds): bulk inserts of every database row, ids remapped through in-memory maps, plus one work row per image in `wave_copy_images` (source keys, target owner, a **reserved target image ulid**). Bounded by the limits (personas 8 per market, concepts 30 per market, scripts 3 per creator, lines 30 per script): a few thousand rows. **Time not measured**; Stage 3 measures it on the seeded wave of 36 slots and 108 scripts (the tech-debt row 56 fixture) and the plan's figure is replaced by the measured one.
2. **Phase 2, a queued job** `CopyWaveImages` (default queue, chunks of 25 images, `tries` 3 with backoff, 768M floor like the thumbnail jobs): for each work row, server-side copy of the object and the thumbnail to the **reserved** target key, then **one short transaction under the wave lock inserting the `ready` row**, then the work row `done`. Image rows therefore never exist as `pending` (the sweeper is not involved). Thumbnails are copied, not regenerated.
3. **Progress and failure.** `wave_copies` (one row per copy: state `queued | running | done | partial`, `images_total`, `images_done`, `images_failed`, started and finished times). The wave opens at once; a banner on the wave page reads "Copying images 12 of 40" and, on `partial`, "3 images could not be copied" with **Retry** (`POST .../copy/retry` re-queues only `todo` and `failed` items). An image not yet copied shows the existing placeholder.
4. **Half-finished copies.** Phase 1 is all or nothing. In phase 2 a crash between the object copy and the row insert is repaired by a retry (the reserved target key makes the object copy idempotent and the row insert is guarded by its unique ulid). A source object deleted meanwhile fails that item with `source_missing`; the rest continue. A failed copy never changes the source wave. A stalled copy (no worker) shows the banner and the Retry; no scheduler entry is added (C14).
5. **Limits.** The source is within the caps, so the copy is within them; a test asserts the copied wave's totals equal the source's. No new cap.

**Proof of independence (Pest, break-reverted in C11).** After a copy: (a) edit a USP, delete a persona, change a script line, archive a script, delete a concept image **in the source**: the copy is unchanged and its images still download; the same in the reverse direction; (b) the **set of storage keys** of the two waves has an empty intersection; (c) every copied row's parents are rows of the new wave (an explicit query over each copied table, in addition to the composite foreign keys); (d) none of decisions, versions, notes, completions exists in the new wave and every concept is Awaiting and every script Draft; (e) the tracker rows of the new wave are set by F1 from the copied data, not copied.

---

## C8. Migrations

All additive, **schema-only** (no data movement), each starting with `SET LOCAL lock_timeout = '5s'`, in the style of the PL-3.2 migrations. **No PL-3 migration is edited in place; all are new files** (the precedent: PL-3.2 re-created the notes `step` CHECK in a new migration). Every migration is rehearsed on a throwaway Postgres database named `pl33_rehearsal` (created and dropped by the chunk; not `catalyst_rehearsal`), with `select current_database()` printed first.

| #   | Chunk | Migration                                                                                                          | Locks (expected)                                                                                                                                                |
| --- | ----- | ------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| M1  | 3.3a  | `wave_scripts` add `status` varchar(20) NOT NULL DEFAULT `'draft'` + CHECK (added `NOT VALID`, then `VALIDATE`)    | ADD COLUMN with a constant default is metadata-only on PG 16: brief ACCESS EXCLUSIVE on `wave_scripts`; VALIDATE takes SHARE UPDATE EXCLUSIVE (small table)     |
| M2  | 3.3a  | create `wave_script_versions`, `wave_script_version_images`                                                        | none on existing tables beyond SHARE ROW EXCLUSIVE on the referenced `wave_scripts`, `waves`, `agencies`, `users`, `creators` while FKs are added (brief)       |
| M3  | 3.3a  | create `wave_script_decisions`                                                                                     | same, referencing `wave_script_versions`                                                                                                                        |
| M4  | 3.3a  | `wave_strategy_notes` add `script_id` bigint NULL, composite FK (`NOT VALID`, `VALIDATE`), CHECK, new thread index | nullable ADD COLUMN: metadata-only; FK: SHARE ROW EXCLUSIVE on `wave_scripts`; index build on a small table (not CONCURRENTLY, as the earlier notes migrations) |
| M5  | 3.3b  | `waves` add `created_from_wave_id` bigint NULL + FK (set null)                                                     | nullable ADD COLUMN: metadata-only; FK validation scans `waves` (small)                                                                                         |
| M6  | 3.3b  | `wave_creators` add `copied_from_wave_creator_id` bigint NULL (no FK: informational)                               | metadata-only                                                                                                                                                   |
| M7  | 3.3b  | create `wave_copies`, `wave_copy_images`                                                                           | as M2                                                                                                                                                           |

Not needed: a change to the `wave_strategy_notes.step` CHECK (already allows `scripts`), a unique key on notes, any change to `wave_script_images` or `wave_concept_images` (they keep their own unique keys: a copy gets new keys).

---

## C9. Endpoints, policies, tenancy, audit, erasure

Base `/agencies/{agency}/brands/{brand}/waves/{wave}`; all wave-owned routes need **waves, strategy and the sprint flag** (404 otherwise, nothing written, as `ScriptsGatesTest` pins); a wave of another agency or brand is a 404.

**PL-3.3a (7 routes in `waves.strategy.scripts.*`, 1 in Waves)**

| Route                                                                       | Policy                                  |
| --------------------------------------------------------------------------- | --------------------------------------- |
| `POST /tracker/sync` (Waves; waves + strategy)                              | view the tracker                        |
| `POST /strategy/scripts/{script}/status`                                    | `manageScripts` (any agency role)       |
| `POST /strategy/scripts/{script}/versions` (send)                           | `manageScripts` (open question 3)       |
| `GET /strategy/scripts/{script}/versions`                                   | `view`                                  |
| `GET /strategy/scripts/{script}/versions/{number}`                          | `view`                                  |
| `POST /strategy/scripts/{script}/versions/{number}/decision`                | **`decideScripts` (new) = `canManage`** |
| `GET /strategy/scripts/{script}/versions/{number}/images/{image}/file`      | `view`                                  |
| `GET /strategy/scripts/{script}/versions/{number}/images/{image}/thumbnail` | `view`                                  |

Notes keep their existing routes and gain an optional `script` (ulid) parameter. The scripts overview and rail payloads gain `status`, `latest_version`, `edited_since_version` and per-script note counts (no new route). **`ScriptsGatesTest` T1's exact count goes from 29 to 36** and the new routes are added to its gate loops (flag off, either prerequisite off, other agency 404, nothing written).

**PL-3.3b (3 routes)**: `GET /brands/{brand}/waves/{source}/copy-summary` (counts for the dialog; policy: `create` Wave), `GET /waves/{wave}/copy` (progress), `POST /waves/{wave}/copy/retry`. The wave `store` route gains `copy_from` + `copy_parts` (validated only when the flags are on).

**Roles in one line each:** any agency role: move status, send, view versions, notes; admin or manager: record decisions; creators, platform admin, other agencies: 403/404 (`StrategyAccessTest` R6 table gets the new routes).

**Audit** (new `AuditAction` cases; **literal keys**, each added to `AuditPayloadKeys::notPersonalKeys()` in a PL-3.3 group; `has_note`/`has_comment` are already decided):

| Action                            | Keys                                                                                             |
| --------------------------------- | ------------------------------------------------------------------------------------------------ |
| `wave_script.status_changed`      | `wave, market, script, from_status, to_status`                                                   |
| `wave_script_version.sent`        | `wave, market, script, version, hooks, lines, images, languages` (counts and the version number) |
| `wave_script.decided`             | `wave, market, script, version, status, has_note, has_comment, on_latest`                        |
| `wave.copied`                     | `wave, source_wave, usps, personas, cells, concepts, creators, scripts, images_planned` (counts) |
| `wave_copy.finished`              | `wave, state, images_done, images_failed`                                                        |
| `wave_strategy_note.*` (existing) | add `script` (ulid or null)                                                                      |
| `wave_script.deleted` (existing)  | add `versions`, `decisions` counts                                                               |
| tracker sync                      | existing `wave_steps.provisioned`, `wave_step.updated` (reasons `system`, `system_took_back`)    |

**No free text in any row:** no client name, note, comment, script text, file name, wave name or market name. `AuditPayloadKeysGuardTest` (it runs on Postgres in CI, inventory A3) is the guard; a dedicated test also reads the audit rows after a decision and a send and asserts none of the typed strings appears.

**Erasure decisions** (new registry entries; the verifier fails on an undecided table):

| Table / column                                                                         | Decision                                                                                                                                                                                                |
| -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `wave_script_decisions.note, comment`                                                  | **scrub** to NULL when the script's `creator_id` is the erased creator (selection `wave_script_decisions.free_text`, a Step like `wave_creator_decisions.free_text`); `client_name`, status, dates kept |
| `wave_strategy_notes.body` where `script_id` belongs to a script of the erased creator | **scrub** to `[erased]` (selection `wave_strategy_notes.script_body`; NOT NULL column, so `Erased` not `Null`)                                                                                          |
| `wave_script_versions`, `wave_script_version_images`                                   | **kept** (agency work, ruling 5; residual risk of a creator's name in script text and of a picture of the creator, doubled by versions: stated in the registry text, as for scripts)                    |
| `wave_copies`, `wave_copy_images`                                                      | NotApplicable (no free text; keys only)                                                                                                                                                                 |
| market-level notes, concept decisions                                                  | unchanged (not scrubbed, tech-debt 48)                                                                                                                                                                  |

---

## C10. Web

**Components (new unless named).**

- `ScriptStatusBar.vue` (frame `13:3379`): four pills (Draft, Internal review, Client review, Approved) as drawn; **Changes requested** is not a fifth pill: it replaces the third pill's label and colour while that is the status (no frame; proposed). Right side: the contextual text and one primary button (Draft: "Move to internal review"; Internal review: "Send to client review"; Client review: "Waiting on client" + "Record decision"; Changes requested: "Send new version"; Approved: "Approved · v2"; edited since: "Send new version") and an overflow menu ("Send to client review" from Draft, "Back to draft", "Reopen").
- `ScriptVersionsMenu.vue` (the version chip and list: number, who, when, decision pills), `ScriptSnapshot.vue` (read-only render), `ScriptCompare.vue` (+ pure `scriptDiff`), `SendVersionDialog.vue` (what will be frozen, warnings, "v2 stays exactly as it was"), `ScriptDecisionDialog.vue` (name, note or comment, the version targeted, the "v3 has been sent since" notice).
- `ScriptsStep.vue` and the rail: status dot and chip per script, edited-since dot, per-script notes count, the notes thread chosen by the open script.
- `StrategyStepper.vue`: the texts and warnings of C5. `BoardCard.vue`: the script chip in the `scripts` slot (C6).
- PL-3.3b: `NewWaveDialog.vue` gets the "Start from" block (`WaveCopyOptions.vue`), `WaveCopyBanner.vue` on the wave page.

**Layouts.** Wide (at or above 1100 px, as the existing three columns): the status bar spans the editor column above the blocks; versions and compare open in a right sheet 720 wide (the same sheet pattern as `NotesSheet`). Narrow (under 1100 px and at 390 px): the pills collapse to the current status pill plus "Step 2 of 4" text, the primary button is full width, the overflow menu is a bottom sheet; the version view and compare are full-page with a back button; the notes thread is the existing sheet. The compare view at 390 stacks "Sent" above "Now" per block.

**Focus and screen readers.** After a move or a send, focus goes to the status bar's status text (`tabindex="-1"`) and a polite live region says "Version 3 sent to client review" / "Moved to internal review"; a failed action (409) puts the error in the existing form-error pattern and keeps focus on the button. Dialogs: focus on the first field (the client name), return to the invoking button on close, Escape closes, the version sheet closes on Escape and returns to the chip. Pills are a read-only list with `aria-current="step"` on the current one; the primary button is the only control in the bar that changes state. The warnings (images pending, empty hook) are a list in the send dialog, not a blocker.

**Flag-off pages unchanged: no new nodes.** All new pieces render only when the sprint flag is on (`creatorsOn`); the new stepper texts only on live steps 5 and 6; the dialog's "Start from" block only when strategy is on; the board chip only when `scripts_progress` is present. Pinned by a Vitest mount of each touched component with the flag off asserting no `[data-test^="script-status"]`, no chip and an identical DOM string for the stepper and the dialog against the pre-chunk output, and by one flag-off Playwright spec (page text and node count of the wave page and the board).

**i18n:** new keys in English and all 24 locales as the repo does; no free text in a key.

---

## C11. Tests and break-reverts, by gate

Local runs follow §4.1 (by file; the full suite and Playwright main and admin run on CI). Postgres runs happen on a throwaway `pl33_test` before any push (`select current_database()` first; never `catalyst` or `catalyst_test`).

| Gate                                                                                                                                  | Test (file)                                                                                          | Break-revert (must fail)                                                                             | Local / CI                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| G1 a GET writes nothing (A1)                                                                                                          | `Waves/TrackerReadWritesNothingTest`                                                                 | put `ensure` or `catchUp` back on the GET                                                            | local by file + Postgres file                                                               |
| G2 saving makes no version; send makes one; the version never changes after                                                           | `Scripts/ScriptVersionsTest`                                                                         | create a version in `ScriptGuard::touch`; store the snapshot by reference                            | local + PG                                                                                  |
| G3 snapshot content: every language, hooks, lines, B-roll codes as sent, setting, visual fields                                       | `ScriptVersionContentTest`                                                                           | drop `broll.code` from the snapshot; read codes live                                                 | local                                                                                       |
| G4 image sharing: remove a live image, the version still serves it; delete the script, the object goes after the last reference       | `ScriptVersionImagesTest` (fake disk)                                                                | delete the object unconditionally; skip the reference check                                          | local + PG                                                                                  |
| G5 status table (every row of C1, `expected_from` 409, no content change moves status, status move does not move `revision`)          | `ScriptStatusTest`                                                                                   | let a status move bump `revision`; allow Draft to Approved                                           | local                                                                                       |
| G6 edited-since (any block write; undo does not clear)                                                                                | `ScriptEditedSinceTest`                                                                              | skip `touch` in one block service                                                                    | local                                                                                       |
| G7 decision: roles (staff 403), version targeting, older-version rule, `expected_latest_number` 409, CHECK shapes                     | `ScriptDecisionTest`, `ScriptDecisionSchemaTest` (PG)                                                | allow staff; let an old-version decision set the status                                              | local + PG                                                                                  |
| G8 audit has no free text; keys decided                                                                                               | `AuditPayloadKeysGuardTest` (existing), `ScriptDecisionAuditTest`                                    | put the comment in metadata                                                                          | local + CI both legs                                                                        |
| G9 erasure scrubs decision note/comment and script-note body; keeps scripts, versions, images                                         | `ScriptDecisionErasureTest`, registry verifier                                                       | remove the selection                                                                                 | local + PG                                                                                  |
| G10 tenancy: every new route 404 for another agency, flags off, either prerequisite off; nothing written; `ScriptsGatesTest` count 36 | `ScriptsGatesTest`, `StrategyAccessTest`                                                             | skip a route's gate                                                                                  | local + PG                                                                                  |
| G11 notes per script: thread isolation, counts, cascade on delete, market thread untouched                                            | `ScriptNotesTest`                                                                                    | drop `script_id` from the thread query                                                               | local + PG                                                                                  |
| G12 F1 for creators and scripts: every sentence 1 to 14 of C5, hand-set and take-back, strategy off no effect                         | `WaveScriptStepStateTest`, `ConnectingUpTest`                                                        | leave `STEPS` at four; mark done on first approved script                                            | local + PG                                                                                  |
| G13 hooks: every `AssignmentStatus` and application case, the listener's flag-off and normal-campaign no-ops                          | `TrackerListenerTest`                                                                                | remove one hook; remove the flag guard                                                               | local                                                                                       |
| G14 board: key set unchanged for normal campaign and flag-off; one query; chip numbers                                                | `BoardCardScriptsTest`                                                                               | add the key unconditionally                                                                          | local                                                                                       |
| G15 copy: independence (a to e of C7), remap, status resets, never-copied list, matched markets, failure and retry, idempotent job    | `WaveCopyTest`, `WaveCopyImagesJobTest`, `WaveCopyIndependenceTest`                                  | reuse a storage key; copy a decision; skip a persona remap; mark a copy `done` before the row insert | local + PG; image job on the MinIO walk stack by hand                                       |
| G16 choke point: every new step-changing write goes through `StrategyTrackerSync`                                                     | the architecture test named in comments (**file not found by the pass; located or recreated first**) | write a script status outside the sync                                                               | local                                                                                       |
| G17 web: status bar states and texts, send and decision dialogs, compare diff, stepper texts, board chip, copy block, flag-off DOM    | Vitest by file; Playwright specs `pl33-review`, `pl33-copy`, flag-off                                | per spec                                                                                             | Vitest local; Playwright on CI plus one local run on `catalyst_e2e` with the dev stack down |

Break-reverts are recorded in `pl-3-3-break-reverts.md` (with the measured result of each) and the migration rehearsal in `pl-3-3-migration-rehearsal.md`, as in earlier chunks.

---

## C12. Walk seed and a draft walk table

**Seed** (`Pl33WalkSeeder`, with a `Pl33WalkCleanupSeeder`, on a throwaway database `pl33_walk` only; name printed first): an agency with an admin, a manager and a staff user; brand "Bolt Food"; **Wave 7** with SK and RO, USPs, personas, matrix, concepts approved, five SK and four RO creators; scripts in every state: Draft, Internal review, Client review (v1), Changes requested (v1 with a comment, then edited), Approved (v2) edited since, an Approved script with two reference images shared by v1 and v2, an archived script; one script with a note; a for-a-wave campaign with the creators on its board in several columns. **Wave 6** as a copy source with concepts, creators, scripts and images (3.3b). Flags set only on the throwaway database.

**Draft walk table** (ID, target, state, check; widths 1600 wide, 1100 (the awkward width, row 63), 390):

| ID  | Target                       | State                           | What to check                                                                         |
| --- | ---------------------------- | ------------------------------- | ------------------------------------------------------------------------------------- |
| W1  | Script editor, status bar    | Draft                           | four pills as `13:3379` (60 / 115 / 102 / 81 wide), primary "Move to internal review" |
| W2  | status bar                   | Internal review                 | pill check marks, "Send to client review"                                             |
| W3  | send dialog                  | warnings present                | list of warnings, nothing blocks                                                      |
| W4  | status bar                   | Client review v1                | "Waiting on client", "Record decision" (admin), hidden for staff                      |
| W5  | decision dialog              | approve                         | name required, note optional, version defaulted to latest                             |
| W6  | decision dialog              | changes requested               | comment required                                                                      |
| W7  | status bar                   | Changes requested               | third pill relabelled, "Send new version"                                             |
| W8  | status bar                   | Approved v2 edited since        | amber chip, "Send new version", rail dot                                              |
| W9  | versions menu and sheet      | 3 versions                      | list, decisions, read-only view, images load                                          |
| W10 | compare                      | edited script                   | changed, added, removed; "no differences" case                                        |
| W11 | decision on an old version   | v3 sent since                   | notice, status does not move                                                          |
| W12 | rail and notes               | per-script note                 | "Notes (1)", thread follows the open script, market thread on the overview            |
| W13 | stepper                      | steps 5 and 6 in each state     | texts and warnings of C5, set-by-hand marker, take-back                               |
| W14 | Brand page bar               | after approving the last script | segment 6 fills, label "Complete" when all done                                       |
| W15 | campaign board               | wave board                      | script chip on slim cards; normal campaign board identical                            |
| W16 | tracker                      | `GET` twice                     | no change in "updated" order of the wave list                                         |
| W17 | flag-off wave page and board | sprint flag off                 | identical to before                                                                   |
| W18 | New wave dialog              | copy chosen (3.3b)              | frame `13:4000` values, checkboxes, counts, unmatched market note                     |
| W19 | wave page banner             | copy running, partial           | "Copying images 12 of 40", "Retry"                                                    |
| W20 | copied wave                  | after copy                      | independence spot checks, "Copied from Wave 7", creators Shortlisted                  |

Each of W1 to W17 at 1600, 1100 and 390; W18 to W20 at 1600 and 390.

---

## C13. Size and stage split

**It does not fit one walk.** PL-3.3 contains two chunks that are each about the size of PL-3.2b: review and approval with connecting up (four migrations, about eight routes, five services touched or added, a changed F1 table, a new listener, about ten components, 24 locales), and copy from a previous wave (three migrations, a copier across about twenty tables, a queued job with progress and retry, three routes, three components). The second also needs the MinIO walk stack and the production queue.

**Recommended: two walks, each backend then web, the backend pushed and CI green before its web stage.**

| Walk        | Stage     | Content                                                                                                                                                                                                                            |
| ----------- | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **PL-3.3a** | 1 backend | item 1 "a GET must not write" (section 2) first; M1 to M4; status, versions, images rule, decisions, notes per script; F1 for steps 5 and 6 with the hooks and the listener; board number; audit, erasure, tenancy; push, CI green |
|             | 2 web     | status bar, versions, compare, dialogs, notes per script, stepper, board chip; flag-off proof; walk W1 to W17                                                                                                                      |
| **PL-3.3b** | 3 backend | M5 to M7; copy service, job, progress; derive change for copied slots; push, CI green                                                                                                                                              |
|             | 4 web     | New wave dialog block, banner, walk W18 to W20                                                                                                                                                                                     |

**Cost of each option.** _Two walks:_ one more walk, one more review round and one more CI cycle (not estimated in hours), and the first walk closes with copy still missing (acceptable: nothing is merged or deployed, and copy does not block approval). Gains: each walk is reviewable in one sitting, the risky F1 and image-sharing changes are reviewed on their own, the copy can use what 3.3a proved (versions never copied, images reuse the delete rule). _One walk:_ both chunks in a single review, a walk table of 20 rows at three widths, one CI debugging loop for everything, and any problem in copy delays approval. _Three walks_ (split review from connecting up): the connecting-up changes (STEPS 4 to 6, listener) depend on script statuses to be testable, so splitting them adds a stage with no standalone walk; not recommended.

---

## C14. PROD-DATA RISK for the build, and additions to "must confirm before `pl` is merged"

**Risk:** none for existing data (additive, schema-only, nothing from `pl` merged or deployed). A new script reads `status = 'draft'` by default; existing script rows (none in production) would too.

**Add to the "must confirm before `pl` is merged" table when the chunk closes:**

| What                                                                                                                                                                                                                                                                      | Why it matters                                                                                                                                                 |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **A queue worker runs the default queue and picks up `CopyWaveImages`** (3.3b); the production worker was not read (`production-queue-worker.md` not opened).                                                                                                             | Without it a copied wave shows "Copying images 0 of N" forever. Same worker as the thumbnail jobs.                                                             |
| **No new scheduler entry** is planned (retry is manual). If a stalled-copy sweeper is added later it needs one.                                                                                                                                                           | State it so nobody assumes one exists.                                                                                                                         |
| **Storage growth.** Versions **do not** add storage (they share objects). A **copied wave doubles** the image storage of its source (new objects). Failed copies can leave orphan objects under the new wave's prefix (a prefix scan finds them; tech-debt row 61 class). | Bucket size and cost; lifecycle rules.                                                                                                                         |
| **The object delete rule** (delete only when no live row and no version row points at the key).                                                                                                                                                                           | A deployment of the code without the rule while versions exist would delete frozen images; they ship together.                                                 |
| **The new listener `ReconcileWaveTrackerOnAssignmentChange`** on every assignment transition.                                                                                                                                                                             | With the sprint flag off it returns before any query; on a normal campaign it stops after one indexed read. Confirm no measurable cost on the assignment path. |
| **The SPA calls `POST /tracker/sync`.**                                                                                                                                                                                                                                   | A web deploy without the API route would 404 that call (harmless, the page still draws); API first.                                                            |

---

## 15. Open questions (few; each with a recommendation and the cost of changing later)

**Q1. How do frozen images live: share the object, or copy it per version?**
_Options:_ (a) a version points at the same stored picture as the live script; the picture is deleted only when nothing points at it (recommended); (b) each send copies every picture. _Recommend (a):_ sending is instant and cannot half-fail, and versions cost no storage. _Cost of changing later:_ from (a) to (b) is a backfill that copies objects for existing versions; from (b) to (a) is hard to undo (storage already doubled). Decide before the build.

**Q2. Does a copied wave bring its creators and scripts, and what do they read as?**
_Options:_ (a) creators copied as **Shortlisted** (a small rule: a copied slot with no application and no assignment reads Shortlisted instead of Declined), scripts as a separate unchecked "also copy their scripts as Drafts" (recommended; matches the frame's Creators row); (b) copy only USPs, Personas, Matrix and Concepts now, creators and scripts later. _Cost of changing later:_ (b) to (a) later adds one column and one rule; (a) to (b) later means removing a column and the copy of creators from the dialog (the frame would then be built short).

**Q3. Who may send a script to client review?**
_Options:_ (a) any agency role, as the brief's "strategist" (recommended); (b) admin and manager only. _Cost of changing later:_ one policy line and its test. (Recording the client's decision stays admin or manager, as ruled.)

**Q4. How does a tracker row get corrected without a write on open (A1)?**
_Options:_ (a) the page calls `POST /tracker/sync` when the read says `needed` (recommended; no scheduler); (b) a scheduled command that reconciles all waves (needs a scheduler entry and a production check); (c) drop the catch-up (rows stay hand-set or stale after a flag was off). _Cost of changing later:_ low for (a) to (b) (the sync code is the same); (c) reopens tech-debt row 53.

**Q5. Is the Scripts step "done" when every live script in the market is Approved?**
_Options:_ (a) yes, at least one live script and every one Approved; a creator without a script only warns (recommended; the concepts rule); (b) also require every confirmed creator to have an approved script. _Cost of changing later:_ a rule change in one pure class and its tests, but the tracker rows already written follow the old rule until their next write (a sync fixes them).

**Q6. Should the wave's own pill ("Client review" in frame `13:2`) follow the scripts?**
_Options:_ (a) no, leave `waves.status` as it is (recommended; nothing in PL-2 or PL-3 moves it and the frame's pill has no rule given); (b) derive it from the strategy and scripts state. _Cost of changing later:_ small if derived (no stored change), larger if stored.

---

## 16. Not read (in this plan)

The Campaign-module code behind `AssignmentTransitioned` and application status writes; `StepsPresenter`, `StrategyPresenter` (checked for hidden writes in Stage 1); how the wave dialog's market edit calls `WaveStrategyState::around` with strategy ON; whether a blank market code is allowed on create; `WavePolicy::create`; the production queue worker and scheduler; the full web `ScriptsStep.vue`; frame colours and fonts of `13:3108`, `13:1953`, `172:2`, `13:5062`; the architecture tests named `StrategyChokePointTest` and `StrategyNoteIsolationTest` (not found by name). Times and sizes marked "not measured" are measured in Stage 1 and Stage 3, not guessed here.

## Changes made by the rulings (2026-11-28, recorded after Stage 1)

- **C7 (copy)**: no creators and no scripts are copied (ruling 2), so `copied_from_wave_creator_id` is dropped; the copy record is `wave_copies` with `wave_copy_images` work rows and the new wave stores `created_from_wave_id`. Markets are matched by code.
- **Sending**: any agency role may send to client review (ruling 3); recording the client's decision is admin and manager.
- **Step 6 rule**: every creator in the market has at least one live script and every live script is Approved (ruling 4); the wave is done when every market is. The tracker follows through `StrategyTrackerSync`, with `ugc.creators` and `ugc.scripts` among `StrategyStepState::live()` only while the sprint flag is on; `markets_done` and `markets_total` come with each step.
- **No hard lock** (ruling 5), **versions** only on Send (ruling 6), **no read writes** (ruling 7), **no change to the wave's own Client review pill** (ruling 8), **notes per script** reuse the notes model (ruling 9).
- **Board**: `scripts_progress` {approved, total} on the card of a for-a-wave board with all flags on, from one grouped read (ruling 11).
