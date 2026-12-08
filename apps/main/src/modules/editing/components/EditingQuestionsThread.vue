<script setup lang="ts">
/**
 * PL-7.2 walk fix B1 (Pedram, 2026-12-08) — the questions of one editing job, drawn as the strategy steps' Notes thread is drawn
 * (`NotesThread.vue`: the list that scrolls, the author, the time, the text, the small links, the composer and its button), inside
 * the same amber `NotesPanel` and its expanded `NotesSheet`. The behaviour is the PL-7.1 thread's, unchanged:
 *
 *   - the job's own three calls (list, post with a request id, remove) and nothing else; flat, oldest first;
 *   - 1 to 2000 characters, plain text (printed with `{{ }}`, never as HTML);
 *   - a request id is kept while a send may have reached the server (no answer, 429, 5xx), so a retry never makes a second
 *     message; it is dropped after a success or a plain refusal;
 *   - a person removes only their own live message (the server says so: `mine`), never in a read-only view (no composer either);
 *   - a removed message keeps its place with no text; an author whose account is gone is "a former team member" (ruling R2);
 *   - a 403 or 404 (the job is no longer this person's) asks the host to read the job again (`gone`).
 */
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ApiError, type EditingMessage } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { newRequestId } from '@/modules/editing/jobView'

/** The API's limit for one question (`EditingMessages`: 1 to 2000 characters). */
const MAX = 2000

const props = defineProps<{ jobId: string; readOnly?: boolean }>()
const emit = defineEmits<{ gone: []; count: [n: number] }>()
/** The draft lives with the host, so it survives the panel and the expanded view swapping places. */
const draft = defineModel<string>('draft', { default: '' })

const { t, locale } = useI18n()
const agencyStore = useAgencyStore()

const messages = ref<EditingMessage[]>([])
const loading = ref(true)
const loadFailed = ref(false)
const sending = ref(false)
const error = ref<string | null>(null)
const listEl = ref<HTMLElement | null>(null)
let requestId: string | null = null
let alive = true
onBeforeUnmount(() => {
  alive = false
})

async function toBottom(): Promise<void> {
  await nextTick()
  if (listEl.value !== null) listEl.value.scrollTop = listEl.value.scrollHeight
}

function isGone(e: unknown): boolean {
  return e instanceof ApiError && (e.status === 403 || e.status === 404)
}

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  loading.value = true
  loadFailed.value = false
  try {
    const list = await editingApi.messages(agencyId, props.jobId)
    if (!alive) return
    messages.value = list
    emit('count', list.length)
  } catch (e) {
    if (!alive) return
    if (isGone(e)) emit('gone')
    loadFailed.value = true
  } finally {
    if (alive) {
      loading.value = false
      void toBottom()
    }
  }
}
watch(
  () => props.jobId,
  () => void load(),
  { immediate: true },
)

const canSend = (): boolean => {
  const body = draft.value.trim()
  return body !== '' && draft.value.length <= MAX && !sending.value
}

async function send(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || props.readOnly === true || !canSend()) return
  sending.value = true
  error.value = null
  requestId ??= newRequestId()
  try {
    const m = await editingApi.postMessage(agencyId, props.jobId, draft.value.trim(), requestId)
    requestId = null
    if (!alive) return
    if (!messages.value.some((x) => x.id === m.id)) messages.value = [...messages.value, m]
    emit('count', messages.value.length)
    draft.value = ''
    void toBottom()
  } catch (e) {
    // Kept only while the message may have been written (no answer, too many, a server error): a retry then replays it.
    const mayHaveWritten = !(e instanceof ApiError) || e.status === 429 || e.status >= 500
    if (!mayHaveWritten) requestId = null
    if (!alive) return
    if (isGone(e)) emit('gone')
    error.value = t(editingErrorKey(e))
  } finally {
    if (alive) sending.value = false
  }
}

async function remove(m: EditingMessage): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null || props.readOnly === true) return
  error.value = null
  try {
    await editingApi.removeMessage(agencyId, props.jobId, m.id)
    if (!alive) return
    messages.value = messages.value.map((x) =>
      x.id === m.id ? { ...x, body: null, removed: true } : x,
    )
  } catch (e) {
    if (!alive) return
    if (isGone(e)) emit('gone')
    error.value = t(editingErrorKey(e))
  }
}

function when(iso: string): string {
  return new Date(iso).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })
}
function authorName(m: EditingMessage): string {
  return m.author === null ? t('app.editing.thread.former') : m.author.name
}
</script>

