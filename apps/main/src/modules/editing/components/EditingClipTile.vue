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

const props = defineProps<{
  file: EditingFootageFile
  label: string
  canDownload: boolean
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
        class="clip__video"
        :src="url"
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
        <v-progress-circular v-if="loading" indeterminate size="24" />
        <v-icon v-else icon="mdi-play-circle" size="40" />
      </button>
      <div v-else class="clip__locked">
        <v-icon icon="mdi-movie-outline" size="28" />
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
.clip {
  width: 112px;
  flex-shrink: 0;
}
.clip__frame {
  width: 112px;
  aspect-ratio: 9 / 16;
  border-radius: 8px;
  overflow: hidden;
  background: rgba(var(--v-theme-on-surface), 0.08);
  display: flex;
  align-items: center;
  justify-content: center;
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
  opacity: 0.5;
}
.clip__name {
  margin: 6px 0 0;
  font-size: 12px;
  line-height: 16px;
  word-break: break-all;
}
.clip__meta {
  margin: 2px 0 0;
  font-size: 11px;
  line-height: 14px;
  opacity: 0.6;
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
