# Copying personas from another market

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** A market can start from the personas of another market of the same wave: they are copied with new codes, and their hand-written angles come along. The synced angles do not: they come from the new market's own matrix.

**How to get there.** Personas (03-05) → the tab of the market to fill → Copy from…

**In this picture.** A second wave of Oatvane, "Oatvane Summer", has two markets: Slovakia, with two personas, and Czechia, with none yet. Ada is on the Czechia tab; the box offers both Slovak personas, ticked.

**The usual order.** Choose the market to copy from; untick the personas that do not fit; press Copy; then adjust the copies and fill the matrix of the new market.

![Copying personas from another market](07-agency-persona-copy.png)

## The numbers

1. **Copy from**: The market to copy from: any other market of the wave that has personas. Next: A list of markets opens; the personas below change with it.
2. **SK1 · The parent out of the door · Katka**: A persona to copy; all are ticked at first. Untick the ones that do not fit this market. Next: The line below counts again.
3. **Cancel**: Closes the box. Nothing is copied. Next: Czechia still has no persona.
4. **Copy**: Copies the ticked personas in one go: if one cannot be copied, none is. The line above says how many the market will have, at most eight. Next: The copies appear in Czechia with new codes, as ordinary personas to change.

## Also on this screen

- **SK2 · The early shift worker · Milo**: The second persona of Slovakia, ticked as well.

## Not shown in this picture

- Over eight: "Copying n → Czechia would have m of 8: over the maximum." and Copy is shut.
- Personas with synced angles: "n synced angles are not copied. Fill the matrix of Czechia."
- A wave with one market (03-05): Copy from… is shut.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/strategy/components/PersonaCopyDialog.vue, strategy/components/PersonasStep.vue (canCopy), core/i18n/locales/en/app.json (app.strategy.persona.copy), apps/api/app/Modules/Strategy/Services/PersonaService.php (header). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
