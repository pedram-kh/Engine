// Stage 04 of the picture user guide: its screens (BUILT) and its README's words. Format: see ../screens.mjs and PLAN.md §4.
// The example is at the seeder's step "shared" (GuideWalkSeeder::stepShared): Ada (an admin of Catalyst) has shared the USPs of
// "Oatvane Spring" and Slovakia's personas, matrix and concepts with Oatvane, and ticked both concepts. Vera Client has asked for
// changes on Slovakia's matrix, written a comment on the USPs that Ada answered, and approved concept 1; concept 2 waits for her.
// Nobody has pressed Notify client. Nothing here saves, sends or removes anything: the boxes are left open unsaved when the picture's
// page is closed, Send in "Notify the client?" is never pressed, and the confirm lines (Delete, Remove text) are always cancelled.
import { ADA, VERA } from './people.mjs'

/** The strategy pages of the example's wave (the agency's side). */
const base = (ids) => `/brands/${ids.brand}/waves/${ids.wave}/strategy`
/** The wave in the portal, at one section (and the market Slovakia, for the sections of a market). */
const wave = (ids, section, market = false) =>
  `/b/${ids.portal_key}/w/${ids.wave}?section=${section}${market ? `&market=${ids.market}` : ''}`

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
/** Opens the share sheet from the strategy page and waits until its parts and the names of the concepts are in. */
async function openSheet(page) {
  await press(page, '[data-test="strategy-share-btn"]')
  await settle(page, '[data-test="client-share-wave"]')
  await settle(page, '[data-test^="share-concept-"] label')
}

/** The part of the portal's wave page that is on screen (the page keeps a hidden copy of the section it comes from). */
const SHOWN = '[data-slot="shown"]'
/** The second concept's card on the agency's concepts step. */
const CARD_2 = '[data-test^="concept-card-"]:has-text("The machine in the corridor")'

const WHO_SHARE =
  'An admin or a manager of the agency changes what is shared. A staff member sees the same sheet, with everything shut and the line "Only an admin or a manager can change what is shared. You can see what is shared and who has opened it." An editor cannot open the strategy.'
const WHO_CLIENT =
  "Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)"

/** The top of the portal's wave page: where you are, the six parts of the wave, and the market. It stands above every section. */
const PORTAL_ROW = ['[data-test="cv-crumbs"]', '[data-test="cv-strip"]', '[data-test="cv-markets"]']
const PORTAL_HEAD = [
  {
    sel: '[data-test="cv-crumb-root"]',
    label: 'Strategy & scripts',
    does: 'Back to Home, where everything shared with you is listed.',
    next: 'Home opens (04-05).',
  },
  {
    sel: '[data-test="cv-strip"]',
    own: true,
    label: 'Sections',
    name: 'The six parts of the wave',
    does: 'USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("Approved", "1 of 2 approved", "3 in total"). A part the agency has not shared has a lock and "Not shared yet"; pressing it says so.',
    next: 'That part opens on this page.',
  },
  {
    sel: '[data-test="cv-market"]',
    label: /Slovakia$/,
    name: 'SK Slovakia',
    does: 'The market whose personas, matrix and concepts are shown. A wave with several markets has a button for each.',
    next: "The page shows that market's part.",
  },
]
/** The same row, under "Also" on a picture of a section lower on the page (shown above it, not numbered). */
const PORTAL_HEAD_ALSO = [
  {
    sel: '[data-test="cv-crumb-root"]',
    name: 'Strategy & scripts (the first word of the path)',
    does: 'Back to Home (04-05).',
  },
  {
    sel: '[data-test="cv-strip"] .cv-tab',
    name: 'The six parts of the wave',
    does: 'Each opens that part of the wave on this page, as on 04-06.',
  },
  {
    sel: '[data-test="cv-market"]',
    name: 'SK Slovakia',
    does: 'The market whose parts are shown, as on 04-06.',
  },
]

/** The client's answer to a section that waits for one (USPs, personas, the matrix). */
const ASK = {
  sel: `${SHOWN} [data-test="cv-answer-negative"]`,
  label: 'Request changes',
  does: 'Asks the agency to change this section. A box opens under the buttons: "What should change? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed).',
  next: 'After Send: "You requested changes" with the date, and "Catalyst is revising."; what you wrote opens the comments of the section, and the agency is told.',
}
const APPROVE = {
  sel: `${SHOWN} [data-test="cv-answer-approve"]`,
  label: 'Approve section',
  does: 'Approves the section, at once, with no box to confirm.',
  next: '"Approved by you" with the date, and Undo. The agency is told.',
}
const COMMENTS = (state) => ({
  sel: `${SHOWN} [data-test="cv-section-answer"] [data-test="cv-comments-toggle"]`,
  label: /^Comments\b/,
  name: 'Comments',
  does: `The comments on this section, written by you, your colleagues and the agency. "Open" counts the threads still open, "Resolved" those settled; "New" shows when something was written since your last visit. ${state}`,
  next: 'The comments open under it (04-10); the same button closes them.',
})

