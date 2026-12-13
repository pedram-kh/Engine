# PL-8X plan: the wave Progress view

**Date:** 2026-12-13. **Branch:** `pl`, tip `b6a936ec`. **Status:** RULED 2026-12-13 (§R, at the end; where §R and the text above it differ, §R wins).
**Inputs:** Pedram's agreement of 2026-12-12 ("sketch E"), `docs/design/wave-progress-sketch.html`, `pl-8x-inventory.md` (citations live there).
**PROD-DATA RISK: NONE.** One new read route that writes nothing. No migration, no new table, no column, no data command, no scheduled job. Every fact the view shows is already stored (inventory §3, §5).
**Flag:** none of its own; it rides on `editing_enabled` (§6, Q5).

---

## 1. What is built

1. A **Progress** button on the wave page, and a page `/brands/{brand}/waves/{wave}/progress` with the Next bar, the eight steps, the curves and the pop-ups.
2. One read route that returns the whole picture.
3. The fix of tech-debt 189.

Not built: any change to the tracker, to the health pill or to the progress segments; durations; a bell; anything in the portal or for the editor.

---

## 2. The rules

### 2.1 Who counts

Creators who are still in the wave: the derived status is not `declined`, and the brief is not declined. Retired ads, jobs whose script left the brief, and withdrawn batches never count.

### 2.2 The steps

| Step          | Not started                  | Done                                                               | Count shown                                      |
| ------------- | ---------------------------- | ------------------------------------------------------------------ | ------------------------------------------------ |
| Strategy      | no part started              | USPs, personas, matrix, concepts and creators all done             | "4 of 5 parts done"                              |
| Scripts       | no live script               | every counting creator has one and all are approved                | "5 of 6 approved", "1 creator has no script yet" |
| Filming       | no brief sent                | every counting creator has submitted footage                       | "4 of 6 creators uploaded"                       |
| Footage       | nothing submitted            | every counting creator's footage is approved                       | "3 of 6 approved", "1 creator is filming again"  |
| Editing       | no job                       | every counting creator has jobs, all sent for review at least once | "12 of 18 ads made", "1 ad is back here"         |
| Agency review | no job sent for review       | every ad passed the agency and no agency round is open             | "15 of 18 approved", and the rounds              |
| Client review | no ad is with the client     | the client approved every ad that counts                           | "15 of 18 approved", and the rounds              |
| Approved      | no ad approved by the client | the same as Client review done                                     | "17 of 18 ads in the library"                    |

"18 ads" is the number known now. While a creator has no editing job their ads are not known, and the line says "2 creators have no ads yet" instead of guessing.

The sketch writes "approved by the client" beside Strategy. Three of its five parts are marked complete by the agency, so the view says "5 of 5 parts done".

### 2.3 Which step is amber

- **Work sent back by a review belongs to that review.** Editing is done once every job was sent for review; after that it only shows "1 ad is back here". This is what the sketch draws.
- **Amber is the earliest step that is not done.** One amber dot, always. Approved is grey or green.
- Steps after the amber one keep a grey dot but show their count, and an open round is always amber and dashed with its line beside the step, wherever the amber dot is.
- **An ad in an open client round stays "approved by the agency"** in the Agency review count; its new version is part of the client's round. If the agency sends that new version back, an agency round opens and Agency review turns amber.
- When the hook words of an approved ad change, the ad waits for the agency again: Agency review turns amber, with no curve.

### 2.4 The rounds

- **Agency round n** of the wave: the nth agency round of every job, put together. **Client round n**: the nth sending with changes of every batch, put together (Q1).
- A round is open while any of its parts is open. Parts are listed by creator (agency) or by batch (client) when there is more than one.
- An agency round of a part closes when every ad sent back was decided again. A client round of a part closes when the batch was sent again, or when all its changed ads left the script.
- A sending the client approved whole makes no curve. A withdrawn batch makes none.
- A pop-up lists **only what is stored as having happened**, then, for an open round, the step that is being waited for (marked), then what is left (grey), as in the sketch.
- A round opened by a script change says "The script changed", without a number of ads: the number is not stored (Q8).

