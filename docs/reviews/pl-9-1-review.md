# PL-9.1 Stage 1: review (the AI base, USP drafts, matrix drafts; backend only)

Branch `pl`. Implementing agent: Claude Code. Date: 2026-12-13. Prompt: "PL-9.1 STAGE 1: RULINGS, THEN THE BACKEND". Start tip `6e00773e` (CI run `49155849837`:
**green**, all ten jobs, read 2026-12-13). Plan and rulings: `pl-9-plan.md` §0. Break-reverts: `pl-9-1-break-reverts.md`.

## PROD-DATA RISK

**NONE for existing data.** Five new tables, empty at deploy. The five migrations are new files, additive, schema only, `SET LOCAL lock_timeout = '5s'` first; none
writes a row (a test reads them for it). Their foreign keys lock the tables they point to for an instant. No data command.

- **Rows, only with `ai_enabled` on:** the five AI tables; USPs and matrix cells a person accepted (through the same services as typing by hand); `audit_logs` rows with ids,
  words and amounts only.
- **Changed behaviour with the flag off: one, on purpose (ruling Q11).** A script's brief no longer takes the internal reason of a matrix cell when the persona has no
  angle line. The brief's angle is then empty. Scripts already sent to a creator or a client keep the text that was frozen with them. Nothing is rewritten.

## What was built, by commit

| Commit     | What                                                                                                                                                                                 |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `7982456c` | Pedram's change of the command guard, committed unchanged after its own 46 cases passed                                                                                              |
| `6621381b` | The rulings of 2026-12-13 in the plan and the sprint file                                                                                                                            |
| `5c107415` | Q11: the script's brief stops reading the internal reason                                                                                                                            |
| `393215d0` | The base: flag, five tables, limits, provider versions (fake, anthropic, off), queued runs, USP drafts, matrix drafts, walls, erasure register, audit actions, error-report scrubber |
| `a7410ade` | Tests made stronger after the break-reverts; one money check that stood twice now stands once                                                                                        |
| `385dc18d` | The proof of the month's row lock                                                                                                                                                    |
| `fc13f41f` | An old test of PL-8 that could go red by chance                                                                                                                                      |

The module is `apps/api/app/Modules/Ai/`.

## What is sent out

Exactly this, and no other field. The list stands in the code (`SentFields`), a second time by hand in the test (`SentFieldsTest`), and the request is refused by our own code
when a field is not on it.

| For a USP draft                      | For a matrix draft (one market)                                                                                  |
| ------------------------------------ | ---------------------------------------------------------------------------------------------------------------- |
| The brand's name                     | Each USP: title, explainer, creative angle, copy line                                                            |
| The brand's description              | Each persona: code, title, summary, core job, need, drivers, goals, what they tell themselves, barriers          |
| The brand's industry                 | The questionnaire's red lines                                                                                    |
| Sixteen answers of the questionnaire | Our own marks (P1, U1) and the list of cells to fill                                                             |
| One PDF, only if a person picked one | **Not sent:** the persona's invented name, the text of any cell, the internal reasons, the other markets, any id |

The sixteen answers: main and second audience, pain point, emotional driver, why people choose the brand, brand feel, how provocative, red lines, product names (never their links),
core benefit, USPs, pricing, offers, objections, proof and claims, legal limits.

With both go our fixed instructions (numbered, pinned by a test) and the form the answer must have. E-mail addresses, links and phone numbers are blanked before sending.

**Never sent:** contact, sign-off and finance people, access links, ad accounts, targets, spend, client comments, notes, creators, agency people, the agency's name, the wave's name,
anything about a video.

**Names of people that stand in free text cannot be found reliably and can go out.** So can whatever is inside the PDF. The privacy text has to say so (Q6).

## The log of a run (Q8)

Who asked, when, for which wave and market, state, a result word, provider, model, number of our instructions, the NAMES of the fields sent with their number of characters,
tokens in and out, cost. Never the text that was sent. Who accepted or threw away is on the draft and in the audit log.

## What the anthropic version does, and what is not proven

One plain web request to Anthropic's address, with the web client that is already in the product; no package. The answer's form is asked for in the request and checked again by us. No
tools, no stored files, no change to another model when one refuses (another model has another price, and the limit could not be kept).

