<script setup lang="ts">
import { answerLines } from '@catalyst/client-view'
import { computed, inject, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { answeredByText } from '@/questionnaire/answeredBy'
import QuestionComments from '@/questionnaire/QuestionComments.vue'
import { inSection, SECTIONS, type SectionKey } from '@/questionnaire/definition'
import { QUESTIONNAIRE_KEY } from '@/questionnaire/useQuestionnaire'

/**
 * "Check your answers": every section with each question marked Complete, Needs answer or Skipped (optional), the answer in plain text, and an
 * Edit that goes back to the section. Submitting with answers missing is allowed and says so first; nothing is held back.
 */
const emit = defineEmits<{ edit: [section: SectionKey]; submitted: []; unauthorized: [] }>()
const { t } = useI18n()
const qn = inject(QUESTIONNAIRE_KEY)!

const missing = computed(() => SECTIONS.reduce((n, s) => n + qn.missingIn(s).length, 0))
const confirming = ref(false)

function status(key: string, required: boolean): 'complete' | 'needs' | 'skipped' {
  if (qn.question(key)?.answered === true) return 'complete'
  return required ? 'needs' : 'skipped'
}
const sections = computed(() =>
  SECTIONS.map((s) => ({
    key: s,
    complete: qn.missingIn(s).length === 0,
    questions: inSection(s).map((d) => {
      const q = qn.question(d.key)
      return {
        key: d.key,
        state: status(d.key, d.required),
        lines: answerLines(d.key, d.kind, q?.value, (k, n) => t(k, n ?? {})),
        files: q?.files.length ?? 0,
        by: answeredByText(q?.answered === true, q?.answered_by, t),
        open: q?.open_threads ?? 0,
      }
    }),
  })),
)

async function submit(): Promise<void> {
  if (missing.value > 0 && !confirming.value) {
    confirming.value = true
    return
  }
  if (await qn.submit()) emit('submitted')
}
</script>

<template>
  <div class="qn-review" data-test="q-review">
    <p class="qn-review__info" data-test="q-review-info">
      <span class="mdi mdi-information-outline" aria-hidden="true" />{{ t('q.review.info') }}
    </p>
    <section
      v-for="s in sections"
      :key="s.key"
      class="qn-review__section"
      :data-test="`review-${s.key}`"
    >
      <header class="qn-review__head">
        <span
          class="qn-review__tick"
          :class="{ 'qn-review__tick--done': s.complete }"
          aria-hidden="true"
          ><span class="mdi" :class="s.complete ? 'mdi-check' : 'mdi-minus'"
        /></span>
        <h3 class="qn-review__title">{{ t(`cv.q.section.${s.key}.title`) }}</h3>
        <span
          class="qn-review__pill"
          :class="s.complete ? 'qn-review__pill--complete' : 'qn-review__pill--needs'"
          :data-test="`review-section-state-${s.key}`"
          >{{ s.complete ? t('q.review.complete') : t('q.review.needs') }}</span
        >
        <v-btn
          variant="outlined"
          size="small"
          class="qn-review__edit"
          :data-test="`review-edit-${s.key}`"
          @click="emit('edit', s.key)"
          >{{ t('q.review.edit') }}</v-btn
        >
      </header>
      <ul class="qn-review__list">
        <li
          v-for="q in s.questions"
          :key="q.key"
          class="qn-review__q"
          :data-test="`review-q-${q.key}`"
          :data-state="q.state"
        >
          <div class="qn-review__label">
            <span>{{ t(`cv.q.question.${q.key}.label`) }}</span>
            <span class="qn-review__pill" :class="`qn-review__pill--${q.state}`">{{
              t(`q.review.${q.state}`)
            }}</span>
          </div>
          <p v-for="(l, i) in q.lines" :key="i" class="qn-review__answer">{{ l }}</p>
          <p v-if="q.files" class="qn-hint">{{ t('q.review.files', { n: q.files }) }}</p>
          <p v-if="q.by" class="qn-hint qn-review__by" :data-test="`review-by-${q.key}`">
            {{ q.by }}
          </p>
          <QuestionComments
            :question-key="q.key"
            :open="q.open"
            @changed="qn.filesChanged()"
            @unauthorized="emit('unauthorized')"
          />
        </li>
      </ul>
    </section>

    <div class="qn-review__submit">
      <p v-if="missing > 0" class="qn-review__warn" data-test="q-missing-note">
        {{
          confirming
            ? t('q.review.missingConfirm', { n: missing })
            : t('q.review.missing', { n: missing })
        }}
      </p>
      <p v-if="qn.submitFailed" class="qn-error" role="alert" data-test="q-submit-error">
        {{ t('q.review.failed') }}
      </p>
      <v-btn
        color="primary"
        variant="flat"
        :loading="qn.submitting"
        data-test="q-submit"
        @click="submit"
        >{{ missing > 0 ? t('q.review.submitAnyway') : t('q.review.submit') }}</v-btn
      >
      <v-btn
        v-if="confirming"
        variant="text"
        data-test="q-submit-cancel"
        @click="confirming = false"
        >{{ t('q.review.keepEditing') }}</v-btn
      >
    </div>
  </div>
</template>

<style scoped>
.qn-review__section {
  margin-bottom: 40px;
}
.qn-review__info {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0 0 24px;
  padding: 12px 14px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface-variant));
  font-size: 13px;
}
.qn-review__tick {
  display: grid;
  place-items: center;
  flex: none;
  width: 24px;
  height: 24px;
  border: 1px solid rgb(var(--v-theme-outline));
  border-radius: 50%;
  font-size: 14px;
}
.qn-review__tick--done {
  border-color: rgb(var(--v-theme-success));
  background: rgb(var(--v-theme-success));
  color: #0b0b0b;
}
.qn-review__edit {
  margin-inline-start: auto;
}
.qn-review__title {
  flex: 0 1 auto;
}
.qn-review__head {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 12px;
  padding-bottom: 8px;
  border-bottom: 2px solid rgb(var(--v-theme-border-color));
}
.qn-review__title {
  margin: 0;
  font-size: 17px;
  font-weight: 600;
}
.qn-review__list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.qn-review__q {
  margin-bottom: 12px;
  padding: 14px 16px;
  border: 1px solid rgb(var(--v-theme-border-color));
  border-radius: 10px;
  background: rgb(var(--v-theme-surface));
}
.qn-review__by {
  margin: 8px 0 0;
}
.qn-review__label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  font-size: 13px;
  color: rgb(var(--v-theme-on-surface-variant));
}
.qn-review__answer {
  margin: 4px 0 0;
  font-size: 14px;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.qn-review__pill {
  flex: none;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 12px;
}
.qn-review__pill--complete {
  background: rgba(var(--v-theme-success), 0.16);
  color: rgb(var(--v-theme-success-text));
}
.qn-review__pill--needs {
  background: rgba(var(--v-theme-warning), 0.16);
  color: rgb(var(--v-theme-warning-text));
}
.qn-review__pill--skipped {
  background: rgb(var(--v-theme-surface-bright));
  color: rgb(var(--v-theme-text-tertiary));
}
.qn-review__submit {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.qn-review__warn {
  flex: 1 1 100%;
  margin: 0;
  font-size: 14px;
  color: rgb(var(--v-theme-warning-text));
}
</style>
