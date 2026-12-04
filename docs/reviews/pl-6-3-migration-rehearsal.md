# PL-6.3 migration rehearsal

Date: 2026-12-04. Branch `pl`. The four PL-6.3 migrations, **up, down, up** on EMPTY databases, with the full older chain applied first.

## How it was run

- PostgreSQL 16 in my own container `pl63-pg16` (127.0.0.1:5472) and PostgreSQL 17 in my own container `pl63-pg17` (127.0.0.1:5473); data in tmpfs, trust auth; database `pl63_mig_test` in each. Neither is the `catalyst` or `catalyst_demo` database and no existing container was touched. Containers and databases are removed at the end of the task.
- Runner: `apps/api/tests/Support/pl_migration_rehearsal.php` with `apps/api/tests/Support/pl_migrations.txt` (now with the four new migrations), run with a clean environment (`env -i`). It refuses a database not ending in `_test` or not empty. Each migration ran in its own transaction; before commit it read `pg_locks` of its own backend.
- Every migration sets `SET LOCAL lock_timeout = '5s'`, is schema-only and writes no data. None opts out of its transaction.

## Result

- Up, down, up works on 16 and 17. **Schema fingerprint after the first up and after the second up: `7be48953ed8bbc7ba5483f64b870143c` (2675 schema facts), identical on 16 and on 17.** After the down step no PL table was left.
- **Locks: identical on 16 and 17 for all 195 migration runs checked (every PL migration, both directions).**
- ms are on 16 / on 17, empty database (they say nothing about large tables; three of the four migrations create new tables, nothing is rewritten).

| migration                                              | direction | ms          | ACCESS EXCLUSIVE on                                             | SHARE ROW EXCLUSIVE on (foreign keys, short)                    | SHARE UPDATE EXCLUSIVE on |
| ------------------------------------------------------ | --------- | ----------- | --------------------------------------------------------------- | --------------------------------------------------------------- | ------------------------- |
| `2026_12_04_100000_create_footage_submissions_table`   | up        | 10.5 / 9.7  | footage_submissions                                             | agencies, campaign_assignments, creators, handoff_briefs, waves |                           |
| `2026_12_04_100001_create_footage_slots_table`         | up        | 12.2 / 11.3 | footage_slots                                                   | agencies, footage_submissions, users, wave_scripts              |                           |
| `2026_12_04_100002_create_footage_clips_table`         | up        | 13.4 / 11.7 | footage_clips                                                   | agencies, footage_slots, users                                  |                           |
| `2026_12_04_100003_widen_handoff_brief_reminders_kind` | up        | 3.9 / 3.5   | **handoff_brief_reminders (existing table)**                    |                                                                 | handoff_brief_reminders   |
| `2026_12_04_100003_widen_handoff_brief_reminders_kind` | down      | 4.8 / 3.7   | handoff_brief_reminders                                         |                                                                 | handoff_brief_reminders   |
| `2026_12_04_100002_create_footage_clips_table`         | down      | 5.8 / 3.1   | agencies, footage_slots, users (dropping a foreign key)         |                                                                 |                           |
| `2026_12_04_100001_create_footage_slots_table`         | down      | 5.2 / 2.5   | agencies, footage_submissions, users, wave_scripts              |                                                                 |                           |
| `2026_12_04_100000_create_footage_submissions_table`   | down      | 4.8 / 2.3   | agencies, campaign_assignments, creators, handoff_briefs, waves |                                                                 |                           |

## What a running system waits for

- The three `create` migrations make new tables only. Their foreign keys take a short SHARE ROW EXCLUSIVE lock on the referenced tables: it blocks writes to those tables for the milliseconds above, never reads. A deploy that waits longer than 5 s for a lock fails the migration instead of queueing behind long transactions.
- **`handoff_brief_reminders` is the only existing table that is changed**, to let the three new reminder kinds in (`film_passed`, `upload_passed`, `agency_upload_passed`). The statements are ADD the new CHECK `NOT VALID`, `VALIDATE` it, DROP the old CHECK, as ruled. **They all run in the migration's one transaction, so the ACCESS EXCLUSIVE lock of the first statement is held until the commit, the validate scan included**: reads and writes of that one table wait for those milliseconds. The earlier wording in the migration ("validate does not block") was wrong and is corrected. The table holds a few rows per brief, created in PL-6.2 (production rows not read). If the colleague wants the validate under the weaker lock only, it must be split into a second migration; I judged that not worth it for this table and say so here.
- The `down` direction locks the same tables exclusively (drop foreign key); it is a rollback path, not a deploy path. The reminders `down` fails on purpose if a `*_passed` row exists (nothing is deleted by a rollback).

## Not run

- Not measured on a table with production-sized data.
- Not run against `catalyst`, `catalyst_demo` or any shared database, by rule.
