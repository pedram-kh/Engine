# PL-4.2 break-reverts

Each gate was broken on purpose, run red, then restored and run green. One line each: the change, the result.

## S2 tenancy

- **Layer 1, `SetPortalTenancy` taken off the portal route group** → `PortalTenancyTest` "is on every portal route that needs a person": 1 red (the other three are probes that attach the middleware by hand). Restored: 4 green.

## S3 sharing model (`ClientSharingTest`, 11 tests)

- **A. `WaveCreatorService::replace` no longer deletes the tick** → 1 red (the database refuses the slot update: the tick's composite key names the old creator). Restored: 11 green.
- **B. Staff may share (`share` ability = any role)** → 3 red (role matrix, creator tick, concept tick). Restored.
- **C. "Scripts needs Creators" check removed** → 1 red. Restored.
- **D. Creators off no longer switches Scripts off** → 1 red. Restored.
