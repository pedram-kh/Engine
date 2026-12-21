<script setup lang="ts">
/**
 * Staging walk C9 — a file the creator filmed again: "Re-filmed", what the agency asked for, and the earlier clip under it while it is kept
 * (until the new one is approved). The earlier clip can be played and nothing else: no approve, no re-film, no download. Its link is asked
 * for at that moment and lives only here.
 */
import type { FootageRefilmed } from '@catalyst/api-client'
import { formatDate } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'

const props = defineProps<{
  refilmed: FootageRefilmed
  scope: WaveScope
  slotId: string
  fileId: string
}>()
const { t, locale } = useI18n()

const url = ref<string | null>(null)
const loading = ref(false)
const cannotPlay = ref(false)
const audio = computed(() =>
  ['m4a', 'mp3', 'wav', 'aac'].includes((props.refilmed.clip?.container ?? '').toLowerCase()),
)

async function play(): Promise<void> {
  const clip = props.refilmed.clip
  if (clip === null) return
  loading.value = true
  cannotPlay.value = false
  try {
    url.value = (await strategyApi.footagePlayLink(props.scope, props.slotId, clip.id)).url
  } catch {
    failed()
  } finally {
    loading.value = false
  }
}
function failed(): void {
  url.value = null
  cannotPlay.value = true
}
function noPicture(e: Event): void {
  const v = e.target as HTMLVideoElement | null
  if (v !== null && v.videoWidth === 0) failed()
}
</script>

<template>
  <div class="fec" :data-test="`footage-refilmed-${fileId}`">
    <p v-if="refilmed.note" class="fec__note" :data-test="`footage-refilmed-note-${fileId}`">
      <strong>{{ t('app.strategy.footage.refilmed.asked') }}</strong>
      {{ refilmed.note }}
    </p>
    <template v-if="refilmed.clip">
      <div class="fec__row">
        <span class="fec__title">{{ t('app.strategy.footage.refilmed.earlier') }}</span>
        <span v-if="refilmed.asked_at" class="fec__when">{{
          t('app.strategy.footage.refilmed.askedOn', {
            date: formatDate(refilmed.asked_at, String(locale)),
          })
        }}</span>
        <v-btn
          v-if="url === null"
          size="small"
          variant="tonal"
          prepend-icon="mdi-play"
          class="fec__play"
          :loading="loading"
          :data-test="`footage-earlier-play-${fileId}`"
          @click="play"
          >{{ t('app.strategy.footage.refilmed.play') }}</v-btn
        >
      </div>
      <audio
        v-if="url !== null && audio"
        :src="url"
        class="fec__audio"
        controls
        autoplay
        preload="metadata"
        :data-test="`footage-earlier-audio-${fileId}`"
        @error="failed"
      />
      <video
        v-else-if="url !== null"
        :src="url"
        class="fec__video"
        controls
        autoplay
        playsinline
        preload="metadata"
        :data-test="`footage-earlier-video-${fileId}`"
        @error="failed"
        @loadeddata="noPicture"
      />
      <p v-if="cannotPlay" class="fec__cannot" role="status">
        {{ t('app.strategy.footage.refilmed.cannotPlay') }}
      </p>
    </template>
  </div>
</template>

<style scoped>
.fec {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 10px;
  border-left: 3px solid rgb(var(--v-theme-info));
  background: rgba(var(--v-theme-on-surface), 0.04);
}
.fec__note,
.fec__cannot {
  margin: 0;
  font-size: 13px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.fec__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
}
.fec__title {
  font-size: 13px;
  font-weight: 600;
}
.fec__when {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fec__play {
  margin-left: auto;
}
.fec__audio {
  width: 100%;
}
.fec__video {
  width: 100%;
  max-height: 280px;
  border-radius: 8px;
  background: black;
}
</style>
