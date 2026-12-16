# Sending the ads for review

Reader: the editor · computer width (1600)

**Who uses it.** The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators.

**What it is for.** The last question before the ads go to the agency: after this the editor cannot upload or change the ads until the review comes back.

**How to get there.** The upload page (08-09) → Submit for review, once every ad has a file.

**In this picture.** Edna uploaded all three ads (V1 of each). Nothing is sent: the box is left open, and the run closes the page. (In the example Edna then sends them: 08-11.)

**The usual order.** Press Submit for review.

![Sending the ads for review](10-editor-submit.png)

## The numbers

1. **Cancel**: Closes the box; nothing is sent. Next: The upload page, as before.
2. **Submit for review**: Sends the job's ads to the agency. Next: The page says "Sent for review. The page is now read only."; the job reads "In review". The agency's admins and managers are told in the app (bell).

Read from: apps/main/src/modules/editing/pages/EditorUploadPage.vue (the confirm box), apps/api/app/Modules/Editing/Services/EditingNotifier.php (submitted: bell only). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
