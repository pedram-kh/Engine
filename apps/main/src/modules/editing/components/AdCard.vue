<script setup lang="ts">
/**
 * PL-7.2 — one ad on the editor's upload page (frame 03's card, without the agent's line): "Ad 1 · Hook A" with the hook's words; the
 * current version as its thumbnail (or a placeholder), played in the page where the browser can and the footage rule's sentence where
 * it cannot; the file's picture size and length beside the wave's spec as information only; the versions V1, V2… with who and when,
 * the current one marked, each with Play and Download; and the upload: progress, the dropped-connection "Resume", an interrupted upload
 * from an earlier visit ("choose the same file to carry on"), and the notice when this browser cannot read the file.
 */
import { quoted } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  ApiError,
  FootageUploadError,
  formatDateTime,
  formatFileSize,
  type EditingAd,
  type EditingAdVersion,
  type EditingSpec,
  type EditingSpecMatch,
  type FootageProgressEvent,
} from '@catalyst/api-client'
import { vSignedSrc } from '@catalyst/client-view/player'

import AgencyStatusPill from '@/modules/agency/components/AgencyStatusPill.vue'
import type { AgencyStatusTone } from '@/modules/agency/status/agencyStatusTones'
import AdThumb from '@/modules/editing/components/AdThumb.vue'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { inspectAdFile, sendThumbnail } from '@/modules/editing/adMedia'
import { uploadAdVersion } from '@/modules/editing/adUpload'
import { AD_STATE_TONES, currentVersion, formatLength } from '@/modules/editing/adView'
import { followLink } from '@/modules/editing/jobView'

const props = defineProps<{
  agencyId: string
  ad: EditingAd
  /** "Ad 1" is the ad's place on the page. */
  number: number
  hook: string | null
  spec: EditingSpec
  maxBytes: number
  canUpload: boolean
  /** PL-7.3 walk C7: on the round page at 1280 px and up the player shows the ad; the card keeps a small thumbnail. */
  compact?: boolean
  /** PL-8 walk R.6.6 (F6): a big player stands on the same page, so every play button loads into it (`play-version`), not in the tile. */
  bigPlayer?: boolean
}>()
const thumbW = computed(() => (props.compact ? 72 : 200))
const thumbH = computed(() => (props.compact ? 128 : 340))
const emit = defineEmits<{ changed: []; busy: [on: boolean]; 'play-version': [id: string] }>()

const { t, locale } = useI18n()

type Phase = 'idle' | 'reading' | 'sending' | 'finishing' | 'thumb' | 'failed'
const phase = ref<Phase>('idle')
const sent = ref(0)
const total = ref(0)
const failure = ref<string | null>(null)
const unreadable = ref(false)
const pending = ref<File | null>(null)
const dragOver = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
let abort: AbortController | null = null

const playing = ref<{ id: string; url: string } | null>(null)
const cannotPlay = ref<string | null>(null)
const linkBusy = ref<string | null>(null)

const current = computed(() => currentVersion(props.ad))
const busyNow = computed(() => ['reading', 'sending', 'finishing', 'thumb'].includes(phase.value))
const percent = computed(() =>
  total.value > 0 ? Math.min(100, Math.floor((sent.value / total.value) * 100)) : 0,
)
/** An upload of mine the server still holds open, and this page does not have the file for (an earlier visit, another tab). */
const interrupted = computed(
  () =>
    props.ad.open_upload !== null &&
    props.ad.open_upload.mine &&
    props.ad.open_upload.status === 'uploading' &&
    !busyNow.value &&
    pending.value === null,
)
const specFormats = computed(() => props.spec.aspect_ratios.join(' / '))
const specLength = computed(() => {
  const s = props.spec
  if (s.min_seconds !== null && s.max_seconds !== null)
    return t('app.editing.spec.lengthRange', { min: s.min_seconds, max: s.max_seconds })
  if (s.max_seconds !== null) return t('app.editing.spec.lengthMax', { max: s.max_seconds })
  if (s.min_seconds !== null) return t('app.editing.spec.lengthMin', { min: s.min_seconds })
  return null
})

