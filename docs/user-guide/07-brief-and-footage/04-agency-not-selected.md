# Telling creators they were not selected

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency.

**What it is for.** Creators who were in the running but were not chosen are told so, in the app and by e-mail, with the note if the agency writes one; a creator who was never told she was accepted hears nothing more (her application simply reads as not selected). Their places in the wave end: their scripts are archived, the client no longer sees them, and they can be invited again later. "Tell them they were not selected" on one card (07-02) opens the same box for that creator alone.

**How to get there.** Strategy & Scripts → step "Creators" → "All remaining candidates…" above the cards. For one creator: "Tell them they were not selected" on her card.

**In this picture.** Opened over the creators of Slovakia. Lena Varga (invited, she said yes) and Nina Holub (she applied, Ada accepted her without telling her: her card reads "Not told yet") are ticked; Mira Novak, whom Oatvane approved and whose brief is not sent yet, is in the list too, not ticked ("2 of 3 ticked"). Nothing is typed and nothing is sent: the box is closed with Cancel. (In the example Ada then tells each of them from her card, Lena with a short note: 07-10.)

**The usual order.** Tick the creators who were not chosen (or Tick all); write a short note if you want to; press Tell them.

![Telling creators they were not selected](04-agency-not-selected.png)

## The numbers

1. **Tick all**: Ticks every creator in the list. Next: The count beside it reads, for example, "3 of 3 ticked".
2. **Mira Novak (not ticked)**: Every creator of the market who has not been sent a brief is in the list, Mira too. Oatvane approved her: ticked, she would make the box ask for "I know. Tell them anyway." first. Next: A tick changes the count above the list.
3. **Lena Varga (ticked)**: A creator of the market who has not been sent a brief; ticked, she is told with the others. Next: The count above the list changes.
4. **Nina Holub (ticked)**: As above. She applied and was accepted without being told, so nothing is sent to her: her place ends, and her application reads as not selected. Next: As above.
5. **Note to the creator (optional)**: A few words for the creators who are told: the same note goes to each. Plain text, up to 500 characters. Next: They read it on their job page, under "A note from the agency" (07-10).
6. **Cancel**: Closes the box; nothing is sent. A click outside the box does not close it. Next: The creators step, as before.
7. **Tell them**: Tells the ticked creators they were not selected. It cannot be undone, but they can be invited again. Next: The box lists each creator with what happened ("Told", or "Not selected, not told" for a creator who had not been told anything), with Done. Their cards read "Not selected"; on the board they move to Dropped.

## Not shown in this picture

- One creator: "Tell them they were not selected" on her card opens the same box for her alone: "Lena Varga will be told, by email and in the app, that they were not selected for this campaign.", the note, Cancel and Tell them; then "Lena Varga was told they were not selected."
- Approved by the client: when a ticked creator was approved by the brand, a yellow line says "The client approved this creator." and Tell them waits for a tick on "I know. Tell them anyway."
- Applications still pending: a line says how many, and that they are closed from the campaign's Applications tab; they are not in this list.
- A creator already filming is shown shut, with why ("This creator is already filming or further along…").
- No one left: "There are no candidates left to tell."

Read from: apps/main/src/modules/strategy/components/NotSelectedBulkDialog.vue, NotSelectedDialog.vue, strategy/notSelectedLogic.ts, CreatorsStep.vue (the notices), WaveCreatorCard.vue ("Not told yet"), core/i18n/locales/en/app.json (app.strategy.creators.notSelected), apps/api/app/Modules/Strategy/Services/NotSelectedService.php, apps/api/app/Modules/Campaigns/Services/WaveApplicantCandidates.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
