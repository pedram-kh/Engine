// Stage 02 of the picture user guide: its screens (BUILT) and its README's words. Format: see ../screens.mjs and PLAN.md §4.
// Every picture is Ada's (an admin of Catalyst). The example is at the seeder's step "wave": the wave "Oatvane Spring" with its
// tracker planned (the stills shot list two days late), its campaign for a wave with the wave board, Mira invited and Lena accepted.
// Nothing here creates, saves or removes anything: the New wave window is cancelled, the step window is cancelled, and the
// warning of 02-08 is left open when the picture's page is closed (the change it warns about was refused and never saved).
import { ADA } from './people.mjs'
import { BRAND_TITLE, CAMPAIGN_TITLE } from './titles.mjs'

/** The Waves panel of the brand page. */
const PANEL = '[data-test="brand-waves-panel"]'
/** The wave window (New wave and Edit wave): its root is the dialog's overlay. */
const WAVE_DIALOG = '[data-test="wave-dialog"]'
/** The campaign card of the campaign page that names the wave. */
const WAVE_CARD = '[data-test="campaign-wave-card"]'

/** Opens the New wave window from the brand page, as a click would, without scrolling (a dialog opened from a scrolled page is drawn shifted). */
async function openNewWave(page) {
  await page.locator('[data-test="wave-new-btn"]').evaluate((e) => e.click())
  await page.locator(`${WAVE_DIALOG} .v-card`).waitFor({ state: 'visible', timeout: 10_000 })
  await page.locator('[data-test="wave-copy"]').waitFor({ state: 'visible', timeout: 10_000 })
}

/** The tracker row of the step named `name` (the rows carry the step's id, not its key). */
const row = (page, name) => page.locator('[data-test^="step-row-"]', { hasText: name }).first()

/** The controls of the New wave window that are explained on the other picture of the window (02-02 and 02-03 share them). */
const WINDOW_ALSO = [
  {
    sel: `${WAVE_DIALOG} [data-test="wave-close"], ${WAVE_DIALOG} [data-test="wave-cancel"]`,
    name: 'Close and Cancel',
    does: 'Close the window without making a wave (02-02).',
  },
  {
    sel: `${WAVE_DIALOG} [data-test="wave-name"], ${WAVE_DIALOG} [data-test="wave-go-live"]`,
    name: 'Wave name and Go-live date',
    does: 'The name of the wave and the day its ads go live (02-02).',
  },
  {
    sel: `${WAVE_DIALOG} [data-test="wave-campaign-choice"] input, ${WAVE_DIALOG} [data-test="wave-copy-mode"] [role="radio"]`,
    name: 'Campaign and Start from',
    does: "Whether the wave gets a campaign, and whether it starts from a previous wave's strategy (02-02).",
  },
  {
    sel: `${WAVE_DIALOG} [data-test="wave-submit"]`,
    name: 'Create wave',
    does: 'Makes the wave (02-02).',
  },
]

/** The market builder's controls, explained on 02-03. */
const MARKETS_ALSO = [
  {
    sel: `${WAVE_DIALOG} [data-test="market-picker"] input, ${WAVE_DIALOG} [data-test="market-remove"], ${WAVE_DIALOG} [data-test="market-add-country"], ${WAVE_DIALOG} [data-test="market-add"]`,
    name: 'Markets',
    does: "The wave's markets: each with a name, a short code and its countries. Explained on the next picture (02-03).",
  },
]

/** A column of a board, by its name (the columns' ids differ in every run). */
const BOARD_COLUMN = (name) =>
  `.board-column:has([data-test^="board-column-name-"]:text-is("${name}"))`

