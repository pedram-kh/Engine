# Inviting an editor

Reader: the agency · computer width (1600)

**Who uses it.** An admin of the agency. The list of the agency's people (Team) shows the invitations; only an admin sees Invite user.

**What it is for.** An editor joins the agency the same way as anyone of its team: by an invitation to their e-mail address. The role Editor is new. An editor sees only the editor app: their jobs, the open pool, the revisions and the deliverables, never the agency's brands, campaigns or creators.

**How to get there.** Side menu → Team → Invite user.

**In this picture.** Ada typed the address of an editor she wants to invite (eli@guide.example.test, invented) and chose the role Editor. Nothing is sent here: the window is left open, and the run closes the page. (In the example Ada then sends it: 08-02 is the page of its link.)

**The usual order.** Type the address, choose Editor, press Send invitation.

![Inviting an editor](01-agency-invite-editor.png)

## The numbers

1. **Email address**: The address the invitation goes to. For an editor it must be an address not used on Catalyst yet. Next: Send invitation becomes pressable.
2. **Role**: Admin, Manager, Staff or Editor. Editor is offered only while video editing is switched on for the agency. Next: A list of the roles opens under the field.
3. **Cancel**: Closes the window; nothing is sent. Next: Team, as before.
4. **Send invitation**: Sends the invitation by e-mail, with a link to accept it. Next: The window closes and Team says "Invitation sent to …"; the invitation waits in the list until it is accepted. When the address is already used on Catalyst, the window says "This address can't be used for an editor. Editors need an address that isn't used on Catalyst yet."

## Not shown in this picture

- Accepting: the person opens the link in the e-mail, makes an account (name and password) and lands in the editor app (My jobs, 08-06): 08-02.
- Video editing switched off for the agency: Editor is not in the list of roles.

Opened in the run, to check that they still open, and closed again: 2.

Read from: apps/main/src/modules/agency-users/components/InviteUserModal.vue, agency-users/pages/AgencyUsersPage.vue, agency-users/pages/AcceptInvitationPage.vue (the states after the link, PL-7.1 "unavailable"), core/i18n/locales/en/app.json (app.agencyUsers.invite, app.agencyUsers.roles), InviteUserModal.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
