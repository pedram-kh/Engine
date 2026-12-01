<script setup lang="ts">
/**
 * PL-3.3 — record the client's decision on the newest sent version of a script (admin and manager only; the pattern of the
 * creator decision dialog). Approved: the client's name (required) and an optional note. Changes requested: the name and a comment
 * (both required by the server). The client is a third party: what is typed is stored as written, never put in an audit row and
 * drawn as plain text. A decision is never undone; a later one replaces it as the current one and the earlier ones stay listed.
 */
import type { ScriptDecisionStatus } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { fieldErrorsOf, strategyErrorMessage } from '../strategyErrors'

const LIMITS = { name: 80, note: 500, comment: 1000 } as const

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  scriptId: string
  /** The newest sent version: the decision is recorded on it. */
  version: number
  label: string
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()
const session = ref(0)
const status = ref<ScriptDecisionStatus>('approved')
const clientName = ref('')
/** PL-5.1 ruling 8: why an agency user records this for the client; required. */
const reason = ref('')
const note = ref('')
const comment = ref('')
const submitted = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})

watch(
  () => props.modelValue,
  (open) => {
    session.value++
    if (!open) return
    status.value = 'approved'
    clientName.value = ''
    reason.value = ''
    note.value = ''
    comment.value = ''
    submitted.value = false
    saving.value = false
    error.value = null
    fieldErrors.value = {}
  },
  { immediate: true },
)

const CHOICES = [
  { value: 'approved', color: 'success', test: 'script-decision-approved' },
  { value: 'changes_requested', color: 'warning', test: 'script-decision-changes' },
] as const

const len = (v: string): number => Array.from(v.trim()).length
const nameError = computed(() => {
  if (fieldErrors.value['client_name']) return [fieldErrors.value['client_name']]
  if (len(clientName.value) > LIMITS.name)
    return [t('app.strategy.validation.tooLong', { max: LIMITS.name })]
  return []
})
const reasonError = computed(() => {
  if (fieldErrors.value['reason']) return [fieldErrors.value['reason']]
  if (submitted.value && reason.value.trim() === '') return [t('app.strategy.validation.required')]
  if (len(reason.value) > 500) return [t('app.strategy.validation.tooLong', { max: 500 })]
  return []
})
const commentError = computed(() => {
  if (fieldErrors.value['comment']) return [fieldErrors.value['comment']]
  if (submitted.value && comment.value.trim() === '') return [t('app.strategy.validation.required')]
  if (len(comment.value) > LIMITS.comment)
    return [t('app.strategy.validation.tooLong', { max: LIMITS.comment })]
  return []
})
const noteError = computed(() =>
  fieldErrors.value['note']
    ? [fieldErrors.value['note']]
    : len(note.value) > LIMITS.note
      ? [t('app.strategy.validation.tooLong', { max: LIMITS.note })]
      : [],
)
const invalid = computed(
  () =>
    reason.value.trim() === '' ||
    len(reason.value) > 500 ||
    len(clientName.value) > LIMITS.name ||
    (status.value === 'approved'
      ? len(note.value) > LIMITS.note
      : comment.value.trim() === '' || len(comment.value) > LIMITS.comment),
)

function close(): void {
  if (!saving.value) emit('update:modelValue', false)
}

async function submit(): Promise<void> {
  submitted.value = true
  error.value = null
  fieldErrors.value = {}
  if (invalid.value || saving.value) return
  saving.value = true
  try {
    await strategyApi.decideScript(props.scope, props.scriptId, props.version, {
      status: status.value,
      ...(clientName.value.trim() === '' ? {} : { client_name: clientName.value.trim() }),
      reason: reason.value.trim(),
      expected_latest_number: props.version,
      ...(status.value === 'approved'
        ? { note: note.value.trim() === '' ? null : note.value.trim() }
        : { comment: comment.value.trim() }),
    })
    emit('saved')
    emit('update:modelValue', false)
  } catch (err) {
    fieldErrors.value = fieldErrorsOf(err)
    error.value =
      Object.keys(fieldErrors.value).length > 0
        ? t('app.strategy.concepts.dialog.fixFields')
        : strategyErrorMessage(err, t)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <v-dialog
    :model-value="modelValue"
    max-width="520"
    persistent
    scrollable
    data-test="script-decision-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card :key="session">
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6">{{
        t('app.strategy.scripts.review.decide.title', { v: version })
      }}</v-card-title>
      <v-card-text class="px-6">
        <p class="text-body-2 mb-3 text-break" data-test="script-decision-subject">{{ label }}</p>
        <div
          class="mb-4 d-flex ga-2 flex-wrap"
          role="radiogroup"
          :aria-label="t('app.strategy.creators.decision.choice')"
          data-test="script-decision-status"
        >
          <v-btn
            v-for="c in CHOICES"
            :key="c.value"
            role="radio"
            :aria-checked="status === c.value"
            :color="c.color"
            :variant="status === c.value ? 'flat' : 'outlined'"
            :prepend-icon="status === c.value ? 'mdi-check-circle' : 'mdi-circle-outline'"
            :data-test="c.test"
            :data-selected="status === c.value ? 'true' : 'false'"
            @click="status = c.value"
          >
            {{ t(`app.strategy.scripts.review.status.${c.value}`) }}
          </v-btn>
        </div>
        <v-textarea
          v-model="reason"
          :label="t('app.strategy.behalf.reason')"
          :hint="t('app.strategy.behalf.reasonHint')"
          persistent-hint
          variant="outlined"
          density="comfortable"
          rows="2"
          auto-grow
          counter="500"
          :error-messages="reasonError"
          class="mb-3"
          data-test="script-decision-reason"
        />
        <v-text-field
          v-model="clientName"
          :label="t('app.strategy.behalf.name')"
          variant="outlined"
          density="comfortable"
          :counter="LIMITS.name"
          :error-messages="nameError"
          hide-details="auto"
          data-test="script-decision-name"
        />
        <v-textarea
          v-if="status === 'approved'"
          v-model="note"
          :label="t('app.strategy.creators.decision.note')"
          variant="outlined"
          density="comfortable"
          rows="2"
          auto-grow
          :counter="LIMITS.note"
          :error-messages="noteError"
          class="mt-3"
          hide-details="auto"
          data-test="script-decision-note"
        />
        <v-textarea
          v-else
          v-model="comment"
          :label="t('app.strategy.creators.decision.comment')"
          variant="outlined"
          density="comfortable"
          rows="3"
          auto-grow
          :counter="LIMITS.comment"
          :error-messages="commentError"
          class="mt-3"
          hide-details="auto"
          data-test="script-decision-comment"
        />
        <p class="text-caption text-medium-emphasis mt-3 mb-0">
          {{ t('app.strategy.scripts.review.decide.replaces') }}
        </p>
      </v-card-text>
      <v-alert
        v-if="error"
        class="mx-6 mb-3"
        type="error"
        variant="tonal"
        density="compact"
        data-test="script-decision-error"
      >
        {{ error }}
      </v-alert>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn
          variant="text"
          :disabled="saving"
          data-test="script-decision-cancel"
          @click="close"
          >{{ t('app.strategy.cancel') }}</v-btn
        >
        <v-btn
          color="primary"
          variant="flat"
          :loading="saving"
          data-test="script-decision-save"
          @click="submit"
          >{{ t('app.strategy.save') }}</v-btn
        >
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
