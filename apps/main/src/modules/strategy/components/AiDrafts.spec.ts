/**
 * PL-9.1 Stage 2 — the AI drafts on the USPs step and the matrix step: with the flag off nothing (no node, no request); asking, the
 * running state read again every three seconds, the drafts in their own box, editing, accepting, throwing away, several together, the
 * "too long" rule, and every refusal as a sentence in place. The server is mocked; no AI is called.
 */
import { ApiError, type AiDraft, type AiDraftPage, type AiRun } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: { listUsps: vi.fn(), matrix: vi.fn() },
}))
vi.mock('../api/ai.api', () => ({
  aiApi: {
    status: vi.fn(),
    page: vi.fn(),
    ask: vi.fn(),
    run: vi.fn(),
    edit: vi.fn(),
    accept: vi.fn(),
    throwAway: vi.fn(),
  },
}))
vi.mock('@/modules/brands/api/questionnaire.api', () => ({
  questionnaireApi: { show: vi.fn(), useUsps: vi.fn() },
}))
vi.mock('@/modules/brands/api/brandFiles.api', () => ({
  brandFilesApi: { list: vi.fn(), initUpload: vi.fn(), completeUpload: vi.fn() },
}))

import { brandFilesApi } from '@/modules/brands/api/brandFiles.api'
import { aiApi } from '../api/ai.api'
import { strategyApi } from '../api/strategy.api'
import { reasonText } from '../aiLogic'
import {
  AGENCY_ULID,
  BRAND_ULID,
  makeMatrix,
  makeMatrixCell,
  makePersona,
  makeSummary,
  makeUsps,
  mountStrategy,
  overlay,
  WAVE_ULID,
} from '../strategyTestKit'
import AiAskDialog from './AiAskDialog.vue'
import MatrixStep from './MatrixStep.vue'
import UspsStep from './UspsStep.vue'