const STATE_TONES: Record<string, AgencyStatusTone> = AD_STATE_TONES

function picture(v: EditingAdVersion): string | null {
  const { width, height } = v.reported
  return width !== null && height !== null ? `${width}×${height}` : null
}

function metaLine(v: EditingAdVersion): string {
  const parts: string[] = []
  const p = picture(v)
  if (p !== null) parts.push(p)
  const l = formatLength(v.reported.duration_ms)
  if (l !== null) parts.push(l)
  if (v.bytes !== null) parts.push(formatFileSize(v.bytes))
  return parts.join(' · ')
}

function matchKey(m: EditingSpecMatch): string {
  return `app.editing.ads.match.${m}`
}

function choose(): void {
  fileInput.value?.click()
}

function picked(e: Event): void {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0] ?? null
  input.value = ''
  if (file !== null && props.canUpload) void send(file)
}

function dropped(e: DragEvent): void {
  dragOver.value = false
  if (!props.canUpload || busyNow.value) return
  const file = e.dataTransfer?.files?.[0] ?? null
  if (file !== null) void send(file)
}

function onProgress(e: FootageProgressEvent): void {
  sent.value = e.bytes
  total.value = e.total
  if (e.phase === 'finishing') phase.value = 'finishing'
}

async function send(file: File): Promise<void> {
  failure.value = null
  if (file.size > props.maxBytes) {
    failure.value = t('app.editing.errors.tooLarge')
    return
  }
  pending.value = file
  phase.value = 'reading'
  emit('busy', true)
  sent.value = 0
  total.value = file.size
  try {
    const seen = await inspectAdFile(file)
    unreadable.value = !seen.readable
    phase.value = 'sending'
    abort = new AbortController()
    const made = await uploadAdVersion(
      props.agencyId,
      props.ad.id,
      props.ad.open_upload,
      file,
      seen.reported,
      onProgress,
      abort.signal,
    )
    pending.value = null
    if (seen.thumbnail !== null && made.id !== '') {
      phase.value = 'thumb'
      await sendThumbnail(props.agencyId, made.id, seen.thumbnail)
    }
    phase.value = 'idle'
    emit('changed')
  } catch (e) {
    if (e instanceof FootageUploadError && e.reason === 'cancelled') {
      phase.value = 'idle'
      pending.value = null
    } else if (e instanceof FootageUploadError) {
      // The connection dropped or a link ran out: keep the file, the server keeps the parts. "Resume" sends only the rest.
      phase.value = 'failed'
      failure.value = t('app.editing.ads.dropped')
    } else {
      phase.value = 'idle'
      pending.value = null
      failure.value = t(editingErrorKey(e))
      if (e instanceof ApiError && e.status !== 0) emit('changed')
    }
  } finally {
    abort = null
    emit('busy', false)
  }
}

function resume(): void {
  if (pending.value !== null) void send(pending.value)
}

function cancel(): void {
  if (abort !== null) {
    abort.abort()
    return
  }
  const open = props.ad.open_upload
  pending.value = null
  phase.value = 'idle'
  failure.value = null
  if (open !== null && open.mine) {
    void editingApi.adAbort(props.agencyId, open.id).finally(() => emit('changed'))
  }
}

async function play(v: EditingAdVersion): Promise<void> {
  if (props.bigPlayer) {
    emit('play-version', v.id)
    return
  }
  cannotPlay.value = null
  linkBusy.value = `play-${v.id}`
  try {
    playing.value = { id: v.id, url: (await editingApi.play(props.agencyId, v.id)).url }
  } catch {
    cannotPlay.value = v.id
  } finally {
    linkBusy.value = null
  }
}

function noPicture(e: Event): void {
  const v = e.target as HTMLVideoElement | null
  if (v !== null && v.videoWidth === 0) playFailed()
}

function playFailed(): void {
  cannotPlay.value = playing.value?.id ?? null
  playing.value = null
}

