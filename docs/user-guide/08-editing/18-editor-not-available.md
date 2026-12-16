# A page an editor cannot open

Reader: the editor · computer width (1600)

**Who uses it.** An editor who follows a link to a page of the agency app (a brand, a campaign, a creator).

**What it is for.** An editor opens only their own jobs, the open pool, the revisions, the deliverables and their settings. Any other page of the agency app shows this, instead of the page.

**How to get there.** An editor opens a link to one of the agency's pages (from an e-mail, say).

**In this picture.** Edna Editor followed a link to an agency page. The page's own sentence names only the jobs and the open pool; Revisions, Deliverables and Settings in the side menu open too.

**The usual order.** Press Go to My jobs.

![A page an editor cannot open](18-editor-not-available.png)

## The numbers

1. **Go to My jobs**: Back to the editor app. Next: My jobs opens (08-06).

Read from: apps/main/src/modules/editing/pages/EditorNotAvailablePage.vue, apps/main/src/core/router/guards.ts (requireAgencyMember: an editor is sent here). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
