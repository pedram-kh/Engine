<script setup lang="ts">
/**
 * PL-6.1 — "Tell them they were not selected" for one creator (admin and manager; the caller shows the button to nobody else).
 * Says who is told and what happens (they are told, their scripts are archived, the client no longer sees them, they can be
 * invited again), takes an optional plain-text note (500 characters, a counter near the limit), and asks for one more tick when
 * the client approved the creator. A refusal is shown as its plain reason. The note is plain text, never markup.
 */
import type { WaveCreatorSlot } from '@catalyst/api-client'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { creatorLabel } from '@/core/creators/creatorLabel'
import { strategyApi, type WaveScope } from '../api/strategy.api'
import { NOTE_MAX, noteCounterVisible } from '../notSelectedLogic'
import { fieldErrorsOf, strategyErrorMessage } from '../strategyErrors'

const props = defineProps<{ modelValue: boolean; scope: WaveScope; row: WaveCreatorSlot | null }>()
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  done: [meta: { told: boolean; name: string }]
}>()

const { t } = useI18n()
const note = ref('')
const confirmed = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)
const session = ref(0)

watch(
  () => props.modelValue,
  (open) => {
    session.value++
    if (!open) return
    note.value = ''
    confirmed.value = false
    saving.value = false
    error.value = null
  },
  { immediate: true },
)

const name = computed(() =>
  props.row === null ? '' : creatorLabel(props.row.creator, t, props.row.slot_code),
)
const silent = computed(() => props.row?.not_told_yet === true)
const clientApproved = computed(() => props.row?.decision?.status === 'approved')
const length = computed(() => Array.from(note.value).length)
const tooLong = computed(() => length.value > NOTE_MAX)
const counterShown = computed(() => noteCounterVisible(length.value))
const canSubmit = computed(
  () => !saving.value && !tooLong.value && (!clientApproved.value || confirmed.value),
)

function close(): void {
  if (!saving.value) emit('update:modelValue', false)
}

async function submit(): Promise<void> {
  if (!canSubmit.value || props.row === null) return
  saving.value = true
  error.value = null
  try {
    const trimmed = note.value.trim()
    const res = await strategyApi.notSelectedOne(props.scope, props.row.id, {
      note: trimmed === '' ? null : trimmed,
      ...(clientApproved.value ? { confirm_client_approved: confirmed.value } : {}),
    })
    emit('done', { told: res.meta.told, name: name.value })
    emit('update:modelValue', false)
  } catch (err) {
    const fields = fieldErrorsOf(err)
    error.value = fields['note'] ?? strategyErrorMessage(err, t)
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
    data-test="not-selected-dialog"
    @update:model-value="
      (v: boolean) => {
        if (!v) close()
      }
    "
  >
    <v-card :key="session">
      <v-card-title class="text-h6 text-wrap text-break pt-4 px-6">
        {{ t('app.strategy.creators.notSelected.title') }}
      </v-card-title>
      <v-card-text class="px-6">
        <p class="text-body-2 mb-3 text-break" data-test="not-selected-who">
          {{
            silent
              ? t('app.strategy.creators.notSelected.whoSilent', { name })
              : t('app.strategy.creators.notSelected.who', { name })
          }}
        </p>
        <ul class="ns-list mb-4" data-test="not-selected-happens">
          <li>{{ t('app.strategy.creators.notSelected.happenScripts') }}</li>
          <li>{{ t('app.strategy.creators.notSelected.happenClient') }}</li>
          <li>{{ t('app.strategy.creators.notSelected.happenInvite') }}</li>
        </ul>
        <v-textarea
          v-model="note"
          :label="t('app.strategy.creators.notSelected.note')"
          :hint="t('app.strategy.creators.notSelected.noteHint', { max: NOTE_MAX })"
          persistent-hint
          variant="outlined"
          density="comfortable"
          rows="3"
          auto-grow
          :counter="counterShown ? NOTE_MAX : undefined"
          :error-messages="tooLong ? [t('app.strategy.validation.tooLong', { max: NOTE_MAX })] : []"
          data-test="not-selected-note"
        />
        <v-alert
          v-if="clientApproved"
          type="warning"
          variant="tonal"
          density="compact"
          class="mt-3"
          data-test="not-selected-client-warning"
        >
          {{ t('app.strategy.creators.notSelected.clientWarning') }}
          <v-checkbox
            v-model="confirmed"
            :label="t('app.strategy.creators.notSelected.clientConfirm')"
            density="compact"
            hide-details
            data-test="not-selected-client-confirm"
          />
        </v-alert>
      </v-card-text>
      <v-alert
        v-if="error"
        class="mx-6 mb-3"
        type="error"
        variant="tonal"
        density="compact"
        role="alert"
        data-test="not-selected-error"
      >
        {{ error }}
      </v-alert>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" :disabled="saving" data-test="not-selected-cancel" @click="close">
          {{ t('app.strategy.cancel') }}
        </v-btn>
        <v-btn
          color="primary"
          variant="flat"
          :loading="saving"
          :disabled="!canSubmit"
          data-test="not-selected-submit"
          @click="submit"
        >
          {{ t('app.strategy.creators.notSelected.submit') }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<style scoped>
.ns-list {
  padding-left: 20px;
  font-size: 14px;
  line-height: 22px;
}
</style>
