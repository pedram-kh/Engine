/**
 * PL-7.1 — the job page (frame 02): spec, notes, the script in the local language and English with the approved clips and "what I
 * actually said", downloads (one link each, made at that moment; "Download everything" one after another), the script-changed banner,
 * on hold, Start (a pool job: the claim) and Give back, the pool preview without downloads, and the not-found state.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    job: vi.fn(),
    claim: vi.fn(),
    unassign: vi.fn(),
    footageLinks: vi.fn(),
    kitLink: vi.fn(),
    counts: vi.fn(),
    messages: vi.fn(),
    postMessage: vi.fn(),
  },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { apiError, jobPage, mountEditing } from '@/modules/editing/editingTestKit'
import EditorJobPage from './EditorJobPage.vue'

const PATH = '/editor/jobs/01JOB00000000000000000000A'

describe('EditorJobPage', () => {
  let clicked: string[] = []

  beforeEach(() => {
    vi.clearAllMocks()
    vi.useRealTimers()
    clicked = []
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
      this: HTMLAnchorElement,
    ) {
      clicked.push(this.href)
    })
    vi.mocked(editingApi.job).mockResolvedValue(jobPage())
    vi.mocked(editingApi.messages).mockResolvedValue([])
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 1,
      due_this_week: 0,
      ready_to_edit: 0,
      changes_requested: 0,
    })
    vi.mocked(editingApi.footageLinks).mockImplementation(async (_a, _j, ids) =>
      ids.map((id) => ({ id, url: `https://files.test/${id}`, expires_in: 300 })),
    )
    vi.mocked(editingApi.kitLink).mockImplementation(async (_a, id) => ({
      id,
      url: `https://files.test/kit/${id}`,
      expires_in: 300,
    }))
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('my own job shows its questions in the strategy Notes panel, shared with the agency, and reads them (walk fix B1)', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    const box = wrapper.find('[data-test="editor-job-questions"] [data-test="questions-panel"]')
    expect(box.exists()).toBe(true)
    expect(box.classes()).toContain('notes-panel')
    expect(box.find('.notes-panel__title').text()).toContain('Questions')
    expect(box.find('[data-test="notes-chip"]').text()).toBe('Shared with the agency')
    expect(box.find('[data-test="editing-thread-input"]').exists()).toBe(true)
    expect(editingApi.messages).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A')
  })

  it('PL-8X R.X.1: while a round is open the first line says so and opens it; otherwise there is no such line', async () => {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'changes_requested', round: 2 }))
    const sent = await mountEditing(EditorJobPage, { path: PATH })
    const line = sent.wrapper.find('[data-test="editor-job-round-open"]')
    expect(line.text()).toBe('Changes requested: open round 2')
    expect(line.find('a').attributes('href')).toBe(`${PATH}/revisions`)
    sent.wrapper.unmount()
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'in_review', round: 2 }))
    const back = await mountEditing(EditorJobPage, { path: PATH })
    expect(back.wrapper.find('[data-test="editor-job-title"]').exists()).toBe(true)
    expect(back.wrapper.find('[data-test="editor-job-round-open"]').exists()).toBe(false)
  })

  it(`shows the title, the spec and the strategist's notes`, async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(editingApi.job).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A')
    expect(wrapper.find('[data-test="editor-job-title"]').text()).toBe(
      'Lucia Horváthová — Script 1',
    )
    const spec = wrapper.find('[data-test="editor-job-spec"]').text()
    expect(spec).toContain('9:16')
    expect(spec).toContain('15–25 s each')
    expect(spec).toContain('Burned-in, Slovak')
    expect(spec).toContain('Meta Reels')
    expect(spec).toContain('Logo, 2 s')
    expect(wrapper.find('[data-test="editor-job-notes"]').text()).toContain('Keep it fast.')
  })

  it(`shows the script in the local language with the English beneath, and the creator's own words`, async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    const hook = wrapper.find('[data-test="editor-block-hook-A"]')
    expect(hook.text()).toContain('Stretnutie o dvanástej')
    expect(hook.text()).toContain('EN · Meeting at twelve')
    expect(hook.text()).toContain('Ad 1')
    expect(wrapper.find('[data-test="editor-block-said-A"]').text()).toContain('osem ľudí')
    expect(wrapper.find('[data-test="editor-block-line-2"]').text()).toContain('All ads')
  })

  it('C11: my own job has no closed tile (control)', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.find('[data-test="editing-clip-play-CLIP1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test^="editing-clip-hidden-"]').exists()).toBe(false)
  })

  it('puts each approved clip beside its block', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(
      wrapper.find('[data-test="editor-block-hook-A"] [data-test="editing-clip-CLIP1"]').exists(),
    ).toBe(true)
    expect(
      wrapper.find('[data-test="editor-block-line-2"] [data-test="editing-clip-CLIP2"]').exists(),
    ).toBe(true)
  })

  it('one download asks for its own link at that moment and follows it once', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(editingApi.footageLinks).not.toHaveBeenCalled()
    await wrapper.find('[data-test="editing-clip-download-CLIP1"]').trigger('click')
    await flushPromises()
    expect(editingApi.footageLinks).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A', [
      'CLIP1',
    ])
    expect(clicked).toEqual(['https://files.test/CLIP1'])
  })

  it('"Download everything" fetches one link per file, one after another: clips, extras, then the kit', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    await wrapper.find('[data-test="editor-job-download-all"]').trigger('click')
    await vi.runAllTimersAsync()
    await flushPromises()
    expect(vi.mocked(editingApi.footageLinks).mock.calls.map((c) => c[2])).toEqual([
      ['CLIP1'],
      ['CLIP2'],
      ['EXTRA1'],
    ])
    expect(editingApi.kitLink).toHaveBeenCalledWith('AGENCY', 'KIT1')
    expect(clicked).toEqual([
      'https://files.test/CLIP1',
      'https://files.test/CLIP2',
      'https://files.test/EXTRA1',
      'https://files.test/kit/KIT1',
    ])
  })

  it('one "Download everything", top right, with the queue hint under it; none in the files card (walk fix A5)', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.findAll('[data-test="editor-job-download-all"]')).toHaveLength(1)
    expect(wrapper.find('.job__head [data-test="editor-job-download-all"]').exists()).toBe(true)
    // PL-8 walk R.6.1: the hint is the button's own (hover, focus, tap), no longer a loose line; a screen reader still gets it.
    const all = wrapper.find('.job__head [data-test="editor-job-download-all"]')
    const hint = wrapper.find(`#${all.attributes('aria-describedby')}`)
    expect(hint.classes()).toContain('d-sr-only')
    expect(hint.text()).toBe(
      'Files download one after another. Your browser may ask once to allow several downloads.',
    )
    expect(wrapper.find('.job__head [data-test="editor-job-download-hint"]').exists()).toBe(false)
    await all.trigger('focusin')
    await all.trigger('mouseenter')
    await vi.waitFor(() =>
      expect(
        document.querySelector('[data-test="editor-job-download-hint"]')?.textContent,
      ).toContain('Files download one after another'),
    )
    const files = wrapper.find('[data-test="editor-job-files"]')
    // Positive control: the files card is drawn, with its own per-file downloads.
    expect(files.find('[data-test="editor-kit-download-KIT1"]').exists()).toBe(true)
    expect(files.text()).not.toContain('Download everything')
    expect(files.text()).not.toContain('Files download one after another')
  })

  it('a hook with one file has only that file’s Download, no "Download clips" (walk fix A5)', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    const hook = wrapper.find('[data-test="editor-block-hook-A"]')
    expect(hook.find('[data-test="editing-clip-download-CLIP1"]').exists()).toBe(true)
    expect(hook.find('[data-test="editor-block-download-A"]').exists()).toBe(false)
  })

  it('a hook with two files has "Download clips: 2", which fetches both in turn (walk fix A5)', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    const base = jobPage()
    vi.mocked(editingApi.job).mockResolvedValue(
      jobPage({
        footage: base.footage.map((f) =>
          f.code === 'A'
            ? {
                ...f,
                files: [...f.files, { id: 'CLIP3', lane: 'video', container: 'mp4', bytes: 10 }],
              }
            : f,
        ),
      }),
    )
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    const button = wrapper.find('[data-test="editor-block-download-A"]')
    expect(button.text()).toBe('Download clips: 2')
    await button.trigger('click')
    await vi.runAllTimersAsync()
    await flushPromises()
    expect(vi.mocked(editingApi.footageLinks).mock.calls.map((c) => c[2])).toEqual([
      ['CLIP1'],
      ['CLIP3'],
    ])
  })

  it('shows the banner when the script changed under the editor', async () => {
    vi.mocked(editingApi.job).mockResolvedValue(
      jobPage({ script_changed_at: '2026-10-20T10:00:00Z' }),
    )
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-job-script-changed"]').text()).toContain(
      'The script changed on',
    )
  })

  it('has no script-changed banner when the script did not change (control)', async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-job-script-changed"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editor-job-on-hold"]').exists()).toBe(false)
  })

  it('shows the on-hold state', async () => {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'on_hold' }))
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-job-on-hold"]').text()).toContain('On hold')
  })

  it('a pool job is a preview: Start editing, no downloads, no thread', async () => {
    vi.mocked(editingApi.job).mockResolvedValue(
      jobPage({
        editor: null,
        state: 'ready',
        in_pool: true,
        kit: [],
        can: {
          download: false,
          claim: true,
          release: false,
          release_to_pool: false,
          assign: false,
          edit_notes: false,
          edit_due: false,
          message: false,
        },
      }),
    )
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    // Staging walk C11: one word for claiming, and the closed tiles say what opens them.
    expect(wrapper.get('[data-test="editor-job-start"]').text()).toBe('Claim job')
    expect(wrapper.get('[data-test="editing-clip-hidden-CLIP1"]').text()).toBe(
      'Claim the job to see the clips',
    )
    expect(wrapper.find('[data-test="editor-job-preview"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="editor-job-download-all"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editing-clip-download-CLIP1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editing-clip-play-CLIP1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editing-questions"]').exists()).toBe(false)
    expect(editingApi.messages).not.toHaveBeenCalled()
  })

  it(`Start editing claims the job and shows it as the editor's`, async () => {
    vi.mocked(editingApi.job).mockResolvedValue(
      jobPage({
        editor: null,
        state: 'ready',
        in_pool: true,
        can: {
          download: false,
          claim: true,
          release: false,
          release_to_pool: false,
          assign: false,
          edit_notes: false,
          edit_due: false,
          message: false,
        },
      }),
    )
    vi.mocked(editingApi.claim).mockResolvedValue(jobPage())
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    await wrapper.find('[data-test="editor-job-start"]').trigger('click')
    await flushPromises()
    expect(editingApi.claim).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A')
    expect(wrapper.find('[data-test="editor-job-start"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editor-job-download-all"]').exists()).toBe(true)
  })

  it('Start editing when someone else was faster says so in plain words', async () => {
    vi.mocked(editingApi.job).mockResolvedValue(
      jobPage({
        editor: null,
        state: 'ready',
        in_pool: true,
        can: {
          download: false,
          claim: true,
          release: false,
          release_to_pool: false,
          assign: false,
          edit_notes: false,
          edit_due: false,
          message: false,
        },
      }),
    )
    vi.mocked(editingApi.claim).mockRejectedValue(apiError('editing.already_taken'))
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    await wrapper.find('[data-test="editor-job-start"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editor-job-action-error"]').text()).toBe(
      'Another editor took this job a moment ago.',
    )
  })

  it('Give back returns the job with the revision it was read at and goes to My jobs', async () => {
    vi.mocked(editingApi.unassign).mockResolvedValue(jobPage())
    const { wrapper, router } = await mountEditing(EditorJobPage, { path: PATH })
    await wrapper.find('[data-test="editor-job-release"]').trigger('click')
    await flushPromises()
    expect(editingApi.unassign).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A', 3)
    expect(router.currentRoute.value.name).toBe('editor.jobs')
  })

  it(`a job that is not there (or not the editor's) is a plain "not available"`, async () => {
    vi.mocked(editingApi.job).mockRejectedValue(apiError('not_found', 404))
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-job-missing"]').exists()).toBe(true)
  })

  describe('PL-7.2: the Upload step', () => {
    const ADS = { total: 3, empty: 3, uploaded: 0, in_review: 0, changes_requested: 0, approved: 0 }

    it('the job\'s editor: "Upload final ads" and the Upload step lead to the upload page', async () => {
      vi.mocked(editingApi.job).mockResolvedValue(jobPage({ ads: ADS }))
      const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
      expect(wrapper.find('[data-test="editor-job-upload"]').attributes('href')).toBe(
        `${PATH}/upload`,
      )
      expect(wrapper.find('[data-test="editor-job-step-upload"]').attributes('href')).toBe(
        `${PATH}/upload`,
      )
      expect(wrapper.text()).toContain('Ads uploaded: 0 of 3') // walk C4
      expect(wrapper.find('[data-test="editor-job-release"]').exists()).toBe(true)
      expect(wrapper.find('[data-test="editor-job-release-gone"]').exists()).toBe(false)
    })

    it('a pool preview: no upload button and no link on the step', async () => {
      vi.mocked(editingApi.job).mockResolvedValue(
        jobPage({
          editor: null,
          in_pool: true,
          state: 'ready',
          can: { ...jobPage().can, claim: true, release: false },
        }),
      )
      const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
      expect(wrapper.find('[data-test="editor-job-upload"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="editor-job-step-upload"]').exists()).toBe(false)
    })

    it('a final ad exists: Give back gives way to the reason', async () => {
      vi.mocked(editingApi.job).mockResolvedValue(
        jobPage({
          ads: { ...ADS, empty: 2, uploaded: 1 },
          can: { ...jobPage().can, release: false },
        }),
      )
      const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
      expect(wrapper.find('[data-test="editor-job-release"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="editor-job-release-gone"]').text()).toContain(
        'can no longer be given back',
      )
      expect(wrapper.find('.job__step--current').text()).toContain('Upload')
    })

    it('in review: the Review step is the current one', async () => {
      vi.mocked(editingApi.job).mockResolvedValue(
        jobPage({
          state: 'in_review',
          ads: { ...ADS, empty: 0, in_review: 3 },
          can: { ...jobPage().can, release: false },
        }),
      )
      const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
      expect(wrapper.find('.job__step--current').text()).toContain('Review')
    })
  })

  it(`a clip the browser cannot decode gets the footage rule's sentence`, async () => {
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    await wrapper.find('[data-test="editing-clip-play-CLIP1"]').trigger('click')
    await flushPromises()
    const video = wrapper.find('[data-test="editing-clip-video-CLIP1"]')
    expect(video.exists()).toBe(true)
    await video.trigger('error')
    expect(wrapper.find('[data-test="editing-clip-cannot-CLIP1"]').text()).toBe(
      "This browser can't play this clip. Download it to watch.",
    )
  })

  it('PL-7.3: a job sent back links to its revision round; a job in editing has no such link (control)', async () => {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'changes_requested' }))
    const { wrapper } = await mountEditing(EditorJobPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-job-revisions"]').attributes('href')).toBe(
      `/editor/jobs/${jobPage().id}/revisions`,
    )
    wrapper.unmount()
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'editing' }))
    const again = await mountEditing(EditorJobPage, { path: PATH })
    expect(again.wrapper.find('[data-test="editor-job-revisions"]').exists()).toBe(false)
    expect(again.wrapper.find('[data-test="editor-job-upload"]').exists()).toBe(true)
  })
})
