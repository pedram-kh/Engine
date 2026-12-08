/**
 * PL-7.1 (P10) — the questions thread: oldest first, a gone author reads "A former team member", a removed message keeps its place
 * with no text, a double Send makes one message (the request id is kept until the post succeeds), and read-only shows no form.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { EditingMessage } from '@catalyst/api-client'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { messages: vi.fn(), postMessage: vi.fn(), removeMessage: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { apiError, mountEditing } from '@/modules/editing/editingTestKit'
import EditingThread from './EditingThread.vue'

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

const PROPS = { jobId: 'JOB', canPost: true }

describe('EditingThread', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.messages).mockResolvedValue([])
  })

  it('shows the empty sentence and the form', async () => {
    const { wrapper } = await mountEditing(EditingThread, { props: PROPS })
    expect(wrapper.find('[data-test="editing-thread-empty"]').text()).toBe('No questions yet.')
    expect(wrapper.find('[data-test="editing-thread-input"]').exists()).toBe(true)
  })

  it('names a gone author "A former team member" and keeps a removed message without its text', async () => {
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
    const { wrapper } = await mountEditing(EditingThread, { props: PROPS })
    expect(wrapper.find('[data-test="editing-message-M1"]').text()).toContain(
      'A former team member',
    )
    expect(wrapper.find('[data-test="editing-message-M2"]').text()).toContain('Message removed')
    expect(wrapper.find('[data-test="editing-message-M3"]').text()).toContain('Ada Agent')
    expect(wrapper.find('[data-test="editing-message-M3"]').text()).toContain('The dark one.')
  })

  it('only my own live message has Remove', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([
      msg({ id: 'M1' }),
      msg({ id: 'M2', mine: false }),
    ])
    const { wrapper } = await mountEditing(EditingThread, { props: PROPS })
    expect(wrapper.find('[data-test="editing-message-remove-M1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="editing-message-remove-M2"]').exists()).toBe(false)
  })

  it('a failed send keeps the request id, so the retry cannot make a second message', async () => {
    vi.mocked(editingApi.postMessage)
      .mockRejectedValueOnce(apiError('http.unknown_error', 500))
      .mockResolvedValueOnce(msg({ id: 'NEW', body: 'Hello' }))
    const { wrapper } = await mountEditing(EditingThread, { props: PROPS })
    await wrapper.find('[data-test="editing-thread-input"] textarea').setValue('Hello')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-test="editing-thread-error"]').exists()).toBe(true)
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).toBe(calls[1]?.[3])
    expect(wrapper.find('[data-test="editing-message-NEW"]').exists()).toBe(true)
  })

  it('after a success the next message gets a new request id', async () => {
    vi.mocked(editingApi.postMessage)
      .mockResolvedValueOnce(msg({ id: 'A1', body: 'one' }))
      .mockResolvedValueOnce(msg({ id: 'A2', body: 'two' }))
    const { wrapper } = await mountEditing(EditingThread, { props: PROPS })
    await wrapper.find('[data-test="editing-thread-input"] textarea').setValue('one')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    await wrapper.find('[data-test="editing-thread-input"] textarea').setValue('two')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls[0]?.[3]).not.toBe(calls[1]?.[3])
  })

  it('read-only shows the messages and no form (staff)', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg()])
    const { wrapper } = await mountEditing(EditingThread, { props: { ...PROPS, readOnly: true } })
    expect(wrapper.find('[data-test="editing-message-M1"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="editing-thread-input"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="editing-message-remove-M1"]').exists()).toBe(false)
  })
})
