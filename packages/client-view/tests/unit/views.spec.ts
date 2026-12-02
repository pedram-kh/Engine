import { flushPromises } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { ClientViewError } from '../../src'
import {
  FACTS,
  HEADER,
  HOSTILE,
  SCRIPT,
  concept,
  creator,
  fakeApi,
  mountWave,
  notFound,
} from './kit'

const SCRIPT_LINE = SCRIPT.lines[0]!

afterEach(() => (document.body.innerHTML = ''))

describe('the strip and the market switcher', () => {
  it('draws done, in progress, plain and locked, with "Not shared yet" for what is off', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'usps' })
    const kind = (k: string) => w.get(`[data-test="cv-tab-${k}"]`).attributes('data-kind')
    expect(kind('usps')).toBe('plain')
    expect(kind('matrix')).toBe('locked')
    expect(kind('concepts')).toBe('progress')
    expect(kind('creators')).toBe('done')
    expect(kind('scripts')).toBe('plain')
    expect(w.get('[data-test="cv-tab-matrix"]').text()).toContain('Not shared yet')
    expect(w.get('[data-test="cv-tab-concepts"]').text()).toContain('1 of 3 approved')
    expect(w.get('[data-test="cv-tab-creators"]').text()).toContain('Approved')
    expect(w.get('[data-test="cv-tab-usps"]').attributes('aria-current')).toBe('page')
  })

  it('keeps the open tab in view when the strip scrolls sideways (a phone), without scrolling the page', async () => {
    const proto = HTMLElement.prototype
    const saved = ['offsetLeft', 'offsetWidth', 'clientWidth'].map(
      (k) => [k, Object.getOwnPropertyDescriptor(proto, k)] as const,
    )
    Object.defineProperty(proto, 'offsetLeft', { configurable: true, get: () => 500 })
    Object.defineProperty(proto, 'offsetWidth', { configurable: true, get: () => 100 })
    Object.defineProperty(proto, 'clientWidth', { configurable: true, get: () => 300 })
    try {
      const { w } = await mountWave(fakeApi(), { section: 'concepts' })
      await flushPromises()
      // 500 - (300 - 100) / 2 = 400: the tab sits in the middle of the strip.
      expect((w.get('[data-test="cv-strip"]').element as HTMLElement).scrollLeft).toBe(400)
    } finally {
      for (const [k, d] of saved) {
        if (d) Object.defineProperty(proto, k, d)
        else delete (proto as unknown as Record<string, unknown>)[k]
      }
    }
  })

  it('shows each market once, the first selected, and changes market with a click', async () => {
    const api = fakeApi()
    const { w, updates } = await mountWave(api, { section: 'concepts' })
    const markets = w.findAll('[data-test="cv-market"]')
    expect(markets).toHaveLength(2)
    expect(markets[0]?.attributes('aria-pressed')).toBe('true')
    expect(api.concepts).toHaveBeenCalledWith('m1')
    await markets[1]?.trigger('click')
    expect(updates.at(-1)?.market).toBe('m2')
  })

  it('a locked tab opens an explanation, not a dead end, and asks for no data', async () => {
    const api = fakeApi()
    const { w } = await mountWave(api, { section: 'matrix' })
    expect(w.find('[data-test="cv-not-shared"]').exists()).toBe(true)
    expect(api.matrix).not.toHaveBeenCalled()
  })

  it('opens at the first shared section when none is chosen', async () => {
    const { w } = await mountWave(fakeApi())
    expect(w.find('[data-test="cv-usps"]').exists()).toBe(true)
  })
})

