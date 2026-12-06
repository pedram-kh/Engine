# PL-6X.1 A1: video and voice on one slot (design, not built yet)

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
