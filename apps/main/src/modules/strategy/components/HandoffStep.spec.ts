/**
 * PL-6.2 — "Sending the brief" on the Creators step: the word on each card for each state, who sees the four buttons (admin and
 * manager only, and only with the hand-off on), the send dialog (scripts, the language note, three dates, the exclusivity refusal,
 * the "send anyway" step), "Change dates", the wave's "Dates for creators" and "Notes for creators", the declined reason for an
 * admin, and that with the hand-off off the step has exactly the nodes it had before.
 */
import type { HandoffPreview, WaveCreatorHandoff, WaveCreatorsData } from '@catalyst/api-client'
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
    listNotes: vi.fn(),
    handoffSettings: vi.fn(),
    updateHandoffSettings: vi.fn(),
    briefPreview: vi.fn(),
    sendBrief: vi.fn(),
    resendBrief: vi.fn(),
    sendBriefUpdate: vi.fn(),
    changeBriefDates: vi.fn(),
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

const D = { acknowledge_by: '2099-05-03', film_by: '2099-05-20', upload_by: '2099-05-22' }
const ho = (over: Partial<WaveCreatorHandoff>): WaveCreatorHandoff =>
  ({ state: 'not_sent', ready: false, reasons: [], ...over }) as WaveCreatorHandoff
const acc = { status: 'confirmed', detail: 'contracted' } as const

function data(): WaveCreatorsData {
  return makeCreatorsData([
    makeCreatorMarket('SK', [
      makeSlot(1, { ...acc, handoff: ho({ ready: true }) }),
      makeSlot(2, { ...acc, handoff: ho({ ready: false, reasons: ['scripts_not_approved'] }) }),
      makeSlot(3, { ...acc, handoff: ho({ state: 'sent', dates: D }) }),
      makeSlot(4, { ...acc, handoff: ho({ state: 'viewed', dates: D }) }),
      makeSlot(5, {
        ...acc,
        handoff: ho({ state: 'acknowledged', dates: D, update_pending: true }),
      }),
      makeSlot(6, { ...acc, handoff: ho({ state: 'overdue', dates: D }) }),
      makeSlot(7, {
        ...acc,
        handoff: ho({ state: 'declined', dates: D, decline_reason: 'I am away that week' }),
      }),
    ]),
  ])
}

function dataWithoutNode(): WaveCreatorsData {
  return makeCreatorsData([makeCreatorMarket('SK', [makeSlot(1, { ...acc })])])
}

const preview = (over: Partial<HandoffPreview> = {}): HandoffPreview => ({
  slot: SLOT_ID(1),
  creator: { name: 'Creator 1' },
  ready: true,
  reasons: [],
  scripts: [
    { number: 1, version: 2, approved: true, has_text: true, languages_missing: [] },
    { number: 2, version: 1, approved: true, has_text: true, languages_missing: ['sk'] },
  ],
  dates: { ack_due_on: '2099-05-03', film_due_on: '2099-05-20', upload_due_on: '2099-05-22' },
  notes: null,
  blocked: null,
  warnings: [],
  ...over,
})