describe('states', () => {
  it('a wave that is gone is a plain "not available" state, never an error page', async () => {
    const { w } = await mountWave(fakeApi({ header: vi.fn(notFound) }))
    expect(w.find('[data-test="cv-wave-gone"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-wave-error"]').exists()).toBe(false)
  })

  it('a section that answers 404 while the page is open shows "no longer shared" and asks the header again', async () => {
    const header = vi.fn().mockResolvedValueOnce(HEADER)
    const api = fakeApi({ header, concepts: vi.fn(notFound) })
    header.mockResolvedValue({
      ...HEADER,
      markets: HEADER.markets.map((m) => ({
        ...m,
        sections: m.sections.map((s) =>
          s.section === 'concepts' ? { ...s, shared: false, count: null, approved: null } : s,
        ),
      })),
    })
    const { w } = await mountWave(api, { section: 'concepts' })
    expect(w.find('[data-test="cv-gone"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-error"]').exists()).toBe(false)
    expect(header.mock.calls.length).toBeGreaterThanOrEqual(2)
    expect(w.get('[data-test="cv-tab-concepts"]').attributes('data-kind')).toBe('locked')
  })

  it('a server error is a retryable message', async () => {
    const concepts = vi
      .fn()
      .mockRejectedValueOnce(new ClientViewError(500))
      .mockResolvedValue({ data: [concept()], meta: { total: 1, approved: 0 } })
    const { w } = await mountWave(fakeApi({ concepts }), { section: 'concepts' })
    expect(w.find('[data-test="cv-error"]').exists()).toBe(true)
    await w.get('[data-test="cv-retry"]').trigger('click')
    await flushPromises()
    expect(w.find('[data-test="cv-concept"]').exists()).toBe(true)
  })

  it('a session that ended (401) is passed up, not drawn as content', async () => {
    const { w } = await mountWave(
      fakeApi({ concepts: vi.fn(() => Promise.reject(new ClientViewError(401))) }),
      { section: 'concepts' },
    )
    expect(w.emitted('unauthorized')).toBeTruthy()
  })

  it('reads the header again when the window regains focus', async () => {
    const api = fakeApi()
    await mountWave(api, { section: 'usps' })
    const before = vi.mocked(api.header).mock.calls.length
    window.dispatchEvent(new Event('focus'))
    await flushPromises()
    expect(vi.mocked(api.header).mock.calls.length).toBe(before + 1)
  })
})

describe('concepts', () => {
  it('draws the frame fields and a plain status; a row with no text is not drawn', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'concepts' })
    const card = w.get('[data-test="cv-concept"]')
    expect(card.text()).toContain('Concept 1')
    expect(card.get('[data-test="cv-concept-funnel"]').text()).toBe('MOFU · consideration')
    expect(card.get('[data-test="cv-concept-title"]').text()).toBe('“One Order, No Drama”')
    expect(card.find('[data-row="angle"]').exists()).toBe(true)
    expect(card.find('[data-row="format"]').exists()).toBe(false)
    expect(card.find('[data-row="keyPoints"]').text()).toContain('No hidden fee')
    expect(card.get('[data-test="cv-answer-text"]').text()).toBe('Awaiting your answer')
    expect(card.find('button.cv-btn').exists()).toBe(false)
    expect(w.get('[data-test="cv-overview-summary"]').text()).toBe('0 of 1 approved')
  })

  it('shows what the agency wrote as text, never as markup', async () => {
    const api = fakeApi({
      concepts: vi.fn(async () => ({
        data: [concept({ title: HOSTILE, angle: HOSTILE, hook: HOSTILE })],
        meta: { total: 1, approved: 0 },
      })),
    })
    const { w } = await mountWave(api, { section: 'concepts' })
    expect(w.get('[data-test="cv-concept-title"]').text()).toContain('<img src=x onerror=alert(1)>')
    expect(w.find('[data-test="cv-concept"] img[src="x"]').exists()).toBe(false)
    expect(w.find('[data-test="cv-concept"] b').exists()).toBe(false)
  })

  it('opens http links in a new tab with noopener, and shows any other address as plain text', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'concepts' })
    const a = w.get('a[data-test="cv-concept-link"]')
    expect(a.attributes('href')).toBe('https://tiktok.com/x')
    expect(a.attributes('target')).toBe('_blank')
    expect(a.attributes('rel')).toContain('noopener')
    expect(w.find('a[href^="javascript"]').exists()).toBe(false)
    expect(w.get('[data-test="cv-concept-link-text"]').text()).toBe('javascript:alert(1)')
  })

  it('records the decision as status text with its date', async () => {
    const api = fakeApi({
      concepts: vi.fn(async () => ({
        data: [concept({ status: 'approved', decided_at: '2026-09-15T10:00:00Z' })],
        meta: { total: 1, approved: 1 },
      })),
    })
    const { w } = await mountWave(api, { section: 'concepts' })
    expect(w.get('[data-test="cv-answer-text"]').text()).toMatch(/^Approved by you · /)
  })

  it('enlarges a picture on click; Escape closes it and focus returns to the tile', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'concepts' })
    const tile = w.get('[data-test="cv-tile"]')
    ;(tile.element as HTMLElement).focus()
    await tile.trigger('click')
    expect(w.find('[data-test="cv-viewer"]').exists()).toBe(true)
    expect(w.get('[data-test="cv-viewer-caption"]').text()).toBe('Reference picture 1')
    // The agency's file name is never in the page (fix 6): not as a caption, a label or alt text.
    expect(w.html()).not.toMatch(/\.jpg|filename/i)
    expect(w.get('[data-test="cv-tile"]').attributes('aria-label')).toBe('View picture 1 full size')
    await w.get('[data-test="cv-viewer"]').trigger('keydown', { key: 'Escape' })
    expect(w.find('[data-test="cv-viewer"]').exists()).toBe(false)
    expect(document.activeElement).toBe(tile.element)
  })

  it('a picture that is not there any more is a quiet placeholder', async () => {
    const api = fakeApi({ image: vi.fn(notFound) })
    const { w } = await mountWave(api, { section: 'concepts' })
    expect(w.find('[data-test="cv-image-failed"]').exists()).toBe(true)
  })
})

