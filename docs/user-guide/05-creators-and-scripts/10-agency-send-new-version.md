# Sending a new version of a script

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Every send freezes the script as it is, as a numbered version, for the client to approve. After the first, the button reads "Send new version": the client then answers the new version.

**How to get there.** The script editor (05-06) → "Send new version" in the bar.

**In this picture.** Version 1 of Mira's Script 1 was sent and approved by Vera Client (stage 06). The box would send version 2; nothing is sent. Nina Holub, accepted in 05-02, is in the list on the left with no script yet.

**The usual order.** Change what the client asked for; press Send new version; confirm with "Send version 2".

![Sending a new version of a script](10-agency-send-new-version.png)

## The numbers

1. **Cancel**: Closes the box; nothing is sent. Next: The editor, as before.
2. **Send version 2**: Freezes the script as version 2 and sends it to the client. Nothing is locked: the script can still be changed. Next: The bar reads "Client review"; Oatvane's people see version 2 in the portal.

## Not shown in this picture

- Edited since: once the script changes after a send, the title row says "Edited since v1" (or, after an approval, that the approved script was changed).

Read from: apps/main/src/modules/strategy/components/ScriptEditor.vue (send), strategy/components/ScriptStatusBar.vue, strategy/scriptReviewLogic.ts (sendKind, nextVersion), strategy/components/StrategyConfirmDialog.vue, core/i18n/locales/en/app.json (app.strategy.scripts.review). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
