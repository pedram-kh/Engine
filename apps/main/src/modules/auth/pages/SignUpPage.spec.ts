import { ApiError } from '@catalyst/api-client'
import { describe, expect, it, vi, afterEach, beforeEach } from 'vitest'
import { flushPromises } from '@vue/test-utils'

import { mountAuthPage } from '../../../../tests/unit/helpers/mountAuthPage'
import SignUpPage from './SignUpPage.vue'
import { FOOTER_PRIVACY_HREF } from '../components/footerLinks'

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

const USER = {
  type: 'user' as const,
  id: '01HQ',
  attributes: {
    email: 'a@b.c',
    email_verified_at: null,
    name: 'A',
    last_name: 'B',
    user_type: 'creator' as const,
    preferred_language: 'en' as const,
    preferred_currency: null,
    timezone: null,
    theme_preference: 'system' as const,
    mfa_required: false,
    mfa_exempt: false,
    two_factor_enabled: false,
    last_login_at: null,
    created_at: '2026-01-01T00:00:00Z',
  },
}

describe('SignUpPage', () => {
  let teardown: (() => void) | null = null

  beforeEach(() => {
    vi.clearAllMocks()
  })

  afterEach(() => {
    teardown?.()
    teardown = null
  })

  it('renders the sign-up heading from i18n', async () => {
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    expect(h.wrapper.find('[data-test="sign-up-heading"]').text()).toBe('Create your account')
  })

  it('happy path: forwards the form to signUp() and navigates to verify-email pending with email in query', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    const pushSpy = vi.spyOn(h.router, 'push')
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-last-name"] input').setValue('Smith')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(authApi.signUp).toHaveBeenCalledWith({
      name: 'Alice',
      last_name: 'Smith',
      email: 'a@b.c',
      password: 'Pa$$w0rd!12',
      password_confirmation: 'Pa$$w0rd!12',
      // EU locale chunk (S5) — the pre-auth switcher's active locale rides
      // the payload so the new account's server-side preference is set from
      // the first login. Defaults to `en` in the test harness.
      preferred_language: 'en',
      // Sprint 5 Chunk C — the auto-detected browser zone always rides the
      // payload. Its value is environment-dependent (the test runner's tz),
      // so we assert presence + type rather than a fixed zone here; the
      // dedicated test below pins it to the exact resolved value.
      timezone: expect.any(String),
    })
    expect(pushSpy).toHaveBeenCalledWith({
      name: 'auth.verify-email.pending',
      query: { email: 'a@b.c' },
      // AH-104d: the names ride in history.state so "Use a different address" can bring them back.
      state: { signUpDraft: { name: 'Alice', last_name: 'Smith' } },
    })
  })

  it('forwards the auto-detected browser timezone in the signUp() payload (Sprint 5 Chunk C)', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    // Read the same source the component reads so the assertion is
    // deterministic regardless of which tz the CI runner sits in.
    const expectedTz = Intl.DateTimeFormat().resolvedOptions().timeZone
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(authApi.signUp).toHaveBeenCalledWith(expect.objectContaining({ timezone: expectedTz }))
  })

  it('omits timezone when the browser exposes no zone (the backend falls back to UTC)', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const realFormat = Intl.DateTimeFormat
    const spy = vi.spyOn(Intl, 'DateTimeFormat').mockImplementation(function (
      this: unknown,
      ...args: unknown[]
    ) {
      const real = new realFormat(...(args as ConstructorParameters<typeof realFormat>))
      return {
        resolvedOptions: () => ({ ...real.resolvedOptions(), timeZone: '' }),
        format: real.format.bind(real),
      } as unknown as Intl.DateTimeFormat
    } as unknown as typeof Intl.DateTimeFormat)
    let h: Awaited<ReturnType<typeof mountAuthPage>>
    try {
      h = await mountAuthPage(SignUpPage)
    } finally {
      spy.mockRestore()
    }
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    const payload = vi.mocked(authApi.signUp).mock.calls[0]?.[0]
    expect(payload).toBeDefined()
    expect(payload).not.toHaveProperty('timezone')
  })

  it('on auth.signup.email_taken, renders the i18n string inline', async () => {
    vi.mocked(authApi.signUp).mockRejectedValue(
      new ApiError({ status: 422, code: 'auth.signup.email_taken', message: 'no.' }),
    )
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="sign-up-error"]').text()).toContain('already exists')
  })

  it('on auth.password.too_short, interpolates {min}', async () => {
    vi.mocked(authApi.signUp).mockRejectedValue(
      new ApiError({
        status: 422,
        code: 'auth.password.too_short',
        message: 'no.',
        details: [{ code: 'auth.password.too_short', meta: { min: 12 } }],
      }),
    )
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('short')
    await h.wrapper.find('[data-test="sign-up-password-confirmation"] input').setValue('short')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="sign-up-error"]').text()).toContain('12 characters')
  })

  // ---------------------------------------------------------------------
  // Stabilization (post-Sprint 3) — per-field rendering for the real
  // `validation.failed` envelope shape emitted by
  // App\Core\Errors\ValidationExceptionRenderer. Without this binding
  // the password-too-short message stays trapped in details[] and the
  // user sees the generic "Something went wrong" banner instead of the
  // specific reason. The earlier tests in this file stub the top-level
  // `code` directly (e.g. `auth.password.too_short`) which is NOT what
  // the real backend ships; this test pins the real shape so the
  // contract drift can't recur.
  // ---------------------------------------------------------------------

  it('binds per-field validation messages (real `validation.failed` envelope, password too short)', async () => {
    vi.mocked(authApi.signUp).mockRejectedValue(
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
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('short')
    await h.wrapper.find('[data-test="sign-up-password-confirmation"] input').setValue('short')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    // The message must render under the password field, not in the
    // top-level banner — that's the whole point of this fix.
    const passwordField = h.wrapper.find('[data-test="sign-up-password"]')
    expect(passwordField.text()).toContain('at least 12 characters')

    // The top-level banner stays empty when per-field rendering owns
    // the surface (single signal source per error class).
    expect(h.wrapper.find('[data-test="sign-up-error"]').text()).toBe('')
  })

  it('binds multiple per-field errors simultaneously (name + email + password)', async () => {
    vi.mocked(authApi.signUp).mockRejectedValue(
      new ApiError({
        status: 422,
        code: 'validation.failed',
        message: 'The name field is required.',
        details: [
          {
            code: 'validation.failed',
            title: 'The name field is required.',
            detail: 'The name field is required.',
            source: { pointer: '/data/attributes/name' },
            meta: { field: 'name' },
          },
          {
            code: 'validation.failed',
            title: 'The email field must be a valid email address.',
            detail: 'The email field must be a valid email address.',
            source: { pointer: '/data/attributes/email' },
            meta: { field: 'email' },
          },
          {
            code: 'validation.failed',
            title: 'The password field is required.',
            detail: 'The password field is required.',
            source: { pointer: '/data/attributes/password' },
            meta: { field: 'password' },
          },
        ],
      }),
    )
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(h.wrapper.find('[data-test="sign-up-name"]').text()).toContain('name field is required')
    expect(h.wrapper.find('[data-test="sign-up-email"]').text()).toContain('valid email address')
    expect(h.wrapper.find('[data-test="sign-up-password"]').text()).toContain(
      'password field is required',
    )
    expect(h.wrapper.find('[data-test="sign-up-error"]').text()).toBe('')
  })

  it('clears per-field errors on the next submit', async () => {
    vi.mocked(authApi.signUp).mockRejectedValueOnce(
      new ApiError({
        status: 422,
        code: 'validation.failed',
        message: 'fail',
        details: [
          {
            code: 'validation.failed',
            title: 'The password field is required.',
            detail: 'The password field is required.',
            source: { pointer: '/data/attributes/password' },
            meta: { field: 'password' },
          },
        ],
      }),
    )
    vi.mocked(authApi.signUp).mockResolvedValueOnce(USER)

    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount

    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="sign-up-password"]').text()).toContain(
      'password field is required',
    )

    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    // After the successful retry, the previous per-field error must
    // have been cleared from the DOM (resetForNewSubmit semantics).
    expect(h.wrapper.find('[data-test="sign-up-password"]').text()).not.toContain(
      'password field is required',
    )
  })

  it('on a non-ApiError, falls back to auth.ui.errors.unknown', async () => {
    vi.mocked(authApi.signUp).mockRejectedValue(new Error('boom'))
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('whatever')
    await h.wrapper.find('[data-test="sign-up-password-confirmation"] input').setValue('whatever')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="sign-up-error"]').text()).toBe(
      'Something went wrong. Please try again.',
    )
  })

  it('error region uses aria-live="polite" (a11y)', async () => {
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    const region = h.wrapper.find('[data-test="sign-up-error"]')
    expect(region.attributes('aria-live')).toBe('polite')
  })

  // --------------------------------------------------------------------------
  // Sprint 3 Chunk 4 sub-step 4 — magic-link invitation forward path
  // --------------------------------------------------------------------------

  it('does NOT render the invitation banner when there is no ?token= query', async () => {
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    expect(h.wrapper.find('[data-test="sign-up-invitation-banner"]').exists()).toBe(false)
  })

  it('renders the invitation banner when ?token=<token> is present', async () => {
    const h = await mountAuthPage(SignUpPage, {
      initialRoute: { path: '/sign-up', query: { token: 'abc-token' } },
    })
    teardown = h.unmount
    expect(h.wrapper.find('[data-test="sign-up-invitation-banner"]').exists()).toBe(true)
  })

  it('forwards invitation_token in the signUp() payload when the URL carries ?token=', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const h = await mountAuthPage(SignUpPage, {
      initialRoute: { path: '/sign-up', query: { token: 'magic-token' } },
    })
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-last-name"] input').setValue('Smith')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(authApi.signUp).toHaveBeenCalledWith({
      name: 'Alice',
      last_name: 'Smith',
      email: 'a@b.c',
      password: 'Pa$$w0rd!12',
      password_confirmation: 'Pa$$w0rd!12',
      // EU locale chunk (S5) — pre-auth locale rides the invite path too.
      preferred_language: 'en',
      // Sprint 5 Chunk C — the browser tz rides the invite-acceptance path
      // too (same SignUpPage handles both entry points — D-c1).
      timezone: expect.any(String),
      invitation_token: 'magic-token',
    })
  })

  it('on successful invitation signup, navigates to /sign-in?invited=1 (not the verify-email-pending page)', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const h = await mountAuthPage(SignUpPage, {
      initialRoute: { path: '/sign-up', query: { token: 'magic-token' } },
    })
    teardown = h.unmount
    const pushSpy = vi.spyOn(h.router, 'push')
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(pushSpy).toHaveBeenCalledWith({
      name: 'auth.sign-in',
      query: { invited: '1' },
    })
  })

  it('on invitation.email_mismatch, renders the i18n string inline', async () => {
    vi.mocked(authApi.signUp).mockRejectedValue(
      new ApiError({
        status: 422,
        code: 'invitation.email_mismatch',
        message: 'Email does not match.',
      }),
    )
    const h = await mountAuthPage(SignUpPage, {
      initialRoute: { path: '/sign-up', query: { token: 'magic-token' } },
    })
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('wrong@example.com')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="sign-up-error"]').text()).toContain('different email')
  })

  // AH-124: a 419 that survived the client's retry. Opened from a creator's
  // invitation (the ?token= of /auth/accept-invite) the page speaks of the
  // mail's link; an ordinary sign-up keeps the generic words.
  async function signUpRefused419(query: Record<string, string>): Promise<string> {
    vi.mocked(authApi.signUp).mockRejectedValue(
      new ApiError({ status: 419, code: 'http.invalid_response_body', message: 'no.' }),
    )
    const h = await mountAuthPage(SignUpPage, { initialRoute: { path: '/sign-up', query } })
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    return h.wrapper.find('[data-test="sign-up-error"]').text()
  }

  it('opened from a creator invitation, a surviving 419 says what to do with the link (AH-124)', async () => {
    expect(await signUpRefused419({ token: 'magic-token' })).toBe(
      'We could not check this link in this browser. Open the link from the email again. If it still does not work, copy the link and open it in your usual browser.',
    )
  })

  it('an ordinary sign-up keeps the generic words for a surviving 419 (AH-124)', async () => {
    expect(await signUpRefused419({})).toBe('Something went wrong. Please try again.')
  })

  it('submit button shows loading label while isSigningUp is true', async () => {
    let resolveSignUp: (u: typeof USER) => void = () => undefined
    vi.mocked(authApi.signUp).mockImplementation(
      () =>
        new Promise<typeof USER>((resolve) => {
          resolveSignUp = resolve
        }),
    )
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('a@b.c')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('whatever')
    await h.wrapper.find('[data-test="sign-up-password-confirmation"] input').setValue('whatever')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(h.wrapper.find('[data-test="sign-up-submit"]').text()).toContain('Submitting')
    resolveSignUp(USER)
    await flushPromises()
  })

  // AH-104d S3 (Q6, C9): the consent line is a notice with the privacy link only.
  describe('consent line', () => {
    it('renders the sentence with the privacy policy as an external link', async () => {
      const h = await mountAuthPage(SignUpPage)
      teardown = h.unmount
      const line = h.wrapper.find('[data-test="sign-up-consent"]')
      expect(line.exists()).toBe(true)
      expect(line.text()).toBe('By creating an account, you acknowledge our Privacy Policy.')
      expect(line.text()).not.toContain('{')

      const link = h.wrapper.find('[data-test="sign-up-consent-privacy"]')
      expect(link.element.tagName).toBe('A')
      expect(link.attributes('href')).toBe(FOOTER_PRIVACY_HREF)
      expect(link.attributes('href')).toBe('https://www.catalyst-growth.com/legal/privacy')
      expect(link.attributes('target')).toBe('_blank')
      expect(link.attributes('rel')).toBe('noopener noreferrer')
    })

    it('is a plain anchor outside the router (never a router-link that would stay in the app)', async () => {
      const h = await mountAuthPage(SignUpPage)
      teardown = h.unmount
      const line = h.wrapper.find('[data-test="sign-up-consent"]')
      expect(line.findComponent({ name: 'RouterLink' }).exists()).toBe(false)
      expect(line.findAll('a')).toHaveLength(1)
    })

    it('does not name Terms: there is no Terms page yet, so the line makes no claim about one', async () => {
      const h = await mountAuthPage(SignUpPage)
      teardown = h.unmount
      expect(h.wrapper.find('[data-test="sign-up-consent"]').text().toLowerCase()).not.toContain(
        'terms',
      )
    })

    it('renders localised, with the slot filled, in Portuguese and Italian', async () => {
      for (const locale of ['pt', 'it'] as const) {
        const h = await mountAuthPage(SignUpPage, { locale })
        const text = h.wrapper.find('[data-test="sign-up-consent"]').text()
        expect(text.length).toBeGreaterThan(20)
        expect(text).not.toContain('{')
        expect(text).not.toContain('By creating an account')
        expect(h.wrapper.find('[data-test="sign-up-consent-privacy"]').exists()).toBe(true)
        h.unmount()
      }
    })

    it('sits below the form, above the back-to-sign-in link', async () => {
      const h = await mountAuthPage(SignUpPage)
      teardown = h.unmount
      const html = h.wrapper.html()
      const form = html.indexOf('<form')
      const consent = html.indexOf('data-test="sign-up-consent"')
      const back = html.indexOf('data-test="sign-up-back-link"')
      expect(form).toBeGreaterThan(-1)
      expect(consent).toBeGreaterThan(form)
      expect(back).toBeGreaterThan(consent)
    })
  })
})

