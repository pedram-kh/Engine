# Marking a step complete

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Each of the first three steps is marked complete by hand, with the bar above it. When something looks unfinished, this box says what, and the step can still be marked. Concepts are complete by themselves, when the client has approved every concept of the market.

**How to get there.** A strategy step → Mark as complete, in the bar above the step.

**In this picture.** USPs, with three USPs: the box warns "3 USPs so far; at least 4 are recommended". It is shown and not confirmed: the step stays "In progress".

**The usual order.** Read the warnings; Cancel and finish the step; or mark it complete anyway if the client agreed to fewer.

![Marking a step complete](15-agency-mark-complete.png)

## The numbers

1. **Cancel**: Closes the box. The step stays "In progress". Next: The step is as before.
2. **Mark as complete anyway**: Marks the step complete with your name and the date. It locks nothing: the USPs can still be changed. Reopen in the same bar takes it back; it also reopens by itself if the step's last item is removed. Next: The bar reads "Complete" and "Marked complete by Ada Admin" with the date; the step shows a tick; the step's line on the wave's tracker (stage 02) moves with it. Nobody is told.

## Not shown in this picture

- Nothing to warn about (Personas with two or more, a matrix with every cell set): the step is marked at once, with no box.
- An empty step: "Nothing to mark yet" and, for USPs, "Add at least one USP before marking this step as complete.", with only Close.
- The other warnings: "n personas in this market; at least 2 are recommended" and "n of 9 cells are not set."

Read from: apps/main/src/modules/strategy/components/StepCompletionBar.vue, strategy/components/StrategyConfirmDialog.vue, apps/api/app/Modules/Strategy/Services/CompletionService.php, apps/api/app/Modules/Strategy/Support/StrategyTrackerSync.php, core/i18n/locales/en/app.json (app.strategy.completion). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
