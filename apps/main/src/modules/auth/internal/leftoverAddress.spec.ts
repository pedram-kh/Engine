import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { isNotForThisEditor } from './leftoverAddress'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import type * as AgencyStoreModule from '@/core/stores/useAgencyStore'

vi.mock('@/core/stores/useAgencyStore', async (load) => ({
  ...(await load<typeof AgencyStoreModule>()),
  useAgencyStore: vi.fn(),
}))

const page = { template: '<div />' }
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/brands', component: page, meta: { layout: 'agency' } },
    { path: '/creator/dashboard', component: page, meta: { layout: 'creator' } },
    { path: '/onboarding/profile', component: page, meta: { layout: 'onboarding' } },
    { path: '/editor/jobs/:job', component: page, meta: { layout: 'editor' } },
    { path: '/accept-invitation', component: page, meta: { layout: 'auth' } },
  ],
})

function asRole(role: string | null): void {
  vi.mocked(useAgencyStore).mockReturnValue({ currentRole: role } as unknown as ReturnType<
    typeof useAgencyStore
  >)
}

describe('isNotForThisEditor (PL-9.1 walk fix F1)', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it.each(['/brands', '/creator/dashboard', '/onboarding/profile', '/brands?x=1'])(
    'drops %s for an editor',
    (address) => {
      asRole('agency_editor')
      expect(isNotForThisEditor(router, address)).toBe(true)
    },
  )

  it.each(['/editor/jobs/01HQ', '/accept-invitation?token=x'])('keeps %s for an editor', (a) => {
    asRole('agency_editor')
    expect(isNotForThisEditor(router, a)).toBe(false)
  })

  it.each(['agency_admin', 'agency_staff', null])('keeps every address for role %s', (role) => {
    asRole(role)
    expect(isNotForThisEditor(router, '/creator/dashboard')).toBe(false)
  })
})
