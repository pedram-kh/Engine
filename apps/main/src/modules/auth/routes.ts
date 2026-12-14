/**
 * Auth-module route table for the main SPA.
 *
 * Pre-answered chunk-6.5 Q1: Vue Router v4 in HTML5 history mode, kebab-case
 * route names, guards composed via `meta`. The router instance itself
 * (`apps/main/src/core/router/index.ts`) wires these records and dispatches
 * the `meta.guards` chain in a single `beforeEach`. Components NEVER import
 * the router instance directly — see `tests/unit/architecture/no-direct-router-imports.spec.ts`.
 *
 * The `meta.guards` array names which guard composables to chain. The
 * router's `beforeEach` iterates them in declaration order; the first one
 * that returns a redirect short-circuits the chain.
 *
 * Layout assignment:
 *   - All `auth.*` routes render inside `AuthLayout.vue` (centred card,
 *     brand mark, locale switcher).
 *   - `app.dashboard` renders the real agency workspace home
 *     (`@/modules/dashboard`) since Sprint 4 Chunk 1.
 *   - `error.auth-bootstrap` is the dedicated terminal error route — see
 *     chunk-6.5 pre-answered Q1, which prefers a deep-linkable route over
 *     a global app-level error boundary.
 */

import type { RouteRecordRaw } from 'vue-router'

import { creatorsRoutes } from '@/modules/creators/routes'
import { impersonationRoutes } from '@/modules/impersonation/routes'
import { onboardingRoutes } from '@/modules/onboarding/routes'

/**
 * Symbolic guard names. The router's `beforeEach` resolves these to the
 * actual guard composables in `apps/main/src/core/router/guards.ts`. We
 * keep the names in `meta` rather than direct function references so the
 * route table stays a plain serialisable record (easier to inspect, easier
 * to test, and avoids importing the guards eagerly into every chunk that
 * touches the router).
 */
export type GuardName =
  | 'requireAuth'
  | 'requireGuest'
  | 'requireMfaEnrolled'
  | 'requireMfaUnlessExempt'
  | 'requireAgencyAdmin'
  | 'requireOnboardingAccess'
  | 'requireAgencyUser'
  | 'requireAccountDeletionEnabled'
  | 'requireAgencyMember'
  | 'requireEditor'
  | 'requireNoWorkspace'
  | 'requireCreatorPages'

declare module 'vue-router' {
  interface RouteMeta {
    guards?: ReadonlyArray<GuardName>
    /**
     * `'auth'` routes use `AuthLayout.vue`.
     * `'agency'` routes use `AgencyLayout.vue` (sidebar + topbar + user menu).
     * `'onboarding'` routes use `OnboardingLayout.vue` — the wizard chrome
     *                 (progress indicator + save-and-exit + minimal body).
     *                 Sprint 3 Chunk 3 sub-step 2.
     * `'creator'`  routes use `CreatorDashboardLayout.vue` — the
     *                 post-submit creator shell. Sprint 3 Chunk 3 sub-step 8.
     * `'app'` routes use the bare v-app catch-all.
     * `'error'` is the terminal error layout.
     * `'editor'` routes use `EditorLayout.vue` — the walled-off video editor's workspace (PL-7.1).
     */
    layout?: 'auth' | 'agency' | 'onboarding' | 'creator' | 'app' | 'error' | 'editor'
    /**
     * AH-013 — when true, the layout drops its centered reading-width column and
     * renders the page full-width (the messaging two-pane / WhatsApp Web shell).
     */
    wide?: boolean
  }
}

