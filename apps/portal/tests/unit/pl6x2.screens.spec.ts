import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

vi.mock('@/api/portalApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/portalApi')>('@/api/portalApi')
  return {
    ...actual,
    portalApi: { requestCode: vi.fn(), verifyCode: vi.fn(), me: vi.fn(), signOut: vi.fn() },
    loadWaves: vi.fn(async () => []),
    portalViewApi: vi.fn(() => ({ header: vi.fn(async () => null) })),
    homeApi: { load: vi.fn() },
    teamApi: { load: vi.fn(), invite: vi.fn() },
  }
})
vi.mock('@/api/questionnaireApi', async () => {
  const actual =
    await vi.importActual<typeof import('@/api/questionnaireApi')>('@/api/questionnaireApi')
  return { ...actual, questionnaireApi: { load: vi.fn(async () => null) } }
})

import { OnboardingHttpError, homeApi, portalApi, teamApi, type PortalHome } from '@/api/portalApi'
import { questionnaireApi } from '@/api/questionnaireApi'
import { i18n } from '@/i18n'
import HomePage from '@/pages/HomePage.vue'
import TeamPage from '@/pages/TeamPage.vue'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const KEY = 'abcdefghjkmnpqrs'
const PERSON = {
  id: 'p1',
  name: 'Ana Client',
  email: 'ana@client.example.test',
  brandName: 'Acme',
  portalKey: KEY,
}

async function mountAt(component: object, name: string) {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/b/:key', name: 'sign-in', component: page },
      { path: '/b/:key/home', name: 'home', component: page },
      { path: '/b/:key/team', name: 'team', component: page },
      { path: '/b/:key/files', name: 'files', component: page },
      { path: '/b/:key/questionnaire/:section?', name: 'questionnaire', component: page },
      { path: '/b/:key/w/:wave', name: 'wave', component: page },
      { path: '/:pathMatch(.*)*', name: 'unavailable', component: page },
    ],
  })
  await router.push({ name, params: { key: KEY } })
  await router.isReady()
  const w = mount(component, {
    global: { plugins: [i18n, router, createVuetify({ components, directives })] },
    attachTo: document.body,
  })
  await flushPromises()
  return { w, router }
}

const home = (over: Partial<PortalHome> = {}): PortalHome => ({
  questionnaire: { state: 'unsent', answered: 0, total: 0, submitted_at: null },
  waves: [],
  awaiting_total: 0,
  requests: [],
  kickoff_url: null,
  ...over,
})

beforeEach(() => {
  vi.clearAllMocks()
  resetWaves()
  session.person = { ...PERSON }
  session.onboarding = null
})

describe('PL-6X.2 top bar', () => {
  it("flag off (onboarding unknown or off): exactly today's bar, Home and Strategy & scripts, no Team, no bell, no message icon", async () => {
    const { w } = await mountAt(HomePage, 'home')
    const tabs = w.findAll('.portal-header__tab').map((t) => t.attributes('data-test'))
    expect(tabs).toEqual(['portal-nav-home', 'portal-nav-strategy'])
    expect(w.find('[data-test="portal-nav-team"]').exists()).toBe(false)
    expect(w.find('[data-test="home-needs"]').exists()).toBe(false)
    expect(w.html()).not.toMatch(/mdi-bell|mdi-message|mdi-email|Ads/)
    expect(homeApi.load).not.toHaveBeenCalled()
    w.unmount()
  })

  it('flag on: Home, Strategy & scripts, Files and Team, in that order, and nothing else (no Ads, no bell, no message icon)', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(home())
    const { w } = await mountAt(HomePage, 'home')
    const tabs = w.findAll('.portal-header__tab').map((t) => t.attributes('data-test'))
    expect(tabs).toEqual([
      'portal-nav-home',
      'portal-nav-strategy',
      'portal-nav-files',
      'portal-nav-team',
    ])
    expect(w.html()).not.toMatch(/mdi-bell|mdi-message|Ads/)
    w.unmount()
  })

  it.each([
    ['ad review off', false],
    ['ad review on', true],
  ])(
    'PL-8 R.5.2: onboarding on and %s: Files and Team are drawn and Home asks for what needs you',
    async (_label, adReview) => {
      session.onboarding = true
      session.adReview = adReview
      vi.mocked(homeApi.load).mockResolvedValue(home())
      const { w } = await mountAt(HomePage, 'home')
      const tabs = w.findAll('.portal-header__tab').map((t) => t.attributes('data-test'))
      // PL-8 Session B (g): with ad review on, the Ads tab follows "Strategy & scripts"; off, the bar is unchanged.
      expect(tabs).toEqual([
        'portal-nav-home',
        'portal-nav-strategy',
        ...(adReview ? ['portal-nav-ads'] : []),
        'portal-nav-files',
        'portal-nav-team',
      ])
      expect(homeApi.load).toHaveBeenCalledTimes(1)
      session.adReview = false
      w.unmount()
    },
  )

  it("PL-8 R.5.2 and Session B (g): ad review on with onboarding off: today's bar plus the Ads tab, and no onboarding tab", async () => {
    session.onboarding = false
    session.adReview = true
    const { w } = await mountAt(HomePage, 'home')
    const tabs = w.findAll('.portal-header__tab').map((t) => t.attributes('data-test'))
    expect(tabs).toEqual(['portal-nav-home', 'portal-nav-strategy', 'portal-nav-ads'])
    session.adReview = false
    w.unmount()
  })
})

