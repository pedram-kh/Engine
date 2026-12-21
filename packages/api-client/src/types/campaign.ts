/**
 * Wire-contract types for the campaigns surfaces (Sprint 8 Chunk 1). These
 * mirror the backend JSON:API-flavoured resource shapes verbatim (snake_case,
 * ISO 8601 dates, ULID identifiers, money as integer minor units).
 *
 * Conventions follow `packages/api-client/src/types/agency.ts`.
 */

import type { BrandColorKey } from './messaging'
import type { WaveCreatorHandoff } from './handoff'

// ---------------------------------------------------------------------------
// Enums (mirror App\Modules\Campaigns\Enums\*)
// ---------------------------------------------------------------------------

/** Mirror of `CampaignStatus` — a settable CRUD field (no state machine). */
export type CampaignStatus = 'draft' | 'active' | 'paused' | 'completed' | 'cancelled'

/** Mirror of `CampaignObjective`. */
export type CampaignObjective = 'awareness' | 'engagement' | 'conversion' | 'ugc' | 'launch'

/**
 * Mirror of `AssignmentStatus` — the 16-state campaign-assignment graph driven
 * by the backend `CampaignAssignmentStateMachine`. Terminal: declined,
 * rejected, payment_released, cancelled. Sprint 9 Chunk 2 adds the dedicated
 * `rejected` terminal (the agency rejects a submitted draft). The
 * verification-resolution chunk adds the non-terminal `manually_verified` —
 * the agency's manual override of a FAILED auto-verification (`posted →
 * manually_verified`), payment-eligible alongside `live_verified`.
 *
 * AH-069 (D3/D4) adds the TERMINAL `completed_on_approval` — reached only from
 * `approved`, and only on a campaign whose `creator_posts_content` is false. It
 * means the work is delivered and the assignment is over; it does NOT mean
 * anything was posted or verified, and no creator-facing copy may imply either.
 */
export type AssignmentStatus =
  | 'invited'
  | 'declined'
  | 'countered'
  | 'accepted'
  | 'contracted'
  | 'producing'
  | 'draft_submitted'
  | 'revision_requested'
  | 'approved'
  | 'rejected'
  | 'completed_on_approval'
  | 'posted'
  | 'live_verified'
  | 'manually_verified'
  | 'payment_held'
  | 'payment_released'
  | 'cancelled'

// ---------------------------------------------------------------------------
// Campaign brief (structured jsonb blob — NOT normalized tables)
// ---------------------------------------------------------------------------

export interface CampaignBrief {
  deliverables?: string[]
  dos?: string[]
  donts?: string[]
  hashtags?: string[]
  mentions?: string[]
  links?: string[]
  usage_rights?: string | null
  attachments?: string[]
}

// ---------------------------------------------------------------------------
// Campaign resource
// ---------------------------------------------------------------------------

/**
 * PL-1.2 — what kind of campaign this is. Set on create, never changed. `for_wave` belongs to a wave and uses the
 * nine-column wave board; every campaign that existed before PL-1.2 is `normal`.
 */
export type CampaignType = 'normal' | 'for_wave'

/** PL-1.2 (P4): a campaign's wave, present on show, create and update only while `features.waves` is on. */
export interface CampaignWaveRelationship {
  data: {
    id: string
    type: 'waves'
    attributes: {
      name: string
      /** A plain `Y-m-d` date. */
      go_live_on: string
      status: string
      /** True while a card of this campaign sits in a working column: the link cannot change. */
      link_locked: boolean
    }
  }
}

export interface CampaignAttributes {
  /** PL-1.2. Always present. Absent only in payloads that predate it, which read as `normal`. */
  campaign_type?: CampaignType
  name: string
  description: string | null
  objective: CampaignObjective
  status: CampaignStatus
  /** Integer minor units (e.g. cents). The client formats with the currency. */
  budget_minor_units: number | null
  budget_currency: string | null
  starts_at: string | null
  ends_at: string | null
  posting_window_starts_at: string | null
  posting_window_ends_at: string | null
  brief: CampaignBrief | null
  target_creator_count: number | null
  requires_per_campaign_contract: boolean
  /**
   * The posting posture (AH-069, D1). `true` — the shipped lifecycle — means the
   * creator posts the deliverable, so an approved draft is followed by
   * posted → verified. `false` means the campaign hands off at approval:
   * approving a draft completes the assignment
   * (`approved → completed_on_approval`), the creator never sees a post form,
   * and the board does not render its Posted column.
   *
   * Reads in the POSITIVE direction of its label ("Deliverables are posted by
   * creators") — no reader has to invert it. The DB default is `true` (the
   * safety floor: anything created without naming the field keeps today's
   * behaviour); the create FORM pre-sets it to `false` (the product default) and
   * always sends it explicitly.
   */
  creator_posts_content: boolean
  is_marketplace_visible: boolean
  /**
   * Jobs board (AH-054). The agency's stored INTENT, not "currently visible":
   * a completed/cancelled campaign keeps this flag while showing nowhere (D5,
   * enforced server-side by `Campaign::scopeListedOnJobsBoard`). Distinct from
   * `is_marketplace_visible`, which is reserved for the P3 public marketplace.
   */
  listed_on_jobs_board: boolean
  /** Free text, e.g. "4 weeks". Agency-authored, untranslated. */
  listing_duration: string | null
  /** Display-only fee copy, e.g. "€300 per video" — the binding offer is per-assignment. */
  listing_fee: string | null
  /** EU language codes (the campaign's production languages). */
  listing_languages: string[] | null
  /** ISO-3166-1 alpha-2, uppercase. */
  listing_regions: string[] | null
  /**
   * AH-118: when true, only creators whose profile country is in
   * `listing_regions` can apply (they still see the job). The STORED value;
   * the server only enforces it while `campaign_region_restriction_enabled`.
   */
  restrict_to_listing_regions: boolean
  /**
   * AH-120: the last day (UTC, `Y-m-d`, inclusive) creators selected on this
   * campaign cannot apply to the listed brands. Null: the block ends when the
   * creator's work completes. Always present.
   */
  exclusivity_ends_on: string | null
  /**
   * AH-120: ULIDs of the brands this campaign blocks. Present on show, create
   * and update ONLY; the campaign LIST omits it (never a wrong empty array).
   */
  exclusive_brand_ids?: string[]
  /** AH-120: the same brands for display, same presence rule. An archived brand stays blocked. */
  exclusive_brands?: ExclusiveBrand[]
  listing_examples_url: string | null
  published_at: string | null
  completed_at: string | null
  /** withCount('assignments') — number of creators engaged; null in some lists. */
  assignment_count: number | null
  created_at: string
  updated_at: string
}

