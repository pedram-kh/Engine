# The wave's Editing tab

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin or a manager gives jobs to editors and changes the settings; a staff member sees them (View).

**What it is for.** Every editing job of the wave, one for each creator's script once her footage is approved, with its stage, its ads, its editor and its due day; below, what the editors deliver for this wave.

**How to get there.** The wave's page → Editing.

**In this picture.** Mira's footage is approved (stage 07), so her job "Mira Novak — Script 1" is ready to edit and in the open pool: no editor yet, no ad uploaded. The settings are the wave's: format 9:16, 15 to 30 seconds, edits due 7 days before go-live.

**The usual order.** Press Manage on a job to give it to an editor (08-05). Set the format and lengths once for the wave.

![The wave's Editing tab](04-agency-editing-tab.png)

## The numbers

1. **Back (the arrow)**: Back to the wave's page. Next: The wave's page opens (02-06).
2. **Deliverables**: Every ad of the wave, grouped by creator (08-16). Next: The deliverables page opens.
3. **Manage**: Opens the job's window: its editor, its due day, notes for the editor and the questions thread. Next: The job's window opens (08-05).
4. **Format**: The shapes the ads are made in; one or more. Each editor sees them on the job. Next: Kept when Save is pressed.
5. **Shortest length (seconds)**: The shortest an ad may be. For information: nothing is refused because of it. Next: As above.
6. **Longest length (seconds)**: The longest an ad may be. Next: As above.
7. **Edits due (days before go-live)**: How many days before the wave goes live the edits are due. A job's due day starts from it. Next: As above.
8. **Subtitles**: What to do about subtitles, in a few words. Next: As above.
9. **Placement**: Where the ads will run. Next: As above.
10. **End card**: What the last frames show. Next: As above.
11. **Save**: Saves the settings for the wave. Next: "Saved." shows beside the button; the editors see the new settings on their jobs.

## Also on this screen

- **The other formats**: Each another shape the ads may be made in, ticked or not as the first one is. Here only 9:16 is ticked.

## Not shown in this picture

- Review ads: a job whose ads were sent for review has a "Review ads" button in its row (08-11).
- A staff member: View instead of Manage, and the settings are shut, with no Save.
- No job yet: "No jobs yet. A job is made when a creator's footage is approved."

Read from: apps/main/src/modules/editing/pages/WaveEditingPage.vue, editing/components/WaveEditingSpecCard.vue, editing/components/EditingJobPill.vue, core/i18n/locales/en/app.json (app.editing.agency), WaveEditingPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
