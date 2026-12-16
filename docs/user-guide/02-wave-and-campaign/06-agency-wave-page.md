# The wave's page and its tracker

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The agency's team: an admin, a manager or a staff member. Edit, the stream menus, Remove and Add step are for an admin or a manager. An editor does not see this page.

**What it is for.** One page for the wave: its details, the doors to its strategy, editing and deliverables, and its tracker, the list of every step of the work with an owner, dates and a status, in three streams: UGC video, Statics and Stills.

**How to get there.** Brand → Waves → the wave (02-01), or the wave on its campaign (02-05).

**In this picture.** The wave is planned: each of its 24 steps has an owner (Ada, Max, Sam, or the client) and dates. The kick-off call is done. The shot list of the stills is two days late, so Stills reads "Delayed" and the wave "At risk · 1 stream delayed". The strategy has not started.

**The usual order.** Check the pill at the top and the three stream cards; then work in the list of steps: tick a step when it is done, press an owner or a date to change them (02-07). "Mine" shows your own steps.

## Picture a: The wave

![The wave's page and its tracker, picture a](06a-agency-wave-page.png)

1. **Back to brand**: Back to the brand's page (02-01). Next: The brand's page opens (02-01).
2. **Strategy & Scripts**: The wave's strategy: selling points, personas, the messaging matrix, concepts, creators and scripts (stage 03 on). Next: The strategy opens at its first step not done (stage 03).
3. **Editing**: The editing of the wave's videos (stage 08). Next: The wave's editing page opens (stage 08).
4. **Deliverables**: The wave's finished ads, as they go to the client (stage 09). Next: The wave's deliverables page opens (stages 08 and 09).
5. **Progress**: The whole wave at a glance (stage 10). Next: The wave's progress page opens (stage 10).
6. **Edit**: Changes the wave's name, go-live date, markets and campaign. Next: The Edit wave window opens: the same as New wave (02-02, 02-03), with Save changes. Who: An admin or a manager.
7. **Oatvane**: The brand's page (02-01). Next: The brand's page opens (02-01).
8. **Countries in Slovakia**: Lists the countries of the market. Next: A small list opens; Escape or a click outside closes it.
9. **Oatvane Spring campaign**: The wave's campaign: its creators and its board (02-05, 02-09). Next: The campaign's page opens, on Overview.

## Picture b: Its three streams and its steps

![The wave's page and its tracker, picture b](06b-agency-wave-page.png)

10. **All**: Shows every step. Next: The list shows every stream again.
11. **UGC**: Shows the UGC video steps only; Statics and Stills do the same for theirs. Next: The list shows that stream only; the stream cards above stay as they are.
12. **Mine**: Shows only the steps you own. Next: With no step of yours, the list says "No steps match this filter."
13. **Show**: Shows the finished steps of the stream, folded away in the line beside it; Hide folds them again. Next: The finished steps appear above the open ones, ticked; the button then reads Hide.
14. **Tick**: Marks the step done, at once; ticking a done step opens it again. Every member can tick. Next: For USPs, Personas, Messaging matrix and Concepts, the strategy says when they are done: ticking one before that asks first (02-08).
15. **Owner**: Who does the step: a member of the team, or the client. Next: The step window opens (02-07).
16. **Dates**: When the step starts and when it is due. "Today" and "Tomorrow" are written out. Next: The step window opens (02-07).
17. **Step menu**: Edit (the step window, 02-07) and, for an admin or a manager, Remove: it asks first, "This cannot be undone." The six strategy steps cannot be removed. Next: A small menu opens with Edit (and Remove, where it applies).
18. **Actions for Statics**: Remove stream: takes Statics and its steps off the wave, after a question ("This cannot be undone."). UGC video cannot be removed. Next: A small menu opens with Remove stream. Who: An admin or a manager.
19. **+ Add step to a stream**: Adds a step of your own to a stream. Next: The step window opens, titled "Add step". Who: An admin or a manager.

## Also on this screen

- **Statics and Stills**: Show the steps of that stream only.
- **Actions for Stills**: The same menu as for Statics.
- **The other rows**: The same tick, owner, dates and menu as the first row.

## Not shown in these pictures

- The other 10 open UGC video steps are left out of this picture: each row has the same tick, owner, date, status and menu.
- The other 3 Statics steps are left out of this picture: the same controls.
- The other 4 Stills steps are left out of this picture: the same controls.
- On track: with no open step past its date, the pill reads "On track" and the stream cards "On track".
- A removed stream: "+ Add stream" appears beside "+ Add step to a stream", to put it back.
- Strategy rows set by hand: a row ticked done before its strategy step shows "Set by hand · the step says …".
- A staff member: no Edit, no stream menus, no Remove and no Add step.

Opened in the run, to check that they still open, and closed again: 6, 8, 17, 18, 19, "Actions for Stills".

Read from: apps/main/src/modules/waves/pages/WaveDetailPage.vue, waves/components/WaveTrackerSection.vue, waves/components/WaveStepsPanel.vue, waves/components/WaveStreamCard.vue, waves/components/MarketCountriesInfo.vue, waves/trackerFormat.ts, apps/api/app/Modules/Waves/Http/Controllers/WaveTrackerController.php, Steps/WaveTrackerCalculator.php, Services/WaveStepService.php, core/i18n/locales/en/app.json (app.waves.tracker), WaveDetailPage.spec.ts, WaveTrackerSection.spec.ts, WaveStepsPanel.spec.ts, WaveStreamCard.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