export interface CampaignResource {
  id: string
  type: 'campaigns'
  attributes: CampaignAttributes
  relationships: {
    brand: {
      data: {
        id: string
        type: 'brands'
        name: string
        /** AH-119: the brand's palette key, when set. */
        color?: BrandColorKey | null
      }
    }
    agency: {
      data: {
        id: string
        type: 'agencies'
      }
    }
    /** PL-1.2: absent with `waves_enabled` OFF; `null` = loaded, no wave. */
    wave?: CampaignWaveRelationship | null
  }
}

export interface CampaignEnvelope {
  data: CampaignResource
}

/**
 * Hand-rolled `{data, meta}` list envelope (mirrors the roster/discovery shape,
 * NOT the standard Laravel `PaginatedCollection`).
 */
export interface CampaignListResponse {
  data: CampaignResource[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
    /**
     * Campaigns per status for the whole agency (AH-116), zero-filled for every
     * status. It ignores the `status` filter on purpose, so the status tabs keep
     * their numbers while one is selected; it honours `brand` and the date range.
     * Optional: an API that predates it omits the key and the UI draws no counts.
     */
    status_counts?: Record<CampaignStatus, number>
  }
}

export interface CampaignListParams {
  /** Brand ULID. */
  brand?: string
  status?: CampaignStatus | 'all'
  /** `'YYYY-MM-DD'` — campaigns whose starts_at is on/after this date. */
  starts_from?: string
  /** `'YYYY-MM-DD'` — campaigns whose starts_at is on/before this date. */
  starts_to?: string
  page?: number
  per_page?: number
}

export interface CreateCampaignPayload {
  /**
   * PL-1.2. Create only, and only with `waves_enabled` ON (otherwise 422 `campaign.wave_type_disabled`). Omit for a
   * normal campaign. `for_wave` forces `creator_posts_content: false`.
   */
  campaign_type?: CampaignType
  /** Brand ULID — must belong to the path agency. */
  brand_id: string
  name: string
  description?: string | null
  /**
   * Optional at the edge (campaign-form simplification, D-1): the simplified
   * form omits it and the server defaults to `ugc`. An explicit valid value is
   * still honored — the contract only relaxes.
   */
  objective?: CampaignObjective
  budget_minor_units: number
  budget_currency: string
  starts_at?: string | null
  ends_at?: string | null
  posting_window_starts_at?: string | null
  posting_window_ends_at?: string | null
  target_creator_count?: number | null
  requires_per_campaign_contract?: boolean
  /**
   * Accepted on create (AH-069, D1) — unlike `listed_on_jobs_board`, this
   * describes how the campaign RUNS, not whether it is advertised. Optional at
   * the edge: omit it and the server applies the `true` safety floor. The create
   * form always sends it.
   */
  creator_posts_content?: boolean
  brief?: CampaignBrief | null

  /**
   * Jobs-board listing copy (AH-054, D2). Optional everywhere — the toggle,
   * not the fields, is what demands completeness. `listed_on_jobs_board` is
   * deliberately absent from the create payload: the API refuses to list on
   * create (D4), so offering it here would be a lie.
   */
  listing_duration?: string | null
  listing_fee?: string | null
  listing_languages?: string[] | null
  listing_regions?: string[] | null
  /**
   * AH-118. Sending `true` while `campaign_region_restriction_enabled` is OFF is
   * a 422 `campaign.region_restriction_disabled`; with the switch ON the regions
   * must be non-empty (422 on `listing_regions`).
   */
  restrict_to_listing_regions?: boolean
  /**
   * AH-120. Setting a non-empty list or a date while `campaign_brand_exclusivity_enabled`
   * is OFF is a 422 `campaign.brand_exclusivity_disabled`; clearing is always allowed and an
   * omitted field is untouched. Max 50 brands of this agency, never the campaign's own brand;
   * an archived brand cannot be added (one already listed stays).
   */
  exclusive_brand_ids?: string[]
  /** AH-120. `Y-m-d`, today or later (UTC) when it changes; null clears. */
  exclusivity_ends_on?: string | null
  listing_examples_url?: string | null
}

/** AH-120: a blocked brand as the campaign detail shows it. */
export interface ExclusiveBrand {
  id: string
  name: string
  is_archived: boolean
}

/**
 * PATCH — the Settings edit. Partial; `brand_id` is NOT editable.
 *
 * `listed_on_jobs_board` lives only here (D4 — listing is an edit-time act).
 * Sending `true` requires the D3 floor (description + duration + fee + at
 * least one language and region) to hold on the MERGED state, or the API
 * answers 422 naming each missing field.
 */
export type UpdateCampaignPayload = Partial<Omit<CreateCampaignPayload, 'brand_id'>> & {
  status?: CampaignStatus
  listed_on_jobs_board?: boolean
}

// ---------------------------------------------------------------------------
// Campaign attachments from the Files library, chunk B (AH-092)
// ---------------------------------------------------------------------------

