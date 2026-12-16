# The editor's deliverables

Reader: the editor · computer width (1600)

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators.

**What it is for.** The ads of the editor's own jobs, wave by wave: each ad's picture, version and state, with Play and Download, and the wave's totals. Read only.

**How to get there.** Editor app → Deliverables in the side menu.

**In this picture.** Edna uploaded V2 of Hook B and resubmitted; Ada approved every ad. The job is approved: three ads, Hook B in V2. The line "Sending to the client comes in a later update." is the product's own words on the editor's side: the editor does not send to the client; the agency's admins and managers do, from their Deliverables (09-02).

**The usual order.** Look at what is approved; play or download a version.

![The editor's deliverables](15-editor-deliverables.png)

## The numbers

1. **Play**: Plays the ad's current version in a window. Next: A window with the player opens; Close shuts it.
2. **Download**: Downloads the ad's current version, with a link made at that moment. Next: The browser saves the file.

## Also on this screen

- **Play and Download on each ad**: The same as on the first ad, for that ad.

## Not shown in this picture

- Several waves: a field at the top chooses the wave.
- No job yet: "You have no jobs in any wave yet."

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/editing/pages/EditorDeliverablesPage.vue, editing/components/DeliverablesView.vue, EditorDeliverablesPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
