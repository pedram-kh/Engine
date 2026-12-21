/**
 * PL-6.2 walk fix F1: the entry a sent brief makes is ONE entry per brief with its range, the campaign and the brand, opens the
 * brief, and has its own legend item. A calendar with no such entry gains no legend node (flag-off pages gain nothing).
 */

import type { AvailabilityOccurrenceResource } from '@catalyst/api-client'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Component } from 'vue'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as vuetifyComponents from 'vuetify/components'
import * as vuetifyDirectives from 'vuetify/directives'

import enApp from '@/core/i18n/locales/en/app.json'
import enAvailability from '@/core/i18n/locales/en/availability.json'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'

vi.mock('../availability.api', () => ({
  availabilityApi: { list: vi.fn(), create: vi.fn(), update: vi.fn(), delete: vi.fn() },
}))

import { availabilityApi } from '../availability.api'
import AvailabilityCalendar from './AvailabilityCalendar.vue'
import AvailabilityCalendarNative from './AvailabilityCalendarNative.vue'

const mockApi = vi.mocked(availabilityApi)
const DialogStub = { name: 'AvailabilityBlockDialog', template: '<div />' }
const WINDOW = { from: '2026-05-25T00:00:00Z', to: '2026-07-15T00:00:00Z' }

/** One brief's entry: 3 Jun to 9 Jun (seven days), all day, soft, with its campaign. */
function work(over: Partial<AvailabilityOccurrenceResource['attributes']> = {}) {
  return {
    id: 'WORK1',
    type: 'availability_blocks',
    attributes: {
      starts_at: '2026-06-03T00:00:00Z',
      ends_at: '2026-06-09T23:59:59Z',
      is_all_day: true,
      block_type: 'soft',
      kind: 'campaign_work',
      reason: null,
      is_recurring: false,
      recurrence_rule: null,
      campaign: {
        assignment_id: 'ASSIGN1',
        campaign_name: 'Bolt Scripts Campaign',
        brand_name: 'Bolt Food',
      },
      ...over,
    },
  } as AvailabilityOccurrenceResource
}

async function mountShell(component: Component, occurrences: AvailabilityOccurrenceResource[]) {
  const pinia = createPinia()
  setActivePinia(pinia)
  mockApi.list.mockResolvedValue({ data: occurrences, meta: { window: WINDOW } })
  const auth = useAuthStore()
  auth.user = {
    id: '01USERULIDXXXXXXXXXXXXXXXXX',
    type: 'users',
    attributes: {
      email: 'c@example.com',
      name: 'C',
      user_type: 'creator',
      preferred_language: 'en',
      timezone: 'UTC',
    },
  } as never
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      {
        path: '/creator/assignments/:ulid/brief',
        name: 'creator.assignment.brief',
        component: { template: '<div />' },
      },
    ],
  })
  await router.push('/')
  await router.isReady()
  const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    availableLocales: ['en'],
    messages: { en: { ...enApp, ...enAvailability } } as never,
  }) as unknown as ReturnType<typeof createI18n>
  const vuetify = createVuetify({ components: vuetifyComponents, directives: vuetifyDirectives })
  const wrapper = mount(component, {
    global: {
      plugins: [pinia, router, i18n, vuetify],
      stubs: { AvailabilityBlockDialog: DialogStub },
    },
    attachTo: document.createElement('div'),
  })
  await flushPromises()
  return { wrapper, router }
}

describe('the brief entry on the creator calendar (F1)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-06-15T12:00:00Z'))
  })
  afterEach(() => vi.useRealTimers())

  it('web: seven days wash, but ONE label with the range, the campaign and the brand, and the legend item', async () => {
    const { wrapper } = await mountShell(AvailabilityCalendar, [work()])

    for (const day of ['03', '04', '05', '09']) {
      expect(wrapper.find(`[data-test="availability-fill-2026-06-${day}"]`).exists()).toBe(true)
    }
    const labels = wrapper.findAll('[data-test^="availability-bar-WORK1"]')
    expect(labels).toHaveLength(1)
    expect(labels[0]!.text()).toBe('3 Jun – 9 Jun · Bolt Scripts Campaign · Bolt Food')
    expect(wrapper.find('[data-test="availability-legend-work"]').text()).toContain('Campaign work')
  })

  it.each([
    ['web', AvailabilityCalendar],
    ['app', AvailabilityCalendarNative],
  ])(
    '%s: the last day is the upload day, not the day after (staging walk B8)',
    async (_n, shell) => {
      const { wrapper } = await mountShell(shell, [
        work({ ends_at: '2026-06-10T01:59:59Z', first_day: '2026-06-03', last_day: '2026-06-09' }),
      ])
      expect(wrapper.html()).toContain('3 Jun – 9 Jun')
      expect(wrapper.html()).not.toContain('10 Jun')
      wrapper.unmount()
      // Control: without the two days the instants run into the 10th.
      const old = await mountShell(shell, [work({ ends_at: '2026-06-10T01:59:59Z' })])
      expect(old.wrapper.html()).toContain('3 Jun – 10 Jun')
    },
  )

  it('web: a click opens the brief of that assignment', async () => {
    const { wrapper, router } = await mountShell(AvailabilityCalendar, [work()])
    await wrapper.find('[data-test^="availability-bar-WORK1"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/creator/assignments/ASSIGN1/brief')
  })

  it('app: the agenda has ONE row for the brief, not one per day', async () => {
    const { wrapper } = await mountShell(AvailabilityCalendarNative, [work()])
    const rows = wrapper.findAll('[data-test^="availability-agenda-item-WORK1"]')
    expect(rows).toHaveLength(1)
    expect(rows[0]!.text()).toContain('Bolt Scripts Campaign · Bolt Food')
    expect(wrapper.find('[data-test="availability-legend-work"]').exists()).toBe(true)
  })

  it('a calendar with no brief entry has no work legend node (the zero-or-one list)', async () => {
    const plain = work({ kind: 'vacation', campaign: undefined })
    const web = await mountShell(AvailabilityCalendar, [plain])
    expect(web.wrapper.find('[data-test="availability-legend-work"]').exists()).toBe(false)
    const app = await mountShell(AvailabilityCalendarNative, [plain])
    expect(app.wrapper.find('[data-test="availability-legend-work"]').exists()).toBe(false)
  })
})
