# The wave's deliverables

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. Sending to the client is for an admin or a manager (09-01, 09-02).

**What it is for.** Every ad of the wave, grouped by creator, with the editor, the state of each ad and the wave's totals; whether the wave is ready for the client.

**How to get there.** The wave's page → Editing → Deliverables (08-04).

**In this picture.** Mira's job is approved: three ads, Hook B in V2, edited by Edna. Every ad of the wave is approved, so the wave is ready for the client. Nothing is sent yet: "Nothing sent to the client yet."

**The usual order.** Check the ads; play one if needed; then send them to the client (09-01).

![The wave's deliverables](16-agency-deliverables-editing.png)

## The numbers

1. **Back (the arrow)**: Back to the wave's Editing tab. Next: The Editing tab opens (08-04).
2. **Review ads**: The job's review page, with every ad and its decisions. Next: Review ads opens (08-11).
3. **Play**: Plays the ad's current version in a window. Next: A window with the player opens; Close shuts it.
4. **Download**: Downloads the ad's current version. Next: The browser saves the file.

## Also on this screen

- **Play and Download on each ad**: The same as on the first ad, for that ad.
- **Send to client**: Sends approved ads to the brand's people in the portal, in one batch (09-01, 09-02).

## Not shown in this picture

- Not ready: a line at the top says "Not ready for the client yet" with "Ads approved: … of …".
- Sent: the Client batches card lists each batch with its state and counts (stage 09).

Opened in the run, to check that they still open, and closed again: 3.

Read from: apps/main/src/modules/editing/pages/WaveDeliverablesPage.vue, editing/components/DeliverablesView.vue, ClientBatchesRail.vue, SendToClientDialog.vue, core/i18n/locales/en/app.json (app.editing.deliverables, app.editing.client.rail), WaveDeliverablesPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
