# Reviewing the footage

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member.

**What it is for.** Every clip the creator sent, beside what the script asked for at that place ("As sent"). Each clip is played, then approved or sent back with a note. When every clip is approved, the footage is approved, and the editing can start (stage 08).

**How to get there.** Strategy & Scripts → step "Creators" → "Review footage" on the creator's card; or the board → the creator's card → Detail → Review footage (07-12).

**In this picture.** Mira submitted her footage: seven clips, one for each hook and line. None is reviewed yet: "0 of 7 approved", every clip "To review".

**The usual order.** Play each clip; Approve it, or "Ask to re-film" with what to change; use the filters to see what is left.

![Reviewing the footage](11-agency-footage-review.png)

## The numbers

1. **Close**: Closes the window. Every answer is saved the moment it is given. Next: The creators step, as before.
2. **All sections**: Shows every hook, line and B-roll shot (as here). Next: The list shows them all.
3. **Amended by creator**: Only the clips where the creator wrote a note (she said it differently). Next: The list shows only those.
4. **Needs re-film**: Only the clips sent back for a new take. Next: The list shows only those.
5. **Unreviewed**: Only the clips not answered yet. Next: The list shows only those.
6. **Play**: Plays the clip here. Next: The clip plays in its place. A file the browser cannot play says "This browser can't play this clip. Download it."
7. **Approve**: Approves this clip. Next: The clip reads "Approved" and the count goes up. With the last one: "All clips are approved."; Mira is told (in the app and by push) and the job goes to the editors (stage 08).
8. **Ask to re-film**: Sends this clip back for a new take, with what should change. Next: A box "Ask to re-film" asks "What should change?"; Send request tells Mira (in the app and by push) and the clip reads "Re-film asked".
9. **Download**: Downloads the clip as she sent it. Next: The file is saved by the browser.

## Not shown in this picture

- Hooks B and C and the four lines are left out of this picture: each looks the same as Hook A, with its clip, Play, Approve, Ask to re-film and Download.
- Approved and asked again: a re-film on an approved clip warns first: "This clip is approved. If you ask for a new take, the footage is no longer approved until you approve it again."
- Editing started: then a re-film can no longer be asked here ("Editing has started on this footage, so a re-film can no longer be asked here.").
- Extra files: the creator's extra files, per script, under the clips ("Script 1: 2 files") with Show or Play.

Opened in the run, to check that they still open, and closed again: 8 (of these, 8 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/strategy/components/FootageReviewDialog.vue (FootageExtrasReview.vue by its strings only), strategy/components/WaveCreatorCard.vue (the footage line), core/i18n/locales/en/app.json (app.strategy.footage), apps/api/app/Modules/Strategy/Footage/FootageReviewService.php (approve, refilm), Policies/WaveStrategyPolicy.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
