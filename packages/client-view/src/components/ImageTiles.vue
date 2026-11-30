<script setup lang="ts">
/** Picture tiles (thumbnail, zoom badge, file name) and the viewer they open. Several tiles never share a template ref. */
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi, CvImageSpec } from '../api'
import type { CvImageRef } from '../types'
import CvImage from './CvImage.vue'
import ImageViewer, { type ViewerItem } from './ImageViewer.vue'

const props = defineProps<{
  api: ClientViewApi
  images: CvImageRef[]
  /** Builds the request for one picture of the owner (a concept or a script). */
  specOf: (image: CvImageRef, thumbnail: boolean) => CvImageSpec
  wide?: boolean
}>()
const emit = defineEmits<{ unauthorized: [] }>()
const { t } = useI18n()

const open = ref<number | null>(null)

function items(): ViewerItem[] {
  return props.images.map((i) => ({ spec: props.specOf(i, false), name: i.filename }))
}
</script>

<template>
  <ul class="cv-tiles" data-test="cv-tiles">
    <li
      v-for="(image, i) in images"
      :key="image.id"
      class="cv-tile"
      :class="{ 'cv-tile--wide': wide }"
    >
      <button
        type="button"
        class="cv-tile__btn"
        :aria-label="t('cv.images.open', { name: image.filename })"
        data-test="cv-tile"
        @click="open = i"
      >
        <CvImage
          :api="api"
          :spec="specOf(image, image.has_thumbnail)"
          :alt="image.filename"
          @unauthorized="emit('unauthorized')"
        />
        <span class="cv-tile__zoom" aria-hidden="true"
          ><span class="mdi mdi-magnify-plus-outline"></span
        ></span>
      </button>
      <span class="cv-tile__name">{{ image.filename }}</span>
    </li>
  </ul>
  <ImageViewer
    v-if="open !== null"
    :api="api"
    :items="items()"
    :start="open"
    @close="open = null"
    @unauthorized="emit('unauthorized')"
  />
</template>
