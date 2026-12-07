# PL-6X.2 review: portal Home, Files and Team, Stage 1 (backend)

Date: 2026-12-06. Branch `pl`. **Stage 2 (the screens) is NOT built.** This stage builds no screen. Read with `pl-6x-2-inventory.md` and `pl-6x-2-plan.md` (its top lists Pedram's rulings 1 to 13 of 2026-12-06). Strings in the 24 locales are **machine-written** and need a native reading. Break-reverts: `pl-6x-2-break-reverts.md`.

## Steps (one line each, in the order built)

- **0 Plan** updated for rulings 1 to 13 (`8b241992`), including the corrected PL-6X.1 plan sentence for ruling 13.
- **1 Tables** (`3df65f08`): five new tables, no existing table changed: `client_person_inviters`, `file_requests`, `brand_client_files`, `client_file_uploads`, `brand_client_activity_marks`. Schema-only, one transaction, `SET LOCAL lock_timeout '5s'` first, listed in `tests/Support/pl_migrations.txt`. Erasure rules for all five.
- **2 Team** (`21fc328d`): a client person invites a colleague (name and address; same invitation and sign-in as today); the 25-person cap; day limits per person, per brand, per agency and per address across all brands, all counted under the brand row lock (person and brand from rows; agency and address from cache counters, hit last); the agency list shows an "Added by client" mark and who invited (only for client-added people). The team list shows name, address and state to people of that brand only.
- **3 Files** (`3e6e2f41`): the Files page shows only files uploaded by the brand's own client people (ruling 1); resumable upload straight to storage (300 MB, the questionnaire's types and byte checks), download by a short link, remove by the uploader, caps (200 files, 20 GB, 3 open uploads), sweep of abandoned uploads (the existing `onboarding:sweep-uploads` was extended).
- **4 File requests** (`19353f8e`): admin and manager ask for a file with a short title (10 open, 10 new a day); the client sees open requests; an upload can answer one; the agency withdraws; a request never reopens (ruling 11); a withdraw racing a completion has exactly one winner.
- **5 Home** (`ed843d00`): `GET portal/home`: questionnaire state, the waves with what awaits an answer, the open requests, the kick-off link (https only).
- **6 News and mail** (`ce22b6b5`): three new in-app bell types for the agency (a person added by a client; client files uploaded, batched per 30 minutes; a request fulfilled); no agency mail, no push (ruling 8); the "file requested" mail with fixed text (ruling 10); the invitation mail in the new design when the flag is on; strings in 24 locales.
- **7 Proofs and gates** (`f7cb05c6` and the fix commit after it): real two-connection PostgreSQL proofs and the flag-off and brand gates (below).
- **8 Checks and records**: this file and the break-revert log.

## Races proved with two real PostgreSQL connections (`Pl6x2LockProofsTest`, PostgreSQL 16, 18 tests)

Each has a control (the same setup without the one thing that makes the race matter). Break-reverts on PostgreSQL turned each red (`BR-7.1` to `BR-7.8`, `7.5b`, `7.7b`).

1. Two people invite the same address: one lands, the other gets `team_cannot_add`; one person row, one inviter row.
2. The 25-person cap under two invitations: at 24 people one lands, one gets `team_full`; at 23 both land.
3. Removing a person while their upload completes: with the removal held, the completion waits and keeps nothing (no file row, object gone); a race gives "file exists exactly when the completion said ok"; a removal landing between the size check and the keeping keeps nothing.
4. Withdrawing a request while a file is uploaded against it: the completion waits on the request row and keeps the file unlinked with `request_closed`; in the other direction a withdraw waits for a held fulfilment and is told `request_not_open`; a race is fulfilled XOR withdrawn, the file linked exactly when fulfilled.
5. The file caps under two uploads and the bytes cap: with room for one, one lands and one gets `file_limit_reached`.
6. The invitation day limits under two requests: per brand (two different people) and per person (the same person); the limit is per person, not per brand (control).
7. A probe: the brand row is locked while an invitation is written.

## Gates (`Pl6x2GatesTest`, SQLite and PostgreSQL 16)

