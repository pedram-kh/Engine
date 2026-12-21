/**
 * PL-8 Session B — the portal's ad review screens (g to n): the Ads tab and its one-batch shortcut, the batch overview, the creator
 * folder, the player page (the portal's own decision panel, the three tabs, the conversation), Submit and its confirmation, Home's item
 * and the Library. The calls are faked at `adsApi`; the package's player components are the real ones, so the signed-link checks read
 * what a browser would really hold in its markup.
 */
import { ReviewPlayer } from '@catalyst/client-view/player'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

vi.mock('@/api/portalApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/portalApi')>('@/api/portalApi')
  return {
    ...actual,
    portalApi: { requestCode: vi.fn(), verifyCode: vi.fn(), me: vi.fn(), signOut: vi.fn() },
    loadWaves: vi.fn(async () => []),
    portalViewApi: vi.fn(() => ({ header: vi.fn(async () => null) })),
    homeApi: { load: vi.fn() },
  }
})
vi.mock('@/api/questionnaireApi', async () => {
  const actual =
    await vi.importActual<typeof import('@/api/questionnaireApi')>('@/api/questionnaireApi')
  return { ...actual, questionnaireApi: { load: vi.fn(async () => null) } }
})
vi.mock('@/api/adsApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/adsApi')>('@/api/adsApi')
  return {
    ...actual,
    adsApi: {
      batches: vi.fn(),
      overview: vi.fn(),
      folder: vi.fn(),
      item: vi.fn(),
      comments: vi.fn(),
      play: vi.fn(),
      repliesRead: vi.fn(async () => ({})),
      download: vi.fn(),
      addComment: vi.fn(),
      reply: vi.fn(),
      edit: vi.fn(),
      remove: vi.fn(),
      decide: vi.fn(),
      submit: vi.fn(),
      library: vi.fn(),
      libraryPlay: vi.fn(),
      libraryDownload: vi.fn(),
    },
  }
})
vi.mock('@/ads/portalPlayerApi', async () => {
  const actual =
    await vi.importActual<typeof import('@/ads/portalPlayerApi')>('@/ads/portalPlayerApi')
  return { ...actual, openDownload: vi.fn() }
})

import {
  AdsHttpError,
  adsApi,
  type AdBatchBlock,
  type AdBatchStatus,
  type AdCard,
  type AdComment,
  type AdItem,
  type AdOverview,
} from '@/api/adsApi'
import { homeApi, type PortalHome } from '@/api/portalApi'
import { openDownload } from '@/ads/portalPlayerApi'
import { lastSubmission } from '@/ads/submitted'
import { i18n } from '@/i18n'
import AdBatchPage from '@/pages/AdBatchPage.vue'
import AdFolderPage from '@/pages/AdFolderPage.vue'
import AdItemPage from '@/pages/AdItemPage.vue'
import AdSentPage from '@/pages/AdSentPage.vue'
import AdsPage from '@/pages/AdsPage.vue'
import HomePage from '@/pages/HomePage.vue'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const KEY = 'abcdefghjkmnpqrs'
const SIGNED = 'https://store.example.test/media/x?X-Amz-Signature=deadbeef'
const BATCH: AdBatchBlock = {
  id: 'b1',
  name: 'October hooks',
  note: 'Please look at the hooks first.',
  send_number: 1,
  sent_at: '2026-12-01T10:00:00Z',
  downloads_enabled: true,
  wave: { name: 'October' },
  from: { name: 'Studio North' },
}
const overview = (over: Partial<AdOverview> = {}): AdOverview => ({
  batch: BATCH,
  creators: [
    {
      id: 'c1',
      name: 'Mia Creator',
      market: { code: 'DE', name: 'Germany' },
      item_count: 2,
      decided_count: 1,
    },
  ],
  counts: { items: 2, approved: 1, changes_requested: 0, not_reviewed: 1, earlier: 0 },
  submitted: false,
  can_submit: false,
  downloads: [],
  ...over,
})
/** Two creators: the batch page shows its folders (one creator opens that creator's ads, R.6.13). */
const twoCreators = (over: Partial<AdOverview> = {}): AdOverview =>
  overview({
    creators: [
      ...overview().creators,
      { id: 'c2', name: 'Noa Creator', market: null, item_count: 1, decided_count: 0 },
    ],
    counts: { items: 3, approved: 1, changes_requested: 0, not_reviewed: 2, earlier: 0 },
    ...over,
  })
const card = (over: Partial<AdCard> = {}): AdCard => ({
  id: 'i1',
  label: 'Hook A · 15s',
  send_number: 1,
  live: true,
  version: { number: 2, duration_ms: 15000 },
  thumbnail_url: SIGNED,
  sent_at: '2026-12-01T10:00:00Z',
  comment_count: 1,
  draft: null,
  downloads_enabled: true,
  in_sending: true,
  decision: null,
  downloadable: false,
  ...over,
})
const item = (over: Partial<AdItem> = {}): AdItem => ({
  ...card(),
  batch: BATCH,
  creator: { id: 'c1', name: 'Mia Creator', market: { code: 'DE', name: 'Germany' } },
  details: { duration_ms: 15000, width: 1080, height: 1920, container: 'mp4' },
  script: {
    languages: ['en', 'de'],
    // The API's shape (ClientAdHookChangeTest reads data.script.hook.texts.audio.en): spoken and on-screen words by language;
    // an empty part arrives as [] from PHP.
    hook: {
      letter: 'A',
      texts: { audio: { en: 'Stop scrolling', de: 'Hör auf zu scrollen' }, overlay: [] },
    },
    lines: [{ texts: { en: 'Line one', de: 'Zeile eins' } }],
  },
  history: [],
  live_item: null,
  ...over,
})
const row = { edited_at: null, created_at: '2026-12-02T09:00:00Z', removed: false }
const comments = (): AdComment[] => [
  {
    ...row,
    id: 'k1',
    body: 'The logo is too small here',
    draft: true,
    author: { kind: 'client', name: 'Ana Client' },
    mine: true,
    can: { edit: true, delete: true, reply: true },
    at_ms: 4200,
    drawing: null,
    replies: [
      {
        ...row,
        id: 'r1',
        body: 'We will fix it',
        draft: false,
        author: { kind: 'agency', name: 'Sam · Studio North' },
        mine: false,
        can: { edit: false, delete: false, reply: false },
      },
    ],
  },
]

