# Messages with a creator who has not been told

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member.

**What it is for.** The agency's messages with one creator. When the creator applied to a campaign made for a wave and the agency accepted her, she is a candidate but has not been told: the brand still chooses. A quiet line above the box says so, so that nobody gives it away by mistake. The box works as usual.

**How to get there.** Messages → the creator in the list (or her name on the campaign or in the creators step).

**In this picture.** Nina Holub applied to "Oatvane Spring campaign" from the jobs board with a note; Ada accepted her and put her in Slovakia, and has written nothing to her. The line reads "This creator has not been told they were accepted."

**The usual order.** Write only what does not give the decision away; the creator hears it when the brief is sent (07-03) or when she is told she was not selected (07-04).

![Messages with a creator who has not been told](02-agency-messages-held-back.png)

## The numbers

1. **Nina's picture**: Opens the creator's profile (no photo here: the first letter of her name). Next: The creator's page in My creators opens.
2. **Nina Holub**: The creator's name; it opens her profile too. Next: As above.
3. **Attachment**: Adds a file or a link to the message. Next: A small menu opens with a file button and "Add link".
4. **The message box**: A message to the creator. The line above it says that she has not been told she was accepted. Next: Sent with the button beside it; she reads it in her messages.
5. **Send**: Sends the message, at once. Next: The message shows in the conversation.

## Also on this screen

- **New conversation (the pencil, in the title row)**: Starts a conversation with another creator of the agency.
- **Search creators or messages**: Finds a conversation in the list by name or by its words.
- **All, Unread**: Shows every conversation, or only those with messages not read yet.
- **Start a conversation**: Shown while the list is empty: the same as the pencil. The list is empty here because nobody has written to Nina yet.

## Not shown in this picture

- Told: once the brief is sent or she is told she was not selected, the line is gone.
- A creator who was invited (Mira, Lena) never has the line: an invitation tells her.
- The Messages tab of her card on the board (07-12) shows the same line above its box. Only when her direct thread is closed as well is the box there shut, with the same words in its place.

Opened in the run, to check that they still open, and closed again: 3.

Read from: apps/main/src/modules/agency/components/AgencyRelationshipThreadView.vue, agency/components/AgencyRelationshipThreadView.notTold.spec.ts, messaging/pages/AgencyRelationshipThreadPage.vue, messaging/components/ChatPanel.vue (the campaign thread: "chat-not-told"), apps/api/app/Modules/Messaging/Support/UntoldApplicant.php, apps/api/app/Modules/Messaging/Http/Controllers/AgencyRelationshipMessageController.php, apps/api/app/Modules/Campaigns/Services/WaveApplicantCandidates.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
