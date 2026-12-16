# A portal address that does not exist

Reader: the client · computer width (1600)

**Who uses it.** Anyone who opens a portal address that is not a brand's portal: a mistyped or cut-off link.

**What it is for.** The portal says the page is not available and names no brand.

**How to get there.** Any portal address that is not a brand's portal link; Team and Files show it too where the agency has not switched on client onboarding.

**In this picture.** Nobody is signed in. The address typed was /b/not-a-portal-key; the portal shows this page and puts its own root address in the bar.

**The usual order.** Check the link in the e-mail, or ask your contact at the agency for it.

![A portal address that does not exist](17-client-unavailable.png)

## The numbers

1. **Language**: The language of the portal: 24 languages, each written in its own name. Next: The page changes language at once; the choice is kept on this device only.

## Not shown in this picture

- A well-formed link to a brand that does not exist opens the normal sign-in page (01-04), so the portal never tells which brands exist.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/portal/src/pages/UnavailablePage.vue, components/PortalFrame.vue, router.ts, i18n/locales/en.json, apps/portal/tests/unit/router.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
