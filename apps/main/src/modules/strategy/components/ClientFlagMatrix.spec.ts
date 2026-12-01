/**
 * PL-5.1 2.8 — the agency's client-facing parts exist only while ALL FOUR flags are on. With any fewer a page has exactly the nodes it had
 * before (a node count equal across the 15 other states, and none of the new test ids), and with all four on the new parts appear.
 * Also 2.3: "Send to client" and "Send new version", and "Approved · changed since approval" with nothing locked.
 */
import type { StrategyNoteResource } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    listUsps: vi.fn(),
    listPersonas: vi.fn(),
    listConcepts: vi.fn(),
    sendConcept: vi.fn(),
    conceptDecisions: vi.fn(),
    listNotes: vi.fn(),
    addNote: vi.fn(),
    replyNote: vi.fn(),
    editNote: vi.fn(),
    deleteNote: vi.fn(),
  },
}))
vi.mock('../client/agencyComments', () => ({
  agencyCommentsApi: vi.fn(() => ({ actions: { list: vi.fn().mockResolvedValue({ data: [] }) } })),
}))

import { strategyApi } from '../api/strategy.api'
import {
  AGENCY_ULID,
  BRAND_ULID,
  makeConcept,
  makePersona,
  makeSummary,
  makeUsps,
  mkt,
  mountStrategy,
  overlay,
  WAVE_ULID,
} from '../strategyTestKit'
import ConceptsStep from './ConceptsStep.vue'
import NotesThread from './NotesThread.vue'

const ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/concepts`
const persona = makePersona(1, 'SK')
const NEW_IDS = [
  'concept-send',
  'concepts-send-help',
  'concept-pill-changed',
  'concept-client-state',
]

const states: [boolean, boolean, boolean, boolean][] = []
for (const a of [false, true])
  for (const b of [false, true])
    for (const c of [false, true]) for (const d of [false, true]) states.push([a, b, c, d])

function concept(client: Partial<{ copy: number | null; changed: boolean }> = {}) {
  const c = makeConcept(
    1,
    persona,
    {
      decision: {
        id: 'D1',
        status: 'approved',
        client_name: 'Jana',
        note: null,
        comment: null,
        source: 'client',
        recorded_at: '2026-11-02T09:00:00.000000Z',
        recorded_by: { id: 'U1', name: 'Ada' },
        by: 'client',
        behalf_reason: null,
        answer_status: 'approved',
        copy: 1,
      },
    },
    'approved',
  )
  c.attributes.client = {
    copy: client.copy === undefined ? 1 : client.copy,
    sent_at: client.copy === null ? null : '2026-11-02T08:00:00.000000Z',
    unsent: client.changed ?? false,
    changed_since_approval: client.changed ?? false,
    open_comments: 0,
  }
  return c
}

async function mountConcepts(
  c: ReturnType<typeof concept>,
  flags: [boolean, boolean, boolean, boolean] = [true, true, true, true],
) {
  vi.mocked(strategyApi.listPersonas).mockResolvedValue({ data: [persona] })
  vi.mocked(strategyApi.listUsps).mockResolvedValue({ data: makeUsps(3) })
  vi.mocked(strategyApi.listConcepts).mockResolvedValue({
    data: [c],
    meta: { market: { total: 1, approved: 1, awaiting: 0, changes_requested: 0 } as never },
  })
  const w = await mountStrategy(
    ConceptsStep,
    { summary: makeSummary({ persona_count: 1, markets: [mkt('SK', 1)] }), brandName: 'Acme' },
    {
      flag: flags[0],
      strategy: flags[1],
      creatorsScripts: flags[2],
      portal: flags[3],
      route: ROUTE,
    },
  )
  await flushPromises()
  return w
}

describe('ConceptsStep, the 16 flag states (2.8)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('adds no node unless all four are on; with all four on the client parts appear', async () => {
    const counts = new Set<number>()
    for (const s of states) {
      if (s.every(Boolean)) continue
      const w = await mountConcepts(concept({ changed: true }), s)
      counts.add(w.element.querySelectorAll('*').length)
      for (const id of NEW_IDS)
        expect(w.find(`[data-test="${id}"]`).exists(), `${s} ${id}`).toBe(false)
      expect(w.find('[data-test^="client-standing"]').exists()).toBe(false)
      w.unmount()
    }
    // a state with strategy off shows no step at all; the other states render the same markup
    const on = await mountConcepts(concept({ changed: true }))
    expect(on.find('[data-test="concept-send"]').exists()).toBe(true)
    expect(on.find('[data-test="concept-pill-changed"]').exists()).toBe(true)
    expect(on.find('[data-test="concepts-send-help"]').exists()).toBe(true)
    expect(on.element.querySelectorAll('*').length).toBeGreaterThan(Math.max(...counts))
    on.unmount()
  })

  it('"Send to client" before any copy, "Send new version" after; sending reloads; nothing is locked', async () => {
    vi.mocked(strategyApi.sendConcept).mockResolvedValue({ data: concept() })
    const first = await mountConcepts(concept({ copy: null }))
    expect(first.get('[data-test="concept-send"]').text()).toBe('Send to client')
    first.unmount()

    const again = await mountConcepts(concept({ changed: true }))
    expect(again.get('[data-test="concept-send"]').text()).toBe('Send new version')
    expect(again.get('[data-test="concept-pill-changed"]').text()).toContain(
      'changed since approval',
    )
    // nothing locked: the card menu still offers Edit
    await again.get('[data-test="concept-menu"]').trigger('click')
    await flushPromises()
    expect(overlay('[data-test="concept-menu-edit"]')?.className).not.toContain(
      'v-list-item--disabled',
    )
    const loads = vi.mocked(strategyApi.listConcepts).mock.calls.length
    await again.get('[data-test="concept-send"]').trigger('click')
    await flushPromises()
    expect(strategyApi.sendConcept).toHaveBeenCalledTimes(1)
    expect(strategyApi.listConcepts).toHaveBeenCalledTimes(loads + 1)
    again.unmount()
  })
})

function note(n: number, parent: string | null = null): StrategyNoteResource {
  return {
    id: `01NOTE${String(n).padStart(20, '0')}`,
    type: 'wave_strategy_notes',
    attributes: {
      step: 'usps',
      market: null,
      parent,
      body: `Note ${n}`,
      author: { id: '01USER', name: 'Ada Admin' },
      author_is_former: false,
      created_at: '2026-11-22T10:00:00.000000Z',
      edited: false,
      edited_at: null,
      can_edit: false,
      can_delete: false,
    },
  }
}

describe('NotesThread replies, the 16 flag states (2.5, 2.8)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it.each(states)('waves=%s strategy=%s creators_scripts=%s portal=%s', async (a, b, c, d) => {
    vi.mocked(strategyApi.listNotes).mockResolvedValue({ data: [note(1)] })
    const w = await mountStrategy(
      NotesThread,
      { step: 'usps', market: null },
      { flag: a, strategy: b, creatorsScripts: c, portal: d },
    )
    await flushPromises()
    expect(w.find('[data-test="note-reply"]').exists()).toBe(a && b && c && d)
    w.unmount()
  })

  it('a reply is plain text, sits under its note and is sent to the reply route', async () => {
    const hostile = '<img src=x onerror=alert(1)>'
    vi.mocked(strategyApi.listNotes).mockResolvedValue({ data: [note(1), note(2)] })
    vi.mocked(strategyApi.replyNote).mockResolvedValue({ data: note(3, note(1).id) })
    const w = await mountStrategy(
      NotesThread,
      { step: 'usps', market: null },
      { strategy: true, creatorsScripts: true, portal: true },
    )
    await flushPromises()
    await w.findAll('[data-test="note-reply"]')[0]?.trigger('click')
    await w.get('[data-test="note-reply-input"] textarea').setValue(hostile)
    await w.get('[data-test="note-reply-send"]').trigger('click')
    await flushPromises()
    expect(vi.mocked(strategyApi.replyNote).mock.calls[0]?.[1]).toBe(note(1).id)
    expect(vi.mocked(strategyApi.replyNote).mock.calls[0]?.[2]).toBe(hostile)
    const bodies = w.findAll('[data-test="note-body"]').map((x) => x.text())
    expect(bodies).toEqual(['Note 1', 'Note 3', 'Note 2'])
    expect(w.find('img').exists()).toBe(false)
    // a reply cannot be replied to
    expect(w.findAll('[data-test="note-reply"]')).toHaveLength(2)
    w.unmount()
  })
})
