<script setup lang="ts">
/**
 * PL-7.3 walk, ruling C1 — the replies under one time-pinned comment (one level). Text only: no time of their own, no drawing, no
 * tick. Past three replies the earlier ones fold ("Show earlier replies (n)"). Reply, Edit and Remove show only where the server
 * allows them (`comment.can.reply`, `reply.can.edit`, `reply.can.remove`): replies close once a newer version of the ad is uploaded.
 * `readonly` (an earlier version's comments, C2) shows the replies with no control at all. The thread makes its own calls and
 * hands the changed comment back (`update`); a refusal is handed back as an i18n key (`error`).
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  EDITING_COMMENT_LIMITS,
  type EditingComment,
  type EditingReply,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { initials } from '@/modules/editing/review/reviewMath'

const props = defineProps<{
  agencyId: string | null
  comment: EditingComment
  readonly?: boolean
}>()
const emit = defineEmits<{
  update: [comment: EditingComment]
  error: [key: string]
}>()

const { t } = useI18n()

/** Replies past this many fold. */
const SHOWN = 3

const replies = computed<EditingReply[]>(() => props.comment.replies ?? [])
const expanded = ref(false)
const hidden = computed(() => (expanded.value ? 0 : Math.max(0, replies.value.length - SHOWN)))
const visible = computed(() => replies.value.slice(hidden.value))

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
  if (props.agencyId === null || body === '' || body.length > EDITING_COMMENT_LIMITS.length) return
  busy.value = true
  try {
    const made = await editingApi.addReply(props.agencyId, props.comment.id, {
      body,
      request_id: newRequestId(),
    })
    const reply: EditingReply = { ...made }
    delete (reply as Partial<typeof made>).created
    if (!replies.value.some((r) => r.id === reply.id)) withReplies([...replies.value, reply])
    draft.value = ''
    writing.value = false
  } catch (e) {
    emit('error', editingErrorKey(e))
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
  if (props.agencyId === null || body === '' || body.length > EDITING_COMMENT_LIMITS.length) return
  busy.value = true
  try {
    const next = await editingApi.editReply(props.agencyId, r.id, body)
    withReplies(replies.value.map((x) => (x.id === r.id ? next : x)))
    editing.value = null
  } catch (e) {
    emit('error', editingErrorKey(e))
  } finally {
    busy.value = false
  }
}

async function remove(r: EditingReply): Promise<void> {
  if (props.agencyId === null) return
  confirmRemove.value = null
  busy.value = true
  try {
    await editingApi.removeComment(props.agencyId, r.id)
    withReplies(
      replies.value.map((x) =>
        x.id === r.id
          ? { ...x, removed: true, body: null, can: { edit: false, remove: false } }
          : x,
      ),
    )
  } catch (e) {
    emit('error', editingErrorKey(e))
  } finally {
    busy.value = false
  }
}

function author(r: EditingReply): string {
  return r.author?.name ?? t('app.editing.thread.former')
}
</script>

<template>
  <div
    v-if="replies.length > 0 || canReply"
    class="reply-thread"
    :data-test="`review-replies-${comment.id}`"
  >
    <ul v-if="replies.length > 0" class="reply-thread__list">
      <li v-if="hidden > 0" class="reply-thread__more">
        <button
          type="button"
          class="reply-thread__link"
          :data-test="`review-replies-more-${comment.id}`"
          @click="expanded = true"
        >
          {{ t('app.editing.review.replies.showEarlier', { n: hidden }) }}
        </button>
      </li>
      <li
        v-for="r in visible"
        :key="r.id"
        class="reply-thread__item"
        :data-test="`review-reply-${r.id}`"
      >
        <div class="reply-thread__who">
          <span class="reply-thread__avatar" aria-hidden="true">{{
            initials(r.author?.name)
          }}</span>
          <span class="reply-thread__author">{{ author(r) }}</span>
          <span v-if="r.author?.is_editor" class="reply-thread__tag">{{
            t('app.editing.review.comments.editorTag')
          }}</span>
        </div>
        <p v-if="r.removed" class="reply-thread__body reply-thread__body--removed">
          {{ t('app.editing.review.replies.removed') }}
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
            :label="t('app.editing.review.replies.editLabel')"
            :data-test="`review-reply-edit-input-${r.id}`"
          />
          <div class="reply-thread__actions">
            <v-btn
              size="small"
              variant="tonal"
              color="primary"
              class="text-none"
              :disabled="editDraft.trim() === '' || busy"
              :data-test="`review-reply-save-${r.id}`"
              @click="saveEdit(r)"
            >
              {{ t('app.editing.review.comments.save') }}
            </v-btn>
            <v-btn size="small" variant="text" class="text-none" @click="editing = null">
              {{ t('app.editing.review.comments.cancel') }}
            </v-btn>
          </div>
        </template>
        <p v-else class="reply-thread__body" :data-test="`review-reply-body-${r.id}`">
          {{ r.body }}
          <span v-if="r.edited_at" class="reply-thread__edited">{{
            t('app.editing.review.comments.edited')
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
            :data-test="`review-reply-edit-${r.id}`"
            @click="startEdit(r)"
          >
            {{ t('app.editing.review.comments.edit') }}
          </button>
          <template v-if="r.can.remove">
            <button
              v-if="confirmRemove !== r.id"
              type="button"
              class="reply-thread__link"
              :data-test="`review-reply-remove-${r.id}`"
              @click="confirmRemove = r.id"
            >
              {{ t('app.editing.review.comments.remove') }}
            </button>
            <span v-else class="reply-thread__confirm">
              {{ t('app.editing.review.replies.removeAsk') }}
              <button
                type="button"
                class="reply-thread__link reply-thread__link--danger"
                :data-test="`review-reply-remove-yes-${r.id}`"
                @click="remove(r)"
              >
                {{ t('app.editing.review.comments.removeYes') }}
              </button>
              <button type="button" class="reply-thread__link" @click="confirmRemove = null">
                {{ t('app.editing.review.comments.cancel') }}
              </button>
            </span>
          </template>
        </div>
      </li>
    </ul>

    <template v-if="canReply">
      <div v-if="writing" class="reply-thread__compose">
        <v-textarea
          v-model="draft"
          rows="2"
          auto-grow
          density="compact"
          variant="outlined"
          hide-details="auto"
          autofocus
          :counter="EDITING_COMMENT_LIMITS.length"
          :maxlength="EDITING_COMMENT_LIMITS.length"
          :label="t('app.editing.review.replies.label')"
          :placeholder="t('app.editing.review.replies.placeholder')"
          :data-test="`review-reply-input-${comment.id}`"
        />
        <div class="reply-thread__actions">
          <v-btn
            size="small"
            variant="tonal"
            color="primary"
            class="text-none"
            :loading="busy"
            :disabled="draft.trim() === '' || busy"
            :data-test="`review-reply-send-${comment.id}`"
            @click="send"
          >
            {{ t('app.editing.review.replies.send') }}
          </v-btn>
          <v-btn
            size="small"
            variant="text"
            class="text-none"
            @click="((writing = false), (draft = ''))"
          >
            {{ t('app.editing.review.comments.cancel') }}
          </v-btn>
        </div>
      </div>
      <button
        v-else
        type="button"
        class="reply-thread__link reply-thread__start"
        :data-test="`review-reply-open-${comment.id}`"
        @click="writing = true"
      >
        <v-icon icon="mdi-reply-outline" size="14" /> {{ t('app.editing.review.replies.reply') }}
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
