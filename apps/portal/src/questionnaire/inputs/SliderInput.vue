<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { QDef } from '@/questionnaire/definition'

/**
 * "How provocative": five steps on a line. A native range input (keyboard, touch and screen reader work as built); the five names sit under
 * it and the picked one is named with its explanation. The stored value is `{ choice: ['3'] }`. Nothing is picked until the person moves it.
 */
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()
const { t } = useI18n()

const steps = computed(() => props.def.options ?? [])
const picked = computed(() => {
  const v = props.modelValue as { choice?: string[] } | null
  const c = v?.choice?.[0]
  return c === undefined ? null : steps.value.indexOf(c)
})
const fill = computed(() =>
  picked.value === null ? 0 : (picked.value / (steps.value.length - 1)) * 100,
)
function set(index: number): void {
  const key = steps.value[index]
  if (key !== undefined) emit('update:modelValue', { choice: [key] })
}
</script>

<template>
  <div class="qn-slider" :data-test="`q-${def.key}`">
    <div class="qn-slider__track">
      <div class="qn-slider__fill" :style="{ width: `${fill}%` }" />
      <input
        class="qn-slider__input"
        type="range"
        min="0"
        :max="steps.length - 1"
        step="1"
        :value="picked ?? 0"
        :aria-labelledby="labelledby"
        :aria-valuetext="
          picked === null ? t('q.sliderUnset') : t(`cv.q.opt.${def.key}.${steps[picked]}`)
        "
        :data-test="`q-${def.key}-range`"
        @input="set(Number(($event.target as HTMLInputElement).value))"
        @change="emit('commit')"
        @pointerup="picked === null && set(0)"
      />
    </div>
    <div class="qn-slider__labels" aria-hidden="true">
      <span
        v-for="(s, i) in steps"
        :key="s"
        class="qn-slider__label"
        :class="{ 'qn-slider__label--on': picked === i }"
        >{{ t(`cv.q.opt.${def.key}.${s}`) }}</span
      >
    </div>
    <p v-if="picked !== null" class="qn-hint" :data-test="`q-${def.key}-explain`">
      {{ t(`cv.q.explain.${def.key}.${steps[picked]}`) }}
    </p>
    <p v-else class="qn-hint" :data-test="`q-${def.key}-unset`">{{ t('q.sliderUnset') }}</p>
  </div>
</template>

<style scoped>
.qn-slider__track {
  position: relative;
  height: 20px;
}
.qn-slider__track::before {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  top: 8px;
  height: 4px;
  border-radius: 2px;
  background: rgb(var(--v-theme-outline));
}
.qn-slider__fill {
  position: absolute;
  left: 0;
  top: 8px;
  height: 4px;
  border-radius: 2px;
  background: rgb(var(--v-theme-primary));
}
.qn-slider__input {
  position: absolute;
  inset: 0;
  width: 100%;
  margin: 0;
  background: transparent;
  accent-color: rgb(var(--v-theme-primary));
  cursor: pointer;
}
.qn-slider__labels {
  display: flex;
  justify-content: space-between;
  margin-top: 6px;
}
.qn-slider__label {
  flex: 1;
  font-size: 12px;
  text-align: center;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-slider__label:first-child {
  text-align: left;
}
.qn-slider__label:last-child {
  text-align: right;
}
.qn-slider__label--on {
  color: rgb(var(--v-theme-primary-text));
}
</style>
