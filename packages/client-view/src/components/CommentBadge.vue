<script setup lang="ts">
/**
 * PL-5.1 (B2): the comment badge ON a thing (a hook, a line, a picture tile, a concept, a creator): a speech bubble with the number of
 * open comments on exactly that part. A click opens that part's group in the panel. Without a store (a page that cannot comment) it
 * draws nothing; the count is zero-safe (the bubble alone invites a first comment).
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { useCommentStore, type CommentStore } from '../commentStore'

const props = defineProps<{ part: string; label?: string; store?: CommentStore | null }>()
const { t } = useI18n()
const injected = useCommentStore()
const store = computed(() => props.store ?? injected)
const count = computed(() => store.value?.countOf(props.part).open ?? 0)
const title = computed(() =>
  t('cv.comments.badge', { count: count.value, part: props.label ?? '' }),
)
</script>

<template>
  <button
    v-if="store && store.enabled.value && !store.preview.value"
    type="button"
    class="cv-cbadge"
    :class="{ 'cv-cbadge--has': count > 0, 'cv-cbadge--agency': store.variant === 'agency' }"
    :title="title"
    :aria-label="title"
    data-test="cv-badge"
    :data-part="part"
    :data-count="count"
    @click.stop="store.openPart(part)"
  >
    <span
      class="mdi"
      :class="count > 0 ? 'mdi-comment-text' : 'mdi-comment-plus-outline'"
      aria-hidden="true"
    ></span>
    <span v-if="count > 0" class="cv-cbadge__n" data-test="cv-badge-count">{{ count }}</span>
  </button>
</template>
