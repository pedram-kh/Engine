<script setup lang="ts">
import { computed } from 'vue'

import type { QDef } from '@/questionnaire/definition'

/** A text answer: the stored value is `{ text }`. A short limit shows its count ("72 / 160"); one line for an id, a box for the rest. */
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()

const text = computed(() => {
  const v = props.modelValue as { text?: string } | null
  return typeof v?.text === 'string' ? v.text : ''
})
const oneLine = computed(() => props.def.max <= 40)
const counted = computed(() => props.def.max <= 160 && !oneLine.value)
function input(e: Event): void {
  emit('update:modelValue', { text: (e.target as HTMLInputElement | HTMLTextAreaElement).value })
}
</script>

<template>
  <div class="qn-text" :data-test="`q-${def.key}`">
    <input
      v-if="oneLine"
      class="qn-field"
      type="text"
      :value="text"
      :maxlength="def.max"
      :aria-labelledby="labelledby"
      :aria-invalid="invalid ? 'true' : undefined"
      :data-test="`q-${def.key}-input`"
      @input="input"
      @blur="emit('commit')"
    />
    <textarea
      v-else
      class="qn-textarea"
      :value="text"
      :maxlength="def.max"
      :aria-labelledby="labelledby"
      :aria-invalid="invalid ? 'true' : undefined"
      :data-test="`q-${def.key}-input`"
      @input="input"
      @blur="emit('commit')"
    />
    <span v-if="counted" class="qn-text__count" :data-test="`q-${def.key}-count`"
      >{{ text.length }} / {{ def.max }}</span
    >
  </div>
</template>

<style scoped>
.qn-text {
  position: relative;
}
.qn-text__count {
  position: absolute;
  right: 12px;
  bottom: 8px;
  font-size: 11px;
  color: rgb(var(--v-theme-text-tertiary));
}
</style>
