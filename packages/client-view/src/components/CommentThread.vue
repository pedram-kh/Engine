<script setup lang="ts">
/**
 * PL-5.1 (B3): one thread as one card. The first comment, then the replies indented under a side line; each shows its author, its date
 * and an "edited" mark; Reply opens a small composer inside this thread; Resolve / Reopen belong to the thread. Plain text only
 * (`white-space: pre-wrap`, never HTML).
 */
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { CommentStore } from '../commentStore'
import { formatDate } from '../format'
import type { CvComment, CvThread } from '../write'

const props = defineProps<{
  store: CommentStore
  thread: CvThread
  copyWord?: 'copy' | 'version'
  /** PL-7.1 A4: a message in a flat list (an editing job's questions): no Reply. Off by default. */
  flat?: boolean
  /** The host's words for a deleted message; the comments' own string otherwise. */
  deletedText?: string
}>()
const { t, locale } = useI18n()
const MAX = 4000
const NEAR = 3500

const replying = ref(false)
const editing = ref<string | null>(null)
const confirmDelete = ref<string | null>(null)
const confirmRemove = ref<string | null>(null)
const text = ref('')

function when(c: CvComment): string {
  return c.created_at ? formatDate(c.created_at, locale.value) : ''
}
function who(c: CvComment): string {
  return c.mine ? t('cv.comments.you') : (c.author.name ?? t('cv.comments.team'))
}
function startReply(): void {
  editing.value = null
  confirmDelete.value = null
  text.value = ''
  replying.value = !replying.value
}
function startEdit(c: CvComment): void {
  replying.value = false
  confirmDelete.value = null
  text.value = c.body ?? ''
  editing.value = c.id
}
async function sendReply(): Promise<void> {
  const body = text.value.trim()
  if (body === '' || body.length > MAX) return
  if (await props.store.reply(props.thread, body)) {
    text.value = ''
    replying.value = false
  }
}
async function saveEdit(c: CvComment): Promise<void> {
  const body = text.value.trim()
  if (body === '' || body.length > MAX) return
  if (await props.store.edit(c, body)) {
    text.value = ''
    editing.value = null
  }
}
async function del(c: CvComment): Promise<void> {
  if (await props.store.remove(c)) confirmDelete.value = null
}
async function strip(c: CvComment): Promise<void> {
  if (await props.store.removeText(c)) confirmRemove.value = null
}
</script>

