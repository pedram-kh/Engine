/**
 * PL-7.1 — the brand page's Editing kit behind `features.editing`: on, the card is drawn and its list asked for; off or absent, the
 * side column is exactly what it was (no card, no node, no `editing/*` request).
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

import { wavesApi } from '@/modules/waves/api/waves.api'
import { editingApi } from '@/modules/editing/api/editing.api'
import { BRAND_ULID, makeWave, mountWithApp } from '@/modules/waves/waveTestKit'
import { brandFilesApi } from '../api/brandFiles.api'
import { brandsApi } from '../api/brands.api'
import BrandDetailPage from './BrandDetailPage.vue'

async function mountPage(editing: boolean | undefined) {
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
  const w = await mountWithApp(
    BrandDetailPage,
    {},
    { flag: true, editing, route: `/brands/${BRAND_ULID}` },
  )
  await flushPromises()
  return w
}

describe('BrandDetailPage — Editing kit (PL-7.1)', () => {
  beforeEach(() => vi.clearAllMocks())

  it('flag on: the kit card is drawn and its list asked for', async () => {
    const w = await mountPage(true)
    expect(w.find('[data-test="brand-editing-kit"]').exists()).toBe(true)
    expect(editingApi.kit).toHaveBeenCalledTimes(1)
    w.unmount()
  })

  it.each([false, undefined])('flag %s: no card, no node, no editing request', async (editing) => {
    const w = await mountPage(editing)
    expect(w.find('[data-test="brand-editing-kit"]').exists()).toBe(false)
    expect(w.html()).not.toContain('editing-kit')
    expect(editingApi.kit).not.toHaveBeenCalled()
    expect(w.get('[data-test="brand-detail-side"]').element.children).toHaveLength(2)
    w.unmount()
  })
})
