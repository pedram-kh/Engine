<script setup lang="ts">
/**
 * PL-8 Stage 2 Session B (2d) — the brand's "Ad library" tab, agency side: every ad the brand approved (a submitted client decision
 * that approved it; R.5.14: an approved ad stays here even if it was retired later), by wave and creator, newest first. Play for the
 * team; Download for admin and manager ALWAYS (RQ8: the batch's switch limits client people only, so `downloadable` is not read
 * here; the API refuses staff: 404). Links are asked for when needed, never stored,
 * and never put in the page's markup (`setMediaSrc`, `SignedThumb`).
 *
 * Walk ruling R.6.16 (F16, 2026-12-12): grouped wave, then creator, then hooks A, B, C (the server's order); one creator's ads fit in a
 * row at 1600; a card says "Hook A · V1" only; the count and the two filters on top; "Download all" per creator and per wave, one file
 * after another with a progress line.
 *
 * PL-8X walk ruling R.X.8 (B): a wave is a section that folds (the newest open, the others closed with their count), its creators stand
 * side by side, and a wave with one creator has one "Download all".
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { clearMediaSrc, setMediaSrc, SignedThumb } from '@catalyst/client-view/player'

import {
  clientReviewApi,
  type ClientLibrary,
  type ClientLibraryItem,
} from '@/modules/editing/api/clientReview.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { downloadOneByOne, followLink } from '@/modules/editing/jobView'
import '@/modules/editing/editing.css'

const props = defineProps<{ agencyId: string; brandId: string; canDownload: boolean }>()

const { t } = useI18n()

const lib = ref<ClientLibrary | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const wave = ref<string | null>(null)
const creator = ref<string | null>(null)
/** The waves seen in the unfiltered list, so the filter keeps every choice while one is picked. */
const waves = ref<Array<{ id: string; name: string }>>([])
/** "Download all": which group, how far, and whether it stopped early. */
const queue = ref<{ key: string; done: number; total: number; stopped: boolean } | null>(null)
const busy = ref<string | null>(null)
const failure = ref<string | null>(null)
const playing = ref<ClientLibraryItem | null>(null)
const video = ref<HTMLVideoElement | null>(null)

