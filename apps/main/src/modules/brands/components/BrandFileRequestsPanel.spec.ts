/** PL-6X.2 — "Request a file", the requests list and its states; the role gate; nothing is added with the flag off. */
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/fileRequests.api', () => ({
  fileRequestsApi: { list: vi.fn(), create: vi.fn(), withdraw: vi.fn() },
}))
vi.mock('../api/brandFiles.api', () => ({
  brandFilesApi: {
    list: vi.fn(),
    initUpload: vi.fn(),
    completeUpload: vi.fn(),
    show: vi.fn(),
    delete: vi.fn(),
  },
}))

import { mountWithApp } from '@/modules/waves/waveTestKit'
import { brandFilesApi } from '../api/brandFiles.api'
import { fileRequestsApi } from '../api/fileRequests.api'
import type { FileRequestResource } from '../api/fileRequests.api'
import BrandClientFilesPanel from './BrandClientFilesPanel.vue'
import BrandFileRequestsPanel from './BrandFileRequestsPanel.vue'

const body = (sel: string): HTMLElement | null => document.body.querySelector(sel)
const req = (id: string, over: Partial<FileRequestResource> = {}): FileRequestResource => ({
  id,
  title: `Title ${id}`,
  status: 'open',
  requested_by: 'Ada Admin',
  requested_at: '2026-12-02T10:00:00+00:00',
  fulfilled_at: null,
  withdrawn_at: null,
  files: [],
  ...over,
})
const mountPanel = async (list: FileRequestResource[], canManage: boolean) => {
  vi.mocked(fileRequestsApi.list).mockResolvedValue({ data: list })
  const w = await mountWithApp(
    BrandFileRequestsPanel,
    { agencyId: 'ag', brandId: 'br', canManage },
    {},
  )
  await flushPromises()
  return w
}

beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  document.body.innerHTML = ''
})

