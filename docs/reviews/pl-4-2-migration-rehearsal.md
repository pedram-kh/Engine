# PL-4.2: migration rehearsal

Database: `pl42_test` on the local Postgres 16 (container `catalyst-postgres`, port 5435), created for this run and dropped at the end of the stage. `select current_database()` printed `pl42_test` before the run. The `catalyst` database was not touched. Production runs PG 17 (not verified on 17; lock modes for these statements do not differ). The tables were empty.

## Method

1. `artisan migrate` ran the whole history on the empty database; the five PL-4.2 files took 11, 9, 8, 10 and 6 ms.
2. `artisan migrate:rollback --step=5` ran the five `down()` methods: clean (5 ms each).
3. `/tmp/rehearse42.php` (not committed) ran the five `up()` methods again, each in its own transaction, and read `pg_locks` for its own backend before the commit. A lock is held to commit.

All five files start with `SET LOCAL lock_timeout = '5s'`. All are additive: new tables only, schema only. No existing table is altered; no row is read, written or backfilled; no data command.

## Result (existing, busy tables in **bold**)

| Migration                                       | `up` time | Locks held to commit                                                                                                                                        |
| ----------------------------------------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `2026_12_01_100000_create_wave_client_shares`   | 22 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`, `wave_markets`; AccessExclusive (and Share, ShareUpdateExclusive) on the new table |
| `2026_12_01_100001_create_wave_client_creators` | 11 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`, `wave_creators`; AccessExclusive on the new table                                  |
| `2026_12_01_100002_create_wave_client_concepts` | 12 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`, `wave_concepts`; AccessExclusive on the new table                                  |
| `2026_12_01_100003_create_client_section_views` | 12 ms     | ShareRowExclusive on **`agencies`**, **`brands`**, `waves`, `client_people`; AccessExclusive on the new table                                               |
| `2026_12_01_100004_create_client_notifications` | 8 ms      | ShareRowExclusive on **`agencies`**, **`brands`**, **`users`**, `waves`; AccessExclusive on the new table                                                   |

ShareRowExclusive blocks concurrent writes (not reads) to `agencies`, `brands` and `users` for those milliseconds; `lock_timeout` bounds the wait to 5 s, after which the migration fails and nothing changes. Nothing rewrites a table. `waves`, `wave_*` and `client_people` exist on no production database until `pl` is merged.

## Differences from the plan (B12)

- **Five tables, not four**: ruling 5 (a tick per concept) adds `wave_client_concepts`.
- The two `CHECK` constraints on `wave_client_shares` (section in the six; `market_id` is null exactly for `usps`) are added `NOT VALID` then validated (Postgres only), as in PL-4.1.
- Two partial unique indexes (`WHERE market_id IS NULL`) hold the wave-level rows (USPs; seen record of a wave-level section), because a plain unique key lets two nulls through.

## Sprint close-out repeat (2026-11-30)

Database `pl4_close` (PostgreSQL 16, container `catalyst-postgres`, port 5435; `select current_database()` printed `pl4_close`), created and dropped for this run. From empty: 145 migrations, all DONE. Rolled back the 10 PL-4 migrations (`--step=10`): 135 left, the ten tables gone; rebuilt: 145, the ten tables back. The ten files: `2026_11_30_100000_create_portal_sessions_table`, `…100001_create_brand_portals_table`, `…100002_create_client_people_table`, `…100003_create_client_login_codes_table`, `…100004_create_client_devices_table`, `2026_12_01_100000_create_wave_client_shares_table`, `…100001_create_wave_client_creators_table`, `…100002_create_wave_client_concepts_table`, `…100003_create_client_section_views_table`, `…100004_create_client_notifications_table`. Each is `Schema::create` of a new table; the only `ALTER TABLE` statements add and validate check constraints on the new tables themselves. None changes an existing production table. The `catalyst` database was not touched.
