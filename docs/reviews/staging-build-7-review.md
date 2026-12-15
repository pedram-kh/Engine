# Staging phone build 7 (iOS, TestFlight 1.0.0 (7) against staging): review

Prepared 2026-12-15 by the implementing agent (Claude Code), on branch `pl`, from the reviewer's prompt "STAGING PHONE BUILD
7: PREPARE IT. PEDRAM BUILDS AND UPLOADS HIMSELF." Runbook for Pedram: `docs/runbooks/staging-native-build.md`.

**Status: prepared; not built; not uploaded.** The agent cannot archive or upload.

**PROD-DATA RISK: NONE.** Stated before any code. Build scripts, two check scripts, the iOS build number, a settings
example and documents. No migration, no backend change, no screen change, no flag, no setting on any server, nothing that
reaches a server or a database. Production runs `main`; none of this is deployed anywhere by a push.

## 1. Where it started

- `git status -sb`: `## pl`, clean. `git rev-parse HEAD`: `f6bed6caea80765cc6791f4ab88d6363ce65480b`.
  `git rev-list --left-right --count origin/pl...HEAD` after `git fetch origin pl`: `0 0`.
- **CI run 49268952971 at `f6bed6ca` (workflow CI, branch `pl`): completed, success, all ten jobs green:** Backend quick
  (Pint + Larastan); Backend (hermetic Pest + Pest on SQLite); Backend (Pest on PostgreSQL, whole suite); Frontend (lint +
  typecheck + unit); Portal (lint + typecheck + unit + build); E2E main SPA (Playwright); E2E admin SPA (Playwright); E2E
  portal (Playwright); Walks (agency 126, Linux); Walks (creator 146, Linux). The share-sheet chance failure (tech-debt 193)
  did not occur.
- Nothing in `~/pl8-walk` was touched, started, read or rebuilt. No walk stack, no database, no container was used.

## 2. What was read

- **In full:** `CLAUDE.md`; `docs/WORKING-PROCESS.md`; `docs/ACTIVE-PHASE.md`; `deploy-log.md` lines 1 to 150 (WHERE WE
  ARE, STAGING with the entries of 2026-12-07, RULES FOR STAGING, the introduction and the template, which carries the
  build 3 record); the build 6 record (AH-121 entry), the build 5 record, the build 4 CORS record of 2026-11-09, the AH-099
  entry (`FRONTEND_EXTRA_ORIGINS`, `SANCTUM_STATEFUL_DOMAINS`), the AH-103 deploy record with TestFlight 1.0.0 (1);
  `tech-debt.md` rows 179 to 216; the native build parts of `apps/main`: `package.json`, `capacitor.config.ts`,
  `vite.config.ts`, `env.d.ts`, `.env.example`, `.env.native-development`, `scripts/check-no-sourcemaps.mjs`,
  `scripts/check-native-plugins.mjs`, `tools/sentryBuild.ts`, `src/core/observability/initSentry.ts`, the release part of
  `sentryNative.ts`, `ios/App/App/App.entitlements`, the build settings of `project.pbxproj`, `ios/.gitignore`, the root
  `.gitignore`; `.claude/hooks/command-guard.py` (its first 150 lines) and `.claude/settings.json`.
- **Skimmed:** the deploy log's headings and the lines found by searching for TestFlight, build numbers and origins;
  `docs/CURSOR-INSTRUCTIONS.md` (headings only); `tech-debt.md` "Build 3 walk" row 1.
- **Not read:** `docs/PROJECT-WORKFLOW.md`; `docs/reviews/RESUMPTION-TEMPLATE.md`; `docs/reviews/production-line-sprints.md`;
  `tech-debt.md` rows 100 to 178; `docs/feature-flags.md`; `docs/security/tenancy.md`; `docs/02-CONVENTIONS.md`,
  `07-TESTING.md`, `08-DATABASE-EVOLUTION.md`; the titles of `docs/00` to `docs/10`; `pl-9-2-screens-review.md` except two
  searched lines.

## 3. What was found before building

1. **The production Firebase file is committed.** `apps/main/ios/App/App/GoogleService-Info.plist` is in git since
   `0d51aed9` (AH-102), on purpose: the root `.gitignore` says the client config is committed "per the AH-102 plan, Q14".
   The iOS project copies that one path into the app (`project.pbxproj`, "GoogleService-Info.plist in Resources").
   **FLAG for the reviewer:** the prompt says "neither file is ever committed". The production file already is, by an
   earlier ruling. It was not removed (that would break every build and is outside this task). The **staging** file is
   never committed, and a test now fails in CI if the committed file is not production's (§5). The swap by hand in a
   tracked file is tech-debt 217.
