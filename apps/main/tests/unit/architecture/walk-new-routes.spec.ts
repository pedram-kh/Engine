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

interface Entry {
  reason: string
  closedWithFlagOff?: string
  flagOffTest?: string
  noReach?: string
  noReachTest?: string
}

const entries = Object.entries(NEW_ROUTES) as Array<[string, Entry]>

/** The entry's one proof (ruling 2026-12-08): the flag-off spec, or for a page with no flag the "no walk person reaches it" spec. */
function proof(e: Entry): { file: string; test: string } {
  const flagOff = e.closedWithFlagOff !== undefined || e.flagOffTest !== undefined
  const noReach = e.noReach !== undefined || e.noReachTest !== undefined
  expect(flagOff !== noReach, 'exactly one proof: flag off, or no reach').toBe(true)
  return flagOff
    ? { file: e.closedWithFlagOff ?? '', test: e.flagOffTest ?? '' }
    : { file: e.noReach ?? '', test: e.noReachTest ?? '' }
}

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

  it.each(entries)(
    '%s has its one proof (flag off, or no reach) in a spec that is not skipped',
    (_name, e) => {
      const { file, test } = proof(e)
      expect(test.length).toBeGreaterThan(20)
      const src = readFileSync(path.resolve(APP, file), 'utf8')
      expect(src).toContain(test)
      expect(src).not.toMatch(/describe\.skip|it\.skip|test\.skip|\.only\(/)
    },
  )

  it('lists the no-workspace page with the no-reach proof, and the editor pages with a flag-off proof (control)', () => {
    const byName = Object.fromEntries(entries)
    expect(byName['workspace.none']?.noReach).toBe('tests/unit/architecture/walk-no-reach.spec.ts')
    expect(byName['workspace.none']?.closedWithFlagOff).toBeUndefined()
    expect(byName['editor.jobs']?.closedWithFlagOff).toBeDefined()
    expect(isAllowedNew('workspace.none.dark.mobile')).toBe(true)
  })

  it('an entry with both proofs, or with none, is refused', () => {
    expect(() =>
      proof({
        reason: 'x',
        closedWithFlagOff: 'a',
        flagOffTest: 'b',
        noReach: 'c',
        noReachTest: 'd',
      }),
    ).toThrow()
    expect(() => proof({ reason: 'x' })).toThrow()
    expect(() => proof({ reason: 'x', noReach: 'c', noReachTest: 'd' })).not.toThrow()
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