export const authRoutes: RouteRecordRaw[] = [
  // Sign-in / sign-up — guests only. requireGuest redirects authenticated
  // users to the dashboard.
  {
    path: '/sign-in',
    name: 'auth.sign-in',
    component: () => import('./pages/SignInPage.vue'),
    meta: { layout: 'auth', guards: ['requireGuest'] },
  },
  // Agency-facing variant of the SAME sign-in page (AH-086) — one
  // component, parameterized by route name, never a fork. SignInPage.vue
  // reads `route.name` (the same mechanism AuthLayout already uses for
  // `isHero`) to swap the heading copy and drop the creator-signup CTA;
  // everything else — the form, the `POST /auth/login` call, the
  // role-based postLoginTarget() dispatch, the layout/card/aurora chrome —
  // is byte-identical. Agencies are Catalyst-created (no signup flow
  // exists or is added here), so this route carries the same
  // `requireGuest` guard and nothing more. A creator who lands here still
  // signs in successfully and is routed home by role — this is a door,
  // not a wall.
  //
  // AH-086b: also the team-invite email's magic-link door. When `?token=`
  // + `?agency=` are present, SignInPage.vue forwards them unchanged to
  // `accept-invitation` (the real, untouched accept flow) instead of
  // rendering the sign-in form — see `inviteForwardTarget` there. Safe
  // under `requireGuest`: an invite-email click is always a fresh page
  // load, so `store.user` reads null pre-bootstrap regardless of an
  // existing session, and the forward always fires; `accept-invitation`
  // itself bootstraps and resolves the true auth state either way.
  {
    path: '/agency/sign-in',
    name: 'auth.agency-sign-in',
    component: () => import('./pages/SignInPage.vue'),
    meta: { layout: 'auth', guards: ['requireGuest'] },
  },
  {
    path: '/sign-up',
    name: 'auth.sign-up',
    component: () => import('./pages/SignUpPage.vue'),
    meta: { layout: 'auth', guards: ['requireGuest'] },
  },

  // Email verification — public landing pages. No guards: the user lands
  // here from an out-of-band email link, possibly while not yet signed in.
  {
    path: '/verify-email/pending',
    name: 'auth.verify-email.pending',
    component: () => import('./pages/EmailVerificationPendingPage.vue'),
    meta: { layout: 'auth' },
  },
  // Path is `/auth/verify-email` to match the link the backend mints in
  // `SignUpService::buildVerificationUrl()` (and the `_test` token-mint
  // helper). The route NAME stays `auth.verify-email.confirm` for
  // name-based navigation. A prior mismatch (SPA on `/verify-email/confirm`,
  // emails pointing at `/auth/verify-email`) landed real users on a blank
  // unmatched route — the e2e suite had papered over it by constructing
  // its own SPA URL.
  {
    path: '/auth/verify-email',
    name: 'auth.verify-email.confirm',
    component: () => import('./pages/EmailVerificationConfirmPage.vue'),
    meta: { layout: 'auth' },
  },

  // Creator-side magic-link invitation landing — public, no guards.
  // Sprint 3 Chunk 4 sub-step 4. The page previews the invitation via
  // the unauthenticated `/creators/invitations/preview` endpoint and
  // renders one of 5 states; the valid-pending state chains forward
  // to /sign-up?token=<token>.
  {
    path: '/auth/accept-invite',
    name: 'auth.accept-creator-invite',
    component: () => import('./pages/AcceptCreatorInvitePage.vue'),
    meta: { layout: 'auth' },
  },

  // AH-104b-del B5 — the public "how do I delete my account" page the store listings link to.
  // Public, no guards, auth layout. NOT under `/creator/`: the universal-link scope is
  // `/creator/*`, so this stays a web page and never opens the app (pinned by a spec on the
  // association file and the Android manifest).
  {
    path: '/delete-account',
    name: 'auth.delete-account-info',
    component: () => import('./pages/DeleteAccountInfoPage.vue'),
    meta: { layout: 'auth' },
  },

  // Password recovery — public landing pages. Same rationale as
  // verify-email above.
  {
    path: '/forgot-password',
    name: 'auth.forgot-password',
    component: () => import('./pages/ForgotPasswordPage.vue'),
    meta: { layout: 'auth' },
  },
  // Path is `/auth/reset-password` to match the link the backend mints in
  // `PasswordResetService::buildResetUrl()`. Same class of mismatch as the
  // verify-email one above: the SPA previously sat on `/reset-password`
  // while the emails pointed at `/auth/reset-password`, landing real users
  // on a blank unmatched route.
  {
    path: '/auth/reset-password',
    name: 'auth.reset-password',
    component: () => import('./pages/ResetPasswordPage.vue'),
    meta: { layout: 'auth' },
  },

  // 2FA enrollment — requires authentication, but does NOT require MFA
  // already enrolled (this is where the user enrols).
  {
    path: '/auth/2fa/enable',
    name: 'auth.2fa.enable',
    component: () => import('./pages/EnableTotpPage.vue'),
    meta: { layout: 'auth', guards: ['requireAuth'] },
  },
  // 2FA verification challenge — used during the sign-in flow when the
  // backend signals that 2FA is required. Reachable without a full
  // authenticated session, so no requireAuth.
  {
    path: '/auth/2fa/verify',
    name: 'auth.2fa.verify',
    component: () => import('./pages/VerifyTotpPage.vue'),
    meta: { layout: 'auth' },
  },
  // 2FA disable — requires a full authenticated MFA-enrolled session.
  {
    path: '/auth/2fa/disable',
    name: 'auth.2fa.disable',
    component: () => import('./pages/DisableTotpPage.vue'),
    meta: { layout: 'auth', guards: ['requireAuth', 'requireMfaEnrolled'] },
  },
]

