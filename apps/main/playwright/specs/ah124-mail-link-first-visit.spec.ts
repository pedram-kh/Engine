import type { Page, Route } from '@playwright/test'

import { expect, test } from '../fixtures/test'

import { dt, testIds } from '../helpers/selectors'

/**
 * AH-124: a link from a mail, opened in a browser with no cookies, must
 * not end in "Something went wrong".
 *
 * On staging a fresh browser's first write could be refused with 419
 * (CSRF token mismatch): two requests at once each started their own
 * session, and the write carried one session's cookie with the other's
 * token. The shared client now answers a 419 on a write with one fresh
 * preflight and one resend (`packages/api-client/src/http.ts`).
 *
 * The fault does not happen on a local Chromium stack (the dev server
 * loads the page after App.vue's probe has answered), and CI runs
 * Chromium only, so a test that waited for a real 419 could never be
 * red. Each test here therefore FORCES the page's write to answer 419
 * (once, or every time) by routing it, which tests exactly what the
 * client now does, in a real browser, from a context with no cookies.
 * That it cures the fault on an iPhone is proven only on staging.
 *
 * Every Playwright test starts in a new browser context: no cookies.
 */

const VERIFY_POST = '**/api/v1/auth/verify-email'
const RESET_POST = '**/api/v1/auth/reset-password'

// The English words (apps/main/src/core/i18n/locales/en/auth.json).
const VERIFY_INVALID = 'This verification link is invalid. Request a new one.'
const SECURITY_CHECK =
  'We could not check this link in this browser. Open the link from the email again. If it still does not work, copy the link and open it in your usual browser.'
const UNKNOWN = 'Something went wrong. Please try again.'
const RESET_INVALID = 'This password-reset link is invalid or has expired. Request a new one.'

/** The reset page's ids are not in `testIds`. */
const T = (id: string): string => `[data-test="${id}"]`

/** Laravel's own 419 body: not the API envelope. */
async function answer419(route: Route): Promise<void> {
  await route.fulfill({
    status: 419,
    contentType: 'application/json',
    body: JSON.stringify({ message: 'CSRF token mismatch.' }),
  })
}

/**
 * Forces the first `times` POSTs to `pattern` to answer 419; the rest go
 * to the API. Returns the log of what the page saw, in order.
 */
async function force419(page: Page, pattern: string, times: number): Promise<string[]> {
  let forced = 0
  await page.route(pattern, async (route) => {
    if (route.request().method() === 'POST' && forced < times) {
      forced += 1
      await answer419(route)
      return
    }
    await route.continue()
  })
  return watch(page)
}

/** The preflights and the two auth writes, as "PREFLIGHT 204" / "POST verify-email 419". */
function watch(page: Page): string[] {
  const log: string[] = []
  page.on('response', (response) => {
    const url = response.url()
    if (url.includes('/sanctum/csrf-cookie')) {
      log.push(`PREFLIGHT ${response.status()}`)
    } else if (/\/api\/v1\/auth\/(verify-email|reset-password)$/.test(url)) {
      const name = url.endsWith('verify-email') ? 'verify-email' : 'reset-password'
      log.push(`${response.request().method()} ${name} ${response.status()}`)
    }
  })
  return log
}

async function openVerifyLink(page: Page): Promise<void> {
  // An invented token: the API answers 400, "This verification link is invalid".
  await page.goto('/auth/verify-email?token=ah124-invented-token')
}

async function submitReset(page: Page): Promise<void> {
  await page.goto(
    '/auth/reset-password?token=ah124-invented-token&email=ah124-nobody%40example.test',
  )
  const password = 'ah124 long enough pass phrase'
  await page.locator(`${T('reset-password-password')} input`).fill(password)
  await page.locator(`${T('reset-password-password-confirmation')} input`).fill(password)
  await page.locator(T('reset-password-submit')).click()
}

test.describe('AH-124: a mail link on the first visit of a browser with no cookies', () => {
  test('verify email: a 419 on the first write is retried once and the API answers', async ({
    page,
    context,
  }) => {
    expect(await context.cookies()).toEqual([])
    const log = await force419(page, VERIFY_POST, 1)

    await openVerifyLink(page)

    const error = page.locator(dt(testIds.emailVerificationConfirmError))
    await expect(error).toHaveText(VERIFY_INVALID)
    expect(log).toEqual([
      'PREFLIGHT 204',
      'POST verify-email 419',
      'PREFLIGHT 204',
      'POST verify-email 400',
    ])
  })

  test('verify email: a second 419 is not retried and the page says what to do', async ({
    page,
  }) => {
    const log = await force419(page, VERIFY_POST, 99)

    await openVerifyLink(page)

    const error = page.locator(dt(testIds.emailVerificationConfirmError))
    await expect(error).toHaveText(SECURITY_CHECK)
    await expect(error).not.toHaveText(UNKNOWN)
    // Wait a moment for any third attempt, then count.
    await page.waitForTimeout(500)
    expect(log.filter((line) => line.startsWith('POST'))).toEqual([
      'POST verify-email 419',
      'POST verify-email 419',
    ])
  })

  test('reset password: a 419 on the first write is retried once and the API answers', async ({
    page,
  }) => {
    const log = await force419(page, RESET_POST, 1)

    await submitReset(page)

    await expect(page.locator(T('reset-password-error'))).toHaveText(RESET_INVALID)
    expect(log.filter((line) => line.startsWith('POST'))).toEqual([
      'POST reset-password 419',
      'POST reset-password 400',
    ])
  })

  test('reset password: an invented link, nothing forced, shows its words (tech-debt 226)', async ({
    page,
  }) => {
    const log = watch(page)

    await submitReset(page)

    await expect(page.locator(T('reset-password-error'))).toHaveText(RESET_INVALID)
    await expect(page.locator(T('reset-password-submit'))).toBeEnabled()
    expect(log.filter((line) => line.startsWith('POST'))).toEqual(['POST reset-password 400'])
  })

  test('reset password: a second 419 shows the words for a link', async ({ page }) => {
    const log = await force419(page, RESET_POST, 99)

    await submitReset(page)

    await expect(page.locator(T('reset-password-error'))).toHaveText(SECURITY_CHECK)
    expect(log.filter((line) => line.startsWith('POST'))).toHaveLength(2)
  })

  test('positive control: nothing forced, the first visit gets the API answer, no 419', async ({
    page,
  }) => {
    const log = watch(page)

    await openVerifyLink(page)

    await expect(page.locator(dt(testIds.emailVerificationConfirmError))).toHaveText(VERIFY_INVALID)
    expect(log).toEqual(['PREFLIGHT 204', 'POST verify-email 400'])
  })
})
