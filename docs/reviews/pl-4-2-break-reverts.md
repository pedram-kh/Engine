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
