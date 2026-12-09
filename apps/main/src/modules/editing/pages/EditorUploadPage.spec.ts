/**
 * PL-7.2 — the editor's upload page (frame 03 without the agent panel): one card per ad with the hook's words, the versions with who
 * and when, the spec line (information only), upload with progress and "Resume" after a dropped connection, the thumbnail sent after
 * the version, the "unreadable" notice, "Submit for review" only when every ad has a version (the reason shown otherwise), and the
 * read-only page "In review" after submit. A changed hook and a retired ad are shown plainly.
 */
import { flushPromises } from '@vue/test-utils'
import { FootageUploadError } from '@catalyst/api-client'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: {
    job: vi.fn(),
    ads: vi.fn(),
    submit: vi.fn(),
    play: vi.fn(),
    download: vi.fn(),
    adAbort: vi.fn(),
  },
}))
vi.mock('@/modules/editing/adUpload', () => ({ uploadAdVersion: vi.fn() }))
vi.mock('@/modules/editing/adMedia', () => ({ inspectAdFile: vi.fn(), sendThumbnail: vi.fn() }))

import { editingApi } from '@/modules/editing/api/editing.api'
import { uploadAdVersion } from '@/modules/editing/adUpload'
import { inspectAdFile, sendThumbnail } from '@/modules/editing/adMedia'
import {
  adRow,
  adVersion,
  adsPage,
  apiError,
  jobPage,
  mountEditing,
} from '@/modules/editing/editingTestKit'
import EditorUploadPage from './EditorUploadPage.vue'

const PATH = '/editor/jobs/01JOB00000000000000000000A/upload'
const REPORTED = { reported_width: 1080, reported_height: 1920, reported_duration_ms: 19_000 }
const THUMB = new Blob([new Uint8Array(10)], { type: 'image/jpeg' })

const full = (): ReturnType<typeof adsPage> =>
  adsPage({
    ads: [
      adRow({ id: 'AD1', position: 1, code: 'A', versions: [adVersion()] }),
      adRow({ id: 'AD2', position: 2, code: 'B', versions: [adVersion({ id: 'V2' })] }),
    ],
  })

async function pick(
  wrapper: Awaited<ReturnType<typeof mountEditing>>['wrapper'],
  adId: string,
  size = 100,
): Promise<void> {
  const input = wrapper.find(`[data-test="ad-input-${adId}"]`)
  const file = new File([new Uint8Array(size)], 'cut.mp4', { type: 'video/mp4', lastModified: 1 })
  Object.defineProperty(input.element, 'files', { value: [file], configurable: true })
  await input.trigger('change')
  await flushPromises()
}

/** The dialog renders into the body; the last one is this test's (an earlier test's closed dialog may still be there). */
function confirmSend(): void {
  const all = document.querySelectorAll<HTMLElement>('[data-test="editor-upload-confirm-send"]')
  all[all.length - 1]?.click()
}

