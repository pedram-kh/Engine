# A new campaign: for a wave

Reader: the agency · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** Every member of the agency's team can open this page; only an admin or a manager can create the campaign.

**What it is for.** A campaign is where creators are invited, chosen, briefed and paid. A campaign for a wave belongs to one wave and uses the wave's board, with nine columns (02-09).

**How to get there.** Campaigns → New campaign. A wave can also make its own campaign (02-02).

**In this picture.** "For a wave" is chosen; nothing else is filled in yet.

**The usual order.** Choose "For a wave", pick the brand, name the campaign, set its budget, then Create campaign; then link it to the wave (02-05).

## Picture a: The type of the campaign

![A new campaign: for a wave, picture a](04a-agency-new-campaign-type.png)

1. **Campaign type**: "Normal campaign": a regular campaign with its own seven-column board. "For a wave": it belongs to a wave and uses the wave board with nine columns (02-09), and its creators do not post the videos themselves. The type cannot be changed once the campaign is created. Next: Choosing "For a wave" takes the switch "Deliverables are posted by creators" out of the form.
2. **Brand**: The brand of the campaign. A campaign for a wave can only be linked to a wave of the same brand. Next: A list of the agency's brands opens.
3. **Campaign name**: The name of the campaign, as creators see it. Next: Until it has a name and a brand, Create campaign stays shut.

## Picture b: The end of the form

![A new campaign: for a wave, picture b](04b-agency-new-campaign-type.png)

4. **Require a per-campaign contract**: Whether each creator signs a contract for this campaign before they start. Next: Off when the form opens. It is one of the campaign's settings: shown on its Overview and changed in its Settings.
5. **Create campaign**: Creates the campaign as a draft, with its nine-column board. Shut until the campaign has a brand and a name. Next: The campaign's page opens, on Overview, with the Wave card (02-05). Who: An admin or a manager.

## Also on this screen

- **Back**: Back to the list of campaigns, without saving.
- **The other fields of the campaign**: Description, budget and currency, dates, and the job board fields: the same for both types. A campaign for a wave can stay a draft with a budget of 0, but needs a budget before it goes active or is listed on the jobs board.

## Not shown in these pictures

- With waves turned off for the agency, the type choice is not shown and every campaign is a normal one.
- A staff member can fill the form, but creating is refused.

Opened in the run, to check that they still open, and closed again: 2.

Read from: apps/main/src/modules/campaigns/components/CampaignForm.vue, campaigns/pages/CampaignCreatePage.vue, apps/api/app/Modules/Campaigns/Http/Controllers/CampaignController.php (store), Http/Requests/CreateCampaignRequest.php, core/i18n/locales/en/app.json (app.campaigns.type), CampaignFormWaveType.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
