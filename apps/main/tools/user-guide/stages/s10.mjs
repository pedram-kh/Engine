// Stage 10 of the picture user guide, "Seeing the whole wave, and AI drafts": its screens (BUILT) and its README's words. Format: see
// ../screens.mjs and PLAN.md §4. Built by stage 10's helper (batch C, 2026-12-16).
// - "signed" (10-01, 10-02): the Progress view of "Oatvane Spring" at the end of the story (stages 08 and 09: an agency round and a client
//   round). The pop-up of 10-02 is opened by a click and closed with the page; nothing is changed.
// - "ai" (10-03 to 10-13): the seeder's last step (Guide\GuideStage10): Pat set the AI limits; Ada asked the pretend AI (AI_PROVIDER=fake,
//   nothing sent anywhere; its answers written for the example by the seeder, ruling 2a of batch D) in the six places and accepted two drafts (a fourth USP; Mira's script 2). The box of
//   10-03 is cancelled. 10-04 asks once more on the USPs page, as Ada would: the guide runs no AI worker for the AI's own queue, so
//   that question waits, which is the picture; it is the last picture of the USPs page, as the box shows it from then on.
// - 10-12 and 10-13 (the admin app's AI limits, as Pat): held back by the stage 10 helper for two-step sign-in, which the admin app
//   asks of every platform admin; built since: Pat has it from the step "pool" (Guide\GuideStage08) and the run types his code.
import { ADA, PAT } from './people.mjs'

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
  await page.locator(sel).first().waitFor({ state: 'visible', timeout: 15_000 })
  await page.mouse.move(0, 0)
  await page.waitForTimeout(600)
}

const WHO_AI =
  "The agency's team: an admin, a manager or a staff member asks the AI and accepts or throws away its drafts. Only an admin or a manager sees how much of the month's AI budget is used. An editor never sees the strategy."

/** The top of every strategy page: back, the preview, the share sheet and the steps (numbered on 03-01; here under "Also"). */
const STRATEGY_ROW = ['[data-test="agency-page-header"]', '[data-test="strategy-stepper"]']
const STRATEGY_ALSO = [
  {
    sel: '[data-test="strategy-back"]',
    name: 'Back to wave',
    does: 'Back to the wave page (02-06).',
  },
  {
    sel: '[data-test="strategy-preview-btn"]',
    name: 'Preview as client',
    does: "The wave as Oatvane's people see it in the portal (04-04).",
  },
  {
    sel: '[data-test="strategy-share-btn"]',
    name: 'Share with client',
    does: 'The sheet that says which parts of the wave the client can see (04-01).',
  },
  {
    sel: '[data-test="strategy-stepper"] a',
    name: 'The steps (USPs to Scripts)',
    does: 'Each opens that step of the strategy (03-01).',
  },
]

/**
 * A picture cut to the middle column (the script editor's): its title strip is the page's heading row alone. With the steps as well, the
 * strip would be cut at the picture's width between two steps, step after step, to nothing (found in the probe of 2026-12-16).
 */
const HEAD_ROW = ['[data-test="agency-page-header"]']
const HEAD_ALSO = STRATEGY_ALSO.slice(0, 3)

/** The AI box, opened from a button "AI draft" (10-03 shows it); the run checks that it opens, then cancels it. */
const ASK = (sel, what, where) => ({
  sel,
  label: 'AI draft',
  does: `Asks the AI for ${what}. A box first says what is sent to the AI service and what never is (10-03).`,
  next: `The drafts appear ${where} after a minute or so; until then the box says it is waiting (10-04).`,
  opens: {
    sel: '[data-test="ai-ask-dialog"] .v-card',
    close: '[data-test="ai-ask-cancel"]',
    what: 'the AI box (10-03)',
    elsewhere: true,
  },
})

/**
 * The buttons of one draft card: the same on every kind of draft. `mark`: the accepted texts carry "From an AI draft" (concepts and
 * script texts only: AiConceptCard, ScriptTextColumns); `partial`: a field emptied in the draft is left out when it is accepted
 * (scripts and translations: "Accepting adds every part that has text here. Empty a field to leave it out."); `after`: what the page
 * shows once it is accepted.
 */
const CARD = (where, became, { mark = false, partial = false, after }) => [
  {
    sel: `${where} [data-test="ai-draft-edit"]`,
    label: 'Edit',
    does: 'Opens the draft to change its words before it is accepted, with Cancel and Save. Save keeps the change in the draft; nobody else sees it yet.',
    next: partial
      ? 'The draft shows "Edited". A part whose fields are emptied here is left out when the draft is accepted.'
      : 'The draft shows "Edited".',
  },
  {
    sel: `${where} [data-test="ai-draft-throw-away"]`,
    label: 'Throw away',
    does: 'Throws the draft away, at once and for good.',
    next: 'The card goes. Nothing else changes.',
  },
  {
    sel: `${where} [data-test="ai-draft-accept"]`,
    label: 'Accept',
    does: `Makes the draft ${became}, as if someone of the team had written it.${mark ? ' Its texts carry the mark "From an AI draft" (10-11) until somebody changes them.' : ''}`,
    next: after,
  },
]

