# An editor's invitation: making the account

Reader: the editor · computer width (1600)

**Who uses it.** The person invited as an editor, with no account on Catalyst yet (an editor needs an address that is new to Catalyst).

**What it is for.** The page of the link in the invitation e-mail. A new editor gives a name and a password: the account is made and joins the agency as an editor in one step.

**How to get there.** The link in the invitation e-mail the agency sent from Team (08-01).

**In this picture.** Ada sent the invitation she typed in 08-01 to eli@guide.example.test (invented), with the role Editor. Eli opened the link: nothing is typed yet.

**The usual order.** Type your first and last name, a password twice, and press "Create account & join".

![An editor's invitation: making the account](02-editor-accept-invitation.png)

## The numbers

1. **Language**: The language of this page, as on the sign-in page. Next: A list of the languages opens under the field; the page changes at once.
2. **Email**: The address the invitation was sent to. It cannot be changed here: the account is made for this address. Next: Nothing: it only shows the address.
3. **First name**: Your first name, as the agency will see it. Next: Type it.
4. **Last name**: Your last name. Next: Type it.
5. **Password**: The password of the new account. Next: Type it.
6. **Confirm password**: The same password again. Next: Type it.
7. **Create account & join**: Makes the account and accepts the invitation, in one step. Next: "Welcome to Catalyst! You're now a Editor." for a moment, then the editor app opens on My jobs (08-06). A mistake in a field is said under that field.
8. **Sign in**: "Already have an account?": the sign-in page, then back to this invitation. Next: The sign-in page opens.

## Not shown in this picture

- An address that cannot take an editor invitation (a creator, a member of an agency, or an editor of another agency): "This invitation can't be used" and "This invitation can't be accepted with this account. Ask the agency that invited you." It never says where the address is known.
- Signed in already with the invited address (an account with no agency): "You've been invited", "You're being invited to join Catalyst as Editor." and "Accept invitation".
- A link that has expired, was used already, or does not exist: one plain card each, saying so.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/agency-users/pages/AcceptInvitationPage.vue, agency-users/api/invitations.api.ts (preview, accept, create-account), core/i18n/locales/en/app.json (app.invitation.accept), modules/auth/layouts/AuthLayout.vue (the language), apps/api/app/Modules/Agencies/Services/EditorInvitationRules.php, apps/api/app/Modules/Agencies/Mail/InviteAgencyUserMail.php (the link), core/router/guards.ts (an editor lands on My jobs). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
