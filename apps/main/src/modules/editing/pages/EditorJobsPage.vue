<script setup lang="ts">
/**
 * PL-7.1 — My jobs (frame 01). The four counters (Assigned to me, Ready to edit, Changes requested, Due this week; the frame's "Agent
 * flags" and "Client revisions" are not built: no agent, no client in PL-7), the editor's jobs (creator and script, brand and wave,
 * market, stage, due date), search and a Stage filter, and the Open pool card with Claim. Left out by ruling: the "Deliverables"
 * column and the Monthly deliverables card. PL-7.2: each row shows the job's first ad thumbnail (or the placeholder) and "n of m ads
 * uploaded".
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { RouteLocationRaw } from 'vue-router'
import { storeToRefs } from 'pinia'
import type { EditingJobRow } from '@catalyst/api-client'

import AgencyKpiCard from '@/modules/agency/components/AgencyKpiCard.vue'
import AgencyFilterPill from '@/modules/agency/components/AgencyFilterPill.vue'
import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import EditingBrandTile from '@/modules/editing/components/EditingBrandTile.vue'
import EditingJobPill from '@/modules/editing/components/EditingJobPill.vue'
import EditingPoolCard from '@/modules/editing/components/EditingPoolCard.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { useEditorCounts } from '@/modules/editing/composables/useEditorCounts'
import { JOB_STATES, formatDay, matchesSearch } from '@/modules/editing/jobView'
import { reviewLineParts, uploadedOfTotal } from '@/modules/editing/adView'
import AdThumb from '@/modules/editing/components/AdThumb.vue'
import '@/modules/editing/editing.css'

const { t, locale } = useI18n()
const agencyStore = useAgencyStore()
const { user } = storeToRefs(useAuthStore())
const { counts, load: loadCounts } = useEditorCounts()

const jobs = ref<EditingJobRow[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const search = ref('')
const stage = ref<string | null>(null)

/**
 * PL-7.3 walk C6: the list shows the active jobs by default; "Show finished" adds the finished ones (approved, or the script was
 * removed). A finished job is exactly what the server's "Assigned to me" and "Due this week" leave out, so those tiles count the
 * default list; the finished count sits on the switch. "Ready to edit" counts the open pool, which it links to.
 */
const showFinished = ref(false)

function finished(j: EditingJobRow): boolean {
  return j.state === 'approved' || j.script_removed
}

const finishedCount = computed(() => jobs.value.filter(finished).length)
const shown = computed(() =>
  showFinished.value ? jobs.value : jobs.value.filter((j) => !finished(j)),
)

const stageItems = computed(() =>
  JOB_STATES.filter((s) => showFinished.value || s !== 'approved').map((s) => ({
    value: s,
    title: t(`app.editing.state.${s}`),
  })),
)

watch(showFinished, (on) => {
  if (!on && stage.value === 'approved') stage.value = null
})

const visible = computed(() =>
  shown.value.filter(
    (j) => matchesSearch(j, search.value) && (stage.value === null || j.state === stage.value),
  ),
)

const inProgress = computed(() => jobs.value.filter((j) => !finished(j)).length)

const greetingKey = computed(() => {
  const h = new Date().getHours()
  return h < 12 ? 'morning' : h < 18 ? 'afternoon' : 'evening'
})

const firstName = computed(() => (user.value?.attributes.name ?? '').split(/\s+/)[0] ?? '')

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    const [mine] = await Promise.all([editingApi.jobs(agencyId, 'mine'), loadCounts()])
    jobs.value = mine
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

/** PL-7.3: a job sent back opens its revision round; every other job its job page. */
function rowLink(j: EditingJobRow): RouteLocationRaw {
  return j.state === 'changes_requested'
    ? { name: 'editor.job.revisions', params: { jobUlid: j.id } }
    : { name: 'editor.job', params: { jobUlid: j.id } }
}