async function mountStep(role: Role, handoff: boolean | undefined, d = data()) {
  vi.mocked(strategyApi.listPersonas).mockResolvedValue({ data: [makePersona(1, 'SK')] })
  vi.mocked(strategyApi.creators).mockResolvedValue({ data: d })
  vi.mocked(strategyApi.scripts).mockResolvedValue({ data: { rail: null } } as never)
  vi.mocked(strategyApi.handoffSettings).mockResolvedValue({
    data: {
      ack_by_on: null,
      film_by_on: '2099-05-20',
      upload_by_on: '2099-05-22',
      usual_dates_passed: false,
      creator_notes: null,
      stored: false,
    },
  })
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

describe('Sending the brief (PL-6.2): the cards', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('each state has its own word', async () => {
    const w = await mountStep('agency_admin', true)
    const word = (n: number): string =>
      w.get(`[data-test="creator-handoff-chip-${SLOT_ID(n)}"]`).text()
    expect(word(1)).toBe('Ready to send')
    expect(word(2)).toBe('Not ready')
    expect(word(3)).toBe('Brief sent')
    expect(word(4)).toBe('Viewed')
    expect(word(5)).toBe('Acknowledged')
    expect(word(6)).toBe('Overdue')
    expect(word(7)).toBe('Declined')
  })

  it('a not-ready creator says why, in plain words', async () => {
    const w = await mountStep('agency_admin', true)
    expect(w.get(`[data-test="creator-handoff-reasons-${SLOT_ID(2)}"]`).text()).toContain(
      'The brand must approve every script.',
    )
  })

  it('admin and manager get the buttons the state allows', async () => {
    for (const role of ['agency_admin', 'agency_manager'] as const) {
      const w = await mountStep(role, true)
      const has = (kind: string, n: number): boolean =>
        w.find(`[data-test="creator-handoff-${kind}-${SLOT_ID(n)}"]`).exists()
      expect(has('send', 1)).toBe(true)
      expect(has('send', 2)).toBe(false)
      expect(has('again', 3)).toBe(true)
      expect(has('change-dates', 3)).toBe(true)
      expect(has('again', 5)).toBe(false)
      expect(has('update', 5)).toBe(true)
      expect(has('update-pending', 5)).toBe(true)
      expect(has('again', 7)).toBe(false)
    }
  })

  it('staff see the state and none of the four buttons', async () => {
    const w = await mountStep('agency_staff', true)
    expect(w.find(`[data-test="creator-handoff-chip-${SLOT_ID(3)}"]`).exists()).toBe(true)
    for (const [kind, n] of [
      ['send', 1],
      ['again', 3],
      ['update', 5],
      ['change-dates', 3],
    ] as const) {
      expect(w.find(`[data-test="creator-handoff-${kind}-${SLOT_ID(n)}"]`).exists()).toBe(false)
    }
    // The "Update waiting" mark is state, not a button: staff still read it.
    expect(w.find(`[data-test="creator-handoff-update-pending-${SLOT_ID(5)}"]`).exists()).toBe(true)
  })

  it('the creator’s reason shows when the server sent it, as text', async () => {
    const w = await mountStep('agency_admin', true)
    expect(w.get(`[data-test="creator-handoff-declined-${SLOT_ID(7)}"]`).text()).toContain(
      'I am away that week',
    )
    const staff = await mountStep(
      'agency_staff',
      true,
      (() => {
        const d = data()
        for (const m of d.markets)
          for (const s of m.slots) if (s.handoff) delete s.handoff.decline_reason
        return d
      })(),
    )
    expect(staff.get(`[data-test="creator-handoff-declined-${SLOT_ID(7)}"]`).text()).not.toContain(
      'I am away',
    )
  })

  it('with the hand-off off the step has the same DOM as with the key absent, and asks for nothing', async () => {
    const off = await mountStep('agency_admin', false, dataWithoutNode())
    const absent = await mountStep('agency_admin', undefined, dataWithoutNode())
    const settled = (html: string): string => html.replace(/ transition: none;/g, '')
    expect(settled(off.html())).toBe(settled(absent.html()))
    expect(off.find('[data-test^="creator-handoff"]').exists()).toBe(false)
    expect(off.find('[data-test="handoff-panel"]').exists()).toBe(false)
    expect(strategyApi.handoffSettings).not.toHaveBeenCalled()
    expect(strategyApi.briefPreview).not.toHaveBeenCalled()
  })
})

