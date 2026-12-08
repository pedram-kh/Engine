/**
 * Wire-contract types for the agency-scoped API surfaces introduced in
 * Sprint 2 Chunk 2. These mirror the backend JSON:API-flavoured resource
 * shapes verbatim (snake_case, ISO 8601 dates, ULID identifiers).
 *
 * Conventions follow `packages/api-client/src/types/user.ts`:
 *   - All keys snake_case matching backend `toArray()` output.
 *   - No re-casing; drift between FE and BE is loud and immediate.
 *   - Timestamps are `string` (ISO 8601 from Carbon).
 */

import type { AvailabilityBlockType, AvailabilityKind } from './availability'
import type { BrandColorKey } from './messaging'
import type {
  CreatorApplicationStatus,
  CreatorPortfolioItemSummary,
  CreatorSocialAccountSummary,
} from './creator'

// ---------------------------------------------------------------------------
// Shared
// ---------------------------------------------------------------------------

/**
 * Standard Laravel pagination meta block included in every `::collection()`
 * response that is paginated.
 */
export interface PaginationMeta {
  current_page: number
  from: number | null
  last_page: number
  per_page: number
  to: number | null
  total: number
}

/**
 * Standard pagination links block.
 */
export interface PaginationLinks {
  first: string | null
  last: string | null
  prev: string | null
  next: string | null
}

/**
 * Generic paginated collection envelope returned by
 * `JsonResource::collection()` with a paginator.
 */
export interface PaginatedCollection<T> {
  data: T[]
  links: PaginationLinks
  meta: PaginationMeta
}

// ---------------------------------------------------------------------------
// Brands
// ---------------------------------------------------------------------------

export type BrandStatus = 'active' | 'archived'

export interface BrandAttributes {
  name: string
  slug: string | null
  /** Relabelled "Monthly deliverables" in the UI (AH-053, D8); the key is unchanged. */
  description: string | null
  industry: string | null
  website_url: string | null
  /**
   * Raw storage key on a PRIVATE disk — NOT a URL and not renderable. Kept for
   * back-compat only; render {@link logo_url} instead.
   */
  logo_path: string | null
  /** Short-lived signed GET (60 min), minted per response. Null when no logo. */
  logo_url: string | null
  /** AH-119: the brand's palette key (null until chosen; new brands get one by default). */
  color?: BrandColorKey | null
  default_currency: string | null
  default_language: string | null
  status: BrandStatus
  brand_safety_rules: unknown | null
  client_portal_enabled: boolean
  created_at: string
  updated_at: string
}

export interface BrandResource {
  id: string
  type: 'brands'
  attributes: BrandAttributes
  relationships: {
    agency: {
      data: {
        id: string
        type: 'agencies'
      }
    }
  }
}

/**
 * The thin `{id, name}` projection returned by `GET /brands?for=select`
 * (AH-085) — every `<select>`/filter picker's shape. Not paginated: see
 * `BrandOptionResource`'s backend docblock for why a full fetch of this
 * narrow projection, not AH-066's `?q=` search, is the right fix for a list
 * that is bounded by agency (realistically dozens, never hundreds).
 */
export interface BrandOptionResource {
  id: string
  type: 'brands'
  attributes: {
    name: string
  }
}

/**
 * POST /brands. The brand FLOOR (AH-053, D6) is required by the API, so it is
 * required here: a payload missing any of these is a guaranteed 422.
 *
 * `slug` is required to match the backend rule — it always was `required`
 * server-side; typing it optional was a mirror inaccuracy. The form still
 * auto-derives it from the name, so nothing changes for a human user.
 *
 * The logo is NOT here: it is uploaded to `POST /brands/{brand}/logo` once the
 * row exists (D7), which is why a brand is momentarily floor-incomplete
 * between the two calls.
 *
 * `default_currency` / `default_language` stay OPTIONAL and accepted. The SPA
 * form dropped both controls (D8) but the columns, their defaults and their
 * emission are untouched, and an API client that still sends them is honored.
 */
export interface CreateBrandPayload {
  name: string
  slug: string
  description: string
  industry: string
  website_url: string
  /** AH-119: a palette key; null clears it. */
  color?: BrandColorKey | null
  default_currency?: string
  default_language?: string
}

/**
 * PATCH /brands/{brand}. Deliberately `Partial<>`: the API keeps true partial
 * semantics (every rule is `sometimes`, omitted fields keep their stored
 * values), so a type that demanded the full floor would push clients into
 * echoing fields they never fetched — the shape that caused the AH-032 brief
 * wipe.
 *
 * The floor is enforced on the MERGED state instead: the API refuses any edit
 * that would leave the brand incomplete, naming each missing field. A partial
 * payload is legal; an incomplete RESULT is not.
 */
