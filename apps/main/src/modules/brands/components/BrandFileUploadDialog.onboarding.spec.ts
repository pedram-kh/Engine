/** PL-6X.1 — Client files take up to 300 MB with client onboarding on, and stay at 100 MB without it; the refusal names the limit in force. */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/brandFiles.api', () => ({
  brandFilesApi: {
    list: vi.fn(),
    initUpload: vi.fn(),
    completeUpload: vi.fn(),
    show: vi.fn(),
    delete: vi.fn(),
  },
}))
vi.mock('@catalyst/api-client', async (importActual) => {
  const actual = await importActual<typeof import('@catalyst/api-client')>()
  return { ...actual, uploadToPresignedUrl: vi.fn().mockResolvedValue(undefined) }
})

import { AGENCY_ULID, BRAND_ULID, makeFile, mountWithApp } from '@/modules/waves/waveTestKit'
import { brandFilesApi } from '../api/brandFiles.api'
import BrandClientFilesPanel from './BrandClientFilesPanel.vue'
import BrandFileUploadDialog from './BrandFileUploadDialog.vue'

const MB = 1024 * 1024
function file(bytes: number): File {
  const f = new File(['x'], 'big.pdf', { type: 'application/pdf' })
  Object.defineProperty(f, 'size', { value: bytes })
  return f
}
interface Dialog {
  uploadFiles: (files: File[]) => Promise<void>
}
async function run(onboarding: boolean | undefined, bytes: number) {
  const w = await mountWithApp(
    BrandFileUploadDialog,
    { modelValue: true, agencyId: AGENCY_ULID, brandId: BRAND_ULID },
    { clientOnboarding: onboarding },
  )
  await (w.vm as unknown as Dialog).uploadFiles([file(bytes)])
  await flushPromises()
  return w
}

describe('BrandFileUploadDialog upload limit (PL-6X.1)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(brandFilesApi.initUpload).mockResolvedValue({
      data: {
        upload_url: 'https://s3.example.test/put',
        upload_id: 'u',
        storage_path: 'k',
        expires_at: 'x',
        max_bytes: 1,
      },
    })
    vi.mocked(brandFilesApi.completeUpload).mockResolvedValue({
      data: makeFile('01NEWFILEULIDXXXXXXXXXXXX'),
    })
  })
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('flag on: 250 MB goes through to the server', async () => {
    const w = await run(true, 250 * MB)
    expect(brandFilesApi.initUpload).toHaveBeenCalledTimes(1)
    w.unmount()
  })

  it('flag on: 301 MB is refused here, naming 300 MB', async () => {
    const w = await run(true, 301 * MB)
    expect(brandFilesApi.initUpload).not.toHaveBeenCalled()
    expect(
      document.body.querySelector('[data-test="brand-file-outcome-failed"]')?.textContent,
    ).toContain('300 MB')
    w.unmount()
  })

  it.each([false, undefined])('flag %s: 150 MB is refused, naming 100 MB', async (flag) => {
    const w = await run(flag, 150 * MB)
    expect(brandFilesApi.initUpload).not.toHaveBeenCalled()
    expect(
      document.body.querySelector('[data-test="brand-file-outcome-failed"]')?.textContent,
    ).toContain('100 MB')
    w.unmount()
  })

  it.each([
    [true, '300 MB'],
    [false, '100 MB'],
    [undefined, '100 MB'],
  ])(
    'flag %s: the dialog and the drop zone name %s (found in the walk: both said 100 MB)',
    async (flag, named) => {
      vi.mocked(brandFilesApi.list).mockResolvedValue({ data: [], meta: { total: 0 } } as never)
      const d = await mountWithApp(
        BrandFileUploadDialog,
        { modelValue: true, agencyId: AGENCY_ULID, brandId: BRAND_ULID },
        { clientOnboarding: flag },
      )
      expect(document.body.textContent).toContain(`up to ${named} each`)
      d.unmount()
      const p = await mountWithApp(
        BrandClientFilesPanel,
        { agencyId: AGENCY_ULID, brandId: BRAND_ULID, canWrite: true },
        { clientOnboarding: flag },
      )
      await flushPromises()
      expect(p.get('[data-test="brand-files-dropzone"]').text()).toContain(`up to ${named} each`)
      p.unmount()
    },
  )
})
