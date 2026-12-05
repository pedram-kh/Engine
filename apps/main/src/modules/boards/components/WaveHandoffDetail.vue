<script setup lang="ts">
/**
 * PL-6.2 F3 (ruling B): what the board card drawer's Detail tab says about a creator on a WAVE campaign with the hand-off
 * on: the wave status chip, the brief state (with the reasons when it is not ready, and the creator's own words when
 * she declined), and the three dates. A wave has no draft, post or contract, so none of those is drawn here.
 * Plain text only; the decline reason is the creator's own words and is never rendered as HTML.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { WaveCreatorHandoff } from '@catalyst/api-client'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { canReviewFootage, footageChip } from '@/modules/strategy/footageLogic'
import { chipKey, chipTone, dayLabel, reasonKey } from '@/modules/strategy/handoffLogic'

const props = defineProps<{
  waveStatus: 'shortlisted' | 'contacted' | 'confirmed' | 'declined'
  handoff: WaveCreatorHandoff
}>()

const emit = defineEmits<{ review: [] }>()
const { t } = useI18n()

const briefChip = computed(() => chipKey(props.handoff))
// Ruling C: once the brief is sent (and not declined) the agency's chip reads "Confirmed".
const statusLabel = computed(() =>
  props.handoff.state !== 'not_sent' && props.handoff.state !== 'declined'
    ? t('app.campaigns.assignmentStatus.confirmed')
    : t(`app.strategy.creators.status.${props.waveStatus}`),
)
// PL-6.3: the footage state, once the brief is sent (a zero-or-one list: before it the drawer gains no node).
const footageItems = computed<number[]>(() =>
  props.handoff.state !== 'not_sent' && props.handoff.state !== 'declined' ? [1] : [],
)
const footageView = computed(() => footageChip(props.handoff.footage))
const footageSummary = computed(() => props.handoff.footage)
const reasons = computed(() =>
  props.handoff.state === 'not_sent' && !props.handoff.ready ? props.handoff.reasons : [],
)
</script>

<template>
  <div class="wave-detail mt-4" data-test="board-card-drawer-wave">
    <div class="text-overline text-medium-emphasis">
      {{ t('app.strategy.handoff.label') }}
    </div>
    <div class="d-flex flex-wrap align-center ga-2">
      <AgencyStatusPill
        :tone="waveStatus === 'declined' ? 'danger' : 'success'"
        :label="statusLabel"
        data-test="board-card-drawer-wave-status"
      />
      <AgencyStatusPill
        :tone="chipTone(briefChip)"
        :label="t(`app.strategy.handoff.chip.${briefChip}`)"
        data-test="board-card-drawer-wave-brief"
      />
    </div>
    <div
      v-for="n in footageItems"
      :key="`footage-${n}`"
      class="wave-detail__footage"
      data-test="board-card-drawer-wave-footage-block"
    >
      <div class="text-overline text-medium-emphasis">{{ t('app.strategy.footage.label') }}</div>
      <div class="d-flex flex-wrap align-center ga-2">
        <AgencyStatusPill
          :tone="footageView.tone"
          :label="t(`app.strategy.footage.chip.${footageView.key}`, footageView.params)"
          data-test="board-card-drawer-wave-footage"
        />
        <span
          v-if="footageSummary && canReviewFootage(footageSummary)"
          class="text-body-2 text-medium-emphasis"
          data-test="board-card-drawer-wave-footage-counts"
        >
          {{
            t('app.strategy.footage.counts', {
              approved: footageSummary.approved,
              slots: footageSummary.slots,
              refilm: footageSummary.refilm,
            })
          }}
        </span>
      </div>
      <v-btn
        v-if="footageSummary && canReviewFootage(footageSummary)"
        color="primary"
        variant="tonal"
        size="small"
        class="mt-2"
        data-test="board-card-drawer-wave-review"
        @click="emit('review')"
      >
        {{ t('app.strategy.footage.review') }}
      </v-btn>
    </div>
    <ul
      v-if="reasons.length > 0"
      class="wave-detail__list"
      data-test="board-card-drawer-wave-reasons"
    >
      <li v-for="code in reasons" :key="code">
        {{ t(`app.strategy.handoff.${reasonKey(code)}`) }}
      </li>
    </ul>
    <v-alert
      v-for="r in handoff.other_work ?? []"
      :key="`${r.from}|${r.to}`"
      type="info"
      variant="tonal"
      density="compact"
      icon="mdi-calendar-blank"
      data-test="board-card-drawer-wave-other-work"
    >
      {{ t('app.strategy.handoff.otherWork', { from: dayLabel(r.from), to: dayLabel(r.to) }) }}
    </v-alert>
    <p
      v-if="handoff.dates"
      class="text-body-2 text-medium-emphasis mb-0"
      data-test="board-card-drawer-wave-dates"
    >
      {{
        t('app.strategy.handoff.datesLine', {
          ack: dayLabel(handoff.dates.acknowledge_by),
          film: dayLabel(handoff.dates.film_by),
          upload: dayLabel(handoff.dates.upload_by),
        })
      }}
    </p>
    <p
      v-if="handoff.state === 'declined'"
      class="text-body-2 mb-0"
      data-test="board-card-drawer-wave-declined"
    >
      <template v-if="handoff.decline_reason">{{
        t('app.strategy.handoff.declinedWhy', { reason: handoff.decline_reason })
      }}</template>
      <template v-else>{{ t('app.strategy.handoff.declinedPlain') }}</template>
    </p>
  </div>
</template>

<style scoped>
.wave-detail__list {
  margin: 4px 0 0;
  padding-left: 18px;
}
</style>
