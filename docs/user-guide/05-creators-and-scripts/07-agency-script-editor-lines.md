# A script line, opened

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** A line of the script is one take to the camera: what the creator says, in English and in the market's language, what the viewer sees, the B-roll shots filmed for it, and pictures for the creator. In the creator's brief each line, and each of its B-roll shots, gets an upload place (07-08).

**How to get there.** The script editor (05-06) → the arrow at the right of a line.

**In this picture.** Line 2 of Mira Novak's Script 1 is opened: "One cup has 14 grams of protein, from oats and peas.", with its Slovak beside it. It has no visual, no B-roll shot and no picture yet.

**The usual order.** Write the line in English, then in Slovak; say what the viewer sees and how it is filmed; add the B-roll shots to film on the side; tick the call to action on the line that asks to buy.

![A script line, opened](07-agency-script-editor-lines.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **Move Line 2**: The handle: drag the line up or down. The numbers follow the new order. Next: The lines are saved in their new order.
2. **Comments on Line 2**: The comment icon of this line, with the number of open comments on it. Next: The comments open at this line's group.
3. **Collapse line**: Folds the line to one row again: its first words, its visual and how many shots and pictures it has. Next: The line folds (as on 05-06).
4. **Options for line 2**: Duplicate the line, move it up or down, or delete it. Next: A menu opens; Delete asks first ("Delete line 2?", with its shots and pictures).
5. **Spoken text (EN)**: What the creator says on this line, in English. Next: Saves by itself; the estimate of the length above changes with it.
6. **Spoken text (SK)**: The same line in Slovak, the language Mira films in. Next: Saves by itself.
7. **Shot type**: How the line is filmed (for example a close-up or the creator talking to the camera). Next: A list of shot types opens.
8. **Visual**: What the viewer sees on this line. Optional. Next: Saves by itself.
9. **Add shot**: Adds a B-roll shot to film for this line: a code (2_1, 2_2, … on line 2), its shot type and what the viewer sees, in English. Each shot becomes one more upload place in the brief. Next: A shot row appears, ready to describe.
10. **This line is a call to action**: Marks the line that asks the viewer to buy or act. Next: The line shows "CTA" beside its name.
11. **Reference images**: Pictures for the creator: drop them here, or press to choose them (JPG, PNG, WebP or GIF, up to 10). Next: The pictures appear as tiles; the creator sees them in the brief.

## Also on this screen

- **The title row: Back to wave, Preview as client, Share with client**: As on 05-06.

## Not shown in this picture

- A B-roll shot: its code, its shot type, its description, Move up and down, and Delete shot.
- Pictures: each a tile to open large or to remove; at ten, "Drop images" is gone.
- Too long: the count turns red beside the box, and the text is not saved until it is shorter.
- Deleted by someone else while open: "This line was deleted by someone else", and the text stays to copy.

Opened in the run, to check that they still open, and closed again: 4, 7.

Read from: apps/main/src/modules/strategy/components/ScriptLineCard.vue, strategy/components/ScriptTextColumns.vue, strategy/components/ScriptImageField.vue, core/i18n/locales/en/app.json (app.strategy.scripts.lines, .shot, .images), apps/api/app/Modules/Strategy/Services/ScriptLineService.php, apps/api/app/Modules/Handoff/Support/FootageSlots.php (B-roll shots are upload places). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
