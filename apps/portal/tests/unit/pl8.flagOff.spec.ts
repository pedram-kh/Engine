/**
 * PL-8 Session B — with ad review off (`X-Portal-Ads` absent), no portal page gains a node or a request (production-line-sprints §2
 * ruling 4). Every request a page makes goes through `fetch`, so `fetch` itself is faked and every URL asked for is recorded: none may
 * name the ad endpoints. Positive controls: the same page with ad review on draws the Ads tab and asks for the ad batches.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

import { i18n } from '@/i18n'
import CodePage from '@/pages/CodePage.vue'
import FilesPage from '@/pages/FilesPage.vue'
import HomePage from '@/pages/HomePage.vue'
import QuestionnairePage from '@/pages/QuestionnairePage.vue'
import SignInPage from '@/pages/SignInPage.vue'
import TeamPage from '@/pages/TeamPage.vue'
import UnavailablePage from '@/pages/UnavailablePage.vue'
import WavePage from '@/pages/WavePage.vue'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const KEY = 'abcdefghjkmnpqrs'
const ROUTES = [
  ['sign-in', '/b/:key'],
  ['code', '/b/:key/code'],
  ['home', '/b/:key/home'],
  ['team', '/b/:key/team'],
  ['files', '/b/:key/files'],
  ['questionnaire', '/b/:key/questionnaire/:section?'],
  ['wave', '/b/:key/w/:wave'],
  ['ads', '/b/:key/ads'],
  ['ads-batch', '/b/:key/ads/:batch'],
  ['ads-folder', '/b/:key/ads/:batch/c/:creator'],
  ['ads-item', '/b/:key/ads/:batch/i/:item'],
  ['ads-sent', '/b/:key/ads/:batch/sent'],
  ['unavailable', '/:pathMatch(.*)*'],
] as const
const AD_REQUEST = /\/ads\/|\/ads$|client-comments/

let urls: string[] = []

function fakeFetch(adsHeader = false): void {
  urls = []
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: RequestInfo | URL) => {
      const url = String(input)
      urls.push(url)
      if (url.endsWith('/waves'))
        return new Response(JSON.stringify({ data: [] }), {
          status: 200,
          headers: {
            'Content-Type': 'application/json',
            ...(adsHeader ? { 'X-Portal-Ads': 'review' } : {}),
          },
        })
      if (url.includes('ads/batches'))
        return new Response(JSON.stringify({ data: { batches: [] } }), { status: 200 })
      return new Response(JSON.stringify({ errors: [] }), { status: 404 })
    }),
  )
}

async function mountAt(component: object, name: string) {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ROUTES.map(([n, path]) => ({ name: n, path, component: page })),
  })
  const params: Record<string, string | string[]> =
    name === 'unavailable' ? { pathMatch: [''] } : { key: KEY }
  if (name === 'wave') params['wave'] = 'w1'
  await router.push({ name, params })
  await router.isReady()
  const w = mount(component, {
    global: { plugins: [i18n, router, createVuetify({ components, directives })] },
    attachTo: document.body,
  })
  await flushPromises()
  await flushPromises()
  return w
}

beforeEach(() => {
  resetWaves()
  fakeFetch()
  session.person = {
    id: 'p1',
    name: 'Ana Client',
    email: 'ana@client.example.test',
    brandName: 'Acme',
    portalKey: KEY,
  }
  session.onboarding = true
  session.adReview = false
})
afterEach(() => {
  vi.unstubAllGlobals()
  session.adReview = false
  session.onboarding = null
  document.body.innerHTML = ''
})

describe('PL-8 flag off: no page gains a node or a request', () => {
  it.each([
    ['sign-in', SignInPage],
    ['code', CodePage],
    ['home', HomePage],
    ['team', TeamPage],
    ['files', FilesPage],
    ['questionnaire', QuestionnairePage],
    ['wave', WavePage],
    ['unavailable', UnavailablePage],
  ] as const)('%s: no Ads tab, no ad node, no ad request', async (name, component) => {
    const w = await mountAt(component, name)
    expect(document.body.querySelector('[data-test="portal-nav-ads"]')).toBeNull()
    expect(document.body.querySelector('[data-test^="ads-"]')).toBeNull()
    expect(document.body.querySelector('[data-test^="home-need-ads-"]')).toBeNull()
    expect(urls.filter((u) => AD_REQUEST.test(u))).toEqual([])
    w.unmount()
  })

  it('positive control: Home with ad review on (the waves read says `X-Portal-Ads: review`) draws the Ads tab and asks for the ad batches', async () => {
    fakeFetch(true)
    session.adReview = true
    const w = await mountAt(HomePage, 'home')
    expect(document.body.querySelector('[data-test="portal-nav-ads"]')).not.toBeNull()
    expect(urls.some((u) => u.includes('ads/batches'))).toBe(true)
    w.unmount()
  })

  it('positive control: the Team page with ad review on draws the Ads tab (the shell is shared)', async () => {
    fakeFetch(true)
    session.adReview = true
    const w = await mountAt(TeamPage, 'team')
    expect(document.body.querySelector('[data-test="portal-nav-ads"]')).not.toBeNull()
    w.unmount()
  })
})
