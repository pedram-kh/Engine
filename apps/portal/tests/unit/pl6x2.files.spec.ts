import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

vi.mock('@/api/portalApi', async () => {
  const actual = await vi.importActual<typeof import('@/api/portalApi')>('@/api/portalApi')
  return {
    ...actual,
    portalApi: { requestCode: vi.fn(), verifyCode: vi.fn(), me: vi.fn(), signOut: vi.fn() },
    loadWaves: vi.fn(async () => []),
    portalViewApi: vi.fn(() => ({ header: vi.fn(async () => null) })),
  }
})
vi.mock('@/api/filesApi', () => ({
  filesApi: {
    load: vi.fn(),
    start: vi.fn(),
    resume: vi.fn(),
    signParts: vi.fn(),
    complete: vi.fn(),
    abort: vi.fn(),
    remove: vi.fn(),
    download: vi.fn(),
  },
}))
vi.mock('@/questionnaire/upload', async () => {
  const actual =
    await vi.importActual<typeof import('@/questionnaire/upload')>('@/questionnaire/upload')
  return { ...actual, uploadWith: vi.fn() }
})

import { filesApi, type ClientFile, type PortalFiles } from '@/api/filesApi'
import { QuestionnaireError } from '@/api/questionnaireApi'
import { i18n } from '@/i18n'
import FilesPage from '@/pages/FilesPage.vue'
import { forgetUpload, UploadRefused, uploadWith } from '@/questionnaire/upload'
import { session } from '@/stores/session'
import { resetWaves } from '@/stores/waves'

const KEY = 'abcdefghjkmnpqrs'
const PERSON = {
  id: 'p1',
  name: 'Ana Client',
  email: 'ana@client.example.test',
  brandName: 'Acme',
  portalKey: KEY,
}
const file = (over: Partial<ClientFile> = {}): ClientFile => ({
  id: 'f1',
  name: 'brief.pdf',
  size_bytes: 2_500_000,
  type: 'other',
  uploaded_by: 'Ana Client',
  former_contact: false,
  you: true,
  can_remove: true,
  note: null,
  added_at: '2026-12-01T10:00:00+00:00',
  ...over,
})
const data = (over: Partial<PortalFiles> = {}): PortalFiles => ({
  files: [],
  requests: [],
  fulfilled: [],
  max_bytes: 314572800,
  ...over,
})

async function mountFiles(query: Record<string, string> = {}) {
  const page = { template: '<div />' }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/b/:key', name: 'sign-in', component: page },
      { path: '/b/:key/home', name: 'home', component: page },
      { path: '/b/:key/team', name: 'team', component: page },
      { path: '/b/:key/files', name: 'files', component: page },
      { path: '/b/:key/w/:wave', name: 'wave', component: page },
      { path: '/:pathMatch(.*)*', name: 'unavailable', component: page },
    ],
  })
  await router.push({ name: 'files', params: { key: KEY }, query })
  await router.isReady()
  const w = mount(FilesPage, {
    global: { plugins: [i18n, router, createVuetify({ components, directives })] },
    attachTo: document.body,
  })
  await flushPromises()
  return { w, router }
}

function pick(w: ReturnType<typeof mount>, files: File[]) {
  const input = w.get('[data-test="files-input"]').element as HTMLInputElement
  Object.defineProperty(input, 'files', { value: files, configurable: true })
  return w.get('[data-test="files-input"]').trigger('change')
}

beforeEach(() => {
  vi.clearAllMocks()
  resetWaves()
  window.localStorage.clear()
  session.person = { ...PERSON }
  session.onboarding = true
})

