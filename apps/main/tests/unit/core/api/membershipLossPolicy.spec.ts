/**
 * PL-7.1 walk fix (A1) — the policy that notices a removal while a page is open. One value per case; each "does nothing" case has
 * the positive control (the first case) that does act.
 */
import type { User } from '@catalyst/api-client'
import { describe, expect, it, vi } from 'vitest'

import {
  MIN_INTERVAL_MS,
  createMembershipLossPolicy,
  isUnderAgency,
} from '@/core/api/membershipLossPolicy'

const AGENCY = '01AGENCYAAAAAAAAAAAAAAAAAA'
const OTHER = '01AGENCYBBBBBBBBBBBBBBBBBB'

function user(userType: string, agencyIds: string[]): User {
  return {
    id: '01USER',
    type: 'user',
    attributes: { user_type: userType },
    relationships: {
      agency_memberships: {
        data: agencyIds.map((id) => ({ agency_id: id, agency_name: 'A', role: 'agency_editor' })),
      },
    },
  } as unknown as User
}

function setup(opts: { me: User | Error; current?: string | null; signedIn?: boolean }) {
  const setUser = vi.fn()
  const replace = vi.fn(async () => undefined)
  const me = vi.fn(async () => {
    if (opts.me instanceof Error) throw opts.me
    return opts.me
  })
  let clock = 1_000_000
  const policy = createMembershipLossPolicy({
    getAgencyStore: async () => ({
      currentAgencyId: opts.current === undefined ? AGENCY : opts.current,
    }),
    getAuthStore: async () => ({
      user: opts.signedIn === false ? null : user('agency_user', [AGENCY]),
      setUser,
    }),
    getRouter: async () => ({ replace }),
    me,
    now: () => clock,
  })
  return {
    policy,
    setUser,
    replace,
    me,
    advance: (ms: number) => {
      clock += ms
    },
  }
}

describe('membershipLossPolicy', () => {
  it('a 404 under the current agency, and /me no longer lists it: stores the new /me and goes to the no-workspace page', async () => {
    const s = setup({ me: user('agency_user', []) })
    await s.policy(`/agencies/${AGENCY}/editing/jobs`)
    expect(s.me).toHaveBeenCalledTimes(1)
    expect(s.setUser).toHaveBeenCalledTimes(1)
    expect(s.replace).toHaveBeenCalledWith({ name: 'workspace.none' })
  })

  it('removed from this agency but still in another: goes to the agency home (its guards pick the place)', async () => {
    const s = setup({ me: user('agency_user', [OTHER]) })
    await s.policy(`/agencies/${AGENCY}/brands`)
    expect(s.replace).toHaveBeenCalledWith({ name: 'app.dashboard' })
  })

  it('a 404 while still a member (a missing brand or job) changes nothing', async () => {
    const s = setup({ me: user('agency_user', [AGENCY]) })
    await s.policy(`/agencies/${AGENCY}/brands/01MISSING`)
    expect(s.me).toHaveBeenCalledTimes(1)
    expect(s.setUser).not.toHaveBeenCalled()
    expect(s.replace).not.toHaveBeenCalled()
  })

  it('a 404 outside the current agency asks nothing (pages that work gain no request)', async () => {
    const s = setup({ me: user('agency_user', []) })
    await s.policy('/creators/01X')
    expect(s.me).not.toHaveBeenCalled()
  })

  it('a 404 under ANOTHER agency asks nothing', async () => {
    const s = setup({ me: user('agency_user', []) })
    await s.policy(`/agencies/${OTHER}/brands`)
    expect(s.me).not.toHaveBeenCalled()
  })

  it('no current agency (a creator) asks nothing', async () => {
    const s = setup({ me: user('agency_user', []), current: null })
    await s.policy(`/agencies/${AGENCY}/brands`)
    expect(s.me).not.toHaveBeenCalled()
  })

  it('signed out: asks nothing', async () => {
    const s = setup({ me: user('agency_user', []), signedIn: false })
    await s.policy(`/agencies/${AGENCY}/brands`)
    expect(s.me).not.toHaveBeenCalled()
  })

  it('asks /me at most once per interval, and again after it', async () => {
    const s = setup({ me: user('agency_user', [AGENCY]) })
    await s.policy(`/agencies/${AGENCY}/a`)
    await s.policy(`/agencies/${AGENCY}/b`)
    expect(s.me).toHaveBeenCalledTimes(1)
    s.advance(MIN_INTERVAL_MS)
    await s.policy(`/agencies/${AGENCY}/c`)
    expect(s.me).toHaveBeenCalledTimes(2)
  })

  it('a failing /me changes nothing and does not throw', async () => {
    const s = setup({ me: new Error('network') })
    await expect(s.policy(`/agencies/${AGENCY}/brands`)).resolves.toBeUndefined()
    expect(s.setUser).not.toHaveBeenCalled()
    expect(s.replace).not.toHaveBeenCalled()
  })

  it('isUnderAgency: only paths below /agencies/<id>/', () => {
    expect(isUnderAgency(`/agencies/${AGENCY}/brands`, AGENCY)).toBe(true)
    expect(isUnderAgency(`/agencies/${AGENCY}`, AGENCY)).toBe(false)
    expect(isUnderAgency(`/agencies/${AGENCY}X/brands`, AGENCY)).toBe(false)
  })
})
