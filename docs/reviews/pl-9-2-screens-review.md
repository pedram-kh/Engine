# PL-9.2 Stage 2: review (rulings D1 to D8, the screens for AI drafts of concepts, scripts and translations, the walk stack)

Branch `pl`. Implementing agent: Claude Code. Date: 2026-12-14. Prompt: "PL-9.2 STAGE 2". Start tip `0b5ababc`, equal to `origin/pl`. Plan and rulings: `pl-9-plan.md` (D1 to D8 at its top). Stage 1: `pl-9-2-review.md`.
Break-reverts: `pl-9-2-screens-break-reverts.md`.

**Pushed before Pedram's walk, by Pedram's later word of 2026-12-14** (the prompt said "not pushed"). Pushed is not deployed. `ai_enabled` stays off.

**CI run `49232914732` at `0b5ababc`: RED**, one job of all, "Backend (Pest on PostgreSQL, whole suite)": 1 failed, 4 skipped, 7456 passed. The test was `AiWallsTest.php:149`, "THE CANARY". Its helper paired "the first creator"
with "the first script", and on PostgreSQL rows written in the same second come back in any order. **The product was right.** Repaired alone, first, in `61fe0de4`; the repair has not run in CI before this push.

## PROD-DATA RISK

**NONE.** No migration, no data command, no change to an existing row.

- **Rows, only with `ai_enabled` on:** those of Stage 1. New inside them: a draft remembers in its existing `checks` column which fields a person changed, and which AI texts it would replace.
- **D2 replaces text in a live script** only when a person asks for it and then accepts it, and only where the text came from an AI draft and nobody touched it.
- **With the flag off:** no node and no request more on any page (proofs below). The API no longer tells the agency that a text came from an AI draft while the flag is off; it did since Stage 1, unused.

## What was built, by commit

| Commit                 | What                                                                                                                                        |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| `d6a65ba6`             | Rulings D1 to D8 in the plan                                                                                                                |
| `cdaff36d`, `69fc4567` | D1 and D2 in the backend, with tests; a test the break-reverts showed was missing                                                           |
| `9021e9f7`             | Break-reverts of the backend                                                                                                                |
| `f4fbe365`             | The concepts page                                                                                                                           |
| `162a93bc`             | The scripts page: a new script, the gaps of a Draft script, translations                                                                    |
| `61fe0de4`             | The red CI test, alone                                                                                                                      |
| `a6134813`             | "Place taken" is said once, and the script shows what the colleague wrote                                                                   |
| `ac503239`             | Walk data, two browser specs, both in CI                                                                                                    |
| `59ee1981`             | On a laptop a draft's names stand above its texts                                                                                           |
| `9b8afb21`, `927bf99b` | Tests the break-reverts showed were missing                                                                                                 |
| `8d5ee946`             | Break-reverts of the screens                                                                                                                |
| `cee3c1ce`             | The question said "The product line below" while the field stands above. Found while reading the walk's pictures; right now in 24 languages |

## What a person can do

- **Concepts, per market:** "AI draft" opens a question that says what is sent and what never is. Three to six drafts stand in a violet box under the concepts, each with its persona: edit, accept, throw away, one or several.
- **A new script:** "AI draft" under a creator. The person picks the concept, the length and the product. The draft has the shape of a script, three hooks and then the lines. Accepting opens the new script.
- **The gaps of a Draft script:** a bar between the brief and the hooks says how many hooks and lines are empty. Only those are drafted; what a person wrote goes along and stays (D1).
- **A translation:** the same bar, per language: the empty texts, or "Translate again" for AI texts nobody changed (D2). Who speaks must be said each time. The draft stands beside the English, text by text.
- **Text from a draft** carries the small mark "From an AI draft" until a person changes it; a concept keeps its mark.
- **Nobody else sees any of it:** not the client, not the creator, not the editor.

### Which refusals and marks are on the screen

