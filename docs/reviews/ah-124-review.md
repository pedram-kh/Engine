# AH-124 review: a link from a mail fails on the first visit of a fresh browser

**Status:** built on `main`, 2026-12-16; push and CI below once they happen. Not deployed.
**Plan and rulings:** `docs/reviews/applicant-brief-and-ah124-plan.md` on branch `pl` (it also carries fix 1, which is `pl` only; the plan reaches `main` only when `pl` is merged into it). Rulings Q1 to Q7 and a to f of 2026-12-16 are recorded there.
**Code commit:** `5f6c2033` `fix(api-client): retry a write refused with 419 once, with a fresh csrf token`.
**Break-reverts:** `ah-124-break-reverts.md`.

## PROD-DATA RISK: NONE

Web only: the shared client package built into the agency/creator web app and the admin app. No migration, no server change, no data command, no feature flag. The retry re-sends only a request the API refused in its CSRF check, before throttling, bindings or the controller ran; its one side effect is at most one more anonymous session row, which expires as any session does.

## What was built

1. **`packages/api-client/src/http.ts`.** In cookie mode, a POST, PATCH or DELETE answered **419** makes **one** fresh preflight (`GET /sanctum/csrf-cookie`) and sends the **same** request **once** more, with the token read again. A second 419 is thrown. A GET, bearer mode (the phone app) and every other status or a network failure are thrown at once, as before. `onUnauthorized` fires on the final answer only. The status decides, not the code: Laravel's 419 body is not the API envelope (the client reads it as `http.invalid_response_body`).
2. **`apps/main/src/modules/auth/composables/useErrorMessage.ts`.** A new option `fromMailLink`: with it, a 419 that survived the retry gives the new key `auth.ui.errors.security_check`. The verify-email page and the reset-password page pass it. Every other page keeps "Something went wrong. Please try again." for a 419.
3. **The words (ruling Q3)**, English by hand: "We could not check this link in this browser. Open the link from the email again. If it still does not work, copy the link and open it in your usual browser." In all 24 `apps/main/src/core/i18n/locales/*/auth.json`; **the other 23 are machine-written** (by the agent, matching each file's formal or informal register), not read by a native speaker.
4. **A browser spec**, `apps/main/playwright/specs/ah124-mail-link-first-visit.spec.ts`, five tests (below).

## What the fix covers

The retry is in the one client both web apps use, so it covers every write of the agency/creator web app and the admin app, not only mail links:

| Page                                                                          | When it writes   | Covered                                                                                  |
| ----------------------------------------------------------------------------- | ---------------- | ---------------------------------------------------------------------------------------- |
| Verify email, `/auth/verify-email` (main)                                     | at once, on load | yes: the report; browser tests 1, 2, 5                                                   |
| Impersonation claim, `/impersonation/claim` (main; opened from the admin app) | at once, on load | yes, same shape (ruling d); no walk step, no browser test                                |
| Reset password, `/auth/reset-password` (main)                                 | on submit        | yes; browser tests 3, 4                                                                  |
| Agency and editor invitation, `/accept-invitation` (main)                     | on a click       | yes (the retry); keeps the generic words for a 419 that survives (see "Decided here", 1) |
| Creator invitation, `/auth/accept-invite` (main)                              | on sign-up       | yes (the retry)                                                                          |
| Any other write in main or admin                                              | on a click       | yes (the retry)                                                                          |
| Phone app (bearer mode)                                                       |                  | not affected: no cookies, no CSRF                                                        |
| Client portal                                                                 |                  | not on `main`; on `pl` it has its own client with the same rule since PL-8               |

## The cause: NOT PROVEN

Two explanations fit "first visit fails, second works" (plan, 2a): (1) overlap of App.vue's probe and the page's preflight in a production build across two hosts, each starting its own session; (2) WebKit's page view of cookies lagging behind its network store. Ruling Q5: the reviewer's staging proof of 2026-12-16 was made in a Chromium engine, so (1) gains weight and (2) is not needed. **Neither is proven.** The retry cures both. **The cause stays "not proven" until walk step 1 on a real iPhone** (and walk step 2 shows the fix on staging).

## Tests and checks run (2026-12-16, all on the `main` worktree, one at a time, in the foreground)

Browser runs used the throwaway PostgreSQL 17 container `ah124-pg17`, database `ah124_e2e` (made in this session; the name was printed before every run), every setting given for one command only, the breached-password check pointed at a dead local address so no outside call was made. Never `catalyst`, `catalyst_demo`, `pl8_walk` or a `catalyst-*` container.

| Check                                                                                         | Result                                                     |
| --------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| Vitest `packages/api-client` (whole package)                                                  | 246 passed (9 files); `http.spec.ts` 68                    |
| Vitest `useErrorMessage.spec.ts`                                                              | 25 passed                                                  |
| Vitest `apps/main/src/modules/auth` (the folder)                                              | 520 passed (36 files)                                      |
| Vitest `i18n-locale-parity`, `i18n-auth-codes`, `e2e-third-party-blocked`, `e2e-db-isolation` | passed                                                     |
| Playwright, new spec `ah124-mail-link-first-visit.spec.ts`                                    | 5 passed                                                   |
| Playwright `failed-login-lockout-and-reset.spec.ts`, alone                                    | 1 passed                                                   |
| Playwright `invitations.spec.ts`, alone                                                       | 7 passed                                                   |
| Playwright `invitations-error-paths.spec.ts`, alone                                           | 2 passed                                                   |
| `vue-tsc` main, `vue-tsc` admin, `tsc` api-client                                             | clean                                                      |
| ESLint on the changed web files, Prettier on every changed file                               | clean                                                      |
| Audit, Erasure, Tenancy folders                                                               | **not run locally, by ruling b**; CI runs them at the push |

The new browser tests (plan numbers in brackets), each from a context with no cookies:

1. [2.7] verify email, the first write forced to 419: the network log reads preflight 204, POST 419, preflight 204, POST 400, and the page shows "This verification link is invalid. Request a new one."
2. [2.8] verify email, every write forced to 419: the page shows the new words; exactly two POSTs.
3. [2.9] reset password, the first write forced to 419: the retry reaches the API, which answers 400; the page shows neither the 419 words nor "Something went wrong" (see "Found", 1).
4. reset password, every write forced to 419: the page shows the new words; two POSTs (proves the reset page passes `fromMailLink`).
5. [2.10] positive control, nothing forced: preflight 204, POST 400, the right words, no 419.

Why forced: the fault does not happen on a local Chromium stack (plan, 2a) and CI runs Chromium only, so a test that waited for a real 419 could never be red. Forcing tests exactly what the client now does, in a real browser.

## Decided here (for the reviewer)

1. **The 419 words only on verify email and reset password.** Ruling Q3 says "on the auth pages only"; the words speak of "this link" and "the email", which is wrong on sign-in, sign-up and the 2FA pages, so only the two auth pages opened from a mail link ask for them (`fromMailLink`). The invitation acceptance page is also opened from a mail, but it is not an auth page (`agency-users` module), so it keeps the generic words for a 419 that survives the retry. If the reviewer wants it there too, it is one argument.
2. **Test 2.9 changed** (see "Found", 1): it proves the retry reached the API's 400 and that neither the 419 words nor the generic words show; it does not pin today's empty box.
3. **Test 2.5 on `main` covers `onUnauthorized` only.** `onNotFound` exists on `pl` only; its "final answer only" test is added on `pl` with the merge.
4. **Test 2.3 also covers a network failure**, and each status is its own test (one negation per value, the positive control being test 2.1).
5. **A 419 from the preflight itself is also retried once.** The preflight is a GET, which Laravel's CSRF check never refuses, so this cannot happen; the test written for it was removed rather than adding code for an impossible case.
6. **Tech-debt rows on `main` continue `pl`'s numbering** (225 onward; `pl` holds rows up to 224, `main` up to 39), so the merge of `main` into `pl` keeps one numbering.

## Found (older than AH-124, not changed)

1. **The reset-password page shows no words for an invalid or expired link.** The API answers 400 `auth.password.invalid_token` with its pointer on the `token` field; `extractFieldErrors` puts it under `token`, which the page does not draw, and the page then skips its message box (`apps/main/src/modules/auth/pages/ResetPasswordPage.vue:65-73`, since `1c514579`). Seen in the browser (the failure picture of the first run of test 3). Production has it. **Tech-debt 226.**
2. **Croatian, Slovak and Slovenian `auth.json` carry Czech words** (for example `ui.errors.network` in `hr` and `sl` is a Czech sentence). The existing tech-debt entry on mixed Slavic strings (AH-046) named `creator.json` only; a dated line is added there.

## Pictures

Read, line by line: the failure picture of the first run of test 3 (the reset form filled, no words, no spinner) and the two failure pictures of the third browser break-revert (verify email and reset password each showing "Something went wrong. Please try again."). **Not read:** the failure pictures of the first two browser break-reverts and of the very first run (each later run cleared them before they were opened; their logs were read).

## Not run, not read, not proven

- **Not run:** staging; a real iPhone; a production build (ruling Q6); WebKit and Firefox for the new spec (the config has a Chromium project only); the Audit, Erasure and Tenancy folders locally (ruling b); the whole `apps/main` Vitest suite and Playwright suite locally (CI runs them).
- **Not read:** production's `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` and the web build's `VITE_API_BASE_URL` (names only, as in the plan).
- **Not proven:** the cause (above); that the retry cures the fault on staging and on an iPhone (walk steps 1 to 3); how often production users hit it (419s never reach Sentry, tech-debt 225).

## Walk (Pedram, from the plan, section 5)

1. iPhone, Gmail app: a new creator's verify link opens to "Your email is verified. You can sign in."
2. Before and after (ruling c): a private Chrome window on the Mac, `https://platform-stage.engine-c.com/auth/verify-email?token=abc`. Once today, before any deploy: "Something went wrong. Please try again." After the staging deploy, a new private window: at once "This verification link is invalid. Request a new one."
3. Private window: forgotten password, the reset link from the mail, a new password: works on the first try.
