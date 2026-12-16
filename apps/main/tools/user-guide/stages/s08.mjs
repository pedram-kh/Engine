// Stage 08 of the picture user guide, "Editing": its screens (BUILT) and its README's words. Format: see ../screens.mjs and PLAN.md
// §4. The example moves through the seeder's steps "pool", "job", "review", "revision" and "delivered" (Guide\GuideStage08; the step
// "job" is GuideWalkSeeder's). The stage's pilot, 08-08 (the editor's job page), stays in ../screens.mjs at the step "job"; this
// stage's other screens come after it in the run (../screens.mjs places them so).
// - "pool" (08-01, 08-03 to 08-05, 08-07, 08-17, 08-18, 08-20): Mira's footage is approved, so her job is made, ready, in the open
//   pool. Fred Former is a staff member. Ada and Pat have two-step sign-in from here (Team and the admin app ask for it; the run types
//   their code: see shoot.mjs, totpFor). Nothing here is saved or sent: the job's window is left open,
//   unsaved, when the picture's page is closed.
// - "job" (08-06, 08-09, 08-10): Ada gave the job to Edna (the pilot's step). 08-09 uploads the first ad through the page, as Edna
//   would; 08-10 uploads the other two the same way and opens "Submit for review", never confirmed. The step "review" goes on from
//   there (it uploads only an ad that has no version).
// - "review" (08-02, 08-11, 08-12, 08-19): Edna sent the three ads; Ada has not decided yet. Ada sent Eli the editor's invitation
//   she typed in 08-01; 08-02 is the page of its link, opened from the e-mail (never written down: it holds a private token). 08-12 opens "Ask for changes" on Hook B and
//   types the note, never sent. Pat removed Fred from the agency.
// - "revision" (08-13, 08-14): Ada sent Hook B back with that note; a round is open for Edna.
// - "delivered" (08-15, 08-16): Edna uploaded V2 of Hook B and resubmitted; Ada approved every ad. Nothing is sent to Oatvane.
import { readFileSync } from 'node:fs'

import { ADA, EDNA, FRED, GUEST, PAT } from './people.mjs'
import { BRAND_TITLE } from './titles.mjs'

/** The pages of the example's wave. */
const wave = (ids) => `/brands/${ids.brand}/waves/${ids.wave}`

/** The walk's first version of an ad (Pl73WalkSeeder::V1, 18 s): what the seeder uploads, and what the pictures upload in the page. */
const V1 = 'pl72-ad-portrait-18s.mp4'

/** Ada's note on Hook B (Guide\GuideStage08::S08_CHANGES_NOTE): typed in 08-12, sent by the seeder at the step "revision". */
const CHANGES_NOTE =
  'The price is only spoken at the end. Put it on screen as well, for the last two seconds, as we agreed in the questions.'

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

/**
 * Uploads V1 into the first `max` ads of the upload page that have no file yet, one after another, through each ad's own file
 * field (what "Choose file" opens), and waits until each is saved with its picture.
 */
async function uploadMissing(page, max) {
  const buffer = readFileSync(`${process.env.UG_REPO}/apps/api/database/seeders/walk-media/${V1}`)
  for (let i = 0; i < max; i++) {
    const empty = page.locator('[data-test^="ad-card-"]:has([data-test^="ad-drop-"])')
    if ((await empty.count()) === 0) break
    const card = empty.first()
    const id = (await card.getAttribute('data-test')).replace('ad-card-', '')
    await card
      .locator(`[data-test="ad-input-${id}"]`)
      .setInputFiles({ name: V1, mimeType: 'video/mp4', buffer })
    await page
      .locator(`[data-test="ad-card-${id}"] [data-test="ad-version-current"]`)
      .waitFor({ state: 'visible', timeout: 90_000 })
    await page
      .locator(`[data-test="ad-progress-${id}"]`)
      .waitFor({ state: 'hidden', timeout: 30_000 })
  }
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.mouse.move(0, 0)
  await page.waitForTimeout(800)
}

/** A list of a select field, open under it. */
const LIST_OPENS = (what) => ({ sel: '.v-overlay--active .v-select__content', what })

