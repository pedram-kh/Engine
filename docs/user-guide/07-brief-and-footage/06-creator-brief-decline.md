# Declining a job, on the phone

Reader: the creator · phone width (390); the app shows the same screen

**Who uses it.** The creator the brief was sent to, until she has submitted her footage.

**What it is for.** If she cannot do the job after all, the creator turns it down from her brief, with her reason. A second step asks once more; then she is off the job and the agency is told.

**How to get there.** Her brief (07-05) → "Decline this job" under "I have read it".

**In this picture.** Mira has opened the box and typed a reason. Nothing is sent: she has not pressed Continue, and in the example she never declines.

**The usual order.** Write why; Continue; read what happens and press "Yes, decline", or Back.

![Declining a job, on the phone](06-creator-brief-decline.png)

## The numbers

1. **Your reason**: Why she declines. Needed; the agency reads it. Next: Kept with the decline; the agency sees it on her card ("Reason: …").
2. **Cancel**: Closes the box; nothing is sent. Next: The brief, as before.
3. **Continue**: Goes to the second step. With no reason, the field says "Please give a reason." instead. Next: The box asks "Are you sure?": "The agency is told and you are taken off this job. This cannot be undone." with Back and "Yes, decline". "Yes, decline" closes the box; the brief then says "You declined this brief." and the agency is told in the app (the person who sent the brief).

## Not shown in this picture

- The second step ("Are you sure?") with Back and "Yes, decline": described under Continue.
- After the footage is submitted, "Decline this job" is gone; a late decline is refused: "You already submitted your footage, so you can no longer decline."

Read from: apps/main/src/modules/creators/pages/CreatorBriefPage.vue (the decline box), creators/footage/footageLogic.ts (declineAllowed), core/i18n/locales/en/creator.json (creator.ui.brief.decline), apps/api/app/Modules/Strategy/Handoff/HandoffCreatorService.php (decline). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
