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
    expect(link.text()).toBe('Sent to the client in October batch')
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
    q('[data-test="client-ad-preview-video"]')?.dispatchEvent(new Event('loadstart'))
    expect(document.body.innerHTML).not.toContain('X-Amz-Signature')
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
})
