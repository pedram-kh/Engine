import 'vuetify/styles'
import '@mdi/font/css/materialdesignicons.css'
import { darkTheme, lightTheme } from '@catalyst/design-tokens/vuetify'
import { createVuetify } from 'vuetify'

export const vuetify = createVuetify({
  theme: { defaultTheme: 'dark', themes: { light: lightTheme, dark: darkTheme } },
  defaults: {
    VBtn: {
      variant: 'flat',
      rounded: 0,
      style: 'border-radius: var(--radius-md); text-transform: none;',
    },
    VTextField: { variant: 'outlined', density: 'comfortable' },
  },
})
