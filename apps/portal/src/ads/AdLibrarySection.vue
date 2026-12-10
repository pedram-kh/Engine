<script setup lang="ts">
/**
 * PL-8 Session B (m, frame P10, RQ11) — "Library" under the Ads tab, below the batches: every ad the brand approved, ready for its media
 * team, with a wave filter (P10's market, creator and hook filters and "Download October" are left out: the read carries the wave
 * only; see the review's difference table). Play opens the ad in a dialog; Download shows only where a batch the ad was approved in
 * allows downloads (RQ8). The signed links are set by script and never written into the page.
 */
import { SignedThumb, clearMediaSrc, setMediaSrc } from '@catalyst/client-view/player'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { adsApi, type AdLibraryItem } from '@/api/adsApi'
import { clipLength } from '@/ads/adFormat'
import { adsErrorKey, openDownload } from '@/ads/portalPlayerApi'

const { t } = useI18n()
const items = ref<AdLibraryItem[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const wave = ref<string>('')
const playing = ref<AdLibraryItem | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const failure = ref<string | null>(null)

const waves = computed(() =>
  [...new Set(items.value.map((i) => i.wave.name ?? ''))].filter((w) => w !== ''),
)
const shown = computed(() =>
  wave.value === '' ? items.value : items.value.filter((i) => i.wave.name === wave.value),
)
const waveItems = computed(() => [
  { title: t('ads.library.allWaves'), value: '' },
  ...waves.value.map((w) => ({ title: w, value: w })),
])

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    items.value = (await adsApi.library()).items
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

async function play(i: AdLibraryItem): Promise<void> {
  failure.value = null
  playing.value = i
  try {
    const link = await adsApi.libraryPlay(i.id)
    await nextTick()
    if (video.value !== null && playing.value?.id === i.id) setMediaSrc(video.value, link.url)
  } catch (e) {
    failure.value = adsErrorKey(e)
  }
}
function stop(): void {
  if (video.value !== null) clearMediaSrc(video.value)
  playing.value = null
}
async function download(i: AdLibraryItem): Promise<void> {
  failure.value = null
  try {
    openDownload((await adsApi.libraryDownload(i.id)).url)
  } catch (e) {
    failure.value = adsErrorKey(e)
  }
}

onMounted(load)
</script>

<template>
  <section class="adlib" data-test="ads-library">
    <div class="adlib__head">
      <div>
        <h2 class="adlib__title">{{ t('ads.library.title') }}</h2>
        <p class="adlib__sub">{{ t('ads.library.sub') }}</p>
      </div>
      <v-select
        v-if="waves.length > 1"
        v-model="wave"
        :items="waveItems"
        :label="t('ads.library.wave')"
        density="compact"
        variant="outlined"
        hide-details
        class="adlib__filter"
        data-test="ads-library-wave"
      />
    </div>
    <v-skeleton-loader v-if="state === 'loading'" type="card@2" data-test="ads-library-loading" />
    <p v-else-if="state === 'error'" class="text-body-2" role="alert" data-test="ads-library-error">
      {{ t('ads.errors.generic') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('ads.retry')
      }}</v-btn>
    </p>
    <p v-else-if="items.length === 0" class="ads-empty text-body-2" data-test="ads-library-empty">
      {{ t('ads.library.empty') }}
    </p>
    <div v-else class="adlib__grid">
      <article
        v-for="i in shown"
        :key="i.id"
        class="ads-card adlib__card"
        :data-test="`ads-library-item-${i.id}`"
      >
        <button
          type="button"
          class="adlib__pic"
          :aria-label="t('ads.play', { ad: i.label })"
          @click="play(i)"
        >
          <SignedThumb :url="i.thumbnail_url" :label="i.label" />
          <span class="adlib__play" aria-hidden="true"><v-icon icon="mdi-play" size="20" /></span>
          <span v-if="clipLength(i.version.duration_ms)" class="adlib__len">{{
            clipLength(i.version.duration_ms)
          }}</span>
        </button>
        <div class="adlib__body">
          <p class="adlib__label">
            {{ t('ads.labelVersion', { ad: i.label, n: i.version.number ?? 1 }) }}
          </p>
          <p class="adlib__meta">
            <span
              >{{ i.creator.name ?? t('ads.creatorGone')
              }}<template v-if="i.wave.name"> · {{ i.wave.name }}</template></span
            >
            <v-btn
              v-for="d in i.downloadable ? [i] : []"
              :key="d.id"
              icon="mdi-download"
              size="x-small"
              variant="text"
              :aria-label="t('ads.download', { ad: i.label })"
              :data-test="`ads-library-download-${i.id}`"
              @click="download(i)"
            />
          </p>
          <span class="ads-pill ads-pill--ok">{{ t('ads.decision.approved') }}</span>
        </div>
      </article>
    </div>
    <p
      v-if="failure"
      class="text-error text-body-2 mt-2"
      role="alert"
      data-test="ads-library-failure"
    >
      {{ t(failure) }}
    </p>

    <v-dialog
      :model-value="playing !== null"
      max-width="420"
      @update:model-value="(v: boolean) => !v && stop()"
    >
      <v-card v-if="playing" data-test="ads-library-player">
        <v-card-title class="text-subtitle-1 pa-3">{{ playing.label }}</v-card-title>
        <video ref="video" class="adlib__video" controls playsinline preload="metadata" />
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" class="text-none" @click="stop">{{ t('ads.close') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.adlib {
  margin-top: 40px;
}
.adlib__head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 16px;
}
.adlib__title {
  font-size: 22px;
  font-weight: 500;
  margin: 0;
}
.adlib__sub {
  margin: 2px 0 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.adlib__filter {
  max-width: 220px;
}
.adlib__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 14px;
}
.adlib__pic {
  position: relative;
  display: block;
  width: 100%;
  border: 0;
  padding: 0;
  background: #000;
  cursor: pointer;
}
.adlib__play {
  position: absolute;
  inset: 50% auto auto 50%;
  transform: translate(-50%, -50%);
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: rgba(0, 0, 0, 0.55);
  color: #fff;
}
.adlib__len {
  position: absolute;
  right: 6px;
  bottom: 6px;
  padding: 1px 5px;
  border-radius: 4px;
  background: rgba(0, 0, 0, 0.7);
  color: #fff;
  font-size: 11px;
}
.adlib__body {
  padding: 8px 10px 10px;
}
.adlib__label {
  margin: 0;
  font-size: 13px;
  font-weight: 500;
}
.adlib__meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin: 2px 0 6px;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.adlib__video {
  display: block;
  width: 100%;
  max-height: 70vh;
  background: #000;
}
@media (max-width: 760px) {
  .adlib__head {
    flex-direction: column;
    align-items: stretch;
  }
  .adlib__grid {
    grid-template-columns: repeat(2, 1fr);
  }
}
</style>
