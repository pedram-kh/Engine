# PL-6X.1 A1: video and voice on one slot (design)

RULING (Pedram, supersedes the "Chosen model" details below where they differ): the new column `lane` on `footage_slots` is NOT NULL with
default `'video'` (values `'video'`, `'voice'`; B-roll is always `'video'`), and the unique key `(submission_id, script_id, kind, ref, lane)`
includes it. No nullable lane, and the lane is never read from a clip's container. Reason: no production or staging data exists for these
tables (branch pl only), a nullable column in a unique key allows duplicates on PostgreSQL, and guessing is fragile. Existing audio-only
slots live only in throwaway walk databases, which are re-seeded. So: `reconcile()` creates the `video` row; the `voice` row is created
lazily in `start()`. Wherever the text below says "NULL lane", "audio" lane or "effective lane", read: the stored `lane` value, `voice`
instead of `audio`.

Status: DESIGN ONLY. Nothing below is built. Written so the next window can build it without re-reading the footage code.

## Ruling

A hook or line holds one video and one voice file, side by side; either or both. B-roll stays video only. Submit needs at least one of the
two on every hook and line. The agency approves or asks to re-film each file separately (re-film needs a note). A slot is approved when every
file it has is approved; the creator's footage is approved when every slot is. Replace and "Send update" work per file.

## Today (read from the code)

- `footage_slots`: one row per hook, line or B-roll shot, with ONE `current_clip_id`, ONE `state` (`empty`, `uploaded`, `approved`,
  `refilm_asked`) and the re-film, approval and `changed_since_upload` columns. Unique `(submission_id, script_id, kind, ref)`.
- `footage_clips`: unique partial index `uq_footage_clips_one_open (slot_id)` for `uploading` and `completing`.
- Since the audio chunk, `FootageCreatorService::start()` already accepts audio on a hook or line, but an audio file REPLACES the video
  (one clip per slot). The family (`video` or `audio`) is decided from the declared type, and the container from the bytes.

## Chosen model: one slot row per file ("lane"), grouped by block

Every file already has all the machinery on a slot row (one open upload, state, approval, re-film, changed flag, locks, lock proofs). So the
change is to allow TWO rows per block, one per lane, instead of adding a second set of columns that every service would have to branch on.

Migration (new, additive, schema only, `SET LOCAL lock_timeout = '5s'`, no data written):

1. `footage_slots.lane` string(5) NULL. `NULL` means "a row from before this change".
2. Drop `uq_footage_slots_ref` and create `(submission_id, script_id, kind, ref, lane)`. NULLs are distinct on PostgreSQL and sqlite, so
   an old row never collides with a new one.
3. CHECK `lane IS NULL OR lane IN ('video','audio')`; CHECK `NOT (kind = 'broll' AND lane = 'audio')`.

No clip is rewritten. An old slot row keeps its clip and its state.

Effective lane of a row: `lane` when set; otherwise `audio` when the row's current clip has an audio container, else `video`.

- An existing video-only slot: a `NULL`-lane row with a video clip: it is the Video part. The Voice part is empty.
- An existing audio-only slot: a `NULL`-lane row with an audio clip: it is the Voice part. The Video part is empty, and a first video
  file creates a NEW row with `lane = 'video'`.
- An existing empty slot: a `NULL`-lane row without a clip: the Video part; a first voice file creates a new `lane = 'audio'` row.

`FootageSlots::reconcile()` keeps creating ONE primary row per block (`lane` NULL). The voice (or the video, for a legacy audio-only slot)
sibling is created lazily inside `start()`, under the slot lock. `reconcile()` keys by `script|kind|ref` and then handles every row of that key:
hash change marks each row changed (an approved file goes back to review), a removed block retires every row, an open upload on any of them is aborted.

## Services

- `FootageSlots::group($rows)`: rows of one block, ordered video then voice; `partOf($row)` gives the effective lane; `siblingFor($primary, $lane)`
  finds or creates the row of that lane (under the brief and submission locks, before any clip lock: the order of the plan is kept).
- `FootageCreatorService::start()`: resolves the target row by the declared family; a family that does not fit the block (audio on B-roll)
  stays refused. The completer refuses a file whose container (by bytes) is not of the row's lane.