In place, one plain sentence each: no limit set, budget used, run too expensive, not set up, nothing to go on, nothing to draft, script not Draft, script gone, product needed, language not offered, language not in the market,
draft empty, place taken, already decided, and every end of a run. "Too long", "has an internal code" and "place taken" stop the accepting and say how to go on. "A number is missing", "check the on-screen line" and "the
speaker's gender was not given" warn only (D6). Irish and Maltese get one line before asking. Staff see no amounts.

## D1 and D2, as built

**D1. The script's own texts go along.** When the empty parts of a script are drafted, its written hooks (said, on screen, picture) and lines (said, picture) are sent, in English, or in the first language of the market that
has words. B-roll, reference pictures and notes are not sent.

**The old limit on lines was opened.** Lines may now be asked for in a script that already has some. Reason: the model sees the lines around a gap, so it can write one that fits, and it can be held to a number: exactly the empty
lines are asked for, each in its place, and an answer with more or fewer is refused. Line 4 stays line 4, also when somebody moved it meanwhile. A call-to-action mark a person set on an empty line wins over the draft's. A script
with no line at all still gets three to eight new ones.

**D2. "Translate again."** Only texts that came from an AI draft and were never changed are offered. The draft says on every text that accepting replaces the one that is there. A text a person wrote or edited is never asked
for; one that is edited while the draft waits is refused as "place taken". A text a person changed inside the draft counts as theirs and is never offered again.

## What is sent out now

Exactly this. The list stands in the code (`SentFields`), a second time by hand in `SentFieldsTest`, and in plain words in the question a person reads before asking. Our own code stops a request with any other field.

| Source           | Concepts (one market)                                                                  | A script                                                                                                                        | A translation                                           |
| ---------------- | -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| USPs             | All of the wave: title, explainer, creative angle, copy line                           | Those of the concept, the same four                                                                                             | No                                                      |
| Personas         | All of the market: title, summary, core job, need, drivers, goals, self-talk, barriers | The concept's one, the same eight                                                                                               | No                                                      |
| Messaging matrix | Level and message line. Not the internal reason                                        | Nothing                                                                                                                         | No                                                      |
| Concepts         | Titles of those already there                                                          | The one picked: title, funnel stage, angle, main message, hook, format, key points, payoff, call to action. No hypothesis (D3)  | No                                                      |
| Questionnaire    | Product names, offers, red lines, legal limits                                         | Red lines, legal limits                                                                                                         | Product names                                           |
| The product line | No                                                                                     | Yes                                                                                                                             | Yes                                                     |
| The script       | No                                                                                     | Angle, setting, length. **New (D1):** its written hooks (said, on screen, picture) and lines (said, picture), only for the gaps | All its English: hooks said and on screen, spoken lines |
| The creator      | Nothing                                                                                | Nothing, no name either                                                                                                         | **One word: a woman, a man, or not said** (D4, D8)      |
| Besides          | Our marks P1, U1                                                                       | The length of a new script                                                                                                      | The language's name; which texts are to be translated   |

The instructions are version 5 (4 before). E-mail addresses, links and phone numbers are blanked first. Names of people in free text cannot be found reliably and can go out (tech-debt 203).

**D8, for the privacy text (Jordan, before production):** the word about who speaks is the first fact about a creator that leaves the platform. It stands with Q6 in the plan, and in tech-debt 213.

## The frames, and how they were read

Figma file `lYy90qzKk029vjoVCPExs2`, before each screen. With picture and design context: `13:4598`, `13:1842`, `13:3347`, `13:3359`, `13:3457`. **Only as a list of layers, without a picture:** `13:3108`. A single line card was
not looked at with a picture. **No frame draws a waiting draft or the question before asking;** those follow the screens of PL-9.1.

### Concepts

| In the frame                              | Built                                                                        | Why                       |
| ----------------------------------------- | ---------------------------------------------------------------------------- | ------------------------- |
| "Generate" and "Regenerate"               | "AI draft", "Ask again"                                                      | Ruling Q10                |
| Generated concepts stand among the others | In a violet box of their own under the concepts; a line above says they wait | The prompt: clearly apart |
| No question before asking                 | A question: what is sent, what never is                                      | The prompt                |
| No mark on a concept                      | "From an AI draft", small, violet                                            | The prompt                |
| Nothing for refusals, waiting, several    | All there                                                                    | The prompt                |

