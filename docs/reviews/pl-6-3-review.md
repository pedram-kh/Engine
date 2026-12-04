# PL-6.3 review: footage upload and review, Stage 1 (backend)

Date: 2026-12-04. Branch `pl`. Stage 2 (web and app) is NOT part of this stage and is not built. Read with `pl-6-3-inventory.md`, `pl-6-3-plan.md` (its top section lists what changed), `pl-6-3-break-reverts.md` and `pl-6-3-migration-rehearsal.md`.

## S-steps (one line each)

- **S1** Four migrations (`footage_submissions`, `footage_slots`, `footage_clips`, and a widened CHECK on `handoff_brief_reminders`), three models, `FootageLimits` (2 GiB, 16 MiB parts, link lifetimes, 7-day idle, 30-minute stuck); rehearsed up, down, up on PostgreSQL 16 and 17.
- **S2** B-roll gets a stable `ref` on new brief versions with the flag on; `FootageSlots::reconcile` makes and reconciles slots (new open, removed hidden with the clip kept, changed keep their clip, approved-and-changed goes back to "to review"); a clip uploaded against a position code is adopted by the shot now at that line and code.
- **S3** The storage seam `FootageStorage` with the real S3 multipart client (`S3FootageStorage`), an in-memory fake and a file-backed fake for the tests, and a MinIO contract test (local only).
- **S4** Creator routes (`footage` page, start, part links, resume, complete, abort, "what I actually said", submit) with the three-step complete (A: lock and mark; B: outside any transaction, store parts, size and bytes checked; C: commit, supersede, delete the old object after the commit), and the ISO-BMFF sniffer (MP4 and MOV by bytes).
- **S5** Submit and re-submit, the board card move to Submitted, decline refused once footage is submitted (`brief.footage_submitted`), and the old draft form closed for a wave creator with the flag on (`assignment.draft_not_for_wave`, Q4).
- **S6** Agency review routes (`footage`, play, download, approve, re-film with a required note), the `reviewFootage` ability (admin, manager, staff; send-brief abilities unchanged), the derived "Footage approved".
- **S7** `handoff:footage-sweep` every 15 minutes (abandoned and never-started uploads, stuck finishes, purge of replaced and aborted objects), "date passed" for film-by and upload-by only while footage is not submitted (once each, claim rows), the creator notification `handoff.footage_creator`, audit actions with erasure decisions in the same commit, erasure rules (footage kept; file names and "what I said" scrubbed).
- **S8** Gates G1 to G7 with tests, lock proofs on PostgreSQL (four RACE proofs and five HOLD proofs), break-reverts (`pl-6-3-break-reverts.md`).
- **S9** Carry-over row 109 (API part): the campaign Messages tab row of a not-told applicant shows the last message of her direct conversation. Seeders `Pl63WalkSeeder` and `Pl63WalkCleanupSeeder` with three real small videos.

## Rulings built as written

