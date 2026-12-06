/** PL-6X.1 walk fixes: A5 ("Answered by" on every answered question) and A6 (the compact inline question thread). */
import { QuestionThread } from '@catalyst/client-view'
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import { answeredByText } from '@/questionnaire/answeredBy'
import { i18n } from '@/i18n'

const t = (k: string, p?: Record<string, unknown>) => String(i18n.global.t(k, p ?? {}))

describe('A5: answeredByText', () => {
  it('names the viewer as "you", a person by name, and a gone person as a former member', () => {
    expect(answeredByText(true, { name: 'Ana', mine: true, former: false }, t)).toBe(
      'Answered by you',
    )
    expect(answeredByText(true, { name: 'Dora', mine: false, former: false }, t)).toBe(
      'Answered by Dora',
    )
    expect(answeredByText(true, { name: null, mine: false, former: true }, t)).toBe(
      'Answered by a former member',
    )
  })
  it('says nothing for an unanswered question', () => {
    expect(answeredByText(false, { name: 'Ana', mine: true, former: false }, t)).toBeNull()
    expect(answeredByText(true, null, t)).toBeNull()
  })
})

function thread(over: Record<string, unknown> = {}) {
  return {
    id: 't1',
    anchor: {
      kind: 'question',
      block_kind: null,
      block_ref: null,
      picture_kind: null,
      picture_ref: null,
    },
    written_on: null,
    on_older: false,
    can_resolve: true,
    resolved: false,
    resolved_at: null,
    comments: [
      {
        id: 'c1',
        body: 'Is this retail or online?',
        author: { name: 'Mia', kind: 'agency' },
        mine: false,
        created_at: '2026-12-01T10:00:00Z',
        state: 'ok',
        is_reason: false,
        edited: false,
        can_edit: false,
        can_delete: false,
      },
    ],
    ...over,
  }
}

function mountThread(open: number, threads: unknown[] = []) {
  const actions = {
    threads: vi.fn().mockResolvedValue({ threads, counts: { open, resolved: 0 }, since: null }),
    post: vi.fn(),
    reply: vi.fn(),
    edit: vi.fn(),
    remove: vi.fn(),
    resolve: vi.fn(),
    reopen: vi.fn(),
    answer: vi.fn(),
  }
  const w = mount(QuestionThread, {
    props: {
      api: { actions } as never,
      anchor: { kind: 'question', question: 'pain_point' } as never,
      counts: { open, resolved: 0 },
    },
    global: { plugins: [i18n] },
  })
  return { w, actions }
}

describe('A6: QuestionThread', () => {
  it('with no comments draws only the icon: no bar, no count, no sub-heading, nothing open', async () => {
    const { w } = mountThread(0)
    expect(w.find('[data-test="cv-qt-toggle"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-qt-count"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-qt-body"]').exists()).toBe(false)
    expect(w.text()).not.toMatch(/Comments|Open|Resolved|This question/)
  })

  it('shows the open count on the icon, and a click opens the thread inside with ONE "Write a comment" box', async () => {
    const { w, actions } = mountThread(1, [thread()])
    expect(w.get('[data-test="cv-qt-count"]').text()).toBe('1')
    await w.get('[data-test="cv-qt-toggle"]').trigger('click')
    await flushPromises()
    expect(actions.threads).toHaveBeenCalledTimes(1)
    const body = w.get('[data-test="cv-qt-body"]')
    expect(body.text()).toContain('Is this retail or online?')
    expect(body.findAll('textarea')).toHaveLength(1)
    expect(body.text()).toContain('Write a comment')
    expect(body.text()).toContain('Reply')
    expect(body.text()).toContain('Resolve')
    expect(body.text()).not.toContain('This question')
  })
})
