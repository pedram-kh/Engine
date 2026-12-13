/**
 * PL-8X (tech-debt 189, ruling R10) — no signed link in the markup of the agency's and the editor's pages: the thumbnails are drawn on
 * a canvas and every player gets its link by script. Each page is opened with signed links in its answers, its player started, and
 * its whole markup read; each time the link is shown to have reached the canvas or the player (the positive control). jsdom loads no
 * media, so `loadstart` is fired by hand; the Playwright specs prove the same in a real browser.
 */
import { readFileSync, readdirSync } from 'node:fs'
import { join, resolve } from 'node:path'

import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    jobs: vi.fn(),
    job: vi.fn(),
    ads: vi.fn(),
    review: vi.fn(),
    deliverables: vi.fn(),
    play: vi.fn(),
    footageLinks: vi.fn(),
    messages: vi.fn(),
    counts: vi.fn(),
  },
}))
vi.mock('@catalyst/client-view/player', async (orig) => ({
  ...(await orig<typeof import('@catalyst/client-view/player')>()),
  drawSignedImage: vi.fn(),
}))

import { drawSignedImage } from '@catalyst/client-view/player'
import { editingApi } from '@/modules/editing/api/editing.api'
import AdThumb from '@/modules/editing/components/AdThumb.vue'
import {
  adRow,
  adVersion,
  adsPage,
  deliverables,
  jobPage,
  jobRow,
  mountEditing,
  review,
  reviewAd,
  reviewVersion,
} from '@/modules/editing/editingTestKit'
import AgencyReviewPage from '@/modules/editing/pages/AgencyReviewPage.vue'
import EditorJobPage from '@/modules/editing/pages/EditorJobPage.vue'
import EditorJobsPage from '@/modules/editing/pages/EditorJobsPage.vue'
import EditorUploadPage from '@/modules/editing/pages/EditorUploadPage.vue'
import WaveDeliverablesPage from '@/modules/editing/pages/WaveDeliverablesPage.vue'
import WaveEditingPage from '@/modules/editing/pages/WaveEditingPage.vue'

const signed = (name: string): string =>
  `https://store.example.test/${name}?X-Amz-Expires=300&X-Amz-Signature=abc123`
const THUMB = signed('t.jpg')
const PLAY = signed('v.mp4')
const WAVE = '/brands/01BRAND000000000000000000A/waves/01WAVE0000000000000000000A'
const JOB = '01JOB00000000000000000000A'

const drawnLinks = (): string[] => vi.mocked(drawSignedImage).mock.calls.map(([, url]) => url)

/** The player has the link until the browser starts loading it, and from then on the whole page holds no signed link. */
function expectScripted(video: Element | null, page: () => string): void {
  expect(video?.getAttribute('src')).toBe(PLAY)
  expect(page()).toContain('X-Amz-Signature') // control: the search finds it while it is there
  video!.dispatchEvent(new Event('loadstart'))
  expect(page()).not.toContain('X-Amz-')
}

