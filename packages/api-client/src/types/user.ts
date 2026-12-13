/**
 * Domain types for the authenticated user, mirroring the wire contract
 * exposed by the backend's `App\Modules\Identity\Http\Resources\UserResource`.
 *
 * These types are the single source consumed by both the main and admin
 * SPAs (Q1 in `docs/reviews/sprint-1-chunk-6-plan-approved.md`). The
 * shape is JSON:API-flavoured: a top-level `data` envelope wrapping a
 * resource object with `id`, `type`, and `attributes`.
 *
 * Conventions:
 *   - All keys are `snake_case`, matching the backend `toArray()` output
 *     verbatim. The api-client never re-cases payloads — drift between
 *     frontend and backend is loud and immediate.
 *   - Discriminator unions are non-optional. `user_type` is the
 *     discriminator the chunk-6.5 router will switch on
 *     (`creator | agency_user | platform_admin`); `brand_user` is
 *     reserved for Phase 2 and is included so the type matches the
 *     backend enum even though the SPA never sees it during Phase 1.
 *   - Timestamps are ISO 8601 strings (`Carbon::toIso8601String()`).
 *     `email_verified_at` and `last_login_at` are nullable on the
 *     wire and surface as `string | null` here.
 */

/**
 * The full set of user kinds the backend recognises. Mirrors
 * `App\Modules\Identity\Enums\UserType`.
 *
 * `brand_user` is reserved for Phase 2 — Phase 1 never assigns it but
 * the union carries it so the schema and code agree on the eventual
 * full set.
 */
export type UserType = 'creator' | 'agency_user' | 'brand_user' | 'platform_admin'

/**
 * The user-facing theme preference. Mirrors
 * `App\Modules\Identity\Enums\ThemePreference`.
 */
export type ThemePreference = 'light' | 'dark' | 'system'

import type { UiLocale } from '../locales'

/**
 * The two-letter UI-locale code the user picked (or `null` if they have
 * not picked one yet). Constrained to {@link UiLocale} — the subset of
 * EU languages the SPA actually renders (`UI_LOCALES`) — because a
 * preferred UI language we cannot render would silently fall back to
 * `en`. Widens automatically when `UI_LOCALES` flips to the full 24.
 *
 * NOTE: this is the UI-locale set, distinct from `EuLanguage` (all 24),
 * which types CONTENT-language metadata.
 */
export type PreferredLanguage = UiLocale

/**
 * Body for `PATCH /api/v1/me` (and `/api/v1/admin/me`) — the locale-only
 * self-update. Deliberately a single field: the endpoint validates and
 * writes only `preferred_language` (a rendered UI locale), so a chosen
 * language survives reload/login. Mirrors the backend `UpdateMeRequest`.
 */
export interface UpdateMeRequest {
  preferred_language: PreferredLanguage
}

/**
 * Three-letter ISO-4217 currency code (e.g. `'USD'`, `'EUR'`, `'BRL'`).
 * The backend stores this as an opaque string; the type is intentionally
 * `string` rather than a union so adding a currency on the backend does
 * not require a frontend release.
 */
export type CurrencyCode = string

/**
 * IANA timezone identifier (e.g. `'Europe/Lisbon'`, `'America/Sao_Paulo'`).
 * Same opacity rationale as {@link CurrencyCode}.
 */
export type TimezoneIdentifier = string

/**
 * The flat attribute map the backend nests under `data.attributes`. Keys
 * mirror `UserResource::toArray()['attributes']` verbatim.
 */
