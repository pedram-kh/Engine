# The client's files

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand. Anyone may download every file; only the person who sent a file may remove it.

**What it is for.** The files the client sends the agency: those it asked for, and any others; with a note for the agency if needed.

**How to get there.** The Files tab of the header, or "Upload a file" on a request on Home (01-06).

**In this picture.** The agency asked for "Product photos" (open) and "Logo files", which Vera answered with oatvane-logo.pdf and a note. She also sent a price list on its own; the brand guidelines came with the questionnaire.

**The usual order.** For a request: write a note if needed, press "Upload for this request" and choose the file. For anything else: "Upload files" under "Send other files". Keep the page open while it uploads.

![The client's files](13-client-files.png)

## The numbers

1. **Add a note for your agency**: A note sent with the next file uploaded for a request (up to 500 characters). Next: The agency sees it beside the file (01-14).
2. **Upload for this request**: Sends a file for this request. The computer's file chooser opens. Next: The file uploads with a progress bar; the request moves to Fulfilled and the agency is told in the app ("A client sent the file you asked for.").
3. **Add a note for your agency (fulfilled)**: A note for one more file on a request already answered. Next: Sent with that file.
4. **Add another file**: Sends one more file for a request that is already answered. Next: The computer's file chooser opens; the file is added to the same request.
5. **Add a note for your agency (other files)**: A note sent with the next file under "Send other files". Next: Sent with that file.
6. **Upload files**: Sends any other file: PDF, Word, Excel, images or ZIP. Several can be chosen at once. Next: Each file uploads with a progress bar and Cancel; the agency is told in the app (at most every 30 minutes).
7. **Download**: Downloads the file. Next: The browser saves or opens it.
8. **Remove**: Removes your own file for everyone, after a question. Next: "Remove this file for everyone?" with Remove and Cancel appears in the row. Who: The person who sent the file only.

## Also on this screen

- **Download on the other files**: Each downloads its file.
- **Remove on the other files**: Each asks first, as on the first file. Only on files you sent from this page yourself: a file sent with the questionnaire (here the brand guidelines) has Download only.

## Not shown in this picture

- An upload under way: a row per file with its progress and Cancel; after a failure, Try again.
- Refused: "This brand has reached the most files it can hold. Ask your agency.", "Finish or cancel an upload before you start another." or "That request is no longer open."
- A request closed while uploading: "That request was already closed, but your file was kept."
- No files: "No files yet."

Opened in the run, to check that they still open, and closed again: 8 (of these, 8 only to the confirm box, then cancelled).

Read from: apps/portal/src/pages/FilesPage.vue, api/portalApi.ts, i18n/locales/en.json, apps/api/app/Modules/Portal/Services/ClientFiles.php, FileRequestService.php, ClientTeamFilesNotifier.php, apps/portal/tests/unit/pl6x2.files.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
