# PL-6X.1 — design differences (portal questionnaire, agency side)

Status: **complete for the portal screens; the agency screens have no frame**. The frames P01 and P04a to P04j (file
`lYy90qzKk029vjoVCPExs2`) were read with `get_design_context` (code) and `get_screenshot`. Every frame is **1600 px wide**
(P01 1600x1000, P04a 1600x1000, P04b and P04c 1600x1100, P04d 1600x1180, P04e 1600x1360, P04f 1600x1100, P04g 1600x1000,
P04h 1600x1300, P04i 1600x1000, P04j 1600x900); the built screens were opened in real Chrome at 1600 and 390 px against the
walk stack and read one by one. The table below is the list as found; what was fixed afterwards is in "Fixed in the close-out" at the end.
The agency screens have no frame; they follow the PL-5 look.

## FUNCTIONAL differences (built differently from the frame, on purpose or by a ruling)

| Frame / place                     | Frame shows                                                              | Built                                                               | Why                                                      |
| --------------------------------- | ------------------------------------------------------------------------ | ------------------------------------------------------------------- | -------------------------------------------------------- |
| P04a "Can approve" wording        | a sign-off role label                                                    | not built                                                           | ruling 10                                                |
| P04a "up to 100 MB"               | 100 MB limit                                                             | 300 MB                                                              | ruling 10                                                |
| Side card "invite colleagues"     | an invite action                                                         | not built                                                           | chunk 2                                                  |
| Mail                              | a personal link                                                          | the shared answers-page link                                        | ruling 10                                                |
| Targets and guardrails            | feed concepts                                                            | stored only                                                         | ruling 10                                                |
| Starting USPs                     | automatic                                                                | only when the agency presses "Use as starting USPs"                 | ruling 10                                                |
| USP rows                          | title and explainer                                                      | title only (explainer is stored by the API, not asked)              | the portal asks for the title; the agency fills the rest |
| Partner-ID block                  | "Creative / Performance engagement" and "I've added Catalyst" checkboxes | the ID and a Copy button                                            | no backing question in the definition                    |
| Choice options                    | the frame's exact words                                                  | words follow the definition's keys                                  | one source for portal, agency page and mail              |
| Comments                          | frame box                                                                | the PL-5 comment panel through an adapter in `packages/client-view` | one comment look and one set of rules                    |
| Contact prefill (contact_primary) | filled                                                                   | filled visually; saved only on edit or blur                         | an untouched prefill is not an answer                    |

## VISUAL differences (same content, drawn differently), read at 1600 px

These repeat on every section screen, so they are listed once; the screen letters say where each was seen.

| Place (frames)                 | Frame                                                                                                                                                            | Built                                                                                                                                                                            |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Page heading (P04a to P04i)    | "Tell us about Bolt Food" and a one-line promise above the rail and the card                                                                                     | none; the rail starts at the top                                                                                                                                                 |
| Layout (P04a to P04i)          | rail card (title, "n of 35 answered", percent, bar) and a section card as wide as the page                                                                       | no cards: a flat rail and a column about 565 px wide, so the right third of the page is empty                                                                                    |
| Rail (P04a to P04i)            | numbered circles, filled green tick when done, amber circle on the open step                                                                                     | outlined circles with a tick, count under each name, "also answered by" line                                                                                                     |
| Rail names (P04a to P04i)      | Business snapshot, Commercial goals, Audience truths, Brand & voice, Product & offer, Performance history, Proof & constraints, Access & assets, Review & submit | Your business, Goals, Audience, Brand voice, Product, Ad history, Proof and rules, Access, Check your answers                                                                    |
| Top bar (all)                  | tabs Home, Strategy & scripts, Ads, Files, Team; bell; avatar menu                                                                                               | tabs Home, Strategy & scripts; language box; avatar; "Sign out" (portal bar of PL-4, not changed here)                                                                           |
| Section head (P04a to P04h)    | "SECTION 1 OF 8" in capitals, "Saved 2s ago" with a tick on the right of the card                                                                                | "Section 1 of 8" in small type; the saved state is a separate status line                                                                                                        |
| Goals (P04b)                   | tick-box cards with a sub-line for the goals; "per order" suffix; an info strip about targets                                                                    | round chips; no sub-lines; no info strip (targets are stored only)                                                                                                               |
| Spend and "this is our" (P04b) | six ranges and "Current spend / Planned spend"                                                                                                                   | six ranges with other limits and "current / planned"                                                                                                                             |
| Text boxes (P04c, P04f, P04g)  | filled dark boxes with the count at the corner                                                                                                                   | outlined boxes with a resize handle                                                                                                                                              |
| Brand feel (P04d)              | chips plus an "Other (please specify)" box                                                                                                                       | chips plus a "Something else" box                                                                                                                                                |
| Provocative slider (P04d)      | green filled track, five labels, a one-line meaning of the chosen step under the labels                                                                          | grey track with the thumb at the first step, five labels, the meaning only of the current step                                                                                   |
| Upload (P04d, P04g)            | a file row (icon, name, size, "Uploaded" pill, remove) and a boxed drop area                                                                                     | dashed drop area with the question as the link text; file rows are drawn after an upload                                                                                         |
| Rows (P04e)                    | two-column product rows; numbered USP and objection rows filled                                                                                                  | same rows; the USP row has the title only (see FUNCTIONAL)                                                                                                                       |
| Access (P04h)                  | partner block as a card with a monospace ID and Copy, two engagement tick boxes, an "added" tick                                                                 | the ID and Copy (see FUNCTIONAL); no tick boxes                                                                                                                                  |
| Comments (all)                 | none inside the card                                                                                                                                             | a "Comments / Open 0 / Resolved 0" row under every question (ruling: PL-5 panel)                                                                                                 |
| Back / Next (P04a to P04h)     | outlined "Back" with an arrow; green "Next: Commercial goals" with the next name and an arrow                                                                    | text link "Back"; green "Next section"; on the last section "Check your answers"                                                                                                 |
| "Shared with your team" card   | card under the rail                                                                                                                                              | not built (invite is chunk 2)                                                                                                                                                    |
| Check your answers (P04i)      | one row per section: green tick, "Complete" or amber "Needs answer" pill, Edit button; an info strip about what happens on submit                                | one block per section listing every question with its answer and a pill, "Edit" as a link; no info strip; the button says "Submit with answers missing" when answers are missing |
| Thanks (P04j)                  | no rail; big tick; "Thanks Anna, that's everything we need"; a "What happens next" card with four steps; "Book kick-off call" and "Go to portal home"            | rail kept; tick; "Thanks"; "Your agency has your answers and will be in touch."; "Edit my answers"; "Book kick-off call" only when the agency has saved a link                   |
| Mail (P01)                     | "You're invited to the Bolt Food portal": brand mark, a "Your first step" box, a green "Open your portal" button, a footer                                       | the shared Catalyst Engine mail layout: "Hello", one short text, a green "Open the portal" button; no brand mark, no first-step box                                              |

