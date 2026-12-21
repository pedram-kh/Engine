<script setup lang="ts">
/**
 * Agency settings page — currency + language form.
 *
 * Visible to all roles; editable by agency_admin only.
 * Non-admin users see read-only fields with an informational note.
 */

import { euLanguageOptions, type AiUsage } from '@catalyst/api-client'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { storeToRefs } from 'pinia'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { aiApi } from '@/modules/strategy/api/ai.api'
import { dollars } from '@/modules/strategy/aiLogic'
import { settingsApi } from '../api/settings.api'

const { t, locale } = useI18n()
const auth = useAuthStore()
const agencyStore = useAgencyStore()
const { isAdmin, currentAgencyId } = storeToRefs(agencyStore)

const defaultCurrency = ref<string>('')
const defaultLanguage = ref<string>('')
// Sprint 7 (D-4) — whether creators are emailed when blacklisted. Default off.
const blacklistNotificationPolicy = ref<boolean>(false)
// PL-6.2 (Q5) — the starting rule for a brief's three dates. The server sends the three numbers only with the hand-off on, so
// their absence is the flag: with it off the form has no extra node (a zero-or-one list, not a `v-if`).
const handoffRule = ref<{ ack: number; film: number; upload: number } | null>(null)
const ruleItems = computed<number[]>(() => (handoffRule.value === null ? [] : [1]))
// PL-6X.1: the client-facing details the questionnaire shows (Meta partner ID, design contact). The server sends both keys only with client
// onboarding on, so their absence is the flag: a zero-or-one list, never a `v-if`, leaves the form untouched with the flag off.
const clientDetails = ref<{ partner: string; design: string } | null>(null)
const clientItems = computed<number[]>(() => (clientDetails.value === null ? [] : [1]))
const partnerInvalid = computed(
  () =>
    clientDetails.value !== null &&
    clientDetails.value.partner.trim() !== '' &&
    !/^[0-9]{5,24}$/.test(clientDetails.value.partner.trim()),
)
const designInvalid = computed(
  () =>
    clientDetails.value !== null &&
    clientDetails.value.design.trim() !== '' &&
    !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(clientDetails.value.design.trim()),
)
// Staging walk C3: what the agency used of its AI month, here and nowhere else, for its admins and only with the AI flag on (else no request).
const aiUsage = ref<AiUsage[]>([])
async function loadAiUsage(): Promise<void> {
  const agencyId = currentAgencyId.value
  if (agencyId === null || !isAdmin.value || auth.user?.attributes.features?.ai !== true) return
  try {
    aiUsage.value = [(await aiApi.usage(agencyId)).data]
  } catch {
    aiUsage.value = []
  }
}
const loading = ref(true)
const saving = ref(false)
const loadError = ref<string | null>(null)
const saveError = ref<string | null>(null)
const saveSuccess = ref(false)

const currencyOptions = [
  { title: 'USD — US Dollar', value: 'USD' },
  { title: 'EUR — Euro', value: 'EUR' },
  { title: 'BRL — Brazilian Real', value: 'BRL' },
  { title: 'GBP — British Pound', value: 'GBP' },
  { title: 'AUD — Australian Dollar', value: 'AUD' },
  { title: 'CAD — Canadian Dollar', value: 'CAD' },
  { title: 'JPY — Japanese Yen', value: 'JPY' },
]

// Content-language options: all 24 EU languages, labelled by endonym.
const languageOptions = euLanguageOptions()

async function loadSettings(): Promise<void> {
  const agencyId = currentAgencyId.value
  if (agencyId === null) return

  loading.value = true
  loadError.value = null
  try {
    const res = await settingsApi.show(agencyId)
    defaultCurrency.value = res.data.attributes.default_currency
    defaultLanguage.value = res.data.attributes.default_language
    blacklistNotificationPolicy.value = res.data.attributes.blacklist_notification_policy
    const a = res.data.attributes
    clientDetails.value =
      a.meta_partner_id === undefined && a.design_contact_email === undefined
        ? null
        : { partner: a.meta_partner_id ?? '', design: a.design_contact_email ?? '' }
    handoffRule.value =
      a.handoff_ack_working_days === undefined ||
      a.handoff_film_days_before === undefined ||
      a.handoff_upload_days_before === undefined
        ? null
        : {
            ack: a.handoff_ack_working_days,
            film: a.handoff_film_days_before,
            upload: a.handoff_upload_days_before,
          }
  } catch {
    loadError.value = t('app.settings.errors.loadFailed')
  } finally {
    loading.value = false
  }
}

