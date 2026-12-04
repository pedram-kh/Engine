import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import en from '@/core/i18n/locales/en/app.json'
import { WAVE_MOVE_REASON_KEYS } from './historyReasons'

// PL-6.2 F6: every event key the server can write for an automatic wave-creator move has a plain-words reason.
const PHP = resolve(
  __dirname,
  '../../../../api/app/Modules/Strategy/Services/WaveCreatorBoardRules.php',
)

function serverEventKeys(): string[] {
  const src = readFileSync(PHP, 'utf8')
  return [...new Set([...src.matchAll(/'(wave_creator\.[a-z_]+)'/g)].map((m) => m[1] as string))]
}

function lookup(path: string): unknown {
  return path
    .split('.')
    .reduce<unknown>((o, k) => (o as Record<string, unknown> | undefined)?.[k], en)
}

describe('board history reasons', () => {
  it('reads at least the seven keys the server writes', () => {
    expect(serverEventKeys().length).toBeGreaterThanOrEqual(7)
  })

  it.each(serverEventKeys())('%s has a mapping and a written reason', (key) => {
    const target = WAVE_MOVE_REASON_KEYS[key]
    expect(target, `no plain-words reason for ${key}`).toBeDefined()
    expect(typeof lookup(target as string)).toBe('string')
  })
})
