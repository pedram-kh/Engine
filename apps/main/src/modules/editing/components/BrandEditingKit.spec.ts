/**
 * PL-7.1 (P7) — the brand's Editing kit: list, download (a link asked for at that moment), upload with the existing uploader (admin and
 * manager), the 500 MB cap, and remove after a confirm. Staff list and download only.
 */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    kit: vi.fn(),
    kitStart: vi.fn(),
    kitParts: vi.fn(),
    kitComplete: vi.fn(),
    kitAbort: vi.fn(),
    kitRemove: vi.fn(),
    kitLink: vi.fn(),
  },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { mountEditing } from '@/modules/editing/editingTestKit'
import BrandEditingKit from './BrandEditingKit.vue'

const LOGO = {
  id: 'K1',
  kind: 'logo' as const,
  name: 'logo.png',
  bytes: 2048,
  status: 'ready' as const,
  added_at: null,
}

function props(canManage: boolean) {
  return { agencyId: 'AGENCY', brandId: 'BRAND', canManage }
}

describe('BrandEditingKit', () => {
  let clicked: string[] = []

  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
    clicked = []
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
      this: HTMLAnchorElement,
    ) {
      clicked.push(this.href)
    })
    vi.mocked(editingApi.kit).mockResolvedValue([LOGO])
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('lists the kit and downloads one file through a fresh link', async () => {
    vi.mocked(editingApi.kitLink).mockResolvedValue({
      id: 'K1',
      url: 'https://files.test/kit/K1',
      expires_in: 300,
    })
    const { wrapper } = await mountEditing(BrandEditingKit, {
      role: 'agency_staff',
      props: props(false),
    })
    expect(editingApi.kit).toHaveBeenCalledWith('AGENCY', 'BRAND')
    expect(wrapper.find('[data-test="brand-editing-kit-K1"]').text()).toContain('logo.png')
    await wrapper.find('[data-test="brand-editing-kit-download-K1"]').trigger('click')
    await flushPromises()
    expect(editingApi.kitLink).toHaveBeenCalledWith('AGENCY', 'K1')
    expect(clicked).toEqual(['https://files.test/kit/K1'])
  })

  it('staff: no upload and no remove', async () => {
    const { wrapper } = await mountEditing(BrandEditingKit, {
      role: 'agency_staff',
      props: props(false),
    })
    expect(wrapper.find('[data-test="brand-editing-kit-upload"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="brand-editing-kit-remove-K1"]').exists()).toBe(false)
  })

  it('manager: upload and remove are there (control)', async () => {
    const { wrapper } = await mountEditing(BrandEditingKit, {
      role: 'agency_manager',
      props: props(true),
    })
    expect(wrapper.find('[data-test="brand-editing-kit-upload"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="brand-editing-kit-remove-K1"]').exists()).toBe(true)
  })

  it('uploads with the existing uploader: start, sign the parts, send them, complete; the file joins the list', async () => {
    vi.mocked(editingApi.kitStart).mockResolvedValue({
      upload: 'UP1',
      part_bytes: 8,
      part_count: 1,
      max_bytes: 500 * 1024 * 1024,
    })
    vi.mocked(editingApi.kitParts).mockResolvedValue({
      parts: [{ number: 1, bytes: 5, url: 'https://store.test/p1' }],
      expires_in: 300,
    })
    vi.mocked(editingApi.kitComplete).mockResolvedValue({
      ...LOGO,
      id: 'K2',
      name: 'song.mp3',
      kind: 'music',
    })
    const put = vi.fn(async () => new Response(null, { status: 200 }))
    vi.stubGlobal('fetch', put)
    const { wrapper } = await mountEditing(BrandEditingKit, {
      role: 'agency_manager',
      props: props(true),
    })
    const input = wrapper.find('[data-test="brand-editing-kit-input"]')
    const file = new File(['hello'], 'song.mp3', { type: 'audio/mpeg' })
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
    await input.trigger('change')
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect(editingApi.kitStart).toHaveBeenCalledWith(
      'AGENCY',
      'BRAND',
      expect.objectContaining({ filename: 'song.mp3', size: 5, kind: 'logo' }),
    )
    expect(editingApi.kitParts).toHaveBeenCalledWith('AGENCY', 'UP1', [1])
    expect(put).toHaveBeenCalledTimes(1)
    expect(editingApi.kitComplete).toHaveBeenCalledWith('AGENCY', 'UP1')
    expect(wrapper.find('[data-test="brand-editing-kit-K2"]').exists()).toBe(true)
    vi.unstubAllGlobals()
  })

  it('refuses a file over 500 MB before asking the server', async () => {
    const { wrapper } = await mountEditing(BrandEditingKit, {
      role: 'agency_manager',
      props: props(true),
    })
    const input = wrapper.find('[data-test="brand-editing-kit-input"]')
    const big = { name: 'huge.mov', size: 500 * 1024 * 1024 + 1, type: 'video/quicktime' }
    Object.defineProperty(input.element, 'files', { value: [big], configurable: true })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.find('[data-test="brand-editing-kit-error"]').text()).toBe(
      'This file is larger than 500 MB.',
    )
    expect(editingApi.kitStart).not.toHaveBeenCalled()
  })

  it('removes a file only after the confirm', async () => {
    vi.mocked(editingApi.kitRemove).mockResolvedValue({})
    const { wrapper } = await mountEditing(BrandEditingKit, {
      role: 'agency_manager',
      props: props(true),
    })
    await wrapper.find('[data-test="brand-editing-kit-remove-K1"]').trigger('click')
    await flushPromises()
    expect(editingApi.kitRemove).not.toHaveBeenCalled()
    ;(
      document.querySelector('[data-test="brand-editing-kit-remove-confirm"]') as HTMLButtonElement
    ).click()
    await flushPromises()
    expect(editingApi.kitRemove).toHaveBeenCalledWith('AGENCY', 'K1')
    expect(wrapper.find('[data-test="brand-editing-kit-K1"]').exists()).toBe(false)
  })
})
