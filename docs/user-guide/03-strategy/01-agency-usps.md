# The USPs

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Step 1 of the strategy: the wave's unique selling points, four to six of them, shared by all its markets. Each card says what the product promises, the creative angle, and the line the copywriters start from. The personas, the matrix and the concepts are built on them.

**How to get there.** Brand → the wave → Strategy & Scripts. The page opens at the first step not done; step 1 is "USPs".

**In this picture.** Oatvane Spring has three USPs: "Warm in ninety seconds", "Full until lunch" and "Nothing to hide in it", under the audience title "People who leave home before half past seven". Three is under the four recommended, so the page says so. Nobody has written a note on this step yet.

**The usual order.** Write the audience title; add the USPs one by one with Add USP (03-02), or take the ones the client wrote in the questionnaire with Import from questionnaire; put them in order by dragging; then Mark as complete (03-15) and go on to Personas (03-05).

![The USPs](01-agency-usps.png)

## The numbers

1. **Back to wave**: Back to the wave page. Next: The wave page opens (02-06).
2. **Preview as client**: Shows the strategy as Oatvane's people would see it in the portal. Nothing is saved or sent from the preview. Next: The preview opens (04-04).
3. **Share with client**: Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Until something is shared there, the client sees nothing of this page. Next: The sheet opens at the side (04-01). Who: Changing what is shared: an admin or a manager only. A staff member sees the sheet but cannot change it.
4. **Strategy steps**: The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts, then Creators and Scripts (stage 05). Pressing a step opens it. A step marked complete shows a tick. Next: That step opens on this page.
5. **Mark as complete**: Says the step is done. With fewer than four USPs a box asks first (03-15). It locks nothing: the USPs can still be changed, and the step can be reopened. Next: The bar reads "Complete" with your name and the date, and the step shows a tick.
6. **Expand notes**: Opens the notes of this step in a large panel, for a long thread. Next: The panel opens at the side; Escape, or the same button in the panel, closes it.
7. **Notes**: Internal notes on this step, for the agency's team; the client never sees them. Type in the box and press Add note. Next: The note is listed with your name and the time. Notes work as on 03-14.
8. **Edit audience title**: Changes the audience title: the people the USPs speak to, in a few words. Next: A small box opens (03-04).
9. **AI draft**: Asks the AI for drafts of new USPs, from the brand and the client's answers. Nobody sees a draft until someone of the team accepts it; it then becomes an ordinary item of the step. Next: A box says what is sent to the AI service and asks to confirm (stage 10).
10. **Import from questionnaire**: Adds the USPs the client wrote in the questionnaire (stage 01) as cards, at once, up to six in all. One already in the wave, or one too long, is left out. Next: The new cards appear, and a line under the buttons says how many were added and why any were not. Who: An admin or a manager, and only once the client has answered the USP question.
11. **Add USP**: Starts a new USP. At six, the button is shut: "A wave has at most 6 USPs." Next: The box "Add USP" opens (03-02).
12. **Drag handle**: Drag a card by its dots to put the USPs in another order. The numbers 01, 02, 03 follow the new order. Next: The new order is saved for everyone.
13. **Actions for Warm in ninety seconds**: Edit the USP (in the same box as Add USP), move it earlier or later, or delete it (03-03). Next: A menu opens. Who: Deleting a USP that personas or cells use: an admin or a manager only.

## Also on this screen

- **Record on the client's behalf**: Writes down the client's answer to this section when it came by phone or in a meeting (04-12). An admin or a manager only.
- **Show history and Comments**: The client's earlier answers to this section, and the comments the client and the agency write on it. Both stay empty until the section is shared with the client (stage 04).
- **The menus of the other cards**: The same menu for each USP.

## Not shown in this picture

- No USP yet: "No USPs yet" and "Add the selling points this wave is built on.", with an Add USP button in the middle.
- No audience title: the line reads "Add an audience title".
- Six USPs: the counter reads "6 of 6 USPs · maximum reached" and Add USP is shut.
- A staff member: no Import from questionnaire, and Delete is shut on a USP that personas use: "Only an admin or manager can delete a USP that personas use."
- Marked complete: the bar reads "Complete" and "Marked complete by Ada Admin" with the date, and Reopen takes the place of Mark as complete.
- Someone else changed the order meanwhile: "The USPs changed since this page loaded. The list was reloaded; try again."

Opened in the run, to check that they still open, and closed again: 3, 6, 9, 13, "The menus of the other cards".

Read from: apps/main/src/modules/strategy/pages/StrategyPage.vue, strategy/components/UspsStep.vue, strategy/components/UspCard.vue, strategy/components/StepCompletionBar.vue, strategy/components/SectionClientStrip.vue, strategy/components/NotesPanel.vue, strategy/components/AiAskButton.vue, core/i18n/locales/en/app.json (app.strategy.usp, app.strategy.completion, app.questionnaire.usps), apps/api/app/Modules/Strategy/Policies/WaveStrategyPolicy.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
