# Request a file from the client

Reader: the agency · computer width (1600)

**Who uses it.** Agency admins and managers.

**What it is for.** Asks the client for one file, by a short title. (The button and the box say "Request a file".)

**How to get there.** Brands → the brand → Client files → Request a file (01-14).

**In this picture.** The box is empty, as it opens.

**The usual order.** Say in a few words what you need ("Product photos") and press Send request.

![Request a file from the client](15-agency-file-request.png)

## The numbers

1. **What do you need?**: A short title, up to 120 characters. The client sees it on their Home and Files pages. Next: Empty or too long, Send request says "Give the file a short title (up to 120 characters)."
2. **Cancel**: Closes the box without asking. Next: Back to the Client files card (01-14).
3. **Send request**: Sends the request: every client person of the brand gets the e-mail "Oatvane: a file is needed". Next: The box closes; the request is listed first as Open. The client sees it on Home (01-06) and Files (01-13).

## Not shown in this picture

- Refused: "There are already as many open requests as this brand can have. Withdraw one first.", "Too many requests today. Try again tomorrow.", "Nobody at this brand has access yet. Add a person first." or "This brand is archived."

Read from: apps/main/src/modules/brands/components/BrandFileRequestsPanel.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Portal/Services/FileRequestService.php, BrandFileRequestsPanel.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