### 2.5 The Next bar

It looks for work that waits for the agency, starting at the end of the loop, because that is closest to done:

| Order | What waits                                       | Button                       |
| ----- | ------------------------------------------------ | ---------------------------- |
| 1     | The client's feedback is not with the editor yet | Send to editor               |
| 2     | New versions in a client round                   | Review 3 ads                 |
| 3     | A batch is ready to go again                     | Send again                   |
| 4     | Approved ads in no batch                         | Send to client               |
| 5     | Ads wait for the agency's review                 | Review 3 ads                 |
| 6     | A job has no editor                              | Assign an editor             |
| 7     | Footage waits for review                         | Review footage               |
| 8     | A creator is ready for the brief                 | Send the brief               |
| 9     | Scripts or strategy are not done                 | Open scripts / Open strategy |

The first one found is the main line with the button; up to two others stand below it as plain links. With nothing for the agency, the bar says whose turn it is: the client, the editor or the creator, with "Open the batch" where there is one. All approved: "Every ad of this wave is approved."

- **The button opens the page where the action is; it does not act from here** (Q6).
- "Send to editor", "Send again", "Send to client" and "Send the brief" are for admins and managers. Staff read "An admin or manager sends this to the editor" and get "Open the batch".
- The words for a batch come from `ClientAdBatchProgress::forAgency()`, so this bar and the batch page cannot disagree.

### 2.6 Names

In a pop-up: creator names and batch names, because the story cannot be read without them. People are roles only: "Agency", "Editor", "Client". No editor's name, no client person's name, no note, no comment, no file name. An erased creator reads as on the other editing pages.

---

## 3. The read route

`GET /api/v1/agencies/{agency}/brands/{brand}/waves/{wave}/progress`, name `wave-progress.show`.

- **Where:** `app/Modules/Editing/Progress/`: one class that reads the rows (`WaveProgressFacts`), one pure class that decides steps, rounds and Next from them with no database (`WaveProgressPicture`), one controller. The Waves module stays free of Strategy and Editing.
- **Order of checks:** flag off → 404 `not_found` before any read; brand and wave inside the agency, else the same 404; admin, manager or staff, else refused. The editor gets the wall's 404: class `agency_editor_refused` in `route-classes.php`, and the name is not added to `EditorWall::ALLOWED`.
- **It writes nothing.** In particular it never creates the ad rows that the editor's page creates.
- **The answer** holds codes, counts, ids, dates, creator names and batch names. The words are made on the screen, in the reader's language.

```
steps:  [{ key, state: not_started|in_progress|done, current: bool, done, total, lines: [{ code, n }] }]
rounds: [{ loop: agency|client, number, state: open|closed, waiting_for: agency|editor|client|null,
           parts: [{ creator?, batch?, events: [{ code, n?, at?, sending? }] }] }]
next:   { main: { code, n?, creator?, batch?, target }, also: [ … up to 2 ] }
```

**Cost, counted from the code and not measured:** about **30 queries** for a wave with 6 creators and 3 client rounds, plus what every agency request already costs (sign-in, agency, brand, wave, flags).

| Group                                                                         | Queries |
| ----------------------------------------------------------------------------- | ------- |
| Strategy: markets, completion marks, USPs, personas, matrix, concepts         | 6       |
| Creators: slots, campaign, applications, assignments, client answers          | 5       |
| Scripts, briefs, footage                                                      | 3       |
| Editing: jobs, ads, the script versions in one read, rounds, agency decisions | 5       |
| Client: batches, items, submissions, client decisions                         | 4       |
| The batch words (`ClientAdBatchProgress`)                                     | 5       |
| Creator names, "does the brand have people"                                   | 2       |

**The number must not grow with creators, jobs, batches or rounds.** A test counts it for 1 creator with no round and for 6 creators with 3 client rounds and demands the same number. This is why `EditingAds::view()` is not used as it is (one query per job).

---

## 4. The screen

### 4.1 Parts

