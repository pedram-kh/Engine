# Staging phone build (iOS): TestFlight 1.0.0 (7) against the staging servers

Written 2026-12-15 by the implementing agent, for Pedram. Review: `docs/reviews/staging-build-7-review.md`.

**What this is.** The creator phone app (iOS), version 1.0.0, build **7**, pointed at the **staging** servers, uploaded to
TestFlight so that the team can test the app against staging. Build 6 is the last upload and points at production.

**Rules for build 7.**

- TestFlight only. **Never submitted to App Store review.** Never given to an external tester group.
- Built from the tip of branch `pl` that carries build number 7.
- The production settings file (`.env.native-production`) is never edited for it. Staging has its own settings file.
- The production Firebase file is never used for it; the staging Firebase file is never committed.
- Android is not part of it (PL-10).

Every command below is typed in Terminal. Run them one at a time, in order, and read what each prints. Where a step says
"must print", stop if it prints anything else and send the screen to the reviewer.

---

## 1. Start in the repository, on `pl`, clean

```bash
cd ~/Desktop/PROJECT/Catalyst-Engine
```

```bash
git checkout pl
```

```bash
git fetch origin pl
```

```bash
git rev-list --left-right --count origin/pl...HEAD
```

Must print `0 0` (the Mac's `pl` is exactly the pushed `pl`). Anything else: stop. Not `git pull`: on this Mac `pl` has no
tracking branch set, so `git pull` stops with an error; do not change the tracking settings to make it work.
(Corrected 2026-12-15, build 7.)

```bash
git status
```

Must print "nothing to commit, working tree clean". Then go into the app's folder; every later command runs there.

```bash
cd apps/main
```

```bash
pnpm install
```

---

## 2. The staging settings file

Make your own copy of the committed example. The copy is never committed (git ignores it).

```bash
cp .env.native-staging.example .env.native-staging
```

```bash
open -e .env.native-staging
```

Fill in, and save:

| Setting                  | What to write                                            | Where the value comes from                                                                |
| ------------------------ | -------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `VITE_APP_NAME`          | `Catalyst`                                               | The same as in your production file.                                                      |
| `VITE_API_BASE_URL`      | `https://api-stage.engine-c.com/api/v1`                  | The staging API address (deploy log, first staging deployment, 2026-12-07).               |
| `VITE_SENTRY_DSN_APP`    | nothing, leave empty                                     | Build 7 sends nothing to Sentry (section 9).                                              |
| `VITE_SENTRY_DSN_MAIN`   | nothing, leave empty                                     | Not used inside the phone app; empty so that no value from another settings file gets in. |
| `VITE_SENTRY_TEST_EVENT` | nothing, leave empty                                     | Only for a crash-reporting test.                                                          |
| `VITE_SUPPORT_EMAIL`     | nothing (the app then shows support@catalyst-growth.com) | Optional.                                                                                 |

The build checks the API address for you: it fails if the bundle does not hold the staging address, or holds the
production address or a `localhost` address, or holds a Sentry address.

---

## 3. The staging Firebase file in place, the production one kept safe

The iOS app takes its Firebase file from `ios/App/App/GoogleService-Info.plist`. **The production file is committed in
git there** (on purpose since AH-102), so git can always give it back. For a staging build the staging file is put in its
place by hand, and the production file is put back right after the upload (section 7).

**Keep a copy of the production file outside the repository:**

```bash
mkdir -p ~/catalyst-firebase/production ~/catalyst-firebase/staging
```

```bash
cp ios/App/App/GoogleService-Info.plist ~/catalyst-firebase/production/
```

**Get the staging file:** Firebase console, project **catalyst-staging-2eba3**, Project settings, Your apps, the iOS app
`com.catalystgrowth.platform`, download `GoogleService-Info.plist`. Move it into `~/catalyst-firebase/staging/` with
exactly that name (a browser may save it as "GoogleService-Info (1).plist": rename it). If you still have the file you
used for the staging app on 2026-12-07, that is the same file.

**Put it in place:**

```bash
cp ~/catalyst-firebase/staging/GoogleService-Info.plist ios/App/App/GoogleService-Info.plist
```

**The one-line check** (prints the Firebase project of the file now in place, nothing else):

```bash
pnpm firebase:project
```

Must print `catalyst-staging-2eba3`. If it prints `catalyst-production-c28e9`, the production file is still in place.

From now until section 7, `git status` shows `ios/App/App/GoogleService-Info.plist` as changed. **That is the staging file:
never commit while it shows**, and tell the implementing agent if you hand the Mac to a session in between.

---

## 4. Build and copy into the iOS project

```bash
pnpm build:native:staging
```

It takes about a minute. The last lines must be, in this order:

```
[native] ok: dist holds the staging API address, not the production one, and no local address
catalyst-staging-2eba3
[sentry] ok: no .map files under dist
```

and no line with `FAIL` or `ELIFECYCLE`. A `FAIL` line says what is wrong (the address, the Firebase file, or a `.map`
file). The `.map` check runs last, as in every other build script (order corrected 2026-12-15, build 7).

```bash
pnpm sync:native
```

Must end with these two `ok` lines (corrected 2026-12-15; it said three):

```
[sentry] ok: no .map files under ios/App/App/public, android/app/src/main/assets/public
[sentry] ok: Sentry plugin present in the iOS package and Android settings, pin exact; video picker present in both
```

and `git status` must show no changed file other than the staging Firebase file. If `cap sync` changes
`ios/App/CapApp-SPM/Package.swift` or the two Android `capacitor*.gradle` files, stop: a plugin's wiring is not committed.

The same address check on the copy inside the iOS project:

```bash
node scripts/check-native-bundle.mjs staging ios/App/App/public
```

Must print `[native] ok: ios/App/App/public holds the staging API address, ...`.

---

## 5. Archive, validate, upload

Right before archiving, the Firebase check once more:

```bash
pnpm firebase:project
```

Must print `catalyst-staging-2eba3`.

```bash
pnpm cap open ios
```

In Xcode:

1. Click the blue **App** project, target **App**, tab **General**: read **Version 1.0.0** and **Build 7**. Anything else:
   stop.
2. At the top, choose the device **Any iOS Device (arm64)**.
3. Menu **Product, Archive**. The Organizer opens with the new archive.
4. **Validate App**, with the defaults. It must end without an error. (The Sentry dSYM warning seen on build 6, tech-debt
   row 34, may come again; it is known.)
5. **Distribute App.** If Xcode offers **TestFlight Internal Only**, choose it: a build uploaded that way can never be
   submitted to review or given to external testers. Otherwise choose **App Store Connect**, then **Upload**.
6. Wait for "Uploaded". Apple then processes the build (minutes to an hour).

---

## 6. TestFlight

In App Store Connect, the app, **TestFlight**, build **1.0.0 (7)**:

1. If asked about encryption: the app already declares no non-exempt encryption (`ITSAppUsesNonExemptEncryption` is NO).
2. **What to Test**, exactly:

   > STAGING BUILD. Talks to the staging servers. Sign out first. Never submit to review.

3. Give it to the **internal** team group only. Do not add it to any external group, and do not choose it in the App
   Store version page.

---

## 7. Put the production Firebase file back (right after the upload)

```bash
git restore ios/App/App/GoogleService-Info.plist
```

```bash
pnpm firebase:project
```

Must print `catalyst-production-c28e9`.

```bash
git status
```

Must print "nothing to commit, working tree clean". (Your `.env.native-staging` stays on the Mac; git ignores it.)

If `git restore` ever fails, the copy is in `~/catalyst-firebase/production/`:

```bash
cp ~/catalyst-firebase/production/GoogleService-Info.plist ios/App/App/GoogleService-Info.plist
```

---

## 8. On the phone

1. **Open the Catalyst app you have now and sign out first.** The sign-in is kept in the phone's Keychain and survives a
   reinstall. Without signing out, build 7 would start with your production sign-in and send it to the staging server.
2. In **TestFlight**, install **Catalyst 1.0.0 (7)**. It replaces the Catalyst app on the phone (same app).
3. Open it and sign in with a **STAGING creator**: an account made on the staging site, never a production account.
4. Allow notifications when asked.
5. **One push:** from a staging agency account, do something that notifies that creator (for example, send them a
   message). A banner must arrive on the phone (with the app closed or in the background).
6. **Staging admin, Creator app page** (`https://admin-stage.engine-c.com`): the phone must be listed for that creator, iOS,
   push registered, version 1.0.0. The page shows the version without the build number (tech-debt, "Build 3 walk" row 1),
   so it cannot tell build 7 from build 6.
7. **One video upload:** as that staging creator, on an assignment that asks for footage, choose a video from the
   phone's library and upload it. The phone's own photo picker must open (not a file browser), the upload must finish, and
   the video must then show for the staging agency. Build 7 is the first phone build with the native video picker
   (PL-6.3); this is **not proven** until you report it.
8. Tell the reviewer what you saw at 3, 5, 6 and 7.

**Links do not open the app on staging.** The app opens only links to the production web address
(`platform.catalyst-growth.com/creator/...`). A link in a staging mail (`platform-stage.engine-c.com`) opens in Safari.
And while build 7 is on the phone, **do not tap a production link** to a creator page: it would open build 7, which talks
to staging. What it would take later: add `applinks:platform-stage.engine-c.com` to the app's entitlement (a new build),
serve the same association file on the staging web site (the main web build already carries it in `.well-known`; whether
staging serves it is not read), and let the app's link check (`APP_LINK_HOST`, one production address today) accept the
staging address in a staging build. That is a code change: a ruling first.

**To go back on the phone:** sign out of build 7, then in TestFlight, Catalyst, **Previous Builds**, install **1.0.0 (6)**
(production), or the next production build when there is one.

---

## 9. Sentry, sign-in and what is not proven

**Sentry (recommendation: the DSN empty).** The phone's crash reports go to Sentry only if `VITE_SENTRY_DSN_APP` is
filled. Leave it empty for build 7: nothing is sent. Reasons: (1) the app names the Sentry environment "production" for a
production build and "development" for every other build (`src/core/observability/initSentry.ts`), so a staging build
with a DSN would report as "development", not "staging"; naming it "staging" is a code change; (2) staging crashes would
land in the same Sentry project as production's. TestFlight still collects crash reports and tester feedback.

**Sign-in from the phone** needs the staging API to accept the app's origins, as production does. Production needed
(deploy log): `FRONTEND_EXTRA_ORIGINS` holding `capacitor://localhost` and `https://localhost` (AH-099, 2026-10-12);
`SANCTUM_STATEFUL_DOMAINS` holding **no** bare `localhost` (answered 2026-11-12); and the storage bucket's CORS rule for
the same two origins, for photo upload (2026-11-09). The colleague answered "yes" on 2026-12-15: staging includes the
phone app's origins, as production does. **That is his statement, not verified by us.** It is proven only when a staging
creator signs in from build 7. If sign-in fails, compare those three entries between staging and production.

**Push** needs the staging server to send with the staging Firebase project (`FCM_PROJECT_ID` `catalyst-staging-2eba3`
and its key, colleague's statement 2026-12-07) and that project to hold Apple's push key (set by Pedram on 2026-12-07).
Proven only by step 8.5.

---

## 10. How to go back: the next production build, 8

1. The production Firebase file in place (section 7):

   ```bash
   pnpm firebase:project
   ```

   Must print `catalyst-production-c28e9`.

2. The build number 7 to 8 in the iOS project, both configurations: asked of the implementing agent, committed and
   pushed as for build 7. Not by hand in Xcode.
3. Build with the production settings file (unchanged, never edited for staging):

   ```bash
   pnpm build:native
   ```

4. The checks the other way round: the bundle holds the production address, not staging, and no `localhost` address.

   ```bash
   node scripts/check-native-bundle.mjs production
   ```

   Must print `[native] ok: dist holds the production API address, not the staging one, and no local address`.

5. ```bash
   pnpm sync:native
   ```

6. ```bash
   node scripts/check-native-bundle.mjs production ios/App/App/public
   ```

7. Right before archiving:

   ```bash
   node scripts/firebase-project.mjs --expect production
   ```

   Must print `catalyst-production-c28e9` and nothing else.

8. Archive, validate, upload as for build 6, with that build's own "What to Test" text.
