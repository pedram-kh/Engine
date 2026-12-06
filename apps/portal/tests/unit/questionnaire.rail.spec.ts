import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { i18n } from '@/i18n'
import { SECTIONS } from '@/questionnaire/definition'
import Rail from '@/questionnaire/Rail.vue'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

const qn = {
  state: {
    progress: {
      answered: 3,
      total: 35,
      sections: SECTIONS.map((s) => ({ key: s, answered: 0, total: 4, complete: false })),
    },
  },
  total: 35,
  othersIn: () => [],
}
const mountRail = (active: string) =>
  mount(Rail, {
    props: { active } as never,
    attachTo: document.body,
    global: { plugins: [i18n], provide: { [QUESTIONNAIRE_KEY as symbol]: qn } },
  })

afterEach(() => {
  document.body.innerHTML = ''
  vi.restoreAllMocks()
})

describe('the section list on a phone', () => {
  it('brings the section being filled in into view, now and when it changes (found in the walk)', async () => {
    const spy = vi.fn()
    Element.prototype.scrollIntoView = spy
    const w = mountRail('access')
    await w.vm.$nextTick()
    await w.vm.$nextTick()
    expect(spy).toHaveBeenCalledTimes(1)
    expect(spy.mock.contexts[0]).toBe(document.querySelector('[data-test="q-rail-access"]'))
    await w.setProps({ active: 'goals' })
    await w.vm.$nextTick()
    expect(spy).toHaveBeenCalledTimes(2)
    expect(spy.mock.contexts[1]).toBe(document.querySelector('[data-test="q-rail-goals"]'))
    w.unmount()
  })
})
