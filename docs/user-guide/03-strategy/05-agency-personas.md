# The personas

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Step 2: the people the wave speaks to in one market, two to eight of them. Each card says who the persona is, the job the product does for them, and the creative angles that unlock them: one line for each USP that matters to them.

**How to get there.** Strategy & Scripts → step "Personas", then the market's tab.

**In this picture.** Slovakia has three personas: SK1 "The parent out of the door" (Katka), SK2 "The early shift worker" (Milo) and SK3 "The desk starter" (Sona). Most angles are synced from the messaging matrix. SK3's angle on "Warm in ninety seconds" was written by hand before the matrix was filled, and the matrix now says something else, so the card says "Differs from the matrix line."

**The usual order.** Add the personas (03-06), or copy them from another market of the wave (03-07); fill the matrix (03-08), which writes most of their angles; add a hand-written angle only where the matrix has none.

## Picture a: The top of the page and the first two personas

![The personas, picture a](05a-agency-personas.png)

1. **Back to wave**: Back to the wave page. Next: The wave page opens (02-06).
2. **Preview as client**: Shows the strategy as Oatvane's people would see it in the portal. Nothing is saved or sent from the preview. Next: The preview opens (04-04).
3. **Share with client**: Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Until something is shared there, the client sees nothing of this page. Next: The sheet opens at the side (04-01). Who: Changing what is shared: an admin or a manager only. A staff member sees the sheet but cannot change it.
4. **Strategy steps**: The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts, then Creators and Scripts (stage 05). Pressing a step opens it. A step marked complete shows a tick. Next: That step opens on this page.
5. **Mark as complete**: Says the step is done for this market. With two personas or more it is marked at once, with no box; with fewer, a box asks first (as on 03-15). It locks nothing. Next: The bar reads "Complete" with your name and the date.
6. **Expand notes**: Opens the notes of this step in a large panel, for a long thread. Next: The panel opens at the side; Escape, or the same button in the panel, closes it.
7. **Notes**: Internal notes on this step, for the agency's team; the client never sees them. Type in the box and press Add note. Next: The note is listed with your name and the time. Notes work as on 03-14.
8. **Slovakia**: The market whose personas are shown. The number beside the name is how many personas it has; a dot means fewer than two. Next: The step shows that market's part. A wave with several markets has a tab for each.
9. **Countries in Slovakia**: Lists the countries the market covers. Next: A small list opens; a click outside closes it.
10. **Copy from…**: Copies personas from another market of the same wave. Shut here: Slovakia is the wave's only market. Next: The copy box opens (03-07).
11. **Add persona**: Starts a new persona in this market. At eight, the button is shut. Next: The box "Add persona" opens (03-06).
12. **Actions for Katka**: Edit the persona (in the same box as Add persona) or delete it. Delete first lists what goes with it: its angles and its matrix cells. A persona that a concept is built on cannot be deleted: the box lists the concepts and links to them. Next: A menu opens.
13. **Change it in the Messaging matrix**: A synced angle is the message line of a Priority or Support cell of the matrix; it is changed there, not here. Next: The matrix opens (03-08).
14. **Add angle from USPs**: Writes an angle by hand for a USP that has none for this persona yet. Pick the USP from the list ("Linked" marks the ones that have one), write the line, at most 140 characters, and press Add. Next: The angle is listed as "Manually added".

## Picture b: The third persona, with a hand-written angle

![The personas, picture b](05b-agency-personas.png)

15. **Actions for the Warm in ninety seconds angle**: Only a hand-written angle has this menu: edit its words in place, or remove it (a box asks first: "Remove this angle?"). Next: A menu opens.
16. **See the matrix cell**: The hand-written angle says something else than the matrix line of the same cell. This shows the cell, where one line can be kept (03-10). Next: The matrix opens at that cell (03-08).

## Also on this screen

- **Record on the client's behalf**: Writes down the client's answer to this section when it came by phone or in a meeting (04-12). An admin or a manager only.
- **Show history and Comments**: The client's earlier answers to this section, and the comments the client and the agency write on it. Both stay empty until the section is shared with the client (stage 04).
- **The menus of the other personas**: The same menu for each persona.
- **Change it in the Messaging matrix (the other angles)**: The same on every synced angle.
- **Add angle from USPs (the other personas)**: The same on every persona card.
- **Add persona (the tile)**: The same as Add persona; it also says how many of the eight are used.

## Not shown in these pictures

- No persona yet: "No personas for Slovakia yet" and "Add 2 to 8 personas to describe who you are writing for in this market.", with an Add persona button.
- One persona: "Add at least 2 personas for Slovakia." and a dot on the market's tab.
- A wave with several markets: one tab for each, and Copy from… opens (03-07).
- Delete, on a persona no concept uses: "Delete Katka?" with the angles and cells that go with it; the red button deletes them all.

Opened in the run, to check that they still open, and closed again: 3, 6, 9, 12, 14, 15, "The menus of the other personas", "Add angle from USPs (the other personas)".

Read from: apps/main/src/modules/strategy/components/PersonasStep.vue, strategy/components/PersonaCard.vue, strategy/components/AngleBlock.vue, strategy/components/MarketTabs.vue, core/i18n/locales/en/app.json (app.strategy.persona, app.strategy.angle), apps/api/app/Modules/Strategy/Services/MatrixService.php (manual angles are kept). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