describe('creators and scripts', () => {
  it('draws the ruled creator fields and the latest sent script; languages side by side', async () => {
    const creatorsTab = await mountWave(fakeApi(), { section: 'creators' })
    const card = creatorsTab.w.get('[data-test="cv-creator"]')
    // C1: the Creators tab shows the cards only, no script.
    expect(creatorsTab.w.find('[data-test="cv-script"]').exists()).toBe(false)
    expect(card.get('[data-test="cv-creator-code"]').text()).toBe('SK1')
    expect(card.get('[data-test="cv-creator-name"]').text()).toBe('Lucia Horváthová')
    expect(card.find('[data-test="cv-creator-verified"]').exists()).toBe(true)
    expect(card.get('[data-test="cv-creator-age"]').text()).toContain('29')
    expect(card.get('[data-test="cv-creator-place"]').text()).toContain('Bratislava')
    expect(card.findAll('[data-test="cv-creator-categories"] li')).toHaveLength(2)
    expect(card.find('[data-test="cv-creator-example"]').attributes('rel')).toContain('noopener')
    // C1: the Scripts tab shows the script (side list grouped under the creator), no creator card.
    const { w } = await mountWave(fakeApi(), { section: 'scripts' })
    expect(w.find('[data-test="cv-creator"]').exists()).toBe(false)
    expect(w.get('[data-test="cv-script-title"]').text()).toContain('Script 1')
    expect(w.get('[data-test="cv-script-setting"]').text()).toContain('open-plan office')
    expect(w.findAll('[data-test="cv-hook-audio"] .cv-col')).toHaveLength(2)
    expect(w.get('[data-test="cv-hook"]').text()).toContain('Close-up')
    expect(w.get('[data-test="cv-line-broll"]').text()).toContain('1_1')
    expect(w.get('[data-test="cv-languages"]').text()).toContain('+')
    expect(w.get('[data-test="cv-answer"]').attributes('data-standing')).toBe('awaiting')
  })

  it('asks for the creator and the script of the selection, and a creator with none says so plainly', async () => {
    const api = fakeApi({ creators: vi.fn(async () => [creator({ scripts: [] })]) })
    const { w } = await mountWave(api, { section: 'scripts' })
    expect(api.script).not.toHaveBeenCalled()
    expect(w.find('[data-test="cv-no-script"]').exists()).toBe(true)
  })

  it('when Scripts is not shared, only the creators are drawn', async () => {
    const header = vi.fn(async () => ({
      ...HEADER,
      markets: HEADER.markets.map((m) => ({
        ...m,
        sections: m.sections.map((s) => (s.section === 'scripts' ? { ...s, shared: false } : s)),
      })),
    }))
    const api = fakeApi({ header })
    const { w } = await mountWave(api, { section: 'creators' })
    expect(w.find('[data-test="cv-creator"]').exists()).toBe(true)
    expect(w.find('[data-test="cv-script"]').exists()).toBe(false)
    expect(api.script).not.toHaveBeenCalled()
  })

  it('shows no contact, birth date, handle or money anywhere: only fields of the allow-list are read', async () => {
    const extra = {
      ...creator(),
      email: 'secret@example.com',
      date_of_birth: '1990-01-01',
      bio: 'SECRET_BIO',
      handles: ['@secret'],
    }
    const { w } = await mountWave(fakeApi({ creators: vi.fn(async () => [extra]) }), {
      section: 'creators',
    })
    const html = w.html()
    for (const s of ['secret@example.com', '1990-01-01', 'SECRET_BIO', '@secret'])
      expect(html).not.toContain(s)
  })
})

