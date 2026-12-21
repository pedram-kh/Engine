<script setup lang="ts">
import { QuestionThread, questionAnchor } from '@catalyst/client-view'
import { computed } from 'vue'

import { questionCommentsApi } from '@/questionnaire/comments'

/** The comments on one question, in the PL-5 look (the shared comment panel): add, reply, resolve. Plain text only. */
const props = defineProps<{ questionKey: string; open: number; startOpen?: boolean }>()
const emit = defineEmits<{ changed: []; unauthorized: [] }>()
const anchor = computed(() => questionAnchor(props.questionKey))
</script>

<template>
  <div class="qn-comments" :data-test="`q-${questionKey}-comments`">
    <QuestionThread
      :api="questionCommentsApi"
      :anchor="anchor"
      :counts="{ open, resolved: 0 }"
      :start-open="startOpen === true"
      @changed="emit('changed')"
      @unauthorized="emit('unauthorized')"
    />
  </div>
</template>

<style scoped>
.qn-comments {
  margin-top: 0;
}
</style>
