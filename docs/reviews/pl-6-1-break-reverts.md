# PL-6.1 break-reverts

Each gate is shown red by undoing the line it protects, then green again.

| Step  | Gate                                          | Undo                                                                        | Result                                                                          | Restored            |
| ----- | --------------------------------------------- | --------------------------------------------------------------------------- | ------------------------------------------------------------------------------- | ------------------- |
| S1    | A normal campaign never reads the flag        | `WaveWording::applies` asks `HandoffEnabled::active()` before `isForWave()` | `HandoffFlagTest` 1 failed, 4 passed (the "no Pennant read" test)               | 5 passed            |
| S3    | Wave wording only when `WaveWording::applies` | listener: `$wave = true`                                                    | 5 failed (wave test and the normal/flag-off tests, plus the old exact-bag test) | restored, 60 passed |
| S3    | Wave campaign gets the candidate outcome      | listener: `$wave = false`                                                   | 1 failed                                                                        | restored            |
| S3    | Push variant only when the bag says `wave`    | factory: variant always                                                     | 2 failed                                                                        | restored            |
| S4    | Creator reads exclude a hidden assignment     | remove the global scope on `CampaignAssignment`                             | canary (R-D) and R-C test red (2 failed)                                        | restored            |
| S4    | The creator's application reads `pending`     | jobs-board subquery CASE serves `accepted`                                  | R-C test red (1 failed)                                                         | restored            |
| S4    | No notice for a silent candidate              | notifier: `silent` check off                                                | canary and S4 test red (2 failed)                                               | restored            |
| S4    | No thread for a silent candidate              | thread listener: `silent` check off                                         | S4 test red (1 failed)                                                          | restored            |
| S5    | "contracted" never served to a wave creator   | `servedStatus` returns the raw status                                       | 1 failed                                                                        | restored            |
| S5    | Normal rows carry no wave keys                | wave rule becomes "campaign exists"                                         | 2 failed (both normal/flag-off cases)                                           | restored            |
| S9    | The draft form is refused on a wave campaign  | refusal off                                                                 | 1 failed                                                                        | restored            |
| S3/S5 | Chat line fork only on a wave campaign        | fork condition `&& false`                                                   | 1 failed                                                                        | restored            |

