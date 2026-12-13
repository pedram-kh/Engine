/**
 * PL-8X — the words and links of the wave Progress view, from what the server says. Nothing here decides a state.
 */

import { formatDateTime } from '@catalyst/api-client'
import type { RouteLocationRaw } from 'vue-router'

import type {
  ProgressEvent,
  ProgressItem,
  ProgressPart,
  ProgressRound,
  ProgressStep,
} from '@/modules/editing/api/progress.api'

type Translate = (key: string, named?: Record<string, unknown>, plural?: number) => string

const K = 'app.editing.progress'

/**
 * The count beside a step's name (R.X.15: creators of the wave, except for Strategy, which counts its parts); none while there is
 * nothing to count yet, and none for a Strategy the wave has moved past: its grey line says it (R.X.16).
 */
export function stepCount(t: Translate, s: ProgressStep): string | null {
  if (s.total === 0 || s.lines.some((l) => l.code === 'parts_unmarked')) return null
  return t(`${K}.count.${s.key}`, { done: s.done, total: s.total }, s.total)
}

/** "Ana and Lola" in the reader's language. The project's TypeScript lib is older than `Intl.ListFormat`, so its shape is named here. */
type ListFormatClass = new (
  locale: string,
  options: { type: 'conjunction' },
) => { format(list: string[]): string }

function nameList(locale: string, names: string[]): string {
  const { ListFormat } = Intl as unknown as { ListFormat?: ListFormatClass }
  return ListFormat === undefined
    ? names.join(', ')
    : new ListFormat(locale, { type: 'conjunction' }).format(names)
}

/** R.X.15: who is held at the step and why: one or two creators by name, more as a number. */
export function heldWords(
  t: Translate,
  locale: string,
  s: ProgressStep,
): Array<{ code: string; text: string }> {
  return (s.held ?? []).map((h) => {
    const names = h.names.map((n) => n ?? t('app.editing.creatorGone'))
    const who =
      names.length > 0
        ? nameList(locale, names)
        : t('app.editing.deliverables.creatorCount', { count: h.n }, h.n)
    return { code: h.code, text: t(`${K}.held.${h.code}`, { who }, h.n) }
  })
}

/** The state in words, so colour is never the only sign. */
export function stepState(t: Translate, s: ProgressStep): string {
  if (s.current) return t(`${K}.state.now`)
  if (s.state === 'done') return t(`${K}.state.done`)
  return t(s.state === 'in_progress' ? `${K}.state.going` : `${K}.state.todo`)
}

export function roundName(t: Translate, r: Pick<ProgressRound, 'loop' | 'number'>): string {
  return t(`${K}.round.${r.loop}`, { n: r.number })
}

/** Whose work a part is: the creators it touched and, for a client round, its batch. */
export function partName(t: Translate, p: ProgressPart): string {
  const creators = p.creators.map((c) => c ?? t('app.editing.creatorGone')).join(', ')
  return [p.batch, creators].filter((x) => x !== null && x !== '').join(' · ')
}

/** One thing that happened: the sentence and, after it, its numbers and day. */
export function eventWords(
  t: Translate,
  locale: string,
  e: ProgressEvent,
): { text: string; small: string } {
  const n = e.n ?? 0
  const small: string[] = []
  if (e.code === 'client_reviewed') {
    small.push(
      t('app.editing.client.count.approved', { count: e.approved ?? 0 }, e.approved ?? 0),
      t('app.editing.client.count.changes', { count: n }, n),
    )
  } else if (e.code === 'sent_to_editor') {
    small.push(t('app.editing.client.count.ads', { count: n }, n))
  } else if (e.code === 'sent_again' && e.sending !== null) {
    small.push(t('app.editing.client.feedback.sending', { n: e.sending }))
  }
  if (e.at !== null)
    small.push(formatDateTime(e.at, locale, { day: 'numeric', month: 'short' }) ?? '')
  return {
    text: t(`${K}.event.${e.code}`, { count: n, n: e.sending ?? n }, n),
    small: small.filter((x) => x !== '').join(' · '),
  }
}

/** The end lines stand alone; every other line follows "Next:". */
export const isEnd = (i: ProgressItem): boolean =>
  i.code === 'all_approved' || i.code === 'all_passed' || i.code === 'nothing'

export function itemWords(t: Translate, i: ProgressItem): string {
  return t(`${K}.next.${i.code}`, { count: i.n }, i.n)
}

/** The names that go with a line: the batch, the creator. */
export const itemNames = (i: ProgressItem): string =>
  [i.batch, i.creator].filter((x) => x !== null).join(' · ')

/** Where the Next button leads (ruling R6: it opens the page where the action is taken, it never acts). */
export function itemRoute(i: ProgressItem, brand: string, wave: string): RouteLocationRaw | null {
  if (i.target === null) return null
  const params = { ulid: brand, waveUlid: wave }
  const { page, id, market } = i.target
  switch (page) {
    case 'batch':
      return { name: 'waves.client-batch', params: { ...params, batchUlid: id ?? '' } }
    case 'review':
      return { name: 'waves.editing.review', params: { ...params, jobUlid: id ?? '' } }
    case 'brand':
      return { name: 'brands.detail', params: { ulid: brand } }
    case 'deliverables':
      return { name: 'waves.deliverables', params }
    case 'editing':
      return { name: 'waves.editing', params }
    case 'strategy':
      return { name: 'strategy.index', params }
    default:
      return {
        name: page === 'creators' ? 'strategy.creators' : 'strategy.scripts',
        params,
        query: market === null ? {} : { market },
      }
  }
}
