# AH-124 break-reverts (2026-12-16, `main` worktree)

Each break was written into the file by a script, the named spec run, and the file copied back from a saved good copy; after each set the file was compared with the good copy (identical) and `git status` showed only the intended changes. Unit runs: Vitest, 2 workers. Browser runs: Playwright Chromium, throwaway database `ah124_e2e` in container `ah124-pg17`.

## The client, `packages/api-client/src/http.ts` (spec `http.spec.ts`, 68 tests)

| #   | Break                                        | Red | Tests that went red                                                                                                                 |
| --- | -------------------------------------------- | --- | ----------------------------------------------------------------------------------------------------------------------------------- |
| B1  | no retry (`throw first`)                     | 5   | 419 then success; PATCH and DELETE resend; second 419 (two POSTs); 419 then 401 fires the hook once; 419 then success fires no hook |
| B2  | two retries                                  | 1   | a second 419 is thrown, never a third attempt                                                                                       |
| B3  | retry on any error                           | 8   | 400, 401, 403, 404, 422, 429, 500 and a network failure, each "thrown at once, one POST"                                            |
| B4  | drop the method condition (GET retries too)  | 1   | a GET answered 419 is not retried                                                                                                   |
| B5  | drop the mode condition (bearer retries too) | 1   | bearer mode does not retry and makes no preflight                                                                                   |
| B6  | fire `onUnauthorized` on the first answer    | 2   | 419 then 401 fires once; 419 then success fires none                                                                                |
|     | restored                                     | 0   | 68 passed                                                                                                                           |

Stayed green under every break: "the thrown 419 is an ApiError" (a type check, not a gate).

## The words, `useErrorMessage.ts` (spec `useErrorMessage.spec.ts`, 25 tests)

| #   | Break                     | Red | Tests that went red                                |
| --- | ------------------------- | --- | -------------------------------------------------- |
| B7  | no 419 mapping            | 1   | gives the security-check words on a mail-link page |
| B8  | the mapping on every page | 1   | keeps the unknown fallback on any other page       |
|     | restored                  | 0   | 25 passed                                          |

## The browser, `ah124-mail-link-first-visit.spec.ts` (5 tests)

| #   | Break                | Red | Tests that went red                                                                                       | Green                   |
| --- | -------------------- | --- | --------------------------------------------------------------------------------------------------------- | ----------------------- |
| E1  | no retry (as B1)     | 4   | 1 verify retried; 2 verify second 419 (one POST, not two); 3 reset retried; 4 reset second 419 (one POST) | 5, the positive control |
| E2  | two retries (as B2)  | 2   | 2 and 4 (three POSTs)                                                                                     | 1, 3, 5                 |
| E3  | no 419 words (as B7) | 2   | 2 and 4 ("Something went wrong" shown)                                                                    | 1, 3, 5                 |
|     | restored             | 0   | the run before the breaks, on the same files: 5 passed                                                    |                         |

Not break-reverted: the positive control (test 5) has no gate of its own; it passed today and passes under every break above, as it should.

## Additions of 2026-12-17

Same method. Unit and API breaks by script from saved good copies; each file compared with its good copy afterwards (identical).

| #   | Break                                                         | Spec                                | Red | Tests that went red                                                  |
| --- | ------------------------------------------------------------- | ----------------------------------- | --- | -------------------------------------------------------------------- |
| R1  | the reset page files every pointed error again (the old line) | `ResetPasswordPage.spec.ts` (12)    | 3   | the expired, the invalid and the used link                           |
| R2  | Accept always keeps the "failed" words                        | `AcceptInvitationPage.spec.ts` (20) | 1   | Accept (signed in) with a 419                                        |
| R3  | Create account without `fromMailLink`                         | `AcceptInvitationPage.spec.ts` (20) | 1   | Create account with a 419                                            |
| R4  | sign-up shows the link words on every sign-up                 | `SignUpPage.spec.ts` (34)           | 1   | an ordinary sign-up keeps the generic words                          |
| R5  | sign-up never shows the link words                            | `SignUpPage.spec.ts` (34)           | 1   | opened from a creator invitation, the link words                     |
| P1  | the API answers an invalid link 410, not 400                  | `PasswordResetTest.php` (16)        | 4   | the older invalid-token test and the invented, expired and used link |
| P2  | the API points at `email`, not `token`                        | `PasswordResetTest.php` (16)        | 3   | the invented, expired and used link                                  |
| P3  | reset links live 120 minutes, not 60                          | `PasswordResetTest.php` (16)        | 1   | the expired link (the 59-minute positive control stayed green)       |
|     | restored                                                      |                                     | 0   | 12, 20, 34 passed; Pest 16 tests, 0 failed                           |

P1 to P3 were run twice: before and after the test helpers were retyped for PHPStan; the same tests went red both times.

**The used link has no break of its own:** that a used link is refused is the framework's (Laravel's broker deletes the token on success); P1 and P2 show its test bites on the answer's shape.

**Browser, R1 again** (the old line in `ResetPasswordPage.vue`), `ah124-mail-link-first-visit.spec.ts` (6): red 2, tests 3 (reset, first 419 retried) and 4 (invented link, nothing forced); green 1, 2, 5, 6. Restored; the clean rerun after it: 6 passed.

The three unit tests of R1 are fed the same API answer, because the API gives one answer for the three cases; P1 to P3 are what tell the three cases apart.
