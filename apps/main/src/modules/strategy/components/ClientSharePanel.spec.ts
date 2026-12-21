/**
 * PL-4.2 — the "Share with client" sheet: a read per open, a switch per section and market, the scripts-need-creators rule, a tick per
 * creator and concept with its count, the script hints, the seen record, staff read-only, and "Notify client".
 */
import { ApiError } from '@catalyst/api-client'
import { DOMWrapper, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { VLayout } from 'vuetify/components'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/strategy.api', () => ({ strategyApi: { scripts: vi.fn(), listConcepts: vi.fn() } }))
vi.mock('@/modules/brands/api/clientAccess.api', () => ({ clientAccessApi: { list: vi.fn() } }))
vi.mock('../api/clientShare.api', async (orig) => ({
  ...(await orig<typeof import('../api/clientShare.api')>()),
  clientShareApi: {
    state: vi.fn(),
    setSection: vi.fn(),
    putCreator: vi.fn(),
    putConcept: vi.fn(),
    notify: vi.fn(),
  },
}))

import { clientAccessApi } from '@/modules/brands/api/clientAccess.api'
import { clientShareApi, type ShareState } from '../api/clientShare.api'
import { strategyApi } from '../api/strategy.api'
import { makeOverview, makeRailCreator } from '../scriptsTestKit'
import { mountStrategy, overlayText } from '../strategyTestKit'
import ClientSharePanel from './ClientSharePanel.vue'

const SCOPE = { agencyId: 'a', brandId: 'b', waveId: 'w' }

const Host = defineComponent({
  props: {
    modelValue: { type: Boolean, default: true },
    canManage: { type: Boolean, default: true },
  },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    return () =>
      h(VLayout, null, () =>
        h(ClientSharePanel, {
          modelValue: props.modelValue,
          scope: SCOPE,
          waveName: 'Spring "push"',
          canManage: props.canManage,
          'onUpdate:modelValue': (v: boolean) => emit('update:modelValue', v),
        }),
      )
  },
})

const seen = (name: string) => ({
  person: `p-${name}`,
  name,
  first_seen_at: '2026-11-20T09:00:00Z',
  last_seen_at: '2026-11-25T09:00:00Z',
  views: 3,
})

function state(
  over: Partial<ShareState['markets'][0]['sections']> = {},
  extra: Partial<ShareState> = {},
): ShareState {
  return {
    wave: { id: 'w' },
    usps: true,
    usps_seen: [],
    markets: [
      {
        id: 'm-sk',
        code: 'SK',
        name: 'Slovakia',
        sections: {
          personas: true,
          matrix: false,
          concepts: true,
          creators: true,
          scripts: true,
          ...over,
        },
        seen: {
          personas: [seen('Eva'), seen('Jan')],
          matrix: [],
          concepts: [],
          creators: [],
          scripts: [],
        },
        creators: [
          { id: 'c1', slot_code: 'SK-1', put_forward: true },
          { id: 'c2', slot_code: 'SK-2', put_forward: false },
        ],
        concepts: [
          { id: 'k1', number: 1, put_forward: true },
          { id: 'k2', number: 2, put_forward: false },
          { id: 'k3', number: 3, put_forward: false },
        ],
      },
    ],
    ...extra,
  }
}

function scriptOf(id: string, number: number, latest: number | null, edited: boolean) {
  return {
    id,
    number,
    status: 'draft',
    review: {
      latest_version: latest,
      edited_since_version: edited,
      versions: latest ?? 0,
      approved_version: null,
    },
    notes: 0,
    hooks: 1,
    duration_seconds: 30,
    revision: 1,
    updated_at: '2026-11-20T09:00:00Z',
  }
}

