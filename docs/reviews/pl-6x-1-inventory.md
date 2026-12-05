# PL-6X.1 inventory: questionnaire and creator extras

Date: 2026-12-05. Branch `pl`, on top of `a1a46dc8`. Read-only work: no code, no migration, no push. No `.env` file was read (key NAMES come from `.env.example` in git and from config files). The databases `catalyst` and `catalyst_demo` and the `catalyst-*` containers were not touched. Nothing was started that needs stopping.

How to read it: every fact about today's code has `file:line`. **"not read"** means I did not read it. Paths are under `apps/` unless they start with `docs/` or `packages/`.

---

## I1. Client files today, and what 300 MB touches

| Fact                                                                                                                                                                                                             | Where                                                                                                                              |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| The table is `brand_files`: `ulid`, `agency_id`, `brand_id`, `original_filename`, `storage_key` (unique), `mime_type`, `size_bytes`, `file_type` string(16), `uploaded_by_user_id` (nullOnDelete), soft deletes. | `api/database/migrations/2026_11_17_100001_create_brand_files_table.php` (lock timeout at :34)                                     |
| There is **no column for "uploaded by a client person"**. The only author is a user.                                                                                                                             | same migration                                                                                                                     |
| The limit is `MAX_BYTES = 100 MB`, checked when the upload starts and again on complete.                                                                                                                         | `api/app/Modules/Brands/Services/BrandFileUploadService.php:36`                                                                    |
| Upload is ONE presigned PUT (no multipart). Start 49-100, complete 108-139, signed GET 144-156 (attachment disposition), delete 163-173. Prefix `agencies/{agency}/brands/{brand}/files/`.                       | same file                                                                                                                          |
| Allowed types are `NON_VIDEO` plus zip. Video and audio are refused.                                                                                                                                             | `api/app/Core/Storage/AttachmentMimeTypes.php` (list used at BrandFileUploadService start)                                         |
| `file_type` is `brief`, `research`, `guidelines`, `assets`, `other`. No "questionnaire" or "proof".                                                                                                              | `api/app/Modules/Brands/Enums/BrandFileType.php`                                                                                   |
| Five routes, all behind `waves_enabled`. Upload and delete: admin and manager. View and download: any agency role. The row is made in `completeUpload`; the audit holds filename, type, mime and size.           | `api/app/Modules/Brands/Routes/api.php:56-64`, `.../Policies/BrandFilePolicy.php:30-38`, `.../Controllers/BrandFileController.php` |
| The agency dialog hard-codes `MAX_BYTES = 100*1024*1024`. The text "100 MB" is in the app strings of all 24 locales (about lines 1771-1784 of each `app.json`).                                                  | `main/src/modules/brands/components/BrandFileUploadDialog.vue:35`, `main/src/core/i18n/locales/*/app.json`                         |
| The "Client files" panel is brand-level, behind `waves_enabled`.                                                                                                                                                 | `main/src/modules/brands/components/BrandClientFilesPanel.vue`                                                                     |

**What raising to 300 MB touches (in code):** the constant at `BrandFileUploadService.php:36`; the dialog constant at `BrandFileUploadDialog.vue:35`; the "100 MB" strings in 24 locales; the tests that mention 100 MB: `api/tests/Feature/Modules/Waves/BrandFileApiTest.php`, `.../Strategy/ConceptImageTest.php` and `ConceptLockTest.php` (these two may be about concept images, not brand files: not read), `main/src/modules/brands/components/BrandClientFilesPanel.spec.ts`. `size_bytes` is a big integer, so no column changes.

**What it touches outside code (not read):** PHP `upload_max_filesize` and `post_max_size`, the proxy body limit and the bucket policy of production. There is no `php.ini`, nginx file or Dockerfile in the repo. A single presigned PUT goes straight to the bucket, so PHP is not on the path for the AGENCY upload. `UploadLimitChecker` only reports PHP limits on `/health` (`api/app/Core/Health/UploadLimitChecker.php:29`; command `api/app/Console/Commands/CheckUploadLimits.php`). The bucket CORS and lifecycle needs for large uploads are recorded in `docs/reviews/pl-6-3-inventory.md:52-54`.

**Finding (new, important): the portal cannot upload straight to the bucket today.** The portal page sets `connect-src 'self'` and nothing else (`portal/public/_headers:4`), and an architecture test pins that: `portal/tests/unit/architecture/isolation.spec.ts:61-78`. A browser PUT to the storage host would be blocked. See I12-1.

