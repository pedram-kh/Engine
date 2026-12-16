// The title rows of the pages that several pictures show a section of (ruling 2 of the reviewer, 2026-12-16): a picture of one section
// lower on a page keeps the page's title row, put above it by the script. Its controls are not numbered there: each has one line under
// "Also on this screen". Read from: apps/main/src/modules/agency/components/AgencyPageHeader.vue, brands/pages/BrandDetailPage.vue,
// campaigns/pages/CampaignDetailPage.vue, core/i18n/locales/en/app.json (app.brands.actions, app.brands.archive, app.campaigns.tabs,
// app.campaigns.invite, app.editing.client.library).

const HEADER = '[data-test="agency-page-header"]'

/** The brand's page: its heading row, and the Brand / Ad library tabs (shown while the client's ad review is on). */
export const BRAND_TITLE = {
  titleRow: [HEADER, '[data-test="brand-detail-tabs"]'],
  also: [
    {
      sel: `${HEADER} a[aria-label="Back to brands"]`,
      name: 'Back to brands (the arrow)',
      does: 'Back to the list of brands.',
    },
    {
      sel: '[data-test="brand-edit-btn"]',
      label: 'Edit',
      name: 'Edit',
      does: "Opens the brand's edit page: its name and its details.",
    },
    {
      sel: '[data-test="brand-archive-btn"]',
      label: 'Archive',
      name: 'Archive',
      does: 'Archives the brand, after a question ("Archive brand"): it leaves the active list but can be restored later; an archived brand can be read, not changed.',
      opens: {
        sel: '[data-test="brand-detail-archive-dialog"] [data-test="brand-detail-archive-cancel"]',
        what: 'the question "Archive brand"',
        close: '[data-test="brand-detail-archive-cancel"]',
        destructive: true,
      },
    },
    {
      sel: '[data-test="brand-detail-tabs"] .v-tab',
      name: 'Brand and Ad library (the tabs)',
      does: "Brand: the brand's details and its cards (this page). Ad library: the brand's finished ads (stage 09).",
    },
  ],
}

/** A campaign's page: its heading row (Back, the brand, Invite creators) and its tabs. */
export const CAMPAIGN_TITLE = {
  titleRow: [HEADER, '[data-test="campaign-tabs"]'],
  also: [
    {
      sel: '[data-test="campaign-detail-back"]',
      name: 'Back to campaigns (the arrow)',
      does: 'Back to the list of campaigns.',
    },
    {
      sel: '[data-test="campaign-detail-brand-link"]',
      name: 'The brand (under the name)',
      does: "The brand's page.",
    },
    {
      sel: '[data-test="campaign-detail-invite"]',
      label: 'Invite creators',
      name: 'Invite creators',
      does: 'Opens the Creators tab with the window to invite creators to the campaign.',
      // Opened last of a screen's checks: it leaves the page on the Creators tab (put these lines at the end of `also`).
      opens: {
        sel: '[data-test="invite-creators-dialog"] [data-test="invite-creators-cancel"]',
        what: 'the window to invite creators',
        close: '[data-test="invite-creators-cancel"]',
      },
    },
    {
      sel: '[data-test="campaign-tabs"] .v-tab',
      name: 'The tabs (Overview, Attachments, Creators, Board, Applications, Messages, Settings)',
      does: 'Each opens that part of the campaign on this page; Settings only for those who may change the campaign.',
    },
  ],
}