<template>
  <div class="notes-thread" data-test="editing-questions-thread">
    <v-progress-linear v-if="loading" indeterminate height="2" data-test="questions-loading" />
    <p
      v-else-if="loadFailed"
      class="notes-thread__msg"
      role="alert"
      data-test="questions-load-failed"
    >
      {{ t('app.editing.errors.load') }}
      <a href="#" class="notes-link" data-test="questions-retry" @click.prevent="load">{{
        t('app.editing.tryAgain')
      }}</a>
    </p>
    <template v-else>
      <div ref="listEl" class="notes-scroll" data-test="questions-scroll">
        <p v-if="messages.length === 0" class="notes-thread__msg" data-test="questions-empty">
          {{ t('app.editing.thread.empty') }}
        </p>
        <ul v-else class="notes-list">
          <li v-for="m in messages" :key="m.id" class="note" :data-test="`editing-message-${m.id}`">
            <div class="note__meta">
              <span class="note__author" :class="{ 'note__author--former': m.author === null }">{{
                authorName(m)
              }}</span>
              <span class="note__time">{{ when(m.created_at) }}</span>
            </div>
            <p v-if="m.removed" class="note__body note__body--removed" data-test="message-removed">
              {{ t('app.editing.thread.removed') }}
            </p>
            <p v-else class="note__body" data-test="message-body">{{ m.body }}</p>
            <div v-if="m.mine && !m.removed && readOnly !== true" class="note__actions">
              <a
                href="#"
                class="notes-link notes-link--muted"
                :data-test="`editing-message-remove-${m.id}`"
                @click.prevent="remove(m)"
                >{{ t('app.editing.thread.remove') }}</a
              >
            </div>
          </li>
        </ul>
      </div>
      <p
        v-if="error && readOnly === true"
        class="notes-thread__msg text-error"
        role="alert"
        data-test="questions-error"
      >
        {{ error }}
      </p>
      <form v-if="readOnly !== true" class="notes-composer" @submit.prevent="send">
        <v-textarea
          v-model="draft"
          variant="outlined"
          density="compact"
          rows="2"
          auto-grow
          max-rows="8"
          hide-details="auto"
          :placeholder="t('app.editing.thread.label')"
          :aria-label="t('app.editing.thread.label')"
          :counter="MAX"
          :maxlength="MAX"
          :error-messages="error ? [error] : []"
          data-test="editing-thread-input"
        />
        <v-btn
          type="submit"
          size="small"
          color="primary"
          variant="flat"
          class="mt-2 text-none"
          :disabled="draft.trim() === ''"
          :loading="sending"
          data-test="editing-thread-send"
          >{{ t('app.editing.thread.send') }}</v-btn
        >
      </form>
    </template>
  </div>
</template>

<style scoped>
/* The strategy Notes thread's look (`NotesThread.vue`), kept in step by hand: the list is the only part that scrolls, the
   composer stays below it, and the thread fills the height its panel or sheet gives it. */
.notes-thread {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
  min-height: 0;
  flex: 1 1 auto;
}
.notes-scroll {
  flex: 0 1 auto;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding-inline-end: 4px;
}
.notes-thread__msg {
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.notes-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
  list-style: none;
  margin: 0;
  padding: 0;
}
.note {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}
.note__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  font-size: 11px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.note__author {
  font-size: 12px;
  font-weight: 600;
  color: rgb(var(--v-theme-on-surface));
  overflow-wrap: anywhere;
}
.note__author--former {
  font-weight: 500;
  font-style: italic;
  color: rgb(var(--v-theme-on-surface-variant));
}
.note__body {
  margin: 0;
  font-size: 13px;
  line-height: 19px;
  color: rgb(var(--v-theme-on-surface));
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.note__body--removed {
  font-style: italic;
  color: rgb(var(--v-theme-on-surface-variant));
}
.note__actions {
  display: flex;
  align-items: center;
  gap: 14px;
  font-size: 12px;
  font-weight: 500;
}
.notes-link {
  color: rgb(var(--v-theme-primary));
  text-decoration: none;
}
.notes-link--muted {
  color: rgb(var(--v-theme-on-surface-variant));
}
.notes-link:hover {
  text-decoration: underline;
}
.notes-composer {
  flex: none;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
}
.notes-composer :deep(.v-textarea) {
  width: 100%;
  font-size: 13px;
}
</style>
