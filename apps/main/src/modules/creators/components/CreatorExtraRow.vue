<script setup lang="ts">
/**
 * PL-6X.1 — one extra file of a script: what it is, how big, a note of up to 300 characters ("Saved" beside it) and Remove. The note is
 * saved when she leaves the box and a moment after she stops typing; nothing here holds the file or a link.
 */
import type { FootageExtraItem } from '@catalyst/api-client'
import { formatFileSize } from '@catalyst/api-client'
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { NoteStatus } from '../footage/useCreatorExtras'

const props = defineProps<{
  item: FootageExtraItem
  /** She may still change it (editing has not started). */
  open: boolean
  noteMax: number
  status: NoteStatus | undefined
  removeError: string | undefined
}>()
const emit = defineEmits<{ note: [text: string]; remove: [] }>()
const { t } = useI18n()

const text = ref(props.item.note ?? '')
watch(
  () => props.item.note,
  (v, was) => {
    // Words typed and not saved yet stay when the page refreshes itself (staging walk B10).
    if (text.value !== (was ?? '')) return
    text.value = v ?? ''
  },
)
const SAVE_AFTER_MS = 800
let timer: ReturnType<typeof setTimeout> | null = null
function flush(): void {
  if (timer !== null) clearTimeout(timer)
  timer = null
  if (text.value !== (props.item.note ?? '')) emit('note', text.value)
}
watch(text, () => {
  if (text.value === (props.item.note ?? '')) return
  if (timer !== null) clearTimeout(timer)
  timer = setTimeout(flush, SAVE_AFTER_MS)
})
onBeforeUnmount(flush)
</script>

<template>
  <li class="cxr" :data-testid="`extra-${item.id}`" :data-kind="item.kind">
    <div class="cxr__top">
      <span class="cxr__kind" data-testid="extra-kind">{{
        t(`creator.ui.footage.extras.kind.${item.kind}`)
      }}</span>
      <span class="cxr__name" data-testid="extra-name">{{ item.name ?? '' }}</span>
      <span v-if="item.bytes !== null" class="cxr__size">{{ formatFileSize(item.bytes) }}</span>
      <v-btn
        v-if="open"
        size="small"
        variant="text"
        color="error"
        data-testid="extra-remove"
        @click="emit('remove')"
        >{{ t('creator.ui.footage.extras.remove') }}</v-btn
      >
    </div>
    <p v-if="removeError" class="cxr__err" role="alert" data-testid="extra-remove-error">
      {{ t(`creator.ui.footage.errors.${removeError}`) }}
    </p>
    <!-- PL-7.3 walk C9: once extra files are closed the note is plain text, not a box that looks editable. -->
    <div
      v-if="!open && (item.note ?? '').trim() !== ''"
      class="cxr__note"
      data-testid="extra-note-text"
    >
      <!-- R.5.18 (tech-debt 164): a closed note is not optional any more; it reads "Your note". -->
      <span class="cxr__notelabel">{{ t('creator.ui.footage.extras.noteClosed') }}</span>
      <p class="cxr__notebody">{{ item.note }}</p>
    </div>
    <template v-if="open">
      <v-textarea
        v-model="text"
        :label="t('creator.ui.footage.extras.note')"
        variant="outlined"
        density="compact"
        rows="1"
        auto-grow
        hide-details="auto"
        :maxlength="noteMax"
        :counter="noteMax"
        data-testid="extra-note"
        @blur="flush"
      />
      <span
        class="cxr__status"
        :class="status ? `cxr__status--${status}` : ''"
        role="status"
        aria-live="polite"
        data-testid="extra-note-status"
        :data-status="status ?? 'idle'"
        >{{ status ? t(`creator.ui.footage.extras.noteStatus.${status}`) : '' }}</span
      >
    </template>
  </li>
</template>

<style scoped>
.cxr {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px 12px;
  list-style: none;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
  min-width: 0;
}
.cxr__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
}
.cxr__kind {
  font-size: 12px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 999px;
  background: color-mix(in srgb, rgb(var(--v-theme-primary)) 12%, transparent);
}
.cxr__name {
  flex: 1 1 120px;
  min-width: 0;
  font-size: 13px;
  overflow-wrap: anywhere;
}
.cxr__size {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cxr__err {
  margin: 0;
  font-size: 13px;
  color: rgb(var(--v-theme-error));
}
.cxr__note {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.cxr__notelabel {
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cxr__notebody {
  margin: 0;
  font-size: 13px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.cxr__status {
  display: block;
  min-height: 16px;
  font-size: 12px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.cxr__status--saved {
  color: rgb(var(--v-theme-success));
}
.cxr__status--error {
  color: rgb(var(--v-theme-error));
}
</style>
