# PL-6X.2: the built screens beside the Figma frames

Date: 2026-12-07. Branch `pl`. Figma file `lYy90qzKk029vjoVCPExs2`, page CLIENT PORTAL. I looked at each frame as a rendered picture
(`get_screenshot` at 1600 px for P05 Home 220:2, P08 Files 223:2, P09 Team 224:2 and P01 the mail 215:2) and read the structure of every frame
earlier with `get_design_context` (see `pl-6x-2-inventory.md`; P04a to P04j were read for PL-6X.1 and the questionnaire differences are in
`pl-6x-1-design-differences.md`). The built screens were photographed in a real browser (Chromium through Playwright) at 1600 and at 390 pixels on the
walk stack (database `pl6x2_walk`). **Text sizes and colours were compared by eye, not measured.** No frame exists for file requests, the empty,
loading and error states, or any 390 px layout: those were built from the design system and are marked "no frame".

Verdicts: **as the frame** / **differs, because** / **no frame**. What a ruling removed is listed once at the end.

## Home (P05 220:2)

| Part                                                                         | Verdict                                                                          | Note                                                                                                                                                                                                |
| ---------------------------------------------------------------------------- | -------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Greeting with the person's name                                              | as the frame (the words "Welcome, Anna Client" differ from "Good morning, Anna") | the greeting is not time-of-day: that would need a rule per locale (inventory P05)                                                                                                                  |
| "Needs you" list with a state under each item and one button                 | differs, because                                                                 | each item is its own card, not rows of one card; the frame's two-column page (waves and team on the right) is not built because the right column's content is left out by ruling or belongs to PL-8 |
| Item: finish the questionnaire ("14 of 35 answered", Continue)               | as the frame                                                                     |                                                                                                                                                                                                     |
| Item: a file asked for ("Your agency asked for: ...", Upload a file)         | differs, because                                                                 | the frame names an agency person ("Jess asked for ..."); no agency name reaches a client (ruling)                                                                                                   |
| Item: scripts or concepts to approve ("4 waiting for your approval", Review) | as the frame                                                                     |                                                                                                                                                                                                     |
| Item: book the kick-off call                                                 | no frame                                                                         | shown only when a link is saved (ruling 5)                                                                                                                                                          |
| Questionnaire done: a line "completed ... View answers"                      | differs, because                                                                 | built as a card "Onboarding questionnaire, Submitted, Edit answers"; the frame's slim line sits inside the Needs-you card                                                                           |
| Nothing to do                                                                | no frame                                                                         | "Nothing needs you right now", dashed card                                                                                                                                                          |
| Page width                                                                   | as the frame, after the fix below                                                | Home, Files and Team now share one page width (they were 1280 px, 960 px and 960 px, so the page jumped when the tab was changed)                                                                   |

## Top bar (frame 245:208 and the bars in every frame)

| Part                                                                              | Verdict            | Note                                                                                                                                                                                                                         |
| --------------------------------------------------------------------------------- | ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Catalyst mark, brand mark and "Bolt Food portal"                                  | as the frame       | the brand mark is the first two letters on green (no image upload exists for a brand)                                                                                                                                        |
| Tabs Home, Strategy & scripts, Files, Team with a green underline on the open one | as the frame       | the frame also has "Ads": left out (PL-8)                                                                                                                                                                                    |
| With the flag off                                                                 | no frame           | the bar has no Files and no Team tab and the page gains no node                                                                                                                                                              |
| Language select and "Sign out" on the right                                       | differs, because   | the frame has a bell and a name menu; the language choice and Sign out are older behaviour (PL-4.1) the frame does not show. The select's small "Language" label is cut a little at the top edge at 1600: noted, not changed |
| Bell with a count                                                                 | left out by ruling |                                                                                                                                                                                                                              |

## Team (P09 224:2)

| Part                                                                            | Verdict            | Note                                                                                                                                                                 |
| ------------------------------------------------------------------------------- | ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Heading "Team" and a line "People at Bolt Food who can use this portal."        | as the frame       |                                                                                                                                                                      |
| People list with "(you)"                                                        | as the frame       | one card with name, address and a state pill (Active / Invited); the frame has a table with column heads                                                             |
| "Invite a colleague"                                                            | differs, because   | an always-open form card (name, address, Send invitation) under the list instead of a button that opens a dialog; the same fields without permission and domain tick |
| Role, Permission, Last active, "...", Your remembered browsers, "@bolt.eu" tick | left out by ruling |                                                                                                                                                                      |
| 390 px                                                                          | no frame           | one column, the form fields stacked, no sideways scroll                                                                                                              |