describe('strategy pages', () => {
  it('USPs: the audience title and a card per point, as text', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'usps' })
    expect(w.get('[data-test="cv-audience"]').text()).toContain('Office workers')
    expect(w.findAll('[data-test="cv-usp"]')).toHaveLength(1)
  })

  it('Matrix: a grid of personas by points with the level and the message line; Personas: a card with its lists and angles', async () => {
    const allShared = {
      ...HEADER,
      markets: HEADER.markets.map((m) => ({
        ...m,
        sections: m.sections.map((x) => ({ ...x, shared: true, count: 1 })),
      })),
    }
    const api = fakeApi({
      header: vi.fn(async () => allShared),
      matrix: vi.fn(async () => ({
        meta: FACTS,
        data: {
          usps: [{ id: 'u1', title: 'Selection', color_key: 'blue', position: 1 }],
          personas: [
            {
              id: 'p1',
              slot: 1,
              color_key: 'violet',
              code: 'P1',
              title: 'Organiser',
              name: 'Anna',
              summary: null,
            },
          ],
          cells: [
            { persona: 'p1', usp: 'u1', level: 'priority' as const, message_line: 'Everyone eats' },
          ],
        },
      })),
      personas: vi.fn(async () => ({
        meta: FACTS,
        data: [
          {
            id: 'p1',
            slot: 1,
            color_key: 'violet',
            code: 'P1',
            title: 'Organiser',
            name: 'Anna',
            pronoun: 'she',
            summary: 'Plans lunch',
            core_job: 'Feed the team',
            need: 'Speed',
            drivers: ['Time'],
            goals: [],
            self_talk: [],
            barriers: ['Choice'],
            angles: [{ usp_title: 'Selection', color_key: 'blue', explanation: 'Many places' }],
          },
        ],
      })),
    })
    const m = await mountWave(api, { section: 'matrix' })
    expect(m.w.get('[data-test="cv-matrix-cell"]').text()).toContain('Priority')
    expect(m.w.get('[data-test="cv-matrix-cell"]').text()).toContain('Everyone eats')
    m.w.unmount()
    const p = await mountWave(api, { section: 'personas' })
    expect(p.w.get('[data-test="cv-persona"]').text()).toContain('Feed the team')
    expect(p.w.find('[data-list="drivers"]').exists()).toBe(true)
    expect(p.w.find('[data-list="goals"]').exists()).toBe(false)
    expect(p.w.get('[data-test="cv-persona-angles"]').text()).toContain('Many places')
  })
})