### Scripts and translations

| In the frame                                          | Built                                                                         | Why                                                                  |
| ----------------------------------------------------- | ----------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| "Generate script" in place of "Add script"            | "AI draft" always stands under "Add script"                                   | Writing by hand stays the first way                                  |
| "Regenerate" in the head of the script                | No such button. A bar between brief and hooks: what is empty, and "AI draft"  | Nothing a person wrote is replaced, so there is nothing to make anew |
| The script appears in the page                        | A new script waits in a panel of its own; there is no script before accepting | The prompt                                                           |
| "Auto-translated · review", amber                     | "From an AI draft", violet                                                    | T5: no word about a review; amber means a warning here               |
| Languages side by side in the editor                  | The same editor, and the draft itself side by side with the English           | The prompt                                                           |
| Nothing for who speaks, product, marks, weak language | All there                                                                     | T1 to T4, D4, D6                                                     |

Compared in a real browser at 1600 and 1280 wide. No page scrolls sideways (measured for every picture). At 1280 the middle column is narrow, so a draft's names stand above its texts.

## Decided here, for the reviewer

1. **The last pick of who speaks is kept per creator**, not per visit alone: one creator's word is never suggested for another. In the page's memory only.
2. **The drafts of a new script are seen only when that creator's panel is opened** (its address ends in `?draft=` and the place's number). The list of creators does not say that one waits, because that would cost a request per creator.
3. **The "AI draft" button under a creator is never grey.** With three scripts, or with a switch off at the server, the panel says why nothing can be asked.
4. **"Not a Draft" is said once** in the bar, not per language.
5. **What is being typed is saved before asking**, so that it goes along.
6. **A place that was taken while accepting:** the script is read again at once, so the colleague's words are on the page next to the refusal.
7. **A collapsed line row carries no mark;** the mark stands on the text when the row is open.
8. **With `creators_scripts_enabled` off** the scripts address leads to the wave page, as before.
9. **A script that was archived while the question is open** answers "This was removed by someone else. Close and reload."
10. **"Accepting adds every part that has text here"** also stands over a "Translate again" draft; each text there says that it replaces.

## Texts

English written by the agent. The 23 other languages are **machine-written**, merged by script, and were not read by a native speaker (tech-debt 209). Dutch says "voorstel" for a draft, because "concept" is the Dutch word for both.

## Flag off

| Page                            | Proof                                                                                                                                                         |
| ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Concepts                        | `AiConcepts.spec.ts`: same nodes, no comment left behind (the number of the page from before), no request, with a control. `pl92-concepts`: in a real browser |
| Scripts, `ai_enabled` off       | `AiScripts.spec.ts`: the same, and no AI button in the list of creators                                                                                       |
| Scripts, `creators_scripts` off | `AiScripts.spec.ts`: the same                                                                                                                                 |
| Against the code before         | The eight changed page components were put back to `0b5ababc` once by hand: concepts 128 nodes, scripts 413, the same lists as now                            |
| The portal, flag on and off     | `pl92-scripts` and `pl92-concepts`: no draft, no button, no mark, no request. `AiWallsTest`: the API tells the portal nothing                                 |
| A creator's brief               | No mark and no word about AI: the API gives none (`AiWallsTest`), walk picture 35                                                                             |
| Walk baselines 126 and 146      | Files unchanged, not re-recorded, **not run here**. CI runs them                                                                                              |

## Tests

**API, each folder by file in a clean shell. No PHP file changed after these runs.**

| Folder         | SQLite                | PostgreSQL 16  |
| -------------- | --------------------- | -------------- |
| Ai (16 files)  | 352 passed, 5 skipped | 357            |
| Strategy (107) | 853, 44 skipped       | 895, 2 skipped |
| Editing (52)   | 449, 11 skipped       | 458, 2 skipped |
| Portal (51)    | 399, 2 skipped        | 401            |
| Admin (33)     | 500                   | 500            |
| Audit (8)      | 50                    | 50             |
| Erasure (29)   | 341, 1 skipped        | 342            |
| Tenancy (7)    | 48                    | 48             |
| Waves (18)     | 205, 3 skipped        | 208            |

