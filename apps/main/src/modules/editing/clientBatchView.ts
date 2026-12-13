/**
 * PL-8 Stage 2 Session B (2b) — what the agency is told about a client batch, from the batch as `GET client-batches/{batch}` reads it.
 * Walk ruling R.6.5 (F5): the status names the NEXT ACTION and comes from the server (`status`), which follows the jobs after "Send to
 * editor" (with the editor, a new version to review, ready to send again); this file only gives each word its tone and its step.
 */

import type { AgencyStatusTone } from '@/modules/agency/status/agencyStatusTones'
import type { ClientBatch, ClientBatchStatus } from '@/modules/editing/api/clientReview.api'

export const CLIENT_BATCH_TONES: Readonly<Record<ClientBatchStatus, AgencyStatusTone>> = {
  with_client: 'info',
  feedback: 'warning',
  with_editor: 'info',
  new_version: 'warning',
  send_again: 'warning',
  approved: 'success',
  withdrawn: 'neutral',
}

/** R.6.5 (F5b): the loop's steps, in order; `done` before the current one. A withdrawn batch is on no step. */
export const CLIENT_BATCH_STEPS = [
  'sent',
  'feedback',
  'editor',
  'review',
  'again',
  'approved',
] as const
export type ClientBatchStep = (typeof CLIENT_BATCH_STEPS)[number]

const STEP_OF: Readonly<Record<ClientBatchStatus, ClientBatchStep | null>> = {
  with_client: 'sent',
  feedback: 'feedback',
  with_editor: 'editor',
  new_version: 'review',
  send_again: 'again',
  approved: 'approved',
  withdrawn: null,
}

export function batchSteps(
  status: ClientBatchStatus,
): Array<{ key: ClientBatchStep; done: boolean; current: boolean }> {
  const now = STEP_OF[status]
  if (now === null) return []
  const at = CLIENT_BATCH_STEPS.indexOf(now)
  return CLIENT_BATCH_STEPS.map((key, i) => ({
    key,
    done: i < at || status === 'approved',
    current: i === at,
  }))
}

/** The tone of the brand's decision on an item. */
export function decisionTone(
  decision: ClientBatch['items'][number]['client_decision'],
): AgencyStatusTone {
  return decision === 'approved'
    ? 'success'
    : decision === 'changes_requested'
      ? 'warning'
      : 'neutral'
}

/** Items that count (R.5.14: a retired ad's item does not). */
export function countingItems(batch: ClientBatch): ClientBatch['items'] {
  return batch.items.filter((i) => !i.retired)
}

/**
 * R.5.21 (reviewer, 2026-12-10): every total shown counts the WHOLE batch; an ad approved in an earlier sending counts as approved
 * (after Send again with two approved: "3 ads · 2 approved"). Only the client's Submit is limited to the current sending (RQ7).
 */
export function decisionCounts(batch: ClientBatch): {
  total: number
  approved: number
  changes: number
  open: number
} {
  const items = countingItems(batch)
  const approved = items.filter((i) => i.client_decision === 'approved').length
  const changes = items.filter((i) => i.client_decision === 'changes_requested').length
  return { total: items.length, approved, changes, open: items.length - approved - changes }
}

/** Withdraw is offered only while no Submit exists (R.5.9) and the batch is still out. */
export function canWithdraw(batch: ClientBatch): boolean {
  return batch.state === 'sent' && batch.submissions.length === 0
}

/**
 * Send again is offered once every changed ad has its new version approved by the agency (the server's word; it checks again).
 */
export function canSendAgain(batch: ClientBatch): boolean {
  return batch.status === 'send_again'
}

type Translate = (key: string, named: Record<string, unknown>, plural?: number) => string

/** R.X.6: the status in words; while the client has a second or later sending, it says which one. */
export function batchStatusLabel(
  t: Translate,
  batch: Pick<ClientBatch, 'status' | 'send_count'>,
): string {
  return batch.status === 'with_client' && batch.send_count > 1
    ? t('app.editing.client.status.with_client_sending', { n: batch.send_count })
    : t(`app.editing.client.status.${batch.status}`, {})
}

/** R.X.6: the step in words: "Sent · sending 2" once the batch was sent again. */
export function batchStepLabel(t: Translate, key: ClientBatchStep, sendCount: number): string {
  return key === 'sent' && sendCount > 1
    ? t('app.editing.client.steps.sentSending', { n: sendCount })
    : t(`app.editing.client.steps.${key}`, {})
}

/**
 * The named values of the batch count lines (`app.editing.client.rail.counts`, `…feedback.counts`): the raw numbers, which the
 * label-style locales use ("Reklamy: 3"), and each count as its own plural phrase, which English and the number-first locales use
 * ("1 change asked", not "1 changes asked"; the walk stack's browser run).
 */
export function countWords(
  t: Translate,
  c: { total?: number; approved: number; changes: number; comments?: number },
): Record<string, number | string> {
  const word = (k: string, n: number): string => t(`app.editing.client.count.${k}`, { count: n }, n)
  return {
    total: c.total ?? 0,
    approved: c.approved,
    changes: c.changes,
    comments: c.comments ?? 0,
    nAds: word('ads', c.total ?? 0),
    nApproved: word('approved', c.approved),
    nChanges: word('changes', c.changes),
    nComments: word('comments', c.comments ?? 0),
  }
}
