# Two fixes, one plan: the brief for an accepted applicant (pl) and AH-124, a mail link that fails on a fresh browser's first visit (main, then pl)

**Status: PLAN, APPROVED 2026-12-16** (the reviewer read it in full; Pedram's go). Written 2026-12-16 by the implementing agent (Claude Code).

## Rulings (2026-12-16, the reviewer, relayed by Pedram)

- **Q1.** The dialog line as written: "{name} applied and has not been told yet. Sending the brief tells them they are confirmed."
- **Q2.** Retry only. App.vue's impersonation probe is not touched.
- **Q3.** Own words for a 419 that survives the retry, on the auth pages only, naming no product: "We could not check this link in this browser. Open the link from the email again. If it still does not work, copy the link and open it in your usual browser."
- **Q4.** AH-124 on `main` first (in a worktree), then `main` merged into `pl`, then fix 1 on `pl`. Two pushes, each on Pedram's word.
- **Q5.** The proof of 2026-12-16 was made in the Claude desktop app's built-in browser on Pedram's Mac: a **Chromium** engine, a profile with no cookies for staging, against staging. First visit: 401 and 419, the generic message; second visit: 400, the right message. So the fault is **not WebKit only**: a fresh Chromium hits it on staging. Explanation 1 (overlap, production build, two hosts) gains weight; explanation 2 is not needed to explain it. The fix does not change.
- **Q6.** No local production build.
- **Q7.** Sentry's ignore of 419 stays. A tech-debt row: 419s are invisible in Sentry; decide after AH-124 ships whether to count them.
- **a.** Before building, the files listed as not read are read.
- **b.** Local checks: the Audit, Erasure and Tenancy folders are NOT run locally (both fixes are web only, plus one server test file); CI runs them at each push. Everything else of §7 stays: the client and auth unit tests, the hand-off folder on `pl`, the i18n parity specs, the named browser specs each alone, the static checks.
- **c.** Walk step 2 is a before-and-after (rewritten in §5).
- **d.** The impersonation claim page has the same shape; the retry covers it. It goes in the review's list of what the fix covers, with no walk step.
- **e.** The user guide: after fix 1's screens are built, `make.sh` and `build.sh` are run, every changed picture read, and Pedram rebuilds the locked site himself.
- **f.** Break-reverts for every test of the plan, recorded. "Not run" and "not proven" where true. The cause of AH-124 stays "not proven" until walk step 1 on a real iPhone; the review says so.
- **Order and stops:** step A, step B's checks, STOP for the push of `main`, CI job by job; then C, D, E on `pl`, STOP for the push of `pl`, CI; then the two deploy messages for the colleague, sent when Pedram decides.

## Rulings of 2026-12-17 (the reviewer, relayed by Pedram, before the push of `main`)

- **Reset password, tech-debt 226:** fixed in AH-124, on `main`, as display only (the page shows the server's own words for an expired, an invalid and a used link; the button usable again); one unit test per case and one browser case. Built: `3e323a96`; 226 closed.
- **The invitation pages get the new words:** a 419 that survives the retry shows "We could not check this link in this browser…" on the agency and editor invitation page (`/accept-invitation`) and for the creator's invitation. **Pedram's choice** (the creator's invitation page only reads; its write is the sign-up): the words show on `/sign-up` only when it was opened from a creator's invitation. Built: `3e323a96`.
- **Croatian, Slovak and Slovenian holding Czech text:** stays in tech-debt for PL-10; no change now.
- **Deploys:** staging first, for both fixes; ONE deploy message for the colleague (staging, the `pl` tip, both fixes). **No production deploy message for AH-124 until Pedram has walked both fixes on staging and asks for it.** The deploy log's PENDING production entry for AH-124 says "waits for the staging walk".
- **Pushes:** `main` pushed by Pedram's word on 2026-12-17 (`c63fc956`, CI run 50058967718 green).

## 0. Where this started

- Branch `pl`, working folder clean. `git rev-parse HEAD` = `089b3e4250cf9384e43c9489f94c0ed010969c5d` (the tech-debt row 224 commit, unpushed on purpose).
- `git status -sb` printed `## pl` with no "ahead" count, because `pl` has no tracking branch on this Mac (already recorded in the deploy log, 2026-12-15). `git rev-list --left-right --count origin/pl...HEAD` = `0 1`: one commit ahead, as expected.
- After `git fetch origin` (read only): `origin/main` = `09169b5a`, `origin/pl` = `a4abc6e2`. `git log origin/pl..origin/main` is empty: main has nothing that pl lacks.

**What I read.** In full: `CLAUDE.md`, `docs/CURSOR-INSTRUCTIONS.md`, `docs/WORKING-PROCESS.md`, `docs/ACTIVE-PHASE.md`; `docs/PROJECT-WORKFLOW.md` §1 to §3, §5.34 to §5.41, §12, §13. Skimmed: `docs/runbooks/deploy-log.md` (WHERE WE ARE, the STAGING entries from 2026-12-07 to 2026-12-15); `docs/reviews/production-line-sprints.md` (headings, PL-6.2 part); `docs/reviews/pl-6-2-plan.md` (send steps, gates G1 to G16, seeder); `pl-6-2-review.md`, `pl-6-2-design-differences.md`, `pl-6-1-review.md` and `pl-6-2-break-reverts.md` (only the lines about the untold applicant); `docs/tech-debt.md` (rows 100, 109, 223, 224, and the CSRF row). **Not read:** `RESUMPTION-TEMPLATE.md`, `feature-flags.md`, `security/tenancy.md`, `02-CONVENTIONS.md`, `07-TESTING.md`, `08-DATABASE-EVOLUTION.md`, the rest of `tech-debt.md` from row 100 on, the titles of `docs/00` to `docs/10`. None of the not-read files decides anything below; I will read them before building.

---

## FIX 1. The brief cannot be sent to an accepted applicant

### 1a. The reviewer's reading is confirmed

**Why the block is hidden.** One line on the web: `apps/main/src/modules/strategy/handoffLogic.ts:70`, `showsHandoff()` returns false when `row.not_told_yet === true`, pinned by `handoffLogic.spec.ts:96` ("shows nothing for a not-told applicant"). It came in with the PL-6.2 send commit `114976e5`. I found **no ruling, plan line or review line that asks for it**: the PL-6.2 plan says the opposite (send lifts the marker, `pl-6-2-plan.md` §6 step 5 and step 7: the brief notice is how "an accepted applicant is told **first**"; gate G1 is about the time **before** send). It reads as a guard against showing anything to an untold applicant, applied to the agency's own card by mistake. Nothing on the web reads `not_told_yet` to hide a brief anywhere else.

**What the server does (read, and run once).** The server already treats an untold applicant as a creator like any other:

- Accepting an application on a campaign for a wave creates the assignment as `contracted` plus a hidden marker, and sends nothing (`apps/api/app/Modules/Campaigns/Services/WaveApplicantCandidates.php:33-49`).
- Readiness needs the assignment `accepted` or `contracted`, the client's yes, and every live script approved; it never looks at the marker (`apps/api/app/Modules/Strategy/Handoff/HandoffReadiness.php:86-106`).
- Send lifts the marker (`revealed_at`, `reveal_reason = brief_sent`) and sets `confirmed_at` (`HandoffSendService.php:539-552`), then notifies the creator.

**Reproduced on the server, not in a browser.** Not on the walk stack: the walk database `pl8_walk` is off limits. Instead a probe test (written in the scratchpad, copied into `apps/api/tests/Feature/ZzProbe/` for one run on SQLite in memory, then deleted; `git status` clean after) took the real route: an applicant applies, the agency accepts through the accept route, the creator is put in a wave slot, one script is approved, the client approves the creator (recorded on the client's behalf). Results:

| Call                                 | Answer                                                                                                                  |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------- |
| Creators step, the slot              | `status: confirmed`, `detail: contracted`, `not_told_yet: true`, `handoff: {ready: true, reasons: [], state: not_sent}` |
| Brief preview (agency admin)         | 200, `ready: true`, no reasons                                                                                          |
| Send (agency admin)                  | **201**                                                                                                                 |
| The marker after send                | `revealed` yes, `reveal_reason: brief_sent`, `confirmed_at` set                                                         |
| Creator notices                      | one `handoff.brief_sent`                                                                                                |
| The creator's brief route after send | 200                                                                                                                     |

So **the server does not refuse; only the card hides the way to send.** The card in a browser: **not run** (no browser stack built for this; what it shows follows from `showsHandoff()` above and matches the report).

**Other places that read "not told yet", or count this creator:**

| Place                                                                                       | Today                                                                                                      | Needs a change?                                                |
| ------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| Wave card, Creators step (`WaveCreatorCard.vue`)                                            | "Not told yet" chip; the Brief block hidden by `showsHandoff()`                                            | **Yes**, the one rule                                          |
| Send dialog (`HandoffSendDialog.vue`)                                                       | no line for this case                                                                                      | **Yes**, one new line                                          |
| Board card drawer, Detail tab (`WaveHandoffDetail.vue`, server `HandoffAssignmentNode.php`) | already shows the brief chip ("Ready to send") for the untold applicant; it has no send button for anyone  | No. Today it disagrees with the card; after the fix they agree |
| Progress, "Send the brief" (`WaveProgressFacts.php:101`, `WaveProgressPicture.php:631-637`) | already counts the untold applicant as ready, and links to the Creators step, where the button was missing | No. The fix makes that link usable                             |
| Board card face (`BoardCard.vue`), campaign Creators tab (`CampaignDetailPage.vue`)         | wording only ("Accepted" for `contracted` on a wave); no brief part                                        | No                                                             |
| Creators step bar's counts (`CreatorsStep.vue`, `WaveCreatorStepState`)                     | count status and the client's yes; nothing about the brief or the marker                                   | No                                                             |
| Not-selected dialog (`NotSelectedDialog.vue:46`) and the agency chat lines                  | read `not_told_yet` for their own purpose                                                                  | No                                                             |

### 1b. Proposal

1. `showsHandoff()`: drop the `not_told_yet` condition. The Brief block (chip, reasons, "Send brief" for admin and manager) shows for an untold applicant as for any creator. Staff still see the state and no button (`actionsFor()`, unchanged).
2. The Send dialog: when the row has `not_told_yet: true`, one quiet line above the dates: **"{name} applied and has not been told yet. Sending the brief tells them they are confirmed."** (key `app.strategy.handoff.dialog.untold`; `{name}` is the label the dialog already uses).
3. Nothing reaches the creator before Send: the screens add no request; the server is unchanged. The existing canaries stay as they are and are run (below).
4. No server change. The "Not told yet" chip stays until the brief is sent (it disappears by itself: the marker is lifted on send).

**New string (1):** `app.strategy.handoff.dialog.untold` in all 24 `apps/main/src/core/i18n/locales/*/app.json`; `en` written by hand, the other 23 machine-written and said so in the review.

**Related, not in scope:** tech-debt row 223 (the Accept box still promises "a standard invitation" on a campaign for a wave). It is the same creator's first step; wording for PL-10. I mention it so the walk does not report it as new.

### Files (fix 1)

- `apps/main/src/modules/strategy/handoffLogic.ts` (one condition) and `handoffLogic.spec.ts`
- `apps/main/src/modules/strategy/components/HandoffSendDialog.vue` (one line) and its spec
- `apps/main/src/modules/strategy/components/WaveCreatorCard.vue`: no code change expected; its spec gains a case
- 24 `app.json` locale files
- `apps/api/tests/Feature/Modules/Strategy/Handoff/Pl62SendTest.php`: one new case (test only)
- `apps/portal/playwright/pl62/`: one new spec file (the PL-6.2 browser suite lives there and starts both apps)

### Tests (fix 1), each with its break-revert

| #   | Test                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               | What it pins                                                                    | Break (then restore, then `git status`)                                                         |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| 1.1 | `handoffLogic.spec.ts`: the case at `:96` is **changed** to "shows the brief block for a not-told applicant"; a positive control stays (a `declined` card with nothing sent still shows nothing)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | the new rule                                                                    | put `row.not_told_yet === true` back: red                                                       |
| 1.2 | `HandoffSendDialog` spec: the line shows for `not_told_yet: true`; it is absent for a told creator (one negation per case)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | the dialog line                                                                 | remove the `v-if` condition: the negative case goes red; remove the line: the positive goes red |
| 1.3 | `WaveCreatorCard` spec: an untold, ready row shows "Send brief" for admin and manager, none for staff                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | the card                                                                        | restore the old `showsHandoff()`: red                                                           |
| 1.4 | `Pl62SendTest` new case, the probe made permanent: accept through the route, ready, send 201, marker lifted with `brief_sent`, `confirmed_at` set, one creator notice, the creator's brief 200                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | the server path the screens now rely on (no server change, but it was unpinned) | in `confirmMarker()` skip the reveal: red                                                       |
| 1.5 | **Unchanged and run:** `Pl62UntoldCanaryTest`, `Pl61CanaryTest` (an untold applicant learns nothing before send)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | canary stays green                                                              | none (unchanged tests; their plants are in `pl-6-2-break-reverts.md`)                           |
| 1.6 | New browser spec `apps/portal/playwright/pl62/pl62-applicant.spec.ts`: the whole path. Creator applies; agency accepts; creator added to the wave; script approved; client approves the creator in the portal. Agency's card: "Not told yet" and "Ready to send". **Before Send:** the creator's own pages show the application as pending and no campaign, brief or "Confirmed" (read through the creator's screens, not only the API), and no request to a brief route was made by the agency page before the click. Send dialog shows the new line; Send. **After:** the card reads "Confirmed" and "Brief sent"; the creator signs in and sees "Confirmed" and the brief. Both widths (1600, 390) for the card | the report, end to end                                                          | restore the old `showsHandoff()`: the spec goes red at "Send brief"                             |

### PROD-DATA RISK (fix 1): NONE

Web only, on `pl`, behind the hand-off flags (all off on production; nothing from `pl` is on production). No migration, no server code, no data command. The button it shows calls the send route that exists today; that route writes what it writes for any creator (brief, version, marker, calendar entry, card move, audit row, notice). A test file is added on the server side; no runtime change there.

---

## FIX 2. AH-124: a link from a mail fails on the first visit of a fresh browser

### 2a. What I found

**The client (`packages/api-client/src/http.ts`).** In cookie mode every state-changing call (POST, PUT, PATCH, DELETE) makes its own CSRF preflight, `GET /sanctum/csrf-cookie`, awaits it, then reads `XSRF-TOKEN` from `document.cookie` and sends it as `X-XSRF-TOKEN` (`:172-179`, `:203-207`). One preflight per call, never shared, no retry. A 419 is thrown like any other error (`:231-250`). Bearer mode (the phone app) has no cookies and no CSRF: unaffected.

**The 401 in the reviewer's console is most likely not `/me`.** `/auth/verify-email` has no router guard (`apps/main/src/modules/auth/routes.ts:133-138`; guards run only when a route names them, `apps/main/src/core/router/index.ts:41-59`), so the boot's `/me` is not called there. The call that does run on every page is App.vue's impersonation probe, `GET /api/v1/auth/impersonation/status` (`apps/main/src/App.vue:46-48`), 401 for a visitor. My local network log shows exactly that pair: the probe's 401 and the page's preflight and POST.

**What a cookie-less browser does.** Each cold request with no cookie makes the API start a new session and write a new `XSRF-TOKEN` (`statefulApi()`, `apps/api/bootstrap/app.php:111`). So on a first visit the probe and the preflight each mint their own session and token, at nearly the same time. Which pair the POST carries depends on the order in which the two answers land, and on the browser making the token cookie visible to the page before the POST leaves. On a second visit the browser already holds a session, every request reuses it, the token is the same whichever copy is read, and the POST passes. Both explanations fit "first visit fails, second works":

1. **Overlap.** In a production build the page's `onMounted` and App.vue's `onMounted` run in the same tick (a child mounts first), so the preflight and the probe leave together. If the probe's answer lands after the preflight's but before the POST leaves, the POST carries the probe's session and the preflight's token: 419.
2. **WebKit's cookie view lagging.** On iPhone every browser, Gmail's in-app one included, is WebKit. WebKit keeps the page's view of cookies (`document.cookie`) apart from its network cookie store and syncs it lazily, so right after the preflight the page can read no token or an older one: 419.

**Reproduced locally? Partly; the cause is NOT proven.** A local two-host stack: the API on `api.ah124.localhost:8124` (throwaway SQLite file `ah124_e2e.sqlite` in the scratchpad, every setting given for that one command, cookie domain `.ah124.localhost`, four PHP workers so requests run side by side), the web app's dev server on `platform.ah124.localhost:5124`, a Playwright script opening `/auth/verify-email?token=<invented>` in fresh contexts. Both servers were stopped by their recorded ids afterwards and the database file deleted.

| Engine   | Delay added        | Fresh contexts | First visit                                              | Second visit |
| -------- | ------------------ | -------------- | -------------------------------------------------------- | ------------ |
| Chromium | none               | 3              | 400, "This verification link is invalid", 3 of 3         | the same     |
| Chromium | 150 ms per request | 3              | 400, 3 of 3                                              | the same     |
| Chromium | 400 ms per request | 3              | 400, 3 of 3                                              | the same     |
| WebKit   | none               | 4              | **401 + 419, "Something went wrong. Please try again."** | **the same** |

- Chromium: **not reproduced.** On the dev server the page's chunk loads later than App.vue, so the probe's answer always landed before the POST left. A production build was **not run** (a build would make Vite read settings files I have not checked; see Q6).
- WebKit: the console and the message match the report, **but** WebKit stored no cookie at all for my local `.localhost` cookie domain (its cookie jar was empty after every visit), so it failed on the second visit too. That is an artifact of the local set-up, **not** staging's cause. It proves only that a 419 ends in the generic message.
- Not run: staging, a real iPhone, a production build.
- **Ruling Q5 (2026-12-16):** the reviewer's staging proof was made in a Chromium engine (the Claude desktop app's built-in browser, a profile with no staging cookies): first visit 401 + 419 and the generic message, second visit 400 and the right message. So a fresh Chromium hits the fault on staging; explanation 1 (overlap, production build, two hosts) gains weight, explanation 2 is not needed. The local Chromium runs above passed because the dev server loads the page later than App.vue; a production build was not run (Q6).

**A 419 is safe to resend: the CSRF check runs before anything acts.** Read from the running app (`route:list`, and the router's sorted middleware for `auth.email.verify`): `EnsureFrontendRequestsAreStateful` comes first and, inside it, `EncryptCookies`, `AddQueuedCookiesToResponse`, `StartSession`, `ValidateCsrfToken`, `AuthenticateSession`; only after it come `ThrottleRequests:auth-ip`, `SubstituteBindings`, `EnforceImpersonation`, `SetLocale` and the controller. The global middleware before it (`UsePortalSession`, `UseAdminSessionCookie`, proxies, CORS, trimming) only renames cookies or reads headers. So a 419 means no throttle hit, no binding, no controller; the only write is the new session's own row. Nothing in `apps/api/app` answers 419 on its own (searched); 419 comes only from the framework's CSRF check. The body is Laravel's plain `{"message": "CSRF token mismatch."}`, not the API's error envelope, so the client sees status 419 with the code `http.invalid_response_body`: the retry must key on the **status**.

**A side finding: production would not have told us.** `apps/api/config/sentry.php:73` ignores `TokenMismatchException`, so no 419 has ever reached Sentry. How often production users hit this is unknown (Q7).

**The portal already has this retry.** `apps/portal/src/api/portalApi.ts` (PL-8 Part P, on `pl` only): a POST refused with 419 is sent once more with a fresh token, never a third time. The portal's mail links (joining, sign-in by code) are covered on `pl`; the portal does not exist on `main`. The proposal below brings the agency, creator and admin apps to the same rule.

**Pages that a mail opens, and when they write:**

| Page (app)                                                                                | Write at once on load?                                                     | Exposed                                      |
| ----------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | -------------------------------------------- |
| Verify email, `/auth/verify-email` (main)                                                 | **yes**, POST `/auth/verify-email` in `onMounted`                          | **yes, the report**                          |
| Impersonation claim, `/impersonation/claim` (main; opened from the admin app, not a mail) | **yes**, POST `/auth/impersonation/claim` in `onMounted`                   | yes, same shape                              |
| Reset password, `/auth/reset-password` (main)                                             | no: a form; the POST is on submit                                          | only under explanation 2, at the first write |
| Agency and editor invitation, `/accept-invitation` (main)                                 | no: on load `/me` and a GET preview; accept or create account on a click   | as above                                     |
| Creator invitation (magic link), `/auth/accept-invite` (main)                             | no: a GET preview; sign-up later                                           | as above                                     |
| Delete account information, `/delete-account` (main)                                      | no API call at all                                                         | no                                           |
| Portal joining and sign-in by code (portal, `pl` only)                                    | the portal's own client                                                    | already retries on 419                       |
| Admin app                                                                                 | its routes are sign-in, 2FA, settings and an error page: no mail-link page | gets the same retry, as it shares the client |

**Can production be hit?** The same code runs on production: `http.ts`'s preflight per call and App.vue's probe are on `main`, and the verify-email page is identical on both branches. Whether production's settings give the same two-host, shared-cookie shape: the settings that decide it are `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE`, `FRONTEND_MAIN_URL` and `VITE_API_BASE_URL` in the web build (names only; values not read). Explanation 2 does not depend on them. So: **production can be hit; not proven on production.**

### 2b. Proposal

1. **In the shared client (`http.ts`), cookie mode only:** a state-changing call answered **419** makes **one** fresh preflight and sends the **same** request **once** more (same method, path, body, headers; a new token read). A second 419 is thrown as today. Any other answer, network failure or a 419 on a GET is thrown at once, unchanged. The `onUnauthorized` and `onNotFound` hooks fire once, on the final answer only. No change in bearer mode. Safe because a 419 is answered before anything acts (above). It cures both explanations: after the first exchange the browser holds a session, and the second preflight returns that session's token.
2. **Ordering the probe and the page: not proposed as the fix.** Holding back App.vue's probe on public auth pages (or making the page wait for it) removes explanation 1 only; explanation 2 has no second request to order. The retry covers both. If the reviewer wants belt and braces, the smallest form is "App.vue skips the probe on `meta.layout === 'auth'` pages", but it changes a probe used for the impersonation banner and needs its own walk (Q2).
3. **Own words for a 419 that survives the retry: yes, recommended.** Today the page says "Something went wrong. Please try again." and the person tries the same thing. Proposed, on the auth pages only (they share `resolveErrorMessage`, `apps/main/src/modules/auth/composables/useErrorMessage.ts`): status 419 maps to a new key `auth.ui.errors.security_check`: **"We could not check this link in this browser. Open the link from the email again. If it still does not work, copy it into Safari or Chrome."** In all 24 `apps/main/src/core/i18n/locales/*/auth.json`; `en` by hand, 23 machine-written and said so. The admin app keeps its words (it has no mail-link page; Q3).

### Files (fix 2)

- `packages/api-client/src/http.ts` and `http.spec.ts`
- `apps/main/src/modules/auth/composables/useErrorMessage.ts` and its spec (419 → the new key)
- 24 `auth.json` locale files
- a new browser spec: on `main` in `apps/main/playwright/specs/ah124-mail-link-first-visit.spec.ts`; it reaches `pl` with the merge
- `docs/reviews/adhoc-changes-log.md` (AH-124 entry), `docs/runbooks/deploy-log.md` (PENDING production entry, and the staging list)

### Tests (fix 2), each with its break-revert

| #    | Test (Vitest, `http.spec.ts`, mocked transport)                                                                                                                                                                                                                                                                                                    | Break                                                                                                          |
| ---- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| 2.1  | 419 then 204: resolves; exactly 2 preflights and 2 POSTs; the second POST carries the token from the second preflight's cookie                                                                                                                                                                                                                     | remove the retry: red                                                                                          |
| 2.2  | 419 twice: throws an `ApiError` with status 419; exactly 2 POSTs, never a third                                                                                                                                                                                                                                                                    | make the retry a loop (or allow two retries): red                                                              |
| 2.3  | No retry on 400, 401, 403, 404, 422, 429, 500 and on a network failure: one POST each (one assertion per value, no grouped negation)                                                                                                                                                                                                               | retry on any error: red                                                                                        |
| 2.4  | No retry for a GET answered 419; no retry in bearer mode (and no preflight there)                                                                                                                                                                                                                                                                  | drop the method or mode condition: red                                                                         |
| 2.5  | Hooks: 419 then 401 fires `onUnauthorized` once; 419 then 404 fires `onNotFound` once; a 419 then 204 fires neither                                                                                                                                                                                                                                | fire the hook on the first answer: red                                                                         |
| 2.6  | `useErrorMessage` spec: status 419 gives `auth.ui.errors.security_check`; a 400 still gives its own code's words (positive control)                                                                                                                                                                                                                | remove the mapping: red                                                                                        |
| 2.7  | Browser spec, a context with no cookies (Chromium, the one browser CI runs): **verify email** with an invented token; the first POST is made to answer 419 by the test (Playwright route, once), the retry reaches the API, the page shows "This verification link is invalid", and the network log shows preflight, POST 419, preflight, POST 400 | remove the retry: red (the page shows the 419 words)                                                           |
| 2.8  | The same spec, both POSTs made to answer 419: the page shows the new words, exactly 2 POSTs                                                                                                                                                                                                                                                        | make the retry a loop: red                                                                                     |
| 2.9  | The same spec, a second mail link: **reset password** from a context with no cookies, first POST forced to 419, the retry reaches the API and the page shows the API's normal answer for an invented token                                                                                                                                         | remove the retry: red                                                                                          |
| 2.10 | Positive control, no forcing: a fresh context opens verify email and gets the 400 words with no 419 in the log                                                                                                                                                                                                                                     | none (it passes today in Chromium, see the table above; it guards against a retry that breaks the normal path) |

Why forced: the fault does not happen in Chromium on a local stack, and CI runs Chromium only, so a test that waits for a real 419 would never be red. Forcing the first answer to be 419 tests exactly the client's new behaviour in a real browser. That it cures the real fault on an iPhone is proven only on staging (walk step W8).

### PROD-DATA RISK (fix 2): NONE

Web only (a shared client package built into the agency/creator web app and the admin app). No migration, no server change, no data command. The retry re-sends only a request the server refused before acting; its one side effect is at most one more anonymous session row, which expires as any session does.

---

## 3. Branches, order, and how the two stay together

- **Fix 1 is `pl` only.**
- **Fix 2 (AH-124) is a production fault.** The request code in `http.ts` is the same on both branches; the file differs only by additions on `pl` (`put`, `responseType`, `onNotFound`; `git diff origin/main HEAD -- packages/api-client/src/http.ts`: 31 lines added, 2 changed). The verify-email page, `useErrorMessage.ts`, the impersonation claim page and the admin client are identical on both. `http.spec.ts` differs (pl has 88 more lines). `App.vue` differs only by the editor layout.
- **Order (proposed):**
  1. Build AH-124 **on `main`** (in a separate worktree, so `pl`'s working folder is never switched), commit there, run the checks below, push `main` with Pedram's word, wait for CI green at that tip.
  2. **Merge `main` into `pl`** (the standing weekly merge; a merge, not a cherry-pick, so both branches hold the same commit and `git log pl..main` reads empty). Resolve the expected small conflict in `http.ts` and `http.spec.ts` once.
  3. Build fix 1 on `pl` on top of the merge.
  4. One push of `pl` with Pedram's word: it carries `089b3e42`, the merge, and fix 1. Wait for CI green.
- **Keeping them from drifting:** after step 2, `git log origin/pl..origin/main` must be empty, and `git diff origin/main origin/pl -- packages/api-client/src/http.ts` must show only the `pl`-only additions listed above, which I will paste in the review. The retry's tests (2.1 to 2.5) live in the same spec file on both branches.
- **If the reviewer prefers one branch at a time** (AH-124 first, `pl` a day later): the order above already allows it.
- Two pushes in all (one to `main`, one to `pl`), not one. That is the only way a production fix reaches `main`. They do not cancel each other's CI (different branches; WORKING-PROCESS §4.1 item 14).

## 4. What the colleague deploys

- **AH-124 to production:** the web apps only: the agency/creator web app (`apps/main`) and the admin app (`apps/admin`), both rebuilt from `main`. No API deploy, no migration, no setting, no worker, no snapshot needed (no migration or data command; I will say so in the PENDING entry). The phone app is not affected (bearer mode) and needs no new build.
- **Staging (both fixes):** the `pl` tip, web apps only: `apps/main` and `apps/admin`. The portal is unchanged. No migration, setting or worker. The API need not be redeployed, but deploying it from the same tip changes nothing either.

## 5. What Pedram walks: one list, in order

Staging, after the colleague's deploy, flags as they are now (the hand-off flags on for the walk agency).

1. **(AH-124)** On the iPhone, sign up a new creator with an address you can read in Gmail. Open the mail **in the Gmail app** and tap the link (its in-app browser). Expect: "Your email is verified. You can sign in.", never "Something went wrong. Please try again.".
2. **(AH-124), before and after (ruling c).** On the Mac, a **private Chrome window**, against staging, open a verify link with an invented token: `https://platform-stage.engine-c.com/auth/verify-email?token=abc`. **Once TODAY, before any deploy:** expect the fault as it is, "Something went wrong. Please try again." **After the staging deploy,** again in a new private Chrome window: expect at once "This verification link is invalid. Request a new one.", no reload.
3. **(AH-124)** Private window: forgotten password for a test account, open the reset link from the mail, set a new password. Expect: it works on the first try.
4. **(Fix 1)** As agency admin: a campaign for a wave; a creator applies; accept the application. Expect: nothing reaches the creator (no mail, no notice; their application still reads as pending).
5. **(Fix 1)** Add the creator to the wave, approve a script, approve the creator for the client (portal or "Record on the client's behalf"). On the card: "Not told yet" **and** the Brief block, "Ready to send", with "Send brief".
6. **(Fix 1)** Sign in as a staff member of the same agency: the Brief block shows the state, no "Send brief".
7. **(Fix 1)** As admin, open "Send brief". Expect the new line: the creator applied and has not been told; sending tells them they are confirmed. Close without sending, and check again as the creator: still nothing.
8. **(Fix 1)** Send. The card reads "Confirmed" and "Brief sent"; "Not told yet" is gone. As the creator (web or phone): one notice "Your brief for … is ready", the campaign reads "Confirmed", the brief opens.
9. **(Fix 1)** Progress page of the wave: before step 8 "Send the brief" counted this creator and its link now lands on a card with the button; after step 8 it no longer counts them.

## 6. The user guide

Fix 1 changes these pictures and their words: **05-03** (agency creators: the untold card now has the Brief block; the line at `05-creators-and-scripts/03-agency-creators.md:52` changes), **05-02** (only if the walk data shows the untold creator's card in the frame; to be checked), **07-02** (hand-off dates and notes, the card list), **07-03** (send brief: the new line when the creator is an untold applicant, if the guide's creator is one), and **07-04** (not selected: Nina Holub applied and was accepted; if she is untold in the guide's data, her card now shows a Brief block next to "Not told yet"). After the screens are built, `apps/main/tools/user-guide/make.sh` and then `build.sh` are run again, and every changed picture is read line by line. Fix 2 changes no picture.

## 7. Build order and size

| Step | Branch          | Content                                                                                                                                                                                         | Size                                                             |
| ---- | --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------- |
| A    | main (worktree) | `http.ts` retry, `http.spec.ts` (2.1 to 2.5), `useErrorMessage` 419 words (2.6), 24 `auth.json`, browser spec (2.7 to 2.10), AH-124 log entry, deploy-log PENDING entry; break-reverts recorded | about 60 lines of code, 150 of tests, 24 one-line locale changes |
| B    | main            | local checks (below), push with Pedram's word, CI green cited                                                                                                                                   |                                                                  |
| C    | pl              | merge `main` into `pl`; resolve `http.ts` and `http.spec.ts`; re-run the client tests                                                                                                           | small                                                            |
| D    | pl              | fix 1: `showsHandoff()`, the dialog line, 24 `app.json`, specs 1.1 to 1.4, browser spec 1.6                                                                                                     | about 10 lines of code, 200 of tests                             |
| E    | pl              | guide pictures (make.sh, build.sh), review file, break-reverts file, sprint record, deploy-log staging entry, tech-debt rows if any                                                             | docs                                                             |
| F    | pl              | local checks, one push of `pl` (carries `089b3e42`, the merge, fix 1) with Pedram's word, CI green cited                                                                                        |                                                                  |

**Local checks before each push** (one at a time, foreground, the database printed before each run; never `catalyst-*` or `pl8-walk-*`):

- ~~Audit, Erasure and Tenancy folders~~: **not run locally, by ruling b**; CI runs them at each push.
- Vitest by file with 2 workers: `packages/api-client` (`http.spec.ts`), the `useErrorMessage` spec, the hand-off specs, the i18n parity specs.
- `pl`: `tests/Feature/Modules/Strategy/Handoff` (SQLite), because fix 1's server test goes there and the canaries live there.
- Browser specs: on `main`, the new spec plus the specs that open the auth pages (`failed-login-lockout-and-reset.spec.ts`, `invitations.spec.ts`, `invitations-error-paths.spec.ts`), each alone. On `pl`, a screen changes, so every browser spec of the current sprint, each alone on its own throwaway database (item 11), plus `pl61`, `pl62` (with the new one) and `pl63`, which hold the untold applicant.
- Larastan, Pint, `vue-tsc`, ESLint, Prettier on the touched packages.
- No `package.json` script changes; no native plugin; no feature flag; no migration; no route (so the Waves route-count folder is not required, but it is cheap and I will run it on `pl`).

## 8. Questions for the reviewer

- **Q1.** Fix 1: is the dialog line's wording right: "{name} applied and has not been told yet. Sending the brief tells them they are confirmed."?
- **Q2.** Fix 2: retry only (recommended), or retry plus App.vue skipping the impersonation probe on auth pages?
- **Q3.** Fix 2: the own words for a 419 that survives the retry: yes, on the auth pages only, with the wording in 2b? Should "Safari or Chrome" be named (true for iPhone and Android, but names products)?
- **Q4.** Branches: AH-124 built on `main` first, then `main` merged into `pl` (recommended), and two pushes, not one?
- **Q5.** Which browser did the reviewer use for the 2026-12-16 proof (Safari, Chrome, other)? If Safari, explanation 2 gains weight; the plan does not change.
- **Q6.** A production build of the web app locally, to test explanation 1 in Chromium, would make Vite read the settings files of the chosen mode. Skip it (recommended; the forced-419 spec covers the client), or run it with a mode whose files I first confirm do not exist?
- **Q7.** Sentry ignores 419 (`config/sentry.php:73`). Leave it so (recommended for now; a separate AH if we want a count), or count 419s some other way after AH-124 ships?

## 9. Not run, not read, not proven

- **Not proven:** the cause of AH-124 on staging. Two explanations fit; neither reproduced faithfully here (Chromium passes locally; the WebKit failure here comes from my local cookie domain). The fix is chosen because it cures both.
- **Not run:** the wave card in a browser for fix 1 (the server path was run); a production build; anything on staging or on a phone; the walk stack (off limits).
- **Not read:** see "What I read" at the top.
