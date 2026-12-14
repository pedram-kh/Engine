<script setup lang="ts">
/**
 * PL-7.3 Stage 2 — the comments of one version, in time order (frame 15's list and frame 06's checklist): the author with their
 * initials, the time code (a button: jump there), a "Drawing" mark, the text, and the editor's "done" tick. The tick is a checkbox
 * only where the server allows it (`can.tick`: the job's editor); for everyone else a done comment shows a read-only check and its
 * text struck through, as frame 06. The author may edit or remove their own comment while the server allows it (`can.edit`,
 * `can.remove`). A removed comment keeps its place ("Comment removed"); a person whose account is gone is "a former team member".
 *
 * PL-7.3 walk C1: each comment carries its replies (`ReplyThread`); the counts and the All / Open / Done filter count comments, never
 * replies. `readonly` (C2, an earlier version's comments): no tick box, no Edit or Remove, no reply; the editor's tick shows as a check.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EDITING_COMMENT_LIMITS, type EditingComment } from '@catalyst/api-client'

import type { ReviewPlayerApi } from './api'
import ReplyThread from './ReplyThread.vue'
import { commentsShown, formatTimecode, initials, type CommentFilter } from './reviewMath'

const props = defineProps<{
  comments: readonly EditingComment[]
  activeId: string | null
  busyId: string | null
  /** For the replies' own calls. Absent: the replies are shown read only. */
  api?: ReviewPlayerApi | null
  readonly?: boolean
  /** The prefix of every `data-test` (two lists can be on one page). */
  testPrefix?: string
  /** Another title for the list (the editor's own comments, PL-9.1 walk F3). Translated by the page. */
  title?: string
  /** Hide the header (title and filter): the earlier version's fold draws its own. */
  bare?: boolean
  /** Other words on every comment's Reply button and its box (the agency's reply to the brand, R.X.19). Translated by the page. */
  replyLabel?: string
  replyFieldLabel?: string
}>()
const filter = defineModel<CommentFilter>('filter', { default: 'all' })
const emit = defineEmits<{
  jump: [comment: EditingComment]
  tick: [comment: EditingComment, done: boolean]
  edit: [comment: EditingComment, body: string]
  remove: [comment: EditingComment]
  update: [comment: EditingComment]
  error: [key: string]
}>()

const p = computed(() => props.testPrefix ?? 'review')
const locked = computed(() => props.readonly === true)

const { t } = useI18n()

const shown = computed(() => commentsShown(props.comments, filter.value ?? 'all'))
const counts = computed(() => ({
  all: props.comments.filter((c) => !c.removed).length,
  open: props.comments.filter((c) => !c.removed && !c.done).length,
  done: props.comments.filter((c) => !c.removed && c.done).length,
}))

const editing = ref<string | null>(null)
const draft = ref('')
const confirmRemove = ref<string | null>(null)

function startEdit(c: EditingComment): void {
  editing.value = c.id
  draft.value = c.body ?? ''
}

function saveEdit(c: EditingComment): void {
  const body = draft.value.trim()
  if (body === '' || body.length > EDITING_COMMENT_LIMITS.length) return
  emit('edit', c, body)
  editing.value = null
}

function author(c: EditingComment): string {
  return c.author?.name ?? t('cv.player.former')
}

/**
 * Walk fix: a click anywhere on a comment (its text, its author, its "Drawing" label) jumps to its moment and shows its drawing, as
 * the brief says; its own controls (the tick, Edit, Remove, the edit box) keep their job. The time chip stays the keyboard control.
 */
function onItemClick(e: MouseEvent, c: EditingComment): void {
  if (editing.value === c.id) return
  const target = e.target as HTMLElement | null
  if (target?.closest('button, a, input, textarea, label, .v-selection-control') != null) return
  emit('jump', c)
}
</script>

