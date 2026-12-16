# The client's Home, with a wave to approve

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** Once the agency shares a wave, Home has a task "Approve … in" the wave, counting what waits for an answer, and the wave is listed under "Shared with you".

**How to get there.** The portal opens on Home after the sign-in; the Home tab of the header comes back to it.

**In this picture.** Of the two concepts shared, Vera approved one, so one item waits: "Approve 1 item in Oatvane Spring". Above it, the questionnaire is still open and the agency still asks for "Product photos" (stage 01). "Oatvane Spring" is shared, with its parts: USPs, Personas, Messaging matrix and Concepts; Creators and Scripts are "Not shared yet".

**The usual order.** Press Review on the wave task; answer what waits; come back to Home to see what is left.

![The client's Home, with a wave to approve](05-client-home-wave-task.png)

## The numbers

1. **Continue**: The onboarding questionnaire, with how much is answered (01-06). Next: The questionnaire opens (01-07).
2. **Upload a file**: A file the agency asked for (here "Product photos"). Next: Files opens with this request marked (01-13).
3. **Review**: The wave to answer. Only concepts (and later creators and scripts) are counted as items to approve; the USPs, personas and matrix can be answered too, but are not counted here. Next: The wave opens at its first shared part, the USPs (04-06).
4. **Book a time**: The agency's booking page for the kick-off call, in a new tab (01-06). Next: The booking page opens in a new browser tab; the portal stays open.
5. **Open**: The wave, at its first shared part. Next: The wave opens (04-06).
6. **The parts of the wave**: Each part with how far it is. Pressing one opens the wave at that part; a part with a lock is not shared yet. Next: The wave opens at that part (04-06 to 04-09).

## Not shown in this picture

- Several items: "Approve 3 items in Oatvane Spring".
- Everything answered: no wave task; the wave stays under "Shared with you".
- Nothing shared: "Nothing has been shared yet." and "When your agency shares something with you, it will appear here."

Read from: apps/portal/src/pages/HomePage.vue, apps/portal/src/i18n/locales/en.json (home), apps/api/app/Modules/Portal/Services/SharedWaveView.php (awaiting), apps/portal/tests/unit/pl6x2.screens.spec.ts and wave.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
