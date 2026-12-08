/**
 * PL-7.1 — the open pool and Claim. The gate under break-revert: when another editor was faster (`editing.already_taken`) the card
 * says so in plain words and drops the row; any other refusal stays on the row. Positive control: a claim that succeeds.
 */
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { jobs: vi.fn(), claim: vi.fn(), counts: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { apiError, jobRow, jobPage, mountEditing } from '@/modules/editing/editingTestKit'
import EditingPoolCard from './EditingPoolCard.vue'

const A = jobRow({ id: '01JOB0000000000000000000PA', in_pool: true, editor: null, state: 'ready' })
const B = jobRow({
  id: '01JOB0000000000000000000PB',
  in_pool: true,
  editor: null,
  state: 'ready',
  creator: { name: 'Martin Kováč', market: null },
})

describe('EditingPoolCard', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.mocked(editingApi.jobs).mockResolvedValue([A, B])
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 0,
      due_this_week: 0,
      ready_to_edit: 2,
      changes_requested: 0,
    })
  })

  it('lists the pool with a Claim on each row', async () => {
    const { wrapper } = await mountEditing(EditingPoolCard)
    expect(editingApi.jobs).toHaveBeenCalledWith('AGENCY', 'pool')
    expect(wrapper.find(`[data-test="editing-pool-row-${A.id}"]`).exists()).toBe(true)
    expect(wrapper.find(`[data-test="editing-claim-${B.id}"]`).exists()).toBe(true)
    expect(wrapper.find('[data-test="editing-pool-count"]').text()).toBe('Open: 2')
  })

  it('a claim that succeeds takes the row out and tells the page (positive control)', async () => {
    vi.mocked(editingApi.claim).mockResolvedValue(jobPage({ id: A.id }))
    const { wrapper } = await mountEditing(EditingPoolCard)
    await wrapper.find(`[data-test="editing-claim-${A.id}"]`).trigger('click')
    await flushPromises()
    expect(editingApi.claim).toHaveBeenCalledWith('AGENCY', A.id)
    expect(wrapper.find(`[data-test="editing-pool-row-${A.id}"]`).exists()).toBe(false)
    expect(wrapper.emitted('claimed')?.[0]).toEqual([A.id])
    expect(wrapper.find('[data-test="editing-pool-taken"]').exists()).toBe(false)
  })

  it('when someone else was faster it says so in plain words and drops the row', async () => {
    vi.mocked(editingApi.claim).mockRejectedValue(apiError('editing.already_taken'))
    const { wrapper } = await mountEditing(EditingPoolCard)
    await wrapper.find(`[data-test="editing-claim-${A.id}"]`).trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editing-pool-taken"]').text()).toBe(
      'Another editor took this job a moment ago.',
    )
    expect(wrapper.find(`[data-test="editing-pool-row-${A.id}"]`).exists()).toBe(false)
    expect(wrapper.find(`[data-test="editing-pool-row-${B.id}"]`).exists()).toBe(true)
    expect(wrapper.emitted('claimed')).toBeUndefined()
  })

  it('any other refusal stays on its row and keeps the row', async () => {
    vi.mocked(editingApi.claim).mockRejectedValue(apiError('rate_limit.exceeded', 429))
    const { wrapper } = await mountEditing(EditingPoolCard)
    await wrapper.find(`[data-test="editing-claim-${A.id}"]`).trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="editing-pool-taken"]').exists()).toBe(false)
    expect(wrapper.find(`[data-test="editing-pool-row-${A.id}"]`).text()).toContain(
      'Too many requests',
    )
  })

  it('shows the empty sentence, the loading skeleton and the error with Try again', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValueOnce([])
    const empty = await mountEditing(EditingPoolCard)
    expect(empty.wrapper.find('[data-test="editing-pool-empty"]').exists()).toBe(true)

    vi.mocked(editingApi.jobs).mockRejectedValueOnce(apiError('http.unknown_error', 500))
    const failed = await mountEditing(EditingPoolCard)
    expect(failed.wrapper.find('[data-test="editing-pool-error"]').exists()).toBe(true)

    vi.mocked(editingApi.jobs).mockReturnValueOnce(new Promise(() => undefined))
    const loading = await mountEditing(EditingPoolCard)
    expect(loading.wrapper.find('[data-test="editing-pool-loading"]').exists()).toBe(true)
  })

  it('as the My jobs rail it shows three rows and "View all open jobs"', async () => {
    vi.mocked(editingApi.jobs).mockResolvedValue([
      A,
      B,
      jobRow({ id: '01JOB0000000000000000000PC', in_pool: true }),
      jobRow({ id: '01JOB0000000000000000000PD', in_pool: true }),
    ])
    const { wrapper } = await mountEditing(EditingPoolCard, { props: { limit: 3 } })
    expect(wrapper.findAll('[data-test^="editing-pool-row-"]')).toHaveLength(3)
    expect(wrapper.find('[data-test="editing-pool-all"]').exists()).toBe(true)
  })
})
