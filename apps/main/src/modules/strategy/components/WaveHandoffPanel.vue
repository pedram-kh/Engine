<script setup lang="ts">
/**
 * PL-6.2 — "Dates for creators" and "Notes for creators" on the wave, above the creator cards (no frame: built from the design
 * system). The three dates start from the agency's rule (Settings) and are what a brief is sent with unless the person changes them
 * in the Send dialog; the notes go into every brief sent after they are written (a brief already sent keeps what it was sent with).
 * A usual date that is already past is never filled in: the field is empty and one line says why (staging walk B3); any date shown that is
 * past is marked at once. Admin and manager edit; staff read. Drawn only with the hand-off on: the caller puts it in a zero-or-one list.
 *
 * The notes are plain text for creators (4000 characters); they are written to creators and are never put in an audit row, a message
 * or a notification.
 */
import type { HandoffSettings, HandoffSettingsPayload } from '@catalyst/api-client'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { localToday } from '../handoffLogic'
import { fieldErrorsOf, strategyErrorMessage } from '../strategyErrors'

const NOTES_MAX = 4000

const props = defineProps<{ scope: WaveScope; canEdit: boolean }>()

const { t } = useI18n()
const loaded = ref(false)
const failed = ref(false)
const saved = ref<HandoffSettings | null>(null)
const ack = ref('')
const film = ref('')
const upload = ref('')
const notes = ref('')
const saving = ref(false)
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const done = ref(false)
const today = localToday()

function fill(s: HandoffSettings): void {
  saved.value = s
  ack.value = s.ack_by_on ?? ''
  film.value = s.film_by_on ?? ''
  upload.value = s.upload_by_on ?? ''
  notes.value = s.creator_notes ?? ''
}

onMounted(async () => {
  try {
    fill((await strategyApi.handoffSettings(props.scope)).data)
  } catch {
    failed.value = true
  } finally {
    loaded.value = true
  }
})

const length = computed(() => Array.from(notes.value).length)
const ackChanged = computed(() => ack.value !== (saved.value?.ack_by_on ?? ''))
const filmChanged = computed(() => film.value !== (saved.value?.film_by_on ?? ''))
const uploadChanged = computed(() => upload.value !== (saved.value?.upload_by_on ?? ''))
const datesDirty = computed(() => ackChanged.value || filmChanged.value || uploadChanged.value)
const dirty = computed(
  () =>
    saved.value !== null && (datesDirty.value || notes.value !== (saved.value.creator_notes ?? '')),
)
const isPast = (day: string): boolean => day !== '' && day < today
/** Marked as soon as it is shown, whether it was stored earlier or has just been picked. */
const pastErrors = (day: string): string[] =>
  isPast(day) ? [t('app.strategy.handoff.dates.past')] : []
/** Only a date the person changed is held against them: a stored one that has passed must not stop a save of the notes. */
const pastChosen = computed(
  () =>
    (ackChanged.value && isPast(ack.value)) ||
    (filmChanged.value && isPast(film.value)) ||
    (uploadChanged.value && isPast(upload.value)),
)
const usualPassed = computed(
  () => saved.value?.usual_dates_passed === true && (film.value === '' || upload.value === ''),
)
const orderError = computed(() => {
  if (!datesDirty.value) return null
  if (film.value === '' || upload.value === '') return t('app.strategy.handoff.dates.required')
  if (ack.value !== '' && ack.value > film.value) return t('app.strategy.handoff.dates.order')
  if (film.value > upload.value) return t('app.strategy.handoff.dates.order')
  return null
})
const notesError = computed(() =>
  fieldErrors.value['creator_notes']
    ? [fieldErrors.value['creator_notes']]
    : length.value > NOTES_MAX
      ? [t('app.strategy.validation.tooLong', { max: NOTES_MAX })]
      : [],
)
const canSave = computed(
  () =>
    props.canEdit &&
    dirty.value &&
    !saving.value &&
    orderError.value === null &&
    !pastChosen.value &&
    notesError.value.length === 0,
)