const SCOPE = { agencyId: AGENCY_ULID, brandId: BRAND_ULID, waveId: WAVE_ULID }
const HOSTILE = '<img src=x onerror=alert(1)>'
const MATRIX_ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/matrix`

function run(over: Partial<AiRun> = {}): AiRun {
  return {
    id: '01RUN000000000000000000001',
    kind: 'usps',
    state: 'done',
    reason: null,
    asked_by: 'Sam Agency',
    asked_at: new Date().toISOString(),
    finished_at: new Date(Date.now() + 5000).toISOString(),
    with_file: false,
    ...over,
  }
}
function uspDraft(n: number, over: Partial<AiDraft> = {}): AiDraft {
  return {
    id: `01DRAFT00000000000000000${String(n).padStart(2, '0')}`,
    kind: 'usps',
    state: 'proposed',
    position: n,
    persona: null,
    usp: null,
    content: {
      title: `Draft ${n}`,
      explainer: `Explains ${n}`,
      creative_angle: null,
      copy_seed: `Seed ${n}`,
    },
    edited: false,
    too_long: [],
    has_code: [],
    became: null,
    ...over,
  }
}
function page(over: Partial<AiDraftPage> = {}): AiDraftPage {
  return {
    run: run(),
    drafts: [],
    changed_since: false,
    approved: false,
    client_sees: false,
    ...over,
  }
}
function status(budget: Record<string, unknown> = {}, available = true): void {
  vi.mocked(aiApi.status).mockResolvedValue({
    data: {
      available,
      budget: {
        limit_set: true,
        nearly_used: false,
        used_up: false,
        used_cents: 120,
        limit_cents: 5000,
        ...budget,
      },
      file_max_bytes: 20 * 1024 * 1024,
    },
  })
}
function refusal(code: string, http = 409): ApiError {
  return new ApiError({ status: http, code, message: code, details: [], requestId: null } as never)
}

const usps = makeUsps(2)

async function mountUsps(opts: { ai?: boolean; role?: 'agency_admin' | 'agency_staff' } = {}) {
  vi.mocked(strategyApi.listUsps).mockResolvedValue({ data: usps })
  const w = await mountStrategy(
    UspsStep,
    { summary: makeSummary({ usp_count: 2 }) },
    {
      ...(opts.ai === undefined ? {} : { ai: opts.ai }),
      role: opts.role ?? 'agency_admin',
    },
  )
  await flushPromises()
  return w
}
async function click(selector: string): Promise<void> {
  const el = overlay(selector)
  if (el === null) throw new Error(`no ${selector}`)
  el.click()
  await flushPromises()
}
async function openAsk(w: Awaited<ReturnType<typeof mountUsps>>): Promise<void> {
  await w.get('[data-test="ai-ask"]').trigger('click')
  await flushPromises()
}

beforeEach(() => {
  vi.clearAllMocks()
  status()
  vi.mocked(aiApi.page).mockResolvedValue({ data: page({ run: null }) })
  vi.mocked(brandFilesApi.list).mockResolvedValue({
    data: [],
    meta: { total: 0, page: 1, per_page: 100, last_page: 1 },
  })
})
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})

describe('flag off: the pages are what they were', () => {
  function noRequest(): void {
    for (const call of Object.values(aiApi)) expect(call).not.toHaveBeenCalled()
  }
  function nodes(el: Element): string[] {
    const out: string[] = []
    const walk = document.createTreeWalker(el, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_COMMENT)
    while (walk.nextNode() !== null) {
      const n = walk.currentNode
      out.push(
        n instanceof Element
          ? n.tagName + (n.getAttribute('data-test') ?? '')
          : `#${n.nodeValue ?? ''}`,
      )
    }
    return out
  }

  it('USPs: no node, no comment, no request; with the flag on there are (control)', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [uspDraft(1)] }) })
    const without = await mountUsps()
    const before = nodes(without.element)
    without.unmount()
    const off = await mountUsps({ ai: false })
    noRequest()
    expect(nodes(off.element)).toEqual(before)
    expect(off.html()).not.toContain('data-test="ai-')
    off.unmount()

    const on = await mountUsps({ ai: true })
    expect(aiApi.page).toHaveBeenCalledWith(SCOPE, 'usps', null)
    expect(on.findAll('[data-test="ai-ask"]')).toHaveLength(1)
    expect(nodes(on.element).length).toBeGreaterThan(before.length)
    on.unmount()
  })

  it('matrix: no node, no comment, no request; with the flag on there are (control)', async () => {
    const p1 = makePersona(1, 'SK')
    vi.mocked(strategyApi.matrix).mockResolvedValue({ data: makeMatrix('SK', usps, [p1], []) })
    const open = (ai?: boolean) =>
      mountStrategy(
        MatrixStep,
        { summary: makeSummary({}) },
        { route: MATRIX_ROUTE, ...(ai === undefined ? {} : { ai }) },
      )
    const without = await open()
    await flushPromises()
    const before = nodes(without.element)
    without.unmount()
    const off = await open(false)
    await flushPromises()
    noRequest()
    expect(nodes(off.element)).toEqual(before)
    expect(off.html()).not.toContain('data-test="ai-')
    off.unmount()

    const on = await open(true)
    await flushPromises()
    expect(aiApi.page).toHaveBeenCalledWith(SCOPE, 'matrix', 'SK')
    expect(on.findAll('[data-test="ai-offer-ask"]')).toHaveLength(1)
    on.unmount()
  })
})

