# The creators of a market

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Step 5: which creators make the wave's videos in each market, and which persona each one speaks for. The creators come from the campaign made for the wave: those who applied and those who were invited. Each card follows the creator's place on the campaign board.

**How to get there.** Strategy & Scripts → step "Creators", then the market's tab.

**In this picture.** Slovakia has two creators, both from the campaign and both "Accepted": Mira Novak (SK-C1, for SK1 "The parent out of the door") and Lena Varga (SK-C2, for SK2 "The early shift worker"). No creator speaks for SK3, so a line says "No creator in play for: SK3". The client has not answered yet ("No answer from the client yet"); the brief is "Not ready" for both.

**The usual order.** Add creators from the campaign (05-04); give each a persona; write their scripts (05-06); share the step with the client (stage 06). Once the brand has approved its creators, tell the others they were not selected (07-04) and send the brief (07-03).

## Picture a: The top of the step, the dates for creators and the coverage line

![The creators of a market, picture a](03a-agency-creators.png)

1. **Back to wave**: Back to the wave page. Next: The wave page opens (02-06).
2. **Preview as client**: Shows the strategy as Oatvane's people would see it in the portal. Nothing is saved or sent from the preview. Next: The preview opens (04-04).
3. **Share with client**: Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Creators and Scripts are shared there too (stage 06). Next: The sheet opens at the side (04-01). Who: Changing what is shared: an admin or a manager only. A staff member sees the sheet but cannot change it.
4. **Strategy steps**: The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts (stage 03), then Creators and Scripts. Pressing a step opens it. Next: That step opens on this page.
5. **Slovakia**: The market whose creators are shown. The number beside the name is how many creators it has. Next: The step shows that market's part. A wave with several markets has a tab for each.
6. **Countries in Slovakia**: Lists the countries the market covers. Next: A small list opens; a click outside closes it.
7. **Notes (0)**: Internal notes on this step for this market, for the agency's team; the client never sees them. Next: The notes open in a panel at the side (as on 03-14).
8. **All remaining candidates…**: Tells several candidates at once that they were not selected: they are told, their scripts are archived and the client no longer sees them. Next: A box lists the candidates to tick (07-04). Who: An admin or a manager only.
9. **Add creators**: Opens the campaign's applicants and invitees, filtered to this market's countries, to add some to the wave. Next: The box "Add creators to Slovakia" opens (05-04).

## Picture b: The creators' cards

![The creators of a market, picture b](03b-agency-creators.png)

10. **Slot code**: The creator's short code in this wave; her scripts carry it (SK-C1 on 05-06). Press it to change it, in place. Next: The code becomes a box to type in; Enter, or a click elsewhere, saves it.
11. **Persona**: The persona this creator speaks for. Her scripts take their brief from it: the persona, its USPs and its angles. Next: A list of the market's personas opens; the choice saves at once.
12. **Profile**: Shows the creator's profile, as on the campaign, without leaving the step. Next: The profile opens in a box.
13. **Replace**: Swaps this creator for another from the campaign: the slot, its code and its persona stay; the client's answers on the old creator go. If she has scripts, the box asks whether they go to the new creator (the default) or are archived. Next: The box "Replace Mira Novak" opens, as 05-04 with one creator to pick.
14. **Remove**: Takes the creator out of the wave: her board card goes back to where it was and the slot is deleted. The campaign itself is not changed. A box asks first. Next: The box "Remove this creator from the wave?" opens; for a creator with scripts it also asks what becomes of them.

## Also on this screen

- **Dates for creators**: The dates and the notes every brief of this wave starts from: Acknowledge by, Film by, Upload by, and Notes for creators, with Save (07-02).
- **The comment bubble and Comments, on each card**: The comments on this creator, written by the client and by the agency. They stay empty until the creators are shared with the client (stage 06).
- **Record on the client's behalf, on each card**: Writes down the client's answer on this creator when it came by phone or in a meeting (06-03). An admin or a manager only.
- **Tell them they were not selected, on each card**: Tells this creator that the brand chose others, with a note if wished (07-04). An admin or a manager only.
- **Lena Varga's card**: The same controls as Mira Novak's card, for Lena (SK-C2, persona SK2).
- **Add creators (the tile)**: The same as Add creators at the top.

## Not shown in these pictures

- No creator yet: "Add creators" in the middle of the page (05-04 starts from there).
- A wave whose campaign has no applicant and no invitee: the box says "No applicants or invitees yet" and links to the campaign.
- A creator who applied and was accepted by the agency but not yet told: the card reads "Not told yet", and messages to them wait (05-02). Sending the brief is what tells them (07-02, 07-03).
- After the client's answer (stage 06): each card shows it, with History (05-05).
- At the most creators a market or a wave may have: "Maximum of … creators reached …", and Add creators is shut.

Opened in the run, to check that they still open, and closed again: 3, 6, 7, 11, 12, 13, 14 (of these, 14 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/strategy/components/CreatorsStep.vue, strategy/components/WaveCreatorCard.vue (slot), strategy/components/WaveHandoffPanel.vue, strategy/components/StrategyConfirmDialog.vue, strategy/components/NotSelectedDialog.vue, NotSelectedBulkDialog.vue (test ids), strategy/components/NotesSheet.vue (test ids), components/CreatorProfileDialog.vue (test ids), strategy/pages/StrategyPage.vue (canManage, canDecide), core/i18n/locales/en/app.json (app.strategy.creators), apps/api/app/Modules/Strategy/Http/Resources/WaveCreatorPresenter.php, apps/api/app/Modules/Strategy/Services/WaveCreatorService.php (add). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
