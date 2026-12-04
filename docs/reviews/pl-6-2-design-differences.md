# PL-6.2 stage 2: design differences

No design frame exists for the screens listed below. They were built from the rulings (Q1-Q10, H7-H9, C1-C5)
and the existing design language, so there is nothing to compare them with.

## Screens with no frame

- Creator brief page (scripts as sent, notes, three dates, "updated" mark, Acknowledge)
- Send dialog (scripts, three dates, block refusal, warn with "send anyway", the English-only note)
- Decline dialog (required reason, confirmation)
- Change dates dialog
- "Dates for creators" and "Notes for creators" block on the wave
- Settings: agency hand-off rule fields
- "Ready to send" mark with reasons
- "Updated" mark on the creator's brief
- The blue information line "Working on another campaign, <dates>" (Send dialog, wave creator card, board drawer)
- The board card drawer's Detail tab for a wave hand-off (brief state, dates, offer)
- The calendar entry for a brief: the creator's agenda row and wash, and the other agency's wash on its roster page
- The quiet line "This creator has not been told they were accepted." above the agency's composer
- A row for an accepted-but-not-told applicant in the campaign Messages tab and in the main Messages list
- The portal home with two shared waves

## Differences against existing screens (where a frame exists)

| Screen                                      | Difference                                                                                   | Kind                          |
| ------------------------------------------- | -------------------------------------------------------------------------------------------- | ----------------------------- |
| Wave creator card                           | A "Brief" row is added under the answer (state chip, reasons, actions)                       | Visual                        |
| Wave creators step                          | The dates and notes block sits above the market tabs                                         | Visual                        |
| Creator wave card                           | A "Confirmed" chip and an "Open brief" action                                                | Visual                        |
| Creator job page (C2)                       | Reads "You're invited as a candidate" when the wave wording applies                          | FUNCTIONAL (wording by state) |
| Client answer bar                           | A locked answer reads "locked since the brief was sent" and offers no undo                   | FUNCTIONAL                    |
| Availability calendar                       | Another agency's campaign work is shown as information only                                  | FUNCTIONAL                    |
| Agency chat                                 | Writing to an accepted-but-not-told applicant is allowed, with a quiet line                  | FUNCTIONAL (C1)               |
| Creator routes                              | The brief route is closed with the flag off (H8 allow-list plus test)                        | FUNCTIONAL                    |
| Campaign page (wave)                        | No Payments tab on a wave campaign; Drafts stays                                             | FUNCTIONAL (F5)               |
| Campaign page (wave)                        | Creator words are Confirmed, Declined, Not selected (not Accepted, Contracted)               | FUNCTIONAL (F4)               |
| Board card drawer                           | The Detail tab shows the brief state and dates, none of draft, posting or contract steps     | FUNCTIONAL (F3)               |
| Board card drawer                           | Movement history reads in plain words ("brief sent to the creator")                          | FUNCTIONAL (F6)               |
| Creator availability                        | One named entry per brief that opens the brief; it informs and never prevents                | FUNCTIONAL (F1, Q2)           |
| Agency roster page                          | Another agency's campaign work shows as dates only, no campaign or brand                     | FUNCTIONAL (F2)               |
| Send dialog                                 | Information (blue), warning with "Send anyway" (amber) and refusal (red) are three states    | FUNCTIONAL (A1)               |
| Send, Send again, Send update, Change dates | Admin and manager only; staff read the state                                                 | FUNCTIONAL (ruling)           |
| Main Messages page                          | An accepted-but-not-told applicant is listed under the wave campaign filter and under Direct | FUNCTIONAL (A2)               |
| Creator brief page                          | The setting of the video is shown; no time-zone line                                         | FUNCTIONAL (F8)               |
| Walk data                                   | The walk seed turns the unified Messages inbox on                                            | FUNCTIONAL (walk only)        |

## Notes

- All new strings exist in 24 locales. They are machine-written and not reviewed by native speakers.
- A script with no story fields or no lines shows no empty card on the creator's brief page (found at 390 px, fixed).
- Baselines were not re-recorded.
