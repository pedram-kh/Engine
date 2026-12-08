<script setup lang="ts">
/**
 * PL-5.1 (fix B): the comments of one item (a concept, a creator, a script or a section), for the brand's people and, in the agency's
 * blue "Visible to the client" frame, for the agency.
 *
 * Collapsed it is one button with the open and resolved totals and a mark when something is new. Opened it lists GROUPS, one per part of
 * the item that has comments (the whole item, a picture, a hook, a line): a heading that says what the group is on (click it to scroll to
 * that part), the open threads (one card each, replies indented), the resolved threads folded under "Resolved n", and a separate
 * "New comment" composer with its own Send button at the end of the group. Plain text only.
 *
 * PL-7.1 walk fix A4: the same panel holds an editing job's questions (the agency app, no client). Optional props, all off by default
 * so every existing use is unchanged: `variant: 'team'` (the agency's theme in a quiet frame, no "Visible to the client" label), `flat`
 * (one list of messages: one count pill, no group heading, no Reply, no resolved fold), `readOnly` (no composer), `max` (the host's
 * length limit) and `texts` (the host's own words for the toggle, the empty line, the composer and a deleted message).
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import type { CommentsApi } from '../api'
import {
  createCommentStore,
  draftOf,
  partKeyOfThread,
  provideCommentStore,
  type CommentPart,
  type CommentStore,
} from '../commentStore'
import type { CvCounts } from '../types'
import type { CommentAnchor, CvThread } from '../write'
import CommentThread from './CommentThread.vue'

const props = defineProps<{
  api: CommentsApi
  anchor: CommentAnchor
  /**
   * `agency`: the agency's own panel: a blue frame and the label "Visible to the client", never mistaken for the internal notes.
   * `team`: a thread inside the agency's own team (no client): the agency's theme in a quiet frame, with no client label.
   */
  variant?: 'agency' | 'team'
  /** One plain list of messages (no parts, no replies, nothing to resolve). */
  flat?: boolean
  /** Show the messages without the composer. */
  readOnly?: boolean
  /** The longest message the host accepts (default 4000). */
  max?: number
  /** The host's own words; each falls back to the comments' own string. */
  texts?: {
    title?: string
    none?: string
    newComment?: string
    placeholder?: string
    deleted?: string
  }
  /** The item's total before the threads are read (the payload's own count). */
  counts?: CvCounts
  /** The other parts of the item a comment can hang on (hooks, lines, pictures), in order. The item itself is always the first group. */
  parts?: CommentPart[]
  /** What the item's own group is called; the default follows the kind of item. */
  wholeLabel?: string
  /** A store made by the host (so badges elsewhere on the page share the numbers); without one the box makes its own. */
  store?: CommentStore
  /** Read the threads as soon as the box is drawn (so the badge shows its number). */
  eager?: boolean
  /** Start opened. */
  startOpen?: boolean
  /** Show only this part's group, always open, without the toggle (the picture viewer). */
  only?: string
  copyWord?: 'copy' | 'version'
}>()
const emit = defineEmits<{ changed: []; gone: []; unauthorized: [] }>()

const { t } = useI18n()
const MAX = props.max ?? 4000
const NEAR = Math.floor(MAX * 0.875)

const store: CommentStore =
  props.store ??
  createCommentStore(
    () => props.api,
    () => props.anchor,
    () => props.parts ?? [],
    {
      variant: props.variant === undefined ? undefined : 'agency',
      onChanged: () => emit('changed'),
      onGone: () => emit('gone'),
      onUnauthorized: () => emit('unauthorized'),
    },
  )
if (props.store === undefined) provideCommentStore(store)

const opened = ref(props.startOpen === true || props.only !== undefined)
const drafts = ref<Record<string, string>>({})
const showResolved = ref<Record<string, boolean>>({})
const preview = computed(() => store.preview.value)

const whole = computed<CommentPart>(() => ({
  key: 'whole',
  label:
    props.wholeLabel ??
    t(
      `cv.comments.part.${
        props.anchor.kind === 'script' ||
        props.anchor.kind === 'creator' ||
        props.anchor.kind === 'concept' ||
        props.anchor.kind === 'section'
          ? props.anchor.kind
          : 'concept'
      }`,
    ),
  anchor: props.anchor,
}))
const known = computed<CommentPart[]>(() => [whole.value, ...(props.parts ?? store.parts.value)])

