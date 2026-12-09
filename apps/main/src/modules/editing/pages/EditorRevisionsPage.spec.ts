/** PL-7.3 Stage 2 — "Revisions": the editor's jobs sent back (each linking to its round), then those resubmitted; empty and error. */
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { jobs: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { jobRow, mountEditing } from '@/modules/editing/editingTestKit'
import EditorRevisionsPage from './EditorRevisionsPage.vue'

const SENT = jobRow({ state: 'changes_requested', round: 1 })
const WAITING = jobRow({ id: '01JOB0000000000000000000B2', state: 'in_review', round: 1 })
const FIRST_REVIEW = jobRow({ id: '01JOB0000000000000000000C3', state: 'in_review', round: 0 })
const EDITING = jobRow({ id: '01JOB0000000000000000000D4', state: 'editing' })

describe('EditorRevisionsPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.jobs).mockResolvedValue([SENT, WAITING, FIRST_REVIEW, EDITING])
  })

  it('lists the jobs sent back first, linking to their round, then the resubmitted ones; nothing else', async () => {
    const { wrapper } = await mountEditing(EditorRevisionsPage, { path: '/editor/revisions' })
    expect(editingApi.jobs).toHaveBeenCalledWith('AGENCY', 'mine')
    const open = wrapper.find('[data-test="editor-revisions-open"]')
    expect(open.text()).toContain('Changes requested')
    expect(open.find(`[data-test="editor-revisions-row-${SENT.id}"]`).attributes('href')).toBe(
      `/editor/jobs/${SENT.id}/revisions`,
    )
    const waiting = wrapper.find('[data-test="editor-revisions-waiting"]')
    expect(waiting.find(`[data-test="editor-revisions-row-${WAITING.id}"]`).exists()).toBe(true)
    expect(wrapper.find(`[data-test="editor-revisions-row-${FIRST_REVIEW.id}"]`).exists()).toBe(
      false,
    )
    expect(wrapper.find(`[data-test="editor-revisions-row-${EDITING.id}"]`).exists()).toBe(false)
    expect(wrapper.find('[data-test="editor-revisions-empty"]').exists()).toBe(false)
  })

  it('says so when no job was sent back', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([EDITING])
    const { wrapper } = await mountEditing(EditorRevisionsPage, { path: '/editor/revisions' })
    expect(wrapper.find('[data-test="editor-revisions-empty"]').text()).toBe(
      'No job of yours has been sent back.',
    )
  })

  it('shows an error when the list cannot be loaded', async () => {
    vi.mocked(editingApi.jobs).mockRejectedValue(new Error('x'))
    const { wrapper } = await mountEditing(EditorRevisionsPage, { path: '/editor/revisions' })
    expect(wrapper.find('[data-test="editor-revisions-error"]').exists()).toBe(true)
  })
})
