# A campaign's wave

Reader: the agency · computer width (1600)

**Who uses it.** Every member of the agency's team sees the card; only an admin or a manager sees Change and Unlink.

**What it is for.** On a campaign for a wave, the Overview shows which wave it belongs to, and lets the agency link, change or unlink it.

**How to get there.** Campaigns → the campaign → Overview (the tab it opens on).

**In this picture.** The campaign "Oatvane Spring campaign" is linked to the wave "Oatvane Spring". No creator is Selected yet, so the link can still change. The 1 on the Applications tab is Nina Holub's application (the board, 02-09).

**The usual order.** Press the wave to open its page (02-06).

![A campaign's wave](05-agency-campaign-wave-card.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

## The numbers

1. **Oatvane Spring**: The wave of this campaign, with its go-live date under it. Next: The wave's page opens (02-06).
2. **Change**: Links the campaign to another wave of the brand that has no campaign. Next: A list "Choose a wave" opens in the card, with Save changes and Cancel. When the brand has no such wave, it says "This brand has no wave without a campaign." Who: An admin or a manager.
3. **Unlink**: Takes the campaign off its wave at once, with no question. Nothing else is removed. Next: The card reads "No wave linked", with a button Link a wave. Who: An admin or a manager.

## Also on this screen

- **Back to campaigns (the arrow)**: Back to the list of campaigns.
- **The brand (under the name)**: The brand's page.
- **Invite creators**: Opens the Creators tab with the window to invite creators to the campaign.
- **The tabs (Overview, Attachments, Creators, Board, Applications, Messages, Settings)**: Each opens that part of the campaign on this page; Settings only for those who may change the campaign.

## Not shown in this picture

- Locked: once a creator is Selected or further on the board (02-09), Change and Unlink are greyed: "Locked: a creator is Selected or further, so the wave cannot be changed or removed."
- No wave: the card reads "No wave linked", with Link a wave.
- A normal campaign has no Wave card.

Opened in the run, to check that they still open, and closed again: 2, "Invite creators".

Read from: apps/main/src/modules/campaigns/components/CampaignWaveCard.vue, campaigns/pages/CampaignDetailPage.vue, apps/api/app/Modules/Waves/Http/Controllers/CampaignWaveController.php, core/i18n/locales/en/app.json (app.campaigns.waveCard), CampaignWaveCard.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