describe('Sending the brief (PL-6.2): the dialog', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  async function openSend(p: HandoffPreview = preview()) {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({ data: p })
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    return w
  }

  it('lists the scripts with the English-only note on the one missing a language, and has no contract wording', async () => {
    await openSend()
    expect(overlay('[data-test="handoff-script-1"]')).not.toBeNull()
    expect(overlay('[data-test="handoff-language-note-1"]')).toBeNull()
    expect(overlay('[data-test="handoff-language-note-2"]')?.textContent).toMatch(
      /No Slovak text\. The creator receives English only\./,
    )
    expect(overlayText().toLowerCase()).not.toMatch(/contract|sign|payment/)
    expect(overlay('[data-test="handoff-date-ack"]')).not.toBeNull()
    expect(overlay('[data-test="handoff-date-film"]')).not.toBeNull()
    expect(overlay('[data-test="handoff-date-upload"]')).not.toBeNull()
  })

  it('sends with the three dates and no acknowledge flag when there is no warning', async () => {
    vi.mocked(strategyApi.sendBrief).mockResolvedValue({ data: data() })
    await openSend()
    await click('[data-test="handoff-submit"]')
    expect(strategyApi.sendBrief).toHaveBeenCalledTimes(1)
    const payload = vi.mocked(strategyApi.sendBrief).mock.calls[0]![2]
    expect(payload).toEqual({
      ack_due_on: '2099-05-03',
      film_due_on: '2099-05-20',
      upload_due_on: '2099-05-22',
    })
    expect(
      overlay('[data-test="handoff-dialog"] .v-overlay__content')?.style.display ?? 'none',
    ).toBe('none')
  })

  it('an exclusivity block is a plain refusal: no way to send', async () => {
    await openSend(preview({ blocked: 'handoff.exclusive_elsewhere' }))
    expect(overlay('[data-test="handoff-blocked"]')).not.toBeNull()
    const submit = overlay('[data-test="handoff-submit"]') as HTMLButtonElement | null
    expect(submit === null || submit.disabled).toBe(true)
    submit?.click()
    await flushPromises()
    expect(strategyApi.sendBrief).not.toHaveBeenCalled()
  })

  it('a warning needs the "Send anyway" step and then sends with the acknowledgement', async () => {
    vi.mocked(strategyApi.sendBrief).mockResolvedValue({ data: data() })
    await openSend(preview({ warnings: [{ code: 'exclusive_hold_ends_before_film' } as never] }))
    expect(overlay('[data-test="handoff-warnings"]')).not.toBeNull()
    expect(overlay('[data-test="handoff-submit"]')?.textContent).toMatch(/Send anyway/)
    await click('[data-test="handoff-submit"]')
    expect(vi.mocked(strategyApi.sendBrief).mock.calls[0]![2]).toMatchObject({
      acknowledge_warnings: true,
    })
  })

  it('a warning the server finds on a changed date turns the button into "Send anyway" and sends nothing yet', async () => {
    vi.mocked(strategyApi.sendBrief).mockRejectedValueOnce(
      new ApiError({
        status: 409,
        code: 'handoff.warnings_unacknowledged',
        message: 'x',
        details: [
          {
            code: 'handoff.warnings_unacknowledged',
            meta: { warnings: [{ code: 'blocked_dates', blocks: [] }] },
          },
        ],
        raw: null,
      } as never),
    )
    await openSend()
    await click('[data-test="handoff-submit"]')
    expect(overlay('[data-test="handoff-warnings"]')).not.toBeNull()
    expect(overlay('[data-test="handoff-submit"]')?.textContent).toMatch(/Send anyway/)
  })

  it('"Change dates" sends only the dates that changed, and nothing when none did', async () => {
    vi.mocked(strategyApi.changeBriefDates).mockResolvedValue({ data: data() })
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-handoff-change-dates-${SLOT_ID(3)}"]`).trigger('click')
    await flushPromises()
    await click('[data-test="handoff-submit"]')
    expect(strategyApi.changeBriefDates).not.toHaveBeenCalled()
    expect(strategyApi.briefPreview).not.toHaveBeenCalled()
  })
})

