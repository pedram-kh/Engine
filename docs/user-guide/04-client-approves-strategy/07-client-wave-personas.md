# The personas in the portal

Reader: the client · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** The people the videos in this market speak to: for each, its code and title, a first name, who they are, the "Core job" they want done, and under "Angles" the USPs that speak to them, each with a line on how. "Need", "Drivers", "Goals", "Self-talk" and "Barriers" show too where the agency filled them in; here they are empty. As on the USPs, the client answers the section as a whole.

**How to get there.** The wave (04-06) → Personas in the row of parts, with the market Slovakia.

**In this picture.** Slovakia's three personas: SK1 "The parent out of the door" (Katka) and SK2 "The early shift worker" (Milo) in the first picture, SK3 "The desk starter" (Sona) in the second. Nobody has answered yet ("Not approved yet"), and there is no comment ("Open 0").

**The usual order.** Read each persona; approve the section, or ask for changes.

## Picture a: SK1 and SK2

![The personas in the portal, picture a](07a-client-wave-personas.png)

1. **Strategy & scripts**: Back to Home, where everything shared with you is listed. Next: Home opens (04-05).
2. **The six parts of the wave**: USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("Approved", "1 of 2 approved", "3 in total"). A part the agency has not shared has a lock and "Not shared yet"; pressing it says so. Next: That part opens on this page.
3. **SK Slovakia**: The market whose personas, matrix and concepts are shown. A wave with several markets has a button for each. Next: The page shows that market's part.

## Picture b: SK3, and the answer to the section

![The personas in the portal, picture b](07b-client-wave-personas.png)

4. **Request changes**: Asks the agency to change this section. A box opens under the buttons: "What should change? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed). Next: After Send: "You requested changes" with the date, and "Catalyst is revising."; what you wrote opens the comments of the section, and the agency is told.
5. **Approve section**: Approves the section, at once, with no box to confirm. Next: "Approved by you" with the date, and Undo. The agency is told.
6. **Comments**: The comments on this section, written by you, your colleagues and the agency. "Open" counts the threads still open, "Resolved" those settled; "New" shows when something was written since your last visit. Here none yet. Next: The comments open under it (04-10); the same button closes them.

## Not shown in these pictures

- Answered: the same lines as on the USPs (04-06).
- No personas in the market yet: "No personas yet."

Read from: packages/client-view/src/components/PersonasView.vue, SectionAnswer.vue, AnswerBar.vue, packages/client-view/src/locales/en.json (personas), packages/client-view/tests/unit/views.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
