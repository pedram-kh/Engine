<script setup lang="ts">
/**
 * PL-8 Session B (m, frame P10, RQ11) — the Library tab of Ads: every ad the brand approved, ready for its media team (P10's market and
 * hook filters and "Download October" are left out; see the review's difference table). Play opens the ad in a dialog; Download shows
 * only where a batch the ad was approved in allows downloads (RQ8). The signed links are set by script and never written into the page.
 *
 * Walk ruling R.6.16 (F16, 2026-12-12): grouped wave, then creator, then hooks A, B, C (the server's order); small tiles, so one
 * creator's ads fit in a row; a card says "Hook A · V1" only; a count and two filters on top; "Download all" per creator and per wave
 * for the ads that may be downloaded, and a plain sentence where downloads are off.
 *
 * PL-8X walk ruling R.X.8 (B), the same folding as the agency's library: a wave folds (the newest open, the others closed with their
 * count), its creators stand side by side, and a wave with one creator has one "Download all".
 */
import { SignedThumb, clearMediaSrc, setMediaSrc } from '@catalyst/client-view/player'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { adsApi, type AdLibraryItem } from '@/api/adsApi'
import { clipLength } from '@/ads/adFormat'
import { adsErrorKey, openDownload } from '@/ads/portalPlayerApi'
import { useDownloadQueue } from '@/ads/useDownloadQueue'

