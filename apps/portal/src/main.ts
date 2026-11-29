import '@catalyst/ui/assets/fonts/inter.css'
import '@catalyst/design-tokens/tokens.css'

import { createApp } from 'vue'

import App from './App.vue'
import { bootLocale, i18n, setLocale } from './i18n'
import { vuetify } from './plugins/vuetify'
import { router } from './router'

const app = createApp(App)
app.use(i18n)
app.use(vuetify)
app.use(router)

void setLocale(bootLocale()).then(async () => {
  await router.isReady()
  app.mount('#app')
})