export type UpdateBrandPayload = Partial<CreateBrandPayload>

// ---------------------------------------------------------------------------
// Talent pools — Sprint 6 Chunk 2b
// ---------------------------------------------------------------------------

export interface TalentPoolAttributes {
  name: string
  description: string | null
  /** Brand-scope LABEL (D-2b-4) — the brand's ULID + name, or null (agency-wide). */
  brand_id: string | null
  brand_name: string | null
  /** Derived from deleted_at — pools have no status column (D-2b-1). */
  is_archived: boolean
  /** withCount('creators') — the list shows COUNTS, not member previews (D-2b-7). */
  creators_count: number
  created_at: string
  updated_at: string
}

export interface TalentPoolResource {
  id: string
  type: 'talent_pools'
  attributes: TalentPoolAttributes
}

export interface CreateTalentPoolPayload {
  name: string
  description?: string | null
  /** Optional brand ULID to label the pool (D-2b-4). */
  brand_id?: string | null
}

export type UpdateTalentPoolPayload = Partial<CreateTalentPoolPayload>

/**
 * One row in the add-to-pool picker dialog (D-2b-9): the pool + an `is_member`
 * flag for the creator the dialog was opened for. Computed server-side in one
 * query (no N+1 across pools).
 */
export interface TalentPoolPickerItem {
  id: string
  type: 'talent_pools'
  attributes: {
    name: string
    brand_name: string | null
    is_member: boolean
  }
}

export interface TalentPoolPickerResponse {
  data: TalentPoolPickerItem[]
}

/**
 * One member row on the pool DETAIL page. A slim creator shape + the signed
 * avatar URL + the `added_at` pivot timestamp. Paginated server-side so the
 * signed-avatar minting is bounded (the D-2b-7 list/detail boundary).
 */
export interface TalentPoolMemberResource {
  id: string
  type: 'talent_pool_members'
  attributes: {
    display_name: string | null
    /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
    is_erased?: boolean
    country_code: string | null
    primary_language: string | null
    categories: string[] | null
    avatar_url: string | null
    application_status: CreatorApplicationStatus
    /** This (pool-owning) agency's own blacklist of the member, scoped to the
     * pool's agency (D-3/D-4). Surfaces the warn-don't-remove footgun: a
     * blacklisted creator stays a member but is flagged. */
    is_blacklisted: boolean
    /** `hard` | `soft` when blacklisted; null otherwise — the roster-list
     * subset (status + type, NOT the reason). */
    blacklist_type: BlacklistType | null
    added_at: string | null
  }
}

// ---------------------------------------------------------------------------
// Agency creator roster ("my creators") — Sprint 4 Chunk 5
// ---------------------------------------------------------------------------

/**
 * Mirrors `App\Modules\Creators\Enums\RelationshipStatus` — the per-agency
 * view of a creator's status. This is the LOAD-BEARING FE consumer of the
 * enum: every status chip + the discovery annotation derives from it, so a
 * missing value silently mistypes a status (the 21-consumer ripple, D-3).
 *
 * Sprint 6.6b adds the two-sided lifecycle values:
 *   - `pending_request` — agency sent a discovery request, creator not yet
 *     accepted (no magic-link token; excluded from the default roster index
 *     but filterable by chip, D-6).
 *   - `declined`        — creator declined; row retained so the agency can
 *     re-request (D-1/D-4).
 */
export type RosterRelationshipStatus =
  | 'roster'
  | 'prospect'
  | 'external'
  | 'pending_request'
  | 'declined'
  // AH-051 (D-3) — a previously-`roster` relationship an admin SEVERED (the
  // platform's first termination). Retained + re-requestable like `declined`;
  // excluded from the default roster index but filterable by an explicit chip.
  | 'ended'

/**
 * A single row in the agency roster list
 * (GET /api/v1/agencies/{agency}/creators). Slim hand-rolled shape
 * (D-c5-5) — NOT the heavy `CreatorResource`. Carries `internal_rating`
 * read-only; deliberately omits `internal_notes` (GDPR-sensitive). The one
 * signed URL is `avatar_url` (invite-offer-details batch, the AH-013
 * bounded-list precedent); cover/portfolio media stay off the list.
 */
