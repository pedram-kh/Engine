<script setup lang="ts">
import { CommentsBox, questionAnchor } from '@catalyst/client-view'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { questionCommentsApi } from '@/questionnaire/comments'

/** The comments on one question, in the PL-5 look (the shared comment panel): add, reply, resolve. Plain text only. */
const props = defineProps<{ questionKey: string; open: number }>()
const emit = defineEmits<{ changed: []; unauthorized: [] }>()
const { t } = useI18n()
const anchor = computed(() => questionAnchor(props.questionKey))
</script>

<template>
  <div class="qn-comments" :data-test="`q-${questionKey}-comments`">
    <CommentsBox
      :api="questionCommentsApi"
      :anchor="anchor"
      :counts="{ open, resolved: 0 }"
      :whole-label="t('cv.q.comments.whole')"
      @changed="emit('changed')"
      @unauthorized="emit('unauthorized')"
    />
  </div>
</template>

<style scoped>
.qn-comments {
  margin-top: 8px;
}
</style>
