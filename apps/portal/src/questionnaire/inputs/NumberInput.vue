<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { QDef } from '@/questionnaire/definition'

/** A number answer `{ number }` with a unit in front (a currency, for the cost target) or behind ("x", "per order"). */
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()
const { t } = useI18n()

const shown = computed(() => {
  const v = props.modelValue as { number?: number | string } | null
  return v?.number === undefined || v.number === null ? '' : String(v.number)
})
const prefix = computed(() => (props.def.key === 'cpa_target' ? '€' : ''))
const suffix = computed(() =>
  props.def.key === 'cpa_target'
    ? t('cv.q.unit.perOrder')
    : props.def.key === 'roas_target'
      ? 'x'
      : '',
)
function input(e: Event): void {
  emit('update:modelValue', { number: (e.target as HTMLInputElement).value })
}
</script>

<template>
  <div class="qn-number" :data-test="`q-${def.key}`">
    <span v-if="prefix" class="qn-number__unit qn-number__unit--pre">{{ prefix }}</span>
    <input
      class="qn-field"
      :class="{ 'qn-number--pre': prefix !== '' }"
      type="text"
      inputmode="decimal"
      :value="shown"
      :aria-labelledby="labelledby"
      :aria-invalid="invalid ? 'true' : undefined"
      :data-test="`q-${def.key}-input`"
      @input="input"
      @blur="emit('commit')"
    />
    <span v-if="suffix" class="qn-number__unit qn-number__unit--post">{{ suffix }}</span>
  </div>
</template>

<style scoped>
.qn-number {
  position: relative;
}
.qn-number--pre {
  padding-left: 28px;
}
.qn-number__unit {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
  pointer-events: none;
}
.qn-number__unit--pre {
  left: 12px;
}
.qn-number__unit--post {
  right: 12px;
}
</style>