export interface RosterCreatorListItem {
  id: string
  type: 'agency_creator_relations'
  attributes: {
    relationship_status: RosterRelationshipStatus
    is_blacklisted: boolean
    /** `hard` | `soft` when blacklisted; null otherwise — lets the list show a
     * hard exclusion distinctly from a soft warning (same axis as the detail). */
    blacklist_type: BlacklistType | null
    /** 1–5 stars from the agency's POV; null when unset. Read-only this chunk. */
    internal_rating: number | null
    total_campaigns_completed: number
    total_paid_minor_units: number
    last_engaged_at: string | null
    /** Creator ULID — reserved for Sprint 6 click-through; rows do NOT navigate yet. */
    creator_id: string | null
    display_name: string | null
    /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
    is_erased?: boolean
    /**
     * Contact email of the related creator account. Surfaced on the roster
     * list (eager-loaded server-side, not N+1) — appropriate on the same
     * agency-holds-a-relation basis as the detail view. Null only if the
     * related user has none.
     */
    email: string | null
    /**
     * Creator application lifecycle state (Chunk 5b). Display-only — a
     * distinct axis from `relationship_status` so the agency can tell an
     * approved/usable creator from one still pending/incomplete/rejected.
     * Not filterable this chunk.
     */
    application_status: CreatorApplicationStatus
    country_code: string | null
    /**
     * Derived age in whole years, null when the creator has entered no birthday
     * (AH-088). On the LIST because the age-range filter is on this surface. The
     * raw `date_of_birth` is never on any agency-facing shape.
     */
    age: number | null
    primary_language: string | null
    /** Free-text accent / dialect hint (e.g. "British"). Display-only. */
    accent: string | null
    /** Self-declared companion keys (AH-050). Display-only; null/[] = undisclosed. */
    content_companions: string[] | null
    categories: string[] | null
    /**
     * Short-lived signed GET for the creator avatar (invite-offer-details
     * batch — real avatars in the campaign invite picker). Null when the
     * creator has no avatar. Optional for back-compat with older payloads.
     */
    avatar_url?: string | null
  }
}

/**
 * Hand-rolled `{data, meta}` envelope returned by the roster index. Mirrors
 * the admin review-queue shape (not the standard `PaginatedCollection`).
 */
export interface RosterListResponse {
  data: RosterCreatorListItem[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
  }
}

export interface RosterListParams {
  status?: RosterRelationshipStatus
  country?: string
  language?: string
  category?: string
  /**
   * Free-text name/bio search (Sprint 6 Chunk 1). Threaded to the backend's
   * `?q=` FTS filter (Postgres `tsvector`; SQLite `LIKE` fallback).
   */
  q?: string
  /**
   * Availability range filter (Sprint 6.5, D-6). A `'YYYY-MM-DD'` window;
   * creators with an overlapping HARD availability block in [from, to] are
   * excluded (soft blocks never exclude). Both bounds are required to
   * activate the filter — a one-sided range is ignored by the backend. The
   * window is day-granular + inclusive of the `to` day (normalized
   * server-side).
   */
  available_from?: string
  available_to?: string
  /**
   * Inclusive age-range filter (AH-088). Each bound is INDEPENDENT — unlike the
   * availability window above, `age_min` alone is a useful query. Compiled
   * server-side into date bounds on `creators.date_of_birth`, so the raw birthday
   * never travels in either direction.
   *
   * Both bounds are clamped to 0–120 by the backend; out-of-range values narrow
   * rather than widen. NOTE: any age bound EXCLUDES creators who have entered no
   * birthday, since an unknown age cannot honestly satisfy a range.
   *
   * The discovery endpoint accepts these too (the filter lives in the shared
   * FiltersCreatorColumns trait); the discover UI simply ships no control for
   * them yet.
   */
  age_min?: number
  age_max?: number
  page?: number
  per_page?: number
}

// ---------------------------------------------------------------------------
// Agency creator DETAIL view — Sprint 6 Chunk 2a
// ---------------------------------------------------------------------------

/**
 * The nested creator-profile block on the detail resource. Composes the same
 * SPA-agnostic display fields the wizard/admin surfaces use (display_name,
 * bio, country, languages, categories, signed avatar/cover URLs, social
 * ACCOUNTS, portfolio) PLUS the contact `email` — surfaced here as a
 * deliberate privacy decision (D-2a-8): the agency holds a verified relation
 * with this creator, so the contact email belongs on the single-creator
 * detail view (the slim roster LIST omitted it for N+1 reasons).
 *
 * Social follower/engagement METRICS are NOT here (blocked-on-data — the page
 * renders an empty state, D-2a-10). Admin-only KYC PII is never present.
 */
