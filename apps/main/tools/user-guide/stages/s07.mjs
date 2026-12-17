// Stage 07 of the picture user guide, "The brief and the footage": its screens (BUILT) and its README's words. Format: see
// ../screens.mjs and PLAN.md §4. The example moves through the seeder's steps "handoff", "brief" and "footage"
// (Guide\GuideStage07). The stage's pilot, 07-05 (the creator's brief), stays in ../screens.mjs, at the step "brief"; this stage's
// other screens come after it in the run (../screens.mjs places them so).
// - "handoff" (07-01 to 07-04): Vera has approved Mira and her script; Lena Varga and Nina Holub (who applied; accepted, not told: ruling a
//   of 2026-12-16) are in the wave too, undecided. Ada set the wave's dates
//   and notes; no brief is sent. Nothing here is saved or sent: every box is left open, unsaved, when the picture's page is closed.
// - "brief" (07-06, 07-07, 07-10, then 07-08): the brief is sent to Mira, unread; Lena was told she was not selected. 07-06 opens the
//   decline box and types a reason, and never confirms it. 07-08 is the last picture of the step: its preparation presses "I have read
//   it" (the moment it pictures) and uploads one clip through the page, as Mira would; the step "footage" goes on from there.
// - "footage" (07-11, 07-12): Mira has uploaded a clip for every hook and line and submitted; nobody has reviewed it yet. Nothing is
//   approved or asked again here (stage 08 approves).
import { readFileSync } from 'node:fs'

import { ADA, LENA, MIRA } from './people.mjs'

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

const WHO_AGENCY =
  "The agency's team. An admin or a manager sets the dates, sends the brief and tells a creator she was not selected; a staff member sees all of it, shut. An editor never sees this page."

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

/** A date field of the brief: pressed, a calendar opens under it; a day is chosen there. */
const DATE_OPENS = { sel: '.v-overlay--active .v-date-picker', what: 'the calendar' }

