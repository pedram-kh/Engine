# The open pool

Reader: the editor · computer width (1600)

**Who uses it.** Every editor of the agency. A job in the pool is one no editor has yet; the agency gives it to someone (08-05), or an editor claims it here.

**What it is for.** The jobs ready to edit that nobody has taken. Claiming a job makes it yours: it moves to My jobs and leaves the pool for everyone else.

**How to get there.** Editor app → Open pool in the side menu, or "Browse open pool" on My jobs (08-06).

**In this picture.** Mira's footage was approved, so her job is in the pool. No editor has it yet (in the example Ada then gives it to Edna, 08-05).

**The usual order.** Read the job (press its name), then Claim it if you will edit it.

![The open pool](07-editor-open-pool.png)

## The numbers

1. **A job**: The job: the creator and the script, then the brand, the wave and the due day. Next: The job page opens with "Start editing" in place of the downloads and the thread (08-08 shows the page once the job is yours).
2. **Claim**: Takes the job at once (there is no confirm box). Next: The job's page opens and the job is in My jobs; the agency's admins and managers are told in the app (bell). When another editor was quicker, the pool says so and the job leaves the list.

## Not shown in this picture

- Empty pool: "The pool is empty. New jobs appear here when footage is approved."
- New jobs: every editor of the agency is told in the app (bell) when new jobs come into the pool of a wave, at most once a day for each wave.

Read from: apps/main/src/modules/editing/pages/EditorPoolPage.vue, editing/components/EditingPoolCard.vue, apps/api/app/Modules/Editing/Services/EditingNotifier.php, EditingPoolCard.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
