# Catalyst Engine — Tech Debt Register

A living list of conscious shortcuts and deferred decisions. Each entry names the
area, the cost we are accepting now, the trigger that escalates the work, and the
sprint by which it must be resolved.

The aim is to make every shortcut visible: nothing in this file should surprise
anyone reviewing it later.

---

## No agency-invitation revocation path exists (OPEN)

- **Where:** `apps/api/app/Modules/Agencies/Models/AgencyUserInvitation.php`,
  `AgencyInvitationService`, `InvitationController`. There is no `revoked_at` column, no
  revoke endpoint, and no SPA affordance anywhere in the agency-users surface.
- **What we found (AH-095 plan-pause):** the AH-095 kickoff asked for the invite-revoked case
  to join the guard enumeration (D3). The read pass found there is nothing to guard against —
  "invitation revocation" is not a feature that exists on this platform today. A pending
  invitation is cancellable only by its natural expiry (`expires_at`, default 7 days) or by
  simply never being accepted.
- **Why it is debt and not a defect:** an agency admin who mis-types an invitee's email, or
  invites the wrong person to the wrong role, has no way to kill that invite early. The window
  is real: for up to 7 days a valid, unrevoked token sits in an inbox (or, worse, a mis-typed
  inbox) capable of creating an account and joining the agency at whatever role was set — AH-095
  makes this MORE consequential than before, since a stranger token can now provision a full
  account rather than only accept as an existing user.
- **The fix when it comes:** a `revoked_at` timestamp (mirrors the `suspended_at` /
  `mfa_exempted_at` nullable-marker pattern already used twice in this codebase), a
  `DELETE /agencies/{agency}/invitations/{invitation}` or `POST .../revoke` endpoint
  (`authorizeAdmin()`, same shape as invitation creation), a row action in
  `AgencyUsersPage.vue`'s invitation-history table, and both `accept` and `create-account` guard
  chains gaining a revoked check identical in shape to their existing expired/already-accepted
  checks.
- **Trigger to escalate:** any support ticket about a mis-sent invitation, or before invitations
  are opened to a role wider than `agency_admin`-only sending.
- **Resolve by:** no hard date — named at AH-095 plan-pause as a deliberate scope drop (D2 of the
  kickoff), not an oversight.
- **Status:** OPEN. Surfaced by AH-095 (see
  [`reviews/invite-acceptance-creates-account-review.md`](reviews/invite-acceptance-creates-account-review.md)).

---

## The agency-side 2FA requirement has never been server-enforced — the exemption is therefore a presentational gate (OPEN)

- **Where:** `apps/main/src/core/router/guards.ts` (`requireMfaEnrolled`, and AH-087's new
  `requireMfaUnlessExempt`), the two routes that opt into them
  (`agency-users.list`, `creator-invitations.bulk`), and the API endpoints those pages call —
  `apps/api/app/Modules/Agencies/Http/Controllers/**`, which carry `auth:web` + tenancy +
  policy checks but **no MFA middleware**.
- **The honest sentence:** _the agency-side MFA requirement has never been server-enforced; the
  exemption is therefore a presentational gate._ For platform admins MFA **is** a real
  server-side control (`EnsureMfaForAdmins`, on the whole `admin` route group, unconditional and
  deliberately blind to the exemption columns). For agency users it has only ever been a
  client-side router guard: an un-enrolled agency admin who calls the underlying endpoint
  directly — curl, a stale tab, a rebuilt request — is served by the backend today exactly as
  they were before AH-087.
- **What we accepted (2026-08-27, AH-087, decision R2):** AH-087's exemption branches the
  **client guards only**. It does not add a server-side agency MFA gate, because adding one in
  the same chunk would **tighten** behaviour for the entire default (non-exempt) population —
  the exact inverse of the inertness requirement that chunk was built to satisfy. Shipping the
  gate and the exemption together would also mean the gate's first-ever production exercise
  happened simultaneously with a new bypass branch, with no way to attribute a regression to
  one or the other.
- **Why it is debt and not a defect:** nothing regressed — this is the pre-AH-087 state,
  written down. The debt is the **gap between what the surface implies and what the server
  enforces**: a member row now renders an "Exempt" chip and an audit trail records
  `user.mfa_exempted`, which together read as though a security control was relaxed for that
  person. In truth no server-side control was ever applied to anyone in that population. That
  discrepancy is harmless while MFA is an internal convention and misleading the moment it is
  described as a control to someone outside the team.
- **The fix when it comes:** a server-side MFA gate for the admin-sensitive agency endpoints
  (the `EnsureMfaForAdmins` shape, applied to the specific agency routes rather than a whole
  group), with the exemption branch **moved into it** — the guard then becomes a UX
  affordance in front of a real gate rather than the gate itself. Note the sequencing cost this
  entry is really tracking: switching it on is a behaviour **tightening** for every un-enrolled
  agency admin in production, so it needs its own chunk, its own population read
  (how many agency admins are un-enrolled today), and a communication step — not a quiet
  middleware addition.
- **Trigger to escalate:** **before MFA is presented to agencies, customers, auditors, or
  compliance as a security control** — in a security questionnaire, a SOC-style
  control narrative, a contract, a trust page, or a sales answer. At that moment the
  server-side gate ships first and the exemption branch moves into it. A second, softer
  trigger: any new agency-side surface that handles credentials, payouts, or bulk
  member/creator operations, since the guard list would otherwise keep growing on a
  foundation that does not hold.
- **Resolve by:** no hard date. Blocked on nothing technical — it is a deliberate sequencing
  choice, re-read at the trigger above.
- **Status:** OPEN. Surfaced by AH-087 (see
  [`reviews/admin-agency-members-2fa-review.md`](reviews/admin-agency-members-2fa-review.md),
  the Production posture section).

---

## `APP_KEY` exists only in one `.env` file on one volume (OPEN)

- **Where:** production, `apps/api/.env`'s `APP_KEY` — the key that decrypts every TOTP/MFA
  secret, every session, and every `encrypted` cast column.
- **What we accepted (2026-08-11, discovered during the AH-067 incident):** the key's **only**
  durable copy is a plaintext line in one file on one container's volume. Its only other existence
  is transient — in the memory of whatever process currently has it loaded (queue worker, FPM).
  The incident's near-miss made this concrete: recovery depended on the old key still sitting in a
  running queue worker's process memory, retrievable only via a host-side `ptrace` dump, because
  the container's own `gcore` was permission-denied. If that worker had also restarted before
  recovery — or if the deploy's timing had been five minutes different — the key would have been
  gone with **no second copy anywhere**, and every TOTP secret and session would have been
  permanently, not temporarily, unrecoverable.
- **Why it is debt rather than a one-off:** a single-file, single-volume secret with no backup
  channel is a structural gap, not an incident-specific one — it is exactly as exposed the day
  after this incident as the day before it, the recovery just happened to work this time. Nothing
  about the fix in AH-067 (which stops the key from _rotating_ unexpectedly) changes where the key
  _lives_, which is the separate problem this entry tracks.
- **The fix when it comes:** move `APP_KEY` into AWS Secrets Manager (or, as a floor, a securely
  stored second copy outside the container/volume that holds the live one) — read at boot, never
  written back to a mutable file the way `.env` is. `docs/00-MASTER-ARCHITECTURE.md`'s AWS
  footprint is the natural home; no new infrastructure family needed, only a new secret and the
  boot-time wiring to read it.
- **Trigger to escalate:** before the next infra change that touches the API container or its
  volume — a rebuild, a migration to a new host, or a container-runtime change is exactly the kind
  of event that could lose the one copy this entry describes.
- **Resolve by:** no hard date. Revisit at the next infra/secrets pass.
- **Status:** OPEN.

---

## "Gates green" is claimed from local runs, and nothing checks CI before a push (OPEN)

- **Where:** the chunk loop's pre-push gate board (`PROJECT-WORKFLOW.md` §3/§7, and every review file's "Gate board" section).
- **What we accepted (discovered 2026-08-17, AH-070):** the gate board is produced by running the suites **locally** and pasting the numbers. Nothing in the loop reads the **CI** result for the commit being pushed. Between 2026-08-11 and 2026-08-17 the backend CI job failed on every push while three consecutive chunks (AH-067's docs commit, AH-068, AH-069) each recorded a green gate board — all three numbers honest, all three local. The red pipeline was found only because Pedram happened to look at GitHub.
- **Why it is debt and not a one-off:** the two environments differ in ways a local run cannot see. AH-070's specific cause was an env var the developer machine supplied ambiently and the runner did not, which is a whole **class** of divergence (ambient AWS config, a populated `.env`, installed system libraries, locale data, timezone). A local green will keep failing to predict CI until something in the loop actually reads CI. Worse, a red backend job **skips** the two E2E jobs via `needs:`, so a single failure silently removes E2E coverage from the pipeline without ever reporting a failure for it.
- **The fix when it comes, cheapest first:** (1) add "confirm the CI run for the pushed tip is green, and paste the run URL" to the close step of the loop, so the deploy-log/review claim cites CI rather than a laptop; (2) consider `--fail-on-warning` or an explicit assertion that the suite runs with **no** `apps/api/.env`, so the hermetic contract in `phpunit.xml` is enforced instead of merely documented; (3) optionally a branch-protection rule requiring the check, which turns "we forgot to look" into "it cannot merge".
- **Trigger to escalate:** the next time a chunk's review claims a green gate board — i.e. immediately, at the next chunk close.
- **Resolve by:** no hard date, but item (1) is a one-line process change and should not wait.
- ~~**Status:** OPEN.~~ **AMENDED 2026-08-17 — items (1) and (2) resolved same-day, adopted rather than deferred.**
  - **Item (1)** is now `PROJECT-WORKFLOW.md` §5.41 and the matching line in `WORKING-PROCESS.md` §8: a
    push is not complete until CI is green at the pushed tip, cited by run URL, in the same close-out
    this entry's own citation (below) follows.
  - **Item (2)** shipped as a dedicated CI step, `Prove hermeticity — Pest with NO apps/api/.env
present (AH-070)`, placed in the one window where `.env` genuinely does not exist yet (checkout
    never includes it; nothing upstream of the step writes one) — a guard fails the step loudly if
    that assumption is ever violated. It runs the real suite, not a stand-in.
  - **Item (3)** (branch-protection requiring the check) stays **OPEN** — a GitHub repo-settings
    change, Pedram's to make, not a code or docs change.
  - **Status:** PARTIALLY RESOLVED — items (1)/(2) closed, item (3) open. Surfaced by AH-070 (see
    `reviews/adhoc-changes-log.md`).

---

## Most mailables still have no §5.3 real-rendering test — only queue assertions (OPEN)

- **Where:** `apps/api/app/Modules/**/Mail/**`. Ten mailables now have real-render coverage
  (`ApplicationMailTest`, `JobPostedMailTest`, `InvitationMailTest`, `AdminRelationMailTest`,
  `CreatorLifecycleMailTest`, `IncompleteCreatorNudgeMailTest`, `MailLocalizationTest`,
  `MailThemeBrandingTest`, and the two AH-068 added). The rest do not.
- **What we found (2026-08-16, at the AH-068 read pass):** `DraftReviewedMail` and
  `DraftSubmittedForReviewMail` shipped in Sprint 9 Chunk 2 and were referenced in exactly three test
  files, **every reference a `Mail::assertQueued(...)`** — which asserts a job was queued and renders
  nothing at all. A broken Blade conditional, a missing locale value or a malformed deep link in
  either mail would have passed all three and reached a creator as a stack trace in their inbox.
  AH-068 changed those two mails' copy, so it closed the gap **for those two** with two new
  `§5.3` files (`DraftReviewedMailTest`, `DraftSubmittedForReviewMailTest`) — 40 tests, subject and
  body per locale, the flaky-10 real-translation assertion, the queued-locale assertion, and the
  emitted URL, which had been pinned nowhere.
- **Why it is debt rather than a one-off:** the gap is a **default**, not an oversight in one place.
  A queue assertion is the easy thing to write when adding a mail, and nothing in the gate board
  distinguishes "this mailable is queued" from "this mailable renders". Every mailable added without
  a render test carries the same false-green, and AH-068 only proves the class exists — it does not
  fix the class.
- **The fix when it comes:** enumerate the mailables with no render coverage and add one `§5.3` file
  each on the shape the two AH-068 files establish. A source-scan architecture test — every class
  under `Mail/` appears in at least one test that calls `->render()` — would stop the list growing,
  and is the cheaper half to do first.
- **Trigger to escalate:** the next mail-copy change to an uncovered mailable, or the first
  production report of a broken/blank email.
- **Resolve by:** no hard date. Natural home is the next notifications or mail pass.
- **Status:** OPEN.

---

## Garbled English-mixed strings in `impersonation.json` for nine locales (OPEN)

- **Where:** `apps/main/src/core/i18n/locales/{et,ga,el,lv,fi,lt,hu,ro,mt}/impersonation.json`.
- **What we found (2026-08-16, incidental to the AH-068 read pass):** several values are
  half-translated — the sentence frame is in the target language but an English noun phrase survives
  untranslated inside it. Examples as shipped: `"Ei hand-off token was provided"` (`et`),
  `"Níl hand-off token was provided"` (`ga`). This is the same class AH-046 found and fixed in the
  `hr`/`sk`/`sl` draft keys, in a namespace AH-046 did not sweep.
- **Why it is debt rather than a one-off:** the locale-parity gate checks **key-sets and placeholder
  tokens**, not translation quality, so a value that is structurally valid and semantically garbled
  is invisible to every gate in the project. Nine locales in one namespace suggests a batch, not nine
  independent slips.
- **The fix when it comes:** re-translate the affected `impersonation.json` values, then sweep the
  remaining namespaces for the same signature (a target-language function word immediately followed
  by an English noun phrase) rather than fixing only the nine found by accident.
- **Trigger to escalate:** any operator-facing use of impersonation in a non-English locale, or the
  next locale-quality pass.
- **Resolve by:** no hard date.
- **Status:** OPEN. Reported by AH-068; **out of scope for it and deliberately not fixed there** —
  the chunk touched no impersonation copy and a drive-by locale edit would have muddied its diff.

---

## PHPStan and Pest can exhaust PHP's memory limit and still exit 0 (OPEN)

- **Where:** `apps/api`'s CLI gates — `./vendor/bin/phpstan analyse` and `./vendor/bin/pest`, run
  from a plain shell with PHP's stock 128 MB CLI `memory_limit` (no repo-level CLI `php.ini`
  override).
- **What we found (2026-08-10/11, gating the AH-065/AH-066 fixes):** both tools are long-running
  PHP processes that analyse or boot the entire application; on a cold run each can exceed 128 MB
  before finishing. When the memory limit kills the process mid-run, PHP prints a fatal "Allowed
  memory size exhausted" error to stderr — **but the process's own exit code is still 0.** Any
  script or CI step that checks only the exit code (`command && next-step`, `if command; then`)
  reads a crashed, partial analysis or test run as **PASS**. Both full runs in this session needed
  `php -d memory_limit=2G` to complete without truncation; run at the default limit, either would
  have silently reported success on a fraction of the suite.
- **Why it is debt rather than a one-off:** it is a gap in how the gate is **invoked**, not in the
  code being analysed, so it recurs on every fresh shell or CI runner that keeps PHP's default CLI
  limit. It is also asymmetric with every other gate in this project: Vitest, Playwright, and
  ESLint all fail loudly on a crash; these two currently do not.
- **The fix when it comes:** pin the CLI `memory_limit` for these two commands specifically —
  a checked-in CLI `php.ini`/`.user.ini` override, a wrapper script, or the CI image's PHP config —
  **and** have whatever invokes them assert on output content (PHPStan's summary line, Pest's
  `Tests:` line) rather than exit code alone, so a memory-exhaustion crash fails the gate instead
  of passing it.
- **Trigger to escalate:** the next time this actually truncates a **CI** run (not just an ad hoc
  local shell) and a gate reports green on a partial analysis.
- **Resolve by:** no hard date. Revisit at the next CI/tooling pass.
- **Status:** OPEN.

---

## The 5.6 MB creator-guide PDF ships inside the SPA bundle instead of a CDN (OPEN)

- **Where:** `apps/main/public/creator-guide.pdf`, linked from `CreatorGuideCta.vue` on the
  sign-in landing.
- **What we accepted (AH-063, 2026-07-31):** the guide is served as a static asset out of
  `apps/main/public/`, so it is copied into `dist/` on every build and shipped by whatever
  serves the SPA. At **5.6 MB** it is by a wide margin the largest artefact in the repo — the
  original export was 12 MB and Ghostscript got it to 5.6 MB, which is where the easy wins
  ended. It is reachable **unauthenticated**, from the busiest page the product has.
- **Why it is debt rather than a bug:** nothing is broken. `public/` assets are not bundled
  into JS, so it costs no parse or execution time and does not affect first paint — a visitor
  pays only when they click. But it inflates every build artefact and every deploy, it is
  served without the caching, compression or edge locality a CDN gives it, and the bandwidth is
  billed against the app's own origin. A marketing PDF on an unauthenticated page is exactly
  the asset class that belongs on a CDN.
- **The fix when it comes:** move it to S3/CloudFront and point the CTA at the CDN URL. The
  target already exists and needs no new infrastructure — `docs/00-MASTER-ARCHITECTURE.md`
  names `catalyst-engine-public-prod` as the CloudFront-fronted **public** bucket. It also
  needs no signing, which makes it the rare asset that can just be a URL: the guide is public
  marketing collateral, unlike every other object the platform stores.
  `docs/05-SECURITY-COMPLIANCE.md` §11.3's "no external CDN scripts" rule is about **scripts**
  and does not bar a CDN-hosted document.
- **Trigger to escalate:** whichever comes first — a second marketing document joining it (two
  is a pattern and wants a home), a measured bandwidth or deploy-size complaint, or the next
  piece of CDN work for any reason.
- **Resolve by:** no hard date. Revisit at the next asset-pipeline or CDN pass.
- **Status:** OPEN.

---

## Meta Pixel fires on the sign-in page with no consent gate (OPEN)

- **Where:** `apps/main/src/modules/auth/internal/metaPixel.ts`, mounted from
  `apps/main/src/modules/auth/pages/SignInPage.vue`.
- **What we accepted (2026-07-31, Pedram's explicit call):** the pixel loads unconditionally on
  `/sign-in`. It sets `_fbp`, a non-essential cookie, and
  `docs/05-SECURITY-COMPLIANCE.md` §2.1 puts "optional analytics tracking, non-essential cookies"
  behind **consent**, with the CMP required in Phase 1 (§2.7). That CMP is Sprint 14 work
  (`docs/20-PHASE-1-SPEC.md:333`) and **does not exist yet** — there is no consent mechanism
  anywhere in either SPA. So between now and Sprint 14 we track UK/EU visitors on the sign-in
  page without a lawful basis under UK GDPR / PECR. Catalyst is a UK entity (company 13632394),
  so PECR applies directly.
- **What is already mitigated (do not undo):**
  - **Mounted from `SignInPage` only.** The pixel reports the full document location with every
    event, and `/auth/reset-password`, `/auth/verify-email` and `/auth/accept-invite` each carry a
    single-use credential in the query string. Pasting the vendor snippet into `index.html` —
    the normal installation — would send those tokens to Meta. `SignInPage.spec.ts` pins the
    mount point for this reason.
  - **Automatic Advanced Matching disabled** via `fbq('set', 'autoConfig', false, id)` _before_
    `init`. Left on, the pixel harvests recognised form fields and ships hashed emails; on a
    sign-in form that is the address being typed into the login box. Ordering is asserted in
    `metaPixel.spec.ts` because `set` after `init` is silently a no-op.
  - **Blocked in E2E** (`2153e9e`, added at the AH-064 close-out). Every spec in the main suite
    starts at `/sign-in`, so the pixel was firing once per spec on every run and registering CI
    traffic against the production pixel. An auto-applied Playwright fixture aborts both Meta
    endpoints and asserts nothing reached them, in both suites. The **app code is untouched** by
    that block, deliberately — it lives in the harness, so this entry still describes exactly
    what production does.
- **Also outstanding:**
  - The pixel ID is hardcoded rather than read from a `VITE_META_PIXEL_ID` env var, so local
    development and staging report into the production pixel. Accepted deliberately; the fix is
    a one-line swap if that traffic needs separating.
  - Conflicts with the documented CSP (`script-src 'self'`, `docs/05-SECURITY-COMPLIANCE.md`
    §9.4) and with §11.3's "no external CDN scripts in production… if any third-party script is
    loaded (analytics), it has SRI hash". SRI is not achievable here: Meta serves
    `fbevents.js` as a mutable file, so a pinned hash breaks on their next deploy. **CSP is
    spec-only today and enforced nowhere**, so nothing breaks yet — but this is the first thing
    that will fail when CSP is turned on, and `connect.facebook.net` will need an explicit
    `script-src` allowance plus a documented SRI exemption.
- **Trigger to escalate:** whichever comes first — the Sprint 14 consent banner landing (gate the
  pixel behind it), CSP enforcement (allowlist the domain and record the SRI exemption), a DPIA
  or DPA review covering Meta as a processor, or any request to add a second pixel event or a
  second call site.
- **Resolve by:** Sprint 14, alongside the CMP.
- **Status:** OPEN.

---

## Backend `NotificationType` ↔ frontend `LIVE_TYPES` registry drift (eyes-on finding — CLOSED)

- **Where:** `apps/api/app/Modules/Notifications/Enums/NotificationType.php` and
  `apps/main/src/modules/notifications/templates.ts` (`LIVE_TYPES`).
- **The gap:** adding a notification type to the backend enum required a matching hand-edit in the
  frontend registry, and **nothing enforced the pair**. The backend side was pinned
  (`NotificationTypeEnumTest`); the frontend side was not, and a type missing from `LIVE_TYPES`
  fell through to the generic template silently. AH-051 eyes-on caught exactly this: both new
  relation types rendered as "You have a new notification." A type can be _emitted in production_
  and _invisible in the UI_ with the whole suite green.
- **What closed it (AH-051 eyes-on fixes, 2026-07-26):** `templates.spec.ts` — the durable tripwire.
  It pins the frontend registry **against the backend enum**, verifies every live template key
  resolves to a real translation, and asserts that no live type silently resolves to the fallback.
  A deliberately-deferred type must now be named in an explicit allowlist rather than simply
  forgotten. Registering the two AH-051 types also required making `preference: null` an explicit
  "always-on" state, so a non-toggleable notification can be live without inventing a fake
  preference toggle.
- **Status:** CLOSED — 2026-07-26 ([review](reviews/admin-connections-review.md) post-close
  addendum). Found by Pedram in eyes-on, fixed by Cursor.

---

## No exhaustiveness tripwire for `RelationshipStatus` consumers (a new case can be missed surface-by-surface)

- **Where:** `RelationshipStatus` and every surface that branches on it — notably
  `AgencyCreatorRelationGuard::requireExisting` callers (pool membership, the pool picker,
  availability, roster detail), the roster index's `DEFAULT_EXCLUDED_STATUSES`, the discovery
  collision matrix, and `deriveConnectionState` on the frontend.
- **What we accepted (AH-051 eyes-on fixes, 2026-07-26):** the enum is a plain PHP enum with no
  CHECK constraint and no compiler-enforced exhaustiveness at its consumers. D-3 asked for a sweep
  of every consumer when `ended` was added; **pool membership was missed**, and an ended relation
  stayed poolable — undoing the membership deletion D-6 performs on disconnect. The four
  hand-copied `requireRosterRelation()` guards, each commented "any status qualifies", were the
  proximate cause: four copies meant four places to remember, and the comment was true right up
  until it wasn't. `d381a77` consolidated them into one shared
  `AgencyCreatorRelationGuard::requireExisting`, which **centralises the lookup while deliberately
  leaving the status decision at each call site** — a read surface and a write surface genuinely
  want different answers, so forcing one policy would be wrong. That is a real improvement (one
  place to find every caller) but it is **not** a tripwire: nothing fails if a future status is
  added and a call site ignores it.
- **Trigger:** adding a seventh `RelationshipStatus` case, or the next time a status-dependent
  capability is found leaking on a terminal state.
- **Resolution sketch:** an architecture spec in the shape of the notification-registry tripwire —
  enumerate the guard's callers by source scan and assert each one branches on status (or is
  named in an explicit "status-agnostic by design" allowlist), so a new case forces a per-surface
  decision instead of a silent fallthrough. The `RelationshipStatusEnumTest` catalogue already
  pins the _case set_; what is missing is pinning the _consumers_.
- **Owner:** whoever adds the next `RelationshipStatus` case.
- **Status:** open, low-severity (the known consumers are correct as of `d381a77`; this is about
  the _next_ case). Surfaced by AH-051 eyes-on, 2026-07-26
  ([review](reviews/admin-connections-review.md) post-close addendum).

---

## Relation disconnect — only the admin-mediated path exists (no self-service exit)

- **Where:** `AdminCreatorConnectionController::disconnect` (the ONLY termination path),
  `RelationshipStatus::Ended`, and any future creator- or agency-facing "end relationship"
  surface.
- **What we accepted (AH-051, July 24, 2026):** the platform's first relation-termination path
  is **admin-only**. There is deliberately NO creator-side disconnect ("leave this agency") and
  NO agency-side disconnect ("remove from roster / end relationship") in this chunk. A creator or
  agency that wants to end a relationship must go through an admin. The `ended` status, the
  transactional teardown (status flip + pool-membership deletion + audit), and the dual-party
  notification are all built and reusable — only the self-service entry points are missing.
  Additionally, agencies are still NOT notified on creator accept/decline of a connection request
  (deferred pre-existing gap, unchanged here), and the `external` status remains unreachable
  (untouched).
- **Trigger:** the first product request for self-service relationship exit (creator offboarding
  from an agency, or an agency ending representation without an admin), or when admin-mediated
  disconnect volume makes the manual funnel a support bottleneck.
- **Resolution sketch:** add creator- and/or agency-facing endpoints that reuse the existing
  `roster → ended` teardown transaction, gated by the appropriate policy (creator owns their
  side; agency admin/manager owns theirs), with the same reason-required audit + dual-emit
  notification. The mechanism is done; this is authorization surface + UI + who-may-initiate
  rules. Decide separately whether a creator-initiated exit should notify the agency
  differently from an admin-mediated one.
- **Owner:** whoever next builds self-service relationship management.
- **Status:** open, product-gated (not mandatory — the admin path is a sufficient interim exit).
  Surfaced by AH-051, July 24, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md),
  [review](reviews/admin-connections-review.md)).

---

## Contract version-label ambiguity + missing re-consent flow

- **Where:** `apps/api/resources/contracts/master-agreement.en.md`, the `contracts` table's
  immutable snapshot column (the row content is the authority, not the version string), and any
  future re-consent / version-comparison feature.
- **What we accepted (AH-029, July 12, 2026):** the master agreement's contracting entity and
  governing law changed (Engine C/Ireland → Catalyst Performance Ltd/England & Wales) without
  bumping the version string — it stays `"1.0"` for both the pre- and post-swap text. This is
  defensible today only because acceptances are snapshotted at accept-time (existing signed
  contracts keep their immutable old-entity text regardless of what the source markdown now says)
  and no code anywhere compares or reasons about the version label. But the label itself is now
  ambiguous: `"1.0"` denotes two different legal documents depending on when it was accepted. There
  is also **no re-consent flow** — a creator who signed before the swap will never be shown the new
  terms unless a future feature explicitly prompts them.
- **Trigger:** before building **any** re-consent or version-comparison feature (e.g. "notify
  creators when the agreement changes," or any code that reads/compares the version string), or on
  counsel's advice regarding the existing pre-swap signees.
- **Resolution sketch:** move to a real version scheme (bump on every content change, not just
  cosmetically) and add a re-consent prompt keyed on the **snapshot hash**, not the version label —
  the label has already proven unreliable as an identity key for the underlying text.
- **Owner:** whoever next touches contract versioning or builds a re-consent feature.
- **Status:** open, mandatory (not a "someday" item — the ambiguity already exists in the data).
  Surfaced by AH-029, July 12, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)). Note: the
  engineering side of AH-029 was reviewed (snapshots immutable, tests updated); whether skipping
  re-consent for pre-swap signees is legally sound is an open question for counsel, not resolved by
  this entry.
- **Update (AH-049, July 17, 2026):** the version-label _direction_ is now adopted — the master
  agreement content was refreshed to the finalized Catalyst T&Cs and the label bumped `1.0 → 1.1`,
  establishing the rule that **every content change bumps the label** (the resolution sketch's first
  half). Two parts of this entry remain **open**: (1) **re-consent** — pre-swap signees are still
  never re-prompted; and (2) the integer-column ambiguity is now _worse, not better_: `1.1` is the
  first version where the queryable `contracts.version` integer is genuinely ambiguous
  (`(int)'1.0' === (int)'1.1' === 1`), so the integer can no longer distinguish minor versions at
  all. This is by design (the precise `signed_signature_data.version` string + the body snapshot are
  the authority) and nothing queries the integer for minor distinctions today — but it strengthens
  the "key any future re-consent/version-comparison feature on the **snapshot hash**, not the version
  label _or_ the integer column" trigger. Entry stays open until re-consent is built (or counsel
  closes the pre-swap-signees question).

---

## Counter-offer flow is API-without-UI (endpoint fail-closed, no client)

- **Where:** the Campaigns assignment counter path — `CampaignAssignmentStateMachine::counter()`
  (`invited → countered`), its controller action + route, and its tests. The creator-facing
  **counter UI was removed** in AH-035 (the re-offer-after-decline feature covers the negotiation
  need from the agency side), but the **backend counter capability was deliberately left in place**.
- **What we accepted (AH-035, July 13, 2026):** the counter endpoint + state-machine edge + their
  tests **remain**, fail-closed (`invited`-only source guard, same fail-closed matrix as every other
  transition), but **no client calls them** — the `CreatorAssignmentsPage` counter button + dialog
  are gone. This is a conscious **API-without-UI** state, not dead code: keeping the endpoint means
  the machine edge stays covered and re-enabling counter is a pure front-end change, while removing
  it would be a coordinated route + machine-edge + tests deletion. Removing UI without touching the
  API is the lower-risk half of the decision.
- **Trigger:** a product decision to **restore** the counter feature (re-add the client, no backend
  work) **or** to **remove** it for good (then the route, the `counter()` machine edge, and their
  tests must be deleted **together** — a half-removal that drops the route but leaves the edge, or
  vice-versa, is the failure mode to avoid).
- **Resolution:** either re-wire a counter client to the existing endpoint, or delete the route +
  machine edge + tests as one coherent change.
- **Owner:** whoever next owns the invite/negotiation product decision.
- **Status:** open (by design). Surfaced by AH-035, July 13, 2026
  ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Campaign brief/description is invisible to creators + brief-write forward-guard

> **Update (2026-09-01, AH-097): the "creators can't read `description`" half of this entry is
> CLOSED.** The creator assignment detail now renders `campaign.description` (the
> `CreatorAssignmentDraftController::show()` payload gained the field, additive; the SPA renders it
> via `<RichBrief>` under an "About this campaign" heading, above the agency's own
> `offer_description` block — absent when empty, never an empty card). This closes only the
> read-surface gap; the **brief-write forward-guard below is still open** — no brief editor has been
> built, so the merge-not-rebuild rule has not yet been exercised for real. The
> `preserves the stored brief byte-identical when the edit omits it` regression test still stands as
> the current invariant's pin.

- **Where:** the campaign `brief` jsonb blob + `description` column
  ([`Campaign`](../apps/api/app/Modules/Campaigns/Models/Campaign.php)), the creator-facing assignment
  detail surface ([`CreatorAssignmentDetailPage.vue`](../apps/main/src/modules/creators/pages/CreatorAssignmentDetailPage.vue)),
  and any future campaign brief editor.
- **What we accepted (AH-032, July 12, 2026):** the campaign-form simplification folded the prose role
  of the old structured brief (deliverables / hashtags / usage rights) into `description` as free
  text. But **creators still cannot see the campaign `description` or `brief` anywhere** — the
  assignment detail page renders only campaign id / name / posting window / brand. So the "put your
  deliverables and usage terms in the description" hint the agency now sees has **no creator-facing
  output surface yet**. Agencies can write it; creators can't read it. This is a pre-existing product
  gap the simplification made more visible, not one it introduced.
- **Forward-guard (the reason this entry also covers writes):** the old form rebuilt the entire
  `brief` jsonb from only its three visible inputs on every save, silently wiping every other stored
  sub-key (`dos`/`donts`/`mentions`/`links`/`attachments`). AH-032 fixed this **by omission** (the
  form stopped sending `brief`), not by a deliberate merge. Therefore: **any future brief write path
  must merge or consciously replace, never rebuild from partial inputs** — a partial-input rebuild is
  exactly the wipe-bug class, and it will return the moment a brief editor is added without this
  discipline. A named regression test
  (`preserves the stored brief byte-identical when the edit omits it`, `CampaignCrudTest`) pins the
  current invariant.
- **Trigger:** building a creator-visible campaign brief/description surface, OR building any campaign
  brief editor (at which point the merge-not-rebuild rule is mandatory).
- **Resolution sketch:** (1) render `description` (and, if productised, a structured brief) on the
  creator assignment detail, legibly (markdown or sanitised prose); (2) if a brief editor is built,
  load-merge-save the full blob (or explicitly, consciously replace named keys), never reconstruct it
  from whatever inputs happen to be on screen.
- **Owner:** whoever next builds a campaign brief editor (the forward-guard's remaining trigger).
- **Status:** the product-gap half CLOSED by AH-097, September 1, 2026 (see the update note above);
  the brief-write forward-guard half remains open. Surfaced by AH-032, July 12, 2026
  ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Completeness-formula changes need a manual `creators:recompute-completeness` run (no scheduled/automatic recompute)

- **Where:** [`apps/api/app/Console/Commands/RecomputeCreatorCompleteness.php`](../apps/api/app/Console/Commands/RecomputeCreatorCompleteness.php) (`creators:recompute-completeness`) + the denormalised `creators.profile_completeness_score` column it maintains, agency-visible on discovery.
- **What we accepted (AH-026, July 9, 2026):** `profile_completeness_score` is persisted, not computed on read. The live write paths (`CreatorWizardService::refreshCompleteness()` and the avatar/portfolio/esign callers of `score()`) keep an individual creator's stored score fresh as they edit — but a change to the **formula itself** (like AH-026's region floor + D4 optional credit) leaves every un-touched row stale until an operator runs the one-shot command. There is no scheduler, no migration hook, and no drift-detector; the recompute is a **documented, manual post-deploy step** by deliberate design (the formula lives in app code, so the recompute belongs to the app, not the schema).
- **Trigger:** the next change to `CompletenessScoreCalculator`'s weights, floor, or optional-credit split — at which point the same post-deploy run is required again.
- **Resolution:** none required while formula changes are rare and shipped through the loop (the runbook step + the idempotency test are the controls). If formula churn increases, promote to a deploy-pipeline step or a scheduled reconciliation command.
- **Owner:** whoever ships the next completeness-formula change (must re-run the command post-deploy).
- **Status:** recorded operational obligation. Surfaced by AH-026, July 9, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Incomplete-creator nudge eligibility query has no supporting composite index (D7)

- **Where:** [`apps/api/app/Modules/Creators/Services/IncompleteCreatorNudgeEligibility.php`](../apps/api/app/Modules/Creators/Services/IncompleteCreatorNudgeEligibility.php) — the daily `creators:send-incomplete-nudges` eligibility query filters `creators` on `application_status = 'incomplete'` + `created_at <= now()-48h` + `incomplete_nudge_sent_at IS NULL`, joins `users` (not-suspended, not-soft-deleted, `email_verified_at` split), and a `NOT EXISTS` against `agency_creator_relations`.
- **What we accepted (incomplete-creator nudge chunk, July 16, 2026):** no new index this chunk. The query is narrowed first by the existing `idx_creators_application_status` (incomplete is a shrinking minority of rows), runs **once daily** off the request path, and the remaining predicates (`created_at`, `incomplete_nudge_sent_at`, the user join, the `NOT EXISTS`) are cheap at current scale. Adding a composite index now (e.g. `(application_status, created_at, incomplete_nudge_sent_at)`) would be speculative — the same posture as the campaign-detail two-hop query that shipped index-free under its volume trigger.
- **Trigger:** the `creators` table crossing a volume where the daily batch's status-narrowed scan is no longer trivially cheap (rule-of-thumb: tens of thousands of `incomplete` rows), OR the nudge becoming more than daily (a v2 second-reminder cadence).
- **Resolution:** add a partial/composite index tuned to the observed predicate — likely `(application_status, incomplete_nudge_sent_at, created_at)`, optionally partial on `application_status = 'incomplete'` (pgsql) — and re-check the `EXPLAIN` for the `NOT EXISTS` join.
- **Owner:** whoever ships the nudge v2, or the next `creators`-table scaling pass.
- **Status:** open (deferred by design). Recorded in [incomplete-creator-nudge-review.md](reviews/incomplete-creator-nudge-review.md), July 16, 2026.

---

## `creators.region` column width (160) exceeds its validation cap (120)

- **Where:** the `region` column ([`create_creators_table`](../apps/api/database/migrations), `string('region', 160)`) vs its request cap `max:120` (`UpdateProfileRequest` / `AdminUpdateCreatorRequest`).
- **What we accepted (AH-026, July 9, 2026):** region joined the six-field profile floor (D1), which drew attention to a pre-existing width-vs-validation gap — the column is 160 chars, validation caps at 120. Same cosmetic class AH-023 logged for `users.last_name`; validation is the effective bound, so no bad data can land, but the schema over-provisions.
- **Trigger:** a schema-tidy pass, or the next migration that touches the `creators` table for unrelated reasons.
- **Resolution:** align the column to `string('region', 120)` (or lift the validation cap to 160 if a longer region name is wanted) in a future migration — not worth a standalone migration now.
- **Owner:** the next `creators`-table schema pass.
- **Status:** open (cosmetic). Surfaced by AH-026, July 9, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Backend-minted email URL ↔ SPA registered route has no parity test (two strikes: verify-email, reset-password)

- **Where:** the backend URL-minting services (`EmailVerificationService` / `PasswordResetService::buildResetUrl()` and any future emailed-link minters in [`apps/api/app/Modules/Identity`](../apps/api/app/Modules/Identity)) vs the SPA route registrations ([`apps/main/src/modules/auth/routes.ts`](../apps/main/src/modules/auth/routes.ts)).
- **What we accepted (AH-024, July 8, 2026):** nothing pins that a backend-minted email link lands on a registered SPA route. The mismatch class has now occurred **twice** — the verify-email link (fixed earlier) and the reset-password link (`/auth/reset-password` minted vs `/reset-password` registered, AH-024) — each time discovered by a real user clicking a real email into a blank page. Both fixes were route moves; the class itself is unguarded.
- **Trigger:** the next auth-surface chunk, or a third occurrence of the class — whichever comes first (the two-strikes ratchet is why this is now logged rather than shrugged off).
- **Resolution:** a parity test that extracts every backend-minted SPA path (the `buildResetUrl`-style helpers) and asserts each resolves against the SPA route table (path-string parity is enough; no need to boot the router).
- **Owner:** the next auth-surface chunk.
- **Status:** open. Surfaced by AH-024, July 8, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Main-SPA `CATEGORY_KEYS` + `COMPANION_KEYS` have no direct PHP parity spec (the admin registry does)

- **Where:** [`apps/main/src/modules/onboarding/components/ProfileBasicsForm.vue`](../apps/main/src/modules/onboarding/components/ProfileBasicsForm.vue) — `CATEGORY_KEYS` vs the backend `categories.*` whitelist in `UpdateProfileRequest` / `AdminUpdateCreatorRequest::CATEGORY_ENUM`, **and** (same drift class, added by AH-050) `COMPANION_KEYS` vs `UpdateProfileRequest::CONTENT_COMPANION_KEYS`.
- **What we accepted (AH-019, July 8, 2026; extended by AH-050, July 19, 2026):** the admin SPA's category registry is spec-pinned against the actual PHP source (`field-edit-config-parity.spec.ts` parses `CATEGORY_ENUM` out of the Request file); the **main** SPA's copies are not — a key-set drift there surfaces as a runtime 422 on save, not a test failure. The overclaiming in-code comment (which credited the admin spec with pinning this copy too) was corrected in the AH-018–025 closure commit. AH-050's companions field inherits the identical debt deliberately (D2/Q2 ruling): because the field is admin-read-only there is no admin registry for the existing parity spec to check against, and building a wizard-file parser would be exactly the new mechanism the kickoff forbade. Backend `CONTENT_COMPANION_KEYS` is the source of truth; the 11-key set is additionally pinned by the backend catalogue tripwire in `ContentCompanionsTest`.
- **Trigger:** the next category- or companion-taxonomy change, or the next main-SPA architecture-test pass.
- **Resolution:** mirror `field-edit-config-parity`'s PHP-parse approach in a main-SPA architecture spec against the wizard file (parse the `in:` rule string / `CATEGORY_ENUM` / `CONTENT_COMPANION_KEYS` and compare to the wizard constants) — one spec closes the debt for **both** fields in one pass.
- **Owner:** the next chunk that touches either taxonomy.
- **Status:** open. Surfaced by the AH-019 spot-check, July 8, 2026; extended by AH-050, July 19, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Pre-surname accounts render `last_name` as "—" (no backfill possible)

- **Where:** `users.last_name` ([migration `2026_07_08_130000`](../apps/api/database/migrations)) and every account-details surface that renders it (creator self-profile, admin creator detail, connected-agency roster detail).
- **What we accepted (AH-023, July 8, 2026):** `last_name` became required at sign-up, but the column is nullable because every pre-existing account signed up before the field existed — there is no data source to backfill from, so those accounts render an em-dash on the account-details surfaces indefinitely (or until the user is given an edit path; account details are deliberately read-only today).
- **Trigger:** a product call that the gap matters (e.g. compliance/KYC wants full legal names for legacy accounts) — at which point the fix is a prompt-to-complete flow, not a migration.
- **Resolution:** none possible at the data layer; if triggered, add a profile-side "complete your account details" prompt for null-`last_name` users.
- **Owner:** product.
- **Status:** recorded posture. Surfaced by AH-023, July 8, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## `AdminProfile` / `AgencyMembership` creation rows are not independently audited

- **Where:** [`apps/api/app/Modules/Admin/Models/AdminProfile.php`](../apps/api/app/Modules/Admin/Models/AdminProfile.php) and [`apps/api/app/Modules/Agencies/Models/AgencyMembership.php`](../apps/api/app/Modules/Agencies/Models/AgencyMembership.php) — neither uses the `Audited` trait, so creating one writes no audit row.
- **What we accepted (surfaced by AH-025, July 8, 2026):** `admin:create` minting a platform admin audits the **User** creation (the `Audited` trait on `User`, `actor_type='system'` in console context) but the privilege-carrying rows — the `AdminProfile` (role) and `AgencyMembership` (agency + role) — leave no independent trail. This is the **pre-existing** trait-coverage posture (the invite flow has the same shape), not something AH-025 introduced; it is logged because the command made the gap visible for the most privileged account type.
- **Trigger:** an audit-coverage hardening pass (privilege grants are exactly what an auditor asks about first).
- **Resolution:** add the `Audited` trait (or explicit `AuditLogger` calls) to both models, with the role/agency in the allowlisted snapshot.
- **Owner:** a future audit/compliance hardening pass.
- **Status:** open (pre-existing, newly recorded). Surfaced by AH-025, July 8, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Recorded decision (NOT debt) — a pending creator below 100% completeness is intentional; do NOT gate approval on completeness

- **Where:** the admin creator review queue ([`apps/admin/src/modules/creators`](../apps/admin/src/modules/creators)) — the `profile_completeness_score` column + the approve action — and the wizard write paths that recompute that score (`CreatorWizardService`, `PATCH /creators/me/wizard/profile` + the social / portfolio writes).
- **The decision (so it isn't re-litigated as a bug):** A creator in `application_status = pending` can sit **below 100% completeness**. After submission a creator can still edit — e.g. via the AH-009 `/creator/profile` page they may clear an optional field or remove a social / portfolio item — and `profile_completeness_score` recomputes downward while `application_status` does **not** change (the writes never touch status; only `submit()` does). That is **intentional, not a defect:** approval is **admin judgment, not a completeness gate**. The completeness column surfaces the signal; the admin either approves anyway, or rejects-with-reason naming what's missing. **Do NOT add a completeness gate (a "must be 100%") to the approve action.**
- **Why this is recorded here:** AH-009 made post-submission editing a first-class surface, so the "incomplete creator in the pending queue" state is now reachable in normal use and will look surprising to someone who assumes pending ⇒ complete. The AH-009 page-edge floor already guards the _silent_ part of the regression (pending/rejected hard-block on profile basics; approved soft-warn because `profile_completeness_score` is agency-visible on discovery) — but it deliberately neither freezes the score nor blocks admin approval. The page-edge floor + the admin's judgment are the two controls by design; a server-side approve-time completeness gate is explicitly **out**.
- **AH-026 reinforcement (July 9, 2026):** the D4 optional-field score credit makes "submit-ready but below 100%" the **normal** case, not an edge — a creator who meets every gate (floor + social + portfolio + contract) but fills no optional profile field now submits at ~82%. The mandated sub-100-submit sweep confirmed **no gate anywhere reads the score** (the review submit gate is `incompleteSteps.length === 0`, step-boolean based), and the AH-026 review copy makes the two-signal model explicit so a creator at 82% never wonders whether they can submit. This entry's "do NOT gate approval/submit on 100%" posture is therefore now load-bearing, not hypothetical.
- **Trigger:** none. **Owner:** none. **Status:** recorded decision — needs no work; it exists solely to prevent a future "fix." (Distinct from the real, separately-logged deferral: the wizard write endpoints carry no `application_status` guard — defence-in-depth deferred, noted in the AH-009 ad-hoc log. That is about _who may call the write_, not about _gating approval on completeness_.)

---

## AH-010a (Relationship messaging) — the mirrored message layer is deliberate duplication-debt

- **Where:** the Messaging module ([`apps/api/app/Modules/Messaging`](../apps/api/app/Modules/Messaging)) — the new relationship spine (`RelationshipThread` / `RelationshipMessage` / `RelationshipMessageReadReceipt` + `RelationshipMessageService` + `RelationshipMessageAttachmentUploadService` + `RelationshipMessageNotifications`, [migrations `2026_06_29_100000`–`100002`](../apps/api/database/migrations)) sitting ALONGSIDE the Sprint-11 campaign spine (`MessageThread` / `Message` / `MessageReadReceipt` + `MessageService` + `MessageAttachmentUploadService` + `SendMessageNotifications`).
- **What we accepted in AH-010a (June 29, 2026):** relationship messaging is a **mirrored** message layer, NOT a generalization of campaign messaging. The campaign `messages.thread_id` FK points hard at `message_threads`, so relationship messages cannot share the `messages` table / `MessageService` without a campaign-path schema change. To protect the shipped Sprint-11 system (campaign messaging + its full suite stay untouched/green — a build assertion verified by the 1755-green full run), AH-010a duplicates the read/write/attachment/notification shape against parallel tables. The duplication is the cost; the win is **zero blast radius** on a live surface.
  - The mirror diverges where it should: **EXIF is genuinely stripped** on relationship image attachments (synchronous on-complete, reusing `PortfolioImageProcessor` — campaign messaging still raw-stores EXIF, separately logged); the relationship spine has **no system messages / no `system_event_key`** (no assignment to hang them off); the gate is **status-aware** (`CreatorPolicy::canMessageRelationship` — approved + roster + non-blacklisted, NOT the looser AH-005 not-blacklisted predicate).
- **Consolidation trigger (named):** extract a **shared message contract** (a `MessageLog` interface + a thread-subject abstraction the two spines both implement) **once it is safe to touch both surfaces together** — i.e. when the next sprint already has the campaign messaging suite open for change, OR when a third message surface is proposed (the rule of three). Until then, a shared abstraction would force a campaign-path edit purely for DRY, which is precisely the risk this split avoids. **Resolution:** unify the two spines under the shared contract; delete the duplicated service/attachment/notification logic in favour of one parameterized by the thread subject.
- **Two deferrals ride AH-010a (each a discrete, isolated block):**
  1. **Relationship-message DIGEST is deferred (D5).** The Sprint-11 `MessageDigestService` / `UnreadMessagesDigestMail` is campaign-shaped (it derefs `assignment->campaign` for queries + labels). Relationship messaging ships with **in-app unread + the new in-app notification types** covering the alerting need; the daily email digest is not extended to relationship threads this chunk. **Triggered by** a product call that relationship DMs need an email digest. **Resolution:** generalize the digest query/labelling to take a thread subject (rides the consolidation trigger above).
  2. **`relationship_messages.deleted_at` is present-but-unwritten.** The column is laid down (the campaign-`messages` D-14 parity) but **no delete endpoint ships** — message deletion is out of scope (no path on either surface). **Triggered by** a moderation/redaction sprint. **Resolution:** add the soft-delete write path + the read filter.
- **Virus scanning + content verification are OUT (platform-wide gap, not AH-010-specific).** Relationship-message file attachments are MIME/size/prefix-validated + (for images) EXIF-stripped, but **not virus-scanned** — the same gap campaign messaging + portfolio uploads carry. Logged here so the relationship surface is not assumed safer than it is. **Triggered by** a platform-wide AV pass. **Resolution:** a shared scan-on-complete seam across all upload surfaces.
  - **Extended by AH-034 (invite-offer attachment, July 13, 2026):** the new `AssignmentOfferAttachmentUploadService` (campaign-keyed presigned S3, images re-encoded/EXIF-stripped via `PortfolioImageProcessor`) inherits the **same posture**, so the gap is now on **four** upload surfaces: portfolio, campaign messaging, relationship messaging, and offer attachments. Two facets, both platform-wide: (1) **non-image types** (PDF / doc / xls / csv / txt / video) are stored **without a magic-byte content sniff** — the accepted MIME is the client-declared `Content-Type`, never verified against the object's actual bytes, so a mislabeled or polyglot file lands under its declared type; (2) **no AV scan** on any type. **Triggered by** a platform-wide AV/content-verification workstream. **Resolution:** a single shared scan-and-sniff-on-complete seam applied uniformly across all four `*AttachmentUploadService` / portfolio complete paths (magic-byte sniff to confirm declared MIME + AV scan), rather than per-surface.
  - **Count correction (AH-091, August 27, 2026):** the AH-034 tally of "four" already undercounted — `AssignmentContractUploadService` (contract-PDF attachments) carries the identical posture and was omitted from every prior pass; naming it here rather than preserving the stale count. **Extended by AH-091 (agency Files library, chunk A):** the new `AgencyFileUploadService` (agency-keyed presigned S3, document-oriented, no re-encoding) inherits the same posture too. The gap is now on **six** upload surfaces: portfolio, campaign messaging, relationship messaging, offer attachments, contract-PDF attachments, and agency files. `AgencyFileUploadService` does improve on the template in one respect not shared by the other five — see `AgencyFileUploadService`'s server-side metadata verification (derives MIME from the server-chosen extension + reads the landed object's actual size on complete, rejecting empty/over-cap objects) — but that is metadata verification, not content scanning; the magic-byte sniff and AV gaps are identical to the other five.
- **Owner:** the next sprint that opens campaign messaging for change (consolidation + digest); a future moderation sprint (`deleted_at`); a platform-wide AV/content-verification pass (scanning + magic-byte sniff across all six upload surfaces).
- **Status:** open (by design). Surfaced + deliberately deferred by AH-010a, June 29, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## Sprint 13 (Admin Panel Core) — the coming-soon / shell seams (each a discrete swappable block)

- **Where:** the admin SPA ([`apps/admin/src`](../apps/admin/src)) + the admin/notifications/compliance backend modules.
- **What we accepted in Sprint 13 (June 7, 2026):** the admin panel shell + every NON-payment Phase-1 surface shipped green (agency mgmt + suspend-at-auth, creator KYC/detail, audit-log viewer, feature-flag toggles, dashboard, Horizon embed + health, impersonation core + enforcement + dual-audit, tightened admin session timeout). Five conscious deferrals ride it, each built as a discrete block S10/S14 SWAPS rather than unpicks:
  1. **Payment surfaces are coming-soon (D-13, Sprint-10-gated).** The payments nav (disputes / recent), the dashboard payment + dispute cards, the creator-detail payment section, and the payment-event admin alerts ALL ship as the proven coming-soon/placeholder pattern. Each is a discrete swappable block: S10 replaces the `ComingSoonPage` reference / flips `meta.payment_alerts.coming_soon` false / drops the placeholder card — no payment assumptions are woven elsewhere to unpick. **Triggered by** Sprint 10 (escrow). **Resolution:** swap placeholder → real surface.
  2. **GDPR compliance queues are SHELLS (D-11, Sprint-14-gated).** `GET /admin/compliance/export-requests` + `/erasure-queue` return `data: []` + `meta.shell: true` (200, not 404) and the SPA renders the shell-state copy. The `data_export_requests` / `data_erasure_requests` tables + the export/erasure machinery (and the actioning verbs) are Sprint 14. **Triggered by** Sprint 14. **Resolution:** land the tables + machinery; the surface + load path already exist.
  3. **The admin operational-alerts feed has no emit sites yet (D-12).** `GET /admin/alerts` is a genuine consumer (reads the admin's own `Notification` rows, user-level-above-tenancy), but the operational/admin notification EMIT sites land alongside their features, so the feed ships empty-by-default. The payment-event alert TYPES exist (drop-in) but are held back under `meta.payment_alerts` (see (1)). **Triggered by** the features that emit admin operational notifications. **Resolution:** add the emit sites; the surface lights up automatically.
  4. **Admin absolute-session cap is enforced CLIENT-side this sprint (D-11).** `useIdleTimeout` enforces the 30-min idle + 8-h absolute cap in the admin SPA; the authoritative server-side bound remains the standard session lifetime (`config('session.lifetime')`). A server-side absolute-cap (a session-stamped `started_at` checked per request) is not built. **Triggered by** a hardening pass that wants the absolute cap server-authoritative. **Resolution:** stamp + check an admin-session start time middleware-side. **Risk:** low — defence-in-depth; the idle/absolute logout is a UX + reduced-window control, not the auth boundary (impersonation TTL, by contrast, IS server-authoritative — see the review).
  5. **Per-tenant feature-flag overrides are out (D-6).** The toggle UI flips platform-level Pennant flags on/off only; per-agency scoping is not exposed. **Triggered by** a need for per-tenant rollout. **Resolution:** add a scoped-toggle surface over Pennant's scope mechanism.
- **Acceptance-bar honesty:** this sprint meets the acceptance bar for **every NON-payment admin task**. Full Sprint-13 acceptance (the payment-investigation / dispute / refund surfaces, `09-ADMIN-PANEL §6.6`) lands when S10 lights the payment panels — at which point items (1) + the payment half of (3) close by swap.
- **Owner:** Sprint 10 (payment surfaces), Sprint 14 (GDPR machinery), and a future admin-hardening pass (server-side absolute cap, per-tenant flags).
- **Status:** open (by design). Surfaced + deliberately deferred by Sprint 13, June 7, 2026 ([review](reviews/sprint-13-review.md)).

---

## Sprint 12 Chunk 1 (Board engine) — three inert-by-design seams + one schema reconciliation

- **Where:** the Boards module ([`apps/api/app/Modules/Boards`](../apps/api/app/Modules/Boards)) + the §10 board tables ([migrations `2026_06_06_120000`–`120004`](../apps/api/database/migrations)).
- **What we accepted in Sprint 12 Chunk 1 (June 6, 2026):** the board ENGINE shipped (5 tables, lazy provisioning + card-heal, the `CreateBoardCard` + `BoardAutomationListener` consumers, the manual-move dual-trail, the column/automation/move API). Four conscious deferrals/shortcuts ride it:
  1. **Intra-column card ordering (P2).** `board_cards.position` exists in the schema (§10) but is **inert in P1** — the move path never reads or writes it, cards render in a stable id order within a column. **Triggered by** the P2 chunk that adds drag-to-reorder-within-column UX. **Resolution:** honor `position` on move + add a reorder-within-column endpoint.
  2. **Inert payment-verb automation (Sprint-10-gated).** The §3.2 default `assignment.payment_released → Paid` automation is **wired but never fires** — the `CampaignAssignmentStateMachine`'s `releasePayment()` throws `escrowUnavailable()` (Stripe escrow is Sprint 10, deferred). It no-ops in practice today (D-11). **Triggered by** Sprint 10 (escrow). **Resolution:** none needed in Boards — the automation activates automatically the day the `assignment.payment_released` event begins to dispatch. Do NOT build payment here.
  3. **Time-triggered overdue events are OUT (Chunk 3).** `assignment.posting_overdue` / `assignment.draft_overdue` need a scheduler sweep + a net-new draft-deadline field + 2 net-new audit verbs — a separate vertical (D-12). A default automation MAY reference an overdue event key that doesn't emit yet; that is fine (it simply never fires until Ch3) — the same inert-wiring posture as the payment verb. **Triggered by** Sprint 12 Chunk 3. **Resolution:** build the scheduler + draft-deadline field + the two `AuditAction` verbs, then seed the overdue automations. — **✅ Resolved in Sprint 12 Chunk 3 (June 7, 2026):** `boards:scan-overdue` + `OverdueScanService` + `draft_due_at` + the `assignment.posting_overdue` / `assignment.draft_overdue` verbs ([review](reviews/sprint-12-chunk-3-review.md)). NB: the defaults still seed no overdue automation by design — a key is inert until an agency maps it.
  4. **`board_card_movements.to_column_id` nullable reconciliation (as-built).** §10 drafted `to_column_id` non-null; it shipped **nullable + SET NULL** so the in-scope column-delete-with-history flow (10-BOARD-AUTOMATION §14.3) preserves the append-only movement row instead of blocking the delete. The durable history anchor is `card_id`. **Triggered by** never (intentional). **Resolution:** none — documented in `03-DATA-MODEL.md` §10.
- **Risk:** low. (1)+(3) are missing features behind an empty-state/coming-soon surface; (2) is a no-op until escrow exists; (4) is a deliberate schema choice that strictly preserves history. No data is lost in any case.
- **Owner:** Sprint 12 Chunk 3 (overdue), Sprint 10 (payment), and the future P2 ordering chunk.
- **Status:** open (by design). Surfaced + deliberately deferred by Sprint 12 Chunk 1, June 6, 2026 ([review](reviews/sprint-12-chunk-1-review.md)).

---

## Sprint 12 Chunk 2 (Board Kanban UI) — three deferred UX affordances

- **Where:** the Boards FE module ([`apps/main/src/modules/boards`](../apps/main/src/modules/boards)).
- **What we accepted in Sprint 12 Chunk 2 (June 7, 2026):** the Kanban UI shipped (the store + 30s poll, the two DnD surfaces, column CRUD + delete-safeguard, automation config, the card drawer + movement history). Three conscious deferrals ride it:
  1. **Manual-move reason not promptable via drag (Q2).** A drag-drop sends `{ target_column_id }` only — no `reason`. The optional `reason` field on the move endpoint stays unused from the SPA so the optimistic drag flow is never interrupted by a mid-gesture prompt; the movement still records `triggered_by: user`, so the audit trail is intact. **Triggered by** a product need to capture a manual-move note. **Resolution:** add a reason affordance via a drawer control (not the drag) if ever needed.
  2. **Reduced card face (D-10).** The card tile renders only what the closed Chunk 1 `BoardCardResource` exposes (creator name, status badge, days-remaining, colour strip). §4.2's richer wants — creator avatar, platform icon, unread-message count — are **not** on the wire and the Chunk 1 Resource was **not** reopened for them. **Triggered by** a product call to enrich the tile. **Resolution:** extend `BoardCardResource` (avatar URL, platform, unread count) in a backend chunk, then render them on the face.
  3. **Intra-column ordering still inert (P2).** The card DnD only moves cards BETWEEN columns; an intra-column `moved` change is ignored (the backend `position` is inert in P1 — see the Chunk 1 entry). **Triggered by** the P2 drag-to-reorder-within-column chunk. **Resolution:** wire the `moved` event to a reorder-within-column endpoint once the backend honours `position`.
- **Risk:** low. All three are missing UX niceties over a fully-functional board; no data is lost and the trails are intact.
- **Owner:** future board UX chunks (+ Chunk 3 for the overdue events the automation config already lists inertly).
- **Status:** open (by design). Surfaced + deliberately deferred by Sprint 12 Chunk 2, June 7, 2026 ([review](reviews/sprint-12-chunk-2-review.md)). NB: the `reset-to-defaults` UI deferred from Ch2 lands as **backend** in Ch3 (the destructive re-seed endpoint) — the FE button is a future board UX chunk.

---

## Sprint 12 Chunk 3 (Overdue + scheduler + reset-to-defaults) — two deferred refinements

- **Where:** the Boards module ([`apps/api/app/Modules/Boards`](../apps/api/app/Modules/Boards)) + the Campaigns invite path.
- **What we accepted in Sprint 12 Chunk 3 (June 7, 2026):** the overdue vertical + reset shipped (the two time-triggered events via `boards:scan-overdue` → `processEvent`, the `*_overdue_flagged_at` one-shot markers, `draft_due_at`, the three `AuditAction` verbs, the destructive `reset-to-defaults`). Two conscious deferrals ride it:
  1. **`draft_due_at` FE invite-form control (D-2).** The column + the invite request-rule + the controller write ship **backend-only**; the SPA invite form has **no control to set `draft_due_at`** yet (it can be set programmatically or via the API). Nullable means `assignment.draft_overdue` is capable at ship and inert until a deadline is set. **Triggered by** agencies needing to set draft deadlines via the UI. **Resolution:** add the date control to the invite form (mirror the existing `posting_due_at` control if/when one exists).
  2. **Overdue-flag reset-on-un-overdue refinement (D-4).** The `*_overdue_flagged_at` marker is a **permanent** one-shot per assignment per overdue type — it does NOT reset if the deadline is later cleared or extended, so a re-extended-then-re-passed deadline will NOT re-fire. This is the deliberate P1 posture (a true one-shot, no daily-refire on a dragged-out card). **Triggered by** a product need for "deadline extended → overdue can fire again." **Resolution:** clear the matching marker when the deadline changes (or on un-overdue), then the next scan can re-fire.
- **As-built note (no debt, recorded for the "why"):** a **terminal** assignment (Cancelled/Paid/…) carrying a stale deadline with **no mapped overdue automation** gets flagged-once-and-does-nothing — the scan fires the event (one-shot), `processEvent` no-ops for want of a mapped automation, the marker is set, and it never fires again. This is the desired bounded behavior (no status filter by design — Q3), not a bug; the marker explains "why flagged but nothing moved."
- **Risk:** low. (1) is a missing UI nicety over a working backend field; (2) is a deliberate one-shot posture, not a defect.
- **Owner:** future board UX chunk (FE draft-deadline control); a future refinement chunk (reset-on-un-overdue) if demand emerges.
- **Status:** open (by design). Surfaced + deliberately deferred by Sprint 12 Chunk 3, June 7, 2026 ([review](reviews/sprint-12-chunk-3-review.md)).

---

## Local `php` `memory_limit` (128M) exhausts a full `vendor/bin/pest` run

- **Where:** the dev/CI PHP `memory_limit` (`128M`). A whole-suite `vendor/bin/pest` OOMs mid-run; targeted module suites pass clean with `php -d memory_limit=1G`. **Resolution:** raise `memory_limit` (e.g. `512M`/`1G`) in the test PHP config or pin `-d memory_limit=1G` in the CI test step. Surfaced Sprint 12 Chunk 1, June 6, 2026. **Status:** open (low — env-only, not a code defect).

---

## Agency-notified-on-accept/decline + a real notification subsystem (only the send-request email ships)

- **Where:** the two-sided connection lifecycle in the Agencies + Creators modules. The agency→creator **send** path notifies via [`apps/api/app/Modules/Agencies/Mail/ConnectionRequestMail.php`](../apps/api/app/Modules/Agencies/Mail/ConnectionRequestMail.php) (queued, localized). The reverse direction — the creator's **accept/decline** in [`apps/api/app/Modules/Creators/Http/Controllers/CreatorConnectionRequestController.php`](../apps/api/app/Modules/Creators/Http/Controllers/CreatorConnectionRequestController.php) — does **not** notify the requesting agency.
- **What we accepted in Sprint 6.6b (June 3, 2026):** D-9 shipped the send-request email only. **Agency-notified-on-response is deliberately deferred.** When a creator accepts (`pending_request → roster`) or declines (`pending_request → declined`), the agency is **not** pushed a notification; it learns the outcome **pull-style** via the discovery annotation — the creator's `relationship_status` flips, so the discovery card/profile re-renders "Connected" / "Declined" on next view (the D-5 three-state annotation is the feedback channel). No mailable, no in-app toast, no notification row is written on the response.
- **Risk:** low. The outcome is never lost (it's durable in `relationship_status` and visible on the discovery surface); the gap is purely **push immediacy** — an agency that doesn't revisit the discovery surface won't be actively told "creator X accepted." Acceptable at Phase-1 volumes where an agency checks discovery deliberately.
- **Triggered by:** the chunk that builds a **real notification subsystem** (in-app notification center + a `notifications` table + the push/email fan-out) — agency-notified-on-response is one of its first consumers. Until that lands, adding a one-off accept/decline mailable would be a second bespoke email path that the subsystem would immediately subsume.
- **Resolution:** when the notification subsystem ships, emit an agency-facing notification on `accept`/`decline` (and migrate the send-request email onto the same fan-out so there is one notification spine, not a scatter of bespoke mailables).
- **Owner:** the future notification-subsystem workstream.
- **Status:** in-progress (S11.0 — notification subsystem mini-sprint). Chunk 1 (June 6, 2026) built the spine the resolution depends on: the custom `notifications` table, `NotificationType` vocabulary, per-user preferences, and the `NotificationService` emit seam. Chunk 2 (June 6, 2026) built the admins+managers fan-out resolver ([`Agency::notifiableMembers()`](../apps/api/app/Modules/Agencies/Models/Agency.php)) the resolution will reuse, but the **accept/decline agency emitter itself remains deferred**: it is a bucket-c site — there is no `agency_creator_relation.accepted/.declined` verb in `AuditAction`, only the generic `.updated`, so an in-app verb cannot be added under the one-vocabulary discipline without minting a net-new audit verb first (see the new "S11.0 left four notification sites…" entry below). **Chunk 3a + 3b (June 6, 2026)** closed the **user-facing-surface** portion of the subsystem (the notification center + badge + poll in Ch3a; the per-user preferences read/write + minimal in-app prefs UI in Ch3b) — but the **accept/decline emitter itself is still bucket-c deferred** (blocked on the net-new `agency_creator_relation.accepted/.declined` verb). Surfaced + deliberately deferred by Sprint 6.6b, June 3, 2026 ([review](reviews/sprint-6-6b-review.md)).

---

## Agency-side assignment notifications target the inviting user, not an agency-wide inbox/role

- **Where:** the Sprint 9 Chunk 2 notification set — [`SendAssignmentNotifications`](../apps/api/app/Modules/Campaigns/Listeners/SendAssignmentNotifications.php) (`DraftSubmittedForReviewMail`) and [`VerifyPostedContentJob`](../apps/api/app/Modules/Campaigns/Jobs/VerifyPostedContentJob.php) (`PostVerificationFailedMail`).
- **What we accepted in Sprint 9 Chunk 2 (June 5, 2026):** agency-facing notifications (draft-submitted-for-review, verification-failed) are addressed to the assignment's `invited_by_user_id` — the single user who sent the invite — mirroring the `ConnectionRequestMail` precedent. There is no agency-wide inbox, shared mailbox, or role fan-out, so only the inviting user is notified; another manager on the same agency sees nothing.
- **Risk:** low at Phase-1 volumes (one operator per assignment is the norm). The gap is shared visibility, not lost data — the assignment status is durable and visible on the campaign detail surface.
- **Triggered by:** the real notification subsystem (same trigger as the entry above) or the first agency that needs multiple operators to see review/verification events.
- **Resolution:** fan agency-facing notifications out to an agency-wide inbox/role when the notification subsystem lands (migrate these mailables onto the same spine).
- **Owner:** the future notification-subsystem workstream.
- **Status:** ⏳ in-progress, substantially resolved (S11.0 — notification subsystem mini-sprint). Chunk 1 (June 6, 2026) built the subsystem core and wired the draft-reviewed → creator proof consumer. **Chunk 2 (June 6, 2026) applied the agency-role fan-out** ([`Agency::notifiableMembers()`](../apps/api/app/Modules/Agencies/Models/Agency.php) → admins + managers, staff excluded) to the two **in-app** agency sites it covers — `draft_submitted` and `contracted` in [`SendAssignmentNotifications`](../apps/api/app/Modules/Campaigns/Listeners/SendAssignmentNotifications.php): each agency admin/manager now gets an in-app notification, no longer just the single `invited_by_user_id`. **Two deliberate residuals:** (1) the **email stays single-inviter** (D-6 — fanning email out is a louder change the resolution did not require; in-app fans out, email does not — commented at the seam); (2) the **third agency site, `PostVerificationFailedMail`** ([`VerifyPostedContentJob`](../apps/api/app/Modules/Campaigns/Jobs/VerifyPostedContentJob.php)), is a bucket-c site still email-only (no `assignment.verification_failed` audit verb exists — see the entry below). **Chunk 3a + 3b (June 6, 2026)** added the user-facing surface (center/badge/poll + the per-user preferences read/write + in-app prefs UI) so the fanned-out `draft_submitted`/`contracted` rows are now visible AND each operator can opt out per-type — but the `PostVerificationFailedMail` site stays bucket-c email-only. Surfaced + deliberately deferred by Sprint 9 Chunk 2, June 5, 2026 ([review](reviews/sprint-9-chunk-2-review.md)).

---

## S11.0 left four notification sites email-only + the accept/decline emitter + the approve/reject banner repoint (each blocked on a net-new AuditAction verb)

- **Where:** the S11.0 Chunk 2 retrofit deliberately scoped itself to the _zero-new-vocabulary_ sites — those whose `NotificationType` is already a member or is a clean enum-add (the `AuditAction` verb already exists). The following remain **email-only / not-yet-emitted**:
  - **`PostVerificationFailedMail`** — [`VerifyPostedContentJob`](../apps/api/app/Modules/Campaigns/Jobs/VerifyPostedContentJob.php) (agency-facing; would also fan out).
  - **`ResubmitRequestedMail`** (fresh **and** in-place, 2 modes) — [`CampaignAssignmentResolutionController`](../apps/api/app/Modules/Campaigns/Http/Controllers/CampaignAssignmentResolutionController.php) (creator-facing).
  - **`ContractAttachedMail`** — [`CampaignAssignmentContractController`](../apps/api/app/Modules/Campaigns/Http/Controllers/CampaignAssignmentContractController.php) (creator-facing).
  - **The accept/decline agency emitter** — [`CreatorConnectionRequestController::transition()`](../apps/api/app/Modules/Creators/Http/Controllers/CreatorConnectionRequestController.php) (an inline `relationship_status` flip today, no notification at all; the "Agency-notified-on-accept/decline" entry above).
  - **The `:945` approve/reject dashboard-banner repoint** — [`CreatorDashboardPage.vue`](../apps/main/src/modules/creators/pages/CreatorDashboardPage.vue) still reads `application_status` directly even though Chunk 2 now writes `creator.approved`/`creator.rejected` rows.
- **What we accepted in Sprint 11.0 Chunk 2 (June 6, 2026):** scoping the chunk to the clean retrofit + fan-out kept it a tight backend pair. The four sites above are **bucket-c**: each needs an in-app `NotificationType` value, but the one-vocabulary discipline (every `NotificationType` value MUST be a live `AuditAction` value — enforced by [`NotificationTypeEnumTest`](../apps/api/tests/Feature/Modules/Notifications/NotificationTypeEnumTest.php)) blocks the add because **no suitable `AuditAction` verb exists**: there is no `assignment.verification_failed` (only `assignment.live_verified`, the pass), no `contract.*` verb at all, and only the generic `agency_creator_relation.updated` for accept/decline (no `.accepted`/`.declined`). `assignment.resubmit_requested(_in_place)` _do_ exist in `AuditAction` but were deliberately curated OUT of `NotificationType` as internal transitions — un-excluding them is a reversal to weigh, not a neutral add. The **banner repoint** additionally requires a **frontend** change (held for Chunk 3).
- **Risk:** low. Every one of these events still has its existing email (or, for accept/decline, the durable `relationship_status` pull-signal); the gap is in-app immediacy + history for these specific events, plus the persistent "fake" banner. No data is lost.
- **Triggered by:** the next `AuditAction`-verb mint that naturally covers one of these (e.g. the Messaging system-message verbs, or a contract-lifecycle verb), OR a dedicated notifications cleanup pass. The banner repoint is naturally pulled in by Chunk 3 (the creator notification center) since the FE will already be reading the feed.
- **Resolution:** mint the missing `AuditAction` verb(s) under the naming convention (`<subject>.<verb>`), add the matching `NotificationType` case + the tripwire-list line, then emit in-app alongside the existing mail (the Ch1/Ch2 proof pattern — the agency sites reuse [`Agency::notifiableMembers()`](../apps/api/app/Modules/Agencies/Models/Agency.php)). Repoint the banner once Chunk 3's feed read exists.
- **Owner:** the notification-subsystem workstream (Chunk 3 / Messaging) or the relevant verb-minting sprint.
- **Status:** open. Surfaced + deliberately deferred by Sprint 11.0 Chunk 2, June 6, 2026.

---

## Deferred creator settings page (timezone correction + `theme_preference` persistence)

> **Update (2026-06-15, EU Locale Support chunk): the `preferred_language` half of this entry is being RESOLVED.** That chunk adds the persist-and-hydrate loop for UI locale — a `PATCH /api/v1/me` (+ `/admin/me`) locale-only self-update endpoint, client `localStorage` persistence, boot/login hydration (server-wins), and a `SetLocale` backend middleware — independent of a full settings page. What remains deferred under this entry is the **settings page itself** plus **`timezone` manual correction** and **`theme_preference` persistence** (the binary↔tri-state gap at the bottom of this entry is untouched). The endpoint added now is locale-only and rejects unknown fields with 422, so timezone/theme write-back is still net-new when the settings page lands.

- **Where:** there is no creator settings surface today. The fields that would live there: [`apps/api/app/Modules/Identity/Models/User.php`](../apps/api/app/Modules/Identity/Models/User.php) (`timezone`, `preferred_language`, `theme_preference`), set once at row-creation by [`apps/api/app/Modules/Identity/Services/SignUpService.php`](../apps/api/app/Modules/Identity/Services/SignUpService.php) and never updated afterward. The SPA reads them via `useAuthStore`/[`packages/api-client/src/types/user.ts`](../packages/api-client/src/types/user.ts) but has no surface to write them back.
- **What we accepted in Sprint 5 Chunk C (June 3, 2026):** Chunk C was re-scoped from "auto-detect + settings page" down to **auto-detect only** (capture the browser IANA tz at both sign-up entry points — D-c1/D-c3). The **settings page was deferred** because the Chunk-C inventory (S5/S7) found it is net-new/medium — the _first_ creator settings surface, with **no** creator settings route/page/nav item and **no** User self-update endpoint existing today — AND that `preferred_language` + `theme_preference` are _also_ client-only / never persisted after row creation (S7). A one-field tz settings page would just be torn out and rebuilt when language + theme need the same surface, so they should land together.
- **Risk:** low. Auto-detect (Chunk C) already makes the calendar correct-by-default for essentially every real creator; the missing settings page only blocks _manual correction_ of the three fields. Until it ships, a creator cannot change their timezone, UI language, or theme after sign-up.
- **Triggered by:** the first creator request to change language/theme/timezone in-app, or a future "creator account settings" chunk.
- **Resolution (the deferred chunk owns, as one surface):**
  1. The first creator settings **route + page + nav item**.
  2. A **net-new User self-update endpoint** (`users/me`-style, **own-record-only** authorization — a creator may only edit their own row).
  3. A **lean IANA timezone picker** — `v-autocomplete` over the _full_ `Intl.supportedValuesOf('timeZone')` (not a curated subset; a creator could be anywhere).
  4. **Persist `preferred_language` and `theme_preference`** through the same endpoint (today both are dropped after row creation).
- **Inventory findings (Sprint 5 follow-on pre-kickoff, 2026-06-04) — where a future build should start:**
  - **First user-self-update-of-`User` surface.** No PATCH/PUT self-update path exists today — only signup writes the four prefs, and `GET /me` is read-only ([`Identity/Routes/api.php:57`](../apps/api/app/Modules/Identity/Routes/api.php)). The endpoint is genuinely net-new; the creator wizard (`creators/me/wizard/*`) writes the **Creator** satellite, not the **User** row.
  - **The four prefs are P1 `users` columns:** `preferred_language`, `preferred_currency`, `timezone`, `theme_preference` ([`User.php:71`](../apps/api/app/Modules/Identity/Models/User.php) — `$fillable`).
  - **Normalisers need extraction, not a direct call.** `SignUpService::normaliseTimezone()` ([`SignUpService.php:299`](../apps/api/app/Modules/Identity/Services/SignUpService.php)) and `normaliseLanguage()` ([`SignUpService.php:281`](../apps/api/app/Modules/Identity/Services/SignUpService.php)) are **`private`** — reuse means lifting them to a shared helper/enum, not calling as-is.
  - **⚠ The real complexity is the persist-and-hydrate loop, not the form:**
    - **Theme** lives in `localStorage` (`catalyst.main.theme`) via [`useThemePreference.ts:66`](../apps/main/src/composables/useThemePreference.ts), applied to Vuetify through [`useTheme.ts:53`](../apps/main/src/composables/useTheme.ts) — but is **binary** client-side (`['light','dark']`, [`useThemePreference.ts:70`](../apps/main/src/composables/useThemePreference.ts)) while the **server enum + DB default are tri-state** (`light/dark/system` — [`ThemePreference.php:14`](../apps/api/app/Modules/Identity/Enums/ThemePreference.php); signup writes `System` at [`SignUpService.php:116`](../apps/api/app/Modules/Identity/Services/SignUpService.php)). That binary↔tri-state gap must be resolved (drop `system` server-side, or have the picker map it).
    - **Locale is thinner still — no client persistence, no hydration.** The switcher binds `v-model="locale"` straight onto vue-i18n ([`CreatorDashboardLayout.vue:108`](../apps/main/src/modules/creators/layouts/CreatorDashboardLayout.vue)); i18n **hard-defaults to `en`** ([`i18n/index.ts:71`](../apps/main/src/core/i18n/index.ts)) and **nothing reads `preferred_language`** to hydrate it, so the chosen language **resets on every reload**. The settings page must add both the write-back AND the on-login hydration.
- **Open decisions to settle at kickoff (NOT pre-decided):**
  1. **Endpoint placement** — `users/me/settings` (Identity; mirrors `GET /me`, which carries no `tenancy` alias and is **not** in the `tenancy.md` §4 allowlist) **vs** `creators/me/settings` (Creators; every `creators/me/*` route **is** §4-allowlisted, see [`tenancy.md`](security/tenancy.md) §4). The choice sets the allowlist cost.
  2. **Timezone on an explicit settings form: reject vs normalise.** Signup is non-rejecting by design (bad tz → UTC, never 422). On a deliberate settings picker a `422` ("not a valid timezone") is defensible; reusing the non-rejecting normaliser is also defensible. Reviewer call.
  3. **Is `preferred_currency` in scope?** No `Currency`/`CurrencyCode` enum exists; it is set from `config('app.default_currency')` at signup ([`SignUpService.php:114`](../apps/api/app/Modules/Identity/Services/SignUpService.php)) and is **not** "broken/client-only" like the other three. Include all four, or just the three that are currently un-persisted.
  4. **Dedicated `/creator/settings` route + a 3rd topbar item vs a dashboard section** (the creator topbar is a static two-item nav today).
- **Owner:** future creator-settings workstream.
- **Status:** open. Surfaced + deliberately deferred by Sprint 5 Chunk C, June 3, 2026 ([review](reviews/sprint-5-chunk-c-review.md)); pre-kickoff inventory pass added June 4, 2026 (Inventory findings above).

---

## Auto-detected timezone can capture a travel zone and cannot be corrected in-app (until the settings page ships)

- **Where:** [`apps/main/src/modules/auth/pages/SignUpPage.vue`](../apps/main/src/modules/auth/pages/SignUpPage.vue) (captures `Intl.DateTimeFormat().resolvedOptions().timeZone` at sign-up) → [`apps/api/app/Modules/Identity/Services/SignUpService.php`](../apps/api/app/Modules/Identity/Services/SignUpService.php) (`normaliseTimezone()`, persisted to `users.timezone`).
- **What we accepted in Sprint 5 Chunk C (June 3, 2026):** Chunk C captures the _browser's_ zone at registration. A creator who signs up (or accepts an invite) **while traveling** captures the travel zone, not their home zone. Because the creator settings page is deferred (entry above), there is currently **no in-app way to correct a wrong auto-detected zone**.
- **Risk:** low and rare. This is strictly better than the prior always-`'UTC'` behaviour (the calendar now renders in a real zone for the overwhelming majority who sign up at home), and the failure mode is "wrong-but-real zone for a traveling minority," not a broken calendar.
- **Triggered by:** the deferred creator settings page — its IANA picker is exactly the correction mechanism this limitation needs.
- **Resolution:** ship the creator settings page (entry above); manual tz correction resolves this automatically.
- **Owner:** future creator-settings workstream.
- **Status:** open (accepted limit, named honestly). Surfaced by Sprint 5 Chunk C, June 3, 2026 ([review](reviews/sprint-5-chunk-c-review.md)).

---

## Postgres FTS name/bio search on the creator roster (spec'd `tsvector`, not built)

- **Where:** spec at [`docs/03-DATA-MODEL.md:219`](03-DATA-MODEL.md) ("Postgres full-text index on `display_name`, `bio` — combined `tsvector` column"). No migration builds it; confirmed by the Sprint 4 Chunk 5 pre-kickoff inventory. The roster list that would consume it is [`apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php`](../apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php).
- **What we accepted in Sprint 4 Chunk 5 (June 3, 2026):** D-c5-2 deferred FTS name/bio search to Sprint 6 (Internal creator matching). The roster ships with the four filters that have real backing today (status / country / language / category); name/bio search needs net-new infrastructure — a generated `tsvector` column + GIN index, **a SQLite-divergence guard** (the GIN/`to_tsvector` path is Postgres-only; the local + CI test DB is SQLite `:memory:`, which has no `tsvector`), and a query helper — that belongs with Sprint 6's matching engine, not bolted onto a list chunk.
- **Risk:** low. The list is useful and complete without free-text search at Phase-1 roster volumes; the four structured filters narrow effectively. The cost is purely a missing convenience until Sprint 6.
- **SQLite-divergence note:** unlike the `categories` filter — which uses `whereJsonContains`, and degrades gracefully (Postgres `@>`/GIN vs SQLite `json_each`, both supported by the query grammar) — there is **no portable `tsvector` equivalent on SQLite**. Sprint 6 must either guard the FTS path by driver (Postgres-only, with a `LIKE`/`ILIKE` fallback on SQLite) or accept that the FTS branch is exercised only in Postgres CI.
- **Triggered by:** Sprint 6 (Internal creator matching) — the natural home for search + the talent-pool/metrics/availability filters deferred alongside it.
- **Resolution:** in Sprint 6, add the generated `tsvector` column + GIN index (pgsql-guarded migration), a driver-aware query helper (FTS on Postgres, `ILIKE` fallback on SQLite), and wire a `?q=` param into the roster/matching endpoint.
- **Owner:** Sprint 6 matching workstream.
- **Status:** **CLOSED** — Sprint 6 Chunk 1 (2026-06-03, D-1/D-3, [review](reviews/sprint-6-chunk-1-review.md)). Built exactly as the resolution sketched, scoped to **name/bio** (handle search is a separate deferred entry below):
  - Migration `2026_06_03_100001_add_search_vector_to_creators_table.php` adds a **pgsql-guarded** STORED generated column `search_vector = to_tsvector('simple', display_name || bio)` + `idx_creators_search_gin` GIN index. The entire `ALTER`/index lives behind `getDriverName() === 'pgsql'`, mirroring the `idx_creators_categories_gin` block — so the column **does not exist on SQLite** and the test schema is untouched.
  - `AgencyCreatorController::applySearchFilter` is **driver-aware** (the one filter that needs an explicit branch — FTS has no portable grammar degrade): Postgres `search_vector @@ plainto_tsquery('simple', ?)`; SQLite `LOWER(display_name|bio) LIKE ? ESCAPE '\'`. `?q=` is threaded controller → `roster.api.ts` (`RosterListParams.q`) → the page's debounced search box.
  - **Untestable-seam discipline (D-3):** the SQLite `ILIKE` fallback is the CI-exercised path and is fully tested (narrows by name + bio; unmatched→0 break-revert; blank no-op; wildcard escaping). The Postgres FTS branch ships with a dormant `markTestSkipped()` counterpart (live the day Postgres CI lands) **and** was manually verified against the live local Postgres 16 (port 5435) on a throwaway `catalyst_test` DB — all 24 roster tests green incl. the otherwise-skipped FTS assertion (recorded in the chunk review). The `'simple'` config minimizes the FTS-lexeme vs ILIKE-substring divergence; the residual difference is documented, not papered over.
- **Follow-up — FTS/filter logic is now SHARED (Sprint 6.6a, 2026-06-03, D-3, [review](reviews/sprint-6-6a-review.md)):** the Sprint 6.6a discovery read-path needed the **same** name/bio FTS + country/language/category filters against the global `creators` pool. Rather than copy the driver-aware branch (a copy would drift, and the Postgres path is the untestable seam above), `applySearchFilter` + `applyCreatorFilters` were **extracted from `AgencyCreatorController` into a shared trait** [`App\Modules\Agencies\Concerns\FiltersCreatorColumns`](../apps/api/app/Modules/Agencies/Concerns/FiltersCreatorColumns.php), now `use`d by both the roster controller and the new `AgencyCreatorDiscoveryController`. The extraction is **behavior-preserving** (the roster controller's existing tests stayed green — the safety net) and keeps the FTS branch **single-source**. The trait methods are `@template`d on the model so they accept any `Builder<TModel>` (the roster's relation builder + discovery's `Builder<Creator>`). The **availability filter was NOT extracted** — it's relation-coupled (plucks relation `creator_id`s) and has no meaning against the global pool.

---

## A real availability filter on the agency roster (the cheap-signal design problem)

- **Where:** [`apps/main/src/modules/roster/pages/CreatorRosterPage.vue`](../apps/main/src/modules/roster/pages/CreatorRosterPage.vue) ships availability as a **disabled affordance** (D-4); [`apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php`](../apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php) has no availability filter. Availability data lives in `creator_availability_blocks` as **per-creator RRULE recurrence**, not a stored status.
- **What we accepted in Sprint 6 Chunk 1 (June 3, 2026):** D-5 — a _real_ availability filter is **deferred as a design problem, not just effort.** The Chunk-1 inventory reframed the scope: availability was assumed to be a stored field that a filter could read, but there is **no stored availability status**. Answering "is this creator free in window X?" for a roster page means expanding each creator's RRULE set (N expansions per page) — a second spine of query weight, not an extension of the FTS chunk. So availability ships as an inert affordance (faded, span-wrapped tooltip "Availability filtering is coming soon", **issues no query** — a 0-results from an empty-data query reads as broken), exactly like the metrics affordance.
- **Risk:** none today (the affordance is honest about being unbuilt). The cost is a missing filter until the design decision is made.
- **Triggered by:** an agency workflow that needs to filter the roster by who's free — likely the campaign-matching work that consumes availability.
- **Resolution (two options sketched at deferral, to be chosen deliberately):**
  - **(a) Denormalized roster-wide signal:** maintain a cheap per-creator column (e.g. `next_free_date` / a coarse availability bucket) updated when availability blocks change, so the roster filter is a plain indexed `WHERE`. Cheap to query, but adds a denormalization to keep in sync (write-time cost + a backfill).
  - **(b) Accept N RRULE expansions per page:** expand each rostered creator's recurrence at query time for the requested window. No denormalization, but O(roster-size) expansion per page load — needs a bound (page size cap) and likely a cache.
  - Pick one consciously after measuring expected roster sizes + the query window's shape; do not bolt either onto a list/search chunk.
- **Owner:** the chunk that first needs availability-based roster filtering.
- **Status:** **CLOSED** — Sprint 6.5 (2026-06-03, D-1…D-6, [review](reviews/sprint-6-5-review.md)). The Sprint-6.5 read-pass reframed the choice: the question isn't (a) vs (b) but **what the filter MEANS** — there is no "available now" status to denormalize; availability is "no overlapping hard block in a date range [from, to]" (the staffing question). That ruled out the simple scalar of (a) (a range query can't read a single `next_free_date`), and (b)'s naive per-page expansion would desync pagination counts. Built instead as **approach A (per-page/whole-filtered-set expansion with CORRECT counts), hard-only**:
  - A batch `AvailabilityExpansionService::expandMany()` (the existing per-creator `expand()` refactored to share an `assemble()` path — batch == loop by construction, not a reimplementation; pinned by `AvailabilityExpandManyTest`) loads all creators' one-off + recurring blocks in **2 queries**, expands per creator.
  - `AgencyCreatorController::index` expands the **filtered** relation set, collects the busy (overlapping-hard) creator ids, and applies them as a `whereNotIn` **before** `->paginate()` — so the availability exclusion becomes a real SQL predicate once PHP knows the busy set, keeping `meta.total`/`last_page`/page contents correct (no filter-within-page). Soft blocks never exclude (mirrors `AvailabilityConflictService`). Window is day-granular + inclusive of the `to` day, clamped to 366 days.
  - FE: the disabled affordance flipped to two native `type="date"` inputs threaded through `RosterListParams` → `loadRoster()` → `roster.api.ts` (both-required; one-sided range sends no param).
  - The whole-filtered-set expansion is **scale-bounded** — see the new entry directly below for the promote-to-C trigger.

---

## Availability roster filter is scale-bounded — promote to a materialized busy-intervals table (approach C) when rosters grow

- **Where:** [`apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php`](../apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php) `applyAvailabilityFilter()` + [`apps/api/app/Modules/Creators/Services/Availability/AvailabilityExpansionService.php`](../apps/api/app/Modules/Creators/Services/Availability/AvailabilityExpansionService.php) `expandMany()`.
- **What we accepted in Sprint 6.5 (June 3, 2026):** D-5 — the real availability filter (entry directly above) is built with **filter-before-pagination + correct counts (approach A)**: to know who's available _before_ counting/slicing, the controller expands **every creator in the FILTERED relation set** (not just the 25 on the page) over the requested window. At Phase-1 roster volumes this is fine and deliberately right-sized — the work is **bounded** on two axes: the filtered set is one agency's roster (the agency-scoped relation set, not the global creators table), and the per-creator recurrence expansion is bounded by the 366-day window clamp (`MAX_WINDOW_DAYS`). The query cost is flat in page count (~1 pluck + 2 block queries + the 2 paginate queries), not O(creators × pages). **But it does not scale indefinitely:** the whole-filtered-set expansion grows with a single agency's roster size, and a very large roster (or a hot filter) turns the per-request PHP expansion into a measurable cost.
- **Risk:** none today (Phase-1 rosters are small + bounded). The cost materializes only when an agency's roster grows large or this filter becomes hot.
- **Honest-deviation guard already in place:** the build flagged that if the _filtered relation set_ were ever unbounded in some query path, the expansion must NOT ship — it would be silently unbounded. It is bounded (per-agency roster + window clamp), so this is a **scale ceiling, not an unbounded vector**. The ceiling is named here rather than discovered in production.
- **Triggered by (the promote-to-C trigger):** **rosters exceed a meaningful volume** (a single agency carrying many thousands of relations) **OR** this roster query shows up in **slow-query logs** / the matching-engine performance pass flags it.
- **Resolution (approach C — deliberately deferred, needs net-new scheduler infra):** maintain a **materialized busy-intervals table** (`creator_busy_intervals`: `creator_id`, `starts_at`, `ends_at`, hard-only) populated by a **scheduled expansion job** that pre-expands each creator's RRULE set over a rolling horizon (and re-runs on availability-block writes). The roster filter then becomes a plain indexed `WHERE NOT EXISTS (busy interval overlapping [from, to])` — a real SQL predicate that joins the paginated query directly, eliminating the per-request PHP expansion entirely. The same `AvailabilityExpansionService` feeds the job, so the expansion logic stays single-source. C was not built now because it needs a scheduler + a backfill + an invalidation path — infrastructure for a scale problem we don't have yet (same discipline as the FTS untestable-seam: right-sized now, ceiling named, upgrade triggered).
- **Owner:** the matching-engine performance pass / the first agency whose roster filter shows in slow-query logs.
- **Status:** open. Surfaced + deliberately deferred by Sprint 6.5, June 3, 2026 ([review](reviews/sprint-6-5-review.md)).

---

## Handle search on the agency roster (`creator_social_accounts.handle`)

- **Where:** the roster `?q=` FTS (Sprint 6 Chunk 1) searches **name/bio only** — the spec'd `tsvector` is over `creators(display_name, bio)`. The handle lives on a different table, [`creator_social_accounts.handle`](../docs/03-DATA-MODEL.md), one row per (creator, platform).
- **What we accepted in Sprint 6 Chunk 1 (June 3, 2026):** D-2 — handle search is **deferred**. It's outside the spec'd name/bio `tsvector` and needs a join to `creator_social_accounts` + a second search path (a creator has multiple handles across platforms) — a scope multiplier on a chunk whose one real spine was FTS. Name/bio is the spec'd surface; handles become rich (verified, metric-bearing) only when the social adapters land, which is the natural home for searching them.
- **Risk:** low — agencies search their roster by name far more than by raw handle at Phase-1 volume; the four structured filters + name/bio FTS cover the common cases.
- **Triggered by:** the social-adapter work (when handles become first-class, synced, metric-bearing) OR an explicit agency need to find a creator by @handle.
- **Resolution:** extend the roster search to also match `creator_social_accounts.handle` — either via a `whereHas('socialAccounts', …)` `ILIKE`/FTS branch joined into the existing `?q=` path, or a dedicated handle index once handles are normalized + deduped by the adapters. Mind the driver-aware seam already established for the name/bio FTS.
- **Owner:** social-adapter workstream.
- **Status:** open. Surfaced + deliberately deferred by Sprint 6 Chunk 1, June 3, 2026 ([review](reviews/sprint-6-chunk-1-review.md)).

---

## Unindexed roster filters: `agency_creator_relations.relationship_status` + `creators.primary_language`

- **Where:** [`apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php`](../apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorController.php) — the `?status=` and `?language=` filters. Schema: [`2026_05_14_100007_create_agency_creator_relations_table.php`](../apps/api/database/migrations/2026_05_14_100007_create_agency_creator_relations_table.php) (no index on `relationship_status`) and [`2026_05_14_100000_create_creators_table.php`](../apps/api/database/migrations/2026_05_14_100000_create_creators_table.php) (no index on `primary_language`; `country_code` and `categories` ARE indexed — `idx_creators_country_code`, GIN `idx_creators_categories_gin`).
- **What we accepted in Sprint 4 Chunk 5 (June 3, 2026):** D-c5-1 shipped these two filters without adding indexes. Both run **behind the agency-scoped relation set** — the query is already constrained to one agency's `agency_creator_relations` rows (tenancy scope + the belt-and-suspenders `where('agency_id', …)`), so the filtered cardinality is the agency's roster size, not the global table. At Phase-1 volumes a sequential scan over one agency's relations is negligible.
- **Risk:** low at Phase-1 volume; grows only if a single agency's roster becomes very large (thousands+).
- **Triggered by:** Sprint 6's matching engine (which will profile roster queries under realistic volume) OR the first agency whose roster query shows up in slow-query logs.
- **Resolution:** add a B-tree index on `agency_creator_relations(agency_id, relationship_status)` and, if `primary_language` filtering proves hot, `creators(primary_language)`. Defer until a measured need exists.
- **Owner:** Sprint 6 matching workstream / performance pass.
- **Status:** open. Surfaced + deliberately deferred by Sprint 4 Chunk 5, June 3, 2026 ([review](reviews/sprint-4-chunk-5-review.md)).

---

## Heavy Vuetify components (`VSelect` / `VDataTableServer`) leak across jsdom mounts — component-spec stub pattern

- **Where:** [`apps/main/src/modules/roster/pages/CreatorRosterPage.spec.ts`](../apps/main/src/modules/roster/pages/CreatorRosterPage.spec.ts) (the pattern's first use), against [`CreatorRosterPage.vue`](../apps/main/src/modules/roster/pages/CreatorRosterPage.vue). Contrast: [`BrandListPage.spec.ts`](../apps/main/src/modules/brands/pages/BrandListPage.spec.ts) survives 7 full mounts only because it has **no** `v-select`.
- **What we accepted in Sprint 4 Chunk 5 (June 3, 2026):** Vuetify's `VSelect` (its `VOverlay`/`VMenu` internals teleport to `<body>` and are not reclaimed on unmount) and `VDataTableServer` (retains a large tree) **leak across jsdom mounts** and OOM the Vitest worker at ~3–4 full renders. So `CreatorRosterPage.spec` renders the **real** data-table in **exactly one** row-DOM test (the load-bearing D-c5-4 non-navigating-row assertion hits real DOM there) and **stubs** `VDataTableServer` in the other four cases, which drive the filter refs directly + assert against the mocked API. `VSelect` is always stubbed; the read-only rating is rendered as static star `v-icon`s rather than `v-rating` (another jsdom memory hog).
- **Risk:** **none today** — coverage for the roster surface is intact (logic, filters, empty/error states via refs + mock; row DOM + no-navigation via the one real mount). The cost is a test-ergonomics constraint, not a coverage gap.
- **Triggered by:** the **next rich agency-SPA list** — **Sprint 6's matching / roster-management view**, which will carry _more_ selects + filters (talent pools, metrics/availability, FTS search box) and so hits the same wall harder. The stub-the-heavy-components pattern scales poorly as a single page accrues many heavy controls.
- **Resolution (Sprint 6 decides deliberately):** either (a) keep + formalize the "render one real table, stub the rest" pattern (cheap, fast, but table-DOM coverage stays thin), or (b) stand up **Playwright** table-DOM coverage for the matching view and let component specs stub freely. Pick one consciously rather than discovering the OOM mid-build.
- **Owner:** Sprint 6 matching workstream.
- **Status:** **CLOSED** — Sprint 6 Chunk 1 (2026-06-03, D-6, [review](reviews/sprint-6-chunk-1-review.md)) chose **option (b)** deliberately. The inventory corrected the assumption that Playwright was greenfield — it's already stood up + running in the `e2e-main` CI job (10 specs), so adding a roster spec is cheap. `playwright/specs/roster-search-and-affordances.spec.ts` covers the **real** `v-data-table-server` DOM + the search-narrows-the-table flow + the disabled-affordance tooltips against actual seeded rows (via a new `_test/agencies/{agency}/roster-creators` helper). The `CreatorRosterPage.spec.ts` now stubs the heavy components freely (`VSelect`, `VDataTableServer`, `VTextField`) and drives refs directly — the OOM-prone "render one real table" mount is retained for the existing row-DOM test but the chunk did **not** push the workaround further as this entry feared. The pattern is now: heavy table/search/filter DOM → Playwright; logic/filter/empty/error → stubbed component specs.

---

## ⚠️ Deferred `creators.signed_master_contract_id` → `contracts.id` FK (column is temporarily MULTI-MEANING)

- **Where:** [`apps/api/database/migrations/2026_05_14_100000_create_creators_table.php`](../apps/api/database/migrations/2026_05_14_100000_create_creators_table.php) (the FK-less column) + the three writers of `creators.signed_master_contract_id`:
  - [`apps/api/app/Modules/Creators/Services/CreatorWizardService.php`](../apps/api/app/Modules/Creators/Services/CreatorWizardService.php) `acceptClickThroughContract()` — writes a **real `contracts.id`** (Sprint 4 Chunk 4, the correct semantic).
  - [`apps/api/app/Modules/Creators/Jobs/ProcessEsignWebhookJob.php:111`](../apps/api/app/Modules/Creators/Jobs/ProcessEsignWebhookJob.php) — writes an **`integration_events.id` sentinel** (NOT a contracts.id).
  - [`apps/api/app/Modules/Creators/Services/WizardCompletionService.php:133`](../apps/api/app/Modules/Creators/Services/WizardCompletionService.php) — writes a **`now()->timestamp` unix-timestamp sentinel** (NOT a contracts.id).
- **What we accepted in Sprint 4 Chunk 4 (June 2, 2026):** D-c4-1 called for adding the spec'd `creators.signed_master_contract_id` → `contracts.id` FK constraint now that the `contracts` table exists. We **deferred the DB-level constraint** because the column is currently **multi-meaning** — it holds three structurally incompatible kinds of value depending on which path wrote it (a real `contracts.id`, an `integration_events.id`, and a unix timestamp). Adding a hard FK today would immediately violate on the two vendor sentinel paths and break their tests. The click-through path (this chunk) is correct: it writes a genuine `contracts.id` and the Eloquent `Creator::masterContract()` relation resolves it.
- **Risk:** a latent data-integrity landmine. Until unified, `signed_master_contract_id` cannot be trusted as a real FK — `Creator::masterContract()` resolves to `null` for the two sentinel paths (the sentinel value is not a real `contracts.id`), and any future code that JOINs on this column will silently mis-resolve. No FK protects against orphaned/garbage values today.
- **Mitigation today:** step-8 satisfaction (`CompletenessScoreCalculator`) only checks `signed_master_contract_id IS NOT NULL` (presence, not validity), which all three writers satisfy, so the wizard behaves correctly. The multi-meaning is invisible to the wizard but real at the data layer.
- **Triggered by:** the **e-sign vendor adapter chunk** (the next Sprint-4 e-sign workstream). It MUST NOT be missed there.
- **Resolution (the vendor chunk owns this, in order):**
  1. Convert `ProcessEsignWebhookJob` to create a real `contracts` row (vendor envelope: `signature_provider=docusign|dropboxsign`, `signature_envelope_id`, `sent_at`, `status=signed`) and set `signed_master_contract_id` to that row's id — replacing the `integration_events.id` sentinel.
  2. Convert `WizardCompletionService::contractReturn()` likewise — replacing the `now()->timestamp` sentinel with a real `contracts.id`.
  3. Backfill any pre-existing sentinel rows to real `contracts` rows.
  4. **Only then** add the DB-level FK constraint (`signed_master_contract_id` → `contracts.id`, `nullOnDelete`) in a migration. Add a `Sprint4MigrationTest`-style assertion that the constraint exists.
- **Owner:** the e-sign vendor adapter chunk (Sprint 4 e-sign workstream / spec-native S9).
- **Status:** open. Surfaced + deliberately deferred by Sprint 4 Chunk 4, June 2, 2026 ([review](reviews/sprint-4-chunk-4-review.md)).

---

## Read-receipts ("which sections were viewed") for contract acceptance

- **Where:** the contract step — [`apps/api/app/Modules/Creators/Services/ContractTermsRenderer.php`](../apps/api/app/Modules/Creators/Services/ContractTermsRenderer.php) (terms render) + the click-through accept path. Spec reference: [`docs/20-PHASE-1-SPEC.md`](20-PHASE-1-SPEC.md) Step 8 (`:420` — "which sections were viewed").
- **What we accepted in Sprint 4 Chunk 4 (June 2, 2026):** D-c4-7 scoped read-receipts OUT. The spec's "which sections were viewed" is **viewing telemetry**, not acceptance evidence — it is not part of the `contracts` shape (`03-DATA-MODEL.md §8`), and conflating it with the acceptance record would muddy what `signed_signature_data` means (binding-signature evidence: method + IP/UA + timestamp). The structured acceptance record (this chunk) is complete without it.
- **Risk:** low. Read-receipts are a nice-to-have evidentiary enhancement (proof the creator scrolled through each clause), not a correctness or compliance blocker for the click-through binding signature, which the master agreement §10 already establishes as legally effective.
- **Triggered by:** the e-sign vendor adapter chunk (the natural home — vendors capture per-section view events), OR a compliance-hardening pass.
- **Resolution:** capture per-section view telemetry (likely a separate `contract_view_events` table or a vendor-supplied field), kept distinct from `signed_signature_data`. Defer to the vendor chunk.
- **Owner:** e-sign vendor adapter chunk.
- **Status:** open. Surfaced + deferred by Sprint 4 Chunk 4, June 2, 2026.

---

## `creators.click_through_accepted_at` is now denormalized (eventual removal)

- **Where:** [`apps/api/database/migrations/2026_05_15_100002_add_click_through_accepted_at_to_creators_table.php`](../apps/api/database/migrations/2026_05_15_100002_add_click_through_accepted_at_to_creators_table.php) (the column) + readers: [`CreatorResource`](../apps/api/app/Modules/Creators/Http/Resources/CreatorResource.php) (surfaces it), [`CreatorWizardService::acceptClickThroughContract()`](../apps/api/app/Modules/Creators/Services/CreatorWizardService.php) (idempotency guard keys off it).
- **What we accepted in Sprint 4 Chunk 4 (June 2, 2026):** D-c4-3 made the `contracts` row the source of truth for "contract step satisfied" (step-8 now keys off `signed_master_contract_id`, no longer off `click_through_accepted_at`). We **kept `click_through_accepted_at` set** as a denormalized convenience rather than deprecating it — low-risk, avoids touching unrelated reads (`CreatorResource` still exposes it; the accept idempotency guard still uses it). The acceptance timestamp is now redundant with `contracts.signed_at`.
- **Risk:** minor denormalization drift potential — two sources for the same timestamp (`creators.click_through_accepted_at` and `contracts.signed_at`). They are written in the same transaction so cannot diverge today, but a future writer that updates one without the other would.
- **Triggered by:** a schema-cleanup pass once the deferred FK lands and `masterContract()` is a reliable join (then `click_through_accepted_at` can be derived from `masterContract.signed_at`).
- **Resolution:** repoint `CreatorResource` + the accept idempotency guard at `masterContract()->signed_at` / `signed_master_contract_id`, then drop the column in a migration. Estimated ~30 minutes.
- **Owner:** the schema-cleanup pass following the deferred-FK resolution (above).
- **Status:** open. Surfaced by Sprint 4 Chunk 4, June 2, 2026.

---

## No versioned retrieval of the master agreement text a creator actually accepted

- **Where:** [`ContractTermsRenderer::render()`](../apps/api/app/Modules/Creators/Services/ContractTermsRenderer.php) always renders `CURRENT_VERSION`'s markdown, regardless of caller. `GET /api/v1/creators/me/wizard/contract/terms` (the ONLY creator-facing terms endpoint) takes no version parameter and cannot return anything else. `CreatorResource` exposes `has_signed_master_contract` (boolean) and `click_through_accepted_at` (timestamp) — never `contracts.version` or `contracts.body_markdown` (the accept-time snapshot, which the row genuinely stores per `CreatorWizardService::acceptClickThroughContract()`).
- **What we accepted in AH-098 (creator profile "Master agreement" section, 2026-09-04):** the new profile panel reuses the SAME endpoint + renderer the wizard's Step 8 click-through uses (`MasterAgreementTerms.vue`, extracted this batch — "one rendering path, two hosts, never a copy"). Both re-reads — the wizard step's own re-entry AND the new profile panel — show the CURRENT agreement text, never the version the creator actually clicked through on. Today this is invisible (only one version, `1.1`, has ever shipped — see `docs/reviews/master-agreement-v1-1-review.md`), but the moment a `1.2` ships, every creator who accepted `1.1` sees `1.2`'s text on both re-reads with no indication anything changed. Named honestly rather than silently: the profile panel does NOT claim "this is what you agreed to" anywhere in its copy — it shows the acceptance date and the current text as two separate facts, deliberately not implying they're the same document.
- **Risk:** low today (single version in production), but grows the moment the agreement text is amended. No compliance exposure identified — the binding acceptance evidence (`contracts.signed_signature_data`: method + IP/UA + timestamp + the semver string `1.1`) is intact and unaffected; this gap is purely about what a creator SEES on re-read, not what was legally captured at accept time.
- **Triggered by:** the first `CURRENT_VERSION` bump past `1.1`, OR a support/compliance ask for "show creators exactly what they agreed to."
- **Resolution (not built, cost was reported rather than absorbed into AH-098):** a new creator-facing endpoint (or a resource-shape addition surfacing `contracts.version` + a way to render the accept-time `body_markdown` snapshot) — genuinely a new API surface, not a mechanism tweak, hence out of a fast-batch's scope. Cheapest version: expose `contracts.version` (the integer) on `CreatorResource` so at least the profile panel COULD say "you accepted v1.1" even while still rendering current text below it — still a resource-shape change, still deferred.
- **Owner:** whichever chunk next bumps `ContractTermsRenderer::CURRENT_VERSION`.
- **Status:** open. Surfaced by AH-098, 2026-09-04.

---

## Full API test suite needs `memory_limit=2G` (unrelated big-CSV test OOMs at 128M)

- **Where:** [`apps/api/tests/Feature/Modules/Creators/BulkInviteCsvParserTest.php`](../apps/api/tests/Feature/Modules/Creators/BulkInviteCsvParserTest.php) ("rejects a CSV exceeding the 5MB hard cap" builds a 300k-row CSV in memory).
- **What we accepted (June 2, 2026, noted during Sprint 4 Chunk 4):** running the **entire** suite via `php artisan test` at PHP's default 128M `memory_limit` OOMs partway through (cumulative across the run, surfacing at the big-CSV test). The suite is green only at a raised limit: `php -d memory_limit=2G vendor/bin/pest`. Separately, `php artisan test --parallel` trips a pre-existing `use RuntimeException` non-compound-name warning in `Sprint3Chunk2InvariantsTest.php`. Neither is related to any feature code — they're test-harness ergonomics.
- **Risk:** low, but a footgun: "all green" silently depends on remembering the memory flag. A contributor running the documented default command sees a scary FatalException unrelated to their change.
- **Mitigation today:** scoped runs (per-module/per-dir) stay under 128M; the raised-limit full run is documented in chunk reviews.
- **Triggered by:** a CI/test-harness tidy-up, OR the next chunk that touches the bulk-invite CSV test.
- **Resolution:** either set `memory_limit=2G` in the test bootstrap / `phpunit.xml` (`<ini>`), or rewrite the big-CSV assertion to stream/stub the size check instead of materialising 300k rows; and fix the `Sprint3Chunk2InvariantsTest` import so `--parallel` is clean. Estimated ~20 minutes.
- **Owner:** test-harness tidy-up / next bulk-invite-touching chunk.
- **Status:** open. Surfaced by Sprint 4 Chunk 4, June 2, 2026.

---

## Creators feature dir OOMs at 128M in one process (unrelated Stripe-mock test)

- **Where:** running the whole [`apps/api/tests/Feature/Modules/Creators`](../apps/api/tests/Feature/Modules/Creators) directory in a single process hits PHP's default 128M `memory_limit` with a fatal inside an unrelated Stripe-mock test; it passes with `php -d memory_limit=512M`.
- **What we accepted (June 5, 2026, noted during the contract-gate-decouple chunk):** this is a _narrower_ scope than the full-suite 2G entry above — it shows the existing entry's "scoped runs (per-module/per-dir) stay under 128M" mitigation is **no longer true for the Creators dir specifically**. The whole-dir run now needs `-d memory_limit=512M`. Unrelated to any feature code in this chunk — surfaced only because this chunk's verification ran the whole Creators dir at once.
- **Risk:** low, but a latent CI hazard: a job that runs `tests/Feature/Modules/Creators` as one process at the default limit will see a FatalException unrelated to the change under test. Combined with the 2G full-suite entry, "all green" silently depends on remembering a memory flag at multiple granularities.
- **Mitigation today:** run the Creators dir with `php -d memory_limit=512M` (or finer-grained per-file runs).
- **Triggered by:** the same test-harness tidy-up as the 2G entry — ideally fixed together by setting `memory_limit` in `phpunit.xml` `<ini>` and/or making the offending Stripe-mock test release memory between cases.
- **Resolution:** fold into the test-harness `memory_limit` fix (set the limit in bootstrap/`phpunit.xml`), or identify and tighten the leaking Stripe-mock test so the Creators dir runs clean at 128M. Estimated ~15 minutes (on top of the 2G entry's fix).
- **Owner:** test-harness tidy-up.
- **Status:** open. Surfaced by the contract-gate-decouple chunk, June 5, 2026.

---

## Defensive `requireAgencyUser` guard for agency-shell routes

- **Where:** [`apps/main/src/core/router/guards.ts`](../apps/main/src/core/router/guards.ts) (new guard, symmetric to the existing `requireOnboardingAccess`) + the `meta.guards` arrays on every `appRoutes` entry in [`apps/main/src/modules/auth/routes.ts`](../apps/main/src/modules/auth/routes.ts) (`app.dashboard`, `brands.*`, `agency-users.list`, `creator-invitations.bulk`, `settings`).
- **What we accepted in Sprint 3 stabilization (May 18, 2026):** `SignInPage.vue` and `VerifyTotpPage.vue` were patched to dispatch post-login by `user.attributes.user_type` — creators land on `/onboarding`, every other user_type lands on `/`. That closes the bulk-invite → magic-link → sign-up → sign-in → wrong-layout misroute the user actually hit. It does NOT close the deeper case: a creator who knows the URLs (or whose browser autocompletes `/brands` from history) and manually navigates to an agency surface will still render the agency shell behind `requireAuth` alone, because `requireAuth` does not inspect `user_type`. The asymmetric companion guard `requireOnboardingAccess` already bounces non-creators OUT of wizard routes (`apps/main/src/core/router/guards.ts § 181-211`); the inverse — bouncing creators OUT of agency routes — is absent.
- **Risk:** non-functional surface confusion. A creator can render `BrandListPage`, `AgencyUsersPage`, `BulkInvitePage`, `SettingsPage`, and `DashboardPlaceholderPage` if they navigate by URL — none of these have backend permissions that grant a creator any state-changing affordance (the backend's `tenant-required` middleware + role checks fail every mutation), so the worst case is a visually broken page (empty tables, 403 banners on actions, no membership context). It is NOT a security gap — the backend is the SOT for authorization. It IS a polish gap that breaks the user's mental model of where they live in the app.
- **Mitigation today:** post-login dispatch is now correct for the canonical entry path (sign-in → home). Creators arriving on agency URLs by other means (bookmark, history, copy-paste from a teammate's URL) still see the wrong shell.
- **Triggered by:** the next router-touching chunk OR a deliberate UX-polish sweep across both SPAs.
- **Resolution:** add `requireAgencyUser` guard (symmetric to `requireOnboardingAccess`) that redirects `user_type === 'creator'` → `{ name: 'onboarding.welcome-back' }` and falls through for every other user_type. Apply to every `appRoutes` entry. Add the architecture-test counterpart that walks `appRoutes` and asserts every entry carries the guard. Estimated effort: ~30 minutes including tests + the parity architecture-test.
- **Owner:** next router-touching chunk OR Sprint 4 polish.
- **Status:** **CLOSED** — Sprint 6 Chunk 1 (2026-06-03, D-7, [review](reviews/sprint-6-chunk-1-review.md)). `requireAgencyUser` added to `guards.ts` (+ `GuardName` union + registry), redirecting `user_type === 'creator'` → `onboarding.welcome-back` and falling through for every other type. Wired **second** in the chain (`requireAuth → requireAgencyUser → [requireMfaEnrolled → requireAgencyAdmin]`) so a creator is bounced before the MFA/admin checks. **Scope refinement vs the original "every `appRoutes` entry"**: applied to every **agency-shell** route (`layout: 'agency'` — the 9 entries: dashboard, roster, brands.{list,create,detail,edit}, agency-users, creator-invitations.bulk, settings). The one `appRoutes` exception is `accept-invitation` — a public pre-auth landing (`layout: 'auth'`, no `requireAuth`) where the guard cannot run; it's documented inline + asserted excluded. The route-walking arch-test `agency-routes-agency-user-guard.spec.ts` pins (1) the full agency-shell set, (2) every such route carries the guard after `requireAuth`, (3) `accept-invitation` does NOT. Guard unit tests cover the creator redirect + each non-creator fall-through + defensive no-user + registry. The pre-existing MFA arch-test's exact-order assertion was updated for the inserted guard.

---

## Audit remaining auth-flow pages for per-field 422 rendering parity

- **Where:** the deferred surfaces from the Sprint 3 stabilization audit (May 18, 2026) — [`apps/main/src/modules/auth/pages/ForgotPasswordPage.vue`](../apps/main/src/modules/auth/pages/ForgotPasswordPage.vue), [`EnableTotpPage.vue`](../apps/main/src/modules/auth/pages/EnableTotpPage.vue), [`DisableTotpPage.vue`](../apps/main/src/modules/auth/pages/DisableTotpPage.vue), [`VerifyTotpPage.vue`](../apps/main/src/modules/auth/pages/VerifyTotpPage.vue) plus the three admin SPA mirrors under [`apps/admin/src/modules/auth/pages/`](../apps/admin/src/modules/auth/pages/) (`EnableTotpPage.vue`, `DisableTotpPage.vue`, `VerifyTotpPage.vue`). The reference pattern is [`BrandCreatePage.vue`](../apps/main/src/modules/brands/pages/BrandCreatePage.vue) + the now-fixed `SignUpPage` / `ResetPasswordPage` / `InviteUserModal` ([Sprint 3 Chunk 5](reviews/sprint-3-chunk-5-review.md) introduced `extractFieldErrors` from [`@catalyst/api-client`](../packages/api-client/src/errors.ts) and the stabilization commit landed the auth-page parity).
- **What we accepted in Sprint 3 stabilization (May 18, 2026):** three high-yield pages were brought to parity (SignUp, ResetPassword, InviteUserModal — each binds 422 `details[]` entries via `extractFieldErrors` to per-input `error-messages`). The remaining auth pages still funnel every error through `resolveErrorMessage` only, which renders the generic "Something went wrong" banner whenever the backend ships `code: validation.failed` (the canonical envelope code from [`ValidationExceptionRenderer`](../apps/api/app/Core/Errors/ValidationExceptionRenderer.php) — by design non-fingerprinting per the chunk-4 standard 5.4, so the per-rule message stays trapped in `details[]`).
- **Risk:** lower than the SignUp surface — every remaining page is single-input (`email` on Forgot, `code` on the TOTP triplet) or carries a `current_password` field whose validation almost always returns a semantic top-level code (`auth.password.invalid`) that the resolver already handles. The realistic gap is: invalid-format errors (e.g. malformed email on Forgot, 5-digit TOTP code) render as the generic banner instead of the specific reason. SignIn pages (main + admin) are intentionally excluded — login errors are deliberately non-fingerprinting per chunk-6 (Bug A) and a per-field surface would leak whether the email exists.
- **Mitigation today:** the deferred pages already render _something_ (the generic banner) and the backend's `auth.*` semantic codes that cover the common failure modes (account locked, MFA required, password compromised, TOTP code invalid) flow through the resolver correctly. Only the rarer "Laravel emitted a `validation.failed` for this field" path is degraded.
- **Triggered by:** any chunk that touches the deferred page UX, OR a follow-up stabilization pass that wants surface parity for symmetry / discoverability reasons.
- **Resolution:** mechanical replication of the three-step pattern landed in the stabilization commit — (1) import `ApiError, extractFieldErrors` from `@catalyst/api-client`; (2) add `fieldErrors` ref typed to the page's field union; (3) bind `:error-messages="fieldErrors.<field>"` on each `v-text-field`. Keep `resolveErrorMessage` as the fallback for semantic codes. Add one spec per page using the real `validation.failed` envelope shape (see `SignUpPage.spec.ts` "binds per-field validation messages" as the canonical template). Estimated effort: ~10 minutes per page × 7 pages.
- **Owner:** next UX-polish-touching chunk OR a dedicated stabilization sweep.
- **Status:** open. Surfaced by Sprint 3 stabilization pass audit, May 18, 2026 (companion to the SignUp / ResetPassword / InviteUserModal fixes landed the same day).

---

## Agency-side prospect/invited creators list

- **Where:** new surface needed at `apps/main/src/modules/creator-invitations/` (or extension of the [`apps/main/src/modules/agency-users/`](../apps/main/src/modules/agency-users/) `InvitationHistoryTable` pattern). Backend: query surface over [`agency_creator_relations`](../apps/api/database/migrations/) filtered to current agency. Sprint 6 owns the full version per [`docs/20-PHASE-1-SPEC.md`](20-PHASE-1-SPEC.md) Sprint 6 "Agency SPA: creator roster view."
- **What we accepted in Sprint 3 stabilization (May 16, 2026):** Bulk-invite UI ships at `/creator-invitations/bulk` ([Sprint 3 Chunk 4](reviews/sprint-3-chunk-4-review.md)). The post-upload Results card is the only signal of who was invited. No persistent list view surfaces invited-but-not-yet-accepted, accepted-but-incomplete, or approved/rejected creators back to the agency admin.
- **Risk:** agency admins lose visibility on outstanding invitations once they close the Results card. They have no in-platform way to chase non-responders, see who's mid-wizard, or audit the long tail of their bulk-invite history. In production this either drives users to external tracking (defeating the platform's intent) or to repeated re-invitations.
- **Mitigation today:** none. Audit log captures invitation events but isn't surfaced in the agency SPA. The agency-users "Invitation history" tab covers agency-user invitations only, not creator invitations.
- **Triggered by:** Sprint 6 roster view per the spec, OR a Sprint 4 decision to land a minimal prospect-creators list as agency-side stabilization (see Sprint 4 scope discussion).
- **Resolution:** two-tier framing.
  - **Full version (Sprint 6 per spec):** roster view with filtering (country, language, categories, follower range, engagement rate, availability), FTS search, saved talent pools, per-creator detail with ratings + notes + blacklist status.
  - **Minimal version (Sprint 4 chunk candidate):** prospect-creators list at `/creator-invitations` showing email + status (pending invitation / accepted / incomplete / submitted / approved / rejected) + `invited_at` + `invitation_link_status`. Backend: paginated query against `agency_creator_relations` filtered to current agency. Estimated ~1 chunk of work.
- **Owner:** Sprint 4 chunk candidate (minimal) OR Sprint 6 (full version).
- **Status:** **CLOSED** — the **full version (Sprint 6 per spec)** shipped across Sprint 6's three chunks; the minimal Sprint-4 list was leapfrogged (never built — the full roster supersedes it). Each spec'd bullet now has a home:
  - **Roster view + filtering (country / language / categories) + FTS name/bio search** — Sprint 6 Chunk 1 (2026-06-03, [review](reviews/sprint-6-chunk-1-review.md)). The follower-range / engagement-rate / availability filters ship as **honest inert affordances** (no real backing data yet) and are tracked by their own open entries above (handle search, availability-as-a-design-problem) — those are deferred _within_ Sprint 6, not part of this entry's "lose visibility on invitations" risk.
  - **Per-creator detail with ratings + notes + blacklist status** — Sprint 6 Chunk 2a (2026-06-03, [review](reviews/sprint-6-chunk-2a-review.md)).
  - **Saved talent pools** — Sprint 6 Chunk 2b (2026-06-03, [review](reviews/sprint-6-chunk-2b-review.md)). Per-agency, per-brand-label pools with CRUD (Brand-mirrored, soft-delete + restore), creator membership (a net-new pivot-write surface gated on the relation-exists check), and an "add to pool" picker on the 2a detail page.

  The original visibility risk (agency admins lose track of outstanding invitations after closing the bulk-invite Results card) is now answered by the roster view itself: the roster surfaces every `agency_creator_relation` (roster / prospect / external) with status, and the detail view shows per-creator state. **What remains open** (separate entries, not this one): handle search, a real availability filter, and follower/engagement filters — each blocked on net-new infrastructure (social adapters / RRULE expansion), not on this surface.

---

## Unified server-authoritative stall detection across TrackedJob + wizard saga endpoints

- **Where:** [`apps/api/app/Modules/TrackedJobs/Models/TrackedJob.php`](../apps/api/app/Modules/TrackedJobs/Models/TrackedJob.php) + the three wizard saga status controllers (KYC / payout / contract) under [`apps/api/app/Modules/Creators/Http/Controllers/`](../apps/api/app/Modules/Creators/Http/Controllers/). SPA consumers: [`apps/main/src/modules/creator-invitations/pages/BulkInvitePage.vue`](../apps/main/src/modules/creator-invitations/pages/BulkInvitePage.vue) + [`apps/main/src/modules/onboarding/composables/useVendorBounce.ts`](../apps/main/src/modules/onboarding/composables/useVendorBounce.ts).
- **What we accepted in Sprint 3 stabilization (May 16, 2026):** Bulk-invite gained a client-side timeout (MAX_POLLS=20, ~60 s wall-clock) mirroring `useVendorBounce`'s existing client-side detection (Sprint 3 Chunk 3 Q-vendor-bounce-1 = (a) — see [`sprint-3-chunk-3-review.md`](reviews/sprint-3-chunk-3-review.md)). Both surfaces detect stall purely client-side; the backend has no notion of "this job has been pending too long."
- **Risk:** a truly-hung backend job (worker crash, DB lock, vendor saga frozen mid-status, etc.) is invisible to ops — no alerting, no audit trail of stuck workloads. The SPA's "Try again" affordance starts a new job rather than surfacing the actual operational issue. The stall pattern can recur indefinitely against the same broken backend with no observability signal.
- **Mitigation today:** none at the backend. Client-side detection bounds the poll loop budget (~60 s on both surfaces); transient errors don't burn budget (mirrored convention in both `useVendorBounce` and `BulkInvitePage`).
- **Triggered by:** Sprint 4 ops-readiness work, OR a production incident where stuck jobs go unnoticed because no signal reached observability.
- **Resolution:** add `stalled` to [`TrackedJobStatus`](../apps/api/app/Modules/TrackedJobs/Enums/TrackedJobStatus.php) enum + lazy TTL check on `GET /api/v1/jobs/{job}` ([`GetJobController`](../apps/api/app/Modules/TrackedJobs/Http/Controllers/GetJobController.php)) and on the three wizard saga `*Status` endpoints + deprecate the client-side timeout in `useVendorBounce` in favour of reading the server status + add `stalled`-branch handling to both `BulkInvitePage` and the wizard step pages + corresponding cross-layer tests (Pest TTL transition + Vitest stalled-state render + architecture-test parity if the existing status enum has one). Estimated effort: 5-8 hours.
- **Owner:** Sprint 4 chunk candidate.
- **Status:** open. Surfaced by Sprint 3 stabilization pass, May 16, 2026.

---

## SignIn pages render `meta.correct_spa_url` as plain text only (no clickable hop)

- **Where:** [`apps/main/src/modules/auth/pages/SignInPage.vue`](../apps/main/src/modules/auth/pages/SignInPage.vue) + [`apps/admin/src/modules/auth/pages/SignInPage.vue`](../apps/admin/src/modules/auth/pages/SignInPage.vue) + the `auth.wrong_spa` bundle entries in both SPAs' `core/i18n/locales/{en,pt,it}/auth.json`. The backend's [`LoginController`](../apps/api/app/Modules/Identity/Http/Controllers/LoginController.php) maps `LoginResultStatus::WrongSpa` to a 403 envelope carrying `meta.correct_spa_url` (the other SPA's URL — resolved at backend response time), and the SPA's [`useErrorMessage`](../apps/main/src/modules/auth/composables/useErrorMessage.ts) resolver already forwards `error.details[0].meta` as a values bag into `t()`. The forwarding works; the bundle templates just don't interpolate it.
- **What we accepted in Sprint 3 chunk 6:** the bundle entry is plain text ("This account is registered for the admin console. Please sign in there instead." on main / mirror copy on admin). The user reads the message, types the right URL by hand, retries. Sprint 3 chunk 6's goal was unblocking the admin login (Bug A) and closing the user-type × guard mismatch hole (Bug B); rendering a clickable link is UX polish that doesn't change correctness.
- **Risk:** a one-extra-click cost on the wrong-SPA path. Users who mistype the URL bounce again. Not a fingerprinting / security concern — the `correct_spa_url` is the same value `config('app.frontend_main_url')` / `config('app.frontend_admin_url')` carries, which is already public via CORS.
- **Mitigation today:** the i18n message names the destination SPA explicitly ("admin console" / "agency console") so the user knows what to type even without the link.
- **Triggered by:** the next chunk that touches the SignIn page UX, or a UX-quality sprint that surveys auth-page polish across both SPAs.
- **Resolution:** parametrise the `auth.wrong_spa` bundle entry with `{correct_spa_url}` and render the SignIn page's error banner with a vue-i18n `<i18n-t>` slot so the URL becomes an `<a href>` while the rest stays static. The values-bag forwarding from `useErrorMessage` already populates the placeholder — the bundle template just needs to reference it. Estimated effort: 30 minutes per SPA + a unit test pinning that the banner renders a link element.
- **Owner:** next UX-polish-touching chunk.
- **Status:** open.

---

## Admin-origin CSRF preflight rule supports exactly one admin SPA URL

- **Where:** [`apps/api/app/Modules/Identity/Http/Middleware/UseAdminSessionCookie::originIsAdminSpa()`](../apps/api/app/Modules/Identity/Http/Middleware/UseAdminSessionCookie.php) reads `config('app.frontend_admin_url')` as a single string. The CSRF-preflight session-cookie widening from Sprint 3 chunk 6 (see [`docs/reviews/sprint-3-chunk-6-review.md`](reviews/sprint-3-chunk-6-review.md) — Bug A) only matches a request `Origin` / `Referer` against that one URL.
- **What we accepted in Sprint 3 chunk 6:** one admin URL per environment is the production topology (`admin.catalystengine.com` in prod, `admin.staging.*` in staging, `127.0.0.1:5174` in local dev), so a single-string config suffices today. Generalising to an array would mean a config-shape change (string → list<string>) that ripples to `cors.php` (which reads the same key) and to any operator runbooks.
- **Risk:** a deployment that needs the admin SPA reachable on >1 origin (e.g. a vanity domain rollout, a regional partition served from two hostnames, a preview-deployment scheme for PRs) cannot configure the widening rule without code changes. The CSRF preflight will land on the main session and admin login will 419 on the un-listed origin — the exact failure mode chunk 6 fixed for the canonical URL.
- **Mitigation today:** none. Single-origin is the documented topology.
- **Triggered by:** any sprint that introduces a multi-origin admin deployment shape — vanity domains, preview deploys with their own hostname, or a partner-tenant SPA mounted at a separate hostname.
- **Resolution:** widen `config('app.frontend_admin_url')` to accept either a single string or a list, and have `originIsAdminSpa` iterate. Pair with the same change in `config/cors.php` (which already reads from the same key for CORS allow-list). Estimated effort: half-day including tests and one runbook touch-up.
- **Owner:** the sprint that introduces multi-origin admin.
- **Status:** open.

---

## Laravel default exception shapes outside `ValidationException` still bypass the canonical envelope

- **Where:** [`apps/api/bootstrap/app.php`](../apps/api/bootstrap/app.php) `withExceptions()` — only `Illuminate\Validation\ValidationException` is currently normalized to the JSON:API error envelope from [`docs/04-API-DESIGN.md`](04-API-DESIGN.md) § 8. Other Laravel-default exception types (`Illuminate\Auth\AuthenticationException`, `Symfony\Component\HttpKernel\Exception\NotFoundHttpException`, `Illuminate\Auth\Access\AuthorizationException`, `Illuminate\Http\Exceptions\HttpResponseException`, the generic 5xx path, etc.) still emit Laravel's stock JSON shape when no controller has hand-built an `ErrorResponse::single` for the failure path.
- **What we accepted in Sprint 3 chunk 5:** the chunk-5 brand-create bug was specifically a `ValidationException` mismatch — that path is now canonical. The other exception types either (a) have controller-level handling that already emits the envelope (`LoginController`, `CreatorWizardController`, password reset, invitation flows — all `ErrorResponse::single`-based), or (b) hit Laravel's defaults but for routes the SPA doesn't currently surface to end users. Either way, no user-visible symptom is currently outstanding. Extending the renderer to cover the remaining exception types is a scope expansion the brand-create bug did not need to land its fix.
- **Risk:** the next time the SPA hits a route that returns one of the un-normalized exceptions (e.g. a freshly-added module that throws `AuthorizationException` from a policy gate without a controller catch, or a route that 404s on a missing model binding), the SPA will surface `[http.invalid_response_body]` again — exactly the symptom chunk 5 set out to eliminate. The bug is invisible to the test suite because backend feature tests assert against the Laravel-default shape (status code + message) and never reach the SPA's envelope parser.
- **Mitigation today:** none structural. Documented in [`docs/04-API-DESIGN.md`](04-API-DESIGN.md) § 8 that the envelope is the wire contract, and in the chunk-5 review that the normalizer covers `ValidationException` only. New module controllers that build their own error responses continue to use `ErrorResponse::single` (the in-tree convention since Sprint 1 Chunk 4) and stay envelope-compliant by hand.
- **Triggered by:** the next chunk that lands a SPA-surfaced route where the failure path relies on Laravel's default exception rendering (not a hand-built `ErrorResponse::single`). Likely candidates: a module that uses route-model binding without an explicit `missing()` callback (404 default), a new policy gate that lacks a controller-level `try { $this->authorize(...) } catch` (403 default), or a route that hits a `RouteNotFoundException` because of a typo (405 / 404).
- **Resolution:** extend `bootstrap/app.php` `withExceptions()` to register `render()` callbacks for each remaining exception type — most of which can share a single helper since they map cleanly onto the same envelope shape (`status` + `code` + `title` + optional `detail`). Concretely: `AuthenticationException` → `auth.unauthenticated` (401), `AuthorizationException` → `authz.forbidden` (403), `NotFoundHttpException` / `ModelNotFoundException` → `http.not_found` (404), `MethodNotAllowedHttpException` → `http.method_not_allowed` (405), `ThrottleRequestsException` → `rate_limit.exceeded` (429), the generic `Throwable` fallback → `http.unknown_error` (500, debug-aware). Pair with one feature test per exception type asserting the envelope shape, parallel to the chunk-5 `ValidationExceptionRendererTest` integration case. Use `ErrorResponse::single` (already in-tree) as the shared builder instead of hand-rolling each.
- **Owner:** the sprint that next surfaces a real user-visible regression from this gap, or whichever earlier sprint has chunk headroom to land the prophylactic fix. Estimated effort: half-day for the renderers + half-day for the test pass, no architecture decisions outstanding.
- **Status:** open.

---

## Test suite runs against SQLite in-memory by default

- **Where:** [`apps/api/phpunit.xml`](../apps/api/phpunit.xml) — `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`.
- **What we accepted in Sprint 1:** the Pest suite spins up an SQLite in-memory database for every test run. This is fast, hermetic, and requires no docker dependency from CI. Production runs PostgreSQL 16 (per [`docs/00-MASTER-ARCHITECTURE.md`](00-MASTER-ARCHITECTURE.md) §3).
- **Risk:** subtle SQL bugs invisible in SQLite — `jsonb` operators, full-text search, GIN indexes, window-function variants, `INSERT ... ON CONFLICT` quirks, partial indexes, `NULLS FIRST/LAST` ordering. Code that exercises these features can pass tests under SQLite and fail in production.
- **Mitigation today:** Sprint 1 migrations and models stick to driver-agnostic Laravel column types (`json()`, `ipAddress()`, `ulid()`, `char()`) and avoid raw Postgres SQL. The full migration set is also exercised against the live local Postgres on every chunk closure (see chunk-1 verification log).
- **Triggered by:** any sprint that adds Postgres-specific operators (`@>`, `?`, `?|`, `to_tsvector`, `similarity()`), index types (`gin`, `gist`, `brin`), partial indexes, or generated columns.
- **Resolution required by Sprint 8** at the latest. CI must add a Postgres-targeted test job that runs the same suite against a Postgres 16 service container; both jobs become required status checks. Until then, tests that rely on Postgres-specific behaviour must `markTestSkipped()` under SQLite and provide a Postgres-only counterpart. Sprint 8 Postgres-CI also upgrades `audit_logs.ip` `varchar(45)` → `inet` and any `json` → `jsonb` columns non-destructively (expand/migrate/contract per [`docs/08-DATABASE-EVOLUTION.md`](08-DATABASE-EVOLUTION.md)), since audit data will exist by then.
- **Owner:** Sprint that first introduces Postgres-specific SQL.
- **Status:** PARTLY RESOLVED (AH-119 A0, 2026-11-06). CI now runs the WHOLE suite a second time on Postgres 16 (`composer test:pg`, `apps/api/phpunit.pgsql.xml`, step "Pest on PostgreSQL (whole suite)"). **Still open:** the leg is not yet a _required_ status check (branch protection is Pedram's to set), and the `audit_logs.ip` `inet` / `json`→`jsonb` upgrade is untouched. Postgres-only behaviour is skipped on SQLite and runs on the leg. Findings F1 and F2 are logged under "AH-119 A0 findings" below.

---

## TOTP issuance does not honor `Carbon::setTestNow()`

- **Where:** [`apps/api/app/Modules/Identity/Services/TwoFactorService.php`](../apps/api/app/Modules/Identity/Services/TwoFactorService.php) (`currentCodeFor()`) and [`apps/api/app/TestHelpers/Http/Controllers/IssueTotpController.php`](../apps/api/app/TestHelpers/Http/Controllers/IssueTotpController.php).
- **What we accepted in Sprint 1 chunk 6.1:** the test-helper TOTP endpoint (`POST /api/v1/_test/totp`) calls `TwoFactorService::currentCodeFor()`, which delegates to `PragmaRX\Google2FA\Google2FA::getCurrentOtp()`. That library reads PHP's `time()` directly and does NOT honor `Carbon::setTestNow()`. The chunk-6 Playwright specs (#19 enrollment, #20 lockout) do not need to combine clock-skip with TOTP issuance, so a real-time-derived code is sufficient today.
- **Risk:** a future spec that combines `Carbon::setTestNow()` time-travel with TOTP issuance silently gets codes derived from real wall-clock time. Silent because the test passes by coincidence — TOTP windows are 30 seconds wide and Carbon-pinned tests usually run fast enough that the simulated and real clocks happen to share the same window. Drift across a 30-day fast-forward would no longer share a window and the test would flip to a confusing "TOTP rejected" failure with no obvious cause.
- **Mitigation today:** the limitation is documented as a `WARNING` in the docblock of `TwoFactorService::currentCodeFor()` and cross-referenced from the `IssueTotpController` docblock, so a future engineer who needs combined clock-skip + TOTP behaviour finds the limitation before they spend an afternoon debugging silent drift.
- **Triggered by:** any future spec that needs both — e.g., a spec that fast-forwards 30+ days via `POST /api/v1/_test/clock` and then enrolls a new TOTP factor, or any sprint that exercises long-window TOTP scenarios (replay attempts across a stale window, drift correction).
- **Resolution:** extend `TwoFactorService::currentCodeFor()` with an optional `?Carbon $at = null` parameter and route through `Google2FA::getCurrentOtpAt($timestamp)` when provided. The test-clock cache value (`config('test_helpers.clock_cache_key')`, default `test:clock:current`) is the canonical source for `$at` in the test-helper controller — `IssueTotpController` would read it via `TestClock::current()` and pass it through, so the same Redis-backed clock that drives `Carbon::setTestNow()` also drives `Google2FA`.
- **Owner:** the sprint that introduces a spec needing combined clock-skip + TOTP. Likely Sprint 9 (session-management UI) or Sprint 13+ (security pipeline) but not earlier.
- **Status:** open.

---

## `useErrorMessage` mapping table is not coverage-checked against the backend code registry

- **Where:** [`apps/main/src/modules/auth/composables/useErrorMessage.ts`](../apps/main/src/modules/auth/composables/useErrorMessage.ts) — the mapping table from `ApiError.code` → i18n key + interpolation values.
- **What we accepted in Sprint 1 chunks 6.5–6.7:** `useErrorMessage` maintains a finite explicit map covering the auth error codes the UI currently renders. New backend `auth.*` codes added in future chunks need a manual line in the map to render with their intended interpolation values; without a line, they fall through to `auth.ui.errors.unknown`.
- **Risk:** a future backend error code lands with an i18n entry (the chunks 6.3 architecture test ensures that), but renders as "An unexpected error occurred" because `useErrorMessage` doesn't know about it. The user-facing impact is a less-helpful error message; not a security or data risk.
- **Mitigation today:** the chunks 6.3 architecture test [`i18n-auth-codes.spec.ts`](../apps/main/tests/unit/architecture/i18n-auth-codes.spec.ts) ensures every backend code has an i18n entry, so the missing case is "code exists in bundle, code missing from `useErrorMessage` map" — a degraded UX, not a crash.
- **Triggered by:** the next chunk that adds a new `auth.*` error code AND surfaces it through the UI.
- **Resolution:** add a new architecture test that walks `useErrorMessage`'s mapping table, walks the harvested backend codes from the chunks 6.3 source-inspection, and asserts every UI-renderable code has an explicit mapping (or a documented fall-through). The set of "UI-renderable" codes is the subset of backend codes that any auth page consumes.
- **Owner:** the sprint that introduces the new auth error code.
- **Status:** closed in Sprint 1 chunk 7.1. The original concern presumed an explicit map; chunks 6.5–6.7 actually shipped a prefix-allowlist resolver (`isLikelyBundledCode`) that forwards every `auth.* | validation.* | rate_limit.*` code straight to `t(error.code)` — there is no per-code mapping table to drift against. With the chunk-6.3 architecture test [`i18n-auth-codes.spec.ts`](../apps/main/tests/unit/architecture/i18n-auth-codes.spec.ts) extended in chunk 7.1 to also harvest `rate_limit.*` literals from the backend (so any new `rate_limit.*` code without a matching bundle entry trips CI before merge), the same drift-detection guarantee that was the original goal now holds for both prefix families. If a future chunk adds a fourth top-level prefix (e.g. `tenant.*`), the resolver and the architecture test must be extended together — that pairing is now the contract.

---

## `auth.account_locked.temporary` i18n bundle has no `{minutes}` interpolation

- **Where:** [`apps/main/src/core/i18n/locales/{en,pt,it}/auth.json`](../apps/main/src/core/i18n/locales/) — the `auth.account_locked.temporary` bundle entry.
- **What we accepted in Sprint 1 chunks 6.8–6.9:** The bundle entry is `"Too many failed sign-in attempts. Please try again in a few minutes."` — generic phrasing, no `{minutes}` placeholder. The backend response carries `meta.retry_after_minutes` on the `AuthErrorResource`, and `useErrorMessage` already forwards `details[0].meta` as the interpolation bag, so the data path is open — only the bundle entry needs a placeholder to consume the value.
- **Risk:** Users see "in a few minutes" instead of the actual minutes remaining. Materially less helpful when the lockout has 14 minutes remaining vs 30 seconds remaining; both render the same string.
- **Mitigation today:** None. The generic phrasing is correct, just imprecise.
- **Triggered by:** A UX-focused chunk that improves auth error messages, OR a user complaint about not knowing how long to wait.
- **Resolution:** Add `{minutes}` placeholder to all three locale bundle entries. Update spec `failed-login-lockout-and-reset.spec.ts`'s substring assertion to accommodate the new shape (still matches `'failed sign-in'` as a substring; no full-string assertion needed).
- **Owner:** The sprint that introduces the UX improvement.
- **Status:** open.

---

## Spec #19 (2FA enrollment) skipped pending in-flight TOTP enrollment helper

- **Where:** [`apps/main/playwright/specs/2fa-enrollment-and-sign-in.spec.ts`](../apps/main/playwright/specs/2fa-enrollment-and-sign-in.spec.ts) — `test.skip(...)` on the sole `full enrollment + re-sign-in flow` test, marked with the `TODO(spec-19-skip)` anchor.
- **What we accepted in Sprint 1 chunk 6 hotfix #3:** Spec #19 is muted in CI. The spec drives the SPA's two-step 2FA enrollment (`TwoFactorEnrollmentService::start()` → `confirm()`) and needs a TOTP code minted from the in-flight enrollment secret — the secret that lives in the cache (key prefix `identity:2fa:enroll:`) during enrollment, NOT the persisted `users.two_factor_secret` column (which is NULL until `confirm()` lands successfully). The chunk-6.8 `mintTotpCodeForEmail` fixture only services the post-enrollment case, so the spec 422s at the helper step. The chunk-6.8 spec design assumed a helper that didn't yet exist.
- **Risk:** The only end-to-end test for the 2FA enrollment flow is muted. Regressions in `EnableTotpPage`, `TwoFactorEnrollmentService::confirm()`, the recovery-codes UI countdown, or the `requireMfaEnrolled` router guard's enrollment-rebound behaviour can land without surfacing in CI until the spec is restored. Spec #20 (failed-login lockout) remains active and exercises a different slice of the auth surface.
- **Mitigation today:** Vitest unit specs + Pest feature specs cover the underlying behaviour at the component + service + controller level (`EnableTotpPage.spec.ts`, `RecoveryCodesDisplay.spec.ts`, `TwoFactorEnrollmentService` Pest tests, `IssueTotpController` Pest tests, `requireMfaEnrolled` guard architecture test). The 2FA path is exercised; what's missing is the cross-layer integration check that Playwright provides.
- **Triggered by:** the next chunk that touches `EnableTotpPage`, `TwoFactorEnrollmentService`, `IssueTotpController`, the recovery-codes UI, or the `requireMfaEnrolled` guard in a way that could break the cross-layer enrollment flow. Also triggered by the Sprint 2 kickoff if the spec is still skipped at that point — restoring it should be sequenced into Sprint 2 planning rather than carried indefinitely.
- **Resolution:** Follow-up review round designs an in-flight TOTP enrollment helper. The chunks 6.8–6.9 review's post-merge addendum #3 captures the discovery context. The same review round should also reconsider chunk-6.8 OQ-3 (whether `CACHE_STORE=array` was technically a correct choice given `php artisan serve`'s per-request PHP process model — separate technical question, related context). Once the helper lands, flip `test.skip` → `test` and remove the `TODO(spec-19-skip)` anchor.
- **Owner:** the sprint that introduces a chunk hitting one of the trigger conditions, OR an explicit "restore spec #19" sub-chunk in Sprint 2 if no triggering chunk has landed by then.
- **Status:** closed in Sprint 1 chunk 7.1. New backend test-helper endpoint `POST /api/v1/_test/totp/secret` (in [`IssueTotpFromSecretController`](../apps/api/app/TestHelpers/Http/Controllers/IssueTotpFromSecretController.php)) accepts a base32 secret directly and returns the current 6-digit code derived from it; the new Playwright fixture [`mintTotpFromSecret`](../apps/main/playwright/fixtures/test-helpers.ts) wraps it. The chunk-7.1 redesign of the spec reads the in-flight secret from the SPA's `enable-totp-manual-key` `data-test` element (the same string the SPA shows the user for manual authenticator entry) and forwards it to the helper, sidestepping the cache-walking complexity that taking `email` would have required. The helper is gated identically to the chunk-6.1 surface (env + token + provider) and routes through `TwoFactorService::currentCodeFor()` so the chunk-5 Google2FA isolation invariant holds. The deviation from the kickoff's "by email" wording is documented in the chunk-7.1 review's "Open questions" section. `test.skip` removed; the spec is active in CI.

---

## Spec #20 (failed-login lockout + reset) skipped pending throttle-vs-lockout-vs-resolver follow-up

- **Where:** [`apps/main/playwright/specs/failed-login-lockout-and-reset.spec.ts`](../apps/main/playwright/specs/failed-login-lockout-and-reset.spec.ts) — `test.skip(...)` on the sole `short-window lockout, fast-forward unlock, long-window escalation` test, marked with the `TODO(spec-20-skip)` anchor.
- **What we accepted in Sprint 1 chunk 6 hotfix #4:** Spec #20 is muted in CI. The spec's narrative ("6th rapid sign-in attempt hits the temporary-lockout response, fast-forward 16 minutes, attempt again, etc.") doesn't match the real-server surface for three layered reasons that surfaced in CI runs #32 and #33:
  1. **Cache driver.** `CACHE_STORE=array` doesn't survive `php artisan serve`'s per-request PHP process model, so neither the throttle counter nor the lockout counter accumulate. Fixed by hotfix #3 (commit `22f3f6a`); cache state now persists across requests in CI.
  2. **Layer ordering.** The route-level `throttle:auth-login-email` middleware (5/min/email + IP, defined in [`IdentityServiceProvider::registerRateLimits()`](../apps/api/app/Modules/Identity/IdentityServiceProvider.php) lines 65-79) preempts the application-level `FailedLoginTracker` (5/15min/email, [`AuthService::recordFailureAndMaybeLock()`](../apps/api/app/Modules/Identity/Services/AuthService.php)) at exactly the same threshold. The 6th rapid attempt returns 429 + `code: rate_limit.exceeded` from the throttle and never reaches `LoginController` → `AccountLockoutService::temporaryLock()`. The chunk-5 Pest suite hides this overlap by explicitly disabling the throttles to exercise the lockout layer in isolation ([`LoginTest.php`](../apps/api/tests/Feature/Modules/Identity/LoginTest.php) lines 29-35); the chunk-3 throttle suite hides it from the other side ([`AuthRateLimitTest.php`](../apps/api/tests/Feature/Modules/Identity/AuthRateLimitTest.php)). Both layers are tested in isolation but never composed, so the chunk-6.8 spec design didn't catch the preemption.
  3. **Resolver taxonomy.** Even if spec #20 asserted on the throttle response instead of the lockout response, [`useErrorMessage`](../apps/main/src/modules/auth/composables/useErrorMessage.ts) rejects any code without an `auth.` or `validation.` prefix. The throttle's `rate_limit.exceeded` falls through to `auth.ui.errors.unknown` ("Something went wrong. Please try again."). Tracked separately in the "SPA renders generic fallback for rate-limit errors on auth endpoints" entry below.
- **Risk:** The only end-to-end test for the failed-login lockout + reset / escalation flow is muted. Regressions in `FailedLoginTracker`, `AccountLockoutService::temporaryLock()` / `escalate()`, the chunk-3 24h escalation path (`is_suspended = true` + `auth.account_locked.suspended`), and the chunk-3.5 password-reset clearing of the lockout cache can land without surfacing in CI until the spec is restored. Spec #19 (2FA enrollment) is also muted under the entry above — both Playwright specs in chunk 6.8 are now deferred.
- **Mitigation today:** Pest feature specs cover both layers in isolation: `LoginTest.php` for the lockout (with throttles disabled), `AuthRateLimitTest.php` for the throttle (with infinite-budget login), `PasswordResetTest.php` for the lockout-clearing on reset. What's missing is the cross-layer integration check Playwright provides AND a Pest test that exercises throttle-and-lockout in composition (the "neither isolation suite catches the overlap" hole the chunk-5 testing-strategy comment in `LoginTest.php` line 31 implicitly acknowledges).
- **Triggered by:** the next chunk that touches `FailedLoginTracker`, `AccountLockoutService`, the `auth-login-email` named limiter, the SPA's sign-in error rendering, the password-reset lockout-clearing path, OR the resolver-taxonomy entry below. Also triggered by the Sprint 2 kickoff if the spec is still skipped at that point — restoring it should be sequenced into Sprint 2 planning rather than carried indefinitely.
- **Resolution:** Follow-up review round picks one of: (i) add a `_test/throttle/reset` (or similar) test-helper that neutralizes the named limiters per spec so the lockout layer can be exercised in isolation, mirroring the Pest `RateLimiter::for('...', Limit::none())` pattern; (ii) rewrite spec #20 to assert the throttle-then-lockout chain that production actually exhibits, dropping the lockout-in-isolation framing; (iii) some composition of the two. The follow-up should also decide whether to add a Pest test that exercises both layers together so the chunk-5 isolation pattern doesn't keep hiding the overlap. The chunks 6.8–6.9 review's post-merge addendum #3 captures the discovery context.
- **Owner:** the sprint that introduces a chunk hitting one of the trigger conditions, OR an explicit "restore spec #20" sub-chunk in Sprint 2 if no triggering chunk has landed by then. Likely paired with the spec #19 restore (same follow-up review round).
- **Status:** closed in Sprint 1 chunk 7.1 via option (i). New test-helper endpoint pair `POST/DELETE /api/v1/_test/rate-limiter/{name}` (controller in [`NeutralizeRateLimiterController`](../apps/api/app/TestHelpers/Http/Controllers/NeutralizeRateLimiterController.php), service in [`RateLimiterNeutralizer`](../apps/api/app/TestHelpers/Services/RateLimiterNeutralizer.php)) lets a spec mark the named `auth-login-email` limiter as `Limit::none()` for the duration of the test. Persistence is cache-backed so the override survives across `php artisan serve`'s per-request PHP processes; [`TestHelpersServiceProvider::boot()`](../apps/api/app/TestHelpers/TestHelpersServiceProvider.php) re-applies the override on every fresh request via `RateLimiter::for($name, fn => Limit::none())`, which is the same primitive `LoginTest::beforeEach` uses. The chunk-7.1 redesign of the Playwright spec calls [`neutralizeThrottle`](../apps/main/playwright/fixtures/test-helpers.ts) in `beforeEach` and [`restoreThrottle`](../apps/main/playwright/fixtures/test-helpers.ts) in `afterEach` (the mandatory pair the controller docblock enforces), so the request graph reaches the application-level lockout in the same shape `LoginTest` exercises in Pest. Composition coverage is now explicit too: a new Pest test in [`RateLimiterNeutralizerTest`](../apps/api/tests/Feature/TestHelpers/RateLimiterNeutralizerTest.php) ("with auth-login-email neutralised, the 6th wrong-password attempt is the lockout (not the throttle)") exercises both layers together — closing the "neither isolation suite catches the overlap" hole the chunk-5 testing-strategy comment in `LoginTest.php` line 31 implicitly acknowledged. `test.skip` removed; the spec is active in CI.

---

## SPA renders generic fallback for rate-limit errors on auth endpoints

- **Where:** [`apps/main/src/modules/auth/composables/useErrorMessage.ts`](../apps/main/src/modules/auth/composables/useErrorMessage.ts) — the `isLikelyBundledCode()` predicate at lines 63-65.
- **What we accepted in Sprint 1 chunk 6 hotfix #4:** The `useErrorMessage` resolver only accepts backend codes prefixed with `auth.` or `validation.` and falls back to `auth.ui.errors.unknown` ("Something went wrong. Please try again.") for anything else. The four auth rate-limiters in [`IdentityServiceProvider::registerRateLimits()`](../apps/api/app/Modules/Identity/IdentityServiceProvider.php) (`auth-ip`, `auth-login-email`, `auth-password`, `auth-resend-verification`) all emit `code: rate_limit.exceeded` on a 429 response with the localized message in the response's `title` field via the `auth.login.rate_limited` bundle key (interpolated with `{seconds}`). The SPA never sees the `title` because the resolver maps by `code` alone, and `rate_limit.*` is not in the accepted prefix set. Discovered via the chunk-6.8 spec #20 CI investigation in hotfix #4 (the spec's failure exposed this production-surface gap as a side effect).
- **Risk:** Any user who hits an auth rate limit sees the unknown-fallback string instead of the actual cause. Concrete scenarios: 6+ failed sign-in attempts on the same email within a minute, repeated `/forgot-password` requests within a minute, repeated `/resend-verification` requests within a minute. The bundled message ("Too many sign-in attempts. Please try again in {seconds} seconds.") never reaches the user. Material UX degradation at exactly the moments where users most need a clear error message; not a security or data risk.
- **Mitigation today:** None. The unknown-fallback is a correct safety surface (no information leak) — just a worse UX than the bundled message that already exists.
- **Triggered by:** A production sighting (a real user reports "Something went wrong" after rapid sign-in attempts), OR the chunk-6.8 spec #20 follow-up review (the "Resolver taxonomy" finding above), whichever comes first.
- **Resolution:** Two clean shapes for the follow-up review to pick from — (i) extend `isLikelyBundledCode()` to accept `rate_limit.` as a third valid prefix AND ensure each locale's `auth.json` has a `rate_limit.exceeded` entry (or the resolver maps `rate_limit.exceeded` → `auth.login.rate_limited` explicitly to reuse the existing bundle key); (ii) widen the resolver to fall back to the response's `title` field when the code-keyed lookup misses (covers any future code without per-code mapping work). Either way, the i18n architecture test [`tests/unit/architecture/i18n-auth-codes.spec.ts`](../apps/main/tests/unit/architecture/i18n-auth-codes.spec.ts) needs an extension to cover the chosen approach so the gap can't reopen.
- **Owner:** The follow-up review for spec #20, OR an explicit UX chunk if no review has triggered by Sprint 2.
- **Status:** closed in Sprint 1 chunk 7.1 via option (i). [`useErrorMessage`](../apps/main/src/modules/auth/composables/useErrorMessage.ts) now accepts `rate_limit.*` as a third valid prefix; en/pt/it [`auth.json`](../apps/main/src/core/i18n/locales/) bundles each carry a top-level `rate_limit.exceeded` entry with a `{seconds}` interpolation; backend [`IdentityServiceProvider::registerRateLimits()`](../apps/api/app/Modules/Identity/IdentityServiceProvider.php) was simultaneously fixed to emit `meta: { seconds }` per error entry (the existing shape interpolated `seconds` into `title` only — the resolver pulls interpolation values exclusively from `details[0].meta`, so without this backend change the bundled string would render with an unfilled placeholder; flagged as deviation #2 in the chunk-7.1 review). Coverage: the Vitest [`useErrorMessage.spec.ts`](../apps/main/src/modules/auth/composables/useErrorMessage.spec.ts) gains positive cases for `rate_limit.exceeded` (with and without meta) plus negative cases pinning that the predicate did NOT widen to `error.*`, `http.*`, or bare-prefix codes; the [`SignInPage.spec.ts`](../apps/main/src/modules/auth/pages/SignInPage.spec.ts) gains an end-to-end render assertion ("Too many requests. Please try again in 42 seconds."); the architecture test [`i18n-auth-codes.spec.ts`](../apps/main/tests/unit/architecture/i18n-auth-codes.spec.ts) was extended to also harvest `rate_limit.*` literals from the backend so a future rate-limit code without a matching bundle entry trips CI before merge; and the backend [`AuthRateLimitTest.php`](../apps/api/tests/Feature/Modules/Identity/AuthRateLimitTest.php) gains a Pest case that pins `errors.0.meta.seconds` is an integer in `[0, 60]`.

---

## Vue 3 single-root attribute fall-through can silently override child `data-test` selectors

- **Where:** Any `.vue` file that invokes another single-root component AND passes a `data-test` (or other plain HTML attribute) at the call site, where the child's root already carries the same attribute. The class of bug; not a single offending location. The chunk-7.1 post-merge hotfix removed the one known instance ([`apps/main/src/modules/auth/pages/EnableTotpPage.vue`](../apps/main/src/modules/auth/pages/EnableTotpPage.vue) was passing `data-test="enable-totp-recovery"` to `<RecoveryCodesDisplay>`, whose `<section>` root already had `data-test="recovery-codes-display"` — see commit hash recorded in the chunk-7.1 review).
- **What we accepted in Sprint 1 chunk 7.1 post-merge hotfix:** No architecture test exists that scans `.vue` files for `data-test` (or other non-class/style attribute) being passed to a child component whose root already declares the same attribute. The bug class is real: Vue 3 single-root attribute fall-through REPLACES the child's value with the parent-supplied value, silently breaking any test that relies on the child's own selector. The chunk-7.1 hotfix verified this empirically with a one-shot harness (`<Child render="<section data-test='child-id'/>" />` invoked as `<Child data-test="parent-id" />` renders as `<section data-test="parent-id">`) — only the parent's value survives.
- **Risk:** A future contributor adds `data-test="..."` at a child invocation site (defensively, mirroring a parent page's naming), unaware that it nukes the child's selector. Vitest specs that mount the parent and assert on the parent's data-test will pass; Playwright specs that target the child's data-test will fail with a confusing "element not found" against a clearly-rendered-in-the-DOM element. The diagnostic loop (especially against CI artifacts) is non-trivial — see the chunk-7.1 hotfix saga for the full discovery context.
- **Mitigation today:** A docblock comment at the EnableTotpPage call site warns future contributors. The deferred architecture test would catch the class systematically, but no runtime guard exists.
- **Triggered by:** The next chunk that adds a new `.vue` file invoking a child component AND passes a `data-test` at the call site. Also any Playwright spec failure with "element not found" where the page snapshot shows the element is rendered.
- **Resolution:** Add an architecture test (`apps/main/tests/unit/architecture/`) that walks all `.vue` files, parses each `<template>` for child-component invocations (PascalCase tags), checks whether the call site passes a `data-test` attribute, and if so, parses the child component's `<template>` and asserts the child's root does NOT also declare a `data-test`. Approach options for the parser: regex-based (fast, brittle, false positives on slot syntax), `@vue/compiler-sfc` (precise, requires the compiler dep, parses templates to AST). The architecture test stays scoped to `data-test` because that's the bug class — Vuetify components routinely accept legitimate prop fall-through (id, aria-\*, class, etc.) and the test should not trip on those.
- **Owner:** The chunk that next adds a new parent/child component pair with `data-test` at the call site, OR an explicit "tooling" sub-chunk in chunk 7.2+ if no triggering chunk has landed by then.
- **Status:** open.

---

## Laravel exception handler returns HTML/redirect for unauthenticated `/api/v1/*` requests without `Accept: application/json`

- **Where:** [`apps/api/bootstrap/app.php`](../apps/api/bootstrap/app.php) — the `withExceptions(...)` block, plus Laravel's framework-default `Illuminate\Auth\Middleware\Authenticate::redirectTo()` / `unauthenticated()` behaviour. The miss is a config gap, not a code bug.
- **What we accepted in Sprint 1 chunk 7.1 post-merge hotfix:** An unauthenticated request to any `/api/v1/*` route that does NOT carry `Accept: application/json` (or `X-Requested-With: XMLHttpRequest`) triggers Laravel's default `redirect-to-named-login` branch instead of the JSON 401 envelope. The default redirect target is `route('login')`. This API-only Laravel app has no named `login` route — the SPA owns the sign-in UI and the API surface has only `auth.login` (the chunk-3 [`Identity` Routes](../apps/api/app/Modules/Identity/Routes/api.php) line 71 controller route, not a redirect target). The `route('login')` lookup throws `Symfony\Component\Routing\Exception\RouteNotFoundException` ("Route [login] not defined."), which cascades to a 500 response with Laravel's HTML error page instead of a clean 401 JSON envelope. Discovered when spec #19's `signOutViaApi` Playwright fixture (which lacked the headers) hit `POST /api/v1/auth/logout` after sign-out cookie expiry and surfaced the 500 in CI.
- **Risk:** Any programmatic API consumer (Playwright fixtures, future integration tests, third-party scripts, partner-API consumers, CLI tools) that calls a protected endpoint without the SPA's header conventions gets a confusing 500 + HTML response instead of a documented 401 JSON envelope. Diagnostic loops on the 500 are non-trivial — the actual cause (missing `Accept` header) is several layers removed from the surface symptom (`RouteNotFoundException`). The chunk-7.1 hotfix saga added ~30 minutes to the diagnosis specifically because of this misleading surface.
- **Mitigation today:** The SPA's [`apiClient`](../apps/main/src/core/api-client/) sets `Accept: application/json` on every request (chunk-3 convention, enforced by [`tests/unit/architecture/no-direct-http.spec.ts`](../apps/main/tests/unit/architecture/no-direct-http.spec.ts)). After this commit, the Playwright fixtures in [`apps/main/playwright/fixtures/test-helpers.ts`](../apps/main/playwright/fixtures/test-helpers.ts) follow the same convention via the shared `defaultHeaders` constant. Both consumer paths now self-identify correctly. The risk is for FUTURE consumers that don't inherit the convention.
- **Triggered by:** A new API consumer surfaces with a misleading 500 error trace (e.g., a partner integration, a CLI tool, a test fixture in another app), OR a Sprint that hardens API responses to a documented contract (the 04-API-DESIGN.md envelope shape from § 8 should hold for ALL responses, not just SPA-originated ones), OR Laravel 12+ if the framework defaults change to JSON-first for `/api/*` paths.
- **Resolution:** Configure the exception handler in `apps/api/bootstrap/app.php`'s `withExceptions(...)` block to match the request path against `api/*` and force JSON responses for all paths in that namespace, regardless of the request's `Accept` header. Concretely: register a `render` callback for `Throwable` (or specifically for `AuthenticationException`) that checks `$request->is('api/*')` and returns the standard error-envelope JSON (matching [`docs/04-API-DESIGN.md`](04-API-DESIGN.md) § 8 — `errors: [{ status, code, title, ... }]`) with the appropriate HTTP status. The `auth.unauthenticated` code already exists in the i18n bundle (chunk-6.5) for the `title` field. Add a Pest test that pins the contract (a request to a protected `/api/v1/*` endpoint without `Accept: application/json` AND without authentication returns 401 JSON, not 500 HTML).
- **Owner:** The Sprint that next touches Laravel exception handling configuration (e.g., a security-hardening sub-chunk in Sprint 2+, or a "documented API contract" hardening pass), OR an explicit "API hygiene" sub-chunk if no triggering Sprint lands within 2 sprints.
- **Status:** open.

---

## Test-clock pinning interacts with Laravel cookie expiry to invalidate session/XSRF cookies when wall-clock time moves past `T0 + session.lifetime`

- **Where:** Backend [`apps/api/app/TestHelpers/Services/TestClock.php`](../apps/api/app/TestHelpers/Services/TestClock.php) (the chunk-6.1 surface that pins `Carbon::setTestNow()`) interacting with Laravel's session middleware (`Illuminate\Session\Middleware\StartSession`) and Symfony's cookie serialiser (`Symfony\Component\HttpFoundation\Cookie::__toString()`). The Playwright surface most likely to trip this is any spec that calls [`setClock`](../apps/main/playwright/fixtures/test-helpers.ts) before a SPA-driven CSRF-protected POST. The chunk-7.1 hotfix worked around it in [`apps/main/playwright/specs/failed-login-lockout-and-reset.spec.ts`](../apps/main/playwright/specs/failed-login-lockout-and-reset.spec.ts) (`T0 = Date.now() + 30 days`).
- **What we accepted in Sprint 1 chunk 7.1 post-merge hotfix:** Laravel's session middleware computes the session-cookie expiry as `Carbon::now()->addMinutes(config('session.lifetime'))`. With `Carbon::setTestNow()` pinned (e.g. via the chunk-6.1 test clock), `Carbon::now()` returns the pinned instant — so `$expiresTimestamp = pinned_now + lifetime_seconds`. Symfony then serialises the cookie with `Max-Age = $expiresTimestamp - time()`, where `time()` is **real** wall-clock time, not Carbon. If `pinned_now + lifetime < real wall-clock now`, `Max-Age` is negative; Symfony clamps it to 0; the browser is required by the cookie spec to delete the cookie immediately. The `expires` attribute of the cookie is also a past timestamp, so even browsers that ignored Max-Age would still discard the cookie. Net effect: every CSRF-protected POST after such a `setClock(...)` call lands without `XSRF-TOKEN` or session cookies, Laravel's `VerifyCsrfToken` returns HTTP 419, and the SPA's `useErrorMessage` resolver falls through to `auth.ui.errors.unknown` ("Something went wrong. Please try again."). Discovered when chunk 7.1's deferred Playwright spec #20 was reactivated and started failing in CI on a wall-clock date one day past the hard-coded `T0 = '2026-05-10T09:00:00Z'` baseline (which gave `Max-Age = (T0 + 2h) - real_now ≈ -30h → clamped to 0`).
- **Risk:**
  - **Future specs that pin past dates silently break.** Any future Playwright spec that calls `setClock(request, '<past or near-past date>')` before driving a state-changing form submit will hit the same surface — and the failure mode (generic "Something went wrong") gives no signal that cookie expiry is the cause. Diagnosis requires reading the network trace's raw `Set-Cookie` header to spot `Max-Age=0`.
  - **Time-bomb pattern in already-shipped specs.** Even a spec that pins a date "in the chunk-N timeframe" (i.e. close to the authoring wall clock) will eventually flip from passing to failing as the repo's wall clock drifts past `T0 + session.lifetime`. The chunk-7.1 spec #20 fix (`T0 = Date.now() + 30 days`) is robust forever; the original `T0 = '2026-05-10T09:00:00Z'` was a time bomb that exploded ~24 hours after `T0 + 2h`.
  - **Backend Pest specs are immune** because they don't issue real cookies through a real browser — Laravel's test client doesn't enforce `Max-Age`. Only the Playwright (or production) request graph trips this.
- **Mitigation today:** Spec #20's `T0` is now computed as `Date.now() + 30 days` (one full month of wall-clock buffer past the spec's longest fast-forward). The spec docblock + an inline comment at the `T0` definition explain the constraint. No system-level guardrail exists — a future spec author who hard-codes a past date will repeat the discovery.
- **Triggered by:** A Playwright spec author hard-codes a `setClock(request, '<past date>')` call, OR a long-deferred spec reactivates after the wall clock has drifted past its hard-coded baseline + `session.lifetime`, OR a Sprint 2+ chunk extends the test-clock surface to anything that issues HTTP cookies.
- **Resolution:** Two complementary structural fixes:
  1. **Make `setClock` warn/fail when given a baseline that would invalidate cookies.** Extend the [`setClock`](../apps/main/playwright/fixtures/test-helpers.ts) Playwright fixture (and/or the [`TestClock`](../apps/api/app/TestHelpers/Services/TestClock.php) backend service) to compare the pinned instant + `config('session.lifetime')` against the real wall clock and either log a clear warning or throw with a self-explanatory message ("setClock(<instant>) would invalidate session cookies — pick a baseline >= now + session.lifetime").
  2. **Add an architecture test that walks all Playwright specs and rejects hard-coded `Date('YYYY-MM-DD…')` literals passed to `setClock` (or via a `T0` const that's a `Date(<string-literal>)`).** Forces specs to either compute T0 relative to wall clock or to import a shared "safe T0" helper (option 3 below).
  3. **Provide a shared helper.** Add `safeFutureClockBaseline()` (or similar name) to [`test-helpers.ts`](../apps/main/playwright/fixtures/test-helpers.ts) that returns `Date.now() + N days` with `N` documented as "covers session.lifetime + spec fast-forwards". Specs that need a relative offset compose the helper with offsets in minutes/hours.
     Land any subset; option 1 is the highest-leverage one because it produces a clear runtime error when authoring future specs.
- **Owner:** The next sprint that touches the Playwright fixture surface, the test-clock backend, OR a "test infrastructure" hardening sub-chunk. Likely Sprint 2 if no triggering chunk lands earlier.
- **Status:** open.

## Idle-timeout enforcement unwired on both admin and main SPAs

**Where:** `apps/main/src/core/auth/useIdleTimeout.ts` (composable exists but is not invoked from `apps/main/src/App.vue`); `apps/admin/src/App.vue` (does not invoke any idle-timeout composable).

**What we accepted:** Both SPAs ship without active idle-timeout enforcement despite `useIdleTimeout` existing on main. Per `05-SECURITY-COMPLIANCE.md` § 6.3, admin SPA should enforce a 30-minute idle timeout (stricter than main's looser policy); neither SPA currently does so.

**Risk:** An admin user leaves their session open indefinitely without re-authenticating. An attacker with physical access to the unlocked machine gains admin-level access without re-prompting. The window is bounded only by the session cookie's absolute lifetime, not by inactivity.

**Mitigation today:** Session cookie has a 2-hour absolute lifetime per Laravel's default `session.lifetime`; user must re-authenticate after that regardless of activity. This is significantly weaker than active idle-timeout enforcement but caps the exposure window.

**Triggered by:** A future security-hardening sprint OR a security review flagging idle-timeout as a gap OR a CI test that asserts idle-timeout behavior (none exist today).

**Resolution:** Wire `useIdleTimeout` from each SPA's `App.vue` with the configured timeout values from `05-SECURITY-COMPLIANCE.md` § 6.3 (admin 30 min, main per main's policy). Ensure both invocations use the correct per-SPA configuration. Add Vitest coverage for the wiring.

**Owner:** Future security-hardening sprint.

**Status:** Open. Surfaced as deviation D6 in sub-chunk 7.4 (Group 2 of chunk 7).

## Admin SPA Playwright job runs without a Laravel backend

**Where:** `.github/workflows/ci.yml` § "E2E — admin SPA (placeholder until chunk 7)" (job `e2e-admin`, lines 268–313). The job runs Playwright against `pnpm dev` only — no Postgres, no Redis, no PHP, no `php artisan serve`. `apps/admin/playwright.config.ts` `webServer.command: 'pnpm dev'` starts only the Vite dev server at `:5174`; the Vite proxy forwards `/api` + `/sanctum` to a non-existent backend at `:8000`.

**What we accepted:** Pre-7.4 the admin `App.vue` rendered an i18n title statically — no backend dependency. The single `smoke.spec.ts` asserted that h1. Post-7.4 the SPA's home route (`/` → `app.dashboard`) is gated by `requireAuth` which calls `store.bootstrap()` → `/admin/me`; without a backend that request hangs / fails and the SPA never gets past the loading shell. The fix landed in the Group 2 CI follow-up commit was to target `/sign-in` (a `requireGuest` route, no bootstrap call) so the smoke spec stays backend-independent while the infra deferral resolves. The kickoff for 7.4 explicitly scoped Playwright work as 7.6's surface: "No new Playwright work (that's 7.6's surface)." Adding Postgres + Redis service containers + PHP setup + `migrate:fresh` + a shared `TEST_HELPERS_TOKEN` to the e2e-admin job is meaningful CI infra work and was deliberately deferred.

**Risk:** As soon as chunk 7.6 introduces real admin E2E specs (sign-in happy path, sign-in error paths, mandatory-MFA enrollment journey, deep-linking with intended-destination preservation across the MFA redirect — the D7 admin-specific adaptation), the job MUST be extended to include a real backend OR the specs need to drive the SPA against a mocked api-client (which would compromise their E2E character). Until then, the smoke spec is the only signal that the admin Playwright config + Vite dev server boot correctly; it cannot exercise anything that touches the auth-store contract.

**Mitigation today:** The smoke spec uses `/sign-in` which mounts `requireGuest` and does not call `bootstrap()`, so no `/admin/me` request fires. The spec verifies the SPA mounts + i18n resolves + the route renders. Coverage gaps until 7.6: any route gated by `requireAuth` or `requireMfaEnrolled` is unreachable in the admin E2E surface — those branches are covered at the Vitest unit + dispatcher level (`apps/admin/tests/unit/core/router/index.spec.ts`, including the chained-D7-flow case) instead.

**Triggered by:** Chunk 7.6 (Group 3 of chunk 7) — the chunk that ships the substantive admin E2E specs. That chunk's natural surface is exactly this CI infra change.

**Resolution:** Extend `.github/workflows/ci.yml` job `e2e-admin` to mirror `e2e-main`'s shape:

1. Add `services: { postgres, redis }` blocks with the same image tags + healthchecks.
2. Add `env:` block with the same Laravel runtime config (`APP_ENV`, `DB_*`, `CACHE_STORE: database`, `SESSION_DRIVER: database`, `SANCTUM_STATEFUL_DOMAINS`, `VITE_API_BASE_URL`). Override `SESSION_COOKIE` to `catalyst_admin_session` to match admin's cookie name.
3. Add the `Setup PHP` + composer steps + `Generate fresh TEST_HELPERS_TOKEN` + `Generate Laravel APP_KEY` + `migrate:fresh` + Playwright cache + install browsers steps from `e2e-main`.
4. Extend `apps/admin/playwright.config.ts`'s `webServer` block to spin both the API (`php artisan serve --port=8000`) AND the Vite dev server, the same way `apps/main/playwright.config.ts` does. The Vite proxy already forwards `/api` + `/sanctum` to `:8000`.
5. Revert `apps/admin/tests/e2e/smoke.spec.ts` to target `/` (or extend it to exercise the full D7 chained flow against the real backend), so the smoke gains its full pre-7.4 contract back.

**Owner:** Chunk 7.6 (sub-chunk 7.6 within Group 3 of chunk 7).

**Status:** Closed in Sprint 1 chunk 7.6 (Group 3 of chunk 7). The `e2e-admin` job now mirrors `e2e-main`'s full stack: Postgres + Redis service containers, PHP setup, `migrate:fresh`, `TEST_HELPERS_TOKEN` rotation, and a dual `webServer` block in `apps/admin/playwright.config.ts` that boots both the Laravel API and the Vite dev server. Ports are offset (admin API: `:8001`, admin Vite: `:5174`) so `e2e-main` and `e2e-admin` can run concurrently without colliding on a single API port. The smoke spec is replaced by two substantive specs: `admin-sign-in.spec.ts` (happy path against an admin pre-enrolled in 2FA) and `admin-mandatory-mfa-enrollment.spec.ts` (the D7 deep-link chained-flow journey). All chunk-7.1 saga conventions are applied from the first commit — per-spec `auth-ip` neutralisation, shared `defaultHeaders` constant on every API-driven fixture, no parent `data-test` attribute fall-through on the `<RecoveryCodesDisplay>` slot, `resetClock` in `afterEach` as a defence-in-depth — so this surface does not replay the saga.

---

## Light theme `primary` / `on-primary` fails WCAG AA-normal contrast (2.49:1)

- **Where:** [`packages/design-tokens/src/vuetify.ts`](../packages/design-tokens/src/vuetify.ts) `lightTheme.colors` — `primary` = `#14B8A6` (`brand.teal[500]`), `on-primary` = `#FFFFFF` (`neutral[0]`). Pinned by the `it.todo` in [`packages/design-tokens/src/vuetify.spec.ts`](../packages/design-tokens/src/vuetify.spec.ts) (`lightTheme: primary / on-primary meets WCAG AA-normal — currently 2.49:1, deferred per chunk-8 kickoff (don't redesign light palette)`).
- **What we accepted in Sprint 1 chunk 8.1:** White text on the brand-teal `#14B8A6` measures **2.49:1** — below WCAG AA-normal (4.5:1) AND below AA-Large (3.0:1). The pair has been part of the design-tokens package since chunk 3 and is shipped to users in the main SPA's primary action surface (every `<v-btn color="primary">` button label, the brand mark, etc.). The chunk-8 kickoff explicitly forbade redesigning the light palette in chunk 8.1: _"Light theme: preserve current Vuetify light palette as the baseline (don't redesign). [...] Dark mode is additive."_ The contrast spec records the failure with an `it.todo` so the gap is visible in CI output without breaking the build.
- **Risk:** Users with low vision (especially older users or those with mild contrast sensitivity) struggle to read button labels on the primary action color. WebAIM's AA-normal threshold (4.5:1) is the legal baseline in many jurisdictions for UI text; 2.49:1 is well below. Brand-related: teal-500 is the brand color, so the issue is structural, not a fixable opacity tweak.
- **Mitigation today:** None at the runtime layer. The dark theme passes AA-normal (10.0:1 for primary/on-primary) so users who switch to dark mode are unaffected. The contrast spec test surfaces the measurement so contributors see "1 todo" in design-tokens test output and can find the rationale via the test docblock + this entry.
- **Triggered by:** A future chunk explicitly scoped to refining the light palette (e.g., a Phase-1-late accessibility-audit chunk, a brand-redesign chunk, or a UX-polish sprint), OR a user complaint about button label readability in light mode. The dark palette refinement that landed in chunk 8.1 (dark `error` → `palette.danger[500]` to pass AA-normal) is the model.
- **Resolution options (any of):**
  1. **Darker `primary`:** swap `brand.teal[500]` (#14B8A6) → `brand.teal[700]` (#0B6F66). Contrast against white: ~6.6:1 ✅. Cross-cuts the brand identity — teal-700 is darker than the marketed brand color; needs design review.
  2. **Darker `on-primary`:** swap `neutral[0]` (white) → `neutral[900]` (#121211). Contrast: ~9:1 ✅. Visually unusual (dark text on saturated teal); compatible with branding but breaks the "white text on brand color" Material Design convention.
  3. **Add a `primary-darken-1` Vuetify variant for buttons** and use it via Vuetify's `variant="elevated"` defaults so default buttons render with a slightly darker primary that DOES pass AA-normal. Less disruptive but doesn't fix raw `color="primary"` consumers.
  4. **Defer** to a brand-redesign chunk where the entire palette is revisited.
- **Owner:** The first sprint that owns light-palette refinement OR the sprint that responds to a user complaint about button readability. Likely Sprint 9+ (UX hardening / a11y audit).
- **Status:** open.

---

## Design-tokens CSS variables (`tokens.css`) are dormant — not consumed by any `.vue` file

- **Where:** [`packages/design-tokens/tokens.css`](../packages/design-tokens/tokens.css) — defines `--color-bg-app`, `--color-text-primary`, `--color-action-primary`, etc. Imported by both SPAs' `main.ts` so the variables resolve at runtime, but a chunk-8.2 grep across `apps/main/src/**` and `apps/admin/src/**` for `var(--color-` returns zero matches (re-verified at the start of Group 2).
- **What we accepted in Sprint 1 chunk 8.1:** Components consume colors exclusively through Vuetify's theme (`color="primary"` props on Vuetify components, `var(--v-theme-*)` variables on scoped `<style>` blocks). The design-tokens CSS variables are unused at the SPA layer. The chunk-3 design-tokens package was structured assuming raw CSS-variable consumption would happen in parallel with Vuetify integration, but the team converged on Vuetify-only consumption during chunks 6–7.
- **Partially resolved in Sprint 1 chunk 8.2 (Group 2 of chunk 8):** the `@media (prefers-color-scheme: dark)` block was removed from `tokens.css` because Group 2's `useThemePreference` composable now reactively consults `window.matchMedia('(prefers-color-scheme: dark)')` and drives the active theme through `useTheme().setTheme()`. Two competing sources of truth would have been a hazard (`useTheme` is the architecture-test-enforced SOT). Removal was safe — zero `.vue` consumers of any `--color-*` variable. The `:root[data-theme='dark']` block above is left in place as a future opt-in path for any consumer that wants to drive palettes via a `data-theme` attribute on `<html>`.
- **Remaining concern:** the broader `--color-*` semantic-variable system (the `:root` and `:root[data-theme='light' | 'dark']` blocks in `tokens.css`) is still dormant. The two CSS-variable systems coexist in the runtime; the unused one occupies parser time and serializes into devtools.
- **Mitigation today:** None — the variables resolve correctly, just no one reads them. The chunk-8.1 architecture test (`no-hard-coded-colors.spec.ts`) explicitly allows `var(--v-theme-*)` references but does NOT enforce against `var(--color-*)` consumption (since none exists today). If a future contributor decides to wire `tokens.css` consumption back in, the test won't object.
- **Triggered by:** a future chunk that decides to consume `--color-*` directly (in which case standardize on one of the two systems and remove the other) — the `prefers-color-scheme` hazard sub-concern is closed by chunk 8.2.
- **Resolution options (remaining surface):**
  1. **Remove `tokens.css` entirely** and remove the import from both SPAs' `main.ts`. The brand/neutral CSS variables ARE technically useful for the rare case a component needs a raw value (logos, gradients), but the chunks 6/7/8 compliance shows that case has not arisen.
  2. **Keep `tokens.css` as a documented escape hatch** (logo gradients, marketing pages) and add an architecture test that allowlists known consumers. Today: zero allowlist entries.
  3. **Standardize on `tokens.css` + `data-theme` attribute** instead of Vuetify's theme system. Directly contradicts the chunk-8 kickoff's "extend Vuetify's existing theme system rather than building a parallel CSS variable layer" — would require revisiting the whole foundational decision.
- **Owner:** ~~the next chunk that surfaces a real `--color-*` consumer OR an explicit cleanup chunk.~~
- **Status:** **closed** in Sprint 3.5 Chunk 5 (W1) via resolution option 1 (remove the dormant `--color-*` layer). `tokens.css` was NOT deleted wholesale — it is kept as the carrier for the non-color-system tokens that the Vuetify theme layer doesn't own: `--brand-*` (incl. `--brand-aurora-*`, a live 4-surface consumer), `--radius-*`, `--space-*`, `--font-*`, and `--catalyst-typography-*`. The `main.ts` imports stay. Only the dormant, zero-consumer `--color-*` / `--neutral-*` semantic-variable layer was removed, so there is no longer a parallel-CSS-variable-system question. (The `@media` hazard sub-concern was resolved earlier in Sprint 1 chunk 8.2.)

---

## `useAgencyStore` direct localStorage usage

- **Where:** [`apps/main/src/core/stores/useAgencyStore.ts`](../apps/main/src/core/stores/useAgencyStore.ts).
- **What we accepted in Sprint 2 Chunk 2:** `useAgencyStore` calls `localStorage.{get,set,remove}Item` directly to persist the active agency ULID under `catalyst.agency.current`. The architecture test (`use-theme-is-sot.spec.ts`) normally forbids direct localStorage access to enforce that `useThemePreference` is the sole localStorage consumer — but explicitly allows non-theme uses via the allowlist + a tech-debt entry (per the test's own docblock).
- **Risk:** if a second store or composable also needs localStorage, the pattern will diverge further from the single-composable principle. Two ad-hoc localStorage users are harder to migrate to `IndexedDB` or server-side storage than one composable that all stores delegate to.
- **Mitigation today:** the storage key (`catalyst.agency.current`) is a named constant inside the store file. Migration is a single-file change.
- **Triggered by:** any Sprint 3+ task that introduces a second non-theme localStorage use.
- **Resolution:** extract a `useAgencyPreference` composable mirroring `useThemePreference`, and have `useAgencyStore` delegate to it. The composable becomes the new allowlist entry; the store no longer needs one.
- **Owner:** Sprint 3 (when workspace-switching becomes a real multi-agency feature).
- **Status:** open.

---

## Sprint 1 self-review §a inaccuracy — `agency_creator_relations` reconciliation

- **Where:** [`docs/reviews/sprint-1-self-review.md`](./reviews/sprint-1-self-review.md) §a, vs. the Sprint 3 Chunk 1 read pass.
- **What we accepted in Sprint 3 Chunk 1:** Sprint 1's self-review §a claimed `agency_creator_relations` shipped as part of the multi-tenancy primitives chunk. The Chunk 1 read pass (per standing standard #34, cross-chunk handoff verification) found NO migration, NO model, NO code references outside docs. Chunk 1 created the table from scratch in a single migration with the full P1 column set per spec §6 plus the Sprint-3 invitation columns. Without #34 the chunk would have built against a non-existent table and surfaced as a runtime migration error mid-build.
- **Risk:** the historical-record drift is benign now that the table exists, but the unreconciled review document misleads any future contributor doing Sprint 1 archaeology (e.g., debugging a multi-tenancy regression, writing a Sprint 1 retrospective, recreating the schema from review-history alone).
- **Resolution:** in a dedicated doc-cleanup pass, edit `docs/reviews/sprint-1-self-review.md` §a to note the actual handoff state (table NOT shipped; introduced in Sprint 3 Chunk 1 migration #14) and add a forward-pointer to the Sprint 3 Chunk 1 review file.
- **Owner:** any future doc-cleanup chunk OR the Sprint 4 kickoff read pass (if it surfaces this drift again).
- **Status:** open.

---

## Standards migration backlog — PROJECT-WORKFLOW.md §5 not yet authoritative

- **Where:** [`docs/PROJECT-WORKFLOW.md`](./PROJECT-WORKFLOW.md) §5 — "Standing standards" list.
- **What we accepted in Sprint 3 Chunk 1:** §5 at the time documented standards #5.1–#5.20, and this entry asserted the Sprint-2 self-review §b standards were not yet migrated. **That claim was already stale when written:** Sprint 2 §b's 7 patterns were in fact already present as **#5.11–#5.17**. (#5.18–#5.20 — CI-authoritative Pint, user-enumeration for preview/status endpoints, read-prior-review-before-merge — originated from the Sprint 1 chunk-7.1/8 reviews + the §g observations, not Sprint 2 §b.) The confusing parallel "#34 / #40 / #41 / #42" numbering used in the Sprint 3 chunk reviews was a legacy review-file scheme that maps cleanly onto the §5.x scheme:
  - **#34** (cross-chunk handoff verification) = **§5.11**
  - **#40** (defense-in-depth coverage) = **§5.17** — its "break-revert" connotation in the chunk reviews is captured separately as **§5.35** (architecture-test claim verification via break-revert)
  - **#41** (sandbox Pint not authoritative) = **§5.18**
  - **#42** (no enumerable identifiers) = **§5.19**
  - The legacy `#34/#40/#41/#42` labels are deprecated; cite the `§5.x` numbers going forward.
- **Resolution:** ~~Sprint 2 §b → §5.11–5.17 (already done before this entry).~~ Sprint 3 self-review §b's 16 patterns migrated to **§5.21–§5.36** in Sprint 3.5 Chunk 5 (W4.1). The §5 list is now authoritative through Sprint 3; the parallel numbering is normalized to `§5.x`.
- **Owner:** ~~dedicated housekeeping commit; Pedram drives.~~
- **Status:** **closed** in Sprint 3.5 Chunk 5 (W4.2). Sprint 2 §b confirmed already migrated (#5.11–5.17 — the original "un-migrated" claim was stale; #5.18–5.20 are Sprint 1 chunk-7.1/8 origin, not Sprint 2 §b); Sprint 3 §b migrated as #5.21–5.36; legacy `#34/#40/#41/#42` numbering normalized to `§5.x`.

---

## Integration driver env-var convention — INTEGRATIONS_DRIVER vs per-provider names

- **Where:** [`docs/06-INTEGRATIONS.md`](./06-INTEGRATIONS.md) §13.1 + [`apps/api/.env.example`](../apps/api/.env.example).
- **What we accepted in Sprint 3 Chunk 1:** Spec §13.1 names a single `INTEGRATIONS_DRIVER=mock` env var to control which family of provider adapters is bound. The actual `.env.example` uses per-provider variables (e.g. `KYC_PROVIDER=mock`, `ESIGN_PROVIDER=mock`, `STRIPE_PROVIDER=mock`). Sprint 3 Chunk 1 did not reconcile this divergence — Chunk 2 (when it binds Mock implementations behind a driver flag) is the natural decision point.
- **Risk:** Sprint 4+ ops automation that sets the integration driver may reach for `INTEGRATIONS_DRIVER` first and silently fall back to the deferred stubs because nothing reads it.
- **Resolution:** Chunk 2 picks one of the two conventions and standardises across spec + `.env.example` + AppServiceProvider binding. Worth landing in 06-INTEGRATIONS.md §13.1 after Chunk 2's decision.
- **Owner:** Sprint 3 Chunk 2 read pass.
- **Status:** **closed** in Sprint 3 Chunk 2 sub-step 4 — Q-driver-convention = per-provider env vars. `config/integrations.php` reads `KYC_PROVIDER`, `ESIGN_PROVIDER`, `PAYMENT_PROVIDER` (all default `mock`); `CreatorsServiceProvider::makeProviderResolver()` consumes them via `config('integrations.<kind>.driver')`. Mixed-vendor staging environments are tractable (KYC live + e-sign mock + payment mock). The `INTEGRATIONS_DRIVER` variable is NOT read anywhere; the per-provider names are the canonical convention. Documented in `docs/feature-flags.md` "Driver convention" bullet. Spec §13.1 in `docs/06-INTEGRATIONS.md` should be updated in a doc-cleanup pass to match (deferred — content drift, no code impact).

---

## Resume UX bootstrap shape — admin/creator endpoint symmetry pending

- **Where:** [`apps/api/app/Modules/Creators/Http/Resources/CreatorResource.php`](../apps/api/app/Modules/Creators/Http/Resources/CreatorResource.php) + (future) admin endpoint at `GET /api/v1/admin/creators/{creator}`.
- **What we accepted in Sprint 3 Chunk 1:** Q2 (resume UX) demands a stable bootstrap response shape between `GET /api/v1/creators/me` and `GET /api/v1/admin/creators/{creator}` (both consumed by Chunk 3's admin pending-approval pane). Chunk 1 ships only the creator-facing endpoint; the admin endpoint is Chunk 3 scope. The shared `CreatorResource` is structured to satisfy both call sites — but no admin-route consumer has yet validated the assumption that the admin view needs zero additional fields beyond what `CreatorResource` exposes today (admin view DOES need `rejection_reason` + `kyc_verifications` history per spec §6.2).
- **Risk:** Chunk 3 may discover that admin needs additional fields, requiring either (a) a `withAdmin()` factory method that conditionally appends fields, or (b) a dedicated `AdminCreatorResource` that breaks the symmetry promise.
- **Mitigation today:** `CreatorResource` is a single class with a single `toArray()` shape. Adding admin-only fields via a factory method is a one-file change.
- **Resolution:** Chunk 3 implements the admin endpoint and either extends `CreatorResource` with a factory method (preferred for shape symmetry) or creates an `AdminCreatorResource` (acceptable but incurs a one-time review cost on the symmetry rationale).
- **Owner:** Sprint 3 Chunk 3.
- **Status:** **closed** in Sprint 3 Chunk 3 sub-step 1 via the symmetric-factory shape. [`CreatorResource`](../apps/api/app/Modules/Creators/Http/Resources/CreatorResource.php) exposes an instance method `withAdmin(bool $isAdmin = true): self` that flips a private `$isAdmin` flag; `toArray()` reads the flag and conditionally appends an `admin_attributes` block carrying `rejection_reason` + `kyc_verifications` history. The creator-self call site (`GET /api/v1/creators/me`) emits the base shape; the admin call site (`GET /api/v1/admin/creators/{creator}`, sub-step 9) chains `->withAdmin(true)` before `->response()`. Symmetric — same class, same `toArray()`, one extra field group conditional on the flag. No `AdminCreatorResource` subclass was needed; the symmetry promise from Chunk 1 holds. Coverage: [`AdminCreatorShowTest`](../apps/api/tests/Feature/Modules/Creators/Admin/AdminCreatorShowTest.php) asserts the admin response carries both the creator-self block AND the `admin_attributes` block; [`CreatorWizardEndpointsTest`](../apps/api/tests/Feature/Modules/Creators/CreatorWizardEndpointsTest.php) verifies the creator-self response does NOT carry `admin_attributes`. The forward-compat `kyc_verifications` shape strips PII (newest-first, status + provider + timestamps only) so Phase-2 admin pages can render the history without touching the underlying table.

---

## Sprint 3 Chunk 3 — `lastActivityAt` is approximated via `creator.updated_at`

- **Where:** [`apps/main/src/modules/onboarding/stores/useOnboardingStore.ts`](../apps/main/src/modules/onboarding/stores/useOnboardingStore.ts) — `lastActivityAt = creator.value?.attributes.updated_at`. The Welcome Back UI surface reads this through `storeToRefs` at [`apps/main/src/modules/onboarding/pages/WelcomeBackPage.vue`](../apps/main/src/modules/onboarding/pages/WelcomeBackPage.vue) and feeds it into the `timeAgoCopy()` helper that picks the "minutes / hours / days" bucket for the orientation string.
- **What we accepted in Sprint 3 Chunk 3 (Refinement 6):** The Welcome Back page's "you were here X ago" copy is derived from a `last_activity_at` field that maps to `Creator::updated_at`. The mapping is structurally correct for the orienting copy ("you last submitted a wizard step 2 hours ago") but does NOT capture passive engagement ("you were viewing the wizard 30 minutes ago without submitting"). For the Welcome Back UI surface itself the distinction does not matter; the copy is meant to re-orient a returning creator, not provide audit-grade activity tracking.
- **Risk:** Two latent surfaces that would care about the distinction —
  1. **Analytics-driven UX.** Sprint 6+ funnel analytics that want "draft saved" vs "viewed" engagement metrics on the wizard cannot use `updated_at` (the former updates only on save).
  2. **Draft-saved messaging.** A future "you have unsaved changes from your last session" surface needs a separate signal.
- **Mitigation today:** None — the approximation is correct for the current consumer (Welcome Back orientation copy). Documented inline in `WelcomeBackPage.vue` and `CreatorResource` so a future reader sees the trade-off.
- **Triggered by:** the next chunk that adds a wizard-analytics surface (likely Sprint 6+) OR the chunk that adds "you have unsaved changes" messaging (likely Sprint 4+).
- **Resolution:** Introduce a dedicated `Creator::last_seen_at` (or similar) column updated on every authenticated wizard route hit via middleware (e.g. `TouchCreatorLastSeen` on the `creators.me.*` route group). The migration is additive (nullable column, no backfill needed). Frontend reads the new field from the bootstrap response and the docblock in `WelcomeBackPage.vue` is updated to reflect the precise signal. Note: a per-request DB write is a real cost; if Sprint 6 finds it shows up in p95 latency, batch via Redis pipeline (write on every request, persist every N seconds) — same pattern as `last_login_at` deferred-touch in Sprint 1 chunk 6.
- **Owner:** the sprint that introduces a triggering surface.
- **Status:** open. Surfaced by Refinement 6 in the Sprint 3 Chunk 3 plan-approval.

---

## Forgot-password user-enumeration defense regression — surfaced by Sprint 3 Chunk 1 bulk-invite

- **Where:** [`apps/api/app/Modules/Identity/Services/PasswordResetService.php::request()`](../apps/api/app/Modules/Identity/Services/PasswordResetService.php) + [`apps/api/app/Modules/Creators/Routes/api.php`](../apps/api/app/Modules/Creators/Routes/api.php) (the `creators.me.*` route group's missing `verified` middleware).
- **What we accepted in Sprint 3 Chunk 1:** `PasswordResetService::request()` does NOT check `User::email_verified_at` before issuing a reset token. Pre-Sprint-3 this was a latent gap — there was no Eloquent path to create an unverified User without going through the verify-email flow (`SignUpService` immediately queues the verification mail; `EmailVerificationService::verify()` is the only writer to `email_verified_at`). Sprint 3 Chunk 1's `BulkInviteService` is the first surface that creates User rows with `email_verified_at = null` outside the verify-email flow, exposing the gap.
- **Risk:** An attacker who knows or guesses an invited email can trigger a forgot-password mail to that invitee's inbox before the legitimate invitee consumes the magic link. If the attacker (or the invitee racing the attacker) completes the reset, they authenticate the User row WITHOUT consuming the invitation token. The `AgencyCreatorRelation` stays `prospect` indefinitely; the agency is unaware. Wizard routes use `auth:web` not `verified`, so the unverified-via-reset User has full wizard access. Net effect: bulk-invite becomes a user-confusion / spam vector (P1) and an invitation-bypass vector (P2). Regression of standing standard #9 (user-enumeration defense across the auth surface).
- **Mitigation today:** None — the gap exists and is exploitable as soon as the Chunk 2 frontend ships the magic-link landing page. The throwaway password itself (256-bit random hex, Argon2id-hashed) is not the weakness; the password broker is.
- **Resolution:** Sprint 3 Chunk 2 P1 blocker (see [`docs/reviews/sprint-3-chunk-1-review.md`](./reviews/sprint-3-chunk-1-review.md) → "P1 blockers for Chunk 2"). Concretely: (a) `PasswordResetService::request()` returns silently when `User::email_verified_at IS NULL`, (b) wizard routes add the `verified` middleware alongside `auth:web`, (c) break-revert independent unit coverage per #40 for both gates, (d) `PasswordResetServiceTest` gets a `"returns silently for unverified users"` case.
- **Sprint 4 close** to retrospective the full standing-standard #9 surface — Sprint 1 + Sprint 2 auth-surface review didn't catch this latent gap; the retrospective audits every endpoint that issues a credential / token / link to a User, against the verified-email gate.
- **Owner:** Sprint 3 Chunk 2 (immediate fix); Sprint 4 close (#9 surface retrospective).
- **Status:** **closed** in Sprint 3 Chunk 2 sub-step 1 (commit `6c76425`). `PasswordResetService::request()` now short-circuits with `if ($user->email_verified_at === null) { return; }` keeping the user-enumeration-defense response shape intact (204 either way, behaviour diverges server-side). Wizard routes (`creators.me.*` group) gained the `verified` middleware. Break-revert coverage landed in `PasswordResetTest` (`returns silently for unverified users`) and `CreatorWizardVerifiedGateTest` (3 tests covering rejection, admission, and source-inspection of the middleware on every wizard route). The Sprint 4-close retrospective on the full #9 surface remains a separate open task.

---

## tenancy.md § 4 categorization sloppy — three categories collapsed into one

- **Where:** [`docs/security/tenancy.md`](./security/tenancy.md) § 4.
- **What we accepted in Sprint 3 Chunk 1 (F1):** The cross-tenant route allowlist in § 4 collapses three semantically distinct categories into one ("cross-tenant"): **(a) cross-tenant** (admin tooling that legitimately spans tenants — e.g. platform-admin agency-listing), **(b) tenant-less** (no tenant data — liveness, public preview), **(c) path-scoped tenant** (tenant resolved from URL path param, not session — e.g. `POST /api/v1/agencies/{agency}/invitations`). The doc's invariant ("every cross-tenant route MUST appear in the allowlist below") is correct but the table justifications now mix three rationales. Sprint 3 Chunk 1's F1 fix added the categorization note inline but deferred the structural Category column.
- **Risk:** A future contributor reads the table, sees a `creators/me` row justified as "Creator is a global entity" and a Sprint 2 invitation row justified as "agency resolved from path param", and may not realize they belong to different categories with different security review requirements. Auditors reading the doc see a flat list and may miss that the no-context contract MEANS something different per category.
- **Resolution:** Dedicated housekeeping commit before Sprint 4 kickoff. (1) Add a `Category` column to the table, (2) recategorize all existing rows, (3) audit every route in the codebase against the allowlist (the F1 audit found 3 missing routes — there may be more), (4) add per-category security-review guidance to the prose around § 4.
- **Owner:** dedicated housekeeping commit; Pedram drives.
- **Status:** open.

---

## Provider contract test "exactly one Sprint-3 method" broken by design when Chunk 2 lands

- **Where:** [`apps/api/tests/Feature/Modules/Creators/IntegrationProviderBindingsTest.php`](../apps/api/tests/Feature/Modules/Creators/IntegrationProviderBindingsTest.php) → `"the three contracts each define exactly one Sprint-3 method"`.
- **What we accepted in Sprint 3 Chunk 1:** The contract test pins the Sprint-3 surface at exactly one method per contract (`initiateVerification`, `sendEnvelope`, `createConnectedAccount`). When Chunk 2 extends the contracts to add status-check methods (`getVerificationStatus`, `getEnvelopeStatus`, `getAccountStatus`) and webhook methods (`parseWebhookEvent`, `verifyWebhookSignature`), this test MUST fail. The break is intentional: it forces the Chunk 2 author to update the assertion in lockstep with the contract extension, preventing accidental contract growth.
- **Risk:** A Chunk 2 author confused by the failure may simply remove the assertion rather than replace it with the new "Sprint-3-completion surface" enumeration, eroding the contract-shape pin entirely.
- **Mitigation today:** The test docblock and this tech-debt entry call out the by-design break + the replacement assertion shape (`"each contract has the Sprint-3-completion surface"` with explicit method-name enumeration matching the chosen wizard-completion architecture per the Sprint 3 Chunk 1 review's "Honest deviations" → "Provider contract surface narrowed from kickoff").
- **Resolution:** Chunk 2 close: update the assertion to enumerate the new contract methods explicitly. Pin both the Sprint-3-initiate methods AND the new completion methods.
- **Owner:** Sprint 3 Chunk 2.
- **Status:** **closed** in Sprint 3 Chunk 2 sub-step 3. The contract test now pins the Sprint-3-completion surface (KYC: 4 methods, eSign: 4 methods, Payment: 2 methods — total 10) via `the three contracts each define exactly the Sprint-3-completion surface (...)`. The reset is paired with a `each contract docblock cites the Sprint-3 completion surface` source-inspection check so the docblock + the test stay in lockstep across future contract extensions. The Sprint 3 Chunk 1 docblocks naming the future-extension methods (`getVerificationResult(string $sessionId): KycResult` etc.) drifted from Chunk 2's actual shape (`getVerificationStatus(Creator): KycStatus`); see the new tech-debt entry "Sprint 3 Chunk 1 contract docblocks describe an outdated future-extension shape" below for the cleanup follow-up.
  - **Sprint 4 Chunk 2 update (2026-06-02) — the predicted break fired and was handled correctly.** Adding the real Stripe adapter extended `PaymentProvider` 2→4 methods (`verifyWebhookSignature` + `parseWebhookEvent`), which broke the enumerated contract-shape assertion exactly as this entry warned. The assertion was **updated in lockstep, not deleted or weakened**: it now reads `the three contracts each define exactly their built surface (KYC: 4, eSign: 4, Payment: 4)` and enumerates Payment's four methods (`createConnectedAccount`, `getAccountStatus`, `parseWebhookEvent`, `verifyWebhookSignature`) — **total 10 → 12**. It still uses an exact `toBe` match on the sorted public-method list per contract, so it still fails if any method is added or removed. The paired docblock source-inspection check (`each contract docblock documents its built surface for #34 cross-chunk handoff verification`) was updated in lockstep too — Payment now pins `Inbound-webhook surface (Sprint 4 Chunk 2` while KYC/eSign keep `Sprint 3 completion surface`. The pinned surface is therefore now **"Sprint-3-completion + Chunk-2 webhook"** for Payment (Sprint-3-completion for KYC/eSign). The contract-growth guard remains fully intact. See [`docs/reviews/sprint-4-chunk-2-review.md`](reviews/sprint-4-chunk-2-review.md).

---

## Sprint 3 Chunk 1 contract docblocks describe an outdated future-extension shape

- **Where:** Existing docblocks on [`apps/api/app/Modules/Creators/Integrations/Contracts/KycProvider.php`](../apps/api/app/Modules/Creators/Integrations/Contracts/KycProvider.php), [`apps/api/app/Modules/Creators/Integrations/Contracts/EsignProvider.php`](../apps/api/app/Modules/Creators/Integrations/Contracts/EsignProvider.php), [`apps/api/app/Modules/Creators/Integrations/Contracts/PaymentProvider.php`](../apps/api/app/Modules/Creators/Integrations/Contracts/PaymentProvider.php) — the chunk-2 sub-step 3 review-file deviation D-pause-2-2 (Refinement 1 in the chunk-2 plan-approval).
- **What we accepted in Sprint 3 Chunk 2:** The Chunk 1 docblocks committed to a future-extension shape that named methods `getVerificationResult(string $sessionId): KycResult` and `getEnvelopeStatus(string $envelopeId): EnvelopeStatus`. Chunk 2's hybrid-completion-architecture decision picked structurally-better names: `getVerificationStatus(Creator): KycStatus` and `getEnvelopeStatus(Creator): EsignStatus` (Creator is the durable identity in our domain; session/envelope IDs are vendor-side ephemera). Chunk 2 surfaced this as honest deviation D-pause-2-2 in the sub-step-3 review section rather than silently overriding (#34 cross-chunk handoff verification). The Chunk 1 docblocks now describe a method shape that no longer matches the actual implementation — a low-severity historical-record drift but an active confusion source for any future engineer reading the Chunk 1 docblocks first.
- **Risk:** A Sprint 4+ engineer reading the Chunk 1 docblocks (e.g., during a real-vendor adapter implementation) may write code against `getVerificationResult(string $sessionId)` and discover the divergence only at compile time. Low-severity (compile error fails fast) but adds friction.
- **Resolution:** A doc-cleanup pass (NOT a feature chunk — content-only) updates the three contract docblocks to reflect the actual Chunk 2-implemented shape, with a forward-pointer to the chunk-2 sub-step-3 review section explaining why the names changed. The chunk-2 sub-step 3 review section is the canonical record for the rename rationale.
- **Owner:** Dedicated doc-cleanup commit; can land alongside any future contract-touching chunk.
- **Status:** open. Surfaced by Refinement 1 in the Sprint 3 Chunk 2 plan-approval.

---

## Residual Playwright-retry flakiness on chunk-7.1 + chunk-7.6 + chunk-3 wizard + admin-sign-in specs

- **Where:** [`apps/main/playwright/specs/2fa-enrollment-and-sign-in.spec.ts`](../apps/main/playwright/specs/2fa-enrollment-and-sign-in.spec.ts) → `spec #19 — 2FA enrollment + sign-in › full enrollment + re-sign-in flow`. [`apps/admin/playwright/specs/admin-mandatory-mfa-enrollment.spec.ts`](../apps/admin/playwright/specs/admin-mandatory-mfa-enrollment.spec.ts) → `D7 deep-link to /settings is preserved across the MFA enrollment redirect`. [`apps/main/playwright/specs/creator-wizard-happy-path.spec.ts`](../apps/main/playwright/specs/creator-wizard-happy-path.spec.ts) → `full wizard traversal …` at the Step 7 (payout) → Step 8 (contract) hop.
- **What we accepted in Sprint 3 Chunk 2 sub-step 1 push (CI run #76, commit `6c76425`):** Both Playwright specs occasionally fail on first attempt and pass on retry under Playwright's `retries: 2`. Job exit code is 0 (CI green) but GitHub Actions surfaces the first-attempt failures as run annotations (the chunk-2 sub-step-1 push showed 2 errors / 4 warnings / 2 notices despite a green job). The underlying surfaces these specs cover were closed in Sprint 1 chunk 7.1 (spec #19 — see this file's chunk-7.1 entry above) and chunk 7.6 (the admin D7 deep-link — see the e2e-admin / admin-mandatory-mfa entry above). What's flaky now is the test layer itself, not the system under test — likely a race condition between Playwright's navigation expectations and the SPA's bootstrap-vs-redirect interleaving.
- **What we accepted in Sprint 3 Chunk 4 post-merge CI annotation review (CI run 25934883993, commit `93e751a` doc-only push):** The chunk-3 wizard happy-path spec timed out at the payout → contract hop on attempt #1 (`TimeoutError: page.waitForURL: Timeout 30000ms exceeded`) and passed on retry, marked `1 flaky` in the Playwright summary. The chunk-3 fix commit `7fcb43f` had already pinned this hop as `Promise.all([waitForURL, click])` with a 30s budget, naming the "click during re-render flush + router push lost the race" symptom from chunk-3 CI run 25896340741. **The recurrence on run 25934883993 reveals the chunk-3 fix targeted the wrong layer.** The first cut at a root cause was **Vite dev-server cold-chunk compile latency stacked on top of the guard's `bootstrap()` call**: the payout → contract hop is the spec's first navigation into the `Step8ContractPage` route chunk, which has a heavy transitive import graph (`ContractStatusBadge` from `@catalyst/ui`, `ClickThroughAccept`, `useVendorBounce`). First mitigation: bump the `waitForURL` timeout from 30s → 60s on the payout → contract hop only (commit `8b35a3e`), with a docblock naming the cold-chunk + bootstrap framing so the next maintainer doesn't repeat the chunk-3 fix's mis-diagnosis.
- **Third occurrence of the bootstrap-vs-redirect leg — `admin-sign-in.spec.ts` (AH-090, 2026-08-27; docs-only, no spec edit):** [`apps/admin/playwright/specs/admin-sign-in.spec.ts`](../apps/admin/playwright/specs/admin-sign-in.spec.ts) `:69` → `admin sign-in — happy path › admin with 2FA enrolled signs in via the inline TOTP reveal` joins this entry's tracked list. **Evidence, not assertion:** the admin E2E leg of the last five full-suite runs (`33051586082`, `33047033227`, `33045135681`, `33035050105`, `33027191768`, spanning 2026-08-27 00:32–08:03) all show the identical single flaky test — `expect(page).toHaveURL(/…:5174\/$/)` receiving `…/sign-in`, timeout 5000ms, with a call log that navigates `/sign-in` → `/` → `/sign-in` inside the window. Attempt #1 fails, `retries: 2` (`playwright.config.ts:81`) always catches it, job green. **Not a regression in the sessions that surfaced it:** the four runs immediately prior (`33022633470`, `32314875962`, `32224237989`, `32120322693`) were clean at "2 passed", and `git diff --stat 82a9ce98..2de36602 -- apps/admin apps/api/app/Modules/Identity` across the first flaky appearance is **empty** — no auth/admin code changed between the last clean run and the first flaky one, so the trigger is runner timing exposing a latent race. **The trace maps onto this entry's existing mechanism exactly:** `SignInPage.vue:81-83` sets `user` in-memory on TOTP success then `router.push('/')`; `guards.ts:80-110` (`requireAuth`) unconditionally re-calls `store.bootstrap()` → a second `GET /admin/me`, whose `catch` (`useAdminAuthStore.ts:180-186`) nulls the user and bounces to `/sign-in`; and any other 401 in that window (`AdminLayout` mounts `useNavBadges` on dashboard entry) trips the global unauthorized policy (`core/api/index.ts:60,88-99`) to the same effect. **Disposition: tracked, deliberately unfixed.** No timeout bump and no spec-side retry — that is this entry's standing ruling for this leg (see the Mitigation line: it "would mask real regressions in the redirect chain"), and bumping this spec while that ruling stands on its two siblings would contradict it for no stated reason. What was missing was only that the entry's spec list did not name it, so a future reader re-diagnosed from zero; that gap is what this addendum closes.
- **Re-closed with evidence — `admin-sign-in.spec.ts:69` / `:106` (AH-102b C0.2, `30b5894c`, 2026-10-12): the mechanism above was wrong; the cause is a Vite dependency re-optimisation.** The CI trace of run `38174364033` shows login succeeding (`200`, `/admin/me` `200`, no 401 anywhere), then about 2 s after the TOTP submit the page re-requests `/sign-in` as a document and `[vite] connecting` appears a second time, with the optimizer hash changing three times (`3aa48fd0` → `8b5c8108` → `f9f4a3e7`). The dashboard route pulls in `VProgressLinear` through the `@catalyst/ui` barrel (`CompletenessBar`), which was missing from `apps/admin/vite.config.ts`'s pre-bundle list, so a **cold** CI dev server discovers it mid-run and force-reloads; the reloaded guest page does not bootstrap and the user stays on `/sign-in`. That is why the redirect-chain reading ("`requireAuth` re-calls `bootstrap()`") fitted the call log yet never explained why the failure began on 2026-10-06 with no admin diff, and why `retries: 2` always masked it. **Fix:** the missing modules were added, plus a guard spec (`vite-vuetify-prebundle.spec.ts`) that fails CI when a used Vuetify component's module is not listed. **Evidence:** cold cache, fix reverted, 6/6 fail at `:106`; warm cache 3/3 pass; cold cache with the fix 28/28 pass; the guard spec's two break-reverts fail. **Honestly not settled:** the first six post-fix runs were 4 of 6 and the two failures had no trace captured (the machine was contended), so a rare load-dependent failure of the same kind is not excluded; the 28 passes all came after trace capture was added; why the flake became visible on 2026-10-06 was not established. **The check is the CI tally at the AH-102b pushed tip.** Result at `176f46fc` ([run 38199714770](https://github.com/pedram-kh/Engine/actions/runs/38199714770)): `admin-sign-in.spec.ts:69` passed on the first attempt, 0 retries, admin Playwright 2 passed / 0 flaky, main 34 passed / 0 flaky. That is one clean run after 17 flaky runs of 18 (review §10); it is consistent with the fix, not proof. If `:69` flakes again, re-open this row with that run's trace. The no-timeout-bump, no-spec-retry ruling stands for the two sibling specs.
- **What we accepted in Sprint 3 Chunk 4 post-merge addendum #2 (CI run 25936109470, commit `8b35a3e`):** The 60s budget did NOT catch the flake. Same spec, same hop, same `1 flaky` annotation. The CI log's `waitForURL` trace exposes the actual signal — three identical `navigated to "http://127.0.0.1:5173/onboarding/payout"` entries inside the 60s wait window, where one would expect zero (the page is already on `/onboarding/payout` when the click fires). **That's a re-entrant navigation pattern, not chunk-compile latency.** The first-cut "cold-chunk + bootstrap" framing was directionally right (something async stalls the navigation) but missed that the URL is being actively re-asserted as `/onboarding/payout` during the wait, which a longer timeout cannot fix. The `trace.zip` Playwright generates for the failed attempt was on disk in the runner's `apps/main/test-results/.../trace.zip` but never uploaded (the CI workflow's `Upload Playwright report` step was gated on `if: failure()` and the job's overall conclusion was `success` because attempt #2 passed under `retries: 2`), so post-hoc forensic inspection of the failed attempt's network calls + router events was not possible. Two-fold chunk-4 follow-up mitigation:
  1. **In-spec retry on the payout → contract hop** (commit subject `test(playwright): in-spec retry on payout-contract hop + always-upload artifacts` — see the docblock comment at [`creator-wizard-happy-path.spec.ts`](../apps/main/playwright/specs/creator-wizard-happy-path.spec.ts) around the `advanceToContract` helper). The pattern preserves the chunk-3 race-safe `Promise.all([waitForURL, click])` shape with a 30s leg-budget AND folds in the step-contract visibility assertion, then retries the same block once on `catch`. Effect: the spec passes on its FIRST Playwright attempt (the second click reliably navigates once whatever async state caused the re-entrant navigation has settled, AND the second assertion catches the bounce-variant where URL advances to /contract briefly before bouncing back to /payout), so Playwright's `retries: 2` doesn't trigger and the `github` reporter doesn't emit the `##[error]` annotation that was surfacing on the run-details page even when CI was green. Leg-budget stays honest at 30s + 10s × 2 = 80s total so a real navigation regression still surfaces fast. Local forensic trace exposed a SECOND variant beyond the CI signature — URL bounces /payout↔/contract within ~30ms after the click (timestamps 22008.828/22008.854/22032.098/22035.808 in `apps/main/test-results/.../trace.zip`); wrapping the visibility assertion inside the retry block catches both variants.
  2. **Always upload Playwright artifacts** ([`.github/workflows/ci.yml`](../.github/workflows/ci.yml) — both the `e2e-main` and `e2e-admin` `Upload Playwright report` steps now use `if: always()` + an extended path that includes `test-results/` alongside `playwright-report/`, with `if-no-files-found: ignore`). `retain-on-failure` traces are kept on disk for failed ATTEMPTS even when the overall test is flaky-but-passed, so the artifact bundle will now contain the next flake's `trace.zip` automatically without a re-push. This unblocks the structural-root-cause investigation (option (4) below) — the next time the spec flakes on `main`, the trace will be inspectable directly from the run's artifacts.
     Both changes are deliberately additive: they suppress the immediate annotation-noise symptom AND provision for the next round of investigation, without committing to a specific structural fix until we have the trace evidence to choose between the candidate root causes (cold-chunk compile, guard re-entrancy, Vuetify v-btn double-fire, or something else).
- **Risk:** Two-fold:
  1. **Diagnostic noise in CI annotations.** Reviewers (Claude in particular) reading a green CI summary still see "2 errors" in red and have to double-click into the annotations to confirm they're retry-passes. This adds a small but recurring cognitive-overhead tax on every chunk-close review.
  2. **Latent regression masking.** With `retries: 2`, a real regression in either spec's surface needs to fail THREE consecutive times to surface — a regression with a 30% reproduction rate would show up green on CI ~66% of the time. Acceptable today because the underlying surfaces have orthogonal Pest coverage (`TwoFactorEnrollmentService` Pest tests + `IssueTotpController` Pest tests + the chunk-7.6 `admin-mandatory-mfa-enrollment.spec.ts` has chunk-7.1-saga isolation per its kickoff) but worth tightening when the trigger condition fires.
- **Mitigation today:** Chunk-4 addendum-#2 mitigation supersedes the first cut: the chunk-3 wizard spec's payout → contract hop is now wrapped in an in-spec retry (`advancePayout()` helper, 30s × 2 budget) so the spec passes on its first Playwright attempt and the `github` reporter never emits a per-attempt `##[error]` annotation. The earlier 60s single-leg budget is reverted as part of the same change — it didn't catch the flake and obscured the per-leg signal. CI's `Upload Playwright report` step is now `if: always()` for both SPAs, so the next flake's `trace.zip` (and `error-context.md`, video, screenshots) is automatically uploaded for forensic inspection. The chunk-7.1 + chunk-7.6 specs remain untouched — their failure pattern is a navigation-vs-bootstrap race (not chunk-fetch latency, not the chunk-3 re-entrant-navigation pattern), and increasing their budget OR wrapping them in spec-side retries would mask real regressions in the redirect chain. Logged here so the pattern doesn't get lost across chunks.
- **Triggered by:** Either (a) a new chunk that touches the 2FA enrollment flow OR the admin deep-link redirect surface (forces investigation of the spec's first-attempt failure mode before stacking new behaviour on top), OR (b) the next dedicated test-infrastructure-hardening sub-chunk (forensic pass on the first-attempt failure traces from the last ~10 CI runs to identify the race), OR (c) an actual regression slipping past the retries (highest-cost trigger; would surface as a real failure on all 3 attempts), OR (d) another wizard route chunk's first-navigation hop starts flaking the same way the payout → contract hop did — Vite cold-chunk latency is route-chunk-specific and the next heavy route added to the wizard could hit the same wall.
- **Resolution options (any one is sufficient):**
  1. **Tighten the spec's selectors / waits.** Replace bare `getByRole(...).click()` patterns with `await expect(locator).toBeAttached()` + explicit `waitForURL(...)` before driving the next interaction. Both specs predate the chunk-7.1 saga conventions for shared fixtures + per-spec rate-limiter neutralisation; bringing them up to current standards may be enough. (Applies to the chunk-7.1 / chunk-7.6 race-flake leg; the chunk-3 wizard leg's root cause is structural — see option (4) below.)
  2. **Drop `retries` to 0 or 1 once the underlying flake is fixed.** This re-tightens the regression-detection budget back to the original chunk-7.1 design.
  3. **If the flake is a Playwright/Vite-dev-server interaction that can't be eliminated:** add a per-spec stability harness that re-attempts only the navigation step, not the entire spec, so a real regression in the assertion phase still surfaces immediately.
  4. **For the chunk-3 wizard cold-chunk leg specifically:** pre-warm the route chunks before the wizard traversal. Two ways: (a) issue a `page.goto('/onboarding/contract')` (and any other heavy route chunks) once before the actual traversal to force Vite to compile them, then navigate back to `/onboarding` — costs a few seconds upfront but eliminates per-hop chunk-fetch latency stacking; or (b) configure `vite preview` in the Playwright `webServer` block instead of `vite` dev, so the chunks are pre-built. The (b) option also makes the spec exercise the production-shape bundle, not the dev-only HMR-instrumented one.
- **Owner:** Whichever sprint hits the trigger condition first. Likely Sprint 4+ when the real-KYC adapter or admin SPA chunks land. The cold-chunk leg specifically becomes a stronger ownership signal if a second wizard route starts exhibiting the same first-hop flake — at which point option (4)(b) (vite preview in CI) becomes the structural fix worth landing.
- **Status:** open. Surfaced by the chunk-2 sub-step-1 CI annotations review; extended by the chunk-3 wizard payout → contract recurrence on the Sprint 3 Chunk 4 post-merge CI annotation review (run 25934883993); extended again by the same recurrence on run 25936109470 despite the 60s mitigation, which exposed the re-entrant-navigation signal (three same-URL `navigated to /onboarding/payout` entries inside the wait window) and reframed the suspected root cause. Chunk-4 addendum-#2 mitigation (in-spec retry + always-upload artifacts) is in place. The structural root-cause work is unblocked but deferred until the next flake's trace artifact lands on `main` — at which point the trace's network panel + router events should let us pick between the candidate causes (cold-chunk compile, guard re-entrancy, Vuetify v-btn double-fire). Route-chunk pre-warm OR `vite preview` in CI (option (4)) remains the structural fallback if the trace confirms cold-chunk latency.

---

## SimulateKycWebhookJob + SimulateEsignWebhookJob have no unit tests for their `handle()` glue

- **Where:** [`apps/api/app/Modules/Creators/Jobs/SimulateKycWebhookJob.php`](../apps/api/app/Modules/Creators/Jobs/SimulateKycWebhookJob.php) + [`apps/api/app/Modules/Creators/Jobs/SimulateEsignWebhookJob.php`](../apps/api/app/Modules/Creators/Jobs/SimulateEsignWebhookJob.php). The corresponding `tests/Feature/Modules/Creators/Jobs/SimulateKycWebhookJobTest.php` + `SimulateEsignWebhookJobTest.php` are absent — the simulate jobs are never exercised at the unit-of-the-job-handle layer in the chunk-2 test suite. Surfaced by the Sprint 3 Chunk 2 pre-merge spot-check S3 (Q-mock-webhook-dispatch implementation verification).
- **What we accepted in Sprint 3 Chunk 2 sub-step 5:** The simulate-job glue layer is integration-tested end-to-end via two adjacent test surfaces — [`MockVendorPagesTest`](../apps/api/tests/Feature/Modules/Creators/MockVendor/MockVendorPagesTest.php) asserts the controller dispatches the right job with the right `creatorUlid` + `outcome` shape (`Bus::assertDispatched(SimulateKycWebhookJob::class, fn ($job) => $job->creatorUlid === ... && $job->outcome === 'verified')`), and [`KycWebhookControllerTest`](../apps/api/tests/Feature/Modules/Creators/Webhooks/KycWebhookControllerTest.php) + [`EsignWebhookControllerTest`](../apps/api/tests/Feature/Modules/Creators/Webhooks/EsignWebhookControllerTest.php) assert the receive-side controller flow through `InboundWebhookIngestor::ingest(...)`. What's NOT exercised is `$job->handle($ingestor, $provider)` itself — the glue closure that synthesises the payload, signs it with `MockKycProvider::webhookSecret()`, and calls the ingestor with the right shape (provider name, signatureVerifier, payloadParser, jobDispatcher closures).
- **Risk:** A regression in the simulate-job glue layer surfaces only via the integration-tested end-to-end bounce, not at the job level itself. Concrete failure modes the gap allows:
  1. **Wrong provider name** — a typo like `provider: 'esign'` in `SimulateKycWebhookJob::handle()` would land an esign IntegrationEvent row from a KYC simulation. The receive-side controller test wouldn't catch it because `KycWebhookControllerTest` doesn't drive through the simulate path; the dispatch-side `MockVendorPagesTest` wouldn't catch it because it stops at `Bus::assertDispatched` (the job is faked). The error would only surface in production when the row's `provider` column doesn't match the URL the webhook came in on, or in a hypothetical chunk-3 Playwright spec that drives the full bounce.
  2. **Wrong field name on the parsed event** — e.g., `parseWebhookEvent($p)->providerEventId` rename to `eventId` without updating the simulate path's `InboundWebhookPayload` construction. Same diagnostic blast radius.
  3. **Missing or wrong `jobDispatcher` closure** — e.g., the simulate path dispatches `ProcessEsignWebhookJob` instead of `ProcessKycWebhookJob`. The dispatched job's signature would differ at runtime; the wizard-completion-state-update path would silently do the wrong thing.
- **Mitigation today:** The integration-tested coverage at the controller + page layers covers the surface end-to-end (mock-vendor button → simulate job dispatch shape → controller webhook receipt → ingestor → process job dispatch). A regression in the simulate-job glue would surface — but at the integration layer, not at the unit-of-the-job-itself layer, which makes diagnosis costlier. PHPStan level 8 catches signature-incompatible changes (e.g., wrong type passed to `$ingestor->ingest(...)`).
- **Triggered by:** The next chunk that touches the simulate-job glue layer — likely Sprint 4+ when real-KYC vendor adapters land and need to mirror the simulate path's shape OR Sprint 7 if the payout flag flip uncovers a Stripe-mock simulate-path requirement OR any chunk that adds a new mock vendor (the simulate-job pattern would be copied; the unit coverage gap propagates).
- **Resolution:** Add `apps/api/tests/Feature/Modules/Creators/Jobs/SimulateKycWebhookJobTest.php` + `SimulateEsignWebhookJobTest.php` that:
  1. Run `$job->handle($ingestor, $provider)` against the real `InboundWebhookIngestor` (with `Bus::fake()` to capture the downstream `Process*WebhookJob` dispatch), and assert the right `IntegrationEvent` row was inserted with `provider === 'kyc'` (or `'esign'`), the expected `event_type`, and a `provider_event_id` matching the synthesised `mock_evt_kyc_*` / `mock_evt_esign_*` shape.
  2. Assert the dispatched `ProcessKycWebhookJob` (or `ProcessEsignWebhookJob`) carries the expected `IntegrationEvent::id` payload — the wire between the ingestor and the per-provider process job.
  3. Include a negative case that explicitly proves a typo like `provider: 'esign'` in `SimulateKycWebhookJob::handle()` would fail the assertion — i.e., the test asserts on the provider value with a strict-equality check that would surface the typo, not a loose `IntegrationEvent::query()->count() > 0` check that would pass either way.
- **Owner:** the sprint that hits the trigger condition first. Likely Sprint 4+ when the real-vendor adapter pattern needs the simulate-shape regression baseline.
- **Status:** open. Surfaced by the Sprint 3 Chunk 2 pre-merge spot-check S3.

---

## Avatar requirement in CompletenessScoreCalculator vs Step 2 form validation

- **Where:** [`apps/api/app/Modules/Creators/Services/CompletenessScoreCalculator.php`](../apps/api/app/Modules/Creators/Services/CompletenessScoreCalculator.php) → `isProfileComplete()` requires `avatar_path !== null` as one of its five gating conditions. [`apps/main/src/modules/onboarding/pages/Step2ProfileBasicsPage.vue`](../apps/main/src/modules/onboarding/pages/Step2ProfileBasicsPage.vue) → the `AvatarUploadDrop` field is optional in the form; the `profile-submit` button has no client-side gate on `avatar_path` being set. The two layers disagree on what "Step 2 complete" means: the SPA accepts a profile with no avatar and advances to Step 3, while the backend's wizard-completeness calculator considers the same profile incomplete.
- **What we accepted in Sprint 3 Chunk 3:** The Chunk 3 happy-path Playwright spec ([`apps/main/playwright/specs/creator-wizard-happy-path.spec.ts`](../apps/main/playwright/specs/creator-wizard-happy-path.spec.ts)) was failing CI (run 25896340741) because it submitted Step 2's text fields without uploading an avatar, traversed every subsequent step client-side, and then failed at Step 9 because `incompleteSteps` kept `'profile'` in the list — leaving the Submit button perpetually disabled past the `toBeEnabled` poll. Spec-side fix landed in commit `7fcb43f`: a `seedAvatar(page)` helper that primes an avatar via `POST /api/v1/creators/me/avatar` before the wizard traversal, mirroring the existing `seedPortfolioImage(page)` shape. Product-level fix (aligning the two layers' definition of "Step 2 complete") is deferred.
- **Risk:** A creator using the SPA who completes Step 2 without an avatar can reach Step 9 with the Submit button perpetually disabled and no clear UX cue why. The Step 2 row in the Review summary shows as complete-looking (the row's display logic mirrors form-submit semantics), but `incompleteSteps`' derivation from the backend calculator still includes `profile`. Diagnostic blast radius: a confused creator either abandons the wizard or contacts support, and support has to read the bootstrap response's `wizard.steps[].is_complete` array to figure out which gating field is missing.
- **Mitigation today:** The spec fix unblocks CI. Real-world creators hitting this would see a stuck Submit button without an inline explanation. Frequency depends on whether creators tend to upload avatars during onboarding — likely most do (the field is visually prominent in Step 2), but there is no enforcement, so a meaningful tail will hit the failure mode.
- **Triggered by:** A real creator hits the stuck-Submit failure mode (probable trigger; surfaces as a support ticket), OR a Sprint 4 UX polish pass picks it up during onboarding-funnel analytics review, OR Chunk 4's bulk-invite UI surfaces a similar wizard-traversal pattern that forces consolidation of the per-step completeness contract.
- **Resolution:** Three options, any one is sufficient:
  1. **Make avatar optional in `CompletenessScoreCalculator::isProfileComplete()`** — simplest; aligns the layers downward; trusts the SPA's form validation. Drops the avatar weight off the profile-step completion check; the `score()` 0–100 derivation already handles missing optional fields. Lean.
  2. **Make avatar required in Step 2's form validation** — tightens the SPA to match the backend. UX speed bump (creators cannot advance Step 2 without an avatar), but the contract is enforced at the earliest layer and the stuck-Submit failure mode is impossible by construction.
  3. **Surface "Step 2 incomplete (avatar missing)" in Step 9's review UI with a deep-link back to Step 2.** Keeps both layers' current semantics but adds a self-service diagnostic path so the stuck-Submit state is recoverable without a support ticket.
- **Owner:** Sprint 4 polish OR whichever chunk surfaces the failure mode in production first.
- **Status:** open. Surfaced by CI run 25896340741 during Sprint 3 Chunk 3 close.

---

## BulkInvitePage exposes `onFileSelected` to bypass Vuetify VFileInput in unit tests

- **Where:** [`apps/main/src/modules/creator-invitations/pages/BulkInvitePage.vue`](../apps/main/src/modules/creator-invitations/pages/BulkInvitePage.vue) — `defineExpose({ onFileSelected })` at the bottom of the `<script setup>` block. Consumed by [`BulkInvitePage.spec.ts`](../apps/main/src/modules/creator-invitations/pages/BulkInvitePage.spec.ts) via `wrapper.vm.onFileSelected(file)` in its `selectFile` test helper.
- **What we accepted in Sprint 3 Chunk 4 sub-step 11:** Vuetify 3's `<v-file-input>` fires `update:modelValue` from internal native-input change handlers that JSDOM cannot simulate cleanly. Stubbing the component via vue-test-utils' `stubs` option doesn't work either — Vuetify registers the component globally via its plugin install, and the stub map only intercepts locally-resolved components. The pragmatic fix is to expose `onFileSelected` from the page so the unit spec can drive the parse → preview → submit → poll flow directly, sidestepping the file-input plumbing entirely. The page also polyfills `File.prototype.text()` on each test fixture File because JSDOM's File implementation returns an empty string regardless of construction payload. The Playwright E2E spec drives the real `<input type="file">` via `setInputFiles`, so the production code path is still covered end-to-end.
- **Risk:** Two-fold:
  1. **Public API surface drift.** `onFileSelected` is now part of the page's compiled exports. A consumer (template ref) could call it and bypass the file-input UI. Unlikely in practice — the page is a leaf route — but the API surface is wider than the template-level contract demands.
  2. **Refactor friction.** Renaming or restructuring `onFileSelected` requires updating both the page and its unit spec. The Vue/TypeScript compiler does NOT enforce the cross-file contract because the test cast is `as unknown as { onFileSelected?: ... }`. A typo would surface only at test runtime.
- **Mitigation today:** The `defineExpose` block carries an explicit inline comment naming the test-only purpose so a future maintainer doesn't expand it. The Playwright critical-path spec (`bulk-invite-creators.spec.ts`) exercises the v-file-input through Playwright's real DOM interaction, so the production path has end-to-end coverage; the unit spec covers the parse/poll state machine without the file-input plumbing.
- **Triggered by:** Vue/Vuetify version bump that changes the v-file-input internals (forces re-evaluating the stub strategy), or a new Vue Test Utils release that adds proper plugin-component stubbing.
- **Resolution options (any one is sufficient):**
  1. **Refactor BulkInvitePage to extract the parse state machine into a composable** (e.g., `useBulkInviteFlow`) that the unit spec can test directly without mounting the component. The page becomes a thin shell over the composable.
  2. **Drive the file selection through Playwright only** (drop the unit spec's file-selection coverage; rely on the Critical-path E2E plus the `useBulkInviteCsv` composable's existing unit coverage).
  3. **Wait for a Vue Test Utils release that lands plugin-component stubbing.** Replace the `defineExpose` + `selectFile` helper with a proper component stub.
- **Owner:** the next chunk that touches `BulkInvitePage` substantively (e.g., the per-row failure-list polish referenced in the Sprint 3 Chunk 4 review). Otherwise rolled into a Sprint 4+ test-infrastructure-hardening sub-chunk.
- **Status:** open. Surfaced by Sprint 3 Chunk 4 sub-step 11.

---

## `seedAgencyAdmin` test-helper hand-rolls recovery codes instead of calling `RecoveryCodeService`

- **Where:** [`apps/api/app/TestHelpers/Http/Controllers/CreateAgencyWithAdminController.php`](../apps/api/app/TestHelpers/Http/Controllers/CreateAgencyWithAdminController.php) → `generateRecoveryCodes()` private method, which emits 8 `bin2hex(random_bytes(5))` strings into `users.two_factor_recovery_codes` when `enroll_2fa=true`. The production `RecoveryCodeService` is bypassed.
- **What we accepted in Sprint 3 Chunk 4 sub-step 11:** The bulk-invite critical-path E2E spec needed an agency admin with 2FA already enrolled (the bulk-invite route is gated by `requireMfaEnrolled`). Calling `TwoFactorEnrollmentService::start()` + `confirm()` from a test-helper would mean serialising the full enrollment lifecycle (`identity:2fa:enroll:` cache key, code-confirmation flow), which is heavier than this seam needs. We trade shape parity with the production recovery-code format (`XXXXX-XXXXX` hyphenated decimal pairs in `RecoveryCodeService::generate()`) for simplicity — the recovery codes are never CONSUMED by the spec (the spec mints a TOTP code, not a recovery code), so the format mismatch is invisible at runtime. The 2FA TOTP secret IS generated via the production `TwoFactorService::generateSecret()` for shape parity with `mintTotpCodeForEmail`'s decoder path.
- **Risk:** A future spec that needs to consume a recovery code from a seeded admin would receive a hex string the production `RecoveryCodeService::consume()` doesn't recognise (the matcher expects the hyphenated decimal shape). The failure would be loud — a clear "recovery code does not match" assertion — not silent, so the diagnostic blast radius is small. The bigger risk is gradual drift: if `RecoveryCodeService` changes its emission format (e.g., adds a checksum), the test-helper continues emitting the old shape and the divergence becomes harder to spot.
- **Mitigation today:** None applied. The recovery-code column is non-null with the right cardinality (8), which is the only invariant `User::hasTwoFactorEnabled()` depends on.
- **Triggered by:** The next spec that needs a recovery code consumable by the production service from a seeded admin. Or a `RecoveryCodeService` refactor that adds a generation invariant (checksum, shape change, length change).
- **Resolution:** Replace `generateRecoveryCodes()` with a call to `app(RecoveryCodeService::class)->generate()` (or whatever the production seam exposes for fresh-codes generation). The implementation already lives in `apps/api/app/Modules/Identity/Services/RecoveryCodeService.php`; the helper just needs to wire it through.
- **Owner:** the next chunk that needs recovery-code consumption from a seeded admin, OR a dedicated test-helper-hardening commit.
- **Status:** open. Surfaced by Sprint 3 Chunk 4 sub-step 11.

---

## Country-code list curations not enforced by architecture test

- **Where:** [`apps/admin/src/modules/creators/config/field-edit.ts`](../apps/admin/src/modules/creators/config/field-edit.ts) (`COUNTRY_OPTIONS` + `LANGUAGE_OPTIONS`) and [`apps/main/src/modules/onboarding/pages/Step2ProfileBasicsPage.vue`](../apps/main/src/modules/onboarding/pages/Step2ProfileBasicsPage.vue) (the wizard's Step 2 country / language dropdowns). The admin per-field-edit dropdown and the wizard's dropdown are two independent TS curations; they share docstrings claiming structural alignment but no test enforces it.
- **What we accepted in Sprint 3 Chunk 4 sub-step 9:** The `field-edit-config-parity.spec.ts` architecture test pins `EDITABLE_FIELDS`, `REASON_REQUIRED_FIELDS`, and `CATEGORY_ENUM` between the frontend and backend. Country and language codes were intentionally left out of the parity scope because there is no backend source of truth to mirror — [`AdminUpdateCreatorRequest::rules()`](../apps/api/app/Modules/Creators/Http/Requests/AdminUpdateCreatorRequest.php) validates `country_code`, `primary_language`, and `secondary_languages.*` as `size:2` strings with no `Rule::in(...)` enum; same in [`UpdateProfileRequest`](../apps/api/app/Modules/Creators/Http/Requests/UpdateProfileRequest.php) for the wizard. The admin SPA's `COUNTRY_OPTIONS` is a curated 9-code list (IE / GB / PT / IT / ES / FR / DE / US / CA) with `allowCustomCode: true` on the `select` control as an escape valve. The pre-merge spot-check audit explicitly verified the parity test's scope and named this carve-out so the chunk-4 review prose doesn't overclaim coverage.
- **Risk:** If the two TS list curations drift, an agency admin could create or shape a creator with a country / language the wizard's dropdown doesn't surface (or vice versa). The backend accepts either path, so the divergence manifests only as a UX inconsistency — admin sees `LV` available but the wizard does not, or a wizard-curated `NO` is missing from the admin dropdown so an admin can't edit the country after creator submission without using the custom-code escape valve. Materially low-impact while both surfaces stay small; growth risk increases as either list expands and the manual sync drifts.
- **Mitigation today:** Inline docstrings on both `COUNTRY_OPTIONS` declarations claim structural alignment with the wizard's Step 2 list. The admin `select` control's `allowCustomCode: true` flag lets an admin type in a 2-letter code outside the curated list so backend round-trips still work even when the dropdowns disagree.
- **Triggered by:** Sprint 4+ work that adds a backend country enum (e.g., for shipping / tax-residence logic that requires a closed set of codes), OR a UX issue where the two surfaces visibly disagree, OR an i18n / localisation pass that wants a single canonical list of supported markets.
- **Resolution:** Three options, any one is sufficient:
  1. **Introduce a backend `COUNTRY_CODES` constant** on a shared service / value-object module and pin all three layers via an extension to `field-edit-config-parity.spec.ts`. This is the symmetric option that matches how `CATEGORY_ENUM` is handled today.
  2. **Add a frontend-only architecture test** that source-inspects both TS curations (admin `field-edit.ts` and wizard `Step2ProfileBasicsPage.vue`) and asserts the two `value` arrays are bit-identical. Cheaper than (1) but ignores the backend layer.
  3. **Document the divergence as intentional** (admin and wizard curate independently because admin has the `allowCustomCode` escape valve and wizard does not). Lift the structural-alignment docstring claim and accept the two-list-of-curations posture.
- **Owner:** The sprint that introduces a backend country enum need (likely Sprint 4+ tax / payout work), OR a dedicated test-infrastructure-hardening commit during the next chunk that touches either dropdown.
- **Status:** open. Surfaced by the Sprint 3 Chunk 4 pre-merge spot-check audit (S2d) — the chunk-4 review's first draft implied country-code parity was enforced; the correction is now applied and this entry documents the gap.

---

## `composer stan` (PHPStan / Larastan level 8) is not in the local pre-commit verification loop

- **Where:** Local pre-commit verification for `apps/api` runs `composer pint:test` and `composer test` (via the Husky / lint-staged hook and the manual chunk-close verification loop), but does NOT run `composer stan`. CI does (see [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) `backend` job, the `Larastan (typecheck, level 8)` step).
- **What we accepted in Sprint 3 Chunk 4 close:** The chunk-4 work commit ([`eeb7d2b`](https://github.com/pedram-kh/Engine/commit/eeb7d2b)) introduced 48 PHPStan level-8 errors across 6 files (3 production, 3 test) — none caught locally because Pest, Vitest, and `vue-tsc` all ran green and `composer stan` was not part of the verification checklist. The errors surfaced only after `git push origin main` triggered CI run 25931807066, which failed the `Larastan (typecheck, level 8)` step. A follow-up fix commit ([`a924e55`](https://github.com/pedram-kh/Engine/commit/a924e55) — `fix(api): resolve 48 Larastan level-8 errors from chunk-4 work commit`) resolved all 48 errors and restored green CI.
- **Risk:** Two-fold:
  1. **CI-loop latency.** A push that compiles + tests locally still fails CI on type strictness, costing a ~5-minute round-trip on the CI runner before the developer sees the failure. Multiply by N pushes-before-clean and the cost adds up.
  2. **Hidden type bugs reach `main`.** Until the fix commit lands, `main` is in a state where `composer stan` fails — any other developer pulling and pushing during that window gets a CI failure rooted in code they didn't write. Sprint 3 Chunk 4's window was ~50 minutes between the failing push (`09dc221`) and the fix push (`a924e55`); a multi-developer team would amplify the cost.
- **Mitigation today:** None applied at the tooling layer. The chunk-4 review's verification table is now expected to include a `composer stan` row going forward (Sprint 3 Chunk 4's table did NOT — that is recognised as a self-review oversight and documented in the chunk-4 review's "Post-merge CI finding" section). Developers manually running `composer stan` before push is the soft-enforcement until the hook is wired.
- **Triggered by:** Any sprint that wants to drop the CI-loop latency on type-strictness errors, OR any close future where a multi-developer team hits the "main is red" amplification cost, OR a `lint-staged` config refresh that adds the missing step.
- **Resolution:** Three options, any one is sufficient:
  1. **Add `composer stan` to the `apps/api` lint-staged config** alongside `vendor/bin/pint`. The hook would run PHPStan against staged PHP files on every commit. Performance cost: PHPStan's incremental cache ([`.phpstan.cache`](../apps/api/.phpstan.cache) if enabled) keeps the per-file run sub-second after the first run; cold start is ~10-30s on the full suite. Scoping to staged files only would keep the hook fast.
  2. **Add a `pre-push` git hook that runs the full `composer stan` + `composer test`** before the push completes. Heavier (~60s) but catches everything CI would catch with one extra wait at push time. Reuses the same scripts CI runs, so divergence between local and CI is impossible by construction.
  3. **Add a `composer verify` Composer script** that runs `pint:test` + `stan` + `test` in sequence, and include it in the standing chunk-close verification checklist in `PROJECT-WORKFLOW.md § 3`. Lowest tooling investment, highest discipline reliance.
- **Owner:** Sprint 4 kickoff sub-step-0 (tooling hardening) OR the next chunk that surfaces a similar CI-loop-latency cost.
- **Status:** open. Surfaced by the Sprint 3 Chunk 4 post-merge CI failure (run 25931807066) — fix landed in [`a924e55`](https://github.com/pedram-kh/Engine/commit/a924e55); this entry documents the tooling gap that allowed the regression to reach `main`.

---

## Warm-gray `neutral` primitives deprecated in favour of `zinc` (Engine C v2)

- **Where:** [`packages/design-tokens/src/tokens.ts`](../packages/design-tokens/src/tokens.ts) (`neutral` scale) + its CSS mirror in [`packages/design-tokens/tokens.css`](../packages/design-tokens/tokens.css) (`--neutral-*`).
- **What we accepted in Sprint 3.5 Chunk 1 (May 31, 2026):** the Engine C v2 brand layer migrated the canonical surface/border/text neutral palette from the warm-gray `neutral` scale to the true-neutral `zinc` scale (Decisions D4 dark + D5 light). [`semantic.ts`](../packages/design-tokens/src/semantic.ts) now references `zinc.*` exclusively for `bg` / `border` / `text` roles. The old `neutral` scale is left exported-but-deprecated: `brand.cream` / `brand.ink` still live in its tonal world (logo + brand surfaces, Sprint 3.5 Chunk 5), and the Vuetify semantic-chip foregrounds (`on-info` / `on-success` / `on-warning`) still reference `neutral[0]` / `neutral[900]` (white / near-black) under the D1/D2 "preserve single-value semantics" reinterpretation.
- **Risk:** two neutral scales coexist in the token package. A future contributor could reach for `neutral.*` (warm) when they meant `zinc.*` (true-neutral), producing a subtly-off surface. Low blast radius today — `semantic.ts` is the only theme-facing consumer and it is fully on zinc.
- **Mitigation today:** the migration is complete at the theme layer; `neutral` survives only for the brand-color + semantic-chip-foreground cases that legitimately want its warmth. Comments in `tokens.ts` + `semantic.ts` mark `neutral` as deprecated.
- **Triggered by:** Sprint 3.5 Chunk 4 (component-override / visual-regression sweep) once warm-gray consumers are audited, OR any chunk that touches the brand-surface tokens.
- **Resolution:** ~~audit every `neutral.*` / `--neutral-*` consumer; migrate brand surfaces + semantic-chip foregrounds onto explicit literals or `zinc.*` as appropriate; delete the `neutral` scale + `--neutral-*` vars.~~ Done across Chunks 4–5: Chunk 4 severed the last runtime consumer (`vuetify.ts` semantic-chip foregrounds → `#FFFFFF` / `zinc[950]` literals, regression-locked by the `vuetify.spec.ts` severance test); Chunk 5 (W1) deleted the `neutral` const + `NeutralTokens` type from `tokens.ts` and the `--neutral-*` block from `tokens.css`. `brand.cream` / `brand.ink` confirmed to be standalone hex literals (they never referenced the `neutral` scale — the prior docblock prose was corrected).
- **Owner:** ~~Sprint 3.5 Chunk 4 OR the brand-surface consolidation chunk.~~
- **Status:** **closed** in Sprint 3.5 Chunk 5 (W1). Severed Chunk 4; primitive + CSS deleted Chunk 5. Surfaced by Sprint 3.5 Chunk 1, May 31, 2026.

---

## Tri-state `'system'` theme preference dropped — stale localStorage values linger

- **Where:** [`apps/main/src/composables/useThemePreference.ts`](../apps/main/src/composables/useThemePreference.ts) + [`apps/admin/src/composables/useThemePreference.ts`](../apps/admin/src/composables/useThemePreference.ts) (`readStoredPreference`), keyed by `catalyst.main.theme` / `catalyst.admin.theme`.
- **What we accepted in Sprint 3.5 Chunk 1 (May 31, 2026):** chunk 8.2 shipped a tri-state preference (`light` / `dark` / `system`) where `system` consulted `prefers-color-scheme`. Sprint 3.5 dropped `'system'` entirely (Q `tri_state_disposition` = "drop_system") — the v2 brand is dark-first and the toggle is binary. A user who previously selected `system` has the literal string `'system'` persisted in `localStorage`. The new composable treats any unrecognised stored value (including `'system'`) as **unset**, falling back to the SPA default (`dark`), via a passive-on-read migration: storage is read but NOT rewritten during initialisation (no write side effect in a getter). The stale row is overwritten the next time the user explicitly toggles, or lingers harmlessly.
- **Risk:** cosmetic + storage hygiene only. The stale `'system'` row occupies one `localStorage` key until the user next toggles; it is never read as a valid preference (the binary guard rejects it). No correctness impact — the fallback-to-default behaviour is the intended one.
- **Mitigation today:** passive-on-read coercion (`raw === 'light' || raw === 'dark'` guard) is the migration; it is unit-tested in both SPAs' `useThemePreference.spec.ts` ("legacy 'system' value (passive-on-read migration)" describe block) — including the assertion that storage is NOT rewritten on read.
- **Triggered by:** a future preference-schema change that wants active migration, OR a storage-hygiene sweep.
- **Resolution:** optionally add a one-shot active migration (on read, if the value is the legacy `'system'`, `removeItem` it) — deliberately NOT done now to avoid a write side effect during composable initialisation (anti-pattern). If ever desired, gate it behind an explicit `migrate()` call from `App.vue` bootstrap. Estimated effort: ~20 minutes including the test flip.
- **Owner:** optional — only if a storage-hygiene or preference-schema chunk lands.
- **Status:** open (low priority). Surfaced by Sprint 3.5 Chunk 1, May 31, 2026.

---

## Dormant `--color-*` semantic CSS variables still on warm-gray (not migrated to zinc)

- **Where:** [`packages/design-tokens/tokens.css`](../packages/design-tokens/tokens.css) — the `:root[data-theme='light']` / `:root[data-theme='dark']` blocks defining `--color-bg-*`, `--color-text-*`, `--color-border-*`, `--color-action-*`.
- **What we accepted in Sprint 3.5 Chunk 1 (May 31, 2026):** the authored `--color-*` semantic variables map to the warm-gray `--neutral-*` primitives (and `--brand-ink` / `--brand-cream`). They were NOT migrated to zinc in Chunk 1. Reason: a chunk-8.2 grep confirmed **zero** consumers of `var(--color-*)` across both SPAs — the variables are dormant. The live theme path is the Vuetify `theme.colors` layer (now on zinc); the `--color-*` CSS layer is a parallel, unused authored surface inherited from the original `docs/01-UI-UX.md` token extraction.
- **Risk:** if a future component starts consuming `var(--color-bg-app)` etc., it would render the OLD warm-gray surface, diverging visibly from the Vuetify-driven zinc surface the rest of the app uses. Zero risk while consumer count stays at 0.
- **Mitigation today:** none needed — dormant. The `data-theme='dark'` block is also referenced by the new `<html data-theme="dark">` attribute (decorative; the SPAs aren't PWA-configured and nothing reads `--color-*`).
- **Triggered by:** the broader `tokens.css` `--color-*` removal-or-migrate decision (already tracked from chunk 8.2), OR the first component that consumes a `--color-*` variable.
- **Resolution:** ~~either (a) delete the dormant `--color-*` blocks entirely (they duplicate the Vuetify theme layer), or (b) migrate their neutral references to `--zinc-*`.~~ Resolved via option (a): Chunk 5 (W1) deleted both `:root[data-theme='light']` / `:root[data-theme='dark']` `--color-*` blocks (and the chunk-8.2 `@media`-removal note that only documented them) from `tokens.css`. The deletion audit re-confirmed zero `var(--color-*)` consumers across both SPAs' source. The Vuetify `theme.colors` layer (zinc) is the sole color path; `tokens.css` now carries only `--brand-*` / `--radius-*` / `--space-*` / `--font-*` / `--catalyst-typography-*`.
- **Owner:** ~~Sprint 3.5 Chunk 4 / brand-surface consolidation chunk.~~
- **Status:** **closed** in Sprint 3.5 Chunk 5 (W1). Surfaced (re-confirmed) by Sprint 3.5 Chunk 1, May 31, 2026.

---

## `docs/01-UI-UX.md` is stale vs the Engine C v2 brand layer

- **Where:** [`docs/01-UI-UX.md`](01-UI-UX.md) — the design-system source-of-truth doc.
- **What we accepted in Sprint 3.5 Chunk 1 (May 31, 2026):** Chunk 1 landed the v2 brand layer (aurora accent, zinc neutrals, Inter self-hosting, binary dark-first theme toggle) in code, but `docs/01-UI-UX.md` still documents the v1 system (warm-gray neutrals, teal→violet-only brand, tri-state theme intent). Per the Sprint 3.5 kickoff, documentation updates are explicitly **deferred to Chunk 5**. Chunk 1 is a code-first landing; the doc refresh is its own chunk so the prose can describe the _settled_ v2 system rather than chasing in-flight chunks.
- **Risk:** a reader treating `01-UI-UX.md` as current would mis-describe the neutral scale, the brand accent, and the theme model. Bounded — the code + the Sprint 3.5 chunk reviews are the accurate record in the interim.
- **Mitigation today:** the Sprint 3.5 Chunk 1 review ([`reviews/sprint-3-5-chunk-1-review.md`](reviews/sprint-3-5-chunk-1-review.md)) documents the as-built v2 decisions (D1–D7, R1, the five reinterpretations); the design-tokens source + the `color-system-parity` architecture test are self-describing.
- **Triggered by:** Sprint 3.5 Chunk 5 (documentation chunk) per the kickoff plan.
- **Resolution:** ~~rewrite `docs/01-UI-UX.md` §2 (colour) + §3 (typography).~~ Done in Chunk 5 (W2): §2 rewritten wholesale (§2.1–2.7 — zinc neutrals, teal co-brand, aurora utility/D7, single-value semantics, container/variant tokens, binary dark-default theme model, and the correct Vuetify-theme-layer consumption path); §3 corrected (self-host path → `packages/ui/assets/fonts/`, static weights); the theme-model framing fixed in §1/§10/§14; the stale `var(--color-*)` consumption guidance reconciled in §2.7 + §12 + `02-CONVENTIONS.md` §3.8. The `color-system-parity` test is cross-linked as the enforcement artifact.
- **Owner:** ~~Sprint 3.5 Chunk 5.~~
- **Status:** **closed** in Sprint 3.5 Chunk 5 (W2). Surfaced by Sprint 3.5 Chunk 1, May 31, 2026.

---

## Shared status-badge / display chips not consolidated into a single `CStatusBadge`

- **Where:** [`packages/ui/src/components/`](../packages/ui/src/components/) — the five near-identical v-chip shells: `ContractStatusBadge.vue`, `KycStatusBadge.vue`, `PayoutMethodStatus.vue`, `TaxProfileDisplay.vue`, and the chip portion of related displays.
- **What we accepted in Sprint 3.5 Chunk 2 (May 31, 2026):** the five status chips were left purpose-specific (Decision § 1.7). A generic `CStatusBadge` is technically possible but was deliberately not built this chunk. Each chip encodes its own domain semantics (KYC status enum → label + colour, payout boolean → label + colour, contract status enum → label + colour, etc.). A generic badge would push that enum→label→colour mapping into every call site, making the call sites noisier without a real maintainability gain at the current count of five.
- **Risk:** low. Five small, stable components with overlapping structure (v-chip + size + variant). The only cost is mild duplication of the chip shell; there is no behavioural or theming risk (all consume Vuetify `color` props, so they re-theme automatically with the zinc swap).
- **Mitigation today:** none needed — the duplication is shallow and the components are individually tiny.
- **Triggered by:** the call-site count growing (a sixth/seventh status chip appearing), OR a shared-component-library consolidation pass.
- **Resolution:** introduce `CStatusBadge` taking `{ label, color, size?, variant? }` and migrate the five chips' templates to it, keeping the domain enum→label→colour mapping in each consuming module (or a shared map). Estimated effort: ~2-3 hours including the co-located specs.
- **Owner:** open.
- **Status:** open (deferred by design). Surfaced by Sprint 3.5 Chunk 2 read pass, May 31, 2026.

---

## packages/ui has no test harness

- **Where:** [`packages/ui`](../packages/ui) (no Vitest/jsdom/@vue/test-utils config; `package.json` test script is a placeholder `echo 'no tests yet'`).
- **What we accepted in Sprint 3.5 Chunk 2:** `CEmptyState` + `CButton` specs were co-located in [`apps/main/tests/unit/`](../apps/main/tests/unit/) rather than standing up a package-level test harness this chunk. The "tests live in the consuming SPA" convention is documented in each spec's header comment, and the cross-package architecture tests (`typography-consumption.spec.ts`) inspect `packages/ui/src` via `fs` from the SPA suites.
- **Risk:** shared components without package-level coverage rely on the consuming SPAs' tests for verification. Coverage gaps emerge if multiple SPAs consume a component differently, OR if a shared component's behaviour isn't exercised by any consuming SPA test.
- **Mitigation today:** `CButton` + `CEmptyState` are covered by co-located specs in `apps/main/tests/unit/`. The convention is recorded in the spec header comments.
- **Resolution:** set up Vitest + jsdom + `@vue/test-utils` in `packages/ui` per the shared-package extraction pattern from `02-CONVENTIONS.md §1`. Migrate the co-located SPA specs back into the package. Estimated effort: ~4-6 hours of infrastructure work.
- **Triggered by:** the next chunk that adds 2+ shared components, OR an explicit decision to invest in package-level testing.
- **Owner:** Sprint 4 Chunk 1 (sub-step 1a).
- **Status:** **CLOSED** — Sprint 4 Chunk 1 sub-step 1a (2026-05-31). `packages/ui` now has its own Vitest harness: `vitest.config.ts` (jsdom env, `@vitejs/plugin-vue`, `vuetify` inlined), `tests/setup.ts` (the Vuetify jsdom polyfills mirrored from `apps/main`), and a theme-aware `tests/helpers/mountThemed.ts`. The `test` script is a real `vitest run` (was `echo 'no tests yet'`), so the package now runs under the existing root `test:frontend` job via its `--filter './packages/*'` glob — **no new CI job**. The two co-located specs (`CButton`, `CEmptyState`) were migrated to `packages/ui/tests/components/` and rewired to the helper; their "tests live in the consuming SPA" docblocks + this entry's citation were removed. Verified: 22/22 package specs green; `apps/main` 599/599 green (incl. `typography-consumption`, which still scans `packages/ui/src` for `.vue` and is unaffected by the spec relocation).

---

## Component-test harness renders under Vuetify's stock theme, not the Catalyst zinc themes

- **Where:** [`apps/main/tests/unit/helpers/mountAuthPage.ts`](../apps/main/tests/unit/helpers/mountAuthPage.ts) (and the admin SPA's equivalent harness). The harness calls `createVuetify({ components, directives })` with **no `theme` option**, so every mounted component renders under Vuetify's built-in default `light` theme — never the Catalyst `lightTheme` / `darkTheme` exports (zinc neutrals, registered container/variant tokens, etc.).
- **What we accepted in Sprint 3.5 Chunk 3 (May 31, 2026):** the visual-regression sweep across both SPAs in light AND dark mode was done **eyes-on** because there is no automated coverage of dark-mode rendering. Component unit tests assert structure/behaviour/string output, all under the stock light theme. The Chunk 1 `color-system-parity` architecture tests pin the theme token VALUES (so a wrong hex is caught), but nothing renders a component against the dark theme and asserts the result — so a regression that only manifests when the dark theme is applied (e.g. a hardcoded color that happens to look fine on stock-light but wrong on zinc-dark, or a missing `on-*` foreground) would pass CI and only surface in a manual sweep.
- **Risk:** medium. Dark mode is the product default (binary dark-first since Chunk 1), so the un-covered theme is the one most users see. The mitigations below keep the risk bounded, but each visual chunk currently costs a manual eyes-on pass.
- **Mitigation today:** (1) `color-system-parity` pins every theme slot's per-mode value (incl. the Chunk 3 container/variant tokens), so the token layer itself is regression-locked; (2) `no-hard-coded-colors` + `no-inline-color-styles` architecture tests forbid the most common drift source; (3) the per-chunk eyes-on sweep (Chunk 3) is the human backstop.
- **Resolution:** register the Catalyst themes in the harness (`createVuetify({ ..., theme: { defaultTheme, themes: { light: lightTheme, dark: darkTheme } } })`) and add an option to mount a component under a chosen theme, enabling targeted dark-mode rendering assertions (e.g. snapshot or computed-style probes on the highest-CSS surfaces — onboarding cluster, PortfolioGallery, dialogs). Estimated effort: ~3-4 hours including a first batch of dark-mode rendering specs.
- **Triggered by:** the next visual/theming chunk, OR a dark-mode rendering regression slipping past CI into a manual sweep.
- **Owner:** Sprint 4 Chunk 1.
- **Accurate-residual correction (Sprint 4 Chunk 1):** the original framing ("nothing renders a component against the dark theme") was already partly stale at write time — `CButton.spec.ts` mounted `createVuetify({ theme: { defaultTheme: 'dark', themes: { light, dark } } })` inline. The true gap was that the **shared `mountAuthPage` helper** (and the admin equivalent) builds Vuetify with no `theme` option, so every page-level component mounted via the helper rendered stock-light.
- **Status:** **CLOSED (narrowed) — Sprint 4 Chunk 1 (2026-05-31).** Closed for the two NEW theme-aware harnesses this chunk introduces: (1) `packages/ui/tests/helpers/mountThemed.ts` (1a) — mounts shared components under the real `light`/`dark` Catalyst themes, dark-default, mode-parameterized, with the first systematic dark-vs-light rendering assertion (`CButton` carries `v-theme--dark` / `v-theme--light`); (2) the theme-aware dashboard mount helper added in 1b. **Deliberately NOT closed for `apps/main/tests/unit/helpers/mountAuthPage.ts` or the admin shared helpers** — re-theming the established auth/creator/onboarding specs is out of this chunk's scope and carries a real destabilization risk (D-c1-11). Those helpers intentionally remain stock-theme; the `color-system-parity` value-locks + `no-hard-coded-colors` / `no-inline-color-styles` guards + per-chunk eyes-on sweep remain their mitigation. A future chunk may retrofit `mountAuthPage` deliberately. Surfaced by Sprint 3.5 Chunk 3 visual-regression sweep, 2026-05-31.

---

## Main-SPA app routes live in the auth module's `routes.ts`

- **Where:** [`apps/main/src/modules/auth/routes.ts`](../apps/main/src/modules/auth/routes.ts) exports `appRoutes` (the `/` dashboard, `/brands`, `/agency-users`, `/settings`, …) alongside `authRoutes`. The other feature modules (`creators`, `onboarding`) own their own `routes.ts` imported into the central aggregator, but the cross-cutting "app" routes are housed in the auth module rather than per-feature or in a dedicated `core` route file.
- **What we accepted in Sprint 4 Chunk 1:** when repointing `/` from `DashboardPlaceholderPage` to the new dashboard module's page, we changed only the route record's lazy `component` import in place. Moving `app.dashboard` into a new `modules/dashboard/routes.ts` was deliberately NOT done — it would churn the central aggregator and the source-scanned `agency-routes-mfa-guard.spec.ts` for no functional gain this chunk.
- **Risk:** low. Cosmetic/organizational; the route table is correct and tested. The smell is that "where does route X live" is non-obvious (app routes hide in the auth module).
- **Resolution:** extract `appRoutes` to a `modules/dashboard/routes.ts` (or `core/router/appRoutes.ts`) and have each feature module own its records, imported into the aggregator — matching the `creators`/`onboarding` pattern. Update `agency-routes-mfa-guard.spec.ts`'s `ROUTES_PATH` accordingly.
- **Triggered by:** the next chunk that meaningfully restructures the main-SPA route table, OR the dashboard module growing its own multi-route surface.
- **Owner:** open (low priority).
- **Status:** open (deferred by design). Surfaced by Sprint 4 Chunk 1 read pass, 2026-05-31.

---

## Dashboard KPI counts exclude `is_blacklisted` via the boolean only (scope-aware counting deferred to Sprint 7)

- **Where:** the agency dashboard summary endpoint (`GET /api/v1/agencies/{agency}/dashboard/summary`, Agencies module) — the `creators_in_roster` and `pending_creator_applications` counts.
- **What we accepted in Sprint 4 Chunk 1:** both KPI counts apply a plain `agency_creator_relations.is_blacklisted = false` clause. The relation row already carries richer blacklist columns (`blacklist_scope`, `blacklist_type`, `blacklisted_at`, …) whose real semantics (agency vs platform vs campaign scope) are NOT yet designed — full blacklisting is Sprint 7. The boolean is the conservative, obviously-correct interim interpretation of "active roster / this agency's pending applications": a creator the agency has blacklisted should not inflate either workspace-home KPI. This is a deliberate deviation from the chunk-1 kickoff's "no blacklist filter" prose (D-c1-7), taken because the field already ships and Sprint 7 could be months out — surfaced at plan-pause and approved.
- **Risk:** low. If Sprint 7 introduces scope-aware blacklisting where a _campaign-scoped_ or _platform-scoped_ block should NOT exclude a creator from an agency's roster KPI, the plain-boolean filter would be too aggressive (or not aggressive enough) and the counts would need revisiting.
- **Resolution:** when Sprint 7 designs blacklisting scope semantics, revisit the dashboard KPI denominators to honor scope (e.g. only agency-scoped blacklists exclude from the agency roster count) rather than the flat boolean.
- **Triggered by:** Sprint 7 blacklisting.
- **Owner:** Sprint 7 (blacklisting).
- **Status:** ✅ **RESOLVED — Sprint 7 (2026-06-04, [review](reviews/sprint-7-review.md)).** Both KPI counts (`creators_in_roster`, `pending_creator_applications` in `DashboardSummaryController`) now apply the scope-aware predicate `NOT (is_blacklisted = true AND blacklist_scope = 'agency')` instead of the flat `is_blacklisted = false`. Only an **agency-wide** blacklist drops a creator from the count; a **brand-scoped** blacklist (which lives in `brand_creator_blacklists`, never on the relation — D-2) does NOT, since it is not an agency-wide exclusion. Pinned by `BlacklistEnforcementTest` (B3): an agency-wide blacklist reduces the count, a brand-scoped one leaves it unchanged (break-revert: the old boolean would wrongly drop brand-scoped too). Originally surfaced + accepted by Sprint 4 Chunk 1, 2026-05-31.

---

## Dashboard activity feed enrichment is deferred (subject-relevance via stamping + allowlist only) — D-c1-8

- **Where:** the agency dashboard activity feed (`GET /api/v1/agencies/{agency}/dashboard/activity`, Agencies module) + `App\Modules\Agencies\Support\DashboardActivityFeed`.
- **What we accepted in Sprint 4 Chunk 1 (1c):** the feed's subject-relevance scoping v1 is "agency-stamped `audit_logs` rows (`agency_id = {agency}`) whose action is in a curated `ACTION_ALLOWLIST`", newest-first, capped at 15. This establishes the _mechanism_ (stamped rows + curated allowlist + per-action metadata whitelist) from day one, but it is deliberately NOT enriched:
  - **Tenant-less events are excluded by construction.** Creator wizard events (`creator.wizard.*`, `creator.submitted`, …) stamp `agency_id = null`, so they never reach an agency's feed even when that agency rosters the creator. Surfacing "your rostered creator completed KYC" would require either back-filling `agency_id` on those emissions or a creator→agency join at read time — out of scope for this chunk.
  - **Row copy is template-only.** Rows render a localized per-action template + the whitelisted metadata; there is no deep-link to the subject, no subject display-name resolution beyond the actor label, and no grouping/"X and 3 others" collapsing.
  - **The allowlist favours signal over churn** (lifecycle events, not field-level updates) — see `DashboardActivityFeed`'s curation rationale. Re-including churn actions (e.g. `agency_creator_relation.updated`) would need a noise-control strategy (debounce / group) first.
- **Risk:** low. The feed is correct + PII-safe for what it shows; the debt is _coverage/richness_, not correctness. An agency won't see creator-side lifecycle moments in v1.
- **Resolution:** a later chunk can (a) decide which tenant-less creator events should appear in a rostering agency's feed and back-fill `agency_id` (or add a read-time join), (b) add subject deep-links + name resolution, and (c) expand the allowlist with a churn-control strategy. Each allowlist/whitelist change is already guarded by `DashboardActivityAllowlistTest`.
- **Triggered by:** the chunk that invests in workspace-home activity richness, OR a product decision that agencies must see creator-side lifecycle events.
- **Owner:** open.
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 4 Chunk 1, 2026-05-31.

---

## Sprint-10 payments: escrow + money-movement webhooks + the `Modules\Payments` home (D-c2-1/2 deferral)

- **Where:** the payments integration surface. Today: `App\Modules\Creators\Integrations\Contracts\PaymentProvider` (the 4-method onboarding + inbound-webhook contract — `createConnectedAccount`, `getAccountStatus`, `verifyWebhookSignature`, `parseWebhookEvent`), its DTOs (`PaymentAccountResult`, `AccountStatus`, `PaymentsWebhookEvent`), `MockPaymentProvider` + the real [`StripePaymentProvider`](../apps/api/app/Modules/Creators/Integrations/Stripe/StripePaymentProvider.php), the `/api/v1/webhooks/stripe` ingestor → [`ProcessStripeWebhookJob`](../apps/api/app/Modules/Creators/Jobs/ProcessStripeWebhookJob.php) handling `account.updated` only, and the `creator_payout_methods` columns. All of it lives **under the `Creators` module**.
- **What we accepted in Sprint 4 Chunk 2:** the chunk implemented the real Stripe Connect **onboarding** adapter against the _built_ (narrow, Sprint-3) `Creators` contract rather than standing up the spec's broad `Modules\Payments\Contracts\PaymentProviderContract` (`06-INTEGRATIONS §2`). Concretely deferred:
  - **Escrow / money-movement methods** — `fundEscrow`, `releaseEscrow`, `refundEscrow` and friends are NOT on the contract. The Chunk-2 contract is onboarding + `account.updated` only.
  - **The 8 money-movement webhooks** — `charge.*`, `transfer.*`, `payout.*`, dispute/refund events. Only `account.updated` is wired; the ingestor + `integration_events` `(provider, provider_event_id)` dedup generalize to the rest, but no handler/route exists for them yet.
  - **The `payments` / `payment_events` model** — no money-movement ledger. `integration_events` is webhook-dedup/audit only, deliberately distinct from the Sprint-10 `payment_events` ledger (D-c2-4).
  - **`campaign_assignments` FK resolution** — the assignment→payout linkage (`03-DATA-MODEL §9`) is unbuilt.
  - **The module home.** The real adapter sits at `app/Modules/Creators/Integrations/Stripe/StripePaymentProvider.php`, a **deliberate divergence** from `06-INTEGRATIONS.md:122` (`Modules/Payments/Integrations/Stripe/`). The spec path presumes the spec's contract home, which D-c2-1 defers; co-locating with the mock it implements is the honest interim. When Sprint 10 builds `Modules\Payments`, the adapter + contract + DTOs migrate with it.
- **Risk:** low and bounded. The onboarding flow is complete and correct for what it does; the debt is purely _scope_ (money movement is a whole Sprint-10 workstream) and _placement_ (the adapter lives in `Creators`, not `Payments`). The webhook ingestor + dedup index already generalize, so Sprint 10 extends rather than rebuilds.
- **Resolution:** at Sprint 10, build `Modules\Payments` per `03-DATA-MODEL §9` + `06-INTEGRATIONS §2`: stand up the broad `PaymentProviderContract` (escrow + money movement), the `payments`/`payment_events` model, `campaign_assignments` FK resolution, the 8 money-movement webhook handlers, and **migrate the onboarding adapter + the `PaymentProvider` contract + DTOs out of `Creators` into `Modules\Payments`** (updating the resolver binding, the `Step7PayoutPage` import, and the webhook route home). Flip `payment_processing_enabled` per the feature-flag schedule.
- **Triggered by:** Sprint 10 (payments / money movement).
- **Owner:** Sprint 10.
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 4 Chunk 2, 2026-06-02.

---

## Real in-app notification subsystem (D-c3-1 deferral)

- **Where:** there is no notifications surface anywhere today — no `notifications` table, no channel, no unread badge/inbox, no per-event push. The creator-facing signals that exist are the four dashboard status banners on [`apps/main/src/modules/creators/pages/CreatorDashboardPage.vue`](../apps/main/src/modules/creators/pages/CreatorDashboardPage.vue) (pending / approved / rejected / incomplete) plus the two lifecycle emails ([`CreatorApprovedMail`](../apps/api/app/Modules/Creators/Mail/CreatorApprovedMail.php) + [`CreatorRejectedMail`](../apps/api/app/Modules/Creators/Mail/CreatorRejectedMail.php)).
- **What we accepted in Sprint 4 Chunk 3 (D-c3-1):** `20-PHASE-1-SPEC.md:186` reads the approval/rejection outcome as "in-app + email." We satisfied the "in-app" half with the **existing** rejected dashboard banner — Chunk 3 (Cluster 5) just wired `rejection_reason` through to the creator-facing `/creators/me` resource so the banner can render the reason, and (Cluster 6) added the "Update & resubmit" affordance on that same banner. This is a **deliberate divergence** from a literal reading of "in-app notification": there is no notification record, no read/unread state, and no notification for any event other than the application outcome the creator sees when they next open the dashboard. The email half is the active push (deferred to the log mailer — see the email-posture note in [`services.md`](services.md)).
- **Risk:** low for Phase 1. The creator learns their outcome via email (push) and sees it reflected on the dashboard (pull). The gap is that there is no general-purpose notification primitive: future events (a brand message, a campaign invite, an agency action) have nowhere to land in-app, and the creator has no notification history. Building one ad-hoc per event would fragment the surface.
- **Mitigation today:** none beyond the banner + email. The audit log records the lifecycle transitions for compliance, but it is admin-only and is not a user-facing notification feed.
- **Resolution:** when a real notification subsystem is needed, design it as a first-class primitive — a `notifications` table (polymorphic subject + actor + read_at + type), a backend dispatch seam that the approve/reject/verify actions (and future emitters) write to, a SPA inbox/badge surface, and the i18n + architecture-test parity the other surfaces carry. Migrate the dashboard banner to read from it rather than from `application_status` directly.
- **Triggered by:** the first product requirement for an in-app notification beyond the application-outcome banner (e.g. brand messaging, campaign invites), OR a deliberate notifications-subsystem chunk.
- **Owner:** open (post-Phase-1 / notifications chunk).
- **Status:** in-progress (S11.0 — notification subsystem mini-sprint). Chunk 1 (June 6, 2026) built the first-class primitive this resolution called for: the `notifications` table (polymorphic subject + nullable actor + `read_at` + indexable `type`), the `NotificationService` dispatch seam, the per-user `/me/notifications` feed + unread-count + mark-read endpoints, and per-user preferences — see [`03-DATA-MODEL.md`](03-DATA-MODEL.md) §14. **Chunk 2 (June 6, 2026)** wired the approve/reject sites to **emit `creator.approved` / `creator.rejected` notification rows** ([`AdminCreatorController`](../apps/api/app/Modules/Creators/Http/Controllers/Admin/AdminCreatorController.php)) alongside the lifecycle emails — so the durable in-app record now exists. **The `:945` dashboard banner itself is NOT yet repointed:** [`CreatorDashboardPage.vue`](../apps/main/src/modules/creators/pages/CreatorDashboardPage.vue) still reads `application_status` directly (the "fake" persists), because repointing it to read the notification is a **frontend** change deliberately held for Chunk 3 (the SPA notification centers + badge) — Chunk 2 is backend-only. The remaining bucket-c emitters + the banner repoint are tracked in the entry below; full closure is Chunk 3. **Chunk 3a (June 6, 2026)** shipped the first user-facing surface — the shared `NotificationCenter` (dropdown + paginated page) in both shells, the unread badge + steady poll, and the client-side localized renderer — so the creator now has an in-app notification feed + history + read/unread state for the live event types. **Chunk 3b (June 6, 2026)** added the per-user **notification-preferences** read + write — the product's first user self-write surface (`GET`/`PATCH /me/notification-preferences`, sparse store: divergence → row, return-to-default → delete, preserve-current contract intact) — plus a minimal in-app prefs page mounted off the user menu in both shells (in-app channel only; the 8 live-emit types, grouped). **The user-facing-surface portion of the subsystem is now complete.** **Still open** (no longer user-facing-surface): the bucket-c verb-mints (the entry below) and the `:945` banner repoint (deferred — see the deep-link entry). **The `digest` channel exposure is now PARTIALLY CLOSED (Sprint 11, June 6, 2026):** Messaging is the digest channel's first consumer — the daily `messages:send-digest` job consumes it and the prefs page was lifted from a single hardcoded `in_app` channel to a per-type "supported channels" notion (D-10), so the two messaging types now surface BOTH `in_app` + `digest` toggles, co-delivered with the consumer (no dead control). The lift is general: any future type that declares a `digest` consumer gets its toggle the same way. **Still deferred:** the `email` channel exposure — email still rides independently of prefs (no immediate-email centralization seam); messaging deliberately has NO per-message email (D-8 divergence — the digest IS its email path). Surfaced + accepted by Sprint 4 Chunk 3, 2026-06-02.

---

## Notification deep-link-to-subject is deferred (Ch3a row click marks read in place, no navigation)

- **Where:** the notification center — [`NotificationCenter.vue`](../apps/main/src/modules/notifications/components/NotificationCenter.vue). The `NotificationResource` already carries a structured `subject` (`{type, ulid}`, plumbed through Ch1's resource), but the FE does not navigate on it.
- **What we accepted in S11.0 Chunk 3a (June 6, 2026):** clicking a notification row marks it read **in place** (idempotent `PATCH …/{ulid}/read`) and does NOT navigate to the subject. There is no uniform `subject_type → SPA route` map: creator-facing rows point at a `CampaignAssignment` (which has a creator route, `/creator/assignments/:ulid`) but the agency fan-out rows carry a `campaign_ulid` and the agency shell has **no per-assignment detail route** to land on — so a naive deep-link would dead-end half the feed. Shipping read-in-place keeps the surface honest rather than wiring a partial, asymmetric navigation.
- **Risk:** low. The body templates already name the campaign/creator, so the row is self-describing; the user just can't click through to the subject yet.
- **Resolution:** add a uniform `subject_type → route` resolver (per-shell, since the same subject maps to different routes in the agency vs creator shell) once an agency assignment-detail route exists, then make the row (or an explicit control) navigate on click while still marking read.
- **Triggered by:** the first agency-side assignment-detail route, OR a dedicated per-type route-map pass. Naturally adjacent to the `:945` banner repoint (both need the feed-read FE that Ch3a now provides).
- **Owner:** the notification-subsystem workstream (Chunk 3b / a later FE pass).
- **Status:** open (deferred by design). Surfaced + accepted by S11.0 Chunk 3a, 2026-06-06.

---

## Message deletion + moderation deferred — `messages.deleted_at` ships column-only (Sprint 11, D-14)

- **Where:** the Messaging module — [`Message`](../apps/api/app/Modules/Messaging/Models/Message.php) uses `SoftDeletes` and the `messages` table carries a `deleted_at` column (`03-DATA-MODEL.md` §11), but **no endpoint writes it**. There is no delete/redact route on either the agency or creator surface, and no moderation/abuse-report path.
- **What we accepted in Sprint 11 (June 6, 2026):** the soft-delete column ships **present-but-unwritten** (the Sprint-9 review-trail-columns pattern) so the SoftDeletes scope (which already filters deleted rows out of the feed, unread counts, and the digest) is wired and the future delete endpoint needs no migration. A sender cannot retract a message, an agency cannot redact one, and there is no report/flag affordance this sprint.
- **Risk:** low at Phase-1 volumes. Threads are append-only between two known, contracted parties (creator ↔ their agency) — not a public/open surface — so the abuse/moderation surface is small. The gap is purely the absence of correction/retraction, not data loss.
- **Triggered by:** the first product requirement for message retraction, redaction, or moderation (e.g. a creator sends something to the wrong thread, or an agency needs to remove abusive content), OR a trust-and-safety pass.
- **Resolution:** add a delete endpoint (soft-delete, audited) on the owning surface + a moderation/report path; the column + SoftDeletes scope are already in place, so this is purely additive (route + policy + audit verb).
- **Owner:** open (post-Phase-1 / trust-and-safety).
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 11, 2026-06-06.

---

## Admin PII drill-in for encrypted KYC / tax-profile decision data (D-c3-2 deferral, vendor-era)

- **Where:** the admin creator drill-in — [`apps/admin/src/modules/creators/pages/CreatorDetailPage.vue`](../apps/admin/src/modules/creators/pages/CreatorDetailPage.vue) + [`CreatorResource::withAdmin()`](../apps/api/app/Modules/Creators/Http/Resources/CreatorResource.php) (the `admin_attributes` block). The encrypted-at-rest fields live on the KYC verification rows + `creator_tax_profiles` (`decision_data`, `failure_reason`, encrypted tax identifiers per `05-SECURITY-COMPLIANCE.md` §4 / `03-DATA-MODEL.md` §23).
- **What we accepted in Sprint 4 Chunk 3 (D-c3-2):** the admin review pane shows the already-visible profile / social / portfolio fields + the KYC verification **history summary** (`{id, provider, status, started_at, completed_at, expires_at}` — PII stripped, established Sprint 3 Chunk 3) + (Chunk 3, Cluster 4) the manual identity-verify affordance. It does **not** surface the encrypted `decision_data` / `failure_reason` drill-in that `20-PHASE-1-SPEC.md:439–440` anticipates. With manual + mock KYC there is no rich `decision_data` to show — the manual-verify judgment is made against the visible profile fields — so the drill-in has nothing meaningful to render yet. The `CreatorResource` comment already scopes this to "Sprint 4+ when the approval queue ships": Chunk 3 ships the queue (Cluster 3) and defers the PII drill-in to the vendor era.
- **Risk:** low today. The admin can make + audit a manual identity decision without the drill-in (the four fields + the audit trail are load-bearing and present). The gap only bites once a **real** KYC vendor lands and produces structured `decision_data` (document-match scores, liveness results, failure reasons) that a reviewer would want to inspect before overriding or escalating.
- **Mitigation today:** none needed — there is no rich decision data to drill into under manual + mock KYC.
- **Resolution:** ship alongside the real vendor adapter — add a decrypt-on-read, audit-logged admin drill-in for `decision_data` / `failure_reason` (access itself is a compliance-sensitive read and must emit an audit row), gated behind `platform_admin` + surfaced in the detail-page identity section. Pair with the vendor-verify affordance that ships disabled today (D-c3-6).
- **Triggered by:** the real KYC vendor adapter landing (the same trigger that activates the disabled "Request vendor verification" affordance).
- **Owner:** vendor-KYC chunk (Sprint 4+).
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 4 Chunk 3, 2026-06-02.

---

## Auto-blocks on assignment acceptance (Sprint 5 spec `:197`/`:204` acceptance criterion — deferred to Sprint 8)

- **Where:** the spec's Sprint 5 line items include "Auto-blocks created when creator accepts an assignment (linked to assignment_id)" ([`docs/20-PHASE-1-SPEC.md:197`](20-PHASE-1-SPEC.md)) and the matching acceptance criterion "Auto-blocks happen on assignment acceptance" ([`docs/20-PHASE-1-SPEC.md:204`](20-PHASE-1-SPEC.md)). The schema is ready: [`creator_availability_blocks.assignment_id`](../apps/api/database/migrations/2026_05_14_100003_create_creator_availability_blocks_table.php) (nullable, FK deferred until the target table exists) + the [`Kind::AssignmentAuto`](../apps/api/app/Modules/Creators/Enums/Kind.php) case (reserved, NOT creator-settable).
- **What we accepted in Sprint 5 Chunk A (2026-06-03):** the auto-block-on-acceptance behaviour is **forward-blocked** and explicitly deferred to **Sprint 8**. `campaign_assignments` is `NOT FOUND` (Sprint 5 read-only inventory B3) — there is no assignment entity and no acceptance event to fire the auto-block from. Chunk A ships everything buildable on today's schema (manual CRUD + the weekly-recurrence engine + conflict-detection + the agency read-view) and names this criterion as deferred rather than silently dropping it. `Kind::AssignmentAuto` is reserved system-side now (a creator cannot manually mint an "assignment auto" block — D-a2) so the kind is ready the moment the emitter exists.
- **Risk:** low. No creator-facing capability is missing in Phase-1 availability terms — creators still block time manually. The gap is purely the _automatic_ block on acceptance, which has no trigger to attach to yet.
- **Resolution:** in Sprint 8, when `campaign_assignments` + an acceptance event exist, add the FK constraint on `assignment_id`, and emit an `assignment_auto` hard block (linked via `assignment_id`) from the acceptance handler. The conflict-detection service built in Chunk A already treats hard blocks (including future auto-blocks) as conflicts, so no detection rework is needed.
- **Triggered by:** Sprint 8 (`campaign_assignments` + the assignment-acceptance flow).
- **Owner:** Sprint 8 assignments workstream.
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 5 Chunk A, 2026-06-03 ([review](reviews/sprint-5-chunk-a-review.md)).

---

## Conflict-warning modal trigger (Sprint 5 spec `:202` — detection ships now, trigger deferred to Sprint 8)

- **Where:** spec line "Conflict warnings: agency tries to invite creator during a hard block → warning modal" ([`docs/20-PHASE-1-SPEC.md:202`](20-PHASE-1-SPEC.md)). The detection half ships in Sprint 5 Chunk A as a standalone, unit-tested service: [`AvailabilityConflictService`](../apps/api/app/Modules/Creators/Services/Availability/AvailabilityConflictService.php) (given a creator + a date range, does any HARD block — one-off or expanded-recurring — overlap?).
- **What we accepted in Sprint 5 Chunk A (2026-06-03):** the **detection logic** is complete and tested now (D-a5). The **modal trigger** — the agency invite-to-assignment surface that would call the service and render the warning — is deferred to **Sprint 8** because that surface does not exist (inventory B7: roster is list-only, no agency-side invite-to-assignment flow until the assignments work). Building detection standalone now means Sprint 8 only wires the trigger; the overlap logic, the hard-vs-soft distinction, and the single-expansion-source guarantee are already proven.
- **Risk:** low. Nothing regresses — there is no invite flow to warn within yet. The service is dead-code-adjacent until Sprint 8 wires it, but it is fully covered so it cannot rot silently.
- **Resolution:** in Sprint 8, call `AvailabilityConflictService::detect()` from the agency invite/assignment surface and render the warning modal on `hasConflict === true` (the result already carries the overlapping hard occurrences for display).
- **Triggered by:** Sprint 8 (the agency invite-to-assignment surface).
- **Owner:** Sprint 8 assignments workstream.
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 5 Chunk A, 2026-06-03 ([review](reviews/sprint-5-chunk-a-review.md)).

---

## Availability recurrence: spec-vs-data-model contradiction (resolved by keeping weekly; ceiling = weekly)

- **Where:** the Sprint 5 spec lists "Recurring blocks (basic — once per week)" as in-scope ([`docs/20-PHASE-1-SPEC.md:199`](20-PHASE-1-SPEC.md)), while the `creator_availability_blocks` data-model marks `is_recurring` + `recurrence_rule` as **P2 (column from P1)** ([`docs/03-DATA-MODEL.md:288-289`](03-DATA-MODEL.md)). Those two readings contradict: one says build recurrence in Phase 1, the other says the columns are Phase-2 activation.
- **How Sprint 5 Chunk A resolved it (2026-06-03):** **kept** weekly recurrence in scope, per the weekly-recurring market signal (creators predominantly have weekly-recurring availability; biweekly "every other week" is common too — see the INTERVAL decision below). Built a server-side expansion engine ([`AvailabilityExpansionService`](../apps/api/app/Modules/Creators/Services/Availability/AvailabilityExpansionService.php)) on [`rlanvin/php-rrule`](../apps/api/composer.json) with a hard **weekly ceiling** enforced at validation ([`WeeklyRecurrenceRule`](../apps/api/app/Modules/Creators/Rules/WeeklyRecurrenceRule.php)): `FREQ=WEEKLY` + optional `INTERVAL` (every N weeks) + optional `BYDAY` (plain weekday codes) + optional `UNTIL`. Everything else — daily/monthly/yearly, `BYMONTHDAY`, `BYMONTH`, `BYSETPOS`, `COUNT`, numeric-prefixed `BYDAY` (`2MO`), embedded `DTSTART` — is rejected. The library can parse full RFC 5545 RRULE; _we_ only accept/emit weekly.
- **Risk:** low. The ceiling is enforced at validation (a `FREQ=DAILY` cannot reach storage or expansion — break-revert tested), so the P2 columns now carry only weekly rules. Lifting the ceiling later (daily/monthly/custom) is additive: widen `WeeklyRecurrenceRule`'s allowlist + the validation, no schema change (`recurrence_rule` already stores any RRULE string).
- **Resolution:** none required for Phase 1 — the contradiction is resolved in favour of the spec's in-scope reading, bounded to weekly. If a future product need wants daily/monthly/custom recurrence, widen the rule allowlist; the engine + storage already support arbitrary RRULE.
- **Triggered by:** a product requirement for non-weekly recurrence (no current trigger).
- **Owner:** Sprint 5 Chunk A (resolved); future-recurrence work unowned.
- **Status:** resolved (documented). Recorded by Sprint 5 Chunk A, 2026-06-03 ([review](reviews/sprint-5-chunk-a-review.md)).

---

## External calendar sync for availability blocks (`external_calendar_id` / `external_event_id`) — still P2

- **Where:** [`creator_availability_blocks.external_calendar_id` / `external_event_id`](../apps/api/database/migrations/2026_05_14_100003_create_creator_availability_blocks_table.php), marked **P2 (column from P1)** in [`docs/03-DATA-MODEL.md:290-291`](03-DATA-MODEL.md) ("If synced from Google Calendar").
- **What we accepted in Sprint 5 Chunk A (2026-06-03):** untouched — Google Calendar (and similar) two-way sync remains a P2 feature. Chunk A neither reads, writes, nor validates these columns; availability blocks are created/edited entirely in-app. The columns stay nullable + dormant, exactly as shipped in Sprint 3 Chunk 1.
- **Risk:** none today. The columns are inert.
- **Resolution:** a dedicated P2 external-calendar-sync chunk (OAuth into the provider, a sync job, conflict reconciliation between synced events and in-app blocks, and the `external_*` columns as the idempotency key).
- **Triggered by:** the P2 external-calendar-sync feature being scheduled.
- **Owner:** P2 / unscheduled.
- **Status:** open (P2, untouched). Re-confirmed by Sprint 5 Chunk A, 2026-06-03.

---

## Availability calendar WEEK view deferred to a follow-on chunk (month view shipped)

- **Where:** the creator availability calendar UI. Month view ships in Sprint 5 Chunk B: [`AvailabilityCalendar.vue`](../apps/main/src/modules/creators/availability/components/AvailabilityCalendar.vue) over the shared [`CMonthGrid`](../packages/ui/src/components/CMonthGrid.vue) primitive. There is **no week view**.
- **What we accepted in Sprint 5 Chunk B (2026-06-03):** D-b1 phased the calendar deliberately. **Effort read (inventory B2):** the **6×7 month grid is tractable hand-rolled work** — a flat calendar matrix with day-level entries, no intra-day geometry. The **week view is a different order of complexity**: it needs timed-lane layout + **overlap-packing math** (computing how many concurrent blocks share a time slot and how to lay them out side-by-side without collision). That overlap geometry is disproportionately heavy relative to the rest of the calendar and deserves its own build + eyes-on pass rather than being rushed into this chunk. The month view is a complete, useful product on its own (it shows every block as a day-level bar, multi-day blocks span their covered days); the week view is a power-user zoom.
- **Risk:** low. Month view covers the core need — a creator can see, create, edit, and delete blocks across the month, with recurrence. The week view is an enhancement, not a gap in the core flow. No data model or API work is deferred (the backend already returns the occurrence shape a week view would consume).
- **Honest-deviation guard held:** the month-grid rendering was kept strictly day-level — multi-day blocks paint each covered day (end-exclusive at midnight), never intra-day lanes. The moment all-day-vs-timed rendering would have pulled in week-view-grade overlap math, that was the deferred view leaking in; it was kept out.
- **Resolution:** a focused follow-on chunk builds the week view — the timed-lane layout + overlap-packing algorithm (and, if a headless layout helper is wanted purely for the packing geometry, that dependency decision belongs to _that_ chunk, not this one — D-b2). It can reuse this chunk's `availability.api.ts`, tz helpers (`datetime.ts`), recurrence helpers (`recurrence.ts`), and the create/edit dialog as-is.
- **Triggered by:** the follow-on week-view chunk being scheduled.
- **Owner:** Sprint 5 week-view follow-on / unscheduled.
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 5 Chunk B, 2026-06-03 ([review](reviews/sprint-5-chunk-b-review.md)).

---

## Availability block-not-found 404 is Laravel's default `{message}`, not the canonical error envelope

- **Where:** [`CreatorAvailabilityController::resolveBlock()`](../apps/api/app/Modules/Creators/Http/Controllers/CreatorAvailabilityController.php) — `firstOrFail()` on `update`/`destroy` of a non-existent (or non-owned) block ULID. `ModelNotFoundException` → Laravel's stock `{ "message": "..." }` 404, **not** the `{ errors: [{ code, detail, source }] }` envelope the SPA's `ApiError`/`extractFieldErrors` parse. The SPA renders it as a generic unknown-error.
- **What we accepted in Sprint 5 Chunk B (2026-06-03):** flagged but **not fixed** — out of scope for a calendar UI chunk. It is an **edge case** (the block was deleted in another tab between load and the edit/delete call) and the structural owner-only 404 it produces is correct behaviour; only the envelope shape is off. The SPA already shows a sane generic error for it.
- **Risk:** low. Cosmetic at the error-copy level on a rare race; no security or data issue (the 404 itself is the correct owner-only guard, Chunk A).
- **Why not fixed here:** the right fix is an **API-wide `ModelNotFoundException` → canonical-envelope renderer** (in the global exception handler), so every `firstOrFail()` across the monolith emits the standard envelope — not a calendar-local catch that would diverge from the platform pattern. That is a backend cross-cutting concern, not a Chunk-B (frontend) deliverable.
- **Resolution:** register a `ModelNotFoundException` handler in the API exception renderer that emits `{ errors: [{ status: '404', code: '<resource>.not_found', detail }] }`, then drop any per-controller workarounds.
- **Triggered by:** the next API error-envelope hardening pass, or the first user-facing report of a confusing delete-in-another-tab error.
- **Owner:** backend platform / unowned.
- **Status:** open (accepted — cosmetic edge case). Surfaced by Sprint 5 Chunk B, 2026-06-03 ([review](reviews/sprint-5-chunk-b-review.md)).

---

## Agency availability read endpoint — consumer loop CLOSED (Sprint 5 Chunk A → Sprint 6 Chunk 2a)

- **Where:** [`AgencyCreatorAvailabilityController`](../apps/api/app/Modules/Agencies/Http/Controllers/AgencyCreatorAvailabilityController.php) + [`AgencyAvailabilityResource`](../apps/api/app/Modules/Agencies/Http/Resources/AgencyAvailabilityResource.php) (`GET /agencies/{agency}/creators/{creator}/availability`). Built standalone in Sprint 5 Chunk A (D-a6) **ahead of any SPA consumer** — the Chunk-A review noted "Sprint 6's creator-detail page will consume it."
- **What closed in Sprint 6 Chunk 2a (June 3, 2026):** the per-creator detail view (D-2a-9) now consumes the endpoint via a **read-only** agency calendar — [`AgencyAvailabilityCalendar.vue`](../apps/main/src/modules/roster/components/AgencyAvailabilityCalendar.vue) reusing the `CMonthGrid` primitive + the pure `datetime.ts` bucketing helpers (NOT the creator-coupled `AvailabilityCalendar.vue`, which carries the creator-self API + edit dialog), behind a new agency-scoped wrapper [`agencyAvailability.api.ts`](../apps/main/src/modules/roster/api/agencyAvailability.api.ts). The Sprint-5 deferral's loop is closed: the endpoint built-ahead-of-consumer now has its consumer.
- **The `reason` omission, kept type-clean WITHOUT a "reason-optional" change (divergence 1):** the kickoff floated loosening `AvailabilityOccurrenceAttributes.reason` to optional so the agency path (which omits `reason`) would type-check. **Rejected in favour of a dedicated FE type** — [`AgencyAvailabilityOccurrenceAttributes`](../packages/api-client/src/types/agency.ts) where `reason` is structurally **absent** (not optional). This **mirrors the backend's existing dedicated `AgencyAvailabilityResource` discipline** (separate shape so `reason` cannot leak through a shared type) rather than weakening the creator-self path's `reason` guarantee. The creator-self `AvailabilityOccurrenceAttributes` is untouched — its `reason` stays non-optional.
- **Risk:** none — this is a closure note, not an accepted gap. Recorded so the cross-sprint handoff (build-ahead-of-consumer → consumer) is auditable.
- **Status:** **CLOSED** — Sprint 6 Chunk 2a, 2026-06-03 ([review](reviews/sprint-6-chunk-2a-review.md)).

---

## Creator-side connection-requests: no pending-count badge on the nav (deferred nicety)

- **Where:** the creator surface nav/topbar. The Sprint 6.6c inbox ([`CreatorDashboardPage.vue`](../apps/main/src/modules/creators/pages/CreatorDashboardPage.vue) approved branch) renders incoming agency requests inline, but there is **no count badge** anywhere (e.g. a `<v-badge>` on a nav item showing "3 pending").
- **What we accepted in Sprint 6.6c (2026-06-03, D-d):** deferred deliberately. There is **no reusable creator-side badge primitive** (no `CStatusBadge`/creator-bell to hang it on — it would be hand-rolled), and a count badge would introduce the **first always-on creator-side fetch** (the requests would have to be counted on every navigation, not just on the dashboard landing). The requests are already visible on the dashboard — the creator's natural landing — so the "know without hunting" value is marginal at v1.
- **Risk:** none. The inbox is fully functional; the badge is purely an at-a-glance affordance.
- **Resolution:** when a creator-side nav/notification surface exists (or the creator surface grows past its deliberately-thin 2 items), add a `<v-badge>` + a lightweight count source (a `?count_only=1` on the list endpoint, or reuse of the list call). Pairs naturally with the creator-side connections page below.
- **Triggered by:** the creator surface gaining a notification/nav affordance, or product wanting the at-a-glance pending count.
- **Owner:** future creator-surface chunk / unscheduled.
- **Status:** open (deferred nicety). Surfaced + accepted by Sprint 6.6c, 2026-06-03 ([review](reviews/sprint-6-6c-review.md)).

---

## Creator-side connections/roster page (post-accept has no click-through destination)

- **Where:** the creator surface. After a creator **accepts** a request in the Sprint 6.6c inbox, the relation becomes `roster` — but there is **no creator-side page that lists the agencies they're connected with**. The accept UX is "the row disappears + a toast naming the agency" ([`CreatorDashboardPage.vue`](../apps/main/src/modules/creators/pages/CreatorDashboardPage.vue), D-d6), with **no click-through** to a connections list because no such destination exists.
- **What we accepted in Sprint 6.6c (2026-06-03, D-d6):** the creator surface is deliberately thin (dashboard + availability only). A post-accept click-through would have no honest destination, so "row disappears + toast" is the complete, honest v1. Building a connections page was explicitly out of scope for this chunk.
- **Risk:** low. The accept succeeds and is persisted (the agency sees the creator on its roster); the creator simply has no in-app view of _their_ side of the relationship yet. The data already exists (the `roster` relations are queryable creator-side, the same way the inbox queries `pending_request`).
- **Resolution:** a future creator-surface chunk adds a connections/roster list (the creator's `roster` relations, agency name + connected-since), at which point the 6.6c accept toast can gain a "View connections" click-through and the pending-count badge above gets its home.
- **Triggered by:** the creator-side connections page being scheduled.
- **Owner:** future creator-surface chunk / unscheduled.
- **Status:** open (deferred — future surface). Surfaced + accepted by Sprint 6.6c, 2026-06-03 ([review](reviews/sprint-6-6c-review.md)).

---

## Brand-scoped blacklist is recorded-now, enforced-at-campaign-matching-later (Sprint 8)

- **Where:** [`brand_creator_blacklists`](../apps/api/database/migrations/2026_06_04_100000_create_brand_creator_blacklists_table.php) + [`CreatorBlacklistController`](../apps/api/app/Modules/Agencies/Http/Controllers/CreatorBlacklistController.php) (the brand-scoped write path, D-2/A3).
- **What we accepted in Sprint 7 (2026-06-04, B1):** Sprint 7 ships the **full brand-scoped write surface** — the table, model (audited, soft-deleted), the blacklist/un-blacklist endpoints, and the dialog's brand picker. But a brand-scoped blacklist **does NOT yet bite on any read surface**:
  - **Discovery is agency-level (no brand context)** — the discovery exclusion (B1) is deliberately scoped to **agency-wide hard** blacklists on the relation only; a brand-scoped row never affects whether a creator appears in an agency's discovery. Confirmed by `BlacklistEnforcementTest` ("a brand-scoped blacklist does NOT affect discovery").
  - **The KPI counts are agency-level** — brand-scoped rows never touch the roster/pending counts (B3, same test file).
  - The brand-scoped blacklist's **only effect today is "recorded"** (an audited row, surfaced nowhere as a filter). Its **matching effect bites at campaign-matching time**, which does not exist until Sprint 8.
- **Why deferred:** there is **no brand-level campaign matching yet** to enforce against. Building a brand-scoped exclusion read path now would have no consumer (and would tempt building Sprint 8's matching early — explicitly out of scope per the kickoff). The table + write path ship now so the data + audit trail accrue from day one; the enforcement lands when brand-level matching exists.
- **Risk:** low-to-moderate. The data is captured correctly and isolated (cross-agency via `brands.agency_id`); the gap is purely "recorded but not yet enforced." If Sprint 8 ships campaign matching without wiring the brand-scoped exclusion, a brand-scoped blacklist would be silently inert — the matching chunk MUST consume `brand_creator_blacklists` (hard = exclude from that brand's campaign matches; soft = warn).
- **Resolution:** Sprint 8 (brand-level campaign matching) consumes `brand_creator_blacklists` at match time — `blacklist_type='hard'` excludes the creator from that brand's matchable pool, `soft` surfaces a warning. The agency→brand derivation is `brands.agency_id` (no `agency_id` on the blacklist table by design — D-2).
- **Triggered by:** Sprint 8 brand-level campaign matching.
- **Owner:** Sprint 8 (campaign matching).
- **Status:** ✅ **RESOLVED — Sprint 8 Chunk 2 (2026-06-05, [review](reviews/sprint-8-chunk-2-review.md)).** The agency invite create-path (`POST agencies/{agency}/campaigns/{campaign}/assignments`) now runs the two-tier gate's **hard-blacklist predicate** ([`AssignmentInviteGate::isHardBlacklisted`](../apps/api/app/Modules/Campaigns/Services/AssignmentInviteGate.php)), which composes BOTH scopes — agency-wide hard on `agency_creator_relations` **and** a hard `brand_creator_blacklists` row for `(campaign.brand_id, creator_id)`. A hard brand-scoped row for THIS campaign's brand now returns `422 assignment.blacklisted`; a row for a DIFFERENT brand does not block (per-brand scope, `brands.agency_id` derivation). Pinned by `CampaignAssignmentInviteTest` (the deferred-promise break-revert: dropping the brand predicate makes the invite wrongly succeed). Soft (either scope) does not block.

---

## Pool-side "Add creators" is FE-only (no server exclusion, no batch add, no server-side picker search)

- **Where:** the pool detail page picker [`AddCreatorsToPoolDialog.vue`](../apps/main/src/modules/pools/components/AddCreatorsToPoolDialog.vue), wired into [`PoolDetailPage.vue`](../apps/main/src/modules/pools/pages/PoolDetailPage.vue). It reuses the existing idempotent, relation-gated `store` (`TalentPoolMembershipController::store`) via `talentPoolsApi.addCreator`, sourced from the roster (`rosterApi.list`), with **zero backend changes**.
- **What we accepted in the pool-add chunk (2026-06-04, D-1..D-5):** the discoverability gap (the pool page could list/remove members but had no add entry point) was closed **frontend-only** by taking the small version of every call. Three server-side enhancements were deliberately deferred:
  1. **Per-pool `is_member` roster annotation (server-side exact exclusion).** Today current-member exclusion is **client-side and page-local** (D-3): the picker fetches the pool's members (`talentPoolsApi.members`, paginated at 25) and subtracts them from the roster in the FE. On a large pool (>25 members) the exclusion is **partial** — an already-member creator beyond the first members page may still be offered. Re-adding them hits the idempotent `firstOrCreate` `store`, so it is a **harmless no-op** (no duplicate, no error), making the partial filter only ever _cosmetic_.
  2. **A batch add endpoint.** Multi-add **loops the single `store`** (D-4) — N requests for N selected creators. No batch route exists; one would be net-new backend (out of scope).
  3. **Server-side picker search (`?q=` FTS).** Search is **client-side** over a single wide roster page (D-5, `per_page: 100`). The server `?q=` full-text filter is fully plumbed through `rosterApi.list` but unused here; creators beyond the fetched page are not searchable.
- **Risk:** low. The add path is correct-by-construction (every roster creator has an `AgencyCreatorRelation`, so the `requireRosterRelation()` gate can never reject a roster-sourced add) and idempotency makes the partial exclusion safe. The gaps are cosmetic / scale-of-volume, not correctness.
- **Triggered by:**
  1. **Annotation** — the client-side partial exclusion on large pools becomes **visibly confusing** (already-members repeatedly shown). Promote to a pool-aware `is_member` flag on the roster query for exact, page-independent exclusion.
  2. **Batch add** — agencies routinely add **many** creators at once and the per-creator request loop is slow/janky. Promote to a single batch-add endpoint.
  3. **Server-side search** — rosters grow large enough that **client-local search misses creators beyond the fetched page**. Promote by threading the existing `rosterApi.list` `?q=` FTS into the picker.
- **Resolution:** the respective promote-trigger chunk owns each enhancement; until then the FE-only version is the complete, honest v1.
- **Owner:** future talent-pools workstream / unscheduled.
- **Status:** open (deferred by design — FE-only v1). Surfaced + accepted by the pool-add chunk, 2026-06-04 ([review](reviews/pool-add-creators-review.md)).

---

## Blacklist visibility in talent pools (a blacklisted creator could sit in a staffing pool with no indication)

- **Where:** the pool member list [`PoolDetailPage.vue`](../apps/main/src/modules/pools/pages/PoolDetailPage.vue) + the add-creators picker [`AddCreatorsToPoolDialog.vue`](../apps/main/src/modules/pools/components/AddCreatorsToPoolDialog.vue); the member resource [`TalentPoolMemberResource`](../apps/api/app/Modules/TalentPools/Http/Resources/TalentPoolMemberResource.php) + its query in [`TalentPoolMembershipController::index`](../apps/api/app/Modules/TalentPools/Http/Controllers/TalentPoolMembershipController.php).
- **The footgun (surfaced by the blacklist-in-pools read-pass inventory):** the pool member list rendered creators with **no blacklist indication**, and the picker let you add a blacklisted creator with no warning — so a blacklisted creator could be staffed onto a pool silently. Engagement enforcement still bites at the connection-request layer (a hard-blacklisted creator can't be sent a request), but the **pool surface gave no visibility** where you'd actually act on it.
- **✅ RESOLVED — blacklist-in-pools chunk (2026-06-05, [review](reviews/blacklist-in-pools-review.md)). Decision: WARN, don't remove.** A blacklisted creator **stays** a pool member (no silent removal, no hard block — enforcement stays at the connection-request layer); the blacklist is made **visible**:
  - **Member-list badge** (the scoped backend extension): `TalentPoolMemberResource` gained `is_blacklisted` + `blacklist_type` (status + hard/soft, **NOT the reason** — 2a parity), fed by two `addSelect` subqueries on `agency_creator_relations` **scoped to `agency_id = pool.agency_id`** (D-4 — the per-agency privacy invariant: agency A's blacklist is invisible in agency B's pool, pinned by `TalentPoolMembershipTest`).
  - **Picker per-row flag + hard-only confirm-on-add** (pure FE): every picker row shows the blacklist flag (hard + soft) before selecting; `addSelected` fires a confirm **only for HARD**-blacklisted creators (soft shows the flag but no confirm — friction only where the mistake is costly).
  - **Shared `BlacklistBadge`** ([`packages/ui`](../packages/ui/src/components/BlacklistBadge.vue)) was extracted (the 4th use — roster list + 2a detail migrated behavior-preservingly, + pool member list + picker rows) — i18n-free, hard=`error`/soft=`warning` tonal map.
- **Out of scope (logged):** silent removal / hard block of blacklisted pool members (the decision is warn-don't-remove); a "remove all blacklisted from this pool" bulk action (a future nicety — log if it comes up); the brand-scoped blacklist's effect on pools (brand-scoped is recorded-now / enforced-at-Sprint-8 and never touches the relation flag, so a brand-scoped-only blacklist does NOT set `is_blacklisted` → no pool badge, consistent — revisit if a reviewer wants brand-scoped to surface in the agency pool).
- **Owner:** resolved (blacklist-in-pools chunk).

---

## Pre-existing Larastan red in `AgencyCreatorRosterTest.php` (`collect()` template-type resolution)

- **Where:** [`tests/Feature/Modules/Agencies/AgencyCreatorRosterTest.php`](../apps/api/tests/Feature/Modules/Agencies/AgencyCreatorRosterTest.php), the `exposes blacklist_type (hard/soft/null)…` test (the single `collect(...)` call near the end of the file).
- **What it was:** `composer stan` (Larastan, level 8) reported **2 errors** on the one line — `Unable to resolve the template type TKey in call to function collect` + `… TValue …` (identifier `argument.templateType`). The test passed `collect($response->json('data'))` a `mixed` (`TestResponse::json()` returns `mixed`), so Larastan couldn't infer `collect()`'s `TKey`/`TValue`. Backend CI runs Larastan **before** Pest, so this gated the whole backend job (Pest never ran) — the working-tree/CI red on `1e26f39` (and surfaced again on the blacklist-in-pools push) was **this**, not the feature chunks. Pre-existing, untouched by the recent chunks.
- **✅ RESOLVED — 2026-06-05, commit `774168d`.** Cast the `mixed` to `array` — `collect((array) $response->json('data'))` — mirroring the `(array)` idiom the membership tests already use, so `collect()` resolves concrete template types. Verified: full `composer stan` is **0 errors** (526 files) and CI on `774168d` is green (all four jobs). No production code touched — a one-line test-only fix.
- **Note:** the original intent was to _log_ this as open red with a "tidy whenever something next touches the file" trigger; by the time the housekeeping pass ran it had already been fixed in the CI-unblock commit above, so it is recorded here as **resolved** rather than open. The unrelated `block_type` column on `creator_availability_blocks` (data-model §6/availability) is a legitimate as-built name, not part of this red.

---

## Assignment board is event-emitting but listener-less (the board sprint is purely additive)

- **Where:** the state machine [`CampaignAssignmentStateMachine`](../apps/api/app/Modules/Campaigns/Services/CampaignAssignmentStateMachine.php) dispatches `AssignmentTransitioned` (implementing [`AssignmentEventContract`](../apps/api/app/Modules/Campaigns/Events/AssignmentEventContract.php)) on **every** legal transition, carrying `{from, to}`, the board-key `eventKey()` (an [`AuditAction`](../apps/api/app/Modules/Audit/Enums/AuditAction.php)), and `triggeredByUserId`. There is **no listener** registered for it anywhere.
- **What we accepted in Sprint 8 Chunk 1 (2026-06-05, D-9):** the machine **double-writes** — it logs to `audit_logs` directly **AND** dispatches a Laravel domain event — but ships **no consumer**. The event is the **board's future vocabulary, declared early**: the audit-verb catalogue and the event-key catalogue were deliberately aligned (D-9), so the board sprint can subscribe a listener without the machine changing at all. Three verbs intentionally differ from their landing-state because they match the **board event-key catalogue** ([`10-BOARD-AUTOMATION.md`](10-BOARD-AUTOMATION.md)) not the status enum: `assignment.draft_approved` (→`approved`), `assignment.posted_by_creator` (→`posted`), `assignment.payment_funded` (→`payment_held`).
- **Risk:** very low. A dispatched event with no listener is a no-op; nothing depends on it yet. The only cost is that the event class set must stay in step with the verb catalogue (pinned by the state-machine tests + `AuditActionEnumTest`).
- **Triggered by:** the board-automation sprint — it registers the listener that turns these events into card movements.
- **Resolution:** the board sprint owns the listener; the emitter + vocabulary are already in place (purely additive).
- **Owner:** future board-automation workstream.
- **Status:** open (deferred by design — emitter shipped, consumer deferred). Surfaced + accepted by Sprint 8 Chunk 1, 2026-06-05 ([review](reviews/sprint-8-chunk-1-review.md)).

---

## Counter-offer is single-shot, not a negotiation loop

- **Where:** [`CampaignAssignmentStateMachine::counter()`](../apps/api/app/Modules/Campaigns/Services/CampaignAssignmentStateMachine.php) (`invited → countered`) + the `countered_fee_minor_units`/`countered_fee_currency` columns on `campaign_assignments` ([`03-DATA-MODEL.md §7`](03-DATA-MODEL.md)).
- **What we accepted in Sprint 8 Chunk 1 (2026-06-05, D-7):** `counter()` records **one** creator counter-offer in the net-new `countered_fee_*` columns (preserving the agency's original `agreed_fee_*` so the delta is inspectable). There is **no multi-round back-and-forth** — `countered` is a single landing state from which the next legal move is accept/decline; the machine has no `countered → countered` re-counter edge and no per-round history table.
- **Risk:** low. The single-counter model captures the common case (one number comes back); a richer negotiation is a Phase-2+ concern. The columns + the `assignment.countered` board verb are in place, so promoting to a loop is additive.
- **Triggered by:** product demand for true multi-round negotiation (re-counter / counter-the-counter), or a negotiation-history requirement.
- **Resolution:** add a `countered → countered` edge (or a `assignment_fee_offers` history table) when the loop is needed; until then single-shot is the honest v1.
- **Owner:** future campaigns/negotiation workstream.
- **Status:** open (deferred by design — single counter, no loop). Surfaced + accepted by Sprint 8 Chunk 1, 2026-06-05 ([review](reviews/sprint-8-chunk-1-review.md)).

---

## Vendor-gated assignment transitions are built + guarded but unreachable (social verification + escrow parked)

- **Where:** [`CampaignAssignmentStateMachine`](../apps/api/app/Modules/Campaigns/Services/CampaignAssignmentStateMachine.php) — the `verifyLive()` (`posted → live_verified`), `holdPayment()` (`live_verified → payment_held`), and `releasePayment()` (`payment_held → payment_released`) transitions, each fronted by an `assertVendorAvailable()` gate that throws [`AssignmentTransitionGatedException`](../apps/api/app/Modules/Campaigns/Exceptions/AssignmentTransitionGatedException.php). `accepted → contracted` is separately gated on the `ContractSigningEnabled` Pennant flag.
- **What we accepted in Sprint 8 Chunk 1 (2026-06-05, D-6):** these transitions have full source-guards + audit + event wiring, but the vendor gate **refuses every call** — social verification is parked (the social adapter is not integrated) and escrow funding/payout is Sprint 10. So `live_verified`, `payment_held`, and `payment_released` are **states no manual path can reach** this chunk; the contract step is reachable only when the `ContractSigningEnabled` mock flag is on. This is verified by the state-machine tests (the gated transitions throw `AssignmentTransitionGatedException`; no legal path lands on the gated states with the gate closed).
- **Risk:** low and fail-closed — the gate is a hard refusal, not a silent skip, so a premature call surfaces as a typed error rather than a half-finished state. The cost is that the post→verify→pay tail of the lifecycle is inert until its vendors land.
- **Triggered by:** (1) the social-integration chunk wires real post verification → flip the `verifyLive` gate open; (2) Sprint 10 escrow wires funding/payout → flip the `holdPayment`/`releasePayment` gates open; (3) contract e-sign goes live → default `ContractSigningEnabled` on.
- **Resolution:** each vendor chunk owns flipping its own gate; the transitions + guards + board verbs are already in place (additive).
- **Owner:** future social-integration + Sprint-10 payments workstreams.
- **Status:** open (deferred by design — gated unreachable). Surfaced + accepted by Sprint 8 Chunk 1, 2026-06-05 ([review](reviews/sprint-8-chunk-1-review.md)).

---

## S10 payment-release gate must consume `isPaymentEligible()`, not the literal `live_verified`

- **Where:** [`AssignmentStatus::isPaymentEligible()`](../apps/api/app/Modules/Campaigns/Enums/AssignmentStatus.php) — returns true for **both** `live_verified` and `manually_verified`. Added by the verification-resolution chunk so the agency's manual override of a failed auto-verification (`manually_verified`) is payment-eligible alongside a real auto-verification.
- **What we accepted (verification-resolution chunk, D-3):** `manually_verified` is a payment-eligible state **today**, but no payment is built this chunk (escrow is Sprint 10, still vendor-gated). The predicate is **proven now** — a tripwire test asserts both `live_verified` and `manually_verified` satisfy `isPaymentEligible()` and `posted` does not — so the contract is locked before the consumer exists. The risk is purely forward: when S10 wires the "Release payment" button + the auto-release listener, it MUST gate on `isPaymentEligible()` (or `holdPayment()`'s source guard must accept both states), NOT on a literal `status === 'live_verified'` check — otherwise a manually-verified assignment dead-ends at payment (the exact failure-relocation this chunk exists to prevent). `holdPayment()`'s source guard currently accepts only `live_verified` (it is vendor-gated + unreachable, so harmless today); S10 must widen it to the payment-eligible set when it flips the escrow gate open.
- **Risk:** low now (no consumer), medium at S10 if missed — a silent dead-end rather than a hard error. Mitigated by the predicate + tripwire being in place and this note.
- **Triggered by:** Sprint 10 escrow wiring the release flow.
- **Resolution:** S10 consumes `isPaymentEligible()` in the release-gate + widens `holdPayment()`'s source set to `{live_verified, manually_verified}`.
- **Owner:** Sprint-10 payments workstream.
- **Status:** open (deferred by design — predicate proven, consumer is S10). Surfaced + accepted by the verification-resolution chunk, 2026-06-05.
- **AMENDED 2026-08-16 (AH-069) — the eligible set is now three, and one of them has no posted content.** `completed_on_approval` joined `isPaymentEligible()`, so the set is `{live_verified, manually_verified, completed_on_approval}`. The forward risk this entry already described is unchanged and now has a second head: see the entry directly below, which S10 must read alongside this one.

---

## A payment-eligible assignment may have **no `campaign_posted_content` row at all** (AH-069 → Sprint 10)

- **Where:** [`AssignmentStatus::CompletedOnApproval`](../apps/api/app/Modules/Campaigns/Enums/AssignmentStatus.php) + `campaign_posted_content`. Reached only on campaigns with `campaigns.creator_posts_content = false`, where the approved draft **is** the delivery.
- **What we accepted (AH-069, Q7 — ruled deliberately, not discovered):** on a hand-off campaign the creator never posts, so no `campaign_posted_content` row is ever created — and the assignment is nevertheless **payment-eligible**, because approval is that campaign type's completion. Every payment-eligible state before this one guaranteed a posted-content row existed; that guarantee is now false, and it is false by design rather than by omission.
- **The concrete trap for S10:** any payment code that reaches for the posted-content record — to read a post URL, a verification result, a posted-at timestamp, or to join `campaign_posted_content` in an eligibility or reporting query — must treat its **absence as normal** for `completed_on_approval`, not as a data error, a null-deref, or a row silently dropped by an inner join. A `->firstOrFail()`, a `->sole()`, or an unqualified join in the release path will each fail in a different and confusing way on a campaign type that is otherwise working perfectly.
- **Risk:** none today (no payment consumer exists); at S10, medium — the failure modes are a hard error on the release path, or worse, an eligible assignment vanishing from a joined payout query without anyone noticing.
- **Triggered by:** Sprint 10 escrow wiring the release flow, the payout queries, or any payments reporting surface.
- **Resolution:** S10 gates on `isPaymentEligible()` (per the entry above) and left-joins / null-guards `campaign_posted_content` throughout the payment path. Where a post URL is genuinely required for a receipt or a report, the hand-off case needs its own branch, not a fallback string.
- **Owner:** Sprint-10 payments workstream.
- **Status:** open (deferred by design). Recorded in full in [`draft-posting-toggle-review.md`](reviews/draft-posting-toggle-review.md) §9.

---

## `campaign_drafts` + `campaign_posted_content` tables deferred to Sprint 9

- **Where:** spec'd at [`03-DATA-MODEL.md §7`](03-DATA-MODEL.md) (`campaign_drafts`, `campaign_posted_content`); **no migration** builds them in Sprint 8 Chunk 1.
- **What we accepted in Sprint 8 Chunk 1 (2026-06-05, D-4):** both tables are deferred. The finding that made this safe: `campaign_assignments` carries **no FK** to either table — they are **children** of the assignment (each points _up_ via `assignment_id`), and `draft_submitted` is only an `AssignmentStatus` enum value. Nothing in Chunk 1 reads or writes a draft or posted-content row, so deferring them is a pure no-op for everything shipped this chunk.
- **Risk:** low. The dependency direction (children → assignment) means the parent table is complete without them; building them later is additive and touches no Chunk-1 code.
- **Triggered by:** the Sprint 9 chunk that builds the draft-submission/review flow (`campaign_drafts`) and posted-content verification (`campaign_posted_content`).
- **Resolution:** Sprint 9 owns both migrations + their models/flows; the `draft_submitted`/`posted` states they hang off already exist in the enum + state machine.
- **Owner:** Sprint 9 (drafts + posted content).
- **Status:** ✅ **CLOSED — built by Sprint 9 Chunk 1, 2026-06-05** ([review](reviews/sprint-9-chunk-1-review.md)). Both tables migrated (`campaign_drafts`, `campaign_posted_content`) with the assignment-CASCADE FKs + their `CampaignDraft`/`CampaignPostedContent` models, factories, enums, the creator-self submission endpoints, and `Sprint9MigrationTest` pinning the full column set. Chunk 1 wires the submission side (drafts submit/resubmit, posted-content) through `posted`/`verification_status=pending`; the review trail + verification job are Chunk 2.

---

## Assignment fee is NOT validated against the campaign budget (Sprint 8 Chunk 2)

- **Where:** [`InviteAssignmentRequest`](../apps/api/app/Modules/Campaigns/Http/Requests/InviteAssignmentRequest.php), [`ReinviteAssignmentRequest`](../apps/api/app/Modules/Campaigns/Http/Requests/ReinviteAssignmentRequest.php), [`CounterAssignmentRequest`](../apps/api/app/Modules/Creators/Http/Requests/CounterAssignmentRequest.php) (the three fee-bearing FormRequests).
- **What we accepted in Sprint 8 Chunk 2 (2026-06-05, D-8):** the `agreed_fee_*` (invite/re-invite) and `countered_fee_*` (creator counter) validation enforces only **shape** — a positive integer in minor units + an ISO-3 currency matching the campaign's `budget_currency` when set. It is deliberately **NOT** constrained against `campaign.budget_minor_units`: neither the per-assignment fee nor the sum of all assignment fees is checked against the campaign budget. Per-assignment-vs-budget (and aggregate-spend-vs-budget) is a **business-tracking** concern, not a per-field validation rule, so it is out of scope this chunk.
- **Risk:** low. Over-committing a campaign's budget is an agency-internal financial concern, not a tenancy/security boundary; the fees are recorded faithfully (in minor units, currency-checked) so a future budget-tracking surface has clean data to aggregate. Nothing silently breaks — an agency can simply invite past the budget today.
- **Resolution:** a future budget-tracking chunk surfaces committed-vs-budget (sum of `agreed_fee_minor_units` across non-terminal assignments vs `campaign.budget_minor_units`), as a soft warning or a hard cap per product call — TBD.
- **Triggered by:** the budget-tracking / campaign-spend workstream (unscheduled).
- **Owner:** Sprint 8+ (campaign finance).
- **Status:** open (deferred by design). Surfaced + accepted by Sprint 8 Chunk 2, 2026-06-05 ([review](reviews/sprint-8-chunk-2-review.md)).

---

## Nullable `campaign.budget_currency` weakens the assignment-fee currency check (Sprint 8 Chunk 2)

- **Where:** the same three fee FormRequests above; the campaign currency source is `campaigns.budget_currency`, which is **nullable**.
- **What we accepted in Sprint 8 Chunk 2 (2026-06-05, divergence #2):** D-8 says the fee currency must equal the campaign's single currency. But `budget_currency` is nullable (a campaign can exist with no budget set). The rule therefore validates `fee_currency === campaign.budget_currency` **only when `budget_currency` is set**; when it is `null`, any valid ISO-3 code is accepted (there is no campaign currency to match against). This keeps invite/counter buildable on budget-less campaigns rather than hard-blocking them.
- **Risk:** low. The window is narrow (a budget-less campaign) and the fee currency is still shape-valid (ISO-3); the only gap is that two assignments on the same budget-less campaign could in principle carry different currencies. No security/tenancy impact.
- **Resolution:** if/when `budget_currency` becomes required at campaign creation (or a campaign-level currency is split out from the budget), tighten the rule to always match. Until then the conditional match is the correct behaviour for the nullable column.
- **Triggered by:** a future change making campaign currency mandatory.
- **Owner:** Sprint 8+ (campaigns).
- **Status:** open (deferred by design — conditional on a nullable column). Surfaced + accepted by Sprint 8 Chunk 2, 2026-06-05 ([review](reviews/sprint-8-chunk-2-review.md)).

---

## Agency re-invite UI was backend-ready but UI-pending (Sprint 8 Chunk 2 → re-invite UI chunk)

- **Where:** [`CampaignDetailPage.vue`](../apps/main/src/modules/campaigns/pages/CampaignDetailPage.vue) Creators tab — the assignment list shipped read-only in Chunk 1 and gained invite in Chunk 2, but no row surfaced `countered_fee_*` or triggered `campaignsApi.reinvite()` even though the endpoint, api-client types, wrapper, and backend tests all shipped in Chunk 2.
- **What it was:** the counter→re-invite loop was whole at the backend (`countered → invited` via `reinvite()`) but broken at the agency UI — a creator could counter into a dead end. Surfaced by the Sprint-8 eyes-on walk.
- **✅ RESOLVED — 2026-06-05, re-invite UI chunk.** [`ReinviteDialog.vue`](../apps/main/src/modules/campaigns/components/ReinviteDialog.vue) + Creators-tab row enrichment (both fees on countered rows, status chip, fail-closed `countered && canInvite` re-invite action, post-success `loadAssignments()` + snackbar). Frontend-only — zero backend change. See [review](reviews/reinvite-ui-review.md).

---

## Campaign-detail Drafts tab orphaned (Phase 1 spec §Sprint 8)

- **Where:** [`20-PHASE-1-SPEC.md`](20-PHASE-1-SPEC.md) lists Drafts as a campaign-detail tab; S9 shipped the review machinery (drawer + three endpoints) but the tab stayed a coming-soon empty state.
- **What we accepted:** the Creators-tab review path covered the operational workflow; a campaign-wide draft queue was specced but not wired.
- **✅ RESOLVED — campaign-detail Drafts tab chunk.** `GET …/campaigns/{campaign}/drafts` + `CampaignDraftListItemResource` (summary, no signed media) + `DraftsTab` on campaign detail (lazy-mounted, filterable, paginated). Reuses `ReviewDraftDrawer` + existing review endpoints unchanged.

---

## Denormalize `campaign_id` onto `campaign_drafts` if the campaign-drafts query is slow at volume

- **Where:** [`CampaignDraftController::index`](../apps/api/app/Modules/Campaigns/Http/Controllers/CampaignDraftController.php) — the campaign-wide list uses a two-hop join (`campaign_drafts → campaign_assignments` filtered by `campaign_id` + `agency_id`). Indexes today: `unique_assignment_campaign_creator` (left-prefix on `campaign_id`) + `idx_drafts_assignment_review_status`.
- **What we accepted:** at Phase-1 volume (tens to low-hundreds of drafts per campaign) the join is fine; no preemptive denormalization.
- **Risk:** low now; grows if campaigns routinely carry thousands of draft versions.
- **Triggered by:** the campaign-drafts list query becomes a measurable slow path (p95 latency or explain-plan regression at realistic volume).
- **Resolution:** add nullable `campaign_id` to `campaign_drafts`, backfill from `assignment_id`, index `(campaign_id, review_status)`, simplify the list query to a single-table filter.
- **Owner:** campaigns (when triggered).
- **Status:** open (deferred by design — logged at ship time).

---

## No agency-side campaign-detail Playwright E2E (re-invite UI chunk)

- **Where:** [`CampaignDetailPage.vue`](../apps/main/src/modules/campaigns/pages/CampaignDetailPage.vue) — Vitest component coverage exists (`CampaignDetailPage.spec.ts`, `ReinviteDialog.spec.ts`); no Playwright harness exercises the campaign-detail Creators tab end-to-end.
- **What we accepted in the re-invite UI chunk (2026-06-05):** the counter→re-invite round-trip is pinned by Vitest only (mocked API). A browser E2E would need a seeded countered assignment + agency staff session — heavier than this chunk's scope.
- **Risk:** low. Vitest pins the fail-closed gates, fee display, dialog wiring, and 422 binding; the backend reinvite path is already feature-tested in [`CampaignAssignmentInviteTest`](../apps/api/tests/Feature/Modules/Campaigns/CampaignAssignmentInviteTest.php).
- **Triggered by:** the next chunk that materially extends the campaign-detail frontend (e.g. per-row cancel, expanded assignment detail, or a dedicated campaign-detail Playwright harness).
- **Resolution:** add a counter→re-invite round-trip Playwright E2E when the campaign-detail surface grows enough to warrant its own browser harness.
- **Owner:** Sprint 8+ (campaigns FE).
- **Status:** open (deferred by design — Vitest-only this chunk). Surfaced + accepted by re-invite UI chunk, 2026-06-05 ([review](reviews/reinvite-ui-review.md)).
- **Confirmed + extended by the AH-043..047 batch (2026-07-13):** the gap is wider than the Creators tab alone. Zero of the five surfaces this batch touched — the Board (`BoardView`/`BoardCardDrawer`), the campaign-detail Drafts tab (`DraftsTab`), the creator assignment-detail page (`CreatorAssignmentDetailPage`), the in-thread system message (`ChatPanel`), and the manual-resolve drawer (`ResolveVerificationDrawer`) — has any Playwright coverage; every one of AH-043 through AH-047 is pinned by Vitest/Pest only. The entire batch — a contract-copy fork, a validation-rule relaxation, three new agency-side UI entry points into an existing action, and a creator-facing success banner — shipped and landed **completely invisible to the E2E suite**. This is the same shape of gap as this entry, just proven to extend past the Creators tab to Boards, Drafts, and the creator-side assignment detail page as well.
- **Resolution (updated):** the fix scope has grown past "add one round-trip spec" — a dedicated Playwright pass across the assignment lifecycle (board card actions, drafts-tab actions, creator submit/resubmit, verification resolve) is warranted rather than one-off specs per chunk. Track as its own harness-design task rather than deferring further piecemeal.

---

## Accepted → contracted gap (eyes-on finding — CLOSED)

- **Where:** Sprint 9 eyes-on walk found `accepted` was a dead-end: `CampaignAssignmentStateMachine::contract()` existed but no HTTP/UI called it.
- **What we shipped in the contract-bridge chunk (2026-06-05):** agency attach (`POST …/contract/attach`) + creator accept (`POST …/contract/accept`) + manual two-party UI. Accept drives `contract()` and stops at `contracted`; existing draft submit handles the rest.
- **Status:** CLOSED — 2026-06-05 ([review](reviews/contract-bridge-review.md)).

---

## Brand-side contract acceptance (P2)

- **Where:** two-party contract design in Phase 1 spec; `brand_users` table has no P1 actor.
- **What we accepted in contract-bridge chunk (2026-06-05, D-1):** P1 = agency attaches + creator accepts only. Brand click-accept deferred.
- **Triggered by:** P2 brand portal / `brand_users` actor exists.
- **Owner:** future brand workstream.
- **Status:** open.

---

## `requires_per_campaign_contract` gating (P2)

- **Where:** `campaigns.requires_per_campaign_contract` column + Settings toggle; no runtime wiring.
- **What we accepted in contract-bridge chunk (2026-06-05, D-8):** informational only — agency may attach regardless; no gate on attach/accept.
- **Triggered by:** product rule that attach is mandatory when flag is set.
- **Owner:** future campaigns workstream.
- **Status:** **closed** in the contract-gate-decouple chunk (2026-06-05, D-8/D-9). The column is now a **runtime switch**: `CampaignAssignmentContractController::proceedWithoutContract()` reads `$campaign->requires_per_campaign_contract` and refuses the contract-less advance (422 `assignment.per_campaign_contract_required`) when it is `true`, so a required-contract campaign genuinely cannot reach `contracted`/`producing` without an accepted contract. `false` campaigns may advance via the proceed-without-contract endpoint OR attach + accept (D-10: "not required" ≠ "not allowed"). The full agency UI polish (a dedicated requires-toggle redesign) remains P2; this chunk wired the **gating**, not a redesign.

---

## Embedded PDF contract viewer (nice-to-have)

- **Where:** creator assignment detail — `ContractResource.view_url` is a presigned download link (D-5).
- **What we accepted in contract-bridge chunk (2026-06-05):** no in-app PDF viewer; open/download via signed URL.
- **Triggered by:** UX request for inline preview without leaving the app.
- **Owner:** future creators FE workstream.
- **Status:** open.

---

## Sprint 10 (Payments & escrow) deferred — build resequenced to after Sprint 11

- **What:** Sprint 10 (Payments & escrow) is deferred. Build order resequenced — Sprint 11
  (Messaging) is built next; Sprint 10 slots back in after it.
- **Why:** S10 is the platform's money sprint and the highest-risk surface (operation
  idempotency, the honest payment mock, escrow correctness). It is mock-buildable today
  (flag-OFF, `MockPaymentProvider`) — **no Stripe account is needed to BUILD it** — but building
  it now leaves the money path validated only against the mock for an extended period before real
  Stripe test-mode keys exist. We prefer to build payments close to when we can exercise the full
  round-trip against real Stripe test mode, so latent vendor-contract bugs surface at build time
  rather than months later. Sprint 11 has no vendor dependency it doesn't already have
  (assignments ✓, pre-signed S3 ✓, email = Postmark), so it is fully buildable and validatable now.
- **Not a blocker, a sequencing choice.** The earlier decision was "build S10 now against the
  mock; the Stripe account is a go-live concern, not a build blocker." That remains true — this
  deferral is build-when-validatable, not an admission the mock build was blocked.
- **Stripe is now the gating item to RESUME S10.** Finish the Stripe Connect platform application;
  land test-mode keys + the webhook signing secret in AWS Secrets Manager; configure
  `/api/v1/webhooks/stripe` in the Stripe dashboard (see `services.md`). Start now so the approval
  clock overlaps Sprint 11.
- **How far S10 can slip:** must land **before Sprint 13** (Admin Panel Core — its
  payment-investigation / refund / dispute-resolution surface, `09-ADMIN-PANEL §6.6`, has nothing
  to operate on without S10) and **before go-live**. Sprint 12 (Boards) is unaffected — the
  `assignment.payment_released → Paid` board verb/column can be catalogued without S10; the column
  simply won't auto-populate until payments ship.
- **Already prepared, reusable on resume:** the S10 pre-kickoff inventory is written and run; the
  chunk-count call (2 chunks, fund-IN / release-OUT, contract-migration as Chunk A's foundation
  slice) and the write-real-mock-bound provider call are made; the Chunk A kickoff is drafted
  (pending the D-8 auto-fund-grain + D-9 off-state confirms). No re-inventory needed on resume
  unless the codebase moves materially under it (e.g., Sprint 11 touches the assignment surface).
- **Related deferral:** the `isPaymentEligible()` release-gate consumption note (verification-
  resolution chunk) is pushed out with S10 — its consumer no longer lands imminently.
- **Triggered by:** Stripe account + test-mode keys available, OR reaching Sprint 13 / go-live prep
  (whichever first).
- **Owner:** the Sprint 10 payments workstream (when resumed).
- **Status:** open (deferred).

---

## Digest + agency-invite emails are English-only (deliberate)

- **Where:**
  - `UnreadMessagesDigestMail` dispatched from `SendMessageDigests.php:33`
  - `InviteAgencyUserMail` dispatched from `AgencyInvitationService.php:75`
- **What we accepted (2026-06-27, Sprint 11 mail-locale audit):** both mailables send without
  `->locale(...)` and render in `en` for all recipients regardless of `User::preferred_language`.
  This is a deliberate product decision, not an oversight.
- **Why the digest is harder to fix than a normal mailable:** its `$lines` strings are built inside
  `MessageDigestService` (`::204`, `::212`, `::220`) using `__()` while the Artisan command runs in
  console context (also `en`). Those strings are baked into the queued payload before the mailable
  is ever dispatched, so chaining `->locale(...)` at the send site alone is insufficient — a future
  fix must localize at line-build time, iterating per-recipient with the correct locale set before
  each `__()` call.
- **`InviteAgencyUserMail` note:** `InvitationMailTest` proves the template renders correctly in
  `en`/`pt`/`it` via manual `App::setLocale()`; nothing at the dispatch site selects per-invitee
  locale. No false docblock claim (nothing to correct in the class itself).
- **Triggered by:** product need for per-recipient localized digest or invite emails.
- **Owner:** future Messaging / Identity polish workstream.
- **Status:** open (by design).

---

## Hidden onboarding steps (kyc/tax/payout) — Sprint-10-gated re-introduction + tax backfill obligation

- **Where:** `WizardStep::WIZARD_HIDDEN_STEPS` (`apps/api/.../Creators/Enums/WizardStep.php`),
  mirrored by `WIZARD_HIDDEN_STEPS` in `packages/api-client/src/wizard.ts` (lockstep parity test
  `wizard.spec.ts`).
- **What we accepted (2026-06-27, AH-003):** the Identity-verification (`kyc`), Tax-information
  (`tax`), and Payout-method (`payout`) steps are **build-time HIDDEN** — excluded from the wizard
  rail, the 01…0N numbering, the completeness denominator, and the submit gate. In particular the
  submit gate **no longer requires `tax_profile_complete`** while `tax` is hidden (Q1 — the
  alternative was a literal deadlock: an always-required step that the creator can never reach).
  This is a reversible hide via a static registry, NOT a Pennant flag (the flag semantics —
  runtime/per-tenant — are wrong for a "not built yet" gate).
- **Re-introduction trigger:** Sprint 10 (Payments/Escrow) + automated KYC land (same trigger for
  all three). Re-introduction = remove the step id(s) from `WIZARD_HIDDEN_STEPS`; for kyc/payout
  also flip their Pennant flags ON. The visible-step list then re-derives numbering/progress/
  geometry automatically (AH-003 made the wizard derive these from the list, so no magic-number
  edits are needed).
- **Tax backfill obligation (must NOT be a surprise at Sprint 10):** creators who onboard during
  the hidden window submit with **no tax profile**. Tax data is **legally required before a first
  payout**, so Sprint 10 cannot simply re-show the step for new creators — it must **collect tax
  from the already-onboarded backlog before anyone is paid**. Plan a backfill/blocking path: gate
  the first payout on tax completeness and prompt the existing cohort to fill it, rather than
  assuming the wizard step alone covers everyone.
- **Triggered by:** Sprint 10 + automated KYC.
- **Owner:** Sprint 10 payments workstream + onboarding.
- **Status:** open (deferred, by design).

---

## Portfolio upload — resume / presign-expiry / storage cost (AH-004 plan carry-overs)

- **Where:** the creator portfolio upload path (single presigned S3 `PUT`; `PortfolioUploadService`
  / the wizard portfolio sub-section). Logged during the AH-004 plan-pause (Q3).
- **What we accepted:** AH-004 keeps the **single presigned `PUT`** (video already proves it at
  500 MB, so the planned uniform 500 MB ceiling for all file types needs no multipart rewrite) and
  adds **upload progress + a client timeout**. The following are explicitly deferred as
  quality-of-life / cost items, not built in AH-004:
  - **Resumable / multipart uploads** — on a flaky connection a large (hundreds-of-MB) `PUT` that
    drops restarts from zero. Multipart/resumable presigning would let it resume. Deferred until a
    real failure-rate signal justifies it.
  - **15-minute presign expiry** — a slow uploader on a bad connection can outrun the URL's TTL and
    get a hard failure late in a large upload. Consider a longer TTL for the portfolio path or a
    re-presign-on-expiry handshake.
  - **S3 storage cost at scale** — up to 30 files × 500 MB ≈ ~15 GB/creator of durable object
    storage. At creator scale this is a real recurring cost; name it in capacity/cost planning
    (lifecycle rules, storage class, or a per-creator soft quota are all options, none built here).
- **Triggered by:** measured upload failure rates (resume/expiry) or storage-cost review (S3).
- **Owner:** AH-004 portfolio workstream / infra-cost review.
- **Status:** open (deferred).
- **Build-time addendum (2026-06-27, AH-004 landed) — CORRECTED:** the **legacy** direct-multipart
  `POST /creators/me/portfolio/images` endpoint (`PortfolioController::uploadImage`) is still
  mounted unconditionally (prod-reachable, behind the `creators/me` auth), but it is **NOT** an
  EXIF/GPS-stripping bypass — an earlier note here claimed it was, which was wrong. It delegates to
  `PortfolioUploadService::uploadImage()` → `AvatarUploadService::upload()`, which decodes the
  upload and **re-encodes it through Intervention (`strip: true` + render-from-raster)**, so
  EXIF/GPS is stripped on this path exactly as on the AH-004 worker path. The EXIF guarantee holds
  on **both** routes. The real residual difference (a fidelity gap, not a security one): the legacy
  path runs the **avatar** re-encoder, so it (a) **downscales to 1024px** longest edge rather than
  retaining full resolution, (b) caps at 10 MB, and (c) does not generate a portfolio thumbnail or
  set `processing_status` (it defaults to `ready`). New SPA uploads no longer call it (they use the
  presigned `images/init` → `PUT` → `images/complete` worker flow); the endpoint remains for the
  Playwright `seedPortfolioImage` helper + any pre-AH-004 caller, and the `usePortfolioUpload`
  docblock still describing image uploads as "direct-multipart POST to /portfolio/images" is now
  stale. Retiring the endpoint (or routing it through the full-res worker for parity) is deferred;
  because EXIF is stripped either way, deferral is safe.

## Relationship-message attachment orphans — uploaded-then-abandoned (AH-012 / S3-hygiene family)

- **Where:** the relationship-messaging attachment path
  (`apps/api/app/Modules/Messaging/...` — `attachmentInit` presign → `PUT` → send).
  Surfaced during the AH-012 plan-pause (Q1) and confirmed at build.
- **What we accepted:** AH-012 made thread provisioning **lazy on intent** — opening a
  conversation alone never persists a `relationship_threads` row (D1), but **either** the
  first sent message **or** an attachment upload provisions the thread (both are intent).
  The attachment-upload leg provisions because the presigned S3 key is **scoped under the
  thread ULID** (the per-thread isolation guard), so the thread must exist before the
  object can be keyed. We deliberately did **not** re-architect that key scheme.
- **The residual orphan:** a user who **uploads a file then abandons** (never sends) leaves
  an **empty thread row + an orphaned S3 object**. D2 (the inbox shows only threads with
  ≥1 message) **hides** this from both inboxes — but the row and the object are still real;
  D2 is a display filter, **not** a cleanup. So this is genuine residue, not resolved.
- **Fix (deferred):** an orphan sweep / delete-on-abandon in the same family as the AH-004
  S3 storage-hygiene carry-overs — e.g. a scheduled sweep that deletes message-less
  relationship threads older than a TTL **and** their prefixed S3 objects, or a
  delete-on-navigate-away handshake. None built here.
- **Triggered by:** an S3 storage-cost / hygiene review, or measured orphan volume.
- **Owner:** the messaging workstream / infra-cost review (AH-004 S3-hygiene family).
- **Status:** open (deferred).

## AH-001 i18n completeness — English fragments inside translated values (parity-invisible)

> **Ruling 2026-10-28 (Pedram): the `creator.json` pass for the flaky ten (`bg el et fi ga hu lt lv mt ro`) is its own chunk, AH-110 (i18n completeness), scheduled AFTER AH-105. It is NOT a launch blocker for `en`/`es`. This entry stays the tracker.** Scope as measured 2026-10-28: about 180 to 205 `creator.json` keys per locale still the English string (22 under `creator.ui.dashboard.*`), plus nine English-glued hybrids (listed on "AH-104d open items" row 16, e.g. `creator.ui.dashboard.incomplete.title`). Already done and not part of AH-110: the 35-key sign-up flow set (`i18n-signup-flow-strings.spec.ts`) and `creator.ui.dashboard.title` (`i18n-creator-dashboard-title.spec.ts`). A native-speaker read of `ga` and `mt` (AH-104d row 12) belongs with it.

- **Where:** the AH-001 machine-translation locale baseline across `apps/main` / `apps/admin`
  (`src/core/i18n/locales/**`). Surfaced during the AH-004 i18n pass.
- **What we found:** at least ~10 locales (`bg`, `et`, `fi`, `el`, `hu`, `ga`, `lv`, `lt`, `mt`,
  `ro`) carry **English fragments inside otherwise-translated values** — e.g. the creator portfolio
  `description` string still contains English wording like "up to … that represent your style"
  under a foreign-language key. AH-004 only touched the `10 → 30` number in those strings (in
  scope), so this predates and is independent of AH-004.
- **AH-005 addendum (2026-06-28):** the AH-005 contact-detail labels were regenerated across all 24
  locales (parity green), but the `mt` (Maltese) and `ga` (Irish) translations of the new keys were
  flagged for a native-speaker pass. Both locales are already on the list above; this reaffirms them
  as the highest-priority candidates for the content cleanup.
- **AH-053 addendum — the magnitude, measured (2026-07-27):** the entry above said "English
  fragments"; the AH-053 glossary pass measured the actual scale and it is far larger. Counting
  leaves in `apps/main/src/core/i18n/locales/*/app.json` that are **byte-identical to the English
  value**, the ten flagged locales sit at **759–787 of 1351 leaves (≈56–58%)**, of which **~320 are
  multi-word sentences** — not shared proper nouns or units. The other thirteen locales sit at
  **26–68 identical leaves each, none of them multi-word**, which is the expected residue of brand
  names and glossary terms. In other words the flaky-10 are not lightly contaminated; more than half
  of each bundle was never translated, and the untranslated half is prose.
  Concrete example, from `bg`: `"Творецs you invite or engage will appear here…"` — an English
  sentence with one Bulgarian noun substituted in, complete with an English plural `s` on a Cyrillic
  stem. This also has a second-order effect worth naming: those strings are the reason a term-
  consistency scan can appear to disagree with itself. AH-053 kept `bg` / `fi` / `lv` on
  `криейтър` / `tekijä` / `veidotājs` precisely because their competing forms (`Творец` / `Luoja` /
  `Radītājs`) occur **only** inside these still-English strings, never in translated prose. Fixing
  the leakage will change which term looks dominant, so the glossary decision must be re-taken as
  part of the cleanup rather than treated as settled.
- **AH-104d addendum (2026-10-26) — the sign-up flow's strings fixed; the rest counted.** The strings a new creator meets (sign-up, sign-in, the pending and confirm pages) were retranslated in the ten
  locales: **35 keys (36 for `ro`)**, listed in `tests/unit/architecture/i18n-signup-flow-strings.spec.ts`, which also catches an English word glued onto a native one and the `-ing` suffix mangles. The
  plan's 27 keys were too few: an equality-with-English check cannot see a hybrid. **Still English-identical in `auth.json` in those ten locales: 55 distinct keys (520 values)**, counted 2026-10-26,
  including loanwords ("Email", "Password") and backend-mirror keys the SPA does not render (`auth.login.*`, `auth.mfa.*`); the two-factor, forgot/reset and invitation screens' strings are in that count.
  **The backend `lang/` was not audited.** The new and corrected strings are **machine-authored (by the agent, in-session) and no native speaker has read them; `ga` and `mt` are the least certain.**
  **Status:** open; the sign-up flow itself is done.
  The count above is also the heuristic lint proposed below, run by hand — a byte-identity check
  against `en`, filtered to multi-word values, separates the two populations cleanly and is cheap
  enough to run in CI as a **reporting** step (never a blocking one, since some identity is correct).
- **AH-103 addendum — the corruption has a greppable signature (2026-10-12):** the device-walk
  prep turned up `ro` "Nutificări" and `mt` "Letifiki" as the notification-centre titles, plus `ro`
  "Nutification settings". The two titles and the "Nutification settings" lines were fixed in AH-103
  (`771d2287`, `df2fff9c`) because the walk shows them on screen. **Nothing else was fixed, on
  purpose** — this row is the cleanup, not AH-103. Two left in place, both in `ro/app.json`:
  `"Nutify creators when blacklisted"` (line 1217) and `"Setări saved."` (line 1222).
  These are not random MT noise. They share a pattern:
  - **Shape:** an English source string had a glossary or word substitution applied **inside it**,
    including inside longer words, and the rest of the string was never translated. Examples:
    `Nutification` (`ro`; reads as "Not" → "nu" inside "Notification"), `Letifiki` (`mt`; reads as
    "No" → "le" inside "Notifiki"), `Setări saved` (`ro`, "Settings" substituted in an English
    sentence), and the `bg` `Творецs you invite or engage…` / `Кампанияs` from the AH-053 addendum
    above (a Cyrillic stem plus an English plural `s`). The "reads as" mechanism is an inference from
    the strings, **not confirmed** against the AH-001 generation script.
  - **Signature to grep for:** (a) `Nutif` / `Nutify` and other near-misses of common English words
    (`otific`-style stems with a wrong first syllable); (b) a foreign-script or accented stem
    **glued to an English suffix** (`[Ѐ-ӿ]+s\b`, `[α-ω]+s\b`, `Setări saved`); (c) a value that is
    mostly English with one word in the target language (the AH-053 byte-identity check, filtered to
    multi-word values, finds the bulk of these).
  - **How the cleanup should start:** a sweep for that signature across **all 24 locale folders in
    both `apps/main` and `apps/admin`** and over `app.json`, `notifications.json` and `creator.json`
    at least, not fixing finds one by one. The sweep also bounds the substitution damage, so the
    glossary decision (AH-053 addendum) is re-taken once, on the full set. A sweep done in AH-103
    prep over the `main` locales for `Nutif|Nutify` found one remaining hit (`ro/app.json:1217`);
    that is **not** the full signature, only its most literal form. The full sweep has not been run.
  - **Standing coverage:** the ro / mt strings fixed in AH-103 stay under this row as
    unreviewed MT; the AH-103 `notFoundAction` string is real translation in all 24 locales but is
    likewise not native-reviewed.
- **AH-107 addendum — the agency-side campaign / assignment status strings in `mt` and `ro` (2026-10-18):**
  `app.campaigns.status.*` and `app.campaigns.assignmentStatus.*` in `locales/mt/app.json` and `locales/ro/app.json` carry the same
  corruption, and the second group is **creator-visible**: the assignment-status chip on the creator's invitation cards and
  assignment detail renders it. Examples (en → value): `mt` cancelled → `Ikkanċellaled`, accepted → `Aċċettaed`, rejected →
  `Irrifjutaed`, declined → `Irrifjutad`, invited → `Stedinad`, approved → `Approvad`, contracted → `Kuntratted`; `ro` cancelled →
  `Anulațiled`, accepted → `Acceptațied`, rejected → `Respingețied`, declined → `Refuzațid`, invited → `Invitațid`, approved →
  `Aprobațid`; and English left in place in both (`Paused`, `Countered`, `Producing`, `Posted`, `Live verified`, `Revision
requested`, `Manually verified`, and for `ro` also `Contracted`). **Signature:** a target-language stem with an English past-tense
  suffix glued on (`-ed`, `-led`, `-ied`, `-aed`, and the `ro` `-țid` / `-țied` / `-țiled` forms), the `Ikkanċellaled` / `Anulațiled`
  shape; start the sweep with
  `rg -n '(Ikkanċellaled|Aċċettaed|Irrifjutaed|Irrifjutad|Stedinad|Approvad|Kuntratted|Anulațiled|Acceptațied|Respingețied|Refuzațid|Invitațid|Aprobațid)' apps/main/src/core/i18n/locales/{mt,ro}/app.json`
  and then the byte-identity check on the same two groups, in all 24 locales. **Not fixed, on purpose** (this row is the cleanup, not
  AH-107). AH-107 did **not** reuse these strings for its own chip: `creator.ui.campaignStatus.*` and
  `creator.ui.campaignStatusBanner.*` are fresh translations in all 24 locales, but they are MT too and **not native-reviewed**.
  Consequence to carry: a Maltese or Romanian tester sees the broken assignment-status chip beside the clean campaign-status chip.
- **Why the gates don't catch it:** the i18n CI gate is **keyset/placeholder/plural parity** — it
  proves a key _exists_ in every locale with matching interpolation/plural shape, but it can
  **never** prove a value isn't still English. "English text under a foreign label" is structurally
  invisible to parity. The AH-001 review already flagged the MT baseline as
  structurally-validated, **not** meaning-verified (per-market human review is a go-live gate, not
  a merge gate) — this is concrete evidence of that gap, not a regression.
- **Fix:** a content cleanup pass (human / higher-quality MT) over the affected locales' values,
  ideally with a heuristic lint (e.g. flag values that are byte-identical to `en`, or that match an
  English-token dictionary) to surface untranslated strings that parity cannot.
- **Triggered by:** per-market localization QA / go-live review.
- **Owner:** i18n / localization workstream.
- **Status:** open (deferred; not a merge blocker).

---

## AH-005 contact details — no dedicated post-onboarding "profile settings" surface (wizard-as-settings)

- **Where:** the creator self-edit path — the onboarding wizard's profile-basics step
  ([`apps/main/src/modules/onboarding/pages/Step2ProfileBasicsPage.vue`](../apps/main/src/modules/onboarding/pages/Step2ProfileBasicsPage.vue))
  - its backend write (`UpdateProfileRequest` → `CreatorWizardService::updateProfile`).
- **What we accepted (AH-005, 2026-06-28):** the new optional contact fields (phone, WhatsApp,
  street, postal code) are edited in the SAME place every other profile field is — the wizard step.
  There is **no separate post-onboarding "Profile settings" page**: an approved creator who wants to
  change their phone re-enters the wizard surface. This matches how `display_name` / `bio` /
  `categories` are already edited today (the wizard step doubles as the settings page), so AH-005
  adds no new debt category — it inherits the existing posture.
- **Why it's fine for now:** the wizard step is reachable post-approval and the write path is
  idempotent; contact details are low-churn. A dedicated settings IA is a broader UX project than a
  four-field add.
- **Trigger:** a product decision to give creators a first-class "Account / Profile settings" page
  distinct from the onboarding flow.
- **Owner:** future creator-account UX.
- **Status:** open (by design; not a blocker).

---

## AH-005 contact details — mailing address reuses `region` as the city/locality line

- **Where:** the creators table contact columns ([migration `2026_06_28_120000`](../apps/api/database/migrations))
  - the address composition on the agency roster-detail surface
    ([`CreatorDetailPage.vue`](../apps/main/src/modules/roster/pages/CreatorDetailPage.vue)).
- **What we accepted (AH-005, 2026-06-28):** the mailing address is composed from the EXISTING
  `country_code` + `region` columns plus two NEW lines (`address_street`, `address_postal_code`).
  No dedicated `address_city` column was added — `region` (labelled "Region or city" in the wizard)
  doubles as the locality line. This deliberately avoids duplicating a city field that overlaps the
  profile-level `region`, at the cost of a slightly loose semantic (a creator whose `region` is a
  province rather than a city yields a less precise mailing line). It also intentionally does NOT
  mirror the richer, encrypted `creator_tax_profiles.address` value-object
  (`country_code`/`city`/`postal_code`/`street`) — the contact address is a lightweight, plaintext,
  agency-visible convenience, not a billing/legal address.
- **Trigger:** a need for a precise, structured mailing address (e.g. shipping product to creators)
  that can't tolerate `region`-as-city.
- **Resolution:** add a dedicated `address_city` column (+ wizard field + resource key) and stop
  overloading `region`; optionally converge on the tax-profile address value-object shape.
- **Owner:** future creator-profile / logistics workstream.
- **Status:** open (by design; not a blocker).

---

## AH-006 — agency-side social-metrics/empty-state copy presumes future social integration

- **Where:** `apps/main/src/core/i18n/locales/en/app.json`
  - `app.roster.detail.social.empty` = "No social accounts connected."
  - `app.roster.detail.metrics.empty.heading` = "Social metrics will appear once accounts are connected"
  - `app.roster.detail.metrics.empty.body` = "…they'll show here when the social integrations land."
- **What we accepted (AH-006, 2026-06-28):** these strings were identified during the
  Connect→Add copy sweep but left untouched because they live on the **agency-side roster-detail
  view** (out of scope) and because the `metrics.empty` copy explicitly anticipates a future
  social-metrics integration — "connected" is correct future-state language there.
- **Trigger:** social verification / metrics integration shipping (Sprint 5 or equivalent).
  When OAuth-linked social accounts land, audit these three strings and update to reflect
  whether "connected" = "OAuth-linked" (keep) or "manually added" (change to "added").
- **Owner:** future Social verification workstream.
- **Status:** open; intentionally deferred.

---

## `hr` / `sk` / `sl` `creator.json` — systemic mixed-language corruption (surfaced by AH-046)

- **Where:** `apps/main/src/core/i18n/locales/{hr,sk,sl}/creator.json`. Surfaced incidentally
  while rewriting `assignments.detail.resubmitInPlace.intro` for AH-046 — the PRE-EXISTING value
  of that single key, in all three locales, was not a clean translation but a mix of at least two
  Slavic languages in the same string. Example, `hr/creator.json` (Croatian file) before the fix:

  > `"Automatické preverjanje vašeho příspěvku selhalo. Zkontrolujte, zda je odkaz správný a
ukazuje na váš zveřejněný příspěvek, a poté ho níže znova odešlete."`

  That sentence is Czech (`Zkontrolujte, zda je odkaz správný…`) and Slovenian
  (`preverjanje`, `níže` is Slovak) grafted together — **not** Croatian, despite living in the
  `hr` file. The immediately surrounding keys in the same file (`awaitingVerification`,
  `resubmitInPlace.title/url/submit/toast`) show the same pattern, e.g. `hr`'s
  `awaitingVerification` reads `"Váš příspěvek byl zaznamenán a čaka na preverjanje."` — Czech
  possessive + Slovenian verb, still not Croatian.

- **What we know:** this is broader than the one line AH-046 fixed (that line is now clean
  Croatian/Slovak/Slovenian respectively in all three files). The corruption's exact scope
  (how many keys, whether it's confined to the `assignments.detail` block or spans the whole
  file, and whether it originates from a bad MT batch or a copy/paste mix-up) is **unknown** —
  it was not audited beyond the single key each of the AH-043..047 batch happened to touch.
- **Risk:** medium — these are live creator-facing strings in three locales' production build;
  a Croatian/Slovak/Slovenian creator is currently reading sentences that are grammatically
  broken mixes of a different language, not just imperfect MT.
- **Triggered by:** none yet — this entry IS the trigger. Needs a dedicated locale-audit pass.
- **Resolution:** run a full audit of `hr`, `sk`, `sl` (and, opportunistically, the other 21
  locale files) — either a heuristic cross-locale token/dictionary check similar to the one
  proposed in the AH-001 entry above, or a native-speaker read-through of each file — to find
  and re-translate every corrupted value, not just the ones this batch happened to touch.
- **Owner:** i18n / localization workstream.
- **Status:** open (real finding, not a merge blocker; scope unknown pending audit).
- **2026-12-16 (AH-124, seen, not changed):** `auth.json` too. In `hr`, `sk` and `sl`, `auth.json` and `creator.json` each hold Czech words (seven lines in all per language matched `dosáhnout`, `Zkontrolujte` or `zkuste`); for example `auth.ui.errors.network` in `hr` and `sl` is a Czech sentence. The AH-124 string added in these files was written in each language.

---

## Campaign `listing_regions` / `listing_languages` are shape-validated, not registry-validated (AH-054)

- **Where:** [`ValidatesJobsBoardListing`](../apps/api/app/Modules/Campaigns/Http/Requests/Concerns/ValidatesJobsBoardListing.php)
  — the rules behind `listing_regions` and `listing_languages` on
  `Create`/`UpdateCampaignRequest`, and their frontend multi-selects in
  [`CampaignForm.vue`](../apps/main/src/modules/campaigns/components/CampaignForm.vue).
- **What we accepted (AH-054, 2026-07-27):** the review offered a validated registry (option B) or a
  bounded shape check (option C); C shipped. `listing_regions` is uppercase-normalised in
  `prepareForValidation()`, then required to be `size:2`, `distinct`, alphabetic, and at most **60**
  entries; `listing_languages` validates against `Locale::values()`, `distinct`, at most **24**.
  So `ZZ` is accepted as a region and stored, because nothing checks it against a real ISO-3166 list.
  The frontend only ever offers `COUNTRY_OPTIONS`, so a bad code takes a hand-written API call.
- **Why it's fine for now:** the columns are display-only in this chunk — nothing reads them, nothing
  filters on them, nothing prices from them. The caps are the part that actually matters today, since
  they are what stops an unbounded jsonb array being written to a row that the board will later fan
  out over. The languages side is already registry-validated; only regions are loose.
- **Why it stops being fine:** the moment the Jobs Board **filters** by region — a creator in
  Portugal seeing jobs tagged `PT` — an unvalidated code becomes a job that is silently invisible to
  everyone, with no error anywhere to explain it. That is the trigger.
- **Trigger:** chunk 3 (or any later surface) reading `listing_regions` as anything other than
  display text — filtering, faceting, matching, or pricing.
- **Resolution:** option B — promote the country list to a shared backend registry (an enum or a
  config-backed value list) that both `COUNTRY_OPTIONS` and the request rules consume, validate with
  `Rule::in(...)`, and pin the pair with a source-scan parity spec in the same shape as
  [`brand-floor-parity.spec.ts`](../apps/main/tests/unit/architecture/brand-floor-parity.spec.ts).
  This overlaps the existing "no canonical country list" entry above — resolve them together rather
  than adding a second list. Estimated effort: half a day including the parity spec.
- **Owner:** Jobs Board workstream (chunk 3).
- **Status:** open; deliberately deferred with the caps in place as the interim guard.

---

## `Storage::put()` returns `false` instead of throwing on every object-storage disk (AH-053)

- **Where:** [`config/filesystems.php`](../apps/api/config/filesystems.php) — every S3-family disk is
  configured `'throw' => false`. Consumers: any code calling `Storage::disk(...)->put()`.
- **What AH-053 found and fixed for two callers:** neither `BrandLogoUploadService` (new) nor its
  precedent `AvatarUploadService` (shipped earlier) checked the `put()` return. With an unreachable
  bucket, `put()` returned `false`, the `logo_path` / `avatar_path` column was assigned regardless,
  and the API answered **200** over a row pointing at an object that does not exist. Both now check
  the return and raise
  [`StorageWriteFailedException`](../apps/api/app/Core/Storage/StorageWriteFailedException.php) —
  deliberately extending `Exception`, **not** `RuntimeException`, so it escapes the controllers'
  content-rejection catch (which would have blamed the user with a 422), rolls the surrounding
  transaction back, and surfaces as a reported 500. Each has a named test.
- **What remains open:** the **class** of bug, not these two instances. Nothing prevents the next
  upload surface from repeating it — there is no lint, no architecture test, and no shared helper
  that makes the checked call the path of least resistance. The `'throw' => false` setting is itself
  the root cause and is not something a reviewer would notice while reading a service.
- **Risk:** medium. Every occurrence is silent by construction: a green suite, a 200 response, and a
  database row that lies about what is in storage. It cannot be found by reading the failing path,
  because there is no failing path.
- **Trigger:** the next feature that writes to the `media` disk (or any object-storage disk).
- **Resolution:** two options for the follow-up to pick from — (i) flip `'throw' => true` on the
  object-storage disks and audit the callers that currently rely on a soft `false` (smallest change,
  but a blast radius that needs the audit first); (ii) add a thin `MediaStorage` wrapper whose `put()`
  is the only sanctioned entry point and always raises, plus an architecture test forbidding direct
  `Storage::disk('media')->put()` outside it. (ii) is the durable shape; (i) is the honest one-liner.
- **Owner:** platform / storage.
- **Status:** open (the two known callers are fixed; the class is not).

---

## E2E media storage is a local-disk stand-in, not a real object store (AH-053)

- **Where:** [`config/filesystems.php`](../apps/api/config/filesystems.php) (the `MEDIA_DISK_DRIVER`
  branch on the `media` disk), [`playwright.config.ts`](../apps/main/playwright/playwright.config.ts),
  [`global-setup.ts`](../apps/main/playwright/global-setup.ts), and the pin
  [`e2e-media-disk.spec.ts`](../apps/main/tests/unit/architecture/e2e-media-disk.spec.ts).
- **What we accepted (AH-053, 2026-07-27):** the `e2e-main` CI job provisions Postgres and Redis
  only. Combined with the silent-`put()` behaviour above, a Playwright logo leg would have stored
  nothing and passed — the dishonest green this arc exists to prevent. Rather than add MinIO to CI,
  `MEDIA_DISK_DRIVER=local` selects a local-filesystem branch of the `media` disk with `serve => true`,
  so `signedViewUrl()` keeps its real signing semantics instead of being special-cased for tests.
  Production is unaffected: the variable is unset everywhere else and the branch defaults to `s3`.
- **The gap:** the E2E leg proves the pipeline end-to-end — accept, sniff, re-encode, store, sign,
  render — but against a filesystem. It does **not** exercise S3 credentials, bucket policy, region
  routing, or the signed-URL implementation the production driver actually uses. A misconfigured
  bucket still reaches production unexercised by any automated gate.
- **A trap recorded so it isn't rediscovered:** with `serve => true` and no explicit `url`, the served
  route defaults to `/storage/{path}` — the same URI the stock `local` disk already registers, with a
  `.*` wildcard. First registration wins, so `storage.local` silently swallowed every
  `/storage/media/...` request, was handed `media/agencies/…`, found nothing, and 404'd. The signature
  still validated (it is computed over the URL, not the route), so the only symptom was a logo that
  never rendered. The E2E branch therefore serves from `/e2e-media`, and the architecture spec pins
  that it must not sit under `/storage`.
- **Trigger:** the first media bug that reaches production without a failing test, or any change to
  the storage driver / bucket configuration.
- **Resolution:** add a MinIO service container to the `e2e-main` job and point `MEDIA_DISK_DRIVER`
  at a real S3-compatible endpoint; the disk indirection already exists, so this is CI-config work
  plus deleting the local branch. Estimated effort: half a day.
- **Owner:** platform / CI.
- **Status:** open; the local branch is the deliberate interim, pinned by an architecture test.

## The email channel is not wired through notification preferences (AH-056)

- **Where:** [`JobPostedFanOutService::queueMail()`](../apps/api/app/Modules/Campaigns/Services/JobPostedFanOutService.php),
  [`NotificationType::CampaignJobPosted`](../apps/api/app/Modules/Notifications/Enums/NotificationType.php),
  and the preferences surface at
  [`NotificationPreferencesPage.vue`](../apps/main/src/modules/notifications/pages/NotificationPreferencesPage.vue).
- **What we accepted (AH-056, 2026-07-27):** the job-posted notification dual-emits — an in-app
  notification the creator CAN switch off, and an email they cannot. That asymmetry is not new to
  this chunk: the email channel has never been wired through preference reads platform-wide, so
  every transactional mail the platform sends today ignores the preferences table. Shipping the
  jobs-board fan-out did not fix it, and pretending otherwise in the UI would be worse than
  naming it.
- **The gap:** a rostered creator who does not want job emails has no self-serve way to stop them.
  The v1 containment is the Pennant flag (a global kill switch), the 50-per-run cap, and a
  recipient set restricted to creators who already have a working relationship with the agency —
  not consent, but not cold outreach either.
- **Trigger:** before any SECOND recurring creator-facing email ships, or on the first creator
  complaint about job-posted mail. Either one converts this from accepted to due.
- **Resolution:** read `notification_preferences` for the `email` channel inside the emission path
  (one shared guard, since every mailable needs it), expose the email toggles on the preferences
  page, and backfill defaults. Estimated effort: 1–2 days, most of it deciding the default and the
  transactional-mail exemption list.
- **Owner:** notifications.
- **Status:** open; accepted for the jobs-board arc, named in that review's Production posture.
- **Widened (AH-058, 2026-07-28):** chunk 4 inherits the same gap in three more places rather than
  opening a second entry for it. `CampaignApplicationNotifier` dual-emits `submitted`, `accepted` and
  `rejected`; the in-app leg reads the recipient's preference through `NotificationService` and the
  **mail leg does not**. The v1 containment is the same shape — a Pennant kill switch
  (`application_notifications_enabled`), plus recipient sets that are structurally narrow (an agency's
  own admins + managers; a creator who applied to this exact campaign). The resolution below is
  unchanged and now covers six types instead of one; the trigger is unchanged too, and chunk 4 does
  not meet it (these are answers to actions the recipient took, not recurring outreach).
- **Widened again (AH-083, 2026-08-19):** the two missing creator emails — the campaign-invite
  email and the debounced new-message email — inherit the same gap, deliberately, rather than
  opening a fourth entry. Both ship behind their own new kill switch
  (`missing_creator_mails_enabled`, default OFF), and **neither reads a per-type email preference**;
  a creator who wants the in-app row for one of these but not the email has no way to say so, same
  as every mail this entry already covers. This split is intentional, not an oversight: **AH-084 is
  the chunk that wires the channel** — reading `notification_preferences` for the `email` column
  inside the emission path — and this entry's own "Resolution" below is written generally enough to
  cover it once it lands; AH-083 does not attempt a narrower fix for just these two types.
- **Closed for every typed notification mail (AH-101, 2026-10-10):** one guard,
  [`NotificationService::isEmailEnabled()`](../apps/api/app/Modules/Notifications/Services/NotificationService.php),
  is now called at every typed mail site (assignment lifecycle, both message mails, the three
  application mails, job-posted), **after** each site's Pennant flag. The preferences page exposes an
  `email` cell for exactly those types. A scan-based architecture test fails on any new mail-sending file
  that is neither guarded nor on a reasoned allowlist. **Residual, named:** (1) the untyped / always-on
  mails stay unguarded by design (sign-up, password reset, invitations, the nudge, the digest, relation
  and contract mails); (2) the **agency-side inviter mails** (`draft_submitted`, `contracted`) are
  guarded but have **no UI**, and the verification-failed and resolution mails have no type at all;
  (3) the nudge has its own flag and ledger but no preference. Trigger for (2): the first agency user to ask
  to silence a creator-activity mail, or the AH-102 push chunk, whichever is first.

## Mail is queued INSIDE the state machine's transaction (`SendAssignmentNotifications`, AH-058)

- **Where:** [`SendAssignmentNotifications`](../apps/api/app/Modules/Campaigns/Listeners/SendAssignmentNotifications.php)
  (a **synchronous** listener — four `Mail::…->queue(...)` sites at `:97`, `:133`, `:189`, `:260`),
  reached from [`CampaignAssignmentStateMachine::commit()`](../apps/api/app/Modules/Campaigns/Services/CampaignAssignmentStateMachine.php),
  which dispatches `AssignmentTransitioned` **inside** its own `DB::transaction()` (`:612-637`).
- **What we accepted (AH-058, 2026-07-28):** `config/queue.php` sets `'after_commit' => false` on all
  four connections, so a mail queued inside an open transaction is visible to a worker
  **immediately** — before the commit. Every assignment transition therefore queues its mail from
  inside the transaction that has not yet committed. If that transaction rolls back, the creator (or
  the inviting agency user) has already been told about a transition the database never recorded.
- **Why it is named here and not fixed here:** this is precisely the defect class chunk 4's C1 ruling
  prevents on its own paths (every AH-058 emission runs **after** the transaction returns, and the
  accept rollback test asserts `Mail::assertNothingQueued()` plus zero notification rows). Fixing the
  pre-existing site means moving the event dispatch out of `commit()` — the platform's single status
  authority, on the critical path of every assignment transition in the app — which is a change with
  its own review, not a rider on an applications chunk. It is now **known and named** rather than
  latent, which is the difference this entry buys.
- **The gap:** a rolled-back transition can still have mailed. Nobody has reported it, because
  transition transactions rarely fail — the writes are small and the validation happens before them.
  That is luck holding, not a design.
- **Trigger:** **the next chunk touching the state-machine emission path.** Whoever opens
  `commit()` or `SendAssignmentNotifications` next owns this.
- **Resolution:** either dispatch `AssignmentTransitioned` after `commit()` returns (the C1 shape,
  and the shape `CampaignController::update()` already uses for its fan-out), or make the listener
  `ShouldQueue` with `afterCommit`. The first is preferable: it keeps the emission ordering visible at
  the call site instead of hiding it in queue config. Estimated effort: half a day plus a careful
  read of every transition test that asserts inside-transaction behaviour.
- **Owner:** campaigns.
- **Status:** open; named at AH-058, deliberately not fixed there.

## Jobs-board `ends_at` filter is non-sargable, and `ends_at` cannot lead an index (AH-056)

- **Where:** leg 5 of [`JobsBoardVisibility::visibleTo()`](../apps/api/app/Modules/Campaigns/Services/JobsBoardVisibility.php)
  (`ends_at IS NULL OR ends_at >= <UTC start of today>`), against the `campaigns` table's
  `(starts_at, ends_at)` composite index.
- **What we accepted (AH-056, 2026-07-27):** `NULL` means never-expires (kickoff Q4), so the leg
  cannot be written as a plain range predicate; and the only index covering `ends_at` has it in the
  trailing position, where it cannot lead. Every board query therefore filters `ends_at` outside the
  index. At current volume — a few dozen campaigns per agency — this is invisible, and adding an
  index for a query nobody has measured is the kind of speculative tuning this codebase avoids.
- **The gap:** the board's cost grows with total listed campaigns rather than with the caller's
  visible set. It shares this shape with AH-054's deferred partial index on `listed_on_jobs_board`.
- **Trigger:** volume — the first agency with a few hundred listed campaigns, or a board request
  appearing in slow-query logs. Same trigger as the AH-054 entry, and they should be resolved
  together.
- **Resolution:** a partial index on `(listed_on_jobs_board, status, ends_at)` filtered to listed
  rows, measured before and after. Estimated effort: an hour plus a migration.
- **Owner:** campaigns.
- **Status:** open; volume-triggered, per the AH-054 precedent.

## The job-posted fan-out shares the default queue (AH-056)

- **Where:** [`SendJobPostedNotificationsJob`](../apps/api/app/Modules/Campaigns/Jobs/SendJobPostedNotificationsJob.php)
  — no `$queue`, no `$connection`, framework-default retries.
- **What we accepted (AH-056, 2026-07-27):** one listing flip can enqueue up to 50 mailables plus
  the fan-out job itself onto the same default queue every other job uses. A burst of listings could
  therefore delay latency-sensitive work — a verification email, a message notification — behind a
  batch that nobody is waiting on. The alternative, a dedicated queue, means a second worker process
  to provision and monitor, and the platform runs exactly one.
- **The gap:** no queue isolation and no priority. The cap bounds each burst but not their frequency.
- **Trigger:** the first observed delay in transactional mail attributable to a fan-out burst, or the
  provisioning of a second worker for any other reason.
- **Resolution:** move the fan-out and its mailables to a `bulk` queue and give the worker a
  `--queue=default,bulk` priority order. Estimated effort: half a day including deployment config.
- **Owner:** platform.
- **Status:** open; accepted with the cap as the interim bound.

## The dev and E2E environments share one Redis queue, and `failed_jobs` is unusable as a signal (AH-059)

- **Where:** [`apps/main/playwright.config.ts`](../apps/main/playwright.config.ts) — the API
  `webServer.env` block overrides `DB_DATABASE=catalyst_e2e` and `MEDIA_DISK_DRIVER=local` but leaves
  `QUEUE_CONNECTION` alone, so an E2E run enqueues into the same Redis list
  (`REDIS_PORT=6380`, `queues:default`) that the developer's `pnpm dev` worker consumes.
- **What we found (AH-059, 2026-07-29, while investigating D2):** 158 rows in `failed_jobs` on the
  dev host, **every one of them** a stale `VerifyEmailMail` or `InviteAgencyUserMail` failing with
  `ModelNotFoundException` on `User` / `Agency` — models that existed in `catalyst_e2e` until
  `global-setup.ts`'s unconditional `migrate:fresh` deleted them, in jobs that outlived the database
  they belonged to. The newest batch failed six seconds after a dev worker started, draining a
  backlog left by an earlier Playwright run.
- **The gap:** two of them. (1) `failed_jobs` is **not a usable diagnostic signal** on a dev host — a
  real failure would be one row among 158 look-alikes, which is how a genuine mail bug could hide in
  plain sight during exactly the kind of eyes-on session that produced this finding. (2) A dev worker
  and an E2E run can process each other's jobs, so an E2E-enqueued mailable can execute against the
  developer's real database and vice versa. The DB isolation that exists (post-incident, 2026-07-08)
  does not extend to the queue.
- **Why it was recorded rather than fixed:** it surfaced inside an arc close-out chunk, and the fix
  changes the very environment that chunk's full Playwright board runs in. Ruled record-don't-fix by
  Pedram at the AH-059 plan-pause (Q10).
- **Trigger:** the next time `failed_jobs` is consulted as a diagnostic, or any work that touches the
  Playwright `webServer` env block.
- **Resolution:** add `QUEUE_CONNECTION=sync` (or a dedicated Redis database index) to the API
  `webServer.env` in `playwright.config.ts`, beside the `DB_DATABASE` override and under the same
  "NEVER remove this" comment, then flush the accumulated backlog once
  (`php artisan queue:flush`). Estimated effort: under an hour including a verification run.
- **Owner:** platform.
- **Status:** open; recorded at AH-059.

## No creator-facing `is_discoverable` control exists, and the flag never varies in production (AH-059)

- **Where:** `creators.is_discoverable` — read by the discover surfaces, and **not** read by the jobs
  board (AH-058 dropped that leg on the AH-051 ruling that a browsing preference is not an
  eligibility gate).
- **What we found (AH-059, 2026-07-29):** the column exists and is honoured where it is read, but
  **no surface anywhere lets a creator set it** — not the wizard, not the profile-edit page, not the
  creator settings. It is therefore at its default for every creator on the platform, which means
  every gate that consults it is, in production, a constant. A gate that never varies is a gate whose
  behaviour has never actually been exercised by a real user's choice.
- **The gap:** this is a **product** gap before it is an engineering one, and the product call is
  unmade: is discoverability a **creator-controlled** privacy setting (the creator decides whether
  agencies can find them cold), or an **admin-only** moderation lever (the platform decides who is
  surfaced)? The two answers imply different surfaces, different audit posture and different copy;
  building either without the decision would be guessing.
- **Trigger:** Pedram's product call, or the first support request from a creator asking not to be
  discoverable.
- **Resolution:** take the product decision first, then one chunk to build the surface it implies —
  a wizard/profile toggle with its own i18n and audit row, or an admin control on the creator-detail
  page. Either way the reading gates need no change.
- **Owner:** product (Pedram), then creators.
- **Status:** open; recorded at AH-059 (D7d) as a deliberately unmade product decision.

---

## Admin's `?connected=` creator filter has no supporting index (AH-079)

- **Where:** [`AdminCreatorController::index`](../apps/api/app/Modules/Creators/Http/Controllers/Admin/AdminCreatorController.php)
  — the `?connected=true|false` leg runs a correlated `EXISTS`/`NOT EXISTS` against
  `agency_creator_relations` for every row the outer `creators` query considers, filtered to
  `permitsMessaging()` (roster + non-blacklisted).
- **What we accepted (AH-079, 2026-08-18):** `agency_creator_relations` carries exactly two indexes
  ([`2026_05_14_100007_create_agency_creator_relations_table.php:113-119`](../apps/api/database/migrations/2026_05_14_100007_create_agency_creator_relations_table.php)):
  `unique_agency_creator (agency_id, creator_id)` and `idx_agency_creator_blacklisted (agency_id,
is_blacklisted)` — both lead with `agency_id`. Neither serves `WHERE creator_id = ?`, so the
  `whereColumn('agency_creator_relations.creator_id', 'creators.id')` correlation in the subquery
  scans without an index assist. No new index ships with this chunk — the same posture as the
  incomplete-creator-nudge query above and the AH-054/AH-056 precedents: a query nobody has measured
  against real volume, run from an admin-only, low-QPS surface (a platform_admin browsing a paginated
  list), where speculative tuning would be guessing.
- **Why the three cheaper predicates were rejected instead of just eating this cost anyway (the
  inventory's table, condensed):** (1) "any relation row exists regardless of status" is cheaper (no
  `is_blacklisted`/`relationship_status` filtering) but wrong — a `pending_request` or `declined`
  creator would show as connected, which is a materially different (and false) admin-facing fact,
  not a shortcut; (2) "roster status only, skip the blacklist leg" is cheaper still but reintroduces
  exactly the gap AH-051 exists to close — a blacklisted-rostered creator with an active row would
  read as connected when contact/messaging with it is closed; (3) a denormalised `creators.is_connected`
  boolean would be O(1) to filter but requires a write-path hook on every relation mutation (connect,
  disconnect, blacklist, un-blacklist, decline, re-request) across `AdminCreatorConnectionController`
  and every agency-side transition — real ongoing maintenance for a low-traffic admin list, and a second
  source of truth `permitsMessaging()` could silently drift from. The honest EXISTS was chosen because
  it can never drift from the single scope every other messaging-gate consumer shares.
- **Trigger:** volume — `agency_creator_relations` or `creators` growing to a size where this admin
  page's load time becomes noticeable (rule-of-thumb: tens of thousands of creators), OR the filter
  gaining traffic beyond occasional admin triage (e.g. an automated report running it on a schedule).
- **Resolution:** add a `creator_id`-leading index — likely `(creator_id, relationship_status,
is_blacklisted)` — sized to the `permitsMessaging()` predicate, and re-check the `EXPLAIN` for both
  the `EXISTS` and `NOT EXISTS` forms (the latter is typically the more expensive one to plan).
- **Owner:** creators/agencies, or whoever ships the next `agency_creator_relations`-scaling pass
  (shares a trigger class with the AH-054/AH-056 entries above).
- **Status:** open (deferred by design). Recorded in
  [admin-all-creators-filters-review.md](reviews/admin-all-creators-filters-review.md), 2026-08-18.

---

## The `age_min`/`age_max` creator filter has no supporting index (AH-088)

- **Where:** [`FiltersCreatorColumns::applyAgeFilters`](../apps/api/app/Modules/Agencies/Concerns/FiltersCreatorColumns.php)
  — compiles an inclusive age range into two `whereDate` bounds on `creators.date_of_birth`, applied by
  BOTH the agency roster list and the discovery list (the trait is shared, so the predicate is one
  implementation on two surfaces).
- **What we accepted (AH-088, 2026-08-27):** the additive-nullable `date_of_birth` column ships with no
  index at all
  ([`2026_08_27_110000_add_date_of_birth_to_creators_table.php`](../apps/api/database/migrations/2026_08_27_110000_add_date_of_birth_to_creators_table.php)),
  so an age-bounded query scans without an index assist. Same volume-trigger posture as the AH-054 /
  AH-056 / AH-079 entries: nobody has measured this against real volume, and at ship time the column is
  null for every one of the ~279 live creators, which makes any index guess worse than usually — the
  data distribution the index would be sized for does not exist yet.
- **One wrinkle worth flagging before the index is added:** `whereDate` wraps the column
  (`date_of_birth::date` on Postgres). On a real `date` column that cast is a no-op and a plain B-tree
  index remains usable, but if the column type is ever widened to `timestamp`, the same expression
  silently stops using a plain index and needs an expression index instead. The `date` type is load-
  bearing for more than age arithmetic.
- **Trigger:** volume — `creators` reaching a size where either list's load time becomes noticeable
  (same rule of thumb as AH-079: tens of thousands), OR the filter becoming a default rather than an
  occasional narrowing (e.g. a saved-search feature that always sends bounds).
- **Resolution:** a plain B-tree index on `creators.date_of_birth`, added once real birthdays exist so
  the planner has a distribution to work with; re-check `EXPLAIN` for the one-sided (`age_min` only)
  and two-sided forms, since a single-column index behaves differently for a half-open range.
- **Owner:** creators/agencies, or whoever ships the next `creators`-scaling pass (shares a trigger
  class with the AH-054/AH-056/AH-079 entries above).
- **Status:** open (deferred by design). Recorded in
  [creator-dob-age-review.md](reviews/creator-dob-age-review.md), 2026-08-27.

---

## The age filter excludes creators with an unknown age, with no way to opt out (AH-088)

- **Where:** the same [`applyAgeFilters`](../apps/api/app/Modules/Agencies/Concerns/FiltersCreatorColumns.php)
  predicate. SQL comparisons against `NULL` are never true, so ANY age bound silently drops every
  creator who has not entered a birthday.
- **What we accepted (AH-088, 2026-08-27):** the semantics are correct — an unknown age cannot honestly
  satisfy "21–35" — and they are pinned by a test rather than left implicit. But on the day this ships
  NO creator has a birthday, so an agency who touches either age input sees an empty roster and has no
  affordance explaining why. The mitigation is time: the field is a profile-floor member (D6), so
  creators backfill it on their next profile save.
- **Why no toggle now:** an "include creators with unknown age" checkbox is a third filter state
  (bounded / bounded-plus-unknown / unbounded) on a surface that already carries seven filters, and its
  value decays to zero as the backfill completes. Building it for a transient window — and keeping it
  forever afterwards — is the worse trade. It is named here so the decision is retrievable if the
  backfill stalls.
- **Trigger:** the backfill visibly stalling (a large share of active creators still without a birthday
  after a few months), or agency support traffic about empty age-filtered rosters.
- **Resolution:** either an explicit "include unknown age" bound modifier (`orWhereNull`), or an
  empty-state message on the roster that names the cause when an age bound is active and the result is
  empty — the cheaper of the two, and probably sufficient.
- **Owner:** agencies/roster.
- **Status:** open (accepted trade). Recorded in
  [creator-dob-age-review.md](reviews/creator-dob-age-review.md), 2026-08-27.

---

## A paginated index consumed as a `<select>` bit twice — now a house rule (CLOSED, AH-090)

- **Where:** any backend list endpoint built for a full-page data table, then reused by a
  `<select>`/filter picker that expects "give me everything" — the picker either doesn't ask for a
  second page, or asks and gets ignored.
- **What we accepted (AH-066, 2026-08-11; AH-085, 2026-08-19):** the same bug class has now landed
  twice, independently, in two different modules. **AH-066** — `InviteCreatorsDialog` and
  `AddCreatorsToPoolDialog` fetched one 100-row page of the creator roster and filtered
  client-side; the roster's own 100-row server cap meant any agency past that size had an
  unreachable alphabetical tail (76 of 176 creators, in the reported case). Fixed with
  server-side `?q=` search — right for a roster, which can run into the hundreds. **AH-085** —
  `BrandController::index` hardcoded `paginate(25)` and silently ignored every picker's
  `per_page: 100` entirely; five brand pickers (campaign create, campaign-list filter, pool
  create/edit, the blacklist dialog) lost every brand past the 25th alphabetically. Fixed with an
  unpaginated thin-projection endpoint (`?for=select`) — right for a brand list, which is
  agency-bounded and realistically dozens, not hundreds. Both fixes were correct for their own
  list's shape, and that is exactly the problem: **two different resolutions to the same root
  cause**, chosen per-site because no shared convention exists yet for "this index also feeds a
  picker."
- **Why no shared fix ships now:** two data points don't yet justify a platform-wide rule. AH-066
  and AH-085 needed opposite shapes (search vs. full-fetch) because roster and brand lists sit at
  genuinely different scales — a rule mandating one shape for both would have been wrong for one
  of them. What IS missing is not a single fix but a **decision procedure**: when a new list
  endpoint is about to back a `<select>`, someone has to consciously ask "search or full-fetch?"
  and currently nothing prompts that question — the default is silently copy-pasting whatever the
  page-1 `per_page: 100` pattern the last picker used, which is exactly how both bugs shipped.
- **Risk:** every list endpoint in the codebase that could plausibly back a future picker
  (campaigns, talent pools, agency members, contracts) is a candidate for the same silent
  truncation the moment someone wires a `<select>` to it without checking whether the endpoint
  actually returns everything requested.
- **Trigger:** **a third instance** of this exact class (a picker/filter silently missing rows
  past page one because the backing index paginates and the picker didn't handle it) — at either
  layer, any module. On the third hit, the fix graduates from "another per-site patch" to an
  actual **house rule**: either (a) a `docs/02-CONVENTIONS.md` entry naming the two allowed
  shapes for a picker-backing endpoint (bounded-scope → full thin-projection fetch;
  unbounded-scope → server-side search) and the scale threshold that picks between them, or (b) a
  lint/architecture-test guard that flags a `<select>`/`v-autocomplete` bound to a `brandsApi`-style
  `.list()` call without either an explicit unpaginated variant or a `q`/`search` param wired in.
- **Resolution:** deferred until the trigger fires — writing the rule off two data points risks
  guessing the wrong threshold or shape. Whoever lands the third instance should mine AH-066 and
  AH-085 for the actual decision factors (rows-per-agency-or-tenant order of magnitude; whether
  the list is user-generated/unbounded or operator-created/bounded) rather than re-deriving them.
- **Owner:** whoever ships the third instance, or a deliberate audit pass if none has surfaced by
  the time a related sprint (e.g. any picker/filter chunk) has headroom.
- **Discharged (AH-090, 2026-08-27) — via option (a), the conventions entry.** The third occasion
  arrived, but **not as a third bug**: AH-090 needed a NEW picker (the automation rule's target
  agency) and the question the trigger was waiting for — "search or full-fetch?" — got asked
  deliberately for the first time, at plan time, instead of being answered by copy-paste. The
  agency list is operator-bounded (dozens), so it took AH-085's shape: an unpaginated
  `?for=select` thin projection. That the decision procedure had to be re-derived in conversation
  is precisely what the entry predicted, so the rule is now written down rather than re-derived a
  fourth time: [`02-CONVENTIONS.md` §3.5](02-CONVENTIONS.md) states the shape (a picker never
  reads a paginated index; `per_page=1000` is the same bug with a later boundary), the two
  obligations (a completeness test past the DEFAULT page boundary — a five-row test proves nothing
  about pagination; and the projection's exclusions stated in its doc row), and the AH-066
  exception. The reviewer prompt the entry asked for is the
  [`security/tenancy.md` §6](security/tenancy.md) checklist line.
- **Option (b), the lint/architecture guard: DECLINED, on its own merits.** Priced during AH-090's
  plan pause and rejected as theatre for three reasons. It would be **green by construction** — the
  only picker it could see at write time is the one being written to satisfy it, so it would ship
  passing and prove nothing. It is **bypassed by the idiom it targets**: AH-085's actual bug was a
  named `per_page` constant flowing into `.list()`, which no realistic static rule distinguishes
  from a legitimate paginated table read. And it would **false-positive on the two AH-066 pickers**,
  which correctly read paginated endpoints with server-side search — leaving whoever runs into it
  the choice of suppressing the rule or rewriting working code, which is how a guard gets deleted.
  A convention a reviewer reads beats a test that cannot fail.
- **Status:** CLOSED, 2026-08-27 (AH-090). Opened from
  [adhoc-changes-log.md](reviews/adhoc-changes-log.md) AH-085, 2026-08-19. What remains open is
  **not** this class but its inverse — no mechanism finds the pickers that already exist. The
  audit of every list endpoint that could plausibly back a future picker (the Risk line above)
  was NOT performed by AH-090 and is not claimed: the rule governs new pickers from here, and
  a pre-existing silent truncation would still be found only by a user reporting missing rows.

---

## AH-091 (Agency Files library, chunk A) — four named deferrals

- **Where:** the Agencies module ([`apps/api/app/Modules/Agencies`](../apps/api/app/Modules/Agencies)) — `AgencyFile` / `AgencyFileUploadService` / `AgencyFileController` / `AgencyFilePolicy`, plus the agency-SPA `Files` surface ([`apps/main/src/modules/files`](../apps/main/src/modules/files)).
- **What we accepted in AH-091 (August 27, 2026):** a standalone, tenant-scoped document library — upload, list, delete, per-agency, S3-backed with signed reads. No campaign linkage, no creator visibility, no folders, no preview (chunk A's deliberate "not-Drive" fence — chunk B owns campaign attachment + creator opt-in visibility). Four discrete deferrals ride it:
  1. **The six existing signed-read call sites do not force `Content-Disposition: attachment` (D4's scope fence).** AH-091 sets `attachment` for its OWN signed reads only (`AgencyFileUploadService::signedDownloadUrl` — asserted by parsing the actual `response-content-disposition` query parameter, not just the calling intent). The inventory's finding stands unfixed elsewhere: portfolio media, campaign/relationship message attachments, offer attachments, contract attachments, and brand/agency logos all mint signed GETs without forcing a download disposition — an HTML-typed object served inline from the bucket's domain remains the platform's classic footgun on those six surfaces. **Triggered by** a platform-wide signed-read hardening pass, OR the next surface that (like this one) is a documents-not-media library where inline rendering is actively the wrong UX. **Resolution:** thread the same `ResponseContentDisposition` param through each of the six `signedViewUrl`-style helpers; low-risk (additive query param, no behavior change for consumers that don't read it) but six call sites, hence its own chunk rather than a drive-by here.
  2. **No aggregate byte/count quota per agency (D7's named-unbuilt).** Chunk A enforces a per-upload 25 MB cap and nothing else — an agency can upload an unbounded number of files. A per-agency file-COUNT cap was considered and rejected at plan time: it bounds nothing that matters (an agency could still exhaust storage with a handful of large files under the count cap), ignores orphaned/never-attached files, and would need both atomicity (a race between two concurrent uploads both passing a stale count check) and a tier/plan rule that does not exist yet. **Triggered by** a storage-economics or abuse signal (a real agency's aggregate usage, or a demonstrated abuse pattern) — not a hypothetical. **Resolution:** an aggregate byte-quota (sum of `size_bytes` across non-deleted rows) checked atomically at `completePresignedUpload`, tied to whatever tier/plan concept exists by the time the trigger fires.
  3. **No Playwright E2E spec for the Files surface itself; the full suite's nav-traversal is the only new-nav-item receiver.** The full existing Playwright board was run (green) to confirm the new "Files" nav entry doesn't regress any spec that enumerates the agency sidebar, but no NEW spec drives the presigned upload → list → download → delete round-trip end-to-end. Chunk A's Pest suite pins the same round-trip at the API layer (including the real local-disk `MEDIA_DISK_DRIVER` path) and the Vitest suite pins the SPA's upload dialog + list page against a mocked API — the actual "does a browser-uploaded file really land in S3 and really download" leg is untested. There is also **no missing-receiver mechanism**: if a future chunk adds an eighth agency-shell nav item without a matching E2E assertion, nothing flags the gap — the same class of silent-miss the picker-completeness debt above named for a different surface. **Triggered by** chunk B (campaign attachment — a materially higher-stakes surface once creator visibility is in play) OR a broader push to close the "every new nav item gets one E2E leg" gap generally. **Resolution:** one Playwright spec driving init → PUT-to-MinIO/local-disk → complete → list → delete against the real (non-mocked) three-call flow.
     **Partially addressed by chunk B (AH-092, S8), August 27, 2026 — extended, not closed.** `creator-jobs-board.spec.ts` gained a render-only leg: `seedListedJob`'s new `attachments` option seeds an `AgencyFile` + `CampaignAttachment` pair directly via factories (not the presigned-upload flow — that gap is exactly this debt item), and the leg asserts the visible file's name renders on the creator's job-detail page while the not-visible one's does not. The download-click was evaluated per the plan's Q3 gate and found **infeasible in this environment, not merely undone**: `playwright.config.ts` forces `MEDIA_DISK_DRIVER=local` for the whole E2E run (the same override this debt item's own "real local-disk `MEDIA_DISK_DRIVER` path" phrase refers to), and `AgencyFileUploadService::signedDownloadUrl()` returns `null` unconditionally unless the `media` disk resolves to an `AwsS3V3Adapter` — so every signed-download URL is `null` in Playwright today, agency-side and creator-side alike, and there is no missing receiver to click through; a click assertion here would be dead code asserting `null` never appears. The blocking mechanism is therefore the same one this debt item already names (`MEDIA_DISK_DRIVER=local` in the E2E webServer env), not a new fact chunk B discovered — hence the extension in place rather than a fifth list item. **Still open:** the full init → PUT → complete → list → **download** round-trip against a real S3-shaped adapter (MinIO in CI, per the resolution above) remains undriven for both the agency-side list and this creator surface.
  4. **The MIME-allowlist extraction stopped at the constant, not the three-call flow (D2's scope fence, restated as debt).** `AttachmentMimeTypes` now centralizes the shared MIME set (six consumers import it byte-identically: `MessageAttachmentUploadService`, `RelationshipMessageAttachmentUploadService`, `AssignmentOfferAttachmentUploadService`, `AssignmentContractUploadService` pending its own migration, `AgencyFileUploadService`, plus the portfolio uploader once audited), but the actual `initiatePresignedUpload` → `completePresignedUpload` → `signedViewUrl` three-call flow is still hand-duplicated per service — AH-091 makes it the sixth copy, following the `AssignmentContractUploadService` template rather than a shared base. **Triggered by** a seventh presigned-upload surface, or a deliberate consolidation sprint once the flow's per-surface variance (re-encoding vs. not, image-only vs. document, campaign-keyed vs. agency-keyed) is fully enumerated and provably reconcilable into one parameterized base class. **Resolution:** extract a shared `PresignedUploadService` base (or trait) once the trigger fires; premature now risks forcing today's six divergent surfaces into a shape that doesn't actually fit all of them.
- **Owner:** a platform-wide signed-read hardening pass (1); a storage-economics/abuse trigger (2); chunk B or an E2E-coverage push (3); a seventh presigned-upload surface or a consolidation sprint (4).
- **Status:** open (by design). Surfaced + deliberately deferred by AH-091, August 27, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## AH-092 (Campaign attachments from the Files library, chunk B) — the attach/soft-delete race (Q1, named as debt)

- **Where:** `apps/api/app/Modules/Campaigns/Http/Controllers/CampaignAttachmentController.php::store()` (the `firstOrCreate` attach path) and `apps/api/app/Modules/Agencies/Http/Controllers/AgencyFileController.php::destroy()` (the `hasAttachments()` 409 guard, now a real query per chunk B).
- **What we accepted (August 27, 2026, plan-pause Q1):** a concurrent `POST .../attachments` and a library-file soft-delete could theoretically interleave between `hasAttachments()`'s read and the file's `UPDATE ... deleted_at = …` — the `agency_file_id` `restrictOnDelete` FK guards a HARD delete, not a soft one, so it cannot see or block a soft-delete in flight. The window is narrow (one agency operator, on their own file, needing two requests to land on opposite sides of one `SELECT`/`UPDATE` pair) and the 409 guard already blocks it in the overwhelming common case (sequential requests). Closing it fully needs a row lock spanning two different resources (the file row and the new attachment insert) — disproportionate to a window this small, so it is named rather than closed, exactly as the inventory recommended.
- **Why the worst case is "unreachable-or-harmless", verified rather than assumed:** if the race is lost, the result is an active `campaign_attachments` row referencing a soft-deleted `AgencyFile`. A model-layer probe against a real (Pest/SQLite) database confirmed `$attachment->agencyFile` resolves to `null` in this state — `AgencyFile`'s global `SoftDeletes` scope excludes the trashed row from the `belongsTo` lookup, with no `withTrashed()` anywhere in the relation chain. D4's `CampaignAttachment::scopeCreatorVisible()` requires `whereHas('agencyFile')`, so the dangling row is invisible to both creator surfaces (assignment detail and Jobs Board job detail) the moment the race resolves — confirmed harmless there. The SAME probe surfaced that the agency-side `CampaignAttachmentController::index()` was NOT harmless as first drafted: it eager-loads `agencyFile` and `CampaignAttachmentResource` dereferences it unconditionally, so an unfiltered dangling row would 500 the agency's own attachments list, not merely display a stale row. **Fixed in this chunk, not deferred:** `index()` now filters out any attachment whose `agencyFile` resolved to `null` before building the resource collection, giving the agency side the identical "invisible, not an error" posture the creator scope already had — pinned by a dedicated regression test (`CampaignAttachmentApiTest.php`, "omits an attachment whose file was soft-deleted underneath it") that reproduces the dangling row by bypassing the guard at the model layer, the same technique the plan sanctioned for the creator-side scope test. What remains open below is only the race's window itself (the row's existence), not a crash on top of it.
- **Triggered by:** an actual production sighting of the interleaving (not a hypothetical) — one agency operator, two near-simultaneous requests against the same file.
- **Resolution when triggered:** a transactional attach-with-lock — `AgencyFile::query()->lockForUpdate()` in `CampaignAttachmentController::store()` before its `firstOrCreate`, and the same lock already implicit in `AgencyFileController::destroy()`'s guard-check + delete — serializing attach against delete on that one file's row. Cheap in code; the cost is a real (if small) throughput hit on concurrent attach traffic for the same file, which is why it is not built ahead of the trigger.
- **Status:** open (by design). Surfaced + deliberately deferred at AH-092's plan-pause, August 27, 2026 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## AH-099 (Creator app token auth, backend) — sessions outlive suspension; tokens do not (Q6)

- **Where:** [`AuthService::evaluateGates()`](../apps/api/app/Modules/Identity/Services/AuthService.php) (the suspension check runs at **login time only**) and [`AccountLockoutService::escalate()`](../apps/api/app/Modules/Identity/Services/AccountLockoutService.php) (the **single** site in the codebase that suspends a user — verified by search in AH-099's read pass; every other `suspended` hit is agency/2FA-enrolment state, not user suspension).
- **What we accepted (2026-10-06, plan-pause Q6):** a user who is suspended while holding a live cookie session **keeps that session** until it expires or they log out — no code path kills `sessions` rows on suspension. This is the pre-existing web behaviour, and AH-099's centre is "web byte-identical", so changing it inside this chunk was the one thing the chunk could not do.
- **The asymmetry AH-099 created, deliberately:** the **token path is stricter than the session path.** A suspended creator's bearer token is refused at use time (`CreatorTokenGuard` re-checks `isSuspended()` on every request — Q2) _and_ revoked at the suspend site (`escalate()` deletes the user's tokens — D3). So after AH-099 the same suspended user is locked out of the app but not out of an already-open browser session. Correct for the new surface; the session half is this entry.
- **Triggered by:** **when an admin suspend-user surface ships, session revocation ships with it.** (Today `escalate()` is the only suspend site and it is automated — the 24h failed-login escalation. A human-initiated suspend is a different intent — "cut this user off now" — and must not leave a live session; that is why the trigger is the admin surface rather than a date.)
- **Resolution:** at the suspend site(s), `DB::table('sessions')->where('user_id', $user->id)->delete()` (session driver is `database`) alongside the existing `$user->tokens()->delete()`; one Pest case per site proving a live session 401s afterwards. Effort: ~half a day including the admin surface's own §5.34 cases.
- **Owner:** identity.
- **Status:** open (by design). Surfaced + deliberately deferred at AH-099's plan-pause, 2026-10-06 ([ad-hoc log](reviews/adhoc-changes-log.md), [review](reviews/creator-app-token-auth-review.md)).

---

## AH-099 (Creator app token auth, backend) — token lifecycle deferrals: pruning, device table, refresh, abilities, `last_used_at`

- **Where:** `personal_access_tokens` (stock Sanctum table, empty at AH-099 close), [`config/sanctum.php`](../apps/api/config/sanctum.php) (`expiration`), [`CreatorTokenGuard`](../apps/api/app/Modules/Identity/Guards/CreatorTokenGuard.php), [`AuthService::issueToken()`](../apps/api/app/Modules/Identity/Services/AuthService.php).
- **What we accepted (2026-10-06):** five named deferrals ride the v1 token posture (global 90-day ceiling + the D3 revocation set as the real control):
  1. **No pruning of expired tokens.** An expired token is _refused_ at use time but its row stays. Zero callers exist until AH-100, so there is nothing to prune yet. **Triggered by** the first production row count that matters (suggest: re-read `select count(*) from personal_access_tokens` at the first app-store release + 90 days). **Resolution:** schedule `sanctum:prune-expired --hours=24` daily in the existing scheduler.
  2. **Tokens accumulate one-per-login with no device table.** Each successful `POST /auth/token` mints a new `creator-app:{ios|android}` token; a creator who signs in twice on one phone holds two. The name is per-platform, not per-device, and there is no "your devices" list or per-device revoke UI. **Triggered by** AH-100+ (the device-registration / push chunk), which needs a device identity anyway. **Resolution:** a `devices` table keyed to the token, replacing the name-prefix convention.
  3. **No refresh tokens.** Expiry + revocation is the v1 posture: at day 90 the creator signs in again. **Triggered by** a real complaint about forced re-login, or a shorter ceiling being wanted. **Resolution:** a rotating refresh-token pair with the access token on a short TTL — a design chunk of its own.
  4. **No ability scoping.** Tokens are minted with `['*']` — a full-account token, equivalent to the creator's cookie session. **Triggered by** any surface that should be reachable by a _narrower_ credential (a read-only widget, a share extension). **Resolution:** named abilities at mint + `ability:` middleware on the narrow surfaces.
  5. **`last_used_at` is a write per bearer request.** Sanctum's guard stamps it (kept on purpose — the future device list needs it). A polling client therefore causes one `UPDATE personal_access_tokens` per request. **Triggered by** DB write-load attributable to it, or the app polling faster than ~1/min per user. **Resolution:** add `'last_used_at' => false` to `config/sanctum.php` (the key is not published today; `IdentityServiceProvider` reads `config('sanctum.last_used_at', true)`, so adding it is a one-line switch), or throttle the stamp (e.g. only when older than 5 minutes).
- **Owner:** identity (1, 3, 4, 5); the device/push chunk (2).
- **Status:** open (by design). Surfaced + deliberately deferred at AH-099, 2026-10-06 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## AH-102 (push notifications) — standing items opened by the build

- **Where:** [`apps/api/app/Modules/Notifications/Push/`](../apps/api/app/Modules/Notifications/Push/), `user_push_tokens`, the `lang/*/push.php` files, `apps/main/capacitor.config.*`.
- **What we accepted (2026-10-10):**
  1. **R-7 — a full `cap sync` before Stage 5 hazards iOS. RESOLVED at the iOS wiring (`0d51aed9`, 2026-10-11).** The hazard was a full sync adding the Firebase SDK to the iOS project without a `GoogleService-Info.plist`. The plist, the Push entitlement, the AppDelegate forwards and the SwiftPM symlink option are now committed, so a plain `npx cap sync` is safe again. Two new things to know: `cap sync ios` writes an **absolute-path** symlink under `ios/App/CapApp-SPM/symlinks/` (gitignored; regenerated by every sync), and a stale Xcode build cache once built the app **without** Firebase and still reported success (see the device-walk doc, §6).
  2. **Expired-PAT pruning interacts with `user_push_tokens`.** The AH-099 "no pruning" item (above) stays open. A token row is _not live_ once its PAT is expired (`liveQuery()` checks `expires_at` and the 90-day age), so an expired row never receives a push; but the row stays until `sanctum:prune-expired` deletes the PAT, whereupon the FK **cascade** removes it. So scheduling the prune is safe for push and is also what keeps `user_push_tokens` from accumulating dead rows. **Resolution:** the same scheduled prune as AH-099 item 1.
  3. **Delivery is untracked until AH-102b.** `PushDeliveryRecorder` logs outcomes (never the token or the text) and invalidates dead tokens; there is no `push_deliveries` table, so "did this creator get it?" is not answerable from the database. **Resolution:** AH-102b. **RESOLVED (AH-102b, 2026-10-12, local; pending the push): `push_deliveries` records every send attempt, 90-day retention, two admin pages read it. The call sites outside the recorder (`push:test`) deliberately do not write rows.**
  4. **The FCM error taxonomy is from Google's documentation, not verified against the live API.** A token is killed only on an explicit vendor signal (`UNREGISTERED`, or `INVALID_ARGUMENT` naming the registration token); everything ambiguous is `rejected`/`config_error`, never a token kill. **Triggered by** the first real `push:test`. **Observed 2026-10-11 (Android walk):** `UNREGISTERED` after an uninstall (after two more sends that FCM still accepted, so invalidation lags the uninstall by a few sends) maps to `token_invalid` and invalidates the token; no retry, no failed job. `INVALID_ARGUMENT`, `SENDER_ID_MISMATCH`, `QUOTA_EXCEEDED` and the 5xx cases were **not** observed. **Resolution:** the rest stay documentation-derived; adjust the map if a live code ever differs.
  5. **`lang/*/push.php` ×24 are machine-quality translations, not native-reviewed.** Short, name-after-a-colon copy keeps inflection out of it, but a native speaker has not read them. **Resolution:** the same review pass as the other machine-translated catalogs.
  6. **R2 rider (`creator-detail.spec.ts:64`) — DIAGNOSED AND FIXED (`8c7d3318`).** Cause: on a cold Vite dependency cache, Vuetify components that live only in lazy route chunks are first discovered mid-run; each discovery re-optimizes dependencies and force-reloads the page (`[vite] optimized dependencies changed. reloading`), which drops the in-flight row click (the failing trace shows `isObject is not a function` from a half-swapped `.vite/deps` chunk and a second navigation to `/roster`). It is **not** the hydration race the plan hypothesised. Reproduced on a cold cache 3 of 3 (first iteration), 0 of 29 on a warm cache. Fix: 14 modules added to `optimizeDeps.include` in `apps/main/vite.config.ts` (the mechanism that file already documents); break-revert: original config fails the first cold iteration, fixed config passes, restored config passes. The same cause explains `creator-wizard-happy-path.spec.ts:91` (VAutocomplete discovered at that moment; flaked once before the fix, 0 times after). **Residual:** any NEW page that introduces a Vuetify component not in that list reintroduces the reload on a cold cache; a cheap guard would be a script that diffs the components imported under `src/` against the list. **Not fixed, only recorded:** `apps/admin/vite.config.ts` has the same pattern and `admin-sign-in.spec.ts:69` flaked once locally (passed on retry); it was not diagnosed.
  7. **`2fa-enrollment-and-sign-in.spec.ts:93` is marginal on a slow machine.** **Superseded by the diagnosed row below** ("`2fa-enrollment-and-sign-in.spec.ts:93` waits 5 s for a request that bcrypts ten recovery codes"). Original note: it takes ~26 s of its 30 s timeout even warm and in isolation, and as the **first** test of a cold full run it timed out twice then passed on retry 2. Not caused by AH-102.
  8. **The admin Playwright suite reuses a long-running dev Vite on :5174.** With `reuseExistingServer: !CI`, a developer's stale admin Vite (proxying to :8000, not the E2E API on :8001) makes both admin specs fail deterministically. Stop it before running the admin suite locally.
  9. **(Checkpoint B) No Android settings deep-link from the denied state.** `@capacitor-firebase/messaging` offers none, so the settings row explains in text instead of showing a button. **Resolution:** a small native settings-opener (a plugin or a few lines in `MainActivity`) if the device walk shows the text is not enough.
  10. **(Checkpoint B) `firebase/messaging` is aliased to a stub in `apps/main/vite.config.ts`.** The plugin's web half imports the optional peer; the alias keeps the Firebase web SDK out of the bundle (verified: no Firebase strings in `dist`, a 2 KB stub chunk). **Triggered by** ever shipping push on the web (it would need the real peer and the alias removed). **Resolution:** none needed while push is native-only.
  11. **(Checkpoint B) FCM auto-init off is unverified on a device (R-8).** The manifest keeps it off so no token exists before consent. If E3 item 12 shows `getToken()` or rotation misbehaving, the fallback is default auto-init (drop the meta-data and its spec) and a note for the AH-105 privacy checklist. **Walked 2026-10-11:** no token before consent, `getToken()` mints after it, `pm clear` + re-accept leaves one live row. **Still unverified:** that a token rotation fires `tokenReceived` and re-POSTs once (not forceable on the device). **Accepted as a known gap (Pedram, 2026-10-11):** it is self-healing in production. A rotated token that never re-POSTs goes `UNREGISTERED` on the next send and is invalidated (observed for the uninstall case in the same walk), and the daily upkeep re-POST registers the new one.
  12. **(Checkpoint B) Gradle needs JDK 21.** The system default on the dev machine is JDK 25, which Gradle 8.14 rejects (`Unsupported class file major version 69`). Build with `JAVA_HOME` pointing at a 21.
  13. **(Android walk) A cold-start push tap was lost to the router's first navigation. FIXED (`72afb8ae`).** `pushTapRouting.ts` now waits for `router.isReady()`. **Residual:** a tap on a signed-out device still ends at sign-in (the destination is not remembered across sign-in); per-type destinations are AH-103.
  14. **(Android walk) The matrix still shows Push toggles as on while the OS permission is blocked.** The preference is the user's intent and survives granting later, but the toggle does not say it has no effect now (only the banner at the top does). **Resolution:** a caption or dimmed state if it confuses; not done.
  15. **(Android walk) A pending `pm clear`/reinstall without sign-out leaves a live server row for a dead token** until the next real send returns `UNREGISTERED` (the first sends after an uninstall are still accepted). Harmless, self-cleaning; recorded so nobody reads it as a leak.
  16. **(Checkpoint B) `admin-sign-in.spec.ts:69` is the one remaining undiagnosed flake** (failed once and passed on retry in the local run and in CI at Checkpoint A; **it flaked again, and passed on retry, in both CI runs at Checkpoint B's push (`9dd7f167`, `e2501352`): the URL stays on `/sign-in` after submit, at line 106. Three CI runs in a row, so it is no longer a one-off: diagnose it before it hides a real sign-in regression**). **DIAGNOSED AND FIXED in AH-102b C0.2 (`30b5894c`): the Vite pre-bundle list was missing `VProgressLinear` (see the re-close at the "Residual Playwright-retry flakiness" row); the "not settled" caveats and the CI-tally check are stated there.** `creator-wizard-happy-path.spec.ts:91` is covered by item 6's root cause (0 flakes after the fix).
  17. **(iOS walk) The sign-in survives deleting and reinstalling the app.** Found 2026-10-11 on a real iPhone: after Delete App and a reinstall from Xcode the creator was still signed in (the bearer token lives in the iOS Keychain, which iOS keeps across an app delete; Android clears it). **Consequences:** a reinstalled, handed-on or sold phone comes back signed in as the previous creator, and the old push token row stays live on the server (the same orphan as item 15). **Resolution:** record a first-launch-since-install marker in app storage (which iOS does clear on delete) and wipe the Keychain session when it is missing. Not done; decide before the first iOS store build. **BUILT 2026-10-20 as AH-103d** (full loop; code complete, break-reverted, device walk with Pedram pending; rides TestFlight build 3): the wipe goes through `logout()`, which runs `nativeLogout()` verbatim, so the server token and push row are revoked too; the one-time sign-out of testers on build 3 is accepted. Closed for the online reinstall; the residuals are the rows under "AH-103d (reinstall marker)" at the end of this file. See [`reviews/reinstall-marker-review.md`](reviews/reinstall-marker-review.md) and [`reviews/biometrics-inventory.md`](reviews/biometrics-inventory.md) §9.
- **Owner:** notifications (1, 3, 4, 5, 9, 11); identity (2); platform (6, 7, 8, 10, 12, 13).
- **Status:** open (by design). Surfaced at AH-102 Checkpoint A, 2026-10-10 ([ad-hoc log](reviews/adhoc-changes-log.md)).

---

## `2fa-enrollment-and-sign-in.spec.ts:93` waits 5 s for a request that bcrypts ten recovery codes (pre-existing; found at AH-102)

- **Where:** [`apps/main/playwright/specs/2fa-enrollment-and-sign-in.spec.ts`](../apps/main/playwright/specs/2fa-enrollment-and-sign-in.spec.ts) line 176 (`recoveryCodesDisplay` `toBeVisible()` at Playwright's default 5 s `expect` timeout) against `POST /auth/2fa/confirm` → `TwoFactorEnrollmentService`, which calls `TwoFactorService::hashRecoveryCode()` ten times. That method pins the `bcrypt` driver, so `BCRYPT_ROUNDS` (default 12) sets the cost.
- **What happens:** on a slow or loaded host the confirm request takes longer than 5 s and the spec fails. Measured 2026-10-11: `/2fa/confirm` took **7.2 s**, the spec failed 3 of 3 alone and 2 of 2 on `origin/main` (`6e827e40`), so it predates AH-102 and does not touch it. With `BCRYPT_ROUNDS=4` it passes, but at 29.7 s of the 30 s test timeout, so the test is also near its own limit (see AH-102 item 7). CI passes it at the default timeouts. Detail in [`push-notifications-review.md`](reviews/push-notifications-review.md) §23.
- **What we accepted:** nothing was changed. No spec, timeout or config edit, and no `BCRYPT_ROUNDS` override was committed.
- **Triggered by:** the spec failing on a slower CI runner, or any local run on a loaded machine.
- **Resolution (pick one):** (a) the E2E API `webServer.env` in `apps/main/playwright.config.ts` sets `BCRYPT_ROUNDS=4`, like `phpunit.xml` does for tests (needs the same "test-performance-only" caveat the phpunit comment carries, and a decision on whether recovery-code hashing should honour it); (b) give the spec a longer `expect` timeout on that one assertion and a per-test `test.setTimeout`; or (c) lower the recovery-code count or cost in production, which is a security decision and not a test fix.
- **Owner:** platform (identity for option c).
- **Status:** **E2E half RESOLVED (AH-102b C0.2b, `9197cd0b`, 2026-10-12):** option (a) was applied in both `apps/main/playwright.config.ts` and `apps/admin/playwright.config.ts` (the admin `admin-mandatory-mfa-enrollment.spec.ts:82` fails by the same mechanism: 5,768 ms in the CI trace, with a break-revert showing that removing the line fails both suites under `BCRYPT_ROUNDS=13`). **Production half open and not fixed:** see "Production 2FA confirm takes about 3.7 s" under the AH-102b items below.

---

## AH-100 (Creator app client) — pre-existing English / wrong-language values in `auth.json` and `availability.json`

- **Where:** `apps/main/src/core/i18n/locales/*/auth.json` and `*/availability.json`.
- **What we found (2026-10-06, while adding AH-100's keys):** several locales carry English values
  under translated keys (for example fi `"Edellinen month"`). `hr` and `sl` contain Czech text, and
  `bg` mixes languages. AH-100's own new keys are real MT ×24, checked non-English in every non-`en`
  locale. The older values were **not** touched: fixing them is a separate translation pass, and
  mixing it into this chunk's diff would hide the new keys.
- **Triggered by:** the next i18n sweep, or any creator-facing change to these two files.
- **Resolution:** run the AH-100 non-English check across every existing key in both files, then
  re-translate the hits (the flaky 10 first). About half a day with review.
- **Owner:** frontend / i18n.
- **Status:** open. Surfaced at AH-100, 2026-10-06 ([review](reviews/creator-app-client-shell-review.md)).

---

## AH-100 (Creator app client) — native theme follow-ups: subtle-fill alphas, tertiary contrast, no light theme

- **Where:** [`packages/design-tokens/src/native.ts`](../packages/design-tokens/src/native.ts) and `native.css`.
- **What we accepted (2026-10-06):**
  1. **The `status-*-subtle` fills use a uniform 16% alpha.** The Figma export drops opacity, so the
     value is an approximation chosen at build time, not one taken per node. **Triggered by** AH-100b's per-frame
     design-context passes. **Resolution:** take the exact alphas from the node data and update
     the TS and CSS together (the lockstep spec pins them).
  2. **`text/tertiary` `#6e6e76` meets AA-Large only:** 3.9:1 on the canvas, 3.4:1 on the surface
     and 3.1:1 on the raised surface. Figma's value is kept as designed. **Triggered by** any
     tertiary text used for body-size content. **Resolution:** keep it to large or non-essential
     text, or raise it in Figma first.
  3. **The app is dark-only (Q6).** The theme toggle is hidden on native, and no light native
     palette exists. **Triggered by** a design for a light app theme. **Resolution:** a
     `nativeLight` palette, plus deciding whether the toggle returns on native.
- **Owner:** frontend / design.
- **Status:** open (by design). Surfaced at AH-100, 2026-10-06 ([review](reviews/creator-app-client-shell-review.md)).

---

## AH-100 (Creator app client) — app build toolchain and placeholder assets

- **Where:** `apps/main/ios/`, `apps/main/android/`.
- **What we accepted (2026-10-06):**
  1. **Android needs JDK 21.** The Capacitor 8 template's Gradle 8.14.3 fails on JDK 25 ("Unsupported
     class file major version 69"), and both the system JDK and Android Studio's bundled JBR on the
     dev Mac are 25. Workaround (review §9): set Android Studio's Gradle JDK to 21, or
     `brew install openjdk@21`. **Triggered by** a Capacitor/Gradle release that supports JDK 25.
     **Resolution:** bump Gradle in `android/gradle/wrapper` and drop the note.
  2. ~~**Icons and splash are Capacitor's placeholders,** and the Android splash is white.~~
     **Closed at AH-100b (2026-10-08):** the real icon and a dark splash ship for both platforms,
     reproducible through `assets:generate`. Store-listing assets remain AH-105's.
  3. **The Android shell is verified as a build only.** The x86_64 emulator did not finish booting on
     the dev host, so the first Android visual check is Pedram's walkthrough.
- **Owner:** mobile.
- **Status:** open. Surfaced at AH-100, 2026-10-06 ([review](reviews/creator-app-client-shell-review.md)).

---

## AH-100b (Creator app Figma passes) — what the passes left open

- **Where:** [`creatorNative.css`](../apps/main/src/modules/creators/layouts/creatorNative.css),
  [`onboardingNative.css`](../apps/main/src/modules/onboarding/layouts/onboardingNative.css),
  `apps/main/scripts/app-icon-*.mjs`,
  [`useIdleTimeout.ts`](../apps/main/src/modules/auth/composables/useIdleTimeout.ts).
- **What we accepted (2026-10-08):**
  1. **The frames' copy-bearing and behaviour-bearing parts are not built** (reading-progress bar,
     All/Unread filter, search fields, "To reach 100%", invitation detail rows and the rest). The
     complete list is the review's §3. **Triggered by** Pedram's per-item ruling. **Resolution:** each
     ruled item becomes its own small chunk with its strings ×24 locales (real MT).
  2. **The `status-*-subtle` alphas are still a uniform 16%** (AH-100's item 1). The frames' React
     export carries no per-node opacity, so AH-100b could not take the numbers. **Triggered by**
     reading the alphas from the Figma variables or node fills directly. **Resolution:** as AH-100
     item 1.
  3. **No Android 13 themed (monochrome) icon.** Out of scope at Q3. **Resolution:** add a
     `<monochrome>` layer to the adaptive XML and extend `appIconAssets.spec.ts`.
  4. **`useIdleTimeout` is dead code in `apps/main`:** only its own spec imports it. **Resolution:**
     delete it with its spec, or wire it, in a cleanup chunk.
  5. **Undesigned pages follow the token-derived set,** not a frame: KYC, tax, payout and any state
     Figma does not draw. **Triggered by** a design for them.
  6. **The icon tooling brings a second `@capacitor/cli` (5.x)** and `sharp` (on
     `pnpm.onlyBuiltDependencies`) as dev dependencies. **Triggered by** `@capacitor/assets` moving
     to the Capacitor 8 line. **Resolution:** drop the second CLI and re-pin.
  7. **The new native CSS is unlooked-at** until Pedram's eyes-on (float legends, the `:has` tile
     tint, the 46px field height). **Resolution:** his rebuild.
- **Owner:** frontend / mobile.
- **Status:** open. Surfaced at AH-100b, 2026-10-08 ([review](reviews/creator-app-figma-passes-review.md)).

---

## AH-100c (Creator app eyes-on fixes) — what the batch left open

- **Where:** [`creatorProfileFormNative.css`](../apps/main/src/modules/creators/layouts/creatorProfileFormNative.css),
  [`creatorDashboardNative.css`](../apps/main/src/modules/creators/layouts/creatorDashboardNative.css),
  [`DashboardStrengthCard.vue`](../apps/main/src/modules/creators/components/DashboardStrengthCard.vue),
  [`DashboardInvitationCard.vue`](../apps/main/src/modules/creators/components/DashboardInvitationCard.vue),
  `packages/design-tokens/native.css`, `apps/main/src/core/i18n/locales/*/creator.json`.
- **What we accepted (2026-10-09):**
  1. **Two parallel native sheets style the same shared form components** (`onboardingNative.css` under
     `.onboarding-native__body`, `creatorProfileFormNative.css` under `.creator-main--native`). A rule
     fixed in one can still be missing from the other. **Resolution:** one shared root class on both
     bodies and a single sheet; update `native-page-css-scoping.spec.ts` with it. **Triggered by**
     the next change to a shared form component.
  2. **The "to reach 100%" row is step-level, not field-level.** The completeness payload exposes the
     next incomplete wizard step only. **Resolution:** expose the next missing field from the API, then
     name it on the card. Needs an API chunk.
  3. **The "New" pill is keyed on a pending invitation, not on "unseen".** There is no seen signal
     on an assignment. **Resolution:** add one (API), then key the pill on it.
  4. **Field text is 16px against Figma's 14px** (a ratified deviation). **Resolution:** update the
     Figma inputs to 16px so design and build re-converge.
  5. **Only the approved dashboard is redesigned.** Pending, rejected and suspended states keep the
     web layout inside the native shell. **Triggered by** a design for them.
  6. **The requests list-item layout on the dashboard was not checked against a reference render.**
     **Resolution:** Pedram's re-walk.
  7. **Pre-existing translation defects, found while auditing and not touched:** in `creator.json`,
     the flaky-10 locales carry about 190–210 of 424 values identical to English (bg 188, el 206,
     et 208, fi 207, ga 205, hu 206, lt 207, lv 207, mt 212, ro 210; strings over 3 characters),
     and hr, sk and sl carry 131, 134 and 131 values identical to Czech and not to English. Identity
     was measured, not judged: some of it may be legitimate. **Resolution:** a value audit and a real
     MT pass of the genuine leftovers, ×24.
  8. **Eleven locales carry the "campaign invitations" plural as the same string in both slots**
     (cs, ga, hr, hu, lt, lv, mt, pl, ro, sk, sl), a count-neutral form. **Resolution:** a native-speaker
     review.
  9. **The 6px vertical scroll was not reproduced.** **Resolution:** re-measure in the re-walk; if it
     remains, it is a real layout defect to chase.
  10. **A non-deterministic backend test:** `apps/api/tests/Feature/Modules/Agencies/MembershipsIndexTest.php`
      "searches members by email substring" (line ~123) searches `ALICE` but leaves the second user's
      `name` to `fake()->name()`, and the endpoint also matches names. It failed once in CI at the
      AH-100c tip (attempt 1, then green on re-run). **Resolution:** give that user a fixed name that
      cannot contain the needle. `apps/api` test change, one line.
  11. **A new Playwright flake, recorded:** main `creator-detail.spec.ts:64` ("navigates from a roster
      row and renders the composed detail") retried once and passed at the AH-100c tip. Not touched by
      this chunk. **Triggered by** a second occurrence.
- **Owner:** frontend / mobile.
- **Status:** open. Surfaced at AH-100c, 2026-10-09 ([review](reviews/creator-app-eyes-on-fixes-review.md)).

---

## AH-100d (Creator app fidelity audit and resume refresh) — what the batch left open

- **Where:** `packages/design-tokens/native.css`, the creator and onboarding native sheets,
  `apps/main/src/core/i18n/locales/*/creator.json`, `CreatorDashboardPage.vue`,
  `NotificationCenter.vue`, `ConnectionsPortfolioSection.vue`.
- **What we accepted (2026-10-09):**
  1. **Web buttons are square.** Vuetify's `rounded="0"` compiles to `.rounded-0 { border-radius: 0 !important }`,
     which beat the AH-100 radius token on native (fixed there with an `!important` rule). On the web
     the same utility is in force; any intended web radius is overridden. **Resolution:** a design
     decision on web button radius, then drop `rounded="0"` or set it deliberately.
  2. **Deferred Figma items, each needing an API shape or new behavior** (none is a styling gap):
     - 06 / 06b: the "% read" line and the document banner copy (a completeness-by-document signal).
     - 06c: the "Profile strength" title and "To reach 100%" list (field-level completeness), "Ready to
       submit" title, "Done" pill, the "2 working days" footnote (review-time copy).
     - 09: title/subtitle split on a notification, the All/Unread filter, "Mark all as read" wording
       (payload carries no title/subtitle; a filter API). The age reads `2h` with no "ago" (bare `{time_ago}`).
     - 10: the 7-day expiry footer (the invitation payload has no expiry).
     - 11: "Search conversations" (new behavior). 12: subtitle wording with dates.
     - 13: the Account details card (first/last name, email) and "Video · 0:24" tile meta (no duration).
     - 02: the phone placeholder from the frame; date of birth stays the platform date input on purpose.
  3. **The web page-poll for the under-review state** is a named follow-up (the web dashboard never
     polls). The proactive native version is **AH-102's push** (approval joins the push-worthy set).
  4. **Frame 02's dashed-tile row vs the dropzone:** the dropzone stays the empty state, as ruled.
  5. **Figma tint pairs below 4.5:1** (4.12, 4.19, 4.30) and the text-tertiary captions and overline are
     the design's colors, reproduced. **Resolution:** a design pass on contrast.
  6. **Locale debt, measured at this batch's end:** about 107–127 English-identical `creator.json`
     strings per flaky-10 locale (bg el et fi ga hu lt lv mt ro) and Czech-derived values in hr/sl/sk.
     Only the `welcome_back` group was repaired. **Resolution:** the value audit and real MT pass
     already named in AH-100c item 7.
  7. **`social_handle` carries bad strings in 12 locales** (pre-existing, found while adding the
     placeholder; the new `social_handle_placeholder` key is correct). **Resolution:** native-speaker review.
  8. **Plural strings for Slavic, Baltic, Maltese, Irish and Romanian use a "Label: {count} | Label: {count}"
     form** to dodge agreement errors. **Resolution:** native-speaker review.
  9. **Two native sheets still duplicate the shared-component rules** (AH-100c item 1, unchanged; the
     new gallery, social and photo rules were added to both).
  10. **The audit was not a rendered-pixel comparison** (review §1). **Resolution:** Pedram's re-walk,
      or a native screenshot harness.
  11. **Second re-walk batch (review §10), open items:**
      - The invitation, job and assignment detail pages are **token-derived, not designed**: no Figma
        frame exists. **Resolution:** a design pass, then re-derive.
      - The apply bottom sheet and the add-link sheet were not restyled.
      - Native-locale review of the new `tab.*` labels, especially **ga, mt, lv, el**; `mt` Dashboard is
        "Pannell" (a judgement call).
      - The tinted banner style now covers the success, warning and error tones on every creator page
        (not only the detail pages); only the detail pages were looked at.
      - `!important` is now load-bearing in `creatorNative.css` on type and draft-round fills, because
        Vuetify's typography and `.bg-*` utilities are `!important` (pinned by `native-detail-pages.spec`,
        which asserts the cause is still live). **Resolution:** drop the utilities from the templates
        in a markup pass, then the `!important`s can go.
      - The offer note on the invitation detail has the rail but not the card's "Note from the brand"
        label (template change deferred).
- **Owner:** frontend / mobile.
- **Status:** open. Surfaced at AH-100d, 2026-10-09 ([review](reviews/creator-app-fidelity-audit-review.md)).

## Verification may run over the mock driver in production (AH-101)

- **Where:** [`SocialVerificationEnabled::default()`](../apps/api/app/Modules/Creators/Features/SocialVerificationEnabled.php)
  (ON while the driver is `mock`), `config/integrations.php` (`SOCIAL_PROVIDER` defaults to `mock`), and
  [`VerifyPostedContentJob`](../apps/api/app/Modules/Campaigns/Jobs/VerifyPostedContentJob.php).
- **The risk:** if production's `SOCIAL_PROVIDER` is **unset**, the flag is ON over the mock provider, so a posted
  link can be moved to `live_verified` by the mock and treated as a real verification — including as the
  payment-eligible state. This is **independent of AH-101**; AH-101 only declined to make it louder (its new
  "post verified" mail ships behind `post_verified_mail_enabled`, default OFF).
- **Not yet known:** whether production actually runs with `SOCIAL_PROVIDER` unset. The read-back is in
  [`notification-prefs-and-ui-batch-review.md`](reviews/notification-prefs-and-ui-batch-review.md) §6.
- **Resolution:** read the value; if it is `mock`/unset, set the intended driver explicitly (or turn the flag
  OFF), and decide how to treat posts already marked verified. A real social adapter is the durable fix.
- **Read-back, 2026-10-12 (production, Pedram):** `integrations.social.driver` = **`mock`**, and the flag is ON
  (a stored row, see the next entry). So production **has** been running verification over the mock since
  2026-07-14. The AH-099 to AH-103 deploy review accepted that as harmless (the mock moves no money while escrow is
  gated; analysis in [`deploy-ah099-ah103.md`](runbooks/deploy-ah099-ah103.md) §4). Still open: set the intended
  driver explicitly, and decide how to treat posts already marked verified by the mock.
- **Owner:** platform. **Status:** open, standing-board item; the read-back is taken, the resolution is not.

## `social_verification_enabled` is frozen ON by Pennant's stored default (AH-099 to AH-103 deploy review)

- **Where:** [`SocialVerificationEnabled::default()`](../apps/api/app/Modules/Creators/Features/SocialVerificationEnabled.php)
  (ON only while `integrations.social.driver` is `mock`), Pennant's `DatabaseDriver::get`
  (`apps/api/vendor/laravel/pennant/src/Drivers/DatabaseDriver.php:206-231`), the `features` table, and the claim
  in [`feature-flags.md`](feature-flags.md) (the "driver-based default" bullet, line 151).
- **What we found (2026-10-12):** the default closure is consulted **only when no stored row exists**. On the first
  check Pennant **inserts** the resolved value, and from then on the stored row always wins. Production's row is
  `"true"`, created 2026-07-14 07:58:21: the mock-driver default, frozen in place, not a deliberate arming. Proved on
  the dev database (a rolled-back transaction, the real Pennant stack): no row + driver `meta` → `false`; no row +
  driver `mock` → `true` (row inserted); **row stored, driver switched to `meta` → still `true`.**
- **The risk:** when a real social adapter is wired, the flag does **not** flip OFF. The docs say "the instant a real
  adapter is wired, the default flips back to OFF", and the class docblock says the closure runs "on every check";
  both are wrong for any environment that has already checked the flag once. The first deploy with a real adapter
  would therefore let `VerifyPostedContentJob` reach the vendor straight away, which is exactly the "no silent
  vendor calls" guarantee the driver-based default was written to give. It also means the admin Feature-flags page
  shows ON as an explicit stored value.
- **Not a deploy blocker:** over the mock the stored `true` is harmless (the AH-099 to AH-103 deploy review, runbook §4).
  It bites only at the moment a real adapter is bound.
- **Resolution:** (1) **a named step in whichever chunk wires the first real adapter:** before binding it, delete the
  `social_verification_enabled` row or set it OFF from the admin Feature-flags page (reason mandatory, audit row),
  and arm it deliberately once the vendor secrets are in place. (2) Correct the `feature-flags.md` sentence and the
  docblock so neither claims a re-evaluation that does not happen. (3) Optional, design call not made: stop the stored
  default from outliving the driver it was resolved under (for example by not persisting a resolved default for this
  flag), with a Pest test that uses the real Pennant database driver, not a faked resolver.
- **Owner:** platform / creators. **Status:** open. **Trigger:** before any real social adapter (meta, tiktok,
  youtube) is bound in an environment that has run with the mock.

## Creator app fields render at 4px, not Figma's 8px (AH-101)

- **Where:** `packages/design-tokens/native.css` (`.catalyst-native .v-field { --v-field-border-radius: … }`) and
  Vuetify 3.12's own `.v-field { border-radius: 4px }`.
- **The gap:** Vuetify hard-codes the radius on `.v-field` (its outline inherits it), so the custom property the
  native layer sets never reaches it. Every field in the app is 4px; the frames draw 8px (`radius/lg`). Found
  while building the sign-in sheet, which sets the radius on the field itself in `signInNative.css`.
- **Not changed:** a one-line fix in `native.css` would re-skin every form in the app at once, so it wants its own
  look at the device, the way AH-100d's button radius (the same shape of bug) did.
- **Owner:** frontend / mobile. **Status:** open. Surfaced at AH-101, 2026-10-10
  ([review](reviews/notification-prefs-and-ui-batch-review.md) §8.3).

## Push registration keeps local state in WebView `localStorage` (AH-102)

`apps/main/src/composables/usePushPreference.ts` persists the creator app's local push state (`catalyst.push.askedAt` — the 30-day soft-ask cool-down; `catalyst.push.registeredAt` / `catalyst.push.token` — the once-a-day upkeep and rotation dedupe). It is non-secret and cleared on uninstall, so WebView `localStorage` is adequate, and a lost value costs one repeated soft-ask or one extra registration.

It is allowlisted in `tests/unit/architecture/use-theme-is-sot.spec.ts` (the test's own instruction for non-theme persistence), the same way `useLocalePreference.ts` is. Debt: the allowlist is a growing list of "composable is the persistence layer" files; if it grows again, generalise that test to "storage primitives only in `composables/use*Preference.ts`" instead of enumerating paths. Open to moving the cool-down to `@capacitor/preferences` if WebView storage eviction ever shows up on device.

## AH-102b (admin observability) — standing items opened by the build

- **Where:** [`docs/reviews/admin-observability-review.md`](reviews/admin-observability-review.md) (§7 findings, §8 not verified).
- **What we accepted (2026-10-12):**
  1. **Production 2FA confirm takes about 3.7 s — a real user-facing latency finding, not a test problem.** `POST /auth/2fa/confirm` hashes ten recovery codes with bcrypt at the config default cost of **12** (`config/hashing.php`; `BCRYPT_ROUNDS` default). The code comment says the cost is 10 (it is not): measured ~3.7 s on a fast laptop, 5,768 ms in the CI trace, 7.2 s on a loaded host. Every user who enrolls 2FA waits that long on the confirm step; the AH-102b walk saw it again (the button sat on "Verifying…" for several seconds; not timed). **Flagged, not fixed:** options are to hash the codes off the request path, to use a lower cost for random high-entropy recovery codes (which do not need a password-grade cost; a security decision), or to leave it and fix the comment. **Owner:** identity. **Triggered by:** any complaint about slow 2FA enrollment; the next touch of `TwoFactorEnrollmentService`.
  2. **`AuditLogPage` very likely renders a raw error key (suspected, not reproduced).** The new Push deliveries and Creator app pages showed `http.unknown_error` verbatim on a 500 or dropped connection, because they translated `error.code` and the client's default code has no translation (fixed there in `eea2e89e`: `te(code) ? t(code) : t('<page>.load_failed')`). `AuditLogPage` uses the same `t(error.code)` pattern. Deliberately untouched in AH-102b. **Resolution:** reproduce with a real 500 (not a crafted error), then apply the same fallback, and consider a shared helper so the pattern lives in one place. **Owner:** admin SPA.
  3. **The Push deliveries footer runs `count(*)` over the whole table.** 9.5 to 10.5 ms at 75k to 100k rows on Postgres, a sequential scan, so it grows roughly linearly (an extrapolation, not a measurement of production). **Watch item**, not a P-6 trigger. **Resolution if it bites:** an approximate count (`reltuples`) or drop the exact total in favour of the oldest-row date. **Triggered by:** the page footer visibly slowing the summary request.
  4. **The creator-app list reads `audit_logs`, `personal_access_tokens` and `user_push_tokens` with no denormalised column.** At 20,000 creators the slowest query was 143 ms (rule: ~500 ms), with sequential scans on `creators`, `users` and `personal_access_tokens`. **Triggered by:** the list taking more than ~500 ms at production size. **Resolution:** a `last_app_sign_in_at` column (a later chunk) rather than a hidden slow page.
  5. **No E2E spec covers the two new admin pages.** The admin Playwright suite has two specs and neither opens them; the plan's R6 mitigation was met by the Stage 4 Postgres walk and screenshots instead. **Resolution:** one spec per page behind the existing admin sign-in fixture, once the sign-in flake tally (above) is quiet. **Owner:** admin SPA.
  6. **The 23 non-English locale files added by AH-102b are machine translations, not native-reviewed** (`operations.json`, `creators.json`, the two `app.json` nav keys). Irish and Maltese are the least certain. `verify-locale` checks keys, `{named}` tokens and plural counts, not language quality. **Resolution:** the same native review pass as the other machine-translated catalogs.
  7. **Isolated runs of `TalentPoolMembershipTest.php` fail ("undefined function `poolManager()`") because its helpers live in another test file;** the full suite passes. A trap for the next person who runs a single file. Pre-existing; not touched.
  8. **`push:test` writes no `push_deliveries` row, by design.** It calls the sender directly so an operator probe cannot affect the job or recorder. Consequence for arming: an empty table after a real delivered push means a missing `GRANT` or a recorder failure (`push.delivery_record_failed`); see the deploy-log entry's arming addendum.
  9. **Admin screenshots: the light-theme sidebar logo is nearly invisible.** Pre-existing, seen in the AH-102b walk; not caused by this chunk.
  10. **Free-text type inputs elsewhere in the admin SPA.** `AuditLogPage`'s **action** filter is a free-text field for a value an admin must know from memory (the same class of problem the Push deliveries type filter had, fixed in AH-102b `3f8c97a1` with a select over the known values). Pre-existing, untouched. The Push deliveries page's **Creator ID** filter is a hand-entered ULID (normally filled by the deep link from the Creator app page); an autocomplete would need a creator-search endpoint. Also, the Push deliveries table's **Type** column still prints the raw dotted value. **Resolution:** a select over the audit action enum for the audit page; a labelled chip in the table. **Owner:** admin SPA.
- **Owner:** admin SPA (2, 5, 6, 9, 10); identity (1); platform (3, 4, 7, 8).
- **Status:** open. Surfaced at AH-102b Checkpoint B, 2026-10-12 ([ad-hoc log](reviews/adhoc-changes-log.md)).

## AH-103 (deep links) — standing items opened by the build

- **Where:** [`docs/reviews/deep-links-review.md`](reviews/deep-links-review.md) (§5 findings, §6 caveats, §7 not verified).
- **What we accepted (2026-10-12):**
  1. **A signed-out tap leaves the row unread (finding 1).** The push tap handler marks a row read only after navigation settles with a live session, and not on `auth.sign-in` or `error.auth-bootstrap` (plan Q6). After a tap with no session, or with a revoked token, the user signs in and is carried to the target, but the bell still counts the row as unread for a screen already viewed. Seen in walk rows 68–70, 87–89, 91 and, after the finding-2 fix, 95. **The Q6 semantics stand;** this is the cost. **Resolution, if it bothers anyone:** mark the row read once, after the post-sign-in landing, which means remembering the notification id across sign-in (the same mechanism the P-Q2 item below would need, so do the two together).
  2. **Finding 2 (no push re-registration after a server-side revoke and re-login) is FIXED, `47d2efc5`.** Recorded here so the AH-102 row above is not read as still open on this. **A consequence to carry:** a cold start with a stored login does one extra idempotent `POST` to the push-token route per launch (`registerAfterSignIn` fires when the user id goes null → id as the session bootstraps). Harmless, and the 24 h throttle still governs the visibility upkeep; if per-launch traffic ever matters, distinguish a bootstrap from a fresh sign-in. Verified on the Samsung only; the iPhone has the same code path, and its re-verification is a planned check on the first TestFlight build after the deploy (sign in, confirm a new `user_push_tokens` row, confirm a push is delivered), listed next to the production-APNs proof.
  3. **P-Q2: a signed-out tap on a thread-type push lands on the notifications list after sign-in, not on the thread.** The thread lookup needs a session and the intent is not persisted across sign-in. Accepted (plan P-Q2). **Resolution:** persist the tap intent across sign-in (shares a mechanism with item 1).
  4. **`?tab=` is not written back to the URL.** The agency campaign page opens the tab named in `?tab=` but does not update the URL when the user switches tabs, so the URL can go stale relative to what is on screen. Accepted. **Resolution:** write the tab back with `router.replace` when it changes.
  5. **Camera: the Android picker has no direct "Take photo" (inventory §9.5). Add a `capture` attribute if wanted.** Checked 2026-10-13, not broken: none of the app's file inputs sets `capture`, so Capacitor's `BridgeWebChromeClient.onShowFileChooser` opens the plain system file chooser (`showFilePicker`), which needs no camera permission, and the manifest declares only `INTERNET`. Offering the camera directly would mean a `capture` attribute on the specific input (avatar, portfolio, assignment media, the two chat inputs); with `CAMERA` undeclared the client launches the stock capture intent, with no manifest change. Accepted by Pedram, left as-is. Unscheduled.
  6. **Camera: on iOS, "Take Photo" exited the app: FIXED, `e3dbea9b` (2026-10-13).** Cause (found by reading, no crash log pulled): `Info.plist` had no `NSCameraUsageDescription`, and iOS terminates an app that opens the camera without one. Added the camera, microphone (the same sheet offers "Take Video"; several inputs accept `video/*`) and photo-library strings; `NSPhotoLibraryAddUsageDescription` deliberately **not** added (the app never saves to the library). Build 1.0.0 (2). Device re-check of "Take Photo" on build 2 is Pedram's. **Carry:** the strings must stay while any `<input type="file">` offering the camera exists.
  7. **The `ro` / `mt` locale files carry corrupted and half-translated strings.** Already recorded on the "AH-001 i18n completeness" / unreviewed-MT row with its AH-103 addendum (`30a3e0fb`): the corruption has a greppable signature (`Nutif…`, half-translated strings like "Setări saved"), so the future locale pass starts with a sweep across all 24 locale folders. `ro/app.json:1217` and `:1222` were left alone on purpose. Listed here for completeness.
  8. **The not-found assignment screen has two back links to two different lists** ("← Back to invitations" at the top, "Back to notifications" in the alert). Accepted as a minor UX observation; revisit if the screen gets a design pass.
  9. **Not built, by ruling:** universal links and Android App Links (**AH-103b**; Android is blocked on a release keystore / Play App Signing that does not exist yet) and the biometric-lock interplay (**AH-103c**).
- **Owner:** notifications (1, 3); push / platform (2); agency SPA (4); mobile (5, 6); i18n (7); creator app (8).
- **Status:** open (by design), except items 2 and 6 which are fixed. Surfaced at AH-103 Checkpoint A, 2026-10-12 ([ad-hoc log](reviews/adhoc-changes-log.md)).

## AH-107 (campaign status on the creator side) — standing items opened by the build

- **Where:** [`docs/reviews/campaign-status-plan.md`](reviews/campaign-status-plan.md); ad-hoc entry AH-107 in
  [`reviews/adhoc-changes-log.md`](reviews/adhoc-changes-log.md).
- **What we accepted (2026-10-18):**
  1. **Campaign status does not gate creator actions (Q2, display only).** A banner on the assignment detail says the campaign is
     paused / completed / cancelled, and nothing is locked: a creator can still upload a draft on a cancelled campaign, and accept,
     decline or counter an invitation on a paused, completed or cancelled one. The server has no check. **Pinned, so a future gate is a
     conscious change and not an accident:** the Pest no-gate negatives (accept, decline and counter on paused, completed and cancelled
     campaigns) in `CreatorAssignmentTest.php`, the SPA specs "actions still render under each banner", and the E2E assertion that the
     draft form is still present under the Paused banner. **Resolution:** decide per status which actions should stop, then add the
     server check first (the SPA banner is only a hint); the pinning specs above are the ones to flip.
  2. **French (and other long-label) bottom-tab labels crowd at 390 px.** In the AH-107 copy-review screenshots the French tab labels
     "Tableau de bord" and "Offres de mission" truncate or overlap their neighbours in the bottom bar. Pre-existing; not caused by
     AH-107; seen in the web shell at 390 px, where the creator nav model is the one the native bottom bar also uses, so it very likely
     reaches the native app (**not checked on a device**). Other long-label locales (German, Finnish, Greek, Hungarian) are likely worse
     and were not looked at. **Resolution:** shorter tab-label keys (a `short` variant per tab) or wrapping with a fixed two-line label,
     then a screenshot sweep at 390 px across the 24 locales. **Owner:** creator app / i18n.
  3. **The `mt` / `ro` agency-side status strings:** folded into the existing AH-001 unreviewed-MT row above (see its "AH-107
     addendum"), deliberately **not** a new row.
- **Owner:** creator app (1, 2); i18n (3).
- **Status:** open (by design). Surfaced at AH-107 Checkpoint A, 2026-10-18.

## AH-108 (unread indicators and the iPhone icon badge) — standing items opened by the build

- **Where:** [`docs/reviews/unread-indicators-plan.md`](reviews/unread-indicators-plan.md) and the walk
  [`unread-indicators-device-walk.md`](reviews/unread-indicators-device-walk.md); ad-hoc entry AH-108 in
  [`reviews/adhoc-changes-log.md`](reviews/adhoc-changes-log.md).
- **What we accepted (2026-10-19):**
  1. **A push sent while `in_app` is muted is not in the badge total (Q3).** The badge is the count of unread `notifications` rows, and a user
     who turned the `in_app` channel off for messages gets the push but no row, so that message is missing from the number on the icon
     (and from the bell and the tab, which already worked this way). **Pinned:** a `PushDispatcherTest` case documents the gap, so closing it
     is a conscious change. **Resolution:** count message threads with unread messages instead of notification rows for the icon, or write
     a muted-channel row flagged as hidden; decide with the notification preference matrix in mind. **Owner:** notifications / push.
  2. **The icon badge is stale until the app opens or returns to the foreground (Q6).** Two causes, both by design. (a) The server sends one
     push per thread per 60 seconds (`PushDispatcher::THROTTLE_SECONDS`), so a burst in one thread moves the icon once, not per message.
     (b) The app declares empty presentation options, so a push that lands while the app is in the foreground does not set the badge; the
     in-app refresh moves the bell and the icon follows. The icon snaps to the bell total on every return to the foreground (a forced write).
     **How far behind it gets in a burst was not recorded in the device walk.** **Resolution:** if testers report a wrong number, shorten or
     remove the throttle for badge-bearing pushes, or add a silent badge-only push (needs the `remote-notification` background mode, which
     `Info.plist` does not declare today). **Owner:** push / mobile.
  3. **There is no Android launcher badge (Q6).** The FCM payload carries no `notification_count`, the plugin's Android side is a no-op, and
     launcher badges are OEM-dependent. Android shows the in-app bell and Messages tab only. The walk's Android item A was not run.
     **Resolution:** a one-line `notification_count` in `FcmPushSender::payload` plus the notification channel's badge setting, after
     deciding which launchers to support. **Owner:** mobile.
  4. **The agency nav has no Messages unread badge (Q2 follow-up).** The badge was built for the **creator** layout only; the agency layout
     provides no shared poll and its bell keeps its own. An agency admin sees unread messages only through the bell and the inbox.
     **Resolution:** provide the shared poll in `AgencyLayout` and add the same `NavBadgeIcon` to its Messages item (the `message_unread_count`
     field is already on the API for agency users; the plumbing is the cost). **Owner:** agency SPA.
- **Also open from this chunk (not rows of their own):** the production-APNs proof for the icon (TestFlight build 3, walk items 1–5 again); the new
  `creator.ui.messagesUnreadAria` strings are fresh MT and not native-reviewed (`mt` and `ga` least certain), to be swept with the existing
  unreviewed-MT row.
- **Owner:** notifications / push (1, 2); mobile (2, 3); agency SPA (4).
- **Status:** open (by design). Surfaced at AH-108 Checkpoints A and B, 2026-10-18 and 2026-10-19.

## AH-103b (universal links) — standing item opened by the plan

- **Where:** [`reviews/universal-links-inventory.md`](reviews/universal-links-inventory.md) and
  [`reviews/universal-links-plan.md`](reviews/universal-links-plan.md).
- **What we accepted (2026-10-19, ruling R3):**
  1. **Android App Links are not verified, and no `assetlinks.json` is published.** iOS ships first. The Android handler and the
     `autoVerify` manifest filter are built, but verification needs the SHA-256 of a real signing certificate, and none exists:
     `android/app/build.gradle` has no `signingConfigs`, and the only Android build seen so far was a release APK re-signed with a
     local debug key. Until then an Android tap on a creator link opens the browser (the filter stays unverified) and the app is
     only an "open by default" option. **Pinned:** a spec fails if `apps/main/public/.well-known/assetlinks.json` appears, so
     publishing it is a conscious change; the post-deploy check C5 confirms the file is still the SPA fallback on the live host.
     **Resolution:** a release signing configuration or Play App Signing enrolment (which needs the app in the Play Console), then
     publish the real fingerprint (Google's app-signing certificate if Play App Signing is used; **never** a per-machine debug
     fingerprint in production), then a device walk of the Android half. **Owner:** mobile / Pedram (Play Console).
  2. **A creator with an unverified email who follows a link (edge, recorded, not changed).** A signed-out tap goes to
     `/sign-in?redirect=<fullPath>`, and `SignInPage.postLoginTarget` honours `redirect` **before** its unverified-email branch, so an
     unverified creator is sent to the link's screen and the destination's guard chain may then turn them away. Unverified creators
     have no assignments or jobs to be linked to, so the practical exposure is small. **Resolution:** if it ever shows up, check the
     verification state before honouring `redirect`; not worth a change without a report. **Owner:** auth / creator SPA.
  3. **The link allow-list must follow the creator route table.** `parseAppLink` accepts only `/creator/` plus segments of
     `[A-Za-z0-9_-]` and the one query key `focus=messages`. A future creator route with another character in a path segment, or a creator
     route that reads another query key, will silently fall back to the dashboard from a link. **Pinned:** the route-table parity spec
     resolves every emailed creator CTA and every `creator.*` route against the real router, so a new route that the allow-list
     rejects fails a spec rather than a device. **Resolution:** widen the allow-list (and add a hostile-path case) in the same change as
     the route. **Owner:** creator SPA.
- **Also open from this chunk (not rows of their own):** the device walk W1–W10 (needs the web deploy, C1–C7 and TestFlight build 3);
  the Apple association and the distribution profile, unprovable until then; links from other apps' in-app browsers (observation only);
  the C1–C7 results, to be recorded in the deploy log when the colleague's output is forwarded.
- **Status:** open (by design). Opened with the AH-103b plan, 2026-10-19; rows 2 and 3 added at the close.

## Job-posted email footer reads "on the :agency roster" (bug, logged 2026-10-19, **FIXED 2026-10-19 as AH-109**, commit `c5600dc3`)

> **Fixed.** One argument in `job-posted.blade.php`, plus a footer assertion per shipped locale in `JobPostedMailTest`. Pushed, not
> deployed (rides the API deploy). The text below is the original record.

- **What:** the footer of the job-posted email (the fan-out mail to a creator when an agency lists a job) shows the literal
  placeholder: "You are receiving this because you are on the **:agency** roster." The subject and the body are correct.
- **Cause (read, not run):** `apps/api/resources/views/mail/campaigns/job-posted.blade.php:10` calls
  `trans('campaigns.job_posted.ignore')` **without** the replacement array, while the body line above it passes
  `['agency' => $agencyName, …]`. `$agencyName` is already in the view data (`JobPostedMail::content()`), so the fix is one argument:
  `trans('campaigns.job_posted.ignore', ['agency' => $agencyName])`. It affects **all 24 locales**: every `lang/*/campaigns.php`
  `job_posted.ignore` string carries `:agency`.
- **Scope check:** a scan of every single-argument `trans('…')` in `resources/views/**/*.blade.php` against `lang/en` found **no other**
  string with an unfilled placeholder; this is the only one (PHP-side `trans()` calls were not scanned).
- **Why the tests missed it:** `JobPostedMailTest` asserts the subject (per locale) and the body, not the footer.
- **Resolution:** the one-argument fix plus a spec that renders the mail in a few locales and asserts the rendered HTML contains the
  agency name and no `:agency`. No migration, no i18n key change, no new string. **PROD-DATA RISK: NONE.** Mode B once Pedram asks for it.
- **Owner:** campaigns / notifications. **Status:** fixed in code (AH-109), awaiting the API deploy.

## AH-103c (biometric unlock) — deferred to post-launch

- **Where:** [`reviews/biometrics-inventory.md`](reviews/biometrics-inventory.md) (status DEFERRED; the inventory and the rulings).
- **What we accepted (Pedram, 2026-10-20):** no biometric lock before launch. The creator session is protected by the device being
  unlocked (the Keychain item is `whenUnlockedThisDeviceOnly`) and nothing else. The rulings to resume with: a UI gate; the
  `@aparajita/capacitor-biometric-auth` plugin; relock after 1 minute; iOS first; device-passcode fallback.
  1. **No lock on the creator app.** Anyone holding the unlocked phone can open the app as the creator, for up to the 90-day token ceiling.
     **Resolution:** the AH-103c plan, post-launch, with its section on the AH-104b-del Security page (web AND native).
  2. **Android has no biometric lock** even after the iOS build (ruling R4). Same row, second step.
  3. **The `TokenStore` seam comment names "AH-103"** (`apps/main/src/core/auth/tokenStore.ts:5-8`) and calls the gate a decorator; the inventory
     shows it needs `lock()` and a "has session" check, so the comment is stale. Fix it when the chunk resumes.
- **Carved out and not deferred:** tech-debt 17 (the reinstall marker) is **AH-103d**; the Security page (web AND native, under the creator account menu) is built in **AH-104b-del**.
- **Owner:** mobile / identity. **Status:** open (by design). Opened 2026-10-20.

## AH-103d (reinstall marker) — standing items opened by the build

- **Where:** [`apps/main/src/core/auth/installMarker.ts`](../apps/main/src/core/auth/installMarker.ts); wired in `useAuthStore.ts` (`bootstrap()` and `loginWithToken()`) and started in `main.ts`.
  Closes item 17 above for the online reinstall. Proof: [`reviews/reinstall-marker-review.md`](reviews/reinstall-marker-review.md).
- **What we accepted (Pedram, 2026-10-20):**
  1. **An offline reinstall leaves the server token until `expires_at`.** The 5 s bound clears the phone's session locally at once, but the revoke never reached the
     server, so the `personal_access_tokens` row stays valid server-side until `expires_at` (`SANCTUM_TOKEN_EXPIRATION_MINUTES`, default 129600 = 90 days). It is not a
     usable session (the token is no longer on any device), and the push-token row self-cleans on the next `UNREGISTERED` send, as item 15 records. After `expires_at`
     Sanctum rejects the token, but **no `sanctum:prune-expired` is scheduled** (grep of `apps/api` found none), so the dead row is never deleted. **RESOLVED by the AH-103d rider** (own commit, 2026-10-20): `sanctum:prune-expired --hours=24`
     is scheduled `->daily()` in `bootstrap/app.php`, pinned by `SanctumPruneExpiredScheduleTest` (registration; only tokens expired more than 24 h ago go; no other table touched;
     break-reverted: line removed, weekly, window 0). The first run after deploy deletes the whole backlog of long-expired rows once (deploy-log entry: count it first).
  2. **A WebView-storage eviction signs the user out once.** The marker lives in `localStorage`, which the OS can evict while the app is installed. The marker then
     reads absent beside a session, which is treated as a reinstall. This is the safe direction (a lost marker can never keep anyone signed in). Accepted.
  3. **`localStorage` unwritable ⇒ the marker cannot persist,** so the sign-out would repeat on every launch. The app has broader problems in that state (push
     registration and the locale preference use the same store). The write failure is swallowed so boot is never blocked; the repeat is the failure direction.
  4. **A late-finishing slow `logout()` after the 5 s bound can clear a session created inside that window.** After the bound fires the token is cleared locally and
     boot proceeds, but the original revoke is still in flight; if the user signs in again before it finishes, the late `logout()` completion runs its local clear and
     removes the new token. Needs a blackholed network, a sign-in inside a few seconds, and the revoke then completing. Effect: one extra sign-in. Not mitigated.
  5. **The `use-theme-is-sot.spec.ts` allowlist gains `core/auth/installMarker.ts`.** It is the persistence layer for one non-theme, non-secret key
     (`catalyst.install.marker`), joining `useLocalePreference.ts` and `usePushPreference.ts`. Same debt as the AH-102 note above: if the
     list grows again, generalise the test to "storage primitives only in the persistence layers" instead of enumerating paths.
- **Owner:** mobile / identity. **Status:** open (by design). Opened 2026-10-20.
- **Found while building the rider (pre-existing, not caused by it): the scheduler-registration tests are order-dependent.** In a fresh process the **first** `Artisan::call('schedule:list')` lists every
  `withSchedule` entry **twice**, so `PrunePushDeliveriesCommandTest` "is registered in the scheduler as a daily command" (`toHaveCount(1)`) **fails when run alone** (`--filter`) at the baseline
  (stash-tested), and passes in the full file only because an earlier test has already called Artisan. CI runs whole files so it never shows. The new rider test counts distinct lines to be immune.
  **Resolution:** make the push test count distinct lines too, and find why the first listing doubles (the `withSchedule` callback is evidently applied twice on first resolution). Owner: platform.

---

## AH-104a erasure engine: what is built, what is not, and what is untested (OPEN)

- **Where:** `apps/api/app/Modules/Erasure/`, [`reviews/account-deletion-erasure-plan.md`](reviews/account-deletion-erasure-plan.md).
- **Why a register entry:** the engine is built and proven on a seeded graph, but its first real run is irreversible. These are the things the proof does not cover.
  1. **Erasure specs run on sqlite; the pgsql grammar is compiled but not exercised.** Exercise against a Postgres CI job before the first real erasure.
     (The registry/engine use only the query builder, so the SQL is generated for Postgres in production, but no spec has ever executed it there. Cascade ordering,
     `whereJsonContains`/JSON path updates and `ON DELETE CASCADE` behaviour are the places a difference would hide.) **Escalates:** before the first real run.
     **Update (AH-119 A0, 2026-11-06): the Erasure specs now run on Postgres 16 in CI and pass** (335 specs, the registry verified against the real pgsql schema; it found `creators.search_vector`, F2).
  2. **Stage 4e (the audit scrub) is built, and it runs as the application role.** Read-back C found one role with UPDATE on `audit_logs` and no plan for a second
     (ruling 2026-10-21), so the protection is in code (five columns, one writer, an architecture spec), not in a grant. See the security entry below. The scrub has run
     against sqlite fixtures only (row 1). Its `metadata->email` lookup (S5) cannot use an index: it reads the whole table once per erasure (38 MB at the read-back, a
     sequential scan); B2 (how many rows carry `metadata.email`) was not yet read, so the cost of S5 is unmeasured. The dry-run reports rows read; run it on production first.
  3. **The S3 version purge has never run against real S3.** It is covered by a fake disk only. The application role needs `s3:ListBucketVersions` and
     `s3:DeleteObjectVersion` on the media bucket (read-back D); a missing permission fails closed (`ObjectDeletionFailed`, no object key in the message), it does
     not skip. Also unverified: behaviour on a very large version list (paginated in code, not load-tested).
  4. **The Object Lock on the `erasure-ledger/` mirror is a nice-to-have, not built.** Versioning is required (ruling Q1); the application has no delete path for the mirror.
  5. **Residuals the erasure leaves on purpose or cannot reach:** the UI shows a blank name where it reads a nullable `display_name` outside the `[erased]` sentinel;
     state-machine `context` JSON is not scrubbed; `processing_error` text on portfolio rows is not scrubbed.
     Each is named in the PII map or the plan; none is a surprise, none is closed.
  6. **Local-only quirk:** the Identity login specs (and `ErasedLoginBlockTest`) need `SANCTUM_STATEFUL_DOMAINS` set in the environment, as CI does
     (`.github/workflows/ci.yml`); a local run without it fails them (16 in `LoginTest` alone). Local runs here pass the `.env.example` list. CI is unaffected.
  7. **A failed login after an erasure writes the old address again.** `auth.login.failed` stores the typed email in `metadata`; a person (or anyone) who tries the erased
     address afterwards creates a fresh row holding it, which no scrub will ever visit (the account no longer resolves). Closing it belongs to AH-104e (stop writing PII
     into audit snapshots): hash or drop the address when no user matches. Until then those rows hold an email and an ip and age out only with the audit retention that does not exist.
  8. **A request in the window between the two audit passes.** The run scrubs first and again inside the database transaction; a row written after the second pass and
     before the commit (milliseconds) is not scrubbed. The account is erased at that commit, so it cannot recur.
  9. **Production index build.** `notifications(actor_user_id)` is created `CONCURRENTLY` on Postgres (288,083 rows at the read-back). It has not been run on Postgres by any spec
     (row 1); the migration is additive and its failure leaves an invalid index that `DROP INDEX CONCURRENTLY IF EXISTS idx_notifications_actor` clears.
- **Owner:** platform / identity. **Status:** OPEN. Opened 2026-10-20 at AH-104a Checkpoint A.

---

## audit_logs is not append-only in production: the application role can update, delete and truncate it (OPEN, security)

- **Where:** production database role `engine_c_user`; [`05-SECURITY-COMPLIANCE.md`](05-SECURITY-COMPLIANCE.md) §3.4.
- **What was found (AH-104a read-back C, 2026-10-20):** web, worker and migrations all connect as `engine_c_user`, which holds `SELECT, INSERT, UPDATE, DELETE, TRUNCATE, REFERENCES,
TRIGGER` on `audit_logs` (table and every column). The owner is `postgres`. There are no triggers, rules or row-level security, and no audit-retention role. Aurora PostgreSQL 17.7.
- **Why it matters:** §3.4 says the application role has INSERT and SELECT only. It does not. The "append-only" property is the `AuditLog` model throwing on update and delete, which stops
  our own code and nothing else: an SQL injection, a leaked database credential, a bad migration or a person with the connection string can rewrite or empty the audit trail. The same
  credential also runs migrations, so it cannot simply lose UPDATE without a second role.
- **What stands in for it today (AH-104a):** the erasure scrub is the only code that updates the table, limited in code to `ip`, `user_agent`, `metadata`, `before`, `after`, with an architecture
  spec that no other file under `app/` updates or deletes `audit_logs`. That narrows the application's own behaviour; it is not a control against the cases above.
- **The fix (Pedram's ruling 2026-10-21): a least-privilege role split after launch, by the infrastructure owner.** A runtime role with `SELECT, INSERT` on `audit_logs`; a migrations role that
  owns the schema; a retention role with `DELETE` for the job that does not exist yet; the erasure scrub then needs `UPDATE (ip, user_agent, metadata, before, after)` for whichever role runs it
  (the artisan command runs on the server as the runtime role today). Also then: revoke `TRUNCATE`, `REFERENCES`, `TRIGGER` from the runtime role everywhere.
- **Trigger to escalate:** before the privacy notice is published (it says nothing about audit integrity, but a regulator asking "who can change the log" gets a wrong answer), and before any
  second person has database access.
- **Owner:** infrastructure (colleague). **Status:** OPEN. Opened 2026-10-21.

---

## Daily application logs may keep an erased person's email for up to 14 days (OPEN, disclosed)

- **Where:** Laravel daily log files on the server, 14-day retention (production read-back D). No CloudWatch, no Sentry, no external log or data store.
- **What:** an exception message, a validation failure or a failed-login line can contain an email address. Erasing an account does not and cannot reach the files. After an erasure the
  address may remain in a daily log for up to **14 days**, then rotates out. The same is true of the database snapshots (RDS automated, **7-day** retention): a restore inside that window
  brings the account back, which is what `erasure:reapply` and the ledger mirror exist for.
- **Why it is debt and not a defect:** it is a bounded, expiring residue, and the privacy notice states it (inputs: [`runbooks/account-erasure.md`](runbooks/account-erasure.md) §7). It becomes a
  problem only if retention is lengthened or logs are shipped somewhere (a log service, Sentry) without revisiting this.
- **Trigger to escalate:** adding any external log, error or analytics sink, or raising log retention above 14 days.
- **Owner:** platform. **Status:** OPEN (expires by itself, disclosed). Opened 2026-10-21.

## AH-104b-del Part A: what the request flow does not close (OPEN)

- **Where:** `apps/api/app/Modules/Identity/Services/AccountDeletionService.php`, `AuthService::evaluateGates()`, `apps/api/app/Modules/Erasure/Cancellation/CancelOpenAssignments.php`;
  [`reviews/account-deletion-request-plan.md`](reviews/account-deletion-request-plan.md) P8 and C5.
  1. **A cookie session created in the same instant as the request can survive it (accepted, C5).** The sign-in gate refuses new sign-ins once the columns are set and the request deletes
     `sessions` and tokens in its own transaction, but a sign-in that passed the gate microseconds earlier can commit a session just after. The bearer side is closed (`CreatorTokenGuard` refuses a
     pending user); the cookie side is not (no middleware on every creator route). The surviving session ends **at the latest at erasure**, which deletes `sessions`. **Escalates:** any change
     that lengthens the grace or the session lifetime.
  2. **AH-104c must re-check, under a lock, before it erases.** The due-date view reads `deletion_scheduled_for`; the Erase click must re-read `deletion_requested_at` with the row locked, because the
     creator can cancel by signing in until the instant of erasure, **including after `scheduled_for` has passed** (cancelling is allowed until `erased_at` is set, never refused for lateness).
     An Erase that did not re-check would erase an account that was just restored. Written into the AH-104c plan.
     **SUPERSEDED 2026-10-22 (Pedram, AH-104c Q3): the claim.** A lock inside the database stage is too late (the S3 files are deleted before it), so the Erase click
     **claims** the account first (`users.erasure_started_at`, set in one locked transaction after re-reading pending, due and not held); from the claim the creator can no longer cancel, and
     a failed run stays claimed. Cancelling is possible until the claim, no longer "until `erased_at`". Plan: [`reviews/account-deletion-admin-plan.md`](reviews/account-deletion-admin-plan.md) C1-2.
     **BUILT 2026-10-22 (AH-104c C1, local, not pushed): CLOSED for the gate.** `ErasureClaimer` does it, and `erasure:run` asks it too; the lock is pinned by a source scan because sqlite cannot show a row
     lock (see item 4). Review: [`reviews/account-deletion-admin-c1-review.md`](reviews/account-deletion-admin-c1-review.md).
  3. **The rider cancels delivered work (A7). RULED 2026-10-21: refuse, build in AH-104c.** `CancelOpenAssignments` cancels every non-terminal assignment, which includes `live_verified` and
     `manually_verified`: the creator delivered, the post is verified, payment is eligible but not yet held (`PaymentGuard` only knows `payment_held` / `payment_released`). Cancelling those loses the
     agency's record of owed money once Sprint 10 exists. **Pedram's ruling:** `live_verified` and `manually_verified` are an **erasure refusal**, the same as the payment states, so the erasure waits for the
     agency to settle them. **To build in AH-104c, not before:** (a) an engine guard in the erasure engine (the same family as `PaymentGuard`, so the command and the Erase button both refuse), and (b) a
     request-time refusal through C3, so a creator with such an assignment is told at the request, not left pending against a refusal. **Until AH-104c lands the rider still cancels those two states**
     (the code is unchanged); that is safe only because **nothing erases until AH-104c** and the dry-run prints `campaign_assignments.cancel`. Read it before the first real run.
     **BUILT 2026-10-22 (AH-104c C1, local, not pushed): CLOSED.** `DeliveredWorkGuard` refuses on the payment-eligible states (`live_verified`, `manually_verified`, `completed_on_approval`, read from
     `AssignmentStatus::isPaymentEligible()`, so a state added later refuses by default), in the claim, the dry-run, the request (422 `account_deletion.blocked`, reason `delivered_work`) and the
     rider, which no longer cancels them. Until C1 is deployed the rider still does; nothing erases before C3 either way.
  4. **The new `users` index, the cancel step and the C1 claim have run on sqlite only** (the same gap as the AH-104a entry, row 1). On sqlite `lockForUpdate()` does nothing, so the claim's "two
     concurrent claims" and "cancel racing a claim" are proven by re-reading inside the transaction and by a source scan that the lock is taken, not by a second connection. Run the claim's specs on
     Postgres before C3 (the same slot as the Postgres run of the queue's range reads).
  5. **A claimed account that never asked (shell `--force-not-requested`) is not hidden from agencies during the run.** `Creator::isUnavailableToAgencies()` reads `deletion_requested_at` only, so a
     creator claimed by force stays discoverable and invitable for the minutes the run takes (a new invite is then cancelled by the rider at erasure). The creator's own sign-in is already refused from the
     claim. Normal mode is unaffected (a request stands, so the creator is hidden). **Escalates:** the force path gaining a button, or a run that can sit claimed for hours (a stuck retry).
     **CLOSED 2026-10-25 (AH-104c C2-0, local, not pushed; ruled "yes" at the C1 review).** `Creator::scopeVisibleToAgencies()` and `isUnavailableToAgencies()` now read `users.erasure_started_at`
     like `deletion_requested_at`, and **the claim revokes every session and token** in the same transaction (`CredentialRevoker::revokeAll`, in `claim()` and `reclaim()`), so a force-claimed
     creator is hidden from agencies and holds no credential from the instant of the claim. Review: [`reviews/account-deletion-admin-c2-review.md`](reviews/account-deletion-admin-c2-review.md).
- **Owner:** identity / platform. **Status:** OPEN. Opened 2026-10-21 at the AH-104b-del Part A review.

## Disable-2FA page navigates to a route that does not exist (BUG, CLOSED 2026-10-21)

- **Where:** `apps/main/src/modules/auth/pages/DisableTotpPage.vue:36` (`router.push({ name: 'app.settings' })` after a successful disable) and `:99` (the back link). No route has that
  name: the only settings route is the agency's, named `settings` (`apps/main/src/modules/auth/routes.ts:418`), so a creator or agency member who disables 2FA is not taken anywhere and the back
  link is dead. `DisableTotpPage.spec.ts:82` pins the wrong name, so the spec passes.
- **Found by:** the AH-104b-del inventory ([`reviews/account-deletion-request-inventory.md`](reviews/account-deletion-request-inventory.md) F7), because that page is the nearest existing re-auth UI.
- **Not fixed:** outside that inventory's scope. Fix with the Security page (AH-104b-del), which gives creators a real destination, or earlier as a Mode B one-liner if Pedram prefers.
- **Fixed in AH-104b-del Part B (`6063e768`, B4):** the page now goes to `creator.security` for a creator and `settings` for an agency member (the back link too); the spec pins the real route names and
  asserts the old unregistered `app.settings` name is never used.
- **Owner:** creator and agency web. **Status:** CLOSED 2026-10-21. Opened 2026-10-21.

## Second-factor fields without a recovery-code switch, and a 422-before-404 on the flag-off route (OPEN, opened 2026-10-22)

- **Where:** the 2FA code field is numeric-keypad-only with no way to enter a recovery code on `VerifyTotpPage`, `DisableTotpPage`, the enrolment confirm in the main app, and the admin app's
  sign-in and its 2FA pages. The server accepts a recovery code on sign-in and on the re-auth paths that use `TwoFactorChallengeService`; the field simply never offered it. Found by the
  AH-104b-del walk W10 (2026-10-22). **Fixed only** on the main-app sign-in and the delete-account dialog (`6aa9af1f`, composable `useMfaCodeInput`). Enrolment confirm takes a TOTP
  code only by design, so it needs no switch; check the rest one by one before copying.
- **Second item.** `POST` to the deletion request route with the flag off returns 422 for a malformed body, 404 for a valid one (validation runs before the flag check). No data effect;
  found in the Part B checks, not fixed.
- **Owner:** identity / creator web, admin web. **Status:** OPEN.

## An admin can connect a leaving creator to an agency, by hand or by an automation rule (CLOSED in AH-104c C3, opened and closed 2026-10-25)

- **Where:** `AdminCreatorConnectionController::store` (admin "connect this creator to an agency", the direct and the request modes) and `RunAutomationRuleJob` (the `ConnectToAgency` action of a
  "creator approved" rule). Neither asks whether the account has a deletion request standing or is erased; the agency-side equivalents all do (`assertAvailableToAgencies()`, AH-104b-del).
- **Found by:** the C2-4 admin manifest (`tests/Support/AdminCreatorSurfaces.php`, kind `open`), which lists every admin file that reads creators and had to say something true about these two.
- **Effect today:** an admin could connect a creator who asked to leave (the agency then sees the creator as hidden from the next list, but holds a relation), or a rule could fire on an approval of
  an account that is leaving. The request mail goes to the creator's real address (pending) or an undeliverable one (erased). No data is lost; nothing erases earlier or later because of it.
- **Not fixed in C2:** it changes what an admin action does, which is a ruling for Pedram, not part of the read-through. Proposed fix: refuse with `isUnavailableToAgencies()` (the same predicate)
  in both places, with a spec each. **Escalates:** C4 (the first real erasure) happening with this open.
- **Closed in C3 (Pedram ruled "close it in C3", 2026-10-25):** `CreatorAgencyDirectConnectService::connect()` refuses first with `DirectConnectOutcome::CreatorUnavailable` (422 `creator.unavailable`, the agency
  side's code), which covers Door 2 and `RunAutomationRuleJob` (the rule records a refusal and connects nothing); `AdminCreatorConnectionController::store` guards Door 1 the same way. The admin SPA maps the code
  to a sentence (`error_unavailable`, ×24). The manifest's two `open` entries became `guarded` and `delegated`, and a spec covers each door, each leaving state and the rule.
- **Owner:** admin / creators. **Status:** CLOSED.

---

## AH-104c C3 — the Erase button: what is unmeasured, and what is tolerated (OPEN, opened 2026-10-25)

1. **The dry-run's duration on production data is unmeasured (P9).** The audit scrub reads the whole of `audit_logs` once (38 MB at the 2026-10-20 read-back) and the notification scrub is the largest write. The job
   has a one-hour timeout and the page calls a run stuck after 3900 s, but nobody has timed either against the real tables. **Precondition for C4:** time the dry-run on a copy of production (or on the account
   itself, read-only) and write the number into the C4 review. **Owner:** Pedram / me. **Escalates:** if the measured run is anywhere near an hour, the timeout and `retry_after` move first.
2. **The erasure specs have run on sqlite only.** C3 adds `afterCommit` ordering (proved against the real `jobs` table, but sqlite), the claim's row lock under a concurrent second click, and the plan's range reads.
   Same slot as "AH-104b-del Part A" item 4: a Postgres CI job for the Erasure and Admin erasure specs. **Escalates:** C4.
   **Update (AH-119 A0):** the whole Erasure suite now runs on the Postgres leg and passes, including the claim lock paths it exercises on a single connection. The leg found `creators.search_vector` unclassified (F2, fixed).
3. **Two near-simultaneous retry clicks can queue two jobs.** The second is harmless (the first holds the engine's cache lock; the second, finding the account erased, is a no-op), and `numprocs=1` serialises them.
   Tolerated; a database-level "one queued job per account" would remove it. **Owner:** erasure. **Status:** OPEN, low.
4. **A refusal "another run is in progress" releases the claim.** In theory a job refused for that reason hands the account back while another job is working on it. With one erasure worker (`numprocs=1`) two
   jobs never run side by side, so the window is closed in practice; if `numprocs` is ever raised this must be revisited first. **Status:** OPEN, latent.
5. **`db_done` (the account is erased, the ledger mirror failed) is finished from the shell only.** The page says so and offers no retry. Acceptable for a first erasure; a button would need its own plan. **Status:** OPEN, low.
6. **"Fresh 2FA" means verified at the click.** A TOTP code can be accepted again inside its window (the verifier has no replay protection); a recovery code is burned. Ruled (Q4) not to claim more. **Status:** accepted.
7. **The queue's `GET /{user}` row is polled every four seconds by the open page.** One admin, one account at a time; no cache. Fine at this volume. **Status:** accepted.
8. **The Erase click's preflight did not refuse `audit_scrub_unavailable`. CLOSED (2026-10-25, after the C3 review; Pedram ruled yes, before C4).** `EraseStarter` now asks the audit-log step before the
   claim, in the first-click preflight, the retry preflight and `start()` itself, and answers 422 `not_ready` with `meta.codes` `['audit_scrub_unavailable']`, before the second factor is checked and
   before anything is claimed. Specs in `AdminErasureEraseTest`; five break-reverts, all caught. **Status:** CLOSED.
9. **`admin.erasure.execute.mfa_not_enrolled` has no locale string.** Unreachable in practice (`EnsureMfaForAdmins` is on the whole admin group); the generic "action failed" sentence would show. **Status:** accepted.

## AH-104d in-app creator sign-up — open items (2026-10-26)

Source: [`docs/reviews/in-app-signup-review.md`](reviews/in-app-signup-review.md).

1. **Invited creators stay web-only (Q5).** The `?token=` invitation path works on the web (the invitation mail opens a browser); nothing in the app reaches it. Needs its own plan (universal links for
   `/sign-up?token=` would be the route). **Status:** OPEN, deliberate.
2. **`webcredentials` (Associated Domains for password autofill/save) is out of scope (Q10).** The sheet's `autocomplete` attributes are in place; the entitlement is not. **Status:** OPEN.
3. **The consent line is a notice, and has no Terms link.** Nothing records that it was shown (no `terms_accepted_at`); the Privacy Policy is the only link, because no Terms page exists (C9). Add the Terms
   link (one i18n slot and one footer constant) when a page exists; revisit whether acceptance must be recorded. **Not legally reviewed.** Ruled 2026-10-26 (Pedram): no legal review now; **"confirm consent wording" is an item on the AH-105 privacy checklist.** **Status:** OPEN until AH-105.
4. **No bot control beyond two limiters** (`auth-ip`, 10 per minute per IP; `auth-signup-email`, 5 per hour per email). A bot using fresh addresses is limited by IP only, and anyone can spend an address's
   five attempts, which blocks that address from signing up for up to an hour (not from an existing account). **Escalates:** abuse seen in the sign-up logs. **Status:** accepted for launch.
5. **The pending page does not advance by itself** when the app returns to the foreground after Safari verification; the creator taps "I've verified, sign in". A resume-refresh `watch` would remove the tap.
   **Status:** OPEN, low.
6. **The native wizard has no locale control** (AH-101 Q10, still open). The sign-up sheet has the language pill; the onboarding wizard does not.
7. **`vitest --coverage` fails its threshold on the whole project** (`AcceptInvitePage.vue`, `VerifyTotpPage.vue`, `useAuthStore.ts`, `SignInPage.vue` lines 102 to 107, the AH-104b-del `pendingDate`
   computed). Not a CI gate. Whether it was already red at HEAD before AH-104d was not checked in a clean worktree. **Status:** OPEN.
8. **The Capacitor external link is unproven (C10, device walk W3).** The consent line's Privacy anchor uses `target="_blank"`; whether the app opens Safari or navigates the app's own view is read on the
   device. If it navigates, use `@capacitor/browser` on the footer-link anchors. **Status:** OPEN until W3.
9. **`signUpNative.css` repeats the sheet rules in `signInNative.css`** (page-scoped by design: the scoping spec enforces one root class per file). A shared sheet partial would remove the duplicate.
   **Status:** OPEN, low.
10. **The sheet's centred-card exclusion in `AuthLayout.vue` has no unit test** (jsdom has no cascade). It is covered by device-walk eyes (W1, W2) only. **Status:** OPEN.
11. **The E2E feature-flag helper is a route with an allow-list of one flag (`account_deletion_enabled`).** CLOSED 2026-10-26: the first version (a `tinker` shell-out guarded by a database-name test) was refused by CI's `catalyst` database and was replaced by `POST`/`DELETE /api/v1/_test/feature-flag/{name}`. A second flag needs a deliberate entry in `SetFeatureFlagController::ALLOWED_NAMES`. **Status:** CLOSED.
12. **A human pass on the machine-authored translations, `ga` and `mt` first.** Ruled 2026-10-26 (Pedram): ship the machine translations. The 35 flow keys (36 for `ro`) and 7 new keys in the ten
    flaky locales were authored by the agent in-session; no native speaker has read them. Irish and Maltese are the least certain, then the other eight. Scope for the reviewer: the strings in
    `i18n-signup-flow-strings.spec.ts` (`FLOW_KEYS`, `NEW_KEYS`). **Added 2026-10-28 (W12):** the three field labels (email, password, confirm password) are now in the flow set; for `mt` the reviewer should also decide the
    word for "password" (the labels say "Kelma tas-sigriet", the error messages still say "password") and for `el` and `ro` whether "Email" stays. **Owner:** Pedram (a reviewer to be found). **Status:** OPEN.
13. **The admin Playwright suite cannot be run against the developer's own admin Vite server.** `reuseExistingServer: !process.env.CI` on the admin Vite entry reuses a dev `pnpm dev` whose proxy targets
    `:8000`, while the E2E API is on `:8001`; both admin specs then fail on a sign-in that never reaches the E2E API (seen 2026-10-26). Stop the admin dev server first, or force `false` locally.
    **Status:** OPEN, low.
14. **A mistyped address at sign-up cannot be corrected from the pending page.** Found on the AH-104d walk (W4, 2026-10-27): a transposed address created a real, unverified account and mailed a stranger's (or nobody's)
    inbox, and the pending sheet only offers resend and sign-in. The address is shown, but nothing invites a second look and there is no confirm-email field or "wrong address?" action. Standard for sign-up forms, so not a
    defect; a "Use a different address" link (sign-up form refilled) is the cheap fix. **Status:** CLOSED 2026-10-27 (Pedram's go): the signed-out pending page has a full-width text button "Use a different address" that returns to `/sign-up` with the first and last name carried over (in `history.state`, never the URL; `signUpDraft.ts`), the email EMPTY and focused, and the password not carried. (First version, reverted the same day on the walk: it prefilled the old address and left the names empty, which was backwards.) Residual, **OPEN, low:** the link does not touch the account already created, so a corrected re-sign-up leaves the
    mistyped, unverified account behind (an orphan, harmless: it can never verify; no purge job exists). Signed-in unverified users do not get the link (`/sign-up` is guest-only; they have Delete instead).
15. **CI runners are pinned to `ubuntu-24.04` because Playwright does not support Ubuntu 26.04.** On 2026-10-27 `ubuntu-latest` began resolving to 26.04 and both E2E jobs failed at `playwright install --with-deps chromium`
    (`Playwright does not support chromium on ubuntu26.04-x64`); backend and frontend were unaffected. Pinned in `.github/workflows/ci.yml` (4 jobs) and `commitlint.yml`. **Revisit** when the installed `@playwright/test`
    lists 26.04 as supported (check its release notes on each Playwright upgrade): then try `ubuntu-latest` again, or deliberately move to `ubuntu-26.04`. 24.04 stays supported by GitHub for years, so this is not urgent.
    **Owner:** Pedram. **Status:** OPEN, low.
16. **`creator.ui.dashboard.title` ("Your application") shipped as English in the ten "flaky" locales.** Found 2026-10-28 on the W8 walk. **Status:** the one key CLOSED 2026-10-28 (translated in `bg el et fi ga hu lt lv mt ro`; pinned by
    `i18n-creator-dashboard-title.spec.ts`, which fails on the English value, an empty value, a missing key, or any value still containing "application"). **Correction to the first draft of this row:** it said the AH-104d
    "no English in the flaky ten" rule forbade this; that rule covers the sign-up flow keys only (`i18n-signup-flow-strings.spec.ts`). **Still OPEN, low (the AH-001 i18n-completeness row; scheduled as AH-110, after AH-105, not a launch blocker for en/es):** about 180 to 205 keys of
    `creator.json` are still the English string in each of those ten locales (22 of them under `creator.ui.dashboard.*`), and nine keys are hybrids with English glued on, e.g. `creator.ui.dashboard.incomplete.title`
    ("Продължете your application"), the card title of the incomplete-application card linked in the W8 fix, plus `pending_review.description`, `rejected.description`, `rejected.resubmit_failed`,
    `creator.wizard.incomplete`, `creator.wizard.feature_disabled`, `creator.ui.wizard.skipped.explanation` and `creator.ui.wizard.steps.review.title`. These need a real translation pass, not a spec.
17. **Offer "Open the Catalyst app" on the verified page, on a phone.** Asked for 2026-10-28 (W14). On the confirm page, once the address is verified and the visitor is on a phone, show an "Open the Catalyst app" link
    (a universal link into `/creator/`) beside "Sign in on the web", instead of only the line "Using the Catalyst app? Return to it and sign in." **Gated on:** the deploy, and universal links proven on a device
    after it (AH-103b is built and pushed but its device walk has not run; the apple-app-site-association file must be served in production first). Until then the line stays text only: a link that opens nothing
    is worse than none. Needs a phone-only condition (not the app's own webview), the Android App Links counterpart (blocked on the release keystore), and a spec per polarity. **Status:** OPEN, post-deploy.

## AH-105 and AH-111 open items (2026-10-29)

Source: [`docs/reviews/store-prep-plan.md`](reviews/store-prep-plan.md) §9 and `docs/store/review-notes.md`.

1. **Reword the web "ships soon" banner after the store release.** AH-111 reworded only the native key; the web key `creator.ui.dashboard.approved.description` still says the full dashboard "ships soon" (Q1, ruled: leave it). Once the store release is out, reword it across 24 locales (Mode A). Tied to tech-debt 17 (the reinstall-marker item that ships in build 3). **Status:** OPEN, after the store release.
2. **The delete texts said "permanently deleted on {date}"** (`auth.ui.deletion.body`, the scheduled banner, the API mail), but erasure is a manual Monday run, so the real day is later, inside the policy's "within one month of the grace ending". **Status:** CLOSED 2026-10-29 by AH-113: all three now say "after {date}" in 24 locales (the es text read by hand, the rest machine-consistent), pinned by `i18n-deletion-date-wording.spec.ts`. **Left open:** a native read of the new phrase in the machine-authored locales, `et`, `lv`, `sl` and `ga` first, where the date after "pärast", "pēc", "po" and "tar éis" may need another case than the date formatter gives (same reviewer as AH-104d row 12).
3. **The Monday erasure routine has not started.** Its start condition is "after C4 preconditions close" (`account-erasure.md` §1d, §2); nothing in §2 is closed. Until it starts, the policy's "within one month" is not yet backed. **Status:** OPEN.
4. **The v3 policy and support texts still differ from the code in a few places** (2026-10-29; v3 fixed the menu path, the recovery-code label, the fallback-line wording, the address and the profile fields): the legal-retention lines are unsupported by the code; "ask your agency to resend" the invitation has no resend feature behind it that I found; the media bucket's region is unverified; "within one month" waits for the Monday routine. The table is in `docs/store/review-notes.md`. **Owner:** Pedram, before publishing. **Status:** OPEN.
5. **AH-104e conflicts with the policy's "security logs" sentence:** a failed sign-in with the old address after an erasure writes the typed address and IP into an audit row that nothing scrubs. **Status:** OPEN with AH-104e.
6. **The Report-a-problem fallback copy button has no label of its own** (its accessible name is the whole line: one new key was the instruction). A second key, "Copy", would give a screen reader a short name. **Status:** OPEN, low.
7. **The App Privacy label must be re-declared** before KYC, tax, payout, social OAuth or payments switch on (`docs/store/app-privacy-answers.md`, last section). **Status:** standing.
8. **The seeder's strength score is 74 in the test environment, not about 85.** Read the number on a local dashboard before capturing; adjust the seeder, not the profile. **Status:** OPEN until the screenshot run.
9. **Spanish screenshots and a Spanish App Store screenshot set** are post-launch (Q3). **Status:** OPEN, post-launch.

## Deploy of 2026-10-29: open items

Source: the Deploy record in [`docs/runbooks/deploy-log.md`](runbooks/deploy-log.md) (entry "AH-106 + AH-107 + AH-108 + AH-103b + AH-109 …"). Everything here was reported, not read from the server by the assistant.

1. **`laravel-queue` runs `--timeout=3600`, but the `database` connection's `retry_after` is 300** (pre-existing, reported from the box's `prod.supervisord.conf`; the repo's default is `DB_QUEUE_RETRY_AFTER` 300 in `apps/api/config/queue.php`, and production's env value is **not read**). Laravel requires the worker's timeout to be **shorter** than `retry_after`; here it is far longer, so a job that runs past 300 s can be released and delivered a second time while the first is still working. The repo's own comment says `retry_after` must exceed the longest job timeout (the portfolio image job is 240 s). Whether more than one `laravel-queue` process runs (`numprocs`) is **not read**; with one process the second delivery cannot start until the first finishes, so the exposure depends on that. The erasure worker is not affected (its own connection, `retry_after` 3700 against a 3600 s timeout, pinned by a spec). **Trigger:** a long job on the default queue, or raising `numprocs`. **Owner:** Pedram and the colleague. **Status:** OPEN; the fix is either a worker `--timeout` below 300 or a larger `DB_QUEUE_RETRY_AFTER`, decided with the longest default-queue job known.
2. **The erasure worker's supervisor definition lives only on the box and the mirror.** It is `laravel-erasure` in `apps/api/.docker/prod.supervisord.conf` (the runbook called it `catalyst-erasure-worker`); GitHub tracks no `apps/api/.docker/` and no supervisor or Docker file at `5d2ecdbc`. **`stopwaitsecs=3700` was requested but is not confirmed** (`production-queue-worker.md` §2a needs it so a one-hour erasure is not killed by a stop). The block from the box was **not** copied into GitHub: a new file holding only that program would conflict with the mirror's file of the same path, and the other programs' definitions are not in this repository. **Next:** the colleague sends the whole file; it is committed to GitHub as the box has it, with `stopwaitsecs=3700` on the erasure program, so the next mirror push and pull agree. **Owner:** the colleague, then Pedram. **Status:** OPEN.
3. **Whether the mirror rewrites SHAs is unconfirmed.** The runbook's docs commit is `a60ffbbf` on the mirror and `5d2ecdbc` on GitHub (same author, time and message). If the mirror adds its own commits (the `.docker` files are one reason it might), `production-queue-worker.md` §8.0's "SHAs are identical across a git mirror" is false, and a later GitHub-to-Bitbucket push could overwrite a file that exists only on the mirror side (row 2). **Check:** on the box, `git log -1 --format='%H %P %T' a60ffbbf` and `git cat-file -t 066ff29c`, compared with GitHub's tree `6d7c2182881526f45e8406678b466d15052cfaa7` for `5d2ecdbc`. **Owner:** the colleague. **Status:** OPEN.
4. **Still pending after the deploy (named so nothing is assumed done):** the **demo account** (`docs/store/demo-account-runbook.md`, built by Pedram with `account_deletion_enabled` ON; **PROD-DATA RISK LOW to MEDIUM**); the **flag flips** (`account_deletion_enabled` ON after the device walks and before build 3 is submitted; `account_erasure_execute_enabled` ON only for one named account, OFF after); TestFlight build 3 (its web gate, C1 to C7, passed 2026-10-30); the Monday erasure routine (after the C4 preconditions). **Owner:** Pedram. **Status:** OPEN.

## Build 3 walk, 2026-11-01: findings

Source: the Build 3 walk bullet in the Deploy record of [`docs/runbooks/deploy-log.md`](runbooks/deploy-log.md). Reported by Pedram; not read from the device by the assistant.

1. **The admin Creator app page shows the app version without the build number.** The app registers its push token with `app_version` taken from `App.getInfo().version` only (`apps/main/src/core/platform/push/usePushRegistration.ts:24`), the API stores that in `user_push_tokens.app_version` (a `string(32)`, `RegisterPushTokenRequest.php:33`), and the admin page prints it, so TestFlight builds 1, 2 and 3 all read `1.0.0` and a tester on build 2 cannot be told from one on build 3. `App.getInfo()` also returns the `build`; the app drops it. **Fix, when wanted:** send `version (build)` in the same field (it fits in 32 characters, no migration; the admin page and its sign-ins dialog need no change), or add a separate `app_build` column. Rows written by builds 1 to 3 hold the version only and stay that way. **Trigger:** the first time two builds are live together and support needs to tell them apart (build 3 and a later build). **Owner:** whoever builds the next native release. **Status:** OPEN; client change, rides the next native build.
2. **`MembershipsIndexTest` "searches members by email substring (case-insensitive)" is flaky** (`apps/api/tests/Feature/Modules/Agencies/MembershipsIndexTest.php:110-125`). The test searches `ALICE`, but the members search matches the **name or the email** (`MembershipController.php`: `ilike` on both columns), and the second member (`bob@example.com`) is created with a **factory-generated name**, which can contain "alice": the response then has 2 rows, not 1. Seen once: CI run 41302590147, attempt 1, at `e6d46abb` (a docs-only commit); it passed on the rerun (attempt 2, all four jobs green). Its sibling "searches members by name substring" sets both names explicitly and does not have the problem. **Fix (test only, not done):** give both members explicit names that do not contain the search term. **Trigger:** any CI run, at random. **Owner:** whoever next touches the memberships tests. **Status:** OPEN.
3. **The App Privacy answers were not compared with a generated Privacy Report.** The build 3 checklist asked for Xcode's "Generate Privacy Report" against `docs/store/app-privacy-answers.md`; it is not available in Pedram's Xcode UI and was skipped (2026-10-31, reported). The answers stand on the code and package reading in that file only. **Trigger:** before the App Store Connect App Privacy section is submitted. **Owner:** Pedram. **Status:** OPEN; find another route to the report (a newer Xcode, or reading the SDK privacy manifests by hand) or accept the file as the evidence, knowingly.
4. **AH-103b W1 to W10 and AH-103d W1, W2, W4 to W6 were walked on the dev build only**, not on TestFlight build 3 (Pedram, 2026-11-01: not blocking submission). Android is later. **Status:** OPEN, "dev-build only".

## AH-114 (agency restyle from Figma) — open items (2026-11-02)

Source: [`docs/reviews/agency-restyle-review.md`](reviews/agency-restyle-review.md) §7, the plan's §7 and the L4 and L5 rulings of 2026-11-02. Web only; nothing here blocks the deploy.

1. **`agency.css` ships in the shared CSS bundle.** It is inert for creator web and native (spec 1: every selector starts with the agency theme classes) but it is downloaded by them: the shared `index-*.css` grew from 773,680 to 802,340 bytes (+28,660; gzip +4,477) between `4780b8a6` and the AH-114 tip (MEASURED, production builds). Loading it from the agency layout would remove it from creator bundles but needs a way to avoid a flash of unstyled agency chrome on first paint and an `App.vue` or router change (shared, frozen by spec 5). **Trigger:** AH-115, or a creator performance budget. **Status:** OPEN.
2. **`AgencyKpiCard` loading skeleton sits about 16px right of the label** (a nit from the L2 review). **Status:** OPEN, low.
3. **Parallel-load timeouts in two creator specs.** `Step2ProfileBasicsPage.spec.ts` (about 6.6 s alone against a 5 s timeout; a different test fails each time) and, seen once on 2026-11-02, `CreatorProfilePage.spec.ts` ("hard-blocks the save for a pending creator when display_name is cleared"; passes alone, 12 / 12). Same cause: the default 5 s test timeout under a loaded full run. **Fix:** raise the timeout for these files, or the global `testTimeout`, as its own commit. **Seen again in AH-116 (2026-11-02), now across more files:** `Step2ProfileBasicsPage.spec.ts` (3 tests in one full run, 1 in another), a `CampaignDetailPage` jobs-board toggle test, `DiscoverPage` pills; and in `apps/admin` (one run, the same loaded machine, load average 260) `ErasureQueuePage.spec.ts` ("needs a reason…") and `PushDeliveriesPage.spec.ts` ("each text/date filter sends exactly its own param on Apply"). Every one passed alone and on the next full run. The cause is the machine (the dev stack and orphaned vitest workers running at the same time), not the specs; a global `testTimeout` raise is the cheap fix. **Status:** OPEN.
4. **Roster Followers and Engagement rate filters are disabled affordances** (no data behind them). `CreatorRosterPage.spec.ts` (D-4) pins them, so they stay. **Follow-up: feed or remove.** Feeding needs follower and engagement data on the roster resource; removing needs that spec edited by name. **Status:** CLOSED 2026-11-02 by AH-116 W3 (`5b3bd02b`): removed, not hidden; the spec was edited by name (the "renders metrics as DISABLED affordances" test became "draws no Followers or Engagement filter and never queries for one"), the Playwright spec and four dead selectors followed, and the three `app.roster.affordances.*` keys went from all 24 locales.
5. **Dashboard "Active campaigns" and "Payments due" show a dash** because `DashboardSummaryController` returns `null` for both (stable placeholders). `DashboardPage.spec.ts` (D-c1-4) pins four cards in a locked order, so they stay. **Follow-up: feed or remove.** **Status:** PARTLY CLOSED 2026-11-02 by AH-116 W1 (`d2a51a62`): "Active campaigns" now reads `meta.status_counts.active` from a `per_page=1` campaigns list call (the summary endpoint still returns `null` for it), and the "Payments due" card is not drawn while `payments_due` is null (the key, label and slot are kept for when payments land; `DashboardPage.spec.ts` was edited by name). **Still open:** a real `payments_due` value; the dashboard summary's `active_campaigns` stays a pinned null on the API side.
6. **Notifications page layout.** `NotificationsPage.vue`, `NotificationPreferencesPage.vue` and the five notification dialogs are shared with the creator app (spec 5 pins them), so on the agency side they are restyled by scope only: no page header, no `agency-card--form`. **Owner:** AH-115. **Status:** CLOSED for the creator web (AH-115 L4.4: `CreatorNotificationsPage` has the page header; the agency page stays as pinned, by decision). Ruled 2026-11-02.
7. **Light-mode logo asset.** The light sidebar inverts the dark wordmark with `filter: invert(1) hue-rotate(180deg)` (S1.2). A real light asset is requested from Catalyst; replace the filter when it lands. **Status:** OPEN, waiting on the asset.
8. **AuthLayout screens are not restyled** (sign-in, sign-up, 2FA enrolment and disable, invitation accept): the layout is shared with the creator app. **Owner:** AH-115 (ruling 13). The creator-side Roboto fallback (the `.text-*` classes and overlays fall back to the system sans on the creator side) goes with it. **Status:** OPEN.
9. **Existing agency strings keep their em dashes and Title Case** (31 em-dash lines in `en/app.json`, and the Title Case strings, 24 locales). Ruling 6: only strings this chunk adds follow the writing rules. **Status:** OPEN, low.
10. **Data the designs show with no source:** target creator count, budget used, next steps, share brief, gender and has-portfolio filters, market count, video counts, brand and campaign message filters, online presence, "View campaign", per-status campaign counts, the Discover age filter (the last two are named future chunks: the API fields and the `DiscoveryListParams` type are needed first). **Status:** PARTLY CLOSED 2026-11-02: per-status campaign counts (AH-116 A1 + W1) and the Discover age filter (AH-116 W2) are built; the rest are OPEN, each needs a feature decision.
11. **The `createdAt` label translations** (`app.brands.fields.createdAt`, 24 locales) are single words written by the model and checked only by `verify-locale` (structure), not read by a native speaker. Same footing as the other machine-consistent locales (AH-111 practice). **Status:** OPEN, low.
12. **The signed-in real-data check against production was not run.** The one real-data check of AH-114 compared the public creator pages (sign-in, sign-up, forgot password, delete account, 404) with the live site: 16 of 20 stops identical, the 4 sign-in stops differ by one scoped-style id that is the same without AH-114 (review §4.1). Pages behind a sign-in were not compared (no credentials). **Owner:** Pedram, with a test creator session, after the deploy. **Status:** OPEN.
13. **The sign-in page's scoped-style id differs between the live site and a local production build** (`CreatorGuideCta.vue`: `data-v-b5682d48` live, `data-v-f90c534f` built, from an unchanged file). Harmless to rendering (the 17 scoped rules are equal) but it means the live build was made from different bytes or a different path than the build I made; the build environment was not read. **Re-read in AH-116 (2026-11-02)** against the live site: the sign-in DOM differs from a local production build in two places, not one. The scoped-style id above, and the guide button's `href` (`data-test="auth-guide-download"`): live `https://catalyst-engine-public.s3.eu-west-….amazonaws.com/creator-guide.pdf`, a local build `/creator-guide.pdf`. The second is a build-time environment value the local build does not have; it is not code. Computed styles, the theme stylesheet and the agency-class check are identical on all four stops. **Status:** OPEN, informational; worth one read of the Netlify build settings at the deploy.

## AH-116 (agency UX batch) — open items (2026-11-02)

Source: [`docs/reviews/agency-ux-batch-review.md`](reviews/agency-ux-batch-review.md) §8 and the plan's §8 ([`agency-ux-batch-plan.md`](reviews/agency-ux-batch-plan.md)). Nothing here blocks the deploy. The AH-114 rows this chunk closed (4, and parts of 5 and 10) are marked in place above.

1. **`can_message` on `CampaignApplicationListItemResource`.** The Message action on a pending application (W7) asks "is this creator on the roster?" by paging the agency's existing `messageable-creators` list (`useMessageableCreatorIds`: 100 per page, at most 10 pages, so the first 1,000 creators; an error means no Message button, never a wrong one). An agency with a larger roster sees Message only for creators inside the first thousand it loads. **Fix:** one additive boolean on the application row; the resource's keyset is exact-pinned, so the pin, the client type and the two consumers (`ApplicationsTab`, `BoardApplicationsColumn`) change together, and `useMessageableCreatorIds` is deleted. **Trigger:** an agency near 1,000 roster creators, or the next change to the applications resource. **Status:** OPEN.
2. **Dashboard activity rows carry no entity ids,** so creator, campaign and brand names in the feed cannot link (the one surface of AH-116 item 5 that was not built). **Fix:** an additive field on `DashboardActivityFeed` (ids and names in the allowlisted metadata); the PII posture of the feed's metadata is decided first. **Trigger:** the next dashboard chunk. **Status:** OPEN.
3. **The `discover.detail` branch of the creator-link rule has no caller.** The rule (ruling Q6) is: relation known, link `roster.detail`; otherwise `discover.detail`. Every surface AH-116 links from knows the relation, so every link goes to `roster.detail` and no helper was written for a branch nothing uses. **Trigger:** the first agency surface that shows a creator who may not be on the roster (a job-board applicant list that is not roster-gated, for one). The helper appears with that surface. **Status:** OPEN, informational.
4. **Weak-locale strings.** (a) All 9 keys AH-116 added (216 strings: `app.campaigns.summaryActive`, `app.discover.emptyFiltered.ageNote`, `app.campaigns.detail.files.{title,viewAll,more,internal,download}`, `app.campaigns.applications.message.{action,label}`) were written by the assistant for all 24 locales and checked only by `verify-locale` (structure), the vocabulary grep and a label-in-name read of the Message label. The ten weaker locales (`bg`, `el`, `et`, `fi`, `ga`, `hu`, `lt`, `lv`, `mt`, `ro`) need a native read before they are called done; the Message label uses a plain "{action}: {name}" shape in most locales because inflected forms (Lithuanian, Latvian) would not contain the visible word (WCAG label in name). (b) **Existing, not from this chunk and not fixed:** in `app.json`, `hr` has 108 strings, `sk` 117 and `sl` 109 (longer than 14 characters) that are byte-identical to the Czech string for the same key and different from English (for example `app.subtitle`, `app.sprint0Notice`, `app.messaging.composePlaceholder`, `app.messaging.empty`). MEASURED 2026-11-02 over `apps/main/src/core/i18n/locales/*/app.json` only; the other namespaces were not measured. **Fix:** real translations for those three locales; start with the strings agency users see. **Owner:** Pedram (native readers). **Status:** OPEN.
5. **Discover has no Playwright coverage.** No spec under `apps/main/playwright/specs/` visits `/discover`, so the age filter (W2) and the Discover page in general are covered by Vitest and the walk only. **Fix:** one spec that signs in as an agency admin, opens Discover, sets an age range and sees the result count move (the seeded creators need dates of birth). **Status:** OPEN.
6. **Pool members `per_page` is ignored.** `TalentPoolMembershipController::index` paginates a fixed 25; the wrapper's `per_page` is dropped by the server, and the pool page pins `{ page: 1, per_page: 25 }` in its spec. Harmless today (25 is what is drawn); it becomes a trap the day a page size is added to the UI. **Status:** OPEN, low.
7. **An "include creators with no date of birth" bound** on the age filter (Discover and the roster). Creators without a birthday never match an age filter; Discover now says so once under the filtered-empty message (`app.discover.emptyFiltered.ageNote`), the roster does not (item 8). The option is still the one named in the AH-088 row. **Trigger:** unchanged from that row. **Status:** OPEN.
8. **The roster's age filter has no unknown-age explanation** (the same exclusion, no line), and the roster's filtered-empty message is the generic one. Plan P4: the same line goes to the roster in a follow-up. **Status:** OPEN, low.
9. **No "back to the filtered list" on the new route links.** A roster name, a pool member and a thread header now open the creator's page as a route; leaving it lands on the default list, not the filtered one. Discover and the roster already restore their own lists (`useBackToList`). **Status:** OPEN, low.
10. **The Playwright run on this machine needs three things the config does not do.** (a) `TEST_HELPERS_TOKEN` must be exported (the global setup says so). (b) The `catalyst_e2e` database must already exist and be migrated: Playwright starts the API `webServer` and probes `/up` **before** `globalSetup` runs `migrate:fresh`, and with `CACHE_STORE=database` on an unmigrated database `/up` answers 500, so the run dies with "Timed out waiting 60000ms from config.webServer" (seen 2026-11-02 with the database freshly created: `CREATE DATABASE catalyst_e2e` and `DB_DATABASE=catalyst_e2e php artisan migrate:fresh --force`, the second only after `php artisan db:show` printed `catalyst_e2e`). (c) The dev stack must be down on 8000, 8001 and 5174 (the admin suite needs its own Vite so the proxy points at 8001). **Fix:** have `global-setup` or a `pretest:e2e` script create and migrate the database before the servers start, or probe a route that does not touch the cache. **Status:** OPEN.
11. **One blank-page timeout in the first full main E2E run of AH-116** (`hand-off-at-approval-lifecycle.spec.ts`, "…approving it completes the assignment": `page.goto` to the campaign page left a white page and `tab-drafts` was never found until the 180 s test timeout). It passed alone (46 s) and in the rerun of the full suite. The trace was not kept (a passing rerun deletes `test-results`). Cause not isolated; the machine was at load average 35 to 260 at the time. **Trigger:** if it recurs, keep the trace and read the console. **Status:** OPEN, watch.
12. **`SignUpRateLimitTest` "answers a taken address and a free one identically once the limit is hit" is flaky on a second boundary** (`apps/api/tests/Feature/Modules/Identity/SignUpRateLimitTest.php:151-166`). Both 429 bodies carry `"Too many requests. Please try again in N seconds."` and `meta.seconds`, N coming from the limiter's remaining time; the test posts the free address and then the taken one and compares the two bodies after masking only `request_id` and `trace_id`, so when the two requests straddle a clock second one body reads 3600 and the other 3599 and the assertion fails. **Seen once, found during AH-116 and not caused by it:** CI [run 41546799931](https://github.com/pedram-kh/Engine/actions/runs/41546799931), attempt 1, Backend job, "Prove hermeticity" step, at `b7c4b325` (a docs-only commit: no file under `apps` or `packages` differs from `8041b5f0`, whose run [41545247122](https://github.com/pedram-kh/Engine/actions/runs/41545247122) was green, 4183 passed and 1 skipped). **Fix (test only, not done):** mask `seconds` and the "in N seconds" text like the ids, or freeze the clock with `Carbon::setTestNow` around the two posts. **Trigger:** any CI run, at random (one occurrence seen; the rate is not known). **Owner:** whoever next touches the sign-up tests. **Status:** OPEN.

## AH-117 (admin list navigation) — open items (2026-11-04)

Source: [`docs/reviews/admin-list-navigation-review.md`](reviews/admin-list-navigation-review.md) §10 and the plan's §8 ([`admin-list-navigation-plan.md`](reviews/admin-list-navigation-plan.md)). Nothing here blocks the deploy.

1. **The cursor and Apply-button lists keep their state in local refs.** Audit log, Impersonation log and Push deliveries were not converted. They need an `isoDateParam` codec, a draft/applied split for the Apply button, and a decision on the cursor stack (a cursor token can sit in the URL, but "previous" cannot survive a reload). **Trigger:** the first time someone asks for back-from-detail on one of them. **Status:** OPEN.
2. **The Erasure queue tab is not in the URL.** Six tabs, and an append-style "load more" cannot restore its depth after back. The tab itself could go in the URL; the depth cannot without a paged list. Pedram used this page in production on 2026-11-01. **Status:** OPEN.
3. **No admin Playwright spec covers list → detail → back, URL restore or scroll restore.** The admin suite is two sign-in specs and has no list fixtures; a list spec needs seeded creators and an agency. AH-117's proof for the browser behaviour is Vitest (jsdom, a memory router) and one manual Approvals walk (review §7); the scroll restore in particular is not covered by anything automated. **Fix:** one spec that seeds 30 creators, opens Approvals at `per_page=10`, goes to page 3, opens a row, goes back and asserts the URL and the first visible row. **Status:** OPEN.
4. **Dev setup: `localhost:5174` cannot sign in; `127.0.0.1:5174` can.** `SANCTUM_STATEFUL_DOMAINS` in `apps/api/.env.example` (and the sample in `docs/runbooks/local-dev.md`) lists `127.0.0.1:5174` but not `localhost:5174`, so a sign-in on `localhost:5174` fails with "Something went wrong" (`identity.login.no_session_bound_on_request` in the API log). (`.env.example` lists `localhost:5173` for the main SPA; the admin port has only the `127.0.0.1` form.) **Fix:** add `localhost:5174` to the example and the runbook sample; or write "use 127.0.0.1" in the admin section of the runbook. **Do not** add a bare production origin: the `.env.example` comment above that line explains why production's value stays free of `localhost`. **Status:** OPEN, dev-setup only, no production effect.
5. **`apps/main` seeds its list state one way.** A sidebar click on a filtered roster or Discover leaves the refs stale while the URL goes bare (the admin composable re-seeds on a route change, ruling Q4; main's does not). **Status:** OPEN, low.
6. **User search and Impersonation log free-text search are deliberately not in the URL** (the text can be an email address, and a URL is logged and shared). Agencies and Creator app search are in it (ruling Q7). **Status:** OPEN, decision recorded.
7. **The draft/applied search helper is written out per page** (Agencies, Creator app) and not shared. **Trigger:** the first follow-up that needs it a third time (the cursor lists, row 1). **Status:** OPEN, low.
8. **Playwright on this machine, further observations** (adds to AH-116 row 10): (a) `PLAYWRIGHT_BROWSERS_PATH` must be `$HOME/Library/Caches/ms-playwright` (a sandbox cache holds a different browser set); (b) in the first admin run the Vite that Playwright launches refused connections (`ERR_CONNECTION_REFUSED` on 5174) and a Vite started by hand with `CATALYST_ADMIN_API_PROXY_TARGET=http://127.0.0.1:8001 pnpm dev` was reused; cause not isolated. **Status:** OPEN, watch.
9. **Resolved by AH-117 (P3): the sidebar-click scroll edge.** A route-driven re-seed (a bare sidebar URL on a filtered list) now scrolls to the top (composable divergence 4, S1 case 12). Recorded as resolved, not as debt.

## Fresh-machine setup findings (2026-11-04)

Source: first full install and board run on a new Mac (macOS 27, arm64, Node 22.23, PHP 8.4.27, `sharp` 0.32.6, Chromium 147).

1. **`appIconAssets.spec.ts` is pixel-exact, so it is environment-dependent: pixel-exact icon spec, make tolerant or CI-only.** `apps/main/tests/unit/native/appIconAssets.spec.ts` (2 of its 20 tests: "are reproduced pixel-for-pixel by the committed script" and "is deterministic: the placement function reproduces the committed iOS splash") fails locally with `splash.png differs from a fresh build`. The other 4069 `apps/main` tests pass. The likely cause is `sharp`/libvips output differing by platform; INFERRED, not isolated. **Decision:** no asset regeneration. **Fix when it comes:** compare with a per-pixel tolerance (as the AH-114 walk does for thumbnails), or run the spec in CI only. **Status:** OPEN, low.
2. **Docs port mismatch for local Postgres and Redis.** The docs and `.env.example` files say Postgres 5432 and Redis 6379; this machine's root `.env` maps them to 5435 and 6380 (tidied from a duplicated `POSTGRES_HOST_PORT` / `REDIS_HOST_PORT` pair in the local, gitignored file), and `apps/api/.env` carries `DB_PORT=5435` / `REDIS_PORT=6380` to match. `scripts/setup.sh`, the README and `docs/runbooks/local-dev.md` §5 item 6 assume the defaults. **Fix when it comes:** state the override pattern once in the README quickstart (root `.env` ports and `apps/api/.env` ports must agree). **Status:** OPEN, low.
3. **A local `apps/api/.env` that drifts from `.env.example` fails 89 Pest tests with a misleading error.** Missing a bare `localhost` in `SANCTUM_STATEFUL_DOMAINS` (plus `FRONTEND_MAIN_URL`, `FRONTEND_ADMIN_URL`, `SESSION_COOKIE`) made the login tests throw "Login attempted on a request with no session bound" (500s). `phpunit.xml` does not pin those keys, so the suite depends on the developer's `.env`. **Fix when it comes:** pin the Sanctum/frontend/session keys in `phpunit.xml`, as it already does for the AWS and hashing keys. Related to AH-117 row 4. **Status:** OPEN, medium (a green board should not depend on a local file).

## AH-118 (campaign rules) — open items (2026-11-05)

Source: [`docs/reviews/campaign-rules-inventory.md`](reviews/campaign-rules-inventory.md) and the plan ([`campaign-rules-plan.md`](reviews/campaign-rules-plan.md)). Nothing here blocks the chunk.

1. **Flaky debounce test in the admin Creator app page spec.** `apps/admin/src/modules/creators/pages/CreatorAppPage.spec.ts:247`, "the search is debounced: many keystrokes, ONE request after the pause, from page 1". It failed once in CI and passed on rerun (CI run 41929794025, the green rerun). The failed attempt's log was not captured, so the cause is unconfirmed; the suspect is the fake-timers setup (`vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })` at `:250`, with `advanceTimersByTime` steps) racing the real clock or the `requestSeq` guard. **Trigger:** the next recurrence; capture the failure output first. **Status:** OPEN, low.
2. **Accept can race an offer edit.** A creator who taps Accept on a page loaded before the agency edited the amount accepts the new amount without having seen it (AH-118, ruling Q6: no confirmation step, race accepted). **Fix:** a stale-offer guard: the accept call carries the fee the creator saw and the API answers 409 `assignment.offer_changed` when it differs (an API shape change on `POST creators/me/assignments/{assignment}/accept`). **Status:** OPEN.
3. **Region-locked chip on the job board card.** AH-118 shows "Not available in your region" on the detail page only (ruling Q10); the card carries no flag. **Fix:** `is_region_locked` on the card resource and a chip on `CreatorJobsPage.vue`, with the exact-keyset tests updated. **Status:** OPEN, follow-up.
4. **RESOLVED (AH-119 A0, 2026-11-06): Postgres: four failures that predate AH-118, and no two-connection proof.** The four are fixed (and 13 more the first full Postgres run found); `PostgresRowLockTest` proves both locks with two real connections. Original text: On local Postgres 16, `CampaignApplication*` and `CampaignAttachment*` abort the transaction and `CampaignCrudTest` and `InviteEmailNotificationTest` assert jsonb key order; all four fail on `origin/main` too (plan §14). The `lockForUpdate` on offer edit and contract attach has run on Postgres in ONE connection only; a real two-connection race has never been executed. **Fix:** fix the four, and add a two-connection test (a second process holding the row lock). **Escalates:** the first Postgres CI job.
5. **`mdi-cash-edit` is unverified against the native icon subset.** It renders in the web and the walk harness. If the iOS build bundles a trimmed icon font, the notification row may show a blank icon. **Fix:** confirm in the device walk (N5), else pick an icon already in the bundle.
6. **The creator-baseline walk cannot see data-driven creator pages.** It runs with no API (every call is a 503), so the job detail, assignment pages, chat and notifications are never rendered with data in it: "142 identical" says nothing about them for AH-118. They are covered by Vitest (web and native polarity) and screenshots. **Fix:** give the creator walk fixtures for those five surfaces, as the agency walk has.
7. **E2E cannot reach a restricted job for an already-engaged creator.** `contracted-assignment` seeds a campaign that is not on the jobs board, so its job detail 404s. The branch order (an engagement beats the region note) is Vitest-only. **Fix:** an optional `listed: true` on that helper.
8. **Build 3 against the new API.** Build 3 maps an unknown notification type to the generic `fallback` template (`templates.ts`), but a 422 `job.region_not_allowed` on Apply in build 3 shows the generic error, and a build-3 device has no `region_lock_reason` hint. Not proved on a device. Tester note in plan §6.

## AH-119 A0 findings (Postgres leg, 2026-11-06)

The first whole-suite run on Postgres 16 failed 17 specs in 13 files (196 s). Fifteen were specs that only ever ran on SQLite (SQLite introspection, a failed statement that aborts the wrapper transaction on Postgres, jsonb key order, `char(n)` padding). Two are application findings:

1. **F1 (FIXED, AH-119 A0): `users.preferred_language` is `char(2)`, so an empty value is stored as `'  '` and `?: 'en'` did not fall back** (23 call sites). Fixed with `User::mailLocale()` (trims, then falls back); every site uses it, `UserMailLocaleTest` pins that no `preferred_language ?: 'en'` remains under `app/` and exercises empty, blank and real values on both legs; the Postgres spec in `CreatorLifecycleMailTest` is un-skipped. Break-revert (no trim): 3 specs fail on Postgres. No migration, no data change.
2. **F2: the erasure registry did not know `creators.search_vector`** (a Postgres-only STORED generated column over `display_name` and `bio`; the migration is pgsql-guarded, so the SQLite schema never had it and the RegistryVerifier could not see it). Fixed: classified KEEP (derived) with `RegistryVerifier::POSTGRES_ONLY_COLUMNS` so the stale-entry check tolerates its absence on SQLite, and `ErasureSearchVectorTest` proves on Postgres that erasing the source columns empties it (a lexeme search for the name and for a bio word returns the row before, nothing after). **Residual:** dead tuples of the old vector remain in the table and GIN index until autovacuum; not a read path, noted for the DPO answer.
3. **Spec skips on Postgres (stated, not hidden):** the `' ie '` / `' fr '` padded-country spellings in `CreatorJobRegionTest` (Postgres refuses a padded value in `char(2)`, so production cannot hold one).
4. **`PostgresRowLockTest` costs two `migrate:fresh` runs per spec** (it needs committed rows, so it cannot use the wrapper transaction); about 1.5 s each. Keep it to row-lock specs.

## AH-119 (Messages v2) — open items (2026-11-06)

Source: [`messages-v2-review.md`](reviews/messages-v2-review.md). Nothing here blocks the push; items 1 and 2 gate the flags.

1. **Build 4 device walk (W1 to W9) not run.** Native external-link opening, image paste and drop in WKWebView, the "⋯" menu with a thumb, the edit window, the closed-thread rule, the icon badge after a delete. [`messages-v2-device-walk.md`](reviews/messages-v2-device-walk.md). **Gates:** the Stage B flag (Q9). **Status:** OPEN, Pedram's.
2. **Simulator bundle build not run.** `pnpm build` passes and `CURRENT_PROJECT_VERSION` is 4 in both configurations; no `xcodebuild` proof that the bundle carries it. **Status:** OPEN.
3. **Migrations never run against a production-sized `messages` table.** Nullable columns without defaults are metadata-only; the two GIN index builds (inside the migration transaction, not `CONCURRENTLY`) take a write-blocking lock for as long as the build runs (about 7,100 and 3,800 rows at the 2026-10-20 read). **Fix if the read-back list shows a larger table:** build `CONCURRENTLY` by hand first. **Status:** OPEN until the deploy.
4. **No true two-writer race spec** for edit against delete: covered by the lock probe, a holder timeout and a committed-delete-then-edit case. **Status:** OPEN, low.
5. **Search is wired in the unified inbox only** (needs `messages_v2_inbox_enabled`); the Direct-only list has no campaign route for a hit. **Status:** OPEN, by design.
6. **Search matches by word prefix on Postgres and by substring on SQLite.** Documented in the contract; a mid-word search finds nothing in production. **Status:** OPEN, accepted.
7. **Brand colour is derived (not written) for brands with none, on inbox surfaces only.** Other surfaces show the neutral dot. **Status:** OPEN, accepted (A4).
8. **No client-side 10-file cap on pasted or dropped images**; the server enforces it. Oversize uses the generic upload error. **Status:** OPEN, low.
9. **Forward-compat (build 3 against the new API):** an old install renders a deleted message as a blank bubble, which is why the Stage B flag waits for build 4 (Q9). Not proved on a device. **Status:** OPEN.
10. **The privacy and deletion texts for kept originals are a notice, not legally reviewed** (`docs/store/`). The in-app "What stays" sentence is pinned in 24 locales by `i18n-deletion-kept-edited-messages.spec.ts`; es was written by hand, the rest machine-consistent. **Status:** OPEN, legal read.
11. **Weak-locale risk on the new keys:** 67 Stage B and A keys plus the deletion sentence were written by the assistant; the flaky-ten locales get a native read before the flags are armed. **Status:** OPEN.
12. **Playwright cold-start hang seen once** (`assignment-offer-edit`, first full local run timed out waiting for the sign-in form; passes alone and on rerun). Suspect: Vite dependency re-optimisation on a cold server. **Trigger:** recurrence in CI. **Status:** OPEN, low.
13. **The erasure worker restart rule:** the worker loads `Steps` and the registry, which this chunk changes; no deploy or `queue:restart` while an erasure is claimed (earliest real due date 2026-11-15). **Status:** standing.
14. **Creator inbox v2 (unified list + search on the creator side)** — follow-up under **AH-115**. AH-119 built the unified inbox, filters and message search for the agency only; the creator's Messages screen is unchanged. **Status:** OPEN, owner AH-115, raised in the AH-119 walk (2026-11-06).
15. **Search-snippet highlight is client-side.** The walk asked for the `ts_headline` markers; the API does not return markers (the snippet is plain text, by contract). The web marks the typed terms itself (`highlightSnippet`, text nodes in a styled span, never HTML), by word prefix, case-insensitive; accents are not folded, so a Postgres match through unaccenting would show unmarked. **Trigger:** a locale where that shows. **Status:** OPEN, minor.
16. **Local S3 for the dev stack was down (AH-119 walk, 2026-11-06).** `docker-compose.yml` pulled `minio/minio:latest` and `minio/mc:latest`, which are no longer published on Docker Hub ("pull access denied"; quay.io answers 401), and the Homebrew `minio` and `mc` binaries crash at start on this macOS (`go-m1cpu` SIGSEGV). With nothing on `localhost:9100` every presigned upload failed in the browser ("An attachment failed to upload", screenshot paste included). **Fixed:** compose now uses the frozen `bitnamilegacy/minio` and `bitnamilegacy/minio-client` builds (data at `/bitnami/minio/data`, same ports and buckets); init, CORS preflight from `http://127.0.0.1:5173`, the presigned PUT and `complete` were exercised against it. **Still open:** the legacy images get no security updates (dev only) and the existing `catalyst-minio-data` volume layout changed, so an old volume would need re-seeding; the Homebrew `minio` and `mc` packages installed during diagnosis are still installed and unusable here. **Status:** RESOLVED for dev, follow-up OPEN.
17. **Lightbox download on the Capacitor app shares the signed URL, not the file (AH-119 walk, 2026-11-06).** `@capacitor/share` hands the system sheet a link that expires with the signed URL; sharing the bytes (Save Image to Photos) needs `@capacitor/filesystem` and a native build. Also the web download needs the production media bucket's CORS to allow GET from the web origins. **Trigger:** first "I cannot save the image" report, or build 5. **Status:** OPEN.
18. **Rotate the Firebase service-account key before the App Store release (exposed in a transcript on 2026-11-06); rule: never print .env files.** A command printed `apps/api/.env` into the agent transcript, which holds the key. **Status:** OPEN, blocks the App Store release.
19. **Native S3 CORS origins were never provisioned (CLOSED 2026-11-09).** Build 4 production walk, 2026-11-08, step 3: attaching a photo from the app (paperclip or paste) fails with "An attachment failed to upload". The app's PUT to the presigned S3 URL runs in the WKWebView with origin `capacitor://localhost` (iOS; Android `https://localhost`), so the media bucket needs a CORS `PUT` rule for both; the October deploy added them to the API's CORS only (`FRONTEND_EXTRA_ORIGINS`), and no runbook step covered the bucket. Diagnosis was read-only (code and docs; the bucket's rules and the preflight were **not read**). The rule is with the colleague (read existing, append, write back, preflight check). **Affects every presigned upload from the native app** (message attachments, portfolio, offer attachments), not only messages. **Trigger:** the rule applied and the photo step re-walked on the app. **Also:** add the native origins and the preflight check to the deploy runbook's CORS step (P6 of `deploy-ah116-ah119.md` covers the web origins only). **Status:** CLOSED 2026-11-09 (reported): the colleague applied the native-origin CORS rule on 2026-11-09 and Pedram re-tested photo upload from the app in production, paperclip and paste: pass. The rule itself and its preflight were reported, not read by the assistant. **Still open from this row:** the runbook CORS step (P6 of `deploy-ah116-ah119.md` covers the web origins only) still needs the native origins and the preflight check added.

20. **The four shared auth screens (and `/agency/sign-in`) do not have the creator look (AH-115, 2026-11-09).** 2FA, forgot password, reset password and accept invitation are reachable by agency users, so by plan ruling 1 they stay as they were; a creator who signs in sees the creator look on sign-in and sign-up, then the old look on these four. The creator-reachable screens are listed in `modules/auth/layouts/creatorLook.ts`. **Fix when asked:** restyle by role (the user is known at 2FA, not at forgot or reset) or restyle all four and accept the agency change, then re-record the agency baseline on purpose. **Trigger:** the first tester remark about the mismatch. **Status:** OPEN.
21. **No light variant of the auth logo (AH-115).** The creator light theme is derived; the auth screens show the one logo asset, which is made for the dark canvas. **Trigger:** the first light-theme review on a device. **Status:** OPEN.
22. **Index watch: `relationship_threads(creator_id)` (AH-115 L4).** Migration `2026_11_09_100000` adds the index; at 300 seeded rows Postgres 16 still chooses a seq scan (correct for a 4-page table) and picks the index only with `enable_seqscan = off`. Not proved chosen at production size. **Trigger:** the table passes a few thousand rows, or the creator inbox p95 moves: re-run `EXPLAIN (ANALYZE)` of `CreatorMessageInboxQuery` (plan in `creator-restyle-plan.md`, L4.1). **Status:** WATCH.
23. **Build 5 share limits (AH-115 / row 17).** The lightbox share on the app still hands over the signed URL, not the bytes, so it expires; saving to Photos needs `@capacitor/filesystem` and a native build. Build 5 does not change this. **Trigger:** build 6 planning or the first "cannot save the image" report. **Status:** OPEN.
24. **The walk had a font race (AH-115 L5; CLOSED 2026-11-09).** The 12 agency auth targets at 1280 and the 40 creator targets that show the locale select flipped between recordings on an unchanged tree: the select is auto-width and its width depended on which Inter subset files (Latin-extended, Cyrillic, Greek) had loaded at capture time (67.34 px against 67.67 px). **Fixed** in `tools/walk/walk.mjs` (`open()` requests every weight with a multi-script sample, then awaits `fonts.ready`); both baselines re-recorded with it (agency from the pre-chunk runtime, creator at the tip), compared repeatedly: 126 / 126 and 142 / 142. A compare recorded before the fix can show those targets moving for that reason alone. Dev tool only, nothing ships. **Status:** CLOSED.
25. **The agency shell has no mobile layout (AH-120 web checkpoint, 2026-11-11).** `AgencyLayout.vue` keeps its navigation drawer permanent (`drawer = ref(true)`) at every width, so at 390 it covers most of the content until the user toggles it; and with it closed the campaign detail Overview still collapses (the date and description columns squeeze to a few characters wide, the glance and files cards overflow). **Pre-existing:** seen with `campaign_brand_exclusivity` OFF and with no AH-120 field in the payload; the AH-120 Overview row inherits it and is clipped there. The campaign form, the Applications tab and the invite dialog are usable at 390. **Trigger:** the first request to use the agency web on a phone, or a responsive pass on the agency shell. **Status:** OPEN.
26. **Playwright `--workers=2` flakes (AH-120 web checkpoint, 2026-11-11).** A full run at two workers fails 2 to 4 unrelated specs per run, a different set each time: the creator wizard (`session_expired`), the jobs-board full lifecycle, a 429 from `verifyEmailViaApi`, talent pools, message search. The two that repeated also failed with the AH-120 spec excluded (`--grep-invert AH-120`), and every one passes alone and in the serial run (63 / 63 at `--workers=1`). **Suspected, not proved:** `failed-login-lockout-and-reset` fast-forwards the server clock and the throttle neutralise/restore calls are global, so concurrent specs see expired sessions and re-armed throttles. **Until fixed:** serial (`--workers=1`) plus CI is the gate. **Trigger:** isolate by running the lockout spec alone beside each flaker, then give it a serial project or its own API instance. **Status:** OPEN.
27. **`appIconAssets.spec.ts` fails on this machine (AH-120 web checkpoint, 2026-11-11).** `committed sources > are reproduced pixel-for-pixel by the committed script` and `is deterministic: the placement function reproduces the committed iOS splash` fail on macOS 27.2 / Apple silicon: `splash.png` differs from a fresh build. **Machine-specific, MEASURED:** run in the same sitting on a worktree of `origin/main` (`d221ad4f`, no AH-120 web code) it fails the same two tests; the other 18 pass. No native or icon file changed on the AH-120 branch. Probably raster output of the local `sharp`/libvips build; CI is the reference. **Trigger:** a CI failure of this spec, or a Mac with a matching build to compare. **Status:** OPEN (environmental).
28. **Plural forms are capped at English's two for every locale (AH-120, 2026-11-11).** The parity spec requires every pluralised message to have the same form count as `en`, so the Slavic, Baltic, Celtic and Maltese locales (3 to 5 CLDR categories) get `one | other`, and the `other` form has to read right for few and many. AH-120's invite warning does that (a neutral "count: N" phrasing for cs, sk, pl, hr, sl, ro, lv). **Latvian is worse:** its category order is `zero, one, other`, so with two forms a count of 1 picks the second form and `zero` the first; the AH-120 warning is identical in both forms for that reason (a count of 0 never shows). Existing two-form Latvian and Polish messages in the repo have the same quirk (Polish 2 to 4 vs 5+). **Fix when asked:** let a locale author more forms than `en` (the parity rule and `buildPluralRules` already clamp), then revisit the two-form messages. **Trigger:** a native-speaker review of pl, cs or lv. **Status:** OPEN.
29. **Job detail shows an empty gap left of the brand name when the brand logo cannot load (AH-120 walk, 2026-11-11).** `CreatorJobDetailPage.vue` renders the 56 px brand `v-avatar` whenever `brand.logo_url` is set, inside a flex header with `gap: 16px`. A brand with **no** logo (`logo_path` null) has `logo_url` null, renders no avatar, and has no gap. The gap appears when `logo_path` is set but the object is missing or unreadable in storage (the avatar is an empty 56 px box). **Pre-existing, not AH-120:** the header markup, the CSS and `CreatorJobCardResource` are byte-identical to `origin/main` (AH-120's only change to the file is the locked-state alert and the 422 handler); locally it shows because `BrandFactory` defaults `logo_path` to `agencies/seed/brands/<slug>/logo/seed.webp`, a path no seeder uploads. **Fix when asked:** `@error` on the `v-img` hides the avatar (or a letter fallback). **Trigger:** a production brand whose logo object is deleted, or the next job-detail polish. **Status:** OPEN (cosmetic).
30. **`CreatorAppPage` search-debounce spec flaked, and its "10 s of room" was fake (CLOSED locally 2026-11-11, fix unpushed).** `apps/admin/.../CreatorAppPage.spec.ts > the search is debounced` failed CI run 43110640162 (timeout at 5 s; admin 689 / 690) with no admin file changed since the last green. **Root cause (measured):** the test restored real timers before waiting for the URL write, which drops every timer the router push had queued on the fake clock, so `q` never reached the URL; it passed only when an earlier test in the file had warmed the route (**0 / 30 passes when run alone**, about 1 in 10 failures in the full file). The earlier "fix" (a 10 s `waitFor`) could not work: the test timeout is 5 s, and when raised to 20 s the wait still ran the full 10 s and failed with `{}` against `{ q: 'ada' }`, so it was never slowness. **Fix:** keep the fake clock installed and advance it (`advanceTimersByTimeAsync(50)` plus `flushPromises`, bounded at 20 steps); no real-time wait. **Evidence:** whole file 20 / 20 and the test alone 20 / 20 serial; break-reverts (debounce set to 0: 2 specs fail; `q` never set: 3 specs fail), restored byte-identical. **Lesson:** a `waitFor` timeout larger than the test timeout is a no-op; and `useRealTimers()` mid-test discards pending fake timers. **Status:** CLOSED once the commit is pushed.
31. **Impersonation carries no marker in Sentry (AH-121 C2, 2026-11-14).** During admin impersonation the SPA's events carry the impersonated user's ulid as `user.id` and the impersonated type as `user_type`, with nothing saying an admin was acting; an admin's own test can read as that user's bug. The plan's `impersonated: true` tag (sentry-plan.md B2) was not built. **Trigger:** the first Sentry issue that turns out to be an admin's impersonation session. **Status:** OPEN, low.
32. **Both admin Playwright specs fail locally on the pristine tree (AH-121 C2 gate, 2026-11-14).** `admin-mandatory-mfa-enrollment.spec.ts:82` (no redirect to `/sign-in?redirect=/settings`) and `admin-sign-in.spec.ts:69` (TOTP field not visible) fail at about 5.6 s with `--workers=1` on this machine, with and without AH-121 C2 (checked on HEAD `f684af74`). The 5.6 s matches the 2FA-confirm timing mechanism of the earlier rows (the C0.2b `BCRYPT_ROUNDS` fix, which is in `playwright.config.ts` as `'4'`); why it does not hold here is **not diagnosed**. Admin has only these two E2E specs, so the admin E2E gate is red locally. Main E2E: 63 / 63. **Trigger:** the next CI run of `e2e-admin`, or any change to admin auth. **Status:** OPEN.
33. **Android Sentry build not read (AH-121 C3, 2026-11-14).** `versionCode` is 6 and `cap sync` added `:sentry-capacitor` to the Gradle settings, but there is no JDK or Android SDK on this Mac, so the Android build, the plugin's Android init and an Android crash were never run. The native option set (sessions off and so on) is bridged by the plugin's Android side too; not measured. **Trigger:** the first Android build, before any Android release. **Status:** OPEN.
34. **Native source maps and symbols have no release to match (AH-121 C3, 2026-11-14).** Native events are released as `com.catalystgrowth.platform@<version>+<build>`, but the build helper names the web bundle's release `catalyst-main@<hash>` and uploads maps under that name when a token is set; native crash frames are unsymbolicated (no dSYM upload). **Trigger:** C5 (deploy step). **Fix:** upload the native bundle's maps under the native release name, and dSYMs with `sentry-cli`. **Status:** OPEN (planned, C5).
35. **`sentryTestEvent.ts` uses `localStorage` directly (AH-121 C3, 2026-11-14).** Allow-listed in `use-theme-is-sot.spec.ts` for its once-per-install marker (WebView storage is cleared on uninstall, which is what a fresh-install test needs). Test builds only, absent from a normal build (pinned by `sentry-test-event-absent.spec.ts`). **Trigger:** none; remove the entry if the test-event path is ever deleted. **Status:** OPEN, low.
36. **Native SDK options come from a patch of a third-party plugin (AH-121 C3, 2026-11-14).** `@sentry/capacitor` 4.5.0 cannot pass the native options that switch off network breadcrumbs, auto breadcrumbs, session tracking and metrics, so `patches/@sentry__capacitor@4.5.0.patch` sets them in the plugin's Swift. **Risk:** an upgrade needs the patch re-made; the Android plugin is not patched (row 33); the `Metrics` and `SessionReplay` integrations still install but are inert (replay rates 0, no metrics API calls), by source reading. **Check on every plugin or SDK upgrade:** export one native crash and compare `sdk.integrations` and the breadcrumb categories to the baseline in `docs/runbooks/native-sentry.md`. **Baseline read 2026-11-14 (`5878a46c...`): `SessionReplay`, `Crash`; breadcrumbs JS-origin only.** **Status:** OPEN (standing check on every upgrade).

## Sentry is the external error sink the 14-day log entry named as its trigger (AH-121 C4, 2026-11-15)

Appended, not edited: the entry "Daily application logs may keep an erased person's email for up to 14 days (OPEN, disclosed)" (opened 2026-10-21) names **"adding any external log, error or analytics sink"** as its trigger to escalate. **AH-121 is that trigger.** That entry still reads "No CloudWatch, no Sentry"; it was true when written and is not true from the first real Sentry DSN.

- **The new sink:** Sentry (EU region), errors only, from the API, both web SPAs and the phone app. It is not a log sink: `Log::error` lines stay local; events are exceptions and unhandled errors.
- **Mitigation:** the scrubber on every surface (emails, tokens, query strings and fragments redacted; request bodies, cookies and headers dropped; `QueryException` sends class and SQLSTATE only; the erasure namespace sends class and frames, no message; the user block holds the ulid only), with break-reverted tests, and the raw-JSON checks of the trial events (`sentry-plan.md` D2, D7, D8). The scrubber over-redacts on purpose (`sentry-plan.md`, "Not verified", C1).
- **Retention:** 30 days on the free plan per Sentry's pricing page (reported); **the org setting was not read.** Longer than both the 14-day log residue and the 7-day snapshot window; the erased-user case is argued in `account-erasure.md` §7 (engineering view, not legal advice).
- **Still open:** the retention figure read from the org; a native crash on another device or OS could carry a time zone (none in the two exports searched; the device's language and region setting is present and declared); production has sent nothing yet.
- **Trigger to escalate:** any finding of a person's email, name or token in a real event (delete the issue, note it in the incident log, fix the scrubber), or a retention change.
- **Owner:** platform / Pedram. **Status:** OPEN (disclosed). Opened 2026-11-15.

The rows from `sentry-plan.md` B5 that belonged to this commit, appended here as well:

37. **`/up` is a weak health signal (AH-121, 2026-11-15).** The uptime monitors on `/up` prove nginx, php-fpm and the framework; they do not read the database, Redis, the queue, the scheduler or the erasure worker, and `/health` is not monitored. **Trigger:** before any SLA language, or the first undetected worker or scheduler outage. **Status:** OPEN.
38. **Sentry Crons deferred to its own AH (AH-121, ruling Q11).** A worker or scheduler that is not running reports nothing, and a stuck `failed_jobs` count is invisible. `->sentryMonitor()` on the scheduler and liveness for `laravel-queue` and `laravel-erasure` are the fix. **Trigger:** the first silent worker or scheduler outage, or a decision to rely on Sentry for worker liveness. **Status:** OPEN.
39. **The deploy runbook's tree-hash proof failed on the first real deploy and is unexplained (AH-121, 2026-11-15).** The box's `git rev-parse HEAD:apps/api` was `bd78dc6816c1d5c8766c7b08b7712a3c06dc1efa`; GitHub's tree at the deployed tip is `48eab25ab42d0b9dd4c44ae5394b01044c4ba6bb`. No commit among the last 400 on GitHub has the box's tree. The colleague says the mirror explains it, which would explain commit SHAs, not tree hashes. Cause: not read; a file list from the box is requested. Until read, the proof has never been confirmed on any deploy, and the API release was set to the mirror's commit SHA instead of the tree-hash name. Trigger: before the next deploy that relies on the proof. Resolve by: diffing the box's `apps/api` file list against GitHub's.

40. **No virus scan or content check on uploads; brand client files accept 100 MB and ZIP (PL-1.1, 2026-11-17, ruling Q5).** Every upload surface stores what the extension and declared type allow, with no scan and no magic-byte check. PL-1.1 adds Client files on a brand (`brand_files`): agency admin and manager upload, 100 MB limit, ZIP allowed, downloads forced to attachment. That is accepted while only agency staff upload. Trigger: **MUST be solved before PL-4**, when clients upload files themselves. Resolve by: a scan step (or a quarantine state) between upload complete and first download, plus a content-type check, for every upload surface.

- **Owner:** platform / Pedram. **Status:** OPEN (disclosed). Opened 2026-11-17.

41. **A NORMAL campaign can be set Active or listed on the jobs board with budget 0, and nothing refuses it (PL-1.2, 2026-11-18, correction C2).** `budget_minor_units` is `min:0` on create and update; `status` is a free field with no publish action; the listing floor does not include budget. PL-1.2 adds a guard (`campaign.wave_budget_required`) for **for-a-wave campaigns only**, so normal campaigns are unchanged (P7). **Not fixed in this chunk.** Fixing it for normal campaigns changes existing behaviour and needs a ruling. **Owner:** platform / Pedram. **Status:** OPEN. Opened 2026-11-18.

42. **`ErasureClaimGuardTest` reads every file under `app/` into memory, so a Pest run of several folders needs more than PHP's default 128M (found in PL-1.3, 2026-11-19).** The "helper function declared twice" reading was wrong: the fatal is `Allowed memory size of 134217728 bytes exhausted` at `tests/Feature/Modules/Erasure/ErasureClaimGuardTest.php:28` (the `file_get_contents` loop in its source-collecting helper, added in AH-104c on 2026-10-22; not PL-1 code). One folder fits; Waves, Audit, Erasure, Tenancy and Brands together do not. `composer test` already passes `-d memory_limit=512M`, and a bare `vendor/bin/pest` does not. Five folders in one run pass with `php -d memory_limit=1G` (653 passed, 4 skipped). Searched for a duplicated function name across `tests/`: not the cause. **Trigger:** the next change to that test, or a CI job that runs bare `vendor/bin/pest`. **Fix:** read the files lazily (one at a time inside the loop that checks them). **Owner:** platform. **Status:** OPEN. Opened 2026-11-19.

43. **`tests/unit/native/appIconAssets.spec.ts` fails on this Mac and passes on CI (found at the PL-1 close-out, 2026-11-19).** Two tests fail locally: "committed sources > are reproduced pixel-for-pixel by the committed script" (`splash.png differs from a fresh build`) and "committed sources > is deterministic: the placement function reproduces the committed iOS splash". **Proved to be the machine, not the branch:** the same two fail on `origin/main` at `09169b5a` in a temporary worktree outside the repo (18 of 20 pass). Environment: Apple M5 Pro, `arm64` (darwin), Node v22.23.4, `sharp` 0.32.6 (libvips 8.14.5, the version pinned in `apps/main/package.json`). Passes on CI: run `44421848960` (the `pl` tip `acaa929c`, Frontend job success) and run `43989103093` (`main` at `09169b5a`). The spec compares raw pixels of a fresh render with the committed PNG, so a different libvips build or CPU path moves bytes. No image was regenerated or committed. **Trigger:** a change to the app icon or splash assets, or a sharp upgrade. **Fix:** compare with a small tolerance, or pin the render environment. **Owner:** platform. **Status:** OPEN. Opened 2026-11-19. **Seen again at the PL-3.3 close-out (2026-11-29):** the same 2 local failures (5,754 passed, 2 failed in the full `apps/main` Vitest run); unchanged and unrelated to PL-3.3.

44. **The agency pages have no breadcrumb (found in PL-2.1, 2026-11-19).** The PL-2.1 Figma frames draw "Brands › Bolt Food › Wave 7 › Strategy & Scripts", but `AgencyPageHeader` has no breadcrumb slot and no agency page has one. PL-2.1 shows the back button with the brand and wave in the subtitle instead (Pedram, Q12). **Not fixed in this chunk.** A breadcrumb for the agency pages is its own job: it touches the pinned `modules/agency` files and needs a design for every page. **Owner:** platform / Pedram. **Status:** OPEN. Opened 2026-11-19.

45. **The messaging matrix's own colours live in `apps/main/src/modules/strategy/matrixColors.css`, not in `@catalyst/design-tokens` (found in PL-2.2, 2026-11-20).** Everything that can be derived from the agency theme variables (`color-mix` of the brand green and blue, the theme's `text-tertiary`, the brand amber in the light theme) is derived. Two literals are left because no token fits: the dark-theme message-line yellow `#f2d35b` (the frame's colour; the brand set has no yellow) and the shadow ink `0 0 0` (no black token). **Not fixed in this chunk:** the move is its own job (a yellow and a black in the token package, then the file shrinks to nothing) and touches the content-pinned agency theme. **Owner:** platform

46. **Concept links have no automatic titles (PL-2.3, 2026-11-21, ruling Q7/C4).** The person pastes a URL and types its title; the server never fetches the URL. Automatic titles need a fetcher that makes a server request to a user-supplied URL, so it needs a locked-down one: scheme and port allow-list, DNS resolved once and pinned, private, loopback and link-local ranges refused, redirects re-checked, small size and time limits, no cookies. **Not built.** **Trigger:** a request for automatic titles. **Owner:** platform. **Status:** OPEN. Opened 2026-11-21.

47. **No sweep of unreferenced concept objects (PL-2.3, 2026-11-21).** Abandoned uploads leave a `pending` row that a scheduled sweeper clears, but an object with no row at all (a crash between an object write and its row) can only be found by listing the bucket. The duplicate and thumbnail flows write a row first, so none is expected. **Trigger:** a measured orphan volume or a storage-cost review. **Fix:** a periodic bucket-listing reconcile under `.../concepts/`. **Owner:** platform. **Status:** OPEN. Opened 2026-11-21.

48. **Client contact names and feedback recorded by the agency need a privacy sentence, and PL-4 must link them to a real client user (PL-2.3, ruling Q10, 2026-11-21).** `wave_concept_decisions.client_name`, `note` and `comment` hold a real third party's name and feedback typed by agency staff. The Erasure registry marks the table `NotApplicable` with those columns classified (no creator or user is the subject; they leave with the concept). **Open:** (a) the privacy documents need a sentence on client contact names and feedback recorded by the agency (for Jordan); (b) PL-4 must decide how a decision recorded by name links to a real client user, and what erasure of a client contact does to these rows. **Added 2026-11-24 (PL-3.2 ruling):** the eight script tables (`wave_scripts`, `wave_script_hooks`, `wave_script_hook_texts`, `wave_script_lines`, `wave_script_line_texts`, `wave_script_broll`, `wave_script_images`, `wave_market_script_languages`) are the same class: free text typed by agency staff (angle, hook and line text, overlays, descriptions, file names) that may name a person (a creator or a client contact), is **not scanned**, is kept when a creator is erased, and is classified `N/A` in the Erasure registry. **Privacy sentence for Jordan:** _scripts written by the agency, including their text and reference images, belong to the agency; they are kept when a creator asks to be erased, the creator's own profile data is anonymised, and the text is not searched for the creator's name._ **Owner:** Pedram / Jordan (a), PL-4 (b). **Status:** OPEN. Opened 2026-11-21.

49. **Brand client files are below the standard concept images now meet (PL-2.3, ruling Q12, 2026-11-21).** Brand files take the MIME from the extension the server chose from the client's declared type, look at no bytes, and hand out presigned download URLs. Concept images read the stored object's MIME and size, check the header bytes and serve through the authenticated API. **Fix:** bring `BrandFileUploadService` to the same standard (stored-object MIME and size, header check, API-served downloads). Related: row 40 (no virus scan), still open and still before PL-4. **Owner:** platform. **Status:** OPEN. Opened 2026-11-21.

50. **No shared server-side country list (PL-2.4, ruling Q8, 2026-11-21).** Country codes are validated as two capital letters (`size:2`, `/^[A-Z]{2}$/`) in the wave markets request and in the creator profile (`UpdateProfileRequest`), so `ZZ` or `XX` is accepted; the only list of real countries is the client's `COUNTRY_OPTIONS` (`packages/api-client/src/countries.ts`, English only). Nothing depends on the value yet (a market's countries are a label). **Trigger:** PL-3 matches a creator's `country_code` against a market's countries and derives script languages from them. **Read 2026-11-24 (PL-3.2 G2): no country-to-language mapping exists anywhere; PL-3.2b derives a script's language from the creator's languages and the market's list, not from a country.** **Fix:** one ISO 3166-1 alpha-2 list on the server (config or enum), used by both requests and shared with the client. **Owner:** platform. **Status:** OPEN. Opened 2026-11-21.

51. **The New wave dialog uses the platform's outlined fields, not the label-above style of frame 13:4000 (PL-2.4, ruling 2026-11-22).** The frame has a 12/500 label above a box of about 39 px; the app's text fields, dates and selects are Vuetify outlined with a floating label at 48 px, in every form. Pedram ruled that the platform style is kept and that the one dialog is not made different from the rest. **Fix:** when Jordan's style guide arrives, decide the field style once, in the agency theme tokens (`agency.css`), for every form. **Owner:** design (Jordan) and platform. **Status:** OPEN. Opened 2026-11-22.

52. **`strategy-matrix` "with strategy off the matrix address leaves for the wave" failed once (found 2026-11-22, PL-2.4 A1 gates).** In one full serial Playwright run (25 tests) it failed at 6.2 s with `expect(page).toHaveURL(/brands/<id>/waves/<id>$)` timing out; it passed alone (4.2 s), in the next full run, and in 18 of 18 runs with `--repeat-each=6 --trace=retain-on-failure` on the file. **Read, not fixed, because the cause is not clear.** What the test does: sets `strategy_enabled` false after `beforeEach` set it true, signs in, makes a brand and a wave by API, then `page.goto(.../strategy/matrix)` and waits at most 5 s (the default) for the URL to become the wave page. The redirect is done by `StrategyPage.vue`'s `onMounted`, which reads `features.waves` and `features.strategy` from the signed-in user and calls `router.replace`; there is no un-awaited navigation in the test. Candidates, none proved: (a) the lazy `StrategyPage` chunk compiled for the first time on a cold Vite dev server took longer than 5 s; (b) the flag toggles of `afterEach`/`beforeEach`/the test racing the `/me` read; (c) the machine was busy (the full run took 2.7 min). No failure artifact was kept (the first run did not keep a trace). **Trigger:** it fails again on CI or locally. **Fix then:** run with `--trace=on-first-retry` to see the final URL and the features read; if the URL is the brand page, the waves flag was off (cause b); if it is still the matrix address, give that one assertion a longer timeout. **Owner:** platform. **Status:** OPEN, low. Opened 2026-11-22.
53. **After `strategy_enabled` is turned OFF and ON again, a wave's Brand-page bar and wave list may show hand-set tracker rows until the wave is opened once (PL-2.5, ruled Q6, 2026-11-22).** The six strategy rows are written by the system in the transaction of each strategy change, and brought in line by a catch-up when a wave's tracker or strategy summary is opened with strategy ON. With strategy OFF no strategy service runs and a market edit through the wave dialog writes no tracker row, so after the flag comes back ON the rows are what PL-1 hand-set (or what was last written) until someone opens that wave. The Brand page and the wave list do not run the catch-up (it would be a write per row of a list). **Trigger:** a reviewer or user reports a bar that does not match the steps right after the flag is turned ON, or the toggle becomes a routine action. **Fix then:** run `StrategyTrackerSync::catchUp` for every wave of an agency from the code that turns the flag ON (an artisan command or the feature's activation hook), not from a list read. **Owner:** platform. **Status:** OPEN, low. Opened 2026-11-22.
54. **The invitation gate does not check brand exclusivity (PL-3.1 stage 2, found 2026-11-23, accepted).** `AssignmentInviteGate` (`apps/api/app/Modules/Campaigns/Services/AssignmentInviteGate.php`, the blacklist predicate `isHardBlacklisted` at line 47, and `availabilityConflict` after it) has two axes, blacklist (hard 422) and availability (soft 409); exclusivity is a third axis it does not have. Exclusivity is enforced at apply time (`CreatorJobBoardController.php:268`, `BrandExclusivity::isBlocked`) and in the job fan-out (`BrandExclusivity.php:136`, `excludeBlockedCreators`). So an agency can invite a creator who is exclusive to another brand, and the invitation stands. **Intended?** The code does not say so: the gate's docblock lists only the two axes, and no comment or test names the omission as a decision. It is **not shown to be intended**. The PL-3.1 picker applies the exclusivity check itself (`excludeBlockedCreators`), so a blocked creator never reaches a wave from the picker; the board still lists every applicant and invitee. **Trigger:** a product ruling on whether an invitation to an exclusive-elsewhere creator should be refused, or a report of one. **Fix then:** add the exclusivity predicate to the gate (one more refusal code, 422) and a test per call site of the gate. **Owner:** platform. **Status:** OPEN, low. Opened 2026-11-24.

55. **Pest memory grows with the number of tests in one process, and the Creators folder alone peaks near the old limit (PL-3.2a, 2026-11-24).** Peak RSS by folder, measured: Scripts about 119 MB, Strategy about 215 MB, Creators about 566 MB. The CI job and composer's `test` script now run with a 1G memory limit (raised from the default); a full run in one process is still not something to assume. **Cost we accept:** the limit is a number someone must remember, and a new heavy folder can cross it without a clear message (PHP says "Allowed memory size exhausted" in the middle of a test). **Trigger:** any memory error in CI, or the Creators folder passing about 800 MB. **Resolve by:** the end of PL-3 (split Creators by file in CI, or find what the Pest process keeps between tests).

56. **Every script write takes the wave's row lock (PL-3.2a, 2026-11-24).** All script, hook and brief writes run in a transaction on the row-locked wave, so two people saving different hooks of one wave wait for each other. Measured on a seeded wave of 36 slots, 108 scripts and 648 hooks: median about 8.4 ms, maximum 17.1 ms, 14 queries per save. **Caveat:** one writer, a local machine, commit time excluded; many editors on one wave were not measured. **Cost we accept:** a lock held for about ten milliseconds per save, with autosave every 1.5 s per block. **Trigger:** a wave with more than five people editing at once, or a p95 save above 100 ms in production. **Resolve by:** PL-3.3 (lock the script row instead of the wave for hook edits, keeping the wave lock for structure changes).

57. **The side menu opens over the page at phone width on every agency page (found on the PL-3.2a walk, 2026-11-25).** At 390 px the agency navigation drawer is open on arrival and covers the page until it is closed with the menu button. It is the old behaviour of the agency layout, not something PL-3 added or changed (the PL-3.2a specs close it first). Not fixed here; the fix belongs to the layout, with its own check on every agency page. **Seen again at the PL-3.3 close-out (2026-11-29):** at 390 px on the Scripts page and the wave page the drawer was open on first load and had to be closed by hand to read the page. Old; not touched by PL-3.3.

58. **Autosave and archive specs: three one-off failures, watched (PL-3.2a, 2026-11-25).** (a) One sign-in timeout in a keep-mine reproduction run; never reproduced, cause unknown. (b) A "Saved" wait that failed because my test text was over the overlay limit (test data, fixed). (c) In one serial run of `pl32-scripts` the archive test failed on a `toBeVisible` wait; two reruns of the spec passed 12 of 12 and the failure screenshot was overwritten, so there is no trace. If any of (a) or (c) recurs, keep the trace (`--trace on`) and look at the sign-in redirect and at the archive dialog closing before the scripts-none state shows.

59. **The creator walk baseline (146 targets): the 638 differences of 2026-11-25 did not reproduce (PL-3.2b close-out, 2026-11-27; CLOSED as "no code cause").** Run alone, unsandboxed, on this machine (macOS 27.2.1, Chromium 147.0.7727.15), the creator walk compares **146 of 146 identical** to the committed baseline on `main` `09169b5a`, on `01084935` and on the pl tip (each with the same 32 mock-API 503 page errors the baseline itself records). So the 638 and 32 of PL-3.2a were not a code difference: the runs of that day had no clean environment (the README of the baseline says to run unsandboxed with the browser path unset; a sandboxed run is the likely cause, not proven). **Rule kept:** a walk number counts only from a run made alone and unsandboxed; say so next to it.

60. **Permanent delete of a script removes stored objects before rows, inside the transaction; a later failure rolls back rows whose objects are already gone (PL-3.2b, 2026-11-26, not fixed in this chunk).** `ScriptImageService` deletes the image objects (and thumbnails) first and throws if a deletion is not confirmed, so a failure there rolls everything back with nothing lost. But if a step after the object deletion fails (for example the row delete or the audit write), the transaction rolls the rows back while the objects stay deleted: the rows then point at missing files (the web shows the placeholder, the download answers 404). Chosen over the opposite order because an orphan row with a missing file is visible and repairable, while an orphan object with no row is invisible. Fix when needed: move object deletion to an after-commit step with a retry list.

61. **A script image upload that completes after its script was deleted can leave an orphan object (PL-3.2b, 2026-11-26).** The sweeper (`strategy:sweep-pending-script-images`) only looks at pending rows; if the script, and so the pending row, is already gone when the browser's direct upload finishes, nothing refers to the object and nothing sweeps it. Same storage prefix as the other script images, so a prefix scan could find them. Not fixed in this chunk; bounded by the 300 MB per script limit at reservation and by who can delete scripts.

62. **The agency walk baseline (126 targets): the 12 differences of 2026-11-26 are intermittent, not code (PL-3.2b close-out, 2026-11-27; CLOSED as "not reproduced").** The 12 were the agency auth targets at desktop width, `styleHash` only. On 2026-11-27, run alone and unsandboxed, the agency walk compares **126 of 126 identical** to the committed baseline on `main` `09169b5a`, `01084935` (the PL-3.2a close), `a855c728` (the tip that showed the 12 the day before) and the pl tip (twice). The same code gave 12 differences one day and none the next, so the cause is the run, not the tree; the family is the known font-metric race on the auth screens (row 24), but which of the two sources it was on that day is not proven. Not re-recorded: the committed baseline matches, so there is nothing to re-record. **A trap found on the way:** a comparison from a `git worktree` is wrong unless its `node_modules` are copied (not linked): the workspace packages then resolve to the main checkout and the run shows 175 differences that are not real (Vite also refuses the icon font outside its allow list). If the 12 appear again, run again alone before calling it anything.

63. **At about 1100 px the three columns of the Scripts page leave the editor about 170 px wide (old behaviour, found at the PL-3.2b walk, 2026-11-27).** The rail, the editor and the Notes column share the width; at 1100 the editor's title wraps one word per line and the cards are cramped. At 1600 and at 390 the page is fine. Not touched in PL-3.2b. Fix: let the Notes column drop below the editor (or become the sheet it is on phones) under about 1280 px; the rail can stay a row under 1100.

64. **At 390 px the Replace dialog's question line is cut off (old behaviour, found at the PL-3.2b walk, 2026-11-27).** "This slot has scripts (3). What happens to them?" is one line inside a Vuetify radio group label and is clipped on the right. A `white-space: normal` on `.v-label` did not change it (tried once and reverted), so the clip comes from the group's own layout. Fix: put the question in a normal paragraph above the radio group and give the group an `aria-labelledby`.

65. **Script image upload has no automatic browser test (PL-3.2b, 2026-11-27).** The E2E run uses the `local` disk driver, whose pre-signed upload URL has no PUT route, so a spec cannot complete the browser's direct upload; the upload was checked by hand on the MinIO walk stack (the two-step reserve and complete is covered by Pest with a fake disk, and the web side by Vitest). **What it would take:** the smallest is a test-helpers PUT route (`/_test/uploads/{key}`, behind the same token gate and local-only like the other `/_test` helpers) that the local driver's `temporaryUploadUrl` points at in the E2E run, writing to the `media` disk: about a day, no new service in CI. The alternative is a MinIO service container in the CI job with the `media` disk set to `s3` for that job: no app code, but a new CI service and bucket setup, and a slower job. Either way the same spec can then drop a PNG into a line, see it ready, remove it, and hit the 10-image and 300 MB refusals with real files.

66. **Drag reorder is untested at 390 px (PL-3.2b, 2026-11-27).** The Playwright drag test runs at desktop width; at 390 the grip is used by touch, which Playwright's mouse drag does not model. Reordering at 390 is covered by the menu items and the keyboard (arrows on the grip), both tested at both widths, but a real touch drag is not tested. Fix when needed: a touch-emulated drag spec (pointer events with `hasTouch`), or accept the menu as the phone path and say so in the design.

67. **Reading the tracker writes the wave (found at the PL-3.2b close-out, 2026-11-27).** `GET .../waves/{wave}/tracker` moves the wave's `updated_at` (observed with a probe test: the value was unchanged after the detail read and moved at the tracker read); a GET with a write. Which statement in the tracker code does it was not read. It made `StrategyFlagGatesTest` K1 flaky (1 run in 4 on Postgres when the clock ticked between two reads of the detail): the test now freezes the clock, which is a test fix, not a product one. Risk: not assessed beyond the above; it is a write on a read path and a replica or a read-only user would trip over it. Fix: find the write and move it out of the read. **CLOSED 2026-11-28 (PL-3.3 S0, ruling 7).** The writes were the first-open provisioning of the 24 steps (it set `waves.steps_provisioned_at`, which moved `updated_at`) and the strategy catch-up on the tracker/strategy GETs. Both are gone from reads: the read returns `sync.needed`; `POST .../tracker/sync` does the correction, writes only when something changes and never moves `updated_at`. `GetsNeverWriteTest` counts the write statements of every GET under the waves routes (unprovisioned and out-of-line waves) and fails on a route it cannot fill. The web pages call the sync when the read asks for it (`syncNeeded`). **Status:** CLOSED.

68. **At 390 px on the campaign board the Invite button overlaps the title (old, noted at the PL-3.3 close-out, 2026-11-29).** Reported by Pedram at the walk; the cause was not investigated in PL-3.3. Not touched by PL-3.3 (the board's "n of m approved" line is inside the cards). **Trigger:** any change to the board header or a phone walk of the board. **Fix:** find the cause and let the header row wrap at phone width. **Owner:** web. **Status:** OPEN. Opened 2026-11-29.

69. **The dialog skin differs from the frames, app-wide (PL-3.3 difference table, 2026-11-28).** Frame 13:4000 has radius 14 and background `#151516`; every dialog in the app uses the shared skin (radius 10, `#232326`). The new PL-3.3 dialogs (send, decision, versions, Start from) use the shared skin on purpose, so they match the rest of the product, not the frame. **Trigger:** a design pass on dialogs. **Fix:** change the shared dialog skin once, then re-record the walk baselines. **Owner:** design and web. **Status:** OPEN. Opened 2026-11-28.

70. **The script head does not show who edited last (PL-3.3 difference table).** The frame (13:3359) reads "Last edited by Jess · 20 min ago · v4"; the built head reads "Last edited <date> · v2" because the script head shows no editor name. **Trigger:** the editor name is wanted in the head. **Fix:** store the last editor on the script (additive column) and show it. **Owner:** API and web. **Status:** OPEN. Opened 2026-11-28.

71. **Picture-copy progress is counts only, and there is one Retry for all failed pictures (PL-3.3, 2026-11-28).** "Copied from <wave>" shows how many pictures are done and failed; it does not say which, and Retry re-queues every failed picture together. **Trigger:** a copy of a large wave with a few bad source pictures. **Fix:** list the failed pictures and retry one. **Owner:** API and web. **Status:** OPEN. Opened 2026-11-28.

72. **A frozen version stores no estimate (PL-3.3 fix prompt, 2026-11-29).** The amber "longer than the N seconds chosen" mark is drawn in the live Brief only: the version snapshot keeps the brief (duration) and the texts but not the estimate, so a frozen version's brief shows no estimate at all. **Trigger:** the estimate is wanted in a frozen version. **Fix:** compute it from the snapshot's texts at read time (no stored column needed) or store it in the snapshot. **Owner:** API and web. **Status:** OPEN. Opened 2026-11-29.

73. **Existing notification strings carry English in ten locales (found at the PL-3 close-out, 2026-11-29; not caused by PL).** In `bg`, `el`, `et`, `fi`, `ga`, `hu`, `lt`, `lv`, `mt` and `ro`, 400 notification strings (40 keys) are either the English sentence unchanged or an English sentence with one word swapped for the local word ("Mokėjimas was released.", lt, `app.messaging.system.assignment.payment_released`; "Couldn't save your notification settings. Моля try again.", bg, `notifications.preferences.saveError`). They are the whole of `notifications.json` for the per-type body templates, the preference labels and the centre texts, and the `app.messaging.system.*` thread lines. The backend lang files (`push.php`, `campaigns.php`, `messages.php`, `invitations.php`, `creators.php`) were searched the same way and hold no English. Every file and key is listed in `docs/reviews/pl-3-mixed-language-notification-strings.md`. About 2,000 more such strings sit in the rest of `app.json` (not notification text, not listed). **Trigger:** PL-6 sends creators a "not selected" and a "you are confirmed" notice in their own language; a creator in these ten locales would read English. **Fix:** real translations for the 40 keys, read by native speakers, before PL-6 ships; then decide about the rest of `app.json`. **Owner:** web (i18n). **Status:** OPEN. Opened 2026-11-29.

74. **No row lock on campaign assignment transitions, so a simultaneous creator accept can overwrite an agency action (found in the PL-3.4 inventory, 2026-11-29; old behaviour).** `CampaignAssignmentStateMachine` checks the source status in memory (`assertSource`) and `commit()` saves without a lock or compare-and-set; the creator's accept and decline endpoints take no lock either. If an agency action (cancel, and in PL-6 "not selected") and a creator's accept land in the same instant, the later `save()` can set the status back. Today the only agency-side writer of `cancel()` is creator erasure, so the window is theoretical; PL-6 adds an agency-side writer. **Trigger:** PL-6 builds "not selected". **Fix:** lock the assignment row `FOR UPDATE` and re-read the status inside `commit()` (or a guarded `UPDATE ... WHERE status = :from`); this changes every production transition, so it needs its own tests and a query-count check. **Owner:** API. **Status:** OPEN. Opened 2026-11-29.

75. **With waves ON and strategy OFF, the wave board is not identical to the PL-2 close (found at the PL-3 close-out, 2026-11-29).** Real browser, 1440 wide, same data, PL-2 close `4b0f0bad` against the pl tip: the wave board has **24 more comment nodes** (one per tracker row: "PL-3.3: a strategy row somebody set by hand ..." in `WaveStepsPanel.vue` line 322, an HTML comment inside the template; the same kind of leftover PL-2.5 removed with a `v-for` over 0 or 1) and the campaign link line has **two changed class names** (`wave-campaign`, `wave-campaign__locked`, from PL-3.3 fix 3, stack the link and its locked line). Vue drops template comments in a production build by default, so the comment nodes are a dev-server finding (the walks and this compare run on the dev server; a production build was not checked); the class names are in the build either way. The brand page, the campaign page and, with strategy ON, USPs, personas, matrix and concepts are identical; with strategy ON the board shows the same two differences. With every flag OFF the agency (126) and creator (146) walks are identical. **Trigger:** turning `waves_enabled` on without `strategy_enabled`. **Fix:** take the comment out of the template (use a script or JS comment) or render the line with a `v-for` over 0 or 1 and decide whether the new link-line layout is accepted for the waves-only state. **Owner:** web. **Status:** OPEN. Opened 2026-11-29. **Update 2026-11-30 (PL-4.1 S0a, `a6f24fc5`):** the partial flag states are now pinned by tests; **Status: CLOSED 2026-11-30**, CI run `46280550513` (tip `870a68cc`) green, all four jobs.

76. **No test shows that the three PL-3 erasure selections do nothing for a creator who is in no wave (found at the PL-3 close-out, 2026-11-29).** `wave_creator_decisions.free_text`, `wave_script_decisions.free_text` and `wave_strategy_notes.script_body` (`Erasure/Selection/Selections.php`, steps in `Erasure/Execution/Steps.php`) run in every creator erasure. `WaveScriptDecisionErasureTest` proves they scrub for a creator in a wave; for a normal creator they select zero rows (each is a subquery on a creator-keyed PL table), and the 30 existing Erasure test files pass on Postgres in CI (run `46231403118`), but no test asserts "zero rows touched, no write". **Trigger:** a change to those selections. **Fix:** one test: erase a creator with no wave rows, assert the three selections count zero and no PL table is written. **Owner:** API. **Status:** OPEN. Opened 2026-11-29. **Update 2026-11-30 (PL-4.1 S0b, `a6f24fc5`):** the no-wave erasure test exists (second break-revert skipped, see `pl-4-1-break-reverts.md`); **Status: CLOSED 2026-11-30**, CI run `46280550513` (tip `870a68cc`) green, all four jobs.

77. **The E2E test `pl32-scripts.spec.ts:221` (two tabs, "Keep mine") runs out of its 15-second budget on a slow CI runner (found at the PL-3 close-out, 2026-11-29; cause read from the CI log on 2026-11-29, PL-4.1 inventory).** CI run `46261529388`, attempt 1, job `141348737558` (E2E main): the test failed in all three tries (the first and two retries) and the log says `Test timeout of 15000ms exceeded` each time. The line it names (`:251`, the value check after `page.reload()`) is only where the budget ran out; the 5-second `expect` was cut short by the test timeout, "element(s) not found" most likely means the reloaded page had not drawn the editor yet (an inference; the trace was not read). Attempt 2 of the same run passed with no code change. It is the only failure of 138 in that job. **Why it is sensitive:** `test.setTimeout(15_000)` at `:22` covers the whole test, and this test does the most work under it: a UI sign-in, about ten API calls to build agency, brand, wave, persona, campaign, creator and script, two page loads of the Scripts step, two waits for the 1.5 s autosave debounce (`useBlockAutosave.ts`, default `debounceMs` 1500, never overridden by the app), the conflict, "Keep mine" and a full reload. The sibling tests with more steps set 45 or 60 seconds (`:319`, `:355`, `:411`). **Not read:** where inside the 15 seconds the time went (the 32 MB report artifact of attempt 1, with its `trace.zip` files, exists and was not opened). **Fix (planned in `pl-4-1-plan.md`, first items of Stage 1):** read the trace first; then cut work, not raise the limit: sign in through the API instead of the form, replace the final `page.reload()` by an API read of the stored text, wait on the save and conflict responses instead of status text, and give the test a way to run the autosave with no debounce. **Owner:** web. **Status:** OPEN. Opened 2026-11-29. **Update 2026-11-30 (PL-4.1 S0c, `fed1b67b`):** the spec now waits on responses and reads by API; the spec passed locally (serial, throwaway `pl41_e2e`: 25 of 25 in the four touched specs, `:221` and `:414` included) and in CI run `46280550513`, job `141408953194` (E2E main: 147 passed, no retry used). **Status: CLOSED 2026-11-30.** Not read: the old trace of the first failure; whether the fix alone or the faster runner made it pass is not proven by one green run (watch the next runs). **Status (PL-4.1 stage 2, 2026-11-29): still OPEN.** It passed 3 of 3 times on a local `pl41_e2e` run (7.3 s each) and failed when the "Keep mine" adoption of the other revision was taken out (`useBlockAutosave.ts`, restored); a green CI run is not cited yet, so the row is not closed. **Update 2026-11-29 (PL-4.1 close-out): CLOSED.** CI run `46312297143` (tip `66b2b62f`, first attempt) passed the E2E main job (23 min 43 s) with this test in it; as the earlier note says, one green run does not prove the cause, so watch the next runs. **Update 2026-12-10 (PL-8 Session B): REOPENED, a sibling test failed the same way.** CI run `48533003335` (tip `c64b2742`), attempt 1, job `149110031426` (E2E main): `pl32-scripts.spec.ts:262` "two tabs on different hooks: both are kept" failed on its try and its retry with `Test timeout of 15000ms exceeded`; after `page.reload()` the hook field was not found yet. 149 passed, 7 did not run, and the PL-7.1, PL-7.2 and PL-7.3 steps were skipped behind it. No PL-8 commit touches the script page, the spec or its settings. Attempt 2 (that job alone, no code change), job `149213212409`: 157 passed, none flaky, every PL-7 step passed. Not read: the trace. **Recommendation:** apply the 2026-11-30 treatment (responses and API reads instead of the reload) to `:262` and look for the same `page.reload()` under the 15-second budget elsewhere in the file. **Status: OPEN.**

78. **A person who knows a brand's portal link and a client's email can use up that address's daily sign-in codes (accepted at PL-4.1, ruling R3, 2026-11-29).** The sign-in page sends a code to a listed address on request, limited to 3 per 10 minutes and 10 a day per address (and per-IP limits). Someone with the link and the address can cause up to 10 code emails a day to that client and use up the day's codes, and a new code voids the previous one. A remembered browser (30 days) is unaffected. Not fixed. **Fix if it is ever seen:** a human check on the sign-in page (before a code is sent). **Timing (added 2026-12-03, read from the code, not measured):** the row above is about limits only. The answer to a code request is the same 202 for a listed and an unlisted address, and every answer waits at least `portal.code.min_response_ms` (300) plus 0 to 40 ms of jitter. But for a listed address the request does more work before answering: a transaction (void the old code, write the new one) and then the code mail, sent in the same request after commit and never queued (`SendClientCode`). An unlisted address returns before any of that. The floor hides the difference only while that work takes less than about 300 ms; a slow mail transport would make a listed request measurably slower than an unlisted one, and that would tell a person with the link whether an address is listed. `PortalSignInTest` pins the floor (at least 150 ms for both) and `pl-4-1-plan.md` pins equal query counts; no test measures an upper bound or compares the two times, and `pl-4-1-plan.md` line 153 ("a queued job does it") does not match the built code. **Fix if it is ever seen:** queue the mail (the plan's design), or pad to a time above the slowest mail send. Status: OPEN, nothing observed, not measured.

79. **The agency app does not fit a phone: the 280 px menu stays beside the page and the Brand page is wider than the screen (seen in the PL-4.1 real-browser pass, 2026-11-29).** At 390 px wide the Brand page scrolls sideways by 125 px even with the portal flag off (measured on `pl41_e2e` with only `portal_enabled` off), because the agency shell keeps its menu open next to the page on first load and the two-column Brand page does not stack in the room left. The same thing was noted for the scripts screens at PL-3.3. The new "Client access" card itself fits (nothing in it leaves its own box once the menu is closed; `pl41-client-access.spec.ts` pins that), so nothing was changed in the shell. Fix when the agency app gets a phone pass: close the menu on a narrow first load and let the Brand page columns stack.

80. **The walk harness had a capture wait that could race a slow page (PL-4.1 C1, 2026-11-29; CLOSED).** A fixed settle wait could capture a page mid-draw (one kept run showed two DOM-length differences, e.g. roster-detail 41995 against 41713). `walk.mjs` now waits until DOM length, element count and skeleton count are equal on 5 polls (cap 20 s). Agency 126 and creator 146 are identical to the committed baselines on `main` and on `pl`, also with four walks at once. The earlier 12 and 68 differences were never reproduced, so rows 59 and 62 stay closed as "not reproduced"; the harness change is a measured mechanism, not a proven cause. See `docs/reviews/ah-115-agency-baseline/README.md`.

81. **Two copies of the Catalyst logo (PL-4.1, 2026-11-29).** `packages/ui/assets/brand/catalyst-logo.svg` is a byte copy of `apps/main`'s logo (pinned equal by `apps/portal/tests/unit/look.spec.ts`). `apps/main` still reads its own file, because its auth layout is shape-pinned. **Fix:** let `apps/main` import the shared file. **Owner:** web. **Status:** OPEN, no visible effect.

82. **Prettier flags `apps/admin/index.html` and `apps/main/index.html` (PL-4.2 Part 0, 2026-11-30; first written as 77, renumbered).** Prettier wants the first line `<!DOCTYPE html>` written as `<!doctype html>` in each. Old files, not touched by PL. Does not block merge.

83. **The Backend CI job ran the whole suite three times in one job, and the E2E jobs waited for it (PL-4.2 Part 0, first written as 78, renumbered; CLOSED by the PL-4.2 close-out CI split: run `46505556399` green, 29 min 31 s against 57 min before).** Now `backend-quick` (Pint, Larastan), `backend` (no-`.env` run and SQLite run) and `backend-pg` run in parallel; the E2E jobs wait for `backend-quick` only.

84. **A concept approval will need a frozen copy of a concept as it was sent (PL-4.2 ruling 5, 2026-11-30).** Today a ticked concept is shown as it currently is. PL-5 input. Does not block merge.

85. **The portal Home was built without reading its Figma frame (PL-4.2 close-out, 2026-11-30; corrected 2026-12-03).** The first text of this row said there was no frame. There is one: **P05 "Portal home", `220:2`**; PL-4.2 did not read it (the inventory read P06 only). Home was built from the portal look and the same strip component as the wave page. The frame's content ("Needs you", the questionnaire line, recent activity, "Your waves" with eight segments, "Your Catalyst team") is in sprint PL-6X (`production-line-sprints.md`). Does not block merge.

86. **Portal images are `no-store`, so every view reads the bucket again (PL-4.2 S5).** Small pictures; revisit if slow. Does not block merge.

87. **PostgreSQL returns JSON object keys sorted, SQLite does not (found by the PL-4.2 close-out `pl42_test` run, 2026-11-30).** The client script builder was fixed to follow the page's language order and is pinned by `WavePortalTest` on both databases. Other code that reads text keyed by language and relies on stored order has not been checked. Does not block merge.

88. **The Figma frames' functional differences F1 to F14 (PL-4.2 close-out; `docs/reviews/pl-4-2-design-differences.md`, section C).** Approvals, comments, the header tabs and the bell belong to PL-5. Does not block merge.

89. **The legacy agency decision routes accept a missing reason (PL-5.1 S5, 2026-12-01).** An absent `reason` is stored as the fixed sentence `ClientActor::LEGACY_REASON` so the current web keeps working. Accepted ONLY until Stage 2 sends a real reason: Stage 2 makes the reason required at the three routes, removes `LEGACY_REASON`, and a test pins both. Does not block merge of Stage 1; it blocks the PL-5.1 close-out. **CLOSED in PL-5.1 Stage 2 Part 0.1 (2026-12-01):** the reason is required at the three routes, `LEGACY_REASON` is gone, a test pins both.

90. **Stale reset wording in the agency concept edit dialog (PL-5.1 Stage 1, 2026-12-01).** The web still shows the "this clears the approval" confirm on editing an approved concept, but the backend no longer resets (ruling 6). The Playwright spec `pl23-concepts` was changed to expect "Approved" after the edit. Stage 2 removes the dialog and shows "changed since approval". Blocks the PL-5.1 close-out, not the Stage 1 merge. **CLOSED in PL-5.1 Stage 2 (2026-12-01):** the dialog is gone, the edit shows "changed since approval", and `pl23-concepts` was rewritten for it.

91. **`apps/main` `appIconAssets` unit test fails locally on macOS (splash.png differs), 2026-12-01.** Not touched by PL-5.1; whether it also fails in CI is recorded in the PL-5.1 review file. One `pl32-scripts` staff test failed once in a serial run (opening the page) and passed alone and on a full re-run; cause not found; watch. **Update 2026-12-02:** the icon test fails on this Mac at `e8ede9c1` too and passes in CI (Frontend job green in every PL-5.1 run), so it is a macOS byte difference; does not block merge. **Measured 2026-12-03 (arm64 Mac, sharp 0.32.6, libvips 8.14.5):** two of 20 tests fail, both on the iOS `splash.png` (the Figma frame resized to the canvas height and flattened). 76,247 of 22,391,472 bytes differ (0.34%), each by 1 to 3 levels of 255 (75,889 by 1, 357 by 2, 1 by 3); every icon and the Android splash, which are drawn from the SVG, are identical. So the committed file is correct for CI's output and not byte-for-byte what this Mac's libvips produces from the same input. **Cause not proven:** the likely one is that libvips' resampling rounds in the last bit differently on this CPU (arm64) than on the CI runner (x64, `ubuntu-24.04`); it was not tried on an x64 machine here. The `pl32-scripts` staff test (script editor not visible within 5 s after `goto`) did not fail again in the close-out full serial run of the main E2E suite (157 passed on `pl51_e2e`); does not block merge, watch.

92. **The walk stack can run on a media disk that cannot take a browser upload (PL-5.1 close-out A5, 2026-12-02).** The script reference picture upload failed on the walk stack because it used `MEDIA_DISK_DRIVER=local` (no browser upload route), not because of file names. `php artisan media:check-store` now says in plain words whether the disk can take a browser upload; from now on I run it before I hand over any walk stack and report its answer (the stack's start script is outside the repo, so nothing runs it automatically), and `PL51_MEDIA=s3` points the pl51 specs at the dev object store; the pl51 A5 test checks both outcomes. Does not block merge: dev tooling only; production uses the bucket (merge checklist item 9).

93. **Browser specs that share one seeded world depend on order (PL-5.1 close-out, 2026-12-02).** The pl51 portal and agency specs share one database; the agency spec records an approval on a concept the portal spec starts from. The config now runs the portal spec first, then the agency spec (project dependency). A spec that writes should pick its own item or restore it. Does not block merge.

94. **The PL-4.2 browser specs (`pl42`) were not updated when PL-5.1 changed the layout (found 2026-12-02 by running the CI suites locally).** Three tests expected one creators list; updated for the two tabs, not weakened. The PL-4.2 mail test reads the newest 50 mails to one address, so it fails on a mail catcher that has collected more than 50 (not in CI, where the catcher is new); clearing the catcher fixed it. Does not block merge.

95. **The older agency specs `pl23`, `pl31`, `pl33` called the decision routes without a reason and expected the reset dialog (found 2026-12-02).** Updated to the PL-5.1 rules (reason required, no reset dialog); the whole main E2E suite passes (157). Closed.

96. **The local Vitest worker cap is now enforced in config, not by memory (2026-12-02).** On 2026-12-02 an uncapped `apps/main` run used about 15 workers and about 58 of 64 GB because only `apps/main` read `VITEST_MAX_WORKERS` and the variable was not set. All seven Vitest configs now take the cap from `vitest.local-cap.ts` (2 workers when `CI` is unset; `CI` set leaves the config exactly as before). Remaining gap: a run started with `CI=true` on a laptop is uncapped; the rule in WORKING-PROCESS.md §4.1 stands. Does not block merge.

97. **Six PL-6.1 checks are not proven by a plant (2026-12-03).** Four repaired checks: the creator NAME and EMAIL checks in `ErasureCancelOpenAssignmentsTest` (the notification keeps no creator text, so there is no honest value to plant without product code), and the erased-creator NAME and EMAIL checks in `apps/portal/playwright/pl51/portal.spec.ts` (not run). Two Part 2 items never planted: the `canAcceptContract` wave gate (no fixture with a sent contract on a wave row) and the creator chat-line key. Does not block merge.

98. **"Invite creators" overlaps the header chips at 390 px (seen in the PL-6.1 walk, 2026-12-03).** On the agency campaign page the button sits over the status chips next to the title. It is in the shared campaign header, not in PL-6.1. Not changed. Does not block merge. **Seen again in PL-6.2 (2026-12-04):** on the Creators, Board, Messages tab and the drawer pages of a wave campaign at 390 px the button still sits over the status chips (screens `f3-drawer-detail-390`, `f4-creators-tab-390`, `f7-campaign-messages-390`). No new row; this is the same header.

99. **The agency navigation drawer opens over the page at 390 px (seen in the PL-6.1 walk, 2026-12-03).** The shell starts with the drawer open at any width, so the page behind it is covered until it is closed. An existing trait of the agency shell, not part of PL-6.1; the PL-6.1 Playwright suite closes it before photographing. Not changed. Does not block merge.

100.  **The not-told fallback to the direct thread covers the board card drawer only (PL-6.1 A4, 2026-12-03).** The campaign Messages roll-up dialog and the full-page assignment thread do not know the creator's ulid, so for a creator the agency accepted but has not told they show the sentence "This creator has not been told they were accepted." with the composer off. Does not block merge.

101.  **An image uploaded just after its script is deleted can leave an orphan object (PL-3.2b caveat, no row until 2026-12-03).** An image upload that lands just after its script was deleted can leave an object in the bucket with no row pointing at it. The sweeper covers pending image rows, not rows already gone (`pl-3-2b-review.md`, caveat). The object is small and unreachable; it costs storage only. **Trigger:** an object-store hygiene review or a measured orphan count. **Fix:** delete the object when the finish step finds its parent gone, or list objects with no row in a periodic sweep. **Owner:** API. **Status:** OPEN, not measured, nothing observed. Does not block merge.

102.  **The CI `walks` job has one green run in its final form, and one run that hung (2026-12-03).** The job compares the Linux baselines in `docs/reviews/walk-linux-baselines/` with a fresh walk. Tip `5a8678f0`: green (run `47043817188`). Tip `aab7c065` (run `47090650572`): **cancelled at the job's 20 minute limit.** The log shows the first warm-up of `/creator/dashboard` failing after its 90 s (a cold Vite dev server: two optimised chunks answered 404, `net::ERR_ABORTED`), and then **nothing for 18 minutes**; the walk never reached a measured target, so no baseline was compared. **Second and third hang (tips `69c82048`, run `47095679951`, and `66a53e26`, run `47101315295`, both cancelled at 20 min; the third had the open and measure deadlines and still went silent, so the stuck call was neither: page open and page close were the unbounded ones left):** the warm-up was finished this time (`/creator/dashboard` failed once, passed on attempt 2, then `/campaigns` and `/sign-in` started), and then the log stopped for 17 minutes. So the silence is in the measured pass, not in the warm-up: the first deadlines could not have fired there. **Fourth run (tip `5a296247`, run `47106832450`) showed the walk is not hung but slow:** it printed progress, each page open took about 15.5 s (the good run of `5a8678f0` took 3.5 min for all 126 agency targets), 20 targets took 5 minutes, and the 20 minute limit cancelled it in the middle of the 96 direct targets. The same runner pool was slow elsewhere (the hermetic backend step took 510 s). The cause of the slowness is **not proven**; the walk now prints which phase of a slow open took the time and what the page was still loading, and the job limit is 100 minutes. **Fifth run (`782c1211`, run `47120888033`): no step over 5 s was logged at all, so the time is not one slow step: every step (page, open, close) takes 4 to 5 s instead of about 0.5 s. The agency set passed its compare (126 targets identical) in 43 minutes; the creator set did not get the time.** The one environmental difference found: the runner image was `20261122.23.1` in the three fast or early runs and `20261129.29.1` in the runs from `47095679951` on (the first hang, `47090650572`, was still on the old image, so it may be a separate problem). Not proven to be the cause. **Earlier hangs:** a browser call with no time limit of its own (`page.evaluate`, a font wait) never returns if the page is reloaded under it; that fits the log, but was not seen. **Change (2026-12-03, `walk.mjs`, harness only):** every open of a route is held to 120 s and every measure to 90 s (the error names the route), opening a page to 30 s, closing a page to 15 s (a close that hangs is given up, the page leaked), closing the browser and server to 20 s, progress lines for every agency warm-up route and every 20th target, and the dev server now scans `tools/walk/index.html` as well as `index.html` (`optimizeDeps.entries`), because the walk page imports things the app page does not and a cold runner found them late and 404'd. Run locally on this Mac with a cold cache (Chromium found in the user cache): shell set and creator set (146 targets, 32 with page errors, the same 32 as the baseline) ran without a 404 or a stall in 2 minutes; the Mac never showed the 404, so this does not prove the CI fix. The next CI run is the proof. **Trigger:** two or three more runs on unchanged files, or the first red run. **Owner:** web. **Status:** OPEN, watch. Does not block merge.

103.  **The per-brand invitation limit can be passed by one or two at the same instant (found by reading `throttleInvitations`, 2026-12-03; not run).** The limit is a check-then-write: two managers inviting at the same moment can both pass the check, so a brand can end one or two invitations over its limit. **Ruled 2026-12-03: left as is.** The lock proof for the neighbouring "two managers adding a client person" case is `LockProofsTest` (d); this one has no lock proof and none is planned. **Trigger:** the limit is raised to a security meaning (abuse control) or two agencies report an overshoot. **Fix then:** take the brand row lock (or an advisory lock on the brand) around the count and the insert, and add a RACE test. **Owner:** API. **Status:** OPEN, accepted risk. Does not block merge.

104.  **Hand-off reminders are at-most-once (PL-6.2, 2026-12-03).** `handoff:sweep` claims a reminder with a unique row and then sends it; a crash after the claim and before the send loses that reminder, by design (never twice). A brief sent on the same day gets no reminder for a date that is already tomorrow or past, except "acknowledge overdue". **Trigger:** a creator reports a missed reminder after a deploy or a crash. **Fix then:** a `sent_at` column set after the send, and a retry of claimed rows older than a few minutes. **Owner:** API. **Status:** OPEN, accepted. Does not block merge.

105.  **The "Send again" limit is a cache key, not a table (PL-6.2, 2026-12-03).** `Cache::add` for 600 seconds. A cache flush or a second cache store lets a second press through inside the window. **Trigger:** abuse or a double mail seen in production. **Fix then:** a `last_resent_at` on the brief. **Owner:** API. **Status:** OPEN, accepted. Does not block merge.

106.  **`apps/main` `appIconAssets` fails locally on macOS (splash.png differs); this is row 91, restated for PL-6.2 (2026-12-04).** Not touched by PL-6.2. In CI it passes: the `Frontend` job runs the whole `apps/main` Vitest suite and was green on run `47194235304` (tip `25320e96`, the last green run before this work). The result on the PL-6.2 close-out tip is in `pl-6-2-review.md`. **Status:** OPEN (local only). Does not block merge.

107.  **The brief page's title under the sticky bar (Pedram's walk, 2026-12-04) could not be reproduced in a browser (PL-6.2).** In Chromium at 390 and 1600 the top bar ends at 65 px and the title starts at 130 px, also after arriving from a scrolled assignment page; `pl62` test F8 asserts the title is below the bar. It may only happen in the native app (safe-area or sticky offsets), which was **not run** and has no test. **Trigger:** the native walk. **Fix then:** read the safe-area inset the native layout adds to `CreatorBriefPage` and compare it with the sticky bar height on a device. **Owner:** creator web. **Status:** OPEN, unproven. Does not block merge.

108.  **Another agency's "working on a campaign" entry is drawn as a bright amber wash with the label on every day (PL-6.2 B2, 2026-12-04).** On the agency roster page (Availability card, agency B reading Oskar) each day of the brief's window is solid amber with black "All day · Working on…" text, clipped in the cell, at 1600 and at 390 (`f1-agency-b-roster-*`). It is information, not a warning, and the creator's own calendar draws the same entry in calm blue with one agenda row. Not changed (a design decision: colour, one label). **Fix then:** draw `campaign_work` in the information colour with one label on the first day. **Owner:** agency web. **Status:** OPEN. Does not block merge.

109.  **The campaign Messages tab lists every creator, and says "No messages yet." for an untold applicant who has been written to (PL-6.2 B2, 2026-12-04).** The tab (`f7-campaign-messages-*`) has one row per assignment. Astrid, who was accepted but not told, has a conversation in the DIRECT thread ("Hello Astrid ..." on the main Messages page) but the tab reads her assignment thread, which is empty. Nothing is lost; the two screens answer different questions. **Fix then:** show the direct thread's last message on that row, or hide rows with no messages. **Owner:** messaging. **Status:** API PART DONE (PL-6.3 Stage 1, 2026-12-04): the roll-up now returns the last message of the direct conversation (`UntoldRollupTest`); the web row still has to draw it (Stage 2). Does not block merge.

110.  **An empty dark bar under "Offer" in the board drawer's Detail tab for a wave creator (PL-6.2 B2, 2026-12-04).** At 1600 and 390 (`f3-drawer-detail-*`) a full-width dark rectangle follows the fee. Not explained and not investigated further (no text, no test id found in the template). **Trigger:** anyone asks. **Owner:** boards. **Status:** EXPLAINED AND FIXED (PL-6.3 walk fix A6, 2026-12-05): it was the empty list of the Drafts tab area; a wave creator's drawer no longer draws the Drafts tab or the bar.

111.  **Chips are clipped at the right edge of the Creators tab at 390 px (PL-6.2 B2, 2026-12-04).** "Not selected" (Leo) and "Invited" (Vera) are cut off by the list's width (`f4-creators-tab-390`). **Fix then:** let the row wrap below the name. **Owner:** campaigns web. **Status:** OPEN. Does not block merge.

112.  **Date formats differ inside one dialog (PL-6.2 B2, 2026-12-04).** The Send dialog's date fields show `08/12/2026` (the browser's date input) while the line under them reads "Dec 7, 2026 - Dec 24, 2026", and the creator's pages read "Tue, December 8, 2026". The native date input follows the browser, the text follows the app. **Fix then:** one formatter, or a text field with a picker. **Owner:** web. **Status:** OPEN. Does not block merge.

113.  **Footage retention period is not decided (PL-6.3, 2026-12-04).** Raw footage is KEPT when a creator is erased (Pedram's ruling of 2026-12-04, like scripts and reference pictures); her file names and her "what I actually said" notes are scrubbed. There is no rule that deletes footage after a time. **Needs:** a retention period from Jordan, and the privacy line (draft in `pl-6-3-review.md`). **Owner:** Jordan / legal. **Status:** OPEN. **Trigger:** before footage is switched on for real creators.

114.  **Non-English copy for the footage notification was placeholder (PL-6.3 Stage 1, 2026-12-04). DONE in PL-6.3 Stage 2 (2026-12-04).** The `handoff.footage_creator` type (web `notifications.json`, admin `operations.json`), the five `lang/*/push.php` footage lines and the board history reason "footage submitted" are now translated in all 23 other languages (machine-written, not by a native speaker). A new test (`i18n-never-english-new-types.spec.ts`, and one in `PushMessageFactoryTest`) stops any new notification type or history reason from shipping English or another type's line in another locale. **Still open, not part of this row:** ten locales (bg el et fi ga hu lt lv mt ro) carry English for the ten old assignment and message notification types; the test pins that list so it cannot grow. **Status:** DONE for the footage copy.

115.  **The four footage RACE proofs are not sensitive on their own (PL-6.3, 2026-12-04).** Removing every footage lock left them green (the wave lock, the one-open-upload unique index and row write-locking cover the window). The HOLD proofs h1 to h5 are the proof of the locks. **Fix then:** none needed; do not read f1 to f4 as proof of locking. **Status:** recorded.

116.  **The footage MinIO contract test runs only on a machine with a store (PL-6.3, 2026-12-04).** CI has no MinIO; the fake store covers the logic, and the contract test (`Pl63MinioContractTest`, env `PL63_MINIO_ENDPOINT`, `PL63_MINIO_KEY`, `PL63_MINIO_SECRET`) was run locally only. A real bucket (versioning, lifecycle, CORS for the part PUTs) is the colleague's list in `pl-6-3-review.md`. **Status:** OPEN.

117.  **The reminders CHECK change holds ACCESS EXCLUSIVE through its validate (PL-6.3 migration 4, 2026-12-04).** Add, validate and drop run in one transaction, so reads and writes of `handoff_brief_reminders` wait for them (milliseconds on a small table). If the table is ever large, split the validate into its own migration. **Status:** recorded.

118.  **No thumbnails or durations on footage slots (PL-6.3, 2026-12-05).** An uploaded slot shows file name and size; the agency player shows no poster picture before play (no conversion, no preview generation was ruled). **Trigger:** creators or agency ask to see which clip is which. **Fix then:** a poster frame read in the browser at pick time (never on the server), or a server job after a ruling. **Owner:** creator web, agency web. **Status:** OPEN. Does not block merge.
119.  **The footage review is a dialog, not frame 13's page (PL-6.3, 2026-12-05).** One fixed-size dialog from the card, filters and one player per slot; frame 13 has a page with a right rail and a thumbnail grid. See `pl-6-3-design-differences.md`. **Trigger:** review volume (many clips per creator). **Owner:** agency web. **Status:** OPEN. Does not block merge.
120.  **`handoff:sweep --dry-run` reports 0 agency alerts (PL-6.3, 2026-12-05).** In `HandoffSweeper` the agency alert of a missed upload-by date is counted only when the run is real (`&& ! $dryRun`), so a dry run always shows 0 there while a real run shows them (the clock test: 2 on the real run). **Trigger:** an operator trusts the dry-run number. **Fix then:** count the alert in the dry run too. **Owner:** API. **Status:** OPEN. Does not block merge.
121.  **The CI object-store result for PL-6.3 is recorded in `pl-6-3-review.md` after the first run (2026-12-05).** The first run of the MinIO service (`bitnamilegacy/minio`) and of the `pl63` suite on it is the first proof that the suite uploads to a real store in CI; until that run is green the CI proof is missing and only the local proof (`pl63-minio`) stands. **Status:** see the review. Does not block merge.

122.  **`Pl61NormalCampaignUnchangedTest` failed once in a full Strategy run on PostgreSQL and has not failed since; the cause is UNEXPLAINED (PL-6X.1, 2026-12-06).** It failed one time, in a full `tests/Feature/Modules/Strategy` run on PostgreSQL 16 (throwaway database). It has since passed 25 solo runs and two full Strategy runs on PostgreSQL, and again in this close-out (the whole `Handoff` folder twice on sqlite and PostgreSQL 16, and alone on PostgreSQL 16). The first failure's output was not kept, so what differed is not known. **Tried:** re-running it solo and in the full run, and nothing else that found a cause (no new reading of the test against the golden file was done in this close-out). The only known order-dependent input is the one found in PL-6.1 (the brand factory's Faker-made logo slug depends on how many random values the process drew before); it is a guess, not a finding. **Not proven:** that it is Faker order, and that it cannot come back. **Trigger:** it fails again in CI or locally; then keep the full output first. **Owner:** API. **Status:** OPEN, unexplained. Does not block merge. **Failed again, cause found (2026-12-19, CI run 50505446503 at `d21b27a7`, job 155837844084, PostgreSQL whole suite, story `wave-four`, step `agency_board`, part `body`):** the full output was kept. The same three cards came back in another order (the diff moves the same assignments, creators and statuses between positions; nothing else differs). The board answer loads its cards with no `ORDER BY` (`Board::cards()`, `apps/api/app/Modules/Boards/Models/Board.php:79`; `BoardResource::cards()`), so on PostgreSQL their order follows the table's physical layout, exactly as found for the automations in PL-6.1 (`Pl61NormalScenario::canonicalBoard()`, which sorts the automations but not the cards). Not Faker. The change at `d21b27a7` was two locale lines and records, and the same job was green at `66c4a238`. **Fix then (not made; needs a ruling):** either the comparison also puts the cards in a stated order (test only), or the board answers its cards in a stated order (a product change; the agency board's own sort would need reading first). **Status now:** OPEN, explained. **CLOSED 2026-12-20 (ruling: a real order, not only in the test; built on `pl`, not pushed yet):** the server answers a column's cards by the time each entered the column, then by id (`BoardCard::scopeInColumnOrder`). The test above is unchanged and passes. Review: `docs/reviews/pl-board-order-and-popup-review.md`.

123.  **The agency web app has no phone layout (PL-6X.1, 2026-12-06).** At 390 px wide the creators list, the board, the USP step, the questionnaire answers page and the brand page scroll sideways. It was seen in the browser on 2026-12-06 and is the same as before PL-6X.1; the portal and the creator pages do fit at 390 px (the pl6x1 spec asserts no sideways scroll there). **Trigger:** an agency person is expected to work on a phone. **Owner:** agency web. **Status:** OPEN. Does not block merge. **Extended 2026-12-10 (PL-8 Session B, ruling R.5.20):** the agency shell keeps its 280 px side menu open (`permanent`), so at 390 px about 110 px are left for any page, on PL-7 and PL-8 pages alike (seen on the PL-8 batch page, its feedback and the brand's Ad library; the PL-7 brand header overlaps there too). The agency app is desktop-only by ruling; the PL-8 agency browser spec enforces 1600 px and only shoots 390 px. A phone layout needs its own sprint and a re-record of the agency walk baselines. Rows 25, 79, 99 and 130 describe the same shell.
124.  **A HEIC photo among a creator's extra files is download-only, and the photo view was tested only in Chrome (PL-6X.1, 2026-12-06).** The review lists the file with its kind and offers a download; browsers other than Safari cannot draw HEIC and no conversion is done. JPG and PNG are shown on request. Not tried in Safari, Firefox or on a phone. **Trigger:** agencies ask to see HEIC photos in the review. **Owner:** agency web. **Status:** OPEN. Does not block merge.
125.  **Personal data typed into questionnaire answers cannot be found by "Delete person" (PL-6X.1, 2026-12-06).** Answers are free text and files chosen by the client; erasure of a person scrubs the person's own record and attribution ("a former client contact") but cannot search free text for a name, an e-mail address or a phone number typed into another answer. **Trigger:** a deletion request that names data a client wrote into an answer. **Fix then:** a manual search by the agency admin, or a flagged-field design. **Owner:** product and API. **Status:** OPEN. Does not block merge.
126.  **The invitation mail does not say "you can invite colleagues from inside the portal" and has no brand band (PL-6X.2, 2026-12-07).** The plan's text had that line; the built mail has the sign-in line only. The frame P01 has a dark band with the Catalyst and brand marks; the mail keeps the shared layout (no remote image in a mail, no brand image exists). Seen as rendered HTML in the mail catcher at 1000 and 390 px. **Trigger:** the agency wants the line or the band. **Owner:** API (mail text in 24 languages). **Status:** OPEN. Does not block merge. Walk of 2026-12-07 did not change it.
127.  **The voice row in the agency footage review was not seen in a browser on the PL-6X.2 walk stack (PL-6X.2, 2026-12-07).** Emil, who has the voice take beside his video, is half uploaded and has not submitted, so his footage has no review dialog in the seeded world; the dialogs that open (Hana, Filip) show "Voice note" rows of extra files only. Emil's own page was photographed (video and voice on one block). The review row is covered by `FootageReviewDialog.spec.ts`. **Trigger:** a walk of the review with a submitted creator who has a voice take. **Fix then:** let the walk seeder submit a second creator with a voice take. **Owner:** API (seeder). **Status:** CLOSED 2026-12-07 (B2): Filip now submits with a voice take beside his first video; seen in a browser at 1600 px (voice row at 390 px from page text only).
128.  **The walk seeders must run with the flags OFF (PL-6X.2, 2026-12-07).** With `waves_enabled`, `strategy_enabled` and `handoff_enabled` already on, `Pl32WalkSeeder` stops with "Invite this creator again from the campaign first" (the rule of PL-6.1). The walk stack is built migrate, seed, then switch the six flags on. Written in the walk scripts of the stack; the seeders do not guard against it. **Trigger:** someone switches the flags on before seeding. **Owner:** API (seeder). **Status:** CLOSED 2026-12-07 (B3): `Pl6x2WalkSeeder` switches the flags off before the chain and on at the end; the switch-off is proven by a red test, the closing switch-on is not.
129.  **Home is a single column and Files is a list, not the frames' two-column page and table (PL-6X.2, 2026-12-07).** See `docs/reviews/pl-6x-2-design-differences.md`: what is not built is either left out by ruling (team, recent activity, waves bar, roles, exports) or has no frame. The 390 px layouts and the file-request card have no frame. **Trigger:** design asks for the frame's layout. **Owner:** portal web. **Status:** OPEN. Does not block merge. Updated 2026-12-07: the walk of that day ruled the wave task, the Files titles, the note and many files per request (A1 to A4); the layout difference stands.

130.  **The agency app at 390 px opens with its navigation drawer open; the content is about 100 px wide and the page scrolls sideways (PL-6X.2 walk, 2026-12-07).** Seen in a fresh browser on the Brand page that this sprint did not touch, so it is shell behaviour from before PL-6X. **Trigger:** anyone using the agency app on a phone-width window. **Owner:** admin web. **Status:** OPEN. Does not block merge.
131.  **With `client_onboarding_enabled` switched off after clients used it, the agency no longer sees the notes of existing client files (PL-6X.2 A3, 2026-12-07).** The agency Client files list reads the flag (only when a client sent a file) before showing a note, as the page must be as it was with the flag off. **Trigger:** the flag is switched off in an environment where clients have sent notes. **Owner:** API. **Status:** OPEN. Does not block merge.
132.  **Walk-stack gaps (PL-6X.2, 2026-12-07).** (a) The closing flag switch-on of `Pl6x2WalkSeeder` is not proven by a red test (earlier seeders leave the flags on). (b) The Playwright `pl6x2` spec was not break-reverted itself; the Pest and component break-reverts cover the same code. (c) `files-add-another-1600` shows only the top of the page, so the added file is asserted, not seen. (d) `/dashboard` at 390 px gave a blank screenshot on the walk stack; not investigated. **Owner:** portal web and API. **Status:** OPEN. Does not block merge.
133.  **The new strings are machine-written in 24 locales, and languages with more than two plural forms use the same two forms for "Approve <n> items" (PL-6X.2, 2026-12-07).** Needs a native reading before release. **Owner:** product. **Status:** OPEN. Does not block merge.
134.  **`agency:create` checks the shape of the country and currency, not membership of a list (2026-12-07).** The backend has no country or currency registry (its rules are `size:2` and `size:3`; the country list lives in the frontend `countries.ts`), so `--country=ZZ` and `--currency=ABC` are accepted. The SPA-fallback tests read `public/_redirects` (what Vite copies into the published folder), not a Netlify deploy; `/.well-known/assetlinks.json` is answered with the app page by the fallback while the file stays unpublished (R3). **Owner:** engineering. **Status:** OPEN. Does not block merge.
135.  **The PL-6.3 lock proofs' `lp63Job` helper ignores a `user_id` override (found in PL-7.1, 2026-12-08).** It builds the child job as `[defaults] + $more`, so the defaults win: the four calls in `apps/api/tests/Feature/Modules/LockProofs/Pl63LockProofsTest.php` that pass `'user_id' => admin` (lines 102, 137, 210 and 221: two approvals and two Send updates) ran as the creator's user. The proofs are about lock order, not roles, and stay green; whether they would also pass as the admin is **not proven**. PL-7.1's own helper (`lp71Job`) puts `$more` first and is used for every PL-7.1 proof. Fix: swap the operands and rerun the PL-6.3 lock proofs on PG16 and PG18. **Owner:** engineering. **Status:** OPEN. Does not block merge.
136.  **The PL-7.1 bell texts, the "job assigned" mail and the board history line are machine-written in 24 locales (2026-12-08).** Needs a native reading before release. **Owner:** product. **Status:** OPEN. Does not block merge.
137.  **Abandoned brand-kit uploads are not swept (PL-7.1, 2026-12-08).** A kit upload that is started and never finished keeps its `uploading` row in `brand_editing_kit_files` after `expires_at` (2 days idle), and its unfinished parts stay in the bucket unless the bucket's lifecycle aborts incomplete multipart uploads. An expired row no longer counts toward the open-upload limit of 3 per person (`BrandKit`), so nothing breaks; it only costs storage. PL-6X.2 extended `onboarding:sweep-uploads` for its own uploads; the kit has no such step yet. Fix: a sweep for expired kit uploads (abort the parts, mark the row `aborted`), with its own test. **Owner:** engineering. **Status:** CLOSED 2026-12-08 (PL-7.2 Stage 1): the new scheduled command `editing:uploads-sweep` (every 15 minutes, without overlap) aborts a kit upload whose two days passed and removes its parts; test "a brand-kit upload whose two days passed is aborted and removed" in `apps/api/tests/Feature/Modules/Editing/EditingAdSweeperAndErasureTest.php`, with a live upload left as the control.
138.  **The PL-7.1 editing tests use more memory per test than an older folder; a leak is neither shown nor ruled out (2026-12-08).** Push B's PostgreSQL CI run (47962765672) died on PHP's 1 GB limit while writing its result cache, after 599 files had passed and none had failed. Pedram's word of 2026-12-08 raised that run, and only that run, to 2 GB; it now prints its peak memory at the end (`[peak-memory]`, from `apps/api/tests/Support/peak_memory.php`). **What was measured, and how:** on the implementing agent's Mac (macOS, PHP 8 CLI), PostgreSQL 16 in the throwaway container `pl71-pg16`, database `pl71_test`, one Pest process per folder, with `/usr/bin/time -l` reading "maximum resident set size". The baseline is 99.8 MB, from one test (`WaveApiTest` B1). `tests/Feature/Modules/Editing` used 142.7 MB for 49 tests, about **0.88 MB per test** above the baseline. `tests/Feature/Modules/Waves` used 174.5 MB for 208 tests, about **0.36 MB per test**. **What this does not show:** these are two folders on one machine, measured once each. Resident memory is not PHP's own count, and the CI run is one process over the whole suite, where memory a test keeps adds up. More memory per test can mean bigger test worlds (the editing tests build a full footage hand-off per test) or memory held between tests; this measurement cannot tell which. Fix: read the CI `[peak-memory]` line on each run. If it climbs toward 2 GB, measure per-test growth in one process (for example, PHP's `memory_get_usage` after each test) and look for state held between tests in `Pl71Fixtures` and the stores it binds. **Update (PL-7.2, 2026-12-08): all three whole-suite runs now need more than 1 GB.** CI run 48089195939 (tip `ea543909`), job "Backend (hermetic Pest + Pest on SQLite)": the hermetic run (no `.env`) died on the 1 GB limit (`Allowed memory size of 1073741824 bytes exhausted`, while loading the routes) with no test failed. The three peaks from that run: **PostgreSQL 1020.0 MB** (of 2G, printed by `[peak-memory]`); **hermetic: more than 1024 MB**, the exact peak unknown (it died at the limit and printed no peak line then); **SQLite (`composer test`): not measured**, it did not run, because the job stopped at the hermetic step. Pedram's word of 2026-12-08 raised both runs of that job to 2G, and both now print `[peak-memory]` like the PostgreSQL run: the hermetic run in `.github/workflows/ci.yml` (step "Prove hermeticity"), the SQLite run in `apps/api/composer.json` (script `test`). **Rule:** if any `[peak-memory]` line passes **1.5 GB**, the cause is investigated before any limit is raised again. **Owner:** engineering. **Status:** OPEN. Does not block merge.
139.  **Rejoining after a removal re-activates the old `agency_users` row; one row per membership period (option A) was left for later (PL-7.1 Part R, Pedram's ruling 1, 2026-12-08).** `agency_users` keeps its full unique index on `(agency_id, user_id)`, so a removed member who accepts a new invitation gets their OLD row back with the new role, inviter and times (`AgencyInvitationService::accept`). The history of the two periods lives in the audit log (`agency.member_removed` with the reason, `agency.member_returned`), not in the table. Option A (drop the full index, add `UNIQUE (agency_id, user_id) WHERE deleted_at IS NULL`, a new row per period) changes an index on a live production table; it was considered and left for later. Fix, if a per-period table history is ever needed: that migration (schema only, `SET LOCAL lock_timeout`, rehearsed on PG 16, 17 and 18; its down step fails once a pair has two rows) and `accept()` creating a new row. **Owner:** engineering. **Status:** OPEN (by ruling). Does not block merge.
140.  **When a job goes back to the pool the board card stays "In edits" and "Ask to re-film" stays refused (PL-7.1, found against Pedram's ruling 2, 2026-12-08).** Ruling 2 expects the card to return to where it was and re-film to be possible again (unless a final ad was uploaded). As built, neither happens, after a give-back or after the editor is removed: the card is moved to In edits once, the first time an editor takes the job (`EditingAssignments::putOn`), and nothing moves it back; the re-film check refuses on the card's stage, In edits and later (`FootageReviewService`, `footage.editing_started`), whoever edits. Stated and pinned by `MemberRemovalTest` ("ruling 2, AS BUILT"). **Not changed**, as the ruling says. Fix, if ruled: on give-back and on removal, move the card back to the column it came from (a new rule in `WaveCreatorBoardRules`, under the wave lock) and let the re-film check read the job (no editor, no final ad) instead of the card's stage; both with tests and a two-connection proof. **Owner:** Pedram to rule, then engineering. **Status:** CLOSED 2026-12-08 (walk fix A7). Pedram ruled at his walk to build ruling 2. On give-back and on removal, under the wave lock, the card goes back from In edits to the column its "editing started" move came from, when none of the creator's jobs in the wave is in work (no editor; no cut uploaded, the PL-7.2 states). A card moved on by hand stays. The re-film check on the jobs now also refuses while a cut is uploaded, which is the final-ad rule PL-7.2 keeps. The card's own check is unchanged and passes once the card is back. Proven by `EditingBackToPoolTest` (6), the updated `MemberRemovalTest`, and the two-connection proofs B1 to B6 (`Pl71BackToPoolLockProofsTest`, PostgreSQL 16 and 18); break-reverts A7-1 to A7-5. CI at the push is cited in `pl-7-1-review.md`.
141.  **The member-removal texts are machine-written in 24 locales (PL-7.1 Part R, 2026-12-08).** The "Your access to … has ended." mail (`lang/*/membership.php`), the editor role word in the invitation mail (`lang/*/invitations.php`, `roles.agency_editor`, which was missing in every locale before Part R, so an editor invitation printed the raw key) and the admin panel's Remove action, dialog and refusals (`apps/admin/src/core/i18n/locales/*/agencies.json`). Needs a native reading before the flag is armed. **Owner:** product. **Status:** OPEN. Does not block merge.
142.  **A person removed from their only agency can still sign in (PL-7.1 Part R, 2026-12-08).** Removal ends access to the agency (every agency route refuses them from the next request) and keeps the account, as ruled (R-3, R-4). Login does not refuse an agency user with no live membership (`AuthService` reads the primary agency through the soft-delete scope), so they sign in to an app with no agency; what the agency SPA shows them then is **not proven** in a browser beyond what the Part 3 walk records. Fix, if wanted: refuse sign-in, or show one plain "You are not a member of any agency" page. **Owner:** Pedram to rule. **Status:** CLOSED 2026-12-08 (walk fix A1). Pedram's walk saw it (the agency shell, a Settings loader that never ended, a two-step prompt on Team). Ruled the same day: such a person (no live membership, not a creator) gets one plain "You no longer have access to a workspace" page with Sign out on every signed-in address. Built: `requireAuth` sends them to `workspace.none`; the agency-shell gate is now `requireAgencyMember` (an active membership whose role is not editor) and `requireEditor` needs an active editor membership; a 404 under the current agency asks `/me` once (`membershipLossPolicy.ts`) so an open page follows at its next request. Sign-in itself is still allowed (unchanged); proven in a real browser for a removed editor, manager and staff, and by the route walk for all four roles (`pl-7-1-review.md`, "Walk fixes").
143.  **The agency shell keeps its menu pinned at phone width (found in the PL-7.1 browser pass, 2026-12-08).** At 390 px `AgencyLayout` draws its 280 px menu beside the page, leaving about 110 px, so every agency page (the wave's Editing tab included) is squeezed and scrolls sideways. `AgencyLayout.vue` is frozen and was not part of PL-7.1, so it was not changed; the editor's own shell (`EditorLayout`) was fixed in PL-7.1 to start with the menu closed on a phone. The earlier walk's agency picture at 390 is blank, so when this began is not known. **Fix:** the same closed-on-a-phone start in `AgencyLayout`, as a chunk about the agency shell (it changes the agency walk baseline).
144.  **The admin app at phone width: pinned menu, and the member dialog's title is cut (found in the PL-7.1 browser pass, 2026-12-08).** The admin shell keeps its menu beside the page at 390 px, and the shared member dialog (`MemberMfaActionDialog`, used by the two-factor actions and by "Remove from agency") cuts its title with "…" ("Remove Edna Editor from this …"). The dialog's text, the reason box, the refusal and the buttons read fully at 390. The admin app is a desktop tool. **Fix:** let the dialog title wrap; the admin shell's menu as for row 143.
145.  **Frame differences left on My jobs and the job page (PL-7.1, 2026-12-08).** Against frames 01 and 02 (`pl-7-1-design-differences.md`): the four counters have no second line; My jobs has no "Deliverables" column ("3 ads · 9:16"); clips show a dark tile with a play button instead of a thumbnail with its length; the brief's blocks are all shown in full instead of the frame's collapsed "4 more sections" row; the Creator card has no photo, city or filming details. None is against a ruling. **Fix:** decide on the walk; thumbnails and lengths need the footage to store them (not stored today).
146.  **The PL-7.1 walk world has one clip per hook, so the browser check of "Download clips: n" covers only the one-clip side (PL-7.1 close-out, 2026-12-08).** `pl71-walkfixes.spec.ts` (A5) checks, on every block of the seeded job, that the block button shows exactly when the block has 2 or more clips. The seeded job has hooks A, B and C with one clip each, so in the browser only "one clip, no button" ran. The two-clip side is proven by `EditorJobPage.spec.ts` (unit, with "Download clips: 2" fetching both files). **Fix:** give one hook of the walk seeder (`walk:seed-pl71`) a second approved clip; the spec then covers both sides without a change. Low; does not block merge.
147.  **The no-workspace page has no recorded walk picture (PL-7.1, Pedram's ruling of 2026-12-08).** `workspace.none` is new since the Linux walk baselines and has no feature flag. It is on `apps/main/tools/walk/new-routes.mjs` with the "no reach" proof (`tests/unit/architecture/walk-no-reach.spec.ts`): the agency admin, the creator and the signed-out visitor the recorded walks use are each sent away from it. So the walk does not compare its look. A single-page record option for `walk-record.yml` was considered and not built (ruling). **Fix:** record it the next time the pictures are re-recorded for another reason, then take it off the list (the list's check fails while it is on both). **Owner:** web. **Status:** OPEN. Does not block merge.

148.  **The bell string "An editor sent a job for review." is machine-written in 23 locales (PL-7.2 Stage 1, 2026-12-08).** Key `editing_job_submitted` in `apps/main`'s 24 notification locale files; English is written, the other 23 were machine-written. **Fix:** a native reading, with the strings of tech-debt 136 and 141. **Owner:** product. **Status:** OPEN. Does not block merge.

149.  **The ConceptImage schedule test fails when run alone (pre-existing; found in PL-7.2, 2026-12-08).** The first `schedule:list` in a process lists each entry twice, so a test that counts entries passes only after another test has listed the schedule once. The PL-7.2 sweeper test counts distinct entries and passes either way; the schedule test in `apps/api/tests/Feature/Modules/Strategy/ConceptImageTest.php` counts raw entries and goes red when its file is run with a filter on it alone. The whole file and the folder are green. **Fix:** count distinct entries there too, or find why the first listing doubles. **Owner:** engineering. **Status:** OPEN. Does not block merge.

150.  **A script change can add an empty ad to a job already in review (PL-7.2 Stage 1, 2026-12-08).** If "Send update" adds a hook to a brief whose job was submitted, the next read of the job makes a new ad with no version, while the job stays "in review". PL-7.2 has no way out of "in review", so nothing breaks now. **Fix:** PL-7.3 (review and revision rounds) must decide what a new hook does to a job in review (for example: the job goes back to the editor for that ad). **Owner:** engineering (PL-7.3). **Status:** OPEN. Does not block merge. **Update 2026-12-09 (PL-7.3 Stage 1, `1dd2fac9`): CLOSED (settled, not deployed).** "Send update" on a job past editing (in review, changes requested or approved) now syncs its ads at once under the job lock: a new hook's empty ad opens (or joins) a revision round with cause `script_changed`, the job goes to "changes requested", and the editor must upload a version for that ad before resubmitting; an approved ad whose hook words changed goes back to "in review" for the agency (a deviation from "approved stays locked", put to Pedram in `pl-7-3-review.md`); a removed hook retires its ad as before. Proved by `ReviewDecisionsAndRoundsTest` ("new hook sent after submit", with a control) on SQLite and PG16, and lock proofs B8 and B9 on PG16 and PG18; break-reverts G18 and P8 red (`pl-7-3-break-reverts.md`).

151.  **Two PL-7.2 locks have no test that goes red when only that lock is removed (PL-7.2 Stage 2 Part 0, 2026-12-08).** Submit's lock on the job (`EditingAdReader::submit`) and the job lock of the first read (`EditingAds::ensure`) each protect something no other safeguard does (written out in `pl-7-2-review.md`, Stage 2, Part 0.3): submit's lock keeps a give-back, a reassignment, a removal, "Send update" or a second submit from changing the job between submit's checks and its write; the first read's lock keeps its ads from being made from a script version that a "Send update" is changing at that moment. The existing proof A7 races submit only against a finish, where the ad locks also serialise, so it stays green without the job lock (P2, P2b); A1 races two first reads, where the unique key also holds (P3). Neither lock is a candidate for removal. **Fix:** two HOLD proofs: submit against a held give-back (or reassignment), and a first read against a held "Send update" followed by a finish; each break-reverted by removing that one lock. **Owner:** engineering (with PL-7.3's races). **Status:** OPEN. Does not block merge.

152.  **The agency layout opens its menu on arrival at phone widths (seen in PL-7.2 Stage 2, 2026-12-08).** `AgencyLayout.vue` starts with `drawer = true` whatever the width, so on a 390 px phone the menu covers the page until it is closed, and a full-page picture is wider than the screen (PL-7.1 pictures 673 to 773 px). Not new and not changed: the agency layout is frozen. Fix with a ruling: start closed below the mobile breakpoint, then re-record the agency phone pictures.

153.  **A walk reseed leaves earlier final-ad objects in the walk's MinIO bucket (PL-7.2 Stage 2, 2026-12-08).** `reseed.sh` rebuilds `pl72_walk` with `migrate:fresh`; the objects of earlier seedings stay in `pl72-media` with no row pointing at them. Walk tooling only (no product code, no production store). Fix: run `Pl72WalkCleanupSeeder` before `migrate:fresh`, or empty the walk bucket in `reseed.sh`.

154.  **The deliverables page shows every creator unfolded (PL-7.2 Stage 2, 2026-12-08).** Frame 05 folds the rest under "3 more creators"; the built page lists every group. Fine for the walk's six jobs; a wave of 40 creators makes a long page. Fix with a ruling on folding (and on group order, which today is the server's job order).

155.  **A card dragged by hand into In edits stays there after a give-back (PL-7.2 walk, fix B2, 2026-12-08).** `WaveCreatorBoardRules::backFromEdits` returns a card to where it came from by reading its `wave_creator.editing_started` move. A claim or an assignment records that move; a hand drag into In edits does not, so after the editor gives the job back the server finds nothing to undo and the card stays. This is how the walk's seeded card failed (fixed in the seeder, `8d53e26d`); the product case is unchanged and not ruled. Fix with a ruling: either a hand drag into In edits records the same move, or a give-back with no move sends the card to a named column.

156.  **One walk account is made by a factory and not traced (PL-7.2 walk, fix B5, 2026-12-08).** After `reseed.sh` the `pl72_walk` database holds one `@example.org` user with no creator profile, made by a factory default in one of the walk seeders. Since B5 it opens with the typed password like every other account, but the app has nothing to show it. Walk tooling only (no product code, no production data). Fix by finding the seeder that lets a factory make the extra user and giving it a walk address, or by not making it.

157.  **The drawing palette lives in `reviewMath.ts`, not in the design tokens (PL-7.3 Stage 2, 2026-12-09).** The five drawing colours (`DRAWING_COLORS`: red, yellow, green, blue, white) are hex values in `apps/main/src/modules/editing/review/reviewMath.ts`. Putting them in `packages/design-tokens` turned `shared-tokens-frozen.spec.ts` red (the AH-114 freeze), so they stay in the module with a comment. Fix when the freeze lifts: move them to the tokens and read them from there.

158.  **Editing bells open a list, not the job (PL-7.3 Stage 2, 2026-12-09).** The bell entries for the editing kinds (changes requested, resubmitted, approved) keep `kind: 'list'`: the notification route-key contract has keys for assignments, campaigns, threads, brands and waves, but none for an editing job. The changes-requested mail already links straight to `/editor/jobs/{job}/revisions`. Fix with a contract change: add a job key and send each bell to its job (round or review page). **Update 2026-12-09 (PL-7.3 walk C10, `829f8f4a`): CLOSED (pushed, not deployed).** The route-key contract gains `job_ulid`; every editing bell opens its thing: the editor's job page or round, the team's wave Editing page or the job's review; a bell read by both sides (job approved, comment replied) opens by the reader's role (`bySide`). The table of all twelve types is in `pl-7-3-review.md` ("Walk fixes", C10). Proved by the resolver and registry specs, the Pest contract test with ten real editing drivers, and Playwright `pl73-review.spec.ts` "walk C10"; break-reverts C10-B1, C10-F1 and PW-B2 red.

159.  **The PL-7.3 walk clean-up leaves "Review Wave 2" behind (PL-7.3 Stage 2, 2026-12-09).** `Pl73WalkCleanupSeeder` removes the comments, decisions, rounds and ads (through the PL-7.2 clean-up) but not the second wave, its campaign and the creator Wanda that `Pl73WalkSeeder` made. Walk tooling only. A reseed (`migrate:fresh`) removes everything; the clean-up alone does not. Fix by removing them in the clean-up, after the PL-7.2 one.

160.  **"1 creators" on the deliverables rail (seen in PL-7.3 Stage 2, 2026-12-09).** The rail's line "3 of 3 ads uploaded · 1 creators" uses one plural form for every count (PL-7.2 string, `c5a2486e`), in all 24 locales. Fix with a plural key (`{n} creator | {n} creators`) and its 24 translations. **Update 2026-12-09 (PL-7.3 walk C4, `de94e74b`): CLOSED (pushed, not deployed).** A plural key `deliverables.creatorCount` in all 24 locales (23 machine-written), and eight more count strings of PL-7 reworded; the list is in `pl-7-3-review.md` ("Walk fixes", C4). Proved by `editingPlurals.spec.ts` (every locale through the real plural rules); break-revert C4-F1 red.

161.  **At phone width the wave Editing table hides "Review ads" off to the right (seen in PL-7.3 Stage 2, 2026-12-09).** The PL-7.2 jobs table on `/brands/{b}/waves/{w}/editing` scrolls sideways inside its card at 390 px; the page itself is not wider than the screen, but the review line and the "Review ads" button are out of view until the table is scrolled. Fix with a card layout for that table below 600 px, as My jobs has.

162.  **The PL-7.2 browser spec knows only two store ports (PL-7.3 Stage 2, 2026-12-09).** `pl72-ads.spec.ts` refuses uploads (to test Resume) only on ports 9000 (CI) and 9212 (the PL-7.2 walk's MinIO). Run against another MinIO port, nothing is refused and the Resume test fails, though the screen is fine. Fix by reading the store's address from `AWS_ENDPOINT_URL`.

163.  **The campaign page is 3 px wider than a 390 px phone (seen in the PL-7.3 walk-fix browser pass, 2026-12-09).** On `/campaigns/{c}?tab=board` at 390 px the page measures 393 px: the header's campaign-type pill ("For a wave") ends at 393. Measured with the board's new ads chips hidden too: the same 393, so it is not PL-7.3's. Fix: let the header's pills wrap below the title at phone width, then re-shoot the agency phone pictures.

164.  **A closed extra file's note keeps the label "Note for the editor (optional)" (PL-7.3 walk C9, 2026-12-09).** Once extras close, the note is plain text (C9) under the same label the input had, so "(optional)" still shows on a read-only line. The wording was not part of the ruling and was not changed. Fix with a ruling: a closed label such as "Your note" in 24 locales. **Status:** CLOSED 2026-12-10 (PL-8 Session B, ruling R.5.18, `dea520c2`): the closed note reads "Your note", in 24 locales (23 machine-written).

165.  **The PL-7 browser-spec configs need their database made and migrated before the run (PL-7.3 walk fixes, 2026-12-09).** `playwright.pl71/72/73.config.ts` start `php artisan serve` first and wait for `/up`, which answers 500 while the database does not exist or has no tables (sessions are in the database); `global-setup.ts` runs `migrate:fresh` only after that. Locally each run needed `CREATE DATABASE` and `artisan migrate` first; CI makes and migrates its database in earlier steps. Also `pl71-mails.spec.ts` needs `PL71_MAIL_SMTP_PORT` and `PL71_MAIL_API` and fails at once without them (by design). Fix: let the global setup create and migrate before the servers, or document the two commands in each config's header.

166.  **The client portal has no Sentry project (Sentry check of 2026-12-09, done in Cursor, relayed by Pedram; not read by us; the code fact read by us in the PL-8 inventory).** `apps/portal` does not initialise Sentry (deliberate in PL-4.1, `pl-4-1-review.md:26`); main and admin do. Errors in the client portal reach nobody. Pedram's ruling of 2026-12-09 (PL-8 Q2): tech debt, not in PL-8. Fix: a portal Sentry project, errors only, an empty DSN sends nothing, `connect-src` gains the ingest origin; needs a line in the client people's privacy text (Jordan) first. Trigger: the first portal error on staging that the API's own events cannot explain.

167.  **The staging Sentry projects for main, the app and admin have never received an event (Sentry check of 2026-12-09, done in Cursor, relayed by Pedram; not read by us).** Whether the staging web builds carry their DSN, or whether nothing has failed yet, is not known. Pedram's ruling of 2026-12-09: tech debt, no question to the colleague. Fix: one deliberate test error from each staging web app after the next staging deploy, read in Sentry.

168.  **The staging API records requests as `http` (Sentry check of 2026-12-09, done in Cursor, relayed by Pedram; not read by us).** The API does not know it is behind HTTPS, so it does not trust the proxy's forwarded headers. Effects: addresses the API builds (signed links, redirects) and the `Secure` cookie decision can be wrong. Pedram's ruling of 2026-12-09: fixed in PL-8 Part P (proxy trust), recorded here until then. Close this row when Part P's proof on staging shows `https`. **2026-12-09, PL-8 Part P built** (commit `1dec4fa2`): `TRUSTED_PROXIES` (config `trustedproxy.proxies`; forwarded scheme, port and visitor address; not the forwarded host). Unset on every environment until the colleague sets it to the proxy's own addresses. Row stays open until the staging proof.

169.  **Sentry for production is to be reviewed (Sentry check of 2026-12-09, done in Cursor, relayed by Pedram; not read by us).** What the production projects receive, their alerting and their data settings were not checked. Pedram's ruling of 2026-12-09: tech debt, no question to the colleague. Fix: a read-only review of the four production projects, recorded in the deploy log.

170.  **Cookies for the parent domain also reach the marketing site (PL-8 inventory §5 item 7, 2026-12-09; Pedram's ruling on PL-8 Q1).** With a session cookie set for `.catalyst-growth.com` (main and admin already, when `SESSION_DOMAIN` is the parent domain; the portal after PL-8 Part P), the browser sends it to `www.catalyst-growth.com` too. Who hosts the marketing site: **not read**. The cookies are HttpOnly and Secure, but whoever runs that host's server receives them in request headers. No code change; one line goes in the colleague's message after PL-8 (listed in `pl-8-plan.md`). Fix if the host is not ours: host-only cookies per app, or move the marketing site off the parent domain.

171.  **Main and admin share the anti-forgery cookie name `XSRF-TOKEN` (PL-8 inventory §5, 2026-12-09; Pedram's ruling on PL-8 Q16).** With the parent domain, one app's token overwrites the other's; they survive because each fetches a fresh token before every write. Not broken today. PL-8 gives the portal its own name (`PORTAL-XSRF-TOKEN`). Fix one day: own names for main and admin too. Recorded so nobody copies the shared name again.

172.  **The portal reads `X-Portal-Features` as ONE word (PL-8 Stage 1 Part 1, 2026-12-10).** `apps/portal/src/api/portalApi.ts:298` compares the header with `=== 'onboarding'`. If the API sends a second word (for example `onboarding,ads`), the onboarding pages would disappear. So Part 1 does NOT add an `ads` word: the portal learns nothing about client ad review from the header yet, and the API enforces the flag on every ads route (the fixed 404). Fix in the PL-8 screens stage: parse the header as a comma list in the portal first, with a test, then add the word. **Ruled 2026-12-10 (`pl-8-plan.md` R.5.2): solved in PL-8 Part 2, with a test that the onboarding pages stay.** **Status:** CLOSED 2026-12-10 (PL-8 Stage 1 Part 2, commit `761704f1`). `X-Portal-Features` is unchanged (exactly `onboarding` when onboarding is on); client ad review is told by a second header, `X-Portal-Ads: review`. An old portal build ignores the new header and keeps onboarding; the new build reads the features header as a comma list and the ads header on its own. Proven with onboarding on and off and ad review on and off (`PortalFeatureHeadersTest`, `portalApi.spec.ts`, `pl6x2.screens.spec.ts`); break-reverts R2, R3, H1 to H4, NV1, NV2 in `pl-8-2-break-reverts.md`.

173.  **The browser-test flag switch does not know `client_ad_review_enabled` yet (PL-8 Stage 1 Part 1, 2026-12-10).** `SetFeatureFlagController`'s E2E allow-list was not changed in Part 1 (no screen, no browser spec). The screens stage adds the flag to the allow-list with its spec, as every earlier flag did. **Status:** CLOSED 2026-12-10 (PL-8 Session B, ruling R.5.17, `dea520c2`): the flag is on the browser-test switch; `SetFeatureFlagTest` pins the list (break-revert R517-1).

174.  **Clearing a draft decision sets its revision back to 0 (PL-8 Stage 1 Part 1, 2026-12-10).** `ClientAdDrafts::decide(..., 'clear')` deletes the draft row, so the next decision starts again at revision 1. A colleague who still holds an old screen at revision 1 could then overwrite the new decision without a stale warning (A sets → B clears → C sets → A's old screen saves). Rare (three people on one ad within one screen's life) and harmless before Submit (the brand reviews the summary before sending). Fix if the walk shows it: keep the row with an empty decision and go on counting, or carry the revision on the item.

175.  **`features.client_ad_review` on `/me` is true for an editor too (PL-8 Stage 1 Part 1, 2026-12-10).** It follows `features.editing` (agency side = not a creator, not a platform admin). Editors are refused on every batch route (404, not on `EditorWall::ALLOWED`), so nothing leaks; the screens stage must hide the batch screens from editors by role, not by this key alone.

176.  **Fixed go-live dates of March to May 2027 in the main app's browser specs (ruling R.5.5, PL-8 Stage 1 Part 2, 2026-12-10).** `pl23-concepts`, `pl31-creators`, `pl32-scripts`, `pl32b-scripts`, `pl33-review`, `strategy-completion`, `strategy-matrix`, `strategy-matrix-manual`, `strategy-workspace`, `wave-tracker` type `2027-03-01`; `pl33-review` also `2027-04-01`; `pl24-markets` `2027-05-01` (found in the Part 1 browser pass, `pl-8-1-review.md`). They do not move with the run day. **Must become relative to the day of the run before 2027-02-01**, or they may fail once those dates are in the past. Not in Part 2. **Owner:** engineering.

177.  **The brand reads the NEW hook words beside the OLD video after "Send update" (ruling R.5.7, PL-8 Stage 1 Part 2, 2026-12-10; behaviour pinned, not changed).** When the hook words of an ad in a live batch change (PL-7 "Send update"), the agency side sends the ad back to its own review (PL-7, unchanged), but the batch keeps the SENT video; the portal item's Script tab reads the job's current script, so the brand sees the new words beside a video that says the old ones, and nothing tells them. They can still decide and Submit. With a Submit already made, "Send to editor" is refused (`batch.job_not_approved`) until the agency approves the ads again. A client-approved ad stays in both libraries and still plays and downloads. Pinned by `ClientAdHookChangeTest` (three cases). **Recommendation:** the portal's Script tab shows the script version the sent video was made from (frozen at send), and the agency's batch view says "the words changed since this was sent". Pedram to rule; screens stage or later. **Status:** CLOSED 2026-12-10 (PL-8 Session B, ruling R.5.13, `9087c92e` and `dea520c2`): the portal's Script tab shows the words the sent video was made from; the agency's batch marks "hook words changed". Pinned by `ClientAdHookChangeTest` (break-reverts R513-1, R513-2).

178.  **A retired ad with "changes requested" keeps a batch from ever reading as closed (ruling R.5.10, PL-8 Stage 1 Part 2, 2026-12-10; behaviour pinned, not changed).** If a hook leaves the script while its ad is in a batch, "send again" makes no new item for that ad, so its old item stays live with its old client decision. When that decision was "approved", the item stays visible as approved, is not decidable, does not block Submit, and stays in the library; the batch closes. When it was "changes requested", the item stays "changes requested" for good, is not decidable, does not block Submit, is not in the library, and the agency's batch never reads `client_approved` (the board card still reaches Approved). Pinned by `ClientAdRetiredAdTest`. **Recommendation:** the client and agency reads leave out the items of retired ads (or mark them "no longer needed") and the closed state ignores them. Pedram to rule. **Status:** CLOSED 2026-12-10 (PL-8 Session B, ruling R.5.14, `9087c92e`): a retired ad leaves the client's view and the counts, Submit and the closed state; client-approved ads stay in both libraries; the agency sees "Retired". Pinned by `ClientAdRetiredAdTest` (break-reverts R514-1 to R514-9).

179.  **One PL-7.3 migration is left out of the SQLite schema round trip (PL-8 Stage 1 Part 2, 2026-12-10).** `2026_12_09_100403_add_parent_id_to_editing_comments_table` drops its foreign key by name in `down()`, which SQLite cannot do; `tests/Support/PlMigrations.php:26` skips it on SQLite with that reason (PostgreSQL runs it). Ruling R.5.8 allowed the same `down()`-only fix for the three PL-8 migrations, not for this PL-7.3 one, so it was not edited. No server has run it (staging at `d710c0cf`). **Recommendation:** the same R.5.8 allowance for this file (`down()` only, drop by column on SQLite), then remove the skip. Needs a ruling. **Status:** CLOSED 2026-12-10 (PL-8 Stage 2 Session A, ruling R.5.12, the reviewer). The migration's `down()` drops the foreign key by column on SQLite and by name elsewhere; `up()` is unchanged to the character. The skip is gone from `tests/Support/PlMigrations.php` and from the round trip; `PlMigrationListTest` fails if the round trip skips a `down()` again. `StrategySchemaTest` (the round trip) and `PlMigrationListTest` passed on SQLite, PostgreSQL 16 (16.15) and 18 (18.7); break-reverts in `pl-8-a-review.md` (the old `down()` turns the SQLite round trip red; a skip put back turns the list test red).

180.  **Checks in the Part 2 tests that a break could not turn red on their own (PL-8 Stage 1 Part 2, 2026-12-10).** Listed with the reason in `pl-8-2-break-reverts.md` ("NOT SEEN RED", "STAYED GREEN"): checks held by the transaction a refusal rolls back (Submit RQ7, withdraw, Send to editor), checks shadowed by an earlier one (mails count, flag-off 404s), the lock proofs' negations (red only through their paired "did not wait" check), and layered guards where one layer alone holds (the editor wall plus the service role checks; the editor's comment scope plus the revisions reader's round filter; the portal's own gate before the ads flag; the live-item unique index before the supersede line). Not a bug; recorded so nobody reads these lines as proven alone. **Owner:** engineering, when the files are next changed.

181.  **The portal browser configs need the database migrated before the run (PL-8 Stage 1 Part 2, 2026-12-10; the same as 165 for PL-7).** `playwright.config.ts` and the `pl42` to `pl6x2` configs start `php artisan serve` and wait for `/up`, which answers 500 while the database has no tables (the cache is in the database); CI migrates first. Locally, a fresh database must be migrated by hand. A note in the config header would save the next agent the search.

182.  **`packages/client-view` imports `@catalyst/api-client` at run time but lists it only as a dev dependency (PL-8 Stage 2 Session A, 2026-12-10).** The review player parts moved into the package (`src/player`) read the editing types and constants (`EDITING_COMMENT_LIMITS`, the drawing limits) from `@catalyst/api-client`. It resolves today because every app and the package share the workspace copy. Declare it a peer dependency when the portal first imports the player (Session B), or say why not. **Owner:** engineering, PL-8 Session B. **Status:** CLOSED 2026-12-10 (PL-8 Session B, ruling R.5.15 (3), `dea520c2`): `@catalyst/api-client` is a peer dependency of `packages/client-view`.

183.  **A language switch while the review page is open shows the player's lines in English for a moment (PL-8 Stage 2 Session A, 2026-12-10; possible, not seen, not measured).** The player's strings (`cv.player.*`) now come from their own locale files, merged by `useReviewPlayerStrings` when the language changes; the agency app's own strings load through `setLocale` before the switch. Between the switch and the merge, vue-i18n falls back to English for the player's lines. On first paint the pages wait for the merge, so this is only the in-page switch. Fix if seen: let `setLocale` also await the client-view messages. **Owner:** engineering, when Pedram's walk or Session B sees it. **Status:** CLOSED 2026-12-10 (PL-8 Session B, ruling R.5.16, `dea520c2` and `107d5f1e`): the language changes only after every registered loader has finished, in the agency app and the portal (break-reverts R516-1, P-6b). Not measured on a slow network.
184.  **The PL-8 strings are machine-written in 23 of 24 locales (PL-8 Session B, 2026-12-10).** English is written; the other 23 were written by script (ruling R.5.19) and proven only for keys and placeholders, not read by a native speaker. The 11 label-style locales (bg cs ga hr lt lv mt pl ro sk sl) compose the agency's count lines from count words such as "Reklamy: {count}", so the feedback line starts in lower case. **Trigger:** before release to brands outside English. **Owner:** product. **Status:** OPEN. Does not block merge.
185.  **Review playback was tested in Chromium only (PL-8 Session B, 2026-12-10).** The scripted play link (`packages/client-view/src/player/media.ts`) waits for `loadstart` or `error` before taking the attribute off; Safari and Firefox were not tried, nor a phone browser. **Trigger:** the walk on Pedram's Mac (Safari) or a brand on a phone. **Owner:** portal web. **Status:** OPEN. Does not block merge.
186.  **The PL-7.2 browser spec cuts the connection only for an object store on port 9000 or 9212 (found 2026-12-10).** `apps/main/playwright/pl72/pl72-ads.spec.ts` matches the store by port; with a store on any other port the "dropped connection and Resume" test waits 90 s and fails. Run on 2026-12-10 through a forwarder on 9000. **Fix then:** read the store's port from `AWS_ENDPOINT_URL`. **Owner:** engineering (tests). **Status:** OPEN. Does not block merge.
187.  **The Script tab's language buttons end with "Both" even with three languages (PL-8 Session B, 2026-12-10).** The shared player strings (`cv.script.*`) label the all-languages button "Both"; with EN, SK and HU it reads "EN SK HU Both". Seen at 1600 and 390 px. **Fix then:** "All" when there are more than two. **Owner:** portal web (24 locales). **Status:** OPEN. Does not block merge.
188.  **The client's on-screen hook words reuse the shared "On-screen text" label (PL-8 Session B, 2026-12-10).** The frame shows only spoken lines; the portal labels the two hook parts "Audio hook" and "On-screen text" with the existing `cv.script.audio` and `cv.script.overlay` strings. A choice made while building, for the reviewer. **Owner:** product. **Status:** OPEN. Does not block merge.
189.  **The agency and editor ad cards write signed thumbnail links into the page (from PL-7.2; found 2026-12-12 in the PL-8 walk fixes).** `apps/main/src/modules/editing/components/AdThumb.vue` draws a plain `<img>` whose address is the short signed link, so the link stands in the page's markup on Deliverables, the editor's pages and the review pages. The PL-8 screens set it by script (`SignedThumb`). Only signed-in agency people and editors who may see the ad get the link; it runs out. **Fix then:** draw `SignedThumb` in `AdThumb.vue`, and widen the browser check in `pl8-agency.spec.ts` from the preview to the whole page. **Owner:** agency web. **Status:** CLOSED 2026-12-13 (PL-8X, ruling R10, `c7402e25`, local, not pushed): thumbnails are drawn on a canvas and every player of the agency's and the editor's pages gets its link by script (`v-signed-src`); `signedLinks.spec.ts` and the PL-7.2, PL-7.3 and PL-8 browser specs search the whole page.
190.  **Two cards on the wave's Deliverables page touch (PL-8 walk fixes, 2026-12-12).** "This wave" and "Client batches" have no gap between them. Seen at 1600 px. **Owner:** agency web. **Status:** CLOSED 2026-12-13 (ruling R.X.4, `206b3427`): 16 px, measured in `pl8-agency.spec.ts`.
191.  **After "Send again" the agency's batch page still shows when the batch was FIRST sent (PL-8 walk fixes, 2026-12-13).** `ClientBatchPage.vue` prints the batch's `sent_at`; the later sending's time is not shown. Seen in the walk pictures of batch d. The client's Ads list prints a date from the same batch; whether it should be the newest sending is a product choice. **Owner:** product. **Status:** CLOSED 2026-12-13 (ruling R.X.5, `4e5fa0c0` and `206b3427`): the agency reads "Sent again <date> by <name>"; two new columns keep the last sending. The client's list was not part of the ruling and prints the date it printed before.
192.  **A creator whose approved ads are only partly downloadable shows no sentence about the others (PL-8 walk fixes, 2026-12-12).** In the client's Library the "Downloads are off" sentence shows when none of a creator's (or wave's) ads may be downloaded; with a mix, "Download all (n)" counts only the allowed ones and the others simply have no icon. It needs one creator's ads in two batches with different switches. **Owner:** product. **Status:** OPEN. Does not block merge.
193.  **The client share sheet loses an Escape pressed in the instant it opens, and its browser test fails by chance (PL-4.2; found 2026-12-13 in PL-8X).** `ClientSharePanel.vue` starts listening for Escape only after the sheet's opening has been processed. A person will hardly notice; `apps/portal`'s PL-4.2 `design.spec.ts`, "fix 8", presses that fast and failed in 2 of 4 runs, and the same way at `b6a936ec`, before PL-8X. **Fix then:** listen for as long as the page is open and check whether the sheet is, or let the test wait for the sheet's focus. **Owner:** engineering. **Status:** CLOSED 2026-12-21 (see the end of this row). Does not block merge; can turn a CI run red by chance. **Seen again 2026-12-21 (staging walk build, Part 1; the sheet not changed):** `design.spec.ts` "fix 8" failed 5 of 7 runs on Pedram's Mac, always at the same line. **Closed 2026-12-21 (staging walk build, `e5d49ae7`):** the cause above was not quite right. The sheet's own Escape handler took the sheet itself for another dialog on top and stepped back, while the dialog library starts listening a moment after opening; an Escape in between was lost by both. The handler now counts only when more than one dialog is open. Quick presses in a real browser: 26 of 60 lost before, 0 of 60 after.
194.  **The CI job `e2e-main` is close to its limit (PL-8X, 2026-12-13).** 40 min 14 s of 50 in run 49056891421; the PL-8 agency spec and the Progress spec add about 4 minutes (a guess from local times, not measured in CI). **Fix then:** the PL-7 and PL-8 specs in a job of their own, before the next sprint adds a spec. **Owner:** engineering. **Status:** OPEN. Does not block merge. 2026-12-14: 42 min 37 s of 50 in run 49232914732; the limit is now 60 minutes (`ac503239`), because PL-9.2 adds two specs. A job of their own is still the repair.
195.  **Signed links stand in the markup of pages outside editing (seen 2026-12-13 in PL-8X, not changed).** Profile pictures, message attachments and the pictures of a creator's brief are plain images whose address is the short signed link. The same kind as row 189, on pages that row did not name; only signed-in people who may see the picture get the link, and it runs out. Not searched completely. **Owner:** product decides whether it matters. **Status:** OPEN. Does not block merge.
196.  **The Progress view stays on Strategy while any of its five parts is unfinished (PL-8X, 2026-12-13).** A wave whose ads are all approved still reads "Next: finish the strategy." when a strategy part was left open (walk wave e). It is the plan's rule; whether real waves leave parts open on purpose is not known. **Owner:** product, Pedram's walk. **Status:** CLOSED 2026-12-13 (ruling R13, `4c3a322b`, local, not pushed): marks hold Strategy only until a creator is past the scripts; after that they are a grey note.
197.  **The editor's job page is 5 px wider than a 1600 px window (from PL-7; found 2026-12-13 in the PL-8X walk fixes, not changed).** The line `job__gone` in the header of `EditorJobPage.vue` runs past the edge, so the page can be pushed sideways a little. **Owner:** agency web. **Status:** OPEN. Cosmetic; does not block merge.
198.  **The editor's question under a client comment is hard to reach and cannot be answered in place (ruling R.X.10, 2026-12-13).** The bell is the one for any reply and opens the job's review page, which does not show the client's comments; "Open batch" leads to them. In the frame "Internal" the agency can read but not reply: "Reply" under a client comment goes to the client. **Fix then:** let the bell open the batch's ad, and give the internal frame its own reply, stored as internal. **Owner:** product decides. **Status:** CLOSED 2026-12-13 by ruling R.X.19 (`d8b4380a`, `0c47dadb`): both were built; see the addendum of `docs/reviews/pl-8x-fixes-review.md`.
199.  **"Preview as client" is built apart from the client's own pages (ruling R.X.7, the smaller version, 2026-12-13).** `ClientAdPreview.vue` shows the name, the message and playable ads; it is not the portal's page, so a later change of the portal does not reach it by itself, and with several creators the client first sees a page of creators. Sharing the real pages means moving about 2,000 lines out of `apps/portal`. **Owner:** product decides. **Status:** OPEN. Does not block merge.
200.  **No real AI provider was ever called (PL-9.1 Stage 1, 2026-12-13).** The request follows Anthropic's documentation and is compared with a faked web client; whether it is accepted, how long a draft takes, what it costs and how good it is are unknown. **Trigger:** Pedram's key and the walk of PL-9.1. **Owner:** engineering and product. **Status:** CLOSED in part 2026-12-14: in Pedram's walk the provider accepted the requests and USP and matrix drafts were written; he judged the USP drafts good and found time and cost fine. **No figures were measured**, so time and cost per run stay unknown.
201.  **One text that is too long makes a whole set of AI drafts unusable (PL-9.1, 2026-12-13).** A USP title may have 40 characters; the instructions ask for 25; an answer with one title of 41 is refused, tried once more and then failed, and the provider bills it. Built so on purpose (the answer is checked, never repaired). **Fix then, if the walk shows it often:** drop the one USP or cell that does not fit and keep the rest. **Owner:** product decides. **Status:** CLOSED 2026-12-14 (ruling R2, PL-9.1 Stage 2): the draft is kept, marked "Too long: shorten before accepting", and cannot be accepted before it fits.
202.  **An AI draft of USPs can repeat one that is already there (PL-9.1, 2026-12-13).** The wave's existing USPs are not on the list of fields that may be sent, so the model does not know them. **Fix then:** add them to the list, which needs a ruling. **Owner:** product. **Status:** CLOSED 2026-12-14 (ruling R1, PL-9.1 Stage 2): they are sent, and the instructions say not to repeat them.
203.  **Names of people in free text go to the AI provider (PL-9.1, 2026-12-13).** E-mail addresses, links and phone numbers are blanked; a name in an answer or inside a PDF cannot be found reliably. The privacy text must say so (ruling Q6). **Owner:** Jordan. **Status:** OPEN. Blocks `ai_enabled` in production.
204.  **`ScriptBrief.vue` still knows the source "matrix" for an angle (ruling Q11, 2026-12-13).** The API no longer sends it; the branch and its string in 24 locales are dead. **Fix then:** remove them in the screens stage of PL-9.1. **Owner:** agency web. **Status:** CLOSED 2026-12-14 (PL-9.1 Stage 2): branch and string removed.
205.  **A few wall tests look for short first names in text with random names (found 2026-12-13).** `ClientAdPart2CanaryTest` went red by chance ("Vane" inside "Vanessa") and was fixed, with `ClientAdConversationTest`. `Pl6x2TeamTest` ("Nina") and `Pl6x2NewsAndMailTest` ("Anna", "Nina") have the same weakness ("Giovanna", "Annamarie"); not seen red. **Fix then:** whole words. **Owner:** engineering (tests). **Status:** OPEN. Can turn a CI run red by chance.
206.  **The audit enumeration document is old (seen 2026-12-13).** `docs/reviews/account-deletion-audit-enumeration.md` was last generated in the erasure work; the script's output of today differs by several hundred lines, only a few of them from PL-9.1. The tests that matter (`AuditPayloadKeysGuardTest`) read the code, not this file. **Owner:** engineering, at the merge of `pl`. **Status:** OPEN. Does not block merge.
207.  **What a single AI run cost is not on the limits page (PL-9.1 Stage 2, 2026-12-14).** The page shows the month's totals per platform and agency; one run is the difference before and after, rounded up to a cent. The exact amount is in `ai_runs`. **Fix then, if Pedram misses it in the walk:** a list of the last runs on that page (ids, kind, who, cost). **Owner:** product decides. **Status:** OPEN. Does not block merge.
208.  **`ai:translate-samples` spends outside the limits (PL-9.1 Stage 2, 2026-12-14).** It belongs to no agency; it prints its cost, refuses production and sends only five invented scripts. **Fix then:** delete the command when PL-9.2 has its own translation. **Owner:** engineering. **Status:** OPEN. Does not block merge.
209.  **The AI texts in 23 languages are machine-written (PL-9.1 Stage 2, 2026-12-14).** The words for "draft" are the least sure (list in `pl-9-1-screens-review.md`). **Owner:** the translation pass, PL-10. **Status:** OPEN. Does not block merge.
210.  **Filling the gaps of a script does not know its other texts (PL-9.2 Stage 1, 2026-12-14).** When only hooks, or only lines, of an existing script are empty, the texts a person wrote there are not on the list of what may be sent, so the draft may not fit them. **Fix then:** put them on the list, which needs a ruling. **Owner:** product decides. **Status:** CLOSED 2026-12-14 (ruling D1, PL-9.2 Stage 2, `cdaff36d`): they are on the list, and lines may now be asked for in a script that already has some.
211.  **A translation cannot be renewed over AI text (PL-9.2 Stage 1, 2026-12-14).** Only empty texts are translated. After the English changed, the old translation is emptied by hand first. The plan (§5.3) also allowed AI text nobody touched; left out to match the matrix ruling of 2026-12-14. **Owner:** product decides. **Status:** CLOSED 2026-12-14 (ruling D2, PL-9.2 Stage 2, `cdaff36d`): "Translate again" for AI text nobody changed; text of a person is never offered.
212.  **The check of a translation compares digits and counts words, not meaning (PL-9.2 Stage 1, 2026-12-14).** A number written as a word is not checked, a changed meaning is not seen, and how often a good translation is marked is not measured. **Trigger:** the walk with a real model. **Owner:** product and engineering. **Status:** OPEN. Does not block merge. The number words are row 214.
213.  **Whether a woman or a man speaks goes to the AI provider (PL-9.2 Stage 1, ruling T1, 2026-12-14).** One word about a real creator, picked by the person who asks, with each translation; not kept by us. The privacy text must say so, with row 203 (ruling Q6). **Owner:** Jordan. **Status:** OPEN. Blocks `ai_enabled` in production.
214.  **The number check of a translation sees digits only (ruling D7, PL-9.2 Stage 2, 2026-12-14).** "Ninety seconds" may come back as "sixty seconds" in another language and no mark is set; "90 seconds" is checked. **Fix then:** number words per language, 24 lists, or a second look by the model. **Owner:** product decides after the walk. **Status:** OPEN. Does not block merge.
215.  **The concepts page says for a moment that a market has no personas (older than PL-9; seen 2026-12-14, not changed).** `ConceptsStep.vue` waits for the concepts but not for the personas, so "has no personas yet" with "Go to personas" can flash while they are loading. **Fix then:** count the personas only after they were read. **Owner:** agency web. **Status:** OPEN. Cosmetic; does not block merge.
216.  **A hint with an unfilled place (older than PL-9; seen 2026-12-14, not changed).** In `ScriptsRail.vue` the greyed "Add script" of a creator with three scripts gets the text "This creator already has {max} scripts" without the number. **Owner:** agency web. **Status:** OPEN. Cosmetic; does not block merge.
217.  **The staging phone build swaps the iOS Firebase file by hand, in a file git tracks (staging build 7, 2026-12-15).** The production `GoogleService-Info.plist` is committed (AH-102, plan question 14); for a staging build Pedram copies the staging one over it and restores it after the upload (`docs/runbooks/staging-native-build.md`, sections 3 and 7). While it is in place, `git status` shows the file as changed and a commit could take it. Guards today: the build and the one-line check print the project id; `nativeTargetChecks.spec.ts` fails in CI if the committed file is not production's. **Fix then, if staging builds become routine:** keep both files outside `ios/App/App` and let the build copy the right one per mode (a change to the iOS project). **Owner:** engineering (native). **Status:** OPEN. Does not block merge.
218.  **A phone build other than production reports to Sentry as "development" (seen 2026-12-15, staging build 7, not changed).** `apps/main/src/core/observability/initSentry.ts:42` names the environment `production` for the mode `native-production` and `development` for every other mode, so a staging phone build with a DSN would not report as "staging". Build 7 has no DSN, so nothing is sent. **Fix then, if a staging phone build should report:** name the environment from the mode (`native-staging` to `staging`), with its test. **Owner:** engineering (native). **Status:** OPEN. Does not block merge.
219.  **The editor's Deliverables say sending to the client "comes in a later update" (seen 2026-12-16, picture guide 08-15, not changed).** `apps/main/src/modules/editing/pages/EditorDeliverablesPage.vue:129` does not pass the client-review switch to `DeliverablesView.vue`, so line 149 always shows `app.editing.deliverables.reasonLater` ("Sending to the client comes in a later update.") to an editor, though the agency sends batches to the client (PL-8, guide 09-02); `app.editing.deliverables.readyLater` (line 358) has the same sentence. **Fix then:** an editor's own sentence (the agency sends to the client), or pass the switch. **Owner:** product (words) and agency web. **Status:** OPEN, for PL-10, wording. Does not block merge.
220.  **The editor's "not available" page names only jobs and the pool (seen 2026-12-16, picture guide 08-18, not changed).** `app.editing.notAvailable.body` ("Your editor account only opens your jobs and the open pool.", `apps/main/src/modules/editing/pages/EditorNotAvailablePage.vue:15`), though an editor also opens Revisions, Deliverables and Settings. **Fix then:** name what an editor opens, or say it without a list. **Owner:** product (words). **Status:** OPEN, for PL-10, wording. Does not block merge.
221.  **"You're now a Editor." (seen 2026-12-16, picture guide 08-02, not changed).** `app.invitation.accept.success` ("Welcome to {agencyName}! You're now a {role}.", `apps/main/src/modules/agency-users/pages/AcceptInvitationPage.vue:536`) puts "a" before every role, "Editor" and "Admin" included. **Fix then:** a sentence that needs no article ("Your role: {role}"), or one string per role, in all 24 languages. **Owner:** product (words). **Status:** OPEN, for PL-10, wording. Does not block merge.
222.  **The booking link's hint names one place where the client sees it (seen 2026-12-16, picture guide 01-03, not changed).** `app.questionnaire.panel.booking.hint` ("Shown to the client after they submit. Starts with https://", `apps/main/src/modules/brands/components/BrandQuestionnairePanel.vue:265`), though the portal's Home shows it too ("Book a time", `HomePage.vue`, guide 01-06). **Fix then:** name both places. **Owner:** product (words). **Status:** OPEN, for PL-10, wording. Does not block merge.
223.  **The Accept box promises an invitation on a campaign for a wave (seen 2026-12-16, picture guide 02-09 and 05-02, not changed).** `app.campaigns.applications.accept.body` ("Accepting sends a standard invitation with your offer…", `apps/main/src/modules/campaigns/components/AcceptApplicationDialog.vue:168`) is shown for every campaign; on a campaign for a wave the server sends nothing and the creator becomes a candidate untold. The dialog has no wave case. **Fix then:** a sentence of its own for a campaign for a wave. **Owner:** product (words) and agency web. **Status:** CLOSED 2026-12-21 (built on `pl`, not pushed yet): with the hand-off flag on, the box says that the creator becomes a candidate, is not told now, and is told "Confirmed" or "Not selected" later. Review: `docs/reviews/pl-board-order-and-popup-review.md`, part A.
224.  **Flaky: the Progress pop-up test fails on a slow CI machine (seen 2026-12-16, twice).** `apps/main/playwright/pl8x/pl8x-progress.spec.ts:433` ("the pop-up: pointing, the keyboard, Escape; it and its line cover no step (R.X.13)") failed at line 469, waiting for `progress-pop-client-1` after the pointer's travel to it, on the first attempt of CI run 49700797640 (picture guide batch B, `592614e0`, job 153102050449) and of CI run 49811263275 (batch D, `a4abc6e2`, job 153477972633). Both passed when the failed job was run again (attempt 2; in run 49811263275, job 153522119645, with the two tests after it). Neither change touched the product or the test. **Reading (not proven; the trace was not read, as the re-run was green):** the pop-up closes 600 ms after the pointer leaves its "i" unless the pointer has reached the pop-up (`TRAVEL_MS`, `apps/main/src/modules/editing/progress/ProgressRoundInfo.vue:65`), and the line between them does not hold it (`pointer-events: none`); the test moves the pointer there in 20 steps 15 ms apart, which on a slow machine takes longer than 600 ms. The fault may be in the product too: a slow hand crossing the steps loses the pop-up the same way. **Fix then:** decide first whether 600 ms is right for people (then make the test's travel independent of the machine's speed) or too short (then a longer time, or the line keeps it open, and the test stays). **Owner:** agency web (and product, for the timing). **Status:** OPEN, flaky, to fix. Does not block merge. **Third time (2026-12-19):** the same line (469), on the first attempt of CI run 50505446503 at `d21b27a7` (job 155840676633); the two tests after it did not run. The change at `d21b27a7` was two locale lines and records only. **CLOSED 2026-12-20 (ruling: the fault is in the product; built on `pl`, not pushed yet):** the pop-up stays while the pointer is on the "i", on the way or on the pop-up, with no time limit; the browser test has a slow trip. Review: `docs/reviews/pl-board-order-and-popup-review.md`.

## AH-124 (a mail link on a fresh browser's first visit), 2026-12-16

Numbered after `pl`'s rows (up to 224) so the merge of `main` into `pl` keeps one numbering.

225. **A 419 never reaches Sentry (AH-124, ruling Q7, 2026-12-16).** `apps/api/config/sentry.php:73` ignores `TokenMismatchException`, so how often production users were refused with 419 before AH-124, and whether any still are after it, is unknown. The web client's retry hides a first 419; a 419 that survives it shows the new words and is not reported either. **Decide after AH-124 ships** whether to count them (for example a counter, or a sampled report of the second 419 only). **Owner:** platform / Pedram. **Status:** OPEN.
226. **The reset-password page shows no words for an invalid or expired link (older than AH-124; seen 2026-12-16 in its browser test, not changed).** The API answers 400 `auth.password.invalid_token` with its pointer on the `token` field; `extractFieldErrors` files it under `token`, which `apps/main/src/modules/auth/pages/ResetPasswordPage.vue` does not draw, and the page then skips its message box (`:65-73`, since `1c514579`). A person with an old link sees the form, presses the button and gets nothing. Production has it. **Fix then:** show the message box when no drawn field received an error. **Owner:** agency/creator web. **Status:** CLOSED 2026-12-17 in AH-124 (`3e323a96`, the reviewer's ruling): only the two password fields keep their own errors, anything else shows in the message box; unit, API and browser tests in `docs/reviews/ah-124-review.md`. Reaches production with AH-124's deploy.

## Fix 1 on `pl` (the brief for an accepted applicant not told yet), 2026-12-17

227. **On a campaign for a wave, the Accept box asks for a fee and the server drops it (seen 2026-12-17, fix 1's browser spec, not changed).** "Send offer" stays off until a fee is typed (`apps/main/src/modules/campaigns/components/OfferFieldsForm.vue:81`), but accepting an application on a campaign for a wave makes a silent candidate with no offer (`apps/api/app/Modules/Campaigns/Services/WaveApplicantCandidates.php:32-42`): the typed fee is stored nowhere, and the creator's campaign page later says "Fee: —". Same box as row 223 (its words promise an invitation that is not sent). **Fix then:** on a campaign for a wave, an Accept box with no offer fields and words of its own, or a stored fee; decide with 223. **Owner:** product and agency web. **Status:** CLOSED 2026-12-21 (see the end). **2026-12-20:** ruled (a campaign for a wave carries no payments: no fee asked, none shown), then **stopped for a second ruling**: the invite, re-invite, edit-offer and the creator's counter routes DO store a fee on a campaign for a wave, and so does Accept with the hand-off flag off. **2026-12-21, ruling: the small version; built on `pl`, not pushed yet:** with the hand-off flag on the box has no offer fields, and the creator's "Fee" line is drawn only where a fee is stored. The routes that store one are row 228. Review: `docs/reviews/pl-board-order-and-popup-review.md`, part A.

## Left by the three small fixes on `pl`, 2026-12-21

228. **Fees on a wave campaign: invites and offers still ask for and store a fee; needs a product ruling (2026-12-21).** Pedram's ruling of 2026-12-20 is that a campaign for a wave carries no payments. Accepting an application follows it (rows 223 and 227); these still store a fee there: the invite and the invite again after a decline or "not selected" (`CampaignAssignmentController::store`), the new offer after a counter (`reinvite`), the edited offer (`editOffer`, behind `assignment_offer_edit_enabled`), the creator's counter-offer (`CreatorAssignmentController::counter`), and Accept with the hand-off flag off. The creator sees that fee, rightly, because it was offered. A campaign for a wave can also carry a listed fee (`CampaignForm.vue`): the Job Posts page then reads "Fee: €300 per video" to a creator who, once accepted, is offered no fee (seen 2026-12-21 in `pl62-applicant`'s pictures). **Fix then:** rule whether a wave's invite carries a fee at all, and what happens to fees already stored (a data question: a guarded command, never a migration). **Owner:** product, then agency web and API. **Status:** OPEN. Does not block merge.

229. **The board does not keep the exact spot a card is dropped on (2026-12-21; accepted by Pedram as it is).** A dropped card goes to the bottom of its column, at once and after a reload; a card dragged within its own column goes back at the next refresh (at most 30 s), because nothing is sent (`BoardColumn.vue`, `onCardChange` tells only `added`). **Fix then:** the drag sends the place, the server stores it in `board_cards.position` (the column exists and holds 0 on every card), and `BoardCard::scopeInColumnOrder` orders by it first; no migration, but the stored zeros need a rule. **Owner:** product, then agency web and API. **Status:** OPEN, wanted later. Does not block merge.

## Left by the staging walk build on `pl`, Part 1 (faults), 2026-12-21

230. **Five places still say "can't play" for a video that did not arrive (staging walk B5; ruling Q5, 2026-12-21).** The shared review player tells a failed load from a format the browser cannot play; these have their own small player and one text for both: `AdCard.vue`, `ClientAdPreview.vue`, `DeliverablesView.vue` and `EditingClipTile.vue` in `apps/main/src/modules/editing/components/`, and `FootageReviewDialog.vue` in `apps/main/src/modules/strategy/components/`. **Fix then:** use `whyNotPlayed` (`packages/client-view/src/player/loadFailure.ts`) and "Try again" there too. **Owner:** agency web. **Status:** OPEN. Does not block merge.

231. **An upload the storage's own access rule refuses still says "Check your connection" (staging walk B5, 2026-12-21).** The portal recognises an upload that its own security header blocked, and one the storage answered with a refusal. When the storage's cross-origin rule (CORS) is wrong, the browser tells the page nothing at all, exactly as for a lost connection. The new command `portal:check-storage-origin` does not read that rule either. **Fix then:** the check also asks the storage for its rule. **Owner:** platform. **Status:** OPEN. Does not block merge.

232. **The calendar entry of a brief is still stored as UTC instants, so its raw end runs into the next day for a creator east of UTC (staging walk B8, 2026-12-21).** It is read as calendar days, so both calendars and their labels are right for old and new rows. A month whose first day is the day after may still receive the row, with the right last day in it, so nothing is drawn. No answer changes: the entry never blocks, and every filter and warning looks at hard blocks only. **Fix then, only if a reader of the raw instants is added:** read through `CampaignWorkEntry::span()`. **Owner:** platform. **Status:** OPEN. Does not block merge.

233. **A concept could lose its pictures in the instant a script first names it (staging walk Part 2, 2026-12-21).** The delete looked for scripts, removed the pictures, and looked again; a script that picked the concept in between kept it, without its pictures. **Status:** CLOSED 2026-12-21. The check and the delete are now one transaction under the wave's lock, the same lock a script takes to pick a concept, and the pictures are removed by a job after the commit (five tries, then it stands in `failed_jobs`). Two real connections on PostgreSQL 17, in both orders and at the same moment: the concept stays with its pictures, or it is gone and no script holds it. A failed picture removal no longer stops the delete, so its message is gone too. Pictures that only a sent copy still held are now removed with the concept; before, they stayed in the storage.

234. **The Brief showed two lines called "Angle" (staging walk Part 2, 2026-12-21).** **Status:** CLOSED 2026-12-21. The concept's fields stand in one box titled "Concept"; the script's own angle stands under it, unchanged.

235. **Deleting ONE picture of a concept still removes the file before the row, without the lock (found 2026-12-21 while closing row 233).** If the agency sends that concept to the client in the same instant, the client's copy can point at a picture that is gone, and if the database fails right after, the concept shows a picture that does not load. The concept itself is never affected. **Fix then:** the same order as row 233: rows under the lock, the file after the commit. **Owner:** platform. **Status:** CLOSED 2026-12-21 (staging walk, Part 4). `ConceptImageService::delete()` finds and deletes the row under the wave and concept locks, asks there which files a sent copy still holds, and hands the rest to `RemoveConceptObjects` after the commit. A storage that refuses no longer refuses the person: the job tries five times, so the error `concept_image.delete_failed` and its text are gone. Proven by a delete that fails half-way (`ConceptImageTest`) and by two connections on PostgreSQL in both orders, deleting against sending (`ScriptsPostgresTest`). Script pictures keep the older order (file, then row, under the lock): not part of this row.

236. **A picture of a script was removed before its record (found 2026-12-21 while closing row 235).** The files went first and the rows after them; if the database failed between the two, the script showed a picture that does not load. **Status:** CLOSED 2026-12-21, in the order of rows 233 and 235, for all four ways a picture goes (the picture, its line, its hook, the whole script): the rows and the check for sent versions under the wave's lock, the files by the same clean-up job after the commit (five tries, then it stands in `failed_jobs`). The error "The image could not be deleted" is gone. Closed with it: the same upload finished twice in one instant made the second request throw away the picture the first had just made ready; it is now only refused. An upload that was never finished (a reservation, never shown) is still cleaned object first, on purpose: its row is what makes the sweeper try again.

237. **A concept that was never sent says "Awaiting client" (seen 2026-12-21 while reading the pictures of the staging walk build; the word is from PL-2.3).** The chip shows the client's decision, and "no decision yet" is worded like that whether the client has the concept or not. The concept's card says "Not sent to the client yet" beside it. Since Part 2 of the walk build the same chip also stands in the "Add script" picker and in the script's Brief, where nothing else says so; the send step does warn ("The client has not seen this concept yet"). **Fix then:** a chip "Not sent yet" while the client has no copy, in the four places at once. It is a change of wording on an approved screen, so it needs a word from Pedram. **Owner:** agency web. **Status:** OPEN. Does not block merge.

238. **Small layout faults at phone width, all older than the staging walk build (seen 2026-12-21).** The campaign page's chips stand under the "Invite creators" button; the labels "Shortest length" and "Longest length" of the editing settings are cut; the number of scripts touches the heading of the script list. **Owner:** agency web. **Status:** OPEN. Does not block merge.
