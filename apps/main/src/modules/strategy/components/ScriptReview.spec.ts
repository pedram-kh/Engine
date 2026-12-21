/**
 * PL-3.3 — a script's status, versions and the client's decision in the Scripts step: the bar and the rail by status, the moves, the
 * send confirmation (frozen version N, "Send new version"), the head's "v2" and amber "Approved v2 · edited since", the decision
 * dialog by role (staff never see the action), the versions list and the read-only version with its "changed since" marks, the
 * notes count in the rail, the archive note about versions, and every new dialog opened, closed and quickly reopened.
 */
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    scripts: vi.fn(),
    script: vi.fn(),
    moveScriptStatus: vi.fn(),
    sendScript: vi.fn(),
    saveHook: vi.fn(),
    scriptVersions: vi.fn(),
    scriptVersion: vi.fn(),
    decideScript: vi.fn(),
    archiveScript: vi.fn(),
    archivedScripts: vi.fn(),
    listNotes: vi.fn(),
    imageBlob: vi.fn(),
    scriptLanguages: vi.fn(),
  },
}))

import { strategyApi } from '../api/strategy.api'
import { BRAND_ULID, makeSummary, mkt, mountStrategy, WAVE_ULID } from '../strategyTestKit'
import {
  afterHookSave,
  CONCEPT_REF,
  HOOK_ID,
  makeHook,
  makeOverview,
  makeRailCreator,
  makeScript,
  makeVersion,
  SCRIPT_ID,
} from '../scriptsTestKit'
import ScriptsStep from './ScriptsStep.vue'

const ROUTE = `/brands/${BRAND_ULID}/waves/${WAVE_ULID}/strategy/scripts`
const SK = mkt('SK', 1)
type Role = 'agency_admin' | 'agency_manager' | 'agency_staff'
type Review = ReturnType<typeof makeScript>['review']

const Host = defineComponent({
  props: { summary: { type: Object, required: true } },
  setup(props) {
    return () => h(VLayout, null, () => h(ScriptsStep, { summary: props.summary as never }))
  },
})

let current: { element: Element; unmount: () => void } | null = null
const q = (s: string) =>
  current?.element.querySelector<HTMLElement>(s) ?? document.body.querySelector<HTMLElement>(s)
const text = (s: string): string => q(s)?.textContent?.replace(/\s+/g, ' ').trim() ?? ''
async function click(selector: string): Promise<void> {
  const el = q(selector)
  if (el === null) throw new Error(`no ${selector}`)
  el.click()
  await flushPromises()
}
async function typeIn(selector: string, value: string): Promise<void> {
  const el = q(selector) as HTMLInputElement | HTMLTextAreaElement | null
  if (el === null) throw new Error(`no ${selector}`)
  el.value = value
  el.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}

function refusal(status: number, code: string): ApiError {
  return ApiError.fromEnvelope(status, { errors: [{ code, title: 'x' }] })
}

const review = (over: Partial<Review> = {}): Review => ({
  latest_version: null,
  edited_since_version: false,
  versions: 0,
  approved_version: null,
  ...over,
})

async function mountStep(
  script: ReturnType<typeof makeScript>,
  opts: { role?: Role; rail?: ReturnType<typeof makeRailCreator>[]; portal?: boolean } = {},
) {
  const rail = opts.rail ?? [makeRailCreator(1, [1])]
  vi.mocked(strategyApi.scripts).mockResolvedValue({ data: makeOverview(SK.market, rail) })
  vi.mocked(strategyApi.script).mockResolvedValue({ data: script })
  vi.mocked(strategyApi.listNotes).mockResolvedValue({ data: [] } as never)
  vi.mocked(strategyApi.scriptLanguages).mockResolvedValue({
    data: { languages: [], limit: 3 },
  } as never)
  const w = await mountStrategy(
    Host,
    { summary: makeSummary({ markets: [SK, mkt('RO', 0)] }) },
    {
      role: opts.role ?? 'agency_admin',
      route: ROUTE,
      ...(opts.portal === undefined
        ? {}
        : { portal: opts.portal, strategy: true, creatorsScripts: true }),
    },
  )
  await flushPromises()
  current = w
  return w
}

beforeEach(() => {
  vi.clearAllMocks()
  document.body.innerHTML = ''
})