export interface AgencyCreatorDetailProfile {
  id: string
  display_name: string | null
  /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
  is_erased?: boolean
  bio: string | null
  /** Contact email (D-2a-8). Null only if the related user has none. */
  email: string | null
  /**
   * Account-creation identity: the first/last name the creator signed up
   * with. Same relation-exists privacy basis as `email`; never on discover.
   * `account_last_name` is null for accounts predating the name split.
   */
  account_name: string | null
  account_last_name: string | null
  country_code: string | null
  region: string | null
  /**
   * Derived age in whole years, null when unknown (AH-088). Unlike the contact
   * block below this is NOT gated — and unlike the contact block, the underlying
   * raw value never has an agency-facing mode at all.
   */
  age: number | null
  /**
   * Optional contact details (AH-005). Present ONLY when this agency's
   * relation to the creator is non-blacklisted (the server gates the whole
   * block by omission — see CreatorPolicy::canSeeContactDetails). A
   * blacklisted-but-rostered agency receives the detail page WITHOUT these
   * keys, so they are optional at the type level and callers must narrow.
   * The mailing address composes from country_code + region (city line) +
   * address_street + address_postal_code.
   */
  phone?: string | null
  whatsapp?: string | null
  address_street?: string | null
  address_postal_code?: string | null
  primary_language: string | null
  secondary_languages: string[] | null
  /** Free-text accent / dialect hint (e.g. "British"). Display-only. */
  accent: string | null
  /** Self-declared companion keys (AH-050). Display-only; null/[] = undisclosed. */
  content_companions: string[] | null
  categories: string[] | null
  /** Signed view URL for the private `media` disk; null when unset / non-S3. */
  avatar_url: string | null
  cover_url: string | null
  application_status: CreatorApplicationStatus
  social_accounts: CreatorSocialAccountSummary[]
  portfolio: CreatorPortfolioItemSummary[]
}

/**
 * `GET /api/v1/agencies/{agency}/creators/{creator}` (D-2a-2). A dedicated
 * shape composing the RELATION block (the agency's private view — rating,
 * notes, read-only blacklist STATUS, counters) + the nested creator profile.
 *
 * `blacklist_reason` is deliberately absent (free-text GDPR-sensitive, the
 * same data class as `internal_notes` which the backend redacts from the
 * audit log). Only the structured blacklist facts ship. Blacklist EDITING is
 * Sprint 7 — the flag/scope/type/date are display-only here.
 */
export interface AgencyCreatorDetailResource {
  id: string
  type: 'agency_creator_details'
  attributes: {
    relationship_status: RosterRelationshipStatus
    /** 1–5 from the agency's POV; null when unset. Editable (admin/manager). */
    internal_rating: number | null
    /** Free-text private notes. Editable (admin/manager); audit-redacted. */
    internal_notes: string | null
    total_campaigns_completed: number
    total_paid_minor_units: number
    last_engaged_at: string | null
    is_blacklisted: boolean
    blacklist_scope: string | null
    blacklist_type: BlacklistType | null
    blacklisted_at: string | null
    creator: AgencyCreatorDetailProfile | null
  }
}

export interface AgencyCreatorDetailEnvelope {
  data: AgencyCreatorDetailResource
}

/**
 * PATCH payload for the rating/notes edit (D-2a-3). ONLY these two fields are
 * editable; the backend ignores anything else. Both optional so a partial
 * edit (rating only / notes only) is valid. `internal_rating: null` clears.
 */
export interface UpdateAgencyCreatorRelationPayload {
  internal_rating?: number | null
  internal_notes?: string | null
}

// ---------------------------------------------------------------------------
// Creator blacklisting — Sprint 7
// ---------------------------------------------------------------------------

/** agency-wide (columns on the relation) | brand-scoped (its own table). */
export type BlacklistScope = 'agency' | 'brand'

/** hard = exclude (discovery + send gate) | soft = warn only. */
export type BlacklistType = 'hard' | 'soft'

/**
 * POST /api/v1/agencies/{agency}/creators/{creator}/blacklist.
 *
 * `reason` is mandatory (you only ever blacklist WITH a reason). `brand_id`
 * (the brand ULID) is required when `scope === 'brand'` and must be omitted
 * for `scope === 'agency'`.
 */
export interface BlacklistCreatorPayload {
  scope: BlacklistScope
  type: BlacklistType
  reason: string
  brand_id?: string
}

/** DELETE …/blacklist — lift an agency-wide or brand-scoped blacklist. */
export interface UnblacklistCreatorPayload {
  scope: BlacklistScope
  brand_id?: string
}

export interface CreatorBlacklistResource {
  type: 'creator_blacklist'
  attributes: {
    scope?: BlacklistScope
    type?: BlacklistType
    is_blacklisted?: boolean
    brand_id?: string
    id?: string
  }
}

export interface CreatorBlacklistEnvelope {
  data: CreatorBlacklistResource
  meta: { code: string }
}

// ---------------------------------------------------------------------------
// Creator DISCOVERY (the global pool) — Sprint 6.6a
// ---------------------------------------------------------------------------

/**
 * The "already-connected" annotation surfaced on every discovery shape (D-4).
 * It is the CALLING agency's OWN relationship status with the creator, or
 * `null` when there is no relation. ⚠ It is NEVER any OTHER agency's status —
 * the cross-agency isolation invariant (D-7) the backend enforces by scoping
 * the annotation subquery to the calling agency.
 */