function prime(s: ShareState = state()): void {
  vi.mocked(clientShareApi.state).mockResolvedValue({ data: s })
  const rail = makeRailCreator(1, [1])
  const c1 = {
    ...rail,
    id: 'c1',
    creator: { ...rail.creator, display_name: '<img src=x onerror=alert(1)>', is_erased: false },
    scripts: [
      scriptOf('s1', 1, null, false),
      scriptOf('s2', 2, 2, false),
      scriptOf('s3', 3, 4, true),
    ],
  }
  vi.mocked(strategyApi.scripts).mockResolvedValue({
    data: {
      ...makeOverview('SK', [rail]),
      rail: { ...makeOverview('SK', [rail]).rail!, creators: [c1 as never] },
    },
  })
  vi.mocked(strategyApi.listConcepts).mockResolvedValue({
    data: [
      { id: 'k1', attributes: { title: 'Lunch for all' } },
      { id: 'k2', attributes: { title: 'Second' } },
      { id: 'k3', attributes: { title: 'Third' } },
    ],
    meta: { market: null },
  } as never)
  vi.mocked(clientAccessApi.list).mockResolvedValue({
    data: [
      {
        id: 'x1',
        type: 'client_people',
        attributes: { name: 'Eva', email: 'eva@secret.example', status: 'active' },
      },
      {
        id: 'x2',
        type: 'client_people',
        attributes: { name: 'Jan', email: 'jan@secret.example', status: 'invited' },
      },
      {
        id: 'x3',
        type: 'client_people',
        attributes: { name: 'Old', email: 'old@secret.example', status: 'removed' },
      },
    ],
    meta: { total: 3, portal_url: null },
  } as never)
}

async function mountPanel(canManage = true, open = true) {
  const w = await mountStrategy(Host, { modelValue: open, canManage })
  await flushPromises()
  // The sheet is a dialog (an overlay), so its content is teleported to the body: read it there.
  const body = new DOMWrapper(document.body)
  return new Proxy(w, {
    get(target, prop, receiver) {
      if (prop === 'get') return (s: string) => body.get(s)
      if (prop === 'find') return (s: string) => body.find(s)
      if (prop === 'findAll') return (s: string) => body.findAll(s)
      if (prop === 'text') return () => document.body.textContent ?? ''
      if (prop === 'html') return () => document.body.innerHTML
      return Reflect.get(target, prop, receiver)
    },
  })
}

const sw = (w: Awaited<ReturnType<typeof mountPanel>>, id: string) =>
  w.get(`[data-test="${id}"] input`)

