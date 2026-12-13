# PL-9 inventory: AI help in the production line

**Date:** 2026-12-13. **Branch:** `pl`, tip `e1f57f00`. Read-only; no code was run, no database was read, no provider was called.
**Plan:** `pl-9-plan.md`.

**How it was read.** The design frames were read by me as pictures. The code was read by three read-only helpers and me; I checked their main
claims in the files (the places marked ✔). The rest of their citations were not opened a second time.

Short names used in the citations: `S/` = `apps/api/app/Modules/Strategy/`, `E/` = `apps/api/app/Modules/Editing/`,
`P/` = `apps/api/app/Modules/Portal/`, `M/` = `apps/api/database/migrations/`.

---

## 1. Where the rulings stand

| Rule of the brief                                             | Source in the documents                                                                                                                                                                                                                             |
| ------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 2a. Everything works by hand; AI is never required            | "Every step works by hand before AI is added." (`production-line-sprints.md`, "Earlier decisions carried in"); flag off adds no node and no request (`production-line-sprints.md` §2 ruling 4). **No cost when off:** reviewer's words, no document |
| 2b. Output is a draft; a person accepts; the record names who | **Reviewer's proposal, not yet ruled.** The nearest text describes the design, it is not a ruling: "Every AI output is labelled, editable, and never overwrites a person's edits" (`new-sections-design-review.md:39`)                              |
| 2c. Every run is logged; a limit refuses new runs             | **Reviewer's proposal, not yet ruled** in its detail. The sprint row names it: "Provider, cost limit and run log" (PL-9 row of the sprint table)                                                                                                    |
| 2d. The key lives only in the server's settings               | `docs/06-INTEGRATIONS.md:41-46`: never in code, never hit by automated tests. Different keys per environment: "RULES FOR STAGING" in the deploy log                                                                                                 |
| 2e. Few chunks                                                | Pedram's preference, given in the brief. The sprint table says five                                                                                                                                                                                 |

**Differences between documents, not settled here:**

- `docs/ACTIVE-PHASE.md:13-15` says only Phase 1 features are built, and `docs/20-PHASE-1-SPEC.md:51-54` puts AI in Phase 3. PL-9 brings it
  forward. The sprint plan is newer; the older files should get a line.
- The design review says the run log must hold "prompt, model, output" (`new-sections-design-review.md:419`). The plan proposes less (plan §5).
- PL-8's ruling R11 is cited by `pl-8-plan.md` but its text is not written there. That the send dialog's AI line belongs to PL-9 comes from the
  brief of this plan.
- Earlier plans give the same stored mark two names: `ai` for persona angles and script texts, `agent` for matrix cells and concepts.

---

## 2. What the design shows

Figma file "new sections". The names and texts of all layers on the four pages Strategy, Video, Portal and Restyle were searched for AI words.
Nineteen frames were then opened and read as pictures. The pages Style guide and Cover were not opened. `get_design_context` (exact sizes and
colours) was not used; it belongs to the screens stage.

### 2.1 Strategy

| Frame                       | What it shows                                                                                                                                                                                                                                                            |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 01 Brand page (13:2)        | A brief (PDF) tagged "Used for USP import". "Added automatically" on the questionnaire row is not AI                                                                                                                                                                     |
| 02 USPs (13:428)            | Button "Import from brief". Card footers "Client brief" and "Client brief · built out by Jess"                                                                                                                                                                           |
| 03 Personas (13:828)        | **No AI button.**                                                                                                                                                                                                                                                        |
| 04 Matrix (13:1375)         | Violet bar "Generated by Catalyst Agent", from 6 USPs and 2 personas, two hours ago, one cell edited; "Show reasoning", "Regenerate", switch "Keep my edits". Each cell tagged "Agent" or, in amber, "Edited by Jess · kept on regenerate"                               |
| 04b Matrix states (13:1842) | Empty: "Let the agent build your matrix", "Generate matrix". Working: "Building matrix… 7 of 12 cells", "You can keep working in other steps — we'll notify you when it's ready". Out of date: "Personas changed since this matrix was generated", Regenerate or Dismiss |
| 05 Concepts (13:4412)       | "Generate concepts" and "Generate from matrix" beside "Add concept"                                                                                                                                                                                                      |
| 08 Script editor (13:3108)  | "Generate first script" in the list, "Regenerate" at the top. Amber "Auto-translated · review" over every Slovak hook, overlay and line. Visuals and B-roll have one language                                                                                            |
| 09 New wave (13:4000)       | Copying a wave: "Agent regenerates from copied USPs + personas"                                                                                                                                                                                                          |
| 12 Creator app (133:3)      | The script in Slovak only, **including the visual and B-roll descriptions and the brief**, which today exist in one language                                                                                                                                             |
| 13 Footage (140:2)          | "EN back-translation · auto" under each line the creator changed, and under the creator's note                                                                                                                                                                           |

