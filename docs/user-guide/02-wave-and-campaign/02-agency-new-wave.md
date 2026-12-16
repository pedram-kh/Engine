# A new wave

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency, while the brand is active.

**What it is for.** The agency starts a new planning round for the brand: its name, its go-live date, its markets, and its campaign.

**How to get there.** Brand → Waves → New wave (02-01).

**In this picture.** The window as it opens: nothing typed yet, one empty market, "No campaign yet" and "Start fresh" chosen.

**The usual order.** Type the name and pick the go-live date; add the markets (02-03); choose the campaign; leave "Start fresh" for a new brief, or copy what still applies from a previous wave; then Create wave.

![A new wave](02-agency-new-wave.png)

## The numbers

1. **Close**: Closes the window. Nothing is saved. Next: The brand page is as before.
2. **Wave name**: The name of the planning round, as the team and the client will see it: for example "Oatvane Spring". Next: Empty, the window says "Enter a wave name."
3. **Go-live date**: The day the wave's ads should go live. The tracker's dates are planned towards it. Next: Empty, the window says "Choose a go-live date."
4. **Campaign (optional)**: "No campaign yet": the wave starts without one, and a campaign can be linked later, from the wave or from the campaign (02-05). "An existing campaign for a wave": a list of this brand's campaigns made "For a wave" (02-04) that have no wave yet. "Create a campaign for this wave now": a field "Campaign name" appears, and the campaign is made with the wave, as a draft with no budget; set its budget on the campaign page before it can go live. Next: The choice shows at once: with an existing campaign, its list; with a new one, the field "Campaign name".
5. **Start from**: "Copy from a previous wave": a list "Wave to copy" appears, then what would be brought across (markets, selling points, personas, matrix cells) and a box "Also copy the concepts"; creators, scripts, the client's decisions, notes and completion marks are never copied. "Start fresh": blank selling points and personas, for example for a new client brief. Next: With "Copy from a previous wave", the list "Wave to copy" appears under it.
6. **Cancel**: Closes the window. Nothing is saved. Next: The brand page is as before.
7. **Create wave**: Makes the wave with its markets and its 24 ready-made tracker steps, and the campaign if one was asked for. Next: The wave's page opens (02-06).

## Also on this screen

- **Markets**: The wave's markets: each with a name, a short code and its countries. Explained on the next picture (02-03).

## Not shown in this picture

- Mistakes are shown under the field concerned: "Enter a wave name.", "Choose a go-live date.", "Add at least one market.", "Enter a campaign name."
- An existing campaign: the list reads "You can link a campaign later." when it is left empty.
- Edit: the same window opens from Edit on the wave page, titled "Edit wave", with a single campaign list and Save changes. When a creator on its campaign is Selected or further, the campaign cannot be changed there.
- Start from: shown only while Strategy & Scripts is turned on for the agency.

Read from: apps/main/src/modules/waves/components/NewWaveDialog.vue, waves/components/WaveCopyFrom.vue, waves/components/MarketBuilder.vue, brands/components/BrandWavesPanel.vue, apps/api/app/Modules/Waves/Http/Controllers/WaveController.php, Services/WaveService.php, core/i18n/locales/en/app.json (app.waves.dialog, app.waves.copy), NewWaveDialog.spec.ts and WaveCopy.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
