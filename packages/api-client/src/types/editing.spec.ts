/**
 * PL-7.3 — the drawing's shapes, colours and limits and the comment limits repeat what the backend enforces (`EditingDrawing.php`,
 * `EditingComments.php`). If either side changes, this fails until the other follows.
 */
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

import {
  EDITING_COMMENT_LIMITS,
  EDITING_DRAWING_COLORS,
  EDITING_DRAWING_LIMITS,
  EDITING_DRAWING_TYPES,
} from './editing'

const API = resolve(
  dirname(fileURLToPath(import.meta.url)),
  '../../../../apps/api/app/Modules/Editing/Services',
)

const php = (file: string): string => readFileSync(resolve(API, file), 'utf-8')
const num = (src: string, name: string): number => {
  const m = new RegExp(`const int ${name} = ([\\d_]+);`).exec(src)
  expect(m, name).not.toBeNull()
  return Number((m?.[1] ?? '').replaceAll('_', ''))
}
const words = (src: string, name: string): string[] => {
  const m = new RegExp(`const array ${name} = \\[([^\\]]+)\\]`).exec(src)
  expect(m, name).not.toBeNull()
  return [...(m?.[1] ?? '').matchAll(/'([a-z]+)'/g)].map((w) => w[1] ?? '')
}

describe('editing review types parity with the backend', () => {
  it('EDITING_DRAWING_TYPES and EDITING_DRAWING_COLORS equal EditingDrawing::TYPES and ::COLORS, in order', () => {
    const src = php('EditingDrawing.php')
    expect([...EDITING_DRAWING_TYPES]).toEqual(words(src, 'TYPES'))
    expect([...EDITING_DRAWING_COLORS]).toEqual(words(src, 'COLORS'))
  })

  it('EDITING_DRAWING_LIMITS equals the limits of EditingDrawing', () => {
    const src = php('EditingDrawing.php')
    expect({ ...EDITING_DRAWING_LIMITS }).toEqual({
      shapes: num(src, 'MAX_SHAPES'),
      penPoints: num(src, 'MAX_PEN_POINTS'),
      bytes: num(src, 'MAX_BYTES'),
      minWidth: num(src, 'MIN_WIDTH'),
      maxWidth: num(src, 'MAX_WIDTH'),
    })
  })

  it('EDITING_COMMENT_LIMITS equals the limits of EditingComments', () => {
    const src = php('EditingComments.php')
    expect({ ...EDITING_COMMENT_LIMITS }).toEqual({
      length: num(src, 'MAX_LENGTH'),
      perVersion: num(src, 'MAX_PER_VERSION'),
      endSlackMs: num(src, 'END_SLACK_MS'),
    })
  })
})