async function mountAt(
  component: object,
  name: string,
  params: Record<string, string> = {},
  query: Record<string, string> = {},
): Promise<{ w: ReturnType<typeof mount>; router: Router }> {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/b/:key', name: 'sign-in', component: page },
      { path: '/b/:key/home', name: 'home', component: page },
      { path: '/b/:key/team', name: 'team', component: page },
      { path: '/b/:key/files', name: 'files', component: page },
      { path: '/b/:key/questionnaire/:section?', name: 'questionnaire', component: page },
      { path: '/b/:key/w/:wave', name: 'wave', component: page },
      { path: '/b/:key/ads', name: 'ads', component: page },
      { path: '/b/:key/ads/:batch', name: 'ads-batch', component: page },
      { path: '/b/:key/ads/:batch/c/:creator', name: 'ads-folder', component: page },
      { path: '/b/:key/ads/:batch/i/:item', name: 'ads-item', component: page },
      { path: '/b/:key/ads/:batch/sent', name: 'ads-sent', component: page },
      { path: '/:pathMatch(.*)*', name: 'unavailable', component: page },
    ],
  })
  await router.push({ name, params: { key: KEY, ...params }, query })
  await router.isReady()
  const w = mount(component, {
    global: { plugins: [i18n, router, createVuetify({ components, directives })] },
    attachTo: document.body,
  })
  await settle()
  return { w, router }
}
/** The pages chain several reads and a navigation: a few rounds of the queue let them all finish. */
async function settle(): Promise<void> {
  for (let i = 0; i < 6; i++) await flushPromises()
}
/** Phone or computer width for the player page (drawing is offered on a computer only). */
let wide = true
function stubWidth(): void {
  Object.defineProperty(window, 'matchMedia', {
    configurable: true,
    writable: true,
    value: (query: string) => ({
      matches: wide,
      media: query,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
    }),
  })
}
const q = (sel: string): HTMLElement | null => document.body.querySelector<HTMLElement>(sel)
const text = (sel: string): string => q(sel)?.textContent?.replace(/\s+/g, ' ').trim() ?? ''

beforeEach(() => {
  vi.clearAllMocks()
  resetWaves()
  session.person = {
    id: 'p1',
    name: 'Ana Client',
    email: 'ana@client.example.test',
    brandName: 'Acme',
    portalKey: KEY,
  }
  session.onboarding = null
  session.adReview = true
  lastSubmission.batch = null
  lastSubmission.submission = null
  vi.mocked(adsApi.library).mockResolvedValue({ items: [] })
  vi.mocked(adsApi.overview).mockResolvedValue(overview())
  vi.mocked(adsApi.play).mockResolvedValue({ url: SIGNED, expires_in: 300 })
})
afterEach(() => {
  session.adReview = false
  document.body.innerHTML = ''
})

