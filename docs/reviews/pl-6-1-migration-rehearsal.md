# PL-6.1 migration rehearsal (measured)

Migration `2026_12_02_100005_create_assignment_not_selected_notices_table`: one new empty table; no existing table altered; no data statement.

**Database: `pl61_test`** (throwaway, on the project's own Postgres container; `catalyst` was never connected to by a migration or test). Created 2026-12-02, whole migration set applied with `php artisan migrate`, new migration rolled back and re-run.

## Measured locks

`up()` run inside one transaction, `pg_locks` read for the same backend before the rollback:

| Table                                   | Locks held during the migration                                            |
| --------------------------------------- | -------------------------------------------------------------------------- |
| `assignment_not_selected_notices` (new) | ShareRowExclusiveLock (its own FK creation)                                |
| `agencies`                              | AccessShareLock, RowShareLock, ShareRowExclusiveLock (FK referenced table) |
| `waves`                                 | AccessShareLock, RowShareLock, ShareRowExclusiveLock                       |
| `campaign_assignments`                  | AccessShareLock, RowShareLock, ShareRowExclusiveLock                       |
| `creators`                              | AccessShareLock, RowShareLock, ShareRowExclusiveLock                       |
| `users`                                 | AccessShareLock, RowShareLock, ShareRowExclusiveLock                       |

All granted at once (empty throwaway database, no concurrent writers). `lock_timeout` inside the transaction: **5s** (the `SET LOCAL` works). `up()` took about 23 ms. No `ACCESS EXCLUSIVE` lock on any existing table. In production the ShareRowExclusive locks on the five referenced tables wait for in-flight writers, and fail after 5s instead of queueing behind them. The numbers above do not include a concurrent writer: that case was not rehearsed.

## The 500-character check on Postgres

Tested with foreign-key triggers off (`session_replication_role = replica`, throwaway database only): a 500-character note and a NULL note are accepted; a 501-character note is refused with `chk_not_selected_notices_note_length`.

## Second table: `assignment_candidate_markers` (migration `2026_12_02_100006`)

Added with the rulings R-A to R-G (wave candidates, hidden applicants, `confirmed_at` for PL-6.2). New empty table, no existing table altered; same shape of foreign keys (`agencies`, `campaign_assignments`, `creators`) and the same `SET LOCAL lock_timeout = '5s'`, so the lock picture is the one measured above for those three tables. **Locks measured on `pl61_test`** (`up()` inside one transaction, `pg_locks` read for the same backend before the rollback; the table was absent before, absent after the rollback, then created by `migrate:fresh`):

| Table                                | Locks held during the migration                                                     |
| ------------------------------------ | ----------------------------------------------------------------------------------- |
| `assignment_candidate_markers` (new) | AccessExclusive, AccessShare, Share, ShareRowExclusive (its own creation and index) |
| `agencies`                           | AccessShare, RowShare, ShareRowExclusive (FK referenced table)                      |
| `campaign_assignments`               | AccessShare, RowShare, ShareRowExclusive                                            |
| `creators`                           | AccessShare, RowShare, ShareRowExclusive                                            |

All granted at once (empty throwaway database, no concurrent writer). `lock_timeout` inside the transaction: **5s**. `up()` took 17 ms. No ACCESS EXCLUSIVE lock on any existing table (it is held only on the table being created). A concurrent-writer case was not rehearsed. It applied cleanly through `migrate:fresh` on `pl61_test` during the Postgres test runs. Its two CHECK constraints (reason known; `revealed_at` and `reveal_reason` together) and the notices table's 500-character CHECK are now a Pest test (`Pl61SchemaPostgresTest`, Postgres only, skipped on sqlite): 2 passed on `pl61_test`.