export type DiscoveryRelationshipStatus = RosterRelationshipStatus

/**
 * One CARD in the discovery grid
 * (GET /api/v1/agencies/{agency}/creators/discover, D-5/D-8). The PUBLIC
 * creator facts + a single signed avatar (D-10: bounded per page) + the
 * calling-agency-only connection annotation. It carries NONE of the per-agency
 * relation block (no internal_notes/rating, no blacklist, no counters, no
 * email) — that is the privacy delta this shape exists to enforce (D-5/D-7).
 */
export interface DiscoveryCreatorListItem {
  id: string
  type: 'creator_discovery'
  attributes: {
    display_name: string | null
    /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
    is_erased?: boolean
    country_code: string | null
    /** Derived age in whole years, null when unknown (AH-088). */
    age: number | null
    primary_language: string | null
    /** Free-text accent / dialect hint (e.g. "British"). Display-only. */
    accent: string | null
    /**
     * Self-declared companion keys (AH-050). On the wire for payload symmetry
     * with the accent set; the dense discover CARD does not render it in v1
     * (D5) — detail surfaces do.
     */
    content_companions: string[] | null
    categories: string[] | null
    /** Single signed avatar URL; null when unset / non-S3. */
    avatar_url: string | null
    /**
     * The CALLING agency's own status (never another agency's), or null when
     * no relation exists. Sprint 6.6b (D-5): the boolean `is_connected` was
     * REMOVED — it conflated `roster` with `pending_request`/`declined`. The FE
     * derives the three annotation states (connected / pending / declined /
     * none) from this status alone via `deriveConnectionState`.
     */
    relationship_status: DiscoveryRelationshipStatus | null
  }
}

/**
 * Hand-rolled `{data, meta}` envelope from the discovery index — mirrors the
 * roster list shape (not the standard `PaginatedCollection`).
 */
export interface DiscoveryListResponse {
  data: DiscoveryCreatorListItem[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
  }
}

export interface DiscoveryListParams {
  country?: string
  language?: string
  category?: string
  /**
   * Age range (AH-088 backend, AH-116 UI): inclusive bounds on the creator's age,
   * each INDEPENDENT (`age_min` alone is "18+"). Creators with no birthday are
   * excluded whenever either bound is set.
   */
  age_min?: number
  age_max?: number
  /** Free-text name/bio search — the shared `?q=` FTS (Postgres tsvector; SQLite LIKE). */
  q?: string
  page?: number
  per_page?: number
}

/**
 * `GET /api/v1/agencies/{agency}/creators/discover/{creator}` (D-5/D-6). The
 * PUBLIC creator profile — a THIRD creator shape, distinct from the slim
 * roster row and the relation-gated 2a detail. It does NOT 404 on no-relation
 * (D-6). It carries the public profile (bio, region, languages, categories,
 * signed avatar/cover, social ACCOUNTS, portfolio, completeness) + the
 * calling-agency-only connection annotation, and WITHHOLDS the entire relation
 * block, the contact email, and admin KYC PII (D-5/D-7).
 */
export interface CreatorPublicProfile {
  id: string
  type: 'creator_public_profiles'
  attributes: {
    display_name: string | null
    /** True once the account is deleted: the name is gone, render the localised label (AH-104b-del). */
    is_erased?: boolean
    bio: string | null
    country_code: string | null
    region: string | null
    /** Derived age in whole years, null when unknown (AH-088). */
    age: number | null
    primary_language: string | null
    secondary_languages: string[] | null
    /** Free-text accent / dialect hint (e.g. "British"). Display-only. */
    accent: string | null
    /** Self-declared companion keys (AH-050). Display-only; null/[] = undisclosed. */
    content_companions: string[] | null
    categories: string[] | null
    avatar_url: string | null
    cover_url: string | null
    profile_completeness_score: number
    social_accounts: CreatorSocialAccountSummary[]
    portfolio: CreatorPortfolioItemSummary[]
    /**
     * The CALLING agency's own status (never another agency's), or null. The
     * boolean `is_connected` was removed in Sprint 6.6b (D-5); the FE derives
     * the status-driven send-request button + the three annotation states from
     * this alone.
     */
    relationship_status: DiscoveryRelationshipStatus | null
  }
}

export interface CreatorPublicProfileEnvelope {
  data: CreatorPublicProfile
}