async function download(v: EditingAdVersion): Promise<void> {
  linkBusy.value = `dl-${v.id}`
  failure.value = null
  try {
    followLink((await editingApi.download(props.agencyId, v.id)).url)
  } catch (e) {
    failure.value = t(editingErrorKey(e))
  } finally {
    linkBusy.value = null
  }
}

function uploader(v: EditingAdVersion): string {
  return v.uploaded_by?.name ?? t('app.editing.formerMember')
}
</script>

<template>
  <article
    :class="['ad', 'editing-surface', { 'ad--compact': compact }]"
    :data-test="`ad-card-${ad.id}`"
  >
    <header class="ad__head">
      <div class="ad__titles">
        <h2 class="ad__title">{{ t('app.editing.ads.adNumber', { n: number }) }}</h2>
        <span class="ad__hookcode editing-text-secondary">{{
          t('app.editing.ads.hookCode', { code: ad.code ?? number })
        }}</span>
      </div>
      <AgencyStatusPill
        :tone="STATE_TONES[ad.state] ?? 'neutral'"
        :label="t(`app.editing.ads.state.${ad.state}`)"
        :data-test="`ad-state-${ad.id}`"
      />
    </header>
    <p v-if="hook" class="ad__hook editing-text-secondary" :data-test="`ad-hook-${ad.id}`">
      {{ quoted(hook) }}
    </p>

    <p
      v-if="ad.changed_since_upload"
      class="ad__note ad__note--warn"
      role="status"
      :data-test="`ad-changed-${ad.id}`"
    >
      <v-icon icon="mdi-file-document-edit-outline" size="16" class="mr-1" />
      {{ t('app.editing.ads.hookChanged') }}
    </p>

    <!-- The picture: the player, the current version's thumbnail, or the drop zone. -->
    <div class="ad__stage">
      <video
        v-if="playing"
        v-signed-src="playing.url"
        class="ad__video"
        controls
        autoplay
        playsinline
        preload="metadata"
        :data-test="`ad-video-${ad.id}`"
        @error="playFailed"
        @loadeddata="noPicture"
      />
      <button
        v-else-if="current"
        type="button"
        class="ad__poster"
        :disabled="linkBusy !== null"
        :aria-label="t('app.editing.ads.play', { n: number, v: current.number })"
        :data-test="`ad-play-${ad.id}`"
        @click="play(current)"
      >
        <AdThumb
          :url="current.thumbnail_url"
          :label="t('app.editing.ads.thumbLabel', { n: number })"
          :width="thumbW"
          :height="thumbH"
        />
        <span class="ad__disc">
          <v-progress-circular
            v-if="linkBusy === `play-${current.id}`"
            indeterminate
            size="14"
            width="2"
          />
          <v-icon v-else icon="mdi-play" size="16" />
        </span>
        <span v-if="formatLength(current.reported.duration_ms)" class="ad__len">{{
          formatLength(current.reported.duration_ms)
        }}</span>
      </button>
      <div
        v-else-if="canUpload"
        :class="['ad__drop', { 'ad__drop--over': dragOver }]"
        role="button"
        tabindex="0"
        :aria-label="t('app.editing.ads.choose')"
        :data-test="`ad-drop-${ad.id}`"
        @click="choose"
        @keydown.enter.prevent="choose"
        @keydown.space.prevent="choose"
        @dragover.prevent="dragOver = true"
        @dragleave="dragOver = false"
        @drop.prevent="dropped"
      >
        <span class="ad__dropicon"><v-icon icon="mdi-tray-arrow-up" size="22" /></span>
        <span class="ad__droptitle">{{ t('app.editing.ads.drop') }}</span>
        <span class="ad__drophint editing-text-tertiary">{{
          t('app.editing.ads.dropHint', { formats: specFormats })
        }}</span>
      </div>
      <div v-else class="ad__empty editing-text-tertiary" :data-test="`ad-empty-${ad.id}`">
        <AdThumb
          :url="null"
          :label="t('app.editing.ads.thumbLabel', { n: number })"
          :width="thumbW"
          :height="thumbH"
        />
      </div>
    </div>
    <p
      v-if="cannotPlay !== null"
      class="ad__note ad__note--warn"
      role="status"
      :data-test="`ad-cannot-play-${ad.id}`"
    >
      {{ t('app.editing.job.cannotPlay') }}
    </p>

    <!-- The current version's file and what the browser read, beside the spec (information only). -->
    <div v-if="current" class="ad__file">
      <p class="ad__filename" :data-test="`ad-filename-${ad.id}`">
        {{ current.file_name ?? t('app.editing.ads.versionName', { v: current.number }) }}
      </p>
      <p class="ad__meta editing-text-secondary">{{ metaLine(current) }}</p>
      <ul class="ad__spec" :data-test="`ad-spec-${ad.id}`">
        <li>
          <span class="editing-text-tertiary">{{
            t('app.editing.ads.specFormat', { spec: specFormats })
          }}</span>
          <span :class="`ad__match ad__match--${current.spec_check.format}`">{{
            t(matchKey(current.spec_check.format))
          }}</span>
        </li>
        <li v-if="specLength">
          <span class="editing-text-tertiary">{{
            t('app.editing.ads.specLength', { spec: specLength })
          }}</span>
          <span :class="`ad__match ad__match--${current.spec_check.length}`">{{
            t(matchKey(current.spec_check.length))
          }}</span>
        </li>
      </ul>
    </div>
    <div v-else-if="!busyNow" class="ad__file">
      <p class="ad__filename editing-text-tertiary">{{ t('app.editing.ads.noFile') }}</p>
    </div>

    <!-- The upload in progress. -->
    <div v-if="busyNow" class="ad__progress" role="status" :data-test="`ad-progress-${ad.id}`">
      <div class="ad__progressline">
        <span class="editing-text-secondary">{{
          phase === 'reading'
            ? t('app.editing.ads.reading')
            : phase === 'finishing'
              ? t('app.editing.ads.finishing')
              : phase === 'thumb'
                ? t('app.editing.ads.thumbSending')
                : t('app.editing.ads.uploading', { percent })
        }}</span>
        <span class="editing-text-tertiary">{{
          t('app.editing.ads.sentOf', { sent: formatFileSize(sent), total: formatFileSize(total) })
        }}</span>
      </div>
      <v-progress-linear :model-value="percent" color="primary" height="6" rounded />
      <v-btn
        v-if="phase === 'sending'"
        size="x-small"
        variant="text"
        class="text-none mt-1"
        :data-test="`ad-cancel-${ad.id}`"
        @click="cancel"
      >
        {{ t('app.editing.ads.cancel') }}
      </v-btn>
    </div>

    <p
      v-if="unreadable"
      class="ad__note ad__note--warn"
      role="status"
      :data-test="`ad-unreadable-${ad.id}`"
    >
      {{ t('app.editing.ads.unreadable') }}
    </p>
    <p
      v-if="failure"
      class="ad__note ad__note--error"
      role="alert"
      :data-test="`ad-error-${ad.id}`"
    >
      {{ failure }}
    </p>
    <div v-if="phase === 'failed'" class="ad__row">
      <v-btn
        size="small"
        color="primary"
        class="text-none"
        prepend-icon="mdi-restart"
        :data-test="`ad-resume-${ad.id}`"
        @click="resume"
      >
        {{ t('app.editing.ads.resume') }}
      </v-btn>
      <v-btn size="small" variant="text" class="text-none" @click="cancel">{{
        t('app.editing.ads.cancel')
      }}</v-btn>
    </div>
    <div
      v-if="interrupted && canUpload"
      class="ad__note"
      role="status"
      :data-test="`ad-interrupted-${ad.id}`"
    >
      {{ t('app.editing.ads.interrupted', { size: formatFileSize(ad.open_upload?.bytes ?? 0) }) }}
      <div class="ad__row mt-2">
        <v-btn size="small" color="primary" class="text-none" @click="choose">{{
          t('app.editing.ads.chooseSame')
        }}</v-btn>
        <v-btn size="small" variant="text" class="text-none" @click="cancel">{{
          t('app.editing.ads.discard')
        }}</v-btn>
      </div>
    </div>
    <p
      v-else-if="ad.open_upload && !ad.open_upload.mine"
      class="ad__note"
      role="status"
      :data-test="`ad-open-other-${ad.id}`"
    >
      {{ t('app.editing.ads.openByOther') }}
    </p>

    <v-btn
      v-if="canUpload && current && !busyNow && phase !== 'failed' && !interrupted"
      size="small"
      variant="flat"
      class="text-none editing-btn-quiet ad__new"
      prepend-icon="mdi-tray-arrow-up"
      :data-test="`ad-new-version-${ad.id}`"
      @click="choose"
    >
      {{ t('app.editing.ads.newVersion', { v: current.number + 1 }) }}
    </v-btn>
    <input
      v-if="canUpload"
      ref="fileInput"
      type="file"
      class="ad__input"
      accept="video/mp4,video/quicktime,.mp4,.mov"
      :data-test="`ad-input-${ad.id}`"
      @change="picked"
    />

    <!-- The versions, newest first; the current one marked. -->
    <section
      v-if="ad.versions.length > 0"
      class="ad__versions"
      :aria-label="t('app.editing.ads.versions')"
    >
      <h3 class="editing-label mb-1">{{ t('app.editing.ads.versions') }}</h3>
      <ol class="ad__vlist">
        <li
          v-for="v in ad.versions"
          :key="v.id"
          :class="['ad__v', { 'ad__v--current': v.id === ad.current_version }]"
          :data-test="`ad-version-${v.id}`"
        >
          <AdThumb
            :url="v.thumbnail_url"
            :label="t('app.editing.ads.versionName', { v: v.number })"
            :width="28"
            :height="48"
          />
          <div class="ad__vtext">
            <p class="ad__vname">
              {{ t('app.editing.ads.versionName', { v: v.number }) }}
              <span
                v-if="v.id === ad.current_version"
                class="ad__current"
                data-test="ad-version-current"
                >{{ t('app.editing.ads.current') }}</span
              >
            </p>
            <p class="ad__vmeta editing-text-tertiary">
              {{
                t('app.editing.ads.byWhen', {
                  who: uploader(v),
                  when: v.uploaded_at ? formatDateTime(v.uploaded_at, locale) : '—',
                })
              }}
            </p>
          </div>
          <v-btn
            icon="mdi-play"
            size="x-small"
            variant="text"
            :aria-label="t('app.editing.ads.play', { n: number, v: v.number })"
            :loading="linkBusy === `play-${v.id}`"
            :data-test="`ad-version-play-${v.id}`"
            @click="play(v)"
          />
          <v-btn
            icon="mdi-download"
            size="x-small"
            variant="text"
            :aria-label="t('app.editing.ads.download', { n: number, v: v.number })"
            :loading="linkBusy === `dl-${v.id}`"
            :data-test="`ad-version-download-${v.id}`"
            @click="download(v)"
          />
        </li>
      </ol>
    </section>
  </article>
