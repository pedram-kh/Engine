# A new concept

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The box for one concept: the persona it is for, its USPs, and the texts that make the idea of the video.

**How to get there.** Concepts (03-11) → Add concept. The same box, titled "Edit concept", opens from Edit in a concept's menu.

**In this picture.** The box as it opens for Slovakia: the first persona, SK1, is chosen, and its USPs are filled in from the matrix (Priority first, then Support). Nothing else is typed yet. The box is taller than the screen: the last fields are reached by scrolling inside it.

**The usual order.** Pick the persona; check the USPs; write the title, then the angle (or pick one of the persona's angles with the bulb) and the other texts; then Save.

![A new concept](12-agency-concept.png)

## The numbers

1. **Persona**: The persona of this market the concept is built on. Changing it fills the USPs again from that persona's matrix. Next: A list of the personas opens.
2. **Funnel stage**: No stage, top (TOFU), middle (MOFU) or bottom (BOFU) of the funnel. Next: A list opens.
3. **USPs**: The USPs the concept carries: filled from the persona's matrix, Priority first, then Support. The cross on a chip removes that USP. Next: A list of the wave's USPs opens.
4. **Angle suggestions**: The bulb in the Angle field: the persona's angles (03-05), to take one as the concept's angle. Next: A short list opens; a pick fills the Angle field.
5. **Cancel**: Closes the box. Nothing is saved. Next: The concepts are as before.
6. **Save**: Saves the concept. A click outside the box does not close it. Next: The box closes and the new concept is last in the market, "Awaiting client" and not sent.

## Also on this screen

- **The cross on a USP chip**: Removes that USP from the concept.
- **The title and the texts of the concept**: Funnel note (a few words on the stage, at most 40 characters), Concept title (the name of the idea, at most 120; it becomes the card's title), Product, Angle (the story of the video in one or two sentences; the bulb in it offers the persona's angles), Primary message, Hypothesis, Hook, Format / visual, the Key points (Add item, up to eight), Payoff and CTA (the call to action). All may stay empty; the last ones are further down in the box.

## Not shown in this picture

- Mistakes: "Fix the fields marked below.", "A market has at most 30 concepts.", "Choose a persona of this market."
- Edit, with another persona chosen: a choice to fill the USPs again from the new persona or to keep them.
- A persona with no angles: there is no bulb in the Angle field.

Opened in the run, to check that they still open, and closed again: 1, 2, 3, 4.

Read from: apps/main/src/modules/strategy/components/ConceptDialog.vue, core/i18n/locales/en/app.json (app.strategy.concepts.dialog, app.strategy.concepts.field). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
