# The editor's revisions

Reader: the editor · computer width (1600)

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators.

**What it is for.** The editor's jobs the agency sent back ("Changes requested"), each with its round; then the ones resubmitted and waiting for the agency again.

**How to get there.** Editor app → Revisions in the side menu (its count says how many are sent back); or the bell "Changes requested".

**In this picture.** Ada sent Hook B of Mira's job back (08-12): round 1 is open.

**The usual order.** Press the job to open its round (08-14).

![The editor's revisions](13-editor-revisions.png)

## The numbers

1. **A job sent back**: The job, its brand and wave, the round, the stage and the due day. Next: The round opens (08-14).

## Not shown in this picture

- Nothing sent back: "No job of yours has been sent back."
- Resubmitted: the job moves to "Resubmitted, waiting for review" until the agency decides again.

Read from: apps/main/src/modules/editing/pages/EditorRevisionsPage.vue, core/i18n/locales/en/app.json (app.editing.revisions), EditorRevisionsPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
