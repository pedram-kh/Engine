# A script's sent versions

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** Every version sent to the client, newest first, frozen as it was sent: who sent it, when, and the client's newest answer on it with what they wrote.

**How to get there.** The script editor (05-06) → "Sent versions (1)" in the bar.

**In this picture.** Version 1 of Mira's Script 1 was sent by Ada and approved by Vera Client (stage 06). Nina Holub, accepted in 05-02, is in the list on the left with no script yet.

**The usual order.** Open a version to read it exactly as it was sent, beside what has changed since.

![A script's sent versions](11-agency-script-versions.png)

## The numbers

1. **Open**: Shows version 1 read-only: "Version 1 is frozen. This is exactly what was sent, and it cannot be edited.", with what changed in the live script since. Next: The version opens in the same box, with "Back to versions".
2. **Close**: Closes the box. Next: The editor, as before.

## Not shown in this picture

- Nothing sent yet: "Nothing has been sent to the client yet." (as on 05-06).

Read from: apps/main/src/modules/strategy/components/ScriptVersionsDialog.vue, strategy/components/ScriptVersionView.vue, strategy/components/ScriptDecisionBadge.vue, core/i18n/locales/en/app.json (app.strategy.scripts.review.versions). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
