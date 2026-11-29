import 'vuetify/styles'
import '@mdi/font/css/materialdesignicons.css'
import '@/styles/portal-look.css'
import { darkTheme } from '@catalyst/design-tokens/vuetify'
import { nativeDarkTheme, nativePalette } from '@catalyst/design-tokens/native'
import { createVuetify, type ThemeDefinition } from 'vuetify'

/**
 * The portal's one theme is the platform's dark palette (the same Figma palette the agency app runs on),
 * plus the five "as text" colours the agency theme adds. Values are the agency theme's (the main app's
 * agency theme module, AGENCY_DARK_EXTRAS); `tests/unit/look.spec.ts` pins them.
 */
export const PORTAL_TEXT_COLOURS = {
  'primary-text': nativePalette['accent-primary'],
  'success-text': nativePalette['status-success'],
  'info-text': '#70a4ff',
  'error-text': '#f3738b',
  'text-tertiary': '#8a8a92',
  'text-inverse': nativePalette['text-inverse'],
  // The platform sign-in's card (the global dark theme's surface and text).
  'auth-card': darkTheme.colors.surface,
  'auth-card-text': darkTheme.colors['on-surface'],
} as const

const portalDark: ThemeDefinition = {
  dark: true,
  colors: { ...nativeDarkTheme.colors, ...PORTAL_TEXT_COLOURS },
}

export const vuetify = createVuetify({
  theme: { defaultTheme: 'dark', themes: { dark: portalDark } },
  defaults: {
    VBtn: { variant: 'flat', rounded: 0, style: 'text-transform: none;' },
    VTextField: { variant: 'outlined', density: 'compact' },
    VSelect: { variant: 'outlined', density: 'compact' },
  },
})
