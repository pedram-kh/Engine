<script setup lang="ts">
/**
 * PL-6X.1 — the onboarding questionnaire on the brand page: its state (not sent, sent with "n of 35", submitted on a date, "changed since"),
 * "Send questionnaire" / "Send again" (admin and manager), a link to the answers, and the booking link the client sees after submitting
 * (https only). Rendered only while `features.client_onboarding` is on.
 */
import { ApiError, formatDateTime } from '@catalyst/api-client'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'

import {
  questionnaireApi,
  type BrandContacts,
  type QuestionnaireState,
} from '../api/questionnaire.api'

const props = defineProps<{ agencyId: string; brandId: string; canManage: boolean }>()
const emit = defineEmits<{ state: [state: QuestionnaireState['state']] }>()
const { t, locale } = useI18n()

const state = ref<QuestionnaireState | null>(null)
const loading = ref(true)
const loadFailed = ref(false)
const sending = ref(false)
const sendMessage = ref<{ kind: 'ok' | 'error'; text: string } | null>(null)
const booking = ref('')
const savedBooking = ref<string | null>(null)
const bookingMessage = ref<{ kind: 'ok' | 'error'; text: string } | null>(null)
const savingBooking = ref(false)

const date = (iso: string | null): string =>
  iso === null ? '' : formatDateTime(iso, locale.value, { dateStyle: 'medium' })
// The brand page's other cards (Client files) show their link to the answers only once this one has been sent.
watch(
  () => state.value?.state,
  (s) => {
    if (s !== undefined) emit('state', s)
  },
  { immediate: true },
)
const unsent = computed(() => state.value?.state === 'unsent')
const stateText = computed(() => {
  const s = state.value
  if (s === null) return ''
  if (s.state === 'unsent') return t('app.questionnaire.panel.state.unsent')
  if (s.state === 'submitted')
    return t('app.questionnaire.panel.state.submitted', { date: date(s.submitted_at) })
  return t('app.questionnaire.panel.state.open', {
    date: date(s.sent_at),
    done: s.progress.answered,
    total: s.progress.total,
  })
})
const changed = computed(() =>
  state.value?.state === 'submitted' && state.value.changed_after_submit_at !== null
    ? t('app.questionnaire.panel.changed', { date: date(state.value.changed_after_submit_at) })
    : null,
)

async function load(): Promise<void> {
  loading.value = true
  loadFailed.value = false
  try {
    state.value = await questionnaireApi.show(props.agencyId, props.brandId)
    booking.value = state.value.booking_url ?? ''
    savedBooking.value = state.value.booking_url
    syncContacts()
  } catch {
    loadFailed.value = true
  } finally {
    loading.value = false
  }
}

async function send(): Promise<void> {
  sending.value = true
  sendMessage.value = null
  const again = !unsent.value
  try {
    const r = await questionnaireApi.send(props.agencyId, props.brandId)
    state.value = r
    sendMessage.value = {
      kind: 'ok',
      // singular | plural: the count picks the form (the project's CLDR plural rules decide per language)
      text: t(
        r.resent ? 'app.questionnaire.panel.sentAgain' : 'app.questionnaire.panel.sent',
        { n: r.recipients },
        r.recipients,
      ),
    }
  } catch (e) {
    const code = e instanceof ApiError ? e.code : ''
    sendMessage.value = {
      kind: 'error',
      text:
        e instanceof ApiError && e.status === 429
          ? t('app.questionnaire.panel.errors.tooMany')
          : code.includes('no_client_person')
            ? t('app.questionnaire.panel.errors.noPerson')
            : t(
                again
                  ? 'app.questionnaire.panel.errors.failedAgain'
                  : 'app.questionnaire.panel.errors.failed',
              ),
    }
  } finally {
    sending.value = false
  }
}

