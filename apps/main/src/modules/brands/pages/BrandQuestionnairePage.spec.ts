/** PL-6X.1 — the agency's answers page: sections, who answered, skipped and missing marked, files beside answers, "Use as starting USPs" with its result. */
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/questionnaire.api', () => ({
  questionnaireApi: { show: vi.fn(), send: vi.fn(), setBookingUrl: vi.fn(), useUsps: vi.fn() },
  questionnaireCommentIo: vi.fn(() => ({
    list: vi.fn().mockResolvedValue([]),
    post: vi.fn(),
    edit: vi.fn(),
    remove: vi.fn(),
    resolve: vi.fn(),
    reopen: vi.fn(),
  })),
}))
vi.mock('../api/brandFiles.api', () => ({ brandFilesApi: { show: vi.fn() } }))
vi.mock('@/modules/waves/api/waves.api', () => ({ wavesApi: { list: vi.fn() } }))

import { wavesApi } from '@/modules/waves/api/waves.api'
import { BRAND_ULID, makeWave, mountWithApp, type Role } from '@/modules/waves/waveTestKit'
import { QuestionThread } from '@catalyst/client-view'
import { questionnaireApi, type QQuestion, type QuestionnaireState } from '../api/questionnaire.api'
import BrandQuestionnairePage from './BrandQuestionnairePage.vue'

const who = { name: 'Dana Client', mine: false, former: false }
function q(over: Partial<QQuestion> & { key: string; section: string; kind: string }): QQuestion {
  return {
    required: true,
    answered: false,
    value: null,
    revision: 0,
    answered_by: null,
    answered_at: null,
    files: [],
    open_threads: 0,
    ...over,
  }
}
function state(over: Partial<QuestionnaireState> = {}): QuestionnaireState {
  return {
    state: 'submitted',
    sent_at: '2026-11-10T10:00:00Z',
    submitted_at: '2026-11-12T10:00:00Z',
    changed_after_submit_at: null,
    progress: {
      answered: 2,
      total: 35,
      required_total: 20,
      required_answered: 2,
      complete: false,
      sections: [],
    },
    booking_url: null,
    questions: [
      q({
        key: 'audience_primary',
        section: 'audience',
        kind: 'text',
        answered: true,
        value: { text: 'Runners over 40' },
        answered_by: who,
        files: [
          {
            id: 'f1',
            question: 'audience_primary',
            name: 'brief.pdf',
            size_bytes: 2_500_000,
            type: 'application/pdf',
            added_at: '2026-11-11T10:00:00Z',
            added_by: who,
          },
        ],
      }),
      q({ key: 'audience_secondary', section: 'audience', kind: 'text', required: false }),
      q({ key: 'pain_point', section: 'audience', kind: 'text' }),
      q({
        key: 'usps',
        section: 'product',
        kind: 'rows',
        answered: true,
        value: [{ title: 'Lasts 10 years' }],
        answered_by: who,
      }),
    ],
    ...over,
  }
}

async function mountPage(s: QuestionnaireState, role: Role = 'agency_admin') {
  vi.mocked(questionnaireApi.show).mockResolvedValue(s)
  vi.mocked(wavesApi.list).mockResolvedValue({
    data: [makeWave()],
    meta: { total: 1, page: 1, per_page: 25, last_page: 1 },
  })
  const w = await mountWithApp(
    BrandQuestionnairePage,
    {},
    { clientOnboarding: true, role, route: `/brands/${BRAND_ULID}/questionnaire` },
  )
  await flushPromises()
  return w
}

