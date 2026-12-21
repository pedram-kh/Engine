/**
 * The staging walk of 20 and 21 December 2026, Part 1 (docs/reviews/staging-walk-build-plan.md): B4 the step bar's tick, B5 a blocked clip is not
 * an unplayable one, B6 the agency's reply box takes the app's colours, B7 the picture viewer locks the page behind it.
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createI18n } from 'vue-i18n'

import {
  ConceptCard,
  ImageViewer,
  QuestionThread,
  SectionStrip,
  clientViewEnglish,
  watchBlocked,
} from '../../src'
import type { CvConcept, CvHeaderSection, SectionKey } from '../../src'
import { ReviewPlayer, type ReviewPlayerApi } from '../../src/player'
import playerEnglish from '../../src/player/locales/en.json'
import { HEADER, concept, fakeApi, i18n, mountWave } from './kit'

const SIGNED =
  'https://store.example.test/bucket/ad.mp4?X-Amz-Credential=AKIDEXAMPLE&X-Amz-Signature=abc123'

afterEach(() => {
  document.body.innerHTML = ''
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('B4: the step bar and the section answered as a whole', () => {
  const strip = (decision: CvHeaderSection['decision']): VueWrapper => {
    const sections = {
      usps: { section: 'usps', shared: true, count: 3, approved: null, decision },
    } as unknown as Record<SectionKey, CvHeaderSection | undefined>
    return mount(SectionStrip, {
      props: { active: 'usps', sections },
      global: { plugins: [i18n()] },
    })
  }
  it('approved: the tick and "Approved"', () => {
    const tab = strip('approved').get('[data-test="cv-tab-usps"]')
    expect(tab.attributes('data-kind')).toBe('done')
    expect(tab.get('[data-test="cv-tab-status"]').text()).toBe('Approved')
    expect(tab.find('.mdi-check').exists()).toBe(true)
  })
  it.each([['changes_requested'], [null], [undefined]] as const)('%s: no tick', (decision) => {
    const tab = strip(decision).get('[data-test="cv-tab-usps"]')
    expect(tab.attributes('data-kind')).toBe('plain')
    expect(tab.get('[data-test="cv-tab-status"]').text()).toBe('3 in total')
  })
  it('a section that is no longer shared shows the lock, whatever was decided', () => {
    const w = mount(SectionStrip, {
      props: {
        active: null,
        sections: {
          usps: {
            section: 'usps',
            shared: false,
            count: null,
            approved: null,
            decision: 'approved',
          },
        } as unknown as Record<SectionKey, CvHeaderSection | undefined>,
      },
      global: { plugins: [i18n()] },
    })
    expect(w.get('[data-test="cv-tab-usps"]').attributes('data-kind')).toBe('locked')
  })

  it('an answer on the page reads the bar again: the tick comes, and goes with Undo', async () => {
    const header = vi.fn(async () => HEADER)
    const { w } = await mountWave({ ...fakeApi(), header }, { section: 'usps' })
    const kind = () => w.get('[data-test="cv-tab-usps"]').attributes('data-kind')
    expect(kind()).toBe('plain')
    const answered = async (decision: CvHeaderSection['decision']) => {
      header.mockResolvedValue({ ...HEADER, usps: { ...HEADER.usps, decision } })
      w.getComponent({ name: 'SectionAnswer' }).vm.$emit('changed')
      await flushPromises()
    }
    await answered('approved')
    expect(kind()).toBe('done')
    await answered(null)
    expect(kind()).toBe('plain')
  })
})

describe('B5: a clip that did not arrive is not a clip this browser cannot play', () => {
  const version = {
    id: 'V1',
    duration_ms: 1000,
    width: 100,
    height: 100,
  } as unknown as InstanceType<typeof ReviewPlayer>['$props']['version']
  const wrappers: VueWrapper[] = []
  afterEach(() => wrappers.splice(0).forEach((w) => w.unmount()))

  async function player(over: Record<string, unknown> = {}) {
    const play = vi.fn(async () => ({ url: SIGNED }))
    const api = { play, errorKey: () => 'x' } as unknown as ReviewPlayerApi
    const w = mount(ReviewPlayer, {
      attachTo: document.body,
      props: {
        api,
        version,
        comments: [],
        drawMode: false,
        draft: [],
        tool: 'arrow',
        color: 'red',
        width: 2,
        ...over,
      } as never,
      global: {
        plugins: [
          createI18n({
            legacy: false,
            locale: 'en',
            messages: { en: { cv: { ...clientViewEnglish, player: playerEnglish } } },
          }),
        ],
        stubs: {
          'v-btn': { template: '<button><slot /></button>' },
          'v-icon': true,
          'v-progress-circular': true,
          DrawingLayer: true,
        },
      },
    })
    wrappers.push(w as unknown as VueWrapper)
    await flushPromises()
    return { w, play }
  }
  /** The video's own error, as the browser gives it (jsdom has none). */
  async function fail(w: VueWrapper, code: number): Promise<void> {
    const video = w.get('[data-test="review-video"]')
    Object.defineProperty(video.element, 'error', { configurable: true, value: { code } })
    await video.trigger('error')
    await vi.waitFor(() => expect(w.find('[data-test="review-player-cannot"]').exists()).toBe(true))
  }
  const text = (w: VueWrapper) => w.get('[data-test="review-player-cannot"] p').text()
  const blocked = (rule: string) => {
    const e = new Event('securitypolicyviolation')
    Object.assign(e, { effectiveDirective: rule, blockedURI: SIGNED })
    document.dispatchEvent(e)
  }
  const LOAD = 'The clip could not be loaded. Try again.'
  const FORMAT = "This browser can't play this clip. Download it to watch."

  it('the security header blocked the video: a failed load, and no test request is made', async () => {
    const fetched = vi.fn()
    vi.stubGlobal('fetch', fetched)
    const { w } = await player()
    blocked('media-src')
    await fail(w, 4)
    expect(text(w)).toBe(LOAD)
    expect(fetched).not.toHaveBeenCalled()
  })

  it('the address does not answer at all: a failed load; the client is told whom to tell', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))
    const { w } = await player({ forClient: true })
    await fail(w, 4)
    expect(text(w)).toBe(`${LOAD} If it keeps happening, tell your agency.`)
  })

  it('the store says no (a dead link): a failed load', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, type: 'cors' }))
    const { w } = await player()
    await fail(w, 4)
    expect(text(w)).toBe(LOAD)
  })

  it('the file is there and the browser cannot show it: the format sentence', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, type: 'cors' }))
    const { w } = await player()
    await fail(w, 4)
    expect(text(w)).toBe(FORMAT)
    expect(w.find('[data-test="review-player-retry"]').exists()).toBe(false)
  })

  it('the store answers only the plain form (it does not name this site): still the format sentence', async () => {
    const fetched = vi
      .fn()
      .mockRejectedValueOnce(new TypeError('cors'))
      .mockResolvedValueOnce({ ok: false, type: 'opaque' })
    vi.stubGlobal('fetch', fetched)
    const { w } = await player()
    await fail(w, 4)
    expect(text(w)).toBe(FORMAT)
    expect(fetched.mock.calls.map((c) => (c[1] as RequestInit).mode)).toEqual(['cors', 'no-cors'])
  })

  it('only the test request was blocked: nothing was learnt, the format sentence stands', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => {
        blocked('connect-src')
        throw new TypeError('blocked')
      }),
    )
    const { w } = await player()
    await fail(w, 4)
    expect(text(w)).toBe(FORMAT)
  })

  it.each([
    [3, FORMAT],
    [2, LOAD],
  ])('media error %i says it by itself: no test request', async (code, sentence) => {
    const fetched = vi.fn()
    vi.stubGlobal('fetch', fetched)
    const { w } = await player()
    await fail(w, code)
    expect(text(w)).toBe(sentence)
    expect(fetched).not.toHaveBeenCalled()
  })

  it('Try again asks for a NEW link and shows the video again', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('x')))
    const { w, play } = await player()
    await fail(w, 4)
    await w.get('[data-test="review-player-retry"]').trigger('click')
    await flushPromises()
    expect(play).toHaveBeenCalledTimes(2)
    expect(w.find('[data-test="review-video"]').exists()).toBe(true)
  })

  it('the signed address reaches no log, no text on the page and no unhandled error', async () => {
    const said: unknown[] = []
    for (const k of ['log', 'info', 'warn', 'error', 'debug'] as const)
      vi.spyOn(console, k).mockImplementation((...a) => void said.push(...a))
    const loose = vi.fn()
    process.on('unhandledRejection', loose)
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError(`Failed to fetch ${SIGNED}`)))
    try {
      const { w } = await player()
      blocked('connect-src')
      await fail(w, 4)
      await flushPromises()
      expect(text(w)).toBe(LOAD)
      expect(document.body.innerHTML).not.toContain('Signature')
      expect(document.body.innerHTML).not.toContain('AKIDEXAMPLE')
      expect(document.body.innerHTML).not.toContain('store.example.test')
      expect(said.map(String).join(' ')).not.toMatch(/Signature|AKIDEXAMPLE|store\.example/)
      expect(loose).not.toHaveBeenCalled()
    } finally {
      process.off('unhandledRejection', loose)
    }
  })

  it('the watch never reads the blocked address', () => {
    const watch = watchBlocked('media-src')
    const e = new Event('securitypolicyviolation')
    const read = vi.fn(() => SIGNED)
    Object.defineProperty(e, 'effectiveDirective', { value: 'media-src' })
    Object.defineProperty(e, 'blockedURI', { get: read })
    document.dispatchEvent(e)
    expect(watch.seen()).toBe(true)
    expect(read).not.toHaveBeenCalled()
    watch.stop()
    const after = watchBlocked('connect-src')
    document.dispatchEvent(e)
    expect(after.seen()).toBe(false)
    after.stop()
  })
})

