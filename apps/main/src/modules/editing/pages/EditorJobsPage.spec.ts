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

  describe('walk C6: active jobs by default, "Show finished" adds the finished ones', () => {
    const APPROVED = jobRow({ id: '01JOB0000000000000000000C3', state: 'approved' })
    const REMOVED = jobRow({
      id: '01JOB0000000000000000000D4',
      state: 'editing',
      script_removed: true,
    })

    beforeEach(() => {
      vi.mocked(editingApi.jobs).mockResolvedValue([...MINE, APPROVED, REMOVED])
    })

    it('hides an approved job and a removed-script job; the active ones show (control); the count sits on the switch', async () => {
      const { wrapper } = await mountEditing(EditorJobsPage)
      expect(wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000C3"]').exists()).toBe(
        false,
      )
      expect(wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000D4"]').exists()).toBe(
        false,
      )
      expect(wrapper.find('[data-test="editor-job-row-01JOB00000000000000000000A"]').exists()).toBe(
        true,
      )
      expect(wrapper.find('[data-test="editor-jobs-show-finished"]').text()).toContain(
        'Show finished (2)',
      )
    })

    it('the switch shows the finished jobs too', async () => {
      const { wrapper } = await mountEditing(EditorJobsPage)
      await wrapper.find('[data-test="editor-jobs-show-finished"] input').setValue(true)
      expect(wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000C3"]').exists()).toBe(
        true,
      )
      expect(wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000D4"]').exists()).toBe(
        true,
      )
    })

    it('the "Assigned to me" tile and the list it heads count the same jobs', async () => {
      vi.mocked(editingApi.counts).mockResolvedValue({
        assigned_to_me: 2,
        due_this_week: 0,
        ready_to_edit: 0,
        changes_requested: 0,
      })
      const { wrapper } = await mountEditing(EditorJobsPage)
      const rows = wrapper.findAll('[data-test^="editor-job-row-"]')
      expect(wrapper.find('[data-test="editor-count-assigned"]').text()).toContain(
        String(rows.length),
      )
      expect(rows).toHaveLength(2)
    })

    it('only finished jobs: says so, and the switch still shows them', async () => {
      vi.mocked(editingApi.jobs).mockResolvedValue([APPROVED])
      const { wrapper } = await mountEditing(EditorJobsPage)
      expect(wrapper.find('[data-test="editor-jobs-none-active"]').exists()).toBe(true)
      await wrapper.find('[data-test="editor-jobs-show-finished"] input').setValue(true)
      expect(wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000C3"]').exists()).toBe(
        true,
      )
    })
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

  it('PL-7.2: a row shows its first ad thumbnail and "n of m ads uploaded"; no link gives the placeholder', async () => {
    vi.mocked(editingApi.jobs).mockImplementation(async (_a, scope) =>
      scope === 'mine'
        ? [
            jobRow({
              thumbnail_url: 'https://media.example.test/t.jpg',
              ads: {
                total: 3,
                empty: 2,
                uploaded: 1,
                in_review: 0,
                changes_requested: 0,
                approved: 0,
              },
            }),
            { ...MINE[1]!, thumbnail_url: null },
          ]
        : [],
    )
    const { wrapper } = await mountEditing(EditorJobsPage)
    const first = wrapper.find('[data-test="editor-job-row-01JOB00000000000000000000A"]')
    expect(first.find('[data-test="ad-thumb-image"] img').attributes('src')).toBe(
      'https://media.example.test/t.jpg',
    )
    expect(wrapper.find('[data-test="editor-job-ads-01JOB00000000000000000000A"]').text()).toBe(
      'Ads uploaded: 1 of 3', // walk C4: no noun after a number
    )
    const second = wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000B2"]')
    expect(second.find('[data-test="ad-thumb-placeholder"]').exists()).toBe(true)
    expect(second.find('img').exists()).toBe(false)
  })

  it('shows the loading skeleton while the list is on its way', async () => {
    vi.mocked(editingApi.jobs).mockReturnValue(new Promise(() => undefined))
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(wrapper.find('[data-test="editor-jobs-loading"]').exists()).toBe(true)
  })

  it('PL-7.3: a job with decisions shows its review line and round; a job without has none (control)', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow({
        state: 'changes_requested',
        round: 1,
        ads: { total: 2, empty: 0, uploaded: 0, in_review: 0, changes_requested: 1, approved: 1 },
      }),
      jobRow({ id: '01JOB0000000000000000000B2', state: 'editing' }),
    ])
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(wrapper.find('[data-test="editor-job-review-01JOB00000000000000000000A"]').text()).toBe(
      '1 approved · 1 sent back · Round 1',
    )
    expect(
      wrapper.find('[data-test="editor-job-review-01JOB0000000000000000000B2"]').exists(),
    ).toBe(false)
  })

  it('PL-7.3: a job sent back links to its revision round; another job to its job page (control); the counter to Revisions', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow({ state: 'changes_requested', round: 1 }),
      jobRow({ id: '01JOB0000000000000000000B2', state: 'editing' }),
    ])
    const { wrapper } = await mountEditing(EditorJobsPage)
    const sent = wrapper.find('[data-test="editor-job-row-01JOB00000000000000000000A"]')
    expect(sent.attributes('href')).toBe('/editor/jobs/01JOB00000000000000000000A/revisions')
    expect(sent.text()).toContain('Changes requested')
    expect(
      wrapper.find('[data-test="editor-job-row-01JOB0000000000000000000B2"]').attributes('href'),
    ).toBe('/editor/jobs/01JOB0000000000000000000B2')
    expect(wrapper.find('[data-test="editor-count-changes"]').html()).toContain('/editor/revisions')
  })
})
