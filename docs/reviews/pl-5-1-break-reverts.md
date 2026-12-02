# PL-5.1 break-reverts

Each gate is shown red by undoing the line it protects, then green again. Method: a mutation script edits one line, runs the gate file on sqlite `:memory:`, restores the file (checked with `git status`).

| Gate                                                                                                       | Mutation                                                                                                        | Result with the mutation | Result restored |
| ---------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------ | --------------- |
| S2 reader seam (`Pl51ReaderSeamTest`)                                                                      | `WaveCreatorBoardRules` reads `WaveCreatorDecision::query()` directly instead of `ClientAnswers::creatorNewest` | 2 failed, 1 passed       | 3 passed        |
| S3 stale copy (`Pl51AnswersTest` "only an answer on the newest copy counts")                               | the `versionNumber !== latest->number` refusal in `ClientAnswerService::concept` switched off                   | 1 failed                 | 11 passed       |
| S3 ruling 8 (`Pl51AnswersTest` "an agency user can never create a row that reads as a client answer")      | `by_kind` always written as `client`                                                                            | 1 failed                 | 11 passed       |
| S5 blank reason (`Pl51OnBehalfTest` "keeps a sent reason, and refuses a blank one")                        | the `reason` validation rule removed from the concept decision controller                                       | 1 failed                 | 4 passed        |
| S6 unticked target (`Pl51PortalWriteTest` "the same 404, byte for byte")                                   | the tick check dropped from `SharedWaveView::conceptTarget`                                                     | 1 failed, 1 passed       | 10 passed       |
| S6 write allow-list (`Pl51PortalWriteTest` "answers a concept copy: the exact fields back")                | an extra key (`board`) added to the write result                                                                | 1 failed                 | 10 passed       |
| S6 rate limit (`Pl51PortalWriteTest` "has a named rate limit")                                             | the `throttle:portal-answers` group removed from the routes                                                     | 1 failed                 | 10 passed       |
| S6 stale copy over the portal (`Pl51PortalWriteTest` "refuses an answer on a copy that is not the newest") | the stale-copy refusal switched off                                                                             | 1 failed                 | 10 passed       |

## S7 (Pl51BoardEffectsTest, sqlite)

- Board rule ignores a withdrawn answer: 2 failed. Restored.
- Guard "past Selected never moves" turned into a no-op: 1 failed. Restored.
- `creatorApprovedByWave` counts a withdrawn answer as approved: 0 failed. Equivalent mutant: the board rule already puts the card back to Invited, so the derived status is not "done" whatever the flag says. The first mutation is the one that guards undo.

## S8 (Pl51CommentsTest, sqlite; each change made, 1 test failed, change restored)

- C1 the "still shared" check of a comment removed; C2 any client may resolve; C3 remove-text open to managers; C4 resolved threads of an older copy shown; C5 the agency author's full name sent to the client; C6 text not cleaned (direction and zero-width characters kept); C7 edit allowed after a reply.

## S9 (Pl51NoteRepliesTest, sqlite; each change made, 1 test failed, change restored)

- N1 a note reply's text added to a portal answer response; N2 the same in the portal comment list; N3 a reply to a reply allowed.

## S10 (Pl51NotificationsTest, sqlite; each change made, tests failed, change restored)

- M1 the "answer recorded by the client" guard removed (an agency on-behalf answer notifies): 4 failed; M2 the 30-minute claim removed: 1 failed; M3 the e-mail preference check removed: 1 failed; M4 the reason text added to the data bag: 1 failed.

## S11 (Pl51ReadPayloadTest, sqlite; each change made, 1 test failed, change restored)

- R1 the concept read from the live row instead of the frozen copy; R2 an agency user's full name sent instead of the first word; R3 every client answer marked `mine`; R4 resolved threads counted as open.

## S12 (Pl51ErasureTest and the Erasure dry-run test, sqlite; each change made, tests failed, change restored)

- D1 the audit scrub of the deleted person removed: 1 failed; D2 the person's comments deleted with the person: 2 failed; D3 the script arm of the comment selection removed (comments on a creator's script stay readable after erasure): 1 failed.

## S13 (Pl51WalkSeederTest, sqlite; each change made, 1 test failed, change restored)

- W1 the edit after the approval removed (the "approved then edited" concept would not read as changed): 1 failed; W2 the guard against the database named `catalyst` weakened: 1 failed.

## S14 (Pl51GatesTest, sqlite; each change made, the test run, the change restored)

