# PL-4.2 break-reverts

Each gate was broken on purpose, run red, then restored and run green. One line each: the change, the result.

## S2 tenancy

- **Layer 1, `SetPortalTenancy` taken off the portal route group** → `PortalTenancyTest` "is on every portal route that needs a person": 1 red (the other three are probes that attach the middleware by hand). Restored: 4 green.

## S3 sharing model (`ClientSharingTest`, 11 tests)

- **A. `WaveCreatorService::replace` no longer deletes the tick** → 1 red (the database refuses the slot update: the tick's composite key names the old creator). Restored: 11 green.
- **B. Staff may share (`share` ability = any role)** → 3 red (role matrix, creator tick, concept tick). Restored.
- **C. "Scripts needs Creators" check removed** → 1 red. Restored.
- **D. Creators off no longer switches Scripts off** → 1 red. Restored.

## S4 — portal builders (`WavePortalTest`, sqlite memory; each break reverted, file restored byte-for-byte)

| Break                                                                     | Result                                                                                                                |
| ------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| A. `findWave` without the brand filter (layer 2)                          | 2 tests fail: the same-404 matrix (the other brand's wave of the same agency is readable), and the other-brand person |
| B. Both creator tick checks removed (the query filter and the loop guard) | 5 tests fail: exact fields, canary (hidden creator), ticked-only, same-404, switch-off                                |
| B'. Only the query filter removed                                         | passes: the loop guard still holds, so the two checks are independent layers                                          |
| C. Concept tick filter removed                                            | 2 tests fail: canary (unticked concept) and ticked-only                                                               |

## S5 — images (`PortalImageTest`, sqlite memory; each break reverted)

| Break                                                                                                   | Result                                                                                          |
| ------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| A. concept image: the tick check removed                                                                | the same-404 test fails (unticked concept's image is served)                                    |
| B. creator photo: the tick key check removed                                                            | the same-404 test fails                                                                         |
| C. `Cache-Control` `no-store` replaced by `max-age=300`                                                 | the headers test fails                                                                          |
| D. script image: the version check removed (first run: NOT caught, no test used another script's image) | a test was added (an image of another script of the same creator); then the same-404 test fails |

## S6 — the wall (`PortalWallTest`, sqlite memory; each break reverted)

Both directions run over every route found in the route table, so the 13 new portal routes are in B (agency, admin, creator sessions on every portal route: 8 ways, each 401) and every route outside the portal stays in A. The pin lists the 13 routes. The old "no portal route takes an id" test is replaced by: only the parameters wave, market, creator, script, concept, image are allowed (never agency, brand or person), and every route with an id answers one identical 404 for another brand's wave, another agency's wave, a missing one and junk.

| Break                                               | Result                                                                                                                                                                                                                                                                                                             |
| --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| A. the usps route made to skip `EnsurePortalAccess` | the id/404 test fails (a 401 instead of the 404). The route pin and direction B do NOT fail: the pin reads the declared group middleware, and the controller itself aborts 401 with no person, so a person gate removed from one route is still held by the controller (two layers). Recorded as found, not hidden |
| B. a route naming `{brand}`                         | the route pin and the parameter test fail                                                                                                                                                                                                                                                                          |
| C. the brand filter off in `findWave`               | the id/404 test fails (another brand's wave is served)                                                                                                                                                                                                                                                             |

## S7 — preview as client (`ClientPreviewTest`, sqlite memory; each break reverted)

| Break                                                                                                                                                                                          | Result                                                                       |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| A. the preview's matrix built by the personas builder                                                                                                                                          | the parity test fails                                                        |
| B. the brand ownership check removed from the preview (first run: NOT caught, because the wave lookup also filters by brand; a brand of another agency under this agency's URL was not tested) | a test was added (another agency's brand on the home preview); then it fails |

## S8 — the seen record (`SeenRecordTest`, sqlite memory; each break reverted)

| Break                                                                                                                                                                   | Result                                      |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| A. the five-minute throttle removed                                                                                                                                     | the write-and-throttle test fails           |
| B. a miss (unshared section) recorded as seen (first run: NOT caught, because the test made the misses before it cleared the table; the order was fixed)                | after the fix the "never writes" test fails |
| C. the preview writes a row                                                                                                                                             | the "never writes" test fails               |
| D. deleted with the person: not break-reverted; it is a database foreign key (`ON DELETE CASCADE`), tested by deleting the person on sqlite and on Postgres `pl42_test` |

## S9 — Notify client (`ClientNotifyTest`, sqlite memory; each break reverted)

| Break                                                                                                                                                                                                                                                    | Result                                                                            |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| A. the work-ready mail made a queued mail (first run: NOT caught, because the fixtures switch the queue off and the test set the database queue before building the world; the order was fixed and the test now shows 23 seeded job rows stay unchanged) | after the fix the jobs/failed_jobs test fails, and the sent/not-queued tests fail |
| B. the rate limit removed                                                                                                                                                                                                                                | the rate-limit test fails                                                         |
| C. removed people included (the status filter removed)                                                                                                                                                                                                   | the recipients test and the no-recipients test fail                               |
| D. sent before the commit instead of after (not caught by the first four tests; a test with an outer transaction that rolls back was added)                                                                                                              | the rollback test fails                                                           |

**The jobs / failed_jobs check (ruling 11).** The Notify mail is NOT queued: it is sent straight after the commit, like the sign-in code. With the database queue on, the number of `jobs` rows and the number holding a client address are the same before and after a press, and `failed_jobs` stays empty, also when the mail system fails (the failure is counted in `skipped`, logged by class name only). Found while checking: the PL-4.1 INVITATION mail is queued, and one resend with the database queue left one `jobs` row holding the address (checked by a throwaway test, sqlite memory). That behaviour is from PL-4.1 and is not changed in this stage; it is on the merge checklist for Pedram to decide (send the invitation the same way, or scrub).

## S12 — gates of the threat table (`PortalGatesTest`, with `ClientSharingTest`; sqlite memory; each break reverted)

| Gate and break                                                                                            | Result                                                                                                                                                                                          |
| --------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| G3. a presenter class imported into `SharedWaveView`                                                      | the architecture test fails                                                                                                                                                                     |
| G8a. `replace` no longer deletes the creator tick                                                         | the replace-and-carry test fails, and the S3 replace test fails                                                                                                                                 |
| G8b. the "version sent for THIS creator" condition removed from `latestSent`                              | the replace-and-carry test fails (the old creator's scripts show under the new one)                                                                                                             |
| G10. the notify mail sent on the default mailer instead of the catcher                                    | the mailer test fails                                                                                                                                                                           |
| G14. the erased-creator check removed                                                                     | the erased-creator test fails                                                                                                                                                                   |
| G8c. a copied wave carries no sharing                                                                     | NOT break-reverted: no code path copies these tables, so there is nothing to remove; the test proves the five tables hold no row for the copy and the client cannot see it. Stated, not claimed |
| G6 (removed person), G11 (preview is not under the portal and is behind the agency login), G17 (flag off) | tested; not separately break-reverted here: G6 is held by the PL-4.1 person gate (its own break-reverts), G11 by the route pin of S6                                                            |

## Stage 2 (web)

| Gate                                                                                                                                                                       | Break                                                              | Result                                                                                                                      |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- |
| W-A1. `packages/client-view` imports nothing of the agency (comment holding `from '@/modules/...'` added)                                                                  | architecture test in the package                                   | red, then restored (a real `import` fails by module resolution instead of by the gate, so the text form is what was broken) |
| W-A2. `v-html` / template ref in a `v-for` in the package                                                                                                                  | package static tests                                               | red, then restored                                                                                                          |
| W-A3. `safeHref` lets `javascript:` through                                                                                                                                | package unit test                                                  | red, then restored                                                                                                          |
| W-1a. the four-flag rule drops the `portal` flag                                                                                                                           | `clientShareLogic.spec.ts` and the 16-state header test (3 failed) | red, then restored                                                                                                          |
| W-1b. the Scripts switch is no longer disabled while Creators is off                                                                                                       | `ClientSharePanel.spec.ts` (1 failed)                              | red, then restored                                                                                                          |
| W-1c. staff get the "Notify client" block                                                                                                                                  | `ClientSharePanel.spec.ts` (1 failed)                              | red, then restored                                                                                                          |
| W-1d. an address shown in the notify confirmation                                                                                                                          | `ClientSharePanel.spec.ts` (1 failed)                              | red, then restored                                                                                                          |
| W-2a. `blob:` removed from the portal's `img-src` (found while building: pictures are shown from a blob URL and the old policy would have blocked every one in production) | architecture test (1 failed)                                       | red, then restored                                                                                                          |
| W-2b. the wave route is not session-checked                                                                                                                                | `router.spec.ts` (2 failed)                                        | red, then restored                                                                                                          |
| W-2c. the wave page ignores a 401 from the views                                                                                                                           | `wave.spec.ts` (1 failed)                                          | red, then restored                                                                                                          |
| W-2d. a wave id put in a path without encoding                                                                                                                             | `portalView.spec.ts` (1 failed)                                    | red, then restored                                                                                                          |
| W-2e. `v-html` on a wave name in Home                                                                                                                                      | architecture test and `wave.spec.ts` (2 failed)                    | red, then restored                                                                                                          |