<template>
  <li
    class="cv-thread"
    :class="{
      'cv-thread--resolved': thread.resolved,
      'cv-thread--older': thread.on_older,
    }"
    data-test="cv-thread"
    :data-thread="thread.id"
  >
    <div
      v-if="(thread.on_older && thread.written_on !== null) || thread.resolved"
      class="cv-thread__meta"
    >
      <span
        v-if="thread.on_older && thread.written_on !== null"
        class="cv-pill"
        data-test="cv-thread-older"
        >{{ t(`cv.comments.onOlder.${copyWord ?? 'copy'}`, { number: thread.written_on }) }}</span
      >
      <span v-if="thread.resolved" class="cv-pill cv-pill--green" data-test="cv-thread-resolved">{{
        t('cv.comments.resolvedBadge')
      }}</span>
    </div>
    <ul class="cv-thread__list">
      <li
        v-for="(c, i) in thread.comments"
        :key="c.id"
        class="cv-comment"
        :class="{ 'cv-comment--new': c.new === true, 'cv-comment--reply': i > 0 }"
        data-test="cv-comment"
        :data-comment="c.id"
      >
        <div class="cv-comment__head">
          <span class="cv-comment__who" data-test="cv-comment-who">{{ who(c) }}</span>
          <span
            v-if="c.author.kind === 'agency' && c.author.agency"
            class="cv-pill cv-pill--teal"
            data-test="cv-comment-agency"
            >{{ c.author.agency }}</span
          >
          <span class="cv-comment__when">{{ when(c) }}</span>
          <span v-if="c.edited" class="cv-comment__when" data-test="cv-comment-edited">{{
            t('cv.comments.edited')
          }}</span>
          <span v-if="c.new === true" class="cv-pill cv-pill--new" data-test="cv-comment-new">{{
            t('cv.comments.new')
          }}</span>
        </div>
        <p v-if="c.state === 'ok'" class="cv-comment__body" data-test="cv-comment-body">
          {{ c.body }}
        </p>
        <p
          v-else-if="c.state === 'removed_by_agency'"
          class="cv-comment__gone"
          data-test="cv-comment-removed"
        >
          <span class="mdi mdi-eye-off-outline" aria-hidden="true"></span
          >{{ t('cv.comments.removedByAgency') }}
        </p>
        <p v-else class="cv-comment__gone" data-test="cv-comment-deleted">
          <span class="mdi mdi-delete-outline" aria-hidden="true"></span
          >{{ deletedText ?? t('cv.comments.deleted') }}
        </p>

        <form v-if="editing === c.id" class="cv-comment__form" @submit.prevent="saveEdit(c)">
          <textarea
            v-model="text"
            class="cv-answer__textarea"
            data-test="cv-edit-input"
            rows="3"
            :maxlength="MAX"
          ></textarea>
          <div class="cv-answer__row">
            <span
              class="cv-answer__counter"
              :class="{ 'cv-answer__counter--near': text.length >= NEAR }"
              >{{ text.length }} / {{ MAX }}</span
            >
            <span class="cv-answer__spacer"></span>
            <button type="button" class="cv-answer__undo" @click="editing = null">
              {{ t('cv.answer.cancel') }}
            </button>
            <button
              type="submit"
              class="cv-answer__btn cv-answer__btn--approve"
              data-test="cv-edit-save"
              :disabled="store.busy.value || text.trim() === ''"
            >
              {{ t('cv.comments.save') }}
            </button>
          </div>
        </form>

        <div
          v-if="c.can_remove_text && !c.mine && store.preview.value === false"
          class="cv-comment__actions"
        >
          <button
            v-if="confirmRemove !== c.id"
            type="button"
            class="cv-link-btn"
            data-test="cv-comment-remove-text"
            @click="confirmRemove = c.id"
          >
            {{ t('cv.comments.removeText') }}
          </button>
          <span v-else class="cv-comment__confirm" data-test="cv-remove-confirm">
            {{ t('cv.comments.removeAsk') }}
            <button
              type="button"
              class="cv-link-btn cv-link-btn--danger"
              data-test="cv-remove-yes"
              :disabled="store.busy.value"
              @click="strip(c)"
            >
              {{ t('cv.comments.removeYes') }}
            </button>
            <button
              type="button"
              class="cv-link-btn"
              data-test="cv-remove-no"
              @click="confirmRemove = null"
            >
              {{ t('cv.answer.cancel') }}
            </button>
          </span>
        </div>
        <div v-if="c.mine && editing !== c.id" class="cv-comment__actions">
          <button
            v-if="c.can_edit"
            type="button"
            class="cv-link-btn"
            data-test="cv-comment-edit"
            @click="startEdit(c)"
          >
            {{ t('cv.comments.edit') }}
          </button>
          <template v-if="c.can_delete">
            <button
              v-if="confirmDelete !== c.id"
              type="button"
              class="cv-link-btn"
              data-test="cv-comment-delete"
              @click="confirmDelete = c.id"
            >
              {{ t('cv.comments.delete') }}
            </button>
            <span v-else class="cv-comment__confirm" data-test="cv-delete-confirm">
              {{ t('cv.comments.deleteAsk') }}
              <button
                type="button"
                class="cv-link-btn cv-link-btn--danger"
                data-test="cv-delete-yes"
                :disabled="store.busy.value"
                @click="del(c)"
              >
                {{ t('cv.comments.deleteYes') }}
              </button>
              <button
                type="button"
                class="cv-link-btn"
                data-test="cv-delete-no"
                @click="confirmDelete = null"
              >
                {{ t('cv.answer.cancel') }}
              </button>
            </span>
          </template>
        </div>
      </li>
    </ul>

    <div v-if="flat !== true || thread.can_resolve" class="cv-thread__actions">
      <button
        v-if="flat !== true"
        type="button"
        class="cv-link-btn"
        data-test="cv-thread-reply"
        @click="startReply"
      >
        <span class="mdi mdi-reply-outline" aria-hidden="true"></span>{{ t('cv.comments.reply') }}
      </button>
      <button
        v-if="thread.can_resolve && !thread.resolved"
        type="button"
        class="cv-link-btn"
        data-test="cv-thread-resolve"
        :disabled="store.busy.value"
        @click="store.setResolved(thread, true)"
      >
        <span class="mdi mdi-check" aria-hidden="true"></span>{{ t('cv.comments.resolve') }}
      </button>
      <button
        v-if="thread.can_resolve && thread.resolved"
        type="button"
        class="cv-link-btn"
        data-test="cv-thread-reopen"
        :disabled="store.busy.value"
        @click="store.setResolved(thread, false)"
      >
        {{ t('cv.comments.reopen') }}
      </button>
    </div>
    <form
      v-if="replying"
      class="cv-comment__form cv-thread__reply"
      data-test="cv-reply-form"
      @submit.prevent="sendReply"
    >
      <textarea
        v-model="text"
        class="cv-answer__textarea"
        data-test="cv-reply-input"
        rows="2"
        :maxlength="MAX"
        :placeholder="t('cv.comments.replyPlaceholder')"
        :aria-label="t('cv.comments.replyPlaceholder')"
      ></textarea>
      <div class="cv-answer__row">
        <span
          class="cv-answer__counter"
          :class="{ 'cv-answer__counter--near': text.length >= NEAR }"
          >{{ text.length }} / {{ MAX }}</span
        >
        <span class="cv-answer__spacer"></span>
        <button type="button" class="cv-answer__undo" @click="replying = false">
          {{ t('cv.answer.cancel') }}
        </button>
        <button
          type="submit"
          class="cv-answer__btn cv-answer__btn--approve"
          data-test="cv-reply-send"
          :disabled="store.busy.value || text.trim() === ''"
        >
          {{ t('cv.comments.send') }}
        </button>
      </div>
    </form>
  </li>
</template>