/**
 * The three-state connection distinction the discovery surfaces render
 * (Sprint 6.6b, D-5/D-10/D-11), derived from `relationship_status`:
 *
 *   - `connected`  → `roster` (the "View in roster" affordance keys on THIS,
 *                    not "has any relation").
 *   - `pending`    → `pending_request` (request sent, awaiting the creator).
 *   - `declined`   → `declined` (creator declined; offer an explicit
 *                    "Request again", D-4).
 *   - `ended`      → `ended` (AH-051 D-3 — an admin severed a prior connection;
 *                    a TRUTHFUL "Previously connected" label with a re-request
 *                    affordance, NOT a silent fall-through to `none`, which
 *                    would falsely read as "never connected — Send request").
 *   - `none`       → no relation / prospect / external — "Send request".
 *
 * ⚠ `prospect`/`external` fall through to `none` for the discovery SEND
 * affordance: discovery is the cold-outreach surface, and those statuses have
 * no send/accept semantics here. `ended` deliberately does NOT fall through —
 * it is a real prior-relationship fact the surface must state truthfully.
 */
export type DiscoveryConnectionState = 'connected' | 'pending' | 'declined' | 'ended' | 'none'

export function deriveConnectionState(
  status: DiscoveryRelationshipStatus | null,
): DiscoveryConnectionState {
  switch (status) {
    case 'roster':
      return 'connected'
    case 'pending_request':
      return 'pending'
    case 'declined':
      return 'declined'
    // AH-051 (D-3) — explicit, truthful: a severed prior connection is NOT
    // `none`. Re-requestable like `declined`, but labelled "Previously connected".
    case 'ended':
      return 'ended'
    default:
      return 'none'
  }
}

/**
 * Response envelope from the agency send-connection-request endpoint
 * (Sprint 6.6b, D-7):
 *   POST /agencies/{agency}/creators/discover/{creator}/connection-request
 *
 * Carries the resulting relationship_status (so the FE re-derives the button
 * state) + a `meta.code` describing the outcome (requested / re_requested /
 * already_requested / already_connected).
 */
export interface ConnectionRequestResponse {
  data: {
    id: string
    type: 'agency_connection_request'
    attributes: {
      relationship_status: DiscoveryRelationshipStatus
    }
  }
  meta: {
    code:
      | 'connection.requested'
      | 'connection.re_requested'
      | 'connection.already_requested'
      | 'connection.already_connected'
  }
}

// ---------------------------------------------------------------------------
// Creator-side connection requests (the inbox) — Sprint 6.6c
// ---------------------------------------------------------------------------

/**
 * One row in the creator's incoming-request inbox
 * (GET /api/v1/creators/me/connection-requests, Sprint 6.6c / D-d2). The
 * CREATOR side of the lifecycle — distinct from the agency send-side
 * `ConnectionRequestResponse` (`type: 'agency_connection_request'`), which it
 * MUST NOT be confused with (D-d5).
 *
 * ⚠ `id` is the RELATION ULID — the value POSTed back to accept/decline
 *   (`POST …/{relation}/accept|decline`), NOT the agency's id.
 * ⚠ `agency_id` is the agency's ULID despite the `_id` suffix — bind it as the
 *   agency identifier, never as a numeric key (D-d2 quirk). `agency_name` is
 *   the only human-readable label on the row.
 *
 * `relationship_status` is always `'pending_request'` here (the list filters
 * to pending), reusing the shared `DiscoveryRelationshipStatus` (D-d5).
 */
export interface ConnectionRequestListItem {
  id: string
  type: 'connection_request'
  attributes: {
    relationship_status: DiscoveryRelationshipStatus
    /** ISO 8601 instant the agency sent the request; nullable. */
    invitation_sent_at: string | null
    /** The agency's ULID (NOT a numeric id, despite the `_id` suffix — D-d2). */
    agency_id: string
    agency_name: string
  }
}

/**
 * The creator inbox list envelope (D-d2). A FLAT `data: [...]` — there is NO
 * `meta`/pagination here (the 6.6b list is un-paginated by design; do NOT
 * expect an availability-style `meta.window`).
 */
export interface ConnectionRequestListResponse {
  data: ConnectionRequestListItem[]
}

/**
 * Response from the creator accept/decline endpoints (D-d3):
 *   POST /api/v1/creators/me/connection-requests/{relation}/accept|decline
 *
 * Carries the resulting `relationship_status` (`roster` on accept, `declined`
 * on decline) + a `meta.code` the UI keys its snackbar on (D-d6). The code
 * union is the CREATOR side (`accepted`/`declined`) — NOT the agency send-side
 * union on `ConnectionRequestResponse` (D-d5).
 */
export interface ConnectionRequestActionResponse {
  data: {
    id: string
    type: 'connection_request'
    attributes: {
      relationship_status: DiscoveryRelationshipStatus
    }
  }
  meta: {
    code: 'connection.accepted' | 'connection.declined'
  }
}