Larastan on the whole backend with tests: no error. Pint: passed.

**Web apps and packages (Vitest).** main, folder by folder: all green (strategy 622, core 758, editing 371, waves 131 and the others), except the two `appIconAssets` tests that fail on this Mac and pass in CI (tech-debt 43 and 91).
admin 780, portal 321, api-client 256, ui 47, design-tokens 42. Type check and lint for the three apps and the packages: no error (16 old warnings). **After the last change (`cee3c1ce`, words only)** the three AI files and all
text tests ran again (490 passed), with type check, lint and `pl92-scripts`.

**Browser specs, each file alone on its own throwaway database, pretend provider, all green at the end.**

- New: `pl92-concepts` 6, `pl92-scripts` 10.
- main: pl91 drafts 15, limits 4; pl8 agency 8; pl8x 6; pl71 editor 9, admin 2, no workspace 4, walk fixes 3, mails 1; pl72 6; pl73 7; strategy workspace 9, matrix 3, matrix by hand 2, completion 7, pl23 6, pl24 3, pl31 6,
  pl32 12, pl32b 20, pl33 12, pl41 10, wave tracker 2, wave dialogs 2; brands 2.
- portal: portal 11; pl42 agency 5, design 7, measure 1, portal 7; pl51 agency 35, portal 19, section switch 1; pl61 16; pl62 18; pl63 19; pl6x1 10; pl6x2 13; pl8 17.
- admin: sign-in 1, mandatory second factor 1.

**Two were red first.** `pl71-mails` needed two settings of my own test script. `pl42/design`, the share sheet and the Escape key, is the failure by chance of tech-debt 193: red once, then green three times. No file of the portal
changed in this stage. **It can turn the CI run red.**

**Break-reverts:** 23 gates of the backend on both databases, 32 of the screens, all red. Six first stayed green because no test held them; each got its test, and the product was right each time.

**CI.** The two new specs are in the job "E2E main", each on its own database. That job took **42 min 37 s of 50** in run `49232914732`; the two specs add about four minutes (a guess from local times), so its limit was raised to
**60 minutes** (tech-debt 194 asks for a job of its own).

## The walk stack (`~/pl8-walk`, not in the repository)

- **Everything from before is kept.** The block "RE-CHECK OF 2026-12-14" in `WALK.txt` is byte for byte the same (compared by checksum).
- **New waves of the invented brand Oatvane:** Oat 7 USPs, personas and a full matrix, no concepts; Oat 8 a creator without a script; Oat 9 a Draft script with two hooks and two lines by hand and three gaps; Oat 10 a finished
  English script, Slovak from an AI draft with one line a person edited, Hungarian empty; Oat 11 an Irish market; Oat 12 a script with the creator and shared with the client. The texts hold numbers in digits and a short on-screen
  line. No limit and no run is seeded. **The Slovak was written by the agent and read by no speaker.**
- **`WALK.txt`, section "AI DRAFTS 2 (PL-9.2)":** the set-up in order, H1 to H13 to look at, R1 to R6 that only a real run shows, and what a real provider cannot be made to show, with where it was proven instead.
- **Pictures:** 38 in `shots-ai2`, one clean run on the pretend provider at `cee3c1ce`, no problem reported. All 38 were read line by line in the run before it; from the last run the five that changed were read (03, 11, 17, 24,
  32), the other 33 not again. Ten more, `spec-…`, show what a real provider cannot be made to show; they were read when they were taken.
- At the end: stopped, the throwaway password and the admin's two-step secret deleted, `which-ai.sh` says "fake".

## FOR THE STAGING DEPLOY (complete: from `d710c0cf`, what staging runs, to the pushed tip)

