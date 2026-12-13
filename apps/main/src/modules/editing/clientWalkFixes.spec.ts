/**
 * PL-8 walk fixes (rulings R.6.2, R.6.4, R.6.5, R.6.9, R.6.16), agency side: one ad of a batch with its two conversations in the
 * player, the steps row, "Send again" and the disabled "Send to client" on the Deliverables page, "Preview as client", the line on the
 * agency's review page, and the Ad library by wave, creator and hook. With the flag off nothing is asked for.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { EditingDeliverables } from '@catalyst/api-client'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    deliverables: vi.fn(),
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
  },
}))
vi.mock('@/modules/editing/api/clientReview.api', () => ({
  clientReviewApi: {
    batches: vi.fn(),
    send: vi.fn(),
    batch: vi.fn(),
    preview: vi.fn(),
    previewNew: vi.fn(),
    sendAgain: vi.fn(),
    feedback: vi.fn(),
    clientComments: vi.fn(),
    reply: vi.fn(),
    library: vi.fn(),
    libraryPlay: vi.fn(),
    libraryDownload: vi.fn(),
  },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import {
  clientReviewApi,
  type ClientBatch,
  type ClientBatchItem,
  type ClientBatchStatus,
  type ClientComment,
  type ClientLibraryItem,
  type ClientPreview,
} from '@/modules/editing/api/clientReview.api'
import {
  adsPage,
  deliverables,
  jobPage,
  mountEditing,
  review,
  reviewComment,
  reviewReply,
  versionComments,
} from '@/modules/editing/editingTestKit'
import BrandAdLibrary from './components/BrandAdLibrary.vue'
import AgencyReviewPage from './pages/AgencyReviewPage.vue'
import ClientBatchAdPage from './pages/ClientBatchAdPage.vue'
import ClientBatchPage from './pages/ClientBatchPage.vue'
import WaveDeliverablesPage from './pages/WaveDeliverablesPage.vue'

const WAVE = '01WAVE0000000000000000000A'
const BRAND = '01BRAND000000000000000000A'
const BATCH = '01BATCH000000000000000000A'
const BATCH_PATH = `/brands/${BRAND}/waves/${WAVE}/client-batches/${BATCH}`
const DELIVERABLES = `/brands/${BRAND}/waves/${WAVE}/deliverables`
const REVIEW_PATH = `/brands/${BRAND}/waves/${WAVE}/editing/jobs/JOBA/review`
const ON = { editing: true, client_ad_review: true }
const OFF = { editing: true, client_ad_review: false }
const SIGNED = 'https://media.example.test/v.mp4?X-Amz-Signature=abc'

const q = (sel: string): HTMLElement | null => document.querySelector(sel)

const cut = (id: string, number: number) => ({
  id,
  number,
  duration_ms: 15_000,
  width: 1080,
  height: 1920,
  container: 'mp4',
})

function item(over: Partial<ClientBatchItem> = {}): ClientBatchItem {
  return {
    id: 'IA',
    label: 'Hook A',
    send_number: 1,
    job: 'JOBA',
    ad: 'ADA1',
    creator: { name: 'Lucia Horváthová' },
    sent_version: cut('VA1', 1),
    current_version: cut('VA1', 1),
    internal_open: true,
    newer_version: false,
    thumbnail_url: null,
    in_sending: true,
    client_decision: 'changes_requested',
    retired: false,
    hook_changed: false,
    ...over,
  }
}

function batch(over: Partial<ClientBatch> = {}): ClientBatch {
  return {
    id: BATCH,
    name: 'October batch',
    state: 'sent',
    status: 'with_client',
    downloads_enabled: true,
    note: null,
    send_count: 1,
    revision: 1,
    sent_at: '2026-10-20T09:00:00Z',
    sent_by: { id: 'U1', name: 'Jess Taylor' },
    withdrawn_at: null,
    withdrawn_by: null,
    item_count: 1,
    job_count: 1,
    client_approved: false,
    items: [item()],
    submissions: [],
    ...over,
  }
}

const clientComment = (over: Partial<ClientComment> = {}): ClientComment => ({
  id: 'CC1',
  body: 'The logo is too small',
  removed: false,
  created_at: '2026-10-21T08:00:00Z',
  author: { kind: 'client', name: 'Anna Kowalski' },
  at_ms: 3_000,
  drawing: null,
  forwarded: false,
  replies: [],
  ...over,
})

function allApproved(): EditingDeliverables {
  const d = deliverables()
  for (const g of d.creators)
    for (const j of g.jobs) {
      j.state = 'approved'
      j.ads = j.ads.map((a, i) => ({
        ...a,
        state: 'approved',
        current_version: { id: `V${j.id}${i}`, number: 1, thumbnail: false, thumbnail_url: null },
      }))
    }
  d.ready_for_client = true
  d.not_ready_reason = null
  return d
}

const PREVIEW: ClientPreview = {
  preview: {
    batch: {
      name: 'October batch',
      note: 'Hooks first, please.',
      downloads_enabled: false,
      wave: { name: 'Wave 7' },
      from: { name: 'Studio North' },
    },
    creators: [
      {
        id: 'SLOT1',
        name: 'Lucia Horváthová',
        market: null,
        items: [
          {
            id: 'P1',
            label: 'Hook A',
            version: { number: 1, duration_ms: 15_000 },
            thumbnail_url: SIGNED,
            details: { duration_ms: 15_000, width: 1080, height: 1920, container: 'mp4' },
            script: {
              languages: ['en'],
              hook: { letter: 'A', texts: { audio: { en: 'Stop scrolling' }, overlay: [] } },
              lines: [{ texts: { en: 'Line one' } }],
            },
          },
        ],
      },
    ],
  },
  play: { P1: 'VA1' },
}

beforeEach(() => {
  document.body.innerHTML = ''
  vi.clearAllMocks()
  HTMLMediaElement.prototype.pause = vi.fn()
  HTMLMediaElement.prototype.load = vi.fn()
  HTMLMediaElement.prototype.play = vi.fn(async () => undefined)
  vi.mocked(editingApi.deliverables).mockResolvedValue(allApproved())
  vi.mocked(editingApi.play).mockResolvedValue({ url: SIGNED, expires_in: 900 })
  vi.mocked(editingApi.versionComments).mockResolvedValue(
    versionComments([reviewComment({ id: 'IN1', at_ms: 9_000, body: 'Use the bigger logo file' })]),
  )
  vi.mocked(clientReviewApi.batches).mockResolvedValue({
    wave: { id: WAVE, name: 'Wave 7' },
    batches: [],
  })
  vi.mocked(clientReviewApi.batch).mockResolvedValue(batch())
  vi.mocked(clientReviewApi.feedback).mockResolvedValue({
    batch: { id: BATCH, name: 'October batch', state: 'sent', send_count: 1 },
    submissions: [],
  })
  vi.mocked(clientReviewApi.clientComments).mockResolvedValue({ comments: [clientComment()] })
})
afterEach(() => {
  vi.useRealTimers()
})

describe('R.6.2: one ad of a batch, two conversations', () => {
  const mount = (features = ON, path = `${BATCH_PATH}/ads/IA`) =>
    mountEditing(ClientBatchAdPage, { role: 'agency_manager', path, features })

  it('the SENT version plays; each conversation is in its own card; both have markers, the client’s in their own class', async () => {
    vi.mocked(clientReviewApi.batch).mockResolvedValue(
      batch({ items: [item({ current_version: cut('VA2', 2), newer_version: true })] }),
    )
    const { wrapper } = await mount()
    expect(editingApi.play).toHaveBeenCalledWith('AGENCY', 'VA1')
    expect(editingApi.play).not.toHaveBeenCalledWith('AGENCY', 'VA2')
    expect(editingApi.versionComments).toHaveBeenCalledWith('AGENCY', 'VA1')
    const client = wrapper.find('[data-test="client-ad-client"]')
    const internal = wrapper.find('[data-test="client-ad-internal"]')
    expect(client.text()).toContain('Anna Kowalski')
    expect(client.text()).toContain('The logo is too small')
    expect(client.text()).not.toContain('Use the bigger logo file')
    expect(internal.text()).toContain('Internal (the client never sees this)')
    expect(internal.text()).toContain('Use the bigger logo file')
    expect(internal.text()).not.toContain('The logo is too small')
    expect(wrapper.find('[data-test="review-marker-CC1"]').classes()).toContain(
      'review-player__marker--client',
    )
    expect(wrapper.find('[data-test="review-marker-IN1"]').classes()).not.toContain(
      'review-player__marker--client',
    )
  })

  it('the composer stands in the Internal card only, while the client’s changes wait; closed, the line says why and links to the review', async () => {
    const open = await mount()
    const box = '[data-test="review-composer"]'
    expect(open.wrapper.find(`[data-test="client-ad-internal"] ${box}`).exists()).toBe(true)
    expect(open.wrapper.find(`[data-test="client-ad-client"] ${box}`).exists()).toBe(false)
    expect(open.wrapper.find('[data-test="client-ad-internal-line"]').text()).toContain(
      'Send to editor',
    )
    expect(open.wrapper.find('[data-test="client-ad-open-review"]').exists()).toBe(false)
    open.wrapper.unmount()
    vi.mocked(clientReviewApi.batch).mockResolvedValue(
      batch({ items: [item({ internal_open: false, client_decision: 'approved' })] }),
    )
    const closed = await mount()
    expect(closed.wrapper.find(box).exists()).toBe(false)
    expect(closed.wrapper.find('[data-test="client-ad-internal-line"]').text()).toContain(
      'while the client’s changes wait'.replace('’', "'"),
    )
    expect(closed.wrapper.find('[data-test="client-ad-open-review"]').exists()).toBe(true)
  })

  it('an ad that is not in the batch: the plain line, no player and no comment read', async () => {
    const { wrapper } = await mount(ON, `${BATCH_PATH}/ads/NOPE`)
    expect(wrapper.find('[data-test="client-ad-missing"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="review-player"]').exists()).toBe(false)
    expect(clientReviewApi.clientComments).not.toHaveBeenCalled()
  })

  it('flag off: leaves for the wave before any request', async () => {
    const { router } = await mount(OFF)
    expect(clientReviewApi.batch).not.toHaveBeenCalled()
    expect(clientReviewApi.clientComments).not.toHaveBeenCalled()
    expect(editingApi.versionComments).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('waves.detail')
  })
})

describe('R.6.5: the loop is visible', () => {
  it('the batch page: the status in words and the step it is on', async () => {
    const cases: Array<[ClientBatchStatus, string, string | null]> = [
      ['with_client', 'Waiting for the client', 'sent'],
      ['feedback', 'Feedback received: send to the editor', 'feedback'],
      ['with_editor', 'With the editor', 'editor'],
      ['new_version', 'New version to review', 'review'],
      ['send_again', 'Ready to send again', 'again'],
      ['approved', 'Approved by the client', 'approved'],
      ['withdrawn', 'Withdrawn', null],
    ]
    for (const [status, words, step] of cases) {
      vi.mocked(clientReviewApi.batch).mockResolvedValue(
        batch({ status, state: status === 'withdrawn' ? 'withdrawn' : 'sent' }),
      )
      const { wrapper } = await mountEditing(ClientBatchPage, {
        role: 'agency_manager',
        path: BATCH_PATH,
        features: ON,
      })
      expect(wrapper.find('[data-test="client-batch-status"]').text(), status).toBe(words)
      const current = wrapper.findAll('[data-test^="client-batch-step-"][aria-current="step"]')
      expect(
        current.map((c) => c.attributes('data-test')),
        status,
      ).toEqual(step === null ? [] : [`client-batch-step-${step}`])
      wrapper.unmount()
    }
  })

  it('the Deliverables card: "Send again" only when it is ready, for admin and manager; it sends', async () => {
    vi.mocked(clientReviewApi.batches).mockResolvedValue({
      wave: { id: WAVE, name: 'Wave 7' },
      batches: [batch({ items: [] })],
    })
    const mount = (role: 'agency_manager' | 'agency_staff') =>
      mountEditing(WaveDeliverablesPage, { role, path: DELIVERABLES, features: ON })
    const again = `[data-test="client-batch-again-${BATCH}"]`
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ status: 'new_version' }))
    const early = await mount('agency_manager')
    expect(early.wrapper.find(`[data-test="client-batch-status-${BATCH}"]`).text()).toBe(
      'New version to review',
    )
    expect(early.wrapper.find(again).exists()).toBe(false)
    early.wrapper.unmount()
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ status: 'send_again' }))
    const staff = await mount('agency_staff')
    expect(staff.wrapper.find(again).exists()).toBe(false)
    staff.wrapper.unmount()
    vi.mocked(clientReviewApi.sendAgain).mockResolvedValue(batch())
    const manager = await mount('agency_manager')
    await manager.wrapper.find(again).trigger('click')
    await flushPromises()
    expect(clientReviewApi.sendAgain).toHaveBeenCalledTimes(1)
    expect(vi.mocked(clientReviewApi.sendAgain).mock.calls[0]?.slice(0, 2)).toEqual([
      'AGENCY',
      BATCH,
    ])
  })

  it('every approved job already in a batch: "Send to client" is disabled with the line; one free job: enabled, no line', async () => {
    vi.mocked(clientReviewApi.batches).mockResolvedValue({
      wave: { id: WAVE, name: 'Wave 7' },
      batches: [batch({ items: [] })],
    })
    vi.mocked(clientReviewApi.batch).mockResolvedValue(
      batch({ items: [item(), item({ id: 'IB', job: 'JOBB' })] }),
    )
    const mount = () =>
      mountEditing(WaveDeliverablesPage, {
        role: 'agency_manager',
        path: DELIVERABLES,
        features: ON,
      })
    const held = await mount()
    const open = '[data-test="send-to-client-open"]'
    const line = '[data-test="send-to-client-all-held"]'
    expect(held.wrapper.find(open).attributes('disabled')).toBeDefined()
    expect(held.wrapper.find(line).text()).toBe('Every approved job is already in a batch')
    held.wrapper.unmount()
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ items: [item()] }))
    const free = await mount()
    expect(free.wrapper.find(open).attributes('disabled')).toBeUndefined()
    expect(free.wrapper.find(line).exists()).toBe(false)
  })
})

describe('R.6.4: the review page names the batch', () => {
  it('all approved and in a batch: the plain line and the link; flag off: no link and no request', async () => {
    const done = review({
      ready_for_client: true,
      client_batch: { id: BATCH, name: 'October batch' },
    })
    done.counts = { ...done.counts, in_review: 0, approved: done.counts.total }
    for (const a of done.ads) a.state = 'approved'
    vi.mocked(editingApi.review).mockResolvedValue(done)
    vi.mocked(editingApi.job).mockResolvedValue(jobPage({ state: 'approved' }))
    vi.mocked(editingApi.ads).mockResolvedValue(adsPage())
    const { wrapper } = await mountEditing(AgencyReviewPage, {
      role: 'agency_manager',
      path: REVIEW_PATH,
      features: ON,
    })
    expect(wrapper.text()).toContain('Every ad of this job is approved.')
    expect(wrapper.text()).not.toContain('later update')
    const link = wrapper.find('[data-test="review-client-batch"]')
    // PL-8X R.X.3: a button in the app's own style, not a link in the browser's blue.
    expect(link.text()).toBe('Open batch October batch')
    expect(link.classes()).toContain('v-btn')
    expect(link.attributes('href')).toBe(BATCH_PATH)
    wrapper.unmount()
    vi.mocked(editingApi.review).mockResolvedValue({ ...done, client_batch: undefined })
    const none = await mountEditing(AgencyReviewPage, {
      role: 'agency_manager',
      path: REVIEW_PATH,
      features: OFF,
    })
    expect(none.wrapper.text()).toContain('Every ad of this job is approved.')
    expect(none.wrapper.find('[data-test="review-client-batch"]').exists()).toBe(false)
    expect(clientReviewApi.batches).not.toHaveBeenCalled()
  })
})

describe('R.6.9: Preview as client', () => {
  it('the batch page: nothing is asked for until it opens; the ad opens with its script; no signed link in the markup', async () => {
    vi.mocked(clientReviewApi.preview).mockResolvedValue(PREVIEW)
    const { wrapper } = await mountEditing(ClientBatchPage, {
      role: 'agency_staff',
      path: BATCH_PATH,
      features: ON,
    })
    expect(clientReviewApi.preview).not.toHaveBeenCalled()
    await wrapper.find('[data-test="client-batch-preview"]').trigger('click')
    await flushPromises()
    expect(clientReviewApi.preview).toHaveBeenCalledWith('AGENCY', BATCH)
    expect(q('[data-test="client-ad-preview-name"]')?.textContent).toContain('October batch')
    expect(q('[data-test="client-ad-preview-note"]')?.textContent).toContain('Hooks first')
    expect(q('[data-test="client-ad-preview-downloads"]')?.textContent).toContain(
      'Downloads are off for these ads.',
    )
    q('[data-test="client-ad-preview-card-P1"]')?.click()
    await flushPromises()
    expect(q('[data-test="client-ad-preview-hook"]')?.textContent).toContain('Stop scrolling')
    expect(editingApi.play).toHaveBeenCalledWith('AGENCY', 'VA1')
    // PL-8X R.X.7: the picture carries a play mark, so pressing it plays.
    expect(HTMLMediaElement.prototype.play).toHaveBeenCalledTimes(1)
    q('[data-test="client-ad-preview-video"]')?.dispatchEvent(new Event('loadstart'))
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
  })

  it('R.X.7: with one creator the page opens on that creator, the message under the name; a batch with no name says so', async () => {
    const open = async (data: ClientPreview): Promise<void> => {
      document.body.innerHTML = ''
      vi.mocked(clientReviewApi.preview).mockResolvedValue(data)
      const { wrapper } = await mountEditing(ClientBatchPage, {
        role: 'agency_staff',
        path: BATCH_PATH,
        features: ON,
      })
      await wrapper.find('[data-test="client-batch-preview"]').trigger('click')
      await flushPromises()
    }
    const one = PREVIEW.preview
    const nameless = { ...PREVIEW, preview: { ...one, batch: { ...one.batch, name: ' ' } } }
    await open(nameless)
    expect(q('[data-test="client-ad-preview-creator-name"]')?.textContent?.trim()).toBe(
      'Lucia Horváthová',
    )
    expect(q('[data-test="client-ad-preview-name"]')?.textContent).toBe('(no name yet)')
    const text = q('[data-test="client-ad-preview"]')?.textContent ?? ''
    expect(text.indexOf('Hooks first')).toBeGreaterThan(text.indexOf('Lucia Horváthová'))
    expect(text.indexOf('Hooks first')).toBeLessThan(text.indexOf('V1'))
    expect(text).not.toContain('Batch name')
    expect(text).toContain('0:15')

    // Control: two creators, and the batch's own name leads.
    const second = { ...one.creators[0]!, id: 'SLOT2', name: 'Martin' }
    await open({ ...PREVIEW, preview: { ...one, creators: [...one.creators, second] } })
    expect(q('[data-test="client-ad-preview-creator-name"]')).toBeNull()
    expect(q('[data-test="client-ad-preview-name"]')?.textContent?.trim()).toBe('October batch')
  })

  it('the Send dialog: disabled until a job is ticked, then asks for the ticked jobs and sends nothing', async () => {
    vi.mocked(clientReviewApi.previewNew).mockResolvedValue(PREVIEW)
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_manager',
      path: DELIVERABLES,
      features: ON,
    })
    await wrapper.find('[data-test="send-to-client-open"]').trigger('click')
    await flushPromises()
    const button = (): HTMLButtonElement =>
      q('[data-test="send-to-client-preview"]') as HTMLButtonElement
    const tick = async (job: string): Promise<void> => {
      q(`[data-test="send-to-client-job-${job}"] input`)?.click()
      await flushPromises()
    }
    expect(button().disabled).toBe(false)
    await tick('JOBA')
    await tick('JOBB')
    expect(button().disabled).toBe(true)
    await tick('JOBB')
    expect(button().disabled).toBe(false)
    button().click()
    await flushPromises()
    expect(vi.mocked(clientReviewApi.previewNew).mock.calls[0]?.[2].jobs).toEqual(['JOBB'])
    expect(clientReviewApi.send).not.toHaveBeenCalled()
    expect(q('[data-test="client-ad-preview-name"]')).not.toBeNull()
  })
})

describe('R.6.16: the Ad library', () => {
  const libItem = (
    id: string,
    label: string,
    slot: string,
    creator: string,
    wave = { id: WAVE, name: 'Wave 7' },
  ): ClientLibraryItem => ({
    id,
    label,
    wave,
    creator: { id: slot, name: creator },
    version: { number: 1, duration_ms: 19_000 },
    thumbnail_url: SIGNED,
    approved_in: { batch: { id: 'B', name: 'October batch' } },
    downloadable: false,
  })
  const ITEMS = [
    libItem('L1', 'Hook A', 'S1', 'Lucia'),
    libItem('L2', 'Hook B', 'S1', 'Lucia'),
    libItem('L3', 'Hook A', 'S2', 'Martin'),
    libItem('L4', 'Hook A', 'S3', 'Lucia', { id: 'W8', name: 'Wave 8' }),
  ]
  const mount = (canDownload = true) =>
    mountEditing(BrandAdLibrary, {
      role: 'agency_manager',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload },
    })

  it('wave, then creator, then hook; the card says "Hook A · V1" only; the count', async () => {
    vi.mocked(clientReviewApi.library).mockResolvedValue({
      brand: { id: BRAND, name: 'Bolt' },
      items: ITEMS,
    })
    const { wrapper } = await mount()
    expect(wrapper.find('[data-test="brand-ad-library-count"]').text()).toContain('4')
    const seven = wrapper.find(`[data-test="brand-ad-library-wave-${WAVE}"]`)
    const ids = seven
      .findAll('[data-test^="brand-ad-library-item-"]')
      .map((x) => x.attributes('data-test')?.slice(-2))
    expect(ids).toEqual(['L1', 'L2', 'L3'])
    const card = wrapper.find('[data-test="brand-ad-library-item-L1"]').text()
    expect(card).toContain('Hook A · V1')
    expect(card).not.toContain('Lucia')
    expect(card).not.toContain('Wave 7')
    expect(wrapper.html()).not.toContain('X-Amz-Signature')
  })

  it('"Download all" of one creator: that creator’s ads only, one after another, with the line; none for staff', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    const clicked: string[] = []
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
      this: HTMLAnchorElement,
    ) {
      clicked.push(this.href)
    })
    vi.mocked(clientReviewApi.library).mockResolvedValue({
      brand: { id: BRAND, name: 'Bolt' },
      items: ITEMS,
    })
    vi.mocked(clientReviewApi.libraryDownload).mockImplementation(async (_a, id) => ({
      url: `https://files.example.test/${id}`,
      expires_in: 60,
    }))
    const { wrapper } = await mount()
    const all = wrapper.find('[data-test="brand-ad-library-all-creator-S1"]')
    expect(all.text()).toContain('Download all (2)')
    await all.trigger('click')
    await flushPromises()
    for (let i = 0; i < 4; i++) {
      await vi.advanceTimersByTimeAsync(2_000)
      await flushPromises()
    }
    click.mockRestore()
    expect(clicked).toEqual(['https://files.example.test/L1', 'https://files.example.test/L2'])
    expect(wrapper.find('[data-test="brand-ad-library-queue"]').text()).toContain('2')
    expect(wrapper.find(`[data-test="brand-ad-library-all-wave-${WAVE}"]`).text()).toContain('(3)')
    wrapper.unmount()
    const staff = await mount(false)
    expect(staff.wrapper.find('[data-test="brand-ad-library-item-L1"]').exists()).toBe(true)
    expect(staff.wrapper.find('[data-test^="brand-ad-library-all-"]').exists()).toBe(false)
  })

  it('R.X.8: the newest wave is open, the other closed with its count; a press opens it and leaves the first as it is; one creator, one "Download all"', async () => {
    vi.mocked(clientReviewApi.library).mockResolvedValue({
      brand: { id: BRAND, name: 'Bolt' },
      items: ITEMS,
    })
    const { wrapper } = await mount()
    const fold = (id: string) => wrapper.find(`[data-test="brand-ad-library-fold-${id}"]`)
    const l4 = '[data-test="brand-ad-library-item-L4"]'
    expect(fold(WAVE).attributes('aria-expanded')).toBe('true')
    expect(fold('W8').attributes('aria-expanded')).toBe('false')
    expect(fold('W8').text()).toContain('Wave 8')
    expect(fold('W8').text()).toContain('1')
    expect(wrapper.find(l4).exists()).toBe(false)
    await fold('W8').trigger('click')
    expect(wrapper.find(l4).exists()).toBe(true)
    expect(wrapper.find('[data-test="brand-ad-library-item-L1"]').exists()).toBe(true)
    // Wave 8 has one creator: the wave's button only. Wave 7 has two, so each has a button (control).
    expect(wrapper.find('[data-test="brand-ad-library-all-wave-W8"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="brand-ad-library-all-creator-S3"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="brand-ad-library-all-creator-S2"]').exists()).toBe(true)
    await fold(WAVE).trigger('click')
    expect(wrapper.find('[data-test="brand-ad-library-item-L1"]').exists()).toBe(false)
    expect(wrapper.find(l4).exists()).toBe(true)
  })
})

describe('PL-8X walk: the batch page', () => {
  const page = () =>
    mountEditing(ClientBatchPage, { role: 'agency_manager', path: BATCH_PATH, features: ON })
  const text = (w: Awaited<ReturnType<typeof page>>['wrapper'], test: string): string =>
    w.find(`[data-test="${test}"]`).text()

  it('R.X.5 and R.X.6: a second sending says its own date and number; a first one says neither', async () => {
    vi.mocked(clientReviewApi.batch).mockResolvedValue(
      batch({
        send_count: 2,
        last_sent_at: '2026-11-05T09:00:00Z',
        last_sent_by: { id: 'U2', name: 'Omar Reed' },
      }),
    )
    const second = await page()
    const again = second.wrapper.text()
    expect(again).toMatch(/Sent again .*Nov.* by Omar Reed/)
    expect(again).not.toContain('Jess Taylor')
    expect(text(second.wrapper, 'client-batch-status')).toBe('Waiting for the client · sending 2')
    expect(text(second.wrapper, 'client-batch-step-sent')).toContain('Sent · sending 2')
    second.wrapper.unmount()

    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch())
    const first = await page()
    expect(first.wrapper.text()).toMatch(/Sent .*Oct.* by Jess Taylor/)
    expect(first.wrapper.text()).not.toContain('Sent again')
    expect(text(first.wrapper, 'client-batch-status')).toBe('Waiting for the client')
    expect(text(first.wrapper, 'client-batch-step-sent')).not.toContain('sending')
  })
})

describe('PL-8X walk R.X.9 and R.X.10: the client’s comment, agency side', () => {
  it('the editor’s tick shows, and the editor’s question stands in a frame marked internal; without them neither is there', async () => {
    const mount = () =>
      mountEditing(ClientBatchAdPage, {
        role: 'agency_manager',
        path: `${BATCH_PATH}/ads/IA`,
        features: ON,
      })
    vi.mocked(clientReviewApi.clientComments).mockResolvedValue({
      comments: [
        clientComment({
          done: true,
          internal_replies: [reviewReply({ id: 'Q1', body: 'Which logo do they mean?' })],
        }),
      ],
    })
    const asked = await mount()
    const frame = asked.wrapper.find(
      '[data-test="client-ad-client"] [data-test="client-ad-internal-replies-CC1"]',
    )
    expect(frame.text()).toContain('Internal (the client never sees this)')
    expect(frame.text()).toContain('Edna Editor')
    expect(frame.text()).toContain('Which logo do they mean?')
    // Not inside the thread the client reads.
    expect(
      asked.wrapper
        .findAll('[data-test="client-talk-replies-CC1"], [data-test="review-replies-CC1"]')
        .some((x) => x.text().includes('Which logo')),
    ).toBe(false)
    expect(asked.wrapper.find('[data-done="yes"]').exists()).toBe(true)
    asked.wrapper.unmount()

    vi.mocked(clientReviewApi.clientComments).mockResolvedValue({ comments: [clientComment()] })
    const plain = await mount()
    expect(plain.wrapper.find('[data-test^="client-ad-internal-replies-"]').exists()).toBe(false)
    expect(plain.wrapper.find('[data-done="yes"]').exists()).toBe(false)
  })
})

describe('PL-8X R.X.19: "Reply to the brand" and "Answer the editor"', () => {
  const asked = (over: Partial<ClientComment> = {}) =>
    clientComment({
      forwarded: true,
      internal_replies: [reviewReply({ id: 'Q1', body: 'Which logo do they mean?' })],
      can: { answer_editor: true },
      ...over,
    })
  const mount = (query = '', features = ON) =>
    mountEditing(ClientBatchAdPage, {
      role: 'agency_manager',
      path: `${BATCH_PATH}/ads/IA${query}`,
      features,
    })
  const given = (comments: ClientComment[], editor: { name: string } | null = { name: 'Edna' }) =>
    vi.mocked(clientReviewApi.clientComments).mockResolvedValue({ comments, editor })

  it('two actions that do not look alike: the internal one has the lock, its own class and stands in the internal frame', async () => {
    given([asked()])
    const { wrapper } = await mount()
    const brand = wrapper.find('[data-test="review-reply-open-CC1"]')
    const editor = wrapper.find('[data-test="answer-reply-open-CC1"]')
    expect(brand.text()).toBe('Reply to the brand')
    expect(editor.text()).toBe('Answer the editor · the client never sees this')
    expect(editor.find('.mdi-lock-outline').exists()).toBe(true)
    expect(brand.find('.mdi-lock-outline').exists()).toBe(false)
    expect(editor.classes()).toContain('reply-thread__start--internal')
    expect(brand.classes()).not.toContain('reply-thread__start--internal')
    const frame = wrapper.find('[data-test="client-ad-internal-replies-CC1"]')
    expect(frame.element.contains(editor.element)).toBe(true)
    expect(frame.element.contains(brand.element)).toBe(false)
  })

  it('the box says who reads it before anything is typed; the answer goes by the internal route only', async () => {
    given([asked()])
    vi.mocked(editingApi.addReply).mockResolvedValue({
      ...reviewReply({
        id: 'A1',
        body: 'The white one.',
        mine: true,
        author: { id: 'U1', name: 'Jess Taylor', is_editor: false },
      }),
      created: true,
    })
    const { wrapper } = await mount()
    expect(wrapper.find('[data-test="answer-reply-note-CC1"]').exists()).toBe(false)
    await wrapper.find('[data-test="answer-reply-open-CC1"]').trigger('click')
    expect(
      wrapper.find<HTMLTextAreaElement>('[data-test="answer-reply-input-CC1"] textarea').element
        .value,
    ).toBe('')
    expect(wrapper.find('[data-test="answer-reply-note-CC1"]').text()).toBe(
      'Only Edna, the editor, and your team read this. The client never sees it.',
    )
    await wrapper.find('[data-test="answer-reply-input-CC1"] textarea').setValue('The white one.')
    await wrapper.find('[data-test="answer-reply-send-CC1"]').trigger('click')
    await flushPromises()
    expect(editingApi.addReply).toHaveBeenCalledWith(
      'AGENCY',
      'CC1',
      expect.objectContaining({ body: 'The white one.' }),
    )
    expect(clientReviewApi.reply).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="client-ad-internal-replies-CC1"]').text()).toContain(
      'The white one.',
    )
    expect(wrapper.find('[data-test="review-replies-CC1"]').text()).not.toContain('The white one.')
  })

  it('"Reply to the brand" goes by the client route only, and its box says the brand will see it', async () => {
    given([asked()])
    vi.mocked(clientReviewApi.reply).mockResolvedValue({
      id: 'B1',
      body: 'We will fix it.',
      removed: false,
      author: { kind: 'agency', id: 'U1', name: 'Jess Taylor' },
      created_at: '2026-10-22T09:00:00Z',
      created: true,
    } as never)
    const { wrapper } = await mount()
    await wrapper.find('[data-test="review-reply-open-CC1"]').trigger('click')
    const box = wrapper.find('[data-test="review-reply-input-CC1"]')
    expect(box.html()).toContain('the brand will see it')
    await box.find('textarea').setValue('We will fix it.')
    await wrapper.find('[data-test="review-reply-send-CC1"]').trigger('click')
    await flushPromises()
    expect(clientReviewApi.reply).toHaveBeenCalledTimes(1)
    expect(editingApi.addReply).not.toHaveBeenCalled()
  })

  it('no editor on the job: the line names nobody; nothing asked or closed by the server: no "Answer the editor"', async () => {
    given([asked()], null)
    const nobody = await mount()
    await nobody.wrapper.find('[data-test="answer-reply-open-CC1"]').trigger('click')
    expect(nobody.wrapper.find('[data-test="answer-reply-note-CC1"]').text()).toBe(
      'Only the editor and your team read this. The client never sees it.',
    )
    nobody.wrapper.unmount()
    given([asked({ can: { answer_editor: false } })])
    const closed = await mount()
    expect(closed.wrapper.text()).toContain('Which logo do they mean?') // control: the question is there
    expect(closed.wrapper.find('[data-test="answer-reply-open-CC1"]').exists()).toBe(false)
    closed.wrapper.unmount()
    given([clientComment({ internal_replies: [], can: { answer_editor: false } })])
    const plain = await mount()
    expect(plain.wrapper.find('[data-test="review-reply-open-CC1"]').exists()).toBe(true)
    expect(plain.wrapper.find('[data-test^="answer-"]').exists()).toBe(false)
  })

  it('?ask= brings that question into view, marked and never folded; the address lets go of it', async () => {
    const seen: string[] = []
    Element.prototype.scrollIntoView = function (this: Element) {
      seen.push(this.getAttribute('data-test') ?? '')
    }
    const many = ['Q1', 'Q2', 'Q3', 'Q4', 'Q5'].map((id) => reviewReply({ id, body: `Text ${id}` }))
    given([clientComment({ id: 'CC0' }), asked({ internal_replies: many })])
    const { wrapper, router } = await mount('?talk=client&ask=Q1')
    const q1 = wrapper.find('[data-test="answer-reply-Q1"]')
    expect(q1.exists()).toBe(true) // five replies: the first two are folded without `ask`
    expect(q1.classes()).toContain('reply-thread__item--focus')
    expect(wrapper.find('[data-test="answer-reply-Q2"]').classes()).not.toContain(
      'reply-thread__item--focus',
    )
    expect(seen.at(-1)).toBe('answer-reply-Q1')
    expect(router.currentRoute.value.query).toEqual({ talk: 'client' })
    // The bell of another question, pressed while the page is open: it reads again and goes there.
    const before = vi.mocked(clientReviewApi.clientComments).mock.calls.length
    await router.replace({ query: { ask: 'Q5' } })
    await flushPromises()
    expect(vi.mocked(clientReviewApi.clientComments).mock.calls.length).toBe(before + 1)
    expect(seen.at(-1)).toBe('answer-reply-Q5')
    wrapper.unmount()
    const plain = await mount()
    expect(plain.wrapper.find('[data-test="answer-reply-Q1"]').exists()).toBe(false) // control: folded
    expect(plain.wrapper.find('.reply-thread__item--focus').exists()).toBe(false)
  })

  it('a bell of another batch, pressed here: that batch is read', async () => {
    given([asked()])
    const { router } = await mount()
    const other = '01BATCH000000000000000000B'
    await router.push(`/brands/${BRAND}/waves/${WAVE}/client-batches/${other}/ads/IA?ask=Q1`)
    await flushPromises()
    expect(clientReviewApi.batch).toHaveBeenLastCalledWith('AGENCY', other)
    expect(clientReviewApi.clientComments).toHaveBeenLastCalledWith('AGENCY', other, 'IA')
  })
})
