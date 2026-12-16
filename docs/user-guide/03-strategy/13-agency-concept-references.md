# A reference link

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** A concept's references are pictures and links that show the idea: a mood board, a clip, a shop page. This box adds a link; a picture is added with Image (03-11) and opens large in a viewer with Download and Close.

**How to get there.** Concepts (03-11) → Link on a concept's card. Edit on a link opens the same box, titled "Edit link".

**In this picture.** The box as it opens from "The kettle race", which already has one link and one picture: nothing typed yet.

**The usual order.** Give the link a title the team will recognise, paste the address, then Save.

![A reference link](13-agency-concept-references.png)

## The numbers

1. **Title**: The words shown for the link, at most 120 characters. Next: Shown on the card, with the site's name beside it.
2. **Address**: The address, starting with https:// (while you are in the empty field, it shows "https://example.com/page" as an example). Next: Checked when saved.
3. **Cancel**: Closes the box. Nothing is saved. Next: The card is as before.
4. **Save**: Saves the link. A click outside the box does not close it. Next: The box closes and the link is listed on the card; "Links 2 / 10".

## Not shown in this picture

- Mistakes: "Enter an address.", "Only https links are allowed.", "This is not a valid public https address.", "The link limit of this concept is reached."
- The picture viewer (a picture on the card): the picture large, its name, Download and Close; "The image could not be loaded." if it fails.
- Uploading pictures: a progress line for each, with Retry and Dismiss when one fails; "only JPG, PNG and WebP images are accepted"; "a concept holds at most 10 images".

Read from: apps/main/src/modules/strategy/components/ConceptLinkDialog.vue, strategy/components/ConceptReferences.vue, strategy/components/ConceptImageViewer.vue, apps/api/app/Modules/Strategy/Http/Requests/ConceptLinkRules.php, core/i18n/locales/en/app.json (app.strategy.concepts.links, app.strategy.concepts.images). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
