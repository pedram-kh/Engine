/**
 * Typed wrappers for the Sprint 11 messaging surfaces (D-11/D-16).
 *
 * There are TWO surfaces onto the same per-assignment thread:
 *   - AGENCY: /agencies/{agency}/campaigns/{campaign}/assignments/{assignment}/messages
 *   - CREATOR: /creators/me/assignments/{assignment}/messages
 *
 * The chat UI (`ChatPanel`) is surface-agnostic: a parent builds a
 * {@link ChatTransport} via {@link agencyChatTransport} / {@link creatorChatTransport}
 * with its ids pre-bound, and the panel just calls the transport. This keeps the
 * one chat component reusable across the agency Messages tab and the creator's
 * inline thread (the "shared component, two mounts" decision).
 */

import type {
  EditMessagePayload,
  MessageAttachmentCompleteEnvelope,
  MessageAttachmentInitEnvelope,
  MessageAttachmentInitPayload,
  MessageEnvelope,
  MessageFeedEnvelope,
  MessageMarkReadEnvelope,
  MessageResource,
  RelationshipMessageFeedEnvelope,
  RelationshipMessageResource,
  MessageThreadRollupEnvelope,
  SendMessagePayload,
} from '@catalyst/api-client'

import { ApiError } from '@catalyst/api-client'

import { http } from '@/core/api'

import { agencyRelationshipTransport } from './relationshipMessaging.api'

function agencyBase(agencyId: string, campaignUlid: string, assignmentUlid: string): string {
  return `/agencies/${agencyId}/campaigns/${campaignUlid}/assignments/${assignmentUlid}/messages`
}

function creatorBase(assignmentUlid: string): string {
  return `/creators/me/assignments/${assignmentUlid}/messages`
}

/** The surface-agnostic contract the chat UI consumes. */
export interface ChatTransport {
  list(before?: string): Promise<MessageFeedEnvelope>
  send(payload: SendMessagePayload): Promise<MessageEnvelope>
  markRead(): Promise<MessageMarkReadEnvelope>
  attachmentInit(payload: MessageAttachmentInitPayload): Promise<MessageAttachmentInitEnvelope>
  attachmentComplete(uploadId: string): Promise<MessageAttachmentCompleteEnvelope>
  /** AH-119 Stage B: PATCH …/messages/{message}. 404 while `messages_v2_edit_search_enabled` is off. */
  edit?(messageId: string, payload: EditMessagePayload): Promise<MessageEnvelope>
  /** AH-119 Stage B: DELETE …/messages/{message}; answers the masked message. */
  remove?(messageId: string): Promise<MessageEnvelope>
}

function listUrl(base: string, before?: string): string {
  if (before === undefined || before === '') {
    return base
  }
  return `${base}?before=${encodeURIComponent(before)}`
}

/** A relationship message dressed as an assignment message, for the one chat panel. Nothing in it is a system line. */
function asAssignmentMessage(m: RelationshipMessageResource): MessageResource {
  const a = m.attributes
  return {
    id: m.id,
    type: 'message',
    attributes: {
      kind: a.kind,
      sender_role: a.sender_role,
      body: a.body,
      attachments: a.attachments.flatMap((att) => (att.kind === 'file' ? [att] : [])),
      system_event_key: null,
      system_event_data: null,
      is_own: a.is_own,
      sender: a.sender,
      created_at: a.created_at,
      edited_at: a.edited_at ?? null,
      is_deleted: a.is_deleted ?? false,
    },
  }
}

function isNotRevealed(err: unknown): boolean {
  return err instanceof ApiError && err.code === 'message.creator_not_revealed'
}

/**
 * PL-6.1 (walk ruling A4): the agency CAN message a creator whose application it accepted but has not told. The assignment thread
 * stays closed for such a creator (422 `message.creator_not_revealed`); with the creator's ulid known, this transport then talks
 * through the agency↔creator direct thread, the one a pending applicant is messaged in, and says so in the thread meta
 * (`not_told`) so the panel can show the agency-only line. When that thread is closed too, the original refusal is thrown and the
 * panel keeps its composer off. The assignment thread is tried first on every read, so a creator who has since been told moves
 * back to it on the next poll.
 */
