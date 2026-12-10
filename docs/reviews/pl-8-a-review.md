# PL-8 Stage 2 Session A — the PL-7 review player moves into `packages/client-view` (RQ10)

Session date 2026-12-10. Implementing agent: Claude Code. Branch `pl`. Start: `f92e0c47` (equal to `origin/pl`, clean).
Commits: `8d43a745` (R.5.12), `7a37a2eb` (the move), and the commit that adds this file and the deploy-log row.

**PROD-DATA RISK: NONE.** No row of any database is written, changed or removed by this session. The move is frontend only
(files moved, one adapter, strings moved between locale files). The one backend change (R.5.12) edits the `down()` of
`2026_12_09_100403_add_parent_id_to_editing_comments_table`, a PL-7.3 migration that has run only locally and in CI (deploy log:
nothing of PL-7 is deployed; staging is still `d710c0cf`), so it is not frozen; `up()` is unchanged, and `down()` is schema only.

## 1. What moved, what stayed, and why

Moved with `git mv` (history follows) from `apps/main/src/modules/editing/review/` to `packages/client-view/src/player/`:

| File                   | Moved?                                      | Why                                                                                                                                      |
| ---------------------- | ------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `ReviewPlayer.vue`     | moved                                       | The player itself; the portal will show it. Its two calls (play, download) now go through the adapter.                                   |
| `DrawingLayer.vue`     | moved                                       | Draws a comment's shapes over the picture; no call, no app import.                                                                       |
| `DrawingTools.vue`     | moved                                       | The drawing toolbar under the player (agency draws; the portal client will draw too, RQ8).                                               |
| `CommentComposer.vue`  | moved                                       | Writes a time-pinned comment; its one call goes through the adapter.                                                                     |
| `CommentList.vue`      | moved                                       | The comment list with its filter; passes the adapter to the replies.                                                                     |
| `ReplyThread.vue`      | moved                                       | Replies under a comment; its three calls (add, edit, remove a reply) go through the adapter.                                             |
| `EarlierComments.vue`  | moved                                       | The earlier version's comments, folded; its one call goes through the adapter.                                                           |
| `reviewMath.ts`        | moved, unchanged (R100)                     | Pure helpers used by the parts above; the agency pages and `DecisionPanel` import them from the package.                                 |
| `reviewMath.spec.ts`   | moved to `packages/client-view/tests/unit/` | Only its import path changed (31 tests).                                                                                                 |
| `DecisionPanel.vue`    | **stayed**                                  | The agency's Approve / Ask for changes. The client's decision in the portal is a different action with different rules (Session B).      |
| `ReviewDetailsTab.vue` | **stayed**                                  | Shows the file name, uploader and decider names, which a client must never see.                                                          |
| `ReviewScriptTab.vue`  | **stayed**                                  | Reads the agency's script shape (`jobView` `scriptBlocks`, `scriptLanguages`); what the portal shows as script is an open question (§8). |

New files:

- `packages/client-view/src/player/api.ts` — the adapter interface `ReviewPlayerApi` (§2).
- `packages/client-view/src/player/index.ts` — the separate entry `@catalyst/client-view/player` (added to the package's `exports`).
- `packages/client-view/src/player/i18n.ts` and `src/player/locales/*.json` (24) — the player's own strings, `cv.player.*`.
- `packages/client-view/src/player/util.ts` — `newRequestId` and `followLink`, copied unchanged from main's `jobView.ts` (main keeps
  its own copies for its other pages).
- `apps/main/src/modules/editing/review/agencyReviewPlayerApi.ts` — the agency adapter: each method calls the same `editingApi` method
  as before, with the agency id the page already had; `errorKey` is the same `editingErrorKey`.
- `apps/main/src/modules/editing/review/useReviewPlayerStrings.ts` — merges `cv.player.*` into main's i18n; the two pages wait for the
  first merge before they load, so the player never paints with a missing string.