describe('PL-4.2 design fixes', () => {
  const sc = (id: string, number: number) => ({
    id,
    number,
    answer: null,
    comments: { open: 0, resolved: 0 },
    version: 1,
    sent_at: '2026-11-28T10:00:00Z',
    decision: null,
  })

  it('fix 1: every strip state draws a visible number (or its mark) and the status text is not cut', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'usps' })
    const badge = (k: string) => w.get(`[data-test="cv-tab-${k}"] .cv-tab__badge`)
    expect(badge('usps').text()).toBe('1') // plain
    expect(badge('concepts').text()).toBe('4') // in progress
    expect(badge('creators').find('.mdi-check').exists()).toBe(true) // done
    expect(badge('matrix').find('.mdi-lock-outline').exists()).toBe(true) // locked
    for (const k of ['usps', 'concepts'])
      expect(w.get(`[data-test="cv-tab-${k}"] .cv-tab__badge`).text()).toMatch(/^\d$/)
  })

  it('fix 3: each creator shows their own scripts beneath their name, the open one marked; none sent says so; no "Other scripts"', async () => {
    const api = fakeApi({
      creators: vi.fn(async () => [
        creator({ id: 'k1', name: 'Lucia', scripts: [sc('s1', 1), sc('s2', 2)] }),
        creator({ id: 'k2', name: 'Martin', slot_code: 'SK2', scripts: [] }),
      ]),
    })
    const { w, updates } = await mountWave(api, { section: 'scripts', creator: 'k1', script: 's2' })
    const lucia = w.get('[data-test="cv-chooser"] [data-creator="k1"]')
    const picks = lucia.findAll('[data-test="cv-script-pick"]')
    expect(picks.map((p) => p.text())).toEqual(['Script 1', 'Script 2'])
    expect(picks.map((p) => p.attributes('aria-current'))).toEqual([undefined, 'true'])
    expect(
      w
        .get('[data-test="cv-chooser"] [data-creator="k2"]')
        .get('[data-test="cv-no-script-yet"]')
        .text(),
    ).toBe('No script sent yet')
    expect(w.text()).not.toContain('Other scripts')
    expect(w.find('[data-test="cv-other-scripts"]').exists()).toBe(false)
    // They are real buttons: Enter and Space press them, so the keyboard works.
    expect(picks[0]?.element.tagName).toBe('BUTTON')
    await picks[0]?.trigger('click')
    expect(updates.at(-1)).toMatchObject({ creator: 'k1', script: 's1' })
  })

  it('fix 4: the creator photo enlarges in the same viewer; Escape closes it and focus returns to the photo', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'creators' })
    const photo = w.get('[data-test="cv-creator-photo-open"]')
    ;(photo.element as HTMLElement).focus()
    await photo.trigger('click')
    expect(w.find('[data-test="cv-viewer"]').exists()).toBe(true)
    expect(w.get('[data-test="cv-viewer-caption"]').text()).toBe('Lucia Horváthová')
    await w.get('[data-test="cv-viewer"]').trigger('keydown', { key: 'Escape' })
    expect(w.find('[data-test="cv-viewer"]').exists()).toBe(false)
    expect(document.activeElement).toBe(photo.element)
  })

  it('fix 5c: the "Click an image" hint is said once per page, and not at all with no picture', async () => {
    const lines = [
      { ...SCRIPT_LINE, number: 1, images: [{ id: 'l1', has_thumbnail: false }] },
      { ...SCRIPT_LINE, number: 2, images: [{ id: 'l2', has_thumbnail: false }] },
    ]
    const { w } = await mountWave(fakeApi({ script: vi.fn(async () => ({ ...SCRIPT, lines })) }), {
      section: 'scripts',
    })
    expect(w.findAll('[data-test="cv-images-hint"]')).toHaveLength(1)
    const none = await mountWave(
      fakeApi({
        script: vi.fn(async () => ({
          ...SCRIPT,
          hooks: SCRIPT.hooks.map((h) => ({ ...h, images: [] })),
          lines: [],
        })),
      }),
      { section: 'scripts' },
    )
    expect(none.w.find('[data-test="cv-images-hint"]').exists()).toBe(false)
  })

  it('fix 7: the creator language is named in the language of the page ("Slovak", not "slovenčina")', async () => {
    const { w } = await mountWave(fakeApi(), { section: 'creators' })
    expect(w.get('[data-test="cv-creator-language"]').text()).toBe('Slovak')
  })
})
