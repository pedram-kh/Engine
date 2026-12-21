/**
 * PL-7.1 (R4) — the wave's Editing tab: the jobs (stage, editor, due), the editing settings, and one job's panel (Assign / Reassign,
 * due day, notes, questions). Admin and manager change things; staff answer questions and write notes. With `features.editing` off the page leaves for the
 * wave and makes no `editing/*` request.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    jobs: vi.fn(),
    job: vi.fn(),
    assign: vi.fn(),
    saveDue: vi.fn(),
    saveNotes: vi.fn(),
    spec: vi.fn(),
    saveSpec: vi.fn(),
    messages: vi.fn(),
  },
}))
vi.mock('@/modules/agency-users/api/members.api', () => ({ membersApi: { list: vi.fn() } }))
vi.mock('@/modules/waves/api/waves.api', () => ({ wavesApi: { show: vi.fn() } }))

import { editingApi } from '@/modules/editing/api/editing.api'
import { membersApi } from '@/modules/agency-users/api/members.api'
import { wavesApi } from '@/modules/waves/api/waves.api'
import { apiError, jobPage, jobRow, mountEditing } from '@/modules/editing/editingTestKit'
import WaveEditingPage from './WaveEditingPage.vue'

const PATH = '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A/editing'
const SPEC = {
  aspect_ratios: ['9:16' as const],
  min_seconds: 15,
  max_seconds: 25,
  subtitles: null,
  placement: null,
  end_card: null,
  edits_due_days_before_go_live: 10,
  revision: 2,
  choices: { aspect_ratios: ['9:16' as const, '4:5' as const, '1:1' as const, '16:9' as const] },
}
const MANAGE = {
  download: true,
  claim: false,
  release: false,
  assign: true,
  edit_notes: true,
  edit_due: true,
  message: true,
}
/** What the server gives staff (`EditingJobReader::show`): the team answers and writes notes (ruling 2026-12-08); no assign, no due. */
const STAFF = {
  download: true,
  claim: false,
  release: false,
  assign: false,
  edit_notes: true,
  edit_due: false,
  message: true,
}
/** A job whose `can` allows nothing (the panel's read-only drawing, driven by `can`, not by the role). */
const READ = {
  download: true,
  claim: false,
  release: false,
  assign: false,
  edit_notes: false,
  edit_due: false,
  message: false,
}

