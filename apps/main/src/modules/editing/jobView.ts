/**
 * PL-7.1 — pure helpers for the editor's screens: the state pill, the due date, the script with its approved clips, and the
 * one-file-after-another download (ruling Q9). Kept free of Vue so they are unit-tested on their own (`jobView.spec.ts`).
 */

import type {
  EditingFootageBlock,
  EditingFootageFile,
  EditingJob,
  EditingJobRow,
  EditingJobState,
  EditingScriptContent,
  EditingSpec,
} from '@catalyst/api-client'

export type JobTone = 'success' | 'info' | 'warning' | 'danger' | 'neutral' | 'ai'

/** Frame 01's stage pills: ready = blue, editing = violet, changes = red, in review / approved = green, on hold = grey. */
export const JOB_STATE_TONES: Readonly<Record<EditingJobState, JobTone>> = {
  ready: 'info',
  editing: 'ai',
  in_review: 'success',
  changes_requested: 'danger',
  approved: 'success',
  on_hold: 'neutral',
}

export const JOB_STATES: readonly EditingJobState[] = [
  'ready',
  'editing',
  'in_review',
  'changes_requested',
  'approved',
  'on_hold',
]

/** PL-7.3: a job the agency can open in the review player (it was sent for review at least once). */
export function reviewable(state: EditingJobState): boolean {
  return state === 'in_review' || state === 'changes_requested' || state === 'approved'
}

/** Staging walk part 4: the agency may let this job go. A held job that waits for a new clip, or whose script left, stays. */
export function releasable(job: Pick<EditingJobRow, 'held' | 'state' | 'script_removed'>): boolean {
  return job.held && job.state !== 'on_hold' && !job.script_removed
}

/**
 * Nothing filled in for the editors: no length, no texts, and the format every wave starts with. The due days have a default too, so
 * a number there says nothing.
 */
export function specIsEmpty(s: EditingSpec): boolean {
  const texts = [s.subtitles, s.placement, s.end_card]
  return (
    s.min_seconds === null &&
    s.max_seconds === null &&
    texts.every((x) => (x ?? '').trim() === '') &&
    s.aspect_ratios.every((r) => r === '9:16')
  )
}

/** The state word's key. A job whose script left the brief reads "Script removed" whatever its state. */
export function jobStateKey(job: Pick<EditingJobRow, 'state' | 'script_removed'>): string {
  return job.script_removed ? 'app.editing.state.script_removed' : `app.editing.state.${job.state}`
}

export function jobStateTone(job: Pick<EditingJobRow, 'state' | 'script_removed'>): JobTone {
  return job.script_removed ? 'neutral' : JOB_STATE_TONES[job.state]
}

/** A `YYYY-MM-DD` day, written as "Fri 17 Oct" in the reader's language. Read as a calendar day (UTC), so no time zone moves it. */
export function formatDay(day: string | null, locale: string): string | null {
  if (day === null || !/^\d{4}-\d{2}-\d{2}$/.test(day)) return null
  return new Intl.DateTimeFormat(locale, {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
  }).format(new Date(`${day}T00:00:00Z`))
}

/** Search over what the row shows: creator, brand, wave, market code and "Script n". */
export function matchesSearch(job: EditingJobRow, query: string): boolean {
  const q = query.trim().toLocaleLowerCase()
  if (q === '') return true
  const hay = [
    job.creator.name ?? '',
    job.brand?.name ?? '',
    job.wave?.name ?? '',
    job.creator.market?.code ?? '',
    job.creator.market?.name ?? '',
    `script ${job.script_number}`,
  ]
    .join(' ')
    .toLocaleLowerCase()
  return hay.includes(q)
}

/** One block of the script as the job page draws it: the frozen text in each language, and the approved clips of that block. */
export interface ScriptBlockView {
  key: string
  kind: 'hook' | 'line' | 'broll'
  /** "A" for a hook, the line number for a line, "2_1" for a B-roll shot. */
  code: string
  cta: boolean
  /** Hook: the ad it opens (Ad 1, 2, 3 by position). Lines and B-roll are in every ad. */
  adNumber: number | null
  /** Spoken (or, for a hook, the audio) text by language. */
  texts: Record<string, string>
  /** On-screen text by language (hooks only). */
  overlay: Record<string, string>
  visual: string | null
  shotType: string | null
  saidText: string | null
  files: EditingFootageFile[]
}

/**
 * Walk the frozen script version in its own order (hooks, then each line followed by its B-roll shots) and put each block's approved
 * clips beside it. A clip block is matched by `kind` and `ref` (the block's stable id); a B-roll frozen before refs existed uses
 * `{line ref}#{code}`, as the footage slots do.
 */
