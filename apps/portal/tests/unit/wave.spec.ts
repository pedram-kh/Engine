/** PL-4.2 — Home (the waves shared with the person) and the wave page (the shared views fed from the portal's routes). */
import { ClientViewError } from '@catalyst/client-view'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

const fake = vi.hoisted(() => ({
  header: vi.fn(),
  usps: vi.fn(),
  personas: vi.fn(),
  matrix: vi.fn(),
  concepts: vi.fn(),
  creators: vi.fn(),
  script: vi.fn(),
  image: vi.fn(),
}))
vi.mock('@/api/portalApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/portalApi')>('@/api/portalApi')
  return {
    ...actual,
    portalApi: { requestCode: vi.fn(), verifyCode: vi.fn(), me: vi.fn(), signOut: vi.fn() },
    loadWaves: vi.fn(),
    portalViewApi: vi.fn(() => fake),
  }
})

import { PortalHttpError, loadWaves, portalApi, portalViewApi } from '@/api/portalApi'
import { i18n } from '@/i18n'
import HomePage from '@/pages/HomePage.vue'
import WavePage from '@/pages/WavePage.vue'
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
const SECTIONS = ['personas', 'matrix', 'concepts', 'creators', 'scripts']
const header = (shared: string[], extra: Record<string, unknown> = {}) => ({
  id: 'W1',
  name: 'Spring <i>push</i>',
  usps: { shared: shared.includes('usps'), count: 3, approved: null },
  markets: [
    {
      id: 'M1',
      code: 'SK',
      name: 'Slovakia',
      countries: ['SK'],
      sections: SECTIONS.map((s) => ({
        section: s,
        shared: shared.includes(s),
        count: 2,
        approved: s === 'concepts' ? 2 : null,
      })),
    },
  ],
  ...extra,
})

async function mountAt(component: object, path: string) {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/b/:key', name: 'sign-in', component: page },
      { path: '/b/:key/home', name: 'home', component: page },
      { path: '/b/:key/w/:wave', name: 'wave', component: page },
    ],
  })
  await router.push(path)
  await router.isReady()
  const w = mount(component, {
    global: { plugins: [i18n, router, createVuetify({ components, directives })] },
    attachTo: document.body,
  })
  await flushPromises()
  return { w, router }
}

