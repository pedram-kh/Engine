import { fileURLToPath } from 'node:url'

import { defineConfig, mergeConfig } from 'vitest/config'

import viteConfig from './vite.config'
import { localWorkerCap } from '../../vitest.local-cap'

export default mergeConfig(
  viteConfig,
  defineConfig({
    test: {
      // Local-run worker cap (docs/WORKING-PROCESS.md § 4.1); a no-op in CI.
      ...localWorkerCap(),
      environment: 'jsdom',
      include: ['tests/unit/**/*.{spec,test}.ts', 'src/**/*.{spec,test}.ts'],
      globals: true,
      root: fileURLToPath(new URL('./', import.meta.url)),
      setupFiles: ['./tests/unit/setup.ts'],
      server: { deps: { inline: ['vuetify'] } },
    },
  }),
)
