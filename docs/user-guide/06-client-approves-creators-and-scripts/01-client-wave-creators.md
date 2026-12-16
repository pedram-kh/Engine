# The creators in the portal

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** The creators the agency puts forward for the market, one card each, with only what the client needs to choose: the slot code, the name, where they live, their language, their categories, the persona they would film for, and links to their earlier work. The client approves each creator on their own, or asks for another one; each card has its own comments.

**How to get there.** Home → Review on the wave's task ("Approve … in Oatvane Spring", which counts the creators and scripts waiting for an answer, 04-05), then Creators in the row of parts.

**In this picture.** Ada has put forward Slovakia's two creators: Mira Novak (SK-C1, for the persona SK1 "The parent out of the door") and Lena Varga (SK-C2, for SK2 "The early shift worker"). Both cards read "Awaiting your approval". Neither has a photo (the initials show) nor links to earlier work ("No examples to show"), and nobody has commented yet ("Open 0").

**The usual order.** Read each card; ask a question in its comments if needed; then Approve creator for each one you want, or Suggest another (with why) for one who does not fit.

![The creators in the portal](01-client-wave-creators.png)

## The numbers

1. **Strategy & scripts**: Back to Home, where everything shared with you is listed. Next: Home opens (04-05).
2. **The six parts of the wave**: USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("1 of 2 approved", "2 in total"). Creators and Scripts open the two pages of this stage. Next: That part opens on this page.
3. **SK Slovakia**: The market whose creators and scripts are shown. A wave with several markets has a button for each. Next: The page shows that market's creators and scripts.
4. **The comment bubble of a creator**: Comments on this creator; the number in it is how many are open. Next: The creator's comments open, at a new comment.
5. **Comments**: The comments on this creator, written by you, your colleagues and the agency. "Open" counts the threads still open, "Resolved" those settled; "New" shows when something was written since your last visit. Here none yet. Next: The comments open under it, with a box for a new comment (as on 04-10); the same button closes them.
6. **Suggest another**: Asks the agency for another creator in this place. A box opens under the buttons: "Why another creator? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed). Next: After Send: "You asked for another creator" with the date, and "Catalyst is looking for another creator."; what you wrote opens the comments of the creator. The agency is told.
7. **Approve creator**: Approves this creator, at once, with no box to confirm. Next: "Approved by you" with the date, Undo and Suggest another. The agency is told; on its campaign board the creator moves to Selected, as she has accepted the job.

## Also on this screen

- **Lena Varga's comment bubble, Comments, Suggest another and Approve creator**: The same as on Mira Novak's card, for Lena.

## Not shown in this picture

- Approved: "Approved by you" (or by a colleague's name) with the date, Undo and Suggest another. Undo takes the answer back at once.
- Another creator asked for: "You asked for another creator" with the date, "Catalyst is looking for another creator.", Undo and Approve creator.
- Recorded by the agency for the client: "Approved · recorded by", the name of the agency's person and "(Catalyst) on your behalf", with the date (06-03).
- A creator with a photo: the photo instead of the initials; pressing it shows it large. Links to earlier work: up to three, each opening in a new tab.
- After the brief is sent to the creator (stage 07), the answer can no longer change: "This answer was locked when the agency sent the brief to the creator. It can no longer be changed."
- Nobody put forward yet: "No creators have been put forward yet."

Read from: apps/portal/src/pages/WavePage.vue, packages/client-view/src/components/ClientWave.vue, CreatorsView.vue, CreatorCard.vue, AnswerBar.vue, CommentBadge.vue, CommentsBox.vue, packages/client-view/src/locales/en.json (creators, answer), apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (creator), WaveCreatorBoardRules.php (reconcile), apps/api/app/Modules/Portal/Services/SharedWaveView.php (awaiting), packages/client-view/tests/unit/views.spec.ts and states.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
