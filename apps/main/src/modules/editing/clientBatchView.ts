/**
 * PL-8 Stage 2 Session B (2b) — what the agency is told about a client batch, from the batch as `GET client-batches/{batch}` reads it.
 * Plan §8 "Batch states": "With the client · sending 2", "Feedback received", "Sent to editor", "Approved by the client", "Withdrawn".
 */

import type { AgencyStatusTone } from '@/modules/agency/status/agencyStatusTones'
import type { ClientBatch } from '@/modules/editing/api/clientReview.api'

export type ClientBatchStatus =
  | 'withdrawn'
  | 'approved'
  | 'sent_to_editor'
  | 'feedback'
  | 'with_client'

export const CLIENT_BATCH_TONES: Readonly<Record<ClientBatchStatus, AgencyStatusTone>> = {
  withdrawn: 'neutral',
  approved: 'success',
  sent_to_editor: 'info',
  feedback: 'warning',
  with_client: 'info',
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

/** The submission that answers the current sending, if the brand has sent one. */
export function currentSubmission(batch: ClientBatch): ClientBatch['submissions'][number] | null {
  return batch.submissions.find((s) => s.send_number === batch.send_count) ?? null
}

export function batchStatus(batch: ClientBatch): ClientBatchStatus {
  if (batch.state === 'withdrawn') return 'withdrawn'
  if (batch.client_approved) return 'approved'
  const s = currentSubmission(batch)
  if (s === null) return 'with_client'
  return s.forwarded_at !== null ? 'sent_to_editor' : 'feedback'
}

/** Items that count (R.5.14: a retired ad's item does not). */
export function countingItems(batch: ClientBatch): ClientBatch['items'] {
  return batch.items.filter((i) => !i.retired)
}

/**
 * The counts of the CURRENT sending (what the client is being asked about now). `total` has the same scope: after Send again the line
 * read "3 ads · 0 approved", counting every ad but only this sending's decisions (the walk stack's browser run).
 */
export function decisionCounts(batch: ClientBatch): {
  total: number
  approved: number
  changes: number
  open: number
} {
  const items = countingItems(batch).filter((i) => i.in_sending)
  const approved = items.filter((i) => i.client_decision === 'approved').length
  const changes = items.filter((i) => i.client_decision === 'changes_requested').length
  return { total: items.length, approved, changes, open: items.length - approved - changes }
}

/** Withdraw is offered only while no Submit exists (R.5.9) and the batch is still out. */
export function canWithdraw(batch: ClientBatch): boolean {
  return batch.state === 'sent' && batch.submissions.length === 0
}

/**
 * Send again is offered once the brand answered the current sending and some live ad has a newer version than the one the client
 * has (the server checks the rest: every job approved again, 409 `batch.job_not_approved`).
 */
export function canSendAgain(batch: ClientBatch): boolean {
  return (
    batch.state === 'sent' &&
    !batch.client_approved &&
    currentSubmission(batch) !== null &&
    countingItems(batch).some((i) => i.newer_version)
  )
}

type Translate = (key: string, named: Record<string, unknown>, plural?: number) => string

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
