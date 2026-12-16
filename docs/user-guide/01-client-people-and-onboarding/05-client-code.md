# The client signs in: the code

Reader: the client · computer width (1600)

**Who uses it.** The client person who has just asked for a code (01-04).

**What it is for.** The client types the 6-digit code from the e-mail and is signed in to the portal.

**How to get there.** Only right after Send me a code (01-04), in the same tab. Opened any other way (a reload, a saved link), the sign-in page comes back.

**In this picture.** Vera Client typed her address on the page before; the code is in her e-mail.

**The usual order.** Type the 6 digits: the sixth signs you in by itself. No e-mail? Wait a minute and ask for a new code.

![The client signs in: the code](05-client-code.png)

## The numbers

1. **Language**: The language of the portal: 24 languages, each written in its own name. Next: The page changes language at once; the choice is kept on this device only.
2. **6-digit code**: The code from the e-mail. Only digits are taken; it works for 10 minutes. Next: With the sixth digit you are signed in, and Home opens (01-06). A wrong code empties the field: "That code did not work. Check it, or ask for a new one."
3. **Sign in**: Signs in with the code typed. Shut until all 6 digits are there. Next: Home opens (01-06).
4. **Send a new code**: Sends another code to the same address. It counts down from 60 seconds before it can be pressed. Next: A green line says "If this address has access, a new code is on its way."
5. **Use a different email address**: Goes back to type another address. Next: The sign-in page opens (01-04).

## Not shown in this picture

- Too many tries: the page says "Too many tries just now. Wait a little and try again."
- After a minute: the button reads "Send a new code" and can be pressed.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/portal/src/pages/CodePage.vue, components/PortalFrame.vue, stores/session.ts, router.ts, i18n/locales/en.json, apps/api/app/Modules/Portal/Services/PortalCodes.php, apps/portal/tests/unit/pages.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