`web:editing/pages/WaveProgressPage.vue`, with `ProgressNextBar`, `ProgressRail` (steps and curves), `ProgressRoundInfo` (the "i" and its pop-up), and `progressCurves.ts` (pure: numbers in, curves out). The page header has a back arrow to the wave.

On the wave page: **Progress** beside Strategy & Scripts and Editing, drawn as a list of zero or one, so with the flag off nothing is added, not even an empty comment. Deliverables is not on the wave page today; the plan adds it in the same way (Q7).

### 4.2 The curves

- The steps are a real ordered list, readable without the picture. The curves are one drawing behind it, hidden from screen readers.
- Curves are drawn from the **measured** height of each row, not from fixed numbers, because a long translation or a second line makes a row taller.
- Every curve ends at Editing. Agency curves start at Agency review, 40 px wide, 30 more for each round. Client curves start at Client review, outside the agency ones, 40 more for each round.
- **The sketch's spacing is too tight.** Checked with a small script outside the repository: with four agency rounds and one client round, the client's curve passes 11.5 px from the centre of an "i" whose radius is 11; when Client review has a second line, it runs under the "i" (3.8 px). The gap between the two groups is therefore worked out from the row heights, with at least 14 px from any "i". The rail moves about 10 px to the right to make room.
- **Five curves in the whole picture** (Q9). The oldest closed rounds fold first into "+ 2 earlier rounds", which opens their stories in one pop-up. An open round never folds. No round: no curve, one plain column.

### 4.3 The pop-up

- Opens on pointing, on focus, and on click or tap. A click pins it; a second click, a click elsewhere or Escape closes it. Escape keeps the focus on the "i". One pop-up at a time.
- It may be pointed at without closing, so its text can be read.
- It stands **above the row of its own step**, so that step and its line stay visible. It can cover rows above it, as in the sketch. Long stories scroll inside it.
- The "i" is a real button, 24 px, named for a screen reader ("Client round 2, open"). Tab order is top to bottom, agency rounds before client rounds.
- Colour is never the only sign: done has a tick, amber has a ring, an open curve is dashed, and the state is written.

### 4.4 Widths

1600 and 1280 px are designed for and checked. The picture needs about 640 px, so it fits beside the side menu at both. At 390 px the agency shell leaves about 110 px: the picture scrolls sideways inside its card and the Next bar wraps. Nothing more is done there; the shell is not touched.

### 4.5 Words

About 60 new strings in 24 locales, machine-written, with plural forms.

---

## 5. Living with the existing tracker

| Option                                                                             | Costs                     | Breaks                                                                                                                                                                                            |
| ---------------------------------------------------------------------------------- | ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **(a) New page; the tracker stays as it is. Recommended**                          | Nothing beyond this plan  | Nothing. Two places speak about progress: "Client approval" in the hand-ticked table can say "to do" while the new page says approved                                                             |
| (b) The view replaces the segments and the health pill; the hand-ticked steps stay | About half a session more | The segments are also on the Brand page. Health reads due dates and the new view has none, so "At risk" would be lost. Pinned tests of PL-1 to PL-3 and the "flag off is identical" proofs change |
| (c) The hand-ticked steps are retired                                              | A chunk of its own        | Owners, due dates, Statics, Stills and the agency's own steps exist nowhere else and would be lost. It touches data of real users                                                                 |

**Recommendation: (a).** It loses nothing and can be judged in the walk. Once Pedram has used the view, the next question is whether the system should tick the video steps from "Footage received" to "Client approval" itself (six steps; PL-1 ruling T4 planned it). That is another chunk.

The baselines stay: the agency walk opens no wave page. The new route is listed in `new-routes.mjs` with its flag-off proof.

---

## 6. The flag

**Recommendation: no own flag; ride on `editing_enabled`.**

- The loop this view explains begins with editing. With only Strategy on, the page would be one step, which the segments already show.
- Because each flag needs the one before, `editing_enabled` means the first six steps are all on. Only two pictures exist: **six steps** with client review off (the last step is Agency review, and Client review and Approved are not drawn), and **eight** with it on. Riding on `waves_enabled` would mean six partial pictures to build and test.
- Production runs no PL code and its flags are off, so nothing is switched on there by a deploy. On staging the button appears with the deploy wherever editing is already on.
- A page reads `features.editing` and `features.client_ad_review`, which exist. With the flag off: no button, no node, no request; the address leaves for the wave.

