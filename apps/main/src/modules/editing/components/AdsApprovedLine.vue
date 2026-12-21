<script setup lang="ts">
/** Staging walk C15 — "All N ads approved by the client on <date>": the green line over Deliverables, Progress and the wave page. */
import { formatDate } from '@catalyst/api-client'
import type { AdsClientApproved } from '@catalyst/api-client'
import { useI18n } from 'vue-i18n'

defineProps<{ approved: AdsClientApproved }>()
const { t, locale } = useI18n()
</script>

<template>
  <div class="aal" role="status" data-test="ads-client-approved">
    <v-icon icon="mdi-check-decagram" size="20" aria-hidden="true" />
    <span>{{
      t(
        'app.editing.client.allApproved',
        { count: approved.count, date: formatDate(approved.approved_at, locale) },
        approved.count,
      )
    }}</span>
  </div>
</template>

<style scoped>
.aal {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 16px;
  border-radius: 10px;
  font-size: 14px;
  font-weight: 600;
  line-height: 20px;
  color: rgb(var(--v-theme-success-text, var(--v-theme-success)));
  background: rgba(var(--v-theme-success), 0.12);
  border: 1px solid rgba(var(--v-theme-success), 0.5);
}
</style>
