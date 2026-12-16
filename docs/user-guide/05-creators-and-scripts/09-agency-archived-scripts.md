# Archived scripts

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** A script put away with Archive script (05-06) is kept here with its hooks, lines and pictures, until it is restored or deleted for good.

**How to get there.** The script editor (05-06) → "Archived scripts (1)" at the foot of the list on the left.

**In this picture.** Ada started a first script for Lena Varga (its three hooks, one of them written, and one line, in English) and archived it: "Lena Varga · Script 1", "Hooks: 3 · Lines: 1 · Images: 0", archived today. Lena has no live script, so it can be restored.

**The usual order.** Restore a script that is wanted again; delete for good one that is not.

![Archived scripts](09-agency-archived-scripts.png)

## The numbers

1. **Restore**: Puts the script back in the list, at once, with no box to confirm. A creator with three scripts already cannot get one back. Next: The script is back in the list, under the creator's name.
2. **Delete for good**: Deletes the script, its hooks, its lines and its pictures. A box asks first; this cannot be undone. Next: The box "Delete this script for good?" opens. Who: An admin or a manager only.
3. **Close**: Closes the box. Next: The editor, as before.

## Not shown in this picture

- A creator no longer in the market: "This creator is not in this market. The script comes back when they are added again." and no Restore.
- A creator with three scripts: Restore is shut, with "Lena Varga already has 3 scripts. Archive one first to restore this one."

Opened in the run, to check that they still open, and closed again: 2 (of these, 2 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/strategy/components/ArchivedScriptsDialog.vue, strategy/components/StrategyConfirmDialog.vue, strategy/components/ScriptsRail.vue (archivedCount), strategy/components/ScriptsStep.vue (can-purge), core/i18n/locales/en/app.json (app.strategy.scripts.archived), apps/api/app/Modules/Strategy/Services/ScriptService.php (archive, restore, deleteArchived). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
