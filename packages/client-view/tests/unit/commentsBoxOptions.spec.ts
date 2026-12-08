/**
 * PL-7.1 walk fix A4 — the comments panel's optional props for a team thread. Every existing use passes none of them, so the default
 * panel must stay exactly as it was (Reply on each thread, the Open and Resolved pills, the 4000 limit, the composer), and the agency's
 * variant keeps its "Visible to the client" label. Each option does only its own thing: `team` drops that label, `flat` drops Reply and
 * the two pills for one count, `readOnly` drops the composer, `max` sets the limit, `texts` the words.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { CommentsBox, type CommentsApi, type CvThread } from '../../src'
import { i18n } from './kit'

function thread(id: string): CvThread {
  return {
    id,
    anchor: {
      kind: 'concept',
      block_kind: null,
      block_ref: null,
      picture_kind: null,
      picture_ref: null,
    },
    written_on: null,
    on_older: false,
    resolved: false,
    resolved_at: null,
    can_resolve: false,
    comments: [
      {
        id: `${id}c`,
        author: { kind: 'agency', name: 'Ada' },
        mine: false,
        state: 'ok',
        body: 'Hello',
        is_reason: false,
        edited: false,
        created_at: '2026-10-14T09:00:00Z',
        can_edit: false,
        can_delete: false,
      },
    ],
  }
}

const api: CommentsApi = {
  actions: {
    threads: async () => ({
      threads: [thread('T1'), thread('T2')],
      counts: { open: 2, resolved: 0 },
      since: null,
    }),
    answer: async () => Promise.reject(new Error('no')),
    post: async () => Promise.reject(new Error('no')),
    reply: async () => Promise.reject(new Error('no')),
    edit: async () => Promise.reject(new Error('no')),
    remove: async () => undefined,
    resolve: async () => Promise.reject(new Error('no')),
    reopen: async () => Promise.reject(new Error('no')),
  },
}

async function box(props: Record<string, unknown> = {}) {
  const wrapper = mount(CommentsBox, {
    props: {
      api,
      anchor: { kind: 'concept', market: 'm1', concept: 'c1' },
      startOpen: true,
      ...props,
    },
    global: { plugins: [i18n()] },
  })
  await flushPromises()
  return wrapper
}

describe('CommentsBox options (walk fix A4)', () => {
  it('the default panel is unchanged: Reply on each thread, the Open and Resolved pills, 4000, the composer', async () => {
    const w = await box()
    expect(w.findAll('[data-test="cv-thread-reply"]')).toHaveLength(2)
    expect(w.find('[data-test="cv-comments-open"]').text()).toBe('Open 2')
    expect(w.find('[data-test="cv-comments-resolved"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-comments-count"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-composer-input"]').attributes('maxlength')).toBe('4000')
    expect(w.find('[data-test="cv-group-title"]').exists()).toBe(true)
    expect(w.text()).toContain('Comments')
  })

  it('the agency variant keeps its "Visible to the client" label; the team variant has none', async () => {
    const agency = await box({ variant: 'agency' })
    expect(agency.find('[data-test="cv-comments-visible"]').exists()).toBe(true)
    expect(agency.classes()).toContain('cv-comments--agency')
    const team = await box({ variant: 'team' })
    expect(team.find('[data-test="cv-comments-visible"]').exists()).toBe(false)
    expect(team.classes()).toContain('cv-comments--agency')
    expect(team.classes()).toContain('cv-comments--team')
  })

  it('flat: one count, no Reply, no group heading, no Open or Resolved pill', async () => {
    const w = await box({ flat: true })
    expect(w.find('[data-test="cv-comments-count"]').text()).toBe('2')
    expect(w.findAll('[data-test="cv-thread"]')).toHaveLength(2)
    expect(w.find('[data-test="cv-thread-reply"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-group-title"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-comments-open"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-comments-resolved"]').exists()).toBe(false)
  })

  it('flat with a thread that can be resolved: Resolve stays, Reply does not', async () => {
    const resolvable: CommentsApi = {
      actions: {
        ...api.actions!,
        threads: async () => ({
          threads: [{ ...thread('T1'), can_resolve: true }],
          counts: { open: 1, resolved: 0 },
          since: null,
        }),
      },
    }
    const w = await box({ api: resolvable, flat: true })
    expect(w.find('[data-test="cv-thread-resolve"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-thread-reply"]').exists()).toBe(false)
  })

  it('readOnly: the threads without the composer', async () => {
    const w = await box({ readOnly: true })
    expect(w.findAll('[data-test="cv-thread"]')).toHaveLength(2)
    expect(w.find('[data-test="cv-composer-input"]').exists()).toBe(false)
  })

  it('max and texts: the host’s limit and words', async () => {
    const w = await box({ max: 2000, texts: { title: 'Questions', newComment: 'Your question' } })
    expect(w.find('[data-test="cv-composer-input"]').attributes('maxlength')).toBe('2000')
    expect(w.find('[data-test="cv-composer-counter"]').text()).toBe('0 / 2000')
    expect(w.find('[data-test="cv-comments-toggle"]').text()).toContain('Questions')
    expect(w.text()).toContain('Your question')
  })
})
