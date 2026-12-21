<script setup lang="ts">
/**
 * PL-8X (docs/reviews/pl-8x-plan.md §4, §R) — where one wave is: the Next bar, and the steps with their rounds. One request, read only,
 * for admin, manager and staff alike. It follows the editing flag (ruling R5): with `features.editing` off the page leaves for the wave
 * before any request and draws nothing. The hand-ticked tracker of the wave page stays as it is (ruling R4).
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { progressApi, type WaveProgressPicture } from '@/modules/editing/api/progress.api'
import AdsApprovedLine from '@/modules/editing/components/AdsApprovedLine.vue'
import ProgressNextBar from '@/modules/editing/progress/ProgressNextBar.vue'
import ProgressRail from '@/modules/editing/progress/ProgressRail.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()

const brandUlid = route.params.ulid as string
const waveUlid = route.params.waveUlid as string

const editingOn = computed(() => authStore.user?.attributes.features?.editing === true)
const data = ref<WaveProgressPicture | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    data.value = await progressApi.show(agencyId, brandUlid, waveUlid)
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

onMounted(async () => {
  if (!editingOn.value) {
    await router.replace({ name: 'waves.detail', params: { ulid: brandUlid, waveUlid } })
    return
  }
  await load()
})
</script>

<template>
  <div v-if="editingOn" class="agency-page agency-page--snug" data-test="wave-progress-page">
    <AgencyPageHeader
      :title="
        data
          ? t('app.editing.progress.pageTitle', { wave: data.wave.name })
          : t('app.editing.progress.title')
      "
      :subtitle="t('app.editing.progress.sub')"
      title-test="wave-progress-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{ name: 'waves.detail', params: { ulid: brandUlid, waveUlid } }"
          class="agency-icon-square"
          :aria-label="t('app.editing.progress.back')"
          data-test="wave-progress-back"
        />
      </template>
    </AgencyPageHeader>

    <div class="mt-6">
      <v-skeleton-loader v-if="state === 'loading'" type="card" />
      <div
        v-else-if="state === 'error'"
        class="text-body-2"
        role="alert"
        data-test="wave-progress-error"
      >
        {{ t('app.editing.errors.load') }}
        <v-btn variant="text" size="small" class="text-none" @click="load">
          {{ t('app.editing.tryAgain') }}
        </v-btn>
      </div>
      <template v-else-if="data">
        <AdsApprovedLine
          v-for="a in data.client_approved ? [data.client_approved] : []"
          :key="a.approved_at"
          class="mb-4"
          :approved="a"
        />
        <ProgressNextBar :next="data.next" :brand-id="brandUlid" :wave-id="waveUlid" />

        <section class="agency-card mt-4" aria-labelledby="wave-progress-where">
          <h2 id="wave-progress-where" class="where">
            {{ t('app.editing.progress.heading') }}
          </h2>
          <p v-if="data.rounds.length > 0" class="hint" data-test="wave-progress-hint">
            {{ t('app.editing.progress.hint') }}
          </p>
          <ProgressRail class="mt-4" :steps="data.steps" :rounds="data.rounds" />
        </section>

        <div class="legend" data-test="wave-progress-legend">
          <span><i class="key key--done" />{{ t('app.editing.progress.state.done') }}</span>
          <span><i class="key key--now" />{{ t('app.editing.progress.state.now') }}</span>
          <span data-test="wave-progress-legend-going"
            ><i class="key key--going" />{{ t('app.editing.progress.state.going') }}</span
          >
          <span><i class="key" />{{ t('app.editing.progress.state.todo') }}</span>
          <span v-if="data.rounds.length > 0">{{ t('app.editing.progress.curves') }}</span>
        </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.where {
  font-size: 15px;
  font-weight: 600;
  margin: 0;
}
.hint {
  font-size: 12px;
  opacity: 0.72;
  margin: 2px 0 0;
}
.legend {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 16px;
  font-size: 12px;
  opacity: 0.8;
  margin-top: 12px;
}
.key {
  display: inline-block;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  margin-right: 6px;
  vertical-align: -1px;
  background: rgba(var(--v-theme-on-surface), 0.4);
}
.key--done {
  background: rgb(var(--v-theme-primary));
}
.key--going {
  background: none;
  border: 2px solid rgb(var(--v-theme-primary));
}
.key--now {
  background: rgb(var(--v-theme-warning));
}
</style>
