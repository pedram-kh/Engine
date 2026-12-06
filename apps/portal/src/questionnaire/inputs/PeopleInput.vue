<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { QDef } from '@/questionnaire/definition'

/**
 * People rows (name, role, e-mail). `prefill` is shown in an empty first row (the signed-in person's own details); it is saved only when the
 * person edits the row or leaves one of its fields, so it never counts as an answer the person did not give.
 */
interface Row {
  name: string
  role: string
  email: string
}
const props = defineProps<{
  def: QDef
  modelValue: unknown
  invalid?: boolean
  labelledby: string
  prefill?: Partial<Row>
}>()
const emit = defineEmits<{ 'update:modelValue': [value: unknown]; commit: [] }>()
const { t } = useI18n()

const stored = computed<Row[]>(() =>
  Array.isArray(props.modelValue)
    ? (props.modelValue as Partial<Row>[]).map((r) => ({
        name: r.name ?? '',
        role: r.role ?? '',
        email: r.email ?? '',
      }))
    : [],
)
const added = ref(0)
const rows = computed<Row[]>(() => {
  const base = stored.value.length > 0 ? [...stored.value] : []
  if (base.length === 0)
    base.push({
      name: props.prefill?.name ?? '',
      role: props.prefill?.role ?? '',
      email: props.prefill?.email ?? '',
    })
  while (base.length < Math.min(props.def.max, stored.value.length + added.value || 1))
    base.push({ name: '', role: '', email: '' })
  return base
})
const canAdd = computed(() => props.def.max > 1 && rows.value.length < props.def.max)
const FIELDS = ['name', 'role', 'email'] as const

function edit(i: number, field: keyof Row, value: string): void {
  const next = rows.value.map((r) => ({ ...r }))
  const row = next[i]
  if (row !== undefined) row[field] = value
  emit('update:modelValue', next)
}
function blur(): void {
  // A prefilled first row becomes the answer once the person touches it.
  if (stored.value.length === 0 && (rows.value[0]?.name ?? '') !== '')
    emit('update:modelValue', rows.value)
  emit('commit')
}
function remove(i: number): void {
  const next = rows.value.filter((_, k) => k !== i)
  added.value = Math.max(0, added.value - 1)
  emit('update:modelValue', next)
  emit('commit')
}
function add(): void {
  added.value = rows.value.length - stored.value.length + 1
}
</script>

<template>
  <div class="qn-people" :data-test="`q-${def.key}`">
    <div
      v-for="(r, i) in rows"
      :key="i"
      class="qn-people__row"
      :data-test="`q-${def.key}-row-${i}`"
    >
      <input
        v-for="f in FIELDS"
        :key="f"
        class="qn-field"
        :type="f === 'email' ? 'email' : 'text'"
        :value="r[f]"
        :maxlength="f === 'email' ? 320 : f === 'role' ? 120 : 160"
        :placeholder="t(`q.people.${f}`)"
        :aria-label="t(`q.people.${f}`)"
        :aria-invalid="invalid ? 'true' : undefined"
        :data-test="`q-${def.key}-${i}-${f}`"
        @input="edit(i, f, ($event.target as HTMLInputElement).value)"
        @blur="blur"
      />
      <button
        v-if="i > 0"
        type="button"
        class="qn-people__remove"
        :aria-label="t('q.people.remove')"
        :data-test="`q-${def.key}-${i}-remove`"
        @click="remove(i)"
      >
        <span class="mdi mdi-close" aria-hidden="true" />
      </button>
    </div>
    <button
      v-if="canAdd"
      type="button"
      class="qn-link-button"
      :data-test="`q-${def.key}-add`"
      @click="add"
    >
      + {{ t('q.people.add') }}
    </button>
  </div>
</template>

<style scoped>
.qn-people {
  display: grid;
  gap: 8px;
}
.qn-people__row {
  position: relative;
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}
.qn-people__remove {
  position: absolute;
  right: -28px;
  top: 8px;
  border: 0;
  background: none;
  color: rgb(var(--v-theme-text-tertiary));
  cursor: pointer;
}
@media (max-width: 760px) {
  .qn-people__row {
    grid-template-columns: 1fr;
    padding-bottom: 8px;
  }
  .qn-people__remove {
    right: 4px;
    top: -2px;
  }
}
</style>
