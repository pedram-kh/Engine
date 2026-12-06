<script setup lang="ts">
/**
 * PL-6X.1 (A6): the comments of ONE questionnaire question, drawn small. Closed it is a single comment icon with the number of open threads
 * (and nothing else: no bar, no pills). A click opens the thread INSIDE the question's own block, indented, on its own background and in its
 * own border, so it is plain which question it belongs to: the open threads (Reply and Resolve on each), the resolved ones folded under
 * "Resolved n", and one "Write a comment" box. Plain text only. The same store and thread card as the PL-5 comment panel.
 */
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { CommentsApi } from '../api'
import {
  createCommentStore,
  draftOf,
  provideCommentStore,
  type CommentStore,
} from '../commentStore'
import type { CvCounts } from '../types'
import type { CommentAnchor } from '../write'
import CommentThread from './CommentThread.vue'

const props = defineProps<{
  api: CommentsApi
  anchor: CommentAnchor
  /** `agency`: the agency's own side (the comments are visible to the client). */
  variant?: 'agency'
  /** The open count before the threads are read (the question's own number). */
  counts?: CvCounts
  startOpen?: boolean
}>()
const emit = defineEmits<{ changed: []; unauthorized: [] }>()

const { t } = useI18n()
const MAX = 4000
const NEAR = 3500

const store: CommentStore = createCommentStore(
  () => props.api,
  () => props.anchor,
  () => [],
  {
    variant: props.variant,
    onChanged: () => emit('changed'),
    onGone: () => emit('changed'),
    onUnauthorized: () => emit('unauthorized'),
  },
)
provideCommentStore(store)

const opened = ref(props.startOpen === true)
const showResolved = ref(false)
const draftKey = computed(() => JSON.stringify(props.anchor))
const draft = ref(draftOf.get(draftKey.value))
const preview = computed(() => store.preview.value)

const open = computed(() =>
  store.loaded.value ? store.total.value.open : (props.counts?.open ?? 0),
)
const openThreads = computed(() => store.threads.value.filter((x) => !x.resolved))
const resolvedThreads = computed(() => store.threads.value.filter((x) => x.resolved))

onMounted(() => {
  if (opened.value && !preview.value && !store.loaded.value) void store.load()
})

function toggle(): void {
  opened.value = !opened.value
  if (opened.value && !preview.value && !store.loaded.value) void store.load()
}
function onInput(v: string): void {
  draft.value = v
  draftOf.set(draftKey.value, v)
}
async function send(): Promise<void> {
  const body = draft.value.trim()
  if (body === '' || body.length > MAX) return
  const whole = { key: 'whole', label: '', anchor: props.anchor }
  if (await store.post(whole, body)) {
    draft.value = ''
    draftOf.clear(draftKey.value)
  }
}
</script>

<template>
  <div class="cv-qt" :data-variant="variant ?? 'client'" data-test="cv-qt">
    <button
      type="button"
      class="cv-qt__icon"
      :class="{ 'cv-qt__icon--on': opened, 'cv-qt__icon--has': open > 0 }"
      :aria-expanded="opened"
      :aria-label="t('cv.comments.questionToggle')"
      :title="t('cv.comments.questionToggle')"
      data-test="cv-qt-toggle"
      @click="toggle"
    >
      <span class="mdi mdi-comment-outline" aria-hidden="true"></span>
      <span v-if="open > 0" class="cv-qt__count" data-test="cv-qt-count">{{ open }}</span>
    </button>

    <div v-if="opened" class="cv-qt__thread" data-test="cv-qt-body">
      <p v-if="preview" class="cv-muted" data-test="cv-comments-preview">
        {{ t('cv.answer.preview') }}
      </p>
      <p v-else-if="store.loading.value" class="cv-muted" role="status">
        {{ t('cv.state.loading') }}
      </p>
      <template v-else>
        <ul v-if="openThreads.length > 0" class="cv-threads">
          <CommentThread v-for="th in openThreads" :key="th.id" :store="store" :thread="th" />
        </ul>
        <div v-if="resolvedThreads.length > 0" class="cv-qt__resolved">
          <button
            type="button"
            class="cv-link-btn"
            data-test="cv-qt-resolved"
            :aria-expanded="showResolved"
            @click="showResolved = !showResolved"
          >
            <span
              class="mdi"
              :class="showResolved ? 'mdi-chevron-down' : 'mdi-chevron-right'"
              aria-hidden="true"
            ></span
            >{{ t('cv.comments.resolved', { count: resolvedThreads.length }) }}
          </button>
          <ul v-if="showResolved" class="cv-threads">
            <CommentThread v-for="th in resolvedThreads" :key="th.id" :store="store" :thread="th" />
          </ul>
        </div>

        <form class="cv-composer" data-test="cv-composer" @submit.prevent="send">
          <label class="cv-composer__label" :for="`${store.uid}-qt`">{{
            t('cv.comments.write')
          }}</label>
          <textarea
            :id="`${store.uid}-qt`"
            class="cv-answer__textarea"
            data-test="cv-composer-input"
            rows="3"
            :maxlength="MAX"
            :value="draft"
            :disabled="preview"
            @input="onInput(($event.target as HTMLTextAreaElement).value)"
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
              :disabled="preview || store.busy.value || draft.trim() === ''"
            >
              <span class="mdi mdi-send-outline" aria-hidden="true"></span
              >{{ t('cv.comments.send') }}
            </button>
          </div>
        </form>
      </template>
      <p
        v-if="store.error.value"
        class="cv-answer__notice"
        role="status"
        data-test="cv-comments-error"
      >
        {{ t(`cv.comments.error.${store.error.value}`) }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.cv-qt {
  margin-top: 10px;
}
.cv-qt__icon {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 32px;
  padding: 4px 8px;
  border: 1px solid transparent;
  border-radius: 8px;
  background: transparent;
  color: rgb(var(--v-theme-on-surface-variant));
  font-size: 13px;
  cursor: pointer;
}
.cv-qt__icon:hover,
.cv-qt__icon--on {
  border-color: rgb(var(--v-theme-outline));
  background: rgb(var(--v-theme-surface-variant));
}
.cv-qt__icon--has {
  color: rgb(var(--v-theme-on-surface));
}
.cv-qt__count {
  min-width: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: rgb(var(--v-theme-warning));
  color: rgb(var(--v-theme-on-warning, 0, 0, 0));
  font-size: 11px;
  font-weight: 600;
  line-height: 18px;
  text-align: center;
}
.cv-qt__thread {
  margin: 8px 0 0 20px;
  padding: 12px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-left-width: 3px;
  border-radius: 8px;
  background: rgb(var(--v-theme-surface-variant));
}
.cv-qt__resolved {
  margin-top: 8px;
}
</style>
