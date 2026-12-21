import type { APIRequestContext, Page } from '@playwright/test'
import { expect, test } from '../fixtures/test'
import {
  neutralizeThrottle,
  restoreThrottle,
  seedAgencyAdmin,
  seedAgencyStaff,
  seedPendingApplications,
  setFeatureFlag,
} from '../fixtures/test-helpers'
import { marketIds, wireMarkets } from '../helpers/markets'
import { dt, testIds } from '../helpers/selectors'

/**
 * PL-3.3 — script review (send, versions, the client's decision, "edited since"), notes per script, stepper counts and hints, the
 * tracker's "Set by hand", the board card's progress, and copy from a previous wave, in a real browser (WORKING-PROCESS §4.2).
 * Each test makes its own agency, brand, wave, campaign, creator and script through the API; serial; short.
 */
test.describe.configure({ mode: 'default' })
test.setTimeout(25_000)

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type Json = any

async function api(page: Page, method: string, path: string, body?: unknown): Promise<Json> {
  return page.evaluate(
    async ({ method, path, body }) => {
      const token = decodeURIComponent(
        document.cookie
          .split('; ')
          .find((row) => row.startsWith('XSRF-TOKEN='))
          ?.slice('XSRF-TOKEN='.length) ?? '',
      )
      const response = await fetch(`/api/v1${path}`, {
        method,
        credentials: 'include',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': token,
        },
        body: body === undefined ? undefined : JSON.stringify(body),
      })
      const text = await response.text()
      const json = text === '' ? {} : JSON.parse(text)
      if (!response.ok) return { __status: response.status, ...json }
      return json
    },
    { method, path, body },
  )
}

async function signIn(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/sign-in')
  await page.locator(dt(testIds.signInEmail)).locator('input').fill(email)
  await page.locator(dt(testIds.signInPassword)).locator('input').fill(password)
  await page.locator(dt(testIds.signInSubmit)).click()
  await expect(page.locator(dt(testIds.agencyLayout))).toBeVisible()
}

async function setup(page: Page, request: APIRequestContext) {
  const { email, password, agencyUlid } = await seedAgencyAdmin(request)
  await page.setViewportSize({ width: 1600, height: 1000 })
  await signIn(page, email, password)
  const tag = Math.random().toString(36).slice(2, 8)
  const brand = await api(page, 'POST', `/agencies/${agencyUlid}/brands`, {
    name: `Review Bolt ${tag}`,
    slug: `review-bolt-${tag}`,
    description: 'A brand for the review check.',
    industry: 'Food',
    website_url: 'https://example.com',
  })
  const brandId = brand.data.id as string
  const wavePath = `/agencies/${agencyUlid}/brands/${brandId}/waves`
  const wave = await api(page, 'POST', wavePath, {
    name: 'Review wave',
    go_live_on: '2027-03-01',
    markets: wireMarkets(['SK']),
    campaign_id: null,
  })
  const waveId = wave.data.id as string
  const base = `${wavePath}/${waveId}`
  const market = (await marketIds((path) => api(page, 'GET', path), base))['SK'] as string
  const persona = await api(page, 'POST', `${base}/strategy/personas`, {
    market,
    title: 'The Office Organiser',
    name: 'Eva',
  })
  const linked = await api(page, 'POST', `${base}/campaign`, { name: 'Review campaign' })
  const campaignUlid = linked.data.relationships.campaign.data.id as string
  const seeded = await seedPendingApplications(
    request,
    agencyUlid,
    [{ displayName: 'Lucia Horvathova' }],
    { campaignUlid },
  )
  const candidates = await api(
    page,
    'GET',
    `${base}/strategy/creators/candidates?market=${market}&per_page=50`,
  )
  const added = await api(page, 'POST', `${base}/strategy/creators`, {
    market,
    creators: [candidates.data[0].id as string],
    persona: persona.data.id,
  })
  const slot = (added.data.markets ?? []).flatMap((m: Json) => m.slots)[0].id as string
  // A script names one concept (staging walk, part 2).
  const concept = await api(page, 'POST', `${base}/strategy/concepts`, {
    market,
    persona: persona.data.id,
    title: 'Dinner in ten minutes',
  })
  const script = await api(page, 'POST', `${base}/strategy/scripts`, {
    slot,
    concept: concept.data.id,
  })
  const scriptId = script.data.id as string
  const scriptPath = `${base}/strategy/scripts/${scriptId}`
  return {
    agencyUlid,
    brandId,
    waveId,
    base,
    market,
    campaignUlid,
    applicationUlid: seeded.applications[0]!.applicationUlid as string,
    scriptId,
    scriptPath,
    persona: persona.data.id as string,
    url: `/brands/${brandId}/waves/${waveId}/strategy/scripts?market=${market}`,
    send: () => api(page, 'POST', `${scriptPath}/versions`),
    decide: (number: number, body: Json) =>
      api(page, 'POST', `${scriptPath}/versions/${number}/decision`, {
        client_name: 'Anna K.',
        reason: 'Said so by phone.',
        expected_latest_number: number,
        ...body,
      }),
    edit: () => api(page, 'POST', `${scriptPath}/lines`),
    version: (n: number) => api(page, 'GET', `${scriptPath}/versions/${n}`),
    script: async () => (await api(page, 'GET', scriptPath)).data as Json,
  }
}

