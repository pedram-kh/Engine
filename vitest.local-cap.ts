/**
 * Local Vitest worker cap (docs/WORKING-PROCESS.md § 4.1), shared by every Vitest config in the repo.
 *
 * - `VITEST_MAX_WORKERS=n` set: at most n workers (CI included, if someone sets it).
 * - Not set and `process.env.CI` not set (a developer machine): 2 workers.
 * - Not set and `CI` set (GitHub Actions sets it): returns `{}`, so the config resolves exactly as it did before this
 *   file existed and Vitest keeps its own default.
 *
 * Vitest 2.x: `--maxWorkers` on the CLI conflicts with the default minimum in the forks pool, so the cap is set through
 * `poolOptions` (both pools, because configs differ in which one they use).
 */
export function localWorkerCap(): {
  poolOptions?: {
    forks: { minForks: number; maxForks: number }
    threads: { minThreads: number; maxThreads: number }
  }
} {
  const raw = process.env.VITEST_MAX_WORKERS
  const workers = raw ? Number(raw) : process.env.CI ? undefined : 2

  if (workers === undefined || !Number.isFinite(workers) || workers < 1) {
    return {}
  }

  return {
    poolOptions: {
      forks: { minForks: 1, maxForks: workers },
      threads: { minThreads: 1, maxThreads: workers },
    },
  }
}
