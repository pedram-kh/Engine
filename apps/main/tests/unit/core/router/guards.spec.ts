/**
 * Unit tests for the route guards in `apps/main/src/core/router/guards.ts`.
 *
 * Each guard is tested in isolation against a hand-rolled minimal store
 * stub — we deliberately avoid spinning the real Pinia store here so the
 * tests stay focused on the guard's branching logic and not on the store's
 * bootstrap state machine (which has its own coverage in
 * `useAuthStore.spec.ts`).
 *
 * Coverage requirement: 100% lines / branches / functions / statements
 * (auth-flow gate per docs/02-CONVENTIONS.md § 4.3).
 */

import type { RouteLocationNormalized } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

// Module-level mock for useAgencyStore — hoisted, safe to reference in tests via vi.mocked().
// Default: no agency memberships (a pure creator). requireAgencyUser reads
// `memberships`; requireAgencyAdmin reads `isAdmin`.
vi.mock('@/core/stores/useAgencyStore', () => ({
  useAgencyStore: vi.fn(() => ({ isAdmin: false, memberships: [] })),
}))

// Module-level mock for useOnboardingStore — the requireOnboardingAccess
// guard lazy-imports the store inside its body, so we mock the import
// path the dynamic import resolves to.
const onboardingStoreStub: {
  bootstrap: ReturnType<typeof vi.fn>
  applicationStatus: 'incomplete' | 'pending' | 'approved' | 'rejected' | null
} = {
  bootstrap: vi.fn(async () => undefined),
  applicationStatus: 'incomplete',
}
vi.mock('@/modules/onboarding/stores/useOnboardingStore', () => ({
  useOnboardingStore: vi.fn(() => onboardingStoreStub),
}))

import { useAgencyStore } from '@/core/stores/useAgencyStore'

import {
  requireAuth,
  requireGuest,
  requireMfaEnrolled,
  requireMfaUnlessExempt,
  requireAgencyAdmin,
  requireOnboardingAccess,
  requireAgencyUser,
  requireAccountDeletionEnabled,
  requireAgencyMember,
  requireEditor,
  requireNoWorkspace,
  requireCreatorPages,
  hasNoWorkspace,
  guards,
  type AuthStore,
  type GuardContext,
} from '@/core/router/guards'

interface StoreOverrides {
  user?: AuthStore['user']
  bootstrapStatus?: AuthStore['bootstrapStatus']
  mfaEnrollmentRequired?: AuthStore['mfaEnrollmentRequired']
  isMfaEnrolled?: AuthStore['isMfaEnrolled']
  isMfaExempt?: AuthStore['isMfaExempt']
  bootstrap?: AuthStore['bootstrap']
}

function makeStore(overrides: StoreOverrides = {}): AuthStore {
  return {
    user: overrides.user ?? null,
    bootstrapStatus: overrides.bootstrapStatus ?? 'ready',
    mfaEnrollmentRequired: overrides.mfaEnrollmentRequired ?? false,
    isMfaEnrolled: overrides.isMfaEnrolled ?? false,
    // AH-087: the store getter defaults to false when the payload has no
    // `mfa_exempt` (unknown answer keeps the gate closed), so the stub
    // default mirrors the production default rather than being permissive.
    isMfaExempt: overrides.isMfaExempt ?? false,
    bootstrap: overrides.bootstrap ?? vi.fn(async () => undefined),
  } as unknown as AuthStore
}

function makeRoute(name: string, fullPath: string = `/${name}`): RouteLocationNormalized {
  return {
    name,
    fullPath,
    path: fullPath,
    params: {},
    query: {},
    hash: '',
    matched: [],
    meta: {},
    redirectedFrom: undefined,
  } as unknown as RouteLocationNormalized
}

function makeUser(
  overrides: Partial<{
    two_factor_enabled: boolean
    mfa_exempt: boolean
    user_type: 'creator' | 'agency_user' | 'platform_admin' | 'brand_user'
  }> = {},
) {
  return {
    type: 'users',
    id: '01HQ',
    attributes: {
      email: 'a@b.c',
      user_type: overrides.user_type ?? 'creator',
      two_factor_enabled: overrides.two_factor_enabled ?? false,
      mfa_exempt: overrides.mfa_exempt ?? false,
    },
  } as unknown as NonNullable<AuthStore['user']>
}

