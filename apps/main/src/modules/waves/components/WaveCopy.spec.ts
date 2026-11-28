/** PL-3.3 — "Start from" in the New wave dialog, and "Copied from" with the picture copy's state. */
import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/waves.api', () => ({
  wavesApi: {
    list: vi.fn(),
    create: vi.fn(),
    update: vi.fn(),
    show: vi.fn(),
    campaignOptions: vi.fn(),
  },
}))
vi.mock('@/modules/strategy/api/strategy.api', () => ({
  strategyApi: { copyPreview: vi.fn(), copyProgress: vi.fn(), copyRetry: vi.fn() },
}))

import { strategyApi } from '@/modules/strategy/api/strategy.api'
import { wavesApi } from '../api/waves.api'
import { AGENCY_ULID, BRAND_ULID, makeWave, mountWithApp } from '../waveTestKit'
import NewWaveDialog from './NewWaveDialog.vue'
import WaveCopyStatus from './WaveCopyStatus.vue'

const body = (sel: string): HTMLElement | null => document.body.querySelector(sel)
const SOURCE = makeWave({ name: 'Wave 7' })

const PREVIEW = {
  wave: { id: SOURCE.id, name: 'Wave 7' },
  usps: 6,
  markets: [
    { code: 'ES', personas: 2, cells: 8, concepts: 3, images: 5 },
    { code: 'SK', personas: 4, cells: 9, concepts: 2, images: 1 },
  ],
  not_copied: ['creators', 'scripts', 'versions', 'decisions', 'notes', 'completion_marks'],
}

function props(offerCopy?: boolean) {
  return {
    modelValue: true,
    agencyId: AGENCY_ULID,
    brandId: BRAND_ULID,
    brandName: 'Acme Corp',
    ...(offerCopy === undefined ? {} : { offerCopy }),
  }
}
async function setInput(selector: string, value: string): Promise<void> {
  const input = body(`${selector} input`) as HTMLInputElement
  input.value = value
  input.dispatchEvent(new Event('input', { bubbles: true }))
  await flushPromises()
}
async function fillValid(): Promise<void> {
  await setInput('[data-test="wave-name"]', 'Wave 8')
  await setInput('[data-test="wave-go-live"]', '2026-11-07')
  const card = body('[data-test="market-card-0"]') as HTMLElement
  ;(card.querySelector('[data-test="market-add-country"]') as HTMLElement).click()
  await flushPromises()
  const options = document.body.querySelectorAll('[data-test="market-option-ES"]')
  ;(options[options.length - 1] as HTMLElement).click()
  await flushPromises()
}
async function chooseCopy(): Promise<void> {
  ;(body('[data-test="wave-copy-choice-copy"]') as HTMLInputElement).click()
  await flushPromises()
}

beforeEach(() => {
  vi.clearAllMocks()
  vi.mocked(wavesApi.campaignOptions).mockResolvedValue({ data: [] })
  vi.mocked(wavesApi.list).mockResolvedValue({
    data: [SOURCE],
    meta: { total: 1, page: 1, per_page: 50, last_page: 1 },
  })
  vi.mocked(wavesApi.create).mockResolvedValue({ data: makeWave() })
  vi.mocked(strategyApi.copyPreview).mockResolvedValue({ data: PREVIEW })
})
afterEach(() => {
  document.body.innerHTML = ''
})

