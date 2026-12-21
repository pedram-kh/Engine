/**
 * Staging walk C4, C8 and C10 — the brief above a script: "Ready to send to the creator" with "Send brief to <name>" (admin and manager),
 * then where the brief, the footage and the editing stand. And on the Scripts step: only when there is something to say.
 */
import type { HandoffEditingLine, WaveCreatorHandoff } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    scripts: vi.fn(),
    script: vi.fn(),
    listNotes: vi.fn(),
    listConcepts: vi.fn(),
    briefPreview: vi.fn(),
    sendBrief: vi.fn(),
    footage: vi.fn(),
  },
}))

import { strategyApi } from '../api/strategy.api'
import { makeOverview, makeRailCreator, makeScript, RAIL_SLOT, SCRIPT_ID } from '../scriptsTestKit'
import {
  BRAND_ULID,
  makeSummary,
  mkt,
  mountStrategy,
  overlay,
  overlayText,
  WAVE_ULID,
} from '../strategyTestKit'
import ScriptHandoffPanel from './ScriptHandoffPanel.vue'
import ScriptsStep from './ScriptsStep.vue'

const scope = { agencyId: 'A', brandId: BRAND_ULID, waveId: WAVE_ULID } as never
const ho = (over: Partial<WaveCreatorHandoff> = {}): WaveCreatorHandoff =>
  ({ state: 'not_sent', ready: true, reasons: [], ...over }) as WaveCreatorHandoff
const line = (over: Partial<HandoffEditingLine> = {}): HandoffEditingLine => ({
  job: 'J1',
  script: SCRIPT_ID(1),
  script_number: 1,
  state: 'pool',
  editor: null,
  ...over,
})
const footage = (over: object) =>
  ({ state: 'submitted', slots: 3, filled: 3, approved: 0, refilm: 0, ...over }) as never

async function panel(handoff: WaveCreatorHandoff, canManage = true) {
  const w = await mountStrategy(ScriptHandoffPanel, {
    creator: makeRailCreator(1, [1, 2], { handoff }),
    scriptId: SCRIPT_ID(1),
    scope,
    canManage,
  })
  await flushPromises()
  return w
}

beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  document.body.innerHTML = ''
})

describe('before the send', () => {
  it('says it is ready, and the button names the creator and opens the same dialog; after the send it says so', async () => {
    vi.mocked(strategyApi.briefPreview).mockResolvedValue({
      data: {
        slot: RAIL_SLOT(1),
        creator: { name: 'Creator 1' },
        ready: true,
        reasons: [],
        scripts: [{ number: 1, version: 2, approved: true, has_text: true, languages_missing: [] }],
        dates: { ack_due_on: '2099-05-03', film_due_on: '2099-05-20', upload_due_on: '2099-05-22' },
        notes: null,
        blocked: null,
        warnings: [],
      },
    } as never)
    vi.mocked(strategyApi.sendBrief).mockResolvedValue({ data: {} } as never)
    const w = await panel(ho())
    expect(w.get('[data-test="script-handoff-chip"]').text()).toBe('Ready to send to the creator')
    const send = w.get('[data-test="script-handoff-send"]')
    expect(send.text()).toBe('Send brief to Creator 1')
    expect(w.find('[data-test="script-footage"]').exists()).toBe(false)
    await send.trigger('click')
    await flushPromises()
    expect(strategyApi.briefPreview).toHaveBeenCalledWith(scope, RAIL_SLOT(1))
    overlay('[data-test="handoff-submit"]')?.click()
    await flushPromises()
    expect(strategyApi.sendBrief).toHaveBeenCalledTimes(1)
    expect(w.emitted('changed')).toHaveLength(1)
    expect(w.get('[data-test="script-handoff-notice"]').text()).toContain(
      'Brief sent to Creator 1.',
    )
    w.unmount()
  })

  it('staff read the state and get no button', async () => {
    const w = await panel(ho(), false)
    expect(w.get('[data-test="script-handoff-chip"]').text()).toBe('Ready to send to the creator')
    expect(w.find('[data-test="script-handoff-send"]').exists()).toBe(false)
    w.unmount()
  })
})

