/**
 * PL-6.2 A3 — on the AGENCY's thread view (the Messages page pane and the full-page thread are both this component), an accepted creator
 * who has not been told gets one quiet line above the composer: "This creator has not been told they were accepted." The composer works.
 * A told creator and a thread with no such answer gain no node. (The creator's own thread view is a different component and never shows it.)
 */
import { flushPromises } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import AgencyRelationshipThreadView from '@/modules/agency/components/AgencyRelationshipThreadView.vue'

import { mountView } from '../../../../tests/unit/helpers/stageBFlagOff'

function transport(notTold: boolean) {
  return {
    list: vi.fn().mockResolvedValue({
      data: [],
      meta: {
        thread: {
          id: 'thread',
          last_message_at: null,
          unread_count: 0,
          can_send: true,
          closed_reason: null,
          ...(notTold ? { not_told: true } : {}),
        },
        has_more: false,
      },
    }),
    send: vi.fn(),
    markRead: vi.fn().mockResolvedValue({ meta: { marked: 0, unread_count: 0 } }),
    attachmentInit: vi.fn(),
    attachmentComplete: vi.fn(),
  }
}

describe('AgencyRelationshipThreadView: the "not told" line (A3)', () => {
  it('shows the line above the composer when the server says the creator was not told, and the composer stays', async () => {
    const wrapper = await mountView(
      AgencyRelationshipThreadView,
      { title: 'Astrid', transport: transport(true) },
      { features: {} },
    )
    await flushPromises()
    const line = wrapper.find('[data-test="relationship-not-told-line"]')
    expect(line.exists()).toBe(true)
    expect(line.text()).toBe('This creator has not been told they were accepted.')
    const compose = wrapper.get('[data-test="relationship-compose"]')
    expect(compose.element.contains(line.element)).toBe(true)
    expect(compose.find('[data-test="relationship-compose-body"]').exists()).toBe(true)
    wrapper.unmount()
  })

  it('adds no node for a creator who was told', async () => {
    const wrapper = await mountView(
      AgencyRelationshipThreadView,
      { title: 'Astrid', transport: transport(false) },
      { features: {} },
    )
    await flushPromises()
    expect(wrapper.find('[data-test="relationship-not-told-line"]').exists()).toBe(false)
    wrapper.unmount()
  })
})
