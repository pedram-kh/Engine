# Telling a creator she was not selected

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency.

**What it is for.** A creator who was in the running but was not chosen is told so, in the app and by e-mail, with a note if the agency writes one. Her place in the wave ends: her scripts are archived, the client no longer sees her, and she can be invited again later. The box "All remaining candidates…" (07-02) does the same for several creators at once.

**How to get there.** Strategy & Scripts → step "Creators" → "Tell them they were not selected" on the creator's card. For several: "All remaining candidates…" above the cards.

**In this picture.** Opened for Lena Varga, whom Oatvane has not decided on. Nothing is typed and nothing is sent: the box is left open. (In the example Ada then tells her, with a short note: 07-10.)

**The usual order.** Write a short note if you want to; press Tell them.

![Telling a creator she was not selected](04-agency-not-selected.png)

## The numbers

1. **Note to the creator (optional)**: A few words for her. Plain text, up to 500 characters. Next: She reads it on her job page, under "A note from the agency" (07-10).
2. **Cancel**: Closes the box; nothing is sent. A click outside the box does not close it. Next: The creators step, as before.
3. **Tell them**: Tells her she was not selected. It cannot be undone, but she can be invited again. Next: The box closes with "Lena Varga was told they were not selected." Her card reads "Not selected"; her card on the board moves to Dropped.

## Not shown in this picture

- Approved by the client: when the brand approved her, a yellow line says "The client approved this creator." and Tell them waits for a tick on "I know. Tell them anyway."
- Never told anything: for a candidate the agency never wrote to, the box says she "has not been told anything so far" and the notice after is "… was moved to Not selected. They had not been told anything, so nothing was sent."
- Several at once ("All remaining candidates…"): a box lists each candidate of the market not yet sent a brief, with "Tick all" and "n of n ticked"; a creator already filming is shown shut, with why. One note goes to all; after "Tell them" it lists who was told ("Told") and who was not, with Done.

Read from: apps/main/src/modules/strategy/components/NotSelectedDialog.vue, NotSelectedBulkDialog.vue, strategy/notSelectedLogic.ts, CreatorsStep.vue (the notices), core/i18n/locales/en/app.json (app.strategy.creators.notSelected), apps/api/app/Modules/Strategy/Services/NotSelectedService.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