describe('asking', () => {
  it('says what is sent, sends nothing by itself, and shows the run until the drafts are there', async () => {
    const w = await mountUsps({ ai: true })
    expect(w.find('[data-test="ai-box"]').exists()).toBe(false)
    await openAsk(w)
    const sent = overlay('[data-test="ai-ask-sent"]')?.textContent ?? ''
    expect(sent).toContain('The client’s answers'.replace('’', "'"))
    expect(sent).toContain('The USPs this wave already has')
    expect(overlay('[data-test="ai-ask-file-goes"]')?.textContent).toContain(
      'This file goes to the AI service.',
    )
    expect(aiApi.ask).not.toHaveBeenCalled()

    vi.useFakeTimers({ now: Date.now() })
    const going = run({ state: 'asked', finished_at: null })
    vi.mocked(aiApi.ask).mockResolvedValue({ data: { run: going, started: true } })
    await click('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenCalledWith(SCOPE, 'usps', null, {})
    expect(w.get('[data-test="ai-running-title"]').text()).toBe('Waiting to start…')
    expect(w.get('[data-test="ai-waiting"]').text()).toBe('Waiting to start…')
    expect(w.get('[data-test="ai-ask"]').attributes('disabled')).toBeDefined()

    // Not before three seconds; then once; a lost answer does not end it.
    vi.mocked(aiApi.run).mockRejectedValueOnce(new Error('offline'))
    await vi.advanceTimersByTimeAsync(2900)
    expect(aiApi.run).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(200)
    expect(aiApi.run).toHaveBeenCalledTimes(1)
    vi.mocked(aiApi.run).mockResolvedValueOnce({ data: run({ ...going, state: 'running' }) })
    await vi.advanceTimersByTimeAsync(3000)
    expect(w.get('[data-test="ai-running-title"]').text()).toBe('Writing a draft…')
    expect(w.get('[data-test="ai-waiting"]').text()).toBe('Writing a draft…')

    // A long wait says how long, and stays calm: no error.
    vi.mocked(aiApi.run).mockResolvedValue({ data: run({ ...going, state: 'running' }) })
    await vi.advanceTimersByTimeAsync(125_000)
    expect(w.get('[data-test="ai-running-minutes"]').text()).toBe('2 min so far')
    expect(w.find('[data-test="ai-failure"]').exists()).toBe(false)

    vi.mocked(aiApi.run).mockResolvedValue({ data: run() })
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [uspDraft(1), uspDraft(2)] }) })
    await vi.advanceTimersByTimeAsync(3000)
    expect(w.find('[data-test="ai-running"]').exists()).toBe(false)
    expect(w.findAll('[data-test="ai-draft"]')).toHaveLength(2)
    expect(w.get('[data-test="ai-waiting"]').text()).toContain('2')
    // Ended: nothing is read any more.
    const reads = vi.mocked(aiApi.run).mock.calls.length
    await vi.advanceTimersByTimeAsync(10_000)
    expect(vi.mocked(aiApi.run).mock.calls.length).toBe(reads)
    w.unmount()
  })

  it('a person who opens the page, or asks, while a run is going sees that same run', async () => {
    vi.useFakeTimers({ now: Date.now() })
    const going = run({ state: 'running', finished_at: null, asked_by: 'Another Person' })
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ run: going }) })
    const w = await mountUsps({ ai: true })
    expect(w.get('[data-test="ai-running-note"]').text()).toContain('Another Person')
    w.unmount()

    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ run: null }) })
    const second = await mountUsps({ ai: true })
    await openAsk(second)
    vi.mocked(aiApi.ask).mockResolvedValue({ data: { run: going, started: false } })
    await click('[data-test="ai-ask-submit"]')
    expect(second.get('[data-test="ai-running-note"]').text()).toContain('Another Person')
    second.unmount()
  })

  it('stops reading when the page is left, and when the server says there is nothing (404)', async () => {
    vi.useFakeTimers({ now: Date.now() })
    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({ run: run({ state: 'running', finished_at: null }) }),
    })
    const left = await mountUsps({ ai: true })
    left.unmount()
    await vi.advanceTimersByTimeAsync(9000)
    expect(aiApi.run).not.toHaveBeenCalled()

    vi.mocked(aiApi.run).mockRejectedValue(refusal('not_found', 404))
    const w = await mountUsps({ ai: true })
    await vi.advanceTimersByTimeAsync(9000)
    expect(aiApi.run).toHaveBeenCalledTimes(1)
    expect(w.find('[data-test="ai-load-failed"]').exists()).toBe(true)
    w.unmount()
  })

  it('a PDF: picked from the brand’s files or uploaded; another type and a too large one are refused before any upload', async () => {
    const file = (id: string, mime: string) => ({
      id,
      type: 'brand_files' as const,
      attributes: {
        original_filename: `${id}.x`,
        mime_type: mime,
        size_bytes: 2_000_000,
        file_type: 'brief' as const,
        download_url: null,
        created_at: '2026-12-01T00:00:00Z',
      },
      relationships: { uploaded_by: null },
    })
    vi.mocked(brandFilesApi.list).mockResolvedValue({
      data: [file('01PDF', 'application/pdf'), file('01PNG', 'image/png')],
      meta: { total: 2, page: 1, per_page: 100, last_page: 1 },
    })
    const w = await mountUsps({ ai: true })
    await openAsk(w)
    const dialog = w.getComponent(AiAskDialog)
    const select = dialog.getComponent({ name: 'VSelect' })
    expect((select.props('items') as Array<{ value: string }>).map((i) => i.value)).toEqual([
      '01PDF',
    ])
    select.vm.$emit('update:modelValue', '01PDF')

    const { upload } = dialog.vm as unknown as { upload: (f: File) => Promise<void> }
    await upload(new File(['x'], 'a.png', { type: 'image/png' }))
    await flushPromises()
    expect(overlay('[data-test="ai-ask-file-error"]')?.textContent).toContain(
      'Only a PDF can be sent.',
    )
    const big = new File(['x'], 'b.pdf', { type: 'application/pdf' })
    Object.defineProperty(big, 'size', { value: 21 * 1024 * 1024 })
    await upload(big)
    await flushPromises()
    expect(overlay('[data-test="ai-ask-file-error"]')?.textContent).toContain('too large')
    expect(brandFilesApi.initUpload).not.toHaveBeenCalled()

    vi.mocked(aiApi.ask).mockResolvedValue({
      data: { run: run({ state: 'asked' }), started: true },
    })
    await click('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenCalledWith(SCOPE, 'usps', null, { file: '01PDF' })
    w.unmount()
  })
})