describe('g. the Ads tab', () => {
  const batchRow = (id: string, status: AdBatchStatus = 'to_review') => ({
    id,
    status,
    name: `Batch ${id}`,
    wave: { name: 'October' },
    sent_at: '2026-12-01T10:00:00Z',
    send_number: 1,
    item_count: 4,
    creator_count: 2,
  })

  it('one batch opens it directly', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({ batches: [batchRow('b1')] })
    const { router, w } = await mountAt(AdsPage, 'ads')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-batch'))
    await vi.waitFor(() => expect(router.currentRoute.value.params['batch']).toBe('b1'))
    w.unmount()
  })

  it('one batch with ?all=1 (back from the batch on purpose): the list; the Library is its own tab, read when opened (R.6.16)', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({ batches: [batchRow('b1')] })
    const { router, w } = await mountAt(AdsPage, 'ads', {}, { all: '1' })
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads'))
    expect(q('[data-test="ads-batch-b1"]')).not.toBeNull()
    expect(q('[data-test="ads-library"]')).toBeNull()
    expect(adsApi.library).not.toHaveBeenCalled()
    q('[data-test="ads-tab-library"]')?.click()
    await vi.waitFor(() => expect(q('[data-test="ads-library"]')).not.toBeNull())
    expect(adsApi.library).toHaveBeenCalledTimes(1)
    expect(router.currentRoute.value.query['tab']).toBe('library')
    w.unmount()
  })

  it('PL-8X R.X.12: three headings with their counts, the last two folded; opened, each batch says where it stands (R.6.10)', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({
      batches: [
        batchRow('b1', 'to_review'),
        batchRow('b2', 'new_version'),
        batchRow('b3', 'feedback_sent'),
        batchRow('b4', 'approved'),
      ],
    })
    const { w } = await mountAt(AdsPage, 'ads')
    const words = () =>
      [...document.body.querySelectorAll('[data-test^="ads-batch-status-"]')].map((e) =>
        e.textContent?.trim(),
      )
    const fold = (g: string) => q(`[data-test="ads-group-fold-${g}"]`)
    expect(
      ['review', 'agency', 'approved'].map((g) => [
        text(`[data-test="ads-group-fold-${g}"]`)
          .replace(/\s*\d+$/, '')
          .trim(),
        text(`[data-test="ads-group-count-${g}"]`).trim(),
        fold(g)?.getAttribute('aria-expanded'),
      ]),
    ).toEqual([
      ['To review', '2', 'true'],
      ['With your agency', '1', 'false'],
      ['Approved', '1', 'false'],
    ])
    expect(words()).toEqual(['To review', 'New version to review'])
    fold('agency')?.click()
    fold('approved')?.click()
    await settle()
    expect(words()).toEqual(['To review', 'New version to review', 'Feedback sent', 'Approved'])
    expect(q('[data-test="ads-group-none"]')).toBeNull()
    w.unmount()
  })

  it('PL-8X R.X.12: nothing to review: the line says so and the other headings keep their counts', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({
      batches: [batchRow('b1', 'approved'), batchRow('b2', 'approved')],
    })
    const { w } = await mountAt(AdsPage, 'ads')
    expect(text('[data-test="ads-group-none"]')).toBe('Nothing to review right now.')
    expect(text('[data-test="ads-group-count-approved"]').trim()).toBe('2')
    w.unmount()
  })

  it('two batches: both listed; Open goes to that batch', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({ batches: [batchRow('b1'), batchRow('b2')] })
    const { router, w } = await mountAt(AdsPage, 'ads')
    expect(q('[data-test="ads-batch-b1"]')).not.toBeNull()
    q('[data-test="ads-batch-open-b2"]')?.click()
    await settle()
    await vi.waitFor(() => expect(router.currentRoute.value.params['batch']).toBe('b2'))
    w.unmount()
  })

  it('no batch: the empty line; a failed read: the error with Try again, which reads again', async () => {
    vi.mocked(adsApi.batches).mockResolvedValueOnce({ batches: [] })
    let m = await mountAt(AdsPage, 'ads')
    expect(q('[data-test="ads-empty"]')).not.toBeNull()
    m.w.unmount()
    vi.mocked(adsApi.batches).mockRejectedValueOnce(new AdsHttpError(500))
    m = await mountAt(AdsPage, 'ads')
    expect(q('[data-test="ads-error"]')).not.toBeNull()
    vi.mocked(adsApi.batches).mockResolvedValueOnce({ batches: [] })
    q('[data-test="ads-retry"]')?.click()
    await settle()
    expect(q('[data-test="ads-empty"]')).not.toBeNull()
    m.w.unmount()
  })
})

describe('h. the batch overview and k. Submit', () => {
  beforeEach(() => {
    vi.mocked(adsApi.overview).mockResolvedValue(twoCreators())
  })

  it('R.6.13: a batch with one creator opens that creator’s ads, with no folder grid in between', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(overview())
    const { router, w } = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-folder'))
    expect(router.currentRoute.value.params['creator']).toBe('c1')
    expect(q('[data-test="ads-folders"]')).toBeNull()
    w.unmount()
  })

  it('R.6.15: "Download N approved ads" on the batch page once the server lists them; none before', async () => {
    let m = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(q('[data-test="ads-folders"]')).not.toBeNull()
    expect(q('[data-test="ads-approved-download"]')).toBeNull()
    m.w.unmount()
    vi.mocked(adsApi.download).mockResolvedValue({ url: SIGNED, expires_in: 60 })
    vi.mocked(adsApi.overview).mockResolvedValue(
      twoCreators({ submitted: true, downloads: [{ id: 'i1', label: 'Hook A' }] }),
    )
    m = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(text('[data-test="ads-approved-download"]')).toContain('Download 1 approved ad')
    q('[data-test="ads-approved-download"]')?.click()
    await settle()
    expect(adsApi.download).toHaveBeenCalledWith('i1')
    expect(openDownload).toHaveBeenCalledTimes(1)
    expect(text('[data-test="ads-approved-progress"]')).toContain('1 ad downloaded')
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
    m.w.unmount()
  })

  it('the folders carry the creator, the market code and how many were reviewed; the note is shown', async () => {
    const { w } = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(text('[data-test="ads-batch-title"]')).toBe('October hooks')
    // Each count takes its own plural form (the first browser run read "3 ads from 1 creators").
    expect(text('[data-test="ads-batch-sub"]')).toContain(
      '3 ads from 2 creators · sent by Studio North',
    )
    expect(text('[data-test="ads-batch-note"]')).toContain('Please look at the hooks first.')
    expect(text('[data-test="ads-folder-c1"]')).toContain('Mia Creator')
    expect(text('[data-test="ads-folder-c1"]')).toContain('DE')
    expect(text('[data-test="ads-folder-state-c1"]')).toContain('1 of 2 reviewed')
    w.unmount()
  })

  it('Submit is closed until every ad is decided (can_submit false), open when it is true', async () => {
    let m = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(q('[data-test="ads-submit-open"]')?.hasAttribute('disabled')).toBe(true)
    m.w.unmount()
    vi.mocked(adsApi.overview).mockResolvedValue(twoCreators({ can_submit: true }))
    m = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(q('[data-test="ads-submit-open"]')?.hasAttribute('disabled')).toBe(false)
    expect(text('[data-test="ads-submit-open"]')).toContain('Submit feedback to Studio North')
    m.w.unmount()
  })

  it('Submit sends the sending number with one request id, then opens the confirmation', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(twoCreators({ can_submit: true }))
    vi.mocked(adsApi.submit).mockResolvedValue({
      submission: {
        id: 's1',
        send_number: 1,
        submitted_at: '2026-12-03T10:00:00Z',
        counts: { approved: 2, changes_requested: 0, comments: 3 },
      },
      created: true,
    })
    const { router, w } = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    q('[data-test="ads-submit-open"]')?.click()
    await settle()
    expect(q('[data-test="ads-submit-dialog"]')).not.toBeNull()
    q('[data-test="ads-submit-send"]')?.click()
    await settle()
    expect(adsApi.submit).toHaveBeenCalledTimes(1)
    const [batch, sendNumber, requestId] = vi.mocked(adsApi.submit).mock.calls[0] ?? []
    expect([batch, sendNumber]).toEqual(['b1', 1])
    expect(requestId).toMatch(/^[0-9a-f-]{36}$/)
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-sent'))
    expect(lastSubmission.submission?.counts.comments).toBe(3)
    w.unmount()
  })

  it('a refused Submit (newer versions sent) says so and keeps the same request id for the retry', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(twoCreators({ can_submit: true }))
    vi.mocked(adsApi.submit).mockRejectedValue(new AdsHttpError(409, 'submit.stale'))
    const { router, w } = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    q('[data-test="ads-submit-open"]')?.click()
    await settle()
    q('[data-test="ads-submit-send"]')?.click()
    await settle()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-batch'))
    expect(text('[data-test="ads-submit-error"]')).toContain('Your agency sent newer versions')
    q('[data-test="ads-submit-send"]')?.click()
    await settle()
    const ids = vi.mocked(adsApi.submit).mock.calls.map((c) => c[2])
    expect(ids).toHaveLength(2)
    expect(ids[0]).toBe(ids[1])
    w.unmount()
  })

  it('submitted: the footer says sent and Submit is gone', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(twoCreators({ submitted: true }))
    const { w } = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(q('[data-test="ads-footer-sent"]')).not.toBeNull()
    expect(q('[data-test="ads-submit-open"]')).toBeNull()
    w.unmount()
  })

  it('a batch the brand no longer sees (404) is the "no longer available" state, not an error', async () => {
    vi.mocked(adsApi.overview).mockRejectedValue(new AdsHttpError(404))
    const { w } = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(q('[data-test="ads-batch-gone"]')).not.toBeNull()
    expect(q('[data-test="ads-batch-error"]')).toBeNull()
    w.unmount()
  })
})