export const appRoutes: RouteRecordRaw[] = [
  // Every agency-SHELL route (layout: 'agency') chains
  // `requireAuth → requireAgencyUser` (Sprint 6 Chunk 1, D-7): auth resolves a
  // user, then requireAgencyUser bounces a `creator`-type user (who belongs in
  // the onboarding/creator shell, not here) to `onboarding.welcome-back`. The
  // ONE appRoutes exception is `accept-invitation` below — a public pre-auth
  // landing (layout: 'auth', no requireAuth) where the guard cannot run. The
  // arch-test `agency-routes-agency-user-guard.spec.ts` pins this invariant.

  // Dashboard — the real agency workspace home (Sprint 4 Chunk 1; replaced
  // the chunk-6.5 DashboardPlaceholderPage). Requires auth; NOT MFA-gated
  // (see the selective-gating test in agency-routes-mfa-guard.spec.ts).
  {
    path: '/',
    name: 'app.dashboard',
    component: () => import('@/modules/dashboard/pages/DashboardPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Creator roster ("my creators") ─────────────────────────────────────────
  // Sprint 4 Chunk 5. Any agency member may view; not MFA-gated (matches
  // the dashboard + brands list). Read-only this chunk — no row navigation
  // (no agency-side creator detail exists yet, D-c5-4).
  {
    path: '/roster',
    name: 'roster.list',
    component: () => import('@/modules/roster/pages/CreatorRosterPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // Per-creator detail view (Sprint 6 Chunk 2a, D-2a-6 — the D-c5-4 reversal:
  // roster rows now navigate). `:ulid` is the CREATOR ULID (the slim roster
  // row carries it as `creator_id`). Same guard chain as the roster list;
  // pinned into the requireAgencyUser arch-test's expected set.
  {
    path: '/roster/:ulid',
    name: 'roster.detail',
    component: () => import('@/modules/roster/pages/CreatorDetailPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Relationship messaging (AH-010b; AH-013 two-pane) ──────────────────────
  // The agency-shell conversations inbox + thread (1:1 connected agency↔creator
  // DM, Q5 symmetric with the creator surface). Org-level (Q4): any active
  // member shares the inbox. AH-013: `messages.thread` is now a CHILD of
  // `messages.inbox` so the inbox shell stays mounted and renders the thread in
  // a right pane on desktop (WhatsApp Web two-pane); on mobile the shell shows
  // one pane at a time. Both routes keep their names + the agency-shell guard
  // chain (each declares its own `meta.guards` — Vue Router's leaf wins, so the
  // child must carry the full chain) and stay pinned in the requireAgencyUser
  // arch-test's expected set.
  {
    path: '/messages',
    name: 'messages.inbox',
    component: () => import('@/modules/messaging/pages/AgencyMessagesPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
    children: [
      {
        path: ':creatorUlid',
        name: 'messages.thread',
        component: () => import('@/modules/messaging/pages/AgencyRelationshipThreadPage.vue'),
        meta: {
          layout: 'agency',
          guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'],
        },
      },
      // AH-119: a campaign (assignment) conversation opened inside the unified inbox. Same shell,
      // same guard chain; it only ever resolves while `messages_v2_inbox` is on (the inbox row
      // that links here exists only then), and the API 404s the thread otherwise.
      {
        path: 'c/:campaignUlid/:assignmentUlid',
        name: 'messages.assignment-thread',
        component: () => import('@/modules/messaging/pages/AgencyAssignmentThreadPage.vue'),
        meta: {
          layout: 'agency',
          guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'],
        },
      },
    ],
  },

  // ── Creator discovery (the global pool) ────────────────────────────────────
  // Sprint 6.6a (D-8). A SEPARATE surface from the roster (NOT a tab): the
  // roster is "creators I have a relationship with"; Discover is "the global
  // pool" (the public resource). Same agency-shell guard chain; not MFA-gated
  // (read-only browse). Both routes are pinned into the requireAgencyUser
  // arch-test's expected set. Read-only this chunk — no send-request (D-9).
  {
    path: '/discover',
    name: 'discover.list',
    component: () => import('@/modules/discover/pages/DiscoverPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // `:ulid` is the CREATOR ULID (a discovery card carries it as its `id`).
  {
    path: '/discover/:ulid',
    name: 'discover.detail',
    component: () => import('@/modules/discover/pages/DiscoverProfilePage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Brands ───────────────────────────────────────────────────────────────
  {
    path: '/brands',
    name: 'brands.list',
    component: () => import('@/modules/brands/pages/BrandListPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/brands/new',
    name: 'brands.create',
    component: () => import('@/modules/brands/pages/BrandCreatePage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/brands/:ulid',
    name: 'brands.detail',
    component: () => import('@/modules/brands/pages/BrandDetailPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-6X.1 — the client's onboarding answers (Client files). The questionnaire e-mails and notifications lead here.
  {
    path: '/brands/:ulid/questionnaire',
    name: 'brands.questionnaire',
    component: () => import('@/modules/brands/pages/BrandQuestionnairePage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/brands/:ulid/edit',
    name: 'brands.edit',
    component: () => import('@/modules/brands/pages/BrandEditPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-1.1 — a wave of a brand. The page redirects to the brand while `features.waves` is off.
  {
    path: '/brands/:ulid/waves/:waveUlid',
    name: 'waves.detail',
    component: () => import('@/modules/waves/pages/WaveDetailPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-7.1 (R4) — the wave's Editing tab: its jobs (assign, due day, notes, questions) and its editing settings. The page leaves for the
  // wave unless `features.editing` is true.
  {
    path: '/brands/:ulid/waves/:waveUlid/editing',
    name: 'waves.editing',
    component: () => import('@/modules/editing/pages/WaveEditingPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-7.2 — the wave's deliverables (frame 05 where it applies), read only for every agency role.
  {
    path: '/brands/:ulid/waves/:waveUlid/deliverables',
    name: 'waves.deliverables',
    component: () => import('@/modules/editing/pages/WaveDeliverablesPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-8X — where the wave is: its steps, its rounds and what comes next, read only for every agency role. The page leaves for the wave
  // unless `features.editing` is true.
  {
    path: '/brands/:ulid/waves/:waveUlid/progress',
    name: 'waves.progress',
    component: () => import('@/modules/editing/pages/WaveProgressPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-7.3 — the agency's review of one editing job (no frame: built from frames 06 and 15). Every agency role reviews; the page
  // leaves for the wave unless `features.editing` is true.
  {
    path: '/brands/:ulid/waves/:waveUlid/editing/jobs/:jobUlid/review',
    name: 'waves.editing.review',
    component: () => import('@/modules/editing/pages/AgencyReviewPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-8 Session B — one client batch of a wave: what the brand has, its states and marks, Withdraw and Send again, and the brand's
  // feedback (decisions, the client conversation, Send to editor). The page leaves for the wave unless `features.client_ad_review` is true.
  {
    path: '/brands/:ulid/waves/:waveUlid/client-batches/:batchUlid',
    name: 'waves.client-batch',
    component: () => import('@/modules/editing/pages/ClientBatchPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-8 walk ruling R.6.2 — one ad of a client batch: the sent version in the review player, with the client conversation and the
  // internal one side by side. The page leaves for the wave unless `features.client_ad_review` is true.
  {
    path: '/brands/:ulid/waves/:waveUlid/client-batches/:batchUlid/ads/:itemUlid',
    name: 'waves.client-batch.ad',
    component: () => import('@/modules/editing/pages/ClientBatchAdPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-2.1 — the Strategy & Scripts workspace of a wave. The page leaves for the wave (or the brand) unless
  // `features.strategy` is true, which needs `waves_enabled` AND `strategy_enabled`.
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy',
    name: 'strategy.index',
    // PL-2.5: opens the first step not done (and its first market not done); a direct address to a step is unchanged.
    component: () => import('@/modules/strategy/pages/StrategyEntryPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/usps',
    name: 'strategy.usps',
    component: () => import('@/modules/strategy/pages/StrategyPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/personas',
    name: 'strategy.personas',
    component: () => import('@/modules/strategy/pages/StrategyPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-2.2 — step 3, the messaging matrix. Same page and same flag rule as the two steps above.
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/matrix',
    name: 'strategy.matrix',
    component: () => import('@/modules/strategy/pages/StrategyPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-2.3 — step 4, the concepts. Same page and same flag rule as the steps above.
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/concepts',
    name: 'strategy.concepts',
    component: () => import('@/modules/strategy/pages/StrategyPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-3.1 — step 5, the creators. Same page; it leaves for the wave unless `features.creators_scripts` is true.
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/creators',
    name: 'strategy.creators',
    component: () => import('@/modules/strategy/pages/StrategyPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-3.2a — step 6, the scripts. Same page and the same flag rule as step 5.
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/scripts',
    name: 'strategy.scripts',
    component: () => import('@/modules/strategy/pages/StrategyPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  // PL-4.2 — "Preview as client": the portal's own read-only views, fed from the preview routes. Any agency role. It leaves for the
  // wave unless all four flags are on.
  {
    path: '/brands/:ulid/waves/:waveUlid/strategy/preview',
    name: 'strategy.preview',
    component: () => import('@/modules/strategy/pages/ClientPreviewPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Campaigns ──────────────────────────────────────────────────────────────
  // Sprint 8 Chunk 1. Any agency member may view (list/detail); create + the
  // detail Settings tab are admin/manager-gated (backend + UI). Same agency-
  // shell guard chain; not MFA-gated. All three names are pinned into the
  // requireAgencyUser arch-test's expected set.
  {
    path: '/campaigns',
    name: 'campaigns.list',
    component: () => import('@/modules/campaigns/pages/CampaignListPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/campaigns/new',
    name: 'campaigns.create',
    component: () => import('@/modules/campaigns/pages/CampaignCreatePage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/campaigns/:ulid',
    name: 'campaigns.detail',
    component: () => import('@/modules/campaigns/pages/CampaignDetailPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Talent pools ───────────────────────────────────────────────────────────
  // Sprint 6 Chunk 2b. Mirrors the brands block: any agency member may view;
  // create/edit gated by role in the UI + backend. NOT MFA-gated (pools are
  // non-admin — pinned out of the MFA arch-test's gated set).
  {
    path: '/talent-pools',
    name: 'pools.list',
    component: () => import('@/modules/pools/pages/PoolListPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/talent-pools/new',
    name: 'pools.create',
    component: () => import('@/modules/pools/pages/PoolCreatePage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/talent-pools/:ulid',
    name: 'pools.detail',
    component: () => import('@/modules/pools/pages/PoolDetailPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },
  {
    path: '/talent-pools/:ulid/edit',
    name: 'pools.edit',
    component: () => import('@/modules/pools/pages/PoolEditPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Agency Files library (AH-091, chunk A) ─────────────────────────────────
  // A standalone, tenant-scoped document library — upload, list, delete.
  // Any agency member may view/upload; delete is admin + manager only (backend
  // `AgencyFilePolicy` enforces; the page hides the affordance for staff). No
  // detail page, no preview, no folders — the "not-Drive" fence (D6/D7). Same
  // agency-shell guard chain; not MFA-gated.
  {
    path: '/files',
    name: 'files.list',
    component: () => import('@/modules/files/pages/AgencyFilesPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Agency users / invitations ────────────────────────────────────────────
  // Visible only to agency_admin (route guard + UI gating).
  //
  // Sprint 3 Chunk 4 sub-step 5 — the MFA policy gate lands on
  // admin-gated agency routes per Sprint 2 § e carry-forward. Order
  // mirrors the chunk-7.1 admin SPA chain: requireAuth → MFA gate
  // → requireAgencyAdmin. An admin user who hasn't enrolled 2FA is
  // bounced to /auth/2fa/enable before the route renders. Non-admin
  // routes (app.dashboard, brands.*, settings) are NOT MFA-gated in
  // Phase 1 — Sprint 4+ may broaden this if any of them grows a
  // state-flipping admin surface.
  //
  // AH-087 swapped `requireMfaEnrolled` → `requireMfaUnlessExempt` here and
  // on creator-invitations.bulk: same behaviour for everyone who is not
  // explicitly exempted (the column is NULL for the whole existing
  // population), plus the per-user exemption branch. `requireMfaEnrolled`
  // remains the PRECONDITION gate on auth.2fa.disable, which must not
  // honour exemptions — you cannot disable 2FA you never set up.
  {
    path: '/agency-users',
    name: 'agency-users.list',
    component: () => import('@/modules/agency-users/pages/AgencyUsersPage.vue'),
    meta: {
      layout: 'agency',
      guards: [
        'requireAuth',
        'requireAgencyUser',
        'requireAgencyMember',
        'requireMfaUnlessExempt',
        'requireAgencyAdmin',
      ],
    },
  },

  // ── Bulk creator invitations ─────────────────────────────────────────────
  // Sprint 3 Chunk 4 sub-step 11 — CSV-driven prospect creator bulk-invite.
  // Admin-only (matches the backend's BulkInviteController::authorizeAdmin
  // role check). The guard chain mirrors agency-users.list — requireAuth →
  // requireMfaUnlessExempt → requireAgencyAdmin — so 2FA is enforced before
  // an admin can ship invitations, unless that admin is exempt (AH-087).
  {
    path: '/creator-invitations/bulk',
    name: 'creator-invitations.bulk',
    component: () => import('@/modules/creator-invitations/pages/BulkInvitePage.vue'),
    meta: {
      layout: 'agency',
      guards: [
        'requireAuth',
        'requireAgencyUser',
        'requireAgencyMember',
        'requireMfaUnlessExempt',
        'requireAgencyAdmin',
      ],
    },
  },

  // ── Settings ──────────────────────────────────────────────────────────────
  // Visible to all roles; editable by admin only (backend + UI enforced).
  {
    path: '/settings',
    name: 'settings',
    component: () => import('@/modules/settings/pages/SettingsPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Notifications archive ───────────────────────────────────────────────────
  // S11.0 Ch3a (D-2) — the agency-shell full paginated notification feed. The
  // app-bar bell's dropdown is the recent slice; this is the archive. Any agency
  // member may view (the API is owner-scoped to the auth user); not MFA-gated.
  // The creator shell has a parallel `/creator/notifications` route rendering
  // the SAME shell-agnostic NotificationsPage. Pinned into the requireAgencyUser
  // arch-test's expected set.
  {
    path: '/notifications',
    name: 'notifications',
    component: () => import('@/modules/notifications/pages/NotificationsPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Notification preferences (S11.0 Ch3b) ───────────────────────────────────
  // The first user self-write surface. Owner-scoped to the auth user (no agency
  // id), reached from the user-menu "Notification settings" item. The creator
  // shell has a parallel `/creator/notifications/preferences` route rendering the
  // SAME shell-agnostic page. Added to the requireAgencyUser arch-test set.
  {
    path: '/notifications/preferences',
    name: 'notifications.preferences',
    component: () => import('@/modules/notifications/pages/NotificationPreferencesPage.vue'),
    meta: { layout: 'agency', guards: ['requireAuth', 'requireAgencyUser', 'requireAgencyMember'] },
  },

  // ── Accept invitation ─────────────────────────────────────────────────────
  // Public landing page. Auth state is detected inside the page.
  // No layout guard — this renders inside AgencyLayout only if authenticated,
  // and falls back to a minimal layout for unauthenticated visitors.
  // Using AuthLayout keeps it simple for unauthenticated state.
  //
  // D-7 exception: this is the ONE appRoutes entry that does NOT carry
  // `requireAgencyUser`. It's a public pre-auth landing (layout: 'auth', no
  // requireAuth), so the agency-shell guard cannot run here — the page resolves
  // auth itself. The arch-test excludes it explicitly.
  {
    path: '/accept-invitation',
    name: 'accept-invitation',
    component: () => import('@/modules/agency-users/pages/AcceptInvitationPage.vue'),
    meta: { layout: 'auth' },
  },
]

/**
 * PL-7.1 (plan §3 "Web") — the video editor's workspace. Every route has `layout: 'editor'` and the chain
 * `requireAuth → requireEditor`; the architecture test pins both. An editor reaches nothing of the agency shell
 * (`requireNotEditor` there); everyone else is sent from here to the agency home. The job address `/editor/jobs/:jobUlid`
 * is the one the "job assigned" mail links to.
 */
export const editorRoutes: RouteRecordRaw[] = [
  {
    path: '/editor',
    redirect: '/editor/jobs',
  },
  {
    path: '/editor/jobs',
    name: 'editor.jobs',
    component: () => import('@/modules/editing/pages/EditorJobsPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/pool',
    name: 'editor.pool',
    component: () => import('@/modules/editing/pages/EditorPoolPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/jobs/:jobUlid',
    name: 'editor.job',
    component: () => import('@/modules/editing/pages/EditorJobPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  // PL-7.2 — the job's upload page (frame 03), and the deliverables of the editor's own waves, read only (Q21).
  {
    path: '/editor/jobs/:jobUlid/upload',
    name: 'editor.job.upload',
    component: () => import('@/modules/editing/pages/EditorUploadPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  // PL-7.3 — the editor's revision rounds: the list of jobs sent back, and one job's round (frame 06). The "changes requested" mail
  // links to `/editor/jobs/:jobUlid/revisions`.
  {
    path: '/editor/revisions',
    name: 'editor.revisions',
    component: () => import('@/modules/editing/pages/EditorRevisionsPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/jobs/:jobUlid/revisions',
    name: 'editor.job.revisions',
    component: () => import('@/modules/editing/pages/EditorRevisionPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/deliverables',
    name: 'editor.deliverables',
    component: () => import('@/modules/editing/pages/EditorDeliverablesPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/settings',
    name: 'editor.settings',
    component: () => import('@/modules/editing/pages/EditorSettingsPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/notifications',
    name: 'editor.notifications',
    component: () => import('@/modules/notifications/pages/NotificationsPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/notifications/preferences',
    name: 'editor.notifications.preferences',
    component: () => import('@/modules/notifications/pages/NotificationPreferencesPage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
  {
    path: '/editor/not-available',
    name: 'editor.not-available',
    component: () => import('@/modules/editing/pages/EditorNotAvailablePage.vue'),
    meta: { layout: 'editor', guards: ['requireAuth', 'requireEditor'] },
  },
]

/**
 * PL-7.1 walk fix (A1, Pedram's ruling 2026-12-08) — the one plain page for a signed-in person with no workspace (no live agency
 * membership, not a creator): one sentence and Sign out. `requireAuth` sends such a person here from every signed-in address; the
 * page itself fetches nothing.
 */
export const workspaceRoutes: RouteRecordRaw[] = [
  {
    path: '/no-workspace',
    name: 'workspace.none',
    component: () => import('./pages/NoWorkspacePage.vue'),
    meta: { layout: 'auth', guards: ['requireAuth', 'requireNoWorkspace'] },
  },
]

export const errorRoutes: RouteRecordRaw[] = [
  // Terminal error route for the bootstrap-failed branch. Chosen over a
  // global app-level error boundary so the URL itself is deep-linkable
  // from logs / Sentry breadcrumbs (chunk-6.5 pre-answered Q1).
  {
    path: '/error/auth-bootstrap',
    name: 'error.auth-bootstrap',
    component: () => import('./pages/AuthBootstrapErrorPage.vue'),
    meta: { layout: 'error' },
  },
]

/**
 * The full route table the main SPA mounts. Order matters only for
 * route-name collisions, of which there are none.
 *
 * Sprint 3 Chunk 3 sub-step 2: onboarding + creators routes joined.
 */
export const routes: RouteRecordRaw[] = [
  ...authRoutes,
  ...appRoutes,
  ...editorRoutes,
  ...onboardingRoutes,
  ...creatorsRoutes,
  ...impersonationRoutes,
  ...workspaceRoutes,
  ...errorRoutes,
]