describe('refusals, as a sentence in place', () => {
  it.each([
    ['ai.run_too_expensive', 'This draft could cost more than one draft may.'],
    ['ai.nothing_to_go_on', 'There is nothing to write a draft from yet.'],
    ['ai.nothing_to_draft', 'Nothing is empty here'],
    ['ai.file_not_pdf', 'Only a PDF can be sent.'],
    ['ai.file_too_large', 'at most 20 MB'],
    ['ai.section_approved', 'The client approved this.'],
    ['ai.not_set_up', 'AI is not set up here.'],
    ['ai.no_limit_set', 'No spending limit is set yet'],
    ['ai.budget_used', 'budget is used up'],
  ])('the server refuses with %s', async (code, text) => {
    const w = await mountUsps({ ai: true })
    await openAsk(w)
    vi.mocked(aiApi.ask).mockRejectedValue(refusal(code))
    await click('[data-test="ai-ask-submit"]')
    expect(overlay('[data-test="ai-ask-refused"]')?.textContent).toContain(text)
    expect(w.find('[data-test="ai-running"]').exists()).toBe(false)
    w.unmount()
  })

  it('what is known before asking is said before asking, and Ask is off', async () => {
    const cases: Array<[() => void, string]> = [
      [() => status({ limit_set: false }), 'No spending limit is set yet'],
      [() => status({ used_up: true }), 'budget is used up'],
      [() => status({}, false), 'AI is not set up here.'],
    ]
    for (const [set, text] of cases) {
      set()
      const w = await mountUsps({ ai: true })
      await openAsk(w)
      expect(overlay('[data-test="ai-ask-refused"]')?.textContent).toContain(text)
      expect(overlay('[data-test="ai-ask-submit"]')?.hasAttribute('disabled')).toBe(true)
      w.unmount()
      document.body.innerHTML = ''
    }
    status({ nearly_used: true })
    const w = await mountUsps({ ai: true })
    await openAsk(w)
    expect(overlay('[data-test="ai-ask-nearly"]')?.textContent).toContain('Most of this month')
    expect(overlay('[data-test="ai-ask-submit"]')?.hasAttribute('disabled')).toBe(false)
    w.unmount()
  })

  it('an amount is written only when the server sent one: staff get none', async () => {
    const manager = await mountUsps({ ai: true })
    await openAsk(manager)
    expect(overlay('[data-test="ai-ask-used"]')?.textContent).toContain('$1.20 of $50.00')
    manager.unmount()
    document.body.innerHTML = ''
    status({ used_cents: null, limit_cents: null, nearly_used: true })
    const staff = await mountUsps({ ai: true, role: 'agency_staff' })
    await openAsk(staff)
    expect(overlay('[data-test="ai-ask-nearly"]')).not.toBeNull()
    expect(
      overlay('[data-test="ai-ask-dialog"]')?.textContent ?? document.body.textContent,
    ).not.toContain('$')
    staff.unmount()
  })

  it('a run that ended without drafts says why; the line can be closed', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({ run: run({ state: 'failed', reason: 'model_refused' }) }),
    })
    const w = await mountUsps({ ai: true })
    expect(w.get('[data-test="ai-failure"]').text()).toContain(
      'The AI did not want to write this one.',
    )
    await w.get('[data-test="ai-failure-close"]').trigger('click')
    expect(w.find('[data-test="ai-failure"]').exists()).toBe(false)
    w.unmount()
  })

  it('an old failure, and one our rules refused at once for somebody else, are not shown again', async () => {
    const t = new Date(Date.now() - 1000).toISOString()
    const old = new Date(Date.now() - 25 * 3600 * 1000).toISOString()
    for (const r of [
      run({ state: 'refused', reason: 'no_limit', asked_at: t, finished_at: t }),
      run({ state: 'failed', reason: 'provider_down', asked_at: old, finished_at: old }),
    ]) {
      vi.mocked(aiApi.page).mockResolvedValue({ data: page({ run: r }) })
      const w = await mountUsps({ ai: true })
      expect(w.find('[data-test="ai-failure"]').exists()).toBe(false)
      w.unmount()
    }
  })

  it('every reason the server can give has a sentence; an unknown one reads "did not answer"', () => {
    const say = (key: string) => key
    expect(reasonText('provider_timeout', say, 'en')).toBe('app.strategy.ai.why.providerDown')
    expect(reasonText('something_new', say, 'en')).toBe('app.strategy.ai.why.providerDown')
    expect(reasonText('bad_answer', say, 'en')).toBe('app.strategy.ai.why.badAnswer')
    expect(reasonText('agency_month_used', say, 'en')).toBe('app.strategy.ai.why.budgetUsed')
  })
})

