<script setup lang="ts">
/**
 * PL-3.3 — one reference image of a frozen version: the thumbnail (read through the app's own authentication, shown from a blob URL)
 * and the file name. It has no remove button and cannot be replaced: a version is read-only.
 */
import type { ScriptImage } from '@catalyst/api-client'

import { useAuthenticatedImage } from '../composables/useAuthenticatedImage'

const props = defineProps<{ image: ScriptImage }>()
// A picture sent before its thumbnail was made has none in the version for good, so the file itself is shown then.
const { url, failed } = useAuthenticatedImage(() =>
  props.image.has_thumbnail ? props.image.thumbnail_url : props.image.file_url,
)
</script>

<template>
  <figure class="fimg" data-test="version-image">
    <div class="fimg__box">
      <img v-if="url" :src="url" :alt="image.original_filename" class="fimg__img" />
      <v-icon
        v-else
        :icon="failed ? 'mdi-image-broken-variant' : 'mdi-image-outline'"
        size="20"
        class="fimg__ph"
      />
    </div>
    <figcaption class="fimg__name" :title="image.original_filename">
      {{ image.original_filename }}
    </figcaption>
  </figure>
</template>

<style scoped>
.fimg {
  display: flex;
  flex-direction: column;
  gap: 4px;
  width: 104px;
  margin: 0;
}
.fimg__box {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 104px;
  height: 68px;
  overflow: hidden;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 6px;
  background: rgb(var(--v-theme-surface-bright));
}
.fimg__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.fimg__ph {
  color: rgb(var(--v-theme-on-surface-variant));
}
.fimg__name {
  overflow: hidden;
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: rgb(var(--v-theme-text-tertiary, var(--v-theme-on-surface-variant)));
}
</style>