describe('after the send', () => {
  it('C8: "Review footage" once there is footage to look at, and it opens the review', async () => {
    vi.mocked(strategyApi.footage).mockResolvedValue({
      state: 'submitted',
      submitted_at: null,
      progress: { total: 0, files: 0 },
      slots: [],
    } as never)
    const w = await panel(ho({ state: 'acknowledged', footage: footage({}) }))
    expect(w.get('[data-test="script-handoff-chip"]').text()).toBe('Acknowledged')
    expect(w.find('[data-test="script-handoff-send"]').exists()).toBe(false)
    await w.get('[data-test="script-footage-review"]').trigger('click')
    await flushPromises()
    expect(strategyApi.footage).toHaveBeenCalledWith(scope, RAIL_SLOT(1))
    expect(overlayText()).toContain('Creator 1 · footage')
    w.unmount()
  })

  it('nothing submitted yet: the footage line has no button', async () => {
    const w = await panel(
      ho({ state: 'sent', footage: footage({ state: 'not_started', filled: 0 }) }),
    )
    expect(w.find('[data-test="script-footage"]').exists()).toBe(true)
    expect(w.find('[data-test="script-footage-review"]').exists()).toBe(false)
    w.unmount()
  })

  it.each([
    [line({ state: 'held' }), 'Waiting for release'],
    [line({ state: 'pool' }), 'In the open pool'],
    [line({ state: 'with_editor', editor: 'Mia' }), 'With Mia'],
    [line({ state: 'with_editor', editor: null }), 'With an editor'],
    [line({ state: 'in_review', editor: 'Mia' }), 'Edits to review'],
    [line({ state: 'approved', editor: 'Mia' }), 'Edits approved'],
    [line({ state: 'on_hold' }), 'Waiting for a new clip'],
  ])('C10: %j reads "%s", with a link to Editing', async (l, text) => {
    const w = await panel(
      ho({ state: 'acknowledged', editing: [l, line({ job: 'J2', script: SCRIPT_ID(2) })] }),
    )
    expect(w.get('[data-test="editing-state-J1"]').text()).toBe(text)
    // Only the open script's line: the other script's is on its own page.
    expect(w.find('[data-test="editing-state-J2"]').exists()).toBe(false)
    expect(w.get('[data-test="editing-state-open"]').attributes('href')).toBe(
      `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/editing`,
    )
    w.unmount()
  })

  it('no job for this script yet: no editing line', async () => {
    const w = await panel(ho({ state: 'acknowledged', editing: [line({ script: SCRIPT_ID(2) })] }))
    expect(w.find('[data-test="script-handoff"]').exists()).toBe(true)
    expect(w.find('[data-test="script-editing"]').exists()).toBe(false)
    w.unmount()
  })
})

describe('on the Scripts step', () => {
  const Host = defineComponent({
    props: { summary: { type: Object, required: true } },
    setup: (p) => () => h(VLayout, null, () => h(ScriptsStep, { summary: p.summary as never })),
  })
  async function step(handoff?: WaveCreatorHandoff) {
    const creator = makeRailCreator(1, [1], handoff === undefined ? {} : { handoff })
    vi.mocked(strategyApi.scripts).mockResolvedValue({
      data: makeOverview(mkt('SK', 1).market, [creator]),
    })
    vi.mocked(strategyApi.script).mockResolvedValue({ data: makeScript(1) })
    vi.mocked(strategyApi.listNotes).mockResolvedValue({ data: [] } as never)
    const w = await mountStrategy(
      Host,
      { summary: makeSummary({ markets: [mkt('SK', 1)] }) },
      {
        role: 'agency_admin',
        creatorsScripts: true,
        route: `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/scripts?script=${SCRIPT_ID(1)}`,
      },
    )
    await flushPromises()
    expect(w.find('[data-test="script-editor"]').exists()).toBe(true)
    return w
  }

  it.each([
    ['ready to send', ho(), true],
    ['sent', ho({ state: 'sent' }), true],
    ['not ready (its reasons are on the creator card)', ho({ ready: false }), false],
    ['no hand-off in the answer (the flag is off)', undefined, false],
  ])('%s: the panel is there %s', async (_what, handoff, there) => {
    const w = await step(handoff)
    expect(w.find('[data-test="script-handoff"]').exists()).toBe(there)
    w.unmount()
  })
})