describe('PL-6X.2 Files page', () => {
  it('lists name, size, uploader and date; a former contact is said in words; only the uploader gets Remove', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({
        files: [
          file(),
          file({
            id: 'f2',
            name: 'logo.png',
            uploaded_by: null,
            former_contact: true,
            you: false,
            can_remove: false,
          }),
          file({
            id: 'f3',
            name: 'mine-not.pdf',
            uploaded_by: 'Ben Client',
            you: false,
            can_remove: false,
          }),
        ],
      }),
    )
    const { w } = await mountFiles()
    expect(w.get('[data-test="files-file-f1"]').text()).toContain('brief.pdf')
    expect(w.get('[data-test="files-file-f1"]').text()).toContain('2.4 MB')
    expect(w.get('[data-test="files-file-f1"]').text()).toContain('Ana Client')
    expect(w.get('[data-test="files-file-f2"]').text()).toContain('a former client contact')
    expect(w.get('[data-test="files-file-f3"]').text()).toContain('Ben Client')
    expect(w.find('[data-test="files-remove-f1"]').exists()).toBe(true)
    expect(w.find('[data-test="files-remove-f2"]').exists()).toBe(false)
    expect(w.find('[data-test="files-remove-f3"]').exists()).toBe(false)
    expect(w.find('[data-test="files-download-f3"]').exists()).toBe(true)
    w.unmount()
  })

  it('says the limit and the waiting rule, and shows open requests on top with "Upload for this request"', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({
        requests: [{ id: 'r1', title: 'Brand guidelines', requested_at: '2026-12-02T10:00:00Z' }],
      }),
    )
    const { w } = await mountFiles({ request: 'r1' })
    expect(w.get('[data-test="files-uploader"]').text()).toContain('300 MB')
    expect(w.get('[data-test="files-uploader"]').text()).toContain(
      'Keep this page open while uploading.',
    )
    const ask = w.get('[data-test="files-requests"]')
    expect(ask.text()).toContain('Brand guidelines')
    expect(ask.text()).toContain('Upload for this request')
    expect(w.get('[data-test="files-request-r1"]').classes()).toContain('files__row--chosen')
    // The requests card sits above the uploader and the list.
    const order = w.findAll('section').map((s) => s.attributes('data-test'))
    expect(order).toEqual(['files-requests', 'files-uploader', 'files-list']) // no fulfilled group when nothing was answered
    w.unmount()
  })

  it('A2: three clearly named sections; with no open request the request box is not drawn', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({ requests: [{ id: 'r1', title: 'Guidelines', requested_at: '2026-12-02T10:00:00Z' }] }),
    )
    const first = await mountFiles()
    expect(first.w.get('[data-test="files-requests-title"]').text()).toBe(
      'Requested by your agency',
    )
    expect(first.w.get('[data-test="files-requests-line"]').text()).toBe(
      'Your agency is waiting for these files.',
    )
    expect(first.w.get('[data-test="files-uploader-title"]').text()).toBe('Send other files')
    expect(first.w.get('[data-test="files-uploader-line"]').text()).toBe(
      'Anything else you want your agency to have.',
    )
    // the types and the size text follow, as before
    expect(first.w.get('[data-test="files-uploader"]').text()).toContain('300 MB')
    expect(first.w.get('[data-test="files-list-title"]').text()).toBe('Sent files')
    first.w.unmount()
    vi.mocked(filesApi.load).mockResolvedValue(data())
    const none = await mountFiles()
    expect(none.w.find('[data-test="files-requests"]').exists()).toBe(false)
    expect(none.w.text()).not.toContain('Requested by your agency')
    expect(none.w.get('[data-test="files-uploader-title"]').text()).toBe('Send other files')
    none.w.unmount()
  })

  it('A3: the optional note is counted, trimmed, limited to 500, and goes with every file chosen in one go; the other box has its own note', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({ requests: [{ id: 'r1', title: 'Guidelines', requested_at: '2026-12-02T10:00:00Z' }] }),
    )
    vi.mocked(uploadWith).mockImplementation(async (_m, backend) => {
      await backend.complete('u')
      return { file: file() }
    })
    vi.mocked(filesApi.complete).mockResolvedValue({ file: file() })
    const { w } = await mountFiles()
    const other = w.get('[data-test="files-note-other"]')
    expect(w.get('label:has([data-test="files-note-other"]) span').text()).toBe(
      'Add a note for your agency',
    )
    expect(other.attributes('maxlength')).toBe('500')
    await other.setValue('  Use the blue logo.  ')
    expect(w.get('[data-test="files-note-other-count"]').text()).toBe('22 / 500')
    await pick(w, [new File(['x'], 'a.pdf'), new File(['y'], 'b.pdf')])
    await flushPromises()
    // the one note is stored on each file, trimmed; the box is empty again
    expect(filesApi.complete).toHaveBeenCalledTimes(2)
    expect(vi.mocked(filesApi.complete).mock.calls.map((c) => c[1])).toEqual([
      'Use the blue logo.',
      'Use the blue logo.',
    ])
    expect((other.element as HTMLTextAreaElement).value).toBe('')
    // the request box keeps its own note and does not borrow the other one
    const input = w.get('[data-test="files-input"]').element as HTMLInputElement
    vi.spyOn(input, 'click').mockImplementation(() => undefined)
    await w.get('[data-test="files-note-request"]').setValue('For the launch')
    await w.get('[data-test="files-request-upload-r1"]').trigger('click')
    await pick(w, [new File(['z'], 'c.pdf')])
    await flushPromises()
    expect(vi.mocked(filesApi.complete).mock.calls[2]?.[1]).toBe('For the launch')
    // no note typed: none is sent
    await pick(w, [new File(['q'], 'd.pdf')])
    await flushPromises()
    expect(vi.mocked(filesApi.complete).mock.calls[3]?.[1]).toBeNull()
    w.unmount()
  })

  it('A3: the note shows under the file as plain text (never as markup)', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({
        files: [file({ id: 'f1', note: '<b>bold</b> use the blue logo' }), file({ id: 'f2' })],
      }),
    )
    const { w } = await mountFiles()
    const note = w.get('[data-test="files-file-note-f1"]')
    expect(note.text()).toBe('<b>bold</b> use the blue logo')
    expect(note.find('b').exists()).toBe(false)
    expect(w.find('[data-test="files-file-note-f2"]').exists()).toBe(false)
    w.unmount()
  })

  it('A4: "Upload for this request" takes several files at once, every one for the request, and the page offers the multiple picker', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({ requests: [{ id: 'r1', title: 'Guidelines', requested_at: '2026-12-02T10:00:00Z' }] }),
    )
    vi.mocked(filesApi.start).mockResolvedValue({
      upload: 'u1',
      part_bytes: 16,
      part_count: 1,
      max_bytes: 1,
    })
    vi.mocked(uploadWith).mockImplementation(async (_m, backend, f) => {
      await backend.start(f)
      return { file: file() }
    })
    const { w } = await mountFiles()
    expect(w.get('[data-test="files-input"]').attributes('multiple')).toBeDefined()
    const input = w.get('[data-test="files-input"]').element as HTMLInputElement
    vi.spyOn(input, 'click').mockImplementation(() => undefined)
    await w.get('[data-test="files-request-upload-r1"]').trigger('click')
    await pick(w, [
      new File(['a'], 'a.pdf', { type: 'application/pdf' }),
      new File(['bb'], 'b.pdf', { type: 'application/pdf' }),
      new File(['ccc'], 'c.pdf', { type: 'application/pdf' }),
    ])
    await flushPromises()
    expect(vi.mocked(filesApi.start).mock.calls.map((c) => [c[0], c[3]])).toEqual([
      ['a.pdf', 'r1'],
      ['b.pdf', 'r1'],
      ['c.pdf', 'r1'],
    ])
    w.unmount()
  })

  it('A4: a fulfilled request sits in a "Fulfilled" group with "Add another file" (its own note box); with none fulfilled the group is not drawn', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({
        fulfilled: [
          {
            id: 'r9',
            title: 'Brand guidelines',
            requested_at: '2026-12-01T10:00:00Z',
            fulfilled_at: '2026-12-03T10:00:00Z',
          },
        ],
      }),
    )
    vi.mocked(filesApi.start).mockResolvedValue({
      upload: 'u1',
      part_bytes: 16,
      part_count: 1,
      max_bytes: 1,
    })
    vi.mocked(uploadWith).mockImplementation(async (_m, backend, f) => {
      await backend.start(f)
      await backend.complete('u1')
      return { file: file() }
    })
    vi.mocked(filesApi.complete).mockResolvedValue({ file: file() })
    const { w } = await mountFiles()
    expect(w.find('[data-test="files-requests"]').exists()).toBe(false)
    const group = w.get('[data-test="files-fulfilled"]')
    expect(group.get('[data-test="files-fulfilled-title"]').text()).toBe('Fulfilled')
    expect(group.get('[data-test="files-fulfilled-r9"]').text()).toContain('Brand guidelines')
    expect(group.get('[data-test="files-fulfilled-r9"]').text()).toContain('Fulfilled on')
    expect(group.get('[data-test="files-fulfilled-add-r9"]').text()).toBe('Add another file')
    const input = w.get('[data-test="files-input"]').element as HTMLInputElement
    vi.spyOn(input, 'click').mockImplementation(() => undefined)
    await group.get('[data-test="files-note-fulfilled"]').setValue('One more')
    await group.get('[data-test="files-fulfilled-add-r9"]').trigger('click')
    await pick(w, [new File(['x'], 'more.pdf', { type: 'application/pdf' })])
    await flushPromises()
    expect(filesApi.start).toHaveBeenLastCalledWith('more.pdf', 1, 'application/pdf', 'r9')
    expect(vi.mocked(filesApi.complete).mock.calls[0]?.[1]).toBe('One more')
    w.unmount()
    vi.mocked(filesApi.load).mockResolvedValue(data())
    const none = await mountFiles()
    expect(none.w.find('[data-test="files-fulfilled"]').exists()).toBe(false)
    none.w.unmount()
  })

  it('an upload for a request sends the request id; one from the main button sends none', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(
      data({ requests: [{ id: 'r1', title: 'Guidelines', requested_at: '2026-12-02T10:00:00Z' }] }),
    )
    vi.mocked(filesApi.start).mockResolvedValue({
      upload: 'u1',
      part_bytes: 16,
      part_count: 1,
      max_bytes: 1,
    })
    vi.mocked(uploadWith).mockImplementation(async (_m, backend, f) => {
      await backend.start(f)
      return { file: file() }
    })
    const { w } = await mountFiles()
    const input = w.get('[data-test="files-input"]').element as HTMLInputElement
    vi.spyOn(input, 'click').mockImplementation(() => undefined)
    await w.get('[data-test="files-request-upload-r1"]').trigger('click')
    await pick(w, [new File(['x'], 'a.pdf', { type: 'application/pdf' })])
    await flushPromises()
    expect(filesApi.start).toHaveBeenLastCalledWith('a.pdf', 1, 'application/pdf', 'r1')
    await w.get('[data-test="files-upload"]').trigger('click')
    await pick(w, [new File(['yy'], 'b.pdf', { type: 'application/pdf' })])
    await flushPromises()
    expect(filesApi.start).toHaveBeenLastCalledWith('b.pdf', 2, 'application/pdf', null)
    w.unmount()
  })

  it.each([
    ['tooLarge', 'That file is bigger than 300 MB.'],
    ['empty', 'That file is empty.'],
    ['type', 'That kind of file is not accepted.'],
    ['limit', 'This brand has reached the most files it can hold. Ask your agency.'],
    ['tooMany', 'Finish or cancel an upload before you start another.'],
    ['closed', 'That request is no longer open.'],
    ['storage', 'The file could not be sent. Check your connection and try again.'],
    [
      'blocked',
      'The file could not be sent to our storage. This is not your connection. Tell your agency.',
    ],
  ] as const)('a refusal "%s" is said in plain words', async (reason, words) => {
    vi.mocked(filesApi.load).mockResolvedValue(data())
    vi.mocked(uploadWith).mockRejectedValue(new UploadRefused(reason))
    const { w } = await mountFiles()
    await pick(w, [new File(['x'], 'a.pdf')])
    await flushPromises()
    expect(w.get('[data-test="files-refusal-1"]').text()).toBe(words)
    w.unmount()
  })

  it('a failed upload can be retried (the same bytes continue) and a closed request keeps the file with a note', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(data())
    vi.mocked(uploadWith)
      .mockRejectedValueOnce(new UploadRefused('storage'))
      .mockResolvedValueOnce({ file: file(), request_closed: true })
    const { w } = await mountFiles()
    await pick(w, [new File(['x'], 'a.pdf')])
    await flushPromises()
    await w.get('[data-test="files-retry-1"]').trigger('click')
    await flushPromises()
    expect(uploadWith).toHaveBeenCalledTimes(2)
    expect(w.get('[data-test="files-note"]').text()).toContain('your file was kept')
    expect(w.find('[data-test="files-sending-1"]').exists()).toBe(false)
    w.unmount()
  })

  it('remove asks first, then removes; download opens the short link in this tab', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(data({ files: [file()] }))
    vi.mocked(filesApi.remove).mockResolvedValue({})
    vi.mocked(filesApi.download).mockResolvedValue({
      url: 'https://store.example.test/x',
      expires_in: 300,
    })
    const assign = vi.fn()
    Object.defineProperty(window, 'location', {
      value: { ...window.location, assign },
      configurable: true,
    })
    const { w } = await mountFiles()
    await w.get('[data-test="files-download-f1"]').trigger('click')
    await flushPromises()
    expect(assign).toHaveBeenCalledWith('https://store.example.test/x')
    await w.get('[data-test="files-remove-f1"]').trigger('click')
    expect(filesApi.remove).not.toHaveBeenCalled()
    await w.get('[data-test="files-remove-yes-f1"]').trigger('click')
    await flushPromises()
    expect(filesApi.remove).toHaveBeenCalledWith('f1')
    w.unmount()
  })

  it('has no delete, rename or menu for anyone else, and an empty brand says so', async () => {
    vi.mocked(filesApi.load).mockResolvedValue(data())
    const { w } = await mountFiles()
    expect(w.get('[data-test="files-empty"]').text()).toBe('No files yet.')
    expect(w.html()).not.toMatch(/mdi-dots|rename/i)
    w.unmount()
  })

  it('a 404 (flag off, or not this person) is the neutral page; a 401 is the sign-in page; an error offers Retry', async () => {
    vi.mocked(filesApi.load).mockRejectedValueOnce(new QuestionnaireError(404, null))
    let r = await mountFiles()
    await vi.waitFor(() => expect(r.router.currentRoute.value.name).toBe('unavailable'))
    expect(session.onboarding).toBe(false)
    r.w.unmount()
    session.onboarding = true
    vi.mocked(filesApi.load).mockRejectedValueOnce(new QuestionnaireError(401, null))
    r = await mountFiles()
    await vi.waitFor(() => expect(r.router.currentRoute.value.name).toBe('sign-in'))
    r.w.unmount()
    session.person = { ...PERSON }
    vi.mocked(filesApi.load).mockRejectedValueOnce(new QuestionnaireError(500, null))
    r = await mountFiles()
    expect(r.w.find('[data-test="files-error"]').exists()).toBe(true)
    vi.mocked(filesApi.load).mockResolvedValue(data())
    await r.w.get('[data-test="files-retry"]').trigger('click')
    await flushPromises()
    expect(r.w.find('[data-test="files-list"]').exists()).toBe(true)
    r.w.unmount()
  })
})

