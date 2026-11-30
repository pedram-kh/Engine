/**
 * PL-4.2 — the wave workspace header and its two new buttons ("Share with client", "Preview as client").
 *
 * They exist only while all four flags are on. In the other fifteen states the header gains no button, no actions column, no sheet and
 * no request, and where the page is allowed to draw at all (waves and strategy on) its HTML is identical whether `portal` is off,
 * absent or on with `creators_scripts` off - nothing, not even a comment node, is added.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/waves/api/waves.api', () => ({
  wavesApi: { show: vi.fn(), list: vi.fn(), create: vi.fn(), update: vi.fn() },
}))
vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    summary: vi.fn(),
    listUsps: vi.fn(),
    listPersonas: vi.fn(),
    matrix: vi.fn(),
    listConcepts: vi.fn(),
    listNotes: vi.fn(),
    scripts: vi.fn(),
    script: vi.fn(),
    creators: vi.fn(),
    copyProgress: vi.fn(),
  },
}))
vi.mock('../api/clientShare.api', () => ({
  MARKET_SECTIONS: ['personas', 'matrix', 'concepts', 'creators', 'scripts'],
  clientShareApi: {
    state: vi.fn(),
    setSection: vi.fn(),
    putCreator: vi.fn(),
    putConcept: vi.fn(),
    notify: vi.fn(),
  },
}))
vi.mock('../components/NotesSheet.vue', () => ({
  default: { template: '<div data-test="notes-sheet-stub" />' },
}))
// The real sheet is a Vuetify drawer that needs a layout; its own behaviour is pinned in ClientSharePanel.spec.ts.
vi.mock('../components/ClientSharePanel.vue', () => ({
  default: {
    props: { modelValue: { type: Boolean, default: false } },
    template: '<div data-test="client-share-sheet-stub" :data-open="modelValue" />',
  },
}))

import { wavesApi } from '@/modules/waves/api/waves.api'
import { clientShareApi } from '../api/clientShare.api'
import { strategyApi } from '../api/strategy.api'
import { makeCreatorMarket, makeCreatorsData } from '../creatorsTestKit'
import { makeOverview, makeRailCreator } from '../scriptsTestKit'
import { makeSummary, makeUsps, makeWave, mountStrategy, mkt } from '../strategyTestKit'
import StrategyPage from './StrategyPage.vue'

function prime(): void {
  vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
  vi.mocked(strategyApi.summary).mockResolvedValue({
    data: makeSummary({ usp_count: 3, persona_count: 2, markets: [mkt('SK', 2), mkt('RO', 0)] }),
  })
  vi.mocked(strategyApi.listUsps).mockResolvedValue({ data: makeUsps(3) })
  vi.mocked(strategyApi.listPersonas).mockResolvedValue({ data: [] })
  vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [], meta: { market: null } })
  vi.mocked(strategyApi.creators).mockResolvedValue({
    data: makeCreatorsData([makeCreatorMarket('SK', []), makeCreatorMarket('RO', [])]),
  })
  vi.mocked(strategyApi.scripts).mockResolvedValue({
    data: makeOverview('SK', [makeRailCreator(1, [1])]),
  })
}

type Tri = boolean | undefined
async function page(waves: boolean, strategy: Tri, cs: Tri, portal: Tri, role = 'agency_admin') {
  prime()
  const w = await mountStrategy(
    StrategyPage,
    {},
    { flag: waves, strategy, creatorsScripts: cs, portal, role: role as never },
  )
  await flushPromises()
  return w
}

const BOOLS = [false, true]
const states: [boolean, boolean, boolean, boolean][] = []
for (const a of BOOLS)
  for (const b of BOOLS) for (const c of BOOLS) for (const d of BOOLS) states.push([a, b, c, d])

describe('StrategyPage header, the 16 flag states', () => {
  beforeEach(() => vi.clearAllMocks())

  it.each(states)(
    'waves=%s strategy=%s creators_scripts=%s portal=%s',
    async (waves, strategy, cs, portal) => {
      const w = await page(waves, strategy, cs, portal)
      const all = waves && strategy && cs && portal
      const share = w.find('[data-test="strategy-share-btn"]').exists()
      const preview = w.find('[data-test="strategy-preview-btn"]').exists()
      const sheet = w.find('[data-test="client-share-sheet-stub"]').exists()
      expect(share).toBe(all)
      expect(preview).toBe(all)
      expect(sheet).toBe(all)
      if (!all) {
        expect(w.find('.agency-page-header__actions').exists()).toBe(false)
        expect(w.html()).not.toContain('client-share')
      }
      // The sheet reads nothing until it is opened (the stub does not read at all; the real one reads on open only).
      expect(clientShareApi.state).not.toHaveBeenCalled()
      w.unmount()
    },
  )

  it('with waves and strategy on, portal off, absent, or on without creators_scripts draws the very same page', async () => {
    const base = await page(true, true, false, undefined)
    const off = await page(true, true, false, false)
    const on = await page(true, true, false, true)
    const absentCs = await page(true, true, undefined, true)
    const html = (w: typeof base): string => w.get('[data-test="strategy-page"]').html()
    expect(html(off)).toBe(html(base))
    expect(html(on)).toBe(html(base))
    expect(html(absentCs)).toBe(html(base))
    for (const w of [base, off, on, absentCs]) w.unmount()
  })

  it('with all four on: Preview is a link to the preview page, Share opens the sheet', async () => {
    const w = await page(true, true, true, true)
    expect(w.get('[data-test="strategy-preview-btn"]').attributes('href')).toContain(
      '/strategy/preview',
    )
    expect(w.get('[data-test="client-share-sheet-stub"]').attributes('data-open')).toBe('false')
    await w.get('[data-test="strategy-share-btn"]').trigger('click')
    expect(w.get('[data-test="client-share-sheet-stub"]').attributes('data-open')).toBe('true')
    w.unmount()
  })

  it('every agency role sees both buttons', async () => {
    for (const role of ['agency_admin', 'agency_manager', 'agency_staff']) {
      const w = await page(true, true, true, true, role)
      expect(w.find('[data-test="strategy-share-btn"]').exists()).toBe(true)
      expect(w.find('[data-test="strategy-preview-btn"]').exists()).toBe(true)
      w.unmount()
    }
  })
})
