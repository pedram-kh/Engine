<script setup lang="ts">
/**
 * PL-6.3 (row 112) — one date field for every hand-off screen: a read-only field that shows the day in the ONE format of the
 * hand-off screens ("8 Dec 2026", in the language of the app), with the calendar in a menu. It replaces the browser's own date
 * input, which wrote "08/12/2026" in the browser's language while the text beside it wrote "Dec 7, 2026".
 * The value stays `YYYY-MM-DD`: the calendar day the agency means, never shifted by a time zone.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { VDatePicker } from 'vuetify/components/VDatePicker'

import { dayLabel } from '../handoffLogic'

const props = withDefaults(
  defineProps<{
    modelValue: string
    label: string
    min?: string
    errors?: readonly string[]
    disabled?: boolean
    hint?: string
    persistentHint?: boolean
    hideDetails?: boolean | 'auto'
  }>(),
  {
    min: undefined,
    errors: () => [],
    disabled: false,
    hint: undefined,
    persistentHint: false,
    hideDetails: false,
  },
)
defineOptions({ inheritAttrs: false })
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const { locale } = useI18n()
const open = ref(false)

const shown = computed(() =>
  props.modelValue === '' ? '' : dayLabel(props.modelValue, String(locale.value)),
)
const picker = computed<Date | null>(() => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(props.modelValue)
  return m === null ? null : new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
})
const minDate = computed<Date | undefined>(() => {
  const m = props.min === undefined ? null : /^(\d{4})-(\d{2})-(\d{2})$/.exec(props.min)
  return m === null ? undefined : new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))
})
const pad = (n: number): string => String(n).padStart(2, '0')

function pick(value: unknown): void {
  const d = Array.isArray(value) ? value[0] : value
  if (d instanceof Date && !Number.isNaN(d.getTime()))
    emit('update:modelValue', `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`)
  open.value = false
}
</script>

<template>
  <v-menu
    v-model="open"
    :close-on-content-click="false"
    location="bottom start"
    :disabled="disabled"
  >
    <template #activator="{ props: menuProps }">
      <v-text-field
        v-bind="{ ...menuProps, ...$attrs }"
        :model-value="shown"
        :label="label"
        readonly
        append-inner-icon="mdi-calendar"
        variant="outlined"
        density="comfortable"
        :error-messages="errors as string[]"
        :disabled="disabled"
        :hint="hint"
        :persistent-hint="persistentHint"
        :hide-details="hideDetails"
      />
    </template>
    <VDatePicker
      :model-value="picker"
      :min="minDate"
      hide-header
      show-adjacent-months
      @update:model-value="pick"
    />
  </v-menu>
</template>
