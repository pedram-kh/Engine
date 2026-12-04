/**
 * PL-6.2 (H8) — the walk tool's list of routes that are new and not in the recorded baselines yet.
 * Baselines are not re-recorded in this stage, so each new route is named in `tools/walk/new-routes.mjs` with a reason. The list
 * stays honest: every entry is a real route, has a reason, points at a spec that holds its "closed with the flag off" proof (the
 * test named in the entry exists and is not skipped), and is not in a recorded baseline already (re-recording empties the list).
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { routes } from '@/modules/auth/routes'

// @ts-expect-error: a plain .mjs module of the walk tool
import { NEW_ROUTES, isAllowedNew } from '../../../tools/walk/new-routes.mjs'

const APP = path.resolve(__dirname, '../../..')
const BASELINES = path.resolve(APP, '../../docs/reviews/walk-linux-baselines')

function names(list: ReadonlyArray<{ name?: unknown; children?: unknown }>): string[] {
  return list.flatMap((r) => [
    ...(typeof r.name === 'string' ? [r.name] : []),
    ...names((r.children as typeof list | undefined) ?? []),
  ])
}

const entries = Object.entries(NEW_ROUTES) as Array<
  [string, { reason: string; closedWithFlagOff: string; flagOffTest: string }]
>

describe('walk: routes new since the baselines (H8)', () => {
  it('lists at least the PL-6.2 creator brief route (the check is not vacuous)', () => {
    expect(entries.map(([n]) => n)).toContain('creator.assignment.brief')
  })

  it.each(entries)('%s is a real route', (name) => {
    expect(names(routes)).toContain(name)
  })

  it.each(entries)('%s has a reason', (_name, e) => {
    expect(e.reason.length).toBeGreaterThan(40)
  })

  it.each(entries)('%s has its flag-off proof in a spec that is not skipped', (_name, e) => {
    const src = readFileSync(path.resolve(APP, e.closedWithFlagOff), 'utf8')
    expect(src).toContain(e.flagOffTest)
    expect(src).not.toMatch(/describe\.skip|it\.skip|test\.skip/)
  })

  it.each(entries)('%s is not in a recorded baseline (else it leaves the list)', (name) => {
    for (const file of ['creator.json', 'agency.json']) {
      const ids = (
        JSON.parse(readFileSync(path.join(BASELINES, file), 'utf8')) as {
          targets: { id: string }[]
        }
      ).targets.map((t) => t.id)
      expect(ids.filter((id) => id === name || id.startsWith(`${name}.`))).toEqual([])
    }
  })

  it('tolerates a listed target id and nothing near it', () => {
    expect(isAllowedNew('creator.assignment.brief.dark.desktop')).toBe(true)
    expect(isAllowedNew('creator.assignment.detail.dark.desktop')).toBe(false)
    expect(isAllowedNew('creator.assignment.brief-other.dark.desktop')).toBe(false)
  })
})