describe('B6: the comments of a questionnaire question, in both apps', () => {
  const CSS = readFileSync(path.resolve(__dirname, '../../src/styles.css'), 'utf8')
  const thread = (variant?: 'agency') =>
    mount(QuestionThread, {
      props: { api: {}, anchor: { kind: 'question', key: 'brand' }, variant } as never,
      global: { plugins: [i18n()] },
    })
  it.each([undefined, 'agency'] as const)(
    'the thread carries the coloured class (%s)',
    (variant) => {
      expect(thread(variant).get('[data-test="cv-qt"]').classes()).toContain('cv-qt')
    },
  )
  it('that class is given the primary colour and the text that goes on it', () => {
    const block = CSS.match(/\.cv-qt \{([^}]*)\}/)?.[1] ?? ''
    expect(block).toContain('--cv-accent: rgb(var(--v-theme-primary))')
    expect(block).toContain('--cv-on-accent: rgb(var(--v-theme-on-primary))')
  })
})

describe('B7: the picture viewer', () => {
  beforeEach(() => (document.documentElement.style.overflow = ''))
  it('the page behind does not scroll while it is open, and scrolls again after', () => {
    const w = mount(ImageViewer, {
      props: {
        api: { image: vi.fn(async () => ({ src: 'data:,' })) },
        items: [{ spec: { kind: 'concept', id: 'i1' }, name: 'A' }],
        start: 0,
      } as never,
      global: { plugins: [i18n()] },
    })
    expect(document.documentElement.style.overflow).toBe('hidden')
    w.unmount()
    expect(document.documentElement.style.overflow).toBe('')
  })
})