/**
 * The agency-side Attachments tab row. `id` is the underlying `AgencyFile`'s
 * OWN ulid (there is no ulid on the join row itself — see the backend
 * `CampaignAttachment` model's docblock) — it is also the exact path segment
 * the toggle/detach endpoints address, so a row can act on itself with no
 * second lookup.
 *
 * `download_url` reuses the AH-091 signer verbatim (Q2, the plan's resolved
 * disagreement): unlike the Jobs Board card, a campaign's own attachment list
 * is small and bounded, so minting per row here costs nothing the agency
 * member couldn't already get from the library's own `show()`.
 */
export interface CampaignAttachmentAttributes {
  original_filename: string
  mime_type: string
  size_bytes: number
  visible_to_creators: boolean
  /** A FRESH short-lived signed GET, minted per response. Null on a non-S3 disk. */
  download_url: string | null
  attached_at: string
}

export interface CampaignAttachmentAttachedByRelationship {
  data: {
    id: string
    type: 'users'
    attributes: { name: string }
  }
}

export interface CampaignAttachmentResource {
  id: string
  type: 'campaign_attachments'
  attributes: CampaignAttachmentAttributes
  relationships: {
    /** Null when the attaching user account was later deleted (nullOnDelete). */
    attached_by: CampaignAttachmentAttachedByRelationship | null
  }
}

/** GET …/campaigns/{campaign}/attachments — unpaginated; the list is small and bounded. */
export interface CampaignAttachmentListResponse {
  data: CampaignAttachmentResource[]
}

/**
 * POST …/campaigns/{campaign}/attachments. Idempotent: attaching an
 * already-attached file 200s without re-applying `visible_to_creators` to
 * the existing row (attach and toggle are different write intents) —
 * omitting it defaults to the column's own `false`.
 */
export interface AttachCampaignFilePayload {
  /** The AgencyFile's own ulid. */
  agency_file_id: string
  visible_to_creators?: boolean
}

/** PATCH …/campaigns/{campaign}/attachments/{file} — the only writable field. */
export interface UpdateCampaignAttachmentPayload {
  visible_to_creators: boolean
}

// ---------------------------------------------------------------------------
// Campaign assignment (read-only Creators tab — Chunk 1)
// ---------------------------------------------------------------------------

/**
 * The one optional offer attachment stamped on an assignment at invite time
 * (invite-offer-details batch). `url` is a short-lived signed GET minted
 * inside the emitting surface's authz; null on a non-S3 disk (tests).
 */
export interface AssignmentOfferAttachment {
  name: string | null
  mime_type: string | null
  size_bytes: number | null
  url: string | null
}

/** Mirrors `App\Modules\Campaigns\Enums\OfferLockReason` (AH-118). */
export type OfferEditLockReason =
  | 'feature_disabled'
  | 'payment'
  | 'contract_signed'
  | 'contract_pending'
  | 'status'

/** PATCH `…/assignments/{assignment}/offer` (AH-118). The currency is never sent. */
export interface EditAssignmentOfferPayload {
  agreed_fee_minor_units: number
}

export interface CampaignAssignmentResource {
  id: string
  type: 'campaign_assignments'
  attributes: {
    status: AssignmentStatus
    agreed_fee_minor_units: number | null
    agreed_fee_currency: string | null
    /** Free-text unit the fee applies to ("per script"). Agency-authored. */
    fee_per?: string | null
    /** Free-text expectations from the agency, set at invite time. */
    offer_description?: string | null
    offer_attachment?: AssignmentOfferAttachment | null
    countered_fee_minor_units: number | null
    countered_fee_currency: string | null
    /**
     * True once this row has been declined then re-offered (re-offer-after-
     * decline chunk) — drives the Creators-tab "declined, then re-invited"
     * history tag, which persists after the status flips back to `invited`.
     * Optional for back-compat with older payloads.
     */
    previously_declined?: boolean
    /** PL-6.1: present (true) only when the assignment ended as "not selected" on a wave campaign. */
    not_selected?: true
    /** PL-6.2: present (true) only when the creator declined after the brief was sent: "Declined", never "Cancelled". */
    declined_by_creator?: true
    /** PL-6.2: present (true) only while a sent, not declined brief exists: the agency's chip reads "Confirmed". */
    brief_sent?: true
    invited_at: string | null
    responded_at: string | null
    posting_due_at: string | null
    /**
     * The latest posted-content row's verification status (verification-
     * resolution chunk, D-7) — drives the `posted`+failed row action. Null when
     * the assignment has no posted content (or the relation was not loaded).
     */
    verification_status: PostedContentVerificationStatus | null
    /**
     * True when a per-campaign contract is awaiting the creator's acceptance
     * (contract-issue visibility fix). Lets the Creators tab show "Contract
     * sent — awaiting creator" instead of re-offering "Issue contract" while
     * the assignment is still `accepted`. Null when the `sentContract` relation
     * was not loaded.
     */
    has_pending_contract: boolean | null
    /** AH-118: server-computed. True when the offer amount can no longer be edited. */
    offer_edit_locked?: boolean
    /** AH-118: why it is locked (`null` when editable). */
    offer_edit_lock_reason?: OfferEditLockReason | null
    creator: {
      id: string
      display_name: string | null
      /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
      is_erased?: boolean
      /** Short-lived signed GET, minted per-emission (AH-080). Optional for
       *  back-compat with call sites whose eager-load doesn't select it
       *  (single-object mutation responses — see `CampaignAssignmentResource.php`). */
      avatar_url?: string | null
    } | null
  }
}

export interface CampaignAssignmentListResponse {
  data: CampaignAssignmentResource[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
    /**
     * The per-campaign manual-contract flag (`per_campaign_contract_enabled`) —
     * gates the agency "proceed without a contract" action on the Creators tab
     * (contract-gate-decouple chunk, D-7). Optional for back-compat.
     */
    per_campaign_contract_enabled?: boolean
  }
}