function sourceKey(j: EditingJobRow): string {
  return j.assignment_source === 'claimed'
    ? 'app.editing.jobs.claimed'
    : 'app.editing.jobs.assigned'
}

onMounted(load)

/** PL-7.3: the job's review line ("2 approved · 1 sent back · Round 2") as a zero-or-one list: nothing decided, no node. */
function reviewLines(j: EditingJobRow): string[] {
  const parts = reviewLineParts(j.ads, j.round)
  return parts.length === 0 ? [] : [parts.map((p) => t(p.key, p.values)).join(' · ')]
}
</script>

<template>
  <div class="editor-jobs" data-test="editor-jobs-page">
    <header class="editor-jobs__head">
      <div>
        <h1 class="editor-jobs__title" data-test="editor-jobs-title">
          {{ t(`app.editing.jobs.greeting.${greetingKey}`, { name: firstName }) }}
        </h1>
        <p class="editor-jobs__sub editing-text-secondary">
          {{ t('app.editing.jobs.inProgress', { count: inProgress }) }}
        </p>
      </div>
      <v-btn
        :to="{ name: 'editor.pool' }"
        variant="flat"
        prepend-icon="mdi-inbox-outline"
        class="text-none editing-btn-quiet"
        data-test="editor-browse-pool"
      >
        {{ t('app.editing.jobs.browsePool') }}
      </v-btn>
    </header>

    <div class="editor-jobs__kpis">
      <AgencyKpiCard
        :label="t('app.editing.counts.assigned')"
        :value="counts?.assigned_to_me ?? null"
        :loading="counts === null && state === 'loading'"
        data-test="editor-count-assigned"
      />
      <AgencyKpiCard
        :label="t('app.editing.counts.ready')"
        :value="counts?.ready_to_edit ?? null"
        :loading="counts === null && state === 'loading'"
        :to="{ name: 'editor.pool' }"
        data-test="editor-count-ready"
      />
      <AgencyKpiCard
        :label="t('app.editing.counts.changes')"
        :value="counts?.changes_requested ?? null"
        :loading="counts === null && state === 'loading'"
        :to="{ name: 'editor.revisions' }"
        data-test="editor-count-changes"
      />
      <AgencyKpiCard
        :label="t('app.editing.counts.dueWeek')"
        :value="counts?.due_this_week ?? null"
        :loading="counts === null && state === 'loading'"
        data-test="editor-count-due"
      />
    </div>

    <div class="editor-jobs__body">
      <v-card
        class="editor-jobs__table editing-surface"
        variant="flat"
        data-test="editor-jobs-list"
      >
        <div class="editor-jobs__tablehead">
          <div>
            <h2 class="editor-jobs__h2">{{ t('app.editing.jobs.title') }}</h2>
            <p class="text-caption editing-text-secondary mb-0">
              {{ t('app.editing.jobs.subtitle') }}
            </p>
          </div>
          <div class="editor-jobs__tools">
            <v-text-field
              v-model="search"
              :placeholder="t('app.editing.jobs.search')"
              :aria-label="t('app.editing.jobs.search')"
              prepend-inner-icon="mdi-magnify"
              density="compact"
              variant="outlined"
              hide-details
              clearable
              class="editor-jobs__search"
              data-test="editor-jobs-search"
            />
            <AgencyFilterPill
              v-model="stage"
              :label="t('app.editing.jobs.stage')"
              :items="stageItems"
              data-test="editor-jobs-stage"
            />
            <v-switch
              v-model="showFinished"
              :label="t('app.editing.jobs.showFinished', { n: finishedCount })"
              color="primary"
              density="compact"
              inset
              hide-details
              class="editor-jobs__finished"
              data-test="editor-jobs-show-finished"
            />
          </div>
        </div>

        <div v-if="state === 'loading'" class="pa-4" data-test="editor-jobs-loading">
          <v-skeleton-loader v-for="n in 3" :key="n" type="list-item-two-line" />
        </div>
        <div
          v-else-if="state === 'error'"
          class="pa-6 text-body-2"
          role="alert"
          data-test="editor-jobs-error"
        >
          {{ t('app.editing.errors.load') }}
          <v-btn variant="text" size="small" class="text-none" @click="load">
            {{ t('app.editing.tryAgain') }}
          </v-btn>
        </div>
        <p
          v-else-if="jobs.length === 0"
          class="pa-6 text-body-2 text-medium-emphasis mb-0"
          data-test="editor-jobs-empty"
        >
          {{ t('app.editing.jobs.empty') }}
        </p>
        <p
          v-else-if="shown.length === 0"
          class="pa-6 text-body-2 text-medium-emphasis mb-0"
          data-test="editor-jobs-none-active"
        >
          {{ t('app.editing.jobs.noneActive') }}
        </p>
        <p
          v-else-if="visible.length === 0"
          class="pa-6 text-body-2 text-medium-emphasis mb-0"
          data-test="editor-jobs-nomatch"
        >
          {{ t('app.editing.jobs.noMatch') }}
        </p>
        <div v-else role="table" :aria-label="t('app.editing.jobs.title')">
          <div class="editor-jobs__row editor-jobs__row--head" role="row">
            <span role="columnheader" class="editing-label">{{
              t('app.editing.jobs.col.job')
            }}</span>
            <span role="columnheader" class="editing-label">{{
              t('app.editing.jobs.col.market')
            }}</span>
            <span role="columnheader" class="editing-label">{{
              t('app.editing.jobs.col.stage')
            }}</span>
            <span role="columnheader" class="editing-label">{{
              t('app.editing.jobs.col.due')
            }}</span>
          </div>
          <router-link
            v-for="j in visible"
            :key="j.id"
            :to="rowLink(j)"
            class="editor-jobs__row"
            role="row"
            :data-test="`editor-job-row-${j.id}`"
          >
            <span role="cell" class="editor-jobs__job">
              <AdThumb
                :url="j.thumbnail_url ?? null"
                :label="t('app.editing.jobs.thumbLabel')"
                :width="32"
                :height="56"
              />
              <EditingBrandTile :name="j.brand?.name ?? null" :seed="j.brand?.id ?? j.id" />
              <span>
                <span class="d-block editor-jobs__name">
                  {{
                    t('app.editing.jobs.jobName', {
                      creator: j.creator.name ?? t('app.editing.creatorGone'),
                      number: j.script_number,
                    })
                  }}
                </span>
                <span class="d-block text-caption editing-text-secondary">
                  {{ [j.brand?.name, j.wave?.name].filter(Boolean).join(' · ') }}
                </span>
                <span
                  v-if="j.ads && j.ads.total > 0"
                  class="d-block text-caption editing-text-tertiary"
                  :data-test="`editor-job-ads-${j.id}`"
                >
                  {{ t('app.editing.job.adsUploaded', uploadedOfTotal(j.ads)) }}
                </span>
                <span
                  v-for="line in reviewLines(j)"
                  :key="`review-${j.id}-${line}`"
                  class="d-block text-caption editing-text-secondary"
                  :data-test="`editor-job-review-${j.id}`"
                >
                  {{ line }}
                </span>
              </span>
            </span>
            <span role="cell">
              <span v-if="j.creator.market" class="editor-jobs__market">{{
                j.creator.market.code
              }}</span>
            </span>
            <span role="cell"><EditingJobPill :job="j" /></span>
            <span role="cell" class="editor-jobs__due">
              <span class="d-block editor-jobs__day">{{ formatDay(j.due_on, locale) ?? '—' }}</span>
              <span class="d-block text-caption editing-text-tertiary">{{ t(sourceKey(j)) }}</span>
            </span>
            <v-icon icon="mdi-chevron-right" size="18" class="editor-jobs__chev" />
          </router-link>
        </div>
      </v-card>

      <aside class="editor-jobs__rail">
        <EditingPoolCard :limit="3" @claimed="load" />
      </aside>
    </div>
  </div>
