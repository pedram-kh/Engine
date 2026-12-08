<script setup lang="ts">
/**
 * PL-7.1 walk fix A4 (Pedram's ruling 2026-12-08) — the questions of one editing job, on the editor's job page and on the agency's
 * Editing page. It is the strategy and script steps' own comments panel, `CommentsBox` from `@catalyst/client-view`: one button with
 * the number of questions that opens and closes the panel, which grows with the thread. `flat` (no reply, nothing to resolve) and
 * `variant="team"` (the agency's theme, no "Visible to the client" label). The calls are the job's own (`questionsApi.ts`); there is
 * no new behaviour. Replaces `EditingThread.vue`.
 */
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CommentsBox, registerClientViewMessages } from '@catalyst/client-view'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { editingQuestionsApi, jobQuestionsAnchor } from '@/modules/editing/questionsApi'

/** The API's limit for one question (`EditingMessages`: 1 to 2000 characters). */
const MAX = 2000

const props = defineProps<{ jobId: string; readOnly?: boolean; startOpen?: boolean }>()
const emit = defineEmits<{ gone: [] }>()

const { t, locale, mergeLocaleMessage } = useI18n()
const agencyStore = useAgencyStore()

// The panel's own strings (`cv.*`), merged into this app's i18n as the strategy and script panels do (English at once, then the
// chosen language; merging twice is harmless).
const target = { global: { mergeLocaleMessage } }
void registerClientViewMessages(target, locale.value)
watch(locale, (next) => void registerClientViewMessages(target, next))

const api = computed(() =>
  agencyStore.currentAgencyId === null
    ? null
    : editingQuestionsApi({
        agencyId: agencyStore.currentAgencyId,
        jobId: props.jobId,
        formerName: t('app.editing.thread.former'),
        readOnly: props.readOnly === true,
      }),
)
const anchor = computed(() => jobQuestionsAnchor(props.jobId))
const texts = computed(() => ({
  title: t('app.editing.thread.title'),
  none: t('app.editing.thread.empty'),
  newComment: t('app.editing.thread.label'),
  placeholder: t('app.editing.thread.label'),
  deleted: t('app.editing.thread.removed'),
}))
</script>

<template>
  <div class="editing-questions" data-test="editing-questions">
    <CommentsBox
      v-if="api"
      :key="jobId"
      :api="api"
      :anchor="anchor"
      variant="team"
      flat
      eager
      :start-open="startOpen === true"
      :read-only="readOnly === true"
      :max="MAX"
      :texts="texts"
      @gone="emit('gone')"
    />
  </div>
</template>
