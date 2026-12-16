# Picture user guide for the Production Line: PLAN

**Date:** 2026-12-15. **Branch:** `pl`, tip `1c69a127` (equal to `origin/pl`). **Status:** plan ruled; pilot done; the form ruled;
batch A (stages 00 to 04) in progress. Nothing is pushed.

**PROD-DATA RISK: NONE.** This work adds test tooling (a Playwright script under `apps/main/tools/user-guide/`), one walk seeder and
its command and Pest test (local and testing environments only, refusing `catalyst` and `catalyst_demo`), and Markdown and PNG files
under `docs/user-guide/`. No app code, no screen, no string, no migration, no data command. The only database it writes is a
throwaway one it creates itself (`guide_e2e`, in a throwaway container of its own, see R2), where the seeder switches the PL flags on.
Nothing reaches staging or production; a walk seeder refuses any environment but `local` and `testing`.

## Rulings (Pedram, through the reviewer, 2026-12-15)

- **R1.** The guide refuses to run while the walk is up, and never touches `pl8_walk`, its password or its key files.
- **R2.** A throwaway container of the guide's own if the walk's database user cannot create a database; its name does not start with
  `catalyst-`, it has a port of its own, and the command stops and removes it at the end of every run, a failed one too. One run, in
  the foreground. **As built:** the guide never uses the walk's containers at all (so the question of the walk user's rights does not
  arise): its own PostgreSQL, mail catcher and object store, `ug-pg17`, `ug-mail`, `ug-minio`, on ports of their own, removed at the
  end of every run.
- **R3.** The agency is named "Catalyst" in the guide's own database only (a display name; the rule on the databases `catalyst` and
  `catalyst_demo` and the `catalyst-*` containers is unchanged; nothing is copied from them; every person, brand and wave is invented).
- **R4.** "Mira Novak" is the creator. No photo of a real person anywhere: initials or a drawn placeholder for every person. Oatvane and
  "Oatvane Spring" are the client brand and wave; the "@" check also fails on "Bolt Food" and "Glovo".
- **R5.** The PL-8 seeder's client-batch helpers are copied into the guide seeder; no existing seeder or test changes; the header says
  where each copied part came from.
- **R6.** Member removal in 08, client files and requests in 01, the calendar entry in 07: yes. **Deliverables in BOTH 08 and 09:** in
  08 to see the editor's ads and open the review player (ads, play, download, the "ready for the client" line), in 09 for "Send to
  client" and the client batches. Two pictures, two states of the example.
- **R7.** Before a screen's numbered list is written, its component and its tests are read. The counts below are estimates until then.
- **R9.** Pilot: four screens (agency script editor, creator brief page, editor job page, client ad review player) and stage 07's README.

## Rulings on the form (Pedram, through the reviewer, after reading the pilot, 2026-12-15)

Applied to the four pilot screens first, then to the rest, in three batches (A: stages 01 to 04 and the four frame pictures; B: 05 to
07; C: 08 to 10), each ending with its own stop for Pedram's word.

- **F1. The markers' colour.** As built: lime `#A1FF00` for the frame and the badge, with a black number and a thin black edge
  (`apps/main/tools/user-guide/colours.mjs`). Pedram's proposal of white could not be used: the product draws white itself. The run
  reads every colour of the design tokens, the apps' theme files and the drawing tools (102 colours), and is red if any is within 15
  (CIEDE2000) of the marker; the nearest is `#34C77B`, at 22.5.
- **F2. Height.** No picture taller than 1500 at 1600 wide, or 1000 at 390 wide; a longer page is cut along its own sections into parts
  `<nn>a`, `<nn>b`, … in one `.md`, the numbers continuing. A repeated pattern is shown twice (the first and one more) and the rest is
  left out of the picture with a note of the guide where it was. (07-05 shows one hook and one line, as this ruling's own example for
  it says.)
- **F3. Every control** has a number or a line under "Also on this screen"; the run is red if a visible control is neither, in the
  screen's own section or anywhere else a picture shows it (2026-12-16; under an open dialog's dim only the dialog counts). The frame
  around every page is explained once per reader, in stage 00, and not numbered again.
