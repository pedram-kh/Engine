/**
 * BoardCard (Sprint 12 Chunk 2, D-10; board-card facelift). Pins the null-safe
 * card face: lead avatar + name + days-remaining, status/history chips, the
 * agreed fee, and the aurora accent bar. A null assignment renders the
 * "removed" tile instead of crashing.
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

import { useAuthStore } from '@/modules/auth/stores/useAuthStore'

import BoardCard from './BoardCard.vue'

function card(
  assignment: BoardCardResource['relationships']['assignment']['data'],
): BoardCardResource {
  return {
    id: 'k1',
    type: 'board_cards',
    attributes: {
      position: 0,
      created_at: '2026-06-01T00:00:00+00:00',
      updated_at: '2026-06-01T00:00:00+00:00',
    },
    relationships: {
      column: { data: { id: 'c1', type: 'board_columns' } },
      assignment: { data: assignment },
    },
  }
}

function assignmentData(
  overrides: Partial<NonNullable<BoardCardResource['relationships']['assignment']['data']>> = {},
): NonNullable<BoardCardResource['relationships']['assignment']['data']> {
  return {
    id: 'a1',
    type: 'campaign_assignments',
    status: 'invited',
    deliverables: null,
    posting_due_at: null,
    creator: { id: 'cr1', display_name: 'Jane Q' },
    ...overrides,
  }
}

function mountCard(c: BoardCardResource, slim = false) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en: enApp } as never })
  const vuetify = createVuetify({ components: vuetifyComponents, directives: vuetifyDirectives })
  return mount(BoardCard, {
    props: { card: c, slim },
    global: { plugins: [i18n, vuetify] },
  })
}

function isoInDays(days: number): string {
  const d = new Date()
  d.setDate(d.getDate() + days)
  return d.toISOString()
}

describe('BoardCard', () => {
  it('staging walk C6: the brief has its own chip (sent, acknowledged), and without a brief there is no node for it', () => {
    for (const [state, text] of [
      ['sent', 'Brief sent'],
      ['acknowledged', 'Brief acknowledged'],
    ] as const) {
      const c = card(assignmentData())
      c.attributes.brief_sent = true
      c.attributes.brief = {
        state,
        acknowledge_by: '2027-01-08',
        film_by: '2027-01-12',
        upload_by: '2027-01-15',
      }
      expect(mountCard(c).get('[data-test="board-card-brief-k1"]').text()).toBe(text)
    }
    const none = mountCard(card(assignmentData()))
    expect(none.find('[data-test="board-card-brief-k1"]').exists()).toBe(false)
    expect((none.html().match(/<!--/g) ?? []).length).toBe(19)
  })

  it.each([
    [{ state: 'in_review', approved: 0, total: 3 }, 'Ads: in review'],
    [{ state: 'changes_requested', approved: 1, total: 3 }, 'Ads: changes requested'],
    [{ state: 'partly', approved: 2, total: 3 }, 'Ads: 2 of 3 approved by agency'],
    [{ state: 'approved', approved: 3, total: 3 }, 'Ads: approved by agency'],
  ] as const)('PL-7.3 walk C5: the ads line %o reads "%s"', (ads, label) => {
    const c = card(assignmentData())
    c.attributes.ads = { ...ads }
    const wrapper = mountCard(c)
    expect(wrapper.find('[data-test="board-card-ads-k1"]').text()).toBe(label)
  })

  it('PL-7.3 walk C5: no ads line (flag off, normal board, no job in review): no chip node (control of the above)', () => {
    const wrapper = mountCard(card(assignmentData()))
    expect(wrapper.find('[data-test="board-card-ads-k1"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Ads:')
  })

  it('renders the creator name + status badge + aurora accent', () => {
    const wrapper = mountCard(card(assignmentData()))
    expect(wrapper.find('[data-test="board-card-name-k1"]').text()).toBe('Jane Q')
    expect(wrapper.find('[data-test="board-card-status-k1"]').text()).toBe('Invited')
    expect(wrapper.find('.board-card__accent').exists()).toBe(true)
  })

  it('leads with the initial when no avatar, and the photo when present', () => {
    const noAvatar = mountCard(card(assignmentData()))
    expect(noAvatar.find('[data-test="board-card-avatar-k1"]').exists()).toBe(false)
    expect(noAvatar.text()).toContain('J')

    const withAvatar = mountCard(
      card(
        assignmentData({
          creator: { id: 'cr1', display_name: 'Jane Q', avatar_url: 'https://cdn/x.jpg' },
        }),
      ),
    )
    expect(withAvatar.find('[data-test="board-card-avatar-k1"]').exists()).toBe(true)
    // The url is the VImg's `src` prop (the fall-through data-test sits on the
    // VImg root, so the inner <img> src isn't a root attribute).
    const vimg = withAvatar.findComponent({ name: 'VImg' })
    expect(vimg.props('src')).toBe('https://cdn/x.jpg')
  })

  it('anchors the agreed fee with its unit when present, and hides it otherwise', () => {
    const withFee = mountCard(
      card(
        assignmentData({
          agreed_fee_minor_units: 20000,
          agreed_fee_currency: 'EUR',
          fee_per: 'script',
        }),
      ),
    )
    const fee = withFee.find('[data-test="board-card-fee-k1"]')
    expect(fee.exists()).toBe(true)
    expect(fee.text()).toContain('200')
    expect(fee.text()).toContain('script')

    const noFee = mountCard(card(assignmentData()))
    expect(noFee.find('[data-test="board-card-fee-k1"]').exists()).toBe(false)
  })

  it('shows days-remaining for a future due date', () => {
    const wrapper = mountCard(card(assignmentData({ posting_due_at: isoInDays(3) })))
    expect(wrapper.find('[data-test="board-card-due-k1"]').text()).toBe('3d left')
  })

  it('shows "Overdue" in the error tone for a past due date', () => {
    const wrapper = mountCard(card(assignmentData({ posting_due_at: isoInDays(-2) })))
    const due = wrapper.find('[data-test="board-card-due-k1"]')
    expect(due.text()).toBe('Overdue')
    expect(due.classes()).toContain('text-error')
  })

  it('falls back to "Unnamed creator" when the display name is null', () => {
    const wrapper = mountCard(card(assignmentData({ creator: { id: 'cr1', display_name: null } })))
    expect(wrapper.find('[data-test="board-card-name-k1"]').text()).toBe('Unnamed creator')
  })

  it('says "Deleted creator" with no photo for an erased creator, whatever the payload carries', () => {
    const wrapper = mountCard(
      card(
        assignmentData({
          creator: {
            id: 'cr1',
            display_name: 'Leaked Name',
            avatar_url: 'https://cdn/x.jpg',
            is_erased: true,
          },
        }),
      ),
    )
    expect(wrapper.find('[data-test="board-card-name-k1"]').text()).toBe('Deleted creator')
    expect(wrapper.find('[data-test="board-card-avatar-k1"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Leaked Name')
  })

  it('renders a null-safe "removed" tile when the assignment is null', () => {
    const wrapper = mountCard(card(null))
    expect(wrapper.find('[data-test="board-card-removed-k1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="board-card-name-k1"]').exists()).toBe(false)
  })

  it('shows a Declined history tag on a re-offered row, alongside the live status', () => {
    const wrapper = mountCard(
      card(assignmentData({ status: 'invited', previously_declined: true })),
    )
    expect(wrapper.find('[data-test="board-card-declined-history-k1"]').text()).toBe('Declined')
    expect(wrapper.find('[data-test="board-card-status-k1"]').text()).toBe('Invited')
  })

  it('hides the history tag on a plain invited row, and while still declined', () => {
    const plain = mountCard(card(assignmentData({ status: 'invited' })))
    expect(plain.find('[data-test="board-card-declined-history-k1"]').exists()).toBe(false)

    // A still-declined row shows only the status chip (no redundant tag).
    const declined = mountCard(
      card(assignmentData({ status: 'declined', previously_declined: true })),
    )
    expect(declined.find('[data-test="board-card-declined-history-k1"]').exists()).toBe(false)
  })

  it('PL-3.1: the "In wave" marker shows only when the server says in_wave, and never otherwise', () => {
    const on = card(assignmentData())
    on.attributes.in_wave = true
    expect(mountCard(on).find('[data-test="board-card-in-wave-k1"]').exists()).toBe(true)

    const off = card(assignmentData())
    off.attributes.in_wave = false
    expect(mountCard(off).find('[data-test="board-card-in-wave-k1"]').exists()).toBe(false)

    // Flag off: the field is absent, and no marker and no comment node are left behind.
    const absent = mountCard(card(assignmentData()))
    expect(absent.find('[data-test="board-card-in-wave-k1"]').exists()).toBe(false)
    // The PL-2 card (4b0f0bad) renders exactly 19 comment nodes here; the marker adds none when off.
    expect((absent.html().match(/<!--/g) ?? []).length).toBe(19)
  })

  it('PL-3.3: "n of m approved" shows only when the server sends scripts_progress; absent it adds no node and no comment', () => {
    const some = card(assignmentData())
    some.attributes.scripts_progress = { approved: 2, total: 3 }
    expect(mountCard(some).get('[data-test="board-card-scripts-k1"]').text()).toBe(
      'Scripts: 2 of 3 approved',
    )

    const none = card(assignmentData())
    none.attributes.scripts_progress = { approved: 0, total: 0 }
    expect(mountCard(none).get('[data-test="board-card-scripts-k1"]').text()).toBe(
      'Scripts: none yet',
    )

    const absent = mountCard(card(assignmentData()))
    expect(absent.find('[data-test="board-card-scripts-k1"]').exists()).toBe(false)
    expect((absent.html().match(/<!--/g) ?? []).length).toBe(19)
  })

  it("PL-5.1 C8: a small separate label shows the client's answer on the creator, only when the server sends it", () => {
    for (const [answer, text] of [
      ['approved', 'Creator: approved by client'],
      ['not_this_one', 'Creator: not chosen by client'],
      ['awaiting', 'Creator: waiting for client'],
    ] as const) {
      const c = card(assignmentData())
      c.attributes.client_answer = answer
      expect(mountCard(c).get('[data-test="board-card-client-k1"]').text()).toBe(text)
    }
    const absent = mountCard(card(assignmentData()))
    expect(absent.find('[data-test="board-card-client-k1"]').exists()).toBe(false)
    expect((absent.html().match(/<!--/g) ?? []).length).toBe(19)
  })

  it('PL-6.1: a creator told "not selected" shows that label, red, whatever way they came in', () => {
    const c = card(assignmentData({ status: 'cancelled' }))
    c.invite_state = 'not_selected'
    const w = mountCard(c)
    expect(w.text()).toContain('Not selected')
    expect(w.text()).not.toContain('Cancelled')
  })

  describe('PL-6.1 (ruling A): a wave board says "Accepted", not "Contracted"', () => {
    function withHandoff(on: boolean): void {
      setActivePinia(createPinia())
      const auth = useAuthStore()
      auth.user = { attributes: { features: { handoff: on } } } as never
    }

    it('a wave board (slim) with the handoff on: Accepted', () => {
      withHandoff(true)
      expect(mountCard(card(assignmentData({ status: 'contracted' })), true).text()).toContain(
        'Accepted',
      )
      expect(mountCard(card(assignmentData({ status: 'contracted' })), true).text()).not.toContain(
        'Contracted',
      )
    })

    it('a wave board with the flag off, and a normal board with it on, keep "Contracted"', () => {
      withHandoff(false)
      expect(mountCard(card(assignmentData({ status: 'contracted' })), true).text()).toContain(
        'Contracted',
      )
      withHandoff(true)
      expect(mountCard(card(assignmentData({ status: 'contracted' })), false).text()).toContain(
        'Contracted',
      )
    })
  })
})