- **g1** Found from the router, not a hand list: every route that reaches a new controller (11 portal, 3 agency) refuses with the flag off (portal: one fixed body); nothing written; with the flag on the index routes answer.
- **g2** A brand that uses none of this: `me`, `questionnaire`, `questionnaire/comments`, `waves` and the agency Client access list are byte-identical with the flag on and off. **This found a real difference:** with the flag on, every row of the Client access list carried `added_by_client: false`. Fixed: only a client-added person carries `added_by_client` and `invited_by`; absence means not client-added (Stage 2 must read it that way).
- **g3** A brand archived: its client people are refused (401 or 404) on every new route, no row is lost, restoring loses nothing, and a hard delete is stopped by the database (`restrict`, like every brand table).
- Walk baselines: not touched (no screen was built; no baseline file changed).

## Erasure (Delete person, and a brand)

Inviter deleted: the "Added by client" mark stays, no inviter. Invitee deleted: the mark goes with them. Uploader deleted: the file and its **name** stay; the uploader is removed ("a former client contact"; ruling 13). A brand is archived, never removed: the new tables keep their rows (g3).

## Plan changes while building, and why

- No `note` column on `file_requests` (ruling 10: the mail carries no wording).
- `GET portal/me` is **unchanged** (the plan added `features.client_onboarding`); Home carries what the shell needs. No factories were added.
- Audit action values were named `client_team.person_added` and `client_file.uploaded` (the plan's names differed); the three new notification types are in-app only.
- `added_by_client` appears only on client-added rows (see g2), not as `false` elsewhere.
- Test support `FileFootageStorage` is no longer `final` (a proof subclasses it to land a removal at an exact moment).

## Checks run (this stage)

- Pest, SQLite, one folder at a time: Portal 344 passed (2 skipped), Brands 93, Agencies 335 (1 skipped), Notifications 378, Strategy 847 (44 skipped), Waves 205 (3 skipped), Audit 50, Erasure 341 (1 skipped), Console 94, TestHelpers 146, Unit 223, LockProofs 54 skipped (PostgreSQL only by design). The Pl6x2 folder was re-run after the last fixes: 64 passed on SQLite and on PostgreSQL 16.
- Pest, PostgreSQL 16 (`pl6x2a_test`), the same folders: Portal 345 passed after fixing one PostgreSQL-only defect in `g3` (a failed statement aborts the surrounding transaction on PostgreSQL; the proof now wraps it in a savepoint), Brands 93, Agencies 336, Notifications 378, Strategy 889 (2 skipped), Console 94, Waves 208, TestHelpers 146, Audit 50, Erasure 342, LockProofs 54, Unit 223.
- Vitest (2 workers): `apps/main` composables, architecture and i18n: 1374 passed; `apps/admin`: 754; `packages/api-client`: 249. `vue-tsc` and `tsc` clean.
- Pint clean; Larastan clean (it first reported 30 errors, all mine, fixed at the cause).

## Not run / not read / not proven

- **Not run:** PostgreSQL 17 for the PL-6X.2 tables and proofs (PG16 only); the Playwright and walk suites (no screen exists); the full backend suite in one run (by rule, folders only).
- **Not proven across processes:** the agency-per-day and address-per-day invitation counters live in the cache; the two child processes of a proof do not share a cache, so only the limits counted from rows under the brand lock are proven.
- **The 200-file and 20 GB caps** are proven with lowered values through the same code path (two rows instead of two hundred; 1500 bytes instead of 20 GB), not at full size.
- **Known and untouched:** `QuestionnaireFiles` has the same "discard inside the transaction" pattern that `ClientFiles` avoids (not changed in this chunk).
- Machine-written strings need a native reading. The mail and bell strings were not read by a person.

## For the privacy text

- The team list shows colleagues' names **and e-mail addresses** to each other (ruling 5).
- File names of client uploads are kept on erasure (ruling 13).

---

# Stage 2 (screens): record, written as each part is committed

Date: 2026-12-07. Start state found: branch `pl`, tip `2693fc47`, clean tree (state a). Nothing pushed. Strings in the 24 locales are machine-written.

## Part 0: left from Stage 1 and PL-6X.1

### 0.1 Migration rehearsal and PostgreSQL 17 proofs

`tests/Support/pl_migration_rehearsal.php`, on an empty database each, clean environment, `pl_migrations.txt`:

| Server                                    | Database          | Result                                                                                                                                                     |
| ----------------------------------------- | ----------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PostgreSQL 16 (`pl6x1-pgtest`, port 5442) | `pl6x2reh16_test` | up, down, up all ran in their own transaction; schema fingerprint `bfc0fe5e49eb289e4fcd584d304cf45e` (2985 schema facts) after the first and the second up |
| PostgreSQL 17 (`pl6x1-pg17`, port 5443)   | `pl6x2reh17_test` | the same; fingerprint `bfc0fe5e49eb289e4fcd584d304cf45e` (2985 schema facts), identical to 16                                                              |

Time per migration, 16: up 5.6 to 10.9 ms on the first up, 5.6 to 13.7 ms on the second; down 2.7 to 3.2 ms. On 17: up 5.3 to 10.8 ms, down 2.5 to 6.4 ms. Locks held by the migration's own transaction just before it committed (relation locks of its own backend; identical on both servers):

- up: ACCESS EXCLUSIVE and the lesser locks on the new table itself; SHARE ROW EXCLUSIVE (the foreign-key lock) on the parents: `100000` agencies, brands, client_people; `100001` agencies, brands, users; `100002` agencies, brands, client_people, brand_files, file_requests; `100003` agencies, brands, client_people, file_requests; `100004` brands, users. No existing table is altered.
- down: ACCESS EXCLUSIVE on the table's foreign-key parents (the constraint is dropped with the table), a few milliseconds each. `down()` destroys the rows of its own table (stated in each docblock).

`Pl6x2LockProofsTest` and the whole `tests/Feature/Modules/Portal/Pl6x2` folder on PostgreSQL 17 (`pl6x2a_test`, port 5443, serial, one run): **82 passed (1811 assertions)**, 257 s (the Pl6x2 folder 64 tests, the lock proofs 18).

### 0.2 Cache store for the invitation limits

Written in `production-line-sprints.md` (merge checklist, PL-6X.2 Stage 1): `CACHE_STORE` must be a shared store on staging and production; with a per-process store (`array`, or `file` on more than one server) the agency-per-day and address-per-day limits are counted by each process alone. The person and brand limits are counted from rows and hold with any store.

### 0.3 Voice in the footage review

`FootageReviewDialog.vue`: a voice take is now a compact audio row (microphone, the word "Voice", the length once the browser has read the start of the file, Play; after Play the audio control sits in the row). The video keeps its 16:9 frame. The dialog's fixed size, the per-file Approve and Ask to re-film are unchanged. The server stores no length for a take, so the length shows only after Play (no new string; the lane word and "Play" already existed). Test: `FootageReviewDialog.spec.ts` (22 passed). Break-revert: the voice branch forced off turned 2 tests red (the new one and the PL-6X.1 A1 one); restored, green.

### 0.4 Staging seed

`staging:seed-onboarding` now also builds, on "Portal Brand": one person added by a client (the second, active client person invites a colleague through the team service), two client files (one of them uploaded for a request), one open and one fulfilled file request, all through the product's own services (no Faker). `staging:clean-onboarding` now also removes the store objects of client files and open client uploads (the rows already went with the agency). Test: `StagingOnboardingSeedTest` (5 passed, SQLite): counts, the inviter row, the request states, the store empty after the clean. Break-reverts: the cleaner without the two new key sources turned the "store holds nothing" assertion red; the seed without the new call turned the new counts red.

### Stage 2, Part 2A record (screens, first half)

Built behind `client_onboarding_enabled`: portal top bar (Home, Strategy & scripts, Files, Team; flag off = today's bar), Home "what needs you" + kick-off link, Team page, questionnaire leftovers, agency "Added by client" badge with the inviter's name ("a former client contact" when the inviter is gone). The portal learns the flag from an `X-Portal-Features: onboarding` header on the existing waves read (no new request with the flag off; body byte-identical, test g2b).

Break-reverts done (red, then green): g2b header gate; brand wall on Team list; agency badge gate (flag-off markup) and badge render; portal gates from earlier in the part. Checks: portal Vitest 149 passed, agency brands + i18n + architecture Vitest green after the key-count update (40 to 43), vue-tsc and ESLint 0 on portal and main, Pest `Portal/Pl6x2` 65 passed on sqlite.

Not done in 2A: the invitation mail (P01) was NOT checked in the mail catcher at desktop and phone width (needs the Part 3 stack). Figma frames were NOT read; the screens follow the plan text. Not run: Pest on PG16 for this part. Strings in 24 locales are machine-written.

Parts 2B, 3 and 4 were NOT started.

### Stage 2, Part 2B record (Files and file requests; commit `5d9b8081`)

Built behind `client_onboarding_enabled`. Portal: a `Files` tab (after Strategy & scripts, before Team), `FilesPage.vue` (open requests on top with "Upload for this request"; "Upload files" with the types, 300 MB and "Keep this page open while uploading"; progress per upload, Retry, Cancel; the list with name, size, uploader or "a former client contact", date; Download in the same tab; Remove for the uploader, asked first), Home shows each open request as an item that opens Files with that request chosen. **One uploader, not three:** `upload.ts` now has `uploadWith(memory, backend, file, ...)`; the questionnaire and the Files page each hand it their four calls (`filesApi.ts` for Files). Resume works as before (a remembered upload of the same name and size is asked which parts the store holds). Agency: `BrandFileRequestsPanel.vue` inside the Client files card (zero-or-one `v-for` on `features.client_onboarding`): "Request a file" (short title, 120 characters) for admin and manager, the list with Open / Fulfilled (with the file name and who sent it) / Withdrawn, Withdraw on open ones; staff see the list only. The three agency bell rows already go to the brand page (`brand_ulid` is in each row): pinned by `clientTeamFilesDestination.spec.ts`.

Strings: 21 portal keys and 21 agency keys in 24 locales, **machine-written** (no native reader yet); a new `fileRequestsKeys.spec.ts` pins keys, placeholders, no plural pipes and no English copy (Dutch "Open" is the same word, listed by hand).

Checks (clean shell): Vitest `apps/portal` unit 168 passed (17 files; 2 workers); `apps/main` brands 136, notifications 479, core/i18n 352 passed; vue-tsc and ESLint 0 on portal and main; Prettier clean on portal. Pest, SQLite in memory: `Pl6x2RequestsTest` + `Pl6x2FilesTest` 30 passed.

Break-reverts (red, then restored and green):

- Role gate on Request a file: UI `v-if="canManage"` made `true` (2 places): `role gate` test red. API: `ClientAccessPolicy::manage` made `return true`: `Pl6x2RequestsTest` "roles" red (staff got 201 instead of 403).
- Brand wall on Files: the brand condition removed from the visible-files query (outer `where('brand_id')` AND the one in the sent-by-the-brand sub-query): "another brand's person sees none of it" red. **Honest note:** removing only the outer `where('brand_id')` stayed green, because the sub-queries already carry the brand; the wall has two layers.
- Upload refusals: the 300 MB check removed from `precheck` and the `too_many_open_uploads` mapping removed: both new tests red. Flag-off node on the agency page (`[1]` instead of `[]`): red.

### Stage 2, Part 2A remainder record

Break-reverts of 2A (red, then green): `Next: <name>` replaced by the generic label (red: heading/Next test); Thanks "Go to portal home" wired to the wrong event (red: Thanks test); the Edit button on Check your answers made a no-op (red: Check your answers test). The brand wall on Home: removing the brand from `openFor` (open requests) turned `Pl6x2HomeTest` "open file requests of THEIR brand only" red. **Not red:** removing the brand condition from the wave lookup in `PortalHomeController` alone stayed green (the wave list already comes brand-scoped from the view; that line is a second layer, not the only one). Pest on **PostgreSQL 16** (`pl6x2a_test`, port 5442, serial, clean shell): `tests/Feature/Modules/Portal` (includes `Pl6x2`) **347 passed (9156 assertions)**, 691 s; `tests/Feature/Modules/Brands` **93 passed (402 assertions)**.

### Stage 2, Part 3 record (walk stack, frames, browser pass, Playwright `pl6x2`)

**Walk stack.** `/Users/pedram/pl6x2-walk` (env.sh, run.sh, start.sh, stop.sh, code.sh, shoot scripts, `logs/pids.txt`, `files/`), database `pl6x2_walk` on the throwaway Postgres container `pl6x1-pg` (5441), bucket `pl6x2-media` on `pl6x1-minio` (9210), mail catcher `pl6x1-mailpit` (SMTP 1125, web 8125). Built as: `migrate:fresh`, `walk:seed-pl6x2` (password given as the argument, not stored), then the six flags on in that database only. `php artisan media:check-store` printed "The object store takes uploads." The walk seeders failed when the flags were on before seeding (tech-debt 128): the order is migrate, seed, flags. The earlier pl6x1 stack was stopped by its recorded pids; the new servers are started by `start.sh` (each in its own session, pids recorded). Addresses: API 8000, main 5173, admin 5174, portal 5175, catcher 8125.

**Frames.** Read as pictures with `get_screenshot` at 1600 (P05, P08, P09, P01); the structure of every frame had been read with `get_design_context` in the inventory. Written up in `pl-6x-2-design-differences.md`. Not measured: sizes and colours were compared by eye. Fixed from the comparison: Home, Files and Team share one page width; the "Your first step" text in the invitation mail is a panel (test and break-revert: with the panel removed `Pl6x2NewsAndMailTest` went 1 failed, 8 passed; restored 9 passed, sqlite).

**Browser pass** (Chromium through Playwright, real servers; widths 1600 and 390; every picture below was read, the ones at the end were not):

- Read: portal Home, Files, Team (Anna, Bolt Food) at 1600 and 390; Home, Team, Files (Dora, Bolt Snacks: one colleague "Invited", no kick-off item, no files) at 1600; Thanks and Home (Ines) at 1600; questionnaire "Goals" and "Brand voice" at 1600, "Brand voice" and "Your business" at 390; the agency brand page of Bolt Food and Bolt Snacks at 1600 (requests, "Added by client / Invited by", answers section, kick-off field); the agency answers page, first screen at 1600; Emil's brief (video and voice on one block, Hana's and Filip's review dialogs); the invitation mail (with and without the first step), and the "file requested" mail at 1000 and 390 px wide.
- **Not read:** "Check your answers" at 1600 and 390 and the full agency answers page as whole-page pictures were too tall to read (only their layout was seen: a rail and sections with "Edit" buttons and a submit button at the end); the comment thread was not opened in a browser; the voice row in the review (tech-debt 127); the agency pages at 390 (they scroll sideways, as before, tech-debt 123, the portal and the mails do not).
- Sideways scroll measured by script: none on any portal screen or mail at 390.

**Playwright `pl6x2`** (`apps/portal/playwright.pl6x2.config.ts`, `playwright/pl6x2/`; CI step after pl6x1 in `e2e-portal`, with its own database `pl6x2_e2e`): run alone on `pl6x2_e2e` (Postgres 5441, MinIO bucket `pl6x2-media`): **9 passed (39 s)** (top bar on and off; Home's items; invite a colleague and the mail in the catcher; the badge on the agency side; upload, download, remove; a broken part and the resume; request answered; request withdrawn; another brand reaches nothing; no sideways scroll at 390). First run on an unmigrated database failed (the health URL answers 500 until the schema exists; the CI step migrates first, as pl6x1's does). Break-revert: with the Files and Team tabs always shown the first test went red; restored, 9 passed. Pictures of the run were read for: top bar off, Files, Team, Home, Files after a fulfilled request, the agency page with the badge. Not read: the 390 pictures of this run (the same pages were read from the walk stack), top bar on.

### Stage 2, Part 4 record (the checks, on 2026-12-07, tip before this commit `f097f1ab`)

Vitest (`VITEST_MAX_WORKERS=2`, one folder at a time): main `modules/brands` 136, `strategy` 560, `creators` 592, `notifications` 479, `settings` 4, `core/i18n` 352, `src/composables` 54, `tests/unit/architecture` 992; apps/admin 754; packages/api-client 249; packages/client-view 72; apps/portal 168 (17 files); every run exit 0. The brands, strategy and creators runs print jsdom "AggregateError" network noise (a request to a closed port) and still exit 0; it was there before.

Pest, one folder at a time, foreground, clean environment, PHP memory 1 GB. Label for each: sqlite = in-memory (phpunit.xml); PG16 = PostgreSQL 16 database `pl6x2a_test` on 5442.

| Folder                         | sqlite                                                                                                                                                                                                                             | PostgreSQL 16         |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------- |
| Portal                         | 349 passed, 2 skipped                                                                                                                                                                                                              | 351 passed            |
| Brands (Unit + Feature)        | 110 passed                                                                                                                                                                                                                         | 110 passed            |
| Agencies                       | 335 passed, 1 skipped                                                                                                                                                                                                              | 336 passed            |
| Notifications (Unit + Feature) | 395 passed                                                                                                                                                                                                                         | 395 passed            |
| Strategy (Unit + Feature)      | first run **1 failed** (`Pl25WalkSeedersTest` N6: my PL-6X.2 clean-up seeder was not in the list of clean-ups that touch only their own rows); listed with its reason, then the test alone 6 passed; folder 850 passed, 44 skipped | 893 passed, 2 skipped |
| Console                        | 94 passed                                                                                                                                                                                                                          | 94 passed             |
| TestHelpers (Unit + Feature)   | 151 passed                                                                                                                                                                                                                         | 151 passed            |
| Erasure                        | 341 passed, 1 skipped                                                                                                                                                                                                              | 342 passed            |
| LockProofs                     | 54 skipped (PostgreSQL only)                                                                                                                                                                                                       | 54 passed             |
| tests/Unit                     | 223 passed                                                                                                                                                                                                                         | 223 passed            |

The Strategy folder on sqlite was not run again whole after the one-line fix to the test's list: only that test file was run again (6 passed). The PostgreSQL 16 Strategy run came after the fix and passed whole. The red was seen before the fix and the green after it.

Static: Pint whole project passed; Larastan whole project: first run 2 errors in the new seeder test (`property.nonObject`), fixed by reading the two columns with `value()` instead of an object, then **No errors**; vue-tsc main, admin and portal exit 0; ESLint (`pnpm lint:frontend`: main, admin, packages) exit 0 with 14 existing warnings (`vue/one-component-per-file`) and portal ESLint exit 0; Prettier `--check .` exit 0.

Walks, run alone and unsandboxed on this machine: agency **126 of 126 identical**; creator **150 targets identical** to its baseline. **Corrected on 2026-12-07 (B1):** the baseline file `walk-linux-baselines/creator.json` holds **146** targets; the run counts **150** because it also records the 4 targets of `creator.assignment.brief` (dark and light, desktop and mobile), which are listed in `new-routes.mjs` and skipped by the compare. The earlier sentence "the count in the baseline file is 150" was wrong: 150 was the count of the run's own output file. See B1 below.

Not run: full suites in one go (rule 4.1); anything on CI (not pushed); Playwright specs of earlier chunks (pl6x1 and before) were not re-run in this stage; the migration rehearsal was done in Part 0.

# Stage 3: walk fixes, close-out (2026-12-07)

Start state: branch `pl`, tip `9494da73` after the Stage 2 records; nothing pushed. Strings are machine-written in all 24 locales (said once, here).

## The walk of 2026-12-07

Pedram walked the stack (23 steps); all 23 passed. He gave four rulings and asked for six fixes. Nothing was pushed before this stage's end.

## Pedram's rulings

- **A1** Home wave task: "Approve <n> items in <wave name>" (singular and plural), no sub-line, button "Review". Seen in a browser at 1600 and 390 px. Break-revert: 2 red.
- **A2** Files titles: "Requested by your agency" (with "Your agency is waiting for these files."), "Send other files" (with "Anything else you want your agency to have."), "Sent files"; no open request, no request box. Seen at 1600 and 390 px. Break-revert: 1 red.
- **A3** Optional note "Add a note for your agency": 500 characters, counted, trimmed, plain text; one note stored on each file when several are chosen; shown on the portal Files list and in the agency Client files beside the uploader; one nullable column (`brand_client_files.note`); the note stays on uploader erasure; never in a mail, a bell text, an audit row or a log. Break-reverts (Pest, component): 8 red in total, each restored green. **Found by the matrix, not by a new test:** it broke two older gates (the portal controller named an input `note`, which `PortalGatesTest` G3 forbids; the agency list read the onboarding flag on a normal route, which `QuestionnaireGatesTest` forbids). Fixed in `4fa15823` (input `client_note`; the note is looked up only for files sent by a client person, and the flag is read only then). **Known property:** with the flag switched off after clients used it, the agency does not see notes of existing files (the flag check stays); a brand with no client files makes no query and reads no flag.
- **A4** Several files per request: fulfilled on the first kept file, one bell notification; a fulfilled request still takes "Add another file" for 14 days unless withdrawn; a withdrawn request takes nothing, and a file completing after the withdrawal is kept unlinked; the agency row lists all files. Two-connection proofs on PostgreSQL 16 (`Pl6x2LockProofsTest`, 22 passed). Break-reverts: 9 red on sqlite and PostgreSQL, restored green.

## Fixes B1 to B6

- **B1 (146 or 150).** The baseline file holds **146** targets (`meta.targets` 146, platform linux; one commit, `753e9467`, recorded from `main` at `09169b5a`). A run on the `pl` tip gives **150**: the same 146 ids plus the 4 ids of `creator.assignment.brief`, a route added by PL-6.2 (`d988287e`) and listed in `apps/main/tools/walk/new-routes.mjs`; `compare()` skips listed ids and prints the run's count. CI run `47710832367`, job "Walks (creator 146, Linux)", printed "creator: 150 targets" and "COMPARE OK: 150 targets identical to creator.json". So the records were right to say 146 for the baseline, and the Stage 2 sentence "150 in the baseline file" was wrong (corrected above). No baseline changed.
- **B2 (row 127 closed).** Filip, who submits, now has a voice take beside his first video before the submit (submitted footage refuses new clips). One block, lanes video and voice, both "uploaded". Seen in a browser at 1600 px (review dialog: Hook A shows Video and Voice, each with Approve / Ask to re-film / Download; "0 of 3 approved"); at 390 px only the top of the dialog was in the picture, the voice row there is from page text. Break-revert: 3 red.
- **B3 (row 128 closed).** `Pl6x2WalkSeeder` switches the flags off before the chain and on at the end, so it runs with the flags already on (`Pl6x2WalkSeederTest`, database Pennant store). Break-revert: removing the switch-off gives red ("Invite this creator again from the campaign first"). **Not proven:** the closing switch-on; removing it stays green because earlier seeders leave the flags on.
- **B4.** `walk:seed-pl6x2 --addresses=` writes the sign-in table from the database: every walk person with role and type, every client person with the brand's portal link (Ines included), brands with a portal and nobody ("(nobody yet) Quiet Brand"); no password. Break-reverts: 2 red.
- **B5.** Opened in a real browser: the comment thread on a question (client at 1600 and 390; agency side, Anna's comment, the agency reply, the client sees "Ada Admin"), "Check your answers" (all 8 sections at 1600 and 390) and the agency answers page (8 sections at 1600, scrolled; 390 scrolled too). At 1600 the agency answers section 03 and the last questions of "Brand voice" were only partly in the pictures. **Finding:** at 390 in a fresh browser the agency app's navigation drawer is open and the content is about 100 px wide; it scrolls sideways. It also does this on the untouched Brand page: shell behaviour from before this sprint (tech-debt row 130).
- **B6.** The staging seed adds a file with a note (`logo-notes.pdf`) and a request "Brand photos" answered by two files; `staging:clean-onboarding` removes them. Test expects 5 client files, 1 open and 2 fulfilled requests, 3 linked files, 1 note. Break-revert: 1 red.

## Runs (clean shell each; database named)

Playwright `pl6x2`, run alone, database `pl6x2_e2e` (PostgreSQL 16, 5441; MinIO bucket `pl6x2-media`; mail catcher 8125): **13 passed** (46 s), run again after the `client_note` change. The new tests cover the task title, section titles, a note stored and shown on both sides with the 500-character limit, two files for one request, and "Add another file" on a fulfilled request. The spec's own break-revert was not run; the component and Pest break-reverts cover the same code. In the spec's picture `files-add-another-1600` only the top of the page shows, so the added file there was asserted by the test, not seen.

Vitest (2 workers, by folder), all green: main brands 13 files / 137 tests; strategy 47 / 560; creators 33 / 592; notifications 21 / 479; settings 1 / 4; core/i18n 19 / 375; composables 6 / 54; architecture 79 / 992; admin 70 / 754; api-client 11 / 249; client-view 5 / 72; portal 17 / 198.

Pest, one folder at a time, `php -d memory_limit=1G`:

| Folder        | sqlite (`:memory:`)          | PostgreSQL 16 (`pl6x2a_test`, 5442) |
| ------------- | ---------------------------- | ----------------------------------- |
| Portal        | 365 passed, 2 skipped        | 367 passed                          |
| Brands        | 93 passed                    | 93 passed                           |
| Agencies      | 335 passed, 1 skipped        | 336 passed                          |
| Notifications | 378 passed                   | 378 passed                          |
| Strategy      | 848 passed, 44 skipped       | 890 passed, 2 skipped               |
| Console       | 94 passed                    | 94 passed                           |
| TestHelpers   | 146 passed                   | 146 passed                          |
| Erasure       | 341 passed, 1 skipped        | 342 passed                          |
| LockProofs    | 58 skipped (PostgreSQL only) | 58 passed                           |
| tests/Unit    | 223 passed                   | 223 passed                          |

PostgreSQL 17 (`pl6x2reh17_test`, 5443): the `Pl6x2` folder 85 passed (2089 assertions); `Pl6x2LockProofsTest` 22 passed. Note: the sqlite Agencies and Notifications runs came before `4fa15823` and were not repeated on sqlite; both passed on PostgreSQL 16 after it.

Static: Pint whole project passed. Larastan whole project: first run found 15 errors (a read of `note` on an untyped row in `ClientFiles.php`, and untyped rows and `getContent()` in three of this stage's tests); fixed with types and casts in `6c7f38cf`, then **No errors**; the touched tests re-ran green (7, 10 and 5 passed). vue-tsc main, admin and portal exit 0. ESLint (`pnpm lint`, whole project) exit 0 and portal ESLint exit 0. Prettier `--check .` exit 0.

Migration rehearsal (the two new ones, `2026_12_08_100000` and `100001`; whole list up, down, up; clean env): PostgreSQL 16 (`pl6x2reh16_test`): fingerprint `52b7d38f4a07775be69e038b2e128287` (2985 facts) after both ups; 100000: up 2.6 ms, down 2.7 ms, ACCESS EXCLUSIVE on `brand_client_files` only; 100001: up 3.3 ms, down 4.3 ms, ACCESS EXCLUSIVE and SHARE on `brand_client_files`. PostgreSQL 17 (`pl6x2reh17_test`): same fingerprint; 100000 up 2.6 / down 2.5 ms; 100001 up 3.2 / down 3.6 ms; same locks.

## Not run / not read / not proven

- No full suite was run in one go; no Playwright spec of earlier chunks was re-run.
- Walks (agency and creator) were not re-recorded in this stage; with the flag off no page gains a node, which the flag-off tests cover.
- Not seen in a browser: the agency drawer at 390 (seen, broken, pre-existing), the footage dialog's voice row at 390, the agency answers page section 03 at 1600 in full, the file added by "Add another file" (asserted only). `/dashboard` at 390 gave a blank shot; not investigated.
- Not proven: the closing flag switch in the walk seeder; a real phone, a real mailbox, a real bucket, Safari and Firefox; native reading of the 24 locales.