async function save(): Promise<void> {
  if (!canSave.value) return
  saving.value = true
  error.value = null
  fieldErrors.value = {}
  done.value = false
  try {
    const was = saved.value
    // Only what the person changed: dates they did not touch keep following the agency's rule.
    const payload: HandoffSettingsPayload = {}
    if (ackChanged.value) payload.ack_by_on = ack.value === '' ? null : ack.value
    if (filmChanged.value) payload.film_by_on = film.value
    if (uploadChanged.value) payload.upload_by_on = upload.value
    if (notes.value !== (was?.creator_notes ?? '')) {
      const trimmed = notes.value.trim()
      payload.creator_notes = trimmed === '' ? null : trimmed
    }
    const res = await strategyApi.updateHandoffSettings(props.scope, payload)
    fill(res.data)
    done.value = true
  } catch (err) {
    fieldErrors.value = fieldErrorsOf(err)
    error.value = Object.keys(fieldErrors.value).length > 0 ? null : strategyErrorMessage(err, t)
  } finally {
    saving.value = false
  }
}
import HandoffDateField from './HandoffDateField.vue'
</script>

<template>
  <section class="whp agency-card" data-test="handoff-panel">
    <header class="whp__head">
      <h3 class="whp__title">{{ t('app.strategy.handoff.panel.title') }}</h3>
      <p class="whp__sub">{{ t('app.strategy.handoff.panel.subtitle') }}</p>
    </header>
    <v-skeleton-loader v-if="!loaded" type="paragraph" data-test="handoff-panel-loading" />
    <v-alert
      v-else-if="failed"
      type="error"
      variant="tonal"
      density="compact"
      data-test="handoff-panel-error"
    >
      {{ t('app.strategy.errors.loadFailed') }}
    </v-alert>
    <template v-else>
      <p v-if="usualPassed" class="whp__passed" role="status" data-test="handoff-panel-passed">
        <v-icon icon="mdi-calendar-alert" size="16" aria-hidden="true" />
        {{ t('app.strategy.handoff.dates.usualPassed') }}
      </p>
      <div class="whp__dates">
        <HandoffDateField
          v-model="ack"
          :min="today"
          :label="t('app.strategy.handoff.dates.ack')"
          :hint="t('app.strategy.handoff.panel.ackHint')"
          persistent-hint
          :errors="pastErrors(ack)"
          :disabled="!canEdit || saving"
          data-test="handoff-panel-ack"
        />
        <HandoffDateField
          v-model="film"
          :min="today"
          :label="t('app.strategy.handoff.dates.film')"
          hide-details="auto"
          :errors="pastErrors(film)"
          :disabled="!canEdit || saving"
          data-test="handoff-panel-film"
        />
        <HandoffDateField
          v-model="upload"
          :min="today"
          :label="t('app.strategy.handoff.dates.upload')"
          hide-details="auto"
          :errors="pastErrors(upload)"
          :disabled="!canEdit || saving"
          data-test="handoff-panel-upload"
        />
      </div>
      <p
        v-if="orderError && dirty"
        class="whp__problem"
        role="alert"
        data-test="handoff-panel-order"
      >
        {{ orderError }}
      </p>
      <v-textarea
        v-model="notes"
        :label="t('app.strategy.handoff.panel.notes')"
        :hint="t('app.strategy.handoff.panel.notesHint')"
        persistent-hint
        variant="outlined"
        density="comfortable"
        rows="3"
        auto-grow
        :counter="length > NOTES_MAX * 0.8 ? NOTES_MAX : undefined"
        :error-messages="notesError"
        :disabled="!canEdit || saving"
        data-test="handoff-panel-notes"
      />
      <v-alert
        v-if="error"
        type="error"
        variant="tonal"
        density="compact"
        role="alert"
        data-test="handoff-panel-save-error"
      >
        {{ error }}
      </v-alert>
      <div v-if="canEdit" class="whp__actions">
        <span
          v-if="done && !dirty"
          class="whp__saved"
          role="status"
          data-test="handoff-panel-saved"
          >{{ t('app.strategy.handoff.panel.saved') }}</span
        >
        <v-btn
          color="primary"
          variant="flat"
          size="small"
          :loading="saving"
          :disabled="!canSave"
          data-test="handoff-panel-save"
          @click="save"
        >
          {{ t('app.strategy.handoff.panel.save') }}
        </v-btn>
      </div>
    </template>
  </section>
</template>

<style scoped>
.whp {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px;
}
.whp__title {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
}
.whp__sub {
  margin: 2px 0 0;
  font-size: 12px;
  line-height: 1.4;
  color: rgb(var(--v-theme-on-surface-variant));
}
.whp__dates {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 12px;
  /* A hint or a message under one field must not stretch the others. */
  align-items: start;
}
.whp__problem {
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-error));
}
.whp__passed {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-warning));
}
.whp__actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
}
.whp__saved {
  font-size: 12px;
  color: rgb(var(--v-theme-success));
}
</style>