It refuses to run, and sends nothing: in automated tests; in production while `AI_PRODUCTION_ROUTE_RULED` is not `true`; with no key; with no model; with a model whose price the
code does not know (`claude-sonnet-5-5` and `claude-opus-5-5` are known, names and prices read on
https://platform.claude.com/docs/en/about-claude/models/overview on 2026-12-13).

**No call to Anthropic was ever made.** Not proven without a real key:

- that the request is accepted as built (it follows the documentation; the tests compare it with a faked web client);
- how long a run takes, what it costs, how often the model refuses, how often an answer does not fit. **A title over 40 characters makes the whole answer unusable**; the
  instructions ask for 25, the second attempt is the only help;
- whether the drafts are any good, in any language;
- whether the estimate used for the limit is close. It is meant to be too high (one token per byte of text), so it should refuse too early rather than too late;
- reading a real PDF.

`php artisan ai:check` is for Pedram, after the key is set: it asks Anthropic to count one invented sentence (counting is free, read on
https://platform.claude.com/docs/en/build-with-claude/token-counting on 2026-12-13) and prints "worked" or the kind of the error. Never the key, never a text.

## The limits (Q2)

Four amounts, set by a platform admin with a reason: platform per month, default per agency per month, one agency's own, per run. Until the platform amount, an amount for the agency and
the amount per run are all set, every request is refused: "No spending limit is set yet." No amount stands in the code or the configuration, and the API suggests none: the suggestions
(250, 50, 0.50 USD) belong to the form of the screens stage.

Before a run its highest possible cost is set aside under a lock; afterwards the real cost takes its place. A failed run counts against the platform, not the agency. The only number in the
code is a stop for a typing slip: an amount over one million dollars is refused.

## What the screens stage needs

All agency routes are under `/api/v1/agencies/{agency}/brands/{brand}/waves/{wave}/ai`. With the flag off every one answers 404 `not_found`. `features.ai` on `/me` says whether to draw
anything.

| Route                                                                        | Does                                 | Answer                                                                                                                                     |
| ---------------------------------------------------------------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `GET /`                                                                      | May the button be pressed            | `available`, `budget{limit_set, nearly_used, used_up, used_cents, limit_cents}` (the two amounts are null for staff), `file_max_bytes`     |
| `GET usps`, `GET matrix/{market}`                                            | The last run and the drafts waiting  | `run`, `drafts[]`, `changed_since` (the basis changed after writing), `approved`, `client_sees` (accepting shows it to the client at once) |
| `POST usps` (`file` optional), `POST matrix/{market}`                        | Ask                                  | 202 `{run, started}`; `started` false: somebody's run is already going and this is that one                                                |
| `GET runs/{run}`                                                             | For asking again every three seconds | `id, kind, state, reason, asked_by, asked_at, finished_at, with_file`; states `asked, running, done, failed, refused`                      |
| `PATCH drafts/{draft}`                                                       | Change a draft's text                | The draft                                                                                                                                  |
| `POST drafts/accept`, `POST drafts/throw-away` (`drafts: [ids]`, at most 48) | Decide, all or nothing               | The drafts; accepted ones say what they `became`                                                                                           |

A draft is `id, kind, state, position, persona, usp, content, edited, became`. USP content: `title, explainer, creative_angle, copy_seed`. Matrix content: `level, message_line, rationale`.

Admin: `GET` and `PUT /api/v1/admin/ai-limits` (`scope` = `platform`, `agency_default`, `agency` or `run`; `agency` only for that scope; `amount_cents` a whole number; `reason`, 10 to 2000
characters), `DELETE /api/v1/admin/ai-limits/agencies/{agency}` (`reason`). The answer holds the limits, what was used this month, the agencies with an own amount or any use, and the last 50
changes.

Refusals a page must know: `ai.no_limit_set`, `ai.budget_used`, `ai.run_too_expensive`, `ai.not_set_up`, `ai.section_approved`, `ai.nothing_to_go_on`, `ai.nothing_to_draft`, `ai.file_not_pdf`,
`ai.file_too_large`, `ai.drafts_mixed`, `ai.draft_decided`, `ai.cell_written`, `ai.limit_not_set`; `reason` of a run: `model_refused`, `bad_answer`, `provider_*`, `worker_stopped`, `not_started`,
`switched_off`, `settings_changed`, `brand_archived`, `file_gone`, `file_not_pdf`, `internal_error` and the refusals above.

`ScriptBrief.vue:110` still has a branch for the source `matrix`, which the API no longer sends (Q11). To be removed with the screens.

## Tests

New files in `tests/Feature/Modules/Ai/` unless said.

| File                                             | Covers                                                                                    |
| ------------------------------------------------ | ----------------------------------------------------------------------------------------- |
| `AiFlagOffTest`                                  | All twelve routes off and on; a waiting job; `/me`                                        |
| `AiLimitsAdminTest`                              | Setting, reason, history, audit row, admin only, no amount in code or configuration       |
| `AiLedgerTest`                                   | No limit no run; each limit at the exact boundary; counting; months in UTC; 20 an hour    |
| `AiProviderTest`                                 | Refusals of the three versions, the request, errors as codes, the key hidden, one folder  |
| `AiRunTest`                                      | States, second attempt, sweep, clean-up, PDF, nothing of the text in any log              |
| `UspDraftTest`, `MatrixDraftTest`                | Ask, list, edit, accept, throw away; approved sections; cells a person wrote; bad answers |
| `SentFieldsTest`                                 | The list, the blanking, hostile text, what comes back                                     |
| `AiWallsTest`                                    | Editor, creator, other agency; the portal canary; the client is not told                  |
| `AiSchemaTest`                                   | Constraints; no data write                                                                |
| `Strategy/Scripts/ScriptBriefInternalReasonTest` | Q11                                                                                       |
| `LockProofs/Pl91AiLockProofsTest`                | Seven proofs with two real connections                                                    |

| What ran                                               | SQLite                | PostgreSQL 16      | PostgreSQL 18 |
| ------------------------------------------------------ | --------------------- | ------------------ | ------------- |
| Ai                                                     | 173 passed, 1 skipped | 174 passed         | schema file 5 |
| `Pl91AiLockProofsTest`                                 | skipped by design     | 9 passed           | 9 passed      |
| Audit                                                  | 50                    | 50                 |               |
| Erasure                                                | 341, 1 skipped        | 342                |               |
| Tenancy                                                | 41                    | 41                 |               |
| Admin                                                  | 358                   | 358                |               |
| Waves                                                  | 205, 3 skipped        | 208                |               |
| Strategy                                               | 849, 44 skipped       | 891, 2 skipped (a) |               |
| Portal                                                 | 399, 2 skipped        | 401                |               |
| Editing                                                | 449, 11 skipped       | 458, 2 skipped     |               |
| Core (with the migration list and the negations guard) | 64                    | 64                 |               |
| Unit; TestHelpers                                      | 224; 146              |                    |               |
| Console; Identity; Brands                              | 119; 464; 93          |                    |               |

SQLite: run again on the last code, after every change. PostgreSQL 16: Ai, Core and `Strategy/Scripts` (141) ran on the last code. (a) The other PostgreSQL folders ran before the last test commits.
Since `393215d0` the product's code changed in one place (`AiWriter.php`, one check written once instead of twice) and in two comments; the two changed Editing test files were run again on PostgreSQL 16.

Larastan on the whole backend with tests: no error. Pint: passed. Migrations up, down, up on 16, 17 and 18: the schema before and after is the same (fingerprints `79065d2c…` on 16 and
17, `4e0c0e00…` on 18).

**A shared file of the web apps changed:** `packages/api-client/src/types/user.ts` gained one optional type (`features.ai`). It is a type only, nothing in the built pages changes. The
type check of `api-client` and of `apps/main` passed; no browser spec was run.

## FOR THE STAGING DEPLOY (running list; staging runs `d710c0cf`)

**Migrations, 24, in order.** From PL-7, PL-8 and PL-8X, 19: `2026_12_08_100200` to `100203`, `2026_12_08_100300`, `100301`, `2026_12_09_100400` to `100403`, `2026_12_09_100500` to `100506`,
`2026_12_12_100600`, `2026_12_13_100700`. **New, 5:** `2026_12_13_100800` to `100804`.

**Settings (names only).** API: `FRONTEND_PORTAL_URL`, `PORTAL_COOKIE_DOMAIN`, `TRUSTED_PROXIES`. Portal build: `VITE_API_BASE_URL`, `CATALYST_PORTAL_STORAGE_ORIGIN`. **New, API:** `AI_PROVIDER`,
`AI_MODEL`, `AI_ANTHROPIC_API_KEY`; `AI_PRODUCTION_ROUTE_RULED` stays unset.

**Scheduled jobs:** `editing:uploads-sweep` every 15 minutes; **new:** `ai:sweep` every 15 minutes, `ai:prune` daily. All come with the scheduler that runs already.

**Workers:** **new, a third one:** `queue:work database_ai --queue=ai --tries=1 --timeout=600` (`production-queue-worker.md` §2b). Without it every run waits and is closed as "not started" after
15 minutes.

**Flags, off at deploy:** `member_removal_enabled`, `editing_enabled`, `client_ad_review_enabled`, **new:** `ai_enabled`.

**Before the key is set on staging:** who accepted Anthropic's terms, and when, stands in `docs/compliance/dpa-registry.md`.

**Order for AI:** deploy, worker running, key set, `ai:check` says "worked", flag on, limits set. The page of the limits answers "not found" while the flag is off.

**Checks after the deploy:** the list in `pl-9-plan.md` §16 (portal sign-in, visitor's address, bucket rules, migrations, workers restarted, mails, a 2 GB ad, Safari), and for AI: before a limit is
set a request says "No spending limit is set yet."; one run with INVENTED data works and its cost is in the log; mails are not held up meanwhile; with the flag off there is no button.

## Not run, not read, not proven

- No call to Anthropic; everything in "not proven" above.
- No full suite locally (by rule); the other lock proofs were not run again although `LockProof.php` gained an optional step they do not use. CI runs them.
- No browser spec, no screen.
- The five invented scripts in three languages (Q12): not written. They belong before PL-9.2.
- The audit enumeration (`account-deletion-audit-enumeration.md`) was not regenerated. It has not been since the erasure work, and differs by many lines that are not from this sprint.
- Read in full: the plan, the inventory, `dpa-registry.md`. Read in parts only: `WORKING-PROCESS.md` outside §4, `deploy-log.md`, `tech-debt.md`, `tenancy.md`, `production-queue-worker.md`,
  `feature-flags.md`, `RESUMPTION-TEMPLATE.md`. **The PL-2 plans and reviews of the USPs and the matrix were not read through;** their code and tests were.
- Anthropic's pages on retention, training, terms and the DPA were read through a page reader that summarises, not word for word.

## Deviations from the rules

1. **Two test runs shared one database** (2026-12-13, `pl91_test`): the Portal run passed the ten-minute ceiling and went on in the background while the Editing run started. Both results were thrown away
   and both folders run again in parts, one at a time. My test script now refuses a second run.
2. **Two test runs ended in the background** for the same reason (Portal, Strategy on PostgreSQL 16). The Strategy result is used: nothing else ran on that database meanwhile.
3. The command guard blocked three commands because their TEXT contained the name of the real settings file. Nothing was read.
4. Edits were often made by small scripts instead of the file tools; the break-reverts were made by one script.
5. An agent for web pages was refused by a permission rule; the pages were then read with the page reader directly.

## For the reviewer: decided here

1. A draft is accepted through the same service as typing by hand, so every lock, length and audit row of those applies. A cell holds `source = 'ai'` from then on; a change by hand marks it as the person's.
2. The wave's existing USPs are not sent for a USP draft (they are not on the plan's list). **A draft can therefore repeat one that is already there.**
3. The pretend version refuses production too: sample texts must not stand beside a real brand's work.
4. One run per section at a time, for everybody together. A second person gets the first one's run.
5. An exception raised in the AI module is reported to Sentry without its message (rule 11 of the scrubber).
6. `AI_PROVIDER` defaults to `fake`, so after a deploy with the flag on and nothing set, staging shows sample texts, not an error.
7. An old test of PL-8 (`ClientAdPart2CanaryTest`) went red by chance: it looked for the surname "Vane", and a random first name was Vanessa. Proven by forcing that name; it now looks for the whole word.

## Open questions

1. **Who accepted Anthropic's terms, and when?** Our own rule wants it in the register before the first key is set anywhere, on Pedram's Mac as well.
2. Should the existing USPs be sent with a USP draft, so that it does not repeat them? It is one more line on the list of what goes out, so it is a ruling.
3. The route for production (Q1) stays open.

## Addendum, 2026-12-14 (Stage 2; `pl-9-1-screens-review.md`)

- **What is sent out, for a USP draft, has one line more (ruling R1):** the USPs the wave already has: title, explainer, creative angle and copy line of each. Point 2 of "For the reviewer" and open question 2 are settled by it.
- **One text that is too long no longer makes the whole answer unusable (ruling R2).** It is kept, marked, and cannot be accepted before it fits. A draft on the API has one field more: `too_long`, the names of the fields.
- Matrix drafts are written for empty cells only. `features.ai` is also told to platform admins. The branch in `ScriptBrief.vue` is gone.
