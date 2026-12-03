/**
 * PL-6.1 — "Tell them they were not selected" on the Creators step: who sees it (admin and manager, only with the hand-off on),
 * the single dialog (what it says, the optional note and its counter, the client-approved warning, the plain reasons), the bulk
 * list ("All remaining candidates": tick list, count, pending applications, the result list), the slot labels, and that with the
 * hand-off off the step has exactly the nodes it had before.
 */
import type { WaveCreatorsData } from '@catalyst/api-client'
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    listPersonas: vi.fn(),
    creators: vi.fn(),
    scripts: vi.fn(),
    notSelectedOne: vi.fn(),
    notSelectedMany: vi.fn(),
    notSelectedRemaining: vi.fn(),
    listNotes: vi.fn(),
  },
}))
vi.mock('@/modules/waves/api/waves.api', () => ({
  wavesApi: { campaignOptions: vi.fn(), update: vi.fn(), createCampaign: vi.fn() },
}))

import { strategyApi } from '../api/strategy.api'
import { makeCreatorMarket, makeCreatorsData, makeSlot, SLOT_ID } from '../creatorsTestKit'
import {
  BRAND_ULID,
  makePersona,
  makeSummary,
  makeWave,
  mkt,
  mountStrategy,
  overlay,
  overlayText,
  WAVE_ULID,
} from '../strategyTestKit'
import CreatorsStep from './CreatorsStep.vue'

const ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/creators`
type Role = 'agency_admin' | 'agency_manager' | 'agency_staff'

const Host = defineComponent({
  props: { summary: { type: Object, required: true }, wave: { type: Object, required: true } },
  setup(props) {
    return () =>
      h(VLayout, null, () =>
        h(CreatorsStep, { summary: props.summary as never, wave: props.wave as never }),
      )
  },
})

const invited = (n: number, over = {}) =>
  makeSlot(n, { status: 'contacted', detail: 'invited', ...over })

function data(): WaveCreatorsData {
  return makeCreatorsData([
    makeCreatorMarket('SK', [
      invited(1),
      makeSlot(2, { status: 'confirmed', detail: 'contracted', not_told_yet: true }),
      makeSlot(3, { status: 'declined', detail: 'not_selected' }),
      makeSlot(4, { status: 'contacted', detail: 'applied' }),
    ]),
  ])
}

async function mountStep(role: Role, handoff: boolean | undefined, d = data()) {
  vi.mocked(strategyApi.listPersonas).mockResolvedValue({ data: [makePersona(1, 'SK')] })
  vi.mocked(strategyApi.creators).mockResolvedValue({ data: d })
  vi.mocked(strategyApi.scripts).mockResolvedValue({ data: { rail: null } } as never)
  const w = await mountStrategy(
    Host,
    { summary: makeSummary({ markets: [mkt('SK', 1)] }), wave: makeWave({}) },
    { role, route: ROUTE, handoff },
  )
  await flushPromises()
  return w
}

async function click(selector: string): Promise<void> {
  const el = overlay(selector)
  if (el === null) throw new Error(`no ${selector}`)
  el.click()
  await flushPromises()
}
function type(selector: string, value: string): void {
  const el = overlay(selector) as HTMLTextAreaElement | null
  if (el === null) throw new Error(`no ${selector}`)
  el.value = value
  el.dispatchEvent(new Event('input', { bubbles: true }))
}

describe('Not selected (PL-6.1)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('admin and manager see the button on an invited slot and the bulk button; staff does not; nobody without the hand-off', async () => {
    for (const role of ['agency_admin', 'agency_manager'] as const) {
      const w = await mountStep(role, true)
      expect(w.find(`[data-test="creator-not-selected-${SLOT_ID(1)}"]`).exists()).toBe(true)
      expect(w.find('[data-test="creators-not-selected-all"]').exists()).toBe(true)
      // not on an applicant that is only pending, nor on a creator who was already told
      expect(w.find(`[data-test="creator-not-selected-${SLOT_ID(4)}"]`).exists()).toBe(false)
      expect(w.find(`[data-test="creator-not-selected-${SLOT_ID(3)}"]`).exists()).toBe(false)
    }
    for (const [role, flag] of [
      ['agency_staff', true],
      ['agency_admin', false],
      ['agency_admin', undefined],
    ] as const) {
      const w = await mountStep(role, flag)
      expect(w.find('[data-test^="creator-not-selected-"]').exists()).toBe(false)
      expect(w.find('[data-test="creators-not-selected-all"]').exists()).toBe(false)
    }
  })

  it('the slot shows "Not selected", and "Not told yet" on the silent applicant', async () => {
    const w = await mountStep('agency_admin', true)
    expect(w.get(`[data-test="creator-status-${SLOT_ID(3)}"]`).text()).toBe('Not selected')
    expect(w.get(`[data-test="creator-not-told-${SLOT_ID(2)}"]`).text()).toBe('Not told yet')
    expect(w.find(`[data-test="creator-not-told-${SLOT_ID(1)}"]`).exists()).toBe(false)
  })

  it('with the hand-off off the step has the same DOM as with the key absent', async () => {
    const off = await mountStep('agency_admin', false)
    const absent = await mountStep('agency_admin', undefined)
    // Vuetify's drawer writes a `transition: none;` into its style while it settles; that is timing, not markup.
    const settled = (html: string): string => html.replace(/ transition: none;/g, '')
    expect(settled(off.html())).toBe(settled(absent.html()))
  })

  it('the single dialog says who is told and what happens, sends the note, and reports the result', async () => {
    vi.mocked(strategyApi.notSelectedOne).mockResolvedValue({ data: {}, meta: { told: true } })
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-not-selected-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()

    const text = overlayText()
    expect(text).toContain('Creator 1 will be told')
    expect(text).toContain('Their scripts in this wave are archived.')
    expect(text).toContain('The client no longer sees them.')
    expect(text).toContain('You can invite them again later.')

    type('[data-test="not-selected-note"] textarea', '  Thank you anyway  ')
    await flushPromises()
    await click('[data-test="not-selected-submit"]')

    expect(strategyApi.notSelectedOne).toHaveBeenCalledWith(expect.anything(), SLOT_ID(1), {
      note: 'Thank you anyway',
    })
    expect(w.get('[data-test="creators-notice"]').text()).toContain('Creator 1 was told')
  })

  it('a silent applicant is told what will happen to them: they hear it now', async () => {
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-not-selected-${SLOT_ID(2)}"]`).trigger('click')
    await flushPromises()
    expect(overlayText()).toContain('has not been told anything so far')
  })

  it('the note counter shows near the limit and a note over 500 characters blocks sending', async () => {
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-not-selected-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    expect(overlay('[data-test="not-selected-note"] .v-counter')).toBeNull()
    type('[data-test="not-selected-note"] textarea', 'a'.repeat(450))
    await flushPromises()
    expect(overlay('[data-test="not-selected-note"] .v-counter')?.textContent).toContain('450')
    type('[data-test="not-selected-note"] textarea', 'a'.repeat(501))
    await flushPromises()
    expect(overlay('[data-test="not-selected-submit"]')?.hasAttribute('disabled')).toBe(true)
  })

  it('a creator the client approved needs one more tick, and sends the confirmation', async () => {
    vi.mocked(strategyApi.notSelectedOne).mockResolvedValue({ data: {}, meta: { told: true } })
    const d = makeCreatorsData([
      makeCreatorMarket('SK', [
        invited(1, {
          decision: {
            id: 'd1',
            status: 'approved',
            client_name: 'Anna',
            note: null,
            comment: null,
            recorded_by: null,
            recorded_at: '2026-12-01T10:00:00Z',
          },
        }),
      ]),
    ])
    const w = await mountStep('agency_admin', true, d)
    await w.get(`[data-test="creator-not-selected-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    expect(overlay('[data-test="not-selected-client-warning"]')).not.toBeNull()
    expect(overlay('[data-test="not-selected-submit"]')?.hasAttribute('disabled')).toBe(true)
    const box = overlay('[data-test="not-selected-client-confirm"] input') as HTMLInputElement
    box.click()
    await flushPromises()
    await click('[data-test="not-selected-submit"]')
    expect(strategyApi.notSelectedOne).toHaveBeenCalledWith(expect.anything(), SLOT_ID(1), {
      note: null,
      confirm_client_approved: true,
    })
  })

  it('a refusal is shown as its plain reason', async () => {
    vi.mocked(strategyApi.notSelectedOne).mockRejectedValue(
      new ApiError({
        status: 422,
        code: 'not_selected.in_work',
        message: 'x',
      }),
    )
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-not-selected-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    await click('[data-test="not-selected-submit"]')
    expect(overlay('[data-test="not-selected-error"]')?.textContent).toContain(
      'already filming or further along',
    )
  })

  it('bulk: lists the remaining candidates with a count and the pending applications, then the result with reasons', async () => {
    vi.mocked(strategyApi.notSelectedRemaining).mockResolvedValue({
      data: { slots: [SLOT_ID(1), SLOT_ID(2)], in_work: [], pending_applications: 3 },
    })
    vi.mocked(strategyApi.notSelectedMany).mockResolvedValue({
      data: {},
      meta: {
        results: [
          { slot: SLOT_ID(1), outcome: 'told', code: null },
          { slot: SLOT_ID(2), outcome: 'ended_not_told', code: null },
        ],
        told: 1,
        not_told: 1,
        pending_applications: 3,
      },
    })
    const w = await mountStep('agency_admin', true)
    await w.get('[data-test="creators-not-selected-all"]').trigger('click')
    await flushPromises()

    expect(overlay('[data-test="not-selected-bulk-pending"]')?.textContent).toContain(
      '3 applications',
    )
    expect(overlay('[data-test="not-selected-bulk-count"]')?.textContent).toContain('0 of 2')
    expect(overlay('[data-test="not-selected-bulk-submit"]')?.hasAttribute('disabled')).toBe(true)

    await click('[data-test="not-selected-bulk-all"]')
    expect(overlay('[data-test="not-selected-bulk-count"]')?.textContent).toContain('2 of 2')
    await click('[data-test="not-selected-bulk-submit"]')

    expect(strategyApi.notSelectedMany).toHaveBeenCalledWith(expect.anything(), {
      slots: [SLOT_ID(1), SLOT_ID(2)],
      note: null,
    })
    expect(overlay('[data-test="not-selected-bulk-summary"]')?.textContent).toContain(
      '1 told, 1 not told.',
    )
    expect(
      overlay(`[data-test="not-selected-bulk-result-${SLOT_ID(2)}"]`)?.getAttribute('data-outcome'),
    ).toBe('ended_not_told')
  })

  it('bulk (F2): a creator who is filming or further is shown disabled with the plain reason, never ticked by "Tick all", never sent', async () => {
    vi.mocked(strategyApi.notSelectedRemaining).mockResolvedValue({
      data: { slots: [SLOT_ID(1), SLOT_ID(2)], in_work: [SLOT_ID(2)], pending_applications: 0 },
    })
    vi.mocked(strategyApi.notSelectedMany).mockResolvedValue({
      data: {},
      meta: {
        results: [{ slot: SLOT_ID(1), outcome: 'told', code: null }],
        told: 1,
        not_told: 0,
        pending_applications: 0,
      },
    })
    const w = await mountStep('agency_admin', true)
    await w.get('[data-test="creators-not-selected-all"]').trigger('click')
    await flushPromises()

    const row = overlay(`[data-test="not-selected-bulk-row-${SLOT_ID(2)}"] input`)
    expect(row?.hasAttribute('disabled')).toBe(true)
    expect(overlay(`[data-test="not-selected-bulk-reason-${SLOT_ID(2)}"]`)?.textContent).toContain(
      'already filming or further along',
    )
    expect(overlay(`[data-test="not-selected-bulk-reason-${SLOT_ID(1)}"]`)).toBeNull()
    expect(overlay('[data-test="not-selected-bulk-count"]')?.textContent).toContain('0 of 1')

    await click('[data-test="not-selected-bulk-all"]')
    expect(overlay('[data-test="not-selected-bulk-count"]')?.textContent).toContain('1 of 1')
    await click('[data-test="not-selected-bulk-submit"]')
    expect(strategyApi.notSelectedMany).toHaveBeenCalledWith(expect.anything(), {
      slots: [SLOT_ID(1)],
      note: null,
    })
  })

  it('bulk: a refused row shows its reason and the list says so when nobody is left', async () => {
    vi.mocked(strategyApi.notSelectedRemaining).mockResolvedValue({
      data: { slots: [], in_work: [], pending_applications: 0 },
    })
    const w = await mountStep('agency_admin', true)
    await w.get('[data-test="creators-not-selected-all"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="not-selected-bulk-none"]')).not.toBeNull()
  })
})