This list replaces those in `pl-9-plan.md` §16, `pl-9-1-review.md`, `pl-9-1-screens-review.md` and `pl-9-2-review.md`. It was read again in git on 2026-12-14: files added under `database/migrations`, settings read in the code,
scheduled jobs, flags and runbooks. `d710c0cf` is an ancestor of the tip; no older migration was changed. Names only, no values. **It needs a green CI run at the pushed tip first.**

### 1. Before

- [ ] CI is green at the commit that is deployed.
- [ ] A backup or snapshot of the staging database, with its name written down.
- [ ] No erasure is under way: `select count(*) from users where erasure_started_at is not null and erased_at is null` gives 0.
- [ ] The state of `php artisan migrate:status` before. It was never confirmed for the first deploy (deploy log, 2026-12-07).

### 2. Settings

| Where                 | Name                             | What it must be                                                                                |
| --------------------- | -------------------------------- | ---------------------------------------------------------------------------------------------- |
| API                   | `FRONTEND_PORTAL_URL`            | The portal's address exactly as the browser shows it. It decides who may call the portal's API |
| API                   | `PORTAL_COOKIE_DOMAIN`           | `.engine-c.com` on staging                                                                     |
| API                   | `TRUSTED_PROXIES`                | The load balancer's own addresses, **not** `*`                                                 |
| API                   | `AI_PROVIDER`                    | `fake`, `anthropic` or `off`. Without it no AI run is possible                                 |
| API                   | `AI_MODEL`                       | The model's name; only for `anthropic`                                                         |
| API, **secret**       | `AI_ANTHROPIC_API_KEY`           | Only for `anthropic`. Set by a person on the server, never sent in a chat                      |
| API                   | `AI_PRODUCTION_ROUTE_RULED`      | **Stays unset** (Q1)                                                                           |
| Portal, when building | `VITE_API_BASE_URL`              | The API's full address                                                                         |
| Portal, when building | `CATALYST_PORTAL_STORAGE_ORIGIN` | The file store's address, for the portal's security rules                                      |

Already there and used again: `CACHE_STORE` must be `database` or `redis`; `DB_QUEUE_CONNECTION` and `DB_QUEUE_TABLE` also serve the new queue `database_ai`. After a change of settings the config cache is built again.

**The file store (bucket):** its CORS rules let the portal's address read (`GET`, also in parts, for playing) and the platform's address read and upload (`PUT`). Not confirmed for staging since 2026-12-07.

### 3. Migrations, 27, in this order

All are additive and write no row. 26 create or extend tables that staging does not have yet. **One touches tables with live rows: the last.** It widens a rule on `wave_concepts`, `wave_script_hook_texts` and
`wave_script_line_texts`; every row that is there fits. The new tables also point at older ones, which are locked for a moment while that is written. Each file waits at most five seconds for a lock and then stops; it can be run again.

| Sprint | Files                                                                                                                                                                                                                                                                          |
| ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PL-7   | `2026_12_08_100200` wave_editing_settings, `100201` editing_jobs, `100202` editing_job_messages, `100203` brand_editing_kit_files, `100300` editing_ads, `100301` editing_ad_versions                                                                                          |
| PL-7   | `2026_12_09_100400` editing_rounds, `100401` editing_ad_decisions, `100402` editing_comments, `100403` parent_id on editing_comments                                                                                                                                           |
| PL-8   | `2026_12_09_100500` client_ad_batches, `100501` client_ad_batch_items, `100502` client_ad_drafts, `100503` client_ad_submissions, `100504` client audience on editing_comments, `100505` client submission on editing_ad_decisions, `100506` client feedback on editing_rounds |
| PL-8   | `2026_12_12_100600` held submission on editing_comments                                                                                                                                                                                                                        |
| PL-8X  | `2026_12_13_100700` last sending on client_ad_batches                                                                                                                                                                                                                          |
| PL-9.1 | `2026_12_13_100800` ai_limits, `100801` ai_limit_changes, `100802` ai_usage_months, `100803` ai_runs, `100804` ai_drafts                                                                                                                                                       |
| PL-9   | `2026_12_14_100900` checks on ai_drafts, `101000` concepts and scripts on the ai tables, `101001` the mark `ai` on concepts and script texts                                                                                                                                   |