describe('the bar and the rail', () => {
  it('draws the five statuses: the pill in the bar and the label with its dot in the rail', async () => {
    const cases = [
      ['draft', 'Draft', 'neutral'],
      ['internal_review', 'Internal review', 'info'],
      ['client_review', 'Client review', 'warning'],
      ['changes_requested', 'Changes requested', 'warning'],
      ['approved', 'Approved', 'success'],
    ] as const
    for (const [status, label, tone] of cases) {
      const w = await mountStep(makeScript(1, { status }), {
        rail: [
          makeRailCreator(1, [1], {
            scripts: [
              {
                id: SCRIPT_ID(1),
                number: 1,
                status,
                review: review(),
                notes: 0,
                hooks: 3,
                duration_seconds: 30,
                revision: 1,
                updated_at: '2026-11-24T09:00:00.000000Z',
              },
            ],
          }),
        ],
      })
      expect(text('[data-test="script-status-pill"]')).toBe(label)
      expect(q('[data-test="script-status-pill"]')?.getAttribute('data-status')).toBe(status)
      expect(text(`[data-test="rail-status-${SCRIPT_ID(1)}"]`)).toContain(label)
      // PL-3.3 fix 1c: the status text carries the colour too, not only the dot.
      expect(
        q(`[data-test="rail-status-${SCRIPT_ID(1)}"]`)?.classList.contains(
          `srail__status--${tone}`,
        ),
      ).toBe(true)
      w.unmount()
    }
  })

  it('shows the version and the amber "edited" marker in the rail, and the notes count', async () => {
    await mountStep(
      makeScript(1, {
        status: 'client_review',
        review: review({ latest_version: 2, versions: 2, edited_since_version: true }),
      }),
      {
        rail: [
          makeRailCreator(1, [1], {
            scripts: [
              {
                id: SCRIPT_ID(1),
                number: 1,
                status: 'client_review',
                review: review({ latest_version: 2, versions: 2, edited_since_version: true }),
                notes: 3,
                hooks: 3,
                duration_seconds: 30,
                revision: 1,
                updated_at: '2026-11-24T09:00:00.000000Z',
              },
            ],
          }),
        ],
      },
    )
    expect(text(`[data-test="rail-status-${SCRIPT_ID(1)}"]`)).toContain('v2')
    expect(q(`[data-test="rail-edited-${SCRIPT_ID(1)}"]`)).not.toBeNull()
    expect(text(`[data-test="rail-notes-${SCRIPT_ID(1)}"]`)).toBe('3')
  })

  it('head: "v2", and "Approved v2 · edited since" in amber only when the live script moved on', async () => {
    await mountStep(
      makeScript(1, {
        status: 'approved',
        review: review({
          latest_version: 2,
          versions: 2,
          approved_version: 2,
          edited_since_version: true,
        }),
      }),
    )
    expect(text('[data-test="script-version"]')).toBe('v2')
    expect(text('[data-test="script-approved-edited"]')).toBe('Approved v2 · edited since')
  })

  it('head: an approved script that was not edited shows the version and no amber note', async () => {
    await mountStep(
      makeScript(1, {
        status: 'approved',
        review: review({ latest_version: 2, versions: 2, approved_version: 2 }),
      }),
    )
    expect(text('[data-test="script-version"]')).toBe('v2')
    expect(q('[data-test="script-approved-edited"]')).toBeNull()
    expect(q('[data-test="script-edited-since"]')).toBeNull()
  })

  it('editing never locks a field: every block stays an editable box in every status', async () => {
    for (const status of ['client_review', 'approved', 'changes_requested'] as const) {
      const w = await mountStep(
        makeScript(1, { status, review: review({ latest_version: 1, versions: 1 }) }),
      )
      expect(q(`[data-test="script-hook-audio-${HOOK_ID(1)}"] textarea`)).not.toBeNull()
      expect(q(`[data-test="script-hook-audio-${HOOK_ID(1)}"] textarea[disabled]`)).toBeNull()
      w.unmount()
    }
  })
})