---

## I2. Portal app

**Routing (front end).** `portal/src/router.ts:11-14`: `/b/:key` (sign-in), `/b/:key/code`, `/b/:key/home`, `/b/:key/w/:wave`, plus a catch-all `unavailable` (:16). Guards at :28-56 send an ended session to sign-in and a signed-in person to Home. Home is `portal/src/pages/HomePage.vue` (a list of shared waves; frame P05 changes it in chunk 2).

**API.** All portal routes are under `api/v1/portal` in `api/app/Modules/Portal/Routes/api.php`, behind guard `web_portal`, `EnsurePortalAccess`, then `SetPortalTenancy`. Two named limiters: `portal-answers` 60/min and `portal-comments` 30/min, each keyed by person id (`api/app/Modules/Portal/PortalServiceProvider.php:50-58`).

**How a person is identified on a write.** `EnsurePortalAccess` loads the person from the session, refuses a removed or erased person (`EnsurePortalAccess.php:60`), checks the remembered browser (:34), and puts the person on the request as the attribute `client_person` (:53). Controllers read `$request->attributes->get('client_person')` and build the actor with `ClientActor::client($p->id, $p)` (`PortalAnswerController.php:189-201`). **The body never carries a person id.** Writes carry a `request_id` uuid, so a retry is safe (`PortalAnswerController.php:47,67`). A target that is missing, foreign or not shared returns ONE fixed 404 (`PortalResponse::notFound`, `api/app/Modules/Portal/Http/PortalResponse.php:18-26`; `Cache-Control: private, no-store` at :16).

**Pinned route table.** `api/tests/Feature/Modules/Portal/PortalWallTest.php:198-245` lists every portal route; `:384` restricts route parameter names to `wave, market, creator, script, concept, image, comment`. A new route or a new parameter name (for example `question`, `file`) fails this test until it is added on purpose.

**Allow-list presenters.** `api/app/Modules/Portal/Services/SharedWaveView.php` names every key it returns; an architecture test pins that no agency presenter or `toArray()` is used. Images and photos leave only through `api/app/Modules/Portal/Http/PortalImageStream.php`: streamed from the API, never a storage link, `no-store`, `inline`, `nosniff`, a neutral download name (the agency's file name is never sent to the brand's people).

