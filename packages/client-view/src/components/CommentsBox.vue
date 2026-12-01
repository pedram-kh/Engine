<script setup lang="ts">
/**
 * PL-5.1: the comments of one thing (a section, a concept, a creator, a script), for the brand's people.
 *
 * Collapsed it is one button with the open and resolved counts and a mark when something is new since the last visit; open it lists the
 * threads (reply, resolve your own thread, edit and delete your own comment) and a composer. Comments on an older copy stay visible with
 * their copy named. A comment whose text was removed says so; a former contact is named as such. Plain text only (`white-space: pre-wrap`,
 * never HTML). In the agency's preview (`api.actions` missing) it shows the counts and a disabled composer; nothing is sent.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { CommentsApi } from '../api'
import { formatDate } from '../format'
import { keptText, useIntent } from '../intent'
import type { CvCounts } from '../types'
import {
  ClientViewWriteError,
  type CommentAnchor,
  type CvComment,
  type CvThread,
  type ThreadResult,
} from '../write'

const props = defineProps<{
  api: CommentsApi
  anchor: CommentAnchor
  /** `agency`: the agency's own panel: a different colour and the label "Visible to the client" so it is never mistaken for the internal notes. */
  variant?: 'agency'
  /** What the page already knows; a block or picture does not, so it passes nothing and (with `eager`) asks. */
  counts?: CvCounts
  /** Load the threads as soon as the box is drawn (blocks and pictures have no counts of their own in the payload). */
  eager?: boolean
  /** Start opened (the picture viewer). */
  startOpen?: boolean
  /** What the newest copy or version is called here ("copy" for concepts, "version" for scripts). */
  copyWord?: 'copy' | 'version'
}>()
const emit = defineEmits<{ changed: []; gone: []; unauthorized: [] }>()

const { t, locale } = useI18n()
const MAX = 4000
const NEAR = 3500
const actions = computed(() => props.api.actions)
const preview = computed(() => actions.value === undefined)
const opened = ref(props.startOpen === true)
const loading = ref(false)
const error = ref<string | null>(null)
const threads = ref<CvThread[]>([])
const live = ref<CvCounts | null>(null)
const since = ref<string | null>(null)
const busy = ref(false)
const replyTo = ref<string | null>(null)
const editing = ref<string | null>(null)
const confirmDelete = ref<string | null>(null)
const confirmRemove = ref<string | null>(null)
const intent = useIntent()
const memo = computed(() => `comment:${JSON.stringify(props.anchor)}`)
const draft = ref(keptText.get(memo.value))
const sub = ref('')
const counts = computed(() => live.value ?? props.counts ?? { open: 0, resolved: 0 })
const hasNew = computed(() => threads.value.some((th) => th.comments.some((c) => c.new === true)))
const sorted = computed(() => [...threads.value])

function fail(e: unknown): void {
  if (!(e instanceof ClientViewWriteError)) error.value = 'failed'
  else if (e.status === 404) emit('gone')
  else if (e.status === 401) emit('unauthorized')
  else if (e.status === 429) error.value = 'rate'
  else if (e.status === 422) error.value = e.code === 'comment.limit' ? 'limit' : 'invalid'
  else error.value = 'failed'
}

async function load(): Promise<void> {
  const a = actions.value
  if (a === undefined) return
  loading.value = true
  error.value = null
  try {
    const out = await a.threads(props.anchor)
    threads.value = out.threads
    live.value = out.counts
    since.value = out.since
  } catch (e) {
    fail(e)
  } finally {
    loading.value = false
  }
}
onMounted(() => {
  if ((props.eager === true || props.startOpen === true) && !preview.value) void load()
})
function toggle(): void {
  opened.value = !opened.value
  if (opened.value && !preview.value) void load()
}

function merge(out: ThreadResult): void {
  live.value = out.counts
  if (out.thread === null) {
    return
  }
  const at = threads.value.findIndex((th) => th.id === out.thread?.id)
  if (at === -1) threads.value = [...threads.value, out.thread]
  else threads.value = threads.value.map((th, i) => (i === at ? (out.thread as CvThread) : th))
}

async function run(
  intentKey: string,
  call: (rid: string) => Promise<ThreadResult>,
): Promise<boolean> {
  if (busy.value) return false
  busy.value = true
  error.value = null
  try {
    merge(await call(intent.id(intentKey)))
    intent.done()
    emit('changed')
    return true
  } catch (e) {
    if (e instanceof ClientViewWriteError && e.status !== 429 && e.status < 500) intent.done()
    fail(e)
    return false
  } finally {
    busy.value = false
  }
}

