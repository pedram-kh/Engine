<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { QDef } from '@/questionnaire/definition'

/**
 * Rows of text fields: products (a name and a link), USPs (one line each) and objections (three numbered lines). The stored value is the list
 * of rows; empty rows are dropped by the server. Nothing here puts a row's text in a label or an id.
 */
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()
const { t } = useI18n()

type Row = Record<string, string>
const fields = computed(() => Object.keys(props.def.fields ?? {}))
const numbered = computed(() => props.def.key === 'usps' || props.def.key === 'objections')
// USPs and objections ask one line each; a USP's longer explanation is not asked here.
const shownFields = computed(() => (props.def.key === 'usps' ? ['title'] : fields.value))
const minRows = computed(() =>
  props.def.key === 'objections' ? props.def.max : props.def.key === 'usps' ? 3 : 2,
)
const stored = computed<Row[]>(() =>
  Array.isArray(props.modelValue) ? (props.modelValue as Row[]) : [],
)
const extra = ref(0)
const count = computed(() =>
  Math.min(props.def.max, Math.max(minRows.value, stored.value.length, extra.value)),
)
const rows = computed<Row[]>(() =>
  Array.from({ length: count.value }, (_, i) => stored.value[i] ?? {}),
)
const canAdd = computed(() => props.def.key !== 'objections' && count.value < props.def.max)
const addWord = computed(() => t(`q.rows.add.${props.def.key}`))

function edit(i: number, field: string, value: string): void {
  const next = rows.value.map((r) => ({ ...r }))
  const row = next[i]
  if (row !== undefined) row[field] = value
  emit('update:modelValue', next)
}
function placeholder(f: string, i: number): string {
  if (props.def.key === 'objections') return t('q.rows.objection', { n: i + 1 })
  return t(`q.rows.field.${props.def.key}.${f}`)
}
</script>

<template>
  <div class="qn-rows" :data-test="`q-${def.key}`">
    <div
      v-for="(r, i) in rows"
      :key="i"
      class="qn-rows__row"
      :class="{ 'qn-rows__row--two': shownFields.length === 2 }"
    >
      <span v-if="numbered" class="qn-rows__n" aria-hidden="true">{{ i + 1 }}</span>
      <input
        v-for="f in shownFields"
        :key="f"
        class="qn-field"
        :type="f.startsWith('url_') ? 'url' : 'text'"
        :value="r[f] ?? ''"
        :maxlength="def.fields?.[f]"
        :placeholder="placeholder(f, i)"
        :aria-label="placeholder(f, i)"
        :aria-invalid="invalid ? 'true' : undefined"
        :data-test="`q-${def.key}-${i}-${f}`"
        @input="edit(i, f, ($event.target as HTMLInputElement).value)"
        @blur="emit('commit')"
      />
    </div>
    <button
      v-if="canAdd"
      type="button"
      class="qn-link-button"
      :data-test="`q-${def.key}-add`"
      @click="extra = count + 1"
    >
      + {{ addWord }}
    </button>
  </div>
</template>

<style scoped>
.qn-rows {
  display: grid;
  gap: 8px;
}
.qn-rows__row {
  display: grid;
  grid-template-columns: 1fr;
  align-items: center;
  gap: 8px;
}
.qn-rows__row--two {
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  max-width: 66%;
}
.qn-rows__n {
  display: none;
}
.qn-rows__row:has(.qn-rows__n) {
  grid-template-columns: 24px minmax(0, 1fr);
}
.qn-rows__n {
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: rgb(var(--v-theme-surface-bright));
  font-size: 11px;
  color: rgb(var(--v-theme-text-tertiary));
}
@media (max-width: 760px) {
  .qn-rows__row--two {
    grid-template-columns: 1fr;
    max-width: none;
  }
}
</style>
