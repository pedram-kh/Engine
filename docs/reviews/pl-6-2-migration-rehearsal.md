# PL-6.2 migration rehearsal

Date: 2026-12-03. Branch `pl`. The four PL-6.2 migrations, **up, down, up** on EMPTY databases, with the full older chain applied first.

## How it was run

- PostgreSQL 17.12: a container of my own, `pl62-pg17` (image `postgres:17`, 127.0.0.1:5463, data in tmpfs, trust auth), database `pl62_mig_test`. PostgreSQL 16: my own container `pl62-pg16` (127.0.0.1:5462), database `pl62_mig_test`. Neither is the `catalyst` or `catalyst_demo` database, and no existing container was touched. Both containers and the databases are removed at the end of the task.
- Runner: `apps/api/tests/Support/pl_migration_rehearsal.php` with the list `apps/api/tests/Support/pl_migrations.txt` (it now includes the four new migrations). It refuses a database not ending in `_test` or not empty. Each migration ran in its own transaction; before commit it read `pg_locks` of its own backend. Times are on an empty database and say nothing about big tables (every PL-6.2 table is new: nothing is rewritten).
- Every migration sets `SET LOCAL lock_timeout = '5s'`, is schema-only and writes no data. None opts out of its transaction.

## Result

- Up, down, up works on 16 and 17. **Schema fingerprint after the first up and after the second up: `be65497fa63b1593ccb1fc152d51161d` (2567 schema facts), identical on 16 and on 17.**
- **Locks: identical on 16 and 17 for all 122 migration runs checked (every PL migration, both directions).** Slowest migration on 17: 23.7 ms (not a PL-6.2 one).
- Per migration (ms on 17 / ms on 16; `AccessExclusive on` = tables held exclusively on up; `SHARE ROW EXCLUSIVE on` = referenced tables locked by the foreign keys, short; `down: AccessExclusive on` = tables locked on the way down, because dropping a foreign key locks the referenced table):

| migration                                                | up          | down      | up again    | AccessExclusive on                                    | SHARE ROW EXCLUSIVE on                                                | down: AccessExclusive on                                              |
| -------------------------------------------------------- | ----------- | --------- | ----------- | ----------------------------------------------------- | --------------------------------------------------------------------- | --------------------------------------------------------------------- |
| `2026_12_03_100000_create_wave_handoff_settings_table`   | 7.1 / 7.3   | 2.3 / 4.1 | 6.8 / 10.9  | wave_handoff_settings                                 | agencies, users, waves                                                | agencies, users, waves                                                |
| `2026_12_03_100001_create_handoff_briefs_table`          | 12.2 / 12.5 | 2.4 / 5.3 | 12.2 / 14.9 | handoff_briefs                                        | agencies, campaign_assignments, creators, users, wave_creators, waves | agencies, campaign_assignments, creators, users, wave_creators, waves |
| `2026_12_03_100002_create_handoff_brief_versions_tables` | 10 / 19.7   | 3.2 / 5.9 | 9.6 / 12.2  | handoff_brief_version_scripts, handoff_brief_versions | handoff_briefs, users, wave_script_versions, wave_scripts             | handoff_briefs, users, wave_script_versions, wave_scripts             |
| `2026_12_03_100003_create_handoff_brief_reminders_table` | 4.8 / 8.8   | 2.2 / 3.4 | 4.5 / 5.3   | handoff_brief_reminders                               | handoff_briefs                                                        | handoff_briefs                                                        |

## What a running system waits for

The four `up` migrations create new tables only. Their foreign keys take a short SHARE ROW EXCLUSIVE lock on `agencies`, `users`, `waves`, `creators`, `campaign_assignments`, `wave_creators`, `wave_scripts` and `wave_script_versions`: it blocks writes to those tables for the milliseconds measured above, never reads. A deploy that waits longer than 5 s for one of these locks fails the migration instead of queueing behind long transactions. The `down` direction locks the same tables exclusively (drop foreign key); it is a rollback path, not a deploy path.

## Not run

- Not measured on a table with production-sized data (nothing in these migrations touches an existing table's rows).
- Not run against `catalyst`, `catalyst_demo` or any shared database, by rule.
