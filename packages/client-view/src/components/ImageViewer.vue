<script setup lang="ts">
/**
 * Full-size picture viewer: a modal dialog with next and previous, Escape, Tab kept inside, and the focus handed back to what opened it.
 * Shows the full file (not the thumbnail), with the file name as caption and alternative text.
 */
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi, CvImageSpec } from '../api'
import { useCommentStore } from '../commentStore'
import type { CommentAnchor } from '../write'
import CommentsBox from './CommentsBox.vue'
import CvImage from './CvImage.vue'

export interface ViewerItem {
  spec: CvImageSpec
  name: string
  /** Where a comment on this picture hangs (PL-5.1); none in a place that cannot comment. */
  anchor?: CommentAnchor
  /** The part key of this picture in the comment store (`pic:<id>`). */
  part?: string
}

const props = defineProps<{ api: ClientViewApi; items: ViewerItem[]; start: number }>()
const emit = defineEmits<{ close: []; unauthorized: []; changed: [] }>()
const { t } = useI18n()

const index = ref(Math.min(Math.max(props.start, 0), Math.max(props.items.length - 1, 0)))
const dialog = ref<HTMLElement | null>(null)
const store = useCommentStore()
let opener: HTMLElement | null = null
/** The page behind does not scroll while the viewer is open (staging walk B7: its scrollbar moved nothing the person could see). */
let pageOverflow = ''

function current(): ViewerItem | undefined {
  return props.items[index.value]
}
function showPanel(): boolean {
  const c = current()
  return store !== null && c?.part !== undefined && c.anchor !== undefined
}
function step(by: number): void {
  const n = props.items.length
  if (n < 2) return
  index.value = (index.value + by + n) % n
}
function onKey(e: KeyboardEvent): void {
  if (e.key === 'Escape') {
    // handled once, by the document listener
  } else if (e.key === 'ArrowRight') step(1)
  else if (e.key === 'ArrowLeft') step(-1)
  else if (e.key === 'Tab') {
    const nodes = Array.from(dialog.value?.querySelectorAll<HTMLElement>('button, textarea') ?? [])
    if (nodes.length === 0) return
    const first = nodes[0] as HTMLElement
    const last = nodes[nodes.length - 1] as HTMLElement
    const active = document.activeElement
    if (e.shiftKey && active === first) {
      e.preventDefault()
      last.focus()
    } else if (!e.shiftKey && active === last) {
      e.preventDefault()
      first.focus()
    }
  }
}

/** Escape closes the viewer wherever the focus is (after a send the focused button is gone, and the focus falls to the page). */
function onDocumentKey(e: KeyboardEvent): void {
  if (e.key === 'Escape' && !e.defaultPrevented) {
    e.preventDefault()
    emit('close')
  }
}

onMounted(async () => {
  pageOverflow = document.documentElement.style.overflow
  document.documentElement.style.overflow = 'hidden'
  document.addEventListener('keydown', onDocumentKey)
  opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
  await nextTick()
  dialog.value?.querySelector<HTMLElement>('[data-test="cv-viewer-close"]')?.focus()
})
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onDocumentKey)
  document.documentElement.style.overflow = pageOverflow
  if (opener !== null && opener.isConnected) opener.focus()
})
</script>

<template>
  <div
    ref="dialog"
    class="cv-viewer"
    role="dialog"
    aria-modal="true"
    :aria-label="t('cv.images.viewer')"
    data-test="cv-viewer"
    @keydown="onKey"
    @click.self="emit('close')"
  >
    <button
      type="button"
      class="cv-viewer__btn cv-viewer__close"
      :aria-label="t('cv.images.close')"
      data-test="cv-viewer-close"
      @click="emit('close')"
    >
      <span class="mdi mdi-close" aria-hidden="true"></span>
    </button>
    <div class="cv-viewer__main" :class="{ 'cv-viewer__main--panel': showPanel() }">
      <div v-if="current()" class="cv-viewer__stage" data-test="cv-viewer-stage">
        <CvImage
          :key="current()?.name + String(index)"
          :api="api"
          :spec="current()!.spec"
          :alt="current()!.name"
          class="cv-viewer__img"
          @unauthorized="emit('unauthorized')"
        />
      </div>
      <aside v-if="showPanel()" class="cv-viewer__comments" data-test="cv-viewer-comments">
        <CommentsBox
          :key="`${current()?.name}${index}`"
          :api="api"
          :anchor="current()!.anchor!"
          :store="store!"
          :only="current()!.part"
          :whole-label="current()!.name"
          @changed="emit('changed')"
          @unauthorized="emit('unauthorized')"
        />
      </aside>
    </div>
    <div class="cv-viewer__bar">
      <button
        v-if="items.length > 1"
        type="button"
        class="cv-viewer__btn"
        :aria-label="t('cv.images.previous')"
        data-test="cv-viewer-prev"
        @click="step(-1)"
      >
        <span class="mdi mdi-chevron-left" aria-hidden="true"></span>
      </button>
      <span data-test="cv-viewer-caption">{{ current()?.name }}</span>
      <button
        v-if="items.length > 1"
        type="button"
        class="cv-viewer__btn"
        :aria-label="t('cv.images.next')"
        data-test="cv-viewer-next"
        @click="step(1)"
      >
        <span class="mdi mdi-chevron-right" aria-hidden="true"></span>
      </button>
    </div>
  </div>
</template>