Note on R-D: "remove the filter from one read at a time" does not apply as worded: the filter is ONE global scope on `CampaignAssignment` (plus the application-status CASE), not a filter per read. Removing the scope turns the canary red; removing the CASE turns the R-C test red.
| S6 | A wave candidate creates no calendar block | listener guard off | 1 failed (invited accept) | restored |
| S6 | A wave candidate holds no exclusivity before `confirmed_at` | exclusivity NOT EXISTS neutralised | 2 failed | restored |
| S6 | An invited accept on a wave campaign writes the candidate marker | marker write off | 1 failed | restored |
| S6 | The block guard is wave-only | guard applies to every campaign | 2 failed (normal and flag-off keep their block) | restored |
| P1 | Exclusivity SQL has the candidate leg only with the hand-off flag on | leg added for every campaign | `Pl61ExclusivityParityTest` 1 failed (SQL has the leg with the flag off) | restored |
| P2 | The agency cannot write to or open a hidden applicant's thread | guard off | 1 failed (send, open, attachments, read all went through) | restored |
| S7 | After "not selected" an applicant reads `rejected`, never `accepted` | the `rejected` branch of the job-board CASE neutralised | 1 failed | restored |
| S7 | "Not selected" has its own audit verb | the ending logged as `assignment.cancelled` | 6 failed | restored |
| S7 | The card moves to Dropped | `WaveCreatorBoardRules::drop` removed | 1 failed | restored |
| S7 | The client's share tick is removed | tick delete removed | 1 failed | restored |
| S7 | Admin and manager only | policy returns true | 1 failed (staff got 200) | restored |
| S7 | An applicant is revealed (the outcome only) | reveal update limited to 0 rows | 2 failed | restored |
| S7 | The client-approved warning must be confirmed | check disabled | 1 failed | restored |
| S7 | A contract attached refuses | check disabled | 1 failed | restored |
| S8 | An invite reopens a not-selected row (controller edge) | edge disabled | 1 failed | restored |
| S8 | Only reason `not_selected` reopens (machine) | reason check disabled | 1 failed (the machine test) | restored |
| S7 web | Preferences row hidden with the flags off | `handoffOnly` gate neutralised | 10 failed (templates and page specs) | restored |
| S10 | Chat line fork reads only the wave context | the fork made unconditional | 5 failed (chat line and counts differ from 15e742e3) | restored |
| S10 | Wave wording needs a wave campaign | `applies()` reduced to the flag | 1 failed (a normal campaign with all five flags on differs) | restored |
| S10 | Messaging guard skipped for normal campaigns | guard reads the marker on every campaign | 5 failed (extra query on message send, counts differ) | restored |
| S13 | "Not selected" frees a block or hold | the delete removed | 1 failed | restored |
| S13 | "Not selected" archives the scripts | archive off | 2 failed (archive test and the rollback test) | restored |
| S13 | The notice leaves only after the commit | notifier called inside the transaction | 4 failed | restored |
| S12 | The walk seeder puts Martin's card in Filming | target stage changed | 2 failed | restored |
| S12 | The walk seeder's silent applicant is accepted through the product | accept replaced by reject | 2 failed | restored |
| P3 | The flag allowlist pin | (the pin test itself compares the list; a missing entry fails it) | not separately reverted | n/a |
| S10 (CI fix) | The faker brand slug is not compared | the slug replacement in `Pl61NormalScenario::scrub` switched off | S10 story tests red when `Campaigns` runs first (the CI failure reproduced); green again with it on |
| S10 (CI fix) | The application name is pinned for the mail text | the `config(["app.name"])` line off, empty `.env` | 5 of 7 S10 tests red (the CI failure reproduced); green with it on |

## Vacuous assertions (Stage 2, Part 0b)

Pattern: `->not->toContain(A, B)` / `->not->toHaveKeys([...])` / `->not->toHaveKey(k, v)` in Pest pass unless every value holds. 29 sites, repaired to one negation per value. Planted, red, restored:

| Test                                                         | Planted                                    | Result   |
| ------------------------------------------------------------ | ------------------------------------------ | -------- |
| `WaveApiTest` B12 (`not->toHaveKeys` agency_id…)             | `'agency_id'` in `WaveResource` attributes | 1 failed |
| `BrandFileApiTest` B12 (`storage_key`…)                      | `'storage_key'` in `BrandFileResource`     | 1 failed |
| `AdminNeverReadsWithdrawnTextTest`                           | `original_body` read in `MessageResource`  | 2 failed |
| `Pl61LabelsAndDraftTest` (no wave keys on a normal campaign) | wave attributes served for every campaign  | 2 failed |
| `Pl61CanaryTest` (Stage 1 needles + `not_told_yet`)          | `not_told_yet` on `/me`                    | 2 failed |
| `NoVacuousNegationsTest` (the guard)                         | a `->not->toContain(2, "m")` test file     | 1 failed |

The other repaired sites (PortalWall, AuditedTrait, CreatorJobDetail, ErasedCreatorAgencySurfaces, ScriptsPostgres, PushTestCommand, the image-name/`storage_key` checks, the tenancy architecture tests, Erasure cancel) were repaired and run green; **a plant for each was not run**.

### Part 0c: every repaired check seen red (plant, red, restore). Proven by a plant: all but the three listed under the table.

