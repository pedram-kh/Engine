/** PL-6X.2 questionnaire leftovers: heading and promise, "Next: <name>", "Shared with your team", Thanks, Check your answers, goal cards. */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

vi.mock('@/api/questionnaireApi', async () => {
  const actual =
    await vi.importActual<typeof import('@/api/questionnaireApi')>('@/api/questionnaireApi')
  return { ...actual, questionnaireApi: { load: vi.fn(), answer: vi.fn(), submit: vi.fn() } }
})

import { questionnaireApi, type QState } from '@/api/questionnaireApi'
import { i18n } from '@/i18n'
import QuestionnairePage from '@/pages/QuestionnairePage.vue'
import ChoiceInput from '@/questionnaire/inputs/ChoiceInput.vue'
import ReviewView from '@/questionnaire/ReviewView.vue'
import ThanksView from '@/questionnaire/ThanksView.vue'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'
import { BY_KEY, SECTIONS } from '@/questionnaire/definition'
import { session } from '@/stores/session'

const KEY = 'abcdefghjkmnpqrs'
const vuetify = () => createVuetify({ components, directives })
const state = (over: Partial<QState> = {}): QState => ({
  state: 'open',
  sent_at: '2026-12-01T10:00:00Z',
  submitted_at: null,
  submitted_by: null,
  changed_after_submit_at: null,
  progress: {
    answered: 3,
    total: 35,
    required_total: 30,
    required_answered: 3,
    complete: false,
    sections: SECTIONS.map((s) => ({
      key: s,
      answered: 0,
      total: 4,
      required_total: 4,
      required_answered: 0,
      complete: false,
      skipped: [],
    })),
  },
  questions: [],
  meta_partner_id: null,
  design_contact_email: null,
  booking_url: null,
  ...over,
})

beforeEach(() => {
  vi.clearAllMocks()
  document.body.innerHTML = ''
  session.person = {
    id: 'p',
    name: 'Ana Client',
    email: 'ana@client.example.test',
    brandName: 'Acme Foods',
    portalKey: KEY,
  }
  session.onboarding = null
  vi.mocked(questionnaireApi.load).mockResolvedValue(state())
})
afterEach(() => vi.restoreAllMocks())

async function page(section: string) {
  const stub = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/b/:key/home', name: 'home', component: stub },
      { path: '/b/:key/team', name: 'team', component: stub },
      { path: '/b/:key', name: 'sign-in', component: stub },
      {
        path: '/b/:key/questionnaire/:section?',
        name: 'questionnaire',
        component: QuestionnairePage,
      },
      { path: '/b/:key/w/:wave', name: 'wave', component: stub },
    ],
  })
  await router.push({ name: 'questionnaire', params: { key: KEY, section } })
  await router.isReady()
  const w = mount(
    { template: '<RouterView />' },
    { global: { plugins: [i18n, router, vuetify()] }, attachTo: document.body },
  )
  await flushPromises()
  return { w, router }
}

