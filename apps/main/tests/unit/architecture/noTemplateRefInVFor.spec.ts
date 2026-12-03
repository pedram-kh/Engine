/**
 * PL close-out (R4): no template ref inside a v-for, in the strategy, waves and brands modules of apps/main and in all of apps/portal.
 * A ref in a loop is an array that reorders, so a focus call on it finds nothing (PL-3.1 W4). The client-view package has the same rule
 * in its own static spec; this is the one for the rest of the product. The check reads each .vue template, finds every element that
 * carries `v-for` (a `<template v-for>` too), takes it up to its own closing tag by counting nesting, and refuses a `ref=` or `:ref=`
 * on that element or on anything inside it. The finder is proven on small strings below, so a change to it cannot quietly pass.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

const MAIN = path.resolve(__dirname, '../../../src/modules')
const PORTAL = path.resolve(__dirname, '../../../../portal/src')
const ROOTS = [
  path.join(MAIN, 'strategy'),
  path.join(MAIN, 'waves'),
  path.join(MAIN, 'brands'),
  PORTAL,
]

function walk(dir: string, out: string[] = []): string[] {
  for (const n of readdirSync(dir)) {
    const p = path.join(dir, n)
    if (statSync(p).isDirectory()) walk(p, out)
    else if (p.endsWith('.vue')) out.push(p)
  }
  return out
}

/** The text between `<template>` at the top of the file and its last `</template>`. */
function templateOf(source: string): string {
  const start = source.indexOf('<template')
  const end = source.lastIndexOf('</template>')
  if (start === -1 || end === -1) return ''
  return source.slice(source.indexOf('>', start) + 1, end)
}

const OPEN = /<([A-Za-z][\w.-]*)((?:"[^"]*"|'[^']*'|[^'">])*)>/g
const REF = /(?:^|\s):?ref\s*=/

/** Every element with v-for whose own tag or content carries a ref: returns the offending tag names with their text. */
export function refsInsideVFor(template: string): string[] {
  const found: string[] = []
  for (const m of template.matchAll(OPEN)) {
    const [whole, tag = '', attrs = ''] = m
    if (!/(?:^|\s)v-for\s*=/.test(attrs)) continue
    let end = (m.index ?? 0) + whole.length
    if (!attrs.trimEnd().endsWith('/')) {
      let depth = 1
      const re = new RegExp(`<(/?)${tag.replace(/[.]/g, '\\.')}((?:"[^"]*"|'[^']*'|[^'">])*)>`, 'g')
      re.lastIndex = end
      for (let n = re.exec(template); n !== null; n = re.exec(template)) {
        if (n[1] === '/') depth -= 1
        else if (!(n[2] ?? '').trimEnd().endsWith('/')) depth += 1
        if (depth === 0) {
          end = n.index + n[0].length
          break
        }
      }
      if (depth !== 0) end = template.length
    }
    const body = template.slice(m.index ?? 0, end)
    if (REF.test(attrs) || [...body.matchAll(OPEN)].some((o) => REF.test(o[2] ?? ''))) {
      found.push(`<${tag}> ${body.replace(/\s+/g, ' ').slice(0, 120)}`)
    }
  }
  return found
}

describe('the finder (so the guard cannot go quiet)', () => {
  it('finds a ref on the looped element, in its children, as :ref, and on a template v-for', () => {
    expect(refsInsideVFor('<li v-for="x in xs" ref="a">t</li>')).toHaveLength(1)
    expect(
      refsInsideVFor('<ul><li v-for="x in xs"><b>1</b><input ref="a" /></li></ul>'),
    ).toHaveLength(1)
    expect(refsInsideVFor('<li v-for="x in xs" :ref="setRef">t</li>')).toHaveLength(1)
    expect(refsInsideVFor('<template v-for="x in xs"><span ref="a" /></template>')).toHaveLength(1)
  })

  it('finds a ref after a nested element of the same tag name closed', () => {
    const tpl = '<div v-for="x in xs"><div>inner</div><div ref="late">x</div></div>'
    expect(refsInsideVFor(tpl)).toHaveLength(1)
  })

  it('does not fire on a ref outside the loop, or on a loop with no ref', () => {
    expect(refsInsideVFor('<div ref="a"><li v-for="x in xs">t</li></div>')).toEqual([])
    expect(
      refsInsideVFor('<ul><li v-for="x in xs"><b>1</b></li></ul><input ref="after" />'),
    ).toEqual([])
    expect(refsInsideVFor('<li v-for="x in xs" :key="x" data-reference="r">t</li>')).toEqual([])
  })
})

describe('no template ref inside a v-for', () => {
  const files = ROOTS.flatMap((r) => walk(r))

  it('reads the modules it is meant to (so an empty glob cannot pass)', () => {
    expect(files.length).toBeGreaterThan(40)
    for (const root of ROOTS) expect(files.some((f) => f.startsWith(root))).toBe(true)
  })

  it('has none in strategy, waves, brands and the portal', () => {
    const bad: string[] = []
    for (const f of files)
      for (const hit of refsInsideVFor(templateOf(readFileSync(f, 'utf8'))))
        bad.push(`${path.relative(path.resolve(__dirname, '../../../../..'), f)}: ${hit}`)
    expect(bad).toEqual([])
  })
})
