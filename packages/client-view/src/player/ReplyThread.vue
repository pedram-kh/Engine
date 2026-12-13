<script setup lang="ts">
/**
 * PL-7.3 walk, ruling C1 — the replies under one time-pinned comment (one level). Text only: no time of their own, no drawing, no
 * tick. Past three replies the earlier ones fold ("Show earlier replies (n)"). Reply, Edit and Remove show only where the server
 * allows them (`comment.can.reply`, `reply.can.edit`, `reply.can.remove`): replies close once a newer version of the ad is uploaded.
 * `readonly` (an earlier version's comments, C2) shows the replies with no control at all. The thread makes its own calls and
 * hands the changed comment back (`update`); a refusal is handed back as an i18n key (`error`).
 *
 * `internal` (PL-8X ruling R.X.19): the team's side talk under a CLIENT's comment. Its button and box carry the lock and the internal
 * colour, so they are never taken for the reply the client reads, and `note` says who will read it above the box, before typing.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  EDITING_COMMENT_LIMITS,
  type EditingComment,
  type EditingReply,
} from '@catalyst/api-client'

import type { ReviewPlayerApi } from './api'
import { initials } from './reviewMath'

const props = defineProps<{
  api: ReviewPlayerApi | null
  comment: EditingComment
  readonly?: boolean
  /** Other words on the button that opens the box and on the box (the editor's question to the agency, R.X.10). Translated by the page. */
  startLabel?: string
  fieldLabel?: string
  internal?: boolean
  note?: string
  /** A reply to show and mark (a bell opened the page for it): never folded away. */
  focusId?: string | null
  /** The prefix of every `data-test`, when two threads stand under one comment. */
  testPrefix?: string
}>()
const emit = defineEmits<{
  update: [comment: EditingComment]
  error: [key: string]
}>()

const { t } = useI18n()
const p = computed(() => props.testPrefix ?? 'review')

/** Replies past this many fold. */
const SHOWN = 3

const replies = computed<EditingReply[]>(() => props.comment.replies ?? [])
const expanded = ref(false)
const hidden = computed(() => (expanded.value ? 0 : Math.max(0, replies.value.length - SHOWN)))
const visible = computed(() => replies.value.slice(hidden.value))
/** The reply a bell points to stands in the fold: open it. */
watch(
  () => [props.focusId, replies.value.length] as const,
  ([id]) => {
    const at = id == null ? -1 : replies.value.findIndex((r) => r.id === id)
    if (at >= 0 && at < hidden.value) expanded.value = true
  },
  { immediate: true },
)

const writing = ref(false)
const draft = ref('')
const editing = ref<string | null>(null)
const editDraft = ref('')
const confirmRemove = ref<string | null>(null)
const busy = ref(false)

const canReply = computed(() => props.readonly !== true && props.comment.can.reply === true)

function newRequestId(): string {
  return `reply-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`
}

function withReplies(next: EditingReply[]): void {
  emit('update', { ...props.comment, replies: next })
}

async function send(): Promise<void> {
  const body = draft.value.trim()
  const api = props.api
  if (api === null || body === '' || body.length > EDITING_COMMENT_LIMITS.length) return
  busy.value = true
  try {
    const made = await api.addReply(props.comment.id, {
      body,
      request_id: newRequestId(),
    })
    const reply: EditingReply = { ...made }
    delete (reply as Partial<typeof made>).created
    if (!replies.value.some((r) => r.id === reply.id)) withReplies([...replies.value, reply])
    draft.value = ''
    writing.value = false
  } catch (e) {
    emit('error', api.errorKey(e))
  } finally {
    busy.value = false
  }
}

function startEdit(r: EditingReply): void {
  editing.value = r.id
  editDraft.value = r.body ?? ''
}

async function saveEdit(r: EditingReply): Promise<void> {
  const body = editDraft.value.trim()
  const api = props.api
  if (api === null || body === '' || body.length > EDITING_COMMENT_LIMITS.length) return
  busy.value = true
  try {
    const next = await api.editReply(r.id, body)
    withReplies(replies.value.map((x) => (x.id === r.id ? next : x)))
    editing.value = null
  } catch (e) {
    emit('error', api.errorKey(e))
  } finally {
    busy.value = false
  }
}

async function remove(r: EditingReply): Promise<void> {
  const api = props.api
  if (api === null) return
  confirmRemove.value = null
  busy.value = true
  try {
    await api.removeComment(r.id)
    withReplies(
      replies.value.map((x) =>
        x.id === r.id
          ? { ...x, removed: true, body: null, can: { edit: false, remove: false } }
          : x,
      ),
    )
  } catch (e) {
    emit('error', api.errorKey(e))
  } finally {
    busy.value = false
  }
}

