import { describe, expect, it, vi } from 'vitest'

import {
  answerLines,
  questionActions,
  questionThreads,
  type QuestionComment,
  type QuestionCommentIo,
} from '../../src'

const c = (id: string, patch: Partial<QuestionComment> = {}): QuestionComment => ({
  id,
  question: 'pricing',
  parent: null,
  author: { kind: 'client', name: 'Ana', mine: true, former: false },
  body: `text ${id}`,
  state: 'shown',
  edited_at: null,
  resolved_at: null,
  created_at: '2026-01-01T00:00:00Z',
  ...patch,
})

describe('questionThreads', () => {
  it('turns flat comments into threads: a root, its replies, open and resolved counts', () => {
    const t = questionThreads(
      [
        c('a'),
        c('b', { parent: 'a', author: { kind: 'agency', name: 'Bo', mine: false, former: false } }),
        c('r', { resolved_at: '2026-01-02T00:00:00Z' }),
      ],
      { side: 'client' },
    )
    expect(t.threads).toHaveLength(2)
    expect(t.threads[0]?.comments.map((x) => x.id)).toEqual(['a', 'b'])
    expect(t.counts).toEqual({ open: 1, resolved: 1 })
  })
  it('lets the author edit only until someone replies, delete while shown, and hides a removed text', () => {
    const t = questionThreads(
      [c('a'), c('b', { parent: 'a' }), c('x', { state: 'deleted', body: null })],
      { side: 'client' },
    )
    const root = t.threads[0]!.comments[0]!
    expect(root.can_edit).toBe(false)
    expect(root.can_delete).toBe(true)
    const gone = t.threads[1]!.comments[0]!
    expect(gone.state).toBe('deleted')
    expect(gone.body).toBeNull()
    expect(gone.can_delete).toBe(false)
  })
  it('lets the client resolve only a thread it started; the agency any; only an admin removes text', () => {
    const other = c('o', { author: { kind: 'client', name: 'Cy', mine: false, former: false } })
    expect(questionThreads([other], { side: 'client' }).threads[0]?.can_resolve).toBe(false)
    expect(questionThreads([other], { side: 'agency' }).threads[0]?.can_resolve).toBe(true)
    expect(
      questionThreads([other], { side: 'agency', canRemoveText: true }).threads[0]?.comments[0]
        ?.can_remove_text,
    ).toBe(true)
    expect(
      questionThreads([other], { side: 'agency' }).threads[0]?.comments[0]?.can_remove_text,
    ).toBe(false)
    expect(
      questionThreads([other], { side: 'client', canRemoveText: true }).threads[0]?.comments[0]
        ?.can_remove_text,
    ).toBe(false)
  })
})

describe('questionActions', () => {
  const io = (): QuestionCommentIo => ({
    list: vi.fn().mockResolvedValue([c('a')]),
    post: vi.fn().mockResolvedValue(c('n')),
    edit: vi.fn().mockResolvedValue(c('a')),
    remove: vi.fn().mockResolvedValue({}),
    resolve: vi.fn().mockResolvedValue(c('a')),
    reopen: vi.fn().mockResolvedValue(c('a')),
  })
  const anchor = {
    kind: 'script',
    market: 'questionnaire',
    creator: 'questionnaire',
    script: 'pricing',
  } as const

  it('reads the question named by the anchor and replies on the question the comment belongs to', async () => {
    const i = io()
    const a = questionActions(i, { side: 'client' })
    await a.threads(anchor)
    expect(i.list).toHaveBeenCalledWith('pricing')
    await a.reply('a', 'hello', 'req-1')
    expect(i.post).toHaveBeenCalledWith('pricing', 'hello', 'req-1', 'a')
    await a.resolve('a')
    expect(i.resolve).toHaveBeenCalledWith('a')
  })
  it('offers "remove text" only when the host supplies it', () => {
    expect(questionActions(io(), { side: 'client' }).removeText).toBeUndefined()
    expect(
      questionActions({ ...io(), removeText: vi.fn() }, { side: 'agency' }).removeText,
    ).toBeDefined()
  })
})

describe('answerLines', () => {
  const t = (k: string): string => `<${k}>`
  it('writes each kind as plain lines', () => {
    expect(answerLines('pricing', 'text', { text: 'abc' }, t)).toEqual(['abc'])
    expect(answerLines('cpa_target', 'number', { number: 12 }, t)).toEqual(['12'])
    expect(answerLines('figma_access', 'link', { url: 'https://x.test' }, t)).toEqual([
      'https://x.test',
    ])
    expect(answerLines('brand_feel', 'multi', { choice: ['bold'], other: 'cozy' }, t)).toEqual([
      '<cv.q.opt.brand_feel.bold>, cozy',
    ])
    expect(
      answerLines('spend_range', 'single', { choice: ['lt_5k'], detail: 'planned' }, t),
    ).toEqual(['<cv.q.opt.spend_range.lt_5k>', '<cv.q.detail.spend_range.planned>'])
    expect(
      answerLines('contact_primary', 'people', [{ name: 'Ana', role: '', email: 'a@x.test' }], t),
    ).toEqual(['Ana · a@x.test'])
    expect(answerLines('usps', 'rows', [{ title: 'Fast', explainer: 'long text' }], t)).toEqual([
      'Fast',
    ])
  })
  it('writes nothing for no answer', () => {
    expect(answerLines('pricing', 'text', null, t)).toEqual([])
    expect(answerLines('pricing', 'text', { text: '' }, t)).toEqual([])
  })
})
