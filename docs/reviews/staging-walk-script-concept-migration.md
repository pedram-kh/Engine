# Staging walk, part 2: migration rehearsal

Date: 2026-12-21. Branch `pl`. One migration, `2026_12_21_101100_add_concept_to_wave_scripts_table`, **up, down, up**, with the full older chain applied first.

**PROD-DATA RISK:** ⚠️ one new empty column on `wave_scripts`. No row is changed and nothing is filled in.

## What it adds

- `wave_scripts.concept_id`, nullable, no default.
- The key `fk_wave_scripts_concept` over wave, market and concept to `wave_concepts`, RESTRICT. The database itself refuses a concept of another market, wave or agency, and refuses to delete a concept that a script names.
- The index `idx_wave_scripts_concept_id`.

## How it was run

PostgreSQL 17.12 and 16.16, two throwaway containers of my own, database `sw1_reh_test`, dropped afterwards. The table was filled with 0, 3,000 and 100,000 made-up scripts. Neither `catalyst` nor `catalyst_demo` was touched.

## Result

| Scripts in the table | Table locked for | Whole migration |
| -------------------- | ---------------- | --------------- |
| 0 and 3,000          | about 4 ms       | 7 to 8 ms       |
| 100,000              | 19 to 20 ms      | about 30 ms     |

- The times are the same, within a millisecond or so, on 16 and 17.
- While locked: reads and writes of `wave_scripts` wait; of `wave_concepts`, only writes wait.
- Up, down, up works. The number of scripts was the same before and after, and no script had a concept afterwards.
- **When the table is busy:** with another session holding it, the migration gave up after 5 seconds, had written nothing, and ran on the second try.
- **Down** loses which script had which concept. Versions already sent keep their own copy.

## Not measured

- Not on staging's or production's own data or hardware. Nobody counted staging's scripts for this record.
