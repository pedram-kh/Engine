/**
 * PL-7.2 — the wave's deliverables for the agency (frame 05 where it applies): ads grouped by creator with thumbnail (or the
 * placeholder), state and current version; the counts; "Ready for the client" as not yet with the reason; Play and Download where the
 * reader may open the job. Read only for admin, manager and staff alike. With `features.editing` off the page leaves for the wave and
 * makes no `editing/*` request.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { deliverables: vi.fn(), play: vi.fn(), download: vi.fn() },
}))
vi.mock('@/modules/editing/jobView', async (orig) => ({
  ...(await orig<typeof import('@/modules/editing/jobView')>()),
  followLink: vi.fn(),
}))
vi.mock('@catalyst/client-view/player', async (orig) => ({
  ...(await orig<typeof import('@catalyst/client-view/player')>()),
  drawSignedImage: vi.fn(async () => true),
}))

import { drawSignedImage } from '@catalyst/client-view/player'
import { editingApi } from '@/modules/editing/api/editing.api'
import { followLink } from '@/modules/editing/jobView'
import { deliverables, mountEditing } from '@/modules/editing/editingTestKit'
import WaveDeliverablesPage from './WaveDeliverablesPage.vue'

const PATH = '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A/deliverables'

describe('WaveDeliverablesPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.deliverables).mockResolvedValue(deliverables())
  })

  it('groups the ads by creator, with the current version, the state and the job count', async () => {
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    expect(editingApi.deliverables).toHaveBeenCalledWith('AGENCY', '01WAVE0000000000000000000A')
    expect(wrapper.find('[data-test="wave-deliverables-heading"]').text()).toBe(
      'Wave 7 — deliverables',
    )
    const lucia = wrapper.find('[data-test="deliverables-creator-0"]')
    expect(lucia.text()).toContain('Lucia Horváthová')
    expect(lucia.text()).toContain('SK')
    expect(lucia.text()).toContain('Edited by Marco Silva')
    expect(wrapper.find('[data-test="deliverables-job-count-JOBA"]').text()).toBe('2/3 uploaded')
    const ad1 = wrapper.find('[data-test="deliverables-ad-JOBA-1"]')
    expect(ad1.text()).toContain('Hook A')
    expect(ad1.text()).toContain('Current: V2')
    expect(ad1.text()).toContain('Uploaded')
    expect(wrapper.find('[data-test="deliverables-ad-JOBA-3"]').text()).toContain('No file yet')
    expect(wrapper.find('[data-test="deliverables-creator-1"]').text()).toContain('Martin Kováč')
  })

  it('a thumbnail where the answer carries a link, the placeholder where it does not', async () => {
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    const picture = wrapper.find(
      '[data-test="deliverables-ad-JOBA-1"] [data-test="ad-thumb-image"] canvas',
    )
    expect(drawSignedImage).toHaveBeenCalledTimes(1)
    expect(drawSignedImage).toHaveBeenCalledWith(
      picture.element,
      'https://media.example.test/t1.jpg',
    )
    for (const ad of ['JOBA-2', 'JOBA-3', 'JOBB-1']) {
      const cell = wrapper.find(`[data-test="deliverables-ad-${ad}"]`)
      expect(cell.find('[data-test="ad-thumb-placeholder"]').exists(), ad).toBe(true)
      expect(cell.find('canvas').exists(), ad).toBe(false)
    }
  })

  it('a thumbnail that fails to load falls back to the placeholder', async () => {
    vi.mocked(drawSignedImage).mockResolvedValueOnce(false)
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    const cell = wrapper.find('[data-test="deliverables-ad-JOBA-1"]')
    expect(cell.find('[data-test="ad-thumb-placeholder"]').exists()).toBe(true)
    expect(cell.find('canvas').exists()).toBe(false)
  })

  it('the counts and "Ready for the client: Not yet" with the honest reason', async () => {
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_manager',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-counts"]').text()).toContain('3')
    expect(wrapper.find('[data-test="deliverables-count-empty"]').text()).toContain('1')
    expect(wrapper.find('[data-test="deliverables-count-in_review"]').text()).toContain('1')
    expect(wrapper.find('[data-test="deliverables-count-jobs-in-review"]').text()).toContain(
      '1 / 2',
    )
    expect(wrapper.find('[data-test="deliverables-ready"]').text()).toContain('Not yet')
    const notice = wrapper.find('[data-test="deliverables-not-ready"]').text()
    expect(notice).toContain('Ads approved: 0 of 4.')
    // walk C4: approving is here now; only sending to the client is later
    expect(notice).toContain('Sending to the client comes in a later update.')
    expect(notice).not.toContain('Approving')
  })

  it('walk C4: the subtitle no longer says "Read only"; the creators count takes the plural form (1 creator, 2 creators)', async () => {
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_manager',
      path: PATH,
    })
    expect(wrapper.text()).toContain('Every ad of this wave, grouped by creator.')
    expect(wrapper.text()).not.toContain('Read only')
    expect(wrapper.find('[data-test="deliverables-tally"]').text()).toMatch(/· 2 creators$/)
  })

  it('walk C4: one creator reads "1 creator" (the singular form)', async () => {
    const d = deliverables()
    vi.mocked(editingApi.deliverables).mockResolvedValue({
      ...d,
      counts: { ...d.counts, creators: 1 },
    })
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_manager',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-tally"]').text()).toMatch(/· 1 creator$/)
  })

  it('no ads at all: the other reason', async () => {
    vi.mocked(editingApi.deliverables).mockResolvedValue(
      deliverables({
        creators: [],
        not_ready_reason: 'no_ads',
        approved_of_total: { approved: 0, total: 0 },
      }),
    )
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_staff',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-not-ready"]').text()).toContain(
      'No ads have been made for this wave yet.',
    )
    expect(wrapper.find('[data-test="deliverables-empty"]').exists()).toBe(true)
  })

  it('ready for the client: no notice, and "Yes" (positive control for the not-yet line)', async () => {
    vi.mocked(editingApi.deliverables).mockResolvedValue(
      deliverables({ ready_for_client: true, not_ready_reason: null }),
    )
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-not-ready"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="deliverables-ready"]').text()).toContain('Yes')
  })

  it('PL-7.3: ready for the client says sending to the client comes later; not ready draws no such line (control)', async () => {
    vi.mocked(editingApi.deliverables).mockResolvedValue(
      deliverables({ ready_for_client: true, not_ready_reason: null }),
    )
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-ready"]').attributes('data-ready')).toBe('yes')
    expect(wrapper.find('[data-test="deliverables-ready-later"]').text()).toContain(
      'Sending to the client comes in a later update.',
    )
    wrapper.unmount()
    vi.mocked(editingApi.deliverables).mockResolvedValue(deliverables())
    const again = await mountEditing(WaveDeliverablesPage, { role: 'agency_admin', path: PATH })
    expect(again.wrapper.find('[data-test="deliverables-ready"]').attributes('data-ready')).toBe(
      'no',
    )
    expect(again.wrapper.find('[data-test="deliverables-ready-later"]').exists()).toBe(false)
  })

  it('PL-7.3: a job with decisions shows its review line and round; the wave counts its jobs sent back and approved', async () => {
    const d = deliverables()
    const job = d.creators[0]!.jobs[0]!
    d.creators[0]!.jobs[0] = {
      ...job,
      state: 'changes_requested',
      round: 2,
      counts: { ...job.counts, uploaded: 0, approved: 1, changes_requested: 1 },
    }
    d.counts = { ...d.counts, jobs_changes_requested: 1, jobs_approved: 0 }
    vi.mocked(editingApi.deliverables).mockResolvedValue(d)
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-job-review-JOBA"]').text()).toBe(
      '1 approved · 1 sent back · Round 2',
    )
    expect(wrapper.find('[data-test="deliverables-count-jobs-changes"]').text()).toContain('1 /')
    expect(wrapper.find('[data-test="deliverables-count-jobs-approved"]').text()).toContain('0 /')
    expect(wrapper.findAll('[data-test^="deliverables-job-review-"]')).toHaveLength(1)
  })

  it('Play opens the player; Download follows the link (where the job may be opened)', async () => {
    vi.mocked(editingApi.play).mockResolvedValue({
      url: 'https://media.example.test/v.mp4',
      expires_in: 900,
    })
    vi.mocked(editingApi.download).mockResolvedValue({
      url: 'https://media.example.test/d.mp4',
      expires_in: 300,
    })
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_staff',
      path: PATH,
    })
    await wrapper.find('[data-test="deliverables-play-VA1"]').trigger('click')
    await flushPromises()
    expect(editingApi.play).toHaveBeenCalledWith('AGENCY', 'VA1')
    expect(
      document.querySelector('[data-test="deliverables-player"] video')?.getAttribute('src'),
    ).toBe('https://media.example.test/v.mp4')
    await wrapper.find('[data-test="deliverables-download-VA2"]').trigger('click')
    await flushPromises()
    expect(editingApi.download).toHaveBeenCalledWith('AGENCY', 'VA2')
    expect(followLink).toHaveBeenCalledWith('https://media.example.test/d.mp4')
  })

  it('no Play or Download on a job the reader may not open, nor on an ad with no version', async () => {
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    expect(wrapper.find('[data-test="deliverables-play-VA1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="deliverables-play-VB1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="deliverables-download-VB1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="deliverables-ad-JOBA-3"] button').exists()).toBe(false)
  })

  it.each(['agency_admin', 'agency_manager', 'agency_staff'] as const)(
    // PL-7.3: plus the link to a job's review page (a link: it writes nothing).
    '%s: read only, the only buttons are back, Play, Download and Review ads',
    async (role) => {
      const { wrapper } = await mountEditing(WaveDeliverablesPage, { role, path: PATH })
      const tests = wrapper
        .findAll('button, a')
        .map((b) => b.attributes('data-test') ?? '')
        .filter((t) => t !== '')
      expect(tests.length).toBeGreaterThan(0)
      for (const t of tests) {
        expect(t, role).toMatch(
          /^(wave-deliverables-back|deliverables-play-|deliverables-download-|deliverables-job-link-)/,
        )
      }
    },
  )

  it('PL-7.3: "Review ads" on a job sent for review; none on a job still in editing', async () => {
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_staff',
      path: PATH,
    })
    const link = wrapper.find('[data-test="deliverables-job-link-JOBB"]')
    expect(link.text()).toBe('Review ads')
    expect(link.attributes('href')).toBe(
      '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A/editing/jobs/JOBB/review',
    )
    expect(wrapper.find('[data-test="deliverables-job-link-JOBA"]').exists()).toBe(false)
  })

  it('flag off: leaves for the wave before any editing request and draws nothing', async () => {
    const { router, wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
      features: { editing: false },
    })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(editingApi.deliverables).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('waves.detail')
    expect(wrapper.find('[data-test="wave-deliverables-page"]').exists()).toBe(false)
  })

  it('flag on: the page and its one request (control for the flag-off test)', async () => {
    const { router, wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: PATH,
    })
    expect(editingApi.deliverables).toHaveBeenCalledTimes(1)
    expect(router.currentRoute.value.name).toBe('waves.deliverables')
    expect(wrapper.find('[data-test="wave-deliverables-page"]').exists()).toBe(true)
  })
})