/** The bar to decide several drafts at once (USPs, matrix, concepts). */
const BULK = [
  {
    sel: '[data-test="ai-choose-all"]',
    label: 'Choose all',
    does: 'Ticks every draft of the box (each card also has its own tick box).',
    next: 'The bar says how many are chosen, and the two buttons beside it can be used.',
  },
  {
    sel: '[data-test="ai-throw-chosen"]',
    label: 'Throw away chosen',
    does: 'Throws away the chosen drafts, after a question: "Throw away the chosen drafts?" They cannot be brought back.',
    next: 'Shut until a draft is chosen. Then a box asks first.',
  },
  {
    sel: '[data-test="ai-accept-chosen"]',
    label: 'Accept chosen',
    does: 'Accepts all the chosen drafts together, or none of them if one cannot be accepted (too long, or with an internal code).',
    next: 'Shut until a draft is chosen. Then the drafts become real items of the page.',
  },
]

export const BUILT_10 = {
  '10-01': {
    title: 'Progress: where the wave is',
    seed: 'signed',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}/waves/${ids.wave}/progress`,
    ready: '[data-test="progress-rail"] [data-test^="progress-step-"]',
    who: "The agency's team: an admin, a manager or a staff member. A staff member sees the same page; where the next thing to do is an admin's or a manager's, the bar says so. An editor does not see it.",
    what: "One picture of the whole wave: the steps from the strategy to the approved ads, where the wave is now, whose turn it is, and every round of changes, the agency's (inner curves) and the client's (outer curves).",
    how: 'Brand → the wave (02-06) → Progress.',
    state:
      'Oatvane Spring at the end of the story (stages 08 and 09): every step is done and the bar says "Every ad of this wave is approved by the client." Mira Novak is the wave\'s one agreed creator, so each step counts "1 of 1". Ada sent one of her ads back to Edna once (agency round 1, the inner curve from Agency review back to Editing), and Oatvane asked for one change (client round 1, the outer curve from Client review back to Editing). The strategy step has nothing left open: Ada marked its parts complete in stage 07, once Oatvane had approved.',
    usual:
      'Read the bar at the top first: while something waits, it names the next thing to do and has a button that opens the page for it. Then point at an "i" to read what happened in a round (10-02).',
    controls: [
      {
        sel: '[data-test="wave-progress-back"]',
        label: 'Back to the wave',
        does: 'Back to the wave page.',
        next: 'The wave page opens (02-06).',
      },
      {
        sel: '[data-test^="progress-info-agency-"]',
        label: 'i',
        name: 'Agency round 1 (the "i" of the inner curve)',
        does: 'An "i" on an inner curve: a round in which the agency sent ads back to the editor. Pointing at it, or pressing it, shows what happened in that round.',
        next: 'A pop-up tells the round, step by step (10-02). A click pins it; Escape or a click elsewhere closes it.',
      },
      {
        sel: '[data-test^="progress-info-client-"]',
        label: 'i',
        name: 'Client round 1 (the "i" of the outer curve)',
        does: 'An "i" on an outer curve: a round in which the client asked for changes on ads it reviewed.',
        next: 'A pop-up tells the round, step by step (10-02).',
      },
    ],
    notShown: [
      'While something waits: the bar reads "Next:" and what, for example "the client is reviewing 3 ads.", with a button such as "Open the batch"; other waiting things follow under "Also waiting:".',
      'Early in a wave: the steps not reached yet have a grey dot (the key under the card says so), the step the wave is at has an amber one, and no curve is drawn until a round of changes.',
      'More rounds than fit: the oldest are folded into "+ N earlier rounds", a button with the same kind of pop-up.',
      'A round still open: its curve and its "i" are amber, and the step says "Round 1 open" and whose turn it is.',
      'A staff member: the bar adds "An admin or a manager does this." where the next thing is theirs.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/WaveProgressPage.vue',
      'editing/progress/ProgressNextBar.vue',
      'editing/progress/ProgressRail.vue',
      'editing/progress/ProgressRoundInfo.vue',
      'editing/progress/ProgressRoundStory.vue',
      'editing/progress/progressView.ts and progressCurves.ts',
      'core/i18n/locales/en/app.json (app.editing.progress)',
      'apps/api/app/Modules/Editing/Progress/WaveProgressPicture.php',
    ],
  },

  '10-02': {
    title: 'Progress: what happened in a round',
    seed: 'signed',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}/waves/${ids.wave}/progress`,
    ready: '[data-test^="progress-info-client-"]',
    prepare: async (page) => {
      await press(page, '[data-test^="progress-info-client-"]')
      await settle(page, '[data-test^="progress-pop-client-"]')
    },
    parts: [
      {
        from: '[data-test="progress-rail"]',
        to: '[data-test="progress-rail"]',
        title: 'The steps, with the pop-up of client round 1',
      },
    ],
    scope: '[data-test="progress-rail"]',
    titleRow: ['[data-test="agency-page-header"]'],
    who: "The agency's team: an admin, a manager or a staff member.",
    what: 'The story of one round of changes, in the order it happened: who sent what back, when the editor uploaded new versions, and who approved them.',
    how: 'Progress (10-01) → point at an "i", or press it.',
    state:
      'Client round 1, pinned open by a click, "Closed": in sending 1 Oatvane approved two of Mira Novak\'s ads and asked for one change; the agency sent that ad to the editor; the editor uploaded a new version; the agency approved the fix and sent it again to the client (sending 2), all on the same day.',
    usual: 'Read it, then press the "i" again, or Escape, to close it.',
    controls: [
      {
        sel: '[data-test^="progress-info-client-"]',
        label: 'i',
        name: 'Client round 1 (the "i" of the outer curve)',
        does: 'The "i" pressed: its pop-up stays open while the mouse is elsewhere.',
        next: 'A second press, Escape, or a click elsewhere closes it. Only one pop-up is open at a time.',
      },
    ],
    also: [
      {
        sel: '[data-test^="progress-info-agency-"]',
        name: 'Agency round 1',
        does: 'The "i" of the inner curve, with its own pop-up (10-01).',
      },
      {
        sel: '[data-test="wave-progress-back"]',
        name: 'Back to the wave',
        does: 'Back to the wave page (02-06).',
      },
    ],
    notShown: [
      'A round still open: the pop-up ends with what is still to do ("Editor makes a new version", "Agency reviews the new version", "Send again to the client").',
      'Several earlier rounds folded: "+ N earlier rounds" opens one pop-up with all of them.',
    ],
    read: [
      'apps/main/src/modules/editing/progress/ProgressRoundInfo.vue',
      'editing/progress/ProgressRoundStory.vue',
      'editing/progress/ProgressRail.vue',
      'core/i18n/locales/en/app.json (app.editing.progress.event, .todo, .waiting)',
    ],
  },

  '10-03': {
    title: 'Asking the AI for drafts',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="usps-grid"] [data-test="usp-card"]',
    prepare: async (page) => {
      await press(page, '[data-test="ai-ask"]')
      await settle(page, '[data-test="ai-ask-dialog"] [data-test="ai-ask-used"]')
    },
    shot: 'screen',
    // The list of PDFs is checked with the box open: Escape (the run's usual start) would close the box itself.
    keepOpen: true,
    scope: '[data-test="ai-ask-dialog"]',
    who: WHO_AI,
    what: 'Before anything goes to the AI service, this box says what will be sent and what never is, and how much of the month\'s AI budget is used. Nothing is sent until "Ask" is pressed.',
    how: 'USPs (03-01) → AI draft. The matrix, the concepts and the scripts have the same button, and the same box with a list of their own.',
    state:
      'The box of the USPs, as it opens. Two drafts of USPs are still waiting from an earlier question, so it says they will be replaced. The last line says how much Catalyst has used of its AI budget this month, against the $50.00 per agency that Pat set (10-12).',
    usual: 'Read what is sent; pick a PDF of the brand if there is one worth reading; then Ask.',
    controls: [
      {
        sel: '[data-test="ai-ask-file"]',
        label: /^A PDF to read/,
        name: 'A PDF to read (optional)',
        does: "Picks one of the brand's PDFs for the AI to read as well. Only USPs offer this.",
        next: "A list of the brand's PDFs opens; the one picked goes to the AI service with the question.",
        opens: { sel: '.strategy-menu .v-list', what: 'the list of PDFs' },
      },
      {
        sel: '[data-test="ai-ask-dialog"] .ai-ask__upload',
        label: 'Upload a PDF',
        does: "Uploads a PDF from the computer and picks it. It is also kept with the brand's files.",
        next: 'The upload shows its progress; then the file is picked in the field beside it.',
      },
      {
        sel: '[data-test="ai-ask-cancel"]',
        label: 'Cancel',
        does: 'Closes the box. Nothing is sent and nothing is spent.',
        next: 'The page is as before.',
      },
      {
        sel: '[data-test="ai-ask-submit"]',
        label: 'Ask',
        does: 'Sends the question to the AI service, with what the list says.',
        next: 'The box closes and the drafts box says it is waiting (10-04); the drafts follow in a minute or so.',
      },
    ],
    notShown: [
      'No limit set by the platform team: "No spending limit is set yet, so no draft can be asked for. The platform team sets it." and Ask is shut.',
      'The month\'s budget used up: "This month\'s AI budget is used up. You can keep working by hand." with the date it starts again.',
      'Most of the budget used: "Most of this month\'s AI budget is used." under the list.',
      'A staff member: no line "Used this month".',
      'The section approved by the client: "The client approved this. Change it by hand if you need to." and Ask is shut.',
      "For a script and a translation the box also asks for the concept, the length or who speaks, and the product's name (10-08 to 10-10).",
    ],
    read: [
      'apps/main/src/modules/strategy/components/AiAskDialog.vue',
      'strategy/components/AiAskButton.vue',
      'strategy/components/AiProductField.vue',
      'strategy/aiLogic.ts',
      'core/i18n/locales/en/app.json (app.strategy.ai.ask, app.strategy.ai.why)',
      'apps/api/app/Modules/Ai/Http/Controllers/AiDraftController.php',
    ],
  },

  '10-05': {
    title: 'AI drafts of USPs',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="ai-box"] [data-test="ai-draft"]',
    parts: [
      {
        from: '[data-test="ai-box"]',
        to: '[data-test="ai-box"]',
        title: 'The AI drafts, under the USP cards',
      },
    ],
    scope: '[data-test="ai-box"]',
    titleRow: STRATEGY_ROW,
    who: WHO_AI,
    what: "The AI's drafts wait in a box of their own under the cards. Nobody sees them until someone of the team accepts one: then it becomes an ordinary USP card.",
    how: 'USPs (03-01) → AI draft → Ask (10-03). "AI drafts waiting below" above the cards leads here.',
    state:
      'The AI wrote three drafts; Ada accepted the first, which is now the fourth USP card, "The cup goes in the paper bin". Two drafts wait. The USPs are shared with Oatvane, so the box warns that accepting shows a USP to the client at once.',
    usual:
      'Read each draft; Edit it where the words are not right; Accept the good ones and throw away the rest.',
    controls: [
      ...BULK,
      {
        sel: '[data-test="ai-draft"] [data-test="ai-draft-choose"]',
        label: /^Choose the draft/,
        name: 'Choose this draft',
        does: 'Ticks this draft, to decide several together with the bar above.',
        next: 'The bar counts it.',
      },
      ...CARD('[data-test="ai-draft"]', 'a USP card', {
        after:
          'The card leaves the box and the USP is the last card of the row. The USPs are shared, so Oatvane sees it at once.',
      }),
    ],
    also: [
      {
        sel: '[data-test="ai-box"] [data-test="ai-draft"] button:not([data-guide-n]), [data-test="ai-box"] [data-test="ai-draft"] input:not([data-guide-n])',
        name: 'The second draft',
        does: 'The same tick box, Throw away, Edit and Accept.',
      },
      ...STRATEGY_ALSO,
    ],
    notShown: [
      'A draft longer than a USP may be: "Too long: shorten before accepting", and Accept is shut until it is edited.',
      'A draft that names a USP or a persona by its code: "Has an internal code: edit before accepting".',
      'The USPs changed after the drafts were written: "The USPs changed after this was written", with Ask again.',
      'The section approved by the client: "The client approved this. Change it by hand if you need to." and the drafts cannot be accepted.',
      'The AI could not write: a line says why (the service did not answer, it is busy, the answer could not be used), with Close.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/AiDraftBox.vue',
      'strategy/components/AiDraftCard.vue',
      'strategy/components/UspsStep.vue',
      'strategy/composables/useAiDrafts.ts',
      'core/i18n/locales/en/app.json (app.strategy.ai)',
      'apps/api/app/Modules/Ai/Drafting/AiDecisions.php',
      'apps/api/app/Modules/Ai/Drafting/UspDrafts.php',
    ],
  },

  '10-04': {
    title: 'Waiting for the AI',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/usps`,
    ready: '[data-test="ai-box"] [data-test="ai-draft"]',
    prepare: async (page) => {
      await press(page, '[data-test="ai-ask"]')
      await settle(page, '[data-test="ai-ask-dialog"] [data-test="ai-ask-used"]')
      await press(page, '[data-test="ai-ask-submit"]')
      await settle(page, '[data-test="ai-running"]')
    },
    parts: [
      {
        from: '[data-test="ai-box"]',
        to: '[data-test="ai-running"]',
        title: 'The drafts box, waiting',
      },
    ],
    scope: '[data-test="ai-running"]',
    titleRow: STRATEGY_ROW,
    who: WHO_AI,
    what: 'Once the question is sent, the drafts box says the AI is at work. Nothing has to stay open: the drafts will be here when they are written.',
    how: 'USPs → AI draft → Ask (10-03).',
    state:
      'Ada has just asked again on the USPs. The guide\'s own server runs no AI worker, so the question stays at "Waiting to start…"; on the real site the AI\'s worker takes it at once and the line turns to "Writing a draft…". The two drafts from the earlier question stay until the new ones replace them.',
    usual: 'Go on working, here or on another page; come back later.',
    controls: [],
    also: [
      {
        sel: '[data-test="ai-box"] [data-test="ai-bulk"]',
        name: 'The drafts still waiting, below',
        does: 'The two drafts of the earlier question, with Choose all, Throw away chosen and Accept chosen and their own buttons (10-05). They can still be decided; the new drafts replace those nobody has decided on.',
      },
      ...STRATEGY_ALSO,
    ],
    notShown: [
      'While it writes, the line reads "Writing a draft…", then "1 min so far" and on.',
      'If it fails, the line gives the reason instead (10-05 lists them).',
    ],
    read: [
      'apps/main/src/modules/strategy/components/AiRunning.vue',
      'strategy/components/AiDraftBox.vue',
      'strategy/composables/useAiDrafts.ts',
      'core/i18n/locales/en/app.json (app.strategy.ai.run)',
      'apps/api/app/Modules/Ai/Jobs/WriteAiDrafts.php',
    ],
  },

  '10-06': {
    title: 'AI drafts in the matrix',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/matrix`,
    ready: '[data-test="ai-box"] [data-test="ai-matrix"]',
    parts: [
      {
        from: '[data-test="ai-box"]',
        to: '[data-test="ai-box"]',
        title: 'The AI drafts, above the matrix',
      },
    ],
    scope: '[data-test="ai-box"]',
    titleRow: STRATEGY_ROW,
    who: WHO_AI,
    what: 'The AI writes only into empty cells of the matrix: a level and a message for each persona. The drafts stand in a table of their own above the real matrix; a filled cell is never touched.',
    how: 'Messaging matrix (03-08) → AI draft → Ask.',
    state:
      'The new USP "The cup goes in the paper bin" had no cells in Slovakia, so the AI drafted its three: one per persona. The matrix of Slovakia is shared with Oatvane, so the box warns that accepting shows a cell to the client at once.',
    usual:
      'Read the row; Edit a cell where the level or the words are not right; Accept, or Choose all and Accept chosen.',
    controls: [
      ...BULK,
      {
        sel: '[data-test="ai-matrix"] [data-test="ai-draft-choose"]',
        label: /^Choose the draft/,
        name: 'Choose this draft',
        does: 'Ticks this cell, to decide several together.',
        next: 'The bar counts it.',
      },
      ...CARD('[data-test="ai-matrix"]', 'the cell of the matrix', {
        after:
          'The cell is filled in the matrix below; a Priority or Support cell also becomes an angle of the persona. The matrix is shared, so Oatvane sees it at once.',
      }),
    ],
    also: [
      {
        sel: '[data-test="ai-matrix"] [data-test="ai-draft"] button:not([data-guide-n]), [data-test="ai-matrix"] [data-test="ai-draft"] input:not([data-guide-n])',
        name: 'The other two cells',
        does: 'The same tick box, Throw away, Edit and Accept.',
      },
      ...STRATEGY_ALSO,
    ],
    notShown: [
      'A market with nothing filled yet: the box offers "Let AI draft this matrix", with the USPs and personas it is ready to use.',
      'Every cell filled: asking is refused: "Nothing is empty here, so there is no place for a draft."',
      'Somebody filled a cell meanwhile: "Somebody filled this cell in the meantime. Nothing was changed."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/MatrixStep.vue',
      'strategy/components/AiDraftBox.vue',
      'strategy/components/AiDraftMatrix.vue',
      'strategy/components/AiDraftCard.vue',
      'apps/api/app/Modules/Ai/Drafting/MatrixDrafts.php',
    ],
  },

  '10-07': {
    title: 'AI drafts of concepts',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/concepts`,
    ready: '[data-test="ai-box"] [data-test="ai-draft"]',
    parts: [
      {
        from: '[data-test="ai-box"]',
        to: '[data-test="ai-box"]',
        title: 'The AI drafts, under the concepts',
      },
    ],
    repeats: [
      {
        sel: '[data-test="ai-box"] [data-test="ai-draft"]',
        keep: 2,
        say: 'The third draft, "The biscuit drawer stays shut" for SK3 "The desk starter", is left out of this picture: it has the same parts and buttons.',
      },
    ],
    scope: '[data-test="ai-box"]',
    titleRow: STRATEGY_ROW,
    who: WHO_AI,
    what: 'The AI writes three to six concepts for the market, each for one persona and built on its USPs. An accepted draft becomes a concept card marked "From an AI draft".',
    how: 'Concepts (03-11) → AI draft → Ask.',
    state:
      'Three concept drafts for Slovakia wait, one for each persona, under the two concepts Ada wrote.',
    usual: 'Read each; Edit; Accept the ones worth keeping. A market holds at most 30 concepts.',
    controls: [
      ...BULK,
      ...CARD('[data-test="ai-draft"]', 'a concept card of this market', {
        mark: true,
        after:
          'The card leaves the box and the concept is added to the market\'s concepts, marked "From an AI draft".',
      }),
    ],
    also: [
      {
        sel: '[data-test="ai-draft"] [data-test="ai-draft-choose"]',
        name: 'The tick box of each draft',
        does: 'Chooses it, to decide several together.',
      },
      {
        sel: '[data-test="ai-box"] [data-test="ai-draft"] button:not([data-guide-n])',
        name: 'The second draft',
        does: 'The same Throw away, Edit and Accept.',
      },
      ...STRATEGY_ALSO,
    ],
    notShown: [
      'The market full (30 concepts): "This market has the most concepts it can have. Archive one before you ask for drafts."',
      'No persona or no USP yet: "There is nothing to write concepts from yet."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ConceptsStep.vue',
      'strategy/components/AiConceptCard.vue',
      'strategy/components/AiCardShell.vue',
      'strategy/components/ConceptCard.vue',
      'apps/api/app/Modules/Ai/Drafting/ConceptDrafts.php',
    ],
  },

  '10-08': {
    title: 'An AI draft of a new script',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?draft=${ids.slot}`,
    ready: '[data-test="ai-new-script"] [data-test="ai-draft"]',
    parts: [
      {
        from: '[data-test="ai-new-script"]',
        to: '[data-test="ai-new-script"] [data-test="ai-hooks"]',
        title: "The list of scripts, and the hooks of the draft of Mira Novak's next script",
      },
      {
        from: '[data-test="ai-new-script"] [data-test="ai-lines"]',
        to: '[data-test="ai-new-script"]',
        title: 'The lines of the draft, and its buttons',
      },
    ],
    scope: '[data-test="ai-new-script"]',
    titleRow: STRATEGY_ROW,
    who: WHO_AI,
    what: 'A whole script, hooks and lines, written by the AI from a concept for one creator. There is no new script until the draft is accepted; then it opens as a Draft, like one started by hand.',
    how: 'Scripts → "AI draft" under the creator\'s name in the list on the left: this page opens; its own "AI draft" opens the box, which asks for the concept, the length and the product\'s name → Ask.',
    state:
      'Mira Novak has two live scripts: Script 1, approved by Oatvane (version 1), and Script 2, a Draft made from an earlier AI draft (10-09). Ada asked for a third, of 15 seconds, from the concept "The kettle race"; its draft waits, with three hooks and three lines. Lena Varga and Nina Holub, who were not selected, are still listed with no script.',
    usual:
      'Read the draft; Edit it, emptying any hook or line you do not want; Accept. The script then opens to be finished by hand.',
    controls: [
      {
        sel: '[data-test^="rail-ai-"]',
        label: 'AI draft',
        does: "Under each creator's name: opens this page, a new script from an AI draft for that creator. Before anything is asked, the page explains the draft and has its own AI draft, which opens the box that asks for the concept, the length and the product's name and says what is sent (as 10-03). A draft that waits is shown here.",
        next: 'This page opens for that creator.',
      },
      {
        sel: '[data-test="ai-new-back"]',
        label: 'Back to the scripts',
        does: 'Leaves the draft where it is and goes back to the script editor.',
        next: 'The scripts open; the draft waits under the same button.',
      },
      ...CARD('[data-test="ai-new-script"]', 'a new script of this creator', {
        mark: true,
        partial: true,
        after: 'The new script opens in the editor as a Draft, to be finished by hand.',
      }),
    ],
    also: [
      {
        sel: '[data-test="scripts-rail"] button:not([data-guide-n]), [data-test="scripts-archived-open"]',
        name: 'The list of scripts',
        does: "Each creator of Slovakia with their scripts, Add script and AI draft, and Archived scripts, as on 05-06. Lena Varga's and Nina Holub's AI draft are the same as Mira's.",
      },
      {
        sel: '[data-test="notes-panel"]',
        name: 'Notes',
        does: "The internal notes on this market's scripts (as 03-14).",
      },
      ...STRATEGY_ALSO,
    ],
    notShown: [
      'Before asking: the page says "The AI writes hooks and lines from a concept you pick. You read and change the draft before it becomes a script." with AI draft under it.',
      'A creator with three live scripts, the most there may be: the page says why, and its AI draft is shut.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/AiNewScript.vue',
      'strategy/components/AiScriptDraft.vue',
      'strategy/components/ScriptsStep.vue',
      'strategy/components/ScriptsRail.vue',
      'apps/api/app/Modules/Ai/Drafting/ScriptDrafts.php',
    ],
  },

  '10-09': {
    title: "AI drafts for a script's empty parts",
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.s10_script}`,
    ready: '[data-test="ai-box"][data-kind="scripts"] [data-test="ai-draft"]',
    parts: [
      {
        from: '[data-test="ai-script-section"]',
        to: '[data-test="ai-box"][data-kind="scripts"]',
        title: 'The AI lines under the brief, and the draft for the empty hook',
      },
    ],
    scope: '[data-test="ai-box"][data-kind="scripts"]',
    titleRow: HEAD_ROW,
    who: WHO_AI,
    what: 'For a script still in Draft, the AI writes only what is empty: a hook or a line nobody has written. What is written stays as it is.',
    how: 'Scripts → a script in Draft → "Empty hooks and lines", under the brief → AI draft → Ask.',
    state:
      'Mira Novak\'s Script 2, made from an AI draft (10-08): Ada emptied hook C in that draft before she accepted it, so hook C is empty ("Empty hooks and lines: 1") and the AI drafted it. Its Slovak is empty too ("Empty texts in Slovak: 8"; 10-10).',
    usual: 'Read the draft; Edit; Accept.',
    controls: [
      ASK('[data-test="ai-parts-ask"]', 'drafts of the empty hooks and lines', 'here'),
      ASK(
        '[data-test="ai-texts-ask"]',
        'a translation of the texts still empty in Slovak (10-10)',
        'under this box',
      ),
      ...CARD('[data-test="ai-box"][data-kind="scripts"]', 'hook C of the script', {
        mark: true,
        partial: true,
        after: 'Hook C is filled in the script below, and the line "Empty hooks and lines" goes.',
      }),
    ],
    also: [...HEAD_ALSO],
    notShown: [
      'A script past Draft: "This script is no longer a draft, so nothing can be added to it. Move it back to Draft first."',
      'Somebody wrote in the same place meanwhile: "Somebody wrote here in the meantime" on that part, with Leave this out.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/AiScriptSection.vue',
      'strategy/components/AiScriptDraft.vue',
      'strategy/components/ScriptEditor.vue',
      'apps/api/app/Modules/Ai/Drafting/ScriptDrafts.php',
    ],
  },

  '10-10': {
    title: 'An AI translation of a script',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.s10_script}`,
    ready: '[data-test="ai-box"][data-kind="translation"] [data-test="ai-draft"]',
    parts: [
      {
        from: '[data-test="ai-box"][data-kind="translation"]',
        to: '[data-test="ai-box"][data-kind="translation"]',
        title: 'The draft of the Slovak texts',
      },
    ],
    scope: '[data-test="ai-box"][data-kind="translation"]',
    titleRow: HEAD_ROW,
    who: WHO_AI,
    what: "The AI translates the script's English texts into the market's language, only where that language is still empty. The draft shows each text beside its English.",
    how: 'Scripts → a script → the language switch on both → "Empty texts in Slovak" → AI draft → say who speaks → Ask.',
    state: "Mira Novak's script 2 has no Slovak yet; the AI's Slovak draft waits.",
    usual: 'Read each text against its English; Edit; Accept.',
    controls: [
      ...CARD('[data-test="ai-box"][data-kind="translation"]', 'the Slovak texts of the script', {
        mark: true,
        partial: true,
        after: 'The Slovak boxes of the script are filled, each marked "From an AI draft".',
      }),
    ],
    also: [...HEAD_ALSO],
    notShown: [
      'A number of the English missing in the translation: "A number from the English text is missing here."',
      'An on-screen line shortened much: "Check this on-screen line: much was left out to keep it short."',
      'Texts that came from an AI translation and nobody changed: "Translate again" offers a new translation of them only.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/AiScriptSection.vue',
      'strategy/components/AiTranslationDraft.vue',
      'apps/api/app/Modules/Ai/Drafting/TranslationDrafts.php',
    ],
  },

  '10-11': {
    title: 'The mark "From an AI draft"',
    seed: 'ai',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.s10_script}`,
    ready: '[data-test^="script-hook-"][data-letter="A"] [data-test$="-en-ai"]',
    parts: [
      {
        from: '[data-test^="script-hook-"][data-letter="A"]',
        to: '[data-test^="script-hook-"][data-letter="A"]',
        title: 'Hook A of a script made from an AI draft',
      },
    ],
    scope: '[data-test^="script-hook-"][data-letter="A"]',
    titleRow: HEAD_ROW,
    who: "The agency's team: an admin, a manager or a staff member. The client never sees the mark: the portal shows the text alone.",
    what: 'A text that came from an accepted AI draft says so beside its language, until somebody changes it.',
    how: 'Scripts → a script made from an AI draft (10-08). Concept cards made from a draft carry the same mark.',
    state:
      "Hook A of Mira Novak's script 2: its English texts are the AI's, unchanged, so the audio hook and the overlay each carry the mark (the first is numbered; the second is the same).",
    usual: 'Read and change the text as any other; the mark goes with the first change.',
    controls: [
      {
        sel: '[data-test^="script-hook-"][data-letter="A"] [data-test$="-en-ai"]',
        label: 'From an AI draft',
        does: 'Says the text came from an AI draft. Pointing at it: "This text came from an AI draft. The mark goes when somebody changes the text."',
        next: 'Nothing to press. It goes when the text is changed.',
      },
    ],
    also: [
      {
        sel: '[data-test^="script-hook-"][data-letter="A"]',
        name: 'Hook A',
        does: 'The same controls as any hook of the script editor (05-06).',
      },
      ...HEAD_ALSO,
    ],
    notShown: ['A text changed by a person: no mark.'],
    read: [
      'apps/main/src/modules/strategy/components/ScriptTextColumns.vue',
      'strategy/components/ScriptHookCard.vue',
      'strategy/components/ConceptCard.vue',
      'apps/api/app/Modules/Ai/Drafting/ScriptDrafts.php',
      'packages/client-view and apps/portal (searched: no AI mark there)',
    ],
  },
}

/** 10-12 and 10-13, the admin app's AI limits, as Pat (added to BUILT_10 below, after the agency's screens). */
const ADMIN_10 = {
  '10-12': {
    title: 'AI limits',
    seed: 'ai',
    signIn: PAT,
    url: () => '/ai-limits',
    ready: '[data-testid="admin-ai-limit-platform"]',
    // The page's own section only: the admin app's side menu and top bar are explained in no guide (no reader's guide has the admin).
    parts: [
      {
        from: '[data-testid="admin-ai-limits"]',
        to: '[data-testid="admin-ai-limits"]',
        left: '[data-testid="admin-ai-limits"]',
      },
    ],
    scope: '[data-testid="admin-ai-limits"]',
    who: 'The platform admin only.',
    what: 'How much AI drafts may cost: for the whole platform per month, for each agency per month, and for one draft. Until each is set, no draft can be asked for anywhere.',
    how: 'Admin app → AI limits in the side menu.',
    state:
      'Pat set the three limits: $250.00 for the platform, $50.00 per agency, $0.50 per draft. Catalyst has used a few cents on its drafts and follows the default.',
    usual: 'Set the three limits once; change them with a reason when needed.',
    controls: [
      {
        sel: '[data-testid="admin-ai-limit-change-platform"]',
        label: 'Change',
        does: "Changes the platform's monthly limit, with a reason that is kept.",
        next: 'A box asks for the amount and the reason (10-13).',
      },
      {
        sel: '[data-testid="admin-ai-limit-change-agency_default"]',
        label: 'Change',
        does: 'Changes the default per agency.',
        next: 'The same box.',
      },
      {
        sel: '[data-testid="admin-ai-limit-change-run"]',
        label: 'Change',
        does: 'Changes the most one draft may cost.',
        next: 'The same box.',
      },
      {
        sel: '[data-testid="admin-ai-limit-add-agency"]',
        label: 'Set an amount for one agency',
        does: 'Gives one agency an amount of its own, instead of the default.',
        next: 'The same box, with a field to find the agency.',
      },
      {
        sel: '[data-testid="admin-ai-limit-agency-change"]',
        label: 'Set',
        does: "Sets this agency's own amount.",
        next: 'The box opens with the agency named (10-13).',
      },
    ],
    notShown: [
      'Nothing set: "No AI run is possible until a limit is set."',
      'An agency with its own amount: Change and Remove on its row.',
    ],
    read: [
      'apps/admin/src/modules/ai-limits/pages/AiLimitsPage.vue',
      'apps/admin/src/core/i18n/locales/en/ai.json',
      'apps/api/app/Modules/Ai/Http/Controllers/AdminAiLimitController.php',
      'apps/api/app/Modules/Ai/Services/AiLimits.php',
    ],
  },

  '10-13': {
    title: "Setting an agency's AI limit",
    seed: 'ai',
    signIn: PAT,
    url: () => '/ai-limits',
    ready: '[data-testid="admin-ai-limit-agency-change"]',
    prepare: async (page) => {
      await press(page, '[data-testid="admin-ai-limit-agency-change"]')
      await settle(page, '[data-testid="admin-ai-limit-dialog"]')
    },
    shot: 'screen',
    scope: '[data-testid="admin-ai-limit-dialog"]',
    who: 'The platform admin only.',
    what: 'The box to set or change a limit: the amount in US dollars and the reason, which is kept.',
    how: 'AI limits (10-12) → Set or Change on a row.',
    state:
      "The box for Catalyst's own amount, as it opens: the amount in force ($50.00) is filled in, no reason is typed. It is cancelled.",
    usual: 'Type the amount and the reason; Save.',
    controls: [
      {
        sel: '[data-testid="admin-ai-limit-amount"]',
        label: /^Amount in US dollars/,
        name: 'Amount in US dollars',
        does: 'The amount. 0 means that no AI run is possible.',
        next: 'A wrong amount says "Enter an amount such as 250 or 0.50."',
      },
      {
        sel: '[data-testid="admin-ai-limit-reason"]',
        label: /^Reason/,
        name: 'Reason',
        does: 'Why, at least 10 characters. It is kept in the audit log.',
        next: 'Save opens once there are 10 characters.',
      },
      {
        sel: '[data-testid="admin-ai-limit-dialog"] button:not([data-testid])',
        label: 'Cancel',
        does: 'Closes the box. Nothing is saved.',
        next: 'The page is as before.',
      },
      {
        sel: '[data-testid="admin-ai-limit-save"]',
        label: 'Save',
        does: 'Saves the amount.',
        next: 'The page shows it, and the change is listed under "Last changes".',
      },
    ],
    notShown: ['Remove: the box asks "Remove the own amount of Catalyst?" with a reason only.'],
    read: [
      'apps/admin/src/modules/ai-limits/pages/AiLimitsPage.vue',
      'apps/admin/src/core/i18n/locales/en/ai.json',
    ],
  },
}

/** Stage 10's README: what must be true before it (`before`) and what happens after it (`next`). */
Object.assign(BUILT_10, ADMIN_10)

export const README_10 = {
  before: [
    "Progress (10-01, 10-02) draws every round of a wave: it is fullest at the end, after the editing (stage 08) and the client's review (stage 09).",
    'AI drafts need the feature switched on, and the three AI limits set by the platform admin in the admin app (10-12): until then nobody can ask. The guide uses a pretend AI service that sends nothing anywhere: its drafts here were written for the example beforehand, as the real service would write them.',
    'Every member of the team but an editor can ask the AI and decide on its drafts; only an admin or a manager sees how much of the budget is used.',
  ],
  next: [
    'An accepted draft becomes an ordinary USP, matrix cell, concept or script, changed as any other. Where that section is already shared with the client, the client sees it at once; the box says so before.',
    'A draft nobody decides on waits in its box until somebody accepts it or throws it away, or a new question replaces it.',
    "Every question counts against the agency's monthly amount and the platform's; once one is used up, the box says so until the next month (10-03).",
  ],
}