function makeCtx(store: AuthStore, to: RouteLocationNormalized): GuardContext {
  return { to, from: makeRoute('start', '/'), store }
}

describe('requireAuth', () => {
  it('calls bootstrap() exactly once and waits on it', async () => {
    const bootstrap = vi.fn(async () => undefined)
    const store = makeStore({ user: makeUser({ two_factor_enabled: true }), bootstrap })
    await requireAuth(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(bootstrap).toHaveBeenCalledTimes(1)
  })

  it('returns null (allow) when bootstrap resolves with a user (200 path)', async () => {
    const store = makeStore({ user: makeUser({ two_factor_enabled: true }) })
    const result = await requireAuth(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toBeNull()
  })

  it('redirects to auth.sign-in with `redirect` query when user is null (401 path)', async () => {
    const store = makeStore({ user: null })
    const result = await requireAuth(makeCtx(store, makeRoute('app.dashboard', '/dashboard?x=1')))
    expect(result).toEqual({
      name: 'auth.sign-in',
      query: { redirect: '/dashboard?x=1' },
    })
  })

  it('redirects to auth.2fa.enable when mfaEnrollmentRequired is true', async () => {
    const store = makeStore({ user: null, mfaEnrollmentRequired: true })
    const result = await requireAuth(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toEqual({ name: 'auth.2fa.enable' })
  })

  it('does NOT redirect when mfaEnrollmentRequired is true but already navigating to auth.2fa.enable', async () => {
    const store = makeStore({ user: null, mfaEnrollmentRequired: true })
    const result = await requireAuth(
      makeCtx(store, makeRoute('auth.2fa.enable', '/auth/2fa/enable')),
    )
    expect(result).toBeNull()
  })

  it('redirects to error.auth-bootstrap when bootstrapStatus is "error"', async () => {
    const store = makeStore({ user: null, bootstrapStatus: 'error' })
    const result = await requireAuth(makeCtx(store, makeRoute('app.dashboard', '/dashboard')))
    expect(result).toEqual({
      name: 'error.auth-bootstrap',
      query: { attempted: '/dashboard' },
    })
  })

  it('prioritises bootstrap-error over mfaEnrollmentRequired', async () => {
    const store = makeStore({
      user: null,
      bootstrapStatus: 'error',
      mfaEnrollmentRequired: true,
    })
    const result = await requireAuth(makeCtx(store, makeRoute('app.dashboard', '/d')))
    expect(result).toEqual({
      name: 'error.auth-bootstrap',
      query: { attempted: '/d' },
    })
  })
})

// PL-7.1 walk fix (A1, Pedram's ruling 2026-12-08): a signed-in person with no workspace gets the plain page on every signed-in
// address. One value per case; the member and the creator are the positive controls.
describe('requireAuth — no workspace', () => {
  function withMemberships(roles: string[]): void {
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: false,
      currentRole: roles[0] ?? null,
      memberships: roles.map((role) => ({ agency_id: '01HQ', agency_name: 'Acme', role })),
    } as unknown as ReturnType<typeof useAgencyStore>)
  }

  it.each([
    ['app.dashboard', '/'],
    ['brands.list', '/brands'],
    ['agency-users.list', '/team'],
    ['settings', '/settings'],
    ['editor.jobs', '/editor/jobs'],
    ['auth.2fa.enable', '/auth/2fa/enable'],
  ])(
    'an agency user with no membership at %s goes to the no-workspace page',
    async (name, path) => {
      withMemberships([])
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(await requireAuth(makeCtx(store, makeRoute(name, path)))).toEqual({
        name: 'workspace.none',
      })
    },
  )

  it('does not redirect the no-workspace page to itself', async () => {
    withMemberships([])
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    expect(
      await requireAuth(makeCtx(store, makeRoute('workspace.none', '/no-workspace'))),
    ).toBeNull()
  })

  it.each(['agency_admin', 'agency_manager', 'agency_staff', 'agency_editor'])(
    'a %s with an active membership passes (positive control)',
    async (role) => {
      withMemberships([role])
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(await requireAuth(makeCtx(store, makeRoute('brands.list', '/brands')))).toBeNull()
    },
  )

  it('a creator with no membership passes (their home is their own dashboard)', async () => {
    withMemberships([])
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    expect(await requireAuth(makeCtx(store, makeRoute('brands.list', '/brands')))).toBeNull()
  })

  it('hasNoWorkspace is false when nobody is signed in', () => {
    withMemberships([])
    expect(hasNoWorkspace(makeStore({ user: null }))).toBe(false)
  })
})

describe('requireNoWorkspace', () => {
  function withMemberships(roles: string[]): void {
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: false,
      currentRole: roles[0] ?? null,
      memberships: roles.map((role) => ({ agency_id: '01HQ', agency_name: 'Acme', role })),
    } as unknown as ReturnType<typeof useAgencyStore>)
  }

  it('lets a person with no workspace see the page', async () => {
    withMemberships([])
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    expect(
      await requireNoWorkspace(makeCtx(store, makeRoute('workspace.none', '/no-workspace'))),
    ).toBeNull()
  })

  it('sends a member (access back after a new invitation) to the agency home', async () => {
    withMemberships(['agency_editor'])
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    expect(
      await requireNoWorkspace(makeCtx(store, makeRoute('workspace.none', '/no-workspace'))),
    ).toEqual({ name: 'app.dashboard' })
  })

  it('sends a creator to their own home', async () => {
    withMemberships([])
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    expect(
      await requireNoWorkspace(makeCtx(store, makeRoute('workspace.none', '/no-workspace'))),
    ).toEqual({ name: 'onboarding.welcome-back' })
  })

  it('falls through to sign-in when no user is signed in (defensive)', async () => {
    const store = makeStore({ user: null })
    expect(
      await requireNoWorkspace(makeCtx(store, makeRoute('workspace.none', '/no-workspace'))),
    ).toEqual({ name: 'auth.sign-in' })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireNoWorkspace).toBe(requireNoWorkspace)
  })
})

