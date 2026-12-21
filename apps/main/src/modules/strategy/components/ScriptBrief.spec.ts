/**
 * PL-3.2a — the brief block: persona and USPs read live, the angle source line and "Use the persona's angle", the over-limit
 * counter, the duration menu (opened, closed, reopened) and what each save sends (only what changed).
 */
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: { saveBrief: vi.fn(), listConcepts: vi.fn() },
}))

import { strategyApi } from '../api/strategy.api'
import { CONCEPT_REF, makeScript, PERSONA_REF } from '../scriptsTestKit'
import {
  BRAND_ULID,
  makeConcept,
  makePersona,
  mountStrategy,
  overlay,
  WAVE_ULID,
} from '../strategyTestKit'
import ScriptBrief from './ScriptBrief.vue'

const route = (name: string) => ({
  name,
  params: { ulid: BRAND_ULID, waveUlid: WAVE_ULID },
  query: { market: 'SK' },
})
const SCOPE = { agencyId: 'A', brandId: 'B', waveId: 'W' } as never

async function mountBrief(script = makeScript(1)) {
  return mountStrategy(ScriptBrief, {
    script,
    scope: SCOPE,
    matrixTo: route('strategy.matrix'),
    creatorsTo: route('strategy.creators'),
    conceptsTo: route('strategy.concepts'),
    marketName: 'Slovakia',
    angleMax: 300,
  })
}
const field = (w: Awaited<ReturnType<typeof mountBrief>>) =>
  w.get('[data-test="script-angle"] textarea').element as HTMLTextAreaElement
async function typeAngle(w: Awaited<ReturnType<typeof mountBrief>>, v: string) {
  const el = field(w)
  el.value = v
  el.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}

