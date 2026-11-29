<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { PortalHttpError, portalApi } from '@/api/portalApi'
import PortalFrame from '@/components/PortalFrame.vue'
import { session } from '@/stores/session'

const RESEND_WAIT_SECONDS = 60

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const key = String(route.params['key'])
const code = ref('')
const busy = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const wait = ref(RESEND_WAIT_SECONDS)
let timer: ReturnType<typeof setInterval> | null = null

const resendLabel = computed(() =>
  wait.value > 0 ? t('code.resendIn', { seconds: wait.value }) : t('code.resend'),
)

function startWait(): void {
  wait.value = RESEND_WAIT_SECONDS
  if (timer !== null) clearInterval(timer)
  timer = setInterval(() => {
    wait.value = Math.max(0, wait.value - 1)
    if (wait.value === 0 && timer !== null) clearInterval(timer)
  }, 1000)
}

/** Paste, typing and phone autofill all land here: digits only, six at most. */
function onInput(value: string): void {
  code.value = value.replace(/\D/g, '').slice(0, 6)
  error.value = null
  if (code.value.length === 6) void verify()
}

async function verify(): Promise<void> {
  if (busy.value || code.value.length !== 6) return
  busy.value = true
  error.value = null
  notice.value = null
  try {
    const person = await portalApi.verifyCode(key, session.pendingEmail, code.value)
    session.person = person
    session.pendingEmail = ''
    await router.push({
      name: 'home',
      params: { key: person.portalKey !== '' ? person.portalKey : key },
    })
  } catch (e) {
    // One plain line for a wrong, old, dead or unknown code: nothing here says whether the address is known.
    error.value =
      e instanceof PortalHttpError && e.status === 429
        ? t('common.tooMany')
        : e instanceof PortalHttpError && e.status === 422
          ? t('code.invalid')
          : t('common.generic')
    code.value = ''
  } finally {
    busy.value = false
  }
}

async function resend(): Promise<void> {
  if (wait.value > 0 || busy.value) return
  error.value = null
  notice.value = null
  try {
    await portalApi.requestCode(key, session.pendingEmail)
    notice.value = t('code.resent')
    startWait()
  } catch (e) {
    error.value =
      e instanceof PortalHttpError && e.status === 429 ? t('common.tooMany') : t('common.generic')
  }
}

function changeEmail(): void {
  session.pendingEmail = ''
  void router.push({ name: 'sign-in', params: { key } })
}

onMounted(startWait)
onBeforeUnmount(() => {
  if (timer !== null) clearInterval(timer)
})
</script>

<template>
  <PortalFrame>
    <h1 class="portal-title" data-test="code-heading">{{ t('code.heading') }}</h1>
    <p class="text-body-2 text-medium-emphasis mb-4">{{ t('code.body') }}</p>
    <form novalidate @submit.prevent="verify">
      <v-text-field
        :model-value="code"
        :label="t('code.label')"
        name="code"
        type="text"
        inputmode="numeric"
        autocomplete="one-time-code"
        pattern="[0-9]*"
        maxlength="6"
        autofocus
        class="portal-code"
        data-test="code-input"
        @update:model-value="onInput"
      />
      <v-alert
        v-if="error"
        type="error"
        variant="tonal"
        class="mb-3"
        role="alert"
        data-test="code-error"
      >
        {{ error }}
      </v-alert>
      <v-alert
        v-if="notice"
        type="success"
        variant="tonal"
        class="mb-3"
        role="status"
        data-test="code-notice"
      >
        {{ notice }}
      </v-alert>
      <v-btn
        type="submit"
        color="primary"
        block
        class="portal-submit"
        :loading="busy"
        :disabled="code.length !== 6"
        data-test="code-verify"
      >
        {{ t('code.verify') }}
      </v-btn>
    </form>
    <div class="d-flex flex-column align-start ga-1 mt-4">
      <v-btn
        variant="text"
        size="small"
        :disabled="wait > 0"
        data-test="code-resend"
        @click="resend"
        >{{ resendLabel }}</v-btn
      >
      <v-btn variant="text" size="small" data-test="code-change" @click="changeEmail">{{
        t('code.change')
      }}</v-btn>
    </div>
  </PortalFrame>
</template>

<style scoped>
.portal-code :deep(input) {
  letter-spacing: 0.4em;
  font-size: 1.25rem;
  font-variant-numeric: tabular-nums;
}
</style>
