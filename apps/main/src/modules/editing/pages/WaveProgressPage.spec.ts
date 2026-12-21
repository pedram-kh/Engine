/**
 * PL-8X — the wave's Progress view: the Next bar, the steps with their state, count and lines, the rounds' curves with the open one
 * written beside its step, the pop-ups (pointing, focus, click, pin, outside click, Escape, one at a time), "+ earlier rounds", and the
 * flag (rulings R5, R6, R8, R9, R11).
 */
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/progress.api', () => ({ progressApi: { show: vi.fn() } }))

import {
  progressApi,
  type ProgressItem,
  type ProgressPart,
  type ProgressRound,
  type ProgressStep,
  type WaveProgressPicture,
} from '@/modules/editing/api/progress.api'
import { mountEditing, type Role } from '@/modules/editing/editingTestKit'
import WaveProgressPage from './WaveProgressPage.vue'

const BRAND = '01BRAND000000000000000000A'
const WAVE = '01WAVE0000000000000000000A'
const PATH = `/brands/${BRAND}/waves/${WAVE}/progress`

const step = (key: ProgressStep['key'], over: Partial<ProgressStep> = {}): ProgressStep => ({
  key,
  state: 'done',
  current: false,
  done: 6,
  total: 6,
  held: [],
  lines: [],
  ...over,
})
const part = (over: Partial<ProgressPart> = {}): ProgressPart => ({
  creators: ['Ana'],
  batch: null,
  state: 'closed',
  waiting: null,
  events: [
    {
      code: 'agency_sent_back',
      at: '2026-12-10T10:00:00+00:00',
      n: 4,
      approved: null,
      sending: null,
    },
  ],
  todo: [],
  ...over,
})
const round = (
  loop: ProgressRound['loop'],
  number: number,
  over: Partial<ProgressRound> = {},
): ProgressRound => ({
  loop,
  number,
  state: 'closed',
  waiting: null,
  opened_at: `2026-12-0${number}T10:00:00+00:00`,
  parts: [part()],
  ...over,
})
const item = (code: string, over: Partial<ProgressItem> = {}): ProgressItem => ({
  code,
  step: 'client_review',
  n: 1,
  creator: null,
  batch: null,
  allowed: true,
  target: { page: 'batch', id: 'BATCH1', market: null },
  ...over,
})

/** The sketch's picture: two agency rounds closed, client round 1 closed, client round 2 open with the editor. */
function sketch(over: Partial<WaveProgressPicture> = {}): WaveProgressPicture {
  return {
    wave: { id: WAVE, name: 'Wave 7' },
    brand: { id: BRAND, name: 'Bolt Food' },
    steps: [
      step('strategy', { done: 5, total: 5 }),
      step('scripts'),
      step('filming'),
      step('footage'),
      step('editing', { lines: [{ code: 'ads_back', n: 1 }] }),
      step('agency_review'),
      step('client_review', {
        state: 'in_progress',
        current: true,
        done: 5,
        held: [{ code: 'client_open', n: 1, names: ['Ana'] }],
      }),
      step('approved', { state: 'in_progress', done: 5 }),
    ],
    rounds: [
      round('agency', 1),
      round('agency', 2),
      round('client', 1),
      round('client', 2, {
        state: 'open',
        waiting: 'editor_works',
        parts: [
          part({
            batch: 'Spring ads',
            creators: ['Ana', null],
            state: 'open',
            waiting: 'editor_works',
            events: [
              {
                code: 'client_reviewed',
                at: '2026-12-14T10:00:00+00:00',
                n: 1,
                approved: 2,
                sending: 2,
              },
              {
                code: 'sent_to_editor',
                at: '2026-12-15T10:00:00+00:00',
                n: 1,
                approved: null,
                sending: null,
              },
            ],
            todo: ['agency_reviews', 'send_again'],
          }),
        ],
      }),
    ],
    next: { main: item('editor_fixes_client', { batch: 'Spring ads' }), also: [] },
    ...over,
  }
}

