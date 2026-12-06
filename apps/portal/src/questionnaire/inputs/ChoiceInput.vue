<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { OTHER_MAX, type QDef } from '@/questionnaire/definition'

/**
 * Chips: `single` picks one, `multi` picks up to `max` ("3 of 3 selected"). The stored value is `{ choice: [keys], other?, detail? }`.
 * A question that allows a free option shows an "Other" field (it counts as one pick). The spend range asks "This is our" current or planned.
 */
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()
const { t } = useI18n()

interface Value {
  choice: string[]
  other?: string
  detail?: string
}
const value = computed<Value>(() => {
  const v = props.modelValue as Partial<Value> | null
  return { choice: Array.isArray(v?.choice) ? v.choice : [], other: v?.other, detail: v?.detail }
})
const multi = computed(() => props.def.kind === 'multi')
const picked = computed(() => value.value.choice.length + (value.value.other ? 1 : 0))
const full = computed(() => multi.value && picked.value >= props.def.max)
const limited = computed(() => multi.value && props.def.max < (props.def.options?.length ?? 0))

function push(next: Value): void {
  const out: Value = { choice: next.choice }
  if (next.other !== undefined && next.other !== '') out.other = next.other
  if (next.detail !== undefined && next.detail !== '') out.detail = next.detail
  emit('update:modelValue', out)
  emit('commit')
}
function toggle(option: string): void {
  const on = value.value.choice.includes(option)
  if (multi.value) {
    if (!on && full.value) return
    push({
      ...value.value,
      choice: on ? value.value.choice.filter((c) => c !== option) : [...value.value.choice, option],
    })
  } else {
    push({ ...value.value, choice: on ? [] : [option] })
  }
}
function setDetail(d: string): void {
  push({ ...value.value, detail: value.value.detail === d ? '' : d })
}
function setOther(e: Event): void {
  emit('update:modelValue', {
    choice: value.value.choice,
    ...(value.value.detail ? { detail: value.value.detail } : {}),
    other: (e.target as HTMLInputElement).value,
  })
}
</script>

<template>
  <div class="qn-choice" :data-test="`q-${def.key}`">
    <div class="qn-choice__chips" role="group" :aria-labelledby="labelledby">
      <button
        v-for="o in def.options"
        :key="o"
        type="button"
        class="qn-chip"
        :class="{
          'qn-chip--on': value.choice.includes(o),
          'qn-chip--card': def.key === 'goal_primary',
        }"
        :aria-pressed="value.choice.includes(o) ? 'true' : 'false'"
        :disabled="multi && full && !value.choice.includes(o)"
        :data-test="`q-${def.key}-opt-${o}`"
        @click="toggle(o)"
      >
        <span v-if="value.choice.includes(o)" class="mdi mdi-check" aria-hidden="true" />
        <span class="qn-chip__text">
          {{ t(`cv.q.opt.${def.key}.${o}`) }}
          <span
            v-if="def.key === 'goal_primary'"
            class="qn-chip__sub"
            :data-test="`q-${def.key}-sub-${o}`"
            >{{ t(`q.goalSub.${o}`) }}</span
          >
        </span>
      </button>
      <span v-if="limited" class="qn-choice__count" :data-test="`q-${def.key}-count`">{{
        t('q.selected', { n: picked, max: def.max })
      }}</span>
    </div>
    <input
      v-if="def.allowOther"
      class="qn-field qn-choice__other"
      type="text"
      :maxlength="OTHER_MAX"
      :placeholder="t('q.otherPlaceholder')"
      :value="value.other ?? ''"
      :aria-label="t('q.otherLabel')"
      :data-test="`q-${def.key}-other`"
      @input="setOther"
      @blur="emit('commit')"
    />
    <div v-if="def.details" class="qn-choice__detail" role="group" :aria-label="t('q.thisIsOur')">
      <span class="qn-choice__detail-label">{{ t('q.thisIsOur') }}</span>
      <button
        v-for="d in def.details"
        :key="d"
        type="button"
        class="qn-chip"
        :class="{ 'qn-chip--on': value.detail === d }"
        :aria-pressed="value.detail === d ? 'true' : 'false'"
        :data-test="`q-${def.key}-detail-${d}`"
        @click="setDetail(d)"
      >
        <span v-if="value.detail === d" class="mdi mdi-check" aria-hidden="true" />
        {{ t(`cv.q.detail.${def.key}.${d}`) }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.qn-choice__chips,
.qn-choice__detail {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}
.qn-chip__text {
  display: grid;
  text-align: start;
}
.qn-chip__sub {
  font-size: 12px;
  font-weight: 400;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-choice__count {
  margin-left: auto;
  font-size: 12px;
  color: rgb(var(--v-theme-primary-text));
}
.qn-choice__other {
  margin-top: 12px;
}
.qn-choice__detail {
  margin-top: 12px;
}
.qn-choice__detail-label {
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
