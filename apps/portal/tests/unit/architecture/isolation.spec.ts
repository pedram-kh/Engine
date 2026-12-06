/** PL-4.1 Part 2 — the portal is its own app: apps/main and apps/admin never import it, it never imports them, Capacitor never sees it, and it loads nothing third-party. */
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { portalHeaders, STORAGE_ORIGIN_VARIABLE } from '../../../tooling/portalHeaders'

const ROOT = path.resolve(__dirname, '../../../../..')
const PORTAL = path.join(ROOT, 'apps/portal')

function walk(dir: string, out: string[] = []): string[] {
  for (const name of readdirSync(dir)) {
    if (['node_modules', 'dist', 'coverage', 'playwright-report', 'test-results'].includes(name))
      continue
    const p = path.join(dir, name)
    if (statSync(p).isDirectory()) walk(p, out)
    else out.push(p)
  }
  return out
}
const read = (p: string): string => readFileSync(p, 'utf8')
const sources = (dir: string) => walk(dir).filter((f) => /\.(ts|vue|mjs|js|json)$/.test(f))

describe('isolation', () => {
  it('apps/main and apps/admin never mention the portal app (source, package.json, config)', () => {
    for (const app of ['main', 'admin']) {
      const hits = [
        ...sources(path.join(ROOT, `apps/${app}/src`)),
        path.join(ROOT, `apps/${app}/package.json`),
        path.join(ROOT, `apps/${app}/vite.config.ts`),
      ]
        .filter((f) => existsSync(f))
        .filter((f) => /@catalyst\/portal|apps\/portal/.test(read(f)))
      expect(hits).toEqual([])
    }
  })

  it('the portal imports nothing from apps/main or apps/admin; the only workspace packages it uses are the shared ones', () => {
    const used = new Set(
      sources(path.join(PORTAL, 'src')).flatMap((f) =>
        [...read(f).matchAll(/(?:from|import)\s+'(@catalyst\/[^'/]+)/g)].map((m) => m[1] ?? ''),
      ),
    )
    expect([...used].sort()).toEqual([
      '@catalyst/api-client',
      '@catalyst/client-view',
      '@catalyst/design-tokens',
      '@catalyst/ui',
    ])
    for (const f of sources(path.join(PORTAL, 'src')))
      expect(read(f)).not.toMatch(/@catalyst\/(main|admin)|apps\/(main|admin)/)
  })

  it('Capacitor: the portal has no Capacitor dependency or config, and the mobile app config does not list it', () => {
    const pkg = read(path.join(PORTAL, 'package.json'))
    expect(pkg).not.toMatch(/capacitor/i)
    expect(existsSync(path.join(PORTAL, 'capacitor.config.ts'))).toBe(false)
    expect(sources(path.join(PORTAL, 'src')).filter((f) => /capacitor/i.test(read(f)))).toEqual([])
    expect(read(path.join(ROOT, 'apps/main/capacitor.config.ts'))).not.toMatch(/portal/i)
  })

  it('no third-party address in the portal source, index.html or headers (only its own origin)', () => {
    const files = [...sources(path.join(PORTAL, 'src')), path.join(PORTAL, 'index.html')]
    const offenders = files.flatMap((f) =>
      [...read(f).matchAll(/https?:\/\/[^\s'"`)]+/g)].map(
        (m) => `${path.relative(ROOT, f)}: ${m[0]}`,
      ),
    )
    // The headers file is generated (PL-6X.1 Part 0.5): with no storage origin set it names no address at all.
    const generated = [...portalHeaders('').matchAll(/https?:\/\/[^\s'"`)]+/g)].map((m) => m[0])
    expect(offenders).toEqual([])
    expect(generated).toEqual([])
  })

  it('the headers file sets a CSP with only self, no framing, referrer only to its own site, no sniffing', () => {
    const h = portalHeaders('')
    expect(h).toMatch(/Content-Security-Policy: default-src 'self'; script-src 'self';/)
    expect(h).toContain("connect-src 'self'")
    // PL-4.2: the pictures are read through the portal's own routes and shown from a `blob:` URL of this page (no address of anyone else).
    expect(h).toMatch(/img-src 'self' data: blob:;/)
    expect(h).toContain("frame-ancestors 'none'")
    // Not `no-referrer`: the API's session check (Sanctum) tells the portal's own requests apart by Referer / Origin, and a GET
    // with neither is treated as a non-browser call and gets no session cookie (found in the real browser pass). `same-origin` still
    // sends nothing to any other site.
    expect(h).toContain('Referrer-Policy: same-origin')
    expect(h).toContain('X-Content-Type-Options: nosniff')
    expect(h).not.toMatch(/script-src[^;]*(unsafe-inline|unsafe-eval|https?:)/)
  })

  // PL-6X.1 Part 0.5: the one thing that differs per environment is the object-store origin the upload parts are sent to.
  describe(`the storage origin (${STORAGE_ORIGIN_VARIABLE})`, () => {
    const connect = (h: string): string => /connect-src ([^;]*);/.exec(h)?.[1] ?? ''

    it("empty or unset: connect-src is 'self' only, as before PL-6X.1", () => {
      expect(connect(portalHeaders(undefined))).toBe("'self'")
      expect(connect(portalHeaders(''))).toBe("'self'")
      expect(connect(portalHeaders('   '))).toBe("'self'")
    })

    it("an origin: connect-src is 'self' plus that one origin, and nothing else in the policy changes", () => {
      const withOrigin = portalHeaders('https://bucket.example.test/')
      expect(connect(withOrigin)).toBe("'self' https://bucket.example.test")
      const strip = (h: string): string =>
        h.replace(/connect-src [^;]*;/, '').replace(/^#.*$/gm, '')
      expect(strip(withOrigin)).toBe(strip(portalHeaders('')))
      // the script, style and frame sources stay 'self' / none
      expect(withOrigin).toMatch(/script-src 'self';/)
      expect(withOrigin).toContain("frame-ancestors 'none'")
    })

    it('a local walk may use plain http on localhost; nothing else may', () => {
      expect(connect(portalHeaders('http://127.0.0.1:9100'))).toBe("'self' http://127.0.0.1:9100")
      expect(connect(portalHeaders('http://localhost:9100'))).toBe("'self' http://localhost:9100")
    })

    it.each([
      'http://bucket.example.test',
      'https://bucket.example.test/some/path',
      'https://*.example.test',
      'https://user:pw@bucket.example.test',
      'bucket.example.test',
      '*',
    ])('refuses %s rather than loosening the policy', (bad) => {
      expect(() => portalHeaders(bad)).toThrow(STORAGE_ORIGIN_VARIABLE)
    })
  })

  it('no v-html, no eval, no inline script in the portal', () => {
    for (const f of sources(path.join(PORTAL, 'src')))
      expect(read(f)).not.toMatch(/v-html|\beval\(|new Function\(/)
    expect(read(path.join(PORTAL, 'index.html')).match(/<script/g)).toHaveLength(1)
  })
})