async function post(): Promise<void> {
  const a = actions.value
  const body = draft.value.trim()
  if (a === undefined || body === '' || body.length > MAX) return
  if (await run(`post|${body}`, (rid) => a.post(props.anchor, body, rid))) {
    draft.value = ''
    keptText.clear(memo.value)
  }
}
async function reply(th: CvThread): Promise<void> {
  const a = actions.value
  const body = sub.value.trim()
  if (a === undefined || body === '' || body.length > MAX) return
  if (
    await run(`reply|${th.id}|${body}`, (rid) => a.reply(th.comments[0]?.id ?? th.id, body, rid))
  ) {
    sub.value = ''
    replyTo.value = null
  }
}
async function saveEdit(c: CvComment): Promise<void> {
  const a = actions.value
  const body = sub.value.trim()
  if (a === undefined || body === '' || body.length > MAX) return
  if (await run(`edit|${c.id}|${body}`, (rid) => a.edit(c.id, body, rid))) {
    sub.value = ''
    editing.value = null
  }
}
async function removeIt(c: CvComment): Promise<void> {
  const a = actions.value
  if (a === undefined || busy.value) return
  busy.value = true
  error.value = null
  try {
    await a.remove(c.id)
    confirmDelete.value = null
    await load()
    emit('changed')
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
}
async function removeTextOf(c: CvComment): Promise<void> {
  const a = actions.value
  if (a?.removeText === undefined || busy.value) return
  const call = a.removeText
  busy.value = true
  error.value = null
  try {
    merge(await call(c.id))
    confirmRemove.value = null
    emit('changed')
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
}
async function setResolved(th: CvThread, resolved: boolean): Promise<void> {
  const a = actions.value
  if (a === undefined) return
  const id = th.comments[0]?.id ?? th.id
  await run(`${resolved ? 'resolve' : 'reopen'}|${th.id}`, () =>
    resolved ? a.resolve(id) : a.reopen(id),
  )
}
function startReply(th: CvThread): void {
  editing.value = null
  confirmDelete.value = null
  sub.value = ''
  replyTo.value = replyTo.value === th.id ? null : th.id
}
function startEdit(c: CvComment): void {
  replyTo.value = null
  confirmDelete.value = null
  sub.value = c.body ?? ''
  editing.value = c.id
}
function onDraft(v: string): void {
  draft.value = v
  keptText.set(memo.value, v)
}
function when(c: CvComment): string {
  return c.created_at ? formatDate(c.created_at, locale.value) : ''
}
function who(c: CvComment): string {
  return c.mine ? t('cv.comments.you') : (c.author.name ?? t('cv.comments.team'))
}
</script>

<template>
  <section
    class="cv-comments"
    :class="{ 'cv-comments--agency': variant === 'agency' }"
    :data-variant="variant ?? 'client'"
    data-test="cv-comments"
  >
    <button
      type="button"
      class="cv-comments__toggle"
      :aria-expanded="opened"
      data-test="cv-comments-toggle"
      @click="toggle"
    >
      <span class="mdi mdi-comment-outline" aria-hidden="true"></span>
      <span>{{ t('cv.comments.title') }}</span>
      <span class="cv-pill cv-pill--amber" data-test="cv-comments-open">{{
        t('cv.comments.open', { count: counts.open })
      }}</span>
      <span class="cv-pill" data-test="cv-comments-resolved">{{
        t('cv.comments.resolved', { count: counts.resolved })
      }}</span>
      <span v-if="hasNew" class="cv-pill cv-pill--new" data-test="cv-comments-new">{{
        t('cv.comments.new')
      }}</span>
    </button>

    <div v-if="opened" class="cv-comments__body" data-test="cv-comments-body">
      <p v-if="variant === 'agency'" class="cv-comments__visible" data-test="cv-comments-visible">
        <span class="mdi mdi-eye-outline" aria-hidden="true"></span
        >{{ t('cv.comments.visibleToClient') }}
      </p>
      <p v-if="preview" class="cv-answer__note cv-answer__preview" data-test="cv-comments-preview">
        <span class="mdi mdi-eye-outline" aria-hidden="true"></span>{{ t('cv.answer.preview') }}
      </p>
      <p v-else-if="loading" class="cv-muted" role="status">{{ t('cv.state.loading') }}</p>
      <template v-else>
        <p v-if="sorted.length === 0" class="cv-muted" data-test="cv-comments-none">
          {{ t('cv.comments.none') }}
        </p>
        <ul class="cv-threads">
          <li
            v-for="th in sorted"
            :key="th.id"
            class="cv-thread"
            :class="{ 'cv-thread--resolved': th.resolved, 'cv-thread--older': th.on_older }"
            data-test="cv-thread"
            :data-thread="th.id"
          >
            <div class="cv-thread__meta">
              <span
                v-if="th.on_older && th.written_on !== null"
                class="cv-pill"
                data-test="cv-thread-older"
                >{{
                  t(`cv.comments.onOlder.${copyWord ?? 'copy'}`, { number: th.written_on })
                }}</span
              >
              <span
                v-if="th.resolved"
                class="cv-pill cv-pill--green"
                data-test="cv-thread-resolved"
                >{{ t('cv.comments.resolvedBadge') }}</span
              >
            </div>
            <ul class="cv-thread__list">
              <li
                v-for="c in th.comments"
                :key="c.id"
                class="cv-comment"
                :class="{ 'cv-comment--new': c.new === true }"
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
                  <span v-if="c.edited" class="cv-comment__when">{{
                    t('cv.comments.edited')
                  }}</span>
                  <span
                    v-if="c.new === true"
                    class="cv-pill cv-pill--new"
                    data-test="cv-comment-new"
                    >{{ t('cv.comments.new') }}</span
                  >
                </div>
                <p v-if="c.state === 'ok'" class="cv-comment__body" data-test="cv-comment-body">
                  {{ c.body }}
                </p>
                <p
                  v-else-if="c.state === 'removed_by_agency'"
                  class="cv-muted"
                  data-test="cv-comment-removed"
                >
                  {{ t('cv.comments.removedByAgency') }}
                </p>
                <p v-else class="cv-muted" data-test="cv-comment-deleted">
                  {{ t('cv.comments.deleted') }}
                </p>

                <form
                  v-if="editing === c.id"
                  class="cv-comment__form"
                  @submit.prevent="saveEdit(c)"
                >
                  <textarea
                    v-model="sub"
                    class="cv-answer__textarea"
                    data-test="cv-edit-input"
                    rows="3"
                    :maxlength="MAX"
                  ></textarea>
                  <div class="cv-answer__row">
                    <span
                      class="cv-answer__counter"
                      :class="{ 'cv-answer__counter--near': sub.length >= NEAR }"
                      >{{ sub.length }} / {{ MAX }}</span
                    >
                    <span class="cv-answer__spacer"></span>
                    <button type="button" class="cv-answer__undo" @click="editing = null">
                      {{ t('cv.answer.cancel') }}
                    </button>
                    <button
                      type="submit"
                      class="cv-answer__btn cv-answer__btn--approve"
                      data-test="cv-edit-save"
                      :disabled="busy || sub.trim() === ''"
                    >
                      {{ t('cv.comments.save') }}
                    </button>
                  </div>
                </form>

                <div
                  v-if="c.can_remove_text && !c.mine && actions?.removeText"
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
                      :disabled="busy"
                      @click="removeTextOf(c)"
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
                        :disabled="busy"
                        @click="removeIt(c)"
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
            <div class="cv-thread__actions">
              <button
                type="button"
                class="cv-link-btn"
                data-test="cv-thread-reply"
                @click="startReply(th)"
              >
                {{ t('cv.comments.reply') }}
              </button>
              <button
                v-if="th.can_resolve && !th.resolved"
                type="button"
                class="cv-link-btn"
                data-test="cv-thread-resolve"
                :disabled="busy"
                @click="setResolved(th, true)"
              >
                {{ t('cv.comments.resolve') }}
              </button>
              <button
                v-if="th.can_resolve && th.resolved"
                type="button"
                class="cv-link-btn"
                data-test="cv-thread-reopen"
                :disabled="busy"
                @click="setResolved(th, false)"
              >
                {{ t('cv.comments.reopen') }}
              </button>
            </div>
            <form
              v-if="replyTo === th.id"
              class="cv-comment__form"
              data-test="cv-reply-form"
              @submit.prevent="reply(th)"
            >
              <textarea
                v-model="sub"
                class="cv-answer__textarea"
                data-test="cv-reply-input"
                rows="2"
                :maxlength="MAX"
                :placeholder="t('cv.comments.replyPlaceholder')"
              ></textarea>
              <div class="cv-answer__row">
                <span
                  class="cv-answer__counter"
                  :class="{ 'cv-answer__counter--near': sub.length >= NEAR }"
                  >{{ sub.length }} / {{ MAX }}</span
                >
                <span class="cv-answer__spacer"></span>
                <button type="button" class="cv-answer__undo" @click="replyTo = null">
                  {{ t('cv.answer.cancel') }}
                </button>
                <button
                  type="submit"
                  class="cv-answer__btn cv-answer__btn--approve"
                  data-test="cv-reply-send"
                  :disabled="busy || sub.trim() === ''"
                >
                  {{ t('cv.comments.send') }}
                </button>
              </div>
            </form>
          </li>
        </ul>
      </template>

      <form class="cv-comment__form" data-test="cv-composer" @submit.prevent="post">
        <textarea
          class="cv-answer__textarea"
          data-test="cv-composer-input"
          rows="3"
          :maxlength="MAX"
          :value="draft"
          :disabled="preview"
          :placeholder="t('cv.comments.placeholder')"
          :aria-label="t('cv.comments.placeholder')"
          @input="onDraft(($event.target as HTMLTextAreaElement).value)"
        ></textarea>
        <div class="cv-answer__row">
          <span
            class="cv-answer__counter"
            :class="{ 'cv-answer__counter--near': draft.length >= NEAR }"
            data-test="cv-composer-counter"
            >{{ draft.length }} / {{ MAX }}</span
          >
          <span class="cv-answer__spacer"></span>
          <button
            type="submit"
            class="cv-answer__btn cv-answer__btn--approve"
            data-test="cv-composer-send"
            :disabled="preview || busy || draft.trim() === ''"
          >
            {{ t('cv.comments.send') }}
          </button>
        </div>
      </form>
      <p v-if="error" class="cv-answer__notice" role="status" data-test="cv-comments-error">
        {{ t(`cv.comments.error.${error}`) }}
      </p>
    </div>
  </section>
</template>
