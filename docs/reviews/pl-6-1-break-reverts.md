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
