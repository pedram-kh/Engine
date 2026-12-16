// Stage 06 of the picture user guide, "The client approves creators and scripts": its screens (BUILT) and its README's words. Format:
// see ../screens.mjs and PLAN.md §4. The example is at the seeder's step "decisions" (Guide\GuideStage06::stepDecisions): Ada has
// switched on Creators and Scripts for Slovakia, put forward the market's creators (Mira Novak, then Lena Varga, who joined the wave in
// stage 05) and sent Mira's Script 1 to Oatvane (version 1). Vera Client has answered nothing yet. Nothing here answers, records or
// sends anything: the portal's buttons are photographed, never pressed, and the agency's two boxes are opened and cancelled (stage 07's
// step "handoff" is where Vera first answers).
import { ADA, VERA } from './people.mjs'

/** The wave in the portal, at one section of the market Slovakia. */
const wave = (ids, section) =>
  `/b/${ids.portal_key}/w/${ids.wave}?section=${section}&market=${ids.market}`
/** The strategy pages of the example's wave (the agency's side). */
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

/** The part of the portal's wave page that is on screen (the page keeps a hidden copy of the section it comes from). */
const SHOWN = '[data-slot="shown"]'
/** The second creator's card in the portal (Lena Varga): the cards are listed in the order the creators joined the wave. */
const SECOND = `${SHOWN} [data-test="cv-creator-cards"] > li:nth-child(2)`

const WHO_CLIENT =
  "Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)"
const WHO_RECORD =
  'An admin or a manager of the agency. A staff member does not see "Record on the client\'s behalf"; an editor cannot open the strategy.'

/** The top of the portal's wave page: where you are, the six parts of the wave, and the market (as on 04-06). */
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
    does: 'USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("1 of 2 approved", "2 in total"). Creators and Scripts open the two pages of this stage.',
    next: 'That part opens on this page.',
  },
  {
    sel: '[data-test="cv-market"]',
    label: /Slovakia$/,
    name: 'SK Slovakia',
    does: 'The market whose creators and scripts are shown. A wave with several markets has a button for each.',
    next: "The page shows that market's creators and scripts.",
  },
]

