<script setup lang="ts">
/**
 * PL-5.1: the answer footer of a concept, a creator, a script or a whole section, one component for all four.
 *
 * States (13:5062): awaiting (negative button + approve button; a section too, PL-5.1 R2), approved (who and when, Undo), changes requested / another creator
 * suggested (who and when, "Catalyst is revising", Undo). Any one person of the brand answers for the brand; the newest answer stands
 * and `by` says whose it is. A negative answer asks for a reason first (required); the text is kept when a send is refused or fails.
 * In the agency's preview (`api.actions` missing) every control is drawn disabled with a "preview" label and nothing is sent.
 * All text here is plain text (no HTML is ever rendered).
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import type { ClientViewApi } from '../api'
import { formatDate } from '../format'
import { keptText, useIntent } from '../intent'
import type { CvHistoryEntry } from '../types'
import { ClientViewWriteError, type AnswerStatus, type AnswerTarget } from '../write'

type Kind = 'concept' | 'creator' | 'script' | 'section'
type Standing = 'awaiting' | 'approved' | 'negative'

const props = defineProps<{
  api: ClientViewApi
  target: AnswerTarget
  kind: Kind
  standing: Standing
  at: string | null
  by: CvHistoryEntry['by'] | null
  /** The copy (concept) or version (script) being looked at. */
  copy?: number | null
  changedSinceApproval?: boolean
  /** Whether the thing can be answered at all right now (e.g. nothing to approve yet). */
  disabled?: boolean
  /** `footer` (concept, section), `stack` (creator: the actions in the card's right column), `head` (script: beside the title), per 13:4096. */
  layout?: 'footer' | 'stack' | 'head'
}>()
const emit = defineEmits<{
  changed: []
  stale: [latest: number | null]
  gone: []
  unauthorized: []
}>()

const { t, locale } = useI18n()
const intent = useIntent()
const uid = Math.random().toString(36).slice(2, 9)
const busy = ref(false)
const notice = ref<'stale' | 'rate' | 'invalid' | 'failed' | 'locked' | null>(null)
const memoKey = computed(() => `answer:${JSON.stringify(props.target)}`)
const reason = ref(keptText.get(memoKey.value))
// A card that was drawn again (the page changed from one column to two, a newer version arrived) opens the form again when text was typed.
const asking = ref(reason.value !== '')
const MAX = 1000
const preview = computed(() => props.api.actions === undefined)
const locked = computed(() => preview.value || props.disabled === true || busy.value)
const negativeLabel = computed(() => t(`cv.answer.negative.${props.kind}`))
const approveLabel = computed(() => t(`cv.answer.approve.${props.kind}`))
const date = computed(() => (props.at ? formatDate(props.at, locale.value) : ''))

const whoText = computed(() => {
  const by = props.by
  if (by === null) return ''
  if (by.kind === 'agency')
    return t('cv.answer.byAgency', { name: by.name, agency: by.agency ?? '' })
  return by.mine ? t('cv.answer.byYou') : t('cv.answer.byOther', { name: by.name })
})
const line = computed(() => {
  const d = date.value
  const by = props.by
  const key =
    props.standing === 'approved'
      ? by?.kind === 'agency'
        ? 'approvedByAgency'
        : by?.mine === false
          ? 'approvedByOther'
          : 'approvedByYou'
      : by?.kind === 'agency'
        ? `${props.kind === 'creator' ? 'anotherBy' : 'changesBy'}Agency`
        : by?.mine === false
          ? `${props.kind === 'creator' ? 'another' : 'changes'}ByOther`
          : `${props.kind === 'creator' ? 'another' : 'changes'}ByYou`
  return t(`cv.answer.line.${key}`, { name: by?.name ?? '', agency: by?.agency ?? '', date: d })
})
const icon = computed(() =>
  props.standing === 'approved'
    ? 'mdi-check-circle-outline'
    : props.standing === 'negative'
      ? 'mdi-pencil-outline'
      : 'mdi-clock-outline',
)

function open(): void {
  notice.value = null
  asking.value = true
}
function cancel(): void {
  asking.value = false
}
function onType(v: string): void {
  reason.value = v
  keptText.set(memoKey.value, v)
}