Changed in place: `AgencyReviewPage.vue` and `EditorRevisionPage.vue` (imports from the package, pass `:api` instead of `:agency-id`,
wait for the strings before loading; the editor page's ready condition also names `playerApi`, which is null exactly when the agency
id is null), `DecisionPanel.vue` (imports `changesBlocked` from the package).

Why the strings are in their own files and not in the package's main `src/locales/*.json`: the portal already loads the package's main
locale files, so putting 64 player strings there would have grown the portal bundle although the portal does not show the player
yet. In their own files beside the player, only an app that imports `@catalyst/client-view/player` bundles them (§5, bundle sizes).

New dependency, stated: `vuetify` becomes a peer dependency and a dev dependency of `packages/client-view` (`^3.7.6`, resolving to the
same 3.12.5 store copy every app uses; lockfile +3 lines). The moved parts draw with Vuetify components, which the apps' Vite plugin
imports into each file; the package needs Vuetify resolvable for that. No other dependency was added.

## 2. The adapter, in plain words

The player parts never call an app's API client any more. The page gives them one object, the adapter, with eight methods:
play a version, download a version, read a version's comments, add a comment, add a reply, edit a reply, remove a reply, and turn a
refusal into the sentence key to show. The agency's adapter does exactly what the parts did before (same calls, same paths, same
bodies; the request lists in §4 are identical).

How the Session B portal adapter fits: it will implement the same eight methods over the portal's own routes (the client batch item
routes in `pl-8-2-review.md`). The parts hand it ids they were given (a version id, a comment id, a reply id); the portal adapter maps
the version id to its batch item itself, so the parts need no portal knowledge. `download` can be refused or left out of the portal
screen by the page (the page decides what to show), and `errorKey` maps the portal's error codes to its own keys.

## 3. Strings

64 keys are used by the moved parts. Their text moved into `packages/client-view/src/player/locales/<locale>.json` for all 24 locales,
taken from commit `f92e0c47` by script and written unchanged (machine-written translations, as they were in PL-7; none rewritten).
New keys: `app.editing.review.X` became `cv.player.X`; `app.editing.job.cannotPlay` became `cv.player.player.cannotPlay`;
`app.editing.thread.former` became `cv.player.former`.

- 60 keys were used only by the moved parts and were removed from main's 24 `app.json` files.
- 4 keys are also used by parts that stayed, so main keeps them and the package has its own copy: `app.editing.job.cannotPlay`
  (AdCard, DeliverablesView, EditingClipTile, `pl71Keys.spec.ts`), `app.editing.review.comments.cancel` (DecisionPanel),
  `app.editing.review.player.noVersion` (AgencyReviewPage), `app.editing.thread.former` (four agency files).
- 16 locale strings are the same as English by design (they were already allowed in main); they were added to the package's
  `same-by-design.json` (for example `de:player.player.pause` "Pause").
- `tests/unit/playerMovedText.spec.ts` compares every moved key's text, per locale, with `player-moved-text.json` (read from git at
  `f92e0c47`), and checks that the package's main entry and main locale files hold nothing of the player. `locales.spec.ts` now checks
  the player's files the same way as the package's other strings (24 locales, same keys and placeholders, no plural pipe, not English).

## 4. Proof: before (at `f92e0c47`) and after (at `7a37a2eb`'s working tree)

Throwaway services, all named `pl8a-`: PostgreSQL 17 `pl8a-pg17` (database `pl8a_e2e` for the specs; `pl8a_base_e2e` template and its
copy `pl8a_shots_e2e` for the pictures), `pl8a-pg16` and `pl8a-pg18` (R.5.12), MinIO `pl8a-minio`, mail catcher `pl8a-mail`. The
evidence (pictures, HTML, request lists) is kept outside the repository, in the session's scratch folder.

### 4.1 PL-7 browser specs, each alone, foreground

