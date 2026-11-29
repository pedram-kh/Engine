<script setup lang="ts">
/**
 * PL-3.3 — the "Start from" block of the New wave dialog (frame 13:4000): Start fresh, or Copy from a previous wave of this brand.
 *
 * Choosing a wave reads `copy-preview` and shows what would come across, counted for the markets the new wave has (matched by short
 * code, as the server does), a tick box for the concepts, and one sentence on what is never copied. The frame also had a tick per
 * part and a Creators line; the agreed behaviour is all-or-nothing for the strategy and never the creators, so those are lines, not boxes.
 *
 * The dialog draws this block only while strategy is on (a zero-or-one list in the dialog), so a flag-off dialog has no node of it.
 */
import type { WaveCopyPreview, WaveResource } from '@catalyst/api-client'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi } from '@/modules/strategy/api/strategy.api'
import { wavesApi } from '../api/waves.api'

export interface CopyChoice {
  /** The source wave's ulid, or null for "Start fresh". */
  wave: string | null
  concepts: boolean
}

const props = defineProps<{
  agencyId: string
  brandId: string
  /** The short codes of the markets the new wave is being created with. */
  codes: string[]
  menuProps: Record<string, unknown>
}>()

const choice = defineModel<CopyChoice>({ required: true })

const { t } = useI18n()

const mode = ref<'fresh' | 'copy'>('fresh')
const waves = ref<WaveResource[]>([])
const loadingWaves = ref(true)
const preview = ref<WaveCopyPreview | null>(null)
const previewFailed = ref(false)
const loadingPreview = ref(false)
let seq = 0

const items = computed(() => waves.value.map((w) => ({ value: w.id, title: w.attributes.name })))

async function loadWaves(): Promise<void> {
  try {
    waves.value = (await wavesApi.list(props.agencyId, props.brandId, { per_page: 50 })).data
  } catch {
    waves.value = []
  } finally {
    loadingWaves.value = false
  }
}

async function loadPreview(id: string): Promise<void> {
  const mine = ++seq
  loadingPreview.value = true
  previewFailed.value = false
  preview.value = null
  try {
    const res = await strategyApi.copyPreview({
      agencyId: props.agencyId,
      brandId: props.brandId,
      waveId: id,
    })
    if (mine === seq) preview.value = res.data
  } catch {
    if (mine === seq) previewFailed.value = true
  } finally {
    if (mine === seq) loadingPreview.value = false
  }
}

watch(mode, (m) => {
  if (m === 'fresh') {
    seq++
    preview.value = null
    choice.value = { wave: null, concepts: false }
  } else if (choice.value.wave !== null) {
    void loadPreview(choice.value.wave)
  }
})

function pick(id: string | null): void {
  choice.value = { wave: id, concepts: false }
  if (id === null) {
    preview.value = null
    return
  }
  void loadPreview(id)
}

// The counts are for the markets the new wave has: a source market with no match by code brings nothing.
const matched = computed(() =>
  (preview.value?.markets ?? []).filter((m) => props.codes.includes(m.code)),
)
const sum = (k: 'personas' | 'cells' | 'concepts' | 'images'): number =>
  matched.value.reduce((n, m) => n + m[k], 0)
const personaDetail = computed(() =>
  matched.value
    .filter((m) => m.personas > 0)
    .map((m) => `${m.code}: ${m.personas}`)
    .join(' · '),
)

onMounted(loadWaves)

// Own radio buttons in the template, not v-radio-group: a Vuetify checkbox inside a selection group joins the group's
// model, and the concepts tick inside the Copy card would have switched the choice back to Start fresh.
</script>