### 2.2 Video and portal

| Frame                                         | What it shows                                                                                                                                                                                                                |
| --------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Video 01 (209:6824)                           | "2 ads flagged by the agent", a counter, a stage "Agent flags"                                                                                                                                                               |
| Video 02 (209:7208)                           | Step "Upload & agent check"; "Subtitle the SK line exactly as approved — the agent checks this after upload"                                                                                                                 |
| Video 03 (209:7721)                           | "Automatic checks": picture size, length, sound level, subtitles found, **subtitles match the approved script**, compared with the picture and with the sound                                                                |
| Video 04 (209:7969)                           | The subtitle check itself: lines checked, matched, flagged as Spelling, Wording or Timing with a time code; "Upload fixed version", "Mark as intentional" with a reason, "Re-run check", "Submit anyway", a list to download |
| Video 05, 06, 07 (209:8287, :8644, :9858)     | Flags in the job list; a re-check after version 2; in the send dialog "18 ads · all complete · agent checks passed"                                                                                                          |
| Video 15c (209:11353), portal copy (226:2102) | **The client** reads "Quality checks: subtitles match the approved script · 24/24 lines", inside safe zones, end card present                                                                                                |
| Portal P04i (236:2)                           | The brand is told that its answers are used by "our team" to draft USPs and personas. **Nothing in the portal says AI**                                                                                                      |

Frames with no AI word: 01b, 06, 07, 10, 11, portal P01 to P03 and P05 to P10, and the other client frames of the video page (searched by text,
not opened as pictures).

### 2.3 What the design leaves open

- It draws AI text **inside** the live page with a tag. Our portal shows USPs, personas and the matrix to the client live (§3.1), so a tagged
  text would already be in front of the client. The plan keeps drafts outside the page until accepted.
- It shows no limit, no cost, no failure, no refusal and no "thrown away".
- It has no design for drafts of USPs: only the button.

---

## 3. The hand-made steps the AI would help

### 3.1 States, and what an accepted draft would touch

**No step has a draft state today.** A row in the USP, persona, angle or matrix table is live at once.

| Step         | Who may edit                       | Approved means                                                                                      | What the client sees                                                                        | Source                                                                                                                   |
| ------------ | ---------------------------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| USPs         | admin, manager, staff              | The client approved the whole section. An edit keeps it and sets "changed since approval"           | Title, explainer, **live as soon as the section is shared**. Not: creative angle, copy seed | `S/Policies/WaveStrategyPolicy.php:27-50`; `P/Services/SharedWaveView.php:176-188` ✔                                     |
| Personas     | the same                           | The same, per market                                                                                | Everything except where an angle came from; live                                            | `SharedWaveView.php:195-220`                                                                                             |
| Matrix       | the same                           | The same, per market                                                                                | Level and message line; live. Not: the reason                                               | `SharedWaveView.php:227-246`                                                                                             |
| Concepts     | the same; deciding: admin, manager | Per concept, on a frozen copy. An edit keeps the approval and sets "changed"                        | The frozen copy. Not: product, hypothesis, payoff                                           | `S/Services/ConceptService.php:223` ✔; `S/Services/ConceptVersions.php:38-54`                                            |
| Scripts      | the same; deciding: admin, manager | Per script, on a frozen version. Saving an approved script is allowed and the status stays Approved | The last sent frozen version, in all its languages                                          | `S/Policies/WaveStrategyPolicy.php:83-99`; `S/Enums/ScriptStatus.php:11-20`; `S/Services/ScriptVersionService.php:18-71` |
| Translations | as scripts                         | Part of the script                                                                                  | As scripts                                                                                  | `S/Services/ScriptLanguages.php:13-39`                                                                                   |

The role **Editor** reaches none of these pages (`app/Core/Tenancy/EditorWall.php:30-81`).

Facts that shape the plan:

- **Nothing stops an edit of something approved.** It is only marked. So "a draft never overwrites an approved thing" needs its own rule.
- For USPs, personas and matrix, **no copy of the approved text is kept**, only a fingerprint. Overwriting would lose the approved words for good.
- Saving a matrix cell can also change the personas section: a Priority or Support cell adds an angle to the persona. It never replaces an
  angle written by hand (`S/Services/MatrixService.php:251-293`).
- The internal reason of a matrix cell can reach a **creator**: the script's brief falls back to it when the persona has no angle line
  (`S/Services/ScriptBriefReader.php:55-61` ✔).
