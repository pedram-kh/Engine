<script setup lang="ts">
/**
 * PL-7.2 walk fix B1 (Pedram, 2026-12-08; replaces PL-7.1 walk fix A4's comments bar) — the questions of one editing job, in the
 * strategy steps' amber Notes panel: `NotesPanel` (title with its icon, the chip at the top right, the list, the input and its
 * button) and its expand control, which opens the same thread in `NotesSheet`, the tall side panel over the page; its own control
 * closes it again. The chip says who shares the thread: "Shared with the editor" on the agency's side, "Shared with the agency" on
 * the editor's side (never "Internal"). The thread itself is `EditingQuestionsThread` (same calls, limits and count as before).
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import NotesPanel from '@/modules/strategy/components/NotesPanel.vue'
import NotesSheet from '@/modules/strategy/components/NotesSheet.vue'
import EditingQuestionsThread from '@/modules/editing/components/EditingQuestionsThread.vue'

const props = defineProps<{
  jobId: string
  /** Who reads this: the agency's team ("Shared with the editor") or the editor ("Shared with the agency"). */
  side: 'agency' | 'editor'
  readOnly?: boolean
}>()
const emit = defineEmits<{ gone: [] }>()

const { t } = useI18n()

const expanded = ref(false)
const draft = ref('')
const count = ref<number | null>(null)
const panel = ref<{ focusExpand: () => void } | null>(null)

const title = computed(() =>
  count.value === null
    ? t('app.editing.thread.title')
    : t('app.editing.thread.titleCount', { count: count.value }),
)
const chip = computed(() =>
  props.side === 'agency'
    ? t('app.editing.thread.sharedWithEditor')
    : t('app.editing.thread.sharedWithAgency'),
)

// A different job starts closed and empty.
watch(
  () => props.jobId,
  () => {
    expanded.value = false
    draft.value = ''
    count.value = null
  },
)
// Focus goes back to the control that opened the larger view.
watch(expanded, async (open, was) => {
  if (was && !open) {
    await nextTick()
    panel.value?.focusExpand()
  }
})
</script>

<template>
  <div class="editing-questions" data-test="editing-questions">
    <NotesPanel
      ref="panel"
      :title="title"
      :chip="chip"
      chip-icon="mdi-account-multiple-outline"
      :expanded="expanded"
      stacked
      test-id="questions-panel"
      @expand="expanded = true"
    >
      <EditingQuestionsThread
        :key="jobId"
        v-model:draft="draft"
        :job-id="jobId"
        :read-only="readOnly === true"
        @count="(n: number) => (count = n)"
        @gone="emit('gone')"
      />
    </NotesPanel>
    <NotesSheet
      v-if="expanded"
      v-model="expanded"
      from-panel
      :title="title"
      :chip="chip"
      chip-icon="mdi-account-multiple-outline"
      test-id="questions-sheet"
    >
      <EditingQuestionsThread
        :key="jobId"
        v-model:draft="draft"
        :job-id="jobId"
        :read-only="readOnly === true"
        @count="(n: number) => (count = n)"
        @gone="emit('gone')"
      />
    </NotesSheet>
  </div>
</template>
