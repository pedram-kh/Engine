/**
 * PL-7.1 — the invite dialog's Editor role: offered only while `features.editing` is on, and the two editor refusals in plain words
 * (the "must be new" sentence is the server's one code whatever the address is: it never says where the address is known).
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/invitations.api', () => ({ invitationsApi: { create: vi.fn() } }))

import { invitationsApi } from '../api/invitations.api'
import { apiError, mountEditing } from '@/modules/editing/editingTestKit'
import InviteUserModal from './InviteUserModal.vue'

type Vm = { roleOptions: Array<{ value: string }>; role: string; email: string }

async function open(editing: boolean) {
  const mounted = await mountEditing(InviteUserModal, {
    role: 'agency_admin',
    props: { modelValue: true },
    features: { editing },
  })
  return { ...mounted, vm: mounted.wrapper.vm as unknown as Vm }
}

const q = (s: string): Element | null => document.querySelector(s)

describe('InviteUserModal — Editor role (PL-7.1)', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
  })

  it('flag on: Editor is one of the roles', async () => {
    const { vm } = await open(true)
    expect(vm.roleOptions.map((o) => o.value)).toEqual([
      'agency_admin',
      'agency_manager',
      'agency_staff',
      'agency_editor',
    ])
  })

  it('flag off: the three roles it always offered, no Editor', async () => {
    const { vm } = await open(false)
    expect(vm.roleOptions.map((o) => o.value)).toEqual([
      'agency_admin',
      'agency_manager',
      'agency_staff',
    ])
  })

  it('an address that cannot be an editor gets one plain sentence under the address', async () => {
    vi.mocked(invitationsApi.create).mockRejectedValue(
      apiError('invitation.editor_must_be_new', 422),
    )
    const { vm } = await open(true)
    vm.email = 'someone@example.com'
    vm.role = 'agency_editor'
    await flushPromises()
    ;(q('[data-test="invite-submit"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(invitationsApi.create).toHaveBeenCalledWith('AGENCY', {
      email: 'someone@example.com',
      role: 'agency_editor',
    })
    expect(q('[data-test="invite-email"]')?.textContent).toContain(
      "This address can't be used for an editor. Editors need an address that isn't used on Catalyst yet.",
    )
    expect(q('[data-test="invite-error"]')).toBeNull()
  })

  it('the role switched off meanwhile: plain sentence under the role', async () => {
    vi.mocked(invitationsApi.create).mockRejectedValue(
      apiError('invitation.role_not_available', 422),
    )
    const { vm } = await open(true)
    vm.email = 'someone@example.com'
    vm.role = 'agency_editor'
    await flushPromises()
    ;(q('[data-test="invite-submit"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(q('[data-test="invite-role"]')?.textContent).toContain('This role is not available.')
  })

  it('any other refusal keeps the generic banner (control)', async () => {
    vi.mocked(invitationsApi.create).mockRejectedValue(apiError('http.unknown_error', 500))
    const { vm } = await open(true)
    vm.email = 'someone@example.com'
    await flushPromises()
    ;(q('[data-test="invite-submit"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(q('[data-test="invite-error"]')?.textContent).toContain('Failed to send invitation.')
  })
})