export const BUILT_02 = {
  '02-01': {
    title: "The brand's waves",
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="brand-waves-table"]',
    who: "The agency's team: an admin, a manager or a staff member sees the waves. Only an admin or a manager sees New wave, and only while the brand is active. An editor does not see brands.",
    what: 'A wave is one planning round for a brand: its markets, its strategy and scripts, its tracker and its campaign. The panel lists the waves of the brand, the one changed last first.',
    how: 'Brands → the brand. The panel is on the right of the brand page.',
    state:
      'Oatvane has one wave, "Oatvane Spring": one market (Slovakia), go-live in ten weeks, status Draft. Its strategy has not started, so its progress reads "Not started".',
    usual:
      'Press a wave to open its page (02-06). For a new planning round, press New wave (02-02).',
    parts: [{ from: PANEL, to: PANEL, title: 'The Waves panel of the brand page' }],
    scope: PANEL,
    titleRow: BRAND_TITLE.titleRow,
    also: [...BRAND_TITLE.also],
    controls: [
      {
        sel: '[data-test="wave-new-btn"]',
        label: 'New wave',
        does: 'Starts a new wave for this brand.',
        next: 'The New wave window opens (02-02).',
        opens: { sel: `${WAVE_DIALOG} .v-card`, what: 'the New wave window', elsewhere: true },
      },
      {
        sel: 'tr[data-test^="wave-row-"]',
        label: 'Oatvane Spring',
        line: 1,
        name: 'A wave',
        does: 'One line per wave: its name and go-live date, its markets, how far its strategy is (six steps, from selling points to scripts), its status and when it last changed.',
        next: "The wave's page opens (02-06).",
      },
      {
        sel: '[data-test^="wave-markets-info-"]',
        label: 'Countries in each market of this wave',
        does: 'Lists the countries in each market of the wave.',
        next: 'A small list opens beside it; Escape or a click outside closes it.',
        opens: { sel: '[data-test="wave-markets-countries"]', what: 'the list of countries' },
      },
    ],
    notShown: [
      'No wave yet: the panel says "No waves yet" and "Create the first wave for this brand."',
      'A staff member, or an archived brand: there is no New wave button.',
      'Progress: once the strategy has begun, the line names the first strategy step that is not done; "Complete" when all six are.',
    ],
    read: [
      'apps/main/src/modules/brands/components/BrandWavesPanel.vue',
      'brands/pages/BrandDetailPage.vue',
      'waves/components/WaveMarketsInfo.vue',
      'waves/components/WaveProgressSegments.vue',
      'core/i18n/locales/en/app.json (app.waves)',
      'BrandWavesPanel.spec.ts and BrandDetailPage.waves.spec.ts (test names)',
    ],
  },
  '02-02': {
    title: 'A new wave',
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="wave-new-btn"]',
    prepare: async (page) => {
      await openNewWave(page)
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: WAVE_DIALOG,
    who: 'An admin or a manager of the agency, while the brand is active.',
    what: 'The agency starts a new planning round for the brand: its name, its go-live date, its markets, and its campaign.',
    how: 'Brand → Waves → New wave (02-01).',
    state:
      'The window as it opens: nothing typed yet, one empty market, "No campaign yet" and "Start fresh" chosen.',
    usual:
      'Type the name and pick the go-live date; add the markets (02-03); choose the campaign; leave "Start fresh" for a new brief, or copy what still applies from a previous wave; then Create wave.',
    controls: [
      {
        sel: '[data-test="wave-close"]',
        label: 'Close',
        does: 'Closes the window. Nothing is saved.',
        next: 'The brand page is as before.',
      },
      {
        sel: '[data-test="wave-name"]',
        label: 'Wave name',
        does: 'The name of the planning round, as the team and the client will see it: for example "Oatvane Spring".',
        next: 'Empty, the window says "Enter a wave name."',
      },
      {
        sel: '[data-test="wave-go-live"]',
        label: 'Go-live date',
        does: "The day the wave's ads should go live. The tracker's dates are planned towards it.",
        next: 'Empty, the window says "Choose a go-live date."',
      },
      {
        sel: `${WAVE_DIALOG} [data-test="wave-campaign-choice"]`,
        line: 1,
        label: 'Campaign (optional)',
        does: '"No campaign yet": the wave starts without one, and a campaign can be linked later, from the wave or from the campaign (02-05). "An existing campaign for a wave": a list of this brand\'s campaigns made "For a wave" (02-04) that have no wave yet. "Create a campaign for this wave now": a field "Campaign name" appears, and the campaign is made with the wave, as a draft with no budget; set its budget on the campaign page before it can go live.',
        next: 'The choice shows at once: with an existing campaign, its list; with a new one, the field "Campaign name".',
      },
      {
        // The block with its heading: the choice's own box starts with its first option.
        sel: `${WAVE_DIALOG} [data-test="wave-copy"]`,
        line: 1,
        label: 'Start from',
        does: '"Copy from a previous wave": a list "Wave to copy" appears, then what would be brought across (markets, selling points, personas, matrix cells) and a box "Also copy the concepts"; creators, scripts, the client\'s decisions, notes and completion marks are never copied. "Start fresh": blank selling points and personas, for example for a new client brief.',
        next: 'With "Copy from a previous wave", the list "Wave to copy" appears under it.',
      },
      {
        sel: '[data-test="wave-cancel"]',
        label: 'Cancel',
        does: 'Closes the window. Nothing is saved.',
        next: 'The brand page is as before.',
      },
      {
        sel: '[data-test="wave-submit"]',
        label: 'Create wave',
        does: 'Makes the wave with its markets and its 24 ready-made tracker steps, and the campaign if one was asked for.',
        next: "The wave's page opens (02-06).",
      },
    ],
    also: [...MARKETS_ALSO],
    notShown: [
      'Mistakes are shown under the field concerned: "Enter a wave name.", "Choose a go-live date.", "Add at least one market.", "Enter a campaign name."',
      'An existing campaign: the list reads "You can link a campaign later." when it is left empty.',
      'Edit: the same window opens from Edit on the wave page, titled "Edit wave", with a single campaign list and Save changes. When a creator on its campaign is Selected or further, the campaign cannot be changed there.',
      'Start from: shown only while Strategy & Scripts is turned on for the agency.',
    ],
    read: [
      'apps/main/src/modules/waves/components/NewWaveDialog.vue',
      'waves/components/WaveCopyFrom.vue',
      'waves/components/MarketBuilder.vue',
      'brands/components/BrandWavesPanel.vue',
      'apps/api/app/Modules/Waves/Http/Controllers/WaveController.php',
      'Services/WaveService.php',
      'core/i18n/locales/en/app.json (app.waves.dialog, app.waves.copy)',
      'NewWaveDialog.spec.ts and WaveCopy.spec.ts (test names)',
    ],
  },
  '02-03': {
    title: 'A new wave: its markets',
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="wave-new-btn"]',
    // Slovakia picked in the empty market, as a user would: the name and the short code fill themselves. The window is not sent.
    prepare: async (page) => {
      await openNewWave(page)
      await page.locator('[data-test="market-card-0"] [data-test="market-add-country"]').click()
      await page.locator('[data-test="market-search"] input').fill('Slovakia')
      await page.locator('[data-test="market-option-SK"]').click()
      await page.keyboard.press('Escape')
      await page.locator('.market-picker__menu').waitFor({ state: 'hidden', timeout: 5_000 })
      await page
        .locator('[data-test="market-chip-SK"]')
        .waitFor({ state: 'visible', timeout: 5_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: WAVE_DIALOG,
    who: 'An admin or a manager of the agency, in the New wave window or the Edit wave window.',
    what: 'A market is a group of countries that get the same ads, in one language: for example "Slovakia", or "UK & Ireland". Each has a short code, which starts the codes of its personas (SK1, SK2).',
    how: 'Brand → Waves → New wave (02-02): the Markets part. The same on the wave page → Edit.',
    state:
      'Slovakia has just been picked in the first market: its name and short code filled themselves. Nothing has been sent.',
    usual:
      'Add country, and pick the countries of the market; correct the name and the short code if needed; Add market for the next one.',
    controls: [
      {
        sel: '[data-test="market-name-input"]',
        label: 'Market name',
        does: 'The name of the market, up to 60 characters. With one country it is that country, until you type your own.',
        next: 'Empty, the card says "Give the market a name."; two markets cannot have the same name.',
      },
      {
        sel: '[data-test="market-code-input"]',
        label: 'Short code',
        does: 'Two to six capital letters or digits. Made from the countries or the name until you type your own. The line under it says what it is for.',
        next: 'A wrong one says "Use 2 to 6 capital letters or digits."; two markets cannot have the same code.',
      },
      {
        sel: '[data-test="market-remove"]',
        label: 'Remove market Slovakia',
        does: 'Takes the market out of the window at once. On a wave that exists, it is removed when you save, with a warning if it holds notes or scripts.',
        next: 'The card of the market goes away. Nothing is saved before Create wave (or Save changes).',
      },
      {
        sel: '[data-test="market-chip-SK"]',
        label: 'SK Slovakia',
        name: 'A country',
        does: 'A country of the market. Its cross takes it out of the market.',
        next: 'Its cross takes the country out at once; the name and the short code follow, unless you typed them.',
      },
      {
        sel: '[data-test="market-card-0"] [data-test="market-add-country"]',
        label: 'Add country',
        does: 'Adds a country to this market. A country can be in one market of the wave only; one already in another market is shown greyed, "In {market}".',
        next: 'A list with a search box opens; it stays open while you pick several. Escape or a click outside closes it.',
        opens: { sel: '.market-picker__menu', what: 'the list of countries' },
      },
      {
        sel: '[data-test="market-add"]',
        label: 'Add market',
        does: 'Adds an empty market under the last one. A wave has at most 20 markets.',
        next: 'An empty market card appears under the last one.',
      },
    ],
    also: WINDOW_ALSO,
    notShown: [
      'Mistakes: "Add at least one country." under a market with none, and "Fix the market details marked above." for the window.',
      'Edit, while Strategy & Scripts is on: changing the short code of a market that has personas offers "Also update the codes of this market\'s personas".',
      'Limits: "A market has at most 40 countries." and "A wave has at most 20 markets."',
    ],
    read: [
      'apps/main/src/modules/waves/components/MarketBuilder.vue',
      'waves/marketDrafts.ts',
      'waves/constants.ts',
      'waves/components/NewWaveDialog.vue',
      'core/i18n/locales/en/app.json (app.waves.markets)',
      'MarketBuilder.spec.ts (test names)',
    ],
  },
  '02-04': {
    title: 'A new campaign: for a wave',
    seed: 'wave',
    signIn: ADA,
    url: () => '/campaigns/new',
    ready: '[data-test="campaign-type"]',
    prepare: async (page) => {
      await page.locator('[data-test="campaign-type-for-wave"] input').check()
      await page
        .locator('[data-test="campaign-creator-posts-content"]')
        .waitFor({ state: 'detached', timeout: 5_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    who: "Every member of the agency's team can open this page; only an admin or a manager can create the campaign.",
    what: "A campaign is where creators are invited, chosen, briefed and paid. A campaign for a wave belongs to one wave and uses the wave's board, with nine columns (02-09).",
    how: 'Campaigns → New campaign. A wave can also make its own campaign (02-02).',
    state: '"For a wave" is chosen; nothing else is filled in yet.',
    usual:
      'Choose "For a wave", pick the brand, name the campaign, set its budget, then Create campaign; then link it to the wave (02-05).',
    parts: [
      { from: 'top', to: '[data-test="campaign-name"]', title: 'The type of the campaign' },
      {
        from: '[data-test="campaign-requires-contract"]',
        to: 'bottom',
        title: 'The end of the form',
      },
    ],
    controls: [
      {
        sel: '[data-test="campaign-type"]',
        label: 'Campaign type',
        line: 1,
        does: '"Normal campaign": a regular campaign with its own seven-column board. "For a wave": it belongs to a wave and uses the wave board with nine columns (02-09), and its creators do not post the videos themselves. The type cannot be changed once the campaign is created.',
        next: 'Choosing "For a wave" takes the switch "Deliverables are posted by creators" out of the form.',
      },
      {
        sel: '[data-test="campaign-brand"]',
        label: 'Brand',
        does: 'The brand of the campaign. A campaign for a wave can only be linked to a wave of the same brand.',
        next: "A list of the agency's brands opens.",
        opens: { sel: '.v-select__content', what: 'the list of brands' },
      },
      {
        sel: '[data-test="campaign-name"]',
        label: 'Campaign name',
        does: 'The name of the campaign, as creators see it.',
        next: 'Until it has a name and a brand, Create campaign stays shut.',
      },
      {
        sel: '[data-test="campaign-requires-contract"]',
        label: 'Require a per-campaign contract',
        does: 'Whether each creator signs a contract for this campaign before they start.',
        next: "Off when the form opens. It is one of the campaign's settings: shown on its Overview and changed in its Settings.",
      },
      {
        sel: '[data-test="campaign-form-submit"]',
        label: 'Create campaign',
        who: 'An admin or a manager.',
        does: 'Creates the campaign as a draft, with its nine-column board. Shut until the campaign has a brand and a name.',
        next: "The campaign's page opens, on Overview, with the Wave card (02-05).",
      },
    ],
    also: [
      {
        sel: '[data-test="campaign-create-page"] a[href="/campaigns"]',
        name: 'Back',
        does: 'Back to the list of campaigns, without saving.',
      },
      {
        sel: '[data-test="campaign-form"] input:not([type=hidden]), [data-test="campaign-form"] textarea, [data-test="campaign-form"] [role=combobox], [data-test="campaign-insert-link-button"]',
        name: 'The other fields of the campaign',
        does: 'Description, budget and currency, dates, and the job board fields: the same for both types. A campaign for a wave can stay a draft with a budget of 0, but needs a budget before it goes active or is listed on the jobs board.',
      },
    ],
    notShown: [
      'With waves turned off for the agency, the type choice is not shown and every campaign is a normal one.',
      'A staff member can fill the form, but creating is refused.',
    ],
    read: [
      'apps/main/src/modules/campaigns/components/CampaignForm.vue',
      'campaigns/pages/CampaignCreatePage.vue',
      'apps/api/app/Modules/Campaigns/Http/Controllers/CampaignController.php (store)',
      'Http/Requests/CreateCampaignRequest.php',
      'core/i18n/locales/en/app.json (app.campaigns.type)',
      'CampaignFormWaveType.spec.ts (test names)',
    ],
  },
  '02-05': {
    title: "A campaign's wave",
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/campaigns/${ids.campaign}`,
    ready: WAVE_CARD,
    who: "Every member of the agency's team sees the card; only an admin or a manager sees Change and Unlink.",
    what: 'On a campaign for a wave, the Overview shows which wave it belongs to, and lets the agency link, change or unlink it.',
    how: 'Campaigns → the campaign → Overview (the tab it opens on).',
    state:
      'The campaign "Oatvane Spring campaign" is linked to the wave "Oatvane Spring". No creator is Selected yet, so the link can still change. The 1 on the Applications tab is Nina Holub\'s application (the board, 02-09).',
    usual: 'Press the wave to open its page (02-06).',
    parts: [{ from: WAVE_CARD, to: WAVE_CARD, title: 'The Wave card of the campaign page' }],
    scope: WAVE_CARD,
    titleRow: CAMPAIGN_TITLE.titleRow,
    also: [...CAMPAIGN_TITLE.also],
    controls: [
      {
        sel: '[data-test="campaign-wave-link"]',
        label: 'Oatvane Spring',
        does: 'The wave of this campaign, with its go-live date under it.',
        next: "The wave's page opens (02-06).",
      },
      {
        sel: '[data-test="campaign-wave-change-btn"]',
        label: 'Change',
        who: 'An admin or a manager.',
        does: 'Links the campaign to another wave of the brand that has no campaign.',
        next: 'A list "Choose a wave" opens in the card, with Save changes and Cancel. When the brand has no such wave, it says "This brand has no wave without a campaign."',
        opens: {
          sel: '[data-test="campaign-wave-picker"]',
          what: 'the list of waves in the card',
          close: '[data-test="campaign-wave-cancel"]',
        },
      },
      {
        sel: '[data-test="campaign-wave-unlink-btn"]',
        label: 'Unlink',
        who: 'An admin or a manager.',
        does: 'Takes the campaign off its wave at once, with no question. Nothing else is removed.',
        next: 'The card reads "No wave linked", with a button Link a wave.',
      },
    ],
    notShown: [
      'Locked: once a creator is Selected or further on the board (02-09), Change and Unlink are greyed: "Locked: a creator is Selected or further, so the wave cannot be changed or removed."',
      'No wave: the card reads "No wave linked", with Link a wave.',
      'A normal campaign has no Wave card.',
    ],
    read: [
      'apps/main/src/modules/campaigns/components/CampaignWaveCard.vue',
      'campaigns/pages/CampaignDetailPage.vue',
      'apps/api/app/Modules/Waves/Http/Controllers/CampaignWaveController.php',
      'core/i18n/locales/en/app.json (app.campaigns.waveCard)',
      'CampaignWaveCard.spec.ts (test names)',
    ],
  },
  '02-06': {
    title: "The wave's page and its tracker",
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}/waves/${ids.wave}`,
    ready: '[data-test="steps-panel"]',
    who: "The agency's team: an admin, a manager or a staff member. Edit, the stream menus, Remove and Add step are for an admin or a manager. An editor does not see this page.",
    what: 'One page for the wave: its details, the doors to its strategy, editing and deliverables, and its tracker, the list of every step of the work with an owner, dates and a status, in three streams: UGC video, Statics and Stills.',
    how: 'Brand → Waves → the wave (02-01), or the wave on its campaign (02-05).',
    state:
      'The wave is planned: each of its 24 steps has an owner (Ada, Max, Sam, or the client) and dates. The kick-off call is done. The shot list of the stills is two days late, so Stills reads "Delayed" and the wave "At risk · 1 stream delayed". The strategy has not started.',
    usual:
      'Check the pill at the top and the three stream cards; then work in the list of steps: tick a step when it is done, press an owner or a date to change them (02-07). "Mine" shows your own steps.',
    parts: [
      { from: 'top', to: '[data-test="wave-detail-card"]', title: 'The wave' },
      {
        from: '[data-test="stream-cards"]',
        to: 'bottom',
        title: 'Its three streams and its steps',
      },
    ],
    repeats: [
      {
        sel: '[data-test="steps-group-ugc_video"] [data-test^="step-row-"]',
        keep: 2,
        say: 'The other 10 open UGC video steps are left out of this picture: each row has the same tick, owner, date, status and menu.',
      },
      {
        sel: '[data-test="steps-group-statics"] [data-test^="step-row-"]',
        keep: 2,
        say: 'The other 3 Statics steps are left out of this picture: the same controls.',
      },
      {
        sel: '[data-test="steps-group-stills"] [data-test^="step-row-"]',
        keep: 2,
        say: 'The other 4 Stills steps are left out of this picture: the same controls.',
      },
    ],
    controls: [
      {
        sel: '[data-test="wave-back"]',
        label: 'Back to brand',
        does: "Back to the brand's page (02-01).",
        next: "The brand's page opens (02-01).",
      },
      {
        sel: '[data-test="wave-strategy-btn"]',
        label: 'Strategy & Scripts',
        does: "The wave's strategy: selling points, personas, the messaging matrix, concepts, creators and scripts (stage 03 on).",
        next: 'The strategy opens at its first step not done (stage 03).',
      },
      {
        sel: '[data-test="wave-editing-btn"]',
        label: 'Editing',
        does: "The editing of the wave's videos (stage 08).",
        next: "The wave's editing page opens (stage 08).",
      },
      {
        sel: '[data-test="wave-deliverables-btn"]',
        label: 'Deliverables',
        does: "The wave's finished ads, as they go to the client (stage 09).",
        next: "The wave's deliverables page opens (stages 08 and 09).",
      },
      {
        sel: '[data-test="wave-progress-btn"]',
        label: 'Progress',
        does: 'The whole wave at a glance (stage 10).',
        next: "The wave's progress page opens (stage 10).",
      },
      {
        sel: '[data-test="wave-edit-btn"]',
        label: 'Edit',
        who: 'An admin or a manager.',
        does: "Changes the wave's name, go-live date, markets and campaign.",
        next: 'The Edit wave window opens: the same as New wave (02-02, 02-03), with Save changes.',
        opens: {
          sel: `${WAVE_DIALOG} .v-card`,
          what: 'the Edit wave window',
          close: '[data-test="wave-cancel"]',
        },
      },
      {
        sel: '[data-test="wave-field-brand"] a',
        label: 'Oatvane',
        does: "The brand's page (02-01).",
        next: "The brand's page opens (02-01).",
      },
      {
        sel: '[data-test="market-info-SK"]',
        label: 'Countries in Slovakia',
        does: 'Lists the countries of the market.',
        next: 'A small list opens; Escape or a click outside closes it.',
        opens: { sel: '[data-test="market-countries"]', what: 'the list of countries' },
      },
      {
        sel: '[data-test="wave-campaign-link"]',
        label: 'Oatvane Spring campaign',
        does: "The wave's campaign: its creators and its board (02-05, 02-09).",
        next: "The campaign's page opens, on Overview.",
      },
      {
        sel: '[data-test="steps-filter-all"]',
        label: 'All',
        does: 'Shows every step.',
        next: 'The list shows every stream again.',
      },
      {
        sel: '[data-test="steps-filter-ugc_video"]',
        label: 'UGC',
        does: 'Shows the UGC video steps only; Statics and Stills do the same for theirs.',
        next: 'The list shows that stream only; the stream cards above stay as they are.',
      },
      {
        sel: '[data-test="steps-filter-mine"]',
        label: 'Mine',
        does: 'Shows only the steps you own.',
        next: 'With no step of yours, the list says "No steps match this filter."',
      },
      {
        sel: '[data-test="steps-completed-toggle-ugc_video"]',
        label: 'Show',
        does: 'Shows the finished steps of the stream, folded away in the line beside it; Hide folds them again.',
        next: 'The finished steps appear above the open ones, ticked; the button then reads Hide.',
      },
      {
        sel: '[data-test="steps-group-ugc_video"] [data-test^="step-check-"]',
        label: 'Mark “USPs” as done',
        name: 'Tick',
        does: 'Marks the step done, at once; ticking a done step opens it again. Every member can tick.',
        next: 'For USPs, Personas, Messaging matrix and Concepts, the strategy says when they are done: ticking one before that asks first (02-08).',
        opens: {
          sel: '[data-test="incomplete-dialog"] .v-card',
          what: 'the warning',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="steps-group-ugc_video"] [data-test^="step-owner-"]',
        label: 'Max',
        name: 'Owner',
        does: 'Who does the step: a member of the team, or the client.',
        next: 'The step window opens (02-07).',
        opens: {
          sel: '[data-test="step-dialog"] .v-card',
          what: 'the step window',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="steps-group-ugc_video"] [data-test^="step-due-"]',
        label: /→/,
        name: 'Dates',
        does: 'When the step starts and when it is due. "Today" and "Tomorrow" are written out.',
        next: 'The step window opens (02-07).',
        opens: {
          sel: '[data-test="step-dialog"] .v-card',
          what: 'the step window',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="steps-group-ugc_video"] [data-test^="step-menu-"]',
        label: 'Actions for “USPs”',
        name: 'Step menu',
        does: 'Edit (the step window, 02-07) and, for an admin or a manager, Remove: it asks first, "This cannot be undone." The six strategy steps cannot be removed.',
        next: 'A small menu opens with Edit (and Remove, where it applies).',
        opens: { sel: '.v-overlay--active .v-list', what: 'the menu of the step' },
      },
      {
        sel: '[data-test="stream-menu-statics"]',
        label: 'Actions for Statics',
        who: 'An admin or a manager.',
        does: 'Remove stream: takes Statics and its steps off the wave, after a question ("This cannot be undone."). UGC video cannot be removed.',
        next: 'A small menu opens with Remove stream.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the menu of the stream' },
      },
      {
        sel: '[data-test="step-add"]',
        label: '+ Add step to a stream',
        who: 'An admin or a manager.',
        does: 'Adds a step of your own to a stream.',
        next: 'The step window opens, titled "Add step".',
        opens: {
          sel: '[data-test="step-dialog"] .v-card',
          what: 'the Add step window',
          close: '[data-test="step-cancel"]',
        },
      },
    ],
    also: [
      {
        sel: '[data-test^="steps-filter-statics"], [data-test^="steps-filter-stills"]',
        name: 'Statics and Stills',
        does: 'Show the steps of that stream only.',
      },
      {
        sel: '[data-test="stream-menu-stills"]',
        name: 'Actions for Stills',
        does: 'The same menu as for Statics.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the menu of the stream' },
      },
      {
        sel: '[data-test^="step-check-"], [data-test^="step-owner-"], [data-test^="step-due-"], [data-test^="step-menu-"]',
        name: 'The other rows',
        does: 'The same tick, owner, dates and menu as the first row.',
      },
    ],
    notShown: [
      'On track: with no open step past its date, the pill reads "On track" and the stream cards "On track".',
      'A removed stream: "+ Add stream" appears beside "+ Add step to a stream", to put it back.',
      'Strategy rows set by hand: a row ticked done before its strategy step shows "Set by hand · the step says …".',
      'A staff member: no Edit, no stream menus, no Remove and no Add step.',
    ],
    read: [
      'apps/main/src/modules/waves/pages/WaveDetailPage.vue',
      'waves/components/WaveTrackerSection.vue',
      'waves/components/WaveStepsPanel.vue',
      'waves/components/WaveStreamCard.vue',
      'waves/components/MarketCountriesInfo.vue',
      'waves/trackerFormat.ts',
      'apps/api/app/Modules/Waves/Http/Controllers/WaveTrackerController.php',
      'Steps/WaveTrackerCalculator.php, Services/WaveStepService.php',
      'core/i18n/locales/en/app.json (app.waves.tracker)',
      'WaveDetailPage.spec.ts, WaveTrackerSection.spec.ts, WaveStepsPanel.spec.ts, WaveStreamCard.spec.ts (test names)',
    ],
  },
  '02-07': {
    title: 'A step of the tracker',
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}/waves/${ids.wave}`,
    ready: '[data-test="steps-panel"]',
    prepare: async (page) => {
      await row(page, 'Shot list')
        .locator('[data-test^="step-owner-"]')
        .evaluate((e) => e.click())
      await page
        .locator('[data-test="step-dialog"] .v-card')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: '[data-test="step-dialog"]',
    who: "Every member of the agency's team; the name and the stream only for an admin or a manager.",
    what: 'Who does a step and when, and how far it is.',
    how: 'The wave page (02-06): press the owner or the date of a step, or its menu → Edit.',
    state: "The shot list of the stills, Max's: in progress, and two days late.",
    usual: 'Change the owner or the dates, then Save changes.',
    controls: [
      {
        sel: '[data-test="step-name-input"]',
        label: 'Step name',
        who: 'An admin or a manager; the others see the name only.',
        does: 'The name of the step. Strategy steps can be renamed too.',
        next: 'Empty, the window says "Enter a step name."',
      },
      {
        sel: '[data-test="step-stream-select"]',
        label: 'Stream',
        who: 'An admin or a manager; not on the six strategy steps.',
        does: 'Moves the step to the end of another stream.',
        next: 'A list of the streams on the wave opens.',
        opens: { sel: '.wave-dialog-menu', what: 'the list of streams' },
      },
      {
        sel: '[data-test="step-owner-select"]',
        label: 'Owner',
        does: 'Unassigned, Client, or a member of the team.',
        next: 'A list opens: Unassigned, Client, then the members of the team.',
        opens: { sel: '.wave-dialog-menu', what: 'the list of owners' },
      },
      {
        sel: '[data-test="step-status-select"]',
        label: 'Status',
        does: 'Not started, In progress or Done. The list of steps adds "Up next", "Due today" and "Delayed" from the dates.',
        next: 'Done for USPs, Personas, Messaging matrix or Concepts before the strategy is: the window asks first (02-08).',
        opens: { sel: '.wave-dialog-menu', what: 'the list of statuses' },
      },
      {
        sel: '[data-test="step-starts-on"]',
        label: 'Start date',
        does: 'The day the work starts.',
        next: 'Type the date, or pick it in the calendar that opens.',
      },
      {
        sel: '[data-test="step-due-on"]',
        label: 'Due date',
        does: 'The day it is due. Once it has passed while the step is open, the step and its stream read "Delayed", and the wave "At risk".',
        next: 'Before the start date, the window says "The due date cannot be before the start date."',
      },
      {
        sel: '[data-test="step-cancel"]',
        label: 'Cancel',
        does: 'Closes the window. Nothing is saved.',
        next: 'The wave page is as before.',
      },
      {
        sel: '[data-test="step-save"]',
        label: 'Save changes',
        does: 'Saves what you changed, and only that.',
        next: 'The window closes; the row shows the change.',
      },
    ],
    notShown: [
      'Add step: the same window from "+ Add step to a stream", without Status, titled "Add step".',
      'Errors: "The owner must be an active member of this agency, or Client." and "Your role cannot make this change."',
    ],
    read: [
      'apps/main/src/modules/waves/components/WaveStepDialog.vue',
      'waves/components/WaveStepsPanel.vue',
      'waves/components/WaveTrackerSection.vue',
      'apps/api/app/Modules/Waves/Http/Controllers/WaveStepController.php',
      'Services/WaveStepService.php',
      'core/i18n/locales/en/app.json (app.waves.tracker.dialog)',
      'WaveTrackerSection.spec.ts (test names)',
    ],
  },
  '02-08': {
    title: 'A strategy step ticked too early',
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}/waves/${ids.wave}`,
    ready: '[data-test="steps-panel"]',
    // The tick on Personas: the server refuses it (the strategy has no persona yet) and the page asks. The page is closed with the
    // question open, so nothing is saved.
    prepare: async (page) => {
      await row(page, 'Personas')
        .locator('[data-test^="step-check-"]')
        .evaluate((e) => e.click())
      await page
        .locator('[data-test="incomplete-dialog"] .v-card')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: '[data-test="incomplete-dialog"]',
    who: "Every member of the agency's team who can tick a step.",
    what: 'USPs, Personas, Messaging matrix and Concepts are done when their strategy step is. Ticking one of them before that asks first, and says how far the strategy really is.',
    how: 'The wave page (02-06): tick USPs, Personas, Messaging matrix or Concepts, or set its Status to Done in the step window (02-07).',
    state: 'Ada ticked Personas; the wave has no persona yet, for its one market.',
    usual:
      'Cancel, and finish the strategy step instead (stage 03). Set anyway only when the work was done outside the app.',
    controls: [
      {
        sel: '[data-test="confirm-cancel"]',
        label: 'Cancel',
        does: 'The row goes back as it was. Nothing is saved.',
        next: 'The window closes; the row is not ticked.',
      },
      {
        sel: '[data-test="confirm-ok"]',
        label: 'Set anyway',
        does: 'Sets the row to Done all the same.',
        next: 'The row shows "Set by hand · the step says Not started (0 of 1 market)", until the strategy catches up.',
      },
    ],
    notShown: [
      'Opening a done row again (untick) never asks.',
      'Creators and Scripts, the other two strategy steps, never ask.',
    ],
    read: [
      'apps/main/src/modules/waves/components/WaveConfirmDialog.vue',
      'waves/components/WaveTrackerSection.vue',
      'apps/api/app/Modules/Waves/Services/WaveStepService.php (applyStatus)',
      'Steps/WaveStrategyRowRules.php',
      'core/i18n/locales/en/app.json (app.waves.tracker.incomplete, handSet)',
      'WaveTrackerSection.spec.ts (test names)',
    ],
  },
  '02-09': {
    title: 'The wave board',
    seed: 'wave',
    signIn: ADA,
    url: (ids) => `/campaigns/${ids.campaign}?tab=board`,
    ready: '[data-test="board-columns"] .board-card',
    who: "Every member of the agency's team who can open the campaign. Every one of them can move a card.",
    what: "A campaign for a wave has the wave board: a column for each stage of a creator's work on the wave, from Invited to Approved, and Dropped.",
    how: 'Campaigns → the campaign → Board.',
    state:
      'Two creators are invited: Mira Novak has not answered yet ("Invited"), Lena Varga has accepted ("Accepted invite"). Both cards are in Invited. A third creator, Nina Holub, found the campaign on the jobs board (Ada listed it there) and applied with a note: her application waits in Applied. On a normal screen the board scrolls sideways; these two pictures show it at its full width, all nine columns: picture a from Applied to Filming, picture b from Submitted / in review to Dropped.',
    usual:
      "Drag a card to the next column as the creator's work goes on; press a card for the creator's messages, offer and work.",
    // Ruling 1 of the reviewer (2026-12-16): all nine columns, each picture with the page's title row and tabs.
    openOut: { sel: '[data-test="board-columns"]' },
    parts: [
      {
        from: 'top',
        to: 'bottom',
        right: 'screen',
        title: 'From Applied to Filming',
      },
      {
        from: '[data-test="board-columns"]',
        to: 'bottom',
        left: BOARD_COLUMN('Submitted / in review'),
        head: true,
        title: 'From Submitted / in review to Dropped',
      },
    ],
    scope: '[data-test="board-view"]',
    titleRow: CAMPAIGN_TITLE.titleRow,
    controls: [
      {
        sel: '[data-test^="board-application-profile-"]',
        label: /Nina Holub/,
        name: "The applicant's name",
        does: "Opens the creator's profile in a box, over the board.",
        next: 'Her profile opens; it closes with its X.',
        opens: {
          sel: '[data-test="creator-profile-dialog"]',
          what: "the creator's profile",
          close: '[data-test="creator-profile-dialog-close"]',
        },
      },
      {
        sel: '[data-test^="board-application-message-"]',
        label: 'Message',
        does: 'Opens the messages with this creator (05-02 shows them once she is accepted).',
        next: 'The Messages page opens on her conversation.',
      },
      {
        sel: '[data-test^="board-application-reject-"]',
        label: 'Reject',
        does: 'Turns the application down.',
        next: 'A box asks first: "Reject this application?" She is told she was not selected; it cannot be undone, and she cannot apply again.',
        opens: {
          sel: '[data-test="reject-application-dialog"]',
          what: 'the box "Reject this application?"',
          close: '[data-test="reject-application-cancel"]',
          destructive: true,
        },
      },
      {
        sel: '[data-test^="board-application-accept-"]',
        label: 'Accept',
        does: 'Accepts the application. On a campaign for a wave, applying was her yes: she becomes a candidate at once, with no offer, and is not told (the brand still chooses; 05-02).',
        next: 'A box asks first ("Accept Nina Holub", with her note): it asks for no fee, and says she is not told now. Then her card moves to Invited as accepted, and she is one of the creators the agency can put in the wave (05-04).',
        opens: {
          sel: '[data-test="accept-application-dialog"]',
          what: 'the box "Accept Nina Holub"',
          close: '[data-test="accept-application-cancel"]',
          destructive: true,
        },
      },
      {
        sel: '.board-card:has-text("Mira Novak")',
        label: /Mira Novak/,
        name: "A creator's card",
        does: 'One card per invited creator: the name and where they stand ("Invited", "Accepted invite", "Declined"). Drag it to another column; only a creator who has accepted can go into Selected or further.',
        next: "Pressed: the creator's window opens, with the messages, the offer and the work.",
        opens: {
          sel: '[data-test="board-card-drawer"]',
          what: "the creator's window",
          close: '[data-test="board-card-drawer-close"]',
        },
      },
    ],
    also: [
      {
        sel: '.board-card:has-text("Lena Varga")',
        name: "Lena Varga's card",
        does: "The same as Mira Novak's.",
      },
      ...CAMPAIGN_TITLE.also,
    ],
    notShown: [
      'More applicants: each waits in Applied as Nina does; the count beside "Applied" and the Applications tab say how many.',
      'A refused move: "Only a creator who has accepted can be moved into this column."',
      "Locked wave: once a card is in Selected or further, the campaign's wave cannot be changed (02-05).",
      'A wave board has no Automations and no Add column: its columns are fixed.',
    ],
    read: [
      'apps/main/src/modules/boards/components/BoardView.vue',
      'boards/components/BoardColumns.vue, BoardColumn.vue, BoardCard.vue, BoardApplicationsColumn.vue',
      'campaigns/components/AcceptApplicationDialog.vue, RejectApplicationDialog.vue',
      'apps/api/app/Modules/Campaigns/Http/Controllers/CampaignApplicationController.php (accept), Services/WaveApplicantCandidates.php',
      'boards/components/BoardCardDrawer.vue',
      'campaigns/pages/CampaignDetailPage.vue, campaigns/campaignTabs.ts',
      'apps/api/app/Modules/Boards/Support/BoardDefaults.php',
      'core/i18n/locales/en/app.json (app.campaigns.board)',
      'WaveBoard.spec.ts (test names)',
    ],
  },
}

export const README_02 = {
  before: [
    "Stage 01: Oatvane's client person Vera Client has access to the portal and is answering the onboarding questionnaire.",
    "The agency's team: Ada Admin, Max Manager and Sam Staff. Mira Novak and Lena Varga are creators on the agency's roster.",
  ],
  next: [
    "Nobody outside the agency is told about a new wave, its markets, its tracker or its campaign: these are the agency's own planning.",
    'Agency to creator: an invited creator is told in the app (bell, and push if she allows it) and answers in her app (stage 05). An accepted creator can then be moved on the board.',
    "Stage 03: the agency writes the wave's strategy (selling points, personas, the messaging matrix, concepts); as each strategy step is done, its row in the tracker is done too.",
  ],
}
