<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the review player (frame 15's player, `209:9298`, in the agency's style): the picture on black, a scrub bar with a
 * marker for every comment (the author's initials above a tick), play and pause, a little back and forward (one frame at 25 fps),
 * the playback speed, the time as `m:ss.t`, full screen. The comment drawings are drawn over the PICTURE (`DrawingLayer`), shown while
 * the player is paused within half a second of their moment; in drawing mode the reviewer's new shapes are drawn there instead.
 *
 * The link to play is asked for when a version is shown (`versions/{v}/play`, 15 minutes), never stored, and set on the video by
 * script so it is never in the page's markup (`media.ts`; every app since PL-8X, tech-debt 189). Where this browser cannot
 * play the file (an error, or sound without a picture: the footage rule, plan §5) the player says so and offers Download; the
 * comments beside it stay readable. A file that did not arrive (blocked, a dead link, no network) is worded apart from one this browser
 * cannot play, and can be tried again with a new link (staging walk B5, `loadFailure.ts`).
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type {
  EditingComment,
  EditingDrawingColor,
  EditingDrawingShape,
  EditingDrawingType,
  EditingReviewVersion,
} from '@catalyst/api-client'

import type { ReviewPlayerApi } from './api'
import DrawingLayer from './DrawingLayer.vue'
import {
  SPEEDS,
  STEP_MS,
  drawingShown,
  formatTimecode,
  initials,
  markerPercent,
  pictureBox,
} from './reviewMath'
import { vSignedSrc } from './media'
import { whyNotPlayed } from './loadFailure'
import { watchBlocked, type BlockWatch } from '../blocked'
import { followLink } from './util'

const props = withDefaults(
  defineProps<{
    /** Every call the player makes (PL-8 Session A): the agency adapter in the agency app, the portal's in Session B. */
    api: ReviewPlayerApi
    version: EditingReviewVersion | null
    comments: readonly EditingComment[]
    drawMode: boolean
    draft: readonly EditingDrawingShape[]
    tool: EditingDrawingType
    color: EditingDrawingColor
    width: number
    /** C2: an earlier version's drawing, shown faded at its moment with a label naming that version. */
    ghost?: { shapes: readonly EditingDrawingShape[]; atMs: number; label: string } | null
    /**
     * PL-8 Session B, plan §8 "cannot play this file" (R.5.15 (1)): false when this reader may not download this version. The player then
     * offers no Download where the file cannot play, and says to try another browser or ask the agency. Unset means true (as before).
     */
    canDownload?: boolean
    /**
     * PL-8 walk ruling R.6.2 (F2, F3): true where the client's comments stand beside the agency's own (the agency's and the editor's
     * pages): the markers of a comment whose `author_kind` is `client` get their own colour. Unset (the portal), no marker changes.
     */
    markClient?: boolean
    /** Staging walk B5: true for the client's own page: a clip that keeps failing to load is something to tell the agency. */
    forClient?: boolean
  }>(),
  // An absent boolean prop is `false` in Vue: say "true" here so the agency app (which never passes it) keeps its Download.
  { canDownload: true, ghost: null },
)
const emit = defineEmits<{
  time: [ms: number]
  paused: [paused: boolean]
  'add-shape': [shape: EditingDrawingShape]
  jump: [comment: EditingComment]
}>()

const { t } = useI18n()
const loadLine = computed(() =>
  props.forClient ? t('cv.player.player.cannotLoadClient') : t('cv.player.player.cannotLoad'),
)
/** Plan §8: where this reader may not download, the cannot-play line names other browsers and the agency instead of Download. */
const cannotLine = computed(() =>
  props.canDownload === false
    ? t('cv.player.player.cannotPlayNoDownload')
    : t('cv.player.player.cannotPlay'),
)

const stage = ref<HTMLElement | null>(null)
const frame = ref<HTMLElement | null>(null)
const video = ref<HTMLVideoElement | null>(null)

const url = ref<string | null>(null)
const loadState = ref<'idle' | 'loading' | 'ready' | 'cannot' | 'failed' | 'error'>('idle')
const loadError = ref<string | null>(null)
const nowMs = ref(0)
const paused = ref(true)
const speed = ref(1)
const fullscreen = ref(false)
const box = ref({ w: 0, h: 0 })
const intrinsic = ref({ w: 0, h: 0 })
const durationFromFile = ref<number | null>(null)
const downloading = ref(false)

const durationMs = computed(() => durationFromFile.value ?? props.version?.duration_ms ?? null)

const picture = computed(() => {
  const w = intrinsic.value.w || props.version?.width || 0
  const h = intrinsic.value.h || props.version?.height || 0
  return pictureBox(box.value.w, box.value.h, w, h)
})

const liveComments = computed(() => props.comments.filter((c) => !c.removed))

/** With `markClient`, a client marker also says whose it is ("Client" for the editor), so the colour is never the only sign. */
function markerLabel(c: EditingComment): string {
  const at = t('cv.player.player.marker', { time: formatTimecode(c.at_ms) })
  return props.markClient && c.author_kind === 'client' && c.author?.name
    ? `${c.author.name} · ${at}`
    : at
}

const shownShapes = computed<EditingDrawingShape[]>(() => {
  if (props.drawMode) return [...props.draft]
  const out: EditingDrawingShape[] = []
  for (const c of liveComments.value) {
    if (c.drawing !== null && drawingShown(c.at_ms, nowMs.value, paused.value)) {
      out.push(...c.drawing.shapes)
    }
  }
  return out
})

const ghostShown = computed(
  () =>
    !props.drawMode &&
    props.ghost != null &&
    drawingShown(props.ghost.atMs, nowMs.value, paused.value),
)

let mediaWatch: BlockWatch | null = null
/** Counts the loads, so a slow answer about an earlier one says nothing about the video shown now. */
let loadSeq = 0

async function load(): Promise<void> {
  loadSeq++
  mediaWatch?.stop()
  mediaWatch = null
  url.value = null
  intrinsic.value = { w: 0, h: 0 }
  durationFromFile.value = null
  pendingMs = null
  pendingPlay = false
  nowMs.value = 0
  paused.value = true
  emit('time', 0)
  emit('paused', true)
  const v = props.version
  if (v === null) {
    loadState.value = 'idle'
    return
  }
  loadState.value = 'loading'
  loadError.value = null
  try {
    const mine = loadSeq
    const link = (await props.api.play(v.id)).url
    if (mine !== loadSeq) return
    mediaWatch = watchBlocked('media-src')
    url.value = link
    loadState.value = 'ready'
  } catch (e) {
    loadState.value = 'error'
    loadError.value = t(props.api.errorKey(e))
  }
}

function onMeta(): void {
  const el = video.value
  if (el === null) return
  intrinsic.value = { w: el.videoWidth, h: el.videoHeight }
  if (Number.isFinite(el.duration) && el.duration > 0) {
    durationFromFile.value = Math.round(el.duration * 1000)
  }
  el.playbackRate = speed.value
  if (pendingMs !== null) {
    el.currentTime = pendingMs / 1000
    nowMs.value = pendingMs
    emit('time', pendingMs)
    pendingMs = null
  }
  if (pendingPlay) {
    pendingPlay = false
    void el.play().catch(() => undefined)
  }
}

function onLoadedData(): void {
  // Sound but no picture (the footage rule's noPicture): this browser cannot show this file.
  if (video.value !== null && video.value.videoWidth === 0) cannotPlay()
}

function cannotPlay(): void {
  loadState.value = 'cannot'
  url.value = null
}

/** The video could not use its link: a file that never arrived is not a file this browser cannot play (staging walk B5). */
async function onVideoError(): Promise<void> {
  const link = url.value
  const watcher = mediaWatch
  if (link === null || watcher === null) return
  const mine = loadSeq
  const code = video.value?.error?.code ?? null
  url.value = null
  loadState.value = 'loading'
  const why = await whyNotPlayed(link, code, watcher)
  if (mine !== loadSeq) return
  loadState.value = why === 'format' ? 'cannot' : 'failed'
}

function onTime(): void {
  const el = video.value
  if (el === null) return
  nowMs.value = Math.round(el.currentTime * 1000)
  emit('time', nowMs.value)
}

function onPlayState(): void {
  paused.value = video.value?.paused ?? true
  emit('paused', paused.value)
}

function toggle(): void {
  const el = video.value
  if (el === null || props.drawMode) return
  if (el.paused) void el.play().catch(() => undefined)
  else el.pause()
}

/** Pause and go to `ms` (a comment's moment, a step, the scrub bar). */
/** A seek asked for before the file's metadata is in (a comment clicked while the video is still loading): applied in `onMeta`. */
let pendingMs: number | null = null
/** R.6.6 (F6): a play asked for while the version's link or metadata is still on its way: started in `onMeta`. */
let pendingPlay = false

/** Play the version shown (a play button elsewhere on the page), as soon as it can. */
function play(): void {
  const el = video.value
  if (el === null || el.readyState < 1) pendingPlay = true
  else void el.play().catch(() => undefined)
}

function seek(ms: number): void {
  const el = video.value
  const end = durationMs.value ?? Number.POSITIVE_INFINITY
  const target = Math.min(Math.max(0, ms), end)
  nowMs.value = target
  emit('time', target)
  if (el === null || el.readyState < 1) pendingMs = target
  if (el === null) return
  el.pause()
  el.currentTime = target / 1000
}

function pause(): void {
  video.value?.pause()
}

function step(dir: -1 | 1): void {
  seek(nowMs.value + dir * STEP_MS)
}

function nextSpeed(): void {
  const i = SPEEDS.indexOf(speed.value)
  speed.value = SPEEDS[(i + 1) % SPEEDS.length] ?? 1
  if (video.value !== null) video.value.playbackRate = speed.value
}

function scrub(e: Event): void {
  seek(Number((e.target as HTMLInputElement).value))
}

async function toggleFullscreen(): Promise<void> {
  const el = stage.value
  if (el === null) return
  if (document.fullscreenElement) await document.exitFullscreen().catch(() => undefined)
  else await el.requestFullscreen?.().catch(() => undefined)
}

function onFullscreen(): void {
  fullscreen.value = document.fullscreenElement === stage.value && stage.value !== null
}

async function download(): Promise<void> {
  if (props.version === null) return
  downloading.value = true
  try {
    followLink((await props.api.download(props.version.id)).url)
  } catch (e) {
    loadError.value = t(props.api.errorKey(e))
  } finally {
    downloading.value = false
  }
}

let observer: ResizeObserver | null = null
onMounted(() => {
  if (typeof ResizeObserver !== 'undefined' && frame.value !== null) {
    observer = new ResizeObserver((entries) => {
      const r = entries[0]?.contentRect
      if (r) box.value = { w: r.width, h: r.height }
    })
    observer.observe(frame.value)
  }
  document.addEventListener('fullscreenchange', onFullscreen)
})
onBeforeUnmount(() => {
  observer?.disconnect()
  loadSeq++
  mediaWatch?.stop()
  document.removeEventListener('fullscreenchange', onFullscreen)
})

watch(
  () => props.version?.id ?? null,
  () => void load(),
  { immediate: true },
)
watch(
  () => props.drawMode,
  (on) => {
    if (on) pause()
  },
)

defineExpose({ seek, pause, play, nowMs, paused })
</script>

<template>
  <div
    ref="stage"
    class="review-player"
    :class="{ 'review-player--full': fullscreen }"
    data-test="review-player"
  >
    <div ref="frame" class="review-player__frame">
      <video
        v-if="url !== null"
        ref="video"
        v-signed-src="url"
        class="review-player__video"
        playsinline
        preload="metadata"
        data-test="review-video"
        @loadedmetadata="onMeta"
        @loadeddata="onLoadedData"
        @error="onVideoError"
        @timeupdate="onTime"
        @seeked="onTime"
        @play="onPlayState"
        @pause="onPlayState"
        @click="toggle"
      />
      <div
        v-else-if="loadState === 'loading'"
        class="review-player__notice"
        data-test="review-player-loading"
      >
        <v-progress-circular indeterminate size="28" />
      </div>
      <div
        v-else-if="loadState === 'cannot' || loadState === 'failed' || loadState === 'error'"
        class="review-player__notice"
        role="status"
        data-test="review-player-cannot"
        :data-why="loadState"
      >
        <v-icon icon="mdi-movie-open-off-outline" size="32" class="mb-2" />
        <p class="mb-3">{{ loadError ?? (loadState === 'failed' ? loadLine : cannotLine) }}</p>
        <v-btn
          v-if="loadState === 'failed'"
          variant="outlined"
          class="text-none ma-1"
          prepend-icon="mdi-refresh"
          data-test="review-player-retry"
          @click="load"
        >
          {{ t('cv.player.player.tryAgain') }}
        </v-btn>
        <v-btn
          v-if="canDownload !== false"
          variant="outlined"
          class="text-none"
          prepend-icon="mdi-download"
          :loading="downloading"
          data-test="review-player-download"
          @click="download"
        >
          {{ t('cv.player.player.download') }}
        </v-btn>
      </div>
      <div v-else class="review-player__notice" data-test="review-player-empty">
        {{ t('cv.player.player.noVersion') }}
      </div>

      <DrawingLayer
        v-if="url !== null && picture.width > 0"
        :picture="picture"
        :shapes="shownShapes"
        :editable="drawMode"
        :tool="tool"
        :color="color"
        :width="width"
        @add="(s) => emit('add-shape', s)"
      />
      <template v-if="ghostShown && ghost && url !== null && picture.width > 0">
        <DrawingLayer
          class="review-player__ghost"
          :picture="picture"
          :shapes="ghost.shapes"
          :editable="false"
          :tool="tool"
          :color="color"
          :width="width"
          data-test="review-ghost"
        />
        <span class="review-player__ghost-label" data-test="review-ghost-label">{{
          ghost.label
        }}</span>
      </template>
    </div>

    <div class="review-player__bar">
      <div class="review-player__scrub">
        <button
          v-for="c in liveComments"
          :key="c.id"
          type="button"
          class="review-player__marker"
          :class="{
            'review-player__marker--done': c.done,
            'review-player__marker--client': markClient && c.author_kind === 'client',
          }"
          :style="{ left: `${markerPercent(c.at_ms, durationMs)}%` }"
          :aria-label="markerLabel(c)"
          :title="markClient && c.author_kind === 'client' ? markerLabel(c) : undefined"
          :data-test="`review-marker-${c.id}`"
          @click="emit('jump', c)"
        >
          <span class="review-player__marker-chip">{{ initials(c.author?.name) }}</span>
          <span class="review-player__marker-tick" />
        </button>
        <input
          class="review-player__range"
          type="range"
          min="0"
          :max="durationMs ?? 0"
          step="1"
          :value="nowMs"
          :disabled="url === null"
          :aria-label="t('cv.player.player.scrub')"
          :aria-valuetext="formatTimecode(nowMs)"
          data-test="review-scrub"
          @input="scrub"
        />
      </div>

      <div class="review-player__controls">
        <div class="review-player__group">
          <v-btn
            :icon="paused ? 'mdi-play' : 'mdi-pause'"
            variant="text"
            size="small"
            :disabled="url === null || drawMode"
            :aria-label="paused ? t('cv.player.player.play') : t('cv.player.player.pause')"
            data-test="review-play"
            @click="toggle"
          />
          <v-btn
            icon="mdi-step-backward"
            variant="text"
            size="small"
            :disabled="url === null"
            :aria-label="t('cv.player.player.back')"
            data-test="review-step-back"
            @click="step(-1)"
          />
          <v-btn
            icon="mdi-step-forward"
            variant="text"
            size="small"
            :disabled="url === null"
            :aria-label="t('cv.player.player.forward')"
            data-test="review-step-forward"
            @click="step(1)"
          />
          <button
            type="button"
            class="review-player__speed"
            :aria-label="t('cv.player.player.speed', { speed: speed.toFixed(1) })"
            data-test="review-speed"
            @click="nextSpeed"
          >
            {{ speed.toFixed(1) }}x
          </button>
        </div>
        <span class="review-player__time" data-test="review-time">
          {{ formatTimecode(nowMs) }}
          <span class="review-player__time-of">/ {{ formatTimecode(durationMs) }}</span>
        </span>
        <div class="review-player__group">
          <slot name="tools" />
          <v-btn
            :icon="fullscreen ? 'mdi-fullscreen-exit' : 'mdi-fullscreen'"
            variant="text"
            size="small"
            :aria-label="t('cv.player.player.fullscreen')"
            data-test="review-fullscreen"
            @click="toggleFullscreen"
          />
        </div>
      </div>
      <slot name="below" />
    </div>
  </div>