// ---------------------------------------------------------------------------
// Agency creator AVAILABILITY read-view — Sprint 5 Chunk A backend,
// Sprint 6 Chunk 2a consumer
// ---------------------------------------------------------------------------

/**
 * One expanded availability occurrence as seen by an AGENCY. A DEDICATED type
 * mirroring the backend's dedicated `AgencyAvailabilityResource` — which omits
 * `reason` precisely so the creator-only note can never leak through a shared
 * shape. This is the FE counterpart of that discipline: we do NOT loosen the
 * creator-self `AvailabilityOccurrenceAttributes.reason` to optional (which
 * would weaken the creator path's guarantee), we mirror the backend's
 * separate-shape approach instead.
 *
 * `reason` is structurally ABSENT here — not optional, ABSENT.
 */
export interface AgencyAvailabilityOccurrenceAttributes {
  /** ISO 8601 with UTC offset. */
  starts_at: string
  /** ISO 8601 with UTC offset. */
  ends_at: string
  is_all_day: boolean
  block_type: AvailabilityBlockType
  kind: AvailabilityKind
  is_recurring: boolean
  /** RRULE body (weekly ceiling), or null for a one-off. */
  recurrence_rule: string | null
}

export interface AgencyAvailabilityOccurrenceResource {
  /** SOURCE BLOCK ULID — shared across every occurrence of a recurring block. */
  id: string
  type: 'availability_blocks'
  attributes: AgencyAvailabilityOccurrenceAttributes
}

/**
 * `GET /api/v1/agencies/{agency}/creators/{creator}/availability`. Mirrors the
 * creator-self list envelope (data + the effective `meta.window` after the
 * silent 366-day clamp), minus `reason` on each occurrence.
 */
export interface AgencyAvailabilityListResponse {
  data: AgencyAvailabilityOccurrenceResource[]
  meta: {
    window: {
      from: string
      to: string
    }
  }
}

// ---------------------------------------------------------------------------
// Agency invitations
// ---------------------------------------------------------------------------

/** PL-7.1: `agency_editor` is the walled-off video editor (one agency per account, editing routes only). */
export type AgencyRole = 'agency_admin' | 'agency_manager' | 'agency_staff' | 'agency_editor'

export type AgencyInvitationStatus = 'pending' | 'accepted' | 'expired'

export interface AgencyInvitationAttributes {
  email: string
  role: AgencyRole
  expires_at: string
  accepted_at: string | null
  is_pending: boolean
  is_expired: boolean
  created_at: string
  /** Sprint 3 Chunk 4 — invitation history listing. */
  status: AgencyInvitationStatus
  /** Sprint 3 Chunk 4 — invitation history listing (alias of created_at). */
  invited_at: string
  /** Sprint 3 Chunk 4 — name of the agency_admin who created the invite. */
  invited_by_user_name: string | null
}

export interface AgencyInvitationResource {
  id: string
  type: 'agency_invitations'
  attributes: AgencyInvitationAttributes
  relationships: {
    agency: {
      data: {
        id: string
        type: 'agencies'
      }
    }
  }
}

export interface CreateInvitationPayload {
  email: string
  role: AgencyRole
}

// ---------------------------------------------------------------------------
// Agency memberships (Sprint 3 Chunk 4 — paginated members listing)
// ---------------------------------------------------------------------------

export type AgencyMembershipStatus = 'active' | 'pending'

export interface AgencyMembershipAttributes {
  user_id: string
  name: string
  email: string
  role: AgencyRole
  status: AgencyMembershipStatus
  created_at: string
  last_active_at: string | null
}

export interface AgencyMembershipResource {
  id: string
  type: 'agency_memberships'
  attributes: AgencyMembershipAttributes
}

/**
 * Response from the unauthenticated preview endpoint.
 * GET /api/v1/agencies/{agency}/invitations/preview?token=<unhashed>
 */
export interface InvitationPreview {
  agency_name: string
  role: AgencyRole
  is_expired: boolean
  is_accepted: boolean
  expires_at: string
  /**
   * AH-095 — the invitation's target email, rendered read-only by the
   * accept page. Disclosure is gated by token possession (the same
   * unguessable 64-char secret this whole endpoint already requires),
   * not a public lookup.
   */
  invited_email: string
  /**
   * AH-095 — true when a `users` row already exists for `invited_email`.
   * Drives the accept page's D1 branch: `true` → today's
   * sign-in-then-accept path; `false` → the inline set-password form.
   */
  account_exists: boolean
}

export interface InvitationPreviewEnvelope {
  data: InvitationPreview
}

/**
 * `POST /api/v1/agencies/{agency}/invitations/create-account` request body
 * (AH-095 — the stranger path). Deliberately has NO `email` field: the
 * created account's email is always the invitation's own email, enforced
 * server-side by the request schema's absence of the field, not by a
 * value check.
 */
