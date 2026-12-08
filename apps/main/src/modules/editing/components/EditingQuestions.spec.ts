/**
 * PL-7.1 walk fix A4 — the job's questions in the strategy and script steps' own comments panel (`CommentsBox`). The cases of the old
 * `EditingThread` spec, carried over: oldest first, a gone author reads "A former team member", a removed message keeps its place with
 * no text, only my own live message can be removed, a failed send keeps the request id (no second message), a success takes a new one,
 * read-only shows the messages and no composer. And the panel's own: closed it is one button with the number of questions; it opens and
 * closes; no Reply, nothing to resolve, no "Visible to the client"; the composer holds the API's 2000.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { EditingMessage } from '@catalyst/api-client'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { messages: vi.fn(), postMessage: vi.fn(), removeMessage: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { apiError, mountEditing } from '@/modules/editing/editingTestKit'
import EditingQuestions from './EditingQuestions.vue'

function msg(over: Partial<EditingMessage> = {}): EditingMessage {
  return {
    id: 'M1',
    body: 'Which logo?',
    removed: false,
    author: { id: 'ED', name: 'Marco Silva', is_editor: true },
    mine: true,
    edited_at: null,
    created_at: '2026-10-14T09:00:00Z',
    ...over,
  }
}

type Wrapper = Awaited<ReturnType<typeof mountEditing>>['wrapper']

async function open(wrapper: Wrapper): Promise<void> {
  await wrapper.find('[data-test="cv-comments-toggle"]').trigger('click')
  await flushPromises()
}
function threadText(wrapper: Wrapper, id: string): string {
  return wrapper.find(`[data-thread="${id}"]`).text()
}
async function type(wrapper: Wrapper, text: string): Promise<void> {
  await wrapper.find('[data-test="cv-composer-input"]').setValue(text)
}

describe('EditingQuestions (the comments panel)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.messages).mockResolvedValue([])
  })

  it('closed: one button with the number of questions; it opens and closes', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg({ id: 'M1' }), msg({ id: 'M2' })])
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    expect(wrapper.find('[data-test="cv-comments-toggle"]').text()).toContain('Questions')
    expect(wrapper.find('[data-test="cv-comments-count"]').text()).toBe('2')
    expect(wrapper.find('[data-test="cv-comments-body"]').exists()).toBe(false)
    await open(wrapper)
    expect(wrapper.find('[data-test="cv-comments-body"]').exists()).toBe(true)
    await open(wrapper)
    expect(wrapper.find('[data-test="cv-comments-body"]').exists()).toBe(false)
  })

  it('shows the empty sentence and the composer', async () => {
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    expect(wrapper.find('[data-test="cv-comments-count"]').text()).toBe('0')
    await open(wrapper)
    expect(wrapper.find('[data-test="cv-comments-none"]').text()).toBe('No questions yet.')
    expect(wrapper.find('[data-test="cv-composer-input"]').exists()).toBe(true)
  })

  it('names a gone author "A former team member" and keeps a removed message without its text, oldest first', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([
      msg({ id: 'M1', author: null, mine: false, body: 'old text' }),
      msg({ id: 'M2', body: null, removed: true }),
      msg({
        id: 'M3',
        author: { id: 'A', name: 'Ada Agent', is_editor: false },
        mine: false,
        body: 'The dark one.',
      }),
    ])
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    expect(threadText(wrapper, 'M1')).toContain('A former team member')
    expect(threadText(wrapper, 'M2')).toContain('Message removed')
    expect(threadText(wrapper, 'M2')).not.toContain('Which logo?')
    expect(threadText(wrapper, 'M3')).toContain('Ada Agent')
    expect(threadText(wrapper, 'M3')).toContain('The dark one.')
    const order = wrapper.findAll('[data-test="cv-thread"]').map((n) => n.attributes('data-thread'))
    expect(order).toEqual(['M1', 'M2', 'M3'])
    // The count leaves the removed message out.
    expect(wrapper.find('[data-test="cv-comments-count"]').text()).toBe('2')
  })

  it('no Reply, nothing to resolve, no edit and no "Visible to the client" label (a team thread)', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg({ id: 'M1' })])
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    // Positive control: the thread is drawn.
    expect(wrapper.find('[data-thread="M1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="cv-thread-reply"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="cv-thread-resolve"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="cv-comment-edit"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="cv-comments-visible"]').exists()).toBe(false)
  })

  it('only my own live message has Delete, and it uses the job’s own remove call', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([
      msg({ id: 'M1' }),
      msg({ id: 'M2', mine: false }),
    ])
    vi.mocked(editingApi.removeMessage).mockResolvedValue(undefined)
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    expect(wrapper.find('[data-thread="M1"] [data-test="cv-comment-delete"]').exists()).toBe(true)
    expect(wrapper.find('[data-thread="M2"] [data-test="cv-comment-delete"]').exists()).toBe(false)
    await wrapper.find('[data-thread="M1"] [data-test="cv-comment-delete"]').trigger('click')
    await wrapper.find('[data-thread="M1"] [data-test="cv-delete-yes"]').trigger('click')
    await flushPromises()
    expect(editingApi.removeMessage).toHaveBeenCalledWith('AGENCY', 'JOB', 'M1')
  })

  it('a failed send keeps the request id, so the retry cannot make a second message', async () => {
    vi.mocked(editingApi.postMessage)
      .mockRejectedValueOnce(apiError('http.unknown_error', 500))
      .mockResolvedValueOnce(msg({ id: 'NEW', body: 'Hello' }))
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    await type(wrapper, 'Hello')
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-test="cv-comments-error"]').exists()).toBe(true)
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).toBe(calls[1]?.[3])
    expect(wrapper.find('[data-thread="NEW"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="cv-comments-count"]').text()).toBe('1')
  })

  it('a send that never got an answer (the network) also keeps the request id', async () => {
    vi.mocked(editingApi.postMessage)
      .mockRejectedValueOnce(new TypeError('Failed to fetch'))
      .mockResolvedValueOnce(msg({ id: 'NEW', body: 'Hello' }))
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    await type(wrapper, 'Hello')
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).toBe(calls[1]?.[3])
  })

  it('after a success the next message gets a new request id', async () => {
    vi.mocked(editingApi.postMessage)
      .mockResolvedValueOnce(msg({ id: 'A1', body: 'one' }))
      .mockResolvedValueOnce(msg({ id: 'A2', body: 'two' }))
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    await type(wrapper, 'one')
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    await type(wrapper, 'two')
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).not.toBe(calls[1]?.[3])
  })

  it('the composer holds the API’s limit of 2000, not the comments’ 4000', async () => {
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    expect(wrapper.find('[data-test="cv-composer-input"]').attributes('maxlength')).toBe('2000')
    expect(wrapper.find('[data-test="cv-composer-counter"]').text()).toBe('0 / 2000')
  })

  it('read-only shows the messages and no composer and no Delete (staff)', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg()])
    const { wrapper } = await mountEditing(EditingQuestions, {
      props: { jobId: 'JOB', readOnly: true },
    })
    await open(wrapper)
    expect(wrapper.find('[data-thread="M1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="cv-composer-input"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="cv-comment-delete"]').exists()).toBe(false)
  })

  it('a refusal that the job is no longer this person’s (403) tells the host to read the job again', async () => {
    vi.mocked(editingApi.postMessage).mockRejectedValueOnce(apiError('editing.not_your_job', 403))
    const { wrapper } = await mountEditing(EditingQuestions, { props: { jobId: 'JOB' } })
    await open(wrapper)
    await type(wrapper, 'Hello')
    await wrapper.find('[data-test="cv-composer"]').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('gone')).toHaveLength(1)
  })
})
