/**
 * PL-3.2b — one line card: open (text, CTA, B-roll with codes, images), collapsed (quote, shots, image chip, chevron), the CTA
 * chip, what a save sends, and the "deleted elsewhere" card that keeps the person's text.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({ strategyApi: { saveLine: vi.fn() } }))

import { strategyApi } from '../api/strategy.api'
import { makeBroll, makeImage, makeLine, makeScript } from '../scriptsTestKit'
import { mountStrategy } from '../strategyTestKit'
import ScriptLineCard from './ScriptLineCard.vue'

const SCOPE = { agencyId: 'A', brandId: 'B', waveId: 'W' } as never
const ok = () => Promise.resolve(null)

async function mountCard(line = makeLine(1), over: Record<string, unknown> = {}) {
  const w = await mountStrategy(ScriptLineCard, {
    line,
    scriptId: 'S',
    scope: SCOPE,
    languages: ['en'],
    view: { mode: 'single', language: 'en' },
    index: 0,
    count: 3,
    initiallyOpen: true,
    textMax: 2000,
    brollMax: 500,
    canAddLine: true,
    imageLimits: { images: 10, bytes: 300 * 1024 * 1024 },
    scriptBytes: 0,
    dragging: null,
    over: null,
    ghost: false,
    removeFn: ok,
    addBrollFn: ok,
    removeBrollFn: ok,
    moveBrollFn: ok,
    debounceMs: 5,
    ...over,
  })
  await flushPromises()
  return w
}
const id = (l = makeLine(1)) => l.id
const bodyShut = (w: Awaited<ReturnType<typeof mountCard>>) =>
  (w.get('.lcard__body').element as HTMLElement).style.display === 'none'

describe('ScriptLineCard (PL-3.2b)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('open: "Line 2" for the first line, its B-roll with codes from the line number, no CTA chip', async () => {
    const line = makeLine(1, { broll: [makeBroll(2, 1), makeBroll(2, 2)] })
    const w = await mountCard(line)
    expect(w.get(`[data-test="script-line-name-${id()}"]`).text()).toBe('Line 2')
    expect(w.findAll('[data-test^="script-broll-code-"]').map((n) => n.text())).toEqual([
      '2_1',
      '2_2',
    ])
    expect(w.find(`[data-test="script-line-cta-chip-${id()}"]`).exists()).toBe(false)
  })

  it('B-roll has no limit: with 45 shots there is no counter and "Add shot" stays on and says so', async () => {
    const rows = Array.from({ length: 45 }, (_, i) => makeBroll(2, i + 1))
    const w = await mountCard(makeLine(1, { broll: rows }))
    const add = w.get(`[data-test="script-line-add-shot-${id()}"]`)
    expect(add.attributes('disabled')).toBeUndefined()
    expect(add.text()).toBe('Add shot')
    expect(w.find(`[data-test="script-line-broll-usage-${id()}"]`).exists()).toBe(false)
  })

  it('a CTA line wears the chip next to its name', async () => {
    const w = await mountCard(makeLine(1, { cta: true }))
    expect(w.find(`[data-test="script-line-cta-chip-${id()}"]`).exists()).toBe(true)
  })

  it('collapsed: the quoted text, the shots count and the image chip; the body is hidden', async () => {
    const line = makeLine(1, {
      texts: { en: 'Hello there' },
      broll: [makeBroll(2, 1), makeBroll(2, 2), makeBroll(2, 3), makeBroll(2, 4)],
      images: [makeImage(1)],
    })
    const w = await mountCard(line, { initiallyOpen: false })
    expect(w.get(`[data-test="script-line-summary-${line.id}"]`).text()).toContain('Hello there')
    expect(w.get(`[data-test="script-line-shots-${line.id}"]`).text()).toContain('4')
    expect(w.find(`[data-test="script-line-imgchip-${line.id}"]`).exists()).toBe(true)
    expect(bodyShut(w)).toBe(true)
  })

  it('the toggle opens and shuts the card', async () => {
    const w = await mountCard(makeLine(1), { initiallyOpen: false })
    expect(bodyShut(w)).toBe(true)
    await w.get(`[data-test="script-line-toggle-${id()}"]`).trigger('click')
    expect(bodyShut(w)).toBe(false)
    await w.get(`[data-test="script-line-toggle-${id()}"]`).trigger('click')
    expect(bodyShut(w)).toBe(true)
  })

  it('typing saves the line with its revision after the pause, and only the text that changed', async () => {
    const line = makeLine(1)
    const saved = makeScript(1, { lines: [{ ...line, texts: { en: 'New words' }, revision: 2 }] })
    vi.mocked(strategyApi.saveLine).mockResolvedValue({ data: saved })
    const w = await mountCard(line)
    const area = w.get(`[data-test="script-line-text-${line.id}"] textarea`)
    ;(area.element as HTMLTextAreaElement).value = 'New words'
    await area.trigger('input')
    await vi.waitFor(() => expect(strategyApi.saveLine).toHaveBeenCalledTimes(1))
    const call = vi.mocked(strategyApi.saveLine).mock.calls[0]!
    expect(call[2]).toBe(line.id)
    expect(JSON.stringify(call[3])).toContain('New words')
    expect((call[3] as { revision: number }).revision).toBe(1)
    await flushPromises()
    expect(w.emitted('saved')?.[0]?.[0]).toEqual(saved)
  })

  it('a line deleted elsewhere keeps the typed text on screen: the box says so, Close tells the list', async () => {
    const line = makeLine(1, { texts: { en: 'typed text' } })
    const w = await mountCard(line, { ghost: true })
    expect(w.find(`[data-test="script-line-gone-${line.id}"]`).exists()).toBe(true)
    expect(
      (w.get(`[data-test="script-line-text-${line.id}"] textarea`).element as HTMLTextAreaElement)
        .value,
    ).toBe('typed text')
    await w.get(`[data-test="script-line-gone-close-${line.id}"]`).trigger('click')
    expect(w.emitted('dismiss')).toHaveLength(1)
  })

  it('the Visual row: the shot menu lists the ten types, and a pick and a description save with the line revision', async () => {
    const line = makeLine(1)
    const saved = makeScript(1, {
      lines: [{ ...line, shot_type: 'close_up', visual_description: 'The bag opens', revision: 2 }],
    })
    vi.mocked(strategyApi.saveLine).mockResolvedValue({ data: saved })
    const w = await mountCard(line)
    await w.get(`[data-test="script-line-shot-${line.id}"]`).trigger('click')
    await flushPromises()
    expect(
      document.body.querySelectorAll(`[data-test^="script-line-shot-${line.id}-"]`),
    ).toHaveLength(10)
    document.body
      .querySelector<HTMLElement>(`[data-test="script-line-shot-${line.id}-close_up"]`)
      ?.click()
    const area = w.get(`[data-test="script-line-visual-${line.id}"] textarea`)
    ;(area.element as HTMLTextAreaElement).value = 'The bag opens'
    await area.trigger('input')
    await vi.waitFor(() => expect(strategyApi.saveLine).toHaveBeenCalledTimes(1))
    expect(vi.mocked(strategyApi.saveLine).mock.calls[0]?.[3]).toEqual({
      revision: 1,
      shot_type: 'close_up',
      visual_description: 'The bag opens',
    })
  })

  it('the visual counter shows only near the limit (from 80% of 400) and turns red above it', async () => {
    const w = await mountCard(makeLine(1, { visual_description: 'x'.repeat(100) }))
    expect(w.find('.lcard__vcount').exists()).toBe(false)
    const near = await mountCard(makeLine(1, { visual_description: 'x'.repeat(330) }))
    expect(near.get('.lcard__vcount').text()).toBe('330 / 400')
    const over = await mountCard(makeLine(1, { visual_description: 'x'.repeat(401) }))
    expect(over.get('.lcard__vcount').classes()).toContain('lcard__vcount--over')
  })

  it('collapsed: "Visual: " and the shot type in lower case when one is set, nothing when not', async () => {
    const line = makeLine(1, { shot_type: 'creator_to_camera' })
    const w = await mountCard(line, { initiallyOpen: false })
    expect(w.get(`[data-test="script-line-visual-summary-${line.id}"]`).text()).toBe(
      '· Visual: creator to camera',
    )
    const none = makeLine(1)
    const w2 = await mountCard(none, { initiallyOpen: false })
    expect(w2.find(`[data-test="script-line-visual-summary-${none.id}"]`).exists()).toBe(false)
  })

  it('staging walk B13: a closed line adds quote marks only when the writer typed none', async () => {
    const summary = async (text: string) => {
      const line = makeLine(1, { texts: { en: text } })
      const w = await mountCard(line, { initiallyOpen: false })
      return w.get(`[data-test="script-line-summary-${line.id}"]`).text()
    }
    expect(await summary('Lunch is here')).toBe('“Lunch is here”')
    expect(await summary('"Lunch is here"')).toBe('"Lunch is here"')
  })
})
