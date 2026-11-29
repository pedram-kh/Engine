# PL-4.2 break-reverts

Each gate was broken on purpose, run red, then restored and run green. One line each: the change, the result.

## S2 tenancy

- **Layer 1, `SetPortalTenancy` taken off the portal route group** → `PortalTenancyTest` "is on every portal route that needs a person": 1 red (the other three are probes that attach the middleware by hand). Restored: 4 green.