describe('Home with shared waves', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    resetWaves()
    session.person = PERSON
    vi.mocked(portalApi.me).mockResolvedValue(PERSON)
    fake.header.mockResolvedValue(header(['usps', 'concepts']))
  })

  it('lists each wave with its name as plain text, the markets, and the strip in its states, including "Not shared yet"', async () => {
    vi.mocked(loadWaves).mockResolvedValue([
      {
        id: 'W1',
        name: 'Spring <i>push</i>',
        sharedAt: '2026-11-20T10:00:00Z',
        markets: [{ id: 'M1', code: 'SK', name: 'Slovakia' }],
      },
    ])
    const { w } = await mountAt(HomePage, `/b/${KEY}/home`)
    expect(w.get('[data-test="home-wave-name"]').text()).toBe('Spring <i>push</i>')
    expect(w.find('[data-test="home-wave-name"] i').exists()).toBe(false)
    expect(w.get('[data-test="home-wave-markets"]').text()).toContain('Slovakia')
    const kind = (s: string) => w.get(`[data-test="cv-tab-${s}"]`).attributes('data-kind')
    expect(kind('usps')).toBe('plain')
    expect(kind('concepts')).toBe('done')
    expect(kind('matrix')).toBe('locked')
    expect(w.get('[data-test="cv-tab-matrix"]').text()).toContain('Not shared yet')
    expect(portalViewApi).toHaveBeenCalledWith('W1')
    expect(w.find('[data-test="home-empty"]').exists()).toBe(false)
    // Fix 1: the strip's colours are defined under `.cv-root`; outside it the number circles were black on black.
    expect(w.get('[data-test="home-wave-strip"]').element.closest('.cv-root')).not.toBeNull()
    expect(w.get('[data-test="cv-tab-usps"] .cv-tab__badge').text()).toBe('1')
    expect(w.find('[data-test="cv-tab-concepts"] .cv-tab__badge .mdi-check').exists()).toBe(true)
    w.unmount()
  })

  it('Open and a strip tab go to the wave, at that section', async () => {
    vi.mocked(loadWaves).mockResolvedValue([
      { id: 'W1', name: 'Spring', sharedAt: null, markets: [] },
    ])
    const { w, router } = await mountAt(HomePage, `/b/${KEY}/home`)
    await w.get('[data-test="home-wave-open"]').trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('wave'))
    await vi.waitFor(() => expect(router.currentRoute.value.params['wave']).toBe('W1'))
    await router.push(`/b/${KEY}/home`)
    await w.get('[data-test="cv-tab-concepts"]').trigger('click')
    await flushPromises()
    await vi.waitFor(() => expect(router.currentRoute.value.query['section']).toBe('concepts'))
    w.unmount()
  })

  it('nothing shared: the plain empty state and no strip', async () => {
    vi.mocked(loadWaves).mockResolvedValue([])
    const { w } = await mountAt(HomePage, `/b/${KEY}/home`)
    expect(w.get('[data-test="home-empty"]').text()).toContain('Nothing has been shared yet.')
    expect(w.find('[data-test="cv-strip"]').exists()).toBe(false)
    w.unmount()
  })

  it('a failed read says so and offers "Try again"', async () => {
    vi.mocked(loadWaves).mockRejectedValueOnce(new PortalHttpError(500))
    const { w } = await mountAt(HomePage, `/b/${KEY}/home`)
    expect(w.get('[data-test="home-error"]').text()).toContain('We could not load this just now.')
    vi.mocked(loadWaves).mockResolvedValue([])
    await w.get('[data-test="home-retry"]').trigger('click')
    await flushPromises()
    expect(w.find('[data-test="home-empty"]').exists()).toBe(true)
    w.unmount()
  })

  it('a session that ended (401) goes to the neutral sign-in page with the plain line', async () => {
    vi.mocked(loadWaves).mockRejectedValue(new PortalHttpError(401))
    const { w, router } = await mountAt(HomePage, `/b/${KEY}/home`)
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('sign-in'))
    await vi.waitFor(() => expect(router.currentRoute.value.query['ended']).toBe('1'))
    expect(session.person).toBeNull()
    w.unmount()
  })

  it('"Strategy & scripts" opens the newest wave, or Home while nothing is shared', async () => {
    vi.mocked(loadWaves).mockResolvedValue([{ id: 'W9', name: 'N', sharedAt: null, markets: [] }])
    const { w, router } = await mountAt(HomePage, `/b/${KEY}/home`)
    await w.get('[data-test="portal-nav-strategy"]').trigger('click')
    await flushPromises()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('wave'))
    await vi.waitFor(() => expect(router.currentRoute.value.params['wave']).toBe('W9'))
    w.unmount()
    resetWaves()
    vi.mocked(loadWaves).mockResolvedValue([])
    const again = await mountAt(HomePage, `/b/${KEY}/home`)
    await again.w.get('[data-test="portal-nav-strategy"]').trigger('click')
    await flushPromises()
    expect(again.router.currentRoute.value.name).toBe('home')
    again.w.unmount()
  })

  it('"Strategy & scripts" with access removed meets the sign-in page on that click', async () => {
    vi.mocked(loadWaves).mockResolvedValue([])
    const { w, router } = await mountAt(HomePage, `/b/${KEY}/home`)
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await w.get('[data-test="portal-nav-strategy"]').trigger('click')
    await flushPromises()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('sign-in'))
    expect(session.person).toBeNull()
    w.unmount()
  })
})

