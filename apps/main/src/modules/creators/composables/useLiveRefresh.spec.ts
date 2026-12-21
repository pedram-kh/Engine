/** Staging walk B10 — the page reads again on a notice and on return to the front, once per burst, never while hidden. */
import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'

import {
  NOTIFICATIONS_ARRIVED_EVENT,
  NOTIFICATIONS_REFRESH_EVENT,
} from '@/modules/notifications/composables/notificationsRefresh'
import { LIVE_REFRESH_GAP_MS, useLiveRefresh } from './useLiveRefresh'

const read = vi.fn<() => Promise<void>>()
let handle: { refresh: () => Promise<void> }
let wrapper: ReturnType<typeof mount>
const say = (name: string) => document.dispatchEvent(new Event(name))
const visible = (v: string) =>
  Object.defineProperty(document, 'visibilityState', { value: v, configurable: true })

beforeEach(() => {
  vi.useFakeTimers()
  read.mockReset().mockResolvedValue()
  visible('visible')
  wrapper = mount(
    defineComponent({
      setup() {
        handle = useLiveRefresh(read)
        return () => null
      },
    }),
  )
})
afterEach(() => {
  wrapper.unmount()
  vi.useRealTimers()
})
const gap = () => vi.advanceTimersByTimeAsync(LIVE_REFRESH_GAP_MS)

describe('useLiveRefresh', () => {
  it('reads nothing by itself', async () => {
    await vi.advanceTimersByTimeAsync(600_000)
    expect(read).not.toHaveBeenCalled()
  })
  it.each([NOTIFICATIONS_REFRESH_EVENT, NOTIFICATIONS_ARRIVED_EVENT, 'visibilitychange'])(
    'reads after %s',
    async (name) => {
      say(name)
      await gap()
      expect(read).toHaveBeenCalledTimes(1)
    },
  )
  it('three signals together are one read', async () => {
    say('visibilitychange')
    say(NOTIFICATIONS_REFRESH_EVENT)
    say(NOTIFICATIONS_ARRIVED_EVENT)
    await gap()
    await gap()
    expect(read).toHaveBeenCalledTimes(1)
  })
  it('going to the back reads nothing', async () => {
    visible('hidden')
    say('visibilitychange')
    await gap()
    expect(read).not.toHaveBeenCalled()
  })
  it('a signal during a read runs once more after it', async () => {
    let done!: () => void
    read.mockImplementationOnce(() => new Promise<void>((r) => (done = r)))
    const first = handle.refresh()
    void handle.refresh()
    void handle.refresh()
    expect(read).toHaveBeenCalledTimes(1)
    done()
    await first
    expect(read).toHaveBeenCalledTimes(2)
  })
  it('a read that fails is quiet, and the next signal reads again', async () => {
    read.mockRejectedValueOnce(new Error('offline'))
    await expect(handle.refresh()).resolves.toBeUndefined()
    await handle.refresh()
    expect(read).toHaveBeenCalledTimes(2)
  })
  it('a page that is closed reads no more', async () => {
    say(NOTIFICATIONS_REFRESH_EVENT)
    wrapper.unmount()
    await gap()
    say(NOTIFICATIONS_REFRESH_EVENT)
    await gap()
    expect(read).not.toHaveBeenCalled()
  })
})
