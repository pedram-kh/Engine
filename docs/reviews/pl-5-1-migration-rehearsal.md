# PL-5.1: migration rehearsal

Database: `pl51_test` on the local Postgres 16 (container `catalyst-postgres`, port 5435), created for this run and dropped at the end of the stage. `select current_database()` printed `pl51_test` before every step. The `catalyst` database was not touched.

## Method

1. `artisan migrate` ran the whole history on the empty database; the five PL-5.1 files took 22, 30, 26, 6 and 5 ms.
2. `artisan migrate:rollback --step=5` ran the five `down()` methods: clean (3 to 10 ms each).
3. `/tmp/rehearse51.php` (not committed) ran the five `up()` methods again, each in its own transaction, and read `pg_locks` for its own backend before the commit. A lock is held to commit.

All five files start with `SET LOCAL lock_timeout = '5s'`. Four create new tables; one adds one nullable column. No row is read, written or backfilled; no data command.

## Result (existing, busy tables in **bold**)

| Migration                                                     | `up` time | Locks held to commit                                                                                                                                                                                                          |
| ------------------------------------------------------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `2026_12_02_100000_create_wave_concept_versions_tables`       | 36 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`, `wave_concepts`; AccessExclusive on the two new tables                                                                                               |
| `2026_12_02_100001_create_wave_client_comments_table`         | 38 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`, `client_people`, `wave_concepts`, `wave_creators`, `wave_scripts`, `wave_concept_versions`, `wave_script_versions`; AccessExclusive on the new table |
| `2026_12_02_100002_create_wave_client_answers_table`          | 26 ms     | the same list plus `wave_client_comments`; AccessExclusive on the new table                                                                                                                                                   |
| `2026_12_02_100003_create_agency_activity_mail_marks_table`   | 5 ms      | ShareRowExclusive on **`users`**, `waves`; AccessExclusive on the new table                                                                                                                                                   |
| `2026_12_02_100004_add_parent_note_id_to_wave_strategy_notes` | 5 ms      | **AccessExclusive on `wave_strategy_notes`** (ADD COLUMN, a catalogue change; foreign key added `NOT VALID` then validated; one index). The table exists only on `pl` and is empty in production when first created.          |

ShareRowExclusive blocks concurrent writes (not reads) to `agencies`, `brands` and `users` for those milliseconds; `lock_timeout` bounds the wait to 5 s, after which the migration fails and nothing changes. Nothing rewrites a table.

## Differences from the plan (B11)

- The comments table was created before the answers table (the answer points at its reason comment).
- The CHECK constraints on `wave_client_answers` (subject columns, status per kind, and the pairing "a client's own row has no agency user and no reason; an on-behalf row has a reason and no client person") are Postgres-only, like the PL-4.2 ones. The service and a test enforce the same on SQLite.
- The CHECK does NOT require `client_person_id` on a client row, because deleting a person sets it to NULL (ruling 11: "a former client contact").

## Close-out rehearsal, 2026-12-02 (throwaway `pl5_close`)

PostgreSQL 16, container `catalyst-postgres`, port 5435; `select current_database()` printed `pl5_close` before every command; `catalyst` not touched.

| Step                                         | Result                                                                         |
| -------------------------------------------- | ------------------------------------------------------------------------------ |
| Build every migration from empty             | 150 migrations, all DONE                                                       |
| Roll back the 5 PL-5 migrations (`--step=5`) | 5 rolled back, 145 left; the 5 new tables and the `parent_note_id` column gone |
| Build again                                  | 5 DONE, 150; the 5 tables and the column back                                  |
| Drop                                         | Done at cleanup                                                                |

The five PL-5 migrations, by file name:

| File                                                          | What it does                                                                                           | Touches a table that exists on `main`?                                 |
| ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------- |
| `2026_12_02_100000_create_wave_concept_versions_tables`       | creates `wave_concept_versions` and `wave_concept_version_images` (frozen copies of a concept as sent) | no (new tables)                                                        |
| `2026_12_02_100001_create_wave_client_comments_table`         | creates `wave_client_comments`                                                                         | no                                                                     |
| `2026_12_02_100002_create_wave_client_answers_table`          | creates `wave_client_answers` (with its database checks)                                               | no                                                                     |
| `2026_12_02_100003_create_agency_activity_mail_marks_table`   | creates `agency_activity_mail_marks` (the 30-minute mail batching mark)                                | no                                                                     |
| `2026_12_02_100004_add_parent_note_id_to_wave_strategy_notes` | adds one nullable column `parent_note_id` to `wave_strategy_notes`, a PL table                         | no: `wave_strategy_notes` is not on `main` (no migration for it there) |

None of the five changes a table that exists on `main` (`campaigns` and `board_columns` were changed in PL-1, not here).
