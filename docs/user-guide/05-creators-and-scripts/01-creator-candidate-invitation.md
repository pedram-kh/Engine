# A wave's invitation, on the creator's phone

Reader: the creator · phone width (390); the app shows the same screen

**Who uses it.** The creator who was invited, and nobody else. The phone app shows the same screen.

**What it is for.** A campaign made for a wave invites a creator as a candidate: the brand still chooses its creators. The invitation says so in one line under the offer. Accepting puts the creator on the list of candidates; the job itself starts only when the brand has approved them and the agency sends the brief.

**How to get there.** Bottom menu → Invitations. The dashboard shows the same line under its invitations card.

**In this picture.** Mira Novak was invited to "Oatvane Spring campaign", the campaign made for the wave "Oatvane Spring" (stage 02), for €900.00, and has not answered yet. The line under the offer reads "You're invited as a candidate for Oatvane Spring campaign, subject to the brand's approval."

**The usual order.** Read the offer (View brief), then Accept invitation. The agency then puts the creator in the wave (05-03); the brand approves or not (stage 06).

![A wave's invitation, on the creator's phone](01-creator-candidate-invitation.png)

## The numbers

1. **Accept invitation**: Says yes to the invitation, at once, with no box to confirm. Next: A message reads "Thank you. You are on the list as a candidate. We will tell you when the brand has decided." The card reads "Candidate"; the agency sees her as accepted.
2. **View brief**: Opens the invitation on a page of its own: the campaign, the fee, the dates and what is to be made. Next: The invitation page opens, with the same candidate line and the same Accept and Decline.
3. **Decline**: Says no to the invitation, at once, with no box to confirm. Next: The card reads "Declined"; the agency sees it on the campaign.

## Not shown in this picture

- The job page: a creator who applied to a listed campaign and was then invited reads the same line there, "You're invited as a candidate for …, subject to the brand's approval.", with "View offer". Mira was invited without applying, so this example has no such job page.
- The dashboard: the invitations card carries the same candidate line.
- Not selected: if the brand chooses other creators, the invitation reads "You were not selected for this campaign", with the agency's note if it wrote one (07-10).
- Confirmed: once the brand has approved the creator and the agency sends the brief, the line reads "You are confirmed for … Your brief is ready." with "Open your brief" (07-05).
- A campaign not made for a wave has no candidate line: its invitation reads as before.

Read from: apps/main/src/modules/creators/pages/CreatorAssignmentsPage.vue, creators/pages/CreatorJobDetailPage.vue, CreatorDashboardPage.vue, components/DashboardInvitationCard.vue (main...pl diffs), creators/waveWording.ts, core/i18n/locales/en/creator.json (creator.ui.assignments, creator.ui.wave), apps/api/app/Modules/Strategy/Support/WaveCreatorWording.php, apps/api/app/Modules/Creators/Http/Controllers/CreatorAssignmentController.php (toRow), creators/pages/CreatorWave.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