describe('moves', () => {
  it('Draft to Internal review sends the status the page saw, then the rail reads again', async () => {
    const after = makeScript(1, { status: 'internal_review' })
    vi.mocked(strategyApi.moveScriptStatus).mockResolvedValue({ data: after })
    await mountStep(makeScript(1))
    await click('[data-test="script-move-internal_review"]')
    expect(strategyApi.moveScriptStatus).toHaveBeenCalledWith(
      expect.anything(),
      SCRIPT_ID(1),
      'internal_review',
      'draft',
    )
    expect(q('[data-test="script-status-pill"]')?.getAttribute('data-status')).toBe(
      'internal_review',
    )
    expect(vi.mocked(strategyApi.scripts).mock.calls.length).toBeGreaterThan(1)
  })

  it('a move somebody else made shows the plain message and reads the script again', async () => {
    vi.mocked(strategyApi.moveScriptStatus).mockRejectedValue(refusal(409, 'script.status_changed'))
    await mountStep(makeScript(1))
    await click('[data-test="script-move-internal_review"]')
    expect(text('[data-test="script-action-error"]')).toContain('Someone else moved this script')
  })

  it('Client review, Approved and Changes requested are never offered as a move', async () => {
    await mountStep(
      makeScript(1, {
        status: 'changes_requested',
        review: review({ latest_version: 1, versions: 1 }),
      }),
    )
    const moves = [...(current?.element.querySelectorAll('[data-test^="script-move-"]') ?? [])].map(
      (e) => e.getAttribute('data-test'),
    )
    expect(moves).toEqual(['script-move-internal_review', 'script-move-draft'])
  })
})

