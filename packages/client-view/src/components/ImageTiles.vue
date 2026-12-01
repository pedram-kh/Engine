<script setup lang="ts">
/** Picture tiles (thumbnail, zoom badge) and the viewer they open. The agency's file name is never sent here: pictures are "Reference picture N". Several tiles never share a template ref. */
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi, CvImageSpec } from '../api'
import type { CvImageRef } from '../types'
import { useCommentStore } from '../commentStore'
import type { CommentAnchor } from '../write'
import CommentBadge from './CommentBadge.vue'
import CvImage from './CvImage.vue'
import ImageViewer, { type ViewerItem } from './ImageViewer.vue'

const props = defineProps<{
  api: ClientViewApi
  images: CvImageRef[]
  /** Builds the request for one picture of the owner (a concept or a script). */
  specOf: (image: CvImageRef, thumbnail: boolean) => CvImageSpec
  wide?: boolean
  /** Where a comment on one picture hangs; without it the tiles do not offer comments. */
  anchorOf?: (image: CvImageRef) => CommentAnchor
}>()
const emit = defineEmits<{ unauthorized: []; changed: [] }>()
const { t } = useI18n()

const open = ref<number | null>(null)
const store = useCommentStore()

function items(): ViewerItem[] {
  return props.images.map((i, n) => ({
    spec: props.specOf(i, false),
    name: t('cv.images.alt', { number: n + 1 }),
    anchor: props.anchorOf?.(i),
    part: props.anchorOf ? `pic:${i.id}` : undefined,
  }))
}
</script>

<template>
  <ul class="cv-tiles" data-test="cv-tiles">
    <li
      v-for="(image, i) in images"
      :key="image.id"
      class="cv-tile"
      :class="{ 'cv-tile--wide': wide }"
      :data-cv-part="store && anchorOf ? store.attr(`pic:${image.id}`) : undefined"
    >
      <button
        type="button"
        class="cv-tile__btn"
        :aria-label="t('cv.images.open', { number: i + 1 })"
        data-test="cv-tile"
        @click="open = i"
      >
        <CvImage
          :api="api"
          :spec="specOf(image, image.has_thumbnail)"
          :alt="t('cv.images.alt', { number: i + 1 })"
          @unauthorized="emit('unauthorized')"
        />
        <span class="cv-tile__zoom" aria-hidden="true"
          ><span class="mdi mdi-magnify-plus-outline"></span
        ></span>
      </button>
      <span class="cv-tile__name">{{ t('cv.images.alt', { number: i + 1 }) }}</span>
      <CommentBadge
        v-if="anchorOf"
        class="cv-tile__comment"
        :part="`pic:${image.id}`"
        :label="t('cv.images.alt', { number: i + 1 })"
      />
    </li>
  </ul>
  <ImageViewer
    v-if="open !== null"
    :api="api"
    :items="items()"
    :start="open"
    @close="open = null"
    @changed="emit('changed')"
    @unauthorized="emit('unauthorized')"
  />
</template>
