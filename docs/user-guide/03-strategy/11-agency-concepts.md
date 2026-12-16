# The concepts

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Step 4: the ideas for the videos of one market, each built on one persona and its USPs: the angle, the message, the hook, the key points, the payoff and the call to action, with pictures and links for reference. The client approves each concept (stage 04); the step is complete by itself when every concept of the market is approved.

**How to get there.** Strategy & Scripts → step "Concepts", then the market's tab.

**In this picture.** Slovakia has two concepts, both "Awaiting client" and not yet sent: "The kettle race" for SK1, with a picture ("kettle-race-moodboard.png", invented) and the link "Kettle race, the timing", and "The machine in the corridor" for SK2, with no reference yet. Two is under the three recommended, so the page says so.

**The usual order.** Add the concepts (03-12), one persona at a time; add pictures and links to show the idea (03-13); then share them with the client and send each one for a decision (stage 04).

## Picture a: The top of the page

![The concepts, picture a](11a-agency-concepts.png)

1. **Back to wave**: Back to the wave page. Next: The wave page opens (02-06).
2. **Preview as client**: Shows the strategy as Oatvane's people would see it in the portal. Nothing is saved or sent from the preview. Next: The preview opens (04-04).
3. **Share with client**: Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Until something is shared there, the client sees nothing of this page. Next: The sheet opens at the side (04-01). Who: Changing what is shared: an admin or a manager only. A staff member sees the sheet but cannot change it.
4. **Strategy steps**: The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts, then Creators and Scripts (stage 05). Pressing a step opens it. A step marked complete shows a tick. Next: That step opens on this page.
5. **Slovakia**: The market whose concepts are shown. The number beside the name is how many concepts it has. Next: The step shows that market's part. A wave with several markets has a tab for each.
6. **Countries in Slovakia**: Lists the countries the market covers. Next: A small list opens; a click outside closes it.
7. **Expand notes**: Opens the notes of this step in a large panel, for a long thread. Next: The panel opens at the side; Escape, or the same button in the panel, closes it.
8. **Notes**: Internal notes on this step, for the agency's team; the client never sees them. Type in the box and press Add note. Next: The note is listed with your name and the time. Notes work as on 03-14.
9. **AI draft**: Asks the AI for drafts of new concepts, built on the personas and the matrix. Nobody sees a draft until someone of the team accepts it; it then becomes an ordinary item of the step. Next: A box says what is sent to the AI service and asks to confirm (stage 10).
10. **Add concept**: Starts a new concept in this market, at most 30. Next: The box "Add concept" opens (03-12).

## Picture b: The concepts

![The concepts, picture b](11b-agency-concepts.png)

11. **Actions for concept 1**: Edit the concept (in the same box as Add concept), record the client's decision for them (an admin or a manager, 04-13), duplicate it, or delete it with its pictures and links (a box asks first; there is no undo). Next: A menu opens. Who: Deleting a concept the client has already decided on: an admin or a manager only.
12. **Funnel stage**: Where in the funnel the concept works: top (TOFU), middle (MOFU), bottom (BOFU), or no stage. Next: A short list opens; the choice is saved at once.
13. **Image**: Adds pictures for reference: the computer's file chooser opens (JPG, PNG or WebP; up to 10 pictures, 300 MB in all, per concept). Next: Each picture uploads with a progress line, then shows as a small picture on the card.
14. **Link**: Adds a link for reference: a title and an https address, up to 10 per concept. Next: The box "Add link" opens (03-13).
15. **Drop images here or add a link**: A concept with no reference yet: drop pictures here, or press to choose them. Next: The computer's file chooser opens.
16. **kettle-race-moodboard.png**: Shows the picture large, with its name and a Download button. Next: The picture opens over the page; Close or a click outside closes it.
17. **Kettle race, the timing**: Opens the link's address (moodboard.example.test, invented) in a new tab. Next: A new browser tab opens.
18. **Edit Kettle race, the timing**: Changes the link's title or address. Next: The same box as Link opens, titled "Edit link" (03-13).
19. **Remove Kettle race, the timing**: Removes the link at once, with no box to confirm. Next: The link is gone from the card.
20. **Send to client**: Sends this exact copy of the concept to the client for a decision, at once. Once the concept is changed after sending, the button reads "Send new version". Next: The client can approve it or ask for changes in the portal, once the concepts are shared (stage 04). No e-mail goes to the client.

## Also on this screen

- **Record on the client's behalf**: Writes down the client's decision on a concept when it came by phone or in a meeting (04-13). An admin or a manager only.
- **The comment icons and Comments**: The comments the client and the agency write on a concept, on the whole concept or on one of its pictures; the number is how many are open. Empty until the concepts are shared with the client (stage 04).
- **The cross on the picture**: Removes the picture at once, with no box to confirm; it is gone from the card.
- **Concept 2's menu**: The same menu as for concept 1.
- **Concept 2's funnel stage**: The same list as for concept 1; here MOFU.
- **Concept 2's Link**: The same as on concept 1 (03-13).
- **Concept 2's Image and Send to client**: The same as on concept 1.
- **Add concept (the tile)**: The same as Add concept; it also says how many concepts there are.

## Not shown in these pictures

- No concept yet: "No concepts for Slovakia yet" and "Add a concept for a persona of this market. We recommend 3 or more."
- No personas in the market: "Slovakia has no personas yet" and a button "Go to personas".
- Thirty concepts: "Maximum of 30 concepts reached".
- Decided concepts: the status reads "Approved" or "Changes requested", and the line above counts them; with all approved, "Every concept approved (2)" and the step is complete.

Opened in the run, to check that they still open, and closed again: 3, 6, 7, 9, 11, 12, 16, 18, "Concept 2's menu", "Concept 2's funnel stage", "Concept 2's Link".

Read from: apps/main/src/modules/strategy/components/ConceptsStep.vue, strategy/components/ConceptCard.vue, strategy/components/ConceptReferences.vue, strategy/components/ConceptImageTile.vue, strategy/components/ConceptImageViewer.vue, core/i18n/locales/en/app.json (app.strategy.concepts), apps/api/app/Modules/Strategy/Policies/WaveConceptPolicy.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
