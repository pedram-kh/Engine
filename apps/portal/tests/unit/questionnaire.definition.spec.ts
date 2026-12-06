import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { describe, expect, it } from 'vitest'

import { LAYOUT, QUESTIONS, SECTIONS } from '@/questionnaire/definition'

/**
 * The portal's copy of the questionnaire definition must be the API's. This reads the PHP file and compares keys, order, sections, kinds,
 * who is required, the option keys, the details, the field names and the file limits. It fails the day one side changes without the other.
 */
const php = readFileSync(
  resolve(__dirname, '../../../api/app/Modules/Portal/Questionnaire/QuestionnaireDefinition.php'),
  'utf8',
)
const CONSTS: Record<string, number> = {
  'self::TEXT_SHORT': 500,
  'self::TEXT_LONG': 2000,
  'self::LINK_MAX': 500,
}
interface P {
  key: string
  section: string
  kind: string
  required: boolean
  options: string[]
  details: string[]
  fields: string[]
  max: number | null
  files: boolean
  other: boolean
}
const list = (s: string | undefined): string[] =>
  s === undefined ? [] : [...s.matchAll(/'([^']+)'/g)].map((m) => m[1] as string)

const parsed: P[] = [...php.matchAll(/new Question\(([^\n]+)\),?\n/g)].map((m) => {
  const a = m[1] as string
  const head = /^'([^']+)', '([^']+)', '([^']+)'/.exec(a)!
  const max = /max: ([^,)]+)/.exec(a)?.[1]
  return {
    key: head[1] as string,
    section: head[2] as string,
    kind: head[3] as string,
    required: !/required: false/.test(a),
    options: list(/options: \[([^\]]*)\]/.exec(a)?.[1]),
    details: list(/details: \[([^\]]*)\]/.exec(a)?.[1]),
    fields: [...(/fields: \[([^\]]*)\]/.exec(a)?.[1] ?? '').matchAll(/'([^']+)' =>/g)].map(
      (x) => x[1] as string,
    ),
    max:
      max === undefined
        ? null
        : /^\d+$/.test(max.trim())
          ? Number(max)
          : (CONSTS[max.trim()] ?? null),
    files: /maxFiles:/.test(a),
    other: /allowOther: true/.test(a),
  }
})

describe('questionnaire definition parity with QuestionnaireDefinition.php', () => {
  it('has the same 35 questions, in the same order, in the same sections', () => {
    expect(parsed).toHaveLength(35)
    expect(QUESTIONS.map((q) => [q.key, q.section, q.kind])).toEqual(
      parsed.map((p) => [p.key, p.section, p.kind]),
    )
  })
  it('agrees on who is required, the options, the details, the fields, the files and the limits', () => {
    for (const [i, p] of parsed.entries()) {
      const q = QUESTIONS[i]!
      expect({ k: q.key, r: q.required }).toEqual({ k: p.key, r: p.required })
      expect({ k: q.key, o: [...(q.options ?? [])] }).toEqual({ k: p.key, o: p.options })
      expect({ k: q.key, d: [...(q.details ?? [])] }).toEqual({ k: p.key, d: p.details })
      expect({ k: q.key, f: Object.keys(q.fields ?? {}) }).toEqual({ k: p.key, f: p.fields })
      expect({ k: q.key, f: q.maxFiles !== undefined }).toEqual({ k: p.key, f: p.files })
      expect({ k: q.key, a: q.allowOther === true }).toEqual({ k: p.key, a: p.other })
      if (p.max !== null && p.kind !== 'file')
        expect({ k: q.key, m: q.max }).toEqual({ k: p.key, m: p.max })
    }
  })
  it('lists the eight sections in the API order', () => {
    const m = /public const array SECTIONS = \[([^\]]*)\]/.exec(php)!
    expect([...SECTIONS]).toEqual(list(m[1]))
  })
  it('places every question in its own section exactly once in the layout', () => {
    for (const s of SECTIONS) {
      const placed = LAYOUT[s].flatMap((item) => ('row' in item ? [...item.row] : []))
      const own = QUESTIONS.filter((q) => q.section === s).map((q) => q.key)
      expect([...placed].sort()).toEqual([...own].sort())
    }
  })
})