describe('send', () => {
  it('asks first and says that a frozen version 1 will be made; confirming sends and moves to client review', async () => {
    const sent = makeScript(1, {
      status: 'client_review',
      review: review({ latest_version: 1, versions: 1 }),
    })
    vi.mocked(strategyApi.sendScript).mockResolvedValue({
      data: makeVersion(sent, 1),
      meta: { script: sent },
    })
    await mountStep(makeScript(1))
    expect(text('[data-test="script-send"]')).toBe('Send to client')
    await click('[data-test="script-send"]')
    expect(strategyApi.sendScript).not.toHaveBeenCalled()
    expect(text('[data-test="script-send-dialog"]')).toContain('version 1')
    expect(text('[data-test="script-send-dialog"]')).toContain('nothing gets locked')
    await click('[data-test="script-send-dialog"] .v-btn--variant-flat')
    expect(strategyApi.sendScript).toHaveBeenCalledTimes(1)
    expect(q('[data-test="script-status-pill"]')?.getAttribute('data-status')).toBe('client_review')
    expect(text('[data-test="script-version"]')).toBe('v1')
  })

  it('no concept: Send is off and the bar says why; with one it is on (control)', async () => {
    const old = makeScript(1)
    old.brief = { ...old.brief, concept: null }
    const w = await mountStep(old)
    expect((q('[data-test="script-send"]') as HTMLButtonElement).disabled).toBe(true)
    expect(text('[data-test="script-editor"]')).toContain(
      'Choose a concept before you send this script.',
    )
    w.unmount()
    await mountStep(makeScript(1))
    expect((q('[data-test="script-send"]') as HTMLButtonElement).disabled).toBe(false)
    expect(text('[data-test="script-editor"]')).not.toContain('Choose a concept before you send')
  })

  it('the send step warns about a concept the client has not seen, and still sends', async () => {
    const unseen = makeScript(1)
    unseen.brief = { ...unseen.brief, concept: { ...CONCEPT_REF, with_client: false } }
    vi.mocked(strategyApi.sendScript).mockResolvedValue({
      data: makeVersion(unseen, 1),
      meta: { script: unseen },
    })
    await mountStep(unseen, { portal: true })
    await click('[data-test="script-send"]')
    expect(text('[data-test="script-send-concept-unseen"]')).toBe(
      'The client has not seen this concept yet.',
    )
    await click('[data-test="script-send-dialog"] .v-btn--variant-flat')
    expect(strategyApi.sendScript).toHaveBeenCalledTimes(1)
  })

  it.each([
    ['the client has it', true, true],
    ['no client portal', false, false],
  ])('no such warning: %s', async (_n, portal, withClient) => {
    const s = makeScript(1)
    s.brief = { ...s.brief, concept: { ...CONCEPT_REF, with_client: withClient } }
    await mountStep(s, { portal })
    await click('[data-test="script-send"]')
    expect(q('[data-test="script-send-dialog"]')).not.toBeNull()
    expect(q('[data-test="script-send-concept-unseen"]')).toBeNull()
  })

  it('after a version exists the action reads "Send new version" and the dialog names version 3', async () => {
    await mountStep(
      makeScript(1, {
        review: review({ latest_version: 2, versions: 2, edited_since_version: true }),
      }),
    )
    expect(text('[data-test="script-send"]')).toBe('Send new version')
    await click('[data-test="script-send"]')
    expect(text('[data-test="script-send-dialog"]')).toContain('version 3')
  })

  // PL-3.3 close-out (R2): the version is frozen from what the server has, so text still in the debounce is saved first.
  describe.each([
    ['Send to client', () => makeScript(1)],
    [
      'Send new version',
      () => makeScript(1, { review: review({ latest_version: 2, versions: 2 }) }),
    ],
  ])('"%s" flushes the editor\'s unsaved blocks first', (label, make) => {
    it('saves the typed text, then sends (in that order)', async () => {
      const script = make()
      vi.mocked(strategyApi.saveHook).mockResolvedValue({
        data: afterHookSave(script, HOOK_ID(1), {
          texts: { audio: { en: 'typed now' }, overlay: {} },
        }),
      })
      vi.mocked(strategyApi.sendScript).mockResolvedValue({
        data: makeVersion(script, 3),
        meta: { script },
      })
      await mountStep(script)
      expect(text('[data-test="script-send"]')).toBe(label)
      await typeIn(`[data-test="script-hook-audio-${HOOK_ID(1)}"] textarea`, 'typed now')
      expect(strategyApi.saveHook).not.toHaveBeenCalled() // still inside the debounce
      await click('[data-test="script-send"]')
      await click('[data-test="script-send-dialog"] .v-btn--variant-flat')
      expect(strategyApi.saveHook).toHaveBeenCalledTimes(1)
      expect(strategyApi.sendScript).toHaveBeenCalledTimes(1)
      const saved = vi.mocked(strategyApi.saveHook).mock.invocationCallOrder[0] ?? 0
      const sent = vi.mocked(strategyApi.sendScript).mock.invocationCallOrder[0] ?? 0
      expect(saved).toBeLessThan(sent)
    })

    it('does not send when the text could not be saved, and says so in the dialog', async () => {
      const script = make()
      vi.mocked(strategyApi.saveHook).mockRejectedValue(new Error('network'))
      await mountStep(script)
      await typeIn(`[data-test="script-hook-audio-${HOOK_ID(1)}"] textarea`, 'typed now')
      await click('[data-test="script-send"]')
      await click('[data-test="script-send-dialog"] .v-btn--variant-flat')
      expect(strategyApi.sendScript).not.toHaveBeenCalled()
      expect(q('[data-test="script-send-dialog"]')).not.toBeNull()
      expect(text('[data-test="script-send-dialog"]')).toContain('could not be saved yet')
    })
  })

  it('a refusal (images still uploading) is shown in the dialog, which stays open', async () => {
    vi.mocked(strategyApi.sendScript).mockRejectedValue(refusal(422, 'script.images_pending'))
    await mountStep(makeScript(1))
    await click('[data-test="script-send"]')
    await click('[data-test="script-send-dialog"] .v-btn--variant-flat')
    expect(text('[data-test="script-send-dialog"]')).toContain('still uploading')
  })

  it('opens, closes and quickly reopens without keeping the error', async () => {
    vi.mocked(strategyApi.sendScript).mockRejectedValue(refusal(422, 'script.images_pending'))
    await mountStep(makeScript(1))
    await click('[data-test="script-send"]')
    await click('[data-test="script-send-dialog"] .v-btn--variant-flat')
    expect(text('[data-test="script-send-dialog"]')).toContain('still uploading')
    await click('[data-test="script-send-dialog"] .v-btn--variant-text')
    await click('[data-test="script-send"]')
    expect(text('[data-test="script-send-dialog"]')).not.toContain('still uploading')
  })
})