// ---------------------------------------------------------------------------
// Agency invite (Chunk 2) — the two-tier gate
// ---------------------------------------------------------------------------

/** POST a single invite under a campaign (D-3). */
export interface InviteAssignmentPayload {
  /** The creator's PUBLIC ULID. */
  creator_id: string
  /** Positive integer in minor units (D-8). */
  agreed_fee_minor_units: number
  /** ISO-4217; must match the campaign currency when set (D-8). */
  agreed_fee_currency: string
  /** Free-text unit the fee applies to ("per script"). Optional. */
  fee_per?: string | null
  /** Free-text expectations from the agency. Optional. */
  offer_description?: string | null
  /**
   * The one optional offer attachment — uploaded via the presigned
   * init/complete pair first; `upload_id` is the storage path returned by
   * complete. The bulk loop carries the same block on every invite.
   */
  attachment?: {
    upload_id: string
    name: string
    mime_type: string
    size_bytes: number
  } | null
  deliverables?: string[] | null
  posting_due_at?: string | null
  /**
   * The soft-warn protocol flag (D-2): re-submit with `true` to proceed past a
   * hard AVAILABILITY conflict (a 409). No bearing on the blacklist 422.
   */
  acknowledged?: boolean
}

/** POST the agency re-offer after a counter (D-7) — verb on an existing row. */
export interface ReinviteAssignmentPayload {
  agreed_fee_minor_units: number
  agreed_fee_currency: string
}

/** One overlapping hard-availability occurrence in a 409 conflict payload. */
export interface AssignmentAvailabilityConflict {
  starts_at: string
  ends_at: string
  reason: string | null
}

/**
 * The 409 body returned when a hard availability conflict is detected (D-2 —
 * the SOFT WARN tier). Distinct from the blacklist 422 (the HARD BLOCK tier):
 * `meta.code === 'assignment.availability_conflict'`.
 */
export interface AssignmentAvailabilityConflictResponse {
  message: string
  meta: { code: 'assignment.availability_conflict' }
  conflict: {
    creator_id: string
    conflicts: AssignmentAvailabilityConflict[]
  }
}

// ---------------------------------------------------------------------------
// Creator-self assignments (Chunk 2, D-9) — creators/me/assignments
// ---------------------------------------------------------------------------

export interface CreatorAssignmentResource {
  id: string
  type: 'campaign_assignment'
  attributes: {
    status: AssignmentStatus
    agreed_fee_minor_units: number | null
    agreed_fee_currency: string | null
    /** Invite-offer context (invite-offer-details batch). */
    fee_per?: string | null
    offer_description?: string | null
    offer_attachment?: AssignmentOfferAttachment | null
    countered_fee_minor_units: number | null
    countered_fee_currency: string | null
    deliverables: string[] | null
    posting_due_at: string | null
    invited_at: string | null
    /**
     * PL-6.1: present ONLY on a for-a-wave campaign (all five flags on). `wave_status` is the
     * word to show: invited, candidate, not_selected or declined. `status` is then never
     * `contracted`. `not_selected_note` is the agency's optional personal note, plain text,
     * only on a not-selected row. A normal campaign's row has none of the three keys.
     */
    wave_wording?: true
    wave_status?: 'invited' | 'candidate' | 'confirmed' | 'not_selected' | 'declined'
    not_selected_note?: string | null
    /** PL-6.2: present (true) only on a wave row whose `wave_status` is `confirmed`: the agency sent the brief. */
    has_brief?: true
    campaign: {
      id: string
      name: string
      /**
       * The campaign's lifecycle state, raw (AH-107). Display only: nothing is
       * gated on it server-side (Q2). Optional because an older backend omits it;
       * the client treats absent as "show nothing".
       */
      status?: CampaignStatus
      posting_window_starts_at: string | null
      posting_window_ends_at: string | null
      brand_name: string | null
    } | null
  }
}

export interface CreatorAssignmentListResponse {
  data: CreatorAssignmentResource[]
}

/** The `{data, meta:{code}}` envelope returned by accept/decline/counter. */
export interface CreatorAssignmentActionResponse {
  data: {
    type: 'campaign_assignment'
    id: string
    attributes: { status: AssignmentStatus }
  }
  meta: { code: string }
}

export interface CounterAssignmentPayload {
  countered_fee_minor_units: number
  countered_fee_currency: string
}

// ---------------------------------------------------------------------------
// Creator submission surface (Sprint 9 Chunk 1) — drafts + media + posted
// ---------------------------------------------------------------------------

/** Mirror of `DraftReviewStatus`. Chunk 1 only ever reads `pending`. */
export type DraftReviewStatus = 'pending' | 'approved' | 'rejected' | 'revision_requested'

/** Mirror of `PostedContentVerificationStatus`. Chunk 1 only reads `pending`. */
export type PostedContentVerificationStatus = 'pending' | 'verified' | 'not_found' | 'mismatch'

/** One media attachment on a draft, as returned by `CampaignDraftResource`. */
export interface DraftMediaAttachment {
  s3_path: string | null
  mime_type: string | null
  kind: string | null
  thumbnail_path: string | null
  duration_seconds: number | null
  /** Presigned GET URL (null in tests / non-S3 disks). */
  view_url: string | null
  thumbnail_view_url: string | null
}

/** An external reference link on a draft (draft-composer facelift). */
export interface DraftLink {
  url: string
  name?: string | null
}

/**
 * The narrow CREATOR-facing shape of a campaign attachment (chunk B, AH-092,
 * D4) — `{filename, mime_type, size_bytes, url}` only, never
 * `visible_to_creators` (a creator only ever receives rows that already
 * passed the flag) and never an `attached_by` actor. Shared verbatim by BOTH
 * consuming surfaces (assignment detail + Jobs Board detail) — one type, so
 * the two cannot render the field differently. `url` is a fresh signed GET;
 * null on a non-S3 disk (tests / local dev).
 */
