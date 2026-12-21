/**
 * PL-3.3 — the pure side of a script's review: the five statuses, the steps of the bar above the brief, what a person may do from a
 * status, and how a frozen version is compared with the live script ("changed since"). No DOM, no store.
 */
import type {
  ScriptRecordedDecision,
  ScriptReview,
  ScriptStatus,
  ScriptVersionSnapshot,
  WaveScript,
} from '@catalyst/api-client'

export const SCRIPT_STATUSES: readonly ScriptStatus[] = [
  'draft',
  'internal_review',
  'client_review',
  'changes_requested',
  'approved',
]

/** The chain of the bar: Changes requested stands in the place of Approved (it is where a client review ends when it is refused). */
export function barSteps(status: ScriptStatus): ScriptStatus[] {
  return [
    'draft',
    'internal_review',
    'client_review',
    status === 'changes_requested' ? status : 'approved',
  ]
}

/** Where `status` is on the bar: the steps before it carry a check, the rest a dot. */
export function barIndex(status: ScriptStatus): number {
  return status === 'changes_requested' ? 3 : barSteps(status).indexOf(status)
}

/** The colour token of a status (the dot in the rail, the pill in the bar). */
export function statusTone(status: ScriptStatus): 'neutral' | 'info' | 'warning' | 'success' {
  switch (status) {
    case 'draft':
      return 'neutral'
    case 'internal_review':
      return 'info'
    case 'client_review':
      return 'warning'
    case 'changes_requested':
      // One colour for "Changes requested" everywhere (bar, rail, banner, badges): the amber of the banner.
      return 'warning'
    case 'approved':
      return 'success'
  }
}

/** The manual moves the server allows from a status (every agency role). Client review and the two decisions are never manual. */
export function manualTargets(status: ScriptStatus): ScriptStatus[] {
  switch (status) {
    case 'draft':
      return ['internal_review']
    case 'internal_review':
      return ['draft']
    case 'client_review':
      return ['draft']
    case 'changes_requested':
      return ['internal_review', 'draft']
    case 'approved':
      return ['draft']
  }
}

/** "Send to client" or, once a version was sent, "Send new version". */
export function sendKind(review: ScriptReview): 'send' | 'sendNew' {
  return review.latest_version === null ? 'send' : 'sendNew'
}

/** The number the next send will freeze. */
export function nextVersion(review: ScriptReview): number {
  return (review.latest_version ?? 0) + 1
}

/** The amber note of the head: an approval the script has moved on from. */
export function approvedEdited(status: ScriptStatus, review: ScriptReview): boolean {
  return status === 'approved' && review.approved_version !== null && review.edited_since_version
}

/** PL-3.3 fix 1: the newest recorded answer of a version (a later one replaces an earlier one), or null when nobody answered. */
export function newestDecision(
  decisions: readonly ScriptRecordedDecision[],
): ScriptRecordedDecision | null {
  let best: ScriptRecordedDecision | null = null
  for (const d of decisions)
    if (best === null || Date.parse(d.recorded_at) >= Date.parse(best.recorded_at)) best = d
  return best
}

/** PL-3.3 fix 2: the estimate is "too long" when it is more than 10% over the chosen duration (exactly 10% over is still fine). */
export function estimateTooLong(estimateSeconds: number, durationSeconds: number): boolean {
  return estimateSeconds > durationSeconds * 1.1
}

// "Changed since" ----------------------------------------------------------------------------------------------------

export type BlockChange = 'changed' | 'removed'

export interface VersionDiff {
  brief: boolean
  hooks: Record<string, BlockChange>
  lines: Record<string, BlockChange>
  addedHooks: number
  addedLines: number
  /** Blocks changed, removed or added (the brief counts one). */
  total: number
}

type Snap = ScriptVersionSnapshot

const sorted = (o: Record<string, string>): string =>
  JSON.stringify(Object.entries(o).sort(([a], [b]) => a.localeCompare(b)))
const imagesKey = (images: { original_filename: string; size_bytes: number | null }[]): string =>
  JSON.stringify(images.map((i) => [i.original_filename, i.size_bytes]))

function hookKey(h: Snap['hooks'][number] | WaveScript['hooks'][number]): string {
  return JSON.stringify([
    h.letter,
    h.shot_type,
    h.visual_description ?? '',
    sorted(h.texts.audio),
    sorted(h.texts.overlay),
    imagesKey(h.images),
  ])
}
function lineKey(l: Snap['lines'][number] | WaveScript['lines'][number]): string {
  return JSON.stringify([
    l.number,
    l.cta,
    l.shot_type,
    l.visual_description ?? '',
    sorted(l.texts),
    l.broll.map((b) => [b.code, b.shot_type, b.description ?? '']),
    imagesKey(l.images),
  ])
}
function briefKey(b: Snap['brief'] | WaveScript['brief']): string {
  return JSON.stringify([
    b.persona?.id ?? null,
    b.usps.map((u) => [u.id, u.level]),
    b.angle.value ?? '',
    b.duration_seconds,
    b.setting ?? '',
  ])
}

/**
 * What changed in the live script since the frozen version: per hook and line (matched by the id they had when sent) changed or
 * removed, how many were added, and whether the brief differs. A hook or line is compared by what a reader sees: its letter or
 * number, its texts in every language, shot types, descriptions, B-roll codes and the reference files.
 */
export function diffSinceVersion(snapshot: Snap, live: WaveScript): VersionDiff {
  const liveHooks = new Map(live.hooks.map((h) => [h.id, h]))
  const liveLines = new Map(live.lines.map((l) => [l.id, l]))
  const hooks: Record<string, BlockChange> = {}
  const lines: Record<string, BlockChange> = {}
  for (const h of snapshot.hooks) {
    const now = liveHooks.get(h.id)
    if (now === undefined) hooks[h.id] = 'removed'
    else if (hookKey(now) !== hookKey(h)) hooks[h.id] = 'changed'
  }
  for (const l of snapshot.lines) {
    const now = liveLines.get(l.id)
    if (now === undefined) lines[l.id] = 'removed'
    else if (lineKey(now) !== lineKey(l)) lines[l.id] = 'changed'
  }
  const thenHooks = new Set(snapshot.hooks.map((h) => h.id))
  const thenLines = new Set(snapshot.lines.map((l) => l.id))
  const addedHooks = live.hooks.filter((h) => !thenHooks.has(h.id)).length
  const addedLines = live.lines.filter((l) => !thenLines.has(l.id)).length
  // Another concept is a change of the brief; the same concept reworded since is not (the script itself did not move).
  const brief =
    briefKey(snapshot.brief) !== briefKey(live.brief) ||
    (snapshot.concept?.id ?? null) !== (live.brief.concept?.id ?? null)
  return {
    brief,
    hooks,
    lines,
    addedHooks,
    addedLines,
    total:
      Object.keys(hooks).length +
      Object.keys(lines).length +
      addedHooks +
      addedLines +
      (brief ? 1 : 0),
  }
}
