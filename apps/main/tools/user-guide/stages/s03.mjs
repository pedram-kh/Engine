// Stage 03 of the picture user guide: its screens (BUILT) and its README's words. Format: see ../screens.mjs and PLAN.md §4.
// Every picture is Ada's (an admin of Catalyst). The example is at the seeder's step "strategy": the wave "Oatvane Spring" has three
// USPs under its audience title, three personas in Slovakia (SK3 with a hand-written angle that differs from its matrix line), the nine
// cells of the matrix, two concepts (the first with a picture and a link), and the matrix's internal notes by Ada, Max and Sam. A second
// wave, "Oatvane Summer", has the markets Slovakia and Czechia, with personas in Slovakia only (03-07).
// Nothing here creates, saves or removes anything: every window is left open, unsaved, when the picture's page is closed, and the
// confirm boxes (03-03, 03-10, 03-15) are never confirmed.
import { ADA } from './people.mjs'

/** The strategy pages of the example's wave. */
const base = (ids) => `/brands/${ids.brand}/waves/${ids.wave}/strategy`

/** Presses a control where it is, as a click would, without scrolling (a dialog opened from a scrolled page is drawn shifted). */
async function press(page, sel) {
  await page
    .locator(sel)
    .first()
    .evaluate((e) => e.click())
}
/** Waits for the box to show, then moves the mouse away, so no hover or tooltip is in the picture. */
async function settle(page, sel) {
  await page.locator(sel).first().waitFor({ state: 'visible', timeout: 10_000 })
  await page.mouse.move(0, 0)
  await page.waitForTimeout(600)
}

/** The matrix cell of "Warm in ninety seconds" for SK2 (its editor opens clear of the page's headings). */
const SK2_WARM = '[data-test="matrix-cell"][aria-label="Warm in ninety seconds, SK2: Support"]'

/** The second concept's card (its controls are the same as the first one's). */
const CARD_2 = '[data-test^="concept-card-"]:has-text("The machine in the corridor")'

const WHO_STRATEGY =
  "The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy."

/** The top of every strategy page (as on 05-06): back, the preview, the share sheet and the steps. */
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
    does: "Opens the sheet that says which parts of the wave Oatvane's people can see in the portal. Until something is shared there, the client sees nothing of this page.",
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
    does: 'The six steps of the strategy, each with how far it is: USPs, Personas, Messaging matrix, Concepts, then Creators and Scripts (stage 05). Pressing a step opens it. A step marked complete shows a tick.',
    next: 'That step opens on this page.',
  },
]

/** The market tab of the per-market steps (Personas, Matrix, Concepts). */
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

/** The client's strip of the USPs, Personas and Matrix steps: stage 04 explains it. */
const CLIENT_ALSO = [
  {
    sel: '[data-test="section-record"]',
    name: "Record on the client's behalf",
    does: "Writes down the client's answer to this section when it came by phone or in a meeting (04-12). An admin or a manager only.",
    opens: {
      sel: '[data-test="section-behalf-dialog"] .v-card',
      what: 'the box "Record on the client\'s behalf" (04-12)',
      elsewhere: true,
    },
  },
  {
    sel: '[data-test="section-client-strip"] [data-test="standing-history-toggle"], [data-test="section-client-strip"] [data-test="cv-comments-toggle"]',
    name: 'Show history and Comments',
    does: "The client's earlier answers to this section, and the comments the client and the agency write on it. Both stay empty until the section is shared with the client (stage 04).",
  },
]

/** The notes panel beside the USPs, Personas and Concepts (the matrix has the sheet instead: 03-14). */
const NOTES_PANEL = [
  {
    sel: '[data-test="notes-panel"]',
    own: true,
    label: 'Notes',
    does: "Internal notes on this step, for the agency's team; the client never sees them. Type in the box and press Add note.",
    next: 'The note is listed with your name and the time. Notes work as on 03-14.',
  },
  {
    sel: '[data-test="notes-expand"]',
    label: 'Expand notes',
    does: 'Opens the notes of this step in a large panel, for a long thread.',
    next: 'The panel opens at the side; Escape, or the same button in the panel, closes it.',
    opens: { sel: '[data-test="notes-sheet"]', what: 'the notes panel' },
  },
]

const AI = (what) => ({
  sel: '[data-test="ai-ask"]',
  label: 'AI draft',
  does: `Asks the AI for ${what}. Nobody sees a draft until someone of the team accepts it; it then becomes an ordinary item of the step.`,
  next: 'A box says what is sent to the AI service and asks to confirm (stage 10).',
  opens: {
    sel: '[data-test="ai-ask-dialog"] .v-card',
    close: '[data-test="ai-ask-cancel"]',
    what: 'the AI box',
  },
})

