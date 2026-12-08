# PL-7.1 — design differences (frames 01 and 02) and the browser pass

Date: 2026-12-08. Branch `pl`. Figma file `lYy90qzKk029vjoVCPExs2`: frame 01 "Editor – My jobs dashboard" (`209:6824`) and frame 02
"Job brief – Script & footage" (`209:7208`). Read: frame 01 with `get_design_context` in full (Stage 2); frame 02's code came back cut
off after the "Files for this job" rail (Stage 2), so for this comparison both frames were read again as pictures with
`get_screenshot` at 1600 and compared by eye. **Not measured:** sizes, spacing and colours were compared by eye, not by pixel.

The other screens of PL-7.1 have no frame (the wave's Editing tab is ruling R4; the brand kit, the invite and the admin removal dialog
follow the existing pages). They were checked in the browser only (below).

## Browser pass

Real servers on the walk stack (`/Users/pedram/pl71-walk`, database `pl71_walk`), Chromium through Playwright, widths 1600 and 390.
Every picture listed as "read" was opened and read; the ones listed as "not read" were not.

- **Read, editor (Edna):** My jobs, Open pool, the job page (Hana's job), Settings, an agency address ("This page is not
  available") at 1600 and 390; the menu opened by its button at 390.
- **Read, agency (Ada):** the wave's Editing tab at 1600 and 390; the brand page with the Editing kit card at 1600; the wave page with
  its "Editing" button at 1600.
- **Read, admin (Pat, platform admin):** agency A's members with the row menu, the Remove dialog with a reason, the result (row gone,
  "Member removed. They have been emailed."), agency B's only admin refused in the dialog, at 1600; the row menu, the dialog and the
  refusal at 390.
- **Read, after the removal:** Edna signing in again (1600).
- **Not read:** `ada-brand-390`, `ada-board-390`, `ada-invite-*` (the Team page sent Ada to the two-step set-up page, an existing
  rule for agency admins, so the invite dialog was not reached in the browser; it is covered by the Stage 2 component specs only),
  `admin-members-a-*` (taken before the menu pictures; the menu and dialog pictures show the same table).
- **Not shot:** the creator board card in In edits (ruling 3: no editor name on the card). Covered by the existing step-B Pest tests and
  `footageLogic.spec.ts`; not seen in a browser.
- No 5xx answer on any page above. The only page that scrolls sideways at 390 is an agency page (see "Found, not fixed").

### Fixed from the pass (each with a test, break-reverted)

| Found                                                                                         | Fix                                                                        | Test, break-revert                                                                                            |
| --------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| Editor at 390: the menu opened over the page on every load, covering My jobs and the job page | `EditorLayout` starts the menu closed on a phone, open on a wide screen    | `EditorLayout.spec.ts` "a phone: the menu starts closed…" (with a wide-screen control); BR: 1 failed          |
| Admin: the agency's Overview "Members" count left editors out (3 shown, 5 in the table)       | `AdminAgencyController::memberCountsFor` counts the editor role too        | `AdminAgencyManagementTest` "the member count includes an editor…" (pending invitation control); BR: 1 failed |
| Admin: the Members role filter had no Editor choice although the table lists editors          | `AgencyMembersCard` role filter gains Editor (the existing `roles` string) | `AgencyMembersCard.remove.spec.ts` "the role filter offers Editor…" (Staff control); BR: 1 failed             |
| The three walk editors were on `@pl32-walk.local`, not a reserved domain                      | `edna@` / `eli@pl71-walk.example.test`, `erik@pl71-walk-b.example.test`    | seen in the sign-in table and in Settings                                                                     |

`EditorLayout.vue` is pinned in `agency-frozen.spec.ts`; it is re-pinned on purpose with a dated comment. `AgencyLayout.vue` is not
touched (the agency walk baseline stays as it is).

### Found, not fixed (recorded)

- **Agency pages at 390:** the agency shell keeps its 280 px menu pinned at phone width, leaving the page about 110 px, so the wave's
  Editing tab (and every other agency page) is squeezed and scrolls sideways. This is `AgencyLayout` (frozen, not part of PL-7.1); the
  earlier walk's agency 390 picture is blank, so it neither proves nor disproves the same before. Tech-debt row.
- **Admin app at 390:** the same pinned menu in the admin shell. The admin app is a desktop tool; the removal dialog and the refusal
  read fully at 390. The dialog title is cut with "…" at 390 ("Remove Edna Editor from this …").
- **A removed editor who belongs to no agency** signs in to the plain agency shell with an empty dashboard (every figure a dash, no
  data, the agency calls refused). This is tech-debt 142 seen in the browser; what such a person should see is not ruled.