describe('the client decision', () => {
  const sentScript = () =>
    makeScript(1, {
      status: 'client_review',
      review: review({ latest_version: 2, versions: 2 }),
    })

  it('is offered to admin and manager, and never to staff', async () => {
    for (const role of ['agency_admin', 'agency_manager'] as Role[]) {
      const w = await mountStep(sentScript(), { role })
      expect(q('[data-test="script-decide"]')).not.toBeNull()
      w.unmount()
    }
    const w = await mountStep(sentScript(), { role: 'agency_staff' })
    expect(q('[data-test="script-decide"]')).toBeNull()
    expect(q('[data-test="script-send"]')).not.toBeNull()
    w.unmount()
  })

  it('needs a reason; changes requested also needs a comment; the name is optional', async () => {
    vi.mocked(strategyApi.decideScript).mockResolvedValue({})
    await mountStep(sentScript())
    await click('[data-test="script-decide"]')
    expect(text('[data-test="script-decision-dialog"]')).toContain('version 2')
    await click('[data-test="script-decision-save"]')
    expect(strategyApi.decideScript).not.toHaveBeenCalled()
    await typeIn('[data-test="script-decision-name"] input', 'Anna K.')
    await click('[data-test="script-decision-changes"]')
    await click('[data-test="script-decision-save"]')
    expect(strategyApi.decideScript).not.toHaveBeenCalled()
    await typeIn('[data-test="script-decision-reason"] textarea', 'Phone call')
    await click('[data-test="script-decision-save"]')
    expect(strategyApi.decideScript).not.toHaveBeenCalled()
    await typeIn('[data-test="script-decision-comment"] textarea', 'Shorter hook, please')
    await click('[data-test="script-decision-save"]')
    expect(strategyApi.decideScript).toHaveBeenCalledWith(expect.anything(), SCRIPT_ID(1), 2, {
      status: 'changes_requested',
      client_name: 'Anna K.',
      comment: 'Shorter hook, please',
      reason: 'Phone call',
      expected_latest_number: 2,
    })
  })

  it('approved: a reason is enough (no name)', async () => {
    vi.mocked(strategyApi.decideScript).mockResolvedValue({})
    await mountStep(sentScript())
    await click('[data-test="script-decide"]')
    await typeIn('[data-test="script-decision-reason"] textarea', 'Phone call')
    await click('[data-test="script-decision-save"]')
    expect(strategyApi.decideScript).toHaveBeenCalledWith(expect.anything(), SCRIPT_ID(1), 2, {
      status: 'approved',
      note: null,
      reason: 'Phone call',
      expected_latest_number: 2,
    })
  })

  it('a newer version sent meanwhile is explained and nothing is recorded twice', async () => {
    vi.mocked(strategyApi.decideScript).mockRejectedValue(refusal(409, 'script.version_changed'))
    await mountStep(sentScript())
    await click('[data-test="script-decide"]')
    await typeIn('[data-test="script-decision-reason"] textarea', 'Phone call')
    await click('[data-test="script-decision-save"]')
    expect(text('[data-test="script-decision-error"]')).toContain('newer version was sent')
  })

  it('opens, closes and quickly reopens empty', async () => {
    await mountStep(sentScript())
    await click('[data-test="script-decide"]')
    await typeIn('[data-test="script-decision-name"] input', 'Anna K.')
    await click('[data-test="script-decision-cancel"]')
    await click('[data-test="script-decide"]')
    expect((q('[data-test="script-decision-name"] input') as HTMLInputElement).value).toBe('')
  })
})

