# PL-6.1 Stage 1 (backend): review log

One line per finished S-step. Nothing here is pushed. `pl` on the remote is still 15e742e3.

- **S1 done (local).** `HandoffEnabled` (`handoff_enabled`, off, needs the other four, reads itself first), `WaveWording::applies(Campaign)` (campaign type first, then the flag), registered in `StrategyServiceProvider`, the admin flag list and `docs/feature-flags.md`. `HandoffFlagTest`: 5 tests, 17 assertions, sqlite `:memory:`. A normal campaign makes no Pennant read and no query (pinned). Break-revert recorded.
- **S2 written, not rehearsed.** Migration `2026_12_02_100005_create_assignment_not_selected_notices_table` (one new table, `SET LOCAL lock_timeout = '5s'`, a 500-character CHECK on Postgres). It runs on sqlite under `RefreshDatabase`. **The Postgres rehearsal and the lock report were NOT run: no Postgres on this machine** (see `pl-6-1-migration-rehearsal.md`).
- **Known red, on purpose, not pushed:** `tests/Feature/Modules/Erasure` (1 failure of 342): the new table is not yet in the Erasure registry. It is registered together with the audit actions in S11; the order of the prompt puts it later.
- **Next step: S3** (wording for invited creators).
