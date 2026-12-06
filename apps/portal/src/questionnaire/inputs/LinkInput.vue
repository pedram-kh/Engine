<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { QDef } from '@/questionnaire/definition'

/** A link answer `{ url }` (https only: the server refuses anything else and the field says so). */
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()
const { t } = useI18n()

const url = computed(() => {
  const v = props.modelValue as { url?: string } | null
  return typeof v?.url === 'string' ? v.url : ''
})
function input(e: Event): void {
  emit('update:modelValue', { url: (e.target as HTMLInputElement).value })
}
</script>

<template>
  <div class="qn-link" :data-test="`q-${def.key}`">
    <span class="mdi mdi-layers-outline qn-link__icon" aria-hidden="true" />
    <input
      class="qn-field qn-link__input"
      type="url"
      inputmode="url"
      autocomplete="off"
      :placeholder="t('q.link.placeholder')"
      :value="url"
      :maxlength="def.max"
      :aria-labelledby="labelledby"
      :aria-invalid="invalid ? 'true' : undefined"
      :data-test="`q-${def.key}-input`"
      @input="input"
      @blur="emit('commit')"
    />
  </div>
</template>

<style scoped>
.qn-link {
  position: relative;
}
.qn-link__icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 16px;
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-link__input {
  padding-left: 36px;
}
</style>
