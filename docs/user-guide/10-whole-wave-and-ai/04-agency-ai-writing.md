# Waiting for the AI

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy.

**What it is for.** Once the question is sent, the drafts box says the AI is at work. Nothing has to stay open: the drafts will be here when they are written.

**How to get there.** USPs → AI draft → Ask (10-03).

**In this picture.** Ada has just asked again on the USPs. The guide's own server runs no AI worker, so the question stays at "Waiting to start…"; on the real site the AI's worker takes it at once and the line turns to "Writing a draft…". The two drafts from the earlier question stay until the new ones replace them.

**The usual order.** Go on working, here or on another page; come back later.

![Waiting for the AI](04-agency-ai-writing.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## Also on this screen

- **The drafts still waiting, below**: The two drafts of the earlier question, with Choose all, Throw away chosen and Accept chosen and their own buttons (10-05). They can still be decided; the new drafts replace those nobody has decided on.
- **Back to wave**: Back to the wave page (02-06).
- **Preview as client**: The wave as Oatvane's people see it in the portal (04-04).
- **Share with client**: The sheet that says which parts of the wave the client can see (04-01).
- **The steps (USPs to Scripts)**: Each opens that step of the strategy (03-01).

## Not shown in this picture

- While it writes, the line reads "Writing a draft…", then "1 min so far" and on.
- If it fails, the line gives the reason instead (10-05 lists them).

Read from: apps/main/src/modules/strategy/components/AiRunning.vue, strategy/components/AiDraftBox.vue, strategy/composables/useAiDrafts.ts, core/i18n/locales/en/app.json (app.strategy.ai.run), apps/api/app/Modules/Ai/Jobs/WriteAiDrafts.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
