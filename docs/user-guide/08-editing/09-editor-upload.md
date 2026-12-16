# Uploading the final ads

Reader: the editor · computer width (1600)

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators.

**What it is for.** One place for each ad of the job (one per hook, with the shared body): the editor uploads the finished export of each, sees its picture and length beside the wave's settings, and sends the job for review once every ad has a file.

**How to get there.** The job's page (08-08) → Upload final ads.

**In this picture.** Edna uploaded the first ad (V1, 18 seconds, the file pl72-ad-portrait-18s.mp4); the other two have no file yet, so Submit for review is shut and says what is missing.

**The usual order.** Drop each ad's export on its place (or press it to choose the file); when every ad has a file, press Submit for review (08-10).

![Uploading the final ads](09-editor-upload.png)

## The numbers

1. **My jobs**: The path to this page; "My jobs" goes back to the list. Next: My jobs opens (08-06).
2. **The job (in the path)**: The job's page. Next: The job's page opens (08-08).
3. **Back (the arrow)**: Back to the job's page. Next: The job's page opens (08-08).
4. **Submit for review**: Sends the job to the agency for review. Shut until every ad has a version; the line under it says what is missing. Next: A box asks first (08-10).
5. **The ad's picture**: The picture of the current version, with its length. Pressing it plays the ad in its place. Next: The ad plays in the card.
6. **Drop the final export here**: An ad with no file yet: drop its export here, or press it to choose the file. MP4 or MOV, up to 2 GB; the wave's format is shown as a reminder. Next: The upload starts at once: a bar with the percentage and Cancel; then the picture and the length show, and the version is listed.
7. **Upload V2**: Uploads a new version of this ad (before Submit); the newest is the current one. Next: The computer's file window opens; then the upload runs as for the first file.
8. **Play (a version)**: Plays that version in its card. Next: The ad plays in the card.
9. **Download (a version)**: Downloads that version, with a name made for it. Next: The browser saves the file.

## Also on this screen

- **Drop the final export here (on Ad 3)**: The same as on Ad 2.

## Not shown in this picture

- Uploading: a bar shows the percentage, with Cancel; when the connection drops, the upload is kept and Resume carries on.
- A browser that cannot read the file: "This browser cannot read this file, so there is no picture and no length. The file is still uploaded as it is."
- After Submit: "In review. The page is read only until the review comes back."

Read from: apps/main/src/modules/editing/pages/EditorUploadPage.vue, editing/components/AdCard.vue, editing/adUpload.ts, adMedia.ts, core/i18n/locales/en/app.json (app.editing.ads), EditorUploadPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