export interface CreateAccountAndAcceptInvitationPayload {
  token: string
  name: string
  last_name: string
  password: string
  password_confirmation: string
}

// ---------------------------------------------------------------------------
// Agency settings
// ---------------------------------------------------------------------------

export interface AgencySettingsAttributes {
  default_currency: string
  default_language: string
  /**
   * Whether creators are emailed when blacklisted (Sprint 7, D-4). The first
   * key surfaced from the `settings` jsonb. Default `false`.
   */
  blacklist_notification_policy: boolean
  /**
   * PL-6.2 (Q5): the starting rule for a brief's three dates. Present only with the hand-off on (all five flags); a normal
   * installation's payload has none of the three keys.
   */
  handoff_ack_working_days?: number
  handoff_film_days_before?: number
  handoff_upload_days_before?: number
  /** PL-6X.1: present only with client onboarding on (all its flags); `null` when not set. */
  meta_partner_id?: string | null
  design_contact_email?: string | null
}

export interface AgencySettingsResource {
  id: string
  type: 'agency_settings'
  attributes: AgencySettingsAttributes
}

export interface AgencySettingsEnvelope {
  data: AgencySettingsResource
}

export interface UpdateAgencySettingsPayload {
  default_currency?: string
  default_language?: string
  blacklist_notification_policy?: boolean
  handoff_ack_working_days?: number
  handoff_film_days_before?: number
  handoff_upload_days_before?: number
  meta_partner_id?: string | null
  design_contact_email?: string | null
}

// ---------------------------------------------------------------------------
// Agency members (for the agency users list page)
// ---------------------------------------------------------------------------

export interface AgencyMemberListItem {
  user_id: string
  name: string
  email: string
  role: AgencyRole
  accepted_at: string | null
  is_pending: boolean
}

// ---------------------------------------------------------------------------
// Agency Files library (AH-091, chunk A)
// ---------------------------------------------------------------------------

/**
 * v1 ships exactly one category. Kept as a union (not a bare string) so a
 * future chunk B category addition is a one-line type change the compiler
 * catches everywhere it's matched on.
 */
export type AgencyFileCategory = 'campaign_attachment'

export interface AgencyFileAttributes {
  original_filename: string
  mime_type: string
  size_bytes: number
  category: AgencyFileCategory
  /**
   * A FRESH short-lived signed GET (60 min, `Content-Disposition: attachment`
   * — D4), minted per response. Null when the disk isn't S3-backed (local
   * dev without MinIO). Treat every response's URL as one-shot — re-fetch
   * (via `filesApi.show()`) rather than caching for a later download click.
   */
  download_url: string | null
  created_at: string
}

export interface AgencyFileUploadedByRelationship {
  data: {
    id: string
    type: 'users'
    attributes: { name: string }
  }
}

export interface AgencyFileResource {
  id: string
  type: 'agency_files'
  attributes: AgencyFileAttributes
  relationships: {
    /** Null when the uploader account was later deleted (nullOnDelete, D1). */
    uploaded_by: AgencyFileUploadedByRelationship | null
  }
}

/**
 * Hand-rolled `{data, meta}` envelope — mirrors {@link RosterListResponse},
 * NOT the standard {@link PaginatedCollection} (no `links` block).
 */
export interface AgencyFileListResponse {
  data: AgencyFileResource[]
  meta: {
    total: number
    page: number
    per_page: number
    last_page: number
  }
}

export interface AgencyFileListParams {
  page?: number
  per_page?: number
}

export interface AgencyFileEnvelope {
  data: AgencyFileResource
}

export interface AgencyFileUploadInitPayload {
  mime_type: string
  declared_bytes: number
}

export interface AgencyFileUploadInitResponse {
  data: {
    upload_url: string
    upload_id: string
    storage_path: string
    expires_at: string
    max_bytes: number
  }
}

export interface AgencyFileUploadCompletePayload {
  upload_id: string
  original_filename: string
}

/**
 * The thin `{id, original_filename, mime_type, size_bytes}` projection
 * returned by `GET .../files?for=select` (Campaign attachments chunk B,
 * AH-092 — the `BrandOptionResource` shape, the fourth invocation of this
 * decision procedure). No `download_url` (a choice list, not a download
 * gesture — minting a signed URL per row here is the exact per-row-mint cost
 * the Jobs-Board-card decision already ruled out) and no `category`.
 */
export interface AgencyFileOptionResource {
  id: string
  type: 'agency_files'
  attributes: {
    original_filename: string
    mime_type: string
    size_bytes: number
  }
}

/** Unpaginated — every matching file, past the general index's page boundary. */
export interface AgencyFileOptionListResponse {
  data: AgencyFileOptionResource[]
}