async function onSave(): Promise<void> {
  const agencyId = currentAgencyId.value
  if (agencyId === null || !isAdmin.value) return
  if (partnerInvalid.value || designInvalid.value) return

  saving.value = true
  saveError.value = null
  saveSuccess.value = false
  try {
    await settingsApi.update(agencyId, {
      default_currency: defaultCurrency.value,
      default_language: defaultLanguage.value,
      blacklist_notification_policy: blacklistNotificationPolicy.value,
      ...(clientDetails.value === null
        ? {}
        : {
            meta_partner_id:
              clientDetails.value.partner.trim() === '' ? null : clientDetails.value.partner.trim(),
            design_contact_email:
              clientDetails.value.design.trim() === '' ? null : clientDetails.value.design.trim(),
          }),
      ...(handoffRule.value === null
        ? {}
        : {
            handoff_ack_working_days: Number(handoffRule.value.ack),
            handoff_film_days_before: Number(handoffRule.value.film),
            handoff_upload_days_before: Number(handoffRule.value.upload),
          }),
    })
    saveSuccess.value = true
    setTimeout(() => {
      saveSuccess.value = false
    }, 4000)
  } catch {
    saveError.value = t('app.settings.errors.saveFailed')
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  void loadSettings()
  void loadAiUsage()
})
</script>

