<script setup lang="ts">
/**
 * PL-6.2 — one reference picture of the brief. It streams through the authenticated route (the bytes are fetched with the
 * creator's own session and shown from a blob URL that is revoked when the tile goes), never as a plain `<img src>` to the API.
 */
import type { CreatorBriefImage } from '@catalyst/api-client'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { useAuthenticatedImage } from '@/modules/strategy/composables/useAuthenticatedImage'

const props = defineProps<{ image: CreatorBriefImage; label: string }>()
const { t } = useI18n()
const { url, failed } = useAuthenticatedImage(
  () => props.image.thumbnail_url ?? props.image.file_url,
)
const shown = computed(() => url.value !== null)
</script>

<template>
  <figure class="cbi" :data-test="`brief-image-${image.id}`">
    <img v-if="shown" class="cbi__img" :src="url ?? undefined" :alt="label" loading="lazy" />
    <span v-else-if="failed" class="cbi__miss" role="img" :aria-label="label">{{
      t('creator.ui.brief.imageFailed')
    }}</span>
    <span v-else class="cbi__wait" aria-hidden="true" />
  </figure>
</template>

<style scoped>
.cbi {
  margin: 0;
  width: 96px;
  height: 96px;
  flex: none;
  border-radius: 10px;
  overflow: hidden;
  background: rgb(var(--v-theme-surface-bright));
  display: flex;
  align-items: center;
  justify-content: center;
}
.cbi__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.cbi__miss {
  padding: 6px;
  font-size: 11px;
  text-align: center;
  color: rgb(var(--v-theme-on-surface-variant));
}
</style>
