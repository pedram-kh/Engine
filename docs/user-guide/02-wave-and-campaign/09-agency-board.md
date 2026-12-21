# The wave board

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** Every member of the agency's team who can open the campaign. Every one of them can move a card.

**What it is for.** A campaign for a wave has the wave board: a column for each stage of a creator's work on the wave, from Invited to Approved, and Dropped.

**How to get there.** Campaigns → the campaign → Board.

**In this picture.** Two creators are invited: Mira Novak has not answered yet ("Invited"), Lena Varga has accepted ("Accepted invite"). Both cards are in Invited. A third creator, Nina Holub, found the campaign on the jobs board (Ada listed it there) and applied with a note: her application waits in Applied. On a normal screen the board scrolls sideways; these two pictures show it at its full width, all nine columns: picture a from Applied to Filming, picture b from Submitted / in review to Dropped.

**The usual order.** Drag a card to the next column as the creator's work goes on; press a card for the creator's messages, offer and work.

## Picture a: From Applied to Filming

![The wave board, picture a](09a-agency-board.png)

1. **The applicant's name**: Opens the creator's profile in a box, over the board. Next: Her profile opens; it closes with its X.
2. **A creator's card**: One card per invited creator: the name and where they stand ("Invited", "Accepted invite", "Declined"). Drag it to another column; only a creator who has accepted can go into Selected or further. Next: Pressed: the creator's window opens, with the messages, the offer and the work.
3. **Message**: Opens the messages with this creator (05-02 shows them once she is accepted). Next: The Messages page opens on her conversation.
4. **Reject**: Turns the application down. Next: A box asks first: "Reject this application?" She is told she was not selected; it cannot be undone, and she cannot apply again.
5. **Accept**: Accepts the application. On a campaign for a wave, applying was her yes: she becomes a candidate at once, with no offer, and is not told (the brand still chooses; 05-02). Next: A box asks first ("Accept Nina Holub", with her note): it asks for no fee, and says she is not told now. Then her card moves to Invited as accepted, and she is one of the creators the agency can put in the wave (05-04).

## Picture b: From Submitted / in review to Dropped

![The wave board, picture b](09b-agency-board.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

No numbers in this picture: it shows what the page says here.

## Also on this screen

- **Lena Varga's card**: The same as Mira Novak's.
- **Back to campaigns (the arrow)**: Back to the list of campaigns.
- **The brand (under the name)**: The brand's page.
- **Invite creators**: Opens the Creators tab with the window to invite creators to the campaign.
- **The tabs (Overview, Attachments, Creators, Board, Applications, Messages, Settings)**: Each opens that part of the campaign on this page; Settings only for those who may change the campaign.

## Not shown in these pictures

- More applicants: each waits in Applied as Nina does; the count beside "Applied" and the Applications tab say how many.
- A refused move: "Only a creator who has accepted can be moved into this column."
- Locked wave: once a card is in Selected or further, the campaign's wave cannot be changed (02-05).
- A wave board has no Automations and no Add column: its columns are fixed.

Opened in the run, to check that they still open, and closed again: 1, 2, 4, 5, "Invite creators" (of these, 4, 5 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/boards/components/BoardView.vue, boards/components/BoardColumns.vue, BoardColumn.vue, BoardCard.vue, BoardApplicationsColumn.vue, campaigns/components/AcceptApplicationDialog.vue, RejectApplicationDialog.vue, apps/api/app/Modules/Campaigns/Http/Controllers/CampaignApplicationController.php (accept), Services/WaveApplicantCandidates.php, boards/components/BoardCardDrawer.vue, campaigns/pages/CampaignDetailPage.vue, campaigns/campaignTabs.ts, apps/api/app/Modules/Boards/Support/BoardDefaults.php, core/i18n/locales/en/app.json (app.campaigns.board), WaveBoard.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
