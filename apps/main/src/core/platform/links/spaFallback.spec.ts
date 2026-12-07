import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { describe, expect, it } from 'vitest'

/**
 * The single-page-app fallback ships from the build. Vite copies `public/` into the published
 * folder unchanged, so the file read here is the file Netlify receives. This spec reads the source
 * of that copy; the real `vite build` that shows `_redirects` in `dist/` is a check run by hand.
 */
const APP_ROOT = resolve(__dirname, '../../../..')

const rules = readFileSync(resolve(APP_ROOT, 'public/_redirects'), 'utf8')
  .split('\n')
  .filter((line) => line.trim() !== '' && !line.trim().startsWith('#'))
  .map((line) => line.trim().split(/\s+/))

describe('the Netlify redirects file (public/_redirects)', () => {
  it('has exactly one rule: every path falls back to /index.html with a 200 rewrite', () => {
    expect(rules).toEqual([['/*', '/index.html', '200']])
  })

  it('does not force the rewrite: the status has no "!", so a real file always wins', () => {
    expect(rules[0]![2]).toBe('200')
  })

  it('leaves the iOS association file a real file that a 200 rewrite cannot shadow', () => {
    expect(existsSync(resolve(APP_ROOT, 'public/.well-known/apple-app-site-association'))).toBe(
      true,
    )
  })

  it('leaves assetlinks.json unpublished: the fallback answers it with the app page (R3)', () => {
    expect(existsSync(resolve(APP_ROOT, 'public/.well-known/assetlinks.json'))).toBe(false)
  })
})
