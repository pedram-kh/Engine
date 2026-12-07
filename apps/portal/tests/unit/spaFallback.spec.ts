import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { describe, expect, it } from 'vitest'

/**
 * The single-page-app fallback ships from the build. Vite copies `public/` into the published
 * folder unchanged, so the file read here is the file Netlify receives. This spec reads the source
 * of that copy; the real `vite build` that shows `_redirects` in `dist/` is a check run by hand.
 */
const APP_ROOT = resolve(__dirname, '../..')

const rules = readFileSync(resolve(APP_ROOT, 'public/_redirects'), 'utf8')
  .split('\n')
  .filter((line) => line.trim() !== '' && !line.trim().startsWith('#'))
  .map((line) => line.trim().split(/\s+/))

describe('the Netlify redirects file (public/_redirects)', () => {
  it('has exactly one rule: every path falls back to /index.html with a 200 rewrite', () => {
    expect(rules).toEqual([['/*', '/index.html', '200']])
  })

  it('leaves the generated _headers file to tooling/portalHeaders.ts (no second writer)', () => {
    const plugin = readFileSync(resolve(APP_ROOT, 'tooling/portalHeaders.ts'), 'utf8')

    expect(plugin).toContain("path.join(dir, '_headers')")
    expect(plugin).not.toContain('_redirects')
  })
})