- Two people saving the same strategy field: the last one wins. Scripts refuse a stale save (`S/Services/ScriptHookService.php:100-102`).
- **There is a model to follow.** "Use the brand's USPs" loops over the normal create service, only adds, never replaces, and says why a row was
  skipped (`P/Questionnaire/Services/UspFromQuestionnaire.php:40-86` ✔).

### 3.2 Places already left for PL-9 in the tables

| Place                                                            | Today                                                    | For PL-9                   |
| ---------------------------------------------------------------- | -------------------------------------------------------- | -------------------------- |
| `wave_matrix_cells.source`, `.edited_at`                         | `manual`, no database rule; `edited_at` is never written | Ready, no migration        |
| `wave_persona_angles.origin`                                     | `manual` or `matrix`, no database rule                   | Ready, probably not needed |
| `wave_concepts.origin`                                           | The database allows only `manual` ✔                      | The rule must be widened   |
| `wave_script_hook_texts.origin`, `wave_script_line_texts.origin` | The database allows only `manual` ✔                      | The rule must be widened   |
| `wave_usps`                                                      | No such column                                           | Not planned                |

### 3.3 Sizes the AI must keep to

`S/StrategyLimits.php`: USP title 40 characters, explainer 400, at most 6 per wave; matrix line and reason 140; concepts 30 per market, main fields
300; hook audio 300, overlay 100, visual 400; at most 6 hooks, 30 lines of 600; 3 scripts per creator. **The limits are checked in the
controllers, not in the services.** Text that comes from a run must be checked before it reaches a service.

---

## 4. What each feature would send out of our system

"Client-written" is text the brand's people typed. "Personal" is about a person who can be recognised.

| Feature                                      | Fields it needs                                                                                                                                                                                                                                                                                   | Client-written             | Personal data                                                                                        |
| -------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------- | ---------------------------------------------------------------------------------------------------- |
| USP drafts                                   | Brand name, description, industry. Questionnaire: audience (2), pain point, emotional driver, why choose, brand feel, provocative, red lines, product names, core benefit, the brand's own USPs, pricing, offers, objections, proof claims, legal limits. Optional: one brief file a person picks | Almost all of it           | None asked for. **Free text and a file can contain names**                                           |
| Matrix drafts                                | The wave's USPs; the market's personas (code, title, summary, job, need, drivers, goals, self-talk, barriers); red lines                                                                                                                                                                          | Red lines                  | None. Personas are invented people; the invented name is not needed                                  |
| Concept drafts                               | As matrix, plus the matrix cells, product names, offers, legal limits, the titles of existing concepts                                                                                                                                                                                            | Products, offers, limits   | None asked for                                                                                       |
| Script drafts                                | One concept, its persona and USPs, the angle, length, setting, red lines and legal limits                                                                                                                                                                                                         | Red lines, limits          | **The creator's name is not needed and is not sent.** The setting is free text and can name a person |
| Translation                                  | The English hook, overlay and line texts; the language; product names that stay as they are                                                                                                                                                                                                       | Product names              | As scripts                                                                                           |
| Creator's words back into English (frame 13) | What the creator actually said (2000 characters), their note                                                                                                                                                                                                                                      | No: written by the creator | **Yes: a creator's own words**                                                                       |
| Subtitle check, from a text file             | Nothing. The comparison is plain code                                                                                                                                                                                                                                                             | —                          | —                                                                                                    |
| Subtitle check, from the picture             | Still pictures of the ad                                                                                                                                                                                                                                                                          | No                         | **Yes: the creator's face**                                                                          |

**Never needed, so never sent:** the three contact questions (names, roles, e-mail addresses), sign-off and finance contacts, ad account ids,
access links, cost and spend targets, client comments, internal notes, creator names, handles, photos and profiles, editor names, agency
people's names, decisions and their reasons, videos. Questionnaire source: `P/Questionnaire/QuestionnaireDefinition.php:47-88`. There is no
phone question, but the code itself notes that free text may name people (`Services/QuestionnairePersonScrub.php:12-19`).

**Files:** brand files have types (brief, research, guidelines, assets, other). Files a client puts on the portal's Files page are always saved
as "other", so the type does not say what is inside (`P/Services/ClientFiles.php:267-277`). Nothing reads text out of files today.

"Brand guardrails" do not exist as a feature: the column `brand_safety_rules` has no screen and no reader. The nearest texts are the
questionnaire's red lines and legal limits.

---

## 5. Languages

- The app has 24 languages. **Scripts have their own list of 32** (`apps/main/src/modules/strategy/scriptsLogic.ts:495-529`): the 24 without
  English, plus Bosnian, Icelandic, Macedonian, Norwegian, Russian, Albanian, Serbian, Turkish and Ukrainian. At most 3 per market besides
  English. Which languages production or staging really uses: **not read**.