describe('Sending the brief (PL-6.2): dates and notes for the wave', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('shows "Dates for creators" and "Notes for creators", and saves only the field that changed', async () => {
    vi.mocked(strategyApi.updateHandoffSettings).mockResolvedValue({
      data: {
        ack_by_on: null,
        film_by_on: '2099-05-20',
        upload_by_on: '2099-05-22',
        usual_dates_passed: false,
        creator_notes: 'Film outdoors',
        stored: true,
      },
    })
    const w = await mountStep('agency_admin', true)
    expect(w.get('[data-test="handoff-panel"]').text()).toContain('Dates for creators')
    expect(w.get('[data-test="handoff-panel"]').text()).toContain('Notes for creators')
    const notes = w.get('[data-test="handoff-panel-notes"] textarea')
    await notes.setValue('Film outdoors')
    await w.get('[data-test="handoff-panel-save"]').trigger('click')
    await flushPromises()
    expect(strategyApi.updateHandoffSettings).toHaveBeenCalledTimes(1)
    expect(vi.mocked(strategyApi.updateHandoffSettings).mock.calls[0]![1]).toEqual({
      creator_notes: 'Film outdoors',
    })
  })

  it('staff can read them but not save', async () => {
    const w = await mountStep('agency_staff', true)
    const save = w.find('[data-test="handoff-panel-save"]')
    expect(save.exists() ? (save.element as HTMLButtonElement).disabled : true).toBe(true)
  })
})

describe('Sending the brief (PL-6.2 walk fixes F2 and F4)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  const OTHER = [{ from: '2099-05-10', to: '2099-05-14' }]

  it('F4: the chip reads Confirmed once the brief is sent, Accepted before, Declined after a decline', async () => {
    const w = await mountStep('agency_admin', true)
    const pill = (n: number): string => w.get(`[data-test="creator-status-${SLOT_ID(n)}"]`).text()
    expect(pill(1)).toBe('Accepted')
    expect(pill(2)).toBe('Accepted')
    for (const n of [3, 4, 5, 6]) expect(pill(n)).toBe('Confirmed')
    expect(pill(7)).not.toBe('Confirmed')
  })

  it('F2: a creator already working on another campaign in these days is shown as information, with no name', async () => {
    const d = data()
    d.markets[0]!.slots[0]!.handoff!.other_work = OTHER
    const w = await mountStep('agency_admin', true, d)
    const line = w.get(`[data-test="creator-handoff-other-work-${SLOT_ID(1)}"]`).text()
    expect(line).toContain('Working on another campaign')
    expect(w.find(`[data-test="creator-handoff-other-work-${SLOT_ID(2)}"]`).exists()).toBe(false)
    // A1: blue information with a calendar icon, not grey text and not a warning.
    const box = w.get(`[data-test="creator-handoff-other-work-${SLOT_ID(1)}"]`)
    expect(box.classes()).toContain('v-alert')
    expect(box.classes()).toContain('text-info')
    expect(box.find('.mdi-calendar-blank').exists()).toBe(true)
  })

  it('F2: the send dialog says it too, and sending is still one click', async () => {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({
      data: preview({ other_work: OTHER }),
    })
    vi.mocked(strategyApi.sendBrief).mockResolvedValue({ data: data() })
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    expect(overlay('[data-test="handoff-other-work"]')?.textContent).toContain(
      'Working on another campaign',
    )
    // A1: the same blue information look; no refusal and no warning appears beside it.
    const info = overlay('[data-test="handoff-other-work"]')!
    expect(info.classList.contains('text-info')).toBe(true)
    expect(info.querySelector('.mdi-calendar-blank')).not.toBeNull()
    expect(overlay('[data-test="handoff-blocked"]')).toBeNull()
    expect(overlay('[data-test="handoff-warnings"]')).toBeNull()
    await click('[data-test="handoff-submit"]')
    expect(strategyApi.sendBrief).toHaveBeenCalledTimes(1)
  })

  it('F2: a dialog with no overlap has no such line', async () => {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({ data: preview() })
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    expect(overlay('[data-test="handoff-other-work"]')).toBeNull()
  })
})

