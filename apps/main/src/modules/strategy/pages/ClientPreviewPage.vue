<script setup lang="ts">
/**
 * PL-4.2 — "Preview as client": the same read-only views the portal draws (`@catalyst/client-view`), fed from the preview routes.
 * Any agency role may open it. It is marked as a preview on every screen, and it writes no seen record (the server's preview
 * routes never do). Behind the same four flags as the "Share with client" button; with fewer the address goes back to the wave.
 */
import type { WaveResource } from '@catalyst/api-client'
import { ClientWave, registerClientViewMessages, type WaveSelection } from '@catalyst/client-view'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import AgencyPageHeader from '@/modules/agency/components/AgencyPageHeader.vue'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { wavesApi } from '@/modules/waves/api/waves.api'
import { previewApi } from '../api/clientShare.api'
import { shareEntries } from '../clientShareLogic'
import { useStrategyContext } from '../composables/useStrategyContext'

const { t, locale, mergeLocaleMessage } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const { brandId, waveId, scope } = useStrategyContext()

const allowed = ref(false)
const wave = ref<WaveResource | null>(null)
const api = computed(() => (scope.value === null ? null : previewApi(scope.value)))
const selection = ref<WaveSelection>({
  section: (route.query['section'] as WaveSelection['section']) ?? null,
  market: (route.query['market'] as string | undefined) ?? null,
  creator: null,
  script: null,
})

// The package's own strings join this app's i18n here only, so no other page carries them.
const target = { global: { mergeLocaleMessage } }
async function loadStrings(): Promise<void> {
  await registerClientViewMessages(target, locale.value)
}
watch(locale, () => void loadStrings())

function backToStrategy(): void {
  void router.push({ name: 'strategy.index', params: { ulid: brandId, waveUlid: waveId } })
}

onMounted(async () => {
  if (shareEntries(authStore.user?.attributes.features).length === 0) {
    await router.replace({ name: 'waves.detail', params: { ulid: brandId, waveUlid: waveId } })
    return
  }
  await loadStrings()
  allowed.value = true
  const s = scope.value
  if (s !== null) {
    try {
      wave.value = (await wavesApi.show(s.agencyId, s.brandId, s.waveId)).data
    } catch {
      wave.value = null
    }
  }
})
</script>

<template>
  <div
    v-if="allowed && api"
    class="agency-page agency-page--snug client-preview"
    data-test="client-preview-page"
  >
    <AgencyPageHeader
      :title="t('app.clientShare.preview.title')"
      title-test="client-preview-heading"
    >
      <template #leading>
        <v-btn
          icon="mdi-arrow-left"
          variant="text"
          class="agency-icon-square"
          :aria-label="t('app.clientShare.preview.back')"
          data-test="client-preview-back"
          @click="backToStrategy"
        />
      </template>
      <template v-if="wave" #subtitle>
        {{ wave.relationships.brand.data.attributes.name }} · {{ wave.attributes.name }}
      </template>
    </AgencyPageHeader>
    <div class="client-preview__banner" role="note" data-test="client-preview-banner">
      <v-icon icon="mdi-eye-outline" size="18" aria-hidden="true" />
      <span>{{ t('app.clientShare.preview.banner') }}</span>
    </div>
    <div class="client-preview__frame" data-test="client-preview-frame">
      <ClientWave
        v-model="selection"
        :api="api"
        @home="backToStrategy"
        @unauthorized="backToStrategy"
      />
    </div>
  </div>
</template>

<style scoped>
.client-preview__banner {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  margin-bottom: 12px;
  border-radius: 8px;
  background: color-mix(in srgb, rgb(var(--v-theme-warning)) 14%, transparent);
  border: 1px solid rgb(var(--v-theme-warning));
  color: rgb(var(--v-theme-on-surface));
  font-size: 13px;
}
.client-preview__frame {
  border: 1px dashed rgb(var(--v-theme-on-surface-variant));
  border-radius: 10px;
  overflow: hidden;
  /* The frame must not touch what it holds: the breadcrumb row used to sit on the dashed line. */
  padding: 16px;
}
</style>