The other way is an own flag `wave_progress_enabled`: one more switch for Pedram, one more key on `/me`, and the Strategy folder before the push.

---

## 7. Tech-debt 189

- `AdThumb.vue` keeps its size, its placeholder and its test names, and draws the picture with `drawSignedImage` instead of an `<img>`. All seven uses are fixed by that one file. The picture is then no longer loaded lazily; on a page with many ads that is to be looked at in the browser.
- The four players that write the **play** link into the page (`DeliverablesView`, `AdCard`, `EditingClipTile`, `ReviewPlayer` without `scriptedSrc`) set it by script with `setMediaSrc` (Q10). Without this, a test for "no signed link in the markup" passes only until somebody presses play.
- **Tests:** Vitest on each component with a signed-looking link: the markup holds none, with the positive control that the link did reach the drawing function. In the browser: `noSignedLink()` on Deliverables, the wave's Editing page, the agency's review page, and the editor's jobs, job, upload and revision pages, before and after play, with the picture seen to be drawn.
- Three specs that read the `<img>` address are changed to the new rule; this is said in the review.

---

## 8. Tests

**Pest, on SQLite and PostgreSQL by file**

- The pure picture: for each step not started, in progress and done, with its count; the amber rule; every Next line and its order; staff against manager.
- Every case of inventory §4, each with a positive control: creators at different steps; two batches at different points; a withdrawn batch; a retired ad; a removed creator; a declined and a not-selected creator (finding 3: the wave must reach Scripts done); no campaign; a late creator.
- The rounds: none; agency 1 and 2; client 1 and 2; an agency round inside a client round; a script-changed round; two creators in the same round, one closed and one open; a sending with no changes; hook words changed after approval.
- The route: flag off 404 with no read; client review off gives six steps; another agency, another brand and an unknown wave give the same 404; the editor gets 404; staff may read; **every table has the same rows before and after the GET**; the answer holds no editor name, client name, note, file name or link; the query number is equal for a small and a big wave.
- The Audit, Erasure and Tenancy folders before the push, as the rules say.

**Vitest**

- `progressCurves`: every mix of 0 to 5 curves at even and uneven row heights: no two "i" closer than 24 px, no curve closer than 14 px to another's "i"; folding; an open round never folds.
- The pop-up: pointing, focus, click, pin, second click, outside click, Escape, one at a time.
- The wave page with the flag off is the same as today, to the node; the page leaves before any request.

**Browser** (`apps/main/playwright/pl8x/`, its own throwaway database, run alone): one wave through the real product: no rounds; the agency sends ads back; new version; approved; sent to the client; changes; to the editor; new version; approved; sent again; a second client round, open, then approved. At each point it reads the amber step, the counts, the lines, the Next bar and the pop-up, and compares the Next bar with the batch page. Then keyboard only; 1600 and 1280 px; the pop-up does not touch its own step's row, measured. All browser specs of PL-8 run again, each alone.

`ci.yml` runs no PL-8 browser spec today. Adding PL-8X to it is proposed as part of this chunk; PL-8's own specs are a separate matter and are only named here.

**Break-reverts:** the creators-who-count rule; "sent back belongs to the review"; the amber rule; the flag check; the role check; the route's wall class; the single read of script versions (the query count goes red); the open round never folding; the curve gap; the pop-up's place; the Escape key; the thumbnail and each player.

---

## 9. Stages, size, the walk

**ONE build session**, backend and screen together, committed locally in steps, not pushed, then one walk by Pedram. Reason: no migration, one route, one page, and the rules can only be judged on the screen. Guess of the size, not a measurement: about 1,500 lines of product code and 2,500 of tests, smaller than PL-8 Session B. The risk of one session: CI sees the code only after the walk. It is lowered by running the new tests on PostgreSQL by file first. If the session runs long, the cut is after the backend, and it is said.

