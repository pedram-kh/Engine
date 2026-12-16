# Client files and file requests, for the agency

Reader: the agency · computer width (1600)

**Who uses it.** Admins and managers upload, ask for files, withdraw requests and delete files. Staff see the lists and download.

**What it is for.** The brand's files: the agency's own (briefs, research) and the client's (sent in the portal, 01-13), and the files the agency asked the client for.

**How to get there.** Brands → the brand → the Client files card, first in the column on the right.

**In this picture.** Two requests: "Product photos" (open) and "Logo files", answered with oatvane-logo.pdf by Vera Client. The files: the agency's brief, Vera's logo (with her note), her price list and the brand guidelines from the questionnaire.

**The usual order.** Request a file for each thing you need from the client; it appears on their Home (01-06). Upload the agency's own files with Upload files, or drop them on the card.

![Client files and file requests, for the agency](14-agency-client-files-and-requests.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Upload files**: Uploads the agency's own files for the brand, with a type (brief, research, guidelines, assets, other). Next: The box "Upload client files" opens (01-16).
2. **Request a file**: Asks the client for a file. (The button says "Request a file".) Next: The box "Request a file" opens (01-15).
3. **Withdraw**: Takes an open request back at once (there is no confirm box, and a withdrawn request never opens again). The client is not told; it leaves their Home and Files. Next: The request says Withdrawn.
4. **Questionnaire answers**: The client's questionnaire answers. Shown once the questionnaire is sent. Next: The answers page opens (01-11). Who: Everyone of the agency who sees the brand.
5. **The drop place**: Files dragged here from the computer are uploaded as with Upload files. Next: The box "Upload client files" opens with them (01-16).
6. **File actions**: The menu of a file: Download, and Delete, which asks "Delete {name}? This cannot be undone." first. Next: The menu opens under the button.

## Also on this screen

- **The menus of the other files**: The same menu, for each file.
- **Back to brands (the arrow)**: Back to the list of brands.
- **Edit**: Opens the brand's edit page: its name and its details.
- **Archive**: Archives the brand, after a question ("Archive brand"): it leaves the active list but can be restored later; an archived brand can be read, not changed.
- **Brand and Ad library (the tabs)**: Brand: the brand's details and its cards (this page). Ad library: the brand's finished ads (stage 09).

## Not shown in this picture

- Nothing yet: "No file requests yet." and "No client files yet."
- A withdrawn request: its pill says Withdrawn and it has no button.
- Delete, inside the menu: the confirm box "Delete file" with Cancel and Delete (not opened in this run).

Opened in the run, to check that they still open, and closed again: 6, "Archive" (of these, "Archive" only to the confirm box, then cancelled).

Read from: apps/main/src/modules/brands/components/BrandClientFilesPanel.vue, BrandFileRequestsPanel.vue, BrandFileUploadDialog.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Portal/Http/Controllers/AgencyFileRequestController.php, Services/FileRequestService.php, apps/api/app/Modules/Brands/Services/BrandFileUploadService.php, BrandClientFilesPanel.spec.ts and BrandFileRequestsPanel.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
