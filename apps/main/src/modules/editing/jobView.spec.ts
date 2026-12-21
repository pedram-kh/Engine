import { describe, expect, it, vi } from 'vitest'
import type { EditingFootageBlock, EditingJobRow, EditingScriptContent } from '@catalyst/api-client'

import {
  JOB_STATES,
  JOB_STATE_TONES,
  allFileIds,
  downloadOneByOne,
  formatDay,
  jobStateKey,
  matchesSearch,
  releasable,
  scriptBlocks,
  scriptLanguages,
  specIsEmpty,
} from './jobView'

const content: EditingScriptContent = {
  languages: ['en', 'sk'],
  hooks: [
    { ref: 'h2', position: 2, letter: 'B', texts: { audio: { en: 'Hello B', sk: 'Ahoj B' } } },
    {
      ref: 'h1',
      position: 1,
      letter: 'A',
      texts: { audio: { en: 'Hello A' }, overlay: { en: 'Tap' } },
    },
  ],
  lines: [
    {
      ref: 'l1',
      position: 1,
      number: 2,
      texts: { en: 'Body' },
      broll: [
        { ref: 'b1', position: 1, code: '2_1', description: 'Filter' },
        { position: 2, code: '2_2', description: 'Basket' },
      ],
    },
    { ref: 'l2', position: 2, number: 3, cta: true, texts: { en: 'Order now' } },
  ],
}

const footage: EditingFootageBlock[] = [
  {
    kind: 'hook',
    ref: 'h1',
    code: 'A',
    position: 1,
    said_text: 'I said A',
    files: [{ id: 'F1', lane: 'video', container: 'mp4', bytes: 10 }],
  },
  {
    kind: 'line',
    ref: 'l1',
    code: '2',
    position: 1,
    said_text: null,
    files: [{ id: 'F2', lane: 'video', container: 'mov', bytes: 20 }],
  },
  {
    kind: 'broll',
    ref: 'b1',
    code: '2_1',
    position: 1,
    said_text: null,
    files: [{ id: 'F3', lane: 'video', container: 'mp4', bytes: 5 }],
  },
  {
    kind: 'broll',
    ref: 'l1#2_2',
    code: '2_2',
    position: 2,
    said_text: null,
    files: [{ id: 'F4', lane: 'video', container: 'mp4', bytes: 5 }],
  },
]

describe('scriptBlocks', () => {
  const blocks = scriptBlocks(content, footage)

  it('walks the frozen script in its own order: hooks by position, then each line followed by its B-roll', () => {
    expect(blocks.map((b) => b.key)).toEqual([
      'hook|h1',
      'hook|h2',
      'line|l1',
      'broll|b1',
      'broll|l1#2_2',
      'line|l2',
    ])
  })

  it(`puts each block's approved clips beside it, matched by kind and ref`, () => {
    expect(blocks.find((b) => b.key === 'hook|h1')?.files.map((f) => f.id)).toEqual(['F1'])
    expect(blocks.find((b) => b.key === 'line|l1')?.files.map((f) => f.id)).toEqual(['F2'])
    expect(blocks.find((b) => b.key === 'broll|b1')?.files.map((f) => f.id)).toEqual(['F3'])
  })

  it('matches a B-roll frozen without a ref by "{line ref}#{code}", as the footage slots do', () => {
    expect(blocks.find((b) => b.key === 'broll|l1#2_2')?.files.map((f) => f.id)).toEqual(['F4'])
  })

  it(`a block with no approved clip has none (never another block's)`, () => {
    expect(blocks.find((b) => b.key === 'hook|h2')?.files).toEqual([])
    expect(blocks.find((b) => b.key === 'line|l2')?.files).toEqual([])
  })

  it('numbers the ads by hook (Ad 1, Ad 2); lines belong to every ad', () => {
    expect(blocks.find((b) => b.key === 'hook|h1')?.adNumber).toBe(1)
    expect(blocks.find((b) => b.key === 'hook|h2')?.adNumber).toBe(2)
    expect(blocks.find((b) => b.key === 'line|l1')?.adNumber).toBeNull()
  })

  it(`carries the creator's "what I actually said" text and the call-to-action mark`, () => {
    expect(blocks.find((b) => b.key === 'hook|h1')?.saidText).toBe('I said A')
    expect(blocks.find((b) => b.key === 'line|l2')?.cta).toBe(true)
    expect(blocks.find((b) => b.key === 'hook|h1')?.overlay).toEqual({ en: 'Tap' })
  })
})