**The walk**

1. **The re-check of PL-8 first.** The file has **17 lines**, F1 to F17, not 24. PL-8 closes when they pass.
2. **Then the Progress view**, on the same database. F2, F5 and F8 move batches on, so the view's steps are written for the waves as they are **after** the re-check, or use their own waves.

**What the seed has:** one-creator waves with a batch that was just sent (a, g, j), submitted (b), with the editor (c), ready to go again (d), approved (e, f), with a retired ad (h), and two creators whose ads are free to send (k). "Scripts Wave 1" has creators with agency rounds.

**What the seed lacks, to be added as waves l to q:**

| Wave | What it shows                                                                              |
| ---- | ------------------------------------------------------------------------------------------ |
| l    | Six creators at different steps, plus one who declined and one not selected                |
| m    | The sketch's picture: two agency rounds closed, client round 1 closed, client round 2 open |
| n    | More than five rounds, so the oldest fold                                                  |
| o    | Two batches at different points, and one withdrawn                                         |
| p    | A round opened by a script change, and an agency round inside a client round               |
| q    | A wave just created, with nothing done                                                     |

They are built by the product's own calls, like a to k.

---

## 10. Open questions for Pedram

| No.     | Question                                                                                                             | Recommendation and reason                                                                                                                                          |
| ------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Q1**  | Rounds are stored per creator. One curve per round number for the whole wave, or one per creator and round?          | **One per round number**, with a line per creator or batch in the pop-up. Six creators would otherwise fill the five places at once. A closed curve can open again |
| **Q2**  | A creator added late sends the amber dot back to an early step, even while the client reviews others. Is that right? | **Yes.** It is the rule you gave, and it is true. The later steps still show their counts and the open round stays amber                                           |
| **Q3**  | The sketch has no place for "Creators". Inside Strategy, or a ninth step?                                            | **Inside Strategy**, as its fifth part. Eight steps stay eight, and it is already step 5 of that workspace                                                         |
| **Q4**  | The existing tracker: keep (a), replace the segments and health (b), or retire the hand-ticked steps (c)?            | **(a) keep.** Owners, due dates, Statics and Stills exist only there                                                                                               |
| **Q5**  | An own flag, or ride on an existing one?                                                                             | **Ride on `editing_enabled`.** The loop starts there, and it leaves two pictures to prove instead of many                                                          |
| **Q6**  | Does the button in the Next bar act at once, or open the page where the action is?                                   | **Open the page.** "Send to editor" takes a note per ad, and sending to a client should be seen before it is done                                                  |
| **Q7**  | The wave page has no Deliverables button today; it is on the Editing page. Add it beside Progress?                   | **Yes.** You expected it there, and it costs one button                                                                                                            |
| **Q8**  | A round that opened because a script changed: draw it as an agency curve?                                            | **Yes**, with the words "The script changed". The editor really has work again                                                                                     |
| **Q9**  | "After five curves": five in the whole picture, or five agency and five client?                                      | **Five in the whole picture.** It is what fits beside the steps at a laptop width                                                                                  |
| **Q10** | Tech-debt 189 names the thumbnails; the players write the play link too. Fix both?                                   | **Both.** Otherwise the promised test is true only until somebody presses play                                                                                     |

Settled in this plan unless you say otherwise: pop-ups name creators and batches but no person (§2.6); Strategy reads "5 of 5 parts done", not "approved by the client" (§2.2).

---

## R. Rulings (Pedram, 2026-12-13)