function author(r: EditingReply): string {
  return r.author?.name ?? t('cv.player.former')
}
</script>

<template>
  <div
    v-if="replies.length > 0 || canReply"
    class="reply-thread"
    :class="{ 'reply-thread--internal': internal }"
    :data-test="`${p}-replies-${comment.id}`"
  >
    <ul v-if="replies.length > 0" class="reply-thread__list">
      <li v-if="hidden > 0" class="reply-thread__more">
        <button
          type="button"
          class="reply-thread__link"
          :data-test="`${p}-replies-more-${comment.id}`"
          @click="expanded = true"
        >
          {{ t('cv.player.replies.showEarlier', { n: hidden }) }}
        </button>
      </li>
      <li
        v-for="r in visible"
        :key="r.id"
        class="reply-thread__item"
        :class="{ 'reply-thread__item--focus': focusId === r.id }"
        :data-test="`${p}-reply-${r.id}`"
      >
        <div class="reply-thread__who">
          <span class="reply-thread__avatar" aria-hidden="true">{{
            initials(r.author?.name)
          }}</span>
          <span class="reply-thread__author">{{ author(r) }}</span>
          <span v-if="r.author?.is_editor" class="reply-thread__tag">{{
            t('cv.player.comments.editorTag')
          }}</span>
        </div>
        <p v-if="r.removed" class="reply-thread__body reply-thread__body--removed">
          {{ t('cv.player.replies.removed') }}
        </p>
        <template v-else-if="editing === r.id">
          <v-textarea
            v-model="editDraft"
            rows="2"
            auto-grow
            density="compact"
            variant="outlined"
            hide-details="auto"
            :counter="EDITING_COMMENT_LIMITS.length"
            :maxlength="EDITING_COMMENT_LIMITS.length"
            :label="t('cv.player.replies.editLabel')"
            :data-test="`${p}-reply-edit-input-${r.id}`"
          />
          <div class="reply-thread__actions">
            <v-btn
              size="small"
              variant="tonal"
              color="primary"
              class="text-none"
              :disabled="editDraft.trim() === '' || busy"
              :data-test="`${p}-reply-save-${r.id}`"
              @click="saveEdit(r)"
            >
              {{ t('cv.player.comments.save') }}
            </v-btn>
            <v-btn size="small" variant="text" class="text-none" @click="editing = null">
              {{ t('cv.player.comments.cancel') }}
            </v-btn>
          </div>
        </template>
        <p v-else class="reply-thread__body" :data-test="`${p}-reply-body-${r.id}`">
          {{ r.body }}
          <span v-if="r.edited_at" class="reply-thread__edited">{{
            t('cv.player.comments.edited')
          }}</span>
        </p>
        <div
          v-if="readonly !== true && !r.removed && editing !== r.id && (r.can.edit || r.can.remove)"
          class="reply-thread__actions"
        >
          <button
            v-if="r.can.edit"
            type="button"
            class="reply-thread__link"
            :data-test="`${p}-reply-edit-${r.id}`"
            @click="startEdit(r)"
          >
            {{ t('cv.player.comments.edit') }}
          </button>
          <template v-if="r.can.remove">
            <button
              v-if="confirmRemove !== r.id"
              type="button"
              class="reply-thread__link"
              :data-test="`${p}-reply-remove-${r.id}`"
              @click="confirmRemove = r.id"
            >
              {{ t('cv.player.comments.remove') }}
            </button>
            <span v-else class="reply-thread__confirm">
              {{ t('cv.player.replies.removeAsk') }}
              <button
                type="button"
                class="reply-thread__link reply-thread__link--danger"
                :data-test="`${p}-reply-remove-yes-${r.id}`"
                @click="remove(r)"
              >
                {{ t('cv.player.comments.removeYes') }}
              </button>
              <button type="button" class="reply-thread__link" @click="confirmRemove = null">
                {{ t('cv.player.comments.cancel') }}
              </button>
            </span>
          </template>
        </div>
      </li>
    </ul>

    <template v-if="canReply">
      <div v-if="writing" class="reply-thread__compose">
        <p v-if="note" class="reply-thread__note" :data-test="`${p}-reply-note-${comment.id}`">
          <v-icon v-if="internal" icon="mdi-lock-outline" size="14" />
          {{ note }}
        </p>
        <v-textarea
          v-model="draft"
          rows="2"
          auto-grow
          density="compact"
          variant="outlined"
          hide-details="auto"
          autofocus
          :color="internal ? 'info' : undefined"
          :counter="EDITING_COMMENT_LIMITS.length"
          :maxlength="EDITING_COMMENT_LIMITS.length"
          :label="fieldLabel ?? t('cv.player.replies.label')"
          :placeholder="fieldLabel === undefined ? t('cv.player.replies.placeholder') : undefined"
          :data-test="`${p}-reply-input-${comment.id}`"
        />
        <div class="reply-thread__actions">
          <v-btn
            size="small"
            :variant="internal ? 'flat' : 'tonal'"
            :color="internal ? undefined : 'primary'"
            class="text-none"
            :class="{ 'reply-thread__send--internal': internal }"
            :loading="busy"
            :disabled="draft.trim() === '' || busy"
            :data-test="`${p}-reply-send-${comment.id}`"
            @click="send"
          >
            {{ t('cv.player.replies.send') }}
          </v-btn>
          <v-btn
            size="small"
            variant="text"
            class="text-none"
            @click="((writing = false), (draft = ''))"
          >
            {{ t('cv.player.comments.cancel') }}
          </v-btn>
        </div>
      </div>
      <button
        v-else
        type="button"
        class="reply-thread__link reply-thread__start"
        :class="{ 'reply-thread__start--internal': internal }"
        :data-test="`${p}-reply-open-${comment.id}`"
        @click="writing = true"
      >
        <v-icon :icon="internal ? 'mdi-lock-outline' : 'mdi-reply-outline'" size="14" />
        {{ startLabel ?? t('cv.player.replies.reply') }}
      </button>
    </template>
  </div>
