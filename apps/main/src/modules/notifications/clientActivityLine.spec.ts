/** PL-5.1 C7: the sentence is built from names at display time; nothing a client wrote; every locale has every key. */
import { readdirSync, readFileSync } from 'node:fs'
import path from 'node:path'

import type { ClientActivityDisplay } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

import { clientActivityLine } from './clientActivityLine'

const LOCALES = path.resolve(__dirname, '../../core/i18n/locales')
const en = JSON.parse(readFileSync(path.join(LOCALES, 'en/notifications.json'), 'utf8'))

function translator(dict: Record<string, unknown>) {
  return (key: string, params: Record<string, unknown> = {}): string => {
    let v: unknown = dict
    for (const k of key.split('.')) v = (v as Record<string, unknown> | undefined)?.[k]
    if (typeof v !== 'string') throw new Error(`missing key ${key}`)
    return v.replace(/\{(\w+)\}/g, (_, n: string) => String(params[n] ?? ''))
  }
}
const t = translator(en)
const D = (over: Partial<ClientActivityDisplay>): ClientActivityDisplay => ({
  who: 'Anna Client',
  kind: 'concept',
  title: 'Late-night Bites',
  creator: null,
  wave: 'Scripts Wave 1',
  market: 'Slovakia',
  part: null,
  status: 'approved',
  is_reply: false,
  ...over,
})

describe('clientActivityLine', () => {
  it('who, what, which item, where', () => {
    expect(clientActivityLine('wave_client_answer.recorded', D({}), t)).toBe(
      'Anna Client approved the concept “Late-night Bites” · Scripts Wave 1 · Slovakia',
    )
    expect(
      clientActivityLine(
        'wave_client_comment.posted',
        D({
          who: 'Ben Client',
          kind: 'script',
          title: '1',
          creator: 'Lucia Horváthová',
          part: { kind: 'line', number: 2 },
          status: null,
        }),
        t,
      ),
    ).toBe(
      'Ben Client commented on Lucia Horváthová’s Script 1, line 2 · Scripts Wave 1 · Slovakia',
    )
  })

  it('a hook is lettered, a section is named, a missing person reads plainly, an older row falls back', () => {
    const hook = D({ kind: 'script', title: '2', creator: 'L', part: { kind: 'hook', number: 1 } })
    expect(clientActivityLine('wave_client_comment.posted', hook, t)).toContain('hook A')
    expect(
      clientActivityLine('wave_client_answer.recorded', D({ kind: 'section', title: 'matrix' }), t),
    ).toContain('the messaging matrix')
    expect(clientActivityLine('wave_client_answer.recorded', D({ who: null }), t)).toContain(
      'A client contact',
    )
    expect(clientActivityLine('wave_client_answer.recorded', null, t)).toBeNull()
  })

  it('a creator answer: approved, "suggest another" asks for another creator, withdrawn is an undo', () => {
    const c = (status: string) =>
      clientActivityLine(
        'wave_client_answer.recorded',
        D({ kind: 'creator', title: 'Lucia Horváthová', status }),
        t,
      )
    expect(c('approved')).toContain('approved the creator Lucia Horváthová')
    expect(c('suggest_another')).toContain('asked for another creator instead of the creator Lucia')
    expect(c('withdrawn')).toContain('withdrew their answer')
  })

  it('every locale carries every key', () => {
    const keys = JSON.stringify(Object.keys(en.notifications.client))
    for (const l of readdirSync(LOCALES)) {
      const d = JSON.parse(readFileSync(path.join(LOCALES, l, 'notifications.json'), 'utf8'))
      expect(JSON.stringify(Object.keys(d.notifications.client)), l).toBe(keys)
      const tt = translator(d)
      const line = clientActivityLine(
        'wave_client_comment.posted',
        D({ kind: 'script', title: '1', creator: 'C', part: { kind: 'line', number: 2 } }),
        tt,
      )
      expect(line, l).toContain('Anna Client')
      expect(line, l).not.toMatch(/\{\w+\}/)
    }
  })
})
