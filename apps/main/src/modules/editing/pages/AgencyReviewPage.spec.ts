/**
 * PL-7.3 Stage 2 — the agency's review of one job: the ads side by side with their states, the player of the version shown, the
 * comments in time order (with the editor's tick read-only here), commenting pinned to a moment, the version switch (an older
 * version says plainly it is not current and takes no comment or decision), the decision (Approve; Ask for changes with a note that
 * may be empty only when the version has a comment), the "newer version arrived" message, an approved ad locked, an approved ad
 * whose hook changed back in review with the reason, the drawing tools hidden at phone width with one line, and the flag-off proof.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    review: vi.fn(),
    job: vi.fn(),
    ads: vi.fn(),
    play: vi.fn(),
    download: vi.fn(),
    versionComments: vi.fn(),
    addComment: vi.fn(),
    addReply: vi.fn(),
    editReply: vi.fn(),
    editComment: vi.fn(),
    removeComment: vi.fn(),
    tick: vi.fn(),
    approve: vi.fn(),
    askForChanges: vi.fn(),
  },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import {
  adsPage,
  apiError,
  jobPage,
  mountEditing,
  review,
  reviewAd,
  reviewComment,
  reviewReply,
  reviewVersion,
  versionComments,
} from '@/modules/editing/editingTestKit'
import AgencyReviewPage from './AgencyReviewPage.vue'

const PATH =
  '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A/editing/jobs/01JOB00000000000000000000A/review'

async function open(role: 'agency_admin' | 'agency_manager' | 'agency_staff' = 'agency_admin') {
  return mountEditing(AgencyReviewPage, { role, path: PATH })
}

/** The changes dialog is drawn into document.body. */
const q = (s: string): Element | null => document.querySelector(s)

