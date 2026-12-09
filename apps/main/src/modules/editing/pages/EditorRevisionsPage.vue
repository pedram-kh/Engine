<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — "Revisions": the editor's own jobs with a revision round. First the jobs sent back ("Changes requested"), each
 * linking to its round (frame 06); then the jobs resubmitted and waiting for the agency again. One request, the editor's own jobs
 * (`GET jobs?scope=mine`); with `editing_enabled` off the editor shell draws its one sentence instead, so this page never loads.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { EditingJobRow } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { formatDay } from '@/modules/editing/jobView'
import '@/modules/editing/editing.css'

const { t, locale } = useI18n()
const agencyStore = useAgencyStore()

const jobs = ref<EditingJobRow[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')

const open = computed(() => jobs.value.filter((j) => j.state === 'changes_requested'))
const waiting = computed(() =>
  jobs.value.filter((j) => j.state === 'in_review' && (j.round ?? 0) > 0),
)
const groups = computed(() =>
  [
    { key: 'open', title: t('app.editing.revisions.listOpen'), rows: open.value },
    { key: 'waiting', title: t('app.editing.revisions.listWaiting'), rows: waiting.value },
  ].filter((g) => g.rows.length > 0),
)

async function load(): Promise<void> {
  const id = agencyStore.currentAgencyId
  if (id === null) return
  state.value = 'loading'
  try {
    jobs.value = await editingApi.jobs(id, 'mine')
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

onMounted(load)
</script>

<template>
  <div class="rvl" data-test="editor-revisions-page">
    <header>
      <h1 class="rvl__h1">{{ t('app.editing.nav.revisions') }}</h1>
      <p class="rvl__sub editing-text-secondary">{{ t('app.editing.revisions.listSub') }}</p>
    </header>

    <v-skeleton-loader v-if="state === 'loading'" type="list-item-two-line, list-item-two-line" />
    <p
      v-else-if="state === 'error'"
      class="text-body-2"
      role="alert"
      data-test="editor-revisions-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </p>
    <p
      v-else-if="groups.length === 0"
      class="text-body-2 text-medium-emphasis"
      data-test="editor-revisions-empty"
    >
      {{ t('app.editing.revisions.listEmpty') }}
    </p>
    <section
      v-for="g in groups"
      v-else
      :key="g.key"
      class="rvl__group"
      :data-test="`editor-revisions-${g.key}`"
    >
      <h2 class="rvl__h2">{{ g.title }}</h2>
      <router-link
        v-for="j in g.rows"
        :key="j.id"
        :to="{ name: 'editor.job.revisions', params: { jobUlid: j.id } }"
        class="rvl__row editing-surface"
        :data-test="`editor-revisions-row-${j.id}`"
      >
        <span class="rvl__name">
          {{
            t('app.editing.jobs.jobName', {
              creator: j.creator.name ?? t('app.editing.creatorGone'),
              number: j.script_number,
            })
          }}
          <span class="d-block text-caption editing-text-secondary">
            {{ [j.brand?.name, j.wave?.name].filter(Boolean).join(' · ') }}
          </span>
        </span>
        <span class="text-caption editing-text-tertiary">{{
          t('app.editing.revisions.round', { n: j.round ?? 0 })
        }}</span>
        <EditingJobPill :job="j" />
        <span class="text-caption">{{ formatDay(j.due_on, locale) ?? '—' }}</span>
        <v-icon icon="mdi-chevron-right" size="18" />
      </router-link>
    </section>
  </div>
</template>

<style scoped>
.rvl {
  padding: 24px 32px 48px;
  display: flex;
  flex-direction: column;
  gap: 16px;
  max-width: 1100px;
}
.rvl__h1 {
  font-size: 22px;
  font-weight: 600;
  margin: 0;
}
.rvl__sub {
  margin: 4px 0 0;
  font-size: 13px;
}
.rvl__group {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.rvl__h2 {
  font-size: 14px;
  font-weight: 600;
  margin: 0;
}
.rvl__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto auto 18px;
  gap: 12px;
  align-items: center;
  padding: 12px 14px;
  border-radius: 10px;
  color: inherit;
  text-decoration: none;
}
.rvl__name {
  font-size: 14px;
  font-weight: 500;
  min-width: 0;
}
@media (max-width: 767px) {
  .rvl {
    padding: 16px;
  }
  /* PL-7.3 browser pass at 390: the name on its own line, then round, state, due and the arrow on one line. */
  .rvl__row {
    grid-template-columns: auto auto minmax(0, 1fr) 18px;
  }
  .rvl__name {
    grid-column: 1 / -1;
  }
  .rvl__row > :nth-child(3) {
    justify-self: start;
  }
  .rvl__row > :nth-child(4) {
    justify-self: end;
  }
}
</style>
