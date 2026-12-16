// Stage 09 of the picture user guide, "The client reviews the ads": its screens (BUILT) and its README's words. Format: see
// ../screens.mjs and PLAN.md §4. The stage's pilot, 09-09 (the client's ad player), stays in ../screens.mjs, at the step "batch"; this
// stage's other screens come after it in the run (../screens.mjs places them so). The example moves through the seeder's steps
// (GuideWalkSeeder and Guide\GuideStage09):
// - "delivered" (09-02, 09-03): Mira's job is approved by Ada and nothing is sent (stage 08). The box "Send to client" is filled and
//   left open; the preview is opened from it. Nothing is sent.
// - "batch" (09-04, 09-05, 09-08, then 09-10): Ada has sent "Mira · first look"; Vera has decided two of the three ads and not sent.
//   09-10 is the step's last picture: its preparation presses Approve on Hook C in the portal, as Vera would, and opens Submit; the
//   box is cancelled (the step "feedback" sends it).
// - "feedback" (09-11, 09-12, 09-13): Vera has submitted (one change, two approvals); Ada answered her comment and wrote to Edna in the
//   internal conversation. 09-13 opens "Send to editor" and types nothing; nothing is sent.
// - "rework" (09-14): Ada sent the change to Edna, with a note: Edna's round from the client.
// - "again" (09-15, 09-06, 09-07): Edna's new version is approved: "Ready to send again". The second wave, "Oatvane Summer", has four
//   batches of four invented creators (Guide\GuideStage09::s09Summer()); its two-creator batch waits for Vera (09-06, 09-07).
// - "signed" (09-01, 09-16, 09-17, 09-18): Ada sent again and Vera approved every ad; Summer's two-creator batch is approved too.
//   09-01 is Summer's deliverables: its rail shows the four statuses the example cannot hold at one time.
// Where each agency status of a batch is pictured: "Waiting for the client" 09-04; "Feedback received: send to the editor" 09-13;
// "Ready to send again" 09-15; "Withdrawn", "Approved by the client", "With the editor" and "New version to review" 09-01.
import { ADA, EDNA, VERA } from './people.mjs'

/** Presses a control where it is, as a click would, without scrolling (a dialog opened from a scrolled page is drawn shifted).
 *  Copied from s07.mjs. */
async function press(page, sel) {
  await page
    .locator(sel)
    .first()
    .evaluate((e) => e.click())
}
/** Waits for the box to show, then moves the mouse away, so no hover or tooltip is in the picture. Copied from s07.mjs. */
async function settle(page, sel) {
  await page.locator(sel).first().waitFor({ state: 'visible', timeout: 10_000 })
  await page.mouse.move(0, 0)
  await page.waitForTimeout(600)
}

/** The example's wave's deliverables, a batch of it, and one ad of that batch (main app). */
const deliverables = (ids, wave = ids.wave) => `/brands/${ids.brand}/waves/${wave}/deliverables`
const batchPage = (ids, batch = ids.batch) =>
  `/brands/${ids.brand}/waves/${ids.wave}/client-batches/${batch}`

const WHO_AGENCY =
  'The agency\'s team. An admin or a manager sends to the client, sends again, withdraws and sends the client\'s changes to the editor; a staff member sees the same page without those buttons, with the line "Only an admin or a manager can change this batch." An editor never sees it.'
const WHO_CLIENT =
  "The brand's client people (here Vera, of Oatvane), signed in to the client portal. Every control is for any of them; a decision is the brand's, whoever makes it. (The header around the page is explained once, in 00-04.)"

/** The player's own controls, as on the pilot 09-09 (agency side: the same player). */
const PLAYER = [
  {
    sel: '[data-test="review-play"]',
    label: /^(Play|Pause)$/,
    name: 'Play',
    does: 'Plays or pauses the ad.',
    next: 'The ad plays; pressed again, it stops where it is.',
  },
  {
    sel: '[data-test="review-step-back"]',
    label: /.+/,
    name: 'One frame back',
    does: 'Steps back one frame, to find the exact moment.',
    next: 'The picture moves one frame back.',
  },
  {
    sel: '[data-test="review-step-forward"]',
    label: /.+/,
    name: 'One frame on',
    does: 'Steps forward one frame.',
    next: 'The picture moves one frame on.',
  },
  {
    sel: '[data-test="review-scrub"]',
    label: /.+/,
    name: 'The timeline',
    does: "Drag to a moment. The marks on it are the comments, the client's in their own colour.",
    next: 'The picture moves to that moment.',
  },
  {
    sel: '[data-test="review-speed"]',
    label: /.+/,
    name: 'Speed (1.0x)',
    does: 'The playing speed; each press moves to the next speed.',
    next: 'The ad plays at that speed.',
  },
  {
    sel: '[data-test="review-fullscreen"]',
    label: /.+/,
    name: 'Full screen',
    does: 'Shows the ad over the whole screen.',
    next: 'The player fills the screen; Escape comes back.',
  },
]

