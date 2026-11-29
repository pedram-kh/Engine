/**
 * PL-4.1 (tech-debt row 75): each partial flag state keeps the page the PL-2 close drew.
 *   State A: waves on, strategy off.          State B: waves and strategy on, creators-and-scripts off.
 *   State C: all three on (the PL-3 layout).
 * The two class strings are the ones read from the PL-2 close (`4b0f0bad`, WaveDetailPage.vue): the value cell is
 * `agency-field__value` and the locked line is `text-caption text-medium-emphasis mt-1`.
 */
import { flushPromises } from '@vue/test-utils'
import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/waves/api/waves.api', () => ({
  wavesApi: {
    list: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    show: vi.fn(),
    campaignOptions: vi.fn(),
    tracker: vi.fn(() => new Promise(() => {})),
  },
}))
vi.mock('@/modules/agency-users/api/members.api', () => ({
  membersApi: { list: vi.fn(() => Promise.resolve({ data: [] })) },
}))

import { wavesApi } from '@/modules/waves/api/waves.api'
import WaveDetailPage from '@/modules/waves/pages/WaveDetailPage.vue'
import { makeWave, mountWithApp } from '@/modules/waves/waveTestKit'

function commentsIn(root: Element): string[] {
  const out: string[] = []
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_COMMENT)
  while (walker.nextNode()) out.push(walker.currentNode.textContent ?? '')
  return out
}

describe('partial flag states keep the PL-2 close (row 75)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave({ link_locked: true }, true) })
  })

  const cases = [
    ['A: waves only', { strategy: undefined, creatorsScripts: undefined }],
    ['A: waves, strategy false', { strategy: false, creatorsScripts: undefined }],
    ['B: waves and strategy', { strategy: true, creatorsScripts: undefined }],
    ['B: waves and strategy, creators false', { strategy: true, creatorsScripts: false }],
  ] as const

  for (const [label, opts] of cases) {
    it(`${label}: the campaign cell and the locked line carry the PL-2 class strings`, async () => {
      const w = await mountWithApp(WaveDetailPage, {}, { ...opts })
      await flushPromises()
      const cell = w.get('[data-test="wave-field-campaign"] dd')
      expect(cell.attributes('class')).toBe('agency-field__value')
      expect(w.get('[data-test="wave-link-locked"]').attributes('class')).toBe(
        'text-caption text-medium-emphasis mt-1',
      )
      expect(commentsIn(w.element).filter((c) => c.includes('PL-3'))).toEqual([])
      w.unmount()
    })
  }

  it('C: all three on, the PL-3 stacked layout is there', async () => {
    const w = await mountWithApp(WaveDetailPage, {}, { strategy: true, creatorsScripts: true })
    await flushPromises()
    const cell = w.get('[data-test="wave-field-campaign"] dd')
    expect(cell.classes()).toContain('wave-campaign')
    expect(w.get('[data-test="wave-link-locked"]').classes()).toContain('wave-campaign__locked')
    w.unmount()
  })

  it('creators on without strategy cannot happen (the server sends strategy false): no PL-3 layout', async () => {
    const w = await mountWithApp(WaveDetailPage, {}, { strategy: false, creatorsScripts: true })
    await flushPromises()
    expect(w.get('[data-test="wave-field-campaign"] dd').attributes('class')).toBe(
      'agency-field__value',
    )
    w.unmount()
  })
})

describe('no template comment in the waves module (guard, allow-list empty)', () => {
  const ALLOW: string[] = []
  function vueFiles(dir: string): string[] {
    return readdirSync(dir).flatMap((name) => {
      const p = join(dir, name)
      if (statSync(p).isDirectory()) return vueFiles(p)
      return p.endsWith('.vue') ? [p] : []
    })
  }
  it('no `<!--` inside a <template> of any wave component', () => {
    const offenders: string[] = []
    for (const file of vueFiles(join(__dirname))) {
      const src = readFileSync(file, 'utf8')
      const tpl = src.match(/<template>[\s\S]*<\/template>/)?.[0] ?? ''
      if (tpl.includes('<!--') && !ALLOW.some((a) => file.endsWith(a))) offenders.push(file)
    }
    expect(offenders).toEqual([])
  })
})
