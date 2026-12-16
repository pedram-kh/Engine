# Not selected: what the creator sees

Reader: the creator · phone width (390); the app shows the same screen

**Who uses it.** The creator who was not selected. Nobody else sees this page.

**What it is for.** A creator who was in the running for a wave but was not chosen finds it on the job's page: "You were not selected for this campaign", with the agency's note if there is one. She was told in the app and by e-mail when the agency pressed Tell them (07-04). The job's messages are closed.

**How to get there.** From the notification ("You were not selected for this campaign: Oatvane Spring campaign."), or Invitations → the job.

**In this picture.** Lena Varga, the second creator in Slovakia, was told today that she was not selected, with a note from Ada. Her job reads "Not selected"; the campaign itself is still "Active". Below the note, "About this campaign" with the campaign's description: "Short videos for the spring launch of Oatvane in Slovakia: a warm oat breakfast in a paper cup, ready in ninety seconds. An invented campaign." Under Messages, the one earlier message ("Accepted as a candidate, subject to the brand's approval.") and "This conversation is closed — the assignment is no longer active."

**The usual order.** Read the note. Nothing else is asked of her; the agency can invite her again later.

![Not selected: what the creator sees](10-creator-not-selected.png)

## The numbers

1. **Back to invitations**: Back to her invitations. Next: The list of invitations opens.
2. **Report a problem**: Reports something wrong in this job's messages to the support of the installation, by e-mail. The line under it shows the same address and a reference, for a phone with no e-mail app. Next: The phone's e-mail app opens a message to the support address, with the reference in its subject.
3. **Copy (beside the address)**: Copies the support address and the reference, to paste into any e-mail. (The address is the installation's support address; the one in the picture is invented.) Next: The icon turns into a tick for two seconds.

## Not shown in this picture

- Without a note, only the line "You were not selected for this campaign" is shown.

Read from: apps/main/src/modules/creators/pages/CreatorAssignmentDetailPage.vue, creators/waveWording.ts (whenWave), apps/main/src/modules/messaging/components/ChatPanel.vue (closed), ReportFallback.vue, utils/reportProblem.ts, core/i18n/locales/en/creator.json (creator.ui.wave), app.json (app.messaging), notifications.json (assignment_not_selected), apps/api/app/Modules/Strategy/Services/NotSelectedService.php (what she is told). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
