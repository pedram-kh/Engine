/**
 * Staging walk B13 — a script text is put in quote marks by `quoted()` (`@catalyst/api-client`), never by marks typed in a template: writers
 * type their own, and the page then showed two pairs. Checks every page of the agency app, the client's portal and the shared client views.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../../../../..')
const DIRS = ['apps/main/src', 'apps/portal/src', 'packages/client-view/src']

function vueFiles(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const p = path.join(dir, name)
    if (statSync(p).isDirectory()) return vueFiles(p)
    return name.endsWith('.vue') ? [p] : []
  })
}
/** A quote mark typed straight against a value: `“{{ x }}`, `{{ x }}”` or the same in a template string. */
const TYPED = /[“„"]\{\{|\}\}[”“]|`[“„]\$\{|\}[”“]`/

describe('quote marks around script texts', () => {
  const files = DIRS.flatMap((d) => vueFiles(path.join(ROOT, d)))

  it('no page types them in its template', () => {
    expect(files.length).toBeGreaterThan(200)
    const hits = files.filter((f) => TYPED.test(readFileSync(f, 'utf8')))
    expect(hits.map((f) => path.relative(ROOT, f))).toEqual([])
  })
  it('the check sees one when there is one', () => {
    expect(TYPED.test('<p>“{{ hook }}”</p>')).toBe(true)
    expect(TYPED.test('`“${summary}”`')).toBe(true)
    expect(TYPED.test('<p>{{ quoted(hook) }}</p>')).toBe(false)
  })
})
