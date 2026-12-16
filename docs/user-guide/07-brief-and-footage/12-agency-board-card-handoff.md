# The brief and the footage on the board

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team.

**What it is for.** A creator of a wave has, on her board card's Detail tab, the same brief and footage lines as on the creators step: where the brief stands, the footage, and the dates. Review footage opens the same window as 07-11.

**How to get there.** The campaign → Board → the creator's card → Detail.

**In this picture.** Mira Novak, under "Brief": "Confirmed" (her job is confirmed: the brief was sent) and "Acknowledged" (she pressed "I have read it"); under "Footage": "Submitted", "0 of 7 approved · re-film: 0"; then her three dates and the offer.

**The usual order.** Open the card to see where the creator stands; press Review footage when it is submitted.

![The brief and the footage on the board](12-agency-board-card-handoff.png)

## The numbers

1. **Close (the cross)**: Closes the window. Next: The board, as before.
2. **Detail**: The creator, the campaign, the brief and the footage, the offer and the steps of the work (here). Next: The tab opens.
3. **Review footage**: The footage window (07-11). Next: The window opens over the board.

## Also on this screen

- **The other tabs (Messages, Movement history, Profile)**: The messages with the creator, the card's moves on the board, and her profile (stage 02).
- **The campaign and the brand (under the name)**: Open the campaign's page and the brand's page.

## Not shown in this picture

- Before the brief is sent, the lines read "Not ready" or "Ready to send", with why, and there is no footage line.
- Declined: "Declined" with her reason.

Opened in the run, to check that they still open, and closed again: 3.

Read from: apps/main/src/modules/boards/components/BoardCardDrawer.vue, WaveHandoffDetail.vue, core/i18n/locales/en/app.json (app.strategy.handoff.chip, app.strategy.footage). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
