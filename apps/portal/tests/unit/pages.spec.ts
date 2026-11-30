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
  }
})

import { PortalHttpError, portalApi } from '@/api/portalApi'
import { i18n } from '@/i18n'
import CodePage from '@/pages/CodePage.vue'
import HomePage from '@/pages/HomePage.vue'
import SignInPage from '@/pages/SignInPage.vue'
import UnavailablePage from '@/pages/UnavailablePage.vue'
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

async function mountAt(component: object, path: string) {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/b/:key', name: 'sign-in', component: page },
      { path: '/b/:key/code', name: 'code', component: page },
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
  return { w, router }
}

describe('SignInPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    session.pendingEmail = ''
    session.person = null
  })

  it('shows an email field and "Send me a code", and nothing about the brand', async () => {
    const { w } = await mountAt(SignInPage, `/b/${KEY}`)
    expect(w.get('[data-test="signin-send"]').text()).toBe('Send me a code')
    expect(w.text()).not.toContain('Acme')
    w.unmount()
  })

  it('refuses a bad address before calling the server', async () => {
    const { w } = await mountAt(SignInPage, `/b/${KEY}`)
    await w.get('[data-test="signin-send"]').trigger('click')
    await flushPromises()
    expect(portalApi.requestCode).not.toHaveBeenCalled()
    expect(w.text()).toContain('Enter a valid email address.')
    w.unmount()
  })

  it('asks for a code and moves to the code page, whoever the address is', async () => {
    vi.mocked(portalApi.requestCode).mockResolvedValue(undefined)
    const { w, router } = await mountAt(SignInPage, `/b/${KEY}`)
    await w.get('[data-test="signin-email"] input').setValue('ana@client.example.test')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(portalApi.requestCode).toHaveBeenCalledWith(KEY, 'ana@client.example.test')
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('code'))
    expect(session.pendingEmail).toBe('ana@client.example.test')
    w.unmount()
  })

  it('a limit says so plainly; "session ended" shows a plain line', async () => {
    vi.mocked(portalApi.requestCode).mockRejectedValue(new PortalHttpError(429))
    const { w } = await mountAt(SignInPage, `/b/${KEY}?ended=1`)
    expect(w.find('[data-test="signin-ended"]').text()).toContain('signed out')
    await w.get('[data-test="signin-email"] input').setValue('ana@client.example.test')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(w.get('[data-test="signin-error"]').text()).toContain('Too many tries')
    w.unmount()
  })
})

describe('CodePage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.useRealTimers()
    session.pendingEmail = 'ana@client.example.test'
  })

  it('is a numeric one-time-code field of six digits; paste with spaces or letters keeps the digits', async () => {
    vi.mocked(portalApi.verifyCode).mockRejectedValue(new PortalHttpError(422))
    const { w } = await mountAt(CodePage, `/b/${KEY}/code`)
    const input = w.get('[data-test="code-input"] input')
    expect(input.attributes('autocomplete')).toBe('one-time-code')
    expect(input.attributes('inputmode')).toBe('numeric')
    expect(input.attributes('maxlength')).toBe('6')
    await input.setValue('12 34-56')
    await flushPromises()
    expect(portalApi.verifyCode).toHaveBeenCalledWith(KEY, 'ana@client.example.test', '123456')
    w.unmount()
  })

  it('one plain line for a wrong, old or unknown code, and the field is emptied', async () => {
    vi.mocked(portalApi.verifyCode).mockRejectedValue(new PortalHttpError(422))
    const { w } = await mountAt(CodePage, `/b/${KEY}/code`)
    await w.get('[data-test="code-input"] input').setValue('000000')
    await flushPromises()
    expect(w.get('[data-test="code-error"]').text()).toBe(
      'That code did not work. Check it, or ask for a new one.',
    )
    expect((w.get('[data-test="code-input"] input').element as HTMLInputElement).value).toBe('')
    expect(w.text()).not.toContain('ana@client.example.test')
    w.unmount()
  })

  it('a right code goes to home', async () => {
    vi.mocked(portalApi.verifyCode).mockResolvedValue(PERSON)
    const { w, router } = await mountAt(CodePage, `/b/${KEY}/code`)
    await w.get('[data-test="code-input"] input').setValue('123456')
    await flushPromises()
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('home'))
    expect(session.pendingEmail).toBe('')
    w.unmount()
  })

  it('"Send a new code" waits 60 seconds, then asks again', async () => {
    vi.useFakeTimers()
    vi.mocked(portalApi.requestCode).mockResolvedValue(undefined)
    const { w } = await mountAt(CodePage, `/b/${KEY}/code`)
    const btn = w.get('[data-test="code-resend"]')
    expect(btn.text()).toContain('60')
    expect(btn.attributes('disabled')).toBeDefined()
    await vi.advanceTimersByTimeAsync(60_000)
    expect(w.get('[data-test="code-resend"]').text()).toBe('Send a new code')
    await w.get('[data-test="code-resend"]').trigger('click')
    await flushPromises()
    expect(portalApi.requestCode).toHaveBeenCalledWith(KEY, 'ana@client.example.test')
    expect(w.get('[data-test="code-notice"]').text()).toContain('If this address has access')
    w.unmount()
    vi.useRealTimers()
  })
})

