/**
 * Wire-contract types for the Sprint 11 messaging surfaces.
 *
 * These mirror the backend `MessageResource` + the agency/creator endpoint
 * envelopes VERBATIM (snake_case keys, ISO 8601 + offset timestamps, ULID
 * identifiers) — the same FE↔BE no-re-casing discipline as the other type
 * modules.
 *
 * System-message body text is NEVER on the wire (D-5): the backend exposes the
 * `system_event_key` + the structured primitives, and the SPA renders the
 * localized line client-side.
 */

/** Mirrors `App\Modules\Messaging\Enums\MessageKind`. */
export type MessageKind = 'text' | 'system' | 'attachment_only'

/** Mirrors `App\Modules\Messaging\Enums\MessageSenderRole`. */
export type MessageSenderRole = 'creator' | 'agency_user' | 'brand_user' | 'system' | 'admin'

/** A presented attachment: stored metadata + a freshly-minted signed GET URL. */
export interface MessageAttachment {
  s3_path: string | null
  mime_type: string | null
  name: string | null
  size_bytes: number | null
  view_url: string | null
}

export interface MessageSender {
  name: string
}

export interface MessageAttributes {
  kind: MessageKind
  sender_role: MessageSenderRole
  body: string | null
  attachments: MessageAttachment[]
  system_event_key: string | null
  /** AH-118: structured primitives for a system line (`assignment.offer_edited`: `previous_amount`, `new_amount` in minor units, `currency`); null for every other message. */
  system_event_data: Record<string, unknown> | null
  is_own: boolean
  sender: MessageSender | null
  created_at: string
  /** AH-119 Stage B: when the sender last edited the body; null if never. Optional so older payloads still type. */
  edited_at?: string | null
  /** AH-119 Stage B: a deleted message arrives masked (no body, no attachments). */
  is_deleted?: boolean
}

export interface MessageResource {
  id: string
  type: 'message'
  attributes: MessageAttributes
}

/** The thread meta envelope returned beside each message page. */
export interface MessageThreadMeta {
  id: string
  assignment_id: string | null
  last_message_at: string | null
  unread_count: number
  human_send_blocked: boolean
  /** PL-6.1: set (true) only while the agency reads a creator it accepted but has not told, through the direct thread. Never on the creator's side. */
  not_told?: true
}

export interface MessageFeedEnvelope {
  data: MessageResource[]
  meta: {
    thread: MessageThreadMeta
    has_more: boolean
  }
}

export interface MessageEnvelope {
  data: MessageResource
}

export interface MessageMarkReadEnvelope {
  meta: {
    marked: number
    unread_count: number
  }
}

/** A row in the agency Messages-tab roll-up. */
export interface MessageThreadRollupRow {
  id: string
  type: 'message_thread'
  attributes: {
    assignment_id: string | null
    status: string | null
    /** PL-6.2 (C1): `id` is the creator's ulid, so the thread can fall back to the direct chat while she has not been told. */
    creator: { id?: string | null; display_name: string | null; is_erased?: boolean }
    last_message_at: string | null
    last_message_preview: string | null
    /** AH-119 Stage B: the newest message was deleted (`last_message_preview` is then null). */
    last_message_is_deleted?: boolean
    unread_count: number
  }
}

export interface MessageThreadRollupEnvelope {
  data: MessageThreadRollupRow[]
}

export interface SendMessageAttachment {
  upload_id: string
  mime_type: string
  name: string
  size_bytes: number
}

export interface SendMessagePayload {
  body?: string
  attachments?: SendMessageAttachment[]
}

export interface MessageAttachmentInitPayload {
  mime_type: string
  size_bytes: number
}

export interface MessageAttachmentInitEnvelope {
  data: {
    upload_url: string
    upload_id: string
    storage_path: string
    expires_at: string
    max_bytes: number
  }
}

export interface MessageAttachmentCompleteEnvelope {
  data: {
    storage_path: string
  }
}

// ─────────────────────────────────────────────────────────────────────────────
// AH-010 — Relationship messaging (1:1 connected agency↔creator)
//
// A parallel wire contract to the campaign messaging types above, mirroring the
// backend's mirrored spine (RelationshipMessageResource). Differences from the
// campaign shape: NO `system_event_key` (relationship threads have no system
// messages); a `read_by_counterparty` two-state read tick on own messages (D10);
// and attachments are a discriminated union of `file` | `link` (D4).
// ─────────────────────────────────────────────────────────────────────────────

/** Relationship messages are never system messages; sender is always human. */
export type RelationshipMessageKind = 'text' | 'attachment_only'

export type RelationshipMessageSenderRole = 'creator' | 'agency_user'

/** A stored file attachment + a freshly-minted signed GET URL. */
export interface RelationshipFileAttachment {
  kind: 'file'
  s3_path: string | null
  mime_type: string | null
  name: string | null
  size_bytes: number | null
  view_url: string | null
}

/** A net-new link attachment (http/https only; validated server-side). */
export interface RelationshipLinkAttachment {
  kind: 'link'
  url: string | null
  name: string | null
}

