# PL-6.1 migration rehearsal: NOT RUN

Migration `2026_12_02_100005_create_assignment_not_selected_notices_table`: one new empty table, no existing table altered.

**Not rehearsed on Postgres.** This machine has no `psql` or Postgres server, and the Docker daemon is not running. No `pl61_test` database was created, so no lock report exists. Expected locks (from reading the migration, not measured): `SHARE ROW EXCLUSIVE` on `agencies`, `waves`, `campaign_assignments`, `creators`, `users` for the foreign keys, under `lock_timeout = 5s`.

It ran on sqlite (`:memory:`) through `RefreshDatabase` in `HandoffFlagTest`.
