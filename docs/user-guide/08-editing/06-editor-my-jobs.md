# The editor's jobs

Reader: the editor · computer width (1600)

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators.

**What it is for.** The editor's home: the jobs given to them or claimed from the pool, with their stage and due day, four counts across the top, and the open pool beside.

**How to get there.** Editor app → My jobs in the side menu (the first page after signing in).

**In this picture.** Ada gave Mira's job to Edna (08-05): one job, "Editing", no ad uploaded yet, with its due day on the right. The pool is empty.

**The usual order.** Press a job to open it (08-08); look at Open pool for more work.

![The editor's jobs](06-editor-my-jobs.png)

## The numbers

1. **Browse open pool**: The jobs nobody has yet. Next: The open pool opens (08-07).
2. **Ready to edit**: How many jobs wait in the open pool. Next: The open pool opens.
3. **Changes requested**: How many of your jobs were sent back with changes. Next: Revisions opens (08-13).
4. **Search jobs**: Finds a job by the creator, the brand or the wave. Next: The list keeps only the jobs that match.
5. **Stage**: Shows the jobs of one stage only: Editing, In review, Changes requested… Next: A list of the stages opens under it.
6. **Show finished**: Shows the approved jobs too; the number says how many there are. Next: The list grows by them.
7. **A job**: One line per job: the creator and the script, the brand and the wave, the market, the stage and the due day. Next: The job's page opens (08-08); a job sent back opens its round (08-14).

## Not shown in this picture

- No job yet: "No jobs yet. Jobs appear here when a creator's footage is approved."
- The pool beside the list shows up to three jobs and "View all open jobs"; here it is empty.

Opened in the run, to check that they still open, and closed again: 5.

Read from: apps/main/src/modules/editing/pages/EditorJobsPage.vue, editing/components/EditingPoolCard.vue, agency/components/AgencyKpiCard.vue, AgencyFilterPill.vue, EditorJobsPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