2. **A general local settings file exists in `apps/main`** (seen by name only, through `git status --ignored`). Vite loads
   it for every mode, so values in it reach a phone build unless the mode's own file names the same setting. The staging
   example therefore lists every setting the app reads, so the staging file overrides each one.
3. **The phone's Sentry environment** is `production` for the mode `native-production` and `development` for every other
   mode (`initSentry.ts:42`). A staging environment name would need a code change.
4. **Library code in the bundle contains the bare word `localhost`** (a link finder, a URL check, Sentry's frame cleanup), in
   an exploratory staging build. "No localhost" is therefore checked as "no local address with a port"
   (`localhost:8000`, `127.0.0.1:…`, `[::1]:…`, `0.0.0.0:…`), which is how the build 1 record checked it.

## 4. What was built (answers to the prompt, section 2)

- **a. Build number.** `CURRENT_PROJECT_VERSION` 6 to 7 in both configurations (Debug, Release) of
  `ios/App/App.xcodeproj/project.pbxproj`; no other place sets it in the iOS project. Other carriers: `Info.plist` reads it
  (`$(CURRENT_PROJECT_VERSION)`); the phone's Sentry release is read from the app at run time
  (`com.catalystgrowth.platform@1.0.0+7`, `sentryNative.ts`), so it follows by itself; there is no "about" text with a build
  number; the admin Creator app page shows the version only (`app_version` from `App.getInfo().version`), tech-debt "Build 3
  walk" row 1, open, so it cannot show 7. Android `versionCode` stays 6 (PL-10).
- **b. A staging build of its own.** Vite mode `native-staging`; its settings file `apps/main/.env.native-staging`,
  ignored by a new line in the root `.gitignore`; the committed `apps/main/.env.native-staging.example` with the six names
  the app reads (`VITE_APP_NAME`, `VITE_API_BASE_URL`, `VITE_SENTRY_DSN_APP`, `VITE_SENTRY_DSN_MAIN`,
  `VITE_SENTRY_TEST_EVENT`, `VITE_SUPPORT_EMAIL`), a plain comment on each, no value; the script
  `build:native:staging` = every step of `build:native` (`vue-tsc --noEmit`, `vite build`, the `.map` check) in mode
  `native-staging`, then the bundle check and the Firebase check. `build:native` is unchanged (pinned by the spec). The
  production settings file is never named, edited or read.
- **c. The bundle check** `scripts/check-native-bundle.mjs <staging|production> [dir …]`: fails unless the bundle holds the
  target's API address; fails if it holds the other server's API host or a local address; for staging, fails on a Sentry
  DSN without printing it. The addresses live in `scripts/native-targets.mjs` (public names, recorded in the deploy log).
  It also runs on `ios/App/App/public` after `cap sync` (runbook) and, with `production`, is the way back.
- **d. The Firebase check** `scripts/firebase-project.mjs` (`pnpm firebase:project`): prints only the `PROJECT_ID` of the
  file in place, or `unknown`; with `--expect staging|production` it fails loudly ("STOP. DO NOT ARCHIVE THIS BUILD.") unless
  the id is that target's. The staging build runs it with `--expect staging`, so a staging build with the production file
  **fails**. Run on the committed file on 2026-12-15: `catalyst-production-c28e9`.
- **e. Sentry, by name.** Phone: `VITE_SENTRY_DSN_APP` (project catalyst-app); web: `VITE_SENTRY_DSN_MAIN`; test only:
  `VITE_SENTRY_TEST_EVENT`; build time, read from the shell and not from the mode file: `SENTRY_AUTH_TOKEN`, `SENTRY_ORG`,
  `SENTRY_PROJECT`, `SENTRY_URL`, `SENTRY_RELEASE` (source-map upload only with a token). **Recommendation: the DSN empty**
  for build 7, because a non-production phone build reports as "development", not "staging" (finding 3; naming it is a code
  change, tech-debt 218), and staging crashes would mix with production's in catalyst-app. TestFlight keeps its own crash
  reports. The staging check enforces it. Nothing was sent to Sentry.
- **f. Links.** The entitlement (`applinks:platform.catalyst-growth.com`) is left. The runbook says plainly that links do
  not open the app on staging, warns not to tap a production creator link while build 7 is installed, and names what it
  would take later (entitlement, the association file on the staging web host, `APP_LINK_HOST`): a ruling first.
- **g. Sign-in.** Recorded as the colleague's statement of 2026-12-15, not verified by us, proven only when a staging
  creator signs in from build 7. Production's entries by name: `FRONTEND_EXTRA_ORIGINS` with `capacitor://localhost` and
  `https://localhost` (AH-099); `SANCTUM_STATEFUL_DOMAINS` with no bare `localhost` (2026-11-12); the bucket's CORS rule for
  the same two origins (2026-11-09).

## 5. Tests

All Vitest runs: by file, `VITEST_MAX_WORKERS=2`, one at a time, in the foreground, no database (jsdom unit tests; `env |
grep '^DB_'` empty). No Pest, no Playwright (no backend and no screen changed).

| Run                                                                                          | Result                                                                                                         |
| -------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| `pnpm typecheck` (apps/main)                                                                 | exit 0                                                                                                         |
| `pnpm lint` (apps/main)                                                                      | 0 errors, 14 old warnings, none in new files                                                                   |
| `tests/unit/core/native/nativeTargetChecks.spec.ts` (new)                                    | 22 passed                                                                                                      |
| the same with `checkNativePlugins.spec.ts` and `sentryBuild.spec.ts`, after the last restore | 3 files, 42 passed                                                                                             |
| `pnpm build:native:staging`, staging address on the command line, Sentry settings empty      | `.map` ok, bundle **ok**; Firebase **FAIL** (the committed production file is in place, as it must be); exit 1 |
| `pnpm build:native`                                                                          | **not run** (below)                                                                                            |

**`build:native` not run:** it cannot run without Pedram's production settings file, which Vite would open and whose values
(the phone's DSN among them) it would bake into `dist`. Its script text is unchanged and pinned by the new spec.

**The spec** covers: the staging check passes a staging bundle with library mentions of the bare word `localhost`; fails
without the staging address, with the production host, built against production, with each of three local addresses,
with an invented DSN (and does not print it), on an empty folder, on an unknown target; the production check passes a
production bundle with a DSN and fails a staging one or a local address; the Firebase check reads only `PROJECT_ID`,
passes staging for staging, names "the PRODUCTION Firebase file" for staging, fails a missing or unknown id, and the other
way round; **the committed Firebase file is production's**; `build:native` is exactly as before and `build:native:staging`
is its steps plus the two checks; the example names exactly the settings of `env.d.ts` with no value; and
**`git check-ignore -v`** names the rule `apps/main/.env.native-staging` for the staging settings file and no rule for the
example.

**Formatting:** the commit hook (lint-staged, `prettier --write`) re-wraps long lines in the new files and re-aligns the
deploy-log table; the spec is re-run after the commits (session report).

## 6. Break-reverts

| #   | Break                                                                                                         | Seen red                                                                                                                                         | Restored                                                        |
| --- | ------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------- |
| 1   | **2c, the prompt's proof:** `build:native:staging` with the **production** API address as the staging setting | `[native] FAIL`: "does not hold the staging API address …", "holds the production API host platform-api.catalyst-growth.com (1 file(s))"; exit 1 | rebuilt with the staging address: `[native] ok`                 |
| 2   | `build:native:staging` with `http://localhost:8000/api/v1`                                                    | `[native] FAIL`: "holds a local address: localhost:8000"; exit 1                                                                                 | same rebuild                                                    |
| 3   | the other-host rule off (`withOther > 99`)                                                                    | 3 tests red (production host, built against production, the way back)                                                                            | restored; the next run (breaks 4 and 5) had none of these 3 red |
| 4   | the DSN rule off (`withDsn > 99`)                                                                             | 1 test red (the DSN); 4 red in all with break 5 in the same run                                                                                  | restored; the next run (break 6) had only its own test red      |
| 5   | the Firebase check accepts any id                                                                             | 3 tests red; `--expect staging` on the production file exited 0                                                                                  | as 4                                                            |
| 6   | the new `.gitignore` line removed                                                                             | 1 test red (`git check-ignore`)                                                                                                                  | restored; the next run (break 7) had only its own 2 red         |
| 7   | `localhost` dropped from the local-address rule                                                               | 2 tests red                                                                                                                                      | restored; final run 3 files, 42 passed                          |

After the restores: a search of the scripts for each break's text finds none; `git status` shows only the intended files.

**Deviation in break 1 (for the reviewer):** the prompt asks for the production address "in a throwaway settings file".
It was given on the command line instead (`VITE_API_BASE_URL=… pnpm build:native:staging`). The command guard refuses
any shell command that names a settings file other than the two committed examples, so creating and deleting an invented
`.env.native-staging` would have meant working around the guard; that was not done. Vite gives command-line settings
priority over every settings file, so the build takes the same path. No invented file was created, so none had to be
deleted. **For the same reason `git check-ignore` was run inside the spec**, not typed in a shell.

## 7. Not run, not read, not proven

- **Not run:** `pnpm build:native`; `pnpm sync:native`; Xcode archive, validation, upload (the agent cannot); anything on a
  phone; Pest, Playwright, the Audit, Erasure and Tenancy folders (no backend, no table, no audit call, no screen); full
  Vitest (never locally).
- **Not read:** the staging Firebase file (not on this machine as far as the agent knows; never looked for); the
  production settings file; the general local settings file (Vite opened it during the staging builds; every setting
  the app reads was overridden on the command line, so none of its values can be in the bundle, but its content is not
  read); any server.
- **Not proven, only when a staging creator signs in from build 7:** that the staging API accepts the app's origins
  (sign-in, and photo upload through the bucket's CORS); that a push from staging arrives (staging Firebase project, its
  Apple key, the staging server's Firebase key); that the staging admin's Creator app page lists the phone.
- **Not proven at all yet:** that the way-back check (`check-native-bundle.mjs production`) passes a real production
  bundle (it was run only on invented texts in the spec, because `build:native` was not run); that the staging Firebase project's iOS app is `com.catalystgrowth.platform` with the Apple
  key (Pedram's statement of 2026-12-07); that "TestFlight Internal Only" is offered by Pedram's Xcode.

## 8. Breaches and near-misses (all of them)

1. Two shell commands were **refused by the command guard** before running, because their text named a settings file:
   an `ls` that included `apps/main/.env*` (listing the app folder), and a `grep` whose pattern held `.env`. Nothing ran,
   nothing was read. Both were rewritten without the name.
2. `git status --ignored --porcelain apps/main` printed the **names** of the ignored settings files in `apps/main` (names
   only, no content). Done to learn whether a general settings file exists (finding 2).
3. During the exploratory build and the four builds of §5 and §6, **Vite opened `apps/main`'s general local settings
   file** (it does so for every mode). Its values were overridden on the command line for all six names the app reads.
4. An exploratory search of the built bundle printed five 80-character fragments of library code around the word
   `localhost`. The bundle was built with every Sentry setting empty; no value of Pedram's was in it.
5. All edits were made with the file tools. The only other writer is the commit hook's formatter.

## 9. For Pedram

The steps, in order, are the runbook's sections 1 to 8. The deploy log records build 7 as "prepared; not built; not
uploaded" until he reports.

---

## Addendum 2026-12-15: CI red at `04cf49d1`; the staging build script reordered

Written by the implementing agent, from the reviewer's ruling relayed by Pedram. The sections above are unchanged.

**PROD-DATA RISK: NONE.** The order of three read-only checks in one build script, one spec line, documents. No server,
no database, nothing deployed.

**What happened.** CI run 49577073312 at `04cf49d1` (the tip of the three build 7 commits): Frontend (lint + typecheck +
unit) **red**, one test of 7,399: `apps/main/tests/unit/architecture/sentry-source-inspection.spec.ts:153`, "every build
script runs the .map check after vite build". It requires every `build` and `build:*` script to **end** with
`node scripts/check-no-sourcemaps.mjs`; `build:native:staging` (commit `7a15df4c`) ran the bundle check and the Firebase
check after it. A failure every time, not by chance; not the share-sheet failure of tech-debt 193. Seen at the start of
the build 7 session, before anything was installed, copied or built. Other jobs at that moment: Backend quick, Portal,
Walks creator 146, Walks agency 126 green; Backend hermetic + SQLite, Backend PostgreSQL, E2E portal running; E2E main and
E2E admin skipped.

**Why it was missed.** The full `apps/main` unit suite was not run before the push of `04cf49d1`. §5 ran the new spec
and two neighbouring files only; §7 says "full Vitest (never locally)". The architecture folder, which holds the test that
pins every build script, was not run.

**The ruling and what was built.**

- The test is **not** changed. `build:native:staging` is now: `vue-tsc --noEmit`, `vite build --mode native-staging`,
  `check-native-bundle.mjs staging`, `firebase-project.mjs --expect staging`, and **last** `check-no-sourcemaps.mjs`. All
  three checks still run; any one failing stops the build. `build:native` and the other build scripts are unchanged.
- `tests/unit/core/native/nativeTargetChecks.spec.ts` pins the new order (it pinned the old text exactly).
- Runbook section 4: the "last lines must be" block in the new order (`[native] ok …`, `catalyst-staging-2eba3`,
  `[sentry] ok …`). Runbook section 1: `git pull` replaced by `git fetch origin pl` and
  `git rev-list --left-right --count origin/pl...HEAD` must print `0 0` (on this Mac `pl` has no tracking branch set; the
  tracking settings were not changed).
- `CLAUDE.md`, "Push and CI": one line, as ruled: a change to `package.json` scripts runs the whole unit suite of that app
  before a push.

**FLAG for the reviewer: the new CLAUDE.md line meets `docs/WORKING-PROCESS.md` §4.1 item 1** ("The full Pest, Vitest and
Playwright suites are never run locally", after two machine freezes; item 4: Vitest only by file or folder, two workers).
`CLAUDE.md` says the repository documents win where they differ. The line was added as ruled; it does not say how the
whole suite is run. Not decided by the agent. For this push the agent followed §4.1 and the ruling's item 3 (the
architecture folder at least): the whole `apps/main` unit suite was **not** run locally; CI runs it.

**Tests** (each through pnpm, `VITEST_MAX_WORKERS=2`, one at a time, in the foreground; no database, `DB_*` empty):

| Run                                                                                               | Result                                                     |
| ------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| `tests/unit/architecture` (folder)                                                                | 81 files, 1,074 passed                                     |
| `tests/unit/core/native` and `tests/unit/core/observability` (folders; the new spec in the first) | 9 files, 111 passed                                        |
| `pnpm typecheck` (apps/main)                                                                      | exit 0                                                     |
| `pnpm lint` (apps/main)                                                                           | 0 errors, the same 14 old warnings, none in a changed file |
| after the restore: `sentry-source-inspection.spec.ts` and `nativeTargetChecks.spec.ts`            | 2 files, 40 passed                                         |

The four spec files that read `apps/main/package.json` are all in those folders.

**Break-revert.** Break: in `package.json`, the `.map` check moved back before the Firebase check (not last). Seen red:
`sentry-source-inspection.spec.ts`, "every build script runs the .map check after vite build", 1 failed, 17 passed, the
same assertion as in CI. Restored from a copy taken before the break; the script line read back in the new order; both
specs 40 passed; `git status` showed only the four intended files (this addendum was written after).

**Not run, not proven.** The whole `apps/main` unit suite locally (above). `pnpm build:native:staging` in the new order
was not run here; it runs in the build steps after the push, from the new tip. CI at the new tip: after the push.

---

## Addendum 2026-12-15 (second): the video picker's sync files, the plugin check, the build steps so far

Written by the implementing agent, from the reviewer's second ruling relayed by Pedram. Earlier sections unchanged.

**PROD-DATA RISK: NONE.** Files `cap sync` writes into the native projects, a read-only check script and its spec,
documents. No server, no database, nothing deployed.

**Build steps run, from tip `59b1e66f` (CI run 49582837371, completed, success, all ten jobs green: Backend quick,
Backend hermetic + SQLite, Backend PostgreSQL, Frontend, Portal, E2E main, E2E admin, E2E portal, Walks agency 126,
Walks creator 146).** `git fetch origin pl`; HEAD = origin/pl = `59b1e66f`, `0 0`; clean. `pnpm install` in `apps/main`:
exit 0. The production Firebase file copied to `~/catalyst-firebase/production/` (byte-identical to the committed file,
`cmp`); the staging file copied into place; `pnpm firebase:project`: `catalyst-staging-2eba3`.
`pnpm build:native:staging`: exit 0, last lines `[native] ok: dist holds the staging API address, not the production
one, and no local address`, `catalyst-staging-2eba3`, `[sentry] ok: no .map files under dist`, no `FAIL`.
`pnpm sync:native`: exit 0, but **two** `ok` lines where the runbook said three, and `cap sync` **changed three tracked
files**. The agent stopped there, restored the production Firebase file (`pnpm firebase:project`:
`catalyst-production-c28e9`) and reported.

**Ruling 1, the count.** The two scripts print one line each; "three" was the runbook's error. Corrected in section 4,
with the two lines quoted and a stop if `cap sync` changes a tracked file.

**Ruling 2, the three files**, committed alone and locally as `362e69f7` before any archive:
`ios/App/CapApp-SPM/Package.swift` (the `CapawesomeCapacitorFilePicker` package and product),
`android/capacitor.settings.gradle` and `android/app/capacitor.build.gradle` (the `:capawesome-capacitor-file-picker`
project). Each only adds the video picker plugin `@capawesome/capacitor-file-picker` 8.1.1. **Android: these two files
were synced and committed, but no Android build was made or tried (PL-10).**

**Why the files were never committed in PL-6.3.** As read: PL-6.3 (`108421eb`, 2026-12-04) added the plugin to
`apps/main/package.json` and `pnpm-lock.yaml` only. Its review (`pl-6-3-review.md` §"Not run") says the native app and a
real phone were not run, and its merge checklist (`production-line-sprints.md`, PL-6.3) defers "`pnpm install`, then
`cap sync`, then a new native build" to a later phone build. No `cap sync` was run in that chunk, so the files it writes
were never produced, and nothing failed: the plugin check knew only Sentry, and the web build does not use those files.
No phone build was made from `pl` after that until build 7 (build 6, the last one, is from `main`). The cost of the gap:
a phone build from the committed files would have had no native picker and fallen back to the web input silently.

**Ruling 3, read and reported.**

- **Usage texts.** The plugin's iOS code (`ios/Plugin/FilePicker.swift`, read) picks videos with `PHPickerViewController`
  on iOS 14 and later, and `UIImagePickerController` only below 14; the app's minimum is iOS 15.0
  (`IPHONEOS_DEPLOYMENT_TARGET`, and `.iOS(.v15)` in `Package.swift`), so only the PHPicker path runs. PHPicker runs out
  of the app's process and asks for no photo-library permission; the plugin's README says picking needs no permission because
  the system presents the picker. It never saves to the library, so no "add to library" text is needed. All three texts that could matter are
  already in `ios/App/App/Info.plist`, non-empty, since `e3dbea9b` (build 2): `NSPhotoLibraryUsageDescription`,
  `NSCameraUsageDescription`, `NSMicrophoneUsageDescription` (recording uses the web input with the camera). **None
  missing; no change.** Not proven on a device: Apple's validation and the picker on a phone (Xcode step, runbook §8.7).
- **The plugin check did not know the picker; it does now.** `scripts/check-native-plugins.mjs` (run by `sync:native`)
  also fails unless `Package.swift` has the picker's package entry, its folder exists, and the product is linked, and the
  Android settings and build file include `:capawesome-capacitor-file-picker` with an existing folder. Its `ok` line ends
  "; video picker present in both"; the `FAIL` header names the picker too. The spec copies the picker's folders into its
  passing tree and adds five cases (a literal pin of the names; Swift entry missing; path missing; product not linked;
  Android not included), the missing-entry cases as exact lists, so each proves only its own problem.

**Tests** (through pnpm, `VITEST_MAX_WORKERS=2`, one at a time, foreground, no database):

| Run                                                                    | Result                                                             |
| ---------------------------------------------------------------------- | ------------------------------------------------------------------ |
| `checkNativePlugins.spec.ts`                                           | 15 passed                                                          |
| `tests/unit/core/native` and `tests/unit/core/observability` (folders) | 9 files, 116 passed                                                |
| `node scripts/check-native-plugins.mjs` on the repo                    | the new `ok` line, exit 0                                          |
| `pnpm typecheck`, `pnpm lint` (apps/main)                              | exit 0; 0 errors, the same 14 old warnings, none in a changed file |

**Break-reverts.**

| #   | Break                                                                       | Seen red                                                                                                         | Restored                                                               |
| --- | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| 1   | the three sync files as they were before `362e69f7` (the real missing sync) | `[sentry] FAIL`, four problems naming the picker (Swift entry, product, Android settings, Android build); exit 1 | `git restore`; check `ok`, exit 0; the three files not in `git status` |
| 2   | the call to the picker check commented out                                  | spec: the four picker failure cases red, 11 passed                                                               | from a copy taken before; no `BREAK` left; 15 passed                   |

**Ruling 5:** runbook §8 step 7, one video upload from the phone by a staging creator; **not proven** until Pedram reports.

**Ruling 6:** `CLAUDE.md`, one line: a chunk that adds a native plugin runs `cap sync` and commits what it changes.

**Not run, not proven.** Any Android build. Xcode archive and validation (Pedram). The picker, sign-in, push and the
admin listing on a phone. `sync:native` was not re-run after the check changed; the check itself was run on the repo.
