import { defineConfig } from 'vitest/config'
import { localWorkerCap } from '../../vitest.local-cap'

export default defineConfig({
  test: {
    // Local-run worker cap (docs/WORKING-PROCESS.md § 4.1); a no-op in CI.
    ...localWorkerCap(),
    environment: 'jsdom',
    include: ['src/**/*.spec.ts'],
    globals: false,
    coverage: {
      provider: 'v8',
      reporter: ['text', 'lcov'],
      include: ['src/**/*.ts'],
      exclude: ['src/**/*.spec.ts', 'src/index.ts', 'src/types/**'],
      // Auth flows require 100% coverage per docs/02-CONVENTIONS.md §4.3 +
      // docs/07-TESTING.md §4.3 (auth flows are listed as 100% — auth-flow
      // standard).
      thresholds: {
        lines: 100,
        statements: 100,
        functions: 100,
        branches: 100,
      },
    },
  },
})
