# PL-6X.1 — design differences (portal questionnaire, agency side)

Status: **partial**. Written from reading the frames P01 and P04a to P04j (file `lYy90qzKk029vjoVCPExs2`) with `get_design_context`
and from the code. The built screens have **not** yet been opened in a browser at 1552 px, so no VISUAL difference is listed as
fixed. The agency screens have no frame; they follow the PL-5 look.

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

## Not yet done

- Browser check at 1552 and 390 px of every built screen, with the VISUAL table.
- Part 3 screens (audio slots, extra files, script labels).