export interface UserAttributes {
  email: string
  email_verified_at: string | null
  /** First (given) name captured at sign-up. */
  name: string
  /** Surname captured at sign-up; null for accounts predating the split. */
  last_name: string | null
  user_type: UserType
  preferred_language: PreferredLanguage | null
  preferred_currency: CurrencyCode | null
  timezone: TimezoneIdentifier | null
  theme_preference: ThemePreference
  /**
   * `true` for users whose `users.mfa_required` flag is set (today always
   * platform admins, by chunk-5 priority #7).
   *
   * Read-only reporting only — NO guard branches on it. The admin MFA gate
   * is the unconditional server-side `EnsureMfaForAdmins` middleware plus
   * the SPA's `requireMfaEnrolled`, both of which read
   * `two_factor_enabled`. AH-087 confirmed the column drives nothing and
   * deliberately left it dormant.
   */
  mfa_required: boolean
  /**
   * `true` once the user has completed the two-step 2FA enrollment
   * flow. The flag is the `User::hasTwoFactorEnabled()` projection on
   * the backend.
   */
  two_factor_enabled: boolean
  /**
   * `true` when a platform admin has exempted this user from the
   * 2FA-enrollment requirement (AH-087). Read by the main SPA's
   * `requireMfaUnlessExempt` guard, which lets an exempt user reach the
   * admin-sensitive agency routes without enrolling.
   *
   * Exemption removes the REQUIREMENT, not the enrollment: an exempt user
   * who is also enrolled keeps their authenticator and is still challenged
   * at sign-in. Platform admins are never exemptable.
   */
  mfa_exempt: boolean
  last_login_at: string | null
  created_at: string
  /**
   * Server-resolved feature switches that gate SPA surfaces. Optional so a
   * response from before the field existed (and every older fixture) still types.
   * `account_deletion` is true only for a creator while `AccountDeletionEnabled`
   * is on: the Security page, its route and its menu entries all read it.
   */
  features?: {
    account_deletion: boolean
    /** AH-118: agency-side only; false for a creator or a platform admin. */
    campaign_region_restriction?: boolean
    /** AH-120: agency-side only; false for a creator or a platform admin. */
    campaign_brand_exclusivity?: boolean
    /** AH-118: agency-side only; false for a creator or a platform admin. */
    assignment_offer_edit?: boolean
    /** AH-119: agency-side only; true while the unified Messages inbox is on. */
    messages_v2_inbox?: boolean
    /** AH-119 Stage B: true while message edit, delete and search are on (creator and agency). */
    messages_v2_edit_search?: boolean
    /** AH-115 L4: creator-side only; true while the creator unified inbox is on. */
    messages_v2_creator_inbox?: boolean
    /** PL-1: agency-side only; true while brand client files and waves are on. */
    waves?: boolean
    /** PL-2.1: agency-side only; true while strategy_enabled AND waves_enabled are on. */
    strategy?: boolean
    /** PL-3: agency-side only; true while creators_scripts_enabled AND strategy_enabled AND waves_enabled are on. */
    creators_scripts?: boolean
    /** PL-4.1: agency-side only; true while portal_enabled AND the three flags above are on. */
    portal?: boolean
    /** PL-6X.1: agency-side only; true while client_onboarding_enabled AND portal are on. */
    client_onboarding?: boolean
    /** PL-6.1: creator and agency side; true only while all five flags are on (never for a platform admin). */
    handoff?: boolean
    /** PL-7.1: agency side only (admin, manager, staff, editor); true while editing_enabled AND handoff (and its flags) are on. */
    editing?: boolean
    /** PL-8: agency side only; true while client_ad_review_enabled (and everything it needs) is on. UI gate only. */
    client_ad_review?: boolean
    /** PL-9: agency side and platform admin; true while ai_enabled AND strategy (and its flags) are on. UI gate only. */
    ai?: boolean
  }
}

/**
 * A single accepted agency membership included in the `/me` response
 * (Chunk 2 addition — workspace switcher contract).
 */
export interface AgencyMembershipData {
  agency_id: string
  agency_name: string
  role: 'agency_admin' | 'agency_manager' | 'agency_staff' | 'agency_editor'
}

/**
 * The wrapper the backend's `JsonResource` produces — `id` is the user's
 * ULID (the public identifier per `docs/03-DATA-MODEL.md §2`), `type` is
 * the literal string `'user'`, and `attributes` is the flat map above.
 *
 * `relationships.agency_memberships.data` is the list of accepted agency
 * memberships included in Chunk 2's UserResource extension.
 */
export interface UserResource {
  id: string
  type: 'user'
  attributes: UserAttributes
  /**
   * Optional in the type because Sprint 1 test objects predate Chunk 2's
   * agency_memberships extension and don't include this field. At runtime
   * the backend ALWAYS sends relationships; optional here prevents a large
   * breaking change across the existing unit-test corpus.
   */
  relationships?: {
    agency_memberships: {
      data: AgencyMembershipData[]
    }
  }
}

/**
 * The full envelope `GET /api/v1/me` (and `GET /api/v1/admin/me`)
 * returns on a 2xx. The api-client unwraps this on behalf of callers
 * and exposes {@link UserResource} directly — but the typed shape is
 * preserved here for tests and for any caller that wants to inspect the
 * raw envelope.
 */
export interface UserEnvelope {
  data: UserResource
}

/**
 * Convenience alias used throughout the SPA. The store's `user: User | null`
 * field is typed as this; consumers that need the full envelope use
 * {@link UserResource} directly.
 */
export type User = UserResource