describe('versions', () => {
  const live = () =>
    makeScript(1, {
      status: 'approved',
      review: review({ latest_version: 2, versions: 2, approved_version: 2 }),
    })
  const summary = (n: number, over = {}) => {
    const { snapshot: _s, decisions: _d, ...rest } = makeVersion(live(), n)
    void _s
    void _d
    return { ...rest, ...over }
  }

  it('lists number, date, who sent it, the decision and the client name; empty says nothing was sent', async () => {
    vi.mocked(strategyApi.scriptVersions).mockResolvedValue({
      data: [
        summary(2, {
          decision: {
            status: 'approved',
            client_name: 'Anna K.',
            recorded_at: '2026-11-26T10:00:00Z',
          },
        }),
        summary(1, {
          decision: {
            status: 'changes_requested',
            client_name: 'Anna K.',
            recorded_at: '2026-11-25T12:00:00Z',
          },
        }),
      ],
    })
    await mountStep(live())
    await click('[data-test="script-versions-open"]')
    expect(text('[data-test="script-version-row-2"]')).toContain('v2')
    expect(text('[data-test="script-version-row-2"]')).toContain('Jess Manager')
    expect(text('[data-test="script-version-decision-2"]')).toBe('Approved')
    expect(text('[data-test="script-version-row-2"]')).toContain('Anna K.')
    expect(text('[data-test="script-version-decision-1"]')).toBe('Changes requested')

    vi.mocked(strategyApi.scriptVersions).mockResolvedValue({ data: [] })
    await click('[data-test="script-versions-close"]')
    await click('[data-test="script-versions-open"]')
    expect(text('[data-test="script-versions-empty"]')).toContain('Nothing has been sent')
  })

  it('opens a version read-only: marked frozen, every language, B-roll as sent, no field, and "changed since" per block', async () => {
    const was = makeScript(1, {
      languages: ['en', 'sk'],
      hooks: [
        makeHook(1, { texts: { audio: { en: 'Old hook', sk: 'Starý háčik' }, overlay: {} } }),
        makeHook(2),
      ],
      lines: [
        {
          id: '01LINE00000000000000000001',
          position: 1,
          number: 2,
          cta: false,
          shot_type: null,
          visual_description: null,
          texts: { en: 'Line text', sk: 'Text riadku' },
          broll: [
            {
              id: '01BR0000000000000000000001',
              position: 1,
              code: '1_1',
              shot_type: 'wide',
              description: 'Kitchen',
            },
          ],
          images: [],
          revision: 1,
        },
      ],
    })
    const now = makeScript(1, {
      status: 'approved',
      review: review({
        latest_version: 1,
        versions: 1,
        approved_version: 1,
        edited_since_version: true,
      }),
      languages: ['en', 'sk'],
      hooks: [
        makeHook(1, { texts: { audio: { en: 'New hook', sk: 'Starý háčik' }, overlay: {} } }),
        makeHook(2),
      ],
      lines: was.lines,
    })
    vi.mocked(strategyApi.scriptVersions).mockResolvedValue({ data: [summary(1)] })
    vi.mocked(strategyApi.scriptVersion).mockResolvedValue({
      data: makeVersion(was, 1, {
        decisions: [
          {
            id: 'D1',
            status: 'changes_requested',
            client_name: 'Anna K.',
            note: null,
            comment: 'Make it shorter',
            comment_removed: false,
            source: 'agency',
            recorded_by: { name: 'Jess Manager' },
            by: 'client' as const,
            behalf_reason: null,
            answer_status: 'approved',
            copy: null,
            recorded_at: '2026-11-25T12:00:00Z',
          },
        ],
      }),
    })
    await mountStep(now)
    await click('[data-test="script-versions-open"]')
    await click('[data-test="script-version-open-1"]')

    const view = q('[data-test="version-view"]')!
    expect(view.getAttribute('data-frozen')).toBe('true')
    expect(text('[data-test="script-version-frozen"]')).toContain('Version 1 is frozen')
    expect(text('[data-test="script-version-comment"]')).toBe('Make it shorter')
    expect(view.textContent).toContain('Old hook')
    expect(view.textContent).toContain('Starý háčik')
    expect(view.textContent).toContain('Text riadku')
    expect(text('[data-test="version-broll"]')).toContain('1_1')
    // Nothing in the frozen view can be typed in or pressed.
    expect(view.querySelector('input, textarea, button, select, [contenteditable]')).toBeNull()
    // The hook that was reworded is marked; the one that is the same is not.
    expect(q(`[data-test="version-changed-${HOOK_ID(1)}"]`)).not.toBeNull()
    expect(q(`[data-test="version-changed-${HOOK_ID(2)}"]`)).toBeNull()
    expect(text('[data-test="version-since"]')).toContain('1')
    // The concept it was sent with, by its name then.
    expect(text('[data-test="version-concept"]')).toBe(CONCEPT_REF.title)
    // Opening it changed nothing in the live script.
    expect(strategyApi.moveScriptStatus).not.toHaveBeenCalled()
    expect(q('[data-test="script-status-pill"]')?.getAttribute('data-status')).toBe('approved')
  })

  it('a scrubbed comment reads "Comment removed"; hostile text is drawn as plain text', async () => {
    const hostile = '<img src=x onerror=alert(1)> {{ 7*7 }}'
    const was = makeScript(1, {
      hooks: [makeHook(1, { texts: { audio: { en: hostile }, overlay: {} } })],
    })
    vi.mocked(strategyApi.scriptVersions).mockResolvedValue({ data: [summary(1)] })
    vi.mocked(strategyApi.scriptVersion).mockResolvedValue({
      data: makeVersion(was, 1, {
        decisions: [
          {
            id: 'D1',
            status: 'changes_requested',
            client_name: hostile,
            note: null,
            comment: null,
            comment_removed: true,
            source: 'agency',
            recorded_by: { name: null },
            by: 'client' as const,
            behalf_reason: null,
            answer_status: 'approved',
            copy: null,
            recorded_at: '2026-11-25T12:00:00Z',
          },
        ],
      }),
    })
    await mountStep(live())
    await click('[data-test="script-versions-open"]')
    await click('[data-test="script-version-open-1"]')
    expect(text('[data-test="script-version-decisions"]')).toContain('Comment removed')
    expect(q('[data-test="version-view"] img')).toBeNull()
    expect(text('[data-test="version-view"]')).toContain(hostile)
    expect(text('[data-test="version-view"]')).not.toContain('49')
  })

  it('back to the list, close and quick reopen start at the list again', async () => {
    vi.mocked(strategyApi.scriptVersions).mockResolvedValue({ data: [summary(1)] })
    vi.mocked(strategyApi.scriptVersion).mockResolvedValue({ data: makeVersion(live(), 1) })
    await mountStep(live())
    await click('[data-test="script-versions-open"]')
    await click('[data-test="script-version-open-1"]')
    expect(q('[data-test="version-view"]')).not.toBeNull()
    await click('[data-test="script-versions-close"]')
    await click('[data-test="script-versions-open"]')
    expect(q('[data-test="version-view"]')).toBeNull()
    expect(q('[data-test="script-versions-list"]')).not.toBeNull()
  })
})

