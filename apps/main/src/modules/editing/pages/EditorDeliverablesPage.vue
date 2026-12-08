<script setup lang="ts">
/**
 * PL-7.2 (Q21) — the editor's "Deliverables": the waves the editor holds a job in, and the chosen wave's deliverables, read only
 * (frame 05 where it applies, through `DeliverablesView`). The waves come from the editor's own jobs; the server refuses a wave the
 * editor holds no job in. Walk fix B3 (Pedram's ruling 2026-12-08): the answer holds only the editor's own jobs; the "This wave" card
 * shows the wave's totals by state (numbers only).
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import type { EditingDeliverables } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import DeliverablesView from '@/modules/editing/components/DeliverablesView.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import '@/modules/editing/editing.css'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const agencyStore = useAgencyStore()

const waves = ref<Array<{ id: string; name: string; brand: string | null }>>([])
const data = ref<EditingDeliverables | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'none'>('loading')
const waveState = ref<'loading' | 'ready' | 'error'>('loading')

const chosen = computed(() => {
  const q = typeof route.query.wave === 'string' ? route.query.wave : null
  return waves.value.find((w) => w.id === q)?.id ?? waves.value[0]?.id ?? null
})
const waveItems = computed(() =>
  waves.value.map((w) => ({ value: w.id, title: [w.brand, w.name].filter(Boolean).join(' · ') })),
)

async function loadWaves(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    const rows = await editingApi.jobs(agencyId, 'mine')
    const seen = new Map<string, { id: string; name: string; brand: string | null }>()
    for (const r of rows) {
      if (r.wave !== null && !seen.has(r.wave.id)) {
        seen.set(r.wave.id, { id: r.wave.id, name: r.wave.name, brand: r.brand?.name ?? null })
      }
    }
    waves.value = [...seen.values()]
    state.value = waves.value.length === 0 ? 'none' : 'ready'
  } catch {
    state.value = 'error'
  }
}

async function loadWave(id: string | null): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || id === null) return
  waveState.value = 'loading'
  try {
    data.value = await editingApi.deliverables(agencyId, id)
    waveState.value = 'ready'
  } catch {
    waveState.value = 'error'
  }
}

function choose(id: string | null): void {
  if (id !== null) void router.replace({ query: { ...route.query, wave: id } })
}

watch(chosen, (id) => void loadWave(id))
onMounted(loadWaves)
</script>

<template>
  <div class="editor-dl" data-test="editor-deliverables-page">
    <header class="editor-dl__head">
      <div>
        <h1 class="editor-dl__title">{{ t('app.editing.deliverables.title') }}</h1>
        <p class="editor-dl__sub editing-text-secondary">
          {{ t('app.editing.deliverables.editorSub') }}
        </p>
      </div>
      <v-select
        v-if="waves.length > 1"
        :model-value="chosen"
        :items="waveItems"
        :label="t('app.editing.deliverables.wave')"
        density="compact"
        variant="outlined"
        hide-details
        class="editor-dl__wave"
        data-test="editor-deliverables-wave"
        @update:model-value="choose"
      />
    </header>

    <div v-if="state === 'loading'" data-test="editor-deliverables-loading">
      <v-skeleton-loader type="card" />
    </div>
    <p v-else-if="state === 'error'" role="alert" class="text-body-2">
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="loadWaves">
        {{ t('app.editing.tryAgain') }}
      </v-btn>
    </p>
    <p
      v-else-if="state === 'none'"
      class="pa-6 text-body-2 text-medium-emphasis editing-surface mb-0"
      data-test="editor-deliverables-none"
    >
      {{ t('app.editing.deliverables.noWaves') }}
    </p>
    <template v-else>
      <h2
        v-if="data && waveState === 'ready'"
        class="editor-dl__wavename"
        data-test="editor-deliverables-wavename"
      >
        {{ waveItems.find((w) => w.value === chosen)?.title ?? data.wave.name }}
      </h2>
      <div v-if="waveState === 'loading'"><v-skeleton-loader type="card" /></div>
      <p v-else-if="waveState === 'error'" role="alert" class="text-body-2">
        {{ t('app.editing.errors.load') }}
        <v-btn variant="text" size="small" class="text-none" @click="loadWave(chosen)">
          {{ t('app.editing.tryAgain') }}
        </v-btn>
      </p>
      <DeliverablesView
        v-else-if="data && agencyStore.currentAgencyId"
        :agency-id="agencyStore.currentAgencyId"
        :data="data"
      />
    </template>
  </div>
</template>

<style scoped>
.editor-dl {
  display: flex;
  flex-direction: column;
  gap: 20px;
}
.editor-dl__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}
.editor-dl__title {
  margin: 0 0 4px;
  font-size: 26px;
  font-weight: 500;
  line-height: 32px;
}
.editor-dl__sub {
  margin: 0;
  font-size: 14px;
  line-height: 20px;
}
.editor-dl__wave {
  max-width: 320px;
  min-width: 220px;
}
.editor-dl__wavename {
  margin: 0;
  font-size: 18px;
  font-weight: 600;
  line-height: 24px;
}
</style>
