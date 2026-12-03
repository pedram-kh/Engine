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

## Differences against existing screens (where a frame exists)

| Screen                | Difference                                                                  | Kind                          |
| --------------------- | --------------------------------------------------------------------------- | ----------------------------- |
| Wave creator card     | A "Brief" row is added under the answer (state chip, reasons, actions)      | Visual                        |
| Wave creators step    | The dates and notes block sits above the market tabs                        | Visual                        |
| Creator wave card     | A "Confirmed" chip and an "Open brief" action                               | Visual                        |
| Creator job page (C2) | Reads "You're invited as a candidate" when the wave wording applies         | FUNCTIONAL (wording by state) |
| Client answer bar     | A locked answer reads "locked since the brief was sent" and offers no undo  | FUNCTIONAL                    |
| Availability calendar | Another agency's campaign work is shown as information only                 | FUNCTIONAL                    |
| Agency chat           | Writing to an accepted-but-not-told applicant is allowed, with a quiet line | FUNCTIONAL (C1)               |
| Creator routes        | The brief route is closed with the flag off (H8 allow-list plus test)       | FUNCTIONAL                    |

## Notes

- All new strings exist in 24 locales. They are machine-written and not reviewed by native speakers.
- A script with no story fields or no lines shows no empty card on the creator's brief page (found at 390 px, fixed).
- Baselines were not re-recorded.