describe('ClientSharePanel (PL-4.2)', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('reads nothing while closed; each open reads once; a quick close and reopen keeps only the latest answer', async () => {
    prime()
    const w = await mountPanel(true, false)
    expect(clientShareApi.state).not.toHaveBeenCalled()
    let late!: (v: { data: ShareState }) => void
    vi.mocked(clientShareApi.state).mockImplementationOnce(() => new Promise((r) => (late = r)))
    await w.setProps({ modelValue: true })
    await w.setProps({ modelValue: false })
    await w.setProps({ modelValue: true })
    await flushPromises()
    late({ data: state({ personas: false }) })
    await flushPromises()
    expect(clientShareApi.state).toHaveBeenCalledTimes(2)
    // The first (late) answer was dropped: the second open's own answer shows personas on.
    expect((sw(w, 'share-switch-SK-personas').element as HTMLInputElement).checked).toBe(true)
    w.unmount()
  })

  it('shows the wave name as written, the creator line and the scripts reminder', async () => {
    prime()
    const w = await mountPanel()
    expect(w.get('[data-test="client-share-wave-name"]').text()).toBe(
      'The client sees this wave as "Spring "push"".',
    )
    expect(w.text()).toContain('photo, name, region and country')
    expect(w.text()).toContain('latest sent version of a script only')
    w.unmount()
  })

  it('a switch changes one section of one market and takes the new state from the answer', async () => {
    prime()
    vi.mocked(clientShareApi.setSection).mockResolvedValue({ data: state({ matrix: true }) })
    const w = await mountPanel()
    await sw(w, 'share-switch-SK-matrix').setValue(true)
    await flushPromises()
    expect(clientShareApi.setSection).toHaveBeenCalledWith(SCOPE, 'matrix', 'm-sk', true)
    expect((sw(w, 'share-switch-SK-matrix').element as HTMLInputElement).checked).toBe(true)
    await sw(w, 'share-switch-usps').setValue(false)
    expect(clientShareApi.setSection).toHaveBeenLastCalledWith(SCOPE, 'usps', null, false)
    w.unmount()
  })

  it('Scripts is off and disabled while Creators is off, with the plain reason', async () => {
    prime(state({ creators: false, scripts: false }))
    const w = await mountPanel()
    expect(sw(w, 'share-switch-SK-scripts').attributes('disabled')).toBeDefined()
    expect(w.get('[data-test="share-scripts-need-SK"]').text()).toContain(
      'only while Creators is shared',
    )
    w.unmount()
  })

  it('switching Creators off while Scripts is on asks first, and says Scripts go off too', async () => {
    prime()
    vi.mocked(clientShareApi.setSection).mockResolvedValue({
      data: state({ creators: false, scripts: false }),
    })
    const w = await mountPanel()
    await sw(w, 'share-switch-SK-creators').setValue(false)
    await flushPromises()
    expect(clientShareApi.setSection).not.toHaveBeenCalled()
    expect(overlayText()).toContain('Scripts for Slovakia switch off too')
    ;(
      document.body.querySelector('[data-test="share-creators-off-confirm"]') as HTMLElement
    ).click()
    await flushPromises()
    expect(clientShareApi.setSection).toHaveBeenCalledWith(SCOPE, 'creators', 'm-sk', false)
    w.unmount()
  })

  it('shows "3 of 5" style counts and a tick per creator and concept; a tick sends one change', async () => {
    prime()
    const next = state()
    next.markets[0]!.creators[1]!.put_forward = true
    vi.mocked(clientShareApi.putCreator).mockResolvedValue({ data: next })
    const w = await mountPanel()
    expect(w.get('[data-test="share-creators-count-SK"]').text()).toBe(
      '1 of 2 creators shown to the client',
    )
    expect(w.get('[data-test="share-concepts-count-SK"]').text()).toBe(
      '1 of 3 concepts shown to the client',
    )
    expect(w.get('[data-test="share-concept-k1"]').text()).toContain('Lunch for all')
    await w.get('[data-test="share-creator-c2"] input').setValue(true)
    await flushPromises()
    expect(clientShareApi.putCreator).toHaveBeenCalledWith(SCOPE, 'c2', true)
    expect(w.get('[data-test="share-creators-count-SK"]').text()).toBe(
      '2 of 2 creators shown to the client',
    )
    w.unmount()
  })

  it('shows a creator name and every text as plain text, never as markup', async () => {
    prime()
    const w = await mountPanel()
    expect(w.find('[data-test="share-creators-SK"] img').exists()).toBe(false)
    expect(w.get('[data-test="share-creators-SK"]').text()).toContain(
      '<img src=x onerror=alert(1)>',
    )
    w.unmount()
  })

  it('says per script what the client sees: not sent, the sent version, or the sent version after later edits', async () => {
    prime()
    const w = await mountPanel()
    expect(w.get('[data-test="share-script-hint-s1"]').text()).toBe(
      'Script 1: not sent yet, the client sees nothing of it',
    )
    expect(w.get('[data-test="share-script-hint-s2"]').text()).toBe(
      'Script 2: the client sees version 2',
    )
    expect(w.get('[data-test="share-script-hint-s3"]').text()).toBe(
      'Script 3: edited since sending, the client still sees version 4',
    )
    w.unmount()
  })

  it('shows the seen record: how many opened and when, and who (names, never addresses)', async () => {
    prime()
    const w = await mountPanel()
    expect(w.get('[data-test="share-seen-SK-personas"]').text()).toContain(
      'Opened by 2 of 2 people',
    )
    expect(w.get('[data-test="share-seen-SK-matrix"]').text()).toBe('Not opened yet')
    const who = w.get('[data-test="client-share-market-SK"] details')
    expect(who.text()).toContain('Eva')
    expect(who.text()).toContain('Jan')
    expect(w.html()).not.toContain('@secret.example')
    w.unmount()
  })

  it('staff read it all but change nothing: every control is off, there is no Notify, and the note says why', async () => {
    prime()
    const w = await mountPanel(false)
    expect(w.get('[data-test="client-share-readonly"]').text()).toContain(
      'Only an admin or a manager',
    )
    for (const input of w.findAll('input[type="checkbox"]'))
      expect(input.attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="client-share-notify"]').exists()).toBe(false)
    expect(w.text()).toContain('Opened by 2 of 2 people')
    w.unmount()
  })

  it('Notify client: the confirmation names the count and no address; then "Sent"', async () => {
    prime()
    vi.mocked(clientShareApi.notify).mockResolvedValue({ data: { recipients: 2, sent_at: 'now' } })
    const w = await mountPanel()
    await w.get('[data-test="share-notify-btn"]').trigger('click')
    expect(overlayText()).toContain('people: 2')
    expect(overlayText()).not.toContain('@secret.example')
    ;(document.body.querySelector('[data-test="share-notify-confirm"]') as HTMLElement).click()
    await flushPromises()
    expect(clientShareApi.notify).toHaveBeenCalledTimes(1)
    expect(w.get('[data-test="share-notify-btn"]').text()).toBe('Sent')
    expect(w.get('[data-test="share-notify-btn"]').attributes('disabled')).toBeDefined()
    expect(w.get('[data-test="share-notify-sent"]').text()).toContain('People told: 2')
    w.unmount()
  })

  it('Notify client: the rate limit shows in plain words and the button stays available', async () => {
    prime()
    vi.mocked(clientShareApi.notify).mockRejectedValue(
      new ApiError({ status: 429, code: 'portal.notify_too_often', message: 'x' }),
    )
    const w = await mountPanel()
    expect(w.text()).toContain('once every ten minutes for this wave, and twelve times a day')
    await w.get('[data-test="share-notify-btn"]').trigger('click')
    ;(document.body.querySelector('[data-test="share-notify-confirm"]') as HTMLElement).click()
    await flushPromises()
    expect(w.get('[data-test="share-notify-error"]').text()).toContain(
      'Try again in about ten minutes',
    )
    expect(w.get('[data-test="share-notify-btn"]').attributes('disabled')).toBeUndefined()
    w.unmount()
  })

  it('Notify is not offered when nothing is shared', async () => {
    prime(
      state(
        { personas: false, matrix: false, concepts: false, creators: false, scripts: false },
        { usps: false },
      ),
    )
    const w = await mountPanel()
    expect(w.get('[data-test="share-notify-btn"]').attributes('disabled')).toBeDefined()
    expect(w.get('[data-test="client-share-notify"]').text()).toContain('Share something first')
    w.unmount()
  })

  it('fix 8: the sheet is an overlay with a dimmed background, never a layout drawer; title and close stay in the head; it opens and closes three times', async () => {
    prime()
    const w = await mountPanel(true, false)
    for (let n = 0; n < 3; n++) {
      await w.setProps({ modelValue: true })
      await flushPromises()
      expect(document.body.querySelector('.v-navigation-drawer')).toBeNull()
      expect(document.body.querySelector('.v-overlay__scrim')).not.toBeNull()
      expect(document.body.querySelector('.client-share-dialog')).not.toBeNull()
      const head = document.body.querySelector('.client-share__head')
      expect(head?.querySelector('[data-test="client-share-title"]')).not.toBeNull()
      expect(head?.querySelector('[data-test="client-share-close"]')).not.toBeNull()
      await w.setProps({ modelValue: false })
      await flushPromises()
    }
    w.unmount()
  })

  it('fix 8: Escape closes the sheet', async () => {
    prime()
    const w = await mountPanel()
    const host = w as unknown as { emitted: (e: string) => unknown[][] | undefined }
    document.body
      .querySelector('.client-share-dialog')
      ?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(host.emitted('update:modelValue')?.at(-1)).toEqual([false])
    w.unmount()
  })

  it('tech-debt 193: an Escape in the instant the sheet opens closes it; under a question, only the question closes', async () => {
    prime()
    const w = await mountPanel(true, false)
    const host = w as unknown as { emitted: (e: string) => unknown[][] | undefined }
    const escape = () =>
      document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    // The dialog library's own timer has passed while the sheet was closed; no timer runs between the opening and the key.
    await new Promise((r) => setTimeout(r, 20))
    await w.setProps({ modelValue: true })
    expect(document.body.querySelectorAll('.v-dialog.v-overlay--active')).toHaveLength(1)
    expect(host.emitted('update:modelValue')).toBeUndefined()
    escape()
    expect(host.emitted('update:modelValue')).toEqual([[false]])

    await flushPromises()
    await w.get('[data-test="share-notify-btn"]').trigger('click')
    await new Promise((r) => setTimeout(r, 20))
    expect(document.body.querySelectorAll('.v-dialog.v-overlay--active')).toHaveLength(2)
    escape()
    await flushPromises()
    expect(host.emitted('update:modelValue')).toHaveLength(1)
    expect(document.body.querySelectorAll('.v-dialog.v-overlay--active')).toHaveLength(1)
    w.unmount()
  })
})
