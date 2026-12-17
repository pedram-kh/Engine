// Stage 05 of the picture user guide, "Creators and scripts": its screens (BUILT) and its README's words. Format: see ../screens.mjs
// and PLAN.md §4. The example is at the seeder's step "scripts" (Guide\GuideStage05::stepScripts): Mira Novak (SK-C1, persona SK1) and
// Lena Varga (SK-C2, persona SK2) are the wave's creators in Slovakia; Mira's Script 1 is written (three hooks, four lines, English and
// Slovak); the first script Ada started for Lena is archived (05-09), so Lena has no live script. The stage's pilot, 05-06 (the script
// editor), stays in ../screens.mjs and is shot after these, in the same step.
// Three screens are shot at an earlier or a later step, said in each: 05-01 and 05-04 at "shared" (Mira is still only invited, nobody
// is in the wave yet), 05-05, 05-10 and 05-11 at "handoff" (the client has approved Mira and version 1 of her script: stages 06, 07).
// Nothing here creates, saves or removes anything: every box is left open, unsaved, when the picture's page is closed; the confirm
// boxes are never confirmed; 05-12 blocks the editor's saving in its own page only, so that the box "Leave without saving?" shows.
import { ADA, MIRA } from './people.mjs'

/** The strategy pages of the example's wave. */
const base = (ids) => `/brands/${ids.brand}/waves/${ids.wave}/strategy`

/** Presses a control where it is, as a click would, without scrolling (a dialog opened from a scrolled page is drawn shifted).
 *  Copied from s03.mjs / s04.mjs. */
async function press(page, sel) {
  await page
    .locator(sel)
    .first()
    .evaluate((e) => e.click())
}
/** Waits for the box to show, then moves the mouse away, so no hover or tooltip is in the picture. Copied from s03.mjs / s04.mjs. */
async function settle(page, sel) {
  await page.locator(sel).first().waitFor({ state: 'visible', timeout: 10_000 })
  await page.mouse.move(0, 0)
  await page.waitForTimeout(600)
}

const WHO_STRATEGY =
  "The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy."

/** The top of every strategy page (as on 05-06): back, the preview, the share sheet and the steps. Copied from s03.mjs (HEAD). */
const HEAD = [
  {
    sel: '[data-test="strategy-back"]',
    label: 'Back to wave',
    does: 'Back to the wave page.',
    next: 'The wave page opens (02-06).',
  },
  {
    sel: '[data-test="strategy-preview-btn"]',
    label: 'Preview as client',
    does: "Shows the strategy as Oatvane's people would see it in the portal. Nothing is saved or sent from the preview.",
    next: 'The preview opens (04-04).',
  },
  {
    sel: '[data-test="strategy-share-btn"]',
    label: 'Share with client',
    does: "Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Creators and Scripts are shared there too (stage 06).",
    next: 'The sheet opens at the side (04-01).',
    who: 'Changing what is shared: an admin or a manager only. A staff member sees the sheet but cannot change it.',
    opens: {
      sel: '[data-test="client-share-sheet"]',
      close: '[data-test="client-share-close"]',
      what: 'the share sheet',
    },
  },
  {
    sel: '[data-test="strategy-stepper"]',
    own: true,
    label: 'Strategy steps',
    does: 'The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts (stage 03), then Creators and Scripts. Pressing a step opens it.',
    next: 'That step opens on this page.',
  },
]

/** The market tab of the creators and scripts steps. Copied from s03.mjs (MARKET). */
const MARKET = (does) => [
  {
    sel: '[data-test="market-tab-SK"]',
    label: /^Slovakia\b/,
    name: 'Slovakia',
    does,
    next: "The step shows that market's part. A wave with several markets has a tab for each.",
  },
  {
    sel: '[data-test="market-info-SK"]',
    label: 'Countries in Slovakia',
    does: 'Lists the countries the market covers.',
    next: 'A small list opens; a click outside closes it.',
    opens: { sel: '[data-test="market-countries"]', what: 'the list of countries' },
  },
]

