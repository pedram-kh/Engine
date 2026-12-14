# Session Resumption — Catalyst Engine

> **How to use this file**
>
> - At each session close, **the implementing agent refreshes Part 2** (the CURRENT STATE block) — a one-prompt job.
> - **Pedram copies this whole file** as the first message of the next reviewer (or implementing-agent) thread.
> - If the Claude **knowledge-base** doc copies are older than the latest push, **upload fresh ones**
>   before starting — the repo is the source of truth (see Part 1 → _Where the truth lives_).
> - **Part 1** is the stable preamble (rarely changes). **Part 2** is the only section that changes
>   per session.
>
> This template is the thing `PROJECT-WORKFLOW.md` §10 (_Switching chat sessions_) points at; the
> doc-access posture it assumes (Claude has no repo access; reads uploads / repo links / pastes) is
> defined in `PROJECT-WORKFLOW.md` §1 (_Roles_) — this file cross-references those, it does not
> restate them.

---

## Part 1 — Stable preamble (rarely changes)

### What we're building

**Catalyst Engine ("Engine C")** — a **two-sided influencer-marketing platform** for the **EU/UK**
market. It connects **agencies** and **creators**; the two sides plus the admin console are the
**three _sides_ of the platform** — never "three platforms" (one product, one data model, three
surfaces).

**Stack:**

- **Backend:** Laravel 11 (PHP), tested with **Pest**.
- **Frontend:** two Vue SPAs in a **pnpm monorepo** — `apps/main` (the **agency + creator** app,
  split by **role routing**, not two builds) and `apps/admin` (the internal admin console). Shared
  code in `packages/` (`@catalyst/ui`, `@catalyst/api-client`).
- **Data / infra:** **Postgres 16**, **Redis**, **AWS `eu-central-1`** (S3 for private media via
  presigned URLs).

### The three roles

- **Pedram** — solo dev, decision-maker, and the **relay** between the two AIs. Gives **terse
  direction** in **single consolidated Cursor prompts**. Delegates genuinely ("your call") — when he
  does, **decide with stated reasoning**, and he retains the override.
- **The implementing agent** — Claude Code from 2026-12-07 (Cursor before), with **full repo access**.
  Plans, builds, tests, commits. Entry point: `CLAUDE.md` in the repository root. Only the
  implementing agent changed on 2026-12-07; roles, process and rules are unchanged.
- **Claude** — the **independent reviewer / architect**, with **NO repo access**. Reviews via
  uploaded files, repo links, and pasted snippets; provides architectural + security counsel.

### The chunk loop

`inventory (cite path:line)` → `kickoff (locked decisions)` → `plan-pause (no code until approved)`
→ `build` → `spot-check` → `two-commit pair (feat + docs)` → **held push** (push only on Pedram's
explicit call).

Full lifecycle in `PROJECT-WORKFLOW.md` §3; the "Q-and-A before code" shape in §6; spot-check
discipline in §7.

### Standing disciplines

- **Break-revert on every gate.** For any security/authz gate or architecture-test claim, prove it
  bites: break it, watch the test go red, revert. A gate with no failing-case proof isn't trusted.
- **Docs move with the build.** Every landed change updates its review file / `adhoc-changes-log.md`
  / `tech-debt.md` in the same pair. No silent changes.
- **24-locale i18n done-gate.** New user-facing strings → `en` → regenerate all 24 locales → parity
  green **before** the change is done. Know the **blind spots**: parity proves _keys + placeholders +
  plural shape_ exist in every locale — it can **never** prove a value isn't still English (see the
  AH-001 i18n-completeness tech-debt entry).
- **Read-first.** Read the relevant docs/code before proposing or building. Cite `path:line`.
- **E2E output goes somewhere durable, never `/tmp`.** Pipe Playwright runs into the gitignored
  `playwright-report/` (or `test-results/`) inside the app, not `/tmp` — macOS clears it, and the
  `list` reporter leaves no artifact behind, so a green run becomes unciteable within hours. Learned
  the hard way on the AH-051/052 pre-push run: the 24/24 result could not be re-pasted per-spec for
  retroactive verification because both logs were gone (only the lines quoted in-session survived).

### Where the truth lives

- **Claude knowledge base** — the uploaded doc set a review thread reads from. **Can go stale**;
  re-upload when older than the latest push.
- **`PROJECT-WORKFLOW.md`** — the master process doc. §5.x is the running list of **team standards
  established through prior chunks** (source-inspection regressions, event-fake split, dual-recipient
  notifications, allowlist discipline, etc.) — consult it before reinventing a pattern.
- **`docs/reviews/adhoc-changes-log.md`** — the **authoritative index of all ad-hoc (AH-NNN) work**.
- **`docs/runbooks/deploy-log.md`** — the **authoritative record of what production runs and when.**
  Part 2 of this file points there rather than restating it: pushed ≠ deployed, and a fact kept in
  two places goes stale in one of them.
- **`docs/tech-debt.md`** — deferred items with triggers/owners.
- **`docs/reviews/sprint-{N}-chunk-{M}-review.md`** — per-chunk decisions; **review files are
  authoritative for counts** (test totals, etc.).
- **Rule:** when the knowledge base and the repo disagree, **the repo wins** — the stale KB copy is
  the thing to fix.

### Mode guidance — how much process a change needs

- **Pure-UI / copy / polish** may **skip the full loop** (the **AH-007 pattern**) — build it, log it,
  done.
- **Schema / auth-gate / API-response-shape / i18n** changes get the **full loop** — these are the
  "not minor even when small" categories; a field added or dropped, a gate loosened, or locale parity
  left red is never minor.
- **Watch batch sprawl.** The **48-files / five-themes** lesson (the AH-013→AH-017 working tree): when
  a working tree grows into **several unrelated themes**, don't log it as one blob — split it into
  **separate AH entries** so each surface stays findable, even under a single feat+docs commit pair.

### Read-first (a fresh thread reads these, in order)

1. `docs/PROJECT-WORKFLOW.md` — master process doc (roles, chunk loop, §5.x standards). **First.**
2. `docs/WORKING-PROCESS.md` — the field manual for the three-party workflow (modes, stop-gate,
   close-out checklist, testing disciplines, production-data safety, the alarm rule, review
   integrity, session rituals). Summarizes §5 rather than duplicating it — the repo wins on any
   divergence.
3. `docs/ACTIVE-PHASE.md` — which phase is live.
4. `docs/reviews/adhoc-changes-log.md` — the ad-hoc index (**Part 2 below points into it**).
5. `docs/tech-debt.md` — deferred items + triggers.
6. `docs/security/tenancy.md` — tenancy contract. `docs/feature-flags.md` — flag registry.
7. Phase spec (`docs/20-PHASE-1-SPEC.md` or the active one) + the specs in `PROJECT-WORKFLOW.md` §11
   (architecture / conventions / API / security / testing) **as the task requires**.
8. The relevant `docs/reviews/sprint-*` / AH log entries for the surface being touched.

---

## Part 2 — CURRENT STATE ⟵ refresh this block at each session close

### CURRENT STATE, refreshed 2026-12-14, later the same day (PL-9.2 Stage 2, the screens)

Where this block and the next differ, this one wins.

- **Branch `pl`:** PL-9 is built: AI drafts of USPs, matrix, concepts, scripts and translations, with their screens (`pl-9-2-screens-review.md`; `docs/runbooks/deploy-log.md`, "WHERE WE ARE"). `ai_enabled` is off.
- **Next:** the CI run of the push; Pedram's walk with the real provider ("RE-CHECK OF 2026-12-14" first, then "AI DRAFTS 2 (PL-9.2)" in `~/pl8-walk/WALK.txt`); his findings; the reviewer's word on "Decided here".
- **The staging deploy** needs CI green. The complete list, `d710c0cf` to the tip, is in `pl-9-2-screens-review.md`, "FOR THE STAGING DEPLOY"; it replaces the older lists.

### CURRENT STATE, refreshed 2026-12-14 (PL-9.1 walked and fixed, PL-9.2 Stage 1)

Where this block and the next differ, this one wins.

- **Branch `pl`:** PL-9.1 in full with the fixes of its walk (F1 to F10), and PL-9.2 Stage 1, the backend of AI drafts of concepts, scripts and translations, without screens (`pl-9-2-review.md`; `docs/runbooks/deploy-log.md`,
  "WHERE WE ARE"). `ai_enabled` is off.
- **Next:** read the CI run of the push first; Pedram's re-check ("RE-CHECK OF 2026-12-14" in `~/pl8-walk/WALK.txt`: X6, XL, F1 to F8); the reviewer's answers to "Decided here" in `pl-9-2-review.md`; then the screens of PL-9.2.
- Staging is deployed after PL-9; the list is in `pl-9-2-review.md`, "FOR THE STAGING DEPLOY".

### CURRENT STATE, refreshed 2026-12-13, later the same day (PL-9.1 Stage 1)

Where this block and the next differ, this one wins.

- **Branch `pl`:** PL-9.1 Stage 1, the backend of AI drafts, behind `ai_enabled`, off (`pl-9-1-review.md`; `docs/runbooks/deploy-log.md`, "WHERE WE ARE"). No screen yet. No call to Anthropic was ever made.
- **PL-9 is two chunks;** rulings of 2026-12-13 in `pl-9-plan.md` §0. Staging is deployed after PL-9.
- **Next:** read the CI run of the push; the screens of PL-9.1; Pedram's key and the terms (`docs/compliance/dpa-registry.md`); five invented scripts in three languages before PL-9.2 (Q12).

### CURRENT STATE, refreshed 2026-12-13 (PL-8 closed, PL-8X walk fixes)

Where this block and the one of 2026-12-09 below differ, this one wins. What it does not name was not checked again.

- **Branch `pl`:** PL-8X with its walk fixes, on top of `b6a936ec` (`docs/runbooks/deploy-log.md`, "WHERE WE ARE"; the tip and its CI
  run are in the session report, and CI was not waited for).
- **PL-8 is closed** (2026-12-13, re-check passed, CI run 49056891421 green). **PL-8X is not:** it closes when the re-check passes and CI
  is green; the re-check is the first part of the next sprint's walk (`production-line-sprints.md`, "PL-8X").
- **Staging** still `d710c0cf`; nothing of PL-7, PL-8 or PL-8X is deployed.
- **Walk stack:** `~/pl8-walk`, database `pl8_walk`, `WALK.txt` (the re-check lines X1 to XK); Pedram runs `./reseed.sh` with a password of
  his own, then `./start.sh`.
- **The same day, on top of `c9c2340d`:** the agency answers the editor's question (R.X.19), and the fix of the one red test of CI run
  49140759131 (`pl-8x-fixes-review.md`, addendum). Re-check line XL in `WALK.txt`.
- **Next:** read the CI run of the push; then the next sprint. Open questions: `pl-8x-fixes-review.md`.

### CURRENT STATE, refreshed 2026-12-09 (PL-7.3 walk fixes and PL-7 close-out)

This block supersedes the block of 2026-12-07 below (kept as history). Every fact names its source.

- **Branches.** `main` = `09169b5a`; `pl` = the tip of the PL-7 close-out push, named with its CI run in the session report;
  the tip before its records commit is in `docs/runbooks/deploy-log.md`, "WHERE WE ARE".
- **Production** runs `main` only; nothing from `pl` (PL-1 to PL-6X and PL-7) is on it (deploy-log).
- **Staging** runs `pl` at `eb58f889` per the colleague's statement of 2026-12-07, not verified; PostgreSQL 18 (deploy-log). PL-7
  is pushed, not deployed; its ten migrations are not frozen.
- **Sprints PL-1 to PL-7 are closed on branch `pl`**, not merged, not deployed (`production-line-sprints.md`, close-outs, last
  "PL-7 SPRINT CLOSE-OUT (2026-12-09)", with the PL-7 merge checklist and what is not proven).
- **Flags** (off by default, only Pedram flips them): the six above plus `editing_enabled` (needs `handoff_enabled`) and
  `member_removal_enabled` (`docs/feature-flags.md`).
- **Walk stack** for PL-7.3: `/Users/pedram/pl73-walk` (`start.sh`, `stop.sh`, `reseed.sh`), database `pl73_walk` on the throwaway
  container `pl73-walk-pg17`; reseeded by the agent, so Pedram runs `./reseed.sh` with his own password before walking.
- **Next:** Pedram's re-check of the walk fixes, then PL-8 Ad review and library (production-line-sprints §1).
- **For the reviewer** (`pl-7-3-review.md`, "Walk fixes"): the reply-bell batching reading (C1), the board chip before review (C5),
  the pool tile (C6), "0 sent back · Round 1" (C8), the closed note's label (C9, tech-debt 164).

### CURRENT STATE, refreshed 2026-12-07 (first Claude Code session)

Every fact below names its source file. "Not found" means the documents do not say. This block
supersedes the "Last updated: 2026-11-09" paragraph and everything after it, which stays below as
history; where they differ, this block and its sources win.

- **Branches.** `main` = `09169b5a` (`docs/runbooks/deploy-log.md`, "WHERE WE ARE", read 2026-12-07).
  `pl` tip before this session = `d710c0cf` (`git rev-parse origin/pl`, 2026-12-07); the "WHERE WE
  ARE" row for `pl` still names `d9cd6818` "before this commit" (deploy-log). The tip after this
  session's docs commits and their CI run are in the push report.
- **Production** runs `main` only: mirror `4ff906eb` = GitHub `35385695`, since 2026-11-15
  (AH-121 and AH-122); nothing runnable on `main` waits undeployed (deploy-log, "WHERE WE ARE").
  **Nothing from `pl` (PL-1 to PL-6X) is on production** (same source).
- **Staging** runs branch `pl`, deployed 2026-12-07 at `eb58f889` per the colleague's statement, not
  verified (deploy-log, "STAGING"). Migrations "all ran": NOT CONFIRMED. Staging runs PostgreSQL
  18.4; production 17.9; rehearsals were on 16 and 17 only (same source). Not confirmed there: the
  portal storage origin and bucket CORS, the phone app origin, Pedram's admin account, the onboarding
  seed, the flag state (same source).
- **Production Line sprints PL-1 to PL-6X are closed on branch `pl`: not merged into `main`, not
  deployed to production** (`docs/reviews/production-line-sprints.md`, close-outs of PL-1, PL-2,
  PL-3, PL-4, PL-5, PL-6.1 to PL-6.3, and "PL-6X SPRINT CLOSE-OUT (2026-12-07)").
- **Flags.** One per sprint, default off, only Pedram flips them: `waves_enabled`, `strategy_enabled`,
  `creators_scripts_enabled`, `portal_enabled`, `handoff_enabled`, `client_onboarding_enabled`
  (`docs/feature-flags.md`). Their state on staging: not confirmed (deploy-log, "STAGING").
- **Next.** PL-7 Video editing, then PL-8 Ad review and library, PL-9 AI, PL-10 Translation pass and
  app releases (production-line-sprints §1). **PL-7's chunk count:** the sprint table says 6 (editor
  role and guards; editor shell; jobs, brief and open pool; upload final ads; monthly deliverables and
  batch; revision round); a three-chunk split is **not found** in the documents (it was stated in the
  2026-12-07 hand-over prompt). PL-7 is blocked by a missing design: "the editor access path"
  (production-line-sprints §1, "Missing designs"). The PL-7 brief, inventory and plan: not found.
- **The merge of `pl` into `main`** happens only at a sprint boundary, on Pedram's word, with every
  new flag off (PROJECT-WORKFLOW §12). The full checklist is in production-line-sprints: "D6. Merge
  checklist for PL-1 to PL-5" and the "Merge checklist: added by …" sections after it, through
  "Merge checklist for PL-6X". Not repeated here.

**Open items recorded in the documents (names only; each in its source):**

1. **Needs Jordan:** footage retention and the privacy line for kept footage (tech-debt row 113;
   production-line-sprints PL-6.3 checklist); privacy texts for client people, decisions and comments,
   client file names and notes, colleagues' e-mail addresses (production-line-sprints D6 items 10
   and 11; PL-6X checklist).
2. **Staging versus production database version** (18.4 against 17.9): move staging to 17 or
   rehearse on 18 and accept it in writing (production-line-sprints, PL-6X checklist).
3. **Not proven anywhere:** a real phone (uploads, picker, camera, resume), a real mailbox, a real
   bucket, Safari and Firefox, a native reading of the 24 locales (production-line-sprints, PL-6X
   close-out, "What is NOT proven").
4. **Colleague items before the merge:** migration status read, snapshot, portal DNS and certificate,
   configuration key names, mail sender records, trusted proxies, the `apps/portal` deploy unit, the
   scheduler entries (`handoff:sweep`, `handoff:footage-sweep`, `onboarding:sweep-uploads`), storage
   C1 to C5, shared `CACHE_STORE` (production-line-sprints D6 and later checklists).
5. **Tech-debt row 75** (wave board differs with waves on and strategy off) blocks the merge unless
   waived (production-line-sprints D6 item 20). Rows 100 to 134 are the recent PL rows; none other
   is marked as blocking the merge (`docs/tech-debt.md`).
6. **Backup and restore never rehearsed** (PROJECT-WORKFLOW §5.40 standing open item; this file's
   "Open threads"). Whether it has since been done: not found.
7. **`APP_ENV=local` on production with a non-empty `TEST_HELPERS_TOKEN`** and **`APP_KEY` in one
   `.env` only**: listed OPEN in this file's "Open threads" (2026-08); whether closed since: not found.
8. **Docs that still assume one branch** (`07-TESTING.md` §9, `runbooks/local-dev.md`, runbooks
   naming `origin/main`): recorded, not edited (production-line-sprints §5).

---

### History (before 2026-12-07; kept as written)

