/**
 * PL-6.1 Part 2 — the creator's words on a for-a-wave campaign (list and detail).
 *
 * A wave row carries `wave_wording` + `wave_status` (all five flags on, server side). Pins: the candidate sentence on an
 * invitation; the accept toast; the chips Invited, Candidate, Not selected, Declined; "Contracted" never; "Not selected"
 * with the agency's note, and no actions on it; no "Submit your draft" and no contract alerts on a wave row; and a
 * normal row exactly as it was (no wave test id, no extra node: the comment count is the one the old page had).
 */

import type {
  CreatorAssignmentDetailResource,
  CreatorAssignmentResource,
} from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { mountAuthPage } from '../../../../tests/unit/helpers/mountAuthPage'

vi.mock('../assignments.api', () => ({
  creatorAssignmentsApi: {
    list: vi.fn(),
    show: vi.fn(),
    accept: vi.fn(),
    decline: vi.fn(),
    submitDraft: vi.fn(),
  },
}))

import { creatorAssignmentsApi } from '../assignments.api'
import CreatorAssignmentDetailPage from './CreatorAssignmentDetailPage.vue'
import CreatorAssignmentsPage from './CreatorAssignmentsPage.vue'

type Wave = NonNullable<CreatorAssignmentResource['attributes']['wave_status']>

const SENTENCE = "You're invited as a candidate for Summer Launch, subject to the brand's approval."
const TOAST =
  'Thank you. You are on the list as a candidate. We will tell you when the brand has decided.'
const NOTE = 'You were great, the brand went with someone from Lisbon.'

function attrs(
  status: CreatorAssignmentResource['attributes']['status'],
  wave: Wave | null,
  note: string | null = null,
): CreatorAssignmentResource['attributes'] {
  return {
    status,
    agreed_fee_minor_units: 500000,
    agreed_fee_currency: 'EUR',
    countered_fee_minor_units: null,
    countered_fee_currency: null,
    deliverables: null,
    posting_due_at: null,
    invited_at: null,
    campaign: {
      id: '01CAMP',
      name: 'Summer Launch',
      posting_window_starts_at: null,
      posting_window_ends_at: null,
      brand_name: 'Acme',
    },
    ...(wave === null
      ? {}
      : {
          wave_wording: true as const,
          wave_status: wave,
          ...(wave === 'not_selected' ? { not_selected_note: note } : {}),
        }),
  }
}

function row(
  id: string,
  status: CreatorAssignmentResource['attributes']['status'],
  wave: Wave | null,
  note: string | null = null,
): CreatorAssignmentResource {
  return { id, type: 'campaign_assignment', attributes: attrs(status, wave, note) }
}

function detail(
  status: CreatorAssignmentResource['attributes']['status'],
  wave: Wave | null,
  note: string | null = null,
): CreatorAssignmentDetailResource {
  return {
    id: '01ASSIGNMENT',
    type: 'campaign_assignment',
    attributes: {
      ...attrs(status, wave, note),
      attachments: [],
      submitted_draft_at: null,
      approved_at: null,
      posted_at: null,
      campaign: {
        id: '01CAMP',
        name: 'Summer Launch',
        description: null,
        posting_window_starts_at: null,
        posting_window_ends_at: null,
        brand_name: 'Acme',
      },
    },
    relationships: { drafts: [], posted_content: [], contract: null },
  } as never
}

let teardown: (() => void) | null = null
afterEach(() => {
  teardown?.()
  teardown = null
})
beforeEach(() => {
  vi.clearAllMocks()
})

async function mountList(rows: CreatorAssignmentResource[]) {
  vi.mocked(creatorAssignmentsApi.list).mockResolvedValue({ data: rows })
  const h = await mountAuthPage(CreatorAssignmentsPage)
  teardown = h.unmount
  await flushPromises()
  return h.wrapper
}

