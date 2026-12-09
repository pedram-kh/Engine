<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — "Review ads" on the board card drawer. The drawer knows the wave creator (`wave_handoff.review.slot`); the
 * wave's editing jobs carry the same id (`slot`), so this finds the creator's jobs that were sent for review and links each to the
 * review page. It is drawn only by a drawer whose wave card has a review node AND whose reader has `features.editing` (the drawer
 * passes it as a zero-or-one list), so a drawer with the flag off asks nothing and gains no node. With no reviewable job it draws
 * nothing.
 */
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingJobRow } from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { reviewable } from '@/modules/editing/jobView'
import { reviewLineParts } from '@/modules/editing/adView'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'

const props = defineProps<{
  agencyId: string
  brandId: string
  waveId: string
  creatorSlot: string
}>()

const { t } = useI18n()

const jobs = ref<EditingJobRow[]>([])

onMounted(async () => {
  try {
    const all = await editingApi.jobs(props.agencyId, 'all', props.waveId)
    jobs.value = all.filter((j) => j.slot === props.creatorSlot && reviewable(j.state))
  } catch {
    jobs.value = []
  }
})

/** PL-7.3: the job's review line ("2 approved · 1 sent back · Round 2") as a zero-or-one list: nothing decided, no node. */
function reviewLines(j: EditingJobRow): string[] {
  const parts = reviewLineParts(j.ads, j.round)
  return parts.length === 0 ? [] : [parts.map((p) => t(p.key, p.values)).join(' · ')]
}
</script>

<template>
  <div
    v-if="jobs.length > 0"
    class="d-flex flex-column ga-2 mt-3"
    data-test="board-card-review-ads"
  >
    <div
      v-for="j in jobs"
      :key="j.id"
      class="d-flex flex-wrap align-center ga-2"
      :data-test="`board-card-review-state-${j.id}`"
    >
      <v-btn
        size="small"
        variant="tonal"
        color="primary"
        class="text-none"
        prepend-icon="mdi-movie-check-outline"
        :to="{
          name: 'waves.editing.review',
          params: { ulid: brandId, waveUlid: waveId, jobUlid: j.id },
        }"
        :data-test="`board-card-review-ads-${j.id}`"
      >
        {{
          jobs.length > 1
            ? t('app.editing.review.openScript', { n: j.script_number })
            : t('app.editing.review.open')
        }}
      </v-btn>
      <EditingJobPill :job="j" />
      <span
        v-for="line in reviewLines(j)"
        :key="`review-${j.id}-${line}`"
        class="text-caption text-medium-emphasis"
        >{{ line }}</span
      >
    </div>
  </div>
</template>