describe('PL-6X.2 the shared upload code (no third uploader)', () => {
  it('resumes: parts the store already holds are not sent again, and the upload is completed once', async () => {
    const real =
      await vi.importActual<typeof import('@/questionnaire/upload')>('@/questionnaire/upload')
    forgetUpload('files.-.4.a.pdf')
    const parts: number[] = []
    const backend = {
      start: vi.fn(async () => ({ upload: 'u1', part_bytes: 2, part_count: 2, max_bytes: 1 })),
      resume: vi.fn(async () => ({ upload: 'u1', status: 'uploading', parts: [1] })),
      signParts: vi.fn(async (_u: string, n: number[]) => ({
        parts: n.map((number) => ({
          number,
          url: `https://store.example.test/${number}`,
          bytes: 2,
        })),
      })),
      complete: vi.fn(async () => 'done'),
    }
    const put = vi.fn(async (url: string) => {
      parts.push(Number(url.split('/').pop()))
    })
    const f = new File(['abcd'], 'a.pdf', { type: 'application/pdf' })
    // First run: dropped after part 1 (the second part fails three times).
    put.mockImplementationOnce(async (url: string) => {
      parts.push(Number(url.split('/').pop()))
    })
    put.mockRejectedValueOnce(new Error('part'))
    put.mockRejectedValueOnce(new Error('part'))
    put.mockRejectedValueOnce(new Error('part'))
    await expect(
      real.uploadWith(
        'files.-.4.a.pdf',
        backend,
        f,
        () => undefined,
        new AbortController().signal,
        put,
      ),
    ).rejects.toMatchObject({ reason: 'storage' })
    expect(backend.start).toHaveBeenCalledTimes(1)
    parts.length = 0
    await real.uploadWith(
      'files.-.4.a.pdf',
      backend,
      f,
      () => undefined,
      new AbortController().signal,
      put,
    )
    expect(backend.start).toHaveBeenCalledTimes(1)
    expect(backend.resume).toHaveBeenCalledWith('u1')
    expect(parts).toEqual([2])
    expect(backend.complete).toHaveBeenCalledTimes(1)
  })

  it('refuses before any request: empty, over 300 MB, and a type that is not accepted', async () => {
    const real =
      await vi.importActual<typeof import('@/questionnaire/upload')>('@/questionnaire/upload')
    expect(real.precheck({ name: 'a.pdf', size: 0 })).toBe('empty')
    expect(real.precheck({ name: 'a.pdf', size: 300 * 1024 * 1024 + 1 })).toBe('tooLarge')
    expect(real.precheck({ name: 'a.exe', size: 5 })).toBe('type')
    expect(real.precheck({ name: 'a.pdf', size: 300 * 1024 * 1024 })).toBeNull()
  })

  it('maps the server\u2019s codes: three uploads at once, a request that closed, the file limit', async () => {
    const real =
      await vi.importActual<typeof import('@/questionnaire/upload')>('@/questionnaire/upload')
    const refuse = async (code: string) => {
      const backend = {
        start: vi.fn(async () => {
          throw new QuestionnaireError(422, code)
        }),
        resume: vi.fn(),
        signParts: vi.fn(),
        complete: vi.fn(),
      }
      return real
        .uploadWith(
          'files.test',
          backend,
          new File(['x'], 'a.pdf'),
          () => undefined,
          new AbortController().signal,
        )
        .catch((e: UploadRefused) => e.reason)
    }
    expect(await refuse('too_many_open_uploads')).toBe('tooMany')
    expect(await refuse('request_closed')).toBe('closed')
    expect(await refuse('file_limit_reached')).toBe('limit')
  })

  describe('staging walk B5: a blocked upload is not a bad connection', () => {
    const SIGNED = 'https://store.example.test/k?partNumber=1&X-Amz-Signature=abc123'
    async function send(put: (url: string) => Promise<void>) {
      const real =
        await vi.importActual<typeof import('@/questionnaire/upload')>('@/questionnaire/upload')
      forgetUpload('files.blocked')
      const backend = {
        start: vi.fn(async () => ({ upload: 'u9', part_bytes: 9, part_count: 1, max_bytes: 9 })),
        resume: vi.fn(),
        signParts: vi.fn(async () => ({ parts: [{ number: 1, url: SIGNED, bytes: 4 }] })),
        complete: vi.fn(async () => 'done'),
      }
      const tries = vi.fn(put)
      const error = await real
        .uploadWith(
          'files.blocked',
          backend,
          new File(['abcd'], 'a.pdf'),
          () => undefined,
          new AbortController().signal,
          tries,
        )
        .then(
          () => null,
          (e: UploadRefused) => e,
        )
      return { error, tries, PartRefused: real.PartRefused }
    }
    const violation = (rule: string) => {
      const e = new Event('securitypolicyviolation')
      Object.assign(e, { effectiveDirective: rule, blockedURI: SIGNED })
      document.dispatchEvent(e)
    }

    it('the security header stopped it: "blocked", told at the first try', async () => {
      const { error, tries } = await send(async () => {
        violation('connect-src')
        throw new Error('part')
      })
      expect(error?.reason).toBe('blocked')
      expect(tries).toHaveBeenCalledTimes(1)
    })

    it('the browser tells of the block only after the last try: still "blocked"', async () => {
      const { error } = await send(async () => {
        setTimeout(() => violation('connect-src'), 10)
        throw new Error('part')
      })
      expect(error?.reason).toBe('blocked')
    })

    it('the store answered and said no: "blocked", after its three tries', async () => {
      const real =
        await vi.importActual<typeof import('@/questionnaire/upload')>('@/questionnaire/upload')
      const { error, tries } = await send(async () => {
        throw new real.PartRefused()
      })
      expect(error?.reason).toBe('blocked')
      expect(tries).toHaveBeenCalledTimes(3)
    })

    it('no answer and no block, or a block of something else: the connection sentence stays', async () => {
      const { error } = await send(async () => {
        violation('img-src')
        throw new Error('part')
      })
      expect(error?.reason).toBe('storage')
    })

    it('the signed address is in no error and no log', async () => {
      const said: unknown[] = []
      const spies = (['log', 'info', 'warn', 'error', 'debug'] as const).map((k) =>
        vi.spyOn(console, k).mockImplementation((...a) => void said.push(...a)),
      )
      const { error } = await send(async () => {
        violation('connect-src')
        throw new Error(`could not reach ${SIGNED}`)
      })
      spies.forEach((x) => x.mockRestore())
      const cause = (error as { cause?: unknown } | null)?.cause
      const everything = [error?.message, error?.stack, String(cause), ...said.map(String)]
      expect(error?.message).toBe('upload refused: blocked')
      expect(everything.join(' ')).not.toMatch(/Signature|store\.example/)
    })
  })
})