<template>
  <div class="agency-page" data-test="settings-page">
    <AgencyPageHeader :title="t('app.settings.title')" title-test="settings-heading" />

    <!-- Loading skeleton -->
    <v-skeleton-loader v-if="loading" type="article" data-test="settings-skeleton" />

    <!-- Load error -->
    <v-alert v-else-if="loadError" type="error" variant="tonal" data-test="settings-load-error">
      {{ loadError }}
    </v-alert>

    <!-- Settings form -->
    <section v-else class="agency-card agency-card--form">
      <!-- Read-only notice for non-admins -->
      <v-alert v-if="!isAdmin" type="info" variant="tonal" data-test="settings-readonly-notice">
        {{ t('app.settings.readOnly') }}
      </v-alert>

      <!-- Success toast -->
      <v-alert
        v-if="saveSuccess"
        type="success"
        variant="tonal"
        closable
        data-test="settings-success"
        @click:close="saveSuccess = false"
      >
        {{ t('app.settings.success') }}
      </v-alert>

      <form novalidate data-test="settings-form" @submit.prevent="onSave">
        <v-select
          v-model="defaultCurrency"
          :label="t('app.settings.fields.defaultCurrency')"
          :items="currencyOptions"
          item-title="title"
          item-value="value"
          :readonly="!isAdmin"
          :disabled="!isAdmin"
          data-test="settings-currency"
        />

        <v-select
          v-model="defaultLanguage"
          :label="t('app.settings.fields.defaultLanguage')"
          :items="languageOptions"
          item-title="label"
          item-value="value"
          :readonly="!isAdmin"
          :disabled="!isAdmin"
          data-test="settings-language"
        />

        <!-- Blacklist notification policy (Sprint 7, D-4) -->
        <v-switch
          v-model="blacklistNotificationPolicy"
          :label="t('app.settings.fields.blacklistNotificationPolicy')"
          color="primary"
          :readonly="!isAdmin"
          :disabled="!isAdmin"
          hide-details
          class="mb-2"
          data-test="settings-blacklist-notification"
        />
        <p class="agency-field__text mb-4" data-test="settings-blacklist-hint">
          {{ t('app.settings.fields.blacklistNotificationPolicyHint') }}
        </p>

        <section v-for="n in ruleItems" :key="n" class="mb-4" data-test="settings-handoff-rule">
          <h3 class="text-subtitle-2 mb-1">{{ t('app.settings.handoff.title') }}</h3>
          <p class="agency-field__text mb-3">{{ t('app.settings.handoff.hint') }}</p>
          <div v-if="handoffRule" class="d-flex flex-wrap ga-3">
            <v-text-field
              v-model.number="handoffRule.ack"
              type="number"
              min="1"
              max="30"
              :label="t('app.settings.handoff.ack')"
              :suffix="t('app.settings.handoff.workingDays')"
              :readonly="!isAdmin"
              :disabled="!isAdmin"
              hide-details
              class="flex-1-1"
              data-test="settings-handoff-ack"
            />
            <v-text-field
              v-model.number="handoffRule.film"
              type="number"
              min="0"
              max="120"
              :label="t('app.settings.handoff.film')"
              :suffix="t('app.settings.handoff.daysBefore')"
              :readonly="!isAdmin"
              :disabled="!isAdmin"
              hide-details
              class="flex-1-1"
              data-test="settings-handoff-film"
            />
            <v-text-field
              v-model.number="handoffRule.upload"
              type="number"
              min="0"
              max="120"
              :label="t('app.settings.handoff.upload')"
              :suffix="t('app.settings.handoff.daysBefore')"
              :readonly="!isAdmin"
              :disabled="!isAdmin"
              hide-details
              class="flex-1-1"
              data-test="settings-handoff-upload"
            />
          </div>
        </section>

        <section v-for="n in clientItems" :key="n" class="mb-4" data-test="settings-client">
          <h3 class="text-subtitle-2 mb-1">{{ t('app.settings.client.title') }}</h3>
          <p class="agency-field__text mb-3">{{ t('app.settings.client.hint') }}</p>
          <div v-if="clientDetails" class="d-flex flex-wrap ga-3">
            <v-text-field
              v-model="clientDetails.partner"
              inputmode="numeric"
              maxlength="24"
              :label="t('app.settings.client.metaPartner')"
              :hint="t('app.settings.client.metaPartnerHint')"
              persistent-hint
              :error-messages="partnerInvalid ? [t('app.settings.client.invalidPartner')] : []"
              :readonly="!isAdmin"
              :disabled="!isAdmin"
              class="flex-1-1"
              data-test="settings-meta-partner"
            />
            <v-text-field
              v-model="clientDetails.design"
              type="email"
              maxlength="320"
              :label="t('app.settings.client.designContact')"
              :hint="t('app.settings.client.designContactHint')"
              persistent-hint
              :error-messages="designInvalid ? [t('app.settings.client.invalidEmail')] : []"
              :readonly="!isAdmin"
              :disabled="!isAdmin"
              class="flex-1-1"
              data-test="settings-design-contact"
            />
          </div>
        </section>

        <section
          v-for="u in aiUsage"
          :key="String(u.used_cents)"
          class="mb-4"
          data-test="settings-ai"
        >
          <h3 class="text-subtitle-2 mb-1">{{ t('app.settings.ai.title') }}</h3>
          <p class="agency-field__text mb-0" data-test="settings-ai-used">
            {{
              u.limit_cents === null
                ? t('app.settings.ai.usedNoLimit', { used: dollars(u.used_cents, locale) })
                : t('app.settings.ai.used', {
                    used: dollars(u.used_cents, locale),
                    limit: dollars(u.limit_cents, locale),
                  })
            }}
          </p>
        </section>

        <div
          v-if="saveError"
          role="alert"
          aria-live="polite"
          class="text-error text-body-2 mb-3"
          data-test="settings-save-error"
        >
          {{ saveError }}
        </div>

        <div class="d-flex justify-end">
          <v-btn
            v-if="isAdmin"
            type="submit"
            color="primary"
            :loading="saving"
            :disabled="saving"
            data-test="settings-save-btn"
          >
            {{ saving ? t('app.settings.saving') : t('app.settings.save') }}
          </v-btn>
        </div>
      </form>
    </section>
  </div>
</template>
