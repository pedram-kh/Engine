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

## Rulings of 2026-12-16, on batch B (the reviewer, after reading batch B on the branch)

Accepted by the reviewer: 06-04 (the banner in words), 07-09 (left out, in words), 07-12 (the card over the darkened board) and the
helpers' other choices. Built first, before batch C:

- **a. 05-02 is built, with a third invented creator, Nina Holub.** At the step "wave" Ada lists "Oatvane Spring campaign" on the jobs
  board (the fields a listing needs: three weeks, "€850 for three short videos", Slovak, Slovakia; rostered creators get the product's
  "new job" notice, so Mira's and Lena's bells count one more), and Nina applies with a note: her card waits in the board's Applied
  column (02-09, where Accept, Reject, Message and her profile are now numbered). At "handoff" Ada accepts her: on a campaign for a
  wave the product makes her a contracted candidate (her card moves to Invited) and tells her nothing; Ada puts her in Slovakia with
  the third persona. 05-02 is the agency's messages with her: the line "This creator has not been told they were accepted." above a box
  that works as usual. At "brief" she is told she was not selected, with no note; she had been told nothing, so nothing is sent and her
  application reads as not selected. 07-04 is the "All remaining candidates" box with Lena and Nina ticked, Mira in the list unticked
  ("2 of 3 ticked"). Mira's and Lena's states are as before. **As built:** 05-02 is the direct thread (`/messages/:creator?name=…`, the
  way the product's own links open it). The plan's address `/messages/c/:c/:a` needs the flag `messages_v2_inbox_enabled`, which is off
  (as in production): it does not open, and the guide turns on no flag beyond its list. The board card's Messages tab shows the same line
  (named in 05-02's "Not shown"). **A finding for the reviewer (no string was changed):** the Accept box says "Accepting sends a
  standard invitation with your offer…" on a campaign for a wave too, where the server sends nothing (`AcceptApplicationDialog.vue` has
  no wave case); 02-09's text says what happens. **Fixed 2026-12-21** (tech-debt 223 and 227): the box has words of its own there and
  asks for no fee.
- **c. No picture smaller than about 600 by 300.** As built (`shoot.mjs`, `MIN_SIZE`): a part shorter than about 300 takes in the page's
  own space below its content where the page has it, else its top is raised (a form's last fields at the page's end); at a computer's
  width a picture narrower than about 600 is widened evenly within the page. The run is red ("the picture is W by H; at least about 600
  by 300") below 95% of either. Phone pictures keep the phone's width (390); the height floor reaches them. Made bigger: 01-04, 01-05,
  01-17 (the portal's sign-in pages, 600 wide), 02-04b, 02-09b; 07-02b is now the creators' cards of Slovakia whole (Mira's, Lena's,
  Nina's and the Add creators tile), with only the brief's part of Mira's card numbered (the chip "Ready to send", "Send brief", "Tell
  them they were not selected"), the card's other buttons under "Also" as "numbered in 05-03". The check was broken on purpose once
  (both floors off): 01-17 was red at 600 by 222; restored, it is 600 by 300.
- **d. 05-06, numbers 21 to 23, inside their own control.** As built: an entry's `badge: 'inside'` puts the badge inside its control's
  outline where it fits, and leaves the control out of the list rule (H1). 21 (Notes) sits inside its panel, at its bottom right.
  **Not built as written, for the reviewer:** 22 (the angle field, one line, 24px high) and 23 ("Use the persona's angle", a link 16px
  high) are lower than a badge (26px). Inside, a badge would cross the frame's line (the rule that a badge is wholly inside or wholly
  outside a frame), and on 23 it would also cover the link's words. So each stands beside its own control, on its own row: 22 between
  the label "Angle" and the field, against the field's left edge; 23 just right of the link. The run's probe file says so for each.
  Placing them by hand would put them in these same spots. A smaller badge for small controls would be a new rule: not made.
- **e.** Batch B's CI run is cited in the batch C report.

**The admin app in the run (batch C).** `make.sh` serves the admin app too (`127.0.0.1:5174`) for 08-20, 10-12 and 10-13; Pat signs in
there (`people.mjs`). That switch (`ADMIN_MFA_ENFORCED=false` with `APP_ENV=local`, the product's own for local work) only stops the
server asking: the admin app's own router sends an admin without two-step sign-in to "Enable two-factor" from every page, and Team
(08-01) asks it of an agency admin too. So, as built: Ada and Pat turn two-step sign-in on at the step "pool" (`GuideStage08`, the way
the product's test helper makes an enrolled admin, with a fresh secret), and the run types each sign-in's code, which it gets from the
product's test-only route `POST /api/v1/_test/totp` (it exists only with `APP_ENV` local or testing and a test-helper token; `make.sh`
makes a random one for each run, kept in its private folder, never printed). No code, secret or token is written to a file or a log.
08-02 opens the invitation's link from the guide's own mail catcher; the API's log hides every query string.

**Batch C's break-reverts (2026-12-16; each broken, seen red, restored, the file compared identical, `git status` read).** Stage 08's
helper: the revision step put on the first ad instead of Hook B, red. Stage 09's helper: Ada's reply in the step "feedback" removed,
red at the reply's text (`GuideStage09Test` line 127). Stage 10's helper: the waiting USP drafts expected as 3, not 2, red. Two-step
sign-in: Pat left unenrolled at "pool", red ("false is true"). Eli's invitation: the call removed, red (no invitation). The run's
check that every control is numbered or under "Also" went red by itself in the full run of batch C, on 05-04 (Nina Holub's card,
ruling a, not yet listed); listed, green. The checks of `build.mjs`: §11.

**The end-of-guide reading (2026-12-16, part 3 of the prompt).** Three read-only helpers read every picture of stages 08 to 10 (54)
and the 27 pictures of 00 to 07 that changed for a reason other than the bell's count, each against its own text; I read the ones
they questioned. What they found and what was done:

- **Texts that said more or other than the picture (fixed):** 08-04 (the other formats "ticked as the first one"), 08-06 ("no due
  day": the job has one), 08-08 (the empty brand kit listed as not shown; it is in the picture), 08-10 ("Send for review": the button
  reads "Submit for review"), 08-12 (the note's words; the line under the note is shown, not "not shown"), 08-17 ("the light look":
  the pictures are in the dark look), 09-03 (the message was not typed: it is now, and shows), 10-13 (the amount in force is filled
  in), 04-02 (Scripts reads "Scripts can be shared only while Creators is shared.", not "Not opened yet"; Notify client is below
  the picture), 07-02b (the "Not ready" line was under "Not shown" though Lena's card shows it; Nina's card has no brief part, and
  why), 07-08a ("Back" is on the page, not in the strip; the brief's first lines now show). A second reading, after these fixes and
  the full run: 01-03 (an empty Meta partner ID or design address uses the agency's own; where the agency has none, as here, nothing
  is shown, as the line under the field says), 04-01 ("Tell the client" is in the picture; only Notify client is below it), 06-04
  (Vera answers in stage 06, not 07), 10-11 (the overlay's mark is the same mark), 10-04 (no "The numbers" heading over no numbers).
  Nina Holub is now named where she is in the picture: 02-05 (the 1 on
  Applications), 05-10 and 05-11 (in the list, no script). The player's speed control is "Speed (1.0x)" in all four lists; 09-12's
  comment field is named by its own words.
- **Frames that took in the empty strip or the hint under a field (G3; fixed for every picture):** the run now frames a Vuetify
  field without its strip of messages (`.v-input__details`: hint, error, counter, or the empty row kept for them). Reported on 01-04,
  01-05, 02-04, 03-14, 07-02a, 07-04, 08-05, 08-08, 08-11, 08-20, 09-02, 09-09, 09-12 and 10-13; it holds for all.
- **Pictures cut wrongly (fixed):** 08-19 had 300px of empty page above the logo (now cut from the logo row to the card, like the
  sign-in pages); 09-03's lower 40% was empty (a full-screen box, pictured as the screen as dialogs are: a screen picture may now end
  below a given element, `screenTo`, and 09-03 ends below the ads); 07-08a's edge cut a line of the brief in half: the floor of
  ruling c (about 300 high) moved the edge after the check that keeps edges off words had run; the floored edge now moves out to take
  a cut word in whole.
- **Badges that read as another control's (fixed):** 08-06, numbers 2 and 3 stood in the gap between two cards and read as the
  next card's: now inside their own cards (`badge: 'inside'`, as ruling d allows). 08-20, number 3 stood below "Remove member" on
  Fred's row of the page behind, by his status; 09-13, numbers 6 and 7 stood on Hook C's card: a control's entry may now name the
  side its badge goes (`badge: 'above'`, `'left'`, …; the spots nearest the middle of that side first, the usual ones where it has
  no room), and these are above, left and right of their buttons.
- **Empty "Not shown" headings** (08-10, 08-18, 08-19): a screen with nothing left out of its picture now has no such heading.
- **Left as they are, with the reason:** the title strip's other end (Edit and Archive on 02-01 and 08-03; Preview and Share on 10-09
  to 10-11) is cut at the column's width, as each text says, and its controls are under "Also" (G2). 02-09a ends with a sliver of
  the fifth column: it is the screen as the reader has it (G1). 05-06a, numbers 8 and 19 ("Expand notes", 32px icon buttons at the
  column's right edge) stand on their buttons: the list rule (H1) gives the list one side and there is no room beside them; for the
  reviewer. 07-04's box lists three creators, two ticked (Mira is a remaining candidate too, her brief not yet sent): ruling a's "with
  two creators" is read as two ticked. Max Manager, Sam Staff, Theo, Una and Ivo Client, Katka and Milo are the seeder's invented
  people. A dialog is pictured as the screen (the page dimmed behind it), so the dimmed page's lines run on past the screen's foot and
  are cut there (03-02, 03-04, 03-12, 03-13, 04-01, 04-03, 04-12, 04-13, 06-04, 08-12, 08-20, 10-03): the rule against cut words is for
  page pictures. 02-09b is mostly the board's five empty columns, as the board shows them with every count at 0 (G1; at least 300
  high by ruling c). 03-06's Pronoun frame is the select's own height (zoomed: the hint is outside it). Badges read as their own but
  close to a neighbour, by the helpers' measure: 03-12 (1, level with the box's title), 07-02a (4, by the "3 Accepted" chip; 3 inside
  its button over the icon), 07-11 (2, on the corner of Hook A's card), 09-09 (8 under the Script tab; 11 to 13 under Reply, Edit,
  Delete), 10-07 (5 above Edit, on the CTA field's border), 05-06a (13, between the status bar and the notes panel): each is centred
  on its own control or on its side; for the reviewer.
- **Findings on the product (no string or screen was changed; for the reviewer):** the editor's Deliverables (08-15) always says
  "Sending to the client comes in a later update." (`EditorDeliverablesPage.vue` does not pass the client-review switch to
  `DeliverablesView.vue`, line 149), though the agency sends batches (09-02); the editor's "not available" page (08-18) says "Your
  editor account only opens your jobs and the open pool.", though Revisions, Deliverables and Settings open too; the invitation's
  welcome reads "You're now a Editor." (08-02); the field "Edits due (days before go-live)" is cut by the product to "Edits due (days
  before …" at a computer's width (08-04); the booking link's line under the field (01-03) says "Shown to the client after they
  submit." though the portal's Home shows it too (`HomePage.vue`, "Book a time", 01-06). The texts say what the reader sees.

## Rulings of 2026-12-16, batch D, the polish (the reviewer, after reading batch C on the branch)

Accepted by the reviewer: the four things built differently in batch C (two-step sign-in through the test-only route, 05-06 numbers 22
and 23 beside their controls, 07-04 with three creators, 09-01 on the second wave). Batch D is tooling, seeder and documents only: no
screen, string or server code was changed.

- **1a. "Opened in the run, …" stays out of the built guides** (web page and PDF); the `.md` files keep it. As built: `build.mjs` leaves
  the line out with "Reader:" and "Read from:", and is red if a guide's text holds "Opened in the run".
- **1b. Every digit of a list number is a digit.** As built: a list's numbers are its own counter drawn in Verdana, whose "1" has a
  foot (Chrome printed `::marker` in the text's face). **Found on reading the PDFs:** the contents list left only 22px on its left, so
  "10." and up ran past the page's edge and were cut there (".0.", ".1." in the client's contents): this, more than the face, is what
  read as "I0". The PDF's text holds the whole "10.", so the first check (a text extract) did not see it. Now the contents list has
  36px, and a red check measures every list's highest number as printed, in its own face, against the room its list leaves on the
  left. Read at 300 dpi after the fix: the agency's 10 to 13 and the client's 10 and 11, whole, with the footed "1".
- **1c. Stages with nothing for the reader, several in a row: one block.** As built: the editor's "Stages 01 to 07: the agency, the
  client and the creator work here; your work starts in stage 08."; the creator's "Stages 01 to 04" and "Stages 08 to 10" ("… your
  part ends with stage 07."); the client's "Stages 02 and 03" ("… starts again in stage 04") and "Stages 07 and 08". One such stage
  alone keeps its heading and one line (the creator's 06, the client's 05 and 10, the editor's 10). Red if two stages in a row each
  have a heading with nothing under it.
- **1d. "The Production Line in ten steps", the first page after "How to read a picture".** Ten lines written from the stage READMEs
  (stage, then who does what); the reader's own steps in bold, a step being the reader's where the reader has a screen in it: the
  agency all ten, the creator 5 and 7, the editor 8 and 9, the client 1, 4, 6 and 9. Then "Your part starts at step N." (1, 5, 8, 1).
  Red if it is longer than one printed page; on one page in all four PDFs.
- **2a. Believable AI drafts, from the pretend AI.** No product code was needed: the pretend provider (`FakeAiProvider`) already
  answers from a queue given with `then()`, and the seeder runs the AI's queue in its own process. `GuideStage10` queues one answer
  for each question, built from the question it is given (the codes, products and lines it names) and checked against it (how many
  drafts, the hook and line rule): if the product asks something else, the seeder stops ("the AI was asked something else than the
  step expects"). It also stops if a draft or a USP still holds the pretend AI's own filler ("sample", "pretend AI"), and if the AI
  bound is not the pretend one. The drafts: three USPs ("The cup goes in the paper bin", accepted as the fourth; "Half price to start,
  pause any time"; "A whole breakfast for 1.90 euro"), the fourth USP's matrix row (a low cell for the parent, support lines for the
  early shift worker and the desk starter), three concepts ("Two schoolbags and one cup", "One shelf in the locker", "The biscuit
  drawer stays shut"), a 30-second script (three hooks, four lines, the last a call to action), the one hook that fills a gap, a
  15-second script (three hooks, three lines) and the Slovak of script 2 (eight texts). 10-05 to 10-11 read them; their texts name them.
- **2b. The finished wave reads cleanly.** At the step "handoff" (`GuideStage07`, where Vera first answers: she approves Mira and her
  script) Vera also approves concept 2, and Ada marks USPs, Personas and the matrix complete. Concepts have no mark of their own: they
  count as done when every concept of the market is approved, so concept 2's approval is part of it. 10-01 now reads "Strategy 5 of 5
  parts complete", and its text says the marks were made in stage 07. Stage 03's pictures keep "In progress" (unchanged), and stage
  06's (taken at "decisions") keep "1 of 2 approved". The pictures taken at "handoff" or later show the strip complete: stage 05's
  three late ones (05-05, 05-10, 05-11, taken at "handoff" since batch B) and stage 07's; no text names the strip's state. Concept 2's
  approval sends Ada one more notification: the bell counts one more on later pictures. 09-05: with concept 2 approved, the portal's
  Home has no wave to answer, so that also-entry is gone and the text says why (the first full run of batch D was red there, as it
  should be).
- **3. The five findings on the product's wording** are rows 219 to 223 of `docs/tech-debt.md`, each with its file and key, "OPEN, for
  PL-10, wording": the editor's Deliverables line about "a later update", the editor's "not available" page, "You're now a Editor.",
  the booking link's hint, the Accept box's sentence on a campaign for a wave. None was changed.
- **4. The end, as done (2026-12-16).** One full run, 00 to 10, green (558 s; 136 screens, 160 pictures, 870 numbered controls, 212
  "Also"). The seeder's tests, the seven files one at a time, on SQLite and on PostgreSQL 17 (a throwaway container, stopped after):
  32 tests, 380 assertions, green. Break-reverts, each broken, seen red, restored and compared identical: the filler check (no answer
  queued for the concepts: red, "holds the pretend AI's own filler"); the marks at "handoff" removed (red, `GuideStage07Test`); and
  the four checks of `build.mjs` (§11). The pictures: 67 changed. 9 differ by 0 or 1 pixel (not read by eye); 12 only in the bell's
  count; 27 read as before-and-after crops of their changed part (times, the bell, the support code on 07-10 and the brand's round
  mark on 08-06 and 08-07, whose colour comes from the brand's id, new at every seeding); 19 read whole (the AI pictures, the strip's
  pictures, 09-05, 10-12 and 10-13). The changed texts (09-05, 10-01, 10-05 to 10-08, 10-10 and stage 10's README) read against their
  pictures. The four PDFs rebuilt and their first ten pages read; that reading found the cut numbers of 1b, fixed and read again.
- **5. Run again after fix 1 on `pl` (2026-12-17; `pl-6-2-applicant-brief-review.md`).** The wave card now shows the Brief block for
  a creator who applied and was accepted without being told. Three "Not shown" lines added (05-03, 07-02, 07-03); no seeder, no
  picture's place changed. Two full runs, both green (558 s, 560 s; the first copied the scripts before the three lines were
  written, so the second is the one kept). The pictures against the commit before: 86 changed; every one read as before-and-after
  crops of its changed part. One changed in what it shows: 07-02b, Nina Holub's card now has its Brief block ("Not ready", two
  reasons). The other 85: dates and times (the example is built on the day of the run), the support code on 07-10, the round mark of
  08-06 and 08-07. The second run against the first: 46 pictures, times and edge shading only, all read the same way (88 pictures
  committed; each read). The texts:
  the three lines, nothing else. The four PDFs rebuilt; the pages with the three lines and 07-02b read (agency.pdf pages 91, 118,
  119, 121). The locked site was not built (it needs the password): Pedram rebuilds it.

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

The column "Pictures, numbers, also" is the full run's own count for each screen: its pictures, its numbered controls and its lines
under "Also on this screen" (none is an estimate; the first plan's estimates are replaced). "Seed" says whether today's seed gives
the state (**new** means the guide seeder adds it). File names follow `<nn>-<reader>-<screen>`. A dialog is its own picture with the
page dimmed behind it.

### 00 Around every screen (ruling F3)

| #   | File                  | Reader        | What                                                                                        | Pictures, numbers, also |
| --- | --------------------- | ------------- | ------------------------------------------------------------------------------------------- | ----------------------- |
| 01  | `00-01-agency-frame`  | agency        | the side menu, the top bar, the bell and the person's menu (open)                           | 1, 17, 0                |
| 02  | `00-02-creator-frame` | creator (390) | the top bar, the person's menu (open) and the bottom menu                                   | 1, 13, 0                |
| 03  | `00-03-editor-frame`  | editor        | the side menu, the top bar, the bell and the person's menu (open)                           | 1, 10, 0                |
| 04  | `00-04-client-frame`  | client        | the portal's header: tabs, language, Sign out (the portal has no bell and no person's menu) | 1, 7, 0                 |

The page's own content is dimmed in these four pictures, with a note of the guide.

### 01 Client people and the onboarding questionnaire

| #   | Screen (file)                          | Address                                | Signs in | Seed | Pictures, numbers, also |
| --- | -------------------------------------- | -------------------------------------- | -------- | ---- | ----------------------- |
| 01  | agency-brand-client-access             | `/brands/:brand` (Client access)       | Ada      | yes  | 1, 6, 6                 |
| 02  | agency-invite-client-person (dialog)   | same, "Invite"                         | Ada      | yes  | 1, 4, 0                 |
| 03  | agency-send-questionnaire              | `/brands/:brand` (Questionnaire panel) | Ada      | new  | 1, 7, 4                 |
| 04  | client-sign-in                         | portal `/b/:key`                       | none     | yes  | 1, 3, 0                 |
| 05  | client-code                            | portal `/b/:key/code`                  | Vera     | yes  | 1, 5, 0                 |
| 06  | client-home                            | portal `/b/:key/home`                  | Vera     | new  | 1, 3, 0                 |
| 07  | client-questionnaire-section           | portal `/b/:key/questionnaire/:s`      | Vera     | new  | 1, 10, 4                |
| 08  | client-questionnaire-comment           | same, a question's comments            | Vera     | new  | 1, 7, 4                 |
| 09  | client-questionnaire-check-answers     | same, "Check your answers"             | Vera     | new  | 2, 3, 3                 |
| 10  | client-questionnaire-conflict (dialog) | same, two editors at once              | Vera     | new  | 1, 2, 0                 |
| 11  | agency-questionnaire-answers           | `/brands/:brand/questionnaire`         | Ada      | yes  | 4, 5, 1                 |
| 12  | client-team                            | portal `/b/:key/team`                  | Vera     | yes  | 1, 3, 0                 |
| 13  | client-files                           | portal `/b/:key/files`                 | Vera     | new  | 1, 8, 2                 |
| 14  | agency-client-files-and-requests       | `/brands/:brand` (Client files)        | Ada      | new  | 1, 6, 5                 |
| 15  | agency-file-request (dialog)           | same, "Ask for a file"                 | Ada      | yes  | 1, 3, 0                 |
| 16  | agency-file-upload (dialog)            | same, upload                           | Ada      | yes  | 1, 3, 0                 |
| 17  | client-unavailable                     | portal, an address that does not exist | none     | yes  | 1, 1, 0                 |

### 02 The wave and its campaign

| #   | Screen                                   | Address                        | Signs in | Seed | Pictures, numbers, also |
| --- | ---------------------------------------- | ------------------------------ | -------- | ---- | ----------------------- |
| 01  | agency-brand-waves (changed part)        | `/brands/:brand` (Waves panel) | Ada      | yes  | 1, 3, 4                 |
| 02  | agency-new-wave (dialog)                 | same, "New wave"               | Ada      | yes  | 1, 7, 1                 |
| 03  | agency-new-wave-markets (dialog, part 2) | same, the markets builder      | Ada      | yes  | 1, 6, 4                 |
| 04  | agency-new-campaign-type (changed part)  | `/campaigns/new`               | Ada      | yes  | 2, 5, 2                 |
| 05  | agency-campaign-wave-card (changed part) | `/campaigns/:c`                | Ada      | new  | 1, 3, 4                 |
| 06  | agency-wave-page                         | `/brands/:brand/waves/:wave`   | Ada      | new  | 2, 19, 3                |
| 07  | agency-wave-tracker-step (dialog)        | same, a tracker row            | Ada      | new  | 1, 8, 0                 |
| 08  | agency-wave-tracker-override (dialog)    | same, the warned manual change | Ada      | new  | 1, 2, 0                 |
| 09  | agency-board (changed part)              | `/campaigns/:c` (Board)        | Ada      | new  | 2, 5, 5                 |

### 03 Strategy

| #   | Screen                                          | Address                        | Signs in | Seed | Pictures, numbers, also |
| --- | ----------------------------------------------- | ------------------------------ | -------- | ---- | ----------------------- |
| 01  | agency-usps                                     | `…/strategy/usps`              | Ada      | new  | 1, 13, 3                |
| 02  | agency-usp (dialog)                             | same, "Add USP"                | Ada      | new  | 1, 6, 0                 |
| 03  | agency-usp-delete (dialog)                      | same                           | Ada      | new  | 1, 2, 0                 |
| 04  | agency-audience-title (dialog)                  | same                           | Ada      | new  | 1, 3, 0                 |
| 05  | agency-personas                                 | `…/strategy/personas`          | Ada      | new  | 2, 16, 6                |
| 06  | agency-persona (dialog)                         | same                           | Ada      | new  | 1, 13, 0                |
| 07  | agency-persona-copy (dialog)                    | same, copy from another market | Ada      | new  | 1, 4, 1                 |
| 08  | agency-matrix                                   | `…/strategy/matrix`            | Ada      | new  | 1, 11, 3                |
| 09  | agency-matrix-cell (sheet)                      | same, a cell                   | Ada      | new  | 1, 7, 0                 |
| 10  | agency-matrix-use-line (dialog)                 | same                           | Ada      | new  | 1, 2, 0                 |
| 11  | agency-concepts                                 | `…/strategy/concepts`          | Ada      | new  | 2, 20, 8                |
| 12  | agency-concept (dialog)                         | same                           | Ada      | new  | 1, 6, 2                 |
| 13  | agency-concept-references (link dialog, viewer) | same                           | Ada      | new  | 1, 4, 0                 |
| 14  | agency-strategy-notes (sheet)                   | any step, "Notes"              | Ada      | new  | 1, 5, 2                 |
| 15  | agency-mark-complete (bar and dialog)           | any step                       | Ada      | new  | 1, 2, 0                 |

### 04 The client approves the strategy

| #   | Screen                            | Address                               | Signs in | Seed | Pictures, numbers, also |
| --- | --------------------------------- | ------------------------------------- | -------- | ---- | ----------------------- |
| 01  | agency-share-with-client          | a step, the share panel               | Ada      | new  | 1, 9, 2                 |
| 02  | agency-share-confirm (dialog)     | same                                  | Ada      | new  | 1, 1, 3                 |
| 03  | agency-notify-client (dialog)     | same                                  | Ada      | new  | 1, 2, 0                 |
| 04  | agency-preview-as-client          | `…/strategy/preview`                  | Ada      | new  | 1, 7, 0                 |
| 05  | client-home-wave-task             | portal home, "Approve n items"        | Vera     | new  | 1, 6, 0                 |
| 06  | client-wave-usps                  | portal `/b/:key/w/:wave?section=usps` | Vera     | new  | 1, 6, 0                 |
| 07  | client-wave-personas              | same, personas                        | Vera     | new  | 2, 6, 0                 |
| 08  | client-wave-matrix                | same, matrix                          | Vera     | new  | 1, 6, 0                 |
| 09  | client-wave-concepts              | same, concepts                        | Vera     | new  | 1, 12, 2                |
| 10  | client-wave-comment               | same, a comment and its reply         | Vera     | new  | 1, 7, 4                 |
| 11  | agency-client-answer-and-comments | a step, the client strip              | Ada      | new  | 1, 9, 3                 |
| 12  | agency-record-on-behalf (dialog)  | same                                  | Ada      | new  | 1, 6, 0                 |
| 13  | agency-concept-decision (dialog)  | concepts, record a concept's approval | Ada      | new  | 1, 7, 0                 |

### 05 Creators and scripts

| #   | Screen                                            | Address                                    | Signs in | Seed | Pictures, numbers, also |
| --- | ------------------------------------------------- | ------------------------------------------ | -------- | ---- | ----------------------- |
| 01  | creator-candidate-invitation (changed part)       | `/creator/jobs/:c`, `/creator/assignments` | creator  | new  | 1, 3, 0                 |
| 02  | agency-messages-held-back (changed part)          | `/messages/:creator` (see above, ruling a) | Ada      | new  | 1, 5, 4                 |
| 03  | agency-creators                                   | `…/strategy/creators`                      | Ada      | new  | 2, 14, 6                |
| 04  | agency-creator-picker (dialog)                    | same, "Add creators"                       | Ada      | new  | 1, 7, 2                 |
| 05  | agency-creator-history (dialog)                   | same                                       | Ada      | new  | 1, 1, 0                 |
| 06  | **agency-script-editor (PILOT)**                  | `…/strategy/scripts`                       | Ada      | new  | 2, 40, 5                |
| 07  | agency-script-editor-lines                        | same, lines, B-roll, pictures              | Ada      | new  | 1, 11, 1                |
| 08  | agency-script-languages (dialog and side by side) | same                                       | Ada      | new  | 1, 4, 0                 |
| 09  | agency-archived-scripts (dialog)                  | same                                       | Ada      | new  | 1, 3, 0                 |
| 10  | agency-send-new-version (dialog)                  | same                                       | Ada      | new  | 1, 2, 0                 |
| 11  | agency-script-versions (dialog)                   | same                                       | Ada      | new  | 1, 2, 0                 |
| 12  | agency-scripts-leave (dialog)                     | same, unsaved change                       | Ada      | new  | 1, 3, 0                 |

**05-02 stopped (2026-12-16, the stage 05 helper; for Pedram's ruling; built since: ruling a above).** The held-back marker, the line "This creator has not been told
they were accepted." and the shut message box show only for a creator who applied to the campaign and whom the agency accepted
without telling them. Mira and Lena were invited (Lena's marker is the visible one), so the state does not exist in the example. The
other way is a third invented creator who applies and is accepted but not told. **As built in stage 05:** Lena joins Slovakia after
Mira (persona 2) and has no live script: the first script Ada started for her is archived in the seeder's step (05-09), so that every
later picture, in a whole run or in one stage's run, shows "Archived scripts (1)". 05-01 and 05-04 are shot at the step "shared"
(before anyone is in the wave), 05-05, 05-10 and 05-11 at "handoff" (they need the client's decision and an approved version 1).

### 06 The client approves creators and scripts

| #   | Screen                                     | Address               | Signs in | Seed | Pictures, numbers, also |
| --- | ------------------------------------------ | --------------------- | -------- | ---- | ----------------------- |
| 01  | client-wave-creators                       | portal wave, creators | Vera     | new  | 1, 7, 1                 |
| 02  | client-wave-scripts                        | portal wave, scripts  | Vera     | new  | 2, 10, 1                |
| 03  | agency-creator-decision (dialog)           | creators step         | Ada      | new  | 1, 7, 0                 |
| 04  | agency-script-decision (dialog and banner) | scripts step          | Ada      | new  | 1, 7, 0                 |

**As built (2026-12-16, the stage 06 helper).** The step "decisions" shares Creators and Scripts for Slovakia, puts forward every
creator of the market (Mira, then Lena) and sends Mira's script as version 1; nobody answers for the client, so stage 07's step
"handoff" is where Vera approves. **Departure, for Pedram's ruling:** 06-04 pictures the dialog only. The banner above the script
shows once a script has an answer, which no step of stage 06 holds (and the open dialog would cover it); its words are under Save's
"Next" and under "Not shown". The other way is a second picture of the banner at the step "handoff".

### 07 The brief and the footage

| #   | Screen                                                 | Address                         | Signs in | Seed | Pictures, numbers, also |
| --- | ------------------------------------------------------ | ------------------------------- | -------- | ---- | ----------------------- |
| 01  | agency-settings-brief-dates (changed part)             | `/settings`                     | Ada      | yes  | 1, 4, 2                 |
| 02  | agency-handoff-dates-and-notes                         | creators step, hand-off panel   | Ada      | new  | 2, 13, 8                |
| 03  | agency-send-brief (dialog)                             | same, "Send brief"              | Ada      | new  | 1, 5, 0                 |
| 04  | agency-not-selected (dialog, one and several)          | same                            | Ada      | new  | 1, 7, 0                 |
| 05  | **creator-brief (PILOT)**                              | `/creator/assignments/:a/brief` | creator  | new  | 5, 5, 0                 |
| 06  | creator-brief-decline (dialog)                         | same, "Decline"                 | creator  | new  | 1, 3, 0                 |
| 07  | creator-calendar-entry (changed part)                  | `/creator/availability`         | creator  | new  | 1, 4, 1                 |
| 08  | creator-footage-upload                                 | brief page, footage section     | creator  | new  | 4, 9, 2                 |
| 09  | ~~creator-footage-submit (dialog)~~ stopped, see below | same                            | creator  | new  | not pictured            |
| 10  | creator-not-selected                                   | `/creator/assignments/:a`       | creator  | new  | 1, 3, 0                 |
| 11  | agency-footage-review (dialog)                         | creators step or board card     | Ada      | new  | 1, 9, 0                 |
| 12  | agency-board-card-handoff (drawer, changed part)       | `/campaigns/:c` board, a card   | Ada      | new  | 1, 3, 2                 |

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

| #   | Screen                                  | Address                                     | Signs in        | Seed | Pictures, numbers, also |
| --- | --------------------------------------- | ------------------------------------------- | --------------- | ---- | ----------------------- |
| 01  | agency-invite-editor (changed part)     | `/agency-users`, "Invite"                   | Ada             | yes  | 1, 4, 0                 |
| 02  | editor-accept-invitation (changed part) | `/accept-invitation`                        | none            | new  | 1, 8, 0                 |
| 03  | agency-brand-editing-kit (dialog)       | `/brands/:brand`                            | Ada             | new  | 1, 2, 4                 |
| 04  | agency-editing-tab                      | `…/waves/:wave/editing`                     | Ada             | new  | 1, 11, 1                |
| 05  | agency-editing-assign (dialog)          | same                                        | Ada             | new  | 1, 10, 0                |
| 06  | editor-my-jobs                          | `/editor/jobs`                              | Edna            | new  | 1, 7, 0                 |
| 07  | editor-open-pool                        | `/editor/pool`                              | Edna            | new  | 1, 2, 0                 |
| 08  | **editor-job (PILOT)**                  | `/editor/jobs/:job`                         | Edna            | new  | 1, 13, 1                |
| 09  | editor-upload                           | `/editor/jobs/:job/upload`                  | Edna            | new  | 1, 9, 1                 |
| 10  | editor-submit (dialog)                  | same                                        | Edna            | new  | 1, 2, 0                 |
| 11  | agency-review-player                    | `…/editing/jobs/:job/review`                | Ada             | new  | 1, 17, 2                |
| 12  | agency-review-decision (dialog)         | same                                        | Ada             | new  | 1, 3, 0                 |
| 13  | editor-revisions                        | `/editor/revisions`                         | Edna            | new  | 1, 1, 0                 |
| 14  | editor-revision-round                   | `/editor/jobs/:job/revisions`               | Edna            | new  | 2, 15, 1                |
| 15  | editor-deliverables                     | `/editor/deliverables`                      | Edna            | new  | 1, 2, 1                 |
| 16  | agency-deliverables-editing (R6)        | `…/waves/:wave/deliverables`                | Ada             | new  | 1, 4, 2                 |
| 17  | editor-settings-and-bells               | `/editor/settings`, `/editor/notifications` | Edna            | yes  | 1, 4, 0                 |
| 18  | editor-not-available                    | `/editor/not-available`                     | Edna            | yes  | 1, 1, 0                 |
| 19  | agency-no-workspace                     | `/no-workspace`                             | a former member | new  | 1, 2, 0                 |
| 20  | admin-remove-member (changed part)      | admin app, agency page, members card        | Pat             | yes  | 1, 3, 0                 |

### 09 The client reviews the ads

| #   | Screen                                | Address                             | Signs in | Seed | Pictures, numbers, also |
| --- | ------------------------------------- | ----------------------------------- | -------- | ---- | ----------------------- |
| 01  | agency-deliverables                   | `…/waves/:wave/deliverables`        | Ada      | new  | 1, 9, 2                 |
| 02  | agency-send-to-client (dialog)        | same                                | Ada      | new  | 1, 7, 0                 |
| 03  | agency-preview-ads-as-client (dialog) | same                                | Ada      | new  | 1, 2, 1                 |
| 04  | agency-client-batch                   | `…/client-batches/:batch`           | Ada      | new  | 1, 5, 1                 |
| 05  | client-home-review-cards              | portal home                         | Vera     | new  | 1, 1, 4                 |
| 06  | client-ads                            | portal `/b/:key/ads`                | Vera     | new  | 1, 3, 1                 |
| 07  | client-ad-batch                       | portal `/b/:key/ads/:batch`         | Vera     | new  | 1, 3, 1                 |
| 08  | client-ad-folder                      | portal `…/ads/:batch/c/:creator`    | Vera     | new  | 1, 4, 2                 |
| 09  | **client-ad-player (PILOT)**          | portal `…/ads/:batch/i/:item`       | Vera     | new  | 1, 23, 2                |
| 10  | client-submit (dialog)                | same, "Submit"                      | Vera     | new  | 1, 2, 0                 |
| 11  | client-sent                           | portal `…/ads/:batch/sent`          | Vera     | new  | 1, 2, 0                 |
| 12  | agency-client-feedback (batch ad)     | `…/client-batches/:batch/ads/:item` | Ada      | new  | 1, 13, 3                |
| 13  | agency-send-to-editor                 | batch page                          | Ada      | new  | 1, 9, 3                 |
| 14  | editor-round-from-the-client          | `/editor/jobs/:job/revisions`       | Edna     | new  | 2, 18, 4                |
| 15  | agency-send-again                     | batch page                          | Ada      | new  | 1, 5, 2                 |
| 16  | client-approved-downloads             | portal batch, approved              | Vera     | new  | 1, 4, 2                 |
| 17  | agency-ad-library                     | `/brands/:brand`, Ad library        | Ada      | new  | 1, 8, 4                 |
| 18  | client-ad-library                     | portal Ads, Library tab             | Vera     | new  | 1, 8, 3                 |

### 10 Seeing the whole wave, and AI drafts

| #   | Screen                              | Address                              | Signs in | Seed | Pictures, numbers, also |
| --- | ----------------------------------- | ------------------------------------ | -------- | ---- | ----------------------- |
| 01  | agency-progress                     | `…/waves/:wave/progress`             | Ada      | new  | 1, 3, 0                 |
| 02  | agency-progress-round-info (pop-up) | same, an "i"                         | Ada      | new  | 1, 1, 2                 |
| 03  | agency-ai-ask (dialog)              | USPs, "AI draft"                     | Ada      | new  | 1, 4, 0                 |
| 04  | agency-ai-writing                   | same, waiting                        | Ada      | new  | 1, 0, 5                 |
| 05  | agency-ai-usps                      | USPs, the draft box                  | Ada      | new  | 1, 7, 5                 |
| 06  | agency-ai-matrix                    | matrix                               | Ada      | new  | 1, 7, 5                 |
| 07  | agency-ai-concepts                  | concepts                             | Ada      | new  | 1, 6, 6                 |
| 08  | agency-ai-new-script                | scripts, under a creator             | Ada      | new  | 2, 5, 6                 |
| 09  | agency-ai-script-gaps               | scripts, a Draft script              | Ada      | new  | 1, 5, 3                 |
| 10  | agency-ai-translation               | scripts, a language                  | Ada      | new  | 1, 3, 3                 |
| 11  | agency-ai-marks                     | an accepted text, "From an AI draft" | Ada      | new  | 1, 1, 4                 |
| 12  | admin-ai-limits                     | admin `/ai-limits`                   | Pat      | yes  | 1, 5, 0                 |
| 13  | admin-ai-limit-set (dialog)         | same, "Set"                          | Pat      | yes  | 1, 4, 0                 |

**Total, as built** (the green full run of batch C, 2026-12-16; the column "Pictures, numbers, also" of each table is that run's own
count for the screen, no estimate). 133 screens planned (17 + 9 + 15 + 13 + 12 + 4 + 12 + 20 + 18 + 13), 132 pictured (07-09 is not:
§10), and the 4 frame pictures of stage 00: **136 screens in 160 pictures, with 870 numbered controls, 213 lines under "Also on this
screen" and 377 under "Not shown"** (378 before the end-of-guide reading moved one line of 07-02 into its picture's words).

| Stage | Screens | Pictures | Numbers | Also |
| ----- | ------- | -------- | ------- | ---- |
| 00    | 4       | 4        | 47      | 0    |
| 01    | 17      | 21       | 79      | 29   |
| 02    | 9       | 12       | 58      | 23   |
| 03    | 15      | 17       | 114     | 25   |
| 04    | 13      | 14       | 84      | 14   |
| 05    | 12      | 14       | 95      | 18   |
| 06    | 4       | 5        | 31      | 2    |
| 07    | 11      | 19       | 65      | 15   |
| 08    | 20      | 21       | 120     | 13   |
| 09    | 18      | 19       | 126     | 35   |
| 10    | 13      | 14       | 51      | 39   |
| All   | 136     | 160      | 870     | 213  |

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

As built, at the end of batch D (2026-12-16); the estimates of the first plan are replaced. (Batch C's table gave `shoot.mjs` as
2,640 lines; it was 2,662 then too.)

| Piece                                                                   | Real size                                                                                |
| ----------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| Guide seeder (`GuideWalkSeeder` and the six `Guide/GuideStageNN` files) | 2,569 lines; the command `walk:seed-guide` 66                                            |
| Its Pest tests (7 files)                                                | 1,680 lines; 32 tests, 380 assertions, green on SQLite and on PostgreSQL 17              |
| `make.sh`, `shoot.mjs`                                                  | 184 and 2,662 lines                                                                      |
| Screen lists (`screens.mjs` and 13 stage files)                         | 1,260 and 11,570 lines: 136 screens, 870 numbered controls, 212 "Also", 377 "Not shown"  |
| `build.sh`, `build.mjs` (the finished guides, §11)                      | 45 and 838 lines                                                                         |
| Pictures                                                                | 160, in 11 stage folders, with 136 screen texts, 11 stage READMEs and the main README    |
| One full run (00 to 10)                                                 | 558 s (9 min 18 s) on Pedram's Mac, nothing skipped, coverage green with nothing missing |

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

## 10. What the guide leaves out, and why (in one place)

Written at the end of batch C (2026-12-16), after the full run. Everything the guide does not picture is here; nothing else is left out.

1. **Pages and boxes of the Production Line with no picture of their own** (the coverage check, §5; the run names each as OUT, with
   this reason, and is green):
   - `strategy.index`: a redirect to the first strategy step not done; it has no screen.
   - `editor.notifications.preferences`: the same preferences page the agency and the creators have, with the editor's bells only;
     shown inside 08-17.
   - `/editor` (no name): a redirect to My jobs (08-06).
   - `EditorLayout.vue`'s menu drawer: the editor's menu, in every editor picture and explained once in 00-03.
   - `ConceptImageViewer.vue`: a full-size picture viewer with one close button; named in 03-13's text.
   - `StrategyConfirmDialog.vue`: the shared "are you sure" box (14 uses); pictured where it matters (03-15, 05-10), named elsewhere.
   - `CreatorProfileDialog` (opened from 05-03): older than the Production Line and not changed by it.
2. **One planned screen not pictured: 07-09**, the box "Some B-roll shots are empty". Mira's script has no B-roll shot, so in the
   example Submit sends at once and the box never opens; 07-08 describes it under "Not shown". Accepted by the reviewer (ruling b of
   batch B). So 132 of the 133 planned screens are pictured, and the 4 frame pictures of stage 00 besides.
3. **Screens pictured but in none of the four finished guides: 08-20, 10-12, 10-13**, the platform admin's (the admin app). They are in
   their stages' READMEs and in the main README's list "The platform admin"; `build.sh` makes the guides of the agency, the creator, the
   editor and the client (the prompt's part 4).
4. **Parts of a page left out of its picture** (rule F2: a repeated pattern is shown twice, the rest left out with a note of the guide
   on the picture, and the text says so): 01-09, 01-11, 02-06, 05-06, 06-02, 07-05, 07-08, 07-11, 08-08, 09-01, 10-07. And 01-08 leaves
   out the page's title above the thread (the rest of the page is 01-07).
5. **States of a screen not pictured:** each screen's "Not shown" list says which, and why where it is not plain (377 lines in all, in
   every screen's text and in the guides).
6. **Built otherwise than written, each said where it was ruled:**
   - 05-06, numbers 22 and 23: beside their controls, not inside (ruling d above: the controls are lower than a badge). For the
     reviewer.
   - 07-12: the card's drawer over the darkened board, not the board in two parts (G1); accepted (ruling b of batch B).
   - 09-01 pictures the second wave, "Oatvane Summer": one wave cannot hold four batch states at once (the stage 09 helper's
     finding). "Send to client" is shut there ("Every approved job is already in a batch"); it is pictured open in 09-02.
   - 10-04 is the question still waiting ("Waiting to start…"): the guide runs no worker for the AI's own queue, so that question is
     never answered; the answered drafts are 10-05 to 10-10, made by the seeder (with texts written for the example: batch D, ruling
     2a).
7. **Never in any picture, by rule:** a real person's photo, a company's or person's real name or address (only invented ones: the
   run's invented-data check); a key, a token or a code. The invitation's link (08-02) is read from the guide's own mail catcher and
   opened, never written down; the two-step codes are fetched and typed by the run, never written down.

## 11. The finished guides (`build.sh`, the reviewer's prompt of 2026-12-16, part 4)

`apps/main/tools/user-guide/build.sh` (with `build.mjs`) makes four guides from the folders of `docs/user-guide`: the agency, the
creator, the editor and the client. Nothing it builds is committed.

- **What each guide holds, in order:** a cover (the reader, the date, "Catalyst Production Line", and that everyone in it is
  invented); the contents, with links; "How to read a picture" (from the main README); "The Production Line in ten steps" (batch D,
  ruling 1d: one line for each stage, who does what, this reader's own steps in bold, then "Your part starts at step N."); the
  reader's stage-00 frame picture; then the ten stages in the main README's order and words. A stage with screens for the reader has
  its "Before you start", only that reader's screens (each with its words, pictures, numbered list, "Also on this screen" and "Not
  shown"; the lines "Reader:", "Read from:" and "Opened in the run, …" are left out, as they name the reader again, the code's files
  or the run's own checks: batch D, ruling 1a), and its "What happens next". A stage with none is one line: who works in it; several
  such stages in a row are one block ("Stages 01 to 07: the agency, the client and the creator work here; your work starts in stage
  08.", batch D, ruling 1c). A list's numbers are drawn in Verdana, whose "1" has a foot (batch D, ruling 1b: in the system face "10"
  could read as "I0"; Chrome prints a list's own marker in the text's face whatever `::marker` says, so the numbers are the list's own
  counter, which keeps a list's start); every list leaves room on its left for its highest number, the contents too (36px: with
  22px its "10." was cut at the page's edge). A screen's number in the text ("(07-02)") is a link where that screen is in the same guide, and plain text where it is
  not. The platform admin's three screens (08-20, 10-12, 10-13) are in no guide: the prompt names four readers.
- **The PDF** is the guide's page printed by the browser (A4): a picture is never cut across two pages, and each picture is kept on one
  page with its own heading above it ("Picture a: …", where a screen has several) and the first two lines of its numbered list: a
  picture prints at most 200mm high, so the three fit
  on a page (at 235mm, 05-06 and 08-02 did not: the picture stood alone and its list began on the next page). Each stage with screens
  starts a page. Plain type on a light page; the pictures are as they are.
- **Where:** `~/Desktop/catalyst-user-guide/pdf/<reader>.pdf`, and the site in `~/Desktop/catalyst-user-guide/site/`: `index.html`
  (the four guides), `agency/`, `creator/`, `editor/`, `client/` (each an `index.html`), and `robots.txt` (disallow all). Relative links
  only; no build step or server needed. Every page has `<meta name="robots" content="noindex, nofollow">`.
- **The lock:** the password comes from the environment variable `GUIDE_PASSWORD` only; the script never prints it, never writes it to
  a file and never asks for it. Every page of the site, the index too, is stored compressed and encrypted: AES-GCM (256 bits), the key
  from the password by PBKDF2 (SHA-256, a random 16-byte salt, 600 000 rounds), a random IV per page; the pictures are inside the
  encrypted page. The page shows one password field and opens in the browser with Web Crypto, with no outside script. "Remember on
  this device" keeps the derived key (not the password) in the tab's session storage, so other guides open in that tab until it is
  closed. Without `GUIDE_PASSWORD` the PDFs are built (with no lock) and the site is not; the run says so (exit 3).
- **Checks (red when they fail):** every screen of a reading list is in its guide; every picture loads (it decodes and draws with no
  empty pixel, one at a time, in the page the PDF is made from and in each site page once opened); no text names a file path or a code
  host; every "not verified" or "not proven" sentence in a guide is listed in the run's output; with the site: the right password opens
  every page and a wrong one opens none, served over http as a host would, "Remember" opens a second guide in the same tab and a new
  session asks again, and no picture or sentence of a guide (each screen's title and the start of every long list line, about 400) can
  be found in the site's files. Each was broken on purpose once and seen red (2026-12-16): the pictures cut short (red, "2304 of 2304
  sample points are empty"); the guide's text left in the page beside the locked copy (red, sentences and a picture readable, all four
  guides); the "Read from" lines let through (red, the text names a file); the same password given as the wrong one (red: the page
  opened, the check timed out). An earlier form of the picture check (decode only) passed pictures cut short: found by the break,
  replaced. **Added at the end of batch C:** each picture with its heading and the start of its list must fit one printed page,
  measured as printed at the page's width after the PDF is made (red: "a picture and the start of its list are taller than a page").
  Broken on purpose with the old 235mm: red for the agency's s-05-06 (273mm) and the editor's s-08-02 (276mm); restored, green. Its
  first form measured before the PDF was made and left the page in the screen's look, so the PDF printed dark: seen on reading the
  PDF, moved after it, the PDF read again (editor, pages 7 and 8: 08-02's picture on one page with the start of its list).
  **Added in batch D,** each broken on purpose once and seen red, then restored (`build.mjs` compared identical): the line "Opened in
  the run" in a guide (the line let through: red for all four guides); two stages in a row with nothing for the reader, each with its
  own heading (the grouping turned off: red for the creator, the editor and the client); "The Production Line in ten steps" longer
  than a page (its lines spaced out: red, 316mm, all four); a list's highest number wider than its list's room (the contents' old
  22px: red for the agency, "13." needs 29px, and the client, "11.").
