# Staging walk build, part 4: the migration

21 December 2026. Rehearsed in throwaway databases (`sw1_reh4_test`, made and dropped in the same run) on PostgreSQL 16 and 17. Not run anywhere else.

**⚠️ PROD-DATA RISK: three new empty columns on `editing_jobs`; no row changed.** An editing job made before the migration has no mark, which means "not held": it stays in the pool or with its editor. From the deploy on, a new job is held until the agency releases it or assigns an editor.

| Migration                                          | What                                                                                     | Lock                                                                                                       |
| -------------------------------------------------- | ---------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `2026_12_21_101400_add_hold_to_editing_jobs_table` | `editing_jobs.held_at`, `released_at` and `released_by_user_id` (to `users`), all empty. | `editing_jobs`, everything waits; `users`, writes wait, reads do not; both for the length of the migration |

It starts with `SET LOCAL lock_timeout = '5s'`.

## Measured

| Step                                         | PostgreSQL 17.12                                             | PostgreSQL 16.16 |
| -------------------------------------------- | ------------------------------------------------------------ | ---------------- |
| Up on an empty table                         | 3 ms                                                         | 4 ms             |
| Down, nothing left                           | 5 ms                                                         | 5 ms             |
| Up again with 100,000 jobs                   | 15 ms                                                        | 14 ms            |
| Rows afterwards                              | 100,000, none marked; the old columns have the same checksum | same             |
| Another session holds `editing_jobs` for 8 s | gives up after 5 s, no column added; the next run succeeds   | same             |

## Rolling back

Which jobs were held is lost with the columns: every held job is in the pool at once, for every editor to see. To avoid that, release or assign the held jobs first, or roll back the application and leave the columns.