</template>

<style scoped>
/* Frame 03 card: bg/surface, border/default, radius 12, 18px inside, 14px between rows. */
.ad {
  padding: 18px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}
.ad__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.ad__titles {
  display: flex;
  align-items: baseline;
  gap: 8px;
}
.ad__title {
  font-size: 15px;
  font-weight: 600;
  line-height: 20px;
  margin: 0;
}
.ad__hookcode {
  font-size: 12px;
  line-height: 16px;
}
.ad__hook {
  margin: -6px 0 0;
  font-size: 12px;
  line-height: 16px;
}
/* Frame 03: the picture sits on bg/canvas, 8px inside, radius 10; the clip is 200 x 340. */
.ad__stage {
  background: rgb(var(--v-theme-background));
  border-radius: 10px;
  padding: 8px;
  display: flex;
  justify-content: center;
}
.ad__video {
  width: 200px;
  height: 340px;
  border-radius: 8px;
  background: rgb(var(--v-theme-on-surface));
  object-fit: contain;
}
.ad__poster {
  position: relative;
  width: 200px;
  height: 340px;
  padding: 0;
  border: 0;
  cursor: pointer;
  border-radius: 8px;
  overflow: hidden;
}
.ad__disc {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 30px;
  height: 30px;
  border-radius: 15px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-background), 0.55);
  color: rgb(var(--v-theme-on-surface));
}
.ad__len {
  position: absolute;
  right: 8px;
  bottom: 8px;
  padding: 1px 5px;
  border-radius: 4px;
  font-size: 10.5px;
  font-weight: 600;
  line-height: 20px;
  background: rgba(var(--v-theme-background), 0.75);
  color: rgb(var(--v-theme-on-surface));
}
/* Frame 03's drop zone: bg/sidebar, dashed border/strong, radius 10, 356 tall. */
/* PL-7.3 walk C7: the compact card (round page, 1280 px and up): small picture at the start, a low drop zone. */
.ad--compact {
  padding: 14px;
  gap: 10px;
}
.ad--compact .ad__stage {
  justify-content: flex-start;
  padding: 0;
  background: none;
}
.ad--compact .ad__video,
.ad--compact .ad__poster {
  width: 72px;
  height: 128px;
}
.ad--compact .ad__drop {
  height: 128px;
}
.ad__drop {
  width: 100%;
  height: 340px;
  border: 1px dashed rgba(var(--v-theme-on-surface), 0.22);
  border-radius: 10px;
  background: rgb(var(--v-theme-sidebar));
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  cursor: pointer;
  text-align: center;
  padding: 0 12px;
}
.ad__drop--over,
.ad__drop:focus-visible {
  border-color: rgb(var(--v-theme-primary));
  outline: none;
}
.ad__dropicon {
  width: 44px;
  height: 44px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: rgba(var(--v-theme-primary), 0.16);
  color: rgb(var(--v-theme-primary));
}
.ad__droptitle {
  font-size: 13px;
  font-weight: 500;
  line-height: 19px;
  color: rgb(var(--v-theme-primary));
}
.ad__drophint {
  font-size: 12px;
  line-height: 16px;
}
.ad__empty {
  display: flex;
  justify-content: center;
}
.ad__file p {
  margin: 0;
}
.ad__filename {
  font-size: 13px;
  font-weight: 500;
  line-height: 19px;
  word-break: break-all;
}
.ad__meta {
  font-size: 12px;
  line-height: 16px;
  margin-top: 4px !important;
}
.ad__spec {
  list-style: none;
  padding: 0;
  margin: 6px 0 0;
  font-size: 12px;
  line-height: 18px;
}
.ad__spec li {
  display: flex;
  justify-content: space-between;
  gap: 8px;
}
.ad__match--matches {
  color: rgb(var(--v-theme-success));
}
.ad__match--outside {
  color: rgb(var(--v-theme-warning));
}
.ad__match--unknown {
  color: rgb(var(--v-theme-text-tertiary));
}
.ad__progress {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.ad__progressline {
  display: flex;
  justify-content: space-between;
  font-size: 12px;
  line-height: 16px;
}
.ad__note {
  margin: 0;
  font-size: 12px;
  line-height: 16px;
}
.ad__note--warn {
  color: rgb(var(--v-theme-warning));
}
.ad__note--error {
  color: rgb(var(--v-theme-error));
}
.ad__row {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.ad__new {
  align-self: flex-start;
}
.ad__input {
  display: none;
}
.ad__versions {
  border-top: 1px solid rgb(var(--v-theme-border-color));
  padding-top: 10px;
}
.ad__vlist {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.ad__v {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px;
  border-radius: 8px;
}
.ad__v--current {
  background: rgba(var(--v-theme-primary), 0.08);
}
.ad__vtext {
  flex: 1;
  min-width: 0;
}
.ad__vtext p {
  margin: 0;
}
.ad__vname {
  font-size: 13px;
  font-weight: 500;
  line-height: 18px;
}
.ad__current {
  margin-left: 6px;
  font-size: 11px;
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
}
.ad__vmeta {
  font-size: 11px;
  line-height: 15px;
}
</style>