describe('requireGuest', () => {
  it('returns null when no user is signed in', async () => {
    const store = makeStore({ user: null })
    const result = await requireGuest(makeCtx(store, makeRoute('auth.sign-in', '/sign-in')))
    expect(result).toBeNull()
  })

  it('redirects authenticated users to the dashboard', async () => {
    const store = makeStore({ user: makeUser({ two_factor_enabled: true }) })
    const result = await requireGuest(makeCtx(store, makeRoute('auth.sign-in', '/sign-in')))
    expect(result).toEqual({ name: 'app.dashboard' })
  })

  it('does not call bootstrap()', async () => {
    const bootstrap = vi.fn(async () => undefined)
    const store = makeStore({ user: null, bootstrap })
    await requireGuest(makeCtx(store, makeRoute('auth.sign-in', '/sign-in')))
    expect(bootstrap).not.toHaveBeenCalled()
  })

  // PL-7.1 walk fix (A2): the invitation link opened while signed in goes on to the invitation page, values unchanged.
  describe('a signed-in person opening the team-invitation link', () => {
    function invitationRoute(query: Record<string, string>, name = 'auth.agency-sign-in') {
      const route = makeRoute(name, '/agency/sign-in')
      return { ...route, query } as unknown as RouteLocationNormalized
    }

    it('goes on to the invitation page with the token and agency forwarded unchanged', async () => {
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      const to = invitationRoute({ token: 'tok-123', agency: '01AG' })
      expect(await requireGuest(makeCtx(store, to))).toEqual({
        name: 'accept-invitation',
        query: { token: 'tok-123', agency: '01AG' },
      })
    })

    it('without a token goes home (one missing value per case)', async () => {
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(await requireGuest(makeCtx(store, invitationRoute({ agency: '01AG' })))).toEqual({
        name: 'app.dashboard',
      })
    })

    it('without an agency goes home', async () => {
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(await requireGuest(makeCtx(store, invitationRoute({ token: 'tok-123' })))).toEqual({
        name: 'app.dashboard',
      })
    })

    it('on the ordinary sign-in page goes home, even with the two values', async () => {
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      const to = invitationRoute({ token: 'tok-123', agency: '01AG' }, 'auth.sign-in')
      expect(await requireGuest(makeCtx(store, to))).toEqual({ name: 'app.dashboard' })
    })

    it('signed out: the sign-in page opens (the page forwards after the sign-in)', async () => {
      const store = makeStore({ user: null })
      const to = invitationRoute({ token: 'tok-123', agency: '01AG' })
      expect(await requireGuest(makeCtx(store, to))).toBeNull()
    })
  })
})