## Files (P08 223:2)

| Part                                                                   | Verdict                                               | Note                                                                                                                     |
| ---------------------------------------------------------------------- | ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Heading, line under it                                                 | as the frame (words differ)                           |                                                                                                                          |
| "Shared by Bolt Food" table with who uploaded each file and the date   | differs, because                                      | rows, not a table: name, "Uploaded by Anna Client, Dec 7, 1 KB", Download, Remove; no type chips (every file is "other") |
| Upload button and "PDF, Word, Excel, images or ZIP, up to 300 MB each" | as the frame (300 MB, not the frame's 100 MB: ruling) | a button and the line, not a drop area with the dashed border                                                            |
| Requests from the agency                                               | no frame                                              | an amber-outlined card "Requested by your agency" with "Upload for this request"                                         |
| Remove                                                                 | no frame                                              | the frame has a "..." menu that the ruling removed; the client may remove a file they sent (asks first)                  |
| "From Catalyst" card, questionnaire row                                | left out by ruling                                    |                                                                                                                          |
| Empty and error states, uploads with progress, Retry and Cancel        | no frame                                              |                                                                                                                          |
| 390 px                                                                 | no frame                                              | one column, buttons under the file name                                                                                  |

## Questionnaire heading, goals cards, Check your answers, Thanks (P04a to P04j)

| Part                                                                                                          | Verdict                                                                             | Note                                                                                                             |
| ------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Page heading "Tell us about Bolt Food" and the line under it                                                  | as the frame                                                                        | fixed in PL-6X.1                                                                                                 |
| Rail card with "n of 35 answered", a bar and a step list                                                      | as the frame                                                                        | numbered circles, green tick when done, amber number on the open step                                            |
| Section card with "SECTION 2 OF 8", the goals cards, Back and "Next: Audience"                                | as the frame                                                                        | the card choices (Sales, New customers, App installs, Brand awareness) are rounded boxes with a tick when chosen |
| "Shared with your team" card with Open Team                                                                   | no frame                                                                            | added in 2A                                                                                                      |
| Check your answers (P04i)                                                                                     | **not compared in 2B**: see the review record; the route is `/questionnaire/review` |                                                                                                                  |
| Thanks (P04j) "Thanks Ines, that's everything we need", What happens next, Go to portal home, Edit my answers | as the frame                                                                        | the booking button appears only when a link is saved                                                             |

## The invitation mail (P01 215:2)

Rendered as HTML in the mail catcher's message and photographed at 1000 and 390 px wide. No remote image is in any mail.

| Part                                                                         | Verdict                           | Note                                                                                                                                                         |
| ---------------------------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Heading "You're invited to the Bolt Food portal"                             | as the frame                      |                                                                                                                                                              |
| Dark band with the Catalyst and brand marks                                  | differs, because                  | the shared mail layout (text title "Catalyst Engine"); no remote image in a mail, no brand image exists                                                      |
| "Hi Anna ... Jess Taylor, Catalyst"                                          | left out by ruling                | no name of a person in a mail to a stranger                                                                                                                  |
| "Your first step" box                                                        | as the frame, after the fix below | shown only when the questionnaire is sent and not submitted. It was a plain line; it is now a boxed panel                                                    |
| One green button "Open the portal"                                           | as the frame                      | the frame says "Open your portal"                                                                                                                            |
| "No account or password needed ... invite colleagues from inside the portal" | differs, because                  | the shipped sign-in line says a code is sent each time; the "invite colleagues" sentence is not in the mail text (the plan has it; not built, see tech debt) |
| Footer "This link is personal to ..."                                        | left out by ruling                | the portal link is the brand's plain address                                                                                                                 |
| "File requested" mail                                                        | no frame                          | one short fixed text and one button, no file title, no agency name                                                                                           |

## Left out by ruling (listed once)

Roles and permission levels (Brand lead, Can approve, Can comment); exports and the "From Catalyst" card; the Ads tab and the ads library;
the bell with a count; remembered browsers and "Forget this device"; joining by e-mail domain ("@bolt.eu"); the first-visit "who are you" step;
"Recent activity"; "Your waves" with the eight-segment bar; "Your Catalyst team" with message icons; names of agency people.

## Differences fixed in this part

1. Home, Files and Team now share one page width (`PortalShell.vue`).
2. The "Your first step" text in the invitation mail is now a boxed panel as in P01 (test: `Pl6x2NewsAndMailTest`, break-revert done).
