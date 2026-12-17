# Catalyst Engine — Ad-Hoc Changes Log

A running record of changes made **outside** the sprint plan and the phase roadmap —
out-of-band UX improvements, polish, small fixes, and tech-debt paydowns that don't
belong to any numbered sprint. The aim is simple: nothing the platform does should be
unexplained. If a change isn't a sprint and isn't on the roadmap, it lives here, so any
developer (or future us) can open this one file and know **what changed, why, and where**.

This file is the **index and history** for ad-hoc work. Changes that go through the full
chunk loop still get their own detailed review file in `docs/reviews/`; the entry here is
a short pointer to it, not a duplicate.

---

## How this file works

**Scope.** Any change not driven by the active sprint or the phase spec: UX tweaks, copy
fixes, accessibility, performance polish, small bugfixes, doc corrections, tech-debt
cleanup. If it _is_ part of a sprint, it belongs in that sprint's review, not here.

**Relationship to the existing workflow.** Ad-hoc changes still follow the house loop —
inventory (when the surface is unknown) → kickoff with locked decisions → plan-pause →
build → spot-check → two-commit pair → push. This file doesn't replace that; it's the
durable record so the work isn't invisible afterward. Larger ad-hoc changes get a full
`docs/reviews/<name>-review.md` and this log just links to it.

**Entry lifecycle.** An item starts in **Live Status** (below) when proposed, moves through
`In progress`, and graduates into the **Change Log** as `Landed` once merged. Parked or
dropped items stay in the log with that status so the decision is on record.

**Reading a `Status:` line.** `Status: Landed (push HELD)` records the state at
entry-writing time — it is a **close-time snapshot, not a live claim**. Many older entries
still carry it despite having been pushed long since; the marker means "the push was held
when this was written," never "the push is held now." **Live push state is `origin/main`;
live deploy state is the resumption template's Pushed-≠-deployed section.** Those two are
the only authorities, and they are the reason older entries are deliberately **not**
retro-edited: rewriting history to track a moving fact is how the drift started.
**Convention change (2026-07-26):** new entries write `Status: Landed` plain and keep push
state out of this file entirely, so an entry can never go stale by standing still.

**IDs.** Each entry gets a stable `AH-NNN` id so it can be referenced from commits,
reviews, and conversations.

**Entry template** (copy this for each new change):

```
### AH-NNN · <short title>

- **Status:** Proposed | In progress | Landed | Parked
- **Date:** YYYY-MM-DD (landed date, or last-updated while open)
- **Why:** the user problem / motivation in one or two sentences
- **What:** the change in plain terms
- **Touched:** files / modules / surfaces affected
- **Decisions:** any locked calls made along the way
- **Ref:** kickoff / review file / commit(s), if applicable
```

---

## Live Status (open + in-flight)

| ID          | Title                                                                                    | Status                                                           | Notes                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ----------- | ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| —           | Campaign Drafts tab — independent review                                                 | Pending                                                          | Merged in code; review file reads "pending independent review pass."                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| AH-104      | Account deletion (umbrella)                                                              | In progress                                                      | Inventory and PII map APPROVED 2026-10-20. Split into AH-104a..e below. No code yet.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| AH-104a     | Erasure engine (command, dry-run, ledger)                                                | Built                                                            | All stages incl. 4e on the app role; read-backs B-D in. Nothing erased in prod; pgsql unproven.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| AH-104b-del | Deletion request flow + Security page                                                    | Part B built (local)                                             | Part A pushed. Part B cleared and pushed; walk 2026-10-22: W10 gap fixed (recovery-code switch), sheet alignment fixed, both unpushed.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| AH-104c     | Admin erasure queue, Erase button, hold                                                  | CLOSED 2026-10-26                                                | C1, C2, C3 built, cleared, walked (W1 to W8 pass) and pushed; flag off, nothing deployed. C4 (first real erasure) is a named act after the deploy.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| AH-104d     | In-app sign-up (was AH-104b)                                                             | CLOSED 2026-10-28                                                | Pushed, CI green, not deployed. Device walk W1-W14 passed; fixes on the way: different-address link, back arrow (W8), session refresh (W11), Maltese labels (W12), app line on already-verified (W14). Follow-up: tech-debt 17 (post-deploy). `in-app-signup-review.md`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| AH-124      | A mail link fails on the first visit of a fresh browser (419, "Something went wrong")    | Built 2026-12-16 (main web, admin web)                           | Found on staging 2026-12-16 (a fresh Chromium: first visit 401 + 419 and the generic words, second visit the right words). The shared web client retries a write refused with 419 once with a fresh token; verify email and reset password say what to do if the 419 survives (24 locales, 23 machine-written). Also (2026-12-17): the reset page shows the words for an expired, invalid or used link (tech-debt 226, closed); the invitation pages show the 419 words. Cause NOT PROVEN until the iPhone walk. No API code, migration or flag. Code `5f6c2033`, `3e323a96`. Review: `ah-124-review.md`. Deploy: staging first; production waits for the staging walk (`deploy-log.md`, AH-124, PENDING). Tech-debt 225 open, 226 closed.                                                                                                                                                                                                                                                                                                                              |
| AH-121      | Sentry error reporting (API, main web, admin web, phone app)                             | Deployed 2026-11-15 (API, main web, admin web; phone in build 6) | Four projects in the `catalyst-engine` org (EU), errors only, no replay, no session tracking; user block is the account ulid only; scrubber on every surface; releases by tree hash; phone gets it in build 6 with a pnpm patch for the native options. Trials against the real projects passed from raw JSON (web, admin, native crash baseline `5878a46c…`). **No production DSN is set; no migration, no data write.** Deploy: `deploy-ah121-ah122.md` (same web deploy as AH-122; worker restart gated by Q10 `0 0`). Privacy texts, DPA registry and store label updated (engineering view, not legal advice); public web notice sent to Jordan: not yet, publication not read. Plan and evidence: `sentry-plan.md`. Tech-debt rows 31 to 39. **Deployed 2026-11-15 (evening CET; checks partly read, tree-hash check failed, see `deploy-log.md`).** Production events read: API, main and admin signed-out, main signed-in (PASS on the privacy rules; a breadcrumb carry-over across an account change found and fixed in a later code commit, not yet pushed). |
| AH-122      | Country-code picker shows several countries as selected for a shared dial code           | Deployed 2026-11-15 (main web)                                   | Found in the build 5 device walk, step 12, 2026-11-13 (reported): a dial code shared by several countries (+1) shows several countries as selected. Cause (as reported): both pickers bind `item-value="dialCode"` (`ProfileBasicsForm.vue:542-583`). Also on creator web. Fix ships to web by deploy and to the phone in build 6. Fixed in `911e0b75` (main web only; no API, migration or flag). Local look 2026-11-13: Canada and Bahamas each one flag, one selected row. Not on a device, not on production. Deployed 2026-11-15 in the AH-121 web deploy; Pedram confirmed the picker on production (one flag, one selected row). See `deploy-log.md` (AH-121 entry).                                                                                                                                                                                                                                                                                                                                                                                             |
| AH-120      | Brand exclusivity between campaigns                                                      | Deployed                                                         | A creator selected on a campaign that names brand B cannot apply to B's campaigns while the selection or the strategist's date holds; the agency is warned, never blocked. Additive migration (`campaigns.exclusivity_ends_on`, table `campaign_exclusive_brands`); flag `campaign_brand_exclusivity_enabled`. Landed 2026-11-11, **DEPLOYED 2026-11-12** with AH-115 (`deploy-log.md`); flag ON 2026-11-12 (reported). CI green at `28df3f27`. Open: native build 5 and the phone walk. Proof counts for AH-120 alone: **not read**. Plan: `brand-exclusivity-plan.md`; no review file.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| AH-115      | Creator web adopts the native look; creator inbox v2; Notifications page                 | Deployed                                                         | Creator and onboarding shells, three auth screens and shared chat/inbox/notices take the native look on the web through runtime creator themes; native unchanged except the Roboto fix. New flag `messages_v2_creator_inbox_enabled` (default OFF). One additive migration (index on `relationship_threads(creator_id)`). Agency 126 / 126 identical. Pest SQLite 4613 + 36 skipped, Postgres 4649; Playwright main 57, admin 2. **DEPLOYED 2026-11-12** together with AH-120 (`deploy-log.md`, entry "AH-115 + AH-120"); native build 5 (`CURRENT_PROJECT_VERSION` 5) uploaded and walked on a device 2026-11-13 (AH-122 and two walk steps open, `deploy-log.md`); the creator-inbox flag was flipped ON out of order (reported). Bell fix (build 4 walk): creator bell goes to the Notifications page below md, restyled single-scroll popover above; agency identical in a same-sitting 126 / 126. Review: `creator-restyle-review.md`; plan: `creator-restyle-plan.md`.                                                                                            |
| AH-119      | Messages v2 (unified inbox, owner, brand colour, links and images, edit, delete, search) | Deployed                                                         | Two flags, both OFF at deploy (Stage A `messages_v2_inbox_enabled`, Stage B `messages_v2_edit_search_enabled`). Four additive migrations; API, agency and creator web, 24 locales, build 4 prep. Pushed 2026-11-06, **DEPLOYED 2026-11-06** (stacked sitting, reported; details **not read** until the colleague returns the runbook); entries `DEPLOYED`. Pest SQLite 4596 + 36 skipped, Postgres 4631; Playwright 54 + 2. Review: `messages-v2-review.md`; plan: `messages-v2-plan.md`. Build 4 prod walk 2026-11-08 passed 9 of 10, and photo upload (step 3) passed on 2026-11-09 after the native-origin S3 CORS rule: 10 of 10 (reported; tech-debt 19 CLOSED); flags ON (reported).                                                                                                                                                                                                                                                                                                                                                                              |
| AH-118      | Campaign rules (region-restricted apply; agency edits an offer amount)                   | Deployed                                                         | Two flags, both OFF at deploy. API A1 to A8 (two additive migrations), agency and creator web, admin push-type entry; pushed 2026-11-05, **DEPLOYED 2026-11-06** (stacked sitting, reported; details **not read** until the colleague returns the runbook); entries `DEPLOYED`. Pest 4314, Playwright 48 + 2. Native build 4 follows the web deploy. Review: `campaign-rules-web-review.md`; plan: `campaign-rules-plan.md`. Build 4 prod walk 2026-11-08 passed 9 of 10, and photo upload (step 3) passed on 2026-11-09 after the native-origin S3 CORS rule: 10 of 10 (reported; tech-debt 19 CLOSED); flags ON (reported).                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| AH-117      | Admin list navigation (URL state and scroll restore on back)                             | Deployed                                                         | Approvals, KYC queue, All creators, Agencies, Creator app keep page, page size, filters and search in the URL; back restores them and the scroll. Admin SPA only; pushed 2026-11-04, **DEPLOYED 2026-11-06** (stacked sitting, reported; details **not read** until the colleague returns the runbook); entries `DEPLOYED`. Vitest admin 690 / 690; break-reverts: 135 listed, 131 caught, 1 caught by another spec, 3 equivalent or duplicate (all explained). Review: `admin-list-navigation-review.md`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| AH-116      | Agency UX batch (counts, Discover age, pool filters, links, files strip, Message)        | Deployed                                                         | Seven items, API (A1 to A3, additive) then main web (W1 to W7); pushed 2026-11-02, **DEPLOYED 2026-11-06** (stacked sitting, reported; details **not read** until the colleague returns the runbook); entries `DEPLOYED`. Creator walk 142 / 142; Pest 4184; Playwright 41 + 2. A1 to A3 were pushed early (process miss, recorded). Review: `agency-ux-batch-review.md`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| AH-114      | Agency app restyle from Figma (web only)                                                 | Landed                                                           | 24 agency routes on the Figma look, dark and light; creator, native and admin byte-identical (142 / 142). Web build of `apps/main` only; **DEPLOYED 2026-11-02 about 08:15 CET** (main Netlify site from mirror `c295185` = GitHub `1bc398e8`; API untouched), entry in `deploy-log.md`. Review: `agency-restyle-review.md`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| AH-113      | Deletion date wording: "deleted after {date}"                                            | Landed                                                           | Pushed 2026-10-29; 24 locales x 3 strings; the API mail rides the API deploy (`queue:restart` already a step), the SPA strings ride the web build.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| AH-105      | App Store prep, iOS first (store listing, privacy, review notes, demo account)           | Built, push cleared 2026-10-29                                   | Inventory, plan and rulings D1-D10, Q1-Q8 in `store-prep-inventory.md` and `store-prep-plan.md`. S1-S7 built and pushed; deliverables in `docs/store/`. Waiting on Pedram's checklist (plan §8), the web and API deploy, TestFlight build 3, the device walk. Not deployed.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| AH-111      | Native approved banner reworded (no "coming soon")                                       | Landed                                                           | Pushed 2026-10-29, not deployed; rides the web build and build 3. Follow-up: reword the web banner after the store release (tech-debt, AH-105 row 1).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| AH-112      | "Report a problem" in the creator threads                                                | Landed                                                           | Pushed 2026-10-29, not deployed; rides the web build and build 3. Device walk: with and without a mail account; the always-visible fallback line and copy button.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| AH-110      | i18n completeness, `creator.json` x flaky ten                                            | Queued                                                           | Ruled 2026-10-28: own chunk after AH-105; not a launch blocker for en/es. Tracker: tech-debt "AH-001 i18n completeness". ~180-205 keys/locale + 9 hybrids.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| AH-104e     | Stop writing PII into audit snapshots                                                    | Queued                                                           | Own chunk, after 104a. Changes audit content: its own stop-gate.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| AH-103d     | Reinstall marker (tech-debt 17)                                                          | Built, W3 pending                                                | Proof report written (22/22 break-reverts). Walk 2026-10-22: W1, W2, W4-W6 pass; W3 not walkable on a dev build, re-run on TestFlight build 3.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| AH-103c     | Biometric unlock                                                                         | Parked                                                           | Deferred to post-launch 2026-10-20. Inventory and rulings in `biometrics-inventory.md`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| AH-109      | Job-posted email footer shows ":agency"                                                  | Landed                                                           | Fixed and pushed 2026-10-19 (Mode B); not deployed, rides the API deploy.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| AH-103b     | Universal links (iOS first)                                                              | Landed                                                           | Pushed, not deployed. Device walk W1–W10 waits for the web deploy, C1–C7 and build 3.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |

> Pointer, not an ad-hoc item: **Sprint 10 (Payments/Escrow)** remains the deepest pending
> roadmap dependency, Stripe-gated. Tracked in `tech-debt.md`, not here.

---

## Change Log (newest first)

### AH-124 · A link from a mail fails on the first visit of a fresh browser (Mode A: plan, rulings, build)

- **Status:** Built (not deployed)
- **Date:** 2026-12-16
- **Why:** a person opening a link from a mail (verify email first of all) in a browser with no cookies for the site got "Something went wrong. Please try again." on the first visit and the right page only on the second. Reproduced on staging by the reviewer in a fresh Chromium (401 + 419 in the console).
- **What:** in cookie mode, a POST, PATCH or DELETE answered 419 makes one fresh preflight and is sent once more; a second 419 is thrown; GET, bearer mode and other statuses unchanged; `onUnauthorized` sees the final answer only. A 419 that survives shows, on the verify-email and reset-password pages, "We could not check this link in this browser. Open the link from the email again. If it still does not work, copy the link and open it in your usual browser."
- **Added 2026-12-17 (the reviewer's additions):** the reset-password page shows "This password-reset link is invalid or has expired. Request a new one." for an expired, invalid or used link, and the button is usable again (it showed nothing: tech-debt 226, closed); the agency and editor invitation page and sign-up opened from a creator's invitation show the 419 words. Code `3e323a96`.
- **Deploy (Pedram's ruling, 2026-12-17):** staging first, with fix 1 of `pl`; production only after Pedram has walked both on staging and asks for it.
- **Touched:** `packages/api-client/src/http.ts` and its spec; `apps/main/src/modules/auth` (`useErrorMessage.ts` and spec, `EmailVerificationConfirmPage.vue`, `ResetPasswordPage.vue`); 24 `auth.json` (English written, 23 machine-written); a new browser spec `apps/main/playwright/specs/ah124-mail-link-first-visit.spec.ts`. No API, migration, flag or setting.
- **Decisions:** the plan and rulings Q1 to Q7, a to f (2026-12-16) in `applicant-brief-and-ah124-plan.md` (branch `pl`); "Decided here" 1 to 6 in the review.
- **Proof:** Vitest api-client 246, `useErrorMessage` 25, auth folder 520; Playwright new spec 5, `failed-login-lockout-and-reset` 1, `invitations` 7, `invitations-error-paths` 2, each alone on a throwaway database; `vue-tsc` main and admin, ESLint, Prettier clean; break-reverts B1 to B8 and E1 to E3 in `ah-124-break-reverts.md`. CI: see the review once pushed.
- **Not proven:** the cause (overlap of two first requests, or WebKit's cookie view) until the walk on a real iPhone; the fix on staging; how often production hits it (419s never reach Sentry, tech-debt 225).
- **Found:** the reset-password page showed no words for an invalid or expired link (tech-debt 226, fixed 2026-12-17); Czech words in `hr`, `sk`, `sl` `auth.json` (added to the AH-046 Slavic entry, stays for PL-10).
- **Ref:** [`ah-124-review.md`](ah-124-review.md), [`ah-124-break-reverts.md`](ah-124-break-reverts.md), `deploy-log.md` (AH-124, PENDING). Code commits `5f6c2033`, `3e323a96`.

---

### AH-120 · Brand exclusivity between campaigns (Mode A, full loop)

- **Status:** Landed
- **Date:** 2026-11-11 (plan cleared and commits; deployed 2026-11-12, see Ref)
- **Why:** a creator working on a campaign for brand A should not be able to apply to a competing brand B's campaigns while that selection holds; agencies needed this stated per campaign, with a warning rather than a hard stop for the agency.
- **What:** a campaign can name the brands it excludes and an optional end date. A creator selected on a campaign that names brand B cannot apply to B's campaigns while the selection or the strategist's date holds. The agency is never blocked, only warned. Cancelled always ends the block; completed ends it only when no date is set; an explicit date wins (R1). API: `BrandExclusivity` service (`blockedBrandIdsFor`, `isBlocked`, `conflictsFor`, SQL mirror `scopeNotBlockedFor`); `AssignmentStatus::countsAsSelected()` and `endsExclusivity()`; `ValidatesBrandExclusivity` on campaign create and update; creator job detail `is_brand_locked` and `brand_lock_reason`; apply refusal 422 `job.brand_exclusive`; a skip leg in `JobPostedFanOutService`; `POST agencies/{a}/campaigns/{campaign}/exclusivity-conflicts` (read-only POST, R2; capped at 100 ids, recorded as a deviation); application list `has_exclusivity_conflict` and `exclusivity_conflict`; test helpers accept `exclusive_brand_ids` and `exclusivity_ends_on`; erasure registry rows and `AuditPayloadKeys` classification; no new `AuditAction`. R3: the campaign list payload omits the blocked brands. Web: `CampaignForm.vue`, `CampaignDetailPage.vue` Overview, `ApplicationsTab.vue` conflict chip, `InviteCreatorsDialog.vue` and `AcceptApplicationDialog.vue` warning, creator `CreatorJobDetailPage.vue` "Not available to you"; 18 strings across 24 locales (R5).
- **Touched:** `apps/api` (Campaigns, creator jobs, fan-out, Erasure registry, test helpers, one migration), `apps/main` (campaigns, creator job detail, 24 locales), `packages/api-client`, docs. Additive schema only: `campaigns.exclusivity_ends_on` (nullable date) and new table `campaign_exclusive_brands` (`campaign_id` cascade, `brand_id` restrict, `unique(campaign_id, brand_id)`, `index(brand_id, campaign_id)`); migration `2026_11_12_100000_add_brand_exclusivity_to_campaigns`. Flag `campaign_brand_exclusivity_enabled` (`CampaignBrandExclusivityEnabled`), default OFF.
- **Decisions:** rulings Q1 to Q12 in `brand-exclusivity-inventory.md`; R1 to R5 in `brand-exclusivity-plan.md` (R1 end rule above, R2 read-only POST, R3 list payload omits blocked brands, R4 native build 5 held until the AH-120 tip is bundled, R5 18 strings in 24 locales). `deploy-log.md` overrides the plan on restart: plan §7 says a restart is not required; the runbook and deploy-log say it is.
- **Proof:** CI green at `28df3f27`, run 43120555945, all four jobs (from `deploy-log.md`). Local web walk passed; agency 126 / 126 and creator 146 / 146 with the flag OFF (from `deploy-log.md`). Pest and Vitest counts for AH-120 alone: **not read** (no review file; see Ref). On production: a test list on the Cancelled campaign "Naked Wines - Wave 4 (UGC)" was written and removed through the app, which shows INSERT, SELECT and DELETE work for the app role on the new table (reported in `deploy-log.md`).
- **Not proven:** native build 5 and the phone walk; the colleague's answers on the deploy; the restart-timing confirmation (all open items in `deploy-log.md`). Deploy details beyond what the deploy-log entry states: **not read**.
- **Follow-ups:** tech-debt rows 25 to 29, found in the AH-120 walk (agency shell has no mobile layout; Playwright `--workers=2` flakes; `appIconAssets` on one Mac; plural forms capped at two; job-detail logo gap). Flag `campaign_brand_exclusivity_enabled` was flipped ON on 2026-11-12 between 09:13 and 09:17 CET, out of runbook order (`deploy-log.md`).
- **Ref:** [`brand-exclusivity-inventory.md`](brand-exclusivity-inventory.md), [`brand-exclusivity-plan.md`](brand-exclusivity-plan.md), `brand-exclusivity-shots/`; review file: **does not exist** (no `brand-exclusivity-review.md`). Commits, all 2026-11-11: `65f1a671` inventory (Q1 to Q12), `66997ca4` plan, `26fb4f52` A1 schema, flag, enum, `e5471666` A2 predicate, `c6194b50` A3 write path, `5339d2f4` A4 creator lock and apply refusal, `8a7f9612` A6 conflicts read and badge, `7b035654` A7 test helpers, `80e104b3` manifest classification, `7fb10291` W1 api-client, `745c905d` W2 form and Overview, `a6a8eb31` 18 strings x 24 locales, `d4b63dfc` Playwright spec; the fan-out skip (A5) commit: **not read**. Deploy: [`deploy-log.md`](../runbooks/deploy-log.md) entry for AH-115 + AH-120 (2026-11-12, range `6d7a9c28` to `28df3f27`, snapshot `snapshot-20261112`), runbook [`deploy-ah115-ah120.md`](../runbooks/deploy-ah115-ah120.md).

---

### AH-115 · Creator web adopts the native look, creator inbox v2 and Notifications page (Mode A, full loop, layers L0 to L5)

- **Status:** Landed (deployed 2026-11-12 with AH-120; see `deploy-log.md`)
- **Date:** 2026-11-09
- **Why:** the creator web still wore the generic Vuetify look while the native creator app had its own design system; Pedram wanted one product feel across web and app, and the creator side had none of the AH-119 inbox (unified list, tags, search) or a real Notifications page header.
- **What:** two runtime-registered creator themes (`creator-dark` is the native dark theme, `creator-light` is derived) used by the creator, onboarding and the three creator-reachable auth layouts; `useNativeLook()` (`isNativePlatform() || inject(CREATOR_LOOK)`) for look-only gates; `native.css` scope widened to the creator themes; the native onboarding chrome below `md`; shared chat, inbox and notices take the look by inject with flag-off pins; Inter on `.text-*` and overlays in the creator scope (this also fixes Roboto on the native app); creator inbox v2 (API `GET creators/me/message-inbox` and `message-search`, flag `messages_v2_creator_inbox_enabled` default OFF, `features.messages_v2_creator_inbox` on `/me`, Direct and "Brand · Campaign" tags, search by body, assignment rows deep-link to the chat, day-aware stamps through an opt-in `dayAwareStamps` prop); a Notifications page with a header and a settings button; index `idx_relationship_threads_creator` and creator-scoped unread aggregates; `CURRENT_PROJECT_VERSION` 4 to 5.
- **Touched:** `apps/main` (creators, onboarding, auth, messaging, notifications, agency-shared files by hash-pinned opt-in only, 24 locales, iOS project number), `apps/api` (Messaging, `/me` features, feature-flag admin and test-helper allow-lists, one migration), `packages/design-tokens` (`native.css`), `packages/api-client` (types), docs and walk tooling. One additive migration: `2026_11_09_100000_add_creator_index_to_relationship_threads`.
- **Decisions:** rulings Q1 to Q11 in the inventory. Accepted deviations (review, "Deviations"): the four shared auth screens and `/agency/sign-in` unchanged, the onboarding hamburger kept on mobile web, the native Roboto fix, the derived light theme, outlined fields without a fill, the progress-bar mask in the walk, the `dayAwareStamps` prop.
- **Proof:** CI green at the L3 push (run [42567604541](https://github.com/pedram-kh/Engine/actions/runs/42567604541)) and the L4 push (run [42638791357](https://github.com/pedram-kh/Engine/actions/runs/42638791357), all four jobs). At the L5 tip: Pest SQLite 4613 passed + 36 skipped, Postgres 4649 passed; Vitest main 4930 passed, 2 failed (`appIconAssets`, pre-existing and environmental); Playwright main 57 passed (incl. the two new specs), admin 2 passed; agency walk 126 / 126 identical (twice) to a recording of the pre-chunk runtime made with the fixed harness; creator walk re-baselined on purpose, 142 / 142 on four compares; break-reverts on the creator inbox API (flag gate: 1 test fails; creator scoping: 2 tests fail; restored) and on `dayAwareStamps` (2 fail; restored); EXPLAIN on Postgres 16 in the plan (L4.1).
- **Not proven:** native rendering of build 5 on a device (the walk list in the review); the derived light theme on a device; the index choice and build time at production size; the walk had a font race that made 12 agency and 40 creator targets flip between recordings (found and fixed in the tool at L5, tech-debt 24 CLOSED; both baselines re-recorded with the fixed harness, READMEs).
- **Follow-ups (tech-debt 20 to 24):** the shared auth screens, a light logo, the index watch, build 5 share limits; row 24, the walk font race, is closed. Row 6 (Notifications layout) closed for creators; row 19 (native S3 CORS) closed 2026-11-09.
- **Ref:** [`creator-restyle-review.md`](creator-restyle-review.md), [`creator-restyle-plan.md`](creator-restyle-plan.md), [`creator-restyle-inventory.md`](creator-restyle-inventory.md), [`ah-115-agency-baseline/`](ah-115-agency-baseline/README.md), [`ah-115-creator-baseline/`](ah-115-creator-baseline/README.md); deploy: [`deploy-log.md`](../runbooks/deploy-log.md).

---

### AH-119 · Messages v2: one agency inbox, owner, brand colour, links and images, edit, delete and search (Mode A, full loop, two stages)

- **Status:** Landed
- **Date:** 2026-11-06
- **Why:** agencies had two separate message surfaces (Direct conversations and campaign conversations) with no shared inbox, no owner, no brand grouping, no clickable links or inline images, and no way to correct or withdraw a message or search them.
- **What:** **Stage A** (flag `messages_v2_inbox_enabled`): one inbox of Direct and assignment threads (SQL union, cursor, facets), brand and campaign popovers with counts, a Mine chip, thread owner (admin and manager can reassign), brand colour (eight-key palette), assignment threads rendered in the agency fork of the relationship view, auto-links and inline images with paste, drop and paperclip attach on the shared surfaces (native polarity: link- and image-free messages render identical DOM). **Stage B** (flag `messages_v2_edit_search_enabled`): the sender edits for 15 minutes (open thread only) or deletes (any time); an "edited" mark and a "Message deleted" placeholder on both sides; edited originals and deleted text are kept hidden (never on any resource, never to the admin) and scrubbed at erasure; agency message search (Postgres full text, prefix; SQLite substring); `is_own` on search hits; brand colour on the campaigns table avatar; the in-app "What stays" text now names kept originals and deleted messages in 24 locales.
- **Touched:** `apps/api` (Messaging, Erasure registry and steps, Audit actions and payload keys, `/me` features, E2E helpers incl. a message-age helper), `apps/main` (messaging and agency modules, campaigns list, brands, 24 locales, iOS `CURRENT_PROJECT_VERSION` 3 to 4), `packages/api-client` (types). Four additive migrations: `2026_11_06_100000_add_owner_user_id_to_agency_creator_relations`, `2026_11_06_100001_add_color_to_brands`, `2026_11_06_110000_add_edit_and_delete_columns_to_messages`, `2026_11_06_110001_add_body_search_indexes_to_messages` (two GIN indexes).
- **Decisions:** Q1 to Q13 and P1 to P7 in the inventory and plan. Accepted deviations: the Mine toggle chip (Figma), unified-inbox subtitle omitted, derived brand colour only on inbox surfaces, owner crosses the wire as a user ULID, system lines 404 on edit and delete, search terms under 2 characters ignored.
- **Proof:** Pest SQLite 4596 passed, 36 skipped (pg-only); Postgres 4631 passed (247 s, the whole suite is now a CI leg); Pint, PHPStan, vue-tsc, Prettier clean; Vitest main 4717 passed, 2 failed (`appIconAssets`, environmental); admin 690; Playwright main 54 and admin 2 (new: `agency-messages-unified`, `message-edit-delete`, `message-search`); creator walk 142 of 142 identical; break-reverts 19 API, 17 web, plus Stage A's (all restored byte-identical). CI run for the push: 42193519400 (see the deploy entry for the result).
- **Not proven:** production behaviour and index build time on production-sized tables; native link opening and image paste in WKWebView (device walk W1 to W9); the simulator bundle build; a true two-writer race (lock probe only).
- **Walk findings (2026-11-06, agency only):** a Direct toggle chip beside Mine (`direct=1` in the URL and the API, combinable with Mine and Unread; choosing it clears a brand or campaign selection, as Direct rows have neither); the typed terms marked in search snippets (client-side, see tech-debt 15); the local S3 outage behind "An attachment failed to upload" (tech-debt 16); creator inbox v2 logged as an AH-115 follow-up (tech-debt 14). The Stage A flag-off pin for the unified inbox gained the Direct chip button (intended, nothing else changed).
- **Deploy:** one entry in `docs/runbooks/deploy-log.md`, `PENDING`, stacked with AH-116, AH-117 and AH-118 in one sitting.
- **Ref:** [`messages-v2-review.md`](messages-v2-review.md), [`messages-v2-plan.md`](messages-v2-plan.md), [`messages-v2-inventory.md`](messages-v2-inventory.md), [`messages-v2-stage-b-contract.md`](messages-v2-stage-b-contract.md), [`messages-v2-device-walk.md`](messages-v2-device-walk.md); tech-debt "AH-119 (Messages v2) — open items".

---

### AH-118 · Campaign rules: region-restricted apply and agency offer-amount edit (Mode A, full loop)

- **Status:** Landed
- **Date:** 2026-11-05
- **Why:** two requests from the agencies. (1) A campaign could be listed on the jobs board for every approved creator, so an agency could not keep a regional campaign to its region. (2) Once an offer was sent, a wrong amount could only be fixed by declining and re-inviting.
- **What:** (1) A per-campaign switch, `restrict_to_listing_regions`, behind flag `campaign_region_restriction_enabled`. Outside-region creators still see the job but cannot apply: 422 `job.region_not_allowed` (`meta.reason` `country_missing` or `outside_regions`), and the job detail carries `is_region_locked` and `region_lock_reason`. A creator with no country is locked (Q7). Agency invites are unaffected. The job-posted fan-out skips locked creators. (2) The agency edits an assignment's offer amount (`PATCH .../assignments/{id}/offer`) behind `assignment_offer_edit_enabled`, until a contract is sent or signed or payment starts (server-computed `offer_edit_locked` plus a reason: `feature_disabled`, `payment`, `contract_signed`, `contract_pending`, `status`). The creator is told in-app, by push and by mail (preference-aware); a history line is written in the conversation; there is no creator confirmation. Same amount: 422 `assignment.offer_unchanged`, no notification. The edit and the contract attach share a row lock.
- **Touched:** `apps/api` (Campaigns, Creators, Messaging, Notifications, Audit, Erasure registry, `/me` features, E2E test helpers), `apps/main` (campaign form, campaign detail, board drawer, `EditOfferDialog`, creator job detail, `ChatPanel`, `NotificationCenter`, templates, 24 locales), `apps/admin` (push type entry, 24 locales), `packages/api-client` (types, route-keys contract). Two additive migrations: `2026_11_05_100000_add_restrict_to_listing_regions_to_campaigns`, `2026_11_05_100001_add_system_event_data_to_messages`.
- **Decisions:** Q1 to Q13 and plan rulings 1 to 5 in the inventory and plan. Recorded deviations: plan section 13 (API) and section 15 (web), including that the edit dialog opens locked with the reason instead of a disabled button, and that `region_lock_reason` was added to the job-detail payload after the web checkpoint.
- **Proof:** full Pest serial 4314 passed, 1 skipped; Pint and PHPStan clean; main Vitest 4135 of 4137 (the 2 are `appIconAssets`, failing on a clean checkout of `270d097e` too), admin 690, api-client 228; Playwright main 48 of 48 and admin 2 of 2 (new legs: `assignment-offer-edit`, region legs in `creator-jobs-board` and `jobs-board-full-lifecycle`, the prefs row, the creator-bell deep link); 24-locale parity; break-reverts on every behaviour; Postgres 16 run of the lock tests (plan section 14). Creator baseline walk 142 of 142 identical, but that walk has no API and cannot see these pages (tech-debt). Agency walk 96 stops, 0 problems.
- **Deploy:** one entry in `docs/runbooks/deploy-log.md`, `PENDING`: snapshot, migrate (M1, M2), API, both flags OFF, main web and admin web; native build 4 after. Flags are flipped by Pedram, region first.
- **Open:** tech-debt "AH-118 (campaign rules) — open items" rows 1 to 8.

---

### AH-117 · Admin list navigation: page, filters and search in the URL, scroll restored on back (Mode A, full loop)

- **Status:** Landed (pushed, not deployed)
- **Date:** 2026-11-04
- **Why:** in the super-admin, opening a creator from the Approvals list and pressing back returned to page 1 with the filter and the scroll lost. Every admin list kept its state in a local ref.
- **What:** `useListQueryState` (new composable in `apps/admin`, a trimmed mirror of the one in `apps/main`): page, page size, filters and the applied search live in the URL query, written with `router.replace`, seeded from the URL, re-seeded on a route change. A router `scrollBehavior` restores a saved position once the list is tall enough, leaves the scroll alone on a query-only change of the same path, and goes to the top otherwise. Converted: Approvals (S3), KYC queue (S4), All creators (S5), Agencies (S6), Creator app (S7). Page sizes 10, 25, 50, 100 (no "All"); a page past the last is clamped and refetched once; search is debounced (300 ms) and written as `q`. Detail pages are unchanged (browser back, no button).
- **Touched:** `apps/admin/src/composables/useListQueryState.ts` and spec, `apps/admin/src/core/router/index.ts` and spec, `tests/unit/setup.ts` (a `scrollTo` stub), five list pages and their specs, the plan and review docs. **Not touched:** `apps/api`, `apps/main`, `packages/*`, i18n, the detail pages, the cursor and Apply-button lists (Audit log, Impersonation log, Push deliveries), the Erasure queue.
- **Decisions:** Q1 staged in one chunk (cursor lists and Erasure queue to follow-ups); Q2 copy into `apps/admin`, no parity spec; Q3 no back button; Q4 two-way re-seed; Q5 no scroll-to-top on a query-only change; Q6 a bare sidebar URL resets; Q7 search persisted for Agencies and Creator app only; Q10 clamp and refetch once; P3 a route-driven re-seed scrolls to the top (the sidebar-click edge, resolved). **Deviations accepted:** no explicit echo guard (the watcher dedupes), `totalItems` set before the clamp moves the page (the table clamps to 1 itself while its length is 0), an empty-field clear does not request, the Creator app search is trimmed in the request.
- **Proof:** admin Vitest 65 files, 690 / 690; `vue-tsc`, ESLint and Prettier clean; forbidden-path diff empty; admin Playwright 2 / 2; the S0 probe (a controlled `page=3` survives the table's mount, so no render-after-first-response fallback); Checkpoint A walked in a browser on Approvals (list, page 2, detail, back: first row and scroll 742 to 742 identical; deep links, chips, sidebar reset, `?page=9` clamp, junk URL: one request each, two for the clamp); break-reverts S1 17, S2 8, S3 14 of 16 listed (one equivalent, one duplicate), S4 16, S5 22, S6 23 of 24 (one equivalent, code removed), S7 31 of 32 (one caught by S1's spec instead); every entry that was not caught first time is explained in the review. Not checked: KYC queue, All creators, Agencies and Creator app in a browser by me; scroll restore beyond Approvals; production; other browsers and touch; no admin E2E exists for any of it.
- **Process:** the dev DB was seeded for the walk (60 tagged creators, a throwaway admin) and cleaned (10 users and 2 creators before and after; the sign-in's audit rows stay). Playwright on this machine needed `PLAYWRIGHT_BROWSERS_PATH=$HOME/Library/Caches/ms-playwright` and a hand-started admin Vite.
- **Deploy:** one entry, `PENDING`: the admin Netlify site only, no API, no migration, no flag. Rollback: redeploy the previous admin `dist`.
- **Ref:** [`admin-list-navigation-review.md`](admin-list-navigation-review.md), [`admin-list-navigation-plan.md`](admin-list-navigation-plan.md); tech-debt "AH-117 (admin list navigation) — open items"; the entry in `docs/runbooks/deploy-log.md`.

---

### AH-116 · Agency UX batch: status counts, Discover age filter, pool member filters, clickable names, campaign files strip, Message on applications (Mode A, full loop)

- **Status:** Landed (pushed, not deployed)
- **Date:** 2026-11-02
- **Why:** seven small gaps in the agency web app after AH-114: the Campaigns tabs showed no counts, Discover's age filter existed in the API but not on the page, the roster carried two disabled filters with nothing behind them, a talent pool's members could not be filtered, creator, campaign and brand names were plain text on most surfaces, the campaign's attached files were visible nowhere an agency looks, and a pending application had no way to start a conversation with a creator already on the roster.
- **What:** **API (additive, three steps):** `meta.status_counts` on the agency campaigns list (A1); the shared creator filter trait on the pool members list (A2); `GET brands/{brand}` resolves archived brands in the caller's own agency (A3). **Web (`apps/main` only, seven steps):** W3 removes the disabled roster filters (and three i18n keys); W2 the Discover age inputs, then a fix that brings them to the pill height; W1 counts on the status tabs, "N campaigns, M active" and the dashboard Active campaigns KPI (the Payments due card is not drawn while the API returns null); W4 country and language pills on the pool page; W5 links for creator, campaign and brand names (dialogs kept on campaign work surfaces; archived brands open read-only with an Archived pill); W6 a read-only files strip on the campaign Overview and pinned in the campaign chat; W7 a Message link beside Accept and Reject on pending applications for creators on the roster.
- **Touched:** `apps/api` (campaigns, talent-pools and brands controllers, routes option, their Pest tests), the agency pages of the roster, campaigns, pools, brands, Discover and dashboard modules, `modules/agency/**` (new `useMessageableCreatorIds`), `modules/campaigns` (new `CampaignFilesStrip`, `useCampaignFiles`), `agency.css` (scoped additions), `packages/api-client` (optional interface members, types only), nine new i18n keys in 24 locales and three deleted, `apps/main/tools/walk/**` (dev tools). **Not touched:** the 22 shared components (`ChatPanel` gained a slot in its agency-only wrapper `ChatDialog`, not in itself), `packages/design-tokens`, `packages/ui`, `vuetify.ts`, `App.vue`, the theme composables, `apps/admin`.
- **Decisions:** the "N total" is the sum of `status_counts`; the dashboard reads the list, not the summary endpoint; one empty-state line for an age filter; the three roster affordance keys deleted, `dashboard.kpi.paymentsDue` kept; lists and headers link by route, campaign work surfaces keep `CreatorProfileDialog`, the board card face is untouched; brand names link everywhere (A3 added to the API step for it); the Message lookup is the existing `messageable-creators` list (paged, capped, fails closed) until `can_message` exists; URL state through `useListQueryState`; the chat strip shows creator-visible files only, the Overview strip all with an "Internal" tag.
- **Proof:** creator walk 142 / 142 identical at every web commit and at the tip; forbidden-path diff empty; specs 1, 2, 3, 5, 7 green and unedited; Pest 4184, 0 failed; Vitest main, admin and api-client green; Playwright main 41 passed (after one blank-page timeout in the first run that did not repeat) and admin 2 passed, dev database counts identical before and after; the nine agency pages loaded in a production build, dark and light, 18 of 18; the live-site compare 16 of 20 identical, the four sign-in stops differ as at AH-114 (the scoped-style id) plus the guide PDF link (a build-time environment value). Not checked: pages behind a sign-in against production; the real API against the new web build in a browser beyond the Playwright suite (which does not reach W1, W2, W4, W6, W7).
- **Process:** **A1 to A3 were pushed before Pedram authorized it; recorded as a process miss; the rule stays: no push without his word.**
- **Deploy:** two entries, fixed order. API first (no migration, no flag, no `queue:restart`, no env change), then the main web build. Rollback: redeploy the previous API and the previous main `dist`.
- **Ref:** [`agency-ux-batch-review.md`](agency-ux-batch-review.md), [`agency-ux-batch-plan.md`](agency-ux-batch-plan.md); tech-debt "AH-116 (agency UX batch) — open items"; the two entries in `docs/runbooks/deploy-log.md`.

---

### AH-114 · Agency app restyle from Figma (web only; L0 to L5, layer-by-layer review)

- **Status:** Landed
- **Date:** 2026-11-02
- **Why:** the agency web app still wore the generic Vuetify look while the Figma file `pakeokB5NLH7hN1zCRLpfs` (Catalyst Platform, Style Guide) defines the agency product: colours, type, shell, components and five designed pages. The restyle had to ship without moving a single byte of what the creator web, the native app, the onboarding and auth screens and the admin app render.
- **What:** two runtime-registered Vuetify themes (`agency-dark`, `agency-light`, both reachable from `AgencyLayout` alone, the stored light preference now honoured on agency routes), one scoped stylesheet (`agency.css`, every selector under the agency theme classes), the Figma type scale, restyled primitives (buttons, fields, switch, checkbox, cards, tables, tabs, menus, dialogs), a status pill with one tone table (ten status unions, 24 locales) in place of every coloured chip, and agency-only forks of the shared inbox, thread view, KPI card and notification bell. The Campaigns list, Campaign detail, Discover and the two Messages routes are built to their frames; the other 19 agency routes (roster, brands, pools, files, team, forms, settings, bulk invite, dashboard, notifications) adopt the same rules by inference. Elements the API cannot supply are omitted, not faked. The dashboard KPI strip uses `AgencyKpiCard`. Housekeeping: the brand "Created" label is the key `app.brands.fields.createdAt` in 24 locales; `.mjs` files are formatted by the pre-commit hook.
- **Touched:** `apps/main/src/modules/agency/**` (themes, stylesheet, pill, forks), the agency page files of 19 modules, `apps/main/tools/walk/**` (dev tools: creator baseline walk, pin runner, layer walk, production compare; not built), 24 locale `app.json` files (one key here; S3.1 and S3.4 added approved keys), new specs 1 to 7 (scoping, isolation, shared-tokens-frozen, colour parity, shared-components-frozen, status tone, creator-tree class check), three existing specs extended by addition only. **Not touched:** the 22 shared components, `packages/design-tokens`, `packages/ui`, `plugins/vuetify.ts`, `App.vue`, `useTheme.ts`, `useThemePreference.ts`, `apps/admin`, the API.
- **Decisions:** frames over the Patterns page (280 / 65 / 360, not 300 / 68 / 300); four failing dark colours lifted one step to AA and the notification pill fill lifted to `#d6304f`, all recorded as deviations; the light theme is derived by us; "Wave" is "Campaign"; the board palette is kept; the roster Followers and Engagement filters and the dashboard KPI nulls stay (pinned specs; "feed or remove" follow-ups); the notification pages are restyled by scope only (layout goes to AH-115); AuthLayout screens wait for AH-115.
- **Proof:** creator walk 142 / 142 identical to the S0.2 baseline at every step and at the end; production-build probe of the spike's five items; 24-route walk, 96 stops, 0 problems; shared-path diff empty; creator stylesheet delta +28,660 bytes raw (+4,477 gzip) of inert agency CSS; the live production site against the tip: 16 of 20 public stops identical, the 4 sign-in stops differ by one scoped-style id that is identical without AH-114. Not checked: pages behind a sign-in against production.
- **Deploy:** web build of `apps/main` only. API none, no migration, no flag, no env change. Rollback: redeploy the previous `dist`. **Deployed 2026-11-02 about 08:15 CET** by Pedram's colleague: main Netlify site from mirror commit `c295185` (= GitHub `1bc398e8`), bundle `assets/index-HaK4z1fD.js`, API untouched (reported). Agency and creator sign-in checks reported done by the colleague; Pedram's production check in progress, not yet recorded. Record: `docs/runbooks/deploy-log.md`.
- **Ref:** [`agency-restyle-review.md`](agency-restyle-review.md), [`agency-restyle-plan.md`](agency-restyle-plan.md), [`agency-restyle-inventory.md`](agency-restyle-inventory.md), [`ah-114-creator-baseline/`](ah-114-creator-baseline/README.md); tech-debt "AH-114 (agency restyle from Figma) — open items"; deploy entry in `docs/runbooks/deploy-log.md`.

---

### AH-113 · The deletion date is "after", not "on" (Mode A, full loop, small)

- **Status:** Landed
- **Date:** 2026-10-29
- **Why:** three strings promised the account is "permanently deleted on {date}". The date is the end of the 14-day grace, when the account becomes erasable; erasure itself is a manual admin run (`account-erasure.md` §1) with up to about 7 further days for the Monday routine (§1d), inside the policy's "within one month of the grace ending". The wording over-promised the day (store-prep plan, `deletion-texts-en-es.md` point 1; tech-debt "AH-105 and AH-111 open items" row 2).
- **What:** "on {date}" became "after {date}" in **24 locales x 3 strings**: `auth.ui.deletion.body` (the sign-in "scheduled for deletion" page), `auth.ui.deletion.scheduled_banner` (the sign-in banner), and the API mail `deletion_mail.body` (`apps/api/lang/<locale>/auth.php`). **Scope note:** the client has **two** such strings, not three; the "three places" in the sheet are those two plus the mail, and all three are changed. English: "It will be permanently deleted after {date}." / "...scheduled for deletion after {date}..." / "...permanently deleted after :date, and this cannot be undone after that." (the mail's tail is unchanged). Spanish (read by hand): "Se eliminará de forma permanente **después del** {date}"; its mail tail was also reworded to "y, una vez eliminada, no se podrá deshacer" so "después" does not repeat. The other 22 locales are machine-consistent with the English (AH-111 practice); each uses its own "after" construction.
- **Touched:** `auth.json` x24 (main), `apps/api/lang/*/auth.php` x24, new `tests/unit/architecture/i18n-deletion-date-wording.spec.ts`, `SignInPage.spec.ts` and `SignInPage.native.spec.ts` (the body now pinned as "permanently deleted after November 4, 2026"; the banner as "scheduled for deletion after ..." and not "deletion on"), `AccountDeletionMailTest.php` (en "permanently deleted after November 16, 2026", es "después del 16 de noviembre de 2026", en not /deleted on/i), `docs/store/deletion-texts-en-es.md` (point 1 closed, three rows patched).
- **Proof:** the new spec (50 cases) asserts, for every locale, that no string in the deletion namespaces (`auth.ui.deletion`, `auth.deletion_mail`, `creator.ui.security`, and the API mail body) matches `/deleted on/i`, that each of the three strings carries its date placeholder exactly once beside that locale's "after" phrase, and the en and es strings word for word. **Break-reverts, 10 of 10 caught:** en body back to "on" (3 failures), de banner, ro body, sv body (the case where the old phrase is a substring of the new one), es mail, en mail (3), mt mail, an English "deleted on" planted in `creator.json`; and the same en-JSON and en-mail reverts fail the `SignInPage` specs (3) and `AccountDeletionMailTest` (2). Gates: `verify-locale` x24; `vue-tsc`, ESLint, Prettier; Pint and PHPStan (whole project); full main Vitest 3522; admin 602; api-client 228; full Pest 0 failed (the local PDO "deprecated" notice is pre-existing).
- **Not verified:** a native read of the machine-authored phrasing, `et`, `lv`, `sl`, `ga` first (the date's case after the preposition; tech-debt row 2); the mail on a real send; the full Playwright suite (no spec reads these strings; the local dev stack is up).
- **Deploy:** the SPA strings ride the web build and build 3; the mail strings ride the API deploy (language files only: no migration, no env change; the worker renders the mail, so the `queue:restart` already named on the PENDING entry covers it).

### AH-112 · "Report a problem" in the creator message threads, with an always-visible fallback (Mode A, full loop)

- **Status:** Landed
- **Date:** 2026-10-29
- **Why:** App Review guideline 1.2 (user-generated content) expects a way to report a problem in user-to-user messaging, and `modules/messaging` had none (store-prep inventory finding 3). A `mailto:` alone does nothing on a phone with no mail account, and the Capacitor view gives no signal that it failed.
- **What:** a "Report a problem" link in the creator relationship thread and the creator campaign thread (`mailto:` to the support address, subject `Catalyst app report: <relationship|assignment> <ulid>`). **Beside it, always:** one line of selectable text, "or email support@catalyst-growth.com — reference: {ulid}", with a copy button that copies "support@catalyst-growth.com — reference: {ulid}" (fixed English; clipboard API, then `execCommand`). The reference is the agency ulid (relationship thread) or the assignment ulid (campaign thread): no API change, no thread ulid (Deviation 1, ruled). The agency surfaces render neither.
- **Touched:** `modules/messaging/utils/reportProblem.ts`, new `components/ReportFallback.vue`, `ChatPanel.vue`, `RelationshipThreadView.vue`, the two creator pages that pass the prop, `app.json` x24 (`app.messaging.reportProblem`, `app.messaging.reportFallback`), `reportProblem.spec.ts`, `native-detail-pages.spec.ts` (a `NO_VISUAL` entry for the new class: **outside the plan's file list, recorded**).
- **Decisions:** D8 (a mailto, no API change; the vetted-B2B argument is in the review notes). The fallback line was added on 2026-10-29 by Pedram's instruction, as one new key; the copy button's accessible name is that same line (a second key was not added).
- **Proof:** `reportProblem.spec.ts` pins the exact href, the subject, the reference, the visible line, the exact copy payload (both threads), the `execCommand` fallback, the failed-copy path, who passes the prop (architecture) and both keys in 24 locales; break-reverts caught (the payload punctuation fails four cases). `verify-locale` x24 and the parity specs pass; `vue-tsc`, ESLint, the full main Vitest pass.
- **Not verified:** `mailto:` opening Mail from the Capacitor view, and behaviour with no mail account; the copy button on a device (WKWebView clipboard); whether the text is selectable by touch. All on the device walk.
- **Ref:** commit `dacc5275` (the fallback was folded into it; nothing was pushed before). Deploy: web build and build 3; API none.

### AH-111 · The native approved banner promised a feature "coming soon" (Mode A, small chunk)

- **Status:** Landed
- **Date:** 2026-10-29
- **Why:** every approved creator on iOS saw "More of your creator dashboard is coming soon." Apple's guideline 2.1 (placeholder or incomplete content) makes a visible promise of unfinished features a review risk (store-prep inventory finding 6).
- **What:** `creator.ui.dashboard.native.approved_body` reworded in all 24 locales, with no "soon" or "coming" (D4). A new architecture spec (`i18n-creator-native-approved-body.spec.ts`) pins it in every locale; the native dashboard spec now asserts the new string and `.not.toMatch(/soon|coming/i)`.
- **Plan inaccuracy (recorded):** the plan said no spec reads the string by value. `CreatorDashboardPage.native.spec.ts:124` did; the full suite exposed it and the spec was fixed in the same commit.
- **Not changed, on purpose (Q1, ruled):** the **web** key `creator.ui.dashboard.approved.description` ("ships soon") stays. **Follow-up: reword the web banner after the store release, tied to tech-debt 17** (the reinstall marker item that ships in build 3); logged in `tech-debt.md`, "AH-105 and AH-111 open items", row 1.
- **Ref:** commit `0306cab6`. Deploy: web build and build 3; API none. **Device check:** the banner text on the dashboard.

### AH-105 · App Store preparation, iOS first (inventory, plan, writing deliverables, five small code items)

- **Status:** Built and pushed 2026-10-29; **not deployed; the checklist, the demo account and the ASC entry are Pedram's** ([`store-prep-plan.md`](store-prep-plan.md) §8)
- **Date:** 2026-10-29
- **Why:** the order from here is AH-105, then the deploy, TestFlight build 3, the production walks, the flag flips, testers, then App Store submission (Android later).
- **What:** [`store-prep-inventory.md`](store-prep-inventory.md) (accepted) and [`store-prep-plan.md`](store-prep-plan.md) (cleared; rulings D1-D10 and Q1-Q8 inline in §9). Code: **S1** iPhone-only (`6eaaf55d`: both `TARGETED_DEVICE_FAMILY = 1`, the iPad orientations removed, a spec); **AH-111** (`0306cab6`); **AH-112** (`dacc5275`); **S4** a privacy-policy link in the signed-in menus (`152d3ceb`); **S5** a guarded, fictional screenshot seeder (`0e4ef518`: local and testing only, a spec asserts the refusal, no new table); **S6** the Monday erasure routine in `account-erasure.md` §1d, starting "after C4 preconditions close" with no date (`31ee1ddc`); **S7** the writing in `docs/store/` (`d9a00033`): listing en and es, review notes, demo-account runbook, App Privacy answers, the policy section, the support page (en and es), age-rating answers, the screenshot shot list and the deletion-text sheet.
- **Decisions recorded here:** **D7:** `UIBackgroundModes` is left out of `Info.plist` (the earlier warning is accepted; no background mode is used). **D9:** age rating 17+ as the intent, with one privacy-policy sentence ("intended for people aged 18 or over"). **There is no enforcement behind either**: no minimum-age rule exists anywhere in the stack (AH-088 D8, [`creator-dob-age-review.md`](creator-dob-age-review.md):77). ASC computes the tier from the questionnaire; **what it shows is to be read from ASC and recorded here.** **D10:** Pedram works the erasure queue on Mondays; nothing in `account-erasure.md` §2 is closed, so the routine has not started and "within one month of the grace ending" is not yet true in practice. **Q8:** agency creation is bootstrap-only (the demo runbook carries the exact tinker script and its read-back). **Open (S3 versioning):** whether the media bucket is versioned is still unread; the policy promises no file-retention period because of it.
- **Pedram's texts (2026-10-29):** the privacy section and the support page (en) he supplied are saved word for word; the checks against `account-erasure.md` §7 and the app are in `docs/store/review-notes.md` ("Policy and support text checked against the code"), including the AH-104e conflict with the "security logs" sentence. Open mismatches there are his to resolve before publishing.
- **Proof:** Vitest main (full), admin, api-client; `vue-tsc`, ESLint, Pint `--all`, PHPStan (whole project), full Pest (0 failed; the local PDO "deprecated" notice is pre-existing); `verify-locale` x24 and the parity specs; break-reverts on S1, AH-111 (de, ro), AH-112 and S5's guard. Listing and review-note length checkers pass.
- **Not run:** the full Playwright suite (the local dev stack is up; no spec references the touched selectors except `creator-messages-badge.spec.ts:127`, `assignment-chat` visibility, which is unaffected).
- **Not verified (open):** Apple's current sizes, tiers and trader rules (from memory); `mailto:` from the Capacitor view; the privacy link and the banner on a device; `/contact` content; Postmark retention; the AWS production region; S3 versioning; production flag states (`account_deletion_enabled`, `platform_automations_enabled`, `push_notifications_enabled`); `tinker` on the production host; that `support@` is monitored; the age tier ASC computes; the seeder's screens (verified by spec, not by eye; the strength score is 74 in the test environment).
- **Deploy:** stacks on the PENDING entry in `deploy-log.md`: AH-111, AH-112 and S4 ride the web build and build 3; S1 rides build 3 only; the seeder and the writing ride nothing; **API: none**.

### AH-104d · In-app creator sign-up (BUILT 2026-10-26, in review, committed locally, not pushed)

- **Why:** the native shell had no way to create an account (AH-100 Q8: a "go to the website" pointer), and Apple 5.1.1(v) ties in-app account creation to in-app deletion, which AH-104b-del built.
  The account a person creates on the phone also had to be able to reach Security and finish email verification without leaving the app in a dead end.
- **What:** the web sign-up form gets a native sheet fork (same fields, ids, payload) and a consent line (Privacy Policy only, C9; a notice, not recorded); the sign-in sheet's website pointer is retired for a
  Create account button; the pending page gets an app-only "I've verified, sign in" button and, with `account_deletion_enabled` on, a Delete link; sign-in prefills from `?email=`; the confirm page
  gains a neutral "return to the Catalyst app" line; the onboarding wizard gets an account menu holding Security only; a per-email sign-up limiter (`auth-signup-email`, 5 per hour, 429 only); the ten flaky locales'
  flow strings fixed (35 keys, 36 for `ro`, machine-authored, unreviewed) and 7 new keys × 24 locales.
- **Touched:** `Identity` module (limiter, route), `RateLimiterNeutralizer`, `SignUpPage`, `SignInPage`, `EmailVerificationPendingPage`, `EmailVerificationConfirmPage`, `AuthLayout`, `nativeSheet.ts`,
  `signUpNative.css`, `signInNative.css`, `CreatorDashboardLayout` (a `.catch`), `OnboardingLayout`, new `OnboardingAccountMenu`, 24 `auth.json`, Playwright fixtures (`setFeatureFlag`, via the new allow-listed `_test/feature-flag` route) and spec.
- **Proof:** [`in-app-signup-review.md`](in-app-signup-review.md); break-reverts [`in-app-signup-break-reverts.md`](in-app-signup-break-reverts.md) (69, none uncaught); device walk
  [`in-app-signup-device-walk.md`](in-app-signup-device-walk.md) (not walked). Plan: [`in-app-signup-plan.md`](in-app-signup-plan.md).
- **Not done:** Playwright run green (new spec 3/3, main 40/41 with the known cold-start 2FA flake, admin 2/2); coverage threshold red on files this chunk did not touch; Capacitor external-link behaviour (W3) and the sheet's CSS cascade unproven off a device.
- **Deploy:** rides the combined PENDING entry in `deploy-log.md`. API: PHP-FPM reload for the limiter, no migration, no flag, no command. Web: build and sync.

### AH-104 · Account deletion (inventory and PII map APPROVED; split into AH-104a..e)

- **Status:** In progress. The inventory and [`account-deletion-pii-map.md`](account-deletion-pii-map.md) are approved (2026-10-20, D-A to D-G as
  written). **AH-104a is BUILT, all stages including 4e** (artisan only: `erasure:run`, `erasure:reapply`; no route, not scheduled). Read-backs B, C and D arrived
  2026-10-20 and Pedram ruled 2026-10-21: **4e runs on the application role with no separate connection or role**, guarded in code (five columns, one decision function, an architecture spec) plus a
  closing audit pass inside the transaction; the notification scrub is batched and indexed; backups 7 days and logs 14 days are disclosed; the S3 version purge stays (a no-op on an unversioned bucket).
  Runbook: [`../runbooks/account-erasure.md`](../runbooks/account-erasure.md). **Nothing has been erased in production**; the specs run on sqlite (tech-debt row 1). The tech-debt entries "AH-104a erasure
  engine", "audit_logs is not append-only in production" (security, OPEN) and "Daily application logs" list what the proof does not cover. Deploy obligations: three migrations and the media-bucket prefix, in `deploy-log.md`.
  **AH-104b-del:** inventory accepted and rulings Q1-Q11 taken 2026-10-21; [`account-deletion-request-inventory.md`](account-deletion-request-inventory.md), plan
  [`account-deletion-request-plan.md`](account-deletion-request-plan.md) cleared 2026-10-21 (C1-C9). **Part A built locally** (A1-A8, including the AH-104a rider that cancels open assignments at erasure); review in
  [`account-deletion-request-review.md`](account-deletion-request-review.md), break-reverts in [`account-deletion-request-break-reverts.md`](account-deletion-request-break-reverts.md). Part A pushed 2026-10-21, CI green.
  **Part B built locally** (B1-B7): agencies no longer see a creator scheduled for deletion (hidden, new actions refused with 422 `creator.unavailable`) and see "Deleted creator" after erasure; the
  creator Security page, the delete-account dialog, the public `/delete-account` page; the agency's one in-app notice per cancelled assignment (`assignment.cancelled`); the Disable-2FA route fix
  (tech-debt row closed); 24 locales, machine draft. Review in [`account-deletion-request-b-review.md`](account-deletion-request-b-review.md), break-reverts (88, all caught) in
  [`account-deletion-request-b-break-reverts.md`](account-deletion-request-b-break-reverts.md). Part B cleared 2026-10-21 and pushed. **Walk 2026-10-22** ([`account-deletion-request-b-review.md`](account-deletion-request-b-review.md) §8):
  all pass except W10 (no recovery-code option on the sign-in field; fixed in `6aa9af1f`, other pages in tech-debt) and W11 (partial: path given); a sheet alignment fix (`b7e6d54b`). Both commits unpushed.
  **Ruled 2026-10-21 (at the Part A review), to build in AH-104c:** `live_verified` and `manually_verified` are an erasure refusal like the payment states (engine guard plus a request-time refusal through
  C3); recorded in tech-debt ("AH-104b-del Part A", item 3) and the plan's AH-104c notes. Until then the rider still cancels them; nothing erases before AH-104c.
- **Date:** 2026-10-20 (built 2026-10-21).
- **Rulings (2026-10-20):** high risk. 14-day grace, cancellable by sign-in; lock and revoke tokens, sessions and push at request time; **no
  automatic erasure** (after 14 days the admin view shows "Ready to erase", an admin clicks Erase with a confirm and an audit row; a legal hold
  keeps it from showing as ready). Anonymise in place with an explicit marker column, no deletion of anchors. Audit logs and
  `notifications.data` scrubbed at erasure time, rows kept. Failing-by-default spec for any future payment state. Re-auth is password, plus 2FA
  when enrolled, rate-limited like login. Security page on web AND native, under the creator account menu.
- **Split:** **AH-104a** erasure engine (command, dry-run, PII map, erasure ledger, registry spec; no UI) · **AH-104b-del** request flow and
  Security page · **AH-104c** admin view, Erase button, hold · **AH-104d** in-app sign-up · **AH-104e** stop writing PII into audit snapshots
  (own chunk, after 104a).
- **Alias note:** in-app sign-up was called **AH-104b** until 2026-10-20 and is now **AH-104d**. Entries below this one and the closed review
  files (`creator-app-client-shell-review.md`, `creator-app-eyes-on-fixes-review.md`, `creator-app-figma-passes-review.md`,
  `notification-prefs-and-ui-batch-review.md`, `deep-links-inventory.md`) keep the old name verbatim (`WORKING-PROCESS` §8). Read "AH-104b" in
  any of them as "AH-104d".
- **Why:** Apple 5.1.1(v) and Google Play require in-app deletion (and, for Google, a web path) for apps with account creation; GDPR art. 17
  applies regardless. AH-104d (in-app sign-up) is gated on it, and it is the precondition for the first store build.
- **What:** [`account-deletion-inventory.md`](account-deletion-inventory.md) covers the store rules (from memory, marked), re-authentication
  (password always, 2FA when enrolled, a new rate limiter), what is erased, anonymised or retained (assignments, messages, the payments
  ledger that does not exist yet, audit logs), push tokens, the agency-side view, the model (anonymise in place), and the grace-period options.
- **Findings worth keeping:** audit rows and `notifications.data` carry copies of the user's name, email and IP that anonymising `users` does not
  reach, and no audit retention job exists; a soft-delete would break agency pages (`CampaignAssignmentReviewController.php:101` reads
  `$assignment->creator->display_name` bare); the Security page ruled native-only conflicted with the web path Google and GDPR need, now
  resolved: web AND native.
- **PROD-DATA RISK (for the chunk): HIGH.** The inventory itself changed nothing.
- **Ref:** [`account-deletion-inventory.md`](account-deletion-inventory.md).

### AH-103d · The reinstall marker: a reinstalled iPhone must not come back signed in (tech-debt 17, full loop)

- **Status:** **BUILT 2026-10-20; stopped at the proof report** [`reinstall-marker-review.md`](reinstall-marker-review.md). Awaiting Pedram's device walk (W1-W6, W7
  optional), then review. **Not pushed.** Scoped 2026-10-20 when AH-103c was deferred; plan [`reinstall-marker-plan.md`](reinstall-marker-plan.md), cleared the same day.
  Ruled **full loop** (Mode A, not Mode B); the walk includes the reinstall case. Commits `31446982`, `e4a72325`, `4189f57a`.
- **Rulings (2026-10-20):** Q1 `localStorage`; Q2 no message, the tester note carries it; Q3 5 s bound; Q4 the gated design (two gates plus the eager start); Q5 W7 optional;
  Q6 **W0 not run**: the walk build replaced the pre-marker install, so the bug can no longer be reproduced on the phone; the break-reverts (22/22) are the detector proof instead.
- **Date:** 2026-10-20.
- **Why:** iOS keeps Keychain items across Delete App, so a reinstalled, handed-on or sold phone comes back signed in as the previous
  creator, and the old push-token row stays live (tech-debt 17, found on a real iPhone 2026-10-11, "decide before the first iOS store build").
- **What (built; this was the plan):** a first-launch marker in app storage that iOS clears on delete; if it is missing and a session is present, sign out
  through `nativeLogout()` (push-token cleanup, revoke, local clear), then write the marker. No session: write the marker, no request.
  Details, proof expected and the fail-closed behaviour: [`biometrics-inventory.md`](biometrics-inventory.md) §9.
- **One-time tester sign-out (accepted):** any install made before the marker (TestFlight build 1 or 2) is signed out once on the first
  launch of build 3. Say so in the build-3 tester note.
- **PROD-DATA RISK: LOW.** No schema, migration or data command, but the build deletes production rows: the existing logout's deletes of the
  user's own token and push-token row, for every install that has a session and no marker (the testers, once). Corrected from NONE on
  2026-10-20: the earlier line was wrong.
- **Stop-gate:** a session wipe is security-relevant, a full-loop trigger. The earlier Mode B scoping was superseded by Pedram's full-loop ruling
  of 2026-10-20.
- **Deploy obligations:** none for the API. App only, with TestFlight build 3; the disposition is stacked on the open `AH-106 + …` `PENDING` entry in `docs/runbooks/deploy-log.md`, with the tester note.
- **Ref:** [`biometrics-inventory.md`](biometrics-inventory.md) §9; `tech-debt.md` item 17 (under "AH-102 (push notifications)").

### AH-103c · Biometric unlock (DEFERRED to post-launch)

- **Status:** Parked.
- **Date:** 2026-10-20.
- **Why:** Pedram's call: no biometric lock before launch.
- **What:** the read-only inventory is saved with the rulings Pedram would have given (a UI gate; the `@aparajita/capacitor-biometric-auth`
  plugin; relock after 1 minute; iOS first; device-passcode fallback). Two things were carved out: **AH-103d** (above) and the **Security page**
  (web AND native, under the creator account menu, per the 2026-10-20 ruling; first scoped as native-only), built as part of **AH-104b-del**.
- **Findings worth keeping:** `@aparajita/capacitor-secure-storage` has no biometric options; `@capacitor-community/biometric-auth` does not exist
  on npm; the `TokenStore` "decorator" seam is not enough (needs `lock()` and a "has session" check); the chosen plugin's web fallback fakes
  success with `confirm()`, so it must stay behind `isNativePlatform()`.
- **Touched:** docs only (the inventory file, `tech-debt.md` item 17 and a new "AH-103c" section, this log, the Resumption).
- **PROD-DATA RISK: NONE.** No code.
- **Ref:** [`biometrics-inventory.md`](biometrics-inventory.md).

### AH-109 · The job-posted email footer showed a literal ":agency" (bug fix, Mode B)

- **Status:** Landed and pushed 2026-10-19. **Not deployed:** it needs the API deploy (a Blade view change), the same one as the rest of the batch.
- **Date:** 2026-10-19.
- **Why:** the footer of the fan-out email a creator gets when an agency lists a job read "You are receiving this because you are on the
  **:agency** roster." (logged by Pedram at the AH-103b plan). The subject and the body were correct.
- **What:** one argument. `resources/views/mail/campaigns/job-posted.blade.php` called `trans('campaigns.job_posted.ignore')` without the
  replacement array; it now passes `['agency' => $agencyName]` (the variable was already in the view data from `JobPostedMail::content()`).
  All 24 locales carry `:agency` in that string, so all 24 were affected. No translation text, key, migration or route changed.
- **Touched:** `apps/api/resources/views/mail/campaigns/job-posted.blade.php`; `apps/api/tests/Feature/Modules/Campaigns/JobPostedMailTest.php`.
- **Why the tests missed it:** the body test asserts the agency name, and the body line carries it, so a wrong footer passed every
  assertion. The new test pins the footer line itself.
- **Verification:** a Pest case per shipped locale (24, read from the `lang` directory so a new locale is covered) renders the real
  mail and asserts the rendered text contains `trans('campaigns.job_posted.ignore', ['agency' => …], $locale)` and no `:agency`; the
  expected string is asserted to contain the agency name first, so a locale that lost the placeholder cannot make the test vacuous; a
  second case guards that the locale list is not empty. **Break-reverted:** the old one-argument call put back: exactly the 24 footer cases
  fail, the original 9 stay green; the footer filled with the wrong value (`$appName`): the same 24 fail. Restored and verified clean
  (the only diff against `HEAD` is the fix). `JobPostedMailTest`, `JobPostedFanOutTest` and `EmailPreferenceGuardTest`: 88 passed; Pint
  and PHPStan (`vendor/bin/phpstan analyse --no-progress --memory-limit=1G`, no path argument) clean. The local run prints
  "deprecated" on every test (a PDO constant notice in the local PHP, present before this change).
- **PROD-DATA RISK: NONE.** A rendered string in one email; no data, schema, route or job change.
- **Deploy obligations:** the API deploy. The mail is rendered by the queue worker when it sends; `queue:restart` is already a step of
  this batch. Mail already queued renders with the new view when the worker picks it up.
- **Not verified:** a real send in production (the footer of the next job-posted email is the check, noted in the deploy log). The scan
  of single-argument `trans()` in Blade views found no other unfilled placeholder; PHP-side `trans()` calls were not scanned.
- **Ref:** `c5600dc3`. Tech-debt row "Job-posted email footer reads on the :agency roster" marked fixed.

### AH-103b · Universal links: a tap on a creator link opens the app (iOS first; the Android handler built, not verified) (Creator App arc)

- **Status:** Landed and pushed 2026-10-19 (after Stage 3 clearance), `6ee14c36..5e0fa6d9`; **CI green on all four jobs at `5e0fa6d9`** ([run 39216620050](https://github.com/pedram-kh/Engine/actions/runs/39216620050)). **Not deployed; the device walk has not been run.** Inventory:
  [`universal-links-inventory.md`](universal-links-inventory.md). Plan: [`universal-links-plan.md`](universal-links-plan.md). It needs the web
  deploy (the AASA file and `_headers`), the colleague's checks C1–C7, and TestFlight build 3 installed from TestFlight before W1–W10 can run
  (all in the `deploy-log.md` entry).
- **Date:** 2026-10-19.
- **Why:** the emails the platform sends carry `https://platform.catalyst-growth.com/creator/jobs/<ulid>` and similar. On a phone with the
  app installed those opened Safari. AH-103 made a push tap land on the right screen; a link tapped anywhere else had no such path.
- **What:**
  - **Link policy (pure), `core/platform/links/appLink.ts`:** `parseAppLink` never throws and has three outcomes through
    `resolveAppLink`. **`route`:** a real `creator.*` screen, push its `fullPath`. **`dashboard`:** in scope but unusable (an unknown
    route, or a path the allow-list rejects), push the fixed route name `creator.dashboard`; the raw path is never given to the router.
    **`ignore`:** out of scope, which means not HTTPS, another host or a look-alike, credentials, a port, or a path that is not under
    `/creator/` after URL normalisation (so `/creator/../auth/x` and `/creator/%2e%2e/auth/x` are ignored). The path allow-list is
    `^/creator/[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*/?$` (max 256 characters; URL max 2048); the only query key kept is `focus=messages`.
  - **Handler, `appLinkRouting.ts`** (same shape as the push-tap handler): waits for `router.isReady()`, never throws, a newer link
    supersedes an older one still waiting, a failed screen push falls back to the dashboard, and an identical URL within 3 s is dropped
    (`appUrlOpen` and `getLaunchUrl()` can deliver one cold-start link twice).
  - **Wiring, `startAppLinks.ts` and one line in `main.ts`:** native only (a no-op on the web); `App.addListener('appUrlOpen')` plus a read
    of `App.getLaunchUrl()` after subscribing; subscribe and launch errors and handler throws are swallowed.
  - **Native and static files:** iOS entitlement `com.apple.developer.associated-domains = applinks:platform.catalyst-growth.com`
    (no `?mode=developer`); Android `autoVerify` intent filter on `MainActivity` (https, the host, `pathPrefix="/creator/"`);
    `public/.well-known/apple-app-site-association` (appID `LTW9262ZXP.com.catalystgrowth.platform`, one component `/creator/*`);
    `public/_headers` with one rule (`Content-Type: application/json` for that one path). **No `assetlinks.json`** (R3).
  - **Signed out needs no new code:** `requireAuth` sends the user to `/sign-in?redirect=<fullPath>` and sign-in honours it (R5). A spec
    drives the real router guard to pin it.
- **Touched:** `apps/main/src/core/platform/links/*` (3 sources and 4 specs), `apps/main/src/main.ts`,
  `apps/main/ios/App/App/App.entitlements`, `apps/main/android/app/src/main/AndroidManifest.xml`,
  `apps/main/public/.well-known/apple-app-site-association`, `apps/main/public/_headers`, the repo `.gitignore`. No API, no schema, no
  route table, no i18n key.
- **Decisions:** R1 host `platform.catalyst-growth.com` (from a real email). R2 scope `/creator/*` only; `/auth/*` and agency paths stay
  web. R3 iOS first; the Android handler and manifest built, **no `assetlinks.json` until a real signing fingerprint exists**. R4 the web
  deploy carries the AASA file and `_headers`, then build 3. R5 a signed-out tap returns to the destination after sign-in. D1 host is a
  constant, not an env var. **D2 (changed by Pedram at clearance): an in-scope unresolvable link opens the dashboard, not a no-op.** D3 the
  3 s duplicate guard. D4 no developer mode in the committed entitlement. D5 `pathPrefix` with the trailing slash. `_headers` cache: Netlify's
  default stays. The colleague runs C1–C7 during the deploy; the output comes back through Pedram into the deploy log.
- **Verification:**
  - **Break-reverted: 43 of 43 caught** against the final specs (policy 6, scope 7, resolution 7, handler 9, wiring 6, files and native
    10), each mutation applied by Python string replacement, confirmed to match exactly once, the failing specs read, the file restored and
    the tree checked clean against `HEAD`. **The first pass caught 40 of 43; the three that survived were weak specs, now fixed:** the
    query specs used `toMatchObject({ query: {} })`, which matches any object, so a dropped value was never proven dropped (now
    `toEqual`); the duplicate-guard test delivered both links before the first run settled, so the supersede rule hid a missing guard (now
    it settles between the two); an escaped rejection failed the run through vitest's exit code only, with every assertion green (now
    asserted on `unhandledRejection`). **One unplanned guard:** nothing failed if the `startAppLinks(...)` line was removed from
    `main.ts`; a two-test text pin now covers it.
  - **Gates at the final state:** `apps/main` Vitest 251 files / 2952 passed (the `links` folder: 4 specs, 135 tests); `vue-tsc`, ESLint
    (0 errors; 2 existing `v-html` warnings) and Prettier clean.
  - **Full local Playwright:** `apps/main` 38 passed in 10 minutes, including `brands.spec.ts:108` (the pre-existing local flake did not fire
    this run). It runs on the web, where link handling is a no-op, so it shows that the `main.ts` boot is unchanged, not link behaviour.
  - **Device-build proof that Associated Domains is on the App ID:** a build for the real iPhone with automatic signing. The signed app
    carries `com.apple.developer.associated-domains = [applinks:platform.catalyst-growth.com]` (and `aps-environment`); the embedded
    provisioning profile grants `associated-domains: *`; the AASA file and `_headers` are inside the built bundle. Vite also copies both
    into `dist/`.
- **PROD-DATA RISK: NONE.** No schema, API, route, validation, policy or job change. The web build gains two static files; the app gains an
  entitlement. Nothing happens until the web deploy ships the files (and, for iOS, build 3).
- **Deploy obligations:** the web build carries `/.well-known/apple-app-site-association` and `_headers`, **no API change, no
  `queue:restart`, no env change, no flag**. **Then the colleague's checks C1–C7 against the live host, and build 3 only after they pass**
  (`deploy-log.md`, the AH-103b block). Nothing in the Netlify dashboard is touched unless C1 or C2 fails. Build 3 must be archived with
  Associated Domains in its **distribution** profile (automatic signing adds it; read the archive's entitlements before uploading).
- **Not verified:** **the device walk W1–W10 has not run**, so no real link has opened the app yet. Not provable until the deploy:
  Netlify serving the file with the header and no redirect; Apple associating the domain (needs the live file and build 3 from
  TestFlight); the distribution profile. **Android App Link verification can never be shown until a real signing fingerprint exists** (R3);
  only the handler is provable, through an explicit intent. No Gradle build was run (the manifest is covered by a parsing spec only).
  Links from other apps' in-app browsers (Gmail and similar) are walk observations, not claims.
- **Found while building, not a defect of the app:** the developer machine's global gitignore has `_*`, which silently ignores
  `apps/main/public/_headers` (a `git add` of it did nothing). The repo `.gitignore` now carries `!apps/main/public/_headers`, and the
  file-pin spec reads it from disk, so a CI checkout without it fails.
- **Tech-debt rows opened:** "Android App Links are not verified, and no `assetlinks.json` is published" (with the plan); at close,
  "a creator with an unverified email who follows a link" and "the link allow-list must follow the creator route table". See
  `tech-debt.md`, "AH-103b".
- **Ref:** `6ee14c36` (inventory and plan), `ec172d59` (plan cleared, D2 changed), `7db73f78` (policy and handler), `12ba5d78` (wiring,
  native, static files), `3b1f7ebf` (file guards), `f6cfffd3` (`main.ts` pin), `82c8a2e7` (three spec gaps the break-reverts found).

### AH-108 · Pre-tester UI batch, item 4: unread indicators, in-app and on the iPhone icon (Creator App arc)

- **Status:** Landed. Plan: [`unread-indicators-plan.md`](unread-indicators-plan.md). Device walk: [`unread-indicators-device-walk.md`](unread-indicators-device-walk.md)
  (**PASSED 1–7 on 2026-10-19** from the Xcode install; reported by Pedram). Rides one production deploy and TestFlight build 3 with
  AH-106 and AH-107 (Q9); neither has happened.
- **Date:** 2026-10-18 to 2026-10-19.
- **Why:** TestFlight feedback: a creator had no sign of unread messages except the bell, and nothing on the home-screen icon. The root
  cause was upstream of the badge: opening a thread never touched its notifications, so message notifications stayed unread forever and
  any count built on them would only ever grow.
- **What:**
  - **Stage 1, backend (4a):** opening a thread (campaign chat and relationship chat, creator and agency sides) marks that viewer's
    unread message-type notifications for that thread read, in `MessageService::markThreadReadForUser` and `RelationshipMessageService`
    (D1: inside the two services so no controller can forge or skip it; the write comes before the "nothing unread" early return, keyed by
    recipient + subject + type, never by JSON `data`). `GET /api/v1/me/notifications/unread-count` gains `message_unread_count` from one
    aggregate. `NotificationType::messageTypes()` is the single source of what a message type is. One-shot backlog command
    `notifications:clear-read-message-notifications --dry-run` (Q1) for the pre-existing rows.
  - **Stage 2, in-app badges (4a):** Messages tab badge (bottom bar and web nav, **creator layout only**, Q2) from the same poll as the
    bell, shared by provide/inject (Q5: one 45 s request, not a store); `formatBadgeCount` caps both in-app badges at **99+** (the
    accessible name keeps the real count); `requestNotificationsRefresh()` after `/read` resolves so the badge clears at once;
    `creator.ui.messagesUnreadAria` in 24 locales (single-form key approved at Checkpoint A).
  - **Stage 3, push badge (4b):** `PushMessage.badge ?int` (vendor-neutral); `PushMessageFactory` sets it to the recipient's total unread
    after the in-app row exists (one COUNT); `FcmPushSender` writes `aps.badge` only when set (a real 0 clears the icon; null omits);
    **no Android `notification_count`** (Q6). `isset()`, not `!== null`, so a message queued by the previous release (no `badge`
    property) still sends.
  - **Stage 4, native (4b):** in-repo `CatalystBadge` iOS plugin (`set({count})`, iOS 16+ `setBadgeCount`, older iOS the legacy call)
    registered by a `MainViewController` subclass; `iconBadge.ts` (iOS-only gate before the plugin, never throws), `useIconBadge`
    (written from the **bell total**, uncapped; on change and forced on every return to the foreground; nothing written before the first
    load), `clearIconBadge()` from `clearUser()` on every end of a session; `CURRENT_PROJECT_VERSION` 2 to 3.
  - **Model:** `notifications.read_at` is the single source of truth. Bell = all unread; Messages tab = message-type unread; **icon =
    the bell total.**
- **Touched:** `apps/api` `MessageService`, `RelationshipMessageService`, the unread-count controller, `Notification` model
  (`unreadCountFor`), `NotificationType::messageTypes()`, `PushMessage`, `PushMessageFactory`, `FcmPushSender`, the backlog console
  command (+ Pest); `packages/api-client` `types/notification.ts`; `apps/main` `modules/notifications` (poll, `formatBadgeCount`, provide/inject
  context, `NotificationBell`), `modules/creators` (`NavBadgeIcon`, `CreatorDashboardLayout`), `modules/messaging` (`useMessageThread`),
  `core/platform/badge/*`, `useAuthStore`, 24 `locales/*/creator.json`, specs and `playwright/specs/creator-messages-badge.spec.ts`;
  `apps/main/ios` (`CatalystBadge` plugin, `MainViewController`, `project.pbxproj`).
- **Decisions:** Q1 backlog = one-shot artisan command with `--dry-run`, **the production dry-run count is reported to Pedram before the real
  run**, both counts in the deploy log, a named step right after `queue:restart`. Q2 creator layout only (agency nav Messages badge is a
  follow-up row). Q3 the in_app-muted gap accepted (row). Q4 write in both service methods. Q5 provide/inject. Q6 no Android
  `notification_count`, stale-until-open accepted (row). Q7 small in-repo plugin, no `@capawesome`. Q9 4a + 4b, with the cut line (4a ships
  alone if 4b fails the walk); **4b passed the walk, so nothing was cut.**
- **Verification:**
  - **Break-reverted** at each stage, each mutation confirmed applied and the right spec watched failing, then restored clean. Stage 3: 10
    of 10 caught (off-by-one count, read rows counted, recipient predicate, unsaved recipient 0 vs null, sender omits `aps.badge`, null
    sends 0, `isset` to `!== null` caught by the legacy-queue spec, 0 treated as none, Android `notification_count`, badge in the data
    bag). Stage 4: 11 of 11 caught (gate removed on set and on clear, 99 cap on the icon, no clear on sign-out, clear not suspending late
    writes, no force on resume, write before first load, shell not wired, message count instead of total, `hasLoaded` true on failure,
    `enable()` missing). The Stage 1 and 2 counts were reported at their checkpoints and are not restated here.
  - **Gates at the final state:** `apps/main` Vitest 247 files / 2817 passed, vue-tsc, ESLint, Prettier clean; Pint and PHPStan clean
    (`vendor/bin/phpstan analyse --no-progress --memory-limit=1G`, no path argument, so `tests/` is included); notification, console and
    messaging Pest specs pass.
  - **Full local Playwright at the final state:** `apps/main` 37 passed, 1 failed (`brands.spec.ts:108`, a 30 s timeout on a loading
    skeleton), **pre-existing locally**: the same test fails 2 of 3 on a clean checkout of `origin/main` `54075f02` (25 to 34 s against a 30 s
    cap on this machine). `apps/admin` 2 passed. Includes the new `creator-messages-badge.spec.ts`.
  - **Simulator:** the bridge round trip (`{"applied":true,"count":7}`) and a clean build of the final state (`CFBundleVersion` 3, plugin
    present).
  - **Device (2026-10-19):** the seven-item walk passed from the Xcode install on an iPhone 16 Pro (build 3, sandbox APNs, local API).
    Reported by Pedram; the assistant set up the stack and read the launch console but did not observe the screen.
  - **Corrected claim:** the Stage 1 close said PHPStan was clean; it had only been run on `app/`, and the Stage 1 spec files carried 14 errors
    CI would have flagged. Fixed (`16f06b54`).
- **PROD-DATA RISK: LOW.** No migration, no schema change, no new route, no flag. The one write path is the backlog command, which
  **marks existing message notifications read** (`read_at` set); it is not reversible from the data alone, hence the dry-run first and the
  count reported before the real run. The two service changes write `read_at` on the opener's own rows only.
- **Deploy obligations:** (1) **`php artisan queue:restart`** (named step; `PushMessageFactory` and `FcmPushSender` changed, and a worker
  holding the old classes sends pushes with no badge). (2) **Right after it, the backlog command: `--dry-run` first, report the count to
  Pedram, then the real run;** both counts in the deploy log. (3) API deploy for `message_unread_count`; web build for the badges; native
  needs TestFlight build 3 for the plugin (build 2 testers get the in-app badges but no icon badge from the app; their pushes still carry
  `aps.badge`, which iOS applies itself). Either deploy order degrades gracefully (old API: the tab reads 0; old app: the new field is
  ignored). No env change, no cron, no flag.
- **Not verified:** the **production-APNs leg** (TestFlight build 3, items 1–5 again, after AH-105); **Android** (item A, no badge by design,
  not run); the walk's "write down what you see" observations (icon lag in a burst, foreground behaviour) were not sent back. The new
  `creator.ui.messagesUnreadAria` strings are fresh MT, **not native-reviewed** (`mt` and `ga` least certain).
- **Found while walking, not fixed:** one black screen on the first Run from Xcode, not reproduced, cause not found (the console launch of
  the same build loaded and reached the API). The launch console's `UIBackgroundModes` / `remote-notification` warning is pre-existing and
  affects silent pushes only.
- **Tech-debt rows opened:** "in_app-muted push is not in the badge total"; "icon badge is stale until the app opens (throttle and
  foreground)"; "no Android launcher badge"; "agency nav Messages badge" (follow-up of Q2). See `tech-debt.md`, "AH-108".
- **Ref:** `59c52ede` (plugin spike), `65df6b6e` (thread clearing + `message_unread_count`), `9f47184f` (backlog command), `715a1f72` (locales),
  `3f73c8e7` (SPA badges), `16f06b54` (spec typing), `4dad01b5` (push badge), `031b2e1b` (icon wiring), `0cc86e9a` (build 3), `286c020d`
  (walk plan). Pushed with AH-107 as `54075f02..222b0d39` on 2026-10-19; a push is not a deploy.

### AH-107 · Pre-tester UI batch, item 3: campaign status on the creator side (Creator App arc)

- **Status:** Landed locally. **Not pushed, not deployed** (rides one production deploy and TestFlight build 3 with AH-106 and AH-108,
  per the Q9 ruling). Plan: [`campaign-status-plan.md`](campaign-status-plan.md).
- **Date:** 2026-10-17 to 2026-10-18.
- **Why:** TestFlight 1.0.0 (2) feedback: a creator could not see whether the campaign behind an assignment or a job post was upcoming,
  live, paused, finished or cancelled.
- **What:**
  - **Backend, read-only and additive:** the campaign's raw status enum value (D1) is on the creator job card and detail
    (`campaign_status`, added to `CARD_COLUMNS` because without it the resource would read null), on the assignment list's `campaign`
    block, and on the assignment draft `show`'s `campaign` block. No write, no migration, no new route.
  - **Chip (Q3):** assignment list cards and the assignment detail header show every status, Active included; job cards and the job
    detail show **Paused only** (terminal campaigns are already hidden from the board; a creator browsing the board needs warning about
    the one state they could still apply into). Client mapping (D2): `campaignStatus.ts`, a closed table; an absent or unknown status
    renders nothing, never a raw key.
  - **Banner (Q2):** assignment detail shows an info banner for paused, completed and cancelled. Display only.
  - **Creator labels (Q1):** draft reads "Upcoming". English: Upcoming / Active / Paused / Completed / Cancelled; banners "This campaign is
    paused. The agency may not respond until it resumes." / "This campaign has ended." / "This campaign was cancelled." (**EN copy
    approved by Pedram 2026-10-18, as is.**) `creator.ui.campaignStatus.*` and `creator.ui.campaignStatusBanner.*`, 24 locales with fresh
    translations (see Decisions for why the agency-side strings were not reused).
  - **Found in the copy-review screenshots and fixed in this chunk:** on the web assignment card a long campaign title squeezed the
    existing assignment-status chip ("Contracted", French "Sous contrat") to "Contrac…", the AH-106 defect on the one chip AH-106 did not
    cover. `.assignment__status-chip { flex: 0 0 auto }` on both layouts. The native pill was already pinned by `flex: none` in
    `creatorNative.css`; the class backs that up.
- **Touched:** `apps/api` `CreatorJobBoardController`, `CreatorJobCardResource`, `CreatorAssignmentController`,
  `CreatorAssignmentDraftController` (+ Pest); `packages/api-client` `types/campaign.ts`; `apps/main` `modules/creators/campaignStatus.ts`,
  `components/CampaignStatusChip.vue`, `components/CampaignStatusBanner.vue`, the four creator pages (`CreatorAssignmentsPage`,
  `CreatorAssignmentDetailPage`, `CreatorJobsPage`, `CreatorJobDetailPage`), 24 `locales/*/creator.json`, specs, and
  `playwright/specs/creator-campaign-status.spec.ts`.
- **Decisions:**
  - **D1 raw enum on the wire, D2 client mapping:** the server sends the value, the SPA owns the words and colours, so a new status is
    one table row plus 24 strings, never a backend release.
  - **Q1 (invitation count):** left as it was. **Q2 (display only, no server gates):** a banner informs and locks nothing; the actions
    (draft form, accept, decline, counter) still work under every banner. Tracked as tech debt. **Q3 asymmetry:** job cards show Paused
    only, assignment cards show all.
  - **Fresh translations, not the agency-side strings:** the existing agency `app.campaigns.status.*` values for `mt` and `ro` are
    visibly broken MT (`mt` "Ikkanċellaled", `ro` "Anulațiled", English leftovers like "Paused"); reusing them would have shipped that to
    the creator. Folded into the existing unreviewed-MT tech-debt row with its greppable signature (not a new row).
  - **Chip placement:** the campaign chip is never in the row that holds the assignment-status chip (web: its own line under the title;
    native: the head column under the brand), after AH-106's squeeze finding. The chip-fix above is the second line of defence.
- **Verification:**
  - **Break-reverted:** 6 backend and 14 SPA mutations each failed the intended spec and restored clean; the chip fix added 4 more (the
    rule removed, the rule made shrinkable, the class dropped from the web chip, the class dropped from the native pill), all caught.
  - **Real Chromium:** a before/after harness (`apps/main/playwright-report/ah107-campaign-chip.mjs`, gitignored scratch, built from
    Vuetify's own `VChip.css`). For the clip: with a long title the unpinned assignment-status chip is cut by **18 to 24 px** of label at
    360 and 390 px in EN and FR; pinned, **0** in all six cases (two chips on the card, short and long titles).
  - **E2E on the real stack:** `creator-campaign-status.spec.ts` ran locally against Postgres and Redis: the agency pauses a campaign
    through the real Settings select; the creator sees "Paused" on the card and the detail, the banner, the draft form still present,
    and at 360 px neither chip clipped. The assignment-chip assertion was break-reverted (rule removed: fails with "the assignment-status
    chip clips its own label"; restored: passes).
  - **Gates:** Pint, PHPStan, ESLint (0 errors), vue-tsc, Prettier, full `apps/main` Vitest and the api-client tests green.
  - **Copy review:** screenshots at 390 px, light and dark, EN and FR, from the real stack (seed data only), reviewed by Pedram.
  - **Local backend suite:** 84 failures (Login, 2FA, impersonation, TalentPools), the identical set on a clean HEAD, so environmental
    (probably the documented local `SANCTUM_STATEFUL_DOMAINS` trap; not diagnosed in this chunk). CI is the authority.
- **PROD-DATA RISK: NONE.** Read-only additive response fields; no write, no schema change.
- **Deploy obligations:** API deploy for the new fields and a web build; native rides TestFlight build 3. Either order is safe: an older
  backend sends no status and the SPA renders no chip and no banner. No `queue:restart` for this entry, no migration, no flag.
- **Not verified:** **no device walk yet** (the screenshots are the web shell; the creator iOS app is dark-only in v1 and uses the native
  head-column layout, which is covered by the native spec and the geometry harness, not by a native screenshot). The **full local
  Playwright suite has not been run** (required before any push). `mt` and `ro` creator-visible assignment chips still read badly until
  the unreviewed-MT cleanup (see tech debt); the new campaign-status strings are fresh MT, **not native-reviewed**.
- **Tech-debt rows opened:** "campaign status does not gate creator actions"; French (and other long-label) bottom-tab crowding at 390 px;
  the `mt`/`ro` agency-side status strings, folded into the AH-001 unreviewed-MT row.
- **Ref:** `0801577e` (backend), `b115639e` (api-client types), `b1fd5e8b` (locales), `77600807` (SPA), `480cfcd8` (assignment-chip fix).

### AH-106 · Pre-tester UI batch, items 1 and 2: shell back arrow and the clipped Applied chip (Creator App arc)

- **Status:** Landed
- **Date:** 2026-10-17.
- **Why:** TestFlight 1.0.0 (2) feedback. (1) The notifications page, opened from the bell, had no way back in the native app: the shell
  top bar carried only the brand and the bell, and the page has no back control of its own. (2) After applying, the "Applied" chip on a
  job card was partly cut off.
- **What:**
  - **Shell back arrow (Q4):** `CreatorDashboardLayout` shows a back arrow on every creator page that is not a bottom-bar tab and has no
    back control of its own. `useShellBack` decides which pages (route-name lists, no route-table change) and where it goes: browser
    history when the previous entry is a creator-layout page, else the dashboard. A previous entry that is sign-in or another layout is
    never unwound into. Web and native. Today it appears on `creator.availability`, `creator.notifications`,
    `creator.notifications.preferences` and `creator.profile`.
  - **Applied chip:** the chip is a flex item of the card's top row and Vuetify's `.v-chip` is `min-width:0; overflow:hidden`, so a long
    title, a logo, or a longer locale label ("Candidature envoyée") shrank it and clipped the label. `.job__chip { flex: 0 0 auto }` on
    both chips (applied and lifecycle). Web is affected the same way; it just needs a narrower card or a longer title to show.
- **Touched:** `apps/main/src/composables/useShellBack.ts` (+ spec), `modules/creators/layouts/CreatorDashboardLayout.vue` (+ spec),
  `modules/creators/pages/CreatorJobsPage.vue` (+ spec), `playwright/specs/creator-jobs-board.spec.ts`. No backend, no migration, no new
  i18n key (the arrow reuses `creator.ui.wizard.actions.back`), no route-table change.
- **Decisions:**
  - **§5.32 reinterpretation, logged:** Q4 says "every non-tab creator page". The three detail pages (`creator.job.detail`,
    `creator.assignment.detail`, `creator.messages.thread`) already carry their own back control, so the shell arrow is withheld there;
    two arrows on one screen would be a regression, not the ruling's intent. Both lists are pinned against the real route table, so a new
    creator route fails a spec until it is classified.
  - Q4's "else dashboard" fallback also covers a cold start (a push tap opening the notifications page with no history).
  - The chip fix is CSS only; no layout restructure (a restructure belongs with AH-107, which adds a chip to the assignment cards).
- **Verification:**
  - Break-reverted: the arrow's visibility rule, the history-vs-dashboard branch, the sign-in guard, and the chip rule each made the
    right spec fail when mutated, and restored clean.
  - **Chip diagnosis and fix reproduced in real Chromium** (`apps/main/playwright-report/ah106-chip-repro.mjs`, gitignored scratch,
    built from Vuetify's own `VChip.css` / `VAvatar.css`): before, 23-44 px of label cut at 360 and 390 px widths with a long title or a
    French label, 0 with a short title; after, 0 in all six cases.
- **PROD-DATA RISK: NONE.** Front-end only; no data is read or written differently.
- **Deploy obligations:** web build with the normal front-end deploy; native needs a build (rides TestFlight build 3 with AH-107 and
  AH-108 per the Q9 ruling). No `queue:restart`, no migration, no flag.
- **Not verified:** the arrow has no E2E leg (jsdom unit coverage only). **No device walk yet** for either item. The chip repro is a
  harness built from Vuetify's CSS, not the live page.
  - **Retired 2026-10-18:** this entry used to say the chip's Playwright geometry leg (`creator-jobs-board.spec.ts`, "AH-106") was
    written but **not run** (Docker was down locally). It has since run: AH-106 was pushed to GitHub `origin/main` on 2026-10-17 and CI
    was **green on all four jobs** ([run 39046559682](https://github.com/pedram-kh/Engine/actions/runs/39046559682)), including that
    leg. The caveat no longer applies.
- **Ref:** `1c3c7aaf` (shell back arrow), `e390581e` (chip). Numbering: AH-104, AH-104b and AH-105 are reserved, hence AH-106.

### AH-103 · Deep links: a notification opens the screen it is about (Creator App arc)

- **Status:** **Closed 2026-10-12. Pushed (`origin/main` `cb79abfa..47d2efc5`, 20 commits), CI green on all four jobs
  ([run 38289855211](https://github.com/pedram-kh/Engine/actions/runs/38289855211): backend, frontend, admin SPA Playwright 2 passed,
  main SPA Playwright 35 passed including the new deep-link spec on its first CI run). Not deployed.** Plan:
  [`deep-links-plan.md`](deep-links-plan.md); inventory: [`deep-links-inventory.md`](deep-links-inventory.md); review:
  [`deep-links-review.md`](deep-links-review.md).
- **Date:** 2026-10-12.
- **Why:** AH-102 delivered pushes but a tap only ever opened the notifications list, and a row in the in-app centre did not navigate at
  all. A tap on either should land on the exact screen the notification is about.
- **What:**
  - **One resolver for both entry points:** `parsePushTapData` → `resolveNotificationDestination`. A required `destination` on every
    live notification type, with registry parity and route-table specs. Anything unplaceable falls back to the notifications list.
  - **Route keys on the push payload (Option B):** additive, ULID-only, per-type allowlist in `PushMessageFactory`, shared with the SPA
    through `packages/api-client/contracts/notification-route-keys.json` (a Pest parity test and a Vitest parity test read the same
    file). `v` stays `1`. `campaign_ulid` added to the in-app bag at three emit sites. **This reverses the AH-102 inventory note that
    AH-103 needs no backend payload change**; a dated correction sits at that note.
  - **Mark read after a settled landing** with a live session; the row click uses the same path.
  - **`redirect=` through the native session-lapse redirects** (a revoked-token tap returns to its target after sign-in); `?tab=` on the
    agency campaign page and the web E2E spec; the not-found assignment links back to the list (24 locales, AH-102 locale process);
    `?focus=messages` scrolls the chat into view (go/no-go rule met).
  - **Finding 2 fixed (AH-102 defect surfaced by the walk):** `registerAfterSignIn()` re-registers the push token on every sign-in
    instead of trusting the local `registeredAt` (`47d2efc5`); one extra idempotent `POST` per cold start.
- **Commits:** `8378e4e5` inventory, `7d8c9166` spike addendum, `e2fa3c97` plan, `85c9f49e` C1.1, `128d75a2` C1.2, `d4258820` C1.3,
  `577ee2e3` C2.1, `520b929d` C2.2, `a2ec5e8a` C3.1, `c471a083` C3.2, `2a1c08ac` C3.3, `2a524a41` C4.1, `aed227c9` C4.2, `2c90b98c`
  C4.3, `4366fc83` C4.4, `0700f7b8` Larastan fixes, `771d2287` + `df2fff9c` ro/mt titles, `30a3e0fb` tech-debt addendum, `47d2efc5`
  finding 2.
- **Found by the device walk, not by a test:** finding 2 (a revoked device never re-registered for push after re-login) and finding 1
  (a stale unread after a signed-out tap, recorded, Q6 stands). Real emits on a Samsung and an iPhone, W1–W11 all passing.
- **PROD-DATA RISK: LOW.** No migration, no new route, no preference-contract change; additive payload and bag fields only.
- **Deploy obligations (named steps in the deploy log):** none for the schema. **`php artisan queue:restart`** (a named step:
  `PushMessageFactory` changed and a worker holding the old class map would keep sending payloads without route keys). Either deploy
  order degrades gracefully (plan §0.4). No flag change.
- **Not verified:** universal / app links (AH-103b) and biometric-lock interplay (AH-103c) are out of scope; iOS on production APNs
  (the TestFlight pass); the iPhone after the finding-2 fix (a planned check on the first TestFlight build after the deploy, listed with
  the production-APNs proof); the first CI run after the `ubuntu-latest` → 26 migration (2026-10-19).

### AH-102b · Admin observability for the creator app (Creator App arc)

- **Status:** **Closed 2026-10-12. Pushed (`origin/main` `b21b7b2f..176f46fc`, 17 commits), CI green on all four jobs ([run 38199714770](https://github.com/pedram-kh/Engine/actions/runs/38199714770): backend, frontend, admin SPA Playwright 2 passed / 0 flaky, main SPA Playwright 34 passed / 0 flaky), NOT deployed, no flag armed.** A docs-only closing commit follows the pushed tip. Plan:
  [`admin-observability-plan.md`](admin-observability-plan.md); inventory:
  [`admin-observability-inventory.md`](admin-observability-inventory.md); review:
  [`admin-observability-review.md`](admin-observability-review.md).
- **Date:** 2026-10-12.
- **Why:** after AH-102 an admin could not answer "did this creator's push go out, and if not, why?" or "is anyone actually using
  the app?" without reading the database. Half A records every push send attempt; Half B reads it, and data that already existed,
  in two admin pages.
- **What:**
  - **`push_deliveries`:** one append-only row per send attempt (outcome, retry/final flags, a capped diagnostic string for failures
    only; never a token, message text, IP or user-agent). 90-day retention via `push:prune-deliveries` (daily; `--days` floor 7,
    chunks of 5,000, `--limit`, `--dry-run`).
  - **A contained recorder:** invalidate, insert, log, each in its own `try`/`catch`, never rethrown, so a failed write (the likely
    cause is a missing `GRANT`) costs a row, not a duplicate push.
  - **Four read-only admin routes:** `GET /admin/push-deliveries` (+ `/summary`), `GET /admin/creator-app/users` (+
    `/users/{creator}/sign-ins`).
  - **Two pages:** Operations → Push deliveries; Creators → Creator app (with a sign-ins dialog). i18n ×24 (23 machine
    translations, not native-reviewed).
  - **Riders:** the shared `LiveAppSession` liveness predicate (behaviour-identical, `PushTokenRegistryTest` unedited); the admin
    Vite pre-bundle fix for `admin-sign-in:106` (cause named from the CI trace; the CI tally at the pushed tip is the check); and
    `BCRYPT_ROUNDS=4` for the two E2E API servers, fixing the E2E half of the `2fa` enrollment flake rows in both SPAs.
- **Commits:** `65d2b306` inventory, `e4f7bac7` plan, `9bf80e41` C0.1, `30b5894c` C0.2, `9197cd0b` C0.2b, `686d653b` C1.1,
  `c67d9505` C1.2, `03411f16` C1.3, `b64beee8` C1.4, `4f4659fa` C2.1, `53e32e7a` C2.2, `61627374` C3.1, `d95988ea` C3.2,
  `eea2e89e` the error-state fix, `ff97a781` the docs commit, `3f8c97a1` the type-filter select (eyes-on round 1).
- **Found by looking, not by a test:** on a 500 or a dropped connection both pages rendered the raw key `http.unknown_error` and
  said "nothing stored" while the load had failed. The first error specs used a crafted error, not the one the client emits
  (review §9). `AuditLogPage` very likely has the same defect (suspected, untouched; tech-debt).
- **PROD-DATA RISK: LOW.** One additive `CREATE TABLE`; the job's call site gains one argument; read-only routes; no flag.
  Verified on Postgres 16 with a 20,000-creator / 100,000-delivery synthetic dataset (review §4): the slowest query was 143 ms
  against the 500 ms rule.
- **Deploy obligations (named steps in the deploy log):** snapshot, `migrate` (one), **`queue:restart`**, the **`engine_c_user`
  GRANT on `push_deliveries` and `push_deliveries_id_seq`** with read-backs, the scheduler read-back, the prune dry-run. See
  [`deploy-log.md`](../runbooks/deploy-log.md).
- **Not verified:** nothing read from production; the pages have no E2E spec; translations not native-reviewed; the `count(*)`
  footer at real volume (review §8).

### AH-102 · Push notifications for the creator app (Creator App arc)

- **Status:** **Closed 2026-10-11. Pushed (`origin/main` `4d468406..e2501352`, CI **green on all four jobs** ([run 38173240196](https://github.com/pedram-kh/Engine/actions/runs/38173240196): main SPA Playwright 34 passed, 0 flaky; admin SPA Playwright 1 flaky, passed on retry, the known `admin-sign-in.spec.ts:69`, tech-debt 16)), NOT deployed, no flag armed.**
  Checkpoint A (backend), Checkpoint B (the matrix column, the push module, Android) and Stage 5 (iOS, enabled after the
  real-iPhone spike) are all on `main`. **Named open items:** the TestFlight production-APNs proof (pending the first upload), the
  token-rotation re-POST (accepted, self-healing), and item 10's iOS observation (not observed; likely sandbox-APNs feedback timing,
  unverified). Plan: [`push-notifications-plan.md`](push-notifications-plan.md); inventory:
  [`push-notifications-inventory.md`](push-notifications-inventory.md); review (final, §29):
  [`push-notifications-review.md`](push-notifications-review.md); device walk:
  [`push-notifications-device-walk.md`](push-notifications-device-walk.md).
- **Date:** 2026-10-10.
- **Why:** the creator app is a Capacitor 8 wrap with no way to reach a creator who is not looking at it. The
  in-app notification rows exist; push adds the lock-screen leg for the 14 types a creator must not miss.
- **What (Checkpoint A, backend):**
  - **Sender seam** `PushSender` (neutral message/target/result) with one implementation, a thin **FCM v1 client with
    zero new composer dependencies** (RS256 JWT via `openssl_sign`, cached OAuth token), contained under
    `Notifications/Push/Fcm/` (pinned by a scan test). iOS is last and swappable (fallback B) because the Apple
    account is not enrolled.
  - **`user_push_tokens`** (FKs to `users` and `personal_access_tokens`, both cascading; unique per PAT and per
    token) plus `POST` / `DELETE /me/push-tokens` on the bearer-only `creator_app` guard.
  - **Eligibility and defaults:** 14 eligible types (10 toggleable, 4 always-on); `push` is a channel on the
    preference API; push defaults ON except `campaign.job_posted` (OFF, opt-in) via one type-aware resolver.
  - **Copy:** fixed neutral localized titles, names from an allowlist only, `lang/*/push.php` ×24. No message text,
    feedback or reasons ever leave the server.
  - **Dispatch:** `PushDispatcher` inside `notify()` (the early return is gone, so push is independent of the
    in-app preference); try/catch on both paths; after-commit job per live token; ~60 s per-(thread, recipient)
    throttle for message types; one push when a draft approval also completes the assignment (the AH-069 mirror).
  - **Flag** `push_notifications_enabled`, default OFF, gates **sending only**.
  - **`push:test`** operator command (credential smoke test and device-proof trigger; one user, one fixed message).
- **Commits (pushed at Checkpoint A clearance; not deployed):**

  | Commit | SHA        | What                                                                     |
  | ------ | ---------- | ------------------------------------------------------------------------ |
  | docs   | `faf96d4d` | plan P-rulings recorded                                                  |
  | C0.1   | `1f7d2de0` | drop an inert `RuntimeException` import (PHP 8.5 compile warning)        |
  | C0.2   | `93b7d767` | `.gitignore` guards for service-account and APNs key files               |
  | C1.1   | `ff0a4112` | type-aware preference default, behaviour-identical                       |
  | C1.2   | `2f3d62eb` | `push` channel, eligibility policy, `campaign.job_posted` opt-in default |
  | C1.3   | `37d482d9` | `user_push_tokens` table, model, registry                                |
  | C1.4   | `6ff737d9` | `POST` / `DELETE /me/push-tokens` (creator-app bearer only)              |
  | C2.1   | `238fa85b` | `PushSender` contract and the FCM v1 client                              |
  | C2.2   | `cdfa13e6` | push copy (`lang/*/push.php` ×24) and `PushMessageFactory`               |
  | C2.3   | `68ffb21c` | `SendPushNotificationJob` and delivery recorder                          |
  | C2.4   | `72204f1d` | push leg in `notify()` behind `push_notifications_enabled`               |
  | C2.5   | `a8423726` | `push:test` operator command                                             |

- **What (Checkpoint B, app — pushed, walked on Android and iOS):**
  - **The matrix gains a native-only Push column** (`pushChannelAvailable()`: native AND Android, or iOS once
    `IOS_PUSH_ENABLED`), with `type_defaults` composed so `campaign.job_posted` shows OFF by default. The web page is
    unchanged. Corrects AH-101's "no page change" claim (addendum on its review).
  - **Consent-first registration:** own bottom-sheet soft-ask, then the OS prompt; a 30-day cool-down; a daily upkeep
    re-POST; deduped token rotation; never while signed out; logout cleanup (server, then FCM) before the bearer is
    cleared, bounded at 3 s, never throws. Foreground pushes refresh the bell; a tap opens the notifications page.
  - **Android wiring:** `@capacitor-firebase/messaging` 8.5.2, `cap sync android` only; manifest auto-init OFF, analytics
    OFF, default channel `catalyst_default`, default icon; a white-on-transparent glyph derived from the logo.
    `google-services.json` is **not** committed (Pedram supplies it).
  - 24 locales of push strings (the flaky ten checked for English), a `firebase/messaging` Vite alias (no Firebase web
    SDK in the bundle), one allowlist entry in the theme-SoT architecture test (see the review §17).
- **Checkpoint B commits (pushed):** `1b16a6f6` docs provenance for A; `f61c0ec1` C3.1; `20942da6` C3.2; `a377cf97` C4.1;
  `6d07b727` C4.2; `55b4ef21` a test; `9119b9c4` google-services.json; `0d51aed9` iOS wiring; `72afb8ae` **fix: a cold-start tap waits for
  the router (found by the Android walk)**; the Android-bridge logging spec (`9dd7f167`); `4b4dca71` the local-network ATS exception;
  `9d28206c` **fix: no Android-only channel call on iOS (found by the iPhone spike)**; `9ab318dd` **`IOS_PUSH_ENABLED = true`**; plus the docs commits.
- **Found on devices (both fixed):** the cold-start tap lost to the router's first navigation (Android); `createChannel` is Android-only and
  its silent rejection ended iOS registration before the token (iPhone). Recorded, not fixed: the iOS Keychain sign-in survives a reinstall
  (tech-debt 17).
- **PROD-DATA RISK: LOW–MEDIUM.** One additive `CREATE TABLE` migration; `notify()` (the hot path) is restructured
  behind a try/catch and an after-commit job, with the flag OFF. The Notifications / Campaigns / Messaging suites
  pass unedited. Existing tests touched, all of them listed in the review §6: the flag-list assertion (+1 line), one
  inert import removed (Q17), one test added to `CreatorAppGuardSwapTest`, and two fixture lines in the AH-101
  preferences spec.
- **Deploy obligations (named steps in the deploy log):** snapshot, `migrate` (one), **`queue:restart`**, the
  **`engine_c_user` GRANT check** on `user_push_tokens`, the **pre-deploy read** `count(*) … WHERE channel='push'` = 0,
  the **FCM credential read** ("set and decodes to valid JSON"), then `push:test --validate-only`. **No flag armed.**
  See [`deploy-log.md`](../runbooks/deploy-log.md).
- **Proven:** the Android walk (11 of 12; Samsung SM-A515F, real FCM), the iPhone spike and walk (real iPhone, sandbox APNs), the live FCM
  `UNREGISTERED`. **Not proven:** the TestFlight production-APNs run; the token-rotation re-POST (R-8); `UNREGISTERED` on iOS; the other
  FCM codes (`INVALID_ARGUMENT`, `SENDER_ID_MISMATCH`, `QUOTA_EXCEEDED`, 5xx).

### AH-101 · Notification preference matrix, post-verified notice and the third creator-app UI batch (Creator App arc)

- **Status:** Closed 2026-10-10 — Pedram's device walk passed; pushed (the tip and CI run are in the review
  header); **not deployed**, no flag armed. Half A (behavioral) and Half B (native, SPA-only). Full review:
  [`notification-prefs-and-ui-batch-review.md`](notification-prefs-and-ui-batch-review.md); plan:
  [`notification-prefs-and-ui-batch-plan.md`](notification-prefs-and-ui-batch-plan.md).
- **Date:** 2026-10-10.
- **Why:** the email channel had never been read through notification preferences, so a creator could mute an
  in-app row and still get its mail; the success branch of post verification was silent; and Pedram's third
  device walk found five native UI defects plus the sign-in and splash design.
- **What (Half A):**
  - **One email guard** (`NotificationService::isEmailEnabled`) at every typed mail site, after each Pennant
    flag; a stored `email=false` row is honoured and never cleared. **Behaviour change on deploy** (see the
    review §0 and §6).
  - **`assignment.live_verified`:** creator in-app (ungated) and a mail behind the new default-OFF
    `post_verified_mail_enabled`, 24 locales.
  - **Preferences page becomes a channel matrix** (grid on web, stacked cards native); `push` will be a
    column constant plus an enum case; `creator.approved` / `creator.rejected` email shows "Always on".
- **What (Half B):** bell menu closes on navigation; relationship-thread height from native tokens; the "+"
  attach menu replaced by a direct paperclip (chat) and paperclip + link (DM); the onboarding hamburger and
  drawer removed on native (**locale switching is lost mid-wizard on native**, a Settings locale row is the
  follow-up); the sign-in becomes the Figma sheet (new tokens `--native-type-h1`, `--native-radius-sheet`; one
  new string ×24); the iOS splash becomes Figma frame 01 while Android stays icon-on-colour. The web is
  unchanged and pinned both ways. No "Create an account" button (AH-104b).
- **Standing-board line:** if production's `SOCIAL_PROVIDER` is unset, `social_verification_enabled` defaults ON
  over the mock driver, so posted content may be getting mock-"verified" in production today.
- **Touched:** `apps/api` (Notifications, Campaigns, Messaging, Creators flag, 24 `lang/*/campaigns.php`),
  `apps/main` (templates registry, preferences page, 24 `notifications.json`, the native sign-in and layout,
  messaging, onboarding, the bell, 24 `auth.json`, the splash assets and generator), `packages/api-client` (one
  union member), `packages/design-tokens` (two native tokens). **No migration, no backfill, no new endpoint.**
- **PROD-DATA RISK: LOW** — no schema change, but the guard changes mail behaviour for any existing
  `email=false` row; the read-back in the review §6 turns that into a number before deploy.
- **Deploy obligation:** backend deploy + queue worker restart + SPA rebuild; flag stays OFF. Half B is the
  app only — no deploy, but a clean iOS build for the new splash. See [`deploy-log.md`](../runbooks/deploy-log.md).
- **Not proven:** Playwright (dev servers on :8000/:5173 must be stopped) and anything that needs a device.

### AH-100d · Creator app Figma fidelity audit and app-resume state refresh (Creator App arc)

- **Status:** Landed. Gates green; verified by Pedram's third re-walk on device; pushed (the tip and CI run
  are cited in the review's header, §5.41). Full
  review: [`creator-app-fidelity-audit-review.md`](creator-app-fidelity-audit-review.md).
- **Date:** 2026-10-09.
- **Why:** AH-100c's re-walk left two kinds of residue: pages that still differed from the Figma frames,
  and a session that went stale while the app was backgrounded (an approved creator saw "under review"
  until a logout).
- **What:**
  - **Half 1, audit:** every frame audited, per-frame table in the review §3. Styling-only gaps and gaps
    that use data the app already has were fixed: **button radius** (the AH-100 token lost to Vuetify's
    `.rounded-0 { border-radius: 0 !important }`; fixed with an `!important` rule, pinned), profile photo
    row (03), social platform cards (04), portfolio tiles with Image/Video/Link pills and a count (04),
    the invitation card with the Fee/Dates/Deliverables panel from the payload and the brand note (10),
    notification rows with type icon, compact age and caught-up footer (09), Welcome back with the step
    list (01), the review step's Profile-strength card (06c). Gaps needing new API shape or behavior are
    **deferred, named per item** (review §3).
  - **Half 2, item 8:** a Capacitor resume listener refetching `/me` and the onboarding bootstrap
    (signed-out and overlap guarded), and a visible-only poll on the under-review page that flips to the
    approved branch. **The proactive version is AH-102's push (approval joins the push-worthy set). The
    web page-poll is a named follow-up, not this batch.**
- **Touched:** `apps/main`, `packages/design-tokens`, `packages/ui` (`PortfolioGallery` optional
  `kindLabels` prop). **Zero `apps/api` / `apps/admin` diff. No migration. No new API surface.** One new
  dependency, `@capacitor/app`. Seventeen new strings ×24 (real MT; flaky-10 script-checked) plus a
  repair of nine `welcome_back` strings in 12 locales.
- **Evidence:** review §7: 36 logged break-reverts (plus the hand-run `packages/ui` one) with captured reds and sha-checked restores, both
  polarities specced; web byte-identical pins green and unedited.
- **PROD-DATA RISK: NONE.** SPA-only, native-gated.
- **Deploy obligation:** web is an `apps/main` SPA rebuild (new locale keys ship in every locale file;
  unused on the web). The app does not deploy; `cap sync` is needed locally for the new plugin. See
  [`deploy-log.md`](../runbooks/deploy-log.md).
- **Second re-walk batch (same entry, five more commits `9ef51fd4`, `f11ad8dc`, `a363bebf`, `88cb4fdd`,
  `2b8294d5`):** eight UI-only items from Pedram's second re-walk. Accept no longer clipped (the
  invitation actions row is a grid, both invitation kinds); the Messages empty-state button no longer
  renders blank (mint-on-mint paint, not a missing key); Welcome back no longer ticks Master agreement
  on a new account (display predicate only); the native tab bar matches frame 07 (a top line, no filled
  block; the line had never rendered) and uses five new short keys `availability.creatorNav.tab.*` ×24,
  plus a repair of ten locales' base `assignments` label (visible on the web); and token-derived native
  treatments for the invitation detail, job post detail and assignment detail pages (no Figma frame
  exists). New: 5 keys ×24 (120 strings). No `packages/ui`, `apps/api`, `apps/admin` change and no new
  dependency. 22 more logged break-reverts (review §7). **PROD-DATA RISK: NONE.** Review §10.
- **Ref:** feat commits `ceae669a`…`766c2d63` on `b214c31f`, then the second-batch commits above;
  `tech-debt.md` ("AH-100d …").

### AH-100c · Creator app eyes-on fixes: iOS input zoom, edit-profile form body, frame-07 dashboard pass (Creator App arc)

- **Status:** Closed — approved (2026-10-09), verified by Pedram's re-walk; pushed `e5beeddc..112e7eb6`; CI green at the
  tip, all four jobs, [run `37957556300`](https://github.com/pedram-kh/Engine/actions/runs/37957556300) (§5.41). A new entry, **not a reopen of AH-100b** (closed chunks stay closed; AH-100b carries a
  dated post-close addendum). Full review:
  [`creator-app-eyes-on-fixes-review.md`](creator-app-eyes-on-fixes-review.md).
- **Date:** 2026-10-09.
- **Why:** Pedram's AH-100b eyes-on found five things. Three were one cause: native field text was
  Figma's 14px, and iOS WKWebView auto-zooms any control under 16px on focus. The zoom (measured
  `visualViewport.scale` 1.1418, which is 16/14) outlives blur and route changes, clipped the page's
  left edge and left the fixed tab bar outside the visible viewport. The other two were scope AH-100b
  did not reach: the dashboard (frame 07) and the Edit profile form body (frame 13).
- **What:**
  - B1: native field text is **16px** (new `--native-type-input` token; labels stay 14px), pinned by a
    CSS-parsing spec over every native sheet. `maximum-scale=1` rejected (blocks pinch-zoom, WCAG 1.4.4).
  - B2: the suspected safe-area double count was investigated from source: no defect, no change.
  - B3: the Edit profile form body styled against frame 13 in a parallel native sheet, plus a coverage
    spec and a native "Tap to choose" dropzone copy.
  - B4: the approved dashboard drawn from frame 07 (welcome header, banner, Profile-strength card,
    invitation card with a "New" pill, requests count and empty card), native-gated; the web DOM is
    unchanged.
- **Touched:** `apps/main` (creators layouts, pages and components; onboarding dropzones; i18n ×24),
  `packages/design-tokens`. **Zero `apps/api` / `apps/admin` diff. No migration. No new API surface.**
- **Decisions:** 16px inputs ratified as a recorded deviation from Figma (Pedram may update the Figma
  inputs to 16 so the two re-converge). New strings allowed for this batch: **10 keys, real MT ×24,
  flaky-10 script-checked, all listed in the review's §4.** The reach-100 row is step-level (the
  payload exposes the next incomplete step, not field); the "New" pill is keyed on a pending invitation
  (no unseen signal).
- **Evidence:** review §7 — break-reverts BR1a–BR5 (captured reds, sha256 restore, re-green), the
  scoping spec deliberately updated, the web pin set green and unedited.
- **Deploy obligation:** web is an `apps/main` SPA rebuild only; every addition is native-gated. The
  **app does not deploy.** See [`deploy-log.md`](../runbooks/deploy-log.md).
- **Ref:** [`creator-app-eyes-on-fixes-review.md`](creator-app-eyes-on-fixes-review.md); feat commit
  `9f4934e9`, docs `112e7eb6`; `tech-debt.md` ("AH-100c …").

### AH-100b · Creator app Figma-faithful page passes, walkthrough findings and the real app icon (Creator App arc, chunk 3 of 8)

- **Status:** Closed — approved (2026-10-08); per-item §3 rulings follow Pedram's eyes-on. Full chunk loop (kickoff D1–D5 →
  plan-pause Q1–Q5 → build S1–S10). Full review:
  [`creator-app-figma-passes-review.md`](creator-app-figma-passes-review.md).
- **Date:** 2026-10-08.
- **Why:** AH-100 shipped the shell and the theme but only four of the Figma frames. Pedram's
  walkthrough also found a sign-in that carried the whole marketing page, a session-lapse banner with
  no rule behind it, and a placeholder icon.
- **What:**
  - D1: the remaining frames (02–05, 06, 06b, 06c, 09, 10, 11, 13, 14) as **native-only** CSS, bound by
    `.onboarding-native__body` and `.creator-main--native`, plus `NativeCard` and two dialogs that
    become bottom sheets (the job-apply form, the draft-link form).
  - D2: native sign-in shows the hero headline, a card and the create-account pointer only.
  - D3: the lapse banner appears only on involuntary termination; `/auth/logout` is exempt from the
    native 401 policy.
  - D4: a real icon (the mark, cropped from the lockup, on `#0b0b0c`) and a dark splash, reproducible
    through `pnpm --filter @catalyst/main assets:generate`.
- **Touched:** `apps/main` (core/api, core/auth, auth, onboarding, creators layouts and pages,
  components, scripts, assets, `ios/`, `android/`), `packages/design-tokens/native.css`, root
  `package.json` and `pnpm-lock.yaml`. **Zero `apps/api` / `apps/admin` diff. No migration. No new
  user-facing string, so no locale change.**
- **Decisions:** Q1 sign-in headline only. Q2 one-shot lapse flag. Q3 the cropped mark on `#0b0b0c`;
  Android 13 themed icon out of scope. Q4 only the two named dialogs become sheets. Q5
  `@capacitor/assets` pinned exactly, sources committed.
- **Evidence:** see the review's §7. Web CSS: every added selector is native-gated (two scoping
  specs); the AH-100 web pin set is green and unedited.
- **Deploy obligation:** web is an `apps/main` SPA rebuild only, and nothing renders differently in a
  browser. The **app does not deploy**. See [`deploy-log.md`](../runbooks/deploy-log.md).
- **Ref:** [`creator-app-figma-passes-review.md`](creator-app-figma-passes-review.md); feat commit
  `6c2b86ec`; `tech-debt.md` ("AH-100b …", "AH-100 …").
- **Post-close addendum (2026-10-09):** Pedram's eyes-on found five things, three of them one cause
  (a 14px field font making iOS auto-zoom); fixed in **AH-100c**. See the review's post-close addendum.

### AH-100 · Creator app client, Capacitor wrap and native theme (Creator App arc, chunk 2 of 7)

- **Status:** Landed. Full chunk loop (kickoff D1–D7 + the Figma addendum → plan-pause Q1–Q12 →
  build S1–S7 → review). S8 (the designed-page Figma passes and the remaining bottom sheets) is split
  off as **AH-100b**. Full review: [`creator-app-client-shell-review.md`](creator-app-client-shell-review.md).
- **Date:** 2026-10-06.
- **Why:** AH-099 built the token door with no caller. This chunk is the caller: the main SPA wrapped
  as the Catalyst creator app, signing in by bearer token, with the Figma design system as its theme.
- **What:**
  - `@catalyst/api-client` gains an opt-in bearer mode (no CSRF preflight, no cookie read,
    `withCredentials: false`) and `AuthApi.tokenLogin()`.
  - `apps/main` gets one platform probe (`isNativePlatform()`), a secure-storage token store, a native
    401 policy, a native sign-in branch (2FA, wrong-door, suspension), and a native token layer
    (Vuetify `dark` slot swapped plus `native.css`, loaded only on native).
  - Both layouts switch on platform, not width: bottom tabs and More menu, and a native onboarding
    header. Availability gets a compact grid plus an agenda list, and its dialog becomes a bottom sheet.
  - A Capacitor 8.5.2 project (`com.catalystgrowth.platform`, iOS + Android) lives inside `apps/main`.
- **Touched:** `packages/api-client`, `packages/design-tokens` (new `native` export), and `apps/main`
  (core/api, core/auth, core/platform, auth, onboarding, creators layouts and availability, Vuetify
  plugin, i18n ×24, Capacitor config, `ios/`, `android/`). Also root `.gitignore` / `.prettierignore`.
  **Zero `apps/api` / `apps/admin` diff. No migration.**
- **Decisions:**
  - Q1 Capacitor 8 after the toolchain upgrade.
  - Q2 `@aparajita/capacitor-secure-storage` 8.0.1, pinned exactly (single-maintainer supply-chain
    note in the review).
  - Q3 compact grid + agenda. Q4 S8 → AH-100b. Q5 swap the `dark` theme's values on native, hide
    the toggle. Q6 dark-only. Q7 new keys (app wrong-door, More "Settings" → notification
    preferences, subtitles), real MT ×24. Q8 no sign-up link in the app. Q9 `appId`
    `com.catalystgrowth.platform`, name "Catalyst". Q10 `.env.native-production` supplied by Pedram,
    gitignored. Q11 MDI icons. Q12 drop the bare `localhost` from the **local**
    `SANCTUM_STATEFUL_DOMAINS` only.
- **Evidence:**
  - 40 break-reverts, all red and restored byte-identical.
  - Web CSS diff against `d1ab5820`: 0 rules removed, 74 added, all native-gated or `VBottomSheet`'s
    own. The web _renders_ byte-identically; its JS bundle does not, by design.
  - Frontend board green (main 1848/1848).
  - Playwright: main 33/33, admin 2/2. The local flakes are the known pre-existing pair, reproduced on
    `d1ab5820`.
  - iOS simulator smoke on the native path. Android verified as a build only (the emulator did not
    boot on this host).
- **Deploy obligation:** web is an `apps/main` SPA rebuild only (nothing renders differently). The
  **app does not deploy** — it builds locally per the review's §9 walkthrough. A production app build
  waits on AH-099's PENDING deploy. See [`deploy-log.md`](../runbooks/deploy-log.md).
- **Walkthrough, discharged (2026-10-08):** Pedram's simulator and device walkthrough is done. iOS
  7/7. Android: sign-in through the 419-guarded path, the tabs, availability and token persistence.
  Its findings became AH-100b (sign-in content, the lapse banner, the icon). In-app sign-up is
  scheduled as **AH-104b**, gated on AH-104's in-app account deletion (the Q8 boundary).
- **Ref:** [`creator-app-client-shell-review.md`](creator-app-client-shell-review.md); feat commit
  `75ce384d`; `tech-debt.md` ("AH-100 …").

### AH-099 · Creator app token auth, backend (Creator App arc, chunk 1 of 7)

- **Status:** Landed. Full chunk loop (inventory → kickoff D1–D7 → plan-pause Q1–Q7 → build S1–S6
  → review). Full review: [`creator-app-token-auth-review.md`](creator-app-token-auth-review.md).
- **Date:** 2026-10-06.
- **Why:** the Creator mobile app needs to authenticate to the API without a cookie session.
  The inventory ([`creator-app-inventory.md`](creator-app-inventory.md) §M2) found the stock
  Sanctum token table present and empty, but no token-issuing path, no revocation on password
  reset or suspension, and a widening hazard in Sanctum's own guard list
  (`['web', 'web_admin']`).
- **What:** `POST /api/v1/auth/token` runs the same `AuthService` gate graph as the web login and
  mints a per-device token (`creator-app:{ios|android}`) at the end instead of starting a session.
  A dedicated bearer-only guard `creator_app` is mounted as `auth:web,creator_app` on the 13
  creator-reachable mounts (73 routes); `sanctum.guard` is untouched and no route mounts
  `auth:sanctum`. Tokens are revoked at logout (the presented token), on password reset (all) and
  at the single suspend site (all), are refused at use time for non-Creator and suspended users,
  and expire at a global 90-day ceiling. A shared `LoginFailureResponder` carries the error
  envelopes for both login controllers.
- **Touched:** `apps/api` only — Identity module (guard, provider, `AuthService`, `GatesPassed`,
  `LoginResult`, `LoginFailureResponder`, `TokenLoginController`/`Request`, routes, `User`),
  mount strings in the Creators / Messaging / Notifications route files, `config/auth.php`,
  `config/sanctum.php`, `.env.example`, `PasswordResetService`, `AccountLockoutService`; five new
  Pest files (61 tests) and one deliberate pin update (`Sprint3Chunk2InvariantsTest`). **Zero**
  `apps/main` / `apps/admin` / `packages/api-client` change. **No migration.**
- **Decisions:**
  - **Q1** dedicated guard over narrowing `sanctum.guard` (cookie requests would run under the
    `sanctum` guard — not byte-identical) or an assert middleware (leaves the hazard in place).
  - **Q2** the guard refuses non-Creator and suspended users at use time — the token path is
    deliberately **stricter than sessions** (sessions outliving suspension is the Q6 tech-debt entry).
  - **Q3** global `sanctum.expiration` 90 days, env-overridable, retroactive operator lever.
  - **Q4** separate `POST /auth/token`; **Q5** the four 2FA routes swap; **Q7** reuse
    `403 auth.wrong_spa`, zero new i18n keys.
  - Impersonation cannot mint tokens (the endpoint requires the password); `last_used_at` stays
    (a write per bearer request, named).
  - Pin correction: the kickoff's "8 pins" was **1** real pin (the rest were `auth:web_admin`, a
    test-only route and comments).
- **Evidence:** 15 break-reverts all red and restored byte-identical (incl. both polarities of the
  widening hazard and the route-inspection trio); the existing web-auth suite untouched, and 24
  of its tests go red when the shared responder drifts (so "byte-identical" is a live pin).
  Full Pest 2,974 / PHPStan / Pint green. Local Playwright: 2 specs fail at the TOTP-confirm
  recovery-codes step and **fail identically on a pristine `HEAD`** — see the review §5.
- **Deploy obligation:** no migration, PHP-FPM reload, **deploys dark** (no callers until AH-100),
  env `FRONTEND_EXTRA_ORIGINS` + read-backs (notably: production `SANCTUM_STATEFUL_DOMAINS` has no
  bare `localhost`). See [`deploy-log.md`](../runbooks/deploy-log.md).
- **Ref:** [`creator-app-token-auth-review.md`](creator-app-token-auth-review.md); feat commit
  `e665e9ce`; `tech-debt.md` ("AH-099 …" ×2).

### AH-098 · Master agreement section on the creator profile

- **Status:** Landed. Fast batch (direct-iteration) — no kickoff, no standalone review file;
  this entry is the record. **Stop-gate exception flagged in the moment:** this batch adds new
  i18n keys, nominally a Mode-A full-loop trigger per `WORKING-PROCESS.md` §2 — proceeding under
  Pedram's own locked-decisions message (which specified the exact keys, i18n scope, and fast-batch
  framing), consistent with the AH-093/AH-094/AH-097 precedent of i18n-touching fast batches.
- **Date:** 2026-09-04.
- **Why:** Pedram's locked decision — the creator profile page should show a creator whether they've
  accepted the master agreement, and let them re-read the full text, without duplicating the
  wizard's rendering.
- **Read pass (reported before building, per the house pattern):**
  - **Wizard's agreement source:** static markdown (`apps/api/resources/contracts/master-agreement.en.md`),
    rendered server-side by `ContractTermsRenderer::render()` (league/commonmark,
    `allow_unsafe_links: false`, `html_input: 'escape'`) and served by the stateless
    `GET /api/v1/creators/me/wizard/contract/terms` (no wizard-step gate, no
    `contract_signing_enabled` check — just `requireCreator()`). The wizard's `ClickThroughAccept.vue`
    rendered it via `v-html` on the returned HTML.
  - **Acceptance record (contract-gate work, Sprint 4 Chunk 4):** the `contracts` table row
    (`version` int, `title`, `body_markdown` snapshot, `signed_at`, `signed_signature_data` encrypted
    `{method, version, ip, user_agent, accepted_at}`) plus two denormalized `creators` columns:
    `signed_master_contract_id` (FK-less, multi-meaning per the open tech-debt entry — click-through
    writes a real `contracts.id`, the vendor e-sign webhook writes an `integration_events.id`
    sentinel) and `click_through_accepted_at` (timestamp, click-through path ONLY —
    `ProcessEsignWebhookJob` never sets it, so a vendor-signed creator can be `has_signed_master_contract
= true` with no timestamp at all). `CreatorResource` already exposes both
    (`has_signed_master_contract`, `click_through_accepted_at`) on the creator-self attributes —
    unconditional, not admin-gated — which is what backs the profile page's store already.
  - **Profile page's section idiom:** no Vuetify `v-expansion-panel` exists anywhere in the
    codebase. The closest precedent is the roster/discover portfolio drawer's custom
    clickable-header + chevron + `v-expand-transition` pattern (`CreatorDetailPage.vue`,
    `DiscoverProfilePage.vue`) — mirrored here.
  - **Version-reality:** NOT trivially retrievable. `CreatorResource` exposes only the acceptance
    boolean + timestamp — never `contracts.version` or the accept-time `body_markdown` snapshot.
    Surfacing either would be a new API resource-shape change, out of a fast batch's scope — so the
    honest limitation is reported, not built: the panel shows the CURRENT text and the acceptance
    date as two separate facts, never implying they're the same document. New tech-debt entry filed
    (`docs/tech-debt.md`, "No versioned retrieval of the master agreement text…").
  - **Resource additions:** NONE needed. Both fields the profile needs already ship on
    `GET /creators/me`'s existing payload. Confirmed audience-sharing check (required before
    touching a shared resource): `CreatorResource` IS also read by admin's
    `GET /admin/creators/{creator}` via `withAdmin()` — moot here since nothing is added to the
    resource; no keyset pin change, no touch.
  - **i18n verbatim-reuse check:** the wizard's `accepted_body` ("You've accepted the master
    agreement. Continue to the next step.") is NOT verbatim-reusable — the trailing
    "Continue to the next step." is wizard-only instruction. Mirrored (new key,
    `accepted_header`, dropping that clause) rather than reused. The section HEADING itself
    (`contract.name` = "Master agreement") IS reused verbatim — already a live, user-facing string
    (the wizard's progress-rail step label), so no new exposure of its existing flaky-10
    English-fallback debt (bg/el/et/fi/ga/hu/lt/lv/mt/ro all show "Master agreement" untranslated
    there already — pre-existing, not touched by this batch, named here rather than silently
    inherited).
- **Build:** extracted `MasterAgreementTerms.vue` (`apps/main/src/components/`) — the ONE rendering
  path (fetch + `v-html` region + version label + scroll-to-end tracking), used by two hosts:
  `ClickThroughAccept.vue` (refactored to a thin wrapper: subtitle + shared terms viewer + checkbox
  - submit) and the new `CreatorMasterAgreementSection.vue`
    (`apps/main/src/modules/creators/components/`), mounted as a fourth, bottom section on
    `CreatorProfilePage.vue`. The section is `v-if`-gated on `has_signed_master_contract ||
click_through_accepted_at !== null` — hidden entirely (not an empty state) otherwise. Collapsed
    by default; expanding mounts (`v-if`, not `v-show` — a deliberate departure from the roster
    precedent, since this panel's content is a real network fetch the common "never expanded" case
    should never issue) the shared terms viewer, which is height-bounded with internal scroll
    (`max-height: 360px; overflow-y: auto` on `.master-agreement-terms__scroll`) — the page cannot
    grow by the document's length. The accepted-date line renders only when
    `click_through_accepted_at !== null` (the vendor-signed-with-no-timestamp state renders the
    header with no date line, never a placeholder).
- **Testid rename (mechanical, both specs updated):** `click-through-terms` / `-version` /
  `-load-error` / `-retry-load` → `master-agreement-terms` / `-version` / `-load-error` /
  `-retry-load`, since the shared component is no longer click-through-specific. Playwright
  awareness: `creator-wizard-happy-path.spec.ts` (an E2E-traversed surface) references these
  testids and was updated in the same commit.
- **Specs:** `MasterAgreementTerms.spec.ts` (new — render/version, bounded-scroll class, reached-end
  emission, retry-on-error) + `CreatorMasterAgreementSection.spec.ts` (new — the three named cases:
  renders-with-acceptance including the vendor-signed-no-timestamp variant, hidden-without-acceptance,
  bounded-scroll presence) + `CreatorProfilePage.spec.ts` (+2 thin wiring checks) +
  `ClickThroughAccept.spec.ts` (updated testids, unchanged behavior, still green).
- **i18n:** three new keys × 24 locales, real per-locale copy including the flaky-10 (bg, el, et,
  fi, ga, hu, lt, lv, mt, ro) — `creator.ui.profile.master_agreement.accepted_header`,
  `.accepted_on` (`{date}` placeholder), `.toggle_label` (the expand/collapse button's aria-label).
  Reused verbatim, no new key: `contract.name` (section heading), `contract.terms_version`
  (inside the shared renderer), `vendor_bounce.retry` (retry button), `errors.upload_failed`
  (load-failure message — pre-existing, slightly mislabeled for this context, not fixed here,
  inherited via the byte-identical reuse). `LangParityTest` green across all three specs (file-set,
  key-set, placeholder parity) — ran as part of the full Vitest board below.
- **Touched:** `apps/main/src/components/MasterAgreementTerms.vue` (+spec, new);
  `apps/main/src/modules/creators/components/CreatorMasterAgreementSection.vue` (+spec, new);
  `apps/main/src/modules/onboarding/components/ClickThroughAccept.vue` (+spec, refactored);
  `apps/main/src/modules/creators/pages/CreatorProfilePage.vue` (+spec, new section wired);
  `apps/main/src/core/i18n/locales/*/creator.json` (×24, three keys each);
  `apps/main/playwright/specs/creator-wizard-happy-path.spec.ts` (testid rename);
  `docs/tech-debt.md` (new entry — version-reality limitation).
- **Touched — deliberately NOT touched:** `apps/api` (zero diff — both fields already shipped on
  `CreatorResource`); `packages/api-client` (zero diff — `ContractTermsResource`,
  `has_signed_master_contract`, `click_through_accepted_at` were already typed); no migration.
- **Gates:** `apps/main` Vitest — **178 files / 1742 tests, all passing** (full board, re-run after
  the final prop/emit-name fixes below). `vue-tsc` clean. ESLint **0 errors** (1 pre-existing-class
  warning, `vue/no-v-html`, on the relocated — not new — terms region; documented in the component's
  own trust-boundary docblock). Prettier clean (2 files needed `--write`, applied, re-verified
  clean + re-green). `LangParityTest` — 3/3 green, all 24 locales. **No Playwright run this
  session** — this sandbox has neither Docker nor a reachable Postgres (the same gap AH-091 named);
  CI runs the full board on push, which is the actual verification, cited once Pedram triggers the
  push. Mid-build correction, named rather than silently fixed: the first `defineProps`/`defineEmits`
  pass used `ariaLabel`/`'reached-end'`, which `vue-tsc` rejected on kebab-case template usage
  across `.vue` file boundaries (a real cross-file typing gap, not a false positive) — resolved by
  renaming to a single-word prop (`label`) and a camelCase emit (`reachedEnd`), which also cleared
  the `vue/attribute-hyphenation` warnings that would otherwise have appeared.
- **Break-revert (the one load-bearing condition this batch introduces):** mutated
  `CreatorMasterAgreementSection.vue`'s `isAccepted` gate to `() => true` — the two hidden-state
  tests (`CreatorMasterAgreementSection.spec.ts` and `CreatorProfilePage.spec.ts`'s
  "is absent when the creator has no acceptance on record") went red, exactly and only those two,
  with the expected `false`→`true` diff. Reverted; both specs re-green (16/16 across the two files).
- **Process rule born here:** this batch landed on a clean deploy state (production current
  through AH-097, no open `PENDING` entry) and was the first fast batch to notice that nothing in
  `WORKING-PROCESS.md` actually required opening one before push — the deploy-log `PENDING` entry
  only got written because it was asked for explicitly, not because the process demanded it. Gap
  closed same-session: `WORKING-PROCESS.md` §2 (Mode B) now codifies "every batch's docs pass
  updates `deploy-log.md` — stack onto the open `PENDING` entry if one exists, else open one —
  before the push," standing alongside the CI-green rule (§5.41).
- **Ref:** this entry; `docs/tech-debt.md` (new "No versioned retrieval…" entry).

---

### AH-097 · Campaign description on the creator assignment detail

- **Status:** Landed. Fast batch (direct-iteration) — no kickoff, no standalone review file;
  this entry is the record.
- **Date:** 2026-09-01.
- **Why:** Eyes-on report — an invited/assigned creator opening their assignment detail page
  could read only the agency's per-assignment `offer_description` ("what we expect"), never the
  campaign's own `description`. The gap was already named by the AH-032 tech-debt entry
  ("Campaign brief/description is invisible to creators…"): agencies can write the campaign
  description; creators had no surface to read it on the one page that matters most — the
  assignment they're actually working.
- **Fix:** `CreatorAssignmentDraftController::show()` (the inline payload that backs
  `GET /api/v1/creators/me/assignments/{assignment}` — there is no dedicated
  `CreatorAssignmentResource` PHP class for this endpoint; the payload is built directly in the
  controller) now eager-loads `campaign.description` and adds it to the `campaign` sub-object.
  Additive only — every existing key on that sub-object is untouched.
  `CreatorAssignmentDetailPage.vue` renders it via `<RichBrief>` (the AH-081 component — sanitizer,
  disposition, pre-wrap lesson already applied) under a new "About this campaign" heading, placed
  above the agency's own `offer_description` block. Absent when the campaign has no description
  set — the whole `<section>` is conditional on the value, never an empty card.
- **Exposure check (the AH-088 fork question):** confirmed no other audience shares this payload.
  `CreatorAssignmentDraftController::show()` is creator-only; the agency-facing rows come from a
  wholly separate class (`CampaignAssignmentResource`) and a separate inline payload
  (`CampaignAssignmentReviewController::show()`) — adding `description` here forks nothing. Separately,
  the field is **not new exposure**: `CreatorJobDetailResource` already serves `campaign.description`
  to every ROSTERED creator on the Jobs Board detail door (`CreatorJobDetailTest.php` pins it in the
  happy-path keyset). An assignee reading it on the assignment detail is a strict subset of that
  existing audience — an assignee is necessarily a rostered creator, and specifically this
  campaign's own invitee.
- **The exact-keyset pin (deliberately created, not just updated):** no exact-keyset test existed
  on this endpoint's `campaign` sub-object before this batch — unlike the Jobs Board detail's
  `DETAIL_KEYS` pin, the assignment show payload had never been keyset-pinned. This batch adds the
  first one (`emits EXACTLY the campaign sub-keyset on show, including the new description`), so
  the next field added to this sub-object is a deliberate, reviewed keyset change, not a silent
  drift.
- **List endpoint deliberately untouched:** the flat `GET /creators/me/assignments` list
  (`CreatorAssignmentController::toRow()`, a separate inline payload) does NOT gain `description` —
  out of scope, matching the existing `attachments`-field fence from AH-092 (some fields are
  detail-only by design; the list stays a lightweight row).
- **Specs:** backend — the new exact-keyset test, plus a value test (description renders) and a
  null-safety test (key present, value `null`, never omitted, when the campaign has none set).
  Frontend — three new Vitest cases: renders through `RichBrief` and sits above the offer
  description in document order; block absent when `campaign.description` is `null`; block absent
  when `campaign` itself is `null`. E2E: no existing Playwright spec asserts a full block/section
  inventory on the assignment detail page (only specific testids for state-dependent forms), so
  none needed flipping; the one E2E spec that renders this page
  (`hand-off-at-approval-lifecycle.spec.ts`) still passes unchanged.
- **i18n:** one new heading key, `creator.ui.assignments.detail.about` ("About this campaign"),
  added to all 24 locales with real per-locale copy including the flaky-10
  (`bg, el, et, fi, ga, hu, lt, lv, mt, ro`) — mirrored off the already-hand-translated
  `creator.ui.jobs.detail.about` ("About this job") pattern per locale (swapping the noun, not a
  fresh MT pass), since that key was itself real MT, not the mechanical/pluralised strings seen
  elsewhere in some locale files. `LangParityTest` green across all three specs (file-set parity,
  key-set parity, placeholder parity).
- **Tech debt closed (partially):** the "creators can't read `description`" half of the AH-032
  entry in `tech-debt.md` is now CLOSED (update note added, dated 2026-09-01). The entry's other
  half — the brief-write forward-guard (merge-not-rebuild discipline for any future brief editor)
  — remains open; no brief editor exists yet, so that half was never in this batch's scope.
- **Touched:** `apps/api/app/Modules/Creators/Http/Controllers/CreatorAssignmentDraftController.php`
  (eager-load + payload); `apps/api/tests/Feature/Modules/Creators/CreatorAssignmentDraftTest.php`
  (+3 tests); `packages/api-client/src/types/campaign.ts`
  (`CreatorAssignmentDetailResource.attributes.campaign.description`);
  `apps/main/src/modules/creators/pages/CreatorAssignmentDetailPage.vue` (render block + style);
  `apps/main/src/modules/creators/pages/CreatorAssignmentDetailPage.spec.ts` (+3 tests, +1 fixture
  field); `apps/main/src/core/i18n/locales/*/creator.json` (×24, one key each);
  `docs/tech-debt.md` (partial closure note).
- **Gates:** `apps/main` Vitest — **176 files / 1732 tests**, 2 pre-existing unrelated flakes in
  `Step2ProfileBasicsPage.spec.ts` (timeout under full-suite load; both green in isolation, 21/21)
  — no failure traces to this change. `vue-tsc` clean; ESLint 0 new errors on every touched file.
  `apps/api` Pest — the **local run was scoped to `--filter=Creator`** (1111 tests / 3776
  assertions, all passing) for fast iteration; **CI ran the full backend board** (Pint +
  Larastan + Pest, unscoped) on the pushed commit and is the actual gate per §5.41 — see the push
  entry below for the run URL. PHPStan 0 errors on the touched controller; Pint clean on both
  touched PHP files. `LangParityTest` — 3/3 green. Playwright — `hand-off-at-approval-lifecycle.spec.ts`
  (the one spec that renders this page) — **1/1 passing**, live against the real Laravel dev
  server + Postgres.
- **Pushed:** commit `7abd52c4`, CI green at the tip (run
  <https://github.com/pedram-kh/Engine/actions/runs/33510200711>) — full backend board (Pint +
  Larastan + Pest, unscoped) + frontend board (lint + typecheck + unit), both green.
- **Ref:** this entry; `docs/tech-debt.md` (AH-032 entry, partial-closure update note);
  `docs/runbooks/deploy-log.md` (new PENDING entry, AH-097).

---

### AH-096 · Roster age filter wiring gap + class sweep (fold on AH-088)

- **Status:** Landed. Fast batch (direct-iteration) — no kickoff, no standalone review file; this
  entry + a dated addendum on [`creator-dob-age-review.md`](creator-dob-age-review.md) (the
  AH-046 post-close pattern, inserted between its §5 and §6) are the record, since the sweep
  found only the one gap.
- **Date:** 2026-08-30.
- **Why:** Eyes-on report — the age filter on the agency roster (`/roster`, seeded by AH-088) did
  nothing: `age_min=4`/`age_max=7` still showed an 8-year-old creator in the table.
- **Root cause:** `CreatorRosterPage.vue` correctly set `params.age_min`/`params.age_max` on the
  object it passed to `roster.api.ts::list()` — but the wrapper's `URLSearchParams` builder never
  read either key. The two filter values were dropped silently between the page and the HTTP
  request; `AgencyCreatorController` / `FiltersCreatorColumns::applyAgeFilters()` (both exactly as
  AH-088 designed them) never received them, so the endpoint ran unfiltered. Nothing wrong on the
  wire OR in the backend — a page-passes-param, wrapper-drops-it-silently bug, entirely in
  `roster.api.ts`.
- **Why nothing caught it:** `CreatorRosterPage.spec.ts` mocks `roster.api.ts` wholesale and
  asserts the PAGE called `rosterApi.list()` with the right params object — true, and it proves
  nothing about what actually left the browser. **The mock-boundary lesson:** a page spec that
  asserts params into a mocked wrapper only proves the page's own logic; it cannot see a wrapper
  that drops a param before the request is built, because the wrapper never runs for real.
- **Fix:** `roster.api.ts::list()` now threads `age_min`/`age_max` into the query string,
  independently (matching AH-088's own D7 semantics — `age_min` alone is a real query, unlike the
  availability window's both-or-neither pairing already in the same method).
- **The class sweep (the important half):** audited every `*Params`-typed list wrapper in both
  SPAs by hand for the same page-passes-wrapper-drops shape — every field on the type checked
  against what the wrapper's query-string builder actually reads.

  | Wrapper (`*.api.ts`)                           | Params type                     | Fields accepted                                                                            | Fields serialized                         | Gap                                                                                                                 |
  | ---------------------------------------------- | ------------------------------- | ------------------------------------------------------------------------------------------ | ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
  | `roster` `list()`                              | `RosterListParams`              | status, country, language, category, q, available_from/to, **age_min/max**, page, per_page | all _except_ age_min/age_max (before fix) | **YES — the reported bug**                                                                                          |
  | `discover` `list()`                            | `DiscoveryListParams`           | country, language, category, q, page, per_page                                             | all                                       | No — type itself has no age_min/age_max field (AH-088 D7/Q1: API accepts them, deliberately no UI/type surface yet) |
  | `files` `list()`                               | `AgencyFileListParams`          | page, per_page                                                                             | all                                       | No                                                                                                                  |
  | `campaigns` `list()`                           | `CampaignListParams`            | brand, status, starts_from/to, page, per_page                                              | all                                       | No                                                                                                                  |
  | `campaigns` `listDrafts()`                     | `CampaignDraftListParams`       | review_status, page, per_page                                                              | all                                       | No                                                                                                                  |
  | `campaigns` `listApplications()`               | `CampaignApplicationListParams` | status, page, per_page                                                                     | all                                       | No                                                                                                                  |
  | `availability` (creator-self) `list()`         | `AvailabilityListParams`        | from, to (both required)                                                                   | all                                       | No                                                                                                                  |
  | `agencyAvailability` `list()`                  | `AgencyAvailabilityListParams`  | from, to (both required)                                                                   | all                                       | No                                                                                                                  |
  | `invitations` `list()`                         | `InvitationHistoryParams`       | page, per_page, status, sort, order                                                        | all                                       | No                                                                                                                  |
  | `notifications` `list()`                       | `NotificationListParams`        | page, perPage                                                                              | all                                       | No                                                                                                                  |
  | `talentPools` `list()`                         | `TalentPoolListParams`          | page, per_page, status                                                                     | all                                       | No                                                                                                                  |
  | `talentPools` `members()`                      | (inline `{ page, per_page }`)   | page, per_page                                                                             | all                                       | No                                                                                                                  |
  | `members` (agency) `list()`                    | `MemberListParams`              | page, per_page, role, search, sort, order                                                  | all (via `buildQuery()` helper)           | No                                                                                                                  |
  | `creators/jobs` `list()`                       | `CreatorJobListParams`          | page, perPage                                                                              | all                                       | No                                                                                                                  |
  | `brands` `list()`                              | `BrandListParams`               | page, per_page, status                                                                     | all                                       | No                                                                                                                  |
  | admin `audit` `list()`                         | `AdminAuditLogParams`           | action, actor_id, agency_id, subject_ulid, date_from/to, per_page, cursor                  | all                                       | No                                                                                                                  |
  | admin `creators` `list()`                      | `AdminCreatorListParams`        | status, kyc_status, connected, page, per_page                                              | all                                       | No                                                                                                                  |
  | admin `creators` `assignments()`/`auditLogs()` | `AdminCreatorHistoryParams`     | page, per_page                                                                             | all                                       | No                                                                                                                  |
  | admin `impersonation` `sessions()`             | `ImpersonationLogParams`        | status, q, date_from/to, per_page, cursor                                                  | all                                       | No                                                                                                                  |
  | admin `agencies` `list()`                      | `AdminAgencyListParams`         | status, search, page, per_page                                                             | all                                       | No                                                                                                                  |
  | admin `agencies` `members()`                   | `AdminAgencyMemberListParams`   | role, search, sort, page, per_page                                                         | all                                       | No                                                                                                                  |

  **Result: only the roster gap.** Discover's API-side age acceptance is confirmed intentional and
  unchanged (AH-088's own D7/Q1 ruling — no frontend type/UI surface exists to drop a param from,
  so there is nothing to fix there; if discover ever grows the UI, `DiscoveryListParams` gains the
  fields and the new structural test below immediately holds it to the same bar). Per the standing
  docs ruling, a single-gap sweep folds as a dated addendum rather than standing alone.

- **The pin, both layers:**
  1. **Wrapper-level regression** (`roster.api.spec.ts`, +4 tests): asserts the REAL query string
     built by `URLSearchParams` — `age_min=4&age_max=7`, each bound independent, composing
     correctly alongside the other filters — not merely a mocked call argument.
  2. **Structural class-killer** (new `api-wrapper-params-serialized.spec.ts`, both SPAs):
     source-inspection architecture test in the `i18n-used-keys-resolve.spec.ts` tradition. Harvests
     every `export interface *Params { ... }` (shared `@catalyst/api-client` types + each
     wrapper's local declarations), finds every `params: SomeParams` method signature in every
     `*.api.ts` file, isolates that method's own body (following a same-file delegate call, e.g.
     `members.api.ts`'s `buildQuery(params)`, to the helper that actually builds the query), and
     fails if any declared field is never referenced as `params.<field>` inside it. **Verified as a
     genuine class-killer**, not just a plausible one: reverting the roster fix and re-running reds
     with the exact message `RosterListParams (roster.api.ts): missing age_min, age_max` — the
     precise shape of the original bug, caught mechanically. Both SPA copies pass clean today,
     confirming the sweep table above by construction rather than only by hand-audit.
  3. **Playwright E2E** (`roster-search-and-affordances.spec.ts`, +1 test): seeds two real creators
     at different ages via an extended test-helper (`CreateRosterCreatorsController` now accepts
     `date_of_birth`), sets the age filter through the real inputs, and asserts the table narrows
     to the in-range creator and excludes both the out-of-range creator and two no-DOB creators
     (the backend's "unknown age can't satisfy a range" rule, already pinned server-side) — then
     clears both bounds and asserts the full roster returns. This is the first real-browser exercise
     of the age filter; previously it had none.
- **E2E question answered:** the roster leg (`roster-search-and-affordances.spec.ts`) did NOT
  exercise the age filter at all before this pass — it covered search + the disabled metrics
  affordances + the availability range only. It does now (item 3 above), seeded with real
  birthdays and asserting a real narrowed row set, not just "no error."
- **Touched:** `apps/main/src/modules/roster/api/roster.api.ts` (the fix);
  `apps/main/src/modules/roster/api/roster.api.spec.ts` (+4 tests);
  `apps/main/tests/unit/architecture/api-wrapper-params-serialized.spec.ts` (new);
  `apps/admin/tests/unit/architecture/api-wrapper-params-serialized.spec.ts` (new);
  `apps/main/playwright/specs/roster-search-and-affordances.spec.ts` (+1 test);
  `apps/main/playwright/fixtures/test-helpers.ts` (`SeedRosterCreatorInput.dateOfBirth`);
  `apps/main/playwright/helpers/selectors.ts` (+2 selectors, `roster-age-min`/`roster-age-max`);
  `apps/api/app/TestHelpers/Http/Controllers/CreateRosterCreatorsController.php`
  (+`date_of_birth`, test-helper-gated, no production surface).
- **Gates:** `apps/main` Vitest — **176 files / 1729 tests, all passing** (net +1 file / +6 tests:
  +4 wrapper-level, +2 architecture sanity checks). `apps/admin` Vitest — **58 files / 488 tests,
  all passing** (net +1 file / +2 tests). `vue-tsc` clean on both SPAs; ESLint 0 new errors on
  every touched file. PHPStan 0 errors on the touched controller; Pint clean. Playwright
  `roster-search-and-affordances.spec.ts` — **2/2 passing**, run live against the real Laravel
  dev server + Postgres, including the new age-filter leg.
- **Decisions:** single-gap sweep folds as an addendum, not a standalone review, per the standing
  docs ruling — the class-killer test and the sweep table live in this entry either way, so the
  audit trail is the same regardless of which file carries it. The structural test's one named
  limitation (an inline, unnamed params type — e.g. `talentPools.members()`'s
  `{ page, per_page }` — isn't harvested, since there's no interface to check it against) is
  accepted rather than worked around: no filter-bearing wrapper uses that shape today, and if one
  ever does, the gap is visible in a future sweep, not silently unguarded forever.
- **Ref:** dated addendum on [`creator-dob-age-review.md`](creator-dob-age-review.md) (2026-08-30,
  AH-096, AH-046 pattern, between its §5 and §6).

---

### AH-095 · Invite-acceptance creates the account

- **Status:** Landed — push HELD (per Pedram's explicit instruction). Full loop: kickoff with
  locked decisions D1–D6 → plan-pause (six ratified decisions) → build (S1–S9) → this entry +
  review file.
- **Date:** 2026-08-30.
- **Why:** an agency-invite recipient with no existing account had to detour through the generic
  creator sign-up funnel, verify by email, sign in, then re-click the original invite link to
  finally accept it — the wrong funnel (agency-typed, not creator-typed) and a broken first
  impression for a brand-new agency team member (found in Pedram's eyes-on).
- **What:** the invitation-accept page now branches on whether an account already exists for the
  invited email. Existing-account invitees see the byte-identical pre-AH-095 sign-in-then-accept
  path — untouched bytes, proven by an unmodified E2E leg still green. Stranger invitees (no
  account) see a new set-password form (first/last name, password + confirmation; email renders
  read-only from the invitation, never editable) on a new unauthenticated endpoint,
  `POST /agencies/{agency}/invitations/create-account`. One submit = one `DB::transaction()`:
  create the user (agency-typed, `email_verified_at = now()` — the invite token is the proof of
  address control), activate the membership at the invite's role, consume the token, establish
  the session, and land on the agency dashboard — all four writes roll back together on any
  failure (proved with a forced mid-transaction failure → zero rows anywhere, not just documented
  as an intent).
- **The structural safeguard the review leads with:** the new Form Request has no `email` field in
  its validation rules at all — not a disabled input, not a server override of a submitted value,
  an absence. The created account's email can only ever be `$invitation->email`; there is no code
  path for a client-submitted address to reach the write. Pinned at both the backend (a test that
  POSTs an `email` key anyway and asserts it has zero effect) and the frontend (the field's
  `readonly` attribute + no second editable email input existing on the card at all).
- **The collision race:** the window between page-load and submit, in which an account could be
  created for the invited email by some other path. Two-layer guard: a cheap controller pre-check
  before any transaction opens, plus a service-level re-check inside the transaction backed by a
  catch on the `users.email` unique-index violation for the genuinely-concurrent case. Both funnel
  into one `InvitationAccountExistsException` → a 409 `invitation.account_exists` the SPA treats
  identically to the preview endpoint's `account_exists: true`: re-branch to the sign-in state with
  a clear message, never a 500 or a dead end.
- **Dropped from scope, named not absorbed:** the kickoff's D3 asked for an "invite-revoked" guard
  to join the enumeration. The read pass at plan-pause found no revocation feature exists anywhere
  in the codebase — no `revoked_at` column, no endpoint, no SPA affordance — so there was nothing
  to guard against. Recorded as a new `tech-debt.md` entry ("No agency-invitation revocation path
  exists") rather than silently dropped or quietly built as an unplanned addition.
- **E2E — a fix, not just an extension (per the kickoff's D6):** `invitations.spec.ts`'s
  `'unauthenticated invitee sees sign-in prompt on accept page'` seeded a brand-new,
  never-signed-up email — exactly the precondition that now renders the NEW set-password form, not
  a sign-in prompt. Its assertion became wrong the moment this feature shipped, not merely
  incomplete; renamed and rewritten as the full stranger-path leg (seeded invite → unauthenticated
  page-load → set-password form → submit → success → the page's own redirect lands the invitee
  signed-in on the real agency dashboard). Two new legs added alongside it: the existing-account
  case correctly isolated with the right precondition this time (signs up first, invites second),
  and the collision race triggered for real (a second, independent sign-up call while the stale
  form sits on screen, then submits into the 409).
- **Touched:** **Backend** — `AuditAction` (new `InvitationAcceptedWithNewAccount` case);
  `InvitationPreviewController` (+`invited_email`, +`account_exists`); `InvitationController` (new
  `createAccount()` action); `AgencyInvitationService` (new `acceptWithNewAccount()`,
  `AuthFactory` injected; the existing `accept()` untouched); new
  `InvitationAccountExistsException`; new `CreateAccountAndAcceptInvitationRequest` (no `email`
  field, by design); one new unauthenticated `throttle:auth-ip` route. **Shared** —
  `packages/api-client`'s `InvitationPreview` (+2 fields) + new
  `CreateAccountAndAcceptInvitationPayload`. **Frontend** — `invitations.api.ts` (`createAccount()`);
  `AcceptInvitationPage.vue` (new `'no-account'` state + set-password form + handler; the existing
  `pending`/`acceptInvitation()` path is byte-identical); 48 locale files (24 × `app.json` +
  `auth.json`) — 5 new keys + 1 new key, and the now-unreachable `noAccount`/`signUp` sign-up-link
  keys removed. **Tests** — two new Pest files (20 tests net-new: 11 + 9) plus the
  `AuditActionEnumTest` catalogue extension; one new Vitest file (17 tests net-new). **E2E** —
  `invitations.spec.ts` (one leg fixed/repurposed, two net-new — 5 → 7 tests); 9 new + 1 removed
  Playwright selector.
- **Gates:** backend Pest full suite — 2910 tests, 11138 assertions, 0 failures (the "2905
  deprecated" label is a PHP 8.5 environmental `PDO::MYSQL_ATTR_SSL_CA` deprecation notice firing
  suite-wide on this machine, not a regression — same class already named out-of-scope in the
  AH-093/AH-094 sessions); PHPStan 0 errors (3 found + fixed during the pass, all in the new test
  file). `apps/main` Vitest full suite — **175 files / 1723 tests, all passing** (net +1 file /
  +17 tests, exactly the new spec file). ESLint 0 new errors; `vue-tsc` clean; both i18n
  architecture tripwires green. Playwright full `apps/main` suite — **31/31 passing**
  (`invitations.spec.ts` 7/7, `invitations-error-paths.spec.ts` 2/2 regression-checked).
- **Decisions:** preview disclosure of `invited_email`/`account_exists` confirmed — the 64-char
  token is already the capability, so a token holder learns nothing new that attempting the flow
  wouldn't also reveal. Revoke guard dropped (a) — named as a tech-debt follow-up. Audit uses a
  dedicated enum case (`InvitationAcceptedWithNewAccount`), not a payload flag, so the row is
  independently queryable. Rate limiting is `auth-ip` only (a) — the token is unbruteforceable and
  single-use by construction; a second, email-keyed limiter's main real-world effect would be
  locking out the legitimate invitee. Risk re-derived to LOW on the strength of the email field's
  structural absence from the request schema.
- **Ref:** [`invite-acceptance-creates-account-review.md`](invite-acceptance-creates-account-review.md)
  (the full D1–D6 mapping, the email-immutability + rollback + collision-race proofs, the complete
  gate board, and the deploy obligations) · opens one new `tech-debt.md` entry (invitation
  revocation) · adds one new `security/tenancy.md` allowlist row for the new route (and names, but
  does not fix, a pre-existing allowlist gap on the sibling `accept`/`preview` routes it found
  along the way).

---

### AH-094 · i18n used-key coverage tripwire (both SPAs)

- **Status:** Landed. Fast batch (direct-iteration) — no kickoff, no review file; this entry is the
  record.
- **Date:** 2026-08-29
- **Why:** Eyes-on report — the admin SPA's Agency Members card (AH-087 surface) was seen rendering
  raw dotted i18n keys instead of copy (heading, boundary note, filters, role/status/MFA labels).
  Investigation found the keys correctly present in all 24 `apps/admin` locale files and the loader
  wiring intact, then reproduced the symptom against nothing: a scripted live-browser session (fresh
  admin account, real sign-in + TOTP, the running dev server, current DB) rendered the Members card
  perfectly in `en` — every string resolved, zero raw keys. The likely cause is a stale browser
  tab / interrupted Vite HMR socket from one of that session's several dev-server restarts, not a
  code defect; not independently reproducible, so nothing to fix there. But the investigation surfaced
  a real, separate gap in what the test suite actually checks — see What.
- **What — the gap `i18n-locale-parity.spec.ts` (both SPAs' "LangParityTest") cannot catch:** that
  spec diffs each **non-`en`** locale against `en` (missing/extra keys, `{named}`-placeholder drift,
  plural-form-count drift). It structurally cannot catch a key that is missing from **every** bundle,
  including `en` itself — a typo'd path, a renamed namespace, a stale copy-pasted prefix — because
  there is nothing to diff against; the spec stays green while the affected component renders a raw
  key at runtime, exactly the reported symptom. `i18n-auth-codes.spec.ts` / `i18n-creator-codes.spec.ts`
  are the closest existing relatives, but both harvest specific backend-code prefixes
  (`auth.*`/`rate_limit.*`, `creator.*`) from `apps/api`, not `t()` call sites in the SPAs' own source.
  Nothing previously verified "does a `t()` call in `apps/admin/src` or `apps/main/src` actually
  resolve to something in `en`."
  - **New tripwire, both SPAs:** `i18n-used-keys-resolve.spec.ts`, source-inspection tests that walk
    every non-spec `.vue`/`.ts` file, harvest every `t(...)` call, and assert each resolves against
    the SAME deep-merged `en` bundle the app boots with. Two harvested shapes: **static**
    (`t('admin.foo.bar')`, whole path a literal, resolved exactly) and **template-prefix**
    (``t(`admin.foo.${dynamic}`)``, only the literal portion before the first `${` is checked, and
    only as an existing namespace — the enum-like dynamic suffix can't be enumerated statically). A
    third shape, a fully-dynamic prefix (``t(`${variable}.title`)``), has no static portion to check
    and is deliberately skipped — today that's exactly `MemberMfaActionDialog.vue`'s three `copyKey`
    lookups in admin; none exist in main.
  - **Admin:** 393 static + 21 prefix calls harvested, **0 missing**.
  - **Main:** 1,348 static + 67 prefix calls harvested, **0 missing**.
  - Confirms, by construction, that the reported symptom is not a current, live gap in either SPA's
    `en` bundle — both harvests are already green.
- **Sibling-gap disposition:** the kickoff for this batch flagged that `apps/main` had no equivalent
  spec — same class of gap, larger surface (3.4× the call sites). Ported the admin harvester verbatim
  (only the source root / locale root / merge strategy differ — main's `core/i18n/index.ts` merges its
  seven namespace files with a shallow spread since none collide on a shared top-level key, unlike
  admin's `admin.*`-sharing Sprint-13 modules; the new spec's own deep-merge is a strict superset-safe
  choice either way). Came in well under the hour budget; landed in this same commit rather than as a
  named follow-up.
- **Touched:** `apps/admin/tests/unit/architecture/i18n-used-keys-resolve.spec.ts` (new),
  `apps/main/tests/unit/architecture/i18n-used-keys-resolve.spec.ts` (new).
- **Gates:** admin Vitest full suite — 57 files / 486 tests, all passing (net +3). Main Vitest full
  suite — 174 files / 1,706 tests, all passing (net +3). ESLint clean on both new files.
- **Decisions:** no attempt to statically resolve the fully-dynamic `${variable}.prefix` shape
  (admin's `copyKey` lookups) — tracing the variable's possible values back to a finite set would
  turn a source-inspection test into a partial type-checker; if that shape ever needs static coverage,
  thread the specific mapping through the test rather than approximating it generally.
- **Ref:** this entry is the record (fast batch, no inventory/plan/review file).

---

### AH-093 · Hide campaign duration on creator-facing surfaces (render-only)

- **Status:** Landed. Fast batch (direct-iteration) — no kickoff, no review file; this entry is the
  record. Single commit, push HELD per Pedram's explicit instruction.
- **Date:** 2026-08-28
- **Why:** Pedram wants the campaign duration invisible to creators on the Jobs Board (his
  screenshots showed "Duration: 1 week" on both the card and the detail page) — a presentation
  preference, not a data or policy change. Explicitly render-only: no schema, API/resource,
  validation, or i18n-key change; the agency side (the listing form, which still requires the
  field) is untouched everywhere.
- **What:** removed the `<span v-if="job.attributes.listing_duration">` block from both creator
  templates. The `job__meta` / `job-detail__meta` row reflows cleanly with fee + applicants intact
  (no gap, no changed spacing — the removed span was a sibling, not a grid cell). The
  `creator.ui.jobs.duration` i18n key stays defined in all 24 locales (still legitimate — the key
  itself isn't the field, and Pedram's instruction was explicit that no i18n key gets deleted); the
  `listing_duration` attribute keeps flowing byte-identical through `CreatorJobCardResource` /
  `CreatorJobDetailResource` and the jobs-board listing form's floor-field requirement
  (`listingFloor.ts` / `ValidatesJobsBoardListing`) is untouched.
- **Production posture — a UI-layer hide, not a data suppression, by deliberate choice.**
  `listing_duration` still sits in the `campaigns` table, still comes back byte-identical in both
  creator JSON responses, still gates the agency's own listing form (the floor-field requirement),
  and its i18n key is still in every locale bundle. Nothing about this change stops a creator who
  opens the browser's network tab or Vue devtools from seeing the raw value on the wire — this hide
  is scoped to the Vue template render only, exactly as Pedram's brief specified ("nothing is
  deleted… a render-only hide"), and that residual dev-tools visibility is the accepted, named
  trade-off of that scope, not an oversight.
- **Surface sweep (path:line, pre-change):** exactly two creator-facing renders of the duration
  field exist in the codebase — both now removed.
  1. `apps/main/src/modules/creators/pages/CreatorJobsPage.vue:171-173` — the Jobs Board card.
  2. `apps/main/src/modules/creators/pages/CreatorJobDetailPage.vue:231-233` — the Jobs Board detail
     page.

  No third surface exists: `CreatorAssignmentDetailPage.vue`'s only "duration" hit
  (`duration_seconds`) is unrelated uploaded-media metadata, not the campaign's `listing_duration`;
  neither `CreatorAssignmentsPage.vue` nor `CreatorDashboardPage.vue` renders the field at all;
  there is no separate invitation/offer view in this codebase (the Jobs Board apply flow and the
  assignment pages are the whole of the creator campaign-facing surface). The only other
  `listing_duration` render site, `CampaignDetailPage.vue:328`, is agency-side and out of scope by
  Pedram's explicit instruction.

- **False-coverage note.** Before this batch, `CreatorJobsPage.spec.ts` carried a test literally
  titled `'renders a card with the brand subset, fee, duration and applicant count'` whose body
  never actually asserted the duration text — there was never a `data-testid` on the duration span
  to select, so the fee/applicant/brand assertions ran and passed while "duration" sat in the title
  unchecked. `CreatorJobDetailPage.spec.ts` had the same gap with no title even claiming it. In both
  files, this batch's two new tests (below) are the **first real pins** on the duration's rendering
  behavior — asserting its absence, since that's now the only true thing to assert.
- **Flipped specs (assertion inverts, nothing deleted):**
  1. `CreatorJobsPage.spec.ts` — the stale-titled test retitled to `'renders a card with the brand
subset, fee and applicant count, but not the duration'` (fee/applicant/brand assertions unchanged).
     New sibling test `'does not render the campaign duration on the card (AH-093, render-only
hide)'` added, asserting the card's full text contains neither the fixture's `'4 weeks'` value nor
     the `creator.ui.jobs.duration` i18n string.
  2. `CreatorJobDetailPage.spec.ts` — no pre-existing test title even claimed the duration, so
     nothing to retitle. New test `'does not render the campaign duration on the detail page
(AH-093, render-only hide)'` added, same two-part assertion.
  - **E2E:** `creator-jobs-board.spec.ts` (the c3 leg) seeds `listingDuration: '4 weeks'` via
    `seedListedJob` but never asserted on the duration text either — checked line by line, no
    `toContainText`/`toHaveText` touches it. Per Pedram's own "if yes, flip" framing, nothing
    qualified to flip; the leg was re-run in full after the template change and both cases still
    pass (fee + applicant-count assertions unaffected by the row's reflow).
- **Touched:** `CreatorJobsPage.vue`, `CreatorJobDetailPage.vue` (both `-3` lines, template-only);
  `CreatorJobsPage.spec.ts`, `CreatorJobDetailPage.spec.ts` (one retitle + one new test each).
- **Gates:** `apps/main` Vitest full suite — **173 files / 1703 tests, all passing** (net +2 from
  this batch). ESLint 0 new errors on the four touched files. `vue-tsc` clean. Playwright
  `creator-jobs-board.spec.ts` — 2/2 passing, run in isolation against a real API.
- **Decisions:** no `data-testid` added to a duration element that no longer exists — the two new
  unit assertions check rendered text directly instead, since adding a testid purely to prove an
  absence would be scope creep on a render-only hide.
- **Ref:** this entry is the record (fast batch, no inventory/plan/review file).

---

### AH-092 · Campaign attachments from the Files library, chunk B — link, visibility, creator read

- **Status:** Landed — push HELD (per Pedram's explicit instruction).
- **Date:** 2026-08-27
- **Why:** AH-091 gave agencies a document library but no way to put a file in front of a creator —
  a brand brief or reference PDF sitting in the library was invisible to the very people producing
  against it. Every existing per-campaign attachment path (offer attachments, assignment contracts)
  is upload-shaped, one-off, and non-reusable; a library file needed a LINK, not a new upload.
- **What:** a new `campaign_attachments` join table (`campaign_id` CASCADE, `agency_file_id`
  RESTRICT, `visible_to_creators` boolean default `false`, `attached_by_user_id`, no ulid, no
  soft-deletes — the `talent_pool_creators` shape, addressed by the FILE's own ulid nested under its
  campaign). Agencies get an Attachments tab (placed after Overview) on the campaign detail page: a
  multi-select attach picker reusing the library's new `?for=select` unpaginated thin projection (the
  `BrandOptionResource` precedent), a per-row visibility toggle, and hard-delete detach. AH-091's
  `hasAttachments()` stub (chunk A's vacuous `return false`) becomes a real query, turning the
  library delete route's 409 `agency_file.attached` guard into a genuinely reachable outcome for the
  first time. Creators read attachments through a single shared scope,
  `CampaignAttachment::scopeCreatorVisible()` (flag ON AND a live file), composed independently at
  TWO doors — assignment-detail (ownership-gated) and Jobs Board job-detail
  (`JobsBoardVisibility`-gated) — through one narrow, byte-identical presenter,
  `CreatorCampaignAttachmentResource` (`filename`, `mime_type`, `size_bytes`, a freshly-signed
  `url` — never `storage_key`, never `visible_to_creators`, never `attached_by`). Deliberately absent
  from the Jobs Board card list, the flat assignments list, and apply responses — enforced
  structurally (the shared `cardAttributes()` block the card and detail resources both extend never
  gained the key) rather than by convention alone.
- **The one thing this session's own docs pass caught and fixed, not merely documented:** the
  plan-pause's Q1 ruling assumed a race between a concurrent attach and a library-file soft-delete
  would leave, at worst, a display inconsistency on the agency's own attachment list. A model-layer
  probe against a real database (soft-delete a file behind a live attachment row, then read
  `$attachment->agencyFile`) confirmed the CREATOR side is correctly invisible in that state, but
  disproved the AGENCY side's claim — `CampaignAttachmentController::index()` would have
  dereferenced a null file and 500'd the whole list. Fixed in the same session, before it shipped:
  `index()` now filters out any attachment whose file resolved to `null`, with a dedicated regression
  test reproducing the dangling row by bypassing the guard at the model layer (the same technique the
  plan sanctioned for the creator-side scope test). `tech-debt.md`'s AH-092 entry carries the
  corrected framing, not the original milder claim.
- **Touched:** **Backend** — `CampaignAttachment` model + factory + migration; `AgencyFile::hasAttachments()`
  wired to a real query + `campaignAttachments()` relation; `CampaignAttachmentController` (index,
  store, update, destroy) + two form requests + `CampaignAttachmentResource` +
  `CreatorCampaignAttachmentResource`; `AgencyFileController::index()`'s new `?for=select` branch +
  `AgencyFileOptionResource`; `CreatorAssignmentDraftController` and `CreatorJobBoardController` both
  eager-load the pre-filtered relation into their existing detail resources; three new `AuditAction`
  cases (`campaign_attachment.added`/`visibility_changed`/`removed`). **Frontend** —
  `apps/main/src/modules/campaigns/components/{AttachFilesDialog,AttachmentsTab}.vue` + the
  `CampaignDetailPage` tab wiring; `apps/main/src/modules/creators/components/CreatorAttachmentsBlock.vue`
  shared across `CreatorAssignmentDetailPage` and `CreatorJobDetailPage`; `formatFileSize` extracted
  to `@catalyst/api-client`; new agency + creator DTOs and api-client wrapper methods; i18n ×24 for
  both `app.campaigns.attachments.*` and `creator.ui.attachments.title`. **Tests** — four new Pest
  files (38 tests net-new) plus the `AuditActionEnumTest` catalogue extension, and three new Vitest
  files (19 tests net-new) plus extensions to four existing spec files. **E2E** — one new
  `creator-jobs-board.spec.ts` case (render-only leg, per the plan's Q3 gate).
- **Decisions:** the agency-side resource mints the download URL directly (Q2 — the Jobs-Board-card
  volume argument for click-to-fetch doesn't apply to a campaign's own small, operator-verified
  list). The E2E download-click joins only if feasible without a missing receiver (Q3) — found
  infeasible this session (`MEDIA_DISK_DRIVER=local` forces every signed URL to `null` in Playwright),
  extending the AH-091 debt line rather than opening a new one. No multi-file bulk-attach endpoint
  (multi-select UI, one `POST` per file). No attachments on Jobs Board cards, the flat assignments
  list, or apply responses (D6). No ordering/reorder UI. No new bucket or storage prefix — reuses
  AH-091's `media` disk and the file's existing key.
- **Ref:** [`campaign-attachments-review.md`](campaign-attachments-review.md) (production posture,
  the Q1 correction, five break-revert proofs, the full gate board, and the three named pre-existing
  Playwright TOTP flakes) · plan: [`campaign-attachments-plan.md`](campaign-attachments-plan.md) ·
  inventory: [`campaign-attachments-inventory.md`](campaign-attachments-inventory.md) · opens one new
  `tech-debt.md` entry under its own AH-092 heading and extends the AH-091 entry's item 3.

---

### AH-091 · Agency Files library, chunk A — upload, list, delete

- **Status:** Landed — push HELD (per Pedram's explicit instruction).
- **Date:** 2026-08-27
- **Why:** agencies had no place to store a document (a brand brief, an internal reference PDF)
  that wasn't attached to a specific message thread, offer, or contract. Every existing upload
  path is parent-shaped — a creator, a brand, an assignment — and a standalone library row has no
  parent to hang off.
- **What:** a new `agency_files` table (ulid, agency-scoped via `BelongsToAgency`, original
  filename, unique storage key, mime type, size, a `category` enum with v1's single value
  `campaign_attachment`, nullable uploader, soft-deletes) plus `AgencyFileUploadService` — the
  sixth presigned-upload surface, built on the `AssignmentContractUploadService` template. Along
  the way, extracts the previously-triplicated 14-entry MIME allowlist into a shared
  `AttachmentMimeTypes` class (byte-identical for its three existing consumers) and adds a fourth
  constant, `NON_VIDEO`, for this chunk's own "documents, not media" subset. Delete is
  object-first (hard-delete the S3 object synchronously, then soft-delete the row); a failed
  object delete throws a new `StorageDeleteFailedException` and leaves the row fully visible
  rather than orphaning bytes behind an invisible row. Signed downloads force
  `Content-Disposition: attachment` — the second such precedent in the codebase, after
  `PortfolioItemPresenter` (the inventory's "none anywhere" claim was wrong; corrected in the
  inventory file itself). A new "Files" left-menu entry, list page (`BrandListPage`'s
  server-paginated table shape), and upload dialog (`AttachContractDialog`'s `v-file-input`
  precedent, no drag-drop) round out the SPA surface. `app.files.*` + `app.nav.files` landed
  across all 24 locales in the same pass.
- **Touched:** **Backend** — `AgencyFile` + factory + `AgencyFileCategory` enum;
  `AgencyFileUploadService` + `StorageDeleteFailedException`; `AttachmentMimeTypes` (new) +
  the three existing consumers (`MessageAttachmentUploadService`,
  `RelationshipMessageAttachmentUploadService`, `AssignmentOfferAttachmentUploadService`) switched
  to import it; `AgencyFileController` + `AgencyFilePolicy` + `AgencyFileResource` + routes; two
  new `AuditAction` cases (`agency_file.uploaded`, `agency_file.deleted`); one migration
  (`CREATE TABLE`, additive only). **Frontend** — `apps/main/src/modules/files/` (api, page,
  upload dialog), the `files.list` route + nav entry, `packages/api-client`'s Agency Files DTOs,
  i18n ×24. **Tests** — four new Pest files (schema/model, service, disposition, full API/security
  — 37 tests net-new) plus the `AttachmentMimeTypes` pin, and three new Vitest files (19 tests
  net-new).
- **Decisions:** all-members list/download/upload, admin + manager delete. No Playwright spec for
  the surface itself — the full existing board was intended to be re-run to confirm the new nav
  item doesn't regress anything, but this session's sandbox had no reachable Postgres/Docker to
  run it locally; CI carries this verification on push (named as a debt item, not silently
  skipped — see `tech-debt.md`). No quota (a count cap was priced and rejected — bounds nothing
  that matters, ignores orphans, needs atomicity and a tier rule that doesn't exist). Three
  inventory corrections ratified: the AV-debt surface count (four → six, the contract-PDF uploader
  omission fixed in passing), the disposition precedent (`PortfolioItemPresenter` already existed,
  contradicting "none anywhere"), and the `03-DATA-MODEL.md` §16 distinction (a shipped narrow
  library vs. the spec's unbuilt generic `files` registry, plus the `mime_type` width fix,
  `varchar(64)` → `varchar(128)`, that the wider Office MIME strings would otherwise have hit at
  runtime).
- **Ref:** [`agency-files-review.md`](agency-files-review.md) (production posture, the six
  break-revert proofs, the full gate board, and the Playwright gap named honestly) · plan:
  [`agency-files-plan.md`](agency-files-plan.md) · inventory:
  [`agency-files-inventory.md`](agency-files-inventory.md) (now carrying its own "Corrections"
  section) · extends the AH-010a AV-scanning debt entry to six surfaces · opens four new
  `tech-debt.md` entries under its own AH-091 heading.

---

### AH-090 · Platform automations — rules table + on-approval auto-connect

- **Status:** Landed — awaiting Pedram's close.
- **Date:** 2026-08-27
- **Why:** every creator approval that should end in a roster relation required a human to perform the
  connect by hand, immediately after performing the approval by hand. For an operator running the same
  pairing every time — one agency with a platform-wide arrangement — that second click carries no
  decision, only the chance of forgetting it.
- **What:** a rules table an operator writes — _when a creator is approved, connect them to this
  agency_ — and a queued job that performs the connect as `system`, through the **same service** the
  human direct-connect path calls, producing the same guard chain, the same notification, the same mail
  and the same audit verb. Two deliberate acts gate every fire: a rule must exist (the table ships
  empty) **and** `platform_automations_enabled` must be on (default OFF). The job takes IDs only and
  re-derives every condition at fire time — flag, rule existence and enablement, creator existence and
  still-approved, config well-formed, agency present and unsuspended, pair not hard-blacklisted, not
  already roster, not terminal — with **one structured log line per invocation**, fired or skipped, for
  each of eleven outcomes. The dispatch sits **after** `approve()`'s transaction commits, beside its
  existing emissions, because every queue connection sets `after_commit => false` and a worker reading
  a still-pending creator would make the feature fail closed and silently.
- **Touched:** **Backend** — `CreatorAgencyDirectConnectService` extracted from
  `AdminCreatorConnectionController` (Door 2 only) with `DirectConnectOutcome` + `DirectConnectResult`;
  `admin_automation_rules` (one `CREATE TABLE`, no existing table touched); `AdminAutomationRule` +
  factory + `AutomationEvent` / `AutomationAction`; `PlatformAutomationsEnabled` + its `FLAGS` entry;
  `RunAutomationRuleJob`; the hook in `AdminCreatorController::approve()`;
  `AdminAutomationRuleController` + four FormRequests + resource + routes; four new `AuditAction`
  cases, all reason-mandatory; `AdminAgencyController::index()`'s `?for=select` branch +
  `AgencyOptionResource`. **Frontend** — `apps/admin/src/modules/automations/` (api, page, routes), nav
  entry, `automations.json` ×24 + the `app.json` nav label ×24. **Tests** — six Pest files (one new
  service suite, one job suite, one approval-hook suite, one CRUD suite, one picker suite, plus the
  untouched-but-green refactor pin) and one Vitest spec of 14 cases.
- **Decisions:** (Q3) an automation **never** reverses a deliberate human decision — `ended` and
  `declined` pairs are skipped as `skipped:relation_terminal`, while the manual path keeps elevating
  them, because a human choosing IS the consent the elevation encodes. The asymmetry is the point, and
  the test that carries it connects the same terminal pair through the human path in the next
  assertion. (C8) one kill switch, checked at **fire** time so a mid-flight flip is honoured: per-rule
  `enabled` is configuration, and five rules must die with one flip. (D3) the suspended-agency guard
  fixes **both** callers, keyed on `suspended_at` as the SOT rather than the `is_active` mirror — this
  is the chunk's one manual-path behaviour change, live without a flag, and it removes a capability
  (connecting into an agency whose users cannot log in) rather than adding one. (D6) the picker-class
  tech debt graduates via the **conventions rule + the >25-row endpoint test + a review-checklist
  line**; the architecture-test option was priced and declined as green-by-construction, bypassed by
  the named-constant idiom, and false-positive on the two legitimate AH-066 pickers. (D7) hard delete,
  reason-gated, whole row in the audit before-snapshot; no Playwright leg — the Pest integration test
  through the real endpoint and real job carries it, and the fixture-less admin suite makes a first
  business-logic leg a deliberate future investment rather than this chunk's rider. (C4) a `name`
  column joins the schema — the audit reason string needs it, and so does any human reading the table.
  (C3) an outcome **value object** replaces the plan's "verbatim" extraction: one enum backing both the
  HTTP codes and the skip reasons kills two hand-maintained lists. (Q4) the fire's audit row carries
  `fired_by` + `automation_rule_id`, because `actor_type: system` says no human did this but not which
  rule did.
- **Carried record (not this chunk's own work, but discovered by its push):** the close-out push's CI
  run ([`33069766972`](https://github.com/pedram-kh/Engine/actions/runs/33069766972)) redded on
  Larastan, in a file this chunk never touched —
  `tests/Feature/Modules/Campaigns/CampaignAssignmentContractTest.php` called `Event::fake()` /
  `Event::assertDispatched()` bare, with no `use` import, relying on Laravel's runtime global facade
  alias to resolve `\Event` — passing at runtime everywhere (the alias is registered on every boot) and
  passing locally under Larastan too (reproduced directly against the file alone, cache cleared), but
  failing in CI's fresh container, where whatever makes Larastan's own bootstrap register that alias
  evidently didn't complete before the `Event` calls were analysed. Grepped every other
  `Event::fake`/`assertDispatched`/`assertNotDispatched` site in the codebase: this file was the only
  one missing the import. Fixed at the one site (`8241be30`), verified against a full local Pint +
  Larastan + Pest pass, and confirmed by CI going green on the very next push
  ([`33070701330`](https://github.com/pedram-kh/Engine/actions/runs/33070701330)) — including the
  tracked `admin-sign-in.spec.ts` flake reproducing on attempt #1 and clearing on Playwright's own
  retry, exactly the pattern this session's tech-debt addendum named.
- **Ref:** [`admin-automations-review.md`](admin-automations-review.md) (the production posture and its
  four already-nullable seams, the full re-check table, the break-revert pins, the named E2E gap, and
  the one deliberate divergence from the clone template) · plan:
  [`admin-automations-plan.md`](admin-automations-plan.md) · inventory:
  [`admin-automations-inventory.md`](admin-automations-inventory.md) · closes the picker-class
  `tech-debt.md` entry and extends the Playwright-flake entry with `admin-sign-in.spec.ts` as its third
  occurrence.

---

### AH-089 · Graduated floor scoring

- **Status:** Landed — awaiting Pedram's close.
- **Date:** 2026-08-27
- **Why:** AH-088 made every live creator floor-incomplete overnight (no birthday yet), which exposed
  that the floor's all-or-nothing score block is disproportionate: one missing field costs the full
  ~20 visible points regardless of which field, or how many. Pedram's ruling: the score becomes
  proportional; the gate does not change.
- **What:** `CompletenessScoreCalculator::profileEarned()`'s floor credit — `PROFILE_FLOOR_WEIGHT`
  (13, of the profile unit's 25) — is now earned as `13 × (present floor fields ÷ 7)` instead of
  13-or-0. Both endpoints are fixed points, unchanged: 7/7 present still earns exactly 13, 0/7 still
  earns exactly 0; only the six intermediate counts are new. The GATE (`isProfileComplete()`, the FE
  `floorMet` mirror, save-blocking, the wizard step gate, the parity spec) is byte-identical — this
  chunk changes arithmetic, never gating. No migration, no schema; rides the pending AH-088 deploy's
  one required `creators:recompute-completeness` run.
- **Touched:** `CompletenessScoreCalculator` (a new `floorFieldPresence()` one-source enumeration,
  `profileEarned(): float`, widened from `int`); `CompletenessScoreCalculatorTest` (a one-source pin,
  a per-field dataset test, a monotonicity dataset test, a production-parity regression pin, four
  reshaped float-aware pins); `CreatorWizardFlagOffTest` (one test's expectation updated — a
  same-shape ripple to AH-088's own `CreatorReopenTest` catch, found by running the full suite, not
  the targeted file).
- **Decisions:** (D1) the gate stays untouched, said and pinned first. (D2) equal shares, not a
  per-field weights registry — proportionality is the point, curation is a named follow-up. (D3) a
  **parallel enumeration**, not a shared call — `isProfileComplete()`'s literal source text is
  load-bearing for two existing specs (`floor-mirror-parity.spec.ts`, the AH-050 source pin) this
  chunk does not edit, so a structurally-impossible-to-diverge single function does not exist while
  that holds; the agreement between the two enumerations is instead pinned mechanically, in the same
  regex-extraction idiom the AH-050 pin already uses, and proven to bite by break-revert. (D4) the
  deploy-log's blast-radius paragraph is **rewritten**, not appended — creators previously at 100
  land at ≈97, not ≈80; the AH-088 review gains a dated addendum pointing here. (D5) FE surfaces
  audited for hardcoded all-or-nothing assumptions — none found, zero diff. Sub-decision:
  `profileEarned(): float`, not `int` — mathematically sound widening, `strict_types`-safe, rounding
  stays single-point inside `score()`.
- **Carried record (not this chunk's own work, but previously undocumented outside chat):** AH-088's
  push required one CI-fix commit, `ad696308`. Its own run,
  [`33045135681`](https://github.com/pedram-kh/Engine/actions/runs/33045135681), was green — all four
  jobs. The fix: `EmailVerificationTokenTest`'s tamper helper compared a whole multi-character
  base64url segment to the single-character string `'a'` (a comparison that is never true) instead
  of that segment's first character, so on the roughly-1-in-64 run where the real first character
  actually was `'a'`, the "tampered" segment was byte-for-byte identical to the original and
  `->toBeFalse()` failed on a true assertion. Fixed at both sites, verified with 60 consecutive local
  runs (0 failures) before repushing.
- **Ref:** [`graduated-floor-scoring-review.md`](graduated-floor-scoring-review.md) (full decision
  table, the D3 mechanism + the honest "structurally-impossible-to-diverge" sentence, the
  break-revert, the gate board, and the full-suite ripple).

---

### AH-088 · Creator date of birth → age everywhere

- **Status:** Landed — awaiting Pedram's close.
- **Date:** 2026-08-27
- **Why:** brands cast on age and the platform could not answer the question. Creators had no field
  for a birthday, so every casting conversation about age happened off-platform, and agencies
  filtering a roster had no way to narrow to a bracket.
- **What:** one additive-nullable `creators.date_of_birth` (date), written by the creator and **by
  nobody else** — it is absent from `AdminUpdateCreatorRequest::EDITABLE_FIELDS`. Every other
  audience, admins included, reads a **derived `age`** instead, emitted on eight surfaces (the
  owner/admin `CreatorResource`, the three agency-facing resources, the roster list row, and the
  three SPA profile renderers). The raw date crosses the wire **only** to its owner. `date_of_birth`
  joined the profile-completeness **floor**, which took it from six fields to seven, and an inclusive
  `age_min`/`age_max` filter joined the shared creator-column trait, with the roster gaining the UI
  and a matching new column.
- **Touched:** one migration; `Creator` (fillable, `date` cast, a plain `age(): ?int`, an
  audit-allowlist exclusion note), `CreatorResource`, `AgencyCreatorDetailResource`,
  `CreatorPublicProfileResource`, `CreatorDiscoveryResource`, `AgencyCreatorController` (projection +
  row), `AgencyCreatorDiscoveryController` (projection), `CompletenessScoreCalculator`,
  `UpdateProfileRequest`, `FiltersCreatorColumns`; `apps/main` `ProfileBasicsForm.vue` (field + live
  age preview), `CreatorProfileContent.vue`, roster `CreatorDetailPage.vue` +
  `CreatorRosterPage.vue` (column + filter), both discover pages, `useListQueryState.ts` (a new
  `boundedIntParam` codec); `apps/admin` `CreatorDetailPage.vue` (a read-only row, no pencil);
  `packages/api-client` creator + agency types; **72 locale files** (24 × `creator.json`, 24 ×
  `app.json`, 24 × admin `creators.json`); one new test file plus the wizard happy-path E2E.
- **Decisions:** (D1) **one resource, two audiences, one conditional key** — `date_of_birth` is
  emitted only when `! isAdminView`, an explicit and recorded exception to `CreatorResource`'s
  no-per-audience-fields docblock, taken instead of splitting the class in two. (D2/Q2) `age` is a
  **plain method**, not an Eloquent accessor — the house has zero accessors, and `$appends` would
  push age into every implicit `toArray()`, which is the opposite of what a controlled-emission chunk
  wants. (D6) DOB joins the **floor**, so ~279 live creators become floor-incomplete at rest and are
  gated on their next profile SAVE — verified first that this creates no nudge cohort (the nudge keys
  off `application_status`) and pushes nobody back into the wizard (so does the route guard). (Q1) the
  age filter lives in the **shared trait**, on the trait's own criterion, so discover's API accepts
  `age_min`/`age_max` with no discover UI — the D7 fence is UI-only, and the symmetry is pinned by a
  discover-side test rather than left accidental. (Q3) the roster **list** shows age, because a filter
  over an invisible value is a support ticket. (Q5) permissive-read/clamped bounds on both endpoints,
  matching every other shared filter; no new FormRequest. Plus: an age bound **excludes** unknown-DOB
  creators (stated, tested, and a named follow-up rather than a silent surprise); no minimum-age rule
  anywhere in the stack (offered and declined, D8); no index on the new column (volume-trigger).
- **Ref:** [`creator-dob-age-review.md`](creator-dob-age-review.md) (full decision table, the
  production-posture paragraphs, the break-revert, the gate board, and the two things this build
  found that the plan did not predict);
  [`creator-dob-inventory.md`](creator-dob-inventory.md) (the read-only inventory this was built
  from).

---

### AH-087 · Agency members drill-in + per-member 2FA controls (reset / exempt)

- **Status:** Landed — awaiting Pedram's close.
- **Date:** 2026-08-27
- **Why:** support had no way to help an agency member who lost their authenticator device, and no
  way to grant a documented exception to someone who genuinely cannot run one (a shared terminal,
  no personal phone). Both were manual database work, unaudited, with no record of who did it or
  why.
- **What:** a Members card on the existing admin agency detail page — server-paginated roster with
  name / email / role / status / joined plus an **MFA column rendering exactly three states**
  (Enrolled / Not enrolled / Exempt) — and two per-member operations behind a
  reason-mandatory dialog. **Reset 2FA** clears all four enrollment artifacts
  (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`,
  `two_factor_enrollment_suspended_at`) in one transaction and leaves the account's MFA posture
  untouched — the person simply re-enrolls. **Exempt / un-exempt** flips a new additive-nullable
  column pair (`users.mfa_exempted_at` + `users.mfa_exemption_reason`) and is honoured by the main
  SPA's router guards. Three audit verbs (`user.mfa_reset`, `user.mfa_exempted`,
  `user.mfa_exemption_removed`), all reason-mandatory; three new mailables ×24 locales, email-only
  (no `NotificationType`). Platform admins are **never** exemptable — 422, unconditionally.
- **Touched:** one migration; new `AdminAgencyMemberController` + `MemberMfaActionRequest` + three
  mailables/views; `User`, `AuditAction`, `AgencyPolicy`, `Admin/Routes/api.php`, `UserResource`,
  `lang/*/auth.php` ×24; `apps/main` `guards.ts` / `useAuthStore` / `auth/routes.ts`;
  `apps/admin` `AgencyMembersCard.vue` + `MemberMfaActionDialog.vue` + `agencies.api.ts` +
  `AgencyDetailPage.vue` + `locales/*/agencies.json` ×24; `packages/api-client` user types;
  five new test files.
- **Decisions:** (R1) a **new column pair** rather than the existing `users.mfa_required` — that
  column reads `false` for every agency user today, so branching enforcement on it would have
  exempted the entire live population on deploy; the new pair makes inertness structural (every
  pre-existing row NULL, no backfill, nothing written at deploy). (R2) the exemption branches the
  **client guards only** — no server-side agency MFA gate ships, because adding one would tighten
  behaviour for the whole default population; the honest consequence ("the agency-side MFA
  requirement has never been server-enforced; the exemption is therefore a presentational gate")
  is a `tech-debt.md` entry with an explicit trigger. (R3) `requireMfaEnrolled` **split** into a
  precondition gate (2FA-disable page) and `requireMfaUnlessExempt` (the two admin-sensitive
  routes); route-name branching inside a security gate rejected. (R5) a reason is required in
  **both** directions of the exemption flip — a deliberate divergence from the
  `agency.reactivated` precedent, which takes none. (R6) Exempt wins the chip over Enrolled, with
  "also enrolled" in the tooltip. Plus: `TwoFactorDisabled` deliberately **not** dispatched on an
  admin reset (it would forge a self-service `mfa.disabled` row attributed to the user);
  `user.mfa_reset` joins `isSensitiveCredentialAction()` while the exemption pair does not; the
  free-text reason stays out of `auditableAllowlist()`; a third stacked card, not a tab.
- **Ref:** [`admin-agency-members-2fa-review.md`](admin-agency-members-2fa-review.md) (full
  decision table, the production-posture paragraphs, the six break-reverts, gate board);
  [`admin-agencies-2fa-inventory.md`](admin-agencies-2fa-inventory.md) (the read-only inventory
  this was built from).

---

### AH-086 · Agency sign-in — one component, parameterized

- **Status: Closed — approved, pushed.** Verdict: D1–D4 verified as built; the route-name mechanism
  ratified, with its query-param-rejection reasoning standing as the record; the door-not-a-wall
  dispatch pin accepted; the named E2E gap resolved by the AH-086b addendum's full Playwright run
  (below).
- **Date:** 2026-08-27
- **Why:** an agency-facing sign-in surface is needed for outreach/onboarding links, but a second
  copy of the sign-in page would drift from the real one the moment auth logic next changes.
- **What:** a second route, `/agency/sign-in` (`auth.agency-sign-in`), rendering the SAME
  `SignInPage.vue` component — `route.name` (the identical mechanism `AuthLayout.vue` already uses
  for `isHero`) swaps the heading copy to `auth.ui.headings.agency_sign_in` and hides the
  creator-signup link. Layout, auth card, and aurora chrome are identical on both routes. The form,
  the `POST /auth/login` call, and the role-based `postLoginTarget()` dispatch are completely
  untouched — a creator who signs in through the agency page still lands correctly by role (a
  door, not a wall). No signup flow was added; agencies remain Catalyst-created. Team-invite email
  links keep pointing at `auth.sign-in` — named as a one-line follow-up option, not built.
- **Touched:** `apps/main/src/modules/auth/routes.ts` (new route record), `SignInPage.vue` +
  `SignInPage.spec.ts`, `AuthLayout.vue` + `AuthLayout.spec.ts`, one new i18n key
  (`auth.ui.headings.agency_sign_in`) across all 24 `locales/*/auth.json` files.
- **Decisions:** route-name-driven variant over a prop or a query param (kept guard-scoping and
  matched the existing `isHero` precedent exactly); no new Playwright leg — Vitest covers the
  CTA-absence + shared-component-reality assertions the kickoff asked for, per the AH-082
  no-new-trust-boundary precedent; existing `/sign-in`-traversing Playwright specs were not re-run
  this chunk, named as a gap rather than silently presumed green.
- **Ref:** [`agency-sign-in-review.md`](agency-sign-in-review.md) (full kickoff-decision table,
  mechanism argument, i18n table, gate board).

**AH-086b addendum — team-invite email door (same thread, same push).** The agency team-invite
email's magic-link CTA now points at `/agency/sign-in?token=…&agency=…` instead of
`/accept-invitation?token=…&agency=…` directly; `SignInPage.vue`'s agency variant detects both
params and forwards them, unchanged, to the SAME `/accept-invitation` page/flow — token validation,
expiry, and acceptance are all untouched. **Scope:** ONLY the team-invite mailable
(`AgencyInvitationService::invite()`'s URL-building line, `InviteAgencyUserMail.php`'s docblock) —
the creator roster-invite mail (`ProspectCreatorInviteMail`, its own `/auth/accept-invite` shape) is
a different funnel, checked and confirmed untouched. `AcceptInvitationPage.vue` itself — its
10-state machine, its own two `auth.sign-in` CTAs, expiry, accept endpoint — has an empty `git
diff`. **§5.34:** old already-sent invite links keep resolving directly (`/accept-invitation` is
untouched; the pre-existing Playwright specs prove it, unchanged); a new link (the door) completes
acceptance exactly as before, proven end-to-end by a new Playwright case
(`invitations.spec.ts`, AH-086b) plus 4 new `SignInPage.spec.ts` cases pinning the forward/no-forward
branches. **Blade/lang touch discipline:** no `.blade.php` or `lang/*.php` text changed, but treated
as mail-rendering-affecting regardless — `InvitationMailTest.php`'s three per-locale render tests
were re-run against the new URL shape, and a new `InvitationTest.php` case asserts the real
`AgencyInvitationService::invite()` code path (via the actual endpoint) mints the new URL. **Gates:**
backend Pest **2615 / 1 skipped, 9769 assertions**, Pint clean, PHPStan (Larastan) no errors;
`apps/main` Vitest **1638 / 167 files**; typecheck clean; ESLint 0 errors; **full Playwright 29/29,
first pass, no flakes** (dev stack cold-started) — this discharges the AH-086 base chunk's own named
E2E gap honestly, not just AH-086b's own new spec. **Deploy obligation:** worker restart (mail-file
touch, standing rule) **and** a PHP-FPM reload — the URL-building logic runs in the web/FPM process
at invite-creation time, so without a reload new invites would keep minting the OLD URL until FPM's
opcache cycled naturally; see `deploy-log.md`'s PENDING entry. **Touched:**
`apps/api/app/Modules/Agencies/Services/AgencyInvitationService.php`,
`apps/api/app/Modules/Agencies/Mail/InviteAgencyUserMail.php` (docblock only),
`apps/api/tests/Feature/Modules/Agencies/InvitationMailTest.php`,
`apps/api/tests/Feature/Modules/Agencies/InvitationTest.php`, `apps/main/src/modules/auth/pages/SignInPage.vue`

- `SignInPage.spec.ts`, `apps/main/src/modules/auth/routes.ts` (comment only),
  `apps/main/playwright/specs/invitations.spec.ts`. **Ref:**
  [`agency-sign-in-review.md`](agency-sign-in-review.md#8-addendum-ah-086b--team-invite-email-door)
  §8 (the addendum section, full detail).

---

### AH-085 · Brand select pickers reachable past page 1 — the AH-066 bug class recurring in a second module

- **Status: Closed — approved.** Verdict: the mechanism is empirically confirmed (30-brand
  seed + `?per_page=100` returned 25 pre-fix, reproduced then fixed); the eight-caller consumer
  sweep is accepted (5 page-1-only pickers fixed, `BrandListPage`/campaign-edit/`apps/admin` named
  correctly out of scope); the thin-projection choice is ratified over AH-066's search shape, on
  its own stated reasoning — brands are agency-bounded (realistically dozens) where creators are
  not (realistically hundreds), so the two fixes being shaped differently is correct, not
  inconsistent; the backward-compat pin (general paginated index byte-identical for non-opted-in
  callers) and both break-reverts (backend `for=select` disable, frontend `listOptions` revert)
  are accepted as the discriminating proof; the E2E gap is named, not silently expanded into this
  chunk's scope. Posture **LOW** confirmed.
- **Feat commit:** `edb30dd` — `fix(brands): every brand reachable in select pickers, not just
page 1 (AH-085)`.
- **Docs commit:** `41b7b95b` — `docs(reviews): AH-085 brand select pagination bug — diagnosis,
consumer table, fix` (this entry, amended pre-push to fold in the tech-debt entry + verdict).
- **CI-fix commit:** `6f5351de` — `fix(api): rename BrandSelectOptionsTest helper — collided with
an existing global function (AH-085)`. The first push's CI run (`32295827531`) failed with a PHP
  fatal `Cannot redeclare function makeAgencyAdmin()` — the new test file's top-level helper
  collided with an identically-named one already declared in
  `tests/Feature/Modules/Creators/BulkInviteEndpointTest.php` (Pest test-file functions are true
  globals, not namespaced). Invisible running the Brands suite alone, as this chunk's own gate run
  did; only surfaced once CI loaded the whole `tests/` tree in one process. Renamed to
  `makeBrandSelectAdmin()`, confirmed unique repo-wide, full 2613-test Pest suite re-run green, and
  it is the reason this chunk shipped as three commits, not two.
- **Provenance:** recurring-class tech-debt entry added — see
  [tech-debt.md](../tech-debt.md) "A paginated index consumed as a `<select>` has now bitten
  twice" — naming AH-066 + AH-085 as the two data points and a third instance as the trigger for a
  conventions rule or lint guard, so the next per-site fix is a deliberate choice, not a repeat.
- **Date:** 2026-08-19
- **Why:** Pedram hit it on production — the New-campaign Brand select lists brands
  alphabetically but stops partway through; he has more brands than the dropdown ever shows.
- **Mechanism confirmed.** `BrandController::index` (`apps/api/app/Modules/Brands/Http/Controllers/BrandController.php`)
  hardcoded `paginate(25)` and **ignored the `per_page` query param entirely** — every picker in
  the SPA sent `per_page: 100` expecting up to 100 rows on page 1 and silently got 25 back, with
  `meta` never inspected and no page-2 request ever made. Empirically verified pre-fix: seeding 30
  brands and requesting `?per_page=100` still returned 25 rows. Unlike AH-066 (the roster
  pickers), this was not "give up after one 100-row page" — the backend never honoured the
  frontend's request at all, so the effective ceiling was 25, not 100.
- **Consumer table — every caller of the brands index, and which were page-1-only:**

  | Consumer                                  | File                                                   | Page-1-only?                                                                          | Fixed by                                    |
  | ----------------------------------------- | ------------------------------------------------------ | ------------------------------------------------------------------------------------- | ------------------------------------------- |
  | Campaign **create** — Brand select        | `modules/campaigns/pages/CampaignCreatePage.vue`       | Yes (Pedram's report)                                                                 | `listOptions`                               |
  | Campaign **list** — Brand filter dropdown | `modules/campaigns/pages/CampaignListPage.vue`         | Yes                                                                                   | `listOptions`                               |
  | Pool **create** — Brand select            | `modules/pools/pages/PoolCreatePage.vue`               | Yes                                                                                   | `listOptions`                               |
  | Pool **edit** — Brand select              | `modules/pools/pages/PoolEditPage.vue`                 | Yes                                                                                   | `listOptions`                               |
  | Blacklist dialog — brand-scope picker     | `modules/roster/components/BlacklistCreatorDialog.vue` | Yes                                                                                   | `listOptions`                               |
  | Brands **admin table** (`BrandListPage`)  | `modules/brands/pages/BrandListPage.vue`               | **No** — real pagination controls, page 2+ is a click away                            | unchanged (paginates by design, not by bug) |
  | Campaign **edit** (Settings tab)          | `modules/campaigns/pages/CampaignDetailPage.vue`       | N/A — has **no** brand select at all; brand is immutable after creation (`hideBrand`) | out of scope, nothing to fix                |
  | `apps/admin`                              | —                                                      | N/A                                                                                   | zero `brandsApi` usage in the admin SPA     |

  Five pickers shared the identical broken `per_page: 100` call; none has a shared component
  (`BlacklistCreatorDialog`'s own doc comment already named this — "no shared brand-picker
  component exists").

- **Fix, argued.** AH-066's shape — server-side `?q=` search — is right for a creator roster that
  runs to the hundreds, where a user could never browse the whole list anyway. A brand list is
  **agency-bounded**: brands are created one at a time through a form, not imported in bulk, so a
  real agency's active set is realistically dozens, never the hundreds a roster reaches. Search
  machinery here (debounce, sequence-guarding stale responses, a "type to see more" affordance for
  a list a user should just be able to open and browse) buys complexity to solve a problem this
  list doesn't have. The honest cheap fix is a **full, unpaginated fetch of a thin projection** —
  `?for=select` on the same route, returning **every** matching brand, ordered by name, in
  `{id, name}` (nothing heavier — no `logo_url`, no `status`, no timestamps, no `agency`
  relationship). The general paginated index (`paginate(25)`, full `BrandResource`) is untouched
  for callers that did not opt in — namely `BrandListPage`'s own admin data table, which paginates
  **by design** (real page-2 controls) and stays on `brandsApi.list()`.
- **Touched:** `apps/api` — `BrandController::index` (additive `?for=select` branch), new
  `BrandOptionResource` (the thin projection), new `BrandSelectOptionsTest.php` (8 tests).
  `packages/api-client` — new `BrandOptionResource` wire type. `apps/main` —
  `modules/brands/api/brands.api.ts` (new `listOptions()`), the five consumers named above, plus
  spec-mock updates in `CampaignCreatePage.spec.ts`, `CampaignListPage.spec.ts`,
  `CreatorDetailPage.spec.ts`, `CreatorProfileContent.spec.ts` (all stub `brandsApi` and needed the
  new method added to their mock). New `PoolEditPage.spec.ts` — this page had **zero** spec
  coverage before this fix.
- **The §5.34 case, both create and edit.** Backend: a seeded agency with `page_size + N` (25 + 5
  = 30) brands — `?for=select` returns all 30, not 25; the thin shape is exact
  (`{id, type, attributes: {name}}`, nothing more); ordering, `?status` (active/archived/all), and
  cross-tenant isolation all match the general index; the general index itself is pinned unchanged
  (still 25/page, still full `BrandResource`) so the fix is proven additive. Frontend: 30 mocked
  brands past the old page-1 boundary render into `CampaignForm`'s (create) and `PoolForm`'s
  (edit) `brands`/`brandOptions` prop in full, including the 30th (alphabetically last) brand by
  name — the exact one the old code would have dropped.
- **Break-reverts, both layers.** Backend: disabling the `?for=select` branch (falling through to
  the always-`paginate(25)` path) reddens exactly the two tests asserting count-30 and thin-shape,
  green on every other case — pinning the fix precisely to the bug it closes. Frontend: reverting
  `CampaignCreatePage`'s call back to `brandsApi.list(...)` reddens the new AH-085 spec with the
  exact real-world symptom (`listOptions` never called), green again once restored.
- **Campaign edit has no brand select — named, not assumed.** `CampaignDetailPage` renders
  `CampaignForm` with `:brands="[]"` and `hideBrand` (brand is immutable post-create by design), so
  it was never a page-1-only consumer and needed no fix. The genuine "create AND edit" pair proven
  end-to-end here is the **talent pool** form, which shares one `PoolForm` component across
  `PoolCreatePage` and `PoolEditPage` — both wired and both tested.
- **Risk line:** read-path only — no migration, no write path, no validation rule, no gate/policy,
  no notification/mail path, no i18n keyset. The general paginated index's behaviour for existing
  callers (`BrandListPage`, and anything hitting the route without `?for=select`) is byte-identical
  before and after, pinned by a dedicated backward-compat test. `POSTURE: LOW`.
- **Known gap, named rather than silently left.** No E2E (Playwright) coverage exists for any
  brand-select consumer — not before this fix, not added by it. The backend Pest suite (shape +
  reachability + tenant isolation) and the two new frontend component tests (create + edit,
  proving the mapped prop reflects all 30 brands) are the reachability proof this chunk delivers;
  a real-browser traversal of the campaign-create or pool-edit brand picker remains an open
  test-surface gap, same class as the one AH-066 closed for the roster pickers' own E2E coverage.
- **Gates:** `apps/api` — `tests/Feature/Modules/Brands` 79/79, plus `tests/Feature/Modules/Campaigns`
  and `tests/Feature/Modules/TalentPools` re-run clean (681 total across the three), PHPStan 0
  errors, Pint clean. `apps/main` — the five touched modules' Vitest suites 281/281 (`campaigns`,
  `pools`, `roster`, `brands`), `vue-tsc --noEmit` clean, ESLint 0 errors on every touched file.
  `packages/api-client` — `tsc --noEmit` clean. Pushed as three commits (feat, docs, the CI-fix
  above) — full CI green at tip `6f5351de`:
  [run 32296895428](https://github.com/pedram-kh/Engine/actions/runs/32296895428) (Frontend,
  Backend, both Playwright E2E suites all green).

### AH-083 · Missing creator emails: invite (①) + debounced message (⑧)

- **Status:** Closed — approved, pushed. Full loop — read-only inventory
  (`creator-mail-set-inventory.md`) → kickoff with locked decisions (D1–D6) → plan-pause (ten
  findings C1–C10, two proposals, ten questions) → all ten rulings (Q1–Q10) → build, S1 through S8
  in order, each green → docs pass → close-and-push approval, Pedram, directly (no independent
  review pass — the compact-loop shape, per `missing-creator-mails-review.md`'s own Status line).
  This entry + the review file are the record.
- **Commits:** four, pushed together — the inventory docs commit (`db6ec03d`), the plan-pause docs
  commit (`691dabce`), the feature commit (`7b86bf90`), and this entry's docs commit at the tip (see
  `git log origin/main` for its hash — a commit cannot record its own).
- **Date:** 2026-08-19
- **Why:** the creator-mail-set inventory found two of the platform's nine intended creator email
  notifications simply did not exist: a creator invited to a campaign got no email at all (only an
  in-app row on the assignments list, if they thought to check it), and an agency message to a
  creator had no email path of any kind — Sprint 11's D-8 had explicitly ruled out an immediate
  per-message email in favor of an opt-in daily digest only.
- **What:** two new flag-gated (default OFF) mail legs behind one new Pennant flag,
  `missing_creator_mails_enabled`. **① Invite email** — `InviteReceivedMail`, one new match arm +
  private method (`notifyCreatorOfInvite()`) on `SendAssignmentNotifications`, no touch to
  `CampaignInvitationService` or the state machine (both already dispatch the consumed event). Fires
  on all three paths that land an assignment on `invited` — the fresh invite, the AH-035 re-offer
  after a decline, and the agency's re-offer answering the creator's own counter — with a light
  `outcome` discriminator (`fresh` vs `re_offer`, sharing copy for both re-invite paths). Dual-emits:
  the mail leg is flag-gated, the in-app leg is not — `assignment.invited` moves to the frontend's
  `LIVE_TYPES` registry, both parity specs updated. **⑧ Debounced message email** —
  `NewMessageMail`, one context-discriminated mailable (`campaign` | `relationship`) serving both
  thread models, queued through one shared checkpoint service,
  `App\Modules\Messaging\Services\DebouncedMessageMailer`: email on first unread, re-armed once 30
  minutes pass since the thread's last emailed notification to that recipient, never more than one
  email per `(thread, recipient)` per 30 minutes, via an atomic `firstOrCreate` + conditional `UPDATE`
  pair (no explicit transaction needed). Called from exactly the two "agency→creator" tails of
  `SendMessageNotifications`/`RelationshipMessageNotifications` — never their creator→agency fan-out
  branches — so creators-only (D4) is a property of placement, not a role check. New additive table
  `message_email_debounces` (a real `morphTo('thread')`, composite-unique on
  `(thread_type, thread_id, recipient_user_id)`).
- **Decisions:** **Q4** — all three invite-shaped paths emit identically (same audit verb, same
  landing state; excluding the counter-response path would need a context flag with no product
  ask behind it). **Q5** — a light outcome discriminator on invite copy, not a full second
  mailable. **Q6** — the daily digest is NOT suppressed when the debounced email already fired
  (considered and declined — opt-in digest, rare overlap, not worth cross-service coupling).
  **Q9** — a residual, narrower version of the jobs-board-c3 queue-then-stamp risk in
  `CampaignAssignmentController::store()`'s shared transaction is named, not fixed, in the review
  file (§Q9) — `settlePendingApplication()` has no business-rule throw path, so the exposure is
  database-failure-order-of-magnitude. **C8** — Sprint 11's D-8 ("no immediate per-message email")
  is explicitly reversed by this chunk; both `MessageDigestService` and `UnreadMessagesDigestMail`'s
  docblocks are corrected in the same commit rather than left stating something now false.
- **Break-reverts executed (all restored):** the 30-minute comparison inverted (the within-window
  case reds); the flag check bypassed at both the service level (S6) and the real HTTP dispatch-path
  level (S8) (every debounce test reds both times); the shared mailer call removed from ONE dispatch
  path only (exactly that path's four §5.34 cases red, the other path's cases stay green — proving
  neither path can silently stop calling the shared service without a test catching it).
- **Touched:** `MissingCreatorMailsEnabled.php` (new flag), `InviteReceivedMail.php` +
  `invite-received.blade.php` (new), `NewMessageMail.php` + `new-message.blade.php` (new),
  `DebouncedMessageMailer.php` (new service), `MessageEmailDebounce.php` + factory + migration (new),
  `SendAssignmentNotifications.php`, `SendMessageNotifications.php`,
  `RelationshipMessageNotifications.php`, `MessageDigestService.php` +
  `UnreadMessagesDigestMail.php` (C8 docblocks), `lang/*/campaigns.php` + `lang/*/messages.php` (×24
  each, real MT incl. flaky-10), `templates.ts` + both parity specs +
  `NotificationPreferencesPage.spec.ts` (frontend `LIVE_TYPES` ripple), `notifications.json` ×24
  (new `assignment_invited` in-app copy), `AdminFeatureFlagController.php`, `feature-flags.md`,
  `tech-debt.md` (AH-056 widened again).
- **Ref:** [`creator-mail-set-inventory.md`](creator-mail-set-inventory.md) for the read-only
  inventory this chunk was kicked off from; full detail in
  [`missing-creator-mails-review.md`](missing-creator-mails-review.md).

### AH-082 · Insert-link button + cap raise

- **Status:** Landed (push HELD). Compact full loop — kickoff with locked decisions (D1–D4) →
  brief plan-pause (all five proposals ratified verbatim) → build → two-commit pair, push held.
  Review file is the record.
- **Commits:** feature + docs commits carrying this entry (see `git log` at the tip for the exact
  hashes).
- **Date:** 2026-08-19
- **Why:** AH-081 gave agencies markdown links/bold/italic, but the only way to write a link was
  hand-typing `[text](url)` syntax — no affordance existed, and neither editor's length cap
  accounted for the extra prose a real brief needs.
- **What:** one shared `InsertLinkButton.vue` (🔗, `append-inner` placement, the composer
  precedent) on both `OfferFieldsForm.vue`'s and `CampaignForm.vue`'s description textareas.
  Selecting text and clicking it wraps the selection as `[selection](url)`; with no selection it
  asks for a label too and inserts `[label](url)` at the cursor, restoring focus + cursor position
  immediately after the insert. A compute-before-insert maxlength guard refuses an insert that
  would exceed the field's cap with an inline error, never a silent truncation or a server-side
  surprise. `campaigns.description` raised 5000 → 10000 in both `CreateCampaignRequest` and
  `UpdateCampaignRequest` (they validate independently); `offer_description` stays at AH-081's 3000. Closed a found pre-existing gap: `campaigns.description` had no length-boundary test
  before this chunk — added on both the create and update endpoints.
- **Decisions:** the dialog's http/https check is UX-only — `useRichBriefRenderer.ts`'s
  `validateHttpOnlyLink` remains the actual enforcement, and its regex is deliberately duplicated
  (not imported) so the renderer file's `git diff` is literally empty, not merely
  zero-functional-diff. One shared component for both editors, not two copies. One
  `app.campaigns.insertLink.*` i18n namespace (8 keys) mirroring `RelationshipThreadView`'s
  existing link-dialog phrasing, plus the two AH-081 hint keys amended (not duplicated) to
  mention the new button.
- **Touched:** `InsertLinkButton.vue` (new, +spec), `OfferFieldsForm.vue` (+new spec file),
  `CampaignForm.vue` (+spec), `CreateCampaignRequest.php`, `UpdateCampaignRequest.php`,
  `CampaignCrudTest.php` (+2 new boundary tests), `en/app.json` + 23 locales
  (`campaigns.invite.formattingHint`, `campaigns.fields.formattingHint` amended;
  `campaigns.insertLink.*` net-new, 8 keys, real per-locale MT incl. the flaky-10).
- **Security note:** zero-diff on `useRichBriefRenderer.ts` and `RichBrief.vue` confirmed by an
  empty `git diff --stat` / `git status --porcelain` on both files — not a claim, a literal byte
  count of zero.
- **Playwright:** not run this chunk — editor micro-interaction, Vitest territory, as stated at
  kickoff. No E2E leg touches this surface.
- **Ref:** [`minimal-rich-text-review.md`](minimal-rich-text-review.md) for the AH-081 renderer
  this chunk builds on and deliberately does not touch; full detail in
  [`insert-link-button-cap-raise-review.md`](insert-link-button-cap-raise-review.md).

### AH-081 · Minimal rich text: links + bold/italic + breaks in briefs and descriptions

- **Status:** Landed (push HELD). Full loop — kickoff with locked decisions (D1–D6) → plan-pause
  (six proposals ratified verbatim) → build → two-commit pair, push held. Review file is the
  record.
- **Commits:** feature + docs commits carrying this entry (see `git log` at the tip for the exact
  hashes).
- **Date:** 2026-08-19
- **Why:** `offer_description` (the invite "what we expect" field) and `campaigns.description`
  rendered as raw text everywhere, including the creator job-board detail page — an agency
  couldn't emphasize a word, link a style guide, or break a brief into paragraphs without it
  showing up as literal asterisks and run-on text in a creator's browser.
- **What:** one shared sanitized renderer, `useBioRenderer.ts`'s tighter sibling —
  `useRichBriefRenderer.ts` (`markdown-it` + `DOMPurify`, allowlist of exactly `p, br, strong, em,
a`, `breaks: true`, a custom http(s)-only `validateLink` PLUS a pinned `ALLOWED_URI_REGEXP` as
  two independent link defences, forced `rel="noopener noreferrer" target="_blank"`) and one
  display component, `RichBrief.vue` — the single `v-html` call site in the codebase for this
  content, following the AH-063 inline-disable precedent. Converted all 5 render sites across the
  two fields' pipelines (creator assignment list + detail, the agency board drawer, the agency
  campaign overview, and the creator job-board detail — the XSS-critical one), confirmed the
  AH-054 listing "description" field is the same `campaigns.description` column (no separate site
  needed), raised `offer_description`'s cap 2000→3000 (FE+BE) and closed `campaigns.description`'s
  FE `maxlength` gap to match its existing BE cap of 5000, and added a "links and bold supported"
  hint (2 new i18n keys ×24 locales) to both editors.
- **Decisions:** D6 — legacy content renders through the same pipeline as new content; any
  pre-feature brief containing literal asterisks now renders as emphasis instead (the same posture
  `useBioRenderer.ts` already ships for bios), stated plainly rather than escaped around. No
  toolbar editor this chunk (D5) — textarea + hint, upgrade path named. No mail-safe variant —
  neither field flows into any mail template, re-verified.
- **Touched:** `useRichBriefRenderer.ts` (new, +spec), `RichBrief.vue` (new, +spec),
  `CreatorAssignmentsPage.vue` (+spec), `CreatorAssignmentDetailPage.vue` (+spec),
  `BoardCardDrawer.vue` (+spec), `CampaignDetailPage.vue` (+spec), `CreatorJobDetailPage.vue`
  (+spec — the XSS-critical site), `OfferFieldsForm.vue`, `CampaignForm.vue`,
  `ValidatesAssignmentOffer.php` (+the boundary-test diff in `CampaignApplicationAcceptTest.php`),
  `en/app.json` + 23 locales (`campaigns.invite.formattingHint`,
  `campaigns.fields.formattingHint`, real MT incl. the flaky-10), `creator-jobs-board.spec.ts`
  (the c3 Playwright leg's markdown-fragment seed + `<strong>` assertion).
- **Security note:** the break-revert case for the sanitizer's `ALLOWED_TAGS` allowlist was
  verified in both directions during build — temporarily widening it to include `script` turned
  the dedicated spec assertion red, then reverting turned it green again, so the claim that the
  allowlist array is load-bearing (not merely decorative behind `markdown-it`'s `html: false`) is
  demonstrated, not assumed.
- **Playwright:** `creator-jobs-board.spec.ts`'s c3 leg gained a markdown fragment in its seeded
  description and a `<strong>` assertion on the rendered job-detail page — the trust-boundary
  conversion proven end to end, not just at the unit level. One pre-existing, unrelated failure
  observed in the full local suite run (`2fa-enrollment-and-sign-in.spec.ts`) — reproduced
  identically on the clean pre-AH-081 tip via `git stash`, not a regression from this chunk.
- **Ref:** [`admin-filter-profile-modal-richtext-inventory.md`](admin-filter-profile-modal-richtext-inventory.md)
  §0.2, I2.1–I2.3; full detail in [`minimal-rich-text-review.md`](minimal-rich-text-review.md).

### AH-080 · Creator Profile everywhere: one dialog, four mount contexts

- **Status:** Landed (push HELD). Full loop — kickoff with locked decisions (D1–D5) → plan-pause
  (five proposals ratified: i18n-reuse overturn, D2c, D3's lazy-tab deviation, no new Playwright
  leg, the flake disposition) → build → two-commit pair, push held. Review file is the record.
- **Commits:** feature + docs commits carrying this entry (see `git log` at the tip for the exact
  hashes); flake fix `368970d4` ships separately, outside this chunk's diff.
- **Date:** 2026-08-18
- **Why:** a creator's full profile (photo, bio, contact, account-creation, socials, rating/notes,
  blacklist) only ever rendered on the dedicated Roster/Discover detail pages. Three other surfaces
  that already show a creator's name and photo — the campaign Creators-tab rows, the board's
  assignment-card drawer, and the applications (pseudo-card + tab row) — had no way to see more
  than that without navigating away.
- **What:** one `CreatorProfileDialog` (split into a reusable `CreatorProfileContent` body + a
  `v-dialog` shell) fed by the two resources that already existed — `rosterApi.show` (full mode,
  when a relation exists) and `discoveryApi.show` (thin mode, the truthful fallback for a creator
  this agency has never related to: profile + socials only, no contact/rating/notes/blacklist,
  ever). Mode resolution lives in a new `useCreatorProfile` composable: try roster, fall back to
  discover only on a 404, `assumeFull` skips the fallback entirely for contexts where the relation
  is guaranteed (an applicant, by definition). Mounted in four places: Creators-tab rows (click
  opens the dialog, `assumeFull: false`, new avatar on the row), the board card drawer (a new,
  deliberately lazy fifth "Profile" tab — fetches only on first activation, unlike its four eager
  siblings), and both application surfaces (a clickable identity block, `assumeFull: true`,
  Accept/Reject untouched as their own click targets). Rating/notes and blacklist management reuse
  the exact same wired components (`StarRatingInput`, `BlacklistCreatorDialog`,
  `rosterApi.updateRelation`/`.unblacklist`) the roster detail page uses — not copies — and render
  in full mode only.
- **Decisions:** i18n reuse overturn — the dialog reads `app.roster.*` verbatim rather than
  cloning a parallel namespace; net-new copy is exactly 2 leaves × 24 locales (the drawer's tab
  label + the thin-mode notice). No new endpoint anywhere. No new Playwright leg — a conscious,
  recorded deferral; D5 makes every mount point additive-only, so Vitest carries the correctness
  weight (§5.34 thin-mode contact absence, the fallback sequence, the reuse imports).
- **Touched:** `CampaignAssignmentController.php` + `CampaignAssignmentResource.php` (+test, the
  one named ripple — `creator.avatar_url`, a signed URL), `useCreatorProfile.ts` (new, +spec),
  `CreatorProfileContent.vue` (new, +spec), `CreatorProfileDialog.vue` (new, +spec),
  `CampaignDetailPage.vue` (+spec — D2a), `BoardCardDrawer.vue` (+spec — D2b),
  `BoardApplicationsColumn.vue` (+spec — D2c), `ApplicationsTab.vue` (+spec — D2c),
  `campaign.ts` (api-client, `avatar_url?`), `en/app.json` + 23 locales (`creatorProfile.thinNotice`,
  `campaigns.board.drawer.tabs.profile`, real MT incl. the flaky-10).
- **Rider:** the `creator-detail.spec.ts` navigation-timing flake (two consecutive first-attempt
  failures, local + CI run `32110681822`) disposed as environmental — cold-compile of lazy routes
  under dev-mode Vite on constrained runners — timeout bumped 5s→15s in its own commit, outside
  this chunk's diff.
- **Playwright:** none new (see Decisions above); existing legs through the touched pages (roster
  row → detail, board, applications) continue to pass through unchanged.
- **Ref:** [`admin-filter-profile-modal-richtext-inventory.md`](admin-filter-profile-modal-richtext-inventory.md)
  §0.1, I4.1–I4.3 (AH-080 candidate); full detail in
  [`creator-profile-everywhere-review.md`](creator-profile-everywhere-review.md).

### AH-079 · Admin All-Creators filters: application status, KYC state, and Connected

- **Status:** Landed. Compact full loop (kickoff with locked decisions → brief plan-pause → build →
  two-commit pair, push held). Review file is the record.
- **Commits:** `b2bc310e` (feature) + this docs commit.
- **Date:** 2026-08-18
- **Why:** the admin "All Creators" page (`AllCreatorsPage.vue`) sent no filter params at all — the
  review-queue and KYC-queue pages already had chip filters on their own axes (`?status=`,
  `?kyc_status=`), but nothing let an admin narrow the unfiltered list, and no query axis existed for
  "is this creator connected to any agency" at all.
- **What:** three independent, AND-composing `v-chip-group` filters on All Creators, cloned from the
  review-queue/KYC-queue pattern: application status and KYC state reuse those pages' existing i18n
  keys verbatim; the new third axis, `?connected=true|false`, is the AH-051 messaging gate
  (`permitsMessaging()`: roster + non-blacklisted, with ANY agency) applied as a list filter via a
  correlated `EXISTS`/`NOT EXISTS` against `agency_creator_relations`, deliberately reusing the same
  Eloquent scope `JobsBoardVisibility::visibleTo()` already shares, rather than re-spelling the
  roster+blacklist predicate a second time. `connected=false` is the exact complement — a
  `pending_request`-only or rostered-but-blacklisted creator is neither connected nor swept into
  "not connected" for the wrong reason; both land in the `false` bucket because they fail
  `permitsMessaging()`, verified by a §5.34 disjoint-set test and a scope-reuse break-revert (bare
  `EXISTS` without the scope lets both leak in as "connected" — proven red, then reverted).
- **Decisions:** no URL-state persistence — AH-076 never reached admin, and All Creators (like its two
  chip-filter siblings) has no URL-state precedent to begin with, so this doesn't start one. No new
  index for the `EXISTS` correlation (tech-debt entry below, AH-054/AH-056-precedent shape).
- **Touched:** `AdminCreatorController.php` (+`AdminCreatorIndexTest.php`, 6 new cases),
  `AllCreatorsPage.vue` (three chip groups, new), `AllCreatorsPage.spec.ts` (new file, 9 tests),
  `creators.api.ts` (`AdminCreatorListParams.connected`), `en/creators.json` + 23 locales
  (`admin.creators.all.filters.connected.{all,yes,no}`, real MT baseline including the flaky-10),
  `tech-debt.md` (the missing-index entry).
- **Playwright:** none — `apps/admin/playwright/specs/` has exactly two specs (sign-in, MFA
  enrollment); All Creators has no E2E surface before or after this chunk.
- **Ref:** [`admin-filter-profile-modal-richtext-inventory.md`](admin-filter-profile-modal-richtext-inventory.md)
  §0.3/I3.1 (the evidence base); [`admin-all-creators-filters-review.md`](admin-all-creators-filters-review.md)
  (the full build record).

### AH-078 · Creator profile photo on both detail pages, squared and previewable

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record.
- **Commits:** `676cc802`, `3ef5d8ec`.
- **Date:** 2026-08-18
- **Why:** neither the Roster creator-detail header nor the Discover profile header rendered a photo
  at all — name only — despite both resources already carrying a signed `avatar_url` nobody consumed.
  Follow-up ask: square it off (a hand-drawn reference showed a rounded rectangle, not the initial
  circle mask, which was cropping too much of a portrait) and make it click-to-enlarge.
- **What:** first pass rendered a plain `v-avatar` + `v-img`/initial-fallback on both headers. Second
  pass replaced that with one shared `CreatorAvatar` component: `rounded="lg"` thumbnail, click (or
  Enter/Space) opens a `v-dialog` lightbox with a blurred scrim and a floating close button — the same
  pattern the portfolio gallery lower on both pages already uses, so a profile has one preview
  behaviour, not two. Inert (no click affordance at all) when there is no photo.
- **Touched:** `CreatorDetailPage.vue` (+spec), `DiscoverProfilePage.vue` (+spec), `CreatorAvatar.vue`
  (new, +spec).
- **Playwright:** `creator-detail.spec.ts`'s roster-row-to-detail test renders `CreatorDetailPage` and
  would fail if the avatar addition broke the page, but does not assert on the avatar itself —
  pass-through exposure, not a dedicated assertion.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-078
  candidate).

### AH-077 · Two-pane messaging: header follows the conversation, bubbles carry the date

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record. **Bug fix, not polish** — see the verified-pin note below.
- **Commits:** `e30bb4c9`, `381b8d97`.
- **Date:** 2026-08-18
- **Why:** two independent findings on the relationship-messaging surface (AH-013's two-pane shell,
  not part of this batch's own Draft Workflow v2 scope, surfaced because Pedram was eyes-on across the
  whole app in the same session): (a) the two-pane shell keeps the thread page mounted when the
  operator clicks a different conversation — only the route param changes — but the header resolved
  the counterparty's name/photo once in `onMounted`, so a fast switch left the _feed_ correct and the
  _header_ showing the previous person; (b) message bubbles stamped only the hour, so a thread
  spanning days never said which one.
- **What:** (a) both thread pages (`AgencyRelationshipThreadPage.vue`,
  `CreatorRelationshipThreadPage.vue`) now re-resolve on every param change via `watch`, clearing the
  resolved row first so the header falls back to the `?name=` hint instead of holding a stale face, and
  discard any inbox response that lands after the operator has moved on again; (b) both bubble
  surfaces (`RelationshipThreadView.vue`, `ChatPanel.vue`) switched their `Intl.DateTimeFormat` from
  `{hour, minute}` to `{dateStyle: 'short', timeStyle: 'short'}`, kept on one line via
  `white-space: nowrap` so a wrapped stamp can't read as two.
- **Root cause (a):** **eyes-on-only class**, not a gap in any closed review. AH-013 (2026-06-29)
  shipped the two-pane shell and changed the thread page's lifecycle; the header's `onMounted`-only
  resolution was correct for the single-pane predecessor and became stale the moment AH-013 landed,
  but no test ever simulated a _switch_ — only a fresh open. AH-013 has an ad-hoc-log entry but no
  independent `-review.md` file with a decision/section structure the way `draft-rounds-review.md`
  does, so there is no formal addendum target; this entry is the equivalent record.
- **Verified as a real pin, not a decorative one.** New file `AgencyRelationshipThreadPage.spec.ts`, 4
  tests, including one holding the inbox response mid-flight to prove no stale face renders and one
  proving an out-of-order late response is discarded. Reverted to the pre-fix `onMounted` code: **2 of
  the 4 tests fail** (`AssertionError: expected 'Nessa' to be 'Dan Richards'`); reapplied, all 4 pass.
- **Touched:** `AgencyRelationshipThreadPage.vue` (+spec, new file), `CreatorRelationshipThreadPage.vue`,
  `RelationshipThreadView.vue` (+spec), `ChatPanel.vue`.
- **Playwright:** none of the 21 specs open the relationship-messaging two-pane surface at all —
  genuinely E2E-uncovered, named rather than assumed covered.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-077
  candidate), §3 (root-cause table).

### AH-076 · Browse-state persistence for Roster and Discover

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record.
- **Commit:** `8a1f3ae4`.
- **Date:** 2026-08-18
- **Why:** opening a creator from Roster or Discover and coming back reset to page 1 with search and
  filters cleared, because all of it lived in local component refs that unmounted with the list. The
  detail pages' own "Back" made it worse — it pushed a bare `/roster` or `/discover` rather than
  unwinding to wherever the operator actually came from.
- **What:** new `useListQueryState` composable puts page/search/filters in the URL (validated codecs,
  `router.replace` so paging doesn't spam history); new `useBackToList` composable unwinds
  `router.back()` when the previous history entry is the originating list (preserving its full URL +
  scroll), else falls back to a bare push; router gained a `scrollBehavior` that waits for the async
  list's content to actually render before restoring scroll offset (otherwise it lands at the bottom of
  a skeleton).
- **Drive-by bug, root cause eyes-on-only class:** Discover's `clearable` search box writes `null` on
  clear, which threw inside `.trim()` in the load path — nobody had exercised "type, then clear"
  against it since the box was added. Fixed in the same commit by reading through the same guarded
  computed Roster already used.
- **Touched:** `useListQueryState.ts` (new, +spec), `useBackToList.ts` (new, +spec),
  `core/router/index.ts` (+spec), `DiscoverPage.vue` (+spec), `DiscoverProfilePage.vue`,
  `CreatorRosterPage.vue` (+spec), `CreatorDetailPage.vue`.
- **Playwright:** `roster-search-and-affordances.spec.ts` and `creator-detail.spec.ts` navigate
  `/roster` → detail → back but assert neither URL query params nor scroll restoration — new,
  E2E-uncovered surface, named rather than assumed covered.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-076
  candidate).

### AH-075 · Real creator photo in the add-to-pool picker

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record. Bug fix.
- **Commit:** `1e062896`.
- **Date:** 2026-08-18
- **Why:** the picker rendered initials for every row on the premise that the slim roster row carries
  no avatar — true when it was written, false since a July batch (`eb901dbb`) added `avatar_url` to
  that same row type for a different picker (campaign invites). This dialog just never caught up.
- **What:** render the photo when present, initials as fallback — the identical shape
  `InviteCreatorsDialog` already uses on the same roster row.
- **Root cause:** **stale catch-up**, not a gap in AH-068/069. `eb901dbb` (2026-07-12, sprint-numbered,
  no independent review file) added the field for a different consumer; nobody circled back to this
  one. No closed AH review exists for that batch to addend — named here instead, per the standing
  instruction to say which decision missed it when no formal doc exists.
- **Touched:** `AddCreatorsToPoolDialog.vue` (+spec).
- **Playwright:** `talent-pools.spec.ts` adds a creator to a pool but doesn't assert on the picker
  row's avatar rendering.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-075
  candidate), §3 (root-cause table).

### AH-074 · Retire two stale counter-offer copy strings

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record. Bug fix, now with its own regression pin (see below).
- **Commits:** `f36ac4b9`, `27512a6a`; pin commit `c1f0add6` (2026-08-18, post-review).
- **Date:** 2026-08-18
- **Why:** the creator counter-offer flow was dropped by an earlier (July, sprint-numbered, not
  AH-numbered) chunk, but two strings kept promising it: the creator's invitations-list subtitle and
  the agency's accept-application dialog body.
- **What:** rewrote both keys across all 24 locales. Several locales also carried a stale
  half-translation or another language's text entirely and got a proper translation while touched.
- **Root cause:** **stale catch-up**, same class as AH-075. `5626ddf7` (2026-07-12, sprint-numbered,
  "re-offer after decline — drop creator counter") removed the counter-offer flow but the copy audit
  didn't reach these two strings. No closed AH review exists for that batch — named here as the
  equivalent of an addendum.
- **The gap this closes.** Neither original commit added a spec asserting the _literal new sentence_ —
  `i18n-locale-parity.spec.ts` proves keyset/placeholder/plural-shape parity across locales but would
  not catch "counter" creeping back into the English source on a future edit. Closed post-review
  (Pedram's ruling: a literal-sentence assertion is rejected as brittle; a targeted regex guard on
  exactly these two keys is not) — `i18n-locale-parity.spec.ts` gained a fifth test asserting the en
  values of `creator.ui.assignments.subtitle` and `app.campaigns.applications.accept.body` do not match
  `/counter/i`. **Verified as a real pin**: reverted `creator.ui.assignments.subtitle` to its pre-fix
  wording, the new test fails; restored, it passes. Deliberately not a blanket word ban —
  `app.campaigns.reinvite.body` ("They countered with {fee}…") legitimately still describes the
  agency-side counter-offer that remains.
- **Touched:** `en/...json` ×2 keys, mirrored in all 24 locale files for `creator.json` (subtitle) and
  `app.json` (accept body) — 48 file edits, one line each. Pin:
  `apps/main/tests/unit/architecture/i18n-locale-parity.spec.ts`.
- **Playwright:** none of the 21 specs assert on either changed sentence.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-074
  candidate), §3 (root-cause table), §9 (the gap, as originally flagged).

### AH-073 · Review-action row: position + alignment

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record. Pure polish — no bug, no root cause, no pin needed.
- **Commits:** `6134604c`, `0099cbe5`.
- **Date:** 2026-08-17
- **Why/What:** two direct layout requests on the extracted `DraftReviewPanel.vue` (AH-072) — the
  Reject / Request changes / Approve row moved above the feedback field (act, then the field for the
  act you picked), then right-aligned within its row.
- **Touched:** `DraftReviewPanel.vue`.
- **Playwright:** the same `hand-off-at-approval-lifecycle.spec.ts` click path traverses this row; its
  selectors are order-independent and unaffected.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-073
  candidate).

### AH-072 · Board card drawer gets a full-review Drafts tab

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record.
- **Commits:** `7a9a01f1`, `49da7aa9`.
- **Date:** 2026-08-17
- **Why:** the board card drawer could preview a card's draft history but not act on it — approving,
  requesting changes, or rejecting still meant leaving the board for the campaign's own Drafts tab.
- **What:** extracted `ReviewDraftDrawer`'s preview + feedback field + three review actions + reject
  confirmation into a shared `DraftReviewPanel`, hosted both by `ReviewDraftDrawer` (now dialog chrome
  only) and by the board drawer's own Drafts tab (embedded). The Detail tab's "Review" button now
  switches to the drawer's own Drafts tab instead of closing the drawer and handing off to the campaign
  page; the resulting dead `review`-emit chain (`BoardCardDrawer` → `BoardView` → `CampaignDetailPage`)
  was removed. The panel gates its actions on an explicit `canReview` prop since the board drawer's
  Drafts tab has no upstream ability check the way the drawer's own mount condition did.
- **Touched:** `BoardCardDrawer.vue` (+spec), `BoardView.vue`, `DraftReviewPanel.vue` (new, +spec),
  `ReviewDraftDrawer.vue` (+spec), `CampaignDetailPage.vue` (+spec),
  `tests/unit/architecture/form-error-pattern.spec.ts` (allowlist rename-track: the 422-binding code
  moved to `DraftReviewPanel.vue`, so `ReviewDraftDrawer.vue` came off `CANONICAL_422_FILES` and the
  panel went on — the assertion itself is unweakened, still exactly-one-canonical-file).
- **Playwright — real, verified exposure.** `hand-off-at-approval-lifecycle.spec.ts` (the OFF-lifecycle
  leg) directly traverses this: opens a draft via `[data-test^="drafts-review-"]`, asserts
  `[data-test="review-draft-drawer"]` visible, clicks `[data-test="review-approve"]`. All three
  selectors verified present and unchanged post-refactor by grep before the run, then **confirmed live**
  in this session's full Playwright pass (§ below) — the leg's surface moved (the review UI now lives
  in a different component) but its E2E contract did not.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-072
  candidate), §4 (pinned-surface audit, the D5/422-allowlist notes).

### AH-071 · Draft-round history: readable feedback, colored by outcome, bold title, honest per-row status

- **Status:** Landed. Mode B (direct-iteration, eyes-on) — no kickoff, no review file; this entry is
  the record. Contains the batch's headline bug fix, a real gap in a **pre-AH-068** row, not in
  AH-068's own closed review — see the root-cause note below.
- **Commits:** `5e61795a`, `088a6540`, `b132c65e`, `174b4ca3`.
- **Date:** 2026-08-17
- **Why:** three separate eyes-on findings, all on the same three draft-review surfaces (agency Drafts
  tab, agency Review-draft drawer, creator's own draft history): (a) an already-approved assignment's
  earlier "changes requested" rounds displayed "Approved" too, because a second chip echoed the
  assignment's _current_ status onto every row; (b) multi-line feedback text collapsed to one line — no
  surface applied `white-space: pre-wrap`; (c) every round chip was the same `primary` blue and the
  changes-requested round's feedback was unreadable pale-on-amber.
- **What:** removed the contradicting status chip; added `roundStateColor()` (round outcome → Vuetify's
  existing success/warning/error/info vocabulary, not a new palette) and rendered rounds as colored
  tonal cards; applied `pre-wrap`/`break-word` to every feedback-rendering spot; bolded round titles;
  computed the on-card foreground from the same `on-<color>` design tokens Vuetify's own solid surfaces
  use, shared via a new `roundCardTextStyle()` helper.
- **Root cause of (a), the double-chip bug — the finding worth naming plainly.** **Pre-existing**,
  traced to `a8c48233`, the Drafts tab's _original_ commit — older than AH-068. Class: **spec gap**,
  reproducible in Vitest the whole time; nobody wrote the negative ("a historical round does not also
  show the assignment's live status"). **AH-068 did not cause this bug — it made it visible**, by
  giving the round chip readable, distinguishable text for the first time where before every chip read
  alike. AH-068's own closed review (`draft-rounds-review.md`) is not addended: the bug predates that
  chunk's decision set, so there is nothing in it to have missed. Pin: new test in `DraftsTab.spec.ts`,
  _"a changes-requested round does not also show the assignment's current status."_
- **(b) and (c) are eyes-on-only class**, not regressions — no surface had ever applied `pre-wrap` or
  color-coded the chip; this is a gap that existed since `review_feedback` first shipped as free text.
  Self-reported pin gap: jsdom does not compute CSS `white-space` collapsing, so a test can prove the
  style rule is _applied_ (a class/style assertion) but not that the browser _renders_ it correctly —
  accepted as a known limit of the unit-test layer rather than escalated. `roundStateColor()`'s outcome
  mapping itself is fully covered in `draftRounds.spec.ts`.
- **Near-miss, self-caught, no stop needed.** The first attempt at the warning-card contrast fix used a
  raw `rgba(0, 0, 0, 0.75)` literal; `no-hard-coded-colors.spec.ts` caught it immediately, same commit —
  swapped for the audited `on-warning` token pattern rather than touching the architecture test.
- **Touched:** `DraftsTab.vue` (+spec), `ReviewDraftDrawer.vue` (+spec),
  `CreatorAssignmentDetailPage.vue`, `draftRounds.ts` (+spec) — two new pure functions appended,
  nothing existing changed.
- **Pinned-surface check.** D5's containing files (this entry's own `DraftsTab.vue`,
  `ReviewDraftDrawer.vue`, `CreatorAssignmentDetailPage.vue`) were touched; D5's _mechanism_
  (`roundState()`/`roundStateKey()` in `draftRounds.ts`) and its pinned tests
  (`NotificationCenter.spec.ts`, `templates.spec.ts`) were **not** — confirmed byte-identical by diff,
  not assumed.
- **Playwright:** none of the 21 specs assert on round-chip color, bold weight, or feedback whitespace.
  `hand-off-at-approval-lifecycle.spec.ts` traverses the surface structurally but asserts nothing about
  these specifics.
- **Ref:** [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md) §2 (AH-071
  candidate), §3 (root-cause table), §4 (D5 audit), §6 (the near-miss).

### AH-070 · CI had been red for five days — the AWS region the suite needed was coming from a `.env` nobody wrote on purpose

- **Status:** Landed. A small fix with an uncomfortable finding attached, so the entry carries the
  finding rather than a review file.
- **Date:** 2026-08-17
- **Why:** the `Backend (Pint + Larastan + Pest)` job had failed on **every push since 2026-08-11** —
  AH-067's docs commit, the AH-068 close, and the AH-069 pair — with hundreds of 500s reading
  `InvalidArgumentException: Missing required client configuration options: region`. Every `s3`-family
  disk in `config/filesystems.php` reads `env('AWS_DEFAULT_REGION')`, and the AWS SDK refuses to
  construct a client without one, so any request rendering a presigned URL (brand logos, media,
  contracts, exports) threw.
- **The cause, and why it looked like nothing changed.** **AH-067** removed composer's
  `post-install-cmd`, which ran two things: `key:generate` (the hook that rotated the live `APP_KEY`
  and took MFA down — the reason it had to go) **and** `copy('.env.example', '.env')`. That second
  line was silently the only reason CI had an `AWS_DEFAULT_REGION`: every `composer install` wrote a
  `.env` nobody had asked for. Removing the hook was correct and stays; it simply exposed a
  dependency the test suite should never have had.
- **What:** `phpunit.xml` now pins the S3/MinIO placeholders it was always missing
  (`AWS_DEFAULT_REGION`, credentials, the four buckets, path-style), which is what that file already
  claims to do — its `APP_KEY` docblock states the suite must run "identically on a fresh clone, on
  CI, and on every developer's machine **without depending on `apps/api/.env`**". The AWS values were
  the one hole in that promise. CI additionally does `touch .env` — **an empty file, deliberately not
  a copy of `.env.example`**, because dotenv warns once per test when the file is absent, and an
  empty file cannot mask a missing key the way a populated one just did for three months.
  Both E2E jobs get the same placeholders in their `env:` blocks, since they run a real
  `php artisan serve` and never see `phpunit.xml`.
- **The E2E jobs had not run since 2026-08-11** — they `need: [frontend, backend]`, so a red backend
  skipped them silently. They would have failed on the same missing region the moment they were
  unblocked (the brands specs render a logo), so the fix had to cover all three jobs, not just the
  one that was visibly red.
- **Verified, not asserted.** The failure was reproduced locally by parking `.env` and neutralising
  the machine's ambient AWS config: 25 failures with the same SDK error, then **2522 passed / 1
  skipped / 9368 assertions** with the pins in place — the same numbers as the normal local run, now
  with no `.env` at all. `.env` was restored byte-for-byte by SHA-256.
- **The honest part.** AH-068's and AH-069's gate boards both report a green backend suite. Those
  numbers were real, but they were **local** runs on a machine that had an `.env` and an ambient AWS
  region, and neither chunk checked the CI result before pushing. Two chunks shipped onto an
  already-red pipeline. The process gap — not the missing env var — is the finding, and it has a
  `tech-debt.md` entry.
- **Touched:** `apps/api/phpunit.xml`, `.github/workflows/ci.yml`. **No application code**, no
  migration, no dependency change, no production impact — nothing in this entry reaches a deploy.
- **Gate: the CI run itself, cited rather than a local paste** — the first thing the new tech-debt
  entry asks for. Run [`31994101871`](https://github.com/pedram-kh/Engine/actions/runs/31994101871)
  on `c9becb3c`: **all four jobs green** — `Backend (Pint + Larastan + Pest)`,
  `Frontend (lint + typecheck + unit)`, `E2E — main SPA (Playwright)` and
  `E2E — admin SPA (Playwright)`. This is the first fully green pipeline since 2026-08-11, and the
  first time either E2E job has run in that window.

#### Follow-through (2026-08-17, same day) — the ritual gap gets closed, and item 2 is adopted rather than deferred

The finding above was a **process** gap, not just a missing env var — three chunks called a push clean
on a local board while CI disagreed, because nothing in the loop ever looked. Both fixes land docs-only,
same day, rather than sitting in `tech-debt.md` waiting for a trigger:

- **CI-green is now part of the push, codified as `PROJECT-WORKFLOW.md` §5.41** and the matching line
  in `WORKING-PROCESS.md` §8: a push is not complete until the CI run **at the pushed tip** is green
  and its run URL is cited in the close-out. The local gate board stays the pre-push evidence; CI is
  the post-push confirmation — a separate environment proving the same claim holds somewhere other
  than the machine that made it. A red CI at the tip **reopens the chunk**, full stop, including when
  the failure looks unrelated to the diff.
- **Tech-debt item 2 — the hermetic-suite assertion — shipped rather than waiting.** A new CI step,
  `Prove hermeticity — Pest with NO apps/api/.env present`, runs the real Pest suite in the one window
  where `.env` genuinely does not exist yet: right after `composer install`, before the "empty `.env`"
  step that follows it. Checkout never includes `.env` (gitignored) and nothing upstream writes one, so
  a defensive `test ! -f .env` guard in the same step fails loudly if that ever stops being true — the
  exact shape of regression that let AH-070's cause hide for five days. Verified locally first: parked
  the real `.env`, neutralised the machine's ambient AWS config, and ran the identical command CI now
  runs — exit `0`, `2522 (warnings) / 1 passed`, zero assertion failures, matching the pinned suite's
  real outcome with literally no `.env` file present, not even an empty one. `.env` restored
  byte-for-byte by SHA-256 afterward.
- **Item 3 (branch protection requiring the check) stays open** — a GitHub repo-settings change, not a
  code or docs change, so it is Pedram's to make. `tech-debt.md`'s entry is marked partially resolved
  rather than closed, so that item does not silently disappear.
- **The new rule caught something on its own first push — a real one, not a rehearsal.** The
  docs-citation commit (`a7900152`) got its own CI run per the "push triggers on every commit to
  `main`" behaviour, and it was **red**: `Tests\Feature\Modules\Campaigns\CampaignJobsBoardListingTest`
  failed asserting two real timestamps were identical, one second apart. Per the standard just
  written, this reopened the follow-through rather than being waved off as "unrelated to the diff" —
  which it looked like, and which is exactly the case the rule exists for.
  - **Root cause, verified before touching anything:** the test asserted `listed_at` stays pinned to
    its FIRST value across an off→on→off→on cycle, calling that "the once-only stamp that keeps the
    fan-out idempotent." `CampaignController::update()` and the AH-058 `jobs-board-c3-review.md` (D4)
    both document the opposite on purpose — `listed_at` is display-only recency metadata, re-stamped
    on **every** false→true flip — and the fan-out's real once-only guarantee is an entirely separate
    mechanism, the `campaign_job_notifications` stamp table, which `JobPostedFanOutService` consults
    and `listed_at` never touches (independently covered by `JobPostedFanOutTest`'s "sends nothing
    when a campaign is delisted and RE-LISTED"). The test's assertion was simply wrong, and had only
    ever passed because three fast HTTP requests almost always land inside the same wall-clock
    second — until a slower CI runner finally crossed one, five days after AH-070's own fix, on a
    push that touched neither this test nor this code.
  - **Fix:** corrected the test to assert the actual, documented behaviour (`listed_at` refreshes on
    relist) using `Carbon::setTestNow()` across the flip sequence instead of real time, so it is both
    correct and no longer clock-dependent. No production code changed — the implementation matched
    its own docs the whole time. Verified: the one test in isolation, the full file (36/36), then the
    full backend suite (**2522 passed, 1 skipped, 9369 assertions**) locally before pushing again.
  - **Touched:** `apps/api/tests/Feature/Modules/Campaigns/CampaignJobsBoardListingTest.php` only.
- **Gate: this follow-through's own CI run, cited per the rule it just wrote — the first close-out
  under the new standard, and the first time the rule paid for itself the same day it was written.**
  Run [`31995541154`](https://github.com/pedram-kh/Engine/actions/runs/31995541154) on `a7900152`:
  all four jobs green, including the new hermetic step, but the pushed tip's **own** run
  ([`31996047330`](https://github.com/pedram-kh/Engine/actions/runs/31996047330) on `e9a41917`) was
  red on the unrelated flake above. The fix landed as its own commit, and the run for **the actual
  final pushed tip** is [`31996823818`](https://github.com/pedram-kh/Engine/actions/runs/31996823818)
  on `7d826dea`: **all four jobs green** — `Backend (Pint + Larastan + Pest)`,
  `Frontend (lint + typecheck + unit)`, `E2E — main SPA (Playwright)`, `E2E — admin SPA (Playwright)`.
  This is the tip this entry's close-out cites, per the rule it is closing out under.
- **Touched:** `docs/PROJECT-WORKFLOW.md`, `docs/WORKING-PROCESS.md`, `docs/tech-debt.md`,
  `.github/workflows/ci.yml`. Docs-only plus one CI step; no application code, no migration, no
  production impact.

### AH-069 · Not every campaign asks the creator to post — approval can be the finish line, per campaign

- **Status:** Landed. Full chunk loop (inventory → kickoff → plan-pause → build), so the detail lives
  in its own review file and this entry is the pointer.
- **Commit:** `451388f1` — `feat(campaigns): let a campaign end at draft approval when creators do not post (AH-069)`,
  plus the docs commit carrying this entry, the review file, the `deploy-log.md` PENDING entry, two
  `tech-debt.md` entries, the Sprint-10 spec pointer and the resumption refresh.
- **Date:** 2026-08-16
- **Why:** the assignment lifecycle had exactly one ending — the creator posts the deliverable and
  the post is verified. Real campaigns do not all work that way: for a hand-off deliverable (an asset
  the brand publishes itself, a white-label edit, a stock shoot), the approved draft **is** the
  delivery, and the platform was making creators stare at a "Mark as posted" form for a post that
  will never exist. Client ask (B) of Draft Workflow v2.
- **What:** a per-campaign toggle, **"Deliverables are posted by creators"**, on the create form and
  the Settings tab. When it is off, approving a draft chains a second transition in the **same**
  transaction and lands the assignment on a new terminal state, `completed_on_approval`; the board
  stops rendering the Posted column; the creator gets a green completion banner instead of a post
  form; the posting deadline is never stamped and the overdue scan never flags it. When it is on —
  which is every campaign that exists today — nothing changes at all.
- **Touched:** `apps/api` — new migration, new `AssignmentStatus` case + `AuditAction` verb +
  `NotificationType` + mailable and Blade view, `CampaignAssignmentStateMachine`,
  `CampaignAssignmentReviewController`, `CampaignController`, both campaign requests,
  `CampaignResource`, `Campaign` + factory, `SendAssignmentNotifications`, `WriteSystemMessage`,
  `BoardResource` / `BoardController` / `BoardCardService` / `BoardDefaults`, `OverdueScanService`,
  `CampaignInvitationService`, `CreatorAssignmentDraftController`, `JobLifecycleState`,
  `lang/*/campaigns.php` × 24, one new test-helper endpoint. `apps/main` — `CampaignForm.vue`,
  `CampaignCreatePage.vue`, `CampaignDetailPage.vue`, `CreatorAssignmentDetailPage.vue`,
  notification templates, `app.json` / `creator.json` / `notifications.json` × 24, a new Playwright
  leg. `packages/api-client` — campaign and notification types.
- **Decisions (D1–D9 locked at kickoff; Q1–Q8 ruled at plan-pause):** **Q1 killed the backfill
  command** the kickoff had specified — the column defaults to `true` instead, which is exactly what
  the command would have written, with no window in which live campaigns read OFF. That left a
  deliberate **two-layer default**: the DB default is `true` (the safety floor for anything that
  doesn't name the field — API, factories, seeders), the create form pre-sets `false` and always
  sends it explicitly (the product decision). **D3's chain runs inside the review path's existing
  transaction** — both audit rows or neither — and drops AH-042's `withoutGlobalScope` read, which
  would have been cargo here: the campaign is route-bound and already authorised. **D6's Posted
  column is a render filter, never a row deletion**, and flipping to OFF while cards sit in Posted is
  refused with a 422 naming the creators. **D7's banner is a third branch**, not a widened
  `isVerified` — the copy assertion exists because a banner that says "verified" about a post that
  does not exist is the specific lie this chunk could most easily have told.
- **The listener sweep found nothing to suppress.** All seven `AssignmentTransitioned` consumers were
  put on paper before code (the AH-043 lesson). Five are untouched because their own verb gates
  already exclude a verb they have never seen; two opt in deliberately. `DispatchPostedContentVerification`
  needed no guard for the same reason, and that is pinned rather than assumed.
- **Risk line: PROD-DATA RISK: LOW–MEDIUM**, re-derived down from the kickoff's MEDIUM. The plan's
  MEDIUM rested on the backfill window; Q1 removed the window and the data mutation with it. One
  additive column, catalogue-only, no existing row read or rewritten, no board row deleted, no
  historical notification or audit row touched. The sharp edge that remains is the new terminal
  state: nothing in the application can leave it. Mail copy moved in all 24 locales, so the
  **queue-worker restart obligation applies**; deploy order is **migrate only**, no command.
- **Q7, inherited in writing by Sprint 10:** `completed_on_approval` joins `isPaymentEligible()`,
  which means a payable assignment on this campaign type may have **no `campaign_posted_content` row
  at all**. Any payment code that reaches for the posted-content record must treat its absence as
  normal. Recorded in the review file and pointed at from `tech-debt.md`.
- **Break-reverts:** eight mutations, each reddening the test it was aimed at, each restored
  byte-for-byte by SHA-256. Two of them are worth the ink: the enum case with no `JobLifecycleState`
  family arm reddens **PHPStan before any test runs**, and in the two `posting_due_at` mutations the
  toggle-ON sibling test correctly stayed green — the §5.34 pair proving the guard is narrow is a
  different test from the one proving it works.
- **Gates:** backend **2522 / 1 skipped** (9368 assertions), PHPStan level max **0 errors**, Pint
  clean; `apps/main` **1500 / 154 files**, `apps/admin` **449 / 53**, api-client **204 / 9**;
  typecheck clean, ESLint 0 errors; the new E2E leg green with **flaky-10 at 10/10**; **full
  Playwright 28/28, first pass** — the suite is one spec larger (this chunk's leg), and the
  `2fa-enrollment-and-sign-in` cold-start flake that AH-064/066/068 each had to re-run passed first
  this time, recorded as an observation rather than a fix.
- **The E2E limit, stated:** the new leg covers the toggle-**OFF** lifecycle end to end, through the
  real Settings switch. The posting path — approve → post → verify — remains the named pre-existing
  gap it was before this chunk.
- **A standing rule came out of this chunk, and rides its close commit.** Q1's reasoning — that the
  danger in a backfill is the unattended window, not the write — was generalised: **migrations modify
  SCHEMA ONLY, no data writes in a migration file, ever, with no exception clause.** Every data change
  is a separate guarded, idempotent, `--dry-run`-able command run deliberately post-migrate and named
  in the deploy-log entry. Amended in `PROJECT-WORKFLOW.md` §5.40, `WORKING-PROCESS.md` §5, the deploy
  runbook's migrate step, and `08-DATABASE-EVOLUTION.md` (whose "Deploy 2 — backfill" examples now
  read explicitly as commands). This **removes the previous narrowly-scoped-backfill allowance**;
  AH-041's in-migration board backfill was its last use and is **grandfathered, not precedent**.
- **Status of the review:** **Closed — approved** by independent review, 2026-08-16.
- **Ref:** [`draft-posting-toggle-review.md`](draft-posting-toggle-review.md) · plan
  [`draft-posting-toggle-plan.md`](draft-posting-toggle-plan.md) · inventory
  [`draft-workflow-v2-inventory.md`](draft-workflow-v2-inventory.md). With AH-068 (ask A), this
  **closes Draft Workflow v2**.

### AH-068 · Draft rounds are numbered and visible — one "Draft {n}" vocabulary across five surfaces, the creator's own review trail, and the round in the cycle's notifications

- **Status:** Landed. Full chunk loop (inventory → kickoff → plan-pause → build), so the detail lives
  in its own review file and this entry is the pointer.
- **Commit:** `36fa454` — `feat(drafts): number the review rounds and say so on every surface (AH-068)`,
  plus the docs commit carrying this entry, the review file, two `tech-debt.md` entries and the
  resumption refresh.
- **Date:** 2026-08-16
- **Why:** the review cycle has always kept every round — one `campaign_drafts` row per submission at
  `version = max + 1`, closed in place by its own `review_feedback` + `reviewed_at`. It just never
  **said so**. One surface called a round "Version 3", the next "Draft v3", a third "Pending review";
  the creator could not read the feedback their own browser had already been sent; and no
  notification or email named the round it was about. Client ask (A) of Draft Workflow v2.
- **What:** **"Draft {n}" everywhere**, in five status-bearing forms
  (`Draft 2 — awaiting review / changes requested / approved / not accepted / submitted`), resolved
  through one shared helper so five surfaces cannot drift. The creator's history rows gain the
  agency's feedback and `Reviewed {date}`. The two review-cycle mails and the four in-app
  notification types carry the round, read off the event context the domain already emits.
- **Touched:** `apps/main` — `CreatorAssignmentDetailPage.vue`, `ReviewDraftDrawer.vue`,
  `DraftsTab.vue`, `BoardCardDrawer.vue`, `NotificationCenter.vue`, new
  `modules/campaigns/draftRounds.ts`; `app.json` / `creator.json` / `notifications.json` × 24.
  `apps/api` — `SendAssignmentNotifications.php`, both draft mailables, their two Blade views, new
  `Mail/Concerns/CarriesDraftRound.php`, `lang/*/campaigns.php` × 24. **No migration, no route, no
  resource shape, no gate, no enum case, no flag, no api-client type.**
- **Decisions (D1–D6 locked at kickoff; Q1–Q8 ruled at plan-pause):** the round **is**
  `campaign_drafts.version` — no counter column, pinned structurally. **Q1 → the conditional round
  detail**, not a `{version}` body placeholder: every notification row already in production was
  written without a `version`, and a body placeholder would have left a hole in all of them. **Q2 →
  omit-when-absent**, so a direct state-machine call cannot invent a round number. **Q3 → five
  composite keys with an `{n}` param**, never template-side concatenation — Hungarian ships
  `{n}. vázlat — ellenőrzésre vár`, which is the argument. **Q6 → unify the copy, keep both key
  paths**: D2's "one vocabulary" was reinterpreted per §5.32 as what users read, not key topology, so
  the Sprint-9-c2 namespace split that fixed a real harness key-miss survives. **Q8 → the two new
  §5.3 mail render tests stay in this chunk**, because shipping changed mail copy with no render test
  is the exact false-green §5.3 exists to prevent.
- **The §5.3 gap this closed.** Both draft mailables shipped in Sprint 9 Chunk 2 with **queue
  assertions only** — three specs, every one a `Mail::assertQueued(...)`, which renders nothing. Two
  new files (40 tests) now render subject and body across six locales plus the flaky 10, assert the
  three outcomes produce three genuinely different bodies, assert the no-round shape reads as a
  complete message, and pin the emitted deep link, **which was pinned nowhere before**. The
  still-uncovered mailables get a `tech-debt.md` entry rather than a drive-by fix.
- **Risk line: PROD-DATA RISK: LOW.** No migration, no schema change, no column, no backfill, no
  one-shot, no scheduled job, no new API field. The only new runtime write is **one additive key in
  the `data` bag of newly-created notification rows**. The one live-data consequence — historical
  notification rows rendering with a hole — was designed around rather than accepted, and is pinned
  by a pre-AH-068-shape fixture asserted byte-identical. Mail copy changed in all 24 locales, so the
  **queue-worker restart obligation applies** on deploy.
- **D6 evidenced twice.** Thirteen paths zero-diff by command output (state machine, both
  controllers, both draft resources, every `Campaigns` enum, the `Notifications` and `Audit` modules,
  migrations, routes, Boards, api-client, admin), **plus** an executable parity test driving
  submit → changes → resubmit → approve through the real endpoints and pinning every row, status and
  audit verb. Two mutations confirmed both pins load-bearing, with byte-identical SHA-256 restores.
- **Gates:** backend **2438 / 1 skipped** (9077 assertions), PHPStan level max **0 errors**, Pint
  clean; `apps/main` **1485 / 152 files**, `apps/admin` **449**, api-client **204**; typecheck clean,
  ESLint 0 errors; every parity spec green; **full Playwright 27/27 effective** (26 first-pass plus
  the documented `2fa-enrollment-and-sign-in` cold-start flake, green on isolated re-run — the same
  flake class AH-064 and AH-066 both recorded). The E2E suite is claimed as
  the standing pre-push **gate, not as coverage** — no spec asserts a string this chunk renames and
  none traverses the draft cycle.
- **Ref:** [`draft-rounds-review.md`](draft-rounds-review.md) · plan
  [`draft-rounds-plan.md`](draft-rounds-plan.md) · inventory
  [`draft-workflow-v2-inventory.md`](draft-workflow-v2-inventory.md).
  **Chunk B (the per-campaign posting toggle) shipped separately as AH-069** — ask (B) of the same
  inventory, one chunk later.

### AH-067 · `composer install` was silently rotating the production `APP_KEY` — the hook is gone, and it's pinned

- **Status:** Landed
- **Commit:** `b13ee71` — `fix(api): stop composer install from rotating the production APP_KEY (AH-067)`
  (the fix + the pinning test). Docs (this entry, the deploy-log incident record, the runbook and
  process-doc notes, the tech-debt entry) land in a separate, docs-only commit — see this file's
  header commit list at push time.
- **Date:** 2026-08-11
- **Why:** during the AH-065/AH-066 deploy, `composer install --no-dev` triggered an `APP_KEY`
  rotation in production, taking MFA down platform-wide. The full incident — symptom, timeline,
  recovery, outcome — is recorded verbatim in
  [`deploy-log.md`](../runbooks/deploy-log.md)'s 2026-08-11 entry, "Anything unexpected"; this
  entry covers the **fix and the pin**, not a second copy of the incident narrative.
- **What:** `apps/api/composer.json`'s `post-install-cmd` carried both
  `"@php -r \"file_exists('.env') || copy('.env.example', '.env');\""` and
  `"@php artisan key:generate --ansi"`. Stock Laravel doesn't have a `post-install-cmd` at all —
  those two commands belong to `post-root-package-install` and `post-create-project-cmd`
  respectively, hooks Composer fires **once**, at `composer create-project` scaffolding, never
  again. This project's `post-install-cmd` fired on **every** `composer install`/`update`,
  including a production deploy's `composer install --no-dev`. Both commands were already present,
  correctly scoped, in the once-only hooks — so the fix is a straight **removal** of the duplicate
  four lines from `post-install-cmd`, not a move; nothing a fresh `composer create-project` needs
  is lost.
- **Provenance — this had been visible for a long time and never read as a production risk.**
  `docs/reviews/sprint-1-chunk-7-1-review.md` (Sprint 1) already notes in passing that "the
  composer post-install hook runs `php artisan key:generate` before migrations" — as a _CI_
  observation, where a fresh throwaway `APP_KEY` every run is invisible and harmless. The same
  hook, on the same trigger, is catastrophic the moment it runs against a live database instead of
  a disposable CI one. Nobody connected the two contexts until this deploy did it for real.
- **Touched:** `apps/api/composer.json` (4-line removal), new
  `tests/Feature/Core/ComposerInstallHooksTest.php`. **No migration, no route, no Resource/Controller
  change, no i18n key** — this is install-time tooling, not application code.
- **The pin, source-scan style.** `ComposerInstallHooksTest` parses `composer.json` and asserts,
  for every command under `post-install-cmd`, `post-update-cmd`, and `post-autoload-dump` (the
  three hooks Composer fires on **every** install/update): no occurrence of `key:generate`, no
  occurrence of `.env`. A counter-test asserts the **opposite** for the once-only hooks —
  `post-create-project-cmd` still calls `key:generate`, `post-root-package-install` still
  bootstraps `.env` — so the fix can't be read as "delete these commands everywhere," which would
  quietly break a fresh scaffold. Break-revert: re-added the two lines to `post-install-cmd`,
  watched the first test go red naming the exact violation, reverted, confirmed green.
- **Risk line:** touches install-time **tooling** — not a migration, not an API/resource shape,
  not a validation rule, not a gate/policy, not a notification/mail path, not an i18n keyset, and
  none of the platform's named pinned surfaces. The **production impact of the underlying bug**
  was severe (MFA down platform-wide); the **fix itself** is a same-day, zero-runtime-code, 4-line
  removal with a pinning test — the risk asymmetry between the incident and the fix is the point.
- **Docs:** `production-queue-worker.md` §8 step 2 now names the composer install step explicitly
  and notes the hooks are verified inert (pointing at this incident);
  `WORKING-PROCESS.md` §5 and `PROJECT-WORKFLOW.md` §5.40 both gain the standing rule — install-time
  tooling must never mutate secrets or `.env`. Tech-debt gains a **separate, still-open** entry:
  `APP_KEY` living in exactly one `.env` file on one volume is a distinct structural gap this fix
  does not close (it stops the key from rotating unexpectedly; it doesn't give the key a second,
  durable copy). `RESUMPTION-TEMPLATE.md`'s Open threads references both.
- **Gates:** `apps/api` — the two new tests pass (16 assertions), break-revert confirmed red on the
  violation and green on the fix; full `composer stan`/`pint`/`test` run below.

### AH-066 · The campaign-invite and talent-pool pickers search the roster server-side — the 100-row page was also the alphabet's ceiling

- **Status:** Landed
- **Commit:** `6cdf0a5` — `fix(pickers): search the roster server-side so every creator is reachable`.
- **Date:** 2026-08-11
- **Why:** Pedram could not find a connected creator ("Rita") in the campaign invite dialog's
  search box, despite the creator being rostered with the agency.
- **What:** `InviteCreatorsDialog` and `AddCreatorsToPoolDialog` fetched **one 100-row page** of
  the roster on open and filtered it **client-side**. 100 is also the server's hard page cap and
  neither dialog asked for page 2, so on a roster past that size the alphabet's tail was not
  merely hard to search — it was **never fetched**, unreachable by scrolling and impossible to
  invite. The agency that reported it has **176 creators**, leaving 76 uninvitable. Both dialogs
  now send `?q=` debounced at 300ms, mirroring the pattern `CreatorRosterPage` already used, with
  a sequence guard so a slow early response cannot overwrite a newer one.
- **Touched:** `apps/main` — `modules/campaigns/components/InviteCreatorsDialog.vue` + new spec,
  `modules/pools/components/AddCreatorsToPoolDialog.vue` + spec,
  `modules/roster/pages/CreatorRosterPage.vue` + spec. **No backend diff, no route, no migration,
  no i18n key** — `rosterApi.list`'s `q` param already existed and was simply never wired into
  these two callers.
- **Pre-existing, and old.** Neither dialog is arc work. `InviteCreatorsDialog` dates to `5b3d711`
  (2026-06-05, Sprint 8 Chunk 2); `AddCreatorsToPoolDialog` to `2484357` (2026-06-04) — both two
  months before the Jobs Board arc (AH-053, earliest 2026-07-24) and before every deploy on
  record, including the 2026-07-26 AH-051/052 deploy. The 100-row ceiling shipped on day one of
  each dialog and survived at least two production deploys before anyone hit an agency large
  enough to expose it.
- **Three fixes fall out of the one root cause.** The **empty states split**: a search matching
  nothing now renders no-match rather than the generic no-roster state, which also stops the
  search field itself being unmounted mid-edit — the old behaviour trapped the user by removing
  the box they were typing in. **`clearable` writes `null`**, which the `.trim()` reads
  downstream threw on; the search ref is nullable now in all three components, read through one
  trimmed accessor. And moving to server-side search meant the **pool dialog's hard-blacklist
  confirm** could no longer resolve a selected creator against rows that had scrolled out of the
  current query — `rosterById` changed from a computed (current page only) to an
  **accumulating map** across every query the dialog has run since opening, so a creator selected
  under an earlier search term still trips the blacklist gate. Skipping that gate silently is a
  safety regression, not a cosmetic one.
- **Risk line, explicit per surface named:** no migration, no API/resource-shape change (both
  dialogs call the pre-existing `rosterApi.list({ q })`, unchanged shape), no validation rule, no
  gate/policy, no notification/mail path, no i18n keyset — the "Showing X of Y" hint Pedram was
  offered was explicitly declined. None of the named pinned surfaces (jobs-board predicate,
  listing gate, application endpoints, board column negatives, D5 mapping, the pixel mount, the
  glow-token contract) are touched; grepped both architecture-spec directories for either
  component and for `CreatorPolicy` and found no reference. It **does** sit under two
  E2E-traversed surfaces: `AddCreatorsToPoolDialog` (`talent-pools.spec.ts`, asserts
  `add-creators-row-*`) and `CreatorRosterPage` (`roster-search-and-affordances.spec.ts`) — both
  green on the full run below.
- **Adjacent to, but not caused by or a workaround for, the missing `campaign_applications`
  GRANTs.** The invite this dialog completes ends in `CampaignAssignmentController::store`, which
  unconditionally calls `settlePendingApplication()` against `campaign_applications` in the same
  transaction. If those GRANTs are still missing on production, an invite sent through this
  now-fixed picker hits the same `SQLSTATE[42501]` already reported — that exposure sits on the
  invite endpoint itself and predates this fix entirely. This change widens **who is reachable to
  invite**; it does not change **what happens** once an invite is sent, so it neither depends on
  nor repairs the GRANTs gap. Unrelated to `APP_ENV=local` on the same grounds — nothing here
  reads environment or debug configuration.
- **Test-gap closure.** `InviteCreatorsDialog` had **zero spec coverage at any layer** —
  no unit test, no E2E traversal — before this fix. That absence is precisely how a
  76-creator-invisible bug shipped and stayed invisible through two deploys; it gets nine tests
  now (`InviteCreatorsDialog.spec.ts`, new), covering the debounced query, reaching creators past
  page one (the original bug, reproduced and then fixed), both empty states, `clearable`, and
  stale-response ordering. The pool dialog's existing D-5 test — which had pinned the client-side
  filter that **was** the bug — is rewritten against the server-side behaviour, plus new tests for
  the accumulating blacklist map. `CreatorRosterPage.spec.ts` gains one test for the `clearable`
  crash. Break-revert on each: restoring the client-side filter reddens five invite specs;
  reverting the accumulating map reddens the blacklist-confirm test; restoring the bare `.trim()`
  reddens the roster page's clear spec.
- **Gates:** `apps/main` Vitest **1457 / 151 files** (incl. `i18n-locale-parity.spec.ts`, green —
  no locale file was touched); typecheck clean; ESLint 0 errors (2 pre-existing warnings, both in
  files this change does not touch). Full Playwright, dev stack cold-started for the run: **27/27
  effective** — 26 green on the first pass, one unrelated cold-start flake
  (`2fa-enrollment-and-sign-in.spec.ts`, spec #19 — a locator timeout in 2FA enrollment, which
  shares no code with either dialog) green on isolated re-run, matching the flake class AH-064
  already documented. No spec's assertions were altered to reach green. `apps/admin` carries no
  diff from this change and was not re-run. No Pest / Pint / PHPStan: `apps/api/**` untouched.

### AH-065 · Agency-side `CreatorPolicy` checks stop gating on `users.type` — membership is the only authority on the agency side

- **Status:** Landed
- **Commit:** `df1c56c` — `fix(creators): authorise agency teammates by membership, not users.type`.
- **Date:** 2026-08-10
- **Why:** Pedram found a production agency admin whose account read `type = creator` and asked
  whether that was correct, having assumed agency admins were always `agency_user`-typed.
- **What:** It is correct, and it is the **common** case, not an edge one: the public sign-up form
  is the platform's only sign-up path and always stamps `UserType::Creator`
  (`SignUpService`); accepting an agency invitation later
  (`AgencyInvitationService::accept()`) adds the membership row but never flips `users.type`. A
  production query Pedram ran found **26 of 30** agency admins carrying `type = creator` this way.
  Three `CreatorPolicy` methods — `canSeeContactDetails`, `canMessageRelationship`, and the
  private `hasAgencyAccess` (backing `view`/`update`/`delete`) — nonetheless gated on
  `$user->type === UserType::AgencyUser` before ever consulting membership, so those 26 admins
  were denied contact details, relationship messaging, and creator profiles outright. The SPA's
  own `requireAgencyUser` router guard already treats membership as authoritative
  (`apps/main/src/core/router/guards.ts`); these three backend checks did not.
- **Touched:** `apps/api` — `Modules/Creators/Policies/CreatorPolicy.php` (the three methods),
  `Modules/Identity/Database/Factories/UserFactory.php` (new `creatorTypedAgencyMember` state, to
  reproduce the production shape in tests), `tests/.../CreatorPolicyTest.php`. **No migration, no
  route, no Resource/Controller shape change, no i18n key.**
- **Pre-existing, and old — not the Jobs Board arc's work.** The offending checks date to
  `5dc1e1f` (2026-06-28, "add contact details with connected-agency visibility") and `2656e5a`
  (2026-06-29, AH-010a messaging). Both predate the Jobs Board arc (AH-053, earliest 2026-07-24)
  by nearly four weeks and predate the 2026-07-26 AH-051/052 deploy as well — this bug shipped on,
  and survived, at least that one prior production deploy before this fix.
- **The fix:** accepted, active agency membership (`activeAgencyIds()`,
  already the mechanism behind every other agency-side check in this policy) is now the **sole**
  authority; the `users.type` guard is removed from all three methods rather than widened. The one
  narrowing: `canMessageRelationship`'s platform-admin exclusion, previously an accident of admins
  holding no membership row, is now an **explicit** `if ($user->type === UserType::PlatformAdmin)
return false;` — a guarantee should not depend on the accident that produced it.
- **Break-revert found a hollow test, not just a missing one.** The existing deny-path specs
  passed even before this fix — but only because no test seeded **any** membership anywhere, so
  "not a member of this agency" and "this agency has no members at all" were indistinguishable.
  Each now seeds a genuine member alongside the outsider being tested, and dropping the `user_id`
  filter in `activeAgencyIds()` reddens exactly the three abilities this fix touches — proving the
  new deny-path is real rather than coincidental. Confirmed separately: an empty membership list
  still firmly denies (`hasNonBlacklistedRelation()`'s `$agencyIds === []` early return is a
  round-trip saver on top of a `whereIn` that already compiles to `0 = 1`, not the actual gate).
- **Risk line, explicit per surface named:** touches a **gate/policy** (`CreatorPolicy`) —
  squarely that category. No migration, no API/resource shape (no Resource or Controller changed),
  no validation rule, no notification/mail path, no i18n keyset. None of the named pinned surfaces
  (jobs-board predicate, listing gate, application endpoints, board column negatives, D5 mapping,
  the pixel mount, the glow-token contract) are touched — grepped every consumer of
  `CreatorPolicy` and every architecture spec; the one adjacent reference,
  `CampaignApplicationListItemResource`'s docblock (`@see CreatorPolicy::canSeeContactDetails()`,
  AH-051), is a comment justifying an omission and calls no method — the applications list is
  unaffected. It does sit under one E2E-traversed surface: `creator-detail.spec.ts` exercises the
  contact-email visibility this policy gates, unaffected in practice because that spec's fixture
  is already `agency_user`-typed.
- **Not related to the missing `campaign_applications`/`campaign_job_notifications` GRANTs or to
  `APP_ENV=local`.** Different tables (`agency_memberships`, `creators`), different subsystem, no
  dependency on environment or debug configuration either way. This is a genuine code fix to a
  pre-existing authorization defect, not a workaround for either open ops item.
- **Test-gap closure.** No test before this fix exercised a `creator`-typed user holding real
  agency membership — every prior fixture was either `agency_user`-typed or held no membership at
  all, so the widening this fix needed was invisible to the suite. `UserFactory::creatorTypedAgencyMember()`
  reproduces the production shape directly; `CreatorPolicyTest.php` adds cases for `view`,
  `canSeeContactDetails`, and `canMessageRelationship` for both a creator-typed member (must pass)
  and a creator-typed non-member (must still fail), plus a platform-admin-with-membership case
  proving the explicit exclusion holds. Break-revert as above.
- **Gates:** `apps/api` Pest **2391 passed, 1 skipped, 8771 assertions**; Pint passed; PHPStan
  (Larastan) — **no errors**. No Vitest/Playwright: `apps/main`/`apps/admin` carry no diff from
  this change.

### AH-064 · Meta Pixel on the sign-in page — scoped to one route, Advanced Matching off, un-gated by decision

- **Status:** Landed
- **Commits:** `ebcc50a` — `feat(auth): load the Meta Pixel on the sign-in page only`; `2153e9e` —
  `test(playwright): block Meta from every E2E run` (the close-out fix, below).
- **Date:** 2026-07-31
- **Why:** Pedram asked for the Meta Pixel on the login page, supplying the vendor snippet.
- **What:** A queueing loader (`metaPixel.ts`) mounted from `SignInPage`'s `onMounted` — **not**
  `index.html`, **not** `AuthLayout`, which is how the vendor snippet is normally installed. Advanced
  Matching is disabled before `init`. It fires with no consent gate and the pixel ID is hardcoded;
  both are Pedram's recorded decisions, not oversights.
- **Touched:** `apps/main` — `modules/auth/internal/metaPixel.ts` + spec (new), `SignInPage.vue` +
  spec. `apps/main` + `apps/admin` — `playwright/fixtures/test.ts` (new, both suites), all 20 spec
  files' `test` import, `tests/unit/architecture/e2e-third-party-blocked.spec.ts` (new). Docs —
  `tech-debt.md`. **No backend diff, no route, no i18n key, no migration.**
- **The placement is the security content of this entry.** The pixel reports the full document
  location with every event, and three sibling auth routes carry a **single-use credential in the
  query string** — `/auth/reset-password?token=…`, `/auth/verify-email`, `/auth/accept-invite`.
  Installed the normal way, in `index.html`, this would have sent password-reset and invite tokens to
  Meta. So the mount point is not a stylistic preference, and `SignInPage.spec.ts` **pins it** with
  the reason written into the test: a future refactor that "tidies" the loader up into the layout or
  the entry point re-opens the leak, and there is no way to notice it from the outside.
- **Automatic Advanced Matching is off**, via `fbq('set', 'autoConfig', false, id)` **before** `init`.
  Left on, the pixel scrapes recognised form fields and ships hashed values — and the form on this
  page is the login form, so the harvested field would be the user's email as they type it. The
  **ordering** is asserted, not just the call: `set` after `init` is silently a no-op, so the wrong
  order looks identical in review and does nothing.
- **The consent gap is a recorded decision, taken with the conflict on the table.** The pixel sets
  `_fbp`, a non-essential cookie; `docs/05-SECURITY-COMPLIANCE.md` §2.1 puts non-essential tracking
  behind consent and §2.7 requires a CMP in Phase 1; that CMP is Sprint 14 work and **does not exist
  in either SPA**. Catalyst is a UK entity, so PECR applies directly. This was raised as a hard
  stop-gate **before any code was written**, with the three options spelled out; Pedram chose to ship
  un-gated on `/sign-in` alone and log it. `tech-debt.md` carries it with the trigger "the Sprint 14
  consent banner lands" and the CSP/SRI conflict recorded alongside (SRI is **unachievable** here —
  Meta serves `fbevents.js` as a mutable file, so a pinned hash breaks on their next deploy).
- **The hardcoded ID.** No `VITE_META_PIXEL_ID`, so local development and staging report into the
  production pixel. Pedram's explicit choice when offered the env-var alternative; the fix is a
  one-line swap whenever that traffic needs separating.
- **What this entry got wrong, and the fix that closes it.** The consent shortcut was flagged and
  logged. **The pixel's E2E blast radius was not**, and it should have been: every spec in the main
  suite starts at `/sign-in`, so from `ebcc50a` onward **every E2E run fetched `fbevents.js` and
  registered the production pixel once per spec** — CI traffic in real analytics, and a third-party
  network dependency on the critical path of a suite that has nothing to do with analytics. Found at
  close-out by asking which specs traverse the changed surface, which is the check that should have
  run at build time. `2153e9e` fixes it: an **auto-applied** Playwright fixture aborts both Meta
  endpoints on the browser context, so no spec opts in and no future spec has to remember. It also
  makes each spec **prove** it — a `requestfinished` listener collects Meta URLs and the fixture
  asserts the list is empty after the body, and since an aborted route raises `requestfailed`
  instead, anything collected is a request that escaped. **The pixel code is untouched by the fix**,
  deliberately: the block belongs to the harness, so production still ships exactly what a reviewer
  reads in `metaPixel.ts`. Specs now take `test` from the fixture rather than `@playwright/test`, and
  an architecture spec pins that for **both** suites — importing from the package yields an unblocked
  context and silently resumes calling Meta with everything green. `apps/admin` has no pixel and
  carries the fixture anyway, because "applied to e2e-main, not to e2e-admin" is precisely what
  reproduced the DB-isolation incident on 2026-07-13.
- **Verified both directions.** The suite being green proves nothing _finished_; it does not prove the
  block ever fired. A throwaway spec (run, then deleted) confirmed the positive: on `/sign-in`,
  `connect.facebook.net/en_US/fbevents.js` is **attempted and aborted**, zero Meta requests finished.
  Blocking the loader stops the chain at the root, which is why one abort replaces the two requests
  observed before the fix.
- **Gates:** `apps/main` Vitest **1444 / 150 files**; `apps/admin` **449 / 53**; both typechecks
  clean; ESLint 0 errors; **full Playwright green in both suites** with the dev stack down — main
  27/27 effective (one documented cold-start flake, green on isolated re-run), admin 2/2 — and **zero
  requests to Meta across the whole run**. No Pest / PHPStan / Pint: `apps/api/**` is untouched.

### AH-063 · The sign-in landing's marketing tail — creator-guide CTA, marketing footer, and the interactive monogram

- **Status:** Landed
- **Commits:** `ceb15f0` — `feat(auth): creator-guide CTA and marketing footer on the sign-in landing`;
  `6d970a8` — `chore(auth): add the creator guide PDF served by the sign-in landing`; `f62529e` —
  `fix(auth): seat the footer monogram in flow and link out to the marketing site`; `6ddad53` —
  `feat(auth): rebuild the footer monogram with the live site's glass card and motion`; `63f1d8d` —
  `test(auth): pin the --auth-glow-gradient full-strength contract` (the close-out tripwire, below).
  Split by **eyes-on round**: `ceb15f0` is the build, `f62529e` and `6ddad53` are two successive
  passes answering what Pedram saw on screen, and the PDF stands alone because a 5.6 MB binary in a
  code commit makes the diff unreadable.
- **Date:** 2026-07-31
- **Why:** The rebrand Figma gave the login page a creator-guide block and the marketing site's
  footer. Neither existed, and the monogram in the footer is a signature brand moment on
  catalyst-growth.com that the SPA rendered as a flat shape.
- **What:** Two sibling components rendered **only in hero mode** (`CreatorGuideCta`,
  `AuthMarketingFooter`), an interactive monogram (`AuthFooterMonogram`) rebuilt from the live site's
  SVG with orbit and sheen animation plus cursor-driven 3D tilt and glare, a link table
  (`footerLinks.ts`) owning the inert-vs-anchor branch, the guide PDF, 12 i18n keys across 24 locales,
  and three design tokens.
- **Touched:** `apps/main` — `modules/auth/layouts/AuthLayout.vue`; `modules/auth/components/` gains
  `AuthMarketingFooter.vue`, `CreatorGuideCta.vue`, `AuthFooterMonogram.vue`, `footerLinks.ts`,
  `monogramTilt.ts`, each with a spec; `modules/auth/assets/catalyst-monogram.svg` +
  `assets/guide/guide-card-{1,2,3}.webp`; `public/creator-guide.pdf`; `core/i18n/locales/{24}/auth.json`;
  `tests/unit/architecture/auth-layout-shape.spec.ts`. `apps/admin` —
  `modules/auth/layouts/AuthLayout.vue` (the compensating dim, below). `packages/design-tokens/tokens.css`.
  **No backend diff, no route change, no migration.**
- **The token change is a semantics change, and it fans out across both SPAs.**
  `--auth-glow-gradient` used to carry its strength **baked into the stops** (`rgba(…, 0.2)`); it is
  now the aurora at **full strength**, and every consumer dims it itself with `opacity: 0.3`. That
  had to happen because the footer's radial bloom masks the gradient and needs it undimmed. Both
  references agree on 30% (the Figma overlay and the live site's own band), so the old `0.2` was also
  wrong against the comment that claimed 30%. All three consumers — both SPAs' `AuthLayout.vue` and
  the new footer — carry the compensating declaration.
- **That fan-out check happened at close-out, not at build time, and that is the process note.**
  Changing a token's meaning in `packages/design-tokens` is a cross-app contract change; it was
  treated as part of the footer work and never flagged. The outcome was correct — all three consumers
  were right — but correctness rested on someone remembering the admin SPA, and a fourth consumer
  that forgot would render the aurora **~5× too bright** with every gate green. Nothing pinned it:
  `aurora-surfacing.spec.ts` only asserts the variable is _referenced_, `no-hard-coded-colors.spec.ts`
  only forbids hex literals, and the design-tokens spec covers no `--auth-*` token. `63f1d8d` closes
  it with a tripwire pinning **both halves** of the contract — the token carries no alpha, and every
  consumer declares `opacity` in the same rule — and it **discovers** consumers by scanning both
  SPAs rather than listing them, so a fourth is covered when it is written rather than when someone
  remembers the file. Break-revert: dropped `opacity: 0.3` from the admin `AuthLayout`, watched it go
  red naming that file across the SPA boundary, restored it. **The generalisable lesson: a shared
  token whose _meaning_ changes is a fan-out event and belongs in a flag, and "I checked all the
  consumers" is a claim that should be a test.**
- **`v-html` is introduced here under a suppression, and the justification is in the file verbatim:**
  _"Build-time asset with no runtime input, so there is nothing to sanitise. It must be inlined for
  the CSS to reach inside it."_ The markup is a `?raw` SVG import resolved at build time; nothing
  user-supplied can reach it, and inlining is what lets the scoped CSS animate the artwork's internals
  (`:deep` throughout, since v-html content carries no scope attribute). It is nonetheless a **new
  suppression of an XSS rule on the unauthenticated login page**, which is why it is recorded here
  rather than left as a code comment. It is also why `no-hard-coded-colors.spec.ts` stays green: the
  colour literals moved into the `.svg` asset, which that spec does not scan — a real, if benign, hole
  in that gate's reach.
- **The `AuthLayout` ceiling was raised 215 → 240, with the note the spec demands.** The spec's own
  docblock requires a chunk-scoped justification on any raise, and it names the Figma nodes: the two
  blocks are sibling components with their own coverage, and the layout gained **only** two imports,
  two `v-if="isHero"` tags and the spacing rules that place them — including the negative margin that
  lets the footer bleed past the layout's 24 px gutter. **No `<script setup>` logic was added**;
  `isHero` is still the only computed, so the no-function and no-multi-statement-arrow guards hold
  unchanged. The ceiling exists to keep the layout a structural shell, and it still is one.
- **Decisions:** **Hero mode only** — the marketing tail is for the landing, not for every auth
  route. **The tilt maths live in `monogramTilt.ts`**, extracted as a pure function precisely so the
  interactive behaviour is unit-testable; jsdom cannot verify the rendered transform, but it can
  verify the numbers. **`prefers-reduced-motion` is honoured** for orbit, sheen and tilt alike.
  **Footer links point at catalyst-growth.com** through one table, with the inert-vs-anchor branch
  owned in one place so a not-yet-supplied URL renders as text rather than a dead link.
- **Tech-debt logged:** the **5.6 MB PDF ships inside the SPA bundle** rather than from a CDN. It is
  served unauthenticated from the busiest page the product has, it is copied into `dist/` on every
  build, and at 5.6 MB (down from a 12 MB export via Ghostscript) it is the largest artefact in the
  repo. Nothing is broken — `public/` assets are not bundled into JS, so first paint is unaffected —
  but `catalyst-engine-public-prod` already exists as the CloudFront-fronted public bucket, and this
  is exactly the asset class that belongs there.
- **Gates:** `apps/main` Vitest **1444 / 150 files**; `apps/admin` **449 / 53**; typechecks clean;
  ESLint 0 errors (the 2 `vue/no-v-html` warnings are the pre-existing onboarding pair, not this
  one — the new suppression is inline); **locale parity green across all 24 locales**, with the 12 new
  keys verified present in every locale and their **values** audited against English in the flaky 10
  (the only three EN-identical values are `footer.nav.blog = "Blog"` in hu, mt and ro, which is the
  correct word in all three — a loanword, not a fallback); full Playwright green.
- **Spec changed to stay green:** `auth-layout-shape.spec.ts` only, `MAX_LINES` 215 → 240, justified
  above. No spec was weakened, skipped or relaxed; every other touched spec **gained** tests.

### AH-062 · Tall card stacks scroll instead of squashing

- **Status:** Landed
- **Commits:** `ee8a917` — `fix(boards): let tall card stacks scroll instead of squashing the cards`
- **Date:** 2026-07-31
- **Why:** Past a screenful, a board column compressed its cards to fit the viewport instead of
  scrolling, so every card in a tall stack became unreadable rather than the last one being below the
  fold.
- **What:** `flex: 0 0 auto` on the list's children, in both column components. The scroll container
  already existed and was correct — flex children were shrinking to fit and defeating it. Pure CSS:
  no script, no template, no prop.
- **Touched:** `apps/main` — `modules/boards/components/BoardColumn.vue`,
  `modules/boards/components/BoardApplicationsColumn.vue`. Nothing else, anywhere.
- **It reads as trivial and it is not, which is the whole reason it survived this long.** The cards
  were not merely squashed — `.board-card` sets `overflow: hidden`, so the compressed content was
  **clipped silently** instead of overflowing visibly. There was no ragged layout to notice; the cards
  just quietly stopped saying anything. Both components carry a comment recording that, because the
  next person to see `flex: 0 0 auto` will reasonably wonder why one declaration warranted a commit.
- **Verifiability, stated plainly: this is eyes-on-only.** No test covers it and none is added,
  because the claim is a **layout** fact and **jsdom has no layout engine** — it computes no box
  sizes, so a Vitest assertion about whether children shrink would pass identically before and after
  the fix. The honest options were a real-browser Playwright assertion on rendered geometry (the
  AH-057 precedent, which bought a genuine viewport-dependent bug) or nothing; nothing was chosen
  here because the surface is already E2E-traversed for behaviour and the failure mode is visible the
  moment anyone looks at a tall column. **Recorded so a future reader does not mistake the absence of
  a test for an oversight** — and so that if this regresses, the fix is to add the browser-level
  assertion, not to hunt for the unit test that was never possible.
- **Arc-adjacency, named:** `BoardApplicationsColumn.vue` **is** AH-059's D4 pseudo-column, the
  closest call in the batch. The change adds one declaration to its list children and touches
  neither the pending-only predicate, the ability plumbing, nor the drag exclusion the D4 pins
  protect — and those pins (`BoardApplicationsColumn.spec.ts`, `BoardColumns.spec.ts`,
  `BoardView.spec.ts`) are all green.
- **Gates:** `apps/main` Vitest **1444 / 150 files**; typecheck + lint clean; full Playwright green
  (the board layout is traversed by `jobs-board-full-lifecycle.spec.ts` and
  `campaign-applications.spec.ts` for behaviour, not geometry).

### AH-061 · Review hand-off from the board card drawer

- **Status:** Landed
- **Commits:** `877e81b` — `feat(boards): review hand-off from the card drawer's Draft-submitted row`
- **Date:** 2026-07-31
- **Why:** The drawer told an operator a draft had been submitted and then offered no way to act on
  it — a dead end next to a row that is entirely about something needing a decision.
- **What:** A Review button on the `draft_submitted` timeline row, styled as the Resolve action
  beside it, shown only with the `review` ability, emitting a payload-free navigation hand-off that
  `CampaignDetailPage` turns into a Drafts-tab switch.
- **Touched:** `apps/main` — `modules/boards/components/BoardCardDrawer.vue` + spec,
  `modules/boards/components/BoardView.vue` (new `canReview` prop, `review` emit),
  `modules/campaigns/pages/CampaignDetailPage.vue` (`onBoardReview` → `tab = 'drafts'`) + spec.
  **No backend diff, no new i18n key, no new ability, no route.**
- **Decisions:** **A navigation hand-off, not a write.** The button moves the operator to the surface
  that already owns draft review; it approves nothing and mutates nothing, so it needs no new
  endpoint, no new gate and no confirm. **An existing ability, reused** — `review`, the same one
  already behind `canResolve`, rather than a fifth clone. **An existing key, reused** —
  `app.campaigns.review.action`, so this adds nothing to the 24-locale surface. **A tab switch, not a
  route** (`tab.value = 'drafts'`), so the AH-024 route-table precedent does not apply and the board's
  scroll position and drawer state are the caller's business, not the router's.
- **Gates:** `apps/main` Vitest **1444 / 150 files** (drawer spec +2: Review offered on a submitted
  draft, hidden without the ability; detail-page spec +1: the hand-off leaves Board for Drafts);
  typecheck + lint clean; full Playwright green, including the two specs that traverse the drawer.

### AH-060 · Answer a campaign invitation from its detail page

- **Status:** Landed
- **Commits:** `8081435` — `feat(creators): answer a campaign invitation from its detail page`
- **Date:** 2026-07-31
- **Why:** The invitation list offered View, Accept and Decline; a creator who used View to read the
  invitation before deciding then had to navigate **back** to the list to act on it. The one place a
  creator has all the information is the one place they could not answer.
- **What:** The same accept/decline pair the list offers, in the same shape and copy, on the
  assignment detail page — gated on `status === 'invited'`, hitting the same
  `creatorAssignmentsApi.accept` / `.decline` endpoints, raising the same toasts. One `answering`
  flag drives both buttons, so a double-answer is impossible in flight. Mobile splits the pair across
  the width, as the list does.
- **Touched:** `apps/main` — `modules/creators/pages/CreatorAssignmentDetailPage.vue` + spec.
  **Nothing else: no backend diff, no new endpoint, no new i18n key, no route.**
- **Decisions:** **Reuse, not re-implement** — the same two API functions and the same six existing
  i18n keys, so the two surfaces cannot drift in copy or behaviour and the 24-locale surface is
  untouched. **The gate is the status, not a new ability**: the endpoints already authorize the
  creator, and the UI simply declines to offer an answer to an invitation that is no longer open.
  **A failed call leaves the pair in place** — spec-pinned — so a network error is retryable rather
  than a dead end, which is the failure mode the list already had right.
- **Gates:** `apps/main` Vitest **1444 / 150 files** (spec +4: renders the pair, accept, decline, and
  failure leaves the pair in place); typecheck + lint clean; full Playwright green — this surface is
  the one theme in the batch **no** spec traverses (`jobs-board-full-lifecycle` accepts from the
  list, not the detail page), so Vitest is its only automated cover.

### AH-059 · Jobs Board chunk 5 — the eyes-on fixes, the board Applications column, lifecycle reflection, the full-loop E2E, and the arc's close-out

- **Status:** Landed
- **Commits:** `a70c548` — `feat(creators): coarse job lifecycle state, derived from the assignment enum`;
  `c27926a` — `fix(campaigns): make the application-mail flag's silence legible`;
  `b2ca89b` — `feat(creators): emit assignment_state on the job card and detail`;
  `bb825a8` — `fix(creators): order the engagement above the application on job surfaces`;
  `75076ef` — `feat(campaigns): make the list page's Job board column an interactive toggle`;
  `ce841e2` — `test(campaigns): pin the single-key listing PATCH the list page sends`;
  `e2501b3` — `refactor(campaigns): extract RejectApplicationDialog + useCampaignApplications`;
  `a4897b5` — `feat(boards): render pending applications as the board's first column`;
  `df99cac` — `test(helpers): seed a listABLE campaign for the full-lifecycle E2E`;
  `0c7ea82` — `test(playwright): the jobs board end to end, both roles, one spec`;
  `26a127a` — `test(campaigns): satisfy PHPStan on the AH-059 test files`; plus the docs commit
  carrying the review, this entry and the D7 close-out documents. Split by **surface and decision**.
  Two deliberate features: `e2501b3` is a **pure refactor** standing alone (the 11-spec
  `ApplicationsTab` guard held byte-for-byte across it, so a later break is provably not the
  refactor), and `ce841e2` is **test-only** — "the single-key PATCH is judged against the stored row"
  is a claim about existing backend code, not a change to it.
- **Date:** 2026-07-29
- **Why:** The last chunk of the five-chunk Jobs Board arc. Pedram's eyes-on of chunks 3 and 4
  produced five items; this chunk answers all five, adds the cross-role regression net owed since
  chunk 3, and writes the arc's close-out documents.
- **What:** **D1** — the rejected-chip contradiction is dead: a creator who was rejected and then
  invited anyway no longer reads "Not selected" beside a live invitation (branch ordering; the
  application row stays `rejected`, because the agency's answer to _that_ application was truthful).
  **D2** — investigated, explained, **not fixed** (below). **D3** — the campaigns-list "Job board"
  chip is now an interactive switch driving the same endpoint and gates as the Settings tab, with a
  confirm on the ON direction and refusals that **name** the missing fields. **D4** — the board's
  **Applications column**: first column, real-column visual language, pending-only, **no drag in or
  out**, the same Accept and Reject dialogs the tab uses. **D5** — the creator's job surfaces reflect
  the engagement's stage (In progress / Completed / Ended) through one exhaustive mapping over the
  16-case assignment enum. **D6** — one Playwright spec walks the whole loop across both roles.
  **D7** — the combined first-enable ritual, the arc's single-deploy runbook entry, the resumption
  template, two recorded gaps.
- **Touched:** `apps/api` — one new enum (`JobLifecycleState`), one new correlated subquery, two
  resources, the applications notifier's logging, one flag docblock, one `_test` helper. `apps/main` —
  the two creator job surfaces, the campaigns-list toggle, `BoardApplicationsColumn` +
  `RejectApplicationDialog` + `useCampaignApplications`, the board's prop chain. `packages/api-client`
  — the `JobLifecycleState` union. i18n **528 leaves** (22 × 24). Docs — `feature-flags.md`,
  `runbooks/production-queue-worker.md`, `tech-debt.md`, `RESUMPTION-TEMPLATE.md`.
  **No migration, no new production route, no new flag, no new notification type, and zero diff in the
  Boards module, the migrations, the automation seeds and the whole D2 mail path** — all four proven by
  `git diff --stat` returning empty, not by prose.
- **The item that turned out not to be a bug, and is the real content of this entry:** the "auto-reject
  mail missing" report. **There was no mail-path defect.** `application_notifications_enabled` was
  **never armed** — the `features` row's `updated_at` never moved, `audit_logs` holds zero
  `feature_flag.toggled` rows for it against two for the other flags, Mailhog's 153 retained messages
  contain **zero** hits for `application` or `selected` with the gaps landing exactly where the six
  emissions were, the DB rows and `laravel.log` show the job ran to completion and wrote its in-app
  rows, and nothing application-shaped was ever queued or failed. The kickoff's premise — manual reject
  mails, auto-reject does not — **is not in the evidence**: neither mailed. Confirmed by Pedram at
  plan-pause (in-app notification only, for the manual reject too). **The c3/c4 eyes-on item #2 is
  corrected here: the observed symptom was real; the attributed asymmetry was not.**
- **What that investigation legitimately found, and what shipped because of it:** the notifier was
  **silent about its own silence** while its sibling fan-out logs every run, so an operator could not
  distinguish "no mail because an operator chose that" from "no mail because something is broken" —
  which is exactly what cost an hour of eyes-on. S2 ships one structured log line at every emission
  decision naming the type, the recipients, the queued count and the flag state; the flag is still read
  in **one** place. It also corrects a docblock that described a flag re-check the job deliberately does
  not do (c4's C5 ruling: a mail flag must not gate database truth). And the missing arm-verification
  became **step 4 of D7's ritual — read both flags back** — with this incident named as its reason.
- **Decisions:** **One derived field serves two decisions.** D1's stated mechanism (consult
  `assignment_ulid`) could not work on the card, which does not carry it — and a c4 test asserts it must
  not, because Q7 ruled detail-only. So `assignment_state` ships on **both** shapes, D1 becomes branch
  ordering over D5's field, and Q7 is **preserved, not reversed**. **The assignment always wins whenever
  one exists, including an ended one** — "Not selected" is unreachable for a pair that was ever invited,
  and that is the honest story. **`approved` is In progress, not Completed** (nothing is live yet), and
  **the payment pair is Completed** — the `isTerminal()` trap, since `payment_released` is terminal _and
  a success_. **The no-drag rule is enforced by ABSENCE** — no `<draggable>`, absent from `localColumns`
  — because a `:disabled` flag is one prop away from being flipped by someone who does not know what it
  protects. **The Applications tab stays** (full history, including rejected; the column is a
  pending-only working surface), with the revisit note recorded. **The E2E stops** at the creator
  accepting the offer, stating two product facts plainly rather than working around them: the assignment
  auto-advances to `contracted` (the campaign is `requires_per_campaign_contract = false`), and the card
  **does not move columns** — same ULID, changed chip.
- **Ref:** [`jobs-board-c5-review.md`](jobs-board-c5-review.md) (plan:
  [`jobs-board-c5-plan.md`](jobs-board-c5-plan.md)). Five mutations executed and reverted; full gate
  board including **Playwright 27/27** with the dev stack down and a restart plus health-check after.
  Two new `tech-debt.md` entries: the shared dev/E2E Redis queue (recorded, not fixed) and the
  **product** gap that no creator-facing `is_discoverable` control exists.

### AH-058 · Jobs Board chunk 4 — agency applications: the Applications tab, accept, reject, and terminal auto-reject

- **Status:** Landed
- **Commits:** `0abba72` — `refactor(campaigns): extract CampaignInvitationService + AssignmentOffer from store()`;
  `78c2dd8` — `feat(notifications): jobs-board application vocabulary, flag, notifier + mails`;
  `86a44a4` — `feat(campaigns): applications tab endpoints — list, accept, reject`;
  `5f6486c` — `feat(campaigns): D3b invite-path convergence — settle pending applications in store()`;
  `af0f343` — `feat(campaigns): terminal auto-reject for pending applications`;
  `d33df9e` — `feat(campaigns): applications tab — list, accept dialog, reject confirm`;
  `ef195f8` — `test(campaigns): satisfy PHPStan on the new application test files`;
  `8ff9985` — `feat(creators): bridge an accepted application to its offer`;
  `a1c66ab` — `test(campaigns): agency applications e2e leg + seed helper`;
  plus the docs commit carrying this entry and the review. Split by **surface and risk**, not by
  sub-step. The one deliberate feature of the split is that **`5f6486c` stands alone**: D3b is the only
  change here that alters behaviour on a path the agency already uses every day, and a reviewer who
  wants to read exactly that and nothing else should be able to `git show` one commit. The pure
  refactor is first and separate for the same reason inverted — if a later commit broke an invite, the
  refactor is provably not why, because it changed no test.
- **Date:** 2026-07-28
- **Why:** Chunk 4 of the five-chunk Jobs Board arc, and the chunk that makes chunk 3 mean something.
  AH-056 let a rostered creator browse an agency's listed campaigns and apply; nothing read those
  applications. Chunk 4 is the agency's half: read them, and answer them.
- **What:** An **Applications tab** on the campaign detail (pending-first, badge counting pending
  only, applicant shown at roster level with their note); **accept**, which opens a real offer form
  and creates a **standard invitation** the applicant can still decline; **reject**, terminal and
  pending-only behind a confirm dialog; **terminal auto-reject**, so a cancelled or completed campaign
  answers whatever was still pending; the three-type application notification vocabulary chunk 3
  deferred, dual-emitting in-app plus queued localized mail behind one new default-OFF flag; and the
  **bridge** that carries an accepted creator from the job page to the offer waiting for them.
- **Touched:** `apps/api` — one new controller, one job, three services (`CampaignInvitationService`,
  `CampaignApplicationDecisionService`, `CampaignApplicationNotifier`), one value object
  (`AssignmentOffer`), three mailables + their Blade views, one new enum
  (`ApplicationRejectionCause`), two new `AuditAction` cases, three new `NotificationType` cases, one
  Pennant flag, a shared offer-validation trait, three routes, one `_test` helper; `apps/main` — the
  tab, two dialogs, the extracted `OfferFieldsForm`, the creator job-detail third state; `packages/api-client`
  — the agency-side application types. i18n **1176 leaves** across four files × 24 locales. **The
  backend migration diff is zero** — chunk 3's table, its `responded_at` column and its
  `(agency_id, status)` index are the whole storage.
- **Decisions:** **Applications are a TAB, not a board column** — a recorded §5.32 reinterpretation of
  chunk 3's migration docblock, and the evidence is structural: `board_cards.assignment_id` is
  `NOT NULL` + `UNIQUE` + `CASCADE`, so a card **is** an assignment at three layers and an applicant
  has none; and §4.4's drag-is-consequence-free invariant cannot express accept or reject. Nothing
  chunk 3 shipped is wasted — the index and the denormalized `agency_id` serve the tab identically,
  and the `agency_id` turned out to be **load-bearing for a use the docblock did not anticipate** (it
  is what lets the auto-reject job re-impose tenancy in a worker that has none). **Accept creates a
  standard invitation**, so an accepted applicant is byte-indistinguishable downstream from a cold
  invitee and can still decline: applying is not a contract. **The `is_discoverable` gate leg is
  dropped** on the AH-051 ruling — browsing preference is not eligibility, and an applicant who has
  since hidden from discovery must not 404 on their own application — while the agency-wide hard
  blacklist re-check and the availability 409 are kept, because a blacklist may postdate an
  application. **No reject reason, anywhere**: not collected, not stored, not rendered; the audit row
  and its actor is the record, and the creator-facing copy is the same kind generic sentence either
  way. The three-way argument was heard; this is the only version that keeps the chunk migration-free.
  **One ability, not a fifth clone**: `invite` for both accept and reject, `view` for the list.
  **The preference group splits** — `jobs_board` is new, and `campaign.job_posted` moved into it,
  honouring the trigger chunk 3 wrote into the enum rather than re-arguing it.
- **The finding the plan-pause existed for, and the real content of this entry:** `config/queue.php`
  sets **`after_commit => false`** on all four connections, so a `Mail::queue()` issued inside an open
  transaction is visible to a worker **immediately** — and if that transaction rolls back, the creator
  has already been told they were accepted for an invitation that does not exist. So **every DB write
  in this chunk is one transaction and every emission happens after it returns**, at all four emission
  sites. The residual failure mode inverts to the strictly better one: a committed accept whose in-app
  row failed to write, rather than a rolled-back accept that already mailed. Proven by mutation, not
  by reading: moving the accept emission inside the transaction reds three tests.
- **And it named a pre-existing defect of the same class.** `SendAssignmentNotifications` queues mail
  from **inside** `CampaignAssignmentStateMachine::commit()`'s transaction — the same shape, on the
  platform's single status authority, reached by every assignment transition in the app. It is now a
  `tech-debt.md` entry with the trigger "the next chunk touching the state-machine emission path", and
  deliberately **not** fixed here: moving that dispatch is a change with its own review, not a rider
  on an applications chunk.
- **The one touch on the live invite path, named as a delta.** `store()` gained a `DB::transaction()`
  it did not have, plus one guarded hook that settles a pending application for the pair it is
  inviting — called from **both** branches, the create and the AH-035 declined re-offer, because a
  create-only hook passes every other test in the suite while leaving an application pending forever
  on exactly the pair AH-035 exists to serve. The transaction is a behavioural delta (a mid-flight
  failure that previously left an orphaned assignment row now leaves none) and a strict improvement.
  A pair with **no** application is pinned byte-identical to before, field by field, with the
  notification flag deliberately **armed** so a silent flag-OFF cannot be why nothing was sent.
- **Ten mutations, each reverted.** The claims that could otherwise be read rather than proven: the
  emission ordering, the accept transaction, the D3b hook on both branches, the dropped-discoverable
  leg and the kept-blacklist leg in opposite directions, the auto-reject job's in-worker `pending`
  re-filter, the mail flag (one mutation, four reds — one per emission site, which is what a
  single-checkpoint flag buys), the D7 subquery's creator correlation, and the badge's pending-only
  count.
- **Gates:** backend **2338 passed / 1 skipped** (8587 assertions, up from 2234), PHPStan level max
  **0 errors**, Pint clean; `apps/main` **1319 / 141 files**, `apps/admin` **449**, api-client **204**;
  three typechecks clean, ESLint 0 errors (the same 2 pre-existing `v-html` warnings); locale parity
  green across all four touched i18n files; both notification tripwires green (`LIVE_TYPES` 15 → 18 by
  hand); **full Playwright 26/26 in 4.7m** including the new agency-side leg, with the dev stack down
  and an isolated E2E database.
- **Ref:** [`jobs-board-c4-review.md`](jobs-board-c4-review.md) — the completion package, with the
  Production-posture section, the ten mutations verbatim, and the D1 annotation against chunk 3's
  docblock. Plan: [`jobs-board-c4-plan.md`](jobs-board-c4-plan.md). Inventory:
  [`jobs-board-c4-inventory.md`](jobs-board-c4-inventory.md).

### AH-057 · Jobs Board chunk 3, eyes-on fixes — the mobile bottom bar, the job detail frame, and the campaigns listing column

- **Status:** Landed
- **Commits:** `fc88347` — `fix(creators): unclip the mobile bottom bar and frame the job detail (AH-057)`;
  `bbafc9c` — `feat(campaigns): show jobs-board listing state on the campaigns table (AH-057)`;
  `d147baf` — `test(creators): iPhone-13 playwright project for the creator shell (AH-057)`;
  plus the docs commit carrying this entry and the review addendum. Split by **kind**, not by
  finding: the two creator-shell fixes are one commit because they are one eyes-on pass over one
  shell, the campaigns column is a `feat` because it adds a surface nobody had, and the E2E project
  is its own `test` commit on the AH-056 precedent (`d37d43c`) — a new Playwright project is
  suite infrastructure and deserves to be readable alone.
- **Date:** 2026-07-27
- **Why:** Pedram ran the AH-056 chunk-3 walkthrough locally after the review closed and found three
  things the gate board had not. All three are UI, all three are on surfaces AH-054/AH-056 shipped,
  and none is a behaviour regression — which is precisely why they are worth a numbered entry: they
  are the class of defect this project's gates are structurally blind to, and two of the three fixes
  are about ending that blindness rather than about the pixels.
- **What:** (1) The creator **mobile bottom bar** becomes four primary slots plus a "More" sheet, so
  its width no longer depends on how many sections the creator shell has. (2) The **job detail page**
  gets the outlined-card framing the list page it is reached from already had. (3) The **campaigns
  table** gets a "Job board" column — a chip when listed, a dash when not. (4) A second Playwright
  project on the **iPhone 13 profile**, scoped to one new spec, that measures the bar's geometry.
- **Touched:** `apps/main` only — `CreatorDashboardLayout.vue`/`.spec.ts`,
  `CreatorJobDetailPage.vue`/`.spec.ts`, `CampaignListPage.vue`/`.spec.ts`, `playwright.config.ts`,
  the new `playwright/specs/creator-shell-mobile.spec.ts`, one `test.slow()` on
  `failed-login-lockout-and-reset.spec.ts`, and i18n ×48 (`availability.json` ×24 for "More",
  `app.json` ×24 for the column header and the "Listed" chip). **The backend diff is zero** — no
  migration, no endpoint, no resource, no enum, no lang file.
- **Decisions:** **Four slots, not five or six.** A bottom bar neither wraps nor scrolls, so its
  width is a hard budget and the fix has to be a policy, not a nudge. The four are the working loop
  — dashboard, jobs, assignments, messages; Profile and Availability are deliberate overflow,
  because both are settings-shaped and neither is where a creator returns daily. Adding a nav item
  now lands it in More by default, which is the safe direction; promoting one is a deliberate edit
  to `MOBILE_PRIMARY_KEYS`, and the spec pins that every key in that list resolves to a real
  `navItems` entry so a rename cannot silently empty a slot. **Listing state is its own column, not
  a second chip in Status**, because listing is orthogonal to lifecycle — a campaign can be
  active-and-unlisted or active-and-listed, and conflating them is what would make a later "listed
  only" filter awkward. **The mobile E2E project is one spec, not the suite doubled**: the desktop
  legs already cover behaviour, and what went unseen was a viewport-dependent layout fact.
- **The gap this closes, which is the real content:** `useDisplay()` reads `window.innerWidth` and
  jsdom fixes it at 1024, so the mobile chrome had **never rendered under any Vitest spec in this
  repo**, and Playwright ran a single desktop project. The bottom bar was unpinned at every layer.
  That is how AH-056's sixth nav item reached a phone before it reached a test, with 24/24 green.
  Both layers now cover it: the layout spec narrows the window before creating the Vuetify instance
  (and stubs `VMenu` inline, since it teleports and swallows its own activator), and the mobile
  project measures what jsdom cannot, having no layout engine.
- **The E2E leg paid for itself on its first run.** It found a **residual 5px overhang the fix had
  not removed**: Vuetify sets `min-width: 80px` at
  `.v-bottom-navigation .v-bottom-navigation__content > .v-btn`, and the override was written at a
  shorter selector depth — which ties on specificity and loses on order. Five 80px floors make a
  400px row inside a 390px viewport, so the bar overhung 5px each side and scrolled. Invisible to the
  eye and invisible to every structural assertion, because the labels were inside the frame. The leg
  now holds the bar to zero horizontal overflow and asserts both button boxes and **label** boxes,
  since a button can sit inside the viewport while its label spills out — and it was labels the
  eyes-on screenshot showed clipped.
- **Reinterpretation, recorded:** the ruling specified `devices['iPhone 13']`, whose own
  `defaultBrowserType` is `webkit`. Playwright's WebKit build for macOS 14 is frozen and bus-errors
  on launch on this host, so the project runs the iPhone 13 **profile** (390×664, DPR 3, touch,
  mobile UA) on the **Chromium engine**, and `test:e2e:install` still fetches chromium alone. What
  the spec measures is layout geometry from Vuetify's flex CSS at a phone viewport — the profile
  supplies that, and it does not turn on the engine. A leg green only in CI is not a leg anyone would
  trust. If a WebKit-specific rendering bug is ever the suspect, that is a different spec and a
  working WebKit build.
- **`listed_at` stays off the agency side, deliberately.** Fix 3 surfaced an asymmetry:
  `CreatorJobCardResource` emits `listed_at` and the creator's board renders D4's "Listed today /
  N days ago" chip from it, while `CampaignResource` does not, so the agency's own table can show only
  _that_ a campaign is listed, never _when_. One resource line and an emission test would close it,
  and it was offered as part of fix 3. **Pedram's boolean-only choice, recorded as a choice**: not an
  oversight, and explicitly **not** a tech-debt entry — the boolean is the authority the switch writes,
  and the column is honest about what it shows. Chunk-5 polish if the date is ever wanted.
- **Rode along:** `test.slow()` on spec #20 (failed-login lockout). It is genuinely slow, not flaky —
  eleven sequential sign-in round-trips plus three clock manipulations against `php artisan serve`'s
  single-process model, ~27s standalone on a quiet host and past the default 30s budget when the rest
  of the suite competes for the same cores. It was the only red in a full AH-057 run and passed alone
  immediately after; on the verifying run it took 33.7s, so the budget was the bug, not the
  behaviour. Named because the diagnosis cost several full-suite runs: a timeout under machine load
  and a real regression are indistinguishable from the summary line, and the honest way through was
  to re-run in isolation rather than to guess.
- **Gates:** `apps/main` 139 files / 1287 tests, typecheck clean, lint 0 errors (the same 2
  pre-existing `v-html` warnings), locale parity green across the 48 moved files; **full Playwright
  25/25 in 4.2m** — 24 desktop plus the new mobile leg — with the dev stack down for the run and
  health-checked after (API `/up` 200, both SPAs 200, queue worker up). Backend untouched, so no belt
  re-run: AH-056's six break-reverts and its seven-case §5.34 set stand as verified at that close.
- **Ref:** [`jobs-board-c3-eyeson-fixes.md`](jobs-board-c3-eyeson-fixes.md) — the read-only report
  that preceded the ruling; the dated addendum at the foot of
  [`jobs-board-c3-review.md`](jobs-board-c3-review.md) — the closed review's own record, appended
  without touching its text.

### AH-056 · Jobs Board chunk 3 — the creator job board, apply, and the job-posted fan-out

- **Status:** Landed
- **Commits:** `81df0b5` — `feat(jobs-board): creator job board read + apply backend (AH-056)`;
  `928ccce` — `feat(jobs-board): job-posted notification vocabulary + flag-gated capped fan-out (AH-056)`;
  `0cf6275` — `feat(jobs-board): campaigns:preview-job-notifications operator command (AH-056)`;
  `4e527e7` — `feat(jobs-board): creator job board SPA — routes, nav, pages, apply dialog (AH-056)`;
  `d37d43c` — `test(jobs-board): playwright browse-detail-apply leg + listed-job helper (AH-056)`;
  plus the docs commit carrying this entry and the review. Split by **surface**, not sub-step: the
  read/apply backend, the outbound fan-out (a different risk profile — it sends mail, and deserves to
  be readable alone), the operator command, the SPA, and the E2E leg.
- **Date:** 2026-07-27
- **Why:** Chunk 3 of the five-chunk Jobs Board arc. Chunks 1 and 2 gave campaigns the copy a creator
  reads and the agency-controlled listing switch (AH-053/AH-054), but nothing consumed either. This is
  the creator half: rostered creators of an agency see that agency's listed campaigns, open one, and
  apply. It is the arc's **first creator-visible surface** and its **first mail fan-out to live
  creators**.
- **What:** Three additive migrations (`campaign_applications`, `campaign_job_notifications`,
  `campaigns.listed_at`); one shared six-leg visibility predicate object; three creator endpoints
  (`GET /creators/me/jobs`, `GET /creators/me/jobs/{campaign}`, `POST …/apply`); two narrow job
  resources carrying a three-field brand subset; the `campaign.job_posted` notification/audit pair;
  a Pennant-gated, capped, once-stamped fan-out fired by the listing flip; an operator command with
  `--dry-run` and `--limit`; and the creator SPA's "Job Posts" section — nav item, list, detail, apply
  dialog — behind the `layout: 'creator'` shell.
- **Touched:** `Modules/Campaigns` (models, services, job, mailable, enums), `Modules/Creators`
  (controller, resources, request, feature flag, routes), `Modules/Audit` + `Modules/Notifications`
  (one enum case each), `Modules/Admin` (the flag registry — see below),
  `apps/main` creators module (routes, nav, two pages, api file),
  `packages/api-client` (`types/campaign.ts`), i18n ×24 in `creator.json` / `availability.json` /
  `notifications.json` / backend `campaigns.php`, `docs/security/tenancy.md` (three §4 rows),
  `docs/feature-flags.md`, `docs/tech-debt.md` (three entries).
- **Decisions:** **Applications are a TABLE, not an assignment state** — the arc's biggest fork,
  decided by the finding that a pre-invited assignment state would let `store()`'s idempotency branch
  silently swallow an agency invite. **Visibility is one predicate object, six legs**, composed
  identically by the list, the detail, the apply endpoint and the fan-out's recipient query; the
  detail 404s rather than 403s, so an invisible job is not probeable by ULID. **The brand subset is
  three fields** (`name`, `logo_url`, and `website_url` on detail only), pinned by exact-keyset
  equality — the arc's first AH-005-class boundary crossing. **The fan-out is flag-gated (default
  OFF), capped at 50 per run, and stamped once per (campaign, creator)**, so a re-list never
  re-notifies. **The trigger is the listing flip, not a scheduler** — the production scheduler is
  unverified, so a cron-triggered feature could ship, pass every gate, and never fire.
- **Kickoff reinterpretations (§5.32), recorded:** the flip detector is the **existing** before/after
  audit-snapshot pair in `CampaignController::update()`, not a new campaign event (the single
  write-path grep makes it airtight); and the audit noun is `campaign_application.*`, not
  `application.*` — the house `<subject-keyed-to-table>.<verb>` convention wins, and `application.*`
  would have collided with the creator's ONBOARDING application, a different noun entirely.
- **Added after plan-pause (C5):** a **sixth** predicate leg excluding creators the campaign's brand
  has **hard**-blacklisted, on all four surfaces. The board must never solicit an application the
  invite gate would hard-block. Hard only — soft is warn-at-invite semantics and must not hide jobs.
  Note the two postures sit side by side deliberately: the relation-level leg excludes hard **and**
  soft (stricter, via `permitsMessaging()`), the brand-level leg excludes hard only (mirroring the
  invite gate).
- **Known costs, accepted:** chunk 4's accept becomes a cross-table transaction (application closed +
  assignment created atomically) — named now, solved there. The email has no per-creator opt-out,
  because the email channel has never been wired through preference reads platform-wide. A creator
  stamped before their mail dies at transport is never re-notified for that job (queue-then-stamp:
  for a fan-out, one silent miss beats a double-send). All three are in `tech-debt.md` with triggers.
- **Deliberately NOT shipped:** the `application_submitted` NotificationType (chunk 4 owns it — the
  allowlist is not a dumping ground, and the arc deploys as one, so no production gap exists where
  agencies miss applications) and the dashboard jobs teaser (chunk 5 polish; the slot is documented).
- **In-scope hardening:** `creator-routes-guard.spec.ts`, the sibling the agency shell has had since
  Sprint 6. The `layout: 'creator'` guard invariant stops being unpinned.
- **One gap caught by writing the docs:** the flag worked but was never added to
  `AdminFeatureFlagController::FLAGS`, so the kill switch on the platform's first mail fan-out was
  reachable only from tinker. Fixed with a test that an admin can arm **and disarm** it over HTTP.
  Named because everything else about the flag — default, service check, break-revert, enable
  ritual — was green while the operator control did not exist.
- **Gates:** api `pest` 2234 passed / 1 skipped (8045 assertions), PHPStan level max 0 errors, Pint
  clean; `apps/main` 139 files / 1278 tests, `apps/admin` 53 / 449, `api-client` 9 / 204; all three
  typechecks clean; lint 0 errors (the 2 pre-existing `v-html` warnings); i18n locale parity and the
  notifications parity hand-list green at 15 live types; **full Playwright 24/24 in 3.9m** including
  the new browse-detail-apply leg, with the dev stack down for the run and health-checked after.
  Six break-reverts run and restored (approved leg, roster leg, brand-hard-blacklist leg, flag-OFF
  no-op, `listed_at` non-consultation, and both halves of the architecture spec).
- **Ref:** [`docs/reviews/jobs-board-c3-review.md`](jobs-board-c3-review.md) — **Closed — approved**;
  [`jobs-board-c3-plan.md`](jobs-board-c3-plan.md) and
  [`jobs-board-c3-inventory.md`](jobs-board-c3-inventory.md) for the loop that produced it.

### AH-055 · Brand detail page stops showing the two fields AH-053 made unsettable

- **Status:** Landed
- **Commits:** `fix(brands): drop the unsettable default currency/language rows from brand detail (AH-055)`;
  docs commit (this entry). Pure-UI, so it takes the **AH-007 pattern** — build it, log it, done — not
  the full loop.
- **Date:** 2026-07-27
- **Why:** Found by Pedram in eyes-on, minutes after the AH-053/AH-054 push. AH-053's **D8** removed the
  `default_currency` / `default_language` selects from the brand **form** but left the brand **detail
  page** rendering both rows, so a freshly-created brand displayed "Default currency: EUR" and "Default
  language: en" — values the user could no longer set and had never chosen.
- **What:** Removed the two `v-list-item`s from `BrandDetailPage.vue`, and with them the now-orphaned
  `app.brands.fields.defaultCurrency` / `defaultLanguage` keys across all 24 locales (2 leaves per
  locale, 48 total). **`app.settings.fields.*` is untouched** — the agency-level pair is a different
  thing and is genuinely settable on the Settings page.
- **What is deliberately NOT touched:** the columns, their defaults, their validation, the
  `BrandResource` emission and the `BrandAttributes` type all stay exactly as D8 left them. An API
  client can still send both fields and still reads them back; this narrows the **UI**, not the
  contract. The two D8 contract-preservation tests in `BrandFloorGateTest` continue to pin that.
- **Decision — why the AH-032 precedent was NOT followed:** AH-032 removed `objective` from the
  campaign form and deliberately **kept** its Overview-tab row, which is the obvious precedent for
  "removed from the form, still shown on the read surface". It does not transfer. `objective`
  describes the campaign and is consumed; the brand-level defaults are **inert** — a grep across
  `apps/api/app` finds `default_currency` / `default_language` on the brand only in `Brand.php`
  (attribute defaults + fillable), `BrandFactory`, the two form requests and `BrandResource`. No
  pricing, campaign, mail or export path reads either one. So the row displayed a value that was
  unsettable, unchosen, identical (`EUR` / `en`) on every new brand, and acted on by nothing.
- **Known cost, accepted:** a brand created before AH-053 may carry a currency its owner genuinely
  picked, and that value is now hidden. Since nothing reads it and it was already unsettable from the
  UI, the cost is display-only. The data is still there and still on the wire.
- **Follow-up left open:** whether the brand-level columns should be **deprecated outright** (dropped
  from the resource, the requests, and eventually the schema) is a real question and a bigger one — it
  is an API-contract plus schema change and would need the full loop. Not attempted here.
- **Gates:** `apps/main` 135 files / 1243 tests, typecheck clean, lint 0 errors (the 2 pre-existing
  `v-html` warnings), i18n locale parity green — the removal is symmetric across all 24 bundles, so the
  keyset stays in lockstep. No Playwright re-run: no spec references `brand-detail-currency` or
  `brand-detail-language`, and no backend surface moved.

### AH-054 · Jobs Board chunk 2 — campaign listing fields, the two gates, and the read-time scope

- **Status:** Landed
- **Commits:** `b7ea3e1` — `feat(campaigns): jobs-board listing fields, gates and Settings toggle (AH-054)`; docs
  commit (this entry) — `docs(jobs-board): AH-053/AH-054 review + change-log entries + tech-debt`.
  Built in one pass with **AH-053** because the two halves share the floor-predicate shape and one
  i18n gate; they are separate commits because each half is independently green.
- **Date:** 2026-07-27
- **Why:** The Jobs Board (chunk 3) needs campaigns to carry the copy a creator reads — duration,
  fee, languages, regions, an examples link — and needs an agency-controlled switch that decides
  whether a campaign appears at all. Neither existed.
- **What:** Six additive columns on `campaigns` (`listed_on_jobs_board` boolean default `false`;
  `listing_duration`/`listing_fee` varchar 120; `listing_languages`/`listing_regions` jsonb;
  `listing_examples_url` varchar 2048), the two gates below, a Settings-tab toggle that mirrors both
  gates client-side, and `Campaign::scopeListedOnJobsBoard()` — the read-time predicate chunk 3 will
  consume, shipped now so that chunk binds to a tested contract rather than a promise.
- **Decisions:** **D3 (completeness) is a resulting-state rule** — if the campaign will be listed
  after this write, every floor field must be filled, whether the payload flips the switch or the
  campaign was already listed. This is what makes "refuses to gut a live listing" possible.
  **D5 (terminal status) is a transition rule** — only `false → true` is refused for a `completed` or
  `cancelled` campaign. The asymmetry is deliberate and is the whole of ruling **A1**: a campaign that
  was listed when it ended keeps an inert `true` and stays editable, because auto-clearing it would
  put the write path and the read scope in charge of the same fact, and the two would drift. The read
  scope alone decides visibility. **D4:** create accepts the five content fields and ignores the
  switch entirely, so nothing is ever listed by accident. **Q1 = A + C cap:** region/language values
  are uppercase-normalised, `size:2`, distinct and bounded (60 / 24) rather than validated against a
  registry — registry deferred to tech-debt. **Q4:** Settings-only; no Overview rows until the board
  defines what it reads. **Q6:** the flip rides `campaign.updated` rather than earning a new verb.
- **Root cause of the read-pass catch (F2):** `CampaignController::store()` writes through an explicit
  whitelist, not `$fillable`. Fields added to the model only would have validated, returned 201 and
  silently never persisted. Every create test in this chunk asserts the **persisted** value.
- **Touched:** migration `2026_07_27_100000_add_jobs_board_listing_to_campaigns`;
  `Campaigns/Models/Campaign.php`; `Campaigns/Http/Requests/Concerns/ValidatesJobsBoardListing.php`
  (new, the single source of the floor + rules); `Create/UpdateCampaignRequest.php`;
  `CampaignController.php` (whitelist + audit snapshot); `CampaignResource.php`; `CampaignFactory.php`
  (`jobReady()` / `listed()` states); `packages/api-client/src/types/campaign.ts`;
  `apps/main/src/modules/campaigns/listingFloor.ts` (new FE mirror);
  `campaigns/components/CampaignForm.vue`; `campaigns/pages/CampaignDetailPage.vue`; en + 23 locales.
- **Pin:** `CampaignJobsBoardListingTest` (31 tests / 191 assertions) — the D3 gate naming every
  missing field at once, the gut-a-live-listing refusal, the D5 transition block and its complete
  positive partition, the A1 case (`status → terminal leaves the flag untouched`), the F3 audit
  assertion, preserve-by-omission, and the **disjoint** scope negative set plus a pin that
  `LISTABLE_STATUSES` is exactly the complement of the terminal statuses. FE: a jobs-board-toggle
  block in `CampaignDetailPage.spec.ts` and a source-scan parity spec holding the FE floor to the
  backend constant.
- **Break-revert:** neutering the D3 loop reds 4 tests (BR-1 in the review file, verbatim).
- **§5.40:** **LOW** — the migration is purely additive with an honest inverse; no existing row is
  read or rewritten.
- **Ref:** [`jobs-board-brand-amends-review.md`](jobs-board-brand-amends-review.md)

### AH-053 · Jobs Board chunk 1 — brand completeness floor, logo pipeline, and form relabel

- **Status:** Landed
- **Commits:** `2568a96` — `feat(brands): completeness floor, logo pipeline and form relabel (AH-053)`;
  docs commit shared with AH-054 above.
- **Date:** 2026-07-27
- **Why:** A creator browsing the Jobs Board sees the brand before the job. Brands could be created
  with a name alone — no description, no industry, no site, no logo — so the board would have shipped
  rows that say nothing. The form also asked for the wrong thing: `description` was a generic blurb
  where the board needs the monthly deliverables.
- **What:** (1) A six-field completeness floor (`name`, `slug`, `description`, `industry`,
  `website_url`, `logo_path`) required at create (logo excepted — see below) and enforced on every
  subsequent edit. (2) A brand-logo upload/delete pipeline on the avatar pattern. (3) `description`
  relabelled "Monthly deliverables" with a shape-naming hint, and the `default_currency` /
  `default_language` selects removed from the form. (4) `brands:audit-floor`, a read-only command
  reporting the platform-wide blocked population before the deploy.
- **Decisions:** **A2 — the floor predicate takes MERGED state**, payload value where the payload
  supplies one and stored value otherwise. Full-payload-required was rejected on the **AH-032**
  evidence: forcing clients to echo fields they cannot see is precisely the mechanic that produced
  that brief wipe-bug. `Brand::floorMissingFields()` is the single source, consumed by the request,
  the command and — under a source-scan parity spec — the FE mirror; `isFilled()` treats whitespace
  as empty and the mirror agrees. **Restore is explicitly outside the gate** and pinned there rather
  than left as a routing accident (F6). **F7 — create is honestly non-atomic:** the logo needs a row
  to attach to, so `logo_path` is the one floor field not required at create; the SPA does
  `POST /brands` then `POST …/logo`, names the failure if the second write fails, and the edit gate
  is the backstop. **Q5 — replace does not delete** (avatar precedent), which reduces the chunk's
  destructive surface to the single explicit remove and keeps its over-reach negative meaningful.
  **Q2 = B —** `brand_logo_max_bytes` joins a registry that `UploadLimitChecker::requiredBytes()`
  now maxes over, so the `/health` assertion stays honest as upload surfaces multiply. **D8 is a
  form change only:** both removed selects keep their columns, defaults, validation and API
  emission, and two tests pin that the contract did not narrow.
- **Root cause of the read-pass catch (F1):** `BrandFactory` used `fake()->optional()` for exactly
  the fields the floor now requires, so introducing the gate would have produced a randomly-red suite
  — the failure mode whose usual "fix" is weakening the gate. The factory is now deterministic and
  floor-complete by default, with explicit `incomplete()` and `missingFloorField()` states.
- **Touched:** `Brands/Models/Brand.php` (`FLOOR_FIELDS`, `floorMissingFields()`, `isFilled()`);
  `Create/UpdateBrandRequest.php`; `Brands/Services/BrandLogoUploadService.php` (new);
  `Brands/Http/Controllers/BrandLogoController.php` (new); `Brands/Routes/api.php`;
  `BrandResource.php` (`logo_url`); `BrandFactory.php`; `Console/Commands/AuditBrandFloor.php` (new);
  `config/uploads.php`; `Core/Health/UploadLimitChecker.php`; `docs/security/tenancy.md`;
  `packages/api-client/src/types/agency.ts`; `apps/main/src/modules/brands/brandFloor.ts` (new),
  `api/brands.api.ts`, `components/BrandForm.vue`, `pages/Brand{Create,Edit,Detail,List}Page.vue`;
  en + 23 locales; `playwright/fixtures/brand-logo.png` (new) and `specs/brands.spec.ts`.
- **Pin:** `BrandFloorGateTest` (both directions — block an incomplete edit naming every missing
  field, and refuse to _empty_ a floor field on a complete brand — plus read/list/campaign-carry/
  archive/restore all confirmed ungated, and the two D8 contract-preservation cases);
  `BrandLogoUploadTest` (scoped path, replace-without-delete, delete over-reach negative, content-
  sniffed script refusal at both request and service layer, GIF refusal, size cap, EXIF stripping,
  cross-tenant 404 on all three verbs, role posture, signed-URL emission, audit, and the D6
  interaction in both directions); `AuditBrandFloorCommandTest` (output shape, cross-agency and
  soft-deleted inclusion, and a read-only assertion); `BrandForm.spec.ts` + `brand-floor-parity.spec.ts`.
- **Break-revert:** BR-2 (neuter the predicate) reds 8; BR-3 (make the predicate ignore the payload)
  reds exactly the 5 merged-state cases while the blocking cases stay green — the discriminating
  break that shows A2 is enforced, not incidentally satisfied; BR-4 (pull restore inside the gate)
  reds 1. Verbatim in the review file.
- **⚠ Deploy note:** this is a **behaviour change for existing data**, though not a data change.
  Agencies holding pre-floor brands will meet a 422 on their next brand edit, surfaced inline by the
  form rather than discovered through the API. Run `brands:audit-floor` **before** the deploy — it is
  a pure read and reports the exact blocked population, per field and per lifecycle state.
- **§5.40:** **LOW** — no migration, no backfill, no mutation. D6 is a new refusal, not a new write.
- **Ref:** [`jobs-board-brand-amends-review.md`](jobs-board-brand-amends-review.md)

### AH-052 · Canonical 403 envelope — every `authorize()` denial now speaks the platform's error contract

- **Status:** Landed — **pushed 2026-07-26** (`origin/main` at `d1dc3d2`)
- **Commits:** `dd65868` — `fix(api,main): return a canonical 403 envelope and explain closed threads`.
  Shared commit: its closed-thread and notification-registry halves belong to AH-051 and are recorded
  in that review's post-close addendum; this entry owns the 403 contract change.
- **Date:** 2026-07-26
- **Why:** Surfaced by AH-051 eyes-on — a creator disconnected from an agency opened the chat and got
  a 403 the SPA rendered as **"Unrecognized error response."** The refusal was correct; the platform
  simply could not say so. The blast radius was never AH-051's: **every** 403 in the product behaved
  this way.
- **What:** 403s now return the canonical JSON:API error envelope with code `auth.forbidden`, the same
  shape `ValidationExceptionRenderer` has always produced for 422. A new `ForbiddenExceptionRenderer`
  is registered in `bootstrap/app.php` against `HttpExceptionInterface` filtered to
  `HTTP_FORBIDDEN` — deliberately the interface, not `AuthorizationException`, because Laravel has
  already converted the latter into an `AccessDeniedHttpException` by the time render callbacks run.
  The exception's own message is used as the envelope title when it carries one, falling back to a
  canonical sentence when the gate denied silently. This reaches all **82** `authorize()` call sites
  plus every `abort(403)`.
- **Root cause:** a renderer existed for 422 and never for 403, and **no test anywhere asserted a 403
  body** — the suite asserted status codes only, so a 403 could return any shape at all and stay
  green. That is why a client-visible contract gap survived to eyes-on.
- **Touched:** `apps/api/app/Core/Errors/ForbiddenExceptionRenderer.php` (new),
  `apps/api/bootstrap/app.php`, `apps/api/tests/Unit/Core/Errors/ForbiddenExceptionRendererTest.php`
  (new).
- **Decisions:** Register against `HttpExceptionInterface` + status filter rather than
  `AuthorizationException` (the conversion happens first). Fall back to a canonical sentence rather
  than leaking an empty title. Error titles stay plain literals, matching the established
  `ErrorResponse::single` convention rather than becoming translation keys.
- **Pin:** `ForbiddenExceptionRendererTest` — three cases: a gate denial emits the canonical envelope;
  a message-less exception falls back to the canonical sentence; and the output **is parseable by the
  SPA's `ApiError.fromEnvelope` contract**, which is the case that actually closes the gap. A
  canonical-envelope assertion on a blocked send was also added to `RelationshipMessageApiTest`.
- **⚠ Deploy note:** this is a **client-visible contract change**. Any consumer that pattern-matched
  Laravel's default `{"message": …}` 403 body will now receive the envelope instead. Shipped with the
  AH-051 push (`30116da..d1dc3d2`, 2026-07-26) — **not yet deployed**, so the note still binds at the
  next deploy.
- **Ref:** [`admin-connections-review.md`](admin-connections-review.md) post-close addendum
  (cross-referenced); AH-051 entry below.

### AH-051 · Admin-initiated agency↔creator connections + contact-gate fix + first termination path

- **Status:** Landed — **pushed 2026-07-26** (`origin/main` at `d1dc3d2`; the chunk itself landed at
  `30116da`, the six eyes-on fixes and their docs commit rode the same push)
- **Commits:** `98defa9` — `feat(creators): admin agency-creator connections + roster contact gate + disconnect (AH-051)`; docs commit (this entry) — `docs(creators): AH-051 review + change-log entry + tenancy allowlist + tech-debt` (amended to `30116da`). Rides with Step 0 `c6b6cde` (`fix(identity): allow phone-on-LAN dev access to the admin SPA cookie`).
- **Date:** 2026-07-24
- **Why:** Admins had no way to broker an agency↔creator connection (e.g. an offline
  representation agreement) or to end a relationship as a mediated exit. Separately, the
  AH-005 contact gate was looser than the shipped consent promise: an agency merely holding
  a `pending_request` could see the creator's contact details.
- **What:** Three linked changes. (1) The contact gate TIGHTENS to roster-only —
  `CreatorPolicy::canSeeContactDetails` now requires a non-blacklisted `roster` relation, so
  `pending_request`/`declined`/`prospect`/`ended`/`external` no longer expose contact (a
  read-only `relations:audit-contact-exposure` command reports the pre-deploy blast radius).
  (2) A sixth `RelationshipStatus`, `ended` (severed-after-roster, re-requestable, never
  messageable/contact-visible, excluded from the default roster), reached ONLY via the new
  admin disconnect — the platform's first relation-termination path, which flips `roster →
ended`, deletes the pair's pool memberships, and audits with a mandatory reason, all in one
  transaction (campaign assignments deliberately survive). (3) Admin Creator-detail doors:
  Door 1 (send-request, re-drives the agency flow), Door 2 (direct-connect, mandatory reason
  - immediate creator notification), and a per-relation Disconnect — one mode-switched
    `POST …/connections` + a `…/disconnect` route, all `runAs`-scoped. Accept was also
    re-gated (approved + not hard-blacklisted). New audit verbs + notification types + two
    localized mailables.
- **Touched:** `apps/api` (RelationshipStatus enum, CreatorPolicy contact gate,
  Creator/Agency connection controllers + re-gates, admin connection controller + two form
  requests, AuditAction/NotificationType enums, two mailables + views, count command,
  `lang/**/creators.php` ×24, tenancy.md §4), `packages/api-client` (`ended` union +
  `deriveConnectionState` + spec), `apps/main` discover (chip + derive, `app.json` ×24,
  specs), `apps/admin` creators module (CreatorDetailPage connections section + two dialogs
  - api + `creators.json` ×24 + specs).
- **Decisions:** No `ended` migration (plain varchar, no CHECK — enum + tripwire are the doc).
  `is_discoverable` bypassed for admin (browsing preference, not eligibility); `approved`
  binds both doors. Single `POST …/connections` with `mode`; 422 codes mode-distinct. One
  direction-agnostic `RelationDisconnected` type. `ended` derives to a truthful "Previously
  connected" (never silently to `none`). Pool-posture reversal recorded: blacklist =
  warn-don't-remove vs disconnect = remove (coherent together). No D-8 marker column; D-10
  `runAs` per §5.1. Creator-/agency-side disconnect deferred (tech-debt).
- **Eyes-on fixes (post-close):** Pedram drove the shipped feature by hand after close and found
  six defects; all six are fixed, pinned, and held with this chunk's push. `4af63b2` (admin dialog:
  raw 422 code shown as copy, agency ULID replacing the name in the picker, no upfront `approved`
  gate), `046d26c` (the roster "All" chip promised a total the backend never returns — renamed
  "Active", `ended` chip added), `530d7d8` + `bdc957b` (admin-connected mail body trimmed: the
  outside-agreement rationale and the mechanism narration both removed, ×24), `dd65868` (canonical
  403 envelope — see **AH-052** — plus the closed-thread composer state and the two AH-051
  notification types registered in the FE `LIVE_TYPES`), `d381a77` (an `ended` relation could be
  re-added to a talent pool, undoing D-6's membership deletion). Only the last is a genuine gap in
  D-3's status sweep; the rest are presentation seams the suite never asserted, or copy judgments.
  Per-fix bug/root-cause/pin, the risk answers (**zero diffs on all three break-revert subjects**),
  three fresh break-reverts on the new guards, and two accept-as-untestable notes are in the
  review's **Post-close addendum**. Found by Pedram in eyes-on, fixed by Cursor.
- **Ref:** kickoff "Admin-initiated connections + contact-gate fix + first termination path";
  review file [`admin-connections-review.md`](admin-connections-review.md) (incl. the post-close
  addendum); commit-pair (this entry's landing commit) + the six fix commits above.

### AH-050 · "Who appears in your content?" — optional companion multi-select on the creator profile

- **Status:** Landed (push HELD)
- **Commits:** `84521e7` — `feat(creators): "Who appears in your content?" companion multi-select (AH-050)`; docs commit (this commit) — `docs(creators): content_companions — AH-050 entry, review, tech-debt extension`.
- **Date:** 2026-07-19
- **Why:** Agencies casting campaign briefs need to know who regularly appears in a
  creator's content (partner, kids, pets, roommates…) — e.g. a dog-food brand wants
  creators whose content features dogs. Today that signal doesn't exist anywhere on the
  profile.
- **What:** One additive-nullable `jsonb` column `creators.content_companions` holding
  a subset of a fixed 11-key registry (partner, baby_toddler 0–3, young_kids 4–12,
  teens 13–17, adult_children, parents_grandparents, extended_family_friends, pets_dogs,
  pets_cats, pets_other, roommates). Self-declared, optional, empty (null OR `[]`) =
  undisclosed; **completeness-inert**; **admin read-only**; same visibility class as
  accent (AH-022): creator-self, discover (card payload + detail render), roster
  (list + detail), admin detail. Wizard Step 2 gains a chip group (categories pattern
  minus select-all, `data-testid="profile-companions-chip-<key>"`); display surfaces
  render via the shared `CategoryChips`. Display-only in v1 — no filtering (logged
  follow-up). i18n ×24 in both apps with real MT baselines incl. the flaky 10.
- **Touched:** migration `2026_07_19_100000`; `Creator` model; `UpdateProfileRequest`
  (SOT const `CONTENT_COMPANION_KEYS` + rules); `CreatorResource`,
  `CreatorDiscoveryResource`, `CreatorPublicProfileResource`,
  `AgencyCreatorDetailResource`, roster `toRow` + both column projections;
  `ProfileBasicsForm.vue`; discover-profile + roster-detail + admin-detail pages;
  api-client types (6 declarations); Playwright happy-path; 48 locale files; 14 new
  backend test cases (`ContentCompanionsTest`) + extended keyset/value/parity tests +
  9 new frontend spec cases.
- **Decisions:** D1 naming `content_companions` (casting frame — "household" rejected);
  D2/Q2 FE-registry parity inherited as debt (AH-019 tech-debt entry extended to cover
  both fields, one resolution closes both); Q3 admin read-only row via the
  account-details pattern (no `EditFieldRow` change); Q4 card-payload cost accepted and
  recorded; Q5 `[]` persists as-is, null and `[]` both = undisclosed (round-trip
  pinned); D6 inertness + D7 admin-rejection both §5.34-pinned **and** §5.35
  break-revert-proven; GDPR purpose section (no counts/ages, no Art. 9 inference,
  casting-framed helper text, not audited) in the review file.
- **Ref:** review file [`content-companions-review.md`](content-companions-review.md)
  (Production posture §5.40, D1–D11 evidence, both break-reverts verbatim, gate table);
  I1–I7 inventory + kickoff in the session record.

### AH-049 · Master agreement content refresh + version bump to v1.1

- **Status:** Landed (push HELD)
- **Commits:** `77ef15b` — `feat(creators): master agreement content refresh + version bump to v1.1`; docs commit — `docs(creators): master agreement v1.1 — AH-049 entry, tech-debt update, review`.
- **Date:** 2026-07-17
- **Why:** Pedram supplied the finalized Catalyst Creator Terms & Conditions PDF. The
  live click-through agreement predated it (missing the revision-rounds and 30-day
  payment clauses, and the older shorter portfolio wording). Swap the content in and — the
  deliberate part — **bump the version label 1.0 → 1.1**, resolving the AH-029 tech-debt
  _direction_: "1.0" already labelled two historical documents, so from now on every content
  change bumps the label.
- **What:** Full rewrite of the server-rendered `master-agreement.en.md` to the supplied
  PDF — **adds clause 2.4** (revision rounds: up to three per Deliverable unless the Brief
  says otherwise; further amendments are a Change under 2.3 only on written confirmation),
  **adds clause 4.3** (Fees payable within 30 days of Catalyst's wave sign-off), and
  **expands clause 7.3** (restores the portfolio-consent request mechanism). Entity
  (Catalyst Performance Ltd, 13632394) and governing law (England & Wales) unchanged; H1
  and the `## 2. Services` heading kept byte-identical (test contract). `CURRENT_VERSION`
  bumped `1.0 → 1.1`; the in-file `**Version:**` line bumped to `1.1 — Effective 2026-07-17`.
  New acceptances now snapshot the new text + precise `'1.1'`; existing signed contracts are
  untouched (immutable accept-time snapshots) and keep their `'1.0'` string. **No re-consent
  flow** — pre-swap signees are not re-prompted (a conscious product/legal deferral, still
  tied to the open AH-029 counsel thread).
- **Touched:** `apps/api/resources/contracts/master-agreement.en.md`,
  `apps/api/app/Modules/Creators/Services/ContractTermsRenderer.php` (`CURRENT_VERSION`),
  `apps/api/tests/Feature/Modules/Creators/ContractTermsEndpointTest.php`,
  `apps/api/tests/Feature/Modules/Creators/ClickThroughContractRecordTest.php`,
  `apps/main/src/modules/onboarding/components/ClickThroughAccept.vue` (a11y docstring
  example only). Docs: this entry, `tech-debt.md` (version-label entry updated, not deleted),
  `docs/reviews/master-agreement-v1-1-review.md`, `RESUMPTION-TEMPLATE.md`. **No i18n, no
  migration, no schema change** — the SPA label `"Master Creator Agreement v{version}"`
  interpolates the version at runtime, so no locale file changed.
- **Decisions:**
  - **Version mechanism:** the single owner `CURRENT_VERSION` drives the endpoint, the
    snapshot write, and the SPA label. The integer column `contracts.version` stays `1`
    (`(int)'1.1' === 1` — the documented lossy major-version mapping); the **precise string**
    in `signed_signature_data.version` and the **body snapshot** are the authority. Nothing in
    the codebase compares version labels (re-verified post-AH-042/048; the only other
    `.version` references are the unrelated `CampaignDraft` revision counter).
  - **Snapshot immutability (§5.34):** a new Pest case pins that a pre-swap `'1.0'` row is
    byte-untouched (old body, `version === 1`, string `'1.0'`) after the source + constant
    bump, and that re-entering the accept path is an idempotent no-op that never re-snapshots.
  - **Test strengthening + break-revert (§5.35):** I3 proved the pre-swap pins were
    content-blind (they only pinned the unchanged H1 / `2. Services` heading, and version via
    constant). New pins assert the presence of clauses 2.4 / 4.3 and the precise `'1.1'`
    string; verified by deleting clause 2.4 from the markdown → the three content pins red →
    revert → clean `git diff` → re-green.
  - **Transcription fidelity:** faithful to the PDF with four recorded deviations (privacy
    URL substituted for the placeholder; "Deliveable" typo corrected to "Deliverable";
    dash/apostrophe normalization; page-marker stripping) — full list in the review file's
    Transcription-deviations block.
- **Verification:** full backend Pest (1870 passed / 1 skipped / 6604 assertions), Pint
  `--all`, PHPStan, apps/main Vitest (1187 green; 3 concurrent-load timeout flakes re-run
  green in isolation), vue-tsc, ESLint (0 errors), api-client (196), 23-locale parity, and the
  Playwright `creator-wizard-happy-path` contract-step run (green — new longer content
  traverses the AH-028 scroll gate).
- **Ref:** `77ef15b` (feat) + docs commit (this entry); review file
  `docs/reviews/master-agreement-v1-1-review.md`. Engineering review only — whether holding
  existing signees on their old snapshots without re-consent is legally sound remains a
  question for counsel (AH-029 thread), **not** blessed here.

### AH-048 · Incomplete-creator email nudge (scheduled, flag-gated, once-only)

- **Status:** Landed (push HELD)
- **Commits:** `3d37f21` — `feat(creators): incomplete-creator email nudge (flag-gated, once-only, capped)`; `1870d1f` — `docs(creators): incomplete-creator nudge — flags, runbook, tech-debt, review`
- **Date:** 2026-07-16
- **Why:** Self-serve creators who sign up but stall in `application_status = incomplete` get no follow-up — they simply never finish. A one-time nudge recovers a slice of that abandoned-onboarding cohort, split by whether the blocker is an unconfirmed email (verify link) or an unfinished profile (finish-profile deep link).
- **What:** A daily `creators:send-incomplete-nudges` command (registered `->daily()` in `withSchedule()`) delegating to `IncompleteCreatorNudgeService`. It emails self-serve creators sitting incomplete for **48h+**, in two variants — verify-email (`email_verified_at IS NULL`, fresh `EmailVerificationToken` + `/auth/verify-email?token=`) and finish-profile (`/onboarding`). Gated by a new default-OFF Pennant flag toggled from the admin Feature-flags page. Once-only via a new nullable `creators.incomplete_nudge_sent_at` stamp; per-run cap (default 50, oldest-first) via `--limit`; `--dry-run` previews counts and mutates nothing. Strings localized across all 24 `lang/*/creators.php`; full loop → detailed review file.
- **Touched:** `Modules/Creators` (Features/`IncompleteCreatorNudgeEnabled`, Enums/`IncompleteCreatorNudgeVariant`, Services/`IncompleteCreatorNudgeEligibility` + `IncompleteCreatorNudgeService`, Mail/`IncompleteCreatorNudgeMail` + 2 Blade views, Support/`IncompleteNudgeReport`, `CreatorsServiceProvider`, `Creator` model), `Console/Commands/SendIncompleteCreatorNudges`, `bootstrap/app.php`, `Modules/Admin` `AdminFeatureFlagController`, migration `2026_07_16_100000_*`, `lang/*/creators.php` ×24, tests (eligibility, mail render, command); docs (`feature-flags.md`, `runbooks/production-queue-worker.md` §7, `tech-debt.md`, `RESUMPTION-TEMPLATE.md`, review file). **No frontend/`packages` changes** — the admin flags page lists the flag from the API.
- **Decisions:**
  - **Flag default-OFF + admin registry (D1).** New `incomplete_creator_nudge_enabled` (default-OFF Closure, the `KycVerificationEnabled` shape) added to `AdminFeatureFlagController::FLAGS` (English label, the house non-i18n admin pattern) — the flip inherits the reason-required `feature_flag.toggled` audit flow. `CreatorResource.wizard.flags` (the exact-3-key pin) untouched.
  - **Self-serve origin only, Q1 exclusion + rejected alternatives (D2).** Excludes any creator with an `agency_creator_relations` row bearing `invitation_sent_at IS NOT NULL` (bulk-invite / connection-request) — a conservative over-exclusion so nobody whose correct next step is _accept-invite_ gets a verify-email link. **Rejected:** `users.password` presence (every row is hashed regardless of origin) and `users.last_name` nullability (nullable + added late in AH-023, never an origin signal) — recorded so the predicate is not "simplified" into something broken. Plus a plan-pause extension: `is_suspended = false` (a suspended user hits the login wall).
  - **D3 lossiness (anchor = `creators.created_at`).** The 48h floor is measured off `creators.created_at`, not a `became_incomplete_at` column (not built — v2 territory). A reopened rejected→incomplete row becomes eligible on reopen if never nudged — accepted (genuinely old + incomplete), and the once-only stamp caps it at one.
  - **50-cap, oldest-first (production-safety).** `--limit=N` (default 50), oldest-first (`created_at, id`), a per-run total across both variants — a backlog drains deterministically over successive days; only the capped set is stamped (no over-stamping); `--limit=0`/non-numeric fails loudly.
  - **Token safety = the resend path.** The verify variant mints via `EmailVerificationToken::mint()` — the same call the resend endpoint uses (`EmailVerificationService::resend()` → `SignUpService::sendVerificationMail()`). `mint()` is a pure HMAC with no store, so a fresh mint neither invalidates an older outstanding token nor risks a uniqueness/collision; single-use stays carried by `users.email_verified_at`.
  - **GDPR Contract framing (D5).** Transactional, not marketing — lawful basis is Contract (completing a registration the creator started), so the copy is service-framed with zero promotional language and **no unsubscribe link**; the `onboarding-nudge` envelope tag keeps it out of any future marketing stream.
  - **Deploy obligations (D8).** Production now needs the `schedule:run` cron/timer (documented for the first time in `production-queue-worker.md` §7) or nothing fires; first-enable ritual is dry-run → read counts → flip the flag in admin. Migration is additive-nullable only; flag ships OFF; the command's only write is the `incomplete_nudge_sent_at` stamp.
- **Ref:** [`docs/reviews/incomplete-creator-nudge-review.md`](incomplete-creator-nudge-review.md); kickoff decisions D1–D8 + Q1–Q3 + the production-safety addendum.

---

### AH-047 · Creator sees a green "post verified" closure banner

- **Status:** Landed (push HELD)
- **Commit:** `aca03b0` — `feat(creators): show verified-by-agency success banner`
- **Date:** 2026-07-13
- **Why:** After a post was verified — automatically (`live_verified`) or by the agency's manual
  override (`manually_verified`) — the creator detail page showed nothing new: the status chip
  changed but no surface said "you're done." (Pedram's report: the page just goes quiet.)
- **What:** `CreatorAssignmentDetailPage.vue` gains an `isVerified` computed
  (`live_verified || manually_verified`) and a green success `v-alert`
  (`assignment-verified-notice`) in the state-dependent action slot: "Your post has been verified
  by the agency. This assignment is complete — no further action is needed." New i18n key
  `creator.ui.assignments.detail.verifiedNotice` across all 24 `creator.json` locales.
- **Touched:** `CreatorAssignmentDetailPage.vue` (+spec: manual + live variants),
  `locales/*/creator.json` ×24.
- **Decisions:**
  - **One message for both verified states** — the creator doesn't need to know whether a human
    or the checker confirmed it; "verified by the agency" covers both truthfully.
  - The Posted-content history line keeps the row's factual last automatic result (e.g. "Not
    found" under a manual override) — the banner above carries the assignment-level truth.
  - **Ruling (with AH-046):** the initial pass left this key in English for the flaky 10, matching
    surrounding placeholder strings — rejected on review; no English fallback for new
    creator-facing copy, all 24 locales (including the flaky 10 — `bg, el, et, fi, ga, hu, lt, lv,
mt, ro`) ship a real MT baseline at merge time, same standard as AH-028.
- **Ref:** report "when we manually verified, or automatically verified, we should show a message
  in green … so the creator knows that the process is done".

---

### AH-046 · Failed-verification copy tells the creator the agency can resolve it too

- **Status:** Landed (push HELD)
- **Commit:** `48f7afc` — `fix(creators): clarify failed-verification copy mentions manual agency review`
- **Date:** 2026-07-13
- **Why:** The creator-side "We couldn't verify your post" alert only said "check the link and
  resubmit" — implying the creator MUST act even when their link is fine (a false verification
  failure). With AH-045 giving the agency the Resolve action everywhere, the copy should say so.
- **What:** Rewrote `creator.ui.assignments.detail.resubmitInPlace.intro` to a two-branch
  instruction: link wrong → correct and resubmit below; link already correct → no action needed,
  the agency will review and can verify manually. Translated across all **24 SPA `creator.json`**
  locales — also fixed the pre-existing garbled Czech/Slovenian-mix text in this exact line for
  `hr`, `sk`, `sl`, and a stray mixed-language word in `bg` (incidental to the rewrite; the
  broader corruption in those three files beyond this one line is unrelated and tracked in
  `tech-debt.md`).
- **Touched:** `locales/*/creator.json` ×24. Copy-only — no logic or key changes.
- **Decisions:**
  - Keep the same single `intro` key (no new keys); parity gate stays green.
  - **Flaky-10 MT baseline (ruling, applies retroactively to this key too):** the initial pass
    left the 10 flaky locales (`bg, el, et, fi, ga, hu, lt, lv, mt, ro`) on English copy, reasoning
    that it matched already-English surrounding strings in those files. **Rejected on review** —
    "match the surrounding English" just inherits pre-existing debt rather than fixing it. All 10
    now carry a real MT-baseline translation of this key, same standard as AH-028 and AH-047.
- **Ref:** report "we should tell the creator … if the link is correct wait for the agency to
  verify the link manually".

---

### AH-045 · Resolve action surfaced on the board card drawer + Drafts tab rows

- **Status:** Landed (push HELD)
- **Commit:** `55fc474` — `feat(campaigns): surface manual Resolve action for failed verifications`
- **Date:** 2026-07-13
- **Why:** After a failed post verification, the **Resolve** action lived only on the Creators-tab
  row — the agency operator looking at the board card drawer's Detail timeline (the "Live verified —"
  row) or at the Drafts tab had no way to act (Pedram's report + explicit request for both spots).
- **What:**
  - **Board card drawer** (`BoardCardDrawer.vue`): a `Resolve` button now sits inline on the
    **Live verified** timeline row when the assignment is `posted` and the LATEST posted-content
    row's verification is `not_found`/`mismatch` (the D-7 detail already carried the data —
    `posted_content` is newest-first). The drawer emits a `CampaignAssignmentResource` stub;
    `BoardView` closes the card drawer and bubbles it to `CampaignDetailPage`, which opens the
    existing page-level `ResolveVerificationDrawer`. New `canResolve` prop threads the `review`
    ability down (`:can-resolve="canReview"`).
  - **Drafts tab** (`DraftsTab.vue`): a warning-colored `Resolve` button renders next to `Review`
    on rows meeting the same gate, emitting `open-resolve` with the same assignment stub the Review
    flow uses. `onResolved` now also reloads the Drafts tab (mirrors `onReviewed`).
  - **Backend** (`CampaignDraftListItemResource` + `CampaignDraftController`): the draft-list
    assignment stub now emits `verification_status` (the latest posted row's status, D-7 mirror),
    with `assignment.latestPostedContent` eager-loaded. api-client type extended (optional field —
    back-compat).
- **Touched:** `BoardCardDrawer.vue` (+spec), `BoardView.vue`, `DraftsTab.vue` (+spec),
  `CampaignDetailPage.vue`, `packages/api-client` `campaign.ts`, `CampaignDraftListItemResource`,
  `CampaignDraftController`, `CampaignDraftListTest` (latest-post status + null cases).
- **Decisions:**
  - **One drawer, three doors, zero new backend surface:** all three UI entry points (Creators
    tab, Drafts tab, board drawer) open the SAME pre-existing page-level `ResolveVerificationDrawer`
    with the same `CampaignAssignmentResource` stub shape, calling the same pre-existing
    `manuallyVerify` / `requestResubmitFresh` / `requestResubmitInPlace` endpoints and the same
    authorization gate (`canReview`) — no new backend action, route, or authorization path; this
    chunk is UI wiring only (confirmed: `ResolveVerificationDrawer.vue` has zero diff in this batch).
  - **`verification_status` is additive and back-compat:** a new, optional field on the existing
    `CampaignDraftListItemResource` assignment stub (agency-only resource — the route sits under
    `auth:web + tenancy.agency`), null when `latestPostedContent` isn't eager-loaded; the
    `packages/api-client` type change is optional (`?:`), so no existing consumer breaks.
  - **Same gate everywhere:** `canReview && status === 'posted' && verification ∈ {not_found,
mismatch}` — copied verbatim from the Creators-tab `canResolveVerification`.
  - No new i18n keys — reuses `app.campaigns.resolution.action` ("Resolve").
- **Ref:** report "no place to verify it or manually verify it" → request "add the resolve button
  on the card details … and on the draft tab next to review".

---

### AH-044 · Draft submit — a link alone is a valid draft (media no longer mandatory)

- **Status:** Landed (push HELD)
- **Commit:** `ebf736f` — `feat(creators): allow link-only draft submissions`
- **Date:** 2026-07-13
- **Why:** A creator added an external link to a draft but the **Submit/Resubmit** button stayed dead
  with no explanation (Pedram's report). The draft composer required at least one uploaded **media**
  file — a link alone couldn't carry a draft — and nothing told the creator why the button was disabled.
- **What:**
  - **Backend** (`CreatorAssignmentDraftController::submitDraft`): `media` relaxed from
    `required|array|min:1` to `nullable|array`; a new **"at least one of {media, links}"** invariant is
    enforced after validation, returning `422 draft.empty` when both are empty. Empty media now persists
    as `null` (mirrors the `links` normalisation).
  - **Frontend** (`CreatorAssignmentDetailPage.vue`): the submit gate is now
    `(readyMedia > 0 || draftLinks > 0) && !mediaUploading`, so a link alone enables submit. Added an
    `emptyHint` caption next to the button explaining the requirement while the draft is empty.
  - New i18n key `creator.ui.assignments.detail.draft.emptyHint` across all **24 SPA `creator.json`**
    locales (full parity gate).
- **Touched:** `CreatorAssignmentDraftController`; `CreatorAssignmentDetailPage.vue`;
  `locales/*/creator.json` ×24; `CreatorAssignmentDraftTest` (link-only success + empty-draft 422),
  `CreatorAssignmentDetailPage.spec.ts` (gate + hint).
- **Decisions:**
  - **Media OR links** (not media-mandatory): a draft hosted entirely on an external link is a
    first-class draft. The only hard rule — "at least one of {media, links}" — is enforced once,
    after validation, in `submitDraft()`; submit and resubmit are the **same endpoint/method**
    (producing / contracted / revision_requested all route through it), so the rule applies
    identically to both.
  - **`media: null` is safe downstream:** the only reader of `media_attachments` outside the model
    is `CampaignDraftResource::mapMedia()`, which already null-coalesces to `[]` before
    serialization — so every consumer (`ReviewDraftDrawer`'s `.media.map(...)`, the board drawer's
    latest-draft row, which doesn't render media at all) sees a plain array, never `null`. The
    creator's own detail page doesn't render past-draft media either — no null-safety change was
    needed anywhere.
  - **Silent-disabled is a bug:** a disabled primary action always states its precondition (the
    `emptyHint`).
- **Ref:** report "added a link but couldn't resubmit, or submit".

---

### AH-043 · Toggle-OFF: the thread system message stops claiming a signed contract

- **Status:** Landed (push HELD)
- **Commit:** `b99ac31` — `fix(messaging): fork system-message copy for contract-less advances`
- **Date:** 2026-07-13
- **Why:** Direct follow-on to AH-042. With the per-campaign contract toggle OFF, the assignment
  **Messages** tab still showed the lifecycle system line _"The contract was signed — production can
  begin."_ (Pedram's report). AH-042 gated the _notification_ surface (Q1) but missed the **in-thread
  system message** — a third contract-announcement surface written by a separate listener. The false
  line also fired on the agency's manual proceed-without-contract path (contract-less since the
  decouple chunk).
- **What:**
  - `WriteSystemMessage` now forks the rendered copy on `contract_id`: a **contract-less**
    `AssignmentContracted` (`contract_id === null`) writes the new key
    `assignment.contracted_without_contract` → _"Production can begin."_; a real contract keeps
    `assignment.contracted` → _"The contract was signed — production can begin."_ Same Q1 discriminator
    (`contract_id === null`), so it covers **both** the requires=false auto-advance and the agency
    manual proceed-without-contract.
  - New i18n key `messaging.system.assignment.contracted_without_contract` added across **all 24 SPA
    locales** and `lang/*/messages.php`, reusing each locale's own "production can begin" clause
    (full 24-locale parity gate applied).
- **Touched:** `WriteSystemMessage` (listener); `lang/*/messages.php` ×24,
  `apps/main/.../locales/*/app.json` ×24; `SystemMessageTest` (split real vs. contract-less),
  `ChatPanel.spec.ts` (truthful no-contract render).
- **Decisions:**
  - **Neutral copy, not suppression:** `contracted` on an OFF campaign genuinely _does_ mean
    production can begin — only the "contract was signed" clause is false. A distinct, truthful key
    preserves the production-start milestone rather than dropping it.
  - **Same invariant as AH-042 Q1:** a contract-less advance never announces a contract, on any
    surface (notification, and now the thread system message + digest render).
  - **This closes a gap the AH-042 review itself missed:** that review's coverage table enumerated
    only the notification listener; `WriteSystemMessage` is a distinct `AssignmentTransitioned`
    consumer with the identical invariant and was never swept. Recorded as a dated,
    clearly-marked **Post-close addendum (AH-043, 2026-07-13)** appended to
    `docs/reviews/contract-toggle-off-flow-review.md`, with the review's original closed text left
    verbatim and unmodified above it.
- **Ref:** report "toggle off … in the messages i can still see the signing contract phase";
  see the Post-close addendum in `docs/reviews/contract-toggle-off-flow-review.md`.

---

### AH-042 · Toggle-OFF campaigns flow without contract involvement

- **Status:** Landed (push HELD)
- **Date:** 2026-07-13
- **Why:** A campaign's "Require a per-campaign contract" toggle (`requires_per_campaign_contract`)
  was set OFF but the assignment pipeline still dead-ended the creator at `accepted` with no step
  forward — identical to the ON behaviour. The decouple chunk had added an _agency_ escape button but
  the creator remained stuck. OFF must flow with **zero** contract involvement; ON stays as-is.
- **What:**
  - The state-machine `contract()` gate now reads `$contract !== null` — a **contract-less advance is
    permitted regardless of the `per_campaign_contract_enabled` flag** (the flag gates the contract
    _feature_, irrelevant when no contract is involved).
  - `CreatorAssignmentController::accept` **auto-advances** `accepted → contracted` (contract-less, one
    outer transaction) when the campaign toggle is OFF, landing the creator straight on the draft form.
  - The creator detail copy ("the agency will send a contract" / signing-disabled) now consults the
    campaign toggle via a new `requires_per_campaign_contract` meta key (belt-and-suspenders).
  - New one-shot idempotent command `campaigns:advance-contractless-accepted` (`--dry-run`,
    accepted-only + requires=false-only) to advance rows stuck before this shipped.
  - **Pre-existing false-fire fixed:** the agency proceed-without-contract path had been announcing
    "the creator accepted the contract" for contracts that never existed — the contract-acceptance
    notification is now gated on `contract_id !== null` everywhere.
- **Touched:** `CampaignAssignmentStateMachine`, `CreatorAssignmentController`,
  `CreatorAssignmentDraftController` (meta), `SendAssignmentNotifications`,
  `AdvanceContractlessAcceptedAssignments` (new command); `campaign.ts` type,
  `CreatorAssignmentDetailPage.vue`; backend + FE + console tests.
- **Decisions:**
  - **D1 (flag vs. toggle):** the toggle is the single source of "does this campaign need a contract";
    the flag is the single source of "is the contract feature operational." The machine permits
    `contract(null)` irrespective of the flag; the flag stays load-bearing for `contract !== null`.
  - **D5 (accept-time snapshot posture):** flipping the toggle ON after acceptance does **not**
    retroactively demand a contract (contracted rows stay contracted); flipping OFF advances stuck rows
    **only** via the D4 command or the agency button, never automatically on campaign edit.
  - **Q2 asymmetry (recorded):** the machine permits `contract(null)` while the agency
    proceed-without-contract _endpoint_ keeps its `flagGate` — the endpoint is part of the contract
    feature's surface (flag territory), the auto-advance is the absence of the feature (toggle
    territory). Manifests only when the flag is manually OFF; the D4 command drives the machine
    directly so remediation is never blocked.
  - **Uniform notification gate (incl. the pre-existing false-fire):** a contract-less advance never
    announces a contract acceptance, regardless of path (auto-advance, backfill, or agency button);
    the agency still learns of the accept itself.
  - **D6 (audit distinguishability):** three contract-less paths carry distinct audit signatures —
    accept-chained (`auto_advanced: true`), backfill (`auto_advanced: true, source: backfill`), agency
    manual (neither key).
  - **D4 post-deploy step:** run `php artisan campaigns:advance-contractless-accepted` once after
    deploy — **joins the AH-026 `creators:recompute-completeness` in the pending-deploy list**
    (see `RESUMPTION-TEMPLATE.md` Part 2). Idempotent; no scheduler.
- **Ref:** kickoff "Toggle-OFF campaigns flow without contract involvement" (investigation I1–I6);
  review `docs/reviews/contract-toggle-off-flow-review.md`.

---

> **AH-033 → AH-041 are one direct-iteration fix batch** (the AH-007 pattern: Pedram
> directs each change interactively, no per-item kickoff; one independent review + one
> close-out at the end). Nine themes, committed as small conventional commits
> (`cc86bb8 … fdbec40`, atop the AH-032 baseline `7051123`). Stop-gate exceptions taken
> mid-batch on Pedram's explicit call are recorded per entry. Close-out Steps 1–2 ran
> the full backend Pest suite, both SPA Vitest suites, and the **entire Playwright E2E
> suite (24/24 green — 22 main + 2 admin)** against all four new migrations. **This batch
> adds three schema migrations + one data backfill to the next deploy** (see the deploy
> note in `RESUMPTION-TEMPLATE.md` Part 2). Push HELD at close-out.

### AH-041 · Reject guard + board wiring (Cancelled / Rejected)

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** Rejecting a draft is a **terminal** action (the assignment ends, the creator
  cannot resubmit, the thread closes) but the agency got no warning before clicking it;
  and a rejected assignment's card stayed wherever it was — no board column reflected
  "rejected".
- **What:**
  - A confirmation dialog guards the terminal draft-reject action in `ReviewDraftDrawer`
    ("Rejecting is final… use Request changes instead"), with a "Keep reviewing" escape.
  - The default **"Cancelled"** board column is renamed **"Cancelled / Rejected"**, and the
    `assignment.draft_rejected` audit event is wired as a **10th default automation** that
    auto-moves the card to that column.
  - A **data backfill** migration renames existing default-named terminal-failure columns
    and inserts the new automation for boards that lack it.
  - Column name forced onto one line (`text-no-wrap` + `text-truncate`); the
    closed-conversation chat notice restyled from `info` to **`error`** (red).
- **Touched:** `apps/api/app/Modules/Boards/Support/BoardDefaults.php`,
  `apps/api/database/migrations/2026_07_13_110000_backfill_cancelled_rejected_board_column.php`,
  `apps/api/tests/Feature/Modules/Boards/{BoardApiTest,BoardAutomationServiceTest,BoardLazyHealTest,BoardProvisioningServiceTest,OverdueScanTest}.php`,
  `apps/main/src/modules/boards/components/BoardColumn.vue`,
  `apps/main/src/modules/campaigns/components/ReviewDraftDrawer.{vue,spec.ts}`,
  `apps/main/src/modules/messaging/components/ChatPanel.vue`,
  `apps/main/src/core/i18n/locales/*/app.json` (24, `rejectConfirm` block).
- **Decisions:** **reject now has a cross-module side effect** — Campaigns' draft-reject
  fires an audit event that the Boards automation engine consumes (a new Campaigns→Boards
  coupling, recorded here). The backfill **renames only default-named terminal-failure
  columns** (`name = 'Cancelled' AND is_terminal_failure = true`), so an agency that
  renamed the column keeps its name — **test-pinned** in `BoardProvisioningServiceTest`.
  Automation insert is **idempotent on `(board_id, event_key)`**. `down()` is deliberately
  **blunt** in the opposite direction: it **deletes ALL `assignment.draft_rejected`
  automations** (including any later seeded by provisioning — the default is now part of
  provisioning) and **conditionally renames back** any `Cancelled / Rejected` terminal-failure
  column to `Cancelled` (which would also catch a legitimately custom column of that exact
  name — low risk, since that name is now the default). The `is_terminal_*` flags stay
  semantic labels, not gating logic.
- **Ref:** `18d9845` (confirm dialog), `30bdcd8` (rename + automation + backfill),
  `1f16fe8` (one-line column + red notice). **Stop-gate exceptions** (Pedram's explicit
  call): the `rejectConfirm` i18n keys ×24 and the rename + data-backfill migration.

### AH-040 · Draft submissions — external links + chat-style composer

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** The draft form asked for **hashtags/mentions** that nothing consumed, the media
  input was a bare `v-file-input`, and creators needed to attach **external links**
  (hosted video, doc, reference) alongside files.
- **What:** Hid the hashtags/mentions inputs on **both** the creator draft form and the
  agency `ReviewDraftDrawer`; replaced the file input with a **chat-style two-icon
  composer** (paperclip = file, link = link dialog, mirroring the messaging composer);
  added **real external-link support** persisted on the draft (`links` jsonb) and rendered
  back on the review side.
- **Touched:** `apps/api/database/migrations/2026_07_13_100000_add_links_to_campaign_drafts.php`,
  `apps/api/app/Modules/Campaigns/Models/CampaignDraft.php`,
  `apps/api/app/Modules/Campaigns/Http/Resources/CampaignDraftResource.php`,
  `apps/api/app/Modules/Creators/Http/Controllers/CreatorAssignmentDraftController.php`,
  `apps/api/tests/Feature/Modules/Creators/CreatorAssignmentDraftTest.php`,
  `apps/main/src/modules/creators/pages/CreatorAssignmentDetailPage.{vue,spec.ts}`,
  `apps/main/src/modules/campaigns/components/ReviewDraftDrawer.{vue,spec.ts}`,
  `packages/api-client/src/types/campaign.ts`.
- **Decisions:** URL validation is a **`url:http,https` scheme allowlist**, **max 10 links
  / 2048-char url / 255-char name**. Links render as **plain anchors with
  `rel="noopener noreferrer"` + `target="_blank"`** (no preview fetch, no unfurl — a link
  is inert text). Hashtags/mentions follow the **AH-032 retained-and-preserved-by-omission
  pattern**: the columns, validation, and Resource emission stay; only the UI is dropped,
  so nothing is lost and re-surfacing them is a pure front-end change.
- **Ref:** `832f9ca` (links backend + migration + resource), `44afe5c` (composer + drop
  hashtags/mentions), `e1ee4b2` (Media label above the icons). **Stop-gate exceptions**
  (Pedram's explicit call, "do both a and b"): the `links` migration + api-client shape +
  validation rules (real link persistence, not just a visual affordance).

### AH-039 · Board card facelift + drawer Detail-tab redesign

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** The board card face and the drawer's Detail tab were sparse — no photo, no fee
  context, no deliverables, no progress at a glance.
- **What:**
  - **Card face:** creator avatar, **bold** name (matching the drawer header), deliverable
    chips, fee-per line, and the brand **aurora gradient** as the accent strip (replacing
    the per-column color token).
  - **Drawer Detail tab:** redesigned into an identity header (avatar + name + status +
    campaign · brand), **invite-offer terms** (fee / per / description / attachment),
    deliverable chips, a **five-step progress timeline**, and latest-draft / posted-link
    rows, with locale-aware date-format fixes.
  - Card face is **preserved across a move** (the `move` response re-selects avatar, fee,
    and decline-history so the face doesn't degrade after a drag).
- **Touched:** `apps/api/app/Modules/Boards/Http/Controllers/{BoardController,BoardCardController}.php`,
  `apps/api/app/Modules/Boards/Http/Resources/BoardCardResource.php`,
  `apps/api/app/Modules/Campaigns/Http/Controllers/CampaignAssignmentReviewController.php`,
  `apps/api/tests/Feature/Modules/Boards/{BoardApiTest,BoardManualMoveTest}.php`,
  `apps/api/tests/Feature/Modules/Campaigns/CampaignAssignmentReviewTest.php`,
  `apps/main/src/modules/boards/components/{BoardCard,BoardCardDrawer}.{vue,spec.ts}`,
  `apps/main/src/modules/boards/components/BoardColumn.vue`,
  `apps/main/tests/unit/architecture/form-error-pattern.spec.ts`,
  `packages/api-client/src/types/{board,campaign}.ts`,
  `apps/main/src/core/i18n/locales/*/app.json` (24, `board.drawer.detail` block).
- **Decisions:** **API-resource-shape stop-gate exception** — `BoardCardResource` now emits
  `avatar_url` + fee fields, and the review `show` emits `fee_per` / `offer_description` /
  `offer_attachment` (signed) / `invited_at`. Signed attachment URL is emission-scoped
  (60-min, AH-004). The aurora strip uses `var(--brand-aurora-gradient)` (an allowed
  surface per the architectural CSS-token lint); the `colorToken` prop was removed.
- **Ref:** `32e21f6` (concept card), `ec1596d` (keep face on move), `0930db1` (drawer
  Detail redesign), `3ebbfb4` (bold name). **Stop-gate exceptions**: API resource shape +
  the `board.drawer.detail` i18n keys ×24 (approved as items 1–5 of the proposal).

### AH-038 · Discover card redesign (Phase A — front-end only)

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** The discover card was a plain list tile; Pedram wanted a **photo-forward,
  concept-inspired** card (from an uploaded reference), explicitly **Phase A only** —
  pure restyle on existing data.
- **What:** Full-width hero avatar block, name with a connection-state indicator, an
  icon-based meta row (country + language/accent), ≤3 category chips with a **"+N"
  overflow** chip, and a footer row (connection state + view-profile icon). Cards made
  **~30% smaller** via tighter grid breakpoints, a **5:4 landscape** hero to match the
  concept ratio, and **CSS container queries** so text/chips/icons scale with the card
  (the font-to-card ratio holds as the viewport shrinks).
- **Touched:** `apps/main/src/modules/discover/pages/DiscoverPage.vue`.
- **Decisions:** **Phase A = pure front-end** — no backend, resource, gate, or i18n change
  (all data already on the wire). `container-type: inline-size` + `cqi`/`clamp()` units for
  proportional scaling. No stop-gate triggered.
- **Ref:** `7b49e54` (photo-forward restyle), `71800a0` (~30% smaller), `3e96a53` (5:4
  ratio), `fd3630e` (one-line categories + `+N`), `677cd64` (container-query scaling).

### AH-037 · Board card drawer — Campaign messages tab

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** Agencies wanted to read and reply to the per-assignment chat **from the board
  card** rather than navigating away to the campaign messaging surface.
- **What:** A **"Messages"** tab added as the **first and default** tab in the board card
  drawer, mounting the existing `ChatPanel` keyed per assignment; a "no conversation" note
  when the card has no assignment data.
- **Touched:** `apps/main/src/modules/boards/components/BoardCardDrawer.{vue,spec.ts}`,
  `apps/main/src/core/i18n/locales/*/app.json` (24, tab label + `none` note).
- **Decisions:** **`ChatPanel` reuses `agencyChatTransport` with ZERO new provisioning**
  — the AH-012 lesson held. The drawer is a **read/reply mount of the existing
  campaign-messaging surface**; it introduces no new thread-creation path and inherits the
  same Sprint-11 campaign-messaging gate. The Messages tab is **independent of the
  detail/movements fetch**, so it renders even if the Detail tab's data errors.
- **Ref:** `79298f8`. **Stop-gate exception**: the Messages-tab i18n keys ×24 (label +
  "no conversation" note).

### AH-036 · Invitation + admin readability fixes

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** Three small visibility problems: the admin **"Pending approval"** nav item was
  truncated, the creator invitation **fee + start/end dates** were crammed on one line, and
  the **"View post"** button was near-invisible in dark mode.
- **What:** Widened the admin sidebar `280px → 304px`; put fee and posting window on
  separate lines in the creator invitation list; brightened the View-post button
  (`secondary` → `primary`).
- **Touched:** `apps/admin/src/core/layouts/AdminLayout.vue`,
  `apps/main/src/modules/creators/pages/CreatorAssignmentsPage.vue`,
  `apps/main/src/modules/campaigns/pages/CampaignDetailPage.vue`.
- **Decisions:** Pure styling — no shape, prop, or i18n change. No stop-gate.
- **Ref:** `a4c778b` (sidebar width), `a073b47` (fee/date lines), `3286590` (View-post
  brightness).

### AH-035 · Re-offer after decline (declined → invited)

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** Re-inviting a **declined** creator silently no-op'd — the invite endpoint's
  idempotency returned the existing declined row with a `200`, so the agency saw a success
  toast but no new invitation and no updated offer ever reached the creator.
- **What:** A new state-machine edge `reofferAfterDecline` (`declined → invited`); the
  invite controller routes a declined existing row through it (other statuses keep the
  idempotent no-op); a muted **"Declined"** history tag surfaces on the Creators tab, the
  board card face, and the drawer; the creator-side **counter UI is removed entirely**.
- **Touched:** `apps/api/app/Modules/Campaigns/Services/CampaignAssignmentStateMachine.php`,
  `apps/api/app/Modules/Campaigns/Http/Controllers/CampaignAssignmentController.php`,
  `apps/api/app/Modules/Campaigns/Http/Resources/CampaignAssignmentResource.php`,
  `apps/api/app/Modules/Campaigns/Models/CampaignAssignment.php`,
  `apps/api/database/migrations/2026_07_12_110000_add_previously_declined_to_campaign_assignments.php`,
  `apps/api/app/Modules/Boards/Http/{Controllers/BoardController.php,Resources/BoardCardResource.php}`,
  `apps/api/tests/Feature/Modules/{Campaigns/CampaignAssignmentStateMachineTest,Campaigns/CampaignAssignmentInviteTest,Boards/BoardApiTest}.php`,
  `apps/main/src/modules/boards/components/{BoardCard,BoardCardDrawer}.{vue,spec.ts}`,
  `apps/main/src/modules/campaigns/pages/CampaignDetailPage.{vue,spec.ts}`,
  `apps/main/src/modules/creators/pages/CreatorAssignmentsPage.{vue,spec.ts}`,
  `packages/api-client/src/types/{campaign,board}.ts`.
- **Decisions:**
  - `declined → invited` **overwrites the full offer** (fee / currency / per / description /
    attachment) + **clears `responded_at`** + **raises `previously_declined`**.
  - **Fail-closed from any non-declined source** (`assertSource([Declined])`) — the batch's
    only state-machine change, so a **break-revert was executed at close-out** (Part A3):
    widening the guard to include `Accepted` turned the fail-closed unit test red
    (`reofferAfterDecline: a non-declined source throws invalid_transition`), then reverted
    to green — proving the guard is load-bearing.
  - **Idempotent no-op preserved** on non-declined existing rows (invited/accepted/etc.
    still return the existing row unchanged).
  - Audit verb **reuses `assignment.re_invited`** (`AssignmentReInvited`) — no new action.
  - The **creator counter UI is removed** while the **counter API remains fail-closed**
    (`invited`-only) — recorded as **API-without-UI tech-debt**.
  - `previously_declined` is **agency-side only** (`CampaignAssignmentResource` +
    `BoardCardResource`), **never creator-visible** (verified, S7).
- **Ref:** `34f5e84` (machine edge + migration), `64222b5` (api-client),
  `5626ddf` (history tag + drop counter), `2d56cbd` (board resource),
  `c9cba2a` (api-client board), `edfc56e` (card + drawer tag). **Stop-gate exception**
  (Option 2, Pedram's explicit call): the `previously_declined` migration + state-machine
  edge + resource shape.

### AH-034 · Invite-offer context — fee-per, description, attachment, roster avatars

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** An invite carried only a bare fee. Agencies wanted to say what the fee is **per**
  (e.g. "per script"), add a free-text **description** of expectations, attach a **file**,
  and see **real creator photos** (not initial avatars) in the invite modal.
- **What:** Added `fee_per` + `offer_description` free-text to the invite payload and the
  assignment; a **presigned-S3 offer attachment**, **campaign-keyed** (uploaded once per
  invite batch, before any assignment row); surfaced the offer context on the invitation
  card and the creator's assignment surfaces; showed real `avatar_url` in the invite
  roster.
- **Touched:** `apps/api/app/Modules/Campaigns/Http/{Controllers/CampaignAssignmentController.php,Requests/InviteAssignmentRequest.php,Resources/CampaignAssignmentResource.php}`,
  `apps/api/app/Modules/Campaigns/Models/CampaignAssignment.php`,
  `apps/api/app/Modules/Campaigns/Routes/api.php`,
  `apps/api/app/Modules/Campaigns/Services/AssignmentOfferAttachmentUploadService.php`,
  `apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php`,
  `apps/api/app/Modules/Creators/Http/Controllers/{CreatorAssignmentController,CreatorAssignmentDraftController}.php`,
  `apps/api/database/migrations/2026_07_12_100000_add_offer_fields_to_campaign_assignments.php`,
  `apps/api/tests/Feature/Modules/{Campaigns/CampaignAssignmentInviteTest,Creators/CreatorAssignmentTest,Agencies/AgencyCreatorRosterTest}.php`,
  `apps/main/src/modules/campaigns/{api/campaigns.api.ts,components/InviteCreatorsDialog.vue,pages/CampaignDetailPage.vue}`,
  `apps/main/src/modules/creators/pages/{CreatorAssignmentDetailPage.vue,CreatorAssignmentsPage.{vue,spec.ts}}`,
  `packages/api-client/src/types/{campaign,agency}.ts`,
  `apps/main/src/core/i18n/locales/*/app.json` (24).
- **Decisions:**
  - The presigned flow **mirrors the messaging-attachment posture**: supported raster
    images are re-encoded/EXIF-stripped at complete time (`PortfolioImageProcessor`, 50 MP
    decompression-bomb guard); **non-image types are stored without content sniffing** —
    recorded as **tech-debt** (extends the platform-wide AV gap).
  - **Emission-scoped signed URLs** (60-min TTL, AH-004 posture), minted only inside an
    already-authorized resource emission.
  - **Cross-campaign prefix isolation pinned** — `assertUploadBelongs` requires the
    `upload_id` to sit under `agencies/{agency}/campaigns/{campaign}/offer-attachments/`;
    cross-campaign / cross-agency paths are rejected.
  - **`tenancy.md §4` updated in the closure commit** (`fdbec40`) with the two attachment
    routes, annotated as full-standard-tenant-stack (NOT scope bypasses).
  - Roster `avatar_url` added on a **bounded, paginated** list (the AH-013 precedent — not
    an N+1 concern).
- **Ref:** `ac76e0f` (backend + migration + service + routes), `eb901db` (api-client),
  `6b2dc5a` (invite dialog: Per + description + attachment + real avatars),
  `8e9093b` (creator sees the offer context). **Stop-gate exception** (Items 1 + 3,
  Pedram's explicit call): the offer-fields migration + resource shape + validation +
  two new routes + i18n keys.

### AH-033 · Campaign overview — name, duration, full description, contract requirement

- **Status:** Landed
- **Date:** 2026-07-13
- **Why:** The campaign overview should show the campaign **name**, its **duration**, and
  the **full description**, drop the **Objective (UGC)** row, and state whether the campaign
  **requires a per-campaign contract**.
- **What:** Show campaign name + start/end duration; removed the objective row; render the
  full description **without** Vuetify's subtitle truncation; added a "Requires a
  per-campaign contract" row as the **last** item.
- **Touched:** `apps/main/src/modules/campaigns/pages/CampaignDetailPage.vue`.
- **Decisions:** **No new i18n key** — reused existing keys and represented the
  contract-requirement boolean with an **icon** (Required / Not required) rather than new
  text keys, keeping the item inside the fast batch. A scoped style overrides
  `v-list-item-subtitle` truncation (`white-space: pre-wrap; word-break: break-word;`). No
  backend or resource change — everything reads from existing `CampaignResource`
  attributes.
- **Ref:** `cc86bb8` (name + duration + full description, drop objective), `9805b3b`
  (contract-requirement row), `0ae30d9` (row moved to last). No stop-gate (existing i18n +
  icon for the boolean).

### AH-032 · Campaign-creation form simplification

- **Status:** Landed
- **Date:** 2026-07-12
- **Why:** The campaign create/edit form asked for more than agencies needed: an `objective`
  select (rarely meaningful — most work is UGC), a write-only `target_creator_count`, and a
  structured brief block (`deliverables` / `hashtags` / `usage_rights`) that nothing in the product
  ever rendered back. The brief inputs also carried a latent data-loss bug (see Decisions).
- **What:** Removed three things from the form, relaxing (never breaking) the API contract:
  - **Objective (D-1):** dropped the select. `CreateCampaignRequest` now validates `objective` as
    `['sometimes', Enum]` and `prepareForValidation()` defaults it to `ugc` when absent. The enum,
    column, `CampaignResource` emission, and Overview-tab display row are untouched — existing
    campaigns keep and display their objective; new ones default to UGC. An explicit objective in a
    payload is still honored.
  - **Target creator count (D-2):** dropped the input. Column, `sometimes|nullable` validation, and
    Resource emission stay — write-only became API-only. No backend change (omission preserved by
    `sometimes`).
  - **Brief (D-3):** removed the three inputs and `assembleBrief()`; the form no longer sends `brief`
    at all. Backend brief validation and Resource emission are untouched. On edit, omission +
    `sometimes` preserves the stored brief blob byte-identical.
  - **Description (D-4):** absorbs the prose role via a new persistent hint
    (`app.campaigns.fields.descriptionHint`) inviting deliverables and usage terms as free text.
    `max:5000` unchanged.
  - **i18n (D-5):** removed the orphaned `fields.{targetCreatorCount,deliverables,deliverablesHint,`
    `hashtags,hashtagsHint,usageRights}` and `board.drawer.detail.deliverables` across all 24
    locales; added `fields.descriptionHint` ×24 (real MT baseline for the 10 flaky locales, not
    English fallback). `fields.objective` + the `objective.*` block are **kept** — the Overview tab
    consumes them. Parity green.
- **Wipe-bug fix (by omission, not by design):** the shipped form rebuilt the entire `brief` jsonb
  from only its three visible inputs on every save, silently wiping any other stored sub-keys
  (`dos`/`donts`/`mentions`/`links`/`attachments`) written by any other path. Removing the inputs so
  the form stops sending `brief` eliminates the wipe as a side effect of the simplification — it is
  fixed **by omission, not by a deliberate merge fix**. A named regression test
  (`preserves the stored brief byte-identical when the edit omits it`) pins this as an invariant, and
  a forward-guard is recorded in `tech-debt.md` so a future brief editor can't reintroduce the class.
- **Touched:** `apps/api/app/Modules/Campaigns/Http/Requests/CreateCampaignRequest.php`,
  `apps/api/tests/Feature/Modules/Campaigns/CampaignCrudTest.php`,
  `packages/api-client/src/types/campaign.ts`,
  `apps/main/src/modules/campaigns/components/CampaignForm.vue`,
  `apps/main/src/modules/campaigns/pages/CampaignCreatePage.vue`,
  `apps/main/src/modules/campaigns/pages/CampaignDetailPage.vue`,
  `apps/main/src/core/i18n/locales/*/app.json` (24), `docs/tech-debt.md`.
- **Decisions:** contract only relaxes (`objective` optional at edge + in the TS mirror); the form
  never sends `brief`/`target_creator_count`, preserving stored values by omission via backend
  `sometimes` rules; `seedEditForm()` deliberately does NOT re-seed the removed fields (re-seeding
  would revive the overwrite path and make the preservation test theatre). Out of scope, logged not
  built: creator-visible campaign description/brief (product gap — `tech-debt.md`); the vestigial
  `posting_window_*` fields absent from the form (validated backend, no input); admin campaign
  surfaces. No Playwright exposure exists for campaigns — none created this chunk.
- **Gates:** backend Campaigns suite 167 passed; `CampaignCrudTest` 16 passed (3 new); FE campaigns
  vitest 68 passed (no spec edits needed); api-client + main typecheck clean; ESLint clean; Pint +
  PHPStan clean; locale parity 23/23. Break-revert on the brief-preservation invariant confirmed it
  bites (forced `brief = null` in the controller → test red → reverted, empty diff).
- **Ref:** `d1f2608` (feat) + `797ba05` (docs); independent review approved and closed in the AH-032
  close-out commit (`docs/reviews/campaign-form-simplification-review.md`, Status: Closed). Pushed on
  Pedram's call at close-out.

---

### AH-031 · Platform rebrand: Engine C → Catalyst Engine

- **Status:** Landed
- **Date:** 2026-07-12
- **Why:** The platform name was still "Engine C" across emails, SPA titles, and backend strings.
- **What:** Two-lever rollout — `APP_NAME` first (cascades through every mail surface), then
  everything else: both SPA titles/`VITE_APP_NAME`, 48× `app.json` titles, 24× `lang/app.php`, the
  API root JSON response, the seeded admin display name, and brand-layer code comments
  (`packages/design-tokens`, `packages/ui` comment-only, fan-out diff-verified against both SPA
  consumers).
- **Touched:** `apps/api/.env(.example)`, `apps/main/.env(.example)`, `apps/admin/.env(.example)`,
  `apps/api/lang/*/app.php` (24), `apps/main/src/core/i18n/locales/*/app.json` (24),
  `apps/admin/src/core/i18n/locales/*/app.json` (24), `apps/api/routes/web.php`,
  `apps/api/database/seeders/Sprint1IdentitySeeder.php`, `apps/main/index.html`,
  `apps/admin/index.html`, comment-only touches in `packages/design-tokens`, `packages/ui`,
  `apps/api/config/mail.php`, `apps/api/.gitignore`,
  `apps/api/app/Modules/Creators/Enums/ContractKind.php`,
  `apps/api/app/Modules/Creators/Services/CreatorWizardService.php`, a contracts-table migration
  docblock, and `apps/api/resources/views/vendor/mail/html/themes/catalyst.css`. Test assertions
  updated in `apps/main`/`apps/admin` unit specs and `apps/main/playwright/specs/smoke.spec.ts`.
- **Decisions:** value-only swaps on existing keys — zero keyset change, i18n parity green; the
  brand name is a proper noun, correctly left untranslated in all 24 locales (the 10
  historically-flaky locales were explicitly checked, not assumed). The `catalyst.css` comment edit
  is accepted as non-durable — it's a published vendor asset that may be regenerated by a future
  `mail:publish`, at which point the comment (not the styling) reverts; harmless. Backend files were
  touched under a UI-batch label — recorded as an accepted exception (every change is an inert
  string value, no behavior/shape change) rather than pretending the batch stayed UI-only.
- **Ref:** `a32c042` (APP_NAME lever), `9f37609` (everything else). Playwright
  `creator-wizard-happy-path` and `smoke` re-run green post-batch (smoke's own assertions changed in
  `9f37609`) — see close-out Step 2.

---

### AH-030 · Contract step: duplicate heading removed

- **Status:** Landed
- **Date:** 2026-07-12
- **Why:** "Sign the master agreement" rendered twice on the same screen — the page-level title and a
  redundant component-level heading inside `ClickThroughAccept`.
- **What:** Removed the component's own `<h2>` (the page-level title is retained as the single
  heading), demoted the explanation paragraph to sub-text, dropped the now-orphaned CSS rule.
- **Touched:** `apps/main/src/modules/onboarding/components/ClickThroughAccept.vue`.
- **Decisions:** none beyond the obvious dedupe — no i18n key change, no gate/behavior change.
- **Ref:** `27d6017`.

---

### AH-029 · Master agreement replaced with Catalyst Creator T&Cs

- **Status:** Landed
- **Date:** 2026-07-12
- **Why:** The click-through agreement still named the old entity and governing law; replaced with
  the real contracting terms (Catalyst Performance Ltd, England & Wales) per the supplied PDF.
- **What:** Full rewrite of the server-rendered `master-agreement.en.md` — new contracting entity,
  new governing law, restructured to a 10-clause layout, real privacy-notice URL. Two
  content-coupled Pest tests updated to match the new title/section headings. The AH-028 scroll gate
  and the accept endpoint are untouched by this change.
- **Touched:** `apps/api/resources/contracts/master-agreement.en.md`,
  `apps/api/tests/Feature/Modules/Creators/ContractTermsEndpointTest.php`,
  `apps/api/tests/Feature/Modules/Creators/ClickThroughContractRecordTest.php`.
- **Decisions:** version deliberately held at `1.0` (Pedram's call) — new acceptances snapshot the
  new text; existing signed contracts keep their immutable Engine C/Ireland snapshot untouched
  (the DB snapshot, not the version label, is the authority — no code compares version strings
  today). Consequence, logged as mandatory tech-debt: the label `"1.0"` now denotes two distinct
  legal documents, and there is no re-consent flow — pre-swap signees will never see the new terms
  unless a future feature prompts them. This review covers the **engineering** (snapshots immutable,
  tests updated, gate intact, Playwright happy-path re-verified green); whether holding the version
  at 1.0 and skipping re-consent for existing signees is legally sound is explicitly **a question for
  counsel**, not something this review blesses.
- **Ref:** `7eb5f20`.

---

### AH-028 · Scroll-to-end gate on the click-through master agreement

- **Status:** Landed
- **Date:** 2026-07-09
- **Why:** A creator could accept the master agreement without scrolling past the visible fold —
  a weak attestation for a binding e-sign-equivalent acceptance.
- **What:** The acceptance checkbox disables until the terms region is scrolled to within 4px of
  the bottom (`SCROLL_END_THRESHOLD`, zoom-tolerant); content that doesn't overflow auto-satisfies
  on mount (a mis-measure can never permanently block onboarding — branch spec-pinned). Help text
  swaps keys by gate state. Client-side only — the accept endpoint and backend are untouched and
  unaware.
- **Touched:** `apps/main` `ClickThroughAccept.vue` + spec, 24× `creator.json`
  (`click_through_scroll_hint`), parity green. Closure commit also touched
  `creator-wizard-happy-path.spec.ts` (E2E now genuinely scrolls the terms region — the real
  master-agreement markdown overflows the region, so the happy-path exercises the actual gate, not
  the auto-satisfy branch).
- **Decisions:** shipped as a UI batch despite the one additive i18n key — retroactively accepted
  exception (parity green, single key), recorded rather than normalized: new keys still flag
  mid-batch per the mode guidance. The key initially carried English fallback in 10 locales (`bg`,
  `el`, `et`, `fi`, `ga`, `hu`, `lt`, `lv`, `mt`, `ro` — the AH-001 debt class propagating via the
  same generation path) — fixed in the closure commit with a machine-translation baseline; the
  pre-existing neighboring fallbacks in those same files remain AH-001 debt, untouched.
- **Ref:** `9fce489` (feat) + `ddeed88` (closure: auto-satisfy branch spec, MT fill, Playwright
  scroll fix) + this docs commit.

### AH-027 · Creator completeness % on the agency discover detail

- **Status:** Landed
- **Date:** 2026-07-09
- **Why:** Agencies evaluating a creator on discover couldn't see the completeness signal the
  platform already computes and exposes.
- **What:** The discover-detail page renders the creator's `profile_completeness_score` as a `%`
  bar. Read-only display of an already-on-the-wire field (`CreatorPublicProfileResource` has exposed
  it since the AH-009-era) — no resource, gate, or score-formula change. Bar colour keys `>= 100`
  cosmetically (cleared in the AH-026 sub-100 sweep).
- **Touched:** `apps/main` discover detail page + spec (`modules/discover/pages/DiscoverProfilePage.vue`
  - `DiscoverProfilePage.spec.ts`), 24× `app.json` (`app.discover.detail.completeness`), parity green.
- **Decisions:** rode the AH-026 session by explicit go-ahead but logged separately (separate surface,
  separate entry — the house rule). No BE diff.
- **Ref:** `ffe4ab9`.

### AH-026 · Onboarding floor + score reweight + wizard % display

- **Status:** Landed
- **Date:** 2026-07-09
- **Why:** Region wasn't in the profile floor (so a creator could reach submit and only then
  discover it was missing), optional profile fields earned nothing (the completeness meter didn't
  move as they filled bio/accent/contact), and the wizard chrome showed only "Step X of N" — never
  the completeness % that agencies actually see on discovery.
- **What:** Six-field profile floor (region joined `display_name`/`country`/`primary_language`/
  `categories`/`avatar`), mirrored 1:1 FE↔BE. The profile unit's 25 points split into an
  all-or-nothing **floor (13)** + per-optional **credit (12)**: bio 4, accent 2, phone 2, whatsapp
  2, street 1, postal 1 — the gate boolean stays floor-only, the score numerator goes partial
  (`profileEarned()`). Step-2 forward gate aligned to the full floor. Both wizard chromes + the rail
  now surface `profile_completeness_score` as a `%` alongside "Step X of N" (static prop threaded
  past the animation state machines — no competing calculation). Review-step copy rewritten to the
  explicit two-signal model ("everything required is done; add more to strengthen"). Mandatory fields
  marked with `*`; bio/accent gained an "Optional" hint. One-shot `creators:recompute-completeness`
  artisan command (idempotent, `--dry-run`, count summary) for the cohort. New source-scan
  floor-mirror parity spec pins the six tokens once and asserts both `isProfileComplete` (BE) and
  `floorMet` (FE) reference exactly that set.
- **Touched:** `apps/api` (`CompletenessScoreCalculator` floor+`profileEarned`, `RecomputeCreatorCompleteness`
  command + test, calculator/endpoint/flag-off/reopen fixtures gain region+optionals), `apps/main`
  (`ProfileBasicsForm` floor+required markers, `Step2ProfileBasicsPage` full-floor gate,
  `CreatorProfilePage`, both `AnimatedWizardChrome*` + `OnboardingProgress` + `OnboardingLayout` %
  display, `Step9ReviewPage` two-signal copy + submit-ready colour re-key, `WelcomeBackPage` docblock,
  floor-mirror parity spec, FE specs, Playwright happy-path region fill), 25 locale files (i18n
  done-gate, parity green).
- **Decisions:**
  - **D1/D2 (floor):** region is a floor field on both sides (FE trimmed-non-empty; BE `!== null`,
    and the SPA already maps empty→null so the two agree). Validation requests stay
    `sometimes|nullable` — the floor gates, validation doesn't, so partial saves keep working.
  - **D3 (backfill-on-next-edit, no grandfather clause):** a `pending`/`rejected` creator with
    `region = null` hard-blocks on their next profile edit until region is filled (deliberate forced
    backfill — one field, self-healing, the block always names the fillable field). Approved creators
    stay soft-warn (unchanged). No creator is permanently stranded.
  - **D4 (gate/score separation):** `stepCompletion['profile']` stays floor-only; the score awards
    partial optional credit. **Q2 = award-regardless:** optional credit is granted independently of
    floor state (the meter must never lie by refusing to move). Denominator, hidden-step exclusion,
    and every other unit's ratio are untouched — a fully-complete creator still scores 100, pinned by
    the sum-to-25 sub-split assertion + the sum-to-100 weights pin.
  - **Q1 (WelcomeBack drift, accepted):** under D4, `score > 0` now means "any engagement, including
    optionals" — a creator who typed only a bio gets "Welcome back / resume", which is the correct
    experience. Docblock updated; the alternative (re-deriving first-time-ness from structural
    signals) was rejected as fragile.
  - **Q3 (durable parity):** source-scan spec pins the six floor tokens once; both sides must contain
    exactly that set — a legitimate floor change is a one-line fixture edit, a silent one-sided edit
    is a red. Break-revert verified both directions.
  - **Sub-100-submit sweep (negative):** no gate anywhere reads the completeness score; the review
    submit gate is `incompleteSteps.length === 0`. The `Step9ReviewPage` bar colour was re-keyed from
    `score >= 100` to submit-readiness so "success" tracks done-ness, not perfection. Dashboard bar
    left as-is (genuinely just a progress bar). Recorded in `tech-debt.md`.
  - **D7/D8:** submit-gate unit membership (social ≥1, portfolio ≥1, contract) and the admin
    approval path are untouched — approval is never gated on completeness (the existing recorded
    decision, now reinforced in `tech-debt.md`).
- **Post-deploy step (D5):** after this ships, run `php artisan creators:recompute-completeness` once
  (optionally `--dry-run` first) so every existing creator's persisted `profile_completeness_score`
  moves to the new formula. Idempotent — safe to re-run; a second run reports 0 changes. Recorded as
  an operational obligation in `tech-debt.md` (there is no scheduled recompute).
- **Ref:** AH-026 feat+docs pair (push HELD).

### AH-025 · Production admin bootstrap command (admin:create)

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** No safe way to mint a production platform admin (the seeder is dev-guarded).
- **What:** New `admin:create` artisan command — email as argument, names prompted or passed,
  password generated server-side (`Str::password(24)`) and printed once, never accepted as an
  argument. Minted admin gets `mfa_required => true` (first sign-in forces TOTP enrollment —
  flagged INTO the Sprint-13 admin MFA posture, not around it). Deliberately NOT idempotent:
  an existing email (incl. soft-deleted, via `withTrashed()`) is refused — the command can
  never rotate a live password or escalate an existing account. No HTTP invocation path
  exists. User-creation audit rides the `Audited` trait (`actor_type='system'` in console
  context).
- **Touched:** `apps/api` `Console/Commands/CreateAdminUser.php` + `CreateAdminUserCommandTest.php`.
- **Decisions:** refuse-don't-upsert on duplicate email (§5.6 posture inverted deliberately —
  refusal IS the safe idempotency here); generated-not-supplied password (no shell-history
  leak); `AdminProfile`/`AgencyMembership` rows not independently audited — pre-existing trait
  coverage posture, recorded in tech-debt.
- **Ref:** `2e197a7`.

### AH-024 · Reset-password route moved to match the emailed link

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** Emailed reset links pointed at `/auth/reset-password`; the SPA registered
  `/reset-password` — links landed on an unmatched route.
- **What:** SPA route moved to `/auth/reset-password`.
- **Touched:** `apps/main` `auth/routes.ts` + `ResetPasswordPage.spec.ts`.
- **Decisions:** second instance of the emailed-URL↔SPA-route mismatch class (after
  verify-email) — a backend-minted-URL↔registered-route parity test is now logged as
  tech-debt (the two-strikes ratchet).
- **Ref:** `1d9a85c`.

### AH-023 · Surname at sign-up + account-creation details on three surfaces

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** Sign-up collected no surname, and the account-creation identity (name/email)
  wasn't visible anywhere post-signup.
- **What:** `users.last_name` (nullable varchar(160)); `last_name` required at sign-up
  (`min:1,max:120`); read-only account-details sections on creator self-profile, admin
  creator detail (`admin_attributes` block), and connected-agency roster detail
  (`account_name`/`account_last_name` beside the email, same relation-exists privacy basis,
  in-source "NEVER on discover" comment). Discover surfaces got nothing — proven by the
  exact-keyset discovery assertion + the untouched AH-005 negative assertions.
- **Touched:** `apps/api` (migration, `SignUpRequest`, `SignUpService`, `User`, 3 resources,
  tests), `packages/api-client` (4 type files), `apps/main` (sign-up, profile, roster +
  specs), `apps/admin` (detail + spec), 96 locale files (i18n done-gate, parity green).
- **Decisions:** column nullable for pre-existing accounts (render "—", no backfill possible —
  tech-debt); sign-up contract change is safe because the SPA form ships in the same deploy;
  column width 160 vs validation max 120 is a recorded cosmetic inconsistency (validation is
  the effective bound).
- **Ref:** `ce3bbda`.

### AH-022 · Full ISO country/language pickers + creator accent field

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** 58 hand-picked countries and 24 languages were too narrow for a worldwide creator
  base.
- **What:** Full ISO 3166-1 (250) country and ISO 639-1 (174) language pickers; new nullable
  `creators.accent` (free text, `max:80`, deliberately not an enum) shown on discover
  cards/profile, roster list/detail, and admin — an explicit product ask, same sensitivity
  class as `primary_language`. Completeness-inert.
- **Touched:** 86 files — `packages/api-client` (`countries.ts` new, `locales.ts`, types),
  `apps/api` (migration, `Locale` enum, 2 requests, 5 resources, 2 controllers, model,
  tests), `apps/main`, `apps/admin`, 48 locale files (parity green).
- **Decisions:** AH-001 reinterpretation, structural intent preserved: the two-concept locale
  split becomes three — enum cases stay the 24 EU languages (agency/brand content validation,
  unchanged), `UI_LOCALES` stays 24 (render set, unchanged), new `WORLD_LANGUAGES` (174)
  validates creator spoken-language metadata only, pinned by a §5.25 parity spec
  (`locales.spec.ts` + `LocaleEnumTest`). `00-MASTER-ARCHITECTURE.md` §13 updated to the
  three-concept model in this pass. Accent sits outside the AH-005 contact block (profile
  data, not contact data).
- **Ref:** `7faeff8`.

### AH-021 · Review page numbering + account step surfaced

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** The wizard sidebar numbered steps; the review page didn't match.
- **What:** Numbered review rows incl. "Account created". UI-only.
- **Touched:** `apps/main` `Step9ReviewPage.vue` + spec.
- **Ref:** `b6f49eb`.

### AH-020 · Verify-email pending page — email carry on the unverified bounce

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** After an unverified sign-in bounce, the pending page showed no address and resend
  failed.
- **What:** Sign-in/TOTP redirects carry `?email=`; the page uses it as display/prefill only
  (auth-store fallback), grants nothing. Resend endpoint untouched — the §5.9 silent-204
  enumeration posture stands.
- **Touched:** `apps/main` `SignInPage.vue`, `VerifyTotpPage.vue`,
  `EmailVerificationPendingPage.vue` + 2 specs.
- **Ref:** `80ac4c0`.

### AH-019 · Category taxonomy 16→28 + chip-grid picker with select-all

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** The 8-category cap and cramped dropdown didn't fit the taxonomy.
- **What:** 12 new categories (28 total), backend cap `max:8`→`max:28` with the enumerated
  whitelist in both requests, dropdown→chip grid + "Select all" (selects exactly the 28-key
  registry).
- **Touched:** `apps/main` (`ProfileBasicsForm.vue`, roster page), `apps/api` (2 requests),
  `apps/admin` field-edit config, 48 locale files (parity green), category specs.
- **Decisions:** FE has no numeric cap — structurally bounded by the 28-chip registry (no
  free entry); per §5.25 honesty the number 28 is enforced backend-only. Admin↔backend
  registry parity is spec-pinned; main↔backend is NOT — logged as tech-debt, and the
  overclaiming in-code comment corrected in this batch's closure commit.
- **Ref:** `6cf26cb` + `d0462a2`.

### AH-018 · Verify-email :app placeholder fix

- **Status:** Landed
- **Date:** 2026-07-08
- **Why:** Verification emails rendered a literal `:app` in the greeting/ignore lines.
- **What:** Passed the `app` parameter to the two `trans()` calls; regression now pinned by a
  `not->toContain(':app')` assertion in the existing §5.3 real-rendering test (closure
  commit, break-revert verified).
- **Touched:** `apps/api` verify-email Blade template; rendering test (closure commit).
- **Ref:** `be87dc0` + `10ac480` (closure commit).

### AH-017 · Creator assignments mobile card redesign

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** The creator assignments list was cramped on mobile.
- **What:** Restructured the assignment cards for mobile; View action → outlined, Decline → red
  outlined.
- **Touched:** `apps/main` `modules/creators/pages/CreatorAssignmentsPage.vue`.
- **Decisions:** UX polish only.
- **Ref:** commit-pair (this entry's landing commit).

### AH-016 · Creator mobile Profile-nav bootstrap fix

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** On a deep-link or hard refresh into a creator route, the Profile nav item could be
  missing because the onboarding store hadn't bootstrapped (nav visibility depends on it).
- **What:** `CreatorDashboardLayout` now bootstraps the onboarding store on mount, so the
  Profile nav item renders reliably on deep-link/refresh. Bugfix, not polish.
- **Touched:** `apps/main` `modules/creators/layouts/CreatorDashboardLayout.vue` + spec.
- **Decisions:** a nav-visibility correctness fix — not an auth gate (nav visibility ≠ route
  authorization, which the guards still enforce independently).
- **Ref:** commit-pair (this entry's landing commit).

### AH-015 · Portfolio inline collapsible drawer + preview download

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** The portfolio "View all" opened a popup; a download affordance was missing from the
  preview lightbox.
- **What:** Replaced the View-all popup with an inline collapsible drawer on the roster + discover
  profile surfaces, and added a download icon to the top-left of the `PortfolioGallery` preview
  lightbox. Unrelated to messaging.
- **Touched:** `packages/ui` `PortfolioGallery.vue`, `apps/main` `roster/CreatorDetailPage.vue` +
  `discover/DiscoverProfilePage.vue`.
- **Decisions:** UX presentation only — no resource-shape or authz change (download inherits the
  existing AH-004 presigned-GET path).
- **Ref:** commit-pair (this entry's landing commit).

### AH-014 · Campaign ChatPanel parity with relationship chat

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** After the relationship-chat redesign (AH-013), the campaign `ChatPanel` looked
  inconsistent — older bubbles, no composer parity.
- **What:** Restyled campaign chat bubbles + timestamps and brought the composer to parity
  (inline send, `+` file menu, auto-scroll, desktop-only Enter-to-send). Campaign messaging
  surface only — the relationship spine is unaffected.
- **Touched:** `apps/main` `modules/messaging/components/ChatPanel.vue`.
- **Decisions:** styling/composer parity only — no change to campaign messaging behavior, data, or gate.
- **Ref:** commit-pair (this entry's landing commit).

### AH-013 · Two-pane (WhatsApp Web) messaging + real contact avatars

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** Relationship messaging was a single-column inbox→thread navigation; on
  desktop it didn't read like WhatsApp Web, and contact/inbox rows showed initials only.
- **What:**
  - **Two-pane shell** on both inboxes (list left, active thread right) via route nesting —
    `messages.thread` / `creator.messages.thread` are now children of their inbox routes
    (same URLs, full guard chain preserved) + a `meta.wide` flag driving a fluid container.
  - **Active-row highlight** (`RelationshipInbox.activeId`) for the two-pane selection.
  - **Real contact avatars** (resolves the AH-012 D5 deferral): new shared `ContactMediaUrl`
    resolver (passthrough absolute URL / sign a bare S3 key / null on non-S3 disk); both
    inboxes gain `creator.avatar_url` / `agency.logo_url` and both picker endpoints gain the
    same — additive response-shape change, api-client types updated, backend assertions added.
  - **Thread-view redesign** (`RelationshipThreadView`): back-chevron header, inline send,
    `+` attach menu (file picker + link dialog), 100dvh, desktop-only Enter-to-send, auto-scroll.
  - New i18n key `app.messaging.relationship.selectConversation` across all 24 locales (parity green).
- **Touched:** `apps/api` (both relationship message controllers, `MessageableContactsController`,
  `MessageableContactsFinder` eager-load, new `Support/ContactMediaUrl`, tests), `packages/api-client`
  (`messaging.ts` row types), `apps/main` (auth/creators routes nesting + `wide`, both `*MessagesPage`,
  both thread pages, `RelationshipInbox`, `RelationshipThreadView`, `CreatorDashboardLayout` wide
  container, locales + specs).
- **Decisions:** route-nesting (not new URLs) for two-pane so guards/URLs are unchanged; avatar URLs
  additive (no field removed); `ContactMediaUrl` is the single shared resolver (passthrough/sign/null).
  Gate untouched — `MessageableContactsFinder` changed only its eager-load, not `scopePermitsMessaging`.
- **Ref:** commit-pair (this entry's landing commit).

### AH-012 · WhatsApp-style new-conversation flow (symmetric contact picker, both sides) + provisioning fix

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** AH-010b shipped the messaging inbox but left **no way to start a
  conversation** — the agency had only a roster-detail "Message" shortcut, the
  creator had no initiation surface at all, and an empty inbox was a dead end.
  This adds a WhatsApp-style "new chat → gate-filtered contact list → thread" entry
  point on **both** sides, and corrects a provisioning bug where opening a thread
  (not sending) persisted a row — contradicting the code's own "lazy on first send"
  docblocks.
- **What:**
  - **D1 · Provisioning deferred to intent.** A gate-passing GET with no existing
    thread now returns a **transient (unsaved) thread** — no row persisted on open.
    The row materializes on the **first sent message** OR an **attachment upload**
    (both are intent; opening alone never provisions). This corrects the live
    behaviour and makes the roster "Message" shortcut stop creating ghost threads.
  - **D2 · Inbox shows only threads with ≥1 message.** Both inbox queries filter to
    threads that have at least one message — a safety net against empty ghosts.
  - **D3 · One shared messaging predicate, gate ⇔ picker.** Extracted
    `AgencyCreatorRelation::scopePermitsMessaging()` (roster + non-blacklisted); the
    single-pair `CreatorPolicy` gate is **re-sourced** through it, and the new
    set-valued `MessageableContactsFinder` shares the same scope (+ the identical
    creator-`approved` leg) so the two forms **cannot drift**. An agreement test
    pins it (every set member passes the gate; every gate-reject is absent), and the
    break-revert (diverge the finder's predicate → agreement fails) is **proven**.
    The `CreatorPolicy` spine tests stay green-unchanged (the preservation proof).
  - **D4 · Two net-new gate-filtered endpoints** (controller homes in Messaging):
    `GET /creators/me/messageable-agencies` → `{ulid, name, logo_path}` (unpaginated,
    small list); a dedicated `GET /agencies/{agency}/messageable-creators` →
    `{ulid, display_name}` with name search + pagination (NOT a flag on the
    display-oriented roster endpoint — that one deliberately includes
    blacklisted/prospect/non-approved).
  - **D5 · Avatars:** initials fallback on the agency picker (no per-row signed-URL
    minting — the roster-index N+1 judgment); the creator side gets agency
    `logo_path` free. Real creator avatars on the agency picker were **deferred** —
    now **resolved by AH-013** (the shared `ContactMediaUrl` resolver + per-row
    `avatar_url` on the picker; per-row signing is acceptable on the bounded,
    paginated picker list).
  - **D6 · Search + pagination** on the agency-side creator picker (simple
    case-insensitive `LIKE` on `display_name`); creator-side agency list is small,
    so unpaginated.
  - **D7/D8 · Shared `ContactPicker` surface + entry points.** A presentation-only
    picker reusing `RelationshipInbox`'s row shape; a "New conversation" button in
    each inbox header **and** an injected "Start a conversation" empty-state CTA
    (the dead end). The CTA action is injected per side (creator →
    messageable-agencies, agency → messageable-creators), not hardcoded.
  - **i18n:** new strings (picker title, search placeholder, CTAs, empty states) →
    `en` → 24-locale regen → **parity green**.
- **Touched:**
  - BE: `AgencyCreatorRelation` (shared scope), `CreatorPolicy` (re-sourced gate),
    `MessageableContactsFinder` (new), `MessageableContactsController` (new) + routes,
    `RelationshipMessageService` (transient thread + page/meta/mark-read guards),
    both `*RelationshipMessageController`s (open=transient, send/attachment=provision,
    inbox ≥1-message filter).
  - FE: `ContactPicker.vue` (new), `RelationshipInbox.vue` (empty-state CTA),
    both `*MessagesPage.vue` (header button + picker wiring), api-client
    `messaging.ts` types (+ nullable transient thread-meta `id`) and
    `relationshipMessaging.api.ts` methods.
  - Tests: `MessageableContactsAgreementTest` (D3 proof + break-revert),
    `MessageableContactsApiTest`, additions to `RelationshipMessageApiTest`
    (no-provision-on-open both sides, transient mark-read, open-then-send,
    attachment-upload provisions, inbox ghost-hiding), `ContactPicker.spec.ts`,
    `RelationshipInbox.spec.ts` (CTA emit).
  - Docs: this entry + the attachment-orphan tech-debt note (below).
- **Decisions:** D1–D8 above; Q1 — attachment-upload provisions (intent), the
  uploaded-then-abandoned orphan is **logged** (not resolved by D2) in
  `tech-debt.md` (S3-hygiene family); Q2 — both controllers home in Messaging,
  creator route keeps its `creators/me/*` prefix; Q4 — picker lists all messageable
  contacts incl. those with an existing thread (the UNIQUE pair routes into it).
- **Gates:** BE `Messaging|CreatorPolicy` 125 passed; FE messaging specs 28 passed;
  `@catalyst/main` typecheck + lint clean; `@catalyst/api-client` typecheck clean;
  verify-locale parity green across all 23 non-`en` locales.
- **Ref:** AH-012 kickoff + approval; two-commit pair — `68e0266` (feat) + this
  docs commit. Spot-check passed (predicate-agreement + both-ways break-revert,
  no-provision-on-open, transient-meta id-null safety, inbox ≥1-message filter).

### AH-011 · Onboarding architecture-test cleanup (two pre-existing reds)

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** Two source-scan architecture tests were red on `main`, both fallout
  from recent onboarding work (surfaced — not caused — by the AH-010b suite run).
  Standalone cleanup so the FE arch gates are honest again.
- **What:**
  - **`no-hard-coded-colors` (AH-007 fallout):** `AnimatedWizardChromeMobile.vue`
    carried a literal `--chip-active: <hex>` for the active-step "go" green. Traced
    the value: it is exactly `semantic.success[500]` and already exposed as the
    Vuetify `success` theme color (both modes) — same value AND role. Replaced the
    literal with `rgb(var(--v-theme-success))` (no palette addition needed; mapping
    to "nearest" was explicitly avoided). The hex must also stay out of the
    surrounding comment — the scan reads raw text.
  - **`form-error-pattern` (AH-009 fallout):** `Step2ProfileBasicsPage.vue` was on
    the 422-binding allowlist but had dropped its `extractFieldErrors` import. Traced
    where step-2's 422s surface now: the AH-009 profile-edit extraction moved the
    whole body into the host-agnostic `ProfileBasicsForm` (shared by the wizard page
    AND `/creator/profile`), and the binding (`extractFieldErrors` + per-field
    `error-messages` + the `ApiError` catch) moved with it. So this is a genuine
    relocation, not a silent drop: the page comes **off** the allowlist and
    `ProfileBasicsForm` (which now carries the binding) goes **on**.
- **Touched:** `apps/main/src/modules/onboarding/components/AnimatedWizardChromeMobile.vue`,
  `tests/unit/architecture/form-error-pattern.spec.ts` (allowlist swap).
- **Decisions:** Use the existing `success` token (value+role match), not a new one.
  Allowlist relocation is valid because the binding is pointed-at in `ProfileBasicsForm`
  (the invariant the test guards) — confirmed by the page's per-field-422 runtime spec
  still passing through the extracted form.
- **Ref:** this cleanup pair (fix + docs). Both `no-hard-coded-colors` and
  `form-error-pattern` green; `Step2ProfileBasicsPage` spec (10 tests, incl. the
  through-the-form 422 binding) green.

### AH-010b · Relationship messaging — WhatsApp-shaped inbox + thread (frontend)

- **Status:** Landed (push held for final spot-check)
- **Date:** 2026-06-29
- **Why:** AH-010a shipped the backend spine; AH-010b is the surface — a
  WhatsApp-shaped 1:1 inbox + thread for the connected agency↔creator DM, on the
  existing 15s poll (D7, NOT realtime).
- **What:** A net-new conversations surface, both sides, with zero new chat engine.
  - **Generic engine reuse (zero blast radius):** the thread runs on the now-generic
    `useMessageThread<TMessage, TMeta, TSend>` (campaign defaults unchanged) via new
    relationship transports. The 5 `ChatPanel` + the `useMessageThread` campaign
    specs stay green — the engine was generalized, not forked.
  - **Inbox (D8):** a shared, direction-agnostic `RelationshipInbox` (avatar, name,
    last-message preview, timestamp, unread badge). Both pages normalize their own
    rows to one item shape — agency keyed by creator, creator keyed by agency. A 45s
    poll refreshes unread badges.
  - **Thread (D7/D10):** `RelationshipThreadView` — bubbles (own-right/theirs-left),
    per-message sender name on incoming (Q4 — the creator sees which agency member
    wrote each line), HH:mm timestamps, file + link attachments (D4), composer with a
    client-side `http(s)`-only link guard. The **two-state read tick reads straight
    from `read_by_counterparty`** (server truth, never a client guess): single check =
    sent, double check (primary) = read; no tick on incoming.
  - **Entry points (D9, Q5 symmetric):** creator top-level `/creator/messages`
    - thread, "Messages" nav in both the desktop topbar and the AH-007 mobile
      bottom-nav; agency top-level `/messages` + thread (pinned into the
      `requireAgencyUser` arch-test) and a roster-detail "Message" shortcut whose
      visibility mirrors the backend gate (approved + roster + non-blacklisted).
  - **i18n done-gate:** en `app.messaging.relationship.*` + `nav.messages` +
    `availability.creatorNav.messages`, then the full **23-locale fill** (app +
    availability + notifications) — the locale-parity gate is genuinely green
    (`{sender_name}` placeholder preserved across every locale).
- **Touched:** new `apps/main/src/modules/messaging/{components,pages}/Relationship*`
  (+ specs), `relationshipMessaging.api.ts`, generic `useMessageThread`,
  `creators/routes.ts` + `auth/routes.ts` (+ guard arch-test), `CreatorDashboardLayout`
  - `AgencyLayout` nav, `roster/CreatorDetailPage`, notification registry/union/en
  - parity specs, 23 locales × {app,availability,notifications}.json.
- **Build assertions met:** new inbox/thread/transport specs green; the 5 campaign
  `ChatPanel` + `useMessageThread` specs untouched; the agency-route guard spec
  updated + green; locale-parity + notifications-parity green; typecheck + lint clean.
- **Ref:** this FE pair (feat + docs). Backend is AH-010a (`2656e5a`); push held for
  the final spot-check before both ship.

### AH-010a · Relationship messaging — backend spine + gate + attachments + notifications

- **Status:** Landed (push held for AH-010b sequencing)
- **Date:** 2026-06-29
- **Why:** A connected agency and an approved creator had no way to talk outside a
  campaign. AH-010 adds 1:1 direct messaging (WhatsApp-shaped, AH-010b is the FE)
  gated by the relationship — so a blacklisted/declined/prospect agency cannot DM,
  consistent with the AH-005 contact-visibility posture but stricter.
- **What:** A backend relationship-messaging layer built **alongside** campaign
  messaging, not on top of it.
  - **Mirrored spine (Q1, deliberate duplication-debt):** `relationship_threads`
    (`UNIQUE(agency_id, creator_id)`) / `relationship_messages` /
    `relationship_message_read_receipts` + `RelationshipMessageService`. NOT shared
    with the `messages` table / `MessageService` — the campaign `messages.thread_id`
    FK forbids it without a campaign-path change (AH-010 Step-0). Consolidation
    trigger logged in tech-debt.
  - **Gate (D2, load-bearing):** `CreatorPolicy::canMessageRelationship` —
    approved creator + roster + non-blacklisted + active membership/ownership.
    Built from a new status-aware relation query, NOT `canSeeContactDetails`/
    `hasNonBlacklistedRelation` verbatim. Break-revert verified: loosening to the
    not-blacklisted-only predicate fails the declined/prospect/pending/external/
    non-approved specs; reverted.
  - **Attachments (D4):** thread-keyed presigned files + net-new http/https links
    (`javascript:`/`data:` rejected); **synchronous on-complete EXIF strip**
    (reuses `PortfolioImageProcessor`, 25 MB / 50 MP) before any row or signed URL
    — undecodable image → clean 422, not a 500.
  - **Notifications (D5):** two dual-recipient `NotificationType` +
    `AuditAction` verbs. The AuditAction verbs are **inert vocabulary** required
    only by the NotificationType↔AuditAction one-vocabulary tie (the Sprint-11
    `message.received_by_*` precedent) — **NO `audit_logs` row is written on a
    message send**, so a private DM leaves no content or metadata trail. Enforced
    by a guard test (`writes NO audit row on message send`). Recipient resolution
    is relationship-shaped (no assignment to deref).
- **Touched:** `apps/api/app/Modules/Messaging/*` (models, factories, services,
  controllers + concern, request, resource, routes), `database/migrations/2026_06_29_1000{00,01,02}`,
  `CreatorPolicy`, `AuditAction` + `NotificationType` enums (+ their tripwires),
  new `RelationshipMessage{Api,Attachment}Test` + `CreatorPolicyTest` cases.
- **Decisions:** Q1 mirror (duplication-debt + named consolidation trigger);
  Q2 roster-only gate (`external` unreachable + non-roster); Q3 synchronous
  on-complete EXIF strip; Q4 agency-org-level participants (`sender_user_id` per
  message); Q5 symmetric inboxes both sides; Q6 no extra agency eligibility.
  Digest deferred + virus-scan out (tech-debt). `deleted_at` present-but-unwritten.
- **Build assertions met:** full suite **1755 passed / 0 failed** (zero blast
  radius on campaign messaging), gate break-revert, EXIF genuinely stripped on a
  sent image, idempotent per-pair provisioning, PHPStan + Pint clean.
- **Ref:** `2656e5a` (feat) + this docs commit (the AH-010a pair). Kickoff +
  Step-0 in chat; duplication-debt in [`tech-debt.md`](../tech-debt.md). AH-010b
  (WhatsApp-shaped inbox) is the next, separate pair.

### AH-009 · Standalone creator Profile-edit page (reuses wizard steps 2 & 3)

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** The wizard was the only creator self-edit path (logged as the wizard-as-settings
  stopgap). Post-onboarding creators had no place to update their profile, socials, or
  portfolio.
- **What:** A "Profile" nav item (desktop topbar + AH-007 mobile bottom-nav) opens an editable
  `/creator/profile` page with two bordered sections — Profile basics (the extracted step-2 form
  body, incl. AH-005 contact) and Socials & portfolio (the two step-3 sub-sections mounted
  unmodified). Reuses the existing save paths (`PATCH /creators/me/wizard/profile` + the social /
  portfolio writes); a single `GET /creators/me` bootstrap hydrates everything. Step 2's `<v-form>`
  body was extracted into a shared `ProfileBasicsForm` (avatar, display name, bio + preview,
  country, region, contact fieldset, language, categories, the `updateProfile` save + 422 mapping)
  that exposes `save()` / `hydrate()` / `isPristine` + a `readiness` emit — **one form, two hosts**:
  the wizard host keeps its chrome (forward-gate, "Save and continue", nav to
  `onboarding.connections`, onMounted + guarded re-hydration watch); the profile host owns its own
  sections, snackbar, and the floor. New strings (`creatorNav.profile`, `creator.ui.profile.*`
  incl. the floor copy) authored in `en` and across all 24 locales (parity green).
- **Touched:** `apps/main` — new `onboarding/components/ProfileBasicsForm.vue` (extracted body),
  `onboarding/pages/Step2ProfileBasicsPage.vue` (now hosts the shared form, keeps wizard chrome),
  new `creators/pages/CreatorProfilePage.vue` (+ `CreatorProfilePage.spec.ts`),
  `creators/routes.ts` (+`creator.profile`), `creators/layouts/CreatorDashboardLayout.vue`
  (conditional nav item), 24× `creator.json` + `availability.json` locales.
- **Decisions:**
  - **Editable, extract-not-duplicate.** Not read-only; the wizard keeps working on the same
    shared `ProfileBasicsForm` body rather than a forked copy (break-revert verified: mutating the
    shared form fails a wizard step-2 spec).
  - **`requireAuth`-only on the creator shell — NOT `requireOnboardingAccess`** (that guard
    redirects every non-`incomplete` creator to the dashboard, which would have made the page
    unreachable for its own audience — the highest-risk finding of the inventory).
  - **Post-submission audience only** (pending / approved / rejected). The nav item is hidden for
    `incomplete` creators, and an `incomplete` deep-link is soft-redirected to
    `onboarding.welcome-back` **from the page** (not the guard, so the route stays `requireAuth`).
  - **D3 literal — sub-sections mounted unmodified.** `ConnectionsSocialSection` /
    `ConnectionsPortfolioSection` are mounted as-is; the page reacts to the store count rather than
    reaching into them, so removal warnings are **post-hoc** (fire when the count lands at zero).
  - **Lifecycle-aware completeness floor (host/page-owned — `CreatorWizardService` untouched).**
    The save paths recompute `profile_completeness_score` / `next_step` with no backend status
    guard, so the regression is guarded at the page edge, split three ways by lifecycle:
    - **pending / rejected → hard block** on profile-basics (`floorMet`, a 1:1 mirror of the
      backend `isProfileComplete`: display_name + country + primary_language + ≥1 category +
      avatar). Save is disabled and guarded, **including the avatar-delete-then-save path**
      (delete avatar → `avatar_path` null → `floorMet` false → blocked).
    - **approved → soft-warn, never block.** The edit is allowed (creator agency) but a warning is
      surfaced; the save genuinely proceeds.
    - **socials / portfolio (all states) → page-level warn at count-zero, never block.** Removing
      the last social / portfolio item is allowed; the page warns when the store count hits zero.
  - **Why approved is soft-warn, not free-edit (the load-bearing finding).** The gating
    read-question — _does anything read `next_step` / `profile_completeness_score` for an approved
    creator?_ — resolved to: `next_step` is **vestigial** post-approval (only wizard surfaces read
    it, all gated to `incomplete`), BUT `profile_completeness_score` is **agency-visible on
    discovery** — `CreatorPublicProfileResource` exposes it for `approved + is_discoverable`
    creators (the same fail-closed gate as the discovery / connection-request reads). So an
    approved creator's edit that lowers completeness lowers a signal prospective agencies see on
    discovery — which is precisely why approved is soft-warned rather than left to edit freely or
    silently. It is also surfaced on the creator's own dashboard (`CompletenessBar`, all statuses)
    and the admin list/detail.
  - **Backend status guard deferred to tech-debt** — the write endpoints have no
    `application_status` guard; this floor is the page-edge defense. (See also the recorded
    decision in `tech-debt.md`: a pending creator below 100% completeness is intentional, not a
    bug — approval is admin judgment, not a completeness gate.)
- **Ref:** `1dcd180` (refactor: extract `ProfileBasicsForm`) + `2ef98ed` (feat: standalone
  profile-edit page + floor).

### AH-007 · Creator platform mobile-responsive pass

- **Status:** Landed
- **Date:** 2026-06-29
- **Why:** The creator-facing surfaces (onboarding wizard + post-submit dashboard) were
  built desktop-first and were cramped/unusable on small viewports — the wizard's left step
  rail and the dashboard/wizard topbar controls overflowed, the framed wizard content was
  locked to a fixed-viewport inner scroll, and several step-2/step-3 fields broke layout on a
  phone.
- **What:** A frontend-only pass (`apps/main` + one `packages/ui` component), with mobile
  behaviour gated on Vuetify `smAndDown` so desktop is unchanged except where noted:
  - **Navigation reflow.** Onboarding topbar collapses the locale switcher + "Save and exit"
    into a right-side `v-navigation-drawer` hamburger (`v-app-bar-nav-icon`); the creator
    dashboard moves its primary nav from the inline topbar to a `v-bottom-navigation` bar.
  - **Mobile wizard chrome.** New `AnimatedWizardChromeMobile` — a horizontal top step rail
    (fixed edge-anchored number boxes: completed pinned left, upcoming pinned right, active
    centred; thin per-state rectangle outlines) with a snap → SVG-frame-draw → typewriter
    step transition, used instead of the desktop left-rail chrome on `smAndDown`.
  - **Full-height framed content.** The mobile frame moved from a fixed-viewport box with an
    inner scroll to a full-height card the _page_ scrolls; the SVG outline draws the card's
    full height (all four antennas still fire), the step rail is `position: sticky` under the
    app-bar, and a panel `ResizeObserver` (`syncFrameSize`) keeps the outline glued as content
    height changes.
  - **Per-step scroll reset.** Both chromes (desktop + mobile) reset the framed content to its
    top on each step change so a step never opens inheriting the previous step's scroll.
  - **Step-level fixes.** Step 2: the bio/profile preview wraps long unbroken strings
    (`overflow-wrap`/`word-break`) and the dial-code autocomplete no longer wraps to two lines
    on mobile focus. Step 3 social: a mobile-only stacked card with a view/edit toggle
    (read-only `@handle` → Edit reveals the input with Save/Cancel). Step 8: spacing between
    the agreement alert and "Save and continue".
  - **Light-mode logo regression fix.** The light-header logo darkening (added with the
    Catalyst-logo branding swap) used a `:global(...)` scoped rule that Vue's compiler
    collapsed to a bare `.v-theme--light { filter: brightness(0) }`, blacking out the whole
    dashboard in light mode; re-driven from a theme-bound class on the `<img>`.
  - **i18n:** added `app.nav.menu` (hamburger aria-label) and `creator.ui.wizard.actions.cancel`
    across all 24 locales.
- **Touched:** `apps/main` onboarding (`OnboardingLayout`, new `AnimatedWizardChromeMobile`,
  `AnimatedWizardChrome` scroll-reset only, `Step2ProfileBasicsPage` CSS, `Step8ContractPage`
  CSS, `ConnectionsSocialSection` mobile card + view/edit), creator dashboard
  (`CreatorDashboardLayout` bottom nav + logo theme-class fix), shared `packages/ui`
  (`PortfolioGallery` copy-link clipboard fallback), locales (`app.json` `nav.menu` +
  `creator.json` `actions.cancel`, all 24).
- **Decisions:** all mobile branches gated on `smAndDown` (desktop untouched) — _except_ the
  social **Remove** button, deliberately given an outline (`variant="text"` →
  `variant="outlined"`) on **both** desktop and mobile. Mobile wizard frame grows with content
  and the page scrolls (not an inner scroll box). The mobile social view/edit toggle is local
  UI state only and reuses the existing connect/remove flows verbatim (no payload change). Logo
  darkening re-expressed as a theme-driven class, not an ancestor `:global` selector (the
  scoped-CSS footgun that caused the blackout). Beyond-CSS notes: the `PortfolioGallery`
  `execCommand` copy fallback is `<script>` logic in a shared component (affects all consumers,
  copy-feedback only — no content change; desktop success path verified unchanged); no
  API/resource-shape changes; the AH-005 contact card is untouched.
- **Ref:** `dd7d93a` (mobile nav) · `d4e282b` (mobile chrome + polish) · `7e2c327` (scroll
  reset) · `0b176a3` (full-height frame) · `1da5dae` (light-mode blackout fix) + this docs
  commit.

### AH-008 · Portfolio link cards — copy-URL button

- **Status:** Landed
- **Date:** 2026-06-28
- **Why:** Portfolio link items showed their destination URL but offered no quick way to copy
  it — agencies/creators had to open the link and copy from the address bar.
- **What:** Added a copy-link affordance to link-kind cards in the shared `PortfolioGallery` —
  an icon button that writes the item's `externalUrl` to the clipboard and shows a ✓ tick for
  1.5 s. Surfaced on every gallery consumer (creator onboarding, roster detail, discover
  profile, admin creator detail) via a localized `copyLinkLabel` aria-label across all 24
  locales (main `creator.json` + admin `creators.json`); the consumer pages only pass the new
  label prop. No API or data-shape change.
- **Touched:** `packages/ui` (`PortfolioGallery` button + `PortfolioDrawer` label passthrough),
  `apps/main` (`ConnectionsPortfolioSection`, roster + discover detail pages), `apps/admin`
  (creator detail page), all 24 `creator.json` / `creators.json` locales.
- **Decisions:** the copy logic lives in the shared component, which stays i18n-free (label via
  prop); no persistence/analytics. The HTTP/iOS `execCommand` copy fallback was added later as
  part of the AH-007 mobile pass, not here.
- **Ref:** `185f1a9` (feat) + this docs commit.

### AH-006 · Finish the Connect→Add rename (step-3 social copy)

- **Status:** Landed
- **Date:** 2026-06-28
- **Why:** AH-003 renamed the social-account button Connect→Add (nothing actually connects —
  username entry only), but left the surrounding step-3 headings/labels saying "Connect," so the
  screen contradicted itself across all 24 locales.
- **What:** Swept the remaining "Connect"-family copy on the social-account CTA surface to "Add"
  framing — three value edits (`connections.title`, `social.title`, `social.description` in
  `creator.json`) — and regenerated across all 24 locales. Several locales (bg, el, et, fi, ga,
  hr, hu, lt, lv, mt, ro, sk, sl) had never received a translation for the social sub-keys at all;
  hr/sk/sl had Czech copy-pasted into their social block. All corrected in this pass.
- **Decisions:** copy-only, no behavior change; value-edit over key-rename to avoid keyset churn;
  unrelated "connect" uses left untouched (Stripe payout copy, agency connection-request
  workflow, discover connection-status badges, network-error strings, JS identifiers). Two
  agency-side social-metrics empty-state strings flagged as ambiguous but left untouched and
  recorded as tech-debt (social integration deferred).
- **Ref:** `33f2941` (feat) + `90832f4` (docs)

### AH-005 · Creator contact details (phone, WhatsApp, address) — connected-agency-visible

- **Status:** Landed
- **Date:** 2026-06-28
- **Why:** Connected agencies had no way to reach a creator directly — only the related User's
  email was exposed, and creators had nowhere to provide a phone, WhatsApp, or mailing address.
- **What:**
  - **Four optional plaintext fields on `creators`** — `phone`, `whatsapp`, `address_street`,
    `address_postal_code` (all nullable). The full mailing address composes from the existing
    `country_code` + `region` (city line) + the two new fields — no field stored twice. Plaintext,
    NOT the tax address's `encrypted:array` handling, because these are deliberately agency-visible.
  - **Agency-scoped visibility gate** — `CreatorPolicy::canSeeContactDetails(User, Creator, Agency)`
    = admin OR (active member of _that_ agency AND _that_ agency's relation is non-blacklisted). The
    "non-blacklisted relation" check is one shared `hasNonBlacklistedRelation()` primitive that
    `hasAgencyAccess()` also calls — one canonical blacklist rule. Agency-scoped, not a user-wide
    union: a multi-agency user on Agency A's page for a creator A has blacklisted sees no contact,
    even if their Agency B has a clean relation.
  - **Surfaced only on roster detail** (`AgencyCreatorDetailResource`, gated) + creator-owner
    self-read + admin view-only (base `CreatorResource` attributes — no `admin_attributes`
    duplicate, `EDITABLE_FIELDS` untouched so it stays creator-owned, not admin-editable).
  - **Explicitly withheld** from six surfaces (discover detail, discover list, roster list row,
    talent-pool member, campaign assignment, messaging thread list) — each by omission, each with a
    negative absence assertion that fails if a contact key is ever added there.
  - **Self-edited** via a "Contact details" sub-section on the profile wizard step; rendered to the
    connected agency as a Contact card on roster detail (shown only when the server surfaced it).
  - **i18n done-gate:** new contact-sub-section labels regenerated across all 24 locales; parity green.
- **Touched:** `apps/api` (`creators` migration + four columns, `Creator` model/factory,
  `UpdateProfileRequest`, `CreatorPolicy` gate + shared primitive, `AgencyCreatorDetailResource`,
  `CreatorResource` base attributes, `AgencyCreatorDetailController`), `packages/api-client`
  (`creator.ts` / `agency.ts` types), `apps/main` (`Step2ProfileBasicsPage` contact sub-section,
  roster `CreatorDetailPage` Contact card), locales, policy + withholding + render specs.
- **Decisions:** plaintext not encrypted (agency-visible by design); inline columns not a dedicated
  table; agency-scoped blacklist-aware gate (not the looser relation-exists); `region` reused as the
  city line (no duplicate city column); admin view-only (not the `EDITABLE_FIELDS` contract);
  distinct WhatsApp number (not a flag). Break-revert surfaced and fixed a `toHaveKey($key, $msg)`
  misuse that had silently neutered the withholding guards.
- **Follow-up — country-code dial selector (`1399ee3`):** the phone + WhatsApp contact inputs
  this entry added gained a searchable dial-code selector (a `v-autocomplete` of `+NN` codes,
  backed by new static `countries.ts` / `dialCodes.ts` data and a small `vuetify.ts` default),
  so the dial code is picked separately from the national number on `Step2ProfileBasicsPage`.
  Frontend + static data only — no `apps/api` / `packages/api-client` change, so the `phone` /
  `whatsapp` resource shape is unchanged.
- **Ref:** `5dc1e1f` (feat) + `e58dfec` (docs); dial-code follow-up `1399ee3`.

---

### AH-002 · Digest/invite email locale docblock + English-only decision

- **Status:** Landed
- **Date:** 2026-06-28
- **Why:** The `UnreadMessagesDigestMail` docblock falsely implied per-recipient locale handling,
  and the deliberate English-only disposition of the digest + agency-invite emails was unrecorded.
- **What:** Corrected the docblock to state the digest renders in the application default locale
  (`en`) for all recipients — no `->locale(...)` at the send site — and logged the English-only
  decision as tech-debt, including why the digest is harder to localize than a normal mailable: its
  lines are built with `__()` in console context inside `MessageDigestService` (`:204`/`:212`/
  `:220`) before the job is queued, so a future fix must localize at line-build time, not just chain
  `->locale()` at the send site. No behavior change; no test change.
- **Touched:** `apps/api/app/Modules/Messaging/Mail/UnreadMessagesDigestMail.php` (docblock only),
  `docs/tech-debt.md` ("Digest + agency-invite emails are English-only (deliberate)").
- **Ref:** `766d925` (docblock + tech-debt entry); this log reconciliation commit.

---

### AH-004 · Portfolio overhaul (schema + async image worker + drawer)

- **Status:** Landed
- **Date:** 2026-06-27
- **Why:** The portfolio was a thin, image-only path: small per-creator cap, no full-resolution
  download, raw EXIF-bearing originals served straight back, no link entries, and three separate
  resources each minting signed URLs with their own copy of the (missing) safety logic. It also
  presented inconsistently across the creator, agency-roster, agency-discover, and admin surfaces.
- **What:**
  - **`processing_status` lifecycle** (`processing` → `ready` / `failed`) on portfolio items —
    new enum + migration (`default('ready')` so all existing rows + link items are ready) + model
    cast + factory `processing()` / `failed()` states.
  - **Presigned image uploads** mirroring the proven video path: `POST portfolio/images/init`
    (presigned `PUT`) → client `PUT` with **progress + a client timeout** → `POST
portfolio/images/complete`, which dispatches the worker. Uniform **500 MB** ceiling for all
    file types; per-creator cap raised **10 → 30**.
  - **`ProcessPortfolioImageJob` + `PortfolioImageProcessor`** — an async worker that re-encodes
    the upload at **full resolution with EXIF stripped** (not the avatar downscale path),
    generates a 512px-max-edge thumbnail, and guards a **`MAX_MEGAPIXELS = 50`** decompression-bomb
    cap. On success → `ready`; on over-cap / corrupt input → `failed`. The 50 MP cap is a **matched
    pair** with the memory pins (below): a near-cap decode stays inside the 512 MB test / 768 MB
    worker envelope.
  - **Shared `PortfolioItemPresenter`** — the single source of truth that all **three** portfolio
    mint sites (`CreatorResource`, `AgencyCreatorDetailResource`, `CreatorPublicProfileResource`)
    now route through, so the **server-authoritative `ready`-gate lives in one place**: `view_url`,
    `thumbnail_view_url`, and `download_url` are minted **only** when `processing_status === ready`;
    otherwise null. A break-revert on this gate is the load-bearing spec.
  - **Download** = a presigned GET on the **same already-authorized resource** with
    `ResponseContentDisposition=attachment` (full-res source, never the thumbnail). It therefore
    **inherits each surface's view authz** and the same `ready`-gate — never a broader grant than
    view. Per-surface authz feature tests pin that a caller who 404s the resource never receives a
    `download_url`.
  - **Link portfolio items** — `POST portfolio/links` with http/https-only URL validation (XSS
    guard), surfaced as `ready`-by-definition items with an `external_url`.
  - **`PortfolioDrawer`** — one reusable `v-dialog` (the `ReviewDraftDrawer` pattern) wrapping
    `PortfolioGallery`, wired into all four surfaces with a "View all" affordance + processing
    spinner / failed-state overlays / download button.
  - **Deleting an item cleans up its S3 objects** (raw + thumbnail), including `failed` items whose
    raw object is unreachable behind the gate but would otherwise orphan.
  - **Memory pins (matched pair):** `composer test` runs at `-d memory_limit=512M`; the prod/dev
    `queue:work` worker is sized at `--memory=768` and documented in `local-dev.md`.
  - **i18n done-gate:** new `creator` (main) + `creators` (admin) strings — processing / failed /
    download / view-all labels and the add-link form — regenerated across all 24 locales;
    parity/placeholder/plural gates green.
- **Touched:** `apps/api` (`PortfolioProcessingStatus` enum, migration, `CreatorPortfolioItem`
  model + factory, `PortfolioImageProcessor`, `ProcessPortfolioImageJob`, `PortfolioUploadService`,
  `PortfolioController`, routes, the shared `PortfolioItemPresenter`, the three portfolio resources,
  `composer.json`), `packages/api-client` (`presigned.ts` progress/timeout, `types/creator.ts`),
  `packages/ui` (`PortfolioGallery`, new `PortfolioDrawer`, `index.ts`), `apps/main` (onboarding
  api/composable + spec, `ConnectionsPortfolioSection`, `PortfolioUploadGrid`, roster + discover
  detail pages), `apps/admin` (creator detail page), all `creator.json` / `creators.json` locales,
  `package.json`, `docs/runbooks/local-dev.md`, backend feature/job tests.
- **Decisions:** `MAX_MEGAPIXELS = 50` (not 100) to keep a near-cap decode inside the 512/768 MB
  envelope while still guarding the bomb line; download inherits view authz rather than being a
  separate (broader) grant; the legacy direct-multipart image endpoint is kept for the Playwright
  seed but bypasses the worker (recorded in tech-debt). Resume/multipart, presign-expiry handshake,
  and S3 storage-cost-at-scale remain deferred (tech-debt AH-004 carry-overs).
- **Ref:** `docs/reviews/ah-004-portfolio-overhaul-plan.md` (audited plan); tech-debt
  "Portfolio upload — resume / presign-expiry / storage cost (AH-004 plan carry-overs)" +
  its build-time addendum. Commit-pair: `7b62272` (feat) + `b0605be` (docs); pre-push
  reconciliation follow-up adds the corrected legacy-endpoint disposition + the AH-001 i18n
  completeness debt entry.

---

### AH-003 · Wizard slim + profile-basics polish

- **Status:** Landed
- **Date:** 2026-06-27
- **Why:** Sprint 10 (payments) and automated KYC aren't built, and KYC is manual today, so
  the Identity-verification / Tax / Payout steps collect nothing actionable yet — they made
  onboarding longer without value. Separately, the wizard hard-coded its step count (and a
  comment falsely claimed it rendered dynamically), "Connect" misled on form-only social, and
  the profile photo was circular.
- **What:**
  - **Reversible-hide of kyc/tax/payout** via a single static registry
    (`WizardStep::WIZARD_HIDDEN_STEPS`, mirrored by the TS `WIZARD_HIDDEN_STEPS`), held in
    lockstep by a 5.25 parity test. Hidden steps are excluded from the rail, numbering,
    completeness denominator, and the submit gate (so the always-required `tax_profile_complete`
    no longer dead-locks submit). Re-introduction = remove from the list (+ flip the kyc/payout
    Pennant flags ON). NOT a feature flag — it's a build-time "not ready yet" hide.
  - **Merged Social + Portfolio** into one "connections" step with the two kept as distinct
    sub-sections (backend keeps them as separate completion units; APIs/weights unchanged).
  - **Derived numbering/progress/geometry** from a single visible-step list
    (`useWizardSteps`) — removed `TOTAL_STEPS = 9`, the index maps, and the animated chrome's
    `/7`·`/8` divisors, and fixed the false "renders dynamically" comment. A future hide/show
    is now a one-line registry flip.
  - **Profile-basics polish:** photo rectangular (was circular, style-only); "Primary
    language" → "Native language" (label only, column unchanged); removed the "Other languages"
    onboarding input (the `secondary_languages` column + its roster/discover/detail/admin
    displays from AH-001 are untouched; the save payload omits the field so existing data is
    preserved); social CTA "Connect" → "Add" (empty) / "Edit" (added).
  - **i18n done-gate:** the changed/new `creator` strings regenerated across all 24 locales;
    the orphaned `creator.ui.wizard.fields.secondary_languages` key deleted from all 24
    (verified wizard-only first); parity/placeholder/plural gates green.
- **Touched:** `apps/api` (`WizardStep` enum + hidden registry, `CompletenessScoreCalculator`,
  `CreatorResource` bootstrap), `packages/api-client` (`wizard.ts` registry + parity spec),
  `apps/main` onboarding module (new `useWizardSteps`, merged `Step3ConnectionsPage` + two
  section components, `OnboardingLayout`, `OnboardingProgress`, `AnimatedWizardChrome`,
  `Step2ProfileBasicsPage`, `Step9ReviewPage`, `AvatarUploadDrop`, routes), all `apps/main`
  `creator.json` locales, unit + architecture specs, Playwright happy-path.
- **Decisions:** Q1 submit gate ignores `tax_profile_complete` while tax is hidden (the
  alternative is a literal deadlock) — **re-introduction obligation recorded in tech-debt**:
  Sprint 10 must backfill tax for creators who onboard during the hidden window, since tax is
  legally required before a first payout. Q2 static config (not Pennant); hidden takes
  precedence over the existing flag-based skip. Q8 the orphaned `secondary_languages` key is
  deleted from all 24 (parity forces all-24 anyway). D7 "Connect"→"Add", added→"Edit".
- **Ref:** kickoff "Creator onboarding + profile + portfolio reshape (AH-003 + AH-004)";
  tech-debt entries "Hidden onboarding steps (kyc/tax/payout) — Sprint-10-gated" + the AH-004
  upload-ceiling debt. Commit-pair (this entry's landing commit).

---

### AH-001 · EU locale support (24 languages) + persistence

- **Status:** Landed
- **Date:** 2026-06-27
- **Why:** The language switcher reset on every reload/login (a selected language never
  stuck), and the platform shipped only 3 locales (en/pt/it) while serving EU-wide users.
- **What:** A selected UI language now persists across reload and login in both SPAs
  (server-authoritative via `PATCH /me`, with localStorage for the pre-auth choice), and the
  UI + content-language sets expanded from 3 to all 24 official EU languages via a
  model-authored machine-translation baseline. Includes lazy per-locale loading (only the
  active language is fetched), CLDR pluralization rules for all 24, a request-locale
  middleware so server error strings/emails follow the caller, and parity/placeholder/plural
  CI gates across both SPAs and the backend `lang/` tree. Legally binding content
  (`resources/contracts/**`) is carved out and stays English.
- **Touched:** `packages/api-client` (locale + plural-rules + format registries), both SPA
  i18n bootstraps + switchers + auth stores, Identity module (`PATCH /me`, `SetLocale`
  middleware), `apps/api/lang/**`, all locale JSON across `apps/main` + `apps/admin`,
  architecture parity specs, SOT docs (`00-MASTER-ARCHITECTURE §13`, `CURSOR-INSTRUCTIONS`,
  `02-CONVENTIONS`), new `docs/i18n-glossary.md`.
- **Decisions:** `preferred_language` validates against the rendered `UI_LOCALES`;
  content-language fields against the full `EU_LANGUAGES` (24). `PATCH /me` ignores unknown
  fields rather than 422-ing (matches the notification-preferences precedent; extra fields
  are provably inert). Translation baseline is structurally validated (keys/placeholders/
  plural-form-counts), **not** meaning-verified — per-market human review is a go-live gate,
  not a merge gate. Digest + agency-invite emails remain English-only by decision (see AH-002).
- **Ref:** `docs/reviews/eu-locale-support-review.md` (full review, 9 sub-steps, 48/48 parity).

---

### AH-115 creator web walk findings (2026-11-11)

- **What:** notifications seed data fixed (no code change); creator inbox All | Unread + Direct filters (web and native, additive API params, Pest); search field height with empty list; creator-scope country-code picker overlap; desktop (960px and up) single-column desktop cards on Invitations, Assignments, Job Posts.
- **Gates:** see `creator-restyle-review.md` deviation 11. Agency walk 126/126; creator walk re-recorded deliberately (see its README).

---

_Maintained alongside the work: when an ad-hoc change lands, its entry moves here in the
same pass — the log and the build move together, never as an afterthought._
