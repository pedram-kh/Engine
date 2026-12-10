<script setup lang="ts">
/**
 * PL-8 Session B — an ad's thumbnail drawn on a canvas from its signed link, so the link is never in the page's markup (`media.ts`).
 * No link, or a picture that does not load: the placeholder (a film icon on a plain surface). 9:16 by default.
 */
import { onMounted, ref, watch } from 'vue'

import { drawSignedImage } from './media'

const props = withDefaults(
  defineProps<{ url: string | null; width?: number; height?: number; label?: string }>(),
  {
    width: 180,
    height: 320,
    label: '',
  },
)

const canvas = ref<HTMLCanvasElement | null>(null)
const drawn = ref(false)

async function draw(): Promise<void> {
  drawn.value = false
  const c = canvas.value
  if (c === null || props.url === null) return
  drawn.value = await drawSignedImage(c, props.url)
}

onMounted(draw)
watch(() => props.url, draw)
</script>

<template>
  <div class="cv-thumb" :aria-label="label || undefined" :role="label ? 'img' : undefined">
    <canvas
      ref="canvas"
      class="cv-thumb__canvas"
      :class="{ 'cv-thumb__canvas--on': drawn }"
      :width="width * 2"
      :height="height * 2"
      aria-hidden="true"
    />
    <v-icon v-if="!drawn" icon="mdi-filmstrip" size="28" class="cv-thumb__ph" aria-hidden="true" />
  </div>
</template>

<style scoped>
.cv-thumb {
  position: relative;
  width: 100%;
  aspect-ratio: 9 / 16;
  border-radius: 8px;
  overflow: hidden;
  background: rgba(var(--v-theme-on-surface), 0.06);
}
.cv-thumb__canvas {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
}
.cv-thumb__canvas--on {
  opacity: 1;
}
.cv-thumb__ph {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  opacity: 0.5;
}
</style>