export const BUILT_05 = {
  '05-01': {
    title: "A wave's invitation, on the creator's phone",
    seed: 'shared',
    signIn: MIRA,
    url: () => '/creator/assignments',
    ready: '[data-testid^="creator-assignment-wave-invite-"]',
    who: 'The creator who was invited, and nobody else. The phone app shows the same screen.',
    what: 'A campaign made for a wave invites a creator as a candidate: the brand still chooses its creators. The invitation says so in one line under the offer. Accepting puts the creator on the list of candidates; the job itself starts only when the brand has approved them and the agency sends the brief.',
    how: 'Bottom menu → Invitations. The dashboard shows the same line under its invitations card.',
    state:
      'Mira Novak was invited to "Oatvane Spring campaign", the campaign made for the wave "Oatvane Spring" (stage 02), for €900.00, and has not answered yet. The line under the offer reads "You\'re invited as a candidate for Oatvane Spring campaign, subject to the brand\'s approval."',
    usual:
      'Read the offer (View brief), then Accept invitation. The agency then puts the creator in the wave (05-03); the brand approves or not (stage 06).',
    controls: [
      {
        sel: '[data-testid^="creator-assignment-accept-"]',
        label: 'Accept invitation',
        does: 'Says yes to the invitation, at once, with no box to confirm.',
        next: 'A message reads "Thank you. You are on the list as a candidate. We will tell you when the brand has decided." The card reads "Candidate"; the agency sees her as accepted.',
      },
      {
        sel: '[data-testid^="creator-assignment-view-"]',
        label: 'View brief',
        does: 'Opens the invitation on a page of its own: the campaign, the fee, the dates and what is to be made.',
        next: 'The invitation page opens, with the same candidate line and the same Accept and Decline.',
      },
      {
        sel: '[data-testid^="creator-assignment-decline-"]',
        label: 'Decline',
        does: 'Says no to the invitation, at once, with no box to confirm.',
        next: 'The card reads "Declined"; the agency sees it on the campaign.',
      },
    ],
    notShown: [
      'The job page: a creator who applied to a listed campaign and was then invited reads the same line there, "You\'re invited as a candidate for …, subject to the brand\'s approval.", with "View offer". Mira was invited without applying, so this example has no such job page.',
      'The dashboard: the invitations card carries the same candidate line.',
      'Not selected: if the brand chooses other creators, the invitation reads "You were not selected for this campaign", with the agency\'s note if it wrote one (07-10).',
      'Confirmed: once the brand has approved the creator and the agency sends the brief, the line reads "You are confirmed for … Your brief is ready." with "Open your brief" (07-05).',
      'A campaign not made for a wave has no candidate line: its invitation reads as before.',
    ],
    read: [
      'apps/main/src/modules/creators/pages/CreatorAssignmentsPage.vue',
      'creators/pages/CreatorJobDetailPage.vue, CreatorDashboardPage.vue, components/DashboardInvitationCard.vue (main...pl diffs)',
      'creators/waveWording.ts',
      'core/i18n/locales/en/creator.json (creator.ui.assignments, creator.ui.wave)',
      'apps/api/app/Modules/Strategy/Support/WaveCreatorWording.php',
      'apps/api/app/Modules/Creators/Http/Controllers/CreatorAssignmentController.php (toRow)',
      'creators/pages/CreatorWave.spec.ts (test names)',
    ],
  },

  '05-02': {
    title: 'Messages with a creator who has not been told',
    // Ruling a of 2026-12-16: Nina Holub applied (stage 02) and Ada accepted her at the step "handoff" without telling her; she is
    // told she was not selected at the step "brief", so the line shows only at "handoff".
    seed: 'handoff',
    signIn: ADA,
    // As the product's own links open it (the board's Message, the creator's profile): with her name, for the title.
    url: (ids) => `/messages/${ids.nina_creator}?name=${encodeURIComponent('Nina Holub')}`,
    ready: '[data-test="relationship-not-told-line"]',
    titleRow: ['[data-test="agency-inbox-header"]'],
    who: "The agency's team: an admin, a manager or a staff member.",
    what: "The agency's messages with one creator. When the creator applied to a campaign made for a wave and the agency accepted her, she is a candidate but has not been told: the brand still chooses. A quiet line above the box says so, so that nobody gives it away by mistake. The box works as usual.",
    how: 'Messages → the creator in the list (or her name on the campaign or in the creators step).',
    state:
      'Nina Holub applied to "Oatvane Spring campaign" from the jobs board with a note; Ada accepted her and put her in Slovakia, and has written nothing to her. The line reads "This creator has not been told they were accepted."',
    usual:
      'Write only what does not give the decision away; the creator hears it when the brief is sent (07-03) or when she is told she was not selected (07-04).',
    controls: [
      {
        sel: '[data-test="relationship-thread-avatar-link"]',
        label: /./,
        name: "Nina's picture",
        does: "Opens the creator's profile (no photo here: the first letter of her name).",
        next: "The creator's page in My creators opens.",
      },
      {
        sel: '[data-test="relationship-thread-title"]',
        label: 'Nina Holub',
        does: "The creator's name; it opens her profile too.",
        next: 'As above.',
      },
      {
        sel: '[data-test="relationship-attach-toggle"]',
        label: 'Attachment',
        does: 'Adds a file or a link to the message.',
        next: 'A small menu opens with a file button and "Add link".',
        opens: {
          sel: '[data-test="relationship-attach-menu"]',
          what: 'the attachment menu',
          close: '[data-test="relationship-attach-toggle"]',
        },
      },
      {
        sel: '[data-test="relationship-compose-body"]',
        label: /./,
        name: 'The message box',
        does: 'A message to the creator. The line above it says that she has not been told she was accepted.',
        next: 'Sent with the button beside it; she reads it in her messages.',
      },
      {
        sel: '[data-test="relationship-send"]',
        label: /./,
        name: 'Send',
        does: 'Sends the message, at once.',
        next: 'The message shows in the conversation.',
      },
    ],
    also: [
      {
        sel: '[data-test="agency-inbox-new"]',
        name: 'New conversation (the pencil, in the title row)',
        does: 'Starts a conversation with another creator of the agency.',
      },
      {
        sel: '[data-test="agency-inbox-search"] input',
        name: 'Search creators or messages',
        does: 'Finds a conversation in the list by name or by its words.',
      },
      {
        sel: '[data-test="agency-inbox-toggle-all"], [data-test="agency-inbox-toggle-unread"]',
        name: 'All, Unread',
        does: 'Shows every conversation, or only those with messages not read yet.',
      },
      {
        sel: '[data-test="relationship-inbox-start"]',
        name: 'Start a conversation',
        does: 'Shown while the list is empty: the same as the pencil. The list is empty here because nobody has written to Nina yet.',
      },
    ],
    notShown: [
      'Told: once the brief is sent or she is told she was not selected, the line is gone.',
      'A creator who was invited (Mira, Lena) never has the line: an invitation tells her.',
      'The Messages tab of her card on the board (07-12) shows the same line above its box. Only when her direct thread is closed as well is the box there shut, with the same words in its place.',
    ],
    read: [
      'apps/main/src/modules/agency/components/AgencyRelationshipThreadView.vue',
      'agency/components/AgencyRelationshipThreadView.notTold.spec.ts',
      'messaging/pages/AgencyRelationshipThreadPage.vue, messaging/components/ChatPanel.vue (the campaign thread: "chat-not-told")',
      'apps/api/app/Modules/Messaging/Support/UntoldApplicant.php',
      'apps/api/app/Modules/Messaging/Http/Controllers/AgencyRelationshipMessageController.php',
      'apps/api/app/Modules/Campaigns/Services/WaveApplicantCandidates.php',
    ],
  },

  '05-03': {
    title: 'The creators of a market',
    seed: 'scripts',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="creators-grid"] [data-test^="creator-card-"]',
    who: WHO_STRATEGY,
    what: "Step 5: which creators make the wave's videos in each market, and which persona each one speaks for. The creators come from the campaign made for the wave: those who applied and those who were invited. Each card follows the creator's place on the campaign board.",
    how: 'Strategy & Scripts → step "Creators", then the market\'s tab.',
    state:
      'Slovakia has two creators, both from the campaign and both "Accepted": Mira Novak (SK-C1, for SK1 "The parent out of the door") and Lena Varga (SK-C2, for SK2 "The early shift worker"). No creator speaks for SK3, so a line says "No creator in play for: SK3". The client has not answered yet ("No answer from the client yet"); the brief is "Not ready" for both.',
    usual:
      'Add creators from the campaign (05-04); give each a persona; write their scripts (05-06); share the step with the client (stage 06). Once the brand has approved its creators, tell the others they were not selected (07-04) and send the brief (07-03).',
    parts: [
      {
        from: 'top',
        to: '[data-test="creators-persona-warning"]',
        title: 'The top of the step, the dates for creators and the coverage line',
      },
      {
        from: '[data-test="creators-grid"]',
        to: 'bottom',
        title: "The creators' cards",
      },
    ],
    controls: [
      ...HEAD,
      ...MARKET(
        'The market whose creators are shown. The number beside the name is how many creators it has.',
      ),
      {
        sel: '[data-test="creators-notes-open"]',
        label: /^Notes \(\d+\)$/,
        does: "Internal notes on this step for this market, for the agency's team; the client never sees them.",
        next: 'The notes open in a panel at the side (as on 03-14).',
        opens: {
          sel: '.v-navigation-drawer--active [data-test$="notes-sheet-title"]',
          what: 'the notes panel',
        },
      },
      {
        sel: '[data-test="creators-not-selected-all"]',
        label: 'All remaining candidates…',
        does: 'Tells several candidates at once that they were not selected: they are told, their scripts are archived and the client no longer sees them.',
        next: 'A box lists the candidates to tick (07-04).',
        who: 'An admin or a manager only.',
        opens: {
          sel: '[data-test="not-selected-bulk-dialog"] .v-card',
          what: 'the box of the remaining candidates (07-04)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="creators-add"]',
        label: 'Add creators',
        does: "Opens the campaign's applicants and invitees, filtered to this market's countries, to add some to the wave.",
        next: 'The box "Add creators to Slovakia" opens (05-04).',
        opens: {
          sel: '[data-test="creator-picker"] .v-card',
          what: 'the box "Add creators to Slovakia" (05-04)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test^="creator-slot-code-edit-"]',
        label: 'SK-C1',
        name: 'Slot code',
        does: "The creator's short code in this wave; her scripts carry it (SK-C1 on 05-06). Press it to change it, in place.",
        next: 'The code becomes a box to type in; Enter, or a click elsewhere, saves it.',
      },
      {
        sel: '[data-test^="creator-persona-"]',
        label: 'Persona',
        name: 'Persona',
        does: 'The persona this creator speaks for. Her scripts take their brief from it: the persona, its USPs and its angles.',
        next: "A list of the market's personas opens; the choice saves at once.",
        opens: { sel: '.strategy-menu .v-list', what: 'the list of personas' },
      },
      {
        sel: '[data-test^="creator-profile-"]',
        label: 'Profile',
        does: "Shows the creator's profile, as on the campaign, without leaving the step.",
        next: 'The profile opens in a box.',
        opens: {
          sel: '[data-test="creator-profile-dialog"] .v-card',
          close: '[data-test="creator-profile-dialog-close"]',
          what: "the creator's profile",
        },
      },
      {
        sel: '[data-test^="creator-replace-"]',
        label: 'Replace',
        does: "Swaps this creator for another from the campaign: the slot, its code and its persona stay; the client's answers on the old creator go. If she has scripts, the box asks whether they go to the new creator (the default) or are archived.",
        next: 'The box "Replace Mira Novak" opens, as 05-04 with one creator to pick.',
        opens: {
          sel: '[data-test="creator-picker"] .v-card',
          close: '[data-test="creator-picker-cancel"]',
          what: 'the box "Replace Mira Novak"',
        },
      },
      {
        sel: '[data-test^="creator-remove-"]',
        label: 'Remove',
        does: 'Takes the creator out of the wave: her board card goes back to where it was and the slot is deleted. The campaign itself is not changed. A box asks first.',
        next: 'The box "Remove this creator from the wave?" opens; for a creator with scripts it also asks what becomes of them.',
        opens: {
          sel: '[data-test="creator-remove-dialog"] .v-card',
          close: '[data-test="creator-remove-dialog"] [data-test="confirm-cancel"]',
          what: 'the confirm box',
          destructive: true,
        },
      },
    ],
    also: [
      {
        sel: '[data-test="handoff-panel"]',
        name: 'Dates for creators',
        does: 'The dates and the notes every brief of this wave starts from: Acknowledge by, Film by, Upload by, and Notes for creators, with Save (07-02).',
      },
      {
        sel: '[data-test^="creator-card-"] [data-test="cv-badge"], [data-test^="creator-card-"] [data-test="cv-comments-toggle"]',
        name: 'The comment bubble and Comments, on each card',
        does: 'The comments on this creator, written by the client and by the agency. They stay empty until the creators are shared with the client (stage 06).',
      },
      {
        sel: '[data-test^="creator-decide-"]',
        name: "Record on the client's behalf, on each card",
        does: "Writes down the client's answer on this creator when it came by phone or in a meeting (06-03). An admin or a manager only.",
        opens: {
          sel: '[data-test="creator-decision-dialog"] .v-card',
          what: 'the box "Record on the client\'s behalf" (06-03)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test^="creator-not-selected-"]',
        name: 'Tell them they were not selected, on each card',
        does: 'Tells this creator that the brand chose others, with a note if wished (07-04). An admin or a manager only.',
        opens: {
          sel: '[data-test="not-selected-dialog"] .v-card',
          what: 'the box "Tell them they were not selected" (07-04)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test^="creator-card-"]:has-text("Lena Varga")',
        name: "Lena Varga's card",
        does: "The same controls as Mira Novak's card, for Lena (SK-C2, persona SK2).",
      },
      {
        sel: '[data-test="creators-add-slot"]',
        name: 'Add creators (the tile)',
        does: 'The same as Add creators at the top.',
        opens: {
          sel: '[data-test="creator-picker"] .v-card',
          what: 'the box "Add creators to Slovakia" (05-04)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'No creator yet: "Add creators" in the middle of the page (05-04 starts from there).',
      'A wave whose campaign has no applicant and no invitee: the box says "No applicants or invitees yet" and links to the campaign.',
      'A creator who applied and was accepted by the agency but not yet told: the card reads "Not told yet", and messages to them wait (05-02). Sending the brief is what tells them (07-02, 07-03).',
      "After the client's answer (stage 06): each card shows it, with History (05-05).",
      'At the most creators a market or a wave may have: "Maximum of … creators reached …", and Add creators is shut.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/CreatorsStep.vue',
      'strategy/components/WaveCreatorCard.vue (slot)',
      'strategy/components/WaveHandoffPanel.vue',
      'strategy/components/StrategyConfirmDialog.vue',
      'strategy/components/NotSelectedDialog.vue, NotSelectedBulkDialog.vue (test ids)',
      'strategy/components/NotesSheet.vue (test ids)',
      'components/CreatorProfileDialog.vue (test ids)',
      'strategy/pages/StrategyPage.vue (canManage, canDecide)',
      'core/i18n/locales/en/app.json (app.strategy.creators)',
      'apps/api/app/Modules/Strategy/Http/Resources/WaveCreatorPresenter.php',
      'apps/api/app/Modules/Strategy/Services/WaveCreatorService.php (add)',
    ],
  },

  '05-04': {
    title: 'Adding creators from the campaign',
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="creators-empty"]',
    prepare: async (page) => {
      await press(page, '[data-test="creators-add"]')
      await settle(page, '[data-test="creator-picker"] [data-test^="picker-card-"]')
      // Mira is ticked, in the page only: nothing is added.
      await press(page, '[data-test^="picker-card-"][aria-label="Mira Novak"]')
      await settle(page, '[data-test="creator-picker-names"]')
    },
    shot: 'screen',
    scope: '[data-test="creator-picker"]',
    keepOpen: true,
    who: WHO_STRATEGY,
    what: "The creators of a wave come from its campaign: those who applied and those the agency invited. The box lists them, filtered to the market's countries; tick the ones to add, and choose the persona they speak for.",
    how: 'Creators (05-03) → Add creators.',
    state:
      'Nobody is in the wave yet. The campaign "Oatvane Spring campaign" has three creators in Slovakia: Lena Varga, invited and "Accepted"; Mira Novak, invited and not yet answered ("Contacted"); and Nina Holub, who applied to the campaign and has had no answer ("Shortlisted", "Applied"). Ada has ticked Mira; nothing is added yet.',
    usual:
      'Tick the creators; choose the persona they speak for, or leave it to choose per creator later; press Add. They appear in the step as cards, in the order they were added.',
    controls: [
      {
        sel: '[data-test="creator-picker-close"]',
        label: 'Close',
        does: 'Closes the box; nobody is added.',
        next: 'The creators step, as before.',
      },
      {
        sel: '[data-test="creator-picker-search"]',
        label: 'Search creators',
        does: 'Finds creators of the campaign by name.',
        next: 'The list shows the creators that match.',
      },
      {
        sel: '[data-test="creator-picker-country-remove-SK"]',
        label: 'Remove the filter SK',
        does: "The list starts filtered to the market's countries. This takes the country off, to see the campaign's creators from elsewhere.",
        next: 'The list shows more creators; the count beside "Pre-filtered to this market" changes.',
      },
      {
        sel: '[data-test^="picker-card-"][aria-label="Mira Novak"]',
        label: /Mira Novak/,
        name: "Mira Novak's card",
        does: 'Ticks the creator, or takes the tick off. Each card says where the creator is, their languages, their status on the campaign and whether they applied or were invited. A creator already in the wave says so and cannot be ticked.',
        next: 'The foot counts the ticked creators and names them.',
      },
      {
        sel: '[data-test="creator-picker-persona"]',
        label: /Assign persona/,
        name: 'Assign persona',
        does: 'The persona for all the ticked creators, or "Choose per creator later".',
        next: "A list of the market's personas opens.",
        opens: { sel: '.strategy-menu .v-list', what: 'the list of personas' },
      },
      {
        sel: '[data-test="creator-picker-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nobody is added.',
        next: 'The creators step, as before.',
      },
      {
        sel: '[data-test="creator-picker-submit"]',
        label: 'Add 1 creator',
        does: 'Adds the ticked creators to the market, each with a slot code (SK-C1, SK-C2, …) and the persona chosen. The line above says how many the market has, of the most it may have.',
        next: 'The box closes; the cards appear in the creators step (05-03).',
      },
    ],
    also: [
      {
        sel: '[data-test^="picker-card-"][aria-label="Lena Varga"]',
        name: "Lena Varga's card",
        does: "The same as Mira Novak's card; not ticked.",
      },
      {
        sel: '[data-test^="picker-card-"][aria-label="Nina Holub"]',
        name: "Nina Holub's card",
        does: 'The same as Mira Novak\'s card; not ticked. Its tag reads "Applied" where the others read "Invited": she applied to the campaign herself.',
      },
    ],
    notShown: [
      'No applicant and no invitee: "No applicants or invitees yet" and "Open the campaign".',
      'Nothing matches the search or the filter: "No creators match".',
      'A creator not on the campaign any more: "Invite again from the campaign first".',
      'Replace (from a card, 05-03): the box is titled "Replace …", one creator can be ticked, and it asks what happens to the scripts (carried over or archived).',
    ],
    read: [
      'apps/main/src/modules/strategy/components/CreatorPickerDialog.vue',
      'strategy/components/WaveCreatorCard.vue (picker)',
      'core/i18n/locales/en/app.json (app.strategy.creators.picker)',
    ],
  },

  '05-05': {
    title: "A creator's history of client decisions",
    seed: 'handoff',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test^="creator-history-"]',
    prepare: async (page, ids) => {
      await press(page, `[data-test="creator-history-${ids.slot}"]`)
      await settle(page, '[data-test="creator-history-dialog"] [data-test="creator-history-list"]')
    },
    shot: 'screen',
    scope: '[data-test="creator-history-dialog"]',
    who: WHO_STRATEGY,
    what: "Every answer the client gave on one creator, newest first: who decided, when, and what they wrote. An answer the agency recorded on the client's behalf is marked so, with the reason.",
    how: 'Creators (05-03) → "History (1)" on the creator\'s card.',
    state: 'Vera Client has approved Mira Novak in the portal (stage 06).',
    usual: 'Read it; Close.',
    controls: [
      {
        sel: '[data-test="creator-history-close"]',
        label: 'Close',
        does: 'Closes the box.',
        next: 'The creators step, as before.',
      },
    ],
    notShown: [
      'Several answers: a client who first suggested another creator and then approved shows both, the newest first.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/CreatorHistoryDialog.vue',
      'strategy/components/WaveCreatorCard.vue (decision_count)',
      'core/i18n/locales/en/app.json (app.strategy.creators.decision)',
    ],
  },

  '05-07': {
    title: 'A script line, opened',
    seed: 'scripts',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="script-editor"] [data-number="2"] [data-test^="script-line-toggle-"]',
    prepare: async (page) => {
      await press(page, '[data-number="2"] [data-test^="script-line-toggle-"]')
      await settle(page, '[data-number="2"] [data-test^="script-line-broll-"]')
    },
    parts: [
      {
        from: '[data-test^="script-line-"][data-number="2"]',
        to: '[data-test^="script-line-"][data-number="2"]',
        title: 'Line 2, opened',
      },
    ],
    scope: '[data-test^="script-line-"][data-number="2"]',
    who: WHO_STRATEGY,
    what: "A line of the script is one take to the camera: what the creator says, in English and in the market's language, what the viewer sees, the B-roll shots filmed for it, and pictures for the creator. In the creator's brief each line, and each of its B-roll shots, gets an upload place (07-08).",
    how: 'The script editor (05-06) → the arrow at the right of a line.',
    state:
      'Line 2 of Mira Novak\'s Script 1 is opened: "One cup has 14 grams of protein, from oats and peas.", with its Slovak beside it. It has no visual, no B-roll shot and no picture yet.',
    usual:
      'Write the line in English, then in Slovak; say what the viewer sees and how it is filmed; add the B-roll shots to film on the side; tick the call to action on the line that asks to buy.',
    controls: [
      {
        sel: '[data-number="2"] [data-test^="script-line-grip-"]',
        label: 'Move Line 2',
        does: 'The handle: drag the line up or down. The numbers follow the new order.',
        next: 'The lines are saved in their new order.',
      },
      {
        sel: '[data-number="2"] [data-test="cv-badge"]',
        label: /^Comments on Line 2/,
        name: 'Comments on Line 2',
        does: 'The comment icon of this line, with the number of open comments on it.',
        next: "The comments open at this line's group.",
      },
      {
        sel: '[data-number="2"] [data-test^="script-line-toggle-"]',
        label: 'Collapse line',
        does: 'Folds the line to one row again: its first words, its visual and how many shots and pictures it has.',
        next: 'The line folds (as on 05-06).',
      },
      {
        sel: '[data-number="2"] [data-test^="script-line-menu-"]',
        label: 'Options for line 2',
        does: 'Duplicate the line, move it up or down, or delete it.',
        next: 'A menu opens; Delete asks first ("Delete line 2?", with its shots and pictures).',
        opens: { sel: '[data-test^="script-line-duplicate-"]', what: "the line's menu" },
      },
      {
        sel: '[data-number="2"] textarea[aria-label="Spoken text (EN)"]',
        label: 'Spoken text (EN)',
        does: 'What the creator says on this line, in English.',
        next: 'Saves by itself; the estimate of the length above changes with it.',
      },
      {
        sel: '[data-number="2"] textarea[aria-label="Spoken text (SK)"]',
        label: 'Spoken text (SK)',
        does: 'The same line in Slovak, the language Mira films in.',
        next: 'Saves by itself.',
      },
      {
        sel: '[data-number="2"] [data-test^="script-line-shot-"]:not([data-test*="menu"])',
        label: /Shot type/,
        name: 'Shot type',
        does: 'How the line is filmed (for example a close-up or the creator talking to the camera).',
        next: 'A list of shot types opens.',
        opens: { sel: '[data-test^="script-line-shot-menu-"]', what: 'the list of shot types' },
      },
      {
        sel: '[data-number="2"] textarea[aria-label="Visual"]',
        label: 'Visual',
        does: 'What the viewer sees on this line. Optional.',
        next: 'Saves by itself.',
      },
      {
        sel: '[data-number="2"] [data-test^="script-line-add-shot-"]',
        label: 'Add shot',
        does: 'Adds a B-roll shot to film for this line: a code (2_1, 2_2, … on line 2), its shot type and what the viewer sees, in English. Each shot becomes one more upload place in the brief.',
        next: 'A shot row appears, ready to describe.',
      },
      {
        sel: '[data-number="2"] label:has([data-test^="script-line-cta-"])',
        label: /call to action/,
        name: 'This line is a call to action',
        does: 'Marks the line that asks the viewer to buy or act.',
        next: 'The line shows "CTA" beside its name.',
      },
      {
        sel: '[data-number="2"] [data-test$="-image-drop"]',
        label: /^Drop images here or browse/,
        name: 'Reference images',
        does: 'Pictures for the creator: drop them here, or press to choose them (JPG, PNG, WebP or GIF, up to 10).',
        next: 'The pictures appear as tiles; the creator sees them in the brief.',
      },
    ],
    also: [
      {
        sel: '[data-test="strategy-back"], [data-test="strategy-preview-btn"], [data-test="strategy-share-btn"]',
        name: 'The title row: Back to wave, Preview as client, Share with client',
        does: 'As on 05-06.',
      },
    ],
    notShown: [
      'A B-roll shot: its code, its shot type, its description, Move up and down, and Delete shot.',
      'Pictures: each a tile to open large or to remove; at ten, "Drop images" is gone.',
      'Too long: the count turns red beside the box, and the text is not saved until it is shorter.',
      'Deleted by someone else while open: "This line was deleted by someone else", and the text stays to copy.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ScriptLineCard.vue',
      'strategy/components/ScriptTextColumns.vue',
      'strategy/components/ScriptImageField.vue',
      'core/i18n/locales/en/app.json (app.strategy.scripts.lines, .shot, .images)',
      'apps/api/app/Modules/Strategy/Services/ScriptLineService.php',
      'apps/api/app/Modules/Handoff/Support/FootageSlots.php (B-roll shots are upload places)',
    ],
  },

  '05-08': {
    title: "A market's script languages",
    seed: 'scripts',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="script-languages-open"]',
    prepare: async (page) => {
      await press(page, '[data-test="script-languages-open"]')
      await settle(
        page,
        '[data-test="script-languages-dialog"] [data-test="script-languages-list"]',
      )
    },
    shot: 'screen',
    scope: '[data-test="script-languages-dialog"]',
    keepOpen: true,
    who: WHO_STRATEGY,
    what: 'The languages the scripts of one market are written in. English is always there; a market adds up to three more. Each script then has a box for every language, side by side if wished.',
    how: 'The script editor (05-06) → Languages, beside "Script languages: English + Slovak".',
    state:
      'Slovakia writes its scripts in English and Slovak; Mira Novak\'s Script 1 has nine Slovak texts ("Texts: 9"). The list is as saved: nothing is changed yet, so Save is shut.',
    usual:
      'Add the language the creators speak; Save. Removing a language hides its texts; it does not delete them.',
    controls: [
      {
        sel: '[data-test="script-languages-remove-sk"]',
        label: 'Remove',
        name: 'Remove (Slovak)',
        does: 'Takes Slovak off the list (until Save). Its texts are hidden, not deleted: a line below says how many.',
        next: 'Slovak leaves the list; Save can be pressed.',
      },
      {
        sel: '[data-test="script-languages-add"]',
        label: /Add a language/,
        name: 'Add a language',
        does: 'Picks one more language for this market.',
        next: 'A list of languages opens; the chosen one joins the list above.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the list of languages' },
      },
      {
        sel: '[data-test="script-languages-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing changes.',
        next: 'The editor, as before.',
      },
      {
        sel: '[data-test="script-languages-save"]',
        label: 'Save',
        does: 'Saves the list. Shut until something changed. What the editor holds is saved first.',
        next: 'Every script of the market shows a box for each language.',
      },
    ],
    notShown: [
      'Full: with three languages besides English, the list says "This market has 3 languages besides English. Remove one to add another." and has no Add.',
      'Removing a language with texts: "These languages will be hidden (texts: n). The text is kept and comes back if you add them again."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ScriptLanguagesDialog.vue',
      'strategy/components/ScriptsStep.vue (the languages bar)',
      'strategy/scriptsLogic.ts (SCRIPT_LANGUAGE_OPTIONS)',
      'core/i18n/locales/en/app.json (app.strategy.scripts.lang)',
    ],
  },

  '05-09': {
    title: 'Archived scripts',
    seed: 'scripts',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="scripts-archived-open"]',
    prepare: async (page) => {
      await press(page, '[data-test="scripts-archived-open"]')
      await settle(page, '[data-test="archived-scripts-dialog"] [data-test^="archived-restore-"]')
    },
    shot: 'screen',
    scope: '[data-test="archived-scripts-dialog"]',
    keepOpen: true,
    who: WHO_STRATEGY,
    what: 'A script put away with Archive script (05-06) is kept here with its hooks, lines and pictures, until it is restored or deleted for good.',
    how: 'The script editor (05-06) → "Archived scripts (1)" at the foot of the list on the left.',
    state:
      'Ada started a first script for Lena Varga (its three hooks, one of them written, and one line, in English) and archived it: "Lena Varga · Script 1", "Hooks: 3 · Lines: 1 · Images: 0", archived today. Lena has no live script, so it can be restored.',
    usual: 'Restore a script that is wanted again; delete for good one that is not.',
    controls: [
      {
        sel: '[data-test^="archived-restore-"]',
        label: 'Restore',
        does: 'Puts the script back in the list, at once, with no box to confirm. A creator with three scripts already cannot get one back.',
        next: "The script is back in the list, under the creator's name.",
      },
      {
        sel: '[data-test^="archived-delete-"]',
        label: /Delete for good/,
        does: 'Deletes the script, its hooks, its lines and its pictures. A box asks first; this cannot be undone.',
        next: 'The box "Delete this script for good?" opens.',
        who: 'An admin or a manager only.',
        opens: {
          sel: '[data-test="archived-delete-dialog"] .v-card',
          close: '[data-test="archived-delete-dialog"] [data-test="confirm-cancel"]',
          what: 'the confirm box',
          destructive: true,
        },
      },
      {
        sel: '[data-test="archived-close"]',
        label: 'Close',
        does: 'Closes the box.',
        next: 'The editor, as before.',
      },
    ],
    notShown: [
      'A creator no longer in the market: "This creator is not in this market. The script comes back when they are added again." and no Restore.',
      'A creator with three scripts: Restore is shut, with "Lena Varga already has 3 scripts. Archive one first to restore this one."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ArchivedScriptsDialog.vue',
      'strategy/components/StrategyConfirmDialog.vue',
      'strategy/components/ScriptsRail.vue (archivedCount)',
      'strategy/components/ScriptsStep.vue (can-purge)',
      'core/i18n/locales/en/app.json (app.strategy.scripts.archived)',
      'apps/api/app/Modules/Strategy/Services/ScriptService.php (archive, restore, deleteArchived)',
    ],
  },

  '05-10': {
    title: 'Sending a new version of a script',
    seed: 'handoff',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="script-send"]',
    prepare: async (page) => {
      await press(page, '[data-test="script-send"]')
      await settle(page, '[data-test="script-send-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="script-send-dialog"]',
    who: WHO_STRATEGY,
    what: 'Every send freezes the script as it is, as a numbered version, for the client to approve. After the first, the button reads "Send new version": the client then answers the new version.',
    how: 'The script editor (05-06) → "Send new version" in the bar.',
    state:
      "Version 1 of Mira's Script 1 was sent and approved by Vera Client (stage 06). The box would send version 2; nothing is sent. Nina Holub, accepted in 05-02, is in the list on the left with no script yet.",
    usual:
      'Change what the client asked for; press Send new version; confirm with "Send version 2".',
    controls: [
      {
        sel: '[data-test="script-send-dialog"] [data-test="confirm-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent.',
        next: 'The editor, as before.',
      },
      {
        sel: '[data-test="script-send-dialog"] [data-test="confirm-ok"]',
        label: 'Send version 2',
        does: 'Freezes the script as version 2 and sends it to the client. Nothing is locked: the script can still be changed.',
        next: 'The bar reads "Client review"; Oatvane\'s people see version 2 in the portal.',
      },
    ],
    notShown: [
      'Edited since: once the script changes after a send, the title row says "Edited since v1" (or, after an approval, that the approved script was changed).',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ScriptEditor.vue (send)',
      'strategy/components/ScriptStatusBar.vue',
      'strategy/scriptReviewLogic.ts (sendKind, nextVersion)',
      'strategy/components/StrategyConfirmDialog.vue',
      'core/i18n/locales/en/app.json (app.strategy.scripts.review)',
    ],
  },

  '05-11': {
    title: "A script's sent versions",
    seed: 'handoff',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="script-versions-open"]',
    prepare: async (page) => {
      await press(page, '[data-test="script-versions-open"]')
      await settle(page, '[data-test="script-versions-dialog"] [data-test="script-versions-list"]')
    },
    shot: 'screen',
    scope: '[data-test="script-versions-dialog"]',
    who: WHO_STRATEGY,
    what: "Every version sent to the client, newest first, frozen as it was sent: who sent it, when, and the client's newest answer on it with what they wrote.",
    how: 'The script editor (05-06) → "Sent versions (1)" in the bar.',
    state:
      "Version 1 of Mira's Script 1 was sent by Ada and approved by Vera Client (stage 06). Nina Holub, accepted in 05-02, is in the list on the left with no script yet.",
    usual: 'Open a version to read it exactly as it was sent, beside what has changed since.',
    controls: [
      {
        sel: '[data-test="script-version-open-1"]',
        label: 'Open',
        does: 'Shows version 1 read-only: "Version 1 is frozen. This is exactly what was sent, and it cannot be edited.", with what changed in the live script since.',
        next: 'The version opens in the same box, with "Back to versions".',
      },
      {
        sel: '[data-test="script-versions-close"]',
        label: 'Close',
        does: 'Closes the box.',
        next: 'The editor, as before.',
      },
    ],
    notShown: ['Nothing sent yet: "Nothing has been sent to the client yet." (as on 05-06).'],
    read: [
      'apps/main/src/modules/strategy/components/ScriptVersionsDialog.vue',
      'strategy/components/ScriptVersionView.vue',
      'strategy/components/ScriptDecisionBadge.vue',
      'core/i18n/locales/en/app.json (app.strategy.scripts.review.versions)',
    ],
  },

  '05-12': {
    title: 'Leaving with changes not saved',
    seed: 'scripts',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="script-setting"]',
    prepare: async (page) => {
      // The picture's page only: the editor's saving is made to fail (the server is not reached), so that what is typed cannot be
      // saved; then a step of the stepper is pressed. Nothing reaches the example.
      await page.route('**/api/v1/**', (route) =>
        route.request().method() === 'GET' ? route.continue() : route.abort('failed'),
      )
      // Focused and typed where it is, without scrolling (a box opened from a scrolled page is drawn shifted).
      await page
        .locator('[data-test="script-setting"] textarea')
        .first()
        .evaluate((e) => {
          e.focus()
          e.setSelectionRange(e.value.length, e.value.length)
        })
      await page.keyboard.type(', by the window')
      await page.waitForTimeout(2500)
      await page.evaluate(() => window.scrollTo(0, 0))
      await press(page, '[data-test="strategy-step-creators"]')
      await settle(page, '[data-test="scripts-leave-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="scripts-leave-dialog"]',
    who: WHO_STRATEGY,
    what: 'The editor saves by itself. If a change could not be saved (the connection dropped, say) and you leave the page, this box stops you first, so nothing is lost without asking.',
    how: 'The script editor (05-06): type, lose the connection, then leave the page (another step, the menu, Back).',
    state:
      'Ada typed ", by the window" in the setting of Mira\'s script while the connection was down, then pressed the step Creators. (For the picture, the saving was blocked in this page only.)',
    usual:
      'Stay, or Try saving again once the connection is back. Leave only if the change does not matter.',
    controls: [
      {
        sel: '[data-test="scripts-leave-discard"]',
        label: 'Leave and lose changes',
        does: 'Leaves the page; what could not be saved is lost.',
        next: 'The page you were going to opens; the script keeps what was saved before.',
      },
      {
        sel: '[data-test="scripts-leave-retry"]',
        label: 'Try saving again',
        does: 'Tries to save what is waiting once more.',
        next: 'If it saves, the page you were going to opens; if not, the box stays.',
      },
      {
        sel: '[data-test="scripts-leave-stay"]',
        label: 'Stay',
        does: 'Closes the box and stays in the editor, with the change still waiting. A click outside the box does not close it.',
        next: 'The editor, as before; the part that could not be saved reads "Could not save", with Retry.',
      },
    ],
    notShown: [
      'Closing the browser tab or reloading with a change not yet saved: the browser asks first, in its own words, instead of this box.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ScriptsLeaveDialog.vue',
      'strategy/components/ScriptsStep.vue (the leave guard)',
      'core/i18n/locales/en/app.json (app.strategy.scripts.leave)',
    ],
  },
}

export const README_05 = {
  before: [
    'The strategy of "Oatvane Spring" is written and shared with Oatvane (stages 03 and 04): three personas in Slovakia, the matrix and two concepts.',
    'The wave has its campaign (stage 02): Mira Novak is invited and Lena Varga has accepted. A creator comes into the wave from the campaign only, as an applicant or an invitee.',
    'Strategy & Scripts is turned on for the agency.',
  ],
  next: [
    'Nobody outside the agency sees the creators or the scripts until they are shared: the share sheet (04-01) has Creators and Scripts for each market.',
    'Next, stage 06: the client approves the creators and the scripts in the portal (or the agency records the answer); then stage 07: the brief goes to the chosen creators, and the others are told they were not selected.',
  ],
}
