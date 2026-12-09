/**
 * PL-7.2 (Q21) — the editor's "Deliverables": the waves of the editor's own jobs, and the chosen wave's deliverables, read only. Walk
 * fix B3: the server's answer holds only the editor's own jobs; the "This wave" card shows the wave's totals.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { jobs: vi.fn(), deliverables: vi.fn(), play: vi.fn(), download: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { deliverables, jobRow, mountEditing } from '@/modules/editing/editingTestKit'
import EditorDeliverablesPage from './EditorDeliverablesPage.vue'

describe('EditorDeliverablesPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow(),
      jobRow({ id: 'J2' }),
      jobRow({ id: 'J3', wave: { id: 'W3', name: 'Wave 3' } }),
    ])
    vi.mocked(editingApi.deliverables).mockResolvedValue(deliverables({ read_only: true }))
  })

  it("lists the waves of the editor's own jobs and opens the first, read only", async () => {
    const { wrapper } = await mountEditing(EditorDeliverablesPage, { path: '/editor/deliverables' })
    expect(editingApi.jobs).toHaveBeenCalledWith('AGENCY', 'mine')
    expect(editingApi.deliverables).toHaveBeenCalledTimes(1)
    expect(editingApi.deliverables).toHaveBeenCalledWith('AGENCY', '01WAVE0000000000000000000A')
    expect(wrapper.find('[data-test="editor-deliverables-wave"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="deliverables-read-only"]').exists()).toBe(true)
  })

  it("walk fix B3: the editor's own job with Play and Download; the This wave card shows the wave's totals, not the list's", async () => {
    // The server's answer for an editor holds only their own job (B3); the wave has 5 creators, 6 jobs and 18 ads.
    const mine = deliverables({ read_only: true })
    mine.creators = mine.creators.slice(0, 1)
    mine.counts = {
      ...mine.counts,
      total: 18,
      empty: 11,
      uploaded: 4,
      in_review: 3,
      jobs: 6,
      jobs_in_review: 1,
      creators: 5,
    }
    vi.mocked(editingApi.deliverables).mockResolvedValue(mine)
    const { wrapper } = await mountEditing(EditorDeliverablesPage, { path: '/editor/deliverables' })
    expect(wrapper.find('[data-test="deliverables-play-VA1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="deliverables-ad-JOBB-1"]').exists()).toBe(false)
    const card = wrapper.find('[data-test="deliverables-counts"]')
    expect(card.text()).toContain('of 18 uploaded · 5 creators') // walk C4: plural form, 5 → "creators"
    expect(card.findAll('.dlv__seg')).toHaveLength(18)
    expect(wrapper.find('[data-test="deliverables-count-jobs-in-review"]').text()).toContain(
      '1 / 6',
    )
  })

  it("the agency's bar stays one segment per listed ad, in creator order (unchanged)", async () => {
    vi.mocked(editingApi.deliverables).mockResolvedValue(deliverables({ read_only: false }))
    const { wrapper } = await mountEditing(EditorDeliverablesPage, { path: '/editor/deliverables' })
    const segs = wrapper.findAll('[data-test="deliverables-counts"] .dlv__seg')
    expect(segs).toHaveLength(4)
    expect(segs[0]?.classes().join(' ')).toContain('dlv__seg--')
  })

  it('the wave in the address is the one opened', async () => {
    await mountEditing(EditorDeliverablesPage, { path: '/editor/deliverables?wave=W3' })
    expect(editingApi.deliverables).toHaveBeenCalledWith('AGENCY', 'W3')
  })

  it('no jobs: the sentence, and no deliverables request', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([])
    const { wrapper } = await mountEditing(EditorDeliverablesPage, { path: '/editor/deliverables' })
    expect(wrapper.find('[data-test="editor-deliverables-none"]').exists()).toBe(true)
    expect(editingApi.deliverables).not.toHaveBeenCalled()
  })
})
