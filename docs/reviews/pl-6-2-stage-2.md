# PL-6.2 stage 2: record

## Part 0 plants (commit 81ee3038)

- Send is admin and manager only; staff can read the preview, writes are refused (plant-proved).
- Decline reason is returned only to admin and manager.
- Open items: the extra decision on settings writes (admin and manager); the client-comment marker is not
  plant-proven in the G8 canary; the 0.3 canary is guaranteed by the hidden-marker scope, not by a plant.

## Walk stack (throwaway DB `pl62_walk`, flags on there only)

- API http://localhost:8000, agency app http://localhost:5173, creator portal http://localhost:5175, mail http://localhost:8025.
- Password for every account: `password-12chars`.
- Logins: admin@, manager@, staff@ `pl32-walk.local`; admin@pl32-walk-b.local (other agency).
- Creators `<name>@pl32-walk.local`: hana (ready), ivana (ready, Slovak text missing), oskar (sent), emil (viewed),
  filip (acknowledged), zuzana (overdue), peter (declined), dana (viewed, update pending),
  astrid (accepted, not told), nina (invited, accepted).
- Acknowledge by 2026-12-07, film by 2026-12-30, upload by 2027-01-01.
- Clock (sweeper): `cd apps/api && DB_DATABASE=pl62_walk php artisan handoff:sweep --now=2026-12-06T09:00:00Z`
  (ack reminder), `--now=2026-12-08T09:00:00Z` (overdue notice), `--now=2026-12-29T09:00:00Z` (film reminder).
  Notifications show in the bell; mail shows in MailHog.
