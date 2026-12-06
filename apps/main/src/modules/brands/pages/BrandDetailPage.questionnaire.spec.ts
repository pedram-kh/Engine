/**
 * PL-6X.1 — the questionnaire card on the brand page behind `features.client_onboarding` (and the portal flags it needs).
 * With the flag off, in every partial state, the page gains no card, no API call and no node (comment nodes included).
 */
import type { BrandResource } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/brands.api', () => ({ brandsApi: { show: vi.fn(), archive: vi.fn() } }))
vi.mock('../api/brandFiles.api', () => ({
  brandFilesApi: {
    list: vi.fn(),
    initUpload: vi.fn(),
    completeUpload: vi.fn(),
    show: vi.fn(),
    delete: vi.fn(),
  },
}))
vi.mock('@/modules/waves/api/waves.api', () => ({
  wavesApi: {
    list: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    show: vi.fn(),
    campaignOptions: vi.fn(),
  },
}))
vi.mock('../api/clientAccess.api', () => ({
  clientAccessApi: {
    list: vi.fn(),
    add: vi.fn(),
    resend: vi.fn(),
    restore: vi.fn(),
    removeAccess: vi.fn(),
    delete: vi.fn(),
  },
}))
vi.mock('../api/questionnaire.api', () => ({
  questionnaireApi: { show: vi.fn(), send: vi.fn(), setBookingUrl: vi.fn(), useUsps: vi.fn() },
}))

import { wavesApi } from '@/modules/waves/api/waves.api'
import { BRAND_ULID, makeWave, mountWithApp } from '@/modules/waves/waveTestKit'
import { brandFilesApi } from '../api/brandFiles.api'
import { brandsApi } from '../api/brands.api'
import { clientAccessApi } from '../api/clientAccess.api'
import { questionnaireApi } from '../api/questionnaire.api'
import BrandDetailPage from './BrandDetailPage.vue'

async function mountPage(flags: {
  strategy: boolean
  creators: boolean
  portal: boolean
  onboarding: boolean | undefined
  /** The state of the questionnaire the API reports (default: sent, so the answers button is there). */
  questionnaire?: 'unsent' | 'open' | 'submitted'
}) {
  vi.mocked(brandsApi.show).mockResolvedValue({
    data: {
      id: BRAND_ULID,
      type: 'brands',
      attributes: {
        name: 'Acme',
        slug: 'acme',
        description: null,
        industry: null,
        website_url: null,
        logo_url: null,
        status: 'active',
        created_at: '2026-05-15T10:00:00.000000Z',
      },
    } as unknown as BrandResource,
  })
  vi.mocked(brandFilesApi.list).mockResolvedValue({
    data: [],
    meta: { total: 0, page: 1, per_page: 100, last_page: 1 },
  })
  vi.mocked(wavesApi.list).mockResolvedValue({
    data: [makeWave()],
    meta: { total: 1, page: 1, per_page: 25, last_page: 1 },
  })
  vi.mocked(clientAccessApi.list).mockResolvedValue({
    data: [],
    meta: { total: 0, portal_url: 'https://portal.example.test/p/abc' },
  })
  vi.mocked(questionnaireApi.show).mockResolvedValue({
    state: flags.questionnaire ?? 'open',
    sent_at: null,
    submitted_at: null,
    changed_after_submit_at: null,
    progress: {
      answered: 0,
      total: 35,
      required_total: 20,
      required_answered: 0,
      complete: false,
      sections: [],
    },
    questions: [],
    booking_url: null,
  })
  const w = await mountWithApp(
    BrandDetailPage,
    {},
    {
      flag: true,
      strategy: flags.strategy,
      creatorsScripts: flags.creators,
      portal: flags.portal,
      clientOnboarding: flags.onboarding,
      route: `/brands/${BRAND_ULID}`,
    },
  )
  await flushPromises()
  return w
}

describe('BrandDetailPage behind features.client_onboarding (PL-6X.1)', () => {
  beforeEach(() => vi.clearAllMocks())

  // All 16 states of strategy / creators_scripts / portal / client_onboarding (waves is on: the page needs it).
  const MATRIX: Array<[string, boolean, boolean, boolean, boolean]> = []
  for (let n = 0; n < 16; n++) {
    const [strategy, creators, portal, onboarding] = [!!(n & 8), !!(n & 4), !!(n & 2), !!(n & 1)]
    MATRIX.push([
      `strategy ${strategy}, creators_scripts ${creators}, portal ${portal}, client_onboarding ${onboarding}`,
      strategy,
      creators,
      portal,
      onboarding,
    ])
  }

  it.each(MATRIX)('matrix: %s', async (_n, strategy, creators, portal, onboarding) => {
    const w = await mountPage({ strategy, creators, portal, onboarding })
    const expected = strategy && creators && portal && onboarding
    expect(w.find('[data-test="brand-questionnaire-panel"]').exists()).toBe(expected)
    expect(vi.mocked(questionnaireApi.show).mock.calls.length > 0).toBe(expected)
    expect(w.find('[data-test="brand-files-answers-link"]').exists()).toBe(expected)
    if (!expected) expect(w.html()).not.toContain('questionnaire')
    w.unmount()
  })

  it('A9: "Questionnaire answers" is a button, and only once the questionnaire has been sent', async () => {
    const all = { strategy: true, creators: true, portal: true, onboarding: true }
    const unsent = await mountPage({ ...all, questionnaire: 'unsent' })
    expect(unsent.find('[data-test="brand-files-answers-link"]').exists()).toBe(false)
    unsent.unmount()
    for (const state of ['open', 'submitted'] as const) {
      const w = await mountPage({ ...all, questionnaire: state })
      const link = w.get('[data-test="brand-files-answers-link"]')
      expect(link.classes()).toContain('v-btn')
      expect(link.text()).toBe('Questionnaire answers')
      w.unmount()
    }
  })

  it('flag absent (not false): the side column is what it was, no comment node', async () => {
    const w = await mountPage({
      strategy: true,
      creators: true,
      portal: true,
      onboarding: undefined,
    })
    const side = w.get('[data-test="brand-detail-side"]')
    expect(side.element.children).toHaveLength(3)
    const stray = Array.from(side.element.childNodes).filter(
      (n) =>
        n.nodeType === Node.COMMENT_NODE ||
        (n.nodeType === Node.TEXT_NODE && (n.textContent ?? '') !== ''),
    )
    expect(stray).toHaveLength(0)
    w.unmount()
  })
})