export interface CreatorCampaignAttachment {
  filename: string
  mime_type: string
  size_bytes: number
  url: string | null
}

/** One `campaign_drafts` row (a single submission version). */
export interface CampaignDraftResource {
  id: string
  type: 'campaign_draft'
  attributes: {
    version: number
    submitted_at: string | null
    caption: string | null
    hashtags: string[] | null
    mentions: string[] | null
    media: DraftMediaAttachment[]
    /** External reference links (url + optional name), unsigned. */
    links?: DraftLink[] | null
    review_status: DraftReviewStatus
    reviewed_at: string | null
    review_feedback: string | null
  }
}

/** One `campaign_posted_content` row (the self-reported post). */
export interface CampaignPostedContentResource {
  id: string
  type: 'campaign_posted_content'
  attributes: {
    platform: string
    post_url: string
    platform_post_id: string | null
    posted_at: string | null
    verified_at: string | null
    verification_status: PostedContentVerificationStatus
  }
}

/** The per-assignment detail payload the creator detail route consumes (D-9). */
export interface CreatorAssignmentDetailResource {
  id: string
  type: 'campaign_assignment'
  attributes: {
    status: AssignmentStatus
    agreed_fee_minor_units: number | null
    agreed_fee_currency: string | null
    /** Invite-offer context (invite-offer-details batch). */
    fee_per?: string | null
    offer_description?: string | null
    offer_attachment?: AssignmentOfferAttachment | null
    countered_fee_minor_units: number | null
    countered_fee_currency: string | null
    deliverables: string[] | null
    /** PL-6.1: wave campaigns only; see CreatorAssignmentResource. */
    wave_wording?: true
    wave_status?: 'invited' | 'candidate' | 'confirmed' | 'not_selected' | 'declined'
    not_selected_note?: string | null
    /** PL-6.2: present (true) only on a wave row whose `wave_status` is `confirmed`: the agency sent the brief. */
    has_brief?: true
    /**
     * Campaign attachments from the Files library, chunk B (AH-092, D4). The
     * campaign's creator-visible Files-library documents. Always an array
     * (`[]` when nothing qualifies) — never omitted, never on the flat
     * `GET creators/me/assignments` list.
     */
    attachments: CreatorCampaignAttachment[]
    posting_due_at: string | null
    invited_at: string | null
    submitted_draft_at: string | null
    approved_at: string | null
    posted_at: string | null
    campaign: {
      id: string
      name: string
      /**
       * The campaign's lifecycle state, raw (AH-107). Display only: nothing is
       * gated on it server-side (Q2). Optional because an older backend omits it;
       * the client treats absent as "show nothing".
       */
      status?: CampaignStatus
      /** The campaign's own description — closes the AH-032 gap (AH-097). */
      description: string | null
      posting_window_starts_at: string | null
      posting_window_ends_at: string | null
      brand_name: string | null
    } | null
  }
  relationships: {
    drafts: CampaignDraftResource[]
    posted_content: CampaignPostedContentResource[]
    contract: ContractResource | null
  }
}

/** A per-campaign contract row (contract-bridge chunk). */
export interface ContractResource {
  id: string
  type: 'contract'
  attributes: {
    kind: string
    title: string
    body_markdown: string | null
    status: string
    sent_at: string | null
    signed_at: string | null
    view_url: string | null
  }
}

export interface CreatorAssignmentDetailResponse {
  data: CreatorAssignmentDetailResource
  meta?: {
    /**
     * The per-campaign manual-contract flag (`per_campaign_contract_enabled`) —
     * NOT the e-sign vendor flag. Reflects whether the per-campaign contract
     * flow (attach / accept) is available on this instance (D-5 key rename).
     */
    per_campaign_contract_enabled: boolean
    /**
     * Whether THIS campaign requires a per-campaign contract (toggle-off-flow
     * chunk, D3). The creator copy consults this so an OFF campaign never shows
     * "the agency will send a contract". Optional for back-compat.
     */
    requires_per_campaign_contract?: boolean
    /**
     * Whether THIS campaign asks its creators to post the deliverable
     * (AH-069, D7). `false` means the campaign hands off at approval — no post
     * form, no verification, and an approved draft is the end of the work.
     *
     * Optional for back-compat, and the fallback when absent is `true`: showing
     * the post step and letting the server refuse is safer than hiding a step a
     * posting campaign genuinely needs.
     */
    creator_posts_content?: boolean
  }
}

// ---------------------------------------------------------------------------
// Agency review surface (Sprint 9 Chunk 2) — the review drawer + 3 actions
// ---------------------------------------------------------------------------

/** The agency-side per-assignment detail the review drawer consumes (D-7). */
export interface AgencyAssignmentDetailResource {
  id: string
  type: 'campaign_assignment'
  attributes: {
    status: AssignmentStatus
    agreed_fee_minor_units: number | null
    agreed_fee_currency: string | null
    /** AH-118: same verdict as the list payload. */
    offer_edit_locked?: boolean
    offer_edit_lock_reason?: OfferEditLockReason | null
    /** Invite-offer context (board-drawer detail facelift). */
    fee_per?: string | null
    offer_description?: string | null
    offer_attachment?: {
      name: string | null
      mime_type: string | null
      size_bytes: number | null
      url: string | null
    } | null
    invited_at?: string | null
    posting_due_at: string | null
    submitted_draft_at: string | null
    approved_at: string | null
    posted_at: string | null
    verified_live_at: string | null
    creator: {
      id: string
      display_name: string | null
      /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
      is_erased?: boolean
    } | null
    campaign: {
      id: string
      name: string
      brand_name: string | null
    } | null
    /** PL-6.2 F3: on a wave campaign with the hand-off on only: the wave status and the brief node (the drawer's Detail tab). */
    wave_handoff?: {
      wave_status: 'shortlisted' | 'contacted' | 'confirmed' | 'declined'
      handoff: WaveCreatorHandoff
      /** Where the footage review of this creator lives: the drawer's "Review footage" opens it. */
      review?: { wave: string; brand: string; slot: string }
    }
  }
  relationships: {
    drafts: CampaignDraftResource[]
    posted_content: CampaignPostedContentResource[]
  }
}

