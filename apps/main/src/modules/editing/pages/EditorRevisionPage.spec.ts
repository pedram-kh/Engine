/**
 * PL-7.3 Stage 2 — the editor's revision round of one job (frame 06): the ads sent back and the approved ones (locked, no upload),
 * the reviewer's note, the comments on the player with the editor's own done tick, a reply as the editor's own comment, the upload of
 * the next version, the version switch once a new version is there, and Resubmit with its reason until every ad sent back is fixed.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    revisions: vi.fn(),
    ads: vi.fn(),
    job: vi.fn(),
    play: vi.fn(),
    download: vi.fn(),
    tick: vi.fn(),
    addComment: vi.fn(),
    addReply: vi.fn(),
    editReply: vi.fn(),
    editComment: vi.fn(),
    removeComment: vi.fn(),
    resubmit: vi.fn(),
  },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import {
  adRow,
  adVersion,
  adsPage,
  apiError,
  jobPage,
  mountEditing,
  reviewComment,
  reviewReply,
  revisionAd,
  revisions,
} from '@/modules/editing/editingTestKit'
import EditorRevisionPage from './EditorRevisionPage.vue'

const JOB = '01JOB00000000000000000000A'
const PATH = `/editor/jobs/${JOB}/revisions`

function roundAds() {
  return adsPage({
    job: { id: JOB, state: 'changes_requested', revision: 3, script_changed_at: null },
    ads: [
      adRow({
        id: 'AD1',
        position: 1,
        code: 'A',
        state: 'changes_requested',
        versions: [adVersion()],
      }),
      adRow({
        id: 'AD2',
        position: 2,
        code: 'B',
        state: 'approved',
        versions: [adVersion({ id: 'V2B', file_name: 'B.mp4' })],
      }),
    ],
  })
}

/** Ad 1 has V2 now: the round's "fixed" ad. */
function fixedRound() {
  return revisions({
    fixed: { fixed: 1, of: 1 },
    can: { upload: true, resubmit: true },
    ads: [
      revisionAd({
        fixed: true,
        current_version: { id: 'V2', number: 2 },
        comments: [
          reviewComment({
            id: 'C1',
            can: { edit: false, remove: false, tick: true, reply: false },
          }),
        ],
      }),
    ],
  })
}