## Frame 01 — My jobs (`209:6824`) against the built page (`edna-jobs-1600`)

| Frame                                                                                 | Built                                                           | Why                                                                                     |
| ------------------------------------------------------------------------------------- | --------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| Menu: My jobs, Open pool, Monthly deliverables, Revisions, Files, Messages, Settings  | My jobs, Open pool (count), Settings                            | ruling Q1 (plan): Monthly deliverables, Revisions are later sprints; no Files, Messages |
| Greeting line: "6 jobs in progress · 2 ads flagged by the agent · 2 client revisions" | "Jobs in progress: 1"                                           | no agent and no client revisions in PL-7.1                                              |
| Four counters: Assigned, Ready to edit, Agent flags to review, Client revisions       | Assigned to me, Ready to edit, Changes requested, Due this week | agent and revisions are later; as planned                                               |
| Each counter has a small second line ("2 due this week", "Footage approved")          | number only                                                     | differs; small, left as is (the second lines name things PL-7.1 does not have yet)      |
| Table columns Job, Market, Deliverables ("3 ads · 9:16"), Stage, Due                  | Job, Market, Stage, Due (Deliverables column absent)            | differs; ads and format are on the job page ("What to deliver"); left for PL-7.2        |
| Brand tile: brand colour with the brand's short name                                  | brand colour with initials ("BF")                               | same component as the agency side; differs slightly                                     |
| "Stage" filter button with a funnel icon                                              | "STAGE" chip                                                    | differs in look only                                                                    |
| Open pool card: up to three jobs, Claim, "View all open jobs"                         | the same                                                        | same                                                                                    |
| Monthly deliverables card                                                             | absent                                                          | later sprint                                                                            |
| At 390: no frame                                                                      | counters two by two, table rows stack, the pool card below      | no frame to compare                                                                     |

## Frame 02 — the job page (`209:7208`) against the built page (`edna-job-1600`)

| Frame                                                                                                                       | Built                                                                                                           | Why                                                                        |
| --------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| Header buttons "Download footage" and "Upload final ads"                                                                    | "Give back" and "Download everything · 217 KB"                                                                  | upload of the finished ads is PL-7.2; Give back is ruled (Start/Give back) |
| Steps: Brief received "From Jess · 14 Oct", Footage approved "19 clips · Wave 7", Edit, Upload & agent check, Client review | Brief received, Footage approved "Clips: 3", Edit "Ads to deliver: 3", Upload, Review (no sub-lines on 1, 4, 5) | no agent and no client review yet; the "from whom" line is not shown       |
| "Deliverable spec" with "From the brief · Bolt Food Oct deliverables"                                                       | "What to deliver" with the same six fields and "Edits due"                                                      | wording differs; content the same                                          |
| "Editing notes from the strategist" panel                                                                                   | shown only when the job has notes (Hana's walk job has none)                                                    | same when there are notes (Stage 2 spec)                                   |
| Language: one "SK" chip with "Showing Slovak + English"                                                                     | SK / HU / EN buttons (the wave's markets plus English)                                                          | differs; more than one market can be chosen                                |
| Each block: Audio, Visual, On-screen rows                                                                                   | the rows the script has (the walk script has Audio only)                                                        | same component; the walk data is thinner                                   |
| Clip tiles with a coloured thumbnail and a duration badge                                                                   | dark tile with a play button, name, type and size, "Download"                                                   | no thumbnails or durations are stored; differs                             |
| Collapsed "Hook C · Line 2 · … 4 more sections" row                                                                         | every block shown in full                                                                                       | differs; small                                                             |
| Files rail: Approved footage, Music, Brand kit, Brief & script, each one row; "Open in Adobe"                               | creator's extra files, then the brand kit files one by one; no "Open in Adobe"                                  | ruled: one link per file at that moment; no Adobe link                     |
| "Includes a Premiere Pro project …"                                                                                         | "Files download one after another…"                                                                             | no project file is made (ruled)                                            |
| Creator card: photo, city, channel, "Filmed 23 Oct · iPhone 15 · 4K 30fps"                                                  | name and market                                                                                                 | the filming details are not stored                                         |
| Questions: the strategist's name and a "Message" button                                                                     | a questions thread on the job                                                                                   | ruled (questions stay on the job; no messages)                             |
| At 390: no frame                                                                                                            | header wraps (title, stage, Give back, Download everything), steps stack, the rail goes below the blocks        | no frame to compare                                                        |

Nothing in either table is a defect against a ruling. The noticeable ones that were not changed (counter second lines, the
Deliverables column, clip thumbnails) are left for Pedram's walk to decide.