| Spec                        | Before   | After    |
| --------------------------- | -------- | -------- |
| `pl73-review` (pl73 config) | 7 passed | 7 passed |
| `pl72-ads` (pl72 config)    | 6 passed | 6 passed |
| `pl71-editor`               | 3 passed | 3 passed |
| `pl71-admin`                | 2 passed | 2 passed |
| `pl71-noworkspace`          | 4 passed | 4 passed |
| `pl71-walkfixes`            | 3 passed | 3 passed |
| `pl71-mails`                | 1 passed | 1 passed |

### 4.2 Pictures (46 per pass: 23 states, at 1600 and 390)

States: agency review page — no comments (Filip), composer open (Filip), comments with replies, more replies opened, drawing shown,
script tab, details tab (Emil), earlier comments folded, opened, and the earlier drawing shown as a ghost (Dana), decided ad (Hana);
editor revision page — Edna on Hana's round, ads 1 to 3, a jump to a comment, a reply box open; Eli on Dana's round, ads 1 to 3,
earlier comments opened, the earlier drawing as a ghost. All in English.

Two before passes were taken (`before`, `before2`) to see what changes between two runs of the same code.

| Result, after against before          | Pictures                                                                                                                                                                                                                              |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0 pixels differ                       | 36                                                                                                                                                                                                                                    |
| 5 px, one spot at x 344, y 240 (1600) | `editor-dana-ad1`, `editor-dana-ad1-earlier-ghost` — the same 5 px differ between `before` and `before2`; after equals `before2` there (0 px)                                                                                         |
| 15 px, x 312–314, y 276–287 (1600)    | `agency-dana-earlier-folded`, `-earlier-open`, `-ghost` — the left edge of the V1 version pill; anti-aliasing of the same pill (read enlarged, no visible change); `before`/`before2` show the same kind of 8 px spot on Filip's pill |
| ~1602 px, a 264 × 21 px strip (390)   | `agency-dana-earlier-folded`, `-earlier-open`, `-ghost`, `agency-filip-composer`, `agency-filip-nocomments` — the tab row "Comments · Script · Details" sits about 6 px further left                                                  |

The tab row: it is the agency page's own `v-tabs` (it did not move). Vuetify's tab strip settles at one of two positions on a 390 px
screen depending on timing. Both positions are in the before passes: Emil's replies picture shows it on the left in `before` and on the
right in `before2` (1618 px differ between the two before passes, same strip). The after pass happened to land on the left for these
five pictures. Harmless: same text, same tabs, a timing state that the old code shows too.

Every pair was read: all 46 pairs side by side on 14 sheets (reduced size), and every differing area cropped and read enlarged.
Nothing else differs.

### 4.3 Rendered HTML (46 per pass)

