/**
 * PL-4.2 — "Preview as client": behind the same four flags, marked as a preview, and it reads only through the preview api.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/waves/api/waves.api', () => ({ wavesApi: { show: vi.fn() } }))
const fake = vi.hoisted(() => ({
  header: vi.fn(),
  usps: vi.fn(),
  personas: vi.fn(),
  matrix: vi.fn(),
  concepts: vi.fn(),
  creators: vi.fn(),
  script: vi.fn(),
  image: vi.fn(),
}))
vi.mock('../api/clientShare.api', () => ({
  MARKET_SECTIONS: [],
  previewApi: vi.fn(() => fake),
  clientShareApi: {
    state: vi.fn(),
    setSection: vi.fn(),
    putCreator: vi.fn(),
    putConcept: vi.fn(),
    notify: vi.fn(),
  },
}))

import { wavesApi } from '@/modules/waves/api/waves.api'
import { clientShareApi } from '../api/clientShare.api'
import { makeWave, mountStrategy } from '../strategyTestKit'
import ClientPreviewPage from './ClientPreviewPage.vue'

const ROUTE = '/brands/01BRANDULIDXXXXXXXXXXXXXX/waves/01WAVEULIDXXXXXXXXXXXXXXX/strategy/preview'

const HEADER = {
  id: 'w',
  name: 'Spring push',
  usps: { shared: true, count: 1, approved: null },
  markets: [
    {
      id: 'm1',
      code: 'SK',
      name: 'Slovakia',
      countries: ['SK'],
      sections: ['usps', 'personas', 'matrix', 'concepts', 'creators', 'scripts'].map((s) => ({
        section: s,
        shared: s === 'usps',
        count: null,
        approved: null,
      })),
    },
  ],
}

describe('ClientPreviewPage (PL-4.2)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    fake.header.mockResolvedValue(HEADER)
    fake.usps.mockResolvedValue({
      data: { audience_title: null, usps: [] },
      meta: { answer: null, history: [], comments: { open: 0, resolved: 0 } },
    })
  })

  it('flags off: goes back to the wave and asks nothing', async () => {
    const w = await mountStrategy(
      ClientPreviewPage,
      {},
      { strategy: true, creatorsScripts: true, portal: false, route: ROUTE },
    )
    await flushPromises()
    expect(w.vm.$router.currentRoute.value.name).toBe('waves.detail')
    expect(fake.header).not.toHaveBeenCalled()
    expect(w.find('[data-test="client-preview-page"]').exists()).toBe(false)
    w.unmount()
  })

  it('all four on: marked as a preview on the page, reads only the preview api, any role', async () => {
    for (const role of ['agency_admin', 'agency_manager', 'agency_staff']) {
      fake.header.mockClear()
      const w = await mountStrategy(
        ClientPreviewPage,
        {},
        { strategy: true, creatorsScripts: true, portal: true, role: role as never, route: ROUTE },
      )
      await flushPromises()
      expect(w.get('[data-test="client-preview-heading"]').text()).toBe('Preview as client')
      expect(w.get('[data-test="client-preview-banner"]').text()).toContain(
        'Nothing you do here is recorded',
      )
      expect(fake.header).toHaveBeenCalled()
      expect(clientShareApi.state).not.toHaveBeenCalled()
      expect(clientShareApi.notify).not.toHaveBeenCalled()
      w.unmount()
    }
  })

  it('"Back to strategy" returns to the workspace', async () => {
    const w = await mountStrategy(
      ClientPreviewPage,
      {},
      { strategy: true, creatorsScripts: true, portal: true, route: ROUTE },
    )
    await flushPromises()
    await w.get('[data-test="client-preview-back"]').trigger('click')
    await flushPromises()
    expect(w.vm.$router.currentRoute.value.name).toBe('strategy.index')
    w.unmount()
  })
})