describe('HomePage and UnavailablePage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    resetWaves()
    session.person = PERSON
  })

  it('the shell: Catalyst and brand header, the person, Sign out, "Nothing has been shared yet.", and only the two tabs', async () => {
    const { w } = await mountAt(HomePage, `/b/${KEY}/home`)
    await flushPromises()
    expect(w.get('[data-test="portal-brand"]').text()).toBe('Acme portal')
    expect(w.get('[data-test="portal-logo"]').attributes('alt')).toBe('Catalyst')
    expect(w.get('[data-test="portal-person"]').text()).toBe('Ana Client')
    expect(w.get('[data-test="home-empty"]').text()).toContain('Nothing has been shared yet.')
    await flushPromises()
    expect(w.findAll('nav a').map((a) => a.text())).toEqual(['Home', 'Strategy & scripts'])
    expect(w.find('[data-test="portal-signout"]').exists()).toBe(true)
    w.unmount()
  })

  it('Home asks the server again: access removed means the sign-in page with the plain line', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    const { w, router } = await mountAt(HomePage, `/b/${KEY}/home`)
    await w.get('[data-test="portal-nav-home"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('sign-in')
    expect(router.currentRoute.value.query['ended']).toBe('1')
    expect(session.person).toBeNull()
    w.unmount()
  })

  it('Sign out ends the session and goes back to the sign-in page', async () => {
    vi.mocked(portalApi.signOut).mockResolvedValue(undefined)
    const { w, router } = await mountAt(HomePage, `/b/${KEY}/home`)
    await w.get('[data-test="portal-signout"]').trigger('click')
    await flushPromises()
    expect(portalApi.signOut).toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('sign-in')
    w.unmount()
  })

  it('the neutral page says nothing about why', async () => {
    const { w } = await mountAt(UnavailablePage, '/b/' + KEY)
    expect(w.get('[data-test="unavailable-heading"]').text()).toBe('This page is not available')
    w.unmount()
  })
})

describe('the signed-out pages wear the platform look', () => {
  it.each([
    ['sign-in', SignInPage, `/b/${KEY}`],
    ['code', CodePage, `/b/${KEY}/code`],
    ['not available', UnavailablePage, '/b/nope'],
  ])(
    '%s: the Catalyst logo, a "Client portal" label, the language switch, and no brand',
    async (_name, component, path) => {
      session.pendingEmail = 'ana@client.example.test'
      const { w } = await mountAt(component, path)
      expect(w.find('[data-test="auth-shell-logo"]').exists()).toBe(true)
      expect(w.get('[data-test="portal-label"]').text()).toBe('Client portal')
      expect(w.find('[data-test="portal-language"]').exists()).toBe(true)
      expect(w.text()).not.toContain('Acme')
      w.unmount()
    },
  )
})