</template>

<style scoped>
.reply-thread {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-left: 14px;
  padding-left: 12px;
  border-left: 2px solid rgb(var(--v-theme-border-color));
  cursor: auto;
}
.reply-thread__list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.reply-thread__item {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.reply-thread__who {
  display: flex;
  align-items: center;
  gap: 6px;
}
.reply-thread__avatar {
  width: 18px;
  height: 18px;
  border-radius: 9px;
  background: rgb(var(--v-theme-info));
  color: rgb(var(--v-theme-on-info));
  font-size: 9px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.reply-thread__author {
  font-size: 12px;
}
.reply-thread__tag {
  font-size: 10.5px;
  font-weight: 600;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.14);
  border-radius: 999px;
  padding: 1px 6px;
}
.reply-thread__body {
  font-size: 13px;
  line-height: 19px;
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.reply-thread__body--removed {
  font-style: italic;
  color: rgb(var(--v-theme-text-tertiary));
}
.reply-thread__edited {
  font-size: 11px;
  color: rgb(var(--v-theme-text-tertiary));
  margin-left: 4px;
}
.reply-thread__actions {
  display: flex;
  gap: 14px;
  align-items: center;
}
.reply-thread__link {
  font-size: 12px;
  color: rgb(var(--v-theme-text-tertiary));
  background: none;
  border: 0;
  padding: 0;
  cursor: pointer;
}
.reply-thread__link--danger {
  color: rgb(var(--v-theme-error));
}
.reply-thread__start {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: rgb(var(--v-theme-primary));
}
/* Text in the ordinary ink: the info blue alone is too light for small text. The colour is in the frame, the fill and the lock. */
.reply-thread--internal {
  margin-left: 0;
  border-left-color: rgb(var(--v-theme-info));
}
.reply-thread__start--internal {
  padding: 5px 10px;
  border: 1px solid rgb(var(--v-theme-info));
  border-radius: 6px;
  background: rgba(var(--v-theme-info), 0.14);
  color: rgb(var(--v-theme-on-surface));
  font-weight: 500;
  text-align: left;
}
.reply-thread__start--internal :deep(.v-icon),
.reply-thread__note :deep(.v-icon) {
  color: rgb(var(--v-theme-info));
}
.reply-thread__send--internal {
  border: 1px solid rgb(var(--v-theme-info));
  background: rgba(var(--v-theme-info), 0.14);
  color: rgb(var(--v-theme-on-surface));
}
.reply-thread__note {
  margin: 2px 0 6px;
  font-size: 12px;
  line-height: 17px;
  font-weight: 500;
}
.reply-thread__item--focus {
  margin: 0 -6px;
  padding: 4px 6px;
  border-radius: 6px;
  outline: 2px solid rgb(var(--v-theme-info));
}
.reply-thread__confirm {
  font-size: 12px;
  display: inline-flex;
  gap: 10px;
}
.reply-thread__compose {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
</style>
