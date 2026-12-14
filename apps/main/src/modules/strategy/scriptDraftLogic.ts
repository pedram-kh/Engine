/**
 * PL-9.2 — the fields of an AI draft of a script or a translation, read by their names (`AiKind.php` and `ScriptDrafts.php` are the source):
 * `hook_<number>_audio|overlay|visual|shot`, `line_<number>_…` for lines that are all new, `line_<ULID>_…` for an empty line that is there;
 * a translation names the hook or line by its ULID. Pure: no DOM, no store.
 */
import {
  SCRIPT_TEXT_LIMITS,
  SHOT_TYPES,
  type AiDraftContent,
  type AiDraftPage,
  type ScriptHook,
  type ScriptLine,
  type ShotType,
  type WaveScript,
} from '@catalyst/api-client'

import { EN, hookLetter } from './scriptsLogic'

export type BlockField = `hook_${string}` | `line_${string}`

/** One text of a draft: its field, what it is, and how long it may be. */
export interface DraftText {
  field: BlockField
  what: 'audio' | 'overlay' | 'visual' | 'line' | 'lineVisual'
  max: number
  text: string
}
/** A hook or a line of a script's draft, in the order of the script. */
export interface DraftBlock {
  key: string
  kind: 'hook' | 'line'
  /** The hook's letter, or the line's number (the hook is line 1, as in the editor). */
  letter: string
  number: number
  texts: DraftText[]
  shotField: BlockField
  shot: ShotType | null
  /** Lines only. */
  ctaField: BlockField | null
  cta: boolean
}

const NAME = /^(hook|line)_([0-9A-Za-z]+)_(audio|overlay|visual|shot|text|cta)$/

function parse(field: string): { kind: 'hook' | 'line'; which: string; part: string } | null {
  const m = NAME.exec(field)
  return m === null ? null : { kind: m[1] as 'hook' | 'line', which: m[2] ?? '', part: m[3] ?? '' }
}
const isUlid = (which: string): boolean => which.length === 26

export function textOf(content: AiDraftContent | null, field: BlockField): string {
  const v = content?.[field]
  return typeof v === 'string' ? v : ''
}

/** The hooks, then the lines, of a script's draft. `lines`: the real lines, to number an empty line that is there. */
export function scriptBlocks(
  content: AiDraftContent | null,
  lines: readonly ScriptLine[] = [],
): DraftBlock[] {
  const out = new Map<string, DraftBlock>()
  for (const field of Object.keys(content ?? {})) {
    const p = parse(field)
    if (p === null) continue
    const key = `${p.kind}_${p.which}` as const
    if (out.has(key)) continue
    const at = Number(p.which)
    const hook = p.kind === 'hook'
    const text = (part: string, what: DraftText['what'], max: number): DraftText => ({
      field: `${key}_${part}`,
      what,
      max,
      text: textOf(content, `${key}_${part}`),
    })
    const shot = content?.[`${key}_shot`]
    out.set(key, {
      key,
      kind: p.kind,
      letter: hook ? hookLetter(at - 1) : '',
      number: hook
        ? at
        : isUlid(p.which)
          ? (lines.find((l) => l.id === p.which)?.number ?? 0)
          : at + 1,
      texts: hook
        ? [
            text('audio', 'audio', SCRIPT_TEXT_LIMITS.audio),
            text('visual', 'visual', SCRIPT_TEXT_LIMITS.visual),
            text('overlay', 'overlay', SCRIPT_TEXT_LIMITS.overlay),
          ]
        : [
            text('text', 'line', SCRIPT_TEXT_LIMITS.line),
            text('visual', 'lineVisual', SCRIPT_TEXT_LIMITS.lineVisual),
          ],
      shotField: `${key}_shot`,
      shot: SHOT_TYPES.find((s) => s === shot) ?? null,
      ctaField: hook ? null : `${key}_cta`,
      cta: content?.[`${key}_cta`] === true,
    })
  }
  return [...out.values()]
}

/** A block fills something only when it has words: a hook its audio or overlay, a line its text. A picture alone adds nothing. */
export function hasWords(block: DraftBlock): boolean {
  return block.texts.some(
    (t) => (t.what === 'audio' || t.what === 'overlay' || t.what === 'line') && t.text !== '',
  )
}

/** One text of a translation beside its English. */
export interface DraftPair {
  field: BlockField
  what: 'audio' | 'overlay' | 'line'
  max: number
  letter: string
  number: number
  english: string
  text: string
}

/** The fields of a translation's draft, in the draft's order. A hook or line that is gone keeps its text and has no English. */
export function translationPairs(
  content: AiDraftContent | null,
  script: Pick<WaveScript, 'hooks' | 'lines'>,
): DraftPair[] {
  const out: DraftPair[] = []
  for (const field of Object.keys(content ?? {}) as BlockField[]) {
    const p = parse(field)
    if (p === null) continue
    if (p.kind === 'hook' && (p.part === 'audio' || p.part === 'overlay')) {
      const hook: ScriptHook | undefined = script.hooks.find((h) => h.id === p.which)
      out.push({
        field,
        what: p.part,
        max: SCRIPT_TEXT_LIMITS[p.part],
        letter: hook?.letter ?? '',
        number: 0,
        english: hook?.texts[p.part][EN] ?? '',
        text: textOf(content, field),
      })
    }
    if (p.kind === 'line' && p.part === 'text') {
      const line = script.lines.find((l) => l.id === p.which)
      out.push({
        field,
        what: 'line',
        max: SCRIPT_TEXT_LIMITS.line,
        letter: '',
        number: line?.number ?? 0,
        english: line?.texts[EN] ?? '',
        text: textOf(content, field),
      })
    }
  }
  return out
}

/** How many empty places of a script a draft can be asked for: its empty hooks, and its empty lines (a script without a line counts one). */
export function openParts(open: AiDraftPage['open'], lines: number): number {
  return (
    (open?.hooks?.length ?? 0) +
    (open?.lines === true ? Math.max(lines, 1) : (open?.gaps?.length ?? 0))
  )
}

/** The languages of a hook's field (or of a line) whose text came from an AI draft and stands as it was accepted. */
export function untouchedAi(
  marks: readonly string[] | undefined,
  prefix: '' | 'audio:' | 'overlay:',
  saved: Record<string, string>,
  shown: Record<string, string>,
): string[] {
  return (marks ?? [])
    .filter((m) => m.startsWith(prefix))
    .map((m) => m.slice(prefix.length))
    .filter((code) => (saved[code] ?? '') === (shown[code] ?? ''))
}

/** Characters as the server counts them: a smiley is one. */
export function charCount(text: string): number {
  return Array.from(text.trim()).length
}
