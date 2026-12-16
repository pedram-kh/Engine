# A strategy step ticked too early

Reader: the agency · computer width (1600)

**Who uses it.** Every member of the agency's team who can tick a step.

**What it is for.** USPs, Personas, Messaging matrix and Concepts are done when their strategy step is. Ticking one of them before that asks first, and says how far the strategy really is.

**How to get there.** The wave page (02-06): tick USPs, Personas, Messaging matrix or Concepts, or set its Status to Done in the step window (02-07).

**In this picture.** Ada ticked Personas; the wave has no persona yet, for its one market.

**The usual order.** Cancel, and finish the strategy step instead (stage 03). Set anyway only when the work was done outside the app.

![A strategy step ticked too early](08-agency-wave-tracker-override.png)

## The numbers

1. **Cancel**: The row goes back as it was. Nothing is saved. Next: The window closes; the row is not ticked.
2. **Set anyway**: Sets the row to Done all the same. Next: The row shows "Set by hand · the step says Not started (0 of 1 market)", until the strategy catches up.

## Not shown in this picture

- Opening a done row again (untick) never asks.
- Creators and Scripts, the other two strategy steps, never ask.

Read from: apps/main/src/modules/waves/components/WaveConfirmDialog.vue, waves/components/WaveTrackerSection.vue, apps/api/app/Modules/Waves/Services/WaveStepService.php (applyStatus), Steps/WaveStrategyRowRules.php, core/i18n/locales/en/app.json (app.waves.tracker.incomplete, handSet), WaveTrackerSection.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
