<script setup lang="ts">
/**
 * PL-7.1 (R4, Q22) — the wave's "Editing" tab: no frame, in the existing agency style. The wave's jobs (creator and script, stage,
 * editor, due day), each opening a panel with Assign / Reassign, the due day, the strategist's notes and the questions thread; and the
 * wave's editing settings (the fixed "What to deliver" fields and the edits-due rule).
 *
 * PL-7.2: each job's ads (its first thumbnail and "n of m ads uploaded"; the stage pill reads "In review" after submit) and a link
 * to the wave's deliverables.
 *
 * Staging walk part 4: the jobs that wait for the agency stand first, in their own section (`HeldJobs`), and leave it for the table
 * when they are released or assigned.
 *
 * Admin and manager change things; staff write notes and answer questions (each job's `can` says what the viewer may do). With `features.editing` off the page
 * leaves for the wave before any `editing/*` request.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { EditingJobRow, EditingSpec } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { membersApi } from '@/modules/agency-users/api/members.api'
import { wavesApi } from '@/modules/waves/api/waves.api'
import { editingApi } from '@/modules/editing/api/editing.api'
import { formatDay, reviewable } from '@/modules/editing/jobView'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import HeldJobs from '@/modules/editing/components/HeldJobs.vue'
import EditingJobPanel from '@/modules/editing/components/EditingJobPanel.vue'
import WaveEditingSpecCard from '@/modules/editing/components/WaveEditingSpecCard.vue'
import AdThumb from '@/modules/editing/components/AdThumb.vue'
import { reviewLineParts, uploadedOfTotal } from '@/modules/editing/adView'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()

const brandUlid = route.params.ulid as string
const waveUlid = route.params.waveUlid as string

const editingOn = computed(() => authStore.user?.attributes.features?.editing === true)
const canManage = computed(
  () => agencyStore.currentRole === 'agency_admin' || agencyStore.currentRole === 'agency_manager',
)

const waveName = ref<string | null>(null)
const jobs = ref<EditingJobRow[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const editors = ref<Array<{ id: string; name: string }>>([])
const openJob = ref<string | null>(null)
const spec = ref<EditingSpec | null>(null)
const specCard = ref<InstanceType<typeof WaveEditingSpecCard> | null>(null)
/** What the last release did, in words: said above the lists, because the section it came from may be gone. */
const notice = ref<{ text: string; ok: boolean } | null>(null)

const held = computed(() => jobs.value.filter((j) => j.held))
const given = computed(() => jobs.value.filter((j) => !j.held))

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    jobs.value = await editingApi.jobs(agencyId, 'all', waveUlid)
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

/** After a release: the list is read again under the words, without the page falling back to its loading state. */
async function released(text: string, ok: boolean): Promise<void> {
  notice.value = { text, ok }
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  try {
    jobs.value = await editingApi.jobs(agencyId, 'all', waveUlid)
  } catch {
    state.value = 'error'
  }
}

function toSettings(): void {
  const card = specCard.value?.$el as HTMLElement | undefined
  card?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

async function loadEditors(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || !canManage.value) return
  try {
    const page = await membersApi.list(agencyId, {
      role: 'agency_editor',
      per_page: 100,
      sort: 'name',
    })
    editors.value = page.data
      .filter((m) => m.attributes.status === 'active')
      .map((m) => ({ id: m.id, name: m.attributes.name }))
  } catch {
    editors.value = []
  }
}

async function loadWave(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  try {
    waveName.value = (await wavesApi.show(agencyId, brandUlid, waveUlid)).data.attributes.name
  } catch {
    waveName.value = null
  }
}

function changed(next: EditingJobRow): void {
  jobs.value = jobs.value.map((j) => (j.id === next.id ? { ...j, ...next } : j))
}

function jobName(j: EditingJobRow): string {
  return t('app.editing.jobs.jobName', {
    creator: j.creator.name ?? t('app.editing.creatorGone'),
    number: j.script_number,
  })
}

onMounted(async () => {
  if (!editingOn.value) {
    await router.replace({ name: 'waves.detail', params: { ulid: brandUlid, waveUlid } })
    return
  }
  await Promise.all([load(), loadEditors(), loadWave()])
})

/** PL-7.3: the job's review line ("2 approved · 1 sent back · Round 2") as a zero-or-one list: nothing decided, no node. */
function reviewLines(j: EditingJobRow): string[] {
  const parts = reviewLineParts(j.ads, j.round)
  return parts.length === 0 ? [] : [parts.map((p) => t(p.key, p.values)).join(' · ')]
}
</script>

