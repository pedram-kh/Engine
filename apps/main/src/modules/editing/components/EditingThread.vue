<script setup lang="ts">
/**
 * PL-7.1 (P10) — the questions thread of one job: the editor asks, the team answers. Flat, oldest first. An author whose account is
 * gone shows as "a former team member" (ruling R2); a removed message keeps its place with no text. A double click on Send makes one
 * message (the request id is kept until the post succeeds). Plain text, 1 to 2000 characters.
 */
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatDateTime, type EditingMessage } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'
import { newRequestId } from '@/modules/editing/jobView'

const MAX = 2000

const props = defineProps<{ jobId: string; canPost: boolean; readOnly?: boolean }>()

const { t, locale } = useI18n()
const agencyStore = useAgencyStore()

const messages = ref<EditingMessage[]>([])
const state = ref<'loading' | 'ready' | 'error'>('loading')
const draft = ref('')
const sending = ref(false)
const error = ref<string | null>(null)
let requestId: string | null = null

async function load(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  state.value = 'loading'
  try {
    messages.value = await editingApi.messages(agencyId, props.jobId)
    state.value = 'ready'
  } catch {
    state.value = 'error'
  }
}

async function send(): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  const body = draft.value.trim()
  if (agencyId === null || body === '' || body.length > MAX || sending.value) return
  sending.value = true
  error.value = null
  requestId ??= newRequestId()
  try {
    const m = await editingApi.postMessage(agencyId, props.jobId, body, requestId)
    if (!messages.value.some((x) => x.id === m.id)) messages.value = [...messages.value, m]
    draft.value = ''
    requestId = null
  } catch (e) {
    error.value = t(editingErrorKey(e))
  } finally {
    sending.value = false
  }
}

async function remove(m: EditingMessage): Promise<void> {
  const agencyId = agencyStore.currentAgencyId
  if (agencyId === null) return
  try {
    await editingApi.removeMessage(agencyId, props.jobId, m.id)
    messages.value = messages.value.map((x) =>
      x.id === m.id ? { ...x, body: null, removed: true } : x,
    )
  } catch (e) {
    error.value = t(editingErrorKey(e))
  }
}

function authorName(m: EditingMessage): string {
  return m.author === null ? t('app.editing.thread.former') : m.author.name
}

onMounted(load)
</script>

<template>
  <section class="thread" data-test="editing-thread" :aria-label="t('app.editing.thread.title')">
    <div v-if="state === 'loading'" data-test="editing-thread-loading">
      <v-skeleton-loader type="list-item-two-line" />
    </div>
    <div v-else-if="state === 'error'" class="text-body-2" role="alert">
      {{ t('app.editing.errors.load') }}
      <v-btn variant="text" size="small" class="text-none" @click="load">
        {{ t('app.editing.tryAgain') }}
      </v-btn>
    </div>
    <template v-else>
      <p
        v-if="messages.length === 0"
        class="text-body-2 text-medium-emphasis"
        data-test="editing-thread-empty"
      >
        {{ t('app.editing.thread.empty') }}
      </p>
      <ul v-else class="thread__list">
        <li
          v-for="m in messages"
          :key="m.id"
          class="thread__item"
          :data-test="`editing-message-${m.id}`"
        >
          <div class="thread__head">
            <strong class="text-body-2">{{ authorName(m) }}</strong>
            <span class="text-caption text-medium-emphasis">
              {{
                formatDateTime(m.created_at, locale, { dateStyle: 'medium', timeStyle: 'short' })
              }}
            </span>
          </div>
          <p v-if="m.removed" class="text-body-2 text-medium-emphasis font-italic mb-0">
            {{ t('app.editing.thread.removed') }}
          </p>
          <p v-else class="thread__body text-body-2 mb-0">{{ m.body }}</p>
          <v-btn
            v-if="m.mine && !m.removed && !readOnly"
            size="x-small"
            variant="text"
            class="text-none px-0"
            :data-test="`editing-message-remove-${m.id}`"
            @click="remove(m)"
          >
            {{ t('app.editing.thread.remove') }}
          </v-btn>
        </li>
      </ul>
      <form v-if="canPost && !readOnly" class="thread__form" @submit.prevent="send">
        <v-textarea
          v-model="draft"
          :label="t('app.editing.thread.label')"
          :counter="MAX"
          :maxlength="MAX"
          rows="2"
          auto-grow
          variant="outlined"
          density="compact"
          hide-details="auto"
          data-test="editing-thread-input"
        />
        <p
          v-if="error"
          class="text-caption text-error mt-1 mb-0"
          role="alert"
          data-test="editing-thread-error"
        >
          {{ error }}
        </p>
        <v-btn
          type="submit"
          color="primary"
          size="small"
          class="mt-2 text-none"
          :loading="sending"
          :disabled="draft.trim() === ''"
          data-test="editing-thread-send"
        >
          {{ t('app.editing.thread.send') }}
        </v-btn>
      </form>
    </template>
  </section>
</template>

<style scoped>
.thread__list {
  list-style: none;
  padding: 0;
  margin: 0 0 12px;
}
.thread__item {
  padding: 10px 0;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
.thread__head {
  display: flex;
  gap: 8px;
  align-items: baseline;
  flex-wrap: wrap;
}
.thread__body {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
</style>
