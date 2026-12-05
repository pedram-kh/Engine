/**
 * PL-6.2 walk fixes F3 / F4 on the board: the card says "Confirmed" once the brief is sent and "Declined" for a creator who declined
 * after it (never "Cancelled"); the drawer's Detail tab for a wave creator draws the wave block and none of the draft / post /
 * contract lines. Every claim has a break-revert in the walk-fix notes.
 */
import type { BoardCardResource } from '@catalyst/api-client'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { createVuetify } from 'vuetify'
import * as vuetifyComponents from 'vuetify/components'
import * as vuetifyDirectives from 'vuetify/directives'

import enApp from '@/core/i18n/locales/en/app.json'
import enCreator from '@/core/i18n/locales/en/creator.json'

import BoardCard from './BoardCard.vue'
import WaveHandoffDetail from './WaveHandoffDetail.vue'

function plugins() {
  const pinia = createPinia()
  setActivePinia(pinia)
  return [
    pinia,
    createI18n({
      legacy: false,
      locale: 'en',
      messages: { en: { ...enApp, ...enCreator } } as never,
    }),
    createVuetify({ components: vuetifyComponents, directives: vuetifyDirectives }),
  ]
}

function card(
  status: string,
  attrs: Record<string, unknown> = {},
  top: Record<string, unknown> = {},
): BoardCardResource {
  return {
    id: 'k1',
    type: 'board_cards',
    attributes: {
      position: 0,
      created_at: '2026-06-01T00:00:00+00:00',
      updated_at: '2026-06-01T00:00:00+00:00',
      ...attrs,
    },
    relationships: {
      column: { data: { id: 'c1', type: 'board_columns' } },
      assignment: {
        data: {
          id: 'a1',
          type: 'campaign_assignments',
          status,
          deliverables: null,
          posting_due_at: null,
          creator: { id: 'cr1', display_name: 'Jane Q' },
        },
      },
    },
    ...top,
  } as unknown as BoardCardResource
}

const status = (w: ReturnType<typeof mount>) => w.get('[data-test="board-card-status-k1"]').text()

describe('BoardCard (F4)', () => {
  it('says "Confirmed" once the brief is sent, whatever the assignment status was', () => {
    const w = mount(BoardCard, {
      props: { card: card('contracted', { brief_sent: true }), slim: true },
      global: { plugins: plugins() },
    })
    expect(status(w)).toBe('Confirmed')
  })

  it('says "Declined", never "Cancelled", for a creator who declined after the brief', () => {
    const w = mount(BoardCard, {
      props: { card: card('cancelled', {}, { invite_state: 'declined' }), slim: true },
      global: { plugins: plugins() },
    })
    expect(status(w)).toBe('Declined')
    expect(w.text()).not.toContain('Cancelled')
  })

  it('a card with no `brief_sent` keeps the status it had', () => {
    const w = mount(BoardCard, {
      props: { card: card('contracted'), slim: false },
      global: { plugins: plugins() },
    })
    expect(status(w)).toBe('Contracted')
  })
})

const node = (over: Record<string, unknown>) => ({
  ready: true,
  reasons: [],
  state: 'not_sent',
  ...over,
})

function detail(waveStatus: string, handoff: Record<string, unknown>) {
  return mount(WaveHandoffDetail, {
    props: { waveStatus, handoff: node(handoff) } as never,
    global: { plugins: plugins() },
  })
}

describe('WaveHandoffDetail (F3)', () => {
  it('not ready: the wave chip, the brief chip and every reason', () => {
    const w = detail('confirmed', { ready: false, reasons: ['no_scripts', 'scripts_not_approved'] })
    expect(w.get('[data-test="board-card-drawer-wave-status"]').text()).toBe('Accepted')
    expect(w.get('[data-test="board-card-drawer-wave-brief"]').text()).toBe('Not ready')
    expect(w.findAll('[data-test="board-card-drawer-wave-reasons"] li')).toHaveLength(2)
  })

  it('ready to send, no reasons', () => {
    const w = detail('confirmed', { ready: true })
    expect(w.get('[data-test="board-card-drawer-wave-brief"]').text()).toBe('Ready to send')
    expect(w.find('[data-test="board-card-drawer-wave-reasons"]').exists()).toBe(false)
  })

  it.each([
    ['sent', 'Brief sent'],
    ['viewed', 'Viewed'],
    ['acknowledged', 'Acknowledged'],
    ['overdue', 'Overdue'],
  ])('%s: the wave chip reads Confirmed, the brief chip %s, and the three dates', (state, word) => {
    const w = detail('confirmed', {
      state,
      dates: { acknowledge_by: '2026-12-08', film_by: '2026-12-30', upload_by: '2027-01-01' },
    })
    expect(w.get('[data-test="board-card-drawer-wave-status"]').text()).toBe('Confirmed')
    expect(w.get('[data-test="board-card-drawer-wave-brief"]').text()).toBe(word)
    const dates = w.get('[data-test="board-card-drawer-wave-dates"]').text()
    expect(dates).toContain('Acknowledge by')
    expect(dates).toContain('Film by')
    expect(dates).toContain('Upload by')
  })

  it('declined: the reason is shown when the server sent it, a plain line when it did not', () => {
    const withWhy = detail('declined', { state: 'declined', decline_reason: 'Not my style.' })
    expect(withWhy.get('[data-test="board-card-drawer-wave-declined"]').text()).toBe(
      'Reason: Not my style.',
    )
    expect(withWhy.get('[data-test="board-card-drawer-wave-status"]').text()).toBe('Declined')
    const plain = detail('declined', { state: 'declined' })
    expect(plain.get('[data-test="board-card-drawer-wave-declined"]').text()).toBe(
      'The creator declined the brief.',
    )
  })

  it('draws none of the draft, post or contract words', () => {
    const w = detail('confirmed', { state: 'sent' })
    for (const word of [
      'Draft submitted',
      'Approved',
      'Posted',
      'Live verified',
      'Posting due',
      'Contracted',
    ]) {
      expect(w.text()).not.toContain(word)
    }
  })

  it('another campaign: an information line, no name', () => {
    const w = detail('confirmed', { other_work: [{ from: '2026-12-10', to: '2026-12-20' }] })
    const box = w.get('[data-test="board-card-drawer-wave-other-work"]')
    expect(box.text()).toContain('another campaign')
    // A1: blue information with a calendar icon.
    expect(box.classes()).toContain('text-info')
    expect(box.find('.mdi-calendar-blank').exists()).toBe(true)
  })
})

describe('WaveHandoffDetail (A6): the review action', () => {
  it('"Review footage" is offered once the footage is submitted, and asks the drawer to open the review', async () => {
    const w = detail('confirmed', {
      state: 'viewed',
      footage: { state: 'submitted', slots: 5, filled: 5, approved: 0, refilm: 0 },
    })
    const btn = w.get('[data-test="board-card-drawer-wave-review"]')
    expect(btn.text()).toBe('Review footage')
    await btn.trigger('click')
    expect(w.emitted('review')).toHaveLength(1)
  })

  it.each(['not_started', 'in_progress'])('is not offered while the footage is %s', (state) => {
    const w = detail('confirmed', {
      state: 'viewed',
      footage: { state, slots: 5, filled: 1, approved: 0, refilm: 0 },
    })
    expect(w.find('[data-test="board-card-drawer-wave-review"]').exists()).toBe(false)
  })
})