describe('C2: a concept sent again says what changed', () => {
  const card = (over: Partial<CvConcept>): VueWrapper =>
    mount(ConceptCard, {
      props: { api: fakeApi(), market: 'M1', concept: concept(over) },
      global: { plugins: [i18n()] },
    }) as unknown as VueWrapper
  const marks = (w: VueWrapper): string[] =>
    w.findAll('[data-test^="cv-changed-"]').map((m) => m.attributes('data-test')!.slice(11))

  it('"Updated by <agency> on <date>", and a mark on each field that differs and on no other', () => {
    const w = card({
      hook: 'New hook',
      cta: 'Buy',
      updated: { at: '2026-12-20T10:00:00Z', by: 'Studio North', fields: ['title', 'hook'] },
    })
    expect(w.get('[data-test="cv-concept-updated"]').text()).toBe(
      'Updated by Studio North on Dec 20',
    )
    expect(marks(w)).toEqual(['title', 'hook'])
    expect(w.get('[data-row="hook"] [data-test="cv-changed-hook"]').text()).toBe('Updated')
    expect(w.find('[data-row="cta"]').exists()).toBe(true)
  })

  it('a field that was emptied keeps its row and says Removed', () => {
    const w = card({
      cta: null,
      hook: null,
      key_points: [],
      images: [],
      links: [],
      updated: { at: '2026-12-20T10:00:00Z', by: 'S', fields: ['cta', 'key_points', 'links'] },
    })
    expect(w.get('[data-row="cta"]').text()).toContain('Removed')
    expect(w.get('[data-row="keyPoints"]').text()).toContain('Removed')
    expect(w.get('[data-test="cv-concept-refs"]').text()).toContain('Removed')
    expect(w.find('[data-row="hook"]').exists()).toBe(false)
  })

  it.each([[null], [undefined]])(
    'a first sending or an answered one (%s): no line, no mark',
    (updated) => {
      const w = card({ hook: 'A hook', updated })
      expect(w.find('[data-row="hook"]').exists()).toBe(true)
      expect(w.find('[data-test="cv-concept-updated"]').exists()).toBe(false)
      expect(marks(w)).toEqual([])
    },
  )
})
