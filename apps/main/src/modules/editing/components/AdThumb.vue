<script setup lang="ts">
/**
 * PL-7.2 — an ad's thumbnail (ruling R3): the frame the editor's browser captured at upload, shown from a short link the read answer
 * carries. A plain placeholder when there is none, when the link is missing (not this reader's job) or when the picture fails to load.
 */
import { ref, watch } from 'vue'

const props = withDefaults(
  defineProps<{
    url: string | null | undefined
    label: string
    width?: number
    height?: number
  }>(),
  { width: 72, height: 128 },
)

const broken = ref(false)
watch(
  () => props.url,
  () => {
    broken.value = false
  },
)
</script>

<template>
  <div
    class="adthumb"
    :style="{ width: `${width}px`, height: `${height}px` }"
    :data-test="url && !broken ? 'ad-thumb-image' : 'ad-thumb-placeholder'"
  >
    <img
      v-if="url && !broken"
      :src="url"
      :alt="label"
      class="adthumb__img"
      loading="lazy"
      decoding="async"
      referrerpolicy="no-referrer"
      @error="broken = true"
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
