/**
 * The staging walk of 20 and 21 December 2026, Part 3, the client's side (docs/reviews/staging-walk-build-plan.md §5): C1 the agency's reply to
 * a questionnaire comment, C14 its reply on an ad, C15 every ad of a wave approved.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, provide } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

vi.mock('@/api/portalApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/portalApi')>('@/api/portalApi')
  return {
    ...actual,
    loadWaves: vi.fn(async () => []),
    portalViewApi: vi.fn(() => ({ header: vi.fn(async () => null) })),
    homeApi: { load: vi.fn() },
  }
})
vi.mock('@/api/questionnaireApi', async () => {
  const actual =
    await vi.importActual<typeof import('@/api/questionnaireApi')>('@/api/questionnaireApi')
  return {
    ...actual,
    questionnaireApi: { load: vi.fn(async () => null) },
    commentsApi: { list: vi.fn(), repliesRead: vi.fn() },
  }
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
      repliesRead: vi.fn(),
    },
  }
})

import {
  adsApi,
  type AdBatchBlock,
  type AdCard,
  type AdComment,
  type AdItem,
  type AdOverview,
} from '@/api/adsApi'
import { homeApi, loadWaves, type PortalHome } from '@/api/portalApi'
import { commentsApi, questionnaireApi, type QComment, type QState } from '@/api/questionnaireApi'
import { i18n } from '@/i18n'
import AdBatchPage from '@/pages/AdBatchPage.vue'
import AdFolderPage from '@/pages/AdFolderPage.vue'
import AdItemPage from '@/pages/AdItemPage.vue'
import HomePage from '@/pages/HomePage.vue'
import { newestAgencyReply, questionCommentsApi } from '@/questionnaire/comments'
import QuestionBlock from '@/questionnaire/QuestionBlock.vue'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const KEY = 'abcdefghjkmnpqrs'
const BATCH: AdBatchBlock = {
  id: 'b1',
  name: 'October hooks',
  note: null,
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
const card = (over: Partial<AdCard> = {}): AdCard => ({
  id: 'i1',
  label: 'Hook A · 15s',
  send_number: 1,
  live: true,
  version: { number: 2, duration_ms: 15000 },
  thumbnail_url: null,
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
): Promise<{ w: ReturnType<typeof mount>; router: ReturnType<typeof createRouter> }> {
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
function stubWidth(): void {
  Object.defineProperty(window, 'matchMedia', {
    configurable: true,
    writable: true,
    value: (query: string) => ({
      matches: true,
      media: query,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
    }),
  })
}

const home = (over: Partial<PortalHome> = {}): PortalHome => ({
  questionnaire: { state: 'unsent', answered: 0, total: 0, submitted_at: null },
  waves: [],
  awaiting_total: 0,
  requests: [],
  kickoff_url: null,
  ...over,
})
const batchRow = {
  id: 'b1',
  name: 'October hooks',
  status: 'approved' as const,
  wave: { name: 'October' },
  sent_at: '',
  send_number: 1,
  item_count: 2,
  creator_count: 1,
}
const reply = (question: string) => ({ question, replied_at: '2026-12-20T10:00:00Z' })

beforeEach(() => {
  vi.clearAllMocks()
  resetWaves()
  stubWidth()
  document.body.innerHTML = ''
  session.person = {
    id: 'p1',
    name: 'Ana Client',
    email: 'ana@client.example.test',
    brandName: 'Acme',
    portalKey: KEY,
  }
  session.onboarding = null
  session.adReview = false
  vi.mocked(questionnaireApi.load).mockResolvedValue(null)
  vi.mocked(loadWaves).mockResolvedValue([])
  vi.mocked(adsApi.batches).mockResolvedValue({ batches: [batchRow], approved_waves: [] })
  vi.mocked(adsApi.overview).mockResolvedValue(overview({ submitted: true }))
  vi.mocked(adsApi.repliesRead).mockResolvedValue({})
  vi.mocked(commentsApi.repliesRead).mockResolvedValue({})
})

describe('C1: the agency replied to a comment in the questionnaire', () => {
  it('one card names the agency and the question, says how many more, and opens that question', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        replies: {
          from: 'Studio North',
          questions: [reply('cpa_target'), reply('audience_primary')],
        },
      }),
    )
    const { w, router } = await mountAt(HomePage, 'home')
    const card = w.get('[data-test="home-need-question-reply"]')
    expect(card.get('h3').text()).toBe('Studio North replied to your comment')
    expect(card.get('p').text()).toMatch(/^\S.* · and 1 more$/)
    expect(card.get('p').text()).not.toContain('cv.q.question')
    expect(w.findAll('[data-test="home-need-question-reply"]')).toHaveLength(1)
    await card.get('[data-test="home-need-open"]').trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('questionnaire'))
    expect(router.currentRoute.value.params['section']).toBe('goals')
    expect(router.currentRoute.value.query['question']).toBe('cpa_target')
    w.unmount()
  })

  it('the questionnaire card carries the mark while a reply is new, open or submitted', async () => {
    session.onboarding = true
    const open = { state: 'open' as const, answered: 1, total: 35, submitted_at: null }
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        questionnaire: open,
        replies: { from: 'Studio North', questions: [reply('cpa_target')] },
      }),
    )
    let m = await mountAt(HomePage, 'home')
    expect(
      m.w.get('[data-test="home-need-questionnaire"] [data-test="home-questionnaire-mark"]').text(),
    ).toBe('New reply')
    m.w.unmount()

    vi.mocked(questionnaireApi.load).mockResolvedValue({
      state: 'submitted',
      progress: { answered: 35, total: 35 },
      questions: [],
    } as unknown as QState)
    m = await mountAt(HomePage, 'home')
    expect(
      m.w.get('[data-test="home-questionnaire"] [data-test="home-questionnaire-mark"]').text(),
    ).toBe('New reply')
    m.w.unmount()
  })

  it('no new reply: no card and no mark', async () => {
    session.onboarding = true
    const open = { state: 'open' as const, answered: 1, total: 35, submitted_at: null }
    vi.mocked(homeApi.load).mockResolvedValue(
      home({ questionnaire: open, replies: { from: 'Studio North', questions: [] } }),
    )
    const { w } = await mountAt(HomePage, 'home')
    expect(w.find('[data-test="home-need-questionnaire"]').exists()).toBe(true)
    expect(w.find('[data-test="home-need-question-reply"]').exists()).toBe(false)
    expect(w.find('[data-test="home-questionnaire-mark"]').exists()).toBe(false)
    w.unmount()
  })

  const row = (id: string, over: Partial<QComment>): QComment => ({
    id,
    question: 'cpa_target',
    parent: null,
    author: { kind: 'client', name: 'Ana', mine: true, former: false },
    body: 'x',
    state: 'shown',
    edited_at: null,
    resolved_at: null,
    created_at: null,
    ...over,
  })
  const agency = { kind: 'agency' as const, name: 'Studio North', mine: false, former: false }

  it('only the question the card asked for opens with its comments', async () => {
    vi.mocked(commentsApi.list).mockResolvedValue([])
    const qn = {
      question: () => undefined,
      fieldErrors: {},
      drafts: {},
      set: vi.fn(),
      flush: vi.fn(),
      addFile: vi.fn(),
      filesChanged: vi.fn(),
    }
    const Two = defineComponent({
      setup() {
        provide(QUESTIONNAIRE_KEY, qn as never)
        return () =>
          ['pain_point', 'goal_primary'].map((k) => h(QuestionBlock, { questionKey: k, key: k }))
      },
    })
    const { w } = await mountAt(Two, 'questionnaire', {}, { question: 'pain_point' })
    const open = w
      .findAllComponents(QuestionBlock)
      .map((b) => [b.props('questionKey'), b.find('[data-test="cv-qt-body"]').exists()])
    expect(open).toEqual([
      ['pain_point', true],
      ['goal_primary', false],
    ])
    w.unmount()
  })

  it("the newest reply is the agency's own, shown, and to a comment of the client", () => {
    const rows = [
      row('c1', {}),
      row('a1', { parent: 'c1', author: agency }),
      row('a2', { parent: 'c1', author: agency }),
      row('a3', { parent: 'c1', author: agency, state: 'deleted' }),
      row('c2', { parent: 'c1' }),
      row('s1', { author: agency }),
      row('a4', { parent: 's1', author: agency }),
    ]
    expect(newestAgencyReply(rows)).toBe('a2')
    expect(newestAgencyReply([row('c1', {}), row('c2', { parent: 'c1' })])).toBeNull()
  })

  it('reading the comments marks the reply read; without a reply nothing is sent; a refused mark does not break the thread', async () => {
    const anchor = { kind: 'script', market: 'q', creator: 'q', script: 'cpa_target' } as const
    vi.mocked(commentsApi.list).mockResolvedValue([row('c1', {})])
    await questionCommentsApi.actions.threads(anchor)
    expect(commentsApi.repliesRead).not.toHaveBeenCalled()

    vi.mocked(commentsApi.list).mockResolvedValue([
      row('c1', {}),
      row('a1', { parent: 'c1', author: agency }),
    ])
    vi.mocked(commentsApi.repliesRead).mockRejectedValue(new Error('down'))
    const out = await questionCommentsApi.actions.threads(anchor)
    expect(commentsApi.repliesRead).toHaveBeenCalledWith('cpa_target', 'a1')
    expect(out.threads).toHaveLength(1)
  })
})

describe('C14: the agency replied on an ad', () => {
  const unread = [
    { item: 'i1', label: 'Hook A · 15s' },
    { item: 'i2', label: 'Hook B · 15s' },
  ]
  it('Home: one card, naming the agency and the ad, that opens it; no extra read', async () => {
    session.adReview = true
    vi.mocked(adsApi.overview).mockResolvedValue(
      overview({ submitted: true, unread_replies: unread }),
    )
    const { w, router } = await mountAt(HomePage, 'home')
    const card = w.get('[data-test="home-need-ad-reply"]')
    expect(card.get('h3').text()).toBe('Studio North replied to your comment on Hook A · 15s')
    expect(card.get('p').text()).toContain('and 1 more')
    expect(adsApi.batches).toHaveBeenCalledTimes(1)
    expect(adsApi.overview).toHaveBeenCalledTimes(1)
    await card.get('[data-test="home-need-open"]').trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('ads-item'))
    expect(router.currentRoute.value.params['item']).toBe('i1')
    w.unmount()
  })

  it('the folder says a reply is new; the card says who replied, with the dot only while it is unread', async () => {
    const two = overview().creators[0]!
    vi.mocked(adsApi.overview).mockResolvedValue(
      overview({
        creators: [
          { ...two, unread_replies: 1 },
          { ...two, id: 'c2', name: 'Noa Creator', unread_replies: 0 },
        ],
      }),
    )
    let m = await mountAt(AdBatchPage, 'ads-batch', { batch: 'b1' })
    expect(m.w.get('[data-test="ads-folder-replies-c1"]').text()).toBe('New reply')
    expect(m.w.find('[data-test="ads-folder-replies-c2"]').exists()).toBe(false)
    m.w.unmount()

    vi.mocked(adsApi.folder).mockResolvedValue({
      batch: BATCH,
      creator: { id: 'c1', name: 'Mia Creator', market: null },
      items: [
        card({ replies: { count: 1, unread: true } }),
        card({ id: 'i2', comment_count: 2, replies: { count: 1, unread: false } }),
        card({ id: 'i3', replies: { count: 0, unread: false } }),
      ],
    })
    m = await mountAt(AdFolderPage, 'ads-folder', { batch: 'b1', creator: 'c1' })
    expect(m.w.get('[data-test="ads-card-replied-i1"]').text()).toBe(
      '1 comment · Studio North replied',
    )
    expect(m.w.find('[data-test="ads-card-unread-i1"]').exists()).toBe(true)
    expect(m.w.get('[data-test="ads-card-replied-i2"]').text()).toBe(
      '2 comments · Studio North replied',
    )
    expect(m.w.find('[data-test="ads-card-unread-i2"]').exists()).toBe(false)
    expect(m.w.find('[data-test="ads-card-replied-i3"]').exists()).toBe(false)
    await m.w.get('[data-test="ads-card-replied-i1"]').trigger('click')
    await vi.waitFor(() => expect(m.router.currentRoute.value.name).toBe('ads-item'))
    m.w.unmount()
  })

  it.each([
    [{ count: 1, unread: true }, 1],
    [{ count: 1, unread: false }, 0],
  ])(
    'opening the ad with replies %j marks the newest one read %i times',
    async (replies, times) => {
      vi.mocked(adsApi.item).mockResolvedValue(item({ replies }))
      vi.mocked(adsApi.comments).mockResolvedValue({ comments: comments() })
      vi.mocked(adsApi.folder).mockResolvedValue({
        batch: BATCH,
        creator: { id: 'c1', name: null, market: null },
        items: [],
      })
      vi.mocked(adsApi.play).mockResolvedValue({
        url: 'https://store.example.test/x',
        expires_in: 9,
      })
      const { w } = await mountAt(AdItemPage, 'ads-item', { batch: 'b1', item: 'i1' })
      expect(w.find('[data-test="ads-reply-r1"]').exists()).toBe(true)
      expect(adsApi.repliesRead).toHaveBeenCalledTimes(times)
      if (times > 0) expect(adsApi.repliesRead).toHaveBeenCalledWith('i1', 'r1')
      w.unmount()
    },
  )
})

describe('C15: every ad of a wave is approved', () => {
  const done = (id: string, downloads: { id: string; label: string }[]) => ({
    wave: { id, name: `Wave ${id}` },
    count: 3,
    approved_at: '2026-12-21T10:00:00Z',
    downloads,
  })
  it("the green line sits in the wave's card with the download button; a wave not shared here gets its own card; downloads off: the line alone", async () => {
    session.adReview = true
    vi.mocked(loadWaves).mockResolvedValue([
      { id: 'w1', name: 'October', sharedAt: null, markets: [] },
      { id: 'w2', name: 'November', sharedAt: null, markets: [] },
    ] as never)
    vi.mocked(adsApi.batches).mockResolvedValue({
      batches: [batchRow],
      approved_waves: [done('w1', [{ id: 'i1', label: 'Hook A' }]), done('w9', [])],
    })
    const { w } = await mountAt(HomePage, 'home')
    const own = w.get('[data-test="home-wave-w1"] [data-test="home-approved-w1"]')
    expect(own.text()).toContain('All 3 ads approved on Dec 21')
    expect(own.find('[data-test="ads-approved-download"]').exists()).toBe(true)
    expect(w.find('[data-test="home-approved-w2"]').exists()).toBe(false)
    const alone = w.get('[data-test="home-approved-w9"]')
    expect(alone.text()).toContain('Wave w9')
    expect(alone.find('[data-test="home-approved-line"]').exists()).toBe(true)
    expect(alone.find('[data-test="ads-approved-download"]').exists()).toBe(false)
    w.unmount()
  })

  it('ad review off: nothing is read and no green line is drawn', async () => {
    const { w } = await mountAt(HomePage, 'home')
    expect(adsApi.batches).not.toHaveBeenCalled()
    expect(w.find('[data-test="home-approved-line"]').exists()).toBe(false)
    w.unmount()
  })
})
