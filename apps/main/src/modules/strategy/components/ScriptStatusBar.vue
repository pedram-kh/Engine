<script setup lang="ts">
/**
 * PL-3.3 — the workflow bar above the brief (frame 13:3108, node 13:3379): Draft, Internal review, Client review, Approved as a
 * chain of pills (a check before the current one, a dot after; "Changes requested" stands in the last place), and on the right what
 * the person can do from here. Every agency role moves between Draft and Internal review and sends; only admin and manager record
 * the client's decision (staff never see that action). Nothing here locks a field: editing never changes the status.
 */
import type { ScriptReview, ScriptStatus } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { barIndex, barSteps, manualTargets, sendKind, statusTone } from '../scriptReviewLogic'

const props = defineProps<{
  status: ScriptStatus
  review: ScriptReview
  canDecide: boolean
  busy: boolean
  /** No concept chosen (a script from before concepts): it cannot be sent, and the bar says why. */
  noConcept?: boolean
}>()
const emit = defineEmits<{ move: [to: ScriptStatus]; send: []; decide: []; versions: [] }>()
const { t } = useI18n()

const steps = computed(() => barSteps(props.status))
const at = computed(() => barIndex(props.status))
const targets = computed(() => manualTargets(props.status))
const kind = computed(() => sendKind(props.review))
// The decision is asked for the newest version, and only while a version is out with the client.
const canRecord = computed(() => props.canDecide && props.review.latest_version !== null)
const hint = computed(() => {
  if (props.noConcept === true) return t('app.strategy.scripts.concept.sendBlocked')
  if (props.status === 'client_review') return t('app.strategy.scripts.review.hint.waiting')
  if (props.status === 'changes_requested') return t('app.strategy.scripts.review.hint.changes')
  return ''
})
</script>

<template>
  <div class="sbar" data-test="script-workflow">
    <ol class="sbar__chain" :aria-label="t('app.strategy.scripts.review.barLabel')">
      <template v-for="(s, i) in steps" :key="s">
        <li v-if="i > 0" class="sbar__chev" aria-hidden="true">
          <v-icon icon="mdi-chevron-right" size="12" />
        </li>
        <li
          class="sbar__pill"
          :class="[`sbar__pill--${statusTone(s)}`, { 'sbar__pill--on': i === at }]"
          :aria-current="i === at ? 'step' : undefined"
          :data-test="i === at ? 'script-status-pill' : `script-step-${s}`"
          :data-status="i === at ? s : undefined"
        >
          <v-icon v-if="i < at" icon="mdi-check" size="13" aria-hidden="true" />
          <span v-else class="sbar__dot" aria-hidden="true" />
          {{ t(`app.strategy.scripts.review.status.${s}`) }}
        </li>
      </template>
    </ol>

    <div class="sbar__acts">
      <span v-if="hint !== ''" class="sbar__hint" data-test="script-status-hint">{{ hint }}</span>
      <v-btn
        v-for="to in targets"
        :key="to"
        variant="text"
        size="small"
        :disabled="busy"
        :data-test="`script-move-${to}`"
        @click="emit('move', to)"
        >{{ t(`app.strategy.scripts.review.move.${to}`) }}</v-btn
      >
      <v-btn
        variant="outlined"
        size="small"
        prepend-icon="mdi-history"
        data-test="script-versions-open"
        @click="emit('versions')"
        >{{ t('app.strategy.scripts.review.versions.open', { n: review.versions }) }}</v-btn
      >
      <v-btn
        v-if="canRecord"
        variant="outlined"
        size="small"
        :disabled="busy"
        data-test="script-decide"
        @click="emit('decide')"
        >{{ t('app.strategy.scripts.review.decide.action') }}</v-btn
      >
      <v-btn
        color="primary"
        variant="flat"
        size="small"
        :disabled="busy || noConcept"
        :loading="busy"
        data-test="script-send"
        @click="emit('send')"
        >{{
          kind === 'send'
            ? t('app.strategy.scripts.review.send')
            : t('app.strategy.scripts.review.sendNew')
        }}</v-btn
      >
    </div>
  </div>
</template>

<style scoped>
.sbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 16px;
  padding: 10px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.sbar__chain {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.sbar__chev {
  display: inline-flex;
  color: rgb(var(--v-theme-on-surface-variant));
}
.sbar__pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 6px;
  border-radius: 9999px;
  font-size: 12px;
  font-weight: 400;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface-variant));
}
.sbar__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: currentcolor;
  opacity: 0.55;
}
.sbar__pill--on.sbar__pill--info {
  background: rgba(var(--v-theme-info), 0.15);
  color: rgb(var(--v-theme-info));
}
.sbar__pill--on.sbar__pill--warning {
  background: rgba(var(--v-theme-warning), 0.15);
  color: rgb(var(--v-theme-warning));
}
.sbar__pill--on.sbar__pill--success {
  background: rgba(var(--v-theme-success), 0.15);
  color: rgb(var(--v-theme-success));
}
.sbar__pill--on {
  font-weight: 600;
}
.sbar__pill--on.sbar__pill--neutral {
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-on-surface));
}
.sbar__acts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.sbar__hint {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
