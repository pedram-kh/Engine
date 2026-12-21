# Staging walk build, part 3: the two migrations

21 December 2026. Rehearsed in throwaway databases (`sw1_reh3_test`, made and dropped in the same run) on PostgreSQL 16 and 17. Not run anywhere else.

**⚠️ PROD-DATA RISK: one new table and two new empty columns; no existing row changed by the deploy.** From then on, a clip the agency asked to re-film is kept until the new one is approved, instead of deleted at once.

| Migration                                                  | What                                                                                  | Lock                                                               |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------- | ------------------------------------------------------------------ |
| `2026_12_21_101200_create_client_reply_reads_table`        | New table: up to which agency reply a client person has read. Ids and codes, no text. | `agencies`, `brands`, `client_people`: writes wait, reads do not   |
| `2026_12_21_101300_add_refilm_note_to_footage_clips_table` | `footage_clips.refilm_note` and `refilm_asked_at`, both empty.                        | `footage_clips`, everything waits, for the length of the migration |

Both start with `SET LOCAL lock_timeout = '5s'`.

## Measured

| Step                                          | PostgreSQL 17.12                                           | PostgreSQL 16.16 |
| --------------------------------------------- | ---------------------------------------------------------- | ---------------- |
| Up on empty tables                            | 6 ms and 2 ms                                              | 7 ms and 2 ms    |
| Down (both), nothing left                     | 5 ms and 5 ms                                              | 5 ms and 5 ms    |
| Up again with 100,000 clips                   | 11 ms and 3 ms                                             | 15 ms and 3 ms   |
| Rows afterwards                               | 100,000, none with a note                                  | same             |
| Another session holds `footage_clips` for 8 s | gives up after 5 s, no column added; the next run succeeds | same             |

## Rolling back

`client_reply_reads` goes with its marks: every reply reads as new again. `refilm_note` goes with its notes, and a clip that was being kept stays in the store with nothing that removes it (a `superseded` clip with no `purge_after` and no `object_deleted_at`). After a rollback of the second migration, give those rows a `purge_after` by hand; the 15-minute sweep then deletes the files.
