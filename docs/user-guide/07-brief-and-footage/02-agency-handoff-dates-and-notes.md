# Dates and notes for the creators of a wave

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The agency's team. An admin or a manager sets the dates, sends the brief and tells a creator she was not selected; a staff member sees all of it, shut. An editor never sees this page.

**What it is for.** Above the creators of the wave, the dates every brief of this wave starts with and the notes every creator gets with it. On each card, under "Brief", whether the brief can go to that creator yet, and the button that sends it (07-03).

**How to get there.** Strategy & Scripts → step "Creators".

**In this picture.** Ada has set the three dates (in three, twelve and sixteen days) and the notes ("Film in daylight, …"); nothing is changed since, so Save is shut. Oatvane has approved Mira Novak and her script, so her card reads "Ready to send" (picture b shows her whole card, with the others beside it). Lena Varga, the second creator in Slovakia, is not decided: her card reads "Not ready", with why under it. Nor is Nina Holub, who applied to the campaign and whom Ada has just accepted without telling her: her card reads "Not told yet" and has no brief part, since no brief can go to a creator who has not been told she is in (05-02).

**The usual order.** Set the three dates and the notes for the wave; Save. Then, on each card that reads "Ready to send", press Send brief (07-03). Creators who were not chosen are told so (07-04).

## Picture a: The step, and "Dates for creators"

![Dates and notes for the creators of a wave, picture a](02a-agency-handoff-dates-and-notes.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

1. **Slovakia**: The market whose creators are shown, with how many there are. A wave with several markets has a tab for each; the dates and notes are the wave's, the same in every market. Next: The step shows that market's creators.
2. **Countries in Slovakia**: Lists the countries the market covers. Next: A small list opens; a click outside closes it.
3. **Notes**: The team's internal notes on this market's creators; the number is how many there are. The client and the creators never see them. Next: The notes open in a sheet at the side (as 03-14).
4. **All remaining candidates…**: Tells several creators at once that they were not selected: a box lists every candidate of the market who has not been sent a brief, to tick (07-04 says more). Next: The box "All remaining candidates" opens. Nothing is sent until "Tell them" is pressed in it. Who: An admin or a manager.
5. **Add creators**: Adds creators to this market from the campaign's applicants and invitees (05-04). Next: The list of creators to add opens (05-04).
6. **Acknowledge by**: The day by which each creator of this wave presses "I have read it" on her brief. Left empty, the rule in Settings is used (07-01): that many working days after the send. Next: A calendar opens under the field; a day is chosen there (no day before today).
7. **Film by**: The day by which the filming is done. Next: As above.
8. **Upload by**: The day by which the footage is uploaded. The three dates must be in this order: acknowledge, film, upload. Next: As above. Out of order, a red line says "The dates must be in this order: acknowledge, film, upload."
9. **Notes for creators**: What every creator of the wave should know for the filming. Plain text, up to 4000 characters. Next: Kept with Save. Every brief sent after that carries these notes ("Notes from the agency" on the creator's brief, 07-05); briefs sent before keep theirs.
10. **Save**: Saves the three dates and the notes for the wave. Shut until something is changed. Next: "Saved" shows beside the button. Nothing is sent to anyone.

## Picture b: The creators' cards: Mira Novak's brief, ready to send

![Dates and notes for the creators of a wave, picture b](02b-agency-handoff-dates-and-notes.png)

11. **Tell them they were not selected**: Tells this creator she was not selected and ends her place in the wave (07-04). Shown on a creator who has not been sent a brief. Next: A box asks first, with a note to her (07-04). For Mira, whom Oatvane approved, it also asks for a tick: "I know. Tell them anyway." Who: An admin or a manager.
12. **Brief: Ready to send**: Where the brief to this creator stands. "Ready to send": the brand has approved her and every one of her scripts. Next: Nothing to press. After the send it reads "Brief sent", then "Viewed" and "Acknowledged" (see "Not shown").
13. **Send brief**: Sends the brief to this creator. Shown only when the card reads "Ready to send": the brand has approved the creator and every one of her scripts. Next: A box shows what goes and asks for the dates once more (07-03).

## Also on this screen

- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).
- **The steps (USPs to Scripts)**: Each opens that step of the strategy (03-01).
- **The card's other buttons (the slot code, Persona, Profile, Replace, Remove)**: Numbered in 05-03, where the card is the subject; they work the same here.
- **Tell them they were not selected, on the other cards**: The same as on Mira's card (numbered above), for that creator.
- **Add creators (the tile after the cards)**: The same as Add creators above the cards (05-04).
- **The client's answer on the card (its history, comments, and recording an answer for the client)**: Numbered in 05-03 and 06-03; here it shows that Oatvane approved Mira.

## Not shown in these pictures

- After the send the card reads "Brief sent", then "Viewed", "Acknowledged", or "Overdue" when the first date has passed, with the dates under it ("Acknowledge by … · Film by … · Upload by …") and Send again, Send update and Change dates; "Declined" with her reason if she declined (07-06).
- Footage: once a brief is sent, a second line on the card says how far the footage is ("Not started", "Uploading 3 of 7", "Submitted") with Review footage (07-11).
- A staff member sees the panel shut, without Save, and no Send brief.
- A creator who applied and was accepted without being told: her card reads "Not told yet" beside the Brief block, and Send brief is there once she is ready; sending tells her she is confirmed (07-03).

Opened in the run, to check that they still open, and closed again: 2, 4, 5, 6, 7, 8, 11, 13 (of these, 4, 11, 13 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/strategy/components/CreatorsStep.vue, strategy/components/WaveHandoffPanel.vue, HandoffDateField.vue, strategy/components/WaveCreatorCard.vue (the whole card; the "Brief" block numbered), strategy/handoffLogic.ts, core/i18n/locales/en/app.json (app.strategy.handoff, app.strategy.creators.notSelected), apps/api/app/Modules/Strategy/Handoff/HandoffDates.php, apps/api/app/Modules/Strategy/Policies/WaveStrategyPolicy.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
