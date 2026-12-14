<script setup lang="ts">
/** PL-9.1 — the button "AI draft" of a step. While a run is going it says so and cannot be pressed: that run is everybody's. */
import { useI18n } from 'vue-i18n'

import type { AiDrafts } from '../composables/useAiDrafts'

const props = defineProps<{
  ai: AiDrafts
  disabled?: boolean
  /** Other words than "AI draft", and the name tests find it by ("Translate again"). */
  label?: string
  testId?: string
}>()
const emit = defineEmits<{ ask: [] }>()
const { t } = useI18n()
const going = props.ai.going
const loaded = props.ai.loaded
</script>

<template>
  <v-btn
    variant="flat"
    size="small"
    class="ai-ask-btn"
    prepend-icon="mdi-creation-outline"
    :disabled="disabled || going || !loaded"
    :data-test="testId ?? 'ai-ask'"
    @click="emit('ask')"
  >
    {{ label ?? t('app.strategy.ai.button') }}
  </v-btn>
</template>

<style scoped>
/*
 * Frame 13:428 draws "Import from brief" with the spark, 28 high, radius 8, 13 px text in the accent on a tint of it. The agent's own
 * colour in the other two frames is violet, and green is the accept button here, so the tint and the text are violet.
 */
.ai-ask-btn.ai-ask-btn {
  --ai: var(--agency-brand-violet);
  height: auto;
  min-height: 0;
  padding: 6px 12px;
  border: 1px solid transparent !important;
  border-radius: 8px;
  background-color: color-mix(in srgb, var(--ai) 16%, transparent) !important;
  color: var(--ai) !important;
  font-size: 13px;
  font-weight: 600;
  letter-spacing: normal;
  text-transform: none;
}
.ai-ask-btn.ai-ask-btn.v-btn--disabled {
  color: rgb(var(--v-theme-text-tertiary)) !important;
  background-color: color-mix(in srgb, var(--ai) 8%, transparent) !important;
  opacity: 1;
}
.ai-ask-btn :deep(.v-btn__prepend) {
  margin-inline: 0 8px;
  font-size: 14px;
}
</style>
