# A client batch, waiting for the client

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. An admin or a manager sends to the client, sends again, withdraws and sends the client's changes to the editor; a staff member sees the same page without those buttons, with the line "Only an admin or a manager can change this batch." An editor never sees it.

**What it is for.** What the brand has, and what they said. The steps across the top show where the batch stands; the status says what the agency waits for or has to do next. The brand's decisions show here only after they press Submit: until then every ad reads "Not decided", whatever they have clicked.

**How to get there.** Wave → Editing → Deliverables → a batch under "Client batches" (09-01).

**In this picture.** Ada sent "Mira · first look" to Oatvane with a message and downloads on. Vera has begun: she has decided two ads and not sent, so the agency sees "Waiting for the client" and every ad "Not decided".

**The usual order.** Wait for the brand's feedback. Change the downloads switch or withdraw the batch only if needed.

![A client batch, waiting for the client](04-agency-client-batch.png)

## The numbers

1. **Back to the deliverables**: Back to the wave's deliverables. Next: The deliverables open (09-01).
2. **Allow downloads of approved ads**: Whether the brand may download the ads they approve (09-16, 09-18). Takes effect at once. Next: Saved at once; the brand sees the change the next time they open the batch. Who: An admin or a manager.
3. **Preview as client**: Shows the batch as the brand sees it (as 09-03). Nothing is sent or saved. Next: The preview opens over the page.
4. **Withdraw**: Takes the batch back: the brand no longer sees these ads. Offered only until the brand sends feedback. Next: A box asks first: "Withdraw this batch?". Confirmed, the batch reads "Withdrawn" (09-01) and its ads can be sent again in a new batch. Who: An admin or a manager.
5. **Open in the player**: Opens this ad as the brand judged it, with the client's conversation and the internal one (09-12). Next: The ad's page opens.

## Also on this screen

- **Open in the player, on the other ads**: The same, for each ad.

## Not shown in this picture

- A staff member: no switch to change, no Withdraw; the line "Only an admin or a manager can change this batch."
- Feedback received: the brand's decisions and comments under "The brand's feedback" (09-13).
- Withdrawn: "Withdrawn … by …" under the status, no steps, nothing to press.

Opened in the run, to check that they still open, and closed again: 3, 4 (of these, 4 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/editing/pages/ClientBatchPage.vue, editing/clientBatchView.ts (steps, statuses, what is offered), core/i18n/locales/en/app.json (app.editing.client.batch, .status, .steps), apps/api/app/Modules/Editing/Services/ClientAdBatchProgress.php (the status words). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
