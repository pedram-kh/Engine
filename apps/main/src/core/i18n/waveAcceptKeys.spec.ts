/**
 * The Accept box on a campaign for a wave (tech-debt 223): its sentence and the message after it exist in all 24 UI locales, name the
 * creator exactly once, and quote the very words the creator will read on their status chip. The non-English text is machine-written;
 * this pins that it exists and agrees with the chips, not that a native speaker approved it.
 */

import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const read = (locale: string, file: string) =>
  JSON.parse(readFileSync(path.resolve(__dirname, 'locales', locale, file), 'utf8'))
const english = read('en', 'app.json').app.campaigns.applications

describe('the Accept box on a campaign for a wave', () => {
  it.each(UI_LOCALES)('%s', (locale) => {
    const { app } = read(locale, 'app.json')
    const { bodyWave } = app.campaigns.applications.accept
    const toast = app.campaigns.applications.acceptedWaveToast

    for (const text of [bodyWave, toast]) expect(text.match(/\{\w+\}/g)).toEqual(['{name}'])
    expect(bodyWave).toContain(read(locale, 'creator.json').creator.ui.wave.confirmed)
    expect(bodyWave).toContain(app.strategy.creators.notSelected.chip)
    if (locale !== 'en') {
      expect(bodyWave).not.toBe(english.accept.bodyWave)
      expect(toast).not.toBe(english.acceptedWaveToast)
    }
  })
})
