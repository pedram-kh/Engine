# The concepts in the portal

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** The ideas for the videos of the market, one card each, as the agency sent them: the angle, the message, the hook, the key points, the call to action and the references. Each concept is approved on its own, or sent back with what should change. "Your approval" on the right counts them.

**How to get there.** The wave (04-06) → Concepts in the row of parts; or Review on Home (04-05).

**In this picture.** Two concepts, both ticked by Ada. Vera approved concept 1, "The kettle race" ("Approved by you" with the date); concept 2, "The machine in the corridor", is "Awaiting your answer". "1 of 2 approved". No comment on either yet.

**The usual order.** Read each concept; approve it, or ask for changes; use the comment bubbles to comment on the whole concept or on one picture.

![The concepts in the portal](09-client-wave-concepts.png)

## The numbers

1. **Strategy & scripts**: Back to Home, where everything shared with you is listed. Next: Home opens (04-05).
2. **The six parts of the wave**: USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("Approved", "1 of 2 approved", "3 in total"). A part the agency has not shared has a lock and "Not shared yet"; pressing it says so. Next: That part opens on this page.
3. **SK Slovakia**: The market whose personas, matrix and concepts are shown. A wave with several markets has a button for each. Next: The page shows that market's part.
4. **The comment bubble of a concept**: Comments on the whole concept; the number is how many are open. Next: The concept's comments open, at a new comment on the whole concept.
5. **A concept in "Your approval"**: Goes to that concept on the page. Beside it: its open comments and where it stands (Approved, Awaiting, Changes requested). Next: The page scrolls to the concept's card.
6. **Approve concept**: Approves concept 2, at once, with no box to confirm. Next: "Approved by you" with the date; "2 of 2 approved"; on Home the wave task is gone. The agency is told.
7. **A picture**: Shows the picture large, with its comments beside it. Next: The picture opens over the page; Close or Escape closes it.
8. **The comment bubble of a picture**: Comments on this picture only. Next: The concept's comments open, at a new comment on the picture.
9. **Kettle race, the timing**: A link the agency added for reference (moodboard.example.test, invented). Next: It opens in a new browser tab.
10. **Undo**: Takes the approval of concept 1 back, at once. Next: The concept is "Awaiting your answer" again. The agency is told.
11. **Request changes**: Asks for changes on this concept: a box opens under it, "What should change? (required)", with Cancel and Send. Next: After Send: "You requested changes" and "Catalyst is revising."; what you wrote opens the concept's comments. The agency is told.
12. **Comments (on a concept)**: The comments on the concept, grouped by part: the whole concept and each picture. Next: The comments open under the card.

## Also on this screen

- **2. The machine in the corridor (in "Your approval")**: Goes to concept 2.
- **Concept 2's comment bubble, Request changes and Comments**: The same as on concept 1.

## Not shown in this picture

- A concept sent back: "Changes requested" with the date, and "Catalyst is revising."; when the agency sends a new copy, it is "Awaiting your answer" again.
- Decided by the agency for the client: "Approved · recorded by", the name of the agency's person and "(Catalyst) on your behalf" (04-13).
- A newer copy sent while the page was open: "A newer version was sent while you were reading. It is shown now; what you typed is kept."
- No concept ticked yet: "No concepts have been put forward yet."

Opened in the run, to check that they still open, and closed again: 7.

Read from: packages/client-view/src/components/ConceptsView.vue, ConceptCard.vue, ImageTiles.vue, ImageViewer.vue, CommentBadge.vue, AnswerBar.vue, packages/client-view/src/locales/en.json (concepts, images, comments), apps/api/app/Modules/Portal/Services/SharedWaveView.php, packages/client-view/tests/unit/views.spec.ts and states.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
