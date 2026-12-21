/**
 * AH-114 spec 5 — `shared-components-frozen`.
 *
 * The 21 `.vue` files below are in BOTH the agency and the creator import
 * closures (measured on `4780b8a6`, inventory §7.1): the creator web and the
 * creator native app render them. Ruling 9 (a) of AH-114 is that the agency
 * restyle edits NONE of them; agency-specific DOM is an agency-only fork
 * (`AgencyRelationshipInbox`, `AgencyRelationshipThreadView`,
 * `AgencyKpiCard`, `AgencyNotificationBell`) and everything else is scoped
 * CSS under the agency theme classes. `CKpiCard.vue` is added because the
 * admin dashboard renders it (it is not creator-shared).
 *
 * This is a content-hash pin, not a DOM snapshot: with no file edited the
 * hash is exact and cheaper than a render. It REPLACES the "polarity pin"
 * form proposed in the inventory (plan §9, ruling on §8 item 7).
 *
 * AH-115 (the creator restyle) is the chunk that is MEANT to change these
 * files. It updates the hashes on purpose, in the same commit as the edit.
 * Anyone else who sees this fail has edited a file the creator app renders.
 * Hashes are over the file text with CRLF normalised to LF.
 */

import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

const REPO_ROOT = path.resolve(__dirname, '../../../../..')

function sha256(file: string): string {
  const text = readFileSync(path.join(REPO_ROOT, file), 'utf8').replace(/\r\n/g, '\n')
  return createHash('sha256').update(text).digest('hex')
}