</template>

<style scoped>
.editor-jobs {
  display: flex;
  flex-direction: column;
  gap: 24px;
  /* PL-7.2 walk fix B4: the table and the rail are laid out by the page's own width (the side menu already taken off). */
  container-type: inline-size;
}
.editor-jobs__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}
/* Frame 01 type: greeting 26/32 medium, line 14/20 secondary, card title 18/24 semibold, job 14/20 medium, due 13/19. */
.editor-jobs__title {
  margin: 0 0 4px;
  font-size: 26px;
  font-weight: 500;
  line-height: 32px;
}
.editor-jobs__sub {
  margin: 0;
  font-size: 14px;
  line-height: 20px;
}
.editor-jobs__h2 {
  margin: 0 0 4px;
  font-size: 18px;
  font-weight: 600;
  line-height: 24px;
}
.editor-jobs__name {
  font-size: 14px;
  font-weight: 500;
  line-height: 20px;
}
.editor-jobs__day {
  font-size: 13px;
  line-height: 19px;
}
.editor-jobs__kpis {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 16px;
}
.editor-jobs__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 340px;
  gap: 24px;
  align-items: start;
}
.editor-jobs__tablehead {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  padding: 20px 24px;
}
.editor-jobs__tools {
  display: flex;
  align-items: center;
  gap: 8px;
}
.editor-jobs__search {
  width: 220px;
}
.editor-jobs__tools {
  flex-wrap: wrap;
}
.editor-jobs__finished {
  flex: 0 0 auto;
}
/* Frame 01 (209:6824) columns: Market 70, Stage 160, Due 144 and the 18px chevron; the Job column takes the rest (the frame gives
   it 300 of 870, the name on one line). Walk fix B4: never less than that room: see the container rule below. */
