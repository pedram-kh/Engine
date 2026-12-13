<script setup lang="ts">
/**
 * PL-7.2 — an ad's thumbnail (ruling R3): the frame the editor's browser captured at upload, shown from a short link the read answer
 * carries. A plain placeholder when there is none, when the link is missing (not this reader's job) or when the picture fails to load.
 *
 * PL-8X (tech-debt 189): drawn on a canvas, so the signed link is never in the page's markup (`media.ts` of the player package). A new
 * link gets a new canvas, so a slow older picture never lands on it.
 */
import { ref, watch } from 'vue'
import { drawSignedImage } from '@catalyst/client-view/player'

const props = withDefaults(
  defineProps<{
    url: string | null | undefined
    label: string
    width?: number
    height?: number
  }>(),
  { width: 72, height: 128 },
)

const canvas = ref<HTMLCanvasElement | null>(null)
const broken = ref(false)
const drawn = ref(false)

watch(
  () => props.url,
  () => {
    broken.value = false
    drawn.value = false
  },
)
watch(
  canvas,
  async (el) => {
    const url = props.url
    if (el === null || !url) return
    const ok = await drawSignedImage(el, url)
    if (canvas.value !== el) return
    drawn.value = ok
    broken.value = !ok
  },
  { flush: 'post' },
)
</script>

<template>
  <div
    class="adthumb"
    :style="{ width: `${width}px`, height: `${height}px` }"
    :data-test="url && !broken ? 'ad-thumb-image' : 'ad-thumb-placeholder'"
    :data-drawn="drawn ? 'yes' : undefined"
  >
    <canvas
      v-if="url && !broken"
      ref="canvas"
      :key="url"
      :width="width * 2"
      :height="height * 2"
      role="img"
      :aria-label="label"
      class="adthumb__img"
    />
    <v-icon
      v-else
      icon="mdi-movie-open-outline"
      size="22"
      class="adthumb__icon"
      :aria-label="label"
    />
  </div>
</template>

<style scoped>
.adthumb {
  flex-shrink: 0;
  border-radius: 8px;
  overflow: hidden;
  background: rgb(var(--v-theme-surface-bright));
  display: flex;
  align-items: center;
  justify-content: center;
}
.adthumb__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.adthumb__icon {
  color: rgb(var(--v-theme-text-tertiary));
}
</style>
