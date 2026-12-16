# The starting brief dates, in Settings

Reader: the agency · computer width (1600)

**Who uses it.** An admin of the agency changes these. A manager or a staff member sees them, shut, under the line "Only administrators can edit agency settings."

**What it is for.** The agency's starting rule for the three dates of every brief: how many working days a creator has to press "I have read it", and how many days before the wave goes live she films and uploads. A wave can set its own dates (07-02), and each send can change them again (07-03).

**How to get there.** Side menu → Settings, the part "Brief dates" under the currency, the language and the blacklist switch.

**In this picture.** As the product ships them, unchanged in the example: acknowledge within 2 working days, film 18 days and upload 16 days before go-live. Below, the client portal part (stage 01) and Save settings.

**The usual order.** Set the three numbers once, when the agency starts; press Save settings.

![The starting brief dates, in Settings](01-agency-settings-brief-dates.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **Acknowledge within**: How many working days (Monday to Friday) after the send day the creator has to press "I have read it". From 1 to 30. Next: Kept when Save settings is pressed. Briefs already sent keep their dates.
2. **Film by**: How many days before the wave goes live the filming is due. From 0 to 120; calendar days, so it may fall on a weekend. Next: As above.
3. **Upload by**: How many days before the wave goes live the footage is due. From 0 to 120. Next: As above.
4. **Save settings**: Saves every setting on the page at once, these three numbers too. Next: "Settings saved." shows at the top of the form.

## Also on this screen

- **Meta partner ID**: The agency's Meta partner ID, shown to clients in the onboarding questionnaire (stage 01). 5 to 24 digits.
- **Design contact email**: The address clients are asked to share their Figma files with (stage 01).

## Not shown in this picture

- Not an admin: the fields are shut, there is no Save settings button, and the top of the form says "Only administrators can edit agency settings."
- A number out of range: the save is refused with "Failed to save settings." and nothing changes.

Read from: apps/main/src/modules/settings/pages/SettingsPage.vue, core/i18n/locales/en/app.json (app.settings, app.settings.handoff), apps/api/app/Modules/Strategy/Handoff/HandoffDates.php, apps/api/app/Modules/Agencies/Http/Requests/UpdateAgencySettingsRequest.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