describe('i. the creator folder', () => {
  beforeEach(() => {
    vi.mocked(adsApi.folder).mockResolvedValue({
      batch: BATCH,
      creator: { id: 'c1', name: 'Mia Creator', market: { code: 'DE', name: 'Germany' } },
      items: [card(), card({ id: 'i2', label: 'Hook B · 15s', downloadable: true })],
    })
  })

  it('each card shows its label (never a file name); Download only on the downloadable one', async () => {
    const { w } = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    expect(text('[data-test="ads-card-label-i1"]')).toContain('Hook A · 15s')
    expect(q('[data-test="ads-card-download-i1"]')).toBeNull()
    expect(q('[data-test="ads-card-download-i2"]')).not.toBeNull()
    expect(document.body.innerHTML).not.toMatch(/\.mp4|\.mov/)
    w.unmount()
  })

  it('R.6.12: the date is whole and stands apart from the (shortened) agency name', async () => {
    const { w } = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    expect(text('[data-test="ads-card-date-i1"]')).toBe('· Dec 1')
    expect(text('[data-test="ads-card-date-i1"]')).not.toContain('Studio')
    expect(text('[data-test="ads-card-i1"]')).toContain('Studio North')
    w.unmount()
  })

  it('R.6.13 and R.6.15: alone in its batch, the folder carries the note and the downloads; with another creator it does not', async () => {
    const downloads = [{ id: 'i2', label: 'Hook B' }]
    vi.mocked(adsApi.overview).mockResolvedValue(overview({ submitted: true, downloads }))
    let m = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    expect(text('[data-test="ads-folder-note"]')).toContain('Please look at the hooks first.')
    expect(q('[data-test="ads-approved-download"]')).not.toBeNull()
    expect(q('[data-test="ads-folder-back"]')?.getAttribute('href')).toContain('/ads?all=1')
    m.w.unmount()
    vi.mocked(adsApi.overview).mockResolvedValue(twoCreators({ submitted: true, downloads }))
    m = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    expect(q('[data-test="ads-card-i1"]')).not.toBeNull()
    expect(q('[data-test="ads-folder-note"]')).toBeNull()
    expect(q('[data-test="ads-approved-download"]')).toBeNull()
    expect(q('[data-test="ads-folder-back"]')?.getAttribute('href')).toContain('/ads/b1')
    m.w.unmount()
  })

  it('the signed thumbnail link is never in the page markup', async () => {
    const { w } = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    expect(q('[data-test="ads-card-i1"]')).not.toBeNull()
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
    expect(document.body.innerHTML).not.toContain('store.example.test')
    w.unmount()
  })

  it('Download asks for one signed link and hands it to the download, not to the page', async () => {
    vi.mocked(adsApi.download).mockResolvedValue({ url: SIGNED, expires_in: 60 })
    const { w } = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    q('[data-test="ads-card-download-i2"]')?.click()
    await settle()
    expect(adsApi.download).toHaveBeenCalledWith('i2')
    expect(openDownload).toHaveBeenCalledWith(SIGNED)
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
    w.unmount()
  })
})