describe('WavePage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    resetWaves()
    session.person = PERSON
    vi.mocked(loadWaves).mockResolvedValue([])
    fake.header.mockResolvedValue(header(['usps', 'personas']))
    fake.usps.mockResolvedValue({
      data: { audience_title: null, usps: [] },
      meta: { answer: null, history: [], comments: { open: 0, resolved: 0 } },
    })
    fake.personas.mockResolvedValue({
      data: [],
      meta: { answer: null, history: [], comments: { open: 0, resolved: 0 } },
    })
  })

  it('draws the shared views from the portal api and keeps the choice in the address', async () => {
    const { w, router } = await mountAt(WavePage, `/b/${KEY}/w/W1?section=personas`)
    expect(portalViewApi).toHaveBeenCalledWith('W1')
    expect(w.get('[data-test="cv-crumb-wave"]').text()).toBe('Spring <i>push</i>')
    expect(w.find('[data-test="cv-crumb-wave"] i').exists()).toBe(false)
    expect(w.get('[data-test="portal-nav-strategy"]').attributes('aria-current')).toBe('page')
    await w.get('[data-test="cv-tab-usps"]').trigger('click')
    await flushPromises()
    await vi.waitFor(() => expect(router.currentRoute.value.query['section']).toBe('usps'))
    w.unmount()
  })

  it('PL-6.1 (A5): a section switch keeps the old content on screen until the new one is ready, then swaps once; an opened section shows at once', async () => {
    const empty = {
      data: [],
      meta: { answer: null, history: [], comments: { open: 0, resolved: 0 } },
    }
    let release: (v: unknown) => void = () => undefined
    const { w } = await mountAt(WavePage, `/b/${KEY}/w/W1?section=usps`)
    const shown = () => w.get('[data-slot="shown"]')
    expect(shown().find('[data-test="cv-usps"]').exists()).toBe(true)

    // Switch to Personas, whose read is held back: USPS stays, nothing loading is on screen.
    fake.personas.mockImplementation(() => new Promise((r) => (release = r)))
    await w.get('[data-test="cv-tab-personas"]').trigger('click')
    await flushPromises()
    expect(shown().find('[data-test="cv-usps"]').exists()).toBe(true)
    expect(shown().find('[data-test="cv-loading"]').exists()).toBe(false)
    await vi.waitFor(() => expect(w.find('[data-slot="staged"]').exists()).toBe(true))
    expect(shown().find('[data-test="cv-usps"]').exists()).toBe(true)
    expect(w.get('[data-slot="staged"]').attributes('aria-hidden')).toBe('true')

    release(empty)
    await flushPromises()
    expect(shown().find('[data-test="cv-personas"]').exists()).toBe(true)
    expect(w.findAll('[data-slot="shown"]')).toHaveLength(1)

    // Back to USPS (opened before): it shows at once, even while its fresh read is held back.
    let releaseUsps: (v: unknown) => void = () => undefined
    fake.usps.mockImplementation(() => new Promise((r) => (releaseUsps = r)))
    await w.get('[data-test="cv-tab-usps"]').trigger('click')
    await vi.waitFor(() => expect(shown().find('[data-test="cv-usps"]').exists()).toBe(true))
    expect(shown().find('[data-test="cv-loading"]').exists()).toBe(false)
    releaseUsps({ data: { audience_title: null, usps: [] }, meta: empty.meta })
    await flushPromises()
    expect(w.findAll('[data-slot="shown"]')).toHaveLength(1)
    w.unmount()
  })

  it('the breadcrumb root goes Home', async () => {
    const { w, router } = await mountAt(WavePage, `/b/${KEY}/w/W1`)
    await w.get('[data-test="cv-crumb-root"]').trigger('click')
    await flushPromises()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('home'))
    w.unmount()
  })

  it('a wave that is not shared (404) shows the plain "isn\'t available" state, never an error page', async () => {
    fake.header.mockRejectedValue(new ClientViewError(404))
    const { w } = await mountAt(WavePage, `/b/${KEY}/w/W1`)
    expect(w.get('[data-test="cv-wave-gone"]').text()).toContain("This isn't available")
    w.unmount()
  })

  it('a session that ended (401) goes to the neutral sign-in page', async () => {
    fake.header.mockRejectedValue(new ClientViewError(401))
    const { w, router } = await mountAt(WavePage, `/b/${KEY}/w/W1`)
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('sign-in'))
    await vi.waitFor(() => expect(router.currentRoute.value.query['ended']).toBe('1'))
    w.unmount()
  })
})
