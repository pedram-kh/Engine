/**
 * PL-5.1 2.1 — one shape for "what the client answered" on every agency screen, whatever the item (concept, creator, script, section).
 * The server says WHO: a client person (`by: 'client'`, their name), or an agency user recording on the client's behalf (`by: 'agency'`,
 * the reason, and the optional name of who at the client said it). An undone answer is kept as `withdrawn`.
 */
import type {
  ConceptDecision,
  ScriptRecordedDecision,
  SectionClientAnswer,
  WaveCreatorDecisionData,
} from '@catalyst/api-client'

export type StandingStatus = 'approved' | 'changes_requested' | 'suggest_another' | 'withdrawn'

export interface StandingRow {
  id: string
  status: StandingStatus
  by: 'client' | 'agency'
  /** The client person's name (by client), or who at the client said it (by agency; may be empty). */
  name: string
  /** Why an agency user recorded it (by agency). */
  behalfReason: string | null
  /** The note on an approval, or the comment/reason on a request. */
  text: string | null
  /** The agency user who recorded it (by agency). */
  user: string | null
  at: string
  copy: number | null
}

function status(raw: string, fallback: StandingStatus): StandingStatus {
  return raw === 'approved' ||
    raw === 'changes_requested' ||
    raw === 'suggest_another' ||
    raw === 'withdrawn'
    ? raw
    : fallback
}

export function rowOfConcept(d: ConceptDecision): StandingRow {
  return {
    id: d.id,
    status: status(d.answer_status, d.status),
    by: d.by,
    name: d.client_name,
    behalfReason: d.behalf_reason,
    text: d.status === 'approved' ? d.note : d.comment,
    user: d.recorded_by?.name ?? null,
    at: d.recorded_at,
    copy: d.copy,
  }
}

export function rowOfCreator(d: WaveCreatorDecisionData): StandingRow {
  return {
    id: d.id,
    status: status(d.answer_status, d.status),
    by: d.by,
    name: d.client_name,
    behalfReason: d.behalf_reason,
    text: d.status === 'approved' ? d.note : d.comment,
    user: d.recorded_by,
    at: d.recorded_at,
    copy: null,
  }
}

export function rowOfScript(d: ScriptRecordedDecision): StandingRow {
  return {
    id: d.id,
    status: status(d.answer_status, d.status),
    by: d.by,
    name: d.client_name,
    behalfReason: d.behalf_reason,
    text: d.status === 'approved' ? d.note : d.comment,
    user: d.recorded_by.name,
    at: d.recorded_at,
    copy: d.copy,
  }
}

export function rowsOfSection(a: SectionClientAnswer | null): StandingRow[] {
  return (a?.history ?? []).map((h) => ({
    id: h.id,
    status: h.status,
    by: h.by,
    name: h.client_name,
    behalfReason: h.behalf_reason,
    text: h.reason,
    user: h.recorded_by,
    at: h.recorded_at,
    copy: null,
  }))
}

/** "Anna K." (a client person) or "Recorded on the client's behalf by Jess · Said by Anna" (an agency record). */
export function whoLabel(
  r: StandingRow,
  t: (key: string, named?: Record<string, unknown>) => string,
): string {
  if (r.by === 'client') return r.name
  // An agency answer always has the user who recorded it; one whose account is gone reads as the former member.
  const by = t('app.strategy.standing.recordedBy', {
    user: (r.user ?? '').trim() === '' ? t('app.strategy.notes.former') : r.user,
  })
  return r.name.trim() === ''
    ? by
    : `${by} · ${t('app.strategy.standing.saidBy', { name: r.name })}`
}