// A8: the brand's own Meta partner ID and design contact e-mail; empty falls back to the agency's (named under the field).
const partnerId = ref('')
const designEmail = ref('')
const savedContacts = ref<BrandContacts>({ meta_partner_id: null, design_contact_email: null })
const contactsMessage = ref<{ kind: 'ok' | 'error'; text: string } | null>(null)
const savingContacts = ref(false)
function syncContacts(): void {
  const s = state.value
  savedContacts.value = {
    meta_partner_id: s?.brand_meta_partner_id ?? null,
    design_contact_email: s?.brand_design_contact_email ?? null,
  }
  partnerId.value = savedContacts.value.meta_partner_id ?? ''
  designEmail.value = savedContacts.value.design_contact_email ?? ''
}
const contactsChanged = computed(
  () =>
    partnerId.value.trim() !== (savedContacts.value.meta_partner_id ?? '') ||
    designEmail.value.trim() !== (savedContacts.value.design_contact_email ?? ''),
)
const partnerOk = computed(
  () => /^[0-9]{5,24}$/.test(partnerId.value.trim()) || partnerId.value.trim() === '',
)
const emailOk = computed(
  () =>
    /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(designEmail.value.trim()) || designEmail.value.trim() === '',
)
/** What an empty field falls back to, said under it: the agency's value, or "nothing is shown". */
function fallbackText(agencyValue: string | null | undefined): string {
  return agencyValue
    ? t('app.questionnaire.panel.contacts.usingAgency', { value: agencyValue })
    : t('app.questionnaire.panel.contacts.usingNone')
}
async function saveContacts(): Promise<void> {
  contactsMessage.value = null
  if (!partnerOk.value) {
    contactsMessage.value = { kind: 'error', text: t('app.settings.client.invalidPartner') }
    return
  }
  if (!emailOk.value) {
    contactsMessage.value = { kind: 'error', text: t('app.settings.client.invalidEmail') }
    return
  }
  savingContacts.value = true
  try {
    savedContacts.value = await questionnaireApi.setContacts(props.agencyId, props.brandId, {
      meta_partner_id: partnerId.value.trim() === '' ? null : partnerId.value.trim(),
      design_contact_email: designEmail.value.trim() === '' ? null : designEmail.value.trim(),
    })
    partnerId.value = savedContacts.value.meta_partner_id ?? ''
    designEmail.value = savedContacts.value.design_contact_email ?? ''
    contactsMessage.value = { kind: 'ok', text: t('app.questionnaire.panel.contacts.saved') }
    // the line under each field names what an empty value falls back to: load again so it is current
    state.value = await questionnaireApi.show(props.agencyId, props.brandId)
  } catch {
    contactsMessage.value = { kind: 'error', text: t('app.questionnaire.panel.contacts.failed') }
  } finally {
    savingContacts.value = false
  }
}