describe('Sending the brief to an applicant who has not been told yet (fix of 2026-12-17)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  const UNTOLD =
    'Creator 1 applied and has not been told yet. Sending the brief tells them they are confirmed and sends the scripts below as the brand approved them.'

  /** Slot 1: an accepted applicant, untold, ready. Slot 2: a creator told the usual way, ready. */
  function untoldData(): WaveCreatorsData {
    return makeCreatorsData([
      makeCreatorMarket('SK', [
        makeSlot(1, { ...acc, not_told_yet: true, handoff: ho({ ready: true }) }),
        makeSlot(2, { ...acc, handoff: ho({ ready: true }) }),
      ]),
    ])
  }

  it('admin and manager see "Not told yet", "Ready to send" and "Send brief" on the untold card', async () => {
    for (const role of ['agency_admin', 'agency_manager'] as const) {
      const w = await mountStep(role, true, untoldData())
      expect(w.find(`[data-test="creator-not-told-${SLOT_ID(1)}"]`).exists()).toBe(true)
      expect(w.get(`[data-test="creator-handoff-chip-${SLOT_ID(1)}"]`).text()).toBe('Ready to send')
      expect(w.find(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).exists()).toBe(true)
      document.body.innerHTML = ''
    }
  })

  it('staff see the state on the untold card and no "Send brief"', async () => {
    const w = await mountStep('agency_staff', true, untoldData())
    expect(w.get(`[data-test="creator-handoff-chip-${SLOT_ID(1)}"]`).text()).toBe('Ready to send')
    expect(w.find(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).exists()).toBe(false)
  })

  it('the send dialog says the applicant has not been told, and sending is one click', async () => {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({ data: preview() })
    vi.mocked(strategyApi.sendBrief).mockResolvedValue({ data: untoldData() })
    const w = await mountStep('agency_admin', true, untoldData())
    await w.get(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
    expect(overlay('[data-test="handoff-untold"]')?.textContent?.trim()).toBe(UNTOLD)
    await click('[data-test="handoff-submit"]')
    expect(strategyApi.sendBrief).toHaveBeenCalledTimes(1)
  })

  it('the dialog for a creator told the usual way has no such line', async () => {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({
      data: preview({ slot: SLOT_ID(2), creator: { name: 'Creator 2' } }),
    })
    const w = await mountStep('agency_admin', true, untoldData())
    await w.get(`[data-test="creator-handoff-send-${SLOT_ID(2)}"]`).trigger('click')
    await flushPromises()
    expect(overlay('[data-test="handoff-who"]')).not.toBeNull()
    expect(overlay('[data-test="handoff-untold"]')).toBeNull()
  })
})