describe('requireMfaEnrolled', () => {
  it('returns null when the user is signed in AND has MFA enrolled', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: true }),
      isMfaEnrolled: true,
    })
    const result = await requireMfaEnrolled(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toBeNull()
  })

  it('redirects to auth.2fa.enable when the user is signed in but has not enrolled MFA', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: false }),
      isMfaEnrolled: false,
    })
    const result = await requireMfaEnrolled(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toEqual({ name: 'auth.2fa.enable' })
  })

  it('redirects to auth.sign-in when no user is signed in (defensive fall-through)', async () => {
    const store = makeStore({ user: null, isMfaEnrolled: false })
    const result = await requireMfaEnrolled(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toEqual({ name: 'auth.sign-in' })
  })

  /**
   * AH-087 — the precondition gate must NOT honour an exemption. Its only
   * caller is the 2FA-disable page: an exempt, un-enrolled user sent there
   * would land on a page with nothing to disable.
   */
  it('still redirects an EXEMPT un-enrolled user (the precondition gate ignores exemptions)', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: false, mfa_exempt: true }),
      isMfaEnrolled: false,
      isMfaExempt: true,
    })
    const result = await requireMfaEnrolled(
      makeCtx(store, makeRoute('auth.2fa.disable', '/auth/2fa/disable')),
    )
    expect(result).toEqual({ name: 'auth.2fa.enable' })
  })
})

/**
 * AH-087 — the MFA POLICY gate, and the chunk's central inertness proof.
 *
 * The first two cases below are the whole risk of this chunk: for every user
 * who has NOT been explicitly exempted (which, at deploy, is every user —
 * `users.mfa_exempted_at` is NULL for the entire population and nothing
 * backfills it), this guard must behave exactly as `requireMfaEnrolled` did.
 * Same allow, same redirect, same target.
 */
describe('requireMfaUnlessExempt', () => {
  it('INERTNESS: a non-exempt enrolled user is allowed, exactly as before', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: true }),
      isMfaEnrolled: true,
      isMfaExempt: false,
    })
    const result = await requireMfaUnlessExempt(
      makeCtx(store, makeRoute('agency-users.list', '/agency-users')),
    )
    expect(result).toBeNull()
  })

  it('INERTNESS: a non-exempt un-enrolled user is redirected to auth.2fa.enable, exactly as before', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: false }),
      isMfaEnrolled: false,
      isMfaExempt: false,
    })
    const result = await requireMfaUnlessExempt(
      makeCtx(store, makeRoute('agency-users.list', '/agency-users')),
    )
    expect(result).toEqual({ name: 'auth.2fa.enable' })
  })

  it('matches requireMfaEnrolled for every non-exempt combination (byte-identical default population)', async () => {
    for (const enrolled of [true, false]) {
      const overrides = {
        user: makeUser({ two_factor_enabled: enrolled }),
        isMfaEnrolled: enrolled,
        isMfaExempt: false,
      }
      const route = makeRoute('agency-users.list', '/agency-users')
      const legacy = await requireMfaEnrolled(makeCtx(makeStore(overrides), route))
      const policy = await requireMfaUnlessExempt(makeCtx(makeStore(overrides), route))
      expect(policy).toEqual(legacy)
    }
  })

  it('allows an EXEMPT un-enrolled user through (the only behavioural change)', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: false, mfa_exempt: true }),
      isMfaEnrolled: false,
      isMfaExempt: true,
    })
    const result = await requireMfaUnlessExempt(
      makeCtx(store, makeRoute('agency-users.list', '/agency-users')),
    )
    expect(result).toBeNull()
  })

  it('allows an EXEMPT enrolled user through (exemption removes the requirement, not the enrollment)', async () => {
    const store = makeStore({
      user: makeUser({ two_factor_enabled: true, mfa_exempt: true }),
      isMfaEnrolled: true,
      isMfaExempt: true,
    })
    const result = await requireMfaUnlessExempt(
      makeCtx(store, makeRoute('agency-users.list', '/agency-users')),
    )
    expect(result).toBeNull()
  })

  it('redirects to auth.sign-in when no user is signed in (defensive fall-through)', async () => {
    const store = makeStore({ user: null, isMfaEnrolled: false, isMfaExempt: true })
    const result = await requireMfaUnlessExempt(
      makeCtx(store, makeRoute('agency-users.list', '/agency-users')),
    )
    expect(result).toEqual({ name: 'auth.sign-in' })
  })
})

