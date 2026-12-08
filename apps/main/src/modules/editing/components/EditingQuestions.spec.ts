/**
 * PL-7.2 walk fix B1 — the job's questions in the strategy steps' amber Notes panel (`NotesPanel`) and its expanded view
 * (`NotesSheet`). The panel's look: the title (no count, as "Notes"), the chip that says who shares the thread (never "Internal"), the
 * list, the input and its button, the expand control that opens the same thread in the tall side panel and closes it again.
 * The thread's behaviour, carried over unchanged from the PL-7.1 thread and A4: oldest first, a gone author reads "A former team
 * member", a removed message keeps its place with no text, only my own live message can be removed, a failed send keeps the
 * request id (no second message), a success takes a new one, read-only shows the messages and no composer, the API's 2000,
 * a 403 asks the host to read the job again.
 */
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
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

/** The expanded view is a navigation drawer: it needs a layout around it, as on the real pages. */
function host(props: Record<string, unknown>) {
  return defineComponent({
    emits: ['gone'],
    setup(_, { emit }) {
      return () =>
        h(VLayout, null, () =>
          h(EditingQuestions as never, { side: 'editor', ...props, onGone: () => emit('gone') }),
        )
    },
  })
}
async function mountQ(props: Record<string, unknown> = {}) {
  // The side panel is teleported to the app's root; the stub keeps it in the wrapper (the browser check covers the real place).
  const { wrapper } = await mountEditing(host({ jobId: 'JOB', ...props }), {
    stubs: { teleport: true },
  })
  return wrapper
}
type Wrapper = Awaited<ReturnType<typeof mountQ>>

const panel = '[data-test="questions-panel"]'
const sheet = '[data-test="questions-sheet"]'
async function type(wrapper: Wrapper, text: string, where = panel): Promise<void> {
  await wrapper.find(`${where} [data-test="editing-thread-input"] textarea`).setValue(text)
}
async function send(wrapper: Wrapper, where = panel): Promise<void> {
  await wrapper.find(`${where} form`).trigger('submit')
  await flushPromises()
}