async function mountDetail(
  d: CreatorAssignmentDetailResource,
  meta: { per_campaign_contract_enabled: boolean; requires_per_campaign_contract: boolean } = {
    per_campaign_contract_enabled: false,
    requires_per_campaign_contract: false,
  },
) {
  vi.mocked(creatorAssignmentsApi.show).mockResolvedValue({ data: d, meta } as never)
  const h = await mountAuthPage(CreatorAssignmentDetailPage, {
    initialRoute: '/creator/assignments/01ASSIGNMENT',
  })
  teardown = h.unmount
  await flushPromises()
  return h.wrapper
}

const chip = (w: Awaited<ReturnType<typeof mountList>>, id: string) =>
  w.get(`[data-testid="creator-assignment-status-${id}"]`).text()

describe('creator list — a wave campaign', () => {
  it('chips: Invited, Candidate, Not selected, Declined; never Contracted or Accepted', async () => {
    const w = await mountList([
      row('I', 'invited', 'invited'),
      row('C', 'accepted', 'candidate'),
      row('N', 'cancelled', 'not_selected', NOTE),
      row('D', 'declined', 'declined'),
    ])
    expect([chip(w, 'I'), chip(w, 'C'), chip(w, 'N'), chip(w, 'D')]).toEqual([
      'Invited',
      'Candidate',
      'Not selected',
      'Declined',
    ])
    expect(w.text()).not.toContain('Contracted')
    expect(w.text()).not.toContain('Accepted')
  })

  it('an invitation says the candidate sentence; the other states do not', async () => {
    const w = await mountList([row('I', 'invited', 'invited'), row('C', 'accepted', 'candidate')])
    expect(w.get('[data-testid="creator-assignment-wave-invite-I"]').text()).toBe(SENTENCE)
    expect(w.find('[data-testid="creator-assignment-wave-invite-C"]').exists()).toBe(false)
  })

  it('accepting shows the candidate toast, not the ordinary one', async () => {
    const w = await mountList([row('I', 'invited', 'invited')])
    vi.mocked(creatorAssignmentsApi.accept).mockResolvedValue({
      data: { id: 'I', type: 'campaign_assignment', attributes: { status: 'accepted' } },
      meta: { code: 'assignment.accepted' },
    })
    await w.get('[data-testid="creator-assignment-accept-I"]').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain(TOAST)
  })

  it('not selected: the plain sentence, the agency note when there is one, and no actions', async () => {
    const w = await mountList([
      row('N', 'cancelled', 'not_selected', NOTE),
      row('M', 'cancelled', 'not_selected', null),
    ])
    const n = w.get('[data-testid="creator-assignment-not-selected-N"]')
    expect(n.text()).toContain('You were not selected for this campaign')
    expect(w.get('[data-testid="creator-assignment-not-selected-note-N"]').text()).toContain(NOTE)
    expect(w.get('[data-testid="creator-assignment-not-selected-M"]').text()).not.toContain('note')
    expect(w.find('[data-testid="creator-assignment-not-selected-note-M"]').exists()).toBe(false)
    for (const id of ['N', 'M']) {
      expect(w.find(`[data-testid="creator-assignment-accept-${id}"]`).exists()).toBe(false)
      expect(w.find(`[data-testid="creator-assignment-decline-${id}"]`).exists()).toBe(false)
    }
  })

  it('the note is shown as plain text, never as markup', async () => {
    const w = await mountList([row('N', 'cancelled', 'not_selected', '<b>bold</b> & <i>x</i>')])
    const q = w.get('[data-testid="creator-assignment-not-selected-note-N"] blockquote')
    expect(q.text()).toBe('<b>bold</b> & <i>x</i>')
    expect(q.find('b').exists()).toBe(false)
  })

  it('a normal campaign is exactly as before: its words, no wave test id, the old node count', async () => {
    const w = await mountList([
      row('A', 'invited', null),
      row('B', 'accepted', null),
      row('C', 'declined', null),
    ])
    expect([chip(w, 'A'), chip(w, 'B'), chip(w, 'C')]).toEqual(['Invited', 'Accepted', 'Declined'])
    const html = w.html()
    expect(html).not.toContain('wave-invite')
    expect(html).not.toContain('not-selected')
    expect(html).not.toContain('candidate')
    // the old page's markup for these three rows has 58 comment nodes; a wave list/v-if would add some
    expect((html.match(/<!--/g) ?? []).length).toBe(58)
  })
})