**From this deploy on these 27 files are frozen.** Rehearsed up, down, up on throwaway databases only, as each chunk's review says; staging is PostgreSQL 18.4.

### 4. Workers and the scheduler

| Program                | Runbook (`production-queue-worker.md`) | Command                                                                                                                |
| ---------------------- | -------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Queue worker, exists   | §2                                     | `queue:work --memory=768 --tries=3 --max-time=3600`                                                                    |
| Erasure worker, exists | §2a                                    | `queue:work database_erasure --queue=erasure --tries=1 --timeout=3600 --max-time=3600 --memory=768`                    |
| **AI worker, NEW**     | §2b                                    | `queue:work database_ai --queue=ai --tries=1 --timeout=600 --max-time=3600 --memory=512`, one process, stop wait 650 s |
| Scheduler, exists      | §7                                     | No change. With it come `editing:uploads-sweep` (15 min), `ai:sweep` (15 min), `ai:prune` (daily)                      |

Whether the first two and the scheduler really run on staging was never read by us. Without the AI worker every AI run waits and is closed as "not started" after 15 minutes. Its supervisor file was never tried on a server.
**`php artisan queue:restart` belongs to every deploy.** A deploy while a draft is being written may end that run.

### 5. The order

1. Settings. 2. The API's code, the migrations, the caches, `queue:restart`, the new worker. 3. Then the three web apps, **all built anew**: main, admin, portal. The other way round, a new web app asks an old API for addresses it does not have.

Never on staging: the walk seeders (`walk:seed-…`) and `ai:translate-samples`.

### 6. Flags

All are **off** at the deploy. Only Pedram switches them, in this order, because each needs the ones before it.

| Flag                       | Needs                                                                                                 | What it opens                      |
| -------------------------- | ----------------------------------------------------------------------------------------------------- | ---------------------------------- |
| `member_removal_enabled`   | nothing                                                                                               | Removing a person from an agency   |
| `editing_enabled`          | `handoff_enabled`, and what that needs                                                                | PL-7, editing                      |
| `client_ad_review_enabled` | `editing_enabled` and `portal_enabled`                                                                | PL-8, the client's answers         |
| `ai_enabled`               | `strategy_enabled`, so also `waves_enabled`; scripts and translations also `creators_scripts_enabled` | PL-9. **Stays off, Pedram's word** |

Which older flags are on on staging today is not known to us; read it on the admin page first.

### 7. Checks after the deploy

**Server**

- [ ] `php artisan migrate:status`: all 27 ran.
- [ ] Every worker and the scheduler run, and started after the deploy.
- [ ] The points of 2026-12-07 that were never confirmed: the migrations of the first deploy, a database of its own, the sender's address of mails, the bucket's CORS rules, the extra allowed addresses, a platform admin, the state of the flags.

**The portal, the nine steps of `pl-8-2-review.md`** (client sign-in does not work on staging today; this deploy repairs it)

- [ ] 1. The API sees requests as `https` (tech-debt 168).
- [ ] 2. The portal's headers: `connect-src` holds only itself, the API and the file store.
- [ ] 3. A client signs in with a code. The browser holds `catalyst_portal_session` and `PORTAL-XSRF-TOKEN` for `.engine-c.com`, `Secure`, the session also `HttpOnly`; the portal sets no `XSRF-TOKEN`.
- [ ] 4. Signed in to the platform in the same browser: both stay signed in and both can save.
- [ ] 5. Signing out of the portal keeps the platform signed in.
- [ ] 6. An ad plays, its picture shows, an approved ad downloads; no security error in the browser.
- [ ] 7. No portal request goes to `/api` on the portal's own address.
- [ ] 8. The audit log and the limits on attempts show the visitor's address, not the load balancer's.
- [ ] 9. Platform and admin still sign in.
- [ ] 10. A portal call from any other address is refused (403).

