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
