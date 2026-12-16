# Sending ads to the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency. A staff member sees "Send to client" shut, with the line "Only an admin or a manager can send ads to the client."

**What it is for.** The agency sends the approved ads of one or more creators to the brand, as one named batch. The brand's people find it in the portal (Ads), grouped by creator, and send all their feedback in one go (09-05 to 09-11).

**How to get there.** Wave → Editing → Deliverables → "Send to client" in the right column (above the client batches).

**In this picture.** Every ad of Mira Novak is approved (stage 08), so she is ticked: 3 ads. Ada has typed the batch's name and a message. Downloads of approved ads are allowed (on by default). Nothing is sent: the box is left open.

**The usual order.** Name the batch; tick the creators to send; leave downloads on or switch them off; add a message if you like; press Send.

![Sending ads to the client](02-agency-send-to-client.png)

## The numbers

1. **Batch name**: The name the brand sees for this batch, in the portal and in the e-mail that tells them. Needed to send. Next: Kept with Send.
2. **A creator (Mira Novak · SK · 3 ads)**: Ticks the creator whose ads go in the batch: every ad of a ticked creator goes. Only a creator whose ads are all approved can be ticked; one already with the client in another batch is shut, with that batch's name. Next: The count beside Send changes.
3. **Allow downloads of approved ads**: Lets the brand download an ad once they have approved it (09-16, 09-18). It can be changed later on the batch page (09-04). Next: Kept with Send.
4. **Message (optional)**: A message shown at the top of the batch in the portal. Never sent by e-mail. Next: Kept with Send.
5. **Preview as client**: Shows the batch as the brand will see it in the portal, before it is sent. Nothing is sent or saved. Next: The preview opens over the page (09-03).
6. **Cancel**: Closes the box; nothing is sent. Next: The deliverables, as before.
7. **Send**: Sends the batch to the brand. Shut until the batch has a name and a creator is ticked. Next: The box closes and the batch is in "Client batches" as "Waiting for the client" (09-04). Every client person of the brand is told by e-mail that ads are ready for review; the ads are on their Home (09-05).

## Not shown in this picture

- A creator not ready: "Not every ad of this creator is approved yet." under the name, which cannot be ticked.
- A creator already sent: "Already with the client in "…"." under the name, which cannot be ticked; when every approved creator is in a batch, "Send to client" itself is shut, with "Every approved job is already in a batch" (09-01).
- No creator with ads yet: "No creator in this wave has ads yet."

Opened in the run, to check that they still open, and closed again: 5.

Read from: apps/main/src/modules/editing/components/SendToClientDialog.vue, core/i18n/locales/en/app.json (app.editing.client.send), apps/api/app/Modules/Editing/Services/ClientAdBatches.php (send). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