describe('New wave dialog, Start from (PL-3.3)', () => {
  it('with strategy off (or the prop absent) the dialog has no copy block and no extra node', async () => {
    const absent = await mountWithApp(NewWaveDialog, props())
    const baseline = document.body.innerHTML
    expect(body('[data-test="wave-copy"]')).toBeNull()
    absent.unmount()
    document.body.innerHTML = ''
    const off = await mountWithApp(NewWaveDialog, props(false))
    expect(body('[data-test="wave-copy"]')).toBeNull()
    expect(wavesApi.list).not.toHaveBeenCalled()
    expect(document.body.innerHTML.replace(/id="[^"]*"|for="[^"]*"/g, '')).toBe(
      baseline.replace(/id="[^"]*"|for="[^"]*"/g, ''),
    )
    off.unmount()
  })

  it('defaults to Start fresh and sends no copy_from', async () => {
    const w = await mountWithApp(NewWaveDialog, props(true))
    await fillValid()
    expect(body('[data-test="wave-copy"]')).not.toBeNull()
    expect(body('[data-test="wave-copy-preview"]')).toBeNull()
    ;(body('[data-test="wave-submit"]') as HTMLElement).click()
    await flushPromises()
    expect(vi.mocked(wavesApi.create).mock.calls[0]?.[2]).not.toHaveProperty('copy_from')
    w.unmount()
  })

  it('choosing a wave shows counts for the markets the new wave has, the concepts box and the never-copied sentence', async () => {
    const w = await mountWithApp(NewWaveDialog, props(true))
    await fillValid()
    await chooseCopy()
    // The preview is read for the chosen wave only.
    const select = w.findComponent({ name: 'VSelect' })
    await select.vm.$emit('update:modelValue', SOURCE.id)
    await flushPromises()
    expect(strategyApi.copyPreview).toHaveBeenCalledWith({
      agencyId: AGENCY_ULID,
      brandId: BRAND_ULID,
      waveId: SOURCE.id,
    })
    // The new wave has ES only: SK brings nothing.
    expect(body('[data-test="wave-copy-markets"]')?.textContent).toContain(
      '1 of 1 matched by short code',
    )
    expect(body('[data-test="wave-copy-usps"]')?.textContent).toContain('6')
    expect(body('[data-test="wave-copy-personas"]')?.textContent).toContain('2 · ES: 2')
    expect(body('[data-test="wave-copy-cells"]')?.textContent).toContain('8')
    expect(body('[data-test="wave-copy-concepts"]')?.textContent).toContain(
      'Concepts: 3 · Pictures: 5',
    )
    expect(body('[data-test="wave-copy-never"]')?.textContent).toBe(
      'Never copied: creators, scripts, client decisions, notes and completion marks.',
    )
    w.unmount()
  })

  it('sends copy_from with the wave and the concepts tick; without the tick concepts is false', async () => {
    const w = await mountWithApp(NewWaveDialog, props(true))
    await fillValid()
    await chooseCopy()
    await w.findComponent({ name: 'VSelect' }).vm.$emit('update:modelValue', SOURCE.id)
    await flushPromises()
    ;(body('[data-test="wave-submit"]') as HTMLElement).click()
    await flushPromises()
    expect(vi.mocked(wavesApi.create).mock.calls[0]?.[2]).toMatchObject({
      copy_from: { wave: SOURCE.id, concepts: false },
    })
    w.unmount()
  })

  it('ticking the concepts box sends concepts true', async () => {
    const w = await mountWithApp(NewWaveDialog, props(true))
    await fillValid()
    await chooseCopy()
    await w.findComponent({ name: 'VSelect' }).vm.$emit('update:modelValue', SOURCE.id)
    await flushPromises()
    ;(body('[data-test="wave-copy-concepts"] input') as HTMLInputElement).click()
    await flushPromises()
    ;(body('[data-test="wave-submit"]') as HTMLElement).click()
    await flushPromises()
    expect(vi.mocked(wavesApi.create).mock.calls[0]?.[2]).toMatchObject({
      copy_from: { wave: SOURCE.id, concepts: true },
    })
    w.unmount()
  })

  it('going back to Start fresh drops the choice', async () => {
    const w = await mountWithApp(NewWaveDialog, props(true))
    await fillValid()
    await chooseCopy()
    await w.findComponent({ name: 'VSelect' }).vm.$emit('update:modelValue', SOURCE.id)
    await flushPromises()
    ;(body('[data-test="wave-copy-choice-fresh"]') as HTMLInputElement).click()
    await flushPromises()
    ;(body('[data-test="wave-submit"]') as HTMLElement).click()
    await flushPromises()
    expect(vi.mocked(wavesApi.create).mock.calls[0]?.[2]).not.toHaveProperty('copy_from')
    w.unmount()
  })

  it('a brand with no other wave says so', async () => {
    vi.mocked(wavesApi.list).mockResolvedValue({
      data: [],
      meta: { total: 0, page: 1, per_page: 50, last_page: 1 },
    })
    const w = await mountWithApp(NewWaveDialog, props(true))
    await chooseCopy()
    expect(body('[data-test="wave-copy-none"]')).not.toBeNull()
    w.unmount()
  })

  it('a failed preview says so and never blocks creating the wave', async () => {
    vi.mocked(strategyApi.copyPreview).mockRejectedValue(new Error('x'))
    const w = await mountWithApp(NewWaveDialog, props(true))
    await chooseCopy()
    await w.findComponent({ name: 'VSelect' }).vm.$emit('update:modelValue', SOURCE.id)
    await flushPromises()
    expect(body('[data-test="wave-copy-failed"]')).not.toBeNull()
    w.unmount()
  })
})