describe('requireAgencyAdmin', () => {
  it('returns null (allow) when the user has agency_admin role', async () => {
    vi.mocked(useAgencyStore).mockReturnValue({ isAdmin: true } as ReturnType<
      typeof useAgencyStore
    >)
    const store = makeStore({ user: makeUser() })
    const result = await requireAgencyAdmin(
      makeCtx(store, makeRoute('agency-users', '/agency-users')),
    )
    expect(result).toBeNull()
  })

  it('redirects to brands.list when the user is NOT agency_admin', async () => {
    vi.mocked(useAgencyStore).mockReturnValue({ isAdmin: false } as ReturnType<
      typeof useAgencyStore
    >)
    const store = makeStore({ user: makeUser() })
    const result = await requireAgencyAdmin(
      makeCtx(store, makeRoute('agency-users', '/agency-users')),
    )
    expect(result).toEqual({ name: 'brands.list' })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireAgencyAdmin).toBe(requireAgencyAdmin)
  })
})

describe('requireOnboardingAccess', () => {
  beforeEach(() => {
    onboardingStoreStub.bootstrap.mockClear()
    onboardingStoreStub.applicationStatus = 'incomplete'
  })

  it('returns null (allow) for a creator with application_status=incomplete', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    onboardingStoreStub.applicationStatus = 'incomplete'
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toBeNull()
    expect(onboardingStoreStub.bootstrap).toHaveBeenCalledTimes(1)
  })

  it('redirects non-creator users to the agency dashboard', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toEqual({ name: 'app.dashboard' })
    expect(onboardingStoreStub.bootstrap).not.toHaveBeenCalled()
  })

  it('redirects platform_admin users to the agency dashboard', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'platform_admin' }) })
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toEqual({ name: 'app.dashboard' })
  })

  it('redirects a submitted creator to /creator/dashboard', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    onboardingStoreStub.applicationStatus = 'pending'
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toEqual({ name: 'creator.dashboard' })
  })

  it('redirects an approved creator to /creator/dashboard', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    onboardingStoreStub.applicationStatus = 'approved'
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toEqual({ name: 'creator.dashboard' })
  })

  it('redirects a rejected creator to /creator/dashboard', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    onboardingStoreStub.applicationStatus = 'rejected'
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toEqual({ name: 'creator.dashboard' })
  })

  it('falls through to sign-in when no user is signed in (defensive)', async () => {
    const store = makeStore({ user: null })
    const result = await requireOnboardingAccess(
      makeCtx(store, makeRoute('onboarding.profile', '/onboarding/profile')),
    )
    expect(result).toEqual({ name: 'auth.sign-in' })
    expect(onboardingStoreStub.bootstrap).not.toHaveBeenCalled()
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireOnboardingAccess).toBe(requireOnboardingAccess)
  })
})

describe('requireAgencyUser', () => {
  beforeEach(() => {
    // Reset the shared agency-store mock the requireAgencyAdmin block mutates
    // via mockReturnValue, back to the "pure creator" default (no memberships).
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: false,
      memberships: [],
    } as unknown as ReturnType<typeof useAgencyStore>)
  })

  it('redirects a membership-less creator to onboarding.welcome-back', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    const result = await requireAgencyUser(makeCtx(store, makeRoute('roster.list', '/roster')))
    expect(result).toEqual({ name: 'onboarding.welcome-back' })
  })

  it('allows a creator WITH an agency membership through (agency teammate)', async () => {
    // A teammate who signed up via the public form (user_type stays "creator")
    // and then accepted an agency invitation holds ≥1 membership.
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: false,
      memberships: [{ agency_id: '01HQ', agency_name: 'Acme', role: 'agency_staff' }],
    } as unknown as ReturnType<typeof useAgencyStore>)
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    const result = await requireAgencyUser(makeCtx(store, makeRoute('roster.list', '/roster')))
    expect(result).toBeNull()
  })

  it('allows an agency_user through (returns null)', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    const result = await requireAgencyUser(makeCtx(store, makeRoute('roster.list', '/roster')))
    expect(result).toBeNull()
  })

  it('allows a platform_admin through (returns null)', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'platform_admin' }) })
    const result = await requireAgencyUser(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toBeNull()
  })

  it('allows a brand_user through (returns null)', async () => {
    const store = makeStore({ user: makeUser({ user_type: 'brand_user' }) })
    const result = await requireAgencyUser(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toBeNull()
  })

  it('falls through to sign-in when no user is signed in (defensive)', async () => {
    const store = makeStore({ user: null })
    const result = await requireAgencyUser(makeCtx(store, makeRoute('roster.list', '/roster')))
    expect(result).toEqual({ name: 'auth.sign-in' })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireAgencyUser).toBe(requireAgencyUser)
  })
})

