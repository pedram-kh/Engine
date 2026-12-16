# A new persona

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The box for one persona of a market: who they are, the job the product does for them, and what moves them.

**How to get there.** Personas (03-05) → Add persona. The same box, titled "Edit persona", opens from Edit in a card's menu.

**In this picture.** The box as it opens for Slovakia: nothing typed yet; the pronoun is "They / them".

**The usual order.** Title and name first (the only fields that must be filled); then the summary and the core job; the lists as far as they are known; then Save.

![A new persona](06-agency-persona.png)

## The numbers

1. **Code**: A short code, two to eight letters or digits, unique in the market. Left empty, it is given by itself (the field says "Automatic" while you are in it). Next: Shown on the card, in the matrix and on the concepts.
2. **Title**: Who the persona is, in a few words (at most 60 characters). Next: It becomes the card's title.
3. **Name**: A first name for the persona, made up: "An invented name for the persona, not a real person." It is never sent to the AI service. Next: Shown under the title.
4. **Pronoun**: She / her, He / him or They / them. It changes only the wording of the labels ("What she tells herself"). Next: A list opens.
5. **Summary**: The persona in one or two sentences (at most 300 characters). Next: Shown at the top of the card.
6. **Core job**: The job the product does for this persona. Next: Shown on the card under "Core job".
7. **Emotional drivers: Add item**: Adds a line to the list "Emotional drivers"; up to six lines of 120 characters. Each line has a cross to remove it. Next: An empty line appears to type in.
8. **Values & goals: Add item**: The same for "Values & goals". Next: An empty line appears.
9. **What they tell themselves: Add item**: The same for "What they tell themselves". Next: An empty line appears.
10. **What they need**: What the persona needs from the product. Next: Shown on the card.
11. **Barriers & frictions: Add item**: The same for "Barriers & frictions". Next: An empty line appears.
12. **Cancel**: Closes the box. Nothing is saved. Next: The personas are as before.
13. **Save**: Saves the persona. A click outside the box does not close it. Next: The box closes and the new card is last in the market.

## Not shown in this picture

- Mistakes, under the field: "Enter a title.", "Enter a name.", "Use 2–8 letters or digits.", "This code is used by another persona in this market."
- The market already has eight: "This market already has the maximum number of personas."

Opened in the run, to check that they still open, and closed again: 4.

Read from: apps/main/src/modules/strategy/components/PersonaDialog.vue, strategy/components/ListField.vue, apps/api/app/Modules/Strategy/StrategyLimits.php, core/i18n/locales/en/app.json (app.strategy.persona). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
