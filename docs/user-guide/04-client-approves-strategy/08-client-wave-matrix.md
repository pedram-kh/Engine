# The messaging matrix in the portal

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** How much each USP matters to each persona of the market (Priority, Support or Low), with the line the videos lead with. The agency's internal notes on the matrix are not shown.

**How to get there.** The wave (04-06) → Messaging matrix in the row of parts.

**In this picture.** Vera has asked for changes: "You requested changes" with the date, and "Catalyst is revising.". What she wrote ("For the early shift worker, warm food matters more than lunch: please make "Warm in ninety seconds" the Priority for SK2.") is the first comment of the section ("Open 1").

**The usual order.** Read the table persona by persona; approve it, or ask for changes and say which cell should change.

![The messaging matrix in the portal](08-client-wave-matrix.png)

## The numbers

1. **Strategy & scripts**: Back to Home, where everything shared with you is listed. Next: Home opens (04-05).
2. **The six parts of the wave**: USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("Approved", "1 of 2 approved", "3 in total"). A part the agency has not shared has a lock and "Not shared yet"; pressing it says so. Next: That part opens on this page.
3. **SK Slovakia**: The market whose personas, matrix and concepts are shown. A wave with several markets has a button for each. Next: The page shows that market's part.
4. **Undo**: Takes the request for changes back, at once. The comment it opened stays. Next: The section reads "Not approved yet" again, with Request changes and Approve section. The agency is told.
5. **Approve section**: Approves the matrix after all, at once; it replaces the request for changes. Next: "Approved by you" with the date, and Undo. The agency is told.
6. **Comments**: The comments on this section, written by you, your colleagues and the agency. "Open" counts the threads still open, "Resolved" those settled; "New" shows when something was written since your last visit. Here one: what Vera wrote when she asked for changes. Next: The comments open under it (04-10); the same button closes them.

## Not shown in this picture

- Requested by a colleague: "Theo Client requested changes" with the date.
- Recorded by the agency for the client: "Changes requested · recorded by", the name of the agency's person and "(Catalyst) on your behalf" (04-12).
- Nothing in the matrix yet: "Nothing in the matrix yet."

Read from: packages/client-view/src/components/MatrixView.vue, AnswerBar.vue, CommentsBox.vue, packages/client-view/src/locales/en.json (matrix, answer), apps/api/app/Modules/Strategy/Services/ClientAnswerService.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