describe('AgencyReviewPage', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
    // jsdom has no media playback; the player only pauses and seeks.
    HTMLMediaElement.prototype.pause = vi.fn()
    vi.mocked(editingApi.review).mockResolvedValue(review())
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'in_review' }))
    vi.mocked(editingApi.ads).mockResolvedValue(adsPage())
    vi.mocked(editingApi.play).mockResolvedValue({
      url: 'https://media.example.test/v1.mp4',
      expires_in: 900,
    })
  })

  afterEach(() => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: 1024 })
  })

  it('walk fix: ads are numbered by their place in the list from 1, whatever the hook position the API sends (from 0)', async () => {
    const base = review()
    vi.mocked(editingApi.review).mockResolvedValue({
      ...base,
      ads: base.ads.map((a, i) => ({ ...a, position: i })),
    })
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-ad-AD1"]').text()).toContain('Ad 1 · Hook A')
    expect(wrapper.find('[data-test="review-ad-AD2"]').text()).toContain('Ad 2 · Hook B')
    expect(wrapper.text()).not.toContain('Ad 0')
  })

  it('walk fix: a comment clicked before the video has loaded still moves the player there once it has', async () => {
    const { wrapper } = await open()
    const video = wrapper.find('[data-test="review-video"]').element as HTMLVideoElement
    expect(video.readyState).toBe(0)
    await wrapper.find('[data-test="review-comment-time-C2"]').trigger('click')
    await flushPromises()
    video.currentTime = 0
    await wrapper.find('[data-test="review-video"]').trigger('loadedmetadata')
    expect(video.currentTime).toBeCloseTo(9.1)
    expect(wrapper.find('[data-test="review-time"]').text()).toContain('0:09.1')
  })

  it('the ads side by side with their states; the first is shown with its player and its comments in time order', async () => {
    const { wrapper } = await open()
    expect(editingApi.review).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A')
    expect(wrapper.find('[data-test="review-heading"]').text()).toBe('Editor review')
    const ad1 = wrapper.find('[data-test="review-ad-AD1"]')
    expect(ad1.text()).toContain('Ad 1 · Hook A')
    expect(ad1.text()).toContain('In review')
    expect(ad1.attributes('aria-current')).toBe('true')
    expect(wrapper.find('[data-test="review-ad-AD2"]').text()).toContain('Ad 2 · Hook B')
    expect(editingApi.play).toHaveBeenCalledWith('AGENCY', 'V1')
    const items = wrapper.findAll('[data-test^="review-comment-time-"]').map((w) => w.text())
    expect(items).toEqual(['0:04.2', '0:09.1'])
    expect(wrapper.find('[data-test="review-comment-drawing-C1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-comment-drawing-C2"]').exists()).toBe(false)
    // A marker on the scrub bar for every comment.
    expect(wrapper.find('[data-test="review-marker-C1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-marker-C2"]').exists()).toBe(true)
  })

  it('every agency role reviews: staff gets the decision buttons too', async () => {
    const { wrapper } = await open('agency_staff')
    expect(wrapper.find('[data-test="review-approve"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-ask-changes"]').exists()).toBe(true)
  })

  it('the editor tick is read-only for the agency: a done mark, no checkbox', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [reviewAd({ comments: [reviewComment({ done: true })] })],
      }),
    )
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-done-C1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-tick-C1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-comment-C1"]').attributes('data-done')).toBe('yes')
  })

  it('the open/done filter', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [
          reviewAd({
            comments: [reviewComment({ id: 'C1', done: true }), reviewComment({ id: 'C2' })],
          }),
        ],
      }),
    )
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-filter-open"]').trigger('click')
    expect(wrapper.find('[data-test="review-comment-C2"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-comment-C1"]').exists()).toBe(false)
    await wrapper.find('[data-test="review-filter-done"]').trigger('click')
    expect(wrapper.find('[data-test="review-comment-C1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-comment-C2"]').exists()).toBe(false)
  })

  it('a comment is pinned to the paused moment and sent once; a retry keeps the same request id', async () => {
    vi.mocked(editingApi.addComment)
      .mockRejectedValueOnce(apiError('editing.time_outside', 422))
      .mockResolvedValueOnce({ ...reviewComment({ id: 'C9', at_ms: 0 }), created: true })
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-composer-time"]').text()).toBe('0:00.0')
    await wrapper.find('[data-test="review-composer-input"] textarea').setValue('Brighter here')
    await wrapper.find('[data-test="review-composer-send"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-composer-error"]').text()).toBe(
      'That moment is outside the video.',
    )
    await wrapper.find('[data-test="review-composer-send"]').trigger('click')
    await flushPromises()
    const calls = vi.mocked(editingApi.addComment).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]![2]).toMatchObject({ at_ms: 0, body: 'Brighter here', drawing: null })
    expect(calls[1]![2].request_id).toBe(calls[0]![2].request_id)
    expect(wrapper.find('[data-test="review-comment-C9"]').exists()).toBe(true)
  })

  it('the author edits and removes their own comment; a removed comment keeps its place', async () => {
    const mine = reviewComment({
      mine: true,
      can: { edit: true, remove: true, tick: false, reply: true },
    })
    vi.mocked(editingApi.review).mockResolvedValue(
      review({ ads: [reviewAd({ comments: [mine] })] }),
    )
    vi.mocked(editingApi.editComment).mockResolvedValue({
      ...mine,
      body: 'Cut it shorter.',
      edited_at: '2026-10-16T10:00:00Z',
    })
    vi.mocked(editingApi.removeComment).mockResolvedValue({ removed: true })
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-comment-edit-C1"]').trigger('click')
    await wrapper
      .find('[data-test="review-comment-edit-input-C1"] textarea')
      .setValue('Cut it shorter.')
    await wrapper.find('[data-test="review-comment-save-C1"]').trigger('click')
    await flushPromises()
    expect(editingApi.editComment).toHaveBeenCalledWith('AGENCY', 'C1', {
      body: 'Cut it shorter.',
      drawing: null,
    })
    expect(wrapper.find('[data-test="review-comment-body-C1"]').text()).toContain('Cut it shorter.')
    await wrapper.find('[data-test="review-comment-remove-C1"]').trigger('click')
    await wrapper.find('[data-test="review-comment-remove-yes-C1"]').trigger('click')
    await flushPromises()
    expect(editingApi.removeComment).toHaveBeenCalledWith('AGENCY', 'C1')
    expect(wrapper.find('[data-test="review-comment-C1"]').text()).toContain('Comment removed')
  })

  it('C1: a reviewer replies under a comment; the reply shows under it and the comment count stays', async () => {
    const c = reviewComment({ can: { edit: false, remove: false, tick: false, reply: true } })
    vi.mocked(editingApi.review).mockResolvedValue(review({ ads: [reviewAd({ comments: [c] })] }))
    vi.mocked(editingApi.addReply).mockResolvedValue({
      ...reviewReply({
        id: 'R7',
        body: 'Yes, shorter.',
        mine: true,
        can: { edit: true, remove: true },
      }),
      created: true,
    })
    const { wrapper } = await open('agency_staff')
    await wrapper.find('[data-test="review-reply-open-C1"]').trigger('click')
    await wrapper.find('[data-test="review-reply-input-C1"] textarea').setValue('Yes, shorter.')
    await wrapper.find('[data-test="review-reply-send-C1"]').trigger('click')
    await flushPromises()
    expect(editingApi.addReply).toHaveBeenCalledWith(
      'AGENCY',
      'C1',
      expect.objectContaining({ body: 'Yes, shorter.' }),
    )
    expect(wrapper.find('[data-test="review-reply-R7"]').text()).toContain('Yes, shorter.')
    expect(wrapper.findAll('[data-test^="review-comment-time-"]')).toHaveLength(1)
  })

  it('C1: the author edits and removes their own reply', async () => {
    const mine = reviewReply({
      id: 'R7',
      body: 'Old',
      mine: true,
      can: { edit: true, remove: true },
    })
    const c = reviewComment({
      replies: [mine],
      can: { edit: false, remove: false, tick: false, reply: true },
    })
    vi.mocked(editingApi.review).mockResolvedValue(review({ ads: [reviewAd({ comments: [c] })] }))
    vi.mocked(editingApi.editReply).mockResolvedValue({
      ...mine,
      body: 'New',
      edited_at: '2026-10-16T11:00:00Z',
    })
    vi.mocked(editingApi.removeComment).mockResolvedValue({ removed: true })
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-reply-edit-R7"]').trigger('click')
    await wrapper.find('[data-test="review-reply-edit-input-R7"] textarea').setValue('New')
    await wrapper.find('[data-test="review-reply-save-R7"]').trigger('click')
    await flushPromises()
    expect(editingApi.editReply).toHaveBeenCalledWith('AGENCY', 'R7', 'New')
    expect(wrapper.find('[data-test="review-reply-R7"]').text()).toContain('New')
    await wrapper.find('[data-test="review-reply-remove-R7"]').trigger('click')
    await wrapper.find('[data-test="review-reply-remove-yes-R7"]').trigger('click')
    await flushPromises()
    expect(editingApi.removeComment).toHaveBeenCalledWith('AGENCY', 'R7')
    expect(wrapper.find('[data-test="review-reply-R7"]').text()).toContain('Reply removed')
  })

  it('C1: a refused reply (replies closed) is said in plain words', async () => {
    const c = reviewComment({ can: { edit: false, remove: false, tick: false, reply: true } })
    vi.mocked(editingApi.review).mockResolvedValue(review({ ads: [reviewAd({ comments: [c] })] }))
    vi.mocked(editingApi.addReply).mockRejectedValue(apiError('editing.replies_closed'))
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-reply-open-C1"]').trigger('click')
    await wrapper.find('[data-test="review-reply-input-C1"] textarea').setValue('x')
    await wrapper.find('[data-test="review-reply-send-C1"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-op-error"]').text()).toBe(
      'Replies are closed here: a newer version of this ad was uploaded.',
    )
  })

  function atV2(shown: 'V1' | 'V2' = 'V2') {
    return review({
      ads: [
        reviewAd({
          versions: [
            reviewVersion({ id: 'V1', number: 1, current: false, comment_count: 1 }),
            reviewVersion({ id: 'V2', number: 2, current: true }),
          ],
          current_version: 'V2',
          shown_version: shown,
          comments: [],
        }),
      ],
    })
  }

  it('C3: the review opens on the current version and names no version in the address', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(atV2())
    vi.mocked(editingApi.versionComments).mockResolvedValue(versionComments())
    const { wrapper, router } = await open()
    expect(editingApi.review).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A')
    expect(wrapper.find('[data-test="review-version-2"]').attributes('aria-pressed')).toBe('true')
    expect(wrapper.find('[data-test="review-old-version"]').exists()).toBe(false)
    expect(router.currentRoute.value.query.version).toBeUndefined()
    await wrapper.find('[data-test="review-version-1"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.query.version).toBe('V1')
  })

  it('C3: an address that names V1 opens on V1 (control of the default above)', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(atV2('V1'))
    vi.mocked(editingApi.versionComments).mockResolvedValue(versionComments())
    const { wrapper } = await mountEditing(AgencyReviewPage, {
      role: 'agency_admin',
      path: `${PATH}?version=V1`,
    })
    expect(editingApi.review).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A', 'V1')
    expect(wrapper.find('[data-test="review-version-1"]').attributes('aria-pressed')).toBe('true')
    expect(wrapper.find('[data-test="review-old-version"]').exists()).toBe(true)
  })

  it('C2: on V2 the comments of V1 are folded and read only; one moves the V2 player to its moment with its drawing as a ghost', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(atV2())
    const earlier = reviewComment({
      id: 'C7',
      at_ms: 9_100,
      done: true,
      drawing: {
        v: 1,
        shapes: [
          {
            type: 'pen',
            color: 'red',
            width: 2,
            points: [
              [0.1, 0.1],
              [0.3, 0.3],
            ],
          },
        ],
      },
      can: { edit: true, remove: true, tick: true, reply: true },
      replies: [reviewReply({ id: 'R1', body: 'Fixed in V2.' })],
    })
    vi.mocked(editingApi.versionComments).mockResolvedValue(versionComments([earlier]))
    const { wrapper } = await open()
    expect(editingApi.versionComments).toHaveBeenCalledWith('AGENCY', 'V1')
    expect(wrapper.find('[data-test="earlier-comments-toggle"]').text()).toBe(
      'Comments from V1: 1, 1 done',
    )
    await wrapper.find('[data-test="earlier-comments-toggle"]').trigger('click')
    const item = wrapper.find('[data-test="earlier-comment-C7"]')
    expect(item.find('[data-test="review-done-C7"]').exists()).toBe(true)
    expect(item.find('[data-test="review-reply-R1"]').text()).toContain('Fixed in V2.')
    // read only, whatever the server's can says
    expect(item.find('[data-test="review-tick-C7"]').exists()).toBe(false)
    expect(item.find('[data-test="review-comment-edit-C7"]').exists()).toBe(false)
    expect(item.find('[data-test="review-reply-open-C7"]').exists()).toBe(false)
    await item.find('[data-test="review-comment-time-C7"]').trigger('click')
    await flushPromises()
    const player = wrapper.findComponent({ name: 'ReviewPlayer' })
    expect(player.props('version')).toMatchObject({ id: 'V2' })
    expect(player.props('ghost')).toMatchObject({ atMs: 9_100, label: 'Drawing from V1' })
  })

  it('C2: only the immediately earlier version: on V3 the fold is V2’s, and V1’s comments are never read', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [
          reviewAd({
            versions: [
              reviewVersion({ id: 'V1', number: 1, current: false }),
              reviewVersion({ id: 'V2', number: 2, current: false }),
              reviewVersion({ id: 'V3', number: 3, current: true }),
            ],
            current_version: 'V3',
            shown_version: 'V3',
          }),
        ],
      }),
    )
    vi.mocked(editingApi.versionComments).mockResolvedValue(
      versionComments([reviewComment({ id: 'C5' })], { id: 'V2', number: 2 }),
    )
    const { wrapper } = await open()
    expect(editingApi.versionComments).toHaveBeenCalledWith('AGENCY', 'V2')
    expect(editingApi.versionComments).not.toHaveBeenCalledWith('AGENCY', 'V1')
    expect(wrapper.find('[data-test="earlier-comments-toggle"]').text()).toContain('V2')
  })

  it('C2: a job whose ads have only V1 shows no earlier fold (control)', async () => {
    vi.mocked(editingApi.versionComments).mockResolvedValue(versionComments([reviewComment()]))
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="earlier-comments"]').exists()).toBe(false)
  })

  it("someone else's comment offers no edit or remove (control: the server's can is false)", async () => {
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-comment-edit-C1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-comment-remove-C1"]').exists()).toBe(false)
  })

  it('a refusal while editing is shown in plain words', async () => {
    const mine = reviewComment({
      mine: true,
      can: { edit: true, remove: true, tick: false, reply: true },
    })
    vi.mocked(editingApi.review).mockResolvedValue(
      review({ ads: [reviewAd({ comments: [mine] })] }),
    )
    vi.mocked(editingApi.editComment).mockRejectedValue(apiError('editing.round_closed'))
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-comment-edit-C1"]').trigger('click')
    await wrapper.find('[data-test="review-comment-edit-input-C1"] textarea').setValue('x')
    await wrapper.find('[data-test="review-comment-save-C1"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-op-error"]').text()).toBe(
      'This revision round is closed.',
    )
  })

  it('Approve decides on the version shown', async () => {
    vi.mocked(editingApi.approve).mockResolvedValue(
      review({
        ads: [
          reviewAd({
            state: 'approved',
            can: { decide: false, comment: false },
            decisions: [
              {
                id: 'D1',
                decision: 'approved',
                version: 'V1',
                version_number: 1,
                note: null,
                decided_by_kind: 'agency',
                decided_by: { id: 'U', name: 'Pat Person' },
                round: 0,
                created_at: '2026-10-16T10:00:00Z',
              },
            ],
          }),
        ],
      }),
    )
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-approve"]').trigger('click')
    await flushPromises()
    expect(editingApi.approve).toHaveBeenCalledWith('AGENCY', 'AD1', 'V1')
    const locked = wrapper.find('[data-test="review-decision-locked"]')
    expect(locked.text()).toContain('V1 approved by Pat Person')
    expect(locked.text()).toContain('The ad is locked.')
    expect(wrapper.find('[data-test="review-approve"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(false)
  })

  it('Ask for changes: an empty note is refused while the version has no comment, and the dialog says so', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(review({ ads: [reviewAd({ comments: [] })] }))
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-ask-changes"]').trigger('click')
    await flushPromises()
    expect(q('[data-test="review-changes-hint"]')?.textContent).toContain(
      'this version has no comments',
    )
    expect(q('[data-test="review-changes-send"]')?.hasAttribute('disabled')).toBe(true)
    const note = q('[data-test="review-changes-note"] textarea') as HTMLTextAreaElement
    note.value = 'Faster start.'
    note.dispatchEvent(new Event('input'))
    await flushPromises()
    expect(q('[data-test="review-changes-send"]')?.hasAttribute('disabled')).toBe(false)
  })

  it('Ask for changes: an empty note is allowed once the version has a comment (positive control)', async () => {
    vi.mocked(editingApi.askForChanges).mockResolvedValue(
      review({
        ads: [reviewAd({ state: 'changes_requested', can: { decide: false, comment: true } })],
      }),
    )
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-ask-changes"]').trigger('click')
    await flushPromises()
    expect(q('[data-test="review-changes-hint"]')?.textContent).toContain('may stay empty')
    const send = q('[data-test="review-changes-send"]') as HTMLButtonElement
    expect(send.hasAttribute('disabled')).toBe(false)
    send.click()
    await flushPromises()
    expect(editingApi.askForChanges).toHaveBeenCalledWith('AGENCY', 'AD1', 'V1', null)
  })

  it('a newer version arrived meanwhile: the message, and the page loads the new version', async () => {
    vi.mocked(editingApi.approve).mockRejectedValue(apiError('editing.version_changed'))
    const { wrapper } = await open()
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [
          reviewAd({
            current_version: 'V2',
            shown_version: 'V2',
            versions: [reviewVersion({ id: 'V2', number: 2 }), reviewVersion({ current: false })],
          }),
        ],
      }),
    )
    await wrapper.find('[data-test="review-approve"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-decision-version-changed"]').text()).toContain(
      'A newer version arrived while you were looking.',
    )
    expect(editingApi.review).toHaveBeenCalledTimes(2)
    expect(wrapper.find('[data-test="review-version-2"]').attributes('aria-pressed')).toBe('true')
  })

  it('another refusal is not taken for a new version (control for the message above)', async () => {
    vi.mocked(editingApi.approve).mockRejectedValue(apiError('editing.already_decided'))
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-approve"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-decision-version-changed"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-decision-error"]').text()).toBe(
      'This ad has already been decided.',
    )
    expect(editingApi.review).toHaveBeenCalledTimes(1)
  })

  it('an approved ad whose hook words changed is back in review, with the reason', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [
          reviewAd({
            state: 'in_review',
            changed_since_upload: true,
            decisions: [
              {
                id: 'D1',
                decision: 'approved',
                version: 'V1',
                version_number: 1,
                note: null,
                decided_by_kind: 'agency',
                decided_by: { id: 'U', name: 'Pat Person' },
                round: 0,
                created_at: '2026-10-16T10:00:00Z',
              },
            ],
          }),
        ],
      }),
    )
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-decision-hook-changed"]').text()).toContain(
      "the hook's words changed after this ad was approved",
    )
    expect(wrapper.find('[data-test="review-decision-locked"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-approve"]').exists()).toBe(true)
  })

  it('an older version: its own comments, a plain "not current" line, no comment and no decision', async () => {
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [
          reviewAd({
            current_version: 'V2',
            shown_version: 'V2',
            versions: [
              reviewVersion({ id: 'V2', number: 2 }),
              reviewVersion({ id: 'V1', number: 1, current: false, comment_count: 1 }),
            ],
          }),
        ],
      }),
    )
    vi.mocked(editingApi.versionComments).mockResolvedValue({
      version: { id: 'V1', number: 1, current: false, duration_ms: 19_000 },
      comments: [reviewComment({ id: 'OLD1', body: 'From V1' })],
    })
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-old-version"]').exists()).toBe(false)
    await wrapper.find('[data-test="review-version-1"]').trigger('click')
    await flushPromises()
    expect(editingApi.versionComments).toHaveBeenCalledWith('AGENCY', 'V1')
    expect(wrapper.find('[data-test="review-old-version"]').text()).toContain(
      'V1, which is not the current version. V2 is current',
    )
    expect(wrapper.find('[data-test="review-comment-OLD1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-approve"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-decision-old"]').exists()).toBe(true)
    await wrapper.find('[data-test="review-to-current"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(true)
  })

  it('this browser cannot play the file: the notice and Download; the comments stay readable', async () => {
    const { wrapper } = await open()
    const video = wrapper.find('[data-test="review-video"]')
    // 3 = the browser got the file and could not decode it (MediaError).
    Object.defineProperty(video.element, 'error', { value: { code: 3 } })
    await video.trigger('error')
    await flushPromises()
    expect(wrapper.find('[data-test="review-player-cannot"]').text()).toContain(
      "This browser can't play this clip.",
    )
    expect(wrapper.find('[data-test="review-player-download"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-comment-C1"]').exists()).toBe(true)
  })

  it('a computer offers the drawing tools with the composer', async () => {
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-composer-draw"]').exists()).toBe(true)
    await wrapper.find('[data-test="review-composer-draw"]').trigger('click')
    expect(wrapper.find('[data-test="review-draw-tools"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-draw-phone"]').exists()).toBe(false)
  })

  it('phone width: player, comments and decision work; the drawing tools are hidden with one line', async () => {
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: 390 })
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="review-player"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-comments"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-approve"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-composer-draw"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-draw-tools"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-draw-phone"]').text()).toBe(
      'Drawing on the picture works on a computer. Here you can watch, comment and decide.',
    )
  })

  it('the Script tab: the hook of this ad and the lines, local language, English or both', async () => {
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-tab-script"]').trigger('click')
    await flushPromises()
    const script = wrapper.find('[data-test="review-script"]')
    expect(script.text()).toContain('Stretnutie o dvanástej')
    expect(script.text()).toContain('Jedna objednávka')
    await wrapper.find('[data-test="review-script-lang-en"]').trigger('click')
    expect(script.text()).toContain('Meeting at twelve')
    expect(script.text()).not.toContain('Stretnutie o dvanástej')
    await wrapper.find('[data-test="review-script-lang-both"]').trigger('click')
    expect(script.text()).toContain('Meeting at twelve')
    expect(script.text()).toContain('Stretnutie o dvanástej')
  })

  it('the Details tab: version, uploader, format and length against the spec, size', async () => {
    const { wrapper } = await open()
    await wrapper.find('[data-test="review-tab-details"]').trigger('click')
    await flushPromises()
    const d = wrapper.find('[data-test="review-details"]')
    expect(d.find('[data-test="review-details-version"]').text()).toContain('V1')
    expect(d.text()).toContain('Marco Silva')
    expect(d.find('[data-test="review-details-format"]').text()).toContain('1080×1920')
    expect(d.find('[data-test="review-details-format"]').text()).toContain('matches')
    expect(d.find('[data-test="review-details-length"]').text()).toContain('0:19')
    expect(d.find('[data-test="review-details-size"]').exists()).toBe(true)
    expect(d.text()).toContain('LUCIA_SK_HOOK-A_V1.mp4')
  })

  it('flag off: leaves for the wave before any editing request and draws nothing', async () => {
    const { router, wrapper } = await mountEditing(AgencyReviewPage, {
      role: 'agency_admin',
      path: PATH,
      features: { editing: false },
    })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(editingApi.review).not.toHaveBeenCalled()
    expect(editingApi.job).not.toHaveBeenCalled()
    expect(editingApi.ads).not.toHaveBeenCalled()
    expect(editingApi.play).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('waves.detail')
    expect(wrapper.find('[data-test="review-page"]').exists()).toBe(false)
  })

  it('flag on: the page and its requests (control for the flag-off test)', async () => {
    const { router, wrapper } = await open()
    expect(editingApi.review).toHaveBeenCalledTimes(1)
    expect(router.currentRoute.value.name).toBe('waves.editing.review')
    expect(wrapper.find('[data-test="review-page"]').exists()).toBe(true)
  })
})