- `FootageReviewService`: approve and re-film address a FILE row ulid. After each, the block state is recomputed from its files.
- `FootageSubmissions::progress()` counts BLOCKS: `total`, `uploaded` (block has at least one uploaded file), `approved` (every present
  file approved), `refilm_asked` (any file asked), `required_missing` (hook or line with no file), `to_review`, plus `files` and
  `files_approved` for the file counts. `allApproved()` and `settle()` use the same function.
- `FootageSubmitService`: needs at least one file per hook and line; the re-film pending check is per file.

## Payload

`slots[]` stays one entry per block (`id` is the primary row ulid, `required`, `kind`, `code`, `said_text`), and gains `video` and `voice`:
each `null` or `{id, state, changed, refilm_note, clip, open_upload}` where `id` is that file's own row ulid (what Approve and Re-film send).
`state` of the block is derived. Counts: "n of m uploaded" is blocks with a file, "n of m approved" is blocks approved; both come from
`progress()` and are used by the creator screen, the agency review, the creators list (`summaries()`), the board card and the notifications.

## Proofs to write (real two-connection tests, `tests/Support/LockProof.php`)

1. Replace the video while the voice uploads: both succeed, one open upload per lane, neither clip is lost.
2. Approve one file while the other is replaced: the replaced file is back to review, the approved one stays approved, the block is not approved.
3. Two uploads of the same kind to one block: the database's one-open-per-row index refuses the second with a clean 409, never a 500.
4. Gates: another creator, another agency, a client person and a signed-out caller reach nothing; flag off closed; bytes decide the lane;
   a normal campaign makes no new query.
5. Migration rehearsed up, down, up on Postgres 16 and 17 together with the A8 migration (`2026_12_06_100000`), locks recorded.

## Touch list

API: `FootageSlot`, `FootageSlots`, `FootageCreatorService`, `FootageCompleter`, `FootageReviewService`, `FootageSubmitService`,
`FootageSubmissions`, `FootagePresenter`, `FootageSweeper`, `Pl63WalkCleanupSeeder`, `ErasureRegistry` (`lane` is a code, no personal data),
tests `Pl63*` (34 files mention footage).
Frontend (33 files under `apps/main/src`): the creator footage section and slot card, the upload composable, the agency review dialog and list, counts.

## Built (step 1a, backend)

Built as designed with Pedram's correction (lane `video`/`voice`, NOT NULL default `'video'`, in the unique key). Migration
`2026_12_06_100100_add_lane_to_footage_slots` (schema only, `SET LOCAL lock_timeout = '5s'`, one transaction, CHECKs `lane IN ('video','voice')` and
`NOT (kind = 'broll' AND lane = 'voice')` on PostgreSQL).

- Rehearsal (`tests/Support/pl_migration_rehearsal.php`, up, down, up, together with the pending A8 migration `2026_12_06_100000`; both added to
  `tests/Support/pl_migrations.txt`): PostgreSQL 16.15 (`pl6x1reh16_test`) and 17.12 (`pl6x1reh17_test`, container `pl6x1-pg17`, port 5443).
  Fingerprint after the first and the second up is the same on both: `641591d179a6709b3dcc61f201e24a14 (2880 schema facts)`.
- Locks recorded, lane migration: `footage_slots: AccessExclusiveLock, ShareLock` (the index build), 5.6 ms up and 6.4 ms down on 16; 5.1 ms up and 5.3 ms
  down on 17. A8 migration: `brand_client_settings: AccessExclusiveLock`, about 3 ms.
- `down()` is for throwaway databases: a voice row has no place in the old unique key.
- Services: `FootageSlots::rowFor()` (finds or lazily makes the voice row under the brief lock), `FootageSlots::blocks()`, `FootageSubmissions::progress()` (blocks;
  `files` and `files_approved` added) and `blockState()`; start() picks the row by the declared family; the completer refuses a video container on a voice row
  and an audio file on a video row (bytes decide); approve and re-film are per file and answer `block_state`.
- Payload: `slots[]` is one entry per block (`id` = the video row's ulid) with `video` and `voice`, each `null` or `{id, state, changed, refilm_note, clip,
editable, open_upload}`; the review has the same without `editable`, `open_upload` and the file name.
- Proofs: `tests/Feature/Modules/Strategy/Footage/Pl6x1A1VideoAndVoiceTest.php` (sqlite and pgsql) and the three two-connection proofs
  `tests/Feature/Modules/LockProofs/Pl6x1A1LockProofsTest.php` (pgsql only). Break-revert: making start() always choose the video row turns all three
  proofs and 7 of the 9 feature tests red; reverted.
