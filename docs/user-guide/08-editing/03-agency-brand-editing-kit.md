# The brand's editing kit

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager uploads and removes files; a staff member sees the list and downloads. An editor gets the files with every job of the brand (08-08).

**What it is for.** The files every editor needs for this brand's ads: music, the logo, fonts, the end card, anything else. They go with every editing job of the brand, beside the creator's clips.

**How to get there.** Brands → the brand → the card "Editing kit".

**In this picture.** Oatvane's kit is empty in this example, so the card says "The brand kit is empty." Nothing is uploaded.

**The usual order.** Choose the kind of file, press Upload and pick the file; repeat for each file.

![The brand's editing kit](03-agency-brand-editing-kit.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **Kind of file**: What the next file is: Music, Logo, Font, End card or Other. Editors see it beside the file. Next: A list of the kinds opens under the field.
2. **Upload**: Picks a file from the computer and uploads it: any file type, up to 500 MB. Next: The computer's file window opens. While the file uploads, a bar shows how far it is, with Cancel; then the file is in the list with Download and Remove.

## Also on this screen

- **Back to brands (the arrow)**: Back to the list of brands.
- **Edit**: Opens the brand's edit page: its name and its details.
- **Archive**: Archives the brand, after a question ("Archive brand"): it leaves the active list but can be restored later; an archived brand can be read, not changed.
- **Brand and Ad library (the tabs)**: Brand: the brand's details and its cards (this page). Ad library: the brand's finished ads (stage 09).

## Not shown in this picture

- A file in the kit: each has its name, kind and size, Download and (admin or manager) Remove. Remove asks first in a box: "Remove this file?" "… will no longer be given to editors." (Cancel or Remove).
- A file larger than 500 MB is refused before it uploads: "This file is larger than 500 MB."
- A staff member: no kind and no Upload; the list and Download only.

Opened in the run, to check that they still open, and closed again: 1, "Archive" (of these, "Archive" only to the confirm box, then cancelled).

Read from: apps/main/src/modules/editing/components/BrandEditingKit.vue, brands/pages/BrandDetailPage.vue, editing/kitUpload.ts, core/i18n/locales/en/app.json (app.editing.kit), BrandEditingKit.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
