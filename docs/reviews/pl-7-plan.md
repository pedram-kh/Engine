# PL-7 plan: video editing

## RULING OF PEDRAM, 2026-12-09 (PL-7.3 Stage 2 prompt). It wins over every text below where they differ.

- **Approved ad, hook words changed.** When the hook words of an **approved** ad change (the agency's "Send update" with a new approved
  script version), the ad goes **back to review for the agency** (`in_review`, not to the editor). This replaces "approved ads stay
  locked" for that one case only; against uploads and comments an approved ad stays locked. Confirms "changed from the plan" 2 of
  `pl-7-3-review.md` (Stage 1).

## RULINGS OF PEDRAM, 2026-12-07 (PL-7.1 Stage 1 prompt). These close §11; where they differ from the text below, they win.

- **R1.** All 28 recommendations of §11 are accepted as written, with the changes R2 to R7.
- **R2.** Nothing goes to Jordan. Comments, messages and decisions written by a person who is later erased are **kept**, the author
  shown as **"a former team member"**. Finished ads are kept with **no time limit** for now. Ad file names are wiped when a creator is
  erased. These four are lines for the privacy text in the PL-7 merge checklist (`production-line-sprints.md`, PL-7 section).
- **R3.** Thumbnails: at upload of a final ad the **browser** captures one frame and stores it as a small image; a plain placeholder
  when it cannot. No server processing. This is **PL-7.2** (§1.2 gains the thumbnail object; the tech-debt row "no thumbnails on ad
  tiles" in §10 is dropped).
- **R4.** The agency screens with no frame are approved: an "Editing" tab on the wave (jobs, assign, spec, due dates) and "Review ads"
  from the board card, in the existing agency style (Q22).
- **R5.** PL-7.1's backend is pushed in two parts: **step A** the editor role and its wall, **step B** jobs. One walk by Pedram at the end
  of the chunk, after the screens stage (Q27: no split into 7.1a and 7.1b walks).
- **R6.** Three chunks stand. The flag is `editing_enabled` (requires `handoff_enabled`). With the flag off nothing changes anywhere.
- **R7.** Staging runs PostgreSQL 18. Every PL-7 migration is rehearsed up, down, up on PostgreSQL **16, 17 and 18**, and the lock proofs
  of each chunk run on **18 as well as 16**, in a throwaway PostgreSQL 18 container.

## RULINGS OF PEDRAM, 2026-12-08 (PL-7.1 Stage 2). These win over the text below where they differ.

- **Ruling 1 (member removal, rejoining).** Option B, no schema change: a new invitation to a removed member, once accepted, re-activates
  the existing `agency_users` row with the new role, the new inviter and new invited/accepted times. Old access never returns by itself.
  The audit log carries the history (one entry for the removal, with the reason; one for the return). Option A (one row per period, an
  index change on a live table) was considered and left for later (tech-debt row 139). Built in PL-7.1 Part R
  (`docs/reviews/pl-7-1-member-removal.md`).
- **Ruling 2 ("Start").** "Start" is the same as taking the job: claimed from the pool, or assigned by the agency. Expected when a job goes
  BACK to the pool (given back, or its editor removed): the card returns to where it was and re-film is possible again, unless a final ad
  has been uploaded. **As built, the code does something else** (reported, not changed): the card stays In edits and re-film stays
  refused (tech-debt row 140; pinned by `MemberRemovalTest`, "ruling 2, AS BUILT").
- **Ruling 3.** The editor's name is not shown on the board card; it shows on the wave's Editing page.

## RULING OF PEDRAM, 2026-12-08 (PL-7.2 walk, fix B3). It wins over Q21 and §2's deliverables row where they differ.

- **B3 (an editor's deliverables).** An editor's deliverables page shows **only their own jobs** (the jobs whose editor they are). The
  "This wave" card keeps the **wave's totals by state, numbers only** (ads by state, jobs, jobs in review, creators). The answer the
  server sends an editor holds **no other creator's or editor's name, job, ads, thumbnails or states**; the filter is in the API
  (`EditingAdReader::deliverables`), not in the screen. An editor with no job in the wave gets nothing (refused, as before). The
  agency's deliverables page is unchanged (every job). Built in `f0013e29`; proven in `EditingAdReadsTest.php` (two editors, the
  agency as positive control, an editor with no job) and the `pl72` browser suite.

**Change carried by the PL-7.1 Stage 1 prompt (not one of R1 to R7; flagged in the report).** Step B(e) of the prompt puts the **brand
kit's backend into PL-7.1** (§1.2 and §10 had it in PL-7.2) and asks for **the existing resumable upload code with its own small
finishing step** (§1.2 had one presigned PUT). PL-7.1 is built to the prompt; the kit's screens stay with PL-7.2's screens unless ruled
otherwise.

**The open questions in §11 are closed** by R1 to R7. Q22 by R4, Q24 by R2, Q27 by R5; every other question by its recommendation.

**PROD-DATA RISK for PL-7.1: ⚠ rows in existing tables, no schema change to an existing table.** With `editing_enabled` **on**,
PL-7.1 writes into these EXISTING tables: `agency_user_invitations` (new rows whose `role` is the new value `agency_editor`),
`users` (the account an invited editor creates on accepting, the existing accept flow), `agency_users` (the editor's membership, `role`
= `agency_editor`), `board_cards` (a wave creator's existing card changes its column to In edits when an editor starts a job),
`board_card_movements` (one row per such move), `notifications` (bell rows; one queued mail per assignment), `audit_logs` (ids and
codes only). The flag's own row is written by Pedram in the admin app (the existing feature table). No existing row is updated except the
card's column. Every other write goes to the new PL-7.1 tables (§1.1, and the kit table moved from §1.2). With the flag **off**: no row,
no query in any of them (proved in step B(j)). The wall (§3) writes nothing.

---

Date: 2026-12-07. Branch `pl`, tip `bdfe21a2`. Status: **PLAN ONLY, nothing built.** Read with `pl-7-inventory.md` (what exists,
`path:line`). Rulings R1 to R5 are Pedram's. Proposals P1 to P13 are the reviewer's and are **not ruled**: this plan is written to them,
and §11 lists each one with my recommendation, including where I would change it. Where a recommendation differs from a proposal, the
plan below follows the recommendation and says so.

**Flag.** `editing_enabled`, off by default, needs `handoff_enabled` (and so `waves_enabled`, `strategy_enabled`,
`creators_scripts_enabled`, `portal_enabled`), built the same way (`EditingEnabled::active()` ANDs with `HandoffEnabled::active()`; the
admin toggle; `features.editing` on `/me`). It gates PL-7 only and is never reused.

**PROD-DATA RISK: LOW (⚠ rows, no schema change to an existing table).** Every new table is new. **No existing table changes its
schema**: the role is a string column with no CHECK (`agency_users.role`, `agency_user_invitations.role`), and `notifications.type`
and `audit_logs.action` are strings with no CHECK (checked). With the flag on, PL-7 **writes rows into existing tables**:
`agency_users` and `agency_user_invitations` (the new role value `agency_editor`), `board_cards` and `board_card_movements` (a wave
creator's card moves to In edits), `notifications`, `audit_logs`. With the flag off: no row, no query (proved per chunk, §8). The
footage tables are **frozen** (staging ran them, deploy log "WHERE WE ARE") and PL-7 does not change them.

## 1. Data

All migrations: additive, schema only, `SET LOCAL lock_timeout = '5s'` first on PostgreSQL, one transaction, honest `down()`, listed in
`tests/Support/pl_migrations.txt`, rehearsed up, down, up on PostgreSQL 16 and 17 (and 18.4, the staging version, if Pedram wants the
difference closed: merge checklist line of PL-6X). Every table has `id`, `ulid` (unique), `agency_id` (restrict) and timestamps, uses
`BelongsToAgency`, and is listed in the erasure registry in the same commit.

### 1.1 PL-7.1 tables

**`wave_editing_settings`** (P6, one row per wave). `wave_id` unique → `waves` restrict; `aspect_ratios` jsonb (subset of `9:16`, `4:5`,
`1:1`, `16:9`, at least one); `min_seconds`, `max_seconds` smallint nullable (CHECK `0 < min ≤ max ≤ 600`); `subtitles`, `placement`,
`end_card` string(300) nullable (plain text); `edits_due_days_before_go_live` smallint (default 10, plan Q7); `updated_by_user_id`
nullOnDelete; `revision` int (optimistic save like the scripts).

**`editing_jobs`** (P2: one creator's one script).

| Column                                         | Type                     | Rule                                                                              |
| ---------------------------------------------- | ------------------------ | --------------------------------------------------------------------------------- |
| `wave_id`                                      | → `waves`                | restrict                                                                          |
| `brief_id`                                     | → `handoff_briefs`       | restrict                                                                          |
| `script_id`                                    | → `wave_scripts`         | restrict; unique `(brief_id, script_id)`                                          |
| `script_version_id`                            | → `wave_script_versions` | restrict; the version the brief carries **now** (§1.4)                            |
| `creator_id`                                   | → `creators`             | restrict (the creator row is anonymised on erasure, never deleted)                |
| `editor_user_id`                               | → `users`, nullable      | nullOnDelete; NULL = in the pool                                                  |
| `assigned_by_user_id`                          | → `users`, nullable      | nullOnDelete                                                                      |
| `assignment_source`                            | string(8) nullable       | CHECK `assigned`, `claimed`                                                       |
| `assigned_at`, `started_at`                    | timestamps nullable      | `started_at` = first editor on it (card moves)                                    |
| `state`                                        | string(20)               | CHECK `ready`, `on_hold`, `editing`, `in_review`, `changes_requested`, `approved` |
| `due_on`                                       | date nullable            | from the wave setting, changeable per job (Q7)                                    |
| `notes`                                        | text nullable, ≤ 4000    | the strategist's editing notes (P4)                                               |
| `notes_updated_by_user_id`, `notes_updated_at` |                          | nullOnDelete                                                                      |
| `round`                                        | smallint default 0       | current review round number (7.3)                                                 |
| `script_changed_at`                            | timestamp nullable       | set when Send update moved `script_version_id` under an editor (§1.4)             |
| `revision`                                     | int                      | optimistic lock for notes                                                         |

Indexes: `(agency_id, state)`, `(editor_user_id, state)`, `(wave_id)`. No soft delete: a job is never deleted (a withdrawn job is
`on_hold` forever if its script leaves the brief, §1.4).

**`editing_job_messages`** (P10, the questions thread). `job_id` → restrict; `author_user_id` nullOnDelete; `body` text ≤ 2000;
`request_id` (unique per author, idempotent posts as in `wave_client_comments`); `edited_at`, `deleted_at` (soft: text set to NULL,
"message removed"). Flat, no replies.

### 1.2 PL-7.2 tables

**`brand_editing_kit_files`** (P7). `brand_id` → restrict; `kind` CHECK `music`, `logo`, `font`, `end_card`, `other`; `object_key`
unique (`agencies/{a}/brands/{b}/editing-kit/{ulid}`, ulids only); `original_filename` string(255); `size_bytes`; `declared_mime`;
`status` CHECK `pending`, `ready`; `uploaded_by_user_id` nullOnDelete; `deleted_at` (soft; object purged by the sweeper after 7 days).
One presigned PUT (the pattern of `BrandFileUploadService`), up to 500 MB, any type, served only as a download
(`Content-Disposition: attachment`, `application/octet-stream`): we never open these files (Q11).

**`editing_ads`** (one per hook of the job's script version). `job_id` → restrict; `hook_key` string(40) (the hook's id inside the frozen
version content; stable across versions because hooks keep their row id); `position` smallint (Ad 1, 2, 3); `state` CHECK `empty`,
`uploaded`, `in_review`, `changes_requested`, `approved`, `retired`; `current_version_id` nullable → `editing_ad_versions` restrict;
`retired_at`. Unique `(job_id, hook_key)`.

**`editing_ad_versions`** (P8: V1, V2…, old ones kept). `ad_id` → restrict; `number` smallint (unique `(ad_id, number)`, set at
complete, so an aborted upload uses no number); `status` CHECK `uploading`, `completing`, `uploaded`, `aborted` (the clip pattern);
`object_key` unique (`agencies/{a}/brands/{b}/waves/{w}/ads/{job}/{version}`); `s3_upload_id`; `part_size`; `declared_bytes` (CHECK
`0 < x ≤ 2147483648`); `actual_bytes`; `container` CHECK `mp4`, `mov`; `declared_mime`; `original_filename` (scrubbed on creator erasure,
§9); `file_last_modified`; `reported_width`, `reported_height`, `reported_duration_ms` (nullable; **read by the editor's browser and sent by
it**; information only, never trusted for a decision); `uploaded_by_user_id` nullOnDelete; `started_at`, `last_activity_at`,
`completed_at`, `expires_at`, `purge_after`, `object_deleted_at`. Partial unique index: one `uploading|completing` row per ad.

Upload: the same storage seam (`FootageStorage`), the same sniffer (MP4, MOV, HEVC accepted), the same limits (2 GiB, 16 MiB parts),
the same browser uploader (`createFootageUploader` with an ad-version API object). The server side needs a completer for this table.
**Recommendation (Q12): a second, small completer that follows the footage three-phase pattern line by line, and no change to the
footage completer** (it runs on staging; touching it re-opens PL-6.3's proofs). The alternative, one shared completer, is cleaner code and
a larger risk; Pedram picks.

### 1.3 How a job is born

In `FootageSubmissions::settle` (`FootageSubmissions.php:144-162`), right after the submission becomes `approved`, inside the same
transaction and the same locks, **only when `editing_enabled` is on** (and with no query when it is off): for every script in the brief's
current version (`ApprovedScriptSet`), create the job if it does not exist (`ready`, in the pool, `due_on` from the wave setting), or
wake an `on_hold` job back to `ready` (or to `editing` if it has an editor) with the new `script_version_id`. Ads (7.2) are made lazily on
the first look at the job's upload page, like footage slots, from the hooks of `script_version_id`.

Recommendation (Q3): the whole creator's footage approved, not script by script, because that is the one moment the code already has
(the submission is per creator, not per script).

### 1.4 When the script or the footage changes after the job exists

- **The job shows the frozen version the brief carries, never the live script.** Editing a live script changes nothing for the editor.
- **Send update** with a new approved version reconciles the footage slots (existing code). If the submission leaves `approved`
  (changed or new slots), every job of that brief that has **no editor** goes to `on_hold` ("Waiting for footage"). A job **with** an
  editor cannot get there: its card is in In edits, and footage then refuses re-film (`footage.editing_started`). For "Send update" with
  an editor on the job, the job keeps its editor and is marked `script_changed` (a timestamp column `script_changed_at`, shown as a banner
  "The script changed on <date>; see what changed"), and its `script_version_id` moves to the new version. **Ads follow hooks by
  `hook_key`:** a new hook gives a new `empty` ad; a hook gone retires its ad (`retired`, versions kept, hidden); a changed hook keeps its
  ad and, if `approved`, returns it to `uploaded` (needs the agency's eye), like the footage rule.
- A script that leaves the brief puts its job `on_hold` for good (hidden from the pool, shown to the agency as "Script removed").

### 1.5 PL-7.3 tables: comments, drawings, rounds

**`editing_rounds`** (one review round of one job). `job_id` → restrict; `number` smallint (unique `(job_id, number)`); `state` CHECK `open`
(the editor is fixing), `resubmitted`; `opened_by_user_id`, `opened_at`, `resubmitted_by_user_id`, `resubmitted_at`. Round 0 is not a row:
the first submission is "for review".

**`editing_ad_decisions`** (append-only). `ad_id`, `ad_version_id` (restrict: the version the reviewer saw), `round_id` nullable;
`decision` CHECK `approved`, `changes_requested`; `note` text ≤ 2000 nullable (frame 06 "Note from Jess", Q15); `decided_by_kind`
CHECK `agency`, `client`; `decided_by_user_id` nullOnDelete; `decided_by_client_person_id` nullable → `client_people` nullOnDelete
(**never written in PL-7**; there so PL-8 needs no change to this table); CHECK that exactly the column of the kind is set (or both NULL
after erasure).

**`editing_comments`** (time-coded, with an optional drawing).

| Column                                      | Rule                                                                 |
| ------------------------------------------- | -------------------------------------------------------------------- |
| `ad_version_id` → `editing_ad_versions`     | restrict: a comment is pinned to the version it was made on          |
| `round_id` → `editing_rounds`, nullable     | the round it belongs to                                              |
| `author_kind`                               | CHECK `agency`, `client` (PL-7 writes `agency` only)                 |
| `author_user_id`                            | nullOnDelete                                                         |
| `author_client_person_id` → `client_people` | nullable, nullOnDelete, **unused in PL-7**                           |
| `at_ms`                                     | int, CHECK `≥ 0`; ≤ the version's reported length + 1 s when known   |
| `body`                                      | text, 1 to 2000 characters, plain text (control characters stripped) |
| `drawing`                                   | jsonb nullable (below)                                               |
| `done_at`, `done_by_user_id`                | the editor's tick                                                    |
| `request_id`                                | unique per author: a double click makes one row                      |
| `edited_at`, `deleted_at`                   | the author may edit or remove while the round is open                |

**Drawings are shapes, not pictures.** `drawing = { "v": 1, "shapes": [ { "type": "pen"|"arrow"|"rect"|"ellipse", "color":
"red"|"yellow"|"green"|"blue"|"white", "width": 1..3, "points": [[x, y], …] } ] }`, `x` and `y` in 0..1 **relative to the video picture**
(not the player box, so letterboxing and screen size do not move them), rounded to 4 decimals. Limits: ≤ 20 shapes, ≤ 500 points per pen
shape (2 for arrow, rect, ellipse), ≤ 16 KB encoded; validated on the server, refused with `editing.drawing_invalid`. I found no reason to
store pictures: shapes are smaller, scale to any player size, can be validated, and hold no hidden content.

**Time codes.** Stored as milliseconds. Shown as `m:ss.t` (tenths), not as frames: we never read the file's frame rate (no server
probe, R5) and browsers do not expose it reliably. The comment's play button seeks to `at_ms`; browsers seek to the nearest decodable
frame, so "the frame" is approximate (Q16). The drawing shows while the playhead is within ±0.5 s of `at_ms` and the video is paused at it.

### 1.6 State of a job (all three chunks)

```
(footage approved) ─▶ ready ─assign/claim─▶ editing ─submit for review─▶ in_review ─all ads approved─▶ approved
                        ▲  │                   ▲   │                        │
                        │  └─release (no upload)┘   │                        └─any ad changes requested─▶ changes_requested
                        │                           │                                                       │
             footage re-opened, no editor ─▶ on_hold ◀┘(script removed)          resubmit (every changed ad has a new version) ─▶ in_review
```

`approved` = "ready for the client" (P11); PL-8 starts from it. An ad's state is `empty` → `uploaded` (has a current version, not yet
submitted) → `in_review` → `approved` or `changes_requested` → `uploaded` (new version) → `in_review` on resubmit.

## 2. API

All editing routes: `['auth:web','tenancy.agency','tenancy']`, prefix `agencies/{agency}/editing`, flag check first (404 `not_found`
when off or any prerequisite off, nothing written), then the role wall (§3), then the policy `EditingPolicy`. Refusals are 409 with a
plain code unless said. `{job}`, `{ad}`, `{version}`, `{comment}` are ulids resolved **inside the agency**; another agency's ulid is 404.

| Method, path                                                                                                                           | Who                                                                                                                  | What, and its refusals                                                                                                                                                                | Audit                                                |
| -------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | ---- | --- |
| **7.1**                                                                                                                                |                                                                                                                      |                                                                                                                                                                                       |                                                      |
| `GET jobs` (`?scope=mine                                                                                                               | pool                                                                                                                 | all`, `stage`, `q`)                                                                                                                                                                   | editor: `mine`, `pool`; admin, manager, staff: `all` | list | —   |
| `GET jobs/counts`                                                                                                                      | editor                                                                                                               | dashboard counts                                                                                                                                                                      | —                                                    |
| `GET jobs/{job}`                                                                                                                       | editor of the job; any editor while it is in the pool (read-only brief preview, no downloads); admin, manager, staff | the job page                                                                                                                                                                          | —                                                    |
| `POST jobs/{job}/claim`                                                                                                                | editor                                                                                                               | pool to `editing`; `editing.already_taken`, `editing.on_hold`                                                                                                                         | `editing.job_claimed`                                |
| `POST jobs/{job}/assign` `{editor}`                                                                                                    | admin, manager                                                                                                       | assign or reassign; the editor must be an accepted editor of this agency (`editing.not_an_editor`, 422)                                                                               | `editing.job_assigned`                               |
| `POST jobs/{job}/unassign`                                                                                                             | admin, manager; the editor themself before their first upload (`editing.release_after_upload`)                       | back to the pool                                                                                                                                                                      | `editing.job_released`                               |
| `PUT jobs/{job}/notes` `{notes, revision}`                                                                                             | admin, manager, staff                                                                                                | `editing.stale` on revision                                                                                                                                                           | `editing.job_notes_saved` (no text)                  |
| `PUT jobs/{job}/due` `{due_on}`                                                                                                        | admin, manager                                                                                                       |                                                                                                                                                                                       | `editing.job_due_changed`                            |
| `GET waves/{wave}/settings`, `PUT`                                                                                                     | GET: all; PUT: admin, manager                                                                                        | P6                                                                                                                                                                                    | `editing.wave_settings_saved`                        |
| `POST jobs/{job}/footage/links` `{files:[ulid…] ≤ 5}`                                                                                  | editor of the job; admin, manager, staff                                                                             | signed GET, 5 minutes, attachment, name from ids and codes; only the **current approved** clips and the extras of this job's script; anything else 404                                | `editing.footage_downloaded` per file                |
| `GET jobs/{job}/messages`, `POST`                                                                                                      | editor of the job; admin, manager, staff                                                                             | P10                                                                                                                                                                                   | `editing.job_message_posted` (ids)                   |
| `PATCH`, `DELETE jobs/{job}/messages/{m}`                                                                                              | the author, within the job                                                                                           |                                                                                                                                                                                       |                                                      |
| Invitation of an editor                                                                                                                | the existing `POST agencies/{agency}/invitations` with role `agency_editor`                                          | refused with the flag off (`invitation.role_not_available`, 422); refused for an e-mail that is a creator account or a member of another agency (`invitation.editor_must_be_new`, Q2) | existing                                             |
| **7.2**                                                                                                                                |                                                                                                                      |                                                                                                                                                                                       |                                                      |
| `GET brands/{brand}/kit`; `POST` init, `POST {file}/complete`, `DELETE {file}`, `POST {file}/link`                                     | GET and link: editor with a job of that brand, admin, manager, staff; write: admin, manager                          | P7                                                                                                                                                                                    | `editing.kit_file_*`                                 |
| `GET jobs/{job}/ads`                                                                                                                   | as job page                                                                                                          | ads, versions, open uploads                                                                                                                                                           | —                                                    |
| `POST ads/{ad}/uploads`, `POST uploads/{v}/parts`, `GET uploads/{v}`, `POST uploads/{v}/complete` `{reported_*}`, `DELETE uploads/{v}` | the job's editor; refused when the ad is `in_review` or `approved` (`editing.ad_locked`), or the job is `on_hold`    | the footage protocol                                                                                                                                                                  | `editing.ad_version_uploaded`                        |
| `POST versions/{v}/play`                                                                                                               | editor of the job, admin, manager, staff                                                                             | signed GET, 15 minutes                                                                                                                                                                | —                                                    |
| `POST versions/{v}/download`                                                                                                           | same                                                                                                                 | 5 minutes, audited                                                                                                                                                                    | `editing.ad_downloaded`                              |
| `POST jobs/{job}/submit`                                                                                                               | the job's editor                                                                                                     | every non-retired ad has a current version, none uploading (`editing.ads_missing`, `editing.upload_in_progress`)                                                                      | `editing.job_submitted`                              |
| `GET waves/{wave}/deliverables`                                                                                                        | admin, manager, staff; editor: read-only, only waves where they hold a job, own jobs only (Q21, B3)                  | P11                                                                                                                                                                                   | —                                                    |
| **7.3**                                                                                                                                |                                                                                                                      |                                                                                                                                                                                       |                                                      |
| `GET ads/{ad}/review`                                                                                                                  | as job page                                                                                                          | versions, comments, decisions                                                                                                                                                         | —                                                    |
| `POST versions/{v}/comments` `{at_ms, body, drawing?, request_id}`                                                                     | admin, manager, staff (reviewers) **and** the job's editor (a reply-like note at a time; Q20)                        | refused on a non-current version (`editing.version_not_current`) and when the job is not `in_review` or `changes_requested` (`editing.round_closed`)                                  | `editing.comment_added` (ids)                        |
| `PATCH`, `DELETE comments/{c}`                                                                                                         | author, while the round is open                                                                                      |                                                                                                                                                                                       |                                                      |
| `POST comments/{c}/done`, `DELETE comments/{c}/done`                                                                                   | the job's editor                                                                                                     |                                                                                                                                                                                       | —                                                    |
| `POST ads/{ad}/approve` `{version}`                                                                                                    | admin, manager, staff                                                                                                | `editing.version_changed` if `version` is not current; `editing.already_decided`                                                                                                      | `editing.ad_approved`                                |
| `POST ads/{ad}/changes` `{version, note?}`                                                                                             | admin, manager, staff                                                                                                | needs at least one comment on that version or a note (`editing.changes_need_comment`, 422); opens the job's round if none open                                                        | `editing.ad_changes_requested`                       |
| `POST jobs/{job}/resubmit`                                                                                                             | the job's editor                                                                                                     | every `changes_requested` ad has a newer version (`editing.ads_not_fixed`)                                                                                                            | `editing.job_resubmitted`                            |

**Rate limits** (named limiters next to `footage-*`): `editing-comments` 30 per minute and 500 per day per user (comments and job
messages: where a person creates rows freely); `editing-write` 60 per minute (claim, assign, decisions, notes); `footage-parts` and
`footage-link` reused for ad uploads and links; kit init 20 per hour per user. **Caps:** 1000 comments per ad version, 500 messages per job
(`editing.limit_reached`), counted under the row lock, so they hold with any cache store.

**Audit.** Every action above, metadata ids and codes only (`job_id`, `ad_id`, `version_number`, `round`, `decision`, `assignment_source`),
added to `AuditPayloadKeys`; never a note, comment, message, drawing, file name or e-mail address.

## 3. The role wall

**Role.** `AgencyRole::AgencyEditor = 'agency_editor'`. One agency per account (P1): an editor invitation is refused for an e-mail that
already has an account that is a creator or a member of any agency, and an editor's account cannot accept another agency's invitation
(`invitation.editor_must_be_new`, Q2). So the wall never depends on the first-membership pick in `BrandPolicy` and friends.

**API: deny by default, at one choke point, plus a second layer.**

1. `SetTenancyFromAgencyRoute` (`tenancy.agency`, the middleware every agency route already passes) reads the membership's role. If it is
   `agency_editor` and the matched route is **not** on the editor allow-list, it answers **404** (as for a non-member; no leak of what
   exists). The allow-list is route names: `editing.*` plus nothing else. This one change closes all 176 member-only routes and every
   future route that forgets a role check. **The wall does not read the flag**: with the flag off an editor still reaches nothing.
2. Second layer: `CurrentAgencyRole::for()` gains `isEditor()`, and every `!== null` policy check becomes "a member who is not an editor"
   (a small, mechanical change in seven policies), so a route mistakenly put on the allow-list still refuses. `Agency::notifiableMembers()`
   is unchanged (admins and managers): editors never get agency notices.
3. Routes outside the tenancy stack: `GET/PATCH me`, `me/notifications`, `me/notification-preferences`, sign-in, 2FA: allowed.
   `creators/me/*`: an editor has no creator row; tested to answer 404 or empty. `jobs/{job}` (tracked jobs): per user already. Bulk
   creator invite: admin only already. Each is a line in the wall test.

**Proof (PL-7.1 backend):**

- An **architecture test enumerates every registered route** (`Route::getRoutes()`), classifies it (agency group, editing, personal,
  creator, portal, public, admin) and asserts: an editor request to every agency-group route not named `editing.*` gets 404, with a
  positive control (an admin of the same agency gets not-404 on the same route with the same ids). The test fails when a new route is
  added without a class. This replaces the hand count with a machine count and keeps it true.
- A request test per module with real ids (a brand, a wave, a campaign, a creator, a thread, a file) for an editor (404) and for staff
  (200), one value per negation.
- **Agency A against agency B:** an editor of A calls every editing route with B's ulids (job, ad, version, comment, wave, brand, kit
  file): 404 each, and the same call with A's ulids succeeds (positive control). A's editor sees no B row in `jobs?scope=pool`.
- Break-reverts: remove the role check from the middleware (the architecture test goes red on all member-only routes); put a strategy
  route on the allow-list (the second layer goes red); remove the agency filter from a job lookup (the A/B test goes red).

**Web.**

- A new guard `requireNotEditor` on every agency-shell route, and `requireEditor` on the editor's routes. The existing architecture test
  (`agency-routes-agency-user-guard.spec.ts`) gains: every route with layout `agency` has `requireNotEditor`; every route with layout
  `editor` has `requireEditor`.
- A separate `EditorLayout` (frame 01 menu) instead of hiding items in `AgencyLayout`. Landing: an editor goes to `editor.jobs` after
  sign-in and from `/`.
- The agency menu never renders for an editor; a Playwright spec signs in as an editor, visits every agency route by URL and sees the
  editor's "not available" page each time (with staff as the positive control).

## 4. Races that need a real two-connection proof

Tools: `tests/Support/LockProof.php` (PROBE, HOLD, RACE), PostgreSQL only. **HOLD proofs are the proof** (row 115: RACE alone was not
sensitive for footage). Lock order for PL-7, extending the footage order: **wave → board card → job → round → ad → version → comment**;
never an earlier lock while holding a later one; no lock held across a store call.

| #   | Race                                                  | Expected                                                                                                                                                                                         | Proof          |
| --- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------- |
| E1  | Two editors claim one job                             | exactly one `editing`; the other `editing.already_taken`; one card move, one audit row                                                                                                           | HOLD + RACE    |
| E2  | Claim against assign                                  | one wins; the loser sees `editing.already_taken` (editor) or the assign overrides only if it read the job after the claim committed (the request carries the job `revision`)                     | HOLD           |
| E3  | Reassign while an upload completes                    | complete step C re-reads the job; the version is **kept and counted** (the file belongs to the job) and attributed to its uploader; the old editor's next call gets `editing.not_your_job` (Q13) | HOLD on C      |
| E4  | Approve while a new version uploads                   | approve carries the version the reviewer saw; if C committed first, `editing.version_changed`; if approve first, the upload is refused at C (`editing.ad_locked`) and aborted                    | HOLD both ways |
| E5  | Two reviewers decide one ad                           | the ad lock serialises; the second gets `editing.already_decided`; one decision row                                                                                                              | HOLD + RACE    |
| E6  | Resubmit while a comment is added                     | the round lock serialises; a comment that loses gets `editing.round_closed`; a resubmit that loses still succeeds and the comment is in the closed round (shown)                                 | HOLD both ways |
| E7  | Footage re-opened (Send update) while a claim happens | the wave lock serialises: either the job is claimed (card In edits, then re-film refused) or it is `on_hold` and the claim gets `editing.on_hold`                                                | HOLD           |
| E8  | Footage approved twice in a row (settle runs twice)   | one job per `(brief, script)`: the unique key, never a 500                                                                                                                                       | RACE           |
| E9  | Editor removed from the agency while holding jobs     | membership soft-delete and job reads under the job lock: the jobs go back to the pool in the same transaction; a late upload complete keeps the file (E3 rule)                                   | HOLD           |

Every proof asserts no deadlock (`40P01` fails the test) and the final state, and has a break-revert.

## 5. Playback without conversion

| File                     | Chrome / Edge (Mac, Windows)                                                                    | Safari (Mac, iPhone) | Firefox                                              |
| ------------------------ | ----------------------------------------------------------------------------------------------- | -------------------- | ---------------------------------------------------- |
| MP4, H.264               | plays                                                                                           | plays                | plays                                                |
| MOV, H.264               | usually plays (same ISO-BMFF box structure)                                                     | plays                | usually plays                                        |
| MP4 or MOV, HEVC (H.265) | plays where the system has a hardware decoder (most Macs; Windows only with the HEVC extension) | plays                | **not proven**; recent versions on some systems only |
| HDR / Dolby Vision HEVC  | as HEVC, colours may be wrong                                                                   | plays                | as HEVC                                              |

Only the Chrome row for H.264 and HEVC is proven on this machine (`canPlayType` probe and Pedram's own HEVC MOV, `pl-6-3-review.md`);
everything else in the table is general knowledge, **not tested here**. What the page does:

- **At upload** (7.2) the editor's browser loads the file's metadata into a hidden `<video>`. If it gets a picture size and a length, the
  card shows "1080×1920 · 0:19" against the spec ("9:16 ✓", "15–25 s ✓" or "outside 15–25 s"), information only (P8). If the browser cannot
  read it (`videoWidth = 0` or an error): "This browser can't play this file, so reviewers may not be able to watch it. The spec asks for
  MP4 H.264." The upload is never blocked.
- **In the player** (7.2 and 7.3) the footage rule: `noPicture()` (sound but no picture) or an error shows "This browser can't play this
  version. Download it to watch." with a download button. Comments and drawings stay readable without the picture.
- The spec's default format text is "MP4 · H.264": the cheapest way to make every reviewer's browser play the ads.

## 6. Screens per chunk

Widths: 1600 (designed) and 390 (no frame). Every page has an empty, a loading (skeleton of the same shape) and an error state (plain
sentence and "Try again"). **With the flag off:** no editor can be invited (the role is not in the list), the editor shell shows only "Video
editing is not switched on for your agency" with sign-out and personal settings, and **no agency page gains a node or a request** (no
"Editing" tab, no card chip, no call to `editing/*`). Agency and creator walk baselines are unchanged in every chunk; proven by the walk
jobs and a Vitest per touched page.

At 390: the editor pages are lists that stack; uploads work; the review player plays and shows comments, but **drawing is desktop only**
(fingers on a 390 video are not precise; Q26). The agency app has no phone layout today (rows 123, 130): the agency's new screens follow
the same pages and are not made phone-perfect in PL-7.

**PL-7.1 Editors and jobs.** Editor: shell and menu (frame 01, without Files, Messages and the agent counter; Q1); My jobs (01: counters
Assigned to me, Ready to edit, Changes requested, Due this week; table; search; Stage filter); Open pool (list with Claim; the "Open pool" card
on 01); the job page (02: header, step bar with PL-7 steps Brief received, Footage approved, Edit, Upload, Review; spec card; editing notes;
script and approved footage with the language switch; clip downloads one by one; "Download everything" (P5); creator card with name,
market, persona; Questions thread). Empty: "No jobs yet. Jobs appear here when a creator's footage is approved." Agency (no frame; Q22):
an "Editing" tab on the wave with the jobs list (creator, script, editor picker, due date, state) and the wave's editing settings;
invitation of an Editor in the existing invite dialog; the card drawer shows "In edits · <editor>".

**PL-7.2 Final ads and deliverables.** Editor: the upload page (frame 03 without the agent panel: one card per ad, resumable upload,
progress, versions V1, V2 listed under the card, spec check as information, "Submit for review"); the kit on the job page's right rail
(frame 02 "Files for this job"). Agency: brand kit on the brand page (upload, list, delete); deliverables per wave (frame 05/07 without
Send and agent lines): one block per creator, a tile per ad with state, totals, "Ready for the client" when every ad is approved. Editor:
the deliverables page read-only (Q21).

**PL-7.3 Review player and revision rounds.** Agency (no frame for the agency side; built from frame 06's three columns and frame 15's
title as the closest layout): ad list of the job or wave on the left, the player in the middle (play, pause, frame-step ±1/25 s, time
`m:ss.t`, version switch V1/V2/…, "Add comment at 0:17.4", drawing tools), comments on the right (time, author, drawing mark, text; seek on
click), "Approve" and "Ask for changes" with an optional note. Editor: Revisions menu item and frame 06 (round, ads with "Changes" or
"Approved", comment ticks, the note, "Upload V2", "Resubmit · n/m fixed").

## 7. Notifications and mail

All texts in 24 locales, machine-written except English, said to be so (checklist item 16). Bell texts are rendered on the client from
the type (`templates.ts`); data holds ids only.

| Event                                      | Who                                                                              | Bell                              | Mail                                                  |
| ------------------------------------------ | -------------------------------------------------------------------------------- | --------------------------------- | ----------------------------------------------------- |
| Editor invitation                          | the invited person                                                               | —                                 | existing invitation mail, with the role word "Editor" |
| Job assigned or reassigned to you          | the editor                                                                       | yes                               | **yes** (Q25)                                         |
| Job taken off you (reassigned, unassigned) | the editor who had it                                                            | yes                               | no                                                    |
| New jobs in the pool                       | every editor of the agency                                                       | yes, at most one per wave per day | no                                                    |
| A job was claimed                          | the person who would have assigned it: admins and managers (`notifiableMembers`) | yes                               | no                                                    |
| Question posted by the editor              | admins and managers, plus the job's `assigned_by` user if staff                  | yes                               | no                                                    |
| Answer in the thread                       | the job's editor                                                                 | yes                               | no                                                    |
| Job submitted or resubmitted for review    | admins and managers, plus `assigned_by`                                          | yes                               | no                                                    |
| Changes requested                          | the job's editor                                                                 | yes                               | **yes**                                               |
| All ads of a job approved                  | the job's editor; admins and managers                                            | yes                               | no                                                    |
| Script changed under a job (§1.4)          | the job's editor                                                                 | yes                               | no                                                    |

Agency side is bell only, as PL-6X.2 ruling 8. The editor's mails follow `User::mailLocale()` and the existing preferences page (new
toggles; the preference specs' counts change, as they did in PL-6.3).

## 8. Tests per chunk

Every chunk: Pest by file and folder on SQLite and on PostgreSQL (throwaway `pl7x_test` databases, name printed before each command);
the Audit, Erasure and Tenancy folders on both before a push; Larastan, Pint; Vitest by folder; vue-tsc and ESLint; one Playwright spec
per chunk (`pl71`, `pl72`, `pl73`, DB `pl7x_e2e`), run alone; screenshots at 1600 and 390 read line by line; break-revert for every
gate below, `git status` after each.

- **7.1:** the wall (§3, the route enumeration test, the A/B test, the web guard test); invitation rules; job birth at settle (one job per
  script, none with the flag off, none for a normal campaign); claim, assign, unassign, due, notes; footage links (only current approved
  clips of this script; a superseded clip 404; another job's clip 404); thread caps and limits; E1, E2, E7, E8, E9; card to In edits by
  rule under the wave lock; footage re-film refused after that (the existing rule, now reached); flag off: every route 404, no row, no
  query (query log assertion like `Pl61NormalCampaignUnchangedTest`); notifications; erasure registry entries (the verifier).
- **7.2:** kit upload, delete, links (types refused: none; size cap; editor of another brand 404); ad slots from hooks; the upload protocol
  for versions (start, parts, resume, complete, abort, sniff MOV and MP4, HEVC accepted, a non-video refused, size mismatch refused); version
  numbering (aborted takes no number); submit rules; deliverables counts; E3, E4 (upload side); the sweeper extended to ad versions and kit
  files (`--dry-run`); a MinIO contract test (local only, row 116 pattern).
- **7.3:** comments (time bounds, body bounds, drawing schema refusals, caps, idempotent `request_id`), decisions, rounds, ticks,
  resubmit; E4, E5, E6; versions compare; the PL-8 columns stay NULL (a test that PL-7 never writes `client` authors).
- **Vitest:** the drawing normaliser (picture box versus player box, letterbox), time formatting, the spec check, the counts.
- **Flag-off proof per chunk:** with `editing_enabled` off, the agency and creator walk baselines are byte-identical and every agency page
  makes no `editing/*` request (Playwright network assertion).

## 9. Erasure (P13)

| Who is erased                                                                                        | Jobs, ads, versions (objects)                                          | Comments, messages, notes                                  | Names                                                                                                                                                                                                |
| ---------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ---------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Creator** (the existing creator erasure)                                                           | **kept** (ads belong to the brand, like footage, ruling of 2026-12-04) | kept (agency's work about the ad)                          | creator row anonymised (existing); `editing_ad_versions.original_filename` and `file_last_modified` set to NULL (file names hold the creator's name by the naming rule); download names never had it |
| **Editor** (agency person: today a user deletion, user foreign keys `nullOnDelete`, "Former member") | kept; `uploaded_by_user_id` NULL                                       | kept, author shown "Former member" (**Jordan**, Q24)       | —                                                                                                                                                                                                    |
| **Agency person who reviewed**                                                                       | kept                                                                   | as the editor                                              | —                                                                                                                                                                                                    |
| **Client person (PL-8)**                                                                             | —                                                                      | kept, `author_client_person_id` NULL, as PL-6X.2 ruling 13 | —                                                                                                                                                                                                    |

Every new table and column goes into `ErasureRegistry` in the commit that creates it; `RegistryVerifier` fails CI otherwise. Retention of
ads: none set, like footage (row 113 needs Jordan; add ads to the same question).

## 10. Chunks, size, and whether three is right

| Chunk                                        | Backend stage (pushed, CI green cited)                                                                                                                                                                                                             | Screens stage (not pushed before the walk)                                                                      | Size                           |
| -------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | ------------------------------ |
| **PL-7.1 Editors and jobs**                  | flag; role and wall (middleware, second layer, route enumeration test); invitations; `wave_editing_settings`, `editing_jobs`, `editing_job_messages`; job birth; claim, assign, unassign; footage links; thread; card rule; notifications; erasure | editor shell, My jobs, Open pool, job page (01, 02 without kit), agency Editing tab and settings, invite option | **L** (the wall is half of it) |
| **PL-7.2 Final ads and deliverables**        | kit table and routes; ads and versions; upload protocol and completer; submit; deliverables; sweeper                                                                                                                                               | upload page (03), kit rail, brand kit, deliverables (05, 07 without Send)                                       | **M**                          |
| **PL-7.3 Review player and revision rounds** | rounds, decisions, comments with drawings; approve, changes, ticks, resubmit; races                                                                                                                                                                | agency player with comments and drawing; editor revision page (06); version switch                              | **L**                          |

**Is three right?** Yes, with one warning. PL-7.1 is the biggest and the riskiest because the wall touches every agency route, not
because of jobs. If Pedram wants the wall walked on its own, 7.1 splits cleanly into 7.1a (role, wall, invitation, empty editor shell) and
7.1b (jobs), each with a walk (Q27). The sprint table's "6 chunks" for PL-7 and "timed comments; drawing" under PL-8 predate R1; PL-8
shrinks by those two lines.

**Tech-debt rows to open at close-out:** the first-membership pick in five policies (inventory §3.2); time codes are not frame-accurate;
no thumbnails on ad tiles (as row 118).

## 11. OPEN QUESTIONS for Pedram

Each with my recommendation and the reason.

1. **P1, the editor's workspace.** Agree: a new role "Editor" in `apps/main`, walled off. **Change:** the design's menu has Files,
   Messages and Settings. Recommend no Files and no Messages (kit files sit on the job page; questions are the job thread, P10), and
   **Settings for personal settings only** (profile, password, 2FA, language, notifications). An editor needs those; the agency's settings
   stay hidden.
2. **Who invites an editor, and which accounts.** Recommend admin only (as for every role today), and refuse an e-mail that is already a
   creator or a member of any agency. Keeps "one agency per account" true by rule, so the wall never depends on which membership a policy
   picks first.
3. **P2, when a job is created.** Agree: one job per creator per script, one ad per hook (hook + shared body). Recommend creating the jobs
   when the creator's whole footage is approved, because that is the one "approved" moment the footage code already has.
4. **When the board card moves to In edits.** Recommend when an editor is on the job (assigned or claimed), not when the job is created.
   Moving it locks the agency's "Ask to re-film" (PL-6.3 ruling 6), and a job waiting in the pool should not lock it.
5. **Footage re-opened after jobs exist.** Recommend: a job with no editor goes "on hold" until the footage is approved again; a job with
   an editor cannot be re-opened by re-film (already the rule), and a script update reaches it as a "script changed" banner. Nothing is
   deleted.
6. **P3, assignment.** Agree. Add: an editor may give a job back to the pool before their first upload, so a wrong claim is not stuck.
7. **Due dates.** The frames show a due date per job; no ruling or proposal covers it. Recommend one "edits due" setting per wave (days
   before go-live, default 10), changeable per job by admin and manager, like PL-6's dates. Shown, never enforced.
8. **P4, the job page.** Agree. Recommend leaving out the city ("Bratislava"), the "Filmed … iPhone 15 · 4K 30fps" line (needs a server
   probe, R5), "Open in Adobe" and the PDF (no PDF exists; the script is on the page). Recommend showing the creator's "what I actually
   said" beside each line: it is what the editor must subtitle.
9. **P5, Download everything.** Agree: one file after another, each link fetched just before its download (links live 5 minutes; a
   2 GB queue outlives them). The browser may ask once to allow several downloads. No "Download all" for a whole wave in PL-7.
10. **P6, editing spec per wave.** Agree. Recommend fixed fields (formats from a list, length range in seconds, subtitles, placement, end
    card as short texts), edited by admin and manager, so the upload page can compare length and format.
11. **P7, brand kit.** Agree, in PL-7.2. Recommend any file type up to 500 MB, download only, never opened or previewed by us; uploaded
    and deleted by admin and manager. Kit files are tools for Premiere (fonts, music, project files); we cannot check them, so we only store
    and hand them out.
12. **The upload code (R5).** Recommend reusing the storage seam, the sniffer, the limits and the browser uploader as they are, with a
    small completer for ad files that copies the footage pattern, and **no change to the footage completer** (it runs on staging and has its
    own proofs). The alternative, one shared completer, is tidier code and re-opens PL-6.3's tests.
13. **Reassign while the old editor uploads.** Recommend keeping the finished file as a version of the ad (attributed to who uploaded it),
    so a 2 GB upload is never thrown away; the old editor can do nothing after that.
14. **When ads go to review.** P9 does not say. Recommend one "Submit for review" per job when every ad has a version, like the footage
    Submit, so the agency reviews a complete job, not a trickle.
15. **P9, review.** Agree (admin, manager, staff; approve or ask for changes; versions compared by switching; no Premiere export). Add the
    frame 06 "Note from Jess": an optional note when asking for changes, shown above the comments.
16. **Time codes.** Recommend milliseconds stored and `0:17.4` shown, not frames like the design's `00:00:17:12`: we never read the frame
    rate without a server probe (R5), and browsers seek to the nearest frame anyway. Frame-accurate review would need server processing.
17. **Drawings.** Recommend pen, arrow, rectangle and ellipse in five fixed colours, one drawing per comment, stored as shapes relative to
    the picture, drawing on desktop only. Small, checkable, and the same for the PL-8 client player.
18. **Resubmit rule.** Recommend: resubmit needs a new version on every ad that was sent back; the "done" ticks are the editor's own
    checklist and are not required. The frame's "0/5 fixed" counts ads with a new version.
19. **A round per job or per batch.** Frame 06 shows a round over the whole client batch (PL-8). Recommend rounds per job for the
    agency's review in PL-7; comments hang on ad versions, so PL-8 can group a client round over a batch without changing them.
20. **Who may comment on a version.** Recommend reviewers and the job's editor (the editor answers at a time: "moved the cut here"),
    and the editor alone ticks "done".
21. **P11, deliverables.** Agree, **grouped by wave**, not by month: there is no month object, and the design ruling says the monthly batch
    is its own object, made when sending (PL-8). Frame 05 shows it in the editor app with other editors' names: recommend editors see it
    read-only for waves where they have a job.
22. **Where the agency side lives (no frame).** Recommend an "Editing" tab on the wave (jobs with the editor picker and due dates, the
    editing settings, the deliverables, the review player), and "Review ads" from the board card drawer. Needs a frame or Pedram's
    acceptance of a plain layout built from frames 05 and 06.
23. **P12, the board.** Agree with a change: the card moves to In edits when an editor starts (Q4) and stays there through PL-7; "Ready for
    the client" is a mark on it. Client review and Approved are moved by PL-8, when the client exists.
24. **P13, erasure.** Agree that ads stay (they belong to the brand). Recommend: on creator erasure, scrub ad file names (they hold her
    name); on an editor's or reviewer's erasure, keep their comments as "Former member". **Needs Jordan:** keeping comment text written by an
    erased person, and the retention time of ads (with footage, row 113).
25. **Mail.** Recommend mail to the editor only for "job assigned" and "changes requested" (they may not live in the app); everything
    else and everything for the agency in the bell only (PL-6X.2 ruling 8).
26. **Phone width.** No 390 frames exist. Recommend editor pages usable at 390 (lists, upload, watching, ticking), drawing desktop only;
    the agency's new screens follow the agency app, which has no phone layout yet (rows 123, 130).
27. **Three chunks.** Recommend keeping three. If Pedram wants the role wall walked alone first, split PL-7.1 into 7.1a (role, wall,
    invitation, empty shell) and 7.1b (jobs).
28. **The design's own inconsistencies.** Frame 07 repeats frame 05's creator blocks with "Edited by Jess Taylor" and "1/3 complete" under
    "18 of 18 complete"; frame 05 puts Andrei Popescu, a Wolt creator in frame 01, in Bolt Food's batch. Recommend treating these as copy left in the frames, not
    requirements.