interface Group {
  part: CommentPart
  open: CvThread[]
  resolved: CvThread[]
  other: boolean
}
const groups = computed<Group[]>(() => {
  const byKey = new Map<string, CvThread[]>()
  for (const th of store.threads.value) {
    const k = partKeyOfThread(th.anchor)
    byKey.set(k, [...(byKey.get(k) ?? []), th])
  }
  const focusKey = store.focus.value?.key
  const out: Group[] = []
  const seen = new Set<string>()
  for (const part of known.value) {
    seen.add(part.key)
    const list = byKey.get(part.key) ?? []
    const wanted = props.only !== undefined ? part.key === props.only : true
    if (!wanted) continue
    if (
      list.length === 0 &&
      part.key !== 'whole' &&
      part.key !== focusKey &&
      part.key !== props.only
    )
      continue
    out.push({
      part,
      open: list.filter((x) => !x.resolved),
      resolved: list.filter((x) => x.resolved),
      other: false,
    })
  }
  if (props.only === undefined) {
    for (const [k, list] of byKey) {
      if (seen.has(k)) continue
      out.push({
        part: { key: k, label: t('cv.comments.part.other'), anchor: props.anchor },
        open: list.filter((x) => !x.resolved),
        resolved: list.filter((x) => x.resolved),
        other: true,
      })
    }
  }
  return out
})

const total = computed<CvCounts>(() =>
  store.loaded.value ? store.total.value : (props.counts ?? { open: 0, resolved: 0 }),
)
/** A flat list counts its messages that still have their text. */
const flatCount = computed(() =>
  store.loaded.value
    ? store.threads.value.filter((th) => th.comments.some((c) => c.state === 'ok')).length
    : (props.counts?.open ?? 0),
)
const hasNew = computed(() =>
  store.threads.value.some((th) => th.comments.some((c) => c.new === true)),
)

onMounted(() => {
  if ((props.eager === true || opened.value) && !preview.value && !store.loaded.value)
    void store.load()
})
watch(
  () => store.focus.value?.n,
  async () => {
    const f = store.focus.value
    if (f === null || props.only !== undefined) return
    opened.value = true
    if (!store.loaded.value) await store.load()
    await nextTick()
    document
      .querySelector<HTMLElement>(`[data-cv-group="${CSS.escape(store.attr(f.key))}"]`)
      ?.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
  },
)

function toggle(): void {
  opened.value = !opened.value
  if (opened.value && !preview.value) void store.load()
}
function draftKey(p: CommentPart): string {
  return JSON.stringify(p.anchor)
}
function draftOfPart(p: CommentPart): string {
  return drafts.value[p.key] ?? draftOf.get(draftKey(p))
}
function onDraft(p: CommentPart, v: string): void {
  drafts.value = { ...drafts.value, [p.key]: v }
  draftOf.set(draftKey(p), v)
}
async function send(p: CommentPart): Promise<void> {
  const body = draftOfPart(p).trim()
  if (body === '' || body.length > MAX) return
  if (await store.post(p, body)) {
    drafts.value = { ...drafts.value, [p.key]: '' }
    draftOf.clear(draftKey(p))
  }
}
</script>

