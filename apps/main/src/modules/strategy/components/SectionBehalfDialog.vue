<script setup lang="ts">
/**
 * PL-5.1 2.2 — record a strategy section's answer on the client's behalf (admin and manager): approve or request changes. A reason is
 * required (why the agency records it), who at the client said it is optional, and a request for changes needs the client's comment.
 * Shown only: it never marks a step done. Everything typed is plain text.
 */
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { fieldErrorsOf, strategyErrorMessage } from '../strategyErrors'

const props = defineProps<{
  modelValue: boolean
  scope: WaveScope
  section: 'usps' | 'personas' | 'matrix'
  market: string | null
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()
const status = ref<'approved' | 'changes_requested'>('approved')
const reason = ref('')
const name = ref('')
const comment = ref('')
const submitted = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    status.value = 'approved'
    reason.value = ''
    name.value = ''
    comment.value = ''
    submitted.value = false
    saving.value = false
    error.value = null
    fieldErrors.value = {}
  },
  { immediate: true },
)

const need = (v: string): string[] =>
  submitted.value && v.trim() === '' ? [t('app.strategy.validation.required')] : []
const reasonErrors = (): string[] =>
  fieldErrors.value['reason'] ? [fieldErrors.value['reason']] : need(reason.value)
const commentErrors = (): string[] =>
  fieldErrors.value['comment']
    ? [fieldErrors.value['comment']]
    : status.value === 'changes_requested'
      ? need(comment.value)
      : []

async function submit(): Promise<void> {
  submitted.value = true
  error.value = null
  fieldErrors.value = {}
  if (
    saving.value ||
    reason.value.trim() === '' ||
    (status.value === 'changes_requested' && comment.value.trim() === '')
  )
    return
  saving.value = true
  try {
    await strategyApi.recordSectionAnswer(props.scope, props.section, {
      status: status.value,
      ...(props.market === null ? {} : { market: props.market }),
      reason: reason.value.trim(),
      ...(name.value.trim() === '' ? {} : { client_name: name.value.trim() }),
      ...(status.value === 'changes_requested' ? { comment: comment.value.trim() } : {}),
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
    data-test="section-behalf-dialog"
    @update:model-value="(v: boolean) => !v && !saving && emit('update:modelValue', false)"
  >
    <v-card>
      <v-card-title class="text-h6 text-wrap pt-4 px-6">
        {{ t('app.strategy.behalf.title') }}
      </v-card-title>
      <v-card-text class="px-6">
        <div class="d-flex ga-2 mb-4" role="radiogroup" data-test="section-behalf-status">
          <v-btn
            v-for="s in ['approved', 'changes_requested'] as const"
            :key="s"
            role="radio"
            :aria-checked="status === s"
            :color="s === 'approved' ? 'success' : 'warning'"
            :variant="status === s ? 'flat' : 'outlined'"
            :data-test="`section-behalf-${s}`"
            @click="status = s"
          >
            {{ t(`app.strategy.standing.status.${s}`) }}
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
          :error-messages="reasonErrors()"
          class="mb-3"
          data-test="section-behalf-reason"
        />
        <v-text-field
          v-model="name"
          :label="t('app.strategy.behalf.name')"
          variant="outlined"
          density="comfortable"
          hide-details="auto"
          data-test="section-behalf-name"
        />
        <v-textarea
          v-if="status === 'changes_requested'"
          v-model="comment"
          :label="t('app.strategy.behalf.comment')"
          variant="outlined"
          density="comfortable"
          rows="3"
          auto-grow
          counter="4000"
          :error-messages="commentErrors()"
          class="mt-3"
          data-test="section-behalf-comment"
        />
        <p class="text-caption text-medium-emphasis mt-3 mb-0">
          {{ t('app.strategy.behalf.shownOnly') }}
        </p>
      </v-card-text>
      <v-alert v-if="error" class="mx-6 mb-3" type="error" variant="tonal" density="compact">{{
        error
      }}</v-alert>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn
          variant="text"
          :disabled="saving"
          data-test="section-behalf-cancel"
          @click="emit('update:modelValue', false)"
        >
          {{ t('app.strategy.cancel') }}
        </v-btn>
        <v-btn
          color="primary"
          variant="flat"
          :loading="saving"
          data-test="section-behalf-save"
          @click="submit"
        >
          {{ t('app.strategy.save') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>
