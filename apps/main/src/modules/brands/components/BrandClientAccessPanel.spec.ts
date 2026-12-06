/** PL-4.1 Part 1 — the Client access panel: list, statuses, role gates, confirmations, duplicate refusal, copy link, empty state. */
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/clientAccess.api', () => ({
  clientAccessApi: {
    list: vi.fn(),
    add: vi.fn(),
    resend: vi.fn(),
    restore: vi.fn(),
    removeAccess: vi.fn(),
    delete: vi.fn(),
  },
}))

import { mountWithApp } from '@/modules/waves/waveTestKit'
import { clientAccessApi } from '../api/clientAccess.api'
import type { ClientPersonResource } from '../api/clientAccess.api'
import BrandClientAccessPanel from './BrandClientAccessPanel.vue'

function person(
  id: string,
  status: 'invited' | 'active' | 'removed',
  last: string | null = null,
): ClientPersonResource {
  return {
    id,
    type: 'client_people',
    attributes: {
      name: `Person ${id}`,
      email: `${id}@client.example.test`,
      status,
      invited_at: null,
      activated_at: null,
      last_sign_in_at: last,
      removed_at: null,
    },
  }
}

const URL_ = 'https://portal.example.test/p/abc'

async function mountPanel(
  people: ClientPersonResource[],
  opts: { canManage?: boolean; canDelete?: boolean } = {},
) {
  vi.mocked(clientAccessApi.list).mockResolvedValue({
    data: people,
    meta: { total: people.length, portal_url: URL_ },
  })
  const w = await mountWithApp(
    BrandClientAccessPanel,
    {
      agencyId: 'ag',
      brandId: 'br',
      canManage: opts.canManage ?? true,
      canDelete: opts.canDelete ?? true,
    },
    {},
  )
  await flushPromises()
  return w
}

