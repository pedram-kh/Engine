import { defineConfig } from 'vitest/config'
import { localWorkerCap } from '../../vitest.local-cap'

export default defineConfig({
  test: {
    // Local-run worker cap (docs/WORKING-PROCESS.md § 4.1); a no-op in CI.
    ...localWorkerCap(),
    environment: 'node',
    include: ['src/**/*.spec.ts'],
    globals: false,
    coverage: {
      provider: 'v8',
      reporter: ['text', 'lcov'],
      include: ['src/**/*.ts'],
      exclude: ['src/**/*.spec.ts', 'src/index.ts'],
    },
  },
})
