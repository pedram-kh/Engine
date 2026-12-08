/**
 * PL-7.2 (Q21) — the editor's "Deliverables": the waves of the editor's own jobs, and the chosen wave's deliverables, read only. Another
 * editor's job in the same wave shows the placeholder and no Play or Download.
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

  it("the editor's own job: Play and Download; another editor's: the placeholder and neither", async () => {
    const { wrapper } = await mountEditing(EditorDeliverablesPage, { path: '/editor/deliverables' })
    expect(wrapper.find('[data-test="deliverables-play-VA1"]').exists()).toBe(true)
    const other = wrapper.find('[data-test="deliverables-ad-JOBB-1"]')
    expect(other.find('[data-test="ad-thumb-placeholder"]').exists()).toBe(true)
    expect(other.find('button').exists()).toBe(false)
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
