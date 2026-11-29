/**
 * PL-4.1 Part 1 — the brand page and the Client access panel behind `features.portal`.
 *
 * With the flag off (false or absent), in every partial flag state, the page gains no panel, no API call and no node (comment nodes
 * included): its side column is exactly what it was before PL-4.1. With it on, the panel shows with the role gates.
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

import { wavesApi } from '@/modules/waves/api/waves.api'
import { BRAND_ULID, makeWave, mountWithApp, type Role } from '@/modules/waves/waveTestKit'
import { brandFilesApi } from '../api/brandFiles.api'
import { brandsApi } from '../api/brands.api'
import { clientAccessApi } from '../api/clientAccess.api'
import BrandDetailPage from './BrandDetailPage.vue'

function brand(status: 'active' | 'archived'): BrandResource {
  return {
    id: BRAND_ULID,
    type: 'brands',
    attributes: {
      name: 'Acme Corp',
      slug: 'acme',
      description: null,
      industry: null,
      website_url: null,
      logo_url: null,
      status,
      created_at: '2026-05-15T10:00:00.000000Z',
    },
  } as unknown as BrandResource
}

async function mountPage(opts: {
  flag?: boolean | 'absent'
  portal?: boolean
  strategy?: boolean
  creatorsScripts?: boolean
  role?: Role
}) {
  vi.mocked(brandsApi.show).mockResolvedValue({ data: brand('active') })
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
  const w = await mountWithApp(
    BrandDetailPage,
    {},
    {
      flag: opts.flag ?? true,
      role: opts.role,
      portal: opts.portal,
      strategy: opts.strategy,
      creatorsScripts: opts.creatorsScripts,
      route: `/brands/${BRAND_ULID}`,
    },
  )
  await flushPromises()
  return w
}

describe('BrandDetailPage behind features.portal (PL-4.1 Part 1)', () => {
  beforeEach(() => vi.clearAllMocks())

  const OFF_STATES: Array<[string, Parameters<typeof mountPage>[0]]> = [
    ['no flags at all', { flag: 'absent' }],
    ['waves only', { flag: true }],
    ['waves + strategy', { flag: true, strategy: true }],
    [
      'waves + strategy + creators_scripts (portal off)',
      { flag: true, strategy: true, creatorsScripts: true, portal: false },
    ],
    ['portal absent, all three others on', { flag: true, strategy: true, creatorsScripts: true }],
  ]

  it.each(OFF_STATES)(
    '%s: no Client access panel, no API call, no extra node',
    async (_name, opts) => {
      const w = await mountPage(opts)
      expect(w.find('[data-test="client-access-panel"]').exists()).toBe(false)
      expect(w.html()).not.toContain('client-access')
      expect(clientAccessApi.list).not.toHaveBeenCalled()
      const side = w.find('[data-test="brand-detail-side"]')
      if (side.exists()) {
        // The side column holds exactly the two PL-1.1 panels, and no more comment nodes than it had before PL-4.1.
        expect(side.element.children).toHaveLength(2)
        // Direct children only (the panels' own inner comments are theirs and unchanged): no comment node, and no text node that is not empty.
        const direct = Array.from(side.element.childNodes).filter(
          (n) =>
            n.nodeType === Node.COMMENT_NODE ||
            (n.nodeType === Node.TEXT_NODE && (n.textContent ?? '') !== ''),
        )
        expect(direct).toHaveLength(0)
      }
      w.unmount()
    },
  )

  it('portal on: the panel is the third card of the side column and loads this brand', async () => {
    const w = await mountPage({ flag: true, strategy: true, creatorsScripts: true, portal: true })
    const side = w.get('[data-test="brand-detail-side"]')
    expect(side.element.children).toHaveLength(3)
    expect(side.find('[data-test="client-access-panel"]').exists()).toBe(true)
    expect(clientAccessApi.list).toHaveBeenCalledWith('agency-ulid', BRAND_ULID)
    w.unmount()
  })

  it('portal on, staff: the panel and Copy link show, but no Add person', async () => {
    const w = await mountPage({
      flag: true,
      strategy: true,
      creatorsScripts: true,
      portal: true,
      role: 'agency_staff',
    })
    expect(w.find('[data-test="client-access-panel"]').exists()).toBe(true)
    expect(w.find('[data-test="client-access-copy-btn"]').exists()).toBe(true)
    expect(w.find('[data-test="client-access-explain"]').exists()).toBe(true)
    expect(w.find('[data-test="client-access-add-btn"]').exists()).toBe(false)
    w.unmount()
  })

  // The four-flag matrix (C2): all 16 states of waves / strategy / creators_scripts / portal. The card is on the page in exactly one.
  const MATRIX: Array<[string, boolean, boolean, boolean, boolean]> = []
  for (let n = 0; n < 16; n++) {
    const [waves, strategy, creators, portal] = [!!(n & 8), !!(n & 4), !!(n & 2), !!(n & 1)]
    MATRIX.push([
      `waves ${waves ? 'on' : 'off'}, strategy ${strategy ? 'on' : 'off'}, creators_scripts ${creators ? 'on' : 'off'}, portal ${portal ? 'on' : 'off'}`,
      waves,
      strategy,
      creators,
      portal,
    ])
  }

  it.each(MATRIX)(
    'four-flag matrix: %s',
    async (_name, waves, strategy, creatorsScripts, portal) => {
      const w = await mountPage({ flag: waves, strategy, creatorsScripts, portal })
      const expected = waves && strategy && creatorsScripts && portal
      expect(w.find('[data-test="client-access-panel"]').exists()).toBe(expected)
      expect(vi.mocked(clientAccessApi.list).mock.calls.length > 0).toBe(expected)
      if (!expected) expect(w.html()).not.toContain('client-access')
      w.unmount()
    },
  )
})