export const BUILT_06 = {
  '06-01': {
    title: 'The creators in the portal',
    seed: 'decisions',
    signIn: VERA,
    url: (ids) => wave(ids, 'creators'),
    ready: `${SHOWN} [data-test="cv-creator"] [data-test="cv-answer"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-creator-cards"] [data-test="cv-creator"]`)
    },
    titleRow: PORTAL_ROW,
    who: WHO_CLIENT,
    what: 'The creators the agency puts forward for the market, one card each, with only what the client needs to choose: the slot code, the name, where they live, their language, their categories, the persona they would film for, and links to their earlier work. The client approves each creator on their own, or asks for another one; each card has its own comments.',
    how: 'Home → Review on the wave\'s task ("Approve … in Oatvane Spring", which counts the creators and scripts waiting for an answer, 04-05), then Creators in the row of parts.',
    state:
      'Ada has put forward Slovakia\'s two creators: Mira Novak (SK-C1, for the persona SK1 "The parent out of the door") and Lena Varga (SK-C2, for SK2 "The early shift worker"). Both cards read "Awaiting your approval". Neither has a photo (the initials show) nor links to earlier work ("No examples to show"), and nobody has commented yet ("Open 0").',
    usual:
      'Read each card; ask a question in its comments if needed; then Approve creator for each one you want, or Suggest another (with why) for one who does not fit.',
    controls: [
      ...PORTAL_HEAD,
      {
        sel: `${SHOWN} [data-test="cv-creator"] [data-test="cv-badge"][data-part="whole"]`,
        label: /^Comments on Creator\b/,
        name: 'The comment bubble of a creator',
        does: 'Comments on this creator; the number in it is how many are open.',
        next: "The creator's comments open, at a new comment.",
      },
      {
        sel: `${SHOWN} [data-test="cv-creator"] [data-test="cv-comments-toggle"]`,
        label: /^Comments\b/,
        name: 'Comments',
        does: 'The comments on this creator, written by you, your colleagues and the agency. "Open" counts the threads still open, "Resolved" those settled; "New" shows when something was written since your last visit. Here none yet.',
        next: 'The comments open under it, with a box for a new comment (as on 04-10); the same button closes them.',
      },
      {
        sel: `${SHOWN} [data-test="cv-creator"] [data-test="cv-answer-negative"]`,
        label: 'Suggest another',
        does: 'Asks the agency for another creator in this place. A box opens under the buttons: "Why another creator? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed).',
        next: 'After Send: "You asked for another creator" with the date, and "Catalyst is looking for another creator."; what you wrote opens the comments of the creator. The agency is told.',
      },
      {
        sel: `${SHOWN} [data-test="cv-creator"] [data-test="cv-answer-approve"]`,
        label: 'Approve creator',
        does: 'Approves this creator, at once, with no box to confirm.',
        next: '"Approved by you" with the date, Undo and Suggest another. The agency is told; on its campaign board the creator moves to Selected, as she has accepted the job.',
      },
    ],
    also: [
      {
        sel: `${SECOND} [data-test="cv-badge"], ${SECOND} [data-test="cv-comments-toggle"], ${SECOND} [data-test="cv-answer-negative"], ${SECOND} [data-test="cv-answer-approve"]`,
        name: "Lena Varga's comment bubble, Comments, Suggest another and Approve creator",
        does: "The same as on Mira Novak's card, for Lena.",
      },
    ],
    notShown: [
      'Approved: "Approved by you" (or by a colleague\'s name) with the date, Undo and Suggest another. Undo takes the answer back at once.',
      'Another creator asked for: "You asked for another creator" with the date, "Catalyst is looking for another creator.", Undo and Approve creator.',
      'Recorded by the agency for the client: "Approved · recorded by", the name of the agency\'s person and "(Catalyst) on your behalf", with the date (06-03).',
      'A creator with a photo: the photo instead of the initials; pressing it shows it large. Links to earlier work: up to three, each opening in a new tab.',
      'After the brief is sent to the creator (stage 07), the answer can no longer change: "This answer was locked when the agency sent the brief to the creator. It can no longer be changed."',
      'Nobody put forward yet: "No creators have been put forward yet."',
    ],
    read: [
      'apps/portal/src/pages/WavePage.vue',
      'packages/client-view/src/components/ClientWave.vue, CreatorsView.vue, CreatorCard.vue, AnswerBar.vue, CommentBadge.vue, CommentsBox.vue',
      'packages/client-view/src/locales/en.json (creators, answer)',
      'apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (creator), WaveCreatorBoardRules.php (reconcile)',
      'apps/api/app/Modules/Portal/Services/SharedWaveView.php (awaiting)',
      'packages/client-view/tests/unit/views.spec.ts and states.spec.ts (test names)',
    ],
  },

  '06-02': {
    title: 'The scripts in the portal',
    seed: 'decisions',
    signIn: VERA,
    url: (ids) => wave(ids, 'scripts'),
    ready: `${SHOWN} [data-test="cv-script"] [data-test="cv-answer"]`,
    prepare: async (page) => {
      await settle(page, `${SHOWN} [data-test="cv-script"] [data-test="cv-line"]`)
    },
    titleRow: PORTAL_ROW,
    parts: [
      {
        from: 'top',
        to: `${SHOWN} [data-test="cv-script-setting"]`,
        title:
          "The script's head and its answer, the scripts of the market, the angle and the setting",
      },
      {
        from: `${SHOWN} [data-test="cv-hook"]`,
        to: 'bottom',
        title: 'The hooks, the lines and the comments',
      },
    ],
    repeats: [
      {
        sel: `${SHOWN} [data-test="cv-hook"]`,
        keep: 2,
        say: 'Hook C is left out of this picture: it is drawn as Hooks A and B, with its own comment bubble.',
      },
      {
        sel: `${SHOWN} [data-test="cv-line"]`,
        keep: 2,
        say: 'Lines 4 and 5 are left out of this picture: they are drawn as lines 2 and 3, each with its own comment bubble; line 5 is marked "Call to action".',
      },
    ],
    who: WHO_CLIENT,
    what: "A creator's script exactly as the agency sent it: the brief line (the persona, the USPs to lead with, the length), the version and the day it was sent, the angle and the setting, then every hook and every line, the spoken words and the text on the screen, in English and in the market's language side by side. On the right, the creators of the market, each with their scripts beneath. The client approves the script or asks for changes; any hook or line can be commented on.",
    how: "The wave (04-06) → Scripts in the row of parts; or Review on the wave's task on Home (04-05).",
    state:
      'Mira Novak\'s Script 1, version 1, sent by Ada today: "Awaiting your answer". It is shown in English and Slovak ("Showing English + Slovak" beside the market). On the right, Mira\'s Script 1 is open; Lena Varga has "No script sent yet". No comment yet ("Open 0").',
    usual:
      'Read the script hook by hook and line by line; comment on a hook or a line with its bubble; then Approve script, or Request changes and say what should change.',
    controls: [
      ...PORTAL_HEAD,
      {
        sel: `${SHOWN} [data-test="cv-script-title"] [data-test="cv-badge"]`,
        label: /^Comments on Whole script\b/,
        name: 'The comment bubble of the script',
        does: 'Comments on the whole script; the number in it is how many are open.',
        next: "The script's comments open, at a new comment on the whole script.",
      },
      {
        sel: `${SHOWN} [data-test="cv-script"] [data-test="cv-answer-negative"]`,
        label: 'Request changes',
        does: 'Asks for changes on this version of the script. A box opens under the buttons: "What should change? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed).',
        next: 'After Send: "You requested changes" with the date, and "Catalyst is revising."; what you wrote opens the comments of the script. The agency is told; it changes the script and sends a new version, which waits for your answer again.',
      },
      {
        sel: `${SHOWN} [data-test="cv-script"] [data-test="cv-answer-approve"]`,
        label: 'Approve script',
        does: 'Approves this version of the script, at once, with no box to confirm.',
        next: '"Approved by you" with the date, Undo and Request changes. The agency is told; it can then send the creator her brief (stage 07).',
      },
      {
        sel: `${SHOWN} [data-test="cv-chooser"] [data-test="cv-script-pick"]`,
        label: 'Script 1',
        name: "A script under its creator (here Mira Novak's Script 1)",
        does: 'Opens that script on this page; the one open is marked. Each creator of the market is listed with the scripts sent so far; one with none says "No script sent yet".',
        next: 'The script is shown on the left.',
      },
      {
        sel: `${SHOWN} [data-test="cv-hook"] [data-test="cv-badge"]`,
        label: /^Comments on Hook A\b/,
        name: 'The comment bubble of a hook',
        does: 'Comments on this hook only.',
        next: "The script's comments open, at a new comment on Hook A.",
      },
      {
        sel: `${SHOWN} [data-test="cv-line"] [data-test="cv-badge"]`,
        label: /^Comments on Line 2\b/,
        name: 'The comment bubble of a line',
        does: 'Comments on this line only.',
        next: "The script's comments open, at a new comment on line 2.",
      },
      {
        sel: `${SHOWN} [data-test="cv-script"] [data-test="cv-comments-toggle"]`,
        label: /^Comments\b/,
        name: 'Comments',
        does: 'The comments on the script, grouped by part: the whole script, each hook, each line, each picture. "Open" counts the threads still open, "Resolved" those settled. Here none yet.',
        next: 'The comments open under the script, with a box for a new comment; the same button closes them.',
      },
    ],
    also: [
      {
        sel: `${SHOWN} [data-test="cv-hook"][data-hook="B"] [data-test="cv-badge"], ${SHOWN} [data-test="cv-line"][data-line="3"] [data-test="cv-badge"]`,
        name: 'The comment bubbles of Hook B and line 3',
        does: 'The same, for that hook and that line.',
      },
    ],
    notShown: [
      'Approved: "Approved by you" (or by a colleague\'s name) with the date, Undo and Request changes. Changes asked for: "You requested changes", "Catalyst is revising.", Undo and Approve script.',
      'Recorded by the agency for the client: "Approved · recorded by", the name of the agency\'s person and "(Catalyst) on your behalf", with the date (06-04).',
      'A newer version sent while the page was open: "A newer version was sent while you were reading. It is shown now; what you typed is kept."',
      'After the brief is sent to the creator (stage 07), the answer can no longer change: "This answer was locked when the agency sent the brief to the creator. It can no longer be changed."',
      'Reference pictures under a hook or a line: tiles under "Reference" ("Click an image to view full size"), each with its own comment bubble, as on the concepts (04-09). A line\'s B-roll: its codes and descriptions.',
      'A creator with no script sent yet, opened: "No script has been sent yet."',
      'Scripts not shared (Creators alone): "This hasn\'t been shared yet" and "Your agency will share it when it is ready."',
    ],
    read: [
      'apps/portal/src/pages/WavePage.vue',
      'packages/client-view/src/components/ClientWave.vue, MarketSwitcher.vue, CreatorsView.vue, ScriptView.vue, AnswerBar.vue, CommentBadge.vue, CommentsBox.vue',
      'packages/client-view/src/locales/en.json (script, creators, answer, comments)',
      'apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (script)',
      'apps/api/app/Modules/Portal/Services/SharedWaveView.php',
      'packages/client-view/tests/unit/views.spec.ts ("creators and scripts") and states.spec.ts (test names)',
    ],
  },

  '06-03': {
    title: "Recording a creator's decision for the client",
    seed: 'decisions',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="creators-grid"]',
    prepare: async (page, ids) => {
      await press(page, `[data-test="creator-decide-${ids.slot}"]`)
      await settle(page, '[data-test="creator-decision-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="creator-decision-dialog"]',
    who: WHO_RECORD,
    what: "When the client says yes or no to a creator outside the portal (by phone, in a meeting, by e-mail), the agency records it here. It counts as the client's answer: the portal shows it as recorded by the agency on the client's behalf, and the creator's card on the campaign's board moves as if the client had pressed the button (06-01).",
    how: 'Strategy & Scripts → step "Creators" → "Record on the client\'s behalf" on the creator\'s card.',
    state:
      'Opened for Mira Novak ("SK-C1 · Mira Novak"), whom Oatvane has not answered yet. "Approved" is chosen, as the box opens; nothing is typed and nothing is saved. Under the fields, in red, what is still missing before Save: "Write why you are recording this answer."; it goes once a reason is written.',
    usual:
      'Choose what the client said, write why you are recording it (for example "Approved by phone on 3 May"), add who at the client said it; Save.',
    controls: [
      {
        sel: '[data-test="creator-decision-approved"]',
        label: 'Approved',
        does: 'The client approved the creator.',
        next: 'Chosen (as here); the last field is "Note (optional)".',
      },
      {
        sel: '[data-test="creator-decision-suggest"]',
        label: 'Suggest another',
        does: 'The client wants another creator in this place.',
        next: 'The last field becomes "Comment": what the client said, which is needed.',
      },
      {
        sel: '[data-test="creator-decision-reason"]',
        label: 'Why you are recording this',
        does: 'Why the agency records the answer, at most 500 characters; needed.',
        next: 'Kept with the answer, in the history ("Reason: …").',
      },
      {
        sel: '[data-test="creator-decision-name"]',
        label: 'Who at the client said it (optional)',
        does: 'The name of the person at the client who gave the answer, if known.',
        next: 'Shown with the answer: "said by …".',
      },
      {
        sel: '[data-test="creator-decision-note"]',
        label: 'Note (optional)',
        does: 'A note on the approval.',
        next: 'It becomes the first comment on the creator, which the client reads in the portal (06-01).',
      },
      {
        sel: '[data-test="creator-decision-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is saved. A click outside the box does not close it.',
        next: 'The creators step, as before.',
      },
      {
        sel: '[data-test="creator-decision-save"]',
        label: 'Save',
        does: 'Records the answer. "A new decision becomes the current one. Earlier decisions stay in the history."',
        next: 'The card reads "Approved" with the date and "Recorded on the client\'s behalf by Ada Admin", then "Reason: …"; "History (1)" appears under it. Approved, with the creator\'s acceptance: her card on the campaign\'s board moves to Selected ("The creator\'s card moved to Selected on the board."). In the portal the client sees "Approved · recorded by Ada Admin (Catalyst) on your behalf". Nobody is told: the agency wrote it itself.',
      },
    ],
    notShown: [
      'Suggest another with nothing written: the red line reads "Write why you are recording this answer and what the client asked to change."',
      'Save with what is needed missing: the field reads "This field is required."',
      'A card that cannot move on the board: "The card was not moved: it is not in the right place on the board yet."',
      'After the brief is sent to the creator (stage 07), Save is refused: "Locked since the brief was sent."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/CreatorDecisionDialog.vue',
      "strategy/components/WaveCreatorCard.vue (creator-decide, the client's answer on the card), CreatorsStep.vue (openDecision, the notices)",
      'strategy/composables/useStrategyContext.ts (canDecide)',
      'core/i18n/locales/en/app.json (app.strategy.creators.decision, app.strategy.behalf, app.strategy.handoff.errors)',
      'apps/api/app/Modules/Strategy/Services/WaveCreatorDecisionService.php, ClientAnswerService.php (creator, attachReason), WaveCreatorBoardRules.php',
      'CreatorsStep.spec.ts (test names)',
    ],
  },

  '06-04': {
    title: "Recording a script's decision for the client",
    seed: 'decisions',
    signIn: ADA,
    url: (ids) => `${base(ids)}/scripts?script=${ids.script}`,
    ready: '[data-test="script-workflow"] [data-test="script-decide"]',
    prepare: async (page) => {
      await press(page, '[data-test="script-decide"]')
      await settle(page, '[data-test="script-decision-dialog"] .v-card')
    },
    shot: 'screen',
    scope: '[data-test="script-decision-dialog"]',
    who: WHO_RECORD,
    what: 'When the client answers a script outside the portal, the agency records the answer here, on the newest version sent. It counts: the script becomes Approved or Changes requested, as if the client had pressed the button in the portal (06-02), and the answer shows above the brief.',
    how: 'Strategy & Scripts → step "Scripts" → the script → "Record on the client\'s behalf" in the bar above the brief (there once a version has been sent).',
    state:
      'Opened on Mira Novak\'s Script 1, whose version 1 went to Oatvane and waits for an answer (the list on the left reads "Client review · v1"). The box is for that version: "Client decision on version 1". "Approved" is chosen, as the box opens; nothing is typed and nothing is saved.',
    usual:
      'Choose what the client said, write why you are recording it, add who at the client said it; Save.',
    controls: [
      {
        sel: '[data-test="script-decision-approved"]',
        label: 'Approved',
        does: 'The client approved this version.',
        next: 'Chosen (as here); the last field is "Note (optional)".',
      },
      {
        sel: '[data-test="script-decision-changes"]',
        label: 'Changes requested',
        does: 'The client asked for changes.',
        next: 'The last field becomes "Comment": what should change, which is needed.',
      },
      {
        sel: '[data-test="script-decision-reason"]',
        label: 'Why you are recording this',
        does: 'Why the agency records the answer, at most 500 characters; needed.',
        next: 'Shown with the answer above the brief ("Reason: …") and kept on the version.',
      },
      {
        sel: '[data-test="script-decision-name"]',
        label: 'Who at the client said it (optional)',
        does: 'The name of the person at the client who gave the answer, if known.',
        next: 'Shown with the answer: "said by …".',
      },
      {
        sel: '[data-test="script-decision-note"]',
        label: 'Note (optional)',
        does: 'A note on the approval.',
        next: 'It becomes the first comment on the script, which the client reads in the portal (06-02).',
      },
      {
        sel: '[data-test="script-decision-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is saved. A click outside the box does not close it.',
        next: 'The script, as before.',
      },
      {
        sel: '[data-test="script-decision-save"]',
        label: 'Save',
        does: 'Records the answer on version 1. "A later decision replaces this one as the current one. Earlier decisions stay listed on their version."',
        next: 'The bar moves to Approved (or Changes requested), and the answer shows under it as a banner: green "Client approved v1" (or amber "Client requested changes on v1", with the comment in full), then "Recorded on the client\'s behalf by Ada Admin" with the time, and "Reason: …". In the portal the client sees "Approved · recorded by Ada Admin (Catalyst) on your behalf". Nobody is told.',
      },
    ],
    notShown: [
      'The banner above the brief: it shows only once the script has an answer, and in this example nobody has answered yet (Vera answers in the portal, 06-02; stage 07 starts from her approval). When the client answered in the portal, its second line is her name and the time ("Vera Client · …"). Once the script is edited after an approval: "The script was edited after this: v1 is what the client approved."',
      'Save with what is needed missing: the field reads "This field is required."',
      'A newer version sent meanwhile: "A newer version was sent. Reload and look at the newest one."',
      'After the brief is sent to the creator (stage 07), Save is refused: "Locked since the brief was sent."',
      'Before a version is sent, the bar has no "Record on the client\'s behalf" (05-06).',
    ],
    read: [
      'apps/main/src/modules/strategy/components/ScriptDecisionDialog.vue, ScriptStatusBar.vue (canRecord), ScriptDecisionBanner.vue, ScriptEditor.vue',
      'strategy/client/standing.ts (whoLabel)',
      'core/i18n/locales/en/app.json (app.strategy.scripts.review, app.strategy.behalf, app.strategy.standing)',
      'apps/api/app/Modules/Strategy/Services/ScriptDecisionService.php, ClientAnswerService.php (script, attachReason)',
      'ScriptReview.spec.ts (test names: the decision, the banner)',
    ],
  },
}

