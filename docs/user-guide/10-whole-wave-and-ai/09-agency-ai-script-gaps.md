# AI drafts for a script's empty parts

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** For a script still in Draft, the AI writes only what is empty: a hook or a line nobody has written. What is written stays as it is.

**How to get there.** Scripts → a script in Draft → "Empty hooks and lines", under the brief → AI draft → Ask.

**In this picture.** Mira Novak's Script 2, made from an AI draft (10-08): Ada emptied hook C in that draft before she accepted it, so hook C is empty ("Empty hooks and lines: 1") and the AI drafted it. Its Slovak is empty too ("Empty texts in Slovak: 8"; 10-10).

**The usual order.** Read the draft; Edit; Accept.

![AI drafts for a script's empty parts](09-agency-ai-script-gaps.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **AI draft**: Asks the AI for drafts of the empty hooks and lines. A box first says what is sent to the AI service and what never is (10-03). Next: The drafts appear here after a minute or so; until then the box says it is waiting (10-04).
2. **AI draft**: Asks the AI for a translation of the texts still empty in Slovak (10-10). A box first says what is sent to the AI service and what never is (10-03). Next: The drafts appear under this box after a minute or so; until then the box says it is waiting (10-04).
3. **Throw away**: Throws the draft away, at once and for good. Next: The card goes. Nothing else changes.
4. **Edit**: Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet. Next: The draft shows "Edited". A part whose fields are emptied here is left out when the draft is accepted.
5. **Accept**: Makes the draft hook C of the script, as if someone of the team had written it. Its texts carry the mark "From an AI draft" (10-11) until somebody changes them. Next: Hook C is filled in the script below, and the line "Empty hooks and lines" goes.

## Also on this screen

- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).

## Not shown in this picture

- A script past Draft: "This script is no longer a draft, so nothing can be added to it. Move it back to Draft first."
- Somebody wrote in the same place meanwhile: "Somebody wrote here in the meantime" on that part, with Leave this out.

Read from: apps/main/src/modules/strategy/components/AiScriptSection.vue, strategy/components/AiScriptDraft.vue, strategy/components/ScriptEditor.vue, apps/api/app/Modules/Ai/Drafting/ScriptDrafts.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