<template>
  <div class="comment-list" :data-test="`${p}-comments`">
    <div v-if="bare !== true" class="comment-list__head">
      <span class="comment-list__title">{{ title ?? t('cv.player.comments.all') }}</span>
      <div class="comment-list__filter" role="group" :aria-label="t('cv.player.comments.filter')">
        <button
          v-for="f in ['all', 'open', 'done'] as const"
          :key="f"
          type="button"
          class="comment-list__filter-btn"
          :class="{ 'comment-list__filter-btn--on': filter === f }"
          :aria-pressed="filter === f"
          :data-test="`review-filter-${f}`"
          @click="filter = f"
        >
          {{ t(`cv.player.comments.filters.${f}`, { n: counts[f] }) }}
        </button>
      </div>
    </div>

    <p v-if="shown.length === 0" class="comment-list__empty" data-test="review-comments-empty">
      {{ comments.length === 0 ? t('cv.player.comments.none') : t('cv.player.comments.noneHere') }}
    </p>

    <article
      v-for="c in shown"
      :key="c.id"
      class="comment-list__item"
      :class="{
        'comment-list__item--active': activeId === c.id,
        'comment-list__item--done': c.done,
      }"
      :data-test="`${p}-comment-${c.id}`"
      :data-done="c.done ? 'yes' : 'no'"
      @click="(e: MouseEvent) => onItemClick(e, c)"
    >
      <div class="comment-list__row">
        <v-checkbox-btn
          v-if="c.can.tick && !locked"
          :model-value="c.done"
          density="compact"
          color="primary"
          :disabled="busyId === c.id"
          :aria-label="t('cv.player.comments.tick', { time: formatTimecode(c.at_ms) })"
          :data-test="`review-tick-${c.id}`"
          @update:model-value="(v: boolean | null) => emit('tick', c, v === true)"
        />
        <span
          v-else-if="c.done"
          class="comment-list__done"
          :title="t('cv.player.comments.doneByEditor')"
          :data-test="`review-done-${c.id}`"
        >
          <v-icon icon="mdi-check" size="14" />
        </span>
        <button
          type="button"
          class="comment-list__time"
          :aria-label="t('cv.player.comments.jump', { time: formatTimecode(c.at_ms) })"
          :data-test="`review-comment-time-${c.id}`"
          @click="emit('jump', c)"
        >
          {{ formatTimecode(c.at_ms) }}
        </button>
        <span class="comment-list__avatar" aria-hidden="true">{{ initials(c.author?.name) }}</span>
        <span class="comment-list__author" :data-test="`review-comment-author-${c.id}`">{{
          author(c)
        }}</span>
        <span v-if="c.author?.is_editor" class="comment-list__tag">{{
          t('cv.player.comments.editorTag')
        }}</span>
        <span
          v-if="c.drawing !== null && !c.removed"
          class="comment-list__drawing"
          :data-test="`review-comment-drawing-${c.id}`"
        >
          <v-icon icon="mdi-draw" size="12" /> {{ t('cv.player.comments.drawing') }}
        </span>
      </div>

      <p v-if="c.removed" class="comment-list__body comment-list__body--removed">
        {{ t('cv.player.comments.removed') }}
      </p>
      <template v-else-if="editing === c.id">
        <v-textarea
          v-model="draft"
          rows="2"
          auto-grow
          density="compact"
          variant="outlined"
          hide-details="auto"
          :counter="EDITING_COMMENT_LIMITS.length"
          :maxlength="EDITING_COMMENT_LIMITS.length"
          :label="t('cv.player.comments.editLabel')"
          :data-test="`review-comment-edit-input-${c.id}`"
        />
        <div class="comment-list__actions">
          <v-btn
            size="small"
            variant="tonal"
            color="primary"
            class="text-none"
            :disabled="draft.trim() === ''"
            :data-test="`review-comment-save-${c.id}`"
            @click="saveEdit(c)"
          >
            {{ t('cv.player.comments.save') }}
          </v-btn>
          <v-btn size="small" variant="text" class="text-none" @click="editing = null">
            {{ t('cv.player.comments.cancel') }}
          </v-btn>
        </div>
      </template>
      <p v-else class="comment-list__body" :data-test="`review-comment-body-${c.id}`">
        {{ c.body }}
        <span v-if="c.edited_at" class="comment-list__edited">{{
          t('cv.player.comments.edited')
        }}</span>
      </p>

      <div
        v-if="!locked && !c.removed && editing !== c.id && (c.can.edit || c.can.remove)"
        class="comment-list__actions"
      >
        <button
          v-if="c.can.edit"
          type="button"
          class="comment-list__link"
          :data-test="`review-comment-edit-${c.id}`"
          @click="startEdit(c)"
        >
          {{ t('cv.player.comments.edit') }}
        </button>
        <template v-if="c.can.remove">
          <button
            v-if="confirmRemove !== c.id"
            type="button"
            class="comment-list__link"
            :data-test="`review-comment-remove-${c.id}`"
            @click="confirmRemove = c.id"
          >
            {{ t('cv.player.comments.remove') }}
          </button>
          <span v-else class="comment-list__confirm">
            {{ t('cv.player.comments.removeAsk') }}
            <button
              type="button"
              class="comment-list__link comment-list__link--danger"
              :data-test="`review-comment-remove-yes-${c.id}`"
              @click="((confirmRemove = null), emit('remove', c))"
            >
              {{ t('cv.player.comments.removeYes') }}
            </button>
            <button type="button" class="comment-list__link" @click="confirmRemove = null">
              {{ t('cv.player.comments.cancel') }}
            </button>
          </span>
        </template>
      </div>

      <ReplyThread
        :api="api ?? null"
        :comment="c"
        :readonly="locked || api == null"
        :start-label="replyLabel"
        :field-label="replyFieldLabel"
        @update="(next: EditingComment) => emit('update', next)"
        @error="(key: string) => emit('error', key)"
      />
      <!-- Something of the page's own under one comment (the agency's client conversation puts the editor's questions here, R.X.10). -->
      <slot name="after" :comment="c" />
    </article>
  </div>
