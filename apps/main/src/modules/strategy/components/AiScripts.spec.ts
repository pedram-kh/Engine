/* eslint-disable vue/one-component-per-file -- tiny host components that only mount the step or the section */
/**
 * PL-9.2 Stage 2 — AI drafts on the scripts step: with either flag off nothing (no node, no request); a new script from a concept; the
 * empty parts of a Draft script; "place taken" by name; the marks on accepted text until a person changes it; a translation beside its
 * English with every mark as a sentence, who speaks asked every time and kept in memory only, "Translate again", and the line for a weak
 * language. The server is mocked; no AI is called.
 */
import type { AiDraftPage, AiKind, ScriptRailCreator, WaveScript } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    scripts: vi.fn(),
    script: vi.fn(),
    saveHook: vi.fn(),
    listNotes: vi.fn(),
    listConcepts: vi.fn(),
  },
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
  CONCEPT_REF,
  HOOK_ID,
  makeHook,
  makeLine,
  makeOverview,
  makeRailCreator,
  makeScript,
  RAIL_SLOT,
  SCRIPT_ID,
} from '../scriptsTestKit'
import {
  BRAND_ULID,
  makeConcept,
  makePersona,
  makeSummary,
  mkt,
  mountStrategy,
  overlay,
  WAVE_ULID,
} from '../strategyTestKit'
import { provideSpeakerMemory } from '../speakerMemory'
import AiScriptSection from './AiScriptSection.vue'
import ScriptsStep from './ScriptsStep.vue'

const ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/scripts`
const SK = mkt('SK', 1)
const NEW_PLACE = `creators/${RAIL_SLOT(1)}/script`
const GAPS_PLACE = `scripts/${SCRIPT_ID(1)}`
const SK_PLACE = `scripts/${SCRIPT_ID(1)}/languages/sk`
const concepts = [1, 2].map((n) =>
  makeConcept(n, makePersona(1, 'SK'), n === 2 ? { product: 'Oatvane bar' } : {}),
)

const Host = defineComponent({
  props: { summary: { type: Object, required: true } },
  setup(props) {
    return () => h(VLayout, null, () => h(ScriptsStep, { summary: props.summary as never }))
  },
})
/** What each place answers; a place without an answer has nothing open. */
let pages: Record<string, Partial<AiDraftPage>> = {}
async function open(
  opts: {
    ai?: boolean
    creatorsScripts?: boolean
    script?: WaveScript
    creators?: ScriptRailCreator[]
    query?: string
  } = {},
) {
  vi.mocked(strategyApi.scripts).mockResolvedValue({
    data: makeOverview(SK.market, opts.creators ?? [makeRailCreator(1, [1])]),
  })
  vi.mocked(strategyApi.script).mockResolvedValue({ data: opts.script ?? makeScript(1) })
  const w = await mountStrategy(
    Host,
    { summary: makeSummary({ markets: [SK] }) },
    {
      route: ROUTE + (opts.query ?? ''),
      creatorsScripts: opts.creatorsScripts ?? true,
      ...(opts.ai === undefined ? {} : { ai: opts.ai }),
    },
  )
  await flushPromises()
  await flushPromises()
  return w
}
async function settle(): Promise<void> {
  await new Promise((r) => setTimeout(r, 30))
  await flushPromises()
}
const bilingual = (over: Partial<WaveScript> = {}): WaveScript =>
  makeScript(1, {
    languages: ['en', 'sk'],
    hooks: [
      makeHook(1, {
        texts: { audio: { en: 'Lunch for 8 people', sk: 'Obed' }, overlay: { en: 'Lunch duty' } },
        ai_texts: ['audio:sk'],
      }),
    ],
    lines: [makeLine(1, { texts: { en: 'Order by ten' } })],
    ...over,
  })

beforeEach(() => {
  vi.clearAllMocks()
  pages = {}
  vi.mocked(strategyApi.listNotes).mockResolvedValue({ data: [] } as never)
  vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: concepts } as never)
  vi.mocked(aiApi.status).mockResolvedValue({ data: aiStatus() })
  vi.mocked(aiApi.page).mockImplementation((_s: unknown, _k: AiKind, place: string | null) =>
    Promise.resolve({ data: aiPage(pages[place ?? ''] ?? {}) }),
  )
})
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})

describe('with a flag off the scripts page is what it was', () => {
  it.each([
    ['AI off', { ai: false, creatorsScripts: true }],
    ['scripts off, AI on', { ai: true, creatorsScripts: false }],
  ])('%s: no node, no comment, no request; both on: there are (control)', async (_n, flags) => {
    pages[GAPS_PLACE] = { open: { hooks: [1], lines: true, gaps: [] } }
    const plain = bilingual({ hooks: [makeHook(1)], lines: [] })
    const without = await open({ script: plain, query: `?draft=${RAIL_SLOT(1)}` })
    const before = nodesOf(without.element)
    without.unmount()
    const off = await open({ ...flags, script: plain, query: `?draft=${RAIL_SLOT(1)}` })
    for (const call of Object.values(aiApi)) expect(call).not.toHaveBeenCalled()
    expect(nodesOf(off.element)).toEqual(before)
    // The comments a `v-if` leaves: 129 on this page before PL-9.2 (`0b5ababc`), and six from the concept a script names (staging walk,
    // part 2: the dialogs of the rail and the Brief, the notice and its parts, and the Brief's own concept box, tech-debt 234). None of them is from the AI part.
    expect(before.filter((n) => n.startsWith('#'))).toHaveLength(135)
    expect(off.html()).not.toContain('data-test="rail-ai-')
    expect(off.html()).not.toContain('data-test="ai-')
    expect(off.find('[data-test="script-editor"]').exists()).toBe(true)
    off.unmount()

    const on = await open({ ai: true, script: plain })
    expect(on.findAll('[data-test="ai-script-section"]')).toHaveLength(1)
    expect(on.html()).toContain('data-test="rail-ai-')
    expect(nodesOf(on.element).length).toBeGreaterThan(before.length)
    on.unmount()
  })
})

describe('a new script', () => {
  const content = {
    duration_seconds: 30,
    hook_1_audio: 'Eight people, three diets',
    hook_1_overlay: 'Lunch duty',
    hook_1_shot: 'close_up',
    hook_2_audio: 'Who orders lunch?',
    line_1_text: 'One box for everybody',
    line_1_visual: 'A hand opens the box',
    line_2_text: 'Order it today',
    line_2_cta: true,
  }

  it('from the rail: a concept and a length are picked, the product follows the concept, and the ask names the creator’s place', async () => {
    const w = await open({ ai: true })
    await w.get(`[data-test="rail-ai-${RAIL_SLOT(1)}"]`).trigger('click')
    await settle()
    expect(w.find('[data-test="script-editor"]').exists()).toBe(false)
    expect(w.get('[data-test="ai-new-title"]').text()).toContain('Creator 1')
    await w.get('[data-test="ai-new-ask"]').trigger('click')
    await flushPromises()
    const sent = overlay('[data-test="ai-ask-sent"]')?.textContent ?? ''
    expect(sent).toContain('without its hypothesis')
    expect(sent).not.toContain('already written in this script')
    expect(overlay('[data-test="ai-ask-not-sent"]')?.textContent).toContain(
      'anything about the creator',
    )
    // Two concepts: nothing is picked for the person, so it cannot be asked yet.
    expect(overlay('[data-test="ai-ask-submit"]')?.hasAttribute('disabled')).toBe(true)
    const dialog = w.findAllComponents({ name: 'AiAskDialog' }).find((d) => d.props('modelValue'))!
    const select = dialog.findAllComponents({ name: 'VSelect' })
    select[0]!.vm.$emit('update:modelValue', concepts[1]!.id)
    await flushPromises()
    vi.mocked(aiApi.ask).mockResolvedValue({
      data: { run: aiRun({ kind: 'scripts', state: 'asked', finished_at: null }), started: true },
    })
    await press('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenCalledWith(expect.anything(), 'scripts', NEW_PLACE, {
      concept: concepts[1]!.id,
      duration_seconds: 30,
      product: 'Oatvane bar',
    })
    expect(w.get('[data-test="ai-running-title"]').text()).toBe('Waiting to start…')
    w.unmount()
  })

  it('the draft has the shape of a script, hooks before lines, and after accepting the new script opens', async () => {
    const draft = aiDraft({ content })
    pages[NEW_PLACE] = { run: aiRun({ kind: 'scripts' }), drafts: [draft] }
    const w = await open({ ai: true, query: `?draft=${RAIL_SLOT(1)}` })
    expect(w.findAll('[data-test="ai-block-name"]').map((b) => b.text())).toEqual([
      'Hook A',
      'Hook B',
      'Line 2',
      'Line 3',
    ])
    expect(w.get('[data-test="ai-draft-title"]').text()).toContain('30')
    expect(w.findAll('[data-test="ai-block-cta"]')).toHaveLength(1)
    expect(w.get('[data-test="ai-block-shot"]').text()).toBe('Close-up')
    expect(w.find('[data-test="ai-bulk"]').exists()).toBe(false)

    await w.get('[data-test="ai-draft-edit"]').trigger('click')
    await w.get('[data-test="ai-field-line_1_text"] textarea').setValue('')
    vi.mocked(aiApi.edit).mockResolvedValue({
      data: { ...draft, content: { ...content, line_1_text: null } },
    })
    await w.get('[data-test="ai-draft-form"]').trigger('submit')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenCalledWith(expect.anything(), draft.id, { line_1_text: null })
    expect(w.findAll('[data-test="ai-block-left-out"]')).toHaveLength(1)

    vi.mocked(aiApi.accept).mockResolvedValue({ data: [{ ...draft, became: SCRIPT_ID(2) }] })
    vi.mocked(strategyApi.scripts).mockResolvedValue({
      data: makeOverview(SK.market, [makeRailCreator(1, [1, 2])]),
    })
    await w.get('[data-test="ai-draft-accept"]').trigger('click')
    await settle()
    expect(aiApi.accept).toHaveBeenCalledWith(expect.anything(), [draft.id])
    expect(strategyApi.script).toHaveBeenLastCalledWith(expect.anything(), SCRIPT_ID(2))
    w.unmount()
  })

  it('a creator with the most scripts: the reason stands there and nothing can be asked', async () => {
    const w = await open({
      ai: true,
      creators: [makeRailCreator(1, [1, 2, 3])],
      query: `?draft=${RAIL_SLOT(1)}`,
    })
    expect(w.get('[data-test="ai-new-offer"]').text()).toContain('already has 3 scripts')
    expect(w.get('[data-test="ai-new-ask"]').attributes('disabled')).toBeDefined()
    w.unmount()
  })

  it('a market without a concept says what to do first', async () => {
    vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [] } as never)
    const w = await open({ ai: true, query: `?draft=${RAIL_SLOT(1)}` })
    await w.get('[data-test="ai-new-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-no-concepts"]')?.textContent).toContain(
      'This market has no concept yet.',
    )
    expect(overlay('[data-test="ai-ask-submit"]')?.hasAttribute('disabled')).toBe(true)
    w.unmount()
  })
})

describe('the empty parts of a Draft script', () => {
  it('says how many are empty, sends what stands in the script, and has no length to pick', async () => {
    vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [concepts[0]] } as never)
    pages[GAPS_PLACE] = {
      open: { hooks: [2, 3], lines: false, gaps: ['01LINE00000000000000000002'] },
      product: { line: 'Oatvane bar', names: [] },
    }
    const w = await open({ ai: true })
    expect(w.get('[data-test="ai-parts-open"]').text()).toBe('Empty hooks and lines: 3')
    await w.get('[data-test="ai-parts-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-sent"]')?.textContent).toContain(
      'What is already written in this script',
    )
    expect(overlay('[data-test="ai-ask-seconds"]')).toBeNull()
    // The script names its concept (staging walk, part 2): it is said and not asked for; the server uses the script's own.
    expect(overlay('[data-test="ai-ask-own-concept"]')?.textContent).toContain(CONCEPT_REF.title)
    expect(overlay('[data-test="ai-ask-concept"]')).toBeNull()
    vi.mocked(aiApi.ask).mockResolvedValue({
      data: { run: aiRun({ kind: 'scripts', state: 'asked', finished_at: null }), started: true },
    })
    await press('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenCalledWith(expect.anything(), 'scripts', GAPS_PLACE, {
      product: 'Oatvane bar',
    })
    w.unmount()
  })

  it('a script from before concepts still picks one for the draft, and it is sent', async () => {
    vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [concepts[0]] } as never)
    pages[GAPS_PLACE] = { open: { hooks: [2, 3], lines: false, gaps: [] } }
    const old = makeScript(1)
    old.brief = { ...old.brief, concept: null }
    const w = await open({ ai: true, script: old })
    await w.get('[data-test="ai-parts-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-own-concept"]')).toBeNull()
    expect(overlay('[data-test="ai-ask-concept"]')).not.toBeNull()
    vi.mocked(aiApi.ask).mockResolvedValue({
      data: { run: aiRun({ kind: 'scripts', state: 'asked', finished_at: null }), started: true },
    })
    await press('[data-test="ai-ask-submit"]')
    expect(vi.mocked(aiApi.ask).mock.calls[0]?.[3]).toMatchObject({ concept: concepts[0]!.id })
    w.unmount()
  })

  it('a place somebody wrote in is named, stops the accepting, and can be left out with one press', async () => {
    const draft = aiDraft({
      content: { hook_2_audio: 'Two', hook_2_overlay: 'Over', hook_3_audio: 'Three' },
      place_taken: ['hook_2_audio'],
    })
    pages[GAPS_PLACE] = { run: aiRun({ kind: 'scripts' }), drafts: [draft] }
    const w = await open({ ai: true })
    expect(w.get('[data-test="ai-draft-place-taken"]').text()).toContain('Nothing was changed.')
    const taken = w
      .findAll('[data-test="ai-block"]')
      .filter((b) => b.find('[data-test="ai-block-taken"]').exists())
    expect(taken.map((b) => b.get('[data-test="ai-block-name"]').text())).toEqual(['Hook B'])
    expect(w.get('[data-test="ai-draft-accept"]').attributes('disabled')).toBeDefined()

    vi.mocked(aiApi.edit).mockResolvedValue({
      data: {
        ...draft,
        content: { hook_2_audio: null, hook_2_overlay: null, hook_3_audio: 'Three' },
        place_taken: [],
      },
    })
    await w.get('[data-test="ai-block-leave-out"]').trigger('click')
    await flushPromises()
    expect(aiApi.edit).toHaveBeenCalledWith(expect.anything(), draft.id, {
      hook_2_audio: null,
      hook_2_overlay: null,
    })
    expect(w.find('[data-test="ai-draft-place-taken"]').exists()).toBe(false)
    expect(w.get('[data-test="ai-draft-accept"]').attributes('disabled')).toBeUndefined()
    w.unmount()
  })

  it('accepting what somebody else wrote over: said once, and the script is read again so that their text is seen', async () => {
    const draft = aiDraft({ content: { hook_2_audio: 'Two' } })
    pages[GAPS_PLACE] = { run: aiRun({ kind: 'scripts' }), drafts: [draft] }
    const w = await open({ ai: true })
    const reads = vi.mocked(strategyApi.script).mock.calls.length
    vi.mocked(aiApi.accept).mockRejectedValue(refusal('ai.place_taken'))
    pages[GAPS_PLACE] = {
      run: aiRun({ kind: 'scripts' }),
      drafts: [{ ...draft, place_taken: ['hook_2_audio'] }],
    }
    await w.get('[data-test="ai-draft-accept"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="ai-draft-place-taken"]').text()).toContain('Nothing was changed.')
    expect(w.find('[data-test="ai-error"]').exists()).toBe(false)
    expect(vi.mocked(strategyApi.script).mock.calls.length).toBe(reads + 1)
    w.unmount()

    // The control: any other refusal stands above the draft, and the script is not read again for it.
    vi.mocked(aiApi.accept).mockRejectedValue(refusal('ai.draft_empty'))
    pages[GAPS_PLACE] = { run: aiRun({ kind: 'scripts' }), drafts: [draft] }
    const again = await open({ ai: true })
    const before = vi.mocked(strategyApi.script).mock.calls.length
    await again.get('[data-test="ai-draft-accept"]').trigger('click')
    await flushPromises()
    expect(again.get('[data-test="ai-error"]').text()).toContain('has no text left to accept')
    expect(vi.mocked(strategyApi.script).mock.calls.length).toBe(before)
    again.unmount()
  })

  it('a script that is not a Draft says so once, where the buttons would be', async () => {
    pages[GAPS_PLACE] = { closed: 'ai.script_not_draft', open: { hooks: [1], lines: true } }
    pages[SK_PLACE] = { closed: 'ai.script_not_draft', open: { empty: ['x'], again: [] } }
    const w = await open({ ai: true, script: bilingual({ status: 'client_review' }) })
    expect(
      w
        .get('[data-test="ai-script-section"]')
        .text()
        .match(/no longer a draft/g),
    ).toHaveLength(1)
    expect(w.find('[data-test="ai-parts-ask"]').exists()).toBe(false)
    expect(w.find('[data-test="ai-texts-ask"]').exists()).toBe(false)
    w.unmount()
  })
})

describe('the mark on accepted text', () => {
  it('stands on the AI’s text only and goes as soon as a person changes it', async () => {
    const w = await open({ ai: true, script: bilingual() })
    const mark = `[data-test="script-hook-audio-${HOOK_ID(1)}-sk-ai"]`
    expect(w.get(mark).text()).toBe('From an AI draft')
    expect(w.findAll('.tcols__ai')).toHaveLength(1)
    await w
      .get(`[data-test="script-hook-audio-${HOOK_ID(1)}-sk"] textarea`)
      .setValue('Obed pre osem')
    expect(w.find(mark).exists()).toBe(false)
    w.unmount()
  })
})

describe('a translation', () => {
  const empty = `hook_${HOOK_ID(1)}_overlay` as const
  const again = `hook_${HOOK_ID(1)}_audio` as const
  beforeEach(() => {
    pages[SK_PLACE] = {
      language: { code: 'sk', offered: true, weak: false },
      product: { line: 'Oatvane bar', names: [] },
      open: { empty: [empty], again: [again] },
    }
  })
  const pick = async (who: string): Promise<void> => {
    overlay(`[data-test="ai-ask-speaker-${who}"] input`)?.click()
    await flushPromises()
  }

  it('who speaks must be said first; the pick goes out once, is kept for the next question, and is stored nowhere', async () => {
    const store = vi.spyOn(Storage.prototype, 'setItem')
    const w = await open({ ai: true, script: bilingual() })
    expect(w.get('[data-test="ai-texts-open"]').text()).toBe('Empty texts in Slovak: 1')
    await w.get('[data-test="ai-texts-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-submit"]')?.hasAttribute('disabled')).toBe(true)
    expect(overlay('[data-test="ai-ask-speaker-goes"]')?.textContent).toContain(
      'This one word about the creator is sent to the AI service.',
    )
    await pick('woman')
    vi.mocked(aiApi.ask).mockRejectedValue(refusal('ai.product_needed'))
    await press('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenCalledWith(expect.anything(), 'translation', SK_PLACE, {
      speaker: 'woman',
      product: 'Oatvane bar',
    })
    expect(overlay('[data-test="ai-ask-refused"]')?.textContent).toContain(
      'Say which product this is for.',
    )
    await press('[data-test="ai-ask-cancel"]')

    await w.get('[data-test="ai-again-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-intro"]')?.textContent).toContain('translates again')
    expect(
      (overlay('[data-test="ai-ask-speaker-woman"] input') as HTMLInputElement | null)?.checked,
    ).toBe(true)
    await press('[data-test="ai-ask-submit"]')
    expect(aiApi.ask).toHaveBeenLastCalledWith(expect.anything(), 'translation', SK_PLACE, {
      speaker: 'woman',
      again: true,
      product: 'Oatvane bar',
    })
    expect(JSON.stringify(store.mock.calls)).not.toContain('woman')
    w.unmount()

    // Another visit starts without a pick.
    document.body.innerHTML = ''
    const next = await open({ ai: true, script: bilingual() })
    await next.get('[data-test="ai-texts-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-submit"]')?.hasAttribute('disabled')).toBe(true)
    next.unmount()
  })

  it('says everything that is sent, the one word about the creator included', async () => {
    const w = await open({ ai: true, script: bilingual() })
    await w.get('[data-test="ai-texts-ask"]').trigger('click')
    await flushPromises()
    const said = [...(overlay('[data-test="ai-ask-sent"]')?.querySelectorAll('li') ?? [])]
    expect(said.map((li) => li.textContent?.trim())).toEqual([
      'The English texts of this script, and the language to translate into',
      'The product line above',
      'The products the client named, so that their names stay as they are',
      'Who speaks: the one word you pick above',
    ])
    w.unmount()
  })

  describe('the section of one script', () => {
    const flush = vi.fn<() => Promise<boolean>>()
    /** The page keeps the memory; the script on it changes. */
    const Section = defineComponent({
      props: { script: { type: Object, required: true } },
      setup(props) {
        provideSpeakerMemory()
        return () =>
          h(VLayout, null, () =>
            h(AiScriptSection, {
              key: (props.script as WaveScript).id,
              scope: { agencyId: 'a', brandId: BRAND_ULID, waveId: WAVE_ULID },
              script: props.script as WaveScript,
              view: { mode: 'side', local: 'sk' },
              flush,
            }),
          )
      },
    })
    const mountOne = async (script: WaveScript) => {
      const w = await mountStrategy(
        Section,
        { script },
        { route: ROUTE, creatorsScripts: true, ai: true },
      )
      await flushPromises()
      return w
    }
    const checked = (): string[] =>
      ['woman', 'man', 'not_said'].filter(
        (who) =>
          (overlay(`[data-test="ai-ask-speaker-${who}"] input`) as HTMLInputElement | null)
            ?.checked === true,
      )

    it('what was picked for one creator is never suggested for another', async () => {
      flush.mockResolvedValue(true)
      const first = bilingual()
      const second = bilingual({
        id: SCRIPT_ID(2),
        creator: { ...first.creator, id: '01CREATOR00000000000000099' },
      })
      pages[`scripts/${SCRIPT_ID(2)}/languages/sk`] = pages[SK_PLACE]!
      const w = await mountOne(first)
      const ask = async (): Promise<void> => {
        await w.get('[data-test="ai-texts-ask"]').trigger('click')
        await flushPromises()
      }
      await ask()
      await pick('woman')
      await press('[data-test="ai-ask-cancel"]')
      await w.setProps({ script: second })
      await flushPromises()
      document.body.querySelectorAll('.v-overlay-container').forEach((o) => (o.innerHTML = ''))
      await ask()
      expect(checked()).toEqual([])
      await press('[data-test="ai-ask-cancel"]')
      // The control: back at the first creator the pick is there.
      await w.setProps({ script: first })
      await flushPromises()
      document.body.querySelectorAll('.v-overlay-container').forEach((o) => (o.innerHTML = ''))
      await ask()
      expect(checked()).toEqual(['woman'])
      w.unmount()
    })

    it('what is being typed is saved first; when it cannot be saved, nothing is asked', async () => {
      flush.mockResolvedValue(false)
      const w = await mountOne(bilingual())
      await w.get('[data-test="ai-texts-ask"]').trigger('click')
      await flushPromises()
      expect(flush).toHaveBeenCalledTimes(1)
      expect(overlay('[data-test="ai-ask-submit"]')).toBeNull()
      // The control: once it is saved the question opens.
      flush.mockResolvedValue(true)
      await w.get('[data-test="ai-texts-ask"]').trigger('click')
      await flushPromises()
      expect(overlay('[data-test="ai-ask-submit"]')).not.toBeNull()
      w.unmount()
    })
  })

  it('stands beside its English; every mark is a sentence on its own field and only the stopping ones stop', async () => {
    const draft = aiDraft({
      kind: 'translation',
      content: { [again]: 'Obed pre ľudí', [empty]: 'Obed' },
      number_missing: [again],
      check_on_screen: [empty],
      replaces: [again],
      speaker_not_said: true,
    })
    pages[SK_PLACE]!.drafts = [draft]
    pages[SK_PLACE]!.run = aiRun({ kind: 'translation' })
    const w = await open({ ai: true, script: bilingual() })
    const pairs = w.findAll('[data-test="ai-pair"]')
    expect(pairs).toHaveLength(2)
    expect(pairs[0]!.get('[data-test="ai-pair-english"]').text()).toBe('Lunch for 8 people')
    expect(pairs[0]!.get('[data-test="ai-pair-text"]').text()).toBe('Obed pre ľudí')
    const marks = (i: number) =>
      pairs[i]!.findAll('.ai-tr__mark').map((m) => m.attributes('data-test'))
    expect(marks(0)).toEqual(['ai-mark-number-missing', 'ai-mark-replaces'])
    expect(marks(1)).toEqual(['ai-mark-check-on-screen'])
    expect(w.findAll('[data-test="ai-speaker-not-said"]')).toHaveLength(1)
    expect(w.get('[data-test="ai-draft-accept"]').attributes('disabled')).toBeUndefined()
    expect(w.get('[data-test="ai-box"]').text()).not.toMatch(/native/i)

    const reads = vi.mocked(strategyApi.script).mock.calls.length
    vi.mocked(aiApi.accept).mockResolvedValue({ data: [draft] })
    await w.get('[data-test="ai-draft-accept"]').trigger('click')
    await flushPromises()
    expect(vi.mocked(strategyApi.script).mock.calls.length).toBe(reads + 1)
    w.unmount()
  })

  it('a weak language says so before asking; another does not (control)', async () => {
    const w = await open({ ai: true, script: bilingual() })
    await w.get('[data-test="ai-texts-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-weak"]')).toBeNull()
    w.unmount()
    document.body.innerHTML = ''
    pages[`scripts/${SCRIPT_ID(1)}/languages/ga`] = {
      ...pages[SK_PLACE],
      language: { code: 'ga', offered: true, weak: true },
    }
    const ga = await open({ ai: true, script: bilingual({ languages: ['en', 'ga'] }) })
    await ga.get('[data-test="ai-texts-ask"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="ai-ask-weak"]')?.textContent).toContain('likely weaker')
    ga.unmount()
  })

  it('an English-only script reads no translation page', async () => {
    const w = await open({ ai: true })
    const kinds = vi.mocked(aiApi.page).mock.calls.map((c) => c[1])
    expect(kinds).toContain('scripts')
    expect(kinds).not.toContain('translation')
    w.unmount()
  })

  it.each([
    ['ai.language_not_offered', 'AI translation is not offered for this language.'],
    ['ai.draft_empty', 'This draft has no text left to accept.'],
    ['ai.place_taken', 'Somebody wrote in one of these places'],
    ['ai.script_gone', 'This script is no longer there.'],
    ['ai.nothing_to_go_on', 'This script has no English text to translate yet.'],
    ['ai.nothing_to_draft', 'Nothing is empty in this language'],
  ])('the refusal %s is a sentence in place', async (code, words) => {
    const w = await open({ ai: true, script: bilingual() })
    await w.get('[data-test="ai-texts-ask"]').trigger('click')
    await flushPromises()
    await pick('man')
    vi.mocked(aiApi.ask).mockRejectedValue(refusal(code))
    await press('[data-test="ai-ask-submit"]')
    expect(overlay('[data-test="ai-ask-refused"]')?.textContent).toContain(words)
    w.unmount()
  })
})