.editor-jobs__row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 70px 160px 144px 18px;
  align-items: center;
  gap: 12px;
  min-height: 68px;
  padding: 12px 24px;
  border-top: 1px solid rgb(var(--v-theme-border-color));
  color: inherit;
  text-decoration: none;
}
/* Frame 01 header band: bg/topbar, 40px, border above and below. */
.editor-jobs__row--head {
  min-height: 40px;
  padding-top: 0;
  padding-bottom: 0;
  background: rgb(var(--v-theme-topbar));
}
.editor-jobs__row:not(.editor-jobs__row--head):hover {
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.editor-jobs__job {
  display: flex;
  align-items: center;
  gap: 14px;
  min-width: 0;
}
.editor-jobs__market {
  display: inline-block;
  font-size: 11px;
  font-weight: 600;
  line-height: 20px;
  padding: 0 7px;
  border-radius: 5px;
  background: rgb(var(--v-theme-sidebar));
  border: 1px solid rgba(var(--v-theme-on-surface), 0.18);
}
.editor-jobs__chev {
  color: rgb(var(--v-theme-text-tertiary));
}
/* Walk fix B4 (Pedram's walk, a 1400 px window): beside the 340px rail the Job column shrank to ~130px of text and "Hana
   Horváthová — Script 1" broke into four lines. Below 1200px of page the rail goes under the table, so the Job column keeps at
   least the frame's room (at 1600 the page is wider and the rail stays beside it, as in the frame). */
@container (max-width: 1199px) {
  .editor-jobs__body {
    grid-template-columns: minmax(0, 1fr);
  }
}
.editor-jobs__name {
  overflow-wrap: anywhere;
}
@media (max-width: 700px) {
  .editor-jobs__kpis {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .editor-jobs__search {
    width: 100%;
  }
  .editor-jobs__tools {
    width: 100%;
  }
  .editor-jobs__row--head {
    display: none;
  }
  .editor-jobs__row {
    grid-template-columns: minmax(0, 1fr) auto;
    padding: 12px 16px;
  }
  .editor-jobs__job {
    grid-column: 1 / -1;
  }
  .editor-jobs__chev {
    display: none;
  }
}
</style>
