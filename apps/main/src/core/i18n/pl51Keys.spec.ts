import { describe, expect, it } from 'vitest'
import en from './locales/en/app.json'
import { UI_LOCALES } from '@catalyst/api-client'

/** PL-5.1: every new string exists, really translated, in all 24 locales, with the same placeholders. */
const PATHS = [
  'behalf.name',
  'behalf.reason',
  'behalf.reasonHint',
  'behalf.title',
  'behalf.button',
  'behalf.comment',
  'behalf.shownOnly',
  'behalf.why.reason',
  'behalf.why.reasonAndComment',
  'standing.status.approved',
  'standing.status.changes_requested',
  'standing.status.suggest_another',
  'standing.status.withdrawn',
  'standing.recordedBy',
  'standing.saidBy',
  'standing.reason',
  'standing.none',
  'standing.history',
  'standing.hideHistory',
  'standing.loading',
  'standing.copy',
  'standing.version',
  'standing.sectionTitle',
  'client.changedPill',
  'client.changedSince',
  'client.notSent',
  'client.sentLine',
  'client.unsent',
  'client.send',
  'client.sendNew',
  'client.sendHelp',
  'client.bannerSent',
  'client.markUnknown',
  'client.markOpen',
  'client.markTitle',
  'client.lineLabel',
  'notes.reply',
  'notes.replyPlaceholder',
  'notes.replySend',
]

function dig(o: unknown, path: string): unknown {
  return path
    .split('.')
    .reduce<unknown>((a, k) => (a as Record<string, unknown> | undefined)?.[k], o)
}
const holders = (s: string): string[] => (s.match(/\{\w+\}/g) ?? []).sort()

describe('PL-5.1 strings', () => {
  it('has all 24 locales', () => {
    expect(UI_LOCALES).toHaveLength(24)
  })
  it.each(UI_LOCALES.filter((l) => l !== 'en'))(
    '%s has every key, translated, same placeholders',
    async (loc) => {
      const mod = (await import(`./locales/${loc}/app.json`)) as { default: unknown }
      const base = (en as { app: { strategy: unknown } }).app.strategy
      const own = (mod.default as { app: { strategy: unknown } }).app.strategy
      for (const p of PATHS) {
        const a = dig(base, p) as string
        const b = dig(own, p)
        expect(typeof b, `${loc} ${p}`).toBe('string')
        expect(holders(b as string), `${loc} ${p}`).toEqual(holders(a))
        if (!['behalf.reasonHint', 'standing.version'].includes(p) && a.length > 12)
          expect(b, `${loc} ${p} untranslated`).not.toBe(a)
      }
    },
  )
})