export const BUILT_09 = {
  // ---- "delivered": nothing sent yet -----------------------------------------------------------------------------------------------

  '09-02': {
    title: 'Sending ads to the client',
    seed: 'delivered',
    signIn: ADA,
    url: (ids) => deliverables(ids),
    ready: '[data-test="send-to-client-open"]',
    prepare: async (page) => {
      await press(page, '[data-test="send-to-client-open"]')
      await settle(page, '[data-test="send-to-client-dialog"] [data-test="send-to-client-name"]')
      await page
        .locator('[data-test="send-to-client-name"] input')
        .first()
        .fill('Mira · first look')
      await page
        .locator('[data-test="send-to-client-note"] textarea:not([aria-hidden="true"])')
        .first()
        .fill("Here are Mira's first three ads for Slovakia. Tell us what you think of the hooks.")
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-test="send-to-client-dialog"]',
    // The box is the picture, and Escape would close it: its preview is opened and closed from the open box.
    keepOpen: true,
    who: 'An admin or a manager of the agency. A staff member sees "Send to client" shut, with the line "Only an admin or a manager can send ads to the client."',
    what: "The agency sends the approved ads of one or more creators to the brand, as one named batch. The brand's people find it in the portal (Ads), grouped by creator, and send all their feedback in one go (09-05 to 09-11).",
    how: 'Wave → Editing → Deliverables → "Send to client" in the right column (above the client batches).',
    state:
      "Every ad of Mira Novak is approved (stage 08), so she is ticked: 3 ads. Ada has typed the batch's name and a message. Downloads of approved ads are allowed (on by default). Nothing is sent: the box is left open.",
    usual:
      'Name the batch; tick the creators to send; leave downloads on or switch them off; add a message if you like; press Send.',
    controls: [
      {
        sel: '[data-test="send-to-client-name"]',
        label: 'Batch name',
        does: 'The name the brand sees for this batch, in the portal and in the e-mail that tells them. Needed to send.',
        next: 'Kept with Send.',
      },
      {
        sel: '[data-test^="send-to-client-job-"] input[type="checkbox"]',
        label: /.*/,
        name: 'A creator (Mira Novak · SK · 3 ads)',
        does: "Ticks the creator whose ads go in the batch: every ad of a ticked creator goes. Only a creator whose ads are all approved can be ticked; one already with the client in another batch is shut, with that batch's name.",
        next: 'The count beside Send changes.',
      },
      {
        sel: '[data-test="send-to-client-downloads"]',
        label: 'Allow downloads of approved ads',
        does: 'Lets the brand download an ad once they have approved it (09-16, 09-18). It can be changed later on the batch page (09-04).',
        next: 'Kept with Send.',
      },
      {
        sel: '[data-test="send-to-client-note"]',
        label: 'Message (optional)',
        does: 'A message shown at the top of the batch in the portal. Never sent by e-mail.',
        next: 'Kept with Send.',
      },
      {
        sel: '[data-test="send-to-client-preview"]',
        label: 'Preview as client',
        does: 'Shows the batch as the brand will see it in the portal, before it is sent. Nothing is sent or saved.',
        next: 'The preview opens over the page (09-03).',
        opens: {
          sel: '[data-test="client-ad-preview"]',
          what: 'the preview (09-03)',
          close: '[data-test="client-ad-preview-close"]',
        },
      },
      {
        sel: '[data-test="send-to-client-dialog"] button:has-text("Cancel")',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent.',
        next: 'The deliverables, as before.',
      },
      {
        sel: '[data-test="send-to-client-send"]',
        label: 'Send',
        does: 'Sends the batch to the brand. Shut until the batch has a name and a creator is ticked.',
        next: 'The box closes and the batch is in "Client batches" as "Waiting for the client" (09-04). Every client person of the brand is told by e-mail that ads are ready for review; the ads are on their Home (09-05).',
      },
    ],
    notShown: [
      'A creator not ready: "Not every ad of this creator is approved yet." under the name, which cannot be ticked.',
      'A creator already sent: "Already with the client in "…"." under the name, which cannot be ticked; when every approved creator is in a batch, "Send to client" itself is shut, with "Every approved job is already in a batch" (09-01).',
      'No creator with ads yet: "No creator in this wave has ads yet."',
    ],
    read: [
      'apps/main/src/modules/editing/components/SendToClientDialog.vue',
      'core/i18n/locales/en/app.json (app.editing.client.send)',
      'apps/api/app/Modules/Editing/Services/ClientAdBatches.php (send)',
    ],
  },

  '09-03': {
    title: 'Preview as client, before sending',
    seed: 'delivered',
    signIn: ADA,
    url: (ids) => deliverables(ids),
    ready: '[data-test="send-to-client-open"]',
    prepare: async (page) => {
      await press(page, '[data-test="send-to-client-open"]')
      await settle(page, '[data-test="send-to-client-dialog"] [data-test="send-to-client-name"]')
      await page
        .locator('[data-test="send-to-client-name"] input')
        .first()
        .fill('Mira · first look')
      await page
        .locator('[data-test="send-to-client-note"] textarea:not([aria-hidden="true"])')
        .first()
        .fill("Here are Mira's first three ads for Slovakia. Tell us what you think of the hooks.")
      await press(page, '[data-test="send-to-client-preview"]')
      await settle(page, '[data-test="client-ad-preview"] [data-test^="client-ad-preview-card-"]')
    },
    shot: 'screen',
    // Cut below the ads (G2): the preview fills the screen, its lower part empty.
    screenTo: '[data-test^="client-ad-preview-card-"]',
    scope: '[data-test="client-ad-preview"]',
    who: 'The agency\'s team: an admin or a manager from "Send to client"; anyone of the team from a batch already sent (09-04).',
    what: "The batch as the brand's people will see it in the portal: the creator, the batch's name and message, whether downloads are on, and the ads. Pressing an ad shows it with the client's Approve and Request changes, shut. Nothing is sent or saved here.",
    how: '"Send to client" → "Preview as client" at the bottom of the box (09-02); or "Preview as client" on a batch\'s page (09-04).',
    state:
      'From the box of 09-02, with the name "Mira · first look" and the message typed and Mira ticked: her three ads, with downloads on.',
    usual: 'Look at what the brand will see; press an ad to watch it; Close, and send.',
    controls: [
      {
        sel: '[data-test="client-ad-preview-close"]',
        label: 'Close',
        does: 'Closes the preview.',
        next: 'Back to the box "Send to client" (09-02), as it was.',
      },
      {
        sel: '[data-test^="client-ad-preview-card-"]',
        label: /Hook A$/,
        name: 'An ad (Hook A)',
        does: 'Opens the ad as the client sees it: the player, the decision buttons (shut here) and its script.',
        next: 'The ad plays in the preview; a back button returns to the list.',
      },
    ],
    also: [
      {
        sel: '[data-test^="client-ad-preview-card-"]',
        name: 'The other ads',
        does: 'Each opens that ad, as the first one does.',
      },
    ],
    notShown: [
      'Several creators: a folder for each, as the portal shows them (09-07).',
      'Downloads off: "Downloads are off for these ads. Ask your agency for the files."',
      'No name typed yet: "(no name yet)" in place of the batch\'s name.',
    ],
    read: [
      'apps/main/src/modules/editing/components/ClientAdPreview.vue',
      'core/i18n/locales/en/app.json (app.editing.client.preview)',
    ],
  },

  // ---- "batch": sent, Vera has begun --------------------------------------------------------------------------------------------

  '09-04': {
    title: 'A client batch, waiting for the client',
    seed: 'batch',
    signIn: ADA,
    url: (ids) => batchPage(ids),
    ready: '[data-test="client-batch-status"]',
    who: WHO_AGENCY,
    what: 'What the brand has, and what they said. The steps across the top show where the batch stands; the status says what the agency waits for or has to do next. The brand\'s decisions show here only after they press Submit: until then every ad reads "Not decided", whatever they have clicked.',
    how: 'Wave → Editing → Deliverables → a batch under "Client batches" (09-01).',
    state:
      'Ada sent "Mira · first look" to Oatvane with a message and downloads on. Vera has begun: she has decided two ads and not sent, so the agency sees "Waiting for the client" and every ad "Not decided".',
    usual:
      "Wait for the brand's feedback. Change the downloads switch or withdraw the batch only if needed.",
    controls: [
      {
        sel: '[data-test="client-batch-back"]',
        label: 'Back to the deliverables',
        does: "Back to the wave's deliverables.",
        next: 'The deliverables open (09-01).',
      },
      {
        sel: '[data-test^="client-batch-open-"]',
        label: 'Open in the player',
        does: "Opens this ad as the brand judged it, with the client's conversation and the internal one (09-12).",
        next: "The ad's page opens.",
      },
      {
        sel: '[data-test="client-batch-downloads"]',
        label: 'Allow downloads of approved ads',
        does: 'Whether the brand may download the ads they approve (09-16, 09-18). Takes effect at once.',
        next: 'Saved at once; the brand sees the change the next time they open the batch.',
        who: 'An admin or a manager.',
      },
      {
        sel: '[data-test="client-batch-preview"]',
        label: 'Preview as client',
        does: 'Shows the batch as the brand sees it (as 09-03). Nothing is sent or saved.',
        next: 'The preview opens over the page.',
        opens: {
          sel: '[data-test="client-ad-preview"]',
          what: 'the preview (as 09-03)',
          close: '[data-test="client-ad-preview-close"]',
        },
      },
      {
        sel: '[data-test="client-batch-withdraw"]',
        label: 'Withdraw',
        does: 'Takes the batch back: the brand no longer sees these ads. Offered only until the brand sends feedback.',
        next: 'A box asks first: "Withdraw this batch?". Confirmed, the batch reads "Withdrawn" (09-01) and its ads can be sent again in a new batch.',
        who: 'An admin or a manager.',
        opens: {
          sel: '[data-test="client-batch-withdraw-dialog"]',
          what: 'the box "Withdraw this batch?"',
          close: '[data-test="client-batch-withdraw-dialog"] button:has-text("Cancel")',
          destructive: true,
        },
      },
    ],
    also: [
      {
        sel: '[data-test^="client-batch-open-"]',
        name: 'Open in the player, on the other ads',
        does: 'The same, for each ad.',
      },
    ],
    notShown: [
      'A staff member: no switch to change, no Withdraw; the line "Only an admin or a manager can change this batch."',
      'Feedback received: the brand\'s decisions and comments under "The brand\'s feedback" (09-13).',
      'Withdrawn: "Withdrawn … by …" under the status, no steps, nothing to press.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/ClientBatchPage.vue',
      'editing/clientBatchView.ts (steps, statuses, what is offered)',
      'core/i18n/locales/en/app.json (app.editing.client.batch, .status, .steps)',
      'apps/api/app/Modules/Editing/Services/ClientAdBatchProgress.php (the status words)',
    ],
  },

  '09-05': {
    title: "The client's Home, with ads to review",
    seed: 'batch',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/home`,
    ready: '[data-test^="home-need-ads-"]',
    scope: '[data-test="home-needs"]',
    parts: [
      {
        from: 'top',
        to: '[data-test="home-needs"]',
        title: 'What needs you, with the ads to review on top',
      },
    ],
    who: WHO_CLIENT,
    what: 'When the agency sends ads, Home has a task "Review … ads in" the batch, at the top of "What needs you", until the client people send their feedback. Every client person of the brand is also told by e-mail.',
    how: 'The portal opens on Home after the sign-in; the Home tab of the header comes back to it.',
    state:
      'Ada has sent "Mira · first look" (three ads). Vera has decided two and not sent, so the task stays, on top. Below it, the tasks of the earlier stages still open: the questionnaire, the agency\'s request for product photos, an item of Oatvane Spring to approve, and the kick-off call.',
    usual: 'Press Review; decide every ad; Submit (09-08 to 09-10).',
    controls: [
      {
        sel: '[data-test^="home-need-ads-"] [data-test="home-need-open"]',
        label: 'Review',
        does: 'The batch to review.',
        next: "The batch opens; with one creator in it, straight at that creator's ads (09-08).",
      },
    ],
    also: [
      {
        sel: '[data-test="home-need-questionnaire"] [data-test="home-need-open"]',
        name: 'Continue (the onboarding questionnaire)',
        does: 'As on 04-05: the questionnaire opens (01-07).',
      },
      {
        sel: '[data-test^="home-need-request-"] [data-test="home-need-open"]',
        name: 'Upload a file (a file the agency asked for)',
        does: 'As on 04-05: Files opens with the request marked (01-13).',
      },
      {
        sel: '[data-test^="home-need-wave-"] [data-test="home-need-open"]',
        name: 'Review (a wave to answer)',
        does: 'As on 04-05: the wave opens (04-06).',
      },
      {
        sel: '[data-test="home-kickoff-open"]',
        name: 'Book a time',
        does: "As on 04-05: the agency's booking page, in a new tab.",
      },
    ],
    notShown: [
      'More than three batches to review: the first three, and "Show all …".',
      'Feedback sent: the task leaves Home; the batch is under "With your agency" in Ads (09-06).',
    ],
    read: [
      'apps/portal/src/pages/HomePage.vue',
      'apps/portal/src/i18n/locales/en.json (home.needs, ads.home)',
    ],
  },

  '09-08': {
    title: "A creator's ads in a batch, for the client",
    seed: 'batch',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads/${ids.batch}/c/${ids.slot}`,
    ready: '[data-test="ads-folder-title"]',
    who: WHO_CLIENT,
    what: "One creator's ads in the batch, each with its picture, the client's comments on it and the brand's decision so far. A decision can be made here or in the player (09-09); nothing reaches the agency until Submit.",
    how: "Ads → the batch; with one creator in it, the batch opens here. With several, press the creator's folder (09-07).",
    state:
      'The batch "Mira · first look" with Ada\'s message. Vera asked for changes on Hook A (one comment) and approved Hook B; Hook C is not decided, so Submit is shut: "2 of 3 ads reviewed".',
    usual:
      'Open each ad (the picture), watch, comment, decide; or decide here; then Submit at the bottom.',
    controls: [
      {
        sel: '[data-test="ads-folder-back"]',
        label: /.+/,
        name: 'All ads and the library',
        does: 'Back to the list of every batch the agency sent, and the Library.',
        next: 'Ads opens with every batch (09-06).',
      },
      {
        sel: '[data-test="ads-cards"] button[aria-label^="Play"]',
        label: /^V\d+ \d+:\d\d$/,
        name: 'The ad (Hook A)',
        does: 'Opens the ad in the player, to watch it, comment and decide.',
        next: 'The player opens (09-09).',
      },
      {
        sel: '[data-test^="ads-card-decision-"]',
        label: 'Your decision',
        does: 'Approved, Changes requested, or Not reviewed. "Changes requested" needs a note or a comment on the video: without one the player opens to write it.',
        next: "Saved for the brand's team at once; the counts at the bottom change.",
        opens: { sel: '.v-overlay--active .v-list', what: 'the list of decisions' },
      },
      {
        sel: '[data-test="ads-submit-open"]',
        label: /^Submit feedback to /,
        name: 'Submit feedback to Catalyst',
        does: 'Sends every decision and comment of the batch to the agency at once. Shut until every ad is decided.',
        next: 'A box confirms (09-10).',
      },
    ],
    also: [
      {
        sel: '[data-test="ads-cards"] button[aria-label^="Play"]',
        name: 'The other ads',
        does: 'Each opens that ad in the player.',
      },
      {
        sel: '[data-test^="ads-card-decision-"]',
        name: 'The decision of the other ads',
        does: 'As the first.',
      },
    ],
    notShown: [
      'After Submit: each card shows the decision sent, in a pill, and nothing can be changed (09-16).',
      'Downloads on and the ad approved and sent: a Download button on the card (09-16).',
    ],
    read: [
      'apps/portal/src/pages/AdFolderPage.vue',
      'ads/AdsFooter.vue',
      'apps/portal/src/i18n/locales/en.json (ads)',
    ],
  },

  '09-10': {
    title: "The client's Submit",
    seed: 'batch',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads/${ids.batch}/i/${ids.s09_item_c}`,
    ready: '[data-test="ads-decision-approve"]',
    // The step's last picture: Vera approves Hook C here, as she would (the portal's own call), and opens Submit. The box is
    // cancelled when the run closes the page; the step "feedback" sends it (Guide\GuideStage09::stepFeedback).
    prepare: async (page) => {
      await page.locator('[data-test="ads-decision-approve"]').first().click()
      await page
        .locator('[data-test="ads-submit-open"]:not([disabled])')
        .first()
        .waitFor({ state: 'visible', timeout: 10_000 })
      await press(page, '[data-test="ads-submit-open"]')
      await settle(page, '[data-test="ads-submit-dialog"] [data-test="ads-submit-send"]')
    },
    shot: 'screen',
    scope: '[data-test="ads-submit-dialog"]',
    who: WHO_CLIENT,
    what: 'The last step of the review: every decision and comment of the batch goes to the agency at once. After that nothing can be changed.',
    how: 'At the bottom of the batch, the folder or the player: "Submit feedback to Catalyst", open once every ad is decided.',
    state:
      'Vera has just approved Hook C, the last one, so Submit opened: 2 approved, 1 change requested.',
    usual: 'Check the counts; press Send feedback.',
    controls: [
      {
        sel: '[data-test="ads-submit-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent. The decisions stay as they are.',
        next: 'Back to the page.',
      },
      {
        sel: '[data-test="ads-submit-send"]',
        label: 'Send feedback',
        does: 'Sends every decision and comment of the batch to the agency.',
        next: 'The page thanks the client and says what happens next (09-11). The agency is told (bell and e-mail); its batch reads "Feedback received: send to the editor" (09-13).',
      },
    ],
    notShown: [
      'The agency sent a newer version meanwhile: "Your agency sent newer versions. Look at them before you send your feedback."',
      'Someone at the brand sent it first: "Your feedback on this batch has already been sent."',
    ],
    read: [
      'apps/portal/src/ads/SubmitDialog.vue',
      'ads/AdsFooter.vue',
      'apps/api/app/Modules/Editing/Services/ClientAdSubmit.php',
    ],
  },

  // ---- "feedback": Vera submitted -----------------------------------------------------------------------------------------------

  '09-11': {
    title: 'Feedback sent',
    seed: 'feedback',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads/${ids.batch}/sent`,
    ready: '[data-test="ads-sent-title"]',
    who: WHO_CLIENT,
    what: 'What the client sees after Submit: what was sent, and what happens next. The same page is reached again from the batch while the agency works.',
    how: 'Shown after "Send feedback" (09-10).',
    state:
      'Vera sent her feedback on "Mira · first look": 2 approved, 1 change requested. Downloads are on, so the two approved ads can be downloaded.',
    usual:
      'Nothing to do until the agency sends the new versions. Download the approved ads if they are needed now.',
    controls: [
      {
        sel: '[data-test="ads-sent-comments"]',
        label: 'View my comments',
        does: "Back to the batch, with every decision and comment as sent, and the agency's replies.",
        next: 'The batch opens (as 09-08), read only.',
      },
      {
        sel: '[data-test="ads-sent-download"]',
        label: /^Download \d+ approved ads?$/,
        name: 'Download 2 approved ads',
        does: 'Downloads the approved ads, one after another. Shown only while the agency allows downloads.',
        next: 'A line counts them: "Downloading 1 of 2…", then "2 ads downloaded."',
      },
    ],
    notShown: [
      'No change requested: the step "The editor makes the changes" is left out.',
      'Downloads off, or nothing approved: no Download button.',
    ],
    read: [
      'apps/portal/src/pages/AdSentPage.vue',
      'apps/portal/src/i18n/locales/en.json (ads.sent)',
    ],
  },

  '09-12': {
    title: "One ad of a batch, with the client's feedback",
    seed: 'feedback',
    signIn: ADA,
    url: (ids) => `${batchPage(ids)}/ads/${ids.item}`,
    ready: '[data-test="client-ad-client"]',
    prepare: async (page) => {
      const at = page
        .locator('[data-test="client-ad-client"] [data-test^="review-comment-time-"]')
        .first()
      if (await at.count()) await at.click()
      await page.waitForTimeout(800)
    },
    who: WHO_AGENCY,
    what: "The ad the brand judged, with two conversations beside it, never mixed: the client's (the brand sees it, and the agency's replies) and the internal one (the client never sees it), for the editor. Internal comments written while the client's changes wait go to the editor with \"Send to editor\" (09-13).",
    how: 'A batch (09-04 or 09-13) → "Open in the player", or "Client conversation" under an ad of the feedback.',
    state:
      'Hook A of "Mira · first look". Vera asked for changes with a note and a comment at 0:02 with a red box; Ada replied to her. Ada also wrote to Edna in the internal conversation at 0:01. Nothing is sent to Edna yet.',
    usual:
      'Read the client\'s comments; reply to the brand where needed; write to the editor in the internal conversation; then "Send to editor" on the batch (09-13).',
    controls: [
      {
        sel: '[data-test="client-ad-back"]',
        label: 'Back to the batch',
        does: 'Back to the batch.',
        next: 'The batch opens (09-13).',
      },
      {
        sel: '[data-test^="client-ad-sibling-"]',
        label: /^Hook A/,
        name: 'Hook A',
        does: "The ads of the batch, each with the brand's decision. Pressing one opens it here.",
        next: 'That ad opens on this page.',
      },
      ...PLAYER,
      {
        sel: '[data-test="client-ad-client"] [data-test^="review-comment-time-"]',
        label: /^\d+:\d\d\.\d$/,
        name: "The client's comment's moment",
        does: "Moves the player to the comment's moment and shows the client's drawing.",
        next: 'The player stops at 0:02 with the red box.',
      },
      {
        sel: '[data-test="client-ad-client"] [data-test^="review-reply-open-"]',
        label: 'Reply to the brand',
        does: "A reply to the client's comment. The brand sees it in the portal, under the comment, with the agency's name.",
        next: 'A box opens under the comment, with Send.',
      },
      {
        sel: '[data-test="review-composer-input"]',
        label: /.+/,
        name: 'Your comment (for the editor)',
        does: 'A comment for the editor at the paused moment. Only the agency and the editor read it.',
        next: 'It is kept in the internal conversation and goes to the editor with "Send to editor".',
      },
      {
        sel: '[data-test="review-composer-draw"]',
        label: /.+/,
        name: 'Draw',
        does: 'Draw on the picture to show the editor what you mean (on a computer; not on a phone).',
        next: 'Drawing tools appear over the video; the drawing goes with the comment.',
      },
      {
        sel: '[data-test="review-composer-send"]',
        label: 'Comment',
        does: 'Saves the internal comment.',
        next: 'It appears in the internal conversation.',
      },
    ],
    also: [
      {
        sel: '[data-test^="client-ad-sibling-"]',
        name: 'Hook B and Hook C',
        does: 'Each opens that ad here.',
      },
      {
        sel: '[data-test^="review-marker-"]',
        name: 'The marks on the timeline',
        does: "One mark for each comment, with its writer's initials (the client's in their own colour). Pressing a mark moves the player to that comment's moment.",
      },
      {
        sel: '[data-test="client-ad-internal"] [data-test^="review-comment-time-"], [data-test="client-ad-internal"] [data-test^="review-comment-edit-"], [data-test="client-ad-internal"] [data-test^="review-comment-remove-"], [data-test="client-ad-internal"] [data-test^="review-reply-open-"]',
        name: "The moment, Edit, Remove and Reply on Ada's internal comment",
        does: "The moment moves the player there; Edit and Remove are for the comment's writer, while it is not yet with the editor; Reply answers inside the agency.",
      },
    ],
    notShown: [
      'An ad the brand approved: the internal conversation is closed ("You can write to the editor here while the client\'s changes wait to be sent.").',
      'After "Send to editor": the internal comments are with the editor; a link opens the agency review of the job.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/ClientBatchAdPage.vue',
      'core/i18n/locales/en/app.json (app.editing.client.ad, .feedback)',
      'apps/api/app/Modules/Editing/Services/ClientFeedbackWaiting.php (when internal comments may be written)',
    ],
  },

  '09-13': {
    title: "Sending the client's changes to the editor",
    seed: 'feedback',
    signIn: ADA,
    url: (ids) => batchPage(ids),
    ready: '[data-test^="client-forward-open-"]',
    prepare: async (page) => {
      await press(page, '[data-test^="client-forward-open-"]')
      await settle(page, '[data-test^="client-forward-note-"]')
    },
    who: WHO_AGENCY,
    what: 'Once the brand has sent feedback, the batch shows it under "The brand\'s feedback": who sent it, the decisions, the notes, and the conversations of each ad. "Send to editor" gives the editor the ads the brand asked changes on, with their comments, a note of the agency for each if wanted, and the internal comments.',
    how: 'Wave → Editing → Deliverables → the batch (or the bell: "Feedback received").',
    state:
      'Vera sent her feedback: 2 approved, 1 change requested (Hook A, with her note). Ada has pressed "Send to editor": the note box for Hook A is open and empty. Nothing is sent: the run leaves it so.',
    usual:
      "Read the feedback; reply to the brand on the ad's page if needed (09-12); press Send to editor, add a note, Send to editor.",
    controls: [
      {
        sel: '[data-test="client-batch-back"]',
        label: 'Back to the deliverables',
        does: "Back to the wave's deliverables.",
        next: 'The deliverables open (09-01).',
      },
      {
        sel: '[data-test^="client-batch-open-"]',
        label: 'Open in the player',
        does: 'Opens the ad as the brand judged it, with both conversations (09-12).',
        next: "The ad's page opens.",
      },
      {
        sel: '[data-test^="client-feedback-thread-"]',
        label: /^Client conversation \(\d+\)$/,
        nth: 1,
        // Beside the button: below it, the badge stood on Hook C's card, by its "Approved".
        badge: 'left',
        name: 'Client conversation',
        does: "The ad's conversation with the brand; the number counts its comments.",
        next: "The ad's page opens at the client's conversation (09-12).",
      },
      {
        sel: '[data-test^="client-feedback-internal-"]',
        label: 'Internal conversation',
        nth: 1,
        badge: 'right',
        does: "The ad's internal conversation, for the editor. The client never sees it.",
        next: "The ad's page opens at the internal conversation (09-12).",
      },
      {
        sel: '[data-test^="client-forward-note-"]',
        label: 'Note for the editor (optional)',
        does: 'A note to the editor on this ad. Shown only on the ads the brand asked changes on.',
        next: 'It goes with the ad when Send to editor is pressed.',
      },
      {
        sel: '[data-test^="client-feedback-"] button:has-text("Cancel")',
        label: 'Cancel',
        does: 'Closes the note boxes; nothing is sent.',
        next: '"Send to editor" is offered again.',
      },
      {
        sel: '[data-test^="client-forward-send-"]',
        label: 'Send to editor',
        does: 'Sends the changes to the editor: a revision round opens on the job, with the brand\'s comments (labelled "Client", without a name), the notes and the internal comments.',
        next: 'The batch reads "With the editor"; the feedback says "Sent to the editor … by Ada Admin". The editor is told (bell and e-mail) and works on it (09-14).',
        who: 'An admin or a manager.',
      },
      {
        sel: '[data-test="client-batch-downloads"]',
        label: 'Allow downloads of approved ads',
        does: 'As on 09-04.',
        next: 'Saved at once.',
        who: 'An admin or a manager.',
      },
      {
        sel: '[data-test="client-batch-preview"]',
        label: 'Preview as client',
        does: 'As on 09-04.',
        next: 'The preview opens over the page.',
        opens: {
          sel: '[data-test="client-ad-preview"]',
          what: 'the preview (as 09-03)',
          close: '[data-test="client-ad-preview-close"]',
        },
      },
    ],
    also: [
      {
        sel: '[data-test^="client-batch-open-"]',
        name: 'Open in the player, on the other ads',
        does: 'The same, for each ad.',
      },
      {
        sel: '[data-test^="client-feedback-thread-"]',
        name: 'Client conversation, on the other ads',
        does: 'The same, for each ad.',
      },
      {
        sel: '[data-test^="client-feedback-internal-"]',
        name: 'Internal conversation, on the other ads',
        does: 'The same, for each ad.',
      },
    ],
    notShown: [
      'No change asked: there is no "Send to editor"; the agency sends nothing to the editor.',
      'Sent: "Sent to the editor … by …" under the feedback; the status reads "With the editor", then "New version to review" once the editor resubmits (09-01).',
    ],
    read: [
      'apps/main/src/modules/editing/pages/ClientBatchPage.vue',
      'apps/api/app/Modules/Editing/Services/ClientAdFeedback.php (sendToEditor)',
    ],
  },

  // ---- "rework": with the editor ------------------------------------------------------------------------------------------------

  '09-14': {
    title: "The editor's round from the client",
    seed: 'rework',
    signIn: EDNA,
    url: (ids) => `/editor/jobs/${ids.job}/revisions`,
    ready: '[data-test="editor-revision-client"]',
    parts: [
      // The first picture ends under the player's buttons with the heading of the ad's card (their numbers stand below them).
      {
        from: 'top',
        to: '[data-test^="ad-state-"]',
        title: "The round: the ads, the player, the agency's note and the client's comments",
      },
      {
        from: '[data-test^="ad-play-"]',
        to: 'bottom',
        title: 'Under the player: the ad sent back, and the upload of its next version',
      },
    ],
    who: "The editor of the job (here Edna). The agency sees the same round from the job's review page. The client never sees this page, and the editor never sees the client's names.",
    what: "A revision round opened by the client's feedback: the ads the brand asked changes on, the agency's note, the client's comments under \"From the client\" (each to tick when done, or to ask the agency about), and the agency's internal comments. The editor uploads a new version of each ad sent back and resubmits.",
    how: 'Editor → Revisions → the job (or the bell).',
    state:
      'Round 2 of the job (round 1 was the agency\'s own, in stage 08). Ada sent Vera\'s change on Hook A to Edna with a note. Under "From the client", Vera\'s comment at 0:02 with its drawing, labelled "Client"; under Comments, Ada\'s internal comment at 0:01. Hooks B and C are approved and locked. No new version yet, so Resubmit is shut.',
    usual:
      'Read the note and the comments; tick each client comment when done; upload the new version; Resubmit.',
    controls: [
      {
        sel: '[data-test="editor-revision-page"] nav a',
        label: 'Revisions',
        does: 'The path to this page; "Revisions" goes back to the list of rounds.',
        next: 'Revisions opens (08-13).',
      },
      {
        sel: '[data-test="editor-revision-job"]',
        label: 'Job brief and files',
        does: "The job's page: the script, the clips, the brand kit, the files and Questions.",
        next: "The job's page opens (08-08).",
      },
      {
        sel: '[data-test="editor-revision-resubmit"]',
        label: /^Resubmit · \d+\/\d+ fixed$/,
        name: 'Resubmit',
        does: 'Sends the new versions to the agency. Shut until every ad sent back has a new version.',
        next: 'The agency reviews them; its batch reads "New version to review" (09-01).',
      },
      {
        sel: '[data-test^="editor-revision-ad-"]',
        label: /Hook A/,
        line: 1,
        name: 'Hook A',
        does: 'The ads of the job: the one sent back marked "Changes requested", the approved ones locked.',
        next: 'That ad shows here.',
      },
      {
        sel: '[data-test^="editor-revision-version-"]',
        label: /^V1/,
        line: 1,
        name: 'A version',
        does: 'The versions of the ad; "Sent back" marks the one the comments are on.',
        next: 'The player shows that version.',
      },
      ...PLAYER,
      {
        sel: '[data-test^="editor-revision-client-tick-"]',
        label: /^Mark the client's comment/,
        name: 'Done',
        does: "Ticks the client's comment as done. Only the agency and the editor see the tick.",
        next: 'The comment is struck through.',
      },
      {
        sel: '[data-test^="editor-revision-client-"]:not([data-test*="-tick-"]):not([data-test*="-item-"]):not([data-test*="-drawing-"]):not([data-test*="-done-"]):not([data-test*="-hint"])',
        label: /The label is hard to read here/,
        name: "The client's comment",
        does: "Moves the player to the comment's moment and shows the client's drawing.",
        next: 'The player stops at 0:02 with the red box.',
      },
      {
        sel: '[data-test="editor-revision-client"] [data-test^="review-reply-open-"]',
        label: 'Ask the agency',
        does: "A question about the client's comment, to the agency only. The client never sees it.",
        next: 'A box opens under the comment, with Send; the agency answers there.',
      },
      {
        sel: '[data-test^="ad-play-"]',
        label: /^0:18/,
        name: "The ad's picture",
        does: 'The current version of the ad sent back, small, with its length.',
        next: 'The player above shows it.',
      },
      {
        sel: '[data-test^="ad-new-version-"]',
        label: 'Upload V2',
        does: "Uploads the next version of this ad, the one with the client's changes.",
        next: 'The computer\'s file window opens; the upload runs with a bar and Cancel. Then the ad reads "New version uploaded" and Resubmit counts it.',
      },
      {
        sel: '[data-test^="ad-version-play-"]',
        label: /^Play ad \d+, version \d+$/,
        name: 'Play (a version)',
        does: 'Plays that version in the player above.',
        next: 'The player shows that version.',
      },
      {
        sel: '[data-test^="ad-version-download-"]',
        label: /^Download ad \d+, version \d+$/,
        name: 'Download (a version)',
        does: 'Downloads that version.',
        next: 'The browser saves the file.',
      },
    ],
    also: [
      {
        sel: '[data-test^="editor-revision-ad-"]',
        name: 'Hook B and Hook C',
        does: 'Each shows that ad; both are approved and locked.',
      },
      {
        sel: '[data-test^="review-marker-"]',
        name: 'The marks on the timeline',
        does: "One mark for each comment: the client's (CL, never with a name) and the agency's. Pressing a mark moves the player to that comment's moment.",
      },
      {
        sel: '[data-test="review-filter-all"], [data-test="review-filter-open"], [data-test="review-filter-done"]',
        name: 'All, Open and Done (above the comments)',
        does: "Show all the agency's comments, the open ones, or the ones ticked as done; each with its count.",
      },
      {
        sel: '[data-test^="review-comment-time-"], [data-test^="review-reply-open-"]',
        name: "The moment and Reply on Ada's internal comment",
        does: 'The moment moves the player there; Reply answers the agency.',
      },
    ],
    notShown: [
      'A round opened by the agency (stage 08): the line "Sent back by …" instead of "Changes asked by the client …", and no "From the client".',
      'After the new version is uploaded: replies close on the old version; Resubmit opens.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorRevisionPage.vue',
      'core/i18n/locales/en/app.json (app.editing.revisions, app.editing.client.editor)',
    ],
  },

  // ---- "again": ready to send again; Summer's batches ------------------------------------------------------------------------

  '09-15': {
    title: 'Sending a batch again',
    seed: 'again',
    signIn: ADA,
    url: (ids) => batchPage(ids),
    ready: '[data-test="client-batch-send-again"]',
    who: WHO_AGENCY,
    what: 'When every ad the brand asked to change has a new version approved by the agency, the batch is "Ready to send again". "Send again" sends the new versions into the same batch; the ads the brand approved stay as they were.',
    how: 'Wave → Editing → Deliverables → the batch; or "Send again" on its row under "Client batches".',
    state:
      'Edna\'s new version of Hook A is approved by Ada. The brand still has the earlier one: "A newer version exists than the one the client has". Hooks B and C were approved by Vera.',
    usual: 'Press Send again.',
    controls: [
      {
        sel: '[data-test="client-batch-back"]',
        label: 'Back to the deliverables',
        does: "Back to the wave's deliverables.",
        next: 'The deliverables open (09-01).',
      },
      {
        sel: '[data-test^="client-batch-open-"]',
        label: 'Open in the player',
        does: 'Opens the ad as the brand judged it (09-12).',
        next: "The ad's page opens.",
      },
      {
        sel: '[data-test="client-batch-downloads"]',
        label: 'Allow downloads of approved ads',
        does: 'As on 09-04.',
        next: 'Saved at once.',
        who: 'An admin or a manager.',
      },
      {
        sel: '[data-test="client-batch-preview"]',
        label: 'Preview as client',
        does: 'As on 09-04: here it shows the versions the brand has now.',
        next: 'The preview opens over the page.',
        opens: {
          sel: '[data-test="client-ad-preview"]',
          what: 'the preview (as 09-03)',
          close: '[data-test="client-ad-preview-close"]',
        },
      },
      {
        sel: '[data-test="client-batch-send-again"]',
        label: 'Send again',
        does: 'Sends the newer approved versions to the brand, in this batch.',
        next: 'The steps read "Sent · sending 2"; the brand is told by e-mail, and the batch reads "New version to review" for them. The agency sees "Waiting for the client · sending 2".',
        who: 'An admin or a manager.',
      },
    ],
    also: [
      {
        sel: '[data-test^="client-batch-open-"]',
        name: 'Open in the player, on the other ads',
        does: 'The same, for each ad.',
      },
      {
        sel: '[data-test^="client-feedback-thread-"], [data-test^="client-feedback-internal-"]',
        name: 'The conversations of each ad in the feedback',
        does: 'As on 09-13.',
      },
    ],
    notShown: [
      'Nothing newer: "No ad has a newer approved version than the one the client has." and no Send again.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/ClientBatchPage.vue',
      'apps/api/app/Modules/Editing/Services/ClientAdBatches.php (sendAgain)',
    ],
  },

  '09-06': {
    title: "The client's Ads",
    seed: 'again',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads`,
    ready: '[data-test="ads-heading"]',
    who: WHO_CLIENT,
    what: 'Every batch the agency sent to the brand, in three groups: To review, With your agency, Approved. The Library tab holds every ad the brand approved (09-18).',
    how: "The Ads tab of the portal's header. With only one batch ever sent, the tab opens that batch directly.",
    state:
      'Vera sent her feedback on "Mira · first look" and on two batches of the second wave, "Oatvane Summer"; they are with the agency. "Eva and Hana · summer ads" waits for her.',
    usual: 'Open a batch under "To review".',
    controls: [
      {
        sel: '[data-test="ads-tab-batches"]',
        label: 'Batches',
        does: 'The batches, as here.',
        next: 'This list.',
      },
      {
        sel: '[data-test="ads-tab-library"]',
        label: 'Library',
        does: 'Every ad the brand approved, ready for its media team.',
        next: 'The Library opens (09-18).',
      },
      {
        sel: '[data-test^="ads-batch-open-"]',
        label: 'Open',
        does: 'Opens the batch.',
        next: "The batch opens (09-07); with one creator in it, straight at the creator's ads (09-08).",
      },
    ],
    also: [
      {
        sel: '[data-test^="ads-group-fold-"]',
        name: 'To review, With your agency, Approved',
        does: 'Each group folds or opens; its number counts its batches. "To review" is open; a group with nothing in it is shut.',
      },
    ],
    notShown: ['Nothing sent yet: "No ads have been sent to you yet."'],
    read: [
      'apps/portal/src/pages/AdsPage.vue',
      'apps/portal/src/i18n/locales/en.json (ads.list, ads.status)',
    ],
  },

  '09-07': {
    title: 'A batch of several creators, for the client',
    seed: 'again',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads/${ids.s09_approved}`,
    ready: '[data-test="ads-batch-title"]',
    who: WHO_CLIENT,
    what: "A batch with more than one creator: a folder for each, with how many of its ads are decided. A batch of one creator opens straight at that creator's ads (09-08).",
    how: 'Ads → a batch (09-06), or Review on Home (09-05).',
    state:
      'The second wave\'s batch "Eva and Hana · summer ads": two creators in Slovakia, three ads each, with the agency\'s message. Vera has not begun.',
    usual: 'Open a folder; decide every ad; Submit at the bottom.',
    controls: [
      {
        sel: '[data-test="ads-batch-all"]',
        label: /.+/,
        name: 'All ads and the library',
        does: 'Back to every batch.',
        next: 'Ads opens (09-06).',
      },
      {
        sel: '[data-test^="ads-folder-"]',
        label: /Eva Sova/,
        name: 'Eva Sova',
        does: "Opens the creator's ads.",
        next: "The creator's ads open (as 09-08).",
      },
      {
        sel: '[data-test="ads-submit-open"]',
        label: /^Submit feedback to /,
        name: 'Submit feedback to Catalyst',
        does: 'As on 09-08. Shut until every ad of the batch is decided.',
        next: 'A box confirms (09-10).',
      },
    ],
    also: [
      {
        sel: '[data-test^="ads-folder-"]',
        name: 'Hana Breza',
        does: 'The same, for the other creator.',
      },
    ],
    notShown: ['Feedback sent and downloads on: "Download … approved ads" above the folders.'],
    read: [
      'apps/portal/src/pages/AdBatchPage.vue',
      'apps/portal/src/i18n/locales/en.json (ads.batch)',
    ],
  },

  // ---- "signed": approved -------------------------------------------------------------------------------------------------------

  '09-01': {
    title: "A wave's deliverables, with its client batches",
    seed: 'signed',
    signIn: ADA,
    url: (ids) => deliverables(ids, ids.summer),
    ready: '[data-test="client-batches"] [data-test^="client-batch-status-"]',
    repeats: [
      {
        sel: '[data-test^="deliverables-creator-"]',
        keep: 2,
        say: 'Dora Lipa and Zora Mak follow, three ads each, as above.',
      },
    ],
    who: WHO_AGENCY,
    what: 'Every ad of the wave, grouped by creator, with its state; on the right the wave\'s counts and "Client batches": each batch sent to the brand, with its status, its counts, and what the agency has to do next.',
    how: 'Wave → Editing → Deliverables.',
    state:
      'The second wave, "Oatvane Summer", with four creators. Its four batches show the four statuses the example cannot hold at one time: "Eva · first look" was withdrawn; "Eva and Hana · summer ads" is approved by the client; Dora\'s changes are with the editor; Zora\'s new version waits for the agency\'s review. Every approved creator is already in a batch, so "Send to client" is shut.',
    usual: 'Open a batch to see what the brand said and what comes next.',
    controls: [
      {
        sel: '[data-test="wave-deliverables-back"]',
        label: "Back to the wave's editing",
        does: "Back to the wave's Editing tab.",
        next: 'The Editing tab opens (stage 08).',
      },
      {
        sel: '[data-test^="deliverables-job-link-"]',
        label: /.+/,
        name: 'Review ads',
        does: "Opens the job's review of its ads.",
        next: 'The review opens (stage 08).',
      },
      {
        sel: '[data-test^="deliverables-play-"]',
        label: /^Play ad \d+, version \d+$/,
        name: 'Play',
        does: "Plays the ad's current version.",
        next: 'The ad plays in a box over the page.',
      },
      {
        sel: '[data-test^="deliverables-download-"]',
        label: /^Download ad \d+, version \d+$/,
        name: 'Download',
        does: "Downloads the ad's current version.",
        next: 'The browser downloads the file.',
      },
      {
        sel: '[data-test="send-to-client-open"]',
        label: 'Send to client',
        does: 'Sends approved ads to the brand as a batch (09-02). Shut here: every approved creator is already in a batch ("Every approved job is already in a batch").',
        next: 'The box "Send to client" opens (09-02).',
        who: 'An admin or a manager.',
        opens: {
          sel: '[data-test="send-to-client-dialog"]',
          what: 'the box "Send to client" (09-02)',
          shut: 'every approved job of the wave is already in a batch',
        },
      },
      {
        sel: 'a[data-test^="client-batch-"]:has-text("Eva · first look")',
        label: /Eva · first look/,
        name: 'Eva · first look: Withdrawn',
        does: 'A batch the agency took back before the brand looked. The brand no longer sees it.',
        next: 'The batch opens: "Withdrawn … by …", nothing to press.',
      },
      {
        sel: 'a[data-test^="client-batch-"]:has-text("Eva and Hana")',
        label: /Eva and Hana · summer ads/,
        name: 'Eva and Hana · summer ads: Approved by the client',
        does: "The brand approved every ad. They are in the brand's ad library (09-17).",
        next: 'The batch opens, every step done.',
      },
      {
        sel: 'a[data-test^="client-batch-"]:has-text("Dora · first look")',
        label: /Dora · first look/,
        name: 'Dora · first look: With the editor',
        does: 'The brand asked for a change; the agency sent it to the editor, who works on it (09-14).',
        next: 'The batch opens at the step "Editor".',
      },
      {
        sel: 'a[data-test^="client-batch-"]:has-text("Zora · first look")',
        label: /Zora · first look/,
        name: 'Zora · first look: New version to review',
        does: 'The editor resubmitted: the agency reviews the new version (stage 08\'s review), then the batch is "Ready to send again" (09-15).',
        next: 'The batch opens at the step "Agency review".',
      },
    ],
    also: [
      {
        sel: '[data-test^="deliverables-job-link-"]',
        name: "The other jobs' links",
        does: 'The same, for each job.',
      },
      {
        sel: '[data-test^="deliverables-play-"], [data-test^="deliverables-download-"]',
        name: 'Play and Download on the other ads',
        does: 'The same, for each ad.',
      },
    ],
    notShown: [
      'Nothing sent yet: "Nothing sent to the client yet." under "Client batches", and "Send to client" open once a creator\'s ads are all approved (09-02).',
      'Waiting for the client (09-04), Feedback received (09-13), Ready to send again (09-15): pictured on the batch page of the example; "Ready to send again" also has "Send again" under the row.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/WaveDeliverablesPage.vue',
      'editing/components/DeliverablesView.vue, ClientBatchesRail.vue, SendToClientDialog.vue',
      'editing/clientBatchView.ts',
      'apps/api/app/Modules/Editing/Services/ClientAdBatchProgress.php (forAgency)',
    ],
  },

  '09-16': {
    title: 'Approved ads, ready to download',
    seed: 'signed',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads/${ids.batch}/c/${ids.slot}`,
    ready: '[data-test="ads-folder-title"]',
    who: WHO_CLIENT,
    what: 'Once the brand has approved every ad of a batch and sent it, the batch is done: each ad shows "Approved", and while the agency allows downloads, each can be downloaded, or all at once.',
    how: 'Ads → the batch (under "Approved").',
    state:
      'Ada sent the new version of Hook A; Vera approved it and sent. Every ad of "Mira · first look" is approved. Downloads are on.',
    usual: 'Download the ads for the media team, here or from the Library (09-18).',
    controls: [
      {
        sel: '[data-test="ads-folder-back"]',
        label: /.+/,
        name: 'All ads and the library',
        does: 'Back to every batch, and the Library.',
        next: 'Ads opens (09-06).',
      },
      {
        sel: '[data-test="ads-approved-download"]',
        label: /^Download \d+ approved ads?$/,
        name: 'Download 3 approved ads',
        does: 'Downloads every approved ad of the batch, one after another.',
        next: 'A line counts them: "Downloading 1 of 3…", then "3 ads downloaded."',
      },
      {
        sel: '[data-test="ads-cards"] button[aria-label^="Play"]',
        label: /^V\d+ \d+:\d\d$/,
        name: 'The ad (Hook A)',
        does: 'Opens the ad in the player, read only.',
        next: 'The player opens (as 09-09), with the decision sent.',
      },
      {
        sel: '[data-test^="ads-card-download-"]',
        label: /^Download /,
        name: 'Download',
        does: 'Downloads this ad.',
        next: 'The browser downloads the file.',
      },
    ],
    also: [
      {
        sel: '[data-test="ads-cards"] button[aria-label^="Play"]',
        name: 'The other ads',
        does: 'Each opens that ad in the player.',
      },
      {
        sel: '[data-test^="ads-card-download-"]',
        name: 'Download on the other ads',
        does: 'The same, for each ad.',
      },
    ],
    notShown: [
      'Downloads off: no Download buttons; the Library says "Downloads are off for these ads. Ask your agency for the files."',
    ],
    read: [
      'apps/portal/src/pages/AdFolderPage.vue',
      'ads/ApprovedDownloads.vue',
      'apps/api/app/Modules/Editing/Services/ClientAdLibrary.php (downloadItem)',
    ],
  },

  '09-17': {
    title: "The brand's ad library, agency side",
    seed: 'signed',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}?tab=library`,
    ready: '[data-test="brand-ad-library"] [data-test^="brand-ad-library-item-"]',
    who: "The agency's team. Play for everyone; Download for an admin or a manager, always (the batch's switch limits the brand's people only).",
    what: 'Every ad the brand approved, by wave and creator, ready to hand to their media team. The wave with the newest approval is open; the others are folded with their count.',
    how: 'Brands → the brand → the tab "Ad library".',
    state:
      '"Oatvane Spring" is open: Mira Novak\'s three approved ads. "Oatvane Summer" is folded, with its approved ads (the six of "Eva and Hana · summer ads", and the two Vera approved in each of the two batches she sent changes on).',
    usual: "Filter by wave or creator; play an ad; download one, a creator's, or a wave's.",
    controls: [
      {
        sel: '[data-test="brand-detail-tab-library"]',
        label: 'Ad library',
        does: "This tab: the brand's approved ads.",
        next: 'This page.',
      },
      {
        sel: '[data-test="brand-detail-tab-brand"]',
        label: 'Brand',
        does: "The brand's own page: its details, kit, client people and waves.",
        next: "The brand's page opens (stage 01).",
      },
      {
        sel: '[data-test="brand-ad-library-wave"]',
        label: 'Wave',
        does: 'Shows one wave only, or all.',
        next: 'The list shows that wave.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the list of waves' },
      },
      {
        sel: '[data-test="brand-ad-library-creator"]',
        label: 'Creator',
        does: 'Shows one creator only, or all.',
        next: 'The list shows that creator.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the list of creators' },
      },
      {
        sel: '[data-test^="brand-ad-library-fold-"]',
        label: /Oatvane Spring/,
        name: 'Oatvane Spring',
        does: 'Folds or opens the wave.',
        next: 'The wave folds; pressed again, it opens.',
      },
      {
        sel: '[data-test^="brand-ad-library-all-wave-"]',
        label: /^Download all \(\d+\)$/,
        name: 'Download all',
        does: 'Downloads every ad of the wave, one after another.',
        next: 'A line counts them.',
        who: 'An admin or a manager.',
      },
      {
        sel: '[data-test^="brand-ad-library-play-"]',
        label: /^\d+:\d\d$/,
        name: 'An ad (Hook A · V…)',
        does: 'Plays the ad.',
        next: 'The ad plays in a box over the page.',
      },
      {
        sel: '[data-test^="brand-ad-library-download-"]',
        label: /^Download /,
        name: 'Download',
        does: 'Downloads this ad.',
        next: 'The browser downloads the file.',
        who: 'An admin or a manager.',
      },
    ],
    also: [
      {
        sel: '[data-test^="brand-ad-library-fold-"]',
        name: 'Oatvane Summer (folded)',
        does: 'Opens the wave, with its count.',
      },
      {
        sel: '[data-test^="brand-ad-library-all-wave-"]',
        name: 'Download all, on Oatvane Summer',
        does: 'The same, for that wave.',
      },
      {
        sel: '[aria-label="Back to brands"], [data-test="brand-edit-btn"], [data-test="brand-archive-btn"]',
        name: "Back, Edit and Archive (the brand page's header)",
        does: "As on the brand's page (stage 01): back to Brands, edit the brand, archive it.",
      },
      {
        sel: '[data-test^="brand-ad-library-play-"], [data-test^="brand-ad-library-download-"]',
        name: 'Play and Download on the other ads',
        does: 'The same, for each ad.',
      },
    ],
    notShown: ['Nothing approved yet: "The brand has not approved any ad yet."'],
    read: [
      'apps/main/src/modules/editing/components/BrandAdLibrary.vue',
      'apps/main/src/modules/brands/pages/BrandDetailPage.vue (the tabs)',
      'apps/api/app/Modules/Editing/Services/ClientAdLibrary.php',
    ],
  },

  '09-18': {
    title: "The client's ad library",
    seed: 'signed',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/ads?tab=library`,
    ready: '[data-test="ads-library"] [data-test^="ads-library-item-"]',
    who: WHO_CLIENT,
    what: 'Every ad the brand approved, by wave and creator, ready for its media team. The wave with the newest approval is open, the others folded with their count. Download shows only where the agency allows downloads.',
    how: 'Ads → the tab "Library".',
    state:
      '"Oatvane Spring" is open, with Mira Novak\'s three approved ads; "Oatvane Summer" is folded with its count.',
    usual: 'Download all, or one ad at a time, and pass them to the media team.',
    controls: [
      {
        sel: '[data-test="ads-tab-batches"]',
        label: 'Batches',
        does: 'Back to the batches (09-06).',
        next: 'The batches.',
      },
      {
        sel: '[data-test="ads-tab-library"]',
        label: 'Library',
        does: 'This Library.',
        next: 'This page.',
      },
      {
        sel: '[data-test="ads-library-wave"]',
        label: 'Wave',
        does: 'Shows one wave only, or all.',
        next: 'The list shows that wave.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the list of waves' },
      },
      {
        sel: '[data-test="ads-library-creator"]',
        label: 'Creator',
        does: 'Shows one creator only, or all.',
        next: 'The list shows that creator.',
        opens: { sel: '.v-overlay--active .v-list', what: 'the list of creators' },
      },
      {
        sel: '[data-test^="ads-library-fold-"]',
        label: /Oatvane Spring/,
        name: 'Oatvane Spring',
        does: 'Folds or opens the wave.',
        next: 'The wave folds; pressed again, it opens.',
      },
      {
        sel: '[data-test^="ads-library-all-wave-"]',
        label: /^Download all \(\d+\)$/,
        name: 'Download all',
        does: 'Downloads every ad of the wave that may be downloaded, one after another.',
        next: 'A line counts them.',
      },
      {
        sel: '[data-test^="ads-library-item-"] button[aria-label^="Play"]',
        label: /^\d+:\d\d$/,
        name: 'An ad (Hook A · V…)',
        does: 'Plays the ad.',
        next: 'The ad plays in a box over the page.',
      },
      {
        sel: '[data-test^="ads-library-download-"]',
        label: /^Download /,
        name: 'Download',
        does: 'Downloads this ad.',
        next: 'The browser downloads the file.',
      },
    ],
    also: [
      {
        sel: '[data-test^="ads-library-fold-"]',
        name: 'Oatvane Summer (folded)',
        does: 'Opens the wave, with its count.',
      },
      {
        sel: '[data-test^="ads-library-all-wave-"]',
        name: 'Download all, on Oatvane Summer',
        does: 'The same, for that wave.',
      },
      {
        sel: '[data-test^="ads-library-item-"] button[aria-label^="Play"], [data-test^="ads-library-download-"]',
        name: 'Play and Download on the other ads',
        does: 'The same, for each ad.',
      },
    ],
    notShown: [
      'Nothing approved yet: "Ads you approve appear here."',
      'Downloads off for a wave: "Downloads are off for these ads. Ask your agency for the files." and no Download.',
    ],
    read: [
      'apps/portal/src/ads/AdLibrarySection.vue',
      'apps/portal/src/pages/AdsPage.vue',
      'apps/portal/src/i18n/locales/en.json (ads.library)',
    ],
  },
}

export const README_09 = {
  before: [
    'Edna\'s ads are approved by the agency (stage 08): the wave\'s Deliverables say so, and "Send to client" is open there.',
    'The client people of Oatvane can sign in to the portal (stage 01); client ad review is turned on for the agency.',
  ],
  next: [
    'Agency to client: "Send to client" (09-02) tells every client person of the brand by e-mail that ads are ready for review; the batch is on their Home (09-05) and in Ads (09-06). "Send again" (09-15) tells them again, and the batch reads "New version to review" for them.',
    'Client to agency: nothing reaches the agency until a client person presses Submit (09-10). Then the agency is told: the sender, the wave\'s creator and the admins and managers, by the bell and by e-mail. The batch reads "Feedback received: send to the editor" (09-13).',
    'Agency to editor: "Send to editor" (09-13) opens a revision round for the editor with the client\'s comments (labelled "Client", never with a name), the agency\'s notes and its internal comments (09-14). The editor is told (bell and e-mail).',
    'Editor to agency: the editor\'s Resubmit puts the new version in the agency\'s review (stage 08): "New version to review" (09-01); approved, the batch is "Ready to send again" (09-15).',
    'Client approves every ad: "Approved by the client" (09-01). The ads are in the brand\'s ad library for the agency (09-17) and the client (09-18), and downloadable while the agency allows it (09-16).',
  ],
}
