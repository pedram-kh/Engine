import { ApiError } from '@catalyst/api-client'
import { describe, expect, it, vi, afterEach, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import { mountAuthPage } from '../../../../tests/unit/helpers/mountAuthPage'
import ResetPasswordPage from './ResetPasswordPage.vue'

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

describe('ResetPasswordPage', () => {
  let teardown: (() => void) | null = null

  beforeEach(() => {
    vi.clearAllMocks()
  })

  afterEach(() => {
    teardown?.()
    teardown = null
  })

  it('renders the heading', async () => {
    const h = await mountAuthPage(ResetPasswordPage)
    teardown = h.unmount
    expect(h.wrapper.find('[data-test="reset-password-heading"]').text()).toBe(
      'Choose a new password',
    )
  })

  it('happy path: calls resetPassword with token + email + passwords and shows success', async () => {
    vi.mocked(authApi.resetPassword).mockResolvedValue(undefined)
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password', query: { token: 't', email: 'a@b.c' } },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(authApi.resetPassword).toHaveBeenCalledWith({
      email: 'a@b.c',
      token: 't',
      password: 'Pa$$w0rd!12',
      password_confirmation: 'Pa$$w0rd!12',
    })
    expect(h.wrapper.find('[data-test="reset-password-success"]').exists()).toBe(true)
    expect(h.wrapper.find('form').exists()).toBe(false)
  })

  it('renders missing-token error when token or email is absent', async () => {
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password' },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('whatever')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('whatever')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(authApi.resetPassword).not.toHaveBeenCalled()
    expect(h.wrapper.find('[data-test="reset-password-error"]').text()).toContain(
      'missing required information',
    )
  })

  it('renders missing-token error when only email is present', async () => {
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password', query: { email: 'a@b.c' } },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('whatever')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('whatever')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="reset-password-error"]').text()).toContain(
      'missing required information',
    )
  })

  it('renders missing-token error when only token is present (covers email-falsy branch)', async () => {
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password', query: { token: 't' } },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('whatever')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('whatever')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="reset-password-error"]').text()).toContain(
      'missing required information',
    )
  })

  it('on auth.password.invalid_token, renders the i18n string', async () => {
    vi.mocked(authApi.resetPassword).mockRejectedValue(
      new ApiError({ status: 410, code: 'auth.password.invalid_token', message: 'no.' }),
    )
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password', query: { token: 't', email: 'a@b.c' } },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="reset-password-error"]').text()).toContain(
      'invalid or has expired',
    )
  })

  // AH-124 (tech-debt 226). The API's REAL answer for an expired, an invalid
  // and a used link is one and the same (PasswordResetTest pins all three):
  // 400 auth.password.invalid_token with its pointer on `token`, a field this
  // page does not draw. Filed under `token`, it used to hide the message box.
  function invalidLinkAnswer(): ApiError {
    const title = 'This password-reset link is invalid or has expired. Request a new one.'
    return new ApiError({
      status: 400,
      code: 'auth.password.invalid_token',
      message: title,
      details: [
        {
          code: 'auth.password.invalid_token',
          title,
          source: { pointer: '/data/attributes/token' },
        },
      ],
    })
  }

  it.each([['an expired link'], ['an invalid link'], ['a used link']])(
    'shows the words for %s and the button is usable again',
    async () => {
      vi.mocked(authApi.resetPassword).mockRejectedValue(invalidLinkAnswer())
      const h = await mountAuthPage(ResetPasswordPage, {
        initialRoute: { path: '/auth/reset-password', query: { token: 't', email: 'a@b.c' } },
      })
      teardown = h.unmount
      await flushPromises()
      await h.wrapper.find('[data-test="reset-password-password"] input').setValue('Pa$$w0rd!12')
      await h.wrapper
        .find('[data-test="reset-password-password-confirmation"] input')
        .setValue('Pa$$w0rd!12')
      await h.wrapper.find('form').trigger('submit')
      await flushPromises()

      expect(h.wrapper.find('[data-test="reset-password-error"]').text()).toBe(
        'This password-reset link is invalid or has expired. Request a new one.',
      )
      expect(
        h.wrapper.find('[data-test="reset-password-submit"]').attributes('disabled'),
      ).toBeUndefined()
    },
  )

  // ---------------------------------------------------------------------
  // Stabilization (post-Sprint 3) — per-field rendering for the real
  // `validation.failed` envelope shape (mirrors SignUpPage). The
  // earlier tests in this file all stub semantic top-level codes
  // (`auth.password.invalid_token`, …) which exercise the resolver
  // path; this test exercises the per-field path on the
  // StrongPassword rule, which is the surface the user actually hits
  // when they pick a short new password from a reset email.
  // ---------------------------------------------------------------------

  it('binds per-field validation messages (real `validation.failed` envelope, password too short)', async () => {
    vi.mocked(authApi.resetPassword).mockRejectedValue(
      new ApiError({
        status: 422,
        code: 'validation.failed',
        message: 'The password field must be at least 12 characters.',
        details: [
          {
            code: 'validation.failed',
            title: 'The password field must be at least 12 characters.',
            detail: 'The password field must be at least 12 characters.',
            source: { pointer: '/data/attributes/password' },
            meta: { field: 'password', rule: 'App\\Modules\\Identity\\Rules\\StrongPassword' },
          },
        ],
      }),
    )
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password', query: { token: 't', email: 'a@b.c' } },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('short')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('short')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(h.wrapper.find('[data-test="reset-password-password"]').text()).toContain(
      'at least 12 characters',
    )
    expect(h.wrapper.find('[data-test="reset-password-error"]').text()).toBe('')
  })

  it('error region uses aria-live="polite"', async () => {
    const h = await mountAuthPage(ResetPasswordPage)
    teardown = h.unmount
    expect(h.wrapper.find('[data-test="reset-password-error"]').attributes('aria-live')).toBe(
      'polite',
    )
  })

  it('button shows the submitting label while in flight', async () => {
    let resolveReset: () => void = () => undefined
    vi.mocked(authApi.resetPassword).mockImplementation(
      () =>
        new Promise<void>((resolve) => {
          resolveReset = resolve
        }),
    )
    const h = await mountAuthPage(ResetPasswordPage, {
      initialRoute: { path: '/auth/reset-password', query: { token: 't', email: 'a@b.c' } },
    })
    teardown = h.unmount
    await flushPromises()
    await h.wrapper.find('[data-test="reset-password-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="reset-password-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="reset-password-submit"]').text()).toContain('Submitting')
    resolveReset()
    await flushPromises()
  })
})
