# Sending a batch again

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. An admin or a manager sends to the client, sends again, withdraws and sends the client's changes to the editor; a staff member sees the same page without those buttons, with the line "Only an admin or a manager can change this batch." An editor never sees it.

**What it is for.** When every ad the brand asked to change has a new version approved by the agency, the batch is "Ready to send again". "Send again" sends the new versions into the same batch; the ads the brand approved stay as they were.

**How to get there.** Wave → Editing → Deliverables → the batch; or "Send again" on its row under "Client batches".

**In this picture.** Edna's new version of Hook A is approved by Ada. The brand still has the earlier one: "A newer version exists than the one the client has". Hooks B and C were approved by Vera.

**The usual order.** Press Send again.

![Sending a batch again](15-agency-send-again.png)

## The numbers

1. **Back to the deliverables**: Back to the wave's deliverables. Next: The deliverables open (09-01).
2. **Allow downloads of approved ads**: As on 09-04. Next: Saved at once. Who: An admin or a manager.
3. **Preview as client**: As on 09-04: here it shows the versions the brand has now. Next: The preview opens over the page.
4. **Send again**: Sends the newer approved versions to the brand, in this batch. Next: The steps read "Sent · sending 2"; the brand is told by e-mail, and the batch reads "New version to review" for them. The agency sees "Waiting for the client · sending 2". Who: An admin or a manager.
5. **Open in the player**: Opens the ad as the brand judged it (09-12). Next: The ad's page opens.

## Also on this screen

- **Open in the player, on the other ads**: The same, for each ad.
- **The conversations of each ad in the feedback**: As on 09-13.

## Not shown in this picture

- Nothing newer: "No ad has a newer approved version than the one the client has." and no Send again.

Opened in the run, to check that they still open, and closed again: 3.

Read from: apps/main/src/modules/editing/pages/ClientBatchPage.vue, apps/api/app/Modules/Editing/Services/ClientAdBatches.php (sendAgain). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
