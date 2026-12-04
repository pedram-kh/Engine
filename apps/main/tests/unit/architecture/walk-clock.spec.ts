/**
 * PL-6.3: the agency walk froze the whole node process's `Date`. Playwright reads that same `Date.now()` when it sets the
 * page clock and the page works out how long ago that was; once the frozen day was more than 2^31 ms (24 days 20 h 31 min)
 * in the past (from 2026-12-04 07:31 UTC) no timer in the page ever fired, and every agency walk hung on its first page.
 *
 * Only the mock API fixtures may read the frozen time (`walkNow` / `walkDate`); the global `Date` must stay real.
 * Each case runs in a child node process, because the module decides from the real command line.
 */
import { execFileSync } from 'node:child_process'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

import { describe, expect, it } from 'vitest'

const HERE = dirname(fileURLToPath(import.meta.url))
const MODULE = resolve(HERE, '../../../tools/walk/freeze-clock.mjs')

function probe(argv: string[]): {
  frozenNow: string
  globalNow: number
  globalNewDate: number
  walkNow: number
  walkDate: string
  before: number
  after: number
} {
  const script = `
    const before = Date.now()
    const m = await import(${JSON.stringify(MODULE)})
    const out = {
      frozenNow: m.FROZEN_NOW,
      globalNow: Date.now(),
      globalNewDate: new Date().getTime(),
      walkNow: m.walkNow(),
      walkDate: m.walkDate().toISOString(),
      before,
      after: Date.now(),
    }
    process.stdout.write(JSON.stringify(out))
  `
  const stdout = execFileSync(
    process.execPath,
    ['--input-type=module', '-e', script, '--', ...argv],
    {
      encoding: 'utf8',
    },
  )
  return JSON.parse(stdout)
}

describe('walk clock (freeze-clock.mjs)', () => {
  it('for the agency set: the fixtures read the frozen day and the global Date stays the real clock', () => {
    const r = probe(['--set', 'agency'])
    const frozen = new Date(r.frozenNow).getTime()

    expect(r.walkNow).toBe(frozen)
    expect(r.walkDate).toBe(r.frozenNow)

    // The real clock: inside the run, not on the frozen day (a 5 s window; the frozen day is weeks away).
    expect(r.globalNow).toBeGreaterThanOrEqual(r.before)
    expect(r.globalNow).toBeLessThanOrEqual(r.after + 5000)
    expect(r.globalNow).not.toBe(frozen)
    expect(r.globalNewDate).not.toBe(frozen)
    expect(Math.abs(r.globalNewDate - r.globalNow)).toBeLessThan(5000)
  })

  it('for any other set: the fixtures read the real clock too', () => {
    const r = probe(['--set', 'creator'])

    expect(Math.abs(r.walkNow - r.globalNow)).toBeLessThan(5000)
    expect(r.walkNow).not.toBe(new Date(r.frozenNow).getTime())
  })
})
