# No workspace any more

Reader: the agency · computer width (1600)

**Who uses it.** Someone whose only agency removed them (a member or an editor), when they sign in or open their next page.

**What it is for.** One plain page for a person with no agency and no creator account: it names no agency, shows no menu and offers only Sign out.

**How to get there.** Comes by itself, on any page, once the person has no workspace left.

**In this picture.** Pat, the platform admin, removed Fred Former from the agency Catalyst (the admin app's agency page, 08-20). Fred signed in again: this is all he sees. He was also told by e-mail that his access has ended.

**The usual order.** Press Sign out; ask the agency to invite you again if it is a mistake.

![No workspace any more](19-agency-no-workspace.png)

## The numbers

1. **Language**: The language of this page, as on the sign-in page. Next: A list of the languages opens under the field; the page changes at once.
2. **Sign out**: Signs out. There is no confirm box. Next: The sign-in page opens.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/auth/pages/NoWorkspacePage.vue, apps/main/src/core/router/guards.ts (requireAuth, requireNoWorkspace), apps/api/app/Modules/Agencies/Services/MemberRemoval.php (the e-mail). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
