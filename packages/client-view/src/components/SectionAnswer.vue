<script setup lang="ts">
/**
 * PL-5.1: Approve section / Request changes and the comments of a whole section (USPs per wave, personas and matrix per market). No frame draws this: it
 * is the concept footer's design, placed under the section. A section answer is shown to the agency; it never finishes a step.
 */
import { computed } from 'vue'

import type { ClientViewApi } from '../api'
import type { CvFacts } from '../types'
import AnswerBar from './AnswerBar.vue'
import CommentsBox from './CommentsBox.vue'

const props = defineProps<{
  api: ClientViewApi
  section: 'usps' | 'personas' | 'matrix'
  market: string | null
  facts: CvFacts
}>()
const emit = defineEmits<{ changed: []; gone: []; unauthorized: [] }>()

const newest = computed(() => props.facts.history[0] ?? null)
const standing = computed(() =>
  newest.value === null || newest.value.status === 'withdrawn'
    ? 'awaiting'
    : newest.value.status === 'approved'
      ? 'approved'
      : 'negative',
)
</script>

<template>
  <div class="cv-sectionanswer" data-test="cv-section-answer">
    <AnswerBar
      :api="api"
      kind="section"
      :target="{ kind: 'section', section, market }"
      :standing="standing"
      :at="standing === 'awaiting' ? null : (newest?.answered_at ?? null)"
      :by="standing === 'awaiting' ? null : (newest?.by ?? null)"
      @changed="emit('changed')"
      @gone="emit('gone')"
      @unauthorized="emit('unauthorized')"
    />
    <CommentsBox
      :api="api"
      :anchor="{ kind: 'section', section, market }"
      :counts="facts.comments"
      @changed="emit('changed')"
      @gone="emit('gone')"
      @unauthorized="emit('unauthorized')"
    />
  </div>
</template>
