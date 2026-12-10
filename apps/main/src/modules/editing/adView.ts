/**
 * PL-7.2 — pure helpers for the final-ad screens (the editor's upload page and the deliverables), kept free of Vue so they are
 * unit-tested on their own (`adView.spec.ts`): the hook text of an ad, the length as m:ss, the spec line (information only), why
 * "Submit for review" is not possible yet, and why uploads are closed.
 */
import type {
  EditingAd,
  EditingAdCounts,
  EditingAdsPage,
  EditingAdVersion,
  EditingScriptContent,
} from '@catalyst/api-client'

/** An ad's state as a pill tone: nothing yet = grey, uploaded = green, in review = blue, changes = red, approved = green. */
export const AD_STATE_TONES: Readonly<
  Record<string, 'success' | 'info' | 'warning' | 'danger' | 'neutral' | 'ai'>
> = {
  empty: 'neutral',
  uploaded: 'success',
  in_review: 'info',
  changes_requested: 'danger',
  approved: 'success',
  retired: 'neutral',
}

/** "0:19", "1:05"; null when the length is not known. */
export function formatLength(ms: number | null): string | null {
  if (ms === null || !Number.isFinite(ms) || ms <= 0) return null
  const total = Math.round(ms / 1000)
  const m = Math.floor(total / 60)
  const s = total % 60

  return `${m}:${String(s).padStart(2, '0')}`
}

/**
 * The words of the hook an ad opens with, in the language asked for (on-screen text first, then the spoken text), falling back to
 * English. The ad is matched by its hook letter, then by its place.
 */
export function hookText(
  content: EditingScriptContent | null,
  ad: Pick<EditingAd, 'code' | 'position'>,
  lang: string,
): string | null {
  if (content === null) return null
  const hooks = [...(content.hooks ?? [])].sort((a, b) => a.position - b.position)
  const hook =
    (ad.code !== null ? hooks.find((h) => h.letter === ad.code) : undefined) ??
    hooks.find((h) => h.position === ad.position)
  if (hook === undefined) return null
  const pick = (texts: Record<string, string> | undefined): string | null => {
    if (texts === undefined) return null
    for (const l of [lang, 'en']) {
      const v = texts[l]
      if (typeof v === 'string' && v.trim() !== '') return v
    }
    return null
  }

  return pick(hook.texts?.overlay) ?? pick(hook.texts?.audio)
}

/** The version the ad points to now. */
export function currentVersion(ad: EditingAd): EditingAdVersion | null {
  return ad.versions.find((v) => v.id === ad.current_version) ?? null
}

/** Ads that still need a first version, by their number on the page (Ad 1, Ad 2, …). */
export function adsMissing(page: Pick<EditingAdsPage, 'ads'>): number[] {
  const out: number[] = []
  page.ads.forEach((ad, i) => {
    if (ad.current_version === null) out.push(i + 1)
  })
  return out
}

export type SubmitBlock =
  | { reason: 'none' }
  | { reason: 'missing'; ads: number[] }
  | { reason: 'uploading' }
  | { reason: 'submitted' }
  | { reason: 'locked' }

/**
 * May the editor send the job for review now, and if not, why. The server decides (`can.submit`); this names the reason the page
 * shows beside the disabled button. Submit needs a version on every ad and no upload still open.
 */
export function submitBlock(page: EditingAdsPage, uploadingHere: boolean): SubmitBlock {
  if (page.job.state !== 'editing') return { reason: 'submitted' }
  if (!page.can.upload) return { reason: 'locked' }
  const missing = adsMissing(page)
  if (page.ads.length > 0 && missing.length > 0) return { reason: 'missing', ads: missing }
  if (uploadingHere || page.ads.some((a) => a.open_upload !== null)) return { reason: 'uploading' }
  if (!page.can.submit) return { reason: 'locked' }
  return { reason: 'none' }
}

/** Why uploads are closed on this page, or null when the editor may upload. */
export function uploadLock(
  page: EditingAdsPage,
): null | 'in_review' | 'approved' | 'on_hold' | 'not_yours' {
  if (page.can.upload) return null
  if (page.job.state === 'in_review') return 'in_review'
  if (page.job.state === 'approved') return 'approved'
  if (page.job.state === 'on_hold') return 'on_hold'
  return 'not_yours'
}

/** Ads with at least one uploaded version (the "uploaded of total" figure). */
export function uploadedOfTotal(counts: EditingAdCounts): { uploaded: number; total: number } {
  return { uploaded: counts.total - counts.empty, total: counts.total }
}

/** A final ad exists for this job: the editor can no longer give it back (plan Q6, PL-7.2 Stage 1). */
export function hasCut(counts: EditingAdCounts | undefined): boolean {
  return counts !== undefined && counts.total - counts.empty > 0
}

/**
 * PL-7.3 Stage 2 — the review line under a job ("2 approved · 1 sent back · Round 2"), as message keys and values so each screen
 * translates it the same way; empty when nothing was decided yet and no round was opened (the screen then draws no node).
 */
export function reviewLineParts(
  counts: EditingAdCounts | undefined,
  round: number | undefined,
): Array<{ key: string; values: Record<string, number> }> {
  const out: Array<{ key: string; values: Record<string, number> }> = []
  // R.5.18: a job with a round and nothing sent back any more was resubmitted: "Round 1 · resubmitted", never "0 sent back · Round 1".
  if (round !== undefined && round > 0 && counts !== undefined && counts.changes_requested === 0)
    return [{ key: 'app.editing.revisions.roundResubmitted', values: { n: round } }]
  if (counts !== undefined && (counts.approved > 0 || counts.changes_requested > 0))
    out.push({
      key: 'app.editing.deliverables.reviewCounts',
      values: { approved: counts.approved, changes: counts.changes_requested },
    })
  if (round !== undefined && round > 0)
    out.push({ key: 'app.editing.revisions.round', values: { n: round } })
  return out
}
