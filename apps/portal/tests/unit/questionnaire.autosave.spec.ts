import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { QuestionnaireError, type QQuestion, type QState } from '@/api/questionnaireApi'
import { QUESTIONS, SECTIONS } from '@/questionnaire/definition'
import { useQuestionnaire } from '@/questionnaire/useQuestionnaire'

const q = (key: string, patch: Partial<QQuestion> = {}): QQuestion => {
  const d = QUESTIONS.find((x) => x.key === key)!
  return {
    key,
    section: d.section,
    kind: d.kind,
    required: d.required,
    answered: false,
    value: null,
    revision: 0,
    answered_by: null,
    answered_at: null,
    files: [],
    open_threads: 0,
    ...patch,
  }
}
const state = (): QState => ({
  state: 'open',
  sent_at: null,
  submitted_at: null,
  submitted_by: null,
  changed_after_submit_at: null,
  progress: {
    answered: 0,
    total: 35,
    required_total: 29,
    required_answered: 0,
    complete: false,
    sections: SECTIONS.map((s) => ({
      key: s,
      answered: 0,
      total: QUESTIONS.filter((x) => x.section === s).length,
      required_total: 0,
      required_answered: 0,
      complete: false,
      skipped: [],
    })),
  },
  questions: QUESTIONS.map((d) => q(d.key)),
  meta_partner_id: null,
  design_contact_email: null,
  booking_url: null,
})

describe('autosave and the conflict', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  function make(answer: ReturnType<typeof vi.fn>) {
    const api = {
      load: vi.fn().mockResolvedValue(state()),
      answer,
      submit: vi.fn(),
    }
    return { qn: useQuestionnaire(api as never), api }
  }

  it('saves a change after the pause, once, with the revision it was based on', async () => {
    const answer = vi.fn().mockResolvedValue({
      question: q('red_lines', { answered: true, revision: 1, value: { text: 'abc' } }),
      progress: state().progress,
      state: 'open',
    })
    const { qn } = make(answer)
    await qn.load()
    qn.set('red_lines', { text: 'a' })
    qn.set('red_lines', { text: 'abc' })
    expect(answer).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(900)
    expect(answer).toHaveBeenCalledTimes(1)
    expect(answer).toHaveBeenCalledWith('red_lines', { text: 'abc' }, 0)
    expect(qn.status).toBe('saved')
  })

  it('saves at once when the field is left, and sends nothing when nothing changed', async () => {
    const answer = vi.fn().mockResolvedValue({
      question: q('pricing', { revision: 1 }),
      progress: state().progress,
      state: 'open',
    })
    const { qn } = make(answer)
    await qn.load()
    await qn.flush('pricing')
    expect(answer).not.toHaveBeenCalled()
    qn.set('pricing', { text: 'x' })
    await qn.flush('pricing')
    expect(answer).toHaveBeenCalledTimes(1)
  })

  it('opens the conflict on a 409 without overwriting; "Keep mine" saves on top of theirs, "Use theirs" drops mine', async () => {
    const theirs = {
      value: { text: 'theirs' },
      revision: 5,
      answered_by: { name: 'Bo', mine: false, former: false },
      answered_at: null,
    }
    const answer = vi
      .fn()
      .mockRejectedValueOnce(new QuestionnaireError(409, 'answer_changed', theirs))
      .mockResolvedValue({
        question: q('pricing', { revision: 6, value: { text: 'mine' } }),
        progress: state().progress,
        state: 'open',
      })
    const { qn } = make(answer)
    await qn.load()
    qn.set('pricing', { text: 'mine' })
    await qn.flush('pricing')
    expect(qn.conflict?.theirs.answered_by?.name).toBe('Bo')
    expect(qn.conflict?.mine).toEqual({ text: 'mine' })
    expect(answer).toHaveBeenCalledTimes(1)
    await qn.keepMine()
    expect(answer).toHaveBeenLastCalledWith('pricing', { text: 'mine' }, 5)
    expect(qn.conflict).toBeNull()

    answer.mockRejectedValueOnce(new QuestionnaireError(409, 'answer_changed', theirs))
    qn.set('pricing', { text: 'again' })
    await qn.flush('pricing')
    qn.useTheirs()
    expect(qn.drafts['pricing']).toEqual({ text: 'theirs' })
    expect(qn.conflict).toBeNull()
  })

  it('keeps a refused value under its field (422) and shows "error" for a failed request, then tries again', async () => {
    const answer = vi
      .fn()
      .mockRejectedValueOnce(new QuestionnaireError(422, 'answer_not_a_link'))
      .mockRejectedValueOnce(new QuestionnaireError(0))
      .mockResolvedValue({
        question: q('figma_access', { revision: 1 }),
        progress: state().progress,
        state: 'open',
      })
    const { qn } = make(answer)
    await qn.load()
    qn.set('figma_access', { url: 'http://x' })
    await qn.flush('figma_access')
    expect(qn.fieldErrors['figma_access']).toBe('answer_not_a_link')
    qn.set('figma_access', { url: 'https://x.test' })
    await qn.flush('figma_access')
    expect(qn.status).toBe('error')
    await vi.advanceTimersByTimeAsync(5100)
    expect(qn.status).toBe('saved')
  })

  it('names the required questions without an answer and the skipped optional ones, per section', async () => {
    const { qn } = make(vi.fn())
    await qn.load()
    expect(qn.missingIn('goals')).toEqual(['goal_primary', 'cpa_target', 'spend_range'])
    expect(qn.skippedIn('goals')).toEqual(['roas_target'])
    expect(qn.firstOpenSection()).toBe('business')
  })
})
