/**
 * Staging walk, Part 2 (docs/reviews/staging-walk-build-plan.md §4): the script a client reads says "Concept: <title>" when the client has that
 * concept, and the line opens it in the Concepts section. The server leaves the concept out otherwise; then there is no line at all.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import type { CvScript } from '../../src'
import { concept, creator, fakeApi, HOSTILE, mountWave, SCRIPT } from './kit'

const LINE = '[data-test="cv-script-concept"]'
const NAMED = { id: 'c2', title: 'Dinner in ten minutes' }
let scrolled: string[] = []

beforeEach(() => {
  scrolled = []
  // jsdom has neither of these.
  vi.stubGlobal('CSS', { escape: (s: string) => s })
  Element.prototype.scrollIntoView = function scrollIntoView(this: Element) {
    const id = this.getAttribute('data-concept')
    if (id !== null) scrolled.push(id)
  }
})
afterEach(() => {
  document.body.innerHTML = ''
  Reflect.deleteProperty(Element.prototype, 'scrollIntoView')
  vi.unstubAllGlobals()
})

const api = (script: CvScript, ids = ['c1', 'c2']) =>
  fakeApi({
    script: vi.fn(async () => script),
    creators: vi.fn(async () => [creator()]),
    concepts: vi.fn(async () => ({
      data: ids.map((id, i) => concept({ id, number: i + 1 })),
      meta: { total: ids.length, approved: 0 },
    })),
  })

describe('"Concept: …" on a script', () => {
  it('names the concept the client has', async () => {
    const { w } = await mountWave(api({ ...SCRIPT, concept: NAMED }), { section: 'scripts' })
    expect(w.get(LINE).text()).toBe('Concept: Dinner in ten minutes')
  })

  it.each([
    ['null', { ...SCRIPT, concept: null }],
    ['left out (an older server)', SCRIPT],
  ])('no line when the concept is %s; the script is there (control)', async (_n, script) => {
    const { w } = await mountWave(api(script), { section: 'scripts' })
    expect(w.find('[data-test="cv-script-title"]').exists()).toBe(true)
    expect(w.find(LINE).exists()).toBe(false)
    expect(w.get('[data-test="cv-script"]').text()).not.toContain('Concept:')
  })

  it('draws a hostile title as text', async () => {
    const { w } = await mountWave(api({ ...SCRIPT, concept: { id: 'c2', title: HOSTILE } }), {
      section: 'scripts',
    })
    expect(w.get(LINE).text()).toContain(HOSTILE)
    expect(w.find(`${LINE} img`).exists()).toBe(false)
  })

  it('opens the Concepts section at that concept, once', async () => {
    const { w, updates } = await mountWave(api({ ...SCRIPT, concept: NAMED }), {
      section: 'scripts',
    })
    await w.get(LINE).trigger('click')
    expect(updates.at(-1)).toMatchObject({ section: 'concepts', creator: null, script: null })
    await w.setProps({ modelValue: updates.at(-1)! })
    await flushPromises()
    expect(scrolled).toEqual(['c2'])
    expect((document.activeElement as HTMLElement).dataset.concept).toBe('c2')
    // Away and back: the reader is not thrown to it again.
    await w.setProps({ modelValue: { ...updates.at(-1)!, section: 'scripts' } })
    await flushPromises()
    await w.setProps({ modelValue: { ...updates.at(-1)!, section: 'concepts' } })
    await flushPromises()
    expect(scrolled).toEqual(['c2'])
  })

  it('a concept taken back meanwhile: the section opens and nothing breaks', async () => {
    const { w, updates } = await mountWave(api({ ...SCRIPT, concept: NAMED }, ['c1']), {
      section: 'scripts',
    })
    await w.get(LINE).trigger('click')
    await w.setProps({ modelValue: updates.at(-1)! })
    await flushPromises()
    expect(w.findAll('[data-concept]').map((c) => c.attributes('data-concept'))).toEqual(['c1'])
    expect(scrolled).toEqual([])
  })
})
