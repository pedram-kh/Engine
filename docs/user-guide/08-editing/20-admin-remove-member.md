# Removing a member of an agency

Reader: the platform admin · computer width (1600)

**Who uses it.** A platform admin (Catalyst's own staff), in the admin app.

**What it is for.** Ends a person's membership of an agency: they lose access at once (their next page is refused), their account is not deleted, and what they did keeps their name. An editor's unfinished jobs go back to the open pool. The agency's only admin cannot be removed.

**How to get there.** Admin app → Agencies → the agency → the Members card → ⋮ on the member's row → Remove from agency.

**In this picture.** Pat Platform opened the box for Fred Former, a staff member of Catalyst (invented), and typed a reason. Nothing is removed: the box is left open, and the run closes the page. (In the example Pat then removes Fred: 08-19 is what he sees.) The grey strip on top names the copy of Catalyst the admin app runs on: LOCAL in this guide; on the real one it is red and reads "PRODUCTION — ALL ACTIONS LOGGED".

**The usual order.** Write why (at least 10 characters), press Remove member.

![Removing a member of an agency](20-admin-remove-member.png)

## The numbers

1. **Reason**: Why the person is removed; at least 10 characters. Kept only in the audit log: the person never sees it. Next: Remove member becomes pressable.
2. **Cancel**: Closes the box; nothing changes. Next: The agency page, as before.
3. **Remove member**: Removes the person from the agency. Next: The box closes with "Member removed. They have been emailed."; the row leaves the Members card. The person gets one e-mail saying their access has ended (without the reason); their next page is "You no longer have access to a workspace" (08-19) when this was their only agency.

## Not shown in this picture

- The agency's only admin: the box refuses it: "This is the agency's only admin. Make someone else an admin first."
- Member removal switched off: the ⋮ menu has no "Remove from agency".

Read from: apps/admin/src/modules/agencies/components/AgencyMembersCard.vue, agencies/components/MemberMfaActionDialog.vue, apps/admin/src/core/i18n/locales/en/agencies.json (admin.agencies.members.actions.remove_member), apps/api/app/Modules/Agencies/Services/MemberRemoval.php, AgencyMembersCard.remove.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
