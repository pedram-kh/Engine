/** PL-6X.1 — the questionnaire card on the brand page: its three states, Send / Send again, the rate-limit message, the https-only booking link, role gate. */
import { ApiError } from '@catalyst/api-client'
import { flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../api/questionnaire.api', () => ({
  questionnaireApi: {
    show: vi.fn(),
    send: vi.fn(),
    setBookingUrl: vi.fn(),
    setContacts: vi.fn(),
    useUsps: vi.fn(),
  },
}))

import { mountWithApp } from '@/modules/waves/waveTestKit'
import { questionnaireApi, type QuestionnaireState } from '../api/questionnaire.api'
import BrandQuestionnairePanel from './BrandQuestionnairePanel.vue'

function qs(over: Partial<QuestionnaireState> = {}): QuestionnaireState {
  return {
    state: 'unsent',
    sent_at: null,
    submitted_at: null,
    changed_after_submit_at: null,
    progress: {
      answered: 0,
      total: 35,
      required_total: 20,
      required_answered: 0,
      complete: false,
      sections: [],
    },
    questions: [],
    booking_url: null,
    ...over,
  }
}

async function mountPanel(state: QuestionnaireState, canManage = true) {
  vi.mocked(questionnaireApi.show).mockResolvedValue(state)
  const w = await mountWithApp(
    BrandQuestionnairePanel,
    { agencyId: 'ag', brandId: 'br', canManage },
    { clientOnboarding: true, route: '/brands/br' },
  )
  await flushPromises()
  return w
}

const apiError = (status: number, code: string) => new ApiError({ status, code, message: 'x' })