- **F4. The order of the numbers:** top to bottom, then left to right, as the eye reads. A frame picture is read one bar at a time (the
  top bar, the person's menu open under it, then the side or bottom menu). The order of the work is "The usual order" in each `.md`.
- **F5. "Who"** is said once, under "Who uses it"; a number's line says it only where it differs.
- **F6.** "Catalyst Catalyst" in the corner stays (the logo, then the agency's name).
- **F7. What a control does next** is read from the code. Every control that opens a dialog, a drawer or a menu is opened once in the
  run and closed again (red if it no longer opens); destructive ones are opened to their confirm box and cancelled.
- **F8.** Three batches, as above. **F9.** Everything else unchanged.

## Rulings of 2026-12-16 (the reviewer, after reading stages 00 to 02; and Pedram)

Agreed by the reviewer: the frame pictures' page darkened to 92%; Lena Varga as a second invented creator; 02-04 showing only the
campaign type and the end of the form. Folded into batch A:

- **G1. The board** shows all nine columns. As built: the board's sideways scroll is opened out for the picture (`openOut`), so the page
  keeps its normal width and its title row; picture a is the screen as the reader has it (Applied to Filming), picture b the columns
  from Submitted / in review to Dropped, with the page's title row above it. The `.md` says that on a normal screen the board scrolls
  sideways. The same for every later picture of the board.
- **G2. No empty pictures.** Every picture is cut just below the last thing it shows (a card's bottom edge close below included), and
  again below the last badge once they are drawn. The run is red if a picture's last 64px show nothing. **The title row:** the first
  picture of a screen (and a part marked `head`) shows the page's title row: the page heading with its Back button and actions, and
  its tabs (`titleRow`; without it, the row of the page's first heading). Where the picture does not hold it, the script puts the
  title row's strip above the picture, from the same page, with a dashed line in the guide's colour between; its controls are not
  numbered there but each has a line under "Also" (`stages/titles.mjs`). The run is red if a first picture shows no title row. A
  picture lower on a page starts where the page's content starts (no stub of the side menu), and no picture's edge cuts a word: an
  edge moves to leave a word out (to the section's own edge at most), or else out to take it in whole.
- **G3. A field's frame takes in the field only.** A frame side may run 3px outside the field's own box, its line broken round the
  field's floating label (as the field's own outline is), so a dialog's title right above a field stays outside. The run is red if a
  frame takes in a word that is not its control's.
- **G4 (Pedram). Up to three stage helpers at once, one guide run at a time.** make.sh takes a lock (`lock.zsh`); a second run waits
  for the first, it does not start beside it and does not fail; a helper's test runs take the same lock (`lock.sh`). `make.sh --stage
NN` runs one stage's screens; `make.sh --busy` says whether a run holds the lock. A run uses a copy of the guide's scripts taken at
  its start, so a stage file being written meanwhile does not change it; a run that takes no picture fails. The memory pressure and
  the run's time are printed (back to fewer helpers when it is yellow or red, or a run takes twice its usual time). Two helpers never
  edit one file at once: their parts of the seeder are merged by the implementing agent.
- **G5 (Pedram). The Audit, Erasure and Tenancy folders are not run locally** before a push of the user guide (it changes no app
  code); CI runs them. The guide seeder's own test runs on SQLite and PostgreSQL, and the guide's full run.

Each red check of G1 to G3 was broken on purpose once, on a copy of the script (`UG_TOOLS`), and seen red (2026-12-16).

**How the one example moves in time (as built).** The seeder is run in steps: `walk:seed-guide --until=<step>` (onboarding, wave,
strategy, shared, scripts, decisions, handoff, brief, footage, job, batch) builds the example up to what that stage's pictures need,
the script takes that stage's pictures, then the next step moves the same wave on. So Mira's one script is in the editor at stage 05,
with the client at 06, at the brief at 07, with Edna at 08 and with Vera at 09: the same job, photographed as it goes. From batch B,
the steps of stages 05 to 07 each live in a file of their own (`database/seeders/Guide/GuideStage05.php` to `07`, used by
GuideWalkSeeder), so that three helpers never edit one file (G4); the former step "brief" was split into "decisions" (shared, Mira's
script sent, nothing decided), "handoff" (Vera approves, the brief's dates set) and "brief" (sent), and the first lines of "job" into
"footage" (read, filmed, submitted), the lines moved unchanged. Lena Varga joins the wave in stage 05, is put forward in 06 and is
the creator not selected in 07; Mira stays the one who films.

## Rulings of 2026-12-16, after batch A (the reviewer, after reading batch A on the branch)

Accepted by the reviewer: the five departures of batch A (07-05 keeps one hook and one line; 04-02 is the "Who opened it" view;
04-01's Notify client under "Also"; 03-12 most fields under "Also"; 03-14 Reply, Edit and Delete as one number). Built first and
applied to the pictures already made:

- **H1. Badges in a list.** Rows of one kind (switches, menu lines, table rows, cards) have every badge on the same side of its row,
  at the row's own height. As built: numbered controls in one picture with the same left edge and width (3px either way), one under
  another, are a list; a list's badges are placed first, all on the left, or all on the right, or all inside at the right end, or
  all inside at the left end (inside a field, at its typing box's height), each slid at most within its own row. The run is red when
  no side holds them all, and, measured on the page as drawn, when a list's badges are not on one side with each one's middle inside
  its row. A badge placed above or below a control with another numbered control within 40px counts as unclear: a spot inside the
  control's own outline wins where there is room. A control under an open dialog's dim (it cannot be used then) no longer blocks a
  badge; its words still do. **The implementing agent's reading, for the reviewer:** rows SIDE BY SIDE that touch (4px apart at most:
  the portal's tabs, the phone's bottom bar, Reply / Edit / Delete) are treated the same way: their badges all above or all below,
  each over its own item; where no one side holds them (09-09's tabs Comments / Script / Details), each badge is placed alone and the
  run checks only that none stands at the border between two items (over or under its own item, 13px in from its edges, or beside the
  row's outer end). Buttons further apart (Cancel and Save) keep a badge at each end. Still marked unclear and left as they are:
  05-06 numbers 22 and 23 (the angle field and "Use the persona's angle" under it, each badge beside its own control).
- **H2. Empty sides.** A picture whose sides show nothing for a third or more of its width is cut to the content's column, with 40px
  to spare each side (a box as wide as the picture, the page's own background, is not content); the title strip above it is cut to
  the same width, from the title's own start, its other end left out at a gap (never through a word). The `.md` says so. Cut in batch
  A: 01-01, 01-03, 01-04, 01-05, 01-17, 02-01, 02-04b, 05-06b. The run is red when a picture's sides are still a third empty (measured
  on the page's own content, not the guide's badges) and when a title strip is wider than its picture.

**The support address (as built, 2026-12-16).** The run gives the apps and the API the guide's own support address,
support@guide.example.test (`VITE_SUPPORT_EMAIL`, `SUPPORT_EMAIL`: the setting each environment has), so a page that shows it (the chat
card's "Report a problem") passes the check on addresses; the text says the app shows the installation's own support address there.

Each red check of H1 and H2 was broken on purpose once, on a copy of the script (`UG_TOOLS`), and seen red, naming the screen and the
numbers (2026-12-16): placing off (04-01 list, 00-02 bar, 09-09 rows), cut off (01-01, 02-01), strip not narrowed (01-01).

---

## 1. Where the example lives (a finding that shapes the plan)

**The walk's full flow runs on "Bolt Food" (and "Glovo" for a second brand). Both are real companies.** Prompt §5h asks for invented
data only, so no picture may show them. The walk seed already has one invented brand, **Oatvane** (`Pl91WalkSeeder`, "everything about
Oatvane is invented"), with an answered questionnaire, a client person and twelve waves, but those waves stop at the brief (Oat 12):
no footage, no editing, no client batch on Oatvane.

So the example is **Oatvane**, and one new walk seeder carries **one Oatvane wave from the first step to the approved ad** (§5).

## 2. The example: one job all the way through

| Part         | Name in the pictures                                                      | Given by the seed today?     |
| ------------ | ------------------------------------------------------------------------- | ---------------------------- |
| Agency       | the walk agency (today "PL-3.2 Walk Agency A": see question Q3)           | yes (`Pl32WalkSeeder`)       |
| Agency admin | Ada Admin (admin@pl32-walk.local)                                         | yes                          |
| Staff        | Sam Staff (staff@pl32-walk.local), for the "staff see no amount" states   | yes                          |
| Brand        | Oatvane                                                                   | yes (`Pl91WalkSeeder`)       |
| Client       | Vera Client (vera@client.example.test)                                    | yes                          |
| Wave         | **"Oatvane Spring"**                                                      | **no: new**                  |
| Market       | Slovakia (Slovak and Hungarian), as every Oatvane wave                    | the pattern yes, the wave no |
| Campaign     | "Oatvane Spring campaign", for a wave                                     | **no: new**                  |
| Creator      | one invented creator, e.g. "Mira Novak" (see Q4)                          | **no: new**                  |
| Script       | one script with two hooks and three lines, from one concept               | **no: new**                  |
| Editor       | Edna Editor (edna@pl71-walk.example.test)                                 | yes (`Pl71WalkSeeder`)       |
| Admin        | Pat Platform (platform@pl32-walk.local), admin app, two-step sign-in      | yes                          |
| Second wave  | **"Oatvane Spring · second look"**, same brand, for states (§2 of prompt) | **no: new**                  |

The second wave holds what the main wave cannot be at the same moment: an empty step, a warning, a refusal, a second round, a client
draft not sent yet, a retired ad. Each description that uses it says so in one line.

## 3. How it will work (short)

- **One command:** `apps/main/tools/user-guide/make.sh`. It refuses unless `~/pl8-walk/which-ai.sh` prints `fake`; refuses if the walk's
  ports (8000, 5173, 5174, 5175) are busy (it never stops Pedram's walk: he stops it with `./stop.sh` first, see Q1); prints the database
  name; creates `guide_e2e`, migrates it, runs `walk:seed-guide` with a password it generates into a private file (never printed);
  starts the API, the two workers and the three apps for `guide_e2e` with `DB_*` set per process only; runs the shooting script in the
  foreground; stops what it started by recorded pid; drops `guide_e2e`.
- **The shooting script** (`apps/main/tools/user-guide/shoot.mjs`, Playwright from `apps/main`): one list per screen (file, stage,
  reader, who signs in, address, the steps to reach the state, and the numbered controls). For each control: number, selector, the exact
  label (read from the English locale file, not typed by hand), what it does, what happens next, who may use it.
  - The frames and badges are drawn in an overlay the script adds to the page before the picture (test tooling only; no app file
    changes). As built, after the reviewer's two rules on badges (2026-12-15) and G3: each numbered control gets a frame first, 3px
    out; each side is placed on its own, moved in or out so that no frame line runs across words; a field's side may run 3px outside
    the field's own box with its line broken round the floating label; a frame never takes in a word outside its control. Then each badge takes a place by these hard rules: it covers no text of the page (text nodes and the text in fields,
    including text beside a dialog under its see-through dim; text under something opaque, such as a dialog's card, an open menu, a
    fixed bar, or text clipped away, does not count, and a line that runs on under a card counts for the stretch that shows); it
    lies wholly inside its picture and shows in no other picture (parts may share a strip at their edge); no frame line crosses it;
    it covers no other control; it overlaps no other badge. In the frame pictures of stage 00 the page under the frame is darkened
    (92%) so that its words no longer read; they count as covered there. The places tried: beside the frame on each side, then slid along that side,
    then inside the control's outline in a corner or at an end with no text. Among the places left it prefers one not nearer to
    another numbered control than to its own, then one covering no icon. **The run is red if a badge has no such place.** After
    drawing, the script measures the drawn page again on its own and is red, naming the screen and the number, if a badge covers
    words, is cut by the picture's edge or by a frame, shows in another picture, or if a frame runs across words or takes in a word
    not its control's. Each of these checks was broken on purpose once and seen red (2026-12-15; again on the final code,
    2026-12-16). The pictures are cut to their content and keep the page's title row (G2); the board is laid out at full width (G1).
  - **The picture and the text come from the same list.** At shoot time the script also reads each control's visible text and fails if
    it differs from the label in the list.
  - Widths: agency, editor, admin and portal at 1600; creator at 390 (the web app; the text says "the app shows the same screen").
    Every app's default theme is dark (`apps/*/src/plugins/vuetify.ts`, `useThemePreference.ts`: "SPA_DEFAULT = 'dark'"), so every
    reader gets dark.
  - **Coverage check** (fails the run, naming what is missing): the PL routes are the route names on `pl` that are not on `main`
    (router files of main, creator, portal and admin); the PL dialogs, drawers, sheets and tabs are the Vue files on `pl` whose count of
    `<v-dialog`, `<v-navigation-drawer`, `<v-bottom-sheet`, `<v-tabs`, `VDialog`, `VBottomSheet` is higher than on `main` (this catches
    `<component :is="VDialog">`, which a plain tag search misses), plus the hand list of changed screens in prompt §2. Each must be in
    the screen list or in the exclusion list with one line of reason.
  - **Invented-data check** (fails the run): every visible text is scanned for an "@" that is not a `.local` or `example` address, and
    for the real names in the walk seeds ("Bolt", "Glovo").
  - A screen that does not open fails the run and is named.
- **Output** as prompt §5c. The `.md` of a screen and each stage's `README.md` are written by the script from the list; the
  hand-written parts (what the screen is for, the states not shown, before you start, what happens next) sit in the list beside the
  controls, so they are versioned with it.

## 4. The screens, per stage

Counts of numbered controls are **estimates** from the components (`data-test` and `data-testid` counts, read by search, not by
opening every file). Each count is fixed when its screen is built. "Seed" says whether today's seed gives the state (**new** means the
guide seeder adds it). File names follow `<nn>-<reader>-<screen>`. A dialog is its own picture with the page dimmed behind it.

### 00 Around every screen (ruling F3)

| #   | File                  | Reader        | What                                                                                        |
| --- | --------------------- | ------------- | ------------------------------------------------------------------------------------------- |
| 01  | `00-01-agency-frame`  | agency        | the side menu, the top bar, the bell and the person's menu (open)                           |
| 02  | `00-02-creator-frame` | creator (390) | the top bar, the person's menu (open) and the bottom menu                                   |
| 03  | `00-03-editor-frame`  | editor        | the side menu, the top bar, the bell and the person's menu (open)                           |
| 04  | `00-04-client-frame`  | client        | the portal's header: tabs, language, Sign out (the portal has no bell and no person's menu) |

The page's own content is dimmed in these four pictures, with a note of the guide.

### 01 Client people and the onboarding questionnaire

| #   | Screen (file)                          | Address                                | Signs in | Seed | ~Controls |
| --- | -------------------------------------- | -------------------------------------- | -------- | ---- | --------- |
| 01  | agency-brand-client-access             | `/brands/:brand` (Client access)       | Ada      | yes  | 6         |
| 02  | agency-invite-client-person (dialog)   | same, "Invite"                         | Ada      | yes  | 4         |
| 03  | agency-send-questionnaire              | `/brands/:brand` (Questionnaire panel) | Ada      | new  | 3         |
| 04  | client-sign-in                         | portal `/b/:key`                       | none     | yes  | 2         |
| 05  | client-code                            | portal `/b/:key/code`                  | Vera     | yes  | 3         |
| 06  | client-home                            | portal `/b/:key/home`                  | Vera     | new  | 5         |
| 07  | client-questionnaire-section           | portal `/b/:key/questionnaire/:s`      | Vera     | new  | 7         |
| 08  | client-questionnaire-comment           | same, a question's comments            | Vera     | new  | 3         |
| 09  | client-questionnaire-check-answers     | same, "Check your answers"             | Vera     | new  | 4         |
| 10  | client-questionnaire-conflict (dialog) | same, two editors at once              | Vera     | new  | 2         |
| 11  | agency-questionnaire-answers           | `/brands/:brand/questionnaire`         | Ada      | yes  | 5         |
| 12  | client-team                            | portal `/b/:key/team`                  | Vera     | yes  | 3         |
| 13  | client-files                           | portal `/b/:key/files`                 | Vera     | new  | 5         |
| 14  | agency-client-files-and-requests       | `/brands/:brand` (Client files)        | Ada      | new  | 6         |
| 15  | agency-file-request (dialog)           | same, "Ask for a file"                 | Ada      | yes  | 3         |
| 16  | agency-file-upload (dialog)            | same, upload                           | Ada      | yes  | 3         |
| 17  | client-unavailable                     | portal, an address that does not exist | none     | yes  | 0         |

### 02 The wave and its campaign

| #   | Screen                                   | Address                        | Signs in | Seed | ~Controls |
| --- | ---------------------------------------- | ------------------------------ | -------- | ---- | --------- |
| 01  | agency-brand-waves (changed part)        | `/brands/:brand` (Waves panel) | Ada      | yes  | 3         |
| 02  | agency-new-wave (dialog)                 | same, "New wave"               | Ada      | yes  | 6         |
| 03  | agency-new-wave-markets (dialog, part 2) | same, the markets builder      | Ada      | yes  | 5         |
| 04  | agency-new-campaign-type (changed part)  | `/campaigns/new`               | Ada      | yes  | 3         |
| 05  | agency-campaign-wave-card (changed part) | `/campaigns/:c`                | Ada      | new  | 2         |
| 06  | agency-wave-page                         | `/brands/:brand/waves/:wave`   | Ada      | new  | 7         |
| 07  | agency-wave-tracker-step (dialog)        | same, a tracker row            | Ada      | new  | 4         |
| 08  | agency-wave-tracker-override (dialog)    | same, the warned manual change | Ada      | new  | 2         |
| 09  | agency-board (changed part)              | `/campaigns/:c` (Board)        | Ada      | new  | 4         |

### 03 Strategy

| #   | Screen                                          | Address                        | Signs in | Seed | ~Controls |
| --- | ----------------------------------------------- | ------------------------------ | -------- | ---- | --------- |
| 01  | agency-usps                                     | `…/strategy/usps`              | Ada      | new  | 7         |
| 02  | agency-usp (dialog)                             | same, "Add USP"                | Ada      | new  | 4         |
| 03  | agency-usp-delete (dialog)                      | same                           | Ada      | new  | 2         |
| 04  | agency-audience-title (dialog)                  | same                           | Ada      | new  | 2         |
| 05  | agency-personas                                 | `…/strategy/personas`          | Ada      | new  | 6         |
| 06  | agency-persona (dialog)                         | same                           | Ada      | new  | 6         |
| 07  | agency-persona-copy (dialog)                    | same, copy from another market | Ada      | new  | 3         |
| 08  | agency-matrix                                   | `…/strategy/matrix`            | Ada      | new  | 5         |
| 09  | agency-matrix-cell (sheet)                      | same, a cell                   | Ada      | new  | 4         |
| 10  | agency-matrix-use-line (dialog)                 | same                           | Ada      | new  | 2         |
| 11  | agency-concepts                                 | `…/strategy/concepts`          | Ada      | new  | 6         |
| 12  | agency-concept (dialog)                         | same                           | Ada      | new  | 7         |
| 13  | agency-concept-references (link dialog, viewer) | same                           | Ada      | new  | 3         |
| 14  | agency-strategy-notes (sheet)                   | any step, "Notes"              | Ada      | new  | 3         |
| 15  | agency-mark-complete (bar and dialog)           | any step                       | Ada      | new  | 2         |

### 04 The client approves the strategy

| #   | Screen                            | Address                               | Signs in | Seed | ~Controls |
| --- | --------------------------------- | ------------------------------------- | -------- | ---- | --------- |
| 01  | agency-share-with-client          | a step, the share panel               | Ada      | new  | 4         |
| 02  | agency-share-confirm (dialog)     | same                                  | Ada      | new  | 2         |
| 03  | agency-notify-client (dialog)     | same                                  | Ada      | new  | 3         |
| 04  | agency-preview-as-client          | `…/strategy/preview`                  | Ada      | new  | 3         |
| 05  | client-home-wave-task             | portal home, "Approve n items"        | Vera     | new  | 2         |
| 06  | client-wave-usps                  | portal `/b/:key/w/:wave?section=usps` | Vera     | new  | 4         |
| 07  | client-wave-personas              | same, personas                        | Vera     | new  | 4         |
| 08  | client-wave-matrix                | same, matrix                          | Vera     | new  | 4         |
| 09  | client-wave-concepts              | same, concepts                        | Vera     | new  | 4         |
| 10  | client-wave-comment               | same, a comment and its reply         | Vera     | new  | 3         |
| 11  | agency-client-answer-and-comments | a step, the client strip              | Ada      | new  | 3         |
| 12  | agency-record-on-behalf (dialog)  | same                                  | Ada      | new  | 4         |
| 13  | agency-concept-decision (dialog)  | concepts, record a concept's approval | Ada      | new  | 4         |

### 05 Creators and scripts

| #   | Screen                                                          | Address                                    | Signs in | Seed | ~Controls |
| --- | --------------------------------------------------------------- | ------------------------------------------ | -------- | ---- | --------- |
| 01  | creator-candidate-invitation (changed part)                     | `/creator/jobs/:c`, `/creator/assignments` | creator  | new  | 3         |
| 02  | ~~agency-messages-held-back (changed part)~~ stopped, see below | `/messages/c/:c/:a`                        | Ada      | new  | 2         |
| 03  | agency-creators                                                 | `…/strategy/creators`                      | Ada      | new  | 6         |
| 04  | agency-creator-picker (dialog)                                  | same, "Add creators"                       | Ada      | new  | 4         |
| 05  | agency-creator-history (dialog)                                 | same                                       | Ada      | new  | 1         |
| 06  | **agency-script-editor (PILOT)**                                | `…/strategy/scripts`                       | Ada      | new  | built: 13 |
| 07  | agency-script-editor-lines                                      | same, lines, B-roll, pictures              | Ada      | new  | 10        |
| 08  | agency-script-languages (dialog and side by side)               | same                                       | Ada      | new  | 4         |
| 09  | agency-archived-scripts (dialog)                                | same                                       | Ada      | new  | 2         |
| 10  | agency-send-new-version (dialog)                                | same                                       | Ada      | new  | 2         |
| 11  | agency-script-versions (dialog)                                 | same                                       | Ada      | new  | 2         |
| 12  | agency-scripts-leave (dialog)                                   | same, unsaved change                       | Ada      | new  | 2         |

**05-02 stopped (2026-12-16, the stage 05 helper; for Pedram's ruling).** The held-back marker, the line "This creator has not been told
they were accepted." and the shut message box show only for a creator who applied to the campaign and whom the agency accepted
without telling them. Mira and Lena were invited (Lena's marker is the visible one), so the state does not exist in the example. The
other way is a third invented creator who applies and is accepted but not told. **As built in stage 05:** Lena joins Slovakia after
Mira (persona 2) and has no live script: the first script Ada started for her is archived in the seeder's step (05-09), so that every
later picture, in a whole run or in one stage's run, shows "Archived scripts (1)". 05-01 and 05-04 are shot at the step "shared"
(before anyone is in the wave), 05-05, 05-10 and 05-11 at "handoff" (they need the client's decision and an approved version 1).

### 06 The client approves creators and scripts

| #   | Screen                                     | Address               | Signs in | Seed | ~Controls |
| --- | ------------------------------------------ | --------------------- | -------- | ---- | --------- |
| 01  | client-wave-creators                       | portal wave, creators | Vera     | new  | 4         |
| 02  | client-wave-scripts                        | portal wave, scripts  | Vera     | new  | 5         |
| 03  | agency-creator-decision (dialog)           | creators step         | Ada      | new  | 4         |
| 04  | agency-script-decision (dialog and banner) | scripts step          | Ada      | new  | 4         |

**As built (2026-12-16, the stage 06 helper).** The step "decisions" shares Creators and Scripts for Slovakia, puts forward every
creator of the market (Mira, then Lena) and sends Mira's script as version 1; nobody answers for the client, so stage 07's step
"handoff" is where Vera approves. **Departure, for Pedram's ruling:** 06-04 pictures the dialog only. The banner above the script
shows once a script has an answer, which no step of stage 06 holds (and the open dialog would cover it); its words are under Save's
"Next" and under "Not shown". The other way is a second picture of the banner at the step "handoff".

### 07 The brief and the footage

| #   | Screen                                                 | Address                         | Signs in | Seed | ~Controls |
| --- | ------------------------------------------------------ | ------------------------------- | -------- | ---- | --------- |
| 01  | agency-settings-brief-dates (changed part)             | `/settings`                     | Ada      | yes  | 3         |
| 02  | agency-handoff-dates-and-notes                         | creators step, hand-off panel   | Ada      | new  | 5         |
| 03  | agency-send-brief (dialog)                             | same, "Send brief"              | Ada      | new  | 3         |
| 04  | agency-not-selected (dialog, one and several)          | same                            | Ada      | new  | 3         |
| 05  | **creator-brief (PILOT)**                              | `/creator/assignments/:a/brief` | creator  | new  | built: 5  |
| 06  | creator-brief-decline (dialog)                         | same, "Decline"                 | creator  | new  | 3         |
| 07  | creator-calendar-entry (changed part)                  | `/creator/availability`         | creator  | new  | 1         |
| 08  | creator-footage-upload                                 | brief page, footage section     | creator  | new  | 6         |
| 09  | ~~creator-footage-submit (dialog)~~ stopped, see below | same                            | creator  | new  | 2         |
| 10  | creator-not-selected                                   | `/creator/assignments/:a`       | creator  | new  | 0         |
| 11  | agency-footage-review (dialog)                         | creators step or board card     | Ada      | new  | 6         |
| 12  | agency-board-card-handoff (drawer, changed part)       | `/campaigns/:c` board, a card   | Ada      | new  | 3         |

**07-09 stopped (2026-12-16, the stage 07 helper; for Pedram's ruling).** Submit footage opens its box ("Some B-roll shots are empty")
only when a script's B-roll shot has no clip (`CreatorFootageSection.vue` `submit()`, `footageLogic.ts` `needsBrollWarning`). Mira's
script has no B-roll shot, so Submit sends at once and there is no box to picture; 07-08 describes the box under "Not shown". The
other way, one B-roll shot on Mira's script in stage 05, would change the pictures of 05-06 and 07-05 the reviewer has accepted.
**07-08 as built:** shot at the step "brief" after the pilot 07-05; its preparation presses "I have read it" in the page, so the
upload buttons are open (no step holds that state: "brief" is before the confirmation, "footage" after the submission).
**07-12 and G1 (2026-12-16, found in the reading of batch B; for the reviewer's ruling).** 07-12 pictures the card's drawer; the board
is only the darkened page behind it, with four of its nine columns. G1 (the board in two parts with all nine columns) is not applied
there: opened out, the board would put the drawer in picture a and five empty darkened columns in picture b. The other way is to
add the two board pictures to 07-12 as well. **07-02b as built:** only the "Brief" block of Mira's card (Tell them they were not
selected, "Ready to send", Send brief); the card's name is not in the picture, the text names her. The whole card would bring about
seven more controls to list under "Also".

### 08 Editing

| #   | Screen                                  | Address                                     | Signs in        | Seed | ~Controls |
| --- | --------------------------------------- | ------------------------------------------- | --------------- | ---- | --------- |
| 01  | agency-invite-editor (changed part)     | `/agency-users`, "Invite"                   | Ada             | yes  | 3         |
| 02  | editor-accept-invitation (changed part) | `/accept-invitation`                        | none            | new  | 2         |
| 03  | agency-brand-editing-kit (dialog)       | `/brands/:brand`                            | Ada             | new  | 3         |
| 04  | agency-editing-tab                      | `…/waves/:wave/editing`                     | Ada             | new  | 8         |
| 05  | agency-editing-assign (dialog)          | same                                        | Ada             | new  | 3         |
| 06  | editor-my-jobs                          | `/editor/jobs`                              | Edna            | new  | 4         |
| 07  | editor-open-pool                        | `/editor/pool`                              | Edna            | new  | 2         |
| 08  | **editor-job (PILOT)**                  | `/editor/jobs/:job`                         | Edna            | new  | built: 9  |
| 09  | editor-upload                           | `/editor/jobs/:job/upload`                  | Edna            | new  | 5         |
| 10  | editor-submit (dialog)                  | same                                        | Edna            | new  | 2         |
| 11  | agency-review-player                    | `…/editing/jobs/:job/review`                | Ada             | new  | 9         |
| 12  | agency-review-decision (dialog)         | same                                        | Ada             | new  | 3         |
| 13  | editor-revisions                        | `/editor/revisions`                         | Edna            | new  | 2         |
| 14  | editor-revision-round                   | `/editor/jobs/:job/revisions`               | Edna            | new  | 6         |
| 15  | editor-deliverables                     | `/editor/deliverables`                      | Edna            | new  | 2         |
| 16  | agency-deliverables-editing (R6)        | `…/waves/:wave/deliverables`                | Ada             | new  | 4         |
| 17  | editor-settings-and-bells               | `/editor/settings`, `/editor/notifications` | Edna            | yes  | 3         |
| 18  | editor-not-available                    | `/editor/not-available`                     | Edna            | yes  | 1         |
| 19  | agency-no-workspace                     | `/no-workspace`                             | a former member | new  | 0         |
| 20  | admin-remove-member (changed part)      | admin app, agency page, members card        | Pat             | yes  | 3         |

### 09 The client reviews the ads

| #   | Screen                                | Address                             | Signs in | Seed | ~Controls |
| --- | ------------------------------------- | ----------------------------------- | -------- | ---- | --------- |
| 01  | agency-deliverables                   | `…/waves/:wave/deliverables`        | Ada      | new  | 5         |
| 02  | agency-send-to-client (dialog)        | same                                | Ada      | new  | 6         |
| 03  | agency-preview-ads-as-client (dialog) | same                                | Ada      | new  | 2         |
| 04  | agency-client-batch                   | `…/client-batches/:batch`           | Ada      | new  | 5         |
| 05  | client-home-review-cards              | portal home                         | Vera     | new  | 2         |
| 06  | client-ads                            | portal `/b/:key/ads`                | Vera     | new  | 4         |
| 07  | client-ad-batch                       | portal `/b/:key/ads/:batch`         | Vera     | new  | 3         |
| 08  | client-ad-folder                      | portal `…/ads/:batch/c/:creator`    | Vera     | new  | 3         |
| 09  | **client-ad-player (PILOT)**          | portal `…/ads/:batch/i/:item`       | Vera     | new  | built: 11 |
| 10  | client-submit (dialog)                | same, "Submit"                      | Vera     | new  | 2         |
| 11  | client-sent                           | portal `…/ads/:batch/sent`          | Vera     | new  | 1         |
| 12  | agency-client-feedback (batch ad)     | `…/client-batches/:batch/ads/:item` | Ada      | new  | 6         |
| 13  | agency-send-to-editor                 | batch page                          | Ada      | new  | 3         |
| 14  | editor-round-from-the-client          | `/editor/jobs/:job/revisions`       | Edna     | new  | 5         |
| 15  | agency-send-again                     | batch page                          | Ada      | new  | 2         |
| 16  | client-approved-downloads             | portal batch, approved              | Vera     | new  | 2         |
| 17  | agency-ad-library                     | `/brands/:brand`, Ad library        | Ada      | new  | 3         |
| 18  | client-ad-library                     | portal Ads, Library tab             | Vera     | new  | 3         |

### 10 Seeing the whole wave, and AI drafts

| #   | Screen                              | Address                              | Signs in | Seed | ~Controls |
| --- | ----------------------------------- | ------------------------------------ | -------- | ---- | --------- |
| 01  | agency-progress                     | `…/waves/:wave/progress`             | Ada      | new  | 4         |
| 02  | agency-progress-round-info (pop-up) | same, an "i"                         | Ada      | new  | 1         |
| 03  | agency-ai-ask (dialog)              | USPs, "AI draft"                     | Ada      | new  | 4         |
| 04  | agency-ai-writing                   | same, waiting                        | Ada      | new  | 0         |
| 05  | agency-ai-usps                      | USPs, the draft box                  | Ada      | new  | 6         |
| 06  | agency-ai-matrix                    | matrix                               | Ada      | new  | 4         |
| 07  | agency-ai-concepts                  | concepts                             | Ada      | new  | 4         |
| 08  | agency-ai-new-script                | scripts, under a creator             | Ada      | new  | 5         |
| 09  | agency-ai-script-gaps               | scripts, a Draft script              | Ada      | new  | 4         |
| 10  | agency-ai-translation               | scripts, a language                  | Ada      | new  | 5         |
| 11  | agency-ai-marks                     | an accepted text, "From an AI draft" | Ada      | new  | 1         |
| 12  | admin-ai-limits                     | admin `/ai-limits`                   | Pat      | yes  | 5         |
| 13  | admin-ai-limit-set (dialog)         | same, "Set"                          | Pat      | yes  | 3         |

**Total: 133 screens** (17 + 9 + 15 + 13 + 12 + 4 + 12 + 20 + 18 + 13), about **500 numbered controls** (estimate; the tables
add up to 502 with the four pilot screens as built). Ruling 7: every count stays an estimate until that screen's component and tests
are read; the four pilot screens are counted as built.

### Better places than the prompt's order (proposed)

- ~~**Deliverables** moves to **09**~~ **Ruled R6:** Deliverables is in **08** (the editor's ads, play, download, the "ready for the client" line, into the review player) and again in **09** ("Send to client", the client batches).
- **Member removal** goes to **08**: in practice it ends an editor's or a member's access, and it was built with the editors (PL-7.1).
- **Client files and file requests** stay in **01**: they open with the client's access, before any wave.
- **The creator's calendar entry** sits in **07**: it appears when the brief's dates are sent.

## 5. Coverage check: first pass

The script's check is the final word; this table is what it must find, read now by search.

**Routes on `pl` that are not on `main` (43: main app 28, creator 1, portal 13, admin 1):**

| Route name                                                                                                                                      | In the guide                                                                                                     |
| ----------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `brands.questionnaire`                                                                                                                          | 01-11                                                                                                            |
| `waves.detail`                                                                                                                                  | 02-06                                                                                                            |
| `strategy.usps`, `.personas`, `.matrix`, `.concepts`                                                                                            | 03                                                                                                               |
| `strategy.preview`                                                                                                                              | 04-04                                                                                                            |
| `strategy.creators`, `strategy.scripts`                                                                                                         | 05                                                                                                               |
| `creator.assignment.brief`                                                                                                                      | 07-05                                                                                                            |
| `waves.editing`, `waves.editing.review`                                                                                                         | 08-04, 08-11                                                                                                     |
| `editor.jobs`, `.pool`, `.job`, `.job.upload`, `.revisions`, `.job.revisions`, `.deliverables`, `.settings`, `.notifications`, `.not-available` | 08                                                                                                               |
| `workspace.none`                                                                                                                                | 08-19                                                                                                            |
| `waves.deliverables`, `waves.client-batch`, `waves.client-batch.ad`                                                                             | 09                                                                                                               |
| `waves.progress`                                                                                                                                | 10-01                                                                                                            |
| portal `sign-in`, `code`, `home`, `team`, `files`, `questionnaire`, `unavailable`                                                               | 01                                                                                                               |
| portal `wave`                                                                                                                                   | 04, 06                                                                                                           |
| portal `ads`, `ads-batch`, `ads-folder`, `ads-item`, `ads-sent`                                                                                 | 09                                                                                                               |
| admin `app.ai-limits`                                                                                                                           | 10-12                                                                                                            |
| **OUT** `strategy.index`                                                                                                                        | a redirect to the first step not done; it has no screen of its own                                               |
| **OUT** `editor.notifications.preferences`                                                                                                      | the same preferences page the agency and creators already have, with the editor's bells only; shown inside 08-17 |
| **OUT** `/editor` (no name)                                                                                                                     | a redirect to My jobs                                                                                            |

**Dialogs, sheets, drawers and tabs added on `pl` (54 files):** every one is in §4, with these exclusions:

| File                                        | Out because                                                                           |
| ------------------------------------------- | ------------------------------------------------------------------------------------- |
| `EditorLayout.vue` (menu drawer)            | the editor's menu; it is in every editor picture, not a screen of its own             |
| `ConceptImageViewer.vue`                    | a full-size picture viewer with one close button; named in 03-13's text               |
| `StrategyConfirmDialog.vue` (used 14 times) | the shared "are you sure" box; shown where it matters (03-15, 05-10), named elsewhere |
| `CreatorProfileDialog` (opened from 05-03)  | existed before the PL; not changed                                                    |

**Changed screens (prompt §2):** New campaign type 02-04; wave board and card 02-09, 07-12; brand page 01-01, 02-01, 08-03, 09-17;
Messages for a held-back applicant 05-02; creator's calendar entry 07-07; Settings "Brief dates" 07-01; admin AI limits 10-12;
member removal 08-20. The search also found these changed, and puts them in: creator dashboard invitation card and the job page
wording (05-01), the agency team page and invitation (08-01, 08-02), the campaign page's wave card (02-05).

## 6. What the walk seed lacks (one new walk seeder)

`GuideWalkSeeder` and the command `walk:seed-guide` (local and testing only; refuses `catalyst` and `catalyst_demo`; flags on in its own
database only), with its Pest test as the other walk seeders (`Pl92WalkSeederTest` is the model). It reuses the public builders of
`Pl73WalkSeeder` (`emptyWave`, `creatorUpTo` up to `approved`, `comment`, `decide`, `upload`), which already take a brand. The client
batch helpers of `Pl8WalkSeeder` are private: the guide seeder has its own copies (ruling R5), its header naming where each came from;
no existing seeder or test is changed. Every step by the product's own calls, as the walk seeders do now.

It must add, on Oatvane:

1. "Oatvane Spring" with its campaign for a wave, market Slovakia, two USPs, two personas, a filled matrix, two concepts approved by
   Vera, all shared with the client.
2. The creator, from application to "Confirmed", approved by Vera; one script with versions, approved by Vera; the brief sent with
   dates and notes; acknowledged; footage uploaded and approved by the agency.
3. An editing job assigned to Edna, a V1 uploaded, an agency round, a V2, all ads approved by the agency.
4. A client batch sent to Vera; Vera's decisions, a comment with a drawing, submitted; sent to Edna; a V3; sent again; approved; downloads
   on. The Ad library then holds the ads.
5. The second wave "Oatvane Spring · second look", for states: an empty strategy step, a draft by Vera not sent yet, a second round,
   a refusal, a retired ad, a creator "not selected", an AI draft box (pretend provider, as `Pl91`/`Pl92` do).
6. Vera's questionnaire is answered today; one comment thread and one file request are new.

**Size of the seeder:** large, about 700 to 900 lines plus the test, because the full flow is long. It does not run the Bolt Food walk
states (`--walk-states`), so the database holds fewer real names, but the base seeders still create "Bolt Food" and "Glovo"; the
invented-data check keeps them out of every picture.

## 7. Size

| Piece                                                                         | Estimate                                                |
| ----------------------------------------------------------------------------- | ------------------------------------------------------- |
| Guide seeder, command, Pest test                                              | L                                                       |
| `make.sh`, `shoot.mjs` (sign-in, badges, checks, writing the .md)             | M                                                       |
| Screen lists (133 screens, ~500 controls, each line read from code and tests) | XL, the bulk                                            |
| Stage READMEs (10) and the main README                                        | M                                                       |
| One full run                                                                  | about 15 to 25 minutes (seed 5 to 8, pictures 10 to 15) |

Pilot first (prompt §6b): the script, the seeder far enough for the four screens, the four screens and stage 07's README.

## 8. Questions for Pedram

All six were ruled on 2026-12-15 (see "Rulings" at the top); kept here as asked.

- **Q1. The walk stack.** The guide uses the same ports as your walk. I propose: the guide refuses to run while your walk is up; you
  stop it with `./stop.sh`, and your walk database `pl8_walk` and your password are never touched (the guide has its own database
  `guide_e2e`). The other way, reusing `pl8_walk`, would replace your walk password and your walk states with every run.
- **Q2. Create a database.** Creating `guide_e2e` on the walk container needs the walk's database user to be allowed to create a
  database. Not checked yet. If it is not allowed, the guide makes a fresh second container of its own (`guide-pg17`). Fine?
- **Q3. The agency's name** shows on many pictures and in the portal as "PL-3.2 Walk Agency A". It is not a real name, but it reads
  as test scaffolding. May the guide seeder give it an invented plain name in `guide_e2e` only (for example "Northlight Studio")?
- **Q4. The creator's name**, invented: "Mira Novak" unless you prefer another.
- **Q5. Pl8's private helpers:** copy them into the guide seeder (no change to `Pl8WalkSeeder`) or make them public (a small change
  to a walk seeder, its test still green)? I recommend copying.
- **Q6. The order changes in §4** (Deliverables to 09, member removal to 08). Agree?

## 9. Read, skimmed, not read (for this plan)

- **Read in full:** `CLAUDE.md`; `~/pl8-walk/WALK.txt`, `reseed.sh`, `start.sh`; the main app router (`core/router/index.ts`,
  `guards.ts` lines 360 to 511), `modules/auth/routes.ts` (by search), `modules/creators/routes.ts` lines 55 to 125, the portal router
  (by search), `admin/.../ai-limits/routes.ts`; `SeedWalkPl8.php` lines 1 to 80.
- **Skimmed:** `docs/reviews/production-line-sprints.md` (§1, §2, §6 and the close-outs of PL-6X, PL-7, PL-8, PL-8X, PL-9 read; the
  rulings of PL-1 to PL-6 by heading only); `docs/feature-flags.md` (the PL rows); the headers of `Pl8WalkSeeder`, `Pl91WalkSeeder`,
  `Pl92WalkSeeder`, `Pl73WalkSeeder` (function list), `shoot-ai2.mjs` (sign-in lines only); `env.sh` (variable names only, no values).
- **Not read:** the rest of the reading order in `CLAUDE.md` §3 (CURSOR-INSTRUCTIONS, PROJECT-WORKFLOW, WORKING-PROCESS, ACTIVE-PHASE,
  RESUMPTION-TEMPLATE, deploy-log, tech-debt, tenancy, conventions, testing, database evolution); every component body (counts come
  from search); `~/pl8-walk/addresses.txt`, `ids.json`, `secrets.vars`, `minio.vars`, `ai.vars`, `ai.key` (not opened). These must be
  read before the pilot's code.