**Last updated:** 2026-11-09 · **AH-115 (creator web adopts the native look, creator inbox v2, Notifications page) is LANDED and pushed, NOT deployed**; deploy entry `PENDING` (snapshot, one additive migration `2026_11_09_100000`, API, flag-off check, main web, native build 5, then flag `messages_v2_creator_inbox_enabled` after build 5 is live); iOS `CURRENT_PROJECT_VERSION` is 5 in the repo; the build 5 device walk is the last section of `creator-restyle-review.md`; tech-debt rows 20 to 24 are the follow-ups. **Build 4 production walk is 10 of 10 (reported): steps 1, 2 and 4 to 10 passed on 2026-11-08, and step 3 (photo upload from the app, paperclip and paste) passed on 2026-11-09 after the colleague applied the native-origin CORS rule** (tech-debt row 19 CLOSED; the rule and its preflight were reported, not read). Recorded as covering AH-118 N1 to N10 and AH-119 W1 to W9. **All four flags are ON in production (reported):** `campaign_region_restriction_enabled`, `assignment_offer_edit_enabled`, `messages_v2_inbox_enabled`, `messages_v2_edit_search_enabled`; the admin read-back values were not supplied (**not read**). **Next:** the colleague's filled runbook (deploy-day facts still not read); the first day's `audit_logs` for `message.edited` and `message.deleted`; the build 4 entitlement read; the runbook CORS step gains the native origins; tech-debt row 18 (rotate the Firebase key before the App Store release). **The notes below that say not deployed, flags OFF or build 4 pending are superseded.** · **Before this:** **AH-116, AH-117, AH-118 and AH-119 are DEPLOYED (2026-11-06, one stacked sitting by Pedram's colleague from the mirror; reported, details NOT read).** The five `deploy-log.md` entries read `DEPLOYED`; the filled checklist [`../runbooks/deploy-ah116-ah119.md`](../runbooks/deploy-ah116-ah119.md) has **not come back yet**, so the snapshot, the six migration lines and GIN times, the grant read, the Q10 count and whether `queue:restart` ran, the supervisor lines, the CORS before and after, **the four flag read-backs (meant to be OFF; not read, not asserted)**, the fingerprints, the bundle hashes and the mirror SHA are all **not read**. **Next, in order:** Pedram sends the facts and the log is completed; native build 4 (carries `@capacitor/share`) and the device walks W1 to W9 (messages) and N1 to N10 (campaign rules); then the flags, each a separate act with a reason: `campaign_region_restriction_enabled`, `assignment_offer_edit_enabled`, `messages_v2_inbox_enabled` (after the web deploy), `messages_v2_edit_search_enabled` (only after build 4 is live). Tech-debt rows 17 (native share sends a URL) and 18 (**rotate the Firebase key before the App Store release**) are open. **The paragraphs below were written before the deploy: where they say NOT deployed or `PENDING` for AH-116 to AH-119, this note supersedes them.** **Rule, unchanged: no push without Pedram's word.** · **Before this:** **AH-119 (Messages v2: Stage A unified inbox, owner, brand colour, links and images; Stage B edit, delete, search) CLOSED and PUSHED; NOT deployed.** Stopped at Checkpoint B, accepted, with the two follow-ups done (`is_own` on search hits; the in-app "What stays" text names kept originals and deleted messages in 24 locales). One entry `PENDING` in `deploy-log.md`, **stacked with AH-116, AH-117 and AH-118 in one sitting**: pre-checks (no claimed erasure), snapshot, migrate (AH-118 two + AH-119 four, additive, one GIN-index build), API, **every new flag verified OFF**, main web, admin web. Then, separately: native build 4 and the device walk W1 to W9; the **Stage A flag** (`messages_v2_inbox_enabled`) armed after the web deploy; the **Stage B flag** (`messages_v2_edit_search_enabled`) only after build 4 is live (Q9). **No `queue:restart` and no erasure-worker restart while an erasure is claimed** (earliest real due date 2026-11-15). **Production, as reported and not read:** API `066ff29c`, main SPA `1bc398e8`, admin at the 2026-10-29 build; `deploy-log.md` is the authority. **origin/main:** AH-119 runs from `ce30376d` through the Stage B commits and the fix and docs commits on top (the tip and its CI run are in the push report and the deploy entry). **Rule, unchanged: no push without Pedram's word.** · **Before this:** 2026-11-04 · **AH-117 (admin list navigation, admin SPA only) CLOSED and PUSHED; NOT deployed.** One entry `PENDING` in `deploy-log.md`: the admin Netlify site only (`unique-taffy-3d2553.netlify.app`, served as admin.catalyst-growth.com), no API dependency, no migration, no flag, no env; the colleague deploys from the mirror (record both SHAs). **Production, as reported and not read:** the admin SPA is at the **2026-10-29 build** (Pedram used the Erasure queue page there on 2026-11-01; **he reads the deployed bundle hash before this deploy**); API `066ff29c` and main SPA `1bc398e8` per the AH-116 entries below, **not re-read**; `deploy-log.md` is the authority. **origin/main:** the AH-117 commits `06e8f7b7`, `a9350513`, `95148533`, `7de315f4`, `5cb37a81`, `5d445ba7`, `7a4e7bab` plus the D1 docs commit on top of the plan commit `9872a5a4` (the exact tip and its CI run are in the review's §11 and `git log origin/main`). **Rule, unchanged: no push without Pedram's word.** · **Before this:** 2026-11-02 (evening) · **AH-116 (agency UX batch: API A1 to A3 + web W1 to W7) CLOSED and PUSHED; NOT deployed.** Two entries `PENDING` in `deploy-log.md`, **API first** (`066ff29c..471fe96c`, no migration, no flag, no `queue:restart`), then the main web build; the next deploy is the colleague's, from the mirror; production still runs API `066ff29c` and main SPA `1bc398e8` until `deploy-log.md` says otherwise. **A process miss is recorded: A1 to A3 were pushed before Pedram's word; the rule stays: no push without his word.** · **Earlier the same day:** **AH-114 (agency app restyle from Figma, web only) CLOSED, PUSHED and DEPLOYED 2026-11-02 about 08:15 CET** (web build of `apps/main` only: main Netlify site from mirror commit `c295185` = GitHub `1bc398e8`, bundle `assets/index-HaK4z1fD.js`, API untouched; entry `DEPLOYED` in `deploy-log.md`, which is the authority for what production runs; Pedram's own production check was in progress and is not recorded yet; **the mirror rewrites SHAs**, so record both). Everything below this sentence is the 2026-11-01 state, still true except where the AH-114 and AH-116 bullets say otherwise. · **Build 3 walked 2026-11-01 on Pedram's iPhone (TestFlight, `1.0.0 (3)`): all 10 pass as reported**; then **`account_deletion_enabled` was switched ON in production** and the delete walk passed (5/5 as reported). One test deletion request is pending (ulid and date to follow). **The C4 countdown is open** ([`account-erasure.md`](../runbooks/account-erasure.md) §1e): earliest real due date 2026-11-15, the notice's latest erasure date for it 2026-12-15; nothing in §2 is closed and the Monday routine has not started. Recorded, with what was not covered, in the deploy-log entry's Deploy record. New tech-debt: the admin Creator app page shows no build number, a flaky `MembershipsIndexTest`, the Privacy Report not generated, the dev-build-only walks. · **Before that, 2026-10-30:** **The production deploy ran 2026-10-29 (evening)**: the record, and everything still "not read", is in the `AH-106 + AH-107 + AH-108 + AH-103b + AH-109 …` entry of [`deploy-log.md`](../runbooks/deploy-log.md) (deploy state lives there only); C1 to C7 passed 2026-10-30, so the web gate for TestFlight build 3 is open; the demo account and the flag flips remain pending. **Statements below that say "not deployed" predate it.** · **Before that, 2026-10-29:** **AH-113 (deletion date wording) landed after it.** · **AH-105 (App Store prep, iOS first) BUILT AND PUSHED 2026-10-29:** the inventory and plan are cleared (rulings D1-D10, Q1-Q8 in [`store-prep-plan.md`](store-prep-plan.md) §9); S1 iPhone-only, AH-111 (native banner), AH-112 (Report a problem with an always-visible address and reference line and a copy button), S4 (privacy link in the signed-in menus), S5 (guarded fictional screenshot seeder) and S6 (the Monday erasure routine, no start date) are in; the writing is in `docs/store/` (listing en and es, review notes, demo-account runbook, App Privacy answers, the policy section and support page as Pedram supplied them, age-rating answers, shot list, deletion-text sheet). **Not deployed.** Next (Pedram): the checklist in the plan §8 (read the ASC app name, seller name and trader phone, Postmark retention, the AWS region, S3 versioning; settle the text mismatches in `docs/store/review-notes.md`; publish the policy and the support page), then the **one production deploy**, TestFlight build 3 with the device walk (Report a problem with and without a mail account, the copy button, the privacy link, the banner, W3 of AH-103d, production APNs, universal links), the demo account, ASC entry (read the age tier ASC computes), flag flips, testers, submission. **AH-110** (i18n completeness) follows AH-105. The Monday erasure routine starts only after the C4 preconditions close. · **Before that, 2026-10-28:** **AH-104d (in-app creator sign-up) CLOSED 2026-10-28:** pushed, CI green, not deployed; device walk W1-W14 passed (fixes on the way are in [`in-app-signup-device-walk.md`](in-app-signup-device-walk.md)); follow-up tech-debt 17 ("Open the Catalyst app" link, post-deploy). Next: **AH-105 inventory (new thread)**, then the deploy and TestFlight build 3; **AH-110** (i18n completeness) after AH-105. The text below was last refreshed 2026-10-26 and does not yet cover AH-104a to AH-104d in detail. · **Through (as of 2026-10-26):** **AH-103b (universal links, iOS first) CLOSED AND PUSHED (CI green at `5e0fa6d9`); AH-109 (the job-posted email's `:agency` footer, Mode B) FIXED and pushed after it. AH-103c (biometrics) inventory WRITTEN and DEFERRED to post-launch (2026-10-20, [`biometrics-inventory.md`](biometrics-inventory.md)); carved out: AH-103d (the tech-debt 17 reinstall marker; full loop; plan [`reinstall-marker-plan.md`](reinstall-marker-plan.md) cleared, **BUILT 2026-10-20 and stopped at its proof report [`reinstall-marker-review.md`](reinstall-marker-review.md); device walk W1-W6 pending (Pedram); not pushed**) and the Security page (web AND native, under the creator account menu, built in AH-104b-del). AH-104 (account deletion): inventory and PII map APPROVED 2026-10-20 ([`account-deletion-inventory.md`](account-deletion-inventory.md), [`account-deletion-pii-map.md`](account-deletion-pii-map.md), D-A to D-G as written); split into AH-104a (erasure engine; plan [`account-deletion-erasure-plan.md`](account-deletion-erasure-plan.md); **BUILT 2026-10-21 including 4e**, runbook [`account-erasure.md`](../runbooks/account-erasure.md); nothing erased in production), AH-104b-del (request flow + Security page), AH-104c (admin queue, Erase, hold), AH-104d (in-app sign-up, formerly AH-104b: older entries and closed reviews keep the old name, read it as AH-104d), AH-104e (stop writing PII into audit snapshots, after 104a).** AH-108 was closed and pushed earlier (device walk PASSED 1–7 from an Xcode install, reported by Pedram). GitHub `origin/main` holds AH-106, AH-107, AH-108 (`54075f02..222b0d39`, close-out `fe39bc82`, CI green on all four jobs, [run 39185656319](https://github.com/pedram-kh/Engine/actions/runs/39185656319)) and AH-103b (`6ee14c36..5e0fa6d9`, **CI green on all four jobs**, [run 39216620050](https://github.com/pedram-kh/Engine/actions/runs/39216620050)). AH-109 is one commit (`c5600dc3`) on top; **its CI is green on all four jobs at `d1ad22d8`** ([run 39217801435](https://github.com/pedram-kh/Engine/actions/runs/39217801435)). **Nothing is deployed and there is no TestFlight build 3: both come after AH-105, and build 3 comes after the web deploy and the colleague's checks C1–C7** (Pedram, 2026-10-19). Live state is `git status` and `origin/main`, not this sentence.

- **AH-115 (Creator web adopts the native look; Mode A, full loop, L0 to L5; LANDED 2026-11-09, pushed, NOT DEPLOYED; PROD-DATA RISK NONE for the restyle, LOW for one additive index migration):** [`creator-restyle-review.md`](creator-restyle-review.md), [`creator-restyle-plan.md`](creator-restyle-plan.md), [`creator-restyle-inventory.md`](creator-restyle-inventory.md), baselines [`ah-115-agency-baseline/`](ah-115-agency-baseline/README.md) and [`ah-115-creator-baseline/`](ah-115-creator-baseline/README.md). Runtime-registered `creator-dark` and `creator-light` themes; `useNativeLook()`; the three creator-reachable auth screens by route name (the four shared ones and `/agency/sign-in` unchanged, tech-debt 20); native Roboto fix; creator inbox v2 behind `messages_v2_creator_inbox_enabled` (default OFF; `features.messages_v2_creator_inbox` on `/me`); Notifications page header; `dayAwareStamps` prop; index `idx_relationship_threads_creator`. Agency 126 / 126 identical (proved against a pre-chunk recording; both baselines were re-recorded after a walk font race was fixed, see their READMEs and tech-debt 24, closed). Gates at the tip: Pest SQLite 4613 + 36 skipped, Postgres 4649; Playwright main 57, admin 2; Vitest main 4930 with the 2 known `appIconAssets` failures. **Open:** deploy per the PENDING entry; build 5 archive, upload and device walk; arm the flag after build 5.

- **AH-119 (Messages v2; Mode A, full loop, two stages; CLOSED 2026-11-06, pushed, DEPLOYED 2026-11-06 (reported, details not read); PROD-DATA RISK NONE from the deploy, one user-owned row written per edit or delete once the Stage B flag is armed):** [`messages-v2-review.md`](messages-v2-review.md), [`messages-v2-plan.md`](messages-v2-plan.md), [`messages-v2-inventory.md`](messages-v2-inventory.md) (rulings Q1 to Q13, P1 to P7), [`messages-v2-stage-b-contract.md`](messages-v2-stage-b-contract.md), [`messages-v2-device-walk.md`](messages-v2-device-walk.md). **Stage A** (flag `messages_v2_inbox_enabled`): one agency inbox of Direct and assignment threads (`GET /agencies/{agency}/message-inbox`, SQL union, cursor on `(last_at, type, id)`, facets), brand and campaign popovers with counts, Mine chip, thread owner (user ULID on the wire; admin and manager reassign), brand colour (eight keys; derived, never written, on inbox surfaces), assignment threads in the agency fork through a transport adapter, auto-links and inline images with paste, drop and paperclip on the shared surfaces (native polarity: link- and image-free messages render identical DOM). **Stage B** (flag `messages_v2_edit_search_enabled`): edit (sender, 15 minutes by the server clock, open thread) and delete (sender, any time, closed thread allowed), `edited_at` and `is_deleted` on both message resources, `original_body` and `deleted_body` never on any resource and never to the admin, scrubbed at erasure, audit `message.edited` and `message.deleted` (ids only), no notification, push or mail; agency search (`GET /agencies/{agency}/message-search`, Postgres full text by word prefix, SQLite substring, `is_own` per viewer); brand colour on the campaigns table avatar; the in-app deletion text names kept originals (24 locales, es by hand). Four additive migrations (`2026_11_06_100000`, `100001`, `110000`, `110001`). Postgres is now a whole-suite CI leg (A0). **Proof:** Pest SQLite 4596 + 36 skipped, Postgres 4631 (247 s); Pint, PHPStan, vue-tsc, Prettier clean; Vitest main 4717 (2 environmental `appIconAssets` failures), admin 690; Playwright main 54 + admin 2 (new `agency-messages-unified`, `message-edit-delete`, `message-search`); creator walk 142 / 142 with the flags OFF; break-reverts 19 API + 17 web + Stage A's, all restored byte-identical. **Not proven:** production behaviour and the index build on production-sized tables; native link opening and image paste in WKWebView; the simulator bundle build; a true two-writer race. **Open (tech-debt "AH-119 (Messages v2) — open items", 13 rows).**
- **AH-119 standing traps:** (1) Playwright: `TEST_HELPERS_TOKEN=local-dev-test-helpers-token-replace-me`, `PLAYWRIGHT_BROWSERS_PATH=$HOME/Library/Caches/ms-playwright`, an unsandboxed run; the harness API uses `catalyst_e2e` (never the dev database); read the dev counts before and after (users 3, audit_logs 3, notifications 0, messages 0). A first cold run can hang on the sign-in form (Vite re-optimisation): rerun. (2) The delete is optimistic: an E2E must wait for the DELETE response before reloading, or the CSRF preflight is aborted and nothing is sent. (3) A creator without a finished profile reads "Participant" everywhere (inbox row and search hit alike). (4) CI lints with `eslint .` from `apps/main` (including `tools/`), not `src tests playwright`: run `pnpm lint:frontend` and `pnpm typecheck:frontend` before a push. (5) Commit scopes must be kebab-case (one scope only; a `;` in the subject breaks commitlint). (6) `SignUpRateLimitTest` compared two 429 bodies whose retry-after seconds can differ by one on a second boundary; the countdown is now masked. (7) The hermeticity step of CI (no `.env`) reports thousands of warnings by design; only a FAILED line is a failure. (8) The Stage B web specs pin flag-off DOM in `stageBFlagOffPins.json`; re-pin `shared-components-frozen.spec.ts` with a reason when `ChatPanel` or `RelationshipThreadView` change.
- **AH-117 (admin list navigation; Mode A, full loop; CLOSED 2026-11-04, pushed, DEPLOYED 2026-11-06 (reported, details not read); PROD-DATA RISK NONE; admin SPA only, no API, migration, flag or env):** [`admin-list-navigation-review.md`](admin-list-navigation-review.md), [`admin-list-navigation-plan.md`](admin-list-navigation-plan.md). Approvals, KYC queue, All creators, Agencies and Creator app keep page, page size (10, 25, 50, 100; default 25; no "All"), filters and, on Agencies and Creator app, the applied search `q` in the URL query; back from a detail page restores them and the scroll. **Pieces:** `useListQueryState(schema)` in `apps/admin/src/composables/` (S1 `06e8f7b7`; writes with `router.replace` so paging adds no history; two-way re-seed on a `route.query` change; a route-driven re-seed scrolls to the top; codecs `pageParam`, `perPageParam`, `textParam`, `oneOfParamWithFallback`, `exceedsLastPage`); the router `scrollBehavior` (S2 `a9350513`: a saved position waits up to 1200 ms for the page height; a query-only change on the same path returns `false`; otherwise top); then the pages S3 Approvals `95148533`, S4 KYC queue `7de315f4`, S5 All creators `5cb37a81`, S6 Agencies `5d445ba7`, S7 Creator app `7a4e7bab`. **The page pattern:** one `watch([page, perPage, filters…], load)` plus `onMounted(load)`; `onTableUpdate` only sets `page` and `perPage`; a `requestSeq` stale guard; the Q10 clamp sets `totalItems` **before** it moves the page (the table clamps to 1 itself while its length is 0) and refetches once. **Proof:** admin Vitest 65 files, 690 / 690; `vue-tsc`, ESLint, Prettier clean; admin Playwright 2 / 2; the S0 probe (a controlled `page=3` survives the table's mount); Checkpoint A walked on Approvals only; break-reverts 135 listed, 131 caught, 1 caught by another spec, 3 equivalent or duplicate, each explained in the review §6. **Not proved:** the other four pages in a browser, scroll restore beyond Approvals, production, an admin E2E (none exists). **Deploy:** the `PENDING` entry at the top of `deploy-log.md`; walks W1, W2, W3, W4, W6, W7, W9, W10 of the plan §5 after it.
- **AH-117 standing traps:** (1) sign in to the dev admin at `http://127.0.0.1:5174`, not `localhost:5174` (`SANCTUM_STATEFUL_DOMAINS` has the 127.0.0.1 form only; tech-debt AH-117 row 4). (2) Admin Playwright on this machine: `PLAYWRIGHT_BROWSERS_PATH=$HOME/Library/Caches/ms-playwright`, the dev admin Vite on 5174 stopped, and a hand-started `CATALYST_ADMIN_API_PROXY_TARGET=http://127.0.0.1:8001 pnpm dev` if the Playwright-launched Vite refuses connections; restart the dev Vite with the default proxy (8000) afterwards. (3) In a list spec, assert the URL with `await vi.waitFor(() => expect(route.query)…)`: the `router.replace` lands after `flushPromises`. (4) A mutation that cannot fail anything is an equivalent mutation: delete the code, do not pin it (two cases, one duplicate, in AH-117). (5) A `v-data-table-server` clamps its page to 1 while `items-length` is 0: set the total before moving the page. (6) **No push without Pedram's word.**
- **AH-117 open (tech-debt "AH-117 (admin list navigation) — open items", 9 rows):** the cursor and Apply-button lists (Audit log, Impersonation log, Push deliveries); the Erasure queue tab; the missing admin list E2E; the `localhost:5174` stateful-domain dev-setup item; `apps/main`'s one-way seeding gap; user and impersonation search deliberately not in the URL; the unshared draft/applied helper; Playwright observations; the sidebar-click scroll edge **resolved** (P3).
- **AH-116 (agency UX batch; Mode A, full loop; CLOSED 2026-11-02, pushed, DEPLOYED 2026-11-06 (reported, details not read); PROD-DATA RISK NONE; no migration, no flag, no env, no queue change):** [`agency-ux-batch-review.md`](agency-ux-batch-review.md), [`agency-ux-batch-plan.md`](agency-ux-batch-plan.md). **API (additive):** `meta.status_counts` on the agency campaigns list (A1 `0fe5cd6e`); the shared creator filter trait on the pool members list (A2 `6ebc6745`); `GET brands/{brand}` resolves archived brands in the caller's own agency, `withTrashed(['show'])` (A3 `471fe96c`). **Web (`apps/main`):** W3 the disabled roster Followers and Engagement filters removed (`5b3bd02b`); W2 Discover age inputs (`d0472dce`) and the pill-height fix (`b3ba3d0d`); W1 counts on the status tabs, "N campaigns, M active" and dashboard Active campaigns from the list, Payments due card not drawn while null (`d2a51a62`); W4 pool members country and language pills (`1910894d`); W5 creator, campaign and brand names link, archived brands open with an Archived pill (`f866109c`); W6 files strip on the campaign Overview and pinned in the chat, `ChatPanel` untouched (`0d2381c1`); W7 Message beside Accept and Reject on pending rows for creators in `messageable-creators` (`188336e3`). **Proof:** creator walk 142 / 142 at every web commit and the tip; forbidden-path diff empty; Pest 4184 / 0 failed; Playwright main 41 passed (one blank-page timeout in the first run, not repeated) and admin 2; dev DB counts identical before and after; the nine agency pages in a production build 18 / 18 (`tools/walk/prod-pages.mjs`); live-site compare 16 of 20 (the four sign-in stops differ by the `CreatorGuideCta` scoped-style id and the guide PDF href, a build-time env value). **Deploy: API first, then web, two sittings.** CI green on all four jobs at the last code commit `8041b5f0` ([run 41545247122](https://github.com/pedram-kh/Engine/actions/runs/41545247122); Pest 4183 passed + 1 skipped; the docs commit on top changes no code) and at A3 `471fe96c` ([run 41499069553](https://github.com/pedram-kh/Engine/actions/runs/41499069553)).
- **AH-116 standing traps:** (1) Playwright on this machine needs `TEST_HELPERS_TOKEN` exported, the dev stack **down** on 8000, 8001 and 5174, and `catalyst_e2e` created **and migrated by hand first** (the config probes `/up` before `globalSetup` runs `migrate:fresh`, so a fresh database times out); read the dev database counts before and after, restart and health-check the dev stack after. (2) `walk.mjs` cannot run on a production build (dev-entry harness); use `prod-pages.mjs` for agency pages and `prod-compare.mjs` for the creator leg. (3) Full Vitest runs fail 1 to 5 tests at random when the machine is loaded (dev stack up, orphaned `node (vitest)` workers: `pkill -f vitest` first). (4) A Vue `v-btn :to` renders an `<a>`; jsdom does not navigate on click, so assert the `href`, and wait for router work with `vi.waitFor`, not one `flushPromises`. (5) Agency source must not read `display_name` or `avatar_url` (`creator-label-single-reader.spec.ts`): use `core/creators/creatorLabel`. (6) A break-revert that does not fail is a finding about the test, not a pass; two of W5's did not at first. (7) **No push without Pedram's word** (A1 to A3 were pushed early on 2026-11-02; recorded).
- **AH-116 open (tech-debt "AH-116 (agency UX batch) — open items", 12 rows):** `can_message` on the application row (the Message lookup is capped at 1,000 creators); dashboard activity links; the `discover.detail` branch with no caller; weak-locale strings (the nine new keys by the assistant; `hr`, `sk`, `sl` have 108, 117 and 109 `app.json` strings identical to Czech); Discover has no Playwright spec; pool members `per_page` ignored; include-unknown-age; the roster age note; back-to-list on the new links; the Playwright setup traps; one blank-page timeout to watch; a second-boundary flake in `SignUpRateLimitTest` (found by the docs push's CI, not caused by AH-116). **Closed by AH-116:** the archived-brand route; AH-114 rows 4 (roster filters) and, in part, 5 (Active campaigns, Payments due card) and 10 (per-status counts, Discover age).
- **AH-114 (agency app restyle from Figma; Mode: full loop with layer-by-layer review; CLOSED 2026-11-02, pushed, DEPLOYED 2026-11-02 about 08:15 CET from `1bc398e8`; API none, no migration, no flag):** the 24 `layout: 'agency'` routes follow the Figma file `pakeokB5NLH7hN1zCRLpfs`. Two runtime-registered Vuetify themes (`agency-dark`, `agency-light`, from `AgencyLayout` alone), one scoped stylesheet (`modules/agency/theme/agency.css`; spec 1 requires every selector to start with the agency theme classes), the Figma type scale, restyled primitives, `AgencyStatusPill` plus one tone table (ten status unions, 24 locales) replacing every coloured chip, forks of the inbox, thread view, KPI card and bell, five designed routes (Campaigns, Campaign detail, Discover, the two Messages routes) and 19 inferred routes. **The shared surface is frozen by hash**: spec 3 (`shared-tokens-frozen`) and spec 5 (`shared-components-frozen`, 21 creator-shared components plus `CKpiCard`); spec 2 forbids any creator, onboarding or auth file from importing `modules/agency/`; spec 7 forbids an agency theme class in a creator tree. **Proof:** the creator baseline walk (`apps/main/tools/walk/walk.mjs --set creator --compare ../../docs/reviews/ah-114-creator-baseline/baseline.json`) must print `COMPARE OK: 142 targets identical to baseline.json` on every change that touches the front end; the 24-route agency walk (`walk-l4.mjs`) was 96 stops, 0 problems; pins (`pins.mjs --step Sx.y`) measure computed styles in Chromium. Full account: [`agency-restyle-review.md`](agency-restyle-review.md); the plan with every step's note: [`agency-restyle-plan.md`](agency-restyle-plan.md).
- **AH-114 standing traps:** Playwright needs `unset PLAYWRIGHT_BROWSERS_PATH` and an unsandboxed run; the walk takes about 4 minutes; the Read tool caches images by path, so shoot into a fresh folder each time; a Vuetify theme registered without `variables: {}` crashes `app.use(vuetify)`; `v-btn` is `rounded-0` on the web, so a Figma radius needs `!important` inside the agency scope; new code that a creator file imports must not live under `modules/agency/` (put the pure function in the agency tree and import it from agency pages only, as `roundStateTone` does); lint-staged now formats `.mjs`, so do not run prettier over a whole directory of dev tools.
- **AH-114 open (tech-debt "AH-114 (agency restyle from Figma) — open items", 13 rows):** lazy-load `agency.css` (+28,660 bytes raw in the shared creator CSS, inert); the KPI skeleton offset; parallel-load timeouts in `Step2ProfileBasicsPage` and `CreatorProfilePage` specs; roster Followers and Engagement filters (**closed by AH-116 W3**) and the dashboard KPI nulls ("feed or remove"; **Active campaigns fed and the Payments due card hidden by AH-116 W1**, a real `payments_due` still open); Notifications layout, AuthLayout screens and the creator-side Roboto fallback (AH-115); the light logo asset; **the signed-in comparison of the creator site against production was not run** (the public pages were: 16 of 20 stops identical, the 4 sign-in stops differ by one scoped-style id that is the same without AH-114). **Deployed (reported); read the deploy log, not this line, for production's state and for what is "not read".**
- **AH-113 (Mode A, pushed 2026-10-29, not deployed):** "permanently deleted on {date}" became "after {date}" in the sign-in deletion body and banner and in the API deletion mail, 24 locales (es read by hand, the rest machine-consistent); pinned by `i18n-deletion-date-wording.spec.ts` (50 cases; 10 of 10 break-reverts caught). Closes the tech-debt row "AH-105 and AH-111 open items" 2. Mail strings ride the API deploy (language files only). Open: a native read of `et`, `lv`, `sl`, `ga`.
- **AH-105 / AH-111 / AH-112 (pushed 2026-10-29, not deployed; API none):** [`store-prep-inventory.md`](store-prep-inventory.md), [`store-prep-plan.md`](store-prep-plan.md), `docs/store/*`. Code: `TARGETED_DEVICE_FAMILY = 1` and no iPad orientations (build 3 only); `creator.ui.dashboard.native.approved_body` reworded x24 (the web "ships soon" key stays, tech-debt "AH-105 and AH-111 open items" row 1); a "Report a problem" mailto (`Catalyst app report: <kind> <ulid>`) in the two creator threads plus an always-visible "or email {email} — reference: {reference}" line with a copy button (`ReportFallback.vue`, key `app.messaging.reportFallback` x24); a privacy-policy link in the signed-in menus; `StoreScreenshotSeeder` (local and testing only). Rulings that bind: iPhone-only; Business category; en + es listing, English screenshots only; age rating 17+ as intent with an 18+ policy sentence and **no enforcement** (AH-088 D8); `UIBackgroundModes` left out; agency creation is bootstrap-only; the Monday erasure routine starts after the C4 preconditions, no date. **Open:** the policy and support texts disagree with the app in places (table in `docs/store/review-notes.md`); S3 versioning, Postmark retention and the AWS region are unread; the age tier and Apple's current rules are unconfirmed; the full Playwright suite was not run. Never put the demo password in the repo, a ticket or a chat (`<DEMO_EMAIL>`, `<DEMO_PASSWORD>`).
- **AH-109 (Mode B, fixed, pushed, not deployed):** `job-posted.blade.php` called `trans('campaigns.job_posted.ignore')` without the replacement array, so the footer read "on the :agency roster" in all 24 locales. One argument added (`['agency' => $agencyName]`). New test: the rendered footer in **every shipped locale** (read from the `lang` directory), asserted against `trans(…, ['agency' => …], $locale)` and no literal `:agency`; the body test had missed it because the body carries the name. Break-reverted: the old call fails exactly the 24 footer cases; the wrong value (`$appName`) fails the same 24. Pint and PHPStan (no path argument) clean; 88 related Pest cases pass. PROD-DATA RISK: NONE. Rides the API deploy (`queue:restart` already a step); the check is the next job-posted email's footer. Tech-debt row marked fixed. Local note: every Pest test prints "deprecated" here (a PDO constant notice in the local PHP), present before this change.
- **Where AH-103b stands (CLOSED, pushed, not deployed, device walk NOT run):** a tap on `https://platform.catalyst-growth.com/creator/…` opens the app. Pure policy `core/platform/links/appLink.ts` (three outcomes: `route` a real `creator.*` screen; `dashboard` for an in-scope link that cannot be used, a fixed route name, never the raw path; `ignore` for anything out of scope: not HTTPS, another host or look-alike, credentials, a port, a path outside `/creator/` after normalisation; path allow-list and only `focus=messages` kept), the handler `appLinkRouting.ts` (waits for `router.isReady()`, never throws, a newer link supersedes an older, failed push falls back to the dashboard, 3 s duplicate guard), `startAppLinks.ts` (native only; `appUrlOpen` plus `getLaunchUrl()`), one line in `main.ts`. iOS entitlement `applinks:platform.catalyst-growth.com`; Android `autoVerify` filter (`pathPrefix="/creator/"`); `public/.well-known/apple-app-site-association` (appID `LTW9262ZXP.com.catalystgrowth.platform`, `/creator/*`); `public/_headers` (one rule). **No `assetlinks.json`, by ruling, until a real signing fingerprint exists.** Signed-out taps return after sign-in through the existing `redirect=` flow. Rulings R1–R5 and D1–D5 are in the entry (**D2 changed by Pedram: an in-scope unresolvable link opens the dashboard**).
- **Proof (AH-103b):** break-reverts **43 of 43** caught against the final specs. The first pass caught 40; **three survivors were weak specs** (`toMatchObject({query: {}})` matches any object; the duplicate-guard test let the supersede rule hide a missing guard; an escaped rejection failed the run only through vitest's exit code) and are fixed, plus a text pin on the `main.ts` line (removing it failed nothing). Gates: `apps/main` Vitest 251 files / 2952 passed, `vue-tsc`, ESLint (0 errors) and Prettier clean; full local Playwright 38 passed in 10 min (`brands.spec.ts:108` passed this time). **Associated Domains proven on the App ID** by a real-device build: the signed app carries the `associated-domains` entitlement and the provisioning profile grants it; the AASA file and `_headers` are in the bundle and in `dist/`.
- **Not verified (AH-103b):** the device walk W1–W10 ([`universal-links-plan.md`](universal-links-plan.md) §7); Netlify serving the file with the header and no redirect (C1–C7, **run by the colleague during the deploy; the output comes back through Pedram into `deploy-log.md`**); Apple's association and the distribution profile (build 3 from TestFlight); Android App Link verification (never provable before a real signing fingerprint exists; only the handler, by an explicit intent); no Gradle build was run; in-app-browser hand-off. Tech-debt rows: `tech-debt.md` "AH-103b" (Android unverified, the unverified-email edge, the allow-list must follow the route table).
- **Standing traps found (AH-103b):** the developer machine's global gitignore has `_*`, which silently ignores `apps/main/public/_headers` (the repo `.gitignore` now negates it); `import.meta.url` under jsdom is not a `file:` URL (use `resolve(__dirname, …)`); `toMatchObject({ x: {} })` matches any object (use `toEqual` for "nothing else is kept"); a break-revert harness must also read the run's exit code (an unhandled rejection is not a failed assertion); a duplicate-guard test must let the first run finish or the supersede rule hides a missing guard; `createRouter(() => createMemoryHistory())` from `@/core/router` gives the real route table and the real guards for a spec.

- **Where AH-108 stands:** Stage 0 (iOS plugin spike) passed. Stage 1 (backend: opening a thread clears its message notifications; `message_unread_count`; the backlog command `notifications:clear-read-message-notifications --dry-run`) done. Stage 2 (in-app badges, one shared poll, `formatBadgeCount`, refresh after `/read`, `creator.ui.messagesUnreadAria` ×24) done and **Checkpoint A cleared by Pedram** (the single-form aria key approved). **Stage 3 (push badge) done:** `PushMessage.badge ?int`, `PushMessageFactory` sets the recipient's total unread (one COUNT, after the in-app row is written), `FcmPushSender` emits `aps.badge` only when non-null (a real 0 clears; null omits), **no Android `notification_count`**; `isset()` not `!== null` so a message queued by the previous release (no `badge` property) still sends. **Stage 4 (native wiring) done:** `core/platform/badge/iconBadge.ts` (iOS-only gate before the plugin; never throws), `useIconBadge` (written from the bell total, uncapped; on change and forced on every foreground; nothing written until `hasLoaded`), `clearIconBadge()` from `clearUser()` on every session end, `CURRENT_PROJECT_VERSION` 2 → 3. **Stage 5 (docs close) done 2026-10-19:** AH-108 ad-hoc entry, the combined `AH-106 + AH-107 + AH-108 … — PENDING` deploy-log entry (named `queue:restart`, the backlog command's dry-run, report, real-run steps with the counts blank), four tech-debt rows (in_app-muted push not counted, stale-until-open, no Android launcher badge, agency nav Messages badge), the walk file marked PASSED. The walk passed, so 4b stays in and the cut line was not used.
- **Checkpoint B (cleared, walked):** [`unread-indicators-device-walk.md`](unread-indicators-device-walk.md) is now marked **PASSED 1–7 on 2026-10-19** from the Xcode install on an iPhone 16 Pro (build 3, sandbox APNs, local API), **as reported by Pedram**; the item-7 icon number was 124 (120 seeded + 4 real). The dev DB seed (`data->seed = ah108-walk`) was deleted afterwards, the local stack stopped and `.env.native-development` restored to `localhost`. **Still open:** items 1–5 again from TestFlight build 3 (production APNs) and the Android item A. One black screen on the first Xcode Run, not reproduced, cause not found.
- **Proof (Stages 3–4):** Stage 3 break-reverts 10/10 caught (off-by-one count, read rows counted, recipient predicate, unsaved recipient 0 vs null, sender omits `aps.badge`, null sends 0, `isset` → `!== null` caught by the legacy-queue spec, 0 treated as none, Android `notification_count`, badge in the data bag). Stage 4 break-reverts 11/11 caught (gate removed on set and on clear, 99 cap on the icon, no clear on sign-out, clear not suspending late writes, no force on resume, write before first load, shell not wired, message count instead of total, `hasLoaded` true on failure, `enable()` missing). Gates at the final state: `apps/main` Vitest 247 files / 2817 passed, vue-tsc, ESLint, Prettier clean; API: Pint clean, PHPStan clean (see the lesson below), the notification, console and messaging specs pass. Simulator build of the final state succeeded; the built app reports `CFBundleVersion` 3 and carries the `CatalystBadge` plugin. **The full local Playwright suite was run against the final state:** `apps/main` 37 passed, 1 failed (`brands.spec.ts:108`, a 30 s test timeout on a loading skeleton); **that failure is pre-existing locally**: the same test fails 2 of 3 on a clean checkout of `origin/main` `54075f02` (it runs 25–34 s against a 30 s cap on this machine) and passed on one re-run here; `apps/admin` 2 passed. Everything else in the main suite passed, including the new `creator-messages-badge.spec.ts`, `creator-campaign-status.spec.ts` and `creator-shell-mobile.spec.ts`.
- **Not verified:** the production-APNs leg of the icon badge (TestFlight build 3); Android (no badge by design, not run); the walk's "write down what you see" notes (burst lag, foreground behaviour) were not sent back; the black screen's cause. The CI result of the 2026-10-19 push was not read.
- **AH-104c C1 (BUILT 2026-10-22, cleared and pushed 2026-10-25):** the gate in front of an erasure. `ErasureClaimer` stamps `users.erasure_started_at` in one locked transaction after the gate (subject, not held, a request whose grace ended, no refusal); from the claim the creator cannot sign in or cancel and a failed run stays claimed. `DeliveredWorkGuard` (payment-eligible states, incl. `completed_on_approval`) refuses in the claim, dry-run, request and rider. Q5 at the agency end: manual verify and `VerifyPostedContentJob` refuse a pending creator, a cancel re-runs the held-back checks. Impersonation refuses a leaving target. `erasure:run` asks the same gate (`--force-not-requested --operator --reason`). Review [`account-deletion-admin-c1-review.md`](account-deletion-admin-c1-review.md), break-reverts [`account-deletion-admin-c1-break-reverts.md`](account-deletion-admin-c1-break-reverts.md). Next: C2 (hold, queue read side, admin read-through, the device-measured checkbox fix C2-5), C3 (Erase, flag `account_erasure_execute_enabled` off, `database_erasure` connection and a second supervisor program), C4 (the first real erasure; read-back E is Pedram's colleague's, before C4). AH-103d W3 re-runs on TestFlight build 3. Runbook rule: no deploy or `queue:restart` while an erasure is claimed.
- **AH-104c C2 (BUILT 2026-10-25, local, NOT pushed; stopped at the C2 review):** no migration. C2-0 a claimed account is hidden from agencies and the claim revokes every session and token (closes tech-debt Part A item 5). C2-1 the hold (`ErasureHold`, `POST /admin/compliance/erasure-queue/{user}/hold|release`, reason 10 to 1000 in the audit row only, survives a cancel). C2-2 the queue (`ErasureQueue`, six tabs, the Erased tab carries no personal data; Ready and Blocked from a bounded scan of 200). C2-3 the admin page (Compliance, Erasure queue; hold and release dialogs; stuck-state sentences; ×24). C2-4 `is_erased` and `deletion_pending` on five admin payloads, one reader (`creatorLabel`), the "Deletion requested" chip, admin only. C2-5 the delete sheet's checkbox edge, measured in WebKit at the phone's width with the native stylesheet (**not yet on the phone**). Open for a ruling: tech-debt "AH-104c C2-4a" (an admin can connect a leaving creator by hand or by an automation rule). Review [`account-deletion-admin-c2-review.md`](account-deletion-admin-c2-review.md), break-reverts [`account-deletion-admin-c2-break-reverts.md`](account-deletion-admin-c2-break-reverts.md). Next: C3 (Erase, flag `account_erasure_execute_enabled`, `database_erasure` connection, second supervisor program), C4 (the first real erasure; the colleague's read-back E before it). AH-103d W3 re-runs on TestFlight build 3.
- **AH-104c C3 (BUILT 2026-10-25, cleared, WALKED W1 to W8 PASS 2026-10-26 and PUSHED with three follow-up fixes: the Erase click refuses when the audit-log step is unavailable, the account id is shown with a copy button on every row and in the dialog, and the W4 roster note; AH-104c CLOSED):** no migration. The Erase button: `GET .../erasure-queue/{user}/plan` (read-only, 6 a minute), `POST .../{user}/erase` (flag `account_erasure_execute_enabled`, **off**; typed id, digest, reason, a 2FA code verified at the click through `SecondFactorStepUp`; preflight before the code; claim, then the job `afterCommit`; 202; 10 an hour), `RunErasureJob` on connection `database_erasure` / queue `erasure` (1 try, 1 hour, `retry_after` 3700; a refusal or moved digest releases the claim, any other failure keeps it), a **second supervisor program** (`production-queue-worker.md` §2a; local dev needs `queue:work database_erasure --queue=erasure`), run status (waiting, running, incomplete, db_done, stuck after 3900 s) on the queue rows, the admin dialog and polling (×24), C2-4a closed (`creator.unavailable`). Review [`account-deletion-admin-c3-review.md`](account-deletion-admin-c3-review.md), break-reverts [`account-deletion-admin-c3-break-reverts.md`](account-deletion-admin-c3-break-reverts.md). The delete sheet's numbers were read on the phone in W8: 1, 22, 25, 25, as expected. **A claimed creator leaves discovery and new actions but stays on the agency roster, existing threads and assignments until the erasure (by design).** Next: deploy (flag off, the second supervisor program first), then C4 (the first real erasure; the dry-run must be timed on production data first; the colleague's read-back E before it). AH-103d W3 re-runs on TestFlight build 3. Runbook rule: no deploy or `queue:restart` while an erasure is claimed.
- **AH-104d (in-app creator sign-up; BUILT 2026-10-26, local, NOT pushed; stopped at its review [`in-app-signup-review.md`](in-app-signup-review.md); the inventory and plan are pushed as `b85e6183`):** S1-S8. A per-email sign-up limiter (`auth-signup-email`, 5 per hour, 429 only; API reload, no migration); `auth.sign-up` and the pending page are native sheets via `NATIVE_SHEET_ROUTES` (not hero routes); the sign-in sheet's website pointer is replaced by a Create account button (`auth.ui.native.create_account` retired); the pending page has an app-only "I've verified, sign in" button and, with `account_deletion_enabled` on, a Delete link; sign-in prefills from `?email=`; the confirm page has a neutral "return to the app" line; the onboarding wizard has an account menu with Security only (the same flag gates it); the consent line links the **Privacy Policy only** (no Terms page exists; a notice, not recorded; not legally reviewed); 7 new keys × 24 locales and 35 flow keys (36 for `ro`) retranslated in the flaky ten (machine-authored, unreviewed; `ga` and `mt` least certain). Proof: 69 break-reverts, none uncaught; Pest 18 passed / 0 failed (exit 0), Vitest 3310 passed, Pint, PHPStan, vue-tsc ×2, ESLint, Prettier, `verify-locale` ×24 all clean. **Playwright (2026-10-26): new spec 3/3, main 40/41 (the known cold-start 2FA flake), admin 2/2. Not verified: the device walk W1-W14 (Pedram's); the Capacitor external link (W3); the sheet's CSS cascade.** `vitest --coverage` is red on files this chunk did not touch (tech-debt). **AH-105 note:** sign-up collects what web sign-up already collected (no new data category); the consent line is the only in-app privacy link so far. Next: Pedram's review, then the feat + docs commit pair and the push; build-3 checklist lines are in `deploy-log.md`.
- **Open next:** (1) **AH-104b-del** (request flow and Security page, web AND native): inventory accepted and Q1-Q11 ruled 2026-10-21; plan cleared (C1-C9) ([`account-deletion-request-plan.md`](account-deletion-request-plan.md)). **Part A is pushed (CI green); Part B is built locally and awaits Pedram's review** ([`account-deletion-request-b-review.md`](account-deletion-request-b-review.md); not pushed; the device walk W1-W12 and the en/es copy pass are his). Ruled 2026-10-21, to build in **AH-104c**: `live_verified` / `manually_verified` refuse erasure (engine guard + request-time refusal), tech-debt "AH-104b-del Part A" item 3. **Local Pest needs `SANCTUM_STATEFUL_DOMAINS='localhost,localhost:5173,127.0.0.1,127.0.0.1:5173,127.0.0.1:5174'`** (the local `.env` omits plain `localhost`, so 78 login-door tests fail without it; CI sets it). **AH-104a is built** (all stages, 4e on the app role; read-backs B-D in; rulings 2026-10-21 in the plan §4.4 and the read-back file); its open items are in `tech-debt.md` ("AH-104a erasure engine", "audit_logs is not append-only in production", "Daily application logs") and its deploy lines in `deploy-log.md`; S3 media versioning is the one unanswered read-back. **AH-103d** (the reinstall marker, full loop, PROD-DATA RISK LOW) is built and waits for the device walk and review, then rides TestFlight build 3 so the one-time tester sign-out coincides with it; **AH-103c** (biometrics) is parked post-launch, rulings in `biometrics-inventory.md`. (2) **AH-105** privacy checklist. (3) Then the **one production deploy**: `queue:restart`, then the backlog command (dry-run, **report the count to Pedram**, real run); the web build carries the AASA file and `_headers`, then the colleague's **C1–C7** (results into the deploy log) and only then **TestFlight build 3** and the AH-103b device walk. The deploy entry is `AH-106 + AH-107 + AH-108 + AH-103b … — PENDING` in `deploy-log.md`. (4) Tech-debt: `tech-debt.md` "AH-108" (four rows), "AH-107", "AH-103b" (three rows), and the job-posted footer ":agency" bug (**fixed, AH-109**, awaiting the API deploy). Unrecorded: the local-only `brands.spec.ts:108` 30 s timeout (pre-existing, fails 2 of 3 on a clean `origin/main` here; it passed in the last full run).
- **AH-103d (built, proof report written, not pushed, not deployed):** `installMarker.ts` (pure policy, 5 s bound, memo, `localStorage` adapter) plus two gates in `useAuthStore` (`bootstrap()` before the token read, `loginWithToken()` before the write; `requireGuest` never bootstraps, which is why there are two) and an eager start in `main.ts`; the token store is deliberately ungated (the sign-out reads the token, a gate would deadlock). Commits `31446982`, `e4a72325`, `4189f57a`. Break-reverts **22/22 caught**, each by a named spec, the harness reading the run's exit code. Full `apps/main` Vitest and the gates are in the review file. **Rulings recorded:** localStorage; no message (tester note); 5 s; gated design; W7 optional; **W0 not run because the walk build replaced the pre-marker install** (so the bug cannot be reproduced on the phone any more; the break-reverts carry that proof instead). Residuals are in `tech-debt.md` under "AH-103d (reinstall marker)" (offline reinstall, eviction, unwritable storage, the late-`logout()` race, the allowlist). Tester note is in the deploy log. **Next: Pedram's device walk W1-W6.**
- **AH-104a Stage 0 findings (Checkpoint 0):** (F1) the `Audited` trait derives `user.deleted`/`creator.deleted` for any Eloquent delete, so the plan's "currently unused, reuse them" premise was wrong: **Q10** (recommend one new case `account.erased`); and the erasure must use the query builder on audited models (a model write would emit audit rows carrying the PII being erased). (F2) three payload keys the map did not name: `creator.admin.field_updated` `metadata.before/after` (old and new creator field values; removed), `creator.approved` `metadata.welcome_message` (removed), `creator.kyc.manually_verified` `metadata.note` (KEEP under D-D, flagged). (F3) agency-side whole-model snapshots are out of S1-S5 and are listed by site in the guard. Corrected counts: 98 audit call sites (not about 149), 133 cases. Rulings Q1-Q9 and read-back A/E are recorded in plan §8.1.
- **Corrected claim:** my Stage 1 close said PHPStan was clean; it was clean for `app/` only. The two Stage 1 spec files carried 14 PHPStan errors that CI would have flagged on push; fixed (`test(notifications): fix phpstan errors…`). Run `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` with no path argument, so `tests/` is included.
- **AH-107 (closed, pushed 2026-10-19 with AH-108):** campaign status shown on the creator side, display only (no server gates; pinned by Pest negatives, SPA specs and E2E). The assignment-status chip clip found in the copy-review screenshots is fixed (`flex: 0 0 auto`, spec, real-Chromium harness, E2E measure). The AH-106 "chip E2E unrun" caveat is **retired** (CI run 39046559682 on the AH-106 tip). Standing items in `tech-debt.md`: FR bottom-tab labels crowd at 390 px (not in scope), the unreviewed mt/ro strings (folded into the AH-001 i18n row with an `rg` signature), "campaign status does not gate creator actions".
- **Rulings still binding on AH-108:** backlog command = production dry-run count **reported to Pedram before the real run**, both counts in the deploy log, a named deploy step right after `queue:restart`; creator layout only, "agency nav Messages badge" logged as a follow-up row; the in_app-muted push-badge gap accepted with a tech-debt row; write in both service methods; provide/inject, not a store; no Android `notification_count`.
- **Process lessons from this stretch:** a stubbed `VMenu` renders the bell's dropdown inline, and an open dropdown reconciles `meta.unread_count` into the poll, so a layout spec must mock the list's `unread_count` too; Vuetify hides a zero badge with `display: none`, not removal (assert `isVisible()`); a break-revert mutation must keep the file valid or it measures a 500, not the guard; `__dirname` is unavailable in Playwright specs (use `process.cwd()`); never commit `docs/reviews/screens/`.

**Previous close (2026-10-17, AH-106):** **AH-106 (pre-tester UI batch, items 1 and 2) — PUSHED, CI green** ([run 39046559682](https://github.com/pedram-kh/Engine/actions/runs/39046559682), tip `54075f02`); **not deployed** (GitHub `main` is not the deploy source; a colleague mirrors GitHub to Bitbucket and deploys from there; a push never deploys). Commits `1c3c7aaf` shell back arrow, `e390581e` clipped Applied chip. Front-end only; **PROD-DATA RISK: NONE**; no migration, no i18n key, no route-table change. Ad-hoc entry AH-106; deploy entry in `deploy-log.md` (now "AH-106 + AH-107 … — PENDING").

- **Batch rulings (Pedram's Q1–Q9, 2026-10-17):** AH-107 = campaign status on the creator side, AH-108 = unread indicators (in-app + icon badge). One production deploy and one TestFlight build 3 at the end. Numbering: AH-104, AH-104b, AH-105 stay reserved.
- **AH-106 specifics:** the shell arrow is withheld on the three detail pages that already have a back control (§5.32 reinterpretation of "every non-tab page", logged in the entry); both route-name lists are pinned to the real route table. The chip fix is `flex: 0 0 auto`; reproduced in real Chromium (before: 23-44 px of label cut; after: 0). The chip's Playwright leg ran green in CI.
- **Process lessons from this chunk:** macOS `sed -i` fails silently on some patterns, so a break-revert can report a false pass; always confirm the mutation applied and that the right spec fails (use Python string replacement). The Playwright browsers in the Cursor sandbox cache are a different set from `~/Library/Caches/ms-playwright`; point `PLAYWRIGHT_BROWSERS_PATH` at the latter for ad-hoc browser scripts.

**Previous close (2026-10-12, latest before AH-106):** **AH-103, deep links (a notification opens the screen it is about) — CLOSED, PUSHED AND DEPLOYED (2026-10-12).** Pushed once, `origin/main` `cb79abfa..47d2efc5` (20 commits), CI **green on all four jobs** ([run 38289855211](https://github.com/pedram-kh/Engine/actions/runs/38289855211); main Vitest 2646 passed in 239 files, main Playwright 35 passed including the new `notification-deep-link.spec.ts` on its first CI run, admin Playwright 2 passed); **deployed the same night with AH-099 … AH-102b, as reported by Pedram (the read-backs are mostly not read; see the deploy log), and `push_notifications_enabled` was armed ON** (read-back not read); live state is `git status`, `origin/main` and `deploy-log.md`, not this sentence. Review: [`deep-links-review.md`](deep-links-review.md) (break-revert record, the device walk W1–W11 on a Samsung and an iPhone, the two findings); plan: [`deep-links-plan.md`](deep-links-plan.md); ad-hoc entry AH-103; deploy entry `AH-103 … — DEPLOYED` in `deploy-log.md`. **No migration; PROD-DATA RISK: LOW.**

- **What it is:** one resolver (`parsePushTapData` → `resolveNotificationDestination`) behind both a push tap and an in-app row click; additive ULID-only **route keys** on the push payload (per-type allowlist in `PushMessageFactory`, shared with the SPA through `packages/api-client/contracts/notification-route-keys.json`; `v` stays `1`); `campaign_ulid` on three in-app bags; `redirect=` through the native session-lapse redirects; `?tab=` and `?focus=messages`; a not-found link back to the list. Anything unplaceable falls back to the notifications list. The AH-102 inventory's "no backend payload migration" statement is reversed (dated correction in `push-notifications-inventory.md`).
- **Open threads (AH-103):**
  - **Deploy of AH-099 → AH-103: DONE 2026-10-12** by Pedram's colleague with his usual procedure plus this release's extras (as reported by Pedram; nothing was read from the server by the assistant). The ten entries are `DEPLOYED` in `deploy-log.md`, with the shared record in the AH-103 entry. Reported passing: the two tables, `push:test --validate-only` "Credential OK", `push:prune-deliveries` in `schedule:list`, `APP_KEY` fingerprint unchanged, creator and admin web login, the two new admin pages; `push_notifications_enabled` armed ON, `post_verified_mail_enabled` OFF, `social_verification_enabled` unchanged. **Not read, so not "passed":** the snapshot's creation time (the reported ID `snapshot-2026-08-19` is dated 2026-08-19, so tonight's migrations may have no restore point), the 12 GRANT read-backs, P7 (no second scheduler), the P6 Task 1 reads (the condition of the Task 1 acceptance), the AH-099 reads (`SANCTUM_STATEFUL_DOMAINS` before the first Android build), and the rest listed there. Checklist kept as the reference for the next deploy: [`docs/runbooks/deploy-ah099-ah103.md`](../runbooks/deploy-ah099-ah103.md).
  - **Done:** Checkpoint A cleared, device walk accepted (both devices), finding 2 fixed and re-walked on the Samsung, pushed, CI green, the dev DB's walk rows cleaned (notifications 55–96 and the walk's messages; the audit log keeps its rows).
  - **Pedram owed at deploy (done 2026-10-12, reported):** `php artisan queue:restart` (a named step, `PushMessageFactory` changed); either deploy order is safe; the native app needs a release for the app side. No flag change, no migration.
  - **TestFlight 1.0.0 (1): VERIFIED ON PRODUCTION 2026-10-13 (~03:03, reported by Pedram).** iOS sign-in live, app 1.0.0, push registered (admin Creator app page); `push_deliveries` 1 row (`message.relationship_received_by_creator`, iOS, Delivered, attempt 1, provider 200, in-app Read); banner shown and the tap opened the right thread. **Closes AH-102 open items 1 (production-APNs proof) and 4 (iPhone re-registration).** `INSERT` grants are proven in practice on both new tables; the formal 12-line GRANT read, a fresh snapshot, `SANCTUM_STATEFUL_DOMAINS` and the cron / second-scheduler read stay **not read**, deferred until the colleague is back. Still open from AH-102: item 2 (token-rotation re-POST, accepted) and item 3 (item 10 on iOS, not reported). Record: `deploy-log.md`, AH-103 entry, "TestFlight 1.0.0 (1) verified on production".
  - **Landed in the code commit just before this note:** the iOS release config (`MARKETING_VERSION` 1.0.0, `ITSAppUsesNonExemptEncryption` NO) and the `apps/api/.env.example` FCM-credential wording fix (laptop key file, not Secrets Manager). **Still open:** `docs/services.md` (~line 129) still carries the Secrets Manager "convention guess" wording\*\*, not yet fixed.
  - **Not done, named follow-ups:** **AH-103b** universal links / Android App Links (Android is blocked on a release keystore / Play App Signing); **AH-103c** biometric-lock interplay; **AH-105** privacy checklist; tech-debt 17 (decide before the first iOS store build); the deferred production read-backs above.
  - **Not verified:** the first CI run after the `ubuntu-latest` → Ubuntu 26 migration (2026-10-19).
  - **Tech-debt opened** (`tech-debt.md`, "AH-103 (deep links)"): the stale unread after a signed-out tap (Q6 stands), finding 2's fixed-with-a-consequence note (one extra idempotent POST per cold start), the P-Q2 thread degradation, `?tab=` not written back, the two camera observations (iOS cause undiagnosed, no crash log), the `ro`/`mt` locale oddities, the two-back-links not-found screen.
- **Standing traps added by this chunk:** a **server-side revoke deletes the device's `user_push_tokens` row** (FK to the PAT) without the device knowing, so never trust a locally stored `registeredAt` across a session boundary; **mutate-and-expect-failure on every spec you add** (a Vue `watch` used outside a component is tested with `ref` + `nextTick`); the local `.env` `SANCTUM_STATEFUL_DOMAINS` breaks login-related Pest tests locally (override it with `"localhost,localhost:5173,127.0.0.1"`; `--parallel` breaks Pest here; CI is unaffected); on a device, a push that arrives while the app is **foregrounded shows no banner**, FCM spawns the process even for a "killed" app (`adb shell am force-stop` blocks FCM; use a swipe-away); a background `&` job dies when a tool call returns; commitlint wants a kebab-case scope (`locales`, not `i18n`) and body lines ≤ 100 chars; **a walk that spans a revoke needs strict ordering** (tap after the revoke, not racing it).

**Previous close (2026-10-12, earlier):** **AH-102b, admin observability for the creator app — CLOSED AND PUSHED (2026-10-12); deployed 2026-10-12 in the AH-099 → AH-103 sitting.** Pushed once, `origin/main` `b21b7b2f..176f46fc` (17 commits, including the type-filter select from eyes-on round 1), CI **green on all four jobs** ([run 38199714770](https://github.com/pedram-kh/Engine/actions/runs/38199714770); admin Playwright 2 passed / 0 flaky, main 34 passed / 0 flaky); **not deployed, no flag armed**; live state is `git status` and `origin/main`, not this sentence. Review: [`admin-observability-review.md`](admin-observability-review.md) (BRB record, gate board,
the Stage 4 Postgres walk, the flake accounting, lessons); plan: [`admin-observability-plan.md`](admin-observability-plan.md); ad-hoc entry
AH-102b; deploy entry `AH-102b … — PENDING` in `deploy-log.md`. **One additive migration** (`push_deliveries`); **PROD-DATA RISK: LOW.**

- **What it is:** every push send attempt is recorded (append-only, 90-day retention, `push:prune-deliveries` daily; the recorder is
  contained so a failed write cannot cause a duplicate push); two read-only admin pages (Operations → Push deliveries, Creators →
  Creator app) over four new `GET` routes; i18n ×24.
- **Open threads (AH-102b):**
  - **Done:** Checkpoint B cleared, eyes-on complete, pushed, CI green; the local scratch database `catalyst_walk` is dropped and the walk stack stopped.
  - **The flake is fixed on evidence but "not settled":** the pushed tip's run was a first-attempt pass for `admin-sign-in.spec.ts:69` (one clean run, not proof); keep watching the tally on `main` (review §6, §10; tech-debt re-close at the "Residual Playwright-retry flakiness" row).
  - **Pedram owes at deploy:** snapshot, `migrate`, `queue:restart`, the `engine_c_user` GRANT on `push_deliveries` and
    `push_deliveries_id_seq` with read-backs, the scheduler read-back, the prune dry-run (expected `would delete 0`). No flag is armed.
  - **Tech-debt opened:** the production 2FA confirm latency (~3.7 s, bcrypt cost 12 against a comment saying 10 — a real
    user-facing finding), the suspected raw-error-key defect on `AuditLogPage`, the `count(*)` footer watch item, no E2E spec for the new
    pages, unreviewed machine translations (Irish and Maltese least certain), the `TalentPoolMembershipTest` single-file trap.
- **AH-105 privacy note:** `push_deliveries` is a **new stored data category** (per-attempt outcome, platform, a capped diagnostic string;
  no token, text, IP or user-agent; 90-day retention). The privacy checklist must list it.
- **Standing traps added by this chunk:** an exported `SANCTUM_STATEFUL_DOMAINS` overrides `.env` and is inherited by `artisan serve`
  (login 500 "no session bound"); a platform admin is forced through 2FA enrollment (`mfa_exempted_at` does not bypass it); a
  mutation that does not turn the suite red is a bug in the mutation; **error-state tests must use the error the client actually
  emits** (review §9); background processes must be started from tool-owned shells; the husky commitlint header/body limits apply.

**Previous close (2026-10-11):** **AH-102, push notifications for the creator app (Android and iOS) — CLOSED.**
Checkpoint A (backend), Checkpoint B (the matrix column, the push module, Android) and Stage 5 (iOS) are all on `origin/main`:
Checkpoint A `4d468406..6e827e40`, then B and the iOS stage `6e827e40..e2501352` (CI at that tip: **green on all four jobs** ([run 38173240196](https://github.com/pedram-kh/Engine/actions/runs/38173240196): main SPA Playwright 34 passed, 0 flaky; admin SPA Playwright 1 flaky, passed on retry, the known `admin-sign-in.spec.ts:69`, tech-debt 16)), plus a docs-only closing
commit. **Pushed; deployed 2026-10-12 (server side), with `push_notifications_enabled` armed ON there (reported):** `IOS_PUSH_ENABLED` is `true` in code only.
**One additive migration (`user_push_tokens`, Checkpoint A).** **PROD-DATA RISK: LOW–MEDIUM** (the `notify()` hot path restructured behind
try/catch, an after-commit job and the OFF flag). Live state is `git status` and `origin/main`, not this sentence. Review (final, §29):
[`push-notifications-review.md`](push-notifications-review.md); walk record:
[`push-notifications-device-walk.md`](push-notifications-device-walk.md); ad-hoc entry AH-102; deploy entries in `deploy-log.md`
(Checkpoint A and B, both PENDING).

- **Proven:** the Android walk (Samsung SM-A515F, real FCM, 11 of 12 items); the real-iPhone spike and iOS walk (iOS 27.0.1, Xcode debug
  install, sandbox APNs, the one uploaded key): token, delivery, neutral localised copy (en, es), tap from background and killed,
  foreground (no banner, bell +1), sign-out, deny path. Playwright is clean in CI at the pushed tip for the main SPA (34 passed, 0 flaky); the admin suite passed on retry after the known `admin-sign-in.spec.ts:69` flake (tech-debt 16, now three CI runs in a row, undiagnosed). Full `apps/main` suite green.
- **Named open items (none blocking the close):** **(1)** the **TestFlight production-APNs proof**, pending the first TestFlight upload,
  required before the first iOS store build; **(2)** the **token-rotation re-POST** (R-8), never forced on a device, accepted by Pedram
  as self-healing (a rotated token that never re-POSTs goes `UNREGISTERED` on the next send and is invalidated); tech-debt 11;
  **(3)** **item 10 on iOS**, no `UNREGISTERED` observed in 6 test sends and 1 real send (likely sandbox-APNs feedback timing, a known
  vendor quirk, **unverified**; the server logic is proven on Android); re-observe on the TestFlight run.
- **Pedram owes:** the first TestFlight upload (and the production-APNs run); the production FCM credential (the service-account file on his laptop, shipped to the env file in one pipe, see the
  deploy runbook's step 7; not Secrets Manager), then `push:test --validate-only`, before arming `push_notifications_enabled` (timed before the first push-capable store build reaches
  users); the deploy of the Checkpoint A/B stack on his schedule (done 2026-10-12, see the deploy log for what was and was not read; the obligations were:
  snapshot, `migrate`, `queue:restart`, the `engine_c_user` GRANT check on `user_push_tokens`, the pre-deploy read, the credential read).
- **Decided, to land later:** **tech-debt 17** (the iOS Keychain sign-in survives a delete and reinstall) is accepted as recorded; the
  decision lands before the first iOS store build, likely with AH-104's deletion work.
- **Standing traps from this chunk:** never run a bare `npx cap sync` (R-7; `cap sync android` / `cap sync ios` only); Gradle needs
  JDK 21; a stale Xcode DerivedData can build an app without Firebase (a 260 KB binary); `SANCTUM_STATEFUL_DOMAINS` with a bare
  `localhost` returns 419 to the Android origin; an exported shell env var overrides `.env`; a real iPhone cannot reach `localhost`
  (use the Mac's LAN address, `NSAllowsLocalNetworking`, and the macOS firewall); `push:test` is read-only and English-only. Never
  commit or print the FCM service-account value. Real behaviour (localisation, throttle, invalidation) needs a real `notify()`.
- **Named follow-ups:** AH-102b (`push_deliveries`), AH-103 (per-type deep links), AH-105 (privacy checklist; the FCM install
  identifier), an Android settings deep-link for the denied state, native review of `lang/*/push.php`, the matrix Push toggle caption
  while the OS blocks push (tech-debt 14), and tech-debt 15 to 17.

**Prior state, for the record — AH-102 Checkpoint B, held for the walk.** **Last updated:** 2026-10-11 · **Through:** AH-102, push notifications for the creator app (Android first), **Checkpoint B
built and gated locally, HELD for Pedram's eyes-on (E1 matrix column + push icon, E2 soft-ask, E3 Android device walk)**.
Checkpoint A (backend, Stages 0–2) is pushed (`4d468406..6e827e40`, CI green, [run 38135748678](https://github.com/pedram-kh/Engine/actions/runs/38135748678)). Checkpoint B is **local, not
pushed**: `1b16a6f6` (A's provenance docs), `f61c0ec1` (C3.1 push column in the matrix, native only), `20942da6` (C3.2 push
strings ×24), `a377cf97` (C4.1 registration, soft-ask, tap, foreground), `6d07b727` (C4.2 Android FCM wiring and the push icon),
`55b4ef21` (a test), `9119b9c4` (google-services.json), `0d51aed9` (iOS wiring, off until the spike), plus the docs commits. **No migration in B. Flag `push_notifications_enabled` is OFF everywhere and stays OFF.**
Review: [`push-notifications-review.md`](push-notifications-review.md) (§14–§18); device walk scaffold:
[`push-notifications-device-walk.md`](push-notifications-device-walk.md).

- **Pedram owes:** the E1/E2/E3 walk and the iOS spike (device-walk doc §4 and §6), with `FCM_PROJECT_ID` and
  `FCM_SERVICE_ACCOUNT_JSON_B64` in his local API `.env`. Firebase ("Catalyst Production"), `google-services.json`,
  `GoogleService-Info.plist`, the APNs key and the Apple account are done.
- **Not proven:** anything on a device; the live FCM error vocabulary; **R-8 (FCM auto-init off, rotation)**; Playwright on
  the Checkpoint B tip (needs the dev stack down). **Never run a bare `npx cap sync`** (R-7), `cap sync android` only. Gradle
  needs JDK 21 (the system default here is 25).
- **Named follow-ups:** AH-102-ios (Apple account), AH-102b (`push_deliveries`), AH-103 (deep links), AH-105 (privacy
  checklist), an Android settings deep-link for the denied state, native review of `lang/*/push.php`.

**Prior state, for the record — AH-101.** **Last updated:** 2026-10-10 · **Through:** AH-101, the notification preference matrix, the post-verified notice
and the third creator-app UI batch. **Built, gated, device-walked and accepted.** Half A (behavioural, API + SPA) is `34d90a4f` + docs `6c32df5d` on `a1a20ead` (the inventory);
Half B (native, SPA-only) is `7d4f3e36` + `811a0356`. **Closed 2026-10-10: Pedram's device walk passed; pushed (tip and CI in the review header); deployed 2026-10-12, no flag armed by it.** **No migration.** **PROD-DATA RISK: LOW** (the new
email guard honours every stored `email=false` row on deploy). Live state is `git status` and `origin/main`,
not this sentence. Review: [`notification-prefs-and-ui-batch-review.md`](notification-prefs-and-ui-batch-review.md).

- **Pedram owes, before deploy:** the production read-back in the review §6 (preference-row counts, and the
  social verification driver). **If `SOCIAL_PROVIDER` is unset, posted content may be mock-"verified" in
  production today** — a standing-board item independent of this chunk. `post_verified_mail_enabled` ships OFF
  and does not arm until the driver is real.
- **Not proven:** Playwright (stop the dev servers on :8000/:5173 to run it). Device behaviour was walked by
  Pedram and accepted.
- **Caveats to carry:** locale switching is lost mid-wizard on native (Q10); no Android boot screen (Q8); no
  "Create an account" button on native (Q7).
- **Named follow-ups:** an agency-side preferences surface (the inviter mails are guarded but have no UI);
  agency success fan-out for the completion notice; a Settings locale row; an Android boot screen; the sign-in
  button and in-app sign-up (AH-104b); a show/hide-password eye and placeholders; the app-wide 4px field
  radius (Vuetify hard-codes it; Figma wants 8px); **AH-102's push** (a column constant plus an enum case).

**Prior state, for the record — AH-100d.** **Last updated:** 2026-10-09 · **Through:** AH-100d, the Creator App arc's Figma fidelity audit and
app-resume state refresh (`apps/main`, `packages/design-tokens`, `packages/ui` optional `kindLabels`
prop; zero `apps/api` / `apps/admin` diff; **no migration**; **no new API surface**; **PROD-DATA RISK:
NONE**; new dependency `@capacitor/app`; 22 new i18n keys ×24 real MT plus a `welcome_back` locale
repair and a repair of ten locales' base `assignments` nav label). **Built, gated, verified by Pedram's third re-walk, closed and pushed** (tip and CI run in the review header). Feat commits `ceae669a`…`766c2d63` on `b214c31f` (AH-100c's pushed tip), the docs
commit, then the **second re-walk batch** (`9ef51fd4`, `f11ad8dc`, `a363bebf`, `88cb4fdd`, `2b8294d5`
and a docs commit): Accept unclipped on both invitation kinds, the blank Messages CTA, Welcome back's
false Master agreement tick, the tab bar matching frame 07 with short labels ×24, and token-derived
native detail pages (invitation, job, assignment; review §10). Live state is `git status` and
`origin/main`, not this sentence.

- **What AH-100d is:** Half 1, a per-frame audit against Figma (review §3): styling-only and
  already-in-the-payload gaps fixed (button radius that `.rounded-0 !important` had been defeating,
  photo row, social cards, portfolio tiles, invitation card, notification rows, Welcome back, review
  Profile-strength card); API-shaped gaps **deferred, named per item**. Half 2, item 8: a Capacitor
  resume listener refetching `/me` and the onboarding bootstrap, and a visible-only poll on the
  under-review page, so approval appears with no logout. Review:
  [`creator-app-fidelity-audit-review.md`](creator-app-fidelity-audit-review.md).
- **Next:** the Creator App arc continues; AH-100d is closed. A device build needs `npx cap sync` for
  the new `@capacitor/app` plugin. The proactive version of item 8 is **AH-102's push**; the web
  page-poll is a named follow-up.
- **Deploy:** web is an `apps/main` SPA rebuild; the app does not deploy. `deploy-log.md` has a PENDING
  entry stacked on AH-100c, AH-100b, AH-100 and AH-099.
- **Standing facts to carry:** the audit was string- and structure-level, not rendered pixels; the two
  native form sheets are still parallel; locale debt beyond `welcome_back` is in tech-debt; under load
  use `vitest --testTimeout=60000`.

**Prior state, for the record — AH-100c.** **Last updated:** 2026-10-09 · **Through:** AH-100c, the eyes-on fixes to the Creator App arc's
chunk 3 (`apps/main`, `packages/design-tokens/native.css`; zero `apps/api` / `apps/admin` diff; **no
migration**; **no new API surface**; **ten new i18n keys ×24, real MT**). **Review closed — approved
(2026-10-09), verified by Pedram's re-walk; pushed on his clearance:** the feat commit `9f4934e9` plus
the docs commit `112e7eb6` on top of `e5beeddc` (AH-100b's closed tip). **CI green at that tip, all
four jobs** — [run `37957556300`](https://github.com/pedram-kh/Engine/actions/runs/37957556300), attempt 2
(attempt 1's Backend job failed on a faker-name flake in an untouched test; detail in the review's
header). One docs-only provenance commit follows. Live state is
`git status` and `origin/main`, not this sentence.

- **What AH-100c is:** Pedram's AH-100b eyes-on found five things. **One cause for three of them:**
  native field text was Figma's 14px and iOS WKWebView auto-zooms any control under 16px on focus (the
  zoom persists across blur and routes and pushes the fixed tab bar out of view). Fixed as **16px
  field text** (a ratified deviation from Figma; labels stay 14px; `maximum-scale=1` rejected on
  accessibility grounds) and pinned by a CSS-parsing spec. Plus the Edit profile **form body** (frame
  13, a parallel native sheet and a coverage spec) and the approved **dashboard** (frame 07: banner,
  Profile-strength card, invitation card with a "New" pill). Review:
  [`creator-app-eyes-on-fixes-review.md`](creator-app-eyes-on-fixes-review.md); its §3 is the deviation
  list (D1–D6) and its §9 the re-walk. AH-100b's review gained a dated post-close addendum.
- **Next:** the arc continues. Pedram's re-walk (including tapping a field and navigating on) passed: no
  zoom, no clipping, tab bar pinned, the dashboard and the Edit profile form body landing. Open
  observation: the 6px vertical scroll was not separately re-measured. Then the arc continues.
- **Deploy:** web is an `apps/main` SPA rebuild only; the app does not deploy. `deploy-log.md` has a
  PENDING entry stacked on AH-100b, AH-100 and AH-099.
- **Standing facts to carry:** the two native form sheets are parallel (tech-debt: unify under one root
  class); the dashboard's reach-100 row is step-level and the "New" pill is keyed on a pending
  invitation, both because the API exposes nothing finer; pre-existing translation defects in the
  flaky-10 and hr/sk/sl are logged in tech-debt, untouched. In zsh, quote `echo '=====X'` (an unquoted
  `=====X` is parsed as command substitution).

**Prior state, for the record — AH-100b.** **Last updated:** 2026-10-08 · **Through:** AH-100b, the Creator App arc's chunk 3 of 8 — the
Figma-faithful page passes, the walkthrough findings and the real app icon (`apps/main`,
`packages/design-tokens/native.css`; zero `apps/api` / `apps/admin` diff; **no migration**; **no new
user-facing string**). **Review closed — approved (2026-10-08); pushed on Pedram's clearance:** the feat commit `6c2b86ec`,
the docs commit `dff7d59c` and a one-test fix `bdf279c1` on top of `60de0811`. **CI green at that tip, all
four jobs** — [run `37716595878`](https://github.com/pedram-kh/Engine/actions/runs/37716595878) (the known
flake pair, one retry each; the first run at `dff7d59c` was red on a clean-checkout bug of mine, detail in
the review's header). One docs-only provenance commit follows. Live state is `git status` and `origin/main`, not this sentence.

- **What AH-100b is:** the remaining Figma frames as **native-only** CSS (`onboardingNative.css`,
  `creatorNative.css`, `NativeCard`), two dialogs turned bottom sheets, a sign-in that shows the hero
  headline, a card and the create-account pointer only, the session-lapse banner on involuntary
  termination only (`/auth/logout` exempt), and a real icon and dark splash reproducible through
  `pnpm --filter @catalyst/main assets:generate`. Review:
  [`creator-app-figma-passes-review.md`](creator-app-figma-passes-review.md); its §3 is the deviation
  list for Pedram's per-item ruling and its §9 the rebuild steps.
- **Next:** Pedram's eyes-on (`build:native:dev` → `cap sync` → relaunch both platforms) and the §3
  rulings. **The CSS has not been looked at in a simulator.** CI at the tip closes it (§5.41).
- **Deploy:** web is an `apps/main` rebuild only; the app does not deploy. `deploy-log.md` has a
  PENDING entry stacked on AH-100 and AH-099.
- **Standing facts to carry:** in-app sign-up is AH-104d (formerly AH-104b), gated on AH-104a-c. `sharp` is on the
  pnpm build-script allowlist. After `assets:generate`, `git checkout -- android/app/src/main/AndroidManifest.xml`.
  Playwright needs `TEST_HELPERS_TOKEN` exported and `PLAYWRIGHT_BROWSERS_PATH=$HOME/Library/Caches/ms-playwright`
  (the agent sandbox's own cache has no browsers); stop the dev API first.

**Prior state, for the record — AH-100.** **Last updated:** 2026-10-06 · **Through:** AH-100, the Creator App arc's chunk 2 of 7 — the app
client, the Capacitor wrap and the native theme (`apps/main`, `packages/api-client`,
`packages/design-tokens`; zero `apps/api` / `apps/admin` diff; **no migration**). **Review closed —
approved (2026-10-07), and pushed on Pedram's clearance:** the feat commit `75ce384d` plus the
docs commit `cf69f97b` on top of `d1ab5820`. **CI green at that tip, all four jobs** —
[run `37561535504`](https://github.com/pedram-kh/Engine/actions/runs/37561535504) (the known
pre-existing flake pair, one retry each; detail in the review's header). One docs-only provenance
commit follows it. Live push state
is `origin/main`, not this sentence — re-derive it with
`git rev-list --left-right --count origin/main...HEAD`.

- **What AH-100 is:** the main SPA wrapped as the Catalyst creator app (`com.catalystgrowth.platform`,
  Capacitor 8.5.2, iOS + Android inside `apps/main`). It signs in through AH-099's `POST /auth/token`
  with a bearer token kept in the Keychain or Keystore, and renders a Figma-derived dark theme, bottom
  tabs and an availability agenda. **The web renders byte-identically**, pinned four ways. Review:
  [`creator-app-client-shell-review.md`](creator-app-client-shell-review.md); its §9 is the
  simulator/device walkthrough.
- **Deploy:** web is an `apps/main` rebuild only. The app does not deploy. A production app build
  waits on AH-099's PENDING deploy. Both entries are in [`deploy-log.md`](../runbooks/deploy-log.md).
- **Next:** Pedram's simulator/device walkthrough (review §9). Then **AH-100b** (the
  designed-page Figma passes, split off at Q4), and the arc continues (AH-101+).
- **Local dev for the app needs:** JDK 21 for Android Gradle, and in the local `apps/api/.env`
  `FRONTEND_EXTRA_ORIGINS=capacitor://localhost,https://localhost` with the bare `localhost` dropped
  from `SANCTUM_STATEFUL_DOMAINS` (review §9).

**Prior state, for the record — AH-099.** **Through:** AH-099, the Creator App arc's chunk 1 of 7 — bearer-token
auth, backend (`apps/api` only; zero SPA / api-client diff; **no migration**). **Review closed —
approved, and pushed on Pedram's clearance (2026-10-06):** the feat commit `e665e9ce` plus the
docs commit `78a1fe23` on top of `07445c39` (the Creator App inventory). **CI green at that
tip, all four jobs** — [run `37402539475`](https://github.com/pedram-kh/Engine/actions/runs/37402539475)
(two pre-existing flaky retries, identical to the pre-change baseline; detail in the review's
header). One docs-only provenance commit follows it. Live push state is `origin/main`, not this sentence — re-derive
it with `git rev-list --left-right --count origin/main...HEAD`.

- **What AH-099 is:** `POST /api/v1/auth/token` (the existing gate graph, token minted at the end),
  the dedicated bearer-only `creator_app` guard mounted as `auth:web,creator_app` on 13 mounts
  (73 routes), revocation at logout / password reset / the single suspend site, a global 90-day
  expiry, and a use-time guard that refuses non-Creator and suspended users. Review:
  [`creator-app-token-auth-review.md`](creator-app-token-auth-review.md).
- **Deploy obligation (deploys DARK — nothing calls it until AH-100):** PHP-FPM reload; env
  `FRONTEND_EXTRA_ORIGINS=capacitor://localhost,https://localhost`; read-back that production
  `SANCTUM_STATEFUL_DOMAINS` has **no bare `localhost`** (the Android-only 419 trap). The PENDING
  entry is in [`deploy-log.md`](../runbooks/deploy-log.md). **Pushed ≠ deployed — do not infer
  either from the other.**
- **Closed:** the chunk is closed (CI green at the pushed tip, §5.41). Two local Playwright specs
  (`2fa-enrollment-and-sign-in` main, `admin-mandatory-mfa-enrollment` admin) fail at the
  recovery-codes step on one developer machine **and on a pristine `HEAD`**, but **passed on CI**;
  the review's §5 has the disposition. The `BCRYPT_ROUNDS` explanation stayed an unconfirmed
  hypothesis.
- **Next in the arc:** AH-100 (the app client — this chunk's first caller); device table, push and the rest follow per the inventory. Chunk 1 of 7 is this one.

**Prior state, for the record — AH-098 (deployed).** **Last updated:** 2026-09-06 · **Through:**
AH-098, the master agreement section on the creator profile. **Nothing was held.** `origin/main`
tip was `9b7d6deb`.

**Deploy state: production is current through `9b7d6deb` — level with `origin/main`, nothing
undeployed, no open items.**

- **AH-098 is DEPLOYED** (2026-09-04) — deployed tip `9b7d6deb`, operator Pedram. Code-only per
  this entry's own shape: zero `apps/api` diff, no migration, no PHP-FPM reload, no worker
  restart, no snapshot — `apps/main` (SPA-only) rebuild. Smoke: `/up` 200; a click-through-accepted
  creator's profile shows the collapsed "Master agreement" section with the accepted date, and
  expanding it scrolls the full text inside the height-bounded panel — **confirmed by Pedram on
  production.** The sibling check (a never-accepted creator sees no section at all) was **not run
  this deploy** — recorded honestly in `deploy-log.md` rather than assumed from the first check's
  pass. See [`deploy-log.md`](../runbooks/deploy-log.md)'s AH-098 entry.

**Prior state, for the record — AH-098 (pre-deploy).** **Last updated:** 2026-09-04 · at that point
AH-098's one commit was prepared with push held per Pedram's own kickoff instruction; zero
`apps/api` / `packages/api-client` diff, no migration — pure `apps/main` frontend + 24-locale i18n
docs. `origin/main` tip was `7b8401fe` until the push landed (it since has, at `9b7d6deb`, per the
current top block above).

**Prior state, for the record — AH-097.** **Last updated:** 2026-09-02 · **Through:** AH-097,
campaign description on the creator assignment detail. `origin/main` tip at that close was
`28547822`. CI green at both pushed tips per §5.41
([run `33510200711`](https://github.com/pedram-kh/Engine/actions/runs/33510200711) for the AH-097
feature commit `7abd52c4`; [run `33511250955`](https://github.com/pedram-kh/Engine/actions/runs/33511250955)
for the deploy-log-rider commit `28547822`).

> **AH-097 is DEPLOYED** (2026-09-01) — smoke confirmed by Pedram on production: the "About this
> campaign" block renders on a described campaign's assignment detail and is absent on an
> undescribed one. Deployed runtime code is `7abd52c4` (the on-box `git rev-parse HEAD` was not
> itself recorded, but the pull-target reasoning holds regardless — `origin/main`'s tip at deploy
> time was `28547822`, and the two commits above `7abd52c4` in that range are docs-only). No
> migration (verified — none pending at deploy), PHP-FPM reloaded, `apps/main` (the only SPA this
> entry touches) rebuilt, no worker restart needed. See
> [`deploy-log.md`](../runbooks/deploy-log.md)'s AH-097 entry.
>
> **The AH-086 → AH-096 entry's last open item is now CLOSED, with evidence.** The graduated-floor
> score-distribution check Pedram ran on the box (2026-09-01): `≥99: 1` · `95–98.99: 131` ·
> `78–82: 30`, across 1,295 creator rows. **Verdict: AH-089's graduated floor confirmed in
> production** — the 131-strong 95–99 bucket is the previously-complete cohort now sitting at
> ≈97, missing only DOB (exactly the graduated outcome; under the superseded all-or-nothing floor
> that bucket would be empty with those ~130 creators instead piled into 78–82, the cliff
> signature). The 30 in 78–82 reads as ordinary mid-distribution creators genuinely missing
> multiple fields, not the cliff. One creator has already self-healed into `≥99` by adding a
> birthday. See [`deploy-log.md`](../runbooks/deploy-log.md)'s `2026-08-31 · AH-086 → AH-096` entry,
> post-deploy verification item 10, for the full write-up.
>
> **Feature flags — four registered, all OFF, none armed:**
>
> - `platform_automations_enabled` (new in this range, AH-090) — **OFF, NOT armed by this deploy.**
>   Arming is a separate, deliberate operator act (create the rules, read them back, THEN flip the
>   flag; ritual in `feature-flags.md`).
> - `job_posted_notifications_enabled`, `application_notifications_enabled`,
>   `missing_creator_mails_enabled` (the three pre-existing mail flags — live since the 2026-07-31
>   Jobs Board arc and the 2026-08-19 AH-083 close respectively) — **per their last known state: OFF,
>   not armed.** This range touches none of the three; not independently re-verified this session.
>
> **Two flag-independent behaviour changes to EXISTING paths are now live in production, no flag
> gates either:**
>
> 1. **DOB is now required on profile save (AH-088).** An existing creator's next profile SAVE is
>    blocked until they enter a birthday (pending/rejected hard-block, approved soft-warn). Self-heals
>    per creator the moment they fill it in.
> 2. **Suspended-agency direct-connect now refused (AH-090).** An admin direct-connecting a creator
>    to a suspended agency gets `422 connection.agency_suspended` — a removed capability, not an
>    added one.

**Prior state, for the record — AH-096.** **Last updated:** 2026-09-01 · **Through:** AH-096, the
roster age-filter fix + class sweep. `origin/main` tip at that close was `6d4994e3`.

> **Honest gap, named rather than silently caught up on:** **AH-093 → AH-096 landed without their
> own Part 2 refresh** — the same class of miss this file already recorded twice below (AH-085 →
> AH-090, and AH-079 → AH-082). `adhoc-changes-log.md` is and was the whole time the authoritative
> record for all four; that refresh was the first to reflect them here. One line each: **AH-093**
> (campaign duration hidden on two creator-facing Jobs Board renders, render-only, zero `apps/api`
> diff). **AH-094** (i18n used-keys-resolve coverage tripwire, both SPAs — pure-test, zero runtime
> diff). **AH-095** (invite-acceptance creates the account for stranger invitees — full loop, D1–D6,
> new `create-account` route + Form Request + service method + collision-race guard + dedicated
> audit case; see `invite-acceptance-creates-account-review.md`). **AH-096** (`roster.api.ts` was
> silently dropping `age_min`/`age_max` from the query string — fixed, plus a class sweep of every
> list wrapper in both SPAs and a new structural architecture test pinning the class).

> **Deploy state at that close:** Pedram confirmed the deploy carrying `6f5351de` → `0eb3a7da` ran
> on 2026-08-31/09-01, closing out the **five** stacked `PENDING` entries in `deploy-log.md`
> (AH-086 + b + AH-087, AH-088 + AH-089, AH-090, AH-091, AH-092) into one merged `DEPLOYED` entry
> (**AH-086 → AH-096**) — the five migrations, the `creators:recompute-completeness` ritual output
> (1295 recomputed, idempotency proven), and every field's actual value (several genuinely **not
> recorded**, per Pedram's own instruction, rather than guessed) are in that entry. **One
> post-deploy check was still open at that point:** the graduated-floor score distribution — now
> CLOSED, with evidence, per the current top block above.

**Prior state, for the record — AH-092.** **Last updated:** 2026-08-27 · **Through:** AH-092,
Campaign attachments from the Files library (chunk B — link, visibility, creator read). Push was
HELD on the two-commit pair at that close per Pedram's explicit instruction; both since pushed and
CI-confirmed (see the deploy-state note above).

> **📝 AH-092 — CAMPAIGN ATTACHMENTS FROM THE FILES LIBRARY, CHUNK B: LINK, VISIBILITY, CREATOR
> READ.** Full loop — read-only inventory (`campaign-attachments-inventory.md`) → kickoff (D1–D6) →
> plan-pause (`campaign-attachments-plan.md`, Q1–Q3) → all rulings, Pedram, direct → build (S1–S9,
> each green) → five break-revert proofs → this docs pass. Agencies can now link an AH-091
> Files-library document to a campaign via a new `campaign_attachments` join table (`campaign_id`
> CASCADE, `agency_file_id` RESTRICT, `visible_to_creators` boolean default `false`, no ulid, no
> soft-deletes) and a new campaign-detail **Attachments** tab (attach picker, visibility toggle,
> hard-delete detach). Creators read visible attachments through ONE shared scope
> (`CampaignAttachment::scopeCreatorVisible()`: flag ON AND a live file) composed independently at
> TWO doors — assignment-detail and Jobs Board job-detail — never on the board's card list or in an
> apply response. AH-091's `hasAttachments()` stub becomes a real query, so the library delete
> route's 409 guard is reachable for the first time.
>
> **Three things to know before touching it.**
>
> 1. **This session's own docs pass caught and fixed a real defect the plan-pause had UNDER-stated,
>    not merely documented it.** The plan assumed the attach/soft-delete race's worst case was a
>    harmless display inconsistency on the agency's OWN attachment list. A model-layer probe against
>    a real database proved the CREATOR side correctly invisible in that state, but disproved the
>    milder agency-side claim: `CampaignAttachmentController::index()` would have 500'd on a null
>    file dereference. Fixed in this same session — `index()` now filters dangling rows — with a
>    dedicated regression test, and `tech-debt.md`'s AH-092 entry carries the corrected framing.
>    Read `campaign-attachments-review.md` §1 before assuming any of this chunk's own debt
>    characterizations are the last word without re-checking them against the shipped code.
> 2. **The card resource's byte-identity is structural, not conventional.** `attachments` is added
>    only inside `CreatorJobDetailResource::toArray()`, never inside the shared
>    `CreatorJobCardResource::cardAttributes()` block both the card and detail resources extend — a
>    future edit that moves it into the shared block WILL leak attachments onto Jobs Board cards and
>    the flat assignments list, and break-revert proof #3 (the review's §3) is the pin that would
>    catch it.
> 3. **The two creator read doors are independently gated, never one gate feeding two renders.**
>    `CreatorCampaignAttachmentResource` itself enforces neither door — cases 3 (unlisted campaign)
>    and 5 (severed roster relation) in `CreatorCampaignAttachmentReadPathTest.php` each prove one
>    door dies while the OTHER survives, using the same attachment row.
>
> **Gate board (2026-08-27).** Backend Pest **2890 tests, 0 failures** (11048 assertions), including
> 38 net-new AH-092 tests across four new files plus a three-verb `AuditActionEnumTest` catalogue
> extension; PHPStan **0 errors**; Pint **passed**. `apps/main` Vitest **173 files / 1701 tests, all
> passing**, including 19 net-new tests across three new spec files; `vue-tsc` clean; ESLint 0 new
> errors; Prettier clean. **Five break-reverts, all restored, clean diff verified:** the not-visible
> exact-keyset guard, the 409 seam, the card resource's structural byte-identity, the picker's
> `?for=select` convention, and one locale's i18n parity key. **Playwright ran locally this session**
> (Docker/Postgres reachable) — this chunk's own new E2E leg
> (`creator-jobs-board.spec.ts`'s attachment render-only case) passed, both in the full board and
> isolated. Three OTHER, pre-existing failures surfaced across both apps' full boards
> (`2fa-enrollment-and-sign-in.spec.ts` main, `admin-mandatory-mfa-enrollment.spec.ts` +
> `admin-sign-in.spec.ts` admin) — all TOTP-timing assertions, all confirmed unrelated (zero files
> touched by this chunk anywhere near 2FA/MFA/auth in either app), two of the three main-app failures
> (`creator-detail.spec.ts`, `talent-pools.spec.ts`) also confirmed as pure full-board flakiness
> (pass alone). Named honestly in the review rather than silently waved through — see
> [`campaign-attachments-review.md`](campaign-attachments-review.md) §4.
>
> **Deploy obligation: layered onto the still-held AH-091 range, not a fresh one.** A THIRD additive
> migration stacked on AH-090/091's (`CREATE TABLE campaign_attachments`, ships empty); no new flag,
> no new disk/bucket (reuses AH-091's `media` disk under the file's own existing key); PHP-FPM reload
> required, queue-worker restart NOT required for this chunk specifically (the restart still owed
> from the AH-088/089 range in the stack is unaffected). See the `deploy-log.md` 2026-08-27 AH-092
> entry, stacked above the AH-091 one.
>
> **Deliberately not built:** a multi-file bulk-attach endpoint (D6 — multi-select UI, one `POST`
> per file); attachments on Jobs Board cards, the flat assignments list, or apply responses (D6,
> structurally enforced); ordering/reorder UI; a new bucket or storage prefix; the E2E
> download-click leg (Q3 — found infeasible in this environment, `MEDIA_DISK_DRIVER=local` forces
> every signed URL to `null`, extending rather than duplicating the AH-091 debt line).

**Prior state, for the record — AH-091.** **Last updated:** 2026-08-27 · **Through:** AH-091, the
Agency Files library (chunk A — upload, list, delete). Push was HELD on the two-commit pair
(`706a0b6e` feat + its docs commit) at that close per Pedram's explicit instruction.

> **Honest gap, named rather than silently caught up on:** **AH-085 → AH-090 landed without their
> own Part 2 refresh** — the same class of miss this file already recorded once for AH-079 → AH-082
> below. `adhoc-changes-log.md` was and is the whole-time authoritative record for all six
> (AH-085 brand-picker completeness fix, AH-086 agency sign-in component unification, AH-087 agency
> member 2FA drill-in controls, AH-088/089 creator DOB→age + graduated floor scoring, AH-090
> platform automations). This refresh is the first to reflect AH-091 here; it does not attempt to
> retroactively backfill the five sessions before it — re-derive their detail from the log itself,
> not from a guess written into this file after the fact.

> **📝 AH-091 — AGENCY FILES LIBRARY, CHUNK A: UPLOAD, LIST, DELETE.** Full loop — read-only
> inventory (`agency-files-inventory.md`) → kickoff (D1–D7) → plan-pause (`agency-files-plan.md`)
> → all rulings, Pedram, direct → build (seven sub-steps, each green) → six break-revert proofs →
> this docs pass. A standalone, per-agency S3-backed document library reachable from a new
> left-menu **"Files"** entry — deliberately not "Drive": no folders, no sharing, no preview. Any
> agency member can upload (images + PDF/Office/text/CSV, ≤25 MB, no video) and list
> (server-paginated); admin + manager can delete (object-first hard delete of the S3 object,
> synchronous, before the row soft-deletes). No campaign linkage, no creator visibility — that is
> chunk B, and this chunk ships a `hasAttachments()` guard seam (vacuously false today) so chunk B
> adds a query rather than a redesign.
>
> **Three things to know before touching it.**
>
> 1. **This is the sixth presigned-upload surface, and the MIME allowlist finally has ONE source
>    of truth.** `AttachmentMimeTypes` extracts the previously-triplicated 14-entry array
>    (`MessageAttachmentUploadService`, `RelationshipMessageAttachmentUploadService`,
>    `AssignmentOfferAttachmentUploadService` all imported it byte-identically, their own test
>    suites unchanged and green) and adds `NON_VIDEO` for this chunk's own "documents, not media"
>    subset. The three-call presign/complete FLOW itself is still hand-duplicated per surface —
>    that base-class consolidation is named debt, not this chunk's job (`tech-debt.md`'s AH-091
>    entry, item 4).
> 2. **Signed downloads here force `Content-Disposition: attachment` — the SECOND such precedent
>    in the codebase, not the first.** The inventory originally claimed no disposition override
>    existed anywhere; `PortfolioItemPresenter` already had one, and the inventory file itself now
>    carries a correction rather than a silent edit. The other five upload-adjacent signed-read
>    call sites (six, counting the corrected AV-debt tally) still don't — named debt, not fixed
>    here.
> 3. **A cross-tenant `{file}` 404s, never 403** — `AgencyFileController` checks
>    `$file->agency_id === $agency->id` explicitly before the policy even runs, so existence is
>    never leaked. Pinned by a dedicated test and a break-revert proof.
>
> **Gate board (2026-08-27).** Backend Pest **2852 tests, 0 failures** (10903 assertions); PHPStan
> **0 errors**; Pint **passed**. `apps/main` Vitest **170 files / 1673 tests, all passing**;
> `vue-tsc` clean; ESLint 0 new errors; Prettier clean. **Six break-reverts, all restored, clean
> diff verified:** the tenancy 404 guard, the D4 disposition header, the object-first delete
> ordering (both the service-level throw and the HTTP-level row-visibility), the allowlist's
> byte-identity pin, the video-subtraction rejection, and one locale's i18n parity key. **No
> Playwright run this session** — this sandbox has neither a reachable Postgres nor a working
> Docker daemon, so the full board (which the build intended to re-run, to confirm the new nav item
> doesn't regress anything) could not be executed locally. Named as a gap, not silently skipped:
> `tech-debt.md`'s AH-091 entry (item 3) records it, and CI runs the full board on push — that run
> is this chunk's actual verification, cited once Pedram triggers the push.
>
> **Deploy obligation: layered onto the still-held AH-090 range, not a fresh one.** A SECOND
> additive migration stacked on AH-090's (`CREATE TABLE agency_files`, ships empty); no new flag,
> no new disk/bucket (reuses `media` under a new prefix); PHP-FPM reload required, queue-worker
> restart NOT required (this chunk dispatches no queued job). See the `deploy-log.md` 2026-08-27
> AH-091 entry, stacked above the AH-090 one.
>
> **Deliberately not built:** any per-agency quota (byte or count — priced and rejected at plan
> time, `tech-debt.md` item 2); a Playwright spec for the surface itself (item 3); the shared
> three-call presigned-flow base class (item 4); AV/magic-byte scanning (inherited platform-wide
> gap, now named as the sixth affected surface rather than a fresh one).

**Prior state, for the record — AH-083.** **Last updated:** 2026-08-19 · **Through:** AH-083, the
missing creator emails chunk (invite ① + debounced message ⑧). **Nothing is held.** Since the AH-082 docs commit's close, `origin/main` moved
by four commits, pushed together: the read-only inventory (`db6ec03d`), the kickoff + plan-pause
(`691dabce`), the feature build (`7b86bf90`), and this refresh's own docs commit at the tip (a commit
cannot record its own hash — `git rev-parse --short origin/main` is the authority, re-derive it, do
not carry this session's numbers forward). CI green at the pushed tip, cited by run URL per §5.41,
closes the chunk.

**Deploy state: production is now current through this tip — nothing is undeployed.** Pedram
confirmed on 2026-08-19 that the deploy carrying `6cdf0a5` → `54f59948` ran successfully, closing
out the two stacked `PENDING` entries in `deploy-log.md` into one merged `DEPLOYED` entry
(**AH-067 → AH-083**) — see [`deploy-log.md`](../runbooks/deploy-log.md)'s `2026-08-19` entry for
the full range, the two migrations, and every field's actual value (several genuinely **not
recorded**, per Pedram's own instruction, rather than guessed). **Three feature flags now sit
registered, OFF, and not armed** in production: `job_posted_notifications_enabled` and
`application_notifications_enabled` (live since the 2026-07-31 Jobs Board arc; arming both is
Pedram's own separate, deliberate ritual) and `missing_creator_mails_enabled` (new in this range,
AH-083). Arming any of the three is a later, distinct act from this deploy — this file does not
restate deploy state beyond this pointer, per the standing convention below.

> **Honest gap, named rather than silently caught up on:** **AH-079 → AH-082 landed in a prior
> session without their own Part 2 refresh** — the same class of miss as "AH-068 shipped without a
> deploy-log entry" recorded further down this file. `adhoc-changes-log.md` is and was the whole
> time the authoritative record for all four; this refresh is the first to reflect them here.
> One line each: **AH-079** (Admin All-Creators filters — application status, KYC state, Connected;
> no migration). **AH-080** (Creator Profile everywhere — one dialog, four mount contexts). **AH-081**
> (minimal rich text: links + bold/italic + breaks in briefs and descriptions — the
> `useRichBriefRenderer.ts`/`RichBrief.vue` sanitizer pipeline; no migration). **AH-082** (insert-link
> button + cap raise on top of AH-081; `campaigns.description` 5000→10000; no migration). **Zero
> deploy obligation across all four** — no migration, no flag, no mail-copy change in any of them; the
> `deploy-log.md` PENDING entry's posture was unaffected until AH-083 (below).

> **📝 AH-083 — THE MISSING CREATOR EMAILS: INVITE (①) + DEBOUNCED MESSAGE (⑧).** Full loop —
> read-only inventory → kickoff (D1–D6) → plan-pause (`missing-creator-mails-plan.md`, C1–C10, two
> proposals, Q1–Q10) → all ten rulings, Pedram, direct → build S1–S8, each green → this docs pass.
> Two flag-gated (default OFF, one new Pennant flag `missing_creator_mails_enabled`) mail legs closing
> two of the nine creator-email gaps the inventory found. **① Invite email** — one new match arm +
> private method on `SendAssignmentNotifications`, **zero touch** to `CampaignInvitationService` or
> the state machine (both already dispatch the consumed event — the chunk's biggest simplification,
> C2). Fires on **all three** paths landing an assignment on `invited` (fresh invite, the AH-035
> re-offer after decline, and the agency's re-offer answering the creator's own counter — Q4),
> dual-emits (in-app unconditional, mail flag-gated), moves `assignment.invited` into the frontend's
> `LIVE_TYPES`. **⑧ Debounced message email** — one context-discriminated mailable (`NewMessageMail`,
> `campaign`|`relationship`) queued through one shared checkpoint,
> `DebouncedMessageMailer` — email on first unread, re-armed 30 minutes after the thread's last
> emailed notification to that recipient, at most one email per `(thread, recipient)` per 30 minutes,
> via an atomic `firstOrCreate` + conditional `UPDATE` pair. Called from exactly the two
> "agency→creator" tails of `SendMessageNotifications`/`RelationshipMessageNotifications` — never
> their fan-out branches — making "creators only" (D4) a property of placement, not a role check.
>
> **Three things to know before touching it.**
>
> 1. **The relationship-thread email link uses the AGENCY's ulid, never the thread's own ulid (C5).**
>    The creator-side route is keyed by `:agencyUlid`; a naive "reuse the thread's own ulid for both
>    branches" helper (the pattern every other mailable uses) would silently 404 every
>    relationship-thread email. Pinned by two DEDICATED assertions, not a shared "contains a ulid"
>    check — `NewMessageMailTest.php`.
> 2. **The debounce flag gates the WHOLE `DebouncedMessageMailer::maybeSend()` method, including the
>    debounce table read/write — not just the mail queue call.** While the flag is off, the table is
>    NEVER touched, so the first message after a later flag-flip reads correctly as "first unread" and
>    emails immediately rather than the table having silently ticked in the background the whole time.
>    Break-reverted TWICE, at both the service level (S6) and the real HTTP dispatch-path level (S8) —
>    both times bypassing the check reds every debounce test.
> 3. **Sprint 11's D-8 ("no immediate per-message email; the digest IS the email path") is explicitly
>    reversed here, by product decision, and both docblocks that carried the old claim
>    (`MessageDigestService`, `UnreadMessagesDigestMail`) are corrected in the same commit (C8)** rather
>    than left stating something now false. The digest and the debounced email are deliberately NOT
>    cross-suppressed (Q6, considered and declined) — a creator opted into both may see the same
>    unread thread reported twice in quick succession; a named, accepted cosmetic duplication.
>
> **Gate board (2026-08-19).** Backend Pest **2605 passed, 1 skipped** (9733 assertions), including
> six new test files (`InviteReceivedMailTest` 19, `InviteEmailNotificationTest` 9,
> `DebouncedMessageMailerTest` 7, `MessageEmailDebounceModelTest` 5, `MessageEmailDebounceDispatchTest`
> 11, `NewMessageMailTest` 23 — 74 tests / 342 assertions net-new); PHPStan **0 errors** (932 files);
> Pint **passed**; `apps/main` Vitest **1625 passed / 166 files**; `vue-tsc` clean; ESLint **0 errors**
> (2 pre-existing unrelated `v-html` warnings). **Five break-reverts, all restored**: the 30-minute
> comparison inverted (S6); the flag bypassed at the service level (S6) and again at the dispatch
> level (S8, the "×2" the kickoff asked for); the shared mailer call removed from ONE dispatch path
> only, reding exactly that path's four §5.34 cases while the other path's stayed green (S8). No new
> Playwright leg — no existing spec reaches the invite-accept flow's email content or the messaging
> debounce window (the inventory's own I6 finding), so the existing E2E board is the bar. Full detail:
> [`missing-creator-mails-review.md`](missing-creator-mails-review.md).
>
> **Deploy obligation: layered onto the still-held AH-068/069 range, not a fresh one.** A SECOND
> additive migration (`create_message_email_debounces_table`); the already-owed queue-worker restart
> is reaffirmed (now also covering two new mailables + `lang/*/campaigns.php` and `lang/*/messages.php`
> keys ×24 each); one new flag registered but **not armed** by this deploy. See the
> `deploy-log.md` 2026-08-19 update note on the AH-068/069 entry.
>
> **Deliberately not built:** per-type email preference reads (D5, deferred to AH-084 — the
> `tech-debt.md` AH-056 entry now carries this chunk's own pointer); the agency-side direction of ⑧
> (D4); any cap/`--dry-run` command (D6 — neither emission is fan-out-shaped); a fix for
> `CampaignAssignmentController::store()`'s transaction-ordering residual (Q9, named not fixed,
> ratified — the jobs-board-c3 queue-then-stamp precedent cited).

**Prior state, for the record — AH-078.** **Last updated:** 2026-08-18 · **Through:** AH-078, an
eight-item eyes-on fix batch built directly on Pedram's live walkthrough of Draft Workflow v2
(Mode B — no kickoff, no per-item review file; each item confirmed before it was built). **Nothing
was held at that close.** Since the AH-070 follow-through's close (`7d826dea`), `origin/main` moved
by eighteen commits: the sixteen AH-071 → AH-078 build/spec commits (`5e61795a` … `3ef5d8ec`, all
`apps/main`-only — see `adhoc-changes-log.md` for the eight per-entry commit mappings), the
post-review AH-074 regression pin (`c1f0add6`), and the docs commit at the tip carrying the
inventory, all eight AH entries, this refresh, and the `deploy-log.md` update (a commit cannot
record its own hash).

> **📝 AH-071 → AH-078 — EYES-ON FIX BATCH ON DRAFT WORKFLOW V2 (plus drive-by messaging/pool/copy
> fixes Pedram caught in the same walkthrough).** Full detail, themes, and evidence in
> [`draft-v2-eyeson-batch-inventory.md`](draft-v2-eyeson-batch-inventory.md); each of the eight themes
> also has its own `### AH-NNN` entry in `adhoc-changes-log.md`. Headline facts, not a restatement:
>
> 1. **Zero `apps/api` diff across all eight items** — no migration, no route, no resource shape, no
>    gate, no flag. This alone clears five of the eight closed-chunk pinned surfaces (Q1, Q3, the
>    refuse-flip, the render filter, the round-numbering templates), since all five live exclusively in
>    backend code. **D5's containing files** (`DraftsTab.vue`, `ReviewDraftDrawer.vue`,
>    `CreatorAssignmentDetailPage.vue`) were touched by AH-071/072 — styling and a dead-chip removal
>    only — but D5's own mechanism (`roundState()`/`roundStateKey()` in `draftRounds.ts`) and its
>    pinned tests (`NotificationCenter.spec.ts`, `templates.spec.ts`) are byte-identical, verified by
>    diff. Zero stop-gates were hit; one near-miss (a raw `rgba()` literal) was self-caught by the
>    existing `no-hard-coded-colors.spec.ts` in the same commit it appeared in.
> 2. **Six of the eight items surfaced a real bug, and every one traces cleanly.** Three
>    (`5e61795a`'s double status chip, the AH-013 messaging-header staleness, the two stale
>    counter-offer copy strings) are **older than AH-068/069** — either made newly _visible_ by
>    AH-068's own readable round text, or left behind by an unrelated July sprint chunk with no
>    independent review file to addend. **None is a gap in AH-068's or AH-069's own closed review.**
>    The messaging-header fix (AH-077, `e30bb4c9`) is verified as a real pin, not a decorative one:
>    reverted to the pre-fix code, 2 of its 4 new tests fail.
> 3. **One post-review addition: a regression guard for the resurrected-copy class.** AH-074's two
>    stale-copy fixes shipped without a test asserting the literal new sentence — closed with a
>    targeted `i18n-locale-parity.spec.ts` test asserting the en values of the two fixed keys don't
>    match `/counter/i` (not a blanket word ban — `app.campaigns.reinvite.body` legitimately still
>    describes a real counter-offer). Verified as a real pin the same way: reverted, fails; restored,
>    passes.
> 4. **The batch's real boundary was "whatever Pedram looked at," not "Draft Workflow v2."** AH-077
>    (messaging header + bubble dates, AH-013's surface) and AH-074/AH-075 (stale copy, pool avatars,
>    both from an unrelated July sprint chunk) are logged as independent single-item entries rather
>    than pretended sub-chunks of the Draft Workflow v2 epic, per the inventory's own naming of this.
> 5. **The kickoff's "28 specs" figure, resolved rather than carried forward wrong.** It was `apps/main`'s
>    own test count all along, matching the AH-059-era convention ("27 tests… `apps/main` is X tests
>    across Y files") — confirmed by this close-out's own full run: **`apps/main` is 28 tests across 19
>    files; with `apps/admin`'s 2 tests across 2 files, the combined suite is 30 tests across 21
>    files.** Use the combined figure ("30 tests / 21 files") going forward; "28 specs" alone means
>    main only.
>
> **Batch gate board (2026-08-18).** `apps/main` Vitest — full suite green (per the prior AH-070-era
> board; unchanged file/test totals beyond this batch's own new specs, re-verified green at this tip);
> `npx vue-tsc --noEmit` clean; ESLint 0 errors (2 pre-existing unrelated `v-html` warnings); Prettier
> clean on `src`/`tests`. **Full Playwright, dev stack brought down first, both projects, dev stack
> restarted and health-checked after:** `apps/main` **28/28** (all green, first pass, no flake this
> run); `apps/admin` **2/2 effective** (one red, `admin-mandatory-mfa-enrollment.spec.ts`'s D7
> deep-link case — the same documented cold-start-flake class as the historical
> `2fa-enrollment-and-sign-in` flake: green on an isolated re-run, local `retries: 0` where CI has 2).
> AH-072's claimed E2E exposure (the `hand-off-at-approval-lifecycle.spec.ts` OFF-lifecycle leg
> traversing the refactored review UI) is now **confirmed live**, not just by selector grep. Dev stack
> restarted after, health-checked 200 on `:5173`, `:5174` and `:8000/up`. **E2E DB isolation held**: dev
> `catalyst` unchanged at 44 users / 2 agencies / 39 creators / 11 campaigns before and after, while
> `catalyst_e2e` ran its own fresh `migrate:fresh`. Backend gates not re-run — zero `apps/api` diff this
> session (§5 of the inventory).
>
> **Deploy obligation: none of its own.** Stacks on top of the AH-068/069 `PENDING` deploy-log entry
> without changing its posture — still migrate-only + mandatory snapshot + queue-worker restart; see
> the 2026-08-18 update note at the top of that entry. AH-074's two changed strings are SPA-rendered
> i18n values (`apps/main/src/core/i18n/locales`), not `lang/*.php` mail templates, so they carry no
> _additional_ queue-worker-restart trigger of their own.

**Prior state, for the record — AH-070 (and its same-day follow-through).** Since the AH-069 close
(`1ff678ec`), `origin/main` moved by nine commits: the AH-070 pair
(`f771a7cf` — the `phpunit.xml` + CI fix for the missing AWS region; the docs commit logging it),
`a9050e44` citing AH-070's CI run, then the follow-through — the hermetic-suite CI step (`66d1fa18`),
the §5.41 CI-green-at-push standing rule (`a7900152`), a citation commit (`e9a41917`) whose own CI run
turned up **red** on an unrelated pre-existing flake, the fix for that flake (`e08ab2b7` — a wrong
"once-only" assertion on `listed_at` corrected to match documented behavior; no production code
touched), and two closing docs commits recording the catch and citing the actual final green tip. This
is itself the first worked example of §5.41: the rule caught a real red run at a pushed tip on the
same day it was written, and the chunk was not called closed until the fix's own run was verified
green. `git rev-parse --short HEAD` and `git rev-parse --short origin/main` are the authority for
where the two tips sit — re-derive them, do not carry this session's numbers forward.
**Deployment is [`deploy-log.md`](../runbooks/deploy-log.md)'s fact, not this file's** — AH-067,
AH-068, AH-069 and AH-070 are **all un-deployed** (AH-070 and its follow-through are CI/process only
and carry no deploy obligation of their own); AH-069's entry is the one that covers the migration +
worker-restart stack.

> **⛔ NEW STANDING RULE, established at AH-070's follow-through — A PUSH IS NOT COMPLETE UNTIL CI IS
> GREEN AT THE PUSHED TIP, CITED BY RUN URL.** `PROJECT-WORKFLOW.md` §5.41 and the matching line in
> `WORKING-PROCESS.md` §8. The local gate board is pre-push evidence; CI is the post-push
> confirmation on a separate environment — **not redundant**, because AH-068 and AH-069 both shipped
> with a green local board while CI had been red for days (AH-070's own finding). A red CI at the
> pushed tip reopens the chunk, full stop, even when the failure looks unrelated to the diff. Also
> landed: the hermetic-suite CI step (`Prove hermeticity — Pest with NO apps/api/.env present`) that
> tech-debt had marked as item 2 — it runs the real Pest suite in the one window before checkout's
> gitignored `.env` could exist, with a defensive guard that fails loud if that ever stops holding.

> **⛔ NEW STANDING RULE, established at AH-069's close — MIGRATIONS MODIFY SCHEMA ONLY.** No data
> writes in a migration file, **ever**: no backfills, no default-flips on existing rows, no seeding of
> business data, however narrow or well-guarded. **There is no exception clause** — the previous
> "narrowly-scoped backfill" allowance is **removed**. Every data change ships as a separate guarded,
> idempotent, `--dry-run`-able artisan command, run deliberately after `migrate` per the deploy
> runbook's step 4, with its dry-run counts read first and both runs named in the `deploy-log.md`
> entry. The reasoning is AH-069's, generalised: the danger was never the boolean write, it was the
> **unattended window** — a migration fires automatically alongside the code deploy with no dry-run and
> no operator reading counts. **AH-041**'s in-migration board backfill was the allowance's last use and
> is **grandfathered, not precedent** — it stays in the repo, it is not citable as a pattern, do not
> copy it. Amended in `PROJECT-WORKFLOW.md` §5.40, `WORKING-PROCESS.md` §5, the deploy runbook's
> migrate step, and `08-DATABASE-EVOLUTION.md` — whose Expand→Migrate→Contract examples are unchanged
> in sequencing but now read explicitly as **commands**, since that doc's "Deploy 2 (queued
> migration): backfill" would otherwise have contradicted the rule outright.

> **📝 AH-069 — DRAFT WORKFLOW v2, CHUNK B: the optional posting flow.** Ask (B), and with it
> **Draft Workflow v2 is complete**. A per-campaign toggle, `campaigns.creator_posts_content`,
> surfaced as **"Deliverables are posted by creators"** on the create form and the Settings tab. When
> it is OFF, approving a draft chains `completeOnApproval()` in the **same transaction** and lands the
> assignment on a new **17th** terminal state, `completed_on_approval`; the board stops rendering the
> Posted column; the creator gets a completion banner instead of a post form; `posting_due_at` is
> never stamped and the overdue scan never flags it. When it is ON — every campaign that exists
> today — **nothing changes**.
>
> **Four things to know before touching it.**
>
> 1. **The two-layer default is deliberate, and looks like a bug if you find only one half.** The DB
>    column defaults **`true`** (the safety floor: any path that does not name the field — a direct
>    API POST, a factory, a seeder — gets today's lifecycle). The create form pre-sets **`false`** and
>    always sends it explicitly (the product decision). They never conflict, because the form always
>    names it. Both halves are pinned in `CampaignPostingToggleTest.php`; do not "fix" either to match
>    the other.
> 2. **`completed_on_approval` is terminal and nothing in the application can leave it.** `cancel()`
>    refuses a terminal state and `markPosted()` only accepts `approved`. That is why the backfill
>    command the kickoff specified was **deleted** rather than written: with a `false` default plus a
>    command, every campaign reads OFF for the length of the window, and one approval landing in it
>    drives a live assignment somewhere it can never come back from.
> 3. **The Posted column is hidden by a RENDER filter and no row is ever deleted.** `BoardResource`
>    omits posting-only columns for OFF campaigns; the column row, its automations and every card
>    survive in the database, and row counts are asserted before and after. The filter identifies the
>    column by the **audit verbs its automations target**, not by its name, so renaming the column
>    does not break it. Flipping a campaign to OFF while cards sit in Posted is **refused with a 422**
>    naming the creators — the alternative would have been stranding a card on a column the board no
>    longer draws.
> 4. **The completion banner is a third branch and must never claim verification.** There is no post
>    and no verification, so widening `isVerified` would have made the UI lie. A copy assertion exists
>    for exactly this, and a break-revert confirms it bites.
>
> **Sprint 10 inherits one thing in writing:** `completed_on_approval` is payment-eligible, so a
> payable assignment on this campaign type may have **no `campaign_posted_content` row at all**. Both
> `tech-debt.md` and the Sprint-10 block in `20-PHASE-1-SPEC.md` carry the pointer.
>
> **Deploy obligation:** **migrate only, no command**, snapshot mandatory (`down()` drops the column
> and discards every campaign's posture), and the **queue-worker restart** applies — a new mailable
> plus mail copy in all 24 locales.
>
> **The E2E limit:** the toggle-OFF lifecycle now has a full Playwright leg through the real Settings
> switch. The **posting path** — approve → post → verify — remains the named pre-existing gap it was
> before this chunk.

**Prior state, for the record — AH-068.** The push on 2026-08-16 moved
`origin/main` from **`ea9d686`** (the AH-067 docs commit) by **five** commits: `ba89907` (the Draft
Workflow v2 read-only inventory) and `f9cc280` (the chunk-A plan), both held since the read pass and
the plan-pause; the **AH-068 pair** `36fa454` (the code) and `0af4f1f` (the docs — the review file, the
AH-068 log entry, two new `tech-debt.md` entries and this block); and the **close commit at the tip**
flipping [`draft-rounds-review.md`](draft-rounds-review.md) to **Closed — approved** and writing this
refresh (a commit cannot record its own hash). At that close nothing was held and the two tips were
equal at `45ee2e7f`, which is where `origin/main` still sits.
AH-068 shipped **without a deploy-log entry** — the gap is closed retroactively by AH-069's entry,
which carries both chunks' obligations.

> **📝 AH-068 — DRAFT WORKFLOW v2, CHUNK A: numbered visible draft rounds.** Ask (A) of a two-ask
> client request, inventoried in
> [`draft-workflow-v2-inventory.md`](draft-workflow-v2-inventory.md). The domain already kept every
> round — one `campaign_drafts` row per submission at `version = max + 1`, closed in place by its own
> feedback — so this is a **presentation and vocabulary chunk**, not a storage one. What shipped:
> **"Draft {n}" in five status-bearing forms** on five surfaces through one shared helper
> (`apps/main/src/modules/campaigns/draftRounds.ts`); the **creator's history rows** finally
> rendering the feedback and `reviewed_at` that were already on the wire; and the **round in the
> cycle's four in-app notifications and two mails**, read off the event context the domain already
> emits. **No migration, no route, no resource shape, no gate, no enum case, no flag, no api-client
> type**, and thirteen behaviour-bearing paths proven zero-diff by command output.
>
> **Three things to know before touching it.**
>
> 1. **The round must never become a `{version}` placeholder in a notification body template.** Every
>    `notifications` row already in production was written without a `version`, and `bodyText()`
>    spreads a row's stored `data` bag as named params — a body placeholder puts a hole in every
>    historical row. The round renders as its **own** element, only when present.
>    `NotificationCenter.spec.ts` pins a pre-AH-068-shape fixture rendering **byte-identically**, and
>    `templates.spec.ts` pins that no round-bearing template interpolates `{version}`. Both are the
>    guard; do not "tidy" either away.
> 2. **The five round-state keys are five composites with an `{n}` param — not a label concatenated
>    with a status.** Hungarian ships `{n}. vázlat — ellenőrzésre vár`: the number precedes the noun
>    and takes an ordinal period. Concatenating in the template would hard-code English constituent
>    order into 24 locales and would make the placeholder-parity gate's `{n}` check meaningless.
> 3. **The creator/agency i18n namespace split stays split.** D2 asked for "one vocabulary" and it was
>    reinterpreted per §5.32 as _what users read_, not _key topology_ — Sprint 9 Chunk 2 moved the
>    agency drawer off the creator namespace to fix a real test-harness key-miss. Same reason
>    `notifications.center.round` is its own leaf rather than a read of
>    `app.campaigns.review.draftRound`.
>
> **Deploy obligation:** mail copy changed in all 24 `lang/*/campaigns.php`, so the **queue-worker
> restart** applies. Nothing else — no one-shot, no backfill, no flag to arm.
>
> **Chunk B shipped as AH-069**, the block above. The inventory's §0.2 finding — that there was no
> `Completed` assignment state, so "auto-advance to completion" had no target — was answered by
> adding one: `completed_on_approval`, the 17th case.

**Prior state, for the record — the AH-060 → AH-064 batch.** The push on 2026-07-31 moved
`origin/main` from **`94088e3`** (the AH-059 arc-close commit) by **eleven** commits: the eight
**AH-060…AH-064** build commits (`8081435`, `877e81b`, `ee8a917`, `ceb15f0`, `6d970a8`, `f62529e`,
`6ddad53`, `ebcc50a`), the two **close-out fixes** (`2153e9e` — Meta blocked in every E2E run;
`63f1d8d` — the `--auth-glow-gradient` contract pinned), and the **docs commit at the tip** carrying
the five AH entries, the two new `tech-debt.md` entries, the batch inventory and this refresh (a commit
cannot record its own hash). At that close, `origin/main` and `HEAD` were the same commit and nothing
was held.
**Whether it is deployed is [`deploy-log.md`](../runbooks/deploy-log.md)'s fact, not this file's** —
at the time of that entry, its top line was the 2026-07-31 deploy of this whole range, `PENDING`.

**Bridging the gap this block never covered — AH-065 → AH-067 (2026-08-11), all pushed.** Three
entries landed between the batch above and AH-068 without their own refresh here, and they are in
[`adhoc-changes-log.md`](adhoc-changes-log.md) rather than this file: **AH-065** (agency-side
`CreatorPolicy` stops gating on `users.type` — membership is the only authority), **AH-066** (the
campaign-invite and talent-pool pickers search the roster server-side; a 176-creator agency had 76
creators unreachable), and **AH-067** (`composer install`'s `post-install-cmd` was rotating the
production `APP_KEY` on every deploy — the incident is in
[`deploy-log.md`](../runbooks/deploy-log.md)'s 2026-08-11 entry, the fix and its pin in AH-067).
`origin/main` sits at AH-067's docs commit `ea9d686`.

> **🎨 A DIRECT-ITERATION UI BATCH — AH-060 → AH-064 (the AH-007 pattern, five themes).** Built from
> Pedram's eyes-on, each item confirmed before it was written. **AH-060** puts accept/decline on the
> creator's assignment **detail** page (the one screen with all the information was the one screen
> that could not answer). **AH-061** adds a Review hand-off from the board card drawer's
> `draft_submitted` row — a navigation hand-off, not a write, on an ability and an i18n key that
> already existed. **AH-062** is one CSS declaration per board column so tall stacks **scroll**
> instead of squashing; it is **eyes-on-only by necessity** (see below). **AH-063** is the rebrand
> landing's marketing tail — creator-guide CTA, marketing footer, the interactive monogram, 12 i18n
> keys × 24 locales, three design tokens. **AH-064** loads the **Meta Pixel**, on `/sign-in` alone.
> **Zero `apps/api/**` diff across the whole batch\*\* — no migration, no route, no resource shape, no
> gate, no policy, no middleware. It consumes existing endpoints only.

> **⚠ THE THREE THINGS TO KNOW BEFORE TOUCHING THIS BATCH.**
>
> 1. **The Meta Pixel's mount point is a security boundary, not a preference.** It lives in
>    `SignInPage`'s `onMounted` and **must not** move to `index.html` or `AuthLayout`. The pixel
>    reports the full document location, and `/auth/reset-password`, `/auth/verify-email` and
>    `/auth/accept-invite` each carry a **single-use credential in the query string** — the normal
>    installation would send reset and invite tokens to Meta. `SignInPage.spec.ts` pins it with the
>    reason in the test. Advanced Matching is disabled **before** `init` (after `init` it is silently
>    a no-op, and the harvested field would be the login form's email). **It fires with no consent
>    gate and the pixel ID is hardcoded — both are Pedram's recorded decisions**, taken with the
>    §2.1/§2.7 consent conflict and the UK PECR exposure on the table; `tech-debt.md` carries them,
>    resolve-by Sprint 14 alongside the CMP. SRI is **unachievable** here (Meta serves a mutable
>    `fbevents.js`), so CSP enforcement will need an explicit allowance plus a documented exemption.
> 2. **`--auth-glow-gradient` changed MEANING, and it is now pinned.** It used to bake its strength
>    into the stops; it is now **full-strength** and every consumer dims it with `opacity: 0.3`
>    (the footer's radial bloom needs the undimmed gradient to mask). A consumer that forgets renders
>    the aurora **~5× too bright** with every other gate green. `auth-glow-token-contract.spec.ts`
>    pins both halves and **discovers consumers by scanning both SPAs**, so a fourth is covered when
>    it is written. This fan-out was checked at close-out rather than flagged at build time — the
>    process note is in AH-063: **a shared token whose meaning changes is a fan-out event and belongs
>    in a flag.**
> 3. **No E2E run may talk to Meta.** An auto-applied fixture (`playwright/fixtures/test.ts`, in
>    **both** suites) aborts `connect.facebook.net` and `facebook.com/tr`, and asserts after each test
>    body that nothing finished against them. **Specs must import `test` from that fixture, never from
>    `@playwright/test`** — the package hands back an unblocked context and Meta calls resume silently
>    with the suite green. `e2e-third-party-blocked.spec.ts` pins the import path for every spec in
>    both suites. The app code is deliberately untouched by the block: it lives in the harness, so
>    production ships exactly what a reviewer reads in `metaPixel.ts`.

> **AH-062 is eyes-on-verified only, and that is a deliberate, recorded limit — not an oversight.**
> The claim is a **layout** fact (do flex children shrink or scroll), and **jsdom has no layout
> engine**: it computes no box sizes, so a Vitest assertion would pass identically before and after
> the fix. The bug survived because `.board-card` sets `overflow: hidden`, so squashed cards were
> **clipped silently** rather than overflowing visibly — there was no ragged layout to notice. If it
> ever regresses, the fix is a **real-browser Playwright assertion on rendered geometry** (the AH-057
> precedent, which is exactly how a viewport-dependent layout bug was caught while 24/24 stayed
> green) — not a hunt for the unit test that was never possible.

**Batch gate board (2026-07-31).** `apps/main` Vitest **1444 / 150 files**; `apps/admin` **449 / 53**;
`packages/api-client` **204 / 9**; both typechecks clean; ESLint **0 errors** (2 warnings, the
pre-existing onboarding `v-html` pair); locale parity green across all 24 locales with the 12 new keys
**value-audited** in the flaky 10; **full Playwright, dev stack down, both suites** — `apps/main`
**27/27 effective** (one red, `2fa-enrollment-and-sign-in`, the documented cold-start flake: green on
isolated re-run, and local `retries: 0` where CI has 2) and `apps/admin` **2/2**, with **zero requests
to Meta across the entire run**, verified in both directions (a throwaway spec confirmed
`fbevents.js` is **attempted and aborted**, so the green is a working block and not an absent pixel).
Dev stack restarted after, health-checked 200 on `:5173`, `:5174` and `:8000`/`up`. **The E2E DB
isolation held** — dev `catalyst` intact (14 users, 2 agencies, 9 creators, 8 campaigns) while
`catalyst_e2e` sits freshly migrated at 0 users. **No Pest / PHPStan / Pint: there is no PHP in the
range.**

**Prior state, for the record — the AH-059 close.** The push on 2026-07-29 moved
`origin/main` from `5cc382c` (the AH-058 close) by **thirteen commits**: the eleven **AH-059** code
commits (`a70c548`, `c27926a`, `b2ca89b`, `bb825a8`, `75076ef`, `ce841e2`, `e2501b3`, `a4897b5`,
`df99cac`, `0c7ea82`, `26a127a`), the docs commit `b1ed331` carrying
[`jobs-board-c5-review.md`](jobs-board-c5-review.md), the AH-059 log entry and the D7 close-out
documents, and the **close commit at the tip** flipping that review to **Closed — approved** and
writing this refresh (a commit cannot record its own hash).
`git rev-parse --short HEAD` and `git rev-parse --short origin/main` are the authority for where the
two tips actually sit — re-derive them, do not carry this session's numbers forward.

> **🏁 THE JOBS BOARD ARC IS COMPLETE (AH-053 → AH-059).** Five chunks, one feature, **one deploy**,
> still held. **AH-059 closes it**: the five eyes-on fixes (the rejected-chip contradiction, the
> mail-flag investigation, the list-page listing toggle, the board's Applications column, the coarse
> lifecycle reflection), the cross-role full-lifecycle Playwright spec owed since chunk 3, and the
> close-out documents. **It adds no migration, no production route, no flag and no notification type**,
> and it has **zero diff** in the Boards module, the migrations, the automation seeds and the whole
> application-mail path. **The arc's deploy procedure is now written down in one place:**
> [`docs/runbooks/production-queue-worker.md` §8.3](../runbooks/production-queue-worker.md) — snapshot,
> the four additive migrations enumerated, the **mandatory** queue-worker restart, no one-shots, smoke.
> **The two mail flags stay OFF at deploy**; arming them is a separate later act with its own ritual
> (§7.4 there, and `feature-flags.md`).

**Prior state, for the record.** The push on 2026-07-28
moved `origin/main` from `d4b2de5` (the AH-057 docs commit) by **thirteen commits**: the two chunk-4
**docs** commits held since plan-pause (`895f28a` inventory, `685991c` plan), the nine **AH-058**
build commits (`0abba72`, `78c2dd8`, `86a44a4`, `5f6486c`, `af0f343`, `d33df9e`, `ef195f8`, `8ff9985`,
`a1c66ab`), the S11 docs commit `9a330d6` carrying
[`jobs-board-c4-review.md`](jobs-board-c4-review.md) and the AH-058 log entry, and the **close commit
at the tip** flipping that review to **Closed — approved** and writing this refresh (a commit cannot
record its own hash).
`git rev-parse --short HEAD` and `git rev-parse --short origin/main` are the authority for those two
numbers, not this sentence; re-derive them rather than carrying this session's forward.

**Baseline (the previous pushed tip):** the AH-057 docs commit. It sits atop the three AH-057 commits
(`fc88347`, `bbafc9c`, `d147baf`), which sit on the AH-056 close commit (`978bce5`), itself atop the
six AH-056 commits (`81df0b5`, `928ccce`, `0cf6275`, `4e527e7`, `d37d43c`, `ddf875c`) and the AH-055
docs commit, all on `aa8d410` (the AH-053/AH-054 close-out). **Nothing is held — AH-055, AH-056 and
AH-057 were all pushed on 2026-07-27** with the review closed and approved. (A commit cannot record
its own hash, so the tip is named descriptively; `git rev-parse --short HEAD` gives it, and
`git rev-parse --short origin/main` gives the pushed tip. Those two are the authority, not this
sentence.)

> **⚠ The Jobs Board arc deploys as ONE unit — chunk 4 of 5 is done, and the deploy stays held.**
> **AH-058 closes the gap chunk 3 left open**: the agency now reads applications on a
> campaign-detail Applications tab and answers them (accept creates a standard invitation the
> applicant can still decline; reject is terminal and no-re-apply), a cancelled or completed campaign
> auto-rejects whatever was still pending, and an accepted creator is carried from the job page to
> the offer waiting for them. **It adds no migration** — chunk 3's `campaign_applications` table is
> the whole storage — and one new flag (below). Chunk 5 is the arc's last.
> AH-056 shipped the creator board, apply, and the job-posted fan-out. Holding the
> deploy to end-of-arc is what let the arc be built incrementally; do not deploy
> AH-053/054/056/058 piecemeal. **AH-057 carries nothing of its own** — it is
> the eyes-on fix pass over AH-056's UI (mobile bottom bar, job detail framing, a campaigns-table
> listing column) with a **zero backend diff**: no migration, no endpoint, no enum, no lang file. It
> inherits AH-056's deploy obligations and adds none.

> **A new Playwright project exists (AH-057).** The suite is now **27 specs across 18 files and two
> projects** (AH-058 added the agency-side `campaign-applications.spec.ts`; **AH-059 added
> `jobs-board-full-lifecycle.spec.ts`, the cross-role spec that walks the whole board loop and, at
> ~30s, the suite's longest**) — 26 desktop `chromium` plus one `mobile` leg on the iPhone 13 profile, scoped to
> `creator-shell-mobile.spec.ts` alone. It runs on the **Chromium engine**, not WebKit: the device
> descriptor's `defaultBrowserType` is `webkit`, and Playwright's WebKit build for macOS 14 is frozen
> and bus-errors on launch on this host. `pnpm test:e2e:install` therefore still fetches chromium
> alone — **do not "fix" it by adding webkit** without first verifying WebKit launches on the host in
> question. Also note spec #20 (failed-login lockout) now carries `test.slow()`: it needs ~27s on a
> quiet host and blows the default 30s budget when the machine is loaded, so a red there is a load
> symptom to re-run in isolation before it is treated as a regression. **Two counts, both real, often
> confused:** `apps/main` is **27 tests across 18 files**; with `apps/admin` the suite is **29 tests
> across 20 files**. "27 specs" in this file has always meant the main test count.
> **A new spec starts by importing `{ expect, test }` from `../fixtures/test`, not from
> `@playwright/test`** (AH-064) — that fixture is what blocks Meta, and an architecture spec fails the
> build if any spec reaches for the package instead. Two other standing traps live in the configs, both
> post-incident and both pinned: the API `webServer` forces `reuseExistingServer: false` and
> `DB_DATABASE` is hard-overridden to `catalyst_e2e`, because `global-setup.ts` runs `migrate:fresh`
> unconditionally and has twice wiped a developer's dev database. **Run the two suites sequentially
> locally** — they share `catalyst_e2e`, so the root `pnpm test:e2e` (which runs them `--parallel`) has
> them `migrate:fresh` the same database concurrently. Also note `TEST_HELPERS_TOKEN` must be exported
> or global-setup fails loudly by design.

> **Prior state, for the record — the AH-053/AH-054 push.** On 2026-07-27 it moved `origin/main`
> `2cb6c11..` with **AH-053 + AH-054** (Jobs Board chunks 1+2 — brand completeness floor, brand logo
> pipeline, campaign listing fields): `b7ea3e1` (AH-054 feat), `2568a96` (AH-053 feat), then the
> shared docs commit at the tip. Review closed and approved:
> `docs/reviews/jobs-board-brand-amends-review.md`. **This is the arc's first migration since AH-041,
> and AH-053 carries a pre-deploy operator read** — both are enumerated in
> [`production-queue-worker.md` §8.3](../runbooks/production-queue-worker.md) and recorded in
> [`deploy-log.md`](../runbooks/deploy-log.md).

> **Correction (2026-07-27).** This block previously named `d1dc3d2` as the `origin/main` tip. It was
> stale by four commits: `f5be920`, `d83c223`, `710292b` and `2cb6c11` had landed on top of it. All
> four are **docs-only** process syncs, so nothing about the code or deploy posture changes — but the
> baseline number was wrong, and the AH-053/AH-054 push is what surfaced it. Same lesson as the
> 2026-07-26 tracking note below, one level up: **re-derive the tip with `git rev-parse`, do not
> carry the previous session's number forward.**

The AH-001→AH-052 range is pushed in full, including
`c6b6cde` (Step 0 — `fix(identity)` 2-SPA dev-cookie fix), `98defa9` (**AH-051** feat) and
`30116da` (**AH-051** docs, the amended close-out; the pre-amend `ce959cc` is no longer reachable).
The final push on 2026-07-26 moved `origin/main` `30116da..d1dc3d2`, carrying the six **AH-051
eyes-on fix** commits — `4af63b2` (admin dialog: 422 copy, picker name, `approved` gate), `046d26c`
(roster "Active" chip, `ended` chip), `530d7d8` and `bdc957b` (admin-connected mail body trims ×24),
`dd65868` (**AH-052** canonical 403 envelope, closed-thread composer, notification registry),
`d381a77` (an `ended` relation could be re-pooled) — plus the addendum/AH-052 docs commit `d1dc3d2`.

### Deploy state — lives in one file, and it is not this one

**➡ [`docs/runbooks/deploy-log.md`](../runbooks/deploy-log.md) is the authoritative record of what
production runs and when.** Read it there; this file deliberately no longer restates it.

> **The convention, which is why the split exists: pushed ≠ deployed.** Deploy state must be
> **read from the server** (`php artisan migrate:status` for schema, `supervisorctl status` /
> `crontab -l` for the worker and scheduler) and then **written down in the deploy log** — never
> inferred from push history. Deploys are **colleague-managed and advance without notice**. This
> was learned the expensive way: everything through AH-050 (`content_companions`) turned out to be
> already live while this file still listed its migrations as pending. Deploy state was carried
> inline here, in parallel with reality, and the copy here went stale — the same failure mode that
> made push state drift until `origin/main` became its single authority.
>
> **So: do not add deploy status, migration state, or per-change deploy obligations to this file.**
> Deploy obligations for a change belong in its AH entry; deploy **procedure** belongs in
> `production-queue-worker.md` §8; what actually shipped belongs in the deploy log.

### Standing production notes (not deploy state — these bind on every future deploy)

1. **⚠ Restart the queue worker on every deploy that changes mail copy.** The long-running worker
   **caches translations in memory** — a `lang/**` copy change will keep sending the OLD body until
   the worker is restarted. Found the hard way while verifying the `530d7d8`/`bdc957b` mail trims:
   the new text did not appear until the dev stack was bounced. This is **not** specific to any one
   change; it applies to every mail-copy change the platform ever ships. Procedure: runbook §4.
2. **⚠ The 403 body shape CHANGED in production on 2026-07-26 (client-visible contract).** AH-052
   makes every `authorize()` denial — all 82 call sites, plus every `abort(403)` — return the
   canonical JSON:API error envelope (`auth.forbidden`) instead of Laravel's default
   `{"message": …}`. Both SPAs consume the envelope via `ApiError.fromEnvelope` and were verified;
   the residual exposure is anything **outside this repo** that pattern-matched the old shape. This
   is live, so it is a thing to check **if 403 handling misbehaves**, not a pre-deploy gate.
3. **⚠ Admin disconnect DELETES pool-membership rows**, so **snapshot-first** stays the standing
   rule for any deploy touching that path (§5.40 makes it the rule for every deploy carrying a
   migration regardless).
4. **No one-shot post-deploy commands are outstanding.** Both historical ones are closed with their
   numbers recorded in the deploy log's 2026-07-26 entry.

**Observed production scale (2026-07-26):** **~279 creators**, per the recompute command's own
count. Useful as the blast-radius denominator when sizing any future data migration or backfill.
Not to be confused with the capacity **targets** in `docs/00-MASTER-ARCHITECTURE.md` (500,000+
registered creators, 200+ concurrent admin users), which are design goals, not current state.

> **AH-042 · Toggle-OFF campaigns flow without contract involvement** (full chunk loop). The
> `requires_per_campaign_contract` toggle is now load-bearing end-to-end: the machine permits a
> contract-less advance regardless of the `per_campaign_contract_enabled` flag (D1); OFF campaigns
> auto-advance `accepted → contracted` on accept (D2); the creator copy consults the toggle (D3); a
> one-shot command remediates stuck rows (D4). Also fixes a pre-existing false-fire (the agency
> proceed-without-contract path announced a non-existent contract acceptance). ON path byte-identical.
> **No new migrations.** Full board green: backend 1841 Pest, main 1177 + admin 425 Vitest, 24/24
> Playwright, typecheck/lint/parity clean. Review: `docs/reviews/contract-toggle-off-flow-review.md`
> (Closed, approved). Adds one post-deploy command (below).

**Prior batch (AH-033→AH-041)** — `ed2e0dc` close-out **docs** commit, sitting atop the
**direct-iteration fix batch** `cc86bb8 … fdbec40` (33 code/spec commits + the Part-A closure commit
`fdbec40`), atop the AH-032 baseline **`7051123`**. Its migration and deploy history — including the
`migrate:status` batch reconstruction that established what was already live — is in
[`deploy-log.md`](../runbooks/deploy-log.md) under "Pre-history".

### Delivered

- **Sprints 0–13 + 3.5 closed** (the full Phase-1 spine: identity/auth, onboarding wizard,
  integrations seams, roster + discovery + pools, campaigns/boards, notifications subsystem, EU
  locale support). Per-chunk decisions in `docs/reviews/sprint-*`.
- **Ad-hoc run AH-001 → AH-052 — all Landed and all pushed** (`origin/main` at `d1dc3d2`; nothing
  held). One line each (detail and decisions in `docs/reviews/adhoc-changes-log.md`):
  - **AH-001** — EU locale support (24 languages) + persistence.
  - **AH-002** — Digest/invite email locale docblock + English-only decision.
  - **AH-003** — Wizard slim + profile-basics polish.
  - **AH-004** — Portfolio overhaul (schema + async image worker + drawer).
  - **AH-005** — Creator contact details (phone/WhatsApp/address), connected-agency-visible.
  - **AH-006** — Finish the Connect→Add rename (step-3 social copy).
  - **AH-007** — Creator platform mobile-responsive pass (the pure-UI-skips-the-loop precedent).
  - **AH-008** — Portfolio link cards — copy-URL button.
  - **AH-009** — Standalone creator Profile-edit page (reuses wizard steps 2 & 3).
  - **AH-010a** — Relationship messaging: backend spine + gate + attachments + notifications.
  - **AH-010b** — Relationship messaging: WhatsApp-shaped inbox + thread (frontend).
  - **AH-011** — Onboarding architecture-test cleanup (two pre-existing reds).
  - **AH-012** — WhatsApp-style new-conversation flow (symmetric picker) + provisioning fix.
  - **AH-013** — Two-pane (WhatsApp Web) messaging + real contact avatars.
  - **AH-014** — Campaign `ChatPanel` parity with relationship chat.
  - **AH-015** — Portfolio inline collapsible drawer + preview download.
  - **AH-016** — Creator mobile Profile-nav bootstrap fix.
  - **AH-017** — Creator assignments mobile card redesign.
  - **AH-018** — Verify-email `:app` placeholder fix (regression pinned in the §5.3 rendering test).
  - **AH-019** — Category taxonomy 16→28 + chip-grid picker with select-all.
  - **AH-020** — Verify-email pending page: `?email=` carry on the unverified bounce.
  - **AH-021** — Review page numbering + account step surfaced.
  - **AH-022** — Full ISO country/language pickers + creator accent field (three-concept locale split).
  - **AH-023** — Surname at sign-up + account-creation details on three surfaces.
  - **AH-024** — Reset-password route moved to match the emailed link.
  - **AH-025** — Production admin bootstrap command (`admin:create`).
  - **AH-026** — Onboarding floor + score reweight + wizard % display: region joins the six-field
    profile floor (1:1 FE↔BE, source-scan parity spec); profile unit's 25 pts split floor 13 +
    per-optional credit 12 (gate boolean stays floor-only, score numerator partial via
    `profileEarned()`); both wizard chromes + rail show the `%` alongside "Step X of N"; review
    two-signal copy; `creators:recompute-completeness` one-shot command. **Post-deploy: DONE** —
    run on prod 2026-07-26 (279 creators checked, 1 updated).
  - **AH-027** — Creator completeness `%` on the agency discover detail: read-only display of the
    already-on-the-wire `profile_completeness_score` as a `%` bar on `DiscoverProfilePage`; no BE /
    resource / gate / formula change (`app.discover.detail.completeness` × 24 locales, parity green).
    Rode the AH-026 session by go-ahead but logged as a separate entry (separate surface).
  - **AH-028** — Scroll-to-end gate on the click-through master agreement: the acceptance checkbox
    disables until the terms region is scrolled to the bottom (zoom-tolerant, auto-satisfies on
    non-overflowing content — branch spec-pinned); client-side only, backend/accept-endpoint
    unaware. One additive i18n key (`click_through_scroll_hint`) initially shipped with 10 locales
    on English fallback (AH-001 debt class) — fixed with an MT baseline in the closure commit; the
    Playwright happy-path now genuinely scrolls the terms region (the real markdown overflows it).
  - **AH-029** — Master agreement replaced with the real Catalyst Creator T&Cs (new entity, new
    governing law, 10-clause restructure). Version deliberately held at `1.0`; snapshot is the
    authority, not the label — logged as mandatory tech-debt (no re-consent flow for pre-swap
    signees). Engineering reviewed; legal soundness for existing signees is explicitly for counsel.
  - **AH-030** — Contract step: removed the duplicate `<h2>` inside `ClickThroughAccept` (page-level
    title retained as the single heading).
  - **AH-031** — Platform rebrand, Engine C → Catalyst Engine, across emails (`APP_NAME`), both SPA
    titles, 48× `app.json`, 24× `lang/app.php`, API root JSON, seeded admin name, brand-layer
    comments. Value-only swaps, zero keyset change, parity green.
  - **AH-032** — Campaign-creation form simplification: `objective` select removed (server defaults
    `ugc` via `prepareForValidation`; enum/column/Resource/Overview-tab row stay — contract only
    relaxes), `target_creator_count` input removed (storage/emission stay, API-only), and the whole
    brief block removed (form stops sending `brief`; `sometimes` preserves stored blobs by omission).
    Description absorbs the prose role via a new persistent hint. **Wipe-bug fixed by omission** (the
    old form rebuilt the brief jsonb from partial inputs, wiping `dos/donts/mentions/links/attachments`
    on every save) — pinned by a byte-identical preservation test + a tech-debt forward-guard. i18n
    orphan cleanup ×24 (`fields.objective`/`objective.*` kept for the Overview tab); parity green.
    Full loop, review closed (`docs/reviews/campaign-form-simplification-review.md`).
  - **AH-033** — Campaign overview: show name + duration + full description (scoped-style override of
    Vuetify's subtitle truncation), drop the Objective row, add "Requires a per-campaign contract" as
    the last item. Front-end only; no new i18n (icon for the boolean); no BE/shape change.
  - **AH-034** — Invite-offer context: `fee_per` + `offer_description` free-text + a **presigned,
    campaign-keyed offer attachment** (images EXIF-stripped; non-image types stored without content
    sniff — tech-debt) + real roster avatars. Emission-scoped signed URLs (60-min, AH-004);
    cross-campaign prefix isolation pinned; `tenancy.md §4` updated in the closure commit.
  - **AH-035** — Re-offer after decline: `declined → invited` machine edge overwrites the full offer
    - clears `responded_at` + raises `previously_declined`; fail-closed from any non-declined source
      (**break-revert executed** at close-out); idempotent no-op on non-declined rows; audit reuses
      `assignment.re_invited`; creator counter UI removed while the counter API stays fail-closed
      (tech-debt); `previously_declined` is agency-side only, never creator-visible.
  - **AH-036** — Readability fixes: widen the admin sidebar 280→304px, fee/dates on separate lines in
    the creator invitation list, brighten the View-post button. Pure styling.
  - **AH-037** — Board card drawer **Messages** tab (first + default): mounts `ChatPanel` via
    `agencyChatTransport` with **zero new provisioning** (AH-012 lesson held); "no conversation" note
    for assignment-less cards.
  - **AH-038** — Discover card redesign (**Phase A, front-end only**): photo-forward hero, connection
    indicator, icon meta row, ≤3 chips + `+N` overflow, footer; ~30% smaller grid, 5:4 hero, and
    **container-query** content scaling. No BE/i18n change.
  - **AH-039** — Board card facelift + drawer Detail-tab redesign: avatar / bold name / chips / fee /
    aurora accent on the face; identity + offer-terms + deliverables + 5-step timeline in the drawer;
    card face preserved on move. API-resource-shape + i18n stop-gate exceptions.
  - **AH-040** — Draft submissions: hide hashtags/mentions (retained-and-preserved-by-omission,
    AH-032 pattern), chat-style two-icon composer, and real external `links` (jsonb; `url:http,https`
    allowlist, max 10/2048/255; plain anchors with `noopener noreferrer`).
  - **AH-041** — Reject guard + board wiring: confirm dialog on the terminal draft-reject; "Cancelled"
    → "Cancelled / Rejected" + a 10th default automation (`assignment.draft_rejected` auto-moves the
    card) + a data backfill (default-named-only rename, idempotent automation insert, `down()` blunt);
    one-line column name; red closed-conversation notice. New Campaigns→Boards coupling recorded.

  - **AH-043** — Toggle-OFF: `WriteSystemMessage` was a third contract-announcement surface the
    AH-042 review missed — forks the in-thread system-message copy on `contract_id` so a
    contract-less advance never claims a contract was signed (both auto-advance and the agency's
    manual proceed-without-contract). New key across all 24 locales + `messages.php`. Dated
    post-close addendum appended to `contract-toggle-off-flow-review.md`.
  - **AH-044** — Draft submit/resubmit (same endpoint) now accepts **media OR links**, not
    media-mandatory; cross-field `422 draft.empty` when both are absent; empty media persists as
    `null` (the sole downstream reader already null-coalesces, no renderer changed). New
    `emptyHint` i18n key ×24.
  - **AH-045** — Resolve action surfaced on the Board card drawer (Live-verified row) and the
    Drafts tab (next to Review) for a failed post verification — pure UI wiring onto the
    pre-existing `ResolveVerificationDrawer` + its existing endpoints/authorization; no new backend
    surface. Additive, back-compat `verification_status` field on the (agency-only) drafts-list
    resource.
  - **AH-046** — Reworded the creator-facing failed-verification copy to say the agency can review
    and manually verify a post whose link is already correct — closing a "nothing to do, no
    guidance" dead end. All 24 locales carry a real MT-baseline translation (flaky-10 ruling
    below); incidentally fixed the one corrupted `hr`/`sk`/`sl`/`bg` occurrence of this line.
  - **AH-047** — Green "verified by the agency" success banner on the creator assignment-detail
    page for `live_verified`/`manually_verified`, closing the "did anything happen?" gap after a
    successful verification. New `verifiedNotice` key ×24 (same MT-baseline ruling).
  - **AH-048** — Incomplete-creator email nudge (scheduled daily, flag-gated default-OFF, once-only
    via the additive-nullable `creators.incomplete_nudge_sent_at`, per-run cap + `--dry-run`): two
    variants (verify-email / finish-profile) for self-serve creators stuck `incomplete` 48h+.
    Strings ×24 `creators.php`; full loop. **Post-deploy:** enable the flag; the command runs on the
    daily scheduler. Review: `docs/reviews/incomplete-creator-nudge-review.md`.
  - **AH-049** — Master agreement content refresh + version bump `1.0 → 1.1`: swapped in the
    finalized Catalyst T&Cs (adds clause 2.4 revision-rounds + 4.3 30-day payment; expands 7.3
    portfolio-consent), bumped `ContractTermsRenderer::CURRENT_VERSION`. New acceptances snapshot the
    new text + precise `'1.1'`; existing signed rows immutable, keep `'1.0'` (no re-consent — AH-029
    counsel thread stays open). Adopts the AH-029 tech-debt _direction_ (every content change bumps
    the label; the integer column stays `1` — lossy by design). Strengthened content-coupled tests
    (break-revert executed) + §5.34 immutability case; no migration/i18n/schema change. Review:
    `docs/reviews/master-agreement-v1-1-review.md`.
  - **AH-050** — "Who appears in your content?" optional companion multi-select
    (`creators.content_companions`, additive-nullable jsonb; fixed 11-key registry, SOT
    `UpdateProfileRequest::CONTENT_COMPANION_KEYS`). Self-declared; null AND `[]` both =
    undisclosed (no normalization, round-trip pinned); **completeness-inert** (D6,
    break-revert-proven — deliberately NOT the accent +2 weighting); **admin read-only**
    (D7, break-revert-proven; plain row, no pencil); accent visibility class (discover
    card payload + detail, roster list + detail, admin detail); display-only v1 (no
    filter); wizard chip group after accent, NO select-all;
    `profile-companions-chip-<key>` testids; i18n ×24 both apps (flaky-10 real MT). The
    FE `COMPANION_KEYS` copy extends the AH-019 parity debt (one entry, one future fix
    for both fields). GDPR purpose section in the review. Review:
    `docs/reviews/content-companions-review.md`.
  - **AH-051** — Admin-initiated agency↔creator connections + contact-gate fix + first
    termination path (full loop). (1) AH-005 contact gate TIGHTENS to roster-only
    (`CreatorPolicy::canSeeContactDetails` requires non-blacklisted `roster`; a read-only
    `relations:audit-contact-exposure` count command reports the pre-deploy blast radius).
    (2) Sixth `RelationshipStatus` `ended` (severed-after-roster, re-requestable, never
    messageable/contact-visible, excluded from the default roster) reached ONLY via the
    new admin disconnect — the platform's first termination path (roster→ended + pool-
    membership deletion + reason audit in one txn; campaign assignments survive). (3) Admin
    Creator-detail doors: Door 1 send-request, Door 2 direct-connect (mandatory reason +
    creator notification), per-row Disconnect — one mode-switched `POST …/connections` +
    `…/disconnect`, all `runAs`-scoped. Accept re-gated (approved + not hard-blacklisted).
    3 new audit verbs + 2 notification types + 2 mailables; `ended` FE ripple (api-client
    union + `deriveConnectionState` "Previously connected"). Break-reverts executed (D1
    gate, D2 blacklist, D6 pool-scope). **No migration** (`ended` = plain varchar, no CHECK).
    i18n ×24 both apps + backend. Review: `docs/reviews/admin-connections-review.md`.
    **Post-close eyes-on fixes (6, pushed 2026-07-26):** `4af63b2` admin dialog (raw 422 code rendered as
    copy, agency ULID replacing the name in the picker, no upfront `approved` gate),
    `046d26c` the roster "All" chip promised a total the backend never returns, renamed
    "Active" with an `ended` chip added, `530d7d8`/`bdc957b` admin-connected mail body trims
    ×24, `dd65868` (**AH-052** below, plus the closed-thread composer and the 2 relation types
    registered in the FE `LIVE_TYPES`), `d381a77` an `ended` relation could be re-added to a
    talent pool, undoing D-6's membership deletion — the one genuine gap in D-3's status
    sweep. **Zero diffs on all three break-revert subjects** (verified over `30116da..HEAD`);
    3 fresh break-reverts on the new guards. Detail: the review's **Post-close addendum**.
  - **AH-052** — Canonical 403 envelope. Every `authorize()` denial (all 82 call sites, plus
    every `abort(403)`) now returns the JSON:API error envelope with code `auth.forbidden`,
    the same shape 422 has always produced; previously they fell through to Laravel's default
    `{"message": …}` and the SPA rendered "Unrecognized error response." Registered against
    `HttpExceptionInterface` filtered to `HTTP_FORBIDDEN`, **not** `AuthorizationException`
    (Laravel converts it to `AccessDeniedHttpException` before render callbacks run). Root
    cause: a renderer existed for 422 and never for 403, and **no test asserted a 403 body**,
    only status codes. Pinned by `ForbiddenExceptionRendererTest`, including a case proving
    the output parses under the SPA's `ApiError.fromEnvelope` contract. **⚠ client-visible
    contract change** (see Standing production notes). Surfaced by AH-051 eyes-on; commit `dd65868` is
    shared with the AH-051 addendum items.

  - **AH-055** — Brand detail page stops showing `default_currency` / `default_language`, the two
    fields AH-053's D8 made unsettable. Found by Pedram in eyes-on minutes after the push: D8 was
    form-scoped, so the detail page still rendered both rows. Pure-UI (AH-007 pattern) — two
    `v-list-item`s removed plus the orphaned `app.brands.fields.*` keys ×24; `app.settings.fields.*`
    untouched, since the agency-level pair IS settable. **The contract does not narrow** — columns,
    defaults, validation, resource emission and the FE type all stay as D8 left them. The AH-032
    precedent (removed from form, Overview row kept) was deliberately NOT followed: `objective` is
    consumed, whereas the brand defaults are inert — nothing in `apps/api/app` reads either one.
    Deprecating the columns outright is left open as a full-loop question.
  - **AH-053** — Jobs Board chunk 1: brand completeness floor + logo pipeline + form relabel
    (`2568a96`, pushed 2026-07-27). Six-field floor (`name`, `slug`, `description`, `industry`,
    `website_url`, `logo_path`) required at create — logo excepted, it needs a row to attach to —
    and enforced on every later edit via a **merged-state** predicate (payload value where supplied,
    stored value otherwise), so PATCH stays PATCH; full-payload-required was rejected on the AH-032
    wipe-bug evidence. `Brand::floorMissingFields()` is the single source consumed by the request,
    the `brands:audit-floor` command and the FE mirror under a source-scan parity spec.
    Read/list/campaign-carry/**archive/restore stay ungated** and are pinned there. Logo pipeline on
    the avatar pattern: content-sniffed MIME, re-encode-to-strip-EXIF, agency+brand-scoped key,
    signed-URL-only emission, **replace does not delete** (one destructive path, over-reach negative
    kept). `description` relabelled "Monthly deliverables"; `default_currency`/`default_language`
    selects removed **from the form only** — columns, defaults, validation and API emission all
    unchanged and pinned. Break-reverts: BR-2 (neuter the predicate) reds 8, BR-3 (make it ignore
    the payload) reds exactly the 5 merged-state cases while the blocking cases stay green, BR-4
    (pull restore inside the gate) reds 1. **⚠ Behaviour change for existing data** — see deploy
    notes. Review: `docs/reviews/jobs-board-brand-amends-review.md`.
  - **AH-054** — Jobs Board chunk 2: campaign listing fields + gates + Settings toggle
    (`b7ea3e1`, pushed 2026-07-27). Six additive columns; create accepts the five content
    fields and ignores
    `listed_on_jobs_board` entirely. **D3 (completeness) is a resulting-state rule** — if the
    campaign will be listed after this write, every floor field must be filled, which is what makes
    "refuses to gut a live listing" possible. **D5 (terminal status) is a transition rule** — only
    `false → true` is refused for `completed`/`cancelled`. The asymmetry is ruling **A1**: a campaign
    listed when it ended keeps an inert `true` and stays editable, because auto-clearing would put
    the write path and the read scope in charge of the same fact. `scopeListedOnJobsBoard()` ships
    now (Q3 = A) with a **disjoint** negative set, so chunk 3 binds to a tested contract. The flip
    joins the `campaign.updated` audit snapshot; the four free-text/jsonb fields stay out. Regions
    are shape-capped, not registry-validated (tech-debt). One additive migration.
  - **AH-056** — Jobs Board chunk 3: the creator job board, apply, and the job-posted fan-out
    (`81df0b5`, `928ccce`, `0cf6275`, `4e527e7`, `d37d43c` — pushed 2026-07-27). Applications
    are a **table**, not an assignment state: a pre-invited state would let `store()`'s idempotency
    branch silently swallow an agency invite, on the platform's most load-bearing machine.
    Visibility is **one predicate object, six legs** — tenancy-scope bypass, approved caller,
    `permitsMessaging()` roster, `scopeListedOnJobsBoard()`, `ends_at` start-of-day-UTC, and (added
    at kickoff, ruling C5) NOT brand-**hard**-blacklisted — composed identically by the list, the
    detail, the apply endpoint and the fan-out's recipient query, with a test walking every selected
    recipient back through the predicate so the two directions cannot drift. Detail 404s rather than
    403s, so an invisible job is not probeable by ULID. Brand-to-creator is **three fields**
    (`name`, `logo_url`, +`website_url` on detail), pinned by **exact-keyset equality** so a fourth
    cannot join by accretion — the arc's first AH-005-class crossing. The fan-out is Pennant-gated
    (default OFF), capped at 50 per run, stamped once per `(campaign, creator)` in its own table so a
    re-list never re-notifies, and **fired by the listing flip, not a scheduler** (the scheduler is
    unverified — a cron-triggered feature could pass every gate and never fire). Two §5.32
    reinterpretations recorded: the flip detector is the **existing** audit-snapshot pair in
    `CampaignController::update()`, and the audit noun is `campaign_application.*`, not
    `application.*` (which would collide with the creator's onboarding application). Six
    break-reverts, all restored. Three additive migrations. `application_submitted` is deliberately
    **left to chunk 4**. Review: `docs/reviews/jobs-board-c3-review.md` (**Closed — approved**).
  - **AH-058** — Jobs Board chunk 4: the agency half of applications — the Applications tab, accept,
    reject, and terminal auto-reject (nine commits, `0abba72`…`a1c66ab` — pushed 2026-07-28).
    Applications render as a **campaign-detail tab, not a board column** (recorded §5.32
    reinterpretation of the c3 migration docblock): `board_cards.assignment_id` is `NOT NULL` +
    `UNIQUE` + `CASCADE`, so a card **is** an assignment at three layers, and §4.4's
    drag-is-consequence-free invariant cannot express accept/reject. Nothing c3 shipped is wasted —
    the index and the denormalized `agency_id` serve the tab's status-scoped list identically, and
    the board handles post-accept for free (asserted, not rebuilt). **Accept = a real offer form
    creating a standard invitation** through a service extracted from `store()`, so an accepted
    applicant is byte-indistinguishable downstream from a cold invitee **and can still decline**;
    the `is_discoverable` gate leg is **dropped** on the AH-051 ruling (browsing preference ≠
    eligibility), the agency-wide hard-blacklist re-check and the availability 409 are **kept**.
    **Every DB write is one transaction and every emission happens after it returns** — the
    plan-pause's C1 finding, since `after_commit => false` means a mail queued inside an open
    transaction is already visible to a worker; the rollback test asserts no assignment, a still-pending
    application, `Mail::assertNothingQueued()` and zero notification rows. `store()` gains that same
    transaction plus one guarded hook (**D3b**) settling a pending application for the pair it is
    inviting — a named behavioural delta, with a §5.34 field-by-field byte-identity pin for pairs with
    no application. Three notification types (`campaign_application.submitted/accepted/rejected`), a
    new `jobs_board` preference group, and one flag (`application_notifications_enabled`, default OFF)
    gating **mail only**. Terminal auto-reject is the flip-detector precedent plus an idempotent queued
    job. **No migration.** Review: `docs/reviews/jobs-board-c4-review.md`.
  - **AH-060** — Accept/decline on the creator's assignment **detail** page (`8081435` — pushed 2026-07-31).
    The list had View + Accept + Decline; using View to read the invitation before deciding forced a
    trip back to the list to act. Same two endpoints, same six existing i18n keys, same toasts — reuse
    rather than re-implementation, so the surfaces cannot drift and the 24-locale surface is untouched.
    One `answering` flag makes a double-answer impossible in flight; a failed call **leaves the pair in
    place** (spec-pinned) so an error is retryable. The gate is the status, not a new ability. **The one
    theme in the batch no Playwright spec traverses** — `jobs-board-full-lifecycle` accepts from the
    list — so Vitest is its only automated cover.
  - **AH-061** — Review hand-off from the board card drawer (`877e81b` — pushed 2026-07-31). The
    `draft_submitted` timeline row said a draft existed and offered no way to act on it. A Review
    button beside Resolve, shown only with the `review` ability, emits a payload-free hand-off that
    `CampaignDetailPage` turns into a Drafts-tab switch. **A navigation hand-off, not a write** — it
    approves nothing, so no endpoint, no gate, no confirm. **Existing ability** (`review`, already
    behind `canResolve`) and **existing key** (`app.campaigns.review.action`) reused: no fifth ability
    clone, nothing added to the 24-locale surface. A **tab switch, not a route**, so the AH-024
    route-table precedent does not apply.
  - **AH-062** — Tall card stacks scroll instead of squashing (`ee8a917` — pushed 2026-07-31). `flex: 0 0 auto`
    on the list children in `BoardColumn.vue` + `BoardApplicationsColumn.vue`; the scroll container was
    already correct and flex children were shrinking to defeat it. Pure CSS, two files, nothing else in
    the repo. It survived because `.board-card`'s `overflow: hidden` **clipped** the squashed content
    silently instead of overflowing visibly. **Eyes-on-only by necessity — jsdom has no layout engine**
    (see the box above); a regression wants a real-browser geometry assertion, not a unit test.
    `BoardApplicationsColumn.vue` **is** AH-059's D4 pseudo-column — the batch's closest arc call —
    and touches none of the predicate, ability or drag-exclusion facts its pins protect; all green.
  - **AH-063** — The sign-in landing's marketing tail (`ceb15f0`, `6d970a8`, `f62529e`, `6ddad53`,
    `63f1d8d` — pushed 2026-07-31). Creator-guide CTA + marketing footer, hero-mode only;
    the monogram rebuilt
    from catalyst-growth.com's SVG with orbit/sheen animation and cursor-driven 3D tilt, its maths
    extracted to `monogramTilt.ts` **so the interactive behaviour is unit-testable** where the rendered
    transform is not; `prefers-reduced-motion` honoured throughout; one `footerLinks.ts` table owning
    the inert-vs-anchor branch. 12 i18n keys × 24 locales, **value-audited** in the flaky 10. Three
    design tokens — and **`--auth-glow-gradient` changed meaning**, now pinned by
    `auth-glow-token-contract.spec.ts` (see the box above). **`v-html` introduced under an inline
    suppression**, justified verbatim in the file: _"Build-time asset with no runtime input, so there is
    nothing to sanitise. It must be inlined for the CSS to reach inside it."_ Safe — a `?raw` build-time
    import — but it is a new XSS-rule suppression on the unauthenticated login page, **and it is why
    `no-hard-coded-colors.spec.ts` stays green**: the colour literals moved into the `.svg`, which that
    spec does not scan. `AuthLayout`'s `MAX_LINES` raised **215 → 240** with the chunk-scoped note the
    spec demands (two imports, two `v-if="isHero"` tags, the spacing rules — **no `<script setup>`
    logic**, so the no-function guards hold). Tech-debt: the 5.6 MB PDF wants a CDN.
  - **AH-064** — Meta Pixel on `/sign-in` only (`ebcc50a`, `2153e9e` — pushed 2026-07-31). See the ⚠ box above
    for the mount-point boundary, the Advanced-Matching ordering, the recorded consent decision and the
    E2E block. The close-out's own miss is recorded in the entry: the consent shortcut was flagged, the
    **E2E blast radius was not** — every main spec starts at `/sign-in`, so every run was registering
    the production pixel once per spec until `2153e9e`.

  > **Ruling (AH-046/047, flaky-10 MT baseline):** new creator-facing copy gets a real
  > machine-translation baseline in **all 24 locales at merge time**, including the flaky 10
  > (`bg, el, et, fi, ga, hu, lt, lv, mt, ro`) — the same standard AH-028 set. "Match the
  > already-English surrounding strings in that locale" is **rejected** as a rationale; it just
  > inherits pre-existing debt instead of fixing it.

  > **Not an AH entry:** `docs/runbooks/production-queue-worker.md` (`12a7ef5`) landed this session
  > as a docs-only ops runbook (supervisord/systemd config + the `queue:restart` deploy hook,
  > written after the live stuck-at-Processing portfolio incident). It's an operational reference,
  > not an app change — no AH log entry.

### Load-bearing invariants (do not regress)

- **Messaging gate semantics.** A pair is messageable only when **roster + non-blacklisted +
  approved**; **`declined` is blocked** (a declined connection is _not_ messageable). Mirrored FE/BE;
  the backend is the source of truth.
- **One shared predicate.** `AgencyCreatorRelation::scopePermitsMessaging()` is the single leg both
  the single-pair gate and the set-valued `MessageableContactsFinder` route through, pinned by an
  **agreement test** with a both-ways **break-revert** — the picker and the gate cannot drift.
- **Contact-detail withholding.** The AH-005 contact block is server-gated by omission
  (blacklisted-but-rostered agency gets no keys); the **withholding assertions** pin this — don't
  weaken them.
- **Portfolio ready-gate.** Only `ready` items are previewable/downloadable; processing/failed items
  are gated via the **`PortfolioItemPresenter`** — keep the gate server-side.
- **Provisioning is on intent.** A relationship thread persists on **first sent message OR attachment
  upload — never on open** (opening returns a transient, unsaved thread). Inboxes filter to
  ≥1-message threads.
- **Campaign messaging is untouched** by the relationship-messaging work. AH-014 changed only
  `ChatPanel` **presentation** — no campaign data/behavior/gate change. Keep the spine separate.
- **Profile floor is a 1:1 FE↔BE mirror** (AH-026). The six floor fields (`display_name`,
  `country_code`, `region`, `primary_language`, `categories`, `avatar_path`) live in BE
  `isProfileComplete()` and FE `floorMet` and are pinned by a **source-scan parity spec**
  (`floor-mirror-parity.spec.ts`) that lists the tokens once — a one-sided floor edit is a red.
  **Gate/score separation:** the profile gate boolean is floor-only; the score awards partial
  optional credit (`profileEarned()`), so submit-ready-but-<100% is normal. **No gate reads the
  score** — the submit gate is `incompleteSteps.length === 0`.
- **Production-data safety (`PROJECT-WORKFLOW.md` §5.40) — we are live.** Migrations additive-first
  (nullable/defaulted; renames expand→migrate→contract; no destructive `ALTER`/`DROP` on populated
  tables without a separately-reviewed plan); **migrations modify schema only — no data write in a
  migration file, ever, no exception clause** (AH-069's close; see the standing-rule box in Part 2),
  so every data mutation is a separate guarded, idempotent, dry-runnable command run post-migrate;
  honest `down()`; no casual hard deletes.
- **CI-green is part of the push (`PROJECT-WORKFLOW.md` §5.41) — AH-070.** A push is not complete
  until the CI run at the pushed tip is green and cited by run URL; the local gate board is pre-push
  evidence, CI is the post-push confirmation, and a red CI at the tip reopens the chunk regardless of
  whether the failure looks related to the diff.
  **The alarm rule (both agents):** before any code, state a `PROD-DATA RISK:` line — `NONE`
  (affirmatively) or `⚠️` naming every op that modifies/deletes/migrates/backfills existing rows; an
  undeclared risky op mid-build is a stop-the-build event. Every review file gains a "Production
  posture" section (the AH-048 shape). Deploy order: the §8 checklist in
  `docs/runbooks/production-queue-worker.md` (snapshot-first).

### Open threads

- **✅ AH-103 is CLOSED and PUSHED (2026-10-12), not deployed.** CI green at `47d2efc5`. Open: Pedram's deploy step (`queue:restart`), AH-103b / AH-103c, the iPhone check after the finding-2 fix (planned, first TestFlight build after the deploy), and the tech-debt rows. No flag armed. See Part 2 above and
  [`deep-links-review.md`](deep-links-review.md).
- **✅ AH-102b is CLOSED and PUSHED (2026-10-12), not deployed.** CI green at `176f46fc`. Open: Pedram's deploy read-backs, the flake tally, and the tech-debt rows. No flag armed. See Part 2 above and
  [`admin-observability-review.md`](admin-observability-review.md).
- **✅ AH-102 is CLOSED and PUSHED (2026-10-11), not deployed.** Open items: the TestFlight production-APNs proof (pending the
  first upload), the token-rotation re-POST (accepted), item 10's iOS observation (not observed; unverified likely cause). Part 2 above
  and review §29 carry the detail; deploy state is in `deploy-log.md`.
- **✅ AH-100 is CLOSED and PUSHED (2026-10-07).** The open item is Pedram's simulator/device
  walkthrough (review §9), the chunk's eyes-on instrument; Android has been verified as a build
  only. Deploy state is in `deploy-log.md` (PENDING, stacked on AH-099). (The line that stood here, "AH-098's
  single commit is PUSH HELD", was stale: AH-098 was pushed and is DEPLOYED, 2026-09-04.)
- **❓ New tech-debt entry — no versioned retrieval of the master agreement text a creator
  actually accepted (AH-098).** `docs/tech-debt.md`'s newest entry: the profile panel and the
  wizard's own re-entry both show the CURRENT agreement text, never the version actually accepted
  — invisible today (only `1.1` has ever shipped) but real the moment a `1.2` lands. No fix
  attempted this batch (would require a new API resource-shape change); triggered by the next
  `ContractTermsRenderer::CURRENT_VERSION` bump.
- **❓ AH-084 is named, not started — wire the email channel through notification preferences.**
  AH-083's D5 explicitly deferred this: the two new mail legs (① invite, ⑧ debounced message), like
  every existing transactional mail, are not yet individually opt-out-able — the new
  `missing_creator_mails_enabled` flag is a global kill switch, not per-recipient consent. `tech-debt.md`'s
  AH-056 entry (widened three times now — AH-058, then AH-083) is the authoritative gap description
  and its own "Resolution" is written generally enough to close on AH-084 landing.
- **✅ AH-068 is CLOSED, PUSHED, and DEPLOYED (2026-08-19).** Reviewed and approved;
  [`draft-rounds-review.md`](draft-rounds-review.md) carries the verdict.
  [`deploy-log.md`](../runbooks/deploy-log.md)'s `2026-08-19` entry (AH-067 → AH-083, merged) is the
  deploy record — the queue-worker restart its mail-copy change required is folded into that same
  entry's `Infra` field. No migration, no one-shot, no flag to arm of its own.
- **⚠ A chunk-B read pass must read the POST-AH-068 reality, not the inventory's citations.** The
  inventory ([`draft-workflow-v2-inventory.md`](draft-workflow-v2-inventory.md)) was written at
  `ea9d686`, before chunk A shipped, and chunk B touches the **same notification and mail surfaces**
  chunk A just renamed — `SendAssignmentNotifications.php`, both draft mailables, their Blade views,
  and `lang/*/campaigns.php` all moved. Treat every line-number citation in that file as **stale until
  re-verified**, and flag the drift rather than quoting it. The i18n keys moved too:
  `app.campaigns.review.draftVersion` and `creator.ui.assignments.detail.reviewStatus.*` no longer
  exist.
- **❓ Draft Workflow v2 chunk B is inventoried and not kicked off.** The per-campaign "deliverables
  are posted by creators" toggle. It is **blocked on a mechanism decision, not on effort**: per
  [`draft-workflow-v2-inventory.md`](draft-workflow-v2-inventory.md) §0.2 there is no `Completed`
  case in `AssignmentStatus`'s 16, so the ask's "auto-advance to completion" has no target today, and
  §0.3 records that per-campaign column omission is not expressible without new board work. Three
  candidate shapes are laid out in that file's §6.2; the kickoff has to pick one.
- **🟠 Most mailables still have no `§5.3` render test — OPEN (AH-068).** Ten are covered; the rest
  carry `Mail::assertQueued(...)` only, which renders nothing and would pass a broken Blade
  conditional or a missing locale value straight into a user's inbox. AH-068 closed it for the two
  mails it changed and recorded the class rather than sweeping it. The cheap half of the fix is a
  source-scan architecture test — every class under `Mail/` appears in at least one test that calls
  `->render()`. `tech-debt.md`.
- **🟠 Nine locales carry garbled English-mixed `impersonation.json` strings — OPEN (AH-068,
  incidental).** `"Ei hand-off token was provided"` (`et`), `"Níl hand-off token was provided"`
  (`ga`), and the same signature in `el lv fi lt hu ro mt`. Same class as the `hr`/`sk`/`sl` text
  AH-046 fixed, in a namespace AH-046 did not sweep. **Invisible to every gate** — locale parity
  checks key-sets and placeholder tokens, not translation quality. Deliberately not fixed in AH-068,
  whose diff it would have muddied. `tech-debt.md`.
- **✅ The `campaign_applications`/`campaign_job_notifications` GRANTs — verified resolved
  (2026-08-11).** A colleague's deploy of the 2026-07-31 range surfaced
  `SQLSTATE[42501]: permission denied for table campaign_applications` in production: the
  migrating role created chunk 3's two new tables but the app's own DB role (`engine_c_user`) was
  never separately granted access to them. Pedram's `has_table_privilege('engine_c_user',
'campaign_applications', 'SELECT,INSERT,UPDATE')` (and the same for
  `campaign_job_notifications`) now both return `true`. Full incident detail, and what's honestly
  still unreconstructed about its timeline, is in
  [`deploy-log.md`](../runbooks/deploy-log.md)'s 2026-07-31 entry, "Anything unexpected."
- **🔴 `APP_KEY` exists only in one `.env` file on one volume — OPEN (AH-067).** The 2026-08-11
  incident's near-miss: recovery depended on the old key still sitting in a running queue worker's
  process memory, retrievable only via a host-side `ptrace` dump. No durable second copy exists
  anywhere. Belongs in AWS Secrets Manager (or at minimum a securely stored second copy). Trigger:
  before the next infra change touching the API container or its volume. Full posture in
  `tech-debt.md`; the rotation-cause fix (not the storage gap) is AH-067 in `adhoc-changes-log.md`.
- **🔴 `APP_ENV=local` on production, with `TEST_HELPERS_TOKEN` non-empty — OPEN.** Found alongside
  the GRANTs incident: production logs and the middleware stack indicate `APP_ENV=local`, which
  leaves the test-helpers surface (`/api/v1/_test/*`) reachable — including a route that mints a
  `super_admin` user — if `TEST_HELPERS_TOKEN` matches the value published in
  `apps/api/.env.example`. **Not verified or closed by anything in this session or in the
  AH-065/AH-066 pass.** Immediate mitigation without a redeploy: blank `TEST_HELPERS_TOKEN` in the
  deployed `.env` and `php artisan config:cache`; the proper fix is `APP_ENV=production` +
  `APP_DEBUG=false` + cache/restart. Owner: Pedram.
- **🔴 The Meta Pixel's consent gate — the batch's one open commitment (AH-064).** The pixel ships
  un-gated by Pedram's recorded decision, against the project's own §2.1/§2.7 commitments and with UK
  PECR applying directly. **It goes live the moment this batch deploys**, and there is no flag to hold
  it back. Owner: the Sprint 14 CMP work, which must gate it as its first consumer. Full posture,
  mitigations and the CSP/SRI conflict in `tech-debt.md`.
- **The creator-guide PDF wants a CDN (AH-063).** 5.6 MB served unauthenticated from the busiest page,
  copied into `dist/` on every build. Nothing is broken; `catalyst-engine-public-prod` already exists
  as the target. Trigger: a second marketing document, a measured bandwidth complaint, or the next CDN
  pass. `tech-debt.md`.
- **📋 `brands:audit-floor` before the AH-053 deploy — the one open obligation from this arc.** A
  pure read, but the number it returns should be looked at before agencies meet the new 422, not
  after. Pairs with `php artisan migrate` for AH-054's additive migration. Procedure in runbook §8.3;
  the number it returned goes in [`deploy-log.md`](../runbooks/deploy-log.md)'s entry for the deploy.
- ✅ **The Jobs Board arc is CLOSED (AH-059, 2026-07-29).** All five chunks are built; the deploy is
  the one remaining step and it is Pedram's call (runbook §8.3). Nothing about the board is open as
  engineering work — what is open is listed below, and both items are **decisions**, not code.
- **❓ Product call owed — is `is_discoverable` creator-controlled or admin-only?** (AH-059 D7d.) The
  column exists and is honoured where it is read, but **no surface anywhere lets a creator set it**, so
  in production it is a constant and every gate consulting it has never been exercised by a real
  choice. The two answers imply different surfaces, audit posture and copy; building either without the
  decision would be guessing. Recorded in `tech-debt.md`; owner is product.
- **The `?tab=` deep link, recorded as a candidate** (AH-059 Q6). The list-page toggle's refusal dialog
  offers "Open campaign", which lands on the campaign, not on its Settings tab where the missing fields
  are fixed. A `?tab=settings` deep link is the obvious improvement and was deliberately not built in
  this chunk.
- **⚠ `failed_jobs` is not a diagnostic signal on a developer host** (AH-059 C5/Q10). Dev and E2E share
  one Redis queue, so the table holds 158 stale E2E jobs failing with `ModelNotFoundException` against a
  database `migrate:fresh` deleted. A real failure would be one row among look-alikes. Production is
  unaffected. Resolution sketched in `tech-debt.md` (`QUEUE_CONNECTION` override in the Playwright
  `webServer.env`, plus a one-time flush).

- ✅ **Scheduler existence — RESOLVED 2026-10-12 (production read-back, Pedram).** Production runs the
  scheduler under supervisor as `laravel-schedule` → `php artisan schedule:work`, **RUNNING, uptime 41
  days**; `cron` is also running, but the scheduler is **not** a crontab `schedule:run` line. (Beside it:
  `laravel-queue` is `queue:work`, not Horizon; `queue.default` = `database`; `cache.default` = `redis`;
  postfix, sshd and dnsmasq are STOPPED.) So `messages:send-digest` and `boards:scan-overdue` **have been
  firing**, and the incomplete-creator nudge **would fire** if its flag were ON (whether that flag was ever
  flipped on production is **not read**; check before assuming either way). The earlier "assume NO scheduled
  command runs" assumption is withdrawn. **Doc drift, fixed 2026-10-12:** `production-queue-worker.md` §7 / §7.1 now describe the supervisor
  `schedule:work` form (cron kept only as the alternative for a host without supervisor), and the stale-prune check is
  `supervisorctl status laravel-schedule`. A second scheduler would double-fire every daily command, so the deploy
  checklist reads for one first (its P7). The AH-102b
  `push:prune-deliveries` entry needs **no scheduler restart** to be picked up, because `schedule:work`
  starts a fresh `schedule:run` every minute.
- **Backup/restore posture UNVERIFIED — standing open item, owned by Pedram (blocks completion of
  §5.40).** The production-data-safety standard assumes a working snapshot-and-restore path, and that
  assumption is **not yet confirmed**: RDS automated snapshots (assumed enabled, unconfirmed), PITR
  retention window (unconfirmed), and — critically — a **tested restore** (**never rehearsed**). A
  snapshot you have never restored from is a hope, not a backup. Until a restore is rehearsed once
  end-to-end (snapshot → restore to a scratch instance → verify integrity), §5.40 is **incomplete**
  and every deploy should lean even more conservatively. Full detail:
  `docs/runbooks/production-queue-worker.md` §8.2.
- **Campaign Drafts tab** — merged in code, still **pending an independent review pass** (see the
  Live Status pointer in the ad-hoc log).
- **Sprint 10 (Payments/Escrow)** — **blocked on Stripe Connect production approval**; the
  `payment_released` automation is wired but inert until then. Tracked in `tech-debt.md`.
- **AH-029 counsel check (external dependency)** — the original master-agreement swap held the
  version at `1.0` across an entity + governing-law change, with no re-consent flow for pre-swap
  signees. **AH-049 (2026-07-17)** then refreshed the content again and adopted the version-bump
  _direction_ (`1.0 → 1.1`; every content change now bumps the label) — but **re-consent is still
  not built**, so pre-swap signees remain on their old snapshots un-prompted, and whether that
  posture is legally sound for existing signees is still outside this codebase's review and needs a
  counsel sign-off. Logged as tech-debt (`docs/tech-debt.md` — "Contract version-label ambiguity +
  missing re-consent flow", updated by AH-049) until resolved either way.
- ✅ **Post-deploy operational step (AH-026 D5) — CLOSED 2026-07-26.** Ran
  `php artisan creators:recompute-completeness` on prod (dry-run verified first): **279 creators
  checked, 1 score updated**. Every persisted `profile_completeness_score` is now on the AH-026
  formula (region floor + D4 optional credit). No longer an outstanding obligation; the command
  remains idempotent if it is ever needed again.
  `docs/runbooks/production-queue-worker.md` (`12a7ef5`) still cross-links it from the deploy
  checklist — that cross-link can stay, it now documents a completed step.
- ✅ **Post-deploy operational step (AH-042 D4) — CLOSED as moot, 2026-07-26.** Dry-run on prod
  found **0 eligible rows**: no assignment was ever stuck at `accepted` on a `requires=false`
  campaign, so the remediation had nothing to remediate and was not run. The command
  (`campaigns:advance-contractless-accepted`, idempotent, scoped to accepted-only +
  requires=false-only) stays in the codebase as a safety net. **With AH-026 also closed, no
  one-shot post-deploy obligations remain.**
- **Standing infra dependency — the scheduler (`schedule:run`) — carry forward (incomplete-creator nudge
  chunk, July 16, 2026; production confirmed 2026-10-12).** The app has a **flag-gated daily command**,
  `creators:send-incomplete-nudges`, registered `->daily()` in `bootstrap/app.php` alongside
  `messages:send-digest` + `boards:scan-overdue` (and, since AH-102b, `push:prune-deliveries`). Without a
  scheduler **none of them ever fire**. Production **has** one: supervisor `laravel-schedule` →
  `schedule:work` (see the resolved item above); the "cron or systemd timer" wording in
  `docs/runbooks/production-queue-worker.md` **§7** is the generic form, not this box. This is a standing
  infra dependency, distinct from the one-shot post-deploy commands above: the scheduler is always-on,
  the one-shots run once.
- **Incomplete-creator nudge first-enable — flag flip, NOT a migration/one-shot.** The nudge ships
  **flag-OFF** (`incomplete_creator_nudge_enabled`, default OFF). To enable: run
  `php artisan creators:send-incomplete-nudges --dry-run` (mutates nothing, ignores the flag), read
  the `verify=X, finish=Y` counts, then flip the flag ON from the admin **Feature-flags** page
  (reason mandatory → audit row). Once-only per creator via `creators.incomplete_nudge_sent_at`.
  Review: `docs/reviews/incomplete-creator-nudge-review.md`.
- **Key tech-debt pointers** (full detail in `tech-debt.md`):
  - **AH-001 i18n completeness** — not "fragments": **measured by AH-053**, the flaky-10 locales sit
    at **759–787 of 1351 `app.json` leaves byte-identical to English (≈57%), ~320 of them multi-word
    sentences**, versus 26–68 (none multi-word) in the other thirteen. More than half of each bundle
    was never translated and the untranslated half is prose. Parity is structurally blind to it
    (per-market human QA is a go-live gate, not a merge gate). Second-order effect: term-consistency
    scans can appear to disagree with themselves, because a competing translation may exist _only_
    inside strings that are still English — so glossary rulings must be re-taken after the cleanup.
  - **`Storage::put()` returns `false`, never throws** (AH-053) — every object-storage disk is
    `'throw' => false`. The two known callers (`BrandLogoUploadService`, `AvatarUploadService`) now
    check the return and raise `StorageWriteFailedException`; **the class of bug is not closed** —
    nothing stops the next upload surface answering 200 over a row that points at nothing.
  - **E2E media is a local-disk stand-in** (AH-053) — `MEDIA_DISK_DRIVER=local` gives the Playwright
    logo leg a real store because CI has no MinIO; S3 credentials, bucket policy and the production
    signing path stay unexercised by any gate. Also records the `/storage` route-shadowing trap.
  - **Campaign `listing_regions` shape-validated, not registry-validated** (AH-054) — `ZZ` is
    storable. Harmless while the fields are display-only; becomes a silently-invisible job the moment
    chunk 3 filters by region. Resolve together with the existing "no canonical country list" entry.
  - **Attachment-orphan sweep** — an upload-then-abandon leaves an empty thread row + orphaned S3
    object; D2 hides it from inboxes but does not clean it up. Deferred to an S3-hygiene sweep.
  - **Pending-incomplete-is-intentional** — a recorded decision (needs no work); it exists to prevent
    a future "fix" of intended behavior. AH-026 reinforced it: with per-optional score credit,
    submit-ready-but-<100% is now the normal case, not an edge.
  - **Completeness-formula recompute is manual** (AH-026) — a formula change leaves un-touched rows
    stale until an operator runs `creators:recompute-completeness`. No scheduler; it's a documented
    post-deploy step. Re-run it on the next weights/floor/split change.
  - **Attachment content-verification gap** (AH-034, extends AH-010a) — four upload surfaces
    (portfolio, campaign + relationship messaging, offer attachments) store non-image types without a
    magic-byte sniff and no type without an AV scan. Trigger: a platform-wide AV/content-verification
    workstream → one shared sniff-and-scan-on-complete seam.
  - **Counter flow is API-without-UI** (AH-035) — the counter endpoint + `counter()` machine edge +
    tests stay (fail-closed, `invited`-only), but no client calls them. Trigger: a product decision to
    restore (re-wire a client) or remove (delete route + edge + tests together).
  - **`hr`/`sk`/`sl` `creator.json` systemic mixed-language corruption** (surfaced by AH-046) — the
    one `resubmitInPlace.intro` line AH-046 fixed was a Czech/Slovenian/Slovak grammar-broken mix,
    not a clean translation, and the immediately surrounding keys in the same three files show the
    same pattern. Scope beyond the keys this batch happened to touch is **unknown**. Trigger: a
    dedicated locale-audit pass (native-speaker read-through or a cross-locale token/dictionary
    heuristic).
  - **E2E coverage gap confirmed + extended past the Creators tab** (AH-043→047) — zero of the five
    surfaces this batch touched (Board, Drafts tab, creator assignment-detail, in-thread system
    message, the manual-resolve drawer) has any Playwright coverage; the whole batch is Vitest/Pest-
    pinned only. Extends the existing "No agency-side campaign-detail Playwright E2E" entry; the
    resolution there is updated to recommend a dedicated assignment-lifecycle Playwright pass rather
    than further one-off specs per chunk.