describe('BrandClientAccessPanel', () => {
  beforeEach(() => vi.clearAllMocks())

  it('lists each person with a status and the last sign-in, and never lists actions that do not fit the status', async () => {
    const w = await mountPanel([
      person('a', 'invited'),
      person('b', 'active', '2026-11-01T10:00:00Z'),
      person('c', 'removed'),
    ])
    expect(w.findAll('[data-test="client-access-status"]').map((n) => n.text())).toEqual([
      'Invited',
      'Active',
      'Access removed',
    ])
    expect(w.findAll('[data-test="client-access-last"]')[0]?.text()).toBe('Never signed in')
    expect(
      w.find('[data-test="client-access-row-c"] [data-test="client-access-restore"]').exists(),
    ).toBe(true)
    expect(
      w.find('[data-test="client-access-row-c"] [data-test="client-access-remove"]').exists(),
    ).toBe(false)
    expect(
      w.find('[data-test="client-access-row-a"] [data-test="client-access-delete"]').exists(),
    ).toBe(false)
    expect(
      w.find('[data-test="client-access-row-c"] [data-test="client-access-delete"]').exists(),
    ).toBe(true)
    w.unmount()
  })

  it('shows the empty state', async () => {
    const w = await mountPanel([])
    expect(w.find('[data-test="client-access-empty"]').exists()).toBe(true)
    w.unmount()
  })

  it('a manager who cannot delete sees no Delete; a role that cannot manage sees no action button at all', async () => {
    const m = await mountPanel([person('c', 'removed')], { canDelete: false })
    expect(m.find('[data-test="client-access-delete"]').exists()).toBe(false)
    expect(m.find('[data-test="client-access-restore"]').exists()).toBe(true)
    m.unmount()
    const s = await mountPanel([person('a', 'active'), person('c', 'removed')], {
      canManage: false,
      canDelete: false,
    })
    for (const k of ['send', 'remove', 'restore', 'delete', 'add-btn'])
      expect(s.find(`[data-test="client-access-${k}"]`).exists()).toBe(false)
    expect(s.find('[data-test="client-access-copy-btn"]').exists()).toBe(true)
    s.unmount()
  })

  it('copies the portal link', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined)
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
    const w = await mountPanel([])
    await w.get('[data-test="client-access-copy-btn"]').trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith(URL_)
    expect(w.get('[data-test="client-access-notice"]').text()).toBe('Link copied.')
    w.unmount()
  })

  it('removing access asks first and says the person is signed out at once; confirming calls the API', async () => {
    const w = await mountPanel([person('a', 'active')])
    await w.get('[data-test="client-access-remove"]').trigger('click')
    await flushPromises()
    const msg = document.querySelector('[data-test="client-access-remove-message"]')
    expect(msg?.textContent).toContain('signed out at once')
    expect(clientAccessApi.removeAccess).not.toHaveBeenCalled()
    vi.mocked(clientAccessApi.removeAccess).mockResolvedValue({ data: person('a', 'removed') })
    ;(document.querySelector('[data-test="client-access-remove-confirm"]') as HTMLElement).click()
    await flushPromises()
    expect(clientAccessApi.removeAccess).toHaveBeenCalledWith('ag', 'br', 'a')
    expect(
      w.get('[data-test="client-access-row-a"] [data-test="client-access-status"]').text(),
    ).toBe('Access removed')
    w.unmount()
  })

  it('deleting asks first and says it cannot be undone', async () => {
    const w = await mountPanel([person('c', 'removed')])
    await w.get('[data-test="client-access-delete"]').trigger('click')
    await flushPromises()
    expect(
      document.querySelector('[data-test="client-access-delete-message"]')?.textContent,
    ).toContain('cannot be undone')
    vi.mocked(clientAccessApi.delete).mockResolvedValue(undefined)
    ;(document.querySelector('[data-test="client-access-delete-confirm"]') as HTMLElement).click()
    await flushPromises()
    expect(clientAccessApi.delete).toHaveBeenCalledWith('ag', 'br', 'c')
    expect(w.find('[data-test="client-access-row-c"]').exists()).toBe(false)
    w.unmount()
  })

  it('send email and give access back call the API for that person', async () => {
    const w = await mountPanel([person('a', 'invited'), person('c', 'removed')])
    vi.mocked(clientAccessApi.resend).mockResolvedValue({ data: person('a', 'invited') })
    await w
      .get('[data-test="client-access-row-a"] [data-test="client-access-send"]')
      .trigger('click')
    await flushPromises()
    expect(clientAccessApi.resend).toHaveBeenCalledWith('ag', 'br', 'a')
    vi.mocked(clientAccessApi.restore).mockResolvedValue({ data: person('c', 'invited') })
    await w
      .get('[data-test="client-access-row-c"] [data-test="client-access-restore"]')
      .trigger('click')
    await flushPromises()
    expect(clientAccessApi.restore).toHaveBeenCalledWith('ag', 'br', 'c')
    expect(
      w.get('[data-test="client-access-row-c"] [data-test="client-access-status"]').text(),
    ).toBe('Invited')
    w.unmount()
  })

  it('add person: validates before calling, and says in plain words that the email is already on the list', async () => {
    const w = await mountPanel([])
    await w.get('[data-test="client-access-add-btn"]').trigger('click')
    await flushPromises()
    ;(document.querySelector('[data-test="client-access-add-save"]') as HTMLElement).click()
    await flushPromises()
    expect(clientAccessApi.add).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Enter a name.')
    expect(document.body.textContent).toContain('Enter a valid email address.')

    const name = document.querySelector(
      '[data-test="client-access-name-input"] input',
    ) as HTMLInputElement
    const email = document.querySelector(
      '[data-test="client-access-email-input"] input',
    ) as HTMLInputElement
    name.value = 'Ana Client'
    name.dispatchEvent(new Event('input'))
    email.value = 'ana@client.example.test'
    email.dispatchEvent(new Event('input'))
    vi.mocked(clientAccessApi.add).mockRejectedValue(
      new ApiError({
        status: 422,
        code: 'client_person.already_listed',
        message: 'x',
        details: [],
      }),
    )
    ;(document.querySelector('[data-test="client-access-add-save"]') as HTMLElement).click()
    await flushPromises()
    expect(clientAccessApi.add).toHaveBeenCalledWith('ag', 'br', {
      name: 'Ana Client',
      email: 'ana@client.example.test',
    })
    expect(document.querySelector('[data-test="client-access-add-error"]')?.textContent).toContain(
      "already on this brand's list",
    )
    w.unmount()
  })

  it('PL-6.2 F10: says why the link is off only when the server has no portal address at all', async () => {
    vi.mocked(clientAccessApi.list).mockResolvedValue({
      data: [],
      meta: { total: 0, portal_url: null, portal_configured: false },
    })
    const off = await mountWithApp(
      BrandClientAccessPanel,
      { agencyId: 'ag', brandId: 'br', canManage: true, canDelete: true },
      {},
    )
    await flushPromises()
    expect(off.find('[data-test="client-access-no-address"]').text()).toContain('No portal address')
    expect(off.find('[data-test="client-access-copy-btn"]').attributes('disabled')).toBeDefined()

    // A brand with no portal YET on a server that has an address: the button is off, with no complaint.
    vi.mocked(clientAccessApi.list).mockResolvedValue({
      data: [],
      meta: { total: 0, portal_url: null, portal_configured: true },
    })
    const fresh = await mountWithApp(
      BrandClientAccessPanel,
      { agencyId: 'ag', brandId: 'br', canManage: true, canDelete: true },
      {},
    )
    await flushPromises()
    expect(fresh.find('[data-test="client-access-no-address"]').exists()).toBe(false)
  })

  it('PL-6X.2: a person a client added carries the badge and the inviter by name; everyone else has none, and the buttons still work on them', async () => {
    const byClient = person('b', 'invited')
    byClient.attributes.added_by_client = true
    byClient.attributes.invited_by = 'a'
    const former = person('c', 'active')
    former.attributes.added_by_client = true
    former.attributes.invited_by = null
    const w = await mountPanel([person('a', 'active'), byClient, former])
    expect(
      w.find('[data-test="client-access-row-a"] [data-test="client-access-badge"]').exists(),
    ).toBe(false)
    expect(
      w
        .find('[data-test="client-access-row-a"] [data-test="client-access-added-by-client"]')
        .exists(),
    ).toBe(false)
    expect(
      w.get('[data-test="client-access-row-b"] [data-test="client-access-badge"]').text(),
    ).toBe('Added by client')
    expect(
      w.get('[data-test="client-access-row-b"] [data-test="client-access-invited-by"]').text(),
    ).toBe('Invited by Person a')
    expect(
      w.get('[data-test="client-access-row-c"] [data-test="client-access-invited-by"]').text(),
    ).toBe('Invited by a former client contact')
    for (const id of ['b', 'c']) {
      expect(
        w.find(`[data-test="client-access-row-${id}"] [data-test="client-access-remove"]`).exists(),
      ).toBe(true)
    }
  })

  it('PL-6X.2: with the flag off the payload has no key, and the rows have the same markup as before (no badge, no wrapper, no comment node)', async () => {
    const w = await mountPanel([person('a', 'active'), person('b', 'invited')])
    expect(w.find('[data-test="client-access-badge"]').exists()).toBe(false)
    expect(w.find('.client-access__added').exists()).toBe(false)
    expect(w.get('[data-test="client-access-row-a"]').html()).not.toContain('client-access__added')
  })
})