- B1 notifiers back to "straight after the inner commit": 1 failed (T20); B2 the suspended-agency refusal removed from `EnsurePortalAccess`: 1 failed (T13); B4 the removed-person refusal removed: 1 failed (T13); B5 the on-behalf reason requirement removed: 1 failed (T19); B6 `heldKeys` reporting nothing held: 1 failed (T17).
- B3 the archived-brand refusal removed from `EnsurePortalAccess`: **7 passed, the gate did not go red.** Another layer in front of it (the portal's brand lookup) also refuses an archived brand, so T13 for an archived brand is held by two layers and the middleware line alone is not shown by this test. I did not find which layer it is; not weakened, recorded as is. The first version of the T13 test was itself too weak (the first refused request logged Anna out, so the later cases were refused for that reason); caught by this break-revert and fixed before commit.
- Not broken (T10/T11, T15, T21): the sentinel assertions in those tests are guarded by "the scan is not empty" checks; I did not break a presenter line for them in S14 (S11 and S10 break-reverts cover the presenters and the notifier).

## Fix prompt (after the walk): each fix broken on purpose, test must go red, then restored

Run by `/tmp/pl51/breakrevert.py` (one edit, one test, file restored by the script). Browser tests: `pl51_e2e`; Pest: sqlite.

| Fix                       | Break                                                                          | Test                               | Result                                                                                                |
| ------------------------- | ------------------------------------------------------------------------------ | ---------------------------------- | ----------------------------------------------------------------------------------------------------- |
| A1 personas/matrix market | `PortalAnswerController::personas` passes market as section (the original bug) | `Pl51PortalWriteTest` A1           | red                                                                                                   |
| A2 admin-only Remove text | `can_remove_text` true for any agency person                                   | `agency.spec.ts` A2                | red                                                                                                   |
| A3/A4 picture parts       | thread to part key: pictures fall back to `whole`                              | `portal.spec.ts` A3 and A4         | red (first run stayed green: the test accepted a count of 0; now it requires comments on the picture) |
| A5 button colour          | label colour line removed                                                      | `portal.spec.ts` A5 and C5         | red                                                                                                   |
| B1/B2 groups and badges   | every thread in one group                                                      | `agency.spec.ts` B1/B2/B4/A4/C6    | red                                                                                                   |
| C3 two columns            | column class renamed                                                           | `portal.spec.ts` C2 and C3         | red                                                                                                   |
| C7 activity line          | `who` removed in `ClientActivityDisplay`                                       | `Pl51NotificationsTest`            | red                                                                                                   |
| C7 line in the centre     | `clientActivityLine` call broken in `NotificationCenter.vue`                   | `agency.spec.ts` C7 and C8         | red (a compile error, so a weak proof)                                                                |
| C8 board answer label     | approved mapped to awaiting                                                    | `ScriptProgressBoardTest` C8       | red                                                                                                   |
| D1 kept text              | answer form no longer opens with kept text                                     | `portal.spec.ts` D1                | red                                                                                                   |
| Part 2 changed pill       | amber pill hidden                                                              | `agency.spec.ts` answers are shown | red                                                                                                   |

A6 had no code defect to break: the agency side already read the portal approval; the test pins it (changes requested, then approved gives Approved plus a client answer row).
Not broken on purpose: C1 tabs, C4 viewer layout, C6 header spacing, D1 409 and phone layout (covered by unit and browser specs, no per-line break-revert).

## Close-out stage (2026-12-02): every new gate broken on purpose, all re-run together at the final code

One edit, one test, file restored by the script (`git status` clean afterwards). Browser tests on `pl51_e2e`, Pest on SQLite, Vitest in `apps/main`. A first break of C1, C4, C6, the D1 phone layout and A3 stayed GREEN; each got a real gate (below) and then went red.

| Item                       | Break                                                                          | Test                                                         | Result |
| -------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------------------ | ------ |
| C1 Scripts tab             | the Scripts tab removed from the strip                                         | `portal.spec.ts` C1 (two tabs)                               | red    |
| C1 Creators tab            | the Creators tab removed                                                       | `portal.spec.ts` C1                                          | red    |
| C4 viewer                  | one column: comments under the picture, not beside it                          | `portal.spec.ts` viewer test                                 | red    |
| C6 two pills               | the "changed" pill shown beside the status pill                                | `agency.spec.ts` B1/B2 (exactly one pill per card)           | red    |
| C6 number wraps            | the concept number given a width that wraps it                                 | `agency.spec.ts` B1/B2 (one line, by `Range.getClientRects`) | red    |
| D1 409 notice              | the "newer version" notice not set                                             | `portal.spec.ts` newer copy                                  | red    |
| D1 typed text              | the typed reason thrown away on 409                                            | `portal.spec.ts` newer copy                                  | red    |
| D1 phone                   | the notice 700 px wide                                                         | `portal.spec.ts` newer copy (fits 390)                       | red    |
| C7 bell line (behavioural) | the bell line built with no `display` (null), a real call, not a compile error | `agency.spec.ts` C7 and C8                                   | red    |
| C7 names nobody            | `who` replaced by "someone"                                                    | Vitest `clientActivityLine`                                  | red    |
| A2 group strip             | the coloured left strip removed                                                | `portal.spec.ts` A2                                          | red    |
| A3 close button            | viewer padding removed so the panel covers the button                          | `portal.spec.ts` A3 (band overlap check)                     | red    |
| A4 rows                    | client-activity rows always offered                                            | Vitest `templates.spec.ts`                                   | red    |
| A4 page                    | the page ignores the flags                                                     | Vitest `NotificationPreferencesPage.spec.ts`                 | red    |
| A1 locale                  | one German part key renamed                                                    | Vitest comment-part key walk                                 | red    |
| A1 script picture          | `client_ref` missing on script pictures                                        | Pest `Pl51CommentsTest`                                      | red    |
| A5 stored key              | the user's file name put back in the stored key                                | Pest `Pl51ImageNamesTest`                                    | red    |
| A5 store check             | `media:check-store` passes on the local driver                                 | Pest `Pl51ImageNamesTest`                                    | red    |

B2 (the notification line number) was a defect, not a gate: the test was written first, shown red on the old code (line 0), then green on the fix.
Not broken on purpose: B3 CSS (a visual change with no assertion; read in the screenshots at 1600), B4 seeder pictures (covered by `Pl51WalkSeederTest`).
