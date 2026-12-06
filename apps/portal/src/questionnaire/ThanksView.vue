<script setup lang="ts">
import { formatDate, safeHref } from '@catalyst/client-view'
import { computed, inject } from 'vue'
import { useI18n } from 'vue-i18n'

import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'
import { session } from '@/stores/session'

/** After Submit: "Thanks", the date, "Book kick-off call" only when the brand has a booking link, and a way back to the answers. */
const emit = defineEmits<{ edit: []; home: [] }>()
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
    <h2 class="qn-thanks__title">
      {{ t('q.thanks.titleName', { name: (session.person?.name ?? '').split(' ')[0] ?? '' }) }}
    </h2>
    <p class="qn-thanks__body">{{ t('q.thanks.body') }}</p>
    <p v-if="when" class="qn-hint" data-test="q-thanks-date">
      {{ t('q.thanks.submitted', { date: when }) }}
    </p>
    <section class="qn-thanks__next" data-test="q-thanks-next">
      <h3 class="qn-thanks__next-title">{{ t('q.thanks.next.title') }}</h3>
      <ol class="qn-thanks__steps">
        <li v-for="n in [1, 2, 3]" :key="n">{{ t(`q.thanks.next.step${n}`) }}</li>
      </ol>
    </section>
    <div class="qn-thanks__actions">
      <v-btn
        v-if="booking"
        variant="outlined"
        :href="booking"
        target="_blank"
        rel="noopener noreferrer"
        data-test="q-book"
        >{{ t('q.thanks.book') }}</v-btn
      >
      <v-btn variant="flat" color="primary" data-test="q-go-home" @click="emit('home')">{{
        t('q.thanks.home')
      }}</v-btn>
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
.qn-thanks__next {
  width: min(560px, 100%);
  margin-top: 16px;
  padding: 16px 20px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  text-align: left;
}
.qn-thanks__next-title {
  margin: 0 0 8px;
  font-size: 15px;
  font-weight: 600;
}
.qn-thanks__steps {
  margin: 0;
  padding-left: 20px;
  font-size: 14px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-thanks__steps li + li {
  margin-top: 4px;
}
.qn-thanks__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  justify-content: center;
  margin-top: 16px;
}
</style>