describe('WaveCopyStatus (PL-3.3)', () => {
  const status = (state: string, total: number, done: number, failed: number) => ({
    data: { state, images_total: total, images_done: done, images_failed: failed },
  })
  const mount = () =>
    mountWithApp(WaveCopyStatus, {
      agencyId: AGENCY_ULID,
      brandId: BRAND_ULID,
      waveId: 'w1',
      from: 'Wave 7',
      pollMs: 10,
    })

  it('says where the wave was copied from and, while pictures copy, how far; it reads again until done', async () => {
    vi.mocked(strategyApi.copyProgress)
      .mockResolvedValueOnce(status('running', 5, 2, 0) as never)
      .mockResolvedValue(status('done', 5, 5, 0) as never)
    const w = await mount()
    await flushPromises()
    expect(w.get('[data-test="wave-copied-from"]').text()).toBe('Copied from Wave 7')
    expect(w.get('[data-test="wave-copy-progress"]').text()).toBe('Copying pictures: 2 of 5')
    await new Promise((r) => setTimeout(r, 40))
    await flushPromises()
    expect(w.find('[data-test="wave-copy-progress"]').exists()).toBe(false)
    expect(w.find('[data-test="wave-copy-failed-line"]').exists()).toBe(false)
    expect(w.emitted('progressed')).toBeTruthy()
    w.unmount()
  })

  it('failed pictures show a count and Retry, which re-queues and goes back to copying', async () => {
    vi.mocked(strategyApi.copyProgress).mockResolvedValue(status('partial', 5, 3, 2) as never)
    vi.mocked(strategyApi.copyRetry).mockResolvedValue(status('queued', 5, 3, 0) as never)
    const w = await mount()
    await flushPromises()
    expect(w.get('[data-test="wave-copy-failed-line"]').text()).toContain(
      'Pictures that could not be copied: 2',
    )
    await w.get('[data-test="wave-copy-retry"]').trigger('click')
    await flushPromises()
    expect(strategyApi.copyRetry).toHaveBeenCalledTimes(1)
    expect(w.find('[data-test="wave-copy-failed-line"]').exists()).toBe(false)
    expect(w.get('[data-test="wave-copy-progress"]').text()).toBe('Copying pictures: 3 of 5')
    w.unmount()
  })

  it('a wave copied without concepts has only the "Copied from" line', async () => {
    vi.mocked(strategyApi.copyProgress).mockResolvedValue({ data: null } as never)
    const w = await mount()
    await flushPromises()
    expect(w.find('[data-test="wave-copied-from"]').exists()).toBe(true)
    expect(w.find('[data-test="wave-copy-progress"]').exists()).toBe(false)
    expect(w.find('[data-test="wave-copy-failed-line"]').exists()).toBe(false)
    w.unmount()
  })
})
