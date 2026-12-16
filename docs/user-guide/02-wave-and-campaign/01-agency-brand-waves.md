# The brand's waves

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member sees the waves. Only an admin or a manager sees New wave, and only while the brand is active. An editor does not see brands.

**What it is for.** A wave is one planning round for a brand: its markets, its strategy and scripts, its tracker and its campaign. The panel lists the waves of the brand, the one changed last first.

**How to get there.** Brands → the brand. The panel is on the right of the brand page.

**In this picture.** Oatvane has one wave, "Oatvane Spring": one market (Slovakia), go-live in ten weeks, status Draft. Its strategy has not started, so its progress reads "Not started".

**The usual order.** Press a wave to open its page (02-06). For a new planning round, press New wave (02-02).

![The brand's waves](01-agency-brand-waves.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **New wave**: Starts a new wave for this brand. Next: The New wave window opens (02-02).
2. **A wave**: One line per wave: its name and go-live date, its markets, how far its strategy is (six steps, from selling points to scripts), its status and when it last changed. Next: The wave's page opens (02-06).
3. **Countries in each market of this wave**: Lists the countries in each market of the wave. Next: A small list opens beside it; Escape or a click outside closes it.

## Also on this screen

- **Back to brands (the arrow)**: Back to the list of brands.
- **Edit**: Opens the brand's edit page: its name and its details.
- **Archive**: Archives the brand, after a question ("Archive brand"): it leaves the active list but can be restored later; an archived brand can be read, not changed.
- **Brand and Ad library (the tabs)**: Brand: the brand's details and its cards (this page). Ad library: the brand's finished ads (stage 09).

## Not shown in this picture

- No wave yet: the panel says "No waves yet" and "Create the first wave for this brand."
- A staff member, or an archived brand: there is no New wave button.
- Progress: once the strategy has begun, the line names the first strategy step that is not done; "Complete" when all six are.

Opened in the run, to check that they still open, and closed again: 3, "Archive" (of these, "Archive" only to the confirm box, then cancelled).

Read from: apps/main/src/modules/brands/components/BrandWavesPanel.vue, brands/pages/BrandDetailPage.vue, waves/components/WaveMarketsInfo.vue, waves/components/WaveProgressSegments.vue, core/i18n/locales/en/app.json (app.waves), BrandWavesPanel.spec.ts and BrandDetailPage.waves.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
