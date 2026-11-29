# PL-4.1 plan: client people and access

**Date:** 2026-11-29. **Branch:** `pl` at `bf6b1442`. **Status:** plan only. No code, no test run, no push. Nothing here is built.
**Inventory:** `pl-4-1-inventory.md` (every fact below that has a file and line is cited there).
**PROD-DATA RISK (this document): NONE** (documents only). The build's line is in B13.

> **UPDATE 2026-11-30 (Pedram's rulings 1 to 11, built in Stage 1): where this plan says otherwise, the rulings win.** There is **no invitation token and no sign-in link** (ruling 2): the invitation carries the brand's plain portal link, and the one way in is email plus a one-time code. There is **no `portal/entry/{key}` call** (a signed-out page learns nothing about a brand). The portal is its own app `apps/portal` on its own subdomain (ruling 1). Client people are their own table, guard, cookie and session table (ruling 5). Five tables, not four: `portal_sessions`, `brand_portals`, `client_people`, `client_login_codes`, `client_devices`. Rate limits are as built (see `production-line-sprints.md`, "PL-4 opened"). The code mail is sent in the request after commit and never queued. Sections B3 (rows on tokens and link previews), B4 (the entry call) and B5 (the invitation button) are superseded. Differences list: `pl-4-1-review.md`.

---

## In plain words

The agency adds the brand's people (a name and an email each) on the Brand page, under **Client access**. Each person gets an email with a button that signs them in. Anyone can also open the brand's plain portal address, type their email, and get a 6-digit code that signs them in. That browser is then remembered for 30 days. Staff can copy the portal address, resend an email, or remove a person; removing signs them out on their very next click. Inside, the person sees only the portal header and "nothing has been shared yet": all content is PL-4.2 and everything they can do (approve, comment) is PL-5.

The central design choice: **client people are not rows in the `users` table.** They get their own table, their own sign-in door (their own guard), their own cookie and their own session table. That is what makes "a client can reach only the portal" something the code _structurally_ cannot get wrong and a test can prove for all ~360 routes. The cost is a little more new code; the saving is that no existing production login, policy, presenter or router guard has to learn that a third kind of person exists.

**Rulings of Pedram are taken as given and not reopened.** I found **no real contradiction** in them. I found three places where the brief and the frames, or a ruling and a threat, rub; each is flagged, not decided:

1. **Brief "the 6 sections as tabs" against the frames' five header tabs** (Home, Strategy & scripts, Ads, Files, Team; the six are the strategy steps in the page). Open question 5.
2. **"The button signs the person in directly"** against email scanners that open links. Handled without breaking the ruling (the link is single use, the token never appears in a URL path, and the page needs one click); whether that click is wanted is open question 2.
3. **"The portal address is not a secret"** against a signed-out page that shows the brand name. Accepted and explained in B4.

---

## Decisions at a glance

| Topic                                            | Plan                                                                                                                                                                                                           |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Where client people live                         | New table `client_people` (per brand, per agency). Not `users`. B1                                                                                                                                             |
| Door                                             | New guard `web_portal`, new provider `client_people`, cookie `catalyst_portal_session`, session table `portal_sessions`; all chosen by the path `api/v1/portal`, as `UseAdminSessionCookie` does for admin. B2 |
| Proof that every existing route refuses a client | A test that walks **every** route in the router (not a sample), plus structural tests. B2, B10                                                                                                                 |
| Codes                                            | 6 digits, 10 minutes, 5 wrong tries per code, HMAC-stored, single use, one live code per person. B2, B3                                                                                                        |
| Invitation link                                  | Random 256-bit token, stored hashed, 7 days, single use, token in the URL **fragment** and sent in a POST body. B2, B4                                                                                         |
| Remember                                         | 30 days from sign-in, not sliding; one `client_devices` row per sign-in. B1, B2                                                                                                                                |
| Remove access                                    | The next request refuses, because every portal request re-checks the person; sessions and codes are also deleted. B2                                                                                           |
| Mail                                             | New mailables, 24 locales, language from the person, else the brand, else `en`; in every non-production environment a guard sends client mail to the catcher only. B5                                          |
| Where the portal web lives                       | Recommended: its own app `apps/portal`. Open question 1. B7                                                                                                                                                    |
| Flag                                             | `portal_enabled`, default off; active only when waves, strategy and creators_scripts are active too. B8                                                                                                        |
| Stages                                           | Stage 1 backend (pushed, CI cited) starting with rows 76 and 75 and the flaky test; Stage 2 web (local, one walk). B12                                                                                         |

---

## B1. The data model

### Users table or a separate table: the decision

**Separate table `client_people`.** Reasons, then what each option risks.

|                                                       | Rows in `users` (type `brand_user`, which already exists as a reserved case)                                                                                                                                                                                                                                                                                                                                            | Separate `client_people` (chosen)                                                                                       |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Door                                                  | `auth:web` accepts **any** user with a web session. The only thing keeping a type out of a door is the login allow-list (`AuthService.php:105-111`), checked at sign-in, not on every request                                                                                                                                                                                                                           | A client has no session in any table the three existing guards read. The existing guards cannot resolve a client at all |
| Existing code that would have to change               | `UserResource` (`isAgencySide` would give a client the agency feature keys), `requireAgencyUser` and `requireGuest` (a `brand_user` is passed into the agency shell, `guards.ts:315-316`), `AdminImpersonationController` (would list clients), `SentryUserContext` (`match` without default), messaging fan-out, notification templates, 14 other places (inventory A2). Each missed place is a silent wrong behaviour | None of them. The list in A2 stays true as written                                                                      |
| Email                                                 | `users.email` is **globally unique**. A client who is also a creator or agency user cannot exist; the same person on two brands would have to be one row plus a membership table, which is a new tenancy model anyway                                                                                                                                                                                                   | Unique per `(brand_id, email_normalized)`. Same address on two brands or two agencies is two independent rows (B3)      |
| Password                                              | NOT NULL, would hold a random hash nobody uses                                                                                                                                                                                                                                                                                                                                                                          | None. No password column                                                                                                |
| 2FA, tokens, impersonation, account deletion, erasure | A client row would carry columns and relations for all of them; erasure is creator-only (`SubjectSet.php:74-76`)                                                                                                                                                                                                                                                                                                        | Only what clients need                                                                                                  |
| Tenancy                                               | Needs a brand dimension on `TenancyContext` (none today) and on every policy                                                                                                                                                                                                                                                                                                                                            | A new `ClientPortalContext` carries person, brand and agency; `TenancyContext` is not changed                           |
| Production risk                                       | Changes production login and policy code and the shape of `/me` for everyone                                                                                                                                                                                                                                                                                                                                            | New tables only; two small additive touches to production code (B13)                                                    |

The security argument in one sentence: **a client must never be able to be "one `if` away" from an agency or creator route**; a separate table, guard, cookie and session store make "no existing route accepts a client" the default instead of a property each route must keep.

**The cost I accept:** a client who is on two brands signs in twice (two portals, two sessions, never joined), and a few lines of normalisation and mail code exist in two places. A later "one person, several brands" identity can be added above these rows (a `client_identities` table that links them) without rewriting them; the reverse (splitting users) cannot.

### Tables (all new; none alters an existing table)

Names are working names. Dates are placeholders: `2026_11_30_1000NN_` (the last PL file is `2026_11_28_100005`).

**`client_people`**

| Column                                                                     | Type                            | Note                                                                                           |
| -------------------------------------------------------------------------- | ------------------------------- | ---------------------------------------------------------------------------------------------- |
| `id`, `ulid`                                                               |                                 | `ulid` unique; the id in URLs                                                                  |
| `agency_id`                                                                | FK `agencies`                   | tenant column; the model uses `BelongsToAgency`                                                |
| `brand_id`                                                                 | FK `brands`                     |                                                                                                |
| `name`                                                                     | `string(160)`                   | free text by staff; never in audit payloads, mail subjects or logs                             |
| `email`                                                                    | `string(320)`                   | as typed (shown to staff)                                                                      |
| `email_normalized`                                                         | `string(320)`                   | lookup key (B3 "case and Unicode")                                                             |
| `status`                                                                   | `string(16)`                    | `invited`, `active`, `removed`; `CHECK` (added `NOT VALID` then validated, the PL-3.2 pattern) |
| `preferred_language`                                                       | `char(2)` null                  | set when the person picks a language; else the brand's `default_language`                      |
| `invited_at`, `activated_at`, `removed_at`, `last_sign_in_at`, `erased_at` | timestamps null                 |                                                                                                |
| `added_by_user_id`, `removed_by_user_id`                                   | FK `users` null, null on delete | staff ids only                                                                                 |
| `locked_until`                                                             | timestamp null                  | code sign-in block after too many wrong codes (B3)                                             |
| `created_at`, `updated_at`                                                 |                                 |                                                                                                |

Unique `(brand_id, email_normalized)`; index `(agency_id, brand_id, status)`. One row per person per brand for ever: **re-inviting a removed person reuses the row** (status back to `invited`, new token, old devices stay revoked), so the unique key never needs to be partial.

States: **Invited** (added, never signed in) to **Active** (first successful sign-in by button or code) to **Access removed** (staff action). Removed to Invited again by "Resend". An Invited person can also be removed.

**`brand_portals`**: `agency_id`, `brand_id` (unique), `public_key` (`char(16)`, unique, random, base32, 80 bits), `created_at`. One row per brand, created **in the same transaction as the first person added** (not on a GET: `GetsNeverWriteTest`-style tests forbid writes on reads). This keeps the production `brands` table untouched.

**`client_login_codes`**: `agency_id`, `brand_id`, `client_person_id`, `code_hmac` (`char(64)`), `attempts` (`smallint`), `expires_at`, `consumed_at`, `voided_at`, `created_at`. Index `(client_person_id, created_at)`. At most one live code per person: a new request voids the earlier ones in the same transaction.

**`client_invitations`**: `ulid`, `agency_id`, `brand_id`, `client_person_id`, `token_hash` (`char(64)`, unique), `expires_at` (7 days, as the agency and creator invitations), `sent_at`, `consumed_at`, `revoked_at`, `created_by_user_id`. A resend revokes the earlier one.

**`client_devices`**: `ulid`, `agency_id`, `brand_id`, `client_person_id`, `session_id` (nullable, indexed; the row in `portal_sessions`), `method` (`code` or `invitation_link`), `created_at` (the sign-in), `last_seen_at`, `expires_at` (`created_at` + 30 days, absolute), `revoked_at`, `revoke_reason` (`signed_out`, `access_removed`, `expired`, `erased`). **Sign-in history is these rows plus the audit rows**: a sign-in _is_ the creation of a remembered browser, so a separate history table would only repeat it. "Last sign-in" is `client_people.last_sign_in_at`. No IP or user agent is stored here.

**`portal_sessions`**: the Laravel `sessions` shape (`id`, `user_id` null, `ip_address`, `user_agent`, `payload`, `last_activity`) in its own table. **Why a separate table** (a finding of this plan): Laravel's session cleanup deletes rows older than the _current request's_ lifetime; a normal request (120 minutes) running the cleanup on a shared `sessions` table would delete 30-day portal sessions after two idle hours. A separate table cleaned only by portal requests (which carry the 30-day lifetime) avoids it, and it keeps client sessions out of the table the agency app reads. Spike S1 (B12) proves it.

### Migrations: schema only, locks

Six `create table` migrations (`brand_portals`, `client_people`, `client_login_codes`, `client_invitations`, `client_devices`, `portal_sessions`), each starting with `SET LOCAL lock_timeout = '5s'` on PostgreSQL, one transaction each, `down()` drops. **No existing table is altered; no row moves; no data command.** Expected locks, to be **measured** on a synthetic PostgreSQL database with rows in the live tables and written to `pl-4-1-migration-rehearsal.md` (as the PL-3.3 rehearsal did; **none of these numbers is measured yet**):

| Migration                                                    | Locks on a live table (expected)                                                         |
| ------------------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| `brand_portals`                                              | SHARE ROW EXCLUSIVE on `agencies`, `brands` (foreign keys): writes wait, reads do not    |
| `client_people`                                              | SHARE ROW EXCLUSIVE on `agencies`, `brands`, `users`                                     |
| `client_login_codes`, `client_invitations`, `client_devices` | SHARE ROW EXCLUSIVE on `agencies`, `brands`, `users` (invitations) and on the new tables |
| `portal_sessions`                                            | none (no foreign keys)                                                                   |

Migrations are frozen after the first merge (checklist item 4).

---

## B2. Authentication design

### The pieces

- **Guard `web_portal`:** Laravel's session guard, provider `client_people` (Eloquent, model `ClientPerson`, which implements `Authenticatable` with no password and no remember token). Two additive blocks in `config/auth.php`. **Not added to `config('sanctum.guard')`, not given a token driver, `ClientPerson` has no `HasApiTokens`.**
- **Door by path.** A new middleware `UsePortalSession`, prepended globally next to `UseAdminSessionCookie` (`bootstrap/app.php:89`), applies when the path starts with `api/v1/portal` and, for the CSRF preflight, **its own route `api/v1/portal/csrf-cookie`** (no Origin sniffing). It sets, for that request only: `session.cookie` = `catalyst_portal_session`, `session.table` = `portal_sessions`, `session.lifetime` = 43200 minutes (30 days), and makes sure Sanctum's stateful pipe or an explicit session stack (start session, CSRF check) is in place exactly once. **Cookie path stays `/`**: a narrower path would hide the XSRF cookie from the SPA's own pages. The agency app and the portal can both have cookies on one host; the **name chosen by the path** is the isolation, not the host (production hosting is not read: the API answers at `platform-api.catalyst-growth.com` per the uptime monitor, the app at `platform.catalyst-growth.com`).
- **Cookie:** `HttpOnly`, `Secure` outside local, `SameSite=Lax`, encrypted (the default cookie encryption). Session id regenerated at sign-in.
- **CSRF:** the same Laravel CSRF as the other SPAs, on every state-changing portal request including sign-out and the two public POSTs (the SPA calls `portal/csrf-cookie` first). CORS lists the portal origin with credentials only if the portal is served from another origin (B7).
- **Per-request check, the middleware `portal.access`,** after `auth:web_portal`, on every portal route that needs a session:
  1. the person exists, is not erased, and has status `active`;
  2. the device row (id kept in the session) exists, is not revoked and has not passed `expires_at`;
  3. the brand exists and is not archived or deleted, and the agency is not suspended (the staff login refuses a suspended agency, `AuthService.php:392`; the check used there is read at Stage 1 and reused);
  4. `PortalEnabled::active()` (B8).
     On any failure it ends the session and answers **401 with the same neutral body**. It then sets `ClientPortalContext` (person, brand, agency) and the `TenancyContext` agency id, so `BelongsToAgency` scopes read the right tenant.
- **A client cannot choose a brand.** After sign-in no portal route accepts a brand, agency or person id from the client. Controllers read only `ClientPortalContext`. The only key in a path is the public `{key}` of the **public entry endpoints** (B4), which never use a session.

### How a client session reaches only portal routes of its brand

1. **By construction.** A client session lives in `portal_sessions` under `catalyst_portal_session` and is read only on `api/v1/portal/*`. On every other path the middleware does not swap the cookie, so the three existing guards read `catalyst_main_session` or `catalyst_admin_session` (their own tables) or a bearer token (`ClientPerson` has none). A portal cookie sent anywhere else is an unknown cookie.
2. **By test, for all routes, not a sample.** B10 gate G2: a test builds the list from `Route::getRoutes()` (every route the router knows, including `web`, Horizon, `sanctum/csrf-cookie`, `up`), takes every route that is **not** under `api/v1/portal`, and sends it a request carrying a **valid, active client session** presented four ways: (a) under `catalyst_portal_session`; (b) the same id under `catalyst_main_session`; (c) under `catalyst_admin_session`; (d) as a bearer token. Dummy ids fill the route parameters. Assertions: every route that has any `auth*` middleware answers **401** in all four (the guard did not recognise the person: not 403 and not 404, which could mean "recognised and refused" or "binding failed first"; authentication runs before route binding); every route with **no** auth middleware is in a pinned **public allowlist with a reason** (login, sign-up, reset, webhooks, previews, ping, health) and answers exactly what an anonymous request answers. **A route that is in neither group fails the test**, so a new route cannot appear unclassified. It is a single test file, no database beyond the app's own.
3. **Structural pins.** No existing route's middleware names `web_portal` or `portal.*`; every route under `api/v1/portal` is in an explicit **portal route table** (pinned like the wave and strategy tables) with its policy line, and every non-public one carries `auth:web_portal` and `portal.access`; `config('sanctum.guard')` is unchanged; no `auth:sanctum`.
4. **Brand isolation.** A client of brand A against anything of brand B or another agency answers 404 (portal routes read only the context; a test sends a session of A to every portal route with ids of B in every position it can be sent).

### Refusing agency and creator sessions on portal routes

The portal door reads only `catalyst_portal_session`. An agency or creator session cookie (`catalyst_main_session`), an admin cookie, or a creator bearer token on a portal route finds no portal session: **401**. A test sends each of the three to every portal route.

### Sign-out and "Remove access"

- **Sign-out** (`POST portal/sign-out`): the device row gets `revoked_at` and `revoke_reason = signed_out`, the session row is deleted and the cookie expired.
- **Remove access** (staff), in **one transaction**: person status to `removed`, `removed_at`, `removed_by_user_id`; every device row revoked (`access_removed`); the matching `portal_sessions` rows deleted; every live code voided; every invitation revoked. **The effect is immediate because of the per-request check above (status is read on every request), not because of the cleanup**; the deletes are hygiene. A test opens a session, removes access, and the very next request is 401, including a request already built before the removal (state is read at the start of the request, and the check is also re-run on any later portal write added in PL-5).
- **Flag off:** portal requests answer the neutral 404 and no session is touched; people, devices and sessions are kept so turning the flag on again restores access.

### Codes (the rulings, made exact)

- 6 digits from `random_int`, shown as typed (no space).
- **Stored as `HMAC-SHA256(key = a key derived from `app.key` for this purpose, message = code_id | code)`**, never the code. A 6-digit code has only a million values, so a plain hash would be cracked in a blink by anyone who read the table; the server-side key is what makes "stored hashed" mean something. A slow hash (bcrypt) would add nothing against a million values and would make guessing floods a CPU attack on us. Compared with `hash_equals`.
- Valid **10 minutes**, **single use** (`consumed_at` set by `UPDATE ... WHERE consumed_at IS NULL` inside a row lock; two simultaneous correct entries: one wins), **5 wrong attempts per code** (the sixth fails even with the right code), then the code is dead and a new one must be asked for. A new request voids the previous live code.
- **Request limits** (the same for listed and unlisted addresses, so a limit never reveals a list): per `(brand, hash of typed email)` 1 per minute and 5 per hour; per IP 10 per 10 minutes; per brand 200 per hour. Suppressed requests still answer the same neutral success.
- **Wrong-attempt limits across codes** (an attacker cannot just keep asking for fresh codes): per person 10 wrong in a rolling hour blocks code sign-in for one hour; 20 wrong in 24 hours blocks it for 24 hours (`locked_until`); per IP 30 wrong per 10 minutes. At most 20 guesses a day against one person: about 0.002 percent a day against a million values. The block affects **code sign-in only**; the personal button link and a remembered browser keep working, and staff can resend a link. A staged lock is a small denial-of-service by someone who knows the email; I accept that against being guessable (B3), and the agency list shows "Locked" with the time.
- The check for an address that is not on the list does the same work (a dummy HMAC compare and the same number of queries), and answers the same words, so neither the body nor the work differs (tested by query count; timing is not asserted in milliseconds).

### The invitation button

- Token: 32 random bytes, base64url, stored as `sha256` in `client_invitations`. Valid 7 days, **single use**, tied to one person and one brand, revoked by Remove access and by a resend.
- URL shape: `https://<portal>/b/<key>/join#t=<token>`. **The token is in the fragment.** It never reaches the server on the page load, an access log, a `Referer` header or Sentry's request URL (the scrubber strips query strings and fragments but **not paths**; a token in a path would be in Sentry). The portal page reads it, clears it from the address bar (`history.replaceState`), and sends it in a **POST body**.
- **Two steps, so a link preview or a mail scanner cannot use it up:** `POST portal/invitations/inspect` (reads, never consumes: says whether the link is usable and which brand) and `POST portal/invitations/accept` (consumes, signs in). The landing page calls `inspect` on load and shows a one-button page; the button calls `accept`. A scanner or a WhatsApp preview fetches the HTML and cannot click. Open question 2 asks whether to drop the click (automatic sign-in on load), which a scanner that runs scripts could consume.
- After a successful accept the person is `active`, one device row exists (`method = invitation_link`), the cookie is set.

---

## B3. Threats and answers

| Threat                                                              | What an attacker does                                                                                   | Answer in this design                                                                                                                                                                                                                                                                                                                                                                       | How it is tested                                                                                                                            |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| **Guessing codes**                                                  | Types random 6-digit codes for a known email                                                            | 5 tries per code; 10 per hour then a 1-hour block; 20 per 24 hours then a 24-hour block; per-IP cap; HMAC storage with a server key; 10-minute life. About 20 guesses a day at most                                                                                                                                                                                                         | Frozen-clock tests of each limit (sixth try fails with the right code; block lifts on time)                                                 |
| **Flooding a mailbox with codes**                                   | Requests codes for a victim's address again and again                                                   | 1 per minute and 5 per hour per address, 10 per 10 minutes per IP, 200 per hour per brand, all answering the same neutral message; the mail is built by a queued job, so the request does no variable work; one live code at a time                                                                                                                                                         | Limits tested for listed and unlisted addresses with identical responses                                                                    |
| **Finding out which emails have access**                            | Types addresses and watches the page                                                                    | Same status, body, headers and number of queries for listed, unlisted, removed and erased addresses, for both "ask for code" and "check code"; limits keyed on the typed address, not on the list; the mail is the only difference and goes to the listed mailbox                                                                                                                           | Response-equality and query-count-equality tests                                                                                            |
| **A forwarded invitation email**                                    | The person forwards the email; someone else clicks                                                      | The link is single use: the first click wins, a second click finds a used link. **Residual risk, stated plainly:** like any sign-in link, whoever clicks first is in. Limits it: 7 days, staff see "last sign-in" and can Remove access at once; the email says it is personal and works once                                                                                               | Single-use and expiry tests                                                                                                                 |
| **A reused or leaked invitation link**                              | Reuses a link after use, after expiry, after removal or after a resend; or finds it in a log            | Used, expired, revoked: all the same "this link no longer works" page; the token is stored hashed, never in a path, query string, log or Sentry event (fragment plus POST body)                                                                                                                                                                                                             | Tests for each state; a canary-string test across audit, log and Sentry (B10 G11)                                                           |
| **Link previews and mail scanners consuming a one-time link**       | WhatsApp, Outlook Safe Links and similar fetch the URL                                                  | Fetching the URL gets only static HTML (the token is in the fragment, which is not sent); consumption needs a POST from the page after a click (`inspect` never consumes). The portal address itself carries no token and is safe to preview                                                                                                                                                | A test that `inspect` and a GET never change a token; Playwright proof that load alone does not sign in                                     |
| **Session theft**                                                   | Steals the cookie                                                                                       | `HttpOnly`, `Secure`, `SameSite=Lax`, encrypted, 30 days absolute (not extended by use), regenerated at sign-in; only read on portal paths; Remove access and sign-out end it at once; nothing in PL-4.1 can change data (read-only), and PL-5 will have to decide extra checks for approvals. No IP binding (phones change networks)                                                       | Expiry at day 31, sign-out, removal tests                                                                                                   |
| **Same email on two brands or two agencies**                        | One person invited by two agencies, or to two brands                                                    | Independent rows, independent codes and sessions, no shared identity, no "choose your brand" screen, so neither page ever reveals the other membership                                                                                                                                                                                                                                      | Test: codes, sessions and removal of one do not touch the other                                                                             |
| **An email that also belongs to an agency user or a creator**       | Uses a staff or creator address as a client address, or the reverse                                     | Client people are never matched against `users`: no privilege flows either way. A staff browser can hold both cookies; the path decides which is read. Signing in at the portal does not create or change a user; a staff session on a portal route is 401                                                                                                                                  | Matrix tests (staff and creator sessions on portal routes); a staff address added as a client person works as a client only                 |
| **An agency user from another agency managing this brand's people** | Calls the client-access endpoints for a brand or person of another agency                               | `tenancy.agency` gives 404 without a membership in the agency in the URL; the brand must belong to that agency (404); the person is looked up by agency, brand and ulid (404)                                                                                                                                                                                                               | Cross-agency test over every client-access route                                                                                            |
| **A same-agency staff member who may not manage**                   | `agency_staff` tries add, remove, resend, erase                                                         | 403 from the policy; list and copy link are allowed to every role                                                                                                                                                                                                                                                                                                                           | Role table test (B8)                                                                                                                        |
| **Case and Unicode tricks in emails**                               | `Anna@X.com`, `ａnna@x.com`, a lookalike letter, a trailing space, a newline, `a@x.com,b@y.com`, `+tag` | One `normalise()` used for add and sign-in: trim, Unicode NFKC, lowercase, the domain to ASCII (IDN); do **not** strip dots or `+tags`. Reject control characters, spaces, `<>,;"` and more than one `@`, longer than 320. **The code is only ever sent to the stored address, never to the typed one**, so a trick that maps a typed address onto a listed one reaches only the real owner | Table test of 25 inputs: equal ones match, different ones do not, hostile ones are refused; a test that the mail goes to the stored address |
| **Timing differences**                                              | Measures response time for listed against unlisted                                                      | The request that asks for a code does no list lookup before answering (a queued job does it); the check does the same queries and one HMAC compare for every address                                                                                                                                                                                                                        | Query-count equality (milliseconds are not asserted)                                                                                        |
| **Cross-site request forgery**                                      | A page makes the client's browser POST                                                                  | Laravel CSRF on every state-changing request; `SameSite=Lax`; CORS only for the portal origin                                                                                                                                                                                                                                                                                               | A POST without the token is 419                                                                                                             |
| **Script in a name or brand text**                                  | A name like `<script>` shown in the list or an email                                                    | Rendered as text in Vue; Blade escapes in mail; the email does not contain the person's name at all                                                                                                                                                                                                                                                                                         | Hostile-string test as in PL-3.2                                                                                                            |
| **A hostile agency user uses the invitation as spam**               | Adds many victims                                                                                       | Admin or manager only; 30 invitations per brand per hour, 200 per agency per day; the mail contains no staff-typed free text except the brand and agency names                                                                                                                                                                                                                              | Limit tests                                                                                                                                 |
| **Account takeover through the personal link of a removed person**  | Uses an old link after removal                                                                          | Revoked in the removal transaction and refused again by the per-request status check                                                                                                                                                                                                                                                                                                        | Removal tests                                                                                                                               |
| **Rate limits seeing the wrong IP**                                 | A proxy makes everyone one IP, or lets a client forge it                                                | Trusted-proxy configuration must be right; **not read**: on the must-confirm list (B13)                                                                                                                                                                                                                                                                                                     | Confirmation, not a test                                                                                                                    |

---

## B4. The portal address

- **Shape:** `https://<portal host>/b/<public_key>` where `public_key` is the random 16-character base32 key of `brand_portals` (no brand id, ulid, slug or name in it). **"Copy link" copies exactly this address and nothing else:** no token, no email, no person, nothing a staff member can leak by pasting it into WhatsApp.
- **The entry call:** `GET portal/entry/{key}` answers `{ available: true, brand: { name, logo, default_language } }` or **one uniform 404** for every other case: unknown key, a flag off (any of the four), an archived brand, a suspended agency, a brand with no active or invited people. The page shows the neutral "This page isn't available" for all of them, so the page cannot be used to learn which of those it is. Throttled per IP.
- **What the signed-out page shows, and why it is safe:** the Catalyst mark, the brand's name and logo, one email field and a sentence in plain words ("Type the email address you were invited with. If it has access, we send you a code."). Nothing else: no agency name, no list of people, no count, no content. It is safe because the address is meant to be shared (ruling), the brand name is what the person already knows, and it gives no way to tell who is on the list. **The one thing it does give anyone holding the address is that this brand uses Catalyst**; that is inherent to a shareable address and accepted. The key can be reset later if ever needed (the table has room for a new key; no reset action is in PL-4.1).
- **Another brand's key** or a removed brand: the neutral page. A signed-in person who opens another brand's address sees that brand's sign-in page (their session is not used there).
- `brands.client_portal_enabled` (reserved, unused) is **left unused** in PL-4.1: a brand's portal is available when it has the key row and the flags are on. The column is not touched.

---

## B5. Emails

Two new markdown mailables in a new `app/Modules/Portal/Mail/`, queued like every other mailable, rendered with the existing theme. All strings in `apps/api/lang/<locale>/portal.php` in **24 locales with a real machine-translation baseline** (the standing rule: new keys never ship with English in the flaky ten); parity tests cover them; native speakers read them in PL-10.

**Invitation** (subject: "You can now see {brand} on Catalyst")

> Hello,
> {agency} has given you access to the {brand} portal on Catalyst. This is where they share their work with you.
> **[Open the portal]** (this button signs you in)
> The button is only for you, works once and stops working on {date}. If it has stopped, open {portal address}, type this email address and we will send you a code.
> If you were not expecting this, ignore this email. Nothing happens unless you open it.

**Code** (subject: "Your sign-in code for {brand}"; **the code is in the body, never the subject**, because subjects show on lock screens)

> Your code is **123456**.
> It works for 10 minutes and only once. If you did not ask for it, ignore this email: nobody can sign in without the code.

Neither mail contains the person's name or a staff name (nothing typed by staff except the brand and agency names, escaped).

- **Which language:** the person's `preferred_language` if set; else the **brand's `default_language`** (`char(2)`, validated against the 24 locales); else `en`. Today no mail picks a language from a brand: the agency invitation has no `->locale()` at all (renders in the worker's default, inventory A4) and the prospect creator invitation always sends `en`; **I do not change those**. In the portal the person can pick a language; it is stored on the row.
- **Sender and reply-to; configuration for production, no values here:** `PORTAL_MAIL_FROM_ADDRESS` and `PORTAL_MAIL_FROM_NAME` (fall back to the existing `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`), `PORTAL_MAIL_REPLY_TO_ADDRESS` (optional; there is no reply-to anywhere today), `FRONTEND_PORTAL_URL` (the portal's public base address, used to build the links; beside the existing `FRONTEND_MAIN_URL` and `FRONTEND_ADMIN_URL`), and the production mail provider's settings that already exist (`MAIL_MAILER` and the provider keys). The sender domain needs SPF, DKIM and DMARC and a bounce path; **which provider and domain production uses was not read** (B13).
- **Non-production guard (ruling).** In every environment where `APP_ENV` is not `production`, mail to a client person is sent through a dedicated mailer `portal_catcher` (SMTP to `PORTAL_MAIL_CATCHER_HOST` and `PORTAL_MAIL_CATCHER_PORT`, defaults `127.0.0.1` and `1025`: the Mailhog service), never through the default mailer. Defence in depth: a `MessageSending` listener **cancels** any message to a client person's address that is not on the `portal_catcher` (or `array`, in tests) mailer outside production. Today nothing redirects mail outside production (inventory A4), so this is new. Tests: the mailer chosen per environment; the listener cancels a message sent through the default mailer; production uses the configured mailer. Staging needs a catcher too (B13).
- **Nothing is sent when the action rolls back.** Mail and the job that builds it are dispatched in `DB::afterCommit(...)`, never inside the transaction (a queue connection of `sync`, as in tests, would otherwise send before a rollback). Test: add person, then force the transaction to fail, then assert nothing queued and nothing in the catcher. Same for resend and the code request.
- **How the person has no account yet:** there is no user and no placeholder row (unlike the prospect creator invite); the mail goes to the stored address of the `client_people` row.
- **Worker dependency:** the code mail is only as fast as the queue worker (default queue; the runbook has one worker). If the worker is down no code arrives; the page's message does not promise a time. On the must-confirm list.

---

## B6. Agency web: "Client access" on the Brand page

**Where:** `apps/main/src/modules/brands/pages/BrandDetailPage.vue`, in the side column, after `BrandClientFilesPanel` and `BrandWavesPanel` (inventory A3). New component `BrandClientAccessPanel.vue`.

**What it holds** (every control from the design system; **no frame exists**, so it is named "built from the design system" and gets no difference table):

| Piece                  | Behaviour                                                                                                                                                                                                                                                  |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Heading and one line   | "Client access", "People at {brand} who can view what you share."                                                                                                                                                                                          |
| Portal address row     | The address (read-only text) and **Copy link**. Visible to every agency role. Before the first person is added: "Add a person to get the portal address." (the key is created with the first person)                                                       |
| List                   | One row per person: name, email, a status chip (**Invited**, **Active**, **Access removed**), **Last sign-in** ("Never" or a date), and "Locked until ..." when a block is on. Visible to every agency role (assumption, listed under "Assumptions" below) |
| Add person             | Button (admin and manager) opens a dialog: name, email. "Add and send invitation". Validation message under each field; the email is checked with the same `normalise()` rules; a duplicate on the brand says "This address is already on the list."       |
| Resend                 | Row action (admin and manager): "Send a new email". Replaces the earlier link. On a removed person it reads "Give access again" and puts them back to Invited                                                                                              |
| Remove access          | Row action (admin and manager) with a confirmation: "{name} will be signed out right away. Their link and codes stop working."                                                                                                                             |
| Delete person          | Row action on a removed person, **admin only**, typed confirmation: erases the name and email (B9). Open question 3                                                                                                                                        |
| Empty and error states | "No one has access yet." with the Add button; an error row with a retry                                                                                                                                                                                    |

**Wide and narrow:** at wide widths a table inside the panel; at 390 px each person is a stacked card with the actions in a menu (the pattern PL-1.2 and PL-3 used; tech-debt rows 57 and 68 show the agency shell has known narrow issues, so the build is opened at 390 px in a real browser before the walk, per §4.2).

**Unchanged with the flag off:** the panel is added through a **zero-or-one `v-for`**, exactly as `sideColumns` does (`BrandDetailPage.vue:25-28`), so with `features.portal` false the page has **no new node and no comment node**. `features.portal` is an additive key in `UserResource`, true only for agency-side users when `PortalEnabled::active()`. Tests pin the three states that matter: everything off; waves on and portal off (must equal the PL-3 close page); portal on. The walks (126 and 146) must be identical, and this is the first chunk where a flag-on walk of the Brand page is added to the record.

**Strings:** about 40 new keys in `app.json`, all 24 locales, real MT baseline.

---

## B7. Portal web

**Where it lives.** Recommended: **its own app, `apps/portal`** (a new workspace package), for these reasons, each from the inventory (A6): the creator Capacitor app builds `apps/main/dist` and has no way to leave a route area out, so a portal inside `apps/main` ships in the creator app; a route area also enters the creator walk set ("every non-agency route") and changes its count; and it makes the agency guards learn a third kind (`requireAgencyUser` passes a `brand_user` into the agency shell). A separate app costs a CI job, a port (5175), a Sentry DSN, a hostname and the production CORS and stateful-domain entries, and it **cannot import agency components**: PL-4.2's read-only views need new components anyway (the strategy ones are editors), and shared pieces move into `packages/ui`. **Cost of changing later: high** (routes, CI, hosting, the walk set). Open question 1.

Whichever is chosen: the portal is **not in the creator app build**. With `apps/portal` this is true by construction (a test in `apps/main` fails if `apps/main` imports anything from the portal or names a portal route; the app-link allow-list stays `/creator/*`, so a portal link never opens the creator app).

**Pages (all "built from the design system", except the header):**

| Page               | Path                    | Content                                                                                                                                                                                                                           |
| ------------------ | ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Entry / sign-in    | `/b/{key}`              | Brand logo and name, an email field, "Send me a code". Then the code step: six boxes (or one field), "Use a different email", "Send a new code" (disabled during the cooldown, same wording whether or not the address is listed) |
| Invitation landing | `/b/{key}/join#t=...`   | "{brand} has been shared with you." One button "Open the portal". Used or expired or removed: "This link no longer works. Type your email to get a code." with the entry form                                                     |
| Signed-in shell    | `/b/{key}/home`         | **The header from the frames** (below) and a calm empty state: "Nothing has been shared yet." and "Your Catalyst team will share work here."                                                                                      |
| Neutral page       | any unavailable address | "This page isn't available."                                                                                                                                                                                                      |
| Sign-out           | menu item               | back to the entry page                                                                                                                                                                                                            |

**The header** is built from `ClientPortalTopBar` (frame node `245:77`, read for this plan): 72 px high, `--color-bg-sidebar`, 1 px bottom border, 32 px side padding, the Catalyst mark, the "x", the brand tile (32 px, radius 8) and "{brand} portal", then the tabs, then the right side. For PL-4.1 only: **no bell** (notifications are PL-5) and **only the tab that exists** ("Home", underlined); the other four tabs of the frame (Strategy & scripts, Ads, Files, Team) appear when their chunk delivers content, so there is no dead tab (open question 5). The avatar shows initials from the name and the menu has **Language** and **Sign out**. A difference table (frame against built, VISUAL or FUNCTIONAL) goes into the review file as Ruling 10 requires, for the header only; the screens with no frame are named as built from the design system. The market switcher and "languages shown" of the brief are page content in the frames and belong to PL-4.2.

**Language:** stored choice, else the browser language if it is one of the 24, else the brand's `default_language`, else `en` (signed-out pages in the existing apps ignore the browser language; the portal's first visit is always signed out, so it does not). 24 locales, new `portal` namespace, real MT baseline.

**Not in the creator app:** also no `apps/main` route, no `UserResource` shape change for clients (a client never gets `/me`; the portal has `portal/me`).

---

## B8. Endpoints, policies by role, tenancy, flags

### The flag

`portal_enabled`, default off, class `Portal/Features/PortalEnabled.php`. **Active only when waves, strategy and creators_scripts are active too:** `PortalEnabled::active()` reads its own flag first, then `CreatorsScriptsEnabled::active()` (which already includes waves and strategy), the same short-circuit the existing flags use, so "off" costs one read. Listed in `AdminFeatureFlagController::FLAGS`, `SetFeatureFlagController::ALLOWED_NAMES`, `docs/feature-flags.md` and `UserResource` (`features.portal`, agency side only). The four partial states (each of the four prerequisites off in turn) are tested.

### Agency side (routes under `agencies/{agency}/brands/{brand}/client-access`, middleware `auth:web`, `tenancy.agency`, `tenancy`)

| Route                                                                 | admin | manager | staff | other agency | other brand | any flag off |
| --------------------------------------------------------------------- | ----- | ------- | ----- | ------------ | ----------- | ------------ |
| `GET .../client-access` (people list and portal address)              | yes   | yes     | yes   | 404          | 404         | 404          |
| `POST .../people` (add and invite)                                    | yes   | yes     | 403   | 404          | 404         | 404          |
| `POST .../people/{person}/invitations` (resend, give access again)    | yes   | yes     | 403   | 404          | 404         | 404          |
| `DELETE .../people/{person}` (remove access)                          | yes   | yes     | 403   | 404          | 404         | 404          |
| `POST .../people/{person}/erase` (delete person; removed people only) | yes   | 403     | 403   | 404          | 404         | 404          |

The flag check (`flagOff()` returning the standard 404) runs first, before the policy and before the body is read; the policy is a new `ClientAccessPolicy` using the accepted membership and `CurrentAgencyRole` (never `users.type`, as `CreatorPolicy` insists). The person is always looked up by `(agency_id, brand_id, ulid)`. Writes take the brand's row lock so two staff adding the same address cannot both succeed (the unique key is the real guard; PostgreSQL test). Every route is added to the route table test.

### Portal side (prefix `api/v1/portal`; cookie `catalyst_portal_session`)

| Route                                       | Session                        | Notes                                                                                    |
| ------------------------------------------- | ------------------------------ | ---------------------------------------------------------------------------------------- |
| `GET csrf-cookie`                           | none                           | own preflight                                                                            |
| `GET entry/{key}`                           | none                           | B4; uniform 404                                                                          |
| `POST entry/{key}/code-requests` `{email}`  | none                           | always the same neutral 202; throttled                                                   |
| `POST entry/{key}/sessions` `{email, code}` | none                           | one generic failure for every wrong, expired, unknown, blocked or removed case; signs in |
| `POST invitations/inspect` `{token}`        | none                           | never consumes                                                                           |
| `POST invitations/accept` `{token}`         | none                           | consumes once, signs in                                                                  |
| `GET me`                                    | `web_portal` + `portal.access` | person (name, initials, language), brand (name, logo), nothing else                      |
| `PATCH me` `{language}`                     | same                           | the one write in PL-4.1                                                                  |
| `POST sign-out`                             | same                           |                                                                                          |

Limiters (new, named, in the portal provider, neutralisable in tests like the existing ones): `portal-entry`, `portal-code-request`, `portal-code-verify`, `portal-invitation`. Flags: any of the four off, the portal answers the neutral 404 (entry and every other call) and the page shows the neutral page.

New in existing production files (each additive, each listed in B13): `config/auth.php` (guard, provider), `bootstrap/app.php` (the prepend and two aliases), `UserResource` (the key), `AdminFeatureFlagController`, `SetFeatureFlagController`, `AuditAction` and its test, `AuditPayloadKeys`, `ErasureRegistry`, `Selections`, `Steps`, `config/mail.php` (the `portal_catcher` mailer), `config/cors.php` or env (the portal origin if separate).

---

## B9. Audit, Erasure, Sentry

### Audit actions (literal payload keys; ids and codes only; never a name, an email, a code or a token)

Client people are **not** an `Audited` model (that trait would copy `email` and `name`). Each call is a literal array. Client actors are written with `actor_type = 'client_person'` and `actor_id` = the person id (the column is a plain integer with no foreign key; checked); staff actions have the staff user as actor and the person as the subject (`subject_ulid`).

| Action                          | Actor         | Payload keys                                                                              |
| ------------------------------- | ------------- | ----------------------------------------------------------------------------------------- |
| `client_person.added`           | staff         | `client_person`, `brand`                                                                  |
| `client_person.invitation_sent` | staff         | `client_person`, `invitation`                                                             |
| `client_person.reinvited`       | staff         | `client_person`, `invitation`, `was_status`                                               |
| `client_person.access_removed`  | staff         | `client_person`, `brand`, `sessions_ended`, `codes_voided`                                |
| `client_person.erased`          | staff         | `client_person`, `brand`                                                                  |
| `client_person.signed_in`       | person        | `client_person`, `brand`, `method`, `device`                                              |
| `client_person.signed_out`      | person        | `client_person`, `device`                                                                 |
| `client_person.sign_in_failed`  | none (system) | `client_person`, `failure` (`wrong_code`, `expired_code`, `too_many_attempts`, `blocked`) |
| `client_person.sign_in_blocked` | none (system) | `client_person`, `window` (`hour`, `day`)                                                 |

Failures are written **only for a person who exists on that brand's list**; an unknown address writes nothing (it would be a way to fill the audit table and would differ between listed and unlisted). The rate limiters cover the flood. Copying the portal address is **not** audited (it is not a state change and not a secret). The feature-flag toggle is already audited.

Every payload key is decided in `AuditPayloadKeys.notPersonalKeys()` as ids and enum words; none is scrubbed or kept for a person. Registered in `AuditActionEnumTest`'s list; `AuditPayloadKeysGuardTest` is the gate.

**IP and user agent.** `AuditLogger` always fills them from the request and null cannot suppress them. For client sign-in events they are useful (a stolen link used from far away). Plan: **keep them on the audit row** and add an audit scrub predicate `S6` (actor is a client person: null `ip` and `user_agent`, and for subject rows nothing else to remove) to the erasure of a client person. No IP is stored in any `client_*` table.

### Erasure decisions

Every new table is classified in `ErasureRegistry` (the registry test fails otherwise): `client_people` is a column-level rule (`name` and `email` and `email_normalized` anonymised; the foreign keys to `users` declared in `refs`); `client_login_codes`, `client_invitations`, `client_devices`, `portal_sessions` are `ERASE-ROW` (deleted with the person); `brand_portals` is `N/A` (no person data). **Erasure of a client person** is a new subject kind, run by the admin-only "Delete person" action (a removed person only) and by an artisan command like the creator one: replace `name` with `[erased]` and `email` and `email_normalized` with `erased-<ulid>@erased.invalid`, set `erased_at`, delete the person's codes, invitations, devices and sessions, and apply `S6`. Other people on the brand are untouched (a test with a second person as the control, as `WaveScriptDecisionErasureTest` does). Logs and the queue hold no email by design.

**What "Remove access" keeps:** the row with name and email (so staff see who was removed and can give access again) until an admin deletes the person. Open question 3 asks whether that is the wanted default.

**The PL-2.3 and PL-3.3 "client name" free text (report only):** it stays "the name staff typed for a contact", is not linked to `client_people` and is **not touched** when a person is erased (it is the agency's record; the privacy sentence for it is still open, row 48 (a)). PL-5, when a client person decides for themself, adds a client-person id to the decision tables; a name snapshot kept there will be personal data and must be nulled by erasure. The registry reasons for these tables ("PL-4 decides how the name links to a real client user") are updated to say so, in Stage 1.

**Privacy text for Jordan** (not written here): a sentence for client people (name and email kept by the agency to give access; sign-in records; codes and links are deleted when used or after expiry; removal and deletion by the agency; the audit trail keeps ids only), plus the open row-48 sentence.

### Sentry and logs

- Server: `SentryUserContext` uses the guards `web_admin`, `web`, `creator_app` only, so a portal request has **no user, no email, no IP attached**; the new guard is **not added** to it, and no `UserType` case is added (so its `match` is not touched). The scrubber already drops request data, cookies and query strings. **The gap it leaves is the URL path:** tokens are never in a path (B2), and the public `key` is not secret. Exception messages must not interpolate an email or a code; the portal code never does, and a test throws inside each portal action and asserts the captured event holds neither.
- A tag `surface = portal` is added so portal errors can be told apart (no user data in it).
- SPA (`apps/portal`): its own Sentry client built from the same mirrored client, **`Sentry.setUser` is never called**, `sendDefaultPii: false`, no replay, own DSN; breadcrumbs for history and fetch only, with the fragment removed before the app starts so the token is not in the first navigation breadcrumb.
- Logs: no `Log::` call in the portal module takes an email, a name, a code or a token (ids and ulids only); a test with a canary string checks the log output.

---

## B10. Tests and break-reverts, per gate

Rules: no full suite runs locally (§4.1); locally only the files of this chunk plus the `Audit`, `Erasure` and `Tenancy` folders on SQLite and on PostgreSQL by file; the database name is printed before every run; PostgreSQL only in a throwaway database **`pl41_test`** created in the local container, files run by name with `DB_CONNECTION=pgsql` for that command only, then dropped and the `DB_*` variables unset; the `catalyst` database is never touched; no flag is written outside a throwaway database. CI runs everything.

| Gate                                              | What is proved                                                                                                                                                                                                                                                                                                                                                         | Break-revert (mutate, watch the right test fail, revert)                                                                                      | Local                                                                                                         | CI                 |
| ------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- | ------------------ |
| **G1 Flag**                                       | each of the four flags off in turn: every client-access route 404, no row and no mail written; portal neutral 404; `features.portal` false; partial states                                                                                                                                                                                                             | make `PortalEnabled::active()` ignore waves; skip `flagOff()` on one route                                                                    | by file, SQLite                                                                                               | all                |
| **G2 Every existing route refuses a client** (B2) | the route walk in four presentations, the public allowlist, "unclassified route fails"                                                                                                                                                                                                                                                                                 | add `web_portal` to an existing route's guard list; add an unclassified route; remove the 401 by making `auth:web` accept the portal provider | by file, SQLite (one file)                                                                                    | all                |
| **G3 Portal route table and isolation**           | every portal route in the pinned table with its middleware; client of A against B's ids: 404                                                                                                                                                                                                                                                                           | drop `portal.access` from one route; let `me` read a brand id from the request                                                                | by file                                                                                                       | all                |
| **G4 Codes**                                      | 6 digits, HMAC in the DB (the plain code is not in any column), 10 minutes (frozen clock), 5 wrong tries (sixth fails even if right), single use, one live code, request limits, wrong-attempt blocks, response and query-count equality for listed, unlisted, removed, erased                                                                                         | store the plain code; allow 6 tries; skip the void on re-request; key the limiter on list membership                                          | by file, SQLite                                                                                               | all                |
| **G4p Code races (PostgreSQL)**                   | two simultaneous correct entries: one session; unique `(brand_id, email_normalized)` under two simultaneous adds; the SQL contains `for update`                                                                                                                                                                                                                        | remove `FOR UPDATE`; remove the unique index                                                                                                  | **by file on `pl41_test`**                                                                                    | Pest on PostgreSQL |
| **G5 Invitation link**                            | single use, 7-day expiry, revoked by removal and resend, `inspect` and GET never consume, used, expired and revoked look the same, token only as `sha256`                                                                                                                                                                                                              | make `inspect` consume; accept an expired link; skip the revoke on removal                                                                    | by file                                                                                                       | all                |
| **G6 Sessions and removal**                       | day 29 works, day 31 refused (frozen clock); a new browser has no session; sign-out ends the device; **removal with a live session: the next request is 401**; codes and links void; the `portal_sessions` row is gone; the cookie, table and lifetime are swapped for one request and **not leaked to the next**                                                      | remove the status check in `portal.access`; delete only the session and not revoke devices; leave the session lifetime at 120 minutes         | by file                                                                                                       | all                |
| **G7 Email handling**                             | the 25-input table; the mail goes to the stored address; same address on two brands and two agencies is independent; a staff or creator address changes nothing                                                                                                                                                                                                        | normalise differently on add and on sign-in; send to the typed address                                                                        | by file                                                                                                       | all                |
| **G8 Policies by role**                           | the table in B8, including `agency_staff` 403 on every write and 200 on list and address; other agency 404; other brand 404; the person under another brand 404                                                                                                                                                                                                        | let staff add; look the person up by ulid alone                                                                                               | by file                                                                                                       | all                |
| **G9 Audit**                                      | the nine actions with exactly their literal keys; no row written for an unknown address; a **canary test**: a person named `ZZ-Canary-Name` with a canary address goes through every flow and no `audit_logs` row (any column), log line or captured Sentry event contains the canary                                                                                  | add `email` to a payload; log the typed email                                                                                                 | by file **plus the `Audit` folder**                                                                           | all                |
| **G10 Erasure**                                   | registry schema test passes; erasing person A empties `name` and `email`, deletes codes, invitations, devices and sessions, scrubs the audit IP, leaves person B untouched; a removed-only rule; `ErasureSelectionsCoverageTest`                                                                                                                                       | skip the audit scrub; erase B along with A                                                                                                    | by file **plus the `Erasure` folder on SQLite and on PostgreSQL** (30 files, by rule 5 by file on PostgreSQL) | all                |
| **G11 Sentry and logs**                           | no user on a portal event; no email, code or token in any captured event, including a thrown exception inside each action; the token is never in a path                                                                                                                                                                                                                | interpolate the email in an exception message; put the token in a path                                                                        | by file                                                                                                       | all                |
| **G12 Mail**                                      | both mails render in all 24 locales with real strings (flaky ten asserted), the queued locale (person, then brand, then `en`), the emitted URL shapes pinned (portal address; `#t=`), nothing queued on a rolled-back transaction, the non-production guard (catcher mailer chosen, the listener cancels a default-mailer message, production uses the configured one) | send through the default mailer outside production; dispatch inside the transaction                                                           | by file                                                                                                       | all                |
| **G13 Migrations**                                | six tables, `lock_timeout` header on each (a test in the PL schema style), `down()` works, no existing table altered                                                                                                                                                                                                                                                   | add a column to an existing table                                                                                                             | by file on `pl41_test` plus the rehearsal on a synthetic database                                             | PostgreSQL job     |
| **G14 Tenancy**                                   | `ClientPerson` and the other tables scope by agency; the unauthenticated entry paths use narrow, explicit queries (the scope fails open with no context, inventory A2); the tenancy folder                                                                                                                                                                             | drop `BelongsToAgency` from `ClientPerson`                                                                                                    | **`Tenancy` folder** on SQLite and PostgreSQL                                                                 | all                |
| **G15 Web (Stage 2)**                             | `BrandClientAccessPanel` states and roles, flag-off page equality (three states), the portal pages, header, empty state, narrow, language, no comment node; an `apps/main` test that nothing imports the portal; the walks 126 and 146 identical                                                                                                                       | make the panel a `v-if`; add a portal route to `apps/main`                                                                                    | Vitest by file, `VITEST_MAX_WORKERS=2`; Playwright by spec                                                    | all                |

**What runs where.** Locally, by file: each Pest file above on SQLite; G4p, G13, and the Erasure and Tenancy folders on PostgreSQL by file. On CI only: the full Pest suites, full Vitest, the Playwright specs of the portal and the unchanged specs of the Brand page, the walks do not run on CI (local, Apple silicon).

---

## B11. Walk seed and draft walk table

**Seed (a walk-only seeder, never run on `catalyst`; it prints the database name first and stops if the name is `catalyst` or does not end in `_walk`).** Made-up addresses only, on `example.test` (never a real address; Pedram's address is never in a document, a seed or a test): agency A with an admin, a manager and a staff user; agency B with an admin; brand "Walk Brand A1" and "Walk Brand A2" in agency A, "Walk Brand B1" in agency B; waves, strategy and creators_scripts data as the earlier walks; **no client people** (the walk adds them) and **no flags written by the seeder** (Pedram turns the four flags on in the admin app of the walk database). A tiny helper reads the Mailhog UI or its JSON API to print the latest code (read-only).

| #   | Step                                                                                                         | Expected                                                                                                                                     |
| --- | ------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- |
| 0   | Pedram turns on `waves`, `strategy`, `creators_scripts`, `portal` in the walk database; mail catcher running | Brand page shows **Client access**                                                                                                           |
| 1   | As admin A: Brand A1, add "Anna Walk" `anna@example.test`                                                    | Row "Invited", portal address appears; one email in the catcher; no real address anywhere                                                    |
| 2   | Read the email in the catcher                                                                                | Plain words, brand and agency named, a button, no person name; language is the brand's                                                       |
| 3   | Open the button link                                                                                         | One-button landing; click it: signed in, header shows "Walk Brand A1 portal", "Nothing has been shared yet"                                  |
| 4   | Back as admin: the row                                                                                       | "Active", last sign-in set                                                                                                                   |
| 5   | In a private window open the plain portal address; type the email; read the code in the catcher; type it     | Signed in on a second device                                                                                                                 |
| 6   | Another private window: type a **wrong** code six times                                                      | Same generic message each time; the code stops working after five                                                                            |
| 7   | Wait 10 minutes (clock helper) or use an expired code                                                        | Generic message; "Send a new code" works                                                                                                     |
| 8   | Ask for codes six times in a row                                                                             | After the limit the page says the same neutral line; the catcher shows no more mails; nothing differs for an address that is not on the list |
| 9   | Type an address that is not on the list                                                                      | The identical neutral line; no email                                                                                                         |
| 10  | Admin: Remove access for Anna **while the session of step 3 is open**                                        | Her open tab: the next click lands on "link no longer works"; the second device too; her old button link and code are dead                   |
| 11  | Admin: "Give access again"                                                                                   | New email; old link still dead; the new button works                                                                                         |
| 12  | Same address added to Brand A2                                                                               | Separate row; separate email; signing in to A2 does not sign in to A1                                                                        |
| 13  | Agency B admin adds the same address to Brand B1                                                             | Independent; B's admin cannot see or open A's rows (404 by address)                                                                          |
| 14  | As staff of agency A                                                                                         | Sees the list and **Copy link**; no Add, no row actions; pasting the address elsewhere shows only the sign-in page                           |
| 15  | As agency A manager                                                                                          | Can add, resend, remove; cannot "Delete person"                                                                                              |
| 16  | As admin: Delete a removed person                                                                            | Name and email gone; others untouched                                                                                                        |
| 17  | Open the portal address as a signed-in staff user (agency session in the same browser)                       | The portal ignores the agency session: sign-in page                                                                                          |
| 18  | Flag off (any of the four)                                                                                   | Agency section vanishes with no gap; portal address shows "This page isn't available"; the existing client session gets the same page        |
| 19  | Phone width (390) for the Brand page section and the portal pages                                            | No sideways scroll, menus and dialogs usable                                                                                                 |
| 20  | Walks 126 and 146 with all flags off                                                                         | Identical                                                                                                                                    |

---

## B12. Stage split

**Stage 1: backend, pushed, CI green cited.** Items in order:

1. **Row 76** (below).
2. **Row 75** (below).
3. **Row 77, the flaky E2E** (below).
4. **Spike S1** (a test, not a feature): on PostgreSQL, a request to a path under `api/v1/portal` gets cookie, session table and lifetime swapped; the next request to another path does not; Sanctum's stateful pipe and an explicit session stack do not start the session twice; CSRF works. Decides how `UsePortalSession` is written. If S1 fails, the plan is revised before anything is built on it.
5. Migrations and the rehearsal document.
6. Models, `ClientPortalContext`, normalisation, the flag, the policies.
7. Add, resend, remove and delete endpoints with audit, mail (guard first, then the mailables) and the route table.
8. Portal door: guard, `UsePortalSession`, entry, codes, invitation, sessions, `portal.access`, sign-out.
9. Erasure registry, selections, steps, `S6`; Sentry tag; `UserResource` key; admin flag list; docs (`feature-flags.md`, the sprint file).
10. G2, the matrix over every route (written early, kept green after each item).
11. Break-reverts file, full local gates by file, the Erasure, Audit and Tenancy folders on SQLite and PostgreSQL, push with Pedram's word, CI run id cited.

**Stage 2: web, local, one walk.** `apps/portal` scaffold (or the route area, per open question 1), the header and pages, `BrandClientAccessPanel`, strings in 24 locales, the CI job for the portal E2E, difference table for the header, the partial-flag Vitest pins, the three walks; **not run through CI before the walk** (Pedram's standing rule), the Playwright specs of shared parts run locally by spec first. One walk (B11), then the close-out and the push.

---

## The first items of Stage 1 (carried from the PL-3 close-out)

### Row 76: the erasure selections on a creator in no wave

**Test (one new file,** `tests/Feature/Modules/Erasure/WaveSelectionsNoWaveTest.php`**):** seed two subjects with `ErasureGraph::seedSubject`, then **delete subject A's wave rows** in foreign-key order (script decisions, script notes, scripts, versions, creator decisions, `wave_creators`) so A is a real creator in no wave; take `tableFingerprints()` of the six PL tables and B's rows; assert `DryRun` counts for the three selection ids are 0; run `ErasureEngine` and assert it does not throw and the report counts for the three ids are 0; assert the six fingerprints for B's rows are unchanged and no PL table was written for A. `tableFingerprints()` moves from `ErasureDryRunTest.php:14-23` into `tests/Support` so both tests share it (a test-only move). **Break-revert:** make one selection ignore `creator_id` (every row selected) and the test must go red on the count; make the writer touch every row and it must go red on the fingerprint. Local by file on SQLite and on `pl41_test`; the Erasure folder before the push.

### Row 75: partial flag states

**Cause (read):** the HTML comment at `WaveStepsPanel.vue:322` inside the tracker row loop (24 comment nodes in the compared board), and the two changed class names at `WaveDetailPage.vue:218` and `:232`, both unconditional. **Fix:**

- Move the comment out of the template (into the script block or a JS comment), so **no template comment remains in any PL component that renders in a partial state**.
- Make the class names conditional on the state that introduced them: `wave-campaign` and `wave-campaign__locked` apply only when `features.creators_scripts` is true (the PL-3.3 layout belongs to that state); otherwise the cell renders the exact class strings of the PL-2 close (`agency-field__value`; `text-caption text-medium-emphasis mt-1`). A bound class that is false leaves the attribute as it was. If Pedram prefers to accept the new stacked layout for the waves-only state, the alternative is to change nothing and reword the row; the plan assumes the fix.
  **Tests that pin each state** (Vitest, by file; helper `commentsIn(root)` from `strategyEntry.spec.ts:28`):

1. **State A** (waves ON, strategy OFF): mount the wave detail page with `features: { waves: true }` and 24 tracker rows; assert the comment list equals the literal measured on `4b0f0bad` for that region and the cell's class strings equal the PL-2 strings.
2. **State B** (waves and strategy ON, creators OFF): the same with `features: { waves: true, strategy: true }`.
3. **State C** (all on): the PL-3 layout classes are present (the existing `WaveDetailPage.spec.ts:86-87` pin).
4. **A permanent guard**: an architecture spec that scans the `<template>` blocks of `modules/waves`, `modules/strategy` and `modules/brands` for `<!--` and fails on any (an allow-list starting empty), the class of defect that slipped through twice.
   **How the literals are measured:** read-only, against `4b0f0bad` in a throwaway worktree **outside** the repository (the worktree trap, row 62), not by memory. **Break-revert:** put the comment back (spec 1 and the guard go red); drop the condition from the class (spec 1 and 2 go red); remove the class in state C (spec 3 red). Then the agency (126) and creator (146) walks, still flag-off identical.

### Row 77: the "Keep mine" test, timing, without raising timeouts

**What the CI log shows (read, run `46261529388` attempt 1):** all three tries ended `Test timeout of 15000ms exceeded`; the named line `:251` is only where the 15-second budget ran out after the reload; 138 other tests passed; the same code passed on attempt 2. It is a budget problem of the test, not a race in the autosave: the test does the most work of the file under the smallest budget (UI sign-in, about ten API calls, two page loads, two 1.5-second debounces, a reload), and the sibling tests set 45 and 60 seconds. **Not read:** where the time went (the trace of attempt 1 exists as a CI artifact, 32 MB; step 1 below opens it).
**Plan (cut work; no timeout is raised):**

1. Download and read the trace of attempt 1 and put the per-step times in the row. If the time sits somewhere unexpected, the plan below changes.
2. Sign in through the API (`request` context with the session cookie into the page) instead of typing in the form (saves the sign-in page load and three interactions).
3. Replace the final `page.reload()` and value check with an **API read** of the stored hook text: the reload tests nothing about the conflict and costs a full application load.
4. Wait on **responses** (`waitForResponse` for the save, for the 409, for the "Keep mine" resend) instead of status text with long expect timeouts; and assert the `data-status` attribute (already rendered) instead of translated text.
5. Make tab two's staleness deterministic: wait for tab two's own load response before tab one saves.
6. Give the autosave a **test-only way to run with no debounce** (the composable already takes `debounceMs`; the app never passes it and a Playwright test cannot), through a build-time test value read once where the prop is left undefined, only if the project accepts a test-only hook; otherwise skip this step and rely on 2 to 5.
7. Keep `retries` and every timeout as they are; run the spec three times locally by spec to see it pass (not a proof of a CI fix) and cite the next CI run.
   **Tech-debt row 77 is added now** (this commit).

---

## B13. PROD-DATA RISK and the must-confirm list

**PROD-DATA RISK for the build: LOW, flags off.** Six new tables, no existing production table altered, schema only, no data command, each with the 5-second lock timeout. What runs for normal traffic after a merge: one extra check at the start of every request (`UsePortalSession`: a path-prefix test, like `UseAdminSessionCookie`), two additive config blocks (`auth.guards.web_portal`, `auth.providers.client_people`), one additive key in `/me`, new audit cases and registry rows, one new mailer definition. With `portal_enabled` off every portal route is a neutral 404 and every client-access route is a 404. A portal that is off sends no mail. The mail guard only restricts non-production environments.

**Additions to "Must confirm before `pl` is merged"** (new rows 19 onward in the checklist; each says what the production side must check and whether Cursor has read it; **nothing below has been read for production**):

| #   | What                                                                                                                                                                                                                                                                                                                                                                                       |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 19  | **Mail configuration and the sender domain.** Which provider production uses, that it sends today for sign-up and reset mail, SPF, DKIM, DMARC for the sender of `PORTAL_MAIL_FROM_ADDRESS`, a bounce path, the optional `PORTAL_MAIL_REPLY_TO_ADDRESS`, and `FRONTEND_PORTAL_URL`. **Not read.**                                                                                          |
| 20  | **A mail catcher on staging** (`PORTAL_MAIL_CATCHER_HOST` and `_PORT`): in every non-production environment client mail goes there. Without one, staging client mail is dropped (logged) by the guard. **Not read.**                                                                                                                                                                       |
| 21  | **The queue worker** delivers the code mail (default queue; one worker per the runbook). If the worker is down no code arrives. **Not read for production.**                                                                                                                                                                                                                               |
| 22  | **Privacy text for client people** for Jordan: what is kept, why, for how long, who can delete it; and the still-open row-48 sentence about client contact names and feedback.                                                                                                                                                                                                             |
| 23  | **A change to the auth stack, additive:** `config/auth.php` (new guard and provider), the globally prepended `UsePortalSession`, the cookie `catalyst_portal_session`, the table `portal_sessions`, and (if the portal is a separate origin) the portal origin in CORS and in `SANCTUM_STATEFUL_DOMAINS` (production value **not read**; "no bare localhost" is the only answer recorded). |
| 24  | **The portal hostname, certificate and hosting** if the portal is its own app (open question 1). **Not read.**                                                                                                                                                                                                                                                                             |
| 25  | **Trusted proxies:** per-IP limits must see the real client address behind the load balancer. **Not read.**                                                                                                                                                                                                                                                                                |
| 26  | **`portal_enabled` is off in production**; a deploy never turns it on; it belongs to PL-4 and PL-5.                                                                                                                                                                                                                                                                                        |
| 27  | **A Sentry project or DSN for the portal app** (if separate) with environment `production` / `staging`, and a look at the first week's events: no user data expected.                                                                                                                                                                                                                      |
| 28  | **Migrations:** six more PL files, none touching an existing table; the production migration status must show none of them before the merge (the colleague's read-back).                                                                                                                                                                                                                   |

---

## Open questions for Pedram

Five. Each can be answered "your recommendation".

**1. Where does the portal live: its own app, or a section of the existing main app?**

- _Own app `apps/portal` (recommended):_ never inside the creator phone app, the agency and creator walk lists stay as they are, the agency and creator guards never learn about clients, own error reporting; it costs a build job, a hostname and a few production settings (rows 23, 24, 27).
- _A section of `apps/main`:_ least setup; but it ships inside the creator phone app (there is no way today to leave it out), changes the creator walk list, and every agency and creator route guard has to learn about a client.
- **Cost of changing later: high** (routes, build, hosting). Decide before Stage 2.

**2. When the person clicks the button in the invitation email, do they land on a page and click once more, or are they signed in at once?**

- _One extra click (recommended):_ a link checker or a chat preview that runs the page cannot use up the one-time link, so the person is not told "this link no longer works" for a link they never opened. It costs the person one click.
- _Signed in at once:_ exactly what the ruling says, one click in all, but a security scanner that runs scripts can consume the link first; the person then gets the code form instead of an error.
- **Cost later: low** (one page).

**3. After "Remove access", do we keep the person's name and email?**

- _Keep until an admin deletes (recommended), with a "Delete person" button for admins in PL-4.1:_ staff can see who was removed and give access again; deletion on request is possible.
- _Delete automatically after N days, or on removal:_ less data kept, but staff lose the history and cannot give access again without retyping.
- **Cost later: low** (a job and a setting), but the privacy sentence depends on it.

**4. Is the same email address on two brands two separate people (recommended), or one person who can see both?**

- _Separate:_ the simplest and safest; a person on two brands signs in to each portal.
- _One person, several brands:_ one sign-in; needs a shared identity above the brands and a "which brand" screen (which tells a visitor which brands know the address).
- **Cost later: medium** (a link table over the existing rows, no rewrite of them).

**5. In PL-4.1 the portal header shows only "Home" (recommended). The frames show five tabs, the brief says six sections: do you want the other tabs drawn now, disabled, or added as each chunk delivers content?**

- _Only what exists:_ no dead tabs; the header grows with PL-4.2 and later.
- _All tabs now, disabled:_ matches the frame at first sight; five greyed tabs say "coming" to a client, which the agency may not want.
- **Cost later: none.** Also confirm: the **bell with a count** is left out until PL-5.

### Assumptions I made that you can overrule (no decision needed unless you disagree)

- Every agency role (including staff) can **see** the list of client people with their emails, because they must be able to copy the link and work with clients; only admin and manager can change it.
- The invitation lasts 7 days (as the other invitations do); a code lasts 10 minutes; the limits in B2 (5 wrong per code, 10 per hour then 1-hour block, 20 per day then 24-hour block).
- An agency that is suspended, or a brand that is archived, makes the portal unavailable.
- The invitation and code emails do not contain the person's name.
- `brands.client_portal_enabled` stays unused.

### Findings to record as tech-debt at the sprint close (not now)

The agency invitation mail has no language (`AgencyInvitationService.php:95`); `invitation.created` writes an email into an audit payload; there is no table-level tenancy allowlist and the tenancy scope fails open with no context; the creator walk README says 142 targets where other records say 146; the CI comment names Mailpit but only Mailhog exists; production `SANCTUM_STATEFUL_DOMAINS` and hostnames are unread. Row 77 is the only row added now, as asked.

---

## Not read (this plan)

Production mail provider, sender domain, SPF/DKIM/DMARC; production hostnames, `SANCTUM_STATEFUL_DOMAINS` and trusted proxies; the Figma frames for sign-in, invitation and access management (not located; frames P01 to P05 and P07 to P09 of the sprint table were not read) and the open avatar menu; the SPA pages that receive the verify and accept links; `EnforceImpersonation` and `SetLocale` bodies (the portal path must be checked against both at Stage 1); the staff-login "agency suspended" check's column; the E2E trace of the failing run; `route:list` (the route counts are static). **The measured lock times of the six migrations: not measured.** Every file and line cited came from read-only exploration, spot-checked as listed at the top of the inventory.