| Check                                                                                                                          | Planted                                                                                                                                                                                      | Result                                                                                                                                                            |
| ------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PortalWall: no portal gate outside the portal                                                                                  | `EnsurePortalAccess` on a non-portal route                                                                                                                                                   | 1 failed                                                                                                                                                          |
| PortalWall: no Sanctum                                                                                                         | `auth:sanctum` on a route                                                                                                                                                                    | 1 failed                                                                                                                                                          |
| PortalWall: person gate on portal routes                                                                                       | gate removed from the portal group                                                                                                                                                           | 5 failed                                                                                                                                                          |
| PortalWall: agency session                                                                                                     | portal session swap off and the web guard let in                                                                                                                                             | 4 failed (a bare "web guard accepted" plant stayed green: the portal's own session swap already hides the agency session; the stronger plant is the one recorded) |
| PortalWall: client session on an agency route                                                                                  | `web_portal` added to an agency route's guards                                                                                                                                               | 1 failed                                                                                                                                                          |
| ErasedCreatorAgencySurfaces: name, email, `[erased]`, `erased.invalid`                                                         | each literal on the pool-member resource                                                                                                                                                     | 4 × 1 failed                                                                                                                                                      |
| CreatorJobDetail: withheld brand fields                                                                                        | `client_portal_enabled` emitted → 1 failed; slug and description need the column select widened AND emitted → 1 failed (widened alone: green, as it should be: the select is the real guard) | red                                                                                                                                                               |
| AuditedTrait                                                                                                                   | `password` in the User allowlist                                                                                                                                                             | 5 failed                                                                                                                                                          |
| Audit "no text": note reply, script note, persona name, USP title                                                              | text in the audit metadata                                                                                                                                                                   | 4 × red                                                                                                                                                           |
| Audit MFA reset: `SECRETVALUE`, `aaa-bbb`                                                                                      | each in the metadata                                                                                                                                                                         | 2 × red                                                                                                                                                           |
| Images: `storage_key`, `thumb_key` on the concept and script presenters                                                        | each key                                                                                                                                                                                     | 10–11 failed (concept), 1 failed (script)                                                                                                                         |
| Tenancy architecture                                                                                                           | `BelongsToAgency` on a creator satellite                                                                                                                                                     | 1 failed                                                                                                                                                          |
| IntegrationEvent not Audited                                                                                                   | `Audited` on it                                                                                                                                                                              | 1 failed                                                                                                                                                          |
| Erasure cancel notice                                                                                                          | `creator_name`, `counterparty_name`, `sender_name` each                                                                                                                                      | 3 × red                                                                                                                                                           |
| ScriptsPostgres P1 (Postgres)                                                                                                  | unique key on `position`; a stored `number` column                                                                                                                                           | 2 × red                                                                                                                                                           |
| PushTestCommand                                                                                                                | `--all`, `--limit`, `--message`, `--title`, `--body` each                                                                                                                                    | 5 × red                                                                                                                                                           |
| toHaveKeys payloads: Concept (`id`, `agency_id`, `wave_id`, `persona_id`), Usp (`id`, `agency_id`, `wave_id`), Wave, BrandFile | each key                                                                                                                                                                                     | all red                                                                                                                                                           |
| AdminNeverReadsWithdrawnText (admin module scan)                                                                               | `original_body`, `deleted_body` in an admin file's code                                                                                                                                      | 2 × red                                                                                                                                                           |
| Playwright `pl42/portal.spec.ts`, network check                                                                                | `CANARY_NOTE` injected into a `/portal/waves` response by a test-side `page.route` (no product code touched)                                                                                 | red ("Expected substring: not CANARY_NOTE")                                                                                                                       |
| Playwright `pl42/portal.spec.ts`, DOM check                                                                                    | marker appended to the page body before the check                                                                                                                                            | red                                                                                                                                                               |

| Pl51ImageNames (concept, script) | a space in the stored key | 9 failed each |

Not proven by a plant: the erased-creator NAME and EMAIL checks in the Erasure-cancel test (the notification keeps no creator text, so there is no honest value to plant without product code), and the same two checks in the `pl51/portal.spec.ts` (same pattern as the pl42 one proven above; not run).

Empty-loop floors added: the creator canary (≥3 needles, >20 swept routes in both tests), PortalWall (>300 routes checked), the Messaging source scan (>20 files), ScriptsPostgres (≥1 unique index per table).

## Merge checklist: "test repairs included"

Repaired tests that test code already on main (09169b5a): `PushTestCommandTest`, `ErasedCreatorAgencySurfacesTest`, `AuditedTraitTest`, `CreatorJobDetailTest`, `Sprint3Chunk2InvariantsTest`, `ErasureCancelOpenAssignmentsTest`, `AdminNeverReadsWithdrawnTextTest`. These matter for production confidence. The other repaired files (PortalWall, Concept, ConceptImage, Pl51ImageNames, ScriptImages, ScriptsPostgres, Usp, BrandFile, Wave, Pl61 labels and canary) test code that exists only on `pl`.

## Part 1 (agency web) — Vitest plants

Each plant changes one line in product code, runs the spec, and restores it. All 14 went red; each was restored.

| Gate                 | Plant                                  | Red test                                 |
| -------------------- | -------------------------------------- | ---------------------------------------- |
| hand-off flag        | button gate ignores `features.handoff` | admin/manager button test; flag-off test |
| role                 | gate ignores admin/manager             | button test                              |
| client-approved tick | tick not required                      | client-approved confirmation test        |
| note counter         | counter always shown / limit 5000      | note counter test (both)                 |
| flag false vs absent | `!== undefined` instead of `=== true`  | button test; flag-off test               |
| slot label           | "Not selected" label not computed      | slot label test                          |
| silent chip          | not-told never set                     | slot label test                          |
| pending applicant    | button offered on pending              | button test                              |
| note trim            | note sent untrimmed                    | single dialog test                       |
| bulk pending line    | line hidden                            | bulk test                                |
| silent composer      | composer stays enabled                 | ChatPanel not-told test                  |
| silent line          | explanation removed                    | ChatPanel not-told test                  |
| board card           | "not_selected" label broken            | BoardCard test                           |

## Part 2 (creator web and phone app) — Vitest plants

One line changed in product code, spec run, restored. Every plant below went red except where stated.

| Gate                        | Plant                                                                              | Result                                                                                                                 |
| --------------------------- | ---------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| chip words on a wave row    | `isWaveRow` branch off / detection off / candidate key wrong                       | 3 / 8 / 2 failed                                                                                                       |
| the zero-or-one blocks      | not-selected shown on every wave row; sentence shown for normal rows               | 1 / 3 failed                                                                                                           |
| no draft form on wave       | `!isWave` removed from `canSubmitDraft`                                            | 1 failed                                                                                                               |
| accept toast (list, detail) | wave toast off in each                                                             | 1 / 1 failed                                                                                                           |
| no contract wording on wave | `!isWave` removed from awaiting-contract / signing-disabled                        | 1 / 1 failed (first attempt stayed green: the test never set the contract flags; fixed by a test that does)            |
| the agency note             | note block hidden                                                                  | 2 failed                                                                                                               |
| dashboard candidate line    | line dropped / shown for every invitation                                          | 2 / 2 failed                                                                                                           |
| chat line                   | (key only) the spec asserts the sentence and that "Production can begin" is absent | not planted: it is a translation key, a missing key falls back to "The assignment was updated", which the spec rejects |

Not proven by a plant: the `canAcceptContract` wave gate (no fixture with a sent contract on a wave row).

Normal-row pin: the three-row list HTML was compared byte for byte with the old page (git stash of the page): identical; the spec pins the 58 comment nodes of the old markup.

## Part 3 plant (Playwright)

| Gate                                 | Plant           | Result                                                |
| ------------------------------------ | --------------- | ----------------------------------------------------- |
| Creator wave detection (`isWaveRow`) | forced to false | pl61 test 1 red (candidate wording missing); restored |

## Walk fixes: plants (one line changed, tests run, restored)

| Gate                               | Plant                                                                  | Result                                                                       |
| ---------------------------------- | ---------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| F1 key guard (Vitest)              | `notSelected.rInWork` deleted from `sk` / a mistyped key in the dialog | red in `sk` only / red in all 24                                             |
| F1 raw-key guard (Playwright pl61) | `notSelected.title` deleted from `en`                                  | the single-dialog test red, key printed                                      |
| F2 server list                     | `in_work` returned empty                                               | Pest red                                                                     |
| F2 dialog                          | `:disabled` removed from the row                                       | Vitest red                                                                   |
| F3 board chip                      | `accepted` mapped back to `contracted`                                 | Vitest red                                                                   |
| F3 Creators tab                    | same, in `agencyStatus`                                                | Vitest red                                                                   |
| F4 agency line                     | the `writeSystemMessage` call in `NotSelectedService::one` removed     | 2 Pest tests red                                                             |
| F4 creator feed                    | the `forCreator` filter turned off                                     | 1 Pest test red                                                              |
| F5 job page (server)               | `campaigns.campaign_type` removed from the detail columns              | 1 Pest test red (this is the plant that found the first version did nothing) |
| F5 job page (page)                 | `wave_not_selected` ignored                                            | Vitest red                                                                   |
| F7 section switch                  | `min-height` binding removed                                           | Playwright red (160 px instead of at least 1178)                             |

Not planted: the F4 chat line text itself (a missing key is caught by the F1 guard instead); the F2 sideways-scroll measure (the page was fixed by CSS and measured at 0, but I did not plant the old CSS back).

Environment note: an earlier Pest run in this round was polluted by walk-stack variables left in my shell (`CACHE_STORE`, `QUEUE_CONNECTION`, and others), which broke the S10 "normal campaign unchanged" query-count test. All results above are from a clean environment (`env -i`).

## Last fixes: plants (one line changed, one test file run, restored)

| Gate                                      | Plant                                                                 | Result                                                                                             |
| ----------------------------------------- | --------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| A1 server, add                            | the "invite again first" check removed from `add`                     | Pest red (1 failed)                                                                                |
| A1 server, swap                           | same, from `replace`                                                  | Pest red (1 failed)                                                                                |
| A1 picker flag                            | `needsReinvite` always false                                          | Pest red (2 failed)                                                                                |
| A1 flag off                               | the hand-off gate in the check forced off                             | Pest red (1 failed: flag-off case)                                                                 |
| A1 card                                   | `pickerBlocked` ignores `invite_again_first`                          | Vitest red                                                                                         |
| A1 `selectable`                           | `invite_again_first` dropped from `selectable()`                      | **stayed green** in the dialog spec (the card blocks the click first); a unit case added, then red |
| A2 payload                                | `not_selected` never added                                            | Pest red (1 failed)                                                                                |
| A2 label                                  | the "Not selected" pill never drawn / drawn without the hand-off gate | Vitest red (1 failed) / red (2 failed)                                                             |
| A3 one chip                               | the history chip drawn on a hand-off wave                             | Vitest red                                                                                         |
| A4 transport                              | the fallback to the direct thread removed                             | Vitest red (2 failed)                                                                              |
| A4 line                                   | the quiet line never drawn                                            | Vitest red                                                                                         |
| A4 composer                               | composer disabled in direct mode                                      | Vitest red                                                                                         |
| A4 canary                                 | `'accepted' => true` added to the creator's relationship message      | `R-D (A4)` red (1 failed), the two older canary tests green; restored                              |
| A5 slot swap (Vitest)                     | the new slot shown at once / the opened-section cache off             | red (1 failed) / red (1 failed)                                                                    |
| A5 slot swap (Playwright `sectionswitch`) | the new slot shown at once                                            | red (1 failed) **with the Vite cache cleared**; two earlier runs with a warm cache stayed green    |

Not planted: the A1 Playwright test (covered at the unit level by the plants above); the A2/A3 Playwright test; the A4 Playwright test (covered by the Vitest and Pest plants).
