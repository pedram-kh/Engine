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
