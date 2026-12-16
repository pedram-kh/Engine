# Progress: where the wave is

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. A staff member sees the same page; where the next thing to do is an admin's or a manager's, the bar says so. An editor does not see it.

**What it is for.** One picture of the whole wave: the steps from the strategy to the approved ads, where the wave is now, whose turn it is, and every round of changes, the agency's (inner curves) and the client's (outer curves).

**How to get there.** Brand → the wave (02-06) → Progress.

**In this picture.** Oatvane Spring at the end of the story (stages 08 and 09): every step is done and the bar says "Every ad of this wave is approved by the client." Mira Novak is the wave's one agreed creator, so each step counts "1 of 1". Ada sent one of her ads back to Edna once (agency round 1, the inner curve from Agency review back to Editing), and Oatvane asked for one change (client round 1, the outer curve from Client review back to Editing). The strategy step has nothing left open: Ada marked its parts complete in stage 07, once Oatvane had approved.

**The usual order.** Read the bar at the top first: while something waits, it names the next thing to do and has a button that opens the page for it. Then point at an "i" to read what happened in a round (10-02).

![Progress: where the wave is](01-agency-progress.png)

## The numbers

1. **Back to the wave**: Back to the wave page. Next: The wave page opens (02-06).
2. **Agency round 1 (the "i" of the inner curve)**: An "i" on an inner curve: a round in which the agency sent ads back to the editor. Pointing at it, or pressing it, shows what happened in that round. Next: A pop-up tells the round, step by step (10-02). A click pins it; Escape or a click elsewhere closes it.
3. **Client round 1 (the "i" of the outer curve)**: An "i" on an outer curve: a round in which the client asked for changes on ads it reviewed. Next: A pop-up tells the round, step by step (10-02).

## Not shown in this picture

- While something waits: the bar reads "Next:" and what, for example "the client is reviewing 3 ads.", with a button such as "Open the batch"; other waiting things follow under "Also waiting:".
- Early in a wave: the steps not reached yet have a grey dot (the key under the card says so), the step the wave is at has an amber one, and no curve is drawn until a round of changes.
- More rounds than fit: the oldest are folded into "+ N earlier rounds", a button with the same kind of pop-up.
- A round still open: its curve and its "i" are amber, and the step says "Round 1 open" and whose turn it is.
- A staff member: the bar adds "An admin or a manager does this." where the next thing is theirs.

Read from: apps/main/src/modules/editing/pages/WaveProgressPage.vue, editing/progress/ProgressNextBar.vue, editing/progress/ProgressRail.vue, editing/progress/ProgressRoundInfo.vue, editing/progress/ProgressRoundStory.vue, editing/progress/progressView.ts and progressCurves.ts, core/i18n/locales/en/app.json (app.editing.progress), apps/api/app/Modules/Editing/Progress/WaveProgressPicture.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