describe('BrandFileRequestsPanel', () => {
  it('shows each request with its state: open (Withdraw), fulfilled (the file and who sent it), withdrawn', async () => {
    const w = await mountPanel(
      [
        req('o'),
        req('f', {
          status: 'fulfilled',
          fulfilled_at: '2026-12-03T10:00:00+00:00',
          files: [
            { id: 'x', name: 'guidelines.pdf', uploaded_by: 'Ana Client', deleted: false },
            { id: 'y', name: 'logo.png', uploaded_by: null, deleted: false },
          ],
        }),
        req('w', { status: 'withdrawn', withdrawn_at: '2026-12-03T10:00:00+00:00' }),
      ],
      true,
    )
    expect(w.get('[data-test="brand-request-status-o"]').text()).toBe('Open')
    expect(w.get('[data-test="brand-request-status-f"]').text()).toBe('Fulfilled')
    expect(w.get('[data-test="brand-request-status-w"]').text()).toBe('Withdrawn')
    // A4: ALL the files of the request are listed, each with who sent it
    expect(w.get('[data-test="brand-request-file-f-x"]').text()).toBe(
      'Answered with guidelines.pdf, sent by Ana Client',
    )
    expect(w.get('[data-test="brand-request-file-f-y"]').text()).toContain('logo.png')
    expect(w.find('[data-test="brand-request-file-o-x"]').exists()).toBe(false)
    expect(w.find('[data-test="brand-request-withdraw-o"]').exists()).toBe(true)
    expect(w.find('[data-test="brand-request-withdraw-f"]').exists()).toBe(false)
    expect(w.find('[data-test="brand-request-withdraw-w"]').exists()).toBe(false)
    w.unmount()
  })

  it('role gate: admin and manager see Request a file and Withdraw; staff see the list and neither', async () => {
    const manage = await mountPanel([req('o')], true)
    expect(manage.find('[data-test="brand-requests-new"]').exists()).toBe(true)
    expect(manage.find('[data-test="brand-request-withdraw-o"]').exists()).toBe(true)
    manage.unmount()
    const staff = await mountPanel([req('o')], false)
    expect(staff.find('[data-test="brand-request-o"]').exists()).toBe(true)
    expect(staff.find('[data-test="brand-requests-new"]').exists()).toBe(false)
    expect(staff.find('[data-test="brand-request-withdraw-o"]').exists()).toBe(false)
    staff.unmount()
  })

  it('Request a file: a title is needed; the request is sent and listed first; its refusals are said in words', async () => {
    const w = await mountPanel([], true)
    expect(w.get('[data-test="brand-requests-empty"]').text()).toBe('No file requests yet.')
    await w.get('[data-test="brand-requests-new"]').trigger('click')
    await flushPromises()
    ;(body('[data-test="brand-requests-send"]') as HTMLElement).click()
    await flushPromises()
    expect(fileRequestsApi.create).not.toHaveBeenCalled()
    expect(document.body.textContent).toContain('Give the file a short title')

    const input = body('[data-test="brand-requests-title"] input') as HTMLInputElement
    input.value = 'Brand guidelines'
    input.dispatchEvent(new Event('input'))
    vi.mocked(fileRequestsApi.create).mockRejectedValueOnce(
      new ApiError({ status: 422, code: 'too_many_open_requests', message: 'x' }),
    )
    ;(body('[data-test="brand-requests-send"]') as HTMLElement).click()
    await flushPromises()
    expect(body('[data-test="brand-requests-form-error"]')?.textContent).toContain(
      'as many open requests as this brand can have',
    )
    vi.mocked(fileRequestsApi.create).mockResolvedValueOnce({
      data: req('n', { title: 'Brand guidelines' }),
    })
    ;(body('[data-test="brand-requests-send"]') as HTMLElement).click()
    await flushPromises()
    expect(fileRequestsApi.create).toHaveBeenLastCalledWith('ag', 'br', {
      title: 'Brand guidelines',
    })
    expect(w.get('[data-test="brand-request-n"]').text()).toContain('Brand guidelines')
    w.unmount()
  })

  it('Withdraw updates the row; a request answered a moment ago says so and the list is read again', async () => {
    const w = await mountPanel([req('o'), req('p')], true)
    vi.mocked(fileRequestsApi.withdraw).mockResolvedValueOnce({
      data: req('o', { status: 'withdrawn' }),
    })
    await w.get('[data-test="brand-request-withdraw-o"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="brand-request-status-o"]').text()).toBe('Withdrawn')
    vi.mocked(fileRequestsApi.withdraw).mockRejectedValueOnce(
      new ApiError({ status: 422, code: 'request_not_open', message: 'x' }),
    )
    vi.mocked(fileRequestsApi.list).mockResolvedValue({
      data: [req('p', { status: 'fulfilled' })],
    })
    await w.get('[data-test="brand-request-withdraw-p"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="brand-requests-action-error"]').text()).toBe(
      'That request is not open any more.',
    )
    expect(w.get('[data-test="brand-request-status-p"]').text()).toBe('Fulfilled')
    w.unmount()
  })
})

describe('BrandClientFilesPanel: the requests part follows the flag', () => {
  const files = () =>
    vi.mocked(brandFilesApi.list).mockResolvedValue({
      data: [],
      meta: { total: 0, page: 1, per_page: 100, last_page: 1 },
    })

  it('flag off: no requests node at all and no request is made; flag on: the panel is there', async () => {
    files()
    const off = await mountWithApp(
      BrandClientFilesPanel,
      { agencyId: 'ag', brandId: 'br', canWrite: true },
      { clientOnboarding: false },
    )
    await flushPromises()
    expect(off.find('[data-test="brand-requests"]').exists()).toBe(false)
    expect(fileRequestsApi.list).not.toHaveBeenCalled()
    off.unmount()

    vi.mocked(fileRequestsApi.list).mockResolvedValue({ data: [] })
    const on = await mountWithApp(
      BrandClientFilesPanel,
      { agencyId: 'ag', brandId: 'br', canWrite: true },
      { clientOnboarding: true },
    )
    await flushPromises()
    expect(on.find('[data-test="brand-requests"]').exists()).toBe(true)
    expect(fileRequestsApi.list).toHaveBeenCalledTimes(1)
    on.unmount()
  })
})
