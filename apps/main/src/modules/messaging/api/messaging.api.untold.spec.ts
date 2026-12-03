/**
 * PL-6.1 (A4): the agency chat transport falls back to the direct thread while the creator has not been told, and falls back to the
 * assignment thread again as soon as the creator has been told. When the direct thread is closed too, the original refusal stands.
 */
import { ApiError } from '@catalyst/api-client'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/core/api', () => ({
  http: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}))

import { http } from '@/core/api'

import { agencyChatTransport } from './messaging.api'

const refused = () =>
  new ApiError({ status: 422, code: 'message.creator_not_revealed', message: 'x' })

const direct = (canSend: boolean) => ({
  data: [
    {
      id: 'r1',
      type: 'relationship_message',
      attributes: {
        kind: 'text',
        sender_role: 'agency_user',
        body: 'Hello',
        attachments: [],
        is_own: true,
        sender: { name: 'Anna' },
        read_by_counterparty: false,
        created_at: '2026-12-03T10:00:00Z',
      },
    },
  ],
  meta: {
    has_more: false,
    thread: {
      id: null,
      last_message_at: null,
      unread_count: 0,
      can_send: canSend,
      closed_reason: null,
    },
  },
})

const ASSIGNMENT = '/agencies/ag/campaigns/ca/assignments/as/messages'
const DIRECT = '/agencies/ag/creators/cr/relationship-messages'

describe('agencyChatTransport, creator not told yet', () => {
  beforeEach(() => vi.resetAllMocks())

  it('reads and writes in the direct thread, marked not_told, with no system line', async () => {
    vi.mocked(http.get).mockImplementation(async (url: string) => {
      if (url.startsWith(ASSIGNMENT)) throw refused()
      return direct(true) as never
    })
    vi.mocked(http.post).mockResolvedValue({ data: direct(true).data[0] } as never)
    const chat = agencyChatTransport('ag', 'ca', 'as', 'cr')

    const feed = await chat.list()
    expect(feed.meta.thread.not_told).toBe(true)
    expect(feed.meta.thread.human_send_blocked).toBe(false)
    expect(feed.data[0]?.attributes.system_event_key).toBeNull()

    await chat.send({ body: 'Hi' })
    expect(http.post).toHaveBeenCalledWith(DIRECT, { body: 'Hi' })
  })

  it('keeps the original refusal when the direct thread is closed or unreadable', async () => {
    vi.mocked(http.get).mockImplementation(async (url: string) => {
      if (url.startsWith(ASSIGNMENT)) throw refused()
      return direct(false) as never
    })
    await expect(agencyChatTransport('ag', 'ca', 'as', 'cr').list()).rejects.toMatchObject({
      code: 'message.creator_not_revealed',
    })

    vi.mocked(http.get).mockImplementation(async (url: string) => {
      if (url.startsWith(ASSIGNMENT)) throw refused()
      throw new ApiError({ status: 403, code: 'forbidden', message: 'x' })
    })
    await expect(agencyChatTransport('ag', 'ca', 'as', 'cr').list()).rejects.toMatchObject({
      code: 'message.creator_not_revealed',
    })
  })

  it('without a creator ulid, or once the creator is told, the assignment thread is used', async () => {
    vi.mocked(http.get).mockRejectedValue(refused())
    await expect(agencyChatTransport('ag', 'ca', 'as').list()).rejects.toBeInstanceOf(ApiError)
    expect(http.get).toHaveBeenCalledTimes(1)

    vi.resetAllMocks()
    let told = false
    vi.mocked(http.get).mockImplementation(async (url: string) => {
      if (url.startsWith(ASSIGNMENT)) {
        if (!told) throw refused()
        return { data: [], meta: { has_more: false, thread: { id: 'x' } } } as never
      }
      return direct(true) as never
    })
    vi.mocked(http.post).mockResolvedValue({ data: {} } as never)
    const chat = agencyChatTransport('ag', 'ca', 'as', 'cr')
    await chat.list()
    told = true
    await chat.list()
    await chat.send({ body: 'Hi' })
    expect(http.post).toHaveBeenCalledWith(ASSIGNMENT, { body: 'Hi' })
  })

  it('PL-6.2 C1: the creator id may be read late (the thread page loads the row first): the same transport, no second feed', async () => {
    let creator: string | null = null
    vi.mocked(http.get).mockImplementation(async (url: string) => {
      if (url.startsWith(ASSIGNMENT)) throw refused()
      return direct(true) as never
    })
    vi.mocked(http.post).mockResolvedValue({ data: direct(true).data[0] } as never)
    const chat = agencyChatTransport('ag', 'ca', 'as', () => creator)

    // The row has not loaded: the original refusal stands.
    await expect(chat.list()).rejects.toMatchObject({ code: 'message.creator_not_revealed' })

    // The row has loaded: the same transport now falls back to the direct thread, and writes there.
    creator = 'cr'
    const feed = await chat.list()
    expect(feed.meta.thread.not_told).toBe(true)
    await chat.send({ body: 'Hi' })
    expect(http.post).toHaveBeenCalledWith(DIRECT, { body: 'Hi' })
  })
})
