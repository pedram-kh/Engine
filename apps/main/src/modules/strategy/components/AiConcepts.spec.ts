/**
 * PL-9.2 Stage 2 — AI drafts of concepts on the concepts step: with the flag off nothing (no node, no request); what is sent, asking, the
 * drafts each naming its persona, editing, accepting one and several, throwing away, what stops the accepting, the refusals as sentences,
 * and the small mark on a concept that came from a draft. The server is mocked; no AI is called.
 */
import type { AiDraft } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: { listUsps: vi.fn(), listPersonas: vi.fn(), listConcepts: vi.fn() },
}))
vi.mock('../api/ai.api', async (original) => ({
  ...(await original<object>()),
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

import { aiDraft, aiPage, aiRun, aiStatus, nodesOf, press, refusal } from '../aiTestKit'
import { aiApi } from '../api/ai.api'
import { strategyApi } from '../api/strategy.api'
import {
  AGENCY_ULID,
  BRAND_ULID,
  makeConcept,
  makePersona,
  makeSummary,
  makeUsps,
  mkt,
  mountStrategy,
  overlay,
  WAVE_ULID,
} from '../strategyTestKit'
import ConceptsStep from './ConceptsStep.vue'

const SCOPE = { agencyId: AGENCY_ULID, brandId: BRAND_ULID, waveId: WAVE_ULID }
const ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/concepts`
const HOSTILE = '<img src=x onerror=alert(1)>'
const persona = makePersona(1, 'SK')
const personaB = makePersona(2, 'SK')
const usps = makeUsps(3)

function concept(n: number, over: Partial<AiDraft> = {}): AiDraft {
  return aiDraft({
    id: `01DRAFT00000000000000000${String(n).padStart(2, '0')}`,
    kind: 'concepts',
    position: n,
    persona: n % 2 === 1 ? persona.id : personaB.id,
    content: {
      title: `Idea ${n}`,
      usps: [usps[0]!.id],
      funnel_stage: 'tofu',
      product: 'Oatvane bar',
      angle: `Angle ${n}`,
      primary_message: null,
      hypothesis: `Why ${n}`,
      hook: `Hook ${n}`,
      format_visual: null,
      key_points: ['First point', 'Second point'],
      payoff: null,
      cta: 'Try it',
    },
    ...over,
  })
}
async function open(ai?: boolean, concepts = [makeConcept(1, persona)]) {
  vi.mocked(strategyApi.listPersonas).mockResolvedValue({ data: [persona, personaB] } as never)
  vi.mocked(strategyApi.listUsps).mockResolvedValue({ data: usps })
  vi.mocked(strategyApi.listConcepts).mockResolvedValue({
    data: concepts,
    meta: {
      market: {
        market: 'SK',
        total: concepts.length,
        approved: 0,
        awaiting: concepts.length,
        changes_requested: 0,
        complete: false,
        under_minimum: true,
      },
    },
  } as never)
  const w = await mountStrategy(
    ConceptsStep,
    { summary: makeSummary({ markets: [mkt('SK', 2)] }) },
    { route: ROUTE, ...(ai === undefined ? {} : { ai }) },
  )
  await flushPromises()
  return w
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(aiApi.status).mockResolvedValue({ data: aiStatus() })
  vi.mocked(aiApi.page).mockResolvedValue({ data: aiPage() })
})
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})

describe('AI drafts of concepts', () => {
  it('flag off: no node, no comment, no request; with the flag on there are (control)', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({ data: aiPage({ drafts: [concept(1)] }) })
    const without = await open()
    const before = nodesOf(without.element)
    without.unmount()
    const off = await open(false)
    for (const call of Object.values(aiApi)) expect(call).not.toHaveBeenCalled()
    expect(nodesOf(off.element)).toEqual(before)
    // The comments a `v-if` leaves, counted on this page as it was before PL-9.2 (`0b5ababc`): not one more.
    expect(before.filter((n) => n.startsWith('#'))).toHaveLength(50)
    expect(off.html()).not.toContain('data-test="ai-')
    off.unmount()

    const on = await open(true)
    expect(aiApi.page).toHaveBeenCalledWith(SCOPE, 'concepts', 'SK')
    expect(nodesOf(on.element).length).toBeGreaterThan(before.length)
    on.unmount()
  })

  it('says what is sent, asks without a word more, and says in the page that a draft is being written', async () => {
    const w = await open(true)
    await w.get('[data-test="ai-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-title"]')?.textContent).toContain('Slovakia')
    const sent = overlay('[data-test="ai-ask-sent"]')?.textContent ?? ''
    expect(sent).toContain('never your internal reason')
    expect(sent).toContain('without their first names')
    expect(overlay('[data-test="ai-ask-not-sent"]')?.textContent).toContain('Never sent')
    expect(aiApi.ask).not.toHaveBeenCalled()

    vi.mocked(aiApi.ask).mockResolvedValue({
      data: { run: aiRun({ state: 'running', finished_at: null }), started: true },
    })
    await press('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenCalledWith(SCOPE, 'concepts', 'SK', {})
    expect(w.get('[data-test="ai-waiting"]').text()).toBe('Writing a draft…')
    expect(w.get('[data-test="ai-ask"]').attributes('disabled')).toBeDefined()
    w.unmount()
  })

  it('each draft names its persona and shows its fields; markup is text; editing sends only what changed', async () => {
    const one = concept(1)
    one.content = { ...one.content, angle: HOSTILE }
    vi.mocked(aiApi.page).mockResolvedValue({
      data: aiPage({ run: aiRun(), drafts: [one, concept(2)] }),
    })
    const w = await open(true)
    const cards = w.findAll('[data-test="ai-draft"]')
    expect(cards).toHaveLength(2)
    expect(cards[0]!.get('[data-test="ai-draft-persona"]').text()).toContain('SKA')
    expect(cards[1]!.get('[data-test="ai-draft-persona"]').text()).toContain('SKB')
    expect(cards[0]!.text()).toContain('First point')
    expect(cards[0]!.text()).toContain(HOSTILE)
    expect(w.findAll('[data-test="ai-box"] img')).toHaveLength(0)

    await cards[1]!.get('[data-test="ai-draft-edit"]').trigger('click')
    await w.get('[data-test="ai-field-hook"] textarea').setValue('A better hook')
    vi.mocked(aiApi.edit).mockResolvedValue({
      data: concept(2, {
        edited: true,
        content: { ...concept(2).content, hook: 'A better hook' },
      }),
    })
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenCalledWith(SCOPE, concept(2).id, { hook: 'A better hook' })
    expect(w.findAll('[data-test="ai-draft-edited"]')).toHaveLength(1)
    expect(w.get('[data-test="ai-box"]').text()).toContain('A better hook')
    w.unmount()
  })

  it('one is accepted and the concepts are read again; two chosen ones are accepted together; one is thrown away', async () => {
    const [one, two, three] = [concept(1), concept(2), concept(3)]
    vi.mocked(aiApi.page).mockResolvedValue({
      data: aiPage({ run: aiRun(), drafts: [one, two, three] }),
    })
    vi.mocked(aiApi.accept).mockResolvedValue({ data: [one] })
    vi.mocked(aiApi.throwAway).mockResolvedValue({ data: [three] })
    const w = await open(true)
    const reads = vi.mocked(strategyApi.listConcepts).mock.calls.length
    await w.findAll('[data-test="ai-draft-accept"]')[0]!.trigger('click')
    await flushPromises()
    expect(aiApi.accept).toHaveBeenLastCalledWith(SCOPE, [one.id])
    expect(vi.mocked(strategyApi.listConcepts).mock.calls.length).toBeGreaterThan(reads)

    const boxes = w.findAll('[data-test="ai-draft-choose"] input')
    await boxes[0]!.setValue(true)
    await boxes[1]!.setValue(true)
    await w.get('[data-test="ai-accept-chosen"]').trigger('click')
    await flushPromises()
    expect(aiApi.accept).toHaveBeenLastCalledWith(SCOPE, [one.id, two.id])

    await w.findAll('[data-test="ai-draft-throw-away"]')[2]!.trigger('click')
    await flushPromises()
    expect(aiApi.throwAway).toHaveBeenLastCalledWith(SCOPE, [three.id])
    w.unmount()
  })

  it('too long and an internal code stop the accepting; a draft without them can be accepted (control)', async () => {
    vi.mocked(aiApi.page).mockResolvedValue({
      data: aiPage({
        run: aiRun(),
        drafts: [concept(1, { too_long: ['cta'] }), concept(2, { has_code: ['hook'] }), concept(3)],
      }),
    })
    const w = await open(true)
    const off = w
      .findAll('[data-test="ai-draft-accept"]')
      .map((b) => b.attributes('disabled') !== undefined)
    expect(off).toEqual([true, true, false])
    expect(w.get('[data-test="ai-draft-too-long"]').text()).toContain('shorten before accepting')
    expect(w.get('[data-test="ai-draft-has-code"]').text()).toContain('edit before accepting')
    w.unmount()
  })

  it.each([
    ['ai.nothing_to_go_on', 'This market needs a persona, and the wave needs a USP.'],
    ['ai.nothing_to_draft', 'This market has the most concepts it can have.'],
  ])('the refusal %s is a sentence about concepts', async (code, words) => {
    const w = await open(true)
    vi.mocked(aiApi.ask).mockRejectedValue(refusal(code))
    await w.get('[data-test="ai-ask"]').trigger('click')
    await flushPromises()
    await press('[data-test="ai-ask-submit"]')
    expect(overlay('[data-test="ai-ask-refused"]')?.textContent).toContain(words)
    w.unmount()
  })

  it('a concept that came from a draft has the small mark; another has no node for it', async () => {
    const w = await open(true, [
      makeConcept(1, persona, { from_ai: true }),
      makeConcept(2, persona),
    ])
    expect(w.findAll('[data-test="concept-from-ai"]').map((m) => m.text())).toEqual([
      'From an AI draft',
    ])
    w.unmount()
  })
})
