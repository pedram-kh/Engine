<script setup lang="ts">
/**
 * Staging walk part 4 — the wave's jobs that wait for the agency, first on the Editing page. No editor sees such a job until an admin
 * or a manager releases it to the pool or assigns an editor; staff see the buttons disabled, with who does it.
 *
 * With empty editing settings the page asks once before a release (a warning, never a block). "Release all" always asks once, and
 * sends the jobs that are on the screen: one held a moment later is not given out unseen.
 */
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingJobRow, EditingSpec } from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { formatDay, releasable, specIsEmpty } from '@/modules/editing/jobView'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import StrategyConfirmDialog from '@/modules/strategy/components/StrategyConfirmDialog.vue'

const props = defineProps<{
  agencyId: string
  waveId: string
  jobs: EditingJobRow[]
  canManage: boolean
  /** Null while the settings load, or when they could not be read: then nothing is said about them. */
  spec: EditingSpec | null
  jobName: (job: EditingJobRow) => string
}>()
const emit = defineEmits<{
  /** Jobs were given out (or somebody else was faster): the words to show, and the list is read again. */
  done: [message: string]
  failed: [message: string]
  open: [jobId: string]
  settings: []
}>()

const { t, locale } = useI18n()

const ready = computed(() => props.jobs.filter(releasable))
const emptySpec = computed(() => props.spec !== null && specIsEmpty(props.spec))

/** What the open window is about: one job, or all that can go. */
const asking = ref<EditingJobRow[] | null>(null)
const count = ref(1)
const busy = ref<string | null>(null)

function ask(jobs: EditingJobRow[]): void {
  count.value = jobs.length
  asking.value = jobs
}

function releaseOne(job: EditingJobRow): void {
  if (emptySpec.value) ask([job])
  else void send([job])
}

async function send(jobs: EditingJobRow[]): Promise<void> {
  const first = jobs[0]
  if (busy.value !== null || first === undefined) return
  const many = jobs.length > 1
  busy.value = many ? 'all' : first.id
  try {
    let released = 1
    let passed = 0
    if (many) {
      const answer = await editingApi.releaseMany(
        props.agencyId,
        props.waveId,
        jobs.map((j) => j.id),
      )
      released = answer.released
      passed = answer.passed_over
    } else {
      await editingApi.release(props.agencyId, first.id, first.revision)
    }
    const words = [t('app.editing.agency.held.done', { count: released }, released)]
    if (passed > 0) words.push(t('app.editing.agency.held.passedOver', { count: passed }))
    emit('done', words.join(' '))
  } catch (e) {
    emit('failed', t(editingErrorKey(e)))
  } finally {
    busy.value = null
    asking.value = null
  }
}

/** The open window holds the page still: it scrolls to the settings only once the window has let go. */
async function toSettings(): Promise<void> {
  asking.value = null
  await nextTick()
  emit('settings')
}
</script>

<template>
  <section class="agency-card" data-test="held-jobs">
    <div class="agency-panel__head held__head">
      <div>
        <h2 class="agency-card__title">{{ t('app.editing.agency.held.title') }}</h2>
        <p class="agency-panel__subtitle">{{ t('app.editing.agency.held.subtitle') }}</p>
        <p v-if="!canManage" class="agency-panel__subtitle" data-test="held-jobs-staff">
          {{ t('app.editing.progress.next.staff') }}
        </p>
      </div>
      <v-btn
        v-if="jobs.length > 1"
        variant="outlined"
        class="text-none"
        :disabled="!canManage || ready.length === 0"
        :loading="busy === 'all'"
        data-test="held-jobs-release-all"
        @click="ask(ready)"
      >
        {{ t('app.editing.agency.held.releaseAll') }}
      </v-btn>
    </div>
    <ul class="held__list">
      <li v-for="j in jobs" :key="j.id" class="held__row" :data-test="`held-job-${j.id}`">
        <div class="held__name">
          <div class="font-weight-medium">{{ jobName(j) }}</div>
          <div class="text-caption text-medium-emphasis">
            {{ j.creator.market?.name ?? '' }}
          </div>
        </div>
        <EditingJobPill :job="j" />
        <div class="text-body-2 held__due">
          {{ t('app.editing.jobs.col.due') }}: {{ formatDay(j.due_on, locale) ?? '—' }}
        </div>
        <div class="held__actions">
          <v-btn
            size="small"
            variant="flat"
            color="primary"
            class="text-none"
            :disabled="!canManage || !releasable(j) || busy !== null"
            :loading="busy === j.id"
            :data-test="`held-job-release-${j.id}`"
            @click="releaseOne(j)"
          >
            {{ t('app.editing.agency.held.release') }}
          </v-btn>
          <v-btn
            size="small"
            variant="outlined"
            class="text-none"
            :data-test="`held-job-open-${j.id}`"
            @click="emit('open', j.id)"
          >
            {{ canManage ? t('app.editing.agency.assign') : t('app.editing.agency.view') }}
          </v-btn>
        </div>
      </li>
    </ul>

    <StrategyConfirmDialog
      :model-value="asking !== null"
      :title="t('app.editing.agency.held.confirmTitle', { count }, count)"
      :body="t('app.editing.agency.held.confirmBody')"
      :confirm-label="
        emptySpec
          ? t('app.editing.agency.held.anyway')
          : count === 1
            ? t('app.editing.agency.held.release')
            : t('app.editing.agency.held.releaseAll')
      "
      confirm-color="primary"
      :busy="busy !== null"
      :error="null"
      test-id="held-jobs-confirm"
      @update:model-value="(v: boolean) => (v ? null : (asking = null))"
      @confirm="send(asking ?? [])"
    >
      <v-alert
        v-if="emptySpec"
        type="warning"
        variant="tonal"
        density="compact"
        data-test="held-jobs-empty-settings"
      >
        {{ t('app.editing.agency.held.empty') }}
        <div>
          <v-btn
            variant="text"
            size="small"
            class="text-none px-0"
            data-test="held-jobs-open-settings"
            @click="toSettings"
          >
            {{ t('app.editing.agency.held.openSettings') }}
          </v-btn>
        </div>
      </v-alert>
    </StrategyConfirmDialog>
  </section>
</template>

<style scoped>
.held__head {
  flex-wrap: wrap;
  gap: 8px 16px;
}
.held__list {
  list-style: none;
  margin: 0;
  padding: 0;
}
.held__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  padding: 12px 0;
  border-top: 1px solid rgb(var(--v-theme-border-color));
}
.held__name {
  flex: 1 1 200px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.held__due {
  white-space: nowrap;
}
.held__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