const { t } = useI18n()
const items = ref<AdLibraryItem[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const wave = ref<string>('')
const creator = ref<string>('')
const playing = ref<AdLibraryItem | null>(null)
const video = ref<HTMLVideoElement | null>(null)
const failure = ref<string | null>(null)
const {
  progress,
  running,
  failure: queueFailure,
  finished,
  run,
} = useDownloadQueue((id) => adsApi.libraryDownload(id))

interface Group {
  id: string
  name: string
  items: AdLibraryItem[]
}
function nameOf(i: AdLibraryItem): string {
  return i.creator.name ?? t('ads.creatorGone')
}
function groupBy(
  list: readonly AdLibraryItem[],
  of: (i: AdLibraryItem) => { id: string; name: string },
): Group[] {
  const out = new Map<string, Group>()
  for (const i of list) {
    const g = of(i)
    const found = out.get(g.id)
    if (found === undefined) out.set(g.id, { ...g, items: [i] })
    else found.items.push(i)
  }
  return [...out.values()]
}

const waves = computed(() =>
  groupBy(items.value, (i) => ({ id: i.wave.id, name: i.wave.name ?? '' })),
)
const creators = computed(() =>
  [...new Set(items.value.map(nameOf))].sort((a, b) => a.localeCompare(b)),
)
const shown = computed(() =>
  items.value.filter(
    (i) =>
      (wave.value === '' || i.wave.id === wave.value) &&
      (creator.value === '' || nameOf(i) === creator.value),
  ),
)
const tree = computed(() =>
  groupBy(shown.value, (i) => ({ id: i.wave.id, name: i.wave.name ?? '' })).map((w) => ({
    ...w,
    ready: w.items.filter((i) => i.downloadable),
    creators: groupBy(w.items, (i) => ({ id: i.creator.id, name: nameOf(i) })).map((c) => ({
      ...c,
      ready: c.items.filter((i) => i.downloadable),
    })),
  })),
)
/** R.X.8: the newest wave (the server's first) starts open, the others closed; a press changes one and only that one. */
const folded = ref<Record<string, boolean>>({})
function isOpen(id: string): boolean {
  return folded.value[id] === undefined ? tree.value[0]?.id === id : !folded.value[id]
}
function toggle(id: string): void {
  folded.value = { ...folded.value, [id]: isOpen(id) }
}
const waveItems = computed(() => [
  { title: t('ads.library.allWaves'), value: '' },
  ...waves.value.map((w) => ({ title: w.name, value: w.id })),
])
const creatorItems = computed(() => [
  { title: t('ads.library.allCreators'), value: '' },
  ...creators.value.map((c) => ({ title: c, value: c })),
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
function downloadAll(key: string, list: readonly AdLibraryItem[]): void {
  failure.value = null
  void run(
    list.map((i) => i.id),
    key,
  )
}
/** The progress line of the group whose button was pressed. */
function lineOf(key: string): string | null {
  const p = progress.value
  if (p === null || p.key !== key) return null
  return finished.value
    ? t('ads.sent.downloaded', { count: p.total }, p.total)
    : t('ads.sent.downloading', { n: p.done + 1, total: p.total })
}

onMounted(load)
</script>

<template>
  <section class="adlib" data-test="ads-library">
    <div class="adlib__head">
      <p class="adlib__sub">
        {{ t('ads.library.sub') }}
        <span v-if="state === 'ready' && items.length > 0" data-test="ads-library-count"
          >· {{ t('ads.library.count', { count: shown.length }, shown.length) }}</span
        >
      </p>
      <div v-if="state === 'ready' && items.length > 0" class="adlib__filters">
        <v-select
          v-model="wave"
          :items="waveItems"
          :label="t('ads.library.wave')"
          density="compact"
          variant="outlined"
          hide-details
          class="adlib__filter"
          data-test="ads-library-wave"
        />
        <v-select
          v-model="creator"
          :items="creatorItems"
          :label="t('ads.details.creator')"
          density="compact"
          variant="outlined"
          hide-details
          class="adlib__filter"
          data-test="ads-library-creator"
        />
      </div>
    </div>
    <p
      v-if="failure ?? queueFailure"
      class="text-error text-body-2"
      role="alert"
      data-test="ads-library-failure"
    >
      {{ t(failure ?? queueFailure ?? '') }}
    </p>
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
    <p v-else-if="tree.length === 0" class="ads-empty text-body-2" data-test="ads-library-none">
      {{ t('ads.library.noMatch') }}
    </p>
    <template v-else>
      <section
        v-for="w in tree"
        :key="w.id"
        class="adlib__wave"
        :data-test="`ads-library-wave-${w.id}`"
      >
        <div class="adlib__grouphead">
          <h2 class="adlib__h2">
            <button
              type="button"
              class="adlib__fold"
              :aria-expanded="isOpen(w.id)"
              :aria-controls="`adlib-wave-${w.id}`"
              :data-test="`ads-library-fold-${w.id}`"
              @click="toggle(w.id)"
            >
              <v-icon :icon="isOpen(w.id) ? 'mdi-chevron-down' : 'mdi-chevron-right'" size="20" />
              <span>{{ w.name }}</span>
              <span class="adlib__n">{{
                t('ads.library.count', { count: w.items.length }, w.items.length)
              }}</span>
            </button>
          </h2>
          <v-btn
            v-if="w.ready.length > 0"
            size="small"
            variant="outlined"
            class="text-none"
            prepend-icon="mdi-download"
            :disabled="running"
            :aria-label="`${t('ads.library.downloadAll', { n: w.ready.length })}: ${w.name}`"
            :data-test="`ads-library-all-wave-${w.id}`"
            @click="downloadAll(`wave-${w.id}`, w.ready)"
            >{{ t('ads.library.downloadAll', { n: w.ready.length }) }}</v-btn
          >
        </div>
        <p
          v-if="w.ready.length === 0"
          class="adlib__line"
          :data-test="`ads-library-off-wave-${w.id}`"
        >
          {{ t('ads.library.downloadsOff') }}
        </p>
        <p v-if="lineOf(`wave-${w.id}`)" class="adlib__line" role="status">
          {{ lineOf(`wave-${w.id}`) }}
        </p>
        <div v-if="isOpen(w.id)" :id="`adlib-wave-${w.id}`" class="adlib__creators">
          <div v-for="c in w.creators" :key="c.id" class="adlib__creator">
            <div class="adlib__grouphead">
              <h3 class="adlib__h3">{{ c.name }}</h3>
              <v-btn
                v-if="c.ready.length > 0 && w.creators.length > 1"
                size="small"
                variant="text"
                class="text-none"
                prepend-icon="mdi-download"
                :disabled="running"
                :aria-label="`${t('ads.library.downloadAll', { n: c.ready.length })}: ${c.name}`"
                :data-test="`ads-library-all-creator-${c.id}`"
                @click="downloadAll(`creator-${c.id}`, c.ready)"
                >{{ t('ads.library.downloadAll', { n: c.ready.length }) }}</v-btn
              >
            </div>
            <p
              v-if="w.ready.length > 0 && c.ready.length === 0"
              class="adlib__line"
              :data-test="`ads-library-off-creator-${c.id}`"
            >
              {{ t('ads.library.downloadsOff') }}
            </p>
            <p v-if="lineOf(`creator-${c.id}`)" class="adlib__line" role="status">
              {{ lineOf(`creator-${c.id}`) }}
            </p>
            <div class="adlib__grid">
              <article
                v-for="i in c.items"
                :key="i.id"
                class="ads-card"
                :data-test="`ads-library-item-${i.id}`"
              >
                <button
                  type="button"
                  class="adlib__pic"
                  :aria-label="t('ads.play', { ad: i.label })"
                  @click="play(i)"
                >
                  <SignedThumb :url="i.thumbnail_url" :label="i.label" />
                  <span class="adlib__play" aria-hidden="true"
                    ><v-icon icon="mdi-play" size="16"
                  /></span>
                  <span v-if="clipLength(i.version.duration_ms)" class="adlib__len">{{
                    clipLength(i.version.duration_ms)
                  }}</span>
                </button>
                <div class="adlib__body">
                  <p class="adlib__label">
                    {{ t('ads.labelVersion', { ad: i.label, n: i.version.number ?? 1 }) }}
                  </p>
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
                </div>
              </article>
            </div>
          </div>
        </div>
      </section>
    </template>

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
.adlib__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 16px;
  margin-bottom: 16px;
}
.adlib__sub {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.adlib__filters {
  display: flex;
  gap: 12px;
}
.adlib__filter {
  width: 200px;
}
.adlib__wave + .adlib__wave {
  margin-top: 28px;
}
.adlib__fold {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 8px;
  padding: 4px 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
}
.adlib__n {
  font-size: 12px;
  font-weight: 400;
  color: rgb(var(--v-theme-on-surface-variant));
}
/* R.X.8: the creators of a wave side by side, each as wide as its own ads. */
.adlib__creators {
  display: flex;
  flex-wrap: wrap;
  gap: 14px 32px;
  margin-top: 10px;
}
.adlib__creator {
  max-width: 100%;
}
.adlib__grouphead {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  min-height: 32px;
}
.adlib__h2 {
  margin: 0;
  font-size: 18px;
  font-weight: 500;
}
.adlib__h3 {
  margin: 0;
  font-size: 14px;
  font-weight: 500;
}
.adlib__line {
  margin: 2px 0 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.adlib__grid {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 6px;
}
.adlib__grid > .ads-card {
  flex: none;
  width: 124px;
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
  width: 26px;
  height: 26px;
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
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 2px;
  min-height: 32px;
  padding: 2px 2px 2px 8px;
}
.adlib__label {
  margin: 0;
  font-size: 12px;
  font-weight: 500;
}
.adlib__video {
  display: block;
  width: 100%;
  max-height: 70vh;
  background: #000;
}
@media (max-width: 760px) {
  .adlib__filters {
    width: 100%;
  }
  .adlib__filter {
    width: auto;
    flex: 1 1 0;
    min-width: 0;
  }
  .adlib__creator {
    width: 100%;
  }
  .adlib__grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
  }
  .adlib__grid > .ads-card {
    width: auto;
  }
}
</style>