export interface AgencyAssignmentDetailResponse {
  data: AgencyAssignmentDetailResource
}

/** POST `…/approve` — no body (the approval carries no feedback, D-5). */
export type ApproveDraftPayload = Record<string, never>

/** POST `…/request-revision` — feedback REQUIRED (D-5). */
export interface RequestRevisionPayload {
  review_feedback: string
}

/** POST `…/reject` — the rejection reason REQUIRED (D-5); terminal (D-1). */
export interface RejectDraftPayload {
  review_feedback: string
}

/** The `{data, meta:{code}}` envelope returned by the three review actions. */
export interface ReviewActionResponse {
  data: CampaignDraftResource
  meta: { code: string }
}

// ---------------------------------------------------------------------------
// Agency campaign-wide draft list (Drafts tab) — summary rows, no signed media
// ---------------------------------------------------------------------------

/** One flat draft version row for the campaign-wide Drafts tab list. */
export interface CampaignDraftListItemResource {
  id: string
  type: 'campaign_draft_list_item'
  attributes: {
    version: number
    review_status: DraftReviewStatus
    submitted_at: string | null
    review_feedback: string | null
    assignment: {
      id: string
      status: AssignmentStatus
      /**
       * The LATEST posted-content row's verification status (D-7 mirror) —
       * drives the Drafts-tab failure-resolution row action. null/absent =
       * no action.
       */
      verification_status?: PostedContentVerificationStatus | null
      creator: {
        id: string
        display_name: string | null
        /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
        is_erased?: boolean
      } | null
    } | null
  }
}

export interface CampaignDraftListParams {
  review_status?: DraftReviewStatus
  page?: number
  per_page?: number
}

export interface CampaignDraftListResponse {
  data: CampaignDraftListItemResource[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
  }
}

// ---------------------------------------------------------------------------
// Agency verification-failure resolution — the 3 actions on a posted+failed
// assignment (verification-resolution chunk, D-4/D-5/D-6).
// ---------------------------------------------------------------------------

/** POST `…/manually-verify` — the override reason is REQUIRED (D-4). */
export interface ManuallyVerifyPayload {
  reason: string
}

/** POST `…/request-resubmit-fresh` — `posted → approved`; feedback optional (D-5). */
export interface RequestResubmitFreshPayload {
  feedback?: string | null
}

/** POST `…/request-resubmit-in-place` — a nudge, no transition; feedback optional (D-6). */
export interface RequestResubmitInPlacePayload {
  feedback?: string | null
}

/**
 * The `{data}` envelope returned by the three resolution actions — the updated
 * agency-side assignment row (mirrors the Creators-tab resource shape).
 */
export interface ResolutionActionResponse {
  data: CampaignAssignmentResource
}

/** One media item submitted with a draft (the SPA builds this post-upload). */
export interface DraftMediaInput {
  s3_path: string
  mime_type: string
  kind: 'image' | 'video'
  thumbnail_path?: string | null
  duration_seconds?: number | null
}

export interface SubmitDraftPayload {
  caption?: string | null
  hashtags?: string[] | null
  mentions?: string[] | null
  media: DraftMediaInput[]
  /** External reference links (draft-composer facelift). */
  links?: DraftLink[] | null
}

export interface CreatorDraftSubmitResponse {
  data: CampaignDraftResource
  meta: { code: string }
}

export interface SubmitPostedContentPayload {
  platform: string
  post_url: string
}

/**
 * PATCH `…/posted-content` — the creator edits the post URL IN PLACE after a
 * failed auto-verification (verification-resolution chunk, ACT3/D-6). Resets
 * verification to `pending` + re-arms the verify job; no state transition.
 */
export interface UpdatePostedContentPayload {
  post_url: string
  platform?: string
}

export interface CreatorPostedContentResponse {
  data: CampaignPostedContentResource
  meta: { code: string }
}

export interface DraftMediaInitPayload {
  mime_type: string
  declared_bytes: number
}

export interface DraftMediaInitResponse {
  data: {
    upload_url: string
    upload_id: string
    storage_path: string
    expires_at: string
    max_bytes: number
  }
}

export interface DraftMediaCompletePayload {
  upload_id: string
}

export interface DraftMediaCompleteResponse {
  data: { storage_path: string }
}

// ---------------------------------------------------------------------------
// Invite-offer attachment (invite-offer-details batch) — presigned init/complete
// ---------------------------------------------------------------------------

export interface OfferAttachmentInitPayload {
  mime_type: string
  size_bytes: number
}

export interface OfferAttachmentInitResponse {
  data: {
    upload_url: string
    upload_id: string
    storage_path: string
    expires_at: string
    max_bytes: number
  }
}

export interface OfferAttachmentCompletePayload {
  upload_id: string
}

export interface OfferAttachmentCompleteResponse {
  data: { storage_path: string }
}

// ---------------------------------------------------------------------------
// Contract bridge — per-campaign attach + accept
// ---------------------------------------------------------------------------

export interface AttachContractPayload {
  title: string
  body_markdown?: string | null
  body_pdf_path?: string | null
}

export interface AttachContractResponse {
  data: ContractResource
  meta: { code: string }
}

export interface ContractMediaInitPayload {
  mime_type: string
  declared_bytes: number
}

