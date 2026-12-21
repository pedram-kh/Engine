/**
 * PL-8 Stage 2 Session B — the agency's client review screens: the Client batches card and "Send to client" on the wave's Deliverables
 * page (2a, 2b), the batch page with the brand's feedback (2b, 2c), the brand's Ad library tab (2d) and the editor's "From the client"
 * block (2e). With `features.client_ad_review` off each page gains no node and makes no client-batch request (one test per page).
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { EditingDeliverables } from '@catalyst/api-client'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { deliverables: vi.fn(), play: vi.fn(), download: vi.fn() },
}))
vi.mock('@/modules/editing/api/clientReview.api', () => ({
  clientReviewApi: {
    batches: vi.fn(),
    send: vi.fn(),
    batch: vi.fn(),
    setDownloads: vi.fn(),
    withdraw: vi.fn(),
    sendAgain: vi.fn(),
    feedback: vi.fn(),
    clientComments: vi.fn(),
    reply: vi.fn(),
    sendToEditor: vi.fn(),
    library: vi.fn(),
    libraryPlay: vi.fn(),
    libraryDownload: vi.fn(),
  },
}))
vi.mock('@/modules/editing/jobView', async (orig) => ({
  ...(await orig<typeof import('@/modules/editing/jobView')>()),
  followLink: vi.fn(),
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import {
  clientReviewApi,
  type ClientBatch,
  type ClientBatchItem,
  type ClientFeedback,
  type ClientLibrary,
} from '@/modules/editing/api/clientReview.api'
import { createI18n } from 'vue-i18n'

import { loadLocaleMessages } from '@/core/i18n'
import {
  batchSteps,
  canSendAgain,
  canWithdraw,
  countWords,
  decisionCounts,
} from '@/modules/editing/clientBatchView'
import { deliverables, mountEditing } from '@/modules/editing/editingTestKit'
import { followLink } from '@/modules/editing/jobView'
import BrandAdLibrary from './components/BrandAdLibrary.vue'
import ClientBatchPage from './pages/ClientBatchPage.vue'
import WaveDeliverablesPage from './pages/WaveDeliverablesPage.vue'

const WAVE = '01WAVE0000000000000000000A'
const BRAND = '01BRAND000000000000000000A'
const DELIVERABLES = `/brands/${BRAND}/waves/${WAVE}/deliverables`
const BATCH_PATH = `/brands/${BRAND}/waves/${WAVE}/client-batches/01BATCH000000000000000000A`
const ON = { editing: true, client_ad_review: true }
const OFF = { editing: true, client_ad_review: false }

function approvedDeliverables(): EditingDeliverables {
  const d = deliverables()
  for (const g of d.creators)
    for (const j of g.jobs) {
      j.state = 'approved'
      j.ads = j.ads.map((a, i) => ({
        ...a,
        state: 'approved',
        current_version: a.current_version ?? {
          id: `V${j.id}${i}`,
          number: 1,
          thumbnail: false,
          thumbnail_url: null,
        },
      }))
    }
  d.ready_for_client = true
  d.not_ready_reason = null
  return d
}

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
    id: '01ITEM0000000000000000000A',
    label: 'Lucia H. · Hook A',
    send_number: 1,
    job: 'JOBA',
    ad: 'ADA1',
    creator: { name: 'Lucia Horváthová' },
    sent_version: cut('VA1', 1),
    current_version: cut('VA1', 1),
    internal_open: false,
    newer_version: false,
    thumbnail_url: null,
    in_sending: true,
    client_decision: null,
    retired: false,
    hook_changed: false,
    ...over,
  }
}

function batch(over: Partial<ClientBatch> = {}): ClientBatch {
  return {
    id: '01BATCH000000000000000000A',
    name: 'October batch',
    state: 'sent',
    status: 'with_client',
    downloads_enabled: true,
    note: 'Hooks B and C are new.',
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

const NO_FEEDBACK: ClientFeedback = {
  batch: { id: '01BATCH000000000000000000A', name: 'October batch', state: 'sent', send_count: 1 },
  submissions: [],
}

const SUBMISSION = {
  id: '01SUB00000000000000000000A',
  send_number: 1,
  submitted_at: '2026-10-21T09:00:00Z',
  by: { name: 'Anna Kowalski' },
  counts: { approved: 0, changes_requested: 1, comments: 2 },
  forwarded_at: null,
  forwarded_by: null,
  can_send_to_editor: true,
}

beforeEach(() => {
  document.body.innerHTML = ''
  vi.clearAllMocks()
  vi.mocked(editingApi.deliverables).mockResolvedValue(approvedDeliverables())
  vi.mocked(clientReviewApi.batches).mockResolvedValue({
    wave: { id: WAVE, name: 'Wave 7' },
    batches: [],
  })
  vi.mocked(clientReviewApi.batch).mockResolvedValue(batch())
  vi.mocked(clientReviewApi.feedback).mockResolvedValue(NO_FEEDBACK)
})

describe('flag off: no node and no request (one test per page)', () => {
  it('the Deliverables page: no Client batches card and no client-batch request', async () => {
    const off = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: DELIVERABLES,
      features: OFF,
    })
    expect(off.wrapper.find('[data-test="client-batches"]').exists()).toBe(false)
    expect(off.wrapper.find('[data-test="send-to-client-open"]').exists()).toBe(false)
    expect(clientReviewApi.batches).not.toHaveBeenCalled()
    // The page is the PL-7 page: its "comes in a later update" line is still there.
    expect(off.wrapper.find('[data-test="deliverables-ready-later"]').exists()).toBe(true)
    const offHtml = off.wrapper.html()
    off.wrapper.unmount()
    // Control: on, the card is there and the list is read.
    const on = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_admin',
      path: DELIVERABLES,
      features: ON,
    })
    expect(on.wrapper.find('[data-test="client-batches"]').exists()).toBe(true)
    expect(clientReviewApi.batches).toHaveBeenCalledWith('AGENCY', WAVE)
    expect(on.wrapper.find('[data-test="deliverables-ready-later"]').exists()).toBe(false)
    expect(offHtml).not.toContain('client-batches')
  })

  it('the batch page: leaves for the wave before any request', async () => {
    const { wrapper, router } = await mountEditing(ClientBatchPage, {
      role: 'agency_admin',
      path: BATCH_PATH,
      features: OFF,
    })
    expect(wrapper.find('[data-test="client-batch-page"]').exists()).toBe(false)
    expect(clientReviewApi.batch).not.toHaveBeenCalled()
    expect(clientReviewApi.feedback).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('waves.detail')
  })
})

describe('Send to client (2a)', () => {
  it('admin and manager send; staff see the button disabled with a line', async () => {
    for (const role of ['agency_admin', 'agency_manager'] as const) {
      const { wrapper } = await mountEditing(WaveDeliverablesPage, {
        role,
        path: DELIVERABLES,
        features: ON,
      })
      expect(
        wrapper.find('[data-test="send-to-client-open"]').attributes('disabled'),
        role,
      ).toBeUndefined()
      expect(wrapper.find('[data-test="send-to-client-staff"]').exists(), role).toBe(false)
      wrapper.unmount()
    }
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_staff',
      path: DELIVERABLES,
      features: ON,
    })
    expect(wrapper.find('[data-test="send-to-client-open"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('[data-test="send-to-client-staff"]').text()).toBe(
      'Only an admin or a manager can send ads to the client.',
    )
  })

  it('sends the ticked creators with the name, downloads and the message; a creator in a live batch is disabled with its name', async () => {
    vi.mocked(clientReviewApi.batches).mockResolvedValue({
      wave: { id: WAVE, name: 'Wave 7' },
      batches: [batch({ items: [] })],
    })
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ items: [item({ job: 'JOBB' })] }))
    vi.mocked(clientReviewApi.send).mockResolvedValue(batch({ id: '01BATCH000000000000000000B' }))
    const { wrapper } = await mountEditing(WaveDeliverablesPage, {
      role: 'agency_manager',
      path: DELIVERABLES,
      features: ON,
    })
    await wrapper.find('[data-test="send-to-client-open"]').trigger('click')
    await flushPromises()
    // The dialog is drawn into document.body.
    const q = (sel: string): HTMLElement => document.querySelector(sel) as HTMLElement
    expect(q('[data-test="send-to-client-held-JOBB"]').textContent?.trim()).toBe(
      'Already with the client in "October batch".',
    )
    expect((q('[data-test="send-to-client-job-JOBB"] input') as HTMLInputElement).disabled).toBe(
      true,
    )
    // Control: the creator not held is enabled and ticked.
    expect((q('[data-test="send-to-client-job-JOBA"] input') as HTMLInputElement).disabled).toBe(
      false,
    )
    expect(q('[data-test="send-to-client-held-JOBA"]')).toBeNull()
    const typeInto = async (
      el: HTMLInputElement | HTMLTextAreaElement,
      v: string,
    ): Promise<void> => {
      el.value = v
      el.dispatchEvent(new Event('input'))
      await flushPromises()
    }
    await typeInto(
      q('[data-test="send-to-client-name"] input') as HTMLInputElement,
      'November batch',
    )
    await typeInto(
      q('[data-test="send-to-client-note"] textarea') as HTMLTextAreaElement,
      'Review by Friday',
    )
    q('[data-test="send-to-client-send"]').click()
    await flushPromises()
    expect(clientReviewApi.send).toHaveBeenCalledWith('AGENCY', WAVE, {
      name: 'November batch',
      jobs: ['JOBA'],
      downloads_enabled: true,
      note: 'Review by Friday',
    })
  })
})

describe('the batch page (2b, 2c)', () => {
  it('states and counts, the R.5.13 and R.5.14 marks, the newer-version line', async () => {
    vi.mocked(clientReviewApi.batch).mockResolvedValue(
      batch({
        items: [
          item({ id: 'I1', client_decision: 'approved', hook_changed: true }),
          item({
            id: 'I2',
            label: 'Lucia H. · Hook B',
            newer_version: true,
            current_version: cut('VB2', 2),
          }),
          item({
            id: 'I3',
            label: 'Lucia H. · Hook C',
            retired: true,
            client_decision: 'changes_requested',
          }),
        ],
      }),
    )
    const { wrapper } = await mountEditing(ClientBatchPage, {
      role: 'agency_manager',
      path: BATCH_PATH,
      features: ON,
    })
    expect(wrapper.find('[data-test="client-batch-status"]').text()).toBe('Waiting for the client')
    // R.5.14: the retired item does not count (2 of 3), and reads "Retired" instead of its old decision.
    expect(wrapper.find('[data-test="client-batch-counts"]').text()).toBe(
      '2 ads · 1 approved · 0 changes asked',
    )
    expect(wrapper.find('[data-test="client-batch-retired-I3"]').text()).toBe('Retired')
    expect(wrapper.find('[data-test="client-batch-retired-I1"]').exists()).toBe(false)
    // R.5.13
    expect(wrapper.find('[data-test="client-batch-hook-changed-I1"]').text()).toBe(
      'The hook words changed after this was sent.',
    )
    expect(wrapper.find('[data-test="client-batch-hook-changed-I2"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="client-batch-newer-I2"]').text()).toBe(
      'A newer version exists than the one the client has (V2).',
    )
    expect(wrapper.find('[data-test="client-batch-newer-I1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="client-batch-note"]').text()).toContain(
      'Hooks B and C are new.',
    )
  })

  it('Withdraw shows while no Submit exists and is gone once one does (R.5.9); staff never see it', async () => {
    const first = await mountEditing(ClientBatchPage, {
      role: 'agency_manager',
      path: BATCH_PATH,
      features: ON,
    })
    expect(first.wrapper.find('[data-test="client-batch-withdraw"]').exists()).toBe(true)
    first.wrapper.unmount()
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ submissions: [SUBMISSION] }))
    const after = await mountEditing(ClientBatchPage, {
      role: 'agency_manager',
      path: BATCH_PATH,
      features: ON,
    })
    expect(after.wrapper.find('[data-test="client-batch-withdraw"]').exists()).toBe(false)
    after.wrapper.unmount()
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch())
    const staff = await mountEditing(ClientBatchPage, {
      role: 'agency_staff',
      path: BATCH_PATH,
      features: ON,
    })
    expect(staff.wrapper.find('[data-test="client-batch-withdraw"]').exists()).toBe(false)
    expect(staff.wrapper.find('[data-test="client-batch-staff"]').exists()).toBe(true)
  })

  it('the feedback: decision, name, note; Send to editor forwards the notes of the "changes" ads only', async () => {
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ submissions: [SUBMISSION] }))
    vi.mocked(clientReviewApi.feedback).mockResolvedValue({
      ...NO_FEEDBACK,
      submissions: [
        {
          ...SUBMISSION,
          items: [
            {
              item: 'I1',
              label: 'Lucia H. · Hook A',
              job: 'JOBA',
              ad: 'ADA1',
              creator: { name: 'Lucia Horváthová' },
              version_number: 1,
              sent_version: cut('VA1', 1),
              decision: 'changes_requested',
              note: 'Make the logo bigger',
              by: { name: 'Anna Kowalski' },
              comment_count: 2,
            },
          ],
        },
      ],
    })
    vi.mocked(clientReviewApi.sendToEditor).mockResolvedValue({ submission: SUBMISSION, jobs: [] })
    const { wrapper } = await mountEditing(ClientBatchPage, {
      role: 'agency_manager',
      path: BATCH_PATH,
      features: ON,
    })
    const fb = wrapper.find('[data-test="client-feedback-item-I1"]')
    expect(fb.text()).toContain('Changes asked')
    expect(fb.text()).toContain('Anna Kowalski')
    expect(wrapper.find('[data-test="client-feedback-note-I1"]').text()).toBe(
      'Make the logo bigger',
    )
    await wrapper.find(`[data-test="client-forward-open-${SUBMISSION.id}"]`).trigger('click')
    await wrapper.find('[data-test="client-forward-note-I1"] textarea').setValue('Logo at 20%')
    await wrapper.find(`[data-test="client-forward-send-${SUBMISSION.id}"]`).trigger('click')
    await flushPromises()
    expect(clientReviewApi.sendToEditor).toHaveBeenCalledWith('AGENCY', SUBMISSION.id, {
      I1: 'Logo at 20%',
    })
  })

  it('R.6.2: both conversations of an ad open on the ad’s own page, in the player', async () => {
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ submissions: [SUBMISSION] }))
    vi.mocked(clientReviewApi.feedback).mockResolvedValue({
      ...NO_FEEDBACK,
      submissions: [
        {
          ...SUBMISSION,
          items: [
            {
              item: 'I1',
              label: 'Lucia H. · Hook A',
              job: 'JOBA',
              ad: 'ADA1',
              creator: { name: 'Lucia Horváthová' },
              version_number: 1,
              sent_version: cut('VA1', 1),
              decision: 'changes_requested',
              note: null,
              by: { name: 'Anna Kowalski' },
              comment_count: 1,
            },
          ],
        },
      ],
    })
    const { wrapper } = await mountEditing(ClientBatchPage, {
      role: 'agency_staff',
      path: BATCH_PATH,
      features: ON,
    })
    expect(wrapper.find('[data-test="client-feedback-thread-I1"]').attributes('href')).toBe(
      `${BATCH_PATH}/ads/I1?talk=client`,
    )
    expect(wrapper.find('[data-test="client-feedback-internal-I1"]').attributes('href')).toBe(
      `${BATCH_PATH}/ads/I1?talk=internal`,
    )
    expect(
      wrapper.find('[data-test="client-batch-open-01ITEM0000000000000000000A"]').attributes('href'),
    ).toBe(`${BATCH_PATH}/ads/01ITEM0000000000000000000A`)
  })

  it('the empty, loading and error states', async () => {
    vi.mocked(clientReviewApi.batch).mockResolvedValue(batch({ items: [] }))
    const empty = await mountEditing(ClientBatchPage, {
      role: 'agency_admin',
      path: BATCH_PATH,
      features: ON,
    })
    expect(empty.wrapper.find('[data-test="client-batch-empty"]').exists()).toBe(true)
    expect(empty.wrapper.find('[data-test="client-feedback-empty"]').exists()).toBe(true)
    empty.wrapper.unmount()
    vi.mocked(clientReviewApi.batch).mockRejectedValue(new Error('down'))
    const err = await mountEditing(ClientBatchPage, {
      role: 'agency_admin',
      path: BATCH_PATH,
      features: ON,
    })
    expect(err.wrapper.find('[data-test="client-batch-error"]').exists()).toBe(true)
  })
})

describe('the batch rules (clientBatchView)', () => {
  it('Withdraw and Send again, each with its positive control', () => {
    expect(canWithdraw(batch())).toBe(true)
    expect(canWithdraw(batch({ submissions: [SUBMISSION] }))).toBe(false)
    // R.6.5: the server's word decides (it leaves retired ads out, R.5.14, and waits for the agency's approval).
    expect(canSendAgain(batch({ status: 'send_again' }))).toBe(true)
    for (const status of ['with_client', 'feedback', 'with_editor', 'new_version'] as const)
      expect(canSendAgain(batch({ status })), status).toBe(false)
  })

  it('R.6.5 b: the steps: one current, the ones before it done; approved is all done; withdrawn has none', () => {
    const now = (s: Parameters<typeof batchSteps>[0]): string[] =>
      batchSteps(s)
        .filter((x) => x.current)
        .map((x) => x.key)
    expect(now('with_client')).toEqual(['sent'])
    expect(now('feedback')).toEqual(['feedback'])
    expect(now('with_editor')).toEqual(['editor'])
    expect(now('new_version')).toEqual(['review'])
    expect(now('send_again')).toEqual(['again'])
    expect(now('approved')).toEqual(['approved'])
    expect(batchSteps('withdrawn')).toEqual([])
    expect(batchSteps('with_editor').map((s) => s.done)).toEqual([
      true,
      true,
      false,
      false,
      false,
      false,
    ])
    expect(batchSteps('approved').every((s) => s.done)).toBe(true)
  })
})

describe('R.5.21: the counts are of the whole batch', () => {
  it('after Send again: B and C approved in sending 1 count as approved; A’s new version is open', () => {
    const kept = (id: string) => item({ id, in_sending: false, client_decision: 'approved' })
    const fresh = item({ id: 'i9', in_sending: true, client_decision: null })
    expect(decisionCounts(batch({ items: [kept('i1'), kept('i2'), fresh] }))).toEqual({
      total: 3,
      approved: 2,
      changes: 0,
      open: 1,
    })
    // A retired ad does not count (R.5.14), whatever its decision.
    const retired = item({ id: 'i8', retired: true, client_decision: 'approved' })
    expect(decisionCounts(batch({ items: [kept('i1'), retired, fresh] }))).toEqual({
      total: 2,
      approved: 1,
      changes: 0,
      open: 1,
    })
  })
})

describe('the count lines take each count’s own plural (the walk stack read "1 changes asked")', () => {
  it('English: one of each is singular, two are plural; Slovak keeps its label line with the raw numbers', async () => {
    // A composition-mode instance with the real English and Slovak messages (typed by hand: the overloads expect the app's schema).
    const i = createI18n({
      legacy: false,
      locale: 'en',
      messages: { en: await loadLocaleMessages('en'), sk: await loadLocaleMessages('sk') },
    } as never) as unknown as {
      global: { t: Parameters<typeof countWords>[0]; locale: { value: string } }
    }
    const t = i.global.t
    const line = (key: string, c: Parameters<typeof countWords>[1]): string =>
      i.global.t(`app.editing.client.${key}.counts`, countWords(t, c))
    expect(line('feedback', { approved: 2, changes: 1, comments: 1 })).toBe(
      '2 approved · 1 change asked · 1 comment',
    )
    expect(line('feedback', { approved: 1, changes: 2, comments: 2 })).toBe(
      '1 approved · 2 changes asked · 2 comments',
    )
    expect(line('rail', { total: 1, approved: 0, changes: 1 })).toBe(
      '1 ad · 0 approved · 1 change asked',
    )
    i.global.locale.value = 'sk'
    expect(line('rail', { total: 3, approved: 2, changes: 1 })).toBe(
      'Reklamy: 3 · schválené: 2 · požadované zmeny: 1',
    )
  })
})

describe('the Ad library (2d)', () => {
  const LIB: ClientLibrary = {
    brand: { id: BRAND, name: 'Bolt Food' },
    items: [
      {
        id: 'L1',
        label: 'Lucia H. · Hook A',
        wave: { id: WAVE, name: 'Wave 7' },
        creator: { id: 'SLOT1', name: 'Lucia Horváthová' },
        version: { number: 1, duration_ms: 19_000 },
        thumbnail_url: 'https://media.example.test/t.jpg?X-Amz-Signature=abc',
        approved_in: { batch: { id: 'B', name: 'October batch' } },
        downloadable: true,
      },
    ],
  }

  it('by wave and creator; download for admin and manager only; no signed link in the markup', async () => {
    vi.mocked(clientReviewApi.library).mockResolvedValue(LIB)
    vi.mocked(clientReviewApi.libraryDownload).mockResolvedValue({
      url: 'https://x.example.test/f',
      expires_in: 300,
    })
    const manager = await mountEditing(BrandAdLibrary, {
      role: 'agency_manager',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload: true },
    })
    expect(manager.wrapper.text()).toContain('Wave 7')
    expect(manager.wrapper.text()).toContain('Lucia Horváthová')
    expect(manager.wrapper.text()).toContain('0:19')
    expect(manager.wrapper.html()).not.toMatch(/X-Amz-Signature/)
    await manager.wrapper.find('[data-test="brand-ad-library-download-L1"]').trigger('click')
    await flushPromises()
    expect(followLink).toHaveBeenCalledWith('https://x.example.test/f')
    manager.wrapper.unmount()
    const staff = await mountEditing(BrandAdLibrary, {
      role: 'agency_staff',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload: false },
    })
    expect(staff.wrapper.find('[data-test="brand-ad-library-download-L1"]').exists()).toBe(false)
    expect(staff.wrapper.find('[data-test="brand-ad-library-play-L1"]').exists()).toBe(true)
  })

  it('RQ8: an ad from a batch with downloads off still downloads for the manager; staff still get no download', async () => {
    const off: ClientLibrary = { ...LIB, items: [{ ...LIB.items[0]!, downloadable: false }] }
    vi.mocked(clientReviewApi.library).mockResolvedValue(off)
    const manager = await mountEditing(BrandAdLibrary, {
      role: 'agency_manager',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload: true },
    })
    expect(manager.wrapper.find('[data-test="brand-ad-library-download-L1"]').exists()).toBe(true)
    manager.wrapper.unmount()
    const staff = await mountEditing(BrandAdLibrary, {
      role: 'agency_staff',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload: false },
    })
    expect(staff.wrapper.find('[data-test="brand-ad-library-download-L1"]').exists()).toBe(false)
    expect(staff.wrapper.find('[data-test="brand-ad-library-play-L1"]').exists()).toBe(true)
  })

  it('empty and error states', async () => {
    vi.mocked(clientReviewApi.library).mockResolvedValue({ ...LIB, items: [] })
    const empty = await mountEditing(BrandAdLibrary, {
      role: 'agency_manager',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload: true },
    })
    expect(empty.wrapper.find('[data-test="brand-ad-library-empty"]').exists()).toBe(true)
    empty.wrapper.unmount()
    vi.mocked(clientReviewApi.library).mockRejectedValue(new Error('down'))
    const err = await mountEditing(BrandAdLibrary, {
      role: 'agency_manager',
      path: `/brands/${BRAND}`,
      features: ON,
      props: { agencyId: 'AGENCY', brandId: BRAND, canDownload: true },
    })
    expect(err.wrapper.find('[data-test="brand-ad-library-error"]').exists()).toBe(true)
  })
})

describe('staging walk B9: "Send to client" only when there is something to send', () => {
  const open = () =>
    mountEditing(WaveDeliverablesPage, { role: 'agency_admin', path: DELIVERABLES, features: ON })

  it('no job has all its ads approved: the button is off and says why', async () => {
    const d = approvedDeliverables()
    for (const g of d.creators)
      for (const j of g.jobs) j.ads[0] = { ...j.ads[0]!, state: 'in_review' }
    vi.mocked(editingApi.deliverables).mockResolvedValue(d)
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="send-to-client-open"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('[data-test="send-to-client-none-ready"]').text()).toBe(
      'No script has all its ads approved yet.',
    )
  })

  it('one job is fully approved although another is not: the button works and there is no such line', async () => {
    const d = approvedDeliverables()
    const other = d.creators.flatMap((g) => g.jobs)[1]!
    other.ads[0] = { ...other.ads[0]!, state: 'in_review' }
    vi.mocked(editingApi.deliverables).mockResolvedValue(d)
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="send-to-client-open"]').attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[data-test="send-to-client-none-ready"]').exists()).toBe(false)
  })

  it('all approved, all with the client: the older line, not the new one', async () => {
    vi.mocked(clientReviewApi.batches).mockResolvedValue({
      wave: { id: WAVE, name: 'Wave 7' },
      batches: [batch({ items: [] })],
    })
    vi.mocked(clientReviewApi.batch).mockResolvedValue(
      batch({
        items: approvedDeliverables()
          .creators.flatMap((g) => g.jobs)
          .map((j) => item({ id: `I${j.id}`, job: j.id })),
      }),
    )
    const { wrapper } = await open()
    expect(wrapper.find('[data-test="send-to-client-open"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('[data-test="send-to-client-all-held"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="send-to-client-none-ready"]').exists()).toBe(false)
  })
})

describe('staging walk C13 and C15: the two parts of Deliverables and the green line', () => {
  const done = { count: 4, approved_at: '2026-12-21T10:00:00Z' }
  const page = (features: typeof ON) =>
    mountEditing(WaveDeliverablesPage, { role: 'agency_admin', path: DELIVERABLES, features })

  it('two titled parts, and one line once the client approved every ad', async () => {
    vi.mocked(editingApi.deliverables).mockResolvedValue({
      ...approvedDeliverables(),
      client_approved: done,
    })
    const { wrapper } = await page(ON)
    expect(wrapper.get('[data-test="deliverables-part-editor"]').text()).toBe('1. From the editor')
    expect(wrapper.get('[data-test="deliverables-part-client"]').text()).toBe('2. To the client')
    expect(wrapper.get('[data-test="ads-client-approved"]').text()).toBe(
      'All 4 ads approved by the client on Dec 21, 2026',
    )
  })

  it('not every ad is approved by the client: no line', async () => {
    vi.mocked(editingApi.deliverables).mockResolvedValue({
      ...approvedDeliverables(),
      client_approved: null,
    })
    const { wrapper } = await page(ON)
    expect(wrapper.find('[data-test="deliverables-part-client"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="ads-client-approved"]').exists()).toBe(false)
  })

  it('client ad review off: the page has no parts', async () => {
    const { wrapper } = await page(OFF)
    expect(wrapper.find('[data-test="deliverables-view"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="deliverables-part-editor"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="deliverables-part-client"]').exists()).toBe(false)
  })
})
