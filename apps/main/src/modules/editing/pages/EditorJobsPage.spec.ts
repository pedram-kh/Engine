/** PL-7.1 — My jobs (frame 01): counters, the editor's jobs with state, creator, market, wave, brand and due date; search; empty, loading and error. */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { jobs: vi.fn(), counts: vi.fn(), claim: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { apiError, jobRow, mountEditing } from '@/modules/editing/editingTestKit'
import EditorJobsPage from './EditorJobsPage.vue'

const MINE = [
  jobRow(),
  jobRow({
    id: '01JOB0000000000000000000B2',
    creator: { name: 'Ioana Dumitru', market: { id: 'R', name: 'Romania', code: 'RO' } },
    brand: { id: '01BRAND00000000000000000W1', name: 'Wolt' },
    wave: { id: 'W3', name: 'Wave 3' },
    state: 'ready',
    assignment_source: 'claimed',
    script_number: 2,
    due_on: '2026-10-21',
  }),
]

describe('EditorJobsPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.jobs).mockImplementation(async (_a, scope) =>
      scope === 'mine' ? MINE : [],
    )
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 2,
      due_this_week: 1,
      ready_to_edit: 4,
      changes_requested: 0,
    })
  })

  it("asks for the editor's own jobs and the counters", async () => {
    await mountEditing(EditorJobsPage)
    expect(editingApi.jobs).toHaveBeenCalledWith('AGENCY', 'mine')
    expect(editingApi.counts).toHaveBeenCalledWith('AGENCY')
  })

  it('shows the four counters', async () => {
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(wrapper.find('[data-test="editor-count-assigned"]').text()).toContain('2')
    expect(wrapper.find('[data-test="editor-count-ready"]').text()).toContain('4')
    expect(wrapper.find('[data-test="editor-count-changes"]').text()).toContain('0')
    expect(wrapper.find('[data-test="editor-count-due"]').text()).toContain('1')
  })

  it('lists each job with creator and script, brand and wave, market, stage and due date', async () => {
    const { wrapper } = await mountEditing(EditorJobsPage)
    const row = wrapper.find('[data-test="editor-job-row-01JOB00000000000000000000A"]')
    expect(row.text()).toContain('Lucia Horváthová — Script 1')
    expect(row.text()).toContain('Bolt Food · Wave 7')
    expect(row.text()).toContain('SK')
    expect(row.text()).toContain('Editing')
    expect(row.text()).toMatch(/Oct 17|17 Oct/)
    expect(row.text()).toContain('Assigned to you')
    expect(
      wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000B2"]').text(),
    ).toContain('Claimed from the pool')
  })

  it('search narrows the list to what matches', async () => {
    const { wrapper } = await mountEditing(EditorJobsPage)
    await wrapper.find('[data-test="editor-jobs-search"] input').setValue('wolt')
    expect(wrapper.find('[data-test="editor-job-row-01JOB00000000000000000000A"]').exists()).toBe(
      false,
    )
    expect(wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000B2"]').exists()).toBe(
      true,
    )
    await wrapper.find('[data-test="editor-jobs-search"] input').setValue('nobody')
    expect(wrapper.find('[data-test="editor-jobs-nomatch"]').exists()).toBe(true)
  })

  it('says how jobs appear when there are none', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([])
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(wrapper.find('[data-test="editor-jobs-empty"]').text()).toBe(
      "No jobs yet. Jobs appear here when a creator's footage is approved.",
    )
  })

  it('shows an error with Try again, which loads again', async () => {
    let fail = true
    vi.mocked(editingApi.jobs).mockImplementation(async (_a, scope) => {
      if (scope !== 'mine') return []
      if (fail) {
        fail = false
        throw apiError('http.unknown_error', 500)
      }
      return MINE
    })
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(wrapper.find('[data-test="editor-jobs-error"]').exists()).toBe(true)
    await wrapper.find('[data-test="editor-jobs-error"] button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editor-job-row-01JOB00000000000000000000A"]').exists()).toBe(
      true,
    )
  })

  it('shows the loading skeleton while the list is on its way', async () => {
    vi.mocked(editingApi.jobs).mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(wrapper.find('[data-test="editor-jobs-loading"]').exists()).toBe(true)
  })
})
