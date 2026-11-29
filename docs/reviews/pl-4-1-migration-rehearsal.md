# PL-4.1 — migration rehearsal

Database: `pl41_rehearsal` on the local Postgres 16 (container `catalyst-postgres`, port 5435), created for this run and dropped after. `select current_database()` printed `pl41_rehearsal` before every command. The `catalyst` database was not touched. Production runs PG 17.9 per the earlier rehearsals' note, local PG 16: differences in lock behaviour for these statements are not expected (not verified on 17). The tables were empty (as they will be on production); lock modes do not depend on row counts for `CREATE TABLE` with foreign keys.

## Method

1. `artisan migrate` ran the whole history on the empty database (the five PL-4.1 files: 5, 6, 10, 5 and 7 ms).
2. `artisan migrate:rollback --step=5` ran the five `down()` methods: clean (6, 3, 3, 5 and 2 ms).
3. A script (`/tmp/rehearse41.php`, not committed) ran the five `up()` methods again, each in its own transaction, and read `pg_locks` for its own backend before the commit. The locks listed are those held at the end of the transaction (a lock is held to commit).

All five files start with `SET LOCAL lock_timeout = '5s'`. All are additive, new tables only, schema only: no existing table is altered, no row is read, written or backfilled, no data command.

## Result

| Migration                                           | `up` time | Locks held to commit (existing, busy tables in **bold**)                                                                                                                                 |
| --------------------------------------------------- | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `2026_11_30_100000_create_portal_sessions_table`    | 10 ms     | AccessExclusive on the new table only (no foreign key)                                                                                                                                   |
| `2026_11_30_100001_create_brand_portals_table`      | 9 ms      | ShareRowExclusive on **`agencies`**, **`brands`** (foreign keys); AccessExclusive on the new table                                                                                       |
| `2026_11_30_100002_create_client_people_table`      | 14 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`** (foreign keys); AccessExclusive and ShareUpdateExclusive on the new table (the `CHECK` added `NOT VALID`, then validated) |
| `2026_11_30_100003_create_client_login_codes_table` | 7 ms      | ShareRowExclusive on **`agencies`**, **`brands`**, and on the new `client_people`; AccessExclusive on the new table                                                                      |
| `2026_11_30_100004_create_client_devices_table`     | 9 ms      | the same as the one above, for `client_devices`                                                                                                                                          |

ShareRowExclusive blocks concurrent writes to `agencies`, `brands` and `users` for those milliseconds (reads go on); `lock_timeout` bounds the wait to 5 s, after which the migration fails and nothing is changed. Nothing here rewrites a table.

## Differences from the plan (B1)

- **`client_invitations` is gone** (ruling 2: one way in, email and code; no invitation token). The `invitation_link` device method is gone with it.
- **No separate sign-in history table** (the plan's B1 position, kept): a sign-in is a `client_devices` row (who, when, how; no IP, no user agent) plus the audit row.
- Five new tables, not six.

**Update 2026-11-29 (ruling R2):** the `client_people.locked_until` column was removed by editing `2026_11_30_100002_create_client_people_table.php` in place (it has never been deployed). The migration is still one `create table` with the same `lock_timeout` header; one column fewer changes no lock mode. The lock list above stays valid; the rehearsal was not repeated (not run again).

**Confirmation 2026-11-29 (PL-4.1 close-out):** no migration file changed after the rehearsal except the R2 edit above; the Postgres pest run on `pl41_test` (1252 passed) ran all five files again. The lock list stands; the rehearsal was not repeated.