describe('scriptLanguages', () => {
  it('puts the local languages first and English last', () => {
    expect(scriptLanguages(content)).toEqual(['sk', 'en'])
  })

  it('is English alone when the script has no local language', () => {
    expect(scriptLanguages({ languages: ['en'] })).toEqual(['en'])
    expect(scriptLanguages({})).toEqual(['en'])
  })
})

describe('formatDay', () => {
  it('writes a calendar day without letting a time zone move it', () => {
    expect(formatDay('2026-10-17', 'en-GB')).toBe('Sat 17 Oct')
  })

  it('is null for no day or a malformed one', () => {
    expect(formatDay(null, 'en')).toBeNull()
    expect(formatDay('17/10/2026', 'en')).toBeNull()
  })
})

describe('matchesSearch', () => {
  const row = {
    creator: { name: 'Lucia Horváthová', market: { id: 'm', name: 'Slovakia', code: 'SK' } },
    brand: { id: 'b', name: 'Bolt Food' },
    wave: { id: 'w', name: 'Wave 7' },
    script_number: 1,
  } as unknown as EditingJobRow

  it('finds a job by creator, brand, wave, market or script number', () => {
    expect(matchesSearch(row, 'lucia')).toBe(true)
    expect(matchesSearch(row, 'bolt')).toBe(true)
    expect(matchesSearch(row, 'wave 7')).toBe(true)
    expect(matchesSearch(row, 'sk')).toBe(true)
    expect(matchesSearch(row, 'script 1')).toBe(true)
  })

  it('does not find it by something it does not show', () => {
    expect(matchesSearch(row, 'wolt')).toBe(false)
  })
})

describe('job states', () => {
  it('gives every state a tone', () => {
    for (const s of JOB_STATES) expect(JOB_STATE_TONES[s]).toBeTruthy()
  })

  it('reads "Script removed" when the script left the brief, whatever the state', () => {
    expect(jobStateKey({ state: 'editing', script_removed: true })).toBe(
      'app.editing.state.script_removed',
    )
    expect(jobStateKey({ state: 'editing', script_removed: false })).toBe(
      'app.editing.state.editing',
    )
  })
})

describe('allFileIds', () => {
  it('lists the clips in page order, then the extra files', () => {
    expect(
      allFileIds({
        footage,
        extras: [{ id: 'E1', kind: 'photo', container: 'jpg', bytes: 1, note: null }],
      }),
    ).toEqual(['F1', 'F2', 'F3', 'F4', 'E1'])
  })
})

describe('downloadOneByOne (ruling Q9)', () => {
  it('asks for each link just before its own download, one after another', async () => {
    const order: string[] = []
    const fetchLink = vi.fn(async (id: string) => {
      order.push(`link:${id}`)
      return `https://x/${id}`
    })
    const follow = vi.fn((url: string) => order.push(`follow:${url}`))
    const result = await downloadOneByOne(['a', 'b'], fetchLink, () => undefined, 0, follow)
    expect(result).toEqual({ done: 2, failed: false })
    expect(order).toEqual(['link:a', 'follow:https://x/a', 'link:b', 'follow:https://x/b'])
  })

  it('stops at the first failed link and says how far it got', async () => {
    const fetchLink = vi.fn(async (id: string) => {
      if (id === 'b') throw new Error('expired')
      return `https://x/${id}`
    })
    const follow = vi.fn()
    const result = await downloadOneByOne(['a', 'b', 'c'], fetchLink, () => undefined, 0, follow)
    expect(result).toEqual({ done: 1, failed: true })
    expect(follow).toHaveBeenCalledTimes(1)
    expect(fetchLink).toHaveBeenCalledTimes(2)
  })
})

describe('staging walk part 4: what may be released, and what counts as empty settings', () => {
  const held = { held: true, state: 'ready' as const, script_removed: false }
  it.each([
    [held, true],
    [{ ...held, held: false }, false],
    [{ ...held, state: 'on_hold' as const }, false],
    [{ ...held, script_removed: true }, false],
  ])('%j → %s', (job, may) => {
    expect(releasable(job)).toBe(may)
  })

  const empty = {
    aspect_ratios: ['9:16' as const],
    min_seconds: null,
    max_seconds: null,
    subtitles: null,
    placement: '  ',
    end_card: null,
    edits_due_days_before_go_live: 5,
    revision: 1,
  }
  it('a due-days number alone is still empty', () => {
    expect(specIsEmpty(empty)).toBe(true)
  })
  it.each([
    { min_seconds: 10 },
    { max_seconds: 30 },
    { subtitles: 'Burned-in' },
    { placement: 'Reels' },
    { end_card: 'Logo' },
    { aspect_ratios: ['9:16' as const, '1:1' as const] },
  ])('%j fills them in', (one) => {
    expect(specIsEmpty({ ...empty, ...one })).toBe(false)
  })
})