describe('deciding', () => {
  it('the drafts stand in their own box, not among the USPs, as plain text', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({
        drafts: [uspDraft(1, { content: { title: HOSTILE, explainer: HOSTILE } }), uspDraft(2)],
      }),
    })
    const w = await mountUsps({ ai: true })
    expect(w.findAll('[data-test="usp-card"]')).toHaveLength(2)
    expect(w.get('[data-test="usps-grid"]').find('[data-test="ai-draft"]').exists()).toBe(false)
    expect(w.get('[data-test="ai-box"]').findAll('[data-test="ai-draft"]')).toHaveLength(2)
    expect(w.get('[data-test="ai-box-sub"]').text()).toContain(
      'Nobody sees this until you accept it.',
    )
    expect(w.findAll('[data-test="ai-draft-tag"]').map((x) => x.text())).toEqual([
      'AI draft',
      'AI draft',
    ])
    expect(w.get('[data-test="ai-draft-title"]').text()).toBe(HOSTILE)
    expect(w.find('img').exists()).toBe(false)
    w.unmount()
  })

  it('accepting one: the USPs are read again, and the page is told', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [uspDraft(1), uspDraft(2)] }) })
    vi.mocked(aiApi.accept).mockResolvedValue({ data: [] })
    const w = await mountUsps({ ai: true })
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [uspDraft(2)] }) })
    await w.findAll('[data-test="ai-draft-accept"]')[0]!.trigger('click')
    await flushPromises()
    expect(aiApi.accept).toHaveBeenCalledWith(SCOPE, [uspDraft(1).id])
    expect(strategyApi.listUsps).toHaveBeenCalledTimes(2)
    expect(w.emitted('changed')).toHaveLength(1)
    expect(w.findAll('[data-test="ai-draft"]')).toHaveLength(1)
    w.unmount()
  })

  it('several together: accepted in one press, thrown away after a question', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({ drafts: [uspDraft(1), uspDraft(2), uspDraft(3)] }),
    })
    vi.mocked(aiApi.accept).mockResolvedValue({ data: [] })
    vi.mocked(aiApi.throwAway).mockResolvedValue({ data: [] })
    const w = await mountUsps({ ai: true })
    expect(w.get('[data-test="ai-accept-chosen"]').attributes('disabled')).toBeDefined()
    await w.get('[data-test="ai-choose-all"] input').setValue(true)
    expect(w.get('[data-test="ai-chosen"]').text()).toBe('Chosen: 3')
    await w.findAll('[data-test="ai-draft-choose"] input')[2]!.setValue(false)
    await w.get('[data-test="ai-accept-chosen"]').trigger('click')
    await flushPromises()
    expect(aiApi.accept).toHaveBeenCalledWith(SCOPE, [uspDraft(1).id, uspDraft(2).id])

    await w.get('[data-test="ai-throw-chosen"]').trigger('click')
    await flushPromises()
    expect(aiApi.throwAway).not.toHaveBeenCalled()
    await click('[data-test="ai-throw-confirm"]')
    expect(aiApi.throwAway).toHaveBeenCalledWith(SCOPE, [uspDraft(1).id, uspDraft(2).id])
    w.unmount()
  })

  it('a draft that is too long says so and cannot be accepted, alone or with others, until it was shortened', async () => {
    const long = uspDraft(1, {
      content: { title: 'Long', explainer: 'e'.repeat(1001), copy_seed: 's'.repeat(1001) },
      too_long: ['explainer', 'copy_seed'],
    })
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [long, uspDraft(2)] }) })
    const w = await mountUsps({ ai: true })
    expect(w.findAll('[data-test="ai-draft-too-long"]').map((x) => x.text())).toEqual([
      'Too long: shorten before accepting',
    ])
    const accept = () => w.findAll('[data-test="ai-draft-accept"]')
    expect(accept()[0]!.attributes('disabled')).toBeDefined()
    expect(accept()[1]!.attributes('disabled')).toBeUndefined()
    await w.get('[data-test="ai-choose-all"] input').setValue(true)
    expect(w.get('[data-test="ai-accept-chosen"]').attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="ai-chosen-too-long"]').exists()).toBe(true)

    // One field is shortened; the other, untouched, may wait. A field that is typed must fit.
    await w.get('[data-test="ai-draft-edit"]').trigger('click')
    const box = (f: string) => w.get(`[data-test="ai-field-${f}"] textarea`)
    // Which field is too long is said before anything is typed or saved.
    const red = (f: string) =>
      w.get(`[data-test="ai-field-${f}"]`).find('.v-input--error, .v-field--error').exists()
    expect([red('title'), red('explainer'), red('copy_seed')]).toEqual([false, true, true])
    expect(w.get('[data-test="ai-field-explainer"]').text()).toContain('1000')
    await box('title').setValue('t'.repeat(121))
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    expect(aiApi.edit).not.toHaveBeenCalled()
    await box('title').setValue('Long')
    await box('explainer').setValue('Short now')
    vi.mocked(aiApi.edit).mockResolvedValue({
      data: {
        ...long,
        content: { ...long.content, explainer: 'Short now' },
        edited: true,
        too_long: ['copy_seed'],
      },
    })
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenCalledWith(SCOPE, long.id, { explainer: 'Short now' })
    expect(accept()[0]!.attributes('disabled')).toBeDefined()
    expect(w.findAll('[data-test="ai-draft-edited"]')).toHaveLength(1)

    await w.get('[data-test="ai-draft-edit"]').trigger('click')
    await box('copy_seed').setValue('')
    vi.mocked(aiApi.edit).mockResolvedValue({
      data: {
        ...long,
        content: { title: 'Long', explainer: 'Short now' },
        edited: true,
        too_long: [],
      },
    })
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenLastCalledWith(SCOPE, long.id, { copy_seed: null })
    expect(accept()[0]!.attributes('disabled')).toBeUndefined()
    w.unmount()
  })

  it('says when accepting is seen by the client at once, when the basis changed, and when the client approved', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [uspDraft(1)] }) })
    const plain = await mountUsps({ ai: true })
    for (const x of ['ai-client-sees', 'ai-changed-since', 'ai-approved'])
      expect(plain.find(`[data-test="${x}"]`).exists(), x).toBe(false)
    plain.unmount()

    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({ drafts: [uspDraft(1)], client_sees: true, changed_since: true }),
    })
    const live = await mountUsps({ ai: true })
    expect(live.get('[data-test="ai-client-sees"]').text()).toBe(
      'Accepting shows this to the client at once.',
    )
    expect(live.get('[data-test="ai-changed-since"]').text()).toContain(
      'The USPs changed after this was written',
    )
    await live.get('[data-test="ai-ask-again"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-replaces"]')).not.toBeNull()
    live.unmount()

    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({ drafts: [uspDraft(1)], client_sees: true, approved: true }),
    })
    const approved = await mountUsps({ ai: true })
    expect(approved.get('[data-test="ai-approved"]').text()).toContain('The client approved this.')
    expect(approved.find('[data-test="ai-client-sees"]').exists()).toBe(false)
    expect(approved.get('[data-test="ai-draft-accept"]').attributes('disabled')).toBeDefined()
    expect(approved.get('[data-test="ai-draft-throw-away"]').attributes('disabled')).toBeUndefined()
    approved.unmount()
  })

  it('F6: a draft with an internal code says so and cannot be accepted, alone or with others, until it was edited', async () => {
    const coded = uspDraft(1, {
      content: {
        title: 'Fast',
        explainer: 'Better than U2.',
        creative_angle: null,
        copy_seed: null,
      },
      has_code: ['explainer'],
    })
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [coded, uspDraft(2)] }) })
    const w = await mountUsps({ ai: true })
    expect(w.findAll('[data-test="ai-draft-has-code"]').map((x) => x.text())).toEqual([
      'Has an internal code: edit before accepting',
    ])
    const accept = () => w.findAll('[data-test="ai-draft-accept"]')
    expect(accept()[0]!.attributes('disabled')).toBeDefined()
    expect(accept()[1]!.attributes('disabled')).toBeUndefined()
    await w.get('[data-test="ai-choose-all"] input').setValue(true)
    expect(w.get('[data-test="ai-accept-chosen"]').attributes('disabled')).toBeDefined()
    expect(w.get('[data-test="ai-chosen-has-code"]').text()).toBe(
      'One of them has an internal code.',
    )
    expect(w.find('[data-test="ai-chosen-too-long"]').exists()).toBe(false)

    await w.get('[data-test="ai-draft-edit"]').trigger('click')
    expect(w.get('[data-test="ai-field-explainer"]').text()).toContain('Has an internal code')
    await w.get('[data-test="ai-field-explainer"] textarea').setValue('Better than most.')
    const fixed = { ...coded, content: { ...coded.content, explainer: 'Better than most.' } }
    vi.mocked(aiApi.edit).mockResolvedValue({ data: { ...fixed, edited: true, has_code: [] } })
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenCalledWith(SCOPE, coded.id, { explainer: 'Better than most.' })
    expect(accept()[0]!.attributes('disabled')).toBeUndefined()
    expect(w.find('[data-test="ai-draft-has-code"]').exists()).toBe(false)
    w.unmount()
  })

  it('a refused decision says why and reads the list again', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [uspDraft(1)] }) })
    const w = await mountUsps({ ai: true })
    vi.mocked(aiApi.accept).mockRejectedValue(refusal('ai.draft_decided'))
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [] }) })
    await w.get('[data-test="ai-draft-accept"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="ai-error"]').text()).toContain('Somebody already decided')
    expect(w.find('[data-test="ai-draft"]').exists()).toBe(false)
    expect(w.emitted('changed')).toBeUndefined()
    w.unmount()
  })
})

