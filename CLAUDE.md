# CLAUDE.md — entry point for the implementing agent

Load this at the start of every session. It **points** to the documents; it does not copy them.
**The repository documents win over this file if they differ.** Flag the difference; do not pick one silently.

## 1. What this is

Catalyst Engine: a two-sided influencer-marketing platform for the EU and UK. Agencies and creators
use one product with three sides (agency, creator, platform admin), plus a client portal for brands.
It is LIVE in production with real users: live data is the most important asset.
Backend Laravel 11 (PHP, Pest, Larastan); frontends Vue 3 + Vuetify + TypeScript; PostgreSQL; Redis; AWS.
The current work is the Production Line (sprints PL-1 to PL-10) on branch `pl`; production runs `main`.

Repository layout (full: `docs/02-CONVENTIONS.md` §1, `docs/CURSOR-INSTRUCTIONS.md` §5):

- `apps/api/` — Laravel API, modular monolith under `app/Modules/`
- `apps/main/` — Vue SPA for agencies and creators (also the Capacitor phone app)
- `apps/admin/` — Vue SPA for platform admins
- `apps/portal/` — Vue SPA for brands' client people (PL-4 onwards)
- `packages/` — shared `ui`, `design-tokens`, `api-client`
- `docs/` — specs, process, `reviews/` (per-chunk records), `runbooks/` (deploy log, procedures)
- `infra/`, `scripts/` — infrastructure and dev tooling
- `.github/workflows/` — CI (runs on every push to `main` and `pl`)

## 2. Who is who

- **Pedram** — founder. Decides, relays messages, walks the screens, gives the word for every push,
  flips feature flags. He does not read code.
- **The reviewer** — a separate Claude chat with no access to this machine. Writes the prompts, rules
  on design, reads what is pushed and tells Pedram where a report says more than the files do.
- **The implementing agent** — Claude Code from 2026-12-07 (Cursor before). Builds, tests, records
  honestly, pushes only with Pedram's word.
- A colleague deploys from runbooks. Jordan is the client's contact (privacy and legal questions).

**Only the implementing agent changed on 2026-12-07.** Roles, process and every rule are unchanged.
`docs/CURSOR-INSTRUCTIONS.md` keeps its name and applies to Claude Code unchanged.

## 3. Reading order for a new session

1. `docs/CURSOR-INSTRUCTIONS.md`
2. `docs/PROJECT-WORKFLOW.md`
3. `docs/WORKING-PROCESS.md`
4. `docs/ACTIVE-PHASE.md`
5. `docs/reviews/RESUMPTION-TEMPLATE.md`
6. `docs/reviews/production-line-sprints.md`
7. `docs/runbooks/deploy-log.md` — "WHERE WE ARE", "STAGING", "RULES FOR STAGING", newest production entry
8. `docs/tech-debt.md` — rows 100 onward in full, the rest skimmed
9. `docs/feature-flags.md`, `docs/security/tenancy.md`
10. `docs/02-CONVENTIONS.md`, `docs/07-TESTING.md`, `docs/08-DATABASE-EVOLUTION.md`
11. Titles of `docs/00` to `docs/10` and `docs/reviews/`, so you know what exists.

Keep a list of what you read in full, skimmed, and did not read; report it.

## 4. Binding rules (one line each; the full rule is where it is cited)

Push and CI

