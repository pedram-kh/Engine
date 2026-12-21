<script setup lang="ts">
/**
 * PL-7.2 — the "This wave" card of the Deliverables page: how many ads there are, in which state, and whether the wave is ready for the
 * client. Its own component since the staging walk (C13): with client ad review on it stands under "1. From the editor", spread over the
 * width (`wide`); without it, in the side column as before.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingDeliverables } from '@catalyst/api-client'

import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { AD_STATE_TONES, uploadedOfTotal } from '@/modules/editing/adView'

const props = defineProps<{ data: EditingDeliverables; wide?: boolean }>()
const { t } = useI18n()

const STATES = ['empty', 'uploaded', 'in_review', 'changes_requested', 'approved'] as const

const tally = computed(() => uploadedOfTotal(props.data.counts))
/** The wave's creators (the server's total: an editor's list holds only their own jobs, walk fix B3). */
const creatorCount = computed(() => props.data.counts.creators)
/**
 * One segment per ad, coloured by its state (frame 05's bar). The team: in creator order, from the list. An editor (walk fix B3):
 * the list holds only their own jobs, so the bar is drawn from the wave's totals, state by state.
 */
const segments = computed(() =>
  props.data.read_only
    ? STATES.flatMap((s) => Array.from({ length: props.data.counts[s] }, () => s))
    : props.data.creators.flatMap((g) => g.jobs.flatMap((j) => j.ads.map((a) => a.state))),
)
</script>

<template>
  <div
    class="dlv__card editing-surface"
    :class="{ 'dlv__card--wide': wide }"
    data-test="deliverables-counts"
  >
    <h2 class="dlv__h2">{{ t('app.editing.deliverables.batch') }}</h2>
    <p class="dlv__big">
      <span class="dlv__bignum">{{ tally.uploaded }}</span>
      <!-- C4: "1 creators" was one string with the count inside; the creators now take the language's plural form. -->
      <span class="editing-text-secondary" data-test="deliverables-tally"
        >{{ t('app.editing.deliverables.ofAds', { total: tally.total }) }} ·
        {{
          t('app.editing.deliverables.creatorCount', { count: creatorCount }, creatorCount)
        }}</span
      >
    </p>
    <div v-if="segments.length > 0" class="dlv__bar" aria-hidden="true">
      <span
        v-for="(s, i) in segments"
        :key="i"
        class="dlv__seg"
        :class="`dlv__seg--${AD_STATE_TONES[s] ?? 'neutral'}`"
      />
    </div>
    <ul class="dlv__states">
      <li v-for="s in STATES" :key="s" :data-test="`deliverables-count-${s}`">
        <AgencyStatusPill
          :tone="AD_STATE_TONES[s] ?? 'neutral'"
          :label="t(`app.editing.ads.state.${s}`)"
        />
        <span>{{ data.counts[s] }}</span>
      </li>
      <li data-test="deliverables-count-jobs-in-review">
        <span class="editing-text-secondary">{{ t('app.editing.deliverables.jobsInReview') }}</span>
        <span>{{ data.counts.jobs_in_review }} / {{ data.counts.jobs }}</span>
      </li>
      <li data-test="deliverables-count-jobs-changes">
        <span class="editing-text-secondary">{{ t('app.editing.deliverables.jobsChanges') }}</span>
        <span>{{ data.counts.jobs_changes_requested ?? 0 }} / {{ data.counts.jobs }}</span>
      </li>
      <li data-test="deliverables-count-jobs-approved">
        <span class="editing-text-secondary">{{ t('app.editing.deliverables.jobsApproved') }}</span>
        <span>{{ data.counts.jobs_approved ?? 0 }} / {{ data.counts.jobs }}</span>
      </li>
    </ul>
    <v-divider class="my-2" />
    <div
      class="dlv__ready"
      data-test="deliverables-ready"
      :data-ready="data.ready_for_client ? 'yes' : 'no'"
    >
      <v-icon
        :icon="data.ready_for_client ? 'mdi-check-circle-outline' : 'mdi-lock-outline'"
        size="16"
      />
      <span>{{ t('app.editing.deliverables.readyLabel') }}</span>
      <strong>{{
        data.ready_for_client
          ? t('app.editing.deliverables.readyYes')
          : t('app.editing.deliverables.readyNo')
      }}</strong>
    </div>
    <p
      v-if="data.ready_for_client && !wide"
      class="text-caption editing-text-secondary mt-2 mb-0"
      data-test="deliverables-ready-later"
    >
      {{ t('app.editing.deliverables.readyLater') }}
    </p>
  </div>
</template>

<style scoped>
.dlv__card {
  padding: 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.dlv__h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
}
.dlv__big {
  margin: 0;
  display: flex;
  align-items: flex-end;
  gap: 10px;
  font-size: 14px;
}
.dlv__bignum {
  font-size: 36px;
  font-weight: 500;
  line-height: 40px;
}
.dlv__bar {
  display: flex;
  gap: 4px;
  flex-wrap: wrap;
}
.dlv__seg {
  width: 12px;
  height: 5px;
  border-radius: 999px;
  background: rgb(var(--v-theme-border-color));
}
.dlv__seg--success {
  background: rgb(var(--v-theme-success));
}
.dlv__seg--info {
  background: rgb(var(--v-theme-info));
}
.dlv__seg--danger {
  background: rgb(var(--v-theme-error));
}
.dlv__seg--warning {
  background: rgb(var(--v-theme-warning));
}
.dlv__states {
  list-style: none;
  margin: 0;
  padding: 0;
}
.dlv__states li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 8px 0;
  font-size: 13px;
}
.dlv__ready {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
}
.dlv__ready strong {
  margin-left: auto;
}
/* In part 1 the card has the width of the page: the states stand in two columns. */
.dlv__card--wide .dlv__states {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
  gap: 0 32px;
}
</style>