describe('the matrix', () => {
  const p1 = makePersona(1, 'SK')
  const p2 = makePersona(2, 'SK')
  const cellDraft = (n: number, usp: number, over: Partial<AiDraft> = {}): AiDraft =>
    uspDraft(n, {
      kind: 'matrix',
      persona: p2.id,
      usp: usps[usp]!.id,
      content: { level: 'support', message_line: `Line ${n}`, rationale: 'Because' },
      ...over,
    })
  async function mountMatrix(cells = [makeMatrixCell(p1, usps[0]!, 'priority')]) {
    vi.mocked(strategyApi.matrix).mockResolvedValue({
      data: makeMatrix('SK', usps, [p1, p2], cells),
    })
    const w = await mountStrategy(
      MatrixStep,
      { summary: makeSummary({}) },
      { route: MATRIX_ROUTE, ai: true },
    )
    await flushPromises()
    return w
  }

  it('offers to begin while nothing is filled, and not when something is', async () => {
    const empty = await mountMatrix([])
    expect(empty.get('[data-test="ai-offer"]').text()).toContain('Let AI draft this matrix')
    // Walk F8: the offer has the button; the one on top comes back when there is no offer.
    expect(empty.findAll('button').filter((b) => b.text() === 'AI draft')).toHaveLength(1)
    expect(empty.find('[data-test="ai-ask"]').exists()).toBe(false)
    await empty.get('[data-test="ai-offer-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-file"]')).toBeNull()
    expect(overlay('[data-test="ai-ask-sent"]')?.textContent).toContain('without their first names')
    empty.unmount()
    const some = await mountMatrix()
    expect(some.find('[data-test="ai-offer"]').exists()).toBe(false)
    expect(some.findAll('[data-test="ai-ask"]')).toHaveLength(1)
    some.unmount()

    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [cellDraft(1, 0)] }) })
    const waiting = await mountMatrix([])
    expect(waiting.find('[data-test="ai-offer"]').exists()).toBe(false)
    expect(waiting.findAll('[data-test="ai-ask"]')).toHaveLength(1)
    waiting.unmount()
  })

  it('F7: the drafts stand where their cells are, and say what accepting does to the angles', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({
      data: page({ drafts: [cellDraft(1, 0), cellDraft(2, 1)] }),
    })
    const w = await mountMatrix()
    // Personas as columns, USPs as rows, every cell there; those without a draft hold nothing.
    expect(w.findAll('[data-test="ai-matrix-persona"]').map((x) => x.text())).toEqual(
      [p1, p2].map((p) => `${p.attributes.code}${p.attributes.title}`),
    )
    expect(w.findAll('[data-test="ai-matrix-usp"]').map((x) => x.text())).toEqual(
      usps.map((u) => u.attributes.title),
    )
    const cells = w.findAll('[data-test="ai-matrix-cell"]').map((c) => ({
      at: [c.attributes('data-persona-id'), c.attributes('data-usp-id')],
      text: c.text(),
    }))
    expect(cells.map((c) => c.at)).toEqual(usps.flatMap((u) => [p1, p2].map((p) => [p.id, u.id])))
    expect([cells[0]?.text, cells[2]?.text]).toEqual(['', ''])
    expect(cells[1]?.text).toContain('Line 1')
    expect(cells[3]?.text).toContain('Line 2')
    expect(w.get('[data-test="ai-draft-title"]').text()).toBe(
      `${p2.attributes.code} · ${p2.attributes.title}`,
    )
    expect(w.get('[data-test="ai-draft-level"]').text()).toBe('Support')
    expect(w.get('[data-test="ai-adds-angle"]').text()).toContain('angles')
    expect(w.get('[data-test="matrix-table"]').find('[data-test="ai-draft"]').exists()).toBe(false)

    vi.mocked(aiApi.accept).mockResolvedValue({ data: [] })
    await w.get('[data-test="ai-draft-accept"]').trigger('click')
    await flushPromises()
    expect(strategyApi.matrix).toHaveBeenCalledTimes(2)
    expect(w.emitted('changed')).toHaveLength(1)
    w.unmount()
  })

  it('a changed draft keeps the cell’s own rule: Priority and Support need a line, Low does not', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({ data: page({ drafts: [cellDraft(1, 0)] }) })
    const w = await mountMatrix()
    await w.get('[data-test="ai-draft-edit"]').trigger('click')
    await w.get('[data-test="ai-field-message_line"] textarea').setValue('')
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    expect(aiApi.edit).not.toHaveBeenCalled()
    expect(w.get('[data-test="ai-draft-form"]').text()).toContain('Add a message line')
    w.getComponent({ name: 'VSelect' }).vm.$emit('update:modelValue', 'low')
    vi.mocked(aiApi.edit).mockResolvedValue({
      data: cellDraft(1, 0, {
        content: { level: 'low', message_line: null, rationale: 'Because' },
        edited: true,
      }),
    })
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenCalledWith(SCOPE, cellDraft(1, 0).id, {
      level: 'low',
      message_line: null,
    })
    w.unmount()
  })
})
