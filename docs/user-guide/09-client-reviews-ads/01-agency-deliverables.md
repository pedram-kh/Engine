# A wave's deliverables, with its client batches

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. An admin or a manager sends to the client, sends again, withdraws and sends the client's changes to the editor; a staff member sees the same page without those buttons, with the line "Only an admin or a manager can change this batch." An editor never sees it.

**What it is for.** Every ad of the wave, grouped by creator, with its state; on the right the wave's counts and "Client batches": each batch sent to the brand, with its status, its counts, and what the agency has to do next.

**How to get there.** Wave → Editing → Deliverables.

**In this picture.** The second wave, "Oatvane Summer", with four creators. Its four batches show the four statuses the example cannot hold at one time: "Eva · first look" was withdrawn; "Eva and Hana · summer ads" is approved by the client; Dora's changes are with the editor; Zora's new version waits for the agency's review. Every approved creator is already in a batch, so "Send to client" is shut.

**The usual order.** Open a batch to see what the brand said and what comes next.

![A wave's deliverables, with its client batches](01-agency-deliverables.png)

## The numbers

1. **Back to the wave's editing**: Back to the wave's Editing tab. Next: The Editing tab opens (stage 08).
2. **Review ads**: Opens the job's review of its ads. Next: The review opens (stage 08).
3. **Play**: Plays the ad's current version. Next: The ad plays in a box over the page.
4. **Download**: Downloads the ad's current version. Next: The browser downloads the file.
5. **Send to client**: Sends approved ads to the brand as a batch (09-02). Shut here: every approved creator is already in a batch ("Every approved job is already in a batch"). Next: The box "Send to client" opens (09-02). Who: An admin or a manager.
6. **Zora · first look: New version to review**: The editor resubmitted: the agency reviews the new version (stage 08's review), then the batch is "Ready to send again" (09-15). Next: The batch opens at the step "Agency review".
7. **Dora · first look: With the editor**: The brand asked for a change; the agency sent it to the editor, who works on it (09-14). Next: The batch opens at the step "Editor".
8. **Eva and Hana · summer ads: Approved by the client**: The brand approved every ad. They are in the brand's ad library (09-17). Next: The batch opens, every step done.
9. **Eva · first look: Withdrawn**: A batch the agency took back before the brand looked. The brand no longer sees it. Next: The batch opens: "Withdrawn … by …", nothing to press.

## Also on this screen

- **The other jobs' links**: The same, for each job.
- **Play and Download on the other ads**: The same, for each ad.

## Not shown in this picture

- Dora Lipa and Zora Mak follow, three ads each, as above.
- Nothing sent yet: "Nothing sent to the client yet." under "Client batches", and "Send to client" open once a creator's ads are all approved (09-02).
- Waiting for the client (09-04), Feedback received (09-13), Ready to send again (09-15): pictured on the batch page of the example; "Ready to send again" also has "Send again" under the row.

Read from: apps/main/src/modules/editing/pages/WaveDeliverablesPage.vue, editing/components/DeliverablesView.vue, ClientBatchesRail.vue, SendToClientDialog.vue, editing/clientBatchView.ts, apps/api/app/Modules/Editing/Services/ClientAdBatchProgress.php (forAgency). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
