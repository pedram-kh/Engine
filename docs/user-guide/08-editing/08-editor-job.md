# The editor's job page

Reader: the editor · computer width (1600)

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool; the agency follows the job from the wave's Editing tab.

**What it is for.** Everything needed to edit one creator's ads: what to deliver, the approved script in both languages with the approved clips beside each part, the brand kit and a question thread with the agency. From here the editor downloads the files and goes on to upload the finished ads.

**How to get there.** Editor app → My jobs → the job.

**In this picture.** Ada gave Mira's job to Edna. Edna asked whether the price should be on screen in the last line, and Ada answered. No ad is uploaded yet. Oatvane's kit is empty in this example, so the list says "The brand kit is empty."

**The usual order.** Read what to deliver and the script with its clips; download everything; ask the agency in the thread if something is unclear; then press Upload final ads.

![The editor's job page](08-editor-job.png)

## The numbers

1. **My jobs**: The path to this page; "My jobs" goes back to the list. Next: My jobs opens (08-06).
2. **Back**: Back to My jobs. Next: My jobs opens (08-06).
3. **Give back**: Gives the job back to the agency at once, for example when the editor cannot do it. There is no confirm box. Next: The job leaves My jobs; the agency sees it as not given to anyone. Who: Only until the first final ad is uploaded; after that the page says why it can no longer be given back.
4. **Upload final ads**: Goes to the upload page, one place per ad. Next: The upload page opens (08-09).
5. **Download everything · 493 KB**: Downloads every file of the job, one after another: the clips, the creator's extra files and the brand kit. Next: The browser may ask once to allow several downloads; a line counts the files as they come.
6. **Upload**: The steps of the job: footage, edit, upload. The Upload step is a link to the upload page. Next: The upload page opens (08-09).
7. **SK EN**: Switches the script between the market's language and English. In the market's language the English stands beneath each part. Next: The script below changes language.
8. **Expand notes**: Opens the question thread in a tall panel, for a long thread. Next: The panel opens at the side; Escape closes it.
9. **Play HookA**: Plays the approved clip of this part in the page. Next: The clip plays in its tile.
10. **Remove**: Removes your own message at once (there is no confirm box). The thread keeps a line saying a message was removed. Next: The message gives way to that line. Who: The writer of the message only.
11. **Download**: Downloads this one clip, with a link made at that moment. Next: The browser saves the file.
12. **Your question**: A question for the agency about this job. Next: Send puts it in the thread; the agency is told and answers here.
13. **Send**: Sends the question. Next: It appears in the thread with the time; the agency's answer appears under it.

## Also on this screen

- **Play and Download on each clip**: The same as on the first clip, for that part's clip.

## Not shown in this picture

- Hook C and lines 2 to 5 are left out of this picture: each looks the same, with its approved clip, Play and Download.
- Open pool: a job not yet given to anyone shows "Start editing" instead, with no downloads and no thread, until the editor takes it.
- Warning: when the script changes after the job was given, a line says so with the date; when the script is removed, the job is on hold.
- A round of changes: when the agency or the client asks for changes, a line at the top opens the round (08-14, 09-14).
- Refusal: "Give back" disappears once a final ad is uploaded; a job that is not the editor's reads as not available.
- Brand kit: with files in the kit, each is listed with its name, its kind and Download.

Opened in the run, to check that they still open, and closed again: 8.

Read from: apps/main/src/modules/editing/pages/EditorJobPage.vue, components/EditingClipTile.vue, EditingQuestions.vue, EditingQuestionsThread.vue, apps/main/src/modules/strategy/components/NotesPanel.vue and NotesSheet.vue, EditorJobPage.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
