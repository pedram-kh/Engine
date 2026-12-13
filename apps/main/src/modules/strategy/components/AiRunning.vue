<script setup lang="ts">
/**
 * PL-9.1 — a run that is going (frame 13:1867, "Generating"). A real answer can take minutes: the bar does not pretend to know how far it
 * is (the answer comes in one piece, so there is no "7 of 12"), and after a minute the time so far is written, so a long wait reads as a
 * wait and not as a fault.
 */
import type { AiRun } from '@catalyst/api-client'
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { askedText } from '../aiLogic'

const props = defineProps<{ run: AiRun }>()
const { t, locale } = useI18n()

const now = ref(Date.now())
const clock = setInterval(() => {
  now.value = Date.now()
}, 10_000)
onBeforeUnmount(() => clearInterval(clock))

const minutes = computed(() => Math.floor((now.value - Date.parse(props.run.asked_at)) / 60_000))
const asked = computed(() => askedText(props.run, t, locale.value))
</script>

<template>
  <div class="ai-run" data-test="ai-running" :data-state="run.state">
    <div class="ai-run__head">
      <v-icon icon="mdi-creation-outline" size="18" class="ai-run__spark" aria-hidden="true" />
      <span class="ai-run__title" role="status" data-test="ai-running-title">{{
        run.state === 'asked' ? t('app.strategy.ai.run.waiting') : t('app.strategy.ai.run.writing')
      }}</span>
      <span v-if="minutes >= 1" class="ai-run__time" data-test="ai-running-minutes">{{
        t('app.strategy.ai.run.minutes', { n: minutes })
      }}</span>
    </div>
    <div class="ai-run__bar" aria-hidden="true"><span class="ai-run__bar-part" /></div>
    <div class="ai-run__bones" aria-hidden="true">
      <span v-for="n in 3" :key="n" class="ai-run__bone"><i /><i /></span>
    </div>
    <p class="ai-run__note" data-test="ai-running-note">
      {{ asked }} {{ t('app.strategy.ai.run.note') }}
    </p>
  </div>
</template>

<style scoped>
/*
 * Values from frame 13:1869: gap 14; spark 18 with gap 10; title 15 / 600; the bar 6 high, radius 999, raised fill with a violet part;
 * boxes with padding 10, radius 6, gap 6 and two lines of 6; the note 12 in the tertiary text.
 */
.ai-run {
  --ai: var(--agency-brand-violet);
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.ai-run__head {
  display: flex;
  align-items: center;
  gap: 10px;
}
.ai-run__spark {
  color: var(--ai);
}
.ai-run__title {
  font-size: 15px;
  font-weight: 600;
  line-height: normal;
  color: rgb(var(--v-theme-on-surface));
}
.ai-run__time {
  margin-left: auto;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.ai-run__bar {
  height: 6px;
  border-radius: 9999px;
  overflow: hidden;
  background: rgb(var(--v-theme-surface-bright));
}
.ai-run__bar-part {
  display: block;
  width: 30%;
  height: 6px;
  border-radius: 3px;
  background: var(--ai);
  animation: ai-run-slide 3.2s ease-in-out infinite alternate;
}
@keyframes ai-run-slide {
  from {
    transform: translateX(0);
  }
  to {
    transform: translateX(233%);
  }
}
.ai-run__bones {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}
.ai-run__bone {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px;
  border-radius: 6px;
  background: rgb(var(--v-theme-surface-bright));
}
.ai-run__bone i {
  width: 60%;
  height: 6px;
  border-radius: 3px;
  background: rgb(var(--v-theme-border-color));
}
.ai-run__bone i:last-child {
  width: 40%;
}
.ai-run__note {
  margin: 0;
  font-size: 12px;
  line-height: 17px;
  color: rgb(var(--v-theme-text-tertiary));
}
@media (prefers-reduced-motion: reduce) {
  .ai-run__bar-part {
    width: 100%;
    opacity: 0.5;
    animation: none;
  }
}
</style>