Steps 6 and parts of 4 need `client_ad_review_enabled`.

**With the new flags still off**

- [ ] No "AI draft" button on USPs, matrix, concepts or scripts; the admin menu has no "AI limits".
- [ ] No editing and no ad pages where their flags are off; strategy, scripts, briefs and footage work as before.

**With editing and the client's review on**

- [ ] The mails of PL-7 and PL-8 arrive. A large ad (2 GB) uploads and plays, once in Safari too.

**AI, only if Pedram ever turns it on there** (with the pretend provider nothing is sent and nothing costs)

- [ ] Before a key: `docs/compliance/dpa-registry.md` says who accepted Anthropic's terms and when.
- [ ] Worker running, key set, `php artisan ai:check` says "worked", flag on, page loaded again, then the limits. Before a limit is set every request says "No spending limit is set yet."
- [ ] One run of each kind with INVENTED data: USPs, matrix, concepts, a script, a translation. The cost is on the limits page; mails are not held up meanwhile.
- [ ] The portal and a creator's brief show nothing of it.

### 8. Going back

With the flags off the new code changes little, so switching a flag off is the first step back. The tables may stay when the code goes back. Rolling back the last two migrations is refused by the database once a draft of a concept or
a script, or a text with the mark `ai`, exists; nothing is lost, a person decides about those rows first.

Every result goes into `docs/runbooks/deploy-log.md`, with the table "WHERE WE ARE", in the same commit.

## Not run, not read, not proven

- **No real call to Anthropic was made by the agent.** Whether concepts are usable, whether a script fits its seconds, whether a translation sounds spoken, how long a run takes and what it costs are first seen in Pedram's walk.
  Also not proven: that a real model keeps to "exactly these gaps" (D1).
- **No text in the 23 languages, and no translation, was read by a native speaker.**
- Not run here: the agency and creator walk baselines, the other specs of the main app (creator, messages, campaigns, invitations and others), the backend folders not listed, any full suite, PostgreSQL 17 and 18 (no
  migration). CI runs the first three; CI uses one PostgreSQL version.
- Not every picture of the browser specs' last runs was read again.
- Nothing of "FOR THE STAGING DEPLOY" was tried on a server.
- Read in full: the plan's rulings, `pl-9-2-review.md`, `pl-9-1-screens-review.md`. In parts: `WORKING-PROCESS.md`, `tech-debt.md`, `deploy-log.md`, `production-line-sprints.md`, `feature-flags.md`, `tenancy.md`, `production-queue-worker.md`.

**Seen, older than this stage, not changed:** the concepts page says for a moment "has no personas yet" while the personas are still loading (tech-debt 215); the grey "Add script" of a creator with three scripts has a hint with an
unfilled place for the number (tech-debt 216).

## Breaches and deviations

1. **"File tools for edits" was not kept throughout.** By small scripts: the wiring of the page components, several spec files and their repairs, the walk seeders and their test, the pl92 browser specs, the CI steps, `AiWallsTest`,
   `PortalWorld`, the last correction of a word in 24 languages, the walk's scripts and some lines of these documents. Every change was seen in a diff or a test. Merging the languages by script was allowed.
2. The break-reverts of the screens were made and undone by one script.
3. **The command guard refused two commands:** the file pattern of one would also have matched settings files; the other, a check before the push, had their name in its own text. Nothing was read.
4. Two runs (type check with lint; the last portal and admin browser specs) were moved to the background by the app when a message arrived. Each ended alone and green; nothing else ran on their databases.
5. The walk stack was rebuilt three times instead of once: a fault in my picture script, then the wrong word of `cee3c1ce`.
6. A temporary test file was made and deleted before any commit.

## Open questions

1. The route for production (Q1) and the privacy text (Q6), now with the word about the speaker, stay open and block `ai_enabled` in production.
2. The reviewer's word on "Decided here", above all points 1, 2 and 3.
3. After the walk: is three to six concepts the right number, and do the marks of T3 and T4 stand on the right texts?
