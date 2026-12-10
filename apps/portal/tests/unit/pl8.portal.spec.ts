/**
 * PL-8 Session B — the parts of the portal around the ad screens: the router's guard for the ad pages (R.5.2: only while the waves read
 * says `X-Portal-Ads: review`), R.5.16 in the portal (switching the language never shows an English moment on the player's strings),
 * and the proof R.5.19 asks for the script-written strings (every `ads.*` key the code uses exists, with the same plural forms, in all
 * 24 languages).
 */
import { readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'

import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/api/portalApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/portalApi')>('@/api/portalApi')
  return {
    ...actual,
    portalApi: { me: vi.fn(), requestCode: vi.fn(), verifyCode: vi.fn(), signOut: vi.fn() },
    loadWaves: vi.fn(),
  }
})

import { UI_LOCALES } from '@catalyst/api-client'
import { PortalHttpError, loadWaves, portalApi } from '@/api/portalApi'
import { addLocaleLoader, i18n, setLocale } from '@/i18n'
import { router } from '@/router'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const KEY = 'abcdefghjkmnpqrs'
const person = {
  id: 'p',
  name: 'Ana',
  email: 'a@client.example.test',
  brandName: 'Acme',
  portalKey: KEY,
}

describe('PL-8 the ad pages behind the guard', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    resetWaves()
    session.person = null
    session.adReview = false
    await router.push('/')
  })

  it.each(['ads', 'ads/b1', 'ads/b1/c/c1', 'ads/b1/i/i1', 'ads/b1/sent'])(
    '/%s with ad review off is the neutral "not available" page',
    async (p) => {
      vi.mocked(portalApi.me).mockResolvedValue(person)
      vi.mocked(loadWaves).mockResolvedValue([])
      await router.push(`/b/${KEY}/${p}`)
      expect(router.currentRoute.value.name).toBe('unavailable')
    },
  )

  it('positive control: the waves read turns ad review on, and the ad page is reached', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(person)
    vi.mocked(loadWaves).mockImplementation(async () => {
      session.adReview = true
      return []
    })
    await router.push(`/b/${KEY}/ads/b1`)
    expect(router.currentRoute.value.name).toBe('ads-batch')
    session.adReview = false
  })

  it('no session: sign-in with the "ended" line; a session ended during the waves read: the same', async () => {
    vi.mocked(portalApi.me).mockResolvedValue(null)
    await router.push(`/b/${KEY}/ads`)
    expect(router.currentRoute.value.name).toBe('sign-in')
    expect(router.currentRoute.value.query['ended']).toBe('1')
    await router.push('/')
    vi.mocked(portalApi.me).mockResolvedValue(person)
    vi.mocked(loadWaves).mockRejectedValue(new PortalHttpError(401))
    await router.push(`/b/${KEY}/ads`)
    expect(router.currentRoute.value.name).toBe('sign-in')
  })

  it("another brand's address: the person's own home, never an ad page under another brand's link", async () => {
    vi.mocked(portalApi.me).mockResolvedValue({ ...person, portalKey: 'zzzzzzzzzzzzzzzz' })
    await router.push(`/b/${KEY}/ads/b1`)
    expect(router.currentRoute.value.name).toBe('home')
    expect(router.currentRoute.value.params['key']).toBe('zzzzzzzzzzzzzzzz')
  })
})

describe('PL-8 R.5.16 in the portal: no English moment when the language is switched', () => {
  it('the locale changes only after every registered loader has finished', async () => {
    // German's own strings are read once first, so the switch itself is quick: only the wait for the loader can hold it back.
    await setLocale('de')
    await setLocale('en')
    let release: () => void = () => undefined
    const seen: string[] = []
    const off = addLocaleLoader(
      (l) =>
        new Promise<void>((resolve) => {
          release = () => {
            seen.push(`loaded ${l} while ${String(i18n.global.locale.value)}`)
            resolve()
          }
        }),
    )
    const switching = setLocale('de')
    await new Promise((r) => setTimeout(r, 300))
    expect(i18n.global.locale.value).toBe('en')
    release()
    await switching
    expect(seen).toEqual(['loaded de while en'])
    expect(i18n.global.locale.value).toBe('de')
    off()
    await setLocale('en')
  })

  it('a loader that fails never blocks the switch', async () => {
    const off = addLocaleLoader(async () => {
      throw new Error('offline')
    })
    await setLocale('fr')
    expect(i18n.global.locale.value).toBe('fr')
    off()
    await setLocale('en')
  })
})

describe('PL-8 R.5.19: the script-written ad strings', () => {
  const SRC = path.resolve(__dirname, '../../src')
  const DIR = path.join(SRC, 'i18n/locales')
  const files = (d: string): string[] =>
    readdirSync(d).flatMap((f) => {
      const p = path.join(d, f)
      return statSync(p).isDirectory() ? files(p) : /\.(vue|ts)$/.test(f) ? [p] : []
    })
  const used = [
    ...new Set(
      files(SRC).flatMap((f) =>
        [...readFileSync(f, 'utf8').matchAll(/'(ads\.[\w.]+)'/g)].map((m) => m[1] ?? ''),
      ),
    ),
  ].sort()
  const flat = (n: unknown, p = ''): Record<string, string> =>
    Object.entries(n as Record<string, unknown>).reduce<Record<string, string>>((a, [k, v]) => {
      if (typeof v === 'string') a[`${p}${k}`] = v
      else Object.assign(a, flat(v, `${p}${k}.`))
      return a
    }, {})
  const load = (l: string) => flat(JSON.parse(readFileSync(path.join(DIR, `${l}.json`), 'utf8')))
  const en = load('en')

  it('the code uses more than a hundred ad strings, and every one exists in English', () => {
    expect(used.length).toBeGreaterThan(100)
    expect(used.filter((k) => en[k] === undefined)).toEqual([])
  })

  it('no ad string in English is left unused', () => {
    const own = Object.keys(en).filter((k) => k.startsWith('ads.'))
    expect(own.filter((k) => !used.includes(k))).toEqual([])
  })

  it.each(UI_LOCALES)(
    '%s: every ad string with the same number of plural forms as English',
    (l) => {
      const t = load(l)
      const bad = used.filter(
        (k) => t[k] === undefined || t[k].split(' | ').length !== (en[k] ?? '').split(' | ').length,
      )
      expect(bad).toEqual([])
    },
  )
})
