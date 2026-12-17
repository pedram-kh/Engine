# AH-124 review: a link from a mail fails on the first visit of a fresh browser

**Status:** built on `main`, 2026-12-16, with two additions of 2026-12-17 (the reset-password words, the invitation words); push and CI below once they happen. Not deployed. **Deploys (Pedram's ruling, 2026-12-17): staging first, for both fixes; production for AH-124 only after Pedram has walked both fixes on staging and asks for it.**
**Plan and rulings:** `docs/reviews/applicant-brief-and-ah124-plan.md` on branch `pl` (it also carries fix 1, which is `pl` only; the plan reaches `main` only when `pl` is merged into it). Rulings Q1 to Q7 and a to f of 2026-12-16 are recorded there.
**Code commits:** `5f6c2033` `fix(api-client): retry a write refused with 419 once, with a fresh csrf token`; `3e323a96` `fix(auth): show the words for a dead reset link and the 419 words on invitations` (2026-12-17).
**Break-reverts:** `ah-124-break-reverts.md`.

## Push and CI (`main`)

- **Pushed** 2026-12-17 by Pedram's word: `09169b5a..c63fc956` (four commits: `5f6c2033`, `4a0ba694`, `3e323a96`, `c63fc956`). After the push `git rev-list --left-right --count origin/main...HEAD` read `0 0`.
- **CI run 50058967718** at `c63fc956`: **success**. Jobs: Backend (Pint + Larastan + Pest) success (Pest on SQLite 4776 passed, 36 skipped; Pest on PostgreSQL, the whole suite, 4812 passed; the run with no settings file passed); Frontend (lint + typecheck + unit) success (api-client 246, main 5153, admin 754, ui 47, design-tokens 42); E2E main SPA success, **69 passed** (63 at the previous `main` push, CI run 43989103093, plus the six of the new spec); E2E admin SPA success, 2 passed. No retry.
- **Merged into `pl`** as `3b03af81` (2026-12-17); the record of that is `pl-6-2-applicant-brief-review.md`.

## PROD-DATA RISK: NONE

Web only: the shared client package built into the agency/creator web app and the admin app. No migration, no server change, no data command, no feature flag. The retry re-sends only a request the API refused in its CSRF check, before throttling, bindings or the controller ran; its one side effect is at most one more anonymous session row, which expires as any session does.

## What was built

1. **`packages/api-client/src/http.ts`.** In cookie mode, a POST, PATCH or DELETE answered **419** makes **one** fresh preflight (`GET /sanctum/csrf-cookie`) and sends the **same** request **once** more, with the token read again. A second 419 is thrown. A GET, bearer mode (the phone app) and every other status or a network failure are thrown at once, as before. `onUnauthorized` fires on the final answer only. The status decides, not the code: Laravel's 419 body is not the API envelope (the client reads it as `http.invalid_response_body`).
2. **`apps/main/src/modules/auth/composables/useErrorMessage.ts`.** A new option `fromMailLink`: with it, a 419 that survived the retry gives the new key `auth.ui.errors.security_check`. The verify-email page and the reset-password page pass it. Every other page keeps "Something went wrong. Please try again." for a 419.
3. **The words (ruling Q3)**, English by hand: "We could not check this link in this browser. Open the link from the email again. If it still does not work, copy the link and open it in your usual browser." In all 24 `apps/main/src/core/i18n/locales/*/auth.json`; **the other 23 are machine-written** (by the agent, matching each file's formal or informal register), not read by a native speaker.
4. **A browser spec**, `apps/main/playwright/specs/ah124-mail-link-first-visit.spec.ts`, six tests (below).
5. **Reset password, a dead link (2026-12-17, closes tech-debt 226).** An expired, invalid or used link: the API gives one answer for all three, 400 `auth.password.invalid_token` pointing at the `token` field (Laravel's broker returns a non-success status for each; `PasswordResetService::complete`). The page filed it under `token`, a field it does not draw, and then skipped its message box, so the person saw nothing. Now only the two password fields keep their own errors (`drawnFieldErrors`, `ResetPasswordPage.vue`); anything else goes to the message box, which shows "This password-reset link is invalid or has expired. Request a new one." (the words the app already held in 24 languages, the same as the server's own). The button is usable again after the answer. **Display only: no server change, no new string.** Three API tests (test file only) pin that the invented, the expired and the used link get the same answer.
6. **The invitation pages (2026-12-17, the reviewer's addition 2).** A 419 that survives the retry shows the words about the mail's link on the agency and editor invitation page (`/accept-invitation`: both writes, Accept when signed in and Create account when not) and on sign-up **when it was opened from a creator's invitation** (`/sign-up?token=…`). The creator's invitation page itself (`/auth/accept-invite`) only reads, and a read is never refused with 419; its write is that sign-up. **Pedram chose this on 2026-12-17** ("Sign-up, invited only"); an ordinary sign-up keeps the generic words.

## What the fix covers

The retry is in the one client both web apps use, so it covers every write of the agency/creator web app and the admin app, not only mail links:

| Page                                                                          | When it writes   | Covered                                                                            |
| ----------------------------------------------------------------------------- | ---------------- | ---------------------------------------------------------------------------------- |
| Verify email, `/auth/verify-email` (main)                                     | at once, on load | yes: the report; browser tests 1, 2, 5                                             |
| Impersonation claim, `/impersonation/claim` (main; opened from the admin app) | at once, on load | yes, same shape (ruling d); no walk step, no browser test                          |
| Reset password, `/auth/reset-password` (main)                                 | on submit        | yes; browser tests 3 to 5; a dead link now shows its words (built item 5)          |
| Agency and editor invitation, `/accept-invitation` (main)                     | on a click       | yes; a surviving 419 shows the words about the link (built item 6)                 |
| Creator invitation, `/auth/accept-invite`, then `/sign-up?token=…` (main)     | on sign-up       | yes; on that sign-up a surviving 419 shows the words about the link (built item 6) |
| Any other write in main or admin                                              | on a click       | yes (the retry)                                                                    |
| Phone app (bearer mode)                                                       |                  | not affected: no cookies, no CSRF                                                  |
| Client portal                                                                 |                  | not on `main`; on `pl` it has its own client with the same rule since PL-8         |

## The cause: NOT PROVEN

Two explanations fit "first visit fails, second works" (plan, 2a): (1) overlap of App.vue's probe and the page's preflight in a production build across two hosts, each starting its own session; (2) WebKit's page view of cookies lagging behind its network store. Ruling Q5: the reviewer's staging proof of 2026-12-16 was made in a Chromium engine, so (1) gains weight and (2) is not needed. **Neither is proven.** The retry cures both. **The cause stays "not proven" until walk step 1 on a real iPhone** (and walk step 2 shows the fix on staging).

## Tests and checks run (2026-12-16 and, for the additions, 2026-12-17; all on the `main` worktree, one at a time, in the foreground)

Browser runs used the throwaway PostgreSQL 17 container `ah124-pg17`, database `ah124_e2e` (made in this session; the name was printed before every run), every setting given for one command only, the breached-password check pointed at a dead local address so no outside call was made. Never `catalyst`, `catalyst_demo`, `pl8_walk` or a `catalyst-*` container.

| Check                                                                                                                                                                                                                                                                              | Result                                                     |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| Vitest `packages/api-client` (whole package)                                                                                                                                                                                                                                       | 246 passed (9 files); `http.spec.ts` 68                    |
| Vitest `useErrorMessage.spec.ts`                                                                                                                                                                                                                                                   | 25 passed                                                  |
| Vitest `apps/main/src/modules/auth` (the folder)                                                                                                                                                                                                                                   | 520 passed (36 files); after the additions 525             |
| Vitest `apps/main/src/modules/agency-users` (the folder), after the additions                                                                                                                                                                                                      | 29 passed (2 files)                                        |
| Vitest `form-error-pattern`, `i18n-locale-parity`, `e2e-third-party-blocked`, after the additions                                                                                                                                                                                  | passed                                                     |
| Pest `tests/Feature/Modules/Identity/PasswordResetTest.php` (SQLite in memory)                                                                                                                                                                                                     | 16 tests, 0 failed (see the note below the table)          |
| Pint and PHPStan on that file                                                                                                                                                                                                                                                      | clean                                                      |
| Vitest `i18n-locale-parity`, `i18n-auth-codes`, `e2e-third-party-blocked`, `e2e-db-isolation`                                                                                                                                                                                      | passed                                                     |
| Playwright, new spec `ah124-mail-link-first-visit.spec.ts`                                                                                                                                                                                                                         | 5 passed; after the additions 6 passed                     |
| Playwright `failed-login-lockout-and-reset.spec.ts`, alone                                                                                                                                                                                                                         | 1 passed                                                   |
| Playwright `invitations.spec.ts`, alone                                                                                                                                                                                                                                            | 7 passed                                                   |
| Playwright `invitations-error-paths.spec.ts`, alone                                                                                                                                                                                                                                | 2 passed                                                   |
| After the additions, each alone: `failed-login-lockout-and-reset` 1, `invitations` 7, `invitations-error-paths` 2, `creator-signup-consent` 3, `creator-wizard-happy-path` 1, `2fa-enrollment-and-sign-in` 1, `jobs-board-full-lifecycle` 2 (every spec that opens a changed page) | all passed                                                 |
| `vue-tsc` main, `vue-tsc` admin, `tsc` api-client                                                                                                                                                                                                                                  | clean                                                      |
| ESLint on the changed web files, Prettier on every changed file                                                                                                                                                                                                                    | clean                                                      |
| Audit, Erasure, Tenancy folders                                                                                                                                                                                                                                                    | **not run locally, by ruling b**; CI runs them at the push |

Note on Pest: each of the 16 tests reports a warning that the worktree has no local settings file (Laravel's loader looks for one; the tests run on `phpunit.xml`'s values). A local artifact of the separate worktree, not a failure; CI has its own.

The new browser tests (plan numbers in brackets), each from a context with no cookies:

1. [2.7] verify email, the first write forced to 419: the network log reads preflight 204, POST 419, preflight 204, POST 400, and the page shows "This verification link is invalid. Request a new one."
2. [2.8] verify email, every write forced to 419: the page shows the new words; exactly two POSTs.
3. [2.9] reset password, the first write forced to 419: POST 419, then POST 400, and the page shows "This password-reset link is invalid or has expired. Request a new one."
4. reset password, an invented link, nothing forced: one POST, 400, the same words, the button enabled (tech-debt 226).
5. reset password, every write forced to 419: the page shows the new words; two POSTs (proves the reset page passes `fromMailLink`).
6. [2.10] positive control, nothing forced: preflight 204, POST 400, the right words, no 419.

The unit tests of the additions: the reset page, one test each for an expired, an invalid and a used link (each fed the API's real answer, which is the same for the three, as the API tests prove); the agency invitation page, Accept with a 419, Accept with a 500 (keeps "Failed to accept invitation.", the positive control) and Create account with a 419; sign-up opened from a creator's invitation with a 419, and an ordinary sign-up with a 419 (keeps the generic words).

Why forced: the fault does not happen on a local Chromium stack (plan, 2a) and CI runs Chromium only, so a test that waited for a real 419 could never be red. Forcing tests exactly what the client now does, in a real browser.

## Decided here (for the reviewer)

1. **The 419 words only where a mail link opens the page.** The words speak of "this link" and "the email", so sign-in, an ordinary sign-up and the 2FA pages keep "Something went wrong". With the additions of 2026-12-17 they show on verify email, reset password, the agency and editor invitation page, and sign-up opened from a creator's invitation (Pedram's choice).
2. **Test 2.9** was first written around the empty box; with tech-debt 226 fixed it checks the real words again.
3. **Test 2.5 on `main` covers `onUnauthorized` only.** `onNotFound` exists on `pl` only; its "final answer only" test is added on `pl` with the merge.
4. **Test 2.3 also covers a network failure**, and each status is its own test (one negation per value, the positive control being test 2.1).
5. **A 419 from the preflight itself is also retried once.** The preflight is a GET, which Laravel's CSRF check never refuses, so this cannot happen; the test written for it was removed rather than adding code for an impossible case.
6. **Tech-debt rows on `main` continue `pl`'s numbering** (225 onward; `pl` holds rows up to 224, `main` up to 39), so the merge of `main` into `pl` keeps one numbering.

## Found (older than AH-124, not changed)

1. **The reset-password page showed no words for an expired, invalid or used link** (since `1c514579`; production has it until AH-124 is deployed). Found 2026-12-16 in the first run of test 3; **fixed 2026-12-17 by the reviewer's ruling (built item 5); tech-debt 226 closed.** The old unit test for it fed the page a 410 without the field pointer, which is not what the API sends, so it never caught the fault; the new tests use the real answer.
2. **Croatian, Slovak and Slovenian `auth.json` carry Czech words** (for example `ui.errors.network` in `hr` and `sl` is a Czech sentence). The existing tech-debt entry on mixed Slavic strings (AH-046) named `creator.json` only; a dated line is added there. Stays for PL-10 (ruling of 2026-12-17).
3. **The agency invitation page's error card has an English heading in every language** ("Something went wrong", written into `AcceptInvitationPage.vue`, not a translated string). Older than AH-124, not changed; under it the words are translated, and for a surviving 419 they are now the words about the link.

## Pictures

Read, line by line (2026-12-17): the two failure pictures of the browser break-revert R1 (the reset form filled, no words, the button usable, for tests 3 and 4). Read, line by line (2026-12-16): the failure picture of the first run of test 3 (the reset form filled, no words, no spinner) and the two failure pictures of the third browser break-revert (verify email and reset password each showing "Something went wrong. Please try again."). **Not read:** the failure pictures of the first two browser break-reverts and of the very first run (each later run cleared them before they were opened; their logs were read).

## Not run, not read, not proven

- **Not run:** staging; a real iPhone; a production build (ruling Q6); WebKit and Firefox for the new spec (the config has a Chromium project only); the Audit, Erasure and Tenancy folders locally (ruling b); the whole `apps/main` Vitest suite and Playwright suite locally (CI runs them).
- **Not read:** production's `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` and the web build's `VITE_API_BASE_URL` (names only, as in the plan).
- **Not proven:** the cause (above); that the retry cures the fault on staging and on an iPhone (walk steps 1 to 3); how often production users hit it (419s never reach Sentry, tech-debt 225).

## Walk (Pedram, from the plan, section 5)

1. iPhone, Gmail app: a new creator's verify link opens to "Your email is verified. You can sign in."
2. Before and after (ruling c): a private Chrome window on the Mac, `https://platform-stage.engine-c.com/auth/verify-email?token=abc`. Once today, before any deploy: "Something went wrong. Please try again." After the staging deploy, a new private window: at once "This verification link is invalid. Request a new one."
3. Private window: forgotten password, the reset link from the mail, a new password: works on the first try.
4. (Tech-debt 226) The same reset link again, after step 3 (now used), a new password, "Reset password": expect "This password-reset link is invalid or has expired. Request a new one." and the button usable.
5. (Invitation) An agency invitation to a new address, opened from the mail in a private window: the page opens and "Create account" works on the first try. The words about the link appear only if a 419 survives, which cannot be forced on staging; the unit tests cover them.
