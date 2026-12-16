# Upload the agency's files for the brand

Reader: the agency · computer width (1600)

**Who uses it.** Agency admins and managers.

**What it is for.** Uploads the agency's own files for the brand, each with a type. They are listed on the Client files card; the client does not see them.

**How to get there.** Brands → the brand → Client files → Upload files, or files dropped on the card (01-14).

**In this picture.** The box as it opens: the type is Other, no file chosen yet.

**The usual order.** Pick the type first, then Choose files: each file starts uploading at once. Press Done when they say "Uploaded".

![Upload the agency's files for the brand](16-agency-file-upload.png)

## The numbers

1. **File type**: The type the files are filed under: Brief, Research, Guidelines, Assets or Other. Next: The files chosen next get this type.
2. **Choose files**: Opens the computer's file chooser; several files may be chosen. PDF, Word, Excel, text, CSV, images or ZIP, up to 300 MB each. Next: Each file uploads at once: "Uploading {name}…", then "Uploaded {name}."
3. **Done**: Closes the box. Shut while a file is still uploading. Next: The files are on the Client files card (01-14).

## Not shown in this picture

- Refused files: "{name} is larger than 300 MB.", "{name} is not a supported file type." or "{name} could not be uploaded. Try again."
- An archived brand: "This brand is archived. Restore it to change its files."

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/brands/components/BrandFileUploadDialog.vue, BrandClientFilesPanel.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Brands/Services/BrandFileUploadService.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
