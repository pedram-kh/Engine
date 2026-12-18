# Fix 1 (pl) and the merge of AH-124: break-reverts

2026-12-17, branch `pl`. Method: each break written by a script from a saved good copy, the spec run, the file restored from the good copy, `git status` read afterwards (only the intended changes). The restored run is given at the end of each group.

## The merge (step C): the client on `pl`

Spec: `packages/api-client/src/http.spec.ts` (75 tests).

| #   | Break (in `http.ts`)                                              | Red | Tests that went red                                                                                                        |
| --- | ----------------------------------------------------------------- | --- | -------------------------------------------------------------------------------------------------------------------------- |
| N1  | `onNotFound` also called with the FIRST answer, before the resend | 4   | the two new "onNotFound sees the final answer only" tests, and two older onNotFound tests (a 404 fires twice; a 403 fires) |
| N2  | the `onNotFound` call removed                                     | 2   | the new "a 419 then a 404 fires the hook once", and the older "fires on a 404"                                             |
| N3  | `PUT` taken out of the guarded writes                             | 2   | the new "the resend keeps the method for PUT, PATCH and DELETE", and the older "preflight before PUT"                      |
|     | restored                                                          | 0   | 75 passed                                                                                                                  |

## Fix 1

Unit specs `handoffLogic.spec.ts` + `HandoffStep.spec.ts` (48 tests); server `Pl62SendTest.php` (10 tests, SQLite in memory).

| #   | Break                                                                                                                                          | Red | Tests that went red                                                                                                                                                                 |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------- | --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| F1  | the old rule back in `showsHandoff()` (`\|\| row.not_told_yet === true`)                                                                       | 4   | "shows the brief block for a not-told applicant"; admin and manager see "Send brief" on the untold card; staff see the state on it; the dialog line (the button to open it is gone) |
| F2  | the dialog line shown to everyone (`v-if="true"`)                                                                                              | 1   | "the dialog for a creator told the usual way has no such line"                                                                                                                      |
| F3  | the dialog line shown to no one (`v-if="false"`)                                                                                               | 1   | "the send dialog says the applicant has not been told"                                                                                                                              |
| F4  | the send no longer lifts the marker (`HandoffSendService::confirmMarker`, the reveal skipped)                                                  | 1   | "an untold applicant is ready, is sent the brief, and the send is what tells them"                                                                                                  |
| F5  | (2026-12-18) the German and Dutch line as pushed at `66c4a238`, `{name}` twice (`git stash` of the fix); test `src/core/i18n/pl62Keys.spec.ts` | 2   | "de: every key has text and keeps its placeholders", the same for "nl" (CI run 50318220628 saw the same two); restored: 51 passed                                                   |
|     | restored                                                                                                                                       | 0   | 48 passed; 10 passed                                                                                                                                                                |

The positive control of F1 stays green under it: "a not-told applicant on a Declined card with nothing sent still shows nothing" (false either way), which is why it is a control and not a test of the change.

**Browser, F1 again** (the old rule in `handoffLogic.ts`), `apps/portal/playwright/pl62/pl62-applicant.spec.ts`, `--project=applicant`, database `pl62_e2e` in `ah124-pg17`: red at test 3 (the card: the Brief block never came); tests 1 and 2 green, 4 to 7 did not run (serial). Restored (`diff` with the good copy: identical); the clean rerun: 7 passed.

**Not broken separately:** the staff case in the browser (test 4) and the creator's screens (5 and 7) read the same rule (`actionsFor()`, unchanged) and the server's own state; they went unrun under F1 because the spec is serial. Their unit and server counterparts are F1 and F4.
