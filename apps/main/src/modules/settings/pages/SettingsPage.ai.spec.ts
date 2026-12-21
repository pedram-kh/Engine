/** Staging walk C3 — the month's AI figure stands in Settings, for the agency's admins and only with the AI flag on; elsewhere no request. */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/settings.api', () => ({ settingsApi: { show: vi.fn(), update: vi.fn() } }))
vi.mock('@/modules/strategy/api/ai.api', () => ({ aiApi: { usage: vi.fn() } }))

import { aiApi } from '@/modules/strategy/api/ai.api'
import { AGENCY_ULID, mountWithApp, type Role } from '@/modules/waves/waveTestKit'
import { settingsApi } from '../api/settings.api'
import SettingsPage from './SettingsPage.vue'

const usage = (used_cents: number, limit_cents: number | null) => ({
  data: {
    limit_set: limit_cents !== null,
    nearly_used: false,
    used_up: false,
    used_cents,
    limit_cents,
  },
})

async function mountPage(role: Role, ai: boolean | undefined) {
  vi.mocked(settingsApi.show).mockResolvedValue({
    data: {
      id: 'a',
      type: 'agencies',
      attributes: {
        default_currency: 'EUR',
        default_language: 'en',
        blacklist_notification_policy: false,
      },
    },
  } as never)
  const w = await mountWithApp(SettingsPage, {}, { role, route: '/settings', ai })
  await flushPromises()
  return w
}

describe('SettingsPage AI figure', () => {
  beforeEach(() => vi.clearAllMocks())

  it('an admin reads what was used of the limit', async () => {
    vi.mocked(aiApi.usage).mockResolvedValue(usage(1234, 5000))
    const w = await mountPage('agency_admin', true)
    expect(aiApi.usage).toHaveBeenCalledWith(AGENCY_ULID)
    expect(w.get('[data-test="settings-ai-used"]').text()).toBe('Used this month: $12.34 of $50.00')
    w.unmount()
  })

  it('without a limit it says so', async () => {
    vi.mocked(aiApi.usage).mockResolvedValue(usage(0, null))
    const w = await mountPage('agency_admin', true)
    expect(w.get('[data-test="settings-ai-used"]').text()).toBe(
      'Used this month: $0.00. No monthly limit is set.',
    )
    w.unmount()
  })

  it.each([
    ['a manager', 'agency_manager', true],
    ['staff', 'agency_staff', true],
    ['an admin with the flag off', 'agency_admin', false],
    ['an admin with the flag absent', 'agency_admin', undefined],
  ] as const)('%s: no figure and no request', async (_who, role, ai) => {
    const w = await mountPage(role, ai)
    expect(w.find('[data-test="settings-form"]').exists()).toBe(true)
    expect(aiApi.usage).not.toHaveBeenCalled()
    expect(w.find('[data-test="settings-ai"]').exists()).toBe(false)
    w.unmount()
  })
})
