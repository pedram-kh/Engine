/** PL-1.1 W6 — WaveDetailPage: shell fields, campaign link, flag-off redirect, 404 state. */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/waves.api', () => ({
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

vi.mock('@/modules/editing/api/progress.api', () => ({ progressApi: { show: vi.fn() } }))

import { progressApi } from '@/modules/editing/api/progress.api'
import { wavesApi } from '../api/waves.api'
import { AGENCY_ULID, BRAND_ULID, makeWave, mountWithApp, WAVE_ULID } from '../waveTestKit'
import WaveDetailPage from './WaveDetailPage.vue'

describe('WaveDetailPage (PL-1.1 W6)', () => {
  beforeEach(() => vi.clearAllMocks())

  it('shows the wave shell: name, status, brand, go-live, markets, progress, creator', async () => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    const w = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    expect(wavesApi.show).toHaveBeenCalledWith(AGENCY_ULID, BRAND_ULID, WAVE_ULID)
    expect(w.get('[data-test="wave-detail-heading"]').text()).toBe('Spring push')
    expect(w.get('[data-test="wave-status"]').text()).toBe('Draft')
    expect(w.get('[data-test="wave-field-brand"]').text()).toContain('Acme Corp')
    expect(w.get('[data-test="wave-field-go-live"]').text()).toContain('2026')
    expect(w.get('[data-test="wave-field-markets"]').text()).toContain('Spain')
    expect(w.get('[data-test="wave-field-markets"]').text()).toContain('Portugal')
    expect(w.get('[data-test="wave-field-progress"]').text()).toContain('Not started')
    expect(w.get('[data-test="wave-field-created-by"]').text()).toContain('Ada Admin')
    w.unmount()
  })

  it('links to the campaign when there is one, and says so when there is not', async () => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave({}, true) })
    const linked = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    const link = linked.get('[data-test="wave-campaign-link"]')
    expect(link.text()).toBe('Spring campaign')
    expect(link.attributes('href')).toBe('/campaigns/01CAMPAIGNULIDXXXXXXXXXX')
    linked.unmount()

    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    const unlinked = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    expect(unlinked.find('[data-test="wave-campaign-link"]').exists()).toBe(false)
    expect(unlinked.get('[data-test="wave-field-campaign"]').text()).toContain('No campaign linked')
    unlinked.unmount()
  })

  it('PL-7.1, PL-8X (R5, R7): Editing, Deliverables and Progress show only with features.editing on; off or absent adds no node', async () => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    const on = await mountWithApp(WaveDetailPage, {}, { strategy: true, editing: true })
    await flushPromises()
    for (const page of ['editing', 'deliverables', 'progress']) {
      expect(on.get(`[data-test="wave-${page}-btn"]`).attributes('href')).toBe(
        `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/${page}`,
      )
    }
    // What the three buttons add, and nothing else, is what the page has more than with the flag off.
    const buttons = (w: typeof on): string[] =>
      [...w.get('[data-test="wave-strategy-btn"]').element.parentElement!.childNodes]
        .filter((n) => n.nodeType !== Node.TEXT_NODE || n.textContent !== '')
        .map((n) => (n instanceof Element ? (n.getAttribute('data-test') ?? n.tagName) : 'other'))
    expect(buttons(on)).toEqual([
      'wave-strategy-btn',
      'wave-editing-btn',
      'wave-deliverables-btn',
      'wave-progress-btn',
      'wave-edit-btn',
    ])
    on.unmount()

    for (const editing of [false, undefined]) {
      const off = await mountWithApp(WaveDetailPage, {}, { strategy: true, editing })
      await flushPromises()
      expect(buttons(off)).toEqual(['wave-strategy-btn', 'wave-edit-btn'])
      for (const page of ['editing', 'deliverables', 'progress']) {
        expect(off.html(), page).not.toContain(`wave-${page}-btn`)
      }
      off.unmount()
    }
  })

  it('PL-3.3: "Copied from <wave>" shows only with strategy on and a source; otherwise no field', async () => {
    const copied = makeWave({ created_from: { id: 'src', name: 'Wave 7' } })
    vi.mocked(wavesApi.show).mockResolvedValue({ data: copied })
    const on = await mountWithApp(WaveDetailPage, {}, { strategy: true })
    await flushPromises()
    expect(on.get('[data-test="wave-field-copied-from"]').text()).toContain('Copied from Wave 7')
    on.unmount()

    const off = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    expect(off.find('[data-test="wave-field-copied-from"]').exists()).toBe(false)
    off.unmount()

    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave({ created_from: null }) })
    const plain = await mountWithApp(WaveDetailPage, {}, { strategy: true })
    await flushPromises()
    expect(plain.find('[data-test="wave-field-copied-from"]').exists()).toBe(false)
    plain.unmount()
  })

  it('PL-1.2 W3: a locked link says why, an open one does not', async () => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave({ link_locked: true }, true) })
    const locked = await mountWithApp(WaveDetailPage, {}, { strategy: true, creatorsScripts: true })
    await flushPromises()
    expect(locked.get('[data-test="wave-link-locked"]').text()).toContain('Selected or further')
    // PL-3.3 fix 4: the link and the "Locked: ..." line sit in one stacking cell, not run together on a row.
    const cell = locked.get('[data-test="wave-field-campaign"] dd')
    expect(cell.classes()).toContain('wave-campaign')
    expect(cell.get('[data-test="wave-link-locked"]').classes()).toContain('wave-campaign__locked')
    locked.unmount()

    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave({ link_locked: false }, true) })
    const open = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    expect(open.find('[data-test="wave-link-locked"]').exists()).toBe(false)
    open.unmount()
  })

  it('staging walk C15: the green line once the client approved every ad; not before, and a failed read shows nothing', async () => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    const open = async () => {
      const w = await mountWithApp(WaveDetailPage, {}, { editing: true, clientAdReview: true })
      await flushPromises()
      expect(w.find('[data-test="wave-detail-card"]').exists()).toBe(true)
      const line = w.find('[data-test="ads-client-approved"]')
      const text = line.exists() ? line.text() : null
      w.unmount()
      return text
    }
    vi.mocked(progressApi.show).mockResolvedValue({
      client_approved: { count: 1, approved_at: '2026-12-21T10:00:00Z' },
    } as never)
    expect(await open()).toBe('1 ad approved by the client on Dec 21, 2026')
    expect(progressApi.show).toHaveBeenCalledWith(AGENCY_ULID, BRAND_ULID, WAVE_ULID)
    vi.mocked(progressApi.show).mockResolvedValue({ client_approved: null } as never)
    expect(await open()).toBeNull()
    vi.mocked(progressApi.show).mockRejectedValue(new Error('down'))
    expect(await open()).toBeNull()
  })

  it.each([
    [{ editing: true, clientAdReview: false }],
    [{ editing: false, clientAdReview: true }],
    [{ editing: true }],
  ])('C15 with a flag off %j: no request and no line', async (flags) => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    const w = await mountWithApp(WaveDetailPage, {}, flags)
    await flushPromises()
    expect(w.find('[data-test="wave-detail-card"]').exists()).toBe(true)
    expect(progressApi.show).not.toHaveBeenCalled()
    expect(w.find('[data-test="ads-client-approved"]').exists()).toBe(false)
    w.unmount()
  })

  it('Edit is for an admin or manager only', async () => {
    vi.mocked(wavesApi.show).mockResolvedValue({ data: makeWave() })
    const admin = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    expect(admin.find('[data-test="wave-edit-btn"]').exists()).toBe(true)
    admin.unmount()
    const staff = await mountWithApp(WaveDetailPage, {}, { role: 'agency_staff' })
    await flushPromises()
    expect(staff.find('[data-test="wave-edit-btn"]').exists()).toBe(false)
    staff.unmount()
  })

  it('with the flag off (or absent) it redirects to the brand and never loads the wave', async () => {
    for (const flag of [false, 'absent'] as const) {
      const w = await mountWithApp(WaveDetailPage, {}, { flag })
      await flushPromises()
      expect(wavesApi.show).not.toHaveBeenCalled()
      expect(w.vm.$router.currentRoute.value.name).toBe('brands.detail')
      expect(w.vm.$router.currentRoute.value.params.ulid).toBe(BRAND_ULID)
      w.unmount()
    }
  })

  it('shows the not-found state when the wave is unknown (the server answers 404)', async () => {
    vi.mocked(wavesApi.show).mockRejectedValue(new Error('404'))
    const w = await mountWithApp(WaveDetailPage, {})
    await flushPromises()
    expect(w.get('[data-test="wave-detail-error"]').text()).toBe('This wave was not found.')
    expect(w.find('[data-test="wave-detail-card"]').exists()).toBe(false)
    w.unmount()
  })
})
