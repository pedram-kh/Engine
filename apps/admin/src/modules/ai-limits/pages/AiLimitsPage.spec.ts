/**
 * PL-9.1 Stage 2 — the page "AI limits": nothing set says that no run is possible, each of the four limits is set with a reason, the
 * plan's figures are an example in an empty field and never a value, an agency's own amount can be given and taken away, and the flag off.
 */
import { ApiError, type AiLimitsResource } from '@catalyst/api-client'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createVuetify } from 'vuetify'
import * as vuetifyComponents from 'vuetify/components'
import * as vuetifyDirectives from 'vuetify/directives'
import { createI18n } from 'vue-i18n'

vi.mock('@/modules/ai-limits/api/ai-limits.api', () => ({
  adminAiLimitsApi: { show: vi.fn(), set: vi.fn(), removeOwn: vi.fn() },
}))
vi.mock('@/modules/agencies/api/agencies.api', () => ({ adminAgenciesApi: { list: vi.fn() } }))

import { deepMergeLocale } from '@/core/i18n/deepMerge'
import enAi from '@/core/i18n/locales/en/ai.json'
import enApp from '@/core/i18n/locales/en/app.json'
import { adminAgenciesApi } from '@/modules/agencies/api/agencies.api'

import { toCents, toTyped } from '../amount'
import { adminAiLimitsApi } from '../api/ai-limits.api'
import AiLimitsPage from './AiLimitsPage.vue'

const REASON = 'Agreed for the first month.'

function limits(over: Partial<AiLimitsResource> = {}): AiLimitsResource {
  return {
    month: '2026-12',
    provider: { name: 'fake', model: 'sample-texts', not_ready: null },
    limits: { platform_cents: null, agency_default_cents: null, run_cents: null },
    used_cents: 0,
    agencies: [],
    changes: [],
    ...over,
  }
}
const ALL = { platform_cents: 25000, agency_default_cents: 5000, run_cents: 50 }

let unmount: (() => void) | null = null
async function open(data: AiLimitsResource | Error) {
  if (data instanceof Error) vi.mocked(adminAiLimitsApi.show).mockRejectedValue(data)
  else vi.mocked(adminAiLimitsApi.show).mockResolvedValue({ data })
  const i18n = createI18n({
    legacy: false,
    locale: 'en',
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    messages: { en: deepMergeLocale(enApp, enAi) } as any,
  })
  const w = mount(AiLimitsPage, {
    global: {
      plugins: [
        i18n,
        createVuetify({ components: vuetifyComponents, directives: vuetifyDirectives }),
      ],
    },
    attachTo: document.body,
  })
  unmount = () => w.unmount()
  await flushPromises()
  return w
}
const id = (name: string): string => `[data-testid="admin-ai-${name}"]`
function shown(name: string): HTMLElement {
  const el = document.body.querySelector<HTMLElement>(id(name))
  if (el === null) throw new Error(`no ${name}`)
  return el
}
async function type(name: string, value: string): Promise<void> {
  const el = shown(name).querySelector<HTMLInputElement | HTMLTextAreaElement>(
    'input, textarea:not([aria-hidden])',
  )
  if (el === null) throw new Error(`no field in ${name}`)
  el.value = value
  el.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}
async function save(): Promise<void> {
  shown('limit-save').click()
  await flushPromises()
}
const saveOff = (): boolean => shown('limit-save').hasAttribute('disabled')

