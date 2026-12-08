# PL-7.2 — break-reverts (Stage 1)

Each gate below was broken in the working tree by an exact text replacement (each old text had to occur exactly once), the named
test file was run with a filter, the outcome was recorded, the file was restored byte for byte, `git diff --quiet` on it was read
(clean after every one), and the test was run again (green after every one). Tool: a scratch script, one JSON line a gate. Date:
2026-12-08. Code at the local commits `aadb80a9` and `bf5336c4` (which gate ran at which of the two is not recorded per gate; G13
needs `bf5336c4`, which added `spec_hash`).

Databases: SQLite in memory (`phpunit.xml`) for G1 to G21. For P1 to P3b: `pl72_test` on the throwaway containers `pl72-pg16`
(127.0.0.1:55526) and `pl72-pg18` (127.0.0.1:55528), the `DB_*` variables for that one command only.

Files: `U` = `app/Modules/Editing/Services/EditingAdUploads.php`, `R` = `app/Modules/Editing/Services/EditingAdReader.php`.
Tests in `tests/Feature/Modules/Editing/` unless named; `LP` = `tests/Feature/Modules/LockProofs/Pl72AdsLockProofsTest.php`.

## SQLite gates

| #   | Gate broken                                             | How                                                                             | Test file                          | What went red                                                        |
| --- | ------------------------------------------------------- | ------------------------------------------------------------------------------- | ---------------------------------- | -------------------------------------------------------------------- |
| G1  | One open upload per ad (the check under the ad lock)    | `U`: `if ($open !== null)` made false                                           | EditingAdUploadsTest               | 1: one open upload per ad                                            |
| G2  | The bytes decide (MP4/MOV sniff)                        | `U`: the container always `mp4`                                                 | EditingAdUploadsTest               | 1: a file that is not a video is refused                             |
| G3  | The number is given at complete (max + 1)               | `U`: `$number = 1`                                                              | EditingAdUploadsTest               | 1: an upload becomes V1, a second V2                                 |
| G4  | Submit needs a version on every ad                      | `R`: the missing-ads check made false                                           | EditingAdSubmitTest                | 1: submit needs a version on every ad                                |
| G5  | Submit refused while an upload is open                  | `R`: the open-upload check made false                                           | EditingAdSubmitTest                | 1: submit is refused while an upload of the job is open              |
| G6  | No upload after submit (job check and ad check)         | `U`: both state checks made false                                               | EditingAdSubmitTest                | 1: after submit, no upload, no second submit, no give-back           |
| G7  | No give-back by the editor after a cut                  | `EditingAssignments.php`: the `cutExists` check made false                      | EditingAdSubmitTest                | 1: the editor cannot give the job back                               |
| G8  | A cut keeps the job in work (card In edits, no re-film) | `EditingJobs.php`: `inWork` without `cutExists`                                 | EditingAdSubmitTest                | 1: its creator cannot be asked to re-film                            |
| G9  | The page only for the job's editor and the team         | `R`: the `worksOn` check removed                                                | EditingAdAccessTest                | 1: an editor who does not hold the job gets 404 on every call        |
| G10 | Deliverables: an editor only where they hold a job      | `R`: the `$holds` check made false                                              | EditingAdReadsTest                 | 1: another editor gets 404                                           |
| G11 | The flag first in every PL-7.2 action                   | `EditingAdsController.php`: the flag check made false                           | EditingAdAccessTest                | 1: flag off, the 13 PL-7.2 routes are 404 for every role             |
| G12 | Thumbnail sides 16 to 640 px                            | `AdThumbnail.php`: the side check made false                                    | EditingAdReadsTest                 | 2 (too wide; too small): the thumbnail is deleted and refused        |
| G13 | A hook changed while a file was sent marks the ad       | `U`: `changed_since_upload = false`                                             | EditingAdSubmitTest                | 1: the hook changes WHILE a file is being sent                       |
| G14 | A hook that leaves retires its ad                       | `EditingAds.php`: the keep check made true                                      | EditingAdSubmitTest                | 1: a hook that leaves the version retires its ad                     |
| G15 | A creator's erasure wipes the file names                | `Erasure/Execution/Steps.php`: the `editing_ad_versions.file_name` step removed | EditingAdSweeperAndErasureTest     | 1: a creator's erasure wipes the file names and times (exit code 2)  |
| G16 | The audit holds no file name                            | `U`: the file name added to the audit metadata                                  | EditingAdUploadsTest               | 1: the upload is audited with ids, number, size, never the file name |
| G17 | The sweeper takes only uploads idle for seven days      | `EditingAdSweeper.php`: the `expires_at` condition removed                      | EditingAdSweeperAndErasureTest     | 1: an upload nobody touched for seven days is aborted                |
| G18 | Deliverables are read only                              | `R`: the deliverables make the ads (`ensure`) before reading                    | EditingAdReadsTest                 | 1: deliverables are READ ONLY                                        |
| G19 | The agency bell on submit                               | `EditingNotifier.php`: the bell call removed                                    | EditingAdSubmitTest                | 1: the agency bell rings on submit                                   |
| G20 | The editor wall lets the PL-7.2 routes through          | `EditorWall.php`: `editing.waves.deliverables` removed from the allow-list      | `tests/Feature/Tenancy/EditorWall` | 3: the classification test and the two sweeps (flag on, flag off)    |
| G21 | Finish refuses an uploader no longer on the job         | `U`: the uploader check at finish made false                                    | EditingAdAccessTest                | 1: an editor who does not hold the job gets 404 on every call        |

## PostgreSQL gates (lock proofs)

Each run on PG 16 and on PG 18; the results were the same on both.

