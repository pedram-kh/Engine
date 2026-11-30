# PL-5.1 review (Stage 1, backend)

One line per S-step. Rulings and the plan are in `docs/reviews/pl-5-1-plan.md`; the Stage 1 prompt carries rulings 1 to 18.

- **Environment:** local Postgres is the docker container `catalyst-postgres` (port 5435); it was stopped, Docker Desktop was started. Throwaway databases `pl51_test` and `pl51_e2e` are created and dropped by this chunk; `catalyst` is never touched.
- **S0 done (CI):** the PL-4.2 Playwright suites (`playwright.pl42.config.ts`: agency share, design, measure, portal) now run in the existing `e2e-portal` job after the sign-in tests, on a throwaway `pl42_e2e` database created inside the job's own Postgres service; the job limit goes from 10 to 30 minutes. Time added: measured on the first CI run (to be cited below).
- **S1 done (migrations):** five files dated 2026-12-02: `wave_concept_versions` + `wave_concept_version_images`, `wave_client_comments`, `wave_client_answers`, `agency_activity_mail_marks`, and `parent_note_id` on `wave_strategy_notes`. Additive, `lock_timeout 5s`; rehearsed on `pl51_test` (up, down, up; locks in `pl-5-1-migration-rehearsal.md`). The database refuses an agency user on a row that reads as a client's own answer.
