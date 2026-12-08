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

## Addendum 2026-12-08 — walk fix A3, the design pass (Pedram's ruling: purely visual)

The two tables above are the state Pedram walked. This section is the pass made after his walk.

**How the frames were read this time.**

- Frame 01 (`209:6824`): `get_design_context` in full, code and picture.
- Frame 02 (`209:7208`): `get_design_context` again; its code came back cut off after the "Files for this job" rows, without the
  picture. The rest was read with `get_metadata` on the frame and `get_design_context` on its last four parts:
  - `209:7686` (the rail's Download everything);
  - `209:7692` (the Premiere line);
  - `209:7694` (Creator);
  - `209:7706` (Questions).
    The whole frame is read, as code. The cut-off was reported to Figma (`send_feedback`).
- The `figma-design-to-code` guidance the tool asks for is not available in this session; not loaded.

**Compared** at 1600 on the walk stack as Eli (an editor):

- before: `before-a3-jobs-1600`, `before-a3-job-1600`, both read;
- after: `after-a3-jobs-1600`, `after-a3-job-1600`, and a pool job with four clips, `after-a3-pooljob-1600`; all three read.

Sizes and colours come from the frame code; the result was compared by eye, **not by pixel**.

**No change to behaviour, routes, requests or data.** Every change is in a template's classes and text order, or in styles. One
shared stylesheet, `apps/main/src/modules/editing/editing.css`, holds the frame's card, quiet button and label styles.

### What changed

| Frame (value from the code)                                                                                                               | Before                                                     | After                                                                                                                   |
| ----------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Cards: bg/surface #1b1b1d, 1px border/default #2e2e33, radius 12                                                                          | Vuetify outlined cards: a bright border in the text colour | the theme's `surface` and `border-color`, radius 12 (jobs table, pool card, every job card)                             |
| Script blocks and the step bar: bg/sidebar #151516                                                                                        | same as other cards                                        | `sidebar` background                                                                                                    |
| Secondary buttons ("Browse open pool", the header download): bg/sidebar, border/strong, 38px, radius 8                                    | outlined, bright border                                    | `sidebar` background, a quiet border, 38px                                                                              |
| Type: greeting and job title 26/32 medium; card titles 15/20 semibold; table title and script heading 18/24 semibold                      | Vuetify heading classes (about 24 and 16–20)               | the frame's sizes                                                                                                       |
| Table head: 40px band bg/topbar, labels 11px semibold, 0.6px tracking, tertiary                                                           | light band, labels in full white                           | `topbar` band, tertiary labels                                                                                          |
| Job row: name 14 medium, due 13/19, "Assigned by…" line tertiary; market chip on bg/sidebar with border/strong                            | heavier name, secondary line                               | as the frame                                                                                                            |
| Breadcrumb: 12px secondary, chevrons 12, ends with the job in 12 medium primary                                                           | underlined first link, no job at the end                   | as the frame (the job's own name added as the last crumb; it is not a link)                                             |
| Step bar: 6px inside; a step 10/16 padding, 24px dot; done dot accent/primary; current step bg/topbar, border primary, warning sub-line   | faded unfinished steps, success-green dots, 22px dots      | as the frame; later steps keep full-strength titles with a tertiary dot                                                 |
| Spec labels 11px tertiary capitals, values 13/19                                                                                          | Vuetify overline in white, values 14                       | as the frame                                                                                                            |
| Notes panel: warning 40% border on a 6% warning wash, title in warning                                                                    | 50% border, title in white                                 | as the frame                                                                                                            |
| Script block: head 16/20, body 14/20/18, rows with a 96px label column (14px icon, 12px secondary label), text 13/19, Visual in secondary | 110px column, 14px text, faded labels                      | as the frame                                                                                                            |
| "Ad n" chip: accent/primary-subtle with primary text                                                                                      | primary at 16%                                             | `primary-container` with `primary-text`                                                                                 |
| Clip tile 104 × 150, a 30px dark play disc with a 14px icon, name 12, detail 12 tertiary                                                  | 112 wide at 9:16 (about 200 tall), a 40px play icon        | 104 × 150 with the disc: the hook cards' **large empty band** is gone; a card with clips is about 260 tall (frame: 274) |
| Files rows: a 30px tile (bg raised, radius 8) with a 16px icon for the kind, name 13 medium, detail 12 secondary, a line above each row   | text only, line below                                      | as the frame; icons by kind (music, logo or photo, font, end card or video, other)                                      |
| Rail 360 wide; 20 between cards                                                                                                           | 336; 16                                                    | 360; 20                                                                                                                 |

### What the frames show and we do not have (each listed once; stays out)

- **Thumbnails and clip length.** The tile is a plain surface with the play disc; no picture or duration is stored.
- **Creator photo and filming details.** The coloured photo tile, the city and channel, "Filmed … iPhone 15 · 4K 30fps".
- **Deliverables column.** "3 ads · 9:16" on My jobs (ads arrive in PL-7.2).
- **Adobe.** "Open in Adobe" and the Premiere Pro project line.
- **PDF.** The "Brief & script · PDF" file row.

### Still different, not in that list (each small)

- **Counters.** No second line ("2 due this week"). The shared `AgencyKpiCard` is used unchanged (it already has the quiet border).
  Its number is the card's own size, a little smaller than the frame's 28.
- **Stage filter.** Shown as the shared `AgencyFilterPill` chip ("STAGE"), not a button with a funnel icon. The chip is shared with
  the agency pages and was not changed.
- **Pool count.** "Open: 2", not "2 open". The string is a translated sentence; wording was not in scope.
- **Language choice.** SK / HU / EN buttons, not one chip with "Showing Slovak + English" (ruled in Stage 2).
- **Collapsed sections.** Every block is shown in full; there is no collapsed "4 more sections" row.
- **Download buttons.** These are A5's subject; see the review.

At 390 there is no frame; the pictures for 390 are taken in Part B and listed in the review.

## Addendum 2026-12-08 — walk fix A5, the downloads

Pedram's ruling, not the frame, decides here. Frame 02 has a header "Download footage" and a rail "Download everything"
(`209:7686`). The page now has only one, top right, as ruled:

- **Top right:** "Download everything · size", with the hint under it: "Files download one after another. Your browser may ask
  once to allow several downloads."
- **The files card:** no "Download everything" and no hint. Each extra and each kit file keeps its own download.
- **A hook or line:**
  - with one file, only that file's Download (on its tile);
  - with 2 or more files, "Download clips: n".
- **During a download,** the progress line no longer repeats the hint, which now sits under the button.

## Addendum 2026-12-08 — the browser pass at 390 (Part B of the walk fixes)

No frame exists for the agency's Editing tab or for phone width (ruling R4). What was seen at 390 px on the walk stack:

- **The wave's Editing tab:**
  - the jobs table pushed the whole page sideways; it now scrolls inside its card (commit `5fae536f`);
  - the editing settings read in rows, two numbers to a row, the texts full width (A6).
- **The agency shell keeps its menu pinned beside the page at 390,** so every agency page is squeezed. That is the shell, not
  this work, and it is unchanged: tech-debt 143. With the menu closed, the tab reads as above.
- **The editor's job page at 390** (`pb-edna-jobq-390`, read): one column; one "Download everything" with its hint at the top;
  the questions panel open at the end with its box and counter. The top bar shows part-way down that picture: a full-page capture
  of a bar that stays at the top, not checked further by hand.
- Pictures taken and not read are listed in `pl-7-1-review.md`, Part B.
