/** The package is plain text only and stands on its own: no v-html, no template ref inside a v-for, no agency component, store or presenter. */
import { readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { safeHref } from '../../src'

const SRC = path.resolve(__dirname, '../../src')
function walk(dir: string, out: string[] = []): string[] {
  for (const n of readdirSync(dir)) {
    const p = path.join(dir, n)
    if (statSync(p).isDirectory()) walk(p, out)
    else out.push(p)
  }
  return out
}
const files = walk(SRC).filter((f) => /\.(ts|vue)$/.test(f))

describe('the client-view package', () => {
  it('has no v-html and no innerHTML', () => {
    for (const f of files)
      expect(readFileSync(f, 'utf8'), f).not.toMatch(/v-html|innerHTML|insertAdjacentHTML/)
  })

  // PL-8 Session A (RQ10): the review player (src/player) reads the shared editing types and limits from @catalyst/api-client, the
  // package every app already shares; still nothing from an app.
  it('imports only vue, vue-i18n, @catalyst/api-client and its own files', () => {
    const bad: string[] = []
    for (const f of files)
      for (const m of readFileSync(f, 'utf8').matchAll(/from\s+'([^']+)'/g)) {
        const from = m[1] ?? ''
        if (
          !(
            from.startsWith('.') ||
            from === 'vue' ||
            from === 'vue-i18n' ||
            from === '@catalyst/api-client'
          )
        )
          bad.push(`${path.relative(SRC, f)}: ${from}`)
      }
    expect(bad).toEqual([])
  })

  it('no template ref inside a v-for (a ref in a loop is an array that reorders)', () => {
    for (const f of files.filter((x) => x.endsWith('.vue'))) {
      const tpl = /<template>([\s\S]*)<\/template>\s*$/.exec(readFileSync(f, 'utf8'))?.[1] ?? ''
      // Every element that carries v-for and, in its own tag or children, a `ref=`.
      for (const m of tpl.matchAll(/<(\w[\w-]*)\b[^>]*\bv-for=[^>]*>([\s\S]*?)<\/\1>/g))
        expect(m[0], f).not.toMatch(/\sref="/)
    }
  })

  it('names no agency module, store or presenter', () => {
    for (const f of files)
      expect(readFileSync(f, 'utf8'), f).not.toMatch(
        /@\/modules|useAuthStore|useAgencyStore|StrategyPresenter|apps\/main/,
      )
  })
})

describe('safeHref', () => {
  it('lets only http and https through', () => {
    expect(safeHref('https://a.test/x')).toBe('https://a.test/x')
    expect(safeHref('http://a.test')).toBe('http://a.test/')
    for (const bad of [
      'javascript:alert(1)',
      'data:text/html,x',
      'ftp://a',
      '//a.test',
      'not a url',
      '',
    ])
      expect(safeHref(bad)).toBeNull()
  })

  it('C3: the concept cards stack in two independent columns (no hole under a short card), one column when narrow', () => {
    const css = readFileSync(path.join(SRC, 'styles.css'), 'utf8')
    const col = /\.cv-concepts__col\s*\{([^}]*)\}/.exec(css)?.[1] ?? ''
    expect(col).toMatch(/display:\s*flex/)
    expect(col).toMatch(/flex-direction:\s*column/)
    expect(css).toMatch(
      /\.cv-concepts:has\(> \.cv-concepts__col:nth-child\(2\)\)\s*\{[^}]*repeat\(2,/,
    )
    const card = /\.cv-concept\s*\{([^}]*)\}/.exec(css)?.[1] ?? ''
    expect(card).not.toMatch(/flex:|flex-grow|max-width/)
  })

  it('fix 6: no component reads a file name (the server never sends one)', () => {
    for (const f of files) expect(readFileSync(f, 'utf8'), f).not.toMatch(/filename|original_name/)
  })
})
