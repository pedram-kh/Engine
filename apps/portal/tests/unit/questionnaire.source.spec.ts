import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, resolve } from 'node:path'

import { describe, expect, it } from 'vitest'

/** The questionnaire's sources: no v-html anywhere, no template ref inside a v-for, and no answer text or signed address in a console call. */
function files(dir: string): string[] {
  return readdirSync(dir).flatMap((n) => {
    const p = join(dir, n)
    return statSync(p).isDirectory() ? files(p) : [p]
  })
}
const root = resolve(__dirname, '../../src')
const mine = [
  ...files(join(root, 'questionnaire')),
  join(root, 'pages/QuestionnairePage.vue'),
  join(root, 'api/questionnaireApi.ts'),
]
const src = (p: string): string => readFileSync(p, 'utf8')

describe('questionnaire sources', () => {
  it('never uses v-html or innerHTML', () => {
    for (const p of mine) expect(src(p), p).not.toMatch(/v-html|innerHTML/)
  })
  it('puts no template ref inside a v-for', () => {
    for (const p of mine.filter((f) => f.endsWith('.vue'))) {
      const t = /<template>([\s\S]*)<\/template>/.exec(src(p))?.[1] ?? ''
      for (const m of t.matchAll(/<[^>]*\bv-for=[^>]*>/g)) expect(m[0], p).not.toMatch(/\bref=/)
    }
  })
  it('does not log', () => {
    for (const p of mine) expect(src(p), p).not.toMatch(/console\.(log|info|debug|warn|error)/)
  })
  it('does not store an answer or an address on the device (only the open upload id, name and size)', () => {
    for (const p of mine) {
      const s = src(p)
      const uses = [...s.matchAll(/(localStorage|sessionStorage)\.(setItem)\(/g)]
      if (p.endsWith('upload.ts')) expect(uses.length).toBe(1)
      else expect(uses, p).toHaveLength(0)
    }
  })
})