describe('j. the player page', () => {
  beforeEach(() => {
    wide = true
    stubWidth()
    vi.mocked(adsApi.item).mockResolvedValue(item())
    vi.mocked(adsApi.comments).mockResolvedValue({ comments: comments() })
  })

  it('three tabs: Comments, Script, Details', async () => {
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(text('[data-test="ads-item-tab-comments"]')).toContain('Comments')
    expect(text('[data-test="ads-item-tab-script"]')).toContain('Script')
    expect(text('[data-test="ads-item-tab-details"]')).toContain('Details')
    expect(document.body.querySelectorAll('[data-test^="ads-item-tab-"]')).toHaveLength(3)
    w.unmount()
  })

  it('one list: the brand person by name with "Not sent yet" on a draft, the agency reply as "first name · agency"', async () => {
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(text('[data-test="ads-comment-k1"]')).toContain('Ana Client')
    expect(q('[data-test="ads-comment-draft-k1"]')?.textContent).toContain('Not sent yet')
    expect(text('[data-test="ads-reply-r1"]')).toContain('Sam · Studio North')
    w.unmount()
  })

  it('Details is client-safe: exactly label, creator, market, hook, version, length and when sent', async () => {
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    q('[data-test="ads-item-tab-details"]')?.click()
    await settle()
    const rows = [...document.body.querySelectorAll('[data-test^="ads-item-detail-"]')].map((e) =>
      e.getAttribute('data-test'),
    )
    expect(rows.sort()).toEqual(
      ['label', 'creator', 'market', 'hook', 'version', 'length', 'sent']
        .map((r) => `ads-item-detail-${r}`)
        .sort(),
    )
    expect(text('[data-test="ads-item-detail-market"]')).toContain('Germany')
    expect(text('[data-test="ads-item-detail-sent"]')).toContain('Studio North')
    expect(text('[data-test="ads-item-panel-details"]')).not.toMatch(/mp4|1080|editor/i)
    w.unmount()
  })

  it('Script shows the hook and the lines of the sent video, in both languages', async () => {
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    q('[data-test="ads-item-tab-script"]')?.click()
    await settle()
    expect(text('[data-test="ads-item-panel-script"]')).toContain('Stop scrolling')
    expect(text('[data-test="ads-item-panel-script"]')).toContain('Hör auf zu scrollen')
    expect(text('[data-test="ads-item-panel-script"]')).toContain('Line one')
    // The spoken part is labelled; an empty on-screen part draws no label.
    expect(q('[data-test="ads-item-script-hook-audio"]')).not.toBeNull()
    expect(q('[data-test="ads-item-script-hook-overlay"]')).toBeNull()
    // Details quotes the spoken hook.
    q('[data-test="ads-item-tab-details"]')?.click()
    await settle()
    expect(text('[data-test="ads-item-detail-hook"]')).toContain('“Stop scrolling”')
    w.unmount()
  })

  it('Script shows the on-screen words with their own label when the hook has them', async () => {
    vi.mocked(adsApi.item).mockResolvedValueOnce({
      ...item(),
      script: {
        languages: ['en'],
        hook: { letter: 'A', texts: { audio: [], overlay: { en: 'FREE DELIVERY' } } },
        lines: [],
      },
    })
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    q('[data-test="ads-item-tab-script"]')?.click()
    await settle()
    expect(q('[data-test="ads-item-script-hook-overlay"]')).not.toBeNull()
    expect(q('[data-test="ads-item-script-hook-audio"]')).toBeNull()
    expect(text('[data-test="ads-item-panel-script"]')).toContain('FREE DELIVERY')
    w.unmount()
  })

  it('the decision panel: Approve sends approved with no note and revision 0', async () => {
    vi.mocked(adsApi.decide).mockResolvedValue({ draft: null })
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(text('[data-test="ads-decision-line"]')).toContain('Approve this ad, or ask for changes')
    q('[data-test="ads-decision-approve"]')?.click()
    await settle()
    expect(adsApi.decide).toHaveBeenLastCalledWith('i1', 'approved', null, 0)
    w.unmount()
  })

  it('with "Request changes" saved: the note field, Save sends the note on that draft\'s revision, Clear sends null', async () => {
    vi.mocked(adsApi.decide).mockResolvedValue({ draft: null })
    vi.mocked(adsApi.item).mockResolvedValue(
      item({
        draft: {
          decision: 'changes_requested',
          note: null,
          revision: 3,
          decided_at: '2026-12-02T09:00:00Z',
          by: { name: 'Ana Client' },
        },
      }),
    )
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(text('[data-test="ads-decision-line"]')).toContain(
      'Changes requested. 1 comment goes to the team',
    )
    // R.6.14: who set the shared draft, and when.
    expect(text('[data-test="ads-draft-by"]')).toMatch(/^Set by Ana Client · Dec 2, \d/)
    const note = q('[data-test="ads-decision-note"] textarea') as HTMLTextAreaElement | null
    expect(note).not.toBeNull()
    if (note) {
      note.value = 'Make the logo bigger'
      note.dispatchEvent(new Event('input'))
    }
    await settle()
    q('[data-test="ads-decision-note-save"]')?.click()
    await settle()
    expect(adsApi.decide).toHaveBeenLastCalledWith(
      'i1',
      'changes_requested',
      'Make the logo bigger',
      3,
    )
    q('[data-test="ads-decision-clear"]')?.click()
    await settle()
    expect(adsApi.decide).toHaveBeenLastCalledWith('i1', null, null, 3)
    w.unmount()
  })

  it('R.6.14: a colleague’s draft shows their name and their note before it is changed; no draft shows neither', async () => {
    let m = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(q('[data-test="ads-decision"]')).not.toBeNull()
    expect(q('[data-test="ads-draft-by"]')).toBeNull()
    m.w.unmount()
    vi.mocked(adsApi.item).mockResolvedValue(
      item({
        draft: {
          decision: 'changes_requested',
          note: 'Make the logo bigger',
          revision: 1,
          decided_at: '2026-12-02T09:00:00Z',
          by: { name: 'Ben Client' },
        },
      }),
    )
    m = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(text('[data-test="ads-draft-by"]')).toContain('Set by Ben Client · ')
    expect(text('[data-test="ads-draft-note"]')).toContain('Make the logo bigger')
    expect(q('[data-test="ads-decision-note"]')).toBeNull()
    q('[data-test="ads-decision-note-edit"]')?.click()
    await settle()
    const note = q('[data-test="ads-decision-note"] textarea') as HTMLTextAreaElement | null
    expect(note?.value).toBe('Make the logo bigger')
    m.w.unmount()
  })

  it('R.6.11: the creator’s ads across the top with each one’s decision; pressing one opens it', async () => {
    const by = { name: 'Ana Client' }
    vi.mocked(adsApi.folder).mockResolvedValue({
      batch: BATCH,
      creator: { id: 'c1', name: 'Mia Creator', market: null },
      items: [
        card({ label: 'Hook A' }),
        card({
          id: 'i2',
          label: 'Hook B',
          draft: {
            decision: 'approved',
            note: null,
            revision: 1,
            decided_at: '2026-12-02T09:00:00Z',
            by,
          },
        }),
      ],
    })
    const { router, w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(text('[data-test="ads-item-strip-i1"]')).toContain('Hook A')
    expect(q('[data-test="ads-item-strip-i1"]')?.getAttribute('aria-current')).toBe('true')
    expect(text('[data-test="ads-item-strip-i2"]')).toContain('Hook B')
    expect(text('[data-test="ads-item-strip-i2"]')).toContain('Approved')
    // An unsent drawing belongs to the ad it was drawn on: it is there before the press, and gone on the next ad.
    const player = w.findComponent(ReviewPlayer)
    const shape = {
      type: 'arrow',
      color: 'red',
      width: 3,
      points: [
        [0.1, 0.1],
        [0.5, 0.5],
      ],
    }
    player.vm.$emit('add-shape', shape)
    await settle()
    expect(player.props('draft')).toEqual([shape])
    vi.mocked(adsApi.item).mockResolvedValue(item({ id: 'i2', label: 'Hook B' }))
    q('[data-test="ads-item-strip-i2"]')?.click()
    await settle()
    await vi.waitFor(() => expect(router.currentRoute.value.params['item']).toBe('i2'))
    await vi.waitFor(() => expect(adsApi.item).toHaveBeenLastCalledWith('i2'))
    expect(adsApi.play).toHaveBeenLastCalledWith('i2')
    expect(w.findComponent(ReviewPlayer).props('draft')).toEqual([])
    w.unmount()
  })

  it('drawing is offered on a computer and hidden at phone width, with a line saying why', async () => {
    let m = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(q('[data-test="ads-item-draw-phone"]')).toBeNull()
    m.w.unmount()
    wide = false
    stubWidth()
    m = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(q('[data-test="ads-item-draw-phone"]')).not.toBeNull()
    m.w.unmount()
  })

  it('a refused decision (needs a note or a comment) is said in the panel', async () => {
    vi.mocked(adsApi.decide).mockRejectedValue(
      new AdsHttpError(422, 'decision.needs_note_or_comment'),
    )
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    q('[data-test="ads-decision-changes"]')?.click()
    await settle()
    expect(text('[data-test="ads-decision-error"]')).toContain('Add a note or a comment')
    w.unmount()
  })

  it('after Submit the panel reads the decision sent, comments are closed, nothing can be decided', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(overview({ submitted: true }))
    vi.mocked(adsApi.item).mockResolvedValue(item({ decision: 'approved' }))
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(q('[data-test="ads-decision-approve"]')).toBeNull()
    expect(text('[data-test="ads-decision-line"]')).toContain('This decision has been sent.')
    expect(q('[data-test="ads-item-comments-closed"]')).not.toBeNull()
    w.unmount()
  })

  it('an older version: the note links to the newer one', async () => {
    vi.mocked(adsApi.item).mockResolvedValue(item({ live: false, live_item: 'i9' }))
    const { router, w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(q('[data-test="ads-item-newer"]')).not.toBeNull()
    q('[data-test="ads-item-newer"] button')?.click()
    await settle()
    await vi.waitFor(() => expect(router.currentRoute.value.params['item']).toBe('i9'))
    w.unmount()
  })

  it('the signed play link leaves the page markup once the browser has started loading it', async () => {
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    expect(adsApi.play).toHaveBeenCalledWith('i1')
    // jsdom loads no media: fire what a browser fires once it has chosen the link (the real browser: the Playwright spec).
    document.body.querySelector('video')?.dispatchEvent(new Event('loadstart'))
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
    w.unmount()
  })

  it('names check: the player page never shows a file name or an editor', async () => {
    const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
    for (const tab of ['comments', 'script', 'details']) {
      q(`[data-test="ads-item-tab-${tab}"]`)?.click()
      await settle()
      expect(document.body.textContent ?? '').not.toMatch(/\.mp4|\.mov|editor/i)
    }
    w.unmount()
  })
})

describe('k. the confirmation page', () => {
  beforeEach(() => {
    vi.mocked(adsApi.overview).mockResolvedValue(overview({ submitted: true }))
    vi.mocked(adsApi.folder).mockResolvedValue({
      batch: BATCH,
      creator: { id: 'c1', name: 'Mia Creator', market: null },
      items: [
        card({ id: 'i1', decision: 'approved', downloadable: true }),
        card({ id: 'i2', decision: 'approved', downloadable: true }),
        card({ id: 'i3', decision: 'changes_requested' }),
      ],
    })
  })

  it('thanks the person by first name, with the counts of the Submit; "What happens next" has no date', async () => {
    lastSubmission.batch = 'b1'
    lastSubmission.submission = {
      id: 's1',
      send_number: 1,
      submitted_at: '2026-12-03T10:00:00Z',
      counts: { approved: 2, changes_requested: 1, comments: 4 },
    }
    const { w } = await mountAt(AdSentPage, 'ads-sent', { batch: 'b1' })
    expect(text('[data-test="ads-sent-title"]')).toBe('Thanks Ana — feedback sent')
    expect(text('[data-test="ads-sent-counts"]')).toContain('2 approved')
    expect(text('[data-test="ads-sent-counts"]')).toContain('1 change requested')
    expect(text('[data-test="ads-sent-counts"]')).toContain('4 comments')
    expect(text('[data-test="ads-sent-next"]')).not.toMatch(/\d{1,2} (Dec|December)|2026|\d+:\d\d/)
    w.unmount()
  })

  it('after a reload (no Submit in memory) the counts come from the folders and the comment count is left out', async () => {
    const { w } = await mountAt(AdSentPage, 'ads-sent', { batch: 'b1' })
    expect(text('[data-test="ads-sent-counts"]')).toContain('2 approved')
    expect(text('[data-test="ads-sent-counts"]')).not.toContain('comment')
    w.unmount()
  })

  it('Download <n> approved ads fetches one link after another with a progress line', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    vi.mocked(adsApi.download).mockResolvedValue({ url: SIGNED, expires_in: 60 })
    const { w } = await mountAt(AdSentPage, 'ads-sent', { batch: 'b1' })
    expect(text('[data-test="ads-sent-download"]')).toContain('Download 2 approved ads')
    q('[data-test="ads-sent-download"]')?.click()
    await settle()
    expect(text('[data-test="ads-sent-progress"]')).toContain('Downloading 2 of 2')
    expect(adsApi.download).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(1300)
    await settle()
    expect(adsApi.download).toHaveBeenCalledTimes(2)
    await vi.advanceTimersByTimeAsync(1300)
    await settle()
    expect(text('[data-test="ads-sent-progress"]')).toContain('2 ads downloaded.')
    expect(openDownload).toHaveBeenCalledTimes(2)
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
    vi.useRealTimers()
    w.unmount()
  })

  it('no downloadable ad: no Download button', async () => {
    vi.mocked(adsApi.folder).mockResolvedValue({
      batch: BATCH,
      creator: { id: 'c1', name: 'Mia Creator', market: null },
      items: [card({ decision: 'approved' })],
    })
    const { w } = await mountAt(AdSentPage, 'ads-sent', { batch: 'b1' })
    expect(q('[data-test="ads-sent"]')).not.toBeNull()
    expect(q('[data-test="ads-sent-download"]')).toBeNull()
    w.unmount()
  })

  it('not submitted yet: back to the batch', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(overview({ submitted: false }))
    const { router, w } = await mountAt(AdSentPage, 'ads-sent', { batch: 'b1' })
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-batch'))
    w.unmount()
  })
})