</template>

<style scoped>
.review-player {
  display: flex;
  flex-direction: column;
  background: black; /* the letterbox of the picture: true black, as any player */
  border-radius: 12px;
  overflow: hidden;
  min-width: 0;
}
.review-player--full {
  border-radius: 0;
  height: 100vh;
}
.review-player__frame {
  position: relative;
  height: clamp(
    320px,
    var(--review-player-height, 62vh),
    720px
  ); /* a page with more above or below it sets its own height */
  display: flex;
  align-items: center;
  justify-content: center;
}
.review-player--full .review-player__frame {
  flex: 1;
  height: auto;
}
.review-player__video {
  width: 100%;
  height: 100%;
  object-fit: contain;
  display: block;
}
/* C2: an earlier version's drawing, faded, with its label at the picture's top left. */
.review-player__ghost {
  opacity: 0.5;
  pointer-events: none;
}
.review-player__ghost-label {
  position: absolute;
  top: 10px;
  left: 10px;
  font-size: 12px;
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
  background: rgb(var(--v-theme-surface));
  opacity: 0.9;
  border-radius: 999px;
  padding: 2px 10px;
  pointer-events: none;
}
.review-player__notice {
  color: white; /* on the black letterbox */
  text-align: center;
  padding: 24px;
  max-width: 420px;
}
.review-player__bar {
  background: rgb(var(--v-theme-background));
  padding: 30px 20px 12px;
}
.review-player__scrub {
  position: relative;
}
.review-player__range {
  width: 100%;
  accent-color: rgb(var(--v-theme-on-surface));
}
.review-player__marker {
  position: absolute;
  top: -28px;
  transform: translateX(-50%);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  background: none;
  border: 0;
  padding: 0;
  cursor: pointer;
  z-index: 1;
}
.review-player__marker-chip {
  min-width: 20px;
  height: 20px;
  border-radius: 10px;
  background: rgb(var(--v-theme-info));
  color: rgb(var(--v-theme-on-info));
  font-size: 9px;
  font-weight: 600;
  line-height: 20px;
  padding: 0 3px;
}
.review-player__marker-tick {
  width: 3px;
  height: 14px;
  border-radius: 2px;
  background: rgb(var(--v-theme-info));
}
.review-player__marker--client .review-player__marker-chip,
.review-player__marker--client .review-player__marker-tick {
  background: rgb(var(--v-theme-warning));
}
.review-player__marker--done .review-player__marker-chip,
.review-player__marker--done .review-player__marker-tick {
  background: rgb(var(--v-theme-success));
}
.review-player__controls {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 6px;
}
.review-player__group {
  display: flex;
  align-items: center;
  gap: 4px;
}
.review-player__speed {
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface));
  background: none;
  border: 0;
  padding: 4px 8px;
  cursor: pointer;
}
.review-player__time {
  font-family: 'Roboto Mono', ui-monospace, monospace;
  font-size: 15px;
  padding: 6px 12px;
  border-radius: 5px;
  background: rgb(var(--v-theme-surface));
}
.review-player__time-of {
  color: rgb(var(--v-theme-text-tertiary));
  font-size: 12px;
}
</style>