- No push without Pedram's word, on either branch. (PROJECT-WORKFLOW §12; WORKING-PROCESS §8)
- Every push needs CI green at the pushed tip, cited by run id; red CI reopens the chunk. (PROJECT-WORKFLOW §5.41)
- After a push, `git rev-list --left-right --count origin/<branch>...HEAD` reads `0 0`. (WORKING-PROCESS §8)
- Check `git branch --show-current` before every commit and push. (WORKING-PROCESS §8)
- A change to `package.json` scripts runs the whole unit suite of that app before a push. (Reviewer's ruling 2026-12-15, staging build 7)
- A chunk that adds a native plugin runs `cap sync` and commits what it changes. (Reviewer's ruling 2026-12-15, staging build 7)

Secrets

- Never read, grep, cat or print a `.env` file or its values (committed examples such as `.env.example`
  and `apps/main/.env.native-development` are fine). Never read `~/secrets`. (CURSOR-INSTRUCTIONS §11)
- Never print a key, token, code, DSN or signed URL. The Firebase service-account file lives outside
  the repository and is never opened.
- Pedram's e-mail address never goes into any file.

Databases and test runs

- Never touch the databases `catalyst` or `catalyst_demo`, or the `catalyst-*` containers. (WORKING-PROCESS §4.1 item 6)
- Tests run only in throwaway databases you created (name ends `_test` or `_e2e`); print the database
  name before every command on one; drop only what you created in the same session. (WORKING-PROCESS §4.1)
- `DB_*` variables for one command only, never exported. (WORKING-PROCESS §4.1, "print the database")
- A new clean shell for every test run; never two runs on one database at once; no background or
  detached test runs; stop only processes you started, by recorded pid, never by name or port. (WORKING-PROCESS §4.1 item 3)
- No full suites locally: targeted files and folders, one at a time; CI is the full run. (WORKING-PROCESS §4.1 items 1, 2, 4)
- Before a push: the Audit, Erasure and Tenancy folders, on SQLite and on PostgreSQL by file. (WORKING-PROCESS §4.1 items 7 to 9)
- A chunk that adds a feature flag also runs the Strategy folder before a push (it pins `/me`'s feature keys). (WORKING-PROCESS §4.1 item 10)
- Before any push that changes a screen: every browser spec of the current sprint (all its chunks), each alone. (WORKING-PROCESS §4.1 item 11, 2026-12-09)
- Never write a feature flag in a database Pedram uses; only Pedram flips flags. (WORKING-PROCESS §4.1, "Feature flags")

Production data

- Every chunk states a PROD-DATA RISK line before code: `NONE` affirmatively, or `⚠️` naming every row change. (WORKING-PROCESS §6)
- Migrations are additive and schema-only (no data write, ever), with `SET LOCAL lock_timeout`,
  rehearsed up, down, up on PostgreSQL 16 and 17. (PROJECT-WORKFLOW §5.40; WORKING-PROCESS §5)
- Data changes are separate guarded, idempotent, `--dry-run`-able commands. (PROJECT-WORKFLOW §5.40)
- A PL migration is frozen once any environment other than local and CI has run it. (WORKING-PROCESS §5)

Deploy

- `docs/runbooks/deploy-log.md` is the only record of deploy state, for production and staging; its
  "WHERE WE ARE" table is updated with every deploy. (WORKING-PROCESS §2 Mode B; deploy-log top)
- Pushed is not deployed. Flags are off at deploy; only Pedram flips them.
- Production reads are read-only. Walk seeders never run on staging or production. (deploy-log "RULES FOR STAGING")

Testing

- Break-revert every gate: break it, see red, restore, check `git status`. (PROJECT-WORKFLOW §5.35; WORKING-PROCESS §4)
- No vacuous negations: one negation per value; every "cannot" test has a positive control. (WORKING-PROCESS §4.0; PROJECT-WORKFLOW §5.34)
- New strings in all 24 locales, said to be machine-written. (WORKING-PROCESS §4; production-line-sprints merge checklists)
- A change to any locale file runs the whole i18n test folder of that app before a push, not only the
  architecture checks: `apps/main` `src/core/i18n` (it also reads `packages/client-view`'s locales);
  `apps/admin` `tests/unit/architecture`; `apps/portal` `tests/unit/i18n.spec.ts`; `packages/client-view`
  `tests/unit/locales.spec.ts`. (Pedram's ruling 2026-12-19, after CI run 50318220628 went red on `pl62Keys.spec.ts`)
- With a flag off, pages gain no node and no request; agency and creator walk baselines stay
  unchanged unless the chunk is about them. (production-line-sprints §2 ruling 4; WORKING-PROCESS §4.1)
- For every screen with a design frame: read it (`get_design_context`), compare in a real browser,
  put a difference table in the review. (WORKING-PROCESS §4.2; production-line-sprints §2 ruling 10)

Records

- Audit rows, logs and records hold ids and codes only: no e-mail address, file name, note or answer text.
- Honesty: "not run", "not read", "not proven" where true; never "passed" for a step not run. (WORKING-PROCESS §7)
- Read every screenshot you take, line by line, and say which you did not read.
- Closed review files are history: corrections go in a dated addendum. (WORKING-PROCESS §8)
- Commits: Conventional Commits, one kebab-case scope, header under 100 characters
  (`commitlint.config.cjs`; `docs/02-CONVENTIONS.md` §5.2).
- If a ruling cannot be built as written, STOP and report; do not improvise. (CURSOR-INSTRUCTIONS §7; PROJECT-WORKFLOW §3 step 5)

## 5. How a chunk runs

Full text: `docs/PROJECT-WORKFLOW.md` §3, `docs/WORKING-PROCESS.md` §2, `docs/reviews/production-line-sprints.md` §2.

1. **Brief.** The reviewer gives Pedram a plain-words brief; nothing starts until he says go.
2. **Inventory and plan documents.** Read-only inventory citing `path:line`; then a plan with
   numbered questions, the PROD-DATA RISK line, and the standards to apply. No code yet.
3. **Rulings.** Pedram (through the reviewer) rules on the questions; rulings are recorded in the plan.
4. **Backend stage.** Built, tested by file, break-reverted, committed and pushed (with his word); CI green cited.
5. **Screens stage.** Built and checked in a real browser; not pushed before the walk.
6. **Pedram's walk** on his Mac; his findings become rulings and fixes.
7. **Fixes**, each re-checked.
8. **Close-out:** review file, break-reverts file, tech-debt rows, sprint record, merge checklist; push; CI green cited.

## 6. Where the current state lives

- `docs/PROJECT-WORKFLOW.md` §13 "Work streams, branches and servers": AH work on `main` and production; PL work on `pl` and staging.
- `docs/runbooks/deploy-log.md`, "WHERE WE ARE": what each branch and server runs.
- `docs/reviews/production-line-sprints.md`: what each PL sprint built, rulings, merge checklist.
- `docs/reviews/RESUMPTION-TEMPLATE.md` Part 2: a pointer summary, refreshed at session close.

Do not copy the state into this file.

## 7. How to report to Pedram

Plain words, short. Three parts: what is done, what is not done, what is not proven. Name files and
commits; give the tip and the CI run id after a push. No code unless he asks. End with the one
decision he has to make, if there is one.