export type RelationshipMessageAttachment = RelationshipFileAttachment | RelationshipLinkAttachment

export interface RelationshipMessageAttributes {
  kind: RelationshipMessageKind
  sender_role: RelationshipMessageSenderRole
  body: string | null
  attachments: RelationshipMessageAttachment[]
  is_own: boolean
  sender: MessageSender | null
  /** D10: whether the counterparty has read this OWN message. Null on incoming. */
  read_by_counterparty: boolean | null
  created_at: string
  /** AH-119 Stage B: when the sender last edited the body; null if never. Optional so older payloads still type. */
  edited_at?: string | null
  /** AH-119 Stage B: a deleted message arrives masked (no body, no attachments). */
  is_deleted?: boolean
}

export interface RelationshipMessageResource {
  id: string
  type: 'relationship_message'
  attributes: RelationshipMessageAttributes
}

/**
 * Why a relationship thread refuses new messages. A DIAGNOSTIC for copy only —
 * never an access decision (the server holds the gate). Present exactly when
 * `can_send` is false.
 */
export type RelationshipThreadClosedReason =
  | 'no_relation'
  | 'relation_ended'
  | 'blacklisted'
  | 'not_connected'
  | 'creator_not_approved'
  | 'not_a_party'

export interface RelationshipThreadMeta {
  /**
   * The thread ULID, or `null` for a TRANSIENT thread (AH-012 D1) — a
   * gate-passing conversation opened but not yet provisioned (no message sent).
   * The row materializes on the first send / attachment-upload.
   */
  id: string | null
  last_message_at: string | null
  unread_count: number
  /**
   * Whether THIS viewer may post right now. History on a relationship thread
   * outlives the relation (D6: readable after blacklist/disconnect), so a
   * readable thread is not necessarily a writable one — render the composer off
   * this flag rather than assuming a loaded feed means an open conversation.
   */
  can_send: boolean
  /** Set when (and only when) `can_send` is false. */
  closed_reason: RelationshipThreadClosedReason | null
  /** PL-6.2 A3: the agency's own read only, and only when true: the creator was accepted on a wave campaign and has not been told. */
  not_told?: true
}

export interface RelationshipMessageFeedEnvelope {
  data: RelationshipMessageResource[]
  meta: {
    thread: RelationshipThreadMeta
    has_more: boolean
  }
}

export interface RelationshipMessageEnvelope {
  data: RelationshipMessageResource
}

/** A link attachment on the way out (the send payload half). */
export interface SendRelationshipLink {
  url: string
  name?: string
}

export interface SendRelationshipMessagePayload {
  body?: string
  attachments?: SendMessageAttachment[]
  links?: SendRelationshipLink[]
}

/** A row in the AGENCY relationship inbox (keyed by the creator). */
export interface AgencyRelationshipThreadRow {
  id: string
  type: 'relationship_thread'
  attributes: {
    creator: {
      id: string | null
      display_name: string | null
      is_erased?: boolean
      avatar_url: string | null
    }
    last_message_at: string | null
    last_message_preview: string | null
    /** AH-119 Stage B: the newest message was deleted (`last_message_preview` is then null). */
    last_message_is_deleted?: boolean
    unread_count: number
  }
}

/** A row in the CREATOR relationship inbox (keyed by the agency). */
export interface CreatorRelationshipThreadRow {
  id: string
  type: 'relationship_thread'
  attributes: {
    agency: {
      id: string | null
      name: string | null
      logo_path: string | null
      logo_url: string | null
    }
    last_message_at: string | null
    last_message_preview: string | null
    /** AH-119 Stage B: the newest message was deleted (`last_message_preview` is then null). */
    last_message_is_deleted?: boolean
    unread_count: number
  }
}

export interface AgencyRelationshipInboxEnvelope {
  data: AgencyRelationshipThreadRow[]
}

export interface CreatorRelationshipInboxEnvelope {
  data: CreatorRelationshipThreadRow[]
}

// ─────────────────────────────────────────────────────────────────────────────
// AH-012 — gate-filtered contact pickers (new-conversation flow)
//
// The set-valued half of the messaging gate: contacts the picker may open a
// conversation with. Only messageable contacts appear (roster + approved +
// non-blacklisted), so picking one can never 403 on the subsequent send.
// ─────────────────────────────────────────────────────────────────────────────

/** A creator the agency may message (agency-side picker row). */
export interface MessageableCreatorRow {
  id: string
  type: 'messageable_creator'
  attributes: {
    display_name: string | null
    /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
    is_erased?: boolean
    avatar_url: string | null
  }
}

/** Paginated envelope for the agency picker (D6: rosters can be large). */
export interface MessageableCreatorsEnvelope {
  data: MessageableCreatorRow[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
  }
}

/** An agency the creator may message (creator-side picker row). */
export interface MessageableAgencyRow {
  id: string
  type: 'messageable_agency'
  attributes: {
    name: string | null
    logo_path: string | null
    logo_url: string | null
  }
}