describe('creator detail — a wave campaign', () => {
  it('invited: the sentence, accept and decline; the chip says Invited', async () => {
    const w = await mountDetail(detail('invited', 'invited'))
    expect(w.get('[data-testid="assignment-detail-wave-invite"]').text()).toContain(SENTENCE)
    expect(w.get('[data-testid="assignment-detail-status"]').text()).toBe('Invited')
    expect(w.find('[data-testid="assignment-detail-accept"]').exists()).toBe(true)
  })

  it('accepting shows the candidate toast', async () => {
    const w = await mountDetail(detail('invited', 'invited'))
    vi.mocked(creatorAssignmentsApi.accept).mockResolvedValue({
      data: { id: '01ASSIGNMENT', type: 'campaign_assignment', attributes: { status: 'accepted' } },
      meta: { code: 'assignment.accepted' },
    })
    await w.get('[data-testid="assignment-detail-accept"]').trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain(TOAST)
  })

  it('candidate: Candidate chip, the list line, no contract wording, no draft form', async () => {
    for (const status of ['accepted', 'contracted', 'producing'] as const) {
      const w = await mountDetail(detail(status, 'candidate'))
      expect(w.get('[data-testid="assignment-detail-status"]').text()).toBe('Candidate')
      expect(w.get('[data-testid="assignment-detail-wave-candidate"]').text()).toBe(TOAST)
      expect(w.find('[data-testid="assignment-draft-form"]').exists()).toBe(false)
      expect(w.find('[data-testid="assignment-awaiting-contract"]').exists()).toBe(false)
      expect(w.find('[data-testid="assignment-contract-signing-disabled"]').exists()).toBe(false)
      expect(w.text()).not.toContain('Contracted')
      teardown?.()
    }
  })

  it('candidate: no contract alert even when the campaign asks for a contract (either way the flag is set)', async () => {
    for (const enabled of [true, false]) {
      const w = await mountDetail(detail('accepted', 'candidate'), {
        per_campaign_contract_enabled: enabled,
        requires_per_campaign_contract: true,
      })
      expect(w.find('[data-testid="assignment-awaiting-contract"]').exists()).toBe(false)
      expect(w.find('[data-testid="assignment-contract-signing-disabled"]').exists()).toBe(false)
      teardown?.()
    }
  })

  it('a normal accepted row still shows its contract alert (the pin that the gate is wave-only)', async () => {
    const w = await mountDetail(detail('accepted', null), {
      per_campaign_contract_enabled: true,
      requires_per_campaign_contract: true,
    })
    expect(w.find('[data-testid="assignment-awaiting-contract"]').exists()).toBe(true)
  })

  it('not selected: the plain sentence and the agency note', async () => {
    const w = await mountDetail(detail('cancelled', 'not_selected', NOTE))
    expect(w.get('[data-testid="assignment-detail-status"]').text()).toBe('Not selected')
    expect(w.get('[data-testid="assignment-detail-not-selected"]').text()).toContain(
      'You were not selected for this campaign',
    )
    expect(w.get('[data-testid="assignment-detail-not-selected-note"]').text()).toContain(NOTE)
    expect(w.find('[data-testid="assignment-detail-accept"]').exists()).toBe(false)
  })

  it('a normal campaign keeps its draft form and its words', async () => {
    const w = await mountDetail(detail('producing', null))
    expect(w.find('[data-testid="assignment-draft-form"]').exists()).toBe(true)
    const wc = await mountDetail(detail('accepted', null))
    expect(wc.get('[data-testid="assignment-detail-status"]').text()).toBe('Accepted')
    expect(wc.html()).not.toContain('wave-')
    expect(wc.html()).not.toContain('not-selected')
  })
})
