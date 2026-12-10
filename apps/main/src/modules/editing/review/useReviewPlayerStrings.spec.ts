/**
 * R.5.16 (tech-debt 183) — switching the language while a page with the review player is open. The player's strings (`cv.player.*`)
 * come from their own locale files; they must already be in the new language at the moment the language changes, never English for a
 * moment. Checked synchronously inside a watcher on the locale (the first moment anything could render in the new language): the new
 * language's player lines must already be there. (Not `t()` in that watcher: vue-i18n's setter updates the locale `t` reads just after
 * such a watcher runs, so `t()` there says English with or without the fix.)
 */
import { mount } from '@vue/test-utils'
import { defineComponent, h, nextTick, watch } from 'vue'
import { afterEach, describe, expect, it } from 'vitest'

import { i18n, setLocale } from '@/core/i18n'
import { useReviewPlayerStrings } from './useReviewPlayerStrings'

const seen: string[] = []

const Host = defineComponent({
  setup() {
    void useReviewPlayerStrings()
    watch(
      () => i18n.global.locale.value,
      (next) => {
        const msgs = i18n.global.getLocaleMessage(next) as {
          cv?: { player?: { player?: { play?: string } } }
        }
        seen.push(msgs.cv?.player?.player?.play ?? 'MISSING')
      },
      { flush: 'sync' },
    )
    return () => h('div')
  },
})

afterEach(async () => {
  await setLocale('en')
  seen.length = 0
})

describe('R.5.16: the player keeps its language across a switch', () => {
  it('control: in English the player says "Play"', async () => {
    const w = mount(Host, { global: { plugins: [i18n] } })
    await nextTick()
    expect(i18n.global.t('cv.player.player.play')).toBe('Play')
    w.unmount()
  })

  it('switching to German while the page is open: the player is German at the very moment the language changes', async () => {
    const w = mount(Host, { global: { plugins: [i18n] } })
    await new Promise((r) => setTimeout(r, 0))
    await setLocale('de')
    expect(seen).toEqual(['Abspielen'])
    expect(i18n.global.t('cv.player.player.play')).toBe('Abspielen')
    w.unmount()
  })
})
