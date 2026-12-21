<script setup lang="ts">
/**
 * PL-7.1 — one approved clip on the job page. Play asks for a fresh link and plays it in the page; a browser that cannot decode the
 * file (an error, or sound with no picture: `videoWidth` 0) gets the footage rule's sentence and the download button instead.
 * Download asks for its own link at that moment. Without the download right (an editor previewing a pool job) the tile shows only
 * what the clip is.
 */
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatFileSize, type EditingFootageFile } from '@catalyst/api-client'
import { vSignedSrc } from '@catalyst/client-view/player'

const props = defineProps<{
  file: EditingFootageFile
  label: string
  canDownload: boolean
  /** Why nothing can be played here (a pool job): said on the tile itself. */
  hiddenText?: string
  fetchLink: (fileId: string) => Promise<string>
}>()
const emit = defineEmits<{ download: [fileId: string] }>()

const { t } = useI18n()
const url = ref<string | null>(null)
const loading = ref(false)
const cannotPlay = ref(false)

async function play(): Promise<void> {
  loading.value = true
  cannotPlay.value = false
  try {
    url.value = await props.fetchLink(props.file.id)
  } catch {
    cannotPlay.value = true
  } finally {
    loading.value = false
  }
}

function noPicture(e: Event): void {
  const v = e.target as HTMLVideoElement | null
  if (v !== null && v.videoWidth === 0) failed()
}

function failed(): void {
  url.value = null
  cannotPlay.value = true
}
</script>

<template>
  <div class="clip" :data-test="`editing-clip-${file.id}`">
    <div class="clip__frame">
      <video
        v-if="url"
        v-signed-src="url"
        class="clip__video"
        controls
        autoplay
        playsinline
        preload="metadata"
        :data-test="`editing-clip-video-${file.id}`"
        @error="failed"
        @loadeddata="noPicture"
      />
      <button
        v-else-if="canDownload"
        type="button"
        class="clip__play"
        :disabled="loading"
        :aria-label="t('app.editing.job.play', { name: label })"
        :data-test="`editing-clip-play-${file.id}`"
        @click="play"
      >
        <span class="clip__disc">
          <v-progress-circular v-if="loading" indeterminate size="16" width="2" />
          <v-icon v-else icon="mdi-play" size="16" />
        </span>
      </button>
      <div v-else class="clip__locked">
        <v-icon icon="mdi-movie-outline" size="28" aria-hidden="true" />
        <span
          v-if="hiddenText"
          class="clip__hidden"
          :data-test="`editing-clip-hidden-${file.id}`"
          >{{ hiddenText }}</span
        >
      </div>
    </div>
    <p class="clip__name">{{ label }}</p>
    <p class="clip__meta">
      {{ (file.container ?? '').toUpperCase() }}
      <template v-if="file.bytes !== null"> · {{ formatFileSize(file.bytes) }}</template>
    </p>
    <p
      v-if="cannotPlay"
      class="clip__cannot"
      role="status"
      :data-test="`editing-clip-cannot-${file.id}`"
    >
      {{ t('app.editing.job.cannotPlay') }}
    </p>
    <v-btn
      v-if="canDownload"
      size="x-small"
      variant="text"
      prepend-icon="mdi-download"
      class="clip__dl text-none"
      :data-test="`editing-clip-download-${file.id}`"
      @click="emit('download', file.id)"
    >
      {{ t('app.editing.job.download') }}
    </v-btn>
  </div>
</template>

<style scoped>
/*
 * PL-7.1 walk fix A3: frame 02's clip tile is 104 x 150 with a 30px dark play disc (it was 112 wide at 9:16, about 200 tall, which
 * left a large empty band beside the script text). Thumbnails and clip length are not stored, so the tile stays a plain surface.
 */
.clip {
  width: 104px;
  flex-shrink: 0;
}
.clip__frame {
  width: 104px;
  height: 150px;
  border-radius: 8px;
  overflow: hidden;
  background: rgb(var(--v-theme-surface-bright));
  display: flex;
  align-items: center;
  justify-content: center;
}
.clip__disc {
  width: 30px;
  height: 30px;
  border-radius: 15px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  /* Frame 02's play disc: the page's own background at 55 % over the clip, the icon in the surface's text colour. */
  background: rgba(var(--v-theme-background), 0.55);
  color: rgb(var(--v-theme-on-surface));
}
.clip__video {
  width: 100%;
  height: 100%;
  object-fit: cover;
  background: rgb(var(--v-theme-on-surface));
}
.clip__play {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: rgb(var(--v-theme-on-surface));
  cursor: pointer;
}
.clip__locked {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 8px;
  text-align: center;
}
.clip__locked .v-icon {
  opacity: 0.5;
}
.clip__hidden {
  font-size: 12px;
  line-height: 16px;
}
.clip__name {
  margin: 6px 0 0;
  font-size: 12px;
  line-height: 16px;
  word-break: break-all;
}
.clip__meta {
  margin: 2px 0 0;
  font-size: 12px;
  line-height: 16px;
  color: rgb(var(--v-theme-text-tertiary));
}
.clip__cannot {
  margin: 4px 0 0;
  font-size: 11px;
  line-height: 14px;
  color: rgb(var(--v-theme-warning));
}
.clip__dl {
  margin-left: -8px;
}
</style>