export const BUILT_04 = {
  '04-01': {
    title: 'Sharing the strategy with the client',
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await openSheet(page)
    },
    shot: 'screen',
    scope: '[data-test="client-share-sheet"]',
    who: WHO_SHARE,
    what: "The client sees nothing of the strategy until it is shared here. The sheet says, part by part, what Oatvane's people can open in the portal: the USPs for the whole wave, then per market the personas, the matrix, the concepts (each concept ticked one by one), the creators and the scripts. Under each part: who has opened it.",
    how: 'Strategy & Scripts → "Share with client" at the top right (on every step). The sheet opens at the side; Close, Escape or a click on the page closes it.',
    state:
      'Ada has shared the USPs, and Slovakia\'s personas, matrix and concepts, with both concepts ticked ("2 of 2 concepts shown to the client"). Creators is off, so Scripts is shut ("Scripts can be shared only while Creators is shared."). Vera Client has opened the four shared parts: each says "Opened by 1 of 3 people" with the date; Creators and Scripts, not shared, say "Not opened yet". Nobody has been notified yet. At the bottom, "Tell the client" and "People with access: 3"; Notify client (04-03) is just below the screen.',
    usual:
      'Switch on each part when it is ready for the client, tick the concepts to show, then press Notify client (04-03), so the client knows there is something to look at.',
    controls: [
      {
        sel: '[data-test="client-share-close"]',
        label: 'Close',
        does: 'Closes the sheet. Every switch is saved the moment it is pressed, so there is nothing to save.',
        next: 'The strategy page, as before.',
      },
      {
        sel: '[data-test="share-switch-usps"]',
        label: 'USPs',
        does: "Shares the wave's USPs (03-01) with the client, for all markets. Off again, the client no longer sees them, from their next click.",
        next: 'The switch is saved at once; the client sees the USPs in the portal (04-06). Nobody is told: use Notify client.',
      },
      {
        sel: '[data-test="share-switch-SK-personas"]',
        label: 'Personas',
        does: "Shares Slovakia's personas (03-05). Each market has its own switches.",
        next: 'Saved at once; the client sees them (04-07).',
      },
      {
        sel: '[data-test="share-switch-SK-matrix"]',
        label: 'Messaging matrix',
        does: "Shares Slovakia's messaging matrix (03-08), without the internal notes.",
        next: 'Saved at once; the client sees it (04-08).',
      },
      {
        sel: '[data-test="share-switch-SK-concepts"]',
        label: 'Concepts',
        does: "Shares Slovakia's concepts: the client sees the ones ticked below, not the others.",
        next: 'Saved at once; the client sees the ticked concepts (04-09).',
      },
      {
        sel: '[data-test^="share-concept-"]',
        label: '1. The kettle race',
        name: "A concept's tick",
        does: 'Shows this concept to the client, as it is now: ticking it sends this copy for a decision ("Copy 1 sent on …" on the concept\'s card). A concept changed later is sent again with "Send new version" on its card.',
        next: 'The count above says how many of the concepts are shown ("2 of 2 concepts shown to the client").',
      },
      {
        sel: '[data-test^="share-concept-"]',
        nth: 1,
        label: '2. The machine in the corridor',
        does: 'The same for the second concept.',
        next: 'As for concept 1.',
      },
      {
        sel: '[data-test="share-switch-SK-creators"]',
        label: 'Creators',
        does: "Shares Slovakia's creators, each ticked one by one (stage 06). Switching it off while Scripts is on asks first, as Scripts goes off with it.",
        next: 'Saved at once (stage 06).',
      },
      {
        sel: '[data-test="share-switch-SK-scripts"]',
        label: 'Scripts',
        does: 'Shares the scripts of the creators shown to the client (stage 06). Shut while Creators is off.',
        next: 'Saved at once (stage 06).',
      },
    ],
    also: [
      {
        sel: '[data-test="client-share-sheet"] .client-share__who summary',
        name: 'Who opened it (under each part)',
        does: 'Lists who of the client has opened that part, with the first and the last time (04-02).',
      },
      {
        sel: '[data-test="share-notify-btn"]',
        name: 'Notify client (at the bottom of the sheet, under "Tell the client")',
        does: 'Sends one e-mail to everyone with access, after a box asks first (04-03). Above it: "People with access: 3".',
        opens: {
          sel: '[data-test="share-notify-dialog"] .v-card',
          what: 'the box "Notify the client?" (04-03)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'A switch that could not be saved: "That change was not saved. Try again." It goes back to where it was.',
      'The sheet could not load: "Could not load what is shared."',
      'Creators switched off while Scripts is on: the box "Switch Creators off?" ("Scripts hang under their creator, so Scripts for Slovakia switch off too.") with Cancel and Switch off (stage 06).',
      'A wave with more markets: a block like Slovakia for each market.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ClientSharePanel.vue',
      'strategy/clientShareLogic.ts',
      'strategy/api/clientShare.api.ts',
      'strategy/pages/StrategyPage.vue',
      'core/i18n/locales/en/app.json (app.clientShare)',
      'apps/api/app/Modules/Portal/Http/Controllers/ClientSharingController.php',
      'Portal/Services/ClientSharingService.php',
      'ClientSharePanel.spec.ts and StrategyPage.share.spec.ts (test names)',
    ],
  },

  '04-02': {
    title: 'Who has opened what',
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await openSheet(page)
      for (const summary of await page
        .locator('[data-test="client-share-sheet"] .client-share__who summary')
        .all())
        await summary.evaluate((e) => e.click())
      await settle(page, '[data-test="client-share-sheet"] .client-share__who[open] li')
    },
    shot: 'screen',
    scope: '[data-test="client-share-sheet"]',
    who: "Every member of the agency's team who may open the strategy (an admin, a manager or a staff member).",
    what: 'There is no box to confirm a share: each switch counts the moment it is pressed. What the sheet tells instead is whether the client has looked: under every shared part, how many of the brand\'s people have opened it, and, under "Who opened it", each of them with the first and the last time.',
    how: 'Share with client (04-01) → "Who opened it" under a part.',
    state:
      'Vera Client opened the four shared parts after Ada shared them: each line reads "Opened by 1 of 3 people" with the date, and "Who opened it" lists "Vera Client: first …, last …". Theo Client and Una Client have not opened anything yet. Creators, not shared, says "Not opened yet"; Scripts is shut while Creators is off ("Scripts can be shared only while Creators is shared.", at the bottom edge).',
    usual:
      'Before chasing the client for an answer, look here whether they have opened the part at all.',
    controls: [
      {
        sel: '[data-test="client-share-sheet"] .client-share__who summary',
        label: 'Who opened it',
        does: "Opens or closes the list of the people who opened this part. Only the brand's own people are counted: the agency's preview (04-04) is never counted.",
        next: 'The list: each person with the first and the last time they opened the part.',
      },
    ],
    also: [
      {
        sel: '[data-test="client-share-sheet"] .client-share__who summary',
        name: 'Who opened it, under Personas, Messaging matrix and Concepts',
        does: 'The same list for each part.',
      },
      {
        sel: '[data-test="client-share-close"], [data-test^="share-switch-"], [data-test^="share-concept-"]',
        name: 'Close, the switches and the ticks',
        does: 'As on 04-01.',
      },
      {
        sel: '[data-test="share-notify-btn"]',
        name: 'Notify client (at the bottom of the sheet, below the picture)',
        does: 'Sends one e-mail to everyone with access, after a box asks first (04-03).',
        opens: {
          sel: '[data-test="share-notify-dialog"] .v-card',
          what: 'the box "Notify the client?" (04-03)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'Several people: "Opened by 2 of 3 people, last on …", and one line each under "Who opened it".',
      'A person whose access was removed: the name stays in the list, as it was when they opened it.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ClientSharePanel.vue',
      'strategy/clientShareLogic.ts (seenSummary)',
      'core/i18n/locales/en/app.json (app.clientShare.seen)',
      'apps/api/app/Modules/Portal/Services/SeenRecorder.php',
      'Portal/Http/Controllers/ClientPreviewController.php',
      'ClientSharePanel.spec.ts (test names)',
    ],
  },

  '04-03': {
    title: 'Notify the client',
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await openSheet(page)
      await press(page, '[data-test="share-notify-btn"]')
      await settle(page, '[data-test="share-notify-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="share-notify-dialog"]',
    who: 'An admin or a manager of the agency. A staff member does not have "Tell the client" in the sheet.',
    what: 'Sharing tells nobody. Notify client sends one e-mail to everyone of the brand with access to the portal, saying there is new work to look at: "There is new work for Oatvane to look at on Catalyst". It names nothing of the wave, so it can go to anyone at the brand. The box asks first.',
    how: 'Share with client (04-01) → at the bottom, "Tell the client" → Notify client.',
    state:
      'Three people have access (Vera Client, Theo Client and Una Client; Ivo Client\'s access is removed), so the box says "people: 3". It is shown and not sent: Send is never pressed in this guide.',
    usual:
      'Share everything that is ready first, then notify once; the client then finds it all at the same time.',
    controls: [
      {
        sel: '[data-test="share-notify-dialog"] button:has-text("Cancel")',
        label: 'Cancel',
        does: 'Closes the box. Nothing is sent.',
        next: 'The sheet, as before.',
      },
      {
        sel: '[data-test="share-notify-confirm"]',
        label: 'Send',
        does: 'Sends the e-mail to the three people, at once. It can be sent once every ten minutes for this wave, and twelve times a day for the brand.',
        next: 'The button in the sheet reads "Sent", with "The email was sent. People told: 3."',
      },
    ],
    notShown: [
      'Sent a moment ago: "The client was told a moment ago. Try again in about ten minutes."',
      'Nobody with access: "Nobody has access yet. Add people on the brand page." (01-01), and Notify client is shut.',
      'Nothing shared yet: "Share something first.", and Notify client is shut.',
      'It failed: "Could not send. Try again."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ClientSharePanel.vue',
      'core/i18n/locales/en/app.json (app.clientShare.notify)',
      'apps/api/app/Modules/Portal/Services/ClientNotifyService.php',
      "apps/api/lang/en/portal.php (the e-mail's subject)",
      'ClientSharePanel.spec.ts (test names)',
    ],
  },

  '04-04': {
    title: 'Preview as client',
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/preview`,
    ready: `[data-test="client-preview-frame"] ${SHOWN} [data-test="cv-answer"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-usps"] [data-test="cv-usp"]`)
    },
    who: "Every member of the agency's team who may open the strategy: an admin, a manager or a staff member.",
    what: 'The wave exactly as Oatvane\'s people see it in the portal, inside a dashed frame: only what is shared, with the client\'s answers. Nothing can be answered or written here, and opening it is not counted as "opened" in the share sheet.',
    how: 'Strategy & Scripts → "Preview as client" at the top right.',
    state:
      'The preview opens at the first shared part, the USPs: "Not approved yet", and the comments count Vera\'s open thread ("Open 1"). Creators and Scripts are locked: "Not shared yet".',
    usual:
      'Look through the preview after switching parts on in the share sheet, before notifying the client.',
    titleRow: ['[data-test="agency-page-header"]'],
    controls: [
      {
        sel: '[data-test="client-preview-back"]',
        label: 'Back to strategy',
        does: 'Back to the strategy page.',
        next: 'The strategy opens where it was.',
      },
      {
        sel: '[data-test="cv-crumb-root"]',
        label: 'Strategy & scripts',
        does: 'In the portal it goes back to Home; in the preview it goes back to the strategy page.',
        next: 'The strategy page.',
      },
      {
        sel: '[data-test="cv-strip"]',
        own: true,
        label: 'Sections',
        name: 'The six parts of the wave',
        does: 'As in the portal (04-06): each part with how far it is; a part not shared has a lock and "Not shared yet".',
        next: 'That part opens in the preview.',
      },
      {
        sel: '[data-test="cv-market"]',
        label: /Slovakia$/,
        name: 'SK Slovakia',
        does: 'The market whose parts are shown.',
        next: "The preview shows that market's part.",
      },
      {
        sel: `${SHOWN} [data-test="cv-answer-negative"]`,
        label: 'Request changes',
        does: 'Shut in the preview: "Preview: nothing is saved." The client\'s own button is explained on 04-06.',
        next: 'Nothing.',
      },
      {
        sel: `${SHOWN} [data-test="cv-answer-approve"]`,
        label: 'Approve section',
        does: 'Shut in the preview, as Request changes.',
        next: 'Nothing.',
      },
      {
        sel: `${SHOWN} [data-test="cv-section-answer"] [data-test="cv-comments-toggle"]`,
        label: /^Comments\b/,
        name: 'Comments',
        does: 'Shows only "Preview: nothing is saved.": the comments themselves are read and answered on the strategy page (04-11).',
        next: 'The line opens under it.',
      },
    ],
    notShown: [
      'Nothing shared yet: the part reads "This hasn\'t been shared yet" and "Your agency will share it when it is ready."',
      'A part that has nothing in it yet: "Nothing in this section yet."',
    ],
    read: [
      'apps/main/src/modules/strategy/pages/ClientPreviewPage.vue',
      'packages/client-view/src/components/ClientWave.vue, SectionStrip.vue, MarketSwitcher.vue, AnswerBar.vue, CommentsBox.vue',
      'core/i18n/locales/en/app.json (app.clientShare.preview)',
      'apps/api/app/Modules/Portal/Http/Controllers/ClientPreviewController.php',
      'ClientPreviewPage.spec.ts (test names)',
    ],
  },

  '04-05': {
    title: "The client's Home, with a wave to approve",
    seed: 'shared',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/home`,
    ready: '[data-test^="home-need-wave-"]',
    prepare: async (page) => {
      await settle(page, '[data-test="home-wave-strip"]')
    },
    who: WHO_CLIENT,
    what: 'Once the agency shares a wave, Home has a task "Approve … in" the wave, counting what waits for an answer, and the wave is listed under "Shared with you".',
    how: 'The portal opens on Home after the sign-in; the Home tab of the header comes back to it.',
    state:
      'Of the two concepts shared, Vera approved one, so one item waits: "Approve 1 item in Oatvane Spring". Above it, the questionnaire is still open and the agency still asks for "Product photos" (stage 01). "Oatvane Spring" is shared, with its parts: USPs, Personas, Messaging matrix and Concepts; Creators and Scripts are "Not shared yet".',
    usual:
      'Press Review on the wave task; answer what waits; come back to Home to see what is left.',
    controls: [
      {
        sel: '[data-test="home-need-questionnaire"] [data-test="home-need-open"]',
        label: 'Continue',
        does: 'The onboarding questionnaire, with how much is answered (01-06).',
        next: 'The questionnaire opens (01-07).',
      },
      {
        sel: '[data-test^="home-need-request-"] [data-test="home-need-open"]',
        label: 'Upload a file',
        does: 'A file the agency asked for (here "Product photos").',
        next: 'Files opens with this request marked (01-13).',
      },
      {
        sel: '[data-test^="home-need-wave-"] [data-test="home-need-open"]',
        label: 'Review',
        does: 'The wave to answer. Only concepts (and later creators and scripts) are counted as items to approve; the USPs, personas and matrix can be answered too, but are not counted here.',
        next: 'The wave opens at its first shared part, the USPs (04-06).',
      },
      {
        sel: '[data-test="home-kickoff-open"]',
        label: 'Book a time',
        does: "The agency's booking page for the kick-off call, in a new tab (01-06).",
        next: 'The booking page opens in a new browser tab; the portal stays open.',
      },
      {
        sel: '[data-test="home-wave-open"]',
        label: 'Open',
        does: 'The wave, at its first shared part.',
        next: 'The wave opens (04-06).',
      },
      {
        sel: '[data-test="home-wave-strip"]',
        own: true,
        label: 'Sections',
        name: 'The parts of the wave',
        does: 'Each part with how far it is. Pressing one opens the wave at that part; a part with a lock is not shared yet.',
        next: 'The wave opens at that part (04-06 to 04-09).',
      },
    ],
    notShown: [
      'Several items: "Approve 3 items in Oatvane Spring".',
      'Everything answered: no wave task; the wave stays under "Shared with you".',
      'Nothing shared: "Nothing has been shared yet." and "When your agency shares something with you, it will appear here."',
    ],
    read: [
      'apps/portal/src/pages/HomePage.vue',
      'apps/portal/src/i18n/locales/en.json (home)',
      'apps/api/app/Modules/Portal/Services/SharedWaveView.php (awaiting)',
      'apps/portal/tests/unit/pl6x2.screens.spec.ts and wave.spec.ts (test names)',
    ],
  },

  '04-06': {
    title: 'The USPs in the portal',
    seed: 'shared',
    signIn: VERA,
    url: (ids) => wave(ids, 'usps'),
    ready: `${SHOWN} [data-test="cv-answer"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-usps"] [data-test="cv-usp"]`)
    },
    titleRow: PORTAL_ROW,
    who: WHO_CLIENT,
    what: 'The selling points the agency built the wave on, under the audience they speak to, as the agency shared them. The client approves the section as a whole or asks for changes, and can comment.',
    how: 'Home → Review or Open on the wave (04-05); or "Strategy & scripts" in the header.',
    state:
      'The three USPs under "Audience: People who leave home before half past seven". Nobody has answered the section yet ("Not approved yet"). Vera has written a comment on it, which Ada answered ("Open 1"; the thread is on 04-10).',
    usual: 'Read the USPs; approve them, or ask for changes and say what should change.',
    controls: [...PORTAL_HEAD, ASK, APPROVE, COMMENTS('Here one open thread.')],
    notShown: [
      'Approved: "Approved by you" (or by a colleague\'s name) with the date, Undo and Request changes.',
      'Approved by the agency for the client: "Approved · recorded by", the name of the agency\'s person and "(Catalyst) on your behalf", with the date (04-12).',
      'Changed by the agency after an approval: "Changed since approval".',
      'Not shared: "This hasn\'t been shared yet" and "Your agency will share it when it is ready."',
      'Shared no more while the page was open: "This is no longer shared" and "Your agency has switched sharing off for this. Go back to Home to see what is shared."',
    ],
    read: [
      'apps/portal/src/pages/WavePage.vue',
      'packages/client-view/src/components/ClientWave.vue, SectionStrip.vue, MarketSwitcher.vue, UspsView.vue, SectionAnswer.vue, AnswerBar.vue, CommentsBox.vue',
      'packages/client-view/src/locales/en.json',
      'apps/api/app/Modules/Strategy/Services/ClientAnswerService.php',
      'packages/client-view/tests/unit/views.spec.ts and states.spec.ts, apps/portal/tests/unit/wave.spec.ts (test names)',
    ],
  },

  '04-07': {
    title: 'The personas in the portal',
    seed: 'shared',
    signIn: VERA,
    url: (ids) => wave(ids, 'personas', true),
    ready: `${SHOWN} [data-test="cv-answer"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-personas"] [data-test="cv-persona"]`)
    },
    parts: [
      {
        from: 'top',
        to: `${SHOWN} [data-test="cv-personas"] > article:nth-of-type(2)`,
        title: 'SK1 and SK2',
      },
      {
        from: `${SHOWN} [data-test="cv-personas"] > article:nth-of-type(3)`,
        to: 'bottom',
        title: 'SK3, and the answer to the section',
      },
    ],
    titleRow: PORTAL_ROW,
    who: WHO_CLIENT,
    what: 'The people the videos in this market speak to: for each, its code and title, a first name, who they are, the "Core job" they want done, and under "Angles" the USPs that speak to them, each with a line on how. "Need", "Drivers", "Goals", "Self-talk" and "Barriers" show too where the agency filled them in; here they are empty. As on the USPs, the client answers the section as a whole.',
    how: 'The wave (04-06) → Personas in the row of parts, with the market Slovakia.',
    state:
      'Slovakia\'s three personas: SK1 "The parent out of the door" (Katka) and SK2 "The early shift worker" (Milo) in the first picture, SK3 "The desk starter" (Sona) in the second. Nobody has answered yet ("Not approved yet"), and there is no comment ("Open 0").',
    usual: 'Read each persona; approve the section, or ask for changes.',
    controls: [...PORTAL_HEAD, ASK, APPROVE, COMMENTS('Here none yet.')],
    notShown: [
      'Answered: the same lines as on the USPs (04-06).',
      'No personas in the market yet: "No personas yet."',
    ],
    read: [
      'packages/client-view/src/components/PersonasView.vue, SectionAnswer.vue, AnswerBar.vue',
      'packages/client-view/src/locales/en.json (personas)',
      'packages/client-view/tests/unit/views.spec.ts (test names)',
    ],
  },

  '04-08': {
    title: 'The messaging matrix in the portal',
    seed: 'shared',
    signIn: VERA,
    url: (ids) => wave(ids, 'matrix', true),
    ready: `${SHOWN} [data-test="cv-answer-revising"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-matrix"] [data-test="cv-matrix-cell"]`)
    },
    titleRow: PORTAL_ROW,
    who: WHO_CLIENT,
    what: "How much each USP matters to each persona of the market (Priority, Support or Low), with the line the videos lead with. The agency's internal notes on the matrix are not shown.",
    how: 'The wave (04-06) → Messaging matrix in the row of parts.',
    state:
      'Vera has asked for changes: "You requested changes" with the date, and "Catalyst is revising.". What she wrote ("For the early shift worker, warm food matters more than lunch: please make "Warm in ninety seconds" the Priority for SK2.") is the first comment of the section ("Open 1").',
    usual:
      'Read the table persona by persona; approve it, or ask for changes and say which cell should change.',
    controls: [
      ...PORTAL_HEAD,
      {
        sel: `${SHOWN} [data-test="cv-answer-undo"]`,
        label: 'Undo',
        does: 'Takes the request for changes back, at once. The comment it opened stays.',
        next: 'The section reads "Not approved yet" again, with Request changes and Approve section. The agency is told.',
      },
      {
        ...APPROVE,
        does: 'Approves the matrix after all, at once; it replaces the request for changes.',
      },
      COMMENTS('Here one: what Vera wrote when she asked for changes.'),
    ],
    notShown: [
      'Requested by a colleague: "Theo Client requested changes" with the date.',
      'Recorded by the agency for the client: "Changes requested · recorded by", the name of the agency\'s person and "(Catalyst) on your behalf" (04-12).',
      'Nothing in the matrix yet: "Nothing in the matrix yet."',
    ],
    read: [
      'packages/client-view/src/components/MatrixView.vue, AnswerBar.vue, CommentsBox.vue',
      'packages/client-view/src/locales/en.json (matrix, answer)',
      'apps/api/app/Modules/Strategy/Services/ClientAnswerService.php',
    ],
  },

  '04-09': {
    title: 'The concepts in the portal',
    seed: 'shared',
    signIn: VERA,
    url: (ids) => wave(ids, 'concepts', true),
    ready: `${SHOWN} [data-test="cv-overview"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-concepts-grid"] [data-test="cv-tile"] img`)
    },
    titleRow: PORTAL_ROW,
    who: WHO_CLIENT,
    what: 'The ideas for the videos of the market, one card each, as the agency sent them: the angle, the message, the hook, the key points, the call to action and the references. Each concept is approved on its own, or sent back with what should change. "Your approval" on the right counts them.',
    how: 'The wave (04-06) → Concepts in the row of parts; or Review on Home (04-05).',
    state:
      'Two concepts, both ticked by Ada. Vera approved concept 1, "The kettle race" ("Approved by you" with the date); concept 2, "The machine in the corridor", is "Awaiting your answer". "1 of 2 approved". No comment on either yet.',
    usual:
      'Read each concept; approve it, or ask for changes; use the comment bubbles to comment on the whole concept or on one picture.',
    controls: [
      ...PORTAL_HEAD,
      {
        sel: `${SHOWN} [data-test="cv-overview-jump"]`,
        label: '1. The kettle race',
        name: 'A concept in "Your approval"',
        does: 'Goes to that concept on the page. Beside it: its open comments and where it stands (Approved, Awaiting, Changes requested).',
        next: "The page scrolls to the concept's card.",
      },
      {
        sel: `${SHOWN} [data-test="cv-concept"] [data-test="cv-badge"][data-part="whole"]`,
        label: /^Comments on Whole concept/,
        name: 'The comment bubble of a concept',
        does: 'Comments on the whole concept; the number is how many are open.',
        next: "The concept's comments open, at a new comment on the whole concept.",
      },
      {
        sel: `${SHOWN} [data-test="cv-tile"]`,
        label: 'View picture 1 full size',
        name: 'A picture',
        does: 'Shows the picture large, with its comments beside it.',
        next: 'The picture opens over the page; Close or Escape closes it.',
        opens: {
          sel: '[data-test="cv-viewer"]',
          close: '[data-test="cv-viewer-close"]',
          what: 'the picture viewer',
        },
      },
      {
        sel: `${SHOWN} [data-test="cv-tiles"] [data-test="cv-badge"]`,
        label: /^Comments on Reference picture 1/,
        name: 'The comment bubble of a picture',
        does: 'Comments on this picture only.',
        next: "The concept's comments open, at a new comment on the picture.",
      },
      {
        sel: `${SHOWN} [data-test="cv-concept-link"]`,
        label: /^Kettle race, the timing/,
        name: 'Kettle race, the timing',
        does: 'A link the agency added for reference (moodboard.example.test, invented).',
        next: 'It opens in a new browser tab.',
      },
      {
        sel: `${SHOWN} [data-test="cv-answer-undo"]`,
        label: 'Undo',
        does: 'Takes the approval of concept 1 back, at once.',
        next: 'The concept is "Awaiting your answer" again. The agency is told.',
      },
      {
        sel: `${SHOWN} [data-test="cv-answer-negative"]`,
        label: 'Request changes',
        does: 'Asks for changes on this concept: a box opens under it, "What should change? (required)", with Cancel and Send.',
        next: 'After Send: "You requested changes" and "Catalyst is revising."; what you wrote opens the concept\'s comments. The agency is told.',
      },
      {
        sel: `${SHOWN} [data-test="cv-concept"] [data-test="cv-comments-toggle"]`,
        label: /^Comments\b/,
        name: 'Comments (on a concept)',
        does: 'The comments on the concept, grouped by part: the whole concept and each picture.',
        next: 'The comments open under the card.',
      },
      {
        sel: `${SHOWN} [data-test="cv-answer-approve"]`,
        label: 'Approve concept',
        does: 'Approves concept 2, at once, with no box to confirm.',
        next: '"Approved by you" with the date; "2 of 2 approved"; on Home the wave task is gone. The agency is told.',
      },
    ],
    also: [
      {
        sel: `${SHOWN} [data-test="cv-overview-jump"]`,
        name: '2. The machine in the corridor (in "Your approval")',
        does: 'Goes to concept 2.',
      },
      {
        sel: `${SHOWN} [data-test="cv-concept"] [data-test="cv-badge"], ${SHOWN} [data-test="cv-answer-negative"], ${SHOWN} [data-test="cv-concept"] [data-test="cv-comments-toggle"]`,
        name: "Concept 2's comment bubble, Request changes and Comments",
        does: 'The same as on concept 1.',
      },
    ],
    notShown: [
      'A concept sent back: "Changes requested" with the date, and "Catalyst is revising."; when the agency sends a new copy, it is "Awaiting your answer" again.',
      'Decided by the agency for the client: "Approved · recorded by", the name of the agency\'s person and "(Catalyst) on your behalf" (04-13).',
      'A newer copy sent while the page was open: "A newer version was sent while you were reading. It is shown now; what you typed is kept."',
      'No concept ticked yet: "No concepts have been put forward yet."',
    ],
    read: [
      'packages/client-view/src/components/ConceptsView.vue, ConceptCard.vue, ImageTiles.vue, ImageViewer.vue, CommentBadge.vue, AnswerBar.vue',
      'packages/client-view/src/locales/en.json (concepts, images, comments)',
      'apps/api/app/Modules/Portal/Services/SharedWaveView.php',
      'packages/client-view/tests/unit/views.spec.ts and states.spec.ts (test names)',
    ],
  },

  '04-10': {
    title: 'A comment and its answer',
    seed: 'shared',
    signIn: VERA,
    url: (ids) => wave(ids, 'usps'),
    ready: `${SHOWN} [data-test="cv-answer"]`,
    prepare: async (page) => {
      await press(page, `${SHOWN} [data-test="cv-section-answer"] [data-test="cv-comments-toggle"]`)
      await settle(
        page,
        `${SHOWN} [data-test="cv-section-answer"] [data-test="cv-thread"] [data-test="cv-comment"]`,
      )
    },
    parts: [
      {
        from: `${SHOWN} [data-test="cv-section-answer"]`,
        to: `${SHOWN} [data-test="cv-section-answer"]`,
        title: 'The answer and the comments, under the USPs',
      },
    ],
    scope: `${SHOWN} [data-test="cv-section-answer"]`,
    titleRow: PORTAL_ROW,
    who: "Every client person of the brand writes, replies and deletes their own comments; the person who started a thread resolves it (as does the agency). The agency's team reads and answers the same comments on the strategy page (04-11).",
    what: "Under every section and every concept, the client and the agency talk it over in threads. Each comment shows who wrote it; an answer from the agency carries the agency's name.",
    how: 'Any section of the wave (04-06) → Comments, under the answer.',
    state:
      'Vera asked: "Can "Full until lunch" be said safely? Some of our customers have lunch at two." Ada answered under it: "Yes: the videos only show eleven o\'clock, as the explainer says. We never name a later hour." Vera\'s own comment shows as "You"; Ada\'s answer shows as "Ada" with the agency\'s name, Catalyst. The thread is open.',
    usual:
      'Write in the box at the bottom and Send; answer a thread with Reply; once settled, Resolve it.',
    controls: [
      {
        sel: `${SHOWN} [data-test="cv-section-answer"] [data-test="cv-comments-toggle"]`,
        label: /^Comments\b/,
        name: 'Comments',
        does: 'Closes the comments again; the counts stay on the button.',
        next: 'Only the button is left.',
      },
      {
        sel: `${SHOWN} [data-test="cv-group-title"]`,
        label: 'Section',
        does: 'The part the comments are on (here the whole section; on a concept also each picture). Pressing it shows that part on the page.',
        next: 'The page scrolls to that part.',
      },
      {
        sel: `${SHOWN} [data-test="cv-comment-delete"]`,
        label: 'Delete',
        does: 'Deletes your own comment, after a question on the same line: "Delete this comment?" with Yes, delete and Cancel. With answers under it, it reads "This comment was deleted." and the answers stay.',
        next: 'The comment is gone, or marked deleted.',
        opens: {
          sel: `${SHOWN} [data-test="cv-delete-confirm"]`,
          close: `${SHOWN} [data-test="cv-delete-no"]`,
          what: 'the question "Delete this comment?"',
          destructive: true,
        },
      },
      {
        sel: `${SHOWN} [data-test="cv-thread-reply"]`,
        label: 'Reply',
        does: 'Answers in this thread: a box "Write a reply…" opens under it, with Cancel and Send.',
        next: 'The reply is listed under the last one; the agency is told.',
      },
      {
        sel: `${SHOWN} [data-test="cv-thread-resolve"]`,
        label: 'Resolve',
        does: 'Marks the thread settled. Offered to the person who started it (and to the agency).',
        next: 'The thread moves under "Resolved 1", folded; Reopen brings it back.',
      },
      {
        sel: `${SHOWN} [data-test="cv-composer-input"]`,
        label: /^new comment$/i,
        name: 'New comment',
        does: 'A new comment on the section, at most 4000 characters ("0 / 4000" counts them).',
        next: 'Send can be pressed once something is typed.',
      },
      {
        sel: `${SHOWN} [data-test="cv-composer-send"]`,
        label: 'Send',
        does: 'Posts the comment as a new thread. Shut while the box is empty.',
        next: 'The thread is listed with "You" and the date; the agency is told.',
      },
    ],
    also: [
      ...PORTAL_HEAD_ALSO,
      {
        sel: `${SHOWN} [data-test="cv-answer-negative"], ${SHOWN} [data-test="cv-answer-approve"]`,
        name: 'Request changes and Approve section',
        does: 'The answer to the section, as on 04-06.',
      },
    ],
    notShown: [
      'Your own comment with no answer yet: Edit beside Delete; once edited it reads "edited".',
      'A comment whose text the agency removed: "Removed by the agency."',
      'Something new since your last visit: "New" on the comment and on the Comments button. The client gets no e-mail about an answer.',
      'Too many in a short time: "Too many comments in a short time. Wait a moment."',
    ],
    read: [
      'packages/client-view/src/components/CommentsBox.vue, CommentThread.vue',
      'packages/client-view/src/locales/en.json (comments)',
      'apps/api/app/Modules/Strategy/Services/ClientCommentView.php',
      'Strategy/Services/ClientCommentService.php',
      'apps/api/app/Modules/Portal/Http/Controllers/PortalCommentController.php',
    ],
  },

  '04-11': {
    title: "The client's answer on the strategy page",
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/matrix`,
    ready: '[data-test="section-client-strip"] [data-test="client-standing"]',
    prepare: async (page) => {
      await press(page, '[data-test="section-client-strip"] [data-test="standing-history-toggle"]')
      await press(page, '[data-test="section-client-strip"] [data-test="cv-comments-toggle"]')
      await settle(page, '[data-test="section-client-strip"] [data-test="standing-history-row"]')
      await settle(page, '[data-test="section-client-strip"] [data-test="cv-thread"]')
    },
    parts: [
      {
        from: '[data-test="section-client-strip"]',
        to: '[data-test="section-client-strip"]',
        title: "The client's strip, above the matrix",
      },
    ],
    scope: '[data-test="section-client-strip"]',
    titleRow: ['[data-test="agency-page-header"]'],
    who: "Every member of the agency's team who may open the strategy reads, comments and replies. Record on the client's behalf: an admin or a manager. Remove text: an admin only.",
    what: "Above the USPs, the personas and the matrix, a strip shows the client's answer to that section, its history, and the comments the client and the agency write on it; the agency's comments are visible to the client. (On the concepts, each card has the same.)",
    how: 'Strategy & Scripts → USPs, Personas or Messaging matrix: the strip "Client\'s answer to this section" at the top.',
    state:
      'Slovakia\'s matrix: Vera Client asked for changes ("Changes requested", the date and her name), with her reason under it; the history (open) lists that one answer. Her reason is also the first comment of the thread, which Ada has not answered yet.',
    usual:
      'Read the answer and its reason; answer in the thread with Reply; change the matrix (03-08); Resolve the thread once the change is made.',
    controls: [
      {
        sel: '[data-test="section-record"]',
        label: "Record on the client's behalf",
        does: "Writes down the client's answer when it came by phone or in a meeting.",
        next: 'A box opens (04-12).',
        who: 'An admin or a manager.',
        opens: {
          sel: '[data-test="section-behalf-dialog"] .v-card',
          what: 'the box "Record on the client\'s behalf" (04-12)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="standing-history-toggle"]',
        label: 'Hide history',
        does: 'Shows or hides every answer given to this section, newest first: approvals, requests for changes, undos, and those recorded by the agency, with who and when.',
        next: 'The list folds away; the button reads "Show history".',
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-comments-toggle"]',
        label: /^Comments\b/,
        name: 'Comments',
        does: 'The comments on this section, the same the client sees in the portal (04-10). "Visible to the client" says so.',
        next: 'The comments fold away.',
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-group-title"]',
        label: 'Section',
        does: 'The part the comments are on; pressing it shows that part on the page.',
        next: 'The page scrolls to it.',
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-comment-remove-text"]',
        label: 'Remove text',
        does: 'Takes the words of a client\'s comment away, after a question on the same line ("Remove the text of this comment? The comment stays, marked as removed."), for words that should not stay. The client then sees "Removed by the agency.".',
        next: 'The comment stays, marked as removed.',
        who: 'An admin only.',
        opens: {
          sel: '[data-test="section-client-strip"] [data-test="cv-remove-confirm"]',
          close: '[data-test="section-client-strip"] [data-test="cv-remove-no"]',
          what: 'the question "Remove the text of this comment?"',
          destructive: true,
        },
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-thread-reply"]',
        label: 'Reply',
        does: 'Answers the client in this thread: "Write a reply…", with Cancel and Send.',
        next: 'The reply is listed under your name; in the portal it shows with the agency\'s name (04-10). The client gets no e-mail: "New" shows on their next visit.',
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-thread-resolve"]',
        label: 'Resolve',
        does: 'Marks the thread settled, for the client too.',
        next: 'The thread moves under "Resolved 1"; Reopen brings it back.',
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-composer-input"]',
        label: /^new comment$/i,
        name: 'New comment',
        does: 'A new comment on the section, visible to the client, at most 4000 characters.',
        next: 'Send can be pressed once something is typed.',
      },
      {
        sel: '[data-test="section-client-strip"] [data-test="cv-composer-send"]',
        label: 'Send',
        does: 'Posts the comment as a new thread. Shut while the box is empty.',
        next: 'The thread is listed with your name; the client sees it in the portal.',
      },
    ],
    also: [
      {
        sel: '[data-test="strategy-back"]',
        name: 'Back to wave (the arrow)',
        does: 'Back to the wave page (02-06).',
      },
      {
        sel: '[data-test="strategy-preview-btn"]',
        name: 'Preview as client',
        does: 'The wave as the client sees it (04-04).',
      },
      {
        sel: '[data-test="strategy-share-btn"]',
        name: 'Share with client',
        does: 'The sheet of what is shared (04-01).',
        opens: {
          sel: '[data-test="client-share-sheet"]',
          what: 'the share sheet (04-01)',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'No answer yet: "No answer from the client yet".',
      'Recorded by the agency: "Recorded on the client\'s behalf by" and the name, with "said by …" and the reason.',
      'Changed after an approval: "Approved · changed since approval" beside the title.',
      'A staff member: no "Record on the client\'s behalf"; a manager: no "Remove text".',
    ],
    read: [
      'apps/main/src/modules/strategy/components/SectionClientStrip.vue',
      'strategy/client/ClientStanding.vue, standing.ts, agencyComments.ts',
      'packages/client-view/src/components/CommentsBox.vue, CommentThread.vue',
      'core/i18n/locales/en/app.json (app.strategy.standing, app.strategy.behalf)',
      'apps/api/app/Modules/Strategy/Http/Controllers/ClientCommentController.php',
      'Strategy/Services/ClientCommentView.php (can_remove_text)',
      'Strategy/Services/ClientActivityNotifier.php',
    ],
  },

  '04-12': {
    title: "Recording a section's answer for the client",
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="section-client-strip"] [data-test="section-record"]',
    prepare: async (page) => {
      await press(page, '[data-test="section-client-strip"] [data-test="section-record"]')
      await settle(page, '[data-test="section-behalf-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="section-behalf-dialog"]',
    who: 'An admin or a manager of the agency.',
    what: "When the client answers by phone, in a meeting or by e-mail, the agency writes the answer down here, with why it is recording it and, if wished, who at the client said it. It shows to the client as recorded by the agency on their behalf. A section's answer is for information only: it locks and completes nothing.",
    how: 'USPs, Personas or Messaging matrix (04-11) → "Record on the client\'s behalf" in the strip.',
    state:
      'Opened on the USPs, which the client has not answered yet. "Approved" is chosen, as the box opens; nothing is typed and nothing is saved.',
    usual:
      'Choose what the client said, write the reason (for example "Approved by phone on 3 May"), add the name if known, Save.',
    controls: [
      {
        sel: '[data-test="section-behalf-approved"]',
        label: 'Approved',
        does: 'The client approved the section.',
        next: 'Chosen (as here).',
      },
      {
        sel: '[data-test="section-behalf-changes_requested"]',
        label: 'Changes requested',
        does: 'The client asked for changes.',
        next: 'A field "Comment" appears for what the client asked to change; it is needed.',
      },
      {
        sel: '[data-test="section-behalf-reason"]',
        label: 'Why you are recording this',
        does: 'Why the agency records the answer, at most 500 characters; needed.',
        next: 'Kept with the answer, in the history. Without it, Save does not go ahead.',
      },
      {
        sel: '[data-test="section-behalf-name"]',
        label: 'Who at the client said it (optional)',
        does: 'The name of the person at the client, if known.',
        next: 'Shown in the history: "said by …".',
      },
      {
        sel: '[data-test="section-behalf-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is saved. A click outside the box does not close it.',
        next: 'The strategy page, as before.',
      },
      {
        sel: '[data-test="section-behalf-save"]',
        label: 'Save',
        does: 'Records the answer. Nobody is told: the agency wrote it itself.',
        next: "The strip shows the answer as recorded on the client's behalf by you, with the reason; the client sees it as recorded by the agency on their behalf.",
      },
    ],
    notShown: [
      'Save without the reason: the field reads "This field is required." (as does "Comment", left empty when changes are asked for).',
      'Changes requested: the field "Comment" (at most 4000 characters), which becomes a comment in the section\'s thread.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/SectionBehalfDialog.vue',
      'core/i18n/locales/en/app.json (app.strategy.behalf)',
      'apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (section)',
      'strategy/pages/StrategyPage.vue (canDecide)',
    ],
  },

  '04-13': {
    title: "Recording a concept's decision for the client",
    seed: 'shared',
    signIn: ADA,
    url: (ids) => `${base(ids)}/concepts`,
    ready: '[data-test="concepts-banner"]',
    prepare: async (page) => {
      await press(page, `${CARD_2} [data-test="concept-menu"]`)
      await page
        .locator('[data-test="concept-menu-decide"]')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await press(page, '[data-test="concept-menu-decide"]')
      await settle(page, '[data-test="concept-decision-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="concept-decision-dialog"]',
    who: 'An admin or a manager of the agency.',
    what: "When the client decides on a concept outside the portal, the agency records the decision here. Unlike a section's answer, it counts: the concept becomes Approved or Changes requested, as if the client had pressed the button, and the step is complete once every concept is approved.",
    how: 'Concepts (03-11) → the menu of a concept (…) → "Record on the client\'s behalf"; or the same button in the line above the concepts ("1 of 2 approved · 1 awaiting client · 0 changes requested"), which first asks which concept.',
    state:
      'Opened for concept 2, "The machine in the corridor", which waits for the client ("2 · The machine in the corridor"). "Approved" is chosen, as the box opens; nothing is saved. Under the fields, in red, what is still missing before Save: "Write why you are recording this answer."; it goes once a reason is written.',
    usual: "Choose the decision, write why you are recording it, and the client's name; Save.",
    controls: [
      {
        sel: '[data-test="concept-decision-approved"]',
        label: 'Approved',
        does: 'The client approved the concept.',
        next: 'Chosen (as here); the last field is "Note (optional)".',
      },
      {
        sel: '[data-test="concept-decision-changes"]',
        label: 'Changes requested',
        does: 'The client asked for changes.',
        next: 'The last field becomes "What should change", which is needed.',
      },
      {
        sel: '[data-test="concept-decision-reason"]',
        label: 'Why you are recording this',
        does: 'Why the agency records the decision, at most 500 characters; needed. Kept in the record.',
        next: 'Shown with the decision in the history.',
      },
      {
        sel: '[data-test="concept-decision-name"]',
        label: 'Who at the client said it (optional)',
        does: 'The name of the person at the client.',
        next: 'Shown with the decision.',
      },
      {
        sel: '[data-test="concept-decision-note-field"]',
        label: 'Note (optional)',
        does: 'A note on the approval.',
        next: 'Shown on the card with the decision.',
      },
      {
        sel: '[data-test="concept-decision-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is saved. A click outside the box does not close it.',
        next: 'The concepts, as before.',
      },
      {
        sel: '[data-test="concept-decision-save"]',
        label: 'Save',
        does: 'Records the decision. "A new decision replaces the status. Earlier decisions stay in the record."',
        next: 'Concept 2 reads "Approved"; the line above reads "2 of 2 approved"; in the portal the client sees it recorded on their behalf, and Home has no wave task left.',
      },
    ],
    notShown: [
      'Changes requested with nothing written: the red line reads "Write why you are recording this answer and what the client asked to change."',
      'Save with what is needed missing: the field reads "This field is required."',
      'From the line above the concepts: a list "Concept" first, to choose which one.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ConceptDecisionDialog.vue',
      'strategy/components/ConceptsStep.vue (banner, menu)',
      'strategy/components/ConceptCard.vue (concept-menu-decide, concept-client)',
      'core/i18n/locales/en/app.json (app.strategy.concepts.decision, app.strategy.client)',
      'apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (concept)',
    ],
  },
}

export const README_04 = {
  before: [
    'The strategy of "Oatvane Spring" is written (stage 03): three USPs, three personas in Slovakia, the matrix and two concepts.',
    "Oatvane's people have access to the portal (stage 01): Vera Client has signed in; Theo Client and Una Client are invited; Ivo Client's access is removed.",
    'Strategy & Scripts and the client portal are turned on for the agency. Without them, the strategy has no "Share with client" and no "Preview as client".',
    "Sharing and notifying are for an admin or a manager; anyone of the agency's team previews, reads the client's answers and comments.",
  ],
  next: [
    'Sharing tells nobody: the portal shows a shared part from the client\'s next click. The client hears of it only by Notify client (04-03): one e-mail, "There is new work for Oatvane to look at on Catalyst", to everyone with access.',
    'Each answer and each comment by a client person tells the agency: a line in the bell (00-01) for the people of the agency who made the wave, shared that part or wrote in that thread, and an e-mail "New activity from Oatvane on Oatvane Spring", at most one per person and wave in 30 minutes. Nothing goes out by push. Answers the agency records itself (04-12, 04-13) tell nobody.',
    'An agency reply is not e-mailed to the client: the portal marks it "New" on their next visit.',
    'Concepts count: the concepts step is complete by itself once every concept of the market is approved. Answers to the USPs, the personas and the matrix are for information only: they lock and complete nothing.',
    'Next, stage 05: the creators and their scripts. Stage 06 shares them with the client in the same sheet (Creators, Scripts) and the client answers them in the same way.',
  ],
}