describe('PL-6X.2 Home: what needs you', () => {
  it('an open file request is an item ("Your agency asked for: <title>") with Upload a file, which opens Files with that request chosen', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        requests: [{ id: 'r1', title: 'Brand guidelines', requested_at: '2026-12-02T10:00:00Z' }],
      }),
    )
    const { w, router } = await mountAt(HomePage, 'home')
    const item = w.get('[data-test="home-need-request-r1"]')
    expect(item.text()).toContain('Your agency asked for: Brand guidelines')
    expect(w.find('[data-test="home-needs-empty"]').exists()).toBe(false)
    await item.get('[data-test="home-need-open"]').trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('files'))
    expect(router.currentRoute.value.query['request']).toBe('r1')
    w.unmount()
  })

  it('lists the questionnaire to finish, the answers waiting per wave, the kick-off link, and nothing the client does not need', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        questionnaire: { state: 'open', answered: 12, total: 35, submitted_at: null },
        waves: [
          { id: 'w1', name: 'Spring wave', awaiting: 3 },
          { id: 'w2', name: 'Quiet wave', awaiting: 0 },
        ],
        awaiting_total: 3,
        kickoff_url: 'https://cal.example.test/book',
      }),
    )
    const { w, router } = await mountAt(HomePage, 'home')
    expect(w.get('[data-test="home-need-questionnaire"]').text()).toContain(
      'Finish the onboarding questionnaire',
    )
    expect(w.get('[data-test="home-need-questionnaire"]').text()).toContain('12 of 35')
    // A1: the wave is a TASK: "Approve <n> items in <wave>", no sub-line repeating the count, the button "Review".
    const task = w.get('[data-test="home-need-wave-w1"]')
    expect(task.get('h3').text()).toBe('Approve 3 items in Spring wave')
    expect(task.find('p').exists()).toBe(false)
    expect(task.text()).not.toContain('waiting for your approval')
    expect(task.get('[data-test="home-need-open"]').text()).toBe('Review')
    expect(w.find('[data-test="home-need-wave-w2"]').exists()).toBe(false)
    const link = w.get('[data-test="home-kickoff-open"]')
    expect(link.attributes('href')).toBe('https://cal.example.test/book')
    expect(link.attributes('rel')).toContain('noopener')
    expect(w.find('[data-test="home-needs-empty"]').exists()).toBe(false)
    expect(w.html()).not.toContain('v-html')
    await w.get('[data-test="home-need-wave-w1"] [data-test="home-need-open"]').trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('wave'))
    w.unmount()
  })

  it('A1: the wave task title is singular for one item and plural for several, in the chosen language', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        waves: [
          { id: 'w1', name: 'Spring wave', awaiting: 1 },
          { id: 'w2', name: 'Autumn wave', awaiting: 4 },
        ],
        awaiting_total: 5,
      }),
    )
    const { w } = await mountAt(HomePage, 'home')
    expect(w.get('[data-test="home-need-wave-w1"] h3').text()).toBe('Approve 1 item in Spring wave')
    expect(w.get('[data-test="home-need-wave-w2"] h3').text()).toBe(
      'Approve 4 items in Autumn wave',
    )
    w.unmount()
  })

  it('a complete questionnaire says "check and send"; a link that is not https is never drawn', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        questionnaire: { state: 'open', answered: 35, total: 35, submitted_at: null },
        kickoff_url: 'http://insecure.example.test/x',
      }),
    )
    const { w } = await mountAt(HomePage, 'home')
    expect(w.get('[data-test="home-need-questionnaire"]').text()).toContain('Check your answers')
    expect(w.find('[data-test="home-kickoff"]').exists()).toBe(false)
    w.unmount()
  })

  it('nothing needs the client: an honest empty state, and a submitted questionnaire is not a need', async () => {
    session.onboarding = true
    vi.mocked(homeApi.load).mockResolvedValue(
      home({
        questionnaire: {
          state: 'submitted',
          answered: 35,
          total: 35,
          submitted_at: '2026-12-01T10:00:00Z',
        },
      }),
    )
    const { w } = await mountAt(HomePage, 'home')
    expect(w.get('[data-test="home-needs-empty"]').text()).toContain('Nothing needs you right now.')
    expect(w.find('[data-test="home-need-questionnaire"]').exists()).toBe(false)
    w.unmount()
  })

  it('the questionnaire card of today shows with the flag off, and the needs list is absent', async () => {
    vi.mocked(questionnaireApi.load).mockResolvedValue({
      state: 'open',
      sent_at: null,
      submitted_at: null,
      submitted_by: null,
      changed_after_submit_at: null,
      progress: {
        answered: 2,
        total: 9,
        required_total: 9,
        required_answered: 2,
        complete: false,
        sections: [],
      },
      questions: [],
      meta_partner_id: null,
      design_contact_email: null,
      booking_url: null,
    })
    const { w } = await mountAt(HomePage, 'home')
    expect(w.find('[data-test="home-questionnaire"]').exists()).toBe(true)
    expect(w.find('[data-test="home-needs"]').exists()).toBe(false)
    w.unmount()
  })
})

