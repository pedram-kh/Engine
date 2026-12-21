<script setup lang="ts">
/**
 * Staging walk C10 — where the editing of a creator's footage stands, on the creator card, the script and the board card's detail: "In the
 * open pool", "With Mia", "Edits to review", "Edits approved" or "Waiting for a new clip", with one link to the wave's Editing page. The
 * server sends the lines only with the editing flag on and once a job exists; without lines this draws nothing.
 */
import type { HandoffEditingLine } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import { editingWord } from '../handoffLogic'

const props = defineProps<{
  lines: HandoffEditingLine[]
  brandId: string
  waveId: string
  /** Only this script's line (the Scripts step); without it every script, each named when there are several. */
  script?: string
}>()
const { t } = useI18n()

const shown = computed(() =>
  props.script === undefined ? props.lines : props.lines.filter((l) => l.script === props.script),
)
</script>

<template>
  <div v-if="shown.length > 0" class="esl" data-test="editing-state">
    <div v-for="l in shown" :key="l.job" class="esl__line" :data-editing="l.state">
      <span v-if="shown.length > 1" class="esl__script">{{
        t('app.strategy.handoff.editing.script', { n: l.script_number })
      }}</span>
      <AgencyStatusPill
        :tone="editingWord(l).tone"
        :label="t(`app.strategy.handoff.editing.${editingWord(l).key}`, { name: l.editor ?? '' })"
        :data-test="`editing-state-${l.job}`"
      />
    </div>
    <RouterLink
      class="esl__link"
      :to="{ name: 'waves.editing', params: { ulid: brandId, waveUlid: waveId } }"
      data-test="editing-state-open"
      >{{ t('app.strategy.handoff.editing.open') }}</RouterLink
    >
  </div>
</template>

<style scoped>
.esl {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  min-width: 0;
}
.esl__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  min-width: 0;
}
.esl__script {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.esl__link {
  font-size: 12px;
  font-weight: 500;
  color: rgb(var(--v-theme-primary));
}
</style>
