<script setup lang="ts">
/**
 * PL-7.2 — the wave's deliverables for the agency (frame 05 where it applies, through `DeliverablesView`): ads grouped by creator with
 * thumbnail, state and current version, the counts, and "Ready for the client" as not yet with the honest reason. Read only for staff,
 * manager and admin alike. With `features.editing` off the page leaves for the wave before any `editing/*` request and draws nothing.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import type { EditingDeliverableJob, EditingDeliverables } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import ClientBatchesRail from '@/modules/editing/components/ClientBatchesRail.vue'
import DeliverablesView from '@/modules/editing/components/DeliverablesView.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { reviewable } from '@/modules/editing/jobView'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()
const authStore = useAuthStore()

const brandUlid = route.params.ulid as string
const waveUlid = route.params.waveUlid as string

const editingOn = computed(() => authStore.user?.attributes.features?.editing === true)
/** PL-8 Session B: the Client batches card, only while `features.client_ad_review` is on (a conditional slot: off passes no slot, so no node and no request). */
const clientReviewOn = computed(
  () => authStore.user?.attributes.features?.client_ad_review === true,
)
const canSend = computed(
  () => agencyStore.currentRole === 'agency_admin' || agencyStore.currentRole === 'agency_manager',
)
const data = ref<EditingDeliverables | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    data.value = await editingApi.deliverables(agencyId, waveUlid)
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

/** PL-7.3: "Review ads" for a job that was sent for review. */
function reviewLink(job: EditingDeliverableJob): { to: RouteLocationRaw; label: string } | null {
  if (!reviewable(job.state)) return null
  return {
    to: {
      name: 'waves.editing.review',
      params: { ulid: brandUlid, waveUlid, jobUlid: job.id },
    },
    label: t('app.editing.review.open'),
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
  <div v-if="editingOn" class="agency-page agency-page--snug" data-test="wave-deliverables-page">
    <AgencyPageHeader
      :title="
        data
          ? t('app.editing.deliverables.pageTitle', { wave: data.wave.name })
          : t('app.editing.deliverables.title')
      "
      :subtitle="t('app.editing.deliverables.agencySub')"
      title-test="wave-deliverables-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          :to="{ name: 'waves.editing', params: { ulid: brandUlid, waveUlid } }"
          class="agency-icon-square"
          :aria-label="t('app.editing.deliverables.back')"
          data-test="wave-deliverables-back"
        />
      </template>
    </AgencyPageHeader>

    <div class="mt-6">
      <v-skeleton-loader v-if="state === 'loading'" type="card" />
      <div
        v-else-if="state === 'error'"
        class="text-body-2"
        role="alert"
        data-test="wave-deliverables-error"
      >
        {{ t('app.editing.errors.load') }}
        <v-btn variant="text" size="small" class="text-none" @click="load">
          {{ t('app.editing.tryAgain') }}
        </v-btn>
      </div>
      <DeliverablesView
        v-else-if="data && agencyStore.currentAgencyId"
        :agency-id="agencyStore.currentAgencyId"
        :data="data"
        :job-link="reviewLink"
        :client-review="clientReviewOn || undefined"
      >
        <template v-if="clientReviewOn" #rail>
          <ClientBatchesRail
            :agency-id="agencyStore.currentAgencyId"
            :brand-id="brandUlid"
            :wave-id="waveUlid"
            :data="data"
            :can-send="canSend"
          />
        </template>
      </DeliverablesView>
    </div>
  </div>
</template>