/** The player of an ad, shared by the agency's review page and the editor's round (packages/client-view's ReviewPlayer). */
const PLAYER = [
  {
    sel: '[data-test="review-play"]',
    label: /^(Play|Pause)$/,
    name: 'Play',
    does: 'Plays or pauses the ad.',
    next: 'Pausing is where a comment is pinned.',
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
    does: 'Drag to a moment. The marks on it are comments.',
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

const WHO_EDITOR =
  "The editor the job is given to. An editor sees only their own jobs and the open pool, never the agency's brands, campaigns or creators."

/**
 * The team's screens (08-01, 08-02, 08-20). Held back by the stage 08 helper (2026-12-16) for two-step sign-in, which Team and the
 * admin app ask for; built since: Ada and Pat have it from the step "pool" (Guide\GuideStage08), and the run types their code.
 */
const TEAM_08 = {
  '08-20': {
    title: 'Removing a member of an agency',
    seed: 'pool',
    signIn: PAT,
    url: (ids) => `/agencies/${ids.agency}`,
    ready: '[data-testid="admin-agency-members-table"] tr:has-text("Fred Former")',
    prepare: async (page) => {
      // Pressed where they are, without scrolling: a box opened from a scrolled page is drawn shifted from its numbers.
      await page
        .locator('[data-testid="admin-agency-members-table"] tr:has-text("Fred Former")')
        .locator('[data-testid^="admin-agency-members-menu-"]')
        .evaluate((e) => e.click())
      await settle(page, '[data-testid^="admin-agency-members-remove-"]')
      await press(page, '[data-testid^="admin-agency-members-remove-"]')
      await settle(
        page,
        '[data-testid="admin-member-mfa-dialog-reason"] textarea:not(.v-textarea__sizer)',
      )
      await page
        .locator('[data-testid="admin-member-mfa-dialog-reason"] textarea:not(.v-textarea__sizer)')
        .fill('Fred left the agency at the end of November.')
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-testid="admin-member-mfa-dialog"]',
    who: "A platform admin (Catalyst's own staff), in the admin app.",
    what: "Ends a person's membership of an agency: they lose access at once (their next page is refused), their account is not deleted, and what they did keeps their name. An editor's unfinished jobs go back to the open pool. The agency's only admin cannot be removed.",
    how: "Admin app → Agencies → the agency → the Members card → ⋮ on the member's row → Remove from agency.",
    state:
      'Pat Platform opened the box for Fred Former, a staff member of Catalyst (invented), and typed a reason. Nothing is removed: the box is left open, and the run closes the page. (In the example Pat then removes Fred: 08-19 is what he sees.) The grey strip on top names the copy of Catalyst the admin app runs on: LOCAL in this guide; on the real one it is red and reads "PRODUCTION — ALL ACTIONS LOGGED".',
    usual: 'Write why (at least 10 characters), press Remove member.',
    controls: [
      {
        sel: '[data-testid="admin-member-mfa-dialog-reason"]',
        label: 'Reason',
        does: 'Why the person is removed; at least 10 characters. Kept only in the audit log: the person never sees it.',
        next: 'Remove member becomes pressable.',
      },
      {
        sel: '[data-testid="admin-member-mfa-dialog-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing changes.',
        next: 'The agency page, as before.',
      },
      {
        sel: '[data-testid="admin-member-mfa-dialog-confirm"]',
        // Above the button, inside the box: beside or below it the badge stood on Fred's row of the page behind, by his status.
        badge: 'above',
        label: 'Remove member',
        does: 'Removes the person from the agency.',
        next: 'The box closes with "Member removed. They have been emailed."; the row leaves the Members card. The person gets one e-mail saying their access has ended (without the reason); their next page is "You no longer have access to a workspace" (08-19) when this was their only agency.',
      },
    ],
    notShown: [
      'The agency\'s only admin: the box refuses it: "This is the agency\'s only admin. Make someone else an admin first."',
      'Member removal switched off: the ⋮ menu has no "Remove from agency".',
    ],
    read: [
      'apps/admin/src/modules/agencies/components/AgencyMembersCard.vue',
      'agencies/components/MemberMfaActionDialog.vue',
      'apps/admin/src/core/i18n/locales/en/agencies.json (admin.agencies.members.actions.remove_member)',
      'apps/api/app/Modules/Agencies/Services/MemberRemoval.php',
      'AgencyMembersCard.remove.spec.ts (test names)',
    ],
  },

  '08-01': {
    title: 'Inviting an editor',
    seed: 'pool',
    signIn: ADA,
    url: () => '/agency-users',
    ready: '[data-test="invite-user-btn"]',
    prepare: async (page) => {
      await press(page, '[data-test="invite-user-btn"]')
      await settle(page, '[data-test="invite-email"] input')
      await page.locator('[data-test="invite-email"] input').fill('eli@guide.example.test')
      await page.locator('[data-test="invite-role"]').click()
      await page
        .locator('.v-overlay--active .v-select__content .v-list-item', { hasText: 'Editor' })
        .first()
        .click()
      await page.waitForTimeout(400)
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-test="invite-user-modal"]',
    keepOpen: true,
    who: "An admin of the agency. The list of the agency's people (Team) shows the invitations; only an admin sees Invite user.",
    what: "An editor joins the agency the same way as anyone of its team: by an invitation to their e-mail address. The role Editor is new. An editor sees only the editor app: their jobs, the open pool, the revisions and the deliverables, never the agency's brands, campaigns or creators.",
    how: 'Side menu → Team → Invite user.',
    state:
      'Ada typed the address of an editor she wants to invite (eli@guide.example.test, invented) and chose the role Editor. Nothing is sent here: the window is left open, and the run closes the page. (In the example Ada then sends it: 08-02 is the page of its link.)',
    usual: 'Type the address, choose Editor, press Send invitation.',
    controls: [
      {
        sel: '[data-test="invite-email"]',
        label: 'Email address',
        does: 'The address the invitation goes to. For an editor it must be an address not used on Catalyst yet.',
        next: 'Send invitation becomes pressable.',
      },
      {
        sel: '[data-test="invite-role"] .v-field',
        label: 'Role',
        does: 'Admin, Manager, Staff or Editor. Editor is offered only while video editing is switched on for the agency.',
        next: 'A list of the roles opens under the field.',
        opens: LIST_OPENS('the list of roles'),
      },
      {
        sel: '[data-test="invite-cancel"]',
        label: 'Cancel',
        does: 'Closes the window; nothing is sent.',
        next: 'Team, as before.',
      },
      {
        sel: '[data-test="invite-submit"]',
        label: 'Send invitation',
        does: 'Sends the invitation by e-mail, with a link to accept it.',
        next: 'The window closes and Team says "Invitation sent to …"; the invitation waits in the list until it is accepted. When the address is already used on Catalyst, the window says "This address can\'t be used for an editor. Editors need an address that isn\'t used on Catalyst yet."',
      },
    ],
    notShown: [
      'Accepting: the person opens the link in the e-mail, makes an account (name and password) and lands in the editor app (My jobs, 08-06): 08-02.',
      'Video editing switched off for the agency: Editor is not in the list of roles.',
    ],
    read: [
      'apps/main/src/modules/agency-users/components/InviteUserModal.vue',
      'agency-users/pages/AgencyUsersPage.vue',
      'agency-users/pages/AcceptInvitationPage.vue (the states after the link, PL-7.1 "unavailable")',
      'core/i18n/locales/en/app.json (app.agencyUsers.invite, app.agencyUsers.roles)',
      'InviteUserModal.spec.ts (test names)',
    ],
  },

  '08-02': {
    title: "An editor's invitation: making the account",
    seed: 'review',
    signIn: GUEST,
    // The page of the link in the invitation e-mail, read from the guide's mail catcher and opened; the link carries the invitation's
    // private token, so it is never written down (the API's log hides query strings: make.sh).
    open: async (page, ids, mailLink) => {
      await page.goto(await mailLink('eli@guide.example.test', /[?&]token=/))
    },
    url: () => '/accept-invitation',
    ready: '[data-test="accept-invitation-create-account"]',
    // From the top to the card's end; its empty sides are cut (ruling H2), as on the portal's sign-in (01-04).
    parts: [{ from: 'top', to: '[data-test="auth-card"]' }],
    who: 'The person invited as an editor, with no account on Catalyst yet (an editor needs an address that is new to Catalyst).',
    what: 'The page of the link in the invitation e-mail. A new editor gives a name and a password: the account is made and joins the agency as an editor in one step.',
    how: 'The link in the invitation e-mail the agency sent from Team (08-01).',
    state:
      'Ada sent the invitation she typed in 08-01 to eli@guide.example.test (invented), with the role Editor. Eli opened the link: nothing is typed yet.',
    usual: 'Type your first and last name, a password twice, and press "Create account & join".',
    controls: [
      {
        sel: '[data-test="auth-locale-switcher"]',
        label: 'Language',
        does: 'The language of this page, as on the sign-in page.',
        next: 'A list of the languages opens under the field; the page changes at once.',
        opens: LIST_OPENS('the list of languages'),
      },
      {
        sel: '[data-test="create-account-email"] .v-field',
        label: 'Email',
        does: 'The address the invitation was sent to. It cannot be changed here: the account is made for this address.',
        next: 'Nothing: it only shows the address.',
      },
      {
        sel: '[data-test="create-account-first-name"] .v-field',
        label: 'First name',
        does: 'Your first name, as the agency will see it.',
        next: 'Type it.',
      },
      {
        sel: '[data-test="create-account-last-name"] .v-field',
        label: 'Last name',
        does: 'Your last name.',
        next: 'Type it.',
      },
      {
        sel: '[data-test="create-account-password"] .v-field',
        label: 'Password',
        does: 'The password of the new account.',
        next: 'Type it.',
      },
      {
        sel: '[data-test="create-account-password-confirmation"] .v-field',
        label: 'Confirm password',
        does: 'The same password again.',
        next: 'Type it.',
      },
      {
        sel: '[data-test="create-account-submit"]',
        label: 'Create account & join',
        does: 'Makes the account and accepts the invitation, in one step.',
        next: '"Welcome to Catalyst! You\'re now a Editor." for a moment, then the editor app opens on My jobs (08-06). A mistake in a field is said under that field.',
      },
      {
        sel: '[data-test="create-account-sign-in-link"]',
        label: 'Sign in',
        does: '"Already have an account?": the sign-in page, then back to this invitation.',
        next: 'The sign-in page opens.',
      },
    ],
    notShown: [
      'An address that cannot take an editor invitation (a creator, a member of an agency, or an editor of another agency): "This invitation can\'t be used" and "This invitation can\'t be accepted with this account. Ask the agency that invited you." It never says where the address is known.',
      'Signed in already with the invited address (an account with no agency): "You\'ve been invited", "You\'re being invited to join Catalyst as Editor." and "Accept invitation".',
      'A link that has expired, was used already, or does not exist: one plain card each, saying so.',
    ],
    read: [
      'apps/main/src/modules/agency-users/pages/AcceptInvitationPage.vue',
      'agency-users/api/invitations.api.ts (preview, accept, create-account)',
      'core/i18n/locales/en/app.json (app.invitation.accept)',
      'modules/auth/layouts/AuthLayout.vue (the language)',
      'apps/api/app/Modules/Agencies/Services/EditorInvitationRules.php',
      'apps/api/app/Modules/Agencies/Mail/InviteAgencyUserMail.php (the link)',
      'core/router/guards.ts (an editor lands on My jobs)',
    ],
  },
}

export const BUILT_08 = {
  ...TEAM_08,
  '08-03': {
    title: "The brand's editing kit",
    seed: 'pool',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="brand-editing-kit"] [data-test="brand-editing-kit-empty"]',
    parts: [
      {
        from: '[data-test="brand-editing-kit"]',
        to: '[data-test="brand-editing-kit"]',
        title: 'The Editing kit card of the brand page',
      },
    ],
    scope: '[data-test="brand-editing-kit"]',
    titleRow: BRAND_TITLE.titleRow,
    also: [...BRAND_TITLE.also],
    who: 'An admin or a manager uploads and removes files; a staff member sees the list and downloads. An editor gets the files with every job of the brand (08-08).',
    what: "The files every editor needs for this brand's ads: music, the logo, fonts, the end card, anything else. They go with every editing job of the brand, beside the creator's clips.",
    how: 'Brands → the brand → the card "Editing kit".',
    state:
      'Oatvane\'s kit is empty in this example, so the card says "The brand kit is empty." Nothing is uploaded.',
    usual: 'Choose the kind of file, press Upload and pick the file; repeat for each file.',
    controls: [
      {
        sel: '[data-test="brand-editing-kit-kind"]',
        label: 'Kind of file',
        does: 'What the next file is: Music, Logo, Font, End card or Other. Editors see it beside the file.',
        next: 'A list of the kinds opens under the field.',
        opens: LIST_OPENS('the list of kinds'),
      },
      {
        sel: '[data-test="brand-editing-kit-upload"]',
        label: 'Upload',
        does: 'Picks a file from the computer and uploads it: any file type, up to 500 MB.',
        next: "The computer's file window opens. While the file uploads, a bar shows how far it is, with Cancel; then the file is in the list with Download and Remove.",
      },
    ],
    notShown: [
      'A file in the kit: each has its name, kind and size, Download and (admin or manager) Remove. Remove asks first in a box: "Remove this file?" "… will no longer be given to editors." (Cancel or Remove).',
      'A file larger than 500 MB is refused before it uploads: "This file is larger than 500 MB."',
      'A staff member: no kind and no Upload; the list and Download only.',
    ],
    read: [
      'apps/main/src/modules/editing/components/BrandEditingKit.vue',
      'brands/pages/BrandDetailPage.vue',
      'editing/kitUpload.ts',
      'core/i18n/locales/en/app.json (app.editing.kit)',
      'BrandEditingKit.spec.ts (test names)',
    ],
  },

  '08-04': {
    title: "The wave's Editing tab",
    seed: 'pool',
    signIn: ADA,
    url: (ids) => `${wave(ids)}/editing`,
    ready: '[data-test="wave-editing-jobs-table"]',
    who: "The agency's team: an admin or a manager gives jobs to editors and changes the settings; a staff member sees them (View).",
    what: "Every editing job of the wave, one for each creator's script once her footage is approved, with its stage, its ads, its editor and its due day; below, what the editors deliver for this wave.",
    how: "The wave's page → Editing.",
    state:
      'Mira\'s footage is approved (stage 07), so her job "Mira Novak — Script 1" is ready to edit and in the open pool: no editor yet, no ad uploaded. The settings are the wave\'s: format 9:16, 15 to 30 seconds, edits due 7 days before go-live.',
    usual:
      'Press Manage on a job to give it to an editor (08-05). Set the format and lengths once for the wave.',
    controls: [
      {
        sel: '[data-test="wave-editing-back"]',
        label: 'Back to the wave',
        name: 'Back (the arrow)',
        does: "Back to the wave's page.",
        next: "The wave's page opens (02-06).",
      },
      {
        sel: '[data-test="wave-editing-deliverables"]',
        label: 'Deliverables',
        does: 'Every ad of the wave, grouped by creator (08-16).',
        next: 'The deliverables page opens.',
      },
      {
        sel: '[data-test^="wave-editing-open-"]',
        label: 'Manage',
        does: "Opens the job's window: its editor, its due day, notes for the editor and the questions thread.",
        next: "The job's window opens (08-05).",
        opens: {
          sel: '[data-test="editing-job-panel"]',
          what: "the job's window",
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="wave-editing-ratio-9:16"]',
        label: '9:16',
        name: 'Format',
        does: 'The shapes the ads are made in; one or more. Each editor sees them on the job.',
        next: 'Kept when Save is pressed.',
      },
      {
        sel: '[data-test="wave-editing-min"]',
        // Its badge inside its own outline (as ruling d of 2026-12-16 allows): beside the three fields of one row, the badge of the
        // middle one stood over the 16:9 box and read as its number.
        badge: 'inside',
        label: 'Shortest length (seconds)',
        does: 'The shortest an ad may be. For information: nothing is refused because of it.',
        next: 'As above.',
      },
      {
        sel: '[data-test="wave-editing-max"]',
        // Its badge inside its own outline (as ruling d of 2026-12-16 allows): beside the three fields of one row, the badge of the
        // middle one stood over the 16:9 box and read as its number.
        badge: 'inside',
        label: 'Longest length (seconds)',
        does: 'The longest an ad may be.',
        next: 'As above.',
      },
      {
        sel: '[data-test="wave-editing-due-days"]',
        // Its badge inside its own outline (as ruling d of 2026-12-16 allows): beside the three fields of one row, the badge of the
        // middle one stood over the 16:9 box and read as its number.
        badge: 'inside',
        label: 'Edits due (days before go-live)',
        does: "How many days before the wave goes live the edits are due. A job's due day starts from it.",
        next: 'As above.',
      },
      {
        sel: '[data-test="wave-editing-subtitles"]',
        label: 'Subtitles',
        does: 'What to do about subtitles, in a few words.',
        next: 'As above.',
      },
      {
        sel: '[data-test="wave-editing-placement"]',
        label: 'Placement',
        does: 'Where the ads will run.',
        next: 'As above.',
      },
      {
        sel: '[data-test="wave-editing-end-card"]',
        label: 'End card',
        does: 'What the last frames show.',
        next: 'As above.',
      },
      {
        sel: '[data-test="wave-editing-spec-save"]',
        label: 'Save',
        does: 'Saves the settings for the wave.',
        next: '"Saved." shows beside the button; the editors see the new settings on their jobs.',
      },
    ],
    also: [
      {
        sel: '[data-test^="wave-editing-ratio-"]:not([data-test="wave-editing-ratio-9:16"])',
        name: 'The other formats',
        does: 'Each another shape the ads may be made in, ticked or not as the first one is. Here only 9:16 is ticked.',
      },
    ],
    notShown: [
      'Review ads: a job whose ads were sent for review has a "Review ads" button in its row (08-11).',
      'A staff member: View instead of Manage, and the settings are shut, with no Save.',
      'No job yet: "No jobs yet. A job is made when a creator\'s footage is approved."',
    ],
    read: [
      'apps/main/src/modules/editing/pages/WaveEditingPage.vue',
      'editing/components/WaveEditingSpecCard.vue',
      'editing/components/EditingJobPill.vue',
      'core/i18n/locales/en/app.json (app.editing.agency)',
      'WaveEditingPage.spec.ts (test names)',
    ],
  },

  '08-05': {
    title: 'Giving a job to an editor',
    seed: 'pool',
    signIn: ADA,
    url: (ids) => `${wave(ids)}/editing`,
    ready: '[data-test="wave-editing-jobs-table"]',
    prepare: async (page) => {
      await press(page, '[data-test^="wave-editing-open-"]')
      await settle(page, '[data-test="editing-job-panel"] [data-test="editing-job-panel-editor"]')
      await page.locator('[data-test="editing-job-panel-editor"]').click()
      await page
        .locator('.v-overlay--active .v-select__content .v-list-item', { hasText: 'Edna Editor' })
        .first()
        .click()
      await page.waitForTimeout(400)
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-test="editing-job-panel"]',
    keepOpen: true,
    who: 'An admin or a manager of the agency. A staff member opens the same window with View: everything shown, nothing to change.',
    what: "One job's window: who edits it, by when, the agency's notes for the editor, and the questions the editor asks about this job.",
    how: "The wave's page → Editing → Manage on the job's row (08-04).",
    state:
      "Mira's job is ready and in the open pool. Ada chose Edna Editor in the list; she has not pressed Assign. Nothing is saved: the window is left open, and the run closes the page. (In the example Ada then assigns it: the pilot 08-08 starts from there.)",
    usual:
      'Choose the editor and press Assign; set a due day and notes if needed, each with its Save.',
    controls: [
      {
        sel: '[data-test="editing-job-panel-close"]',
        label: 'Close',
        name: 'Close (the cross)',
        does: 'Closes the window. What was not saved is lost.',
        next: 'The Editing tab, as before.',
      },
      {
        sel: '[data-test="editing-job-panel-editor"]',
        label: 'Choose an editor',
        does: 'The agency\'s editors. With none yet, the list says "This agency has no editors yet. Invite one from Team." (08-01).',
        next: 'A list of the editors opens under the field.',
        opens: LIST_OPENS('the list of editors'),
      },
      {
        sel: '[data-test="editing-job-panel-assign-btn"]',
        label: 'Assign',
        does: 'Gives the job to the chosen editor. Shut until an editor is chosen. On a job that has an editor it reads Reassign.',
        next: "The job leaves the open pool and is the editor's; the editor is told in the app (bell) and by e-mail if their settings allow it. A job taken from an editor is told to that editor too (bell).",
      },
      {
        sel: '[data-test="editing-job-panel-due"]',
        label: 'Due day',
        does: "The day the job's ads are due. It starts from the wave's setting (08-04).",
        next: 'Kept when the Save beside it is pressed; the editor sees it on the job.',
      },
      {
        sel: '[data-test="editing-job-panel-due-save"]',
        label: 'Save',
        name: 'Save (the due day)',
        does: 'Saves the due day.',
        next: '"Saved." shows in the window.',
      },
      {
        sel: '[data-test="editing-job-panel-notes"]',
        label: 'Notes for the editor',
        does: 'Anything the editor should know about this job, beside the script and the settings.',
        next: 'Kept when the Save under it is pressed; the editor reads them on the job page.',
      },
      {
        sel: '[data-test="editing-job-panel-notes-save"]',
        label: 'Save',
        name: 'Save (the notes)',
        does: 'Saves the notes.',
        next: '"Saved." shows in the window.',
      },
      {
        sel: '[data-test="editing-job-panel"] [data-test="notes-expand"]',
        label: 'Expand notes',
        name: 'Expand (the questions)',
        does: "Opens the job's questions in a tall panel at the side, for a long thread.",
        next: 'The panel opens at the side; Escape closes it.',
        opens: { sel: '[data-test="questions-sheet"]', what: 'the questions in a tall panel' },
      },
      {
        sel: '[data-test="editing-job-panel"] [data-test="editing-thread-input"]',
        label: 'Your question',
        name: 'The questions thread',
        does: "The thread between the agency and the job's editor: the editor's questions and the agency's answers (the same thread as on the editor's job page, 08-08). Empty until someone writes.",
        next: 'Send puts the message in the thread.',
      },
      {
        sel: '[data-test="editing-job-panel"] [data-test="editing-thread-send"]',
        label: 'Send',
        does: 'Sends the message. Shut while the field is empty.',
        next: "It appears in the thread with the time; the job's editor is told in the app (bell).",
      },
    ],
    notShown: ['A staff member: the editor, the due day and the notes are read only.'],
    read: [
      'apps/main/src/modules/editing/components/EditingJobPanel.vue',
      'editing/components/EditingQuestions.vue, EditingQuestionsThread.vue',
      'editing/pages/WaveEditingPage.vue (the window)',
      'apps/api/app/Modules/Editing/Services/EditingNotifier.php (who is told)',
      'core/i18n/locales/en/app.json (app.editing.agency)',
    ],
  },

  '08-07': {
    title: 'The open pool',
    seed: 'pool',
    signIn: EDNA,
    url: () => '/editor/pool',
    ready: '[data-test^="editing-pool-row-"]',
    who: 'Every editor of the agency. A job in the pool is one no editor has yet; the agency gives it to someone (08-05), or an editor claims it here.',
    what: 'The jobs ready to edit that nobody has taken. Claiming a job makes it yours: it moves to My jobs and leaves the pool for everyone else.',
    how: 'Editor app → Open pool in the side menu, or "Browse open pool" on My jobs (08-06).',
    state:
      "Mira's footage was approved, so her job is in the pool. No editor has it yet (in the example Ada then gives it to Edna, 08-05).",
    usual: 'Read the job (press its name), then Claim it if you will edit it.',
    controls: [
      {
        sel: '[data-test^="editing-pool-row-"] a',
        label: /^Mira Novak — Script 1/,
        line: 1,
        name: 'A job',
        does: 'The job: the creator and the script, then the brand, the wave and the due day.',
        next: 'The job page opens with "Start editing" in place of the downloads and the thread (08-08 shows the page once the job is yours).',
      },
      {
        sel: '[data-test^="editing-claim-"]',
        label: 'Claim',
        does: 'Takes the job at once (there is no confirm box).',
        next: "The job's page opens and the job is in My jobs; the agency's admins and managers are told in the app (bell). When another editor was quicker, the pool says so and the job leaves the list.",
      },
    ],
    notShown: [
      'Empty pool: "The pool is empty. New jobs appear here when footage is approved."',
      'New jobs: every editor of the agency is told in the app (bell) when new jobs come into the pool of a wave, at most once a day for each wave.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorPoolPage.vue',
      'editing/components/EditingPoolCard.vue',
      'apps/api/app/Modules/Editing/Services/EditingNotifier.php',
      'EditingPoolCard.spec.ts (test names)',
    ],
  },

  '08-17': {
    title: "The editor's settings",
    seed: 'pool',
    signIn: EDNA,
    url: () => '/editor/settings',
    ready: '[data-test="editor-settings-page"]',
    who: "Every editor, for their own account. The agency's settings are its admins' (an editor never sees them).",
    what: 'The editor\'s own settings: their name and address, the language of the screens and the look, which notifications they get, and two-step sign-in. The full list of notifications (/editor/notifications) is the same list every reader has: it opens from the bell\'s "View all notifications" (00-03) and is not pictured again here: newest first, each with its time, pressing one marks it read and opens its page.',
    how: "Editor app → Settings in the side menu, or the person's menu → Settings (00-03).",
    state:
      'Edna Editor, signed in; the screens in English, the dark look; two-step sign-in is off.',
    usual: 'Change the language once; choose which notifications you want by e-mail.',
    controls: [
      {
        sel: '[data-test="editor-settings-locale"]',
        label: 'Language',
        does: 'The language of the screens (and of the e-mails Catalyst sends you).',
        next: 'A list of the languages opens under the field; the screens change at once.',
        opens: LIST_OPENS('the list of languages'),
      },
      {
        sel: '[data-test="theme-toggle"]',
        own: true,
        label: 'Theme',
        name: 'Theme (light or dark)',
        does: 'The sun for the light look, the moon for the dark one.',
        next: 'The screens change at once.',
      },
      {
        sel: '[data-test="editor-settings-notifications"]',
        label: /.+/,
        name: 'Notification settings',
        does: "Which notifications you get, and how: in the app, by e-mail. The editor's own kinds: a job given to you, an answer from the agency, changes asked, a job approved, new jobs in the pool.",
        next: "The notification settings open (the same page the agency and the creators have, with the editor's kinds only).",
      },
      {
        sel: '[data-test="editor-settings-2fa"]',
        label: 'Turn on two-step sign-in',
        does: 'A code from an app on your phone at every sign-in, beside the password.',
        next: 'The page to set it up opens. Once it is on, the line reads "Two-step sign-in is on" and leads to the page to turn it off.',
      },
    ],
    notShown: [
      'The notifications list (/editor/notifications): see above; the bell and its list are explained in 00-03.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorSettingsPage.vue',
      'notifications/pages/NotificationsPage.vue (the shared list)',
      'core/i18n/locales/en/app.json (app.editing.settings)',
    ],
  },

  '08-18': {
    title: 'A page an editor cannot open',
    seed: 'pool',
    signIn: EDNA,
    url: () => '/editor/not-available',
    ready: '[data-test="editor-not-available"]',
    who: 'An editor who follows a link to a page of the agency app (a brand, a campaign, a creator).',
    what: 'An editor opens only their own jobs, the open pool, the revisions, the deliverables and their settings. Any other page of the agency app shows this, instead of the page.',
    how: "An editor opens a link to one of the agency's pages (from an e-mail, say).",
    state:
      "Edna Editor followed a link to an agency page. The page's own sentence names only the jobs and the open pool; Revisions, Deliverables and Settings in the side menu open too.",
    usual: 'Press Go to My jobs.',
    controls: [
      {
        sel: '[data-test="editor-not-available-back"]',
        label: 'Go to My jobs',
        does: 'Back to the editor app.',
        next: 'My jobs opens (08-06).',
      },
    ],
    notShown: [],
    read: [
      'apps/main/src/modules/editing/pages/EditorNotAvailablePage.vue',
      'apps/main/src/core/router/guards.ts (requireAgencyMember: an editor is sent here)',
    ],
  },

  '08-06': {
    title: "The editor's jobs",
    seed: 'job',
    signIn: EDNA,
    url: () => '/editor/jobs',
    ready: '[data-test^="editor-job-row-"]',
    who: WHO_EDITOR,
    what: "The editor's home: the jobs given to them or claimed from the pool, with their stage and due day, four counts across the top, and the open pool beside.",
    how: 'Editor app → My jobs in the side menu (the first page after signing in).',
    state:
      'Ada gave Mira\'s job to Edna (08-05): one job, "Editing", no ad uploaded yet, with its due day on the right. The pool is empty.',
    usual: 'Press a job to open it (08-08); look at Open pool for more work.',
    controls: [
      {
        sel: '[data-test="editor-browse-pool"]',
        label: 'Browse open pool',
        does: 'The jobs nobody has yet.',
        next: 'The open pool opens (08-07).',
      },
      {
        sel: '[data-test="editor-count-ready"]',
        // Inside its own card (as ruling d of 2026-12-16 allows): in the gap between two cards a badge read as the next card's.
        badge: 'inside',
        label: /^Ready to edit/,
        line: 1,
        name: 'Ready to edit',
        does: 'How many jobs wait in the open pool.',
        next: 'The open pool opens.',
      },
      {
        sel: '[data-test="editor-count-changes"]',
        // Inside its own card (as ruling d of 2026-12-16 allows): in the gap between two cards a badge read as the next card's.
        badge: 'inside',
        label: /^Changes requested/,
        line: 1,
        name: 'Changes requested',
        does: 'How many of your jobs were sent back with changes.',
        next: 'Revisions opens (08-13).',
      },
      {
        sel: '[data-test="editor-jobs-search"]',
        label: 'Search jobs',
        does: 'Finds a job by the creator, the brand or the wave.',
        next: 'The list keeps only the jobs that match.',
      },
      {
        sel: '[data-test="editor-jobs-stage"] [data-test="agency-filter-pill-button"]',
        label: /^stage/i,
        name: 'Stage',
        does: 'Shows the jobs of one stage only: Editing, In review, Changes requested…',
        next: 'A list of the stages opens under it.',
        opens: { sel: '.agency-filter-pill__list', what: 'the list of stages' },
      },
      {
        sel: '[data-test="editor-jobs-show-finished"]',
        label: /^Show finished/,
        name: 'Show finished',
        does: 'Shows the approved jobs too; the number says how many there are.',
        next: 'The list grows by them.',
      },
      {
        sel: '[data-test^="editor-job-row-"]',
        label: /Mira Novak — Script 1/,
        name: 'A job',
        does: 'One line per job: the creator and the script, the brand and the wave, the market, the stage and the due day.',
        next: "The job's page opens (08-08); a job sent back opens its round (08-14).",
      },
    ],
    notShown: [
      'No job yet: "No jobs yet. Jobs appear here when a creator\'s footage is approved."',
      'The pool beside the list shows up to three jobs and "View all open jobs"; here it is empty.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorJobsPage.vue',
      'editing/components/EditingPoolCard.vue',
      'agency/components/AgencyKpiCard.vue, AgencyFilterPill.vue',
      'EditorJobsPage.spec.ts (test names)',
    ],
  },

  '08-09': {
    title: 'Uploading the final ads',
    seed: 'job',
    signIn: EDNA,
    url: (ids) => `/editor/jobs/${ids.job}/upload`,
    ready: '[data-test="editor-upload-title"]',
    prepare: async (page) => {
      await uploadMissing(page, 1)
    },
    who: WHO_EDITOR,
    what: "One place for each ad of the job (one per hook, with the shared body): the editor uploads the finished export of each, sees its picture and length beside the wave's settings, and sends the job for review once every ad has a file.",
    how: "The job's page (08-08) → Upload final ads.",
    state:
      'Edna uploaded the first ad (V1, 18 seconds, the file pl72-ad-portrait-18s.mp4); the other two have no file yet, so Submit for review is shut and says what is missing.',
    usual:
      "Drop each ad's export on its place (or press it to choose the file); when every ad has a file, press Submit for review (08-10).",
    controls: [
      {
        sel: '[data-test="editor-upload-page"] a[aria-label="Back"]',
        label: 'Back',
        name: 'Back (the arrow)',
        does: "Back to the job's page.",
        next: "The job's page opens (08-08).",
      },
      {
        sel: '[data-test="editor-upload-page"] nav a',
        label: 'My jobs',
        does: 'The path to this page; "My jobs" goes back to the list.',
        next: 'My jobs opens (08-06).',
      },
      {
        sel: '[data-test="editor-upload-page"] nav a',
        nth: 1,
        label: 'Mira Novak — Script 1',
        name: 'The job (in the path)',
        does: "The job's page.",
        next: "The job's page opens (08-08).",
      },
      {
        sel: '[data-test="editor-upload-submit"]',
        label: 'Submit for review',
        does: 'Sends the job to the agency for review. Shut until every ad has a version; the line under it says what is missing.',
        next: 'A box asks first (08-10).',
        opens: { shut: 'two ads have no file yet', sel: '[data-test="editor-upload-confirm"]' },
      },
      {
        sel: '[data-test^="ad-play-"]',
        label: /^0:18/,
        name: "The ad's picture",
        does: 'The picture of the current version, with its length. Pressing it plays the ad in its place.',
        next: 'The ad plays in the card.',
      },
      {
        sel: '[data-test^="ad-new-version-"]',
        label: 'Upload V2',
        does: 'Uploads a new version of this ad (before Submit); the newest is the current one.',
        next: "The computer's file window opens; then the upload runs as for the first file.",
      },
      {
        sel: '[data-test^="ad-version-play-"]',
        label: 'Play ad 1, version 1',
        name: 'Play (a version)',
        does: 'Plays that version in its card.',
        next: 'The ad plays in the card.',
      },
      {
        sel: '[data-test^="ad-version-download-"]',
        label: 'Download ad 1, version 1',
        name: 'Download (a version)',
        does: 'Downloads that version, with a name made for it.',
        next: 'The browser saves the file.',
      },
      {
        sel: '[data-test^="ad-drop-"]',
        label: /^Drop the final export here/,
        line: 1,
        name: 'Drop the final export here',
        does: "An ad with no file yet: drop its export here, or press it to choose the file. MP4 or MOV, up to 2 GB; the wave's format is shown as a reminder.",
        next: 'The upload starts at once: a bar with the percentage and Cancel; then the picture and the length show, and the version is listed.',
      },
    ],
    also: [
      {
        sel: '[data-test^="ad-drop-"]',
        name: 'Drop the final export here (on Ad 3)',
        does: 'The same as on Ad 2.',
      },
    ],
    notShown: [
      'Uploading: a bar shows the percentage, with Cancel; when the connection drops, the upload is kept and Resume carries on.',
      'A browser that cannot read the file: "This browser cannot read this file, so there is no picture and no length. The file is still uploaded as it is."',
      'After Submit: "In review. The page is read only until the review comes back."',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorUploadPage.vue',
      'editing/components/AdCard.vue',
      'editing/adUpload.ts, adMedia.ts',
      'core/i18n/locales/en/app.json (app.editing.ads)',
      'EditorUploadPage.spec.ts (test names)',
    ],
  },

  '08-10': {
    title: 'Sending the ads for review',
    seed: 'job',
    signIn: EDNA,
    url: (ids) => `/editor/jobs/${ids.job}/upload`,
    ready: '[data-test="editor-upload-title"]',
    prepare: async (page) => {
      await uploadMissing(page, 3)
      await press(page, '[data-test="editor-upload-submit"]')
      await settle(page, '[data-test="editor-upload-confirm-send"]')
    },
    shot: 'screen',
    scope: '[data-test="editor-upload-confirm"]',
    who: WHO_EDITOR,
    what: 'The last question before the ads go to the agency: after this the editor cannot upload or change the ads until the review comes back.',
    how: 'The upload page (08-09) → Submit for review, once every ad has a file.',
    state:
      'Edna uploaded all three ads (V1 of each). Nothing is sent: the box is left open, and the run closes the page. (In the example Edna then sends them: 08-11.)',
    usual: 'Press Submit for review.',
    controls: [
      {
        sel: '[data-test="editor-upload-confirm"] .v-card-actions .v-btn:not([data-test])',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent.',
        next: 'The upload page, as before.',
      },
      {
        sel: '[data-test="editor-upload-confirm-send"]',
        label: /.+/,
        name: 'Submit for review',
        does: "Sends the job's ads to the agency.",
        next: 'The page says "Sent for review. The page is now read only."; the job reads "In review". The agency\'s admins and managers are told in the app (bell).',
      },
    ],
    notShown: [],
    read: [
      'apps/main/src/modules/editing/pages/EditorUploadPage.vue (the confirm box)',
      'apps/api/app/Modules/Editing/Services/EditingNotifier.php (submitted: bell only)',
    ],
  },

  '08-11': {
    title: 'Reviewing the ads',
    seed: 'review',
    signIn: ADA,
    url: (ids) => `${wave(ids)}/editing/jobs/${ids.job}/review`,
    ready: '[data-test="review-decision"]',
    who: "The agency's team: an admin, a manager or a staff member reviews and decides. An editor never sees this page.",
    what: 'Every ad of the job, one at a time, in a player: comments pinned to a moment (with a drawing on the picture if needed), and the decision on each ad: Approve, or Ask for changes. When every ad is approved, the job is approved and the ads are ready for the client.',
    how: "The wave's page → Editing → Review ads on the job's row (08-04); or the editor's bell \"Ads sent for review\".",
    state:
      'Edna sent the three ads (V1 of each). Nobody has looked yet: "Ads approved: 0 of 3", no comment. The first ad, Hook A, is open.',
    usual:
      'Play each ad; pause and comment where something should change; Approve it, or Ask for changes (08-12); go to the next ad above the player.',
    controls: [
      {
        sel: '[data-test="review-back"]',
        label: "Back to the wave's editing",
        name: 'Back (the arrow)',
        does: "Back to the wave's Editing tab.",
        next: 'The Editing tab opens (08-04).',
      },
      {
        sel: '[data-test^="review-ad-"]',
        label: /Hook A/,
        line: 1,
        name: 'An ad',
        does: "The job's ads, each with its state; the open one is marked.",
        next: 'That ad opens in the player.',
      },
      {
        sel: '[data-test^="review-version-"]',
        label: /^V1/,
        line: 1,
        name: 'A version',
        does: "The ad's versions (V1, V2…); the current one is marked. An older one can be watched with its comments.",
        next: 'The player shows that version.',
      },
      ...PLAYER,
      {
        sel: '[data-test="review-approve"]',
        label: 'Approve',
        does: 'Approves this ad at once (there is no confirm box). An approved ad is locked: no new version.',
        next: "The ad reads Approved; when it is the last one, the job is approved and the editor and the agency's admins and managers are told in the app (bell).",
      },
      {
        sel: '[data-test="review-ask-changes"]',
        label: 'Ask for changes',
        does: 'Sends this ad back to the editor, with a note.',
        next: 'A box opens for the note (08-12).',
        opens: {
          sel: '[data-test="review-changes-dialog"]',
          what: 'the box to ask for changes',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="review-tab-comments"]',
        label: /^Comments/,
        name: 'Comments',
        does: 'The comments on this ad, with their times.',
        next: 'The panel below shows the comments.',
      },
      {
        sel: '[data-test="review-tab-script"]',
        label: 'Script',
        does: 'The hook and the lines of this ad, in both languages.',
        next: 'The panel below shows the script.',
      },
      {
        sel: '[data-test="review-tab-details"]',
        label: 'Details',
        does: "The ad's file, format, length and size, the creator, the market, the versions and the decisions so far.",
        next: 'The panel below shows the details.',
      },
      {
        sel: '[data-test="review-composer-input"]',
        label: /.+/,
        name: 'A comment',
        does: 'A comment at the paused moment.',
        next: 'Kept when Comment is pressed.',
      },
      {
        sel: '[data-test="review-composer-draw"]',
        label: /.+/,
        name: 'Draw',
        does: 'Draw on the picture to show what you mean (on a computer; not on a phone).',
        next: 'Drawing tools appear over the video; the drawing goes with the comment.',
      },
      {
        sel: '[data-test="review-composer-send"]',
        label: 'Comment',
        does: 'Saves the comment at that moment, with its drawing.',
        next: 'It appears in the list with its time; the editor sees it on the round (08-14) when the ad is sent back.',
      },
    ],
    also: [
      {
        sel: '[data-test^="review-ad-"]',
        name: 'The other ads',
        does: 'Each opens that ad in the player, as the first one does.',
      },
      {
        sel: '[data-test="review-filter-all"], [data-test="review-filter-open"], [data-test="review-filter-done"]',
        name: 'All, Open and Done (above the comments)',
        does: 'Show all the comments, the open ones, or the ones the editor ticked as done; each with its count.',
      },
    ],
    notShown: [
      'Approved: the decision part reads "V1 approved by … on …. The ad is locked."',
      'Ready for the client: when every ad is approved, a line says so, with a way to the deliverables (08-16).',
      'An older version: a line says which version is current, with "Show V…".',
    ],
    read: [
      'apps/main/src/modules/editing/pages/AgencyReviewPage.vue',
      'editing/review/DecisionPanel.vue, ReviewScriptTab.vue, ReviewDetailsTab.vue',
      'packages/client-view/src/player/ReviewPlayer.vue, CommentComposer.vue, CommentList.vue, EarlierComments.vue',
      'core/i18n/locales/en/app.json (app.editing.review)',
      'AgencyReviewPage.spec.ts (test names)',
    ],
  },

  '08-12': {
    title: 'Asking for changes on an ad',
    seed: 'review',
    signIn: ADA,
    url: (ids) => `${wave(ids)}/editing/jobs/${ids.job}/review`,
    ready: '[data-test="review-decision"]',
    prepare: async (page) => {
      await page.locator('[data-test^="review-ad-"]').nth(1).click()
      await page.waitForTimeout(800)
      await press(page, '[data-test="review-ask-changes"]')
      await settle(page, '[data-test="review-changes-note"] textarea:not(.v-textarea__sizer)')
      await page
        .locator('[data-test="review-changes-note"] textarea:not(.v-textarea__sizer)')
        .fill(CHANGES_NOTE)
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    shot: 'screen',
    scope: '[data-test="review-changes-dialog"]',
    who: "The agency's team: an admin, a manager or a staff member.",
    what: 'Sends one ad back to the editor with a note. The first ad sent back opens a round of changes for the editor; the other ads of the job wait for their own decision.',
    how: 'Review ads (08-11) → the ad → Ask for changes.',
    state:
      "On the second ad, Hook B, Ada typed what to change: the price, now only spoken at the end, is to be on screen as well, as Edna asked in the job's questions (08-08). Nothing is sent: the box is left open, and the run closes the page. (In the example Ada then sends it: 08-13.)",
    usual:
      'Write what to change (or leave comments on the picture first); press Send to the editor.',
    controls: [
      {
        sel: '[data-test="review-changes-note"]',
        label: 'Note for the editor',
        does: 'What to change. Needed when this version has no comment; with comments it may stay empty.',
        next: 'The editor reads it at the top of the round (08-14).',
      },
      {
        sel: '[data-test="review-changes-cancel"]',
        label: 'Cancel',
        does: 'Closes the box; nothing is sent.',
        next: 'The review page, as before.',
      },
      {
        sel: '[data-test="review-changes-send"]',
        label: 'Send to the editor',
        does: 'Sends the ad back.',
        next: 'The ad reads "Changes requested" and its decision part says so with the note. The editor is told in the app (bell) and, for the first ad of a round, by e-mail if their settings allow it; the job is in their Revisions (08-13).',
      },
    ],
    notShown: [
      'No note and no comment: Send to the editor stays shut. The line under the note (in the picture) says why: "Write a note: this version has no comments, so the editor needs to know what to change."',
    ],
    read: [
      'apps/main/src/modules/editing/review/DecisionPanel.vue (the box)',
      'apps/api/app/Modules/Editing/Services/EditingReview.php (what a change opens)',
      'apps/api/app/Modules/Editing/Services/EditingNotifier.php',
    ],
  },

  '08-19': {
    title: 'No workspace any more',
    seed: 'review',
    signIn: FRED,
    url: () => '/no-workspace',
    ready: '[data-test="no-workspace-page"]',
    // From the logo row down to the card (the main app's sign-in layout): the empty top of the page is left out (G2).
    parts: [{ from: '.auth-layout__header', to: '[data-test="auth-card"]' }],
    who: 'Someone whose only agency removed them (a member or an editor), when they sign in or open their next page.',
    what: 'One plain page for a person with no agency and no creator account: it names no agency, shows no menu and offers only Sign out.',
    how: 'Comes by itself, on any page, once the person has no workspace left.',
    state:
      "Pat, the platform admin, removed Fred Former from the agency Catalyst (the admin app's agency page, 08-20). Fred signed in again: this is all he sees. He was also told by e-mail that his access has ended.",
    usual: 'Press Sign out; ask the agency to invite you again if it is a mistake.',
    controls: [
      {
        sel: '[data-test="auth-locale-switcher"]',
        label: 'Language',
        does: 'The language of this page, as on the sign-in page.',
        next: 'A list of the languages opens under the field; the page changes at once.',
        opens: LIST_OPENS('the list of languages'),
      },
      {
        sel: '[data-test="no-workspace-sign-out"]',
        label: 'Sign out',
        does: 'Signs out. There is no confirm box.',
        next: 'The sign-in page opens.',
      },
    ],
    notShown: [],
    read: [
      'apps/main/src/modules/auth/pages/NoWorkspacePage.vue',
      'apps/main/src/core/router/guards.ts (requireAuth, requireNoWorkspace)',
      'apps/api/app/Modules/Agencies/Services/MemberRemoval.php (the e-mail)',
    ],
  },

  '08-13': {
    title: "The editor's revisions",
    seed: 'revision',
    signIn: EDNA,
    url: () => '/editor/revisions',
    ready: '[data-test^="editor-revisions-row-"]',
    who: WHO_EDITOR,
    what: 'The editor\'s jobs the agency sent back ("Changes requested"), each with its round; then the ones resubmitted and waiting for the agency again.',
    how: 'Editor app → Revisions in the side menu (its count says how many are sent back); or the bell "Changes requested".',
    state: "Ada sent Hook B of Mira's job back (08-12): round 1 is open.",
    usual: 'Press the job to open its round (08-14).',
    controls: [
      {
        sel: '[data-test^="editor-revisions-row-"]',
        label: /^Mira Novak — Script 1/,
        line: 1,
        name: 'A job sent back',
        does: 'The job, its brand and wave, the round, the stage and the due day.',
        next: 'The round opens (08-14).',
      },
    ],
    notShown: [
      'Nothing sent back: "No job of yours has been sent back."',
      'Resubmitted: the job moves to "Resubmitted, waiting for review" until the agency decides again.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorRevisionsPage.vue',
      'core/i18n/locales/en/app.json (app.editing.revisions)',
      'EditorRevisionsPage.spec.ts (test names)',
    ],
  },

  '08-14': {
    title: 'A round of changes',
    seed: 'revision',
    signIn: EDNA,
    url: (ids) => `/editor/jobs/${ids.job}/revisions`,
    ready: '[data-test="editor-revision-title"]',
    parts: [
      {
        from: 'top',
        to: '[data-test^="ad-state-"]',
        title: "The round: the ads, the player and the reviewer's note",
      },
      {
        from: '[data-test^="ad-play-"]',
        to: 'bottom',
        title: 'Under the player: the ad sent back, and the upload of its next version',
      },
    ],
    who: WHO_EDITOR,
    what: "One job sent back: its ads (the ones sent back marked, the approved ones locked), the player with the comments and drawings of the version sent back, the reviewer's note, and the upload of the next version. Resubmit sends the job back to the agency once every ad sent back has a new version.",
    how: 'Revisions (08-13) → the job; or My jobs → the job, when it is sent back.',
    state:
      'Round 1: Ada sent Hook B back with her note; Hook A and Hook C wait for her decision. Hook B is open. Nothing is uploaded yet: "Resubmit · 0/1 fixed" is shut.',
    usual:
      'Read the note and the comments; upload the new version under the player; press Resubmit when every ad sent back has one.',
    controls: [
      {
        sel: '[data-test="editor-revision-page"] nav a',
        label: 'Revisions',
        does: 'The path to this page; "Revisions" goes back to the list.',
        next: 'Revisions opens (08-13).',
      },
      {
        sel: '[data-test="editor-revision-job"]',
        label: 'Job brief and files',
        does: "The job's page: the script, the clips, the brand kit and the questions.",
        next: "The job's page opens (08-08).",
      },
      {
        sel: '[data-test="editor-revision-resubmit"]',
        label: /^Resubmit · /,
        name: 'Resubmit',
        does: 'Sends the job back to the agency, with the new versions. Shut until every ad sent back has a new version; the line under it says how many are done.',
        next: 'The page says "Resubmitted. The agency reviews the new versions."; the agency\'s admins and managers are told in the app (bell).',
      },
      {
        sel: '[data-test^="editor-revision-ad-"]',
        label: /Hook B/,
        line: 1,
        name: 'An ad',
        does: "The job's ads with their state; the open one is marked. Approved ones are locked.",
        next: 'That ad opens in the player.',
        nth: 1,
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
        sel: '[data-test^="ad-play-"]',
        label: /^0:18/,
        name: "The ad's picture",
        does: 'The current version of the ad sent back, small, with its length.',
        next: 'The player above shows it.',
      },
      {
        sel: '[data-test^="ad-new-version-"]',
        label: 'Upload V2',
        does: 'Uploads the next version of this ad, the one with the changes.',
        next: 'The computer\'s file window opens; the upload runs with a bar and Cancel. Then the ad reads "New version uploaded" and Resubmit counts it.',
      },
      {
        sel: '[data-test^="ad-version-play-"]',
        label: 'Play ad 2, version 1',
        name: 'Play (a version)',
        does: 'Plays that version in the player above.',
        next: 'The player shows that version.',
      },
      {
        sel: '[data-test^="ad-version-download-"]',
        label: 'Download ad 2, version 1',
        name: 'Download (a version)',
        does: 'Downloads that version.',
        next: 'The browser saves the file.',
      },
    ],
    also: [
      {
        sel: '[data-test^="editor-revision-ad-"]',
        name: 'The other ads',
        does: 'Each opens that ad on this page, as Hook B does.',
      },
    ],
    notShown: [
      'Comments: when the agency (or later the client, 09-14) pinned comments to the picture, they are listed beside the player, each with a tick for "done" and Reply.',
      'Resubmitted: "Resubmitted. The agency reviews the new versions." and the page is read only.',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorRevisionPage.vue',
      'editing/components/AdCard.vue',
      'packages/client-view/src/player/ReviewPlayer.vue, CommentList.vue, EarlierComments.vue',
      'core/i18n/locales/en/app.json (app.editing.revisions)',
      'EditorRevisionPage.spec.ts (test names)',
    ],
  },

  '08-15': {
    title: "The editor's deliverables",
    seed: 'delivered',
    signIn: EDNA,
    url: () => '/editor/deliverables',
    ready: '[data-test="deliverables-view"]',
    who: WHO_EDITOR,
    what: "The ads of the editor's own jobs, wave by wave: each ad's picture, version and state, with Play and Download, and the wave's totals. Read only.",
    how: 'Editor app → Deliverables in the side menu.',
    state:
      "Edna uploaded V2 of Hook B and resubmitted; Ada approved every ad. The job is approved: three ads, Hook B in V2. The line \"Sending to the client comes in a later update.\" is the product's own words on the editor's side: the editor does not send to the client; the agency's admins and managers do, from their Deliverables (09-02).",
    usual: 'Look at what is approved; play or download a version.',
    controls: [
      {
        sel: '[data-test^="deliverables-play-"]',
        label: /^Play /,
        name: 'Play',
        does: "Plays the ad's current version in a window.",
        next: 'A window with the player opens; Close shuts it.',
        opens: { sel: '[data-test="deliverables-player"]', what: 'the player window' },
      },
      {
        sel: '[data-test^="deliverables-download-"]',
        label: /^Download /,
        name: 'Download',
        does: "Downloads the ad's current version, with a link made at that moment.",
        next: 'The browser saves the file.',
      },
    ],
    also: [
      {
        sel: '[data-test^="deliverables-play-"], [data-test^="deliverables-download-"]',
        name: 'Play and Download on each ad',
        does: 'The same as on the first ad, for that ad.',
      },
    ],
    notShown: [
      'Several waves: a field at the top chooses the wave.',
      'No job yet: "You have no jobs in any wave yet."',
    ],
    read: [
      'apps/main/src/modules/editing/pages/EditorDeliverablesPage.vue',
      'editing/components/DeliverablesView.vue',
      'EditorDeliverablesPage.spec.ts (test names)',
    ],
  },

  '08-16': {
    title: "The wave's deliverables",
    seed: 'delivered',
    signIn: ADA,
    url: (ids) => `${wave(ids)}/deliverables`,
    ready: '[data-test="deliverables-view"]',
    who: "The agency's team. Sending to the client is for an admin or a manager (09-01, 09-02).",
    what: "Every ad of the wave, grouped by creator, with the editor, the state of each ad and the wave's totals; whether the wave is ready for the client.",
    how: "The wave's page → Editing → Deliverables (08-04).",
    state:
      'Mira\'s job is approved: three ads, Hook B in V2, edited by Edna. Every ad of the wave is approved, so the wave is ready for the client. Nothing is sent yet: "Nothing sent to the client yet."',
    usual: 'Check the ads; play one if needed; then send them to the client (09-01).',
    controls: [
      {
        sel: '[data-test="wave-deliverables-back"]',
        label: "Back to the wave's editing",
        name: 'Back (the arrow)',
        does: "Back to the wave's Editing tab.",
        next: 'The Editing tab opens (08-04).',
      },
      {
        sel: '[data-test^="deliverables-job-link-"]',
        label: 'Review ads',
        does: "The job's review page, with every ad and its decisions.",
        next: 'Review ads opens (08-11).',
      },
      {
        sel: '[data-test^="deliverables-play-"]',
        label: /^Play /,
        name: 'Play',
        does: "Plays the ad's current version in a window.",
        next: 'A window with the player opens; Close shuts it.',
        opens: { sel: '[data-test="deliverables-player"]', what: 'the player window' },
      },
      {
        sel: '[data-test^="deliverables-download-"]',
        label: /^Download /,
        name: 'Download',
        does: "Downloads the ad's current version.",
        next: 'The browser saves the file.',
      },
    ],
    also: [
      {
        sel: '[data-test^="deliverables-play-"], [data-test^="deliverables-download-"]',
        name: 'Play and Download on each ad',
        does: 'The same as on the first ad, for that ad.',
      },
      {
        sel: '[data-test="send-to-client-open"]',
        name: 'Send to client',
        does: "Sends approved ads to the brand's people in the portal, in one batch (09-01, 09-02).",
        opens: {
          sel: '[data-test="send-to-client-dialog"]',
          what: 'the Send to client window',
          elsewhere: true,
        },
      },
    ],
    notShown: [
      'Not ready: a line at the top says "Not ready for the client yet" with "Ads approved: … of …".',
      'Sent: the Client batches card lists each batch with its state and counts (stage 09).',
    ],
    read: [
      'apps/main/src/modules/editing/pages/WaveDeliverablesPage.vue',
      'editing/components/DeliverablesView.vue, ClientBatchesRail.vue, SendToClientDialog.vue',
      'core/i18n/locales/en/app.json (app.editing.deliverables, app.editing.client.rail)',
      'WaveDeliverablesPage.spec.ts (test names)',
    ],
  },
}

export const README_08 = {
  before: [
    'Mira Novak filmed and submitted her footage, and the agency approved every clip (stage 07). Each of her scripts now has an editing job: here one job, "Mira Novak — Script 1", three ads (one for each hook: A, B and C, with the shared body).',
    "Ada, as an admin, and Pat, the platform admin, sign in with two-step sign-in (a 6-digit code from an authenticator app): Team (08-01) asks for it of anyone who opens it, unless a platform admin has exempted them, and the admin app (08-20) of every platform admin. Editors are members of the agency with the role Editor, invited from Team (08-01). An editor sees only the editor app: My jobs, Open pool, Revisions, Deliverables and Settings (00-03), never the agency's brands, campaigns or creators (08-18).",
    'Each wave has its editing settings (format, lengths, when edits are due: 08-04); each brand has its editing kit, the files every editor gets (08-03).',
  ],
  next: [
    "Agency to editor: a job is given to an editor from the wave's Editing tab (08-05), or an editor claims it from the open pool (08-07). A job given is told to the editor in the app (bell) and by e-mail if their settings allow it; a claim is told to the agency's admins and managers (bell). New jobs in the pool are told to every editor (bell, at most once a day for each wave).",
    "Editor to agency: questions about the job go in its thread (08-08); the agency's admins and managers are told in the app (bell), and so is the staff member who gave the job, if it was one; the editor is told of the answer (bell). When the editor sends the ads for review (08-10), the same agency people are told (bell).",
    "Agency to editor: the agency approves each ad or asks for changes (08-11, 08-12). The first ad sent back opens a round: the editor is told in the app (bell) and by e-mail if their settings allow it; the job is in their Revisions (08-13). The editor uploads a new version and resubmits (08-14); the agency is told (bell). When every ad is approved, the job is approved: the editor and the agency's admins and managers are told (bell).",
    "Platform to member: a platform admin can remove a person from an agency (08-20). They get one e-mail saying their access has ended; with no agency left, every page says so (08-19). An editor's unfinished jobs go back to the open pool.",
    "Agency to client (stage 09): once every ad of a job is approved, the wave's deliverables (08-16) are ready for the client; an admin or a manager sends them to the brand's people in the portal (09-01, 09-02).",
    'Agency to editor, at the start: an invitation is an e-mail with a link (08-01); the link opens the page where a new editor makes an account and joins (08-02). The link holds a private code: this guide never writes it down.',
  ],
}
