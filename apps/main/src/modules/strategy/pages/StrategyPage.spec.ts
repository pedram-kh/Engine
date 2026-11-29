/**
 * PL-2.1 W1, W2, W3 — the workspace page: guarded by both flags before any request, header and subtitle, the
 * six-step stepper (two live, one not built, three locked), the step the route names.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'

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

// The real sheet is a Vuetify drawer that needs a layout; only its open/closed state matters to the page's focus handling.
vi.mock('../components/NotesSheet.vue', () => ({
  default: defineComponent({
    props: { modelValue: { type: Boolean, default: false } },
    emits: ['update:modelValue'],
    template: '<div data-test="notes-sheet-stub" />',
  }),
}))

import { wavesApi } from '@/modules/waves/api/waves.api'
import { strategyApi } from '../api/strategy.api'
import {
  BRAND_ULID,
  makeSummary,
  makeUsps,
  makeWave,
  mountStrategy,
  WAVE_ULID,
  mkt,
} from '../strategyTestKit'
import NotesSheet from '../components/NotesSheet.vue'
import { makeCreatorMarket, makeCreatorsData } from '../creatorsTestKit'
import { makeOverview, makeRailCreator, makeScript } from '../scriptsTestKit'
import StrategyPage from './StrategyPage.vue'

function prime(): void {
  vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
  vi.mocked(strategyApi.summary).mockResolvedValue({
    data: makeSummary({
      usp_count: 3,
      persona_count: 2,
      markets: [mkt('SK', 2), mkt('RO', 0)],
    }),
  })
  vi.mocked(strategyApi.listUsps).mockResolvedValue({ data: makeUsps(3) })
  vi.mocked(strategyApi.listPersonas).mockResolvedValue({ data: [] })
  vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [], meta: { market: null } })
}

describe('StrategyPage (PL-2.1 W1-W3)', () => {
  beforeEach(() => vi.clearAllMocks())

  it('W1: waves off goes to the brand and requests nothing', async () => {
    for (const flag of [false, 'absent'] as const) {
      const w = await mountStrategy(StrategyPage, {}, { flag, strategy: true })
      await flushPromises()
      expect(wavesApi.show).not.toHaveBeenCalled()
      expect(strategyApi.summary).not.toHaveBeenCalled()
      expect(w.vm.$router.currentRoute.value.name).toBe('brands.detail')
      expect(w.find('[data-test="strategy-page"]').exists()).toBe(false)
      w.unmount()
    }
  })

  it('W1: waves on and strategy off goes to the wave page and requests nothing', async () => {
    for (const strategy of [false, undefined]) {
      const w = await mountStrategy(StrategyPage, {}, { flag: true, strategy })
      await flushPromises()
      expect(wavesApi.show).not.toHaveBeenCalled()
      expect(strategyApi.summary).not.toHaveBeenCalled()
      expect(w.vm.$router.currentRoute.value.name).toBe('waves.detail')
      expect(w.vm.$router.currentRoute.value.params.waveUlid).toBe(WAVE_ULID)
      w.unmount()
    }
  })

  it('W2: header, back button to the wave and the "Brand · Wave" subtitle', async () => {
    prime()
    const w = await mountStrategy(StrategyPage, {})
    await flushPromises()
    expect(w.get('[data-test="strategy-heading"]').text()).toBe('Strategy & Scripts')
    expect(w.get('[data-test="strategy-subtitle"]').text()).toBe('Acme Corp · Spring push')
    const back = w.get('[data-test="strategy-back"]')
    expect(back.attributes('href')).toBe(`/brands/${BRAND_ULID}/waves/${WAVE_ULID}`)
    expect(back.attributes('aria-label')).toBe('Back to wave')
    w.unmount()
  })

  it('PL-3.3 fix 3: a copied wave reads "Brand · its own name" and "Copied from <source>" appears once', async () => {
    prime()
    vi.mocked(wavesApi.show).mockResolvedValue({
      data: makeWave({ created_from: { id: 'src', name: 'Autumn Source Wave' } }),
    })
    vi.mocked(strategyApi.copyProgress).mockResolvedValue({ data: null } as never)
    const w = await mountStrategy(StrategyPage, {})
    await flushPromises()
    expect(w.get('[data-test="strategy-subtitle"]').text()).toBe('Acme Corp · Spring push')
    const page = w.get('[data-test="strategy-page"]').text()
    expect(page.split('Copied from Autumn Source Wave')).toHaveLength(2)
    expect(w.get('[data-test="wave-copied-from"]').text()).toContain(
      'Copied from Autumn Source Wave',
    )
    w.unmount()
  })

  it('W3 (PL-2.3): six steps; USPs, Personas, Matrix and Concepts are links, Creators and Scripts say "Not available yet" with no lock', async () => {
    prime()
    const w = await mountStrategy(StrategyPage, {})
    await flushPromises()
    for (const key of ['usps', 'personas', 'matrix', 'concepts']) {
      const step = w.get(`[data-test="strategy-step-${key}"]`)
      expect(step.element.tagName).toBe('A')
      expect(step.attributes('aria-disabled')).toBeUndefined()
    }
    for (const key of ['creators', 'scripts']) {
      const step = w.get(`[data-test="strategy-step-${key}"]`)
      expect(step.element.tagName).not.toBe('A')
      expect(step.attributes('aria-disabled')).toBe('true')
      expect(step.attributes('tabindex')).toBeUndefined()
      expect(step.find('.mdi-lock-outline, .mdi-lock').exists()).toBe(false)
      expect(w.get(`[data-test="strategy-step-${key}-status"]`).text()).toContain(
        'Not available yet',
      )
    }
    expect(w.text()).not.toContain('Locked until all concepts are approved')
    expect(w.get('[data-test="strategy-step-matrix-status"]').text()).not.toBe('')
    expect(w.get('[data-test="strategy-step-usps-status"]').text()).toBe('3 USPs')
    w.unmount()
  })

  it('W3: the route picks the step; a failed load shows the not-found state, not a half page', async () => {
    prime()
    const usps = await mountStrategy(StrategyPage, {})
    await flushPromises()
    expect(usps.find('[data-test="usps-step"]').exists()).toBe(true)
    expect(usps.find('[data-test="personas-step"]').exists()).toBe(false)
    usps.unmount()

    const personas = await mountStrategy(
      StrategyPage,
      {},
      {
        route: `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/personas`,
      },
    )
    await flushPromises()
    expect(personas.find('[data-test="personas-step"]').exists()).toBe(true)
    personas.unmount()

    vi.mocked(strategyApi.summary).mockRejectedValue(new Error('404'))
    const gone = await mountStrategy(StrategyPage, {})
    await flushPromises()
    expect(gone.get('[data-test="strategy-error"]').text()).toBe(
      'This strategy workspace was not found.',
    )
    expect(gone.find('[data-test="strategy-stepper"]').exists()).toBe(false)
    gone.unmount()
  })
  it('PL-3.2a: the scripts address is refused to the wave while creators_scripts is off, and requests nothing', async () => {
    for (const creatorsScripts of [false, undefined]) {
      const w = await mountStrategy(
        StrategyPage,
        {},
        {
          strategy: true,
          creatorsScripts,
          route: `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/scripts`,
        },
      )
      await flushPromises()
      expect(strategyApi.summary).not.toHaveBeenCalled()
      expect(strategyApi.scripts).not.toHaveBeenCalled()
      expect(w.vm.$router.currentRoute.value.name).toBe('waves.detail')
      expect(w.find('[data-test="scripts-step"]').exists()).toBe(false)
      w.unmount()
    }
  })

  it('PL-3.2a: with the flag on the scripts address shows step 6 as the active step, with the scripts step in place of the completion bar and the page notes', async () => {
    prime()
    vi.mocked(strategyApi.scripts).mockResolvedValue({
      data: makeOverview('SK', [makeRailCreator(1, [1])]),
    })
    vi.mocked(strategyApi.script).mockResolvedValue({ data: makeScript(1) })
    vi.mocked(strategyApi.creators).mockResolvedValue({
      data: makeCreatorsData([makeCreatorMarket('SK', []), makeCreatorMarket('RO', [])]),
    })
    const w = await mountStrategy(
      StrategyPage,
      {},
      {
        strategy: true,
        creatorsScripts: true,
        route: `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/scripts`,
      },
    )
    await flushPromises()
    expect(w.find('[data-test="scripts-step"]').exists()).toBe(true)
    expect(w.get('[data-test="strategy-step-scripts"]').attributes('aria-current')).toBe('step')
    expect(w.find('[data-test="completion-bar"]').exists()).toBe(false)
    expect(w.find('[data-test="usps-step"]').exists()).toBe(false)
    // The stepper reads the overview without a market; the step reads its own rail with one.
    const markets = vi.mocked(strategyApi.scripts).mock.calls.map((c) => c[1])
    expect(markets).toContain(null)
    expect(markets).toContain('SK')
    w.unmount()
  })

  it('W4 (PL-3.1 CI fix): closing the notes expanded view returns focus to the expand control', async () => {
    prime()
    vi.mocked(strategyApi.listNotes).mockResolvedValue({ data: [], meta: {} } as never)
    const w = await mountStrategy(StrategyPage, {})
    // jsdom only focuses connected elements.
    document.body.appendChild(w.element.parentElement as HTMLElement)
    await flushPromises()
    // The step grid is not inside a v-for: a template ref in one is an array and the focus call finds nothing.
    await w.get('[data-test="notes-expand"]').trigger('click')
    await flushPromises()
    const sheet = w.findComponent(NotesSheet)
    expect(sheet.exists()).toBe(true)
    sheet.vm.$emit('update:modelValue', false)
    await flushPromises()
    expect(w.findComponent(NotesSheet).exists()).toBe(false)
    expect(document.activeElement).toBe(w.get('[data-test="notes-expand"]').element)
    w.unmount()
  })
})
