<script setup lang="ts">
/**
 * PL-6X.1 — one extra file in the agency's review: what it is, the creator's note, and the two things the agency can do with it: SHOW it
 * (an image, a sound or a video, from a short link made on request and held only in this row's memory) and Download. HEIC is download-only.
 * No approve and no re-film here. Everything shown is plain text; the creator's file name is never sent to the agency.
 */
import type { FootageExtraItem } from '@catalyst/api-client'
import { formatFileSize } from '@catalyst/api-client'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { strategyApi, type WaveScope } from '../api/strategy.api'
import { extraShow } from '../footageLogic'

const props = defineProps<{
  scope: WaveScope
  slotId: string
  item: FootageExtraItem
  index: number
}>()
const { t } = useI18n()

const how = computed(() => extraShow(props.item))
const url = ref<string | null>(null)
const loading = ref(false)
const failed = ref<'link' | 'cannot' | null>(null)
const downloading = ref(false)

async function show(): Promise<void> {
  loading.value = true
  failed.value = null
  try {
    url.value = (
      await strategyApi.footageExtraPlayLink(props.scope, props.slotId, props.item.id)
    ).url
  } catch {
    failed.value = 'link'
  } finally {
    loading.value = false
  }
}
function hide(): void {
  url.value = null
  failed.value = null
}
function cannot(): void {
  url.value = null
  failed.value = 'cannot'
}
async function download(): Promise<void> {
  downloading.value = true
  failed.value = null
  try {
    const link = await strategyApi.footageExtraDownloadLink(
      props.scope,
      props.slotId,
      props.item.id,
    )
    // A link made on the spot, followed once, and let go.
    const a = document.createElement('a')
    a.href = link.url
    a.rel = 'noopener'
    a.download = ''
    document.body.appendChild(a)
    a.click()
    a.remove()
  } catch {
    failed.value = 'link'
  } finally {
    downloading.value = false
  }
}
</script>

<template>
  <li class="fei" :data-test="`footage-extra-${item.id}`" :data-kind="item.kind">
    <div class="fei__top">
      <span class="fei__kind" data-test="footage-extra-kind">{{
        t(`app.strategy.footage.extras.kind.${item.kind}`, { n: index })
      }}</span>
      <span v-if="item.container" class="fei__meta">{{ item.container.toUpperCase() }}</span>
      <span v-if="item.bytes !== null" class="fei__meta">{{ formatFileSize(item.bytes) }}</span>
    </div>
    <p v-if="(item.note ?? '') !== ''" class="fei__note" data-test="footage-extra-note">
      {{ item.note }}
    </p>

    <div v-if="url" class="fei__media">
      <img
        v-if="how === 'image'"
        :src="url"
        alt=""
        class="fei__img"
        data-test="footage-extra-image"
        @error="cannot"
      />
      <audio
        v-else-if="how === 'audio'"
        :src="url"
        controls
        autoplay
        preload="metadata"
        class="fei__audio"
        data-test="footage-extra-audio"
        @error="cannot"
      />
      <video
        v-else-if="how === 'video'"
        :src="url"
        controls
        autoplay
        playsinline
        preload="metadata"
        class="fei__video"
        data-test="footage-extra-video"
        @error="cannot"
      />
    </div>

    <p v-if="how === 'download_only'" class="fei__hint" data-test="footage-extra-heic">
      {{ t('app.strategy.footage.extras.heic') }}
    </p>
    <p v-if="failed === 'cannot'" class="fei__err" role="status" data-test="footage-extra-cannot">
      {{ t('app.strategy.footage.extras.cannotShow') }}
    </p>
    <p v-else-if="failed === 'link'" class="fei__err" role="alert" data-test="footage-extra-error">
      {{ t('app.strategy.footage.extras.linkFailed') }}
    </p>

    <div class="fei__actions">
      <template v-if="how !== 'download_only'">
        <v-btn
          v-if="!url"
          size="small"
          variant="outlined"
          :loading="loading"
          data-test="footage-extra-show"
          @click="show"
          >{{
            how === 'image'
              ? t('app.strategy.footage.extras.show')
              : t('app.strategy.footage.extras.play')
          }}</v-btn
        >
        <v-btn v-else size="small" variant="text" data-test="footage-extra-hide" @click="hide">{{
          t('app.strategy.footage.extras.hide')
        }}</v-btn>
      </template>
      <v-btn
        size="small"
        variant="text"
        prepend-icon="mdi-download"
        :loading="downloading"
        data-test="footage-extra-download"
        @click="download"
        >{{ t('app.strategy.footage.download') }}</v-btn
      >
    </div>
  </li>
</template>

<style scoped>
.fei {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px 12px;
  list-style: none;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  min-width: 0;
}
.fei__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
}
.fei__kind {
  font-size: 13px;
  font-weight: 700;
}
.fei__meta,
.fei__hint {
  margin: 0;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.fei__note {
  margin: 0;
  font-size: 13px;
  line-height: 1.45;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.fei__err {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-error));
}
.fei__img,
.fei__video {
  max-width: 100%;
  max-height: 360px;
  border-radius: 8px;
  background: rgb(var(--v-theme-surface-variant));
}
.fei__audio {
  width: 100%;
}
.fei__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
