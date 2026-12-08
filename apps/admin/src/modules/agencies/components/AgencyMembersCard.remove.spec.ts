/**
 * AgencyMembersCard — PL-7.1 Part R, "Remove from agency" (Pedram's rulings R-1 to R-7).
 *
 *   - the action is drawn only when the members index announces it (`meta.member_removal`, the flag); without it the row menu has
 *     no Remove item and no removal request can start;
 *   - a reason of at least 10 characters before Confirm is enabled; the reason is sent as typed (trimmed);
 *   - on success the row leaves the table and the page gets the success message;
 *   - the last-admin refusal is shown in the dialog in plain words and the row stays.
 */

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/agencies/api/agencies.api', async () => {
  const actual = await vi.importActual<typeof import('@/modules/agencies/api/agencies.api')>(
    '@/modules/agencies/api/agencies.api',
  )
  return {
    ...actual,
    adminAgenciesApi: {
      list: vi.fn(),
      show: vi.fn(),
      suspend: vi.fn(),
      reactivate: vi.fn(),
      members: vi.fn(),
      resetMemberTwoFactor: vi.fn(),
      exemptMemberFromTwoFactor: vi.fn(),
      removeMemberTwoFactorExemption: vi.fn(),
      removeMember: vi.fn(),
    },
  }
})

import { ApiError } from '@catalyst/api-client'

import { adminAgenciesApi, type AdminAgencyMember } from '@/modules/agencies/api/agencies.api'

import { mountAgencyPage } from '../../../../tests/unit/helpers/mountAgencyPage'
import AgencyMembersCard from './AgencyMembersCard.vue'

const AGENCY = '01HQAGENCY'
const ID = '01HQMEMBER1'

function member(role = 'agency_editor'): AdminAgencyMember {
  return {
    id: ID,
    type: 'agency_members',
    attributes: {
      user_id: ID,
      name: 'Dana Reyes',
      email: 'dana@acme.test',
      role,
      status: 'active',
      joined_at: '2026-03-01T00:00:00Z',
      last_active_at: null,
      is_mfa_enrolled: false,
      is_mfa_exempt: false,
      mfa_exempted_at: null,
      mfa_exemption_reason: null,
    },
  } as AdminAgencyMember
}

async function mountCard(removal: boolean, role = 'agency_editor') {
  vi.mocked(adminAgenciesApi.members).mockResolvedValue({
    data: [member(role)],
    meta: {
      total: 1,
      page: 1,
      per_page: 25,
      last_page: 1,
      ...(removal ? { member_removal: true as const } : {}),
    },
  })
  const h = await mountAgencyPage(AgencyMembersCard, {
    initialRoute: { name: 'app.agencies.detail', params: { ulid: AGENCY } },
    props: { agencyUlid: AGENCY },
  })
  await flushPromises()
  return h
}

const el = <T extends Element = HTMLElement>(id: string): T | null =>
  document.querySelector<T>(`[data-testid="${id}"]`)

async function openMenu(h: Awaited<ReturnType<typeof mountCard>>): Promise<void> {
  await h.wrapper.find(`[data-testid="admin-agency-members-menu-${ID}"]`).trigger('click')
  await flushPromises()
}

async function typeReason(text: string): Promise<void> {
  const box = el<HTMLElement>('admin-member-mfa-dialog-reason')
  const field =
    box?.tagName === 'TEXTAREA' ? (box as HTMLTextAreaElement) : box?.querySelector('textarea')
  if (field) {
    field.value = text
    field.dispatchEvent(new Event('input'))
  }
  await flushPromises()
}

async function openRemove(h: Awaited<ReturnType<typeof mountCard>>): Promise<void> {
  await openMenu(h)
  el<HTMLElement>(`admin-agency-members-remove-${ID}`)?.click()
  await flushPromises()
}