describe('PL-6X.2 Team', () => {
  const people = [
    {
      id: 'a',
      name: 'Ana Client',
      email: 'ana@client.example.test',
      status: 'active' as const,
      you: true,
      added_by_client: false,
    },
    {
      id: 'b',
      name: 'Ben Client',
      email: 'ben@client.example.test',
      status: 'invited' as const,
      you: false,
      added_by_client: true,
    },
  ]

  it('lists name, address and state, marks "you", and offers no role, permission or resend', async () => {
    vi.mocked(teamApi.load).mockResolvedValue({ people, max_people: 25 })
    const { w } = await mountAt(TeamPage, 'team')
    expect(w.get('[data-test="team-person-a"]').text()).toContain('Ana Client')
    expect(w.get('[data-test="team-person-a"]').text()).toContain('You')
    expect(w.get('[data-test="team-person-b"]').text()).toContain('ben@client.example.test')
    expect(w.get('[data-test="team-state-a"]').text()).toBe('Active')
    expect(w.get('[data-test="team-state-b"]').text()).toBe('Invited')
    expect(w.text()).not.toMatch(/role|permission|resend|remove/i)
    expect(session.onboarding).toBe(true)
    w.unmount()
  })

  it('invites a colleague with a name and an address, clears the form and shows the new list', async () => {
    vi.mocked(teamApi.load).mockResolvedValue({ people: [people[0]!], max_people: 25 })
    vi.mocked(teamApi.invite).mockResolvedValue(people)
    const { w } = await mountAt(TeamPage, 'team')
    await w.get('[data-test="team-name"]').setValue('Ben Client')
    await w.get('[data-test="team-email"]').setValue('ben@client.example.test')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(teamApi.invite).toHaveBeenCalledWith('Ben Client', 'ben@client.example.test')
    expect(w.find('[data-test="team-sent"]').exists()).toBe(true)
    expect(w.find('[data-test="team-person-b"]').exists()).toBe(true)
    expect((w.get('[data-test="team-name"]').element as HTMLInputElement).value).toBe('')
    w.unmount()
  })

  it.each([
    ['team_full', 'Your team is full'],
    ['team_too_many_invitations', "today's limit"],
    ['team_cannot_add', 'That person cannot be added.'],
    ['team_invalid', 'Check the name and the email address.'],
    ['something_else', 'The invitation could not be sent.'],
  ])(
    'a refusal "%s" is said in plain words and never says where else an address is known',
    async (code, words) => {
      vi.mocked(teamApi.load).mockResolvedValue({ people: [people[0]!], max_people: 25 })
      vi.mocked(teamApi.invite).mockRejectedValue(new OnboardingHttpError(422, code))
      const { w } = await mountAt(TeamPage, 'team')
      await w.get('[data-test="team-name"]').setValue('Ben')
      await w.get('[data-test="team-email"]').setValue('ben@client.example.test')
      await w.get('form').trigger('submit')
      await flushPromises()
      const text = w.get('[data-test="team-refusal"]').text()
      expect(text).toContain(words)
      expect(text).not.toMatch(/another brand|other brand|removed|already/i)
      expect(w.find('[data-test="team-sent"]').exists()).toBe(false)
      w.unmount()
    },
  )

  it('a bad address is refused before the server is asked', async () => {
    vi.mocked(teamApi.load).mockResolvedValue({ people: [people[0]!], max_people: 25 })
    const { w } = await mountAt(TeamPage, 'team')
    await w.get('[data-test="team-name"]').setValue('Ben')
    await w.get('[data-test="team-email"]').setValue('not an address')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(teamApi.invite).not.toHaveBeenCalled()
    expect(w.get('[data-test="team-refusal"]').text()).toContain('Check the name')
    w.unmount()
  })

  it('with the features off (404) the page becomes the neutral "not available" page and the tab is not drawn', async () => {
    session.onboarding = true
    vi.mocked(teamApi.load).mockRejectedValue(new OnboardingHttpError(404, 'not_found'))
    const { w, router } = await mountAt(TeamPage, 'team')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('unavailable'))
    expect(session.onboarding).toBe(false)
    w.unmount()
  })

  it('a session that ended (401) goes to sign-in', async () => {
    vi.mocked(teamApi.load).mockRejectedValue(new OnboardingHttpError(401))
    const { w, router } = await mountAt(TeamPage, 'team')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('sign-in'))
    expect(vi.mocked(portalApi.me)).not.toHaveBeenCalled()
    w.unmount()
  })
})
