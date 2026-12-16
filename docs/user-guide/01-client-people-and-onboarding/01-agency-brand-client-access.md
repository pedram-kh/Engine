# The brand's client people (Client access)

Reader: the agency · computer width (1600)

**Who uses it.** Admins and managers of the agency add people, send the e-mail again, remove and give back access; only an admin deletes a person. Staff see the list and Copy link only.

**What it is for.** The people at the brand who may open the brand's client portal, with where each stands. The portal is where the client answers the questionnaire, sends files and approves the work.

**How to get there.** Brands → the brand → the Client access card in the column on the right (below Client files, Waves and Onboarding questionnaire).

**In this picture.** Vera Client has signed in (Active, with her last sign-in). Theo Client was added by Ada and has not signed in yet. Una Client was added by Vera in the portal ("Added by client · Invited by Vera Client"). Ivo Client has left Oatvane: his access is removed.

**The usual order.** Add person for each person at the brand who should see the work; they get the e-mail with the link and sign in with a code. When someone leaves the brand, Remove access.

![The brand's client people (Client access)](01-agency-brand-client-access.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **Add person**: Gives one more person at the brand access to its portal. Next: The box "Add person" opens (01-02).
2. **Copy link**: Copies the brand's portal address, to send it yourself. The link is safe to share: nobody gets in without a code sent to an address on this list. Next: "Link copied." The address is ready to paste. Who: Everyone of the agency who sees the brand.
3. **Send email**: Sends the invitation e-mail "You can now see Oatvane on Catalyst" again, with the link. Next: "Email sent." Nothing else changes.
4. **Remove access**: Takes the person's access away, after a confirm box: "{name} is signed out at once and can no longer sign in. You can give access back later." Next: The row says "Access removed" and moves to the end of the list, with Give access back and Delete person.
5. **Give access back**: Lets a removed person sign in again, at once (no confirm box), and sends them the invitation e-mail again. Next: "Access given back. The email is on its way." The row says Invited.
6. **Delete person**: Deletes a removed person for good, after a confirm box: "{name} will be deleted. This cannot be undone." Offered only after access was removed. Next: "Person deleted." The row leaves the list. Who: Agency admins only.

## Also on this screen

- **Send email on the other rows**: Each sends that person the invitation e-mail again.
- **Remove access on the other rows**: Each asks first, as on the first row.
- **Back to brands (the arrow)**: Back to the list of brands.
- **Edit**: Opens the brand's edit page: its name and its details.
- **Archive**: Archives the brand, after a question ("Archive brand"): it leaves the active list but can be restored later; an archived brand can be read, not changed.
- **Brand and Ad library (the tabs)**: Brand: the brand's details and its cards (this page). Ad library: the brand's finished ads (stage 09).

## Not shown in this picture

- Nobody yet: "No one has access yet. Add a person and they get an email with the link to the portal."
- No portal address on the server: a yellow line says so; Copy link is shut and no invitation can be e-mailed.
- Too many e-mails: "Too many emails just now. Try again later."
- A person added by someone who has since left: "Invited by a former client contact".

Opened in the run, to check that they still open, and closed again: 4, 6, "Archive" (of these, 4, 6, "Archive" only to the confirm box, then cancelled).

Read from: apps/main/src/modules/brands/components/BrandClientAccessPanel.vue, pages/BrandDetailPage.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Portal/Http/Controllers/ClientAccessController.php, Services/ClientPeopleService.php, Services/PortalCodes.php, BrandClientAccessPanel.spec.ts and BrandDetailPage.portal.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