describe('EditingQuestions (the strategy Notes panel)', () => {
  beforeEach(() => {
    // reset, not clear: a one-time answer one test did not use must not reach the next test.
    vi.resetAllMocks()
    vi.mocked(editingApi.messages).mockResolvedValue([])
  })

  it('is the amber Notes panel: the title (no count, as "Notes"), the note icon, the expand control and the thread inside', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg({ id: 'M1' }), msg({ id: 'M2' })])
    const w = await mountQ()
    const p = w.find(panel)
    expect(p.exists()).toBe(true)
    expect(p.classes()).toContain('notes-panel')
    expect(p.find('.notes-panel__title').text()).toBe('Questions')
    expect(p.find('.notes-panel__title .mdi-note-text-outline').exists()).toBe(true)
    expect(p.find('[data-test="notes-expand"]').exists()).toBe(true)
    expect(p.find('[data-test="editing-message-M1"]').exists()).toBe(true)
    expect(p.find('[data-test="editing-thread-input"]').exists()).toBe(true)
    expect(p.find('[data-test="editing-thread-send"]').text()).toBe('Send')
  })

  it('the chip says who shares the thread: the agency on the editor’s side, the editor on the agency’s side, never "Internal"', async () => {
    const editor = await mountQ({ side: 'editor' })
    expect(editor.find(`${panel} [data-test="notes-chip"]`).text()).toBe('Shared with the agency')
    expect(editor.find(`${panel} [data-test="notes-internal"]`).exists()).toBe(false)
    expect(editor.find(panel).text()).not.toContain('Internal')
    const agency = await mountQ({ side: 'agency' })
    expect(agency.find(`${panel} [data-test="notes-chip"]`).text()).toBe('Shared with the editor')
    expect(agency.find(panel).text()).not.toContain('Internal')
  })

  it('the expand control opens the same thread in the tall side panel, with the same chip and draft; its control closes it', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg({ id: 'M1' })])
    const w = await mountQ({ side: 'agency' })
    await type(w, 'half typed')
    expect(w.find(sheet).exists()).toBe(false)
    await w.find('[data-test="notes-expand"]').trigger('click')
    await flushPromises()
    expect(w.find(sheet).exists()).toBe(true)
    expect(w.find('[data-test="notes-sheet-chip"]').text()).toBe('Shared with the editor')
    expect(w.find('[data-test="notes-sheet-title"]').text()).toBe('Questions')
    expect(w.find(`${sheet} [data-test="editing-message-M1"]`).exists()).toBe(true)
    // One thread at a time: while the side panel is open the small panel keeps only its header.
    expect(w.find(`${panel} [data-test="editing-questions-thread"]`).exists()).toBe(false)
    const input = w.find(`${sheet} [data-test="editing-thread-input"] textarea`)
      .element as HTMLTextAreaElement
    expect(input.value).toBe('half typed')
    await w.find('[data-test="notes-sheet-toggle"]').trigger('click')
    await flushPromises()
    expect(w.find(sheet).exists()).toBe(false)
    expect(w.find(`${panel} [data-test="editing-questions-thread"]`).exists()).toBe(true)
  })

  it('Escape closes the side panel only: a listener further out (the Manage dialog) never sees the key', async () => {
    const outer = vi.fn()
    window.addEventListener('keydown', outer)
    try {
      const w = await mountQ({ side: 'agency' })
      await w.find('[data-test="notes-expand"]').trigger('click')
      await flushPromises()
      expect(w.find(sheet).exists()).toBe(true)
      window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', cancelable: true }))
      await flushPromises()
      expect(w.find(sheet).exists()).toBe(false)
      expect(outer).not.toHaveBeenCalled()
      // control: with the side panel closed, Escape is no longer taken and reaches the dialog
      window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', cancelable: true }))
      expect(outer).toHaveBeenCalledTimes(1)
    } finally {
      window.removeEventListener('keydown', outer)
    }
  })

  it('a message sent in the side panel is in the panel after it closes (the same thread)', async () => {
    vi.mocked(editingApi.postMessage).mockResolvedValueOnce(
      msg({ id: 'NEW', body: 'From the sheet' }),
    )
    const w = await mountQ()
    await w.find('[data-test="notes-expand"]').trigger('click')
    await flushPromises()
    await type(w, 'From the sheet', sheet)
    await send(w, sheet)
    expect(w.find(`${sheet} [data-test="editing-message-NEW"]`).text()).toContain('From the sheet')
    vi.mocked(editingApi.messages).mockResolvedValue([msg({ id: 'NEW', body: 'From the sheet' })])
    await w.find('[data-test="notes-sheet-toggle"]').trigger('click')
    await flushPromises()
    expect(w.find(`${panel} [data-test="editing-message-NEW"]`).text()).toContain('From the sheet')
  })

  it('shows the empty sentence and the composer', async () => {
    const w = await mountQ()
    expect(w.find('[data-test="questions-empty"]').text()).toBe('No questions yet.')
    expect(w.find('.notes-panel__title').text()).toBe('Questions')
    expect(w.find('[data-test="editing-thread-input"]').exists()).toBe(true)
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
    const w = await mountQ()
    expect(w.find('[data-test="editing-message-M1"]').text()).toContain('A former team member')
    expect(w.find('[data-test="editing-message-M2"]').text()).toContain('Message removed')
    expect(w.find('[data-test="editing-message-M2"]').text()).not.toContain('Which logo?')
    expect(w.find('[data-test="editing-message-M3"]').text()).toContain('Ada Agent')
    expect(w.find('[data-test="editing-message-M3"]').text()).toContain('The dark one.')
    const order = w
      .findAll('[data-test^="editing-message-M"]')
      .map((n) => n.attributes('data-test'))
    expect(order).toEqual(['editing-message-M1', 'editing-message-M2', 'editing-message-M3'])
  })

  it('only my own live message has Remove, and it uses the job’s own remove call', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([
      msg({ id: 'M1' }),
      msg({ id: 'M2', mine: false }),
      msg({ id: 'M3', removed: true, body: null }),
    ])
    vi.mocked(editingApi.removeMessage).mockResolvedValue(undefined)
    const w = await mountQ()
    expect(w.find('[data-test="editing-message-remove-M1"]').exists()).toBe(true)
    expect(w.find('[data-test="editing-message-remove-M2"]').exists()).toBe(false)
    expect(w.find('[data-test="editing-message-remove-M3"]').exists()).toBe(false)
    await w.find('[data-test="editing-message-remove-M1"]').trigger('click')
    await flushPromises()
    expect(editingApi.removeMessage).toHaveBeenCalledWith('AGENCY', 'JOB', 'M1')
    expect(w.find('[data-test="editing-message-M1"]').text()).toContain('Message removed')
  })

  it('a failed send keeps the request id, so the retry cannot make a second message', async () => {
    vi.mocked(editingApi.postMessage)
      .mockRejectedValueOnce(apiError('http.unknown_error', 500))
      .mockResolvedValueOnce(msg({ id: 'NEW', body: 'Hello' }))
    const w = await mountQ()
    await type(w, 'Hello')
    await send(w)
    expect(w.find('[data-test="editing-thread-input"]').text()).toContain('Something went wrong')
    await send(w)
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).toBe(calls[1]?.[3])
    expect(w.findAll('[data-test="editing-message-NEW"]')).toHaveLength(1)
  })

  it('a send that never got an answer (the network) also keeps the request id', async () => {
    vi.mocked(editingApi.postMessage)
      .mockRejectedValueOnce(new TypeError('Failed to fetch'))
      .mockResolvedValueOnce(msg({ id: 'NEW', body: 'Hello' }))
    const w = await mountQ()
    await type(w, 'Hello')
    await send(w)
    await send(w)
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).toBe(calls[1]?.[3])
  })

  it('after a success the next message gets a new request id', async () => {
    vi.mocked(editingApi.postMessage)
      .mockResolvedValueOnce(msg({ id: 'A1', body: 'one' }))
      .mockResolvedValueOnce(msg({ id: 'A2', body: 'two' }))
    const w = await mountQ()
    await type(w, 'one')
    await send(w)
    await type(w, 'two')
    await send(w)
    const calls = vi.mocked(editingApi.postMessage).mock.calls
    expect(calls).toHaveLength(2)
    expect(calls[0]?.[3]).not.toBe(calls[1]?.[3])
  })

  it('the composer holds the API’s limit of 2000', async () => {
    const w = await mountQ()
    expect(w.find('[data-test="editing-thread-input"] textarea').attributes('maxlength')).toBe(
      '2000',
    )
    expect(w.find('[data-test="editing-thread-input"]').text()).toContain('0 / 2000')
  })

  it('read-only shows the messages and no composer and no Remove (a job the viewer may not write on)', async () => {
    vi.mocked(editingApi.messages).mockResolvedValue([msg()])
    const w = await mountQ({ readOnly: true, side: 'agency' })
    expect(w.find('[data-test="editing-message-M1"]').exists()).toBe(true)
    expect(w.find('[data-test="editing-thread-input"]').exists()).toBe(false)
    expect(w.find('[data-test="editing-message-remove-M1"]').exists()).toBe(false)
  })

  it('a refusal that the job is no longer this person’s (403) tells the host to read the job again', async () => {
    vi.mocked(editingApi.postMessage).mockRejectedValueOnce(apiError('editing.not_your_job', 403))
    const w = await mountQ()
    await type(w, 'Hello')
    await send(w)
    expect(w.emitted('gone')).toHaveLength(1)
  })
})
