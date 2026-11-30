# PL-4.2 review file

Stage 1 (backend) build, from `pl-4-2-plan.md` and `pl-4-2-inventory.md` (local `51402d02`), rulings 1 to 19 of the build prompt.
One line per S-step.

- **S1 done (migrations):** five new tables (`wave_client_shares`, `wave_client_creators`, `wave_client_concepts`, `client_section_views`, `client_notifications`), additive, `lock_timeout 5s`; rehearsed on `pl42_test` (up, down, up; locks in `pl-4-2-migration-rehearsal.md`). One more table than the plan: the tick per concept (ruling 5).
- **S2 done (tenancy for portal requests):** `SetPortalTenancy` (layer 1) sets the person's agency into the tenancy context after `EnsurePortalAccess` and puts the previous value back in `finally`; it fails closed (401) if the person gate did not run before it. The explicit brand and agency filter (layer 2) is in the portal queries (S4) and is break-reverted on its own there. `PortalTenancyTest` 4 passed (sqlite). Break-revert in `pl-4-2-break-reverts.md`.
- **S3 done (sharing model and agency endpoints):** `ClientSharingService` (section on or off per wave for USPs and per market for the other five; a tick per creator; a tick per concept) under the wave's row lock, an archived brand is read-only, idempotent, one audit row per real change with literal keys (`wave`, `section`, `market`, `wave_creator`, `concept`; ids and words only). Four routes under `agencies/{agency}/brands/{brand}/waves/{wave}/client-sharing` (state, sections, creators/{slot}, concepts/{concept}): four flags (404), brand (404), wave (404), then the role: any agency role reads, admin and manager change (`ClientSharingPolicy`). Scripts need Creators for the market; Creators off takes Scripts with it. Replace deletes the tick in the same transaction (new line in `WaveCreatorService::replace`, a production-touching change that only runs for a wave). Removing a slot and deleting a concept remove their tick through the foreign keys. 7 audit actions added with the enum pin test. `ClientSharingTest` 11 passed on sqlite and on `pl42_test`. Not yet tested here: a copied wave carries no sharing (S12). **Correction to the line above:** the S2 test run happened on `pl42_test` (Postgres), because an exported `DB_*` environment from the rehearsal was still set in my shell; it passes on sqlite too (re-run). From here each run states its database.
- S4 done (local): portal builders and 8 routes; walk seeder (S11) added with its test; WavePortalTest 7 tests, 3 break-reverts logged.
- S5 done (local): 5 image routes (concept file/thumbnail, script file/thumbnail, creator photo), streamed, no-store; PortalImageTest 4 tests, 4 break-reverts (one gap found and closed).
- S6 done (local): wall pin lists the 13 new portal routes; old no-id rule replaced by the same-404 rule; both directions run over every route; 3 break-reverts logged.
- S7 done (local): 13 preview routes on the agency stack, the same builder; ClientPreviewTest 3 tests, parity over 15+ routes x 3 roles; 2 break-reverts (one gap closed).
- S8 done (local): SeenRecorder on the five section routes (not Home, header, images, preview, misses); throttle 5 min; agency read in the sharing state (usps_seen and per market seen); daily portal:prune-seen (12 months; a scheduler entry for the merge list); SeenRecordTest 5 tests.
- S9 done (local): POST client-notify (admin, manager), one fixed ClientWorkReadyMail in 24 locales (machine-written, to be read by a native speaker), not queued, rate-limited 1 per wave per 10 minutes and 12 per brand per day; ClientNotifyTest 6 tests; jobs check done, PL-4.1 invitation finding.
- S10 done (local): erasure registry rules for the 5 tables, audit keys decided (recipients, section, wave_creator), tenancy.md section 3.1; Sentry scrubbing files untouched (no diff against 51402d02); the logs written by this stage carry a class name only.
- S12 done (local): PortalGatesTest 8 tests (G3, G6, G8 x2, G10 with 24 locales, G11, G14, G17); 5 break-reverts, 1 stated gap.
- S11 done (local): `Pl42WalkSeeder` (and its cleanup) on top of the PL-3.3 walk: ticked and unticked concepts, a draft edited after sending, an archived sent script, a hidden creator, a photo, example links, people Anna, Ben, Dora and Ines, and marker words for the canary tests; `Pl42WalkSeederTest` 4 tests.
- Pre-push gates (local): Pest by folder on sqlite and on `pl42_test`; Pint and Larastan clean; web unit suites, vue-tsc and ESLint run (see the close-out in `production-line-sprints.md`). Late fixes: the strategy GET-no-write walk and the strategy schema test, the waves route-count pin, and Larastan findings in the new portal code and tests.

