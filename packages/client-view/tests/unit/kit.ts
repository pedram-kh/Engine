import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import { vi } from 'vitest'

import { ClientWave, ClientViewError, clientViewEnglish, type ClientViewApi } from '../../src'
import type { WaveSelection } from '../../src'
import type { CvConcept, CvCreator, CvHeader, CvScript } from '../../src'

export function i18n() {
  return createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: { en: { cv: clientViewEnglish } },
  })
}

export const HEADER: CvHeader = {
  id: 'w1',
  name: 'Spring push',
  usps: { shared: true, count: 3, approved: null },
  markets: [
    {
      id: 'm1',
      code: 'SK',
      name: 'Slovakia',
      sections: [
        { section: 'personas', shared: true, count: 2, approved: null },
        { section: 'matrix', shared: false, count: null, approved: null },
        { section: 'concepts', shared: true, count: 3, approved: 1 },
        { section: 'creators', shared: true, count: 2, approved: 2 },
        { section: 'scripts', shared: true, count: 2, approved: 0 },
      ],
    },
    {
      id: 'm2',
      code: 'RO',
      name: 'Romania',
      sections: [{ section: 'concepts', shared: true, count: 0, approved: 0 }],
    },
  ],
}

export const FACTS = { answer: null, history: [], comments: { open: 0, resolved: 0 } }

export const HOSTILE = '<img src=x onerror=alert(1)><b>bold</b>'

export function concept(over: Partial<CvConcept> = {}): CvConcept {
  return {
    id: 'c1',
    number: 1,
    copy: 1,
    changed_since_approval: false,
    ...FACTS,
    title: 'One Order, No Drama',
    status: 'awaiting',
    decided_at: null,
    persona: { code: 'P1', title: 'The Office Lunch Organiser', color_key: 'violet' },
    funnel_stage: 'mofu',
    funnel_note: 'consideration',
    angle: 'Selection',
    primary_message: 'One order for everyone',
    hook: 'Meeting at twelve',
    format_visual: null,
    key_points: ['0 € delivery', 'No hidden fee'],
    cta: 'Order now',
    usps: [{ title: 'Selection', color_key: 'blue' }],
    images: [{ id: 'i1', has_thumbnail: true }],
    links: [
      { url: 'https://tiktok.com/x', title: 'TikTok example', domain: 'tiktok.com' },
      { url: 'javascript:alert(1)', title: 'Bad', domain: 'x' },
    ],
    ...over,
  }
}

export function creator(over: Partial<CvCreator> = {}): CvCreator {
  return {
    id: 'k1',
    slot_code: 'SK1',
    name: 'Lucia Horváthová',
    verified: true,
    country_code: 'SK',
    region: 'Bratislava',
    age: 29,
    primary_language: 'sk',
    categories: ['Lifestyle', 'Food'],
    persona: { code: 'P1', title: 'The Office Lunch Organiser' },
    example_links: [{ url: 'https://tiktok.com/a', domain: 'tiktok.com' }],
    has_photo: true,
    decision: null,
    ...FACTS,
    scripts: [
      {
        id: 's1',
        number: 1,
        version: 2,
        sent_at: '2026-11-28T10:00:00Z',
        decision: null,
        answer: null,
        comments: { open: 0, resolved: 0 },
      },
    ],
    ...over,
  }
}

export const SCRIPT: CvScript = {
  id: 's1',
  number: 1,
  version: 2,
  sent_at: '2026-11-28T10:00:00Z',
  creator_name: 'Lucia Horváthová',
  languages: ['en', 'sk'],
  brief: {
    persona: { code: 'P1', title: 'The Office Lunch Organiser', color_key: 'violet' },
    usps: [{ title: 'Selection', color_key: 'blue', level: 'priority' }],
    angle: null,
    duration_seconds: 20,
    setting: 'An open-plan office at noon',
  },
  hooks: [
    {
      ref: 'hook-ref-a',
      letter: 'A',
      shot_type: 'close_up',
      visual_description: 'A calendar close-up',
      audio: { en: 'Meeting at twelve', sk: 'Stretnutie o dvanástej' },
      overlay: {},
      images: [{ id: 'h1', has_thumbnail: false }],
    },
  ],
  lines: [
    {
      ref: 'line-ref-1',
      number: 1,
      cta: false,
      shot_type: null,
      visual_description: null,
      texts: { en: 'Line one', sk: 'Riadok jedna' },
      broll: [{ code: '1_1', shot_type: 'screen_recording', description: 'Filtering vegan' }],
      images: [],
    },
  ],
  decision: null,
  ...FACTS,
}

export function fakeApi(over: Partial<ClientViewApi> = {}): ClientViewApi {
  return {
    header: vi.fn(async () => HEADER),
    usps: vi.fn(async () => ({
      data: {
        audience_title: 'Office workers',
        usps: [
          {
            id: 'u1',
            color_key: 'blue',
            position: 1,
            title: 'Selection',
            explainer: 'Many places',
          },
        ],
      },
      meta: FACTS,
    })),
    personas: vi.fn(async () => ({ data: [], meta: FACTS })),
    matrix: vi.fn(async () => ({ data: { usps: [], personas: [], cells: [] }, meta: FACTS })),
    concepts: vi.fn(async () => ({ data: [concept()], meta: { total: 1, approved: 0 } })),
    creators: vi.fn(async () => [creator()]),
    script: vi.fn(async () => SCRIPT),
    image: vi.fn(async () => ({ src: 'data:image/gif;base64,R0lGODlhAQABAAAAACw=' })),
    ...over,
  }
}

export async function mountWave(
  api: ClientViewApi,
  selection: Partial<WaveSelection> = {},
): Promise<{ w: VueWrapper; updates: WaveSelection[] }> {
  const updates: WaveSelection[] = []
  const w = mount(ClientWave, {
    props: {
      api,
      modelValue: { section: null, market: null, creator: null, script: null, ...selection },
      'onUpdate:modelValue': (s: WaveSelection) => updates.push(s),
    },
    global: { plugins: [i18n()] },
    attachTo: document.body,
  })
  await flushPromises()
  return { w, updates }
}

export const notFound = () => Promise.reject(new ClientViewError(404))
