# An AI draft of a new script

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** A whole script, hooks and lines, written by the AI from a concept for one creator. There is no new script until the draft is accepted; then it opens as a Draft, like one started by hand.

**How to get there.** Scripts → "AI draft" under the creator's name in the list on the left: this page opens; its own "AI draft" opens the box, which asks for the concept, the length and the product's name → Ask.

**In this picture.** Mira Novak has two live scripts: Script 1, approved by Oatvane (version 1), and Script 2, a Draft made from an earlier AI draft (10-09). Ada asked for a third, of 15 seconds, from the concept "The kettle race"; its draft waits, with three hooks and three lines. Lena Varga and Nina Holub, who were not selected, are still listed with no script.

**The usual order.** Read the draft; Edit it, emptying any hook or line you do not want; Accept. The script then opens to be finished by hand.

## Picture a: The list of scripts, and the hooks of the draft of Mira Novak's next script

![An AI draft of a new script, picture a](08a-agency-ai-new-script.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

1. **Back to the scripts**: Leaves the draft where it is and goes back to the script editor. Next: The scripts open; the draft waits under the same button.
2. **AI draft**: Under each creator's name: opens this page, a new script from an AI draft for that creator. Before anything is asked, the page explains the draft and has its own AI draft, which opens the box that asks for the concept, the length and the product's name and says what is sent (as 10-03). A draft that waits is shown here. Next: This page opens for that creator.

## Picture b: The lines of the draft, and its buttons

![An AI draft of a new script, picture b](08b-agency-ai-new-script.png)

3. **Throw away**: Throws the draft away, at once and for good. Next: The card goes. Nothing else changes.
4. **Edit**: Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet. Next: The draft shows "Edited". A part whose fields are emptied here is left out when the draft is accepted.
5. **Accept**: Makes the draft a new script of this creator, as if someone of the team had written it. Its texts carry the mark "From an AI draft" (10-11) until somebody changes them. Next: The new script opens in the editor as a Draft, to be finished by hand.

## Also on this screen

- **The list of scripts**: Each creator of Slovakia with their scripts, Add script and AI draft, and Archived scripts, as on 05-06. Lena Varga's and Nina Holub's AI draft are the same as Mira's.
- **Notes**: The internal notes on this market's scripts (as 03-14).
- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).
- **The steps (USPs to Scripts)**: Each opens that step of the strategy (03-01).

## Not shown in these pictures

- Before asking: the page says "The AI writes hooks and lines from a concept you pick. You read and change the draft before it becomes a script." with AI draft under it.
- A creator with three live scripts, the most there may be: the page says why, and its AI draft is shut.

Read from: apps/main/src/modules/strategy/components/AiNewScript.vue, strategy/components/AiScriptDraft.vue, strategy/components/ScriptsStep.vue, strategy/components/ScriptsRail.vue, apps/api/app/Modules/Ai/Drafting/ScriptDrafts.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
