<script setup lang="ts">
/**
 * PL-8 Stage 2 Session B (2d) — the brand's "Ad library" tab, agency side: every ad the brand approved (a submitted client decision
 * that approved it; R.5.14: an approved ad stays here even if it was retired later), by wave and creator, newest first. Play for the
 * team; Download for admin and manager ALWAYS (RQ8: the batch's switch limits client people only, so `downloadable` is not read
 * here; the API refuses staff: 404). Filter by wave. Links are asked for when needed, never stored,
 * and never put in the page's markup (`setMediaSrc`, `SignedThumb`).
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
import { followLink } from '@/modules/editing/jobView'
import '@/modules/editing/editing.css'

const props = defineProps<{ agencyId: string; brandId: string; canDownload: boolean }>()

const { t } = useI18n()

const lib = ref<ClientLibrary | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const wave = ref<string | null>(null)
/** The waves seen in the unfiltered list, so the filter keeps every choice while one is picked. */
const waves = ref<Array<{ id: string; name: string }>>([])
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
      for (const i of lib.value.items) if (i.wave.id !== undefined) seen.set(i.wave.id, i.wave.name)
      waves.value = [...seen].map(([id, name]) => ({ id, name }))
    }
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

interface WaveGroup {
  name: string
  creators: Array<{ name: string; items: ClientLibraryItem[] }>
}
const grouped = computed<WaveGroup[]>(() => {
  const out: WaveGroup[] = []
  for (const i of lib.value?.items ?? []) {
    let w = out.find((x) => x.name === i.wave.name)
    if (w === undefined) out.push((w = { name: i.wave.name, creators: [] }))
    const who = i.creator.name ?? t('app.editing.creatorGone')
    const c = w.creators.find((x) => x.name === who)
    if (c === undefined) w.creators.push({ name: who, items: [i] })
    else c.items.push(i)
  }
  return out
})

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

watch(wave, load)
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
        {{
          t(
            'app.editing.client.library.count',
            { count: lib?.items.length ?? 0 },
            lib?.items.length ?? 0,
          )
        }}
      </p>
      <section v-for="w in grouped" :key="w.name" class="adlib__wave">
        <h3 class="adlib__h3">{{ w.name }}</h3>
        <div v-for="c in w.creators" :key="c.name" class="adlib__creator">
          <p class="adlib__who">{{ c.name }}</p>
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
              <p class="adlib__label">
                {{ t('app.editing.client.library.label', { ad: i.label, n: i.version.number }) }}
              </p>
              <div class="adlib__foot">
                <span class="text-caption editing-text-secondary">{{
                  i.approved_in.batch.name
                }}</span>
                <v-btn
                  v-if="canDownload"
                  size="x-small"
                  variant="text"
                  icon="mdi-download"
                  :aria-label="t('app.editing.client.library.download', { ad: i.label })"
                  :loading="busy === `dl-${i.id}`"
                  :data-test="`brand-ad-library-download-${i.id}`"
                  @click="download(i)"
                />
              </div>
            </article>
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
  margin: 0 0 8px;
}
.adlib__who {
  font-size: 13px;
  font-weight: 600;
  margin: 12px 0 8px;
}
.adlib__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 170px));
  gap: 12px;
}
@media (max-width: 600px) {
  .adlib__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
.adlib__card {
  padding: 8px;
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
  font-size: 13px;
  font-weight: 600;
  margin: 8px 0 2px;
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
