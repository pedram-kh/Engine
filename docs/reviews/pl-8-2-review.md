# PL-8 Stage 1 Part 2 — review (Submit, feedback to the editor, send again, the library, mails; rulings R.5.1 to R.5.11)

Branch `pl`. Implementing agent: Claude Code. Prompts: "PL-8 STAGE 1 PART 2" and "PL-8 STAGE 1 PART 2, CONTINUED: LOCK PROOFS, THE
REMAINING TESTS, DOCUMENTS, PUSH". Start: `origin/pl` at `93638591` (CI run `48444402653`, **red**, below). Plan: `pl-8-plan.md`
(rulings R.5.1 to R.5.11 and the Part 2 choices in §R.5 and §R.6). No screens in this part. Pedram's walk stack was stopped and not
started again.

## PROD-DATA RISK for PL-8 Stage 1 Part 2

**⚠️ rows only, only with `client_ad_review_enabled` on; no new migration; three unpushed PL-8 migrations changed in `down()` only.**

- **Migrations:** Part 2 adds none. Ruling R.5.8 changed the `down()` of the three Part 1 migrations `2026_12_09_100504` to `100506`
  (drop the foreign key by column on SQLite, by name elsewhere); `up()` is unchanged to the character. No server has run them
  (staging at `d710c0cf`; production on `main`). Rehearsal up, down, up on PostgreSQL 16, 17 and 18 after the change: exit 0,
  fingerprints unchanged from Part 1 (`8db0cfe5a73697451ec98de56e71605c`, 3437 facts, on 16 and 17; `a41ef5f66c455ebb1a3e94d215b01f81`,
  4463 facts, on 18).
- **Rows, only with the flag on** (off at deploy; only Pedram flips it): `client_ad_submissions`, `client_ad_batch_items` (send again),
  `editing_ad_decisions`, `editing_rounds`, `editing_comments` (agency replies; submission and round ids on client comments),
  `editing_ads` and `editing_jobs` (state words, round, revision), `board_cards` and `board_card_movements`, `notifications`,
  `audit_logs` (ids and codes only); `client_ad_drafts` rows are deleted at Submit. Mails are sent after the commit, never queued, so
  no address is written to `jobs`.
- **With every flag off:** nothing is written by Part 2 code; no mail, no bell, no board move; every new route answers "not found".
- **R.5.1 and R.5.2** write no row. **R.5.1 changes live behaviour for a request to a portal path that carries a foreign `Origin`**
  (it is now refused, 403); see "R.5.1" below for who is affected.

## What was built, by commit

| Commit     | What                                                                                                                                                                                                                                                                                                                                             |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `761704f1` | R.5.1: portal paths refuse a foreign `Origin` (403). R.5.2: the waves answer sends `X-Portal-Ads: review` with the flag on; `X-Portal-Features` unchanged; the portal reads both. CORS exposes the new header (`X-Portal-Ads` added to the exposed headers, so the browser lets the portal read it across sites).                                |
| `877fbe66` | Submit (RQ7, retry-safe), the agency's feedback read and reply, Send to editor (a `client_feedback` round, one agency decision per changed ad, forwarded comments labelled "Client"), send again, the brand's and the agency's library with play and download, the mails and bells, the board chip's client words; 24 locales (machine-written). |
| `2c19c314` | Test: the schema round trip rolls the PL-8 Part 1 migrations back first (one cause of the red CI run).                                                                                                                                                                                                                                           |
| `569da813` | Test: the PL-8 schema checks skip through `Assert` so Larastan passes (the other cause of the red CI run).                                                                                                                                                                                                                                       |
| `cdf6b8a9` | Plan: the Part 2 rulings R.5.1 to R.5.7 and the Part 2 choices.                                                                                                                                                                                                                                                                                  |
| `014b975e` | R.5.8 (`down()` on SQLite) and R.5.11 (one PL migration list; `PlMigrationListTest` fails when a PL migration file is missing from it; WORKING-PROCESS §4.1 item 12).                                                                                                                                                                            |
| `46427bc5` | R.5.9 (no withdraw after any Submit, in any sending); R.5.7 and R.5.10 pinned by tests (no behaviour change).                                                                                                                                                                                                                                    |
| `e3122be9` | Two-connection lock proofs of the client round (S1 to S7).                                                                                                                                                                                                                                                                                       |
| `c6dd4562` | Tests: names and comment canaries over every new response, mail and bell; the board chip; client-person erasure.                                                                                                                                                                                                                                 |
| `aaf959c8` | The base portal browser spec follows R.5.1 (see "Found while testing" 1).                                                                                                                                                                                                                                                                        |
| `ff4e1f77` | The two new bell types in the shared `NotificationType` and the parity pin (see "Found while testing" 2).                                                                                                                                                                                                                                        |
| (docs)     | This file, `pl-8-2-break-reverts.md`, the plan's §3.6 note, `feature-flags.md`, tech-debt 172 closed and 176 to 181, the deploy log.                                                                                                                                                                                                             |