export const BUILT_03 = {
  '03-01': {
    title: 'The USPs',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    who: WHO_STRATEGY,
    what: "Step 1 of the strategy: the wave's unique selling points, four to six of them, shared by all its markets. Each card says what the product promises, the creative angle, and the line the copywriters start from. The personas, the matrix and the concepts are built on them.",
    how: 'Brand → the wave → Strategy & Scripts. The page opens at the first step not done; step 1 is "USPs".',
    state:
      'Oatvane Spring has three USPs: "Warm in ninety seconds", "Full until lunch" and "Nothing to hide in it", under the audience title "People who leave home before half past seven". Three is under the four recommended, so the page says so. Nobody has written a note on this step yet.',
    usual:
      'Write the audience title; add the USPs one by one with Add USP (03-02), or take the ones the client wrote in the questionnaire with Import from questionnaire; put them in order by dragging; then Mark as complete (03-15) and go on to Personas (03-05).',
    controls: [
      ...HEAD,
      {
        sel: '[data-test="completion-mark"]',
        label: 'Mark as complete',
        does: 'Says the step is done. With fewer than four USPs a box asks first (03-15). It locks nothing: the USPs can still be changed, and the step can be reopened.',
        next: 'The bar reads "Complete" with your name and the date, and the step shows a tick.',
        opens: {
          sel: '[data-test="completion-dialog"] .v-card',
          what: 'the box "Mark USPs as complete?" (03-15)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="audience-edit"]',
        label: 'Edit audience title',
        does: 'Changes the audience title: the people the USPs speak to, in a few words.',
        next: 'A small box opens (03-04).',
        opens: {
          sel: '[data-test="audience-dialog"] .v-card',
          what: 'the box "Audience title" (03-04)',
          elsewhere: true,
        },
      },
      AI("drafts of new USPs, from the brand and the client's answers"),
      {
        sel: '[data-test="usps-import"]',
        label: 'Import from questionnaire',
        does: 'Adds the USPs the client wrote in the questionnaire (stage 01) as cards, at once, up to six in all. One already in the wave, or one too long, is left out.',
        next: 'The new cards appear, and a line under the buttons says how many were added and why any were not.',
        who: 'An admin or a manager, and only once the client has answered the USP question.',
      },
      {
        sel: '[data-test="usp-add"]',
        label: 'Add USP',
        does: 'Starts a new USP. At six, the button is shut: "A wave has at most 6 USPs."',
        next: 'The box "Add USP" opens (03-02).',
        opens: {
          sel: '[data-test="usp-dialog"] .v-card',
          what: 'the box "Add USP" (03-02)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="usp-card"] [data-test="usp-grip"]',
        label: /^$/,
        name: 'Drag handle',
        does: 'Drag a card by its dots to put the USPs in another order. The numbers 01, 02, 03 follow the new order.',
        next: 'The new order is saved for everyone.',
      },
      {
        sel: '[data-test="usp-menu-btn"]',
        label: 'Actions for Warm in ninety seconds',
        does: 'Edit the USP (in the same box as Add USP), move it earlier or later, or delete it (03-03).',
        next: 'A menu opens.',
        who: 'Deleting a USP that personas or cells use: an admin or a manager only.',
        opens: { sel: '[data-test="usp-menu-edit"]', what: "the USP's menu" },
      },
      ...NOTES_PANEL,
    ],
    also: [
      ...CLIENT_ALSO,
      {
        sel: '[aria-label="Actions for Full until lunch"], [aria-label="Actions for Nothing to hide in it"]',
        name: 'The menus of the other cards',
        does: 'The same menu for each USP.',
        opens: { sel: '[data-test="usp-menu-edit"]', what: "the USP's menu" },
      },
    ],
    notShown: [
      'No USP yet: "No USPs yet" and "Add the selling points this wave is built on.", with an Add USP button in the middle.',
      'No audience title: the line reads "Add an audience title".',
      'Six USPs: the counter reads "6 of 6 USPs · maximum reached" and Add USP is shut.',
      'A staff member: no Import from questionnaire, and Delete is shut on a USP that personas use: "Only an admin or manager can delete a USP that personas use."',
      'Marked complete: the bar reads "Complete" and "Marked complete by Ada Admin" with the date, and Reopen takes the place of Mark as complete.',
      'Someone else changed the order meanwhile: "The USPs changed since this page loaded. The list was reloaded; try again."',
    ],
    read: [
      'apps/main/src/modules/strategy/pages/StrategyPage.vue',
      'strategy/components/UspsStep.vue',
      'strategy/components/UspCard.vue',
      'strategy/components/StepCompletionBar.vue',
      'strategy/components/SectionClientStrip.vue',
      'strategy/components/NotesPanel.vue',
      'strategy/components/AiAskButton.vue',
      'core/i18n/locales/en/app.json (app.strategy.usp, app.strategy.completion, app.questionnaire.usps)',
      'apps/api/app/Modules/Strategy/Policies/WaveStrategyPolicy.php',
    ],
  },

  '03-02': {
    title: 'A new USP',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await press(page, '[data-test="usp-add"]')
      await settle(page, '[data-test="usp-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="usp-dialog"]',
    who: WHO_STRATEGY,
    what: 'The box for one USP: its title, what it means, the creative angle, and the line the copy starts from.',
    how: 'USPs (03-01) → Add USP. The same box, titled "Edit USP", opens from Edit in a card\'s menu.',
    state: 'The box as it opens: nothing typed yet.',
    usual:
      'The title first, then the explainer; the creative angle and the copy seed when the idea is clear; then Save.',
    controls: [
      {
        sel: '[data-test="usp-field-title"]',
        label: 'Title',
        does: 'The USP in a few words, at most 40 characters. The only field that must be filled.',
        next: "It becomes the card's title, and the name of the USP in the matrix and on the concepts.",
      },
      {
        sel: '[data-test="usp-field-explainer"]',
        label: /^Explainer/,
        name: 'Explainer',
        does: 'What the USP means, at most 400 characters.',
        next: 'Shown on the card under "Explainer".',
      },
      {
        sel: '[data-test="usp-field-angle"]',
        label: 'Creative angle',
        does: 'The idea a video could be built on, at most 300 characters.',
        next: 'Shown on the card under "Creative angle".',
      },
      {
        sel: '[data-test="usp-field-seed"]',
        label: /^Copy seed/,
        name: 'Copy seed directions',
        does: 'The line the copywriters start from, at most 300 characters.',
        next: 'Shown on the card under "Copy seed directions".',
      },
      {
        sel: '[data-test="usp-dialog-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is saved.',
        next: 'The USPs are as before.',
      },
      {
        sel: '[data-test="usp-dialog-save"]',
        label: 'Save',
        does: 'Saves the USP. A click outside the box does not close it, so nothing typed is lost by mistake.',
        next: 'The box closes and the new card is last in the row. Its colour is set by itself ("The colour is set automatically.").',
      },
    ],
    notShown: [
      'Mistakes, under the field: "Enter a title." and "Use at most 40 characters." (and the same for the other limits).',
      'The wave already has six: "The wave already has the maximum number of USPs."',
      'Edit, when someone else deleted the USP meanwhile: "This was removed by someone else. Close and reload." and the button reads Close.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/UspDialog.vue',
      'apps/api/app/Modules/Strategy/StrategyLimits.php',
      'core/i18n/locales/en/app.json (app.strategy.usp)',
    ],
  },

  '03-03': {
    title: 'Deleting a USP',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await press(page, '[data-test="usp-menu-btn"]')
      await page
        .locator('[data-test="usp-menu-delete"]')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await press(page, '[data-test="usp-menu-delete"]')
      await settle(page, '[data-test="usp-delete-dialog"] [data-test="usp-delete-affected"]')
    },
    shot: 'screen',
    scope: '[data-test="usp-delete-dialog"]',
    who: 'An admin or a manager, when personas, cells or concepts use the USP (as here). A staff member may delete only a USP nothing uses; on one in use the box says why and has only Close.',
    what: 'Before a USP is deleted, the box lists everything that goes with it: the matrix cells and angles built on it, and the concepts that carry it.',
    how: 'USPs (03-01) → the menu of a card (…) → Delete.',
    state:
      'Ada deletes "Warm in ninety seconds": five places use it. Three cells (SK1 Priority, SK2 Support, SK3 Priority), SK3\'s hand-written angle, and the concept "The kettle race". The box is shown and not confirmed: nothing is deleted.',
    usual:
      'Read the list; Cancel if something on it is still wanted; otherwise press the red button.',
    controls: [
      {
        sel: '[data-test="confirm-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is deleted.',
        next: 'The USPs are as before.',
      },
      {
        sel: '[data-test="confirm-ok"]',
        label: 'Delete and clear 5 items',
        does: 'Deletes the USP and clears the five places listed: the cells are emptied, the angles removed, and the concept loses the USP\'s chip. An approved concept that carried it goes back to "Awaiting client". There is no undo.',
        next: 'The box closes and the card is gone. Nobody is told.',
      },
    ],
    notShown: [
      'A USP nothing uses: "No persona uses this USP." and the button reads Delete.',
      'Only angles use it: the button reads "Delete and remove n angles".',
      'Someone changed the matrix while the box was open: "The list changed while this was open. Check it and confirm again."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/UspDeleteDialog.vue',
      'strategy/components/StrategyConfirmDialog.vue',
      'core/i18n/locales/en/app.json (app.strategy.usp.delete)',
    ],
  },

  '03-04': {
    title: 'The audience title',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await press(page, '[data-test="audience-edit"]')
      await settle(page, '[data-test="audience-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="audience-dialog"]',
    who: WHO_STRATEGY,
    what: 'The audience title stands above the USP cards: the people the selling points speak to, in a few words.',
    how: 'USPs (03-01) → the pencil beside "Audience title".',
    state:
      'The box shows the title already written: "People who leave home before half past seven".',
    usual: 'Change the words and press Save (or Enter). An empty field removes the title.',
    controls: [
      {
        sel: '[data-test="audience-field"]',
        label: /Audience title/,
        name: 'Audience title',
        does: 'The title, at most 80 characters. Empty removes it.',
        next: 'Enter saves, as Save does.',
      },
      {
        sel: '[data-test="audience-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is saved.',
        next: 'The title is as before.',
      },
      {
        sel: '[data-test="audience-save"]',
        label: 'Save',
        does: 'Saves the title.',
        next: 'The box closes and the new title stands above the cards.',
      },
    ],
    notShown: ['Too long: "Use at most 80 characters." and Save is shut.'],
    read: [
      'apps/main/src/modules/strategy/components/AudienceTitleDialog.vue',
      'core/i18n/locales/en/app.json (app.strategy.audience)',
    ],
  },

  '03-05': {
    title: 'The personas',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/personas`,
    ready: '[data-test="personas-grid"] [data-test="persona-card"]',
    who: WHO_STRATEGY,
    what: 'Step 2: the people the wave speaks to in one market, two to eight of them. Each card says who the persona is, the job the product does for them, and the creative angles that unlock them: one line for each USP that matters to them.',
    how: 'Strategy & Scripts → step "Personas", then the market\'s tab.',
    state:
      'Slovakia has three personas: SK1 "The parent out of the door" (Katka), SK2 "The early shift worker" (Milo) and SK3 "The desk starter" (Sona). Most angles are synced from the messaging matrix. SK3\'s angle on "Warm in ninety seconds" was written by hand before the matrix was filled, and the matrix now says something else, so the card says "Differs from the matrix line."',
    usual:
      'Add the personas (03-06), or copy them from another market of the wave (03-07); fill the matrix (03-08), which writes most of their angles; add a hand-written angle only where the matrix has none.',
    parts: [
      {
        from: 'top',
        to: '[data-test="persona-card"]',
        title: 'The top of the page and the first two personas',
      },
      {
        from: '[data-test="persona-card"]:has-text("The desk starter")',
        to: 'bottom',
        title: 'The third persona, with a hand-written angle',
      },
    ],
    controls: [
      ...HEAD,
      {
        sel: '[data-test="completion-mark"]',
        label: 'Mark as complete',
        does: 'Says the step is done for this market. With two personas or more it is marked at once, with no box; with fewer, a box asks first (as on 03-15). It locks nothing.',
        next: 'The bar reads "Complete" with your name and the date.',
      },
      ...MARKET(
        'The market whose personas are shown. The number beside the name is how many personas it has; a dot means fewer than two.',
      ),
      {
        sel: '[data-test="persona-copy"]',
        label: 'Copy from…',
        does: "Copies personas from another market of the same wave. Shut here: Slovakia is the wave's only market.",
        next: 'The copy box opens (03-07).',
        opens: {
          sel: '[data-test="copy-dialog"] .v-card',
          what: 'the copy box (03-07)',
          shut: "the wave's only market is Slovakia",
        },
      },
      {
        sel: '[data-test="persona-add"]',
        label: 'Add persona',
        does: 'Starts a new persona in this market. At eight, the button is shut.',
        next: 'The box "Add persona" opens (03-06).',
        opens: {
          sel: '[data-test="persona-dialog"] .v-card',
          what: 'the box "Add persona" (03-06)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="persona-menu-btn"]',
        label: 'Actions for Katka',
        does: 'Edit the persona (in the same box as Add persona) or delete it. Delete first lists what goes with it: its angles and its matrix cells. A persona that a concept is built on cannot be deleted: the box lists the concepts and links to them.',
        next: 'A menu opens.',
        opens: { sel: '[data-test="persona-menu-edit"]', what: "the persona's menu" },
      },
      {
        sel: '[data-test="angle-matrix-link"]',
        label: 'Change it in the Messaging matrix',
        does: 'A synced angle is the message line of a Priority or Support cell of the matrix; it is changed there, not here.',
        next: 'The matrix opens (03-08).',
      },
      {
        sel: '[data-test="angle-link-btn"]',
        label: 'Add angle from USPs',
        does: 'Writes an angle by hand for a USP that has none for this persona yet. Pick the USP from the list ("Linked" marks the ones that have one), write the line, at most 140 characters, and press Add.',
        next: 'The angle is listed as "Manually added".',
        opens: { sel: '[data-test="angle-usp-list"]', what: 'the list of USPs' },
      },
      {
        sel: '[data-test="angle-menu-btn"]',
        label: 'Actions for the Warm in ninety seconds angle',
        does: 'Only a hand-written angle has this menu: edit its words in place, or remove it (a box asks first: "Remove this angle?").',
        next: 'A menu opens.',
        opens: { sel: '[data-test="angle-menu-edit"]', what: "the angle's menu" },
      },
      {
        sel: '[data-test="angle-differs-link"]',
        label: 'See the matrix cell',
        does: 'The hand-written angle says something else than the matrix line of the same cell. This shows the cell, where one line can be kept (03-10).',
        next: 'The matrix opens at that cell (03-08).',
      },
      ...NOTES_PANEL,
    ],
    also: [
      ...CLIENT_ALSO,
      {
        sel: '[aria-label="Actions for Milo"], [aria-label="Actions for Sona"]',
        name: 'The menus of the other personas',
        does: 'The same menu for each persona.',
        opens: { sel: '[data-test="persona-menu-edit"]', what: "the persona's menu" },
      },
      {
        sel: '[data-test="angle-matrix-link"]',
        name: 'Change it in the Messaging matrix (the other angles)',
        does: 'The same on every synced angle.',
      },
      {
        sel: '[data-test="angle-link-btn"]',
        name: 'Add angle from USPs (the other personas)',
        does: 'The same on every persona card.',
        opens: { sel: '[data-test="angle-usp-list"]', what: 'the list of USPs' },
      },
      {
        sel: '[data-test="persona-tile"]',
        name: 'Add persona (the tile)',
        does: 'The same as Add persona; it also says how many of the eight are used.',
        opens: {
          sel: '[data-test="persona-dialog"] .v-card',
          what: 'the box "Add persona" (03-06)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'No persona yet: "No personas for Slovakia yet" and "Add 2 to 8 personas to describe who you are writing for in this market.", with an Add persona button.',
      'One persona: "Add at least 2 personas for Slovakia." and a dot on the market\'s tab.',
      'A wave with several markets: one tab for each, and Copy from… opens (03-07).',
      'Delete, on a persona no concept uses: "Delete Katka?" with the angles and cells that go with it; the red button deletes them all.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/PersonasStep.vue',
      'strategy/components/PersonaCard.vue',
      'strategy/components/AngleBlock.vue',
      'strategy/components/MarketTabs.vue',
      'core/i18n/locales/en/app.json (app.strategy.persona, app.strategy.angle)',
      'apps/api/app/Modules/Strategy/Services/MatrixService.php (manual angles are kept)',
    ],
  },

  '03-06': {
    title: 'A new persona',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/personas`,
    ready: '[data-test="personas-grid"] [data-test="persona-card"]',
    prepare: async (page) => {
      await press(page, '[data-test="persona-add"]')
      await settle(page, '[data-test="persona-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="persona-dialog"]',
    who: WHO_STRATEGY,
    what: 'The box for one persona of a market: who they are, the job the product does for them, and what moves them.',
    how: 'Personas (03-05) → Add persona. The same box, titled "Edit persona", opens from Edit in a card\'s menu.',
    state: 'The box as it opens for Slovakia: nothing typed yet; the pronoun is "They / them".',
    usual:
      'Title and name first (the only fields that must be filled); then the summary and the core job; the lists as far as they are known; then Save.',
    controls: [
      {
        sel: '[data-test="persona-field-code"]',
        label: 'Code',
        does: 'A short code, two to eight letters or digits, unique in the market. Left empty, it is given by itself (the field says "Automatic" while you are in it).',
        next: 'Shown on the card, in the matrix and on the concepts.',
      },
      {
        sel: '[data-test="persona-field-title"]',
        label: 'Title',
        does: 'Who the persona is, in a few words (at most 60 characters).',
        next: "It becomes the card's title.",
      },
      {
        sel: '[data-test="persona-field-name"]',
        label: 'Name',
        does: 'A first name for the persona, made up: "An invented name for the persona, not a real person." It is never sent to the AI service.',
        next: 'Shown under the title.',
      },
      {
        sel: '[data-test="persona-field-pronoun"]',
        label: /Pronoun/,
        name: 'Pronoun',
        does: 'She / her, He / him or They / them. It changes only the wording of the labels ("What she tells herself").',
        next: 'A list opens.',
        opens: { sel: '.strategy-menu .v-list', what: 'the list of pronouns' },
      },
      {
        sel: '[data-test="persona-field-summary"]',
        label: 'Summary',
        does: 'The persona in one or two sentences (at most 300 characters).',
        next: 'Shown at the top of the card.',
      },
      {
        sel: '[data-test="persona-field-core-job"]',
        label: 'Core job',
        does: 'The job the product does for this persona.',
        next: 'Shown on the card under "Core job".',
      },
      {
        sel: '[data-test="persona-list-drivers"] [data-test="list-item-add"]',
        label: 'Add item',
        name: 'Emotional drivers: Add item',
        does: 'Adds a line to the list "Emotional drivers"; up to six lines of 120 characters. Each line has a cross to remove it.',
        next: 'An empty line appears to type in.',
      },
      {
        sel: '[data-test="persona-list-goals"] [data-test="list-item-add"]',
        label: 'Add item',
        name: 'Values & goals: Add item',
        does: 'The same for "Values & goals".',
        next: 'An empty line appears.',
      },
      {
        sel: '[data-test="persona-list-self-talk"] [data-test="list-item-add"]',
        label: 'Add item',
        name: 'What they tell themselves: Add item',
        does: 'The same for "What they tell themselves".',
        next: 'An empty line appears.',
      },
      {
        sel: '[data-test="persona-field-need"]',
        label: 'What they need',
        does: 'What the persona needs from the product.',
        next: 'Shown on the card.',
      },
      {
        sel: '[data-test="persona-list-barriers"] [data-test="list-item-add"]',
        label: 'Add item',
        name: 'Barriers & frictions: Add item',
        does: 'The same for "Barriers & frictions".',
        next: 'An empty line appears.',
      },
      {
        sel: '[data-test="persona-dialog-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is saved.',
        next: 'The personas are as before.',
      },
      {
        sel: '[data-test="persona-dialog-save"]',
        label: 'Save',
        does: 'Saves the persona. A click outside the box does not close it.',
        next: 'The box closes and the new card is last in the market.',
      },
    ],
    notShown: [
      'Mistakes, under the field: "Enter a title.", "Enter a name.", "Use 2–8 letters or digits.", "This code is used by another persona in this market."',
      'The market already has eight: "This market already has the maximum number of personas."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/PersonaDialog.vue',
      'strategy/components/ListField.vue',
      'apps/api/app/Modules/Strategy/StrategyLimits.php',
      'core/i18n/locales/en/app.json (app.strategy.persona)',
    ],
  },

  '03-07': {
    title: 'Copying personas from another market',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) =>
      `/brands/${ids.brand}/waves/${ids.summer}/strategy/personas?market=${ids.summer_cz}`,
    ready: '[data-test="personas-empty"]',
    prepare: async (page) => {
      await press(page, '[data-test="persona-copy"]')
      await settle(page, '[data-test="copy-dialog"] [data-test="copy-item"]')
    },
    shot: 'screen',
    scope: '[data-test="copy-dialog"]',
    who: WHO_STRATEGY,
    what: "A market can start from the personas of another market of the same wave: they are copied with new codes, and their hand-written angles come along. The synced angles do not: they come from the new market's own matrix.",
    how: 'Personas (03-05) → the tab of the market to fill → Copy from…',
    state:
      'A second wave of Oatvane, "Oatvane Summer", has two markets: Slovakia, with two personas, and Czechia, with none yet. Ada is on the Czechia tab; the box offers both Slovak personas, ticked.',
    usual:
      'Choose the market to copy from; untick the personas that do not fit; press Copy; then adjust the copies and fill the matrix of the new market.',
    controls: [
      {
        sel: '[data-test="copy-source"]',
        label: /Copy from/,
        name: 'Copy from',
        does: 'The market to copy from: any other market of the wave that has personas.',
        next: 'A list of markets opens; the personas below change with it.',
        opens: { sel: '.strategy-menu .v-list', what: 'the list of markets' },
      },
      {
        sel: '[data-test="copy-item"]',
        label: /^SK1 · /,
        name: 'SK1 · The parent out of the door · Katka',
        does: 'A persona to copy; all are ticked at first. Untick the ones that do not fit this market.',
        next: 'The line below counts again.',
      },
      {
        sel: '[data-test="copy-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is copied.',
        next: 'Czechia still has no persona.',
      },
      {
        sel: '[data-test="copy-submit"]',
        label: 'Copy',
        does: 'Copies the ticked personas in one go: if one cannot be copied, none is. The line above says how many the market will have, at most eight.',
        next: 'The copies appear in Czechia with new codes, as ordinary personas to change.',
      },
    ],
    also: [
      {
        sel: '[data-test="copy-item"]:has-text("SK2")',
        name: 'SK2 · The early shift worker · Milo',
        does: 'The second persona of Slovakia, ticked as well.',
      },
    ],
    notShown: [
      'Over eight: "Copying n → Czechia would have m of 8: over the maximum." and Copy is shut.',
      'Personas with synced angles: "n synced angles are not copied. Fill the matrix of Czechia."',
      'A wave with one market (03-05): Copy from… is shut.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/PersonaCopyDialog.vue',
      'strategy/components/PersonasStep.vue (canCopy)',
      'core/i18n/locales/en/app.json (app.strategy.persona.copy)',
      'apps/api/app/Modules/Strategy/Services/PersonaService.php (header)',
    ],
  },

  '03-08': {
    title: 'The messaging matrix',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/matrix`,
    ready: '[data-test="matrix-table"] [data-test="matrix-cell"]',
    who: WHO_STRATEGY,
    what: "Step 3: one table per market, the USPs down the side and the personas across. Each cell says how much that USP matters to that persona (Priority, Support or Low), why, and the line to lead with. The line of every Priority and Support cell becomes the persona's angle (03-05), and the concepts and scripts take it from there.",
    how: 'Strategy & Scripts → step "Messaging matrix", then the market\'s tab.',
    state:
      'Slovakia\'s nine cells are all set ("9/9"). The cell of "Warm in ninety seconds" for SK3 says "The office kettle is all you need.", while SK3\'s hand-written angle on that USP says something else, so the cell warns and offers "Use the matrix line". Four notes are written on this matrix (03-14).',
    usual:
      'Fill the cells one by one (03-09), USP by USP, with "Save and next"; settle any warning about a hand-written angle (03-10); talk it over in the notes (03-14); then Mark as complete.',
    controls: [
      ...HEAD,
      {
        sel: '[data-test="notes-open"]',
        label: 'Notes (4)',
        does: "The matrix's internal notes; the number is how many there are. The client never sees them.",
        next: 'The notes open in a sheet at the side (03-14).',
        opens: {
          sel: '[data-test="notes-sheet"] [data-test="note-input"]',
          what: 'the notes sheet (03-14)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="completion-mark"]',
        label: 'Mark as complete',
        does: 'Says the matrix of this market is done. With every cell set it is marked at once, with no box; with empty cells a box asks first ("n of 9 cells are not set."). It locks nothing.',
        next: 'The bar reads "Complete" with your name and the date.',
      },
      ...MARKET('The market whose matrix is shown. "9/9" is how many of its cells are set.'),
      AI('drafts for the empty cells of this market'),
      {
        sel: '[data-test="matrix-cell"]',
        label: /PRIORITY/,
        name: 'A cell (Warm in ninety seconds, SK1)',
        does: 'Opens the cell to set its level, its rationale and its message line.',
        next: 'A small editor opens at the cell (03-09).',
        opens: {
          sel: '[data-test="matrix-editor"]',
          what: 'the cell editor (03-09)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="matrix-use-line"]',
        label: 'Use the matrix line',
        does: "Shown on a cell whose persona has a hand-written angle on the same USP that says something else. It replaces the angle's words with the cell's line, after a box asks.",
        next: 'The box "Use the matrix line?" opens (03-10).',
        opens: {
          sel: '[data-test="matrix-use-line-dialog"] .v-card',
          what: 'the box "Use the matrix line?" (03-10)',
          elsewhere: true,
        },
      },
    ],
    also: [
      ...CLIENT_ALSO,
      {
        sel: '[data-test="matrix-cell"]',
        name: 'The other cells',
        does: 'Each opens its own editor, as the first one does (03-09).',
        opens: {
          sel: '[data-test="matrix-editor"]',
          what: 'the cell editor (03-09)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'No USPs yet: "No USPs yet" and "Add the selling points of this wave in step 1, then fill the matrix.", with a button to step 1.',
      'No personas in the market: a button "Add personas" to step 2.',
      'A cell whose persona already has a hand-written angle that says the same: "This persona already has a manually added angle on this USP. It is kept as written."',
      'More personas: the table grows to eight columns and scrolls sideways, the USP column staying in place.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/MatrixStep.vue',
      'strategy/components/MatrixTable.vue',
      'strategy/components/MatrixCell.vue',
      'strategy/components/MatrixPersonaHeader.vue',
      'strategy/matrixLogic.ts (manualNote)',
      'core/i18n/locales/en/app.json (app.strategy.matrix)',
    ],
  },

  '03-09': {
    title: 'A cell of the matrix',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/matrix`,
    ready: '[data-test="matrix-table"] [data-test="matrix-cell"]',
    prepare: async (page) => {
      await press(page, SK2_WARM)
      await settle(page, '[data-test="matrix-editor"]')
    },
    shot: 'screen',
    scope: '[data-test="matrix-editor"]',
    who: WHO_STRATEGY,
    what: 'The small editor of one cell: how much the USP matters to the persona, why, and the line to lead with.',
    how: 'Messaging matrix (03-08) → a cell.',
    state:
      'The cell of "Warm in ninety seconds" for SK2 "The early shift worker": Support, the rationale "There is a tap and no kitchen." and the line "Hot water is all the corridor has. It is enough."',
    usual:
      'Pick the level; write the rationale and the line; press "Save and next" to go on to the next cell.',
    controls: [
      {
        sel: '[data-test="matrix-editor"] [role="radiogroup"]',
        own: true,
        label: 'Level',
        does: "Priority (lead with this), Support (worth including) or Low (not the motivator). Priority and Support need a message line; their line becomes the persona's angle.",
        next: 'The choice is marked; nothing is saved until Save.',
      },
      {
        sel: '[data-test="matrix-rationale-input"]',
        label: /Rationale/,
        name: 'Rationale',
        does: 'Why the USP matters this much to this persona, at most 140 characters. For the team: it is never sent to the AI service.',
        next: 'Shown at the top of the cell.',
      },
      {
        sel: '[data-test="matrix-line-input"]',
        label: /Message line/,
        name: 'Message line',
        does: 'The line to lead with, at most 140 characters.',
        next: "Shown in the cell, and as the persona's synced angle (03-05).",
      },
      {
        sel: '[data-test="matrix-save"]',
        label: 'Save',
        does: 'Saves the cell.',
        next: "The editor closes; the cell, the persona's angle and the market's count change for everyone.",
      },
      {
        sel: '[data-test="matrix-save-next"]',
        label: 'Save and next',
        does: 'Saves the cell and opens the next one.',
        next: "The next cell's editor opens.",
      },
      {
        sel: '[data-test="matrix-cancel"]',
        label: 'Cancel',
        does: 'Closes the editor; Escape does the same. Nothing is saved.',
        next: 'The cell is as before.',
      },
      {
        sel: '[data-test="matrix-clear"]',
        label: 'Clear cell',
        does: "Empties the cell at once, with no box to confirm: its level, its rationale and its line, and the persona's synced angle with it.",
        next: 'The cell is empty and the market counts one cell fewer.',
      },
    ],
    notShown: [
      'Priority or Support with no line: "Add a message line to save a Priority or Support cell." and Save is shut.',
      'An empty cell whose persona has a hand-written angle on the USP: the line is filled with it ("Prefilled from the manually added angle. Saving does not change that angle.").',
      'On a narrow screen, the editor opens as a sheet from the bottom.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/MatrixCellEditor.vue',
      'core/i18n/locales/en/app.json (app.strategy.matrix.editor)',
    ],
  },

  '03-10': {
    title: 'Keeping the matrix line',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/matrix`,
    ready: '[data-test="matrix-table"] [data-test="matrix-use-line"]',
    prepare: async (page) => {
      await press(page, '[data-test="matrix-use-line"]')
      await settle(page, '[data-test="matrix-use-line-dialog"] [data-test="use-line-texts"]')
    },
    shot: 'screen',
    scope: '[data-test="matrix-use-line-dialog"]',
    who: WHO_STRATEGY,
    what: "A persona's hand-written angle and the matrix line of the same cell may say different things. The box shows both, and replaces the angle with the line if asked.",
    how: 'Messaging matrix (03-08) → "Use the matrix line" on the cell that warns.',
    state:
      'SK3 "The desk starter", "Warm in ninety seconds": the hand-written angle "Breakfast at the desk, before the first e-mail is opened." against the matrix line "The office kettle is all you need." The box is shown and not confirmed.',
    usual:
      'Read both. To keep the hand-written words, press Cancel (the warning stays). To follow the matrix, press "Use the matrix line".',
    controls: [
      {
        sel: '[data-test="confirm-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Both texts stay as they are, and so does the warning.',
        next: 'The matrix is as before.',
      },
      {
        sel: '[data-test="confirm-ok"]',
        label: 'Use the matrix line',
        does: 'The hand-written angle becomes the synced angle and says what the matrix line says; its own words are replaced, with no undo.',
        next: 'The warning is gone from the cell and from the persona (03-05).',
      },
    ],
    notShown: [
      'The cell without a hand-written angle, or with one that says the same: there is no button and no box.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/MatrixUseLineDialog.vue',
      'core/i18n/locales/en/app.json (app.strategy.matrix.useLine)',
    ],
  },

  '03-11': {
    title: 'The concepts',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/concepts`,
    ready: '[data-test="concepts-grid"] [data-test="concept-image-open"] img',
    who: WHO_STRATEGY,
    what: 'Step 4: the ideas for the videos of one market, each built on one persona and its USPs: the angle, the message, the hook, the key points, the payoff and the call to action, with pictures and links for reference. The client approves each concept (stage 04); the step is complete by itself when every concept of the market is approved.',
    how: 'Strategy & Scripts → step "Concepts", then the market\'s tab.',
    state:
      'Slovakia has two concepts, both "Awaiting client" and not yet sent: "The kettle race" for SK1, with a picture ("kettle-race-moodboard.png", invented) and the link "Kettle race, the timing", and "The machine in the corridor" for SK2, with no reference yet. Two is under the three recommended, so the page says so.',
    usual:
      'Add the concepts (03-12), one persona at a time; add pictures and links to show the idea (03-13); then share them with the client and send each one for a decision (stage 04).',
    parts: [
      { from: 'top', to: '[data-test="concepts-under-minimum"]', title: 'The top of the page' },
      { from: '[data-test="concepts-grid"]', to: 'bottom', title: 'The concepts' },
    ],
    controls: [
      ...HEAD,
      ...MARKET(
        'The market whose concepts are shown. The number beside the name is how many concepts it has.',
      ),
      AI('drafts of new concepts, built on the personas and the matrix'),
      {
        sel: '[data-test="concept-add"]',
        label: 'Add concept',
        does: 'Starts a new concept in this market, at most 30.',
        next: 'The box "Add concept" opens (03-12).',
        opens: {
          sel: '[data-test="concept-dialog"] .v-card',
          what: 'the box "Add concept" (03-12)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="concept-menu"]',
        label: 'Actions for concept 1',
        does: "Edit the concept (in the same box as Add concept), record the client's decision for them (an admin or a manager, 04-13), duplicate it, or delete it with its pictures and links (a box asks first; there is no undo).",
        next: 'A menu opens.',
        who: 'Deleting a concept the client has already decided on: an admin or a manager only.',
        opens: { sel: '[data-test="concept-menu-edit"]', what: "the concept's menu" },
      },
      {
        sel: '[data-test="concept-funnel"]',
        label: 'TOFU',
        name: 'Funnel stage',
        does: 'Where in the funnel the concept works: top (TOFU), middle (MOFU), bottom (BOFU), or no stage.',
        next: 'A short list opens; the choice is saved at once.',
        opens: { sel: '[data-test="concept-funnel-mofu"]', what: 'the list of funnel stages' },
      },
      {
        sel: '[data-test="concept-image-add"]',
        label: 'Image',
        does: "Adds pictures for reference: the computer's file chooser opens (JPG, PNG or WebP; up to 10 pictures, 300 MB in all, per concept).",
        next: 'Each picture uploads with a progress line, then shows as a small picture on the card.',
      },
      {
        sel: '[data-test="concept-link-add"]',
        label: 'Link',
        does: 'Adds a link for reference: a title and an https address, up to 10 per concept.',
        next: 'The box "Add link" opens (03-13).',
        opens: {
          sel: '[data-test="concept-link-dialog"] .v-card',
          what: 'the box "Add link" (03-13)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="concept-image-open"]',
        label: 'Open kettle-race-moodboard.png',
        name: 'kettle-race-moodboard.png',
        does: 'Shows the picture large, with its name and a Download button.',
        next: 'The picture opens over the page; Close or a click outside closes it.',
        opens: {
          sel: '[data-test="concept-image-viewer"] .v-card',
          close: '[data-test="concept-image-viewer-close"]',
          what: 'the picture viewer',
        },
      },
      {
        sel: '[data-test="concept-link-anchor"]',
        label: 'Kettle race, the timing',
        does: "Opens the link's address (moodboard.example.test, invented) in a new tab.",
        next: 'A new browser tab opens.',
      },
      {
        sel: '[data-test="concept-link-edit"]',
        label: 'Edit Kettle race, the timing',
        does: "Changes the link's title or address.",
        next: 'The same box as Link opens, titled "Edit link" (03-13).',
        opens: {
          sel: '[data-test="concept-link-dialog"] .v-card',
          close: '[data-test="concept-link-cancel"]',
          what: 'the box "Edit link"',
        },
      },
      {
        sel: '[data-test="concept-link-remove"]',
        label: 'Remove Kettle race, the timing',
        does: 'Removes the link at once, with no box to confirm.',
        next: 'The link is gone from the card.',
      },
      {
        sel: '[data-test="concept-send"]',
        label: 'Send to client',
        does: 'Sends this exact copy of the concept to the client for a decision, at once. Once the concept is changed after sending, the button reads "Send new version".',
        next: 'The client can approve it or ask for changes in the portal, once the concepts are shared (stage 04). No e-mail goes to the client.',
      },
      {
        sel: '[data-test="concept-drop"]',
        label: 'Drop images here or add a link',
        does: 'A concept with no reference yet: drop pictures here, or press to choose them.',
        next: "The computer's file chooser opens.",
      },
      ...NOTES_PANEL,
    ],
    also: [
      {
        sel: '[data-test="concepts-record-decision"]',
        name: "Record on the client's behalf",
        does: "Writes down the client's decision on a concept when it came by phone or in a meeting (04-13). An admin or a manager only.",
        opens: {
          sel: '[data-test="concept-decision-dialog"] .v-card',
          close: '[data-test="concept-decision-cancel"]',
          what: 'the box "Record on the client\'s behalf" (04-13)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="concepts-grid"] [data-test="cv-badge"], [data-test="concepts-grid"] [data-test="cv-comments-toggle"]',
        name: 'The comment icons and Comments',
        does: 'The comments the client and the agency write on a concept, on the whole concept or on one of its pictures; the number is how many are open. Empty until the concepts are shared with the client (stage 04).',
      },
      {
        sel: '[data-test="concept-image-remove"]',
        name: 'The cross on the picture',
        does: 'Removes the picture at once, with no box to confirm; it is gone from the card.',
      },
      {
        sel: `${CARD_2} [data-test="concept-menu"]`,
        name: "Concept 2's menu",
        does: 'The same menu as for concept 1.',
        opens: { sel: '[data-test="concept-menu-edit"]', what: "the concept's menu" },
      },
      {
        sel: `${CARD_2} [data-test="concept-funnel"]`,
        name: "Concept 2's funnel stage",
        does: 'The same list as for concept 1; here MOFU.',
        opens: { sel: '[data-test="concept-funnel-tofu"]', what: 'the list of funnel stages' },
      },
      {
        sel: `${CARD_2} [data-test="concept-link-add"]`,
        name: "Concept 2's Link",
        does: 'The same as on concept 1 (03-13).',
        opens: {
          sel: '[data-test="concept-link-dialog"] .v-card',
          close: '[data-test="concept-link-cancel"]',
          what: 'the box "Add link"',
        },
      },
      {
        sel: `${CARD_2} [data-test="concept-image-add"], ${CARD_2} [data-test="concept-send"]`,
        name: "Concept 2's Image and Send to client",
        does: 'The same as on concept 1.',
      },
      {
        sel: '[data-test="concept-tile"]',
        name: 'Add concept (the tile)',
        does: 'The same as Add concept; it also says how many concepts there are.',
        opens: {
          sel: '[data-test="concept-dialog"] .v-card',
          what: 'the box "Add concept" (03-12)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'No concept yet: "No concepts for Slovakia yet" and "Add a concept for a persona of this market. We recommend 3 or more."',
      'No personas in the market: "Slovakia has no personas yet" and a button "Go to personas".',
      'Thirty concepts: "Maximum of 30 concepts reached".',
      'Decided concepts: the status reads "Approved" or "Changes requested", and the line above counts them; with all approved, "Every concept approved (2)" and the step is complete.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ConceptsStep.vue',
      'strategy/components/ConceptCard.vue',
      'strategy/components/ConceptReferences.vue',
      'strategy/components/ConceptImageTile.vue',
      'strategy/components/ConceptImageViewer.vue',
      'core/i18n/locales/en/app.json (app.strategy.concepts)',
      'apps/api/app/Modules/Strategy/Policies/WaveConceptPolicy.php',
    ],
  },

  '03-12': {
    title: 'A new concept',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/concepts`,
    ready: '[data-test="concepts-grid"]',
    prepare: async (page) => {
      await press(page, '[data-test="concept-add"]')
      await settle(page, '[data-test="concept-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="concept-dialog"]',
    who: WHO_STRATEGY,
    what: 'The box for one concept: the persona it is for, its USPs, and the texts that make the idea of the video.',
    how: 'Concepts (03-11) → Add concept. The same box, titled "Edit concept", opens from Edit in a concept\'s menu.',
    state:
      'The box as it opens for Slovakia: the first persona, SK1, is chosen, and its USPs are filled in from the matrix (Priority first, then Support). Nothing else is typed yet. The box is taller than the screen: the last fields are reached by scrolling inside it.',
    usual:
      "Pick the persona; check the USPs; write the title, then the angle (or pick one of the persona's angles with the bulb) and the other texts; then Save.",
    controls: [
      {
        sel: '[data-test="concept-field-persona"]',
        label: /Persona/,
        name: 'Persona',
        does: "The persona of this market the concept is built on. Changing it fills the USPs again from that persona's matrix.",
        next: 'A list of the personas opens.',
        opens: { sel: '.strategy-menu .v-list', what: 'the list of personas' },
      },
      {
        sel: '[data-test="concept-field-stage"]',
        label: /Funnel stage/,
        name: 'Funnel stage',
        does: 'No stage, top (TOFU), middle (MOFU) or bottom (BOFU) of the funnel.',
        next: 'A list opens.',
        opens: { sel: '.strategy-menu .v-list', what: 'the list of funnel stages' },
      },
      {
        sel: '[data-test="concept-field-usps"]',
        label: /USPs/,
        name: 'USPs',
        does: "The USPs the concept carries: filled from the persona's matrix, Priority first, then Support. The cross on a chip removes that USP.",
        next: "A list of the wave's USPs opens.",
        opens: { sel: '.strategy-menu .v-list', what: 'the list of USPs' },
      },
      {
        sel: '[data-test="concept-angle-suggest"]',
        label: 'Angle suggestions',
        does: "The bulb in the Angle field: the persona's angles (03-05), to take one as the concept's angle.",
        next: 'A short list opens; a pick fills the Angle field.',
        opens: { sel: '[data-test="concept-angle-suggestions"]', what: "the persona's angles" },
      },
      {
        sel: '[data-test="concept-dialog-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is saved.',
        next: 'The concepts are as before.',
      },
      {
        sel: '[data-test="concept-dialog-save"]',
        label: 'Save',
        does: 'Saves the concept. A click outside the box does not close it.',
        next: 'The box closes and the new concept is last in the market, "Awaiting client" and not sent.',
      },
    ],
    also: [
      {
        sel: '[data-test="concept-field-usps"] [data-testid="close-chip"]',
        name: 'The cross on a USP chip',
        does: 'Removes that USP from the concept.',
      },
      {
        sel: '[data-test="concept-field-note"], [data-test="concept-field-title"], [data-test="concept-field-product"], [data-test="concept-field-angle"], [data-test="concept-field-primary_message"], [data-test="concept-field-hypothesis"], [data-test="concept-field-hook"], [data-test="concept-field-format_visual"], [data-test="concept-field-key_points"] [data-test="list-item-add"], [data-test="concept-field-payoff"], [data-test="concept-field-cta"]',
        name: 'The title and the texts of the concept',
        does: "Funnel note (a few words on the stage, at most 40 characters), Concept title (the name of the idea, at most 120; it becomes the card's title), Product, Angle (the story of the video in one or two sentences; the bulb in it offers the persona's angles), Primary message, Hypothesis, Hook, Format / visual, the Key points (Add item, up to eight), Payoff and CTA (the call to action). All may stay empty; the last ones are further down in the box.",
      },
    ],
    notShown: [
      'Mistakes: "Fix the fields marked below.", "A market has at most 30 concepts.", "Choose a persona of this market."',
      'Edit, with another persona chosen: a choice to fill the USPs again from the new persona or to keep them.',
      'A persona with no angles: there is no bulb in the Angle field.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ConceptDialog.vue',
      'core/i18n/locales/en/app.json (app.strategy.concepts.dialog, app.strategy.concepts.field)',
    ],
  },

  '03-13': {
    title: 'A reference link',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/concepts`,
    ready: '[data-test="concepts-grid"]',
    prepare: async (page) => {
      await press(page, '[data-test="concept-link-add"]')
      await settle(page, '[data-test="concept-link-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="concept-link-dialog"]',
    who: WHO_STRATEGY,
    what: "A concept's references are pictures and links that show the idea: a mood board, a clip, a shop page. This box adds a link; a picture is added with Image (03-11) and opens large in a viewer with Download and Close.",
    how: 'Concepts (03-11) → Link on a concept\'s card. Edit on a link opens the same box, titled "Edit link".',
    state:
      'The box as it opens from "The kettle race", which already has one link and one picture: nothing typed yet.',
    usual: 'Give the link a title the team will recognise, paste the address, then Save.',
    controls: [
      {
        sel: '[data-test="concept-link-title"]',
        label: /Title/,
        name: 'Title',
        does: 'The words shown for the link, at most 120 characters.',
        next: "Shown on the card, with the site's name beside it.",
      },
      {
        sel: '[data-test="concept-link-url"]',
        label: /Address/,
        name: 'Address',
        does: 'The address, starting with https:// (while you are in the empty field, it shows "https://example.com/page" as an example).',
        next: 'Checked when saved.',
      },
      {
        sel: '[data-test="concept-link-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is saved.',
        next: 'The card is as before.',
      },
      {
        sel: '[data-test="concept-link-save"]',
        label: 'Save',
        does: 'Saves the link. A click outside the box does not close it.',
        next: 'The box closes and the link is listed on the card; "Links 2 / 10".',
      },
    ],
    notShown: [
      'Mistakes: "Enter an address.", "Only https links are allowed.", "This is not a valid public https address.", "The link limit of this concept is reached."',
      'The picture viewer (a picture on the card): the picture large, its name, Download and Close; "The image could not be loaded." if it fails.',
      'Uploading pictures: a progress line for each, with Retry and Dismiss when one fails; "only JPG, PNG and WebP images are accepted"; "a concept holds at most 10 images".',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ConceptLinkDialog.vue',
      'strategy/components/ConceptReferences.vue',
      'strategy/components/ConceptImageViewer.vue',
      'apps/api/app/Modules/Strategy/Http/Requests/ConceptLinkRules.php',
      'core/i18n/locales/en/app.json (app.strategy.concepts.links, app.strategy.concepts.images)',
    ],
  },

  '03-14': {
    title: 'The notes of a step',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/matrix`,
    ready: '[data-test="matrix-table"] [data-test="matrix-cell"]',
    prepare: async (page) => {
      await press(page, '[data-test="notes-open"]')
      await settle(page, '[data-test="notes-sheet"] [data-test="note-body"]')
    },
    shot: 'screen',
    scope: '[data-test="notes-sheet"]',
    keepOpen: true,
    who: "The agency's team: an admin, a manager or a staff member. Only the author edits a note; the author, an admin or a manager deletes one. The client never sees notes.",
    what: 'Each step has its own internal notes, one thread per market: questions and answers of the team about the strategy. On USPs, Personas and Concepts they stand in a panel beside the step; on the matrix they open in this sheet.',
    how: 'Messaging matrix (03-08) → "Notes (4)" above the table. On the other steps: the Notes panel, or its expand button.',
    state:
      "Four notes on Slovakia's matrix: Ada's on the order of the matrix; Max's question on SK2 with Ada's reply under it; and Sam's question on SK3's hand-written angle (03-10). Ada, an admin, may delete Max's and Sam's notes but edit only her own.",
    usual:
      'Read the thread; Reply under a question; write a new note at the bottom and press Add note.',
    controls: [
      {
        sel: '[data-test="notes-sheet-toggle"]',
        label: 'Expand notes',
        does: 'Makes the sheet twice as wide, for a long thread; the same button makes it narrow again.',
        next: 'The sheet widens.',
      },
      {
        sel: '[data-test="notes-sheet-close"]',
        label: 'Close',
        does: 'Closes the sheet; Escape does the same.',
        next: 'The matrix is shown alone.',
      },
      {
        sel: '.note__actions',
        label: 'Reply Edit Delete',
        name: 'Reply, Edit, Delete',
        does: 'Under each note: Reply answers it (a box opens under it: "Reply to this note (internal, the client never sees it)"; a reply has no replies of its own). Edit changes the words of your own note in place, with Save and Cancel; the note then reads "edited". Delete removes the note for everyone, after a box asks "Delete this note?"; there is no undo.',
        next: 'The reply or the change is listed at once, with your name and the time.',
      },
      {
        sel: '[data-test="note-input"]',
        label: 'Add a note…',
        does: 'A new note, at most 2000 characters.',
        next: 'Add note can be pressed once something is typed.',
      },
      {
        sel: '[data-test="note-add"]',
        label: 'Add note',
        does: 'Adds the note at the end of the thread. Nobody is told; the team sees it when they open the notes.',
        next: 'The note is listed with your name and the time; the count on "Notes" goes up.',
      },
    ],
    also: [
      {
        sel: '[data-test="notes-thread"] .note__actions',
        name: 'Reply, Edit and Delete on the other notes',
        does: 'The same under each note: Reply on a note that is not a reply; Edit on your own notes only; Delete on every note for an admin or a manager.',
      },
      {
        sel: '[data-test="note-delete"]',
        name: 'Delete',
        does: 'Asks first, in the box "Delete this note?" ("The note is removed for everyone. This cannot be undone."); Cancel there keeps the note.',
        opens: {
          sel: '[data-test="note-delete-dialog"] .v-card',
          close: '[data-test="note-delete-dialog"] [data-test="confirm-cancel"]',
          what: 'the box "Delete this note?"',
          destructive: true,
        },
      },
    ],
    notShown: [
      'No note yet: "No notes yet."',
      'Too long: "A note can be at most 2000 characters." A full thread: "This thread already holds the most notes it can (100). Delete one to add another."',
      'Loading failed: "Notes could not be loaded." and "Try again".',
      'A note of someone who has left the agency: "Former member" in place of the name.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/NotesSheet.vue',
      'strategy/components/NotesThread.vue',
      'strategy/components/NotesPanel.vue',
      'core/i18n/locales/en/app.json (app.strategy.notes)',
      'apps/api/app/Modules/Strategy/Notes/NoteController.php',
    ],
  },

  '03-15': {
    title: 'Marking a step complete',
    seed: 'strategy',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await press(page, '[data-test="completion-mark"]')
      await settle(page, '[data-test="completion-dialog"] [data-test="completion-warnings"]')
    },
    shot: 'screen',
    scope: '[data-test="completion-dialog"]',
    who: WHO_STRATEGY,
    what: 'Each of the first three steps is marked complete by hand, with the bar above it. When something looks unfinished, this box says what, and the step can still be marked. Concepts are complete by themselves, when the client has approved every concept of the market.',
    how: 'A strategy step → Mark as complete, in the bar above the step.',
    state:
      'USPs, with three USPs: the box warns "3 USPs so far; at least 4 are recommended". It is shown and not confirmed: the step stays "In progress".',
    usual:
      'Read the warnings; Cancel and finish the step; or mark it complete anyway if the client agreed to fewer.',
    controls: [
      {
        sel: '[data-test="confirm-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. The step stays "In progress".',
        next: 'The step is as before.',
      },
      {
        sel: '[data-test="confirm-ok"]',
        label: 'Mark as complete anyway',
        does: "Marks the step complete with your name and the date. It locks nothing: the USPs can still be changed. Reopen in the same bar takes it back; it also reopens by itself if the step's last item is removed.",
        next: 'The bar reads "Complete" and "Marked complete by Ada Admin" with the date; the step shows a tick; the step\'s line on the wave\'s tracker (stage 02) moves with it. Nobody is told.',
      },
    ],
    notShown: [
      'Nothing to warn about (Personas with two or more, a matrix with every cell set): the step is marked at once, with no box.',
      'An empty step: "Nothing to mark yet" and, for USPs, "Add at least one USP before marking this step as complete.", with only Close.',
      'The other warnings: "n personas in this market; at least 2 are recommended" and "n of 9 cells are not set."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/StepCompletionBar.vue',
      'strategy/components/StrategyConfirmDialog.vue',
      'apps/api/app/Modules/Strategy/Services/CompletionService.php',
      'apps/api/app/Modules/Strategy/Support/StrategyTrackerSync.php',
      'core/i18n/locales/en/app.json (app.strategy.completion)',
    ],
  },
}

export const README_03 = {
  before: [
    'The wave "Oatvane Spring" exists, with its market Slovakia (stage 02), and Strategy & Scripts is turned on for the agency.',
    'The client has answered the questionnaire (stage 01): its USP answer is what "Import from questionnaire" takes (03-01), and the AI drafts read its answers.',
    "Anyone of the agency's team (an admin, a manager or a staff member) works on the strategy; a few actions are for an admin or a manager only, as each picture says.",
  ],
  next: [
    'Nothing in this stage tells anyone: no bell, no push and no e-mail, for USPs, personas, the matrix, concepts, references, notes or marking a step complete. The team sees the changes when they open the page.',
    'Notes stay internal: the client never sees them.',
    'Agency to client (stage 04): the client sees nothing of the strategy until an admin or a manager shares it with "Share with client" (04-01). Then Oatvane\'s people read the shared steps in the portal, answer each section, and approve each concept sent with "Send to client", or ask for changes; the agency is told of their answers.',
    "The matrix's Priority and Support lines are the personas' angles; the creators' scripts (stage 05) take their persona's angle from there (05-06, \"Edit in step 3\").",
    "Marking a step complete moves that step's line on the wave's tracker (stage 02).",
  ],
}