describe('WaveEditingPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow(),
      jobRow({
        id: 'POOLJOB',
        editor: null,
        in_pool: true,
        state: 'ready',
        creator: { name: 'Ana', market: null },
      }),
    ])
    vi.mocked(editingApi.spec).mockResolvedValue(SPEC)
    vi.mocked(editingApi.messages).mockResolvedValue([])
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ can: MANAGE }))
    vi.mocked(wavesApi.show).mockResolvedValue({
      data: { attributes: { name: 'Wave 7' } },
    } as never)
    vi.mocked(membersApi.list).mockResolvedValue({
      data: [
        {
          id: 'ED1',
          type: 'agency_memberships',
          attributes: { name: 'Marco Silva', status: 'active' },
        },
        {
          id: 'ED2',
          type: 'agency_memberships',
          attributes: { name: 'Nina Pending', status: 'pending' },
        },
        {
          id: 'ED3',
          type: 'agency_memberships',
          attributes: { name: 'Zoe Cut', status: 'active' },
        },
      ],
    } as never)
  })

  it('PL-7.2: each job\'s ads (uploaded of total, thumbnail), "In review" after submit, and the deliverables link', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow({
        state: 'in_review',
        thumbnail_url: 'https://media.example.test/t.jpg',
        ads: { total: 3, empty: 0, uploaded: 0, in_review: 3, changes_requested: 0, approved: 0 },
      }),
      jobRow({ id: 'NOADS', thumbnail_url: null }),
    ])
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_staff', path: PATH })
    const ads = wrapper.find('[data-test="wave-editing-job-ads-01JOB00000000000000000000A"]')
    expect(ads.text()).toBe('Ads uploaded: 3 of 3') // walk C4
    expect(ads.find('[data-test="ad-thumb-image"]').exists()).toBe(true)
    expect(
      wrapper.find('[data-test="wave-editing-job-01JOB00000000000000000000A"]').text(),
    ).toContain('In review')
    const none = wrapper.find('[data-test="wave-editing-job-ads-NOADS"]')
    expect(none.text()).toBe('—')
    expect(none.find('[data-test="ad-thumb-placeholder"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="wave-editing-deliverables"]').attributes('href')).toBe(
      '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A/deliverables',
    )
  })

  it('PL-7.3: "Review ads" on a job sent for review (every role); none on a job in editing', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow({ state: 'in_review' }),
      jobRow({ id: 'EDITING', state: 'editing' }),
      jobRow({ id: 'CHANGES', state: 'changes_requested' }),
      jobRow({ id: 'DONE', state: 'approved' }),
    ])
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_staff', path: PATH })
    const link = wrapper.find('[data-test="wave-editing-review-01JOB00000000000000000000A"]')
    expect(link.text()).toBe('Review ads')
    expect(link.attributes('href')).toBe(
      '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A/editing/jobs/01JOB00000000000000000000A/review',
    )
    expect(wrapper.find('[data-test="wave-editing-review-CHANGES"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="wave-editing-review-DONE"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="wave-editing-review-EDITING"]').exists()).toBe(false)
  })

  it('PL-7.3: a job with decisions shows its review line and round; a job without has none (control)', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([
      jobRow({
        state: 'changes_requested',
        round: 1,
        ads: { total: 3, empty: 0, uploaded: 0, in_review: 1, changes_requested: 1, approved: 1 },
      }),
      jobRow({ id: 'EDITING', state: 'editing' }),
    ])
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_staff', path: PATH })
    expect(
      wrapper.find('[data-test="wave-editing-job-review-01JOB00000000000000000000A"]').text(),
    ).toBe('1 approved · 1 sent back · Round 1')
    expect(wrapper.find('[data-test="wave-editing-job-review-EDITING"]').exists()).toBe(false)
  })

  it('lists the wave jobs with stage, editor (or the pool) and due day', async () => {
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_manager', path: PATH })
    expect(editingApi.jobs).toHaveBeenCalledWith('AGENCY', 'all', '01WAVE0000000000000000000A')
    expect(
      wrapper.find('[data-test="wave-editing-job-editor-01JOB00000000000000000000A"]').text(),
    ).toBe('Marco Silva')
    expect(wrapper.find('[data-test="wave-editing-job-editor-POOLJOB"]').text()).toBe(
      'In the open pool',
    )
    expect(wrapper.find('[data-test="wave-editing-spec"]').exists()).toBe(true)
  })

  it('the jobs table scrolls inside its card, so a phone page is not pushed sideways (Part B, 390)', async () => {
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_manager', path: PATH })
    expect(
      wrapper
        .find('[data-test="wave-editing-jobs-scroll"] [data-test="wave-editing-jobs-table"]')
        .exists(),
    ).toBe(true)
  })

  it('asks for the active editors only, for admin and manager', async () => {
    await mountEditing(WaveEditingPage, { role: 'agency_admin', path: PATH })
    expect(membersApi.list).toHaveBeenCalledWith(
      'AGENCY',
      expect.objectContaining({ role: 'agency_editor' }),
    )
  })

  it('staff read: no editor list is asked for, and the button says View', async () => {
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_staff', path: PATH })
    expect(membersApi.list).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="wave-editing-open-POOLJOB"]').text()).toBe('View')
    expect(wrapper.find('[data-test="wave-editing-spec-save"]').exists()).toBe(false)
  })

  it('manager sees Save on the settings (control for staff)', async () => {
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_manager', path: PATH })
    expect(wrapper.find('[data-test="wave-editing-spec-save"]').exists()).toBe(true)
  })

  it('settings read in rows: the numbers compact together, each text a multi-line field with a counter of 300 (walk fix A6)', async () => {
    vi.mocked(editingApi.spec).mockResolvedValue({ ...SPEC, placement: 'Meta Reels' })
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_manager', path: PATH })
    const numbers = wrapper.find('[data-test="wave-editing-numbers"]')
    for (const test of ['wave-editing-min', 'wave-editing-max', 'wave-editing-due-days']) {
      const field = numbers.find(`[data-test="${test}"]`)
      expect(field.find('input[type="number"]').exists()).toBe(true)
      expect(field.find('textarea').exists()).toBe(false)
    }
    // Staging walk: its label is a sentence, so it stands above the field and is not cut off in it.
    const label = numbers.get('label[for="wave-editing-due-days"]')
    expect(label.text()).toContain('Edits due (days before')
    expect(numbers.find('[data-test="wave-editing-due-days"] .v-field-label').exists()).toBe(false)
    expect(numbers.find('input#wave-editing-due-days').exists()).toBe(true)
    for (const test of [
      'wave-editing-subtitles',
      'wave-editing-placement',
      'wave-editing-end-card',
    ]) {
      const field = wrapper.find(`[data-test="${test}"]`)
      expect(numbers.find(`[data-test="${test}"]`).exists()).toBe(false)
      expect(field.find('textarea').attributes('maxlength')).toBe('300')
      expect(field.find('input').exists()).toBe(false)
    }
    expect(wrapper.find('[data-test="wave-editing-subtitles"] .v-counter').text()).toBe('0 / 300')
    expect(wrapper.find('[data-test="wave-editing-placement"] .v-counter').text()).toBe('10 / 300')
  })

  it('flag off: leaves for the wave and makes no editing request', async () => {
    const { router, wrapper } = await mountEditing(WaveEditingPage, {
      role: 'agency_admin',
      path: PATH,
      features: { editing: false },
    })
    await flushPromises()
    // The replace resolves after the first flush (memory history).
    await new Promise((r) => setTimeout(r, 0))
    expect(editingApi.jobs).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('waves.detail')
    expect(editingApi.spec).not.toHaveBeenCalled()
    expect(membersApi.list).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="wave-editing-page"]').exists()).toBe(false)
  })

  it('settings save sends the fixed fields with the revision it read', async () => {
    vi.mocked(editingApi.saveSpec).mockResolvedValue({ ...SPEC, revision: 3 })
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_manager', path: PATH })
    await wrapper.find('[data-test="wave-editing-subtitles"] textarea').setValue('Burned-in')
    await wrapper.find('form.spec').trigger('submit')
    await flushPromises()
    expect(editingApi.saveSpec).toHaveBeenCalledWith(
      'AGENCY',
      '01WAVE0000000000000000000A',
      expect.objectContaining({
        aspect_ratios: ['9:16'],
        subtitles: 'Burned-in',
        min_seconds: 15,
        revision: 2,
      }),
    )
    expect(wrapper.find('[data-test="wave-editing-spec-saved"]').exists()).toBe(true)
  })

  it('a stale settings save is refused in plain words', async () => {
    vi.mocked(editingApi.saveSpec).mockRejectedValue(apiError('editing.stale'))
    const { wrapper } = await mountEditing(WaveEditingPage, { role: 'agency_manager', path: PATH })
    await wrapper.find('form.spec').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-test="wave-editing-spec-error"]').text()).toBe(
      'This job changed since you opened it. Reload and try again.',
    )
  })
})

