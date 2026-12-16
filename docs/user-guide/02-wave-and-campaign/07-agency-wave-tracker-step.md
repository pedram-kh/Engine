# A step of the tracker

Reader: the agency · computer width (1600)

**Who uses it.** Every member of the agency's team; the name and the stream only for an admin or a manager.

**What it is for.** Who does a step and when, and how far it is.

**How to get there.** The wave page (02-06): press the owner or the date of a step, or its menu → Edit.

**In this picture.** The shot list of the stills, Max's: in progress, and two days late.

**The usual order.** Change the owner or the dates, then Save changes.

![A step of the tracker](07-agency-wave-tracker-step.png)

## The numbers

1. **Step name**: The name of the step. Strategy steps can be renamed too. Next: Empty, the window says "Enter a step name." Who: An admin or a manager; the others see the name only.
2. **Stream**: Moves the step to the end of another stream. Next: A list of the streams on the wave opens. Who: An admin or a manager; not on the six strategy steps.
3. **Owner**: Unassigned, Client, or a member of the team. Next: A list opens: Unassigned, Client, then the members of the team.
4. **Status**: Not started, In progress or Done. The list of steps adds "Up next", "Due today" and "Delayed" from the dates. Next: Done for USPs, Personas, Messaging matrix or Concepts before the strategy is: the window asks first (02-08).
5. **Start date**: The day the work starts. Next: Type the date, or pick it in the calendar that opens.
6. **Due date**: The day it is due. Once it has passed while the step is open, the step and its stream read "Delayed", and the wave "At risk". Next: Before the start date, the window says "The due date cannot be before the start date."
7. **Cancel**: Closes the window. Nothing is saved. Next: The wave page is as before.
8. **Save changes**: Saves what you changed, and only that. Next: The window closes; the row shows the change.

## Not shown in this picture

- Add step: the same window from "+ Add step to a stream", without Status, titled "Add step".
- Errors: "The owner must be an active member of this agency, or Client." and "Your role cannot make this change."

Opened in the run, to check that they still open, and closed again: 2, 3, 4.

Read from: apps/main/src/modules/waves/components/WaveStepDialog.vue, waves/components/WaveStepsPanel.vue, waves/components/WaveTrackerSection.vue, apps/api/app/Modules/Waves/Http/Controllers/WaveStepController.php, Services/WaveStepService.php, core/i18n/locales/en/app.json (app.waves.tracker.dialog), WaveTrackerSection.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
