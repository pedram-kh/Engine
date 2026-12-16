# The USPs in the portal

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** The selling points the agency built the wave on, under the audience they speak to, as the agency shared them. The client approves the section as a whole or asks for changes, and can comment.

**How to get there.** Home → Review or Open on the wave (04-05); or "Strategy & scripts" in the header.

**In this picture.** The three USPs under "Audience: People who leave home before half past seven". Nobody has answered the section yet ("Not approved yet"). Vera has written a comment on it, which Ada answered ("Open 1"; the thread is on 04-10).

**The usual order.** Read the USPs; approve them, or ask for changes and say what should change.

![The USPs in the portal](06-client-wave-usps.png)

## The numbers

1. **Strategy & scripts**: Back to Home, where everything shared with you is listed. Next: Home opens (04-05).
2. **The six parts of the wave**: USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("Approved", "1 of 2 approved", "3 in total"). A part the agency has not shared has a lock and "Not shared yet"; pressing it says so. Next: That part opens on this page.
3. **SK Slovakia**: The market whose personas, matrix and concepts are shown. A wave with several markets has a button for each. Next: The page shows that market's part.
4. **Request changes**: Asks the agency to change this section. A box opens under the buttons: "What should change? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed). Next: After Send: "You requested changes" with the date, and "Catalyst is revising."; what you wrote opens the comments of the section, and the agency is told.
5. **Approve section**: Approves the section, at once, with no box to confirm. Next: "Approved by you" with the date, and Undo. The agency is told.
6. **Comments**: The comments on this section, written by you, your colleagues and the agency. "Open" counts the threads still open, "Resolved" those settled; "New" shows when something was written since your last visit. Here one open thread. Next: The comments open under it (04-10); the same button closes them.

## Not shown in this picture

- Approved: "Approved by you" (or by a colleague's name) with the date, Undo and Request changes.
- Approved by the agency for the client: "Approved · recorded by", the name of the agency's person and "(Catalyst) on your behalf", with the date (04-12).
- Changed by the agency after an approval: "Changed since approval".
- Not shared: "This hasn't been shared yet" and "Your agency will share it when it is ready."
- Shared no more while the page was open: "This is no longer shared" and "Your agency has switched sharing off for this. Go back to Home to see what is shared."

Read from: apps/portal/src/pages/WavePage.vue, packages/client-view/src/components/ClientWave.vue, SectionStrip.vue, MarketSwitcher.vue, UspsView.vue, SectionAnswer.vue, AnswerBar.vue, CommentsBox.vue, packages/client-view/src/locales/en.json, apps/api/app/Modules/Strategy/Services/ClientAnswerService.php, packages/client-view/tests/unit/views.spec.ts and states.spec.ts, apps/portal/tests/unit/wave.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