describe('EditorRevisionPage', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
    HTMLMediaElement.prototype.pause = vi.fn()
    vi.mocked(editingApi.revisions).mockResolvedValue(revisions())
    vi.mocked(editingApi.ads).mockResolvedValue(roundAds())
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'changes_requested' }))
    vi.mocked(editingApi.play).mockResolvedValue({
      url: 'https://media.example.test/v1.mp4',
      expires_in: 900,
    })
  })

  it('the round: the ads with their states, the ad sent back shown with the note, its comments and its player', async () => {
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(editingApi.revisions).toHaveBeenCalledWith('AGENCY', JOB)
    expect(wrapper.find('[data-test="editor-revision-title"]').text()).toContain('Revision round 1')
    const ad1 = wrapper.find('[data-test="editor-revision-ad-AD1"]')
    expect(ad1.text()).toContain('Changes requested')
    expect(ad1.attributes('aria-current')).toBe('true')
    expect(wrapper.find('[data-test="editor-revision-ad-AD2"]').text()).toContain('Approved')
    expect(wrapper.find('[data-test="editor-revision-note"]').text()).toContain(
      'Note from Jess Brown',
    )
    expect(wrapper.find('[data-test="editor-revision-note"]').text()).toContain(
      'Faster start, please.',
    )
    expect(wrapper.find('[data-test="review-comment-C1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-comment-C2"]').exists()).toBe(true)
    expect(editingApi.play).toHaveBeenCalledWith('AGENCY', 'V1')
  })

  it('the editor ticks a comment done: the tick is sent and the comment shows done', async () => {
    vi.mocked(editingApi.tick).mockResolvedValue(
      reviewComment({
        id: 'C1',
        done: true,
        can: { edit: false, remove: false, tick: true, reply: false },
      }),
    )
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="review-comment-C1"]').attributes('data-done')).toBe('no')
    await wrapper.find('[data-test="review-tick-C1"] input').setValue(true)
    await flushPromises()
    expect(editingApi.tick).toHaveBeenCalledWith('AGENCY', 'C1', true)
    expect(wrapper.find('[data-test="review-comment-C1"]').attributes('data-done')).toBe('yes')
  })

  it('walk fix: clicking a comment anywhere (its text, its author) jumps there; the tick does not (control)', async () => {
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    await wrapper.find('[data-test="review-comment-body-C2"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-comment-C2"]').classes()).toContain(
      'comment-list__item--active',
    )
    expect(wrapper.find('[data-test="review-time"]').text()).toContain('0:09.1')
    await wrapper.find('[data-test="review-comment-author-C1"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-comment-C1"]').classes()).toContain(
      'comment-list__item--active',
    )
    vi.mocked(editingApi.tick).mockResolvedValue(
      reviewComment({ id: 'C2', at_ms: 9_100, done: false }),
    )
    await wrapper.find('[data-test="review-tick-C2"] input').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-comment-C1"]').classes()).toContain(
      'comment-list__item--active',
    )
    expect(wrapper.find('[data-test="review-comment-C2"]').classes()).not.toContain(
      'comment-list__item--active',
    )
  })

  it('C1: the editor replies under a comment (a real reply, not a comment of their own); no composer for a comment', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(
      revisions({
        ads: [
          revisionAd({
            comments: [
              reviewComment({
                id: 'C1',
                can: { edit: false, remove: false, tick: true, reply: true },
              }),
            ],
          }),
        ],
      }),
    )
    vi.mocked(editingApi.addReply).mockResolvedValue({
      ...reviewReply({ id: 'R9', body: 'Done, shortened the intro.', mine: true }),
      created: true,
    })
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(false)
    await wrapper.find('[data-test="review-reply-open-C1"]').trigger('click')
    await wrapper
      .find('[data-test="review-reply-input-C1"] textarea')
      .setValue('Done, shortened the intro.')
    await wrapper.find('[data-test="review-reply-send-C1"]').trigger('click')
    await flushPromises()
    expect(editingApi.addReply).toHaveBeenCalledWith(
      'AGENCY',
      'C1',
      expect.objectContaining({ body: 'Done, shortened the intro.' }),
    )
    expect(editingApi.addComment).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="review-reply-R9"]').text()).toContain(
      'Done, shortened the intro.',
    )
    // the counts are of comments: still one
    expect(wrapper.find('[data-test="review-filter-all"]').text()).toContain('1')
  })

  it('C1: no Reply where the server closed replies (control of the test above)', async () => {
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="review-reply-open-C1"]').exists()).toBe(false)
  })

  it('C1: past three replies the earlier ones fold; they open on request', async () => {
    const replies = ['R1', 'R2', 'R3', 'R4', 'R5'].map((id) =>
      reviewReply({ id, body: `Reply ${id}` }),
    )
    vi.mocked(editingApi.revisions).mockResolvedValue(
      revisions({ ads: [revisionAd({ comments: [reviewComment({ id: 'C1', replies })] })] }),
    )
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="review-reply-R1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-reply-R2"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-reply-R3"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-replies-more-C1"]').text()).toContain('(2)')
    await wrapper.find('[data-test="review-replies-more-C1"]').trigger('click')
    expect(wrapper.find('[data-test="review-reply-R1"]').exists()).toBe(true)
  })

  it('Resubmit is disabled with the reason until every ad sent back has a new version', async () => {
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    const btn = wrapper.find('[data-test="editor-revision-resubmit"]')
    expect(btn.text()).toContain('Resubmit · 0/1 fixed')
    expect(btn.attributes('disabled')).toBeDefined()
    expect(wrapper.find('[data-test="editor-revision-resubmit-why"]').text()).toBe(
      'Upload a new version of every ad sent back first (0 of 1 done).',
    )
  })

  it('every ad sent back fixed: Resubmit is enabled, sends, and says so (control of the reason above)', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(fixedRound())
    vi.mocked(editingApi.resubmit).mockResolvedValue(
      revisions({
        job: { ...fixedRound().job, state: 'in_review' },
        can: { upload: false, resubmit: false },
      }),
    )
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    const btn = wrapper.find('[data-test="editor-revision-resubmit"]')
    expect(btn.attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[data-test="editor-revision-resubmit-why"]').exists()).toBe(false)
    await btn.trigger('click')
    await flushPromises()
    expect(editingApi.resubmit).toHaveBeenCalledWith('AGENCY', JOB)
    expect(wrapper.find('[data-test="editor-revision-resubmitted"]').exists()).toBe(true)
  })

  it('a refused resubmit shows the server’s reason in plain words', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(fixedRound())
    vi.mocked(editingApi.resubmit).mockRejectedValue(apiError('editing.version_changed'))
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    await wrapper.find('[data-test="editor-revision-resubmit"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editor-revision-op-error"]').text()).not.toBe('')
    expect(wrapper.find('[data-test="editor-revision-resubmitted"]').exists()).toBe(false)
  })

  it('an approved ad is locked: no uploader; the ad sent back has its uploader (control)', async () => {
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="ad-card-AD1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="editor-revision-approved-locked"]').exists()).toBe(false)
    await wrapper.find('[data-test="editor-revision-ad-AD2"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editor-revision-approved-locked"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="ad-card-AD2"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(false)
  })

  it('a new version uploaded: the switch shows V1 sent back and V2 current; replies close; V2 says where the comments are', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(fixedRound())
    vi.mocked(editingApi.ads).mockResolvedValue(
      adsPage({
        job: { id: JOB, state: 'changes_requested', revision: 3, script_changed_at: null },
        ads: [
          adRow({
            id: 'AD1',
            state: 'uploaded',
            versions: [adVersion(), adVersion({ id: 'V2', number: 2 })],
          }),
        ],
      }),
    )
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-revision-version-1"]').text()).toContain('Sent back')
    expect(wrapper.find('[data-test="editor-revision-version-2"]').text()).toContain('Current')
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editor-revision-new-version-note"]').exists()).toBe(false)
    await wrapper.find('[data-test="editor-revision-version-2"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editor-revision-new-version-note"]').text()).toContain('V1')
    expect(editingApi.play).toHaveBeenLastCalledWith('AGENCY', 'V2')
  })

  it('a job that is not the editor’s: the plain "not available" page', async () => {
    vi.mocked(editingApi.revisions).mockRejectedValue(apiError('not_found', 404))
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-revision-missing"]').exists()).toBe(true)
  })
})
