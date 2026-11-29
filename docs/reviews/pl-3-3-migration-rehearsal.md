# PL-3.3 — migration rehearsal

Database: `pl33_rehearsal` on the local Postgres 16 (container `catalyst-postgres`, port 5435), created for this run and dropped after. `select current_database()` printed `pl33_rehearsal` before every command. The `catalyst` database was not touched. Production runs PG 17.9, local PG 16: differences in lock behaviour for these statements are not expected (not verified on 17).

## Method

1. `artisan migrate` ran the whole history on the empty database (all PL-3.3 files were applied: 6 files, 4 ms to 21 ms each).
2. `artisan migrate:rollback --step=6` ran all six `down()` methods: clean (13, 9, 5, 5, 3, 3 ms).
3. A script (`/tmp/rehearse33.php`, not committed) re-ran the six `up()` methods, each inside its own transaction, and read `pg_locks` for its own backend before the commit. Locks listed are the ones held at the end of the migration transaction (a lock is held to commit).

All six files start with `SET LOCAL lock_timeout = '5s'` (a blocked migration fails after 5 s instead of queueing every later write behind it). All are additive and schema-only: no row is read, written or backfilled. None is a data migration. The existing PL migrations are not edited.

## Result

| Migration                                            | `up` time | Locks held to commit (existing, busy tables in **bold**)                                                                                                                |
| ---------------------------------------------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| M1 `2026_11_28_100000_add_status_to_wave_scripts`    | 6 ms      | AccessExclusive + ShareUpdateExclusive on `wave_scripts` (ADD COLUMN with a constant default; CHECK `NOT VALID` then `VALIDATE`)                                        |
| M2 `..._100001_create_wave_script_versions_tables`   | 31 ms     | ShareRowExclusive on `agencies`, **`creators`**, **`users`**, `wave_scripts`, `waves` (foreign keys); AccessExclusive on the two new tables                             |
| M3 `..._100002_create_wave_script_decisions_table`   | 14 ms     | ShareRowExclusive on `agencies`, **`users`**, `waves`, `wave_script_versions`; AccessExclusive on the new table                                                         |
| M4 `..._100003_add_script_id_to_wave_strategy_notes` | 6 ms      | AccessExclusive, Share, ShareUpdateExclusive on `wave_strategy_notes` (nullable column, FK `NOT VALID` + `VALIDATE`, CHECK, index); ShareRowExclusive on `wave_scripts` |
| M5 `..._100004_add_created_from_to_waves`            | 3 ms      | AccessExclusive, ShareRowExclusive, ShareUpdateExclusive on `waves` (nullable column; self-FK `NOT VALID` + `VALIDATE`)                                                 |
| M6 `..._100005_create_wave_copy_tables`              | 21 ms     | ShareRowExclusive on `agencies`, `wave_concepts`, `waves`; AccessExclusive on the two new tables                                                                        |

The tables were empty here. On production none of the touched tables has PL data (nothing from `pl` is merged), so the same applies there. The only locks on busy tables that exist today are ShareRowExclusive on `agencies`, `users`, `creators` (foreign keys of M2, M3), held for milliseconds; they block concurrent writes to those tables for that time (`SHARE ROW EXCLUSIVE` conflicts with row-writing locks). `lock_timeout` bounds the wait.

## Differences from the plan (C8)

- The plan's M6 (`wave_creators.copied_from_wave_creator_id`) is **dropped** (ruling 2: creators are never copied). The plan's M7 (copy tables) is M6 here.
- `wave_script_decisions` has a CHECK that a note exists only with an approval, and a comment only with changes requested; "comment required" is a service rule (erasure scrubs the column to NULL).

## Close-out re-check (2026-11-29)

No migration changed after the pushed tip `ec29915f`: `git diff ec29915f..HEAD -- apps/api/database/migrations` is empty. The six files are `2026_11_28_100000` to `100005`. Their lock behaviour is as rehearsed above (nullable or constant-default columns on existing tables with `SET LOCAL lock_timeout = '5s'`; new tables otherwise). The Pest folders touching them ran again on a fresh Postgres `pl33_test` (2,312 passed; dropped after) and on sqlite (2,264 passed). Nothing from `pl` is merged or deployed.
