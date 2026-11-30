# PL-4.2 plan: what the client sees

**Date:** 2026-11-30. **Branch:** `pl` at `27641f7d`. **Status:** plan only. No code, no test run, no push. Nothing here is built.
**Inventory:** `pl-4-2-inventory.md` (every fact below with a file and line is cited there; "A3.5" means that document's section).
**PROD-DATA RISK (this document): NONE** (documents only). The build's line is B18.

---

## In plain words

The agency decides what the brand's people may see. For each wave it switches on the sections it wants (selling points, personas, messaging matrix, concepts, creators, scripts), market by market where the content is per market. For creators it also ticks each creator it puts forward; the client never sees the rest of the shortlist. A script is shown only as the latest version the agency **sent** (a frozen copy); a script never sent is invisible, and nothing about a newer draft shows.

The client opens the portal (built in PL-4.1), sees the waves that have something shared, and reads. Read-only: no approving, no comments, no uploads. Decisions the agency already recorded can show as plain status ("Approved").

Every client page is built by **its own presenter that names each field**. Agency presenters are never reused, because each mixes client-safe fields with internal ones (notes, internal statuses, agency user names, campaign data) and builds image links that are agency routes. A test per endpoint pins the exact field list, and a canary test seeds internal text with marker strings and proves none reaches any portal response.

Images are **not links with a lifetime**. The portal asks the API for each image every time, the API re-checks the person, the share and the creator tick, and streams the file with `no-store`. Switching sharing off or removing a person therefore ends image access at the next request, with no cached copy.

"Preview as client" shows agency users the same pages from the same code, through agency-side routes that need the agency login. No client session is created, the wall does not change, and a test proves the two payloads are identical.

"Notify client" is a button on the sharing panel. It sends one plain email ("new work is ready to view" and the portal link) to the brand's people, only when pressed, after commit, with limits. A "seen" record tells the agency which client person opened which section of which wave, and when.

**Rulings of Pedram are taken as given and not reopened.** I found **no real contradiction** in them. I found three tensions, each handled without reopening a ruling:

1. **"Removed access and switched-off sharing take effect on the next request"** against images that today carry `Cache-Control: private, max-age=300` (A6.1). Handled: the portal's image routes send `no-store`. A page that is already open keeps what is on screen until its next request (a browser cannot unsend); that is what "next request" means, and the plan says so on the Share panel (B11).
2. **The wall test says "no portal route takes an id"** (`PortalWallTest.php:348-350`), and PL-4.2 routes must name a wave, a market and an item. Handled in B14: the rule is restated (and made stronger) as "every parameter is resolved through the signed-in person's brand, and another brand's id, another agency's id, an unshared item and a non-existent item answer the **same** 404". The old test is replaced by that one, on purpose, in the same commit.
3. **Portal requests carry no tenancy context**, and the agency scope does not filter without one (A4, last paragraph). Handled in B2: a middleware sets the context from the person, plus an explicit brand check, so two layers each stop a cross-brand read.

---

## Decisions at a glance

| Topic                   | Plan                                                                                                                                                                         |
| ----------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Where sharing is stored | `wave_client_shares` (a row = a section is on, per wave for USPs, per market for the other five); `wave_client_creators` (a row = a creator is put forward). B1              |
| Who changes it          | Admin and manager (`canManage`); any agency role views and previews. B1                                                                                                      |
| Off means               | Row deleted; next portal request answers the same 404 as "not there"; images 404 at once; no cache. B1, B6                                                                   |
| Creators                | Visible only when the Creators section is on for the market **and** the creator is ticked; a replaced creator loses the tick; Scripts need Creators on. B1                   |
| Scripts                 | The highest-numbered version of a live script whose version was sent **for the creator now in the slot**; nothing about newer drafts. B4                                     |
| Client payloads         | 8 JSON routes, allow-listed field by field in new portal presenters; a shape test per route, a canary over all, an architecture test against importing agency presenters. B2 |
| Creator fields          | Photo, name, slot code, verified mark, region and country, age, primary language, categories, persona, up to 3 example links. No bio, no handles, no numbers, no contact. B3 |
| Images                  | Streamed through the API on every request, `no-store`, scope chain checked each time; creator photos too (never presigned). 5 routes. B6                                     |
| Preview                 | Agency-side routes mirroring the portal's, same builder, no client session; shared view components; a parity test. B7                                                        |
| Seen record             | `client_section_views`: person, wave, section, market, first and last seen, count; throttled; never written by preview; deleted with the person. B8                          |
| Notify                  | One mailable, 24 locales, no item names, queued after commit, admin or manager, limited per wave and per person. B9                                                          |
| Flag                    | `portal_enabled` (with the other three). No new flag.                                                                                                                        |
| Stages                  | Stage 1 backend (pushed, CI cited); Stage 2 web, built in two parts and walked in two walks. B16                                                                             |
| Open questions          | Seven, at the end.                                                                                                                                                           |

---

## B1. The sharing model

### Tables

All new tables carry `agency_id` and `brand_id` (the PL pattern), `ulid`, and use the `BelongsToAgency` trait.

**`wave_client_shares`**: one row = "this section is on".

| Column                             | Type / rule                                                                                                                                                                                                                                                           |
| ---------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `agency_id`, `brand_id`, `wave_id` | foreign keys (restrict)                                                                                                                                                                                                                                               |
| `section`                          | string 12: `usps`, `personas`, `matrix`, `concepts`, `creators`, `scripts` (a PHP enum, validated)                                                                                                                                                                    |
| `market_id`                        | nullable; **null only for `usps`** (selling points are per wave); required for the other five (they are per market: personas, the matrix, concepts, creators and scripts all hang on a market, A3)                                                                    |
| `shared_by_user_id`, `shared_at`   | who and when (internal; never in a portal payload)                                                                                                                                                                                                                    |
| keys                               | composite foreign key `(wave_id, market_id)` to `wave_markets` with delete cascade (the same pattern as `fk_wave_creators_market`); unique `(wave_id, section, market_id)` for market rows and a partial unique `(wave_id, section) where market_id is null` for USPs |

A section that is **off has no row** (delete on switch-off; the audit row is the history).

**`wave_client_creators`**: one row = "the agency puts this creator forward".

| Column                                                                           | Type / rule                                                                                                                                                                                                                                                            |
| -------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `agency_id`, `brand_id`, `wave_id`, `market_id`, `wave_creator_id`, `creator_id` | `wave_creator_id` plus `creator_id` form a **composite foreign key** to `wave_creators` using the existing unique key `(wave_id, market_id, id, creator_id)` (`2026_11_24_100000_add_creator_key_to_wave_creators.php` made that key for exactly this), delete cascade |
| `put_forward_by_user_id`, `put_forward_at`                                       | internal                                                                                                                                                                                                                                                               |
| `ulid`                                                                           | **the creator's key in the portal.** Not the creator's platform ulid and not the slot ulid: a client never receives an id that exists in agency payloads                                                                                                               |
| keys                                                                             | unique `(wave_creator_id)`                                                                                                                                                                                                                                             |

### Rules (each has a gate in B14)

- **Visible to a client = Creators on for the market AND the creator's row exists.** Neither alone is enough. "Creators on, nobody ticked" shows "No creators put forward yet".
- **Scripts need Creators.** A script is drawn under its creator, so the server refuses to switch **Scripts on** for a market while **Creators is off**, and switching **Creators off** also switches **Scripts off** (the Share panel says so before it does it).
- **A script is visible** when: Scripts is on for its market; its creator is put forward; the script is live (not archived) and belongs to that slot (`wave_creator_id` is the slot); **and** it has at least one version whose `creator_id` equals the slot's creator. The client sees the highest-numbered such version. A version sent for a creator who has since been replaced (carry-over, `WaveCreatorService.php:163`) is **never shown under the new creator**.
- **Replace** (`WaveCreatorService::replace`): the slot, its code and its persona stay, the creator changes. The tick is **deleted in the same transaction** (the composite key would refuse the update otherwise); the new creator is not put forward until the agency ticks them. A test pins it.
- **Remove**: the slot row is deleted, the tick cascades.
- **Script archived** (live only is shown) or **deleted**: gone from the next payload. **Concept deleted**: gone. **Market removed from the wave**: its share rows cascade. **Wave copied** (`WaveCopyService`): shares and ticks are **never copied** (the service copies only what its header lists, `WaveCopyService.php` header: "NEVER … creators, scripts, versions, client decisions…"; a test asserts the new wave has no share rows). **Brand soft-deleted**, **person removed**, **agency suspended**: the person gate already stops every request (A7).
- **A market added to a wave later** has nothing shared (default off).

### Who may change it

| Action                                                                          | Who (policy)                                                                                                                |
| ------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| Switch a section on or off for a market; tick or untick a creator; press Notify | admin and manager (`CurrentAgencyRole::canManage`), the same rule as `decideCreators` and `ClientAccessPolicy::manage` (A8) |
| See what is shared, the seen record, the notify state                           | any agency role (`CurrentAgencyRole::for($user) !== null`)                                                                  |
| Preview as client                                                               | any agency role (it shows only what the client sees; the agency can read everything already)                                |

New policy methods go in `WaveStrategyPolicy` (`shareWithClient`, `viewClientSharing`, `previewAsClient`); every route checks the flag first (404), then the brand (404), then the role (403), as in `docs/security/tenancy.md` §3.

### What "switched off" does

| Surface                            | Effect                                                                                                                                                                                    |
| ---------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A section's data route             | The same 404 as "not there" on the next request.                                                                                                                                          |
| The wave header route              | The section reads `shared: false` with no counts; the tab shows "Not shared yet".                                                                                                         |
| The wave list (Home)               | A wave with no shared section disappears.                                                                                                                                                 |
| Images                             | The next fetch is a 404; nothing is cached (`no-store`, B6); there are no signed links to outlive anything.                                                                               |
| A page already open in the browser | Keeps what is on screen until its next request. The portal refetches when the tab regains focus and on every navigation, and turns a 404 into the "not shared" state. Stated, not hidden. |
| The seen record                    | Kept (history of what was opened); not shown to the client.                                                                                                                               |

---

## B2. The client payloads: an allow-list

### Rules

1. **New classes, names for every field.** `apps/api/app/Modules/Portal/Http/Presenters/` holds `PortalWavePresenter`, `PortalStrategyPresenter` (USPs, personas, matrix), `PortalConceptPresenter`, `PortalCreatorPresenter`, `PortalScriptPresenter`. Each builds an array by naming each key from model attributes. None calls an agency presenter, none maps a model with `toArray()`, none uses a "hide these keys" list.
2. **One builder, two callers.** The data is assembled by `SharedWaveView` (a service in the Portal module) that takes a wave and a **viewer** (a client person, or "preview"). The portal controllers and the preview controllers (B7) call the same methods, so the two cannot drift.
3. **Two layers against a cross-brand read** (A4): (a) a middleware `SetPortalTenancy`, after `EnsurePortalAccess`, sets the `TenancyContext` to the person's agency, so `BelongsToAgencyScope` filters every tenant model; (b) the wave is found by `brand_id = person.brand_id` **and** `agency_id = person.agency_id` **and** `ulid`, and every child query carries `wave_id`. Either layer alone blocks it; each is break-reverted separately (B14). `Creator` is not tenant scoped; it is read only through a ticked row.
4. **One answer for every failure.** Another brand's wave, another agency's wave, an unshared section, an unticked creator, a malformed id and a wave that does not exist all return the **same 404 body and headers** (compared byte for byte in a test). A signed-out or removed person gets the existing 401.
5. **Limits:** 120 requests a minute per person on the JSON routes, 300 on image routes (a named rate limiter, as PL-4.1's code limits).

### The routes (all `GET`, all behind `EnsurePortalAccess`, none takes an agency, brand or person)

`{wave}` is the wave ulid, `{market}` the market ulid, `{creator}` the **put-forward key** (B1), `{script}` the script ulid, `{concept}` and `{image}` ulids. Prefix `api/v1/portal`.

| #   | Route                                                                        | Returns                                                      |
| --- | ---------------------------------------------------------------------------- | ------------------------------------------------------------ |
| E1  | `waves`                                                                      | the brand's waves that have at least one shared section      |
| E2  | `waves/{wave}`                                                               | the wave header: markets, languages, the six section states  |
| E3  | `waves/{wave}/usps`                                                          | selling points (per wave)                                    |
| E4  | `waves/{wave}/markets/{market}/personas`                                     | personas                                                     |
| E5  | `waves/{wave}/markets/{market}/matrix`                                       | the messaging matrix                                         |
| E6  | `waves/{wave}/markets/{market}/concepts`                                     | concepts                                                     |
| E7  | `waves/{wave}/markets/{market}/creators`                                     | put-forward creators, each with the scripts that are visible |
| E8  | `waves/{wave}/markets/{market}/creators/{creator}/scripts/{script}`          | one script's latest sent version                             |
| I1  | `…/concepts/{concept}/images/{image}/file` and `/thumbnail`                  | a concept image                                              |
| I2  | `…/creators/{creator}/scripts/{script}/images/{image}/file` and `/thumbnail` | a frozen script image                                        |
| I3  | `…/creators/{creator}/photo`                                                 | a creator photo                                              |

That is **8 JSON routes and 5 image routes** (13 new portal routes), all pinned in the wall test's table (B14).

### The exact fields (the allow-list; a key not listed here fails the shape test)

Notation: `x[]` a list; `{…}` an object; `?` may be null. Anything not named is **not** sent. Types follow the agency fields in A3.

**E1 `waves`**: `data[]`: `{ id, name, shared_at, markets[]: { id, code, name }, sections[]: { section, market? } }` (`market` is null for `usps`; `shared_at` is the latest share time of the wave; a date, never a person).

**E2 `waves/{wave}`**: `data`: `{ id, name, markets[]: { id, code, name, languages[]: code, sections[]: { section, shared, count?, approved? } }, usps: { shared, count? } }`. `count` is the number of items the client could open (concepts, ticked creators, visible scripts, personas, USPs; the matrix counts its personas); `approved` is the number whose latest **agency-recorded** decision is `approved` (concepts, creators, scripts; null for the other sections). Both null when `shared` is false.

**E3 `usps`**: `data`: `{ audience_title?, usps[]: { id, color_key, position, title, explainer?, creative_angle? } }` (`creative_angle` only if open question 5 says so; default: left out).

**E4 `personas`**: `data[]`: `{ id, slot, color_key, code, title, name, pronoun, summary, core_job, need, drivers[], goals[], self_talk[], barriers[], angles[]: { usp_title, color_key, explanation } }`.

**E5 `matrix`**: `data`: `{ usps[]: { id, title, color_key, position }, personas[]: { id, slot, color_key, code, title, name, summary }, cells[]: { persona, usp, level, message_line? } }` (`persona` and `usp` are the ids from the same payload; `level` is `priority`, `support` or `low`; a cell that is not set is absent). **No `rationale`, no `source`, no manual-angle fields.**

**E6 `concepts`**: `data[]`: `{ id, number, title, status, decided_at?, persona: { id, code, title, color_key }, funnel_stage?, funnel_note?, angle, primary_message, hook, format_visual, key_points[], cta, usps[]: { id, title, color_key }, images[]: { id, filename, has_thumbnail }, links[]: { id, url, title?, domain } }`, plus `meta: { total, approved }`. `status` is `awaiting`, `approved` or `changes_requested`; `decided_at` the time of the latest recorded decision. **No `product`, `payoff`, `hypothesis`, `origin`, no decision object, no names, notes or comments** (open question 5 for `product` and `payoff`). There are **no image URLs in the payload**: the web builds the portal image route from the ids, so a payload can never carry an agency path or a signed link.

**E7 `creators`**: `data[]` (slot order): `{ id, slot_code, name, verified, country, region?, age?, primary_language?, categories[], persona?: { code, title }, example_links[]: { url, domain }, has_photo, decision?: { status, decided_at }, scripts[]: { id, number, version, sent_at, decision?: { status, decided_at } } }`; `decision.status` for a creator is `approved` or `suggest_another`; for a script `approved` or `changes_requested`; dates are the recorded times. An erased creator is **left out entirely** (not drawn as "Deleted creator"). B3 holds the reasons for each creator field. **No slot ulid, no creator ulid, no `status`/`detail`/`board`/`notes`, no decision history.**

**E8 `script`**: `data`: `{ id, number, version, sent_at, languages[]: code, brief: { persona?: { code, title }, usps[]: { title, color_key, level }, duration_seconds?, setting? }, hooks[]: { letter, shot_type?, visual_description?, audio: { <lang>: text }, overlay: { <lang>: text }, images[]: { id, filename, has_thumbnail } }, lines[]: { number, cta, shot_type?, visual_description?, texts: { <lang>: text }, broll[]: { code, shot_type?, description }, images[] }, decision?: { status, decided_at } }`. **No `brief.angle`** (A3.8/A3.9: a matrix-sourced angle is the matrix `rationale`), no `ref` or block ulids, no creator block (the creator is the route's), no `revision`, no `review`, no `status`, no `estimate`, no notes.

**Images (I1 to I3):** the file, nothing else (B6).

### Gates in this section (details in B14)

- **Shape test per route:** the response's key set (recursive) equals the list above exactly: an extra key fails, a missing one fails.
- **Canary:** seed internal notes, a draft script text (live text edited after the last send), a creator not put forward, a concept `hypothesis`, a matrix `rationale`, a decision `note`, `comment` and `client_name`, an agency user's name, and a second brand's content, each with a marker string (`CANARY_NOTE`, `CANARY_DRAFT`, `CANARY_HIDDEN_CREATOR`, …). GET **every** portal route (the list is generated from the router, so a new route is covered by default) as a signed-in person, in every share state, and assert that no body and no header contains any marker.
- **Architecture test:** files under `Portal/Http/Presenters` and the `SharedWaveView` service import no class from `App\Modules\Strategy\Http\Resources`, `App\Modules\Strategy\Notes` or `App\Modules\Waves\Http\Resources`. This is what stops drift: when an agency presenter gains a field later, the portal does not change; when someone wires an agency presenter in, the test fails.
- **No presigned or agency URL** appears in any payload (the test searches for `X-Amz`, `amazonaws`, `/api/v1/agencies/`).

---

## B3. Creators shown to clients

Proposed fields (the minimum that the frame draws and that the creator's own words or the agreement cover, A5):

| Shown                                                        | Why                                                                                                                                                                                            |
| ------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Photo (streamed, I3)                                         | the frame draws it; every agency already sees it; **personal data** (A5 conclusion)                                                                                                            |
| Display name                                                 | "How brands will see you" is the creator's own field help (A5.2)                                                                                                                               |
| Slot code ("SK1")                                            | the frame's badge                                                                                                                                                                              |
| Verified mark                                                | the frame's check; derived from the verification level, no detail                                                                                                                              |
| Country and region                                           | the frame shows "Bratislava, Slovakia"; the table has region (free text) and country, **no city**; shown as "region, country"                                                                  |
| Age                                                          | the frame draws it; "Only your age is shared — never the date itself" (A5.2); the date of birth is never sent                                                                                  |
| Primary language                                             | the frame draws it (the secondary languages are not drawn and not sent)                                                                                                                        |
| Categories                                                   | the frame's chips                                                                                                                                                                              |
| Matched persona (code and title)                             | the frame's "Matched persona"                                                                                                                                                                  |
| Example content: up to **3 external links** (URL and domain) | the frame draws three thumbnails; the data holds links, not thumbnails (open question 4). Links open in a new tab, `noopener noreferrer`, `http` and `https` only, re-checked in the presenter |

**Not shown:** contact details (email, phone, WhatsApp, address) **ever**; date of birth; bio; social handles and profile URLs; follower and audience numbers ("no audience numbers unless Pedram says so": not drawn, not sent); accent, companions, cover photo, completeness; every agency-side field (notes, rating, blacklist, relationship status).

**The profile link ("View profile"):** a **portal-side read-only sheet** opened from the same E7 data (name, photo, location, age, language, categories, persona, the example links). It never leaves the portal, never links to the agency's creator page, and needs no extra route. With only these fields it adds little over the card; if Pedram wants more in it, that is open question 3.

**Erased creators** are not shown at all (E7 drops them). **Creator data is read live** (no snapshot): an edit by the creator shows at the next request; a creator who deletes their account disappears from the portal at the next request.

**Legal cover, said plainly:** the creator's own screens say name, age, reach and style are visible to brands; the agreement's clause 7.2 covers "the Brand's use of Creator's name, image, likeness and biography in connection with the Deliverables and Campaign". **No text read says that a brand's own people see a creator's photo and details before a campaign.** The privacy page is not in the repo. This is a merge-checklist item (B18) and open question 3, not a build blocker: the build is behind the flag and nothing is merged.

---

## B4. Scripts for clients

**What is shown:** for each put-forward creator, the scripts that satisfy the rule in B1: live, in the slot, with a version sent **for this creator**; the **highest-numbered** such version, read from its **frozen content** (`ScriptVersionPresenter::snapshot` shape, A3.8) and nothing else.

| Part             | Shown                                                                                                                                                                                              |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Header           | "{creator} — Script {number}", then the frame's line: persona title, "Lead with {priority and support USP titles}", "~{duration}s"                                                                 |
| Version          | "Version {n}" and the sent **date** (no time, no sender)                                                                                                                                           |
| Languages        | every language the version froze (`languages`), English first; two columns where the version has a local language (the frame's layout)                                                             |
| Hooks            | letter, shot type, visual description, audio text per language, **overlay text per language** (the frame draws audio only; the data holds both; a hook with overlay text shows it as a second row) |
| Lines            | number, a CTA mark, shot type, visual description, text per language                                                                                                                               |
| B-roll           | the rows with their **codes as sent** ("2_1 …"), shot type and description                                                                                                                         |
| Reference images | under their hook or line (read-only tiles; click opens the viewer; no comment)                                                                                                                     |
| Setting          | the "overall setting of the video" line, when the version has one                                                                                                                                  |
| Decision         | the latest recorded decision **of this version** as plain status and date (approved, changes requested), nothing else                                                                              |

**Not shown, ever:** the live draft, an "edited since" mark, a "being revised" line, a newer unsent text, the script's internal status, notes, the version's sender, the brief's angle, block ids, decision history.

**While a newer version is being written:** the client sees the latest sent version exactly as before, with **no sign** that anything is in progress. When the agency presses "Send new version" (PL-3.3), version N+1 replaces version N on the client's next load (and the page says "Version N+1"). The agency may press Notify, or not; nothing emails by itself.

**Other scripts list** (the frame's "Other scripts to review"): the other visible scripts of the market, by creator name and script number.

**Decided here, said plainly:** a script is not shown if **no** version was sent for the creator now in the slot, even if an older version exists for a replaced creator. The agency sees that state on the Share panel ("Script 1: not sent for Lucia yet").

---

## B5. Concepts and the three strategy sections

| Section                         | Shown to the client                                                                                                                                                                     | Removed                                                                                                          |
| ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| **Concepts** (frame)            | number, title, funnel stage and note, persona and USP chips, angle, primary message, hook, format or visual, key points, CTA, reference images, links, the recorded status and its date | `product`, `payoff`, `hypothesis` (open question 5), `origin`, every decision name, note, comment, `recorded_by` |
| **USPs** (no frame)             | title, explainer, colour, order, and the audience title above them                                                                                                                      | `copy_seed`, counts, timestamps; `creative_angle` left out unless open question 5 says otherwise                 |
| **Personas** (no frame)         | code, title, name, pronoun, summary, core job, need, drivers, goals, self-talk, barriers, the angles (USP title, colour, explanation)                                                   | angle origin and read-only flag, matrix cells, timestamps                                                        |
| **Messaging matrix** (no frame) | the grid: personas by USPs with the level (Priority, Support, Low) and the message line                                                                                                 | `rationale`, `source`, manual-angle fields, progress                                                             |

**Concepts are read live** (no freeze, no per-concept tick): the section being on for a market is the agency's decision that those concepts are ready. An edit to a concept already sends it back to "Awaiting" on the agency side (`reset_to_awaiting`); the client sees the edited text. Open question 2 asks whether Pedram wants a per-concept tick instead.

**Looks:** USPs, personas and the matrix have **no frame**. They are built read-only from the portal's own look (cards, chips, the colour keys of the agency app, the matrix as a grid with the agency's level colours) and said to be a first reading for Pedram at the walk.

---

## B6. Images

- **How a client gets one:** a `GET` on the portal image route (I1 to I3) with the session. The person gate runs; then the **chain** is checked on every request: person's brand = wave's brand = share row on for the section and market (and, for creators, the tick row) = the item belongs to the wave = the image belongs to the item (for scripts: to the **version that is the latest sent for this creator**) = the file exists. Any failure is the same 404.
- **No presigned URL, no object URL, no temporary link** is ever produced for a portal person (A6.2). Creator photos are streamed too (they are presigned today for agencies, 60 minutes, not revocable).
- **Headers:** `Content-Type` from the stored row (images only: JPEG, PNG, WebP, GIF; no SVG exists in the allowed types), `X-Content-Type-Options: nosniff`, `Content-Disposition: inline` (no `?download`), **`Cache-Control: private, no-store`**, `Cross-Origin-Resource-Policy: same-origin`. The agency routes' `private, max-age=300` is **not** copied.
- **Limits:** the image rate limit (B2), range requests not supported, thumbnails as already made (`image/jpeg`); a photo larger than a screen needs is served as stored (no resizing exists today; a size cap is a tech-debt row if it hurts).
- **Frozen images:** a send names the same stored objects (A6.1), and deleting a live image keeps the object while a version names it (`ScriptImages.php:78-85`), so an image in a sent version stays available to the client after the agency removes it from the live draft. That matches "a frozen version".
- **Cost, stated:** every image view is a PHP request that streams a file. Fine for the numbers here; a CDN would need a different design and is out of scope.
- **Viewer:** a modal in the portal (next and previous, Escape, focus trap, the file name as caption and alternative text).
- **Test (B14):** with a **valid** client session, the image of (a) an unshared concept, (b) another brand's concept in the same agency, (c) another agency's concept, (d) a version of a script whose creator is not put forward, (e) a creator photo of an unticked creator, (f) an image after the section is switched off, (g) an image after the person is removed (401), all fail; (h) every image response carries `no-store`.

---

## B7. Preview as client

**Mechanism.** Agency-side read-only routes **outside** `api/v1/portal`:

`GET agencies/{agency}/brands/{brand}/waves/{wave}/client-preview/{same tail as E2 to E8 and I1 to I3}`

with the standard tenant stack (`auth:web`, `tenancy.agency`, `tenancy`), the flag (404), the brand and wave ownership (404), and the role (any agency role). They call **the same `SharedWaveView` methods** as the portal routes, with the viewer "preview". The wave key, market key and put-forward key are the same values the portal uses, so the web can use one code path.

**What it does not do:** it creates **no client session, no cookie, no `ClientPerson`, no device row**, writes **no seen record** (B8), sends nothing. The wall test is **unaffected**: these are agency routes that need an agency login (direction A already requires a 401 for a client session on them).

**The web side** has to render the _same pages_ in two apps. Plan: move the client-facing view components (section strip, market switcher, concept card, creator card, script view, image viewer, the three strategy pages) into a workspace package **`packages/client-view`**, fed by an `api` object passed in. `apps/portal` passes the portal API, `apps/main` passes the preview API and mounts the pages inside the agency layout under a banner "Preview: this is what the people of {brand} see. Nothing here is recorded." The components style themselves from the design tokens and their own scoped CSS, never from an app-level stylesheet.

**What "exactly" means, said plainly:** the **data** is identical, proven by a test; the **look** is the same components in the agency app's dark theme (the portal's controls are restated in the portal's own scoped CSS, PL-4.1). A pixel difference between preview and portal is possible and is checked by eye at the walk (B15), not claimed.

**Parity test:** for a seeded wave, call each of E2 to E8 once as the portal person and once as the preview agency user, normalise the image routes, and assert the JSON is **equal**. Break-revert: let preview pass a different viewer (all shared on) and the test goes red.

**Threats and answers:**

| Threat                                                                           | Answer                                                                                                                                      |
| -------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| Preview shows more than the client sees                                          | Same builder; the parity test.                                                                                                              |
| A client session reaches a preview route                                         | The routes need `auth:web`; wall direction A (a client session gets 401 on every login route outside the portal) covers them automatically. |
| An agency user previews another agency's brand                                   | Brand and wave ownership checks (404); the tenancy stack.                                                                                   |
| Preview used to learn what the agency could not see                              | It shows less than the agency can already read; it cannot show an unshared item.                                                            |
| Preview pollutes the seen record                                                 | The record is written only by the portal controllers; a test asserts zero rows after a preview.                                             |
| Preview weakens the portal wall (a "preview token" session on the portal origin) | **Rejected on purpose**: a second kind of session on the portal origin is exactly what the wall forbids.                                    |

---

## B8. The seen record

**What is stored** (`client_section_views`):

| Column                                           | Rule                                                                                                                         |
| ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------- |
| `agency_id`, `brand_id`, `wave_id`, `market_id?` | as B1                                                                                                                        |
| `client_person_id`                               | foreign key to `client_people`, **delete cascade**                                                                           |
| `section`                                        | the six section keys                                                                                                         |
| `first_seen_at`, `last_seen_at`, `views`         | `first_seen_at` set once; `last_seen_at` and `views` updated at most once per 5 minutes per person, wave, section and market |
| keys                                             | unique `(client_person_id, wave_id, section, market_id)` (partial index for the null market)                                 |

**No IP, no browser, no page content, no item.** One row per person and section at most.

**When it is written:** by the portal controllers of E3 to E7 and E8 (E8 counts as `scripts`), on a successful read, server side (a client cannot fake a view of something unshared, because the share check comes first). **Not** by E1, E2 (the header), image routes, preview, or a 404.

**Where the agency sees it:** the Share panel (B11): per market and section "Opened by 2 of 3 people · last 30 Nov 14:02", and a list under it (the person's name as staff typed it in Client access, first and last seen). Any agency role views it. The client never receives it (the shape test and the canary include a `client_section_views` marker).

**Retention and erasure:**

- **Delete person** removes the person's rows (the foreign key). **Remove access** keeps them, and the list marks the person "access removed" (the agency may still want to know who saw what).
- Rows older than **12 months** are deleted by a scheduled command (proposed; Pedram can change the figure). The privacy text says so (B18).
- Wave deletion and market removal cascade.
- The erasure registry gets a rule for the table (`NotApplicable` for the creator and user flows, with the reason, like `client_people` at `ErasureRegistry.php:425`); the registry coverage test (`ErasureSelectionsCoverageTest.php:54`) and the table guard enforce it.
- **Audit:** a view is **not** an audit row (volume); Share, Put forward and Notify are (B12 of Audit below). No name or email ever enters an audit payload.

---

## B9. Notify client

**The button** is in the Share panel footer (B11): "Notify client". Admin and manager only (policy B1). Disabled with the reason when: nothing is shared; there is nobody to notify; the limit is reached.

**The route:** `POST agencies/{agency}/brands/{brand}/waves/{wave}/client-notify` (flag, brand, role; CSRF as every agency write).

**Recipients:** the brand's client people who are **not removed and not erased** (status `invited` or `active`: open question 1, the ruling says "active people"). Each person gets the mail in their own language: `PortalLocale::for(person, brand)` (the person's language, else the brand's default, else English).

**The email** (one mailable, `ClientWorkReadyMail`, extends `PortalMailable`, queued):

- Subject (24 locales): "New work is ready to view" with the brand name in the existing pattern of the invitation mail.
- Body: one or two plain sentences ("There is new work ready for you to view in your {brand} portal"), one button "Open the portal", and the **plain portal link** (`BrandPortalAddress`, the brand's public address; no token, no sign-in link). It names **no wave, no section, no creator, no concept, no count and no content**; no person's name.
- Strings in `apps/api/lang/{24 locales}/portal.php` (the invitation's strings live there); a parity test already guards the 24 files for the portal group (to be confirmed at build: **not read** whether `portal.php` is covered by a locale parity test).

**Sending:** a listener on an event dispatched with `DB::afterCommit` (the pattern of `SendClientInvitation`), so a rolled-back request sends nothing. It reads each person by id and sends nothing for a person who is gone. **Non-production mail goes only to the catcher**: the mail goes through `PortalMailer`, and `BlockPortalMailOutsideProduction` already stops a portal mail on any other mailer (A7; both read). The test extends the existing guard test to the new class.

**Limits (proposed, in config):** one notify per wave per hour and four a day; no person receives more than five "work ready" mails a day across waves. At a limit the API answers 429 `notify_limit` and the panel shows "Last notified {time}"; the panel never shows who was mailed.

**Record:** one row in `client_notifications` (wave, who pressed, time, number of recipients and number skipped for the limit). **No addresses.** Audit action `client.notified` carries counts and the wave ulid only.

**Checks that stay open:** whether a queued mailable puts the recipient address into the `jobs` table (the invitation mail queues too; the existing canary asserts the address is not in `jobs` for the sign-in path only, `PortalThreatGatesTest.php`). The build checks the notify path with the same canary and decides then (**not read** at this stage).

---

## B10. Portal web (`apps/portal`)

All strings new, all in the **24 locales** (the PL-4.1 way: the English file is the source, a parity gate guards the rest); agency-written text is shown as written, never translated. Agency text is rendered as **text** only (no `v-html`; the existing `noVHtml` pins apply to the new package).

**Header.** The 72 px header of PL-4.1 stays. Tabs: **Home** and **Strategy & scripts**, as drawn. **Ads, Files and Team are not drawn as tabs** (no pages exist; a tab that does nothing is worse than none); the bell and the user menu stay absent (PL-4.1 FUNCTIONAL list). Active tab: 2 px bottom border `#3ecf9e`, text `#ededed`; inactive `#a0a0a8` (A1.1).

**Home.** The waves from E1 as cards: wave name, market chips, "Shared {date}", the sections that are on. One wave: still the list (one card), so the page never changes shape. None: the existing "Nothing has been shared yet" line. The "Strategy & scripts" tab opens the wave directly when there is one, the list when there are several.

**The wave page** (`/b/:key/w/:wave`, section and market in the path and query): breadcrumb "Strategy & scripts / {wave} / {section}"; the **six-section strip** (A1.2) and the **market switcher** (A1.3), then the section.

| Strip tab state                                          | Drawn as                                                     | Status line (11 px)                                                         |
| -------------------------------------------------------- | ------------------------------------------------------------ | --------------------------------------------------------------------------- |
| Shared, all recorded decisions approved                  | green badge with a check                                     | "Approved" (concepts, creators, scripts) or the count ("4 personas")        |
| Shared, some not approved                                | amber badge with the section number                          | "1 of 3 approved" (the frame's words, now of **agency-recorded** decisions) |
| Shared, nothing recorded or no decisions in that section | neutral badge with the number                                | the count ("3 concepts", "No creators yet")                                 |
| **Not shared**                                           | the frame's locked style (opacity 0.7, lock icon, `#6e6e76`) | "**Not shared yet**" (new; replaces the frame's "After concepts")           |
| Active                                                   | the frame's active style                                     |                                                                             |

The strip's locked tabs are real links to an explanatory empty state, not dead.

**Market switcher:** only markets that have at least one shared section; the first is selected; the choice is kept in the address. On Scripts the line "Showing English + Slovak" (the market's languages, the frame's globe text, **not a control**).

**Pages** (all with the 340 px right column from 1280 px up, so PL-5 does not reflow):

| Section              | Page                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Concepts             | "Review concepts" becomes **"Concepts"** with the line "{n} concepts for {market}" (the frame's "Approve each concept…" is PL-5 wording); cards 558 wide as drawn; footer = plain status line ("Approved · Sep 15", "Awaiting", "Changes requested · Sep 16"; no Comment, no buttons, no Undo; the footer space is kept so PL-5 adds controls in place); right column: the **overview** panel (the three-segment bar and the numbered list with plain statuses; no "Your approval", no Comments panel) |
| Creators and Scripts | **one page** "Creators & scripts" (the frame's breadcrumb); both strip tabs open it, Creators at the creator card, Scripts at the script; one creator at a time (a creator chooser in the right column), creator card (no buttons, the note line omitted), the script (hooks, lines, B-roll, reference tiles, language columns), the "Other scripts" list; right column: the other scripts                                                                                                             |
| USPs                 | the audience title and a list of cards (colour dot, title, explainer)                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| Personas             | persona cards from the persona colour; sections for the lists; the angles as chips with their explanation                                                                                                                                                                                                                                                                                                                                                                                              |
| Messaging matrix     | a grid of personas by USPs with the level colours and the message line in the cell                                                                                                                                                                                                                                                                                                                                                                                                                     |

**States the frames do not draw (new, said plainly):** loading (skeleton), error with retry, section not shared, section shared but empty ("Nothing in this section yet"), no creators put forward, a creator with no visible script ("No script sent yet"), image failed to load, a market with nothing shared, the wave gone (404 becomes "This isn't available" in the neutral way PL-4.1 does).

**Phone layout: no frame.** Plan (to be reviewed by Pedram at the walk): the strip scrolls sideways inside itself with names that never wrap (the agency stepper's rule); one column with the right panel below; the creator card stacks (photo above); the two language columns stack with a language label; the header keeps PL-4.1's two rows. Checked at 390 wide.

**Not built here:** comments, approvals, requests, uploads, the Files, Ads and Team pages, notifications, the bell.

---

## B11. Agency web (`apps/main`)

All new nodes are drawn **only when all four flags are on** (the PL-4.1 one-item `v-for` pattern; no node otherwise). Walks 126 and 146 with the flags off, and the four-flag matrix test (extended to these buttons), prove it.

**Strategy workspace header** (`StrategyPage.vue`, the empty `#actions` slot, A8): two buttons.

- **"Share with client"** (admin and manager: opens the panel; any other role opens it read-only, switches disabled, with a line saying who can change it).
- **"Preview as client"** (every role; opens the preview, B7, in the same tab under a banner with a "Back to strategy" button).

**The Share panel** (a right-hand sheet; no frame, built from the agency card and field styles):

1. A table, **sections in rows, markets in columns**; a switch per cell; **USPs is one switch for the wave**. Turning Scripts on needs Creators on; the panel disables it with the reason. Turning Creators off asks to confirm "This also switches Scripts off for {market}".
2. **Creators:** for the selected market, the list of the wave's creators in slot order with a **tick** each ("Put forward"), the slot code, the name, and one line per script ("Script 1: version 2 sent 28 Nov", "Script 2: not sent yet", "Script 3: sent for another creator"). A replaced creator shows unticked.
3. **What the client sees now:** one line per market and section in plain words ("3 concepts, 2 of 4 creators put forward, 3 scripts"), and the **wave name** with the line "The client sees this name" (open question 6).
4. **Notify:** "{n} people have access", "Last notified {date} · {n} people" (no names), the button, the reason when disabled.
5. **Seen:** per market and section "Opened by 2 of 3 people · last {date}", expandable to the people (name, first, last).
6. A line under the switches: "Switching a section off takes effect on the client's next click. A page they already have open keeps what it shows until it reloads."

Everything uses existing agency components (`AgencyStatusPill` and the dialog and sheet patterns); the status words come from the existing i18n; new strings in the 24 locales; text rendered as text.

**Not changed:** the Brand page, the Client access card, the stepper, the wave page header (one place for the buttons is enough).

---

## B12. Migrations

Four new tables, **additive, schema only, no data command, no existing table altered**. Each starts with `SET LOCAL lock_timeout = '5s'` (the PL-4.1 pattern) and gets a rehearsal on a throwaway `pl42_rehearsal` before any push, like `pl-4-1-migration-rehearsal.md`.

| Migration (names proposed)                            | Creates                | Locks held to commit (expected; existing busy tables in **bold**)                                                                                                                                                              |
| ----------------------------------------------------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `2026_12_01_100000_create_wave_client_shares_table`   | `wave_client_shares`   | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, and on `waves`, `wave_markets` (PL tables, not in production); AccessExclusive on the new table                                                                |
| `2026_12_01_100001_create_wave_client_creators_table` | `wave_client_creators` | the same, plus `wave_creators` (PL), `creators` (production: **`creators`** if a foreign key to it is added; the composite key to `wave_creators` already carries the creator, so **no direct key to `creators` is proposed**) |
| `2026_12_01_100002_create_client_section_views_table` | `client_section_views` | ShareRowExclusive on **`agencies`**, **`brands`**, `waves`, `wave_markets`, `client_people` (PL-4.1); AccessExclusive on the new table                                                                                         |
| `2026_12_01_100003_create_client_notifications_table` | `client_notifications` | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`; AccessExclusive on the new table                                                                                                                      |

**Expected effect on production:** none of the four touches a production table except the foreign-key locks on `agencies`, `brands` and `users` (a few milliseconds each, as the PL-4.1 rehearsal measured: 5 to 14 ms per file). **No production table is altered.** The numbers above are expectations; the rehearsal on PG 16 will give the real ones (production runs PG 17, noted as in PL-4.1).

**Not schema:** a scheduled prune of `client_section_views` (B8) and the policy, audit, erasure registry and config entries (B13 of the build list).

---

## B13. Threat table for this chunk

| Threat                                                                              | What stops it                                                                                                                                                                                                 | Gate (B14)  |
| ----------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| **Guessing ids of unshared items** (waves, concepts, creators, scripts, images)     | Every failure answers the **same** 404 (body and headers), whether the id exists, is unshared, belongs to another brand or agency, or is malformed; put-forward keys are ulids, not platform ids; rate limits | G4, G7      |
| **A stale page after sharing is switched off**                                      | Each request re-checks the share; the portal refetches on focus and navigation; the panel states the limit (what is on screen stays until reload)                                                             | G6          |
| **Cached images**                                                                   | `no-store` on every portal image; no presigned URL exists                                                                                                                                                     | G7          |
| **A client of brand A with a link to brand B's content**                            | `EnsurePortalAccess` + the person's brand in every query + `SetPortalTenancy`; `router.ts` already keeps a person on their own brand's address; same-404 matrix across brands and agencies                    | G4, G5      |
| **Missing tenancy context on portal requests** (the P0 edge of tenancy.md §2)       | `SetPortalTenancy` sets it from the person, **and** the explicit `brand_id`/`agency_id` filter; each layer is break-reverted alone; `docs/security/tenancy.md` gets a portal section                          | G5          |
| **Preview used to escalate**                                                        | It shows only what the client sees, needs the agency login, creates no session, writes no seen row; the wall is unchanged; parity test                                                                        | G11, G12    |
| **A preview token weakening the wall**                                              | Not built (B7)                                                                                                                                                                                                | G11         |
| **The notify email used to spam**                                                   | Admin or manager only, per-wave and per-person limits, one fixed body with no content, queued after commit, catcher-only outside production, counts only in the audit                                         | G10         |
| **Payload drift when an agency presenter gains a field later**                      | Portal presenters name each field and import no agency presenter (architecture test); shape test fails on any extra key; canary                                                                               | G1, G2, G3  |
| **An internal sentence reaching a version** (matrix `rationale` as the brief angle) | The script payload omits `brief.angle`; the canary seeds a `rationale` and a matrix-sourced angle                                                                                                             | G2          |
| **A script version for another creator under the new creator**                      | The "version sent for this creator" rule (B1, B4); a test with a Replace and carry-over                                                                                                                       | G8          |
| **A creator who must not be shown** (not put forward, erased, replaced)             | The tick row; E7 drops erased creators; replace deletes the tick; the canary seeds a hidden creator                                                                                                           | G2, G8, G14 |
| **XSS or unsafe links from agency text**                                            | Text rendering only; links `http` and `https` only (re-checked), `noopener noreferrer`; the portal CSP (`script-src 'self'`); image types are an allow-list                                                   | G16         |
| **The seen record exposing a client person**                                        | Never returned by any portal route (shape test, canary); personal data: cascade on Delete person, a registry rule, 12-month prune; no IP or browser                                                           | G9, G14     |
| **Wave name as an internal label shown to the client**                              | The panel says "The client sees this name"; open question 6                                                                                                                                                   | (decision)  |
| **Timing differences revealing that an id exists**                                  | The same code path for "not found" and "not shared" (one lookup, one answer); not measured here (a timing test is flaky; stated)                                                                              | (stated)    |
| **A removed person with an open page**                                              | The person gate on every request (PL-4.1); the same behaviour for images                                                                                                                                      | G6, G7      |

---

## B14. Tests and break-reverts

**Where they run** (the local-run rule applies; nothing runs in this prompt): **sqlite** in-memory for the fast Pest tests locally; **Postgres on a throwaway `pl42_test`** before any push (the PL-4.1 pattern; dropped after); **CI** runs the backend job (Postgres) and the portal and main jobs on push; **Playwright** runs locally on a throwaway `pl42_e2e` and in the `e2e-portal` and `e2e-main` CI jobs. A database name is printed before every database command; nothing touches `catalyst`.

| Gate | What it proves                                                                                                                                                                                                                                                                                                                                   | Break-revert                                                                                                             | Runs                                 |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------ | ------------------------------------ |
| G1   | **Shape test per JSON route** (E1 to E8): exact recursive key set                                                                                                                                                                                                                                                                                | add one key to a presenter                                                                                               | sqlite, pg, CI                       |
| G2   | **Canary over every portal route** (list from the router), every share state                                                                                                                                                                                                                                                                     | put `hypothesis` (or `rationale`, a decision note) into a presenter                                                      | sqlite, pg, CI                       |
| G3   | **Architecture:** portal presenters and `SharedWaveView` import no agency presenter or notes class                                                                                                                                                                                                                                               | import `ConceptPresenter` into the portal presenter                                                                      | sqlite, CI                           |
| G4   | **Same 404 matrix:** other brand, other agency, unshared section, unticked creator, malformed, missing: identical body and headers, on every route                                                                                                                                                                                               | remove the `brand_id` filter from the wave lookup                                                                        | sqlite, pg, CI                       |
| G5   | **Tenancy:** two layers, each alone blocks a cross-agency read                                                                                                                                                                                                                                                                                   | remove `SetPortalTenancy` (the explicit filter still blocks); then remove the explicit filter (the context still blocks) | sqlite, pg, CI                       |
| G6   | **Switch-off and removal take effect on the next request:** section, wave list, header; person removed → 401                                                                                                                                                                                                                                     | stop deleting the share row on switch-off                                                                                | sqlite, pg, CI                       |
| G7   | **Images:** the chain in B6 (a to h), `no-store`, no presigned or agency URL in any payload                                                                                                                                                                                                                                                      | change the header to `max-age=300`; drop the tick check on the photo                                                     | sqlite, pg, CI                       |
| G8   | **Sharing rules:** replace deletes the tick; remove cascades; copy copies no share; Scripts needs Creators; latest sent version for this creator; archived not shown; newer draft invisible                                                                                                                                                      | stop deleting the tick in `replace`                                                                                      | sqlite, pg, CI                       |
| G9   | **Seen:** written once per throttle window; not by preview, header, images or a 404; never in a portal payload; deleted with the person                                                                                                                                                                                                          | write the row from preview                                                                                               | sqlite, pg, CI                       |
| G10  | **Notify:** recipients (not removed, not erased), the person's language, after commit, limits (429), catcher only outside production, no names or content in mail, audit has counts only, 24 locales                                                                                                                                             | send on a mailer other than the catcher                                                                                  | sqlite, CI                           |
| G11  | **The wall, extended:** the pinned portal table gains the 13 routes (`true` for needs-a-person); direction B covers them; **the "no portal route takes an id" test is replaced** by the "every parameter is resolved through the person's brand" test (G4) in the same commit; a new check that no preview route sits under `api/v1/portal`      | add a portal route without listing it                                                                                    | sqlite, pg, CI                       |
| G12  | **Preview parity:** E2 to E8 equal between the portal person and the preview user; preview writes no session, no seen row                                                                                                                                                                                                                        | let preview pass a "share everything" viewer                                                                             | sqlite, pg, CI                       |
| G13  | **Policy matrix:** admin, manager, staff, other-agency admin × share, tick, notify, view, preview                                                                                                                                                                                                                                                | let staff share                                                                                                          | sqlite, CI                           |
| G14  | **Erasure and registry:** the new tables have rules; Delete person removes the views; an erased creator is not in E7                                                                                                                                                                                                                             | remove the registry entry (the coverage test goes red)                                                                   | sqlite, pg, CI                       |
| G15  | **Migrations** on `pl42_test`: up, down, up; the locks listed in B12 read from `pg_locks` on the rehearsal                                                                                                                                                                                                                                       | (rehearsal, not a break-revert)                                                                                          | pg local                             |
| G16  | **Web:** Vitest per page and state (loading, error, not shared, empty, each strip state), no `v-html`, locale parity (24), link rules; Playwright: nothing before sharing, share, appears, switch off, next click shows "not shared", image after off, preview equals portal, notify mail in the catcher, seen shows in the agency, 1600 and 390 | break the strip's locked state; break the image `no-store` header in E2E                                                 | local, CI (`e2e-portal`, `e2e-main`) |
| G17  | **Flags off:** walks 126 and 146 identical; the four-flag matrix test extended to the new buttons; the portal still answers "isn't available"                                                                                                                                                                                                    | render a button without the flag                                                                                         | local, CI                            |

Also: Pint, Larastan (level 8), vue-tsc, ESLint, Prettier as in every chunk. Counts and database names are reported with the results, as in PL-4.1.

---

## B15. Walk seed and a draft walk table

**Seed:** `Pl42WalkSeeder` (new, extends the PL-3.3 walk world: wave 7, SK and RO, Lucia and the other creators). It prints the database name first and stops if the name is `catalyst` or does not end in `_walk`. Made-up addresses on `example.test` only; Pedram's address is never in a seed. It adds: three USPs; two personas per market; three concepts per market with reference images (small generated PNGs on the local media disk) and links; four creators in SK with two to be put forward; scripts for Lucia: version 1 sent, version 2 sent, then a **draft edit after version 2** with the marker text `DRAFT-ONLY`; a second script never sent; a script whose version was sent for a **replaced** creator; internal notes with a marker; decisions with `note`, `comment` and `client_name` markers; client people Anna (active), Ben (invited), Cleo (removed access).

**The walk opens with Pedram's check of the two PL-4.1 design fixes** (ruling 17 of PL-4.1):

| #   | Step                                                                                                               | Expected                                                                                                                   |
| --- | ------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------- |
| 0a  | Brand page, **Client access** card, at 1600 and 390 wide, with Anna (Active), Ben (Invited), Cleo (Access removed) | The status pills start at the same left edge in every row; "last sign-in" starts at the same edge; no wrapping of the date |
| 0b  | The portal sign-in beside main's `/forgot-password` (centred layout), at 1600 and 390                              | Same surface, logo, card and title; the "Client portal" label above the title; the controls are the agency app's           |

| #   | Step                                                                                    | Expected                                                                                                                                                     |
| --- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 1   | Flags on in the walk database; Anna signs in on the portal                              | Home: "Nothing has been shared yet"                                                                                                                          |
| 2   | Agency admin: Strategy workspace header                                                 | "Share with client" and "Preview as client" present; with any flag off neither is there                                                                      |
| 3   | Preview before anything is shared                                                       | The preview shows the "nothing shared" state, nothing else                                                                                                   |
| 4   | Share Concepts for SK                                                                   | Anna's Home shows wave 7 with "SK"; the Concepts tab is open, the others "Not shared yet"                                                                    |
| 5   | Anna opens Concepts                                                                     | Three cards as drawn, plain status, no buttons, no `hypothesis`, no notes; images open in the viewer                                                         |
| 6   | Switch Concepts off, Anna clicks a card's image and then reloads                        | Image: not available at once; the page shows "not shared"; the agency Seen block still shows the earlier view                                                |
| 7   | Share Creators for SK, tick two creators                                                | Anna sees exactly two creators; the other two are nowhere (also not in the page source)                                                                      |
| 8   | Replace a ticked creator                                                                | The tick is gone; the new creator is not visible until ticked                                                                                                |
| 9   | Share Scripts for SK                                                                    | Lucia's script shows **version 2**; the `DRAFT-ONLY` text is nowhere; the never-sent script is absent; the "sent for another creator" script is absent       |
| 10  | Send version 3 (agency)                                                                 | At Anna's next load the script says "Version 3"                                                                                                              |
| 11  | Both languages; B-roll codes; reference images under their hook or line                 | As drawn                                                                                                                                                     |
| 12  | Share USPs, personas and the matrix                                                     | Plain read-only pages; no matrix rationale; no persona internals                                                                                             |
| 13  | Market switcher with RO unshared                                                        | RO is not offered; sharing RO adds its chip                                                                                                                  |
| 14  | Agency: Preview as client, compare with Anna's browser, section by section              | Same content; banner present; no "seen" row from the preview                                                                                                 |
| 15  | Notify client                                                                           | One email each to Anna and Ben (per open question 1) in the catcher, in their languages, no item names, plain link; Cleo gets none; Pedram's address nowhere |
| 16  | Press Notify again at once                                                              | The limit message; no second mail                                                                                                                            |
| 17  | Agency: the Seen block                                                                  | "Opened by 1 of 3 people"; Anna's name and times; Ben not                                                                                                    |
| 18  | Remove Anna's access while her portal tab is open                                       | Her next click: "link no longer works"; her image requests fail                                                                                              |
| 19  | Staff (not admin or manager) opens the Share panel                                      | Read-only; no Notify                                                                                                                                         |
| 20  | Brand B person (second brand in the seed) types brand A's wave key into the address bar | The same neutral page; nothing of A                                                                                                                          |
| 21  | Wave copied to a new wave                                                               | The new wave shares nothing                                                                                                                                  |
| 22  | German portal; one more locale                                                          | Strings translated; agency text untouched                                                                                                                    |
| 23  | Phone width (390) for the portal pages and the Share panel                              | No sideways scroll of the page; the strip scrolls inside itself                                                                                              |
| 24  | Walks 126 and 146 with all flags off                                                    | Identical                                                                                                                                                    |

---

## B16. Stage split and size

### Stage 1: backend (pushed, CI green cited)

In order: (1) the tenancy middleware and the wall-test rewrite for ids; (2) the four migrations and models, the policy methods, config, enums; (3) the share service, the agency routes (state, switch, tick, notify, seen) and the Replace and Remove hooks; (4) `SharedWaveView` and the portal presenters; the eight JSON routes with the shape tests, the canary and the architecture test; (5) the five image routes; (6) the seen record; (7) notify, the mailable and the 24 locales; (8) the preview routes and the parity test; (9) audit actions, `AuditPayloadKeys`, erasure registry rules, the prune command; (10) Postgres on `pl42_test`, the migration rehearsal, Pint, Larastan; **push, CI run cited**.

### Stage 2: web (local, walked)

- **2a:** `packages/client-view` extracted; portal shell (tabs, strip, markets), Home, Concepts, Creators and Scripts, image viewer; the agency Share panel, Notify, Seen and Preview. **Walk 1** (steps 0 to 20 above).
- **2b:** USPs, personas and the matrix pages; phone polish; the locale sweep. **Walk 2** (steps 21 to 24 and the three strategy pages).

### Does it fit one walk? Plainly: **no.**

Six sections, sharing, preview, notify and the seen record in **one walk** would be about 25 steps across two apps and a second user, plus the two design checks; and **one build in one stage** would be roughly one and a half to two times the size of PL-4.1 (PL-4.1: five tables, 5 portal routes, 6 agency routes, one portal app; PL-4.2: four tables, 13 portal routes, 13 preview routes, 5 agency routes, an extracted shared package, 3 pages with no frame). This is an estimate by counting, not a measured figure.

**Recommendation:** keep PL-4.2 as one chunk with **one backend push** and **two walks** (2a, 2b above). If time must be cut, in this order: (1) example-content thumbnails (already links only, open question 4); (2) the three strategy pages ship as plain lists first and are polished in a later pass (they have no frame); (3) only as a last resort, split the three strategy pages (USPs, personas, matrix) into a PL-4.3. I would **not** cut the seen record, preview, or notify: they are ruled in, they are small once the sharing model exists, and preview is what makes the walk possible without client sign-ins. Open question 7 asks Pedram to confirm the two-walk split.

---

## B17. The sprint PL-4 close-out (last step)

Same shape as the PL-3 close-out (`production-line-sprints.md` "PL-3 close-out", line 582), written **after** Stage 2's walks, as the last commit of the chunk:

1. **What was built per chunk** (PL-4.1, PL-4.2), with tips and CI run ids.
2. **Rulings index** (PL-4.1 rulings 1 to 17 and PL-4.2's), including the open-question answers.
3. **Checks and results:** migrations from empty on a throwaway `pl4_close`; flag states run alone (all off: walks 126 and 146 identical; partial states); **Audit, Erasure, Tenancy** with the CI evidence (the new audit actions, the new registry rules, the tenancy section, the wall test); full Pest on Postgres via CI; Playwright serial; Vitest; the portal build.
4. **Production-touching code from PL-4** (what runs for a normal campaign or with the flags off after a merge): the portal session middleware (prepended, path-keyed), `UserResource` `features.portal`, the new routes, the scheduler entries (the prune), `AuditAction`, `AuditPayloadKeys`, the registry, the `WaveCreatorService` change (a tick delete on replace), the new `apps/portal` deploy unit, the new CI jobs.
5. **Tech-debt rows opened and closed** in PL-4 (rows 77 to 81 so far, with their merge status).
6. **The merge checklist** (names only): the PL-4.1 rows 26 to 33 plus B18's.
7. **Differences from the plans** (where a ruling or the code changed a plan).
8. **Not run / not read** list. `main` untouched, no deploy-log entry.

---

## B18. PROD-DATA RISK for the build and merge-checklist additions

**PROD-DATA RISK (the build): NONE until a merge.** Nothing from `pl` is merged or deployed (`main` is at `09169b5a`). Locally, the build creates four empty tables in throwaway databases only; no flag is written outside a throwaway database; `catalyst` is never touched; mail goes to the catcher.

**When `pl` is merged**, the code that becomes live for normal traffic is the same set the PL-3 and PL-4.1 close-outs list, plus: the new routes (registered always, answer 404 or 401 without the flags), the `WaveCreatorService` change (runs only for a wave), the scheduler entry for the prune, and four empty tables. No production table is altered.

**Merge-checklist additions** (names only; continue the PL-4.1 numbering at 34):

| #   | What                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| 34  | **Privacy text: creators shown to a brand's people.** A third group now reads creator data: a brand's client people see a creator's photo, name, region, age, primary language, categories and example links. No repo text says so (A5.2). The privacy page (`catalyst-growth.com/legal/privacy`) is **not read**; master agreement clause 7.2 covers "the Brand's use … in connection with the Deliverables and Campaign". Owner: Pedram and the privacy-text owner (Jordan, as in row 30). Not legally reviewed. |
| 35  | **Privacy text: the seen record** (who opened which section of which wave and when, 12 months, visible to the agency, deleted with the person).                                                                                                                                                                                                                                                                                                                                                                    |
| 36  | **Storage access for portal people:** portal people read concept images, script images and creator photos **through the API** with the API's existing storage credentials; **no new bucket policy, no CORS rule, no signed link** is needed, and the private `media` bucket must stay private (the production bucket policy is **not read**). Confirm with the colleague who runs the bucket.                                                                                                                      |
| 37  | **Notify mail volume and sender:** "work ready" mail goes through the same sender and domain records as the sign-in mail (row 28); confirm the sending limits of the mail provider for the per-wave and per-person caps in B9.                                                                                                                                                                                                                                                                                     |
| 38  | **Trusted proxies** (row 29) now also matter for the image rate limits.                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| 39  | **Creator consent wording:** whether the creator-facing text ("How brands will see you") should name a brand's people explicitly. A text decision, not code.                                                                                                                                                                                                                                                                                                                                                       |

---

## Rulings of Pedram on this plan (build prompt) and what changed

The seven open questions below are answered by rulings 1 to 19 (listed in `production-line-sprints.md`, section "PL-4.2 rulings"). Where a ruling changed this plan, the plan reads as follows (the built field lists are in `pl-4-2-review.md`):

- **One chunk, one walk, one backend push** (ruling 1): B16's stage split stays as a work order, but there is one walk.
- **All six sections can be shared** (ruling 2): USPs per wave; personas, matrix, concepts, creators and scripts per market. Scripts can be on only while Creators is on for that market. (Question 3.)
- **Roles** (ruling 3): switching sharing, ticking and Notify are admin and manager; any agency role may read what is shared, the seen record and use Preview.
- **Creators** (ruling 4): the client sees only ticked creators; the field list is the one in `pl-4-2-review.md` (age is full years from the server; no contact details, date of birth, bio, handles, audience numbers, agency fields, campaign status or money).
- **Concepts** (ruling 5): a tick per concept, so B1 has a sixth table `wave_client_concepts`; a ticked concept is shown as it is now. Concept fields are those of frame 13:5062 (ruling 6); the hypothesis, product and payoff are not shown. `creative_angle` of a USP is not shown (ruling 7).
- **Example content** is links that open in a new tab, no thumbnails (ruling 8).
- **Scripts** (ruling 9): the latest SENT frozen version only, from the frozen copy; never a newer draft, never a never-sent script, never a version sent for a replaced creator under the new creator. The brief is shown as frozen (so the E8 line "No `brief.angle`" is replaced: the frozen angle is shown), with the overall setting, reference images and the recorded decision as plain status.
- **Notify** (ruling 11): to every person whose access is not removed (Invited and Active); one fixed email, no item names, sent after commit and not queued, so no address sits in `jobs` or `failed_jobs`. (Question 1: option A.)
- **Seen record** (ruling 12): one row per person, section, wave and market; first and last seen; 12 months; deleted with the person; never written by preview.
- **Images** (ruling 13): streamed by the API, person, share and tick re-checked on each request, `no-store`, no signed links.
- **Preview** (ruling 14): agency-side routes call the same builder; no client session; a parity test.
- **Allow-list** (ruling 15): dedicated presenters, no agency presenter imported, three guards.
- **Header tabs** (ruling 16): Home and Strategy & scripts only; the six section tabs have the frame's states plus "Not shared yet" (Stage 2, not built here).
- **The wall** (ruling 17): the old "no portal route takes an id" rule is replaced by "every parameter resolves through the signed-in person's brand; unshared, foreign and missing ids all answer the same 404 with the same body".
- **Sharing is never copied with a wave; a removed or replaced creator loses the tick; archiving a script removes it at once; deleting a concept removes it** (ruling 18).
- **Flag** (ruling 19): `portal_enabled` with the other three. No new flag.

## Open questions for Pedram

Seven. Each has the question in plain words, the options, my recommendation and the cost of changing it later.

**1. Who gets the "new work is ready" email: only people who have signed in, or everyone with access?**
The ruling says "the brand's active people". In the system a person is **invited** until their first sign-in, then **active**; an invited person has full access (they can sign in with an email and a code).

- **A. Invited and active, not removed (recommended).** Someone who has not signed in yet is exactly who needs the nudge.
- **B. Only people who have signed in at least once.**
  Cost later: small either way (one query line, the wording of the count on the panel, one test).

**2. Are concepts shown exactly as written, or does the agency tick each concept like it ticks creators?**
Today a concept has no "ready" state; editing sends it back to "Awaiting" on the agency side.

- **A. Live as written once the section is on for the market (recommended).** The agency decides the section is ready; fewer controls.
- **B. A tick per concept.** Half-written concepts can never show; one more control and one more table column.
  Cost later: A to B hides concepts a client already saw and needs a migration and UI (medium); B to A is small.

**3. Which creator fields may a brand's people see, and who clears the privacy text?**

- **A. The minimum (recommended):** photo, name, slot code, verified mark, region and country, age, primary language, categories, persona, up to 3 example links. No bio, no social handles, no audience numbers, no contact.
- **B. Add bio and social handles.** Not covered by any text read.
  Also: do the privacy and agreement texts need review before the merge? Recommended yes, as checklist rows 34 and 39, not before the build.
  Cost later: adding a field is an allow-list line plus a test (small); **removing a field after clients saw it cannot undo what they saw**.

**4. The frame draws three thumbnails for example content; the data holds links.**

- **A. Links only now (recommended):** up to 3 "Example content" link rows.
- **B. Thumbnails streamed through the portal** (needs a thumbnail source for portfolio items, another image route and its tests).
  Cost later: B is a small to medium addition in PL-5 or later; nothing in A blocks it.

**5. Four agency text fields are not drawn in the frames and might be internal: concept `product`, concept `payoff`, concept `hypothesis`, USP `creative_angle`.**

- **A. Show none (recommended).** `hypothesis` is a team assumption; the others are not drawn.
- **B. Show `product`, `payoff` and `creative_angle`; keep `hypothesis` out.**
  Cost later: moving a field onto or off the list is one line and one test line (trivial), except that what a client already saw cannot be recalled.

**6. The client sees the wave's name ("Wave 7" in the frame). Staff may use internal names.**

- **A. Show the wave name as it is (recommended), with the Share panel saying "The client sees this name".**
- **B. A separate client-facing title typed when sharing** (a new field on the sharing rows and one more input).
  Cost later: B is a column, an input and a presenter change (small); changing after clients saw an internal name cannot be undone.

**7. Size and walks.** Confirm: one chunk, one backend push, **two walks** (2a: sharing, concepts, creators and scripts, preview, notify, seen; 2b: the three strategy pages and the phone pass), with the three strategy pages as the first thing to move to a later pass if time runs short (B16).

- **A. As proposed (recommended).**
- **B. One walk** (long, and a failure late in it costs the whole walk).
- **C. Move the three strategy pages to a PL-4.3 now** (contradicts "PL-4.2 is the last chunk").
  Cost later: A can still become C; B cannot be shortened after the walk starts.

---

## Not read (named plainly)

- The privacy page at `catalyst-growth.com/legal/privacy`; the production `media` bucket policy; any CDN configuration.
- `ScriptStatusService`, `ScriptDecisionService`, `ConceptDecisionService`, `WaveCreatorCandidates`, `StepsPresenter`, `NotePresenter`, `NoteService`, `PortfolioItemPresenter` and `AgencyCreatorDetailResource` bodies; `ScriptImageStorage`.
- Whether `portal.php` language files are covered by a locale parity test; whether a queued portal mailable puts the address into the `jobs` table.
- Whether every creator in a wave signed the master agreement.
- The text of the "local-run rule §4.1" (named in the prompt; applied as: no test runs in this prompt).
- Real timings: all size statements are counts, not measurements.
