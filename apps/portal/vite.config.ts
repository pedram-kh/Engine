import { fileURLToPath, URL } from 'node:url'

import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'
import vuetify from 'vite-plugin-vuetify'

import { portalHeadersPlugin } from './tooling/portalHeaders'

/** The portal's own dev server. `/api` and `/sanctum` go to Laravel; the portal is same-origin to the browser, so cookies are host-only. */
const proxyTarget = process.env.CATALYST_PORTAL_API_PROXY_TARGET ?? 'http://127.0.0.1:8000'
const port = Number(process.env.CATALYST_PORTAL_PORT ?? 5175)

const securityHeaders = {
  'X-Content-Type-Options': 'nosniff',
  'Referrer-Policy': 'same-origin',
  'X-Frame-Options': 'DENY',
}

/**
 * The Vuetify modules the portal uses, bundled when the DEV server starts (as `apps/main` and `apps/admin` do, with the reason there):
 * without it a cold server finds them page by page and reloads the page under the reader's hand. The build is not concerned.
 * `tests/unit/architecture/vite-vuetify-prebundle.spec.ts` fails when one is missing.
 */
const vuetifyComponents = [
  'VAlert',
  'VApp',
  'VBtn',
  'VBtnToggle',
  'VCard',
  'VCheckbox',
  'VChip',
  'VDialog',
  'VDivider',
  'VGrid',
  'VIcon',
  'VMain',
  'VProgressCircular',
  'VProgressLinear',
  'VSelect',
  'VSkeletonLoader',
  'VTabs',
  'VTextField',
  'VTextarea',
].map((name) => `vuetify/components/${name}`)

export default defineConfig({
  plugins: [
    vue(),
    vuetify({ autoImport: true }),
    portalHeadersPlugin(fileURLToPath(new URL('./', import.meta.url))),
  ],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  build: { sourcemap: false },
  optimizeDeps: { include: ['vuetify', 'vuetify/directives', ...vuetifyComponents] },
  server: {
    host: true,
    port,
    strictPort: true,
    allowedHosts: ['.localhost', '127.0.0.1'],
    headers: securityHeaders,
    proxy: {
      '/api': { target: proxyTarget, changeOrigin: false },
      '/sanctum': { target: proxyTarget, changeOrigin: false },
    },
  },
  preview: { host: '127.0.0.1', port, strictPort: true, headers: securityHeaders },
})