function withUntoldFallback(
  agencyId: string,
  creatorOf: () => string | null,
  direct: ChatTransport,
): ChatTransport {
  // The creator's id may arrive after the transport is made (the thread page loads the row first): read it when it is needed, so the
  // transport itself stays the same object and the feed is not loaded twice.
  type Relationship = ReturnType<typeof agencyRelationshipTransport>
  let made: Relationship | null = null
  const relation = (): Relationship | null => {
    const id = creatorOf()
    if (id === null) return null
    made ??= agencyRelationshipTransport(agencyId, id)
    return made
  }
  // Only reached once `viaDirect` is true, which needs the relationship transport to exist.
  const rel = new Proxy({} as Relationship, {
    get: (_t, key: string) => (relation() as unknown as Record<string, unknown>)[key],
  })
  let viaDirect = false
  return {
    ...direct,
    edit: async (messageId, payload) => {
      if (!viaDirect) return direct.edit!(messageId, payload)
      return { data: asAssignmentMessage((await rel.edit!(messageId, payload)).data) }
    },
    remove: async (messageId) => {
      if (!viaDirect) return direct.remove!(messageId)
      return { data: asAssignmentMessage((await rel.remove!(messageId)).data) }
    },
    list: async (before) => {
      try {
        const res = await direct.list(before)
        viaDirect = false
        return res
      } catch (err) {
        if (!isNotRevealed(err)) throw err
        const available = relation()
        if (available === null) throw err
        let feed: RelationshipMessageFeedEnvelope
        try {
          feed = await available.list(before)
        } catch {
          throw err
        }
        if (!feed.meta.thread.can_send) throw err
        viaDirect = true
        const t = feed.meta.thread
        return {
          data: feed.data.map(asAssignmentMessage),
          meta: {
            has_more: feed.meta.has_more,
            thread: {
              id: t.id ?? `direct-${creatorOf() ?? 'creator'}`,
              assignment_id: null,
              last_message_at: t.last_message_at,
              unread_count: t.unread_count,
              human_send_blocked: !t.can_send,
              not_told: true,
            },
          },
        }
      }
    },
    send: async (payload) => {
      if (!viaDirect) return direct.send(payload)
      const res = await rel.send(payload)
      return { data: asAssignmentMessage(res.data) }
    },
    markRead: () => (viaDirect ? rel.markRead() : direct.markRead()),
    attachmentInit: (payload) =>
      viaDirect ? rel.attachmentInit(payload) : direct.attachmentInit(payload),
    attachmentComplete: (uploadId) =>
      viaDirect ? rel.attachmentComplete(uploadId) : direct.attachmentComplete(uploadId),
  }
}

export function agencyChatTransport(
  agencyId: string,
  campaignUlid: string,
  assignmentUlid: string,
  /**
   * PL-6.1: the creator's ulid (or a function that reads it when needed); lets the transport fall back to the direct thread while
   * the creator has not been told. Nothing given: the plain assignment thread.
   */
  creatorUlid: string | null | (() => string | null) = null,
): ChatTransport {
  const base = agencyBase(agencyId, campaignUlid, assignmentUlid)
  const direct = plainAgencyChatTransport(base)
  if (creatorUlid === null) return direct
  return withUntoldFallback(
    agencyId,
    typeof creatorUlid === 'function' ? creatorUlid : () => creatorUlid,
    direct,
  )
}

function plainAgencyChatTransport(base: string): ChatTransport {
  return {
    list: (before) => http.get<MessageFeedEnvelope>(listUrl(base, before)),
    send: (payload) => http.post<MessageEnvelope>(base, payload),
    markRead: () => http.post<MessageMarkReadEnvelope>(`${base}/read`),
    attachmentInit: (payload) =>
      http.post<MessageAttachmentInitEnvelope>(`${base}/attachments/init`, payload),
    attachmentComplete: (uploadId) =>
      http.post<MessageAttachmentCompleteEnvelope>(`${base}/attachments/complete`, {
        upload_id: uploadId,
      }),
    edit: (messageId, payload) =>
      http.patch<MessageEnvelope>(`${base}/${encodeURIComponent(messageId)}`, payload),
    remove: (messageId) => http.delete<MessageEnvelope>(`${base}/${encodeURIComponent(messageId)}`),
  }
}

export function creatorChatTransport(assignmentUlid: string): ChatTransport {
  const base = creatorBase(assignmentUlid)
  return {
    list: (before) => http.get<MessageFeedEnvelope>(listUrl(base, before)),
    send: (payload) => http.post<MessageEnvelope>(base, payload),
    markRead: () => http.post<MessageMarkReadEnvelope>(`${base}/read`),
    attachmentInit: (payload) =>
      http.post<MessageAttachmentInitEnvelope>(`${base}/attachments/init`, payload),
    attachmentComplete: (uploadId) =>
      http.post<MessageAttachmentCompleteEnvelope>(`${base}/attachments/complete`, {
        upload_id: uploadId,
      }),
    edit: (messageId, payload) =>
      http.patch<MessageEnvelope>(`${base}/${encodeURIComponent(messageId)}`, payload),
    remove: (messageId) => http.delete<MessageEnvelope>(`${base}/${encodeURIComponent(messageId)}`),
  }
}

export const messagingApi = {
  /** GET …/campaigns/{campaign}/message-threads — the agency Messages-tab roll-up. */
  agencyRollup(agencyId: string, campaignUlid: string): Promise<MessageThreadRollupEnvelope> {
    return http.get<MessageThreadRollupEnvelope>(
      `/agencies/${agencyId}/campaigns/${campaignUlid}/message-threads`,
    )
  },
}