- Two letters are stored, no variant: Serbian does not say which alphabet, Norwegian does not say which form.
- **In more than one language:** hook audio, hook overlay, line text. **In one language only:** visual descriptions, B-roll, setting, angle, and
  everything in the strategy steps.
- **English is not required** and not marked as the source. Nothing records that a translation became old when the English changed.
- A missing market language does not stop the brief from being sent; the dialog only lists it (`S/Handoff/HandoffSendService.php:85-92`).
- Our own experience: the app's texts were written by machine in 23 languages and no native speaker has read them. Irish and Maltese were named as
  the least certain.

---

## 6. The subtitle check

**What we have.** The ad is an MP4 or MOV of up to 2 GB, in storage. The server never opens it: it checks the first bytes and the size. Width,
height and length come from the editor's browser. There is no video tool on the server and no place for subtitles, sound text or a check's
result (`E/Services/EditingAdUploads.php:530-540`; `M/2026_12_08_100301_create_editing_ad_versions_table.php:33-65`).

| Way                                                | What it takes                                                                                                                                                                         | What it proves                                                                                                                                  |
| -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Read the subtitles from the **picture**            | Still pictures about every half second, read by a model that understands pictures, then compared by code. Either a video tool on the server, or the editor's browser takes the stills | What the viewer really sees. Sends the creator's face to the provider. Quality in our languages: not proven                                     |
| Read the **sound**                                 | Sound taken out of the video, a speech service for each language                                                                                                                      | What is said, not what is written. A second service                                                                                             |
| A **subtitle file or pasted text** from the editor | A small text next to the upload                                                                                                                                                       | Wording and spelling of the file, exactly, by plain code, at no cost. **Not** that the same file was burned into the picture                    |
| **Without any of it**                              | Nothing                                                                                                                                                                               | Format and length against the spec (exists today, information only); the script's words against the ad's length; a language with a missing text |

The recommended model reads pictures but **not video and not sound** (AWS model page, read 2026-12-13).

One trap: subtitles must match **what was said**. When a creator changed a line and the footage was approved, the approved script is no longer the
right text. "What I actually said" is stored per line and the editor sees it (`E/Services/EditingJobReader.php:309`).

---

## 7. Rules a run and its log must follow

**Queue.** Production runs one worker with one process for all normal jobs (`docs/runbooks/production-queue-worker.md:58-61` ✔; the box itself was
not read). A run of one or two minutes would hold up every mail behind it. A job that takes longer than 300 seconds would be delivered twice. Long
erasures already have their own worker for this reason.

**Showing progress.** Two models exist: `TrackedJob` (its result must hold no personal data) and the wave copy with its own table and a question to
the server every three seconds. There is no live connection to the browser anywhere.

**Outside services.** One contract per service, with a fake, a real and an "off" version, chosen by one setting
(`apps/api/config/integrations.php`). **There is no guard that stops a test from calling a real service.** The AWS library that we already ship for
file storage can also call AWS's AI service with a fixed answer form (version 3.381.0, the form is in its description ✔). No new package.

**Limits.** Limits per person and per hour exist. A limit per month or in money: none. Money is stored in whole cents; a run costs less than that.

**Audit.** Ids, counts and codes only; every new action and every key must be registered, or a test goes red.

**Erasure.** Every table and every reference to a person must be registered, or a test goes red. Only a creator can be erased. A brand can only be
archived. A client person can be deleted; their submitted work stays without a name. A removed agency member's name stays on what they did.
Nothing ever deletes old audit rows.

**Flags.** One per sprint, off at deploy, flipped only by Pedram. **A flag is for the whole platform:** switched on, it is on for every agency.

**Walls.** Every new route is registered for the editor wall, the removed member, and the portal's list.

**Bells.** One new kind touches about ten files and 24 languages.

**Privacy papers.** The register of processors says the agreement is accepted **before** the first real key is set anywhere
(`docs/compliance/dpa-registry.md`). The AWS row reads "not recorded". Our documents name two different AWS regions for production (Ireland and
Frankfurt), and the register says "not verified". The portal has no privacy text and no link to one. `docs/05-SECURITY-COMPLIANCE.md:76-96`: no US
regions for production data; agreements read by a lawyer before going live.

---

## 8. Not read, not proven

- The languages, waves and sizes that real agencies use. The cost examples in the plan are made-up waves.
- The production and staging servers, their settings, regions and AWS rights.
- The Figma pages Style guide and Cover, and exact measurements.
- Large parts of the older plan files (PL-2 to PL-5): only the lines about AI, translation and the agent.
- Most test files. No test was run for this inventory.
