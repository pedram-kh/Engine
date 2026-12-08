/**
 * PL-7.1 walk fix (A1) — the plain no-workspace page: the sentence, Sign out, no menu, no request on mount.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import { mountAuthPage } from '../../../../tests/unit/helpers/mountAuthPage'
import NoWorkspacePage from './NoWorkspacePage.vue'

vi.mock('@/modules/auth/api/auth.api', () => ({
  authApi: {
    me: vi.fn(),
    login: vi.fn(),
    logout: vi.fn(),
    signUp: vi.fn(),
    verifyEmail: vi.fn(),
    resendVerification: vi.fn(),
    forgotPassword: vi.fn(),
    resetPassword: vi.fn(),
    enrollTotp: vi.fn(),
    verifyTotp: vi.fn(),
    disableTotp: vi.fn(),
    regenerateRecoveryCodes: vi.fn(),
  },
}))

import { authApi } from '@/modules/auth/api/auth.api'

describe('NoWorkspacePage', () => {
  let teardown: (() => void) | null = null

  beforeEach(() => {
    vi.clearAllMocks()
  })

  afterEach(() => {
    teardown?.()
    teardown = null
  })

  it('shows the one sentence and Sign out, and asks the API nothing on mount', async () => {
    const h = await mountAuthPage(NoWorkspacePage, { initialRoute: { path: '/no-workspace' } })
    teardown = h.unmount
    await flushPromises()
    expect(h.wrapper.find('[data-test="no-workspace-title"]').text()).toBe(
      'You no longer have access to a workspace',
    )
    expect(h.wrapper.find('[data-test="no-workspace-body"]').text()).toContain(
      'ask the agency to invite you again',
    )
    expect(h.wrapper.find('[data-test="no-workspace-sign-out"]').exists()).toBe(true)
    expect(h.wrapper.find('nav').exists()).toBe(false)
    expect(authApi.me).not.toHaveBeenCalled()
    expect(authApi.logout).not.toHaveBeenCalled()
  })

  it('Sign out signs out and goes to the sign-in page', async () => {
    vi.mocked(authApi.logout).mockResolvedValue(undefined)
    const h = await mountAuthPage(NoWorkspacePage, { initialRoute: { path: '/no-workspace' } })
    teardown = h.unmount
    const pushSpy = vi.spyOn(h.router, 'push')
    await h.wrapper.find('[data-test="no-workspace-sign-out"]').trigger('click')
    await flushPromises()
    expect(authApi.logout).toHaveBeenCalledTimes(1)
    expect(pushSpy).toHaveBeenCalledWith({ name: 'auth.sign-in' })
  })
})