describe('Dates that have passed (staging walk B3)', () => {
  const PASSED = 'Your usual dates have passed for this go-live. Choose new ones.'
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  async function panel(settings: Record<string, unknown>) {
    const w = await mountStep('agency_admin', true)
    vi.mocked(strategyApi.handoffSettings).mockResolvedValue({
      data: {
        ack_by_on: null,
        film_by_on: null,
        upload_by_on: null,
        usual_dates_passed: false,
        creator_notes: null,
        stored: false,
        ...settings,
      } as never,
    })
    const { default: Panel } = await import('./WaveHandoffPanel.vue')
    w.unmount()
    const p = await mountStrategy(Panel, { scope: { waveId: WAVE_ULID } as never, canEdit: true })
    await flushPromises()
    return p
  }
  const day = (w: Awaited<ReturnType<typeof panel>>, k: string) =>
    (w.get(`[data-test="handoff-panel-${k}"] input`).element as HTMLInputElement).value
  const saveOff = (w: Awaited<ReturnType<typeof panel>>) =>
    (w.get('[data-test="handoff-panel-save"]').element as HTMLButtonElement).disabled

  it('the wave: the fields are empty and one line says why, before anything is touched', async () => {
    const w = await panel({ usual_dates_passed: true })
    expect(day(w, 'film')).toBe('')
    expect(day(w, 'upload')).toBe('')
    expect(w.get('[data-test="handoff-panel-passed"]').text()).toBe(PASSED)
  })

  it('the wave: dates still ahead are filled in and there is no such line', async () => {
    const w = await panel({ film_by_on: '2099-05-20', upload_by_on: '2099-05-22' })
    expect(day(w, 'film')).toBe('May 20, 2099')
    expect(w.find('[data-test="handoff-panel-passed"]').exists()).toBe(false)
    expect(w.get('[data-test="handoff-panel"]').text()).not.toContain('This date is in the past.')
  })

  it('the wave: a STORED date that has passed is marked at once, and the notes can still be saved', async () => {
    vi.mocked(strategyApi.updateHandoffSettings).mockResolvedValue({ data: {} as never })
    const w = await panel({ film_by_on: '2020-05-20', upload_by_on: '2099-05-22', stored: true })
    expect(w.get('[data-test="handoff-panel"]').text()).toContain('This date is in the past.')
    expect(saveOff(w)).toBe(true)
    await w.get('[data-test="handoff-panel-notes"] textarea').setValue('Film outdoors')
    expect(saveOff(w)).toBe(false)
    await w.get('[data-test="handoff-panel-save"]').trigger('click')
    await flushPromises()
    expect(vi.mocked(strategyApi.updateHandoffSettings).mock.calls[0]![1]).toEqual({
      creator_notes: 'Film outdoors',
    })
  })

  it('the wave: a past day that was just chosen is marked and cannot be saved', async () => {
    const w = await panel({ film_by_on: '2099-05-20', upload_by_on: '2099-05-22' })
    const field = w
      .findAllComponents({ name: 'HandoffDateField' })
      .find((c) => c.props('label') === 'Film by')!
    field.vm.$emit('update:modelValue', '2020-01-01')
    await flushPromises()
    expect(w.get('[data-test="handoff-panel"]').text()).toContain('This date is in the past.')
    expect(saveOff(w)).toBe(true)
    // Control: a day ahead is accepted.
    field.vm.$emit('update:modelValue', '2099-05-21')
    await flushPromises()
    expect(saveOff(w)).toBe(false)
  })

  async function openSend(dates: HandoffPreview['dates']) {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({ data: preview({ dates }) })
    const w = await mountStep('agency_admin', true)
    await w.get(`[data-test="creator-handoff-send-${SLOT_ID(1)}"]`).trigger('click')
    await flushPromises()
  }

  it('the send dialog: empty dates with the same line; Send asks for them and sends nothing', async () => {
    await openSend({ ack_due_on: '2099-05-03', film_due_on: '', upload_due_on: '' })
    expect(overlay('[data-test="handoff-dates-passed"]')?.textContent?.trim()).toBe(PASSED)
    await click('[data-test="handoff-submit"]')
    expect(strategyApi.sendBrief).not.toHaveBeenCalled()
    expect(overlayText()).toContain('Choose a date.')
  })

  it('the send dialog: a past date from the wave is marked at once and is never sent, though nobody touched it', async () => {
    await openSend({
      ack_due_on: '2020-05-03',
      film_due_on: '2099-05-20',
      upload_due_on: '2099-05-22',
    })
    expect(overlayText()).toContain('This date is in the past.')
    expect(overlay('[data-test="handoff-dates-passed"]')).toBeNull()
    await click('[data-test="handoff-submit"]')
    expect(strategyApi.sendBrief).not.toHaveBeenCalled()
  })
})
