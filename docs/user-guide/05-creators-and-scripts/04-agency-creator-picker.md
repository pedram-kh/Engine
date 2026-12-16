# Adding creators from the campaign

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The creators of a wave come from its campaign: those who applied and those the agency invited. The box lists them, filtered to the market's countries; tick the ones to add, and choose the persona they speak for.

**How to get there.** Creators (05-03) → Add creators.

**In this picture.** Nobody is in the wave yet. The campaign "Oatvane Spring campaign" has three creators in Slovakia: Lena Varga, invited and "Accepted"; Mira Novak, invited and not yet answered ("Contacted"); and Nina Holub, who applied to the campaign and has had no answer ("Shortlisted", "Applied"). Ada has ticked Mira; nothing is added yet.

**The usual order.** Tick the creators; choose the persona they speak for, or leave it to choose per creator later; press Add. They appear in the step as cards, in the order they were added.

![Adding creators from the campaign](04-agency-creator-picker.png)

## The numbers

1. **Close**: Closes the box; nobody is added. Next: The creators step, as before.
2. **Search creators**: Finds creators of the campaign by name. Next: The list shows the creators that match.
3. **Remove the filter SK**: The list starts filtered to the market's countries. This takes the country off, to see the campaign's creators from elsewhere. Next: The list shows more creators; the count beside "Pre-filtered to this market" changes.
4. **Mira Novak's card**: Ticks the creator, or takes the tick off. Each card says where the creator is, their languages, their status on the campaign and whether they applied or were invited. A creator already in the wave says so and cannot be ticked. Next: The foot counts the ticked creators and names them.
5. **Assign persona**: The persona for all the ticked creators, or "Choose per creator later". Next: A list of the market's personas opens.
6. **Cancel**: Closes the box; nobody is added. Next: The creators step, as before.
7. **Add 1 creator**: Adds the ticked creators to the market, each with a slot code (SK-C1, SK-C2, …) and the persona chosen. The line above says how many the market has, of the most it may have. Next: The box closes; the cards appear in the creators step (05-03).

## Also on this screen

- **Lena Varga's card**: The same as Mira Novak's card; not ticked.
- **Nina Holub's card**: The same as Mira Novak's card; not ticked. Its tag reads "Applied" where the others read "Invited": she applied to the campaign herself.

## Not shown in this picture

- No applicant and no invitee: "No applicants or invitees yet" and "Open the campaign".
- Nothing matches the search or the filter: "No creators match".
- A creator not on the campaign any more: "Invite again from the campaign first".
- Replace (from a card, 05-03): the box is titled "Replace …", one creator can be ticked, and it asks what happens to the scripts (carried over or archived).

Opened in the run, to check that they still open, and closed again: 5.

Read from: apps/main/src/modules/strategy/components/CreatorPickerDialog.vue, strategy/components/WaveCreatorCard.vue (picker), core/i18n/locales/en/app.json (app.strategy.creators.picker). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