### CI run 48444402653 (at `93638591`, the Part 1 tip): red, two causes, both fixed

1. **Backend (Pest on PostgreSQL, whole suite):** `StrategySchemaTest` failed (1 failed, 4 skipped, 6885 passed). Its round trip rolled
   back from a hand-written list that lacked the PL-8 Part 1 migrations, so it hit `create_editing_ad_versions_table.php:97` with
   tables still referenced. Fixed by `2c19c314`, then for good by R.5.11 (`014b975e`): one list, and a test that fails when it is
   incomplete.
2. **Backend quick (Larastan):** `ClientAdSchemaChecksTest.php:36` `Call to an undefined method …::markTestSkipped()`. Fixed by
   `569da813`.

The E2E jobs were **skipped** in that run (they wait for the backend), so the portal browser specs never ran in CI at `93638591`.

### Found while testing (each for the reviewer)

1. **R.5.1 broke one existing browser test.** `specs/portal.spec.ts` "an agency session is refused by the portal…" called
   `/portal/me` with the agency's own address as `Origin` and expected 401; R.5.1 now answers 403 first. CI's `e2e-portal` job runs it,
   so the push would have gone red. Fixed in the TEST only (`aaf959c8`); Pedram confirmed the push on 2026-12-10 with the ruling
   below. Break-revert O5. Re-run alone after the ruling: 11 passed (`pl82_e2e`).

   **Which answer is correct, and why (reviewer's question, 2026-12-10).** The spec runs in ONE setup only (local and CI alike: the
   portal at `http://portal.localhost:5175`, the API at `127.0.0.1:8002`, `FRONTEND_PORTAL_URL` = the portal address). In it, the
   agency's call is made the way the agency's helper always makes it: `Origin: http://127.0.0.1:5175` (`fixtures/stack.ts:62`). That is
   neither the portal's address (`portal.localhost:5175`) nor the API's own (`127.0.0.1:8002`), so **"refused" (403) is the one correct
   answer** for that call, and the test asserts exactly 403. The test does not accept either answer anywhere: its second line is a
   SEPARATE request, the same agency cookies sent with the portal's own `Origin`, and asserts exactly 401 ("not signed in"). That second
   request is what this test proved before R.5.1 (the agency's session does not sign anyone in at the portal); without it, the 403 alone
   would hide whether the portal's session check still holds. So: agency address → 403 only; portal address → 401 only. (My first
   report's words "it checks both" were unclear: two requests, one exact answer each.) The older line further down,
   `statuses.every(s => 401 || 403 || 404)`, is unchanged from PL-4.1 and is about a client session on the AGENCY API; the line after it
   pins `/me` to exactly 401.

2. **Part 2 broke the main app's type check and one unit test.** The bell types were added to the API, the route-key contract, the
   templates and the 24 locales, but not to the shared `NotificationType` union nor the parity test's exact list. `vue-tsc` failed
   (TS2353) and `i18n-notifications-parity.spec.ts` failed. These would have turned CI's frontend job red. Fixed (`ff4e1f77`). They were
   missed in the previous session because the main app's checks were not run there.

## Answers the prompts asked for

### R.5.1: which `Origin` values are accepted, in each setup

The rule (`UsePortalSession::originAllowed`), on every `api/v1/portal/*` path: accepted are **no `Origin` or an empty one**, **the
portal's own address** (`portal.url`, from `FRONTEND_PORTAL_URL`, compared as scheme + host lowercased with the default port dropped),
and **the API's own address** (`getSchemeAndHttpHost()` of the request). Everything else is refused with 403 before any session is read:
the main and admin addresses, `null`, another scheme, port or subdomain, anything not `http(s)`.

| Setup                      | Accepted `Origin`                                                                                                                                                                                                                             |
| -------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Local and CI browser specs | `http://portal.localhost:5175` (Playwright sets `FRONTEND_PORTAL_URL` to it; Vite proxies `/api` with `changeOrigin: false`, so the API's own host is also `portal.localhost:5175`); no `Origin`                                              |
| CI Pest                    | the test's `FRONTEND_PORTAL_URL`; the API's own `http://127.0.0.1:8000`/`8001`/`8002`; no `Origin`                                                                                                                                            |
| Staging and production     | whatever `FRONTEND_PORTAL_URL` holds on that server (**not read**: it is not in the repository); the API's own address as the API sees it behind the load balancer (**not proven**: depends on `TRUSTED_PROXIES`, tech-debt 168); no `Origin` |

An old portal build and a new one both send the browser's own `Origin` (the portal address), so both keep working. Tests:
`PortalOriginRuleTest` (15), `PortalCrossSiteCookiesTest` (8), the base browser spec; break-reverts R1, O1 to O5.

### R.5.2: how the portal is told about client ad review

`X-Portal-Features` is unchanged: exactly `onboarding` when onboarding is on, absent otherwise. A second header `X-Portal-Ads: review`
is sent on the waves answer when `client_ad_review_enabled` is on (`PortalWaveController.php:32-49`). An old portal build ignores the
new header and keeps reading `onboarding` exactly; the new build reads the features header as a comma list and the ads header on its
own. Proven with onboarding on and off and ad review on and off, both on: `PortalFeatureHeadersTest` (5), `portalApi.spec.ts`,
`pl6x2.screens.spec.ts` (ad review alone draws no onboarding tab). The "old build's exact test" case in `portalApi.spec.ts` checks its
own fixture only; the real answer is pinned by the API test. Tech-debt 172 closed.

**`config/cors.php` (reviewer's question, 2026-12-10).** The only change (`761704f1`) adds `X-Portal-Ads` to `exposed_headers`, next to
`X-Portal-Features`. Allowed origins, paths, methods, request headers and credentials are unchanged. What it means: the portal calls
the API across sites on staging and production, and a browser hides every response header that CORS does not expose; without this line
the new portal build could never read `X-Portal-Ads` there and would always think ad review is off (locally and in CI the portal calls
the API through Vite on its own address, so CORS is not involved and the line changes nothing). It widens nothing: it lets the portal
read one more header, on answers the portal could already read, and the header holds one fixed word. A draft of this review (never
committed) said "CORS unchanged in meaning"; that was wrong.

### R.5.7: an approved ad whose hook words change (PL-7 "Send update") — today's behaviour, pinned, not changed

(i) **In a live batch not yet submitted:** the agency side sends the ad back to its own review (PL-7). The batch keeps the sent video;
the brand still plays it, decides and can Submit. **The portal's Script tab shows the job's current script: the NEW words beside the OLD
video**, and nothing tells the brand. (ii) **With a submitted client decision:** "Send to editor" is refused (`batch.job_not_approved`)
until the agency approves the ads again; then it goes through. (iii) **Client-approved and in the library:** it stays in both libraries,
plays and downloads; the card stays Approved; send again is refused until the agency approves again, and then there is nothing new.
Pinned by `ClientAdHookChangeTest` (3). **Recommendation:** freeze the script shown to the brand at the version the sent video was made
from, and tell the agency on the batch that the words changed (tech-debt 177). Pedram to rule.

### R.5.10: retired ads in a batch — today's behaviour, pinned, not changed

A hook that leaves the script while its ad is in a batch: send again makes no new item for that ad, so its old item stays live with its
old decision. **Approved before:** visible as approved, not decidable, no comment, does not block Submit, the batch closes, stays in the
library. **Changes asked before:** visible as "changes requested" for good, not decidable, does not block Submit, not in the library,
and the agency's batch never reads as client-approved (the board card still reaches Approved). Pinned by `ClientAdRetiredAdTest` (2).
**Recommendation:** leave retired ads' items out of both reads (or mark them "no longer needed") and out of the closed state
(tech-debt 178). Pedram to rule.

## The staging checklist (ruling R.5.6: plan §2.12's seven steps, plus two)

To run after the PL-8 deploy, each read and recorded in the deploy log. None can be run locally.

- [ ] 1. The API reports requests as `https` (a test error in the staging API's Sentry, or the response's own address); tech-debt 168 closes.
- [ ] 2. The portal's served headers: `connect-src` holds exactly `'self'`, the API origin and the storage origin; `media-src` and
     `img-src` as in plan §2.4 (read from the response headers, not the build file).
- [ ] 3. A client person signs in with a code on `portal-stage.engine-c.com`: the browser holds `catalyst_portal_session` and
     `PORTAL-XSRF-TOKEN` with domain `.engine-c.com`, `Secure`, `HttpOnly` on the session; no `XSRF-TOKEN` set by a portal response.
- [ ] 4. In the same browser, sign in to `platform-stage.engine-c.com`: both stay signed in; a write on each side succeeds (one portal
     comment, one agency change); each side's cookies unchanged by the other.
- [ ] 5. Sign out of the portal: the main session remains.
- [ ] 6. A portal ad plays, a thumbnail shows, an approved ad downloads (bucket CORS and the signed links); no console CSP error.
- [ ] 7. The browser's network panel shows no portal request to `/api` on the portal's own address.
- [ ] 8. The visitor address in the audit rows and the rate limits is the visitor's, not the load balancer's.
- [ ] 9. Main and admin still sign in on staging.

Also for staging, from R.5.1: with the portal signed in, a portal call made from another address is refused (403) and the portal's own
calls are not. This depends on `FRONTEND_PORTAL_URL` matching the address the browser shows exactly.

## Tests, by file and folder (one run at a time; PostgreSQL by file, each a new process)

Databases: SQLite `:memory:`; PostgreSQL `pl82_test` on the agent's containers `pl82-pg16` and `pl82-pg18`; browser `pl82_e2e` on
`pl82-pg17`. Every PostgreSQL run printed its database name first.

### PostgreSQL 16, by file (2026-12-10, at `c6dd4562`; the files changed after are named below)

| Folder or file                                                               | Files | Result                                                                    |
| ---------------------------------------------------------------------------- | ----- | ------------------------------------------------------------------------- |
| `Modules/Editing` (root, Pl71, Pl72, Pl73, Pl8)                              | 45    | 324 passed, 2 skipped (`Pl72AdsMinioContractTest`: needs an object store) |
| of which `Editing/Pl8` (the PL-8 files)                                      | 17    | 101 passed                                                                |
| `Modules/Portal`                                                             | 51    | 401 passed                                                                |
| `Modules/Audit`                                                              | 8     | 50 passed                                                                 |
| `Modules/Erasure`                                                            | 29    | 342 passed                                                                |
| `Tenancy` (EditorWall, MemberRemoval, …)                                     | 6     | 41 passed                                                                 |
| `Modules/Strategy`                                                           | 105   | 890 passed                                                                |
| `Modules/Admin`                                                              | 23    | 358 passed                                                                |
| `Modules/Boards`                                                             | 12    | 87 passed                                                                 |
| `Modules/Notifications`                                                      | 18    | 390 passed                                                                |
| `Core/Architecture/PlMigrationListTest.php`                                  | 1     | 2 passed                                                                  |
| `Unit/…/EmailPreferenceGuardArchitectureTest.php`, `PushEligibilityTest.php` | 2     | 4, 5 passed                                                               |
| `LockProofs/Pl8ClientAdLockProofsTest.php`, `Pl8Part2LockProofsTest.php`     | 2     | 7, 7 passed                                                               |

The PL-8 Pest files: `ClientAdBatchesTest` 10, `BoardChipTest` 4, `Conversation` 8, `Drafts` 5, `Feedback` 8, `Flag` 6, `HookChange` 3,
`Library` 8, `Mails` 8, `Part2Canary` 4, `Part2Flag` 7, `PersonErasure` 2, `RetiredAd` 2, `SchemaChecks` 5, `SourceGuards` 4, `Submit` 8,
`Wall` 9 (all passed).

### PostgreSQL 18, by file

`Pl8ClientAdLockProofsTest` 7, `Pl8Part2LockProofsTest` 7, `ClientAdSchemaChecksTest` 5, `ReviewSchemaChecksTest` 3,
`StrategySchemaTest` 10 (the schema round trip), `PlMigrationListTest` 2: all passed.

### SQLite, by file

`Modules/Audit`, `Modules/Erasure`, `Tenancy`, `Editing/Pl8`, `PlMigrationListTest`, `StrategySchemaTest`: 62 files, 540 passed, none
failed (the runner counted passes and failures; skips were not counted).

### The lock proofs (two real connections, PostgreSQL)

S1 a client comment waits for Submit's batch lock, then is refused; S2 Submit waits for a comment, then counts it; S3 send again waits
for Submit; S4 Submit waits for send again, then answers `submit.stale`; S5 two managers Send to editor at once: one round, the other
`submission.forwarded`; S6 the same against a send again; S7 play signs the SENT version while a new upload finishes. Break-reverts L1
to L5; two locks are backed by an earlier lock (L3a, L4a stayed green).

### Migration rehearsal

Up, down, up on PostgreSQL 16, 17, 18 after R.5.8: exit 0; fingerprints unchanged (above).

### Static checks

Pint and Larastan on every PHP file changed since `origin/pl` (93 files, tests included): Pint passed; Larastan no errors.

### Portal app

Unit 224 passed (18 files); `vue-tsc` clean; ESLint clean.

### Main app

`vue-tsc` clean after `ff4e1f77` (red before, T1); `i18n-notifications-parity.spec.ts` 11 passed after (red before, T2). By mistake
(an empty file list) the WHOLE main unit suite ran once locally: 7146 passed, 3 failed: the two parity cases above and
`tests/unit/native/appIconAssets.spec.ts` (2 cases, the app icon pixel check). That file is not touched by Part 2, and CI's frontend job
passed at `93638591`, so it is taken as local to this machine; **not investigated**. Admin `vue-tsc` clean; admin unit tests not run (no
admin file changed).

### Portal browser specs, each spec file alone, in the foreground (2026-12-10)

Own services: database `pl82_e2e` on `pl82-pg17` (migrated first), mail catcher `pl82-mail` (Mailpit, SMTP 1182, API 8182), object
store `pl82-minio` (9282, bucket `catalyst-engine-media`, CI's placeholder keys). The walk's catcher `catalyst-mailhog` was not touched.
Every run printed `database: pl82_e2e` from its global setup (lines naming `pl42_e2e` are fixed text in that spec).

| Config                       | Spec                                    | Result                                      |
| ---------------------------- | --------------------------------------- | ------------------------------------------- |
| `playwright.config.ts`       | `specs/portal.spec.ts`                  | 1 failed (R.5.1, above), then **11 passed** |
| `playwright.pl42.config.ts`  | `portal`, `agency`, `design`, `measure` | 7, 5, 7, 1 passed                           |
| `playwright.pl51.config.ts`  | `portal`, `agency`, `sectionswitch`     | 19, 35, 1 passed                            |
| `playwright.pl61.config.ts`  | `pl61`                                  | 16 passed                                   |
| `playwright.pl62.config.ts`  | `pl62`                                  | 18 passed                                   |
| `playwright.pl63.config.ts`  | `pl63`                                  | 19 passed                                   |
| `playwright.pl6x1.config.ts` | `pl6x1`                                 | 10 passed                                   |
| `playwright.pl6x2.config.ts` | `pl6x2`                                 | 13 passed                                   |

Two runs of the base spec failed first for my own setup's reasons (no tables yet; then a lost space in my runner script that broke the
mail port): not product failures. While finding the second, I added the error message to one log line in
`SendClientCode.php` for one run and restored it (`git status` clean after).

## What the screens stage needs from the API

All agency routes: `/api/v1/agencies/{agency}/editing/…`, answers `{data: …}`, refusals `{errors: [{code, …, meta}]}`; a role miss is
404 `not_found`; validation 422 `validation.failed`. Portal routes: `/api/v1/portal/…`, the one fixed 404 for flag off, wall miss and
refusals that are 404; validation 422 `validation_failed` with `meta.fields`. Built from the code (`ClientAdBatchController`,
`PortalAdsController` and their services); a 429 body was not read.

**Agency**

- `GET client-batches/{batch}` (team): `state` (`sent`|`withdrawn`), `send_count`, `revision`, `withdrawn_at`, `withdrawn_by`,
  `item_count`, `client_approved` (closed), `items[]` (live items: `send_number`, `sent_version {id, number}`, `current_version`,
  `newer_version`, `in_sending`, `client_decision`), `submissions[]` (as below, without `items`).
- `GET client-batches/{batch}/feedback` (team): `batch {id, name, state, send_count}`; `submissions[]` newest first, each `id,
send_number, submitted_at, by {name}, counts {approved, changes_requested, comments}, forwarded_at, forwarded_by {id, name},
can_send_to_editor, items[] {item, label, job, ad, creator {name}, version_number, decision, note, by {name}, comment_count}`.
  Empty before a Submit.
- `GET client-batches/{batch}/items/{item}/client-comments` (team): `comments[]` by time: `id, body, removed, created_at, author`
  (`{kind: client, name}` or `{kind: agency, id, name}`), top-level also `at_ms, drawing, forwarded, replies[]`.
- `POST client-comments/{comment}/replies` (team), 201: body `request_id` (8–64), `body` (1–2000 characters of text). Answers the
  comment plus `created` (false on a retry). Refusals: 404, 422 `comment.not_client`, `editing.reply_not_allowed`, `editing.invalid`,
  `editing.limit_reached`.
- `POST client-submissions/{submission}/send-to-editor` (manager): body `notes` (optional object keyed by item id, each up to 2000
  characters). Answers `submission` (the one forwarded) and `jobs[] {id, state, round}`. Refusals 409: `submission.forwarded`,
  `submission.stale` (sent again since), `submission.nothing_to_send`, `job.round_open`, `batch.job_not_approved` (`meta.job`).
- `POST client-batches/{batch}/send-again` (manager): no body; answers the batch. 409: `batch.withdrawn`, `batch.awaiting_client`,
  `batch.job_not_approved`, `batch.nothing_new`.
- `POST client-batches/{batch}/withdraw` (manager): answers the batch. 409: `batch.withdrawn`, `batch.submitted` (any Submit ever, R.5.9).
- `GET brands/{brand}/ad-library?wave=` (team): `brand {id, name}`, `items[]` newest first: `id, label, wave {id, name}, creator {name},
version {number, duration_ms}, thumbnail_url, approved_in {batch {id, name}}, downloadable`.
- `POST ad-library/{item}/play` (team): `{url, expires_in: 900}`. `POST ad-library/{item}/download` (manager only): `{url,
expires_in: 300, file_name}`. 502 `editing.storage_unavailable` when storage fails.

**Portal**

- `GET ads/batches/{batch}`: `batch {id, name, note, send_number, sent_at, downloads_enabled, wave {name}, from {name}}`, `counts {items,
approved, changes_requested, not_reviewed, earlier}` (current sending, from drafts), `creators[]`, `submitted`, `can_submit`.
- `GET ads/items/{item}`: the card's `send_number, live, draft {decision, note, revision, decided_at, by {name}}, in_sending` (decidable),
  `decision` (submitted), `downloadable, downloads_enabled`, plus `history[] {id, send_number, version_number, live}` and `live_item`
  (the live successor when superseded).
- `POST ads/batches/{batch}/submit`: body `request_id` (8–64), `send_number` (≥ 1). Answers `submission {id, send_number, submitted_at,
counts}`, `created`. Refusals: 409 `submit.stale` (`meta.send_number`), `submit.already`; 422 `submit.incomplete` (`meta.missing`),
  `decision.needs_note_or_comment` (`meta.item`).
- `POST ads/items/{item}/download`: `{url, expires_in: 300, file_name}`; 409 `download.not_approved`, `download.off`.
- `GET ads/library`: `items[]` as the agency's, with `wave {name}` only. `POST ads/library/{item}/play` `{url, expires_in: 900}`;
  `/download` `{url, expires_in: 300, file_name}`, 409 `download.off`.
- `GET waves` headers: `X-Portal-Features: onboarding` and, separately, `X-Portal-Ads: review`.

The browser-test flag switch still lacks `client_ad_review_enabled` (tech-debt 173); the screens stage adds it.

## Not run, not read, not proven

- The whole backend suite: not run locally (CI runs it). This push's CI result: not known at the push.
- `Modules/Strategy`, `Admin`, `Boards`, `Notifications`, `Portal` on SQLite: not run in this part (PostgreSQL 16 by file only).
- The PL-8 Pest files on PostgreSQL 17: not run (16 and 18 only; the rehearsal ran on 17).
- The main app's browser specs: not run (Part 2 changes no main screen apart from the two bell texts; no PL-8 browser spec exists yet).
- The admin app's unit tests: not run.
- `appIconAssets.spec.ts` failing locally: not investigated.
- `FRONTEND_PORTAL_URL` and `TRUSTED_PROXIES` on staging and production: not read. R.5.1 behind the load balancer: not proven.
- The staging checklist above: not run (it needs staging).
- Checks that no break could turn red alone: listed in `pl-8-2-break-reverts.md` and tech-debt 180.
- The feature commit `877fbe66`'s own break-reverts from the previous session: its notes hold only R1 to R3; its gates were broken in
  this session through the negation rows. A gate not named in that file was not broken.

## Rule breaches in this part

- One break (R8) was made with `perl -pi` in the shell, not the edit tool; restored with `git checkout`.
- The previous session wrote commit messages with shell here-documents (reported there).
- Two scratch-script edits in this session were made with `sed -i` (my own runner in the scratch folder, not a repository file).
- One Pest folder run on PostgreSQL ran past ten minutes and the tool moved it to the background; I stopped it at once (my own process,
  by its task id), nothing else ran on that database, and it was re-run in chunks.
- The whole main unit suite ran once locally (an empty file list), against "no whole suites locally".

## Open questions for the reviewer

1. R.5.7: rule on the recommendation (tech-debt 177).
2. R.5.10: rule on the recommendation (tech-debt 178).
3. Tech-debt 179: the R.5.8 allowance for the PL-7.3 migration `100403` (`down()` only)?
4. The test-only change to `specs/portal.spec.ts` for R.5.1 (`aaf959c8`): answered on 2026-12-10 ("Found while testing" 1). It keeps
   two requests with one exact answer each; if the reviewer wants only the 403 line, say so and the 401 line goes.
