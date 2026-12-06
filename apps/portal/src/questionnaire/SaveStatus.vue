<script setup lang="ts">
import { computed, inject, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/** "Saving…", "Saved 2s ago" and a plain error. A live region, so a screen reader hears the change. */
const { t } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!
const now = ref(Date.now())
const timer = setInterval(() => (now.value = Date.now()), 1000)
onBeforeUnmount(() => clearInterval(timer))

const text = computed(() => {
  if (qn.status === 'saving') return t('q.status.saving')
  if (qn.status === 'error') return t('q.status.error')
  if (qn.savedAt === null) return ''
  const s = Math.max(0, Math.round((now.value - qn.savedAt) / 1000))
  return s < 60
    ? t('q.status.savedSeconds', { n: s })
    : t('q.status.savedMinutes', { n: Math.round(s / 60) })
})
</script>

<template>
  <span
    class="qn-status"
    :class="{ 'qn-status--error': qn.status === 'error' }"
    role="status"
    aria-live="polite"
    data-test="q-status"
    >{{ text }}</span
  >
</template>

<style scoped>
.qn-status {
  min-height: 18px;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-status--error {
  color: rgb(var(--v-theme-error));
}
</style>
