/**
 * PL-6X.1 — the "Client portal" block of Agency Settings (Meta partner ID, design contact). The server sends the two keys only with client
 * onboarding on, so with them absent the form gains no block and no node; with them present an admin edits and saves them.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/settings.api', () => ({ settingsApi: { show: vi.fn(), update: vi.fn() } }))

import { mountWithApp, type Role } from '@/modules/waves/waveTestKit'
import { settingsApi } from '../api/settings.api'
import SettingsPage from './SettingsPage.vue'

function attrs(extra: Record<string, unknown>) {
  return {
    default_currency: 'EUR',
    default_language: 'en',
    blacklist_notification_policy: false,
    ...extra,
  }
}
async function mountPage(extra: Record<string, unknown>, role: Role = 'agency_admin') {
  vi.mocked(settingsApi.show).mockResolvedValue({
    data: { id: 'a', type: 'agencies', attributes: attrs(extra) },
  } as never)
  vi.mocked(settingsApi.update).mockResolvedValue({
    data: { id: 'a', type: 'agencies', attributes: attrs(extra) },
  } as never)
  const w = await mountWithApp(SettingsPage, {}, { role, route: '/settings' })
  await flushPromises()
  return w
}

describe('SettingsPage client portal block', () => {
  beforeEach(() => vi.clearAllMocks())

  it('keys absent (flag off): no block, nothing about the client portal in the page, and the save carries neither key', async () => {
    const w = await mountPage({})
    expect(w.find('[data-test="settings-client"]').exists()).toBe(false)
    expect(w.html()).not.toContain('settings-meta-partner')
    expect(w.html()).not.toContain('Client portal')
    await w.get('[data-test="settings-form"]').trigger('submit')
    await flushPromises()
    const payload = vi.mocked(settingsApi.update).mock.calls[0]?.[1] as Record<string, unknown>
    expect(Object.keys(payload)).not.toContain('meta_partner_id')
    expect(Object.keys(payload)).not.toContain('design_contact_email')
    w.unmount()
  })

  it('keys present: an admin saves the partner ID and the design contact (empty becomes null)', async () => {
    const w = await mountPage({ meta_partner_id: null, design_contact_email: null })
    expect(w.find('[data-test="settings-client"]').exists()).toBe(true)
    await w.get('[data-test="settings-meta-partner"] input').setValue('1234567890')
    await w
      .get('[data-test="settings-design-contact"] input')
      .setValue('design@agency.example.test')
    await w.get('[data-test="settings-form"]').trigger('submit')
    await flushPromises()
    expect(vi.mocked(settingsApi.update).mock.calls[0]?.[1]).toMatchObject({
      meta_partner_id: '1234567890',
      design_contact_email: 'design@agency.example.test',
    })
    w.unmount()
  })

  it('a bad partner ID or e-mail shows its message and nothing is saved', async () => {
    const w = await mountPage({ meta_partner_id: null, design_contact_email: null })
    await w.get('[data-test="settings-meta-partner"] input').setValue('12ab')
    await w.get('[data-test="settings-design-contact"] input').setValue('not-an-email')
    await flushPromises()
    expect(w.text()).toContain('Use 5 to 24 digits.')
    expect(w.text()).toContain('Enter a valid email address.')
    await w.get('[data-test="settings-form"]').trigger('submit')
    await flushPromises()
    expect(settingsApi.update).not.toHaveBeenCalled()
    w.unmount()
  })

  it('a manager sees the fields but cannot edit them', async () => {
    const w = await mountPage(
      { meta_partner_id: '12345', design_contact_email: null },
      'agency_manager',
    )
    expect(w.get('[data-test="settings-meta-partner"] input').attributes('disabled')).toBeDefined()
    w.unmount()
  })
})
