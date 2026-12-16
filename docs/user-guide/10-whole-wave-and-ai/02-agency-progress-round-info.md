# Progress: what happened in a round

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member.

**What it is for.** The story of one round of changes, in the order it happened: who sent what back, when the editor uploaded new versions, and who approved them.

**How to get there.** Progress (10-01) → point at an "i", or press it.

**In this picture.** Client round 1, pinned open by a click, "Closed": in sending 1 Oatvane approved two of Mira Novak's ads and asked for one change; the agency sent that ad to the editor; the editor uploaded a new version; the agency approved the fix and sent it again to the client (sending 2), all on the same day.

**The usual order.** Read it, then press the "i" again, or Escape, to close it.

![Progress: what happened in a round](02-agency-progress-round-info.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Client round 1 (the "i" of the outer curve)**: The "i" pressed: its pop-up stays open while the mouse is elsewhere. Next: A second press, Escape, or a click elsewhere closes it. Only one pop-up is open at a time.

## Also on this screen

- **Agency round 1**: The "i" of the inner curve, with its own pop-up (10-01).
- **Back to the wave**: Back to the wave page (02-06).

## Not shown in this picture

- A round still open: the pop-up ends with what is still to do ("Editor makes a new version", "Agency reviews the new version", "Send again to the client").
- Several earlier rounds folded: "+ N earlier rounds" opens one pop-up with all of them.

Read from: apps/main/src/modules/editing/progress/ProgressRoundInfo.vue, editing/progress/ProgressRoundStory.vue, editing/progress/ProgressRail.vue, core/i18n/locales/en/app.json (app.editing.progress.event, .todo, .waiting). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