</template>

<style scoped>
.comment-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.comment-list__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  flex-wrap: wrap;
}
.comment-list__title {
  font-size: 13px;
  font-weight: 500;
}
.comment-list__filter {
  display: inline-flex;
  padding: 3px;
  border-radius: 8px;
  border: 1px solid rgb(var(--v-theme-border-color));
  background: rgb(var(--v-theme-background));
}
.comment-list__filter-btn {
  font-size: 12px;
  padding: 3px 10px;
  border-radius: 6px;
  border: 0;
  background: none;
  color: rgb(var(--v-theme-on-surface-variant));
  cursor: pointer;
}
.comment-list__filter-btn--on {
  background: rgb(var(--v-theme-border-color));
  color: rgb(var(--v-theme-on-surface));
  font-weight: 500;
}
.comment-list__empty {
  font-size: 13px;
  color: rgb(var(--v-theme-text-tertiary));
  margin: 8px 0;
}
.comment-list__item {
  cursor: pointer;
  background: rgb(var(--v-theme-surface));
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.comment-list__item--active {
  border-color: rgb(var(--v-theme-primary));
}
.comment-list__row {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
/* PL-7.3 browser pass: Vuetify's checkbox grows to fill the row, which pushed the time and author to the far right. */
.comment-list__row :deep(.v-selection-control) {
  flex: 0 0 auto;
}
.comment-list__time {
  font-family: 'Roboto Mono', ui-monospace, monospace;
  font-size: 12px;
  font-weight: 500;
  color: rgb(var(--v-theme-warning));
  background: rgba(var(--v-theme-warning), 0.14);
  border: 0;
  border-radius: 5px;
  padding: 2px 7px;
  cursor: pointer;
}
.comment-list__avatar {
  width: 22px;
  height: 22px;
  border-radius: 11px;
  background: rgb(var(--v-theme-info));
  color: rgb(var(--v-theme-on-info));
  font-size: 10px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.comment-list__author {
  font-size: 12px;
}
.comment-list__tag {
  font-size: 10.5px;
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.14);
  border-radius: 999px;
  padding: 1px 6px;
}
.comment-list__drawing {
  font-size: 12px;
  color: rgb(var(--v-theme-error));
}
.comment-list__done {
  width: 20px;
  height: 20px;
  border-radius: 5px;
  background: rgb(var(--v-theme-primary));
  color: rgb(var(--v-theme-on-primary));
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.comment-list__body {
  font-size: 13px;
  line-height: 19px;
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.comment-list__item--done .comment-list__body {
  text-decoration: line-through;
  color: rgb(var(--v-theme-text-tertiary));
}
.comment-list__body--removed {
  font-style: italic;
  color: rgb(var(--v-theme-text-tertiary));
}
.comment-list__edited {
  font-size: 11px;
  color: rgb(var(--v-theme-text-tertiary));
  margin-left: 4px;
}
.comment-list__actions {
  display: flex;
  gap: 14px;
  align-items: center;
}
.comment-list__link {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
  background: none;
  border: 0;
  padding: 0;
  cursor: pointer;
}
.comment-list__link--danger {
  color: rgb(var(--v-theme-error));
}
.comment-list__confirm {
  font-size: 12px;
  display: inline-flex;
  gap: 10px;
}
</style>
