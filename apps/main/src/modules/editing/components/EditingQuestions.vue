<script setup lang="ts">
/**
 * PL-7.2 walk fix B1 (Pedram, 2026-12-08; replaces PL-7.1 walk fix A4's comments bar) — the questions of one editing job, in the
 * strategy steps' amber Notes panel: `NotesPanel` (title with its icon, the chip at the top right, the list, the input and its
 * button) and its expand control, which opens the same thread in `NotesSheet`, the tall side panel over the page; its own control
 * closes it again. The chip says who shares the thread: "Shared with the editor" on the agency's side, "Shared with the agency" on
 * the editor's side (never "Internal"). The thread itself is `EditingQuestionsThread` (same calls and limits as before).
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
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
const panel = ref<{ focusExpand: () => void } | null>(null)

// The title is "Questions", without a count, as the strategy panel's "Notes" (and as before B1): with a count the title broke
// over two lines beside the longer "Shared with the agency" chip in the 340px rail (PL-7.2 Part B browser check).
const title = computed(() => t('app.editing.thread.title'))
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
  },
)
// The side panel goes to the app's root (its font and theme; no transformed box around it), or the body when there is none.
const sheetTarget: string | HTMLElement =
  (typeof document !== 'undefined' && document.querySelector<HTMLElement>('.v-application')) ||
  'body'
// Escape closes the side panel only; the Manage dialog under it stays open (window capture runs before the dialog's own key).
function onEscape(e: KeyboardEvent): void {
  if (e.key !== 'Escape' || !expanded.value) return
  e.stopImmediatePropagation()
  e.preventDefault()
  expanded.value = false
}
watch(
  expanded,
  (open) => {
    if (open) window.addEventListener('keydown', onEscape, true)
    else window.removeEventListener('keydown', onEscape, true)
  },
  { immediate: true },
)
onBeforeUnmount(() => window.removeEventListener('keydown', onEscape, true))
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
        @gone="emit('gone')"
      />
    </NotesPanel>
    <!-- Inside the agency's Manage dialog the dialog's box would hold the side panel (a fixed element inside a transformed
         box); out at the app's root it is the window's height and right side, as the strategy panel's. -->
    <Teleport :to="sheetTarget">
      <NotesSheet
        v-if="expanded"
        v-model="expanded"
        class="editing-questions__sheet"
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
          @gone="emit('gone')"
        />
      </NotesSheet>
    </Teleport>
  </div>
</template>

<style>
/* Above the agency's Manage dialog (Vuetify overlays sit at 2400). Not scoped: the side panel is teleported. */
.editing-questions__sheet.v-navigation-drawer {
  z-index: 2500 !important;
}
.editing-questions__sheet + .v-navigation-drawer__scrim,
.v-navigation-drawer__scrim:has(+ .editing-questions__sheet) {
  z-index: 2499 !important;
}
</style>
