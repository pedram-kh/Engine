import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { PORTAL_TEXT_COLOURS } from '@/plugins/vuetify'

/**
 * PL-4.1: the portal wears the platform's look. The main app's agency stylesheet and theme module are content-pinned there and
 * cannot be imported here, so this spec reads them as text and pins the values the portal restates.
 */
const ROOT = path.resolve(__dirname, '../../../..')
const read = (...p: string[]) => readFileSync(path.join(ROOT, ...p), 'utf8')
const portalCss = read('apps/portal/src/styles/portal-look.css')
const agencyCss = read('apps/main/src/modules/agency/theme/agency.css')
const agencyThemes = read('apps/main/src/modules/agency/theme/agencyThemes.ts')

describe('portal look', () => {
  it('the logo in the shared package is byte for byte the one the main app sign-in shows', () => {
    expect(read('packages/ui/assets/brand/catalyst-logo.svg')).toBe(
      read('apps/main/src/modules/auth/assets/catalyst-logo.svg'),
    )
  })

  it.each(['info-text', 'error-text', 'text-tertiary'] as const)(
    'the "%s" colour is the agency theme value',
    (key) => {
      const hex = PORTAL_TEXT_COLOURS[key]
      expect(agencyThemes).toContain(`'${key}': '${hex}'`)
    },
  )

  it.each([
    'border-radius: var(--radius-lg) !important;',
    'font-weight: 500;',
    'letter-spacing: 0;',
    'font-weight: 600;',
    '--v-btn-height: 40px;',
    '--v-field-border-radius: var(--radius-lg);',
    'border-radius: var(--radius-xl);',
  ])('the portal restates the agency control rule `%s`', (rule) => {
    expect(agencyCss).toContain(rule)
    expect(portalCss).toContain(rule)
  })

  it('the primary button has no letter-spacing and the default Vuetify upper-casing is off', () => {
    expect(portalCss).toMatch(/\.v-btn\s*\{\s*font-weight: 500;\s*letter-spacing: 0;\s*\}/)
    const plugin = read('apps/portal/src/plugins/vuetify.ts')
    expect(plugin).toContain('text-transform: none')
  })
})
