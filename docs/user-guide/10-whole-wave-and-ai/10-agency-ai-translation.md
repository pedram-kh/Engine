# An AI translation of a script

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** The AI translates the script's English texts into the market's language, only where that language is still empty. The draft shows each text beside its English.

**How to get there.** Scripts → a script → the language switch on both → "Empty texts in Slovak" → AI draft → say who speaks → Ask.

**In this picture.** Mira Novak's script 2 has no Slovak yet; the AI's Slovak draft waits (the pretend AI only puts "Slovak:" before the English).

**The usual order.** Read each text against its English; Edit; Accept.

![An AI translation of a script](10-agency-ai-translation.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **Throw away**: Throws the draft away, at once and for good. Next: The card goes. Nothing else changes.
2. **Edit**: Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet. Next: The draft shows "Edited". A part whose fields are emptied here is left out when the draft is accepted.
3. **Accept**: Makes the draft the Slovak texts of the script, as if someone of the team had written it. Its texts carry the mark "From an AI draft" (10-11) until somebody changes them. Next: The Slovak boxes of the script are filled, each marked "From an AI draft".

## Also on this screen

- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).

## Not shown in this picture

- A number of the English missing in the translation: "A number from the English text is missing here."
- An on-screen line shortened much: "Check this on-screen line: much was left out to keep it short."
- Texts that came from an AI translation and nobody changed: "Translate again" offers a new translation of them only.

Read from: apps/main/src/modules/strategy/components/AiScriptSection.vue, strategy/components/AiTranslationDraft.vue, apps/api/app/Modules/Ai/Drafting/TranslationDrafts.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