export const README_06 = {
  before: [
    "Mira Novak and Lena Varga are in the wave for Slovakia and have accepted the job; Mira's script is written (stage 05).",
    'The agency shows them to the client in the share sheet (04-01): the switches Creators and Scripts of the market, then the tick of each creator to show. Scripts can be shared only while Creators is shared. A script is seen only once it is sent: "Send to client" in the script\'s bar (05-06) freezes it as version 1.',
    "Oatvane's people have access to the portal (stage 01). Recording an answer for the client is for an admin or a manager of the agency.",
  ],
  next: [
    'Each answer and each comment by a client person tells the agency, as in stage 04: a line in the bell (00-01) for the people of the agency who made the wave, sent that item or wrote in its thread, and an e-mail "New activity from Oatvane on Oatvane Spring", at most one per person and wave in 30 minutes. Nothing goes out by push. Answers the agency records itself (06-03, 06-04) tell nobody.',
    'An approved creator who has accepted the job moves to Selected on the campaign\'s board by itself; "Suggest another" moves a Selected card back to Invited.',
    'An approved script reads Approved in its bar, with "Client approved v1" above the brief. Changes requested: the agency changes the script and sends a new version (05-10), which waits for the client again.',
    "Next, stage 07: once a creator and her script are approved, the agency sends her the brief (07-03); from then on the client's answers on that creator and that script are locked. A creator the client did not choose is told she was not selected (07-04).",
  ],
}
