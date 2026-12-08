<script setup lang="ts">
/**
 * PL-7.1 — the open pool: unassigned jobs of the agency any editor can pick up, each with Claim. When another editor was faster the
 * row says so in plain words ("Another editor took this job a moment ago.") and leaves the list. With `limit` it is frame 01's right
 * rail card (three rows and "View all open jobs"); without, the Open pool page's list.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import type { EditingJobRow } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorCode, editingErrorKey } from '@/modules/editing/editingErrors'
import { useEditorCounts } from '@/modules/editing/composables/useEditorCounts'
import { formatDay } from '@/modules/editing/jobView'
import EditingBrandTile from './EditingBrandTile.vue'
import '@/modules/editing/editing.css'

const props = withDefaults(defineProps<{ limit?: number | null; openAfterClaim?: boolean }>(), {
  limit: null,
  openAfterClaim: false,
})
const emit = defineEmits<{ claimed: [jobId: string] }>()

const { t, locale } = useI18n()
const router = useRouter()
const agencyStore = useAgencyStore()
const { load: loadCounts } = useEditorCounts()

const jobs = ref<EditingJobRow[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const busy = ref<string | null>(null)
const notices = ref<Record<string, string>>({})
const takenMessage = ref<string | null>(null)

const shown = computed(() => (props.limit === null ? jobs.value : jobs.value.slice(0, props.limit)))

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    jobs.value = await editingApi.jobs(agencyId, 'pool')
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

async function claim(job: EditingJobRow): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || busy.value !== null) return
  busy.value = job.id
  notices.value = { ...notices.value, [job.id]: '' }
  takenMessage.value = null
  try {
    await editingApi.claim(agencyId, job.id)
    jobs.value = jobs.value.filter((j) => j.id !== job.id)
    void loadCounts()
    emit('claimed', job.id)
    if (props.openAfterClaim) {
      await router.push({ name: 'editor.job', params: { jobUlid: job.id } })
    }
  } catch (e) {
    const code = editingErrorCode(e)
    if (code === 'editing.already_taken' || code === 'editing.on_hold' || code === 'not_found') {
      // Someone else was faster (or the job left the pool): say so once, above the list, and drop the row.
      jobs.value = jobs.value.filter((j) => j.id !== job.id)
      takenMessage.value = t(editingErrorKey(e))
      void loadCounts()
    } else {
      notices.value = { ...notices.value, [job.id]: t(editingErrorKey(e)) }
    }
  } finally {
    busy.value = null
  }
}

function line(j: EditingJobRow): string {
  const due = formatDay(j.due_on, locale.value)
  return [
    j.brand?.name,
    j.wave?.name,
    j.creator.market?.code,
    due === null ? null : t('app.editing.pool.due', { date: due }),
  ]
    .filter(Boolean)
    .join(' · ')
}

onMounted(load)
defineExpose({ load })
</script>

<template>
  <v-card variant="flat" class="pool editing-surface" data-test="editing-pool">
    <div class="pool__head">
      <div>
        <h2 class="pool__title">{{ t('app.editing.pool.title') }}</h2>
        <p class="text-caption editing-text-secondary mb-0">{{ t('app.editing.pool.subtitle') }}</p>
      </div>
      <span v-if="state === 'ready'" class="pool__count" data-test="editing-pool-count">
        {{ t('app.editing.pool.open', { count: jobs.length }) }}
      </span>
    </div>

    <p
      v-if="takenMessage"
      class="pool__taken text-body-2"
      role="status"
      data-test="editing-pool-taken"
    >
      {{ takenMessage }}
    </p>

    <div v-if="state === 'loading'" data-test="editing-pool-loading">
      <v-skeleton-loader v-for="n in 2" :key="n" type="list-item-two-line" />
    </div>
    <div
      v-else-if="state === 'error'"
      class="py-3 text-body-2"
      role="alert"
      data-test="editing-pool-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>
    <p
      v-else-if="jobs.length === 0"
      class="py-3 text-body-2 text-medium-emphasis mb-0"
      data-test="editing-pool-empty"
    >
      {{ t('app.editing.pool.empty') }}
    </p>
    <ul v-else class="pool__list">
      <li v-for="j in shown" :key="j.id" class="pool__item" :data-test="`editing-pool-row-${j.id}`">
        <EditingBrandTile :name="j.brand?.name ?? null" :seed="j.brand?.id ?? j.id" :size="32" />
        <router-link :to="{ name: 'editor.job', params: { jobUlid: j.id } }" class="pool__text">
          <span class="d-block text-body-2 font-weight-medium">
            {{
              t('app.editing.jobs.jobName', {
                creator: j.creator.name ?? t('app.editing.creatorGone'),
                number: j.script_number,
              })
            }}
          </span>
          <span class="d-block text-caption text-medium-emphasis">{{ line(j) }}</span>
          <span v-if="notices[j.id]" class="d-block text-caption text-error" role="alert">{{
            notices[j.id]
          }}</span>
        </router-link>
        <v-btn
          size="small"
          variant="tonal"
          color="primary"
          class="text-none"
          :loading="busy === j.id"
          :disabled="busy !== null && busy !== j.id"
          :data-test="`editing-claim-${j.id}`"
          @click="claim(j)"
        >
          {{ t('app.editing.pool.claim') }}
        </v-btn>
      </li>
    </ul>
    <router-link
      v-if="limit !== null && state === 'ready' && jobs.length > 0"
      :to="{ name: 'editor.pool' }"
      class="pool__all text-body-2"
      data-test="editing-pool-all"
    >
      {{ t('app.editing.pool.viewAll') }}
    </router-link>
  </v-card>
</template>

<style scoped>
.pool {
  padding: 20px 24px;
}
.pool__head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  padding-bottom: 14px;
}
/* Frame 01 rail card title: 15/20 semibold. */
.pool__title {
  margin: 0 0 4px;
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
}
.pool__count {
  font-size: 12px;
  font-weight: 500;
  padding: 3px 9px;
  border-radius: 999px;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.16);
  white-space: nowrap;
}
.pool__taken {
  margin: 0 0 8px;
  padding: 8px 12px;
  border-radius: 8px;
  background: rgba(var(--v-theme-warning), 0.14);
}
.pool__list {
  list-style: none;
  margin: 0;
  padding: 0;
}
.pool__item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 0;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.pool__text {
  flex: 1;
  min-width: 0;
  color: inherit;
  text-decoration: none;
}
.pool__all {
  display: block;
  padding-top: 12px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
}
</style>
