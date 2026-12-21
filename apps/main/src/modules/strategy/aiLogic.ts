/**
 * PL-9.1 — the words for why an AI draft was not written, in one place: what the server refuses at once (`ai.*` codes) and what a run
 * says when it ended without drafts (its `reason`). Every one is a plain sentence; none names the provider or an amount.
 */
import { ApiError, type AiKind, type AiRun, type AiStatus } from '@catalyst/api-client'

import type { AiDrafts } from './composables/useAiDrafts'
import { strategyErrorMessage } from './strategyErrors'

type Translate = (key: string, named?: Record<string, unknown>, plural?: number) => string

const P = 'app.strategy.ai.why'

const REASONS: Record<string, string> = {
  // The provider, or our own worker.
  model_refused: `${P}.modelRefused`,
  bad_answer: `${P}.badAnswer`,
  provider_answer_unreadable: `${P}.badAnswer`,
  provider_busy: `${P}.providerBusy`,
  provider_key_refused: `${P}.notSetUp`,
  provider_billing: `${P}.notSetUp`,
  provider_unavailable: `${P}.notSetUp`,
  provider_too_large: `${P}.fileTooLargeForService`,
  worker_stopped: `${P}.stopped`,
  not_started: `${P}.stopped`,
  internal_error: `${P}.stopped`,
  switched_off: `${P}.settingsChanged`,
  settings_changed: `${P}.settingsChanged`,
  brand_archived: 'app.strategy.errors.brandArchived',
  file_gone: `${P}.fileGone`,
  // Our own rules, at once or while the run was starting.
  no_limit: `${P}.noLimit`,
  no_limit_set: `${P}.noLimit`,
  budget_used: `${P}.budgetUsed`,
  platform_month_used: `${P}.budgetUsed`,
  agency_month_used: `${P}.budgetUsed`,
  run_too_expensive: `${P}.runTooExpensive`,
  not_set_up: `${P}.notSetUp`,
  section_approved: `${P}.sectionApproved`,
  nothing_to_go_on: `${P}.nothingToGoOn`,
  nothing_to_draft: `${P}.nothingToDraft`,
  file_not_pdf: `${P}.fileNotPdf`,
  file_too_large: `${P}.fileTooLarge`,
  // Deciding.
  drafts_mixed: 'app.strategy.errors.saveFailed',
  draft_decided: `${P}.draftDecided`,
  draft_too_long: `${P}.draftTooLong`,
  draft_has_code: `${P}.draftHasCode`,
  cell_written: `${P}.cellWritten`,
  // Scripts and translations (PL-9.2).
  script_not_draft: `${P}.scriptNotDraft`,
  script_gone: `${P}.scriptGone`,
  concept_gone: `${P}.conceptGone`,
  product_needed: `${P}.productNeeded`,
  language_not_offered: `${P}.languageNotOffered`,
  language_not_in_market: 'app.strategy.scripts.errors.languageNotInMarket',
  draft_empty: `${P}.draftEmpty`,
  place_taken: `${P}.placeTaken`,
}

/** Where the same code means something else in another section. */
const BY_KIND: Partial<Record<AiKind, Record<string, string>>> = {
  concepts: {
    nothing_to_go_on: `${P}.conceptsNothingToGoOn`,
    nothing_to_draft: `${P}.conceptsFull`,
  },
  scripts: { nothing_to_go_on: `${P}.scriptNothingToGoOn` },
  translation: {
    nothing_to_go_on: `${P}.translationNothingToGoOn`,
    nothing_to_draft: `${P}.translationNothingToDraft`,
  },
}

/** The first day of the next month (the budget's month is UTC), in the viewer's language. */
export function budgetRestart(locale: string, now: Date = new Date()): string {
  const first = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + 1, 1))
  return new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(
    first,
  )
}

/** A US dollar amount given in cents, in the viewer's language. */
export function dollars(cents: number, locale: string): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency: 'USD' }).format(cents / 100)
}

/** Why a run gave no drafts. Anything of the provider's that has no sentence of its own reads "did not answer". */
export function reasonText(
  code: string | null,
  t: Translate,
  locale: string,
  kind?: AiKind,
): string {
  const own = kind === undefined ? undefined : BY_KIND[kind]?.[code ?? '']
  const key = own ?? REASONS[code ?? ''] ?? `${P}.providerDown`
  return t(key, { date: budgetRestart(locale), mb: 20 })
}

/** What a refused request says: an `ai.*` code from the list above, everything else through the strategy's own reader. */
export function aiErrorMessage(err: unknown, t: Translate, locale: string, kind?: AiKind): string {
  if (err instanceof ApiError && err.status === 429) return t(`${P}.tooMany`)
  if (err instanceof ApiError && err.code.startsWith('ai.')) {
    const code = err.code.slice(3)
    if (REASONS[code] !== undefined) return reasonText(code, t, locale, kind)
  }
  return strategyErrorMessage(err, t)
}

/** The server's code for "closed here" (`ai.script_not_draft`) as a reason code. */
export function closedReason(ai: AiDrafts): string | null {
  if (ai.approved.value) return 'section_approved'
  const code = ai.closed.value
  return code === null ? null : code.replace(/^(ai|wave_script)\./, '')
}

export function isGoing(run: AiRun | null): boolean {
  return run !== null && (run.state === 'asked' || run.state === 'running')
}

/** Nothing runs, waits or is approved: where nothing is filled in either, the box offers to begin (frame 13:1845). */
export function offersToBegin(ai: AiDrafts): boolean {
  return ai.loaded.value && !ai.going.value && !ai.approved.value && ai.drafts.value.length === 0
}

/**
 * What is already known to stop an ask before anybody presses the button, as a reason code; null when it may be asked. `closed` is the
 * section's own reason ({@link closedReason}): the client approved it, the script is not a Draft, the language is not offered.
 */
export function blockedBy(status: AiStatus | null, closed: string | null): string | null {
  if (closed !== null) return closed
  if (status === null) return null
  if (!status.available) return 'not_set_up'
  if (!status.budget.limit_set) return 'no_limit'
  if (status.budget.used_up) return 'budget_used'
  return null
}

const SHOW_FAILURE_MS = 24 * 60 * 60 * 1000

/**
 * Whether the last run's failure is worth a line when the page is opened: a failure of the last day. A run our own rules refused the
 * moment it was asked was told to the person who asked, in the dialog; the next visitor does not need it.
 */
export function failureWorthShowing(run: AiRun | null, now: number = Date.now()): boolean {
  if (run === null || (run.state !== 'failed' && run.state !== 'refused')) return false
  if (run.state === 'refused' && run.finished_at === run.asked_at) return false
  return now - Date.parse(run.finished_at ?? run.asked_at) < SHOW_FAILURE_MS
}

/** "Asked by Sam, 14 Dec, 10:02." The name is missing when that account was deleted. */
export function askedText(run: AiRun, t: Translate, locale: string): string {
  const at = new Intl.DateTimeFormat(locale, {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(run.asked_at))
  return run.asked_by === null
    ? t('app.strategy.ai.asked', { at })
    : t('app.strategy.ai.askedBy', { name: run.asked_by, at })
}