describe('page heading, promise, Next: <name>, Shared with your team', () => {
  it('draws the heading with the brand and the promise line, and the next button names the next section', async () => {
    const { w } = await page('business')
    expect(document.querySelector('[data-test="q-heading"]')?.textContent?.trim()).toBe(
      'Tell us about Acme Foods',
    )
    expect(document.querySelector('[data-test="q-promise"]')?.textContent).toContain('20 minutes')
    expect(document.querySelector('[data-test="q-next"]')?.textContent).toContain('Next: ')
    expect(document.querySelector('[data-test="q-next"]')?.textContent).toContain(
      String(i18n.global.t(`cv.q.section.${SECTIONS[1]}.title`)),
    )
    w.unmount()
  })

  it('the last section says "Check your answers", not a name', async () => {
    const { w } = await page(SECTIONS[SECTIONS.length - 1]!)
    expect(document.querySelector('[data-test="q-next"]')?.textContent).toContain(
      'Check your answers',
    )
    w.unmount()
  })

  it('the "Shared with your team" card under the rail opens Team, and the page tells the shell the features are on', async () => {
    const { w, router } = await page('business')
    expect(document.querySelector('[data-test="q-shared"]')?.textContent).toContain(
      'Shared with your team',
    )
    expect(session.onboarding).toBe(true)
    ;(document.querySelector('[data-test="q-shared-open"]') as HTMLElement).click()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('team'))
    w.unmount()
  })

  it('Thanks has no rail and no heading block: the thanks view with "What happens next" and "Go to portal home"', async () => {
    vi.mocked(questionnaireApi.load).mockResolvedValue(
      state({ state: 'submitted', submitted_at: '2026-12-02T10:00:00Z' }),
    )
    const { w, router } = await page('thanks')
    expect(document.querySelector('[data-test="q-rail"]')).toBeNull()
    expect(document.querySelector('[data-test="q-heading"]')).toBeNull()
    expect(document.querySelector('[data-test="q-thanks-next"]')?.textContent).toContain(
      'What happens next',
    )
    expect(document.querySelectorAll('[data-test="q-thanks-next"] li')).toHaveLength(3)
    expect(document.querySelector('[data-test="q-thanks"] h2')?.textContent).toContain(
      'Thanks Ana, that',
    )
    ;(document.querySelector('[data-test="q-go-home"]') as HTMLElement).click()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('home'))
    w.unmount()
  })
})

describe('Thanks, Check your answers, goals', () => {
  const provide = (qn: unknown) => ({ [QUESTIONNAIRE_KEY as symbol]: qn })

  it('Thanks: Book kick-off call only for an https link', () => {
    for (const [url, shown] of [
      ['https://cal.example.test/x', true],
      ['http://cal.example.test/x', false],
      [null, false],
    ] as const) {
      const w = mount(ThanksView, {
        global: {
          plugins: [i18n, vuetify()],
          provide: provide({ state: { booking_url: url, submitted_at: null } }),
        },
        attachTo: document.body,
      })
      expect(w.find('[data-test="q-book"]').exists()).toBe(shown)
      w.unmount()
    }
  })

  it('Check your answers: the info strip, a row per section with a tick, a Complete or Needs answer pill and an Edit button', () => {
    const qn = {
      question: () => undefined,
      missingIn: (s: string) => (s === 'business' ? [] : ['x']),
      missing: false,
      submitting: false,
      submitFailed: false,
      submit: vi.fn(),
      filesChanged: vi.fn(),
    }
    const w = mount(ReviewView, {
      global: { plugins: [i18n, vuetify()], provide: provide(qn) },
      attachTo: document.body,
    })
    expect(w.get('[data-test="q-review-info"]').text()).toContain('your agency is told')
    expect(w.get('[data-test="review-section-state-business"]').text()).toBe('Complete')
    expect(w.get(`[data-test="review-section-state-${SECTIONS[1]}"]`).text()).toBe('Needs answer')
    const edit = w.get('[data-test="review-edit-business"]')
    expect(edit.classes()).toContain('v-btn')
    edit.trigger('click')
    expect(w.emitted('edit')?.[0]).toEqual(['business'])
    w.unmount()
  })

  it('the four built goals are cards with a sub-line; other questions have none', () => {
    const goals = mount(ChoiceInput, {
      props: { def: BY_KEY['goal_primary']!, modelValue: null, labelledby: 'x' },
      global: { plugins: [i18n] },
      attachTo: document.body,
    })
    for (const o of ['sales', 'new_customers', 'app_installs', 'brand_awareness']) {
      expect(goals.get(`[data-test="q-goal_primary-sub-${o}"]`).text().length).toBeGreaterThan(5)
    }
    expect(goals.findAll('.qn-chip--card')).toHaveLength(4)
    goals.unmount()
    const spend = mount(ChoiceInput, {
      props: { def: BY_KEY['spend_range']!, modelValue: null, labelledby: 'x' },
      global: { plugins: [i18n] },
      attachTo: document.body,
    })
    expect(spend.findAll('.qn-chip__sub')).toHaveLength(0)
    expect(spend.findAll('.qn-chip--card')).toHaveLength(0)
    spend.unmount()
  })
})
