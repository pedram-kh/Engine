# A new USP

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The box for one USP: its title, what it means, the creative angle, and the line the copy starts from.

**How to get there.** USPs (03-01) → Add USP. The same box, titled "Edit USP", opens from Edit in a card's menu.

**In this picture.** The box as it opens: nothing typed yet.

**The usual order.** The title first, then the explainer; the creative angle and the copy seed when the idea is clear; then Save.

![A new USP](02-agency-usp.png)

## The numbers

1. **Title**: The USP in a few words, at most 40 characters. The only field that must be filled. Next: It becomes the card's title, and the name of the USP in the matrix and on the concepts.
2. **Explainer**: What the USP means, at most 400 characters. Next: Shown on the card under "Explainer".
3. **Creative angle**: The idea a video could be built on, at most 300 characters. Next: Shown on the card under "Creative angle".
4. **Copy seed directions**: The line the copywriters start from, at most 300 characters. Next: Shown on the card under "Copy seed directions".
5. **Cancel**: Closes the box. Nothing is saved. Next: The USPs are as before.
6. **Save**: Saves the USP. A click outside the box does not close it, so nothing typed is lost by mistake. Next: The box closes and the new card is last in the row. Its colour is set by itself ("The colour is set automatically.").

## Not shown in this picture

- Mistakes, under the field: "Enter a title." and "Use at most 40 characters." (and the same for the other limits).
- The wave already has six: "The wave already has the maximum number of USPs."
- Edit, when someone else deleted the USP meanwhile: "This was removed by someone else. Close and reload." and the button reads Close.

Read from: apps/main/src/modules/strategy/components/UspDialog.vue, apps/api/app/Modules/Strategy/StrategyLimits.php, core/i18n/locales/en/app.json (app.strategy.usp). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
