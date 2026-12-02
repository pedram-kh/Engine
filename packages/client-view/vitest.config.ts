import { fileURLToPath } from 'node:url'

import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'
import { localWorkerCap } from '../../vitest.local-cap'

export default defineConfig({
  plugins: [vue()],
  test: {
    // Local-run worker cap (docs/WORKING-PROCESS.md § 4.1); a no-op in CI.
    ...localWorkerCap(),
    environment: 'jsdom',
    include: ['tests/**/*.{spec,test}.ts'],
    globals: true,
    root: fileURLToPath(new URL('./', import.meta.url)),
  },
})