async function send(status: AnswerStatus, why?: string): Promise<void> {
  const actions = props.api.actions
  if (actions === undefined || busy.value) return
  busy.value = true
  notice.value = null
  const body = { status, reason: why, copy: props.copy ?? undefined }
  try {
    await actions.answer(props.target, {
      ...body,
      requestId: intent.id(`${status}|${why ?? ''}|${props.copy ?? ''}`),
    })
    intent.done()
    keptText.clear(memoKey.value)
    reason.value = ''
    asking.value = false
    emit('changed')
  } catch (e) {
    if (!(e instanceof ClientViewWriteError)) notice.value = 'failed'
    else if (e.status === 409 && e.code === 'answer.locked_after_send') {
      // PL-6.2: the agency sent the brief to the creator, so this answer can no longer change (undo included). Nothing was written.
      intent.done()
      notice.value = 'locked'
      emit('changed')
    } else if (e.status === 409) {
      // A newer copy or version was sent while this page was open: nothing was written; the page shows the newer one (the text stays).
      intent.done()
      notice.value = 'stale'
      emit('stale', e.latest)
      emit('changed')
    } else if (e.status === 404) {
      intent.done()
      emit('gone')
    } else if (e.status === 401) emit('unauthorized')
    else if (e.status === 429) notice.value = 'rate'
    else if (e.status === 422) {
      intent.done()
      notice.value = 'invalid'
    } else notice.value = 'failed'
  } finally {
    busy.value = false
  }
}

function submitNegative(): void {
  const why = reason.value.trim()
  if (why === '' || why.length > MAX) return
  void send(props.kind === 'creator' ? 'suggest_another' : 'changes_requested', why)
}
</script>

<template>
  <footer
    class="cv-answer"
    :class="[`cv-answer--${standing}`, `cv-answer--${layout ?? 'footer'}`]"
    data-test="cv-answer"
    :data-standing="standing"
    :aria-busy="busy"
  >
    <div class="cv-answer__line">
      <template v-if="standing !== 'awaiting'">
        <span class="mdi" :class="icon" aria-hidden="true"></span>
        <span class="cv-answer__text" data-test="cv-answer-text">{{ line }}</span>
        <span
          v-if="changedSinceApproval"
          class="cv-answer__changed"
          data-test="cv-answer-changed"
          >{{ t('cv.answer.changedSince') }}</span
        >
      </template>
      <span v-else class="cv-answer__text" data-test="cv-answer-text">{{
        t(`cv.answer.awaiting.${kind}`)
      }}</span>
      <span class="cv-answer__spacer"></span>
      <button
        v-if="standing !== 'awaiting'"
        type="button"
        class="cv-answer__undo"
        data-test="cv-answer-undo"
        :disabled="locked"
        @click="send('withdrawn')"
      >
        {{ t('cv.answer.undo') }}
      </button>
      <button
        v-if="standing !== 'negative'"
        type="button"
        class="cv-answer__btn cv-answer__btn--negative"
        data-test="cv-answer-negative"
        :disabled="locked"
        :aria-expanded="asking"
        @click="open"
      >
        <span class="mdi mdi-pencil-outline" aria-hidden="true"></span>{{ negativeLabel }}
      </button>
      <button
        v-if="standing !== 'approved'"
        type="button"
        class="cv-answer__btn cv-answer__btn--approve"
        data-test="cv-answer-approve"
        :disabled="locked"
        @click="send('approved')"
      >
        {{ approveLabel }}
      </button>
    </div>

    <p v-if="standing === 'negative'" class="cv-answer__note" data-test="cv-answer-revising">
      <span class="mdi mdi-refresh" aria-hidden="true"></span>{{ t(`cv.answer.revising.${kind}`) }}
    </p>
    <p v-if="preview" class="cv-answer__note cv-answer__preview" data-test="cv-answer-preview">
      <span class="mdi mdi-eye-outline" aria-hidden="true"></span>{{ t('cv.answer.preview') }}
    </p>
    <span class="cv-sr" data-test="cv-answer-who">{{ whoText }}</span>

    <form
      v-if="asking"
      class="cv-answer__ask"
      data-test="cv-answer-ask"
      @submit.prevent="submitNegative"
      @keydown.esc="cancel"
    >
      <label class="cv-answer__label" :for="`cv-reason-${uid}`">{{
        t(`cv.answer.reasonLabel.${kind}`)
      }}</label>
      <textarea
        :id="`cv-reason-${uid}`"
        class="cv-answer__textarea"
        data-test="cv-answer-reason"
        rows="3"
        :maxlength="MAX"
        :value="reason"
        @input="onType(($event.target as HTMLTextAreaElement).value)"
      ></textarea>
      <div class="cv-answer__row">
        <span
          class="cv-answer__counter"
          :class="{ 'cv-answer__counter--near': reason.length >= MAX - 100 }"
          data-test="cv-answer-counter"
          >{{ reason.length }} / {{ MAX }}</span
        >
        <span class="cv-answer__spacer"></span>
        <button type="button" class="cv-answer__undo" data-test="cv-answer-cancel" @click="cancel">
          {{ t('cv.answer.cancel') }}
        </button>
        <button
          type="submit"
          class="cv-answer__btn cv-answer__btn--negative"
          data-test="cv-answer-send"
          :disabled="busy || reason.trim() === ''"
        >
          {{ t('cv.answer.send') }}
        </button>
      </div>
    </form>

    <p v-if="notice" class="cv-answer__notice" role="status" data-test="cv-answer-notice">
      {{ t(`cv.answer.notice.${notice}`) }}
    </p>
  </footer>
</template>