describe('BrandQuestionnairePage', () => {
  beforeEach(() => vi.clearAllMocks())

  it('unsent: says so and shows no sections', async () => {
    const w = await mountPage(state({ state: 'unsent', questions: [] }))
    expect(w.get('[data-test="questionnaire-unsent"]').text()).toContain('not been sent')
    expect(w.find('[data-test="answers-audience"]').exists()).toBe(false)
  })

  it('a comment sent from the page reloads the numbers without tearing the page down (found in the walk: the thread closed)', async () => {
    const w = await mountPage(state())
    const before = w.get('[data-test="answer-audience_primary"]').element
    w.findComponent(QuestionThread).vm.$emit('changed')
    await flushPromises()
    expect(questionnaireApi.show).toHaveBeenCalledTimes(2)
    expect(w.find('[data-test="questionnaire-page-loading"]').exists()).toBe(false)
    expect(w.get('[data-test="answer-audience_primary"]').element).toBe(before)
  })

  it('shows the answer, who answered, the file beside it; marks skipped and missing differently', async () => {
    const w = await mountPage(state())
    expect(w.get('[data-test="answer-audience_primary"]').text()).toContain('Runners over 40')
    expect(w.get('[data-test="answer-audience_primary-by"]').text()).toBe('Answered by Dana Client')
    expect(w.get('[data-test="answer-audience_primary-file"]').text()).toContain('brief.pdf')
    expect(w.get('[data-test="answer-audience_primary-status"]').text()).toBe('Answered')
    expect(w.get('[data-test="answer-audience_secondary-status"]').text()).toBe(
      'Skipped (optional)',
    )
    expect(w.get('[data-test="answer-pain_point-status"]').text()).toBe('Not answered')
    expect(w.get('[data-test="questionnaire-progress"]').text()).toBe('2 of 35 answered')
    expect(w.get('[data-test="questionnaire-submitted"]').text()).toContain('Submitted on')
  })

  it('A7: "Use as starting USPs" sits inside the key-USPs answer block, not in the summary, and only there', async () => {
    const w = await mountPage(state())
    expect(w.get('[data-test="answer-usps"] [data-test="questionnaire-usps-run"]').text()).toBe(
      'Use as starting USPs',
    )
    expect(w.findAll('[data-test="questionnaire-usps-run"]')).toHaveLength(1)
    expect(
      w.find('[data-test="answer-audience_primary"] [data-test="questionnaire-usps"]').exists(),
    ).toBe(false)
  })

  it('A5/A6: every answered question names who answered, and each question is one block with a single comment icon and no comment bar', async () => {
    const w = await mountPage(state())
    expect(w.get('[data-test="answer-usps-by"]').text()).toBe('Answered by Dana Client')
    const block = w.get('[data-test="answer-audience_primary"]')
    expect(block.findAll('[data-test="cv-qt-toggle"]')).toHaveLength(1)
    expect(block.text()).not.toMatch(/This question/)
  })

  it('staff can read but has no "Use as starting USPs"', async () => {
    const w = await mountPage(state(), 'agency_staff')
    expect(w.find('[data-test="answer-audience_primary"]').exists()).toBe(true)
    expect(w.find('[data-test="questionnaire-usps"]').exists()).toBe(false)
  })

  async function pickWave(w: Awaited<ReturnType<typeof mountPage>>) {
    w.findComponent({ name: 'VSelect' }).vm.$emit('update:modelValue', 'wave-1')
    await flushPromises()
  }

  it('"Use as starting USPs": the run button waits for a wave, then reports added and not added with the reason', async () => {
    const w = await mountPage(state())
    expect(w.get('[data-test="questionnaire-usps-run"]').attributes('disabled')).toBeDefined()
    await pickWave(w)
    vi.mocked(questionnaireApi.useUsps).mockResolvedValue({
      added: [
        { row: 1, usp: 'a' },
        { row: 2, usp: 'b' },
        { row: 3, usp: 'c' },
      ],
      skipped: [
        { row: 4, reason: 'cap' },
        { row: 5, reason: 'cap' },
      ],
    })
    await w.get('[data-test="questionnaire-usps-run"]').trigger('click')
    await flushPromises()
    expect(questionnaireApi.useUsps).toHaveBeenCalledWith('agency-ulid', BRAND_ULID, 'wave-1')
    expect(w.get('[data-test="questionnaire-usps-result"]').text()).toBe(
      'Added 3, not added 2: the wave already has 6.',
    )
  })

  it('all added: the short line; a refusal with no_usps names the cause', async () => {
    const w = await mountPage(state())
    await pickWave(w)
    vi.mocked(questionnaireApi.useUsps).mockResolvedValueOnce({
      added: [{ row: 1, usp: 'a' }],
      skipped: [],
    })
    await w.get('[data-test="questionnaire-usps-run"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-usps-result"]').text()).toBe('Added 1.')
    // the line belongs to the USP question alone: it was drawn under EVERY answer once (found by the pl6x1 e2e run)
    expect(w.findAll('[data-test="questionnaire-usps-result"]')).toHaveLength(1)
    expect(w.findAll('[data-test^="answer-"]').length).toBeGreaterThan(1)
    vi.mocked(questionnaireApi.useUsps).mockRejectedValueOnce(
      new ApiError({ status: 422, code: 'questionnaire.no_usps', message: 'x' }),
    )
    await w.get('[data-test="questionnaire-usps-run"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-usps-result"]').text()).toBe(
      'The questionnaire has no USPs yet.',
    )
  })
})