describe('requireAccountDeletionEnabled (AH-104b-del B4)', () => {
  function userWith(features: unknown) {
    const user = makeUser({ user_type: 'creator' })
    ;(user.attributes as unknown as Record<string, unknown>)['features'] = features
    return user
  }

  it('lets a creator through when the server says the feature is on', async () => {
    const store = makeStore({ user: userWith({ account_deletion: true }) })
    const result = await requireAccountDeletionEnabled(
      makeCtx(store, makeRoute('creator.security', '/creator/security')),
    )
    expect(result).toBeNull()
  })

  it('sends the creator to the dashboard when the feature is off', async () => {
    const store = makeStore({ user: userWith({ account_deletion: false }) })
    const result = await requireAccountDeletionEnabled(
      makeCtx(store, makeRoute('creator.security', '/creator/security')),
    )
    expect(result).toEqual({ name: 'creator.dashboard' })
  })

  it('treats a response without `features` (an older payload) as off', async () => {
    const store = makeStore({ user: userWith(undefined) })
    const result = await requireAccountDeletionEnabled(
      makeCtx(store, makeRoute('creator.security', '/creator/security')),
    )
    expect(result).toEqual({ name: 'creator.dashboard' })
  })

  it('falls through to sign-in when no user is signed in (defensive)', async () => {
    const store = makeStore({ user: null })
    const result = await requireAccountDeletionEnabled(
      makeCtx(store, makeRoute('creator.security', '/creator/security')),
    )
    expect(result).toEqual({ name: 'auth.sign-in' })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireAccountDeletionEnabled).toBe(requireAccountDeletionEnabled)
  })
})

// PL-7.1 (plan §3 "Web") — the agency-shell gate: an ACTIVE membership whose role is not editor (walk fix A1). One value per case;
// each "refused" case has its positive control.
describe('requireAgencyMember', () => {
  function asRole(role: string | null): void {
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: role === 'agency_admin',
      currentRole: role,
      memberships: role === null ? [] : [{ agency_id: '01HQ', agency_name: 'Acme', role }],
    } as unknown as ReturnType<typeof useAgencyStore>)
  }

  it('sends an editor at any agency address to the plain "not available" page', async () => {
    asRole('agency_editor')
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    const result = await requireAgencyMember(makeCtx(store, makeRoute('brands.list', '/brands')))
    expect(result).toEqual({ name: 'editor.not-available' })
  })

  it('sends an editor at "/" (the agency home, where sign-in lands) to My jobs', async () => {
    asRole('agency_editor')
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    const result = await requireAgencyMember(makeCtx(store, makeRoute('app.dashboard', '/')))
    expect(result).toEqual({ name: 'editor.jobs' })
  })

  it.each(['agency_admin', 'agency_manager', 'agency_staff'])(
    'lets a %s through (positive control)',
    async (role) => {
      asRole(role)
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(
        await requireAgencyMember(makeCtx(store, makeRoute('brands.list', '/brands'))),
      ).toBeNull()
      expect(await requireAgencyMember(makeCtx(store, makeRoute('app.dashboard', '/')))).toBeNull()
    },
  )

  // Walk fix A1: before the fix this case passed (null), and a removed member saw the agency shell.
  it.each(['brands.list', 'app.dashboard', 'agency-users.list', 'settings'])(
    'sends an agency user with NO membership at %s to the no-workspace page',
    async (name) => {
      asRole(null)
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(await requireAgencyMember(makeCtx(store, makeRoute(name, `/${name}`)))).toEqual({
        name: 'workspace.none',
      })
    },
  )

  it('sends a creator with no membership to their own home (defensive; requireAgencyUser comes first)', async () => {
    asRole(null)
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    expect(await requireAgencyMember(makeCtx(store, makeRoute('brands.list', '/brands')))).toEqual({
      name: 'onboarding.welcome-back',
    })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireAgencyMember).toBe(requireAgencyMember)
  })
})

