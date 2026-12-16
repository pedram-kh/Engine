# Leaving with changes not saved

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The editor saves by itself. If a change could not be saved (the connection dropped, say) and you leave the page, this box stops you first, so nothing is lost without asking.

**How to get there.** The script editor (05-06): type, lose the connection, then leave the page (another step, the menu, Back).

**In this picture.** Ada typed ", by the window" in the setting of Mira's script while the connection was down, then pressed the step Creators. (For the picture, the saving was blocked in this page only.)

**The usual order.** Stay, or Try saving again once the connection is back. Leave only if the change does not matter.

![Leaving with changes not saved](12-agency-scripts-leave.png)

## The numbers

1. **Leave and lose changes**: Leaves the page; what could not be saved is lost. Next: The page you were going to opens; the script keeps what was saved before.
2. **Try saving again**: Tries to save what is waiting once more. Next: If it saves, the page you were going to opens; if not, the box stays.
3. **Stay**: Closes the box and stays in the editor, with the change still waiting. A click outside the box does not close it. Next: The editor, as before; the part that could not be saved reads "Could not save", with Retry.

## Not shown in this picture

- Closing the browser tab or reloading with a change not yet saved: the browser asks first, in its own words, instead of this box.

Read from: apps/main/src/modules/strategy/components/ScriptsLeaveDialog.vue, strategy/components/ScriptsStep.vue (the leave guard), core/i18n/locales/en/app.json (app.strategy.scripts.leave). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
