/**
 * PL-8 Stage 2 Session B (2d) — the brand page's "Ad library" tab behind `features.client_ad_review`: on, a Brand / Ad library tab bar
 * and, on the library tab, the library read; off or absent, the page is exactly what it was (no tab bar, no node, no library request).
 */
import type { BrandResource } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/brands.api', () => ({ brandsApi: { show: vi.fn(), archive: vi.fn() } }))
vi.mock('../api/brandFiles.api', () => ({
  brandFilesApi: { list: vi.fn(), upload: vi.fn(), remove: vi.fn() },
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
vi.mock('@/modules/editing/api/editing.api', () => ({ editingApi: { kit: vi.fn() } }))
vi.mock('@/modules/editing/api/clientReview.api', () => ({
  clientReviewApi: { library: vi.fn(), libraryPlay: vi.fn(), libraryDownload: vi.fn() },
}))

import { clientReviewApi } from '@/modules/editing/api/clientReview.api'
import { editingApi } from '@/modules/editing/api/editing.api'
import { wavesApi } from '@/modules/waves/api/waves.api'
import { BRAND_ULID, makeWave, mountWithApp } from '@/modules/waves/waveTestKit'
import { brandFilesApi } from '../api/brandFiles.api'
import { brandsApi } from '../api/brands.api'
import BrandDetailPage from './BrandDetailPage.vue'

async function mountPage(clientAdReview: boolean | undefined, query = '') {
  vi.mocked(brandsApi.show).mockResolvedValue({
    data: {
      id: BRAND_ULID,
      type: 'brands',
      attributes: { name: 'Acme', status: 'active', created_at: '2026-05-15T10:00:00Z' },
    },
  } as unknown as { data: BrandResource })
  vi.mocked(brandFilesApi.list).mockResolvedValue({
    data: [],
    meta: { total: 0, page: 1, per_page: 100, last_page: 1 },
  })
  vi.mocked(wavesApi.list).mockResolvedValue({
    data: [makeWave()],
    meta: { total: 1, page: 1, per_page: 25, last_page: 1 },
  })
  vi.mocked(editingApi.kit).mockResolvedValue([])
  vi.mocked(clientReviewApi.library).mockResolvedValue({
    brand: { id: BRAND_ULID, name: 'Acme' },
    items: [],
  })
  const w = await mountWithApp(
    BrandDetailPage,
    {},
    { flag: true, editing: true, clientAdReview, route: `/brands/${BRAND_ULID}${query}` },
  )
  await flushPromises()
  return w
}

describe('BrandDetailPage — Ad library tab (PL-8 2d)', () => {
  beforeEach(() => vi.clearAllMocks())

  it('flag on: the tab bar is drawn; the library is read only on its tab', async () => {
    const w = await mountPage(true)
    expect(w.find('[data-test="brand-detail-tabs"]').exists()).toBe(true)
    expect(w.find('[data-test="brand-ad-library"]').exists()).toBe(false)
    expect(clientReviewApi.library).not.toHaveBeenCalled()
    w.unmount()
    const lib = await mountPage(true, '?tab=library')
    expect(lib.find('[data-test="brand-ad-library"]').exists()).toBe(true)
    expect(lib.find('[data-test="brand-ad-library-empty"]').exists()).toBe(true)
    expect(clientReviewApi.library).toHaveBeenCalledTimes(1)
    lib.unmount()
  })

  it.each([false, undefined])(
    'flag %s: no tab bar, no node, no library request, even with ?tab=library',
    async (on) => {
      const w = await mountPage(on, '?tab=library')
      expect(w.find('[data-test="brand-detail-tabs"]').exists()).toBe(false)
      expect(w.find('[data-test="brand-ad-library"]').exists()).toBe(false)
      expect(w.html()).not.toContain('ad-library')
      expect(clientReviewApi.library).not.toHaveBeenCalled()
      // The brand's own details still show (the PL-7 page).
      expect(w.find('[data-test="brand-detail-side"]').exists()).toBe(true)
      w.unmount()
    },
  )
})