async function load(): Promise<void> {
  state.value = 'loading'
  try {
    lib.value = await clientReviewApi.library(
      props.agencyId,
      props.brandId,
      wave.value ?? undefined,
    )
    if (wave.value === null) {
      const seen = new Map<string, string>()
      for (const i of lib.value.items) seen.set(i.wave.id, i.wave.name)
      waves.value = [...seen].map(([id, name]) => ({ id, name }))
    }
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

interface WaveGroup {
  id: string
  name: string
  items: ClientLibraryItem[]
  creators: Array<{ id: string; name: string; items: ClientLibraryItem[] }>
}
function nameOf(i: ClientLibraryItem): string {
  return i.creator.name ?? t('app.editing.creatorGone')
}
/** The creators of the waves shown, by name (one person can be in several waves). */
const creators = computed(() =>
  [...new Set((lib.value?.items ?? []).map(nameOf))].sort((a, b) => a.localeCompare(b)),
)
const shown = computed(() =>
  (lib.value?.items ?? []).filter((i) => creator.value === null || nameOf(i) === creator.value),
)
const grouped = computed<WaveGroup[]>(() => {
  const out: WaveGroup[] = []
  for (const i of shown.value) {
    let w = out.find((x) => x.id === i.wave.id)
    if (w === undefined)
      out.push((w = { id: i.wave.id, name: i.wave.name, items: [], creators: [] }))
    w.items.push(i)
    const c = w.creators.find((x) => x.id === i.creator.id)
    if (c === undefined) w.creators.push({ id: i.creator.id, name: nameOf(i), items: [i] })
    else c.items.push(i)
  }
  return out
})

/** R.X.8: each wave folds. The newest (the server's first) starts open, the others closed; a press changes one and only that one. */
const folded = ref<Record<string, boolean>>({})
function isOpen(id: string): boolean {
  return folded.value[id] === undefined ? grouped.value[0]?.id === id : !folded.value[id]
}
function toggle(id: string): void {
  folded.value = { ...folded.value, [id]: isOpen(id) }
}

/** One file after another; each link is asked for just before its own download. */
async function downloadAll(key: string, items: ClientLibraryItem[]): Promise<void> {
  if (busy.value !== null) return
  busy.value = key
  failure.value = null
  queue.value = { key, done: 0, total: items.length, stopped: false }
  const r = await downloadOneByOne(
    items,
    async (i) => (await clientReviewApi.libraryDownload(props.agencyId, i.id)).url,
    (done) => {
      if (queue.value !== null) queue.value = { ...queue.value, done }
    },
  )
  if (queue.value !== null) queue.value = { ...queue.value, done: r.done, stopped: r.failed }
  busy.value = null
}
function queueLine(q: { done: number; total: number; stopped: boolean }): string {
  return t(q.stopped ? 'app.editing.job.queueStopped' : 'app.editing.job.queueProgress', {
    done: q.done,
    total: q.total,
  })
}

function duration(ms: number | null): string {
  if (ms === null || ms <= 0) return ''
  const s = Math.round(ms / 1000)
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}

async function play(i: ClientLibraryItem): Promise<void> {
  busy.value = `play-${i.id}`
  failure.value = null
  try {
    const link = await clientReviewApi.libraryPlay(props.agencyId, i.id)
    playing.value = i
    await nextTick()
    if (video.value !== null) setMediaSrc(video.value, link.url)
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

function closePlayer(): void {
  if (video.value !== null) clearMediaSrc(video.value)
  playing.value = null
}

async function download(i: ClientLibraryItem): Promise<void> {
  busy.value = `dl-${i.id}`
  failure.value = null
  try {
    followLink((await clientReviewApi.libraryDownload(props.agencyId, i.id)).url)
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    busy.value = null
  }
}

watch(wave, () => {
  creator.value = null
  queue.value = null
  void load()
})
onMounted(load)
</script>

<template>
  <section class="adlib" data-test="brand-ad-library">
    <div class="adlib__head">
      <div>
        <h2 class="adlib__title">{{ t('app.editing.client.library.title') }}</h2>
        <p class="text-body-2 editing-text-secondary mb-0">
          {{ t('app.editing.client.library.sub') }}
        </p>
      </div>
      <div class="adlib__filters">
        <v-select
          v-model="wave"
          :items="[{ id: null, name: t('app.editing.client.library.allWaves') }, ...waves]"
          item-title="name"
          item-value="id"
          :label="t('app.editing.client.library.wave')"
          density="compact"
          variant="outlined"
          hide-details
          class="adlib__filter"
          data-test="brand-ad-library-wave"
        />
        <v-select
          v-model="creator"
          :items="[
            { id: null, name: t('app.editing.client.library.allCreators') },
            ...creators.map((name) => ({ id: name, name })),
          ]"
          item-title="name"
          item-value="id"
          :label="t('app.editing.client.library.creator')"
          density="compact"
          variant="outlined"
          hide-details
          class="adlib__filter"
          data-test="brand-ad-library-creator"
        />
      </div>
    </div>
    <p
      v-if="failure"
      class="text-error text-body-2"
      role="alert"
      data-test="brand-ad-library-failure"
    >
      {{ failure }}
    </p>

    <v-skeleton-loader
      v-if="state === 'loading'"
      type="card"
      data-test="brand-ad-library-loading"
    />
    <div
      v-else-if="state === 'error'"
      class="text-body-2"
      role="alert"
      data-test="brand-ad-library-error"
    >
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">{{
        t('app.editing.tryAgain')
      }}</v-btn>
    </div>
    <p
      v-else-if="grouped.length === 0"
      class="editing-surface pa-6 text-body-2 editing-text-secondary"
      data-test="brand-ad-library-empty"
    >
      {{ t('app.editing.client.library.empty') }}
    </p>
    <template v-else>
      <p class="text-caption editing-text-secondary" data-test="brand-ad-library-count">
        {{ t('app.editing.client.library.count', { count: shown.length }, shown.length) }}
      </p>
      <section
        v-for="w in grouped"
        :key="w.id"
        class="adlib__wave"
        :data-test="`brand-ad-library-wave-${w.id}`"
      >
        <div class="adlib__grouphead">
          <h3 class="adlib__h3">
            <button
              type="button"
              class="adlib__fold"
              :aria-expanded="isOpen(w.id)"
              :aria-controls="`adlib-wave-${w.id}`"
              :data-test="`brand-ad-library-fold-${w.id}`"
              @click="toggle(w.id)"
            >
              <v-icon :icon="isOpen(w.id) ? 'mdi-chevron-down' : 'mdi-chevron-right'" size="18" />
              {{ w.name }}
              <span class="adlib__n">{{
                t('app.editing.client.library.count', { count: w.items.length }, w.items.length)
              }}</span>
            </button>
          </h3>
          <v-btn
            v-if="canDownload"
            size="small"
            variant="outlined"
            class="text-none"
            prepend-icon="mdi-download"
            :loading="busy === `wave-${w.id}`"
            :disabled="busy !== null"
            :aria-label="`${t('app.editing.client.library.downloadAll', { n: w.items.length })}: ${w.name}`"
            :data-test="`brand-ad-library-all-wave-${w.id}`"
            @click="downloadAll(`wave-${w.id}`, w.items)"
            >{{ t('app.editing.client.library.downloadAll', { n: w.items.length }) }}</v-btn
          >
        </div>
        <p
          v-if="queue?.key === `wave-${w.id}`"
          class="adlib__queue"
          role="status"
          data-test="brand-ad-library-queue"
        >
          {{ queueLine(queue) }}
        </p>
        <div v-if="isOpen(w.id)" :id="`adlib-wave-${w.id}`" class="adlib__creators">
          <div v-for="c in w.creators" :key="c.id" class="adlib__creator">
            <div class="adlib__grouphead">
              <p class="adlib__who">{{ c.name }}</p>
              <!-- With one creator the wave's own button says the same (R.X.8). -->
              <v-btn
                v-if="canDownload && w.creators.length > 1"
                size="small"
                variant="text"
                class="text-none"
                prepend-icon="mdi-download"
                :loading="busy === `creator-${c.id}`"
                :disabled="busy !== null"
                :aria-label="`${t('app.editing.client.library.downloadAll', { n: c.items.length })}: ${c.name}`"
                :data-test="`brand-ad-library-all-creator-${c.id}`"
                @click="downloadAll(`creator-${c.id}`, c.items)"
                >{{ t('app.editing.client.library.downloadAll', { n: c.items.length }) }}</v-btn
              >
            </div>
            <p
              v-if="queue?.key === `creator-${c.id}`"
              class="adlib__queue"
              role="status"
              data-test="brand-ad-library-queue"
            >
              {{ queueLine(queue) }}
            </p>
            <div class="adlib__grid">
              <article
                v-for="i in c.items"
                :key="i.id"
                class="adlib__card editing-surface"
                :data-test="`brand-ad-library-item-${i.id}`"
              >
                <button
                  type="button"
                  class="adlib__thumb"
                  :aria-label="t('app.editing.client.library.play', { ad: i.label })"
                  :disabled="busy !== null"
                  :data-test="`brand-ad-library-play-${i.id}`"
                  @click="play(i)"
                >
                  <SignedThumb :url="i.thumbnail_url" />
                  <span class="adlib__playicon"><v-icon icon="mdi-play" size="18" /></span>
                  <span v-if="duration(i.version.duration_ms)" class="adlib__dur">{{
                    duration(i.version.duration_ms)
                  }}</span>
                </button>
                <div class="adlib__foot">
                  <p class="adlib__label">
                    {{
                      t('app.editing.client.library.label', { ad: i.label, n: i.version.number })
                    }}
                  </p>
                  <v-btn
                    v-if="canDownload"
                    size="x-small"
                    variant="text"
                    icon="mdi-download"
                    :aria-label="t('app.editing.client.library.download', { ad: i.label })"
                    :loading="busy === `dl-${i.id}`"
                    :disabled="busy !== null"
                    :data-test="`brand-ad-library-download-${i.id}`"
                    @click="download(i)"
                  />
                </div>
              </article>
            </div>
          </div>
        </div>
      </section>
    </template>

    <v-dialog :model-value="playing !== null" max-width="420" @update:model-value="closePlayer">
      <v-card v-if="playing" class="pa-4" data-test="brand-ad-library-player">
        <div class="d-flex align-center mb-2">
          <span class="font-weight-medium">{{
            t('app.editing.client.library.label', { ad: playing.label, n: playing.version.number })
          }}</span>
          <v-spacer />
          <v-btn
            icon="mdi-close"
            variant="text"
            size="small"
            :aria-label="t('app.editing.client.close')"
            @click="closePlayer"
          />
        </div>
        <video
          ref="video"
          class="adlib__video"
          controls
          playsinline
          autoplay
          data-test="brand-ad-library-video"
        />
      </v-card>
    </v-dialog>
  </section>
</template>

<style scoped>
.adlib__head {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 24px;
  align-items: flex-end;
  justify-content: space-between;
  margin-bottom: 16px;
}
.adlib__title {
  font-size: 18px;
  font-weight: 600;
  margin: 0;
}
.adlib__filter {
  max-width: 260px;
  min-width: 200px;
}
.adlib__wave + .adlib__wave {
  margin-top: 24px;
}
.adlib__h3 {
  font-size: 15px;
  font-weight: 600;
  margin: 0;
}
.adlib__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}
.adlib__grouphead {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  min-height: 32px;
}
.adlib__queue {
  margin: 4px 0;
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
}
.adlib__fold {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.adlib__n {
  font-size: 12px;
  font-weight: 400;
  color: rgb(var(--v-theme-text-tertiary));
}
/* R.X.8: the creators of a wave side by side, each as wide as its own ads. */
.adlib__creators {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 32px;
  margin-top: 8px;
}
.adlib__creator {
  max-width: 100%;
}
.adlib__who {
  font-size: 13px;
  font-weight: 600;
  margin: 0;
}
.adlib__grid {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 6px;
}
.adlib__card {
  flex: none;
  width: 124px;
  padding: 8px;
}
@media (max-width: 600px) {
  .adlib__creator {
    width: 100%;
  }
  .adlib__card {
    width: calc(50% - 5px);
  }
}
.adlib__thumb {
  position: relative;
  display: block;
  width: 100%;
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
}
.adlib__playicon {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 30px;
  height: 30px;
  transform: translate(-50%, -50%);
  border-radius: 50%;
  display: grid;
  place-items: center;
  background: rgba(var(--v-theme-background), 0.55);
  color: rgb(var(--v-theme-on-surface));
}
.adlib__dur {
  position: absolute;
  right: 6px;
  bottom: 6px;
  font-size: 11px;
  padding: 0 4px;
  border-radius: 4px;
  background: rgba(var(--v-theme-background), 0.75);
  color: rgb(var(--v-theme-on-surface));
}
.adlib__label {
  font-size: 12px;
  font-weight: 600;
  margin: 0;
}
.adlib__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 4px;
  min-height: 28px;
}
.adlib__video {
  width: 100%;
  max-height: 70vh;
  border-radius: 8px;
  background: rgb(var(--v-theme-background));
}
</style>