const FROZEN_COMPONENTS: ReadonlyArray<readonly [string, string]> = [
  [
    'apps/main/src/components/RichBrief.vue',
    '7f24a6898808a19b3ea0b05c90f189d7cb8af9463c9e04b3192cd376e3dadc3d',
  ],
  [
    'apps/main/src/components/ThemeToggle.vue',
    '37ec7a16dd2f4b0788f174ad45102cd89e87c96507055c7780102c8e20ce56c2',
  ],
  [
    'apps/main/src/modules/impersonation/components/ImpersonationBanner.vue',
    'b7a56fd099ccdd60c1e944d87260f3ff624c431985e05e453df2c3b8c25d8338',
  ],
  [
    // AH-119 walk: the inline image is the shared MessageImage (thumbnail button + lightbox) instead of a new-tab link; hash re-pinned (flag-off DOM for text-only messages is unchanged).
    // AH-119 Stage B: edit / delete actions, "edited" tag and deleted placeholder behind messages_v2_edit_search — intended edit, hash re-pinned (flag off renders the pre-Stage-B DOM, pinned in stageBFlagOffPins.json).
    // PL-6.1: an accepted applicant the agency has not told yet (422 message.creator_not_revealed): an info line and a disabled composer; renders only in that state, flag-off DOM unchanged — intended edit, hash re-pinned.
    // PL-6.1 last fixes (A4): the not-told line also shows above an enabled composer when the agency writes in the direct thread (agency-only, from the 422); flag-off DOM unchanged — intended edit, hash re-pinned.
    // AH-115 L2: look gate reads useNativeLook() (default false outside the creator shell) instead of isNativePlatform(); flag-off DOM unchanged.
    'apps/main/src/modules/messaging/components/ChatPanel.vue',
    '0787af1b0720ffd554be0537e5fd3372f03b97d42da71d52b4e4fec28d7c956c',
  ],
  [
    'apps/main/src/modules/messaging/components/ContactPicker.vue',
    'ae49c2d76f8a77a101f8e45686e93465bf2105b7ea06a5d7dc394e8a77ce8c63',
  ],
  [
    // AH-115 L2: look gate reads useNativeLook() (creator-only at runtime).
    // AH-115 L4: optional per-row tag (creator unified inbox); no tag renders the previous DOM.
    // AH-115 L4: opt-in dayAwareStamps (agency-inbox date rule); off renders the previous date.
    'apps/main/src/modules/messaging/components/RelationshipInbox.vue',
    '3b10b665a3d0ad0a30ec0c452748e505a909ffa1fa651b0f049a4bbeeb9e133a',
  ],
  [
    // AH-119 Stage B: edit / delete actions, "edited" tag and deleted placeholder behind messages_v2_edit_search — intended edit, hash re-pinned (flag off renders the pre-Stage-B DOM, pinned in stageBFlagOffPins.json).
    // AH-115 L2: look gate reads useNativeLook(); the native height rule also applies under the creator theme classes.
    'apps/main/src/modules/messaging/components/RelationshipThreadView.vue',
    '92fc22e944f1b841c62142f0a35c04cbdfc434812d80dc61994bdb9cd3c55a8f',
  ],
  [
    'apps/main/src/modules/messaging/components/ReportFallback.vue',
    'b205c540fa690d04cdefb9efbef09ef65da014ab6c9d80934cceca68e8243733',
  ],
  [
    // AH-115 (build 4 walk): creator look below md navigates to the page instead of a popover; above md
    // the popover gets creator-look classes. Without the look (any other mount) the DOM is unchanged.
    'apps/main/src/modules/notifications/components/NotificationBell.vue',
    '9dcd21903f5f8988f1390ac1e219c84c4e7c85f5aed6e68211b1208b78d7d82e',
  ],
  [
    // AH-118 C5: offer_edited body money — intended edit, hash re-pinned.
    // AH-115 L2: look gate reads useNativeLook() (default false: the agency feed is unchanged).
    // AH-115 L4: optional hide-title prop (the creator page draws its own header); default renders the previous DOM.
    // PL-5.1 C7: the body of the three client-activity rows is built from `attributes.display` (agency-only rows); a row without it renders as before — intended edit, hash re-pinned.
    // Staging walk B11: the row's data goes to `notificationTemplateKey`, so the agency-only "has read the brief" alert gets its own sentence; every other row gives the same key and the same DOM — intended edit, hash re-pinned.
    'apps/main/src/modules/notifications/components/NotificationCenter.vue',
    '73ee3959b87617534c25b7d08861f84e42d2157e26ab3187b2b70df455bbf4d2',
  ],
  [
    'apps/main/src/modules/notifications/components/PushStateRow.vue',
    '4f521041689f0a54156821b92db43c8faab301e4cd71ac7e78c0373ddd4449da',
  ],
  [
    // PL-5.1 A4: the client-activity rows are offered only while all four flags are on (`clientPortal` option, default off) — intended edit, hash re-pinned; the flag-off DOM is the pre-PL-5 one, proved by the agency walk (126/126) and NotificationPreferencesPage.spec.
    // PL-6.1 S7: the page passes `handoff: features?.handoff === true`, so the "not selected" row is offered only to a creator on a campaign setup with all five flags on — intended edit, hash re-pinned; the flag-off DOM is unchanged, proved by NotificationPreferencesPage.spec (flag-off test) and by the creator walk giving the same result with and without this edit.
    'apps/main/src/modules/notifications/pages/NotificationPreferencesPage.vue',
    'a345968879f8e54743ae822c41aed34414e3d1c2ae55f5b233af7dce48a26351',
  ],
  [
    'apps/main/src/modules/notifications/pages/NotificationsPage.vue',
    '17c1dd57352bbf706398d846707ac5531d47ff05e5cbefd422795c1f40987555',
  ],
  [
    'packages/ui/src/components/CEmptyState.vue',
    '2b5af7875d69336708de2e6bcbf97c63e30a97db1ada454cd877f1754de8532f',
  ],
  [
    'packages/ui/src/components/CMonthGrid.vue',
    '38930847abf58a2b4dce105ba1a560cf5ff00df34d9115da22b500627f16a524',
  ],
  [
    'packages/ui/src/components/CategoryChips.vue',
    '39e7935a8416eac0bba4b13e51e807d30fd89b0fe84258b5cb2ae2ba676ff423',
  ],
  [
    'packages/ui/src/components/CompletenessBar.vue',
    '7f27a5da62315ea08a70331d4538b2f7cdcef83486ce350cc8bd73a8ebeb9de7',
  ],
  [
    'packages/ui/src/components/CountryDisplay.vue',
    '126ea11fb8b9b24d3cf25d0693eea5564756d902678d41d452a38ce09d9e6bde',
  ],
  [
    'packages/ui/src/components/LanguageList.vue',
    '2adff5451876b45942304aec203ff763fcb4acda8973bf0a607e04361497a544',
  ],
  [
    'packages/ui/src/components/PortfolioGallery.vue',
    '7f28bf34578bcdfaf712d49981919ce69ee8805fbd5dc0baf9dd4774314367df',
  ],
  [
    'packages/ui/src/components/SocialAccountList.vue',
    'b208d04c884d246d03f8fa9469e463270fecb0b7fe723ab7cb6ad4ed4b8659f1',
  ],
  [
    'packages/ui/src/components/CKpiCard.vue',
    'c30227897fb32b1d5cfa0b3fae915c102f06eeae492bdc814327ce125a8a42cf',
  ],
]

describe('shared components are frozen (AH-114 spec 5)', () => {
  it('pins the 21 creator-shared files and CKpiCard', () => {
    expect(FROZEN_COMPONENTS).toHaveLength(22)
  })

  it.each(FROZEN_COMPONENTS)('%s is byte-for-byte unchanged', (file, hash) => {
    expect(sha256(file)).toBe(hash)
  })
})