describe('SignUpPage — names carried back from "Use a different address" (AH-104d)', () => {
  let teardown: (() => void) | null = null
  let focusSpy: ReturnType<typeof vi.spyOn> | null = null

  beforeEach(() => {
    vi.clearAllMocks()
  })

  afterEach(() => {
    focusSpy?.mockRestore()
    focusSpy = null
    teardown?.()
    teardown = null
  })

  const input = (h: Awaited<ReturnType<typeof mountAuthPage>>, testId: string) =>
    h.wrapper.find(`[data-test="${testId}"] input`).element as HTMLInputElement

  async function mountCarrying(state: Record<string, unknown>, query: Record<string, string> = {}) {
    focusSpy = vi.spyOn(HTMLElement.prototype, 'focus')
    const h = await mountAuthPage(SignUpPage, {
      initialRoute: { path: '/sign-up', query, state: state as never },
    })
    teardown = h.unmount
    return h
  }

  it('carries the first and last name over, leaves the email EMPTY, and carries no password', async () => {
    const h = await mountCarrying({
      // A password smuggled into the state is never read back.
      signUpDraft: { name: 'Alice', last_name: 'Walker', password: 'Pa$$w0rd!12' },
    })

    expect(input(h, 'sign-up-name').value).toBe('Alice')
    expect(input(h, 'sign-up-last-name').value).toBe('Walker')
    expect(input(h, 'sign-up-email').value).toBe('')
    expect(input(h, 'sign-up-password').value).toBe('')
    expect(input(h, 'sign-up-password-confirmation').value).toBe('')
  })

  it('focuses the email field (and only that field) when names were carried', async () => {
    const h = await mountCarrying({ signUpDraft: { name: 'Alice', last_name: 'Walker' } })

    const focused = (focusSpy as ReturnType<typeof vi.spyOn>).mock.contexts as HTMLElement[]
    expect(focused).toEqual([input(h, 'sign-up-email')])
  })

  it('ignores the old ?email= in the URL: the address typed before is never offered back', async () => {
    const h = await mountCarrying(
      { signUpDraft: { name: 'Alice', last_name: 'Walker' } },
      { email: 'walk-creator-a@cataylst.local' },
    )

    expect(input(h, 'sign-up-email').value).toBe('')
  })

  it('opens blank and focuses nothing on a fresh visit (no carried state)', async () => {
    const h = await mountCarrying({})

    expect(input(h, 'sign-up-name').value).toBe('')
    expect(input(h, 'sign-up-last-name').value).toBe('')
    expect(input(h, 'sign-up-email').value).toBe('')
    expect((focusSpy as ReturnType<typeof vi.spyOn>).mock.calls).toHaveLength(0)
  })

  it('does not focus the email when the carried draft holds no names', async () => {
    await mountCarrying({ signUpDraft: { name: '', last_name: '' } })

    expect((focusSpy as ReturnType<typeof vi.spyOn>).mock.calls).toHaveLength(0)
  })

  it('trims, caps at 120 characters, and ignores non-string values', async () => {
    const h = await mountCarrying({
      signUpDraft: { name: `  ${'a'.repeat(200)} `, last_name: 42 },
    })

    expect(input(h, 'sign-up-name').value).toBe('a'.repeat(120))
    expect(input(h, 'sign-up-last-name').value).toBe('')
  })

  it('ignores a draft that is not a plain object (a string, an array)', async () => {
    const asString = await mountCarrying({ signUpDraft: 'Alice Walker' })
    expect(input(asString, 'sign-up-name').value).toBe('')
    asString.unmount()
    teardown = null

    const asArray = await mountCarrying({ signUpDraft: ['Alice', 'Walker'] })
    expect(input(asArray, 'sign-up-name').value).toBe('')
  })

  it('sends only what the person submits: the typed new address, with the carried names', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const h = await mountCarrying({ signUpDraft: { name: 'Alice', last_name: 'Walker' } })
    expect(authApi.signUp).not.toHaveBeenCalled()

    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('alice@catalyst.local')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(authApi.signUp).toHaveBeenCalledWith(
      expect.objectContaining({
        name: 'Alice',
        last_name: 'Walker',
        email: 'alice@catalyst.local',
      }),
    )
  })

  it('hands the names to the pending page on success, and the address only in the query', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    const push = vi.spyOn(h.router, 'push')

    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-last-name"] input').setValue('Walker')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('alice@catalyst.local')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(push).toHaveBeenCalledWith({
      name: 'auth.verify-email.pending',
      query: { email: 'alice@catalyst.local' },
      state: { signUpDraft: { name: 'Alice', last_name: 'Walker' } },
    })
  })

  it('the names never appear in the URL', async () => {
    vi.mocked(authApi.signUp).mockResolvedValue(USER)
    const h = await mountAuthPage(SignUpPage)
    teardown = h.unmount
    await h.wrapper.find('[data-test="sign-up-name"] input').setValue('Alice')
    await h.wrapper.find('[data-test="sign-up-last-name"] input').setValue('Walker')
    await h.wrapper.find('[data-test="sign-up-email"] input').setValue('alice@catalyst.local')
    await h.wrapper.find('[data-test="sign-up-password"] input').setValue('Pa$$w0rd!12')
    await h.wrapper
      .find('[data-test="sign-up-password-confirmation"] input')
      .setValue('Pa$$w0rd!12')
    await h.wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(h.router.currentRoute.value.fullPath).not.toMatch(/Alice|Walker/)
  })
})
