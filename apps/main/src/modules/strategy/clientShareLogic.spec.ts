/** PL-4.2 — the rules of the share sheet that are not drawing: the four-flag rule, the script hint and the seen sum. */
import type { ScriptRailScript } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

import type { ShareSeen } from './api/clientShare.api'
import { scriptHint, seenSummary, shareEntries } from './clientShareLogic'

const script = (latest: number | null, edited: boolean): ScriptRailScript =>
  ({
    id: 's1',
    number: 2,
    status: 'draft',
    review: {
      latest_version: latest,
      edited_since_version: edited,
      versions: 1,
      approved_version: null,
    },
  }) as unknown as ScriptRailScript

describe('shareEntries (the 16 flag states)', () => {
  const states: boolean[] = [false, true]
  const cases: [boolean, boolean, boolean, boolean][] = []
  for (const a of states)
    for (const b of states) for (const c of states) for (const d of states) cases.push([a, b, c, d])

  it.each(cases)(
    'waves=%s strategy=%s creators_scripts=%s portal=%s',
    (waves, strategy, cs, portal) => {
      const out = shareEntries({ waves, strategy, creators_scripts: cs, portal })
      expect(out.length).toBe(waves && strategy && cs && portal ? 1 : 0)
    },
  )

  it('an absent flag counts as off, and no features block is nothing', () => {
    expect(shareEntries({ waves: true, strategy: true, creators_scripts: true })).toEqual([])
    expect(shareEntries({})).toEqual([])
    expect(shareEntries(null)).toEqual([])
    expect(shareEntries(undefined)).toEqual([])
  })
})

describe('scriptHint', () => {
  it('never sent, sent, and edited since sending', () => {
    expect(scriptHint(script(null, false))).toEqual({ kind: 'notSent', number: 2 })
    expect(scriptHint(script(3, false))).toEqual({ kind: 'sent', number: 2, version: 3 })
    expect(scriptHint(script(3, true))).toEqual({ kind: 'edited', number: 2, version: 3 })
  })
})

describe('seenSummary', () => {
  const row = (person: string, last: string): ShareSeen => ({
    person,
    name: person,
    first_seen_at: '2026-11-01T10:00:00Z',
    last_seen_at: last,
    views: 1,
  })
  it('nobody: no last visit', () => expect(seenSummary([])).toEqual({ opened: 0, last: null }))
  it('counts people once and takes the newest visit', () => {
    const s = seenSummary([
      row('a', '2026-11-02T10:00:00Z'),
      row('b', '2026-11-05T10:00:00Z'),
      row('a', '2026-11-03T10:00:00Z'),
    ])
    expect(s).toEqual({ opened: 2, last: '2026-11-05T10:00:00Z' })
  })
})
