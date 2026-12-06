<script setup lang="ts">
import { formatDate, safeHref } from '@catalyst/client-view'
import { computed, inject } from 'vue'
import { useI18n } from 'vue-i18n'

import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/** After Submit: "Thanks", the date, "Book kick-off call" only when the brand has a booking link, and a way back to the answers. */
const emit = defineEmits<{ edit: [] }>()
const { t, locale } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!
const booking = computed(() => {
  const url = qn.state?.booking_url ?? null
  return url !== null && url.startsWith('https://') ? safeHref(url) : null
})
const when = computed(() =>
  qn.state?.submitted_at ? formatDate(qn.state.submitted_at, locale.value) : '',
)
</script>

<template>
  <div class="qn-thanks" data-test="q-thanks">
    <span class="mdi mdi-check-circle-outline qn-thanks__icon" aria-hidden="true" />
    <h2 class="qn-thanks__title">{{ t('q.thanks.title') }}</h2>
    <p class="qn-thanks__body">{{ t('q.thanks.body') }}</p>
    <p v-if="when" class="qn-hint" data-test="q-thanks-date">
      {{ t('q.thanks.submitted', { date: when }) }}
    </p>
    <div class="qn-thanks__actions">
      <v-btn
        v-if="booking"
        color="primary"
        variant="flat"
        :href="booking"
        target="_blank"
        rel="noopener noreferrer"
        data-test="q-book"
        >{{ t('q.thanks.book') }}</v-btn
      >
      <v-btn variant="outlined" data-test="q-edit-after" @click="emit('edit')">{{
        t('q.thanks.edit')
      }}</v-btn>
    </div>
    <p class="qn-hint">{{ t('q.thanks.editNote') }}</p>
  </div>
</template>

<style scoped>
.qn-thanks {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 48px 16px;
  text-align: center;
}
.qn-thanks__icon {
  font-size: 48px;
  color: rgb(var(--v-theme-success));
}
.qn-thanks__title {
  margin: 0;
  font-size: 24px;
}
.qn-thanks__body {
  max-width: 480px;
  margin: 0;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-thanks__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: center;
  margin-top: 16px;
}
</style>
