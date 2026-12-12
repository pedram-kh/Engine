# PL-8 plan: the client reviews the ads, the ad library, and the portal sign-in fix

**Date:** 2026-12-09. **Branch:** `pl`, tip `d1c93670` (CI run `48385801318` green, all jobs). **Status:** ruled (Pedram, 2026-12-09; §R below). No code.
**Inputs:** Pedram's rulings R1 to R11 and PART P (2026-12-09, given; not reopened here); `pl-8-inventory.md` (citations live there; this plan cites only what it adds).
**Flag:** `client_ad_review_enabled`, off by default, needs `editing_enabled` and `portal_enabled` (`editing_enabled` already needs `portal_enabled` through `handoff_enabled`; the class states both for the record). Part P is **not** behind the flag (it is how the portal signs in at all; see §2.9).

---

## 0. Two things to know first

1. **Main and admin do work the way the PART P ruling assumes, as far as the repository shows**: Sanctum cookie sessions, CORS with credentials, the session cookie on the parent domain set by `SESSION_DOMAIN`. Two caveats. (a) The values actually set on staging and production were **never read**; the ruling rests on `.env.example`'s comment and on the apps working. (b) Main and admin share one anti-forgery cookie name `XSRF-TOKEN` on the parent domain, and they survive that only because they fetch a fresh token before every write. The portal must therefore get its **own anti-forgery cookie name** too, not only its own session cookie name; the ruling's "own cookie names (session, anti-forgery token, …)" already says so. The third name in the ruling, "the remembered browser", is **not a cookie** today (it is a `client_devices` row tied to the portal session); nothing to rename there.
2. **A parent-domain portal cookie reaches every host under that domain**, and in production that includes the marketing site `www.catalyst-growth.com` (inventory §5 item 7). The session cookie is HttpOnly and Secure, but whoever runs the marketing host's server would receive it in request headers. The same is already true today for main's and admin's cookies if `SESSION_DOMAIN` is the parent domain. I report it; the ruling stands. **Ruled 2026-12-09 (Q1):** no separate question; tech-debt row 170; one line in the colleague's message after PL-8 (§R.3).

---

## R. Pedram's rulings on the open questions (2026-12-09)

The sixteen open questions of the first version of this plan are ruled. They are recorded here as rulings; §14 keeps the questions as they were asked, for history. Every ruling below is dated 2026-12-09.

### R.1 As recommended

| No.  | Ruling (2026-12-09)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| RQ2  | No Sentry in the portal in PL-8; tech-debt row 166.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| RQ3  | The brand's people see each other's draft comments before Submit, with names, marked "Not sent yet".                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| RQ4  | The optional message of frame 07 is kept; shown at the top of the batch overview in the portal; never in a mail.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| RQ5  | No "review by" date.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| RQ6  | No copy of the feedback by mail.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| RQ7  | Submit only when every ad of the current sending has a decision.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| RQ9  | No bell in the portal; Home's "what needs you" item plus the mails.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| RQ10 | The shared player lives in `packages/client-view`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| RQ11 | The portal library is a "Library" section under the Ads tab, below the batches. **Precondition of the screens stage:** the main session itself reads frame P10, frames 15b and 15c (so far read only by a helper) and frame 06 with `get_design_context`, pictures included, before Session B (§13) starts. Until then they are "not read by the main session".                                                                                                                                                                                                                                                                                                                       |
| RQ13 | Download file name `<creator display name>_<market>_<hook letter>_V<n>.<ext>`, built on the server from allow-listed fields, never the editor's file name.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| RQ14 | When a client person is erased, their **unsubmitted** draft decisions and draft comments are deleted. **Comments and decisions already submitted are not deleted with the drafts; they follow the existing erasure rule:** PL-7 plan §9, row "Client person (PL-8)": kept, `author_client_person_id` NULL, "as PL-6X.2 ruling 13" (the uploader's work stays, the person is removed, shown as "a former client contact"). The same rule covers `editing_ad_decisions.decided_by_client_person_id` and the new `client_person_id` columns of `client_ad_submissions` (all `nullOnDelete`; the PL-7 CHECKs `chk_ead_decided_by` and `chk_ec_author` allow the NULL). Decided, not open. |
| RQ16 | Main and admin's shared `XSRF-TOKEN`: no change; tech-debt row 171.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |

### R.2 Changed by Pedram

**RQ1. Marketing-site cookies.** No separate question now. Tech-debt row 170 (cookies for the parent domain also reach the marketing site; who hosts it: **not read**). One line in the list of points for the colleague's message after PL-8 (§R.3). No code change.

**RQ8. Library downloads follow the batch's switch for client people.** A client person can download an ad from the library **only if a batch in which that ad was client-approved has downloads switched on**. Agency admins and managers can always download from the library (staff: play only, as on the batch). Built as: the library read and the download route compute `downloadable` from the ad's approved items' batches (`downloads_enabled`); the download route refuses with `download.off` otherwise. **Tests:** (1) an ad approved in a batch with downloads off: the portal library shows no download and the route answers `download.off`; (2) the same ad, the switch turned on: downloadable (positive control); (3) an ad approved in two batches, one on and one off: downloadable; (4) an agency admin and a manager download the switched-off ad (allowed); staff are refused. Break-revert: drop the switch check in the library route → (1) goes red.

**RQ12. Short-lived signed bucket links for ad videos and thumbnails: yes, with these conditions** (binding):

1. A link is issued only **after the client wall has passed for that exact sent version**: the person, their brand, the batch `sent` (not withdrawn), the item belongs to the batch, and the version is the item's `ad_version_id`.
2. A link **never points at an unsent version or at raw footage**: the object key is read from the item's version row only; there is no parameter for a version or a key.
3. **Lifetime: 15 minutes (900 seconds) for play and thumbnails; 5 minutes (300 seconds) for downloads.** Stated as constants in one class and pinned by a test.
4. Links are **never logged, never stored, never put in a mail or a notification**: no column holds one; the audit row of a download holds the item id only; the canary test of PL-6.3 (`Pl63AccessGatesTest.php:194-211`, "no signed link is ever written to the log, the audit table, a notification or a stored row") is copied for every PL-8 route that issues one.

**This replaces PL-4.2 ruling 13**, whose words are: "Images are streamed by the API with person, share and tick re-checked on every request, `no-store`, no signed links." (`production-line-sprints.md:889`). **Scope as recorded:** the replacement covers the **ad videos and their thumbnails** that PL-8 adds. Concept images, script images and creator photos that PL-4.2 streams **keep being streamed** as built; changing them is not part of PL-8 and was not asked. If Pedram meant the replacement for all portal images, that is a further ruling (flagged in the report of 2026-12-09).

Tests and document lines that change because of RQ12:

| Where                                                                                                                     | Today                                                | Becomes                                                                                                                                                                                      |
| ------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `production-line-sprints.md:889` (PL-4.2 ruling 13)                                                                       | ruling text                                          | kept verbatim; a dated addendum under PL-8: "For ad videos and thumbnails replaced by PL-8 RQ12 (2026-12-09)"                                                                                |
| `production-line-sprints.md:907` (PL-4.2 merge row 36, storage access streamed)                                           | checklist row                                        | addendum: ad videos and thumbnails come by short signed links from the bucket; the bucket CORS must allow the portal origin for media                                                        |
| `docs/security/tenancy.md:103` ("`no-store`, no signed links")                                                            | the portal's image rule                              | one sentence added: ad media by signed links under RQ12's four conditions                                                                                                                    |
| `docs/reviews/pl-4-2-plan.md:106, 574`                                                                                    | closed record                                        | untouched (closed files are history)                                                                                                                                                         |
| `apps/api/tests/Feature/Modules/Portal/PortalImageTest.php:33-56` (no `signature`, `expires`, `X-Amz` in image responses) | pins streamed concept, script and creator images     | **unchanged** (those images keep streaming); a new PL-8 test pins the opposite for ad media: a signed link, its lifetime, and the wall checks before it                                      |
| `apps/portal/playwright/pl63/pl63.spec.ts:734-744` (no signed link in footage markup)                                     | creator footage screens                              | unchanged; the PL-8 portal spec asserts no signed link in the **markup** (the link is set on the `<video>` element by script, never rendered into HTML) and none in logs or screenshot names |
| `apps/portal/tooling/portalHeaders.ts` and `isolation.spec.ts:76-110`                                                     | no `media-src`; `img-src` without the storage origin | `media-src` and `img-src` gain the storage origin (§2.4)                                                                                                                                     |

**RQ15. One chunk, one walk, one staging deploy after PL-8.** Part P is **not** a separate deploy or a separate walk. Part P is **its own first commit in Stage 1 Part 1**, complete with its tests, so that it could be deployed alone if Pedram later decides so. **In plain words: the sign-in across two addresses cannot be proven before staging.** Local runs and CI use one address (or `*.localhost` names, if Chromium accepts the cookie domain, §2.6), not real separate hosts with real certificates behind a real proxy. The proof steps on staging after the PL-8 deploy are in §2.12.

**One walk, ruled again: the screens stage is two sessions** (§13). Session A moves the PL-7 player into `packages/client-view` with no change to the agency and editor review pages; Session B builds the new screens on both apps.

### R.3 Points for the colleague's message after PL-8 (names only, no values)

