/**
 * PL-7.3 Stage 2 — the editor's revision round of one job (frame 06): the ads sent back and the approved ones (locked, no upload),
 * the reviewer's note, the comments on the player with the editor's own done tick, a reply as the editor's own comment, the upload of
 * the next version, the version switch once a new version is there, and Resubmit with its reason until every ad sent back is fixed.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    revisions: vi.fn(),
    ads: vi.fn(),
    job: vi.fn(),
    play: vi.fn(),
    download: vi.fn(),
    tick: vi.fn(),
    addComment: vi.fn(),
    versionComments: vi.fn(),
    addReply: vi.fn(),
    editReply: vi.fn(),
    editComment: vi.fn(),
    removeComment: vi.fn(),
    resubmit: vi.fn(),
  },
}))

import { ReviewPlayer } from '@catalyst/client-view/player'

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
  versionComments,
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

  it('F3 (2026-12-14): no comment on this version, no empty "Comments" block; own comments are called so', async () => {
    const withComments = (comments: ReturnType<typeof reviewComment>[]) =>
      vi
        .mocked(editingApi.revisions)
        .mockResolvedValue(revisions({ ads: [revisionAd({ comments })] }))
    withComments([])
    const empty = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(empty.wrapper.find('[data-test="editor-revision-note"]').exists()).toBe(true)
    expect(empty.wrapper.find('[data-test="review-comments"]').exists()).toBe(false)
    expect(empty.wrapper.text()).not.toContain('No comments on this version yet')
    empty.wrapper.unmount()

    withComments([reviewComment({ id: 'C1', mine: true })])
    const own = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(own.wrapper.find('.comment-list__title').text()).toBe('Your comments on this version')
    own.wrapper.unmount()

    // The reviewer's comments are the work of the round: still shown, and never called the editor's own.
    withComments([
      reviewComment({ id: 'C1', mine: true }),
      reviewComment({ id: 'C2', mine: false }),
    ])
    const both = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(both.wrapper.find('[data-test="review-comment-C2"]').exists()).toBe(true)
    expect(both.wrapper.find('.comment-list__title').text()).toBe('Comments')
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

  describe('walk C7: at 1280 px and up the upload card is compact', () => {
    const before = window.innerWidth
    afterEach(() => {
      Object.defineProperty(window, 'innerWidth', { value: before, configurable: true })
    })

    it.each([
      [1440, true],
      [1280, true],
      [1024, false],
    ])('window %i px wide: compact %s', async (width, compact) => {
      Object.defineProperty(window, 'innerWidth', { value: width, configurable: true })
      const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
      const card = wrapper.find('[data-test="ad-card-AD1"]')
      expect(card.exists()).toBe(true)
      expect(card.classes('ad--compact')).toBe(compact)
    })
  })

  function newVersionAds() {
    return adsPage({
      job: { id: JOB, state: 'changes_requested', revision: 3, script_changed_at: null },
      ads: [
        adRow({
          id: 'AD1',
          state: 'uploaded',
          versions: [adVersion(), adVersion({ id: 'V2', number: 2 })],
        }),
      ],
    })
  }

  it('C3: a new version uploaded: the round opens on the CURRENT version (V2), which says where the comments are; the address stays plain', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(fixedRound())
    vi.mocked(editingApi.ads).mockResolvedValue(newVersionAds())
    vi.mocked(editingApi.versionComments).mockResolvedValue(versionComments())
    const { wrapper, router } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-revision-version-1"]').text()).toContain('Sent back')
    expect(wrapper.find('[data-test="editor-revision-version-2"]').text()).toContain('Current')
    expect(wrapper.find('[data-test="editor-revision-version-2"]').attributes('aria-pressed')).toBe(
      'true',
    )
    expect(editingApi.play).toHaveBeenLastCalledWith('AGENCY', 'V2')
    expect(wrapper.find('[data-test="review-composer"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editor-revision-new-version-note"]').text()).toContain('V1')
    expect(router.currentRoute.value.query.version).toBeUndefined()
    // switching to V1 names it in the address; the note goes
    await wrapper.find('[data-test="editor-revision-version-1"]').trigger('click')
    await flushPromises()
    expect(editingApi.play).toHaveBeenLastCalledWith('AGENCY', 'V1')
    expect(wrapper.find('[data-test="editor-revision-new-version-note"]').exists()).toBe(false)
    expect(router.currentRoute.value.query.version).toBe('V1')
  })

  it('C3: the address names the version sent back: the round opens on it (control of the default above)', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(fixedRound())
    vi.mocked(editingApi.ads).mockResolvedValue(newVersionAds())
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: `${PATH}?version=V1` })
    expect(wrapper.find('[data-test="editor-revision-version-1"]').attributes('aria-pressed')).toBe(
      'true',
    )
    expect(editingApi.play).toHaveBeenLastCalledWith('AGENCY', 'V1')
  })

  it('C2: on V2 the comments of V1 are folded and read only ("Comments from V1: 1, 0 done"); one opens V2 at its moment with its drawing as a ghost', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(fixedRound())
    vi.mocked(editingApi.ads).mockResolvedValue(newVersionAds())
    const drawn = reviewComment({
      id: 'C1',
      at_ms: 4_200,
      drawing: {
        v: 1,
        shapes: [
          {
            type: 'pen',
            color: 'red',
            width: 2,
            points: [
              [0.1, 0.1],
              [0.2, 0.2],
            ],
          },
        ],
      },
      can: { edit: false, remove: false, tick: true, reply: false },
    })
    vi.mocked(editingApi.versionComments).mockImplementation(async (_a, v) => ({
      ...versionComments(),
      comments: v === 'V1' ? [drawn] : [],
    }))
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(editingApi.versionComments).toHaveBeenCalledWith('AGENCY', 'V1')
    expect(wrapper.find('[data-test="earlier-comments-toggle"]').text()).toBe(
      'Comments from V1: 1, 0 done',
    )
    expect(wrapper.find('[data-test="earlier-comment-C1"]').exists()).toBe(false)
    await wrapper.find('[data-test="earlier-comments-toggle"]').trigger('click')
    // read only: no tick box, no reply
    expect(wrapper.find('[data-test="earlier-comment-C1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-tick-C1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-reply-open-C1"]').exists()).toBe(false)
    await wrapper
      .find('[data-test="earlier-comment-C1"] [data-test="review-comment-time-C1"]')
      .trigger('click')
    await flushPromises()
    const player = wrapper.findComponent({ name: 'ReviewPlayer' })
    expect(player.props('version')).toMatchObject({ id: 'V2' })
    expect(player.props('ghost')).toMatchObject({ atMs: 4_200, label: 'Drawing from V1' })
  })

  it('C2: on the version sent back there is no earlier fold (control)', async () => {
    vi.mocked(editingApi.versionComments).mockResolvedValue(versionComments([reviewComment()]))
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="earlier-comments"]').exists()).toBe(false)
  })

  it('a job that is not the editor’s: the plain "not available" page', async () => {
    vi.mocked(editingApi.revisions).mockRejectedValue(apiError('not_found', 404))
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-revision-missing"]').exists()).toBe(true)
  })

  // PL-8 Session B (2e): the brand's comments sent with the round, labelled "Client", never a client person's name.
  it('the client comments sent with the round: labelled "Client" with the time, no name; absent when there are none', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(
      revisions({
        ads: [
          revisionAd({
            client_comments: [
              {
                id: 'CC1',
                at_ms: 3200,
                body: 'The logo is too small',
                drawing: null,
                author: { label: 'Client' },
                version: { id: 'V1', number: 1 },
              },
            ],
          }),
        ],
      }),
    )
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    const block = wrapper.find('[data-test="editor-revision-client"]')
    expect(block.text()).toContain('From the client')
    const row = wrapper.find('[data-test="editor-revision-client-CC1"]')
    expect(row.text()).toContain('Client')
    expect(row.text()).toContain('0:03')
    expect(row.text()).toContain('The logo is too small')
    wrapper.unmount()
    // Control: an ad with no client comment (every PL-7 round) gains no node.
    vi.mocked(editingApi.revisions).mockResolvedValue(revisions())
    const plain = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(plain.wrapper.find('[data-test="editor-revision-client"]').exists()).toBe(false)
    expect(plain.wrapper.html()).not.toContain('rv__client')
  })

  it('R.6.3: a client comment has its marker on the timeline, labelled "Client", and its drawing goes to the player', async () => {
    vi.mocked(editingApi.revisions).mockResolvedValue(
      revisions({
        ads: [
          revisionAd({
            comments: [reviewComment({ id: 'C1' })],
            client_comments: [
              {
                id: 'CC1',
                at_ms: 3200,
                body: 'The logo is too small',
                drawing: {
                  v: 1,
                  shapes: [
                    {
                      type: 'rect',
                      color: 'red',
                      width: 2,
                      points: [
                        [0.1, 0.1],
                        [0.5, 0.4],
                      ],
                    },
                  ],
                },
                author: { label: 'Client' },
                version: { id: 'V1', number: 1 },
              },
            ],
          }),
        ],
      }),
    )
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    const marker = wrapper.find('[data-test="review-marker-CC1"]')
    expect(marker.classes()).toContain('review-player__marker--client')
    expect(marker.attributes('aria-label')).toContain('Client')
    // Control: the agency's own marker is drawn too, not in the client's colour.
    expect(wrapper.find('[data-test="review-marker-C1"]').classes()).not.toContain(
      'review-player__marker--client',
    )
    // The player draws what it is given (jsdom has no picture size; the browser spec looks at the drawing on the picture).
    const given = wrapper
      .findComponent(ReviewPlayer)
      .props('comments')
      .find((c: { id: string }) => c.id === 'CC1')
    expect(given?.drawing?.shapes).toHaveLength(1)
    expect(given?.author?.name).toBe('Client')
  })

  describe('PL-8X walk: the client’s comments on the round page', () => {
    const clientRow = (over: Record<string, unknown> = {}) => ({
      id: 'CC1',
      at_ms: 3200,
      body: 'The logo is too small',
      drawing: null,
      author: { label: 'Client' as const },
      version: { id: 'V1', number: 1 },
      done: false,
      can: { tick: true, reply: true },
      replies: [],
      ...over,
    })
    const withClient = (over: Record<string, unknown> = {}) =>
      vi
        .mocked(editingApi.revisions)
        .mockResolvedValue(revisions({ ads: [revisionAd({ client_comments: [clientRow(over)] })] }))

    it('R.X.1: "Job brief and files" opens the job page', async () => {
      const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
      const b = wrapper.find('[data-test="editor-revision-job"]')
      expect(b.text()).toBe('Job brief and files')
      expect(b.attributes('href')).toBe(`/editor/jobs/${JOB}`)
    })

    it('R.X.9: the same box as for the agency’s comments: the tick is sent and the comment shows done', async () => {
      withClient()
      vi.mocked(editingApi.tick).mockResolvedValue(reviewComment({ id: 'CC1', done: true }))
      const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
      const box = () =>
        wrapper.find<HTMLInputElement>('[data-test="editor-revision-client-tick-CC1"] input')
      expect(box().element.checked).toBe(false)
      expect(box().attributes('aria-label')).toContain('0:03')
      await box().setValue(true)
      await flushPromises()
      expect(editingApi.tick).toHaveBeenCalledWith('AGENCY', 'CC1', true)
      expect(box().element.checked).toBe(true)
      // The text of the comment is still the client's.
      expect(wrapper.find('[data-test="editor-revision-client-CC1"]').text()).toContain(
        'The logo is too small',
      )
    })

    it('R.X.10: "Ask the agency" sends a reply under the client’s comment; the box says the client does not see it', async () => {
      withClient()
      vi.mocked(editingApi.addReply).mockResolvedValue({
        ...reviewReply({ id: 'Q1', body: 'Which logo?', mine: true }),
        created: true,
      })
      const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
      const open = wrapper.find('[data-test="review-reply-open-CC1"]')
      expect(open.text()).toBe('Ask the agency')
      await open.trigger('click')
      const field = wrapper.find('[data-test="review-reply-input-CC1"]')
      expect(field.html()).toContain('the client does not see it')
      await wrapper.find('[data-test="review-reply-input-CC1"] textarea').setValue('Which logo?')
      await wrapper.find('[data-test="review-reply-send-CC1"]').trigger('click')
      await flushPromises()
      expect(editingApi.addReply).toHaveBeenCalledWith(
        'AGENCY',
        'CC1',
        expect.objectContaining({ body: 'Which logo?' }),
      )
      expect(wrapper.find('[data-test="review-reply-Q1"]').text()).toContain('Which logo?')
    })

    it('R.X.19: ?comment= opens the ad the agency’s answer is on, with the comment in view; pressed again, it reads again', async () => {
      const seen: string[] = []
      Element.prototype.scrollIntoView = function (this: Element) {
        seen.push(this.getAttribute('data-test') ?? '')
      }
      const answer = reviewReply({
        id: 'A1',
        body: 'The white one.',
        author: { id: 'U1', name: 'Jess Brown', is_editor: false },
      })
      vi.mocked(editingApi.revisions).mockResolvedValue(
        revisions({
          ads: [
            revisionAd(),
            revisionAd({ id: 'AD2', client_comments: [clientRow({ replies: [answer] })] }),
          ],
        }),
      )
      const plain = await mountEditing(EditorRevisionPage, { path: PATH })
      expect(plain.wrapper.find('[data-test="editor-revision-client"]').exists()).toBe(false) // control: the first ad
      plain.wrapper.unmount()
      const { wrapper, router } = await mountEditing(EditorRevisionPage, {
        path: `${PATH}?comment=CC1`,
      })
      expect(wrapper.find('[data-test="review-reply-A1"]').text()).toContain('The white one.')
      expect(wrapper.find('[data-test="editor-revision-client-CC1"]').classes()).toContain(
        'rv__client-row--on',
      )
      expect(seen).toEqual(['editor-revision-client-item-CC1'])
      expect(router.currentRoute.value.query.comment).toBeUndefined()
      const before = vi.mocked(editingApi.revisions).mock.calls.length
      await router.replace({ query: { comment: 'CC1' } })
      await flushPromises()
      expect(vi.mocked(editingApi.revisions).mock.calls.length).toBe(before + 1)
      expect(seen).toHaveLength(2)
    })

    it('where the server closed both: no box and no "Ask the agency" (control)', async () => {
      withClient({ can: { tick: false, reply: false } })
      const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
      expect(wrapper.find('[data-test="editor-revision-client-CC1"]').exists()).toBe(true)
      expect(wrapper.find('[data-test="editor-revision-client-tick-CC1"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="review-reply-open-CC1"]').exists()).toBe(false)
    })
  })

  it('R.6.17: a round from client feedback says so; a plain round keeps its own line (control)', async () => {
    const base = revisions()
    vi.mocked(editingApi.revisions).mockResolvedValue(
      revisions({ round: { ...base.round!, reason: 'client_feedback' } }),
    )
    const client = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(client.wrapper.text()).toContain(
      'Changes asked by the client on V1, sent to the editor by Jess Brown',
    )
    client.wrapper.unmount()
    vi.mocked(editingApi.revisions).mockResolvedValue(base)
    const plain = await mountEditing(EditorRevisionPage, { path: PATH })
    expect(plain.wrapper.text()).not.toContain('Changes asked by the client')
    expect(plain.wrapper.text()).toContain('Jess Brown')
  })

  it('R.6.6: the play button under the ad loads into the big player, not the small tile', async () => {
    HTMLMediaElement.prototype.play = vi.fn(async () => undefined)
    const { wrapper } = await mountEditing(EditorRevisionPage, { path: PATH })
    const before = vi.mocked(editingApi.play).mock.calls.length
    await wrapper.find('[data-test="ad-play-AD1"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="ad-video-AD1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="review-video"]').exists()).toBe(true)
    // V1 is already in the big player: no second link is asked for.
    expect(vi.mocked(editingApi.play).mock.calls.length).toBe(before)
  })
})