const bookingChanged = computed(() => booking.value.trim() !== (savedBooking.value ?? ''))
async function saveBooking(): Promise<void> {
  const v = booking.value.trim()
  bookingMessage.value = null
  if (v !== '' && !v.startsWith('https://')) {
    bookingMessage.value = { kind: 'error', text: t('app.questionnaire.panel.booking.invalid') }
    return
  }
  savingBooking.value = true
  try {
    savedBooking.value = await questionnaireApi.setBookingUrl(
      props.agencyId,
      props.brandId,
      v === '' ? null : v,
    )
    booking.value = savedBooking.value ?? ''
    bookingMessage.value = { kind: 'ok', text: t('app.questionnaire.panel.booking.saved') }
  } catch (e) {
    bookingMessage.value = {
      kind: 'error',
      text:
        e instanceof ApiError && e.status === 422
          ? t('app.questionnaire.panel.booking.invalid')
          : t('app.questionnaire.panel.booking.failed'),
    }
  } finally {
    savingBooking.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="agency-card" data-test="brand-questionnaire-panel">
    <div class="agency-panel__head">
      <div>
        <h2 class="agency-card__title">{{ t('app.questionnaire.panel.title') }}</h2>
        <p v-if="state" class="agency-panel__subtitle" data-test="questionnaire-state">
          {{ stateText }}
        </p>
        <p v-if="changed" class="agency-panel__subtitle" data-test="questionnaire-changed">
          {{ changed }}
        </p>
      </div>
      <v-btn
        v-if="canManage && state"
        :variant="unsent ? 'flat' : 'outlined'"
        color="primary"
        size="small"
        :loading="sending"
        data-test="questionnaire-send"
        @click="send"
      >
        {{ unsent ? t('app.questionnaire.panel.send') : t('app.questionnaire.panel.sendAgain') }}
      </v-btn>
    </div>

    <v-skeleton-loader v-if="loading" type="list-item-two-line" data-test="questionnaire-loading" />
    <v-alert v-else-if="loadFailed" type="error" variant="tonal" data-test="questionnaire-error">
      {{ t('app.questionnaire.panel.errors.loadFailed') }}
    </v-alert>
    <template v-else>
      <p
        v-if="sendMessage"
        class="text-body-2"
        :class="sendMessage.kind === 'error' ? 'text-error' : 'text-success'"
        :role="sendMessage.kind === 'error' ? 'alert' : 'status'"
        data-test="questionnaire-send-message"
      >
        {{ sendMessage.text }}
      </p>
      <RouterLink
        v-if="!unsent"
        :to="{ name: 'brands.questionnaire', params: { ulid: brandId } }"
        class="text-body-2"
        data-test="questionnaire-open"
        >{{ t('app.questionnaire.panel.open') }}</RouterLink
      >

      <form
        v-if="canManage"
        class="mt-4"
        novalidate
        data-test="questionnaire-booking"
        @submit.prevent="saveBooking"
      >
        <v-text-field
          v-model="booking"
          type="url"
          density="compact"
          :label="t('app.questionnaire.panel.booking.label')"
          :hint="t('app.questionnaire.panel.booking.hint')"
          persistent-hint
          maxlength="2048"
          data-test="questionnaire-booking-input"
        />
        <div class="d-flex align-center ga-3 mt-2">
          <v-btn
            type="submit"
            size="small"
            variant="outlined"
            :loading="savingBooking"
            :disabled="!bookingChanged"
            data-test="questionnaire-booking-save"
            >{{ t('app.questionnaire.panel.booking.save') }}</v-btn
          >
          <span
            v-if="bookingMessage"
            class="text-body-2"
            :class="bookingMessage.kind === 'error' ? 'text-error' : 'text-success'"
            :role="bookingMessage.kind === 'error' ? 'alert' : 'status'"
            data-test="questionnaire-booking-message"
            >{{ bookingMessage.text }}</span
          >
        </div>
      </form>

      <form
        v-if="canManage"
        class="mt-4"
        novalidate
        data-test="questionnaire-contacts"
        @submit.prevent="saveContacts"
      >
        <v-text-field
          v-model="partnerId"
          density="compact"
          inputmode="numeric"
          :label="t('app.settings.client.metaPartner')"
          :hint="`${t('app.settings.client.metaPartnerHint')} ${fallbackText(state?.agency_meta_partner_id)}`"
          persistent-hint
          maxlength="24"
          data-test="questionnaire-partner-input"
        />
        <v-text-field
          v-model="designEmail"
          type="email"
          density="compact"
          class="mt-2"
          :label="t('app.settings.client.designContact')"
          :hint="`${t('app.settings.client.designContactHint')} ${fallbackText(state?.agency_design_contact_email)}`"
          persistent-hint
          maxlength="320"
          data-test="questionnaire-design-input"
        />
        <div class="d-flex align-center ga-3 mt-2">
          <v-btn
            type="submit"
            size="small"
            variant="outlined"
            :loading="savingContacts"
            :disabled="!contactsChanged"
            data-test="questionnaire-contacts-save"
            >{{ t('app.questionnaire.panel.contacts.save') }}</v-btn
          >
          <span
            v-if="contactsMessage"
            class="text-body-2"
            :class="contactsMessage.kind === 'error' ? 'text-error' : 'text-success'"
            :role="contactsMessage.kind === 'error' ? 'alert' : 'status'"
            data-test="questionnaire-contacts-message"
            >{{ contactsMessage.text }}</span
          >
        </div>
      </form>
    </template>
  </section>
</template>