let wrapper: VueWrapper
async function open(
  picture: WaveProgressPicture = sketch(),
  role: Role = 'agency_admin',
): Promise<VueWrapper> {
  vi.mocked(progressApi.show).mockResolvedValue(picture)
  wrapper = (await mountEditing(WaveProgressPage, { role, path: PATH })).wrapper as VueWrapper
  document.body.appendChild(wrapper.element.parentElement!)
  return wrapper
}
const el = (test: string) => wrapper.find(`[data-test="${test}"]`)
const pops = (): string[] =>
  wrapper.findAll('[data-test^="progress-pop-"]').map((p) => p.attributes('data-test')!)

describe('WaveProgressPage', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })
  afterEach(() => {
    vi.useRealTimers()
    wrapper?.unmount()
    document.body.innerHTML = ''
  })

  it("the sketch's picture: eight steps in order, their counts, the amber one, the open round beside its step", async () => {
    await open()
    expect(progressApi.show).toHaveBeenCalledWith('AGENCY', BRAND, WAVE)
    expect(el('wave-progress-heading').text()).toBe('Wave 7 — progress')
    const steps = wrapper.findAll('[data-step]')
    expect(steps.map((s) => s.attributes('data-step'))).toEqual([
      'strategy',
      'scripts',
      'filming',
      'footage',
      'editing',
      'agency_review',
      'client_review',
      'approved',
    ])
    const count = (k: string): string => el(`progress-count-${k}`).text()
    expect(count('strategy')).toBe('5 of 5 parts complete') // R11: never "approved by the client"
    expect(el('progress-step-strategy').text()).not.toContain('client')
    // R.X.15: every step after Strategy counts the creators of the wave.
    expect(count('scripts')).toBe('6 of 6 creators have an approved script')
    expect(count('filming')).toBe('6 of 6 creators have uploaded the footage')
    expect(count('footage')).toBe('6 of 6 creators have approved footage')
    expect(count('editing')).toBe('6 of 6 creators have all their ads made')
    expect(count('agency_review')).toBe('6 of 6 creators have every ad approved by the agency')
    expect(count('client_review')).toBe(
      '5 of 6 creators have every ad approved by the client · Ana has ads the client has not approved yet',
    )
    expect(count('approved')).toBe('5 of 6 creators have every ad in the library')
    expect(steps.filter((s) => s.attributes('aria-current') === 'step')).toHaveLength(1)
    expect(steps[6]!.attributes('aria-current')).toBe('step')
    expect(steps[6]!.text()).toContain('(where you are now)')
    expect(steps[0]!.text()).toContain('(done)')
    expect(steps[7]!.text()).toContain('(in progress)')

    expect(el('progress-step-editing').text()).toContain('1 ad is back here')
    expect(el('progress-rounds-agency_review').text()).toBe('2 rounds')
    // "All closed" is about the rounds, so it stands by them, before the line about creators.
    expect(el('progress-step-agency_review').text()).toMatch(
      /2 rounds\s*all closed\s*6 of 6 creators/,
    )
    expect(el('progress-step-client_review').text()).toContain(
      'Round 2 open · the editor is working on it',
    )
    expect(el('progress-step-client_review').text()).not.toContain('closed')
  })

  it('staging walk C15: every ad approved by the client is one green line; not yet, or not said, is none', async () => {
    await open({ ...sketch(), client_approved: { count: 12, approved_at: '2026-12-21T10:00:00Z' } })
    expect(el('ads-client-approved').text()).toBe(
      'All 12 ads approved by the client on Dec 21, 2026',
    )
    for (const picture of [sketch(), { ...sketch(), client_approved: null }]) {
      wrapper.unmount()
      await open(picture)
      expect(el('wave-progress-heading').exists()).toBe(true)
      expect(el('ads-client-approved').exists()).toBe(false)
    }
  })

  it('one curve per round, the open one dashed, hidden from screen readers; a wave with no rounds has none', async () => {
    await open()
    expect(
      wrapper
        .findAll('[data-curve]')
        .map((c) => [c.attributes('data-curve'), c.classes('curve--open')]),
    ).toEqual([
      ['agency-1', false],
      ['agency-2', false],
      ['client-1', false],
      ['client-2', true],
    ])
    expect(el('progress-curves').attributes('aria-hidden')).toBe('true')
    wrapper.unmount()
    await open(sketch({ rounds: [] }))
    expect(el('progress-curves').exists()).toBe(false)
    expect(wrapper.findAll('[data-test^="progress-info-"]')).toHaveLength(0)
    expect(el('wave-progress-hint').exists()).toBe(false)
    expect(el('progress-rounds-agency_review').exists()).toBe(false)
    expect(wrapper.findAll('[data-step]')).toHaveLength(8)
  })

  it('R13: unfinished strategy parts are a grey note on a done step, never amber', async () => {
    const unmarked = (n: number): ProgressStep =>
      step('strategy', { done: 5 - n, total: 5, lines: [{ code: 'parts_unmarked', n }] })
    const late = step('scripts', {
      state: 'in_progress',
      current: true,
      lines: [{ code: 'ads_back', n: 1 }],
    })
    await open(sketch({ steps: [unmarked(2), late], rounds: [] }))
    const note = el('progress-step-strategy').find('[data-line="parts_unmarked"]')
    expect(note.text()).toBe('2 parts not marked complete')
    expect(note.classes()).toEqual(['step__note'])
    expect(el('progress-step-strategy').attributes('data-state')).toBe('done')
    // R.X.16: the grey note says it once; the count beside it is gone (control: the count of a Strategy with no note, in the sketch).
    expect(el('progress-count-strategy').exists()).toBe(false)
    expect(el('progress-step-strategy').text()).not.toContain('of 5')
    // Control: a line that asks for work is amber.
    expect(el('progress-step-scripts').find('[data-line]').classes()).toEqual(['step__amber'])
    wrapper.unmount()
    await open(sketch({ steps: [unmarked(1), late], rounds: [] }))
    expect(el('progress-step-strategy').find('[data-line]').text()).toBe(
      '1 part not marked complete',
    )
  })

  it('R.X.15 with R.X.16: an amber Strategy with the grey note still says who holds it (walk wave "Scripts Wave 1")', async () => {
    const strategy = step('strategy', {
      state: 'in_progress',
      current: true,
      done: 1,
      total: 5,
      held: [{ code: 'not_agreed', n: 7, names: [] }],
      lines: [{ code: 'parts_unmarked', n: 4 }],
    })
    await open(sketch({ steps: [strategy], rounds: [] }))
    expect(el('progress-count-strategy').text()).toBe('7 creators are not agreed yet')
    expect(el('progress-step-strategy').find('[data-line="parts_unmarked"]').text()).toBe(
      '4 parts not marked complete',
    )
    expect(el('progress-step-strategy').text()).not.toContain('of 5')
  })

  it("R.X.15: one line: one creator by name, two by name, three as a number, a name that is gone; several reasons follow each other; the walk's own case word for word", async () => {
    await open(
      sketch({
        steps: [
          step('scripts', {
            state: 'in_progress',
            current: true,
            done: 5,
            held: [{ code: 'no_script', n: 1, names: ['Lola'] }],
          }),
          step('filming', {
            state: 'in_progress',
            done: 3,
            held: [{ code: 'filming', n: 2, names: ['Ana', 'Ben'] }],
          }),
          step('footage', {
            state: 'in_progress',
            done: 1,
            held: [
              { code: 'footage_review', n: 3, names: [] },
              { code: 'footage_again', n: 1, names: [null] },
            ],
          }),
        ],
        rounds: [],
      }),
    )
    const line = (k: string): string => el(`progress-count-${k}`).text()
    expect(line('scripts')).toBe('5 of 6 creators have an approved script · Lola has no script yet')
    expect(line('filming')).toBe(
      '3 of 6 creators have uploaded the footage · Ana and Ben are still filming',
    )
    expect(line('footage')).toMatch(
      /^1 of 6 creators have approved footage · 3 creators have footage waiting for the review · .+ has clips that need a second look: the script changed$/,
    )
    expect(line('footage')).not.toContain('null')
    // The words the walk found: none of the old second lines.
    expect(wrapper.text()).not.toContain('still here')
    expect(wrapper.findAll('[data-line]')).toHaveLength(0)
  })

  it('R.X.14: a step with work past the amber one reads "in progress", the legend names that state', async () => {
    await open()
    const approved = el('progress-step-approved')
    expect(approved.attributes('data-state')).toBe('in_progress')
    expect(approved.classes()).toContain('step--in_progress')
    expect(approved.classes()).not.toContain('step--now')
    expect(el('progress-step-client_review').classes()).toContain('step--now')
    expect(el('wave-progress-legend-going').text()).toBe('in progress')
  })

  it('R.X.13: the pop-up stands in its own column right of the steps, joined by one line; closed, neither is there', async () => {
    await open()
    expect(el('progress-join').exists()).toBe(false)
    const right = /padding-right: (\d+)px/.exec(el('progress-rail').find('ol').attributes('style')!)
    expect(Number(right![1])).toBeGreaterThanOrEqual(288)
    await el('progress-info-client-1').trigger('click')
    expect(wrapper.findAll('[data-test="progress-join"]')).toHaveLength(1)
    expect(el('progress-join').attributes('aria-hidden')).toBe('true')
    wrapper.unmount()
    // A wave with no round keeps the room for its words.
    await open(sketch({ rounds: [] }))
    expect(el('progress-rail').find('ol').attributes('style')).toMatch(/padding-right: 0px/)
  })

  it('a step that is not started shows no count of nothing', async () => {
    await open(
      sketch({
        steps: [
          step('strategy', { state: 'in_progress', current: true, done: 1, total: 5 }),
          step('scripts', { state: 'not_started', done: 0, total: 0 }),
          step('editing', { state: 'in_progress', done: 1, total: 4 }),
          step('agency_review', {
            state: 'in_progress',
            done: 1,
            total: 4,
            lines: [{ code: 'hook_words', n: 1 }],
          }),
        ],
        rounds: [],
      }),
    )
    expect(el('progress-count-scripts').exists()).toBe(false)
    expect(el('progress-step-scripts').text()).toContain('(not reached yet)')
    expect(el('progress-count-editing').text()).toBe('1 of 4 creators have all their ads made')
    expect(el('progress-count-strategy').text()).toBe('1 of 5 parts complete')
    // R8, word for word.
    expect(el('progress-step-agency_review').find('[data-line]').text()).toBe(
      '1 ad back in review: the hook words changed',
    )
  })

  it('the pop-up tells the round: creators and batch, what happened, what is waited for, what is left', async () => {
    await open()
    const i = el('progress-info-client-2')
    expect(i.attributes('aria-label')).toBe('Client round 2, Open')
    expect(i.attributes('aria-expanded')).toBe('false')
    await i.trigger('click')
    const pop = el('progress-pop-client-2')
    expect(i.attributes('aria-expanded')).toBe('true')
    expect(i.attributes('aria-describedby')).toBe(pop.attributes('id'))
    expect(pop.text()).toContain('Client round 2')
    expect(pop.text()).toContain('Spring ads · Ana, ')
    const lines = pop.findAll('li').map((l) => l.text().replace(/\s+/g, ' '))
    expect(lines).toEqual([
      'Sending 2 reviewed · 2 approved · 1 change asked · Dec 14',
      'Sent to the editor · 1 ad · Dec 15',
      'the editor is working on it',
      'Agency reviews the new version',
      'Send again to the client',
    ])
    expect(pop.find('.story__now').attributes('data-waiting')).toBe('editor_works')
    expect(pop.findAll('.story__todo')).toHaveLength(2)
  })

  /** jsdom lays nothing out: the "i" at 100..124, its pop-up at 600..888 x 60..260, the drawing at the page's corner. */
  function standThere(id: string): void {
    const box = (node: Element, x: number, y: number, w: number, h: number): void => {
      node.getBoundingClientRect = () => new DOMRect(x, y, w, h)
    }
    box(el(`progress-info-${id}`).element, 100, 100, 24, 24)
    box(el(`progress-pop-${id}`).element, 600, 60, 288, 200)
    box(el('progress-join').element, 0, 0, 0, 0)
  }
  const pointAt = (x: number, y: number): void => {
    document.dispatchEvent(new MouseEvent('mousemove', { clientX: x, clientY: y }))
  }
  async function after(ms: number): Promise<string[]> {
    vi.advanceTimersByTime(ms)
    await flushPromises()
    return pops()
  }

  it('tech-debt 224: it stays while the pointer is on the "i", on the way or on the pop-up, however long; it closes once it left all three', async () => {
    vi.useFakeTimers()
    await open()
    const shown = ['progress-pop-agency-1']
    await el('progress-info-agency-1').trigger('mouseenter')
    expect(pops()).toEqual(shown)
    standThere('agency-1')
    await el('progress-info-agency-1').trigger('mouseleave', { clientX: 126, clientY: 112 })
    expect(await after(5000)).toEqual(shown) // just off the "i", on the way
    pointAt(360, 130) // halfway, and resting there
    expect(await after(5000)).toEqual(shown)
    pointAt(700, 200) // on the pop-up
    expect(await after(5000)).toEqual(shown)
    pointAt(360, 130) // and back again
    expect(await after(5000)).toEqual(shown)

    pointAt(360, 700) // off all three: a slip is forgiven, staying away is not
    expect(await after(200)).toEqual(shown)
    pointAt(360, 130)
    expect(await after(5000)).toEqual(shown)
    pointAt(360, 700)
    pointAt(361, 701) // moving on does not start the grace again
    expect(await after(200)).toEqual(shown)
    pointAt(362, 702)
    expect(await after(60)).toEqual([])
  })

  it('a click elsewhere closes it on the way too, and the pointer leaving the window closes it', async () => {
    vi.useFakeTimers()
    await open()
    const i = el('progress-info-agency-1')
    await i.trigger('mouseenter')
    standThere('agency-1')
    pointAt(360, 130)
    document.body.click()
    expect(await after(0)).toEqual([])

    await i.trigger('mouseenter')
    expect(pops()).toEqual(['progress-pop-agency-1'])
    document.documentElement.dispatchEvent(new MouseEvent('mouseleave'))
    expect(await after(300)).toEqual([])
  })

  it('a click pins it: leaving or pointing at another does not close it; a second click does', async () => {
    vi.useFakeTimers()
    await open()
    const a = el('progress-info-agency-1')
    const b = el('progress-info-client-1')
    await a.trigger('click')
    await a.trigger('mouseleave')
    vi.advanceTimersByTime(1000)
    await b.trigger('mouseenter')
    expect(pops()).toEqual(['progress-pop-agency-1'])
    await b.trigger('click') // one at a time
    expect(pops()).toEqual(['progress-pop-client-1'])
    await b.trigger('click')
    expect(pops()).toEqual([])
  })

  it('a click elsewhere closes it; a click inside the pop-up does not', async () => {
    await open()
    await el('progress-info-agency-1').trigger('click')
    await el('progress-pop-agency-1').trigger('click')
    expect(pops()).toHaveLength(1)
    document.body.click()
    await flushPromises()
    expect(pops()).toEqual([])
  })

  it('by keyboard: focus opens, Escape closes and the focus stays, leaving closes', async () => {
    await open()
    const i = el('progress-info-client-2')
    ;(i.element as HTMLElement).focus()
    await flushPromises()
    expect(pops()).toEqual(['progress-pop-client-2'])
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()
    expect(pops()).toEqual([])
    expect(document.activeElement).toBe(i.element)
    await i.trigger('click')
    expect(pops()).toHaveLength(1) // and it opens again from there
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    await flushPromises()
    ;(el('progress-info-agency-1').element as HTMLElement).focus()
    await flushPromises()
    expect(pops()).toEqual(['progress-pop-agency-1'])
    ;(el('progress-info-agency-1').element as HTMLElement).blur()
    await flushPromises()
    expect(pops()).toEqual([])
  })

  it('tab order: earlier rounds, then agency rounds, then client rounds', async () => {
    await open()
    expect(
      wrapper.findAll('[data-test^="progress-info-"]').map((b) => b.attributes('data-test')),
    ).toEqual([
      'progress-info-agency-1',
      'progress-info-agency-2',
      'progress-info-client-1',
      'progress-info-client-2',
    ])
  })

  it.each([
    [6, '+ 1 earlier round', ['Agency round 1']],
    [7, '+ 2 earlier rounds', ['Agency round 1', 'Agency round 2']],
  ])(
    'R9: %i rounds draw five curves; the oldest are one list behind "%s"',
    async (n, label, told) => {
      await open(sketch({ rounds: Array.from({ length: n }, (_, i) => round('agency', i + 1)) }))
      expect(wrapper.findAll('[data-curve]')).toHaveLength(5)
      expect(el('progress-rounds-agency_review').text()).toBe(`${n} rounds`)
      const b = el('progress-info-earlier')
      expect(b.text()).toBe(label)
      await b.trigger('click')
      expect(
        el('progress-pop-earlier')
          .findAll('[data-test="progress-story"] strong')
          .map((s) => s.text()),
      ).toEqual(told)
    },
  )

  it('five rounds: no "+ earlier rounds" (control for the folding)', async () => {
    await open(sketch({ rounds: [1, 2, 3, 4, 5].map((n) => round('agency', n)) }))
    expect(el('progress-info-earlier').exists()).toBe(false)
    expect(wrapper.findAll('[data-curve]')).toHaveLength(5)
  })

  describe('the Next bar', () => {
    it.each([
      ['batch', 'BATCH1', 'Open the batch', `/brands/${BRAND}/waves/${WAVE}/client-batches/BATCH1`],
      [
        'review',
        'JOB1',
        'Open the review',
        `/brands/${BRAND}/waves/${WAVE}/editing/jobs/JOB1/review`,
      ],
      [
        'deliverables',
        null,
        'Open the deliverables',
        `/brands/${BRAND}/waves/${WAVE}/deliverables`,
      ],
      ['brand', null, 'Open the brand', `/brands/${BRAND}`],
      ['editing', null, 'Open editing', `/brands/${BRAND}/waves/${WAVE}/editing`],
      [
        'creators',
        null,
        'Open the creators',
        `/brands/${BRAND}/waves/${WAVE}/strategy/creators?market=SK`,
      ],
      ['scripts', null, 'Open the scripts', `/brands/${BRAND}/waves/${WAVE}/strategy/scripts`],
      ['strategy', null, 'Open the strategy', `/brands/${BRAND}/waves/${WAVE}/strategy`],
    ] as const)('R6: %s opens its page, it does not act', async (page, id, label, href) => {
      const market = page === 'creators' ? 'SK' : null
      await open(
        sketch({
          next: { main: item('review_ads', { target: { page, id, market } }), also: [] },
        }),
      )
      const b = el('progress-next-btn')
      expect(b.text()).toBe(label)
      expect(b.element.tagName).toBe('A')
      expect(b.attributes('href')).toBe(href)
    })

    it('the sentence in singular and plural, with its names', async () => {
      await open(
        sketch({
          next: { main: item('send_to_editor', { n: 2, batch: 'Spring ads' }), also: [] },
        }),
      )
      expect(el('progress-next-text').text().replace(/\s+/g, ' ')).toBe(
        'Next: the client asked for changes on 2 ads. Send them to the editor. Spring ads',
      )
      wrapper.unmount()
      await open(sketch({ next: { main: item('review_ads', { n: 1, creator: 'Ana' }), also: [] } }))
      expect(el('progress-next-text').text().replace(/\s+/g, ' ')).toBe(
        "Next: 1 ad is waiting for the agency's review. Ana",
      )
    })

    it("staff read that an admin or a manager does it; nobody reads that on one's own work", async () => {
      await open(
        sketch({ next: { main: item('send_again', { allowed: false }), also: [] } }),
        'agency_staff',
      )
      expect(el('progress-next-staff').text()).toBe('An admin or a manager does this.')
      wrapper.unmount()
      await open()
      expect(el('progress-next-staff').exists()).toBe(false)
    })

    it("R.X.17: everything else stands below in the server's order, three at most; F5: '+ N more' opens the rest", async () => {
      const codes = ['review_ads', 'open_strategy', 'send_again', 'review_ads']
      await open(
        sketch({
          next: {
            main: item('send_to_editor'),
            also: codes.map((c, i) => item(c, { n: i + 1 })),
          },
        }),
      )
      const lines = (): string[] =>
        el('progress-next-also')
          .findAll('a')
          .map((a) => a.text())
      const all = ['1 ad', 'strategy', 'client again', '4 ads']
      const first = lines()
      expect(first).toHaveLength(3)
      first.forEach((l, i) => expect(l).toContain(all[i]))
      expect(el('progress-next-more').text()).toBe('+ 1 more')
      await el('progress-next-more').trigger('click')
      expect(lines()).toHaveLength(4)
      expect(lines()[3]).toContain('4 ads')
      expect(el('progress-next-more').exists()).toBe(false)
    })

    it('other work stands below as links; none, no such row', async () => {
      await open(
        sketch({
          next: {
            main: item('send_to_editor'),
            also: [
              item('review_ads', {
                n: 3,
                creator: 'Ana',
                target: { page: 'review', id: 'JOB1', market: null },
              }),
              item('open_strategy', { target: { page: 'strategy', id: null, market: null } }),
            ],
          },
        }),
      )
      const links = el('progress-next-also').findAll('a')
      expect(links.map((a) => a.attributes('href'))).toEqual([
        `/brands/${BRAND}/waves/${WAVE}/editing/jobs/JOB1/review`,
        `/brands/${BRAND}/waves/${WAVE}/strategy`,
      ])
      expect(el('progress-next-more').exists()).toBe(false)
      expect(links[0]!.text()).toBe("3 ads are waiting for the agency's review. (Ana)")
      wrapper.unmount()
      await open()
      expect(el('progress-next-also').exists()).toBe(false)
    })

    it('everything approved: the line stands alone, with no "Next:" and no button', async () => {
      await open(sketch({ next: { main: item('all_approved', { n: 0, target: null }), also: [] } }))
      expect(el('progress-next-text').text()).toBe(
        'Every ad of this wave is approved by the client.',
      )
      expect(el('progress-next-btn').exists()).toBe(false)
    })
  })

  it('an answer that does not come: the sentence and "Try again", which asks once more', async () => {
    vi.mocked(progressApi.show).mockRejectedValueOnce(new Error('down'))
    vi.mocked(progressApi.show).mockResolvedValueOnce(sketch())
    wrapper = (await mountEditing(WaveProgressPage, { role: 'agency_staff', path: PATH }))
      .wrapper as VueWrapper
    expect(el('wave-progress-error').exists()).toBe(true)
    expect(el('progress-rail').exists()).toBe(false)
    await el('wave-progress-error').find('button').trigger('click')
    await flushPromises()
    expect(el('progress-rail').exists()).toBe(true)
    expect(progressApi.show).toHaveBeenCalledTimes(2)
  })

  it('flag off: leaves for the wave before any request and draws nothing', async () => {
    const m = await mountEditing(WaveProgressPage, {
      role: 'agency_admin',
      path: PATH,
      features: { editing: false },
    })
    wrapper = m.wrapper as VueWrapper
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(progressApi.show).not.toHaveBeenCalled()
    expect(m.router.currentRoute.value.name).toBe('waves.detail')
    expect(el('wave-progress-page').exists()).toBe(false)
  })

  it('flag on: the page and its one request (control for the flag-off test)', async () => {
    await open()
    expect(progressApi.show).toHaveBeenCalledTimes(1)
    expect(el('wave-progress-page').exists()).toBe(true)
  })
})