1. API: `FRONTEND_PORTAL_URL`, `PORTAL_COOKIE_DOMAIN` (staging `.engine-c.com`); portal build: `VITE_API_BASE_URL` (the API's full address), `CATALYST_PORTAL_STORAGE_ORIGIN`; API first, then the portal.
2. Proxy trust: the API must trust the forwarded headers of the staging load balancer or proxy (§2.12; tech-debt 168).
3. The bucket's CORS allows the portal origin for `GET` of media (videos, thumbnails).
4. **Who hosts the marketing site `www.catalyst-growth.com`** (tech-debt 170): for the record; no change asked.

### R.4 Rulings added after reading the plan (reviewer, 2026-12-09)

Given in the Stage 1 Part 1 prompt; recorded here with that date.

- **2a. Download route.** If its positive test needs a submitted client approval, it is built in Part 2 and the review says so. No
  approval is faked in Part 1 beyond a clearly named test factory.
- **2b. Proxy trust.** Trust the forwarded scheme, port and visitor address. Do **not** trust the forwarded host unless a test shows
  something breaks without it (then stop and report). The documents tell the colleague to list the proxy's own addresses and say what
  `*` would mean. Tests: the visitor address used for per-address limits and audit rows comes from the forwarded header only when the
  sender is a trusted proxy (one positive, one negation).
- **2c. The token address.** The review names the exact address the portal fetches its anti-forgery token from; a test proves it is a
  portal path, and that a call to the shared sanctum address with the portal's Origin signs no one in and writes no portal cookie.
- **2d. The other direction of the sign-in wall.** A test for a request to a portal path that carries a valid portal session cookie and
  the **main** app's Origin; record what the API does today. If it is accepted, do not change it; report it as a question for Pedram
  with a recommendation.
- **2e. Corrections.** §1 said staging runs `eb58f889`; it is `d710c0cf` (corrected in §1 below). The deploy log's WHERE WE ARE row for
  branch `pl` is updated to the real tip at push time.
- **2f. The two PL-7 text tidy-ups** (tech-debt 164 and the "0 sent back" line) are **not** in Part 1; they go into the screens stage.

### R.5 Rulings for Part 2 (Pedram, through the reviewer, 2026-12-10)

Given after the Stage 1 Part 1 report; recorded here with that date. Both are built in Part 2.

- **R.5.1 (answers 2d): tighten it.** A request to a portal path that carries an `Origin` other than the portal's own address is
  refused, even with a valid portal cookie. Same-address local and CI setups and requests with no `Origin` must keep working. Tests
  (the refusal, the portal's own origin, the same-address setup, no `Origin`) and a break-revert. Built in Part 2.
- **R.5.2 (tech-debt 172): the portal is told about client ad review in Part 2,** not left as debt: the screens stage needs it for
  the Ads tab. The Part 2 review says how it is done, and a test proves the onboarding pages are not hidden by it (the portal today
  compares `X-Portal-Features` with `'onboarding'` exactly).

Further rulings for Part 2, given in the Stage 1 Part 2 prompt (Pedram, through the reviewer), recorded here dated **2026-12-10**:

- **R.5.1 (sharpened):** the review states exactly which `Origin` values are accepted in each setup. An old and a new portal build
  both keep working.
- **R.5.2 (sharpened):** an old portal build and a new one both keep showing onboarding. Prove that the onboarding pages are not
  hidden with ad review on, off, and both on. Tech-debt row 172 closes.
- **R.5.3:** the agency's stale code `editing.stale` is accepted (Part 1 review, item 1).
- **R.5.4:** tech-debt 174 stays as debt; tech-debt 175 stays as debt.
- **R.5.5:** a new tech-debt row: the fixed go-live dates of March to May 2027 in the main app's browser specs must become relative to
  the run day before 2027-02-01. Not in Part 2.
- **R.5.6:** the staging checklist. `pl-8-1-review.md` carries five steps and §2.12 seven; the Part 2 review carries all seven, word for
  word in meaning, plus the visitor-address step and "main and admin still sign in". The colleague's message is built from it.
- **R.5.7 (a question, not a decision):** PL-7 sends an approved ad back to review when its hook words change. The Part 2 review says
  what the code does today when that ad (i) sits in a live batch not yet submitted, (ii) has a submitted client decision, (iii) is
  client-approved and in the library; a test pins today's behaviour for each; the behaviour is not changed; a recommendation goes to
  Pedram.

Rulings given in the Stage 1 Part 2 continuation prompt (the reviewer, **2026-12-10**; Pedram may overturn them at the walk):

- **R.5.8:** the rollback of the Part 1 migration that drops a foreign key by name: its `down()` is fixed so it also works on SQLite,
  the way the PL-7 migrations do. Allowed because no server has run it (staging at `d710c0cf`, production on `main`); only `down()`
  changes, `up()` not by one character. Then the PL-8 migrations are in the round-trip list for SQLite and PostgreSQL, and the
  rehearsal fingerprints on 16, 17 and 18 are unchanged from the Part 1 review (`8db0cfe5…` on 16 and 17, `a41ef5f6…` on 18) unless
  Part 2 added migrations.
- **R.5.9:** withdraw: a batch that has ever had a Submit, in any sending, cannot be withdrawn (`batch.submitted`). Ads the client
  approved never leave the library through a withdraw. Tests: before any Submit works; after a Submit refused; after a Submit and a
  send again refused, and the library still shows the approved ads. Break-revert.
- **R.5.10:** retired ads in a batch: no behaviour change. The review says exactly what the client sees and can do with a retired ad's
  item after a send again (visible, decidable, blocks Submit or the batch closing, stays in the library), pins it with tests, and
  recommends.
- **R.5.11:** every sprint's migrations must be in the round-trip list: a test fails when a PL migration file exists that the list
  lacks. The point is added to WORKING-PROCESS §4.1.

Ruling given in the Stage 2 Session A prompt (the reviewer, **2026-12-10**):

- **R.5.12 (tech-debt 179):** the PL-7.3 migration `2026_12_09_100403_add_parent_id_to_editing_comments_table` gets the same allowance
  as R.5.8: its `down()` only is made to work on SQLite, `up()` not by one character; then the SQLite skip in
  `tests/Support/PlMigrations.php` is removed. Allowed because no server has run it (staging `d710c0cf`). The round trip runs on SQLite
  and PostgreSQL 16 and 18. Row 179 closes. Built as its own commit in Session A.

Rulings given in the Stage 2 Session B prompt (the reviewer, **2026-12-10**), as recorded by the implementing agent; built in
`9087c92e` (R.5.13, R.5.14), `dea520c2` (agency screens, R.5.15 to R.5.18) and `107d5f1e` (portal screens):

- **R.5.13 (tech-debt 177):** the client's Script tab shows the script of the video that was SENT, not the newest hook words. The
  agency's batch view marks the ad "hook words changed".
- **R.5.14 (tech-debt 178):** a retired ad's item leaves the client's view, the counts, Submit and the finished state. Ads the client
  approved stay in both libraries. The agency view shows "Retired".
- **R.5.15:** (1) Download only when the item is downloadable. (2) The tabs are Comments, Script and Details; Details is client-safe:
  label, creator, market, hook, version, length, when sent; never a file name or an editor, and no staff name beyond "first name ·
  agency". (3) `@catalyst/api-client` becomes a peer dependency of `packages/client-view`; tech-debt 182 closes. (4) The portal gets
  its own decision panel. (5) One list holds the brand's comments and the agency's replies; brand people by name, agency people as
  "first name · agency"; drafts are marked "Not sent yet".
- **R.5.16 (tech-debt 183):** no English moment when the language is switched.
- **R.5.17 (tech-debt 173):** `client_ad_review_enabled` is on the browser-test flag switch.
- **R.5.18:** "Your note" (tech-debt 164); "Round 1 · resubmitted"; 24 locales.
- **R.5.19:** locale files may be written by a script if a test proves the result.
- **R.5.20 (Pedram, 2026-12-10):** the agency app stays desktop-only. Its shell keeps the 280 px side menu open, so at 390 px about
  110 px are left on PL-7 and PL-8 pages alike; a phone layout needs its own sprint and a re-record of the agency baselines (tech-debt
  row). The agency browser spec enforces 1600 px and only shoots 390 px. The PORTAL screens stay held to 390 px, each one checked there.
- **R.5.21 (reviewer, 2026-12-10):** Submit needs a decision on every ad of the CURRENT sending only (RQ7). Every total shown to a
  person, on both sides, counts the whole batch: ads approved in an earlier sending count as approved. After "Send again" with two
  ads already approved the line reads "3 ads · 2 approved", for the agency and for the client.
- **R.5.22 (reviewer, 2026-12-10):** one walk script carries on-screen hook words, so the Script tab's on-screen part is seen in a
  browser at least once, in a spec and in the walk.

### R.6 Part 2: PROD-DATA RISK and the choices made while building (2026-12-10)

**⚠️ PROD-DATA RISK (Part 2): rows only, only with `client_ad_review_enabled` on; no migration; no existing row changes shape.**
Part 2 adds no migration: every column it writes was made by Part 1 (`client_ad_submissions.request_id`, `forwarded_at`,
`forwarded_by_user_id`; `editing_comments.client_submission_id` and `round_id`; `editing_ad_decisions.client_submission_id`;
`editing_rounds.client_submission_id`). With the flag on it writes rows in `client_ad_submissions`, `client_ad_batch_items` (send
again), `editing_ad_decisions`, `editing_rounds`, `editing_comments` (the agency's replies; the submission and round ids of client
comments), `editing_ads` (state words), `editing_jobs` (state, round, revision), `board_cards` and `board_card_movements`, `notifications`,
`audit_logs` (ids and codes only), and deletes `client_ad_drafts` rows at Submit. The two R.5 rulings for the portal (the Origin
check, the second features header) write no row. With every flag off nothing is written by Part 2 code.

Choices made while building, each for the reviewer (the review names where each is tested):

1. **Send to editor writes one AGENCY decision per changed ad** (`changes_requested`, on the version the client saw, in the new
   `client_feedback` round, by the manager who forwards, with the agency's optional note for that ad). This is what makes PL-7's
   revision page name the ad as "sent back" with the agency's note, unchanged; the client's own decision rows stay out of every editor
   read (§3.4). The forwarded client comments get the round id, which is what lets the editor see them (labelled "Client").
2. **The current sending's items** are the live items whose `send_number` is the batch's `send_count`. "Send again" makes new items
   only for ads with a newer agency-approved version; an unchanged item stays live with its earlier sending number and its earlier
   client decision, and the brand cannot decide on it again. RQ7 (Submit only when every ad has a decision) counts the current
   sending's items only.
3. **Mail sending:** every new mail (to the brand's people and to agency users) is SENT after the commit, never queued, so no address
   is ever written to the `jobs` table. The 30-minute window for the agency's feedback mail is an atomic cache key per recipient and
   batch (`Cache::add`); a lost cache key can only cause one extra mail.

### R.6.1 to R.6.17 Rulings from Pedram's walk (2026-12-12)

Ruled by Pedram on 2026-12-12 after walking the whole flow (it works). `R.6.n` below is fix `Fn` of the walk-fixes prompt. These are
NOT the "choices 1 to 3" of §R.6 above; code comments that say "plan §R.6 choice n" mean those. Built by `pl-8-fixes-review.md`.

Agency and editor:

- **R.6.1 (F1)** Editor's job page: "A final ad is uploaded, so this job can no longer be given back…" is one quiet line under the job
  title; "Files download one after another…" is a hint on the Download button, on hover, focus and tap.
- **R.6.2 (F2)** From an ad on the batch page the agency opens the review player on the SENT version with two clearly separated
  conversations: "Client" (the brand's comments at their moments, with markers and drawings, each person's name, and the reply box) and
  "Internal (the client never sees this)" (the agency's comments for the editor, with moments and drawings). Internal comments can be
  written while a client submission with changes is waiting, though the ad is approved and locked, and go to the editor with the round
  when "Send to editor" is pressed. One comment scope class stays the only reader; the client never receives an internal comment.
- **R.6.3 (F3)** The editor's round page shows the client's comments as markers on the timeline and drawings on the picture, labelled
  "Client", never a name.
- **R.6.4 (F4)** "Every ad of this job is approved." and, when the job is in a batch, "Sent to the client in <batch name>" as a link.
- **R.6.5 (F5)** The loop is visible: (a) a batch status that names the next action: "Waiting for the client", "Feedback received: send
  to the editor", "With the editor", "New version to review", "Ready to send again", "Approved by the client", "Withdrawn"; (b) a row
  of steps on the batch page (Sent, Client feedback, Editor, Agency review, Send again, Approved), the current one highlighted; (c)
  "Send again" on the batch card of the Deliverables page too; (d) with no approved job free, "Send to client" is disabled with "Every
  approved job is already in a batch".
- **R.6.6 (F6)** Where a big player is on the page, the play buttons under an ad and in "Versions" load into it.
- **R.6.7 (F7)** Ads are always listed Hook A, B, C, on both sides.
- **R.6.8 (F8, walk tooling)** The walk seed gets a wave with two approved creators that are in no batch. RQ8 stands: agency admins and
  managers CAN download from the library when the batch's downloads are off; the product was right.
- **R.6.9 (F9)** "Preview as client" in the Send dialog (once a job is ticked) and on the batch page.

Portal:

- **R.6.10 (F10)** A status on each batch ("To review", "Feedback sent", "New version to review", "Approved"); the ones to review first.
- **R.6.11 (F11)** The creator's ads across the top of the review page, each with its decision.
- **R.6.12 (F12)** The date on a folder's ad card is whole; the agency name is shortened if needed.
- **R.6.13 (F13)** A batch with one creator opens that creator's ads directly.
- **R.6.14 (F14)** The shared draft decision shows "Set by <name> · <time>" and the note.
- **R.6.15 (F15)** "Download N approved ads" on the batch page too, when submitted and downloads are allowed.

Both sides:

- **R.6.16 (F16)** The library: portal tabs "Batches" and "Library" inside Ads; grouped wave, creator, hooks A, B, C; smaller tiles (one
  creator's ads in a row at 1600); card text "Hook A · V1"; "Download all" per creator and per wave (client: only where downloads are
  allowed; agency admins and managers: always), one file after another with a progress line; where downloads are off the client reads
  "Downloads are off for these ads. Ask your agency for the files."; a count at the top; a creator filter beside the wave filter.
- **R.6.17 (F17)** A round opened from client feedback reads "Changes asked by the client on V1, sent to the editor by Ada Admin".

---

## 1. PROD-DATA RISK

**⚠️ PROD-DATA RISK: rows in existing tables, only with the new flag on; existing PL-7 tables change shape; no table that exists on staging or production changes shape.**

- **Existing tables that change shape:** `editing_comments` (two columns, a CHECK), `editing_rounds` (one column, the `reason` CHECK widened), `editing_ad_decisions` (one nullable column). These are PL-7 tables. **They have run only locally and in CI** (deploy-log WHERE WE ARE: PL-7 "pushed, not deployed"; staging runs `d710c0cf` (the redeploy of 2026-12-07 over the PL-6X close-out `eb58f889`; corrected 2026-12-09, ruling 2e; no PL-7 migration between the two)). They hold no staging or production row. They are changed by **new** migrations (not in place), additive, `SET LOCAL lock_timeout = '5s'`, schema only.
- **New tables (empty at deploy):** `client_ad_batches`, `client_ad_batch_items`, `client_ad_drafts`, `client_ad_submissions` (§3.1).
- **Existing tables that gain rows, only with `client_ad_review_enabled` on:** `editing_comments`, `editing_ad_decisions`, `editing_rounds` (PL-7 tables, as above); `board_cards` (column changes by rule) and `board_card_movements`; `notifications` (agency bells); `audit_logs` (ids and codes only); `jobs` (the mail queue, no address in the payload, §6).
- **Part P writes no row anywhere.** It changes cookie names and attributes. **Effect on live people when it ships:** a portal person signed in on staging before the deploy loses the session once (the cookie name and domain change) and signs in again with a code. No portal person exists in production. Main and admin sessions are not touched.
- **No data migration, no backfill, no one-shot command.**

---

## 2. PART P: the portal sign-in fix

### 2.1 What changes, in plain words

The portal calls the API at the API's own address, like main and admin do. The API accepts the portal's address for cross-site calls with cookies. The portal's cookies are set for the shared domain from a setting, with names of their own. The portal's security policy allows exactly the API's address and the bucket's address, and nothing else. Where the portal and the API share an address (local, CI), nothing changes.

### 2.2 Cookie names and the domain setting

| Cookie                      | Name                                                                                | Domain                                                                                                                        | Attributes                                                                                                                                                     |
| --------------------------- | ----------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Portal session              | `catalyst_portal_session` (unchanged; still overridable by `PORTAL_SESSION_COOKIE`) | **`PORTAL_COOKIE_DOMAIN`** (new setting, `config/portal.php` `cookie_domain`); unset or empty → host-only (today's behaviour) | HttpOnly, `SameSite=Lax`, `Secure` when the setting is a domain (refuse a domain without `Secure` at boot outside `local`/`testing`), path `/`, 30 days as now |
| Portal anti-forgery         | **`PORTAL-XSRF-TOKEN`** (new)                                                       | same setting                                                                                                                  | not HttpOnly (the portal reads it), `SameSite=Lax`, `Secure` as above                                                                                          |
| Main and admin anti-forgery | `XSRF-TOKEN` (unchanged)                                                            | `SESSION_DOMAIN` (unchanged)                                                                                                  | unchanged                                                                                                                                                      |

**How the anti-forgery name is changed, in one place:** a small response step inside `UsePortalSession` (portal paths only): it removes the `XSRF-TOKEN` cookie that Laravel's `ValidateCsrfToken` adds to a portal response and adds the same encrypted value as `PORTAL-XSRF-TOKEN` with the portal domain. The request side needs no change: Laravel validates the `X-XSRF-TOKEN` header, not the cookie name. Result: **a portal response never writes `XSRF-TOKEN`**, so it can never overwrite main's or admin's token on the parent domain, and main's responses never touch the portal's token.

**Why not a separate setting per environment for each cookie:** one setting, `PORTAL_COOKIE_DOMAIN`, is enough because the session and the token must share a domain. It is a separate setting from `SESSION_DOMAIN` so the portal can stay host-only on a host where main is not, and the reverse.

**The portal web app:** reads `PORTAL-XSRF-TOKEN`; fetches a fresh token before every write, as main and admin do (replaces the cache at `portalApi.ts:63`); on a 419 refreshes and retries the request once (today it gives up).

### 2.3 CORS and stateful domains

- `config/cors.php` `allowed_origins` gains `FRONTEND_PORTAL_URL` (only when set; one origin, scheme and host, checked like `CATALYST_PORTAL_STORAGE_ORIGIN`). `supports_credentials` is already true. Paths stay `api/*` and `sanctum/csrf-cookie`.
- `SANCTUM_STATEFUL_DOMAINS`: `UsePortalSession` already adds the portal host on portal paths only (`UsePortalSession.php:69-72`). It stays the only way the portal host becomes stateful, so **a portal origin is never stateful on main or admin paths** (pinned today by `PortalSessionSpikeTest.php:174-185`; kept). The documents' line asking to also put the portal host in the environment list (`production-line-sprints.md:847,863`) is corrected to "not needed; harmless" in the merge checklist.
- `FRONTEND_PORTAL_URL` is added to `apps/api/.env.example` (name only).
- **Origin check without Referer:** the portal sends `Referrer-Policy: same-origin`, so a cross-site request carries no Referer; Sanctum's stateful check uses the `Origin` header, which the browser sends on every cross-site `fetch`. Kept as is; the two-sessions test (§2.6) proves a portal GET cross-site still counts as stateful.

### 2.4 The portal's Content-Security-Policy

Generated by `apps/portal/tooling/portalHeaders.ts` (one function, as now). New inputs and rules:

| Directive       | Today                                      | After                                                                                                                                                                                                  |
| --------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `connect-src`   | `'self'` + storage origin                  | `'self'` + **API origin from `VITE_API_BASE_URL`** + storage origin                                                                                                                                    |
| `img-src`       | `'self' data: blob:`                       | `'self' data: blob:` + **API origin** (concept, script and creator pictures are streamed by the API, PL-4.2 ruling 13; today they come through the same host) + **storage origin** (ad thumbnails, §8) |
| `media-src`     | (none; falls back to `default-src 'self'`) | **`'self' blob:` + storage origin** (ad videos, §8)                                                                                                                                                    |
| everything else | unchanged                                  | unchanged                                                                                                                                                                                              |

`VITE_API_BASE_URL` rules (the build fails on anything else, as the storage origin does today):

- a full address `https://api-stage.engine-c.com/api/v1` → adds exactly its origin `https://api-stage.engine-c.com` (https only; http only for `localhost` and `127.0.0.1`);
- a path starting with `/`, e.g. `/api/v1` or unset → adds nothing (same origin, today's behaviour);
- anything else (no scheme, a wildcard, a user or password, a relative path without `/`, a malformed address) → the build fails with a message naming the variable.

The storage origin comes from the existing `CATALYST_PORTAL_STORAGE_ORIGIN`; PL-8 uses it for `img-src` and `media-src` too. If the bucket for ads ever differs from the one for uploads, a second variable is needed; today both are the one footage/media bucket (PL-7: "Ads use the footage storage"). **To confirm by reading the staging configuration names with the colleague; not read.**

### 2.5 Local development and CI (unchanged)

`VITE_API_BASE_URL` unset → relative `/api/v1`; the Vite proxy keeps forwarding `/api` and `/sanctum` (`apps/portal/vite.config.ts:10,33-35`); `PORTAL_COOKIE_DOMAIN` unset → host-only. Every existing portal Playwright config keeps its single origin. Only the anti-forgery cookie name changes there (the kits that read `XSRF-TOKEN` from the cookie jar, `playwright/fixtures/stack.ts:72` and `pl42/kit.ts:120`, read the new name).

### 2.6 The two-sessions-in-one-browser test

- **Pest (`PortalCrossSiteCookiesTest`):** with `SESSION_DOMAIN=.example.test`, `PORTAL_COOKIE_DOMAIN=.example.test`, API `api.example.test`, main `app.example.test`, portal `portal.example.test`: (1) sign in to main, sign in to the portal; the jar holds `catalyst_main_session`, `catalyst_portal_session`, `XSRF-TOKEN` and `PORTAL-XSRF-TOKEN`, each with domain `.example.test`; (2) a portal write with the portal token succeeds and does not change `XSRF-TOKEN`; (3) a main write with main's token succeeds and does not change `PORTAL-XSRF-TOKEN` or the portal session; (4) a portal write sent with main's token is refused 419, and the reverse; (5) main's session cookie sent to a portal path signs no one in, and the reverse (as `PortalSessionSpikeTest.php:137-157`); (6) a portal response sets no `XSRF-TOKEN` (one negation per cookie name); (7) with the setting unset, both portal cookies are host-only (today's assertion, kept as the positive control).
- **Playwright, cross-host (new config `playwright.pl8p.config.ts`):** the portal built with a full `VITE_API_BASE_URL` on `portal.localhost:5175`, the API on `api.localhost:8000`, main on `app.localhost:5173`, cookie domain `.localhost` if Chromium accepts it. **Not proven that Chromium sets a `Domain=.localhost` cookie;** the first step of Part P tries it. If it does not, the browser proof uses the Pest test above plus a check on staging after deploy, and the review says so.
- **CSP in the browser:** the same Playwright run loads a page, signs in, plays an ad and shows a concept picture with the generated policy applied (the preview server serves `_headers` rules; today the dev and preview servers set no CSP, `vite.config.ts:13-17` → a small preview-server middleware for the test config only).
- **Addendum, 2026-12-10 (Stage 1 Part 1): the cross-address browser config `playwright.pl8p.config.ts` was NOT built**, and the CSP
  run that was to share it was not built either. Reason: Chromium keeps no cookie across `*.localhost` names. A probe (a scratch
  script, kept out of the repository) ran the real API on `api.localhost:8002` with `PORTAL_COOKIE_DOMAIN=.localhost` and a page served
  from loopback on `portal.localhost:5175`; the API answered the credentialed call to `/api/v1/portal/csrf-cookie` with both portal
  cookies (`domain=.localhost; secure`) and CORS for the portal origin, and Chromium stored neither. With the cookie domain unset
  (host-only) Chromium stored neither either: it treats `portal.localhost` and `api.localhost` as different sites. Nothing was worked
  around. **The proof of the two addresses is the Pest cookie test (`PortalCrossSiteCookiesTest`) plus the staging steps of §2.12.**
  Details: `pl-8-1-review.md`, "Portal browser specs".

### 2.7 Every PL-4.1 test and document line that pins exact-address cookies, and what each becomes

| Where                                                                                                                                                                           | Today                                                                             | Becomes                                                                                                                                                 |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `PortalSessionSpikeTest.php:63-78`                                                                                                                                              | portal cookie domain null, `XSRF-TOKEN` present                                   | domain = setting (null when unset; both cases tested); `PORTAL-XSRF-TOKEN` present; `XSRF-TOKEN` absent                                                 |
| `PortalSessionSpikeTest.php:121-135`                                                                                                                                            | 419 without the token, 204 with                                                   | same, with the new name                                                                                                                                 |
| `PortalSessionSpikeTest.php:80-94, 137-157, 174-185`                                                                                                                            | main cookie untouched; no cross-over; portal origin stateful on portal paths only | kept unchanged (they are the positive controls of the new test)                                                                                         |
| `PortalWallTest.php:300,361,379,382`, `tests/Support/PortalClient.php:33,104,114`, `Pl63AccessGatesTest.php:277`, `Pl6x1A1VideoAndVoiceTest.php:339`, `Pl6x1ExtrasTest.php:320` | cookie name with a portal Origin                                                  | unchanged name; token name in the client helper                                                                                                         |
| `apps/portal/tests/unit/portalApi.spec.ts:29-42`                                                                                                                                | relative addresses, `XSRF-TOKEN`                                                  | relative addresses when the variable is unset (kept); a second case with a full address; `PORTAL-XSRF-TOKEN`; a fresh token per write; one retry on 419 |
| `architecture/isolation.spec.ts:63-74`                                                                                                                                          | no `http(s)://` in sources, `index.html` or the generated headers                 | sources and `index.html`: kept; the generated headers: may contain exactly the API origin and the storage origin, nothing else                          |
| `isolation.spec.ts:76-110`                                                                                                                                                      | CSP shape; `connect-src 'self'` exactly with no storage origin                    | kept for the unset case; new cases for the API origin (full address, path, malformed → build error), `img-src`, `media-src`                             |
| Playwright portal configs and kits                                                                                                                                              | one origin, `XSRF-TOKEN` from the jar                                             | one origin kept; token name changed                                                                                                                     |
| `production-line-sprints.md:816` (PL-4.1 ruling 1, host-only)                                                                                                                   | ruling text                                                                       | **dated addendum** under PL-8: "Replaced by PART P (2026-12-09)"; ruling text kept verbatim                                                             |
| `production-line-sprints.md:862` (row 26: forward `/api` and `/sanctum`)                                                                                                        | checklist row                                                                     | addendum: "No longer needed; the portal calls the API's address"                                                                                        |
| `production-line-sprints.md:867` (row 31: CSP only `self`)                                                                                                                      | checklist row                                                                     | addendum with the new CSP rule                                                                                                                          |
| `pl-4-1-review.md:10,29`, `pl-4-1-plan.md:30,118,131-138,483`, `pl-5-1-inventory.md:202`, `pl-6x-1-plan.md:291,325`, `pl-6x-1-inventory.md:27,259`                              | closed records                                                                    | untouched (closed files are history); one line in `pl-4-1-review.md`'s post-close addendum pointing to PL-8                                             |
| `docs/runbooks/local-dev.md:44`                                                                                                                                                 | "each subdomain gets its own XSRF-TOKEN naturally"                                | corrected (it is wrong when `SESSION_DOMAIN` is the parent domain)                                                                                      |
| `docs/security/tenancy.md` §3.1                                                                                                                                                 | portal session host-only                                                          | one sentence: cookie domain from `PORTAL_COOKIE_DOMAIN`; own names                                                                                      |

### 2.8 Break-reverts for Part P

1. Put `XSRF-TOKEN` back on portal responses → the "portal response sets no `XSRF-TOKEN`" test goes red.
2. Use `SESSION_DOMAIN` instead of `PORTAL_COOKIE_DOMAIN` → the domain-from-setting test goes red.
3. Hard-code the domain → the unset case (host-only) goes red.
4. Drop `FRONTEND_PORTAL_URL` from CORS → the cross-site preflight test goes red.
5. Make the portal origin stateful on all paths → `PortalSessionSpikeTest.php:174-185` goes red.
6. Let `portalHeaders` accept a malformed API address → the build-error test goes red.
7. Drop `media-src` storage origin → the CSP shape test goes red.
8. Portal web: go back to the cached token → the fresh-token-per-write Vitest goes red.

### 2.9 Part P and the flag

Part P is not behind `client_ad_review_enabled` and not behind `portal_enabled` (the cookie code runs only on portal paths, which already answer as an unknown address with `portal_enabled` off). With every flag off, main, admin and the creator app see no difference: their cookies, CORS entries and responses are unchanged (the existing Identity cookie tests and the two walk baselines prove it).

### 2.10 Configuration the colleague sets per environment (names only)

API: `FRONTEND_PORTAL_URL`, `PORTAL_COOKIE_DOMAIN` (`.engine-c.com` on staging; the production value when the production portal host exists). Portal build: `VITE_API_BASE_URL` (the API's full address), `CATALYST_PORTAL_STORAGE_ORIGIN` (already on the merge checklist). Then redeploy the API and the portal; the order is API first.

### 2.11 Sentry in the portal

**No, today** (inventory §5 item 8). Options: (a) add it in this sprint, the main/admin way (`@sentry/vue`, errors only, empty DSN sends nothing, a fifth Sentry project, `connect-src` gains the Sentry ingest origin from a build variable); (b) a tech-debt row. **Recommendation: (b), a tech-debt row now** (Q2): it is a new data path for client people that needs a line in their privacy text (Jordan) and a DPA check for a new project, and the sprint is already large. The row's trigger: the first portal error on staging that we cannot explain from the API's own Sentry events. **Ruled 2026-12-09 (RQ2): (b); tech-debt row 166.**

### 2.12 Proxy trust, and the proof on staging (RQ15)

**Proxy trust (tech-debt 168).** The Sentry check of 2026-12-09 (done in Cursor, relayed by Pedram; not read by us) says the staging API records requests as `http`. The repository sets no proxy trust: no `trustProxies` call in `apps/api/bootstrap/app.php` and no `TRUSTED_PROXIES` name in `apps/api/.env.example` (searched by us, 2026-12-09). Part P adds it: `trustProxies` from a setting `TRUSTED_PROXIES` (unset = trust none, today's behaviour; local and CI unchanged), with the `X-Forwarded-Proto`, `-Host`, `-Port` and `-For` headers. Test: with the setting, a request with `X-Forwarded-Proto: https` is secure; without it, not (one negation, one positive control). Break-revert: drop the call → red. The `Secure` cookie decision of §2.2 then reads the true scheme.

**Proof steps on staging after the PL-8 deploy** (cannot be proven before staging, RQ15), each read and recorded in the deploy log:

1. The API reports requests as `https` (a test error in the staging API's Sentry, or the response's own address); tech-debt 168 closes.
2. The portal's served headers: `connect-src` holds exactly `'self'`, the API origin and the storage origin; `media-src` and `img-src` as in §2.4 (read from the response headers, not from the build file).
3. A client person signs in with a code on `portal-stage.engine-c.com`: the browser holds `catalyst_portal_session` and `PORTAL-XSRF-TOKEN` with domain `.engine-c.com`, `Secure`, `HttpOnly` on the session; no `XSRF-TOKEN` set by a portal response.
4. In the same browser, sign in to `platform-stage.engine-c.com`: both stay signed in; a write on each side succeeds (one portal comment, one agency change); each side's cookies unchanged by the other.
5. Sign out of the portal: the main session remains.
6. A portal ad plays, a thumbnail shows, an approved ad downloads (bucket CORS and the signed links); no console CSP error.
7. The browser's network panel shows no portal request to `/api` on the portal's own address.

---

## 3. Data

### 3.1 New tables

All: `id`, unique `ulid`, `agency_id` → `agencies` **RESTRICT** (and the `BelongsToAgency` scope), timestamps; migrations additive, `SET LOCAL lock_timeout = '5s'` first, schema only, rehearsed up, down, up on PostgreSQL 16, 17 and 18.

**`client_ad_batches`** (a named set of approved jobs of one wave, sent to the brand)

- `brand_id` → brands RESTRICT; `wave_id` → waves RESTRICT; `name` varchar(80) (unique per wave among batches not withdrawn: a partial unique index); `state` (`sent`, `withdrawn`; CHECK); `downloads_enabled` boolean NOT NULL default true; `note` text NULL (only if Q4 says yes; never in a mail); `sent_by_user_id` → users NULL (set null on erasure by the service); `sent_at`; `withdrawn_by_user_id` NULL; `withdrawn_at` NULL; `send_count` smallint (1 on first send, +1 on each "send again"); `revision` (optimistic lock, the PL-7 pattern).
- One batch has one brand and one wave. A wave may have several batches (**R2**).

**`client_ad_batch_items`** (what was sent: one row per ad per sending)

- `batch_id` → client_ad_batches RESTRICT; `job_id` → editing_jobs RESTRICT; `ad_id` → editing_ads RESTRICT; **`ad_version_id` → editing_ad_versions RESTRICT (the version sent)**; `send_number` smallint (which sending of the batch); `superseded_at` NULL (set when the same ad is sent again in a later sending); `client_label` varchar(40) (the neutral name shown and used for downloads, §8).
- Unique `(batch_id, ad_id, send_number)`; partial unique `(batch_id, ad_id) WHERE superseded_at IS NULL` (one live item per ad per batch); **partial unique `(ad_id) WHERE superseded_at IS NULL AND batch live`** is not expressible across tables → enforced in the service under the job lock, with a test (an ad sits in at most one live batch).
- **How "the version that was sent" is fixed:** the row names the version; nothing updates `ad_version_id` after insert (a DB trigger is not used; a source-inspection test pins that no code path updates it, and the service has no update method). **A newer internal version** (the editor uploads V3 while V2 is out) changes `editing_ads.current_version_id` only; the client keeps seeing V2 because every client read goes through the item. The agency sees "a newer version exists than the one the client has" on the batch view. The client sees V3 only when the agency sends again (**R6**).

**`client_ad_drafts`** (the brand's draft before Submit; at most one per live item)

- `item_id` → client_ad_batch_items RESTRICT, **unique**; `decision` (`approved`, `changes_requested`) NOT NULL; `note` text NULL (only with changes, ≤ 2000, CHECK); `client_person_id` → client_people **NULL ON DELETE SET NULL** (the `wave_client_comments` precedent); `decided_at`; `revision`.
- "Not reviewed" = no row. Clearing the decision deletes the draft row (a draft is not a record; it never reached the agency). Any client person of the brand can set, change or clear it; the row keeps the last person (**R3**).

**`client_ad_submissions`** (one row per Submit)

- `batch_id` RESTRICT; `send_number`; `client_person_id` NULL ON DELETE SET NULL; `submitted_at`; `approved_count`, `changes_count`, `comment_count` (integers, for the confirmation and the agency's view); `forwarded_at` NULL, `forwarded_by_user_id` NULL (when the agency sends it on, §3.5).
- Unique `(batch_id, send_number)`: **one Submit per sending** of a batch.

**The library has no table.** It is a read: every item whose submitted client decision is `approved` and that is the latest approved item of its ad, of a brand (§4.4).

### 3.2 Changes to PL-7 tables (new migrations, not in place)

- `editing_comments`: **`audience`** varchar(8) NOT NULL default `'internal'`, CHECK `IN ('internal','client')`; **`client_submission_id`** → client_ad_submissions NULL RESTRICT (null = a client draft comment not yet submitted, or any internal comment); **`batch_item_id`** → client_ad_batch_items NULL RESTRICT (the item a client-audience comment belongs to). CHECKs: `author_kind = 'client' ⇒ audience = 'client'`; `audience = 'client' ⇒ batch_item_id IS NOT NULL`; `audience = 'internal' ⇒ batch_item_id IS NULL AND client_submission_id IS NULL`.
- `editing_ad_decisions`: **`client_submission_id`** → client_ad_submissions NULL RESTRICT; CHECK `decided_by_kind = 'client' ⇔ client_submission_id IS NOT NULL`.
- `editing_rounds`: `reason` CHECK widened to add `'client_feedback'`; **`client_submission_id`** → client_ad_submissions NULL RESTRICT; CHECK `reason = 'client_feedback' ⇔ client_submission_id IS NOT NULL`. The round is opened by the **agency** (`opened_by_kind = 'agency'`), never by a client (**R5**).
- Erasure registry: the three `*_client_person_id` columns of PL-7 and the new person columns are listed as refs that become null on Delete person.

### 3.3 The audience of a comment: held in one column, enforced in one place

- **Held:** `editing_comments.audience`. A reply takes its parent's audience (service rule + a test; a CHECK cannot read the parent row).
- **Enforced in one place:** a single query class `EditingCommentScope::visibleTo(Viewer $viewer)` used by **every** read of comments (agency review, editor revisions, client portal, counts, bells, the board chip, exports). Rules:
  - agency team: internal + client-audience comments that are **submitted** (client drafts never);
  - editor: internal + client-audience comments **forwarded in a round** (`round_id` set by "Send to editor", §3.5); author shown as "Client", no name, no id;
  - client person: client-audience comments of items of their brand's live batches only: their brand's submitted comments, their brand's drafts (all colleagues', Q3), and agency replies in the client conversation; never internal.
- **Proof:** an architecture test that fails if any code outside `EditingCommentScope` reads `editing_comments` (source inspection over `app/`, the PL-7 style); a canary test per viewer (plant one internal comment with a marker word and one client draft with another; each viewer's every read and write response is searched, one negation per marker); break-revert by removing each rule.
- **Writes:** the agency can reply in the client conversation (audience client, author agency; shown to the client as "Jess · Catalyst", PL-5.1 ruling 13); the agency's own new comments on an ad go to the internal conversation (unchanged). The editor never writes in the client conversation.

### 3.4 Names across the two sides

- Client presenters show an agency author as first name + agency name; **the editor is never named to a client**: the editor writes nothing client-audience, and the uploader is shown as the agency name ("Catalyst · 20 Oct", frame 14).
- Editor presenters show a client author as "Client" with no name and no person id; `decided_by` for client decisions is "Client"; the editor sees no client decisions list at all, only the forwarded comments and the agency's own note on the round. **PL-7's presenters (`EditingComments::present`, `EditingReviewReader` rounds and decisions) gain this branch; the agency's view is unchanged.**
- Test: a client person named "Zelda Quill" and an editor named "Yorick Vane"; every editor response is searched for "Zelda" and "Quill", every portal response for "Yorick" and "Vane" (one negation each; planted once to see red).

### 3.5 How client feedback becomes a round, and what the editor gets

1. **Submit** (client): under the batch lock, for the current sending: every live item must have a draft (Q7); each draft becomes an `editing_ad_decisions` row (`decided_by_kind='client'`, the person, the **sent** version, `client_submission_id`); each client draft comment of the batch gets `client_submission_id`; drafts are deleted; one `client_ad_submissions` row; counts stored. **These client decision rows do not change the ad's state and do not open a round** (the PL-7 service branches on kind; the agency's own decisions are unchanged).
2. **The agency reads it** (Feedback view, §5.1): per ad the client's decision and note, the client conversation, and an internal conversation where it may add its own comments for the editor.
3. **"Send to editor"** (admin, manager; per submission, all jobs that have at least one "changes requested" ad): for each such job, under the job lock: open a round (`reason='client_feedback'`, `opened_by_kind='agency'`, the submission id); move each changed ad from `approved` back to `changes_requested`; set `round_id` on the client-audience comments of those ads in this submission (this is what makes them visible to the editor, labelled "Client"); mark the submission `forwarded_at`. Approved ads stay approved and locked. Jobs with no change are not touched. The editor gets the existing one "changes requested" mail per round and the bell.
4. **Editor's payload** (`GET jobs/{job}/revisions`, unchanged shape, extended): per ad `in_round`, `sent_back_version` (= the version the client saw), the agency's note, the agency's internal comments of the round as today, and `client_comments[]` with `author: {label: 'Client'}`, `at_ms`, `body`, `drawing`, no replies from the client conversation (the client thread stays with the agency), no names, no submission ids.
5. **Editor resubmits; the agency reviews as in PL-7** (approve each fixed ad), then **"Send again"** (admin, manager): new items with `send_number + 1` for the ads that changed (the old items get `superseded_at`), unchanged approved items carried as they are; the batch goes back to "with the client"; one mail to the brand's people.
6. **Final approval:** an ad is **client-approved** when the newest client decision on its newest sent item is `approved` (the D1 shape of PL-5). A batch is **closed** when every live item is client-approved; a job is client-approved when every ad is.

### 3.6 Withdraw

Admin or manager may withdraw a batch that has no submission for the current sending; withdrawn batches disappear from the portal at once (the next read is the fixed 404), drafts and draft comments stay in the database (not shown), the jobs become sendable in another batch. After a Submit, withdraw is refused (`batch.submitted`); the agency answers through rounds.

**Changed by ruling R.5.9 (2026-12-10), built in Part 2 (`46427bc5`):** withdraw is refused once the batch has had a Submit in ANY
sending, not only the current one, so ads the client approved never leave the library through a withdraw.

---

## 4. API

All agency routes: prefix `api/v1/agencies/{agency}/editing`, middleware as the PL-7 group (`auth:web`, `tenancy.agency`, `tenancy`), flag check first (404 off), then role; **every one classified `agency_editor_refused`** in `route-classes.php`. All portal routes: prefix `api/v1/portal`, behind `EnsurePortalAccess` + `SetPortalTenancy`, flag check first (the portal's one fixed 404 off), parameters resolved through the signed-in person's brand; the pinned portal table and the parameter allow-list (`PortalWallTest.php:198-271, 412-414`) gain them on purpose.

### 4.1 Agency

| Method and path                                                                                                                     | Who                   | Refusals (code)                                                                                                                                                                                                                     |
| ----------------------------------------------------------------------------------------------------------------------------------- | --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET waves/{wave}/client-batches`                                                                                                   | admin, manager, staff | 404 foreign wave                                                                                                                                                                                                                    |
| `POST waves/{wave}/client-batches` (name, job ulids, downloads, note?)                                                              | admin, manager        | `batch.job_not_approved` (every ad of every job agency-approved, job state `approved`); `batch.job_in_live_batch`; `batch.name_taken`; `batch.empty`; `batch.no_people` (the brand has no person with access); 404 foreign job/wave |
| `GET client-batches/{batch}` (state, items with sent and current version, counts, submissions)                                      | admin, manager, staff | 404                                                                                                                                                                                                                                 |
| `PUT client-batches/{batch}/downloads`                                                                                              | admin, manager        | `stale` (revision)                                                                                                                                                                                                                  |
| `POST client-batches/{batch}/withdraw`                                                                                              | admin, manager        | `batch.submitted`; `batch.withdrawn`                                                                                                                                                                                                |
| `GET client-batches/{batch}/feedback`                                                                                               | admin, manager, staff | 404; empty before a Submit                                                                                                                                                                                                          |
| `GET client-batches/{batch}/items/{item}/client-comments`                                                                           | admin, manager, staff | 404                                                                                                                                                                                                                                 |
| `POST client-comments/{comment}/replies` (agency reply in the client conversation)                                                  | admin, manager, staff | `comment.not_client`; `comment.draft` (a client draft cannot be answered); limits as PL-7                                                                                                                                           |
| `POST client-submissions/{submission}/send-to-editor`                                                                               | admin, manager        | `submission.forwarded`; `submission.nothing_to_send`; `job.round_open` (a job already has an open round)                                                                                                                            |
| `POST client-batches/{batch}/send-again`                                                                                            | admin, manager        | `batch.nothing_new` (no item has a newer agency-approved version); `batch.awaiting_client` (the current sending is not submitted yet); `batch.job_not_approved`                                                                     |
| `POST client-batches/{batch}/preview` → the portal payload built by the same builders, no client session (PL-4.2 ruling 14 pattern) | admin, manager, staff | 404                                                                                                                                                                                                                                 |
| `GET brands/{brand}/ad-library`; `POST ad-library/{item}/play`, `/download`                                                         | admin, manager, staff | 404                                                                                                                                                                                                                                 |

### 4.2 Portal

| Method and path                                                                                                                                                                           | Refusals                                                                                                                                                                      |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET ads/batches` (live batches of the brand, newest first, counts)                                                                                                                       | —                                                                                                                                                                             |
| `GET ads/batches/{batch}` (overview: creators, counts, progress, can-submit)                                                                                                              | fixed 404 (foreign, withdrawn, missing alike)                                                                                                                                 |
| `GET ads/batches/{batch}/creators/{creator}` (folder)                                                                                                                                     | fixed 404                                                                                                                                                                     |
| `GET ads/items/{item}` (player payload: label, sent version facts, script of the job's frozen script version, details, draft decision, history of sent versions of this ad in this batch) | fixed 404; a superseded item answers with a pointer to the live one                                                                                                           |
| `POST ads/items/{item}/play` → signed inline address of the **sent** version, 15 min                                                                                                      | fixed 404                                                                                                                                                                     |
| `POST ads/items/{item}/download` → signed attachment address, 5 min, neutral file name                                                                                                    | `download.not_approved` (no client approval submitted); `download.off` (switch off)                                                                                           |
| `GET ads/items/{item}/comments`                                                                                                                                                           | fixed 404                                                                                                                                                                     |
| `POST ads/items/{item}/comments` (`at_ms`, body ≤ 2000, drawing, request id)                                                                                                              | `comment.batch_submitted` (the current sending was submitted; wait for the next sending); limits                                                                              |
| `POST client-comments/{comment}/replies`, `/edit`, `/delete`                                                                                                                              | edit and delete: the author only, and only while a draft (`comment.submitted`)                                                                                                |
| `POST ads/items/{item}/decision` (`approved`, `changes_requested` + note?, or `clear`; `revision`)                                                                                        | `decision.needs_note_or_comment` (changes without a note and without a top-level comment of the brand on that item); `decision.submitted`; `stale`                            |
| `POST ads/batches/{batch}/submit` (`send_number`, request id)                                                                                                                             | `submit.incomplete` (Q7); `submit.already` (retry-safe: the same request id answers the first result); `submit.stale` (a newer sending exists); `batch.withdrawn` → fixed 404 |
| `GET ads/library`; `POST ads/library/{item}/play`, `/download`                                                                                                                            | fixed 404; download `download.off` unless a batch the ad was client-approved in has downloads on (RQ8)                                                                        |

### 4.3 Audit entries (ids and codes only; payload keys registered in `AuditPayloadKeys.php`)

`client_ad_batch.sent` (batch, wave, item count), `.downloads_changed` (on/off), `.withdrawn`, `.sent_again` (send number, item count); `client_ad.decision_drafted` is **not** audited (a draft); `client_ad_batch.submitted` (submission, counts) with `actorType: 'client_person'`; `client_ad_submission.forwarded` (submission, job ids, round ids); `client_ad.downloaded` (item) with `actorType: 'client_person'`; `editing.comment_added` and `editing.comment_replied` gain an `audience` word in the payload. No comment text, no note, no name, no file name.

### 4.4 Rate limits

Portal: comments under the existing `portal-comments` (30/min per person) plus the PL-7 caps (1000 per version, 500 a day per person); decisions under `portal-answers` (60/min); `portal-ads-submit` new, 6/min per person; play and download `portal-ads-media` new, 120/min per person. Agency: PL-7's `editing-write`, `editing-comments`, `footage-link`.

---

## 5. The client's wall, with its proof

**Rule:** a client person reaches only (a) batches with `state = sent` of their own brand, (b) items of those batches that are live or earlier sendings of the same batch, (c) only the sent version of each item, (d) only client-audience comments, (e) only through portal routes.

| Proof                                                      | How                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Every editing and review route refuses a client person** | Extend `PortalWallTest` (A): it already walks every non-portal route that needs a login and asserts 401 for a client session shown four ways; the 48 editing routes and every new agency route are in that walk. Add an explicit list test: enumerate `Route::getRoutes()` whose name starts `editing.` or URI contains `/editing/`, assert each is non-portal, needs `auth:web`, and is in the wall walk (so a new route cannot slip in unclassified). |
| **Portal routes are only the listed ones**                 | The pinned portal table (`PortalWallTest.php:198`) gains exactly the §4.2 rows; parameters `{batch}`, `{creator}`, `{item}`, `{comment}` join the allow-list.                                                                                                                                                                                                                                                                                           |
| **Brand A reaches nothing of brand B**                     | Two brands of one agency and a brand of another agency, each with a batch; for every §4.2 route, a person of A with B's ids gets the same 404 body as a missing id (byte-equal). Positive control: A's own ids answer 200.                                                                                                                                                                                                                              |
| **Only sent versions**                                     | An ad with V1 sent, V2 uploaded and agency-approved but not sent, V3 uploading: every portal response is searched for V2's and V3's ulids and object keys (one negation each); play returns V1's key; after "send again" with V2, V2 is reachable and V3 is not.                                                                                                                                                                                        |
| **Only the client conversation**                           | The canary of §3.3.                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| **No raw footage, kit, job thread, notes**                 | The portal has no route to them (route table pin); a canary job note and job message with markers are searched for in every portal response.                                                                                                                                                                                                                                                                                                            |
| **Withdrawn batch**                                        | After withdraw, every portal route with its ids answers the fixed 404 (one test per route).                                                                                                                                                                                                                                                                                                                                                             |
| **Agency and admin sessions cannot use portal ad routes**  | `PortalWallTest` (B) already walks every portal route; it covers the new ones.                                                                                                                                                                                                                                                                                                                                                                          |
| **Editor and client never see each other's names**         | §3.4.                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| **Web side**                                               | Portal architecture test: no import of `apps/main` code or of `editingApi`; the portal's player lives in `packages/client-view` (or a new `packages/review-player`, §7) and takes an API adapter.                                                                                                                                                                                                                                                       |

Break-revert each: remove the brand filter in the item resolver; let the play route use `current_version_id`; drop the audience rule for the client viewer; drop a route from the wall walk.

---

## 6. Races that need a real two-connection proof (PostgreSQL, the PL-7 lock-proof harness)

| Race                                                    | Lock and rule                                                                                                                         | Proof                                                                                                                                                                   |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Two client people decide one ad at once                 | `client_ad_drafts` row by unique `item_id` + `revision`; the batch row `FOR UPDATE` in decision and Submit                            | two connections; the second waits, then gets `stale`; exactly one row; a HOLD proof (the second blocks while the first holds the lock)                                  |
| Submit while a colleague comments                       | Submit takes the batch row `FOR UPDATE`; comment write takes it `FOR SHARE` and re-reads `submitted`                                  | comment lands before (included in the submission) or after (refused `comment.batch_submitted`); never a submitted batch with an unsubmitted comment of the same sending |
| Agency "send again" while the client submits            | both take the batch row `FOR UPDATE`; Submit carries `send_number`; send again refuses while the sending is not submitted             | either Submit wins (send again then proceeds) or the send number moved (Submit refused `submit.stale`)                                                                  |
| New internal version while a batch is out               | none needed for correctness: items pin the version; the proof is that `EditingAdUploads::commit` never writes `client_ad_batch_items` | two connections: commit of V3 and a portal play read; play always returns the sent version                                                                              |
| Withdraw while the client reviews                       | withdraw takes the batch row `FOR UPDATE` and refuses after Submit; portal writes take `FOR SHARE` and re-check state                 | a decision after withdraw is the fixed 404; withdraw after Submit is refused                                                                                            |
| Send to editor twice (two managers)                     | submission row `FOR UPDATE`, `forwarded_at`                                                                                           | one round per job; the second gets `submission.forwarded`                                                                                                               |
| Batch creation with a job already in another live batch | job row `FOR UPDATE` (PL-7 job lock)                                                                                                  | the second create fails `batch.job_in_live_batch`                                                                                                                       |

Each lock gets a break-revert that turns its proof red alone (tech-debt 151 is the warning from PL-7.2).

---

## 7. Screens

All new strings in 24 locales (`en` written, 23 machine-written, said so). Each screen at 1600 and 390, with empty, loading and error states; each frame screen gets the difference table (WORKING-PROCESS §4.2). **With the flag off, no page gains a node or a request** (Vitest per page, and the walk baselines unchanged).

**The player for the portal.** The PL-7.3 player parts move from `apps/main/src/modules/editing/review/` into a shared package (`packages/client-view`, or a new `packages/review-player` if Q10 says so) with an API adapter (agency adapter calls `editingApi`; portal adapter calls `portalApi`) and their strings moved with them. **This is the biggest single risk to the agency walk baseline**: the agency review page must look and behave exactly as now. Proof: the PL-7.3 Playwright specs, the walk baselines and a Vitest snapshot of the agency page, all before and after the move, in a step of its own with no other change.

| Screen                                                                    | Where                                                              | What it shows                                                                                                                                                                                                                                                  | Flag off      |
| ------------------------------------------------------------------------- | ------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| **Send dialog** (frame 07, minus R1/R11 parts)                            | Wave's Deliverables page, button "Send to client" (admin, manager) | Batch name; jobs that are fully approved, ticked by creator (a job in another live batch shown disabled with its batch name); "Allow downloads of approved ads" (on); optional note (Q4); "Preview as client"; Send. Staff see the button disabled with a line | button absent |
| **Batch states** on the Deliverables page                                 | rail "Client batches"                                              | Each batch: name, "With the client · sending 2", "Feedback received", "Sent to editor", "Approved by the client", "Withdrawn"; counts; "A newer version exists than the one the client has" per ad                                                             | rail absent   |
| **Feedback view** (no frame)                                              | from the rail                                                      | per creator and ad: the client's decision with the person's name and time, note, the client conversation (reply box), the internal conversation (comment box, for the editor); "Send to editor"                                                                | —             |
| **Portal Ads tab** (frame 12 bar)                                         | portal header                                                      | list of batches (one → open it directly)                                                                                                                                                                                                                       | tab absent    |
| **Batch overview** (frame 12, 16)                                         | `/b/:key/ads/:batch`                                               | title, wave, counts; folder cards per creator; hint; footer with progress, counts and Submit                                                                                                                                                                   | —             |
| **Creator folder** (frame 14)                                             | `/b/:key/ads/:batch/c/:creator`                                    | ad cards with picture, play, duration, version badge, neutral label, "Catalyst · date", comment count, decision menu, download (approved + switch)                                                                                                             | —             |
| **Player for a client** (frames 15, 15b, 15c)                             | `/b/:key/ads/:batch/i/:item`                                       | the shared player; decision block; tabs Comments / Script / Details; footer                                                                                                                                                                                    | —             |
| **Submit and confirmation** (frames 16, 17)                               | dialog then page                                                   | "Send your feedback?" with counts; then "Thanks <first name> — feedback sent", counts, "What happens next" without dates, "View my comments", "Download <n> approved ads" (when allowed)                                                                       | —             |
| **Home "what needs you"**                                                 | portal Home                                                        | "Review <n> ads in <batch name>", button "Review" (A1 pattern of PL-6X.2); after Submit nothing until a new sending                                                                                                                                            | item absent   |
| **Editor's round with "Client" comments**                                 | editor revision page (PL-7.3)                                      | client comments with a "Client" label; the agency note; unchanged otherwise                                                                                                                                                                                    | unchanged     |
| **Ad library, agency**                                                    | Brand page, tab "Ad library"                                       | approved ads by wave and creator, play, download, filter by wave                                                                                                                                                                                               | tab absent    |
| **Ad library, portal** (P10 named in the sprint table; **no frame read**) | portal tab "Library" or a section of Ads (Q11)                     | the same, client side                                                                                                                                                                                                                                          | absent        |

390 px: the portal player stacks (picture, controls, then the panel as tabs below; drawing tools hidden as in PL-7: "drawing by touch not built"); folder cards one column; the footer becomes a compact bar with Submit. The agency Send dialog is a full-width sheet at 390.

---

## 8. Playback in the portal

- **Content-Security-Policy:** `media-src 'self' blob: <storage origin>`; `img-src` adds the storage origin (thumbnails) and the API origin (pictures streamed by the API); `connect-src` adds the API origin (§2.4). No `unsafe-*`, no wildcard.
- **Addresses (ruled, RQ12, 2026-12-09):** the API issues a signed inline address for the **sent** version and its thumbnail only after the client wall has passed for that exact sent version; never an unsent version or raw footage; **15 minutes (900 s)** for play and thumbnails, **5 minutes (300 s)** for downloads; never logged, stored, mailed or put in a notification; the response is `no-store`. Replaces PL-4.2 ruling 13 for ad videos and thumbnails (§R.2).
- **Footage rule when the browser cannot play the file:** the PL-7 rule (`videoWidth === 0` or an error) shows "This browser cannot play this file." For a client: "Download" is offered only when downloads are allowed for that item (approved and switch on); otherwise "Try Chrome, Edge or Safari, or ask your agency for a copy." MOV files from the editor are the likely case (PL-7 accepts MOV); not proven in Safari or Firefox (PL-7 close-out).
- **Downloads (R7):** one signed address per file, the browser fetches them one after another with a visible progress line; neutral file names `<creator display name>_<market>_<hook letter>_V<n>.<ext>` built on the server from allow-listed fields (never `original_filename`, PL-4.2 ruling 1; RQ13). Library downloads for client people follow the batch's switch (RQ8).

---

## 9. Notifications and mail (24 locales; no reminder, R8)

| Who                                                                                          | When                                                               | Channel                                                                           | Content                                                                                                                                                                    |
| -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------ | --------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Every person of the brand whose access is not removed                                        | batch sent                                                         | mail (not queued with the address; sent after commit like the PL-4.2 Notify mail) | fixed text: "<Agency> has sent ads for your review", batch name, count, the plain portal link to the Ads tab. No thumbnails, no free-text note (Q4), no reviewer name step |
| Same                                                                                         | sent again                                                         | mail                                                                              | fixed text: "Updated ads are ready for your review", batch name                                                                                                            |
| The sender, the wave's creator (strategist), admins and managers (PL-5.1 ruling 14 audience) | client Submit                                                      | bell + mail (at most one mail per 30 minutes per recipient and batch)             | ids only in data; text "<Brand> sent feedback on <batch name>: <a> approved, <c> changes"                                                                                  |
| Same                                                                                         | an agency reply is not notified to the client (portal has no bell) | —                                                                                 | —                                                                                                                                                                          |
| Editor                                                                                       | Send to editor                                                     | the existing PL-7 bell and one "changes requested" mail per round                 | unchanged text, plus "includes client feedback" line                                                                                                                       |
| Client                                                                                       | after Submit                                                       | none (frame 17's copy mail left out, Q6)                                          | —                                                                                                                                                                          |
| Anyone                                                                                       | before Submit                                                      | nothing                                                                           | —                                                                                                                                                                          |

---

## 10. Board

- **To "Client review":** when a batch is sent (or sent again) containing an ad of a wave creator's job, that creator's card moves from `in_edits` to `client_review`, by rule (`BoardCardMoveService::moveByRule`), with a movement row. A card not in `in_edits` (dragged by hand elsewhere) is not moved; the agency gets the existing "card not moved" bell pattern.
- **To "Approved":** when every ad of every job of that wave creator is client-approved.
- **Back to "In edits":** on "Send to editor" for a job of that creator.
- **Back from "Client review" on withdraw:** to `in_edits` if it was moved there by this batch (read from the movement row, as `backFromEdits` does).
- The derived ads chip (`EditingBoardMarker`) gains client words: "With client", "Client: 2 changes", "Client approved".

---

## 11. Erasure

| Person                            | What stays                                                                                                                                                                                         | How the author is shown                                                                    |
| --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| **Client person** (Delete person) | submitted comments (text and drawings), submitted decisions, submissions; the person columns become null (`nullOnDelete`, the `wave_client_comments` precedent)                                    | "a former client contact" to the agency and colleagues; "Client" to the editor (as always) |
| Client person's **drafts**        | RQ14 (ruled): their unsubmitted draft decisions and draft comments are **deleted**; submitted ones follow the row above                                                                            | —                                                                                          |
| **Agency person**                 | everything; user columns become null by the existing PL-7 path                                                                                                                                     | "a former team member" (agency); to the client: the agency name only                       |
| **Editor**                        | everything (PL-7)                                                                                                                                                                                  | "a former team member"; never shown to the client anyway                                   |
| **Creator**                       | the ads and the library entries (PL-7 R2: kept, no time limit); ad file names wiped (PL-7); the creator's display name leaves the client view and the download names (shown as "a former creator") | —                                                                                          |

Erasure registry: the new tables and columns classified; Erasure folder run before each push (WORKING-PROCESS §4.1 item 7).

---

## 12. Tests

- **Pest** by file on SQLite; on PostgreSQL by file for locks, unique indexes and transactions (throwaway `pl8_test`); migrations rehearsed up, down, up on **16, 17 and 18**, lock proofs on 16 and 18. Audit, Erasure, Tenancy folders on both before each push; **Strategy folder** before the push that adds the flag (it pins `/me`'s keys); the `EditorWall` folder.
- **Vitest:** portal (API client, pages, flag-off no-node, isolation and CSP architecture tests), `apps/main` (Send dialog, batch rail, feedback view, library tab, the moved player), the shared package.
- **Playwright:** `apps/main/playwright/pl8/` (send, feedback, send to editor, send again, library) and `apps/portal/playwright/pl8/` (sign in, review, draw, decide, submit, confirmation, download, library) plus the cross-host Part P config; **every spec of PL-8 run alone before any push that changes a screen** (WORKING-PROCESS §4.1 item 11), plus the PL-7 specs because the player moves.
- **Break-reverts** for every gate in §2.8, §3.3, §3.4, §5 and §6.
- **Flag-off proof:** every new route 404 (agency) or the fixed 404 (portal) with the flag off and with each prerequisite off; no new node or request on Deliverables, Brand page, portal Home and header; mails not sent.
- **Walk baselines** 126 and 146 unchanged (CI job `walks`); new pages on `new-routes.mjs`.

---

## 13. Parts and size

| Part                                      | Contents                                                                                                                                                                                                                                                                                                                              | Rough size                              |
| ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------- |
| **Part 1 backend** (push 1)               | P (cookies, CORS, CSP generator, portal web token handling, tests, docs addenda); the flag; batches, items, send, withdraw, downloads switch; the client's wall (portal reads, play, download, route tests, canaries); the two conversations (audience column, the one scope, drafts, decisions draft, editor/client name presenters) | **L** (P ≈ 1.5 days; the rest ≈ 4 days) |
| **Part 2 backend** (push 2)               | Submit; feedback view data; Send to editor (rounds); send again; final approval; board moves and chip; library reads; notifications and mails; erasure; lock proofs                                                                                                                                                                   | **L** (≈ 4 days)                        |
| **Screens** (push 3, after Pedram's walk) | the player moved to a shared package (own step first); agency Send dialog, rail, feedback view, library tab; portal Ads tab, overview, folder, player, submit, confirmation, Home item, library; 24 locales; design tables; Playwright                                                                                                | **XL** (≈ 6 to 7 days)                  |

**Is one chunk safe?** It can be built as one chunk only because the backend goes out in two pushes and the screens are held for one walk. Honestly it is **too large for one walk**: about 12 screens on two apps, a moved player that the agency's PL-7 walk depends on, and Part P which changes how every portal page signs in. **Where I would cut (Q15):** (1) **Part P as its own small push and staging deploy first**, so staging can sign people in before anything else and the change is walked alone; (2) if still too large, the **library and downloads** as a second, small walk at the end. Recommendation: cut (1) at least.

### 13.1 Stages as ruled (2026-12-09, RQ15 and "one walk, ruled again")

Pedram ruled one chunk, one walk, one staging deploy after PL-8. The estimate and the doubt above are kept as written. The shape:

| Stage                                                            | Contents                                                                                                                                                                                                                                                                                                               | Push                                                         | Rough size      |
| ---------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------ | --------------- |
| **Stage 1 Part 1, commit 1: Part P**                             | cookies and the domain setting, the anti-forgery name, CORS, proxy trust (§2.12), the CSP generator, the portal's token handling, every PL-4.1 test that changes (§2.7), break-reverts (§2.8), document addenda. **Its own commit, complete with its tests**, so it could be deployed alone if Pedram later decides so | pushed with Part 1                                           | ≈ 1.5 days      |
| **Stage 1 Part 1, the rest**                                     | the flag; batches, items, send, withdraw, downloads switch; the client's wall; the two conversations                                                                                                                                                                                                                   | push 1 (with Pedram's word)                                  | ≈ 4 days        |
| **Stage 1 Part 2**                                               | Submit; feedback; Send to editor; send again; final approval; board; library reads (with RQ8); notifications and mails; erasure (RQ14); lock proofs                                                                                                                                                                    | push 2                                                       | ≈ 4 days        |
| **Stage 2 Session A**                                            | move the PL-7 player into `packages/client-view` (RQ10) with **no change to the agency and editor review pages**. Proof: every PL-7 browser spec, each run alone; the agency (126) and creator (146) walk baselines unchanged; nothing else in the session                                                             | not pushed before the walk (screens rule); committed locally | ≈ 1.5 to 2 days |
| **Stage 2 Session B**                                            | precondition: frames P10, 15b, 15c and 06 read by the main session, pictures included (RQ11). The new screens on both apps (§7), 24 locales, design difference tables, Playwright                                                                                                                                      | not pushed before the walk                                   | ≈ 4.5 to 5 days |
| **Pedram's walk** (one), fixes, close-out                        |                                                                                                                                                                                                                                                                                                                        | push 3 after the walk                                        | —               |
| **One staging deploy after PL-8**, then the proof steps of §2.12 |                                                                                                                                                                                                                                                                                                                        | —                                                            | —               |

My doubt stands as written above: it is large for one walk. The two screen sessions make the player move provable on its own before any new screen is built, which is the main risk to the agency's PL-7 walk.

---

## 14. OPEN QUESTIONS for Pedram (as asked; all ruled 2026-12-09, see §R)

1. **Parent-domain cookies and the marketing site.** In production a portal cookie for `.catalyst-growth.com` is also sent to `www.catalyst-growth.com` (the marketing site), and so are main's and admin's today if `SESSION_DOMAIN` is the parent domain. **Recommendation:** ask the colleague who runs `www` to confirm it is hosted by us or by a host we trust, and record the answer on the merge checklist; no code change. **Reason:** the ruling stands; the risk is a third party seeing session cookies in its logs.
2. **Sentry in the portal.** **Recommendation:** a tech-debt row now, not in this sprint. **Reason:** it is a new data path for client people that needs a privacy line from Jordan and a new Sentry project; the sprint is already large.
3. **Do the brand's people see each other's draft comments before Submit?** **Recommendation:** yes, colleagues see all of the brand's drafts with names, marked "Not sent yet". **Reason:** R3 says the client side decides together; hidden drafts would let two people write the same thing.
4. **The optional message from frame 07.** **Recommendation:** keep it, shown at the top of the batch overview in the portal, never in the mail. **Reason:** free text in mail breaks the PL-6X "never in a mail" line, but the message is useful on the page.
5. **"Review by" date (frames 07, 08, 12).** **Recommendation:** leave out. **Reason:** with no reminder (R8) and nothing enforcing it, a date is only text; it can be part of the message (Q4).
6. **The copy of the feedback by mail (frame 17).** **Recommendation:** leave out. **Reason:** it would put comment text in a mail; "View my comments" covers it.
7. **When can Submit be pressed?** **Recommendation:** as the frames show, only when every ad of the current sending has a decision. **Reason:** the agency then always gets a full answer to plan one round; a partial Submit would need a second Submit per sending.
8. **Downloads in the library.** R7 ties downloads to a per-batch switch. **Recommendation:** in the library, approved ads are always downloadable (R9 says "with play and download"), whatever the batch's switch was. **Reason:** the switch is about the review moment; the library is the final archive.
9. **A bell in the portal.** The frames show a bell with a count; the portal has none. **Recommendation:** no bell; Home's "what needs you" plus the mails. **Reason:** a bell is a new portal notification system, outside this sprint's rulings.
10. **Where the shared player lives.** **Recommendation:** `packages/client-view` (already used by both apps). **Reason:** one less package; the alternative is a new `packages/review-player`.
11. **Portal library placement (frame P10 not read).** **Recommendation:** a "Library" section under the Ads tab, below the batches. **Reason:** keeps the header to the five tabs of the frames; P10 to be read before screens.
12. **Videos and thumbnails by signed bucket address, not streamed by the API.** **Recommendation:** yes for both. **Reason:** PL-4.2 ruling 13 streams pictures through the API; 2 GB videos cannot sensibly go that way, and thumbnails follow the videos' rule; addresses are short-lived, issued after every check, never stored.
13. **The download file name.** **Recommendation:** `<creator display name>_<market>_<hook letter>_V<n>.mp4`. **Reason:** the client needs to tell files apart; it uses only fields the client already sees, never the editor's file name.
14. **Drafts of an erased client person.** **Recommendation:** delete their unsubmitted draft decisions and comments. **Reason:** they never reached anyone; keeping them would show text from a person who asked to be removed.
15. **Cutting the chunk.** **Recommendation:** Part P pushed, deployed to staging and walked on its own first; the rest as ruled. **Reason:** it changes how every portal page signs in, and staging needs it before any of PL-8 can be tried there.
16. **Main and admin's shared `XSRF-TOKEN`.** Not a PL-8 change and not broken today. **Recommendation:** a tech-debt row (give main and admin their own token names one day), no change now. **Reason:** out of scope; recorded so nobody copies the shared name again.

---

## 15. Standards this plan applies

PROD-DATA RISK line (§1); schema-only additive migrations with `lock_timeout`, rehearsed on 16, 17, 18 (R7 of PL-7 kept); new migrations rather than in-place edits even where allowed; one 404 for every portal miss; allow-list presenters and canaries (PL-4.2 ruling 15, PL-5.1 ruling 12); the editor wall classification for every new route; `Event::fake` split and real-rendering mail tests per locale; transactional audit with literal payload keys; idempotent, retry-safe POSTs with request ids; no vacuous negations; break-revert for every gate; flag off = no node and no request; walk baselines unchanged; design difference tables; 24 locales with the machine-written note; honest "not run / not read / not proven".