/** Unpaginated envelope for the creator picker (small list, D6). */
export interface MessageableAgenciesEnvelope {
  data: MessageableAgencyRow[]
}

// ─────────────────────────────────────────────────────────────────────────────
// AH-119 — the unified agency inbox (`GET /agencies/{agency}/message-inbox`)
//
// One list of Direct (relationship) and campaign-assignment conversations. The
// row id is the thread ULID; the creator id is what the Direct thread route
// takes, the assignment id (with the campaign id) what the assignment route takes.
// ─────────────────────────────────────────────────────────────────────────────

/** Mirrors `App\Modules\Brands\Enums\BrandColor`: the palette keys a brand may carry. */
export type BrandColorKey =
  | 'violet'
  | 'green'
  | 'amber'
  | 'blue'
  | 'pink'
  | 'teal'
  | 'red'
  | 'slate'

export interface MessageInboxRow {
  id: string
  type: 'relationship_thread' | 'assignment_thread'
  attributes: {
    creator: {
      id: string | null
      display_name: string | null
      is_erased?: boolean
      avatar_url: string | null
    }
    brand: { id: string; name: string; color: BrandColorKey | null } | null
    campaign: { id: string; name: string } | null
    assignment_id: string | null
    last_message_at: string | null
    preview: string | null
    preview_kind: 'text' | 'attachment' | 'deleted'
    unread_count: number
    owner: { id: string; name: string } | null
  }
}

export interface MessageInboxFacets {
  brands: Array<{
    id: string
    name: string
    color: BrandColorKey | null
    unread_threads: number
  }>
  campaigns: Array<{
    id: string
    name: string
    brand_id: string | null
    unread_threads: number
  }>
}

export interface MessageInboxResponse {
  data: MessageInboxRow[]
  meta: {
    unread_threads_total: number
    facets: MessageInboxFacets
    next_cursor: string | null
  }
}

export interface MessageInboxParams {
  brand?: string[]
  campaign?: string[]
  unread?: boolean
  owner?: 'me' | 'all'
  /** Only the Direct (relationship) threads. */
  direct?: boolean
  cursor?: string | null
  perPage?: number
}

// ─────────────────────────────────────────────────────────────────────────────
// AH-119 Stage B — edit, delete and search
// ─────────────────────────────────────────────────────────────────────────────

/** PATCH …/messages/{message} body: the new text (1 to 5000 characters). */
export interface EditMessagePayload {
  body: string
}

/**
 * One hit of `GET /agencies/{agency}/message-search`. `id` and `type` are the THREAD's (the
 * inbox row's, so the page opens it the same way); every attribute of the inbox row is present
 * too, plus the message that matched. `message_ulid` is the unique list key.
 */
export interface MessageSearchResult {
  id: string
  type: MessageInboxRow['type']
  attributes: MessageInboxRow['attributes'] & {
    message_ulid: string
    /** Plain text (no markup), up to 160 characters around the first match. */
    snippet: string
    sent_at: string
    sender_role: 'creator' | 'agency_user'
    /** Q5: the sender's account is erased; label them with the anonymised creator label. */
    sender_is_erased: boolean
    /** Per viewer: the signed-in member wrote the matching message ("You" in the results). */
    is_own: boolean
  }
}

export interface MessageSearchResponse {
  data: MessageSearchResult[]
  meta: { next_cursor: string | null; per_page: number }
}

// ─────────────────────────────────────────────────────────────────────────────
// AH-115 L4 — the creator unified inbox and search (flag `messages_v2_creator_inbox_enabled`)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * One thread of `GET /creators/me/message-inbox`. `id` is the THREAD's ULID. A relationship thread
 * is tagged "Direct" (no brand or campaign); an assignment thread carries its brand and campaign
 * ("Brand · Campaign") and the assignment ULID the row links to.
 */
export interface CreatorInboxRow {
  id: string
  type: 'relationship_thread' | 'assignment_thread'
  attributes: {
    agency: { id: string | null; name: string | null; logo_url: string | null }
    brand: { id: string; name: string } | null
    campaign: { id: string; name: string } | null
    assignment_id: string | null
    last_message_at: string | null
    preview: string | null
    preview_kind: 'text' | 'attachment' | 'deleted'
    unread_count: number
  }
}

export interface CreatorInboxResponse {
  data: CreatorInboxRow[]
  meta: { unread_threads_total: number; next_cursor: string | null }
}

/** One hit of `GET /creators/me/message-search`: the inbox row plus the message that matched. */
export interface CreatorInboxSearchResult {
  id: string
  type: CreatorInboxRow['type']
  attributes: CreatorInboxRow['attributes'] & {
    message_ulid: string
    /** Plain text (no markup), up to 160 characters around the first match. */
    snippet: string
    sent_at: string
    sender_role: 'creator' | 'agency_user' | 'brand_user' | 'admin' | 'system'
    /** The signed-in creator wrote the matching message ("You" in the results). */
    is_own: boolean
  }
}

export interface CreatorInboxSearchResponse {
  data: CreatorInboxSearchResult[]
  meta: { next_cursor: string | null; per_page: number }
}
