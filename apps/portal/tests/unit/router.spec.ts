import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/api/portalApi', () => ({
  portalApi: { me: vi.fn(), requestCode: vi.fn(), verifyCode: vi.fn(), signOut: vi.fn() },
}))

import { portalApi } from '@/api/portalApi'
import { router } from '@/router'
import { session } from '@/stores/session'

const KEY = 'abcdefghjkmnpqrs'
const OTHER = 'zzzzzzzzzzzzzzzz'
const person = (portalKey: string) => ({
  id: 'p',
  name: 'Ana',
  email: 'a@client.example.test',
  brandName: 'Acme',
  portalKey,
})

describe('router guards', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    session.person = null
    session.pendingEmail = ''
    await router.push('/')
  })

  it('a key of the wrong shape is the neutral page', async () => {
    await router.push('/b/not-a-key')
    expect(router.currentRoute.value.name).toBe('unavailable')
    expect(portalApi.me).not.toHaveBeenCalled()
  })

  it('home without a session goes to sign-in with the "ended" line', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await router.push(`/b/${KEY}/home`)
    expect(router.currentRoute.value.name).toBe('sign-in')
    expect(router.currentRoute.value.query['ended']).toBe('1')
  })

  it('a remembered browser opening the sign-in address goes straight to home (reload keeps the session)', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(person(KEY))
    await router.push(`/b/${KEY}`)
    expect(router.currentRoute.value.name).toBe('home')
  })

  it("another brand's link never shows that brand's name or page: a signed-in person is sent to their own address", async () => {
    vi.mocked(portalApi.me).mockResolvedValue(person(KEY))
    await router.push(`/b/${OTHER}/home`)
    expect(router.currentRoute.value.params['key']).toBe(KEY)
  })

  it('a wave page without a session goes to sign-in with the "ended" line, and asks for nothing else', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await router.push(`/b/${KEY}/w/01HWAVE`)
    expect(router.currentRoute.value.name).toBe('sign-in')
    expect(router.currentRoute.value.query['ended']).toBe('1')
  })

  it("another brand's address never shows a wave: the person is sent to their own home", async () => {
    vi.mocked(portalApi.me).mockResolvedValue(person(KEY))
    await router.push(`/b/${OTHER}/w/01HWAVE`)
    expect(router.currentRoute.value.name).toBe('home')
    expect(router.currentRoute.value.params['key']).toBe(KEY)
  })

  it('a signed-in person on their own address reaches the wave page', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(person(KEY))
    await router.push(`/b/${KEY}/w/01HWAVE?section=concepts`)
    expect(router.currentRoute.value.name).toBe('wave')
    expect(router.currentRoute.value.query['section']).toBe('concepts')
  })

  it('the code page without an address typed goes back to sign-in', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await router.push(`/b/${KEY}/code`)
    expect(router.currentRoute.value.name).toBe('sign-in')
  })
})

describe('PL-6X.2 team route', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    session.person = null
    await router.push('/')
  })

  it("the Team page is behind the same guard: no session goes to sign-in, and another brand's link goes to the person's own brand", async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await router.push(`/b/${KEY}/team`)
    expect(router.currentRoute.value.name).toBe('sign-in')
    expect(router.currentRoute.value.query['ended']).toBe('1')

    vi.mocked(portalApi.me).mockResolvedValue(person(KEY))
    await router.push(`/b/${OTHER}/team`)
    expect(router.currentRoute.value.name).toBe('home')
    expect(router.currentRoute.value.params['key']).toBe(KEY)
  })
})

describe('PL-6X.2 files route', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    session.person = null
    await router.push('/')
  })

  it("the Files page is behind the same guard: no session goes to sign-in, and another brand's link goes to the person's own brand", async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await router.push(`/b/${KEY}/files`)
    expect(router.currentRoute.value.name).toBe('sign-in')
    expect(router.currentRoute.value.query['ended']).toBe('1')

    vi.mocked(portalApi.me).mockResolvedValue(person(KEY))
    await router.push(`/b/${OTHER}/files`)
    expect(router.currentRoute.value.name).toBe('home')
    expect(router.currentRoute.value.params['key']).toBe(KEY)
  })
})