test.describe('PL-3.3 review: scripts, notes, stepper, tracker, board, copy', () => {
  test.beforeEach(async ({ request }) => {
    await neutralizeThrottle(request, 'auth-ip')
    await setFeatureFlag(request, 'waves_enabled', true)
    await setFeatureFlag(request, 'strategy_enabled', true)
    await setFeatureFlag(request, 'creators_scripts_enabled', true)
  })
  test.afterEach(async ({ request }) => {
    await setFeatureFlag(request, 'creators_scripts_enabled', false)
    await setFeatureFlag(request, 'strategy_enabled', false)
    await setFeatureFlag(request, 'waves_enabled', false)
    await restoreThrottle(request, 'auth-ip')
  })

  test('send v1 from the bar, edit after, v1 stays as sent', async ({ page, request }) => {
    const s = await setup(page, request)
    await page.goto(s.url)
    await expect(page.locator('[data-test="script-editor"]')).toBeVisible()
    await page.locator('[data-test="script-send"]').click()
    await page.getByRole('button', { name: /Send version 1/ }).click()
    await expect(page.locator('[data-test="script-status-pill"]')).toContainText('Client review')
    const before = JSON.stringify((await s.version(1)).data)
    await s.edit()
    await page.reload()
    await expect(page.locator('[data-test="script-editor"]')).toBeVisible()
    expect(JSON.stringify((await s.version(1)).data)).toBe(before)
    const current = await s.script()
    expect(current.review.edited_since_version).toBe(true)
  })

  test('changes requested, send v2, approve, then "edited since" after an edit', async ({
    page,
    request,
  }) => {
    const s = await setup(page, request)
    await s.send()
    await s.decide(1, { status: 'changes_requested', comment: 'Shorter hook please.' })
    await page.goto(s.url)
    await expect(page.locator('[data-test="script-status-pill"]')).toContainText(
      'Changes requested',
    )
    await page.locator('[data-test="script-send"]').click()
    await page.getByRole('button', { name: /Send version 2/ }).click()
    await expect(page.locator('[data-test="script-status-pill"]')).toContainText('Client review')
    await s.decide(2, { status: 'approved' })
    await page.reload()
    await expect(page.locator('[data-test="script-status-pill"]')).toContainText('Approved')
    await s.edit()
    await page.reload()
    await expect(page.locator('[data-test="script-approved-edited"]')).toBeVisible()
  })

  test('the decision dialog records approved from the screen', async ({ page, request }) => {
    const s = await setup(page, request)
    await s.send()
    await page.goto(s.url)
    await page.locator('[data-test="script-decide"]').click()
    await expect(page.locator('[data-test="script-decision-dialog"]')).toBeVisible()
    await page
      .locator('[data-test="script-decision-reason"] textarea:not([aria-hidden])')
      .fill('Said so by phone.')
    await page.locator('[data-test="script-decision-name"] input').fill('Anna K.')
    await page.locator('[data-test="script-decision-save"]').click()
    await expect(page.locator('[data-test="script-status-pill"]')).toContainText('Approved')
  })

  test('staff cannot record a decision', async ({ page, request }) => {
    const s = await setup(page, request)
    await s.send()
    const staff = await seedAgencyStaff(request, s.agencyUlid)
    await page.context().clearCookies()
    await signIn(page, staff.email, staff.password)
    await page.goto(s.url)
    await expect(page.locator('[data-test="script-editor"]')).toBeVisible()
    await expect(page.locator('[data-test="script-decide"]')).toHaveCount(0)
    const refused = await s.decide(1, { status: 'approved' })
    expect(refused.__status).toBe(403)
  })

  test('a frozen version is read-only', async ({ page, request }) => {
    const s = await setup(page, request)
    await s.send()
    await page.goto(s.url)
    await page.locator('[data-test="script-versions-open"]').click()
    await expect(page.locator('[data-test="script-versions-dialog"]')).toBeVisible()
    await page.locator('[data-test="script-version-open-1"]').click()
    const frozen = page.locator('[data-test="script-version-frozen"]')
    await expect(frozen).toBeVisible()
    await expect(
      page.locator(
        '[data-test="script-versions-dialog"] textarea, [data-test="script-versions-dialog"] input',
      ),
    ).toHaveCount(0)
  })

  test('a note on one script shows in the rail and the panel', async ({ page, request }) => {
    const s = await setup(page, request)
    const note = await api(page, 'POST', `${s.base}/strategy/notes`, {
      step: 'scripts',
      market: s.market,
      body: 'Check the hook with the client.',
      script: s.scriptId,
    })
    expect(note.__status).toBeUndefined()
    await page.goto(s.url)
    await expect(page.locator(`[data-test="rail-notes-${s.scriptId}"]`)).toContainText('1')
    await expect(page.locator('[data-test="script-notes-panel"]')).toContainText(
      'Check the hook with the client.',
    )
  })

  test('stepper: step 5 and 6 carry counts and a hint', async ({ page, request }) => {
    const s = await setup(page, request)
    await page.goto(`/brands/${s.brandId}/waves/${s.waveId}/strategy`)
    await expect(page.locator('[data-test="strategy-step-creators-hint"]')).toBeVisible()
    await expect(page.locator('[data-test="strategy-step-scripts-hint"]')).toBeVisible()
    await s.send()
    await s.decide(1, { status: 'approved' })
    await page.reload()
    await expect(page.locator('[data-test="strategy-step-scripts"]')).toContainText('1 of 1')
  })

  test('tracker: a hand-set Scripts row says "Set by hand"', async ({ page, request }) => {
    const s = await setup(page, request)
    await page.goto(`/brands/${s.brandId}/waves/${s.waveId}`)
    const row = page.locator('[data-test^="step-row-"]', { hasText: /^\s*Scripts/ }).first()
    const id = ((await row.getAttribute('data-test')) ?? '').replace('step-row-', '')
    // Done by hand while the step is only in progress: beyond the real step, so the row says so (PL-2.x line).
    await page.locator(`[data-test="step-check-${id}"]`).click()
    await expect(page.locator(`[data-test="step-hand-${id}"]`)).toContainText('Set by hand')
  })

  test('board card shows "n of m approved" for a creator of the wave', async ({
    page,
    request,
  }) => {
    const s = await setup(page, request)
    await s.send()
    await s.decide(1, { status: 'approved' })
    await page.goto(`/campaigns/${s.campaignUlid}`)
    await page.getByRole('tab', { name: /Applications/ }).click()
    await page.locator(`[data-test="applications-accept-${s.applicationUlid}"]`).click()
    await page.locator('[data-test="accept-application-fee"]').locator('input').first().fill('750')
    await page.locator('[data-test="accept-application-submit"]').click()
    await expect(page.locator('[data-test="accept-application-dialog"]')).toHaveCount(0)
    await page.getByRole('tab', { name: /Board/ }).click()
    await expect(page.locator('[data-test^="board-card-scripts-"]').first()).toContainText(
      '1 of 1 approved',
    )
  })

  test('copy a wave without and with concepts; the copy is independent', async ({
    page,
    request,
  }) => {
    const s = await setup(page, request)
    const usp = await api(page, 'POST', `${s.base}/strategy/usps`, { title: 'Fast delivery' })
    await api(page, 'POST', `${s.base}/strategy/concepts`, {
      market: s.market,
      persona: s.persona,
      usps: [usp.data.id],
      title: 'Lunch for the floor',
    })
    const wavePath = `/agencies/${s.agencyUlid}/brands/${s.brandId}/waves`
    const copy = async (name: string, concepts: boolean): Promise<string> => {
      const made = await api(page, 'POST', wavePath, {
        name,
        go_live_on: '2027-04-01',
        markets: wireMarkets(['SK']),
        campaign_id: null,
        copy_from: { wave: s.waveId, concepts },
      })
      expect(made.__status).toBeUndefined()
      return made.data.id as string
    }
    const without = await copy('Copy without', false)
    const withC = await copy('Copy with', true)
    const concepts = async (id: string): Promise<number> =>
      (
        (await api(page, 'GET', `${wavePath}/${id}/strategy/concepts?market=${s.market}`)).data ??
        []
      ).length
    const usps = async (id: string): Promise<Json[]> =>
      (await api(page, 'GET', `${wavePath}/${id}/strategy/usps`)).data ?? []
    expect((await usps(without)).length).toBeGreaterThan(0)
    expect(await concepts(without)).toBe(0)
    // Independence: rename the copy's selling point; the source keeps its title.
    const mine = (await usps(withC))[0]
    await api(page, 'PATCH', `${wavePath}/${withC}/strategy/usps/${mine.id}`, {
      title: 'Edited in the copy',
    })
    const source = (await usps(s.waveId)).map((u) => u.attributes?.title ?? u.title)
    expect(source).toContain('Fast delivery')
    expect(source).not.toContain('Edited in the copy')
    await page.goto(`/brands/${s.brandId}/waves/${withC}`)
    await expect(page.locator('[data-test="wave-detail-card"]')).toBeVisible()
    await expect(page.locator('[data-test="wave-field-copied-from"]')).toContainText('Review wave')
  })

  test("the client's decision is obvious: banner, badges, rail colour, estimate warning (fix prompt)", async ({
    page,
    request,
  }) => {
    const s = await setup(page, request)
    await s.send()
    await page.goto(s.url)
    await expect(page.locator('[data-test="script-editor"]')).toBeVisible()
    // Waiting for the answer: no banner.
    await expect(page.locator('[data-test="script-decision-banner"]')).toHaveCount(0)

    const long = Array.from(
      { length: 12 },
      (_, n) => `Line ${n + 1} of the client's comment.`,
    ).join('\n')
    await s.decide(1, { status: 'changes_requested', comment: `${long}\n<b>not bold</b>` })
    await page.reload()
    const banner = page.locator('[data-test="script-decision-banner"]')
    await expect(banner).toBeVisible()
    await expect(page.locator('[data-test="script-decision-title"]')).toHaveText(
      'Client requested changes on v1',
    )
    await expect(page.locator('[data-test="script-decision-who"]')).toContainText('Anna K.')
    const comment = page.locator('[data-test="script-decision-comment"]')
    await expect(comment).toContainText('<b>not bold</b>')
    await expect(comment.locator('b')).toHaveCount(0)
    const scrolls = await comment.evaluate((el) => el.scrollHeight > el.clientHeight)
    expect(scrolls).toBe(true)
    await expect(page.locator(`[data-test="rail-status-${s.scriptId}"]`)).toHaveClass(
      /srail__status--warning/,
    )

    // Versions list: coloured badge and the comment under it.
    await page.locator('[data-test="script-versions-open"]').click()
    await expect(page.locator('[data-test="script-version-decision-1"]')).toHaveAttribute(
      'data-kind',
      'changes_requested',
    )
    await expect(page.locator('[data-test="script-version-comment-1"]')).toContainText('Line 1 of')
    await page.locator('[data-test="script-versions-close"]').click()

    // A second version approved: green banner, and "edited since" does not contradict the head.
    await s.send()
    await s.decide(2, { status: 'approved' })
    await page.reload()
    await expect(page.locator('[data-test="script-decision-title"]')).toHaveText(
      'Client approved v2',
    )
    await expect(banner).toHaveAttribute('data-status', 'approved')
    await s.edit()
    await page.reload()
    await expect(page.locator('[data-test="script-approved-edited"]')).toBeVisible()
    await expect(page.locator('[data-test="script-decision-edited"]')).toContainText(
      'v2 is what the client approved',
    )
    await expect(page.locator(`[data-test="rail-status-${s.scriptId}"]`)).toHaveClass(
      /srail__status--success/,
    )

    // The estimate: amber and worded when the text is more than 10% over the 30 seconds chosen.
    const lines = (await s.script()).lines as Json[]
    const target = lines[0]!
    const words = Array.from({ length: 150 }, () => 'go').join(' ')
    const patched = await api(page, 'PUT', `${s.scriptPath}/lines/${target.id}`, {
      texts: { en: words },
      revision: target.revision,
    })
    expect(patched.__status, JSON.stringify(patched)).toBeUndefined()
    await page.reload()
    const estimate = page.locator('[data-test="script-estimate"]')
    await expect(estimate).toContainText('longer than the 30 seconds chosen')
    await expect(estimate).toHaveAttribute('data-long', 'true')
  })

  test('a copied wave\'s Strategy & Scripts page reads "Brand · its own name" and "Copied from" once', async ({
    page,
    request,
  }) => {
    const s = await setup(page, request)
    const made = await api(page, 'POST', `/agencies/${s.agencyUlid}/brands/${s.brandId}/waves`, {
      name: 'Spring copy',
      go_live_on: '2027-04-01',
      markets: wireMarkets(['SK']),
      campaign_id: null,
      copy_from: { wave: s.waveId, concepts: false },
    })
    await page.goto(`/brands/${s.brandId}/waves/${made.data.id}/strategy`)
    await expect(page.locator('[data-test="strategy-subtitle"]')).toHaveText(/ · Spring copy$/)
    await expect(page.locator('[data-test="strategy-subtitle"]')).not.toContainText('Copied from')
    await expect(page.getByText('Copied from Review wave')).toHaveCount(1)
  })
})