<template>
  <div class="copy" data-test="wave-copy">
    <div class="copy__label">{{ t('app.waves.copy.startFrom') }}</div>
    <div
      class="copy__group"
      role="radiogroup"
      :aria-label="t('app.waves.copy.startFrom')"
      data-test="wave-copy-mode"
    >
      <div class="copy__card" :class="{ 'copy__card--on': mode === 'copy' }">
        <div class="copy__head">
          <button
            type="button"
            class="copy__radio"
            role="radio"
            :aria-checked="mode === 'copy'"
            data-test="wave-copy-choice-copy"
            @click="mode = 'copy'"
          >
            <v-icon
              :icon="mode === 'copy' ? 'mdi-radiobox-marked' : 'mdi-radiobox-blank'"
              :color="mode === 'copy' ? 'primary' : undefined"
              aria-hidden="true"
            />
            <span class="copy__titles">
              <span class="copy__title">{{ t('app.waves.copy.copy.title') }}</span>
              <span class="copy__hint">{{ t('app.waves.copy.copy.hint') }}</span>
            </span>
          </button>
          <template v-if="mode === 'copy'">
            <p
              v-if="!loadingWaves && items.length === 0"
              class="copy__hint"
              data-test="wave-copy-none"
            >
              {{ t('app.waves.copy.noWaves') }}
            </p>
            <v-select
              v-else
              class="copy__select"
              :model-value="choice.wave"
              :items="items"
              item-title="title"
              item-value="value"
              :label="t('app.waves.copy.wave')"
              :loading="loadingWaves"
              variant="outlined"
              density="compact"
              hide-details
              :menu-props="menuProps"
              data-test="wave-copy-wave"
              @update:model-value="pick"
            />
          </template>
        </div>
        <div v-if="mode === 'copy'" class="copy__body">
          <v-skeleton-loader
            v-if="loadingPreview"
            type="list-item@3"
            data-test="wave-copy-loading"
          />
          <v-alert
            v-else-if="previewFailed"
            type="error"
            variant="tonal"
            density="compact"
            data-test="wave-copy-failed"
          >
            {{ t('app.waves.copy.previewFailed') }}
          </v-alert>
          <ul v-else-if="preview" class="copy__lines" data-test="wave-copy-preview">
            <li data-test="wave-copy-markets">
              <v-icon icon="mdi-check" size="16" aria-hidden="true" />
              <span class="copy__name">{{ t('app.waves.copy.line.markets') }}</span>
              <span class="copy__hint">
                {{ t('app.waves.copy.matched', { matched: matched.length, total: codes.length }) }}
              </span>
            </li>
            <li data-test="wave-copy-usps">
              <v-icon icon="mdi-check" size="16" aria-hidden="true" />
              <span class="copy__name">{{ t('app.waves.copy.line.usps') }}</span>
              <span class="copy__hint">{{ preview.usps }}</span>
            </li>
            <li data-test="wave-copy-personas">
              <v-icon icon="mdi-check" size="16" aria-hidden="true" />
              <span class="copy__name">{{ t('app.waves.copy.line.personas') }}</span>
              <span class="copy__hint">
                {{ sum('personas') }}{{ personaDetail === '' ? '' : ` · ${personaDetail}` }}
              </span>
            </li>
            <li data-test="wave-copy-cells">
              <v-icon icon="mdi-check" size="16" aria-hidden="true" />
              <span class="copy__name">{{ t('app.waves.copy.line.cells') }}</span>
              <span class="copy__hint">{{ sum('cells') }}</span>
            </li>
            <li>
              <v-checkbox
                :model-value="choice.concepts"
                color="primary"
                density="compact"
                hide-details
                data-test="wave-copy-concepts"
                @update:model-value="
                  (v: boolean | null) => (choice = { wave: choice.wave, concepts: v === true })
                "
              >
                <template #label>
                  <span class="copy__name">{{ t('app.waves.copy.line.concepts') }}</span>
                  <span class="copy__hint ms-2">
                    {{
                      t('app.waves.copy.conceptsCount', {
                        concepts: sum('concepts'),
                        images: sum('images'),
                      })
                    }}
                  </span>
                </template>
              </v-checkbox>
            </li>
          </ul>
          <p v-if="preview" class="copy__never" data-test="wave-copy-never">
            {{ t('app.waves.copy.never') }}
          </p>
        </div>
      </div>
      <div class="copy__card" :class="{ 'copy__card--on': mode === 'fresh' }">
        <button
          type="button"
          class="copy__radio"
          role="radio"
          :aria-checked="mode === 'fresh'"
          data-test="wave-copy-choice-fresh"
          @click="mode = 'fresh'"
        >
          <v-icon
            :icon="mode === 'fresh' ? 'mdi-radiobox-marked' : 'mdi-radiobox-blank'"
            :color="mode === 'fresh' ? 'primary' : undefined"
            aria-hidden="true"
          />
          <span class="copy__titles">
            <span class="copy__title">{{ t('app.waves.copy.fresh.title') }}</span>
            <span class="copy__hint">{{ t('app.waves.copy.fresh.hint') }}</span>
          </span>
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* Frame 13:4000, "Start from": a 12 / 500 muted label, two option cards (10 radius, 16 padding, 1px border), the chosen one with a
   1.5px primary border and a faint primary wash. Colours are the app's theme tokens. */
.copy__label {
  margin-bottom: 6px;
  font-size: 12px;
  font-weight: 500;
  color: rgb(var(--v-theme-on-surface-variant));
}
.copy__group {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.copy__radio {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  text-align: start;
  background: none;
  border: 0;
  padding: 0;
  cursor: pointer;
  color: inherit;
  font: inherit;
}
.copy__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.copy__head .copy__radio {
  flex: 1 1 220px;
  width: auto;
}
.copy__select {
  flex: 0 1 240px;
  min-width: 160px;
}
.copy__card {
  padding: 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
}
.copy__card--on {
  border: 1.5px solid rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.05);
}
.copy__titles {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.copy__title {
  font-size: 14px;
  font-weight: 600;
}
.copy__hint {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.copy__body {
  display: flex;
  flex-direction: column;
  gap: 14px;
  padding-inline-start: 30px;
  padding-block-start: 14px;
}
.copy__lines {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.copy__lines li {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  font-size: 13px;
}
.copy__lines :deep(.v-icon) {
  color: rgb(var(--v-theme-primary));
}
.copy__name {
  font-weight: 500;
}
.copy__never {
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
