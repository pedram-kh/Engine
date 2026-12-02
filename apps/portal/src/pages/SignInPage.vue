<script setup lang="ts">
import { keptText } from '@catalyst/client-view'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { PortalHttpError, portalApi } from '@/api/portalApi'
import PortalFrame from '@/components/PortalFrame.vue'
import { session } from '@/stores/session'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const key = String(route.params['key'])
const email = ref('')
const submitted = ref(false)
const busy = ref(false)
const error = ref<string | null>(null)
const ended = computed(() => route.query['ended'] !== undefined)
const looksValid = computed(() => /^\S+@\S+\.\S+$/.test(email.value.trim()))
const fieldError = computed(() =>
  submitted.value && !looksValid.value ? t('signIn.invalidEmail') : '',
)

async function submit(): Promise<void> {
  submitted.value = true
  error.value = null
  if (!looksValid.value || busy.value) return
  busy.value = true
  try {
    await portalApi.requestCode(key, email.value.trim())
    session.pendingEmail = email.value.trim()
    await router.push({ name: 'code', params: { key } })
  } catch (e) {
    error.value =
      e instanceof PortalHttpError && e.status === 429 ? t('common.tooMany') : t('common.generic')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <PortalFrame>
    <h1 class="portal-title" data-test="signin-heading">{{ t('signIn.heading') }}</h1>
    <p class="text-body-2 text-medium-emphasis mb-4">{{ t('signIn.body') }}</p>
    <v-alert
      v-if="ended"
      type="info"
      variant="tonal"
      class="mb-4"
      data-test="signin-ended"
      role="status"
    >
      {{ t('signIn.ended') }}
      <template v-if="keptText.any()"> {{ t('signIn.endedKept') }}</template>
    </v-alert>
    <form novalidate @submit.prevent="submit">
      <v-text-field
        v-model="email"
        :label="t('signIn.email')"
        :error-messages="fieldError"
        type="email"
        name="email"
        autocomplete="email"
        inputmode="email"
        autofocus
        data-test="signin-email"
      />
      <v-alert
        v-if="error"
        type="error"
        variant="tonal"
        class="mb-3"
        role="alert"
        data-test="signin-error"
      >
        {{ error }}
      </v-alert>
      <v-btn
        type="submit"
        color="primary"
        block
        class="portal-submit"
        :loading="busy"
        data-test="signin-send"
      >
        {{ t('signIn.send') }}
      </v-btn>
    </form>
  </PortalFrame>
</template>