<template>
  <div
    v-if="editingOn"
    class="agency-page agency-page--snug wave-editing"
    data-test="wave-editing-page"
  >
    <AgencyPageHeader
      :title="t('app.editing.agency.title')"
      :subtitle="waveName ?? undefined"
      title-test="wave-editing-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{ name: 'waves.detail', params: { ulid: brandUlid, waveUlid } }"
          class="agency-icon-square"
          :aria-label="t('app.editing.agency.backToWave')"
          data-test="wave-editing-back"
        />
      </template>
      <template #actions>
        <v-btn
          variant="outlined"
          prepend-icon="mdi-movie-open-outline"
          class="text-none"
          :to="{ name: 'waves.deliverables', params: { ulid: brandUlid, waveUlid } }"
          data-test="wave-editing-deliverables"
        >
          {{ t('app.editing.deliverables.link') }}
        </v-btn>
      </template>
    </AgencyPageHeader>

    <v-alert
      v-if="notice"
      :type="notice.ok ? 'success' : 'error'"
      variant="tonal"
      density="compact"
      class="mt-6"
      data-test="wave-editing-notice"
    >
      {{ notice.text }}
    </v-alert>

    <HeldJobs
      v-if="state === 'ready' && held.length > 0 && agencyStore.currentAgencyId"
      class="mt-6"
      :agency-id="agencyStore.currentAgencyId"
      :wave-id="waveUlid"
      :jobs="held"
      :can-manage="canManage"
      :spec="spec"
      :job-name="jobName"
      @done="(text: string) => released(text, true)"
      @failed="(text: string) => released(text, false)"
      @open="(id: string) => (openJob = id)"
      @settings="toSettings"
    />

    <section
      v-if="state !== 'ready' || given.length > 0 || held.length === 0"
      class="agency-card mt-6"
      data-test="wave-editing-jobs"
    >
      <div class="agency-panel__head">
        <div>
          <h2 class="agency-card__title">{{ t('app.editing.agency.jobsTitle') }}</h2>
          <p class="agency-panel__subtitle">{{ t('app.editing.agency.jobsSubtitle') }}</p>
        </div>
      </div>
      <v-skeleton-loader v-if="state === 'loading'" type="table-row@3" />
      <div
        v-else-if="state === 'error'"
        class="text-body-2"
        role="alert"
        data-test="wave-editing-jobs-error"
      >
        {{ t('app.editing.errors.load') }}
        <v-btn variant="text" size="small" class="text-none" @click="load">
          {{ t('app.editing.tryAgain') }}
        </v-btn>
      </div>
      <p
        v-else-if="jobs.length === 0"
        class="agency-panel__empty"
        data-test="wave-editing-jobs-empty"
      >
        {{ t('app.editing.agency.noJobs') }}
      </p>
      <!-- Part B (390): the table scrolls inside its card instead of pushing the page sideways. -->
      <div v-else class="wave-editing__tablewrap" data-test="wave-editing-jobs-scroll">
        <table class="agency-panel__table" data-test="wave-editing-jobs-table">
          <thead>
            <tr>
              <th>{{ t('app.editing.jobs.col.job') }}</th>
              <th>{{ t('app.editing.jobs.col.stage') }}</th>
              <th>{{ t('app.editing.deliverables.link') }}</th>
              <th>{{ t('app.editing.agency.editor') }}</th>
              <th>{{ t('app.editing.jobs.col.due') }}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            <tr v-for="j in given" :key="j.id" :data-test="`wave-editing-job-${j.id}`">
              <td>
                <div class="font-weight-medium">{{ jobName(j) }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ j.creator.market?.name ?? '' }}
                </div>
              </td>
              <td><EditingJobPill :job="j" /></td>
              <td :data-test="`wave-editing-job-ads-${j.id}`">
                <span class="wave-editing__ads">
                  <AdThumb
                    :url="j.thumbnail_url ?? null"
                    :label="t('app.editing.jobs.thumbLabel')"
                    :width="27"
                    :height="48"
                  />
                  <span class="text-caption">
                    {{ j.ads ? t('app.editing.job.adsUploaded', uploadedOfTotal(j.ads)) : '—' }}
                    <span
                      v-for="line in reviewLines(j)"
                      :key="`review-${j.id}-${line}`"
                      class="d-block editing-text-secondary"
                      :data-test="`wave-editing-job-review-${j.id}`"
                      >{{ line }}</span
                    >
                  </span>
                </span>
              </td>
              <td :data-test="`wave-editing-job-editor-${j.id}`">
                {{
                  j.editor?.name ??
                  (j.in_pool ? t('app.editing.agency.inPool') : t('app.editing.agency.noEditor'))
                }}
              </td>
              <td>{{ formatDay(j.due_on, locale) ?? '—' }}</td>
              <td class="text-right wave-editing__actions">
                <v-btn
                  v-if="reviewable(j.state)"
                  size="small"
                  variant="flat"
                  color="primary"
                  class="text-none mr-2"
                  :to="{
                    name: 'waves.editing.review',
                    params: { ulid: brandUlid, waveUlid, jobUlid: j.id },
                  }"
                  :data-test="`wave-editing-review-${j.id}`"
                >
                  {{ t('app.editing.review.open') }}
                </v-btn>
                <v-btn
                  size="small"
                  variant="outlined"
                  class="text-none"
                  :data-test="`wave-editing-open-${j.id}`"
                  @click="openJob = j.id"
                >
                  {{ canManage ? t('app.editing.agency.manage') : t('app.editing.agency.view') }}
                </v-btn>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <WaveEditingSpecCard
      v-if="agencyStore.currentAgencyId"
      ref="specCard"
      class="mt-6"
      :agency-id="agencyStore.currentAgencyId"
      :wave-id="waveUlid"
      :can-manage="canManage"
      @loaded="(s: EditingSpec) => (spec = s)"
    />

    <v-dialog
      :model-value="openJob !== null"
      max-width="640"
      scrollable
      @update:model-value="(v: boolean) => (v ? null : (openJob = null))"
    >
      <EditingJobPanel
        v-if="openJob && agencyStore.currentAgencyId"
        :key="openJob"
        :agency-id="agencyStore.currentAgencyId"
        :job-id="openJob"
        :editors="editors"
        @changed="changed"
        @close="openJob = null"
      />
    </v-dialog>
  </div>
</template>

<style scoped>
.wave-editing__ads {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  white-space: nowrap;
}
.wave-editing__actions {
  white-space: nowrap;
}
.wave-editing__tablewrap {
  overflow-x: auto;
  max-width: 100%;
}
</style>
