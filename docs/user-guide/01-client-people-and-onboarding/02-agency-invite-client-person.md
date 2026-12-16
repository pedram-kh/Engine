# Add a client person

Reader: the agency · computer width (1600)

**Who uses it.** Agency admins and managers.

**What it is for.** Gives one person at the brand access to the brand's portal; they are e-mailed the link at once. (The button and the box say "Add person".)

**How to get there.** Brands → the brand → Client access → Add person (01-01).

**In this picture.** The box is empty, as it opens.

**The usual order.** Type the person's name and e-mail address and press Add and send email.

![Add a client person](02-agency-invite-client-person.png)

## The numbers

1. **Name**: The person's name, as the portal and the agency show it. Next: Empty, Add and send email says "Enter a name."
2. **Email address**: The address the invitation and the sign-in codes go to. Next: A wrong form says "Enter a valid email address."; an address already on the list says "This email address is already on this brand's list."
3. **Cancel**: Closes the box without adding anyone. Next: Back to the Client access card (01-01).
4. **Add and send email**: Adds the person and e-mails them "You can now see Oatvane on Catalyst", with the link to the portal. Next: The box closes: "Person added. The email is on its way." The person is listed as Invited and signs in with a code (01-04).

## Not shown in this picture

- Too many e-mails: "Too many emails just now. Try again later."

Read from: apps/main/src/modules/brands/components/BrandClientAccessPanel.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Portal/Services/ClientPeopleService.php, BrandClientAccessPanel.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