| #   | Gate broken                                                          | Filter  | PG 16                       | PG 18                       |
| --- | -------------------------------------------------------------------- | ------- | --------------------------- | --------------------------- |
| P1  | The job lock of the upload steps (start, finish A and C), in `U`     | (all)   | 5 red: A4, A6, A9, A10, A11 | 5 red: A4, A6, A9, A10, A11 |
| P2  | The job lock of submit alone, in `R`                                 | A7      | **green** (1 passed)        | **green** (1 passed)        |
| P2b | Submit's job lock and its ads lock                                   | A7 HOLD | **green** (1 passed)        | **green** (1 passed)        |
| P2c | Submit's job lock, its ads lock and the ads lock of its sync         | A7 HOLD | 1 red: A7                   | 1 red: A7                   |
| P3  | The job lock of the first read (`ensure`) alone, in `EditingAds.php` | A1      | **green** (3 passed)        | **green** (3 passed)        |
| P3b | The first read's job lock and the unique-key catch                   | A1 RACE | 1 red: A1                   | 1 red: A1                   |

**What the green breaks mean.** P2 and P2b stayed green because submit takes three locks in a row (the job, its ads, then the ads
again inside the sync) and A7 still waits on the last one. P3 stayed green because the unique key `(job_id, hook_key)` and its catch
make a second first read harmless even without the lock. Each layer alone is not proved by a red test; the layers together are (P2c,
P3b). This is defence in depth, not a gate without a test, and is recorded as "not proven" in the review.

After every gate: the file restored, `git diff --quiet` clean, the test green again (P1: 11 passed, 205 assertions on each server).

# Stage 2 (2026-12-08): screen gates

Each gate was broken in the working tree, the named Vitest file run, the result read, the file restored, `git status` read (clean on
that file), and the editing folder run again: **134 passed** after the three. Code at the working tree that became `c5a2486e`.

| #   | Gate broken                             | How                                                                    | Test file                                    | What went red                                                                    |
| --- | --------------------------------------- | ---------------------------------------------------------------------- | -------------------------------------------- | -------------------------------------------------------------------------------- |
| S1  | Submit only when every ad has a version | `adView.ts` `submitBlock`: the missing list counted only above 999 ads | `adView.spec.ts`, `EditorUploadPage.spec.ts` | 2: the missing-ads rule; "Submit: disabled with the reason"                      |
| S2  | The upload lock after submit            | `EditorUploadPage.vue`: `:can-upload="true"` on every card             | `EditorUploadPage.spec.ts`                   | 3: submit then read only; in review is locked; a job that is not yours is locked |
| S3  | The thumbnail fallback                  | `AdThumb.vue`: `@error="broken = false"`                               | `WaveDeliverablesPage.spec.ts`               | 1: a thumbnail that fails to load falls back to the placeholder                  |

# Walk fixes B1 to B5 (2026-12-08)

Each gate was broken in the working tree, the named test run, the result read, the file restored, `git status` read (clean), and the
test run again green. SQLite in memory for Pest; the `pl72` browser suite on a fresh `pl72_e2e`.

| #   | Gate broken                                               | How                                                              | Test                                                              | What went red                                                                | Restored, green       |
| --- | --------------------------------------------------------- | ---------------------------------------------------------------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------- | --------------------- |
| W1  | B1: the chip says who shares the thread, never "Internal" | `NotesPanel.vue`: the chip text always "Internal"                | `EditingQuestions.spec.ts` with `src/modules/strategy/components` | 1 of 410: "the chip says who shares the thread … never Internal"             | 410 passed            |
| W2  | B1: Escape closes the side panel only                     | `EditingQuestions.vue`: `stopImmediatePropagation()` removed     | `EditingQuestions.spec.ts`                                        | 1 of 14: the outer listener (the dialog) saw the key                         | 14 passed             |
| W3  | B2: the walk card reaches In edits by the product's move  | `Pl6x1WalkSeeder.php`: the old direct write of the card's column | `Pl72WalkSeederTest.php`, `Pl6x1WalkSeederTest.php`               | 2: "walk fix B2" (the give-back leaves the card in In edits); the move check | 11 passed             |
| W4  | B2 in the browser, two sessions                           | the same seeder break                                            | `pl72-ads.spec.ts -g B2`                                          | 1: after the give-back the card never reached "Submitted / in review" (45 s) | 6 passed (whole spec) |
| W5  | B3: an editor gets only their own jobs (API)              | `EditingAdReader.php`: `$jobs = $all`                            | `EditingAdReadsTest.php`, `EditingAdThumbnailLinksTest.php`       | 2: "walk fix B3" and the editor's thumbnail-links test                       | 24 passed             |
| W6  | B3: the This wave card shows the wave's creators          | `DeliverablesView.vue`: `creatorCount` from the listed groups    | `src/modules/editing`                                             | 1 of 138: "walk fix B3 … the wave's totals, not the list's"                  | 138 passed            |
| W7  | B5: the typed password on every account                   | `SeedWalkPl72.php`: the "every account" update removed           | `Pl72WalkSeederTest.php -filter B5`                               | 1: the factory-made account "does not open with the typed password"          | 7 passed (file)       |
| W8  | B5: no seeder prints a password                           | `Pl32WalkSeeder.php`: the printed default put back               | `Pl72WalkSeederTest.php -filter B5`                               | 1: `Output "password-12chars" was printed.`                                  | 7 passed (file)       |

**Not break-reverted:** B4 (CSS only; the browser check measures the columns, the one-line names and the page width) and the B1 side
panel's Teleport (the browser check and the `pl72` B1 step measure its height; not broken on purpose). W3 and W4 overlapped in time
with a PostgreSQL 16 Strategy batch on `pl72_test` (no Strategy test uses the walk seeders; see the review's house-rules section).