describe('l. Home: what needs you', () => {
  const home = (): PortalHome => ({
    questionnaire: { state: 'unsent', answered: 0, total: 0, submitted_at: null },
    waves: [],
    awaiting_total: 0,
    requests: [],
    kickoff_url: null,
  })

  it('a batch waiting for review is an item with Review, which opens the batch', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({
      batches: [
        {
          status: 'to_review',
          id: 'b1',
          name: 'October hooks',
          wave: { name: null },
          sent_at: '',
          send_number: 1,
          item_count: 2,
          creator_count: 1,
        },
      ],
    })
    const { router, w } = await mountAt(HomePage, 'home')
    expect(text('[data-test="home-need-ads-b1"]')).toContain('Review 2 ads in October hooks')
    q('[data-test="home-need-ads-b1"] [data-test="home-need-open"]')?.click()
    await settle()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-batch'))
    w.unmount()
  })

  it('after Send again Home asks for the ads of the current sending only, not the whole batch (R.5.21: a to-do, not a total)', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(
      overview({
        counts: { items: 3, approved: 2, changes_requested: 0, not_reviewed: 1, earlier: 2 },
      }),
    )
    vi.mocked(adsApi.batches).mockResolvedValue({
      batches: [
        {
          id: 'b1',
          name: 'October hooks',
          wave: { name: null },
          sent_at: '',
          status: 'new_version',
          send_number: 2,
          item_count: 3,
          creator_count: 1,
        },
      ],
    })
    const { w } = await mountAt(HomePage, 'home')
    expect(text('[data-test="home-need-ads-b1"]')).toContain('Review 1 ad in October hooks')
    w.unmount()
  })

  it.each([
    [3, 3, false],
    [5, 3, true],
  ])(
    'PL-8X R.X.11: %i batches to review: %i cards, "Show all" %s; a press shows every one',
    async (n, shown, more) => {
      vi.mocked(adsApi.batches).mockResolvedValue({
        batches: Array.from({ length: n }, (_, i) => ({
          status: 'to_review' as const,
          id: `b${i + 1}`,
          name: `Batch ${i + 1}`,
          wave: { name: null },
          sent_at: '',
          send_number: 1,
          item_count: 2,
          creator_count: 1,
        })),
      })
      const { w } = await mountAt(HomePage, 'home')
      const cards = () => document.body.querySelectorAll('[data-test^="home-need-ads-"]').length
      expect(cards()).toBe(shown)
      const all = q('[data-test="home-needs-all"]')
      expect(all !== null).toBe(more)
      if (more) {
        expect(all?.textContent?.trim()).toBe(`Show all ${n}`)
        all?.click()
        await settle()
        expect(cards()).toBe(n)
        expect(q('[data-test="home-needs-all"]')).toBeNull()
      }
      w.unmount()
    },
  )

  it('a submitted batch is not an item', async () => {
    vi.mocked(adsApi.overview).mockResolvedValue(overview({ submitted: true }))
    vi.mocked(adsApi.batches).mockResolvedValue({
      batches: [
        {
          status: 'feedback_sent',
          id: 'b1',
          name: 'October hooks',
          wave: { name: null },
          sent_at: '',
          send_number: 1,
          item_count: 2,
          creator_count: 1,
        },
      ],
    })
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(home())
    const { w } = await mountAt(HomePage, 'home')
    expect(q('[data-test="home-need-ads-b1"]')).toBeNull()
    w.unmount()
  })

  it('ad review off: Home asks for no ad batch', async () => {
    session.adReview = false
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(home())
    const { w } = await mountAt(HomePage, 'home')
    expect(adsApi.batches).not.toHaveBeenCalled()
    expect(q('[data-test^="home-need-ads-"]')).toBeNull()
    w.unmount()
  })
})