describe('ScriptBrief (PL-3.2a)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    vi.useRealTimers()
    document.body.innerHTML = ''
  })

  it('the source line says where the angle comes from', async () => {
    const w = await mountBrief()
    expect(w.get('[data-test="script-angle-source"]').text()).not.toBe('')
    expect(w.find('[data-test="script-angle-live"]').exists()).toBe(false)
  })

  it('staging walk B2: beside "Persona" stands the persona\'s own code, never the creator\'s', async () => {
    const script = makeScript(1)
    const w = await mountBrief(script)
    const chip = w.get('[data-test="script-brief-persona"] .sbrief__chip').text()
    expect(chip).toBe(script.brief.persona!.code)
    expect(script.slot!.slot_code).toBeTruthy()
    expect(w.get('[data-test="script-brief-persona"]').text()).not.toContain(script.slot!.slot_code)
  })

  it('an own angle shows "Use the persona\'s angle"; clicking it saves null and takes the live line back', async () => {
    const s = makeScript(1)
    s.brief.angle = { value: 'my own angle', source: 'script', custom: true }
    const w = await mountBrief(s)
    const back = makeScript(1)
    back.revision = 2
    back.brief.revision = 2
    vi.mocked(strategyApi.saveBrief).mockResolvedValue({ data: back })
    await w.get('[data-test="script-angle-live"]').trigger('click')
    await flushPromises()
    expect(strategyApi.saveBrief).toHaveBeenCalledTimes(1)
    expect(vi.mocked(strategyApi.saveBrief).mock.calls[0]?.[2]).toEqual({
      angle: null,
      revision: 1,
    })
    await w.setProps({ script: back })
    expect(field(w).value).toBe('The persona angle')
  })

  it('typing an angle sends only the angle and the revision, after the debounce', async () => {
    const w = await mountBrief()
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const saved = makeScript(1)
    saved.brief = {
      ...saved.brief,
      revision: 2,
      angle: { value: 'new angle', source: 'script', custom: true },
    }
    vi.mocked(strategyApi.saveBrief).mockResolvedValue({ data: saved })
    await typeAngle(w, 'new angle')
    expect(strategyApi.saveBrief).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(1600)
    expect(vi.mocked(strategyApi.saveBrief).mock.calls[0]?.[2]).toEqual({
      angle: 'new angle',
      revision: 1,
    })
  })

  it('the counter turns to the over state past 300; the text is kept (the server decides)', async () => {
    const w = await mountBrief()
    await typeAngle(w, 'x'.repeat(301))
    expect(w.get('[data-test="script-angle-count"]').text()).toContain('301 / 300')
    expect(w.get('[data-test="script-angle-count"]').classes()).toContain('sbrief__count--over')
    expect(field(w).value).toHaveLength(301)
  })

  it('duration menu: lists 15, 20, 30, 45, 60; opened, closed and quickly reopened; picking saves only the duration', async () => {
    const w = await mountBrief()
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    for (let i = 0; i < 2; i++) {
      await w.get('[data-test="script-duration"]').trigger('click')
      await flushPromises()
      expect(
        document.body.querySelectorAll(
          '[data-test^="script-duration-"]:not([data-test="script-duration-menu"])',
        ),
      ).toHaveLength(5)
      if (i === 0) {
        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
        await flushPromises()
      }
    }
    const saved = makeScript(1)
    saved.brief = { ...saved.brief, revision: 2, duration_seconds: 45 }
    vi.mocked(strategyApi.saveBrief).mockResolvedValue({ data: saved })
    document.body.querySelector<HTMLElement>('[data-test="script-duration-45"]')?.click()
    await vi.advanceTimersByTimeAsync(1600)
    expect(vi.mocked(strategyApi.saveBrief).mock.calls[0]?.[2]).toEqual({
      duration_seconds: 45,
      revision: 1,
    })
  })

  it('the estimate shows seconds with text, and a quiet line without', async () => {
    const w = await mountBrief()
    expect(w.get('[data-test="script-estimate"]').text()).toContain('16')
    const empty = makeScript(1, { estimate: { words: 0, seconds: 0 } })
    await w.setProps({ script: empty })
    expect(w.get('[data-test="script-estimate"]').text()).not.toContain('16')
  })

  it('FIX 2: the estimate turns amber with plain text only when more than 10% over the chosen 30 s', async () => {
    const w = await mountBrief()
    for (const seconds of [16, 30, 33]) {
      await w.setProps({ script: makeScript(1, { estimate: { words: 80, seconds } }) })
      const el = w.get('[data-test="script-estimate"]')
      expect(el.attributes('data-long')).toBeUndefined()
      expect(el.text()).toContain(`about ${seconds} s`)
      expect(el.text()).not.toContain('longer than')
    }
    await w.setProps({ script: makeScript(1, { estimate: { words: 190, seconds: 75 } }) })
    const long = w.get('[data-test="script-estimate"]')
    expect(long.attributes('data-long')).toBe('true')
    expect(long.text()).toBe('Estimated length: about 75 s · longer than the 30 seconds chosen')
  })

  it('the setting row sits under Duration, saves with the brief revision and sends only the setting', async () => {
    const w = await mountBrief()
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    expect(w.get('label[for^="setting-"]').text()).toBe('The overall setting of the video')
    const order = w.findAll('[data-test="script-duration"], [data-test="script-setting"]')
    expect(order.map((n) => n.attributes('data-test'))).toEqual([
      'script-duration',
      'script-setting',
    ])
    const saved = makeScript(1)
    saved.brief = { ...saved.brief, revision: 2, setting: 'In the kitchen' }
    vi.mocked(strategyApi.saveBrief).mockResolvedValue({ data: saved })
    const el = w.get('[data-test="script-setting"] textarea').element as HTMLTextAreaElement
    el.value = 'In the kitchen'
    el.dispatchEvent(new Event('input', { bubbles: true }))
    await vi.advanceTimersByTimeAsync(1600)
    expect(vi.mocked(strategyApi.saveBrief).mock.calls[0]?.[2]).toEqual({
      setting: 'In the kitchen',
      revision: 1,
    })
  })

  it('the setting counter shows only near 500 and turns red above it', async () => {
    const s = makeScript(1)
    s.brief.setting = 'x'.repeat(100)
    const w = await mountBrief(s)
    expect(w.find('[data-test="script-setting-count"]').exists()).toBe(false)
    const near = makeScript(1)
    near.brief.setting = 'x'.repeat(420)
    await w.setProps({ script: near })
    expect(w.get('[data-test="script-setting-count"]').text()).toContain('420 / 500')
    const over = makeScript(1)
    over.brief.setting = 'x'.repeat(501)
    await w.setProps({ script: over })
    expect(w.get('[data-test="script-setting-count"]').classes()).toContain('sbrief__count--over')
  })

  describe('the concept a script names (staging walk, part 2)', () => {
    const own = makeConcept(1, { ...makePersona(1, 'SK'), id: PERSONA_REF.id })
    const other = makeConcept(2, makePersona(2, 'SK'), { status: 'changes_requested' })
    beforeEach(() => {
      vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [other, own] } as never)
    })
    const without = (status: 'draft' | 'client_review' = 'draft') => {
      const s = makeScript(1, { status })
      s.brief = { ...s.brief, concept: null }
      return s
    }
    async function press(selector: string) {
      const el = overlay(selector)
      if (el === null) throw new Error(`no ${selector}`)
      el.click()
      await flushPromises()
    }
    async function choose(id: string) {
      const input = overlay(`[data-test="script-concept-option-${id}"] input`) as HTMLInputElement
      input.click()
      await flushPromises()
    }

    it('shows title, status, angle, hook and primary message, and links to that very concept', async () => {
      const w = await mountBrief()
      expect(w.get('[data-test="script-concept-link"]').text()).toBe(`1. ${CONCEPT_REF.title}`)
      expect(w.get('[data-test="script-concept-link"]').attributes('href')).toContain(
        `concept=${CONCEPT_REF.id}`,
      )
      expect(w.get('[data-test="script-concept-link"]').attributes('href')).toContain('market=SK')
      expect(w.get('[data-test="script-concept-status"]').text()).toBe('Approved')
      expect(w.get('[data-test="script-concept-angle"]').text()).toContain(CONCEPT_REF.angle!)
      expect(w.get('[data-test="script-concept-hook"]').text()).toContain(CONCEPT_REF.hook!)
      expect(w.get('[data-test="script-concept-primary_message"]').text()).toContain(
        CONCEPT_REF.primary_message!,
      )
      expect(w.find('[data-test="script-concept-missing"]').exists()).toBe(false)
    })

    it('one box titled Concept holds its title, status, link and three texts; the script’s own angle stands outside it', async () => {
      const w = await mountBrief()
      const box = w.get('[data-test="script-brief-concept"]')
      expect(box.element.firstElementChild?.textContent).toBe('Concept')
      expect(box.attributes('role')).toBe('group')
      for (const inside of ['link', 'status', 'angle', 'hook', 'primary_message'])
        expect(box.find(`[data-test="script-concept-${inside}"]`).exists(), inside).toBe(true)
      expect(box.find('[data-test="script-angle"]').exists()).toBe(false)
      expect(w.find('[data-test="script-angle"]').exists()).toBe(true)
    })

    it('Change is there in Draft and gone after it; without a concept Choose stays in any status', async () => {
      const draft = await mountBrief()
      expect(draft.find('[data-test="script-concept-change"]').exists()).toBe(true)
      draft.unmount()
      const sent = await mountBrief(makeScript(1, { status: 'client_review' }))
      expect(sent.find('[data-test="script-concept-link"]').exists()).toBe(true)
      expect(sent.find('[data-test="script-concept-change"]').exists()).toBe(false)
      sent.unmount()
      const old = await mountBrief(without('client_review'))
      expect(old.get('[data-test="script-concept-missing"]').text()).toContain('no concept yet')
      expect(old.find('[data-test="script-concept-choose"]').exists()).toBe(true)
    })

    it('picking saves only the concept with the revision, at once, and closes', async () => {
      const w = await mountBrief(without())
      const saved = makeScript(1)
      saved.brief.revision = 2
      vi.mocked(strategyApi.saveBrief).mockResolvedValue({ data: saved })
      await w.get('[data-test="script-concept-choose"]').trigger('click')
      await flushPromises()
      expect((overlay('[data-test="script-concept-confirm"]') as HTMLButtonElement).disabled).toBe(
        true,
      )
      await choose(own.id)
      await press('[data-test="script-concept-confirm"]')
      expect(strategyApi.saveBrief).toHaveBeenCalledTimes(1)
      expect(vi.mocked(strategyApi.saveBrief).mock.calls[0]?.[2]).toEqual({
        concept: own.id,
        revision: 1,
      })
      expect(w.emitted('saved')).toHaveLength(1)
    })

    it('a text still waiting in its debounce is saved first, and the pick carries the revision after it', async () => {
      const w = await mountBrief()
      await typeAngle(w, 'typed a second ago')
      const first = makeScript(1)
      first.brief = {
        ...first.brief,
        revision: 2,
        angle: { value: 'typed a second ago', source: 'script', custom: true },
      }
      vi.mocked(strategyApi.saveBrief).mockImplementation(async (_s, _id, payload) => {
        if ('angle' in payload) {
          void w.setProps({ script: first })
          return { data: first }
        }
        return { data: { ...first, brief: { ...first.brief, revision: 3 } } }
      })
      await w.get('[data-test="script-concept-change"]').trigger('click')
      await flushPromises()
      await choose(other.id)
      await press('[data-test="script-concept-confirm"]')
      const sent = vi.mocked(strategyApi.saveBrief).mock.calls.map((c) => c[2])
      expect(sent).toEqual([
        { angle: 'typed a second ago', revision: 1 },
        { concept: other.id, revision: 2 },
      ])
    })

    it('a concept deleted meanwhile: the message, the list read again, nothing saved', async () => {
      const w = await mountBrief(without())
      vi.mocked(strategyApi.saveBrief).mockRejectedValue(
        ApiError.fromEnvelope(422, {
          errors: [{ code: 'wave_script.concept_invalid', title: 'x' }],
        }),
      )
      await w.get('[data-test="script-concept-choose"]').trigger('click')
      await flushPromises()
      await choose(own.id)
      vi.mocked(strategyApi.listConcepts).mockResolvedValue({ data: [other] } as never)
      await press('[data-test="script-concept-confirm"]')
      expect(overlay('[data-test="script-concept-error"]')?.textContent).toContain(
        'no longer there',
      )
      expect(overlay(`[data-test="script-concept-option-${own.id}"]`)).toBeNull()
      expect(overlay(`[data-test="script-concept-option-${other.id}"]`)).not.toBeNull()
      expect(w.emitted('saved')).toBeUndefined()
    })
  })
})
