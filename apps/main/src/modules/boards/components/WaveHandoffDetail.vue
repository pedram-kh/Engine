<script setup lang="ts">
/**
 * PL-6.2 F3 (ruling B): what the board card drawer's Detail tab says about a creator on a WAVE campaign with the hand-off
 * on: the wave status chip, the brief state (with the reasons when it is not ready, and the creator's own words when
 * she declined), and the three dates. A wave has no draft, post or contract, so none of those is drawn here.
 * Plain text only; the decline reason is the creator's own words and is never rendered as HTML.
 *
 * Staging walk C12: four parts, each with its title: Brief (with its three dates), Footage, Ads from the editor (where the editing stands, and
 * the slot `ads` for the "Review ads" links) and Ads with the client. A part is drawn only once there is something in it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { WaveCreatorHandoff } from '@catalyst/api-client'
import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import EditingStateLines from '@/modules/strategy/components/EditingStateLines.vue'
import { canReviewFootage, footageChip } from '@/modules/strategy/footageLogic'
import { chipKey, chipTone, dayLabel, reasonKey } from '@/modules/strategy/handoffLogic'

const props = defineProps<{
  waveStatus: 'shortlisted' | 'contacted' | 'confirmed' | 'declined'
  handoff: WaveCreatorHandoff
  /** The wave's place, for the link to Editing. */
  place?: { brand: string; wave: string } | null
  /** What the client said of the ads with them (the board card's own data; no request). */
  adsClient?: { state: 'with_client' | 'changes' | 'approved'; count: number } | null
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
const DATES = [
  { key: 'ack', of: 'acknowledge_by' },
  { key: 'film', of: 'film_by' },
  { key: 'upload', of: 'upload_by' },
] as const
const editing = computed(() =>
  footageItems.value.length === 0 || !props.place ? [] : (props.handoff.editing ?? []),
)
const clientTone = computed(() =>
  props.adsClient?.state === 'approved'
    ? 'success'
    : props.adsClient?.state === 'changes'
      ? 'warning'
      : 'info',
)
const reasons = computed(() =>
  props.handoff.state === 'not_sent' && !props.handoff.ready ? props.handoff.reasons : [],
)
</script>

<template>
  <div class="wave-detail mt-4" data-test="board-card-drawer-wave">
    <section class="wave-detail__part" data-test="board-card-drawer-part-brief">
      <h3 class="wave-detail__title">{{ t('app.strategy.handoff.label') }}</h3>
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
      <ul
        v-if="reasons.length > 0"
        class="wave-detail__list"
        data-test="board-card-drawer-wave-reasons"
      >
        <li v-for="code in reasons" :key="code">
          {{ t(`app.strategy.handoff.${reasonKey(code)}`) }}
        </li>
      </ul>
      <dl v-if="handoff.dates" class="wave-detail__dates" data-test="board-card-drawer-wave-dates">
        <div v-for="d in DATES" :key="d.key">
          <dt>{{ t(`app.strategy.handoff.dates.${d.key}`) }}</dt>
          <dd>{{ dayLabel(handoff.dates[d.of]) }}</dd>
        </div>
      </dl>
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
    </section>
    <div
      v-for="n in footageItems"
      :key="`footage-${n}`"
      class="wave-detail__part"
      data-test="board-card-drawer-wave-footage-block"
    >
      <h3 class="wave-detail__title">{{ t('app.strategy.footage.label') }}</h3>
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
    <section
      v-if="editing.length > 0 && place"
      class="wave-detail__part"
      data-test="board-card-drawer-part-editor"
    >
      <h3 class="wave-detail__title">{{ t('app.strategy.handoff.detail.adsEditor') }}</h3>
      <EditingStateLines :lines="editing" :brand-id="place.brand" :wave-id="place.wave" />
      <slot name="ads" />
    </section>
    <section
      v-if="adsClient"
      class="wave-detail__part"
      data-test="board-card-drawer-part-client"
      :data-client="adsClient.state"
    >
      <h3 class="wave-detail__title">{{ t('app.strategy.handoff.detail.adsClient') }}</h3>
      <div>
        <AgencyStatusPill
          :tone="clientTone"
          :label="
            t(
              `app.strategy.handoff.detail.client.${adsClient.state}`,
              { count: adsClient.count },
              adsClient.count,
            )
          "
        />
      </div>
    </section>
  </div>
</template>

<style scoped>
.wave-detail {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.wave-detail__part {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border-radius: 10px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.12);
}
.wave-detail__title {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  line-height: 18px;
}
.wave-detail__dates {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
  gap: 8px;
  margin: 0;
}
.wave-detail__dates dt {
  font-size: 11px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.wave-detail__dates dd {
  margin: 0;
  font-size: 13px;
  font-weight: 500;
}
.wave-detail__list {
  margin: 0;
  padding-left: 18px;
}
</style>
