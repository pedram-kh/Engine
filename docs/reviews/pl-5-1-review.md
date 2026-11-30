# PL-5.1 review (Stage 1, backend)

One line per S-step. Rulings and the plan are in `docs/reviews/pl-5-1-plan.md`; the Stage 1 prompt carries rulings 1 to 18.

- **Environment:** local Postgres is the docker container `catalyst-postgres` (port 5435); it was stopped, Docker Desktop was started. Throwaway databases `pl51_test` and `pl51_e2e` are created and dropped by this chunk; `catalyst` is never touched.
- **S0 done (CI):** the PL-4.2 Playwright suites (`playwright.pl42.config.ts`: agency share, design, measure, portal) now run in the existing `e2e-portal` job after the sign-in tests, on a throwaway `pl42_e2e` database created inside the job's own Postgres service; the job limit goes from 10 to 30 minutes. Time added: measured on the first CI run (to be cited below).
