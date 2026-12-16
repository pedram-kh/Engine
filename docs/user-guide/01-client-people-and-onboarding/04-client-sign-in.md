# The client signs in: the e-mail address

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people whom the agency gave access (01-01, 01-02), and the colleagues they added themselves (01-12). There is no password: each sign-in is a code sent by e-mail.

**What it is for.** The first page of the brand's portal. The client types their e-mail address and is sent a one-time code.

**How to get there.** The portal's address for the brand: the link in the agency's invitation e-mail, or the link the agency copied from the Client access card (01-01). Anyone signed out who opens a portal page comes here.

**In this picture.** Nobody is signed in. The page does not name the brand.

**The usual order.** Type your e-mail address, press Send me a code, then type the code from the e-mail on the next page (01-05).

![The client signs in: the e-mail address](04-client-sign-in.png)

## The numbers

1. **Language**: The language of the portal: 24 languages, each written in its own name. Next: The page changes language at once; the choice is kept on this device only.
2. **Email address**: The e-mail address the agency gave access to. Next: A wrong form shows "Enter a valid email address." under the field.
3. **Send me a code**: Sends a 6-digit code to that address, if it has access to this brand. The page answers the same for any address, so it never tells who has access. Next: The code page opens (01-05). The e-mail "Your sign-in code for Oatvane" arrives with the code.

## Not shown in this picture

- Too many tries: more than 3 codes to one address in 10 minutes, and the page says "Too many tries just now. Wait a little and try again."
- Signed out: after a session ends, a blue line says "You were signed out. Sign in again to continue."
- An address without access: the page moves on to the code page all the same, but no e-mail is sent.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/portal/src/pages/SignInPage.vue, components/PortalFrame.vue, components/LanguageSwitch.vue, router.ts, i18n/locales/en.json, apps/api/app/Modules/Portal/Services/PortalCodes.php, config/portal.php, apps/portal/tests/unit/pages.spec.ts and router.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