export interface ContractMediaInitResponse {
  data: {
    upload_url: string
    upload_id: string
    storage_path: string
    expires_at: string
    max_bytes: number
  }
}

export interface ContractMediaCompletePayload {
  upload_id: string
}

export interface ContractMediaCompleteResponse {
  data: { storage_path: string }
}

export interface CreatorContractAcceptResponse {
  data: {
    type: 'campaign_assignment'
    id: string
    attributes: { status: AssignmentStatus }
    relationships: { contract: ContractResource }
  }
  meta: { code: string }
}

/**
 * The `{data, meta:{code}}` envelope returned by the agency "proceed without a
 * per-campaign contract" action (contract-gate-decouple chunk, D-7) —
 * `accepted → contracted` with no Contract row (`contract_id` stays null).
 */
export interface ProceedWithoutContractResponse {
  data: {
    type: 'campaign_assignment'
    id: string
    attributes: { status: AssignmentStatus }
  }
  meta: { code: string }
}

// ---------------------------------------------------------------------------
// Creator jobs board (Jobs Board chunk 3, AH-056) — creators/me/jobs
// ---------------------------------------------------------------------------

/**
 * Mirror of `CampaignApplicationStatus`. The creator surface reads it as the
 * CALLER's own application state for a job: `null` means never applied, and
 * `rejected` is terminal — Apply stays dead (D1's no-re-apply rule).
 */
export type CampaignApplicationStatus = 'pending' | 'accepted' | 'rejected'

/**
 * Mirror of the API's `JobLifecycleState` (AH-059, D5) — the COARSE, read-only
 * stage of the caller's own engagement on a job, derived server-side from the
 * 16-state assignment machine by one exhaustive mapping. `null` means the pair
 * has no assignment.
 *
 * Three states reach a creator on purpose. The fine assignment statuses are an
 * agency-side instrument and are readable on the assignment itself, which the
 * job detail links to via `assignment_ulid`.
 *
 * ⚠ This union is the SPA's whole vocabulary for the field, and adding a member
 * here is not how a fourth state ships: the source of truth is
 * `App\Modules\Creators\Enums\JobLifecycleState`, whose `match` is exhaustive
 * against the assignment enum and whose catalogue test pins these three values.
 */
export type JobLifecycleState = 'in_progress' | 'completed' | 'ended'

/**
 * The brand subset a creator may see (D3) — three fields, and adding a fourth
 * is a decision rather than a patch. `website_url` is detail-only; the card's
 * brand object carries `name` + `logo_url` and nothing else.
 */
export interface CreatorJobBrand {
  name: string
  /** Short-lived signed GET, minted per-emission. Null when the brand has no logo. */
  logo_url: string | null
  /** Detail surface only — absent on the card. */
  website_url?: string | null
}

/** One card on the creator's jobs board. */
export interface CreatorJobCardResource {
  id: string
  type: 'creator_job'
  attributes: {
    name: string
    /**
     * The campaign's lifecycle state, raw (AH-107): draft | active | paused on
     * the board (completed/cancelled 404). The UI shows Paused only. Optional
     * because an older backend omits it; absent means "show nothing".
     */
    campaign_status?: CampaignStatus
    /** Display-only fee copy, e.g. "€300 per video". Never a binding offer. */
    listing_fee: string | null
    /** Free text, e.g. "4 weeks". */
    listing_duration: string | null
    /** Every application status counts — "how much interest does this job have". */
    applicant_count: number
    /** Stamped on the listing flip only; powers the recency chip. */
    listed_at: string | null
    /** The CALLER's own application status. Null ⟹ never applied. */
    application_status: CampaignApplicationStatus | null
    /**
     * The caller's own engagement stage (AH-059, D5). Null ⟹ no assignment.
     *
     * ⚠ Present on the CARD as well as the detail, unlike `assignment_ulid`.
     * That asymmetry is deliberate: this field is what the surfaces render, and
     * D1's fix is to branch on it BEFORE `application_status` — so a rejected
     * application never puts "Not selected" beside a live invitation. A card
     * without it would keep telling that contradiction.
     */
    assignment_state: JobLifecycleState | null
    brand: CreatorJobBrand | null
  }
}

/** The job detail payload — the card plus the five fields the page adds. */
export interface CreatorJobDetailResource {
  id: string
  type: 'creator_job'
  attributes: CreatorJobCardResource['attributes'] & {
    /** The CAMPAIGN's description (the job copy) — never the brand's. */
    description: string | null
    /** PL-6.1: present (true) only when the pair's assignment on a wave campaign ended as "not selected". */
    wave_not_selected?: true
    /** PL-6.2 (C2): the wave words on the job page (present only on a for-a-wave campaign with the hand-off on, for a creator with an assignment). */
    wave_wording?: true
    wave_status?: 'invited' | 'candidate' | 'confirmed' | 'not_selected' | 'declined'
    listing_languages: string[] | null
    listing_regions: string[] | null
    /**
     * AH-118: true when the campaign restricts applying to its listed regions
     * and the caller's profile country is outside them (or missing). Always
     * present; false while the region flag is OFF.
     */
    is_region_locked: boolean
    /**
     * AH-118: why the job is locked for the caller. Null when not locked.
     * Optional for an older backend that does not send it.
     */
    region_lock_reason?: 'country_missing' | 'outside_regions' | null
    /**
     * AH-120: true when a campaign this creator is selected on blocks this job's
     * brand. Always present; false while the exclusivity flag is OFF. The page
     * shows a generic "Not available to you": it never names the brand or the
     * campaign.
     */
    is_brand_locked?: boolean
    /** AH-120: `brand_exclusive` while locked, else null. */
    brand_lock_reason?: 'brand_exclusive' | null
    /** External link; rendered with rel="noopener". */
    listing_examples_url: string | null
    /**
     * The caller's OWN assignment on this job (AH-058, D7) — the bridge from an
     * accepted application to the offer waiting on `/creator/assignments/:ulid`.
     * Always present; null when the pair has no assignment, which is why the
     * accepted notice renders with or without the link.
     */
    assignment_ulid: string | null
    /**
     * Campaign attachments from the Files library, chunk B (AH-092, D4).
     * Detail-only, like the five fields above it — the card stays
     * byte-identical. Always an array (`[]` when nothing qualifies).
     */
    attachments: CreatorCampaignAttachment[]
  }
}