describe('m. the Library', () => {
  it('the approved ads with a wave filter; Download only where downloadable; no signed link in the markup', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({ batches: [] })
    vi.mocked(adsApi.library).mockResolvedValue({
      items: [
        {
          id: 'l1',
          label: 'Hook A · 15s',
          wave: { id: 'w1', name: 'October' },
          creator: { id: 's1', name: 'Mia Creator' },
          version: { number: 2, duration_ms: 15000 },
          thumbnail_url: SIGNED,
          approved_in: { batch: { id: 'b1', name: 'October hooks' } },
          downloadable: true,
        },
        {
          id: 'l2',
          label: 'Hook B · 15s',
          wave: { id: 'w2', name: 'November' },
          creator: { id: 's2', name: 'Mia Creator' },
          version: { number: 1, duration_ms: 15000 },
          thumbnail_url: null,
          approved_in: { batch: { id: 'b2', name: 'November hooks' } },
          downloadable: false,
        },
      ],
    })
    const { w } = await mountAt(AdsPage, 'ads', {}, { tab: 'library' })
    expect(adsApi.batches).not.toHaveBeenCalled()
    // R.6.16: the headings name wave and creator, the card only the hook and version; "Download all" where downloads are on,
    // the plain sentence where they are off; the count.
    expect(text('[data-test="ads-library-count"]')).toContain('2')
    expect(text('[data-test="ads-library-wave-w1"]')).toContain('October')
    expect(text('[data-test="ads-library-item-l1"]')).not.toContain('Mia Creator')
    expect(text('[data-test="ads-library-all-wave-w1"]')).toContain('Download all (1)')
    // PL-8X R.X.8: one creator in the wave: the wave's button only. The newest wave is open, the other folded with its count.
    expect(q('[data-test="ads-library-all-creator-s1"]')).toBeNull()
    expect(q('[data-test="ads-library-fold-w1"]')?.getAttribute('aria-expanded')).toBe('true')
    expect(q('[data-test="ads-library-fold-w2"]')?.getAttribute('aria-expanded')).toBe('false')
    expect(text('[data-test="ads-library-fold-w2"]')).toContain('1')
    expect(q('[data-test="ads-library-item-l2"]')).toBeNull()
    q('[data-test="ads-library-fold-w2"]')?.click()
    await settle()
    expect(q('[data-test="ads-library-off-wave-w1"]')).toBeNull()
    expect(q('[data-test="ads-library-all-wave-w2"]')).toBeNull()
    expect(q('[data-test="ads-library-all-creator-s2"]')).toBeNull()
    expect(text('[data-test="ads-library-off-wave-w2"]')).toBe(
      'Downloads are off for these ads. Ask your agency for the files.',
    )
    expect(q('[data-test="ads-library-item-l1"]')).not.toBeNull()
    expect(q('[data-test="ads-library-item-l2"]')).not.toBeNull()
    expect(q('[data-test="ads-library-download-l1"]')).not.toBeNull()
    expect(q('[data-test="ads-library-download-l2"]')).toBeNull()
    expect(q('[data-test="ads-library-wave"]')).not.toBeNull()
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
    w.unmount()
  })

  it('nothing approved yet: the empty line', async () => {
    vi.mocked(adsApi.batches).mockResolvedValue({ batches: [] })
    const { w } = await mountAt(AdsPage, 'ads', {}, { tab: 'library' })
    expect(q('[data-test="ads-library-empty"]')).not.toBeNull()
    w.unmount()
  })
})