describe('requireCreatorPages (PL-9.1 walk fix F1)', () => {
  const at = (store: AuthStore) =>
    requireCreatorPages(makeCtx(store, makeRoute('creator.dashboard', '/creator/dashboard')))
  function asRole(role: string | null): void {
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: role === 'agency_admin',
      currentRole: role,
      memberships: role === null ? [] : [{ agency_id: '01HQ', agency_name: 'Acme', role }],
    } as unknown as ReturnType<typeof useAgencyStore>)
  }

  it.each(['agency_user', 'creator'] as const)(
    'sends an editor to My jobs (account type %s)',
    async (user_type) => {
      asRole('agency_editor')
      expect(await at(makeStore({ user: makeUser({ user_type }) }))).toEqual({
        name: 'editor.jobs',
      })
    },
  )

  it.each(['agency_admin', 'agency_manager', 'agency_staff'])(
    'sends a %s to the agency home',
    async (role) => {
      asRole(role)
      expect(await at(makeStore({ user: makeUser({ user_type: 'agency_user' }) }))).toEqual({
        name: 'app.dashboard',
      })
    },
  )

  it.each([null, 'agency_staff'])(
    'lets a creator in (agency role: %s), as before',
    async (role) => {
      asRole(role)
      expect(await at(makeStore({ user: makeUser({ user_type: 'creator' }) }))).toBeNull()
    },
  )

  it('falls through to sign-in when no user is signed in (defensive)', async () => {
    asRole(null)
    expect(await at(makeStore({ user: null }))).toEqual({ name: 'auth.sign-in' })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireCreatorPages).toBe(requireCreatorPages)
  })
})

describe('requireEditor', () => {
  function asRole(role: string | null): void {
    vi.mocked(useAgencyStore).mockReturnValue({
      isAdmin: role === 'agency_admin',
      currentRole: role,
      memberships: role === null ? [] : [{ agency_id: '01HQ', agency_name: 'Acme', role }],
    } as unknown as ReturnType<typeof useAgencyStore>)
  }

  it('lets an editor in', async () => {
    asRole('agency_editor')
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    expect(await requireEditor(makeCtx(store, makeRoute('editor.jobs', '/editor/jobs')))).toBeNull()
  })

  it.each(['agency_admin', 'agency_manager', 'agency_staff'])(
    'sends a %s to the agency home',
    async (role) => {
      asRole(role)
      const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
      expect(await requireEditor(makeCtx(store, makeRoute('editor.jobs', '/editor/jobs')))).toEqual(
        {
          name: 'app.dashboard',
        },
      )
    },
  )

  it('sends a creator with no membership to the agency home (which sends them on to their own)', async () => {
    asRole(null)
    const store = makeStore({ user: makeUser({ user_type: 'creator' }) })
    expect(await requireEditor(makeCtx(store, makeRoute('editor.jobs', '/editor/jobs')))).toEqual({
      name: 'app.dashboard',
    })
  })

  // Walk fix A1: an editor whose membership was removed has no role; the editor workspace sends them to the no-workspace page.
  it('sends an agency user with NO membership to the no-workspace page', async () => {
    asRole(null)
    const store = makeStore({ user: makeUser({ user_type: 'agency_user' }) })
    expect(await requireEditor(makeCtx(store, makeRoute('editor.jobs', '/editor/jobs')))).toEqual({
      name: 'workspace.none',
    })
  })

  it('falls through to sign-in when no user is signed in (defensive)', async () => {
    asRole('agency_editor')
    const store = makeStore({ user: null })
    expect(await requireEditor(makeCtx(store, makeRoute('editor.jobs', '/editor/jobs')))).toEqual({
      name: 'auth.sign-in',
    })
  })

  it('is registered in the guards registry', () => {
    expect(guards.requireEditor).toBe(requireEditor)
  })
})

describe('guards registry', () => {
  it('maps each symbolic name to the correct function reference', () => {
    expect(guards.requireAuth).toBe(requireAuth)
    expect(guards.requireGuest).toBe(requireGuest)
    expect(guards.requireMfaEnrolled).toBe(requireMfaEnrolled)
    expect(guards.requireMfaUnlessExempt).toBe(requireMfaUnlessExempt)
    expect(guards.requireAgencyAdmin).toBe(requireAgencyAdmin)
    expect(guards.requireOnboardingAccess).toBe(requireOnboardingAccess)
    expect(guards.requireAgencyUser).toBe(requireAgencyUser)
  })
})
