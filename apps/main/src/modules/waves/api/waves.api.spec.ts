import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/core/api', () => ({ http: { get: vi.fn(), post: vi.fn() } }))

import { http } from '@/core/api'
import { wavesApi } from './waves.api'
import { strategyApi } from '@/modules/strategy/api/strategy.api'

const h = vi.mocked(http)
const env = (needed: boolean) => ({ data: { attributes: { sync: { needed } } } })
const scope = { agencyId: 'A', brandId: 'B', waveId: 'W' }

beforeEach(() => vi.clearAllMocks())

describe('PL-3.3 ruling 7: the pages ask for the sync when the read says it is needed', () => {
  it('tracker: a read that needs nothing is the answer, no POST', async () => {
    h.get.mockResolvedValueOnce(env(false))
    expect(await wavesApi.tracker('A', 'B', 'W')).toEqual(env(false))
    expect(h.post).not.toHaveBeenCalled()
  })

  it('tracker: sync.needed -> POST .../tracker/sync and its answer is returned', async () => {
    h.get.mockResolvedValueOnce(env(true))
    h.post.mockResolvedValueOnce(env(false))
    expect(await wavesApi.tracker('A', 'B', 'W')).toEqual(env(false))
    expect(h.post).toHaveBeenCalledWith('/agencies/A/brands/B/waves/W/tracker/sync')
  })

  it('strategy summary: sync.needed -> POST sync, then read again', async () => {
    h.get.mockResolvedValueOnce(env(true)).mockResolvedValueOnce(env(false))
    h.post.mockResolvedValueOnce(env(false))
    expect(await strategyApi.summary(scope)).toEqual(env(false))
    expect(h.post).toHaveBeenCalledWith('/agencies/A/brands/B/waves/W/tracker/sync')
    expect(h.get).toHaveBeenCalledTimes(2)
  })

  it('strategy summary: nothing needed -> a single read', async () => {
    h.get.mockResolvedValueOnce(env(false))
    await strategyApi.summary(scope)
    expect(h.post).not.toHaveBeenCalled()
    expect(h.get).toHaveBeenCalledTimes(1)
  })
})