<template>
  <section
    class="cv-comments"
    :class="{
      'cv-comments--agency': variant === 'agency' || variant === 'team',
      'cv-comments--team': variant === 'team',
      'cv-comments--only': only !== undefined,
    }"
    :data-variant="variant ?? 'client'"
    data-test="cv-comments"
  >
    <button
      v-if="only === undefined"
      type="button"
      class="cv-comments__toggle"
      :aria-expanded="opened"
      data-test="cv-comments-toggle"
      @click="toggle"
    >
      <span class="mdi mdi-comment-outline" aria-hidden="true"></span>
      <span>{{ texts?.title ?? t('cv.comments.title') }}</span>
      <span v-if="flat" class="cv-pill" data-test="cv-comments-count">{{ flatCount }}</span>
      <template v-else>
        <span class="cv-pill cv-pill--amber" data-test="cv-comments-open">{{
          t('cv.comments.open', { count: total.open })
        }}</span>
        <span class="cv-pill" data-test="cv-comments-resolved">{{
          t('cv.comments.resolved', { count: total.resolved })
        }}</span>
      </template>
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
      <p v-else-if="store.loading.value" class="cv-muted" role="status">
        {{ t('cv.state.loading') }}
      </p>
      <template v-else>
        <section
          v-for="g in groups"
          :key="g.part.key"
          class="cv-cgroup"
          :class="{ 'cv-cgroup--focus': store.focus.value?.key === g.part.key }"
          :data-cv-group="store.attr(g.part.key)"
          data-test="cv-group"
          :data-part="g.part.key"
        >
          <header v-if="!flat" class="cv-cgroup__head">
            <button
              v-if="only === undefined && !g.other"
              type="button"
              class="cv-cgroup__title"
              data-test="cv-group-title"
              :title="t('cv.comments.show')"
              @click="store.reveal(g.part.key)"
            >
              <span class="mdi mdi-crosshairs-gps" aria-hidden="true"></span>{{ g.part.label }}
            </button>
            <h4 v-else class="cv-cgroup__title cv-cgroup__title--plain" data-test="cv-group-title">
              {{ g.part.label }}
            </h4>
            <span class="cv-pill cv-pill--amber" data-test="cv-group-open">{{
              t('cv.comments.open', { count: g.open.length })
            }}</span>
          </header>

          <p
            v-if="g.open.length === 0 && g.resolved.length === 0"
            class="cv-muted"
            data-test="cv-comments-none"
          >
            {{ texts?.none ?? t('cv.comments.none') }}
          </p>
          <ul v-if="g.open.length > 0" class="cv-threads">
            <CommentThread
              v-for="th in g.open"
              :key="th.id"
              :store="store"
              :thread="th"
              :copy-word="copyWord"
              :flat="flat"
              :deleted-text="texts?.deleted"
            />
          </ul>
          <div v-if="g.resolved.length > 0" class="cv-cgroup__resolved">
            <button
              type="button"
              class="cv-link-btn"
              data-test="cv-group-resolved"
              :aria-expanded="showResolved[g.part.key] === true"
              @click="showResolved = { ...showResolved, [g.part.key]: !showResolved[g.part.key] }"
            >
              <span
                class="mdi"
                :class="showResolved[g.part.key] ? 'mdi-chevron-down' : 'mdi-chevron-right'"
                aria-hidden="true"
              ></span
              >{{ t('cv.comments.resolved', { count: g.resolved.length }) }}
            </button>
            <ul v-if="showResolved[g.part.key]" class="cv-threads">
              <CommentThread
                v-for="th in g.resolved"
                :key="th.id"
                :store="store"
                :thread="th"
                :copy-word="copyWord"
              />
            </ul>
          </div>

          <form
            v-if="!g.other && readOnly !== true"
            class="cv-composer"
            data-test="cv-composer"
            @submit.prevent="send(g.part)"
          >
            <label class="cv-composer__label" :for="`${store.uid}-${g.part.key}`">{{
              texts?.newComment ?? t('cv.comments.newComment')
            }}</label>
            <textarea
              :id="`${store.uid}-${g.part.key}`"
              class="cv-answer__textarea"
              data-test="cv-composer-input"
              rows="3"
              :maxlength="MAX"
              :value="draftOfPart(g.part)"
              :disabled="preview"
              :placeholder="texts?.placeholder ?? t('cv.comments.placeholder')"
              @input="onDraft(g.part, ($event.target as HTMLTextAreaElement).value)"
            ></textarea>
            <div class="cv-answer__row">
              <span
                class="cv-answer__counter"
                :class="{ 'cv-answer__counter--near': draftOfPart(g.part).length >= NEAR }"
                data-test="cv-composer-counter"
                >{{ draftOfPart(g.part).length }} / {{ MAX }}</span
              >
              <span class="cv-answer__spacer"></span>
              <button
                type="submit"
                class="cv-answer__btn cv-answer__btn--approve"
                data-test="cv-composer-send"
                :disabled="preview || store.busy.value || draftOfPart(g.part).trim() === ''"
              >
                <span class="mdi mdi-send-outline" aria-hidden="true"></span
                >{{ t('cv.comments.send') }}
              </button>
            </div>
          </form>
        </section>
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
  </section>
</template>
