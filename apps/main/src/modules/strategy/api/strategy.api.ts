/**
 * Typed wrapper for the strategy endpoints (PL-2.1).
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/brands/{brand}/waves/{wave}/strategy. Behind `waves_enabled` AND
 * `strategy_enabled` (404 `not_found` while either is off).
 */

import type {
  WaveCopyPreview,
  WaveCopyProgress,
  ConceptDecision,
  ConceptDecisionPayload,
  ConceptEnvelope,
  ConceptImageEnvelope,
  ConceptImageInitPayload,
  ConceptImageInitResponse,
  ConceptLinkEnvelope,
  ConceptLinkPayload,
  ConceptListResponse,
  ConceptPayload,
  ConceptResetResponse,
  MatrixCellChange,
  MatrixEnvelope,
  MatrixSaveEnvelope,
  PersonaCopyPayload,
  StrategyCompletionResponse,
  ArchivedScript,
  ScriptBriefPayload,
  ScriptDecisionPayload,
  SectionAnswerPayload,
  SectionClientAnswer,
  ScriptStatus,
  ScriptVersion,
  ScriptVersionSummary,
  ScriptHookPayload,
  ScriptImage,
  ScriptImageInit,
  ScriptLanguagesResource,
  ScriptLinePayload,
  ScriptsOnRemove,
  ScriptsOnReplace,
  ScriptsOverview,
  WaveCreatorAddPayload,
  AgencyFootage,
  FootageDecision,
  FootageLink,
  HandoffDatesPayload,
  HandoffPreviewResponse,
  HandoffSendPayload,
  HandoffSettingsPayload,
  HandoffSettingsResponse,
  NotSelectedBulkPayload,
  NotSelectedBulkResponse,
  NotSelectedOneResponse,
  NotSelectedPayload,
  NotSelectedRemainingResponse,
  WaveScript,
  WaveCreatorCandidatesResponse,
  WaveCreatorDecideResponse,
  WaveCreatorDecisionHistoryResponse,
  WaveCreatorDecisionPayload,
  WaveCreatorUpdatePayload,
  WaveCreatorsResponse,
  StrategyNoteEnvelope,
  StrategyNoteListResponse,
  StrategySummaryEnvelope,
  WaveAngleEnvelope,
  WavePersonaEnvelope,
  WavePersonaListResponse,
  WavePersonaPayload,
  WaveUspEnvelope,
  WaveUspListResponse,
  WaveUspPayload,
} from '@catalyst/api-client'
import { http } from '@/core/api'
import { syncNeeded } from '@/core/api/syncNeeded'

export interface WaveScope {
  agencyId: string
  brandId: string
  waveId: string
}

function base(s: WaveScope): string {
  return `/agencies/${s.agencyId}/brands/${s.brandId}/waves/${s.waveId}/strategy`
}

export type MarkableStep = 'usps' | 'personas' | 'matrix'
export type NoteStep = MarkableStep | 'concepts' | 'creators' | 'scripts'

function marketQuery(market: string | null): string {
  return market === null ? '' : `?market=${encodeURIComponent(market)}`
}