export interface CreatorJobListResponse {
  data: CreatorJobCardResource[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
  }
}

export interface CreatorJobDetailResponse {
  data: CreatorJobDetailResource
}

/** One tap, plus an optional note (max 1000 chars, trimmed server-side). */
export interface ApplyToJobPayload {
  note?: string | null
}

export interface CreatorJobApplyResponse {
  data: {
    id: string
    type: 'campaign_application'
    attributes: {
      status: CampaignApplicationStatus
      note: string | null
      created_at: string
    }
  }
}

/**
 * The two 409 codes the apply endpoint returns. Both facts are the caller's
 * own, so distinguishing them leaks nothing: `job.already_applied` (a pending
 * or accepted row exists) versus `job.application_rejected` (a terminal
 * rejection — Apply never re-opens).
 */
export type JobApplyBlockCode = 'job.already_applied' | 'job.application_rejected'

// ---------------------------------------------------------------------------
// Agency applications (Jobs Board chunk 4, AH-058) — the campaign-detail
// Applications TAB, and the two answers an agency can give.
// ---------------------------------------------------------------------------

/**
 * One row in the Applications tab.
 *
 * The creator block is ROSTER-LEVEL identity and nothing more — an applicant is
 * rostered by definition (applying requires the relation), so this exposes no
 * contact detail the agency could not already see on the roster, and adding a
 * field here is a decision rather than a patch.
 */
export interface CampaignApplicationListItemResource {
  id: string
  type: 'campaign_application_list_item'
  attributes: {
    status: CampaignApplicationStatus
    /** The creator's own note, max 1000 chars. Null when they applied silently. */
    note: string | null
    applied_at: string
    /** Null while pending; stamped when the application was answered. */
    responded_at: string | null
    /**
     * AH-120 (Q9): true only on a PENDING row whose creator is now blocked from
     * this campaign's brand. Always present. Informs the agency; blocks nothing.
     */
    has_exclusivity_conflict?: boolean
    /** AH-120: the blocking campaign, named to the agency. Null unless flagged. */
    exclusivity_conflict?: { id: string; name: string } | null
    /** PL-3.1: present only on a wave campaign with the creators flag on; true when the creator is in the wave's Creators step. */
    in_wave?: boolean
    creator: {
      id: string
      display_name: string | null
      /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
      is_erased?: boolean
      /** Short-lived signed GET, minted per-emission. */
      avatar_url: string | null
    } | null
  }
}

export interface CampaignApplicationListParams {
  status?: CampaignApplicationStatus
  page?: number
  per_page?: number
}

export interface CampaignApplicationListResponse {
  data: CampaignApplicationListItemResource[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
    /**
     * The TAB BADGE's number: PENDING only, campaign-wide, and unaffected by the
     * `status` filter. Deliberately NOT `applicant_count` (the creator-facing
     * interest metric) — a badge asking the agency to act must count only rows
     * that can be acted on.
     */
    pending_total: number
  }
}

/**
 * POST `…/applications/{application}/accept` — the offer that turns an
 * application into a standard invitation (D2).
 *
 * Structurally the invite payload MINUS `creator_id`: the applicant is the
 * application's own creator, so a body creator_id is ignored server-side. Typed
 * off `InviteAssignmentPayload` so the two cannot drift — the same fee, currency
 * and attachment rules are validated by one shared server-side rule set.
 *
 * On a campaign for a wave with the hand-off on there is no offer: the server
 * reads `acknowledged` only.
 */
export type AcceptApplicationPayload =
  | Omit<InviteAssignmentPayload, 'creator_id'>
  | Pick<InviteAssignmentPayload, 'acknowledged'>

/** POST `…/applications/{application}/reject` — no body, no reason (D4). */
export type RejectApplicationPayload = Record<string, never>

/**
 * The accept response is the created (or re-offered) assignment itself — 201 for
 * a fresh invitation, 200 when the AH-035 re-offer edge reused a declined row.
 */
export interface AcceptApplicationResponse {
  data: CampaignAssignmentResource
}

export interface RejectApplicationResponse {
  data: {
    id: string
    type: 'campaign_application'
    attributes: {
      status: CampaignApplicationStatus
      responded_at: string | null
    }
  }
  meta: { code: 'application.rejected' }
}

/**
 * The refusals the tab must surface as messages rather than swallow.
 *
 * `application.not_pending` — someone else already answered it (§5.6).
 * `application.already_engaged` — the creator holds a live assignment on this
 *   campaign; `meta.assignment_status` names it.
 * `application.creator_not_approved` — the applicant's account is no longer
 *   approved.
 * `assignment.blacklisted` — a hard blacklist added AFTER the application.
 */
export type ApplicationActionBlockCode =
  | 'application.not_pending'
  | 'application.already_engaged'
  | 'application.creator_not_approved'
  | 'assignment.blacklisted'

/** POST `…/campaigns/{campaign}/exclusivity-conflicts` (AH-120) — READ-ONLY despite the POST. */
export interface ExclusivityConflictsPayload {
  /** Creator ULIDs, max 100. */
  creator_ids: string[]
}

/** Blocked creators only, keyed by creator ULID. `[]` while the flag is OFF or nothing blocks. */
export interface ExclusivityConflictsResponse {
  data: Record<string, { blocking_campaign: { id: string; name: string } }> | []
}