describe('AiLimitsPage (PL-9.1)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(adminAgenciesApi.list).mockResolvedValue({
      data: [{ id: '01AGENCY', type: 'agencies', attributes: { name: 'North Agency' } }],
      meta: { total: 1, page: 1, per_page: 20, last_page: 1 },
    } as never)
  })
  afterEach(() => {
    unmount?.()
    unmount = null
    document.body.innerHTML = ''
  })

  it('nothing set: says that no run is possible and which limits are missing; the plan’s figures are nowhere on the page', async () => {
    const w = await open(limits())
    const text = w.get(id('limits-none')).text()
    expect(text).toContain('No AI run is possible until a limit is set.')
    for (const x of ['Whole platform', 'Default per agency', 'Per draft']) expect(text).toContain(x)
    for (const s of ['platform', 'agency_default', 'run'])
      expect(w.get(id(`limit-amount-${s}`)).text()).toBe('Not set')
    expect(w.text()).not.toMatch(/\$250|\$50|\$0\.50/)
    expect(w.get(id('limits-no-agency')).text()).not.toBe('')
    expect(w.get(id('limits-no-change')).text()).not.toBe('')
  })

  it('names only what is missing; an agency with an amount of its own does not need the default', async () => {
    const w = await open(limits({ limits: { ...ALL, run_cents: null } }))
    expect(w.get(id('limits-none')).text()).toContain('Still to set: Per draft.')
    unmount?.()
    const own = await open(
      limits({
        limits: { ...ALL, agency_default_cents: null },
        agencies: [{ id: '01A', name: 'A', own_cents: 1000, used_cents: 0 }],
      }),
    )
    expect(own.find(id('limits-none')).exists()).toBe(false)
    expect(own.get(id('limits-only-own')).text()).toContain(
      'only agencies with an amount of their own',
    )
    unmount?.()
    const all = await open(limits({ limits: ALL }))
    expect(all.find(id('limits-none')).exists()).toBe(false)
    expect(all.find(id('limits-only-own')).exists()).toBe(false)
  })

  it.each([
    ['platform', '250', 25000],
    ['agency_default', '50', 5000],
    ['run', '0.50', 50],
  ] as const)(
    'sets %s: an example in the empty field, a real amount and a reason to send',
    async (scope, example, cents) => {
      const w = await open(limits())
      await w.get(id(`limit-change-${scope}`)).trigger('click')
      await flushPromises()
      const field = shown('limit-amount').querySelector('input')
      expect(field?.value).toBe('')
      expect(field?.placeholder).toBe(example)

      // The example is not a value: a reason alone sends nothing.
      await type('limit-reason', REASON)
      expect(saveOff()).toBe(true)
      await type('limit-amount', 'a lot')
      expect(saveOff()).toBe(true)
      expect(shown('limit-amount').textContent).toContain('Enter an amount such as')
      await type('limit-amount', example)
      expect(saveOff()).toBe(false)
      await type('limit-reason', 'too short')
      expect(saveOff()).toBe(true)
      await type('limit-reason', `  ${REASON}  `)

      vi.mocked(adminAiLimitsApi.set).mockResolvedValue({ data: limits({ limits: ALL }) })
      await save()
      expect(adminAiLimitsApi.set).toHaveBeenCalledWith({
        scope,
        amount_cents: cents,
        reason: REASON,
      })
      expect(w.get(id(`limit-amount-${scope}`)).text()).not.toBe('Not set')
    },
  )

  it('gives one agency its own amount: the agency is picked by name', async () => {
    const w = await open(limits({ limits: ALL }))
    await w.get(id('limit-add-agency')).trigger('click')
    await flushPromises()
    expect(adminAgenciesApi.list).toHaveBeenCalledWith({ search: '', per_page: 20 })
    await type('limit-amount', '12,5')
    await type('limit-reason', REASON)
    expect(saveOff()).toBe(true)
    w.getComponent({ name: 'VAutocomplete' }).vm.$emit('update:modelValue', {
      id: '01AGENCY',
      name: 'North Agency',
    })
    await flushPromises()
    vi.mocked(adminAiLimitsApi.set).mockResolvedValue({ data: limits({ limits: ALL }) })
    await save()
    expect(adminAiLimitsApi.set).toHaveBeenCalledWith({
      scope: 'agency',
      agency: '01AGENCY',
      amount_cents: 1250,
      reason: REASON,
    })
  })

  it('agencies: own amount or the default, what was used; an own amount can be changed and taken away, with a reason', async () => {
    const w = await open(
      limits({
        limits: ALL,
        used_cents: 1234,
        agencies: [
          { id: '01OWN', name: 'Own Agency', own_cents: 1050, used_cents: 34 },
          { id: '01DEF', name: 'Default Agency', own_cents: null, used_cents: 1200 },
        ],
      }),
    )
    expect(w.get(id('limits-used')).text()).toContain('$12.34 of $250.00')
    expect(w.findAll(id('limit-agency-own')).map((x) => x.text())).toEqual(['$10.50', 'Default'])
    expect(w.findAll(id('limit-agency-used')).map((x) => x.text())).toEqual(['$0.34', '$12.00'])
    expect(w.findAll(id('limit-agency-remove'))).toHaveLength(1)

    await w.findAll(id('limit-agency-change'))[0]!.trigger('click')
    await flushPromises()
    expect(shown('limit-amount').querySelector('input')?.value).toBe('10.50')
    expect(document.body.querySelector(id('limit-agency-pick'))).toBeNull()

    await w.get(id('limit-agency-remove')).trigger('click')
    await flushPromises()
    expect(document.body.querySelector(id('limit-amount'))).toBeNull()
    expect(saveOff()).toBe(true)
    await type('limit-reason', REASON)
    vi.mocked(adminAiLimitsApi.removeOwn).mockResolvedValue({ data: limits({ limits: ALL }) })
    await save()
    expect(adminAiLimitsApi.removeOwn).toHaveBeenCalledWith('01OWN', REASON)
    expect(adminAiLimitsApi.set).not.toHaveBeenCalled()
  })

  it('the last changes: who, when, from what to what and why, as plain text', async () => {
    const hostile = '<img src=x onerror=alert(1)>'
    const base = { agency: null, changed_by: 'Ada Admin', changed_at: '2026-12-14T09:30:00Z' }
    const w = await open(
      limits({
        limits: ALL,
        changes: [
          {
            ...base,
            id: '2',
            scope: 'agency',
            agency: 'North',
            old_cents: 1000,
            new_cents: null,
            reason: hostile,
          },
          {
            ...base,
            id: '1',
            scope: 'run',
            old_cents: null,
            new_cents: 50,
            reason: 'First amount',
          },
        ],
      }),
    )
    const rows = w.findAll(id('limit-change')).map((x) => x.text())
    expect(rows[0]).toContain('North')
    expect(rows[0]).toContain('$10.00')
    expect(rows[0]).toContain('Removed')
    expect(rows[0]).toContain(hostile)
    expect(rows[1]).toContain('Not set')
    expect(rows[1]).toContain('$0.50')
    expect(rows[1]).toContain('Ada Admin')
    expect(w.find('img').exists()).toBe(false)
  })

  it('a save that fails says so and keeps what was typed', async () => {
    const w = await open(limits())
    await w.get(id('limit-change-run')).trigger('click')
    await flushPromises()
    await type('limit-amount', '1')
    await type('limit-reason', REASON)
    vi.mocked(adminAiLimitsApi.set).mockRejectedValue(new Error('offline'))
    await save()
    expect(shown('limit-save-failed').textContent).toContain('Not saved')
    expect(shown('limit-amount').querySelector('input')?.value).toBe('1')
    expect(w.get(id('limit-amount-run')).text()).toBe('Not set')
  })

  it.each([
    ['off', 'AI is not set up on this server'],
    ['no_key', 'key of the AI service is missing'],
    ['no_model', 'No AI model is chosen'],
    ['model_price_unknown', 'price of the chosen AI model is not known'],
    ['production_route_open', 'not allowed on the live site yet'],
    ['something_new', 'AI is not available on this server'],
  ])('the service is not ready (%s): says why', async (why, text) => {
    const w = await open(
      limits({ limits: ALL, provider: { name: 'off', model: null, not_ready: why } }),
    )
    expect(w.get(id('limits-not-ready')).text()).toContain(text)
  })

  it('with the flag off (404) there is one sentence and no form; another failure reads as a failure', async () => {
    const gone = new ApiError({
      status: 404,
      code: 'not_found',
      message: 'x',
      details: [],
      requestId: null,
    } as never)
    const off = await open(gone)
    expect(off.get(id('limits-off')).text()).toContain('AI drafts are switched off')
    expect(off.find(id('limit-platform')).exists()).toBe(false)
    unmount?.()
    const failed = await open(new Error('offline'))
    expect(failed.get(id('limits-error')).text()).toContain("couldn't load")
    expect(failed.find(id('limits-off')).exists()).toBe(false)
  })
})

describe('amounts', () => {
  it('reads what a person types, digit by digit', () => {
    expect(['250', '0.50', '0,5', '0.29', ' 1.07 ', '0'].map(toCents)).toEqual([
      25000, 50, 50, 29, 107, 0,
    ])
    expect(['', '1.234', '-5', '1e3', '1,000', '$5', '.5', '1234567'].map(toCents)).toEqual(
      Array(8).fill(null),
    )
    expect([25000, 50, 1050, 0].map(toTyped)).toEqual(['250', '0.50', '10.50', '0'])
  })
})
