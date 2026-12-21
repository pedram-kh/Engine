<script setup lang="ts">
/**
 * PL-7.1 (Q5) — the wave's editing settings: the fixed fields of "What to deliver" (formats, length, subtitles, placement, end card)
 * and when edits are due (days before the wave goes live). Admin and manager save them, with the revision they read (a stale save is
 * refused in plain words); staff read them.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  EDITING_ASPECT_RATIOS,
  type EditingAspectRatio,
  type EditingSpec,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'

const props = defineProps<{ agencyId: string; waveId: string; canManage: boolean }>()
/** The settings as the server has them, on load and after a save: the page warns before a release while they are empty. */
const emit = defineEmits<{ loaded: [spec: EditingSpec] }>()

const { t } = useI18n()

const spec = ref<EditingSpec | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const saving = ref(false)
const saved = ref(false)
const error = ref<string | null>(null)

const form = ref({
  aspect_ratios: [] as EditingAspectRatio[],
  min_seconds: '' as string,
  max_seconds: '' as string,
  subtitles: '',
  placement: '',
  end_card: '',
  edits_due_days_before_go_live: '10',
})

/** The stored limit of subtitles, placement and end card (`wave_editing_settings`, varchar 300; the API's `max:300`). */
const TEXT_MAX = 300
const TEXT_FIELDS = [
  { key: 'subtitles', label: 'app.editing.spec.subtitles', test: 'wave-editing-subtitles' },
  { key: 'placement', label: 'app.editing.spec.placement', test: 'wave-editing-placement' },
  { key: 'end_card', label: 'app.editing.spec.endCard', test: 'wave-editing-end-card' },
] as const

const ratios = computed(() => spec.value?.choices?.aspect_ratios ?? EDITING_ASPECT_RATIOS)

function fill(s: EditingSpec): void {
  spec.value = s
  emit('loaded', s)
  form.value = {
    aspect_ratios: [...s.aspect_ratios],
    min_seconds: s.min_seconds === null ? '' : String(s.min_seconds),
    max_seconds: s.max_seconds === null ? '' : String(s.max_seconds),
    subtitles: s.subtitles ?? '',
    placement: s.placement ?? '',
    end_card: s.end_card ?? '',
    edits_due_days_before_go_live: String(s.edits_due_days_before_go_live),
  }
}

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    fill(await editingApi.spec(props.agencyId, props.waveId))
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

const num = (v: string): number | null => (v.trim() === '' ? null : Number(v))
const text = (v: string): string | null => (v.trim() === '' ? null : v.trim())

async function save(): Promise<void> {
  if (spec.value === null || saving.value) return
  saving.value = true
  saved.value = false
  error.value = null
  try {
    fill(
      await editingApi.saveSpec(props.agencyId, props.waveId, {
        aspect_ratios: form.value.aspect_ratios,
        min_seconds: num(form.value.min_seconds),
        max_seconds: num(form.value.max_seconds),
        subtitles: text(form.value.subtitles),
        placement: text(form.value.placement),
        end_card: text(form.value.end_card),
        edits_due_days_before_go_live: Number(form.value.edits_due_days_before_go_live || 0),
        revision: spec.value.revision,
      }),
    )
    saved.value = true
  } catch (e) {
    error.value = t(editingErrorKey(e))
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <section class="agency-card" data-test="wave-editing-spec">
    <div class="agency-panel__head">
      <div>
        <h2 class="agency-card__title">{{ t('app.editing.agency.spec.title') }}</h2>
        <p class="agency-panel__subtitle">{{ t('app.editing.agency.spec.subtitle') }}</p>
      </div>
    </div>
    <v-skeleton-loader v-if="state === 'loading'" type="list-item@3" />
    <div v-else-if="state === 'error'" class="text-body-2" role="alert">
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">
        {{ t('app.editing.tryAgain') }}
      </v-btn>
    </div>
    <form v-else class="spec" novalidate @submit.prevent="save">
      <fieldset class="spec__ratios" :disabled="!canManage">
        <legend class="text-body-2 font-weight-medium mb-1">
          {{ t('app.editing.spec.format') }}
        </legend>
        <v-checkbox
          v-for="r in ratios"
          :key="r"
          v-model="form.aspect_ratios"
          :value="r"
          :label="r"
          density="compact"
          hide-details
          :readonly="!canManage"
          :data-test="`wave-editing-ratio-${r}`"
        />
      </fieldset>
      <!-- Walk fix A6: the form reads in rows. The numbers stay compact, side by side; each text is a full-width multi-line field
           with a counter at the stored limit. -->
      <div class="spec__numbers" data-test="wave-editing-numbers">
        <v-text-field
          v-model="form.min_seconds"
          type="number"
          min="1"
          max="600"
          :label="t('app.editing.agency.spec.minSeconds')"
          :readonly="!canManage"
          density="compact"
          variant="outlined"
          hide-details
          data-test="wave-editing-min"
        />
        <v-text-field
          v-model="form.max_seconds"
          type="number"
          min="1"
          max="600"
          :label="t('app.editing.agency.spec.maxSeconds')"
          :readonly="!canManage"
          density="compact"
          variant="outlined"
          hide-details
          data-test="wave-editing-max"
        />
        <!-- Its label is a sentence and was cut off inside the field (staging walk): it stands above and may take two lines. -->
        <div class="spec__due">
          <label class="spec__duelabel" for="wave-editing-due-days">{{
            t('app.editing.agency.spec.dueDays')
          }}</label>
          <v-text-field
            id="wave-editing-due-days"
            v-model="form.edits_due_days_before_go_live"
            type="number"
            min="0"
            max="365"
            :readonly="!canManage"
            density="compact"
            variant="outlined"
            hide-details
            data-test="wave-editing-due-days"
          />
        </div>
      </div>
      <div class="spec__texts">
        <v-textarea
          v-for="f in TEXT_FIELDS"
          :key="f.key"
          v-model="form[f.key]"
          :label="t(f.label)"
          :readonly="!canManage"
          :maxlength="TEXT_MAX"
          :counter="TEXT_MAX"
          persistent-counter
          rows="2"
          auto-grow
          density="compact"
          variant="outlined"
          :data-test="f.test"
        />
      </div>
      <p
        v-if="error"
        class="text-body-2 text-error mt-2 mb-0"
        role="alert"
        data-test="wave-editing-spec-error"
      >
        {{ error }}
      </p>
      <p
        v-if="saved"
        class="text-body-2 text-success mt-2 mb-0"
        data-test="wave-editing-spec-saved"
      >
        {{ t('app.editing.agency.saved') }}
      </p>
      <v-btn
        v-if="canManage"
        type="submit"
        color="primary"
        class="mt-3 text-none"
        :loading="saving"
        :disabled="form.aspect_ratios.length === 0"
        data-test="wave-editing-spec-save"
      >
        {{ t('app.editing.agency.save') }}
      </v-btn>
    </form>
  </section>
</template>

<style scoped>
.spec__ratios {
  border: 0;
  padding: 0;
  margin: 0 0 12px;
  display: flex;
  flex-wrap: wrap;
  gap: 0 16px;
  align-items: center;
}
.spec__ratios legend {
  width: 100%;
}
.spec__numbers {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 180px));
  gap: 12px;
  margin-bottom: 16px;
}
.spec__numbers {
  align-items: end;
}
.spec__duelabel {
  display: block;
  margin-bottom: 4px;
  font-size: 12px;
  line-height: 16px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.spec__texts {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
@media (max-width: 599px) {
  .spec__numbers {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