describe('AgencyMembersCard — Remove from agency (PL-7.1 Part R)', () => {
  let teardown: (() => void) | null = null

  beforeEach(() => {
    vi.clearAllMocks()
    document.body.innerHTML = ''
  })

  afterEach(() => {
    teardown?.()
    teardown = null
    document.body.innerHTML = ''
  })

  it('flag off (no meta.member_removal): the row menu has no Remove item; the 2FA items are still there (control)', async () => {
    const h = await mountCard(false)
    teardown = h.unmount
    await openMenu(h)
    expect(el(`admin-agency-members-reset-${ID}`)).not.toBeNull()
    expect(el(`admin-agency-members-remove-${ID}`)).toBeNull()
    expect(adminAgenciesApi.removeMember).not.toHaveBeenCalled()
  })

  it('flag on: the Remove item is there and opens the dialog with its own title', async () => {
    const h = await mountCard(true)
    teardown = h.unmount
    await openRemove(h)
    expect(el('admin-member-mfa-dialog-title')?.textContent).toContain(
      'Remove Dana Reyes from this agency',
    )
    expect(document.body.textContent).toContain('without your reason')
  })

  it('the role filter offers Editor beside Staff (control), and choosing it asks the members index for editors', async () => {
    const h = await mountCard(true)
    teardown = h.unmount
    expect(
      h.wrapper.find('[data-testid="admin-agency-members-role-filter-agency_staff"]').exists(),
    ).toBe(true)
    const chip = h.wrapper.find('[data-testid="admin-agency-members-role-filter-agency_editor"]')
    expect(chip.text()).toBe('Editor')
    await chip.trigger('click')
    await flushPromises()
    expect(vi.mocked(adminAgenciesApi.members).mock.calls.at(-1)?.[1]).toMatchObject({
      role: 'agency_editor',
    })
  })

  it('an editor row reads "Editor" in the role column', async () => {
    const h = await mountCard(true)
    teardown = h.unmount
    expect(h.wrapper.text()).toContain('Editor')
    expect(h.wrapper.text()).not.toContain('roles.agency_editor')
  })

  it('Confirm stays disabled until a reason of 10 characters; then removes, drops the row and reports success', async () => {
    vi.mocked(adminAgenciesApi.removeMember).mockResolvedValue({
      data: { id: ID, removed: true, role: 'agency_editor' },
    })
    const h = await mountCard(true)
    teardown = h.unmount
    await openRemove(h)

    expect(el<HTMLButtonElement>('admin-member-mfa-dialog-confirm')?.disabled).toBe(true)
    await typeReason('too short')
    expect(el<HTMLButtonElement>('admin-member-mfa-dialog-confirm')?.disabled).toBe(true)
    await typeReason('  Contract ended in November.  ')
    expect(el<HTMLButtonElement>('admin-member-mfa-dialog-confirm')?.disabled).toBe(false)

    el<HTMLButtonElement>('admin-member-mfa-dialog-confirm')?.click()
    await flushPromises()

    expect(adminAgenciesApi.removeMember).toHaveBeenCalledWith(
      AGENCY,
      ID,
      'Contract ended in November.',
    )
    expect(h.wrapper.text()).not.toContain('dana@acme.test')
    expect(h.wrapper.emitted('acted')?.[0]).toEqual([
      { messageKey: 'admin.agencies.members.actions.remove_member.success', color: 'success' },
    ])
  })

  it('the last admin: the refusal is shown in plain words in the dialog and the row stays', async () => {
    vi.mocked(adminAgenciesApi.removeMember).mockRejectedValue(
      new ApiError({ status: 409, code: 'member.last_admin', message: 'only admin' }),
    )
    const h = await mountCard(true, 'agency_admin')
    teardown = h.unmount
    await openRemove(h)
    await typeReason('Leaving the company this week.')
    el<HTMLButtonElement>('admin-member-mfa-dialog-confirm')?.click()
    await flushPromises()

    expect(el('admin-member-mfa-dialog-error')?.textContent).toContain(
      "This is the agency's only admin, so they can't be removed.",
    )
    expect(h.wrapper.text()).toContain('dana@acme.test')
    expect(h.wrapper.emitted('acted')).toBeUndefined()
  })

  it('any other failure: the generic removal sentence (control for the code mapping)', async () => {
    vi.mocked(adminAgenciesApi.removeMember).mockRejectedValue(
      new ApiError({ status: 500, code: 'http.unknown_error', message: 'x' }),
    )
    const h = await mountCard(true)
    teardown = h.unmount
    await openRemove(h)
    await typeReason('Leaving the company this week.')
    el<HTMLButtonElement>('admin-member-mfa-dialog-confirm')?.click()
    await flushPromises()
    expect(el('admin-member-mfa-dialog-error')?.textContent).toContain(
      "We couldn't remove this member.",
    )
  })
})