Q1 (no background upload; resume from the last finished part, no assumption of transcoded input), Q2 (Send update with clips present: nothing refused, nothing deleted), Q3 (footage kept on erasure, **Pedram's ruling of 2026-12-04**), Q4 (old draft route closed for a wave creator), the review ability, B-roll refs, decline refused after submit, reminder kinds with a new migration (NOT VALID, then VALIDATE), "replace" correct with or without bucket versioning, and the "not built" list (Browse files, orientation and format checks, "48 hours", "re-films left", take history, back-translation, send or preview as client) is not built. Nothing was found that could not be built as written, so I did not stop at any step.

## Merge checklist

1. **Footage retention period: OPEN POINT FOR JORDAN.** There is no deletion rule for kept footage. Tech-debt row 113.
2. **Draft privacy line for Jordan** (Pedram's ruling of 2026-12-04, footage is kept on erasure): _"Videos you upload for a campaign stay with the agency that asked for them, even after you delete your account. When you delete your account we remove your name, the file names of your videos and anything you wrote about them. [How long the videos are kept: to be decided.]"_
3. **Scheduler: `handoff:footage-sweep` is a NEW scheduled entry (the tenth in `bootstrap/app.php`; my earlier note called it the fifth of the PL entries, which I could not confirm by counting)**. The scheduler must be running; without the scheduler abandoned uploads and replaced objects pile up as invisible objects. Every 15 minutes, `withoutOverlapping`. `--dry-run` exists.
4. **Versioned bucket (question for the colleague, C5).** "Replace" deletes the old object after the new one finished. If the media bucket is versioned, a deleted 2 GB object stays as a hidden old version: the colleague's noncurrent-version expiry rule cleans it. The code does not purge versions.
5. **The colleague's list, C1 to C5 (from the inventory), none of it checked by me (no AWS access):** C1 CORS for the web origins (`GET`, `HEAD`, `PUT`, expose `ETag`); C2 CORS for the app origins `capacitor://localhost` and `https://localhost` (`PUT`, expose `ETag`); C3 lifecycle: abort incomplete multipart uploads after 14 days (our sweeper does it at 7); C4 IAM of the API role: `PutObject`, `AbortMultipartUpload`, `ListMultipartUploadParts`, `GetObject`, `DeleteObject`; C5 is the bucket versioned.
6. Env: the footage storage uses the existing `media` disk; no new variable.
7. Migrations: four, in order; the fourth changes an existing table (`handoff_brief_reminders`), see the rehearsal for the locks.
8. Notification copy is English in 23 languages (row 114).

## PROD-DATA RISK

**LOW.** Three of the four migrations create new tables. The fourth widens a CHECK on an existing table (`handoff_brief_reminders`): every old value is still allowed, so no row can fail it; production rows were not read, the table may hold some. It holds an ACCESS EXCLUSIVE lock through the validate (milliseconds on a small table; row 117). Nothing writes data in a migration. The routes are behind the hand-off flag; a normal campaign makes no query to a footage table and no Pennant read (proven by test).

## Honest notes

- **The first break-revert pass found six gates and every lock proof without teeth.** What was found, and what was done, is in `pl-6-3-break-reverts.md`. The four RACE proofs are not sensitive on their own; the HOLD proofs are the proof (row 115).
- **The old draft finding was corrected.** My inventory said the old draft route was wholly open for a wave creator; in fact `init media`, `complete media` and `submit draft` were reachable through three different checks. All three are closed now.
- **The controller's `Gate::authorize('reviewFootage')` cannot be reached alone by any request** (tenancy refuses a person without a role earlier): second layer, proven through the ability itself.
- **The client-person case was not exercised through a portal session on these routes.** The portal guard is separate; these routes sit behind the agency guard. Tested: signed out, another agency's admin, a creator, an unrelated user, and a member whose invitation was never accepted.
- **The MinIO contract test ran locally only** (two tests, passed on `pl63-minio`); CI has no MinIO, so CI runs the logic against the in-memory store only (row 116).
- **Slots are made lazily** at the creator's first look, and reconciled at Send update only when a submission exists.
- **The agency's "not submitted by the date" alert reuses the existing `agency_alert` type.**
- **Guard tests I had not run were red on the first full run, and are fixed:** a helper name clash (`told()`) that made the whole Strategy folder a fatal error, the Pl25 cleanup-seeder guard, the notification counts in the web preferences and push-column specs (16 to 17 toggleable, +6 rows). These are the places where CI went red three times before; the extra folders in the rule found them.
- **Pest `Strategy` folder, first full run on SQLite: one failed (the Pl25 guard); then fixed and the whole folder re-run: green.** The first PostgreSQL pass of that folder ran while I was editing code for Larastan; the affected folders were re-run on PostgreSQL after the last edit (Footage, the lock proofs, Messaging roll-up).
- **The agency walk failure was neither the product nor the walk's mock; it was a time bomb in the walk tool, and it fails on every commit since 2026-12-04 07:31:23 UTC.** `walk.mjs --set agency` replaced the global `Date` of the node process with the frozen day 2026-11-09 11:00 UTC. Playwright reads that same `Date.now()` when it sets the page clock (`clock.setFixedTime`) and the page works out how long ago that was; once the frozen day is more than 2^31 ms (24 d 20 h 31 min) in the past, no timer in the page ever fires. `untilStable` (a `setTimeout` loop) then never returns and the open takes 120 s. Proof: the same hang on `d7b45a25` (Mac and Linux Docker), the CI pass at 05:54 UTC and fail at 08:16 UTC on the same day, and a node-only probe (frozen 24 days back: timer fires; 25 days back: never). Fix: only the mock fixtures read the frozen day (`walkNow` / `walkDate`), the global `Date` is real; fixture output is byte-identical (checked); pinned by `tests/unit/architecture/walk-clock.spec.ts` and break-reverted (old global freeze back: red). Baselines not re-recorded, allow-list not widened.
- **The first CI run (`47296100473`, tip `576a7444`) was red, on folders and files I had not run:** (1) `NoVacuousNegationsTest` caught my own vacuous negation (above); (2) the web spec `historyReasons.spec.ts` needs a written reason for the new board event `wave_creator.footage_submitted` (mapping and English text added in all 24 locales, English as placeholder); (3) the agency walk job timed out opening `/` three times (`opening / took longer than 120 s`); it passed on the previous tip, so it is either a flake or a real effect of this push, see the CI section.
- Test copy of the walk videos was made with ffmpeg inside a throwaway container, see `database/seeders/walk-media/README.md`.

## Not run, not read, not proven

- **Not run:** a real bucket (versioning, lifecycle, CORS) and a real browser or phone upload (Stage 2 and the colleague); the web and the app (Stage 2); the Playwright suites; the `tests/Feature/Modules/Media` folder does not exist.
- **Not read:** any `.env` file or value; production data; the databases `catalyst` and `catalyst_demo` (never touched); the live bucket.
- **Not proven:** timing of the 2 GB upload on a phone; transcoded-versus-original behaviour of the picker (Stage 2); the client-person session on the footage routes (above); noncurrent-version cleanup (colleague).