At 390 px the built portal has no horizontal scroll (checked by `scrollWidth` on every section screen after the fix of this
window); there is no frame at 390 px to compare with.

## Fixed in the close-out (2026-12-06, looked at in Chrome at 1600 and 390 before and after; CSS and icons only, no behaviour, no new string)

Screens read: `p-1600-03-section-business` (before), `q-1600-after-business`, `q-1600-after-voice`, `q-1600-after2-voice`, `q-390-after-voice`.

- **Layout (P04a to P04i), size and borders only:** the rail is now a card of its own and the section is a card as wide as the page (it was a flat
  column about 565 px wide; the right third of the page was empty). The framed question blocks and the compact comment icon inside are unchanged.
- **Rail marks (P04a to P04i):** a done step is a filled green circle with a dark tick; the open step has a green outline and an amber number.
- **Section head (P04a to P04h):** "SECTION 1 OF 8" is in small capitals with letter spacing.
- **Back / Next (P04a to P04h):** "Back" is outlined with a left arrow, "Next section" has a right arrow.
- At 390 px: no horizontal scroll (`scrollWidth` 390); the cards get 16 px padding and the rail stays a strip above.

## Remains, with the reason

- **Page heading "Tell us about Bolt Food" and its promise line:** needs two new strings in 24 locales; not added in this pass.
- **Rail card title "Onboarding questionnaire", the big percent, and the "Shared with your team" card:** new strings and (for the card) the invite that is chunk 2.
- **Rail names and question wording:** stay as built by ruling (simpler names).
- **"Next: Commercial goals" (the next section's name in the button):** needs a new string with a name in it in 24 locales.
- **"Saved 2s ago" with a tick on the right:** the saved state is its own line; moving it is a behaviour-adjacent change in `SaveStatus`.
- **Goals tick-box cards with sub-lines and the info strip; the Thanks page with its four steps; the Check-your-answers rows with Edit buttons and info strip; the invite mail's brand mark and first-step box; the top bar tabs (Ads, Files, Team):** each is a rebuild with new content or new routes, not a style change.
- **Slider track:** the grey track with the thumb at the first step is "nothing picked yet" on purpose; the fill turns green once picked.
- **Text boxes (filled dark, count in the corner), "Other (please specify)" wording, upload file rows, Access partner block ticks:** not changed; the boxes are already filled dark in the build and the others need new strings or a backing question.
- **Part 3 screens (audio slots, extra files, script labels):** no frame; they follow the PL-6.3 look.
- **Not proven:** the new look was seen at 1600 and 390 in Chrome only, in the English locale; no test pins the styles yet (the step-6 Playwright spec adds checks).