export function scriptBlocks(
  content: EditingScriptContent,
  footage: EditingFootageBlock[],
): ScriptBlockView[] {
  const byRef = new Map<string, EditingFootageBlock>()
  for (const b of footage) byRef.set(`${b.kind}|${b.ref}`, b)

  const out: ScriptBlockView[] = []
  const hooks = [...(content.hooks ?? [])].sort((a, b) => a.position - b.position)
  hooks.forEach((h, i) => {
    const f = byRef.get(`hook|${h.ref}`)
    out.push({
      key: `hook|${h.ref}`,
      kind: 'hook',
      code: h.letter ?? String.fromCharCode(65 + i),
      cta: false,
      adNumber: i + 1,
      texts: h.texts?.audio ?? {},
      overlay: h.texts?.overlay ?? {},
      visual: h.visual_description ?? null,
      shotType: h.shot_type ?? null,
      saidText: f?.said_text ?? null,
      files: f?.files ?? [],
    })
  })

  const lines = [...(content.lines ?? [])].sort((a, b) => a.position - b.position)
  lines.forEach((l, i) => {
    const f = byRef.get(`line|${l.ref}`)
    out.push({
      key: `line|${l.ref}`,
      kind: 'line',
      code: String(l.number ?? i + 2),
      cta: l.cta === true,
      adNumber: null,
      texts: l.texts ?? {},
      overlay: {},
      visual: l.visual_description ?? null,
      shotType: l.shot_type ?? null,
      saidText: f?.said_text ?? null,
      files: f?.files ?? [],
    })
    const broll = [...(l.broll ?? [])].sort((a, b) => a.position - b.position)
    for (const b of broll) {
      const ref = b.ref ?? `${l.ref}#${b.code ?? ''}`
      const fb = byRef.get(`broll|${ref}`)
      out.push({
        key: `broll|${ref}`,
        kind: 'broll',
        code: b.code ?? '',
        cta: false,
        adNumber: null,
        texts: {},
        overlay: {},
        visual: b.description ?? null,
        shotType: b.shot_type ?? null,
        saidText: null,
        files: fb?.files ?? [],
      })
    }
  })
  return out
}

/** The script's languages: the local ones first (as the brief lists them), English last; at least English. */
export function scriptLanguages(content: EditingScriptContent): string[] {
  const langs = (content.languages ?? ['en']).filter((l) => typeof l === 'string' && l !== '')
  const local = langs.filter((l) => l !== 'en')
  return [...local, 'en']
}

/** Every file of this job the editor may download, in page order: the approved clips, then the creator's extra files, then the kit. */
export function allFileIds(job: Pick<EditingJob, 'footage' | 'extras'>): string[] {
  const ids: string[] = []
  for (const b of job.footage) for (const f of b.files) ids.push(f.id)
  for (const e of job.extras) ids.push(e.id)
  return ids
}

export function totalBytes(job: Pick<EditingJob, 'footage' | 'extras' | 'kit'>): number {
  let sum = 0
  for (const b of job.footage) for (const f of b.files) sum += f.bytes ?? 0
  for (const e of job.extras) sum += e.bytes ?? 0
  for (const k of job.kit) sum += k.bytes ?? 0
  return sum
}

/** Follow a link made on the spot, once, and let it go (the footage pattern). */
export function followLink(url: string): void {
  const a = document.createElement('a')
  a.href = url
  a.rel = 'noopener'
  a.download = ''
  document.body.appendChild(a)
  a.click()
  a.remove()
}

/**
 * Download every file, one after another (ruling Q9): each link is asked for just before its own download, because links live five
 * minutes and a long queue outlives them. `fetchLink` returns the URL for one item; `onProgress` gets the count done. Stops at the
 * first failure and reports how far it got.
 */
export async function downloadOneByOne<T>(
  items: readonly T[],
  fetchLink: (item: T) => Promise<string>,
  onProgress: (done: number) => void,
  pauseMs = 900,
  follow: (url: string) => void = followLink,
): Promise<{ done: number; failed: boolean }> {
  let done = 0
  for (const item of items) {
    let url: string
    try {
      url = await fetchLink(item)
    } catch {
      return { done, failed: true }
    }
    follow(url)
    done++
    onProgress(done)
    if (done < items.length && pauseMs > 0) {
      await new Promise((resolve) => setTimeout(resolve, pauseMs))
    }
  }
  return { done, failed: false }
}

/** A short request id for an idempotent post (a double click makes one message). */
export function newRequestId(): string {
  const bytes = new Uint8Array(12)
  crypto.getRandomValues(bytes)
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}