export const BUILT_07 = {
  '07-01': {
    title: 'The starting brief dates, in Settings',
    seed: 'handoff',
    signIn: ADA,
    url: () => '/settings',
    ready: '[data-test="settings-handoff-rule"] [data-test="settings-handoff-ack"]',
    parts: [
      {
        from: '[data-test="settings-handoff-rule"]',
        to: '[data-test="settings-save-btn"]',
        title: 'Brief dates, and Save settings',
      },
    ],
    scope: '[data-test="settings-handoff-rule"]',
    titleRow: ['[data-test="agency-page-header"]'],
    who: 'An admin of the agency changes these. A manager or a staff member sees them, shut, under the line "Only administrators can edit agency settings."',
    what: 'The agency\'s starting rule for the three dates of every brief: how many working days a creator has to press "I have read it", and how many days before the wave goes live she films and uploads. A wave can set its own dates (07-02), and each send can change them again (07-03).',
    how: 'Side menu → Settings, the part "Brief dates" under the currency, the language and the blacklist switch.',
    state:
      'As the product ships them, unchanged in the example: acknowledge within 2 working days, film 18 days and upload 16 days before go-live. Below, the client portal part (stage 01) and Save settings.',
    usual: 'Set the three numbers once, when the agency starts; press Save settings.',
    controls: [
      {
        sel: '[data-test="settings-handoff-ack"]',
        label: 'Acknowledge within',
        does: 'How many working days (Monday to Friday) after the send day the creator has to press "I have read it". From 1 to 30.',
        next: 'Kept when Save settings is pressed. Briefs already sent keep their dates.',
      },
      {
        sel: '[data-test="settings-handoff-film"]',
        label: 'Film by',
        does: 'How many days before the wave goes live the filming is due. From 0 to 120; calendar days, so it may fall on a weekend.',
        next: 'As above.',
      },
      {
        sel: '[data-test="settings-handoff-upload"]',
        label: 'Upload by',
        does: 'How many days before the wave goes live the footage is due. From 0 to 120.',
        next: 'As above.',
      },
      {
        sel: '[data-test="settings-save-btn"]',
        label: 'Save settings',
        does: 'Saves every setting on the page at once, these three numbers too.',
        next: '"Settings saved." shows at the top of the form.',
      },
    ],
    also: [
      {
        sel: '[data-test="settings-meta-partner"]',
        name: 'Meta partner ID',
        does: "The agency's Meta partner ID, shown to clients in the onboarding questionnaire (stage 01). 5 to 24 digits.",
      },
      {
        sel: '[data-test="settings-design-contact"]',
        name: 'Design contact email',
        does: 'The address clients are asked to share their Figma files with (stage 01).',
      },
    ],
    notShown: [
      'Not an admin: the fields are shut, there is no Save settings button, and the top of the form says "Only administrators can edit agency settings."',
      'A number out of range: the save is refused with "Failed to save settings." and nothing changes.',
    ],
    read: [
      'apps/main/src/modules/settings/pages/SettingsPage.vue',
      'core/i18n/locales/en/app.json (app.settings, app.settings.handoff)',
      'apps/api/app/Modules/Strategy/Handoff/HandoffDates.php',
      'apps/api/app/Modules/Agencies/Http/Requests/UpdateAgencySettingsRequest.php',
    ],
  },

  '07-02': {
    title: 'Dates and notes for the creators of a wave',
    seed: 'handoff',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="handoff-panel"] [data-test="handoff-panel-notes"]',
    parts: [
      {
        from: '[data-test="market-tabs"]',
        to: '[data-test="handoff-panel"]',
        title: 'The step, and "Dates for creators"',
      },
      // Ruling c of 2026-12-16: Mira's whole card, so the brief's part is seen where it sits; only that part is numbered. A card alone
      // is narrower than a picture may be (about 600), so the picture is the row of cards round it.
      {
        from: '[data-test="creators-grid"]',
        to: '[data-test="creators-grid"]',
        left: '[data-test="creators-grid"]',
        right: '[data-test="creators-grid"]',
        title: "The creators' cards: Mira Novak's brief, ready to send",
      },
    ],
    scope: '[data-test="handoff-panel"]',
    titleRow: STRATEGY_ROW,
    who: WHO_AGENCY,
    what: 'Above the creators of the wave, the dates every brief of this wave starts with and the notes every creator gets with it. On each card, under "Brief", whether the brief can go to that creator yet, and the button that sends it (07-03).',
    how: 'Strategy & Scripts → step "Creators".',
    state:
      'Ada has set the three dates (in three, twelve and sixteen days) and the notes ("Film in daylight, …"); nothing is changed since, so Save is shut. Oatvane has approved Mira Novak and her script, so her card reads "Ready to send" (picture b shows her whole card, with the others beside it). Lena Varga, the second creator in Slovakia, is not decided: her card reads "Not ready", with why under it. Nor is Nina Holub, who applied to the campaign and whom Ada has just accepted without telling her: her card reads "Not told yet" and has no brief part, since no brief can go to a creator who has not been told she is in (05-02).',
    usual:
      'Set the three dates and the notes for the wave; Save. Then, on each card that reads "Ready to send", press Send brief (07-03). Creators who were not chosen are told so (07-04).',
    controls: [
      {
        sel: '[data-test="market-tab-SK"]',
        label: /^Slovakia\b/,
        name: 'Slovakia',
        does: "The market whose creators are shown, with how many there are. A wave with several markets has a tab for each; the dates and notes are the wave's, the same in every market.",
        next: "The step shows that market's creators.",
      },
      {
        sel: '[data-test="market-info-SK"]',
        label: 'Countries in Slovakia',
        does: 'Lists the countries the market covers.',
        next: 'A small list opens; a click outside closes it.',
        opens: { sel: '[data-test="market-countries"]', what: 'the list of countries' },
      },
      {
        sel: '[data-test="creators-notes-open"]',
        label: /^Notes \(\d+\)$/,
        name: 'Notes',
        does: "The team's internal notes on this market's creators; the number is how many there are. The client and the creators never see them.",
        next: 'The notes open in a sheet at the side (as 03-14).',
        opens: {
          sel: '[data-test="notes-sheet"] [data-test="note-input"]',
          what: 'the notes sheet',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="creators-not-selected-all"]',
        label: 'All remaining candidates…',
        does: 'Tells several creators at once that they were not selected: a box lists every candidate of the market who has not been sent a brief, to tick (07-04 says more).',
        next: 'The box "All remaining candidates" opens. Nothing is sent until "Tell them" is pressed in it.',
        who: 'An admin or a manager.',
        opens: {
          sel: '[data-test="not-selected-bulk-dialog"] [data-test="not-selected-bulk-cancel"]',
          what: 'the box "All remaining candidates"',
          close: '[data-test="not-selected-bulk-cancel"]',
          destructive: true,
        },
      },
      {
        sel: '[data-test="creators-add"]',
        label: 'Add creators',
        does: "Adds creators to this market from the campaign's applicants and invitees (05-04).",
        next: 'The list of creators to add opens (05-04).',
        opens: {
          sel: '[data-test="creator-picker"] [data-test="creator-picker-close"]',
          what: 'the list of creators to add (05-04)',
          close: '[data-test="creator-picker-close"]',
        },
      },
      {
        sel: '[data-test="handoff-panel-ack"]',
        label: 'Acknowledge by',
        does: 'The day by which each creator of this wave presses "I have read it" on her brief. Left empty, the rule in Settings is used (07-01): that many working days after the send.',
        next: 'A calendar opens under the field; a day is chosen there (no day before today).',
        opens: DATE_OPENS,
      },
      {
        sel: '[data-test="handoff-panel-film"]',
        label: 'Film by',
        does: 'The day by which the filming is done.',
        next: 'As above.',
        opens: DATE_OPENS,
      },
      {
        sel: '[data-test="handoff-panel-upload"]',
        label: 'Upload by',
        does: 'The day by which the footage is uploaded. The three dates must be in this order: acknowledge, film, upload.',
        next: 'As above. Out of order, a red line says "The dates must be in this order: acknowledge, film, upload."',
        opens: DATE_OPENS,
      },
      {
        sel: '[data-test="handoff-panel-notes"]',
        label: 'Notes for creators',
        does: 'What every creator of the wave should know for the filming. Plain text, up to 4000 characters.',
        next: 'Kept with Save. Every brief sent after that carries these notes ("Notes from the agency" on the creator\'s brief, 07-05); briefs sent before keep theirs.',
      },
      {
        sel: '[data-test="handoff-panel-save"]',
        label: 'Save',
        does: 'Saves the three dates and the notes for the wave. Shut until something is changed.',
        next: '"Saved" shows beside the button. Nothing is sent to anyone.',
      },
      {
        sel: '[data-test^="creator-handoff-chip-"]',
        label: 'Ready to send',
        name: 'Brief: Ready to send',
        does: 'Where the brief to this creator stands. "Ready to send": the brand has approved her and every one of her scripts.',
        next: 'Nothing to press. After the send it reads "Brief sent", then "Viewed" and "Acknowledged" (see "Not shown").',
      },
      {
        sel: '[data-test^="creator-not-selected-"]',
        label: 'Tell them they were not selected',
        does: 'Tells this creator she was not selected and ends her place in the wave (07-04). Shown on a creator who has not been sent a brief.',
        next: 'A box asks first, with a note to her (07-04). For Mira, whom Oatvane approved, it also asks for a tick: "I know. Tell them anyway."',
        who: 'An admin or a manager.',
        opens: {
          sel: '[data-test="not-selected-dialog"] [data-test="not-selected-cancel"]',
          what: 'the box "Tell them they were not selected" (07-04)',
          close: '[data-test="not-selected-cancel"]',
          destructive: true,
        },
      },
      {
        sel: '[data-test^="creator-handoff-send-"]',
        label: 'Send brief',
        does: 'Sends the brief to this creator. Shown only when the card reads "Ready to send": the brand has approved the creator and every one of her scripts.',
        next: 'A box shows what goes and asks for the dates once more (07-03).',
        opens: {
          sel: '[data-test="handoff-dialog"] [data-test="handoff-cancel"]',
          what: 'the box "Send the brief to Mira Novak" (07-03)',
          close: '[data-test="handoff-cancel"]',
          destructive: true,
        },
      },
    ],
    also: [
      ...STRATEGY_ALSO,
      {
        sel: '[data-test^="creator-card-"] [data-test^="creator-slot-code-edit-"], [data-test^="creator-card-"] [data-test^="creator-persona-"], [data-test^="creator-card-"] [data-test^="creator-profile-"], [data-test^="creator-card-"] [data-test^="creator-replace-"], [data-test^="creator-card-"] [data-test^="creator-remove-"]',
        name: "The card's other buttons (the slot code, Persona, Profile, Replace, Remove)",
        does: 'Numbered in 05-03, where the card is the subject; they work the same here.',
      },
      {
        sel: '[data-test^="creator-card-"] [data-test^="creator-not-selected-"]',
        name: 'Tell them they were not selected, on the other cards',
        does: "The same as on Mira's card (numbered above), for that creator.",
      },
      {
        sel: '[data-test="creators-add-slot"]',
        name: 'Add creators (the tile after the cards)',
        does: 'The same as Add creators above the cards (05-04).',
      },
      {
        sel: '[data-test^="creator-card-"] [data-test^="creator-decide-"], [data-test^="creator-card-"] [data-test^="creator-history-"], [data-test^="creator-card-"] [data-test="cv-comments-toggle"], [data-test^="creator-card-"] [data-test="cv-badge"]',
        name: "The client's answer on the card (its history, comments, and recording an answer for the client)",
        does: 'Numbered in 05-03 and 06-03; here it shows that Oatvane approved Mira.',
      },
    ],
    notShown: [
      'After the send the card reads "Brief sent", then "Viewed", "Acknowledged", or "Overdue" when the first date has passed, with the dates under it ("Acknowledge by … · Film by … · Upload by …") and Send again, Send update and Change dates; "Declined" with her reason if she declined (07-06).',
      'Footage: once a brief is sent, a second line on the card says how far the footage is ("Not started", "Uploading 3 of 7", "Submitted") with Review footage (07-11).',
      'A staff member sees the panel shut, without Save, and no Send brief.',
      'A creator who applied and was accepted without being told: her card reads "Not told yet" beside the Brief block, and Send brief is there once she is ready; sending tells her she is confirmed (07-03).',
    ],
    read: [
      'apps/main/src/modules/strategy/components/CreatorsStep.vue',
      'strategy/components/WaveHandoffPanel.vue, HandoffDateField.vue',
      'strategy/components/WaveCreatorCard.vue (the whole card; the "Brief" block numbered), strategy/handoffLogic.ts',
      'core/i18n/locales/en/app.json (app.strategy.handoff, app.strategy.creators.notSelected)',
      'apps/api/app/Modules/Strategy/Handoff/HandoffDates.php',
      'apps/api/app/Modules/Strategy/Policies/WaveStrategyPolicy.php',
    ],
  },

  '07-03': {
    title: 'Sending the brief to a creator',
    seed: 'handoff',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="creators-grid"]',
    prepare: async (page, ids) => {
      await press(page, `[data-test="creator-handoff-send-${ids.slot}"]`)
      await settle(page, '[data-test="handoff-dialog"] [data-test="handoff-scripts"]')
    },
    shot: 'screen',
    scope: '[data-test="handoff-dialog"]',
    who: 'An admin or a manager of the agency.',
    what: 'The last look before the brief goes: who is told, which scripts go (each in the version the brand approved), the three dates for this creator and the notes. Sending makes the job hers: she is told, the dates go into her calendar and her card on the board moves to Filming.',
    how: 'Strategy & Scripts → step "Creators" → "Send brief" on the creator\'s card (07-02).',
    state:
      "Opened for Mira Novak. One script goes, in the version Oatvane approved. The dates are the wave's (07-02) and the notes are the wave's. Nothing is sent: the box is left open.",
    usual:
      'Check the scripts and the dates; change a date for this creator if needed; press Send brief.',
    controls: [
      {
        sel: '[data-test="handoff-date-ack"]',
        label: 'Acknowledge by',
        does: 'This creator\'s own date to press "I have read it". It starts as the wave\'s date; a change here is for her only.',
        next: 'A calendar opens under the field. A day in the past says "This date is in the past."',
        opens: DATE_OPENS,
      },
      {
        sel: '[data-test="handoff-date-film"]',
        label: 'Film by',
        does: 'Her date for the filming.',
        next: 'As above.',
        opens: DATE_OPENS,
      },
      {
        sel: '[data-test="handoff-date-upload"]',
        label: 'Upload by',
        does: 'Her date for the footage. The three dates must be in order.',
        next: 'As above.',
        opens: DATE_OPENS,
      },
      {
        sel: '[data-test="handoff-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent. A click outside the box does not close it.',
        next: 'The creators step, as before.',
      },
      {
        sel: '[data-test="handoff-submit"]',
        label: /^(Send brief|Send anyway)$/,
        name: 'Send brief',
        does: 'Sends the brief. Shut while a date is missing or out of order.',
        next: 'The box closes with "Brief sent to Mira Novak." Her card reads "Brief sent" and Mira is told: "Your brief is ready", in the app, by push on her phone and by e-mail if her settings allow it. The brand\'s answers on her and on these scripts are locked from now on ("Locked since the brief was sent.").',
      },
    ],
    notShown: [
      'Warnings: when the creator marked some of these days as busy, or another brand holds her until shortly before, a yellow box says so and the button reads "Send anyway".',
      'Blocked: when another brand holds her exclusively for these dates, a red box says "Another brand holds this creator exclusively for these dates, so the brief cannot be sent." and there is no send button.',
      'Other work: a blue line says "Working on another campaign, … – …" when she films for another campaign then. It only informs.',
      'Change dates (after the send): the same box titled "Change dates for …", with the dates only and "Save dates".',
      'A script with no Slovak text: "No Slovak text. The creator receives English only." beside it.',
      'A creator who applied and has not been told yet: one more line under the first, "… applied and has not been told yet. Sending the brief tells them they are confirmed."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/HandoffSendDialog.vue, HandoffDateField.vue',
      'strategy/components/CreatorsStep.vue (the notices after a send)',
      'core/i18n/locales/en/app.json (app.strategy.handoff)',
      'apps/api/app/Modules/Strategy/Handoff/HandoffSendService.php (what a send does)',
    ],
  },

  '07-04': {
    title: 'Telling creators they were not selected',
    seed: 'handoff',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="creators-grid"]',
    // Ruling a of 2026-12-16: the box for several at once, with two creators ticked (Lena, invited; Nina, who applied and was never
    // told she was accepted). Nothing is sent: the run closes the box with Cancel.
    prepare: async (page) => {
      await press(page, '[data-test="creators-not-selected-all"]')
      await settle(
        page,
        '[data-test="not-selected-bulk-dialog"] [data-test="not-selected-bulk-note"]',
      )
      for (const who of ['Lena Varga', 'Nina Holub'])
        await page
          .locator(`[data-test^="not-selected-bulk-row-"]:has-text("${who}") input`)
          .first()
          .evaluate((e) => e.click())
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-test="not-selected-bulk-dialog"]',
    who: 'An admin or a manager of the agency.',
    what: 'Creators who were in the running but were not chosen are told so, in the app and by e-mail, with the note if the agency writes one; a creator who was never told she was accepted hears nothing more (her application simply reads as not selected). Their places in the wave end: their scripts are archived, the client no longer sees them, and they can be invited again later. "Tell them they were not selected" on one card (07-02) opens the same box for that creator alone.',
    how: 'Strategy & Scripts → step "Creators" → "All remaining candidates…" above the cards. For one creator: "Tell them they were not selected" on her card.',
    state:
      'Opened over the creators of Slovakia. Lena Varga (invited, she said yes) and Nina Holub (she applied, Ada accepted her without telling her: her card reads "Not told yet") are ticked; Mira Novak, whom Oatvane approved and whose brief is not sent yet, is in the list too, not ticked ("2 of 3 ticked"). Nothing is typed and nothing is sent: the box is closed with Cancel. (In the example Ada then tells each of them from her card, Lena with a short note: 07-10.)',
    usual:
      'Tick the creators who were not chosen (or Tick all); write a short note if you want to; press Tell them.',
    controls: [
      {
        sel: '[data-test="not-selected-bulk-all"]',
        label: 'Tick all',
        does: 'Ticks every creator in the list.',
        next: 'The count beside it reads, for example, "3 of 3 ticked".',
      },
      {
        sel: '[data-test^="not-selected-bulk-row-"]:has-text("Mira Novak")',
        label: /Mira Novak/,
        name: 'Mira Novak (not ticked)',
        does: 'Every creator of the market who has not been sent a brief is in the list, Mira too. Oatvane approved her: ticked, she would make the box ask for "I know. Tell them anyway." first.',
        next: 'A tick changes the count above the list.',
      },
      {
        sel: '[data-test^="not-selected-bulk-row-"]:has-text("Lena Varga")',
        label: /Lena Varga/,
        name: 'Lena Varga (ticked)',
        does: 'A creator of the market who has not been sent a brief; ticked, she is told with the others.',
        next: 'The count above the list changes.',
      },
      {
        sel: '[data-test^="not-selected-bulk-row-"]:has-text("Nina Holub")',
        label: /Nina Holub/,
        name: 'Nina Holub (ticked)',
        does: 'As above. She applied and was accepted without being told, so nothing is sent to her: her place ends, and her application reads as not selected.',
        next: 'As above.',
      },
      {
        sel: '[data-test="not-selected-bulk-note"]',
        label: 'Note to the creator (optional)',
        does: 'A few words for the creators who are told: the same note goes to each. Plain text, up to 500 characters.',
        next: 'They read it on their job page, under "A note from the agency" (07-10).',
      },
      {
        sel: '[data-test="not-selected-bulk-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent. A click outside the box does not close it.',
        next: 'The creators step, as before.',
      },
      {
        sel: '[data-test="not-selected-bulk-submit"]',
        label: 'Tell them',
        does: 'Tells the ticked creators they were not selected. It cannot be undone, but they can be invited again.',
        next: 'The box lists each creator with what happened ("Told", or "Not selected, not told" for a creator who had not been told anything), with Done. Their cards read "Not selected"; on the board they move to Dropped.',
      },
    ],
    notShown: [
      'One creator: "Tell them they were not selected" on her card opens the same box for her alone: "Lena Varga will be told, by email and in the app, that they were not selected for this campaign.", the note, Cancel and Tell them; then "Lena Varga was told they were not selected."',
      'Approved by the client: when a ticked creator was approved by the brand, a yellow line says "The client approved this creator." and Tell them waits for a tick on "I know. Tell them anyway."',
      "Applications still pending: a line says how many, and that they are closed from the campaign's Applications tab; they are not in this list.",
      'A creator already filming is shown shut, with why ("This creator is already filming or further along…").',
      'No one left: "There are no candidates left to tell."',
    ],
    read: [
      'apps/main/src/modules/strategy/components/NotSelectedBulkDialog.vue, NotSelectedDialog.vue',
      'strategy/notSelectedLogic.ts, CreatorsStep.vue (the notices), WaveCreatorCard.vue ("Not told yet")',
      'core/i18n/locales/en/app.json (app.strategy.creators.notSelected)',
      'apps/api/app/Modules/Strategy/Services/NotSelectedService.php',
      'apps/api/app/Modules/Campaigns/Services/WaveApplicantCandidates.php',
    ],
  },

  '07-06': {
    title: 'Declining a job, on the phone',
    seed: 'brief',
    signIn: MIRA,
    url: (ids) => `/creator/assignments/${ids.assignment}/brief`,
    ready: '[data-testid="creator-brief-decline"]',
    prepare: async (page) => {
      await press(page, '[data-testid="creator-brief-decline"]')
      await settle(page, '[data-testid="creator-brief-decline-reason"] textarea')
      await page
        .locator('[data-testid="creator-brief-decline-reason"] textarea')
        .first()
        .fill('I am away on the filming days and cannot move it.')
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-testid="creator-brief-decline-dialog"]',
    who: 'The creator the brief was sent to, until she has submitted her footage.',
    what: 'If she cannot do the job after all, the creator turns it down from her brief, with her reason. A second step asks once more; then she is off the job and the agency is told.',
    how: 'Her brief (07-05) → "Decline this job" under "I have read it".',
    state:
      'Mira has opened the box and typed a reason. Nothing is sent: she has not pressed Continue, and in the example she never declines.',
    usual: 'Write why; Continue; read what happens and press "Yes, decline", or Back.',
    controls: [
      {
        sel: '[data-testid="creator-brief-decline-reason"] .v-field',
        label: 'Your reason',
        does: 'Why she declines. Needed; the agency reads it.',
        next: 'Kept with the decline; the agency sees it on her card ("Reason: …").',
      },
      {
        sel: '[data-testid="creator-brief-decline-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent.',
        next: 'The brief, as before.',
      },
      {
        sel: '[data-testid="creator-brief-decline-next"]',
        label: 'Continue',
        does: 'Goes to the second step. With no reason, the field says "Please give a reason." instead.',
        next: 'The box asks "Are you sure?": "The agency is told and you are taken off this job. This cannot be undone." with Back and "Yes, decline". "Yes, decline" closes the box; the brief then says "You declined this brief." and the agency is told in the app (the person who sent the brief).',
      },
    ],
    notShown: [
      'The second step ("Are you sure?") with Back and "Yes, decline": described under Continue.',
      'After the footage is submitted, "Decline this job" is gone; a late decline is refused: "You already submitted your footage, so you can no longer decline."',
    ],
    read: [
      'apps/main/src/modules/creators/pages/CreatorBriefPage.vue (the decline box)',
      'creators/footage/footageLogic.ts (declineAllowed)',
      'core/i18n/locales/en/creator.json (creator.ui.brief.decline)',
      'apps/api/app/Modules/Strategy/Handoff/HandoffCreatorService.php (decline)',
    ],
  },

  '07-07': {
    title: "The job in the creator's calendar",
    seed: 'brief',
    signIn: MIRA,
    url: () => '/creator/availability',
    ready: '[data-test="availability-agenda"]',
    parts: [
      {
        from: 'top',
        to: '[data-test="availability-agenda"]',
        title: 'The month, and the job in the list under it',
      },
    ],
    who: 'The creator. Agencies that look at her calendar see those days as campaign work, never which campaign or brand.',
    what: 'When a brief is sent, the job is put into the creator\'s calendar by itself, as "Campaign work", from the send day to the upload date. It tells her and the agencies that she is busy then; it never stops anything. She cannot change or delete it; it goes if she declines the job or is told she was not selected.',
    how: 'Bottom menu → More → Availability.',
    state:
      'Mira\'s brief for "Oatvane Spring" was sent today. Her calendar shows the month with the days of the job marked, "Campaign work" in the key, and the entry in the list under it, from today to the upload date.',
    usual:
      'Look at the days the job takes; press the entry to open the brief. Mark your own days off with Add block.',
    controls: [
      {
        sel: '[data-test="availability-grid"] [data-test="cmg-prev"]',
        label: '\u2039',
        name: 'Previous month',
        does: 'The month before.',
        next: 'The calendar shows that month.',
      },
      {
        sel: '[data-test="availability-grid"] [data-test="cmg-next"]',
        label: '\u203a',
        name: 'Next month',
        does: 'The month after: the job runs on into January.',
        next: 'The calendar shows that month.',
      },
      {
        sel: '[data-test="availability-add"]',
        label: 'Add block',
        does: 'Marks days she is away or busy herself, from today.',
        next: 'The box "Add availability block" opens at the bottom of the screen.',
        opens: {
          sel: '[data-test="availability-dialog"] [data-test="availability-cancel"]',
          what: 'the box "Add availability block"',
          close: '[data-test="availability-cancel"]',
        },
      },
      {
        sel: '[data-test^="availability-agenda-item-"]',
        label: /Oatvane Spring/,
        name: 'The job ("Campaign work")',
        does: "The days of the job, the campaign and the brand. It is the system's entry: it cannot be changed or deleted here.",
        next: 'Her brief opens (07-05).',
      },
    ],
    also: [
      {
        sel: '[data-test="availability-grid"] [role="gridcell"]',
        name: 'A day',
        does: 'Pressing a day starts a new block on that day ("Add availability block"). The days of the job are shaded; today is circled.',
      },
    ],
    notShown: [
      "An old entry with no job behind it says, when pressed, that it is the system's and cannot be changed.",
      'With no block at all, the page says "No availability blocks yet" and "Add a block to mark when you\'re away or unavailable."',
    ],
    read: [
      'apps/main/src/modules/creators/availability/pages/AvailabilityPage.vue',
      'availability/components/AvailabilityCalendarNative.vue, AvailabilityBlockDialog.vue (its buttons)',
      'availability/useAvailabilityMonth.ts (barLabel, openEdit)',
      'packages/ui/src/components/CMonthGrid.vue',
      'core/i18n/locales/en/availability.json',
      'apps/api/app/Modules/Strategy/Handoff/CampaignWorkEntry.php',
    ],
  },

  '07-10': {
    title: 'Not selected: what the creator sees',
    seed: 'brief',
    signIn: LENA,
    url: (ids) => `/creator/assignments/${ids.lena_assignment}`,
    ready: '[data-testid="assignment-detail-not-selected"]',
    parts: [
      {
        from: 'top',
        to: '[data-testid="assignment-chat"]',
        title: "The job, with the agency's note",
      },
    ],
    who: 'The creator who was not selected. Nobody else sees this page.',
    what: "A creator who was in the running for a wave but was not chosen finds it on the job's page: \"You were not selected for this campaign\", with the agency's note if there is one. She was told in the app and by e-mail when the agency pressed Tell them (07-04). The job's messages are closed.",
    how: 'From the notification ("You were not selected for this campaign: Oatvane Spring campaign."), or Invitations → the job.',
    state:
      'Lena Varga, the second creator in Slovakia, was told today that she was not selected, with a note from Ada. Her job reads "Not selected"; the campaign itself is still "Active". Below the note, "About this campaign" with the campaign\'s description: "Short videos for the spring launch of Oatvane in Slovakia: a warm oat breakfast in a paper cup, ready in ninety seconds. An invented campaign." Under Messages, the one earlier message ("Accepted as a candidate, subject to the brand\'s approval.") and "This conversation is closed — the assignment is no longer active."',
    usual: 'Read the note. Nothing else is asked of her; the agency can invite her again later.',
    controls: [
      {
        sel: '[data-testid="assignment-detail-back"]',
        label: /Back to invitations/,
        name: 'Back to invitations',
        does: 'Back to her invitations.',
        next: 'The list of invitations opens.',
      },
      {
        sel: '[data-test="chat-report"]',
        label: 'Report a problem',
        does: "Reports something wrong in this job's messages to the support of the installation, by e-mail. The line under it shows the same address and a reference, for a phone with no e-mail app.",
        next: "The phone's e-mail app opens a message to the support address, with the reference in its subject.",
      },
      {
        sel: '[data-test="report-fallback-copy"]',
        label: /^or email \S+@\S+ — reference: \S+$/,
        name: 'Copy (beside the address)',
        does: "Copies the support address and the reference, to paste into any e-mail. (The address is the installation's support address; the one in the picture is invented.)",
        next: 'The icon turns into a tick for two seconds.',
      },
    ],
    notShown: ['Without a note, only the line "You were not selected for this campaign" is shown.'],
    read: [
      'apps/main/src/modules/creators/pages/CreatorAssignmentDetailPage.vue',
      'creators/waveWording.ts (whenWave)',
      'apps/main/src/modules/messaging/components/ChatPanel.vue (closed), ReportFallback.vue, utils/reportProblem.ts',
      'core/i18n/locales/en/creator.json (creator.ui.wave), app.json (app.messaging), notifications.json (assignment_not_selected)',
      'apps/api/app/Modules/Strategy/Services/NotSelectedService.php (what she is told)',
    ],
  },

  '07-08': {
    title: 'Uploading the footage, on the phone',
    seed: 'brief',
    signIn: MIRA,
    url: (ids) => `/creator/assignments/${ids.assignment}/brief`,
    ready: '[data-testid="creator-brief-acknowledge"]',
    prepare: async (page) => {
      // The moment pictured: Mira presses "I have read it" (one tap, no box), then uploads her first hook through the page.
      await page.locator('[data-testid="creator-brief-acknowledge"]').first().click()
      await settle(page, '[data-testid="creator-brief-acknowledged"]')
      await settle(page, '[data-testid="footage-lane-choose-video"]')
      const file = `${process.env.UG_REPO}/apps/api/database/seeders/walk-media/pl63-clip-a.mp4`
      const chooser = page.waitForEvent('filechooser')
      await page.locator('[data-testid="footage-lane-choose-video"]').first().click()
      // An invented clip of the walk seed's, under the name a creator's phone might give it.
      await (
        await chooser
      ).setFiles({ name: 'hook-a.mp4', mimeType: 'video/mp4', buffer: readFileSync(file) })
      await page
        .locator(
          '[data-testid^="footage-slot-"] [data-testid="footage-lane-video"][data-state="uploaded"]',
        )
        .first()
        .waitFor({ state: 'visible', timeout: 60_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(600)
    },
    parts: [
      {
        from: '[data-testid="creator-brief-actions"]',
        to: '[data-test="brief-script-toggle-1"]',
        title: 'Acknowledged: the upload places are open',
      },
      {
        from: '[data-test="brief-script-hooks"]',
        to: '[data-test="brief-script-hooks"]',
        title: 'A hook with its clip uploaded',
      },
      {
        from: '[data-test="brief-script-lines"]',
        to: '[data-test="brief-script-lines"]',
        title: 'A line with no clip yet: video or voice',
      },
      {
        from: '[data-testid="creator-extras-1"]',
        to: 'bottom',
        title: 'Extra files and Submit footage',
      },
    ],
    repeats: [
      {
        sel: '[data-test^="brief-hook-"]',
        keep: 1,
        say: "Hooks B and C are left out of this picture: they have no clip yet, and their upload places look like the line's below.",
      },
      {
        sel: '[data-test^="brief-line-"]',
        keep: 1,
        say: 'Lines 3 to 5 are left out of this picture: they look the same as line 2, each with its upload places.',
      },
    ],
    who: 'The creator the brief was sent to, once she has pressed "I have read it".',
    what: 'The same brief page (07-05) after "I have read it": the chip at the top reads "Acknowledged", and each hook and each line now has its upload place, a video part and a voice part. One clip per hook and per line is needed; a B-roll shot is optional. She can replace a clip until she submits, then presses Submit footage.',
    how: 'Her brief → "I have read it". The upload places open at once.',
    state:
      'Mira has just pressed "I have read it" ("You acknowledged this on …") and uploaded her clip for Hook A, "hook-a.mp4" ("Uploaded", with Replace and "Add a note"). Hooks B and C and the lines have no clip yet ("No clip yet"), so Submit footage is shut: "1 of 7 uploaded", "(6 still empty)". The brief and "What you will film" between the script\'s name and its hooks are as on 07-05: picture a shows only the brief\'s first lines; the rest is left out here.',
    usual:
      'Film each hook and line; upload each clip (or record it in the app); add a note where you said a line differently; keep the page open while it uploads; press Submit footage.',
    controls: [
      {
        sel: '[data-testid="creator-brief-decline"]',
        label: 'Decline this job',
        does: 'Still possible until the footage is submitted (07-06).',
        next: 'The decline box opens (07-06).',
        opens: {
          sel: '[data-testid="creator-brief-decline-dialog"] [data-testid="creator-brief-decline-cancel"]',
          close: '[data-testid="creator-brief-decline-cancel"]',
          what: 'the decline box (07-06)',
          destructive: true,
        },
      },
      {
        sel: '[data-test="brief-script-toggle-1"]',
        line: 1,
        label: 'Script 1',
        does: 'Opens or closes the script, as on 07-05.',
        next: 'The script folds open or shut.',
      },
      {
        sel: '[data-testid="footage-lane-video"][data-state="uploaded"] [data-testid="footage-lane-choose-video"]',
        label: 'Replace',
        does: "Picks another video for this hook; the new one takes the old one's place. Until she submits.",
        next: 'The phone\'s video picker opens; the new clip uploads, with how far it is ("Uploading… 40%"), Cancel beside it.',
      },
      {
        sel: '[data-testid="footage-lane-video"][data-state="uploaded"] [data-testid="footage-lane-record-video"]',
        label: 'Record',
        does: "Films the clip now with the phone's camera instead of picking one.",
        next: 'The camera opens; the clip uploads when she keeps it, in place of the one before.',
      },
      {
        sel: '[data-test^="brief-hook-"] [data-testid="footage-lane-voice"] [data-testid="footage-lane-choose-voice"]',
        label: 'Upload voice',
        does: 'A voice file instead of, or beside, the video: M4A, MP3 or WAV. Either a video or a voice file counts for the part.',
        next: "The phone's file picker opens; the file uploads as the video does.",
      },
      {
        sel: '[data-testid="footage-slot-said-open"]',
        label: 'Add a note',
        does: 'A note for the agency on this clip, for example if she said the line differently. Shown once the part has a clip.',
        next: 'A field "Note for the agency" opens under it; what she writes is kept by itself ("Saved").',
      },
      {
        sel: '[data-testid="footage-lane-video"][data-state="empty"] [data-testid="footage-lane-choose-video"]',
        label: 'Upload clip',
        does: 'Picks a video from the phone for this line. MP4 or MOV, up to 2 GB.',
        next: 'The upload starts at once, with how far it is and Cancel; then the part reads "Uploaded". Keep the page open meanwhile.',
      },
      {
        sel: '[data-testid="extras-add"]',
        label: 'Add files',
        does: 'Extra files for the editor: photos, voice notes or video, up to 30 per script. Optional.',
        next: "The phone's file picker opens; each file uploads and is listed, with Remove and a note for the editor.",
      },
      {
        sel: '[data-testid="creator-footage-submit"]',
        label: 'Submit footage',
        does: 'Sends the footage to the agency. Shut until every hook and line has a clip ("Add a video or a voice file for every hook and line before you submit (6 still empty).").',
        next: 'The footage goes to the agency at once: "Footage submitted. The agency will look at it." The clips can no longer be replaced, unless the agency asks for a re-film. The agency is told in the app (bell).',
      },
    ],
    also: [
      {
        sel: '[data-testid="creator-brief-back"]',
        name: 'Back (above the title, on the page; not in the strip)',
        does: 'Back to the job page, as on 07-05.',
      },
      {
        sel: '[data-test^="brief-line-"] [data-testid="footage-lane-record-video"], [data-test^="brief-line-"] [data-testid="footage-lane-choose-voice"]',
        name: "The line's Record and Upload voice",
        does: 'As on the hook above: film the take now, or upload a voice file instead.',
      },
    ],
    notShown: [
      'Some B-roll shots are empty: when a script has B-roll shots and some have no clip, Submit footage asks first, in a box: "Some B-roll shots are empty", "… B-roll shots have no clip yet. You can still submit without them." (with their number), with "Go back" and "Submit anyway". The example\'s script has no B-roll shot, so the box is not pictured (07-09 was stopped for this).',
      'An upload that fails says why ("That file is not a video. Choose an MP4 or MOV video.", "That video is over 2 GB. Choose a smaller one.", "The connection dropped. Try again: the upload carries on where it stopped.") with Try again and Choose another.',
      'Re-film: when the agency asks for a new take (07-11), the clip reads "Re-film requested" with the agency\'s note, and its button is "Upload new take".',
      'Approved: when the agency approves all the clips, the page says "Your footage is approved. Thank you."',
    ],
    read: [
      'apps/main/src/modules/creators/components/CreatorFootageSection.vue, CreatorFootageSlot.vue, CreatorFootageExtras.vue',
      'creators/pages/CreatorBriefPage.vue (acknowledge)',
      'creators/footage/footageLogic.ts (submitCheck, needsBrollWarning), footagePicker.ts',
      'core/i18n/locales/en/creator.json (creator.ui.footage, creator.ui.footage.broll)',
      'creators/pages/CreatorBriefPage.spec.ts (test names: "PL-6.3 footage" and "PL-6X.1 audio on a slot and extra files")',
    ],
  },

  '07-11': {
    title: 'Reviewing the footage',
    seed: 'footage',
    signIn: ADA,
    url: (ids) => `${base(ids)}/creators`,
    ready: '[data-test="creators-grid"]',
    prepare: async (page, ids) => {
      await press(page, `[data-test="creator-footage-review-${ids.slot}"]`)
      await settle(page, '[data-test="footage-review-dialog"] [data-test="footage-review-count"]')
    },
    shot: 'screen',
    scope: '[data-test="footage-review-dialog"]',
    keepOpen: true,
    repeats: [
      {
        sel: '[data-test="footage-review-dialog"] section.fr__slot',
        keep: 1,
        say: 'Hooks B and C and the four lines are left out of this picture: each looks the same as Hook A, with its clip, Play, Approve, Ask to re-film and Download.',
      },
    ],
    who: "The agency's team: an admin, a manager or a staff member.",
    what: 'Every clip the creator sent, beside what the script asked for at that place ("As sent"). Each clip is played, then approved or sent back with a note. When every clip is approved, the footage is approved, and the editing can start (stage 08).',
    how: 'Strategy & Scripts → step "Creators" → "Review footage" on the creator\'s card; or the board → the creator\'s card → Detail → Review footage (07-12).',
    state:
      'Mira submitted her footage: seven clips, one for each hook and line. None is reviewed yet: "0 of 7 approved", every clip "To review".',
    usual:
      'Play each clip; Approve it, or "Ask to re-film" with what to change; use the filters to see what is left.',
    controls: [
      {
        sel: '[data-test="footage-review-close"]',
        label: 'Close',
        does: 'Closes the window. Every answer is saved the moment it is given.',
        next: 'The creators step, as before.',
      },
      {
        sel: '[data-test="footage-filter-all"]',
        label: /^All sections · \d+$/,
        name: 'All sections',
        does: 'Shows every hook, line and B-roll shot (as here).',
        next: 'The list shows them all.',
      },
      {
        sel: '[data-test="footage-filter-amended"]',
        label: /^Amended by creator · \d+$/,
        name: 'Amended by creator',
        does: 'Only the clips where the creator wrote a note (she said it differently).',
        next: 'The list shows only those.',
      },
      {
        sel: '[data-test="footage-filter-refilm"]',
        label: /^Needs re-film · \d+$/,
        name: 'Needs re-film',
        does: 'Only the clips sent back for a new take.',
        next: 'The list shows only those.',
      },
      {
        sel: '[data-test="footage-filter-unreviewed"]',
        label: /^Unreviewed · \d+$/,
        name: 'Unreviewed',
        does: 'Only the clips not answered yet.',
        next: 'The list shows only those.',
      },
      {
        sel: '[data-test^="footage-play-"]',
        label: 'Play',
        does: 'Plays the clip here.',
        next: 'The clip plays in its place. A file the browser cannot play says "This browser can\'t play this clip. Download it."',
      },
      {
        sel: '[data-test^="footage-approve-"]',
        label: 'Approve',
        does: 'Approves this clip.',
        next: 'The clip reads "Approved" and the count goes up. With the last one: "All clips are approved."; Mira is told (in the app and by push) and the job goes to the editors (stage 08).',
      },
      {
        sel: '[data-test^="footage-refilm-"]',
        label: 'Ask to re-film',
        does: 'Sends this clip back for a new take, with what should change.',
        next: 'A box "Ask to re-film" asks "What should change?"; Send request tells Mira (in the app and by push) and the clip reads "Re-film asked".',
        opens: {
          sel: '[data-test="footage-refilm-dialog"] [data-test="footage-refilm-cancel"]',
          what: 'the box "Ask to re-film"',
          close: '[data-test="footage-refilm-cancel"]',
          destructive: true,
        },
      },
      {
        sel: '[data-test^="footage-download-"]',
        label: 'Download',
        does: 'Downloads the clip as she sent it.',
        next: 'The file is saved by the browser.',
      },
    ],
    notShown: [
      'Approved and asked again: a re-film on an approved clip warns first: "This clip is approved. If you ask for a new take, the footage is no longer approved until you approve it again."',
      'Editing started: then a re-film can no longer be asked here ("Editing has started on this footage, so a re-film can no longer be asked here.").',
      'Extra files: the creator\'s extra files, per script, under the clips ("Script 1: 2 files") with Show or Play.',
    ],
    read: [
      'apps/main/src/modules/strategy/components/FootageReviewDialog.vue (FootageExtrasReview.vue by its strings only)',
      'strategy/components/WaveCreatorCard.vue (the footage line)',
      'core/i18n/locales/en/app.json (app.strategy.footage)',
      'apps/api/app/Modules/Strategy/Footage/FootageReviewService.php (approve, refilm), Policies/WaveStrategyPolicy.php',
    ],
  },

  '07-12': {
    title: 'The brief and the footage on the board',
    seed: 'footage',
    signIn: ADA,
    url: (ids) => `/campaigns/${ids.campaign}?tab=board`,
    ready: '[data-test="board-columns"] .board-card',
    prepare: async (page) => {
      await press(page, '.board-card:has-text("Mira Novak")')
      await settle(
        page,
        '[data-test="board-card-drawer"] [data-test="board-card-drawer-tab-detail"]',
      )
      await press(page, '[data-test="board-card-drawer-tab-detail"]')
      await settle(page, '[data-test="board-card-drawer-wave"]')
    },
    shot: 'screen',
    scope: '[data-test="board-card-drawer"]',
    keepOpen: true,
    who: "The agency's team.",
    what: "A creator of a wave has, on her board card's Detail tab, the same brief and footage lines as on the creators step: where the brief stands, the footage, and the dates. Review footage opens the same window as 07-11.",
    how: "The campaign → Board → the creator's card → Detail.",
    state:
      'Mira Novak, under "Brief": "Confirmed" (her job is confirmed: the brief was sent) and "Acknowledged" (she pressed "I have read it"); under "Footage": "Submitted", "0 of 7 approved · re-film: 0"; then her three dates and the offer.',
    usual:
      'Open the card to see where the creator stands; press Review footage when it is submitted.',
    controls: [
      {
        sel: '[data-test="board-card-drawer-close"]',
        label: '',
        name: 'Close (the cross)',
        does: 'Closes the window.',
        next: 'The board, as before.',
      },
      {
        sel: '[data-test="board-card-drawer-tab-detail"]',
        label: 'Detail',
        does: 'The creator, the campaign, the brief and the footage, the offer and the steps of the work (here).',
        next: 'The tab opens.',
      },
      {
        sel: '[data-test="board-card-drawer-wave-review"]',
        label: 'Review footage',
        does: 'The footage window (07-11).',
        next: 'The window opens over the board.',
        opens: {
          sel: '[data-test="footage-review-dialog"] [data-test="footage-review-close"]',
          what: 'the footage window (07-11)',
          close: '[data-test="footage-review-close"]',
        },
      },
    ],
    also: [
      {
        sel: '[data-test="board-card-drawer"] .v-tab',
        name: 'The other tabs (Messages, Movement history, Profile)',
        does: "The messages with the creator, the card's moves on the board, and her profile (stage 02).",
      },
      {
        sel: '[data-test="board-card-drawer-campaign-link"], [data-test="board-card-drawer-brand-link"]',
        name: 'The campaign and the brand (under the name)',
        does: "Open the campaign's page and the brand's page.",
      },
    ],
    notShown: [
      'Before the brief is sent, the lines read "Not ready" or "Ready to send", with why, and there is no footage line.',
      'Declined: "Declined" with her reason.',
    ],
    read: [
      'apps/main/src/modules/boards/components/BoardCardDrawer.vue, WaveHandoffDetail.vue',
      'core/i18n/locales/en/app.json (app.strategy.handoff.chip, app.strategy.footage)',
    ],
  },
}

export const README_07 = {
  before: [
    'Mira Novak has accepted the job, and the client has approved her and her script (stage 06). Lena Varga, the second creator in Slovakia, was not chosen. Nina Holub applied to the campaign from the jobs board (stage 02); the agency accepts her in this stage without telling her (05-02 shows her messages then).',
    'The agency\'s starting brief dates are set once in Settings, "Brief dates" (07-01): "Starting dates for every brief. Each wave and each send can change them." Each wave has its own dates and notes for creators (07-02).',
    'An admin or a manager sends the brief and tells a creator she was not selected. A staff member sees where each creator stands and reviews footage, but does not send.',
  ],
  next: [
    'Agency to creator: when the brief is sent (07-03), Mira is told "Your brief is ready" in the app (bell), by push on her phone, and by e-mail if her e-mail settings allow it; the job goes into her calendar (07-07). She opens the brief (07-05), presses "I have read it", and uploads her footage on the same page (07-08). Submit footage sends it at once ("Footage submitted. The agency will look at it."); only when a B-roll shot is left empty does a box ask first.',
    'If she has not pressed "I have read it" in time, she is told again (bell, push, and e-mail if her settings allow it); the day before each date she gets a reminder (bell and push only).',
    "If she declines (07-06), the agency is told in the app (bell only): the person who sent the brief, or the agency's admins if that person has left. The creators step shows her as declined.",
    "Agency to the creators not chosen: Lena is told she was not selected (07-04), in the app and by e-mail, with the agency's note; her job page says so (07-10). Nina, who applied and was never told she was accepted, is moved to Not selected and hears nothing more: her application reads as not selected. The client is not told.",
    'Creator to agency: when she submits her footage, the person who sent the brief is told in the app (bell only). The agency reviews it (07-11, or from the board card, 07-12): it approves each clip or asks for a re-film. Mira is told of a re-film, and of the approval, in the app and by push (no e-mail), and re-films on the brief page.',
    "Agency to editor (stage 08): once the footage is approved, a job for each of her scripts appears in the wave's Editing tab (08-04) and in the editors' open pool (08-07), until the agency gives it to an editor or an editor takes it.",
  ],
}