| No. | Question | Ruling                                                                                                                                                                                                                                                                                    |
| --- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| R1  | Q1       | One curve per round number for the whole wave. The pop-up names the creators the round touched.                                                                                                                                                                                           |
| R2  | Q2       | A creator added late may move the amber step back. The step's line says why ("1 creator still here").                                                                                                                                                                                     |
| R3  | Q3       | Creators sits inside Strategy. Eight steps.                                                                                                                                                                                                                                               |
| R4  | Q4       | The existing tracker stays as it is (a). The Progress view is a new page.                                                                                                                                                                                                                 |
| R5  | Q5       | No flag of its own. It follows the editing flag. With that flag off: no Progress button, no node, no request.                                                                                                                                                                             |
| R6  | Q6       | The Next button opens the page where the action is taken; it does not act at once.                                                                                                                                                                                                        |
| R7  | Q7       | A Deliverables button is added to the wave page, under the same flag as the Deliverables page itself.                                                                                                                                                                                     |
| R8  | Q8       | **CHANGED.** A script change draws NO curve. When hook words change and an approved ad returns to the agency's review, Agency review shows a line: "1 ad back in review: the hook words changed". A curve is drawn only when ads actually go back to the editor, which is a normal round. |
| R9  | Q9       | Five curves in total. The open round is always among those shown; the oldest fold into "+ earlier rounds", which opens a list.                                                                                                                                                            |
| R10 | Q10      | Tech-debt 189 is fixed for the video players as well as the thumbnails.                                                                                                                                                                                                                   |

Added by the reviewer:

| No. | Ruling                                                                                                                                                                                                                            |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| R11 | Strategy never says "approved by the client". It says what is true ("5 of 5 parts complete", or the count).                                                                                                                       |
| R12 | CI does not run the PL-8 browser specs. This chunk adds them (main and portal) and the new Progress spec to CI. If the E2E jobs' time limits do not allow it: say by how much and propose the split; no spec is dropped silently. |

### R.1 How R8 is applied to what the database stores

`editing_rounds` has a third kind of round, `script_changed`: the script got a NEW hook, so the editor has an ad to make that never
existed. Under R8 it draws no curve, because no ad went back. The work is not hidden: Editing says how many ads are still to be made
for the changed script. If the agency sends an ad back while such a round is open, ads did go back to the editor, and the round is drawn
like any other agency round. The numbers of the curves count only the rounds that are drawn.

### R.2 R13: Progress moves past an unfinished strategy mark (Pedram, 2026-12-13, after the build, before the walk)

This replaces the rule of §2.3 for the Strategy step; the text above stays as it was written.

- A step is "passed" for the Progress view when every creator who is still in the wave has moved beyond it in fact, whatever a hand-set
  mark says. An unmarked strategy part does not hold the amber step once the scripts exist and are approved.
- The unfinished mark is still shown, quietly, on the Strategy step: "2 parts not marked complete", a grey note, with no amber and no
  place in the Next bar.
- R2 stays: a creator who really has work at an earlier step (no script yet, no footage yet) still moves the amber step back.
- A wave where nothing later has started and the strategy is unfinished still shows Strategy amber with "finish the strategy" (wave q).

**How it is applied.** Only Strategy has hand-set marks; every other step already counts facts, so only Strategy changes.

- A creator is beyond the script work when all their scripts are approved, or their brief was sent (a brief needs approved scripts).
- Once one creator is there, marks hold nothing any more. From then on Strategy waits only for a creator who is not agreed yet
  and is not beyond the script work either: amber, "1 creator still here", and the Next bar opens the creators, not the strategy.
- An agreed creator with no script yet has their work at Scripts, so the amber step goes back to Scripts, not to Strategy (R2).
- A passed Strategy step is green like a done one and keeps its true count ("1 of 5 parts complete") beside the grey note.
- The note counts every part that is not complete. Concepts and creators have no hand-set mark (they follow approvals), but an
  unfinished one is counted in the same note, so that the count and the note add up.
  Only while unagreed creators hold Strategy are they left out of the note: "N creators still here" says it.

---

## R.X. Rulings from Pedram's walk of 2026-12-13

Pedram walked the 17 PL-8 fixes and the Progress view on 2026-12-13. Every step passed, so **PL-8 is closed** (re-check passed, CI run
49056891421 green at `b6a936ec`). These are the findings of that walk and the improvements Pedram agreed. The letters are the ones of the
work order. Where a ruling here differs from the text above, the ruling wins.

