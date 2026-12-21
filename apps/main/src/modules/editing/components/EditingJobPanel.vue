<script setup lang="ts">
/**
 * PL-7.1 (R4) — one job, opened from the wave's Editing tab: who edits it (Assign / Reassign, admin and manager), its due day, the
 * strategist's notes for the editor, and the questions thread. What the viewer may do comes from the job's own `can` (the server's
 * answer), never from the role here: staff write notes and answer questions, but do not assign or set the due day (ruling of
 * 2026-12-08). Each save sends the revision it read; a stale one is refused in
 * plain words and the job is read again.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingJob, EditingJobRow } from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorCode, editingErrorKey } from '@/modules/editing/editingErrors'
import { formatDay, jobStateKey } from '@/modules/editing/jobView'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import EditingQuestions from '@/modules/editing/components/EditingQuestions.vue'

const props = defineProps<{
  agencyId: string
  jobId: string
  editors: Array<{ id: string; name: string }>
}>()
const emit = defineEmits<{ changed: [job: EditingJobRow]; close: [] }>()

const { t, locale } = useI18n()

const job = ref<EditingJob | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const editorChoice = ref<string | null>(null)
const due = ref('')
const notes = ref('')
const busy = ref<'assign' | 'due' | 'notes' | null>(null)
const error = ref<string | null>(null)
const done = ref<string | null>(null)

function fill(j: EditingJob): void {
  job.value = j
  editorChoice.value = j.editor?.id ?? null
  due.value = j.due_on ?? ''
  notes.value = j.notes ?? ''
}

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    fill(await editingApi.job(props.agencyId, props.jobId))
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

const title = computed(() =>
  job.value === null
    ? ''
    : t('app.editing.jobs.jobName', {
        creator: job.value.creator?.name ?? t('app.editing.creatorGone'),
        number: job.value.script_number,
      }),
)

async function act(
  kind: 'assign' | 'due' | 'notes',
  call: (j: EditingJob) => Promise<EditingJob>,
): Promise<void> {
  const j = job.value
  if (j === null || busy.value !== null) return
  busy.value = kind
  error.value = null
  done.value = null
  try {
    const next = await call(j)
    fill(next)
    emit('changed', next)
    done.value = t('app.editing.agency.saved')
  } catch (e) {
    error.value = t(editingErrorKey(e))
    if (editingErrorCode(e) === 'editing.stale') await load()
  } finally {
    busy.value = null
  }
}

const assign = (): Promise<void> =>
  act('assign', (j) =>
    editingApi.assign(props.agencyId, j.id, editorChoice.value ?? '', j.revision),
  )
const saveDue = (): Promise<void> =>
  act('due', (j) =>
    editingApi.saveDue(props.agencyId, j.id, due.value === '' ? null : due.value, j.revision),
  )
const saveNotes = (): Promise<void> =>
  act('notes', (j) =>
    editingApi.saveNotes(
      props.agencyId,
      j.id,
      notes.value.trim() === '' ? null : notes.value,
      j.revision,
    ),
  )

onMounted(load)
</script>

<template>
  <v-card data-test="editing-job-panel">
    <v-card-title class="d-flex align-center ga-2 pa-4 text-wrap panel__head">
      <span class="text-h6 panel__title" data-test="editing-job-panel-title">{{ title }}</span>
      <EditingJobPill v-if="job" :job="job" />
      <v-spacer />
      <v-btn
        icon="mdi-close"
        variant="text"
        size="small"
        :aria-label="t('app.editing.agency.close')"
        data-test="editing-job-panel-close"
        @click="emit('close')"
      />
    </v-card-title>
    <v-card-text>
      <v-skeleton-loader v-if="state === 'loading'" type="list-item@4" />
      <div v-else-if="state === 'error'" class="text-body-2" role="alert">
        {{ t('app.editing.errors.load') }}
        <v-btn variant="text" size="small" class="text-none" @click="load">
          {{ t('app.editing.tryAgain') }}
        </v-btn>
      </div>
      <template v-else-if="job">
        <p class="text-body-2 text-medium-emphasis mb-4">
          {{ job.creator?.market?.name ?? '' }} · {{ t(jobStateKey(job)) }}
        </p>

        <v-alert
          v-if="error"
          type="error"
          variant="tonal"
          density="compact"
          class="mb-3"
          data-test="editing-job-panel-error"
        >
          {{ error }}
        </v-alert>
        <p v-if="done" class="text-body-2 text-success mb-3" data-test="editing-job-panel-done">
          {{ done }}
        </p>

        <h3 class="text-subtitle-2 mb-2">{{ t('app.editing.agency.editor') }}</h3>
        <p v-if="job.held" class="text-body-2 mb-3" data-test="editing-job-panel-held">
          {{ t('app.editing.agency.held.panelNote') }}
        </p>
        <div v-if="job.can.assign" class="panel__row" data-test="editing-job-panel-assign">
          <v-select
            v-model="editorChoice"
            :items="editors"
            item-title="name"
            item-value="id"
            :label="t('app.editing.agency.chooseEditor')"
            :no-data-text="t('app.editing.agency.noEditors')"
            density="compact"
            variant="outlined"
            hide-details
            data-test="editing-job-panel-editor"
          />
          <v-btn
            color="primary"
            class="text-none"
            :loading="busy === 'assign'"
            :disabled="editorChoice === null || editorChoice === (job.editor?.id ?? null)"
            data-test="editing-job-panel-assign-btn"
            @click="assign"
          >
            {{ job.editor ? t('app.editing.agency.reassign') : t('app.editing.agency.assign') }}
          </v-btn>
        </div>
        <p v-else class="text-body-2 mb-0" data-test="editing-job-panel-editor-name">
          {{ job.editor?.name ?? t('app.editing.agency.noEditor') }}
        </p>

        <h3 class="text-subtitle-2 mt-5 mb-2">{{ t('app.editing.jobs.col.due') }}</h3>
        <div v-if="job.can.edit_due" class="panel__row">
          <v-text-field
            v-model="due"
            type="date"
            :label="t('app.editing.agency.dueDay')"
            density="compact"
            variant="outlined"
            hide-details
            data-test="editing-job-panel-due"
          />
          <v-btn
            variant="outlined"
            class="text-none"
            :loading="busy === 'due'"
            data-test="editing-job-panel-due-save"
            @click="saveDue"
          >
            {{ t('app.editing.agency.save') }}
          </v-btn>
        </div>
        <p v-else class="text-body-2 mb-0">
          {{ formatDay(job.due_on, locale) ?? t('app.editing.agency.noDue') }}
        </p>

        <h3 class="text-subtitle-2 mt-5 mb-2">{{ t('app.editing.notes.title') }}</h3>
        <template v-if="job.can.edit_notes">
          <v-textarea
            v-model="notes"
            :label="t('app.editing.agency.notesLabel')"
            rows="3"
            auto-grow
            maxlength="20000"
            variant="outlined"
            density="compact"
            hide-details="auto"
            data-test="editing-job-panel-notes"
          />
          <v-btn
            variant="outlined"
            class="mt-2 text-none"
            :loading="busy === 'notes'"
            data-test="editing-job-panel-notes-save"
            @click="saveNotes"
          >
            {{ t('app.editing.agency.save') }}
          </v-btn>
        </template>
        <p v-else class="text-body-2 panel__notes mb-0" data-test="editing-job-panel-notes-read">
          {{ job.notes ?? t('app.editing.agency.noNotes') }}
        </p>

        <div class="mt-5">
          <EditingQuestions
            :job-id="job.id"
            side="agency"
            :read-only="!job.can.message"
            @gone="load"
          />
        </div>
      </template>
    </v-card-text>
  </v-card>
</template>

<style scoped>
.panel__row {
  display: flex;
  gap: 8px;
  align-items: center;
}
/* A long name wraps; the stage and the close button keep their place. (They stood outside the window on a phone.) */
.panel__head > * {
  flex: none;
}
.panel__head > .panel__title {
  flex: 0 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}
.panel__head > .v-spacer {
  flex: 1 1 0;
}
.panel__notes {
  white-space: pre-wrap;
}
</style>
