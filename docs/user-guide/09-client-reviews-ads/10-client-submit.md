# The client's Submit

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people (here Vera, of Oatvane), signed in to the client portal. Every control is for any of them; a decision is the brand's, whoever makes it. (The header around the page is explained once, in 00-04.)

**What it is for.** The last step of the review: every decision and comment of the batch goes to the agency at once. After that nothing can be changed.

**How to get there.** At the bottom of the batch, the folder or the player: "Submit feedback to Catalyst", open once every ad is decided.

**In this picture.** Vera has just approved Hook C, the last one, so Submit opened: 2 approved, 1 change requested.

**The usual order.** Check the counts; press Send feedback.

![The client's Submit](10-client-submit.png)

## The numbers

1. **Cancel**: Closes the box; nothing is sent. The decisions stay as they are. Next: Back to the page.
2. **Send feedback**: Sends every decision and comment of the batch to the agency. Next: The page thanks the client and says what happens next (09-11). The agency is told (bell and e-mail); its batch reads "Feedback received: send to the editor" (09-13).

## Not shown in this picture

- The agency sent a newer version meanwhile: "Your agency sent newer versions. Look at them before you send your feedback."
- Someone at the brand sent it first: "Your feedback on this batch has already been sent."

Read from: apps/portal/src/ads/SubmitDialog.vue, ads/AdsFooter.vue, apps/api/app/Modules/Editing/Services/ClientAdSubmit.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