## Final client field list per page (as built)

Every key not named here is not sent. Ids are ulids. `?` may be null.

- **Home** (`GET waves`): `data[]`: `id`, `name`, `shared_at`, `markets[]`: `id`, `code`, `name`.
- **Wave header** (`GET waves/{wave}`): `id`, `name`, `usps`: `shared`, `count`, `approved`; `markets[]`: `id`, `code`, `name`, `sections[]`: `section`, `shared`, `count`, `approved`. Count and approved are null when not shared.
- **USPs**: `audience_title`; `usps[]`: `id`, `color_key`, `position`, `title`, `explainer`. (No `creative_angle`.)
- **Personas**: `id`, `slot`, `color_key`, `code`, `title`, `name`, `pronoun`, `summary`, `core_job`, `need`, `drivers[]`, `goals[]`, `self_talk[]`, `barriers[]`, `angles[]`: `usp_title`, `color_key`, `explanation`.
- **Matrix**: `usps[]`: `id`, `title`, `color_key`, `position`; `personas[]`: `id`, `slot`, `color_key`, `code`, `title`, `name`, `summary`; `cells[]`: `persona`, `usp`, `level`, `message_line`. (No rationale, no source.)
- **Concepts** (only ticked): `id`, `number`, `title`, `status`, `decided_at`, `persona`: `code`, `title`, `color_key`; `funnel_stage`, `funnel_note`, `angle`, `primary_message`, `hook`, `format_visual`, `key_points[]`, `cta`, `usps[]`: `title`, `color_key`; `images[]`: `id`, `filename`, `has_thumbnail`; `links[]`: `url`, `title`, `domain`. (No hypothesis, product, payoff, origin, notes.)
- **Creators** (only ticked): `id`, `slot_code`, `name`, `verified`, `country_code`, `region`, `age`, `primary_language`, `categories[]`, `persona`: `code`, `title`; `example_links[]`: `url`, `domain`; `has_photo`; `decision`; `scripts[]`: `id`, `number`, `version`, `sent_at`, `decision`. (No contact details, date of birth, bio, handles, audience numbers, agency fields, campaign status or money.)
- **Script** (latest sent frozen version): `id`, `number`, `version`, `sent_at`, `creator_name`, `languages[]`, `brief`: `persona`, `usps`, `angle`, `duration_seconds`, `setting`; `hooks[]`: `letter`, `shot_type`, `visual_description`, `audio`, `overlay`, `images[]`; `lines[]`: `number`, `cta`, `shot_type`, `visual_description`, `texts`, `broll[]`: `code`, `shot_type`, `description`; `images[]`; `decision`.
- **Images**: the file or thumbnail only (concept, script, creator photo), `no-store`.

## Differences from the plan

- A sixth table, `wave_client_concepts` (ruling 5).
- The home list carries no `sections[]`; the header carries them per market.
- Creators send `country_code` (not `country`) and no `id` on links; concept `persona` and `usps` carry no ids; links carry no `id`.
- The script brief shows the frozen `angle` (ruling 9: the brief as frozen); the plan said no `brief.angle`.
- Notify is not queued (sent after commit), so no address reaches `jobs` or `failed_jobs`.
- The preview has 13 routes; the portal has 13 new routes (8 JSON, 5 images).

## Stage 2 (web), local, not pushed

- **Part 0 done:** CI times reported; `timeout-minutes` on all six CI jobs (backend 70, frontend 20, e2e-main 50, e2e-admin 10, portal 10, e2e-portal 10); the PL-4.1 invitation mail is no longer queued (sent after commit through `PortalMailer::send`), with a canary test on `jobs` and `failed_jobs` and a break-revert; Prettier and CI-time rows 82 and 83 in the tech-debt table (renumbered from 77 and 78, which were already taken). Portal folder: sqlite 164 passed (2 skipped), `pl42_test` 166 passed. The edited `.github/workflows/ci.yml` was parsed with the `yaml` 2.8.4 package from the repo's pnpm store (node): 0 errors, 0 warnings, six jobs, timeouts 70/20/50/10/10/10.
- **Part A done (local):** `packages/client-view` (`@catalyst/client-view`): the read-only views for the six sections (strip, market switcher, concept card, creator card, script, image viewer, USPs, personas, matrix, the states), fed by an `api` object the host passes in; plain text only, no agency import, own strings in 24 locales (`cv.*`), 50 unit tests incl. locale parity, `v-html`, template-ref-in-`v-for` and no-agency-import gates (each break-reverted). `pnpm-lock.yaml` gained 51 lines (the new package only).