**Canary.** `Pl42WalkSeeder::CANARY` is a set of `CANARY_*` markers (`api/database/seeders/Pl42WalkSeeder.php:73`, hidden creator at :70). `PortalThreatGatesTest.php:65-75` checks a hostile string is in no queue, failed-job or audit row, and that the marker never appears in a portal response. A questionnaire has agency-only text (strategist notes, the agency's partner ID when it is empty, internal flags) that needs its own canary markers.

**Autosave and conflict needs today.** The portal has no autosave. The only precedent for "save as you type with a conflict answer" is the agency's `useBlockAutosave.ts` (revision number, 409 with the current value). The 60/min portal limiter is too low for typing (see plan, section 3).

**Sign-in.** E-mail plus code, 30 days, remembered browser (`client_devices`): `api/database/migrations/2026_11_30_100003_create_client_login_codes_table.php`, `..._100004_create_client_devices_table.php`. The person table is `client_people`: `ulid`, `agency_id`, `brand_id`, `name`, `email`, `email_normalized`, `status`, `preferred_language`, `invited_at`, `activated_at`, `removed_at`, `last_sign_in_at`, `erased_at`, `added_by_user_id`, `removed_by_user_id`; unique `(brand_id, email_normalized)` (`2026_11_30_100002_create_client_people_table.php:31-60`). **There is no "added by a client person" column** (chunk 2 needs it).

**Flag.** `PortalEnabled::active()` is `portal_enabled` AND `creators_scripts_enabled` (`api/app/Modules/Portal/Features/PortalEnabled.php`). The features payload for agency users is built at `api/app/Http/Resources/UserResource.php:72-99`.

---

## I3. PL-5 comment anchors

**Table.** `wave_client_comments` has `wave_id` NOT NULL with a cascade foreign key, `anchor_kind` varchar(12) (`2026_12_02_100001_create_wave_client_comments_table.php:44`), a CHECK on kinds `section, concept, creator, script, script_line, picture` (:101), a CHECK on author (client or agency, :102), and indexes that all start with `wave_id` (:87-89). It is wave-bound. A question belongs to a **brand**, not a wave.

**Resolver.** `ClientComments::resolveAnchor` (`api/app/Modules/Strategy/Services/ClientComments.php:48-124`). Limits: `THREADS_PER_ANCHOR = 100` (:38), `REPLIES_PER_THREAD = 50` (:40), checked at :147 and :159.

**Routes.** Agency: `api/app/Modules/Strategy/Routes/api.php:58-68`. Portal: in `Portal/Routes/api.php` under `waves/{wave}/comments` (pinned by `PortalWallTest.php:198-245`). The agency API wrapper is `main/src/modules/strategy/client/agencyComments.ts`.

**Shared UI.** `packages/client-view/src/commentStore.ts`, `write.ts:36-51` (the `CommentAnchor` type) and `api.ts`. The box is driven by a `CommentsApi` the host passes in, so a second host (questionnaire) can reuse the box and store. The anchor union and its label code need a `question` member.

**What a "question" anchor needs.**

- Server: a place to keep the thread rows that is not wave-bound (see plan, section 2, option Q-A), a resolver that accepts only a question key from the fixed definition, the same author, resolve, reopen and remove-text rules, the same caps, and the same "who may see it" gate.
- Portal: routes for list, add, reply under the questionnaire (not under a wave), a limiter, an allow-list view.
- Agency: routes for list, add, reply, resolve and reopen on a brand's questionnaire, and a way to show an "open question" count per question.
- Front end: a `question` anchor kind in `CommentAnchor` (`write.ts:36-51`), the box labelled with the question number, and tests in `packages/client-view` and in both hosts.

**Notification of a comment.** `ClientActivityNotifier` (`Strategy/Services/ClientActivityNotifier.php`) mails at most one message per recipient and wave in 30 minutes (`MAIL_WINDOW_MINUTES = 30`, :43; the mark query at :139). Its mark table is `agency_activity_mail_marks`, unique `(user_id, wave_id)` (`2026_12_02_100003_create_agency_activity_mail_marks_table.php`). It is wave-keyed, so a brand-level event needs a new key or a sibling table.

---

## I4. USP step fill and "Use as starting USPs"

- `UspService` creates a USP under the wave lock (`api/app/Modules/Strategy/Services/UspService.php`). The cap is `StrategyLimits::USP_MAX = 6`; title max 40, explainer max 400, creative angle 300, copy seed 300 (`StrategyLimits.php:13-29`). The colour is the first free of the 6 `UspColor` keys; position is max plus one; edits are last-write-wins per field; the audit holds ids and colour keys only.
- Routes: `Strategy/Routes/api.php:143-148`. A wave may already have USPs; some may be locked or in use by concepts.
- **There is no "import USPs from the brief" code today.** The brand-page frame shows a "Used for USP import" tag on a file, which has no code behind it.
- What the action must respect: the cap of 6 (the answers can have more rows, so the action must say how many were left out); the title and explainer limits (the client's text is longer or shorter; truncating silently is not allowed, so it must refuse or trim in the open); a wave that already has USPs (never overwrite or reorder; it appends, or refuses, per the open question); who may do it (admin and manager); which wave (a brand has many; the action is run from a wave's step 1); one explicit click, with a preview.
- Q20 "Key USPs" is a list of rows. Each row maps to a title and an explainer.

---

## I5. Agency settings and brand page

- **Settings:** `api/app/Modules/Agencies/Http/Controllers/AgencySettingsController.php` (admin only; keys inside the jsonb column `settings`; the handoff keys return 404 when the flag is off; the audit holds a snapshot), `UpdateAgencySettingsRequest.php`, `AgencySettingsResource.php`. The UI is `main/src/modules/settings/pages/SettingsPage.vue` (the handoff rule lives there). This is where a **partner ID per agency** fits: Section 8 reads it, the block is hidden when it is empty.
- **URL validation precedent:** `UpdateBrandRequest.php:75` uses the `url` rule on `website_url`. Laravel's `url` rule accepts a protocol list (`validateUrl`, `vendor/laravel/framework/src/Illuminate/Validation/Concerns/ValidatesAttributes.php:2628`); a booking link must use `url:https`.
- **Brand row:** `Brand.php` has an unused-looking `client_portal_enabled` column (fillable). `BrandController` audits `$brand->toArray()` on update and destroy, so **any new column on `brands` lands in an audit row** (BrandController update and destroy, `BrandController.php:155-175` for destroy). `UpdateBrandRequest` applies the "brand floor" (:84-107): an incomplete brand cannot be edited through it.
- **Brand delete is an archive** (soft delete), `BrandController.php:155-175`. I found no hard delete.
- **Brand page:** `main/src/modules/brands/pages/BrandDetailPage.vue` (flag-off pattern: a one-item `v-for` instead of `v-if`, :23-46), `BrandClientAccessPanel.vue`, `BrandClientFilesPanel.vue`.
- **Portal per brand:** `brand_portals` (`2026_11_30_100001_create_brand_portals_table.php`): `agency_id`, `brand_id`, `public_key`, no updated_at; the model only fills those three (`api/app/Modules/Portal/Models/BrandPortal.php`). The key is created with the first client person (`BrandPortalAddress::ensure`).
- Who may manage client access: admin and manager; delete person: admin (`api/app/Modules/Portal/Policies/ClientAccessPolicy.php`).

**Consequence:** the booking link is per brand and should not go on `brands`. The partner ID is per agency and goes in `settings` (precedent above). The plan puts the link in a new per-brand table.

---

## I6. Footage slots and uploader: what audio changes, what "Extra files" can reuse

| Part                 | Fact                                                                                                                                                                                                     | Where                                                                         |
| -------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| Limits               | 2 GiB max, 16 MiB parts, 5 MiB minimum part, 10,000 parts, SIGN_BATCH 10, part URL 15 min, play URL 15 min, download URL 5 min, idle 7 days, stuck 30 min, "what I said" 2000, note 1000, file name 255. | `api/app/Modules/Strategy/Footage/FootageLimits.php:14-41`                    |
| Container words      | Only `mp4` and `mov`; declared types `video/mp4`, `video/quicktime`.                                                                                                                                     | `FootageLimits.php:44-52`                                                     |
| Check by content     | `FootageSniffer` reads `ftyp`; it accepts the MP4 brands in `MP4_BRANDS` (:25) and MOV. **The `M4A ` brand is not in the list, and MP3 and WAV have no sniffer.**                                        | `FootageSniffer.php:25,42-60`                                                 |
| Completion           | Steps A/B/C; the sniffer is called at `FootageCompleter.php:167`, the container is written at :233.                                                                                                      | `FootageCompleter.php:108,167,233`                                            |
| Database             | `chk_footage_clips_container IN ('mp4','mov')`. Widening follows `2026_12_04_100003` (ADD NOT VALID, VALIDATE, DROP old).                                                                                | `2026_12_04_100002_create_footage_clips_table.php:50`                         |
| Slot-bound           | `footage_clips.slot_id` is NOT NULL, so extras cannot be clips.                                                                                                                                          | same migration                                                                |
| Storage seam         | `FootageStorage` interface and `S3FootageStorage` (multipart, ranged read).                                                                                                                              | `Strategy/Footage/FootageStorage.php`, `S3FootageStorage.php`                 |
| Sweeper and erasure  | `FootageSweeper`; erasure selections at `Erasure/.../Selections.php:164-170`; registry `ErasureRegistry.php:405-413`.                                                                                    | as named                                                                      |
| Edit lock            | "Until editing starts" is `EDITING_STAGES = ['in_edits','client_review','approved']`.                                                                                                                    | `FootageReviewService.php:43,163`                                             |
| Creator routes       | `Creators/Routes/api.php:237-245`. Agency review routes: `Strategy/Routes/api.php:94-99`.                                                                                                                | as named                                                                      |
| Creator picker       | `accept` string `video/mp4,video/quicktime,.mp4,.mov,.m4v,video/*` and a native `pickVideos`.                                                                                                            | `main/src/modules/creators/footage/footagePicker.ts:46`                       |
| Creator checks       | `VIDEO_MIMES` and `FOOTAGE_MAX_BYTES` (2 GiB)                                                                                                                                                            | `main/src/modules/creators/footage/footageLogic.ts:15,18,31,35`               |
| Agency player        | A `<video>` with a `cannotPlay` state (`@error`).                                                                                                                                                        | `main/src/modules/strategy/components/FootageReviewDialog.vue:47,107,113-118` |
| Declared mime column | `declared_mime` varchar(40).                                                                                                                                                                             | footage clips migration                                                       |

**What audio changes:** the container vocabulary (add `m4a`, `mp3`, `wav`), the sniffer (MP4-family `M4A ` brand; MP3 by ID3 or frame sync; WAV by `RIFF....WAVE`), the declared mime list, the DB check on `footage_clips`, the creator picker and checks, the agency review (an `<audio>` element and Download instead of a video), and the "kind" of what a slot holds (the slot rows say video today). Approve and re-film keep working because the clip row is the same.

**What "Extra files" can reuse:** the storage seam and the multipart protocol, the completer's A/B/C pattern, the sweeper, the erasure selection pattern, the limits class, the creator picker and the progress UI. **It cannot reuse the clip table** (slot-bound). It needs its own table. Photos (JPG, PNG, HEIC) need new sniffers (JPEG `FFD8FF`, PNG signature, HEIC `ftyp` brands `heic heix mif1 msf1`).

---

## I7. HEIC and audio in browsers (source: caniuse data, `Fyrd/caniuse` `main`, commit dated 2026-12-04T07:30:55Z, fetched 2026-12-05)

| Feature          | Chrome             | Firefox | Safari                          | Note                                                                                          |
| ---------------- | ------------------ | ------- | ------------------------------- | --------------------------------------------------------------------------------------------- |
| MP3 in `<audio>` | yes                | yes     | yes                             | caniuse feature `mp3`                                                                         |
| WAV in `<audio>` | yes                | yes     | yes                             | caniuse feature `wav`                                                                         |
| AAC (raw `.aac`) | yes                | partial | yes                             | Firefox: only AAC in an MP4 container and only if the OS has the codec                        |
| HEIF/HEIC image  | **no**             | **no**  | yes (macOS and iOS 17.0 and up) | Android Chrome: no                                                                            |
| M4A              | no caniuse feature |         |                                 | **not verified in a real browser**; check with `canPlayType('audio/mp4')` on the walk devices |

The MDN pages gave empty support tables, so caniuse was used. **How iOS converts HEIC when a file input says `image/*` (the picker may hand over a JPEG): not checked.** The ruling "HEIC is download-only" matches the data. For audio, the agency player must keep the `cannotPlay` fallback (Download stays).

---

## I8. Mail: every guard, every mail type, the smallest safe switch

**The guards (there are two places and a mailer config).**

1. `PortalMailer::isProduction()` is exactly `app()->environment('production')` (`api/app/Modules/Portal/Mail/PortalMailer.php:25-28`). `mailerName()` returns the default mailer in production and `portal_catcher` otherwise (:31-34). `send` (:37-45) and `queue` (:47-) both use it, so a queued portal mail keeps the name.
2. `BlockPortalMailOutsideProduction` listens to `MessageSending`; for a portal message outside production it cancels anything that did not come through `portal_catcher` or `array` (`Portal/Listeners/BlockPortalMailOutsideProduction.php:27-47`). It fails closed when the header is missing. Registered at `PortalServiceProvider.php:46`.
3. The catcher mailer: `config/mail.php:54-62` (host and port from `PORTAL_MAIL_CATCHER_HOST` and `_PORT`, default `127.0.0.1:1025`).
4. Tests: `PortalMailGuardTest`, `PortalMailTest` (`api/tests/Feature/Modules/Portal/`).

**The catcher is for portal mail ONLY.** Only the three `PortalMailable` classes (`ClientCodeMail`, `ClientInvitationMail`, `ClientWorkReadyMail`) go through `PortalMailer`. The other **36** `Mailable` classes use `config('mail.default')` (`MAIL_MAILER`, default `log`, `config/mail.php`): Agencies, Campaigns, Creators, Identity, Messaging, `Strategy/Handoff/HandoffBriefMail` and `Strategy/Mail/ClientActivityMail`. On staging they are real if `MAIL_MAILER` is smtp/ses; **the staging value of `MAIL_MAILER` is not read.** The `MessageSending` event carries no mailer name (vendor event class), so a global listener cannot tell which mailer a message used.

**Where staging fails today.** With `APP_ENV` not `production`, portal mail goes to the catcher host; on staging nothing listens there, so portal code and invitation mail is lost (the sender catches the error: `SendClientInvitation.php` logs `portal.invitation.failed`). With `APP_ENV=production` on staging, portal mail is real. So "staging sends real mail to any address" is not reachable for portal mail without a change.

**Smallest safe switch (proposed).**

- ONE setting: env `MAIL_REAL_DELIVERY_ENV`, config `mail.real_delivery_environment`, default empty. When it holds a name, and `app()->environment()` equals that name, the app is "a named real-delivery environment". It is **ignored** when the name is `production`, `local` or `testing`, or when empty. (So production and local never change.)
- ONE policy class (`MailDeliveryPolicy`) with `deliversForReal(): bool` = production OR named environment. `PortalMailer::mailerName()` and `BlockPortalMailOutsideProduction` replace `isProduction()` with it. Nothing else changes in those two files.
- ONE global `MessageSending` listener that applies on the named environment only: it removes any To, Cc, Bcc address whose domain is reserved, and cancels the message if none is left. It logs counts only (never an address).
- Reserved: `.test`, `.example`, `.invalid`, `.localhost`, and the domains `example.com`, `example.org`, `example.net` (RFC 2606 names). **The walk seeders use `@pl32-walk.local` and `@pl32-walk-b.local`** (`api/database/seeders/Pl32WalkSeeder.php:59,61`); `.local` is not on the ruling's list. See I12-6.
- A "mail census" test lists every `Mailable` class (36 + 3) so a new mail type cannot slip in unclassified.

**Where the reserved-domain skip sits:** in the new global listener, registered once in a provider (the same place as `PortalServiceProvider.php:46` or a core provider), after the portal guard.

**Not read:** the production and staging `MAIL_MAILER`, any provider-side allow-list, and whether the staging host has an outgoing mail account.

---

## I9. Configuration keys (names only)

Source: `git grep` of `HEAD` for `env('X')` in `config`, `app`, `bootstrap`, `routes`, `database` (182 names), `.env.example` read from git, `vite` env files named in `apps/*/vite.config.ts` and `.env.example` of each app. No `.env` file was read. The full per-key table, with the three groups, is in `pl-6x-1-plan.md`, section 10.

**New since `origin/main`:** API `FRONTEND_PORTAL_URL`, `PL23_BIG_FILES` (read by `getenv` in `Pl23WalkSeeder.php:286`), `PORTAL_CODE_HMAC_KEY`, `PORTAL_CODE_MIN_RESPONSE_MS`, `PORTAL_MAIL_CATCHER_HOST`, `PORTAL_MAIL_CATCHER_PORT`, `PORTAL_MAIL_FROM_ADDRESS`, `PORTAL_MAIL_FROM_NAME`, `PORTAL_MAIL_REPLY_TO_ADDRESS`, `PORTAL_SESSION_COOKIE`. Admin web: `VITE_PORT`. Portal web (all new): `VITE_API_BASE_URL`, `VITE_PORT`. Dev-only (proxy): `CATALYST_ADMIN_API_PROXY_TARGET`, `CATALYST_PORTAL_API_PROXY_TARGET`, `CATALYST_PORTAL_PORT`.

**Gap:** `.env.example` lacks many keys the code reads. Upload limits: `api/config/uploads.php` defines only avatar and logo caps. Production PHP and proxy values: not read.

---

## I10. Erasure and audit for questionnaire personal data

- **Registry:** `api/app/Modules/Erasure/Registry/ErasureRegistry.php` has a `TableRule` per table; `RegistryVerifier` fails on any table or column not classified. Every new table needs a rule. `client_people` is at :457-462. Footage rules at :405-413.
- **Delete person:** `ClientPeopleService.php:184-204`. The person must be removed first; it calls `endEverything`, scrubs the audit IP (`ClientPersonAuditScrub`), then deletes the row. Comment author keys use `nullOnDelete` ("former client contact").
- **Audit keys:** metadata holds ids and codes only. `AuditPayloadKeysGuardTest` enforces literal keys; `api/app/Modules/Erasure/.../AuditPayloadKeys.php` decides each key (kept or scrubbed). New `AuditAction` cases go in `api/app/Modules/Audit/Enums/AuditAction.php`.
- **What is personal in a questionnaire:**
  - Q1 to Q3 are people (name, role, e-mail). Q1 is prefilled from the signed-in person: a COPY of that person's data. Q3 is a **third party** (contracts and invoices) who is not a client person at all.
  - Free text (Q8-Q12, Q15, Q19, Q21-Q23, Q25-Q27, Q28-Q29) can hold names; the code cannot find them.
  - "Who answered" is a person reference.
  - File names in Client files (the creator-erasure rule already scrubs names; see plan).
- **Brand deletion:** an archive only (`BrandController.php:155-175`); I found no path that hard-deletes a brand, its files or its objects, **not read: what an agency-level deletion does with `brand_files` objects.**
- **Needed (plan sections 2 and 8):** people rows in a table of their own so "Delete person" can find the copy by person id and by e-mail; answered-by as `nullOnDelete`; a rule for every new table; audit rows with ids and codes only (no answer text, no file name).

---

## I11. Figma file `lYy90qzKk029vjoVCPExs2` (read with `get_design_context`)

**Read:** P01 (215:2), P04a (228:2), P04b (229:2), P04c (230:2), P04d (231:2), P04e (232:2), P04f (233:2), P04g (234:2), P04h (235:2), P04i (236:2), P04j (237:2); the brand page "01 · Brand page – Waves" (13:2); the top bar (245:208) by metadata only.
**Not found:** none of the requested questionnaire frames was missing.
**Not read:** P02, P03, P05 to P10 and the REF frames (chunk 2 and others).

**Count per section, from the frames' own "n of 35" numbers (0, 3, 7, 12, 17, 23, 27, 29, then 35): 3 / 4 / 5 / 5 / 6 / 4 / 2 / 6 = 35.** This is my reading; the ambiguity is below.

| #   | Section                 | Question                                                                   | Kind                      |
| --- | ----------------------- | -------------------------------------------------------------------------- | ------------------------- |
| 1   | 1 Business snapshot     | Primary contact (name, role, e-mail; prefilled from the signed-in person)  | person row                |
| 2   | 1                       | Who signs off creative and performance decisions                           | person rows (add another) |
| 3   | 1                       | Who handles contracts and invoices (third-party personal data)             | person row                |
| 4   | 2 Commercial goals      | Primary goal(s) (4 options, several)                                       | choice                    |
| 5   | 2                       | Target CPA (EUR per order)                                                 | number                    |
| 6   | 2                       | Target ROAS (optional, x)                                                  | number                    |
| 7   | 2                       | Monthly spend range (6 bands) plus "current or planned"                    | choice                    |
| 8   | 3 Audience truths       | Primary audience                                                           | text                      |
| 9   | 3                       | Secondary audience (optional)                                              | text                      |
| 10  | 3                       | Biggest pain point                                                         | text                      |
| 11  | 3                       | Biggest emotional driver                                                   | text                      |
| 12  | 3                       | One sentence why customers choose you (160-character counter)              | text                      |
| 13  | 4 Brand and voice       | How should the brand feel (6 tags, up to 3, plus "Other (please specify)") | choice                    |
| 14  | 4                       | How provocative (5-step scale)                                             | choice                    |
| 15  | 4                       | Tone or messaging red lines                                                | text                      |
| 16  | 4                       | Brand guidelines (required)                                                | file                      |
| 17  | 4                       | Tone of voice guidelines (optional)                                        | file                      |
| 18  | 5 Product and offer     | Products (name plus link rows)                                             | rows                      |
| 19  | 5                       | Core benefit                                                               | text                      |
| 20  | 5                       | Key USPs (rows, "Add USP")                                                 | rows                      |
| 21  | 5                       | Pricing or plans                                                           | text                      |
| 22  | 5                       | Offers, trials, guarantees                                                 | text                      |
| 23  | 5                       | Top 3 objections (3 rows)                                                  | rows                      |
| 24  | 6 Performance history   | Channels currently active (7 options)                                      | choice                    |
| 25  | 6                       | What has worked best                                                       | text                      |
| 26  | 6                       | What has clearly not worked                                                | text                      |
| 27  | 6                       | The biggest mistake if we ignored one past learning                        | text                      |
| 28  | 7 Proof and constraints | Testimonials, stats, press or claims (with "Upload proof")                 | text plus file attachment |
| 29  | 7                       | Legal or compliance constraints                                            | text                      |
| 30  | 8 Access and assets     | View-only Figma access                                                     | link                      |
| 31  | 8                       | Existing ads                                                               | link                      |
| 32  | 8                       | Brand-owned imagery or stock libraries                                     | link                      |
| 33  | 8                       | Logos, fonts, iconography                                                  | file                      |
| 34  | 8                       | Meta ad account ID                                                         | text                      |
| 35  | 8                       | TikTok Business Center ID (optional)                                       | text                      |

The partner-ID block in Section 8 (agency-set, hidden when empty) and its "I've added Catalyst as a partner" checkbox are **not** counted as questions.

**Ambiguity to confirm (open question 1):** P04g shows three controls (claims, upload proof, legal), which would be 36. I count "Upload proof" as an attachment of Q28 to reach 35.

**Where the frames conflict with the rulings:**

1. P04a: people are set "Can approve" in the portal. Ruling: no permission levels.
2. P04b: targets "shown to the strategist on every concept". Ruling: answers page only.
3. P04d: red lines "become brand guardrails for every concept and script". Ruling: not wired this sprint.
4. P04d: "up to 100 MB". Ruling: 300 MB.
5. P04e: USPs "become the starting USP cards in Strategy step 1". Ruling: one explicit action, never automatic.
6. P04i: "Jess is notified" does not say who is notified. Open question 4.
7. P04i shows optional skipped questions as complete and "34 of 35" with one required empty; P04a shows 0 of 35 at the start. Do optional skips count? Open question 2.
8. The brand page frame says "24 of 24 questions": stale against 35.
9. P04h hard-codes `design@catalyst.app` and a partner ID `4161167693942971`. The partner ID is the agency setting; the source of the e-mail is unknown (open question 6).
10. P04a says "About 20 minutes"; P01 says "about 15 minutes".
11. The top bar has a bell with a badge; the chunk-2 ruling says no bell (chunk 2, data model only: raise at that plan).

The brand page frame shows "Send questionnaire" and "Upload files" buttons, the row "Client onboarding questionnaire · Added automatically · Submitted by Anna K. (Bolt Food) · Sep 28, 2026 · 24 of 24 questions answered · Completed · View responses", and a dropzone "up to 100MB".

---

## I12. What today's code makes hard or risky

1. **Portal cannot reach the bucket (hard).** `connect-src 'self'` (`portal/public/_headers:4`) and the pinning test (`isolation.spec.ts:61-78`). A 300 MB upload from the portal needs either (A) direct multipart to the bucket, which needs a CSP change per environment, a bucket CORS rule for the portal origin and an edit of the isolation test, or (B) relaying 16 MiB parts through the API, which needs PHP and proxy body limits of at least 17 MB (not read) and API bandwidth. Plan recommends A.
2. **Comments and mail marks are wave-bound** (I3). A question is brand-level. A new sibling table is safer than altering live PL-5 tables.
3. **New columns on `brands` leak into audit and meet the floor check** (I5). Use new tables.
4. **Footage is slot-bound and MP4/MOV-only** (I6): clip table, DB CHECK, sniffer, picker, native `pickVideos` all need work for audio; extras need a new table.
5. **Portal rate limiter 60/min** (`PortalServiceProvider.php:50-53`) is too low for autosave. A new named limiter is needed, and the pinned route table and param-name list need on-purpose edits.
6. **Walk-seed domains are not reserved.** `@pl32-walk.local` is not `.test` etc. If walk data is seeded on a real-delivery staging, notification mail to those addresses would be attempted. Also the walk password is a public constant (`Pl32WalkSeeder.php:67`).
7. **Existing walk seeders only run in `local` and `testing`** (`Pl63WalkSeeder.php:74-76`). A staging seed needs its own guarded command; it cannot reuse the seeder as it is.
8. **Mail guard only covers portal mail** (I8). The other 36 mail types follow `MAIL_MAILER` (not read for staging).
9. **Personal data in answers** (I10): third-party contacts and free text; "Delete person" cannot find them. Residual risk must be recorded.
10. **Bucket and proxy limits for 300 MB** (I1) and the 2 GB extras: production values not read.
11. **A brand has no "who answered what" structure today**; `client_people` removal is by status, not delete (`ClientPeopleService.php:184-204`): removed people's answers must stay shown ("former client contact").
12. **Notification type touches many files** (I3, plan section 5): backend enum, route keys contract, push, 24 locale files and the parity test.
13. **`BrandFileType` has no questionnaire types**; "they land in Client files with a type" needs a fixed mapping or a new type.
14. **The existing 100 MB single PUT** is not resumable. At 300 MB on a phone network a failure restarts the file. Multipart (reuse) is better but only for the portal path (open question 9).