All 46 files differ only in scoped-style ids (`data-v-<hash>`): with those removed, all 46 are byte-identical. Exactly seven ids
changed, one for each moved component (Vue derives the id from the file's path, which changed): before `2d83e6d7`, `6d8422cb`,
`7842382f`, `7c9fe7dd`, `bb061dd7`, `c51f8221`, `df7f1a45`; after `0d88aac9`, `404fc40b`, `6170ddef`, `73ea246e`, `aa00fc75`,
`daf4c27a`, `fc083daf`. No generated input id or class hash differs. Storage links were cut from the HTML before saving.

### 4.4 Requests, one scripted pass on the agency review page (open, play, add comment, reply, draw, decide)

20 requests (method and path), the same in the same order before and after. Two differences, both explained: the id in the reply's
path (`comments/<id>/replies`) is the comment the pass itself just created, new in every run (it also differs between `before` and
`before2`); and the browser's second media byte-range fetch of the video (not an API call) lands just before or just after the
script's "play" marker line, timing of the video element. With marker lines removed and the new comment id masked, before, before2 and
after are identical.

### 4.5 Unit tests, types, lint, builds

| Check                                                                        | Result                                                                                                                          |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Vitest `packages/client-view` (whole package)                                | 159 passed, 8 files (includes the moved `reviewMath.spec.ts`, 31; new `playerMovedText.spec.ts`, 26; `locales.spec.ts`, now 48) |
| Vitest `apps/main` `src/modules/editing`                                     | 232 passed, 16 files                                                                                                            |
| Vitest `apps/main` `src/core/i18n`                                           | 402 passed, 20 files                                                                                                            |
| Vitest `apps/main` `tests/unit/architecture`                                 | 1069 passed, 81 files (includes `walk-new-routes`, `i18n-used-keys-resolve`, `noTemplateRefInVFor`)                             |
| Vitest `apps/portal` (whole app, includes `architecture/isolation.spec.ts`)  | 224 passed, 18 files                                                                                                            |
| vue-tsc: package, `apps/main`, `apps/portal`                                 | no error                                                                                                                        |
| ESLint: package, `apps/main` (whole app), `apps/portal`                      | no error (main: 14 old warnings, none in a touched file)                                                                        |
| Prettier on every touched file                                               | clean                                                                                                                           |
| Portal build (`vite build`), before (clean worktree at `f92e0c47`) and after | **identical**: 96 files, 5,653,820 bytes both, `diff -r` empty                                                                  |

### 4.6 Walk baselines

The agency (126) and creator (146) walk baselines were not re-recorded; `docs/reviews/walk-linux-baselines` is untouched. No new
page: no route was added, and the `walk-new-routes` test passes.

### 4.7 Break-reverts

| Break                                                                               | Seen red                                                                                                                                              | Restored                                                                    |
| ----------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------- |
| `src/player/locales/de.json`: `player.player.pause` "Pause" → "Pausieren"           | `playerMovedText.spec.ts`: 1 failed (de), naming `cv.player.player.pause (was app.editing.review.player.pause)`                                       | yes; 159 passed                                                             |
| `src/player/util.ts`: added `export { formatDay } from '@/modules/editing/jobView'` | `static.spec.ts`: 2 failed ("imports only vue, vue-i18n, @catalyst/api-client and its own files"; "names no agency module…"); package vue-tsc: TS2307 | yes; tests and vue-tsc clean, `git status` showed only the intended changes |

Noted: the portal isolation test stayed green under the second break. It checks the portal's own imports, and the portal does not
import the player; the package's own `static.spec.ts` and vue-tsc are the guards that went red.

R.5.12 break-reverts (recorded here, ruling R.5.12, tech-debt 179):

| Break                                                          | Seen red                                                       | Restored |
| -------------------------------------------------------------- | -------------------------------------------------------------- | -------- |
| The old `down()` (foreign key dropped by name on every driver) | SQLite PL round trip in `StrategySchemaTest`: RuntimeException | yes      |
| The SQLite skip put back into `StrategySchemaTest`             | `PlMigrationListTest` "R.5.11 and R.5.12…": 1 failed           | yes      |

R.5.12 runs: SQLite `StrategySchemaTest` + `PlMigrationListTest` 12 passed; PostgreSQL 16.15 (`pl8a-pg16`, `pl8a_test`) and 18.7
(`pl8a-pg18`, `pl8a_test`): `StrategySchemaTest` 10 passed, `PlMigrationListTest` 2 passed on each. Pint and Larastan clean on the
four files. Tech-debt 179 closed.

### 4.8 Before a push

Audit, Erasure and Tenancy folders: SQLite — Audit 50 passed, Erasure 341 passed and 1 skipped, Tenancy 41 passed; PostgreSQL 17
(`pl8a-pg17`, throwaway `pl8a_aet_test`, created and dropped this session), file by file — Audit 50, Erasure 342, Tenancy 41 passed.
CI run 48473739626 (the push before this session, at `f92e0c47`): green, all ten jobs.

## 5. Bugs and oddities seen, not fixed (nothing else of the player was changed)

- `ReplyThread.vue` makes its own request id (`reply-<time>-<random>`), unlike the composer's 24-hex id from `newRequestId`. Both
  work; left as it was.
- On the 390 px pictures the app bar is drawn half-way down the full-page picture and some pictures cut the video under it (e.g.
  `agency-dana-ghost-1600` shows the header above the app bar). This is the full-page screenshot of a fixed app bar, in before and
  after alike; not a page bug, as far as can be told.

## 6. Not run, not read, not proven

- **Not proven:** the player in another language in a real browser. All pictures are in English; the 24-locale text is proven by the
  text test only. A new possible difference: if the language is switched **while** the review page is open, the player's lines for
  the new language load a moment later than the page's other lines (they come from their own file), so for that moment they show
  in English. Before the move they arrived with the page's own strings. Not seen, not measured (tech-debt 183).
- **Not run:** the full Vitest, Pest and Playwright suites (CI runs them); the portal browser specs (the portal did not change and its
  build is byte-identical); the agency and creator walks (CI job `walks`); `apps/main` `vite build` (main's vue-tsc, lint and unit
  tests ran).
- **Not read in full:** `docs/PROJECT-WORKFLOW.md`, `docs/reviews/RESUMPTION-TEMPLATE.md`, `docs/reviews/production-line-sprints.md`,
  `docs/feature-flags.md`, `docs/security/tenancy.md`, `docs/02-CONVENTIONS.md`, `docs/07-TESTING.md`,
  `docs/08-DATABASE-EVOLUTION.md`; `docs/tech-debt.md` rows 100 onward only 177 to 181; `docs/runbooks/deploy-log.md` only "WHERE WE
  ARE". Read in full: `CLAUDE.md`, `docs/CURSOR-INSTRUCTIONS.md`, `docs/WORKING-PROCESS.md`, `docs/ACTIVE-PHASE.md`,
  `docs/reviews/pl-8-plan.md`, `docs/reviews/pl-8-2-review.md`, `docs/reviews/pl-7-3-review.md`.

## 7. Breaches and departures, listed

- A shell here-document was used to write a scratch script (`pass.sh`), and `seed-base.sh` holds one; `sed -i` was used on two scratch
  files (`run-spec.sh`, `shots.config.ts`). Scratch only, outside the repository; repository files were edited with the file tools.
- The 24 package locale files, the 24 main `app.json` files, `same-by-design.json` and `player-moved-text.json` were written by a script
  (a file tool for 98 JSON files was not practical); the script copied text from `git show f92e0c47` and refused to run if a file's
  formatting would change; the text test proves the result.
- One evidence pass ran past ten minutes and the tool moved it to the background; it was stopped by its task id and no process of it
  was left. That pass was discarded and rerun in the foreground.
- Test runs on this machine overlapped in time with another project's test runs (other ports and databases, not started by this
  session); recorded because the rule asks for one run at a time.
- The PostgreSQL Audit, Erasure and Tenancy files ran one after another from one shell command (one Pest process per file), not
  from a new shell for each file.
- One command tried to write a scratch list to `/tmp/x`, which is a directory; it failed and wrote nothing.

## 8. Open questions for Session B

1. The portal adapter: `download` — does the client get a download button (the agency has one)? The page can hide it; the adapter needs
   a method either way.
2. The script tab and details tab stayed in the agency app. What does the portal show beside the player: the script (which shape?),
   nothing, or a client-safe summary?
3. `@catalyst/api-client` is imported at run time by the moved parts (editing types, `EDITING_COMMENT_LIMITS`, drawing constants) but is
   only a dev dependency of the package (tech-debt 182). Make it a peer dependency when the portal imports the player?
4. The client's own decision (approve, ask for changes) is not `DecisionPanel`; Session B writes the portal's own panel.
5. Comment types for the portal: are the client's comments and the agency's in one list (as `CommentList` shows them), with who wrote
   each shown the same way?