describe('archive says what happens to versions', () => {
  it('names the kept versions only when the script has some', async () => {
    const w = await mountStep(makeScript(1))
    await click('[data-test="script-archive"]')
    expect(text('[data-test="script-archive-dialog"]')).not.toContain('sent to the client')
    w.unmount()
    await mountStep(makeScript(1, { review: review({ latest_version: 1, versions: 1 }) }))
    await click('[data-test="script-archive"]')
    expect(text('[data-test="script-archive-dialog"]')).toContain('sent to the client')
    expect(strategyApi.archiveScript).not.toHaveBeenCalled()
  })
})

describe('the decision is obvious (PL-3.3 fix 1)', () => {
  const HOSTILE = '<img src=x onerror=alert(1)> {{ 7*7 }}\nsecond line'
  const answer = (over: Partial<ReturnType<typeof makeVersion>['decisions'][number]> = {}) => ({
    id: 'D1',
    status: 'changes_requested' as const,
    client_name: 'Anna K.',
    note: null,
    comment: HOSTILE,
    comment_removed: false,
    source: 'agency',
    recorded_by: { name: 'Ada Admin' },
    by: 'client' as const,
    behalf_reason: null,
    answer_status: 'approved',
    copy: null,
    recorded_at: '2026-11-26T10:00:00Z',
    ...over,
  })
  const scriptWith = (status: 'approved' | 'changes_requested' | 'client_review', edited = false) =>
    makeScript(1, {
      status,
      review: review({
        latest_version: 2,
        versions: 2,
        approved_version: status === 'approved' ? 2 : null,
        edited_since_version: edited,
      }),
    })
  function serve(s: ReturnType<typeof makeScript>, decisions: ReturnType<typeof answer>[]): void {
    vi.mocked(strategyApi.scriptVersion).mockResolvedValue({
      data: makeVersion(s, 2, {
        decision: decisions[0]
          ? {
              status: decisions[0].status,
              client_name: decisions[0].client_name,
              recorded_at: decisions[0].recorded_at,
            }
          : null,
        decisions,
      }),
    })
  }

  it('changes requested: amber banner with who, when and the whole comment as plain text; staff sees it too', async () => {
    const s = scriptWith('changes_requested')
    serve(s, [answer()])
    await mountStep(s, { role: 'agency_staff' })
    const banner = q('[data-test="script-decision-banner"]')
    expect(banner?.getAttribute('data-status')).toBe('changes_requested')
    expect(text('[data-test="script-decision-title"]')).toBe('Client requested changes on v2')
    expect(text('[data-test="script-decision-who"]')).toContain('Anna K.')
    expect(text('[data-test="script-decision-who"]')).toContain('Ada Admin')
    expect(q('[data-test="script-decision-comment"]')?.textContent?.trim()).toBe(HOSTILE)
    expect(q('[data-test="script-decision-banner"] img')).toBeNull()
    expect(text('[data-test="script-decision-comment"]')).not.toContain('49')
  })

  it('approved: green banner; edited since says what was approved and does not contradict the head', async () => {
    const s = scriptWith('approved', true)
    serve(s, [answer({ status: 'approved', comment: null })])
    await mountStep(s)
    expect(q('[data-test="script-decision-banner"]')?.getAttribute('data-status')).toBe('approved')
    expect(text('[data-test="script-decision-title"]')).toBe('Client approved v2')
    expect(q('[data-test="script-decision-comment"]')).toBeNull()
    expect(text('[data-test="script-decision-edited"]')).toContain('v2 is what the client approved')
    expect(text('[data-test="script-approved-edited"]')).toContain('Approved v2')
  })

  it('no banner while a version waits for an answer, and no version is read for it', async () => {
    const s = scriptWith('client_review')
    serve(s, [])
    await mountStep(s)
    expect(q('[data-test="script-decision-banner"]')).toBeNull()
    expect(strategyApi.scriptVersion).not.toHaveBeenCalled()
    expect(text('[data-test="script-status-hint"], [data-test="script-editor"]')).not.toContain(
      'Client approved',
    )
  })

  it('a scrubbed comment shows the decision and nothing about the comment', async () => {
    const s = scriptWith('changes_requested')
    serve(s, [answer({ comment: null, comment_removed: true })])
    await mountStep(s)
    expect(text('[data-test="script-decision-title"]')).toBe('Client requested changes on v2')
    expect(q('[data-test="script-decision-comment"]')).toBeNull()
    expect(text('[data-test="script-decision-banner"]')).not.toContain('removed')
  })

  it('the newest answer wins when a version was answered twice', async () => {
    const s = scriptWith('approved')
    serve(s, [
      answer({ id: 'D0', status: 'changes_requested', recorded_at: '2026-11-25T10:00:00Z' }),
      answer({ id: 'D2', status: 'approved', comment: null }),
    ])
    await mountStep(s)
    expect(text('[data-test="script-decision-title"]')).toBe('Client approved v2')
  })

  it('versions: a coloured badge and the comment under it, Waiting when nobody answered; the frozen head has the badge', async () => {
    const s = scriptWith('changes_requested')
    serve(s, [answer()])
    const sum = (n: number, over = {}) => {
      const { snapshot: _s, decisions: _d, ...rest } = makeVersion(s, n)
      void _s
      void _d
      return { ...rest, ...over }
    }
    vi.mocked(strategyApi.scriptVersions).mockResolvedValue({
      data: [
        sum(2, {
          decision: { status: 'changes_requested', client_name: 'Anna K.', recorded_at: 'x' },
        }),
        sum(1),
      ],
    })
    await mountStep(s)
    await click('[data-test="script-versions-open"]')
    expect(q('[data-test="script-version-decision-2"]')?.getAttribute('data-kind')).toBe(
      'changes_requested',
    )
    expect(q('[data-test="script-version-decision-1"]')?.getAttribute('data-kind')).toBe('waiting')
    expect(text('[data-test="script-version-decision-1"]')).toBe('Waiting')
    expect(q('[data-test="script-version-comment-2"]')?.textContent?.trim()).toBe(HOSTILE)
    expect(q('[data-test="script-version-comment-1"]')).toBeNull()
    expect(q('[data-test="script-version-row-2"] img')).toBeNull()

    await click('[data-test="script-version-open-2"]')
    expect(
      q('[data-test="script-version-decisions"] [data-kind="changes_requested"]'),
    ).not.toBeNull()
  })
})