describe('EditorUploadPage', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
    vi.mocked(editingApi.job).mockResolvedValue(jobPage())
    vi.mocked(editingApi.ads).mockResolvedValue(adsPage())
    vi.mocked(inspectAdFile).mockResolvedValue({
      readable: true,
      reported: REPORTED,
      thumbnail: THUMB,
    } as never)
    vi.mocked(sendThumbnail).mockResolvedValue(true)
  })

  it('one card per ad, "Ad 1 · Hook A" with the hook words, and the tally', async () => {
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    expect(wrapper.findAll('[data-test^="ad-card-"]')).toHaveLength(3)
    const card = wrapper.find('[data-test="ad-card-AD1"]')
    expect(card.text()).toContain('Ad 1')
    expect(card.text()).toContain('Hook A')
    expect(wrapper.find('[data-test="ad-hook-AD1"]').text()).toContain('Stretnutie o dvanástej')
    expect(wrapper.find('[data-test="editor-upload-tally"]').text()).toBe(
      'Ads expected for this job: 3 · uploaded: 1 of 3', // walk C4
    )
  })

  it('versions with who and when, the current one marked, and the spec line as information', async () => {
    vi.mocked(editingApi.ads).mockResolvedValue(
      adsPage({
        ads: [
          adRow({
            id: 'AD1',
            versions: [
              adVersion({ id: 'V1', number: 1 }),
              adVersion({
                id: 'V2',
                number: 2,
                spec_check: { format: 'outside', length: 'unknown' },
              }),
            ],
          }),
        ],
      }),
    )
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    const v2 = wrapper.find('[data-test="ad-version-V2"]')
    expect(v2.text()).toContain('V2')
    expect(v2.text()).toContain('Marco Silva')
    expect(v2.text()).toContain('Current')
    expect(wrapper.find('[data-test="ad-version-V1"]').text()).not.toContain('Current')
    const spec = wrapper.find('[data-test="ad-spec-AD1"]').text()
    expect(spec).toContain('outside the spec')
    expect(spec).toContain('unknown')
    expect(wrapper.find('[data-test="ad-new-version-AD1"]').text()).toBe('Upload V3')
  })

  it('upload: progress, then the version and its thumbnail, then the page reloads', async () => {
    vi.mocked(uploadAdVersion).mockImplementation(async (_a, _ad, _open, _f, _r, onProgress) => {
      onProgress({ bytes: 50, total: 100, phase: 'uploading' } as never)
      return { id: 'VNEW', ad: 'AD2', status: 'uploaded', number: 1, bytes: 100, container: 'mp4' }
    })
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    await pick(wrapper, 'AD2')
    expect(uploadAdVersion).toHaveBeenCalledWith(
      'AGENCY',
      'AD2',
      null,
      expect.any(File),
      REPORTED,
      expect.any(Function),
      expect.any(AbortSignal),
    )
    expect(sendThumbnail).toHaveBeenCalledWith('AGENCY', 'VNEW', THUMB)
    expect(editingApi.ads).toHaveBeenCalledTimes(2)
  })

  it('no picture from this browser: the notice, the file still goes, no thumbnail is sent', async () => {
    vi.mocked(inspectAdFile).mockResolvedValue({
      readable: false,
      reported: { reported_width: null, reported_height: null, reported_duration_ms: null },
      thumbnail: null,
    } as never)
    let release: () => void = () => {}
    vi.mocked(uploadAdVersion).mockImplementation(
      () =>
        new Promise((r) => {
          release = () =>
            r({ id: 'VNEW', ad: 'AD2', status: 'uploaded', number: 1, bytes: 1, container: 'mp4' })
        }),
    )
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    await pick(wrapper, 'AD2')
    expect(wrapper.find('[data-test="ad-unreadable-AD2"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="editor-upload-keep-open"]').text()).toContain(
      'Keep this page open while uploading.',
    )
    release()
    await flushPromises()
    expect(sendThumbnail).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="editor-upload-keep-open"]').exists()).toBe(false)
  })

  it('a dropped connection keeps the file: Resume sends it again', async () => {
    vi.mocked(uploadAdVersion)
      .mockRejectedValueOnce(new FootageUploadError('storage', 'dropped', 'U1'))
      .mockResolvedValueOnce({
        id: 'VNEW',
        ad: 'AD2',
        status: 'uploaded',
        number: 1,
        bytes: 100,
        container: 'mp4',
      })
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    await pick(wrapper, 'AD2')
    expect(wrapper.find('[data-test="ad-error-AD2"]').text()).toContain('The connection dropped')
    await wrapper.find('[data-test="ad-resume-AD2"]').trigger('click')
    await flushPromises()
    expect(uploadAdVersion).toHaveBeenCalledTimes(2)
    const [first, second] = vi.mocked(uploadAdVersion).mock.calls
    expect(second?.[3]).toBe(first?.[3])
    expect(wrapper.find('[data-test="ad-resume-AD2"]').exists()).toBe(false)
  })

  it('Submit: disabled with the reason while an ad has no version', async () => {
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-upload-submit"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('[data-test="editor-upload-submit-why"]').text()).toBe(
      'Every ad needs a version first. Still missing: Ad 2, Ad 3.',
    )
  })

  it('Submit: enabled when every ad has a version; after submit the page is read only, "In review"', async () => {
    vi.mocked(editingApi.ads).mockResolvedValue(full())
    const sent = full()
    vi.mocked(editingApi.submit).mockResolvedValue({
      ...sent,
      job: { ...sent.job, state: 'in_review' },
      can: { upload: false, submit: false, release: false },
    })
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    const button = wrapper.find('[data-test="editor-upload-submit"]')
    expect(button.attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[data-test="editor-upload-submit-why"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="ad-new-version-AD1"]').exists()).toBe(true)
    await button.trigger('click')
    await flushPromises()
    confirmSend()
    await flushPromises()
    expect(editingApi.submit).toHaveBeenCalledWith('AGENCY', '01JOB00000000000000000000A')
    expect(wrapper.find('[data-test="editor-upload-in-review"]').text()).toContain(
      'Sent for review',
    )
    expect(wrapper.find('[data-test="editor-upload-submit"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="ad-new-version-AD1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="ad-drop-AD1"]').exists()).toBe(false)
  })

  it('a job already in review: no upload, no Submit, the "In review" line (the upload lock)', async () => {
    const p = full()
    vi.mocked(editingApi.ads).mockResolvedValue({
      ...p,
      job: { ...p.job, state: 'in_review' },
      ads: [...p.ads, adRow({ id: 'AD9', position: 3 })],
      can: { upload: false, submit: false, release: false },
    })
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-upload-in-review"]').text()).toContain('In review')
    expect(wrapper.find('[data-test="editor-upload-submit"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="ad-new-version-AD1"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="ad-drop-AD9"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="ad-input-AD9"]').exists()).toBe(false)
  })

  it('a refused submit shows our sentence and reloads', async () => {
    vi.mocked(editingApi.ads).mockResolvedValue(full())
    vi.mocked(editingApi.submit).mockRejectedValue(apiError('editing.ads_missing', 422))
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    await wrapper.find('[data-test="editor-upload-submit"]').trigger('click')
    await flushPromises()
    confirmSend()
    await flushPromises()
    expect(wrapper.find('[data-test="editor-upload-error-line"]').text()).toBe(
      'Every ad needs a version before the job can be sent for review.',
    )
    expect(editingApi.ads).toHaveBeenCalledTimes(2)
  })

  it('a changed hook and a retired ad are shown plainly', async () => {
    const p = full()
    vi.mocked(editingApi.ads).mockResolvedValue({
      ...p,
      ads: [{ ...p.ads[0]!, changed_since_upload: true }, p.ads[1]!],
      retired_ads: [
        {
          id: 'ADR',
          position: 3,
          code: 'C',
          retired_at: '2026-10-16T09:00:00Z',
          versions: [adVersion({ id: 'VR' })],
        },
      ],
    })
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    expect(wrapper.find('[data-test="ad-changed-AD1"]').text()).toContain(
      "The hook's words changed",
    )
    expect(wrapper.find('[data-test="ad-changed-AD2"]').exists()).toBe(false)
    const retired = wrapper.find('[data-test="editor-upload-retired-ADR"]')
    expect(retired.text()).toContain('Hook C')
    expect(retired.text()).toContain('V1')
  })

  it("not this editor's job: no upload, the sentence", async () => {
    vi.mocked(editingApi.ads).mockResolvedValue(
      adsPage({ can: { upload: false, submit: false, release: false } }),
    )
    const { wrapper } = await mountEditing(EditorUploadPage, { path: PATH })
    expect(wrapper.find('[data-test="editor-upload-not-yours"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="ad-input-AD2"]').exists()).toBe(false)
  })
})
