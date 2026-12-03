/**
 * PL-5.1 D1: the states of the writing page. A newer version while writing (409), access removed or sharing switched off while
 * writing (404, 401), nothing to answer yet. What a person typed is never thrown away silently.
 */
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import { ClientViewWriteError, keptText, type ClientViewActions } from '../../src'
import { concept, fakeApi, mountWave } from './kit'

function actions(over: Partial<ClientViewActions> = {}): ClientViewActions {
  const threads = { threads: [], counts: { open: 0, resolved: 0 } }
  return {
    answer: vi.fn(async () => ({ status: 'approved' }) as never),
    threads: vi.fn(async () => threads as never),
    post: vi.fn(),
    reply: vi.fn(),
    edit: vi.fn(),
    remove: vi.fn(),
    resolve: vi.fn(),
    reopen: vi.fn(),
    ...over,
  } as ClientViewActions
}

async function typeReason(w: Awaited<ReturnType<typeof mountWave>>['w'], text: string) {
  await w.get('[data-test="cv-answer-negative"]').trigger('click')
  const box = w.get('[data-test="cv-answer-reason"]')
  await box.setValue(text)
  await w.get('[data-test="cv-answer-ask"]').trigger('submit')
  await flushPromises()
}

describe('writing states', () => {
  it('409: a newer version was sent while the page was open: nothing is written, the page says so, what was typed is kept', async () => {
    const answer = vi.fn().mockRejectedValue(new ClientViewWriteError(409, 'stale_copy', 2))
    const api = fakeApi({ actions: actions({ answer }) })
    const { w } = await mountWave(api, { section: 'concepts' })
    await typeReason(w, 'Please make the opening shorter')
    expect(w.get('[data-test="cv-answer-notice"]').text()).toContain('newer version')
    expect(w.get('[data-test="cv-answer-notice"]').text()).toContain('is kept')
    expect((w.get('[data-test="cv-answer-reason"]').element as HTMLTextAreaElement).value).toBe(
      'Please make the opening shorter',
    )
    // The page asked again for the newer content.
    expect(vi.mocked(api.concepts).mock.calls.length).toBeGreaterThanOrEqual(2)
  })

  it('409 locked_after_send (PL-6.2): the answer was locked when the brief was sent; the page says so plainly and does not call it a newer version', async () => {
    const answer = vi
      .fn()
      .mockRejectedValue(new ClientViewWriteError(409, 'answer.locked_after_send'))
    const api = fakeApi({ actions: actions({ answer }) })
    const { w } = await mountWave(api, { section: 'concepts' })
    await typeReason(w, 'Changed my mind')
    const text = w.get('[data-test="cv-answer-notice"]').text()
    expect(text).toContain('locked')
    expect(text).not.toContain('newer version')
  })

  it('404 while writing: the page says it is no longer shared, and says the typed text is kept', async () => {
    const answer = vi.fn().mockRejectedValue(new ClientViewWriteError(404))
    const header = vi.fn().mockResolvedValueOnce((await import('./kit')).HEADER)
    const api = fakeApi({ actions: actions({ answer }), header })
    const { HEADER } = await import('./kit')
    header.mockResolvedValue({
      ...HEADER,
      markets: HEADER.markets.map((m) => ({
        ...m,
        sections: m.sections.map((s) =>
          s.section === 'concepts' ? { ...s, shared: false, count: null, approved: null } : s,
        ),
      })),
    })
    const { w } = await mountWave(api, { section: 'concepts' })
    await typeReason(w, 'A long reason the client was writing')
    expect(w.find('[data-test="cv-gone"]').exists()).toBe(true)
    expect(w.get('[data-test="cv-gone"]').text()).toContain('What you typed is kept')
    expect(keptText.any()).toBe(true)
  })

  it('401 while writing: the session end is passed up and the typed text stays in memory for after the sign-in', async () => {
    const answer = vi.fn().mockRejectedValue(new ClientViewWriteError(401))
    const { w } = await mountWave(fakeApi({ actions: actions({ answer }) }), {
      section: 'concepts',
    })
    await typeReason(w, 'Text typed before the session ended')
    expect(w.emitted('unauthorized')).toBeTruthy()
    expect(keptText.any()).toBe(true)
  })

  it('nothing to answer yet: a shared section with no concepts says so, with no answer bar', async () => {
    const api = fakeApi({
      actions: actions(),
      concepts: vi.fn(async () => ({ data: [], meta: { total: 0, approved: 0 } })),
    })
    const { w } = await mountWave(api, { section: 'concepts' })
    expect(w.find('[data-test="cv-concept"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-answer"]').exists()).toBe(false)
    expect(w.text()).toContain('No concepts have been put forward yet')
  })

  it('a section that is not shared yet is a plain locked state, no answer bar', async () => {
    const { w } = await mountWave(fakeApi({ actions: actions() }), { section: 'matrix' })
    expect(w.find('[data-test="cv-not-shared"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-answer"]').exists()).toBe(false)
  })

  it('the concept used by these tests offers the answer bar (sanity)', async () => {
    const api = fakeApi({
      actions: actions(),
      concepts: vi.fn(async () => ({ data: [concept()], meta: { total: 1, approved: 0 } })),
    })
    const { w } = await mountWave(api, { section: 'concepts' })
    expect(w.find('[data-test="cv-answer-approve"]').exists()).toBe(true)
  })
})