describe('BrandQuestionnairePanel', () => {
  beforeEach(() => vi.clearAllMocks())

  it('not sent: says so and offers "Send questionnaire", no link to answers', async () => {
    const w = await mountPanel(qs())
    expect(w.get('[data-test="questionnaire-state"]').text()).toBe('Not sent yet')
    expect(w.get('[data-test="questionnaire-send"]').text()).toBe('Send questionnaire')
    expect(w.find('[data-test="questionnaire-open"]').exists()).toBe(false)
  })

  it('sent: shows "n of 35" and offers "Send again" and the answers', async () => {
    const w = await mountPanel(
      qs({
        state: 'open',
        sent_at: '2026-11-10T10:00:00Z',
        progress: {
          answered: 12,
          total: 35,
          required_total: 20,
          required_answered: 9,
          complete: false,
          sections: [],
        },
      }),
    )
    expect(w.get('[data-test="questionnaire-state"]').text()).toContain('12 of 35 answered')
    expect(w.get('[data-test="questionnaire-send"]').text()).toBe('Send again')
    expect(w.find('[data-test="questionnaire-open"]').exists()).toBe(true)
  })

  it('submitted and changed since: both lines show', async () => {
    const w = await mountPanel(
      qs({
        state: 'submitted',
        submitted_at: '2026-11-12T10:00:00Z',
        changed_after_submit_at: '2026-11-14T10:00:00Z',
      }),
    )
    expect(w.get('[data-test="questionnaire-state"]').text()).toContain('Submitted')
    expect(w.get('[data-test="questionnaire-changed"]').text()).toContain(
      'changed since submitting',
    )
  })

  it('Send calls the API once and reports the number of people; Send again says "again"', async () => {
    const w = await mountPanel(qs())
    vi.mocked(questionnaireApi.send).mockResolvedValue({
      ...qs({ state: 'open', sent_at: '2026-11-10T10:00:00Z' }),
      resent: false,
      recipients: 2,
    })
    await w.get('[data-test="questionnaire-send"]').trigger('click')
    await flushPromises()
    expect(questionnaireApi.send).toHaveBeenCalledTimes(1)
    expect(w.get('[data-test="questionnaire-send-message"]').text()).toBe('Sent to 2 people.')
    vi.mocked(questionnaireApi.send).mockResolvedValue({
      ...qs({ state: 'open', sent_at: '2026-11-10T10:00:00Z' }),
      resent: true,
      recipients: 2,
    })
    await w.get('[data-test="questionnaire-send"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-send-message"]').text()).toBe('Sent again to 2 people.')
  })

  it('one person is "1 person", never "1 people" (the plural form follows the count)', async () => {
    const w = await mountPanel(qs())
    vi.mocked(questionnaireApi.send).mockResolvedValue({
      ...qs({ state: 'open', sent_at: '2026-11-10T10:00:00Z' }),
      resent: false,
      recipients: 1,
    })
    await w.get('[data-test="questionnaire-send"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-send-message"]').text()).toBe('Sent to 1 person.')
    vi.mocked(questionnaireApi.send).mockResolvedValue({
      ...qs({ state: 'open', sent_at: '2026-11-10T10:00:00Z' }),
      resent: true,
      recipients: 1,
    })
    await w.get('[data-test="questionnaire-send"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-send-message"]').text()).toBe('Sent again to 1 person.')
  })

  it("A8: the brand's own partner ID and design e-mail: the agency's value is named under each field, saving sends what was typed, empty clears", async () => {
    const w = await mountPanel(
      qs({
        state: 'open',
        sent_at: '2026-11-10T10:00:00Z',
        brand_meta_partner_id: null,
        brand_design_contact_email: 'own@brand.example.test',
        agency_meta_partner_id: '123456789',
        agency_design_contact_email: null,
      }),
    )
    const partner = w.get('[data-test="questionnaire-partner-input"] input')
    const mail = w.get('[data-test="questionnaire-design-input"] input')
    expect((mail.element as HTMLInputElement).value).toBe('own@brand.example.test')
    // an empty partner ID says the agency's value is used; an empty-and-no-default e-mail would say nothing is shown
    expect(w.text()).toContain("Empty uses the agency's value: 123456789")
    expect(w.text()).toContain('Empty: nothing is shown to the client.')
    expect(w.get('[data-test="questionnaire-contacts-save"]').attributes('disabled')).toBeDefined()

    // an invalid ID is refused on the page: no call
    await partner.setValue('12ab')
    await w.get('[data-test="questionnaire-contacts"]').trigger('submit')
    await flushPromises()
    expect(questionnaireApi.setContacts).not.toHaveBeenCalled()
    expect(w.get('[data-test="questionnaire-contacts-message"]').text()).toBe('Use 5 to 24 digits.')

    vi.mocked(questionnaireApi.setContacts).mockResolvedValue({
      meta_partner_id: '555666777',
      design_contact_email: null,
    })
    await partner.setValue('555666777')
    await mail.setValue('')
    await w.get('[data-test="questionnaire-contacts"]').trigger('submit')
    await flushPromises()
    expect(questionnaireApi.setContacts).toHaveBeenCalledWith('ag', 'br', {
      meta_partner_id: '555666777',
      design_contact_email: null,
    })
    expect(w.get('[data-test="questionnaire-contacts-message"]').text()).toBe('Saved')
  })

  it('A8: staff do not see the contact fields', async () => {
    const w = await mountPanel(qs({ state: 'open', sent_at: '2026-11-10T10:00:00Z' }), false)
    expect(w.find('[data-test="questionnaire-contacts"]').exists()).toBe(false)
  })

  it('a 429 shows the rate-limit message, not a generic failure', async () => {
    const w = await mountPanel(qs({ state: 'open', sent_at: '2026-11-10T10:00:00Z' }))
    vi.mocked(questionnaireApi.send).mockRejectedValue(apiError(429, 'too_many_invitations'))
    await w.get('[data-test="questionnaire-send"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-send-message"]').text()).toBe(
      'Too many invitations just now. Try again later.',
    )
  })

  it('no client person: says to add one', async () => {
    const w = await mountPanel(qs())
    vi.mocked(questionnaireApi.send).mockRejectedValue(apiError(422, 'no_client_person'))
    await w.get('[data-test="questionnaire-send"]').trigger('click')
    await flushPromises()
    expect(w.get('[data-test="questionnaire-send-message"]').text()).toBe(
      'Add a client person first.',
    )
  })

  it('the booking link must start with https:// — http is refused before any call, https is saved', async () => {
    const w = await mountPanel(qs())
    const input = w.get('[data-test="questionnaire-booking-input"] input')
    await input.setValue('http://cal.example.test/x')
    await w.get('[data-test="questionnaire-booking"]').trigger('submit')
    await flushPromises()
    expect(questionnaireApi.setBookingUrl).not.toHaveBeenCalled()
    expect(w.get('[data-test="questionnaire-booking-message"]').text()).toContain('https://')
    vi.mocked(questionnaireApi.setBookingUrl).mockResolvedValue('https://cal.example.test/x')
    await input.setValue('https://cal.example.test/x')
    await w.get('[data-test="questionnaire-booking"]').trigger('submit')
    await flushPromises()
    expect(questionnaireApi.setBookingUrl).toHaveBeenCalledWith(
      'ag',
      'br',
      'https://cal.example.test/x',
    )
    expect(w.get('[data-test="questionnaire-booking-message"]').text()).toBe('Saved')
  })

  it('staff (cannot manage): sees the state, but no Send and no booking field', async () => {
    const w = await mountPanel(qs(), false)
    expect(w.find('[data-test="questionnaire-state"]').exists()).toBe(true)
    expect(w.find('[data-test="questionnaire-send"]').exists()).toBe(false)
    expect(w.find('[data-test="questionnaire-booking"]').exists()).toBe(false)
  })
})
