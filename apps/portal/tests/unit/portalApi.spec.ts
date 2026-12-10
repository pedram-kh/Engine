import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { PortalHttpError, portalApi } from '@/api/portalApi'

function reply(status: number, body: unknown = {}): Response {
  return new Response(status === 204 || status === 202 ? null : JSON.stringify(body), { status })
}
const person = {
  data: {
    id: 'p1',
    attributes: {
      name: 'Ana',
      email: 'ana@client.example.test',
      brand_name: 'Acme',
      portal_key: 'abcdefghjkmnpqrs',
    },
  },
}

describe('portalApi', () => {
  const fetchMock = vi.fn()
  beforeEach(() => {
    fetchMock.mockReset()
    vi.stubGlobal('fetch', fetchMock)
    // PL-8 Part P: the portal's own token name. Main's `XSRF-TOKEN` (same parent domain) is in the jar too and must never be sent.
    document.cookie = 'XSRF-TOKEN=main%3Dtoken'
    document.cookie = 'PORTAL-XSRF-TOKEN=tok%3D1'
  })
  afterEach(() => vi.unstubAllGlobals())

  it('POSTs go to the portal prefix, same origin, with credentials and the portal XSRF header, after one preflight', async () => {
    fetchMock.mockResolvedValueOnce(reply(204)).mockResolvedValueOnce(reply(202))
    await portalApi.requestCode('abcdefghjkmnpqrs', 'ana@client.example.test')
    const calls = fetchMock.mock.calls as Array<[string, RequestInit]>
    const pre = calls[0] as [string, RequestInit]
    const post = calls[1] as [string, RequestInit]
    expect(pre[0]).toBe('/api/v1/portal/csrf-cookie')
    expect(pre[1].credentials).toBe('include')
    expect(post[0]).toBe('/api/v1/portal/code/request')
    expect(post[1].credentials).toBe('include')
    expect((post[1].headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('tok=1')
    expect((post[1].headers as Record<string, string>)['X-XSRF-TOKEN']).not.toBe('main=token')
    expect(JSON.parse(String(post[1].body))).toEqual({
      key: 'abcdefghjkmnpqrs',
      email: 'ana@client.example.test',
    })
  })

  it('PL-8 Part P: a fresh token before EVERY write, never a remembered one', async () => {
    fetchMock.mockImplementation((url: string) =>
      Promise.resolve(reply(url.endsWith('/csrf-cookie') ? 204 : 202)),
    )
    await portalApi.requestCode('k', 'a@client.example.test')
    await portalApi.requestCode('k', 'b@client.example.test')
    await portalApi.signOut()
    const urls = (fetchMock.mock.calls as Array<[string, RequestInit]>).map((c) => c[0])
    expect(urls).toEqual([
      '/api/v1/portal/csrf-cookie',
      '/api/v1/portal/code/request',
      '/api/v1/portal/csrf-cookie',
      '/api/v1/portal/code/request',
      '/api/v1/portal/csrf-cookie',
      '/api/v1/portal/sign-out',
    ])
  })

  it('PL-8 Part P: reads send no token preflight', async () => {
    fetchMock.mockResolvedValue(reply(401))
    await portalApi.me()
    const urls = (fetchMock.mock.calls as Array<[string, RequestInit]>).map((c) => c[0])
    expect(urls).toEqual(['/api/v1/portal/me'])
  })

  it('PL-8 Part P: a write refused 419 is retried ONCE with a fresh token; a second 419 is the answer', async () => {
    let writes = 0
    fetchMock.mockImplementation((url: string) => {
      if (url.endsWith('/csrf-cookie')) return Promise.resolve(reply(204))
      writes++
      return Promise.resolve(reply(writes === 1 ? 419 : 202))
    })
    await portalApi.requestCode('k', 'a@client.example.test')
    expect((fetchMock.mock.calls as Array<[string, RequestInit]>).map((c) => c[0])).toEqual([
      '/api/v1/portal/csrf-cookie',
      '/api/v1/portal/code/request',
      '/api/v1/portal/csrf-cookie',
      '/api/v1/portal/code/request',
    ])

    fetchMock.mockReset()
    fetchMock.mockImplementation((url: string) =>
      Promise.resolve(reply(url.endsWith('/csrf-cookie') ? 204 : 419)),
    )
    await expect(portalApi.requestCode('k', 'a@client.example.test')).rejects.toMatchObject({
      status: 419,
    })
    expect(fetchMock).toHaveBeenCalledTimes(4)
  })
})

describe('PL-8 Part P: VITE_API_BASE_URL set to the API address', () => {
  afterEach(() => {
    vi.unstubAllEnvs()
    vi.unstubAllGlobals()
    vi.resetModules()
  })

  it('every call, the token preflight included, goes to the API address with credentials', async () => {
    vi.stubEnv('VITE_API_BASE_URL', 'https://api.example.test/api/v1/')
    vi.resetModules()
    const { portalApi: crossSite } = await import('@/api/portalApi')
    const fetchMock = vi.fn((url: string) =>
      Promise.resolve(reply(url.endsWith('/csrf-cookie') ? 204 : 202)),
    )
    vi.stubGlobal('fetch', fetchMock)
    document.cookie = 'PORTAL-XSRF-TOKEN=cross%3D1'
    await crossSite.requestCode('k', 'a@client.example.test')
    const calls = fetchMock.mock.calls as unknown as Array<[string, RequestInit]>
    expect(calls.map((c) => c[0])).toEqual([
      'https://api.example.test/api/v1/portal/csrf-cookie',
      'https://api.example.test/api/v1/portal/code/request',
    ])
    expect(calls.every((c) => c[1].credentials === 'include')).toBe(true)
    expect((calls[1]?.[1].headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('cross=1')
  })
})

describe('portalApi answers', () => {
  const fetchMock = vi.fn()
  beforeEach(() => {
    fetchMock.mockReset()
    vi.stubGlobal('fetch', fetchMock)
    document.cookie = 'PORTAL-XSRF-TOKEN=tok%3D1'
  })
  afterEach(() => vi.unstubAllGlobals())

  it('a 429 on a code request throws with the status; a 422 on verify throws with the status', async () => {
    fetchMock.mockResolvedValue(reply(429))
    await expect(portalApi.requestCode('k', 'e')).rejects.toMatchObject({ status: 429 })
    fetchMock.mockResolvedValue(reply(422))
    await expect(portalApi.verifyCode('k', 'e', '123456')).rejects.toBeInstanceOf(PortalHttpError)
  })

  it('verify and me return the person with the brand name and the portal key', async () => {
    fetchMock.mockImplementation(() => Promise.resolve(reply(200, person)))
    expect(await portalApi.verifyCode('k', 'e', '123456')).toEqual({
      id: 'p1',
      name: 'Ana',
      email: 'ana@client.example.test',
      brandName: 'Acme',
      portalKey: 'abcdefghjkmnpqrs',
    })
    expect((await portalApi.me())?.brandName).toBe('Acme')
  })

  it('me is null on 401 and sign-out accepts 401', async () => {
    // PL-8 Part P: sign-out now always fetches a fresh token first (the token address itself never answers 401).
    fetchMock.mockImplementation((url: string) =>
      Promise.resolve(reply(url.endsWith('/csrf-cookie') ? 204 : 401)),
    )
    expect(await portalApi.me()).toBeNull()
    await expect(portalApi.signOut()).resolves.toBeUndefined()
  })
})

describe('PL-6X.2 the waves read tells whether the onboarding features are on', () => {
  const reply = (header: string | null): Response =>
    new Response(JSON.stringify({ data: [] }), {
      status: 200,
      headers: header === null ? {} : { 'X-Portal-Features': header },
    })

  it('the header sets the flag; no header clears it; no other request is made', async () => {
    const { loadWaves } = await import('@/api/portalApi')
    const { session } = await import('@/stores/session')
    const fetchMock = vi.fn()
    vi.stubGlobal('fetch', fetchMock)
    fetchMock.mockResolvedValueOnce(reply('onboarding'))
    await loadWaves()
    expect(session.onboarding).toBe(true)
    fetchMock.mockResolvedValueOnce(reply(null))
    await loadWaves()
    expect(session.onboarding).toBe(false)
    expect(fetchMock).toHaveBeenCalledTimes(2)
    vi.unstubAllGlobals()
  })
})

describe('PL-8 R.5.2: ad review has its own header and never hides onboarding', () => {
  const reply = (features: string | null, ads: string | null): Response => {
    const headers: Record<string, string> = {}
    if (features !== null) headers['X-Portal-Features'] = features
    if (ads !== null) headers['X-Portal-Ads'] = ads
    return new Response(JSON.stringify({ data: [] }), { status: 200, headers })
  }
  // [onboarding header, ads header, onboarding seen, ad review seen]: ad review off, on alone, both on, both off.
  const cases: [string | null, string | null, boolean, boolean][] = [
    ['onboarding', null, true, false],
    [null, 'review', false, true],
    ['onboarding', 'review', true, true],
    [null, null, false, false],
  ]

  it.each(cases)(
    'X-Portal-Features %s, X-Portal-Ads %s: onboarding %s, ad review %s',
    async (features, ads, onboarding, adReview) => {
      const { loadWaves } = await import('@/api/portalApi')
      const { session } = await import('@/stores/session')
      const fetchMock = vi.fn().mockResolvedValueOnce(reply(features, ads))
      vi.stubGlobal('fetch', fetchMock)
      await loadWaves()
      expect(session.onboarding).toBe(onboarding)
      expect(session.adReview).toBe(adReview)
      expect(fetchMock).toHaveBeenCalledTimes(1) // no extra request to find out
      vi.unstubAllGlobals()
    },
  )

  it('the OLD build\'s exact test (=== "onboarding") still holds on every answer the server gives with onboarding on', () => {
    // The server sends X-Portal-Features exactly "onboarding" whether ad review is on or off (pinned by PortalFeatureHeadersTest).
    for (const ads of [null, 'review']) {
      expect(reply('onboarding', ads).headers.get('X-Portal-Features') === 'onboarding').toBe(true)
    }
  })

  it('a features list is read word by word; an unknown word does not hide onboarding', async () => {
    const { featureWords } = await import('@/api/portalApi')
    expect(featureWords('onboarding')).toEqual(['onboarding'])
    expect(featureWords(' Onboarding , ads ')).toEqual(['onboarding', 'ads'])
    expect(featureWords(null)).toEqual([])
    expect(featureWords('')).toEqual([])
  })
})