export const strategyApi = {
  /** PL-3.3: what a copy of this wave would bring (counts by market code). */
  copyPreview(s: WaveScope): Promise<{ data: WaveCopyPreview }> {
    return http.get<{ data: WaveCopyPreview }>(`${base(s)}/copy-preview`)
  },

  /** PL-3.3: the picture copy of this (new) wave, or `data: null`. */
  copyProgress(s: WaveScope): Promise<{ data: WaveCopyProgress | null }> {
    return http.get<{ data: WaveCopyProgress | null }>(`${base(s)}/copy`)
  },

  /** PL-3.3: re-queue the pictures that failed (and any still to do). */
  copyRetry(s: WaveScope): Promise<{ data: WaveCopyProgress }> {
    return http.post<{ data: WaveCopyProgress }>(`${base(s)}/copy/retry`)
  },

  /** PL-2.5: "Mark as complete". `market` is the market's ulid (none for USPs). Idempotent. */
  markComplete(
    s: WaveScope,
    step: MarkableStep,
    market: string | null,
  ): Promise<StrategyCompletionResponse> {
    return http.put<StrategyCompletionResponse>(
      `${base(s)}/completions/${step}${marketQuery(market)}`,
    )
  },

  reopen(
    s: WaveScope,
    step: MarkableStep,
    market: string | null,
  ): Promise<StrategyCompletionResponse> {
    return http.delete<StrategyCompletionResponse>(
      `${base(s)}/completions/${step}${marketQuery(market)}`,
    )
  },

  listNotes(
    s: WaveScope,
    step: NoteStep,
    market: string | null,
    script: string | null = null,
  ): Promise<StrategyNoteListResponse> {
    return http.get<StrategyNoteListResponse>(
      `${base(s)}/notes?step=${step}${market === null ? '' : `&market=${encodeURIComponent(market)}`}${script === null ? '' : `&script=${encodeURIComponent(script)}`}`,
    )
  },

  addNote(
    s: WaveScope,
    step: NoteStep,
    market: string | null,
    body: string,
    script: string | null = null,
  ): Promise<StrategyNoteEnvelope> {
    return http.post<StrategyNoteEnvelope>(
      `${base(s)}/notes`,
      script === null ? { step, market, body } : { step, market, body, script },
    )
  },

  /** PL-5.1 2.5: a reply to an internal note (one level deep; agency only). */
  replyNote(s: WaveScope, noteId: string, body: string): Promise<StrategyNoteEnvelope> {
    return http.post<StrategyNoteEnvelope>(`${base(s)}/notes/${noteId}/replies`, { body })
  },

  editNote(s: WaveScope, noteId: string, body: string): Promise<StrategyNoteEnvelope> {
    return http.patch<StrategyNoteEnvelope>(`${base(s)}/notes/${noteId}`, { body })
  },

  deleteNote(s: WaveScope, noteId: string): Promise<void> {
    return http.delete<void>(`${base(s)}/notes/${noteId}`)
  },

  /**
   * PL-3.3 (ruling 7): the read writes nothing. When it says `sync.needed`, ask for the explicit tracker sync and read again.
   */
  async summary(s: WaveScope): Promise<StrategySummaryEnvelope> {
    const read = await http.get<StrategySummaryEnvelope>(base(s))
    if (!syncNeeded(read)) return read
    await http.post(`/agencies/${s.agencyId}/brands/${s.brandId}/waves/${s.waveId}/tracker/sync`)
    return http.get<StrategySummaryEnvelope>(base(s))
  },

  /** `null` (or blank) clears the title. */
  setAudienceTitle(s: WaveScope, title: string | null): Promise<StrategySummaryEnvelope> {
    return http.patch<StrategySummaryEnvelope>(`${base(s)}/audience-title`, {
      usp_audience_title: title,
    })
  },

  /** One market's matrix in one request: USPs, personas, set cells, progress. */
  matrix(s: WaveScope, market: string): Promise<MatrixEnvelope> {
    return http.get<MatrixEnvelope>(`${base(s)}/matrix?market=${encodeURIComponent(market)}`)
  },

  /** 1 to 48 cell changes in one transaction; only the fields that changed. */
  saveCells(s: WaveScope, market: string, cells: MatrixCellChange[]): Promise<MatrixSaveEnvelope> {
    return http.put<MatrixSaveEnvelope>(`${base(s)}/matrix/cells`, { market, cells })
  },

  listUsps(s: WaveScope): Promise<WaveUspListResponse> {
    return http.get<WaveUspListResponse>(`${base(s)}/usps`)
  },

  createUsp(s: WaveScope, payload: WaveUspPayload): Promise<WaveUspEnvelope> {
    return http.post<WaveUspEnvelope>(`${base(s)}/usps`, payload)
  },

  /** Only the fields that changed. */
  updateUsp(s: WaveScope, uspId: string, payload: WaveUspPayload): Promise<WaveUspEnvelope> {
    return http.patch<WaveUspEnvelope>(`${base(s)}/usps/${uspId}`, payload)
  },

  /** The FULL ordered list of this wave's USP ids; anything else is 422 `usp.order_mismatch`. */
  reorderUsps(s: WaveScope, order: string[]): Promise<WaveUspListResponse> {
    return http.put<WaveUspListResponse>(`${base(s)}/usps/order`, { order })
  },

  /**
   * A USP no angle uses is deleted straight away. For one that angles use the server answers 409 `usp.in_use`
   * (with the list) until the same call carries `confirm_count` equal to the number it counted (angles and matrix cells).
   */
  removeUsp(s: WaveScope, uspId: string, confirmCount?: number): Promise<void> {
    return http.delete<void>(
      `${base(s)}/usps/${uspId}`,
      confirmCount === undefined ? undefined : { confirm_count: confirmCount },
    )
  },

  listPersonas(s: WaveScope, market?: string): Promise<WavePersonaListResponse> {
    const qs = market === undefined ? '' : `?market=${encodeURIComponent(market)}`
    return http.get<WavePersonaListResponse>(`${base(s)}/personas${qs}`)
  },

  createPersona(s: WaveScope, payload: WavePersonaPayload): Promise<WavePersonaEnvelope> {
    return http.post<WavePersonaEnvelope>(`${base(s)}/personas`, payload)
  },

  updatePersona(
    s: WaveScope,
    personaId: string,
    payload: WavePersonaPayload,
  ): Promise<WavePersonaEnvelope> {
    return http.patch<WavePersonaEnvelope>(`${base(s)}/personas/${personaId}`, payload)
  },

  removePersona(s: WaveScope, personaId: string): Promise<void> {
    return http.delete<void>(`${base(s)}/personas/${personaId}`)
  },

  copyPersonas(s: WaveScope, payload: PersonaCopyPayload): Promise<WavePersonaListResponse> {
    return http.post<WavePersonaListResponse>(`${base(s)}/personas/copy`, payload)
  },

  addAngle(
    s: WaveScope,
    personaId: string,
    uspId: string,
    explanation: string,
  ): Promise<WaveAngleEnvelope> {
    return http.post<WaveAngleEnvelope>(`${base(s)}/personas/${personaId}/angles`, {
      usp: uspId,
      explanation,
    })
  },

  updateAngle(
    s: WaveScope,
    personaId: string,
    angleId: string,
    explanation: string,
  ): Promise<WaveAngleEnvelope> {
    return http.patch<WaveAngleEnvelope>(`${base(s)}/personas/${personaId}/angles/${angleId}`, {
      explanation,
    })
  },

  /**
   * PL-2.2 "Use the matrix line": a hand-written angle becomes the synced one of its Priority or Support cell (the same
   * row, the text of the message line). Idempotent on the server. Any role.
   */
  useMatrixLine(s: WaveScope, personaId: string, angleId: string): Promise<WaveAngleEnvelope> {
    return http.post<WaveAngleEnvelope>(
      `${base(s)}/personas/${personaId}/angles/${angleId}/use-matrix-line`,
    )
  },

  removeAngle(s: WaveScope, personaId: string, angleId: string): Promise<void> {
    return http.delete<void>(`${base(s)}/personas/${personaId}/angles/${angleId}`)
  },

  // --- Concepts (PL-2.3) -----------------------------------------------------------------------------------

  listConcepts(s: WaveScope, market: string): Promise<ConceptListResponse> {
    return http.get<ConceptListResponse>(`${base(s)}/concepts?market=${encodeURIComponent(market)}`)
  },

  createConcept(s: WaveScope, payload: ConceptPayload): Promise<ConceptEnvelope> {
    return http.post<ConceptEnvelope>(`${base(s)}/concepts`, payload)
  },

  /** Only the fields that changed. A new `persona` needs `usp_mode`. The answer says whether the concept went back to Awaiting. */
  updateConcept(
    s: WaveScope,
    conceptId: string,
    payload: ConceptPayload,
  ): Promise<ConceptEnvelope> {
    return http.patch<ConceptEnvelope>(`${base(s)}/concepts/${conceptId}`, payload)
  },

  duplicateConcept(s: WaveScope, conceptId: string): Promise<ConceptEnvelope> {
    return http.post<ConceptEnvelope>(`${base(s)}/concepts/${conceptId}/duplicate`)
  },

  removeConcept(s: WaveScope, conceptId: string): Promise<void> {
    return http.delete<void>(`${base(s)}/concepts/${conceptId}`)
  },

  /** PL-5.1 2.3: "Send to client" / "Send new version": the live concept becomes the newest copy the client reads. */
  sendConcept(s: WaveScope, conceptId: string): Promise<ConceptEnvelope> {
    return http.post<ConceptEnvelope>(`${base(s)}/concepts/${conceptId}/send`)
  },

  /** PL-5.1 2.1: the history of every answer on a concept, newest first (client people and on-behalf records, undone ones too). */
  conceptDecisions(s: WaveScope, conceptId: string): Promise<{ data: ConceptDecision[] }> {
    return http.get<{ data: ConceptDecision[] }>(`${base(s)}/concepts/${conceptId}/decisions`)
  },

  /** PL-5.1 2.1: the standing and history of each strategy section answered so far. */
  sectionAnswers(s: WaveScope): Promise<{ data: SectionClientAnswer[] }> {
    return http.get<{ data: SectionClientAnswer[] }>(`${base(s)}/sections-client-answers`)
  },

  /** PL-5.1 2.2: record a section answer on the client's behalf (admin and manager). */
  recordSectionAnswer(
    s: WaveScope,
    section: 'usps' | 'personas' | 'matrix',
    payload: SectionAnswerPayload,
  ): Promise<unknown> {
    return http.post<unknown>(`${base(s)}/sections/${section}/client-answer`, payload)
  },

  /** Admin and manager only (403 `forbidden` for staff). */
  decideConcept(
    s: WaveScope,
    conceptId: string,
    payload: ConceptDecisionPayload,
  ): Promise<ConceptEnvelope> {
    return http.post<ConceptEnvelope>(`${base(s)}/concepts/${conceptId}/decision`, payload)
  },

  initImage(
    s: WaveScope,
    conceptId: string,
    payload: ConceptImageInitPayload,
  ): Promise<ConceptImageInitResponse> {
    return http.post<ConceptImageInitResponse>(
      `${base(s)}/concepts/${conceptId}/images/uploads/init`,
      payload,
    )
  },

  completeImage(s: WaveScope, conceptId: string, uploadId: string): Promise<ConceptImageEnvelope> {
    return http.post<ConceptImageEnvelope>(
      `${base(s)}/concepts/${conceptId}/images/uploads/complete`,
      { upload_id: uploadId },
    )
  },

  removeImage(s: WaveScope, conceptId: string, imageId: string): Promise<ConceptResetResponse> {
    return http.delete<ConceptResetResponse>(`${base(s)}/concepts/${conceptId}/images/${imageId}`)
  },

  /**
   * An image is read through the API only, with the app's own credentials (the session cookie; the creator app's
   * bearer token does not reach this screen). `path` is the `file_url` or `thumbnail_url` the server sent.
   */
  imageBlob(path: string): Promise<Blob> {
    return http.get<Blob>(path.replace(/^\/api\/v1/, ''), {
      responseType: 'blob',
      headers: { Accept: 'image/*' },
    })
  },

  addLink(
    s: WaveScope,
    conceptId: string,
    payload: Required<ConceptLinkPayload>,
  ): Promise<ConceptLinkEnvelope> {
    return http.post<ConceptLinkEnvelope>(`${base(s)}/concepts/${conceptId}/links`, payload)
  },

  updateLink(
    s: WaveScope,
    conceptId: string,
    linkId: string,
    payload: ConceptLinkPayload,
  ): Promise<ConceptLinkEnvelope> {
    return http.patch<ConceptLinkEnvelope>(
      `${base(s)}/concepts/${conceptId}/links/${linkId}`,
      payload,
    )
  },

  removeLink(s: WaveScope, conceptId: string, linkId: string): Promise<ConceptResetResponse> {
    return http.delete<ConceptResetResponse>(`${base(s)}/concepts/${conceptId}/links/${linkId}`)
  },

  // PL-3.1 — the creators step. `creators_scripts_enabled` (404 while off).
  creators(s: WaveScope): Promise<WaveCreatorsResponse> {
    return http.get<WaveCreatorsResponse>(`${base(s)}/creators`)
  },

  /** The picker: the campaign's applicants and invitees, pre-filtered to the market's countries by the caller. */
  creatorCandidates(
    s: WaveScope,
    params: { market: string; q?: string; countries?: string[]; page?: number; per_page?: number },
  ): Promise<WaveCreatorCandidatesResponse> {
    const qs = new URLSearchParams()
    qs.set('market', params.market)
    if (params.q !== undefined && params.q.trim() !== '') qs.set('q', params.q.trim())
    for (const c of params.countries ?? []) qs.append('country[]', c)
    if (params.page !== undefined) qs.set('page', String(params.page))
    if (params.per_page !== undefined) qs.set('per_page', String(params.per_page))
    return http.get<WaveCreatorCandidatesResponse>(
      `${base(s)}/creators/candidates?${qs.toString()}`,
    )
  },

  addCreators(s: WaveScope, payload: WaveCreatorAddPayload): Promise<WaveCreatorsResponse> {
    return http.post<WaveCreatorsResponse>(`${base(s)}/creators`, payload)
  },

  updateCreator(
    s: WaveScope,
    slotId: string,
    payload: WaveCreatorUpdatePayload,
  ): Promise<WaveCreatorsResponse> {
    return http.patch<WaveCreatorsResponse>(`${base(s)}/creators/${slotId}`, payload)
  },

  /** `scripts` says what happens to the slot's scripts: carried to the new creator (the default) or archived. */
  replaceCreator(
    s: WaveScope,
    slotId: string,
    creator: string,
    scripts?: ScriptsOnReplace,
  ): Promise<WaveCreatorsResponse> {
    return http.post<WaveCreatorsResponse>(`${base(s)}/creators/${slotId}/replace`, {
      creator,
      ...(scripts === undefined ? {} : { scripts }),
    })
  },

  /** `scripts` is needed when the creator has scripts (422 `wave_creator.scripts_choice_required` without it). */
  removeCreator(
    s: WaveScope,
    slotId: string,
    scripts?: ScriptsOnRemove,
  ): Promise<WaveCreatorsResponse> {
    return http.delete<WaveCreatorsResponse>(
      `${base(s)}/creators/${slotId}`,
      scripts === undefined ? undefined : { scripts },
    )
  },

  // PL-6.1 — "Tell them they were not selected" (admin and manager; 404 unless all five flags are on).
  notSelectedRemaining(s: WaveScope): Promise<NotSelectedRemainingResponse> {
    return http.get<NotSelectedRemainingResponse>(`${base(s)}/creators/not-selected/remaining`)
  },

  notSelectedOne(
    s: WaveScope,
    slotId: string,
    payload: NotSelectedPayload,
  ): Promise<NotSelectedOneResponse> {
    return http.post<NotSelectedOneResponse>(`${base(s)}/creators/${slotId}/not-selected`, payload)
  },

  notSelectedMany(s: WaveScope, payload: NotSelectedBulkPayload): Promise<NotSelectedBulkResponse> {
    return http.post<NotSelectedBulkResponse>(`${base(s)}/creators/not-selected`, payload)
  },

  // PL-6.2 — sending the brief (send, send again, send update, change dates: admin and manager; 404 unless all five flags are on).
  handoffSettings(s: WaveScope): Promise<HandoffSettingsResponse> {
    return http.get<HandoffSettingsResponse>(`${base(s)}/handoff`)
  },

  updateHandoffSettings(
    s: WaveScope,
    payload: HandoffSettingsPayload,
  ): Promise<HandoffSettingsResponse> {
    return http.patch<HandoffSettingsResponse>(`${base(s)}/handoff`, payload)
  },

  briefPreview(s: WaveScope, slotId: string): Promise<HandoffPreviewResponse> {
    return http.get<HandoffPreviewResponse>(`${base(s)}/creators/${slotId}/brief/preview`)
  },

  sendBrief(
    s: WaveScope,
    slotId: string,
    payload: HandoffSendPayload,
  ): Promise<WaveCreatorsResponse> {
    return http.post<WaveCreatorsResponse>(`${base(s)}/creators/${slotId}/brief`, payload)
  },

  resendBrief(s: WaveScope, slotId: string): Promise<WaveCreatorsResponse> {
    return http.post<WaveCreatorsResponse>(`${base(s)}/creators/${slotId}/brief/resend`)
  },

  sendBriefUpdate(s: WaveScope, slotId: string): Promise<WaveCreatorsResponse> {
    return http.post<WaveCreatorsResponse>(`${base(s)}/creators/${slotId}/brief/update`)
  },

  changeBriefDates(
    s: WaveScope,
    slotId: string,
    payload: HandoffDatesPayload,
  ): Promise<WaveCreatorsResponse> {
    return http.patch<WaveCreatorsResponse>(`${base(s)}/creators/${slotId}/brief/dates`, payload)
  },

  /** PL-6.3: the creator's footage (script as sent beside the clips). Admin, manager and staff. No link in it. */
  async footage(s: WaveScope, slotId: string): Promise<AgencyFootage> {
    return (await http.get<{ data: AgencyFootage }>(`${base(s)}/creators/${slotId}/footage`)).data
  },

  /** A link to PLAY one clip (15 minutes). Hand it to the player and let go of it. */
  async footagePlayLink(s: WaveScope, slotId: string, clipId: string): Promise<FootageLink> {
    return (
      await http.post<{ data: FootageLink }>(
        `${base(s)}/creators/${slotId}/footage/clips/${clipId}/play`,
      )
    ).data
  },

  /** A link to DOWNLOAD the original (5 minutes; the server writes an audit row for it). */
  async footageDownloadLink(s: WaveScope, slotId: string, clipId: string): Promise<FootageLink> {
    return (
      await http.post<{ data: FootageLink }>(
        `${base(s)}/creators/${slotId}/footage/clips/${clipId}/download`,
      )
    ).data
  },

  /** PL-6X.1: a short link to SHOW one extra file in the review (15 minutes, inline). Used at once, never kept. */
  async footageExtraPlayLink(s: WaveScope, slotId: string, extraId: string): Promise<FootageLink> {
    return (
      await http.post<{ data: FootageLink }>(
        `${base(s)}/creators/${slotId}/footage/extras/${extraId}/play`,
      )
    ).data
  },

  /** PL-6X.1: a link to DOWNLOAD one extra file (5 minutes; the server writes an audit row for it). */
  async footageExtraDownloadLink(
    s: WaveScope,
    slotId: string,
    extraId: string,
  ): Promise<FootageLink> {
    return (
      await http.post<{ data: FootageLink }>(
        `${base(s)}/creators/${slotId}/footage/extras/${extraId}/download`,
      )
    ).data
  },

  async approveFootageClip(s: WaveScope, slotId: string, clipId: string): Promise<FootageDecision> {
    return (
      await http.post<{ data: FootageDecision }>(
        `${base(s)}/creators/${slotId}/footage/clips/${clipId}/approve`,
      )
    ).data
  },

  async refilmFootageClip(
    s: WaveScope,
    slotId: string,
    clipId: string,
    note: string,
  ): Promise<FootageDecision> {
    return (
      await http.post<{ data: FootageDecision }>(
        `${base(s)}/creators/${slotId}/footage/clips/${clipId}/refilm`,
        { note },
      )
    ).data
  },

  creatorDecisions(s: WaveScope, slotId: string): Promise<WaveCreatorDecisionHistoryResponse> {
    return http.get<WaveCreatorDecisionHistoryResponse>(`${base(s)}/creators/${slotId}/decisions`)
  },

  decideCreator(
    s: WaveScope,
    slotId: string,
    payload: WaveCreatorDecisionPayload,
  ): Promise<WaveCreatorDecideResponse> {
    return http.post<WaveCreatorDecideResponse>(`${base(s)}/creators/${slotId}/decisions`, payload)
  },

  // PL-3.2a — the scripts step. `creators_scripts_enabled` (404 while off).
  /** The step's state for the wave and, with a market, that market's rail. */
  scripts(s: WaveScope, market: string | null): Promise<{ data: ScriptsOverview }> {
    return http.get<{ data: ScriptsOverview }>(`${base(s)}/scripts${marketQuery(market)}`)
  },

  archivedScripts(s: WaveScope, market: string): Promise<{ data: ArchivedScript[] }> {
    return http.get<{ data: ArchivedScript[] }>(`${base(s)}/scripts/archived${marketQuery(market)}`)
  },

  script(s: WaveScope, scriptId: string): Promise<{ data: WaveScript }> {
    return http.get<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}`)
  },

  // PL-3.3 — status, versions and the client's decision.
  /** A manual move (draft and internal review). `expectedFrom` guards against somebody else's move (409). */
  moveScriptStatus(
    s: WaveScope,
    scriptId: string,
    to: ScriptStatus,
    expectedFrom: ScriptStatus,
  ): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/status`, {
      to,
      expected_from: expectedFrom,
    })
  },

  scriptVersions(s: WaveScope, scriptId: string): Promise<{ data: ScriptVersionSummary[] }> {
    return http.get<{ data: ScriptVersionSummary[] }>(`${base(s)}/scripts/${scriptId}/versions`)
  },

  /** Send: freezes the next version and moves the script to client review. */
  sendScript(
    s: WaveScope,
    scriptId: string,
  ): Promise<{ data: ScriptVersion; meta: { script: WaveScript } }> {
    return http.post<{ data: ScriptVersion; meta: { script: WaveScript } }>(
      `${base(s)}/scripts/${scriptId}/versions`,
    )
  },

  scriptVersion(s: WaveScope, scriptId: string, number: number): Promise<{ data: ScriptVersion }> {
    return http.get<{ data: ScriptVersion }>(`${base(s)}/scripts/${scriptId}/versions/${number}`)
  },

  /** Admin and manager only. */
  decideScript(
    s: WaveScope,
    scriptId: string,
    number: number,
    payload: ScriptDecisionPayload,
  ): Promise<unknown> {
    return http.post<unknown>(`${base(s)}/scripts/${scriptId}/versions/${number}/decision`, payload)
  },

  /** A script is made from one concept of its market (422 `wave_script.concept_required`, `wave_script.concept_invalid`). */
  createScript(s: WaveScope, slot: string, concept: string): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(`${base(s)}/scripts`, { slot, concept })
  },

  saveBrief(
    s: WaveScope,
    scriptId: string,
    payload: ScriptBriefPayload,
  ): Promise<{ data: WaveScript }> {
    return http.put<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/brief`, payload)
  },

  /** "Archive script": every agency role. Nothing is destroyed; the script moves to the archived list. */
  archiveScript(s: WaveScope, scriptId: string): Promise<{ data: ScriptsOverview }> {
    return http.post<{ data: ScriptsOverview }>(`${base(s)}/scripts/${scriptId}/archive`)
  },

  /** "Restore" in the archived list: every agency role (422 when the creator already has three, or has left the market). */
  restoreScript(s: WaveScope, scriptId: string): Promise<{ data: ScriptsOverview }> {
    return http.post<{ data: ScriptsOverview }>(`${base(s)}/scripts/archived/${scriptId}/restore`)
  },

  /** The only way to delete one script for good. Admin and manager only (403 `forbidden`). */
  deleteArchivedScript(s: WaveScope, scriptId: string): Promise<{ data: ScriptsOverview }> {
    return http.delete<{ data: ScriptsOverview }>(`${base(s)}/scripts/archived/${scriptId}`)
  },

  addHook(s: WaveScope, scriptId: string): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/hooks`)
  },

  saveHook(
    s: WaveScope,
    scriptId: string,
    hookId: string,
    payload: ScriptHookPayload,
  ): Promise<{ data: WaveScript }> {
    return http.put<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/hooks/${hookId}`, payload)
  },

  duplicateHook(s: WaveScope, scriptId: string, hookId: string): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(
      `${base(s)}/scripts/${scriptId}/hooks/${hookId}/duplicate`,
    )
  },

  deleteHook(s: WaveScope, scriptId: string, hookId: string): Promise<{ data: WaveScript }> {
    return http.delete<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/hooks/${hookId}`)
  },

  // PL-3.2b — hooks order, lines, B-roll, reference images and the market's script languages.
  orderHooks(s: WaveScope, scriptId: string, ids: string[]): Promise<{ data: WaveScript }> {
    return http.put<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/hooks/order`, { ids })
  },

  addLine(s: WaveScope, scriptId: string): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/lines`)
  },

  saveLine(
    s: WaveScope,
    scriptId: string,
    lineId: string,
    payload: ScriptLinePayload,
  ): Promise<{ data: WaveScript }> {
    return http.put<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/lines/${lineId}`, payload)
  },

  duplicateLine(s: WaveScope, scriptId: string, lineId: string): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(
      `${base(s)}/scripts/${scriptId}/lines/${lineId}/duplicate`,
    )
  },

  deleteLine(s: WaveScope, scriptId: string, lineId: string): Promise<{ data: WaveScript }> {
    return http.delete<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/lines/${lineId}`)
  },

  /** The complete ordered list of the script's line ids (a stale list is 422 `wave_script.order_mismatch`). */
  orderLines(s: WaveScope, scriptId: string, ids: string[]): Promise<{ data: WaveScript }> {
    return http.put<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/lines/order`, { ids })
  },

  addBroll(s: WaveScope, scriptId: string, lineId: string): Promise<{ data: WaveScript }> {
    return http.post<{ data: WaveScript }>(`${base(s)}/scripts/${scriptId}/lines/${lineId}/broll`)
  },

  deleteBroll(
    s: WaveScope,
    scriptId: string,
    lineId: string,
    brollId: string,
  ): Promise<{ data: WaveScript }> {
    return http.delete<{ data: WaveScript }>(
      `${base(s)}/scripts/${scriptId}/lines/${lineId}/broll/${brollId}`,
    )
  },

  orderBroll(
    s: WaveScope,
    scriptId: string,
    lineId: string,
    ids: string[],
  ): Promise<{ data: WaveScript }> {
    return http.put<{ data: WaveScript }>(
      `${base(s)}/scripts/${scriptId}/lines/${lineId}/broll/order`,
      { ids },
    )
  },

  scriptLanguages(s: WaveScope, market: string): Promise<{ data: ScriptLanguagesResource }> {
    return http.get<{ data: ScriptLanguagesResource }>(
      `${base(s)}/markets/${market}/script-languages`,
    )
  },

  /** The market's local languages, in order (English is always there and is not sent). */
  setScriptLanguages(
    s: WaveScope,
    market: string,
    languages: string[],
  ): Promise<{ data: ScriptLanguagesResource }> {
    return http.put<{ data: ScriptLanguagesResource }>(
      `${base(s)}/markets/${market}/script-languages`,
      { languages },
    )
  },

  initScriptImage(
    s: WaveScope,
    scriptId: string,
    payload: {
      block: 'hook' | 'line'
      id: string
      mime_type: string
      declared_bytes: number
      original_filename: string
    },
  ): Promise<{ data: ScriptImageInit }> {
    return http.post<{ data: ScriptImageInit }>(
      `${base(s)}/scripts/${scriptId}/images/uploads/init`,
      payload,
    )
  },

  completeScriptImage(
    s: WaveScope,
    scriptId: string,
    uploadId: string,
  ): Promise<{ data: ScriptImage }> {
    return http.post<{ data: ScriptImage }>(
      `${base(s)}/scripts/${scriptId}/images/uploads/complete`,
      { upload_id: uploadId },
    )
  },

  deleteScriptImage(s: WaveScope, scriptId: string, imageId: string): Promise<unknown> {
    return http.delete<unknown>(`${base(s)}/scripts/${scriptId}/images/${imageId}`)
  },
}