**PROD-DATA RISK for this part: NONE for existing data.** One new migration for R.X.5: two nullable columns with no default on
`client_ad_batches`, a table that holds no staging and no production row (PL-8 is pushed, not deployed). Schema only, `lock_timeout`
first, rehearsed up, down, up on PostgreSQL 16, 17 and 18. R.X.9 and R.X.10 need no migration. No data command, no scheduled job.

### Agency and editor

- **R.X.1 (1).** A revision round gets a button near its title, "Job brief and files", to the job page. While a round is open the job
  page says at the top "Changes requested: open round N".
- **R.X.2 (2).** After "Send to editor" is pressed, the page scrolls to the first note box and the cursor is in it.
- **R.X.3 (3).** "Sent to the client in <batch>" on the review page becomes a small button in the app's style: "Open batch <name>".
- **R.X.4 (4).** The "This wave" and "Client batches" cards get the normal gap (tech-debt 190).
- **R.X.5 (5).** After "Send again" the batch page says "Sent again <date> by <name>", the current sending's (tech-debt 191).
- **R.X.6 (6).** A second sending shows in the steps row, "Sent · sending 2", and in the status, "Waiting for the client · sending 2".
- **R.X.7 (A).** "Preview as client" shows what the brand will see: the ads play, the agency's message is where the client sees it, and a
  missing name reads "(no name yet)". `apps/main` still does not import from `apps/portal`.
- **R.X.8 (B).** In the Ad library each wave is a section that folds: the newest open, the others closed with their count, a wave's
  creators side by side, one "Download all" when a wave has one creator. The client's Library tab folds the same way.
- **R.X.9 (C).** The editor ticks the client's comments as done, as the agency's. The editor and the agency see the tick. The client never
  receives it, in any answer.
- **R.X.10 (E).** The editor may reply under a client's comment. The reply goes to the agency only: stored as internal, shown to the
  agency marked "Internal" under the client's comment, never delivered to the client, and the editor still sees no client name. Not built
  if it would weaken the one comment scope class.

- **R.X.19 (follow-up to E, the same day).** The agency can answer the editor's question. PROD-DATA RISK: **NONE**, and no migration: the
  answer is one more internal row under the client's comment, and the bell's extra ids are in its JSON.
  - Two actions that do not look alike: "Reply to the brand" (as today) and "Answer the editor · the client never sees this", with the lock
    mark and the internal colour, inside the internal frame. Its box says who will read it before anything is typed.
  - Stored as internal, shown to the editor under their question, in no client answer; the editor gets no client name with it. Both are in
    the canary (comments and names).
  - Offered where the editor has asked, while a question or an answer still stands there, and while the round takes replies. Not on a comment
    the editor was never sent, and not where nothing was asked. This reading of "answer" is the implementing agent's, to be confirmed.
  - The bell of a question opens the batch's ad with the question in view. Each client comment has its own bell, so an unread bell about
    another reply of the job no longer swallows it. The editor's bell for an answer opens the round on that ad and that comment.
  - The editor's bell never names a batch (an editor is never told of one). The one comment scope class is unchanged.

### Portal

- **R.X.11 (D).** Home shows the first three "Review N ads" cards and a line "Show all N".
- **R.X.12 (K).** The Ads list has three headings with counts: "To review", "With your agency", "Approved". The last two are folded.

### The Progress view

- **R.X.13 (F).** A pop-up opens in the free space right of the steps, joined to its "i" by a thin line. No step and no step's line is
  covered, at 1600 and at a laptop width. This replaces §4.3's "above the i".
- **R.X.14 (G).** A third state, "in progress": a step after the amber one that already has work gets a green outline and a legend entry.
- **R.X.15 (H).** One line per step, counted over the creators in the wave: "5 of 6 creators have an approved script · Lola has no script
  yet". One or two creators held at a step are named; more are counted.
- **R.X.16 (I).** When the wave has moved past Strategy, only the grey line about the parts is shown, not the count beside it as well.
- **R.X.17 (J).** The Next bar leads with the action at the amber step. Everything else goes under "Also waiting", the newest work last.
  This replaces the order of §2.5.

### The walk tooling

- **R.X.18 (7).** WALK.txt named a wrong job for the job page check. It is corrected and gets one line per item above.
