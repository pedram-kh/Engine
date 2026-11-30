import { fileURLToPath } from 'node:url'

import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [vue()],
  test: {
    environment: 'jsdom',
    include: ['tests/**/*.{spec,test}.ts'],
    globals: true,
    root: fileURLToPath(new URL('./', import.meta.url)),
  },
})
