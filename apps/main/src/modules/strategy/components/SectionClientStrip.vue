<script setup lang="ts">
/**
 * PL-5.1 2.1, 2.2, 2.4 — what the client answered on one strategy section (USPs; personas and matrix per market), with who, the
 * history, "Record on the client's behalf" (admin and manager), and the client comments of the section in the agency's own blue panel.
 * It exists only with all four flags (the page passes it behind `useClientFeatures`).
 */
import type { SectionClientAnswer } from '@catalyst/api-client'
import { CommentsBox } from '@catalyst/client-view'
import { useClientViewStrings } from '../client/useClientViewStrings'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { agencyCommentsApi } from '../client/agencyComments'
import ClientStanding from '../client/ClientStanding.vue'
import { rowsOfSection, type StandingRow } from '../client/standing'
import SectionBehalfDialog from './SectionBehalfDialog.vue'

const props = defineProps<{
  scope: WaveScope
  section: 'usps' | 'personas' | 'matrix'
  market: string | null
  canRecord: boolean
}>()

const { t } = useI18n()
useClientViewStrings()
const answer = ref<SectionClientAnswer | null>(null)
const failed = ref(false)
const dialog = ref(false)
const api = computed(() => agencyCommentsApi(props.scope))
const rows = computed<StandingRow[]>(() => rowsOfSection(answer.value))
const current = computed<StandingRow | null>(() => {
  const r = rows.value[0]
  return r === undefined || r.status === 'withdrawn' ? null : r
})
let ticket = 0

async function load(): Promise<void> {
  const mine = ++ticket
  try {
    const res = await strategyApi.sectionAnswers(props.scope)
    if (mine !== ticket) return
    answer.value =
      res.data.find((a) => a.section === props.section && a.market === props.market) ?? null
    failed.value = false
  } catch {
    if (mine === ticket) failed.value = true
  }
}
onMounted(load)
watch(() => [props.section, props.market], load)
</script>

<template>
  <section class="scs" :data-section="section" data-test="section-client-strip">
    <header class="scs__head">
      <span class="scs__title">{{ t('app.strategy.standing.sectionTitle') }}</span>
      <span
        v-if="answer?.changed_since_approval"
        class="scs__changed"
        role="status"
        data-test="section-changed-since"
        >{{ t('app.strategy.client.changedPill') }}</span
      >
      <v-spacer />
      <v-btn
        v-if="canRecord"
        size="small"
        variant="outlined"
        data-test="section-record"
        @click="dialog = true"
      >
        {{ t('app.strategy.behalf.button') }}
      </v-btn>
    </header>
    <p v-if="failed" class="scs__none" role="alert">{{ t('app.strategy.errors.loadFailed') }}</p>
    <ClientStanding v-else :current="current" :load-history="async () => rows" />
    <CommentsBox
      variant="agency"
      :api="api"
      :anchor="{ kind: 'section', section, market }"
      :counts="{ open: 0, resolved: 0 }"
      :eager="true"
    />
    <SectionBehalfDialog
      v-model="dialog"
      :scope="scope"
      :section="section"
      :market="market"
      @saved="load"
    />
  </section>
</template>

<style scoped>
.scs {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
}
.scs__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
@media (max-width: 600px) {
  .scs__title {
    flex: 1 1 100%;
  }
}
.scs__title {
  font-size: 13px;
  font-weight: 600;
}
.scs__changed {
  padding: 2px 10px;
  border-radius: 9999px;
  background: rgba(var(--v-theme-warning), 0.18);
  color: rgb(var(--v-theme-warning));
  font-size: 11px;
}
.scs__none {
  margin: 0;
  font-size: 12px;
}
.scs :deep(.cv-comments) {
  padding: 8px 12px;
  border-radius: 10px;
  border-width: 1px 1px 1px 4px;
  border-style: solid;
}
</style>
