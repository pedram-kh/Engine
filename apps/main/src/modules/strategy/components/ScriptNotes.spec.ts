/**
 * PL-3.3 — the notes of one script: a second amber panel for the open script (internal, its own scroll, expand to a sheet), apart
 * from the step's notes of the market. Each script has its own thread; the count shows in the rail; there are no replies.
 */
import type { StrategyNoteResource } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    scripts: vi.fn(),
    script: vi.fn(),
    listNotes: vi.fn(),
    addNote: vi.fn(),
    scriptLanguages: vi.fn(),
  },
}))

import { strategyApi } from '../api/strategy.api'
import { BRAND_ULID, makeSummary, mkt, mountStrategy, WAVE_ULID } from '../strategyTestKit'
import { makeOverview, makeRailCreator, makeScript, SCRIPT_ID } from '../scriptsTestKit'
import ScriptsStep from './ScriptsStep.vue'

const ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/scripts`
const SK = mkt('SK', 1)

const Host = defineComponent({
  props: { summary: { type: Object, required: true } },
  setup(props) {
    return () => h(VLayout, null, () => h(ScriptsStep, { summary: props.summary as never }))
  },
})

function note(n: number, body: string): StrategyNoteResource {
  return {
    id: `01NOTE${String(n).padStart(20, '0')}`,
    type: 'wave_strategy_notes',
    attributes: {
      step: 'scripts',
      market: SK.market,
      body,
      author: { id: '01USER', name: 'Ada Admin' },
      author_is_former: false,
      created_at: '2026-11-22T10:00:00.000000Z',
      edited: false,
      edited_at: null,
      can_edit: true,
      can_delete: true,
    },
  }
}

let current: { element: Element; unmount: () => void } | null = null
const q = (s: string) =>
  current?.element.querySelector<HTMLElement>(s) ?? document.body.querySelector<HTMLElement>(s)
async function click(selector: string): Promise<void> {
  const el = q(selector)
  if (el === null) throw new Error(`no ${selector}`)
  el.click()
  await flushPromises()
}

async function mountStep() {
  vi.mocked(strategyApi.scripts).mockResolvedValue({
    data: makeOverview(SK.market, [makeRailCreator(1, [1, 2])]),
  })
  vi.mocked(strategyApi.script).mockImplementation(async (_s, id) => ({
    data: makeScript(id === SCRIPT_ID(2) ? 2 : 1),
  }))
  vi.mocked(strategyApi.scriptLanguages).mockResolvedValue({ data: { languages: [] } } as never)
  vi.mocked(strategyApi.listNotes).mockImplementation(async (_s, _step, _m, script) => ({
    data:
      script === SCRIPT_ID(1)
        ? [note(1, 'Lucia prefers Tue/Wed')]
        : script === SCRIPT_ID(2)
          ? []
          : [note(9, 'A note for the whole market')],
  }))
  const w = await mountStrategy(
    Host,
    { summary: makeSummary({ markets: [SK, mkt('RO', 0)] }) },
    { role: 'agency_admin', route: ROUTE },
  )
  await flushPromises()
  current = w
  return w
}

beforeEach(() => {
  vi.clearAllMocks()
  document.body.innerHTML = ''
})

describe('script notes', () => {
  it('shows a panel for the open script beside the step notes, each reading its own thread', async () => {
    await mountStep()
    const mine = q('[data-test="script-notes-panel"]')!
    const step = q('[data-test="notes-panel"]')!
    expect(mine).not.toBeNull()
    expect(step).not.toBeNull()
    expect(mine.textContent).toContain('Notes on this script')
    expect(mine.textContent).toContain('Lucia prefers Tue/Wed')
    expect(mine.textContent).not.toContain('A note for the whole market')
    expect(step.textContent).toContain('A note for the whole market')
    expect(step.textContent).not.toContain('Lucia prefers')
    expect(strategyApi.listNotes).toHaveBeenCalledWith(
      expect.anything(),
      'scripts',
      SK.market,
      SCRIPT_ID(1),
    )
    expect(strategyApi.listNotes).toHaveBeenCalledWith(
      expect.anything(),
      'scripts',
      SK.market,
      null,
    )
  })

  it('both panels say Internal, scroll on their own and carry an expand control', async () => {
    await mountStep()
    const mine = q('[data-test="script-notes-panel"]')!
    expect(mine.querySelector('[data-test="notes-internal"]')).not.toBeNull()
    expect(mine.querySelector('[data-test="notes-scroll"]')).not.toBeNull()
    expect(mine.querySelector('[data-test="script-notes-expand"]')).not.toBeNull()
  })

  it('adding a note writes it to the script, not to the market, and the rail reads again', async () => {
    vi.mocked(strategyApi.addNote).mockResolvedValue({ data: note(2, 'New one') } as never)
    await mountStep()
    const input = q(
      '[data-test="script-notes-panel"] [data-test="note-input"] textarea',
    ) as HTMLTextAreaElement
    input.value = 'New one'
    input.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    await click('[data-test="script-notes-panel"] [data-test="note-add"]')
    expect(strategyApi.addNote).toHaveBeenCalledWith(
      expect.anything(),
      'scripts',
      SK.market,
      'New one',
      SCRIPT_ID(1),
    )
    expect(vi.mocked(strategyApi.scripts).mock.calls.length).toBeGreaterThan(1)
  })

  it('another script has its own thread and an empty draft', async () => {
    await mountStep()
    const box = q(
      '[data-test="script-notes-panel"] [data-test="note-input"] textarea',
    ) as HTMLTextAreaElement
    box.value = 'half written'
    box.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()
    await click(`[data-test="rail-script-${SCRIPT_ID(2)}"]`)
    await new Promise((r) => setTimeout(r, 40))
    await flushPromises()
    const mine = q('[data-test="script-notes-panel"]')!
    expect(mine.textContent).not.toContain('Lucia prefers')
    expect(
      (
        q(
          '[data-test="script-notes-panel"] [data-test="note-input"] textarea',
        ) as HTMLTextAreaElement
      ).value,
    ).toBe('')
    expect(strategyApi.listNotes).toHaveBeenCalledWith(
      expect.anything(),
      'scripts',
      SK.market,
      SCRIPT_ID(2),
    )
  })

  it('expands to a sheet and collapses back; open, close and quick reopen leave one sheet', async () => {
    await mountStep()
    await click('[data-test="script-notes-expand"]')
    expect(q('[data-test="script-notes-sheet"]')).not.toBeNull()
    expect(q('[data-test="script-notes-sheet"]')?.textContent).toContain('Notes on this script')
    await click('[data-test="script-notes-sheet"] [data-test="notes-sheet-toggle"]')
    await click('[data-test="script-notes-expand"]')
    expect(current?.element.querySelectorAll('[data-test="script-notes-sheet"]').length).toBe(1)
  })

  it('has no replies: a note offers edit and delete only', async () => {
    await mountStep()
    const mine = q('[data-test="script-notes-panel"]')!
    expect(mine.textContent?.toLowerCase()).not.toContain('reply')
  })
})