describe('EditingJobPanel (from the Editing tab)', () => {
  beforeEach(() => {
    // The panel is a dialog drawn into document.body: start each test from an empty page.
    document.body.innerHTML = ''
    vi.clearAllMocks()
    vi.mocked(editingApi.jobs).mockResolvedValue([jobRow()])
    vi.mocked(editingApi.spec).mockResolvedValue(SPEC)
    vi.mocked(editingApi.messages).mockResolvedValue([])
    vi.mocked(wavesApi.show).mockResolvedValue({
      data: { attributes: { name: 'Wave 7' } },
    } as never)
    vi.mocked(membersApi.list).mockResolvedValue({
      data: [
        {
          id: 'ED',
          type: 'agency_memberships',
          attributes: { name: 'Marco Silva', status: 'active' },
        },
        {
          id: 'ED3',
          type: 'agency_memberships',
          attributes: { name: 'Zoe Cut', status: 'active' },
        },
      ],
    } as never)
  })

  async function openPanel(role: 'agency_manager' | 'agency_staff', can: typeof MANAGE) {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ can }))
    const mounted = await mountEditing(WaveEditingPage, { role, path: PATH })
    await mounted.wrapper
      .find('[data-test="wave-editing-open-01JOB00000000000000000000A"]')
      .trigger('click')
    await flushPromises()
    return mounted
  }

  const q = (s: string): Element | null => document.querySelector(s)

  it('manager reassigns with the revision it read; the row then shows the new editor', async () => {
    vi.mocked(editingApi.assign).mockResolvedValue(
      jobPage({ editor: { id: 'ED3', name: 'Zoe Cut' }, revision: 4 }),
    )
    const { wrapper } = await openPanel('agency_manager', MANAGE)
    expect(q('[data-test="editing-job-panel-assign"]')).not.toBeNull()
    const panel = wrapper.findComponent({ name: 'EditingJobPanel' })
    ;(panel.vm as unknown as { editorChoice: string }).editorChoice = 'ED3'
    await flushPromises()
    ;(q('[data-test="editing-job-panel-assign-btn"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(editingApi.assign).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A', 'ED3', 3)
    expect(
      wrapper.find('[data-test="wave-editing-job-editor-01JOB00000000000000000000A"]').text(),
    ).toBe('Zoe Cut')
  })

  /**
   * The job's questions (walk fix B1: the strategy Notes panel, always open in the job panel, shared with the editor). Checks the
   * panel is there with its chip, and waits for its thread.
   */
  async function openQuestions(): Promise<void> {
    await flushPromises()
    const panel = q('[data-test="editing-job-panel"] [data-test="questions-panel"]')
    expect(panel).not.toBeNull()
    expect(panel?.querySelector('[data-test="notes-chip"]')?.textContent?.trim()).toBe(
      'Shared with the editor',
    )
  }

  it('staff (ruling 2026-12-08): no Assign and no due field, but the notes field and the question form', async () => {
    await openPanel('agency_staff', STAFF)
    expect(q('[data-test="editing-job-panel-assign"]')).toBeNull()
    expect(q('[data-test="editing-job-panel-due"]')).toBeNull()
    expect(q('[data-test="editing-job-panel-notes"]')).not.toBeNull()
    await openQuestions()
    expect(q('[data-test="editing-job-panel"] [data-test="editing-thread-input"]')).not.toBeNull()
  })

  it('a job whose `can` allows nothing: no Assign, no due field, no notes field, no question form', async () => {
    await openPanel('agency_staff', READ)
    expect(q('[data-test="editing-job-panel"]')).not.toBeNull()
    expect(q('[data-test="editing-job-panel-assign"]')).toBeNull()
    expect(q('[data-test="editing-job-panel-due"]')).toBeNull()
    expect(q('[data-test="editing-job-panel-notes"]')).toBeNull()
    await openQuestions()
    // The questions panel is open (its body is drawn) and has no composer.
    expect(
      q('[data-test="editing-job-panel"] [data-test="editing-questions-thread"]'),
    ).not.toBeNull()
    expect(q('[data-test="editing-job-panel"] [data-test="editing-thread-input"]')).toBeNull()
    expect(q('[data-test="editing-job-panel-editor-name"]')?.textContent).toContain('Marco Silva')
  })

  it('a manager gets the question form in the same panel (positive control for the read-only job)', async () => {
    await openPanel('agency_manager', MANAGE)
    await openQuestions()
    expect(q('[data-test="editing-job-panel"] [data-test="editing-thread-input"]')).not.toBeNull()
  })

  it('manager saves notes with the revision it read', async () => {
    vi.mocked(editingApi.saveNotes).mockResolvedValue(jobPage({ notes: 'Fast cuts', revision: 4 }))
    await openPanel('agency_manager', MANAGE)
    ;(q('[data-test="editing-job-panel-notes-save"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(editingApi.saveNotes).toHaveBeenCalledWith(
      'AGENCY',
      '01JOB00000000000000000000A',
      'Keep it fast.',
      3,
    )
  })

  it('a stale save says so in plain words and reads the job again', async () => {
    vi.mocked(editingApi.saveDue).mockRejectedValue(apiError('editing.stale'))
    await openPanel('agency_manager', MANAGE)
    const before = vi.mocked(editingApi.job).mock.calls.length
    ;(q('[data-test="editing-job-panel-due-save"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(q('[data-test="editing-job-panel-error"]')?.textContent).toContain(
      'This job changed since you opened it.',
    )
    expect(vi.mocked(editingApi.job).mock.calls.length).toBe(before + 1)
  })
})