describe('no signed link in the markup (tech-debt 189)', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
    HTMLMediaElement.prototype.pause = vi.fn()
    vi.mocked(drawSignedImage).mockResolvedValue(true)
    vi.mocked(editingApi.play).mockResolvedValue({ url: PLAY, expires_in: 900 })
    vi.mocked(editingApi.messages).mockResolvedValue([])
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 1,
      due_this_week: 0,
      ready_to_edit: 0,
      changes_requested: 0,
    })
  })
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('the wave deliverables: the thumbnail and the player', async () => {
    const d = deliverables()
    d.creators[0]!.jobs[0]!.ads[0]!.current_version!.thumbnail_url = THUMB
    vi.mocked(editingApi.deliverables).mockResolvedValue(d)
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: `${WAVE}/deliverables`,
    })
    expect(drawnLinks()).toEqual([THUMB])
    expect(wrapper.html()).not.toContain('X-Amz-')
    await wrapper.find('[data-test="deliverables-play-VA1"]').trigger('click')
    await flushPromises()
    expectScripted(
      document.querySelector('[data-test="deliverables-player"] video'),
      () => wrapper.html() + document.body.innerHTML,
    )
  })

  it("the wave's Editing page: the thumbnail", async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([jobRow({ thumbnail_url: THUMB })])
    const { wrapper } = await mountEditing(WaveEditingPage, {
      role: 'agency_staff',
      path: `${WAVE}/editing`,
    })
    expect(drawnLinks()).toEqual([THUMB])
    expect(wrapper.find('[data-test="ad-thumb-image"] canvas').exists()).toBe(true)
    expect(wrapper.html()).not.toContain('X-Amz-')
  })

  it("the editor's jobs: the thumbnail", async () => {
    vi.mocked(editingApi.jobs).mockImplementation(async (_a, view) =>
      view === 'pool' ? [] : [jobRow({ thumbnail_url: THUMB })],
    )
    const { wrapper } = await mountEditing(EditorJobsPage)
    expect(drawnLinks()).toContain(THUMB)
    expect(wrapper.html()).not.toContain('X-Amz-')
  })

  it("the editor's upload page: the card's thumbnail and its player", async () => {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage())
    vi.mocked(editingApi.ads).mockResolvedValue(
      adsPage({ ads: [adRow({ versions: [adVersion({ thumbnail_url: THUMB })] })] }),
    )
    const { wrapper } = await mountEditing(EditorUploadPage, { path: `/editor/jobs/${JOB}/upload` })
    expect(drawnLinks()).toContain(THUMB)
    expect(wrapper.html()).not.toContain('X-Amz-')
    await wrapper.find('[data-test="ad-play-AD1"]').trigger('click')
    await flushPromises()
    expectScripted(wrapper.find('[data-test="ad-video-AD1"]').element, () => wrapper.html())
  })

  it("the editor's job page: a clip's player", async () => {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage())
    vi.mocked(editingApi.footageLinks).mockImplementation(async (_a, _j, ids) =>
      ids.map((id) => ({ id, url: PLAY, expires_in: 300 })),
    )
    const { wrapper } = await mountEditing(EditorJobPage, { path: `/editor/jobs/${JOB}` })
    expect(wrapper.html()).not.toContain('X-Amz-')
    await wrapper.find('[data-test="editing-clip-play-CLIP1"]').trigger('click')
    await flushPromises()
    expectScripted(wrapper.find('[data-test="editing-clip-video-CLIP1"]').element, () =>
      wrapper.html(),
    )
  })

  it("the agency's review: the player, and again when another ad's version is shown", async () => {
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'in_review' }))
    vi.mocked(editingApi.ads).mockResolvedValue(adsPage())
    vi.mocked(editingApi.review).mockResolvedValue(
      review({
        ads: [
          reviewAd({ versions: [reviewVersion({ thumbnail_url: THUMB })] }),
          reviewAd({
            id: 'AD2',
            position: 2,
            code: 'B',
            versions: [reviewVersion({ id: 'V2B', thumbnail_url: THUMB })],
          }),
        ],
      }),
    )
    const { wrapper } = await mountEditing(AgencyReviewPage, {
      role: 'agency_admin',
      path: `${WAVE}/editing/jobs/${JOB}/review`,
    })
    const video = (): Element => wrapper.find('[data-test="review-video"]').element
    expectScripted(video(), () => wrapper.html())
    const first = video()
    await wrapper.find('[data-test="review-ad-AD2"]').trigger('click')
    await flushPromises()
    expect(editingApi.play).toHaveBeenLastCalledWith('AGENCY', 'V2B')
    expect(video()).not.toBe(first)
    expectScripted(video(), () => wrapper.html())
  })

  it('no picture or player of these modules binds its address in a template', () => {
    const repo = resolve(__dirname, '../../../../..')
    const dirs = ['apps/main/src/modules/editing', 'packages/client-view/src/player'].map((d) =>
      resolve(repo, d),
    )
    const files = dirs.flatMap((dir) =>
      readdirSync(dir, { recursive: true, encoding: 'utf8' })
        .filter((f) => f.endsWith('.vue'))
        .map((f) => join(dir, f)),
    )
    const bound = /<(video|audio|source|img|v-img)\b[^>]*?\s(v-bind)?:(src|poster|srcset)=/
    expect('<video\n  ref="v"\n  :src="playing.url"\n/>').toMatch(bound) // control
    expect(files.length).toBeGreaterThan(30)
    expect(files.filter((f) => readFileSync(f, 'utf8').includes('<video')).length).toBe(6)
    expect(files.filter((f) => bound.test(readFileSync(f, 'utf8')))).toEqual([])
  })
})

describe('AdThumb', () => {
  const thumb = (url: string | null) =>
    mount(AdThumb, { props: { url, label: 'Ad 1' }, global: { stubs: { VIcon: true } } })

  it('draws the link on a canvas named for screen readers, at twice its size', async () => {
    const w = thumb(THUMB)
    await flushPromises()
    const c = w.get('canvas')
    expect(drawSignedImage).toHaveBeenCalledWith(c.element, THUMB)
    expect(w.get('[data-test="ad-thumb-image"]').attributes('data-drawn')).toBe('yes')
    expect([c.attributes('aria-label'), c.attributes('role')]).toEqual(['Ad 1', 'img'])
    expect([c.attributes('width'), c.attributes('height')]).toEqual(['144', '256'])
  })

  it('a new link is drawn on a new canvas, and a slow older picture changes nothing', async () => {
    let late: (ok: boolean) => void = () => undefined
    vi.mocked(drawSignedImage).mockReturnValueOnce(new Promise((r) => (late = r)))
    const w = thumb(THUMB)
    await nextTick()
    const first = w.get('canvas').element
    await w.setProps({ url: signed('t2.jpg') })
    await flushPromises()
    expect(w.get('canvas').element).not.toBe(first)
    late(false)
    await flushPromises()
    expect(w.get('[data-test="ad-thumb-image"]').attributes('data-drawn')).toBe('yes')
  })

  it('no link: the placeholder; a link again after a broken one: tried again', async () => {
    const w = thumb(null)
    expect(w.find('[data-test="ad-thumb-placeholder"]').exists()).toBe(true)
    expect(w.find('canvas').exists()).toBe(false)
    vi.mocked(drawSignedImage).mockResolvedValueOnce(false)
    await w.setProps({ url: THUMB })
    await flushPromises()
    expect(w.find('[data-test="ad-thumb-placeholder"]').exists()).toBe(true)
    await w.setProps({ url: signed('t2.jpg') })
    await flushPromises()
    expect(w.get('[data-test="ad-thumb-image"]').attributes('data-drawn')).toBe('yes')
  })
})
