# PL-4.2 review file

Stage 1 (backend) build, from `pl-4-2-plan.md` and `pl-4-2-inventory.md` (local `51402d02`), rulings 1 to 19 of the build prompt.
One line per S-step.

- **S1 done (migrations):** five new tables (`wave_client_shares`, `wave_client_creators`, `wave_client_concepts`, `client_section_views`, `client_notifications`), additive, `lock_timeout 5s`; rehearsed on `pl42_test` (up, down, up; locks in `pl-4-2-migration-rehearsal.md`). One more table than the plan: the tick per concept (ruling 5).
- **S2 done (tenancy for portal requests):** `SetPortalTenancy` (layer 1) sets the person's agency into the tenancy context after `EnsurePortalAccess` and puts the previous value back in `finally`; it fails closed (401) if the person gate did not run before it. The explicit brand and agency filter (layer 2) is in the portal queries (S4) and is break-reverted on its own there. `PortalTenancyTest` 4 passed (sqlite). Break-revert in `pl-4-2-break-reverts.md`.
